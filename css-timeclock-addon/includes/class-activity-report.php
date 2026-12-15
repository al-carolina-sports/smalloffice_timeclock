<?php
/**
 * Activity report: punches, timecard edits, time off, kiosk attempts and
 * per-employee totals for a date range, as an admin screen, a CSV download
 * and a token-authenticated REST endpoint for nightly pulls.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Css_Tc_Activity_Report {

	const CSV_ACTION  = 'css_tc_activity_csv';
	const TOKEN_ACTION = 'css_tc_activity_token';
	const REST_NS     = 'css-tc/v1';
	const REST_ROUTE  = '/activity-report';

	/** Plain token for nightly pulls (autoload off). Shown only on TC-Config. */
	const TOKEN_OPTION = 'css_tc_activity_report_token';
	/** Bad-token counters per client IP. */
	const FAIL_OPTION  = 'css_tc_activity_token_fails';
	/** Shift edits made outside USOTC (AIO shift editor, direct writes), logged from 1.12.5 on. */
	const EDIT_LOG_OPTION = 'css_tc_shift_edit_log';
	const EDIT_LOG_CAP    = 5000;

	const MAX_DAYS      = 366;
	const FAIL_MAX      = 5;
	const FAIL_WINDOW   = 600;
	const LOCK_SECONDS  = 900;

	/** Report time zone. Punches are stored in UTC and shown here in Eastern time. */
	const TZ = 'America/New_York';

	/**
	 * True while USOTC itself writes shift times (kiosk punches, corrections,
	 * manager edits), so those writes are not logged again as outside edits.
	 *
	 * @var bool
	 */
	private static $internal_write = false;

	/**
	 * Last clock meta value seen before an update, per post and key.
	 *
	 * @var array<string,string>
	 */
	private static $before = array();

	/**
	 * @return void
	 */
	public static function register() {
		$self = new self();
		add_action( 'admin_post_' . self::CSV_ACTION, array( $self, 'download_csv' ) );
		add_action( 'admin_post_' . self::TOKEN_ACTION, array( $self, 'handle_token_action' ) );
		add_action( 'rest_api_init', array( $self, 'register_rest' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'rest_no_cache' ), 10, 3 );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'rest_serve_csv' ), 10, 4 );

		// Outside-edit logging.
		add_action( 'css_tc_after_clock_in', array( __CLASS__, 'mark_internal' ) );
		add_action( 'css_tc_after_clock_out', array( __CLASS__, 'mark_internal' ) );
		add_action( 'css_tc_after_shift_saved', array( __CLASS__, 'mark_internal' ) );
		add_filter( 'update_post_metadata', array( __CLASS__, 'capture_before' ), 1, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'after_update' ), 99, 4 );
		add_action( 'before_delete_post', array( __CLASS__, 'before_delete' ), 10, 1 );
	}

	/* ------------------------------------------------------------------ */
	/* Helpers                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * @return DateTimeZone
	 */
	public static function tz() {
		return new DateTimeZone( self::TZ );
	}

	/**
	 * Stored UTC datetime to Eastern "Y-m-d g:i:s a".
	 *
	 * @param string $stored UTC Y-m-d H:i:s.
	 * @return string
	 */
	public static function et_from_stored( $stored ) {
		$stored = trim( (string) $stored );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $stored ) ) {
			return '';
		}
		try {
			$dt = new DateTimeImmutable( $stored, new DateTimeZone( 'UTC' ) );
		} catch ( Exception $e ) {
			return '';
		}
		return $dt->setTimezone( self::tz() )->format( 'Y-m-d g:i:s a' );
	}

	/**
	 * Unix time to Eastern "Y-m-d g:i:s a".
	 *
	 * @param int $ts Unix timestamp.
	 * @return string
	 */
	public static function et_from_ts( $ts ) {
		$ts = (int) $ts;
		if ( $ts < 1 ) {
			return '';
		}
		$dt = new DateTimeImmutable( '@' . $ts );
		return $dt->setTimezone( self::tz() )->format( 'Y-m-d g:i:s a' );
	}

	/**
	 * Eastern calendar date of a Unix time.
	 *
	 * @param int $ts Unix timestamp.
	 * @return string
	 */
	public static function et_date_of_ts( $ts ) {
		$dt = new DateTimeImmutable( '@' . (int) $ts );
		return $dt->setTimezone( self::tz() )->format( 'Y-m-d' );
	}

	/**
	 * Start and end (exclusive) Unix timestamps of an Eastern date range.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return int[]
	 */
	public static function range_ts( $from, $to ) {
		$start = new DateTimeImmutable( $from . ' 00:00:00', self::tz() );
		$end   = new DateTimeImmutable( $to . ' 00:00:00', self::tz() );
		$end   = $end->modify( '+1 day' );
		return array( $start->getTimestamp(), $end->getTimestamp() );
	}

	/**
	 * Eastern date range as stored-UTC bounds, padded a day each side.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return string[]
	 */
	private static function stored_bounds( $from, $to ) {
		list( $s, $e ) = self::range_ts( $from, $to );
		$utc = new DateTimeZone( 'UTC' );
		$a   = new DateTimeImmutable( '@' . ( $s - DAY_IN_SECONDS ) );
		$b   = new DateTimeImmutable( '@' . ( $e + DAY_IN_SECONDS ) );
		return array( $a->setTimezone( $utc )->format( 'Y-m-d H:i:s' ), $b->setTimezone( $utc )->format( 'Y-m-d H:i:s' ) );
	}

	/**
	 * @param mixed $d Candidate.
	 * @return bool
	 */
	public static function valid_date( $d ) {
		if ( ! is_string( $d ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) ) {
			return false;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
	}

	/**
	 * Today in Eastern time.
	 *
	 * @return string
	 */
	public static function today_et() {
		$dt = new DateTimeImmutable( 'now', self::tz() );
		return $dt->format( 'Y-m-d' );
	}

	/**
	 * Resolve the requested range.
	 *
	 * period=current|previous selects a pay period. Otherwise from/to
	 * (Y-m-d). Default: yesterday (Eastern).
	 *
	 * @param array<string,mixed> $src Parameters.
	 * @return array{from:string,to:string,period:string}|WP_Error
	 */
	public static function resolve_range( $src ) {
		$period = isset( $src['period'] ) ? sanitize_key( (string) $src['period'] ) : '';
		if ( '' !== $period ) {
			if ( ! in_array( $period, array( 'current', 'previous' ), true ) ) {
				return new WP_Error( 'css_tc_bad_period', 'period must be current or previous.', array( 'status' => 400 ) );
			}
			$p = css_tc_addon()->pay_periods->current_period();
			if ( 'previous' === $period && $p ) {
				$p = css_tc_addon()->pay_periods->period_before( $p );
			}
			if ( ! $p ) {
				return new WP_Error( 'css_tc_bad_period', 'Pay period not available.', array( 'status' => 400 ) );
			}
			return array(
				'from'   => (string) $p['start'],
				'to'     => (string) $p['end'],
				'period' => $period,
			);
		}
		$from = isset( $src['from'] ) ? trim( (string) $src['from'] ) : '';
		$to   = isset( $src['to'] ) ? trim( (string) $src['to'] ) : '';
		if ( '' === $from && '' === $to ) {
			$y = ( new DateTimeImmutable( self::today_et() . ' 12:00:00', self::tz() ) )->modify( '-1 day' )->format( 'Y-m-d' );
			return array(
				'from'   => $y,
				'to'     => $y,
				'period' => '',
			);
		}
		if ( '' === $from ) {
			$from = $to;
		}
		if ( '' === $to ) {
			$to = $from;
		}
		if ( ! self::valid_date( $from ) || ! self::valid_date( $to ) ) {
			return new WP_Error( 'css_tc_bad_date', 'from and to must be dates in Y-m-d form.', array( 'status' => 400 ) );
		}
		if ( $from > $to ) {
			return new WP_Error( 'css_tc_bad_range', 'from must not be after to.', array( 'status' => 400 ) );
		}
		$days = (int) ( new DateTimeImmutable( $from ) )->diff( new DateTimeImmutable( $to ) )->format( '%a' ) + 1;
		if ( $days > self::MAX_DAYS ) {
			return new WP_Error( 'css_tc_range_too_long', 'Choose at most ' . self::MAX_DAYS . ' days.', array( 'status' => 400 ) );
		}
		return array(
			'from'   => $from,
			'to'     => $to,
			'period' => '',
		);
	}

	/**
	 * @param int $user_id User.
	 * @return string
	 */
	private static function name( $user_id ) {
		$user_id = (int) $user_id;
		if ( $user_id < 1 ) {
			return '';
		}
		$n = css_tc_addon()->employees->display_name( $user_id );
		if ( '' !== (string) $n ) {
			return (string) $n;
		}
		$u = get_userdata( $user_id );
		return $u ? (string) $u->display_name : ( '#' . $user_id );
	}

	/* ------------------------------------------------------------------ */
	/* Outside-edit log                                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * @return void
	 */
	public static function mark_internal() {
		self::$internal_write = true;
	}

	/**
	 * @param int $shift_id Shift.
	 * @return bool
	 */
	private static function is_shift( $shift_id ) {
		$post = get_post( (int) $shift_id );
		return $post && 'shift' === $post->post_type;
	}

	/**
	 * Remember the stored value before it changes.
	 *
	 * @param null|bool $check     Short-circuit.
	 * @param int       $object_id Post.
	 * @param string    $meta_key  Key.
	 * @param mixed     $meta_value New value.
	 * @return null|bool
	 */
	public static function capture_before( $check, $object_id, $meta_key, $meta_value ) {
		unset( $meta_value );
		if ( in_array( (string) $meta_key, array( 'employee_clock_in_time', 'employee_clock_out_time' ), true ) && self::is_shift( $object_id ) ) {
			self::$before[ (int) $object_id . '|' . $meta_key ] = (string) get_post_meta( (int) $object_id, (string) $meta_key, true );
		}
		return $check;
	}

	/**
	 * Log a change to an existing punch that USOTC did not make.
	 *
	 * @param int    $meta_id   Meta row.
	 * @param int    $object_id Post.
	 * @param string $meta_key  Key.
	 * @param mixed  $value     New value.
	 * @return void
	 */
	public static function after_update( $meta_id, $object_id, $meta_key, $value ) {
		unset( $meta_id );
		if ( ! in_array( (string) $meta_key, array( 'employee_clock_in_time', 'employee_clock_out_time' ), true ) ) {
			return;
		}
		$key = (int) $object_id . '|' . $meta_key;
		if ( ! array_key_exists( $key, self::$before ) ) {
			return;
		}
		$old = self::$before[ $key ];
		unset( self::$before[ $key ] );
		$new = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === trim( $old ) || trim( $old ) === $new ) {
			return; // First write of a punch, or no change.
		}
		if ( self::$internal_write || self::request_is_usotc() ) {
			return;
		}
		if ( ! self::is_shift( $object_id ) ) {
			return;
		}
		$post = get_post( (int) $object_id );
		self::append_edit_log(
			array(
				'time'        => time(),
				'shift_id'    => (int) $object_id,
				'employee_id' => $post ? (int) $post->post_author : 0,
				'actor_id'    => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				'action'      => 'employee_clock_in_time' === $meta_key ? 'clock_in_changed' : 'clock_out_changed',
				'field'       => (string) $meta_key,
				'old'         => trim( $old ),
				'new'         => $new,
				'via'         => self::request_label(),
			)
		);
	}

	/**
	 * Log a shift deleted outside USOTC.
	 *
	 * @param int $post_id Post.
	 * @return void
	 */
	public static function before_delete( $post_id ) {
		if ( ! self::is_shift( $post_id ) || self::$internal_write || self::request_is_usotc() ) {
			return;
		}
		$post = get_post( (int) $post_id );
		self::append_edit_log(
			array(
				'time'        => time(),
				'shift_id'    => (int) $post_id,
				'employee_id' => $post ? (int) $post->post_author : 0,
				'actor_id'    => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				'action'      => 'shift_deleted',
				'field'       => '',
				'old'         => (string) get_post_meta( (int) $post_id, 'employee_clock_in_time', true ),
				'old_out'     => (string) get_post_meta( (int) $post_id, 'employee_clock_out_time', true ),
				'new'         => '',
				'via'         => self::request_label(),
			)
		);
	}

	/**
	 * USOTC AJAX and admin-post requests write through the audited paths.
	 *
	 * @return bool
	 */
	private static function request_is_usotc() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return 0 === strpos( $action, 'css_tc_' );
	}

	/**
	 * @return string
	 */
	private static function request_label() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return 'wp-cli';
		}
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $action ) {
			return $action;
		}
		if ( is_admin() ) {
			return 'wp-admin';
		}
		return 'other';
	}

	/**
	 * @param array<string,mixed> $row Entry.
	 * @return void
	 */
	private static function append_edit_log( $row ) {
		$log = get_option( self::EDIT_LOG_OPTION, array() );
		$log = is_array( $log ) ? $log : array();
		$log[] = $row;
		if ( count( $log ) > self::EDIT_LOG_CAP ) {
			$log = array_slice( $log, -1 * self::EDIT_LOG_CAP );
		}
		update_option( self::EDIT_LOG_OPTION, $log, false );
	}

	/* ------------------------------------------------------------------ */
	/* Report data                                                         */
	/* ------------------------------------------------------------------ */

	/**
	 * Build the report.
	 *
	 * @param string $from Y-m-d Eastern.
	 * @param string $to   Y-m-d Eastern.
	 * @return array<string,mixed>
	 */
	public function build( $from, $to ) {
		list( $start_ts, $end_ts ) = self::range_ts( $from, $to );
		$employees = array();
		foreach ( css_tc_addon()->reports->employees() as $u ) {
			$employees[ (int) $u->ID ] = self::name( (int) $u->ID );
		}

		return array(
			'from'         => $from,
			'to'           => $to,
			'timezone'     => self::TZ,
			'generated_at' => self::et_from_ts( time() ),
			'punches'      => $this->punches( $from, $to, $employees ),
			'edits'        => $this->edits( $start_ts, $end_ts, $from, $to ),
			'time_off'     => $this->time_off( $start_ts, $end_ts, $from, $to ),
			'attempts'     => $this->attempts( $start_ts, $end_ts ),
			'totals'       => $this->totals( $from, $to, $employees ),
		);
	}

	/**
	 * Location label for a punch IP / stored punched-at location.
	 *
	 * @param int    $stored_location css_tc_punched_at_location.
	 * @param string $ip              Punch IP.
	 * @return string
	 */
	private function location_label( $stored_location, $ip ) {
		$org = css_tc_addon()->organization;
		$id  = (int) $stored_location;
		if ( $id < 1 && '' !== (string) $ip && method_exists( $org, 'location_for_ip' ) ) {
			$id = (int) $org->location_for_ip( (string) $ip );
		}
		return $id > 0 ? (string) $org->location_name( $id ) : '';
	}

	/**
	 * Every clock-in and clock-out whose Eastern time falls in the range.
	 *
	 * @param string              $from      Y-m-d.
	 * @param string              $to        Y-m-d.
	 * @param array<int,string>   $employees Known employees.
	 * @return array<int,array<string,mixed>>
	 */
	/**
	 * Pay periods that overlap an Eastern date range.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array<string,array<string,mixed>>
	 */
	private function periods_overlapping( $from, $to ) {
		$pp      = css_tc_addon()->pay_periods;
		$periods = array();
		$cursor  = $from;
		$guard   = 0;
		while ( $cursor <= $to && $guard < 60 ) {
			$p = $pp->period_for_date( $cursor );
			if ( ! $p ) {
				break;
			}
			$periods[ $p['start'] ] = $p;
			$cursor = css_tc_addon()->time->shift_date( (string) $p['end'], 1 );
			++$guard;
		}
		return $periods;
	}

	/**
	 * Every clock-in and clock-out whose Eastern time falls in the range.
	 *
	 * Uses the timecard shift query (Css_Tc_Timecard::shifts_for_period), the
	 * same one behind USOTC Timecards and Reports -> Shift detail, one pay
	 * period at a time. A shift belongs to the day of its clock-in, so a
	 * clock-out after midnight is picked up from the period before.
	 *
	 * @param string            $from      Y-m-d.
	 * @param string            $to        Y-m-d.
	 * @param array<int,string> $employees Known employees.
	 * @return array<int,array<string,mixed>>
	 */
	private function punches( $from, $to, $employees ) {
		$periods = $this->periods_overlapping( css_tc_addon()->time->shift_date( $from, -1 ), $to );
		$rows    = array();
		$seen    = array();
		foreach ( $employees as $uid => $ename ) {
			foreach ( $periods as $period ) {
				foreach ( css_tc_addon()->timecard->shifts_for_period( (int) $uid, $period ) as $row ) {
					$sid = (int) $row['id'];
					if ( isset( $seen[ $sid ] ) ) {
						continue;
					}
					$seen[ $sid ] = true;
					$assign = (string) $row['assignment'];
					$dept   = (string) get_post_meta( $sid, 'department', true );
					$worked = '' !== $assign ? $assign : $dept;
					$edited = ! empty( $row['manager_reviewed'] ) ? 'yes' : '';

					$in = (string) $row['clock_in_raw'];
					if ( '' !== $in ) {
						$d = self::et_date_of_stored( $in );
						if ( $d >= $from && $d <= $to ) {
							$ip      = (string) get_post_meta( $sid, 'ip_address_in', true );
							$flags   = array();
							if ( ! empty( $row['is_open'] ) ) {
								$flags[] = ! empty( $row['is_stale_open'] ) ? 'no clock-out (missed clock-out)' : 'still clocked in';
							}
							$rows[] = array(
								'sort'        => $in . '-0',
								'date'        => $d,
								'time'        => self::et_from_stored( $in ),
								'employee_id' => (int) $uid,
								'employee'    => $ename,
								'punch'       => ! empty( $row['switched'] ) ? 'in (switch)' : 'in',
								'shift_id'    => $sid,
								'ip'          => $ip,
								'location'    => $this->location_label( (int) $row['punched_at'], $ip ),
								'worked_in'   => $worked,
								'source'      => (string) get_post_meta( $sid, 'css_tc_kiosk_source', true ),
								'edited'      => $edited,
								'flags'       => implode( '; ', $flags ),
							);
						}
					}
					$out = (string) $row['clock_out_raw'];
					if ( '' !== $out ) {
						$d = self::et_date_of_stored( $out );
						if ( $d >= $from && $d <= $to ) {
							$ip  = (string) get_post_meta( $sid, 'ip_address_out', true );
							$src = (string) get_post_meta( $sid, 'css_tc_kiosk_source_out', true );
							$rows[] = array(
								'sort'        => $out . '-1',
								'date'        => $d,
								'time'        => self::et_from_stored( $out ),
								'employee_id' => (int) $uid,
								'employee'    => $ename,
								'punch'       => 'switch' === $src ? 'out (switch)' : 'out',
								'shift_id'    => $sid,
								'ip'          => $ip,
								'location'    => $this->location_label( 0, $ip ),
								'worked_in'   => $worked,
								'source'      => $src,
								'edited'      => $edited,
								'flags'       => ! empty( $row['is_out_before_in'] ) ? 'clock-out before clock-in' : ( ! empty( $row['is_missing_in'] ) ? 'no clock-in' : '' ),
							);
						}
					}
				}
			}
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return strcmp( $a['sort'], $b['sort'] );
			}
		);
		return $rows;
	}

	/**
	 * @param string $stored UTC datetime.
	 * @return string Eastern Y-m-d.
	 */
	public static function et_date_of_stored( $stored ) {
		$s = self::et_from_stored( $stored );
		return '' === $s ? '' : substr( $s, 0, 10 );
	}

	/**
	 * Timecard edits: USOTC correction requests and manager edits (audited
	 * since 1.4.x), plus outside edits logged from 1.12.5.
	 *
	 * Included when the edit happened in the range, or when it concerns a
	 * work date in the range.
	 *
	 * @param int    $start_ts Range start.
	 * @param int    $end_ts   Range end (exclusive).
	 * @param string $from     Y-m-d.
	 * @param string $to       Y-m-d.
	 * @return array<int,array<string,mixed>>
	 */
	private function edits( $start_ts, $end_ts, $from, $to ) {
		$posts = get_posts(
			array(
				'post_type'      => 'css_tc_correction',
				'post_status'    => array( 'pending', 'private', 'draft', 'publish' ),
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		$rows = array();
		foreach ( $posts as $post ) {
			$manager   = '1' === (string) get_post_meta( $post->ID, 'css_tc_manager_edit', true );
			$status    = 'private' === $post->post_status ? 'approved' : ( 'draft' === $post->post_status ? 'rejected' : 'pending' );
			$work_date = (string) get_post_meta( $post->ID, 'css_tc_work_date', true );
			$reviewed  = (string) get_post_meta( $post->ID, 'css_tc_reviewed_at', true );
			$submitted = (string) $post->post_date_gmt;
			if ( '' === $submitted || '0000-00-00 00:00:00' === $submitted ) {
				$submitted = (string) $post->post_date;
			}
			$event_stored = '' !== $reviewed ? $reviewed : $submitted;
			$event_date   = self::et_date_of_stored( $event_stored );
			$in_range     = ( $event_date >= $from && $event_date <= $to ) || ( $work_date >= $from && $work_date <= $to );
			if ( ! $in_range ) {
				continue;
			}
			$deleted = '1' === (string) get_post_meta( $post->ID, 'css_tc_deleted', true );
			$missing = '1' === (string) get_post_meta( $post->ID, 'css_tc_missing', true );
			if ( $manager ) {
				$kind = $deleted ? 'Manager deleted shift' : ( $missing ? 'Manager added shift' : 'Manager edited shift' );
			} else {
				$kind = 'Employee correction request (' . $status . ')';
			}
			$reviewer = (int) get_post_meta( $post->ID, 'css_tc_reviewer_id', true );
			$uid      = (int) $post->post_author;
			$dept     = '';
			$od       = (int) get_post_meta( $post->ID, 'css_tc_original_department', true );
			$pd       = (int) get_post_meta( $post->ID, 'css_tc_proposed_department', true );
			if ( $od !== $pd && ( $od > 0 || $pd > 0 ) ) {
				$org  = css_tc_addon()->organization;
				$dept = 'department: ' . ( $od > 0 ? $org->label( $od ) : 'not set' ) . ' -> ' . ( $pd > 0 ? $org->label( $pd ) : 'not set' );
			}
			$note = trim( (string) get_post_meta( $post->ID, 'css_tc_review_note', true ) );
			$why  = trim( (string) get_post_meta( $post->ID, 'css_tc_reason', true ) );
			$rows[] = array(
				'sort'         => $event_stored,
				'kind'         => $kind,
				'status'       => $manager ? 'applied' : $status,
				'employee_id'  => $uid,
				'employee'     => self::name( $uid ),
				'work_date'    => $work_date,
				'shift_id'     => (int) get_post_meta( $post->ID, 'css_tc_shift_id', true ),
				'applied_id'   => (int) get_post_meta( $post->ID, 'css_tc_applied_shift_id', true ),
				'original_in'  => self::et_from_stored( (string) get_post_meta( $post->ID, 'css_tc_original_in', true ) ),
				'original_out' => self::et_from_stored( (string) get_post_meta( $post->ID, 'css_tc_original_out', true ) ),
				'new_in'       => self::et_from_stored( (string) get_post_meta( $post->ID, 'css_tc_proposed_in', true ) ),
				'new_out'      => self::et_from_stored( (string) get_post_meta( $post->ID, 'css_tc_proposed_out', true ) ),
				'submitted_by' => $manager ? '' : self::name( $uid ),
				'submitted_at' => self::et_from_stored( $submitted ),
				'edited_by'    => $reviewer > 0 ? self::name( $reviewer ) : '',
				'edited_at'    => '' !== $reviewed ? self::et_from_stored( $reviewed ) : '',
				'note'         => trim( ( '' !== $why && ! $manager ? $why : '' ) . ( '' !== $note ? ( '' !== $why && ! $manager ? ' | ' : '' ) . $note : '' ) . ( '' !== $dept ? ' ' . $dept : '' ) ),
				'record_id'    => (int) $post->ID,
			);
		}

		$log = get_option( self::EDIT_LOG_OPTION, array() );
		foreach ( is_array( $log ) ? $log : array() as $e ) {
			if ( ! is_array( $e ) ) {
				continue;
			}
			$ts = (int) ( $e['time'] ?? 0 );
			$d  = self::et_date_of_ts( $ts );
			$wd = self::et_date_of_stored( (string) ( $e['old'] ?? '' ) );
			if ( ! ( ( $d >= $from && $d <= $to ) || ( '' !== $wd && $wd >= $from && $wd <= $to ) ) ) {
				continue;
			}
			$action = (string) ( $e['action'] ?? '' );
			$labels = array(
				'clock_in_changed'  => 'Outside edit: clock-in changed',
				'clock_out_changed' => 'Outside edit: clock-out changed',
				'shift_deleted'     => 'Outside edit: shift deleted',
			);
			$actor  = (int) ( $e['actor_id'] ?? 0 );
			$uid    = (int) ( $e['employee_id'] ?? 0 );
			$is_in  = 'clock_out_changed' !== $action;
			$rows[] = array(
				'sort'         => gmdate( 'Y-m-d H:i:s', $ts ),
				'kind'         => isset( $labels[ $action ] ) ? $labels[ $action ] : 'Outside edit',
				'status'       => 'applied',
				'employee_id'  => $uid,
				'employee'     => self::name( $uid ),
				'work_date'    => $wd,
				'shift_id'     => (int) ( $e['shift_id'] ?? 0 ),
				'applied_id'   => 0,
				'original_in'  => $is_in ? self::et_from_stored( (string) ( $e['old'] ?? '' ) ) : '',
				'original_out' => 'clock_out_changed' === $action ? self::et_from_stored( (string) ( $e['old'] ?? '' ) ) : ( 'shift_deleted' === $action ? self::et_from_stored( (string) ( $e['old_out'] ?? '' ) ) : '' ),
				'new_in'       => 'clock_in_changed' === $action ? self::et_from_stored( (string) ( $e['new'] ?? '' ) ) : '',
				'new_out'      => 'clock_out_changed' === $action ? self::et_from_stored( (string) ( $e['new'] ?? '' ) ) : '',
				'submitted_by' => '',
				'submitted_at' => '',
				'edited_by'    => $actor > 0 ? self::name( $actor ) : '(not logged in)',
				'edited_at'    => self::et_from_ts( $ts ),
				'note'         => 'via ' . (string) ( $e['via'] ?? '' ),
				'record_id'    => 0,
			);
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return strcmp( $a['sort'], $b['sort'] );
			}
		);
		return $rows;
	}

	/**
	 * Time off entries whose leave date is in the range, or that were
	 * requested or decided during the range.
	 *
	 * @param int    $start_ts Start.
	 * @param int    $end_ts   End exclusive.
	 * @param string $from     Y-m-d.
	 * @param string $to       Y-m-d.
	 * @return array<int,array<string,mixed>>
	 */
	private function time_off( $start_ts, $end_ts, $from, $to ) {
		$rows = array();
		foreach ( css_tc_addon()->leave->records( 0, '', '', array() ) as $r ) {
			$req = (int) $r['requested_at'];
			$dec = (int) $r['decided_at'];
			$in  = ( $r['date'] >= $from && $r['date'] <= $to )
				|| ( $req >= $start_ts && $req < $end_ts )
				|| ( $dec >= $start_ts && $dec < $end_ts );
			if ( ! $in ) {
				continue;
			}
			$rows[] = array(
				'leave_date'   => (string) $r['date'],
				'employee_id'  => (int) $r['user_id'],
				'employee'     => self::name( (int) $r['user_id'] ),
				'type'         => Css_Tc_Leave::label( (string) $r['type'] ),
				'status'       => (string) $r['status'],
				'hours'        => Css_Tc_Time::decimal_from_seconds( (int) $r['seconds'] ),
				'source'       => (string) $r['source'],
				'requested_by' => (int) $r['requested_by'] > 0 ? self::name( (int) $r['requested_by'] ) : '',
				'requested_at' => self::et_from_ts( $req ),
				'decided_by'   => (int) $r['decided_by'] > 0 ? self::name( (int) $r['decided_by'] ) : '',
				'decided_at'   => self::et_from_ts( $dec ),
				'note'         => trim( (string) $r['note'] . ( '' !== (string) $r['reason'] ? ' | ' . (string) $r['reason'] : '' ) ),
				'record_id'    => (int) $r['id'],
			);
		}
		return $rows;
	}

	/**
	 * Failed PINs, lockouts and office-gate refusals from the 1.12.4 log.
	 *
	 * @param int $start_ts Start.
	 * @param int $end_ts   End exclusive.
	 * @return array<int,array<string,mixed>>
	 */
	private function attempts( $start_ts, $end_ts ) {
		$labels = array(
			'bad_pin'     => 'Wrong PIN',
			'pin_lockout' => 'PIN lockout started',
			'locked'      => 'Attempt while locked out',
			'off_network' => 'Refused by office IP gate',
			'bad_token'   => 'Wrong activity report token',
			'token_lock'  => 'Activity report token lockout',
		);
		$rows = array();
		foreach ( css_tc_addon()->pins->attempt_log() as $a ) {
			$ts = (int) ( $a['time'] ?? 0 );
			if ( $ts < $start_ts || $ts >= $end_ts ) {
				continue;
			}
			$kind   = (string) ( $a['kind'] ?? '' );
			$rows[] = array(
				'sort'   => $ts,
				'time'   => self::et_from_ts( $ts ),
				'date'   => self::et_date_of_ts( $ts ),
				'ip'     => (string) ( $a['ip'] ?? '' ),
				'kind'   => isset( $labels[ $kind ] ) ? $labels[ $kind ] : $kind,
				'action' => (string) ( $a['action'] ?? '' ),
				'detail' => (string) ( $a['detail'] ?? '' ),
			);
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['sort'] - $b['sort'];
			}
		);
		return $rows;
	}

	/**
	 * Per-employee daily totals and range totals, decimal hours.
	 * Regular is worked time; Holiday and PTO are separate; Sick is listed too.
	 *
	 * @param string            $from      Y-m-d.
	 * @param string            $to        Y-m-d.
	 * @param array<int,string> $employees Employees.
	 * @return array<int,array<string,mixed>>
	 */
	private function totals( $from, $to, $employees ) {
		$pp      = css_tc_addon()->pay_periods;
		$periods = array();
		$cursor  = $from;
		$guard   = 0;
		while ( $cursor <= $to && $guard < 60 ) {
			$p = $pp->period_for_date( $cursor );
			if ( ! $p ) {
				break;
			}
			$periods[ $p['start'] ] = $p;
			$cursor = css_tc_addon()->time->shift_date( (string) $p['end'], 1 );
			++$guard;
		}

		$out = array();
		foreach ( $employees as $uid => $ename ) {
			$daily = array();
			$d     = $from;
			while ( $d <= $to ) {
				$daily[ $d ] = array(
					'regular' => 0,
					'holiday' => 0,
					'pto'     => 0,
					'sick'    => 0,
					'flags'   => array(),
				);
				$d = css_tc_addon()->time->shift_date( $d, 1 );
			}
			foreach ( $periods as $p ) {
				$sheet = css_tc_addon()->timecard->build( (int) $uid, $p );
				foreach ( $sheet['weeks'] as $week ) {
					foreach ( $week['days'] as $day ) {
						$date = (string) $day['date'];
						if ( ! isset( $daily[ $date ] ) ) {
							continue;
						}
						$daily[ $date ]['regular'] += (int) $day['seconds'];
						$daily[ $date ]['holiday'] += (int) ( $day['holiday_seconds'] ?? 0 );
						if ( ! empty( $day['status_label'] ) ) {
							$daily[ $date ]['flags'][] = (string) $day['status_label'];
						}
						if ( ! empty( $day['missed_lunch'] ) ) {
							$daily[ $date ]['flags'][] = 'no lunch recorded';
						}
						if ( ! empty( $day['pending_count'] ) ) {
							$daily[ $date ]['flags'][] = 'pending correction';
						}
					}
				}
			}
			foreach ( css_tc_addon()->leave->records( (int) $uid, $from, $to, array( 'approved' ) ) as $r ) {
				if ( ! isset( $daily[ $r['date'] ] ) ) {
					continue;
				}
				if ( 'holiday' === $r['type'] ) {
					$daily[ $r['date'] ]['holiday'] += (int) $r['seconds'];
				} elseif ( 'pto' === $r['type'] ) {
					$daily[ $r['date'] ]['pto'] += (int) $r['seconds'];
				} elseif ( 'sick' === $r['type'] ) {
					$daily[ $r['date'] ]['sick'] += (int) $r['seconds'];
				}
			}
			$sum = array(
				'regular' => 0,
				'holiday' => 0,
				'pto'     => 0,
				'sick'    => 0,
			);
			foreach ( $daily as $vals ) {
				foreach ( $sum as $k => $v ) {
					$sum[ $k ] += $vals[ $k ];
				}
			}
			$out[] = array(
				'employee_id' => (int) $uid,
				'employee'    => $ename,
				'daily'       => $daily,
				'total'       => $sum,
			);
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* CSV                                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * @return string[]
	 */
	public static function csv_header() {
		return array(
			'Section',
			'Date',
			'Time (ET)',
			'Employee ID',
			'Employee',
			'Event',
			'Shift ID',
			'Source IP',
			'Location',
			'Worked in',
			'Source',
			'Flags',
			'Status',
			'Original clock in (ET)',
			'Original clock out (ET)',
			'New clock in (ET)',
			'New clock out (ET)',
			'Submitted by',
			'Submitted at (ET)',
			'Edited/decided by',
			'Edited/decided at (ET)',
			'Detail',
			'Regular (hours)',
			'Holiday (hours)',
			'PTO (hours)',
			'Sick (hours)',
			'Total paid (hours)',
			'Record ID',
		);
	}

	/**
	 * @param array<string,mixed> $vals Column => value.
	 * @return string[]
	 */
	private static function line( $vals ) {
		$map = array(
			'section'      => 0,
			'date'         => 1,
			'time'         => 2,
			'employee_id'  => 3,
			'employee'     => 4,
			'event'        => 5,
			'shift_id'     => 6,
			'ip'           => 7,
			'location'     => 8,
			'worked_in'    => 9,
			'source'       => 10,
			'flags'        => 11,
			'status'       => 12,
			'original_in'  => 13,
			'original_out' => 14,
			'new_in'       => 15,
			'new_out'      => 16,
			'submitted_by' => 17,
			'submitted_at' => 18,
			'by'           => 19,
			'at'           => 20,
			'detail'       => 21,
			'regular'      => 22,
			'holiday'      => 23,
			'pto'          => 24,
			'sick'         => 25,
			'total'        => 26,
			'record_id'    => 27,
		);
		$line = array_fill( 0, 28, '' );
		foreach ( $vals as $k => $v ) {
			if ( isset( $map[ $k ] ) ) {
				$line[ $map[ $k ] ] = (string) $v;
			}
		}
		return $line;
	}

	/**
	 * @param array<string,int> $s Seconds by code.
	 * @return array<string,string>
	 */
	private static function hours_cells( $s ) {
		$total = (int) $s['regular'] + (int) $s['holiday'] + (int) $s['pto'] + (int) $s['sick'];
		return array(
			'regular' => Css_Tc_Time::decimal_from_seconds( (int) $s['regular'] ),
			'holiday' => Css_Tc_Time::decimal_from_seconds( (int) $s['holiday'] ),
			'pto'     => Css_Tc_Time::decimal_from_seconds( (int) $s['pto'] ),
			'sick'    => Css_Tc_Time::decimal_from_seconds( (int) $s['sick'] ),
			'total'   => Css_Tc_Time::decimal_from_seconds( $total ),
		);
	}

	/**
	 * CSV lines (arrays of cells), header first.
	 *
	 * @param array<string,mixed> $report Report from build().
	 * @return array<int,string[]>
	 */
	public static function csv_lines( $report ) {
		$lines   = array( self::csv_header() );
		$lines[] = self::line(
			array(
				'section' => 'Report',
				'date'    => $report['from'],
				'detail'  => 'Activity report ' . $report['from'] . ' to ' . $report['to'] . ' (' . $report['timezone'] . '), generated ' . $report['generated_at'] . ' ET',
			)
		);
		foreach ( $report['punches'] as $p ) {
			$lines[] = self::line(
				array(
					'section'     => 'Punch',
					'date'        => $p['date'],
					'time'        => $p['time'],
					'employee_id' => $p['employee_id'],
					'employee'    => $p['employee'],
					'event'       => 'Clock ' . $p['punch'],
					'shift_id'    => $p['shift_id'],
					'ip'          => $p['ip'],
					'location'    => $p['location'],
					'worked_in'   => $p['worked_in'],
					'source'      => $p['source'],
					'flags'       => trim( $p['flags'] . ( 'yes' === $p['edited'] ? ( '' !== $p['flags'] ? '; ' : '' ) . 'edited/corrected' : '' ) ),
				)
			);
		}
		foreach ( $report['edits'] as $e ) {
			$lines[] = self::line(
				array(
					'section'      => 'Timecard edit',
					'date'         => $e['work_date'],
					'employee_id'  => $e['employee_id'],
					'employee'     => $e['employee'],
					'event'        => $e['kind'],
					'shift_id'     => $e['shift_id'] > 0 ? $e['shift_id'] : $e['applied_id'],
					'status'       => $e['status'],
					'original_in'  => $e['original_in'],
					'original_out' => $e['original_out'],
					'new_in'       => $e['new_in'],
					'new_out'      => $e['new_out'],
					'submitted_by' => $e['submitted_by'],
					'submitted_at' => $e['submitted_at'],
					'by'           => $e['edited_by'],
					'at'           => $e['edited_at'],
					'detail'       => $e['note'],
					'record_id'    => $e['record_id'],
				)
			);
		}
		foreach ( $report['time_off'] as $t ) {
			$lines[] = self::line(
				array(
					'section'      => 'Time off',
					'date'         => $t['leave_date'],
					'employee_id'  => $t['employee_id'],
					'employee'     => $t['employee'],
					'event'        => $t['type'],
					'status'       => $t['status'],
					'source'       => $t['source'],
					'submitted_by' => $t['requested_by'],
					'submitted_at' => $t['requested_at'],
					'by'           => $t['decided_by'],
					'at'           => $t['decided_at'],
					'detail'       => $t['note'],
					'pto'          => 'PTO' === $t['type'] ? $t['hours'] : '',
					'sick'         => 'Sick' === $t['type'] ? $t['hours'] : '',
					'holiday'      => 'Holiday' === $t['type'] ? $t['hours'] : '',
					'record_id'    => $t['record_id'],
				)
			);
		}
		foreach ( $report['attempts'] as $a ) {
			$lines[] = self::line(
				array(
					'section' => 'Kiosk attempt',
					'date'    => $a['date'],
					'time'    => $a['time'],
					'event'   => $a['kind'],
					'ip'      => $a['ip'],
					'source'  => $a['action'],
					'detail'  => $a['detail'],
				)
			);
		}
		foreach ( $report['totals'] as $emp ) {
			foreach ( $emp['daily'] as $date => $vals ) {
				$lines[] = self::line(
					array_merge(
						array(
							'section'     => 'Daily total',
							'date'        => $date,
							'employee_id' => $emp['employee_id'],
							'employee'    => $emp['employee'],
							'flags'       => implode( '; ', array_unique( $vals['flags'] ) ),
						),
						self::hours_cells( $vals )
					)
				);
			}
			$lines[] = self::line(
				array_merge(
					array(
						'section'     => 'Range total',
						'date'        => $report['from'],
						'employee_id' => $emp['employee_id'],
						'employee'    => $emp['employee'],
						'detail'      => $report['from'] . ' to ' . $report['to'],
					),
					self::hours_cells( $emp['total'] )
				)
			);
		}
		return $lines;
	}

	/**
	 * @param array<string,mixed> $report Report.
	 * @return string CSV text with UTF-8 BOM.
	 */
	public static function csv_string( $report ) {
		$fh = fopen( 'php://temp', 'w+' );
		fwrite( $fh, "\xEF\xBB\xBF" );
		foreach ( self::csv_lines( $report ) as $line ) {
			fputcsv( $fh, array_map( array( 'Css_Tc_Reports', 'csv_cell' ), $line ), ',', '"', '' );
		}
		rewind( $fh );
		$csv = stream_get_contents( $fh );
		fclose( $fh );
		return (string) $csv;
	}

	/**
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return string
	 */
	public static function filename( $from, $to ) {
		return 'timeclock-activity-' . $from . ( $from !== $to ? '-to-' . $to : '' ) . '.csv';
	}

	/* ------------------------------------------------------------------ */
	/* Admin screen                                                        */
	/* ------------------------------------------------------------------ */

	/**
	 * @return bool
	 */
	public static function may_view() {
		return Css_Tc_Reports::user_may_view( current_user_can( Css_Tc_Plugin::MANAGE_CAP ), current_user_can( 'manage_options' ) );
	}

	/**
	 * @param array<string,mixed> $range Range.
	 * @return string
	 */
	public static function csv_url( $range ) {
		$args = array( 'action' => self::CSV_ACTION );
		if ( '' !== $range['period'] ) {
			$args['period'] = $range['period'];
		} else {
			$args['from'] = $range['from'];
			$args['to']   = $range['to'];
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::CSV_ACTION );
	}

	/**
	 * USOTC -> Reports -> Activity tab.
	 *
	 * @return void
	 */
	public function render_tab() {
		if ( ! self::may_view() ) {
			wp_die( esc_html__( 'You do not have permission to view timeclock reports.', 'css-timeclock-addon' ), '', array( 'response' => 403 ) );
		}
		$src = wp_unslash( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// The Reports period dropdown sends a pay period start date.
		if ( empty( $src['from'] ) && empty( $src['to'] ) && empty( $src['range'] ) && ! empty( $src['activity_period'] ) && self::valid_date( (string) $src['activity_period'] ) ) {
			$p = css_tc_addon()->pay_periods->period_by_start( (string) $src['activity_period'] );
			if ( $p ) {
				$src['from'] = (string) $p['start'];
				$src['to']   = (string) $p['end'];
			}
		}
		if ( isset( $src['range'] ) && in_array( $src['range'], array( 'yesterday', 'current', 'previous' ), true ) ) {
			if ( 'yesterday' === $src['range'] ) {
				unset( $src['from'], $src['to'], $src['period'] );
			} else {
				$src['period'] = $src['range'];
			}
		}
		$range = self::resolve_range( $src );
		$error = '';
		if ( is_wp_error( $range ) ) {
			$error = $range->get_error_message();
			$range = self::resolve_range( array() );
		}
		$report  = $this->build( $range['from'], $range['to'] );
		$csv_url = self::csv_url( $range );
		$periods = css_tc_addon()->pay_periods->dropdown_periods( 12 );
		include CSS_TC_ADDON_DIR . 'admin/views/activity-report.php';
	}

	/**
	 * CSV download for logged-in managers.
	 *
	 * @return void
	 */
	public function download_csv() {
		if ( ! self::may_view() ) {
			wp_die( esc_html__( 'You do not have permission to download timeclock reports.', 'css-timeclock-addon' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CSV_ACTION );
		$range = self::resolve_range( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_wp_error( $range ) ) {
			wp_die( esc_html( $range->get_error_message() ), '', array( 'response' => 400 ) );
		}
		$report = $this->build( $range['from'], $range['to'] );
		self::send_no_cache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . self::filename( $range['from'], $range['to'] ) . '"' );
		echo self::csv_string( $report ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Token                                                               */
	/* ------------------------------------------------------------------ */

	/**
	 * @return string
	 */
	public static function generate_token() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Current token, created on first use.
	 *
	 * @return string
	 */
	public static function token() {
		$t = get_option( self::TOKEN_OPTION, '' );
		if ( ! is_string( $t ) || strlen( $t ) < 32 ) {
			$t = self::generate_token();
			update_option( self::TOKEN_OPTION, $t, false );
		}
		return $t;
	}

	/**
	 * Replace the token. Old token stops working at once.
	 *
	 * @return string
	 */
	public static function regenerate_token() {
		$t = self::generate_token();
		update_option( self::TOKEN_OPTION, $t, false );
		return $t;
	}

	/**
	 * TC-Config: regenerate button (administrators only).
	 *
	 * @return void
	 */
	public function handle_token_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only administrators can change the report token.', 'css-timeclock-addon' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::TOKEN_ACTION );
		self::regenerate_token();
		wp_safe_redirect( add_query_arg( 'css_tc_token_new', '1', Css_Tc_Admin::settings_url() ) . '#css-tc-activity-token' );
		exit;
	}

	/**
	 * Token supplied with a REST request: Authorization: Bearer, then
	 * X-CSS-TC-Token header. Not accepted in the URL, so it is not written
	 * to access logs.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	public static function request_token( $request ) {
		$auth = (string) $request->get_header( 'authorization' );
		if ( '' === $auth && isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
			$auth = (string) wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		}
		if ( preg_match( '/^\s*Bearer\s+(\S+)\s*$/i', $auth, $m ) ) {
			return (string) $m[1];
		}
		$h = (string) $request->get_header( 'x_css_tc_token' );
		return trim( $h );
	}

	/**
	 * @param string $ip Client IP.
	 * @return string
	 */
	private static function fail_key( $ip ) {
		return substr( sha1( (string) $ip ), 0, 16 );
	}

	/**
	 * REST permission: valid token, with a lockout for bad tokens.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function rest_permission( $request ) {
		// WordPress runs the permission callback twice per request (dispatch, then
		// rest_send_allow_header), so reuse the first decision instead of counting twice.
		static $decided = null;
		if ( null !== $decided ) {
			return $decided;
		}
		$decided = self::check_token( $request );
		return $decided;
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	private static function check_token( $request ) {
		$ip    = css_tc_addon()->pins->client_ip();
		$key   = self::fail_key( $ip );
		$all   = get_option( self::FAIL_OPTION, array() );
		$all   = is_array( $all ) ? $all : array();
		$now   = time();
		$state = isset( $all[ $key ] ) && is_array( $all[ $key ] ) ? $all[ $key ] : array(
			'fails'  => 0,
			'start'  => 0,
			'locked' => 0,
		);

		if ( (int) $state['locked'] > $now ) {
			return new WP_Error( 'css_tc_report_locked', 'Too many wrong tokens. Try again later.', array( 'status' => 429 ) );
		}

		$given  = self::request_token( $request );
		$stored = (string) get_option( self::TOKEN_OPTION, '' );
		if ( strlen( $stored ) >= 32 && '' !== $given && hash_equals( $stored, $given ) ) {
			if ( isset( $all[ $key ] ) ) {
				unset( $all[ $key ] );
				update_option( self::FAIL_OPTION, $all, false );
			}
			return true;
		}

		// Count this failure inside a fixed 10-minute window.
		if ( (int) $state['fails'] < 1 || ( $now - (int) $state['start'] ) >= self::FAIL_WINDOW ) {
			$state['fails'] = 0;
			$state['start'] = $now;
		}
		++$state['fails'];
		$state['locked'] = 0;
		css_tc_addon()->pins->log_attempt( 'bad_token', 'activity-report', '' === $given ? 'no token sent' : 'wrong token', $ip );
		if ( (int) $state['fails'] >= self::FAIL_MAX ) {
			$state['locked'] = $now + self::LOCK_SECONDS;
			$state['fails']  = 0;
			css_tc_addon()->pins->log_attempt( 'token_lock', 'activity-report', self::FAIL_MAX . ' wrong tokens; locked for ' . self::LOCK_SECONDS . ' s', $ip );
		}
		// Drop stale entries.
		foreach ( $all as $k => $s ) {
			if ( (int) ( $s['locked'] ?? 0 ) < $now && ( $now - (int) ( $s['start'] ?? 0 ) ) > DAY_IN_SECONDS ) {
				unset( $all[ $k ] );
			}
		}
		$all[ $key ] = $state;
		update_option( self::FAIL_OPTION, $all, false );

		if ( (int) $state['locked'] > $now ) {
			return new WP_Error( 'css_tc_report_locked', 'Too many wrong tokens. Try again later.', array( 'status' => 429 ) );
		}
		return new WP_Error( 'css_tc_report_forbidden', 'A valid report token is required.', array( 'status' => 401 ) );
	}

	/**
	 * @return void
	 */
	public function register_rest() {
		register_rest_route(
			self::REST_NS,
			self::REST_ROUTE,
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
				'callback'            => array( $this, 'rest_report' ),
				'args'                => array(
					'from'   => array( 'type' => 'string', 'required' => false ),
					'to'     => array( 'type' => 'string', 'required' => false ),
					'period' => array( 'type' => 'string', 'required' => false ),
					'format' => array( 'type' => 'string', 'required' => false ),
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function rest_report( $request ) {
		$range = self::resolve_range(
			array(
				'from'   => (string) $request->get_param( 'from' ),
				'to'     => (string) $request->get_param( 'to' ),
				'period' => (string) $request->get_param( 'period' ),
			)
		);
		if ( is_wp_error( $range ) ) {
			return $range;
		}
		$format = strtolower( (string) $request->get_param( 'format' ) );
		$report = $this->build( $range['from'], $range['to'] );
		if ( 'json' === $format ) {
			$response = new WP_REST_Response( $report, 200 );
		} else {
			$response = new WP_REST_Response( self::csv_string( $report ), 200 );
			$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
			$response->header( 'Content-Disposition', 'attachment; filename="' . self::filename( $range['from'], $range['to'] ) . '"' );
		}
		self::add_no_cache( $response );
		return $response;
	}

	/**
	 * @param WP_REST_Response $response Response.
	 * @return void
	 */
	private static function add_no_cache( $response ) {
		$response->header( 'Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0' );
		$response->header( 'CDN-Cache-Control', 'no-store' );
		$response->header( 'Cloudflare-CDN-Cache-Control', 'no-store' );
		$response->header( 'X-Robots-Tag', 'noindex, nofollow' );
	}

	/**
	 * Send CSV as plain text. By default the REST server JSON-encodes a string
	 * response, which would wrap the CSV in quotes.
	 *
	 * @param bool             $served  Whether served.
	 * @param WP_HTTP_Response $result  Response.
	 * @param WP_REST_Request  $request Request.
	 * @param WP_REST_Server   $server  Server.
	 * @return bool
	 */
	public static function rest_serve_csv( $served, $result, $request, $server ) {
		unset( $server );
		if ( $served || ! is_object( $request ) || ! is_object( $result ) ) {
			return $served;
		}
		if ( '/' . self::REST_NS . self::REST_ROUTE !== (string) $request->get_route() ) {
			return $served;
		}
		$data = $result->get_data();
		if ( ! is_string( $data ) || 200 !== (int) $result->get_status() ) {
			return $served;
		}
		echo $data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		return true;
	}

	/**
	 * No-cache on every response of this route, errors included.
	 *
	 * @param WP_HTTP_Response $response Response.
	 * @param WP_REST_Server   $server   Server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_HTTP_Response
	 */
	public static function rest_no_cache( $response, $server, $request ) {
		unset( $server );
		if ( is_object( $request ) && false !== strpos( (string) $request->get_route(), '/' . self::REST_NS . self::REST_ROUTE ) && is_object( $response ) && method_exists( $response, 'header' ) ) {
			self::add_no_cache( $response );
		}
		return $response;
	}

	/**
	 * @return void
	 */
	private static function send_no_cache_headers() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true );
		header( 'CDN-Cache-Control: no-store', true );
		header( 'Cloudflare-CDN-Cache-Control: no-store', true );
	}
}

<?php
/**
 * Prebuilt manager reports. Replaces AIO Lite's Reports screen, which prints
 * the stored UTC digits as if they were local time.
 *
 * Reports:
 *   - Pay period summary: hours per employee (Regular, Overtime, other codes,
 *     per-week totals) with items that need attention, plus department totals.
 *   - Shift detail: every shift in the period, in the site timezone, with
 *     clock-in/out IP addresses and flags.
 * Both download as CSV.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Report builder, screen, and CSV export.
 */
class Css_Tc_Reports {

	const PAGE_SLUG  = 'css-tc-reports';
	const AIO_SLUG   = 'aio-reports-sub';
	const CSV_ACTION = 'css_tc_report_csv';
	const NONE_DEPT  = '_none';

	/**
	 * @return void
	 */
	public function register_hooks() {
		// After AIO's admin_menu callback (priority 10) has created aio-tc-lite,
		// so this page's hook name matches the one WordPress checks on view.
		// Before organize_menu (1001), which places the single Reports link.
		add_action( 'admin_menu', array( $this, 'add_menu' ), 1000 );
		add_action( 'admin_post_' . self::CSV_ACTION, array( $this, 'download_csv' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Parent slug a Time Clock Admin can open.
	 *
	 * AIO's top-level menu is aio-tc-lite (edit_posts). Settings
	 * (options-general.php) requires manage_options, which that role does not have.
	 *
	 * @param bool $aio_active AIO is loaded.
	 * @return string
	 */
	public static function menu_parent( $aio_active ) {
		return $aio_active ? 'aio-tc-lite' : 'options-general.php';
	}

	/**
	 * One capability for add_submenu_page. WordPress stores that string and
	 * checks it again when the page opens. Time Clock Admin has css_tc_manage
	 * and not manage_options; an administrator may have only manage_options.
	 *
	 * @param bool $can_manage_cap     User has css_tc_manage.
	 * @param bool $can_manage_options User has manage_options.
	 * @return string
	 */
	public static function menu_capability( $can_manage_cap, $can_manage_options ) {
		if ( $can_manage_cap ) {
			return Css_Tc_Plugin::MANAGE_CAP;
		}
		if ( $can_manage_options ) {
			return 'manage_options';
		}
		return 'do_not_allow';
	}

	/**
	 * Hook names WordPress may look up for this screen. Registering only the
	 * name computed before AIO's menu exists (admin_page_…) makes the real
	 * check (time-clock-lite_page_…) fail with "Sorry, you are not allowed".
	 *
	 * @param string $parent      Parent slug.
	 * @param string $parent_hook admin_page_hooks value for that parent, or ''.
	 * @return string[]
	 */
	public static function screen_hooks( $parent, $parent_hook = '' ) {
		$types = array( 'admin', 'toplevel', 'settings' );
		if ( 'aio-tc-lite' === $parent ) {
			$types[] = 'time-clock-lite';
		}
		if ( '' !== (string) $parent_hook ) {
			$types[] = (string) $parent_hook;
		}
		$hooks = array();
		foreach ( array_values( array_unique( $types ) ) as $type ) {
			$hooks[] = $type . '_page_' . self::PAGE_SLUG;
		}
		return $hooks;
	}

	/**
	 * Which Reports slug to show. Prefer this add-on's page. Keep AIO's slug
	 * only when ours was not registered, so the menu never lists both.
	 *
	 * @param string[] $slugs Submenu slugs present for this user.
	 * @return string
	 */
	public static function visible_reports_slug( $slugs ) {
		$slugs = array_map( 'strval', (array) $slugs );
		if ( in_array( self::PAGE_SLUG, $slugs, true ) ) {
			return self::PAGE_SLUG;
		}
		if ( in_array( self::AIO_SLUG, $slugs, true ) ) {
			return self::AIO_SLUG;
		}
		return '';
	}

	/**
	 * True when this user may open Reports or download a reports CSV.
	 *
	 * @param bool $can_manage_cap     User has css_tc_manage.
	 * @param bool $can_manage_options User has manage_options.
	 * @return bool
	 */
	public static function user_may_view( $can_manage_cap, $can_manage_options ) {
		return (bool) $can_manage_cap || (bool) $can_manage_options;
	}

	/**
	 * Register css-tc-reports for css_tc_manage or manage_options, under a
	 * parent that role can open. Also keep aio-reports-sub rendering this
	 * screen so older links still work, without a second menu item.
	 *
	 * @return void
	 */
	public function add_menu() {
		$aio = Css_Tc_Plugin::aio_is_active();
		if ( $aio ) {
			$this->adopt_aio_reports_screen();
		}
		$can_cap  = current_user_can( Css_Tc_Plugin::MANAGE_CAP );
		$can_opts = current_user_can( 'manage_options' );
		if ( ! self::user_may_view( $can_cap, $can_opts ) ) {
			return;
		}

		$parent = self::menu_parent( $aio );
		$cap    = self::menu_capability( $can_cap, $can_opts );
		// No AIO menu, and this user cannot open Settings. Give them a
		// top-level page whose capability is css_tc_manage.
		if ( ! $aio && ! $can_opts ) {
			add_menu_page(
				__( 'Reports', 'css-timeclock-addon' ),
				__( 'Reports', 'css-timeclock-addon' ),
				$cap,
				self::PAGE_SLUG,
				array( $this, 'render' ),
				'dashicons-media-spreadsheet',
				58
			);
			$this->bind_screen_hooks( self::PAGE_SLUG );
			return;
		}

		add_submenu_page(
			$parent,
			__( 'Reports', 'css-timeclock-addon' ),
			__( 'Reports', 'css-timeclock-addon' ),
			$cap,
			self::PAGE_SLUG,
			array( $this, 'render' )
		);
		$this->bind_screen_hooks( $parent );
	}

	/**
	 * Point AIO's Reports slug at this screen. The menu hides that slug.
	 *
	 * @return void
	 */
	private function adopt_aio_reports_screen() {
		if ( ! function_exists( 'get_plugin_page_hookname' ) ) {
			return;
		}
		$hook = get_plugin_page_hookname( self::AIO_SLUG, 'aio-tc-lite' );
		if ( '' === $hook || ! has_action( $hook ) ) {
			return;
		}
		remove_all_actions( $hook );
		add_action( $hook, array( $this, 'render' ) );
	}

	/**
	 * Attach the screen to every hook name WordPress might check.
	 *
	 * @param string $parent Parent slug passed to add_submenu_page.
	 * @return void
	 */
	private function bind_screen_hooks( $parent ) {
		global $_registered_pages, $admin_page_hooks;
		$parent_hook = '';
		if ( is_array( $admin_page_hooks ) && isset( $admin_page_hooks[ $parent ] ) ) {
			$parent_hook = (string) $admin_page_hooks[ $parent ];
		}
		if ( ! is_array( $_registered_pages ) ) {
			$_registered_pages = array();
		}
		foreach ( self::screen_hooks( $parent, $parent_hook ) as $hook ) {
			remove_action( $hook, array( $this, 'render' ) );
			add_action( $hook, array( $this, 'render' ) );
			$_registered_pages[ $hook ] = true;
		}
	}

	/**
	 * @param string $hook Admin hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		$hook = (string) $hook;
		if ( false === strpos( $hook, self::AIO_SLUG ) && false === strpos( $hook, self::PAGE_SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'css-tc-admin', CSS_TC_ADDON_URL . 'admin/css/admin.css', array(), CSS_TC_ADDON_ASSET_VERSION );
	}

	/**
	 * Department terms, slug => name.
	 *
	 * @return array<string,string>
	 */
	public function departments() {
		if ( ! taxonomy_exists( 'department' ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'department',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		$out = array();
		foreach ( $terms as $term ) {
			$out[ (string) $term->slug ] = (string) $term->name;
		}
		return $out;
	}

	/**
	 * Employees, sorted by name, optionally limited to one department slug
	 * (or NONE_DEPT for employees without one).
	 *
	 * @param string $department Department slug, NONE_DEPT, or ''.
	 * @return WP_User[]
	 */
	public function employees( $department = '' ) {
		$employees = css_tc_addon()->employees->list_for_admin();
		$list      = array();
		foreach ( $employees as $user ) {
			if ( '' !== $department ) {
				$slugs = $this->department_slugs( (int) $user->ID );
				if ( self::NONE_DEPT === $department ? ! empty( $slugs ) : ! in_array( $department, $slugs, true ) ) {
					continue;
				}
			}
			$list[] = $user;
		}
		usort(
			$list,
			static function ( $a, $b ) {
				return strcasecmp(
					css_tc_addon()->employees->display_name( (int) $a->ID ),
					css_tc_addon()->employees->display_name( (int) $b->ID )
				);
			}
		);
		return $list;
	}

	/**
	 * @param int $user_id User.
	 * @return string[]
	 */
	private function department_slugs( $user_id ) {
		if ( ! taxonomy_exists( 'department' ) ) {
			return array();
		}
		$slugs = wp_get_object_terms( (int) $user_id, 'department', array( 'fields' => 'slugs' ) );
		return is_wp_error( $slugs ) ? array() : array_map( 'strval', $slugs );
	}

	/**
	 * Hours per employee for one pay period.
	 *
	 * @param array<string,mixed> $period     Pay period.
	 * @param string              $department Department filter.
	 * @return array<string,mixed>
	 */
	public function period_summary( $period, $department = '', $org = array() ) {
		$time     = css_tc_addon()->time;
		$use_org  = css_tc_addon()->organization->enabled();
		$filtered = $use_org && $this->org_filter_active( $org );
		$by_assignment = array();
		$by_employee   = array();
		$unassigned    = 0;
		$codes   = ( new Css_Tc_Pay_Codes() )->definitions();
		$rows    = array();
		$totals  = array(
			'total'  => 0,
			'weeks'  => array(),
			'codes'  => array_fill_keys( array_keys( $codes ), 0 ),
		);
		$by_dept = array();

		foreach ( $this->employees( $use_org ? '' : $department ) as $user ) {
			// Salaried / exempt staff stay on individual timecards and Time off,
			// but they are left out of hourly pay-period totals and CSVs.
			if ( ! Css_Tc_Employees::include_in_hourly_totals( css_tc_addon()->employees->is_salaried( (int) $user->ID ) ) ) {
				continue;
			}
			$sheet = css_tc_addon()->timecard->build( (int) $user->ID, $period );
			$day_notes_text = Css_Tc_Day_Notes::format_period_notes(
				css_tc_addon()->day_notes->for_user( (int) $user->ID ),
				(string) $period['start'],
				(string) $period['end']
			);
			// Someone who left before this period and has nothing in it is not listed.
			// Anyone with hours, paid time, or a day note in the period always is.
			// A note does not add hours.
			if ( Css_Tc_Status::INACTIVE === css_tc_addon()->status->on( (int) $user->ID, (string) $period['start'] ) && (int) $sheet['paid_seconds'] < 1 && empty( $sheet['segments'] ) && '' === $day_notes_text ) {
				continue;
			}
			$status_note = css_tc_addon()->status->describe( (int) $user->ID );
			$status_note = __( 'Active', 'css-timeclock-addon' ) === $status_note ? '' : $status_note;

			$code_seconds = array_fill_keys( array_keys( $codes ), 0 );
			foreach ( $sheet['pay_codes'] as $code ) {
				$code_seconds[ $code['slug'] ] = (int) $code['seconds'];
			}

			$matched = array();
			foreach ( $sheet['segments'] as $segment ) {
				if ( ! $filtered || $this->segment_matches( $segment, $org ) ) {
					$matched[] = $segment;
				}
			}
			// Holiday, PTO and sick pay sit with the home department (and its company).
			$nonwork = array(
				'holiday' => (int) $sheet['holiday_seconds'],
				'pto'     => (int) ( $sheet['leave_seconds']['pto'] ?? 0 ),
				'sick'    => (int) ( $sheet['leave_seconds']['sick'] ?? 0 ),
			);
			$hol_dept_id = (int) $sheet['holiday_department_id'];
			$hol_dept    = $hol_dept_id > 0 ? css_tc_addon()->organization->department( $hol_dept_id ) : null;
			$hol_where   = array(
				'department_id' => $hol_dept ? $hol_dept_id : 0,
				'location_id'   => $hol_dept ? (int) $hol_dept['location_id'] : 0,
				'company_id'    => $hol_dept ? (int) $hol_dept['company_id'] : 0,
			);
			if ( $filtered && array_sum( $nonwork ) > 0 && ! $this->segment_matches( $hol_where, $org ) ) {
				$nonwork = array_fill_keys( array_keys( $nonwork ), 0 );
			}
			$holiday = array_sum( $nonwork ); // All paid, non-worked hours.
			if ( $filtered && empty( $matched ) && $holiday < 1 && '' === $day_notes_text ) {
				continue;
			}

			$week_seconds = array();
			$open = 0;
			$missed = 0;
			$missing_in = 0;
			$pending = 0;
			$shift_count = 0;
			foreach ( $sheet['weeks'] as $w => $week ) {
				$week_seconds[ $w ] = (int) $week['seconds'];
				foreach ( $week['days'] as $day ) {
					$pending += (int) $day['pending_count'];
					foreach ( $day['shifts'] as $shift ) {
						++$shift_count;
						if ( $shift['is_open'] && $shift['is_stale'] ) {
							++$missed;
						} elseif ( $shift['is_open'] ) {
							++$open;
						}
						if ( $shift['is_missing_in'] ) {
							++$missing_in;
						}
					}
				}
			}

			$dept_name     = css_tc_addon()->employees->department( (int) $user->ID );
			$total_seconds = (int) $sheet['total_seconds'];
			if ( $use_org ) {
				$labels = array();
				foreach ( $matched as $segment ) {
					$label = $segment['department_id'] > 0 ? css_tc_addon()->organization->label( $segment['department_id'] ) : '';
					$labels[ $segment['department_id'] ] = '' !== $label ? $label : ( $segment['department_id'] > 0 ? $segment['label'] : __( 'Not set', 'css-timeclock-addon' ) );
				}
				foreach ( $sheet['segments'] as $segment ) {
					if ( (int) $segment['company_id'] < 1 ) {
						$unassigned += (int) $segment['seconds'];
					}
				}
				$dept_name = implode( ', ', $labels );
				$emp_rows = array();
				$new_row  = static function ( $dkey, $where, $label ) {
					$dept = $dkey > 0 ? css_tc_addon()->organization->department( $dkey ) : null;
					return array(
						'company'    => $dkey > 0 ? css_tc_addon()->organization->company_name( $where['company_id'] ) : '',
						'department' => $dkey > 0 ? (string) ( $dept ? $dept['name'] : $label ) : __( 'Not set', 'css-timeclock-addon' ),
						'location'   => $dkey > 0 ? css_tc_addon()->organization->location_name( $where['location_id'] ) : '',
						'shifts'     => 0,
						'regular'    => 0,
						'overtime'   => 0,
						'holiday'    => 0,
						'pto'        => 0,
						'sick'       => 0,
						'total'      => 0,
					);
				};
				foreach ( $matched as $segment ) {
					$dkey = (int) $segment['department_id'];
					if ( ! isset( $emp_rows[ $dkey ] ) ) {
						$emp_rows[ $dkey ] = $new_row( $dkey, $segment, $segment['label'] );
					}
					++$emp_rows[ $dkey ]['shifts'];
					$emp_rows[ $dkey ]['total']    += $segment['seconds'];
					$emp_rows[ $dkey ]['overtime'] += $segment['overtime'];
					$emp_rows[ $dkey ]['regular']  += $segment['seconds'] - $segment['overtime'];
				}
				if ( $holiday > 0 ) {
					$dkey = $hol_where['department_id'];
					if ( ! isset( $emp_rows[ $dkey ] ) ) {
						$emp_rows[ $dkey ] = $new_row( $dkey, $hol_where, '' );
					}
					foreach ( $nonwork as $code => $sec ) {
						$emp_rows[ $dkey ][ $code ] += $sec;
					}
					$emp_rows[ $dkey ]['total'] += $holiday;
				}
				uasort(
					$emp_rows,
					static function ( $a, $b ) {
						return strnatcasecmp( $a['company'] . $a['location'] . $a['department'], $b['company'] . $b['location'] . $b['department'] );
					}
				);
				$emp_total = array(
					'shifts'   => 0,
					'regular'  => 0,
					'overtime' => 0,
					'holiday'  => 0,
					'pto'      => 0,
					'sick'     => 0,
					'total'    => 0,
				);
				foreach ( $emp_rows as $r ) {
					foreach ( $emp_total as $k => $v ) {
						$emp_total[ $k ] += $r[ $k ];
					}
				}
				if ( ! empty( $emp_rows ) || '' !== $day_notes_text ) {
					if ( empty( $emp_rows ) ) {
						$emp_rows = array(
							array(
								'company'    => '',
								'department' => '',
								'location'   => '',
								'shifts'     => 0,
								'regular'    => 0,
								'overtime'   => 0,
								'holiday'    => 0,
								'pto'        => 0,
								'sick'       => 0,
								'total'      => 0,
							),
						);
					}
					$by_employee[] = array(
						'user_id'   => (int) $user->ID,
						'name'      => css_tc_addon()->employees->display_name( (int) $user->ID ),
						'rows'      => array_values( $emp_rows ),
						'total'     => $emp_total,
						'day_notes' => $day_notes_text,
					);
				}

				foreach ( $matched as $segment ) {
					$key = (int) $segment['department_id'];
					if ( ! isset( $by_assignment[ $key ] ) ) {
						$by_assignment[ $key ] = array(
							'name'      => $key > 0 ? ( '' !== $segment['label'] ? $segment['label'] : sprintf( /* translators: %d: department ID */ __( 'Removed department #%d', 'css-timeclock-addon' ), $key ) ) : __( 'Department not set', 'css-timeclock-addon' ),
							'company'   => $key > 0 ? css_tc_addon()->organization->company_name( $segment['company_id'] ) : '',
							'users'     => array(),
							'codes'     => array_fill_keys( array_keys( $codes ), 0 ),
							'total'     => 0,
						);
					}
					$by_assignment[ $key ]['users'][ (int) $user->ID ] = true;
					$by_assignment[ $key ]['total'] += $segment['seconds'];
					$by_assignment[ $key ]['codes'][ Css_Tc_Pay_Codes::REGULAR ] += $segment['seconds'] - $segment['overtime'];
					if ( isset( $by_assignment[ $key ]['codes'][ Css_Tc_Pay_Codes::OVERTIME ] ) ) {
						$by_assignment[ $key ]['codes'][ Css_Tc_Pay_Codes::OVERTIME ] += $segment['overtime'];
					}
				}
				if ( $holiday > 0 ) {
					$key = $hol_where['department_id'];
					if ( ! isset( $by_assignment[ $key ] ) ) {
						$by_assignment[ $key ] = array(
							'name'    => $key > 0 ? css_tc_addon()->organization->label( $key ) : __( 'Department not set', 'css-timeclock-addon' ),
							'company' => $key > 0 ? css_tc_addon()->organization->company_name( $hol_where['company_id'] ) : '',
							'users'   => array(),
							'codes'   => array_fill_keys( array_keys( $codes ), 0 ),
							'total'   => 0,
						);
					}
					$by_assignment[ $key ]['users'][ (int) $user->ID ] = true;
					$by_assignment[ $key ]['total'] += $holiday;
					foreach ( $nonwork as $code => $sec ) {
						if ( isset( $by_assignment[ $key ]['codes'][ $code ] ) ) {
							$by_assignment[ $key ]['codes'][ $code ] += $sec;
						}
					}
				}
			}
			if ( $filtered ) {
				// Only the hours worked in the chosen company / location / department.
				$code_seconds  = array_fill_keys( array_keys( $codes ), 0 );
				$week_seconds  = array_fill_keys( array_keys( $week_seconds ), 0 );
				$total_seconds = 0;
				foreach ( $matched as $segment ) {
					$total_seconds += $segment['seconds'];
					$week_seconds[ $segment['week'] ] += $segment['seconds'];
					$code_seconds[ Css_Tc_Pay_Codes::REGULAR ] += $segment['seconds'] - $segment['overtime'];
					if ( isset( $code_seconds[ Css_Tc_Pay_Codes::OVERTIME ] ) ) {
						$code_seconds[ Css_Tc_Pay_Codes::OVERTIME ] += $segment['overtime'];
					}
				}
				foreach ( $nonwork as $code => $sec ) {
					if ( isset( $code_seconds[ $code ] ) ) {
						$code_seconds[ $code ] = $sec;
					}
				}
			}
			// Total is paid hours: worked plus holiday, PTO and sick. Week columns stay worked hours.
			$total_seconds += $holiday;
			$attention = array();
			if ( $sheet['long_shift_count'] > 0 ) {
				/* translators: %d: count */
				$attention[] = sprintf( _n( '%d long shift', '%d long shifts', $sheet['long_shift_count'], 'css-timeclock-addon' ), $sheet['long_shift_count'] );
			}
			if ( $missed > 0 ) {
				/* translators: %d: count */
				$attention[] = sprintf( _n( '%d missed clock-out', '%d missed clock-outs', $missed, 'css-timeclock-addon' ), $missed );
			}
			if ( $missing_in > 0 ) {
				/* translators: %d: count */
				$attention[] = sprintf( _n( '%d missing clock-in', '%d missing clock-ins', $missing_in, 'css-timeclock-addon' ), $missing_in );
			}
			if ( $pending > 0 ) {
				/* translators: %d: count */
				$attention[] = sprintf( _n( '%d pending request', '%d pending requests', $pending, 'css-timeclock-addon' ), $pending );
			}
			if ( $open > 0 ) {
				$attention[] = __( 'clocked in now', 'css-timeclock-addon' );
			}

			$row = array(
				'user_id'      => (int) $user->ID,
				'name'         => css_tc_addon()->employees->display_name( (int) $user->ID ),
				'status_note'  => $status_note,
				'department'   => $dept_name,
				'shifts'       => $shift_count,
				'codes'        => $code_seconds,
				'weeks'        => $week_seconds,
				'total'        => $total_seconds,
				'attention'    => $attention,
				'day_notes'    => $day_notes_text,
				'timecard_url' => Css_Tc_Admin::timecards_url(
					array(
						'employee' => (int) $user->ID,
						'period'   => (string) $period['start'],
					)
				),
			);
			$rows[] = $row;

			$totals['total'] += $row['total'];
			foreach ( $code_seconds as $slug => $sec ) {
				$totals['codes'][ $slug ] += $sec;
			}
			foreach ( $week_seconds as $w => $sec ) {
				$totals['weeks'][ $w ] = ( isset( $totals['weeks'][ $w ] ) ? $totals['weeks'][ $w ] : 0 ) + $sec;
			}

			$key = '' !== $dept_name ? $dept_name : __( 'No department', 'css-timeclock-addon' );
			if ( ! isset( $by_dept[ $key ] ) ) {
				$by_dept[ $key ] = array(
					'name'      => $key,
					'employees' => 0,
					'codes'     => array_fill_keys( array_keys( $codes ), 0 ),
					'total'     => 0,
				);
			}
			++$by_dept[ $key ]['employees'];
			$by_dept[ $key ]['total'] += $row['total'];
			foreach ( $code_seconds as $slug => $sec ) {
				$by_dept[ $key ]['codes'][ $slug ] += $sec;
			}
		}
		ksort( $by_dept, SORT_NATURAL | SORT_FLAG_CASE );
		if ( $use_org ) {
			$by_dept = array();
			foreach ( $by_assignment as $id => $row ) {
				$row['employees'] = count( $row['users'] );
				unset( $row['users'] );
				$by_dept[ 'd' . $id ] = $row;
			}
			uasort(
				$by_dept,
				static function ( $a, $b ) {
					return strnatcasecmp( $a['name'], $b['name'] );
				}
			);
		}

		$weeks = array();
		foreach ( $period['weeks'] as $w => $week ) {
			$weeks[ $w ] = array(
				'label' => (string) $week['label'],
				'range' => (string) $week['range'],
			);
		}

		return array(
			'period'      => $period,
			'codes'       => $codes,
			'weeks'       => $weeks,
			'rows'        => $rows,
			'totals'      => $totals,
			'departments' => array_values( $by_dept ),
			'use_org'     => $use_org,
			'by_employee' => $by_employee,
			'unassigned'  => $unassigned,
			'filtered'    => $filtered,
			'rule'        => css_tc_addon()->overtime->rule(),
			'rule_note'   => css_tc_addon()->overtime->describe(),
			'timezone'    => function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : $time->timezone()->getName(),
		);
	}

	/**
	 * @param array<string,int> $org company/location/dept filter.
	 * @return bool
	 */
	private function org_filter_active( $org ) {
		return ! empty( $org['company'] ) || ! empty( $org['location'] ) || ! empty( $org['dept'] );
	}

	/**
	 * @param array<string,mixed> $segment Segment or shift row with *_id keys.
	 * @param array<string,int>   $org     Filter.
	 * @return bool
	 */
	private function segment_matches( $segment, $org ) {
		if ( ! empty( $org['company'] ) ) {
			$want = (int) $org['company'] < 0 ? 0 : (int) $org['company'];
			if ( (int) $segment['company_id'] !== $want ) {
				return false;
			}
		}
		if ( ! empty( $org['location'] ) && (int) $segment['location_id'] !== (int) $org['location'] ) {
			return false;
		}
		if ( ! empty( $org['dept'] ) && (int) $segment['department_id'] !== (int) $org['dept'] ) {
			return false;
		}
		return true;
	}

	/**
	 * Every shift in the period, in site time.
	 *
	 * @param array<string,mixed> $period     Pay period.
	 * @param string              $department Department filter.
	 * @param int                 $user_id    Optional single employee.
	 * @return array<int,array<string,mixed>>
	 */
	public function shift_detail( $period, $department = '', $user_id = 0, $org = array() ) {
		$time    = css_tc_addon()->time;
		$rows    = array();
		$use_org = css_tc_addon()->organization->enabled();
		foreach ( $this->employees( $use_org ? '' : $department ) as $user ) {
			if ( $user_id && (int) $user->ID !== (int) $user_id ) {
				continue;
			}
			$name      = css_tc_addon()->employees->display_name( (int) $user->ID );
			$dept      = css_tc_addon()->employees->department( (int) $user->ID );
			$note_map  = css_tc_addon()->day_notes->for_user( (int) $user->ID );
			$noted_dates = array();
			foreach ( css_tc_addon()->timecard->shifts_for_period( (int) $user->ID, $period ) as $shift ) {
				if ( $use_org && ! $this->segment_matches( $shift, $org ) ) {
					continue;
				}
				$note_text = ( isset( $note_map[ $shift['work_date'] ]['text'] ) ) ? (string) $note_map[ $shift['work_date'] ]['text'] : '';
				if ( '' !== $note_text ) {
					$noted_dates[ (string) $shift['work_date'] ] = true;
				}
				$flags = array();
				if ( ! empty( $shift['switched'] ) ) {
					$flags[] = __( 'Switched', 'css-timeclock-addon' );
				}
				if ( ! empty( $shift['punched_at'] ) ) {
					/* translators: %s: location name */
					$flags[] = sprintf( __( 'Clocked in at %s', 'css-timeclock-addon' ), css_tc_addon()->organization->location_name( (int) $shift['punched_at'] ) );
				}
				if ( $shift['is_open'] ) {
					$flags[] = $shift['is_stale_open'] ? __( 'Missed clock-out', 'css-timeclock-addon' ) : __( 'Clocked in', 'css-timeclock-addon' );
				}
				if ( $shift['is_missing_in'] ) {
					$flags[] = __( 'No clock-in', 'css-timeclock-addon' );
				}
				if ( $shift['is_long'] ) {
					$flags[] = __( 'Long shift', 'css-timeclock-addon' );
				}
				if ( ! empty( $shift['exclude_from_overtime'] ) ) {
					$flags[] = __( 'Not in overtime until a manager corrects it', 'css-timeclock-addon' );
				}
				if ( $shift['is_out_before_in'] ) {
					$flags[] = __( 'Out before in', 'css-timeclock-addon' );
				}
				if ( $shift['seconds'] > 0 && $shift['seconds'] < MINUTE_IN_SECONDS ) {
					$flags[] = __( 'Under 1 minute', 'css-timeclock-addon' );
				}
				$source = (string) get_post_meta( (int) $shift['id'], 'css_tc_kiosk_source', true );
				$rows[] = array(
					'user_id'    => (int) $user->ID,
					'id'         => (int) $shift['id'],
					'sort_ts'    => isset( $shift['sort_ts'] ) ? (int) $shift['sort_ts'] : 0,
					'name'       => $name,
					'department' => $use_org ? (string) $shift['assignment'] : $dept,
					'date'       => (string) $shift['work_date'],
					'weekday'    => $time->format_weekday_short( (string) $shift['work_date'] ),
					'in'         => (string) $shift['clock_in_clock'],
					'out'        => Css_Tc_Time::clock_out_label( (string) $shift['clock_out_clock'], ! empty( $shift['out_next_day'] ) ),
					'next_day'   => ! empty( $shift['out_next_day'] ),
					'seconds'    => (int) $shift['seconds'],
					'ip_in'      => (string) get_post_meta( (int) $shift['id'], 'ip_address_in', true ),
					'ip_out'     => (string) get_post_meta( (int) $shift['id'], 'ip_address_out', true ),
					'source'     => '' !== $source ? $source : 'aio',
					'flags'      => $flags,
					'day_note'   => $note_text,
				);
			}
			foreach ( $note_map as $note_date => $note ) {
				if ( $note_date < (string) $period['start'] || $note_date > (string) $period['end'] ) {
					continue;
				}
				if ( isset( $noted_dates[ $note_date ] ) ) {
					continue;
				}
				$rows[] = array(
					'user_id'    => (int) $user->ID,
					'id'         => 0,
					'sort_ts'    => 0,
					'name'       => $name,
					'department' => $dept,
					'date'       => (string) $note_date,
					'weekday'    => $time->format_weekday_short( (string) $note_date ),
					'in'         => '',
					'out'        => '',
					'next_day'   => false,
					'seconds'    => 0,
					'ip_in'      => '',
					'ip_out'     => '',
					'source'     => '',
					'flags'      => array(),
					'day_note'   => isset( $note['text'] ) ? (string) $note['text'] : '',
				);
			}
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				$cmp = strcasecmp( $a['name'], $b['name'] );
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				$cmp = strcmp( (string) $a['date'], (string) $b['date'] );
				if ( 0 !== $cmp ) {
					return $cmp;
				}
				return Css_Tc_Time::compare_shift_rows( $a, $b );
			}
		);
		return $rows;
	}

	/**
	 * Link to the Reports screen.
	 *
	 * @param array<string,mixed> $args Query args.
	 * @return string
	 */
	public static function url( $args = array() ) {
		$base = Css_Tc_Plugin::aio_is_active()
			? admin_url( 'admin.php?page=' . self::PAGE_SLUG )
			: admin_url( 'options-general.php?page=' . self::PAGE_SLUG );
		return empty( $args ) ? $base : add_query_arg( $args, $base );
	}

	/**
	 * Link to one employee's used time off.
	 *
	 * @param int    $user_id Employee.
	 * @param string $year    Leave year start (Y-m-d) or ''.
	 * @return string
	 */
	public static function leave_used_url( $user_id, $year = '' ) {
		$args = array( 'report' => 'leave', 'employee' => (int) $user_id );
		if ( '' !== $year ) {
			$args['year'] = $year;
		}
		return self::url( $args ) . '#css-tc-leave-used';
	}

	/**
	 * Decimal hours for payroll entry, e.g. 8.5.
	 *
	 * @param int $seconds Seconds.
	 * @return string
	 */
	public static function decimal_hours( $seconds ) {
		return Css_Tc_Time::decimal_from_seconds( $seconds );
	}

	/**
	 * Summary CSV columns stay in this order whether or not overtime is on.
	 * Overtime cells are blank when the rule is off. Holiday, PTO and Sick
	 * stay in their own places when those features are on.
	 *
	 * @param bool              $use_org     Organization column title.
	 * @param array<int,array>  $weeks       Week labels.
	 * @param string[]          $extra_codes Labels after Overtime, such as Holiday.
	 * @return string[]
	 */
	public static function summary_csv_header( $use_org, $weeks, $extra_codes = array() ) {
		$head = array( 'Employee', $use_org ? 'Worked in' : 'Department', 'Shifts', 'Regular (hours)', 'Overtime (hours)' );
		foreach ( $extra_codes as $label ) {
			$head[] = $label . ' (hours)';
		}
		$head[] = 'Total (hours)';
		foreach ( $weeks as $week ) {
			$head[] = $week['label'] . ' ' . $week['range'] . ' (hours)';
		}
		$head[] = 'Needs attention';
		$head[] = 'Day notes';
		return $head;
	}

	/**
	 * Shift-detail CSV columns. Day notes is last so the hour columns stay put.
	 *
	 * @return string[]
	 */
	public static function shift_csv_header() {
		return array( 'Employee', 'Worked in', 'Date', 'Day', 'Clock in', 'Clock out', 'Out next day', 'Hours', 'IP in', 'IP out', 'Source', 'Flags', 'Day notes' );
	}

	/**
	 * By-employee CSV columns. Day notes is last so the hour columns stay put.
	 *
	 * @return string[]
	 */
	public static function by_employee_csv_header() {
		return array( 'Employee', 'Company', 'Department', 'Location', 'Shifts', 'Regular (hours)', 'Overtime (hours)', 'Holiday (hours)', 'PTO (hours)', 'Sick (hours)', 'Total (hours)', 'Day notes' );
	}

	/**
	 * Request filters, validated.
	 *
	 * @param array<string,mixed> $source $_GET or $_POST.
	 * @return array{report:string,period:array<string,mixed>|null,department:string,employee:int}
	 */
	public function filters( $source ) {
		$report = isset( $source['report'] ) ? sanitize_key( wp_unslash( $source['report'] ) ) : 'summary';
		if ( ! in_array( $report, array( 'summary', 'shifts', 'by_employee', 'leave' ), true ) ) {
			$report = 'summary';
		}

		$start  = isset( $source['period'] ) ? sanitize_text_field( wp_unslash( $source['period'] ) ) : '';
		$period = css_tc_addon()->pay_periods->period_by_start( $start );
		if ( ! $period ) {
			// Default to the last finished period: that is the one payroll needs.
			$current = css_tc_addon()->pay_periods->current_period();
			$period  = $current ? css_tc_addon()->pay_periods->period_before( $current ) : null;
		}

		$department = isset( $source['department'] ) ? sanitize_key( wp_unslash( $source['department'] ) ) : '';
		if ( '' !== $department && self::NONE_DEPT !== $department && ! isset( $this->departments()[ $department ] ) ) {
			$department = '';
		}

		$org = css_tc_addon()->organization;
		$company  = isset( $source['company'] ) ? (int) $source['company'] : 0;
		$location = isset( $source['location'] ) ? absint( $source['location'] ) : 0;
		$dept     = isset( $source['dept'] ) ? absint( $source['dept'] ) : 0;

		return array(
			'org'        => array(
				'company'  => ( -1 === $company || $org->company( $company ) ) ? $company : 0,
				'location' => $org->location( $location ) ? $location : 0,
				'dept'     => $org->department( $dept ) ? $dept : 0,
			),
			'report'     => $report,
			'period'     => $period,
			'department' => $department,
			'employee'   => isset( $source['employee'] ) ? absint( $source['employee'] ) : 0,
		);
	}

	/**
	 * Reports screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! self::user_may_view( current_user_can( Css_Tc_Plugin::MANAGE_CAP ), current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to view timeclock reports.', 'css-timeclock-addon' ), '', array( 'response' => 403 ) );
		}

		$filters     = $this->filters( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$periods     = css_tc_addon()->pay_periods->dropdown_periods( 12 );
		$departments = $this->departments();
		$employees   = $this->employees();
		$page_slug   = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : self::PAGE_SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$summary     = null;
		$shifts      = null;
		if ( $filters['period'] ) {
			if ( 'shifts' === $filters['report'] ) {
				$shifts = $this->shift_detail( $filters['period'], $filters['department'], $filters['employee'], $filters['org'] );
			} else {
				$summary = $this->period_summary( $filters['period'], $filters['department'], $filters['org'] );
			}
		}
		$csv_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'     => self::CSV_ACTION,
					'report'     => $filters['report'],
					'period'     => $filters['period'] ? $filters['period']['start'] : '',
					'department' => $filters['department'],
					'employee'   => $filters['employee'],
					'company'    => $filters['org']['company'],
					'location'   => $filters['org']['location'],
					'dept'       => $filters['org']['dept'],
				),
				admin_url( 'admin-post.php' )
			),
			self::CSV_ACTION
		);

		$by_employee_csv_url = add_query_arg( 'report', 'by_employee', $csv_url );

		include CSS_TC_ADDON_DIR . 'admin/views/reports-page.php';
	}

	/**
	 * One line per employee and department, plus a subtotal per employee.
	 *
	 * @param array<string,mixed> $summary Summary.
	 * @return array<int,array<int,string>>
	 */
	private function by_employee_csv_lines( $summary ) {
		$ot_on = ! empty( $summary['rule']['enabled'] );
		$ot_cell = static function ( $seconds ) use ( $ot_on ) {
			return $ot_on ? Css_Tc_Reports::decimal_hours( $seconds ) : '';
		};
		$lines = array( self::by_employee_csv_header() );
		foreach ( $summary['by_employee'] as $emp ) {
			$note = isset( $emp['day_notes'] ) ? (string) $emp['day_notes'] : '';
			foreach ( $emp['rows'] as $row ) {
				$lines[] = array( $emp['name'], $row['company'], $row['department'], $row['location'], (string) $row['shifts'], self::decimal_hours( $row['regular'] ), $ot_cell( $row['overtime'] ), self::decimal_hours( $row['holiday'] ), self::decimal_hours( $row['pto'] ), self::decimal_hours( $row['sick'] ), self::decimal_hours( $row['total'] ), $note );
			}
			$lines[] = array( $emp['name'], 'Total', '', '', (string) $emp['total']['shifts'], self::decimal_hours( $emp['total']['regular'] ), $ot_cell( $emp['total']['overtime'] ), self::decimal_hours( $emp['total']['holiday'] ), self::decimal_hours( $emp['total']['pto'] ), self::decimal_hours( $emp['total']['sick'] ), self::decimal_hours( $emp['total']['total'] ), $note );
		}
		return $lines;
	}

	/**
	 * CSV download.
	 *
	 * @return void
	 */
	public function download_csv() {
		if ( ! self::user_may_view( current_user_can( Css_Tc_Plugin::MANAGE_CAP ), current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'You do not have permission to download timeclock reports.', 'css-timeclock-addon' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::CSV_ACTION );

		$filters = $this->filters( $_GET );
		if ( ! $filters['period'] ) {
			wp_die( esc_html__( 'Choose a pay period.', 'css-timeclock-addon' ), 400 );
		}
		$period = $filters['period'];
		if ( 'shifts' === $filters['report'] ) {
			$lines = $this->shift_csv_lines( $this->shift_detail( $period, $filters['department'], $filters['employee'], $filters['org'] ) );
		} elseif ( 'by_employee' === $filters['report'] ) {
			$lines = $this->by_employee_csv_lines( $this->period_summary( $period, $filters['department'], $filters['org'] ) );
		} else {
			$lines = $this->summary_csv_lines( $this->period_summary( $period, $filters['department'], $filters['org'] ) );
		}

		$company_slug = '';
		if ( $filters['org']['company'] > 0 ) {
			$company_slug = '-' . sanitize_title( css_tc_addon()->organization->company_name( $filters['org']['company'] ) );
		} elseif ( -1 === $filters['org']['company'] ) {
			$company_slug = '-no-company';
		}
		$name = sprintf(
			'timeclock-%s%s-%s-to-%s.csv',
			'shifts' === $filters['report'] ? 'shifts' : ( 'by_employee' === $filters['report'] ? 'by-employee' : 'pay-period' ),
			$company_slug,
			$period['start'],
			$period['end']
		);

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		$out = fopen( 'php://output', 'w' );
		fwrite( $out, "\xEF\xBB\xBF" ); // Excel reads UTF-8 with a BOM.
		foreach ( $lines as $line ) {
			fputcsv( $out, array_map( array( __CLASS__, 'csv_cell' ), $line ), ',', '"', '' );
		}
		fclose( $out );
		exit;
	}

	/**
	 * @param array<string,mixed> $summary Summary.
	 * @return array<int,array<int,string>>
	 */
	private function summary_csv_lines( $summary ) {
		$ot_on = ! empty( $summary['rule']['enabled'] );
		$extra_labels = array();
		$extra_slugs  = array();
		foreach ( $summary['codes'] as $slug => $def ) {
			if ( Css_Tc_Pay_Codes::REGULAR === $slug || Css_Tc_Pay_Codes::OVERTIME === $slug ) {
				continue;
			}
			$extra_slugs[]  = $slug;
			$extra_labels[] = isset( $def['label'] ) ? (string) $def['label'] : $slug;
		}
		$lines = array( self::summary_csv_header( ! empty( $summary['use_org'] ), $summary['weeks'], $extra_labels ) );
		foreach ( $summary['rows'] as $row ) {
			$regular  = isset( $row['codes'][ Css_Tc_Pay_Codes::REGULAR ] ) ? $row['codes'][ Css_Tc_Pay_Codes::REGULAR ] : 0;
			$overtime = isset( $row['codes'][ Css_Tc_Pay_Codes::OVERTIME ] ) ? $row['codes'][ Css_Tc_Pay_Codes::OVERTIME ] : 0;
			$line     = array(
				$row['name'],
				$row['department'],
				(string) $row['shifts'],
				self::decimal_hours( $regular ),
				$ot_on ? self::decimal_hours( $overtime ) : '',
			);
			foreach ( $extra_slugs as $slug ) {
				$line[] = self::decimal_hours( isset( $row['codes'][ $slug ] ) ? $row['codes'][ $slug ] : 0 );
			}
			$line[] = self::decimal_hours( $row['total'] );
			foreach ( array_keys( $summary['weeks'] ) as $w ) {
				$line[] = self::decimal_hours( isset( $row['weeks'][ $w ] ) ? $row['weeks'][ $w ] : 0 );
			}
			$line[]  = implode( '; ', $row['attention'] );
			$line[]  = isset( $row['day_notes'] ) ? (string) $row['day_notes'] : '';
			$lines[] = $line;
		}
		return $lines;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Shift rows.
	 * @return array<int,array<int,string>>
	 */
	private function shift_csv_lines( $rows ) {
		$lines = array( self::shift_csv_header() );
		foreach ( $rows as $row ) {
			$lines[] = array(
				$row['name'],
				$row['department'],
				$row['date'],
				$row['weekday'],
				$row['in'],
				$row['out'],
				$row['next_day'] ? 'next day' : '',
				self::decimal_hours( $row['seconds'] ),
				$row['ip_in'],
				$row['ip_out'],
				$row['source'],
				implode( '; ', $row['flags'] ),
				isset( $row['day_note'] ) ? (string) $row['day_note'] : '',
			);
		}
		return $lines;
	}

	/**
	 * Stop spreadsheet formula injection from names or other text.
	 *
	 * @param mixed $value Cell.
	 * @return string
	 */
	public static function csv_cell( $value ) {
		$value = (string) $value;
		if ( '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $value ) ) {
			return "'" . $value;
		}
		return $value;
	}
}

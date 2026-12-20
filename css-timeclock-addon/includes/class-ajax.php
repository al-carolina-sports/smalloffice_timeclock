<?php
/**
 * Public kiosk AJAX and admin PIN AJAX.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers privileged and nopriv endpoints. Kiosk auth is PIN, not WP login.
 */
class Css_Tc_Ajax {

	const PUBLIC_NONCE = 'css_tc_kiosk';
	const ADMIN_NONCE  = 'css_tc_admin';

	/**
	 * @return void
	 */
	public static function register() {
		$self = new self();

		add_action( 'wp_ajax_css_tc_resolve_pin', array( $self, 'resolve_pin' ) );
		add_action( 'wp_ajax_nopriv_css_tc_resolve_pin', array( $self, 'resolve_pin' ) );
		add_action( 'wp_ajax_css_tc_punch', array( $self, 'punch' ) );
		add_action( 'wp_ajax_nopriv_css_tc_punch', array( $self, 'punch' ) );
		add_action( 'wp_ajax_css_tc_employees', array( $self, 'employees' ) );
		add_action( 'wp_ajax_nopriv_css_tc_employees', array( $self, 'employees' ) );
		add_action( 'wp_ajax_css_tc_roster', array( $self, 'roster' ) );
		add_action( 'wp_ajax_nopriv_css_tc_roster', array( $self, 'roster' ) );

		add_action( 'wp_ajax_css_tc_save_settings', array( $self, 'save_settings' ) );
		add_action( 'wp_ajax_css_tc_save_payday', array( $self, 'save_payday' ) );
		add_action( 'wp_ajax_css_tc_save_pin', array( $self, 'save_pin' ) );
		add_action( 'wp_ajax_css_tc_save_board_visibility', array( $self, 'save_board_visibility' ) );
		add_action( 'wp_ajax_css_tc_save_holiday_eligibility', array( $self, 'save_holiday_eligibility' ) );
		add_action( 'wp_ajax_css_tc_save_salaried', array( $self, 'save_salaried' ) );
		add_action( 'wp_ajax_css_tc_clear_pin', array( $self, 'clear_pin' ) );
		add_action( 'wp_ajax_css_tc_reveal_pin', array( $self, 'reveal_pin' ) );
		add_action( 'wp_ajax_css_tc_reveal_my_pin', array( $self, 'reveal_my_pin' ) );
		add_action( 'wp_ajax_css_tc_create_pages', array( $self, 'create_pages' ) );
		add_action( 'wp_ajax_css_tc_review_correction', array( $self, 'review_correction' ) );

		add_action( 'wp_ajax_css_tc_my_times', array( $self, 'my_times' ) );
		add_action( 'wp_ajax_css_tc_suggest_edit', array( $self, 'suggest_edit' ) );

		add_action( 'admin_post_css_tc_submit_period', array( $self, 'submit_period' ) );
		add_action( 'admin_post_css_tc_flag_day', array( $self, 'flag_day' ) );
		add_action( 'admin_post_css_tc_cancel_day', array( $self, 'cancel_day' ) );
		add_action( 'admin_post_css_tc_manager_edit_day', array( $self, 'manager_edit_day' ) );
		add_action( 'admin_post_css_tc_day_note', array( $self, 'save_day_note' ) );
		add_action( 'admin_post_nopriv_css_tc_day_note', array( $self, 'save_day_note' ) );
		add_action( 'admin_post_css_tc_allow_refused_ip', array( $self, 'allow_refused_ip' ) );
		add_action( 'admin_post_css_tc_dismiss_refused', array( $self, 'dismiss_refused' ) );
	}

	/**
	 * @return void
	 */
	public function resolve_pin() {
		$this->verify_public_nonce();
		$this->assert_office_network();

		$settings = css_tc_addon()->get_settings();
		$mode     = isset( $_POST['kiosk'] ) ? sanitize_key( wp_unslash( $_POST['kiosk'] ) ) : 'pin';

		// The name-list kiosk is part of the PIN kiosk now; an old cached page
		// that still says "name" follows the PIN kiosk setting.
		if ( empty( $settings['pin_kiosk_enabled'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The PIN kiosk is disabled.', 'css-timeclock-addon' ) ), 403 );
		}

		$limited = css_tc_addon()->pins->assert_not_rate_limited();
		if ( is_wp_error( $limited ) ) {
			wp_send_json_error( array( 'message' => $limited->get_error_message() ), 429 );
		}

		$pin     = css_tc_addon()->pins->normalize( isset( $_POST['pin'] ) ? wp_unslash( $_POST['pin'] ) : '' );
		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;

		if ( '' === $pin ) {
			css_tc_addon()->pins->record_failure();
			wp_send_json_error( array( 'message' => Css_Tc_Pins::generic_error() ), 403 );
		}

		if ( $user_id > 0 ) {
			if ( ! css_tc_addon()->employees->is_kiosk_employee( $user_id ) ) {
				css_tc_addon()->pins->record_failure();
				wp_send_json_error( array( 'message' => Css_Tc_Pins::generic_error() ), 403 );
			}
			$ok = css_tc_addon()->pins->verify_for_user( $user_id, $pin );
			if ( ! $ok ) {
				css_tc_addon()->pins->record_failure();
				wp_send_json_error( array( 'message' => Css_Tc_Pins::generic_error() ), 403 );
			}
		} else {
			$user_id = css_tc_addon()->pins->find_user_id_by_pin( $pin );
			if ( $user_id < 1 || ! css_tc_addon()->employees->is_employee( $user_id ) ) {
				css_tc_addon()->pins->record_failure();
				wp_send_json_error( array( 'message' => Css_Tc_Pins::generic_error() ), 403 );
			}
		}

		css_tc_addon()->pins->record_success();

		$open = css_tc_addon()->punches->open_shift_for( $user_id );

		// Salaried / exempt: no clock-in. An open shift can still be resolved
		// so the employee can clock out.
		if ( Css_Tc_Employees::salaried_blocks_punch( css_tc_addon()->employees->is_salaried( $user_id ), '', ! empty( $open['is_clocked_in'] ) ) ) {
			wp_send_json_error( array( 'message' => Css_Tc_Employees::salaried_clock_message() ), 403 );
		}

		// On leave or inactive: no kiosk use, except clocking out of a shift
		// that was still open when the status changed.
		if ( ! css_tc_addon()->status->can_punch( $user_id ) && empty( $open['is_clocked_in'] ) ) {
			wp_send_json_error( array( 'message' => __( 'You can\'t clock in right now. Please see your manager.', 'css-timeclock-addon' ) ), 403 );
		}

		wp_send_json_success(
			array(
				'user_id'       => $user_id,
				'name'          => css_tc_addon()->employees->greeting_name( $user_id ),
				'department'    => css_tc_addon()->employees->department( $user_id ),
				'is_clocked_in' => $open['is_clocked_in'],
				'clock_in_time' => $open['clock_in_time'],
				'next_action'   => $open['is_clocked_in'] ? 'clock_out' : 'clock_in',
				'assign'        => $this->assignment_context( $user_id, $open ),
			)
		);
	}

	/**
	 * Department choices for the kiosk after a PIN.
	 *
	 * The location comes from the kiosk page, else the office network. When
	 * the employee has no department at that location (or it is unknown),
	 * every assigned department is offered and grouped by location.
	 *
	 * @param int                 $user_id Employee.
	 * @param array<string,mixed> $open    open_shift_for() result.
	 * @return array<string,mixed>
	 */
	private function assignment_context( $user_id, $open ) {
		$org = css_tc_addon()->organization;
		if ( ! $org->enabled() ) {
			return array( 'enabled' => false );
		}
		$page     = isset( $_POST['location'] ) ? absint( $_POST['location'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$location = $org->resolve_location( $page );
		$current  = array(
			'department_id' => 0,
			'location_id'   => 0,
			'label'         => '',
		);
		if ( ! empty( $open['is_clocked_in'] ) ) {
			$current = $org->shift_assignment( (int) $open['open_shift_id'] );
		}

		$here    = $org->choices( $user_id, (int) $location['id'] );
		$here_ok = ! empty( $here );
		$choices = $here_ok ? $here : $org->choices( $user_id, 0 );

		$switch = array();
		if ( $org->switch_enabled() ) {
			foreach ( $choices as $choice ) {
				if ( (int) $choice['department_id'] !== (int) $current['department_id'] ) {
					$switch[] = $choice;
				}
			}
		}

		return array(
			'enabled'       => true,
			'location'      => $location,
			'at_location'   => $here_ok,
			'choices'       => $choices,
			'switch'        => $switch,
			'current'       => (string) $current['label'],
			'away'          => $org->switch_enabled() && ! empty( $open['is_clocked_in'] ) && (int) $location['id'] > 0 && (int) $current['location_id'] > 0 && (int) $current['location_id'] !== (int) $location['id'],
			'needs_choice'  => count( $choices ) > 1,
			'single_choice' => 1 === count( $choices ) ? (int) $choices[0]['department_id'] : 0,
		);
	}

	/**
	 * @return void
	 */
	public function punch() {
		$this->verify_public_nonce();
		$this->assert_office_network();

		$settings = css_tc_addon()->get_settings();
		$source   = isset( $_POST['kiosk'] ) ? sanitize_key( wp_unslash( $_POST['kiosk'] ) ) : 'pin_kiosk';
		if ( 'name' === $source ) {
			$source = 'name_kiosk';
		} elseif ( 'pin' === $source ) {
			$source = 'pin_kiosk';
		}

		if ( empty( $settings['pin_kiosk_enabled'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The PIN kiosk is disabled.', 'css-timeclock-addon' ) ), 403 );
		}

		$limited = css_tc_addon()->pins->assert_not_rate_limited();
		if ( is_wp_error( $limited ) ) {
			wp_send_json_error( array( 'message' => $limited->get_error_message() ), 429 );
		}

		$pin        = css_tc_addon()->pins->normalize( isset( $_POST['pin'] ) ? wp_unslash( $_POST['pin'] ) : '' );
		$user_id    = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$clock_act  = isset( $_POST['clock_action'] ) ? sanitize_key( wp_unslash( $_POST['clock_action'] ) ) : '';

		if ( ! in_array( $clock_act, array( 'clock_in', 'clock_out', 'switch' ), true ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown clock action.', 'css-timeclock-addon' ) ), 400 );
		}

		if ( $user_id > 0 ) {
			if ( ! css_tc_addon()->pins->verify_for_user( $user_id, $pin ) ) {
				css_tc_addon()->pins->record_failure();
				wp_send_json_error( array( 'message' => Css_Tc_Pins::generic_error() ), 403 );
			}
		} else {
			$user_id = css_tc_addon()->pins->find_user_id_by_pin( $pin );
			if ( $user_id < 1 ) {
				css_tc_addon()->pins->record_failure();
				wp_send_json_error( array( 'message' => Css_Tc_Pins::generic_error() ), 403 );
			}
		}

		if ( ! css_tc_addon()->employees->is_employee( $user_id ) ) {
			css_tc_addon()->pins->record_failure();
			wp_send_json_error( array( 'message' => Css_Tc_Pins::generic_error() ), 403 );
		}

		css_tc_addon()->pins->record_success();

		$still_open = css_tc_addon()->punches->open_shift_for( $user_id );
		if ( Css_Tc_Employees::salaried_blocks_punch( css_tc_addon()->employees->is_salaried( $user_id ), $clock_act, ! empty( $still_open['is_clocked_in'] ) ) ) {
			wp_send_json_error( array( 'message' => Css_Tc_Employees::salaried_clock_message() ), 403 );
		}

		if ( ! css_tc_addon()->status->can_punch( $user_id ) ) {
			if ( 'clock_out' !== $clock_act || empty( $still_open['is_clocked_in'] ) ) {
				wp_send_json_error( array( 'message' => __( 'You can\'t clock in right now. Please see your manager.', 'css-timeclock-addon' ) ), 403 );
			}
		}

		$department_id = 0;
		$org           = css_tc_addon()->organization;
		if ( 'clock_out' !== $clock_act && $org->enabled() ) {
			$context       = $this->assignment_context( $user_id, css_tc_addon()->punches->open_shift_for( $user_id ) );
			$department_id = isset( $_POST['department_id'] ) ? absint( $_POST['department_id'] ) : 0;
			if ( $department_id < 1 && $context['single_choice'] > 0 && 'clock_in' === $clock_act ) {
				$department_id = (int) $context['single_choice'];
			}
			$allowed = array_map( 'intval', wp_list_pluck( $context['choices'], 'department_id' ) );
			// Employees with no departments keep clocking in unassigned; they
			// cannot name a department. Everyone else must pick one of theirs.
			if ( empty( $allowed ) ? $department_id > 0 : ! in_array( $department_id, $allowed, true ) ) {
				wp_send_json_error( array( 'message' => __( 'Choose one of your departments.', 'css-timeclock-addon' ) ), 400 );
			}
			if ( 'switch' === $clock_act && ! $org->switch_enabled() ) {
				wp_send_json_error( array( 'message' => __( 'Switching departments is turned off. Clock out, then clock in again.', 'css-timeclock-addon' ) ), 400 );
			}
			if ( 'switch' === $clock_act && $department_id < 1 ) {
				wp_send_json_error( array( 'message' => __( 'Choose where you are switching to.', 'css-timeclock-addon' ) ), 400 );
			}
		} elseif ( 'switch' === $clock_act ) {
			wp_send_json_error( array( 'message' => __( 'Switching departments is turned off.', 'css-timeclock-addon' ) ), 400 );
		}

		if ( 'clock_in' === $clock_act ) {
			$result = css_tc_addon()->punches->clock_in( $user_id, $source, $department_id );
		} elseif ( 'switch' === $clock_act ) {
			$result = css_tc_addon()->punches->switch_to( $user_id, $source, $department_id );
		} else {
			$result = css_tc_addon()->punches->clock_out( $user_id, $source );
		}

		if ( ! is_wp_error( $result ) && 'clock_out' !== $clock_act && $department_id > 0 && ! empty( $context['location']['id'] ) ) {
			$dept = $org->department( $department_id );
			if ( $dept && (int) $dept['location_id'] !== (int) $context['location']['id'] ) {
				// Clocked into another office's department from here. Keep a note for the manager.
				update_post_meta( (int) $result['shift_id'], 'css_tc_punched_at_location', (int) $context['location']['id'] );
			}
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
		}

		$result['name']  = css_tc_addon()->employees->greeting_name( $user_id );
		$result['board'] = css_tc_addon()->punches->public_board();
		wp_send_json_success( $result );
	}

	/**
	 * Alphabetical employee list for the name kiosk.
	 *
	 * @return void
	 */
	public function employees() {
		$this->verify_public_nonce();
		$this->assert_office_network();

		$settings = css_tc_addon()->get_settings();
		if ( empty( $settings['name_kiosk_enabled'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The name-list kiosk is disabled.', 'css-timeclock-addon' ) ), 403 );
		}

		$list = css_tc_addon()->employees->list_for_kiosk( true );

		wp_send_json_success(
			array(
				'employees' => $list,
				'count'     => count( $list ),
			)
		);
	}

	/**
	 * Public who's-working board for logged-out kiosk tablets.
	 *
	 * @return void
	 */
	public function roster() {
		$this->verify_public_nonce();
		$this->assert_office_network();

		$settings = css_tc_addon()->get_settings();
		if ( empty( $settings['pin_kiosk_enabled'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The kiosk is disabled.', 'css-timeclock-addon' ) ), 403 );
		}

		$limited = $this->assert_roster_not_rate_limited();
		if ( is_wp_error( $limited ) ) {
			wp_send_json_error( array( 'message' => $limited->get_error_message() ), 429 );
		}

		wp_send_json_success( css_tc_addon()->punches->public_board() );
	}

	/**
	 * @return void
	 */
	public function save_settings() {
		$this->verify_admin();

		$settings = css_tc_addon()->get_settings();
		$settings['pin_kiosk_enabled']  = empty( $_POST['pin_kiosk_enabled'] ) ? 0 : 1;
		$settings['name_kiosk_enabled'] = empty( $_POST['name_kiosk_enabled'] ) ? 0 : 1;
		$settings['pin_min_length']     = min( 8, max( 4, isset( $_POST['pin_min_length'] ) ? absint( $_POST['pin_min_length'] ) : 4 ) );
		$settings['pin_max_length']     = min( 12, max( $settings['pin_min_length'], isset( $_POST['pin_max_length'] ) ? absint( $_POST['pin_max_length'] ) : 8 ) );
		$settings['rate_limit_max']     = min( 20, max( 3, isset( $_POST['rate_limit_max'] ) ? absint( $_POST['rate_limit_max'] ) : 5 ) );
		$settings['rate_limit_window']  = min( 3600, max( 60, isset( $_POST['rate_limit_window'] ) ? absint( $_POST['rate_limit_window'] ) : 900 ) );

		$allow_raw = isset( $_POST['ip_allowlist'] ) ? (string) wp_unslash( $_POST['ip_allowlist'] ) : '';
		$allow_raw = str_replace( array( "\r\n", "\r" ), "\n", $allow_raw );
		$allow_raw = sanitize_textarea_field( $allow_raw );
		if ( strlen( $allow_raw ) > 5000 ) {
			wp_send_json_error( array( 'message' => __( 'The office IP list is too long.', 'css-timeclock-addon' ) ), 400 );
		}
		$parsed = css_tc_addon()->pins->parse_allowlist( $allow_raw );
		if ( ! empty( $parsed['invalid'] ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: invalid allowlist lines the admin typed */
						__( 'These lines are not IP addresses, CIDR ranges or hostnames: %s', 'css-timeclock-addon' ),
						implode( ', ', array_map( 'sanitize_text_field', array_slice( $parsed['invalid'], 0, 8 ) ) )
					),
				),
				400
			);
		}
		$settings['ip_allowlist_enabled'] = empty( $_POST['ip_allowlist_enabled'] ) ? 0 : 1;
		$settings['ip_allowlist']         = $allow_raw;
		css_tc_addon()->pins->refresh_hosts( $parsed['hosts'] );

		$proxy_raw = isset( $_POST['trusted_proxies'] ) ? (string) wp_unslash( $_POST['trusted_proxies'] ) : '';
		$proxy_raw = sanitize_textarea_field( str_replace( array( "\r\n", "\r" ), "\n", $proxy_raw ) );
		if ( strlen( $proxy_raw ) > 2000 ) {
			wp_send_json_error( array( 'message' => __( 'The trusted proxy list is too long.', 'css-timeclock-addon' ) ), 400 );
		}
		$proxy_parsed = css_tc_addon()->pins->parse_allowlist( $proxy_raw, false );
		if ( ! empty( $proxy_parsed['invalid'] ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: invalid trusted proxy lines */
						__( 'Trusted proxies: these lines are not IPv4, IPv6, or CIDR ranges: %s', 'css-timeclock-addon' ),
						implode( ', ', array_map( 'sanitize_text_field', array_slice( $proxy_parsed['invalid'], 0, 8 ) ) )
					),
				),
				400
			);
		}
		$settings['trusted_proxies'] = $proxy_raw;

		$settings['idle_reset_ms']         = min( 30000, max( 3000, isset( $_POST['idle_reset_ms'] ) ? absint( $_POST['idle_reset_ms'] ) : 8000 ) );
		$settings['times_lookback_days']   = min( 60, max( 7, isset( $_POST['times_lookback_days'] ) ? absint( $_POST['times_lookback_days'] ) : 21 ) );

		$length = isset( $_POST['pay_period_length'] ) ? sanitize_key( wp_unslash( $_POST['pay_period_length'] ) ) : 'biweekly';
		$settings['pay_period_length'] = ( 'weekly' === $length ) ? 'weekly' : 'biweekly';

		$anchor = isset( $_POST['pay_period_anchor'] ) ? sanitize_text_field( wp_unslash( $_POST['pay_period_anchor'] ) ) : Css_Tc_Pay_Periods::DEFAULT_ANCHOR;
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $anchor ) || ! css_tc_addon()->pay_periods->is_monday( $anchor ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'The pay period anchor must be a Monday, written as YYYY-MM-DD.', 'css-timeclock-addon' ),
				),
				400
			);
		}
		$settings['pay_period_anchor'] = $anchor;
		$settings['missed_clock_out_hours'] = min( 36, max( 1, isset( $_POST['missed_clock_out_hours'] ) ? absint( $_POST['missed_clock_out_hours'] ) : 16 ) );
		$settings['long_shift_hours']       = min( 36, max( 1, isset( $_POST['long_shift_hours'] ) ? absint( $_POST['long_shift_hours'] ) : 16 ) );
		$css_tc_lunch = Css_Tc_Lunch::sanitize_input( wp_unslash( $_POST ) );
		if ( ! empty( $css_tc_lunch['invalid'] ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: email addresses that could not be read */
						__( 'Lunch alert addresses must be email addresses. Could not read: %s', 'css-timeclock-addon' ),
						implode( ', ', array_slice( $css_tc_lunch['invalid'], 0, 5 ) )
					),
				),
				400
			);
		}
		$settings = array_merge( $settings, $css_tc_lunch['settings'] );
		$css_tc_quotes = Css_Tc_Quotes::sanitize_input( wp_unslash( $_POST ) );
		if ( ! empty( $css_tc_quotes['invalid'] ) ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %s: quote lines that could not be read */
						__( 'Each custom quote needs a line like: quote — author. Could not read: %s', 'css-timeclock-addon' ),
						implode( '; ', array_slice( $css_tc_quotes['invalid'], 0, 3 ) )
					),
				),
				400
			);
		}
		$settings = array_merge( $settings, $css_tc_quotes['settings'] );
		$settings['wide_layout']            = empty( $_POST['wide_layout'] ) ? 0 : 1;
		$settings['reach_dashboard']        = empty( $_POST['reach_dashboard'] ) ? 0 : 1;
		$settings['reach_admin_menu']       = empty( $_POST['reach_admin_menu'] ) ? 0 : 1;
		$settings['reach_admin_bar']        = empty( $_POST['reach_admin_bar'] ) ? 0 : 1;
		$settings['reach_nav_menu']         = empty( $_POST['reach_nav_menu'] ) ? 0 : 1;
		$nav_location = isset( $_POST['reach_nav_location'] ) ? sanitize_key( wp_unslash( $_POST['reach_nav_location'] ) ) : 'primary';
		$settings['reach_nav_location'] = ( '' === $nav_location || strlen( $nav_location ) > 64 ) ? 'primary' : $nav_location;
		$override_raw = isset( $_POST['my_times_url_override'] ) ? (string) wp_unslash( $_POST['my_times_url_override'] ) : '';
		$override_raw = trim( $override_raw );
		if ( '' === $override_raw ) {
			$settings['my_times_url_override'] = '';
		} else {
			$override = Css_Tc_Reach::normalize_override( $override_raw );
			if ( '' === $override ) {
				wp_send_json_error( array( 'message' => __( 'Timecard page address must be a full https URL or a path starting with /.', 'css-timeclock-addon' ) ), 400 );
			}
			$override = esc_url_raw( $override );
			if ( '' === $override ) {
				wp_send_json_error( array( 'message' => __( 'Timecard page address must be a full https URL or a path starting with /.', 'css-timeclock-addon' ) ), 400 );
			}
			$settings['my_times_url_override'] = $override;
		}
		Css_Tc_Reach::forget_page_cache();

		$settings['overtime_enabled'] = empty( $_POST['overtime_enabled'] ) ? 0 : 1;
		$ot_hours = isset( $_POST['overtime_hours'] ) ? (float) sanitize_text_field( wp_unslash( $_POST['overtime_hours'] ) ) : 40;
		$ot_weeks = isset( $_POST['overtime_weeks'] ) ? absint( $_POST['overtime_weeks'] ) : 1;
		$period_weeks = ( 'weekly' === $settings['pay_period_length'] ) ? 1 : 2;
		if ( $ot_weeks < 1 || $ot_weeks > Css_Tc_Overtime::MAX_WEEKS || $ot_weeks !== Css_Tc_Overtime::clamp_weeks( $ot_weeks, $period_weeks ) ) {
			wp_send_json_error( array( 'message' => __( 'A 2-week overtime window needs a biweekly pay period.', 'css-timeclock-addon' ) ), 400 );
		}
		$ot_max = Css_Tc_Overtime::max_hours( $ot_weeks );
		if ( $ot_hours < 1 || $ot_hours > $ot_max ) {
			wp_send_json_error(
				array(
					'message' => sprintf(
						/* translators: %d: maximum hours in the selected overtime window */
						__( 'Overtime hours must be between 1 and %d for this window.', 'css-timeclock-addon' ),
						$ot_max
					),
				),
				400
			);
		}
		$settings['overtime_hours'] = round( $ot_hours, 2 );
		$settings['overtime_weeks'] = $ot_weeks;
		$scope = isset( $_POST['overtime_scope'] ) ? sanitize_key( wp_unslash( $_POST['overtime_scope'] ) ) : 'combined';
		$settings['overtime_scope']      = ( 'per_company' === $scope ) ? 'per_company' : 'combined';
		$settings['assignments_enabled'] = empty( $_POST['assignments_enabled'] ) ? 0 : 1;

		$settings['switch_enabled']      = empty( $_POST['switch_enabled'] ) ? 0 : 1;

		css_tc_addon()->update_settings( $settings );

		wp_send_json_success(
			array(
				'message'  => __( 'Settings saved.', 'css-timeclock-addon' ),
				'settings' => $settings,
			)
		);
	}

	/**
	 * Manager reveals an employee's PIN (USOTC → Employee).
	 *
	 * @return void
	 */
	public function reveal_pin() {
		$this->verify_admin();
		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		if ( ! css_tc_addon()->employees->is_employee( $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'That user is not a time-clock employee.', 'css-timeclock-addon' ) ), 400 );
		}
		$pin = css_tc_addon()->pins->reveal( $user_id, get_current_user_id() );
		if ( is_wp_error( $pin ) ) {
			wp_send_json_error( array( 'message' => $pin->get_error_message() ), 409 );
		}
		wp_send_json_success( array( 'pin' => $pin ) );
	}

	/**
	 * Signed-in employee reveals their own PIN (My Time Clock).
	 *
	 * @return void
	 */
	public function reveal_my_pin() {
		if ( ! check_ajax_referer( 'css_tc_my_pin', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expired. Refresh the page.', 'css-timeclock-addon' ) ), 403 );
		}
		$user_id = get_current_user_id();
		if ( $user_id < 1 || ! css_tc_addon()->employees->can_view_own_times( $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Sign in with your employee account.', 'css-timeclock-addon' ) ), 403 );
		}
		$pin = css_tc_addon()->pins->reveal( $user_id, $user_id );
		if ( is_wp_error( $pin ) ) {
			wp_send_json_error( array( 'message' => $pin->get_error_message() ), 409 );
		}
		wp_send_json_success( array( 'pin' => $pin ) );
	}


	/**
	 * Per-employee: show or hide on the public Who's working now board.
	 *
	 * @return void
	 */
	public function save_board_visibility() {
		$this->verify_admin();

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		if ( $user_id < 1 || ! css_tc_addon()->employees->is_employee( $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid employee.', 'css-timeclock-addon' ) ), 400 );
		}

		$show = ! empty( $_POST['show'] );
		css_tc_addon()->employees->set_board_hidden( $user_id, ! $show );

		wp_send_json_success(
			array(
				'message' => $show
					? __( 'Shown on Who\'s working now.', 'css-timeclock-addon' )
					: __( 'Hidden from Who\'s working now.', 'css-timeclock-addon' ),
				'user_id' => $user_id,
				'show'    => $show ? 1 : 0,
			)
		);
	}

	/**
	 * Per-employee: Salaried / Exempt (no time clock). Holiday eligibility
	 * is left unchanged.
	 *
	 * @return void
	 */
	public function save_salaried() {
		$this->verify_admin();

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		if ( $user_id < 1 || ! css_tc_addon()->employees->is_employee( $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid employee.', 'css-timeclock-addon' ) ), 400 );
		}

		$salaried = ! empty( $_POST['salaried'] );
		css_tc_addon()->employees->set_salaried( $user_id, $salaried );

		wp_send_json_success(
			array(
				'message'  => $salaried
					? __( 'Salaried / Exempt. This employee does not use the time clock.', 'css-timeclock-addon' )
					: __( 'Hourly. This employee can use the time clock.', 'css-timeclock-addon' ),
				'user_id'  => $user_id,
				'salaried' => $salaried ? 1 : 0,
			)
		);
	}

	/**
	 * Per-employee: include or leave off automatic holiday pay.
	 *
	 * @return void
	 */
	public function save_holiday_eligibility() {
		$this->verify_admin();

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		if ( $user_id < 1 || ! css_tc_addon()->employees->is_employee( $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid employee.', 'css-timeclock-addon' ) ), 400 );
		}

		$eligible = ! empty( $_POST['eligible'] );
		css_tc_addon()->holidays->set_ineligible( $user_id, ! $eligible );

		wp_send_json_success(
			array(
				'message'  => $eligible
					? __( 'Eligible for paid holidays.', 'css-timeclock-addon' )
					: __( 'Not eligible for paid holidays.', 'css-timeclock-addon' ),
				'user_id'  => $user_id,
				'eligible' => $eligible ? 1 : 0,
			)
		);
	}

	/**
	 * @return void
	 */
	public function save_pin() {
		$this->verify_admin();

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		$pin     = isset( $_POST['pin'] ) ? wp_unslash( $_POST['pin'] ) : '';

		$result = css_tc_addon()->pins->set_pin( $user_id, $pin );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'message'  => __( 'PIN saved.', 'css-timeclock-addon' ),
				'user_id'  => $user_id,
				'has_pin'  => true,
				'set_at'   => wp_date( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'g:i a' ) ),
			)
		);
	}

	/**
	 * @return void
	 */
	public function clear_pin() {
		$this->verify_admin();

		$user_id = isset( $_POST['user_id'] ) ? absint( $_POST['user_id'] ) : 0;
		if ( $user_id < 1 || ! css_tc_addon()->employees->is_employee( $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid employee.', 'css-timeclock-addon' ) ), 400 );
		}

		css_tc_addon()->pins->clear_pin( $user_id );

		wp_send_json_success(
			array(
				'message' => __( 'PIN removed.', 'css-timeclock-addon' ),
				'user_id' => $user_id,
				'has_pin' => false,
			)
		);
	}

	/**
	 * @return void
	 */
	public function create_pages() {
		$this->verify_admin();

		$ids = Css_Tc_Shortcodes::create_public_pages();

		wp_send_json_success(
			array(
				'message' => __( 'Kiosk pages are ready.', 'css-timeclock-addon' ),
				'pages'   => $ids,
			)
		);
	}

	/**
	 * Logged-in employee: their recent days only.
	 *
	 * @return void
	 */
	public function my_times() {
		$this->verify_employee();
		$user_id = get_current_user_id();
		wp_send_json_success( css_tc_addon()->corrections->dashboard_for_user( $user_id ) );
	}

	/**
	 * Logged-in employee: suggest an edit for one of their days.
	 *
	 * @return void
	 */
	public function suggest_edit() {
		$this->verify_employee();

		$user_id = get_current_user_id();
		$result  = css_tc_addon()->corrections->submit(
			$user_id,
			array(
				'work_date'     => isset( $_POST['work_date'] ) ? wp_unslash( $_POST['work_date'] ) : '',
				'shift_id'      => isset( $_POST['shift_id'] ) ? wp_unslash( $_POST['shift_id'] ) : 0,
				'proposed_in'   => isset( $_POST['proposed_in'] ) ? wp_unslash( $_POST['proposed_in'] ) : '',
				'proposed_out'  => isset( $_POST['proposed_out'] ) ? wp_unslash( $_POST['proposed_out'] ) : '',
				'out_next_day'  => ! empty( $_POST['out_next_day'] ),
				'missing_punch' => ! empty( $_POST['missing_punch'] ),
				'clear_out'     => ! empty( $_POST['clear_out'] ),
				'reason'        => isset( $_POST['reason'] ) ? wp_unslash( $_POST['reason'] ) : '',
			)
		);

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 400 );
		}

		wp_send_json_success(
			array(
				'message'    => __( 'Suggestion sent. A supervisor will review it.', 'css-timeclock-addon' ),
				'suggestion' => $result,
				'dashboard'  => css_tc_addon()->corrections->dashboard_for_user( $user_id ),
			)
		);
	}

	/**
	 * Logged-in employee: submit edits for every changed day in the open pay period.
	 *
	 * @return void
	 */
	public function submit_period() {
		$user_id = get_current_user_id();
		if ( $user_id < 1 || ! css_tc_addon()->employees->can_view_own_times( $user_id ) ) {
			wp_die( esc_html__( 'You do not have permission to suggest corrections.', 'css-timeclock-addon' ) );
		}
		check_admin_referer( Css_Tc_Corrections::EMPLOYEE_NONCE );

		$raw   = isset( $_POST['lines'] ) ? wp_unslash( $_POST['lines'] ) : array();
		$lines = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $line ) {
				if ( ! is_array( $line ) ) {
					continue;
				}
				$lines[] = array(
					'work_date'     => isset( $line['work_date'] ) ? $line['work_date'] : '',
					'shift_id'      => isset( $line['shift_id'] ) ? $line['shift_id'] : 0,
					'correction_id' => isset( $line['correction_id'] ) ? $line['correction_id'] : 0,
					'proposed_in'   => isset( $line['proposed_in'] ) ? $line['proposed_in'] : '',
					'proposed_out'  => isset( $line['proposed_out'] ) ? $line['proposed_out'] : '',
					'department_id' => isset( $line['department_id'] ) ? $line['department_id'] : 0,
					'out_next_day'  => ! empty( $line['out_next_day'] ),
					'missing_punch' => ! empty( $line['missing_punch'] ),
					'reason'        => isset( $line['reason'] ) ? $line['reason'] : '',
				);
			}
		}

		$result = css_tc_addon()->corrections->submit_period( $user_id, $lines );
		if ( is_wp_error( $result ) ) {
			set_transient( 'css_tc_period_error_' . $user_id, $result->get_error_message(), 2 * MINUTE_IN_SECONDS );
			wp_safe_redirect( Css_Tc_Shortcodes::correct_url() );
			exit;
		}

		wp_safe_redirect( add_query_arg( 'css_tc_notice', 'sent', Css_Tc_Shortcodes::times_url() ) );
		exit;
	}

	/**
	 * Logged-in employee: flag a day in the current pay period.
	 *
	 * Kept so a cached Request change form does not fail. The timecard
	 * ignores css_tc_flagged_dates. A pending correction drives the badge.
	 *
	 * @return void
	 */
	public function flag_day() {
		$user_id = get_current_user_id();
		if ( $user_id < 1 || ! css_tc_addon()->employees->can_view_own_times( $user_id ) ) {
			wp_die( esc_html__( 'You do not have permission to flag a day.', 'css-timeclock-addon' ) );
		}
		check_admin_referer( Css_Tc_Corrections::EMPLOYEE_NONCE );

		$date   = isset( $_POST['work_date'] ) ? sanitize_text_field( wp_unslash( $_POST['work_date'] ) ) : '';
		$on     = ! empty( $_POST['flag'] );
		$result = css_tc_addon()->timecard->set_flag( $user_id, $date, $on );
		$url    = Css_Tc_Shortcodes::times_url();
		if ( is_wp_error( $result ) ) {
			set_transient( 'css_tc_period_error_' . $user_id, $result->get_error_message(), 2 * MINUTE_IN_SECONDS );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Logged-in employee: withdraw pending corrections for one day.
	 *
	 * @return void
	 */
	public function cancel_day() {
		$user_id = get_current_user_id();
		if ( $user_id < 1 || ! css_tc_addon()->employees->can_view_own_times( $user_id ) ) {
			wp_die( esc_html__( 'You do not have permission to cancel a request.', 'css-timeclock-addon' ) );
		}
		check_admin_referer( Css_Tc_Corrections::EMPLOYEE_NONCE );

		$date   = isset( $_POST['work_date'] ) ? sanitize_text_field( wp_unslash( $_POST['work_date'] ) ) : '';
		$result = css_tc_addon()->corrections->cancel_day( $user_id, $date );
		if ( is_wp_error( $result ) ) {
			set_transient( 'css_tc_period_error_' . $user_id, $result->get_error_message(), 2 * MINUTE_IN_SECONDS );
			wp_safe_redirect( Css_Tc_Shortcodes::correct_url( $date ) );
			exit;
		}

		wp_safe_redirect( add_query_arg( 'css_tc_notice', 'cancelled', Css_Tc_Shortcodes::times_url() ) );
		exit;
	}

	/**
	 * Manager: save one day's punches immediately and record the audit.
	 *
	 * @return void
	 */
	public function manager_edit_day() {
		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to edit timecards.', 'css-timeclock-addon' ) );
		}
		check_admin_referer( Css_Tc_Corrections::MANAGER_NONCE );

		$employee_id = isset( $_POST['employee'] ) ? absint( $_POST['employee'] ) : 0;
		$date        = isset( $_POST['work_date'] ) ? sanitize_text_field( wp_unslash( $_POST['work_date'] ) ) : '';
		$period      = isset( $_POST['period'] ) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : '';
		$note        = isset( $_POST['manager_note'] ) ? wp_unslash( $_POST['manager_note'] ) : '';
		$raw         = isset( $_POST['lines'] ) ? wp_unslash( $_POST['lines'] ) : array();
		$lines       = array();
		if ( is_array( $raw ) ) {
			foreach ( $raw as $line ) {
				if ( ! is_array( $line ) ) {
					continue;
				}
				$lines[] = array(
					'shift_id'     => isset( $line['shift_id'] ) ? $line['shift_id'] : 0,
					'proposed_in'  => isset( $line['proposed_in'] ) ? $line['proposed_in'] : '',
					'proposed_out' => isset( $line['proposed_out'] ) ? $line['proposed_out'] : '',
					'out_next_day' => ! empty( $line['out_next_day'] ),
					'delete'       => ! empty( $line['delete'] ),
					'department_id' => isset( $line['department_id'] ) ? $line['department_id'] : 0,
				);
			}
		}

		$back = Css_Tc_Admin::timecards_url(
			array(
				'employee' => $employee_id,
				'period'   => $period,
				'edit_day' => $date,
			)
		);
		$result = css_tc_addon()->corrections->manager_edit_day( $employee_id, get_current_user_id(), $date, $lines, $note );
		// No punch change but a note was typed (e.g. a day with no hours): keep the
		// note as the employee's day note instead of refusing. No shift is created.
		if ( is_wp_error( $result ) && 'css_tc_unchanged' === $result->get_error_code() && is_string( $note ) && '' !== trim( $note ) ) {
			$css_tc_existing = css_tc_addon()->day_notes->for_date( $employee_id, $date );
			$css_tc_old_text = $css_tc_existing ? trim( (string) $css_tc_existing['text'] ) : '';
			$css_tc_new_text = $note;
			if ( '' !== $css_tc_old_text ) {
				$css_tc_new_text = false !== strpos( $css_tc_old_text, trim( $note ) ) ? $css_tc_old_text : $css_tc_old_text . ' / ' . trim( $note );
			}
			$css_tc_noted = css_tc_addon()->day_notes->save( $employee_id, get_current_user_id(), $date, $css_tc_new_text );
			if ( ! is_wp_error( $css_tc_noted ) ) {
				delete_transient( 'css_tc_manager_draft_' . get_current_user_id() );
				wp_safe_redirect(
					Css_Tc_Admin::timecards_url(
						array(
							'employee'      => $employee_id,
							'period'        => $period,
							'edit_day'      => $date,
							'css_tc_notice' => 'noted',
						)
					)
				);
				exit;
			}
			$result = $css_tc_noted;
		}
		if ( is_wp_error( $result ) ) {
			set_transient( 'css_tc_manager_error_' . get_current_user_id(), $result->get_error_message(), 2 * MINUTE_IN_SECONDS );
			set_transient(
				'css_tc_manager_draft_' . get_current_user_id(),
				array(
					'date' => $date,
					'note' => is_string( $note ) ? $note : '',
					'lines' => $lines,
				),
				2 * MINUTE_IN_SECONDS
			);
			wp_safe_redirect( $back );
			exit;
		}
		delete_transient( 'css_tc_manager_draft_' . get_current_user_id() );

		wp_safe_redirect(
			Css_Tc_Admin::timecards_url(
				array(
					'employee'      => $employee_id,
					'period'        => $period,
					'css_tc_notice' => 'edited',
				)
			)
		);
		exit;
	}

	/**
	 * Manager: save or clear one day's note. Separate from the punch form so a
	 * note-only save does not hit the "Change a clock-in..." rule, and so it
	 * never creates a shift or a correction. Employees are refused with 403.
	 *
	 * @return void
	 */
	public function save_day_note() {
		$employee_id = isset( $_POST['employee'] ) ? absint( $_POST['employee'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$actor_id    = get_current_user_id();
		$user        = $employee_id > 0 ? get_userdata( $employee_id ) : false;
		$is_admin    = $user && in_array( 'administrator', (array) $user->roles, true );
		$is_employee = $employee_id > 0 && css_tc_addon()->employees->is_employee( $employee_id );
		if ( ! Css_Tc_Day_Notes::may_edit( Css_Tc_Plugin::user_can_manage(), $actor_id, $employee_id, $is_employee, $is_admin ) ) {
			wp_die( esc_html__( 'You do not have permission to edit this day note.', 'css-timeclock-addon' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( Css_Tc_Day_Notes::NONCE );

		$date   = isset( $_POST['work_date'] ) ? sanitize_text_field( wp_unslash( $_POST['work_date'] ) ) : '';
		$period = isset( $_POST['period'] ) ? sanitize_text_field( wp_unslash( $_POST['period'] ) ) : '';
		$text   = isset( $_POST['day_note'] ) ? wp_unslash( $_POST['day_note'] ) : '';
		$back   = Css_Tc_Admin::timecards_url(
			array(
				'employee' => $employee_id,
				'period'   => $period,
				'edit_day' => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '',
			)
		);
		$result = css_tc_addon()->day_notes->save( $employee_id, $actor_id, $date, $text );
		if ( is_wp_error( $result ) ) {
			set_transient( 'css_tc_manager_error_' . $actor_id, $result->get_error_message(), 2 * MINUTE_IN_SECONDS );
			set_transient(
				'css_tc_day_note_draft_' . $actor_id,
				array(
					'employee' => $employee_id,
					'date'     => $date,
					'text'     => is_string( $text ) ? $text : '',
				),
				2 * MINUTE_IN_SECONDS
			);
			wp_safe_redirect( $back );
			exit;
		}
		delete_transient( 'css_tc_day_note_draft_' . $actor_id );
		wp_safe_redirect(
			Css_Tc_Admin::timecards_url(
				array(
					'employee'      => $employee_id,
					'period'        => $period,
					'edit_day'      => $date,
					'css_tc_notice' => 'noted',
				)
			)
		);
		exit;
	}

	/**
	 * Admin: approve or reject a pending suggestion.
	 *
	 * @return void
	 */
	public function review_correction() {
		$this->verify_admin();

		$correction_id = isset( $_POST['correction_id'] ) ? absint( $_POST['correction_id'] ) : 0;
		$decision      = isset( $_POST['decision'] ) ? sanitize_key( wp_unslash( $_POST['decision'] ) ) : '';
		$note          = isset( $_POST['review_note'] ) ? wp_unslash( $_POST['review_note'] ) : '';
		$reviewer_id   = get_current_user_id();

		if ( 'approve' === $decision ) {
			$result = css_tc_addon()->corrections->approve( $correction_id, $reviewer_id, $note );
		} elseif ( 'reject' === $decision ) {
			$result = css_tc_addon()->corrections->reject( $correction_id, $reviewer_id, $note );
		} else {
			wp_send_json_error( array( 'message' => __( 'Unknown review action.', 'css-timeclock-addon' ) ), 400 );
		}

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 409 );
		}

		wp_send_json_success(
			array(
				'message'    => 'approve' === $decision
					? __( 'Correction applied. The original times are kept on the suggestion for audit.', 'css-timeclock-addon' )
					: __( 'Suggestion rejected. Punches were not changed.', 'css-timeclock-addon' ),
				'suggestion' => $result,
				'queue'      => css_tc_addon()->corrections->admin_queue(),
			)
		);
	}

	/**
	 * Refuse kiosk reads and punches from outside the office list.
	 *
	 * wp-admin and logged-in employee times are not checked here. The message
	 * never includes the client address.
	 *
	 * @return void
	 */
	private function assert_office_network() {
		$pins = css_tc_addon()->pins;
		if ( $pins->gate_allows_request() ) {
			return;
		}

		$this->log_refused_kiosk();
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pins->log_attempt( 'off_network', $action, $pins->gate_miss_reason( $pins->client_ip() ) );

		if ( 'css_tc_roster' === $action || 'css_tc_employees' === $action ) {
			// Board / name list: return nothing at all to off-site callers.
			wp_send_json_error( array( 'code' => 'unavailable' ), 403 );
		}

		wp_send_json_error(
			array(
				'message' => Css_Tc_Pins::generic_error(),
				'code'    => 'unavailable',
			),
			403
		);
	}

	/**
	 * Log a refused kiosk request. The reply stays a fixed sentence; a PIN is
	 * never written. The employee is included only when the request already
	 * named one.
	 *
	 * @return void
	 */
	private function log_refused_kiosk() {
		$pins    = css_tc_addon()->pins;
		$action  = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$user_id = 0;
		$name    = '';
		if ( isset( $_POST['user_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$candidate = absint( wp_unslash( $_POST['user_id'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( $candidate > 0 && css_tc_addon()->employees->is_employee( $candidate ) ) {
				$user_id = $candidate;
				$name    = css_tc_addon()->employees->display_name( $candidate );
			}
		}
		$pins->record_refused_kiosk( $pins->client_ip(), $action, $user_id, $name );
	}

	/**
	 * Add the address from a refused-punch notice to the office allowlist.
	 *
	 * @return void
	 */
	public function allow_refused_ip() {
		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to manage kiosk settings.', 'css-timeclock-addon' ), '', array( 'response' => 403 ) );
		}
		$ip = isset( $_GET['ip'] ) ? css_tc_addon()->pins->canonical_ip( sanitize_text_field( wp_unslash( $_GET['ip'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'css_tc_allow_ip_' . $ip );
		if ( '' === $ip ) {
			wp_die( esc_html__( 'That address cannot be added.', 'css-timeclock-addon' ), '', array( 'response' => 400 ) );
		}
		$settings                 = css_tc_addon()->get_settings();
		$settings['ip_allowlist'] = css_tc_addon()->pins->append_allowlist_ip( (string) ( $settings['ip_allowlist'] ?? '' ), $ip );
		css_tc_addon()->update_settings( $settings );
		wp_safe_redirect( Css_Tc_Admin::settings_url( 'settings' ) );
		exit;
	}

	/**
	 * Hide the refused-punch notice for this address until it is refused again.
	 *
	 * @return void
	 */
	public function dismiss_refused() {
		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to manage kiosk settings.', 'css-timeclock-addon' ), '', array( 'response' => 403 ) );
		}
		$ip = isset( $_GET['ip'] ) ? css_tc_addon()->pins->canonical_ip( sanitize_text_field( wp_unslash( $_GET['ip'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		check_admin_referer( 'css_tc_dismiss_refused_' . $ip );
		if ( '' !== $ip ) {
			$dismissed        = get_user_meta( get_current_user_id(), 'css_tc_refused_dismissed', true );
			$dismissed        = is_array( $dismissed ) ? $dismissed : array();
			$dismissed[ $ip ] = time();
			update_user_meta( get_current_user_id(), 'css_tc_refused_dismissed', $dismissed );
		}
		$back = wp_get_referer();
		wp_safe_redirect( $back ? $back : admin_url() );
		exit;
	}

	/**
	 * Soft IP throttle for the public roster poll (separate from the PIN lock).
	 *
	 * @return true|WP_Error
	 */
	private function assert_roster_not_rate_limited() {
		$key   = css_tc_addon()->pins->client_key() . '_roster';
		$count = (int) get_transient( $key );
		$max   = 40;

		if ( $count >= $max ) {
			return new WP_Error(
				'css_tc_roster_limited',
				__( 'Please wait a moment and try again.', 'css-timeclock-addon' )
			);
		}

		set_transient( $key, $count + 1, 60 );

		return true;
	}

	/**
	 * @return void
	 */
	private function verify_public_nonce() {
		if ( ! check_ajax_referer( self::PUBLIC_NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expired. Refresh the kiosk page.', 'css-timeclock-addon' ) ), 403 );
		}
	}

	/**
	 * Pay & Payday is stored apart from the Monday hours settings.
	 *
	 * @return void
	 */
	public function save_payday() {
		$this->verify_admin();

		$post = wp_unslash( $_POST );
		$raw_holidays = isset( $post['payday_holidays'] ) ? (string) $post['payday_holidays'] : '';
		$raw_holidays = str_replace( array( "\r\n", "\r" ), "\n", $raw_holidays );
		if ( function_exists( 'sanitize_textarea_field' ) ) {
			$raw_holidays = sanitize_textarea_field( $raw_holidays );
		}
		if ( strlen( $raw_holidays ) > 4000 ) {
			wp_send_json_error( array( 'message' => __( 'The payday holiday list is too long.', 'css-timeclock-addon' ) ), 400 );
		}

		$clean = Css_Tc_Payday::sanitize_fields(
			array(
				'frequency'      => isset( $post['payday_frequency'] ) ? sanitize_key( $post['payday_frequency'] ) : '',
				'anchor'         => isset( $post['payday_period_anchor'] ) ? sanitize_text_field( $post['payday_period_anchor'] ) : '',
				'week_start'     => isset( $post['payday_week_start'] ) ? absint( $post['payday_week_start'] ) : 0,
				'payday_mode'    => isset( $post['payday_mode'] ) ? sanitize_key( $post['payday_mode'] ) : '',
				'payday_weekday' => isset( $post['payday_weekday'] ) ? absint( $post['payday_weekday'] ) : 5,
				'payday_days'    => isset( $post['payday_days'] ) ? absint( $post['payday_days'] ) : 6,
				'payday_anchor'  => isset( $post['payday_anchor'] ) ? sanitize_text_field( $post['payday_anchor'] ) : '',
				'shift'          => isset( $post['payday_shift'] ) ? sanitize_key( $post['payday_shift'] ) : '',
				'holidays'       => $raw_holidays,
				'show_employee'  => empty( $post['payday_show_employee'] ) ? 0 : 1,
				'show_admin'     => empty( $post['payday_show_admin'] ) ? 0 : 1,
				'show_closes'    => empty( $post['payday_show_closes'] ) ? 0 : 1,
				'color_a'        => isset( $post['payday_color_a'] ) ? sanitize_text_field( $post['payday_color_a'] ) : '',
				'color_b'        => isset( $post['payday_color_b'] ) ? sanitize_text_field( $post['payday_color_b'] ) : '',
				'marker'         => isset( $post['payday_marker'] ) ? sanitize_key( $post['payday_marker'] ) : '',
				'marker_color'   => isset( $post['payday_marker_color'] ) ? sanitize_text_field( $post['payday_marker_color'] ) : '',
				'effective'      => isset( $post['payday_effective'] ) ? sanitize_text_field( $post['payday_effective'] ) : '',
			)
		);
		if ( ! empty( $clean['errors'] ) ) {
			wp_send_json_error(
				array(
					'message' => Css_Tc_Payday::save_error_message( $clean['errors'], $clean['invalid'] ),
				),
				400
			);
		}

		$history = Css_Tc_Payday::with_snapshot(
			Css_Tc_Payday::load_history(),
			$clean['effective'],
			$clean['config'],
			current_time( 'mysql' )
		);
		update_option( Css_Tc_Payday::OPTION, Css_Tc_Payday::storage_rows( $history ), false );

		wp_send_json_success(
			array(
				'message' => __( 'Pay and payday saved. A pay period that already started keeps its previous dates.', 'css-timeclock-addon' ),
			)
		);
	}

	/**
	 * @return void
	 */
	private function verify_admin() {
		if ( ! check_ajax_referer( self::ADMIN_NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expired. Refresh the page.', 'css-timeclock-addon' ) ), 403 );
		}
		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to manage kiosk settings.', 'css-timeclock-addon' ) ), 403 );
		}
	}

	/**
	 * @return void
	 */
	private function verify_employee() {
		if ( ! check_ajax_referer( Css_Tc_Corrections::EMPLOYEE_NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expired. Refresh the page.', 'css-timeclock-addon' ) ), 403 );
		}
		$user_id = get_current_user_id();
		if ( $user_id < 1 || ! css_tc_addon()->employees->can_view_own_times( $user_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to view these times.', 'css-timeclock-addon' ) ), 403 );
		}
	}
}

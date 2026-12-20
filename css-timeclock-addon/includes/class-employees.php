<?php
/**
 * Employee role helpers aligned with AIO Time Clock Lite.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lists the same WP roles AIO treats as clockable staff.
 */
class Css_Tc_Employees {

	const META_BOARD_HIDDEN = 'css_tc_board_hidden';
	const META_SALARIED     = 'css_tc_salaried';

	/**
	 * Roles AIO Lite uses for employees (including aliases).
	 *
	 * @return string[]
	 */
	public function aio_roles() {
		$roles = array(
			'employee',
			'volunteer',
			'manager',
			'contractor',
			'time_clock_admin',
			'aio_tc_employee',
			'aio_tc_volunteer',
			'aio_tc_manager',
			'aio_tc_contractor',
		);

		/**
		 * Filter the roles treated as time-clock employees.
		 *
		 * @param string[] $roles Role slugs.
		 */
		return apply_filters( 'css_tc_employee_roles', $roles );
	}

	/**
	 * Roles shown on the shared name-list kiosk (no site administrators).
	 *
	 * @return string[]
	 */
	public function kiosk_roles() {
		$roles = array_values(
			array_diff(
				$this->aio_roles(),
				array( 'administrator' )
			)
		);

		/**
		 * Filter roles listed on the name kiosk.
		 *
		 * @param string[] $roles Role slugs.
		 */
		return apply_filters( 'css_tc_kiosk_roles', $roles );
	}

	/**
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function is_employee( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return false;
		}
		return (bool) array_intersect( (array) $user->roles, $this->aio_roles() );
	}

	/**
	 * Logged-in staff who may open the employee times dashboard.
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function can_view_own_times( $user_id ) {
		return $this->is_employee( $user_id );
	}

	/**
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public function is_kiosk_employee( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user ) {
			return false;
		}
		return (bool) array_intersect( (array) $user->roles, $this->kiosk_roles() );
	}

	/**
	 * Display name: "Last, First" then display_name.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public function display_name( $user_id ) {
		$user_id = (int) $user_id;
		$first   = sanitize_text_field( (string) get_user_meta( $user_id, 'first_name', true ) );
		$last    = sanitize_text_field( (string) get_user_meta( $user_id, 'last_name', true ) );

		if ( '' !== $last || '' !== $first ) {
			if ( '' !== $last && '' !== $first ) {
				return $last . ', ' . $first;
			}
			return trim( $last . ' ' . $first );
		}

		$user = get_userdata( $user_id );
		if ( $user && $user->display_name ) {
			return sanitize_text_field( $user->display_name );
		}

		return $user ? sanitize_text_field( $user->user_login ) : '';
	}

	/**
	 * Two-letter initials from first and last name (Cyleigh Bunn → CB).
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public function initials( $user_id ) {
		$user_id = (int) $user_id;
		$first   = sanitize_text_field( (string) get_user_meta( $user_id, 'first_name', true ) );
		$last    = sanitize_text_field( (string) get_user_meta( $user_id, 'last_name', true ) );
		$letters = '';
		if ( '' !== $first ) {
			$letters .= function_exists( 'mb_substr' ) ? mb_substr( $first, 0, 1 ) : substr( $first, 0, 1 );
		}
		if ( '' !== $last ) {
			$letters .= function_exists( 'mb_substr' ) ? mb_substr( $last, 0, 1 ) : substr( $last, 0, 1 );
		}
		if ( '' === $letters ) {
			$name = $this->display_name( $user_id );
			$letters = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 2 ) : substr( $name, 0, 2 );
		}
		return strtoupper( $letters );
	}

	/**
	 * First + last for kiosk greetings.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public function greeting_name( $user_id ) {
		$first = sanitize_text_field( (string) get_user_meta( (int) $user_id, 'first_name', true ) );
		$last  = sanitize_text_field( (string) get_user_meta( (int) $user_id, 'last_name', true ) );
		$name  = trim( $first . ' ' . $last );
		if ( '' !== $name ) {
			return $name;
		}
		return $this->display_name( $user_id );
	}

	/**
	 * Department term name from AIO's user taxonomy, if present.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	public function department( $user_id ) {
		if ( ! taxonomy_exists( 'department' ) ) {
			return '';
		}

		$terms = wp_get_object_terms( (int) $user_id, 'department', array( 'fields' => 'names' ) );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return '';
		}

		return sanitize_text_field( (string) $terms[0] );
	}

	/**
	 * Employees for admin PIN table (AIO roles, including time_clock_admin).
	 *
	 * @return WP_User[]
	 */
	public function list_for_admin() {
		return $this->query_users( $this->aio_roles() );
	}

	/**
	 * Whether this employee is omitted from the public Who's working now board.
	 * Missing meta means visible (default ON for existing employees).
	 *
	 * @param int $user_id Employee user ID.
	 * @return bool
	 */
	public function is_board_hidden( $user_id ) {
		return '1' === (string) get_user_meta( (int) $user_id, self::META_BOARD_HIDDEN, true );
	}

	/**
	 * Hide or show an employee on the public Who's working now board.
	 * When visible, the meta key is deleted so the default stays visible.
	 *
	 * @param int  $user_id Employee user ID.
	 * @param bool $hidden  True to hide from the board.
	 * @return void
	 */
	public function set_board_hidden( $user_id, $hidden ) {
		$user_id = (int) $user_id;
		if ( $hidden ) {
			update_user_meta( $user_id, self::META_BOARD_HIDDEN, '1' );
		} else {
			delete_user_meta( $user_id, self::META_BOARD_HIDDEN );
		}
	}

	/**
	 * Whether this employee is Salaried / Exempt (no time clock).
	 * Missing meta means hourly (default OFF).
	 *
	 * @param int $user_id Employee user ID.
	 * @return bool
	 */
	public function is_salaried( $user_id ) {
		return '1' === (string) get_user_meta( (int) $user_id, self::META_SALARIED, true );
	}

	/**
	 * Mark an employee Salaried / Exempt, or restore hourly clock use.
	 * Holiday eligibility is a separate meta key and is not changed here.
	 *
	 * @param int  $user_id  Employee user ID.
	 * @param bool $salaried True to treat as salaried / exempt.
	 * @return void
	 */
	public function set_salaried( $user_id, $salaried ) {
		$user_id = (int) $user_id;
		if ( $salaried ) {
			update_user_meta( $user_id, self::META_SALARIED, '1' );
		} else {
			delete_user_meta( $user_id, self::META_SALARIED );
		}
	}

	/**
	 * Message shown when a salaried / exempt employee tries to clock in.
	 *
	 * @return string
	 */
	public static function salaried_clock_message() {
		return __( 'This employee is Salaried / Exempt and does not use the time clock. Please see your manager.', 'css-timeclock-addon' );
	}

	/**
	 * Salaried / exempt staff cannot clock in or switch. Clock-out of an
	 * already open shift is allowed so leftover hours can be closed.
	 *
	 * @param bool   $is_salaried   Employee is salaried / exempt.
	 * @param string $clock_action  clock_in|clock_out|switch, or '' for PIN resolve.
	 * @param bool   $is_clocked_in Open shift that is not a missed clock-out.
	 * @return bool True when the punch (or PIN resolve) must be refused.
	 */
	public static function salaried_blocks_punch( $is_salaried, $clock_action, $is_clocked_in ) {
		if ( ! $is_salaried ) {
			return false;
		}
		$clock_action = (string) $clock_action;
		if ( $is_clocked_in && ( '' === $clock_action || 'clock_out' === $clock_action ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Hourly payroll totals omit salaried / exempt employees.
	 *
	 * @param bool $is_salaried Employee is salaried / exempt.
	 * @return bool
	 */
	public static function include_in_hourly_totals( $is_salaried ) {
		return ! $is_salaried;
	}

	/**
	 * Employees shown on the public kiosk status board.
	 *
	 * Same kiosk roles as the name list; PIN is not required so anyone AIO
	 * would treat as staff can appear as in or out.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function list_for_board() {
		// People on leave, inactive, or salaried / exempt are left off. Anyone
		// still clocked in is added back by the board itself so an open shift
		// is never hidden.
		return array_values(
			array_filter(
				$this->list_for_kiosk( false ),
				static function ( $row ) {
					return css_tc_addon()->status->can_punch( (int) $row['id'] );
				}
			)
		);
	}

	/**
	 * Active employees for the name kiosk. Optionally only those with a PIN.
	 *
	 * @param bool $require_pin Whether to hide users without a hashed PIN.
	 * @return array<int,array<string,mixed>>
	 */
	public function list_for_kiosk( $require_pin = true ) {
		$users  = $this->query_users( $this->kiosk_roles() );
		$result = array();

		foreach ( $users as $user ) {
			if ( $this->is_salaried( (int) $user->ID ) ) {
				continue;
			}
			$has_pin = Css_Tc_Pins::user_has_pin( (int) $user->ID );
			if ( $require_pin && ! $has_pin ) {
				continue;
			}

			$result[] = array(
				'id'         => (int) $user->ID,
				'name'       => $this->display_name( (int) $user->ID ),
				'greeting'   => $this->greeting_name( (int) $user->ID ),
				'department' => $this->department( (int) $user->ID ),
			);
		}

		usort(
			$result,
			static function ( $a, $b ) {
				return strcasecmp( $a['name'], $b['name'] );
			}
		);

		return $result;
	}

	/**
	 * @param string[] $roles Role slugs.
	 * @return WP_User[]
	 */
	private function query_users( $roles ) {
		if ( empty( $roles ) ) {
			return array();
		}

		$args = array(
			'role__in' => $roles,
			'orderby'  => 'display_name',
			'order'    => 'ASC',
			'number'   => 400,
			'fields'   => 'all',
		);

		if ( is_multisite() ) {
			$args['blog_id'] = get_current_blog_id();
		}

		return get_users( $args );
	}
}

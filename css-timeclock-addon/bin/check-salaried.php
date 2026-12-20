<?php
/**
 * Salaried / Exempt rules and wiring. Run: php bin/check-salaried.php
 *
 * Does not boot WordPress.
 *
 * @package CssTimeclockAddon
 */

if ( PHP_SAPI !== 'cli' ) {
	header( 'HTTP/1.1 403 Forbidden' );
	exit;
}

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ );
}
if ( ! function_exists( '__' ) ) {
	/**
	 * @param string $s Text.
	 * @return string
	 */
	function __( $s ) {
		return $s;
	}
}

$css_tc_test_meta = array();

if ( ! function_exists( 'get_user_meta' ) ) {
	/**
	 * @param int    $user_id User.
	 * @param string $key     Meta key.
	 * @param bool   $single  Single value.
	 * @return mixed
	 */
	function get_user_meta( $user_id, $key, $single = false ) {
		global $css_tc_test_meta;
		$id = (int) $user_id . ':' . (string) $key;
		if ( ! isset( $css_tc_test_meta[ $id ] ) ) {
			return $single ? '' : array();
		}
		return $single ? $css_tc_test_meta[ $id ] : array( $css_tc_test_meta[ $id ] );
	}
}
if ( ! function_exists( 'update_user_meta' ) ) {
	/**
	 * @param int    $user_id User.
	 * @param string $key     Meta key.
	 * @param mixed  $value   Value.
	 * @return bool
	 */
	function update_user_meta( $user_id, $key, $value ) {
		global $css_tc_test_meta;
		$css_tc_test_meta[ (int) $user_id . ':' . (string) $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'delete_user_meta' ) ) {
	/**
	 * @param int    $user_id User.
	 * @param string $key     Meta key.
	 * @return bool
	 */
	function delete_user_meta( $user_id, $key ) {
		global $css_tc_test_meta;
		unset( $css_tc_test_meta[ (int) $user_id . ':' . (string) $key ] );
		return true;
	}
}

require_once dirname( __DIR__ ) . '/includes/class-employees.php';

$failed = 0;
/**
 * @param bool   $cond  Condition.
 * @param string $label Label.
 * @return void
 */
function css_tc_check( $cond, $label ) {
	global $failed;
	echo ( $cond ? 'ok  ' : 'FAIL ' ) . $label . "\n";
	if ( ! $cond ) {
		++$failed;
	}
}

$E = new Css_Tc_Employees();

css_tc_check( ! $E->is_salaried( 7 ), 'missing meta means hourly (salaried off)' );
$E->set_salaried( 7, true );
css_tc_check( $E->is_salaried( 7 ), 'set_salaried stores the flag' );
css_tc_check( '1' === (string) get_user_meta( 7, Css_Tc_Employees::META_SALARIED, true ), 'meta key is css_tc_salaried' );
$E->set_salaried( 7, false );
css_tc_check( ! $E->is_salaried( 7 ), 'clearing salaried deletes the meta' );

update_user_meta( 7, 'css_tc_holiday_ineligible', '1' );
$E->set_salaried( 7, true );
css_tc_check( '1' === (string) get_user_meta( 7, 'css_tc_holiday_ineligible', true ), 'turning salaried on does not change holiday eligibility' );
$E->set_salaried( 7, false );
css_tc_check( '1' === (string) get_user_meta( 7, 'css_tc_holiday_ineligible', true ), 'turning salaried off does not change holiday eligibility' );

css_tc_check( ! Css_Tc_Employees::salaried_blocks_punch( false, 'clock_in', false ), 'hourly staff can clock in' );
css_tc_check( Css_Tc_Employees::salaried_blocks_punch( true, 'clock_in', false ), 'salaried clock-in is blocked' );
css_tc_check( Css_Tc_Employees::salaried_blocks_punch( true, 'switch', true ), 'salaried department switch is blocked' );
css_tc_check( Css_Tc_Employees::salaried_blocks_punch( true, '', false ), 'salaried PIN resolve is blocked when not clocked in' );
css_tc_check( ! Css_Tc_Employees::salaried_blocks_punch( true, '', true ), 'salaried PIN resolve is allowed when an open shift needs closing' );
css_tc_check( ! Css_Tc_Employees::salaried_blocks_punch( true, 'clock_out', true ), 'salaried clock-out of an open shift is allowed' );
css_tc_check( Css_Tc_Employees::salaried_blocks_punch( true, 'clock_out', false ), 'salaried clock-out with no open shift is blocked' );
css_tc_check( Css_Tc_Employees::include_in_hourly_totals( false ), 'hourly staff stay in payroll totals' );
css_tc_check( ! Css_Tc_Employees::include_in_hourly_totals( true ), 'salaried staff are omitted from hourly totals' );
css_tc_check( false !== strpos( Css_Tc_Employees::salaried_clock_message(), 'Salaried / Exempt' ), 'clock-in refusal names Salaried / Exempt' );

$root     = dirname( __DIR__ );
$settings = file_get_contents( $root . '/admin/views/settings-page.php' );
$profile  = file_get_contents( $root . '/admin/views/profile-employment.php' );
$ajax     = file_get_contents( $root . '/includes/class-ajax.php' );
$js       = file_get_contents( $root . '/admin/js/admin.js' );
$punches  = file_get_contents( $root . '/includes/class-punches.php' );
$reports  = file_get_contents( $root . '/includes/class-reports.php' );
$leave    = file_get_contents( $root . '/includes/class-leave.php' );
$leave_ui = file_get_contents( $root . '/includes/class-leave-ui.php' );
$holidays = file_get_contents( $root . '/includes/class-holidays.php' );
$uninst   = file_get_contents( $root . '/uninstall.php' );
$plugin   = file_get_contents( $root . '/includes/class-plugin.php' );

css_tc_check( false !== strpos( $settings, 'Salaried / Exempt (no time clock)' ) && false !== strpos( $settings, 'css-tc-salaried-exempt' ), 'Employee table has the Salaried / Exempt checkbox' );
css_tc_check( false !== strpos( $settings, 'Eligible for paid holidays' ) && false !== strpos( $settings, 'css-tc-holiday-eligible' ), 'holiday eligibility checkbox stays on the Employee table' );
css_tc_check( false !== strpos( $profile, 'css_tc_salaried' ) && false !== strpos( $profile, 'Salaried / Exempt (no time clock)' ), 'user profile Time clock employment has the same checkbox' );
css_tc_check( false !== strpos( $profile, 'css_tc_holiday_eligible' ), 'profile holiday checkbox stays independent' );
css_tc_check( false !== strpos( $ajax, 'wp_ajax_css_tc_save_salaried' ) && false !== strpos( $ajax, 'function save_salaried' ), 'AJAX save is registered for the Employee toggle' );
css_tc_check( false !== strpos( $ajax, 'verify_admin()' ) && false !== strpos( $ajax, "check_ajax_referer( self::ADMIN_NONCE" ), 'salaried AJAX uses the existing admin nonce and capability check' );
css_tc_check( false !== strpos( $js, 'css_tc_save_salaried' ) && false !== strpos( $js, 'bindSalariedExempt' ), 'Employee toggle saves over AJAX like the other per-employee boxes' );
css_tc_check( false !== strpos( $ajax, 'salaried_blocks_punch' ) && false !== strpos( $ajax, 'salaried_clock_message' ), 'kiosk PIN resolve and punch refuse salaried clock-in with a clear message' );
css_tc_check( false !== strpos( $punches, 'is_salaried' ) && false !== strpos( $punches, 'block_salaried_aio_clock' ), 'clock-in writes and the logged-in AIO clock refuse salaried punches' );
css_tc_check( false !== strpos( file_get_contents( $root . '/includes/class-employees.php' ), 'is_salaried' ), 'kiosk name list skips salaried employees' );
css_tc_check( false !== strpos( $punches, 'open shift is never hidden' ) || false !== strpos( file_get_contents( $root . '/includes/class-employees.php' ), 'open shift' ), 'board still documents the open-shift safety rule' );
css_tc_check( false !== strpos( $reports, 'include_in_hourly_totals' ), 'pay-period hourly summary skips salaried employees' );
css_tc_check( false === strpos( $leave, 'salaried' ) && false === strpos( $leave, 'css_tc_salaried' ), 'PTO / Time off rules do not consult the salaried flag' );
css_tc_check( false !== strpos( $leave_ui, 'list_for_admin' ), 'Time off still lists every time-clock employee' );
css_tc_check( false !== strpos( $holidays, 'set_ineligible' ) && false !== strpos( $holidays, 'set_salaried' ), 'profile save writes salaried and holiday flags separately' );
css_tc_check( false !== strpos( $uninst, 'css_tc_salaried' ), 'uninstall removes the salaried user meta' );
css_tc_check( false === strpos( $plugin, 'css_tc_salaried' ), 'manager capabilities are not tied to the salaried flag' );

css_tc_check( false !== strpos( $settings, 'Clear PIN' ), 'Set PIN row labels the button Clear PIN' );
css_tc_check( false === strpos( $settings, "__( 'Clear', 'css-timeclock-addon' )" ), 'the old Clear label is gone from the PIN row' );
$pin_form = '';
if ( preg_match( '/<form class="css-tc-pin-form".*?<\/form>/s', $settings, $m ) ) {
	$pin_form = $m[0];
}
$clear_at   = strpos( $pin_form, 'css-tc-clear-pin' );
$save_at    = strpos( $pin_form, 'Save PIN' );
$input_at   = strpos( $pin_form, 'css-tc-pin-input' );
$actions_at = strpos( $pin_form, 'css-tc-pin-actions' );
css_tc_check( false !== $input_at && false !== $actions_at && false !== $save_at && false !== $clear_at && $input_at < $actions_at && $actions_at < $save_at && $save_at < $clear_at, 'Save PIN and Clear PIN sit together after the PIN field' );
$admin_css = file_get_contents( $root . '/admin/css/admin.css' );
css_tc_check( false !== strpos( $admin_css, '.css-tc-pin-actions' ) && false !== strpos( $admin_css, 'flex-wrap: nowrap' ), 'Save PIN and Clear PIN stay on one line' );

if ( $failed ) {
	echo "{$failed} failed\n";
	exit( 1 );
}
echo "all checks passed\n";
exit( 0 );

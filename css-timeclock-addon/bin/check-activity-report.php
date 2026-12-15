<?php
/**
 * Activity report (1.12.5): CSV columns, range defaults, token auth and lockout wiring.
 * Run: php bin/check-activity-report.php
 *
 * Does not boot WordPress. End-to-end checks run on a local WordPress test site.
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
if ( ! defined( 'CSS_TC_ADDON_DIR' ) ) {
	define( 'CSS_TC_ADDON_DIR', dirname( __DIR__ ) . '/' );
}

require_once CSS_TC_ADDON_DIR . 'includes/class-plugin.php';

$failed = 0;

/**
 * @param bool   $cond  Assertion.
 * @param string $label Label.
 * @return void
 */
function css_tc_check( $cond, $label ) {
	global $failed;
	if ( $cond ) {
		echo "ok  {$label}\n";
		return;
	}
	$failed++;
	echo "FAIL {$label}\n";
}

/**
 * @param string $rel Path under the plugin.
 * @return string
 */
function css_tc_src( $rel ) {
	return (string) file_get_contents( CSS_TC_ADDON_DIR . $rel );
}

/**
 * @param string $src    Source.
 * @param string $method Method name.
 * @return string Body of the method (best effort).
 */
function css_tc_method( $src, $method ) {
	$start = strpos( $src, 'function ' . $method . '(' );
	if ( false === $start ) {
		return '';
	}
	$next = strpos( $src, "\n\t}", $start );
	return false === $next ? substr( $src, $start ) : substr( $src, $start, $next - $start );
}

$ar      = css_tc_src( 'includes/class-activity-report.php' );
$plugin  = css_tc_src( 'includes/class-plugin.php' );
$reports = css_tc_src( 'includes/class-reports.php' );
$view    = css_tc_src( 'admin/views/reports-page.php' );
$tab     = css_tc_src( 'admin/views/activity-report.php' );
$settings = css_tc_src( 'admin/views/settings-page.php' );

// Wiring and reuse of the existing Reports screen.
css_tc_check( false !== strpos( $plugin, 'Css_Tc_Activity_Report::register();' ), 'plugin registers the activity report' );
css_tc_check( false !== strpos( $reports, "'activity'" ), 'Reports screen accepts the activity tab' );
css_tc_check( false !== strpos( $view, "'activity' ) ); ?>" ) && false !== strpos( $view, 'render_tab()' ), 'Activity is a tab on the existing Reports page' );
css_tc_check( false === strpos( $ar, 'add_submenu_page' ) && false === strpos( $ar, 'add_menu_page' ), 'no separate menu page' );
css_tc_check( false !== strpos( $ar, 'shifts_for_period(' ), 'punches reuse the Timecard shift query' );
css_tc_check( false !== strpos( $ar, 'timecard->build(' ), 'totals reuse the Timecard calculation' );
css_tc_check( false !== strpos( $ar, 'reports->employees()' ), 'employees come from the Reports employee list' );
css_tc_check( false !== strpos( $ar, 'attempt_log()' ), 'attempts come from the 1.12.4 PIN attempts log' );
css_tc_check( false !== strpos( $ar, "array( 'Css_Tc_Reports', 'csv_cell' )" ), 'CSV reuses the Reports formula-injection guard' );

// Outside-edit audit log.
foreach ( array( 'includes/class-punches.php', 'includes/class-corrections.php' ) as $f ) {
	css_tc_check( false !== strpos( css_tc_src( $f ), 'Css_Tc_Activity_Report::mark_internal();' ), basename( $f ) . ' marks USOTC edits so they are not logged twice' );
}
css_tc_check( false !== strpos( $ar, "'updated_post_meta'" ) && false !== strpos( $ar, "'before_delete_post'" ), 'edits made outside USOTC are logged' );

// CSV columns.
$header = Css_Tc_Activity_Report::csv_header();
$want   = array( 'Section', 'Date', 'Time (ET)', 'Employee ID', 'Employee', 'Event', 'Shift ID', 'Source IP', 'Location', 'Worked in', 'Source', 'Flags', 'Status', 'Original clock in (ET)', 'Original clock out (ET)', 'New clock in (ET)', 'New clock out (ET)', 'Submitted by', 'Submitted at (ET)', 'Edited/decided by', 'Edited/decided at (ET)', 'Detail', 'Regular (hours)', 'Holiday (hours)', 'PTO (hours)', 'Sick (hours)', 'Total paid (hours)', 'Record ID' );
css_tc_check( $want === $header, 'CSV header has the expected 28 columns' );

$report = array(
	'from'     => '2026-12-13',
	'to'       => '2026-12-13',
	'timezone' => 'America/New_York',
	'generated_at' => '2026-12-14 11:00:00 pm',
	'punches'  => array(
		array(
			'date'        => '2026-12-13',
			'time'        => '2026-12-13 8:02:00 am',
			'employee_id' => 6,
			'employee'    => '=HYPERLINK("x")',
			'punch'       => 'in',
			'worked_in'   => '',
			'flags'       => '',
			'edited'      => false,
			'shift_id'    => 8,
			'ip'          => '76.195.93.124',
			'location'    => 'Raleigh',
			'source'      => 'pin_kiosk',
		),
	),
	'edits'    => array(),
	'time_off' => array(),
	'attempts' => array(),
	'totals'   => array(),
);
$lines = Css_Tc_Activity_Report::csv_lines( $report );
$flat  = array();
foreach ( $lines as $l ) {
	$flat[] = is_array( $l ) ? $l : str_getcsv( (string) $l );
}
$widths_ok = true;
foreach ( $flat as $l ) {
	if ( is_array( $l ) && count( $l ) !== count( $want ) ) {
		$widths_ok = false;
	}
}
css_tc_check( $widths_ok, 'every CSV row has as many cells as the header' );
$csv = Css_Tc_Activity_Report::csv_string( $report );
css_tc_check( 0 === strpos( $csv, "\xEF\xBB\xBF" ), 'CSV starts with a UTF-8 BOM for Excel' );
css_tc_check( false !== strpos( $csv, "'=HYPERLINK" ), 'CSV guards formula-like employee names' );
css_tc_check( 'timeclock-activity-2026-12-13.csv' === Css_Tc_Activity_Report::filename( '2026-12-13', '2026-12-13' ), 'CSV file name uses the date range' );

// Dates.
css_tc_check( Css_Tc_Activity_Report::valid_date( '2026-12-14' ) && ! Css_Tc_Activity_Report::valid_date( '2026-02-30' ) && ! Css_Tc_Activity_Report::valid_date( '12/14/2026' ), 'date validation' );
css_tc_check( '2026-12-14 11:00:00 pm' === Css_Tc_Activity_Report::et_from_stored( '2026-12-15 04:00:00' ), 'stored UTC converts to Eastern (EST)' );
css_tc_check( '2026-07-01 12:00:00 am' === Css_Tc_Activity_Report::et_from_stored( '2026-07-01 04:00:00' ), 'stored UTC converts to Eastern (EDT)' );

// Admin download: capability and nonce.
$dl = css_tc_method( $ar, 'download_csv' );
css_tc_check( false !== strpos( $dl, 'may_view()' ) && false !== strpos( $dl, 'check_admin_referer( self::CSV_ACTION )' ), 'CSV download checks permission and nonce' );
css_tc_check( false !== strpos( $tab, 'wp_nonce_field' ) || false !== strpos( $ar, 'wp_nonce_url' ) || false !== strpos( $tab, '_wpnonce' ), 'download link or form carries a nonce' );
$tok = css_tc_method( $ar, 'handle_token_action' );
css_tc_check( false !== strpos( $tok, "current_user_can( 'manage_options' )" ) && false !== strpos( $tok, 'check_admin_referer( self::TOKEN_ACTION )' ), 'token regenerate is admin-only and nonce-checked' );
css_tc_check( false !== strpos( $settings, 'Activity report token' ) && false !== strpos( $settings, 'Css_Tc_Activity_Report::TOKEN_ACTION' ), 'TC-Config shows the token section' );

// Token and REST auth.
$gen = css_tc_method( $ar, 'generate_token' );
css_tc_check( false !== strpos( $gen, 'random_bytes(' ), 'token is generated with random_bytes' );
$perm = css_tc_method( $ar, 'rest_permission' ) . css_tc_method( $ar, 'check_token' );
css_tc_check( false !== strpos( $perm, 'hash_equals(' ), 'token compared with hash_equals' );
css_tc_check( false !== strpos( $perm, 'static $decided' ), 'permission decision reused (WordPress calls it twice per request)' );
css_tc_check( false !== strpos( $perm, '429' ), 'bad tokens are locked out' );
$req = css_tc_method( $ar, 'request_token' );
css_tc_check( false !== strpos( $req, 'authorization' ) && false !== strpos( $req, 'x_css_tc_token' ) || false !== strpos( strtolower( $req ), 'x-css-tc-token' ) || false !== strpos( strtolower( $req ), 'x_css_tc_token' ), 'token read from headers' );
css_tc_check( false === stripos( $req, "get_param( 'token' )" ) && false === stripos( $req, "['token']" ), 'token is not read from the URL' );
css_tc_check( false !== strpos( $ar, "'permission_callback' => array( __CLASS__, 'rest_permission' )" ), 'REST route uses token permission' );
css_tc_check( false !== strpos( $ar, "'rest_post_dispatch'" ) && false !== strpos( $ar, 'no-store' ), 'REST responses send no-cache headers' );
css_tc_check( false === strpos( $ar, 'error_log' ), 'token is never logged' );

echo $failed ? "{$failed} failed\n" : "all ok\n";
exit( $failed ? 1 : 0 );

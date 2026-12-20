<?php
/**
 * Standalone-mode checks: USOTC boots without AIO Lite classes.
 *
 * Usage: php bin/check-standalone.php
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
if ( ! function_exists( '__' ) ) {
	/**
	 * @param string $text Text.
	 * @return string
	 */
	function __( $text ) {
		return $text;
	}
}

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

css_tc_check( ! class_exists( 'AIO_Time_Clock_Lite_Actions' ), 'AIO Lite actions class is not present' );
css_tc_check( ! class_exists( 'AIO_Time_Clock_Plugin_Lite' ), 'AIO Lite plugin class is not present' );

require_once CSS_TC_ADDON_DIR . 'includes/class-plugin.php';

css_tc_check( class_exists( 'Css_Tc_Core' ), 'core data-model class loads without AIO' );
css_tc_check( class_exists( 'Css_Tc_Plugin' ), 'plugin class loads without AIO' );
css_tc_check( ! Css_Tc_Plugin::aio_is_active(), 'aio_is_active is false without AIO classes' );
css_tc_check( 'css_tc_manage' === Css_Tc_Plugin::admin_capability(), 'standalone admin capability is css_tc_manage' );
css_tc_check( 'css-tc-addon' === Css_Tc_Plugin::menu_slug(), 'standalone menu slug stays css-tc-addon' );

$roles = Css_Tc_Core::role_definitions();
foreach ( array( 'employee', 'volunteer', 'manager', 'contractor', 'time_clock_admin', 'aio_tc_employee', 'aio_tc_volunteer', 'aio_tc_manager', 'aio_tc_contractor' ) as $role ) {
	css_tc_check( isset( $roles[ $role ] ), "role {$role} is defined" );
}
css_tc_check( ! empty( $roles['time_clock_admin']['caps']['css_tc_manage'] ), 'Time Clock Admin gets css_tc_manage' );
css_tc_check( '2' === Css_Tc_Plugin::CAPS_VERSION, 'caps version 2 re-grants css_tc_manage on upgrade' );
$plugin_src = file_get_contents( CSS_TC_ADDON_DIR . 'includes/class-plugin.php' );
css_tc_check( false !== strpos( $plugin_src, 'lacks css_tc_manage' ) || false !== strpos( $plugin_src, 'capabilities[ self::MANAGE_CAP ]' ), 'maybe_grant_caps heals a missing time_clock_admin capability' );

$core = file_get_contents( CSS_TC_ADDON_DIR . 'includes/class-core.php' );
css_tc_check( false !== strpos( $core, "register_post_type" ) && false !== strpos( $core, "'shift'" ), 'shift post type is registered by USOTC' );
css_tc_check( false !== strpos( $core, "register_taxonomy" ) && false !== strpos( $core, "'department'" ), 'department taxonomy is registered by USOTC' );
css_tc_check( false !== strpos( $core, 'post_type_exists' ), 'shift registration skips when the type already exists' );
css_tc_check( false !== strpos( $core, 'taxonomy_exists' ), 'department registration skips when the taxonomy already exists' );
css_tc_check( false !== strpos( $core, 'show_aio_time_clock_lite' ), 'legacy AIO clock shortcode is registered when missing' );

$plugin = file_get_contents( CSS_TC_ADDON_DIR . 'includes/class-plugin.php' );
css_tc_check( false === strpos( $plugin, 'maybe_missing_aio_notice' ), 'missing-AIO admin notice is gone' );
css_tc_check( false === strpos( $plugin, 'Install and activate USOTC Core' ), 'plugin no longer tells managers to install AIO' );

$header = file_get_contents( CSS_TC_ADDON_DIR . 'css-timeclock-addon.php' );
css_tc_check( false !== strpos( $header, 'Plugin Name:       Ultimate Small Office Time Clock' ), 'plugin header uses the standalone product name' );
css_tc_check( false !== strpos( $header, 'Version:           2.0.0' ), 'plugin version is 2.0.0' );
css_tc_check( false !== strpos( $header, 'css-timeclock-addon' ), 'plugin slug stays css-timeclock-addon' );

$short = file_get_contents( CSS_TC_ADDON_DIR . 'includes/class-shortcodes.php' );
css_tc_check( false !== strpos( $short, 'function legacy_aio_clock' ), 'legacy shortcode renders the USOTC dashboard' );
css_tc_check( false !== strpos( $short, 'is_employee_times_page' ), 'my-time-clock is not redirected to the kiosk' );
css_tc_check( false !== strpos( $short, 'aio-tc-lite' ), 'legacy AIO settings URLs redirect into USOTC' );

$admin = file_get_contents( CSS_TC_ADDON_DIR . 'includes/class-admin.php' );
css_tc_check( false !== strpos( $admin, 'add_menu_page' ), 'USOTC registers its own top-level menu' );
css_tc_check( false !== strpos( $admin, 'render_brand_banner' ), 'admin pages render the full product banner' );
css_tc_check( false === strpos( $admin, 'Base clock settings' ), 'no Base clock settings submenu' );
css_tc_check( false === strpos( $admin, 'TC-Config' ), 'no TC-Config submenu or page title' );
css_tc_check( false !== strpos( $admin, "__( 'Settings', 'css-timeclock-addon' )" ), 'config screen is labeled Settings' );
css_tc_check( false === strpos( $admin, "add_options_page" ), 'admin screens are not parked under Settings' );

$views = array(
	'settings-page.php',
	'reports-page.php',
	'timecard-page.php',
	'monitoring-page.php',
	'timeoff-page.php',
	'shifts-page.php',
);
foreach ( $views as $view ) {
	$html = file_get_contents( CSS_TC_ADDON_DIR . 'admin/views/' . $view );
	css_tc_check( false !== strpos( $html, 'render_brand_banner' ), "{$view} shows the product banner" );
}

if ( $failed > 0 ) {
	echo "{$failed} failed\n";
	exit( 1 );
}
echo "all ok\n";
exit( 0 );

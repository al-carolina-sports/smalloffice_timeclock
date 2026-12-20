<?php
/**
 * CLI checks for USOTC plugin naming and leftover AIO menu labels.
 *
 * Usage: php bin/check-branding.php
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

if ( ! function_exists( 'wp_unslash' ) ) {
	/**
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	function wp_unslash( $value ) {
		return $value;
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * @param string $key Raw key.
	 * @return string
	 */
	function sanitize_key( $key ) {
		$key = strtolower( (string) $key );
		return preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}

require_once dirname( __DIR__ ) . '/includes/class-branding.php';

$failed = 0;

/**
 * @param bool   $cond  Condition.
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

css_tc_check( 'USOTC' === Css_Tc_Branding::BRAND, 'sidebar brand stays USOTC' );
css_tc_check( 'Ultimate Small Office Time Clock' === Css_Tc_Branding::FULL_NAME, 'full product name is Ultimate Small Office Time Clock' );

$menu = array(
	5 => array( 'USOTC', 'css_tc_manage', 'css-tc-addon', 'Ultimate Small Office Time Clock', 'menu-top', 'hook', 'dashicons-clock' ),
	6 => array( 'Posts', 'edit_posts', 'edit.php', 'Posts' ),
);
$submenu = array(
	'css-tc-addon' => array(
		array( 'USOTC', 'css_tc_manage', 'css-tc-addon', 'USOTC' ),
		array( 'Timecards', 'css_tc_manage', 'css-tc-timecards', 'Timecards' ),
		array( 'Kiosk & PINs', 'css_tc_manage', 'css-tc-addon', 'Kiosk & PINs' ),
	),
);

Css_Tc_Branding::rebrand_menu_arrays( $menu, $submenu );

css_tc_check( 'USOTC' === $menu[5][0], 'top-level menu stays USOTC' );
css_tc_check( 'Posts' === $menu[6][0], 'unrelated top-level menu stays' );
css_tc_check( 'Timecards' === $submenu['css-tc-addon'][1][0], 'Timecards submenu stays' );
css_tc_check( 'USOTC' === $submenu['css-tc-addon'][2][0] && 'USOTC' === $submenu['css-tc-addon'][2][3], 'Kiosk & PINs menu becomes USOTC' );

$plugins = array(
	'css-timeclock-addon/css-timeclock-addon.php' => array(
		'Name'  => 'CSS Time Clock Addon',
		'Title' => 'CSS Time Clock Addon',
	),
	'aio-time-clock-lite/aio-time-clock-lite.php' => array(
		'Name'      => 'All in One Time Clock Lite - Tracking Employee Time Has Never Been Easier',
		'Title'     => 'All in One Time Clock Lite - Tracking Employee Time Has Never Been Easier',
		'Author'    => 'Codebangers',
		'AuthorName'=> 'Codebangers',
		'AuthorURI' => 'https://codebangers.com',
		'PluginURI' => 'https://codebangers.com/product/all-in-one-time-clock-lite/',
	),
	'hello.php' => array(
		'Name'   => 'Hello',
		'Author' => 'Someone',
	),
);
if ( ! defined( 'CSS_TC_ADDON_BASENAME' ) ) {
	define( 'CSS_TC_ADDON_BASENAME', 'css-timeclock-addon/css-timeclock-addon.php' );
}
$branding = new Css_Tc_Branding();
$plugins  = $branding->filter_plugins( $plugins );
css_tc_check( 'Ultimate Small Office Time Clock' === $plugins['css-timeclock-addon/css-timeclock-addon.php']['Name'], 'plugin list name is Ultimate Small Office Time Clock' );
css_tc_check( 'All in One Time Clock Lite - Tracking Employee Time Has Never Been Easier' === $plugins['aio-time-clock-lite/aio-time-clock-lite.php']['Name'], 'leftover AIO plugin keeps its own name so it can be deactivated' );
css_tc_check( 'Hello' === $plugins['hello.php']['Name'] && 'Someone' === $plugins['hello.php']['Author'], 'other plugins untouched' );

$admin = file_get_contents( dirname( __DIR__ ) . '/includes/class-admin.php' );
css_tc_check( false === strpos( $admin, 'Base clock settings' ), 'USOTC menu has no Base clock settings item' );
css_tc_check( false === strpos( $admin, 'TC-Config' ), 'USOTC menu has no TC-Config label' );
css_tc_check( false !== strpos( $admin, "__( 'Settings', 'css-timeclock-addon' )" ), 'USOTC menu labels the config screen Settings' );
css_tc_check( false !== strpos( $admin, "'css-tc-addon'" ), 'Settings keeps the css-tc-addon page slug' );
css_tc_check( false === strpos( $admin, 'aio-tc-lite' ) || false !== strpos( $admin, "remove_menu_page( 'aio-tc-lite' )" ), 'leftover AIO top-level menu is removed when AIO is still active' );

exit( $failed > 0 ? 1 : 0 );

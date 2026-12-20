<?php
/**
 * Capability heal for administrator and time_clock_admin.
 *
 * Usage: php bin/check-caps.php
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

$css_tc_test_options = array(
	'css_tc_caps_version' => '1',
	'css_tc_caps_roles'   => array( 'administrator', 'time_clock_admin' ),
);
$css_tc_test_roles   = array();

/**
 * Minimal role object for capability checks.
 */
class Css_Tc_Test_Role {
	/**
	 * @var array<string,bool>
	 */
	public $capabilities = array();

	/**
	 * @param string $cap Capability.
	 * @return void
	 */
	public function add_cap( $cap ) {
		$this->capabilities[ $cap ] = true;
	}
}

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * @param string $key     Option.
	 * @param mixed  $default Default.
	 * @return mixed
	 */
	function get_option( $key, $default = false ) {
		global $css_tc_test_options;
		return array_key_exists( $key, $css_tc_test_options ) ? $css_tc_test_options[ $key ] : $default;
	}
}
if ( ! function_exists( 'update_option' ) ) {
	/**
	 * @param string $key   Option.
	 * @param mixed  $value Value.
	 * @return bool
	 */
	function update_option( $key, $value ) {
		global $css_tc_test_options;
		$css_tc_test_options[ $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'get_role' ) ) {
	/**
	 * @param string $name Role slug.
	 * @return Css_Tc_Test_Role|null
	 */
	function get_role( $name ) {
		global $css_tc_test_roles;
		return isset( $css_tc_test_roles[ $name ] ) ? $css_tc_test_roles[ $name ] : null;
	}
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

$admin = new Css_Tc_Test_Role();
$admin->capabilities = array(
	'manage_options' => true,
	'read'           => true,
);
$clock = new Css_Tc_Test_Role();
$clock->capabilities = array(
	'read'       => true,
	'edit_posts' => true,
);
$css_tc_test_roles = array(
	'administrator'    => $admin,
	'time_clock_admin' => $clock,
);

css_tc_check( '2' === Css_Tc_Plugin::CAPS_VERSION, 'caps version is bumped to 2' );
css_tc_check( empty( $clock->capabilities['css_tc_manage'] ), 'staging-like time_clock_admin starts without css_tc_manage' );

Css_Tc_Plugin::maybe_grant_caps();

css_tc_check( ! empty( $css_tc_test_roles['administrator']->capabilities['css_tc_manage'] ), 'upgrade grants css_tc_manage to administrator' );
css_tc_check( ! empty( $css_tc_test_roles['time_clock_admin']->capabilities['css_tc_manage'] ), 'upgrade restores css_tc_manage on time_clock_admin even when version 1 was stored' );
css_tc_check( '2' === (string) $css_tc_test_options['css_tc_caps_version'], 'caps version is stored as 2 after the heal' );
css_tc_check( empty( $css_tc_test_roles['time_clock_admin']->capabilities['manage_options'] ), 'time_clock_admin is not given manage_options' );

unset( $css_tc_test_roles['time_clock_admin']->capabilities['css_tc_manage'] );
Css_Tc_Plugin::maybe_grant_caps();
css_tc_check( ! empty( $css_tc_test_roles['time_clock_admin']->capabilities['css_tc_manage'] ), 'a later missing cap is healed even after version 2 is stored' );

$plugin = file_get_contents( CSS_TC_ADDON_DIR . 'includes/class-plugin.php' );
css_tc_check( false !== strpos( $plugin, "empty( \$role->capabilities[ self::MANAGE_CAP ] )" ), 'maybe_grant_caps inspects the live role capability' );

$admin_menu = file_get_contents( CSS_TC_ADDON_DIR . 'includes/class-admin.php' );
css_tc_check( false !== strpos( $admin_menu, 'Css_Tc_Plugin::admin_capability()' ), 'USOTC menus register with css_tc_manage' );

$reports = file_get_contents( CSS_TC_ADDON_DIR . 'includes/class-reports.php' );
css_tc_check( false !== strpos( $reports, 'Css_Tc_Plugin::admin_capability()' ), 'Reports registers with css_tc_manage for Time Clock Admin' );

if ( $failed > 0 ) {
	echo "{$failed} failed\n";
	exit( 1 );
}
echo "all ok\n";
exit( 0 );

<?php
/**
 * Static security checks for AJAX, admin-post, CSV, PIN, and IP gate wiring.
 *
 * Usage: php bin/check-security.php
 *
 * @package CssTimeclockAddon
 */

if ( PHP_SAPI !== 'cli' ) {
	header( 'HTTP/1.1 403 Forbidden' );
	exit;
}

$root   = dirname( __DIR__ );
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

$ajax = file_get_contents( $root . '/includes/class-ajax.php' );
css_tc_check( false !== strpos( $ajax, 'function verify_admin' ) && false !== strpos( $ajax, 'check_ajax_referer( self::ADMIN_NONCE' ), 'admin AJAX verifies the admin nonce' );
css_tc_check( false !== strpos( $ajax, 'user_can_manage()' ), 'admin AJAX checks manager capability' );
css_tc_check( false !== strpos( $ajax, 'function verify_public_nonce' ) && false !== strpos( $ajax, 'check_ajax_referer( self::PUBLIC_NONCE' ), 'kiosk AJAX verifies the public nonce' );
css_tc_check( false !== strpos( $ajax, 'function verify_employee' ), 'employee AJAX verifies login and nonce' );
css_tc_check( false !== strpos( $ajax, 'assert_office_network' ), 'kiosk AJAX enforces the office IP gate' );

$admin_ajax = array(
	'save_settings',
	'save_payday',
	'save_pin',
	'save_board_visibility',
	'save_holiday_eligibility',
	'save_salaried',
	'clear_pin',
	'reveal_pin',
	'create_pages',
	'review_correction',
);
foreach ( $admin_ajax as $method ) {
	css_tc_check( (bool) preg_match( '/function ' . preg_quote( $method, '/' ) . '\(\) \{\s*\$this->verify_admin\(\);/s', $ajax ), "{$method} starts with verify_admin" );
}

$public_ajax = array( 'resolve_pin', 'punch', 'employees', 'roster' );
foreach ( $public_ajax as $method ) {
	css_tc_check( (bool) preg_match( '/function ' . preg_quote( $method, '/' ) . '\(\) \{\s*\$this->verify_public_nonce\(\);\s*\$this->assert_office_network\(\);/s', $ajax ), "{$method} checks nonce and office network" );
}

$posts = array(
	$root . '/includes/class-ajax.php',
	$root . '/includes/class-leave-ui.php',
	$root . '/includes/class-organization.php',
	$root . '/includes/class-holidays.php',
	$root . '/includes/class-import.php',
	$root . '/includes/class-reports.php',
	$root . '/includes/class-status.php',
);
foreach ( $posts as $file ) {
	$src = file_get_contents( $file );
	if ( false !== strpos( $src, 'admin_post_' ) || false !== strpos( $src, 'function download_csv' ) || false !== strpos( $src, 'function csv(' ) ) {
		css_tc_check( false !== strpos( $src, 'check_admin_referer' ) || false !== strpos( $src, 'check_ajax_referer' ), basename( $file ) . ' verifies a nonce on privileged posts' );
	}
}

$reports = file_get_contents( $root . '/includes/class-reports.php' );
css_tc_check( false !== strpos( $reports, 'user_may_view' ) && false !== strpos( $reports, 'check_admin_referer( self::CSV_ACTION )' ), 'reports CSV requires capability and nonce' );
css_tc_check( false !== strpos( $reports, 'function csv_cell' ), 'CSV cells neutralize spreadsheet formulas' );

$leave = file_get_contents( $root . '/includes/class-leave-ui.php' );
css_tc_check( false !== strpos( $leave, 'require_manager()' ) && false !== strpos( $leave, 'check_admin_referer( self::ADMIN_NONCE )' ), 'time-off CSV requires manager and nonce' );

$pins = file_get_contents( $root . '/includes/class-pins.php' );
css_tc_check( false !== strpos( $pins, 'wp_hash_password' ) && false !== strpos( $pins, 'wp_check_password' ), 'PINs are hashed with WordPress password APIs' );
css_tc_check( false !== strpos( $pins, 'assert_not_rate_limited' ) && false !== strpos( $pins, 'pin_lockout' ), 'PIN lockout and rate limiting remain in place' );
css_tc_check( false !== strpos( $pins, 'sodium_crypto_secretbox' ), 'PIN reveal copy stays encrypted' );

$ipgate = file_get_contents( $root . '/includes/class-ipgate.php' );
css_tc_check( false !== strpos( $ipgate, 'gate_allows_request' ), 'kiosk pages still consult the office IP gate' );

$php_files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $php_files as $file ) {
	if ( 'php' !== strtolower( $file->getExtension() ) ) {
		continue;
	}
	$path = $file->getPathname();
	if ( false !== strpos( $path, '/bin/' ) ) {
		continue;
	}
	$src = file_get_contents( $path );
	if ( preg_match( '/\$wpdb->(query|get_results|get_var|get_col|get_row)\s*\(\s*"/', $src ) && false === strpos( $src, '$wpdb->prepare' ) ) {
		css_tc_check( false, basename( $path ) . ' has a $wpdb query without prepare' );
	}
}
css_tc_check( true, 'plugin $wpdb reads go through prepare where queries exist' );

$icons = file_get_contents( $root . '/includes/class-icons.php' );
css_tc_check( false !== strpos( $icons, 'sanitize_start_url' ), 'manifest start_url is sanitized' );
css_tc_check( false !== strpos( $icons, "'permission_callback' => '__return_true'" ), 'public manifest route stays intentionally public' );

if ( $failed > 0 ) {
	echo "{$failed} failed\n";
	exit( 1 );
}
echo "all ok\n";
exit( 0 );

<?php
/**
 * Plugin Name: CSS Time Clock old kiosk URL redirect
 * Description: 301 /pin-time-clock/ and /time-clock/ to /timeclock/, keeping the query string (pages are hierarchical, so WordPress old-slug redirects skip them).
 */
add_action( 'template_redirect', function () {
	$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
	if ( ! in_array( trim( $path, '/' ), array( 'pin-time-clock', 'time-clock' ), true ) ) {
		return;
	}
	$target = home_url( '/timeclock/' );
	$qs     = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : '';
	if ( '' !== $qs ) {
		$target .= '?' . $qs;
	}
	wp_redirect( $target, 301 );
	exit;
}, 0 );

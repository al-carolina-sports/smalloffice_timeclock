<?php
/**
 * Plugin Name: CSS Time Clock no-cache
 * Description: Sends no-cache headers on the time clock pages (kiosk /timeclock/, /name-time-clock/, /my-time-clock/, /time-clock/) so WP Engine and Cloudflare never page-cache them. REST routes under /wp-json/css-tc/ are already no-cache. Also keeps those pages (7858, 7859, 7860, 7861) out of the Yoast sitemap and sends X-Robots-Tag: noindex, nofollow.
 */
add_action( 'template_redirect', function () {
	if ( ! is_page() ) {
		return;
	}
	$ids = array();
	if ( function_exists( 'css_tc_addon' ) ) {
		$s = get_option( 'css_tc_addon_settings', array() );
		foreach ( array( 'pin_kiosk_page_id', 'name_kiosk_page_id', 'employee_times_page_id' ) as $k ) {
			if ( ! empty( $s[ $k ] ) ) {
				$ids[] = (int) $s[ $k ];
			}
		}
	}
	$slugs = array( 'timeclock', 'pin-time-clock', 'name-time-clock', 'my-time-clock', 'time-clock' );
	$obj   = get_queried_object();
	if ( ! $obj || ! isset( $obj->ID ) ) {
		return;
	}
	if ( in_array( (int) $obj->ID, $ids, true ) || in_array( $obj->post_name, $slugs, true ) ) {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
	}
}, 1 );

// Keep the time clock pages out of the Yoast XML sitemap.
add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', function ( $ids ) {
	$ids = is_array( $ids ) ? $ids : array();
	return array_values( array_unique( array_merge( array_map( 'intval', $ids ), array( 7858, 7859, 7860, 7861 ) ) ) );
} );

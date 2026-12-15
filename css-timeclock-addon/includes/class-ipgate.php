<?php
/**
 * Office-network gate for the whole kiosk page (/timeclock/ and the pages
 * that redirect to it) on top of the existing AJAX gate.
 *
 * Reuses the SMOTC "Office IP allowlist" settings (ip_allowlist_enabled,
 * ip_allowlist with hostnames). ip_allowlist_enabled is the kill switch.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Css_Tc_Ipgate {

	const MESSAGE = 'The time clock is available only on office networks.';

	/**
	 * @return void
	 */
	public static function register() {
		// After the old-slug redirects (priority 0) so redirected targets are gated too.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_block_page' ), 5 );
	}

	/**
	 * Kiosk pages: /timeclock/, the retired name kiosk and AIO clock pages.
	 *
	 * @return bool
	 */
	public static function is_kiosk_page() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! is_singular( 'page' ) ) {
			return false;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$settings = css_tc_addon()->get_settings();
		$ids      = array_filter( array( (int) ( $settings['pin_kiosk_page_id'] ?? 0 ), (int) ( $settings['name_kiosk_page_id'] ?? 0 ) ) );
		if ( in_array( (int) $post->ID, $ids, true ) ) {
			return true;
		}
		if ( in_array( $post->post_name, array( 'timeclock', 'pin-time-clock', 'name-time-clock', 'time-clock' ), true ) ) {
			return true;
		}
		$content = (string) $post->post_content;
		return has_shortcode( $content, 'css_tc_pin_kiosk' ) || has_shortcode( $content, 'css_tc_name_kiosk' );
	}

	/**
	 * @return void
	 */
	public static function maybe_block_page() {
		if ( ! self::is_kiosk_page() ) {
			return;
		}
		$pins = css_tc_addon()->pins;
		if ( $pins->gate_allows_request() ) {
			return;
		}
		$pins->log_attempt( 'off_network', 'page:' . (string) get_post_field( 'post_name', get_queried_object_id() ), $pins->gate_miss_reason( $pins->client_ip() ) );
		self::send_blocked();
	}

	/**
	 * Plain message, no names, roster or PIN pad. Never cached.
	 *
	 * @return void
	 */
	public static function send_blocked() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0', true );
		header( 'CDN-Cache-Control: no-store', true );
		header( 'Cloudflare-CDN-Cache-Control: no-store', true );
		header( 'X-Robots-Tag: noindex, nofollow', true );
		status_header( 403 );
		$msg = esc_html( self::MESSAGE );
		echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Time clock</title>'
			. '<style>body{font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;background:#f5f6f8;margin:0;display:flex;min-height:100vh;align-items:center;justify-content:center}p{font-size:1.25rem;color:#1d2b3a;padding:2rem;text-align:center}</style>'
			. '</head><body><p>' . $msg . '</p></body></html>';
		exit;
	}
}

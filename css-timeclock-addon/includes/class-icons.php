<?php
/**
 * Time clock page icons (browser tab, iPad home screen, web app manifest).
 *
 * Only pages that contain a kiosk or My Time Clock shortcode get these tags.
 * The WordPress Site Icon for the rest of the site is left alone.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Icon files, head tags, and the web app manifest.
 */
class Css_Tc_Icons {

	const THEME_COLOR = '#0A1633';
	const APP_NAME    = 'CSS Time Clock';
	const SHORT_NAME  = 'Time Clock';
	const ICONS_SUBDIR = 'assets/icons/';

	/**
	 * @return void
	 */
	public static function register() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_disable_site_icon' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_manifest' ), 0 );
		add_action( 'wp_head', array( __CLASS__, 'print_head' ), 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	/**
	 * PIN kiosk, name kiosk, or My Time Clock page (detected by shortcode).
	 *
	 * @return bool
	 */
	public static function is_timeclock_page() {
		if ( is_admin() ) {
			return false;
		}
		if ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) {
			return false;
		}
		if ( ! is_singular( 'page' ) ) {
			return false;
		}
		return Css_Tc_Shortcodes::is_smotc_front_page();
	}

	/**
	 * Stop WordPress printing the sitewide Site Icon on time clock pages only.
	 *
	 * @return void
	 */
	public static function maybe_disable_site_icon() {
		if ( ! self::is_timeclock_page() ) {
			return;
		}
		remove_action( 'wp_head', 'wp_site_icon', 99 );
	}

	/**
	 * Plugin URL for one file under assets/icons/.
	 *
	 * @param string $file Filename only.
	 * @return string
	 */
	public static function icon_url( $file ) {
		$ver = defined( 'CSS_TC_ADDON_ASSET_VERSION' ) ? CSS_TC_ADDON_ASSET_VERSION : CSS_TC_ADDON_VERSION;
		return CSS_TC_ADDON_URL . self::ICONS_SUBDIR . $file . '?ver=' . rawurlencode( (string) $ver );
	}

	/**
	 * Head tags for the current time clock page.
	 *
	 * @return void
	 */
	public static function print_head() {
		if ( ! self::is_timeclock_page() ) {
			return;
		}

		$favicon  = esc_url( self::icon_url( 'favicon.ico' ) );
		$icon_192 = esc_url( self::icon_url( 'icon-192.png' ) );
		$icon_512 = esc_url( self::icon_url( 'site-icon-512.png' ) );
		$apple    = esc_url( self::icon_url( 'apple-touch-icon.png' ) );
		$manifest = esc_url( self::manifest_link_url() );
		$theme    = esc_attr( self::THEME_COLOR );
		$title    = esc_attr( self::SHORT_NAME );

		echo "\n<!-- css-tc-icons -->\n";
		echo '<link rel="icon" href="' . $favicon . '" sizes="any">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<link rel="icon" type="image/png" sizes="192x192" href="' . $icon_192 . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<link rel="icon" type="image/png" sizes="512x512" href="' . $icon_512 . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<link rel="apple-touch-icon" href="' . $apple . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<meta name="apple-mobile-web-app-title" content="' . $title . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="theme-color" content="' . $theme . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<link rel="manifest" href="' . $manifest . '">' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Manifest URL, including start_url for this page.
	 *
	 * @return string
	 */
	public static function manifest_link_url() {
		$start = self::current_start_url();
		if ( function_exists( 'rest_url' ) ) {
			return add_query_arg( 'start_url', $start, rest_url( 'css-tc/v1/manifest' ) );
		}
		return add_query_arg(
			array(
				'css_tc_manifest' => '1',
				'start_url'       => $start,
			),
			home_url( '/' )
		);
	}

	/**
	 * Path of the page being viewed, so a home-screen icon opens that kiosk or timecard.
	 *
	 * @return string
	 */
	public static function current_start_url() {
		$post = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
		if ( $post instanceof WP_Post && function_exists( 'get_permalink' ) ) {
			$link = get_permalink( $post );
			if ( $link ) {
				$path = wp_parse_url( $link, PHP_URL_PATH );
				if ( is_string( $path ) && '' !== $path ) {
					return self::sanitize_start_url( $path );
				}
			}
		}
		return '/';
	}

	/**
	 * Same-origin path only. Rejects external, protocol-relative, and traversal URLs.
	 *
	 * @param mixed $raw Raw start_url.
	 * @return string
	 */
	public static function sanitize_start_url( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return '/';
		}
		if ( function_exists( 'wp_unslash' ) ) {
			$raw = wp_unslash( $raw );
		}
		$raw = trim( $raw );
		if ( '' === $raw || 0 === strpos( $raw, '//' ) ) {
			return '/';
		}

		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $raw ) ) {
			if ( ! preg_match( '#^https?://#i', $raw ) ) {
				return '/';
			}
			$home_host = self::home_host();
			$parts     = function_exists( 'wp_parse_url' ) ? wp_parse_url( $raw ) : parse_url( $raw );
			$got_host  = ( is_array( $parts ) && isset( $parts['host'] ) ) ? strtolower( (string) $parts['host'] ) : '';
			if ( '' === $home_host || $got_host !== $home_host ) {
				return '/';
			}
			$raw = ( is_array( $parts ) && ! empty( $parts['path'] ) ) ? (string) $parts['path'] : '/';
		}

		$raw = '/' . ltrim( $raw, '/' );
		if ( false !== strpbrk( $raw, "\\<>\"'\r\n" ) || false !== strpos( $raw, '..' ) ) {
			return '/';
		}
		return $raw;
	}

	/**
	 * @return string
	 */
	private static function home_host() {
		if ( ! function_exists( 'home_url' ) ) {
			return '';
		}
		$home = function_exists( 'wp_parse_url' ) ? wp_parse_url( home_url( '/' ) ) : parse_url( home_url( '/' ) );
		return ( is_array( $home ) && isset( $home['host'] ) ) ? strtolower( (string) $home['host'] ) : '';
	}

	/**
	 * Web app manifest array.
	 *
	 * @param mixed $start_url Page path or URL.
	 * @return array<string,mixed>
	 */
	public static function manifest_data( $start_url ) {
		$start_url = self::sanitize_start_url( $start_url );
		$ver       = defined( 'CSS_TC_ADDON_ASSET_VERSION' ) ? CSS_TC_ADDON_ASSET_VERSION : CSS_TC_ADDON_VERSION;
		$base      = CSS_TC_ADDON_URL . self::ICONS_SUBDIR;
		return array(
			'name'             => self::APP_NAME,
			'short_name'       => self::SHORT_NAME,
			'start_url'        => $start_url,
			'display'          => 'standalone',
			'background_color' => self::THEME_COLOR,
			'theme_color'      => self::THEME_COLOR,
			'icons'            => array(
				array(
					'src'     => $base . 'icon-192.png?ver=' . $ver,
					'sizes'   => '192x192',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
				array(
					'src'     => $base . 'icon-512.png?ver=' . $ver,
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
				array(
					'src'     => $base . 'icon-512-maskable.png?ver=' . $ver,
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'maskable',
				),
			),
		);
	}

	/**
	 * @return void
	 */
	public static function register_rest() {
		register_rest_route(
			'css-tc/v1',
			'/manifest',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'rest_manifest' ),
				'args'                => array(
					'start_url' => array(
						'type'     => 'string',
						'required' => false,
					),
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_manifest( $request ) {
		$start = '';
		if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
			$start = (string) $request->get_param( 'start_url' );
		}
		$response = new WP_REST_Response( self::manifest_data( $start ) );
		$response->header( 'Content-Type', 'application/manifest+json; charset=UTF-8' );
		return $response;
	}

	/**
	 * Query-var fallback when REST is unavailable: /?css_tc_manifest=1&start_url=/
	 *
	 * @return void
	 */
	public static function maybe_serve_manifest() {
		if ( ! isset( $_GET['css_tc_manifest'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$start = isset( $_GET['start_url'] ) ? wp_unslash( $_GET['start_url'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		self::send_manifest( is_string( $start ) ? $start : '' );
	}

	/**
	 * @param string $start_url Page path or URL.
	 * @return void
	 */
	public static function send_manifest( $start_url ) {
		$json = wp_json_encode( self::manifest_data( $start_url ) );
		if ( ! $json ) {
			status_header( 500 );
			exit;
		}
		if ( function_exists( 'nocache_headers' ) ) {
			nocache_headers();
		}
		header( 'Content-Type: application/manifest+json; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex' );
		if ( function_exists( 'status_header' ) ) {
			status_header( 200 );
		}
		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}

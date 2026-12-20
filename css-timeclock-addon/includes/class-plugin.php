<?php
/**
 * Main plugin controller.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once CSS_TC_ADDON_DIR . 'includes/compat-aio.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-core.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-time.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-pay-codes.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-overtime.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-holidays.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-status.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-leave.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-leave-ui.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-pay-periods.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-payday.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-lunch.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-quotes.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-employees.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-organization.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-pins.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-import.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-punches.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-corrections.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-day-notes.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-timecard.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-reports.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-ajax.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-admin.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-branding.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-reach.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-icons.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-shortcodes.php';
require_once CSS_TC_ADDON_DIR . 'includes/class-ipgate.php';

/**
 * Singleton that wires admin, shortcodes, assets, and AJAX.
 */
class Css_Tc_Plugin {

	const OPTION_KEY = 'css_tc_addon_settings';

	/**
	 * @var Css_Tc_Plugin|null
	 */
	private static $instance = null;

	/**
	 * @var Css_Tc_Time
	 */
	public $time;

	/**
	 * @var Css_Tc_Pay_Periods
	 */
	public $pay_periods;

	/**
	 * @var Css_Tc_Timecard
	 */
	public $timecard;

	/**
	 * @var Css_Tc_Overtime
	 */
	public $overtime;

	/**
	 * @var Css_Tc_Holidays
	 */
	public $holidays;

	/**
	 * @var Css_Tc_Leave
	 */
	public $leave;

	/**
	 * @var Css_Tc_Status
	 */
	public $status;

	/**
	 * @var Css_Tc_Import
	 */
	public $import;

	/**
	 * @var Css_Tc_Reports
	 */
	public $reports;

	/**
	 * @var Css_Tc_Organization
	 */
	public $organization;

	/**
	 * @var Css_Tc_Employees
	 */
	public $employees;

	/**
	 * @var Css_Tc_Pins
	 */
	public $pins;

	/**
	 * @var Css_Tc_Punches
	 */
	public $punches;

	/**
	 * @var Css_Tc_Corrections
	 */
	public $corrections;

	/**
	 * @var Css_Tc_Day_Notes
	 */
	public $day_notes;

	/**
	 * @var Css_Tc_Lunch
	 */
	public $lunch;

	/**
	 * @return Css_Tc_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->time        = new Css_Tc_Time();
		$this->pay_periods = new Css_Tc_Pay_Periods();
		$this->timecard    = new Css_Tc_Timecard();
		$this->overtime    = new Css_Tc_Overtime();
		$this->holidays    = new Css_Tc_Holidays();
		$this->leave       = new Css_Tc_Leave();
		$this->status      = new Css_Tc_Status();
		$this->reports     = new Css_Tc_Reports();
		$this->organization = new Css_Tc_Organization();
		$this->employees   = new Css_Tc_Employees();
		$this->pins        = new Css_Tc_Pins();
		$this->import      = new Css_Tc_Import();
		$this->punches     = new Css_Tc_Punches();
		$this->punches->register_hooks();
		$this->corrections = new Css_Tc_Corrections();
		$this->day_notes   = new Css_Tc_Day_Notes();
		$this->lunch       = new Css_Tc_Lunch();
		$this->lunch->register_hooks();
		// Drop Endurance_Page_Cache::save_post before it can PURGE on a shift
		// or correction save. Priority -9999 runs before the cache callback.
		add_action( 'save_post', array( __CLASS__, 'suspend_endurance_page_cache' ), -9999, 2 );

		add_action( 'plugins_loaded', array( $this, 'load_textdomain' ) );
		Css_Tc_Core::register();
		add_action( 'init', array( $this, 'register_runtime' ) );
		Css_Tc_Branding::register();
		add_action( 'admin_init', array( $this, 'maybe_create_times_page' ) );
		add_action( 'admin_init', array( $this, 'redirect_legacy_settings_urls' ) );
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval
		add_action( 'css_tc_refresh_dns', array( $this, 'refresh_dns' ) );
		add_action( 'init', array( $this, 'schedule_dns_refresh' ) );
		add_action( 'init', array( __CLASS__, 'maybe_grant_caps' ), 0 );
		add_action( 'init', array( __CLASS__, 'maybe_grant_caps' ), 20 ); // After roles exist.
		add_filter( 'user_has_cap', array( __CLASS__, 'grant_manage_cap' ), 10, 4 );
		add_action( 'admin_init', array( $this, 'guard_admin_pages' ), 1 );
		add_action( 'admin_notices', array( $this, 'maybe_refused_kiosk_notice' ) );
		add_filter( 'plugin_action_links_' . CSS_TC_ADDON_BASENAME, array( $this, 'plugin_action_links' ) );
	}

	/**
	 * Default option values.
	 *
	 * @return array<string,mixed>
	 */
	public static function default_settings() {
		return array_merge(
			Css_Tc_Leave::default_settings(),
			Css_Tc_Lunch::defaults(),
			Css_Tc_Quotes::defaults(),
			array(
				'pin_kiosk_enabled'  => 1,
				'name_kiosk_enabled' => 1,
				'pin_min_length'     => 4,
				'pin_max_length'     => 8,
				'rate_limit_max'     => 5,
				'rate_limit_window'  => 900,
				'ip_allowlist_enabled' => 0,
				'ip_allowlist'         => '',
				'trusted_proxies'      => '',
				'idle_reset_ms'      => 8000,
				'pin_kiosk_page_id'       => 0,
				'name_kiosk_page_id'      => 0,
				'employee_times_page_id'  => 0,
				'times_lookback_days'     => 21,
				'pay_period_length'       => 'biweekly',
				'pay_period_anchor'       => '2026-09-07',
				'missed_clock_out_hours'  => 16,
				'long_shift_hours'        => 16,
				'overtime_enabled'        => 0,
				'overtime_hours'          => 40,
				'overtime_weeks'          => 1,
				'overtime_scope'          => 'combined',
				'assignments_enabled'     => 0,
				'switch_enabled'          => 1,
				'holidays_enabled'        => 0,
				'holiday_hours'           => 8,
				'holidays_observed'       => Css_Tc_Holidays::default_observed(),
				'holidays_custom'         => '',
				'holiday_weekend_shift'   => 1,
				'wide_layout'             => 1,
				'reach_dashboard'         => 1,
				'reach_admin_menu'        => 1,
				'reach_admin_bar'         => 1,
				'reach_nav_menu'          => 1,
				'reach_nav_location'      => 'primary',
				'my_times_url_override'   => '',
			)
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	public function get_settings() {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}
		return wp_parse_args( $stored, self::default_settings() );
	}

	/**
	 * @param array<string,mixed> $settings Partial settings.
	 * @return array<string,mixed>
	 */
	public function update_settings( $settings ) {
		$merged = wp_parse_args( $settings, $this->get_settings() );
		update_option( self::OPTION_KEY, $merged, false );
		return $merged;
	}

	/**
	 * True when All in One Time Clock Lite is still loaded.
	 *
	 * Used only for upgrade coexistence: skip duplicate CPT/taxonomy
	 * registration, keep UTC conversion of leftover AIO clock AJAX, and
	 * hide leftover AIO admin screens. USOTC itself does not require AIO.
	 *
	 * @return bool
	 */
	public static function aio_is_active() {
		return class_exists( 'AIO_Time_Clock_Lite_Actions' ) || class_exists( 'AIO_Time_Clock_Plugin_Lite' );
	}

	/**
	 * Top-level USOTC admin menu slug.
	 *
	 * @return string
	 */
	public static function menu_slug() {
		return 'css-tc-addon';
	}

	/**
	 * Capability that makes someone a timeclock manager.
	 */
	const MANAGE_CAP = 'css_tc_manage';

	/**
	 * Bump when the roles that get MANAGE_CAP change.
	 *
	 * Version 2 re-grants css_tc_manage even when version 1 was already
	 * stored. AIO Lite could rebuild time_clock_admin and drop the cap
	 * while the stored version stayed at 1.
	 */
	const CAPS_VERSION = '2';

	/**
	 * Roles that manage the time clock.
	 *
	 * @return string[]
	 */
	public static function manager_roles() {
		return array( 'administrator', 'time_clock_admin' );
	}

	/**
	 * Give manager roles the USOTC capability.
	 *
	 * Always inspects administrator and time_clock_admin. If either role
	 * exists and lacks css_tc_manage, the cap is restored even when
	 * css_tc_caps_version was already recorded.
	 *
	 * @param bool $force Grant even if the role already has the cap.
	 * @return void
	 */
	public static function maybe_grant_caps( $force = false ) {
		if ( ! function_exists( 'get_role' ) ) {
			return;
		}
		$seen    = array();
		$changed = false;
		foreach ( self::manager_roles() as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			$seen[] = $role_name;
			$has    = ! empty( $role->capabilities[ self::MANAGE_CAP ] );
			if ( $force || ! $has ) {
				$role->add_cap( self::MANAGE_CAP );
				$changed = true;
			}
		}
		$have = get_option( 'css_tc_caps_version', '' );
		if ( $changed || self::CAPS_VERSION !== (string) $have || $force ) {
			update_option( 'css_tc_caps_version', self::CAPS_VERSION, true );
			update_option( 'css_tc_caps_roles', array_values( array_unique( $seen ) ), true );
		}

		// The signed-in user's capabilities may already be loaded for this
		// request; refresh them so the first page after an upgrade works.
		if ( $changed && function_exists( 'wp_get_current_user' ) && did_action( 'set_current_user' ) ) {
			$user = wp_get_current_user();
			if ( $user && $user->exists() ) {
				$user->get_role_caps();
			}
		}
	}

	/**
	 * Tell a manager when kiosk punches were refused in the last hour.
	 *
	 * @return void
	 */
	public function maybe_refused_kiosk_notice() {
		if ( ! is_admin() || ! self::user_can_manage() ) {
			return;
		}
		$summary = $this->pins->refused_kiosk_summary( 3600 );
		if ( empty( $summary ) ) {
			return;
		}
		$dismissed = get_user_meta( get_current_user_id(), 'css_tc_refused_dismissed', true );
		$dismissed = is_array( $dismissed ) ? $dismissed : array();
		$shown     = 0;
		foreach ( $summary as $row ) {
			if ( $shown >= 5 ) {
				break;
			}
			$ip = $row['ip'];
			if ( isset( $dismissed[ $ip ] ) && (int) $dismissed[ $ip ] >= (int) $row['latest'] ) {
				continue;
			}
			$add_url     = wp_nonce_url( admin_url( 'admin-post.php?action=css_tc_allow_refused_ip&ip=' . rawurlencode( $ip ) ), 'css_tc_allow_ip_' . $ip );
			$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=css_tc_dismiss_refused&ip=' . rawurlencode( $ip ) ), 'css_tc_dismiss_refused_' . $ip );
			echo '<div class="notice notice-warning css-tc-refused-notice"><p>';
			echo esc_html(
				sprintf(
					/* translators: 1: number of refused requests, 2: IP address */
					_n( '%1$d kiosk request was refused from %2$s in the last hour. Did an office IP change?', '%1$d kiosk requests were refused from %2$s in the last hour. Did an office IP change?', (int) $row['count'], 'css-timeclock-addon' ),
					(int) $row['count'],
					$ip
				)
			);
			echo ' ' . esc_html__( 'Only add it if you know it is one of your offices; for an office on dynamic DNS, list its hostname instead.', 'css-timeclock-addon' );
			echo '</p><p><a class="button button-primary" href="' . esc_url( $add_url ) . '">' . esc_html__( 'Add this IP to the allowlist', 'css-timeclock-addon' ) . '</a> ';
			echo '<a class="button" href="' . esc_url( $dismiss_url ) . '">' . esc_html__( 'Dismiss', 'css-timeclock-addon' ) . '</a></p></div>';
			++$shown;
		}
	}

	/**
	 * @param array<string,array<string,mixed>> $schedules Cron schedules.
	 * @return array<string,array<string,mixed>>
	 */
	public static function cron_schedules( $schedules ) {
		$schedules['css_tc_five_minutes'] = array(
			'interval' => Css_Tc_Pins::DNS_REFRESH,
			'display'  => 'Every five minutes (USOTC office hostnames)',
		);
		return $schedules;
	}

	/**
	 * Every hostname in the office allowlist or a location's office network.
	 *
	 * @return string[]
	 */
	public function office_hosts() {
		$settings = $this->get_settings();
		$hosts    = $this->pins->parse_allowlist( (string) ( $settings['ip_allowlist'] ?? '' ) )['hosts'];
		return array_values( array_unique( array_merge( $hosts, $this->organization->location_hosts() ) ) );
	}

	/**
	 * Keep office hostnames looked up in the background, only while any exist.
	 *
	 * @return void
	 */
	public function schedule_dns_refresh() {
		$next = wp_next_scheduled( 'css_tc_refresh_dns' );
		$want = ! empty( $this->office_hosts() );
		if ( $want && ! $next ) {
			wp_schedule_event( time() + 60, 'css_tc_five_minutes', 'css_tc_refresh_dns' );
		} elseif ( ! $want && $next ) {
			wp_clear_scheduled_hook( 'css_tc_refresh_dns' );
		}
	}

	/**
	 * @return void
	 */
	public function refresh_dns() {
		$this->pins->refresh_hosts( $this->office_hosts() );
	}

	/**
	 * Capability used for USOTC admin screens.
	 *
	 * css_tc_manage is granted to administrators and the Time Clock Admin
	 * role. Administrators also satisfy the cap through grant_manage_cap.
	 *
	 * @return string
	 */
	public static function admin_capability() {
		return self::MANAGE_CAP;
	}

	/**
	 * @return bool
	 */
	public static function user_can_manage() {
		return current_user_can( 'manage_options' ) || current_user_can( self::MANAGE_CAP );
	}

	/**
	 * Administrators may open manager screens before the role is granted
	 * css_tc_manage. Time Clock Admin already has that cap and not manage_options.
	 *
	 * @param array<string,bool> $allcaps All capabilities for the user.
	 * @param string[]           $caps    Required primitive capabilities.
	 * @param array<int,mixed>   $args    Capability check arguments.
	 * @param WP_User            $user    User being checked.
	 * @return array<string,bool>
	 */
	public static function grant_manage_cap( $allcaps, $caps, $args, $user ) {
		unset( $args, $user );
		if ( ! empty( $allcaps['manage_options'] ) && in_array( self::MANAGE_CAP, (array) $caps, true ) ) {
			$allcaps[ self::MANAGE_CAP ] = true;
		}
		return $allcaps;
	}

	/**
	 * Write one line to the PHP error log when WP_DEBUG is on.
	 *
	 * @param string $label   What finished.
	 * @param float  $started microtime( true ) from the start of the save.
	 * @return void
	 */
	public static function log_timing( $label, $started ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}
		error_log( sprintf( 'css_tc %s seconds=%.3f', $label, microtime( true ) - (float) $started ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
	}

	/**
	 * Unhook the old Bluehost/Endurance page cache while this add-on writes a
	 * shift or a css_tc_correction. That callback issues a blocking PURGE.
	 *
	 * @param int          $post_id Post ID.
	 * @param WP_Post|null $post    Post.
	 * @return void
	 */
	public static function suspend_endurance_page_cache( $post_id = 0, $post = null ) {
		$type = '';
		if ( is_object( $post ) && isset( $post->post_type ) ) {
			$type = (string) $post->post_type;
		} elseif ( function_exists( 'get_post_type' ) ) {
			$type = (string) get_post_type( $post_id );
		}
		if ( Css_Tc_Punches::POST_TYPE !== $type && Css_Tc_Corrections::POST_TYPE !== $type ) {
			return;
		}
		self::unhook_endurance_page_cache();
	}

	/**
	 * Remove Endurance_Page_Cache::save_post if that class is loaded.
	 * Instance and static callbacks are both removed. Other save_post hooks stay.
	 *
	 * @return void
	 */
	public static function unhook_endurance_page_cache() {
		if ( ! class_exists( 'Endurance_Page_Cache' ) ) {
			return;
		}
		global $wp_filter;
		if ( ! isset( $wp_filter['save_post'] ) ) {
			return;
		}
		$hook   = $wp_filter['save_post'];
		$groups = array();
		if ( is_object( $hook ) && isset( $hook->callbacks ) && is_array( $hook->callbacks ) ) {
			$groups = $hook->callbacks;
		} elseif ( is_array( $hook ) ) {
			$groups = $hook;
		}
		$remove = array();
		foreach ( $groups as $priority => $callbacks ) {
			if ( ! is_array( $callbacks ) ) {
				continue;
			}
			foreach ( $callbacks as $callback ) {
				if ( ! is_array( $callback ) || ! isset( $callback['function'] ) ) {
					continue;
				}
				$fn = $callback['function'];
				if ( is_string( $fn ) && 'Endurance_Page_Cache::save_post' === $fn ) {
					$remove[] = array( $fn, (int) $priority );
					continue;
				}
				if ( ! is_array( $fn ) || ! isset( $fn[0], $fn[1] ) || 'save_post' !== $fn[1] ) {
					continue;
				}
				$target = $fn[0];
				$match  = ( is_object( $target ) && $target instanceof Endurance_Page_Cache ) || ( is_string( $target ) && 'Endurance_Page_Cache' === $target );
				if ( $match ) {
					$remove[] = array( $fn, (int) $priority );
				}
			}
		}
		foreach ( $remove as $item ) {
			remove_action( 'save_post', $item[0], $item[1] );
		}
	}

	/**
	 * USOTC admin pages, and leftover AIO pages during upgrade, are for
	 * managers only.
	 *
	 * @return void
	 */
	public function guard_admin_pages() {
		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $page ) {
			return;
		}
		$ours = ( 0 === strpos( $page, 'css-tc-' ) ) || ( 'aio-monitoring-sub' === $page ) || ( 'aio-reports-sub' === $page );
		$aio  = self::aio_is_active() && 0 === strpos( $page, 'aio-' );
		if ( ! $ours && ! $aio ) {
			return;
		}
		if ( self::user_can_manage() ) {
			return;
		}
		wp_die( esc_html__( 'Only time clock managers can open this page.', 'css-timeclock-addon' ), '', array( 'response' => 403 ) );
	}

	/**
	 * Old Settings URLs from the add-on era keep working.
	 *
	 * @return void
	 */
	public function redirect_legacy_settings_urls() {
		if ( ! is_admin() || wp_doing_ajax() ) {
			return;
		}
		global $pagenow;
		if ( 'options-general.php' !== $pagenow ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 0 !== strpos( $page, 'css-tc-' ) ) {
			return;
		}
		$args = array( 'page' => $page );
		if ( isset( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$args['tab'] = sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'css-timeclock-addon', false, dirname( CSS_TC_ADDON_BASENAME ) . '/languages' );
	}

	public function register_runtime() {
		$this->corrections->register();
		$this->corrections->maybe_upgrade_schema();
		Css_Tc_Ajax::register();
		Css_Tc_Admin::register();
		$this->reports->register_hooks();
		$this->organization->register_hooks();
		$this->holidays->register_hooks();
		$this->status->register_hooks();
		$this->import->register_hooks();
		$this->leave->register();
		Css_Tc_Leave_Ui::register();
		Css_Tc_Shortcodes::register();
		Css_Tc_Ipgate::register();
		Css_Tc_Icons::register();
		Css_Tc_Reach::register();
	}

	/**
	 * Upgrades from 1.1.x get the employee times page without a reactivation.
	 *
	 * @return void
	 */
	public function maybe_create_times_page() {
		if ( ! self::user_can_manage() ) {
			return;
		}
		$settings = $this->get_settings();
		$page_id  = isset( $settings['employee_times_page_id'] ) ? (int) $settings['employee_times_page_id'] : 0;
		if ( $page_id && get_post_status( $page_id ) && 'trash' !== get_post_status( $page_id ) ) {
			return;
		}
		Css_Tc_Shortcodes::create_public_pages();
	}

	/**
	 * @param array<string,string> $links Plugin row links.
	 * @return array<string,string>
	 */
	public function plugin_action_links( $links ) {
		$url = Css_Tc_Admin::settings_url();
		$links['settings'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'css-timeclock-addon' ) . '</a>';
		return $links;
	}

	/**
	 * Activation: defaults + kiosk pages.
	 *
	 * @return void
	 */
	public static function activate() {
		$existing = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $existing ) || empty( $existing ) ) {
			add_option( self::OPTION_KEY, self::default_settings(), '', false );
		} else {
			update_option( self::OPTION_KEY, wp_parse_args( $existing, self::default_settings() ), false );
		}

		Css_Tc_Core::activate();
		Css_Tc_Shortcodes::create_public_pages();
		css_tc_addon()->organization->seed_default_locations();
		css_tc_addon()->corrections->maybe_upgrade_schema();
		self::maybe_grant_caps( true );
	}

	/**
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'css_tc_refresh_dns' );
		// Pages and hashed PINs are left in place so reactivation is non-destructive.
	}
}

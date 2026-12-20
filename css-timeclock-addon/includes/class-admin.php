<?php
/**
 * Admin settings and per-employee PIN management.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Top-level USOTC admin menu and screens.
 */
class Css_Tc_Admin {

	const MENU_SLUG       = 'css-tc-addon';
	const MONITORING_SLUG = 'css-tc-monitoring';
	const SHIFTS_SLUG     = 'css-tc-shifts';

	/**
	 * @return void
	 */
	public static function register() {
		$self = new self();
		add_action( 'admin_menu', array( $self, 'add_menu' ), 25 );
		add_action( 'admin_menu', array( $self, 'replace_monitoring_screen' ), 30 );
		add_action( 'admin_menu', array( $self, 'organize_menu' ), 1001 );
		add_filter( 'submenu_file', array( $self, 'highlight_tab_menu' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $self, 'enqueue' ) );
		add_action( 'admin_footer', array( $self, 'pin_clock_menu_target' ) );
	}

	/**
	 * @return void
	 */
	public function add_menu() {
		$cap = Css_Tc_Plugin::admin_capability();

		add_menu_page(
			Css_Tc_Branding::FULL_NAME,
			Css_Tc_Branding::BRAND,
			$cap,
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-clock',
			58
		);
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Timecards', 'css-timeclock-addon' ),
			__( 'Timecards', 'css-timeclock-addon' ),
			$cap,
			'css-tc-timecards',
			array( $this, 'render_timecards' )
		);
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Who\'s working', 'css-timeclock-addon' ),
			__( 'Who\'s working', 'css-timeclock-addon' ),
			$cap,
			self::MONITORING_SLUG,
			array( $this, 'render_monitoring' )
		);
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Shifts', 'css-timeclock-addon' ),
			__( 'Shifts', 'css-timeclock-addon' ),
			$cap,
			self::SHIFTS_SLUG,
			array( $this, 'render_shifts' )
		);
		// Older Who's working links used AIO's monitoring slug.
		add_submenu_page(
			self::MENU_SLUG,
			__( 'Who\'s working', 'css-timeclock-addon' ),
			__( 'Who\'s working', 'css-timeclock-addon' ),
			$cap,
			'aio-monitoring-sub',
			array( $this, 'render_monitoring' )
		);
	}

	/**
	 * @param string $hook Current admin hook.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( $this->is_aio_admin_screen( $hook ) ) {
			$this->enqueue_aio_upsell_hide();
		}

		$is_timecards  = ( false !== strpos( (string) $hook, 'css-tc-timecards' ) );
		$is_monitoring = ( false !== strpos( (string) $hook, 'aio-monitoring-sub' ) )
			|| ( false !== strpos( (string) $hook, self::MONITORING_SLUG ) )
			|| ( false !== strpos( (string) $hook, Css_Tc_Leave_Ui::PAGE ) )
			|| ( false !== strpos( (string) $hook, self::SHIFTS_SLUG ) )
			|| ( false !== strpos( (string) $hook, Css_Tc_Reports::PAGE_SLUG ) );
		$is_ours       = $is_timecards || $is_monitoring || ( false !== strpos( (string) $hook, 'css-tc-addon' ) );
		if ( ! $is_ours ) {
			return;
		}

		if ( $is_monitoring ) {
			wp_enqueue_style(
				'css-tc-admin',
				CSS_TC_ADDON_URL . 'admin/css/admin.css',
				array(),
				CSS_TC_ADDON_ASSET_VERSION
			);
			return;
		}

		if ( $is_timecards ) {
			wp_enqueue_style(
				'css-tc-admin',
				CSS_TC_ADDON_URL . 'admin/css/admin.css',
				array(),
				CSS_TC_ADDON_ASSET_VERSION
			);
		}

		if ( $is_timecards ) {
			wp_enqueue_style(
				'css-tc-timecard',
				CSS_TC_ADDON_URL . 'public/css/timecard.css',
				array(),
				CSS_TC_ADDON_ASSET_VERSION
			);
			wp_enqueue_script(
				'css-tc-timecard',
				CSS_TC_ADDON_URL . 'public/js/timecard.js',
				array(),
				CSS_TC_ADDON_ASSET_VERSION,
				true
			);
			return;
		}

		wp_enqueue_style(
			'css-tc-admin',
			CSS_TC_ADDON_URL . 'admin/css/admin.css',
			array(),
			CSS_TC_ADDON_ASSET_VERSION
		);

		wp_enqueue_script(
			'css-tc-admin',
			CSS_TC_ADDON_URL . 'admin/js/admin.js',
			array(),
			CSS_TC_ADDON_ASSET_VERSION,
			true
		);

		wp_localize_script(
			'css-tc-admin',
			'cssTcAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( Css_Tc_Ajax::ADMIN_NONCE ),
				'strings' => array(
					'confirmClear' => __( 'Remove this employee PIN? They will not be able to use the kiosk until a new PIN is set.', 'css-timeclock-addon' ),
					'saving'       => __( 'Saving…', 'css-timeclock-addon' ),
					'saved'        => __( 'Saved.', 'css-timeclock-addon' ),
					'error'        => __( 'Something went wrong. Try again.', 'css-timeclock-addon' ),
					'notSet'       => __( 'Not set', 'css-timeclock-addon' ),
					'set'          => __( 'Set', 'css-timeclock-addon' ),
					'showPin'      => __( 'Show PIN', 'css-timeclock-addon' ),
					'hidePin'      => __( 'Hide PIN', 'css-timeclock-addon' ),
					'confirmReject'=> __( 'Reject this suggestion? Punches will stay unchanged.', 'css-timeclock-addon' ),
					'approved'     => __( 'Approved', 'css-timeclock-addon' ),
					'rejected'     => __( 'Rejected', 'css-timeclock-addon' ),
					'pending'      => __( 'Pending review', 'css-timeclock-addon' ),
				),
			)
		);

		$css_tc_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'payday' === $css_tc_tab && false !== strpos( (string) $hook, 'css-tc-addon' ) ) {
			wp_enqueue_script(
				'css-tc-payday-calc',
				CSS_TC_ADDON_URL . 'admin/js/payday-calc.js',
				array(),
				CSS_TC_ADDON_ASSET_VERSION,
				true
			);
			wp_enqueue_script(
				'css-tc-payday',
				CSS_TC_ADDON_URL . 'admin/js/payday.js',
				array( 'css-tc-payday-calc', 'css-tc-admin' ),
				CSS_TC_ADDON_ASSET_VERSION,
				true
			);
			$css_tc_months    = array();
			$css_tc_days      = array();
			$css_tc_day_names = array();
			for ( $css_tc_m = 1; $css_tc_m <= 12; $css_tc_m++ ) {
				$css_tc_months[] = Css_Tc_Payday::month_short( $css_tc_m );
			}
			for ( $css_tc_d = 0; $css_tc_d < 7; $css_tc_d++ ) {
				$css_tc_days[]      = Css_Tc_Payday::weekday_short( $css_tc_d );
				$css_tc_day_names[] = Css_Tc_Payday::weekday_name( $css_tc_d );
			}
			wp_localize_script(
				'css-tc-payday',
				'cssTcPayday',
				array(
					'today'    => css_tc_addon()->time->site_today(),
					'months'   => $css_tc_months,
					'days'     => $css_tc_days,
					'dayNames' => $css_tc_day_names,
					'engine'   => array(
						'length' => css_tc_addon()->pay_periods->length(),
						'anchor' => css_tc_addon()->pay_periods->anchor(),
					),
					'strings'  => array(
						'needAnchor' => __( 'Choose a pay period start date.', 'css-timeclock-addon' ),
						'daysWord'   => __( 'days', 'css-timeclock-addon' ),
						'auto'       => __( 'auto from frequency', 'css-timeclock-addon' ),
						'engine'     => __( 'timecard pay period', 'css-timeclock-addon' ),
						'through'    => __( 'through', 'css-timeclock-addon' ),
						'payday'     => __( 'Payday', 'css-timeclock-addon' ),
						'saved'      => __( 'Saved.', 'css-timeclock-addon' ),
						'error'      => __( 'Something went wrong. Try again.', 'css-timeclock-addon' ),
					),
				)
			);
		}
	}

	/**
	 * AIO Lite screens, plus Kiosk & PINs in case a Pro control is rendered there.
	 *
	 * @param string $hook Current admin hook.
	 * @return bool
	 */
	private function is_aio_admin_screen( $hook ) {
		$hook    = (string) $hook;
		$screens = array(
			'aio-tc-lite',
			'aio-monitoring-sub',
			'aio-employees-sub',
			'aio-department-sub',
			'aio-shifts-sub',
			'aio-reports-sub',
			'css-tc-addon',
		);

		foreach ( $screens as $screen ) {
			if ( false !== strpos( $hook, $screen ) ) {
				return true;
			}
		}

		if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}

		$page = sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return in_array( $page, $screens, true );
	}

	/**
	 * Stylesheet (and a small script) that hides Pro promos. Does not change AIO files.
	 *
	 * @return void
	 */
	private function enqueue_aio_upsell_hide() {
		wp_enqueue_style(
			'css-tc-aio-upsell',
			CSS_TC_ADDON_URL . 'admin/css/aio-upsell.css',
			array(),
			CSS_TC_ADDON_ASSET_VERSION
		);

		wp_enqueue_script(
			'css-tc-aio-upsell',
			CSS_TC_ADDON_URL . 'admin/js/aio-upsell.js',
			array(),
			CSS_TC_ADDON_ASSET_VERSION,
			true
		);
	}

	/**
	 * @return void
	 */
	public function render_page() {
		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to manage the time clock kiosk.', 'css-timeclock-addon' ) );
		}

		$settings  = css_tc_addon()->get_settings();
		$employees = css_tc_addon()->employees->list_for_admin();
		$tab       = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'settings', 'payday', 'holidays', 'leave', 'pins', 'import', 'locations', 'corrections' ), true ) ) {
			$tab = 'settings';
		}

		$pin_page   = ! empty( $settings['pin_kiosk_page_id'] ) ? get_permalink( (int) $settings['pin_kiosk_page_id'] ) : '';
		$name_page  = ! empty( $settings['name_kiosk_page_id'] ) ? get_permalink( (int) $settings['name_kiosk_page_id'] ) : '';
		$times_page = ! empty( $settings['employee_times_page_id'] ) ? get_permalink( (int) $settings['employee_times_page_id'] ) : '';
		$queue      = css_tc_addon()->corrections->admin_queue();
		$base_url = self::settings_url();

		include CSS_TC_ADDON_DIR . 'admin/views/settings-page.php';
	}

	/**
	 * Swap AIO's Real Time Monitoring callback for the USOTC screen when
	 * AIO Lite is still active during upgrade.
	 *
	 * @return void
	 */
	public function replace_monitoring_screen() {
		if ( ! Css_Tc_Plugin::aio_is_active() || ! function_exists( 'get_plugin_page_hookname' ) ) {
			return;
		}

		$hook = get_plugin_page_hookname( 'aio-monitoring-sub', 'aio-tc-lite' );
		if ( '' === $hook ) {
			return;
		}

		remove_all_actions( $hook );
		add_action( $hook, array( $this, 'render_monitoring' ) );
	}

	/**
	 * Recent shift posts, in the site timezone.
	 *
	 * @return void
	 */
	public function render_shifts() {
		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view shifts.', 'css-timeclock-addon' ) );
		}

		$paged = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$query = new WP_Query(
			array(
				'post_type'      => Css_Tc_Punches::POST_TYPE,
				'post_status'    => array( 'publish', 'private' ),
				'posts_per_page' => 50,
				'paged'          => $paged,
				'orderby'        => 'ID',
				'order'          => 'DESC',
			)
		);
		$shifts = array();
		$time   = css_tc_addon()->time;
		foreach ( $query->posts as $post ) {
			$clock_in  = (string) get_post_meta( $post->ID, 'employee_clock_in_time', true );
			$clock_out = (string) get_post_meta( $post->ID, 'employee_clock_out_time', true );
			$author    = (int) $post->post_author;
			$shifts[]  = array(
				'id'        => (int) $post->ID,
				'name'      => css_tc_addon()->employees->display_name( $author ),
				'clock_in'  => '' !== $clock_in ? $time->format_site( $clock_in, 'M j, Y g:i A' ) : '—',
				'clock_out' => '' !== $clock_out ? $time->format_site( $clock_out, 'M j, Y g:i A' ) : __( 'Open', 'css-timeclock-addon' ),
				'timecard'  => self::timecards_url( array( 'employee' => $author ) ),
			);
		}
		$total_pages = (int) $query->max_num_pages;
		include CSS_TC_ADDON_DIR . 'admin/views/shifts-page.php';
	}

	/**
	 * Working now, plus missed clock-outs, in the site timezone.
	 *
	 * @return void
	 */
	public function render_monitoring() {
		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view who is working.', 'css-timeclock-addon' ) );
		}

		$snapshot = css_tc_addon()->punches->monitoring_snapshot();
		include CSS_TC_ADDON_DIR . 'admin/views/monitoring-page.php';
	}

	/**
	 * USOTC → Timecards. Any employee, read-only outside the current period.
	 *
	 * @return void
	 */
	public function render_timecards() {
		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to view timecards.', 'css-timeclock-addon' ) );
		}

		$employees = css_tc_addon()->employees->list_for_admin();
		usort(
			$employees,
			static function ( $a, $b ) {
				return strcasecmp(
					css_tc_addon()->employees->display_name( (int) $a->ID ),
					css_tc_addon()->employees->display_name( (int) $b->ID )
				);
			}
		);

		$requested = isset( $_GET['employee'] ) ? absint( $_GET['employee'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$ids       = array();
		foreach ( $employees as $user ) {
			$ids[] = (int) $user->ID;
		}
		if ( $requested && in_array( $requested, $ids, true ) ) {
			$user_id = $requested;
		} elseif ( ! empty( $ids ) ) {
			$user_id = $ids[0];
		} else {
			$user_id = 0;
		}

		$period_start = isset( $_GET['period'] ) ? sanitize_text_field( wp_unslash( $_GET['period'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$period       = css_tc_addon()->pay_periods->period_by_start( $period_start );
		if ( ! $period ) {
			$period = css_tc_addon()->pay_periods->current_period();
		}

		$sheet    = ( $user_id && $period ) ? css_tc_addon()->timecard->build( $user_id, $period ) : null;
		$index    = array_search( $user_id, $ids, true );
		$prev_id  = ( false !== $index && $index > 0 ) ? $ids[ $index - 1 ] : 0;
		$next_id  = ( false !== $index && $index < count( $ids ) - 1 ) ? $ids[ $index + 1 ] : 0;
		$periods  = css_tc_addon()->pay_periods->dropdown_periods( 6 );
		$edit_day = isset( $_GET['edit_day'] ) ? sanitize_text_field( wp_unslash( $_GET['edit_day'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $edit_day ) ) {
			$edit_day = '';
		}
		$notice     = '';
		$form_error = '';
		if ( isset( $_GET['css_tc_notice'] ) && 'edited' === sanitize_key( wp_unslash( $_GET['css_tc_notice'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$notice = __( 'Saved.', 'css-timeclock-addon' );
		} elseif ( isset( $_GET['css_tc_notice'] ) && 'noted' === sanitize_key( wp_unslash( $_GET['css_tc_notice'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$notice = __( 'Day note saved.', 'css-timeclock-addon' );
		}
		$manager_draft = get_transient( 'css_tc_manager_draft_' . get_current_user_id() );
		if ( ! is_array( $manager_draft ) ) {
			$manager_draft = array();
		}
		delete_transient( 'css_tc_manager_draft_' . get_current_user_id() );
		$day_note_draft = get_transient( 'css_tc_day_note_draft_' . get_current_user_id() );
		if ( ! is_array( $day_note_draft ) ) {
			$day_note_draft = array();
		}
		delete_transient( 'css_tc_day_note_draft_' . get_current_user_id() );
		$stored_error = (string) get_transient( 'css_tc_manager_error_' . get_current_user_id() );
		if ( '' !== $stored_error ) {
			delete_transient( 'css_tc_manager_error_' . get_current_user_id() );
			$form_error = $stored_error;
		}

		include CSS_TC_ADDON_DIR . 'admin/views/timecard-page.php';
	}

	/**
	 * USOTC settings page (optionally a tab).
	 *
	 * @param string $tab Tab slug or ''.
	 * @return string
	 */
	public static function settings_url( $tab = '' ) {
		$url = admin_url( 'admin.php?page=css-tc-addon' );
		return '' !== $tab ? $url . '&tab=' . rawurlencode( $tab ) : $url;
	}

	/**
	 * Visible heading for a TC-Config tab.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	public static function settings_tab_title( $tab ) {
		$titles = array(
			'settings'    => __( 'TC-Config', 'css-timeclock-addon' ),
			'payday'      => __( 'Pay & Payday', 'css-timeclock-addon' ),
			'holidays'    => __( 'Holidays', 'css-timeclock-addon' ),
			'leave'       => __( 'PTO & sick', 'css-timeclock-addon' ),
			'pins'        => __( 'Employee', 'css-timeclock-addon' ),
			'import'      => __( 'Import employees', 'css-timeclock-addon' ),
			'locations'   => __( 'Locations & departments', 'css-timeclock-addon' ),
			'corrections' => __( 'Corrections', 'css-timeclock-addon' ),
		);
		return isset( $titles[ $tab ] ) ? $titles[ $tab ] : $titles['settings'];
	}

	/**
	 * Full product name at the top of every USOTC admin screen.
	 *
	 * @return void
	 */
	public static function render_brand_banner() {
		echo '<div class="css-tc-brand-banner">';
		echo '<p class="css-tc-brand-banner__name">' . esc_html( Css_Tc_Branding::FULL_NAME ) . '</p>';
		echo '</div>';
	}

	/**
	 * One clear USOTC menu: Timecards, Reports, Who's working, Shifts,
	 * Corrections, Time off, Employee, Locations, TC-Config.
	 *
	 * @return void
	 */
	public function organize_menu() {
		global $submenu;
		$parent = self::MENU_SLUG;
		if ( empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
			return;
		}

		if ( Css_Tc_Plugin::aio_is_active() ) {
			remove_menu_page( 'aio-tc-lite' );
		}

		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			remove_menu_page( $parent );
			return;
		}

		$by_slug = array();
		foreach ( $submenu[ $parent ] as $item ) {
			if ( is_array( $item ) && isset( $item[2] ) ) {
				$by_slug[ (string) $item[2] ] = $item;
			}
		}

		$cap     = Css_Tc_Plugin::admin_capability();
		$pending = css_tc_addon()->corrections->pending_count();
		$badge   = $pending > 0
			? ' <span class="awaiting-mod count-' . (int) $pending . '"><span class="pending-count">' . (int) $pending . '</span></span>'
			: '';
		$tab_url = static function ( $tab ) {
			return 'admin.php?page=css-tc-addon&tab=' . $tab;
		};

		$ordered   = array();
		$ordered[] = array( __( 'Timecards', 'css-timeclock-addon' ), $cap, 'css-tc-timecards', __( 'Timecards', 'css-timeclock-addon' ) );
		if ( isset( $by_slug[ Css_Tc_Reports::PAGE_SLUG ] ) ) {
			$item      = $by_slug[ Css_Tc_Reports::PAGE_SLUG ];
			$item[0]   = __( 'Reports', 'css-timeclock-addon' );
			$item[1]   = Css_Tc_Reports::menu_capability(
				current_user_can( Css_Tc_Plugin::MANAGE_CAP ),
				current_user_can( 'manage_options' )
			);
			$ordered[] = $item;
		}
		$ordered[] = array( __( 'Who\'s working', 'css-timeclock-addon' ), $cap, self::MONITORING_SLUG, __( 'Who\'s working', 'css-timeclock-addon' ) );
		$ordered[] = array( __( 'Shifts', 'css-timeclock-addon' ), $cap, self::SHIFTS_SLUG, __( 'Shifts', 'css-timeclock-addon' ) );
		$ordered[] = array( __( 'PIN time clock', 'css-timeclock-addon' ) . ' &#8599;', $cap, Css_Tc_Shortcodes::preferred_kiosk_url(), __( 'PIN time clock', 'css-timeclock-addon' ) );
		$ordered[] = array( __( 'Corrections', 'css-timeclock-addon' ) . $badge, $cap, $tab_url( 'corrections' ), __( 'Corrections', 'css-timeclock-addon' ) );
		if ( css_tc_addon()->leave->any_enabled() ) {
			$leave_pending = css_tc_addon()->leave->pending_count();
			$leave_badge   = $leave_pending > 0
				? ' <span class="awaiting-mod count-' . (int) $leave_pending . '"><span class="pending-count">' . (int) $leave_pending . '</span></span>'
				: '';
			$ordered[] = array( __( 'Time off', 'css-timeclock-addon' ) . $leave_badge, $cap, Css_Tc_Leave_Ui::PAGE, __( 'Time off', 'css-timeclock-addon' ) );
		}
		$ordered[] = array( __( 'Employee', 'css-timeclock-addon' ), $cap, $tab_url( 'pins' ), __( 'Employee', 'css-timeclock-addon' ) );
		$ordered[] = array( __( 'Locations & departments', 'css-timeclock-addon' ), $cap, $tab_url( 'locations' ), __( 'Locations & departments', 'css-timeclock-addon' ) );
		$ordered[] = array( __( 'Holidays', 'css-timeclock-addon' ), $cap, $tab_url( 'holidays' ), __( 'Holidays', 'css-timeclock-addon' ) );
		$ordered[] = array( __( 'TC-Config', 'css-timeclock-addon' ), $cap, 'css-tc-addon', __( 'TC-Config', 'css-timeclock-addon' ) );

		$submenu[ $parent ] = array_values( $ordered ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		if ( css_tc_addon()->organization->enabled() ) {
			remove_submenu_page( 'users.php', 'edit-tags.php?taxonomy=department' );
		}
	}

	/**
	 * Open the "PIN time clock" menu link in a new tab so the admin stays put.
	 *
	 * @return void
	 */
	public function pin_clock_menu_target() {
		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			return;
		}
		?>
		<script>
		(function () {
			var url = <?php echo wp_json_encode( Css_Tc_Shortcodes::preferred_kiosk_url() ); ?>;
			var links = document.querySelectorAll('#adminmenu a');
			for (var i = 0; i < links.length; i++) {
				if (links[i].getAttribute('href') === url) {
					links[i].setAttribute('target', '_blank');
					links[i].setAttribute('rel', 'noopener');
				}
			}
		})();
		</script>
		<?php
	}

	/**
	 * Highlight the right menu item on the tabbed USOTC settings page.
	 *
	 * @param string|null $submenu_file Current submenu file.
	 * @param string      $parent_file  Current parent.
	 * @return string|null
	 */
	public function highlight_tab_menu( $submenu_file, $parent_file ) {
		unset( $parent_file );
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'css-tc-addon' === $page && in_array( $tab, array( 'corrections', 'pins', 'import', 'locations', 'holidays' ), true ) ) {
			return 'admin.php?page=css-tc-addon&tab=' . ( 'import' === $tab ? 'pins' : $tab );
		}
		return $submenu_file;
	}

	/**
	 * One line per hostname in a list: where it points and when it was checked.
	 *
	 * @param string $raw List text (allowlist or a location's office network).
	 * @return void
	 */
	public static function render_host_status( $raw ) {
		$pins  = css_tc_addon()->pins;
		$hosts = $pins->parse_allowlist( (string) $raw )['hosts'];
		if ( empty( $hosts ) ) {
			return;
		}
		echo '<ul class="css-tc-host-status">';
		foreach ( $hosts as $host ) {
			$st  = $pins->host_status( $host );
			$ago = $st['checked'] ? human_time_diff( (int) $st['checked'] ) : '';
			if ( empty( $st['ips'] ) ) {
				/* translators: %s: hostname */
				$text  = sprintf( __( '%s could not be looked up yet, so it matches no one. Check the spelling, or that the name is active.', 'css-timeclock-addon' ), $host );
				$class = 'css-tc-host-status__bad';
			} elseif ( ! empty( $st['failed'] ) ) {
				$text  = sprintf(
					/* translators: 1: hostname, 2: addresses, 3: time ago */
					__( '%1$s → %2$s (last lookup failed %3$s ago; still using the last address that worked).', 'css-timeclock-addon' ),
					$host,
					implode( ', ', $st['ips'] ),
					$ago
				);
				$class = 'css-tc-host-status__warn';
			} else {
				$text  = sprintf(
					/* translators: 1: hostname, 2: addresses, 3: time ago */
					__( '%1$s → %2$s (checked %3$s ago).', 'css-timeclock-addon' ),
					$host,
					implode( ', ', $st['ips'] ),
					$ago
				);
				$class = 'css-tc-host-status__ok';
			}
			echo '<li class="' . esc_attr( $class ) . '">' . esc_html( $text ) . '</li>';
		}
		echo '</ul>';
	}

	/**
	 * @param array<string,mixed> $args Query args.
	 * @return string
	 */
	public static function timecards_url( $args = array() ) {
		$base = admin_url( 'admin.php?page=css-tc-timecards' );
		if ( ! empty( $args ) ) {
			$base = add_query_arg( $args, $base );
		}
		return $base;
	}
}

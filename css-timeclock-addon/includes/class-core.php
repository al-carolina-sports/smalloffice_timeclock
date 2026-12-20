<?php
/**
 * Standalone time-clock data model: shift posts, department taxonomy,
 * staff roles, and leftover AIO Lite shortcodes.
 *
 * Registers the same objects All in One Time Clock Lite used so historical
 * shifts, departments, PINs, and employee roles keep working after that
 * plugin is deactivated. Registration is skipped when the object already
 * exists, so both plugins can be active for a moment during upgrade
 * without a fatal redeclare or duplicate-registration conflict.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Owns the shift CPT, user department taxonomy, and clockable roles.
 */
class Css_Tc_Core {

	const SHIFT_TYPE     = 'shift';
	const DEPARTMENT_TAX = 'department';

	/**
	 * @return void
	 */
	public static function register() {
		$self = new self();
		add_action( 'init', array( $self, 'register_roles' ), 4 );
		add_action( 'init', array( $self, 'register_shift_type' ), 5 );
		add_action( 'init', array( $self, 'register_department_taxonomy' ), 5 );
		add_action( 'init', array( $self, 'register_legacy_shortcodes' ), 20 );
		add_action( 'admin_init', array( $self, 'maybe_import_aio_company' ) );
	}

	/**
	 * If AIO Lite stored a company name and USOTC has no companies yet,
	 * copy that name into Locations & departments. Wages and AIO display
	 * options are unused by USOTC and are left in the options table.
	 *
	 * @return void
	 */
	public function maybe_import_aio_company() {
		if ( ! Css_Tc_Plugin::user_can_manage() ) {
			return;
		}
		if ( get_option( 'css_tc_imported_aio_company', '' ) ) {
			return;
		}
		$name = get_option( 'aio_company_name', '' );
		$name = is_string( $name ) ? trim( sanitize_text_field( $name ) ) : '';
		update_option( 'css_tc_imported_aio_company', '1', false );
		if ( '' === $name ) {
			return;
		}
		$org = css_tc_addon()->organization;
		if ( ! empty( $org->companies() ) ) {
			return;
		}
		$org->upsert(
			'companies',
			array(
				'id'   => 0,
				'name' => $name,
			)
		);
	}

	/**
	 * Staff roles AIO Lite created, plus older aio_tc_* aliases.
	 *
	 * Existing roles are left untouched so current users keep their caps.
	 * Missing roles are added; none are removed.
	 *
	 * @return void
	 */
	public function register_roles() {
		if ( ! function_exists( 'add_role' ) || ! function_exists( 'get_role' ) ) {
			return;
		}

		foreach ( self::role_definitions() as $slug => $def ) {
			$role = get_role( $slug );
			if ( $role ) {
				if ( 'time_clock_admin' === $slug && empty( $role->capabilities['css_tc_manage'] ) ) {
					$role->add_cap( 'css_tc_manage' );
				}
				continue;
			}
			add_role( $slug, $def['label'], $def['caps'] );
		}
	}

	/**
	 * @return array<string,array{label:string,caps:array<string,bool>}>
	 */
	public static function role_definitions() {
		$staff = array( 'read' => true );
		$lead  = array(
			'read'                 => true,
			'create_posts'         => true,
			'edit_posts'           => true,
			'edit_others_posts'    => true,
			'publish_posts'        => true,
			'manage_categories'    => true,
		);
		$clock_admin = array(
			'read'                   => true,
			'create_shifts'          => true,
			'edit_posts'             => true,
			'edit_shifts'            => true,
			'edit_others_posts'      => true,
			'edit_others_shifts'     => true,
			'publish_posts'          => true,
			'publish_shifts'         => true,
			'manage_categories'      => true,
			'edit_private_posts'     => true,
			'edit_private_shifts'    => true,
			'read_private_posts'     => true,
			'read_private_shifts'    => true,
			'edit_published_posts'   => true,
			'edit_published_shifts'  => true,
			'css_tc_manage'          => true,
		);

		return array(
			'employee'          => array(
				'label' => __( 'Employee', 'css-timeclock-addon' ),
				'caps'  => $staff,
			),
			'volunteer'         => array(
				'label' => __( 'Volunteer', 'css-timeclock-addon' ),
				'caps'  => $staff,
			),
			'contractor'        => array(
				'label' => __( 'Contractor', 'css-timeclock-addon' ),
				'caps'  => $staff,
			),
			'manager'           => array(
				'label' => __( 'Manager', 'css-timeclock-addon' ),
				'caps'  => $lead,
			),
			'time_clock_admin'  => array(
				'label' => __( 'Time Clock Admin', 'css-timeclock-addon' ),
				'caps'  => $clock_admin,
			),
			'aio_tc_employee'   => array(
				'label' => __( 'Employee', 'css-timeclock-addon' ),
				'caps'  => $staff,
			),
			'aio_tc_volunteer'  => array(
				'label' => __( 'Volunteer', 'css-timeclock-addon' ),
				'caps'  => $staff,
			),
			'aio_tc_contractor' => array(
				'label' => __( 'Contractor', 'css-timeclock-addon' ),
				'caps'  => $staff,
			),
			'aio_tc_manager'    => array(
				'label' => __( 'Manager', 'css-timeclock-addon' ),
				'caps'  => $lead,
			),
		);
	}

	/**
	 * Same shift post type AIO Lite stored punches in.
	 *
	 * @return void
	 */
	public function register_shift_type() {
		if ( ! function_exists( 'register_post_type' ) ) {
			return;
		}
		if ( function_exists( 'post_type_exists' ) && post_type_exists( self::SHIFT_TYPE ) ) {
			return;
		}

		register_post_type(
			self::SHIFT_TYPE,
			array(
				'labels'            => array(
					'name'               => __( 'Shifts', 'css-timeclock-addon' ),
					'singular_name'      => __( 'Shift', 'css-timeclock-addon' ),
					'add_new'            => __( 'Add New', 'css-timeclock-addon' ),
					'add_new_item'       => __( 'Add Shift', 'css-timeclock-addon' ),
					'edit_item'          => __( 'Edit Shift', 'css-timeclock-addon' ),
					'new_item'           => __( 'New Shift', 'css-timeclock-addon' ),
					'all_items'          => __( 'All Shifts', 'css-timeclock-addon' ),
					'view_item'          => __( 'View Shift', 'css-timeclock-addon' ),
					'search_items'       => __( 'Search Shifts', 'css-timeclock-addon' ),
					'not_found'          => __( 'No shifts found', 'css-timeclock-addon' ),
					'not_found_in_trash' => __( 'No shifts found in the Trash', 'css-timeclock-addon' ),
					'menu_name'          => __( 'Shifts', 'css-timeclock-addon' ),
				),
				'description'       => __( 'Employee shift clock-in and clock-out records.', 'css-timeclock-addon' ),
				'public'            => false,
				'publicly_queryable'=> false,
				'exclude_from_search'=> true,
				'show_ui'           => false,
				'show_in_menu'      => false,
				'show_in_nav_menus' => false,
				'show_in_rest'      => false,
				'query_var'         => false,
				'rewrite'           => false,
				'has_archive'       => false,
				'hierarchical'      => false,
				'supports'          => array( 'title', 'author' ),
				'capability_type'   => 'post',
			)
		);
	}

	/**
	 * User taxonomy AIO Lite used for employee departments.
	 *
	 * AIO Lite 2.1.0 no longer registers this taxonomy. Existing terms stay
	 * in the database; registering it here makes those assignments readable
	 * again after AIO Lite is removed.
	 *
	 * @return void
	 */
	public function register_department_taxonomy() {
		if ( ! function_exists( 'register_taxonomy' ) ) {
			return;
		}
		if ( function_exists( 'taxonomy_exists' ) && taxonomy_exists( self::DEPARTMENT_TAX ) ) {
			return;
		}

		register_taxonomy(
			self::DEPARTMENT_TAX,
			'user',
			array(
				'public'                => false,
				'show_ui'               => true,
				'show_in_menu'          => false,
				'show_admin_column'     => false,
				'show_in_nav_menus'     => false,
				'show_tagcloud'         => false,
				'labels'                => array(
					'name'                       => __( 'Departments', 'css-timeclock-addon' ),
					'singular_name'              => __( 'Department', 'css-timeclock-addon' ),
					'menu_name'                  => __( 'Departments', 'css-timeclock-addon' ),
					'search_items'               => __( 'Search Departments', 'css-timeclock-addon' ),
					'popular_items'              => __( 'Popular Departments', 'css-timeclock-addon' ),
					'all_items'                  => __( 'All Departments', 'css-timeclock-addon' ),
					'edit_item'                  => __( 'Edit Department', 'css-timeclock-addon' ),
					'update_item'                => __( 'Update Department', 'css-timeclock-addon' ),
					'add_new_item'               => __( 'Add New Department', 'css-timeclock-addon' ),
					'new_item_name'              => __( 'New Department Name', 'css-timeclock-addon' ),
					'separate_items_with_commas' => __( 'Separate departments with commas', 'css-timeclock-addon' ),
					'add_or_remove_items'        => __( 'Add or remove departments', 'css-timeclock-addon' ),
					'choose_from_most_used'      => __( 'Choose from the most popular departments', 'css-timeclock-addon' ),
				),
				'rewrite'               => false,
				'capabilities'          => array(
					'manage_terms' => 'css_tc_manage',
					'edit_terms'   => 'css_tc_manage',
					'delete_terms' => 'css_tc_manage',
					'assign_terms' => 'read',
				),
				'update_count_callback' => 'aio_lite_update_department_count',
			)
		);
	}

	/**
	 * Keep leftover AIO shortcodes from printing as raw text.
	 *
	 * When AIO Lite is still active it owns these shortcodes. After it is
	 * gone, [show_aio_time_clock_lite] renders the USOTC employee dashboard
	 * and [show_aio_employee_profile_lite] does the same.
	 *
	 * @return void
	 */
	public function register_legacy_shortcodes() {
		if ( ! function_exists( 'add_shortcode' ) || ! function_exists( 'shortcode_exists' ) ) {
			return;
		}
		if ( ! shortcode_exists( 'show_aio_time_clock_lite' ) ) {
			add_shortcode( 'show_aio_time_clock_lite', array( 'Css_Tc_Shortcodes', 'legacy_aio_clock' ) );
		}
		if ( ! shortcode_exists( 'show_aio_employee_profile_lite' ) ) {
			add_shortcode( 'show_aio_employee_profile_lite', array( 'Css_Tc_Shortcodes', 'legacy_aio_clock' ) );
		}
	}

	/**
	 * Activation helper: roles, CPT, and taxonomy exist before the first request.
	 *
	 * @return void
	 */
	public static function activate() {
		$core = new self();
		$core->register_roles();
		$core->register_shift_type();
		$core->register_department_taxonomy();
	}
}

<?php
/**
 * Department term-count callback used by the user taxonomy.
 *
 * Older AIO Lite registered "department" with update_count_callback
 * "aio_lite_update_department_count" but never defined that function.
 * USOTC registers the same taxonomy and supplies the callback so saving a
 * user profile with a department selected does not fatal. Defined only if
 * AIO Lite has not already defined it, so both plugins can be active
 * during upgrade.
 *
 * @package CssTimeclockAddon
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'aio_lite_update_department_count' ) ) {
	/**
	 * Count users in each department term (same as WordPress's generic count).
	 *
	 * @param int[]       $terms    Term taxonomy IDs.
	 * @param WP_Taxonomy $taxonomy Taxonomy object.
	 * @return void
	 */
	function aio_lite_update_department_count( $terms, $taxonomy ) {
		_update_generic_term_count( $terms, $taxonomy );
	}
}

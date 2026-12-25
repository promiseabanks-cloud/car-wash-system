<?php
/**
 * Expense framework tidy-up (2026-12-18, Promise): fuel is a commodity you buy, not a category.
 *
 * What it does:
 *  - Seeds a "Running costs" group on the expense items list with Petrol, Diesel and Cooking gas, once.
 *  - Takes "Fuel" out of the saved category list (old Fuel expenses stay as they were and still count in the fuel panel).
 *  - exf_fuel_item_id(): the Petrol item id, used by the "Add fuel" buttons.
 * The rules that read fuel from an item (litres = quantity, never Both) live in includes/expenses.php (c1904_is_fuel_name).
 * Owns: site option exf_seed. Prefix: exf_.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		if ( (int) get_site_option( 'exf_seed', 0 ) >= 1 || ! get_site_option( 'c1904_exp3_db' ) || ! function_exists( 'c1904_table' ) ) {
			return;
		}
		global $wpdb;
		$t    = c1904_table( 'expense_items' );
		$seed = array(
			array( 'Petrol', 'LITRES', 'regular' ),
			array( 'Diesel', 'LITRES', 'regular' ),
			array( 'Cooking gas', 'KG', 'regular' ),
		);
		foreach ( $seed as $s ) {
			$has = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE LOWER(name) = %s AND LOWER(grp) = 'running costs'", strtolower( $s[0] ) ) ); // phpcs:ignore
			if ( ! $has ) {
				$wpdb->insert( $t, array( 'name' => $s[0], 'grp' => 'Running costs', 'unit' => 'carwash', 'uom' => $s[1], 'kind' => $s[2], 'gap_days' => 90, 'active' => 1, 'created_by' => 0, 'created_at' => current_time( 'mysql' ) ) ); // phpcs:ignore
			}
		}
		$list = get_site_option( 'c1904_expense_categories' );
		if ( is_array( $list ) ) {
			$clean = array_values( array_filter( $list, fn( $c ) => 'fuel' !== strtolower( trim( (string) $c ) ) ) );
			if ( $clean !== $list ) {
				update_site_option( 'c1904_expense_categories', $clean );
			}
		}
		update_site_option( 'exf_seed', 1 );
	},
	8
);

/** Id of the Petrol item (Running costs), or 0. */
function exf_fuel_item_id() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT id FROM ' . c1904_table( 'expense_items' ) . " WHERE LOWER(name) = 'petrol' AND LOWER(grp) = 'running costs' AND active = 1 LIMIT 1" ); // phpcs:ignore
}

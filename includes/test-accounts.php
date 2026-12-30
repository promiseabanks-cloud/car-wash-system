<?php
/**
 * Test accounts (c1904_ta_): customer accounts used to try the app. Everything they do works for real
 * (wallet, orders, kitchen screen, membership) but is kept out of every figure.
 *
 * - The list is site option c1904_test_accounts (user ids), set in Settings > Test accounts (super admin).
 *   No email address is in the code.
 * - Washes and membership sales by a test account are marked VOID ("Void by admin · test order") straight away.
 *   Cafe orders are marked the same once collected or cancelled, or after 30 minutes; until then
 *   c1904_cafe_orders_between() leaves them out. No wallet refund: the test balance really moves.
 * - A membership itself stays active so check-in and free washes can be tried.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const C1904_TA_REASON = 'Void by admin · test order';

/** @return int[] */
function c1904_test_ids() {
	static $ids = null;
	if ( null === $ids ) {
		$ids = array_values( array_filter( array_map( 'intval', (array) get_site_option( 'c1904_test_accounts', array() ) ) ) );
	}
	return $ids;
}

function c1904_is_test_user( $id ) {
	return in_array( (int) $id, c1904_test_ids(), true );
}

/** " AND col NOT IN (..)" for raw queries, or '' when there are no test accounts. */
function c1904_test_not_sql( $col = 'customer_id' ) {
	$ids = c1904_test_ids();
	return $ids ? ' AND ' . preg_replace( '/[^a-z_.]/', '', $col ) . ' NOT IN (' . implode( ',', $ids ) . ')' : '';
}

/** Marks finished test activity as void. Cheap: three indexed updates, only when test accounts exist. */
function c1904_ta_sweep() {
	try {
		c1904_ta_sweep_run();
	} catch ( \Throwable $e ) { // Never let this break a page.
		return;
	}
}

function c1904_ta_sweep_run() {
	global $wpdb;
	$ids = c1904_test_ids();
	if ( ! $ids ) {
		return;
	}
	$in  = implode( ',', $ids );
	$why = C1904_TA_REASON;
	$w   = c1904_table( 'washes' );
	$o   = c1904_table( 'cafe_orders' );
	$wpdb->query( $wpdb->prepare( "UPDATE $w SET status = 'VOID', void_reason = %s WHERE status = 'OK' AND customer_id IN ($in)", $why ) ); // phpcs:ignore
	$old = gmdate( 'Y-m-d H:i:s', strtotime( c1904_now() . ' -30 minutes' ) );
	$wpdb->query( $wpdb->prepare( "UPDATE $o SET status = 'VOID', void_reason = %s WHERE status = 'OK' AND customer_id IN ($in) AND ( source = 'MEMBER' OR stage IN ('COLLECTED','CANCELLED') OR created_at < %s )", $why, $old ) ); // phpcs:ignore
}
add_action( 'shutdown', 'c1904_ta_sweep' );

/** Settings card, called from the hub. */
function c1904_ta_link() {
	return c1904_staff_link( 'more', array( 'view' => 'settings', 'sh' => 'tests' ) );
}

add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['ta_do'] ) || ! current_user_can( 'manage_network_options' ) ) { // phpcs:ignore
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_ta'] ?? '' ) ), 'ta_save' ) ) {
			c1904_redirect_with( c1904_ta_link(), 'That page expired. Try again.', true );
		}
		$ids = c1904_test_ids();
		if ( 'add' === $_POST['ta_do'] ) { // phpcs:ignore
			$u = get_user_by( 'email', sanitize_email( wp_unslash( $_POST['ta_email'] ?? '' ) ) );
			if ( ! $u ) {
				c1904_redirect_with( c1904_ta_link(), 'No account with that email address.', true );
			}
			$ids[] = (int) $u->ID;
			$msg   = $u->user_email . ' is now a test account.';
		} else {
			$rm  = (int) ( $_POST['ta_id'] ?? 0 ); // phpcs:ignore
			$ids = array_values( array_diff( $ids, array( $rm ) ) );
			$msg = 'Removed. Its past test entries stay void.';
		}
		update_site_option( 'c1904_test_accounts', array_values( array_unique( $ids ) ) );
		c1904_redirect_with( c1904_ta_link(), $msg );
	},
	12
);

function c1904_ta_screen() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		echo c1904_empty( 'receipt', 'Super admin only', 'Only the super admin can change this.', '' ); // phpcs:ignore
		return;
	}
	$n = wp_create_nonce( 'ta_save' );
	echo '<section class="sh-head"><h2>Test accounts</h2><p>A test account works like any customer account, wallet and orders included, but nothing it does counts in sales, finance, items sold, washer pay or the daily emails. Its washes and orders show as "Void by admin · test order". The wallet balance still moves.</p></section>';
	foreach ( c1904_test_ids() as $id ) {
		$u = get_userdata( $id );
		echo '<form method="post" class="ui-card" data-busy><input type="hidden" name="_ta" value="' . esc_attr( $n ) . '"><input type="hidden" name="ta_id" value="' . (int) $id . '"><p><b>' . esc_html( $u ? $u->display_name : 'Deleted account' ) . '</b><br><small>' . esc_html( $u ? $u->user_email : '#' . $id ) . ' · wallet ' . esc_html( c1904_naira( c1904_wallet_balance( $id ) ) ) . '</small></p><button class="ui-btn ui-btn--block" type="submit" name="ta_do" value="remove">Remove from test accounts</button></form>';
	}
	echo '<form method="post" class="ui-card" data-busy><input type="hidden" name="_ta" value="' . esc_attr( $n ) . '"><label>Account email<input type="email" name="ta_email" required></label><button class="ui-btn ui-btn--block" type="submit" name="ta_do" value="add">Make it a test account</button></form>';
	echo '<p class="ui-fine"><a href="' . esc_url( c1904_hub_url() ) . '">Back to Settings</a></p>';
}

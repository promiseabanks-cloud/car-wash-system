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

/**
 * Test accounts as [ user id => "since" ]. Only what an account does from its "since" time on is a test;
 * its earlier real orders and washes stay real. Option c1904_test_accounts holds the ids, c1904_test_since the times.
 *
 * @return array<int,string>
 */
function c1904_test_map() {
	static $map = null;
	if ( null === $map ) {
		$since = (array) get_site_option( 'c1904_test_since', array() );
		$map   = array();
		foreach ( (array) get_site_option( 'c1904_test_accounts', array() ) as $id ) {
			$id = (int) $id;
			if ( $id ) {
				$t         = isset( $since[ $id ] ) ? (string) $since[ $id ] : '1970-01-01 00:00:00';
				$map[ $id ] = preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $t ) ? $t : '1970-01-01 00:00:00';
			}
		}
	}
	return $map;
}

/** @return int[] */
function c1904_test_ids() {
	return array_keys( c1904_test_map() );
}

function c1904_is_test_user( $id ) {
	return isset( c1904_test_map()[ (int) $id ] );
}

/** " AND NOT ( test activity )" for raw queries ($col = customer column, "w.customer_id" style allowed), or ''. */
function c1904_test_not_sql( $col = 'customer_id' ) {
	$m = c1904_test_map();
	if ( ! $m ) {
		return '';
	}
	$col = preg_replace( '/[^a-z_.]/', '', $col );
	$tc  = ( false !== strpos( $col, '.' ) ? substr( $col, 0, strrpos( $col, '.' ) + 1 ) : '' ) . 'created_at';
	$or  = array();
	foreach ( $m as $id => $since ) {
		$or[] = "( $col = " . (int) $id . " AND $tc >= '" . esc_sql( $since ) . "' )";
	}
	return ' AND NOT ( ' . implode( ' OR ', $or ) . ' )';
}

/** Marks finished test activity as void. Cheap: indexed updates, only when test accounts exist. */
function c1904_ta_sweep() {
	try {
		c1904_ta_sweep_run();
	} catch ( \Throwable $e ) { // Never let this break a page.
		return;
	}
}

function c1904_ta_sweep_run() {
	global $wpdb;
	$m = c1904_test_map();
	if ( ! $m ) {
		return;
	}
	$why = C1904_TA_REASON;
	$w   = c1904_table( 'washes' );
	$o   = c1904_table( 'cafe_orders' );
	$old = gmdate( 'Y-m-d H:i:s', strtotime( c1904_now() . ' -30 minutes' ) );
	foreach ( $m as $id => $since ) {
		$wpdb->query( $wpdb->prepare( "UPDATE $w SET status = 'VOID', void_reason = %s WHERE status = 'OK' AND customer_id = %d AND created_at >= %s", $why, $id, $since ) ); // phpcs:ignore
		$wpdb->query( $wpdb->prepare( "UPDATE $o SET status = 'VOID', void_reason = %s WHERE status = 'OK' AND customer_id = %d AND created_at >= %s AND ( source = 'MEMBER' OR stage IN ('COLLECTED','CANCELLED') OR created_at < %s )", $why, $id, $since, $old ) ); // phpcs:ignore
	}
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
		$back = c1904_ta_link();
		if ( ! empty( $_POST['ta_q'] ) ) { // phpcs:ignore
			$back = add_query_arg( 'ta_q', rawurlencode( sanitize_text_field( wp_unslash( $_POST['ta_q'] ) ) ), $back ); // phpcs:ignore
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_ta'] ?? '' ) ), 'ta_save' ) ) {
			c1904_redirect_with( $back, 'That page expired. Try again.', true );
		}
		$ids   = c1904_test_ids();
		$since = (array) get_site_option( 'c1904_test_since', array() );
		$id    = (int) ( $_POST['ta_id'] ?? 0 ); // phpcs:ignore
		$u     = $id ? get_userdata( $id ) : null;
		if ( 'add' === $_POST['ta_do'] ) { // phpcs:ignore
			if ( ! $u ) {
				c1904_redirect_with( $back, 'Account not found.', true );
			}
			if ( ! in_array( $id, $ids, true ) ) {
				$ids[]        = $id;
				$since[ $id ] = c1904_now();
			}
			$msg = $u->display_name . ' is now a test account. Only what they do from now on counts as a test.';
		} else {
			$ids = array_values( array_diff( $ids, array( $id ) ) );
			unset( $since[ $id ] );
			$msg = ( $u ? $u->display_name : 'Account' ) . ' is a normal account again. Test entries already made stay void.';
		}
		update_site_option( 'c1904_test_since', $since );
		update_site_option( 'c1904_test_accounts', array_values( array_unique( $ids ) ) );
		c1904_redirect_with( $back, $msg );
	},
	12
);

function c1904_ta_screen() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		echo c1904_empty( 'receipt', 'Super admin only', 'Only the super admin can change this.', '' ); // phpcs:ignore
		return;
	}
	$n = wp_create_nonce( 'ta_save' );
	$q = sanitize_text_field( wp_unslash( $_GET['ta_q'] ?? '' ) ); // phpcs:ignore
	$m = c1904_test_map();
	echo '<style>.ta-list{display:grid;gap:14px;margin:0 0 22px}.ta-card{margin:0!important;padding:16px 18px;display:grid;gap:12px}.ta-card p{margin:0}.ta-card small{display:block;margin-top:4px;opacity:.75}.ta-card .ui-btn{margin:0}.ta-find{display:grid;gap:12px;margin:0 0 22px;padding:16px 18px}.ta-find input{margin:0;width:100%;box-sizing:border-box;padding:13px 16px;border-radius:14px;border:1px solid rgba(0,0,0,.18);font:inherit;font-size:16px;background:#fff;color:inherit}.ta-tag{display:inline-block;margin-left:8px;padding:2px 9px;border-radius:99px;font-size:12px;background:rgba(0,0,0,.07)}.ta-how{margin:0 0 22px}</style>';
	echo '<section class="sh-head"><h2>Test accounts</h2><p class="ta-how">A test account works like any account, wallet and orders included, but what it does from the moment you add it stays out of sales, finance, items sold, washer pay and the daily emails. Those washes and orders show as "Void by admin · test order". The wallet balance still moves. Anything the account did before you added it stays real and still counts. Do not pay by card from a test account: card payments are live and would charge for real.</p></section>';
	if ( $m ) {
		echo '<h3>Test accounts now</h3><div class="ta-list">';
		foreach ( $m as $id => $since ) {
			$u = get_userdata( $id );
			echo '<form method="post" class="ui-card ta-card" data-busy><input type="hidden" name="_ta" value="' . esc_attr( $n ) . '"><input type="hidden" name="ta_id" value="' . (int) $id . '"><input type="hidden" name="ta_q" value="' . esc_attr( $q ) . '"><p><b>' . esc_html( $u ? $u->display_name : 'Deleted account' ) . '</b><small>' . esc_html( $u ? $u->user_email : '#' . $id ) . ' · wallet ' . esc_html( c1904_naira( c1904_wallet_balance( $id ) ) ) . ( $since > '1971' ? ' · test since ' . esc_html( mysql2date( 'j M, g:i a', $since ) ) : '' ) . '</small></p><button class="ui-btn ui-btn--block" type="submit" name="ta_do" value="remove">Make it a normal account again</button></form>';
		}
		echo '</div>';
	}
	echo '<h3>Add a test account</h3><div class="ui-card ta-find"><input type="search" id="ta-q" value="' . esc_attr( $q ) . '" placeholder="Type a name or email" aria-label="Search accounts" autocomplete="off"></div>';
	echo '<div class="ta-list" id="ta-results" aria-live="polite">';
	if ( '' === $q ) {
		echo '<p class="ui-fine">Type a name or email and the matching accounts show here.</p>';
	} else {
		$users = get_users( array( 'blog_id' => 0, 'number' => 15, 'orderby' => 'display_name', 'order' => 'ASC', 'exclude' => array_keys( $m ), 'search' => '*' . $q . '*', 'search_columns' => array( 'user_login', 'user_email', 'display_name' ) ) );
		if ( ! $users ) {
			echo '<p class="ui-fine">No account matches "' . esc_html( $q ) . '".</p>';
		}
		foreach ( $users as $u ) {
			$staff = array_diff( (array) $u->roles, array( 'subscriber', 'customer', 'c1904_customer' ) );
			echo '<form method="post" class="ui-card ta-card" data-busy><input type="hidden" name="_ta" value="' . esc_attr( $n ) . '"><input type="hidden" name="ta_id" value="' . (int) $u->ID . '"><input type="hidden" name="ta_q" value="' . esc_attr( $q ) . '"><p><b>' . esc_html( $u->display_name ) . '</b>' . ( $staff ? '<span class="ta-tag">Staff</span>' : '' ) . '<small>' . esc_html( $u->user_email ) . ' · wallet ' . esc_html( c1904_naira( c1904_wallet_balance( $u->ID ) ) ) . '</small></p><button class="ui-btn ui-btn--block" type="submit" name="ta_do" value="add">Make it a test account</button></form>';
		}
	}
	echo '</div>';
	echo '<script>(function(){var i=document.getElementById("ta-q"),t,n=0;if(!i)return;i.addEventListener("input",function(){clearTimeout(t);t=setTimeout(function(){var q=i.value.trim(),k=++n,u=new URL(location.href);if(q.length<2){q=""}u.searchParams.set("ta_q",q);fetch(u,{credentials:"same-origin"}).then(function(r){return r.text()}).then(function(h){if(k!==n)return;var d=new DOMParser().parseFromString(h,"text/html").getElementById("ta-results"),c=document.getElementById("ta-results");if(d&&c)c.innerHTML=d.innerHTML})},300)})})();</script>';
	echo '<p class="ui-fine"><a href="' . esc_url( c1904_hub_url() ) . '">Back to Settings</a></p>';
}

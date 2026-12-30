<?php
/**
 * Website orders panel: how many orders came in from the website, how much money, and what is waiting now.
 * Shown at the top of the cafe Orders screen (counter) and on the cafe dashboard.
 * A website order = a paid online order (card or wallet, source ONLINE) or one the cashier typed in as "Website order".
 * Unpaid (PENDING) and voided orders are left out. No tables, no options.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Count and money of website orders from $from to $to (Lagos dates, '' = open ended), split by how they were paid. */
function c1904_wo_totals( $from = '', $to = '' ) {
	global $wpdb;
	$t    = c1904_table( 'cafe_orders' );
	$sql  = "SELECT COUNT(*) n, COALESCE(SUM(amount),0) s,
		COALESCE(SUM(CASE WHEN payment_method = 'CARD' THEN amount ELSE 0 END),0) card,
		COALESCE(SUM(CASE WHEN payment_method = 'WALLET' THEN amount ELSE 0 END),0) wallet,
		COALESCE(SUM(CASE WHEN payment_method = 'WEBSITE' THEN amount ELSE 0 END),0) typed
		FROM $t WHERE status = 'OK' AND ( source = 'ONLINE' OR payment_method = 'WEBSITE' )";
	$args = array();
	if ( '' !== $from ) {
		$sql   .= ' AND created_at >= %s';
		$args[] = $from . ' 00:00:00';
	}
	if ( '' !== $to ) {
		$sql   .= ' AND created_at < %s';
		$args[] = gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00';
	}
	$r = $args ? $wpdb->get_row( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_row( $sql ); // phpcs:ignore
	return array(
		'n'      => (int) ( $r->n ?? 0 ),
		'amount' => (int) ( $r->s ?? 0 ),
		'card'   => (int) ( $r->card ?? 0 ),
		'wallet' => (int) ( $r->wallet ?? 0 ),
		'typed'  => (int) ( $r->typed ?? 0 ),
	);
}

/** Paid website orders the kitchen has not finished with yet (new or being made). */
function c1904_wo_waiting() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . c1904_table( 'cafe_orders' ) . " WHERE source = 'ONLINE' AND status = 'OK' AND stage IN ('NEW','PREPARING')" ); // phpcs:ignore
}

function c1904_wo_panel() {
	$today = c1904_today();
	$ts    = strtotime( $today );
	$tod   = c1904_wo_totals( $today, $today );
	$wk    = c1904_wo_totals( gmdate( 'Y-m-d', strtotime( 'monday this week', $ts ) ), $today );
	$mo    = c1904_wo_totals( gmdate( 'Y-m-01', $ts ), $today );
	$all   = c1904_wo_totals();
	$wait  = c1904_wo_waiting();
	$ord   = fn( $c ) => (int) $c . ' ' . ( 1 === (int) $c ? 'order' : 'orders' );
	echo '<section class="ui-sec wo-panel"><div class="ui-sec__head"><h3>Website orders</h3>';
	echo '<small class="cafe-count">' . (int) $wait . ' ' . ( $wait ? 'in the kitchen now' : 'waiting' ) . '</small></div>';
	echo '<div class="ui-stats"><div class="ui-stat ui-stat--hero"><span>Website orders today</span><b data-count="' . (int) $tod['amount'] . '">' . esc_html( c1904_naira( $tod['amount'] ) ) . '</b><small>' . esc_html( $ord( $tod['n'] ) ) . '</small></div>'; // phpcs:ignore
	echo c1904_stat_tile( 'This week', $wk['amount'], $ord( $wk['n'] ) ); // phpcs:ignore
	echo c1904_stat_tile( 'This month', $mo['amount'], $ord( $mo['n'] ) ); // phpcs:ignore
	echo c1904_stat_tile( 'All time', $all['amount'], $ord( $all['n'] ) ); // phpcs:ignore
	echo '</div>';
	$w = fn( $v ) => $tod['amount'] > 0 ? max( $v > 0 ? 3 : 0, (int) round( $v / $tod['amount'] * 100 ) ) : 0;
	echo '<div class="ui-card ui-bars" style="margin-top:12px"><div class="ui-bar"><span>Paid by card today</span><b>' . esc_html( c1904_naira( $tod['card'] ) ) . '</b><i style="width:' . (int) $w( $tod['card'] ) . '%"></i></div>';
	echo '<div class="ui-bar"><span>Paid from wallet today <small>shown under Wallet in finance</small></span><b>' . esc_html( c1904_naira( $tod['wallet'] ) ) . '</b><i style="width:' . (int) $w( $tod['wallet'] ) . '%"></i></div>';
	echo '<div class="ui-bar"><span>Typed in at the counter today</span><b>' . esc_html( c1904_naira( $tod['typed'] ) ) . '</b><i style="width:' . (int) $w( $tod['typed'] ) . '%"></i></div></div>';
	if ( current_user_can( 'c1904_finance' ) || current_user_can( 'c1904_manage' ) ) {
		echo '<a class="ui-btn ui-btn--ghost ui-btn--block" style="margin-top:12px" href="' . esc_url( c1904_staff_link( 'fin_today', array( 'u' => 'cafe', 'ch' => 'WEBSITE', 'range' => 'today' ) ) ) . '">' . c1904_icon( 'list' ) . '<span>Every website sale today, with who and what</span></a>'; // phpcs:ignore
	}
	echo '<p class="ui-fine">Paid orders go to the kitchen, and drinks to the barista, as soon as payment is confirmed.</p></section>';
}

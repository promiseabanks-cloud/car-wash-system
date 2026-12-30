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
		FROM $t WHERE status = 'OK' AND ( source = 'ONLINE' OR payment_method = 'WEBSITE' )" . c1904_test_not_sql();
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

function c1904_wo_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	$v    = C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/website-orders.css' );
	echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/website-orders.css?v=' . $v ) . '">'; // phpcs:ignore
}

function c1904_wo_panel() {
	c1904_wo_assets();
	$today = c1904_today();
	$ts    = strtotime( $today );
	$tod   = c1904_wo_totals( $today, $today );
	$wk    = c1904_wo_totals( gmdate( 'Y-m-d', strtotime( 'monday this week', $ts ) ), $today );
	$mo    = c1904_wo_totals( gmdate( 'Y-m-01', $ts ), $today );
	$all   = c1904_wo_totals();
	$wait  = c1904_wo_waiting();
	$ord   = fn( $c ) => (int) $c . ' ' . ( 1 === (int) $c ? 'order' : 'orders' );
	$pct   = fn( $v ) => $tod['amount'] > 0 ? round( $v / $tod['amount'] * 100, 2 ) : 0;
	$parts = array(
		array( 'card', 'By card', $tod['card'] ),
		array( 'wallet', 'From wallet', $tod['wallet'] ),
		array( 'typed', 'Typed in at the counter', $tod['typed'] ),
	);
	echo '<section class="ui-sec wo">';
	echo '<div class="wo-head"><h3>Website orders</h3><span class="wo-live' . ( $wait ? ' is-on' : '' ) . '"><i></i>' . ( $wait ? (int) $wait . ' in the kitchen now' : 'Nothing waiting' ) . '</span></div>';
	echo '<div class="wo-hero"><div class="wo-hero__main"><span>Today</span><b data-count="' . (int) $tod['amount'] . '">' . esc_html( c1904_naira( $tod['amount'] ) ) . '</b><small>' . esc_html( $ord( $tod['n'] ) ) . ' from the website</small></div>'; // phpcs:ignore
	echo '<div class="wo-hero__split"><span>How today was paid</span><div class="wo-bar" role="img" aria-label="Split of today\'s website money">';
	foreach ( $parts as $pt ) {
		echo '<i class="wo-' . esc_attr( $pt[0] ) . '" style="width:' . esc_attr( $pct( $pt[2] ) ) . '%"></i>';
	}
	echo '</div><ul>';
	foreach ( $parts as $pt ) {
		echo '<li class="wo-' . esc_attr( $pt[0] ) . '"><i></i><span>' . esc_html( $pt[1] ) . '</span><b>' . esc_html( c1904_naira( $pt[2] ) ) . '</b></li>';
	}
	echo '</ul></div></div>';
	echo '<div class="wo-tiles">';
	foreach ( array( array( 'This week', $wk ), array( 'This month', $mo ), array( 'All time', $all ) ) as $tl ) {
		echo '<div class="wo-tile"><span>' . esc_html( $tl[0] ) . '</span><b>' . esc_html( c1904_naira( $tl[1]['amount'] ) ) . '</b><small>' . esc_html( $ord( $tl[1]['n'] ) ) . '</small></div>'; // phpcs:ignore
	}
	echo '</div>';
	echo '<p class="wo-note">Wallet-paid website orders are counted under Wallet in the finance desk. Paid orders go to the kitchen, and drinks to the barista, as soon as payment is confirmed.</p>';
	if ( current_user_can( 'c1904_finance' ) || current_user_can( 'c1904_manage' ) ) {
		echo '<a class="wo-link" href="' . esc_url( c1904_staff_link( 'fin_today', array( 'u' => 'cafe', 'ch' => 'WEBSITE', 'range' => 'today' ) ) ) . '"><span>See every website sale today</span>' . c1904_icon( 'list' ) . '</a>'; // phpcs:ignore
	}
	echo '</section>';
}

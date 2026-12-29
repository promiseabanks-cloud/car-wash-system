<?php
/**
 * Items sold: how many of each cafe item have been sold, from the first sale until now or for a range or month.
 * Counts every paid cafe order (counter, website, Chowdeck); voided and unpaid ones are left out.
 * Who sees it: manager, CEO, super admin (cafe side) and the accountant / CFO (finance side).
 * Screen name: cafe_items. No tables, no options.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function c1904_is_can_see() {
	return is_user_logged_in() && ( current_user_can( 'c1904_manage' ) || current_user_can( 'c1904_finance' ) );
}

/** Totals per item for orders between two Lagos dates. Empty $from means since the first sale. */
function c1904_is_totals( $from, $to ) {
	global $wpdb;
	$t   = c1904_table( 'cafe_orders' );
	$sql = "SELECT items, created_at FROM $t WHERE status = 'OK'";
	$args = array();
	if ( '' !== $from ) {
		$sql   .= ' AND created_at >= %s';
		$args[] = $from . ' 00:00:00';
	}
	if ( '' !== $to ) {
		$sql   .= ' AND created_at < %s';
		$args[] = gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00';
	}
	$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$lines = json_decode( (string) $r->items, true );
		foreach ( is_array( $lines ) ? $lines : array() as $l ) {
			$id  = (int) ( $l['id'] ?? 0 );
			$key = $id ? 'i' . $id : 'n' . strtolower( (string) ( $l['name'] ?? '' ) );
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = array( 'id' => $id, 'name' => (string) ( $l['name'] ?? 'Item' ), 'qty' => 0, 'money' => 0 );
			}
			$out[ $key ]['qty']   += (int) ( $l['qty'] ?? 0 );
			$out[ $key ]['money'] += (int) ( $l['line'] ?? 0 );
		}
	}
	return $out;
}

function c1904_is_first_sale() {
	global $wpdb;
	$d = $wpdb->get_var( "SELECT MIN(created_at) FROM " . c1904_table( 'cafe_orders' ) . " WHERE status = 'OK'" ); // phpcs:ignore
	return $d ? mysql2date( 'j M Y', $d ) : '';
}

function c1904_staff_screen_cafe_items() {
	if ( ! c1904_is_can_see() ) {
		echo c1904_empty( 'lock', 'Not for your role', 'Ask the manager or the CEO.' ); // phpcs:ignore
		return;
	}
	$today = c1904_today();
	$ts    = strtotime( $today );
	$ranges = array(
		'All time'   => array( '', '' ),
		'Today'      => array( $today, $today ),
		'This week'  => array( gmdate( 'Y-m-d', strtotime( 'monday this week', $ts ) ), $today ),
		'This month' => array( gmdate( 'Y-m-01', $ts ), $today ),
		'Last month' => array( gmdate( 'Y-m-01', strtotime( 'first day of last month', $ts ) ), gmdate( 'Y-m-t', strtotime( 'first day of last month', $ts ) ) ),
	);
	$from = sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$to   = sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$mon  = sanitize_text_field( wp_unslash( $_GET['month'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( preg_match( '/^\d{4}-\d{2}$/', $mon ) ) {
		$from = $mon . '-01';
		$to   = gmdate( 'Y-m-t', strtotime( $from ) );
	}
	$ok = fn( $d ) => (bool) preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) && false !== strtotime( $d );
	$from = $ok( $from ) ? $from : '';
	$to   = $ok( $to ) ? $to : '';
	if ( $from && $to && $to < $from ) {
		list( $from, $to ) = array( $to, $from );
	}

	echo '<div class="ui-hscroll ui-ranges">';
	foreach ( $ranges as $l => $r ) {
		$args = $r[0] ? array( 'from' => $r[0], 'to' => $r[1] ) : array();
		echo '<a class="ui-chip ' . ( $r[0] === $from && $r[1] === $to ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'cafe_items', $args ) ) . '">' . esc_html( $l ) . '</a>';
	}
	echo '</div>';
	echo '<form method="get" class="ui-daterange"><input type="hidden" name="tab" value="cafe_items">';
	echo '<label class="ui-field"><span>Pick a month</span><input type="month" name="month" value="' . esc_attr( $from && $to && substr( $from, 0, 7 ) === substr( $to, 0, 7 ) && '01' === substr( $from, 8 ) ? substr( $from, 0, 7 ) : '' ) . '" max="' . esc_attr( substr( $today, 0, 7 ) ) . '"></label>';
	echo '<button class="ui-btn ui-btn--sm">Show</button></form>';
	echo '<form method="get" class="ui-daterange"><input type="hidden" name="tab" value="cafe_items">';
	echo '<label class="ui-field"><span>From</span><input type="date" name="from" value="' . esc_attr( $from ) . '"></label><label class="ui-field"><span>To</span><input type="date" name="to" value="' . esc_attr( $to ) . '"></label><button class="ui-btn ui-btn--sm">Show</button></form>';

	$sold = c1904_is_totals( $from, $to );
	$rows = array();
	$cats = array();
	foreach ( c1904_cafe_categories( false ) as $c ) {
		$cats[ (int) $c->id ] = $c->name;
	}
	$seen = array();
	foreach ( c1904_cafe_items( false ) as $it ) {
		if ( ! (int) $it->active && ! isset( $sold[ 'i' . (int) $it->id ] ) ) {
			continue; // Removed items show only if they ever sold.
		}
		$s = $sold[ 'i' . (int) $it->id ] ?? array( 'qty' => 0, 'money' => 0 );
		$rows[] = array( 'name' => $it->name, 'cat' => $cats[ (int) $it->category_id ] ?? '', 'qty' => $s['qty'], 'money' => $s['money'], 'gone' => ! (int) $it->active );
		$seen[ 'i' . (int) $it->id ] = true;
	}
	foreach ( $sold as $k => $s ) {
		if ( ! isset( $seen[ $k ] ) ) {
			$rows[] = array( 'name' => $s['name'], 'cat' => '', 'qty' => $s['qty'], 'money' => $s['money'], 'gone' => true );
		}
	}
	usort( $rows, fn( $a, $b ) => $b['qty'] <=> $a['qty'] ?: strcasecmp( $a['name'], $b['name'] ) );
	$units = array_sum( array_column( $rows, 'qty' ) );
	$money = array_sum( array_column( $rows, 'money' ) );

	$label = ! $from && ! $to ? 'Since the first sale' . ( c1904_is_first_sale() ? ' (' . c1904_is_first_sale() . ')' : '' ) : mysql2date( 'j M Y', $from ?: $today ) . ' to ' . mysql2date( 'j M Y', $to ?: $today );
	echo '<div class="ui-stats"><div class="ui-stat ui-stat--hero"><span>Items sold</span><b data-count="' . (int) $units . '">' . (int) $units . '</b><small>' . esc_html( $label ) . '</small></div>';
	echo '<div class="ui-stat"><span>Worth</span><b data-count="' . (int) $money . '">' . esc_html( c1904_naira( $money ) ) . '</b></div></div>';

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Every item</h3></div>';
	if ( ! $rows ) {
		echo c1904_empty( 'cup', 'No cafe items yet', 'Add items on the Menu tab.' ); // phpcs:ignore
	} else {
		$max = max( 1, max( array_column( $rows, 'qty' ) ) );
		echo '<div class="ui-card ui-bars">';
		foreach ( $rows as $r ) {
			echo '<div class="ui-bar"><span>' . esc_html( $r['name'] ) . ( $r['cat'] ? ' <small>' . esc_html( $r['cat'] ) . '</small>' : '' ) . ( $r['gone'] ? ' <small>(removed)</small>' : '' ) . '</span><b>' . (int) $r['qty'] . ' sold</b><i style="width:' . esc_attr( $r['qty'] ? max( 3, round( $r['qty'] / $max * 100 ) ) : 0 ) . '%"></i></div>'; // phpcs:ignore
		}
		echo '</div>';
	}
	echo '<p class="ui-note"><small>Counts every paid cafe order: counter, website and Chowdeck. Voided and unpaid orders are left out.</small></p></section>';
}

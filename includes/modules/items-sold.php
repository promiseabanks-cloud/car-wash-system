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
	$sql = "SELECT items, created_at FROM $t WHERE status = 'OK'" . c1904_test_not_sql();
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
	echo '<style>.is-tiles{display:grid;grid-template-columns:1fr 1fr;gap:10px}.is-tiles .ui-stat--hero{grid-column:span 2}.is-rank{display:inline-grid;place-items:center;width:22px;height:22px;margin-right:8px;border-radius:50%;background:var(--soft);font-size:11.5px;font-weight:800}.is-top .is-rank{background:var(--accent);color:#fff}.is-bar b small{font-weight:600;color:var(--muted);margin-left:6px}.is-zero{opacity:.55}</style>';
	echo c1904_is_calendar( $from, $to, $today ); // phpcs:ignore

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
	echo '<div class="ui-stats is-tiles"><div class="ui-stat ui-stat--hero"><span>Items sold</span><b data-count="' . (int) $units . '">' . (int) $units . '</b><small>' . esc_html( $label ) . '</small></div>';
	echo '<div class="ui-stat"><span>Worth</span><b>' . esc_html( c1904_naira( $money ) ) . '</b></div><div class="ui-stat"><span>Kinds sold</span><b>' . (int) count( array_filter( array_column( $rows, 'qty' ) ) ) . '</b><small>of ' . (int) count( $rows ) . ' items</small></div></div>';

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Every item</h3></div>';
	if ( ! $rows ) {
		echo c1904_empty( 'cup', 'No cafe items yet', 'Add items on the Menu tab.' ); // phpcs:ignore
	} else {
		$max = max( 1, max( array_column( $rows, 'qty' ) ) );
		echo '<div class="ui-card ui-bars">';
		$n = 0;
		foreach ( $rows as $r ) {
			$n++;
			echo '<div class="ui-bar is-bar' . ( $n <= 3 && $r['qty'] ? ' is-top' : '' ) . ( $r['qty'] ? '' : ' is-zero' ) . '"><span><em class="is-rank">' . (int) $n . '</em>' . esc_html( $r['name'] ) . ( $r['cat'] ? ' <small>' . esc_html( $r['cat'] ) . '</small>' : '' ) . ( $r['gone'] ? ' <small>(removed)</small>' : '' ) . '</span><b>' . (int) $r['qty'] . ' sold' . ( $units && $r['qty'] ? '<small>' . round( $r['qty'] / $units * 100 ) . '%</small>' : '' ) . '</b><i style="width:' . esc_attr( $r['qty'] ? max( 3, round( $r['qty'] / $max * 100 ) ) : 0 ) . '%"></i></div>'; // phpcs:ignore
		}
		echo '</div>';
	}
	echo '<p class="ui-note"><small>Counts every paid cafe order: counter, website and Chowdeck. Voided and unpaid orders are left out.</small></p></section>';
}

/** Units sold per day for one month (Y-m), for the calendar. */
function c1904_is_per_day( $ym ) {
	global $wpdb;
	$from = $ym . '-01';
	$to   = gmdate( 'Y-m-t', strtotime( $from ) );
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT items, created_at FROM ' . c1904_table( 'cafe_orders' ) . " WHERE status = 'OK' AND created_at >= %s AND created_at < %s", $from . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00' ) ); // phpcs:ignore
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$d = substr( $r->created_at, 0, 10 );
		foreach ( (array) json_decode( (string) $r->items, true ) as $l ) {
			$out[ $d ] = ( $out[ $d ] ?? 0 ) + (int) ( $l['qty'] ?? 0 );
		}
	}
	return $out;
}

/** 1904's own calendar: tap a day, or tap two days for a range. No browser date picker. */
function c1904_is_calendar( $from, $to, $today ) {
	$vm = sanitize_text_field( wp_unslash( $_GET['vm'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! preg_match( '/^\d{4}-\d{2}$/', $vm ) ) {
		$vm = substr( $to ?: $today, 0, 7 );
	}
	if ( $vm > substr( $today, 0, 7 ) ) {
		$vm = substr( $today, 0, 7 );
	}
	$first = $vm . '-01';
	$days  = (int) gmdate( 't', strtotime( $first ) );
	$lead  = (int) gmdate( 'N', strtotime( $first ) ) - 1; // Monday first.
	$prev  = gmdate( 'Y-m', strtotime( $first . ' -1 month' ) );
	$next  = gmdate( 'Y-m', strtotime( $first . ' +1 month' ) );
	$per   = c1904_is_per_day( $vm );
	$keep  = array( 'from' => $from, 'to' => $to );
	$nav   = function ( $m ) use ( $keep ) { return esc_url( c1904_staff_link( 'cafe_items', array_filter( $keep ) + array( 'vm' => $m ) ) ); };
	$max   = max( 1, $per ? max( $per ) : 1 );
	$h  = '<style>.isc{background:var(--card,#fff);border:1px solid var(--line,#e6e2d8);border-radius:20px;padding:14px;margin:6px 0 14px}.isc__head{display:flex;align-items:center;justify-content:space-between;margin-bottom:10px}.isc__head b{font-size:16px}.isc__nav{display:inline-grid;place-items:center;width:36px;height:36px;border-radius:50%;background:var(--soft,#eee);color:var(--ink,#111);font-weight:800;text-decoration:none}.isc__nav.is-off{opacity:.3;pointer-events:none}.isc__grid{display:grid;grid-template-columns:repeat(7,1fr);gap:4px}.isc__dow{font-size:11px;font-weight:700;text-align:center;color:var(--muted,#777);padding:2px 0}.isc__d{position:relative;display:grid;place-items:center;min-height:46px;border-radius:12px;border:0;background:var(--soft,#f1eee6);color:var(--ink,#111);font:700 13.5px inherit;text-decoration:none;cursor:pointer;padding:4px 0}.isc__d small{display:block;font-size:10px;font-weight:600;color:var(--muted,#777);line-height:1}.isc__d.is-none{opacity:.45}.isc__d.is-future{opacity:.25;pointer-events:none}.isc__d.is-in{background:color-mix(in srgb,var(--accent,#1f4fd8) 18%,transparent)}.isc__d.is-end{background:var(--ink,#14181f);color:var(--bg,#fff)}.isc__d.is-end small{color:inherit;opacity:.8}.isc__d.is-start{outline:2px solid var(--accent,#1f4fd8)}.isc__blank{min-height:46px}.isc__foot{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:10px}.isc__hint{flex:1 1 100%;font-size:12.5px;color:var(--muted,#777);margin:0 0 2px}.isc__chip{padding:8px 14px;border-radius:999px;background:var(--soft,#eee);color:var(--ink,#111);font-weight:700;font-size:13px;text-decoration:none}.isc__d.is-none{opacity:.6}[data-theme=dark] .isc .isc__head b{color:#EAF2EE}[data-theme=dark] .isc .isc__dow,[data-theme=dark] .isc .isc__hint{color:#A9BFB6}[data-theme=dark] .isc .isc__nav,[data-theme=dark] .isc .isc__chip{background:#25382F;color:#EAF2EE}[data-theme=dark] .isc .isc__nav.is-off{opacity:.45}[data-theme=dark] .isc .isc__d{background:#1A2B25;color:#EAF2EE}[data-theme=dark] .isc .isc__d small{color:#A9BFB6}[data-theme=dark] .isc .isc__d.is-none,[data-theme=dark] .isc .isc__d.is-none small,[data-theme=dark] .isc .isc__d.is-future,[data-theme=dark] .isc .isc__d.is-future small{opacity:1;color:#8FA79D}[data-theme=dark] .isc .isc__d.is-in{background:rgba(233,184,114,.22);color:#EAF2EE}[data-theme=dark] .isc .isc__d.is-end{background:#E9B872;color:#16302A}[data-theme=dark] .isc .isc__d.is-end small{color:#16302A}</style>';
	$h .= '<div class="isc" data-base="' . esc_url( c1904_staff_link( 'cafe_items' ) ) . '"><div class="isc__head"><a class="isc__nav" href="' . $nav( $prev ) . '" aria-label="Previous month">&lsaquo;</a><b>' . esc_html( mysql2date( 'F Y', $first . ' 12:00:00' ) ) . '</b><a class="isc__nav' . ( $vm >= substr( $today, 0, 7 ) ? ' is-off' : '' ) . '" href="' . $nav( $next ) . '" aria-label="Next month">&rsaquo;</a></div><div class="isc__grid">';
	foreach ( array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ) as $w ) {
		$h .= '<span class="isc__dow">' . $w . '</span>';
	}
	for ( $i = 0; $i < $lead; $i++ ) {
		$h .= '<span class="isc__blank"></span>';
	}
	for ( $d = 1; $d <= $days; $d++ ) {
		$ymd = $vm . '-' . str_pad( (string) $d, 2, '0', STR_PAD_LEFT );
		$n   = $per[ $ymd ] ?? 0;
		$cls = 'isc__d';
		if ( $ymd > $today ) {
			$cls .= ' is-future';
		}
		if ( ! $n ) {
			$cls .= ' is-none';
		}
		if ( $from && $to && $ymd >= $from && $ymd <= $to ) {
			$cls .= ' is-in' . ( $ymd === $from || $ymd === $to ? ' is-end' : '' );
		}
		$h .= '<a class="' . $cls . '" data-day="' . $ymd . '" href="' . esc_url( c1904_staff_link( 'cafe_items', array( 'from' => $ymd, 'to' => $ymd, 'vm' => $vm ) ) ) . '"><span>' . $d . '<small>' . ( $n ? (int) $n : '&nbsp;' ) . '</small></span></a>';
	}
	$h .= '</div><div class="isc__foot"><p class="isc__hint" data-hint>Tap a day. To see a range, tap the first day, then the last day. The small number is items sold that day.</p>';
	$h .= '<a class="isc__chip" href="' . esc_url( c1904_staff_link( 'cafe_items', array( 'from' => $first, 'to' => min( $today, gmdate( 'Y-m-t', strtotime( $first ) ) ), 'vm' => $vm ) ) ) . '">Whole month</a>';
	$h .= '<a class="isc__chip" href="' . esc_url( c1904_staff_link( 'cafe_items' ) ) . '">All time</a></div></div>';
	$h .= '<script>(function(){var c=document.currentScript.previousElementSibling;if(!c)return;var first=null,hint=c.querySelector("[data-hint]");c.addEventListener("click",function(e){var a=e.target.closest("[data-day]");if(!a)return;e.preventDefault();var d=a.getAttribute("data-day");if(!first){first=d;a.classList.add("is-start");hint.textContent="Now tap the last day of the range, or tap the same day again for just that day.";return;}var f=first<d?first:d,t=first<d?d:first;location.href=c.getAttribute("data-base")+(c.getAttribute("data-base").indexOf("?")>-1?"&":"?")+"from="+f+"&to="+t+"&vm="+f.slice(0,7);});})();</script>';
	return $h;
}

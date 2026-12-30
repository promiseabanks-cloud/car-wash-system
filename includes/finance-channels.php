<?php
/**
 * Finance desk: Both / Car Wash / Cafe tabs, and a list of every sale behind each payment channel
 * (2026-12-10). Opens on the same screen (?tab=fin_today&u=both|carwash|cafe&ch=CASH|POS|TRANSFER|WALLET)
 * so shell.php stays untouched. finance.php hands over through c1904_fc_route().
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function c1904_fc_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	$u    = C1904_URL . 'assets/';
	$v    = C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/finance-channels.css' );
	echo '<link rel="stylesheet" href="' . esc_url( $u . 'finance-channels.css?v=' . $v ) . '">'; // phpcs:ignore
}

function c1904_fc_units() {
	return array( 'both' => 'Both', 'carwash' => 'Car Wash', 'cafe' => 'Cafe' );
}

function c1904_fc_user_name( $id ) {
	static $cache = array();
	$id = (int) $id;
	if ( ! isset( $cache[ $id ] ) ) {
		$u            = $id ? get_userdata( $id ) : false;
		$cache[ $id ] = $u ? $u->display_name : ( $id ? 'Staff #' . $id : '' );
	}
	return $cache[ $id ];
}

/** Every paid wash and cafe order in the range, as plain rows. Voided ones are left out. */
function c1904_fc_collect( $from, $to ) {
	$out = array();
	foreach ( c1904_washes_between( $from, $to ) as $w ) {
		if ( 'OK' !== $w->status ) {
			continue;
		}
		$who   = c1904_fc_user_name( $w->recorded_by );
		$sub   = trim( $w->plate . ( $w->client_name ? ' · ' . $w->client_name : '' ) . ( $w->washer_name ? ' · washed by ' . $w->washer_name : '' ), ' ·' );
		$out[] = array(
			'unit'   => 'carwash',
			'method' => (string) $w->payment_method,
			'amount' => (float) $w->amount,
			'ts'     => $w->created_at,
			'what'   => (string) $w->wash_name,
			'sub'    => $sub,
			'by'     => $who,
		);
	}
	foreach ( c1904_cafe_orders_between( $from, $to ) as $o ) {
		if ( 'OK' !== $o->status ) {
			continue;
		}
		$lines = array();
		foreach ( c1904_cafe_lines( $o ) as $l ) {
			$name = $l['name'] ?? ( $l[0] ?? '' );
			$qty  = $l['qty'] ?? ( $l[2] ?? 1 );
			if ( '' !== (string) $name ) {
				$lines[] = (int) $qty . ' × ' . $name;
			}
		}
		$by    = (int) $o->cashier_id > 0 ? ( '' !== (string) $o->cashier_name ? $o->cashier_name : c1904_fc_user_name( $o->cashier_id ) ) : c1904_cafe_source_label( $o->source ?? 'ONLINE' ) . ' order';
		$out[] = array(
			'unit'   => 'cafe',
			'method' => c1904_pay_channel( $o->payment_method ),
			'amount' => (float) $o->amount,
			'ts'     => $o->created_at,
			'what'   => $lines ? implode( ', ', $lines ) : 'Cafe order',
			'sub'    => c1904_cafe_receipt_no( $o ) . ( $o->customer_name ? ' · ' . $o->customer_name : '' ),
			'by'     => $by,
		);
	}
	usort( $out, fn( $a, $b ) => strcmp( $b['ts'], $a['ts'] ) );
	return $out;
}

function c1904_fc_link( $args = array() ) {
	$base = array(
		'range' => sanitize_key( $_GET['range'] ?? 'today' ), // phpcs:ignore
		'u'     => sanitize_key( $_GET['u'] ?? 'both' ), // phpcs:ignore
	);
	$all = array_filter( array_merge( $base, $args ), fn( $v ) => '' !== $v && null !== $v );
	return c1904_fc_url( $all );
}

/** Link to the finance desk that keeps a custom date range and search when one is active. */
function c1904_fc_url( $args = array() ) {
	global $c1904_fc_custom;
	if ( is_array( $c1904_fc_custom ) && ( $args['range'] ?? '' ) === 'custom' ) {
		$args['from'] = $c1904_fc_custom[0];
		$args['to']   = $c1904_fc_custom[1];
	}
	if ( ! empty( $_GET['q'] ) && isset( $args['ch'] ) ) { // phpcs:ignore
		$args['q'] = sanitize_text_field( wp_unslash( $_GET['q'] ) ); // phpcs:ignore
	}
	return c1904_staff_link( 'fin_today', $args );
}

function c1904_fc_tabs( $u, $k ) {
	$h = '<div class="fc-tabs" role="navigation" aria-label="Business">';
	foreach ( c1904_fc_units() as $key => $label ) {
		$h .= '<a class="' . ( $key === $u ? 'is-on' : '' ) . '" href="' . esc_url( c1904_fc_url( array( 'range' => $k, 'u' => $key ) ) ) . '">' . esc_html( $label ) . '</a>';
	}
	return $h . '</div>';
}

function c1904_fc_chips( $k, $u, $ch ) {
	$h = '<div class="ui-hscroll ui-ranges" role="navigation" aria-label="Period">';
	foreach ( c1904_fin_ranges() as $key => $r ) {
		$h .= '<a class="ui-chip' . ( $key === $k ? ' is-on' : '' ) . '" href="' . esc_url( c1904_fc_url( array_filter( array( 'range' => $key, 'u' => $u, 'ch' => $ch ) ) ) ) . '">' . esc_html( $r[0] ) . '</a>';
	}
	return $h . '</div>';
}

/** The four channels first, then anything else that was used (online card). */
function c1904_fc_channels( array $by, $u = 'both' ) {
	$order = array( 'CASH', 'POS', 'TRANSFER', 'WALLET' );
	if ( 'carwash' !== $u ) {
		$order[] = 'WEBSITE'; // Website orders: always shown for the cafe, even on a day with none.
	}
	foreach ( array_keys( $by ) as $m ) {
		if ( ! in_array( $m, $order, true ) && '' !== $m ) {
			$order[] = $m;
		}
	}
	return $order;
}

function c1904_fc_overview( array $tx, $u, $k, $l ) {
	$labels = c1904_payment_labels();
	$total  = 0;
	$by     = array();
	$cnt    = array();
	$unit   = array( 'carwash' => array( 0, 0 ), 'cafe' => array( 0, 0 ) );
	foreach ( $tx as $t ) {
		if ( 'both' !== $u && $t['unit'] !== $u ) {
			continue;
		}
		$total                      += $t['amount'];
		$by[ $t['method'] ]          = ( $by[ $t['method'] ] ?? 0 ) + $t['amount'];
		$cnt[ $t['method'] ]         = ( $cnt[ $t['method'] ] ?? 0 ) + 1;
		$unit[ $t['unit'] ][0]      += $t['amount'];
		$unit[ $t['unit'] ][1]++;
	}
	$sales = array_sum( $cnt );
	$noun  = 'carwash' === $u ? ( 1 === $sales ? 'car' : 'cars' ) : ( 'cafe' === $u ? ( 1 === $sales ? 'order' : 'orders' ) : ( 1 === $sales ? 'sale' : 'sales' ) );
	echo '<div class="ui-stats fin-stats"><div class="ui-stat ui-stat--hero"><span>Sales, ' . esc_html( strtolower( $l ) ) . ' · ' . esc_html( c1904_fc_units()[ $u ] ) . '</span><b data-count="' . (int) $total . '">' . esc_html( c1904_naira( $total ) ) . '</b><small>' . (int) $sales . ' ' . esc_html( $noun ) . ( 'both' === $u ? ' across car wash and cafe' : '' ) . '</small></div></div>'; // phpcs:ignore
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>By channel</h3><small class="fc-hint">Tap one to see every sale</small></div><div class="fc-grid">';
	foreach ( c1904_fc_channels( $by, $u ) as $m ) {
		$a   = (float) ( $by[ $m ] ?? 0 );
		$n   = (int) ( $cnt[ $m ] ?? 0 );
		$bar = $total > 0 ? max( $a > 0 ? 4 : 0, (int) round( $a / $total * 100 ) ) : 0;
		echo '<a class="fc-ch fc-ch--' . esc_attr( strtolower( $m ) ) . '" href="' . esc_url( c1904_fc_url( array( 'range' => $k, 'u' => $u, 'ch' => $m ) ) ) . '"><span>' . esc_html( 'CHOWDECK' === $m ? 'Chowdeck gross sales' : c1904_label( $labels, $m ) ) . '</span><b>' . esc_html( c1904_naira( $a ) ) . '</b><small>' . (int) $n . ' ' . ( 1 === $n ? 'sale' : 'sales' ) . '</small><i style="width:' . (int) $bar . '%"></i></a>'; // phpcs:ignore
	}
	echo '</div><a class="fc-all" href="' . esc_url( c1904_fc_url( array( 'range' => $k, 'u' => $u, 'ch' => 'ALL' ) ) ) . '">' . c1904_icon( 'list' ) . '<span>History: every sale, with search and dates</span></a></section>'; // phpcs:ignore
	if ( 'both' === $u ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>By business</h3></div><div class="ui-card">';
		foreach ( array( 'carwash' => 'Car Wash', 'cafe' => 'Cafe' ) as $key => $label ) {
			$bar = $total > 0 ? max( $unit[ $key ][0] > 0 ? 3 : 0, (int) round( $unit[ $key ][0] / $total * 100 ) ) : 0;
			echo '<div class="ui-bars"><a class="ui-bar" href="' . esc_url( c1904_fc_url( array( 'range' => $k, 'u' => $key ) ) ) . '"><span>' . esc_html( $label ) . ' <small>' . (int) $unit[ $key ][1] . ' ' . ( 'carwash' === $key ? 'cars' : 'orders' ) . '</small></span><b>' . esc_html( c1904_naira( $unit[ $key ][0] ) ) . '</b><i style="width:' . (int) $bar . '%"></i></a></div>'; // phpcs:ignore
		}
		echo '</div></section>';
	}
	echo '<p class="ui-fine">Voided sales are left out.</p>';
}

function c1904_fc_list( array $tx, $u, $k, $l, $ch ) {
	$labels = c1904_payment_labels();
	$all    = 'ALL' === $ch;
	$q      = strtolower( trim( sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ) ) ); // phpcs:ignore
	$rows   = array_values( array_filter( $tx, fn( $t ) => ( $all || $t['method'] === $ch ) && ( 'both' === $u || $t['unit'] === $u ) && ( '' === $q || false !== strpos( strtolower( $t['what'] . ' ' . $t['sub'] . ' ' . $t['by'] . ' ' . $t['method'] ), $q ) ) ) );
	$total  = array_sum( array_column( $rows, 'amount' ) );
	echo '<a class="fc-back" href="' . esc_url( c1904_fc_url( array( 'range' => $k, 'u' => $u ) ) ) . '">' . c1904_icon( 'back' ) . 'All channels</a>'; // phpcs:ignore
	echo '<div class="ui-stats fin-stats"><div class="ui-stat ui-stat--hero"><span>' . esc_html( $all ? 'All transactions' : c1904_label( $labels, $ch ) ) . ' · ' . esc_html( c1904_fc_units()[ $u ] ) . ' · ' . esc_html( $l ) . '</span><b>' . esc_html( c1904_naira( $total ) ) . '</b><small>' . count( $rows ) . ' ' . ( 1 === count( $rows ) ? 'sale' : 'sales' ) . '</small></div></div>'; // phpcs:ignore
	if ( $all ) {
		$cu = $GLOBALS['c1904_fc_custom'] ?? null;
		echo '<form class="fc-filter" method="get" action="' . esc_url( home_url( '/' ) ) . '"><input type="hidden" name="tab" value="fin_today"><input type="hidden" name="u" value="' . esc_attr( $u ) . '"><input type="hidden" name="ch" value="ALL"><input type="hidden" name="range" value="custom"><label>From<input type="date" name="from" value="' . esc_attr( $cu ? $cu[0] : $GLOBALS['c1904_fc_from'] ) . '"></label><label>To<input type="date" name="to" value="' . esc_attr( $cu ? $cu[1] : $GLOBALS['c1904_fc_to'] ) . '"></label><input class="fc-filter__q" type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Search plate, name, service, staff"><button class="ui-btn" type="submit">Show</button></form>'; // phpcs:ignore
	}
	echo '<div class="fc-list">';
	if ( ! $rows ) {
		echo c1904_empty( 'receipt', 'Nothing here', $all ? 'No sales match in this period.' : 'No ' . strtolower( c1904_label( $labels, $ch ) ) . ' sales in this period.' ); // phpcs:ignore
	}
	foreach ( array_slice( $rows, 0, 300 ) as $t ) {
		echo '<div class="fc-row"><div class="fc-row__top"><span class="fc-row__when">' . esc_html( mysql2date( 'j M, g:i a', $t['ts'] ) ) . ( 'both' === $u ? '<em class="fc-tag fc-tag--' . esc_attr( $t['unit'] ) . '">' . ( 'carwash' === $t['unit'] ? 'Car Wash' : 'Cafe' ) . '</em>' : '' ) . ( $all ? '<em class="fc-tag">' . esc_html( c1904_label( $labels, $t['method'] ) ) . '</em>' : '' ) . '</span><b>' . esc_html( c1904_naira( $t['amount'] ) ) . '</b></div><div class="fc-row__what">' . esc_html( $t['what'] ) . '</div>' . ( $t['sub'] ? '<small>' . esc_html( $t['sub'] ) . '</small>' : '' ) . '<div class="fc-row__by">' . c1904_icon( 'user' ) . 'Logged by <b>' . esc_html( '' !== $t['by'] ? $t['by'] : 'unknown' ) . '</b></div></div>'; // phpcs:ignore
	}
	echo '</div>';
	if ( count( $rows ) > 300 ) {
		echo '<p class="ui-fine">Showing the latest 300. Pick a shorter period to see the rest.</p>';
	}
}

/** Draws the finance desk. Returns true so finance.php stops. */
function c1904_fc_route() {
	if ( ! function_exists( 'c1904_fin_range' ) || ! function_exists( 'c1904_washes_between' ) || ! function_exists( 'c1904_cafe_orders_between' ) ) {
		return false;
	}
	c1904_fin_audit_view( 'fin_today' );
	c1904_fc_assets();
	$me                    = wp_get_current_user();
	list( $k, $l, $f, $t ) = c1904_fin_range();
	$GLOBALS['c1904_fc_from'] = $f;
	$GLOBALS['c1904_fc_to']   = $t;
	$cf = sanitize_text_field( $_GET['from'] ?? '' ); // phpcs:ignore
	$ct = sanitize_text_field( $_GET['to'] ?? '' ); // phpcs:ignore
	if ( 'custom' === ( $_GET['range'] ?? '' ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $cf ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $ct ) ) { // phpcs:ignore
		if ( $cf > $ct ) {
			list( $cf, $ct ) = array( $ct, $cf );
		}
		$k                         = 'custom';
		$f                         = $cf;
		$t                         = $ct;
		$l                         = mysql2date( 'j M Y', $cf ) . ' to ' . mysql2date( 'j M Y', $ct );
		$GLOBALS['c1904_fc_custom'] = array( $cf, $ct );
	}
	$u                     = sanitize_key( $_GET['u'] ?? 'both' ); // phpcs:ignore
	$u                     = isset( c1904_fc_units()[ $u ] ) ? $u : 'both';
	if ( c1904_is_cashier_only() ) {
		$u = 'carwash'; // Cashier sees the car wash only.
	}
	$ch                    = strtoupper( sanitize_key( $_GET['ch'] ?? '' ) ); // phpcs:ignore
	$tx                    = c1904_fc_collect( $f, $t );
	if ( $ch && 'ALL' !== $ch && ! in_array( $ch, c1904_fc_channels( array_column( $tx, 'method', 'method' ), $u ), true ) ) {
		$ch = '';
	}
	c1904_hello( $me, c1904_role_label( $me ) );
	echo c1904_fc_chips( $k, $u, $ch ) . ( c1904_is_cashier_only() ? '' : c1904_fc_tabs( $u, $k ) ); // phpcs:ignore
	if ( $ch ) {
		c1904_fc_list( $tx, $u, $k, $l, $ch );
	} else {
		c1904_fc_overview( $tx, $u, $k, $l );
	}
	return true;
}

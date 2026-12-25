<?php
/**
 * Low-stock email for the Stock page (inventory in requisitions.php).
 * OFF until the "Low-stock emails" switch is ticked on the Stock page.
 * No timers: one daily 7:00 (Lagos) wp-cron digest + a check right after a count is saved.
 * Options: c1904_low_on ('1'/'0'), c1904_low_min (item_id => min qty), c1904_low_sent (item_id => Y-m-d).
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

function c1904_low_ready() {
	return function_exists( 'c1904_inv_items' ) && function_exists( 'c1904_inv_latest' )
		&& ( ! function_exists( 'c1904_is_staff_site' ) || c1904_is_staff_site() );
}
function c1904_low_can_set() {
	return is_user_logged_in() && ( current_user_can( 'c1904_hr_review' ) || current_user_can( 'c1904_manage' )
		|| ( function_exists( 'c1904_rq_is_acct' ) && c1904_rq_is_acct() )
		|| ( function_exists( 'c1904_rq_is_ceo' ) && c1904_rq_is_ceo() ) );
}
function c1904_low_min() {
	$m = get_option( 'c1904_low_min', array() );
	return is_array( $m ) ? $m : array();
}

/** Items at or under their warning level: array of [name, unit, qty, min]. */
function c1904_low_items() {
	$out = array();
	$min = c1904_low_min();
	$proc = (array) c1904_inv_latest( 'proc' );
	$acct = (array) c1904_inv_latest( 'acct' );
	foreach ( (array) c1904_inv_items() as $it ) {
		$id = (int) ( is_object( $it ) ? $it->id : $it['id'] );
		$mn = isset( $min[ $id ] ) ? (float) $min[ $id ] : 0;
		if ( $mn <= 0 ) { continue; }
		$row = isset( $proc[ $id ] ) ? $proc[ $id ] : ( isset( $acct[ $id ] ) ? $acct[ $id ] : null );
		if ( null === $row ) { continue; }
		$qty = (float) ( is_object( $row ) ? $row->qty : ( is_array( $row ) ? $row['qty'] : $row ) );
		if ( $qty <= $mn ) {
			$out[ $id ] = array(
				'name' => is_object( $it ) ? $it->name : $it['name'],
				'unit' => is_object( $it ) ? $it->unit : $it['unit'],
				'qty'  => $qty,
				'min'  => $mn,
			);
		}
	}
	return $out;
}

function c1904_low_recipients() {
	$to = array();
	foreach ( get_users( array( 'capability' => 'c1904_hr_review' ) ) as $u ) { $to[] = $u->user_email; }
	if ( function_exists( 'c1904_rq_users' ) ) {
		foreach ( (array) c1904_rq_users( 'c1904_accountant' ) as $u ) { if ( ! empty( $u->user_email ) ) { $to[] = $u->user_email; } }
	}
	return array_values( array_unique( array_filter( $to, 'is_email' ) ) );
}

/** Send only items not already mailed today. $force ignores the once-a-day rule. */
function c1904_low_run( $force = false ) {
	if ( '1' !== get_option( 'c1904_low_on', '0' ) || ! c1904_low_ready() ) { return 0; }
	$low = c1904_low_items();
	if ( ! $low ) { return 0; }
	$sent  = (array) get_option( 'c1904_low_sent', array() );
	$today = wp_date( 'Y-m-d' );
	$new   = array();
	foreach ( $low as $id => $r ) { if ( $force || ( $sent[ $id ] ?? '' ) !== $today ) { $new[ $id ] = $r; } }
	$to = c1904_low_recipients();
	if ( ! $new || ! $to ) { return 0; }
	$names = array_map( function ( $r ) { return $r['name']; }, array_values( $new ) );
	$subj  = '1904 Cafe low stock: ' . implode( ', ', array_slice( $names, 0, 3 ) ) . ( count( $names ) > 3 ? ' (+' . ( count( $names ) - 3 ) . ' more)' : '' );
	$rows  = '';
	foreach ( $new as $r ) {
		$rows .= '<tr><td style="padding:6px 10px;border-bottom:1px solid #eee">' . esc_html( $r['name'] ) . '</td><td style="padding:6px 10px;border-bottom:1px solid #eee;text-align:right"><b>' . esc_html( rtrim( rtrim( number_format( $r['qty'], 2, '.', '' ), '0' ), '.' ) ) . '</b> ' . esc_html( $r['unit'] ) . ' left (warn at ' . esc_html( rtrim( rtrim( number_format( $r['min'], 2, '.', '' ), '0' ), '.' ) ) . ')</td></tr>';
	}
	$body = '<table style="width:100%;border-collapse:collapse">' . $rows . '</table>';
	$link = function_exists( 'c1904_rq_link' ) ? c1904_rq_link( 'stock' ) : home_url( '/' );
	if ( function_exists( 'c1904_send_email' ) ) {
		c1904_send_email( $to, $subj, array(
			'eyebrow' => '1904 Cafe', 'title' => 'Running low', 'intro' => 'These items are at or under the level you set. Raise a requisition to restock.',
			'body' => $body, 'cta' => array( 'label' => 'Open the Stock page', 'url' => $link ), 'tone' => 'warn',
		) );
	} else {
		wp_mail( $to, $subj, wp_strip_all_tags( implode( "\n", $names ) ) . "\n" . $link );
	}
	foreach ( $new as $id => $r ) { $sent[ $id ] = $today; }
	update_option( 'c1904_low_sent', $sent, false );
	return count( $new );
}

/* Daily 7:00 Lagos digest (wp-cron, no polling). */
add_action( 'c1904_low_daily', 'c1904_low_run' );
add_action( 'init', function () {
	if ( '1' === get_option( 'c1904_low_on', '0' ) && ! wp_next_scheduled( 'c1904_low_daily' ) ) {
		$t = strtotime( 'today 07:00', current_time( 'timestamp' ) ) - (int) ( current_time( 'timestamp' ) - time() );
		if ( $t <= time() ) { $t += DAY_IN_SECONDS; }
		wp_schedule_event( $t, 'daily', 'c1904_low_daily' );
	}
} );

/* After a stock count is saved. */
add_action( 'shutdown', function () {
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && 'inv_count' === ( $_POST['c1904_rq_action'] ?? '' ) && c1904_low_ready() ) {
		c1904_low_run();
	}
} );

/* Save the switch + levels. */
add_action( 'template_redirect', function () {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_low_save'] ) ) { return; }
	if ( ! c1904_low_ready() || ! c1904_low_can_set() || ! wp_verify_nonce( $_POST['_c1904_low'] ?? '', 'c1904_low' ) ) { return; }
	update_option( 'c1904_low_on', empty( $_POST['low_on'] ) ? '0' : '1', false );
	$min = array();
	foreach ( (array) ( $_POST['low_min'] ?? array() ) as $id => $v ) {
		$v = (float) str_replace( ',', '', (string) $v );
		if ( $v > 0 ) { $min[ (int) $id ] = $v; }
	}
	update_option( 'c1904_low_min', $min, false );
	if ( '0' === get_option( 'c1904_low_on' ) ) { wp_clear_scheduled_hook( 'c1904_low_daily' ); }
	wp_safe_redirect( add_query_arg( 'low_saved', '1', wp_get_referer() ?: home_url( '/' ) ) );
	exit;
}, 5 );

/* Settings block on the Stock page. */
add_action( 'template_redirect', function () {
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ( $_GET['rq'] ?? '' ) !== 'stock' || ! c1904_low_ready() || ! c1904_low_can_set() ) { return; }
	ob_start( function ( $html ) {
		$anchor = '<h3>Add an item to the list</h3>';
		$pos    = strpos( $html, $anchor );
		if ( false === $pos ) { return $html; }
		$sec = strrpos( substr( $html, 0, $pos ), '<section' );
		if ( false === $sec ) { return $html; }
		$min = c1904_low_min();
		$on  = '1' === get_option( 'c1904_low_on', '0' );
		$h   = '<section class="ui-sec"><div class="ui-sec__head"><h3>Low-stock emails</h3></div><form method="post">'
			. wp_nonce_field( 'c1904_low', '_c1904_low', true, false ) . '<input type="hidden" name="c1904_low_save" value="1">'
			. '<p><label><input type="checkbox" name="low_on" value="1"' . ( $on ? ' checked' : '' ) . '> Email HR and the accountant when an item is at or under its level (once a day per item)</label></p>'
			. '<p style="font-size:13px;opacity:.7">Set a level per item. Leave empty to never warn for it. Sent from 1904 Cafe.</p>';
		foreach ( (array) c1904_inv_items() as $it ) {
			$id = (int) ( is_object( $it ) ? $it->id : $it['id'] );
			$h .= '<p style="display:flex;gap:10px;align-items:center;margin:6px 0"><span style="flex:1">' . esc_html( is_object( $it ) ? $it->name : $it['name'] ) . '</span>'
				. '<input type="number" step="any" min="0" name="low_min[' . $id . ']" value="' . esc_attr( isset( $min[ $id ] ) ? $min[ $id ] : '' ) . '" placeholder="warn at" style="width:110px"> <small>' . esc_html( is_object( $it ) ? $it->unit : $it['unit'] ) . '</small></p>';
		}
		$h .= '<p><button type="submit">Save levels</button></p></form></section>';
		return substr( $html, 0, $sec ) . $h . substr( $html, $sec );
	} );
}, -150 );

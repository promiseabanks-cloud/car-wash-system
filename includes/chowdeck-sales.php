<?php
/**
 * 1904 Cafe: Chowdeck sales dashboard (super admin, CEO, CFO, accountant, managers).
 * Screen: ?tab=cafe_pay&view=chowdeck_sales
 *
 * Own ledger table (chowdeck_orders), so nothing in the counter or finance code is touched.
 *  - Automatic: the Chowdeck webhook (chowdeck.php) hands every signed event to c1904_cds_ingest(). A new
 *    order becomes a row; the order is then read from the Merchant API (total_price in kobo, status, items).
 *    Later status events (preparing, awaiting_pickup, in_transit, success, rejected) update the same row, so
 *    "fulfilled" is known without anyone typing. Rows still missing an amount are retried hourly.
 *  - Fallback: manual entry and CSV import, labelled as such, for anything the API has not delivered.
 *  - Money: Chowdeck keeps a commission (setting, default 20%). Each row stores the rate it was booked at, so
 *    changing the setting never rewrites history. "Net received" counts fulfilled orders only; orders still in
 *    progress are shown as "on the way". A row can carry the exact payout from Chowdeck, which beats the rate.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const C1904_CDS_DB = 1;

/* ---------- Settings and schema ---------- */

function c1904_cds_rate() {
	$r = get_site_option( 'c1904_cds_rate', '' );
	return '' === $r ? 20.0 : max( 0.0, min( 100.0, (float) $r ) );
}

function c1904_cds_can_view() {
	return function_exists( 'c1904_feat_can' ) ? c1904_feat_can( 'chowdeck_sales', c1904_cds_can_view_built() ) : c1904_cds_can_view_built();
}

/** The built-in rule, used until the super admin saves this feature under Settings > Who can open what. */
function c1904_cds_can_view_built() {
	return is_user_logged_in() && ( is_super_admin() || current_user_can( 'c1904_manage' ) || current_user_can( 'c1904_ceo' ) || current_user_can( 'c1904_finance' ) );
}

function c1904_cds_can_edit() {
	return is_user_logged_in() && ( is_super_admin() || current_user_can( 'c1904_ceo' ) || current_user_can( 'c1904_cfo' ) );
}

add_action(
	'init',
	function () {
		if ( C1904_CDS_DB === (int) get_site_option( 'c1904_cds_db' ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = c1904_table( 'chowdeck_orders' );
		dbDelta(
			"CREATE TABLE $t (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			ref varchar(80) NOT NULL,
			placed_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'received',
			gross decimal(12,2) NULL,
			rate decimal(5,2) NOT NULL DEFAULT 20,
			payout decimal(12,2) NULL,
			items text NULL,
			source varchar(10) NOT NULL DEFAULT 'API',
			note varchar(250) NOT NULL DEFAULT '',
			raw mediumtext NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY ref (ref),
			KEY placed_at (placed_at)
		) " . $wpdb->get_charset_collate() . ';'
		);
		update_site_option( 'c1904_cds_db', C1904_CDS_DB );
	},
	20
);

/* ---------- Reading Chowdeck data ---------- */

/** First scalar found for any of $keys, looking through nested arrays. */
function c1904_cds_find( $a, $keys ) {
	if ( ! is_array( $a ) ) {
		return null;
	}
	foreach ( $keys as $k ) {
		if ( isset( $a[ $k ] ) && is_scalar( $a[ $k ] ) && '' !== (string) $a[ $k ] ) {
			return $a[ $k ];
		}
	}
	foreach ( $a as $v ) {
		if ( is_array( $v ) && null !== ( $f = c1904_cds_find( $v, $keys ) ) ) {
			return $f;
		}
	}
	return null;
}

function c1904_cds_status( $s ) {
	$s = strtolower( str_replace( array( ' ', '-' ), '_', trim( (string) $s ) ) );
	$ok = array( 'received', 'preparing', 'awaiting_pickup', 'in_transit', 'success', 'rejected' );
	if ( in_array( $s, $ok, true ) ) {
		return $s;
	}
	$map = array( 'completed' => 'success', 'delivered' => 'success', 'fulfilled' => 'success', 'cancelled' => 'rejected', 'canceled' => 'rejected', 'declined' => 'rejected', 'new' => 'received', 'accepted' => 'preparing', 'ready' => 'awaiting_pickup' );
	return $map[ $s ] ?? '';
}

function c1904_cds_status_label( $s ) {
	$l = array( 'received' => 'Received', 'preparing' => 'Preparing', 'awaiting_pickup' => 'Ready for rider', 'in_transit' => 'On the way', 'success' => 'Fulfilled', 'rejected' => 'Rejected' );
	return $l[ $s ] ?? ucfirst( (string) $s );
}

/** Webhook entry point: create or update a row from a signed event, then fill in details from the API. */
function c1904_cds_ingest( $e, $body = '' ) {
	global $wpdb;
	$ref = c1904_cds_find( $e, array( 'orderReference', 'order_reference', 'orderRef' ) );
	if ( null === $ref ) {
		$ref = c1904_cds_find( isset( $e['data'] ) ? $e['data'] : $e, array( 'reference' ) );
	}
	$ref = sanitize_text_field( (string) $ref );
	if ( '' === $ref || ( function_exists( 'c1904_cd_ref' ) && $ref === c1904_cd_ref() ) ) {
		return;
	}
	$t   = c1904_table( 'chowdeck_orders' );
	$now = c1904_now();
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE ref = %s", $ref ) ); // phpcs:ignore
	$st  = c1904_cds_status( c1904_cds_find( $e, array( 'status', 'order_status', 'orderStatus' ) ) );
	$cat = strtoupper( (string) ( $e['category'] ?? '' ) );
	if ( '' === $st && false !== strpos( $cat, 'REJECT' ) ) {
		$st = 'rejected';
	}
	if ( ! $row ) {
		$gross = c1904_cds_find( $e, array( 'total_price', 'totalPrice' ) );
		$wpdb->insert(
			$t,
			array(
				'ref'        => $ref,
				'placed_at'  => $now,
				'updated_at' => $now,
				'status'     => $st ? $st : 'received',
				'gross'      => null === $gross ? null : round( (float) $gross / 100, 2 ),
				'rate'       => c1904_cds_rate(),
				'source'     => 'API',
				'raw'        => mb_substr( (string) $body, 0, 8000 ),
			)
		);
		$id = (int) $wpdb->insert_id;
	} else {
		$id = (int) $row->id;
		if ( $st ) {
			$wpdb->update( $t, array( 'status' => $st, 'updated_at' => $now ), array( 'id' => $id ) );
		}
	}
	if ( $id ) {
		c1904_cds_enrich( $id );
	}
}

/** Read the order from the Merchant API: total_price (kobo), status, items, placed time. Quiet on failure. */
function c1904_cds_enrich( $id ) {
	global $wpdb;
	if ( ! function_exists( 'c1904_cd_request' ) || '' === c1904_cd_key() || '' === c1904_cd_ref() ) {
		return false;
	}
	$t = c1904_table( 'chowdeck_orders' );
	$o = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ) ); // phpcs:ignore
	if ( ! $o ) {
		return false;
	}
	$j = c1904_cd_request( 'GET', '/order/' . rawurlencode( $o->ref ) );
	if ( is_wp_error( $j ) ) {
		c1904_cd_log( 'error', 'Could not read order ' . $o->ref . ': ' . $j->get_error_message() );
		return false;
	}
	$d   = isset( $j['data'] ) && is_array( $j['data'] ) ? $j['data'] : $j;
	$upd = array( 'updated_at' => c1904_now() );
	$tp  = c1904_cds_find( $d, array( 'total_price', 'totalPrice' ) );
	if ( null !== $tp ) {
		$upd['gross'] = round( (float) $tp / 100, 2 );
	}
	if ( $s = c1904_cds_status( c1904_cds_find( $d, array( 'status' ) ) ) ) {
		$upd['status'] = $s;
	}
	if ( ! empty( $d['items'] ) && is_array( $d['items'] ) ) {
		$names = array();
		foreach ( $d['items'] as $it ) {
			if ( ! is_array( $it ) ) {
				continue;
			}
			$n       = (string) ( $it['name'] ?? $it['item_name'] ?? ( is_array( $it['menu_item'] ?? null ) ? ( $it['menu_item']['name'] ?? '' ) : '' ) );
			$q       = (int) ( $it['quantity'] ?? $it['qty'] ?? 1 );
			$names[] = ( $q > 1 ? $q . ' x ' : '' ) . $n;
		}
		$upd['items'] = mb_substr( implode( ', ', array_filter( $names ) ), 0, 900 );
	}
	$wpdb->update( $t, $upd, array( 'id' => (int) $id ) );
	return true;
}

add_action( 'c1904_cd_event', 'c1904_cds_ingest', 10, 2 );

/** Hourly: retry rows still missing an amount (for example while Chowdeck was refusing the lookup). */
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'c1904_cds_retry' ) ) {
			wp_schedule_event( time() + 600, 'hourly', 'c1904_cds_retry' );
		}
	}
);
add_action(
	'c1904_cds_retry',
	function () {
		global $wpdb;
		$t = c1904_table( 'chowdeck_orders' );
		foreach ( (array) $wpdb->get_col( "SELECT id FROM $t WHERE source = 'API' AND ( gross IS NULL OR status IN ('received','preparing','awaiting_pickup','in_transit') ) AND placed_at > DATE_SUB(NOW(), INTERVAL 3 DAY) ORDER BY id DESC LIMIT 20" ) as $id ) { // phpcs:ignore
			c1904_cds_enrich( (int) $id );
		}
	}
);

/* ---------- Numbers ---------- */

/** What Chowdeck keeps and what lands with us, for one row. Null gross = amount not known yet. */
function c1904_cds_money( $o ) {
	if ( null === $o->gross ) {
		return array( 'gross' => null, 'fee' => null, 'net' => null );
	}
	$gross = (float) $o->gross;
	$net   = null !== $o->payout ? (float) $o->payout : round( $gross * ( 1 - (float) $o->rate / 100 ), 2 );
	return array( 'gross' => $gross, 'fee' => round( $gross - $net, 2 ), 'net' => $net );
}

function c1904_cds_range() {
	$g    = $_GET; // phpcs:ignore
	$r    = sanitize_key( $g['r'] ?? 'month' );
	$today = substr( c1904_now(), 0, 10 );
	$ts   = strtotime( $today );
	if ( 'today' === $r ) {
		$from = $to = $today;
	} elseif ( 'week' === $r ) {
		$from = gmdate( 'Y-m-d', strtotime( 'monday this week', $ts ) );
		$to   = $today;
	} elseif ( '30' === $r ) {
		$from = gmdate( 'Y-m-d', $ts - 29 * DAY_IN_SECONDS );
		$to   = $today;
	} elseif ( 'custom' === $r && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $g['from'] ?? '' ) ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $g['to'] ?? '' ) ) ) {
		$from = min( $g['from'], $g['to'] );
		$to   = max( $g['from'], $g['to'] );
	} else {
		$r    = 'month';
		$from = substr( $today, 0, 8 ) . '01';
		$to   = $today;
	}
	return array( $r, $from, $to );
}

function c1904_cds_rows( $from, $to ) {
	global $wpdb;
	$t = c1904_table( 'chowdeck_orders' );
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE placed_at >= %s AND placed_at <= %s ORDER BY placed_at DESC, id DESC", $from . ' 00:00:00', $to . ' 23:59:59' ) ); // phpcs:ignore
}

function c1904_cds_totals( $rows ) {
	$s = array( 'orders' => 0, 'gross' => 0.0, 'fee' => 0.0, 'net' => 0.0, 'received' => 0.0, 'coming' => 0.0, 'fulfilled' => 0, 'progress' => 0, 'rejected' => 0, 'unknown' => 0, 'manual' => 0, 'api' => 0 );
	foreach ( $rows as $o ) {
		'API' === $o->source ? $s['api']++ : $s['manual']++;
		if ( 'rejected' === $o->status ) {
			$s['rejected']++;
			continue;
		}
		$s['orders']++;
		'success' === $o->status ? $s['fulfilled']++ : $s['progress']++;
		$m = c1904_cds_money( $o );
		if ( null === $m['gross'] ) {
			$s['unknown']++;
			continue;
		}
		$s['gross'] += $m['gross'];
		$s['fee']   += $m['fee'];
		$s['net']   += $m['net'];
		'success' === $o->status ? $s['received'] += $m['net'] : $s['coming'] += $m['net'];
	}
	return $s;
}

/* ---------- Actions ---------- */

function c1904_cds_link( $args = array() ) {
	return c1904_staff_link( 'cafe_pay', array_merge( array( 'view' => 'chowdeck_sales' ), $args ) );
}

function c1904_cds_export() {
	if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_GET['cds_csv'] ) || ! c1904_cds_can_view() ) { // phpcs:ignore
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_c1904_cds'] ?? '' ) ), 'c1904_cds_csv' ) ) { // phpcs:ignore
		return;
	}
	list( , $from, $to ) = c1904_cds_range();
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="chowdeck-sales-' . $from . '-to-' . $to . '.csv"' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" );
	$cell = fn( $v ) => is_string( $v ) && preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v; // No spreadsheet formulas from order text.
	fputcsv( $out, array( 'Order', 'Placed', 'Status', 'Gross', 'Rate %', 'Chowdeck fee', 'Net to us', 'Items', 'Source', 'Note' ) );
	foreach ( array_reverse( c1904_cds_rows( $from, $to ) ) as $o ) {
		$m = c1904_cds_money( $o );
		fputcsv( $out, array( $cell( $o->ref ), $o->placed_at, c1904_cds_status_label( $o->status ), $m['gross'], $o->rate, $m['fee'], $m['net'], $cell( (string) $o->items ), 'API' === $o->source ? 'Chowdeck API' : ( 'CSV' === $o->source ? 'CSV import' : 'Manual' ), $cell( (string) $o->note ) ) );
	}
	fclose( $out );
	exit;
}
add_action( 'init', 'c1904_cds_export', 8 );

function c1904_cds_post() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_cds_action'] ) || ! c1904_cds_can_edit() ) { // phpcs:ignore
		return;
	}
	if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() ) {
		return;
	}
	global $wpdb;
	$back = c1904_cds_link();
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904_cds'] ?? '' ) ), 'c1904_cds' ) ) { // phpcs:ignore
		c1904_redirect_with( $back, 'Your session expired. Please try again.', true );
	}
	$p      = wp_unslash( $_POST ); // phpcs:ignore
	$action = sanitize_key( $p['c1904_cds_action'] );
	$t      = c1904_table( 'chowdeck_orders' );

	if ( 'rate' === $action ) {
		update_site_option( 'c1904_cds_rate', max( 0, min( 100, round( (float) ( $p['rate'] ?? 20 ), 2 ) ) ) );
		c1904_redirect_with( $back, 'Chowdeck commission set. It applies to new orders; past orders keep the rate they were booked at.' );
	}
	if ( 'add' === $action ) {
		$ref   = sanitize_text_field( $p['ref'] ?? '' );
		$gross = (float) ( $p['gross'] ?? 0 );
		$when  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $p['date'] ?? '' ) ) ? $p['date'] . ' ' . ( preg_match( '/^\d{2}:\d{2}$/', (string) ( $p['time'] ?? '' ) ) ? $p['time'] : '12:00' ) . ':00' : c1904_now();
		if ( '' === $ref ) {
			$ref = 'MAN-' . gmdate( 'ymd-His' );
		}
		$st = c1904_cds_status( $p['status'] ?? 'success' );
		if ( $gross <= 0 ) {
			c1904_redirect_with( $back, 'Enter the order amount (what the customer paid).', true );
		}
		$ok = $wpdb->insert(
			$t,
			array(
				'ref' => $ref, 'placed_at' => $when, 'updated_at' => c1904_now(), 'status' => $st ? $st : 'success', 'gross' => $gross, 'rate' => c1904_cds_rate(),
				'payout' => '' !== trim( (string) ( $p['payout'] ?? '' ) ) ? (float) $p['payout'] : null, 'items' => sanitize_text_field( $p['items'] ?? '' ), 'source' => 'MANUAL', 'note' => sanitize_text_field( $p['note'] ?? '' ),
			)
		);
		c1904_redirect_with( $back, $ok ? 'Order added by hand. It is marked Manual in the list.' : 'That order reference is already recorded.', ! $ok );
	}
	if ( 'import' === $action ) {
		$f = $_FILES['csv'] ?? null; // phpcs:ignore
		if ( ! $f || UPLOAD_ERR_OK !== (int) $f['error'] || $f['size'] > 2000000 ) {
			c1904_redirect_with( $back, 'Choose a CSV file under 2 MB.', true );
		}
		$h = fopen( $f['tmp_name'], 'r' );
		$head = $h ? fgetcsv( $h ) : false;
		if ( ! $head ) {
			c1904_redirect_with( $back, 'The file looks empty.', true );
		}
		$head = array_map( fn( $c ) => strtolower( preg_replace( '/[^a-z]/i', '', (string) $c ) ), $head );
		$col  = function ( $names ) use ( $head ) {
			foreach ( $names as $n ) {
				$i = array_search( $n, $head, true );
				if ( false !== $i ) {
					return $i;
				}
			}
			return false;
		};
		$cr = $col( array( 'order', 'reference', 'orderreference', 'ref', 'orderid' ) );
		$cd = $col( array( 'date', 'placed', 'datetime', 'createdat', 'time' ) );
		$cg = $col( array( 'gross', 'total', 'amount', 'totalprice', 'ordervalue' ) );
		$cs = $col( array( 'status' ) );
		$cp = $col( array( 'net', 'payout', 'nettous', 'settlement' ) );
		$ci = $col( array( 'items' ) );
		if ( false === $cr || false === $cg ) {
			c1904_redirect_with( $back, 'The CSV needs columns named Order (or Reference) and Gross (or Total or Amount). Date, Status, Net and Items are optional.', true );
		}
		$n = $skip = 0;
		while ( ( $r = fgetcsv( $h ) ) && $n < 2000 ) {
			$gross = (float) preg_replace( '/[^0-9.]/', '', (string) ( $r[ $cg ] ?? '' ) );
			$ref   = sanitize_text_field( (string) ( $r[ $cr ] ?? '' ) );
			if ( '' === $ref || $gross <= 0 ) {
				continue;
			}
			$ts   = false !== $cd && ! empty( $r[ $cd ] ) ? strtotime( (string) $r[ $cd ] ) : false;
			$st   = false !== $cs ? c1904_cds_status( $r[ $cs ] ?? '' ) : '';
			$pay  = false !== $cp && '' !== trim( (string) ( $r[ $cp ] ?? '' ) ) ? (float) preg_replace( '/[^0-9.]/', '', (string) $r[ $cp ] ) : null;
			$ok   = $wpdb->insert(
				$t,
				array( 'ref' => $ref, 'placed_at' => $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : c1904_now(), 'updated_at' => c1904_now(), 'status' => $st ? $st : 'success', 'gross' => $gross, 'rate' => c1904_cds_rate(), 'payout' => $pay, 'items' => false !== $ci ? sanitize_text_field( (string) ( $r[ $ci ] ?? '' ) ) : '', 'source' => 'CSV' )
			);
			$ok ? $n++ : $skip++;
		}
		fclose( $h );
		c1904_redirect_with( $back, 'Imported ' . $n . ' orders' . ( $skip ? ', skipped ' . $skip . ' already recorded' : '' ) . '.' );
	}
	if ( 'refresh' === $action ) {
		$ids = (array) $wpdb->get_col( "SELECT id FROM $t WHERE source = 'API' ORDER BY id DESC LIMIT 30" ); // phpcs:ignore
		$ok  = 0;
		foreach ( $ids as $id ) {
			$ok += c1904_cds_enrich( (int) $id ) ? 1 : 0;
		}
		c1904_redirect_with( $back, $ids ? ( $ok ? 'Updated ' . $ok . ' of ' . count( $ids ) . ' orders from Chowdeck.' : 'Chowdeck did not return any order details (see the log on the Chowdeck settings screen).' ) : 'No Chowdeck orders to refresh yet.', $ids && ! $ok );
	}
	if ( 'edit' === $action ) {
		$id  = (int) ( $p['id'] ?? 0 );
		$st  = c1904_cds_status( $p['status'] ?? '' );
		$upd = array( 'updated_at' => c1904_now(), 'payout' => '' !== trim( (string) ( $p['payout'] ?? '' ) ) ? (float) $p['payout'] : null );
		if ( $st ) {
			$upd['status'] = $st;
		}
		if ( '' !== trim( (string) ( $p['gross'] ?? '' ) ) && (float) $p['gross'] > 0 ) {
			$upd['gross'] = (float) $p['gross'];
		}
		$wpdb->update( $t, $upd, array( 'id' => $id ) );
		c1904_redirect_with( $back, 'Order updated.' );
	}
	c1904_redirect_with( $back, 'Nothing to do.', true );
}
add_action( 'init', 'c1904_cds_post', 8 );

/* ---------- Charts (plain SVG, no library) ---------- */

function c1904_cds_chart_daily( $rows, $from, $to ) {
	$days = array();
	for ( $d = strtotime( $from ); $d <= strtotime( $to ) && count( $days ) < 62; $d += DAY_IN_SECONDS ) {
		$days[ gmdate( 'Y-m-d', $d ) ] = array( 0.0, 0.0, 0 );
	}
	foreach ( $rows as $o ) {
		$k = substr( $o->placed_at, 0, 10 );
		$m = c1904_cds_money( $o );
		if ( 'rejected' === $o->status || null === $m['gross'] || ! isset( $days[ $k ] ) ) {
			continue;
		}
		$days[ $k ][0] += $m['gross'];
		$days[ $k ][1] += $m['net'];
		$days[ $k ][2]++;
	}
	$max = max( 1, max( array_column( $days, 0 ) ) );
	$n   = count( $days );
	$w   = 640;
	$h   = 180;
	$bw  = $w / max( 1, $n );
	$svg = '<svg class="cds-chart" viewBox="0 0 ' . $w . ' ' . ( $h + 24 ) . '" role="img" aria-label="Daily Chowdeck sales: gross and net">';
	$i   = 0;
	foreach ( $days as $day => $v ) {
		$x  = $i * $bw;
		$gh = $v[0] / $max * $h;
		$nh = $v[1] / $max * $h;
		$svg .= '<g><title>' . esc_attr( mysql2date( 'j M', $day ) . ': ' . $v[2] . ' orders, gross ' . c1904_naira( $v[0] ) . ', net ' . c1904_naira( $v[1] ) ) . '</title>';
		$svg .= '<rect class="cds-g" x="' . round( $x + $bw * .12, 1 ) . '" y="' . round( $h - $gh, 1 ) . '" width="' . round( $bw * .76, 1 ) . '" height="' . round( $gh, 1 ) . '" rx="3"/>';
		$svg .= '<rect class="cds-n" x="' . round( $x + $bw * .12, 1 ) . '" y="' . round( $h - $nh, 1 ) . '" width="' . round( $bw * .76, 1 ) . '" height="' . round( $nh, 1 ) . '" rx="3"/></g>';
		if ( $n <= 14 || 0 === $i % ceil( $n / 10 ) ) {
			$svg .= '<text x="' . round( $x + $bw / 2, 1 ) . '" y="' . ( $h + 16 ) . '" text-anchor="middle">' . esc_html( gmdate( 'j', strtotime( $day ) ) ) . '</text>';
		}
		$i++;
	}
	return $svg . '</svg><p class="cds-legend"><i class="cds-g"></i>Gross <i class="cds-n"></i>Net to us after Chowdeck\'s cut</p>';
}

function c1904_cds_chart_hours( $rows ) {
	$h = array_fill( 0, 24, 0 );
	foreach ( $rows as $o ) {
		if ( 'rejected' !== $o->status ) {
			$h[ (int) substr( $o->placed_at, 11, 2 ) ]++;
		}
	}
	$max = max( 1, max( $h ) );
	$svg = '<svg class="cds-chart" viewBox="0 0 640 110" role="img" aria-label="Orders by hour of day">';
	foreach ( $h as $hr => $c ) {
		$bh   = $c / $max * 80;
		$svg .= '<rect class="cds-n" x="' . ( $hr * 26.6 + 3 ) . '" y="' . ( 82 - $bh ) . '" width="20" height="' . $bh . '" rx="3"><title>' . esc_attr( $hr . ':00 - ' . $c . ' orders' ) . '</title></rect>';
		if ( 0 === $hr % 3 ) {
			$svg .= '<text x="' . ( $hr * 26.6 + 13 ) . '" y="100" text-anchor="middle">' . ( 0 === $hr ? '12a' : ( $hr < 12 ? $hr . 'a' : ( 12 === $hr ? '12p' : ( $hr - 12 ) . 'p' ) ) ) . '</text>';
		}
	}
	return $svg . '</svg>';
}

/* ---------- Screen ---------- */

function c1904_cds_form( $action, $extra = '', $file = false ) {
	return '<form method="post" class="ui-form" data-busy' . ( $file ? ' enctype="multipart/form-data"' : '' ) . '><input type="hidden" name="c1904_cds_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="_c1904_cds" value="' . esc_attr( wp_create_nonce( 'c1904_cds' ) ) . '">' . $extra;
}

function c1904_cds_dashboard() {
	if ( ! c1904_cds_can_view() ) {
		echo c1904_empty( 'lock', 'Not available', 'The Chowdeck sales dashboard is for management and finance.' ); // phpcs:ignore
		return;
	}
	$edit = c1904_cds_can_edit();
	echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/chowdeck.css?v=' . C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/chowdeck.css' ) ) . '">'; // phpcs:ignore
	list( $r, $from, $to ) = c1904_cds_range();
	$rows = c1904_cds_rows( $from, $to );
	$s    = c1904_cds_totals( $rows );
	global $wpdb;
	$all  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . c1904_table( 'chowdeck_orders' ) ); // phpcs:ignore
	$apin = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . c1904_table( 'chowdeck_orders' ) . " WHERE source = 'API'" ); // phpcs:ignore
	$linked = function_exists( 'c1904_cd_key' ) && '' !== c1904_cd_key() && '' !== c1904_cd_ref() && '' !== c1904_cd_whsec();
	$rate = c1904_cds_rate();

	echo '<div class="cd-dash cds"><div class="cx-top"><div><span class="cx-eyebrow">Cafe sales channels</span><h2>Chowdeck sales</h2></div><span class="cd-pill ' . ( $apin ? 'is-on' : '' ) . '">' . ( $apin ? 'Live from Chowdeck' : ( $linked ? 'Waiting for first order' : 'Not linked yet' ) ) . '</span></div>'; // phpcs:ignore

	if ( ! $apin ) {
		echo '<div class="ui-card cds-note"><b>No Chowdeck orders have arrived through the link yet.</b><p class="ui-fine">' . ( $linked ? 'The link is saved. The first order Chowdeck sends will appear here by itself.' : 'Finish the Chowdeck link first (secret key, merchant reference, webhook secret).' ) . ' Until then every figure below is zero' . ( $all ? ', except orders added by hand' : '' ) . '. <a href="' . esc_url( function_exists( 'c1904_cd_link' ) ? c1904_cd_link() : '#' ) . '">Open Chowdeck settings</a></p></div>'; // phpcs:ignore
	}
	if ( $s['unknown'] ) {
		echo '<div class="ui-card cds-note"><b>' . (int) $s['unknown'] . ' order' . ( 1 === $s['unknown'] ? '' : 's' ) . ' without an amount.</b><p class="ui-fine">Chowdeck told us about the order, but the amount could not be read yet. They are counted as orders, not as sales, and retried every hour.</p></div>'; // phpcs:ignore
	}

	$tabs = array( 'today' => 'Today', 'week' => 'This week', 'month' => 'This month', '30' => 'Last 30 days' );
	echo '<nav class="cds-range">';
	foreach ( $tabs as $k => $l ) {
		echo '<a class="' . ( (string) $k === $r ? 'is-on' : '' ) . '" href="' . esc_url( c1904_cds_link( array( 'r' => $k ) ) ) . '">' . esc_html( $l ) . '</a>'; // phpcs:ignore
	}
	echo '</nav><form method="get" class="cds-custom"><input type="hidden" name="tab" value="cafe_pay"><input type="hidden" name="view" value="chowdeck_sales"><input type="hidden" name="r" value="custom"><input type="date" name="from" value="' . esc_attr( $from ) . '"><span>to</span><input type="date" name="to" value="' . esc_attr( $to ) . '"><button class="ui-btn ui-btn--ghost" type="submit">Show</button></form>'; // phpcs:ignore
	echo '<p class="ui-fine">' . esc_html( mysql2date( 'j M Y', $from ) . ( $from === $to ? '' : ' to ' . mysql2date( 'j M Y', $to ) ) ) . '. Chowdeck keeps ' . esc_html( rtrim( rtrim( number_format( $rate, 2 ), '0' ), '.' ) ) . '% of every order.</p>';

	$tile = fn( $label, $val, $sub = '' ) => '<div class="cds-tile"><span>' . esc_html( $label ) . '</span><b>' . $val . '</b>' . ( $sub ? '<small>' . esc_html( $sub ) . '</small>' : '' ) . '</div>';
	echo '<div class="cds-tiles">' . // phpcs:ignore
		$tile( 'Orders', (int) $s['orders'], $s['fulfilled'] . ' fulfilled, ' . $s['progress'] . ' in progress' ) .
		$tile( 'Gross sales', esc_html( c1904_naira( $s['gross'] ) ), 'What customers paid' ) .
		$tile( 'Chowdeck commission', '-' . esc_html( c1904_naira( $s['fee'] ) ), 'Their automatic cut' ) .
		$tile( 'Net inflow received', esc_html( c1904_naira( $s['received'] ) ), 'From fulfilled orders' ) .
		$tile( 'Net on the way', esc_html( c1904_naira( $s['coming'] ) ), 'Orders not yet fulfilled' ) .
		$tile( 'Rejected', (int) $s['rejected'], 'Not counted in sales' ) .
		'</div>';

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Sales by day</h3></div><div class="ui-card">' . c1904_cds_chart_daily( $rows, $from, $to ) . '</div></section>'; // phpcs:ignore
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>When orders come in</h3></div><div class="ui-card">' . c1904_cds_chart_hours( $rows ) . '</div></section>'; // phpcs:ignore

	$csv = add_query_arg( array( 'cds_csv' => 1, '_c1904_cds' => wp_create_nonce( 'c1904_cds_csv' ), 'r' => $r, 'from' => $from, 'to' => $to ), c1904_cds_link() );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Orders</h3><a class="ui-btn ui-btn--ghost" href="' . esc_url( $csv ) . '">Download CSV</a></div><div class="ui-card cds-list">'; // phpcs:ignore
	if ( ! $rows ) {
		echo '<p class="ui-fine">No Chowdeck orders in this period.</p>';
	}
	foreach ( array_slice( $rows, 0, 150 ) as $o ) {
		$m = c1904_cds_money( $o );
		echo '<details class="cds-row cds-st-' . esc_attr( $o->status ) . '"><summary><span><b>' . esc_html( $o->ref ) . '</b><small>' . esc_html( mysql2date( 'j M, g:i a', $o->placed_at ) ) . ' · ' . esc_html( c1904_cds_status_label( $o->status ) ) . ( 'API' === $o->source ? '' : ' · ' . ( 'CSV' === $o->source ? 'imported' : 'manual' ) ) . '</small></span><span class="cds-amt">' . ( null === $m['gross'] ? '<em>amount pending</em>' : esc_html( c1904_naira( $m['gross'] ) ) . '<small>net ' . esc_html( c1904_naira( $m['net'] ) ) . '</small>' ) . '</span></summary>'; // phpcs:ignore
		if ( $o->items ) {
			echo '<p class="ui-fine">' . esc_html( $o->items ) . '</p>';
		}
		if ( null !== $m['gross'] ) {
			echo '<p class="ui-fine">Gross ' . esc_html( c1904_naira( $m['gross'] ) ) . ' minus Chowdeck ' . esc_html( c1904_naira( $m['fee'] ) ) . ' (' . esc_html( null !== $o->payout ? 'actual payout entered' : rtrim( rtrim( (string) $o->rate, '0' ), '.' ) . '%' ) . ') = ' . esc_html( c1904_naira( $m['net'] ) ) . '.</p>'; // phpcs:ignore
		}
		if ( $edit ) {
			$opts = '';
			foreach ( array( 'received', 'preparing', 'awaiting_pickup', 'in_transit', 'success', 'rejected' ) as $k ) {
				$opts .= '<option value="' . $k . '"' . selected( $o->status, $k, false ) . '>' . esc_html( c1904_cds_status_label( $k ) ) . '</option>';
			}
			echo c1904_cds_form( 'edit', '<input type="hidden" name="id" value="' . (int) $o->id . '">' ) . '<div class="cds-edit"><select name="status">' . $opts . '</select><input type="number" step="0.01" name="gross" placeholder="Gross" value="' . esc_attr( null === $o->gross ? '' : $o->gross ) . '"><input type="number" step="0.01" name="payout" placeholder="Actual payout" value="' . esc_attr( null === $o->payout ? '' : $o->payout ) . '"><button class="ui-btn ui-btn--ghost" type="submit">Save</button></div></form>'; // phpcs:ignore
		}
		echo '</details>';
	}
	echo '</div></section>';

	if ( $edit ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Commission and tools</h3></div><div class="ui-card">' . c1904_cds_form( 'rate' ) . '<label class="ui-field"><span>Chowdeck commission (%)</span><input type="number" step="0.01" min="0" max="100" name="rate" value="' . esc_attr( (string) $rate ) . '"></label><p class="ui-fine">Applies to new orders. Past orders keep the rate they were booked at. If Chowdeck ever shows the exact payout for an order, enter it on the order and it overrides the rate.</p><button class="ui-btn ui-btn--block" type="submit">Save commission</button></form>'; // phpcs:ignore
		if ( $linked ) {
			echo c1904_cds_form( 'refresh' ) . '<button class="ui-btn ui-btn--ghost ui-btn--block" type="submit">Refresh recent orders from Chowdeck</button></form>'; // phpcs:ignore
		}
		echo '</div></section>';
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Add by hand (only if the link missed one)</h3></div><div class="ui-card">' . c1904_cds_form( 'add' ) . '<label class="ui-field"><span>Order reference (optional)</span><input type="text" name="ref"></label><label class="ui-field"><span>Date</span><input type="date" name="date" value="' . esc_attr( substr( c1904_now(), 0, 10 ) ) . '"></label><label class="ui-field"><span>Time</span><input type="time" name="time"></label><label class="ui-field"><span>Gross amount (₦)</span><input type="number" step="0.01" name="gross" required></label><label class="ui-field"><span>Actual payout (optional)</span><input type="number" step="0.01" name="payout"></label><label class="ui-field"><span>Items (optional)</span><input type="text" name="items"></label><label class="ui-field"><span>Status</span><select name="status"><option value="success">Fulfilled</option><option value="received">Received</option><option value="rejected">Rejected</option></select></label><button class="ui-btn ui-btn--block" type="submit">Add order</button></form></div></section>'; // phpcs:ignore
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Import a CSV</h3></div><div class="ui-card">' . c1904_cds_form( 'import', '', true ) . '<p class="ui-fine">Columns: Order, Gross (or Total), and optionally Date, Status, Net, Items. Orders already recorded are skipped.</p><label class="ui-field"><span>CSV file</span><input type="file" name="csv" accept=".csv,text/csv" required></label><button class="ui-btn ui-btn--block" type="submit">Import</button></form></div></section>'; // phpcs:ignore
	}
	echo '</div>';
}

/* ---------- Counter screen: Chowdeck orders, next to Orders in the cafe app ---------- */

/** Orders Chowdeck has sent that nobody has moved past "received" yet. This drives the bubble. */
function c1904_cds_new_count() {
	global $wpdb;
	$t = c1904_table( 'chowdeck_orders' );
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ) ) { // phpcs:ignore
		return 0;
	}
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE status = 'received' AND placed_at > DATE_SUB(NOW(), INTERVAL 2 DAY)" ); // phpcs:ignore
}

/** Tiny JSON answer for the bubble: ?c1904_cds_count=1 on the staff site, logged-in staff only. */
add_action(
	'init',
	function () {
		if ( empty( $_GET['c1904_cds_count'] ) || ! is_user_logged_in() || ! function_exists( 'c1904_is_staff' ) || ! c1904_is_staff() ) { // phpcs:ignore
			return;
		}
		nocache_headers();
		wp_send_json( array( 'n' => c1904_cds_new_count() ) );
	},
	8
);

function c1904_staff_screen_cafe_chowdeck() {
	echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/chowdeck.css?v=' . C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/chowdeck.css' ) ) . '">'; // phpcs:ignore
	$today = substr( c1904_now(), 0, 10 );
	$rows  = c1904_cds_rows( $today, $today );
	$new   = c1904_cds_new_count();
	echo '<div class="cd-dash cds"><div class="cx-top"><div><span class="cx-eyebrow">Orders from Chowdeck</span><h2>Today</h2></div><span class="cd-pill ' . ( $new ? 'is-on' : '' ) . '">' . ( $new ? (int) $new . ' new' : 'No new orders' ) . '</span></div>'; // phpcs:ignore
	if ( c1904_cds_can_view() ) {
		echo '<p><a class="ui-btn ui-btn--ghost" href="' . esc_url( function_exists( 'c1904_cds_link' ) ? c1904_cds_link() : '#' ) . '">Sales, commission and net</a></p>'; // phpcs:ignore
	}
	echo '<div class="ui-card cds-list">';
	if ( ! $rows ) {
		echo '<p class="ui-fine">No Chowdeck orders yet today. New ones appear here by themselves, with a bubble on the Chowdeck tab.</p>';
	}
	foreach ( $rows as $o ) {
		echo '<div class="cds-row cds-st-' . esc_attr( $o->status ) . '"><span class="cds-line"><span><b>' . esc_html( $o->ref ) . '</b><small>' . esc_html( mysql2date( 'g:i a', $o->placed_at ) ) . ' · ' . esc_html( c1904_cds_status_label( $o->status ) ) . '</small></span><span class="cds-amt">' . ( null === $o->gross ? '<em>amount pending</em>' : esc_html( c1904_naira( $o->gross ) ) ) . '</span></span>' . ( $o->items ? '<p class="ui-fine">' . esc_html( $o->items ) . '</p>' : '' ) . '</div>'; // phpcs:ignore
	}
	echo '</div></div>';
	echo '<script>setTimeout(function(){location.reload()},45000)</script>';
}

/** Bubble on the Chowdeck tab of the cafe app, refreshed every 20 seconds. */
add_action(
	'wp_footer',
	function () {
		if ( ! function_exists( 'c1904_cafe_mode' ) || ! c1904_cafe_mode() || ! is_user_logged_in() ) {
			return;
		}
		$n = c1904_cds_new_count();
		?>
<style>.ui-tabbar--n8 .ui-tabbar__item{font-size:9.5px;letter-spacing:-.01em;min-width:0}.ui-tabbar--n8{padding-left:2px;padding-right:2px}.cds-bubble{display:inline-flex;min-width:18px;height:18px;padding:0 5px;border-radius:9px;background:#D93A2B;color:#fff;font-size:11px;font-weight:800;align-items:center;justify-content:center;position:absolute;top:2px;margin-left:14px;line-height:1}.cds-bubble[hidden]{display:none}.ui-tabbar__item{position:relative}.cds-line{display:flex;justify-content:space-between;gap:12px}.cds-line small{display:block;color:var(--muted);font-size:12.5px}</style>
<script>
(function(){
var a=document.querySelector('.ui-tabbar a[href*="tab=cafe_chowdeck"]');if(!a)return;
var b=document.createElement('i');b.className='cds-bubble';b.hidden=true;a.appendChild(b);
function set(n){n=+n||0;b.textContent=n>99?'99+':n;b.hidden=!n;}
set(<?php echo (int) $n; ?>);
function poll(){fetch('<?php echo esc_url_raw( home_url( '/?c1904_cds_count=1' ) ); ?>',{credentials:'same-origin',cache:'no-store'}).then(function(r){return r.json()}).then(function(j){set(j.n)}).catch(function(){});}
setInterval(poll,20000);
})();
</script>
		<?php
	},
	99
);

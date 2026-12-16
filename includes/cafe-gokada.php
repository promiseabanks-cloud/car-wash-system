<?php
/**
 * 1904 Cafe: Gokada Business API delivery (DRAFT, not deployed). Required from the bottom of cafe-online.php.
 *
 * Self-contained: client, settings, estimate, dispatch, cancel, webhook, own schema.
 * Nothing here calls Gokada until a super admin saves an api-key and switches Gokada on (Cafe, Payments).
 *
 * Docs: https://habiltts6m.apidog.io/ (sandbox base https://developer-sandbox.gokada.ng/api/v1/developer).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const C1904_GK_DB = 2;

/* ---------- Schema: columns on cafe_orders + an event log (webhook dedupe and the dashboard) ---------- */

add_action(
	'init',
	function () {
		if ( C1904_GK_DB === (int) get_site_option( 'c1904_gk_db' ) ) {
			return;
		}
		global $wpdb;
		$orders = c1904_table( 'cafe_orders' );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders ) ) ) { // phpcs:ignore
			return;
		}
		$add = function ( $table, $col, $def ) use ( $wpdb ) {
			if ( ! $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM $table LIKE %s", $col ) ) ) { // phpcs:ignore
				$wpdb->query( "ALTER TABLE $table ADD COLUMN $col $def" ); // phpcs:ignore
			}
		};
		$add( $orders, 'gk_lat', 'decimal(10,7) NULL' );
		$add( $orders, 'gk_lng', 'decimal(10,7) NULL' );
		$add( $orders, 'gk_quote', 'int(11) NOT NULL DEFAULT 0' );          // What Gokada said it would cost at checkout (Naira).
		$add( $orders, 'gk_ref', "varchar(20) NOT NULL DEFAULT ''" );       // ABCD-1234, shown to the customer.
		$add( $orders, 'gk_state', "varchar(30) NOT NULL DEFAULT ''" );
		$add( $orders, 'gk_cost', 'int(11) NOT NULL DEFAULT 0' );           // What Gokada actually charged the cafe wallet.
		$add( $orders, 'gk_otp_pick', "varchar(10) NOT NULL DEFAULT ''" );
		$add( $orders, 'gk_otp_drop', "varchar(10) NOT NULL DEFAULT ''" );
		$add( $orders, 'gk_track_pick', "varchar(255) NOT NULL DEFAULT ''" );
		$add( $orders, 'gk_track_drop', "varchar(255) NOT NULL DEFAULT ''" );
		$add( $orders, 'gk_rider', "varchar(255) NOT NULL DEFAULT ''" );    // JSON: name, phone, rating.
		$add( $orders, 'gk_error', "varchar(255) NOT NULL DEFAULT ''" );
		$add( $orders, 'gk_wp', "varchar(255) NOT NULL DEFAULT ''" );       // JSON: waypoint id => pickup|dropoff, to place waypoint webhooks.
		$add( $orders, 'gk_flags', "varchar(40) NOT NULL DEFAULT ''" );     // Letters for things already announced: A assigned, P rider at cafe, D rider at customer.
		$add( $orders, 'gk_tries', 'int(11) NOT NULL DEFAULT 0' );
		$add( $orders, 'gk_synced', 'datetime NULL' );
		$ev = c1904_table( 'gk_events' );
		$wpdb->query( "CREATE TABLE IF NOT EXISTS $ev (event_hash varchar(64) NOT NULL, order_ref varchar(20) NOT NULL DEFAULT '', seen_at datetime NOT NULL, PRIMARY KEY (event_hash)) " . $wpdb->get_charset_collate() ); // phpcs:ignore
		$add( $ev, 'event_type', "varchar(60) NOT NULL DEFAULT ''" );
		$add( $ev, 'resource_type', "varchar(40) NOT NULL DEFAULT ''" );
		$add( $ev, 'resource_id', "varchar(40) NOT NULL DEFAULT ''" );
		$add( $ev, 'state', "varchar(40) NOT NULL DEFAULT ''" );
		$add( $ev, 'order_id', 'int(11) NOT NULL DEFAULT 0' );
		$add( $ev, 'hits', 'int(11) NOT NULL DEFAULT 1' );
		$add( $ev, 'source', "varchar(12) NOT NULL DEFAULT 'gokada'" );   // gokada | simulated
		$add( $ev, 'payload', 'mediumtext NULL' );
		update_site_option( 'c1904_gk_db', C1904_GK_DB );
	},
	7
);

/* ---------- Settings (site options; the key is write-only in the UI) ---------- */

function c1904_gk_on() {
	return (bool) get_site_option( 'c1904_gk_on', 0 ) && '' !== c1904_gk_key();
}

function c1904_gk_key() {
	return (string) get_site_option( 'c1904_gk_key', '' );
}

function c1904_gk_base() {
	$b = trim( (string) get_site_option( 'c1904_gk_base', '' ) );
	return '' !== $b ? untrailingslashit( $b ) : 'https://developer-sandbox.gokada.ng/api/v1/developer'; // Sandbox until Promise pastes the live URL Gokada gives her.
}

function c1904_gk_sandbox() {
	return false !== strpos( c1904_gk_base(), 'sandbox' );
}

function c1904_gk_category() {
	return (int) get_site_option( 'c1904_gk_cat', 0 ); // From /options/order-unit-categories (food).
}

/** Cafe pickup point: address + coordinates, set once by the manager. */
function c1904_gk_pickup() {
	return array(
		'address' => (string) get_site_option( 'c1904_gk_pick_addr', '' ),
		'lat'     => (string) get_site_option( 'c1904_gk_pick_lat', '' ),
		'lng'     => (string) get_site_option( 'c1904_gk_pick_lng', '' ),
		'name'    => '1904 Cafe',
		'phone'   => (string) get_site_option( 'c1904_gk_pick_phone', '' ),
		'email'   => (string) get_site_option( 'c1904_gk_pick_email', get_site_option( 'admin_email' ) ),
	);
}

function c1904_gk_webhook_key() {
	return (string) get_site_option( 'c1904_gk_whkey', '' );
}

/** Nigerian numbers to +234xxxxxxxxxx. Returns '' if it cannot be made valid. */
function c1904_gk_phone( $p ) {
	$d = preg_replace( '/\D/', '', (string) $p );
	if ( 0 === strpos( $d, '234' ) ) {
		$d = substr( $d, 3 );
	}
	$d = ltrim( $d, '0' );
	return 10 === strlen( $d ) ? '+234' . $d : '';
}

/* ---------- HTTP client ---------- */

/** @return array|WP_Error decoded JSON body */
function c1904_gk_request( $method, $path, $body = null ) {
	if ( '' === c1904_gk_key() ) {
		return new WP_Error( 'c1904_gk', 'Gokada is not set up yet.' );
	}
	$args = array(
		'method'  => $method,
		'timeout' => 20,
		'headers' => array( 'api-key' => c1904_gk_key(), 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
	);
	if ( null !== $body ) {
		$args['body'] = wp_json_encode( $body );
	}
	$t0  = microtime( true );
	$res = wp_remote_request( c1904_gk_base() . $path, $args );
	$ms  = (int) round( ( microtime( true ) - $t0 ) * 1000 );
	if ( is_wp_error( $res ) ) {
		c1904_gk_health( false, $method . ' ' . $path, 0, $res->get_error_message(), $ms );
		return new WP_Error( 'c1904_gk', 'Could not reach Gokada. ' . $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$j    = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 200 && $code < 300 && is_array( $j ) ) {
		c1904_gk_health( true, $method . ' ' . $path, $code, '', $ms );
		return $j;
	}
	$msg = is_array( $j ) && ! empty( $j['message'] ) ? (string) $j['message'] : 'Gokada answered HTTP ' . $code . '.';
	$err = is_array( $j ) && ! empty( $j['error'] ) ? (string) $j['error'] : 'http_' . $code;
	if ( $code >= 500 && ! empty( $j['hash'] ) ) {
		$msg .= ' (Gokada error hash ' . $j['hash'] . ', quote it to support@gokada.ng)';
	}
	c1904_gk_health( $code < 500 && 401 !== $code, $method . ' ' . $path, $code, $err . ': ' . $msg, $ms );
	return new WP_Error( 'c1904_gk', $msg, array( 'gk_error' => $err, 'status' => $code, 'hash' => $j['hash'] ?? '' ) );
}

/** Remembers the last call to Gokada (and the last failure) for the dashboard's health line. */
function c1904_gk_health( $ok, $what, $code, $msg, $ms ) {
	$h = (array) get_site_option( 'c1904_gk_health', array() );
	$e = array( 'at' => c1904_now(), 'what' => $what, 'code' => (int) $code, 'msg' => mb_substr( (string) $msg, 0, 240 ), 'ms' => (int) $ms );
	$h['last'] = $e;
	if ( $ok ) {
		$h['ok'] = $e;
	} else {
		$h['fail'] = $e;
	}
	update_site_option( 'c1904_gk_health', $h );
}

/** Builds the one-unit request body Gokada wants. $o needs: address, lat, lng, name, phone, email. */
function c1904_gk_body( array $drop, $ext_ref = '', $note = '' ) {
	$p    = c1904_gk_pickup();
	$body = array(
		'options'  => array( 'service_mode' => 'priority' ),
		'payment'  => array( 'method' => 'wallet' ),
		'order_units' => array(
			array(
				'order_unit_categories' => array( c1904_gk_category() ),
				'pickup'                => 0,
				'dropoff'               => 0,
			),
		),
		'pickups'  => array(
			array(
				'address'        => mb_substr( $p['address'], 0, 200 ),
				'latitude'       => (string) $p['lat'],
				'longitude'      => (string) $p['lng'],
				'customer_name'  => $p['name'],
				'customer_email' => $p['email'],
				'customer_phone' => c1904_gk_phone( $p['phone'] ),
			),
		),
		'dropoffs' => array(
			array(
				'address'        => mb_substr( $drop['address'], 0, 200 ),
				'latitude'       => (float) $drop['lat'],
				'longitude'      => (float) $drop['lng'],
				'customer_name'  => mb_substr( $drop['name'], 0, 200 ),
				'customer_phone' => c1904_gk_phone( $drop['phone'] ),
			),
		),
	);
	if ( '' !== $ext_ref ) {
		$body['external_reference']        = substr( $ext_ref, 0, 50 );
		$body['order_units'][0]['notes']   = mb_substr( $note, 0, 200 );
	}
	return $body;
}

/* ---------- Estimate (at checkout; nothing is charged) ---------- */

/** @return array|WP_Error array( 'amount' => int Naira, 'request_id' => string ) */
function c1904_gk_estimate( array $drop ) {
	if ( '' === c1904_gk_key() || '' === c1904_gk_pickup()['lat'] || ! c1904_gk_category() ) {
		return new WP_Error( 'c1904_gk', 'Gokada is not ready: it needs the API key, the cafe map point and a food category.' );
	}
	if ( '' === c1904_gk_phone( $drop['phone'] ) ) {
		return new WP_Error( 'c1904_gk', 'Please enter a valid Nigerian phone number so the rider can call you.' );
	}
	$body = c1904_gk_body( $drop );
	$body['dropoffs'][0]['customer_email'] = is_email( $drop['email'] ?? '' ) ? $drop['email'] : c1904_gk_pickup()['email']; // Estimate wants an email on both ends.
	$j = c1904_gk_request( 'POST', '/orders/estimate', $body );
	if ( is_wp_error( $j ) ) {
		return $j;
	}
	foreach ( (array) ( $j['data']['order_quote'] ?? array() ) as $q ) {
		if ( 'customer_payable' === ( $q['tag'] ?? '' ) ) {
			return array( 'amount' => (int) ceil( (float) $q['amount'] ), 'request_id' => (string) ( $q['request_id'] ?? '' ), 'quote' => $q, 'region' => (string) ( $j['data']['order_units'][0]['order_unit_waypoints'][1]['waypoint']['location']['region'] ?? '' ) );
		}
	}
	return new WP_Error( 'c1904_gk', 'Gokada did not return a price for that address.' );
}

/** What the customer pays: Gokada's price + the cafe's optional markup, rounded up to the next N50. */
function c1904_gk_customer_fee( $amount ) {
	$fee = $amount + (int) get_site_option( 'c1904_gk_markup', 0 );
	return (int) ( ceil( $fee / 50 ) * 50 );
}

/* ---------- Dispatch (staff taps "Call Gokada rider" once the food is READY) ---------- */

function c1904_gk_dispatch( $order_id ) {
	global $wpdb;
	$o = c1904_co_get( $order_id );
	if ( ! $o || 'OK' !== $o->status || 'READY' !== $o->stage || ! c1904_co_is_delivery( $o ) ) {
		return new WP_Error( 'c1904_gk', 'Mark the order Ready first. Only delivery orders can call a rider.' );
	}
	if ( '' !== (string) ( $o->gk_ref ?? '' ) ) {
		return new WP_Error( 'c1904_gk', 'A Gokada rider was already called for this order (' . $o->gk_ref . ').' );
	}
	if ( empty( $o->gk_lat ) || empty( $o->gk_lng ) ) {
		return new WP_Error( 'c1904_gk', 'This order has no map pin. Use "My own rider" instead.' );
	}
	$ref   = c1904_cafe_receipt_no( $o );
	$tries = (int) ( $o->gk_tries ?? 0 ) + 1; // A new external reference per attempt, so a re-call after a cancelled ride is not a duplicate.
	$body  = c1904_gk_body(
		array( 'address' => $o->delivery_address, 'lat' => $o->gk_lat, 'lng' => $o->gk_lng, 'name' => $o->customer_name, 'phone' => $o->phone ),
		'1904-' . $ref . ( $tries > 1 ? '-' . $tries : '' ),
		'1904 Cafe order ' . $ref . '. Hot food, keep upright.'
	);
	$j = c1904_gk_request( 'POST', '/orders/confirm', $body );
	if ( is_wp_error( $j ) ) {
		$wpdb->update( c1904_table( 'cafe_orders' ), array( 'gk_error' => mb_substr( $j->get_error_message(), 0, 250 ) ), array( 'id' => (int) $o->id ) );
		return $j; // 422 duplicate_order = already placed; staff see Gokada's own message.
	}
	$row = c1904_gk_row_from_order( $j['data'] ?? array() );
	$row['collector'] = 'DISPATCH'; // Stage stays READY until Gokada says the rider has the food.
	$row['gk_tries']  = $tries;
	$row['gk_flags']  = '';
	$row['gk_error']  = '';
	$row['gk_synced'] = c1904_now();
	$wpdb->update( c1904_table( 'cafe_orders' ), $row, array( 'id' => (int) $o->id ) );
	c1904_gk_mail( c1904_cafe_get_order( (int) $o->id ), 'dispatched' );
	return c1904_cafe_get_order( (int) $o->id );
}

/** Maps a Gokada order object (confirm response or webhook data) to our columns. */
function c1904_gk_row_from_order( array $d ) {
	$row = array();
	if ( ! empty( $d['reference'] ) ) {
		$row['gk_ref'] = sanitize_text_field( (string) $d['reference'] );
	}
	if ( ! empty( $d['state'] ) ) {
		$row['gk_state'] = sanitize_text_field( (string) $d['state'] );
	}
	$wp = array();
	foreach ( (array) ( $d['order_units'][0]['order_unit_waypoints'] ?? array() ) as $w ) {
		$k = 'pickup' === ( $w['type'] ?? '' ) ? 'pick' : 'drop';
		foreach ( array( $w['id'] ?? null, $w['waypoint']['id'] ?? null ) as $wid ) {
			if ( is_numeric( $wid ) ) {
				$wp[ (string) (int) $wid ] = $k;
			}
		}
		if ( isset( $w['otp'] ) ) {
			$row[ 'gk_otp_' . $k ] = sanitize_text_field( (string) $w['otp'] );
		}
		if ( ! empty( $w['tracking_link'] ) ) {
			$row[ 'gk_track_' . $k ] = esc_url_raw( (string) $w['tracking_link'] );
		}
	}
	if ( $wp ) {
		$row['gk_wp'] = mb_substr( wp_json_encode( $wp ), 0, 255 );
	}
	foreach ( (array) ( $d['order_quote'] ?? array() ) as $q ) {
		if ( 'customer_payable' === ( $q['tag'] ?? '' ) ) {
			$row['gk_cost'] = (int) ceil( (float) $q['amount'] );
		}
	}
	if ( ! empty( $d['order_finance']['payable_amount'] ) && empty( $row['gk_cost'] ) ) {
		$row['gk_cost'] = (int) ceil( (float) $d['order_finance']['payable_amount'] );
	}
	if ( ! empty( $d['assigned_driver'] ) ) {
		$a = $d['assigned_driver'];
		$row['gk_rider'] = wp_json_encode( array( 'name' => sanitize_text_field( (string) ( $a['name'] ?? '' ) ), 'phone' => sanitize_text_field( (string) ( $a['phone'] ?? '' ) ), 'rating' => sanitize_text_field( (string) ( $a['rating'] ?? '' ) ) ) );
	}
	return $row;
}

/* ---------- Cancel (allowed until the rider has picked up) ---------- */

function c1904_gk_cancel( $order_id ) {
	global $wpdb;
	$o = c1904_co_get( $order_id );
	if ( ! $o || '' === (string) ( $o->gk_ref ?? '' ) ) {
		return true; // Nothing was booked with Gokada.
	}
	$j = c1904_gk_request( 'POST', '/orders/' . rawurlencode( (string) $o->gk_ref ) . '/cancel' );
	if ( is_wp_error( $j ) ) {
		$d = $j->get_error_data();
		if ( 'invalid_operation' === ( $d['gk_error'] ?? '' ) && false !== stripos( $j->get_error_message(), 'already cancelled' ) ) {
			return true;
		}
		return $j; // After pickup the fare is non-refundable and cancel is refused: staff must see this.
	}
	$wpdb->update( c1904_table( 'cafe_orders' ), array( 'gk_state' => 'cancelled' ), array( 'id' => (int) $o->id ) );
	return true;
}

/** Cancels only the ride, keeps the cafe order, and frees it so staff can call again or use their own rider. */
function c1904_gk_cancel_ride( $order_id ) {
	$o = c1904_co_get( $order_id );
	if ( ! $o || '' === (string) ( $o->gk_ref ?? '' ) ) {
		return new WP_Error( 'c1904_gk', 'No Gokada ride is booked on this order.' );
	}
	$r = c1904_gk_cancel( $order_id );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	c1904_gk_release( $o, 'Ride ' . $o->gk_ref . ' cancelled by staff.' );
	return 'Ride ' . $o->gk_ref . ' cancelled. You can call a new rider or use your own.';
}

/** Clears the booking off an order (after a cancel) so the board offers Call Gokada rider again. */
function c1904_gk_release( $o, $note ) {
	global $wpdb;
	$wpdb->update(
		c1904_table( 'cafe_orders' ),
		array( 'gk_ref' => '', 'gk_state' => '', 'gk_otp_pick' => '', 'gk_otp_drop' => '', 'gk_track_pick' => '', 'gk_track_drop' => '', 'gk_rider' => '', 'gk_wp' => '', 'gk_flags' => '', 'gk_error' => mb_substr( $note, 0, 250 ) ),
		array( 'id' => (int) $o->id )
	);
}

/* ---------- Webhook: POST /wp-json/c1904/v1/gokada-webhook ---------- */

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'c1904/v1',
			'/gokada-webhook',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => 'c1904_gk_webhook',
			)
		);
	}
);

function c1904_gk_webhook( WP_REST_Request $r ) {
	$key = c1904_gk_webhook_key();
	if ( '' === $key || ! hash_equals( $key, (string) $r->get_header( 'X-Webhook-Key' ) ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 401 );
	}
	$e = json_decode( $r->get_body(), true );
	if ( ! is_array( $e ) ) {
		return new WP_REST_Response( array( 'ok' => true ), 200 ); // Nothing to act on; 200 so Gokada stops retrying.
	}
	$out = c1904_gk_event( $e, ! empty( $e['simulated'] ) && c1904_gk_sandbox() ? 'simulated' : 'gokada' );
	return new WP_REST_Response( array( 'ok' => true ) + $out, 200 );
}

/** Logs one webhook event once (event_hash), finds its cafe order and applies it. */
function c1904_gk_event( array $e, $source ) {
	global $wpdb;
	$ev    = c1904_table( 'gk_events' );
	$hash  = substr( sanitize_text_field( (string) ( $e['event_hash'] ?? '' ) ), 0, 64 );
	$type  = substr( sanitize_text_field( (string) ( $e['event_type'] ?? '' ) ), 0, 60 );
	$rtype = substr( sanitize_text_field( (string) ( $e['resource_type'] ?? '' ) ), 0, 40 );
	$rid   = substr( sanitize_text_field( (string) ( $e['resource_id'] ?? '' ) ), 0, 40 );
	$d     = is_array( $e['data'] ?? null ) ? $e['data'] : array();
	if ( '' === $hash ) {
		$hash = md5( wp_json_encode( $e ) );
	}
	// Find the cafe order: by order reference, or by a waypoint id we stored when the ride was booked.
	$t   = c1904_table( 'cafe_orders' );
	$ref = sanitize_text_field( (string) ( $d['reference'] ?? '' ) );
	$oid = 0;
	if ( 'order_unit_waypoint' !== $rtype && '' !== $ref ) {
		$oid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE gk_ref=%s", $ref ) ); // phpcs:ignore
	}
	if ( ! $oid && 'order_unit_waypoint' === $rtype && is_numeric( $rid ) ) {
		$oid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE gk_ref<>'' AND gk_wp LIKE %s ORDER BY id DESC LIMIT 1", '%"' . (int) $rid . '":%' ) ); // phpcs:ignore
	}
	if ( $oid && '' === $ref ) {
		$ref = (string) $wpdb->get_var( $wpdb->prepare( "SELECT gk_ref FROM $t WHERE id=%d", $oid ) ); // phpcs:ignore
	}
	$state = substr( sanitize_text_field( (string) ( $d['state'] ?? '' ) ), 0, 40 );
	// "The same event may be dispatched multiple times": the hash is the key; repeats only bump a counter.
	$n = $wpdb->query( $wpdb->prepare( "INSERT INTO $ev (event_hash, order_ref, seen_at, event_type, resource_type, resource_id, state, order_id, hits, source, payload) VALUES (%s,%s,%s,%s,%s,%s,%s,%d,1,%s,%s) ON DUPLICATE KEY UPDATE hits = hits + 1", $hash, substr( $ref, 0, 20 ), c1904_now(), $type, $rtype, $rid, $state, $oid, $source, mb_substr( wp_json_encode( $e ), 0, 60000 ) ) ); // phpcs:ignore
	if ( 1 !== (int) $n ) {
		return array( 'dup' => true );
	}
	if ( ! $oid ) {
		c1904_gk_test_touch( $ref, $d );
		return array( 'matched' => false );
	}
	if ( 'order_unit_waypoint' === $rtype ) {
		$map  = json_decode( (string) $wpdb->get_var( $wpdb->prepare( "SELECT gk_wp FROM $t WHERE id=%d", $oid ) ), true ); // phpcs:ignore
		$kind = is_array( $map ) ? ( $map[ (string) (int) $rid ] ?? '' ) : '';
		if ( '' === $kind && ! empty( $d['type'] ) ) {
			$kind = 'pickup' === $d['type'] ? 'pick' : 'drop';
		}
		c1904_gk_waypoint( $oid, $kind, $state );
		c1904_gk_sync_order( $oid ); // Docs: always use the latest details, so fetch the whole order.
	} else {
		c1904_gk_apply( $oid, $d );
	}
	return array( 'matched' => true );
}

/* ---------- The state engine: one place that turns Gokada's view of a ride into cafe steps and emails ---------- */

function c1904_gk_flag( $o, $letter ) {
	return false !== strpos( (string) ( $o->gk_flags ?? '' ), $letter );
}

function c1904_gk_set_flag( $o, $letter ) {
	global $wpdb;
	$f = (string) ( $o->gk_flags ?? '' );
	if ( false === strpos( $f, $letter ) ) {
		$wpdb->update( c1904_table( 'cafe_orders' ), array( 'gk_flags' => $f . $letter ), array( 'id' => (int) $o->id ) );
	}
}

/** A rider reached the cafe (P) or the customer (D). The customer is told once when the rider is at their door. */
function c1904_gk_waypoint( $oid, $kind, $state ) {
	$o = c1904_co_get( $oid );
	if ( ! $o ) {
		return;
	}
	if ( 'arrived' === $state || 'customer-arrived' === $state ) {
		if ( 'pick' === $kind && ! c1904_gk_flag( $o, 'P' ) ) {
			c1904_gk_set_flag( $o, 'P' );
		} elseif ( 'drop' === $kind && ! c1904_gk_flag( $o, 'D' ) ) {
			c1904_gk_set_flag( $o, 'D' );
			c1904_gk_mail( c1904_cafe_get_order( $oid ), 'arrived' );
		}
	}
}

/** Applies a full Gokada order object (from a webhook or a refresh). */
function c1904_gk_apply( $oid, array $d ) {
	global $wpdb;
	$o = c1904_co_get( $oid );
	if ( ! $o || ( ! empty( $d['reference'] ) && $d['reference'] !== $o->gk_ref ) ) {
		return; // An old ride on a released order: ignore it.
	}
	$row              = c1904_gk_row_from_order( $d );
	$row['gk_synced'] = c1904_now();
	$wpdb->update( c1904_table( 'cafe_orders' ), $row, array( 'id' => (int) $oid ) );
	$o     = c1904_co_get( $oid );
	$state = (string) ( $d['state'] ?? $o->gk_state );
	$unit  = (string) ( $d['order_units'][0]['state'] ?? '' );
	$wps   = array();
	foreach ( (array) ( $d['order_units'][0]['order_unit_waypoints'] ?? array() ) as $w ) {
		$wps[ 'pickup' === ( $w['type'] ?? '' ) ? 'pick' : 'drop' ] = (string) ( $w['state'] ?? '' );
	}
	foreach ( $wps as $k => $ws ) {
		c1904_gk_waypoint( $oid, $k, $ws );
	}
	$o     = c1904_co_get( $oid );
	$rider = json_decode( (string) $o->gk_rider, true );
	if ( in_array( $state, array( 'assigned', 'in-progress' ), true ) && ! empty( $rider['name'] ) && ! c1904_gk_flag( $o, 'A' ) ) {
		c1904_gk_set_flag( $o, 'A' );
		c1904_gk_mail( c1904_cafe_get_order( $oid ), 'assigned' );
	}
	$picked = in_array( $unit, array( 'picked-up', 'in-transit', 'at-destination' ), true ) || 'unit-transferred' === ( $wps['pick'] ?? '' );
	if ( $picked && 'READY' === $o->stage ) {
		c1904_co_set_stage( $oid, 'OUT', 0, array( 'rider_name' => 'Gokada · ' . ( $rider['name'] ?? '' ), 'rider_phone' => $rider['phone'] ?? '' ) );
		$o = c1904_co_get( $oid );
	}
	if ( 'successful' === $state && in_array( $o->stage, array( 'READY', 'OUT' ), true ) ) {
		c1904_co_set_stage( $oid, 'COLLECTED', 0, array() ); // Gokada's OTP proved the hand-over; our own code is not asked for.
	} elseif ( in_array( $state, array( 'cancelled', 'suspended' ), true ) && in_array( $o->stage, array( 'READY', 'OUT' ), true ) ) {
		c1904_gk_release( $o, 'Gokada ' . $state . ' ride ' . $o->gk_ref . '. Call a new rider or use your own.' );
		c1904_mail( c1904_notify_emails(), 'Gokada ' . $state . ' a cafe delivery', array( 'Order' => c1904_cafe_receipt_no( $o ), 'Gokada ref' => $o->gk_ref ), 'Gokada reports this ride as ' . $state . '. The food is still at the cafe: open the Orders board and call another rider or use your own.' );
	}
}

/** Pulls the latest copy of a ride from Gokada. */
function c1904_gk_sync_order( $oid ) {
	$o = c1904_co_get( $oid );
	if ( ! $o || '' === (string) ( $o->gk_ref ?? '' ) ) {
		return new WP_Error( 'c1904_gk', 'No Gokada ride on this order.' );
	}
	$j = c1904_gk_request( 'GET', '/orders/' . rawurlencode( (string) $o->gk_ref ) );
	if ( is_wp_error( $j ) ) {
		return $j;
	}
	c1904_gk_apply( $oid, (array) ( $j['data'] ?? array() ) );
	return c1904_co_get( $oid );
}

/* Safety net if a webhook is missed: every 5 minutes, refresh rides still on the road (today only, 10 at most). */
add_filter(
	'cron_schedules',
	function ( $s ) {
		$s['c1904_5min'] = array( 'interval' => 300, 'display' => 'Every 5 minutes (1904)' );
		return $s;
	}
);
add_action(
	'init',
	function () {
		if ( c1904_gk_on() && ! wp_next_scheduled( 'c1904_gk_cron' ) ) {
			wp_schedule_event( time() + 120, 'c1904_5min', 'c1904_gk_cron' );
		}
	},
	20
);
add_action(
	'c1904_gk_cron',
	function () {
		global $wpdb;
		if ( ! c1904_gk_on() ) {
			return;
		}
		$t   = c1904_table( 'cafe_orders' );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE gk_ref<>'' AND gk_state NOT IN ('successful','cancelled','suspended') AND stage IN ('READY','OUT') AND created_at > %s ORDER BY id LIMIT 10", gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS + (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) ) ); // phpcs:ignore
		foreach ( $ids as $id ) {
			c1904_gk_sync_order( (int) $id );
		}
	}
);

/* ---------- Test deliveries (dashboard Test lab): rides not tied to a cafe order ---------- */

function c1904_gk_tests() {
	return array_values( (array) get_site_option( 'c1904_gk_tests', array() ) );
}

function c1904_gk_test_touch( $ref, array $d ) {
	if ( '' === $ref ) {
		return;
	}
	$list = c1904_gk_tests();
	foreach ( $list as $i => $t ) {
		if ( $t['ref'] === $ref ) {
			$row = c1904_gk_row_from_order( $d );
			$list[ $i ] = array_merge( $t, array_filter( array( 'state' => $row['gk_state'] ?? '', 'otp_pick' => $row['gk_otp_pick'] ?? '', 'otp_drop' => $row['gk_otp_drop'] ?? '', 'track' => $row['gk_track_drop'] ?? '', 'rider' => $row['gk_rider'] ?? '', 'cost' => $row['gk_cost'] ?? 0 ) ), array( 'synced' => c1904_now() ) );
			update_site_option( 'c1904_gk_tests', $list );
			return;
		}
	}
}

/* ---------- Distance guard: never quote a drop-off outside the range the cafe set ---------- */

function c1904_gk_km( $lat1, $lng1, $lat2, $lng2 ) {
	$r  = 6371;
	$dl = deg2rad( $lat2 - $lat1 );
	$dg = deg2rad( $lng2 - $lng1 );
	$a  = sin( $dl / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( $dg / 2 ) ** 2;
	return $r * 2 * atan2( sqrt( $a ), sqrt( 1 - $a ) );
}

/** Validates a pin and returns its fee. @return array|WP_Error array( lat, lng, quote, fee ) */
function c1904_gk_quote_for( $lat, $lng, $address, $phone, $email = '' ) {
	$lat = (float) $lat;
	$lng = (float) $lng;
	if ( $lat < 4 || $lat > 14 || $lng < 2.5 || $lng > 15 ) {
		return new WP_Error( 'c1904_gk', 'That pin is outside Nigeria. Move it to your delivery spot.' );
	}
	$p   = c1904_gk_pickup();
	$max = (float) get_site_option( 'c1904_gk_maxkm', 15 );
	if ( $max > 0 && '' !== $p['lat'] && c1904_gk_km( (float) $p['lat'], (float) $p['lng'], $lat, $lng ) > $max ) {
		return new WP_Error( 'c1904_gk', 'That spot is more than ' . (int) $max . ' km from the cafe, which is further than we deliver.' );
	}
	$phone = '' !== c1904_gk_phone( $phone ) ? $phone : $p['phone']; // A price check works before the customer has typed a phone.
	$e     = c1904_gk_estimate( array( 'address' => '' !== trim( $address ) ? $address : 'Delivery pin ' . round( $lat, 5 ) . ', ' . round( $lng, 5 ), 'lat' => $lat, 'lng' => $lng, 'name' => 'Customer', 'phone' => $phone, 'email' => $email ) );
	if ( is_wp_error( $e ) ) {
		return $e;
	}
	return array( 'lat' => round( $lat, 7 ), 'lng' => round( $lng, 7 ), 'quote' => (int) $e['amount'], 'fee' => c1904_gk_customer_fee( $e['amount'] ) );
}

/** Public price check for the checkout map. Rate limited per IP; changes nothing. */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'c1904/v1',
			'/gokada-estimate',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $r ) {
					if ( ! c1904_gk_on() ) {
						return new WP_REST_Response( array( 'ok' => false, 'message' => 'Gokada delivery is not available right now.' ), 200 );
					}
					$ck  = 'c1904_gk_qc_' . md5( round( (float) $r->get_param( 'lat' ), 4 ) . ',' . round( (float) $r->get_param( 'lng' ), 4 ) ); // Same spot, same price for a few minutes: saved addresses must not eat the rate limit.
					$hit = get_transient( $ck );
					if ( is_array( $hit ) ) {
						return new WP_REST_Response( array( 'ok' => true, 'fee' => (int) $hit['fee'] ), 200 );
					}
					$k = 'c1904_gk_rl_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) ); // phpcs:ignore
					$n = (int) get_transient( $k );
					if ( $n >= 30 ) {
						return new WP_REST_Response( array( 'ok' => false, 'message' => 'Too many price checks. Wait a few minutes and try again.' ), 200 );
					}
					set_transient( $k, $n + 1, 10 * MINUTE_IN_SECONDS );
					$q = c1904_gk_quote_for( $r->get_param( 'lat' ), $r->get_param( 'lng' ), sanitize_text_field( (string) $r->get_param( 'address' ) ), (string) $r->get_param( 'phone' ) );
					if ( is_wp_error( $q ) ) {
						return new WP_REST_Response( array( 'ok' => false, 'message' => $q->get_error_message() ), 200 );
					}
					set_transient( $ck, array( 'fee' => (int) $q['fee'] ), 10 * MINUTE_IN_SECONDS );
					return new WP_REST_Response( array( 'ok' => true, 'fee' => $q['fee'] ), 200 ); // The Gokada price itself and markup stay private.
				},
			)
		);
	}
);

/**
 * Called from c1904_co_place for a delivery order. Re-prices on the server (the browser's fee is never trusted).
 * @return array|WP_Error array( fee, cols )
 */
function c1904_gk_place( array $post, $addr, $phone ) {
	if ( ! empty( $post['saved'] ) && is_user_logged_in() && function_exists( 'c1904_dl_saved_pin' ) ) { // A saved address is priced from its stored pin, whatever the browser sent.
		$sp = c1904_dl_saved_pin( get_current_user_id(), sanitize_key( $post['saved'] ) );
		if ( $sp ) {
			$post['gk_lat'] = $sp['lat'];
			$post['gk_lng'] = $sp['lng'];
		}
	}
	if ( empty( $post['gk_lat'] ) || empty( $post['gk_lng'] ) ) {
		return new WP_Error( 'c1904_co', 'Drop the pin on the map where we should deliver, so the rider can find you.' );
	}
	$q = c1904_gk_quote_for( $post['gk_lat'], $post['gk_lng'], $addr, $phone );
	if ( is_wp_error( $q ) ) {
		return new WP_Error( 'c1904_co', $q->get_error_message() );
	}
	return array( 'fee' => $q['fee'], 'cols' => array( 'gk_lat' => $q['lat'], 'gk_lng' => $q['lng'], 'gk_quote' => $q['quote'] ) );
}

/* ---------- Customer emails (own copy, so cafe-online.php's mail table stays untouched) ---------- */

function c1904_gk_mail( $o, $kind ) {
	$u = get_userdata( (int) $o->customer_id );
	if ( ! $u || ! is_email( $u->user_email ) ) {
		return;
	}
	$rows = array( 'Order' => c1904_cafe_receipt_no( $o ), 'Delivery order ref' => $o->gk_ref );
	if ( ! empty( $o->gk_otp_drop ) ) {
		$rows['Your delivery code'] = $o->gk_otp_drop . ' (tell the rider this code when your food is in your hands)';
	}
	if ( ! empty( $o->gk_track_drop ) ) {
		$rows['Track your rider'] = $o->gk_track_drop;
	}
	$rider = json_decode( (string) ( $o->gk_rider ?? '' ), true );
	if ( 'arrived' === $kind ) {
		unset( $rows['Track your rider'] );
		c1904_mail( array( $u->user_email ), 'Your 1904 Cafe rider is outside', $rows, 'Your Gokada rider has arrived with your order, ' . c1904_first_name( $u ) . '. Meet them, check your food, then give them your delivery code.' );
		return;
	}
	if ( 'assigned' === $kind ) {
		if ( ! empty( $rider['name'] ) ) {
			$rows['Your rider'] = trim( $rider['name'] . ( ! empty( $rider['phone'] ) ? ' · ' . $rider['phone'] : '' ) . ( ! empty( $rider['rating'] ) ? ' · rated ' . $rider['rating'] : '' ) );
		}
		c1904_mail( array( $u->user_email ), 'A rider is on the way to collect your 1904 Cafe order', $rows, 'Good news, ' . c1904_first_name( $u ) . '. A Gokada rider has been assigned to your order and is heading to the cafe to collect it.' );
		return;
	}
	c1904_mail( array( $u->user_email ), 'Your 1904 Cafe order is with Gokada', $rows, 'Your order is packed and a Gokada rider has been called. Use the link below to follow the ride.' );
}

/* ---------- Pieces printed inside cafe-online.php's screens ---------- */

/** Customer: shown on the order status card instead of the 4-digit code. */
function c1904_gk_status_block( $o ) {
	if ( '' === (string) ( $o->gk_ref ?? '' ) ) {
		if ( ! empty( $o->gk_lat ) && c1904_co_is_delivery( $o ) && ! in_array( $o->stage, array( 'COLLECTED', 'CANCELLED' ), true ) ) {
			echo '<div class="gk-card gk-card--wait"><span class="gk-logo" aria-hidden="true">G</span><span><b>Delivered by Gokada</b><small>A rider is booked the moment your food is packed. Your delivery code appears here.</small></span></div>'; // phpcs:ignore
		}
		return;
	}
	$rider = json_decode( (string) ( $o->gk_rider ?? '' ), true );
	$done  = 'COLLECTED' === $o->stage;
	$at    = c1904_gk_flag( $o, 'D' ) && ! $done;
	echo '<div class="gk-card' . ( $at ? ' is-here' : '' ) . '">'; // phpcs:ignore
	echo '<div class="gk-card__top"><span class="gk-logo" aria-hidden="true">G</span><span><b>' . ( $done ? 'Delivered by Gokada' : ( $at ? 'Your rider is here' : ( ! empty( $rider['name'] ) ? 'Your rider is on the way' : 'Finding your rider' ) ) ) . '</b><small>Gokada order ' . esc_html( $o->gk_ref ) . '</small></span></div>'; // phpcs:ignore
	if ( ! empty( $o->gk_otp_drop ) && ! $done ) {
		echo '<div class="co-code"><small>Delivery code</small><b>' . esc_html( $o->gk_otp_drop ) . '</b><span>Give this code to the rider only when your food is in your hands.</span></div>'; // phpcs:ignore
	}
	if ( ! empty( $rider['name'] ) ) {
		echo '<p class="gk-rider"><span class="gk-rider__av" aria-hidden="true">' . esc_html( mb_strtoupper( mb_substr( $rider['name'], 0, 1 ) ) ) . '</span><span><b>' . esc_html( $rider['name'] ) . '</b><small>' . ( ! empty( $rider['rating'] ) ? '★ ' . esc_html( $rider['rating'] ) . ' · ' : '' ) . 'Gokada rider</small></span>' . ( ! empty( $rider['phone'] ) && ! $done ? '<a class="cx-btn cx-btn--sm" href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $rider['phone'] ) ) . '">Call</a>' : '' ) . '</p>'; // phpcs:ignore
	}
	if ( ! empty( $o->gk_track_drop ) && ! $done ) {
		echo '<a class="cx-btn cx-btn--block" href="' . esc_url( $o->gk_track_drop ) . '" target="_blank" rel="noopener">Track your rider live</a>'; // phpcs:ignore
	}
	echo '</div>'; // phpcs:ignore
}

/** Staff board: the call button (READY delivery orders) or the live Gokada line. */
function c1904_gk_board_block( $o ) {
	if ( ! c1904_gk_on() || ! c1904_co_is_delivery( $o ) || empty( $o->gk_lat ) ) {
		return;
	}
	$id = (int) $o->id;
	if ( '' === (string) ( $o->gk_ref ?? '' ) ) {
		if ( in_array( $o->stage, array( 'NEW', 'PREPARING' ), true ) ) {
			echo '<p class="gk-line"><span class="gk-logo" aria-hidden="true">G</span><span>Gokada delivery · customer paid <b>' . esc_html( c1904_naira( $o->delivery_fee ) ) . '</b>. Call the rider once it is packed.</span></p>'; // phpcs:ignore
		} elseif ( 'READY' === $o->stage ) {
			echo '<form method="post" data-busy class="gk-call">' . c1904_s_nonce( 'cafe_online_gk_call' ) . '<input type="hidden" name="order_id" value="' . $id . '"><button class="cx-btn"><span class="gk-logo" aria-hidden="true">G</span>Call Gokada rider</button><small>' . ( ! empty( $o->gk_error ) ? esc_html( $o->gk_error ) : 'Books a rider and pays from the Gokada wallet.' ) . '</small></form>'; // phpcs:ignore
		}
		return;
	}
	$rider = json_decode( (string) ( $o->gk_rider ?? '' ), true );
	$here  = c1904_gk_flag( $o, 'P' ) && 'READY' === $o->stage;
	echo '<div class="gk-line gk-line--ride' . ( $here ? ' is-here' : '' ) . '"><span class="gk-logo" aria-hidden="true">G</span><span>'; // phpcs:ignore
	echo '<b>' . esc_html( $o->gk_ref ) . '</b> ' . c1904_gk_badge( $o->gk_state ?: 'confirmed' ); // phpcs:ignore
	echo $here ? ' <b class="gk-here">Rider is at the cafe</b>' : ''; // phpcs:ignore
	echo '<br>' . ( ! empty( $rider['name'] ) ? 'Rider ' . esc_html( $rider['name'] ) . ( ! empty( $rider['phone'] ) ? ' · <a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $rider['phone'] ) ) . '">' . esc_html( $rider['phone'] ) . '</a>' : '' ) : 'Waiting for Gokada to assign a rider' ); // phpcs:ignore
	if ( ! empty( $o->gk_otp_pick ) && 'READY' === $o->stage ) {
		echo '<br>Pickup code for the rider: <b class="gk-otp">' . esc_html( $o->gk_otp_pick ) . '</b>'; // phpcs:ignore
	}
	echo '</span></div><div class="gk-acts">'; // phpcs:ignore
	echo '<form method="post" data-busy>' . c1904_s_nonce( 'cafe_online_gk_refresh' ) . '<input type="hidden" name="order_id" value="' . $id . '"><button class="cx-btn cx-btn--sm cx-btn--ghost">Refresh</button></form>'; // phpcs:ignore
	if ( ! empty( $o->gk_track_pick ) ) {
		echo '<a class="cx-btn cx-btn--sm cx-btn--ghost" href="' . esc_url( $o->gk_track_pick ) . '" target="_blank" rel="noopener">Track</a>'; // phpcs:ignore
	}
	if ( 'READY' === $o->stage && current_user_can( 'c1904_manage' ) ) {
		echo '<form method="post" data-busy data-confirm="Cancel the Gokada ride only? The cafe order stays open and you can call a new rider." data-confirm-title="Cancel ride" data-confirm-ok="Cancel ride" data-tone="danger">' . c1904_s_nonce( 'cafe_online_gk_cancel' ) . '<input type="hidden" name="order_id" value="' . $id . '"><button class="cx-btn cx-btn--sm cx-btn--ghost">Cancel ride</button></form>'; // phpcs:ignore
	}
	if ( current_user_can( 'manage_network_options' ) ) {
		echo '<a class="cx-btn cx-btn--sm cx-btn--ghost" href="' . esc_url( c1904_gk_dash_link( 'order', array( 'ref' => $o->gk_ref ) ) ) . '">Details</a>'; // phpcs:ignore
	}
	echo '</div>'; // phpcs:ignore
}

/** A coloured pill for a Gokada state. */
function c1904_gk_badge( $state ) {
	$tone = array( 'confirmed' => 'wait', 'estimated' => 'wait', 'assigned' => 'go', 'in-progress' => 'go', 'successful' => 'ok', 'cancelled' => 'bad', 'suspended' => 'bad' )[ $state ] ?? 'wait';
	return '<em class="gk-badge is-' . $tone . '">' . esc_html( str_replace( '-', ' ', $state ) ) . '</em>';
}

function c1904_gk_dash_link( $sec = '', array $args = array() ) {
	return c1904_staff_link( 'cafe_pay', array_merge( array( 'view' => 'gokada' ), $sec ? array( 'sec' => $sec ) : array(), $args ) );
}

/** Staff actions (all named cafe_online_gk_*, routed here from cafe-online.php). */
function c1904_gk_staff( $action, array $post, $me ) {
	$orders = c1904_staff_link( 'cafe_orders' );
	$id     = (int) ( $post['order_id'] ?? 0 );
	$back   = ! empty( $post['back'] ) ? esc_url_raw( (string) $post['back'] ) : $orders;
	if ( 0 !== strpos( $back, home_url() ) ) {
		$back = $orders;
	}
	if ( 'cafe_online_gk_call' === $action ) {
		$r = c1904_gk_dispatch( $id );
		c1904_redirect_with( $orders, is_wp_error( $r ) ? $r->get_error_message() : 'Gokada rider booked (' . $r->gk_ref . '). Give the rider pickup code ' . ( $r->gk_otp_pick ?: '(see order)' ) . '. The customer has been emailed.', is_wp_error( $r ) );
	}
	if ( 'cafe_online_gk_refresh' === $action ) {
		$r = c1904_gk_sync_order( $id );
		c1904_redirect_with( $back, is_wp_error( $r ) ? $r->get_error_message() : 'Updated from Gokada: ' . ( $r->gk_state ?: 'no change' ) . '.', is_wp_error( $r ) );
	}
	if ( 'cafe_online_gk_cancel' === $action ) {
		if ( ! current_user_can( 'c1904_manage' ) ) {
			c1904_redirect_with( $back, 'Only a manager can cancel a Gokada ride.', true );
		}
		$r = c1904_gk_cancel_ride( $id );
		c1904_redirect_with( $back, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
	}
	if ( function_exists( 'c1904_gk_dash_handle' ) && current_user_can( 'manage_network_options' ) ) {
		c1904_gk_dash_handle( $action, $post, $me ); // Dashboard actions (cafe-gokada-dash.php).
	}
	c1904_redirect_with( $orders, 'Unknown Gokada action.', true );
}

/* ---------- Checkout: map pin block (Leaflet 1.9.4 from unpkg with integrity hashes, tiles from OpenStreetMap) ---------- */

function c1904_gk_checkout_block() {
	if ( ! c1904_gk_on() ) {
		return;
	}
	$p   = c1904_gk_pickup();
	$u   = C1904_URL . 'assets/';
	$ver = C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/cafe-gokada.js' );
	?>
	<div class="gk-pin" data-gk data-gk-lat="<?php echo esc_attr( $p['lat'] ); ?>" data-gk-lng="<?php echo esc_attr( $p['lng'] ); ?>" data-gk-endpoint="<?php echo esc_url( rest_url( 'c1904/v1/gokada-estimate' ) ); ?>" >
		<p class="gk-pin__head"><b>Pin your delivery spot</b><small>A Gokada rider uses this pin to find you.</small></p>
		<button type="button" class="ui-btn ui-btn--sm ui-btn--ghost" data-gk-locate>Use my location</button>
		<div class="gk-map" data-gk-map aria-label="Delivery map. Tap to place the pin."></div>
		<input type="hidden" name="gk_lat" data-gk-lat-in><input type="hidden" name="gk_lng" data-gk-lng-in>
		<p class="gk-pin__fee" data-gk-msg>Tap the map, or use your location, to see the delivery price.</p>
	</div>
	<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
	<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
	<script src="<?php echo esc_url( $u . 'cafe-gokada.js?v=' . $ver ); ?>"></script>
	<script>window.C1904GK={on:true,fee:0};</script>
	<?php
}

/* ---------- Settings box (super admin; the key is write-only) ---------- */

function c1904_gk_settings_form() {
	$key = c1904_gk_key();
	$wh  = c1904_gk_webhook_key();
	$p   = c1904_gk_pickup();
	?>
	<form method="post" class="cx-gwform gk-settings" data-busy autocomplete="off">
		<?php echo c1904_s_nonce( 'cafe_gokada_save' ); // phpcs:ignore ?>
		<div class="cx-gw">
			<label class="cx-gw__head"><input type="checkbox" name="gk_on" value="1" <?php checked( (bool) get_site_option( 'c1904_gk_on', 0 ) ); ?>><span class="cx-gw__mark">G</span><span class="cx-gw__name">Gokada delivery<small><?php echo c1904_gk_sandbox() ? 'SANDBOX mode: nothing is charged' : 'LIVE mode: real riders, real money'; ?></small></span><em class="cafe-state<?php echo c1904_gk_on() ? ' is-on' : ''; ?>"><?php echo c1904_gk_on() ? 'On' : 'Off'; ?></em></label>
			<div class="cx-gw__body">
				<label class="ui-field"><span>API key</span><input type="password" name="gk_key" autocomplete="new-password" placeholder="<?php echo $key ? esc_attr( 'Saved (ends ' . substr( $key, -4 ) . '). Leave blank to keep.' ) : 'Paste your Gokada api-key'; ?>"></label>
				<label class="ui-field"><span>Gokada address <small>sandbox is pre-set; paste the live one when Gokada gives it</small></span><input type="url" name="gk_base" value="<?php echo esc_attr( (string) get_site_option( 'c1904_gk_base', '' ) ); ?>" placeholder="https://developer-sandbox.gokada.ng/api/v1/developer"></label>
				<label class="ui-field"><span>Food category ID <small>from Gokada's category list</small></span><input type="number" name="gk_cat" min="1" value="<?php echo esc_attr( c1904_gk_category() ?: '' ); ?>"></label>
				<label class="ui-field"><span>Cafe pickup address</span><input type="text" name="gk_addr" maxlength="200" value="<?php echo esc_attr( $p['address'] ); ?>"></label>
				<label class="ui-field"><span>Pickup latitude</span><input type="text" name="gk_lat" inputmode="decimal" value="<?php echo esc_attr( $p['lat'] ); ?>" placeholder="6.6..."></label>
				<label class="ui-field"><span>Pickup longitude</span><input type="text" name="gk_lng" inputmode="decimal" value="<?php echo esc_attr( $p['lng'] ); ?>" placeholder="3.3..."></label>
				<label class="ui-field"><span>Cafe phone riders can call</span><input type="tel" name="gk_phone" value="<?php echo esc_attr( $p['phone'] ); ?>" placeholder="08012345678"></label>
				<label class="ui-field"><span>Markup on top of Gokada's price <small>Naira, 0 for none</small></span><input type="number" name="gk_markup" min="0" step="50" value="<?php echo esc_attr( (int) get_site_option( 'c1904_gk_markup', 0 ) ); ?>"></label>
				<label class="ui-field"><span>Furthest delivery <small>km from the cafe</small></span><input type="number" name="gk_maxkm" min="1" max="60" value="<?php echo esc_attr( (int) get_site_option( 'c1904_gk_maxkm', 15 ) ); ?>"></label>
				<label class="ui-field"><span>Warn when the wallet is below <small>Naira</small></span><input type="number" name="gk_low" min="0" step="500" value="<?php echo esc_attr( (int) get_site_option( 'c1904_gk_low', 5000 ) ); ?>"></label>
				<label class="ui-field"><span>Webhook key <small>the X-Webhook-Key from Gokada</small></span><input type="password" name="gk_whkey" autocomplete="new-password" placeholder="<?php echo $wh ? 'Saved. Leave blank to keep.' : 'Paste the webhook key'; ?>"></label>
				<?php if ( $key ) : ?><label class="ui-check"><input type="checkbox" name="gk_clear" value="1"><span>Remove the saved Gokada keys</span></label><?php endif; ?>
				<p class="cx-hook"><span>Webhook URL</span><code><?php echo esc_html( c1904_app_url( '/wp-json/c1904/v1/gokada-webhook' ) ); ?></code></p>
				<p class="ui-fine" style="margin:0!important">Customers pay Gokada's price plus your markup, rounded up to the next ₦50. Gokada charges your Gokada wallet when staff tap Call Gokada rider.</p>
			</div>
		</div>
		<button class="cx-btn cx-btn--block" type="submit">Save Gokada settings</button>
	</form>
	<?php
}

function c1904_gk_save( array $post ) {
	if ( ! empty( $post['gk_clear'] ) ) {
		delete_site_option( 'c1904_gk_key' );
		delete_site_option( 'c1904_gk_whkey' );
		update_site_option( 'c1904_gk_on', 0 );
		return 'Gokada keys removed and Gokada switched off.';
	}
	$k = trim( (string) ( $post['gk_key'] ?? '' ) );
	if ( '' !== $k ) {
		update_site_option( 'c1904_gk_key', sanitize_text_field( $k ) );
	}
	$w = trim( (string) ( $post['gk_whkey'] ?? '' ) );
	if ( '' !== $w ) {
		update_site_option( 'c1904_gk_whkey', sanitize_text_field( $w ) );
	}
	update_site_option( 'c1904_gk_base', esc_url_raw( trim( (string) ( $post['gk_base'] ?? '' ) ) ) );
	update_site_option( 'c1904_gk_cat', max( 0, (int) ( $post['gk_cat'] ?? 0 ) ) );
	update_site_option( 'c1904_gk_pick_addr', sanitize_text_field( mb_substr( (string) ( $post['gk_addr'] ?? '' ), 0, 200 ) ) );
	update_site_option( 'c1904_gk_pick_lat', preg_replace( '/[^0-9.\-]/', '', (string) ( $post['gk_lat'] ?? '' ) ) );
	update_site_option( 'c1904_gk_pick_lng', preg_replace( '/[^0-9.\-]/', '', (string) ( $post['gk_lng'] ?? '' ) ) );
	update_site_option( 'c1904_gk_pick_phone', preg_replace( '/[^0-9+ ]/', '', (string) ( $post['gk_phone'] ?? '' ) ) );
	update_site_option( 'c1904_gk_markup', max( 0, (int) ( $post['gk_markup'] ?? 0 ) ) );
	update_site_option( 'c1904_gk_maxkm', max( 1, min( 60, (int) ( $post['gk_maxkm'] ?? 15 ) ) ) );
	update_site_option( 'c1904_gk_low', max( 0, (int) ( $post['gk_low'] ?? 5000 ) ) );
	delete_site_transient( 'c1904_gk_wallet' );
	$p     = c1904_gk_pickup();
	$ready = '' !== c1904_gk_key() && c1904_gk_category() && '' !== $p['lat'] && '' !== $p['lng'] && '' !== c1904_gk_phone( $p['phone'] ) && '' !== $p['address'];
	update_site_option( 'c1904_gk_on', ! empty( $post['gk_on'] ) && $ready ? 1 : 0 );
	if ( ! empty( $post['gk_on'] ) && ! $ready ) {
		return 'Saved, but Gokada stays OFF until the key, category ID, pickup address, coordinates and phone are all filled in.';
	}
	return 'Gokada settings saved.';
}

/* Styles for the order card, board and checkout (file time busts the cache). */
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( function_exists( 'c1904_is_shell_site' ) && c1904_is_shell_site() ) {
			wp_enqueue_style( 'c1904-gk', C1904_URL . 'assets/cafe-gokada.css', array(), C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/cafe-gokada.css' ) );
		}
	},
	103
);

require_once __DIR__ . '/cafe-gokada-dash.php';
require_once __DIR__ . '/money-calendar.php';
require_once __DIR__ . '/expense-extras.php';
require_once __DIR__ . '/cafe-pwa.php';
require_once __DIR__ . '/cafe-delivery.php';
require_once __DIR__ . '/expense-review.php';
require_once __DIR__ . '/cafe-flow.php';
require_once __DIR__ . '/requisitions.php';
require_once __DIR__ . '/finance-channels.php';
require_once __DIR__ . '/chowdeck.php';
require_once __DIR__ . '/chowdeck-sales.php';
require_once __DIR__ . '/settings-hub.php';
require_once __DIR__ . '/takeout-fee.php';
require_once __DIR__ . '/modules.php';

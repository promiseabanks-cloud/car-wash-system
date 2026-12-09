<?php
/**
 * 1904 Cafe: Gokada Business API delivery (DRAFT, not deployed, not yet required from anywhere).
 *
 * Self-contained: client, settings, estimate, dispatch, cancel, webhook, own schema.
 * Nothing here runs a request until the manager saves an api-key and switches Gokada on.
 * Hook points into cafe-online.php are listed in the plan (patch list), not applied here.
 *
 * Docs: https://habiltts6m.apidog.io/ (sandbox base https://developer-sandbox.gokada.ng/api/v1/developer).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const C1904_GK_DB = 1;

/* ---------- Schema: columns on cafe_orders + a small event table for webhook dedupe ---------- */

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
		$add = function ( $col, $def ) use ( $wpdb, $orders ) {
			if ( ! $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM $orders LIKE %s", $col ) ) ) { // phpcs:ignore
				$wpdb->query( "ALTER TABLE $orders ADD COLUMN $col $def" ); // phpcs:ignore
			}
		};
		$add( 'gk_lat', 'decimal(10,7) NULL' );
		$add( 'gk_lng', 'decimal(10,7) NULL' );
		$add( 'gk_quote', 'int(11) NOT NULL DEFAULT 0' );          // What Gokada said it would cost at checkout (Naira).
		$add( 'gk_ref', "varchar(20) NOT NULL DEFAULT ''" );       // ABCD-1234, shown to the customer.
		$add( 'gk_state', "varchar(30) NOT NULL DEFAULT ''" );
		$add( 'gk_cost', 'int(11) NOT NULL DEFAULT 0' );           // What Gokada actually charged the cafe wallet.
		$add( 'gk_otp_pick', "varchar(10) NOT NULL DEFAULT ''" );
		$add( 'gk_otp_drop', "varchar(10) NOT NULL DEFAULT ''" );
		$add( 'gk_track_pick', "varchar(255) NOT NULL DEFAULT ''" );
		$add( 'gk_track_drop', "varchar(255) NOT NULL DEFAULT ''" );
		$add( 'gk_rider', "varchar(255) NOT NULL DEFAULT ''" );    // JSON: name, phone, rating.
		$add( 'gk_error', "varchar(255) NOT NULL DEFAULT ''" );
		$wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . c1904_table( 'gk_events' ) . ' (event_hash varchar(64) NOT NULL, order_ref varchar(20) NOT NULL DEFAULT \'\', seen_at datetime NOT NULL, PRIMARY KEY (event_hash)) ' . $wpdb->get_charset_collate() ); // phpcs:ignore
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
	$res = wp_remote_request( c1904_gk_base() . $path, $args );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'c1904_gk', 'Could not reach Gokada. ' . $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$j    = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 200 && $code < 300 && is_array( $j ) ) {
		return $j;
	}
	$msg = is_array( $j ) && ! empty( $j['message'] ) ? (string) $j['message'] : 'Gokada answered HTTP ' . $code . '.';
	$err = is_array( $j ) && ! empty( $j['error'] ) ? (string) $j['error'] : 'http_' . $code;
	return new WP_Error( 'c1904_gk', $msg, array( 'gk_error' => $err, 'status' => $code, 'hash' => $j['hash'] ?? '' ) );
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
	if ( ! c1904_gk_on() || '' === c1904_gk_pickup()['lat'] || ! c1904_gk_category() ) {
		return new WP_Error( 'c1904_gk', 'Gokada delivery is not available right now.' );
	}
	if ( '' === c1904_gk_phone( $drop['phone'] ) ) {
		return new WP_Error( 'c1904_gk', 'Please enter a valid Nigerian phone number so the rider can call you.' );
	}
	$body = c1904_gk_body( $drop );
	$body['dropoffs'][0]['customer_email'] = $drop['email'] ?? ''; // Estimate wants an email on both ends.
	$j = c1904_gk_request( 'POST', '/orders/estimate', $body );
	if ( is_wp_error( $j ) ) {
		return $j;
	}
	foreach ( (array) ( $j['data']['order_quote'] ?? array() ) as $q ) {
		if ( 'customer_payable' === ( $q['tag'] ?? '' ) ) {
			return array( 'amount' => (int) ceil( (float) $q['amount'] ), 'request_id' => (string) ( $q['request_id'] ?? '' ) );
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
	if ( '' !== $o->gk_ref ) {
		return new WP_Error( 'c1904_gk', 'A Gokada rider was already called for this order (' . $o->gk_ref . ').' );
	}
	if ( null === $o->gk_lat || null === $o->gk_lng ) {
		return new WP_Error( 'c1904_gk', 'This order has no map pin. Use "My own rider" instead.' );
	}
	$ref  = c1904_cafe_receipt_no( $o );
	$body = c1904_gk_body(
		array( 'address' => $o->delivery_address, 'lat' => $o->gk_lat, 'lng' => $o->gk_lng, 'name' => $o->customer_name, 'phone' => $o->phone ),
		'1904-' . $ref,
		'1904 Cafe order ' . $ref . '. Food, handle with care.'
	);
	$j = c1904_gk_request( 'POST', '/orders/confirm', $body );
	if ( is_wp_error( $j ) ) {
		$wpdb->update( c1904_table( 'cafe_orders' ), array( 'gk_error' => mb_substr( $j->get_error_message(), 0, 250 ) ), array( 'id' => (int) $o->id ) );
		return $j; // 422 duplicate_order = already placed; staff see Gokada's own message.
	}
	$row = c1904_gk_row_from_order( $j['data'] ?? array() );
	$row['collector'] = 'DISPATCH'; // Stage stays READY; staff move it to OUT when the rider collects.
	$wpdb->update( c1904_table( 'cafe_orders' ), $row, array( 'id' => (int) $o->id ) );
	c1904_co_mail_customer( c1904_cafe_get_order( (int) $o->id ), 'gokada' );
	return c1904_cafe_get_order( (int) $o->id );
}

/** Maps a Gokada order object (confirm response or webhook data) to our columns. */
function c1904_gk_row_from_order( array $d ) {
	$row = array( 'gk_ref' => sanitize_text_field( (string) ( $d['reference'] ?? '' ) ), 'gk_state' => sanitize_text_field( (string) ( $d['state'] ?? '' ) ) );
	foreach ( (array) ( $d['order_units'][0]['order_unit_waypoints'] ?? array() ) as $w ) {
		$k = 'pickup' === ( $w['type'] ?? '' ) ? 'pick' : 'drop';
		if ( isset( $w['otp'] ) ) {
			$row[ 'gk_otp_' . $k ] = sanitize_text_field( (string) $w['otp'] );
		}
		if ( ! empty( $w['tracking_link'] ) ) {
			$row[ 'gk_track_' . $k ] = esc_url_raw( (string) $w['tracking_link'] );
		}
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
	if ( ! $o || '' === $o->gk_ref ) {
		return true; // Nothing was booked with Gokada.
	}
	$j = c1904_gk_request( 'POST', '/orders/' . rawurlencode( $o->gk_ref ) . '/cancel' );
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
	global $wpdb;
	$key = c1904_gk_webhook_key();
	if ( '' === $key || ! hash_equals( $key, (string) $r->get_header( 'X-Webhook-Key' ) ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 401 );
	}
	$e    = json_decode( $r->get_body(), true );
	$hash = sanitize_text_field( (string) ( $e['event_hash'] ?? '' ) );
	$d    = is_array( $e['data'] ?? null ) ? $e['data'] : array();
	$ref  = sanitize_text_field( (string) ( $d['reference'] ?? '' ) );
	if ( '' === $hash || '' === $ref ) {
		return new WP_REST_Response( array( 'ok' => true ), 200 ); // Nothing to act on; 200 so Gokada stops retrying.
	}
	// Dedupe: the primary key makes a repeat insert fail, so each event is handled once.
	$new = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO ' . c1904_table( 'gk_events' ) . ' (event_hash, order_ref, seen_at) VALUES (%s,%s,%s)', $hash, $ref, c1904_now() ) ); // phpcs:ignore
	if ( ! $new ) {
		return new WP_REST_Response( array( 'ok' => true, 'dup' => true ), 200 );
	}
	$o = $wpdb->get_row( $wpdb->prepare( 'SELECT id FROM ' . c1904_table( 'cafe_orders' ) . ' WHERE gk_ref=%s', $ref ) ); // phpcs:ignore
	if ( ! $o ) {
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}
	$wpdb->update( c1904_table( 'cafe_orders' ), c1904_gk_row_from_order( $d ), array( 'id' => (int) $o->id ) );
	$state = (string) ( $d['state'] ?? '' );
	$cur   = c1904_co_get( (int) $o->id );
	// Docs: "always use the latest event"; states we act on: assigned (rider known), successful (delivered), cancelled.
	if ( 'assigned' === $state ) {
		c1904_co_mail_customer( c1904_cafe_get_order( (int) $o->id ), 'gokada_assigned' );
	} elseif ( 'successful' === $state && $cur && 'COLLECTED' !== $cur->stage ) {
		c1904_co_set_stage( (int) $o->id, 'COLLECTED', 0, array( 'by_customer' => true, 'rider_name' => '' ) );
	} elseif ( 'cancelled' === $state ) {
		c1904_mail( c1904_notify_emails(), 'Gokada cancelled a delivery', array( 'Order' => c1904_cafe_receipt_no( $cur ), 'Gokada ref' => $ref ), 'Gokada reports this delivery as cancelled. Open the order and call another rider or use your own.' );
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

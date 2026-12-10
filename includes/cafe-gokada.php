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
	$body['dropoffs'][0]['customer_email'] = is_email( $drop['email'] ?? '' ) ? $drop['email'] : c1904_gk_pickup()['email']; // Estimate wants an email on both ends.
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
	if ( '' !== (string) ( $o->gk_ref ?? '' ) ) {
		return new WP_Error( 'c1904_gk', 'A Gokada rider was already called for this order (' . $o->gk_ref . ').' );
	}
	if ( empty( $o->gk_lat ) || empty( $o->gk_lng ) ) {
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
	c1904_gk_mail( c1904_cafe_get_order( (int) $o->id ), 'dispatched' );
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
		c1904_gk_mail( c1904_cafe_get_order( (int) $o->id ), 'assigned' );
	} elseif ( 'successful' === $state && $cur && 'COLLECTED' !== $cur->stage ) {
		c1904_co_set_stage( (int) $o->id, 'COLLECTED', 0, array( 'by_customer' => true, 'rider_name' => '' ) );
	} elseif ( 'cancelled' === $state ) {
		c1904_mail( c1904_notify_emails(), 'Gokada cancelled a delivery', array( 'Order' => c1904_cafe_receipt_no( $cur ), 'Gokada ref' => $ref ), 'Gokada reports this delivery as cancelled. Open the order and call another rider or use your own.' );
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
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
		return;
	}
	$rider = json_decode( (string) ( $o->gk_rider ?? '' ), true );
	echo '<div class="gk-card"><small>Delivery by Gokada · ref ' . esc_html( $o->gk_ref ) . '</small>'; // phpcs:ignore
	if ( ! empty( $o->gk_otp_drop ) && 'COLLECTED' !== $o->stage ) {
		echo '<div class="co-code"><small>Delivery code</small><b>' . esc_html( $o->gk_otp_drop ) . '</b><span>Give this code to the rider when your food is in your hands. Not before.</span></div>'; // phpcs:ignore
	}
	if ( ! empty( $rider['name'] ) ) {
		echo '<p class="co-now"><b>Your rider: ' . esc_html( $rider['name'] ) . '</b>' . ( ! empty( $rider['phone'] ) ? ' · <a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $rider['phone'] ) ) . '">' . esc_html( $rider['phone'] ) . '</a>' : '' ) . ( ! empty( $rider['rating'] ) ? ' · rated ' . esc_html( $rider['rating'] ) : '' ) . '</p>'; // phpcs:ignore
	}
	if ( ! empty( $o->gk_track_drop ) && 'COLLECTED' !== $o->stage ) {
		echo '<a class="ui-btn ui-btn--sm" href="' . esc_url( $o->gk_track_drop ) . '" target="_blank" rel="noopener">Track your rider</a>'; // phpcs:ignore
	}
	echo '</div>'; // phpcs:ignore
}

/** Staff board: the call button (READY delivery orders) or the live Gokada line. */
function c1904_gk_board_block( $o ) {
	if ( ! c1904_gk_on() || ! c1904_co_is_delivery( $o ) ) {
		return;
	}
	if ( '' === (string) ( $o->gk_ref ?? '' ) ) {
		if ( 'READY' !== $o->stage || empty( $o->gk_lat ) ) {
			if ( in_array( $o->stage, array( 'NEW', 'PREPARING' ), true ) && ! empty( $o->gk_lat ) ) {
				echo '<p class="gk-line">Gokada will be called when you mark it ready. Customer paid ' . esc_html( c1904_naira( $o->delivery_fee ) ) . ' delivery.</p>'; // phpcs:ignore
			}
			return;
		}
		echo '<form method="post" data-busy class="gk-call">' . c1904_s_nonce( 'cafe_online_gk_call' ) . '<input type="hidden" name="order_id" value="' . (int) $o->id . '"><button class="ui-btn ui-btn--sm">Call Gokada rider</button><small>' . ( ! empty( $o->gk_error ) ? esc_html( $o->gk_error ) : 'Books a rider from your Gokada wallet.' ) . '</small></form>'; // phpcs:ignore
		return;
	}
	$rider = json_decode( (string) ( $o->gk_rider ?? '' ), true );
	echo '<p class="gk-line"><b>Gokada ' . esc_html( $o->gk_ref ) . '</b> · ' . esc_html( $o->gk_state ?: 'confirmed' ) . ( ! empty( $rider['name'] ) ? ' · rider ' . esc_html( $rider['name'] . ' ' . ( $rider['phone'] ?? '' ) ) : '' ) . ( ! empty( $o->gk_otp_pick ) ? ' · pickup code <b>' . esc_html( $o->gk_otp_pick ) . '</b>' : '' ) . ( ! empty( $o->gk_track_pick ) ? ' · <a href="' . esc_url( $o->gk_track_pick ) . '" target="_blank" rel="noopener">track</a>' : '' ) . '</p>'; // phpcs:ignore
}

/** Staff action from the board. */
function c1904_gk_staff( $action, array $post, $me ) {
	$orders = c1904_staff_link( 'cafe_orders' );
	$r      = c1904_gk_dispatch( (int) ( $post['order_id'] ?? 0 ) );
	c1904_redirect_with( $orders, is_wp_error( $r ) ? $r->get_error_message() : 'Gokada rider called. Pickup code ' . ( $r->gk_otp_pick ?: '(see order)' ) . '. The customer has been emailed.', is_wp_error( $r ) );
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
	<form method="post" class="cx-gwform" data-busy autocomplete="off" style="margin-top:18px">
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
			wp_enqueue_style( 'c1904-gk', C1904_URL . 'assets/cafe-gokada.css', array( 'c1904-co' ), C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/cafe-gokada.css' ) );
		}
	},
	103
);

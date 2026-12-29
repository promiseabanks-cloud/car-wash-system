<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * 1904 Cafe online ordering (0.18.0): customers order from the app, pay by wallet or Paystack card,
 * and collect at the cafe. Staff run the order on the Orders board: New, Preparing, Ready, Collected.
 *
 * Rules (Promise, 2026-12-07/08): pay ONLY by wallet or Paystack card, never cash/POS/transfer online.
 * Pickup only for now (no delivery). Each item has a preparation time; the app tells the customer
 * "ready in about N minutes" and staff can push it later. Items with no price cannot be ordered.
 *
 * Data: the existing cafe_orders table gains source (COUNTER|ONLINE), stage, eta_at, phone, pay_ref,
 * ready_at, done_at; cafe_items gains prep_minutes. A card order waits as status PENDING (never counted
 * in sales) until Paystack confirms it, then becomes OK and stage NEW. Wallet orders start as OK/NEW.
 */

const C1904_CO_DB = '5';

/* ---------- Schema (own migration, so it never fights db.php) ---------- */

add_action(
	'init',
	function () {
		if ( C1904_CO_DB === get_site_option( 'c1904_cafe_online_db' ) ) {
			return;
		}
		global $wpdb;
		$items  = c1904_table( 'cafe_items' );
		$orders = c1904_table( 'cafe_orders' );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders ) ) ) { // phpcs:ignore
			return; // Core tables are created by c1904_install(); try again next request.
		}
		$add = function ( $table, $col, $def ) use ( $wpdb ) {
			if ( ! $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM $table LIKE %s", $col ) ) ) { // phpcs:ignore
				$wpdb->query( "ALTER TABLE $table ADD COLUMN $col $def" ); // phpcs:ignore
			}
		};
		$add( $items, 'prep_minutes', 'int(11) NOT NULL DEFAULT 0' );
		$add( $orders, 'source', "varchar(8) NOT NULL DEFAULT 'COUNTER'" );
		$add( $orders, 'stage', "varchar(12) NOT NULL DEFAULT ''" );
		$add( $orders, 'eta_at', 'datetime NULL' );
		$add( $orders, 'phone', "varchar(30) NOT NULL DEFAULT ''" );
		$add( $orders, 'pay_ref', "varchar(60) NOT NULL DEFAULT ''" );
		$add( $orders, 'ready_at', 'datetime NULL' );
		$add( $orders, 'done_at', 'datetime NULL' );
		$add( $orders, 'staff_note', "varchar(255) NOT NULL DEFAULT ''" );
		$add( $orders, 'collector', "varchar(10) NOT NULL DEFAULT 'SELF'" );
		$add( $orders, 'collector_name', "varchar(80) NOT NULL DEFAULT ''" );
		$add( $orders, 'collector_phone', "varchar(30) NOT NULL DEFAULT ''" );
		$add( $orders, 'fulfil', "varchar(10) NOT NULL DEFAULT 'PICKUP'" );
		$add( $orders, 'delivery_zone', "varchar(80) NOT NULL DEFAULT ''" );
		$add( $orders, 'delivery_fee', 'int(11) NOT NULL DEFAULT 0' );
		$add( $orders, 'delivery_mins', 'int(11) NOT NULL DEFAULT 0' );
		$add( $orders, 'delivery_address', "varchar(255) NOT NULL DEFAULT ''" );
		$add( $orders, 'handover_code', "varchar(6) NOT NULL DEFAULT ''" );
		$add( $orders, 'received_at', 'datetime NULL' );
		update_site_option( 'c1904_cafe_online_db', C1904_CO_DB );
	},
	6
);

/* ---------- Settings and small helpers ---------- */

/** Is the cafe taking online orders right now? Managers switch this on the Orders board (default OFF). */
function c1904_co_on() {
	return (bool) get_site_option( 'c1904_cafe_online', 0 );
}

/** Everything is made to order: 30 minutes at most (Promise, 2026-12-08). */
function c1904_co_default_prep() {
	return max( 1, (int) get_site_option( 'c1904_cafe_prep', 30 ) );
}

/** Items kept ready on the shelf (pastries) are stored as prep_minutes = -1. */
function c1904_co_ready_now( $it ) {
	return (int) ( $it->prep_minutes ?? 0 ) < 0;
}

/** Minutes to make an item: 5 for ready-now items (just bagging), its own time, or the 30 minute default. */
function c1904_co_item_prep( $it ) {
	if ( c1904_co_ready_now( $it ) ) {
		return 5;
	}
	return (int) ( $it->prep_minutes ?? 0 ) > 0 ? (int) $it->prep_minutes : c1904_co_default_prep();
}

function c1904_co_is_delivery( $o ) {
	return $o && 'DELIVERY' === ( $o->fulfil ?? '' );
}

function c1904_co_stages( $o = null ) {
	if ( c1904_co_is_delivery( $o ) ) {
		return array(
			'NEW'       => 'Received',
			'PREPARING' => 'Preparing',
			'READY'     => 'Ready for the rider',
			'OUT'       => 'On the way',
			'COLLECTED' => 'Delivered',
		);
	}
	return array(
		'NEW'       => 'Received',
		'PREPARING' => 'Preparing',
		'READY'     => 'Ready to collect',
		'COLLECTED' => 'Collected',
	);
}

/** Delivery areas and fees, from the Orders board. One per line: Area | fee | extra minutes (optional). */
function c1904_co_zones() {
	$out = array();
	foreach ( preg_split( '/\r?\n/', (string) get_site_option( 'c1904_cafe_zones', '' ) ) as $i => $line ) {
		$p = array_map( 'trim', explode( '|', $line ) );
		if ( '' === $p[0] || ! isset( $p[1] ) || (int) preg_replace( '/\D/', '', $p[1] ) < 0 || '' === preg_replace( '/\D/', '', $p[1] ) ) {
			continue;
		}
		$out[ 'z' . ( $i + 1 ) ] = array( 'id' => 'z' . ( $i + 1 ), 'name' => mb_substr( $p[0], 0, 60 ), 'fee' => (int) preg_replace( '/\D/', '', $p[1] ), 'mins' => isset( $p[2] ) && '' !== preg_replace( '/\D/', '', $p[2] ) ? min( 120, (int) preg_replace( '/\D/', '', $p[2] ) ) : 25 );
	}
	return $out;
}

/** Delivery is offered only when a manager has switched it on and added at least one area. */
function c1904_co_delivery_on() {
	return ( function_exists( 'c1904_gk_on' ) && c1904_gk_on() ) || ( (bool) get_site_option( 'c1904_cafe_delivery', 0 ) && (bool) c1904_co_zones() ); // Gokada prices by distance, so no area list is needed.
}

/** When a delivery should arrive, as a MySQL time. */
function c1904_co_arrival( $o ) {
	return gmdate( 'Y-m-d H:i:s', c1904_co_ts( $o->eta_at ) + 60 * (int) ( $o->delivery_mins ?? 0 ) );
}
function c1904_co_stage_label( $o ) {
	if ( 'VOID' === $o->status ) {
		return 'Cancelled';
	}
	if ( 'PENDING' === $o->status ) {
		return 'Awaiting payment';
	}
	return c1904_co_stages( $o )[ $o->stage ] ?? '';
}

function c1904_co_ts( $mysql ) {
	return $mysql ? strtotime( $mysql . ' UTC' ) : 0;
}

function c1904_co_after( $minutes ) {
	return gmdate( 'Y-m-d H:i:s', c1904_co_ts( c1904_now() ) + (int) $minutes * 60 );
}

/** Orders being made right now (adds a little waiting time for the next one). */
function c1904_co_queue() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . c1904_table( 'cafe_orders' ) . " WHERE source = 'ONLINE' AND status = 'OK' AND stage IN ('NEW','PREPARING')" ); // phpcs:ignore
}

/** Extra minutes the queue adds: 3 per waiting order, at most 20. */
function c1904_co_wait() {
	return min( 20, 3 * c1904_co_queue() );
}

/** Rounds up to the next 5 minutes so the promise sounds human. */
function c1904_co_round( $m ) {
	return (int) ( 5 * ceil( max( 1, $m ) / 5 ) );
}

/** Minutes left until the ready time (0 when it is due). */
function c1904_co_left( $o ) {
	$eta = c1904_co_ts( $o->eta_at ?? '' );
	return $eta ? max( 0, (int) ceil( ( $eta - c1904_co_ts( c1904_now() ) ) / 60 ) ) : 0;
}

function c1904_co_get( $id ) {
	$o = c1904_cafe_get_order( (int) $id );
	return ( $o && 'ONLINE' === ( $o->source ?? '' ) ) ? $o : null;
}

function c1904_co_my_orders( $uid, $limit = 30 ) {
	global $wpdb;
	if ( ! $uid ) {
		return array();
	}
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'cafe_orders' ) . " WHERE source = 'ONLINE' AND customer_id = %d ORDER BY id DESC LIMIT %d", $uid, $limit ) ); // phpcs:ignore
}

/** Orders a customer is still waiting on (shown as a banner on the cafe home). */
function c1904_co_active_for( $uid ) {
	return array_values( array_filter( c1904_co_my_orders( $uid, 10 ), fn( $o ) => 'OK' === $o->status && in_array( $o->stage, array( 'NEW', 'PREPARING', 'READY', 'OUT' ), true ) ) );
}

/* ---------- Placing an order ---------- */

/**
 * Checks a cart { itemId: qty } against the live menu. Prices and names always come from the server.
 *
 * @return array|WP_Error { lines, total, count, prep }
 */
function c1904_co_cart( $raw ) {
	$cart = json_decode( (string) $raw, true );
	if ( ! is_array( $cart ) || ! $cart ) {
		return new WP_Error( 'c1904_co', 'Add something from the menu first.' );
	}
	$lines = array();
	$total = 0;
	$count = 0;
	$prep  = 0;
	foreach ( $cart as $id => $qty ) {
		$qty = max( 0, min( 20, (int) $qty ) );
		if ( ! $qty ) {
			continue;
		}
		$it = c1904_cafe_item( (int) $id );
		if ( ! $it || ! (int) $it->active ) {
			return new WP_Error( 'c1904_co', 'An item in your basket is no longer on the menu. Please check your basket.' );
		}
		if ( (int) $it->price < 1 ) {
			return new WP_Error( 'c1904_co', $it->name . ' is not on sale yet (price coming soon).' );
		}
		if ( (int) $it->sold_out ) {
			return new WP_Error( 'c1904_co', $it->name . ' is sold out right now. Please remove it.' );
		}
		if ( function_exists( 'c1904_ps_blocks' ) && '' !== ( $ps = c1904_ps_blocks( $it, $qty ) ) ) { // Pastry stock for the day (chowdeck.php).
			return new WP_Error( 'c1904_co', $ps );
		}
		$line    = (int) $it->price * $qty;
		$lines[] = array( 'id' => (int) $it->id, 'name' => $it->name, 'price' => (int) $it->price, 'qty' => $qty, 'line' => $line );
		$total  += $line;
		$count  += $qty;
		$prep    = max( $prep, c1904_co_item_prep( $it ) );
	}
	if ( ! $lines ) {
		return new WP_Error( 'c1904_co', 'Add something from the menu first.' );
	}
	return compact( 'lines', 'total', 'count', 'prep' );
}

/**
 * Places an online order for a signed-in customer.
 *
 * @return int|WP_Error order id. For card orders the caller then sends the customer to c1904_co_pay_url().
 */
function c1904_co_place( $uid, array $post ) {
	global $wpdb;
	$t = c1904_table( 'cafe_orders' );
	if ( ! c1904_co_on() ) {
		return new WP_Error( 'c1904_co', 'The cafe is not taking online orders right now. You can still order at the counter.' );
	}
	$key = substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $post['order_key'] ?? '' ) ), 0, 40 );
	if ( '' === $key ) {
		$key = wp_generate_password( 24, false );
	}
	$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE order_key = %s AND customer_id = %d", $key, $uid ) ); // phpcs:ignore
	if ( $dup ) {
		return (int) $dup; // A double tap or refresh: the same order.
	}
	$cart = c1904_co_cart( $post['cart'] ?? '' );
	if ( is_wp_error( $cart ) ) {
		return $cart;
	}
	$method = strtoupper( sanitize_key( $post['pay'] ?? '' ) );
	if ( ! in_array( $method, array( 'WALLET', 'CARD' ), true ) ) {
		return new WP_Error( 'c1904_co', 'Choose how you want to pay: wallet or card.' );
	}
	if ( 'CARD' === $method && ! c1904_card_enabled() ) {
		return new WP_Error( 'c1904_co', 'Card payment is not available yet. Please pay from your wallet.' );
	}
	$u     = get_userdata( $uid );
	$name  = trim( sanitize_text_field( $post['name'] ?? '' ) );
	$phone = preg_replace( '/[^0-9+ ]/', '', (string) ( $post['phone'] ?? '' ) );
	if ( '' === $name ) {
		$name = $u->display_name;
	}
	if ( strlen( preg_replace( '/\D/', '', $phone ) ) < 7 ) {
		return new WP_Error( 'c1904_co', 'Add a phone number so the cafe can reach you about your order.' );
	}
	update_user_meta( $uid, 'c1904_phone', $phone );
	$who    = 'DISPATCH' === strtoupper( sanitize_key( $post['collector'] ?? '' ) ) ? 'DISPATCH' : 'SELF';
	$rname  = trim( sanitize_text_field( mb_substr( (string) ( $post['rider_name'] ?? '' ), 0, 80 ) ) );
	$rphone = preg_replace( '/[^0-9+ ]/', '', (string) ( $post['rider_phone'] ?? '' ) );
	if ( 'DISPATCH' === $who && '' === $rname && strlen( preg_replace( '/\D/', '', $rphone ) ) < 7 ) {
		return new WP_Error( 'c1904_co', 'Add the dispatch rider\'s name or phone number so the counter hands your order to the right person.' );
	}
	if ( 'SELF' === $who ) {
		$rname  = '';
		$rphone = '';
	}
	// Pickup, or delivery to one of the areas the cafe serves. The fee comes from the area list, never from the browser.
	$fulfil = 'PICKUP';
	$zone   = array( 'name' => '', 'fee' => 0, 'mins' => 0 );
	$gk     = array();
	$addr   = '';
	if ( 'DELIVERY' === strtoupper( sanitize_key( $post['fulfil'] ?? '' ) ) ) {
		if ( ! c1904_co_delivery_on() ) {
			return new WP_Error( 'c1904_co', 'Delivery is not available right now. You can pick your order up at the cafe.' );
		}
		$zs = c1904_co_zones();
		if ( function_exists( 'c1904_gk_on' ) && c1904_gk_on() ) { // Gokada: priced by the pinned address, not an area (cafe-delivery.php).
			$zs           = array( 'gk' => array( 'id' => 'gk', 'name' => 'Gokada rider', 'fee' => 0, 'mins' => 35 ) );
			$post['zone'] = 'gk';
		}
		$zid = sanitize_key( $post['zone'] ?? '' );
		if ( ! isset( $zs[ $zid ] ) ) {
			return new WP_Error( 'c1904_co', 'Choose your delivery area so we can work out the delivery fee.' );
		}
		$addr = trim( sanitize_text_field( mb_substr( (string) ( $post['address'] ?? '' ), 0, 240 ) ) );
		if ( mb_strlen( $addr ) < 8 ) {
			return new WP_Error( 'c1904_co', 'Add your full delivery address, with a landmark if you can.' );
		}
		$fulfil = 'DELIVERY';
		$zone   = $zs[ $zid ];
		if ( function_exists( 'c1904_gk_on' ) && c1904_gk_on() ) { // Gokada: the fee is Gokada's live price for the pinned spot (see cafe-gokada.php).
			$gk = c1904_gk_place( $post, $addr, $phone );
			if ( is_wp_error( $gk ) ) {
				return $gk;
			}
			$zone['fee'] = $gk['fee'];
		}
		$who    = 'SELF';
		$rname  = '';
		$rphone = '';
	}

	$mins  = min( 30, c1904_co_round( $cart['prep'] + c1904_co_wait() ) ); // Never promise more than 30 minutes.
	$order = array(
		'order_key'      => $key,
		'items'          => wp_json_encode( $cart['lines'] ),
		'item_count'     => $cart['count'],
		'amount'         => $cart['total'] + (int) $zone['fee'],
		'payment_method' => $method,
		'customer_id'    => $uid,
		'customer_name'  => $name,
		'wallet_tx_id'   => 0,
		'note'           => sanitize_text_field( $post['note'] ?? '' ),
		'cashier_id'     => 0,
		'cashier_name'   => 'Online',
		'status'         => 'CARD' === $method ? 'PENDING' : 'OK',
		'created_at'     => c1904_now(),
		'source'         => 'ONLINE',
		'stage'          => 'CARD' === $method ? '' : 'NEW',
		'eta_at'         => c1904_co_after( $mins ),
		'phone'          => $phone,
		'collector'      => $who,
		'collector_name' => $rname,
		'collector_phone' => $rphone,
		'fulfil'         => $fulfil,
		'delivery_zone'  => $zone['name'],
		'delivery_fee'   => (int) $zone['fee'],
		'delivery_mins'  => (int) $zone['mins'],
		'delivery_address' => $addr,
		'handover_code'  => ( 'DELIVERY' === $fulfil || 'DISPATCH' === $who ) ? sprintf( '%04d', wp_rand( 0, 9999 ) ) : '',
	);

	if ( ! empty( $gk['cols'] ) ) {
		$order = array_merge( $order, $gk['cols'] );
	}
	if ( 'WALLET' === $method ) {
		if ( c1904_wallet_balance( $uid ) < $order['amount'] ) {
			return new WP_Error( 'c1904_co', 'Your wallet balance is too low for this order. Top up, or pay by card.' );
		}
		$tx = c1904_wallet_apply( $uid, -$order['amount'], 'CHARGE', 'CAFE-' . strtoupper( wp_generate_password( 10, false ) ), '1904 Cafe online order · ' . $cart['count'] . ( 1 === $cart['count'] ? ' item' : ' items' ) );
		if ( is_wp_error( $tx ) ) {
			return $tx;
		}
		$order['wallet_tx_id'] = $tx;
	}
	if ( ! $wpdb->insert( $t, $order ) ) {
		$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE order_key = %s AND customer_id = %d", $key, $uid ) ); // phpcs:ignore
		if ( 'WALLET' === $method ) {
			c1904_wallet_apply( $uid, $order['amount'], 'REFUND', 'CAFEFAIL-' . $order['wallet_tx_id'], 'Refund: cafe order not saved' );
		}
		return $dup ? (int) $dup : new WP_Error( 'c1904_db', 'Could not save your order. Nothing was charged. Please try again.' );
	}
	$id = (int) $wpdb->insert_id;
	if ( 'DELIVERY' === $fulfil && ( ! empty( $post['save_addr'] ) || ! c1904_addr_list( $uid ) ) ) {
		c1904_addr_add( $uid, array( 'label' => 'Delivery address', 'area' => 'Gokada rider' === $zone['name'] ? '' : $zone['name'], 'address' => $addr, 'lat' => $post['gk_lat'] ?? '', 'lng' => $post['gk_lng'] ?? '' ) );
	}
	if ( 'WALLET' === $method ) {
		c1904_co_announce( c1904_cafe_get_order( $id ) );
	}
	return $id;
}

/** A card order nobody paid within 20 minutes is released (a late Paystack payment still revives it, see c1904_co_settle). */
function c1904_co_expire_unpaid() {
	global $wpdb;
	if ( get_site_transient( 'c1904_co_exp' ) ) {
		return;
	}
	set_site_transient( 'c1904_co_exp', 1, 60 );
	$t = c1904_table( 'cafe_orders' );
	$old = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE source = 'ONLINE' AND status = 'PENDING' AND created_at < %s", gmdate( 'Y-m-d H:i:s', strtotime( c1904_now() ) - 1200 ) ) ); // phpcs:ignore
	foreach ( $old as $oid ) {
		$n = $wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'VOID', stage = 'CANCELLED', void_reason = 'Not paid' WHERE id = %d AND status = 'PENDING'", (int) $oid ) ); // phpcs:ignore
		if ( $n ) {
			c1904_co_mail_customer( c1904_cafe_get_order( (int) $oid ), 'expired' );
		}
	}
}

/** Starts the card gateway for a waiting card order. @return string|WP_Error checkout URL */
function c1904_co_pay_url( $o ) {
	global $wpdb;
	if ( ! $o || 'PENDING' !== $o->status || 'CARD' !== $o->payment_method ) {
		return new WP_Error( 'c1904_co', 'This order does not need a payment.' );
	}
	$u = get_userdata( (int) $o->customer_id );
	if ( ! $u ) {
		return new WP_Error( 'c1904_co', 'Account not found.' );
	}
	$ref = c1904_card_ref( 'CF' . (int) $o->id . '-' . strtoupper( wp_generate_password( 10, false ) ) );
	$url = c1904_card_checkout( $ref, $u->user_email, (int) $o->amount, c1904_app_link( 'track', array( 'id' => (int) $o->id ) ), array( 'c1904_user' => (int) $o->customer_id, 'c1904_cafe_order' => (int) $o->id ), $u->display_name );
	if ( is_wp_error( $url ) ) {
		return $url;
	}
	$wpdb->update( c1904_table( 'cafe_orders' ), array( 'pay_ref' => $ref ), array( 'id' => (int) $o->id ) );
	return $url;
}

/** Confirms a card order with Paystack. Safe to call repeatedly (callback page and webhook both do). */
function c1904_co_settle( $reference ) {
	global $wpdb;
	$t = c1904_table( 'cafe_orders' );
	$o = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE pay_ref = %s", $reference ) ); // phpcs:ignore
	if ( ! $o ) {
		return new WP_Error( 'c1904_unknown', 'Unknown payment reference.' );
	}
	$late = ( 'VOID' === $o->status && 'Not paid' === $o->void_reason ); // Released after 20 minutes, but the customer did pay.
	if ( 'PENDING' !== $o->status && ! $late ) {
		return true; // Already confirmed (or cancelled).
	}
	$data = c1904_card_verify( $reference );
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	if ( 'success' !== ( $data['status'] ?? '' ) ) {
		return new WP_Error( 'c1904_unpaid', 'Payment was not completed.' );
	}
	if ( (int) $data['amount'] !== (int) $o->amount * 100 || 'NGN' !== ( $data['currency'] ?? '' ) ) {
		return new WP_Error( 'c1904_mismatch', 'Payment amount does not match. Please contact 1904.' );
	}
	if ( $late ) {
		$wpdb->update( $t, array( 'status' => 'PENDING', 'stage' => '', 'void_reason' => '' ), array( 'id' => (int) $o->id, 'status' => 'VOID' ) );
	}
	$mins = max( 1, (int) ceil( ( c1904_co_ts( $o->eta_at ) - c1904_co_ts( $o->created_at ) ) / 60 ) ); // The same wait that was promised at checkout, counted from payment.
	$n    = $wpdb->update(
		$t,
		array( 'status' => 'OK', 'stage' => 'NEW', 'eta_at' => c1904_co_after( $mins ) ),
		array( 'id' => (int) $o->id, 'status' => 'PENDING' )
	);
	if ( $n ) {
		c1904_co_announce( c1904_cafe_get_order( (int) $o->id ) );
	}
	return true;
}

/* ---------- Staff: moving an order along ---------- */

function c1904_co_set_stage( $id, $stage, $actor, array $extra = array() ) {
	global $wpdb;
	$o = c1904_co_get( $id );
	if ( ! $o || 'OK' !== $o->status ) {
		return new WP_Error( 'c1904_co', 'Order not found.' );
	}
	$order = array( 'NEW' => 0, 'PREPARING' => 1, 'READY' => 2, 'OUT' => 3, 'COLLECTED' => 4 );
	if ( ! isset( $order[ $stage ] ) || $order[ $stage ] <= ( $order[ $o->stage ] ?? 0 ) ) {
		return new WP_Error( 'c1904_co', 'That order is already at or past this step.' );
	}
	if ( 'OUT' === $stage && ! c1904_co_is_delivery( $o ) ) {
		return new WP_Error( 'c1904_co', 'Only delivery orders go out with a rider.' );
	}
	if ( 'COLLECTED' === $stage && ! empty( $o->handover_code ) && '' === (string) ( $o->gk_ref ?? '' ) && empty( $extra['by_customer'] ) ) { // Gokada orders use Gokada's own OTP.
		$given = preg_replace( '/[^0-9]/', '', (string) ( $extra['code'] ?? '' ) );
		if ( empty( $extra['override'] ) || ! current_user_can( 'c1904_manage' ) ) {
			if ( '' === $given ) {
				return new WP_Error( 'c1904_co', 'Type the 4-digit hand-over code the customer gave the rider before you finish this order.' );
			}
			if ( ! hash_equals( (string) $o->handover_code, $given ) ) {
				return new WP_Error( 'c1904_co', 'That code does not match. Do not hand the order over until the rider has the right code.' );
			}
		}
	}
	$row = array( 'stage' => $stage );
	if ( 'OUT' === $stage ) {
		$row['collector']       = 'DISPATCH'; // For a delivery these are the rider the cafe handed it to.
		$row['collector_name']  = sanitize_text_field( mb_substr( (string) ( $extra['rider_name'] ?? '' ), 0, 80 ) );
		$row['collector_phone'] = preg_replace( '/[^0-9+ ]/', '', (string) ( $extra['rider_phone'] ?? '' ) );
	}
	if ( 'READY' === $stage ) {
		$row['ready_at'] = c1904_now();
		$row['eta_at']   = c1904_now();
	}
	if ( 'COLLECTED' === $stage ) {
		$row['done_at'] = c1904_now();
		if ( ! empty( $extra['by_customer'] ) ) {
			$row['received_at'] = c1904_now();
		}
		if ( empty( $o->ready_at ) ) {
			$row['ready_at'] = c1904_now();
		}
	}
	$wpdb->update( c1904_table( 'cafe_orders' ), $row, array( 'id' => (int) $o->id ) );
	$o = c1904_cafe_get_order( (int) $o->id );
	update_option( 'kq19_revision', wp_generate_uuid4(), false ); // Kitchen screens refresh.
	if ( 'PREPARING' === $stage ) {
		c1904_co_mail_customer( $o, 'preparing' );
	} elseif ( 'READY' === $stage ) {
		c1904_co_mail_customer( $o, 'ready' );
	} elseif ( 'OUT' === $stage ) {
		c1904_co_mail_customer( $o, 'out' );
	} elseif ( 'COLLECTED' === $stage ) {
		c1904_co_mail_customer( $o, c1904_co_is_delivery( $o ) ? 'delivered' : 'collected' );
		if ( ! empty( $extra['by_customer'] ) ) {
			c1904_mail( c1904_notify_emails(), 'Customer confirmed order ' . c1904_cafe_receipt_no( $o ), array( 'Order' => c1904_cafe_receipt_no( $o ), 'Customer' => $o->customer_name ), 'The customer tapped Order received in the app.' );
		}
	}
	return $o;
}

/** Moves the promised ready time from now. */
function c1904_co_set_eta( $id, $minutes ) {
	global $wpdb;
	$o = c1904_co_get( $id );
	if ( ! $o || 'OK' !== $o->status || ! in_array( $o->stage, array( 'NEW', 'PREPARING' ), true ) ) {
		return new WP_Error( 'c1904_co', 'The ready time can only change while the order is being made.' );
	}
	$minutes = max( 1, min( 180, (int) $minutes ) );
	$wpdb->update( c1904_table( 'cafe_orders' ), array( 'eta_at' => c1904_co_after( $minutes ) ), array( 'id' => (int) $o->id ) );
	return $minutes;
}

/** Cancels an online order: refunds the wallet, or tells staff to refund the card in Paystack. */
function c1904_co_cancel( $id, $reason, $actor ) {
	global $wpdb;
	$o = c1904_co_get( $id );
	if ( ! $o || 'OK' !== $o->status || in_array( $o->stage, array( 'OUT', 'COLLECTED' ), true ) ) {
		return new WP_Error( 'c1904_co', 'This order cannot be cancelled. It is already out with the rider or done.' );
	}
	if ( function_exists( 'c1904_gk_cancel' ) ) { // Cancel the Gokada booking first; if Gokada refuses (rider has the food) nothing is refunded here.
		$g = c1904_gk_cancel( (int) $o->id );
		if ( is_wp_error( $g ) ) {
			return new WP_Error( 'c1904_co', 'Gokada did not cancel the ride: ' . $g->get_error_message() );
		}
	}
	$r = c1904_cafe_void_order( (int) $o->id, $reason, $actor );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$wpdb->update( c1904_table( 'cafe_orders' ), array( 'stage' => 'CANCELLED' ), array( 'id' => (int) $o->id ) );
	update_option( 'kq19_revision', wp_generate_uuid4(), false ); // Off the kitchen queue.
	c1904_co_mail_customer( c1904_cafe_get_order( (int) $o->id ), 'cancelled' );
	return 'CARD' === $o->payment_method
		? 'Order cancelled. Refund ' . c1904_naira( $o->amount ) . ' to the customer in the ' . c1904_card_label( c1904_ref_gateway( $o->pay_ref ) ) . ' dashboard.'
		: 'Order cancelled and ' . c1904_naira( $o->amount ) . ' went back to the customer\'s wallet.';
}

/* ---------- Emails ---------- */

/** A little delivery scooter that rides along the order tracker. */
function c1904_co_scooter() {
	return '<svg class="ui-i co-scooter" viewBox="0 0 48 32" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="24" r="5"/><circle cx="38" cy="24" r="5"/><path d="M14 24h10l5-12h6l3 12"/><path d="M29 12l-2-5h-5"/><rect x="2" y="9" width="12" height="9" rx="2"/></svg>';
}

/** Who picks the order up, in words. */
function c1904_co_collector_text( $o ) {
	if ( 'DISPATCH' !== ( $o->collector ?? 'SELF' ) ) {
		return 'The customer';
	}
	return trim( 'Dispatch rider' . ( $o->collector_name ? ': ' . $o->collector_name : '' ) . ( $o->collector_phone ? ' · ' . $o->collector_phone : '' ) );
}

function c1904_co_items_text( $o ) {
	return implode( ', ', array_map( fn( $l ) => $l['qty'] . '× ' . $l['name'], c1904_cafe_lines( $o ) ) );
}

/** Tells the kitchen screens (and station alerts) that a paid website order is waiting. Safe to call twice. */
function c1904_co_kitchen_ping( $o ) {
	update_option( 'kq19_revision', wp_generate_uuid4(), false );
	if ( $o && function_exists( 'kb19_schedule' ) ) {
		kb19_schedule( (int) $o->id );
	}
}

/** A paid order arrived: confirm to the customer and alert the cafe. */
function c1904_co_announce( $o ) {
	if ( ! $o ) {
		return;
	}
	c1904_co_kitchen_ping( $o ); // Paid: the kitchen queue gets it straight away.
	c1904_co_mail_customer( $o, 'received' );
	c1904_mail(
		c1904_notify_emails(),
		sprintf( 'New online cafe order %s · %s', c1904_cafe_receipt_no( $o ), c1904_naira( $o->amount ) ),
		array(
			'Order'     => c1904_cafe_receipt_no( $o ),
			'Customer'  => $o->customer_name . ' · ' . $o->phone,
			'Items'     => c1904_co_items_text( $o ),
			'Note'      => $o->note ? $o->note : '—',
			'Paid by'   => 'WALLET' === $o->payment_method ? 'Wallet' : 'Card (' . c1904_card_label( c1904_ref_gateway( $o->pay_ref ) ) . ')',
			'Total'     => c1904_naira( $o->amount ),
			'Ready by'  => mysql2date( 'g:i a', $o->eta_at ),
			'How'       => c1904_co_is_delivery( $o ) ? 'DELIVERY to ' . $o->delivery_address . ' (' . $o->delivery_zone . ', fee ' . c1904_naira( $o->delivery_fee ) . ')' : 'Pickup · collected by ' . c1904_co_collector_text( $o ),
		),
		'A customer ordered ahead from the app. Open the Orders board in the cafe app to start it.'
	);
}

/** Email wording: the manager's own text (Orders board) or the default. {name} {order} {time} are filled in. */
function c1904_co_text( $kind, $default, $o, $u ) {
	$mine = trim( (string) get_site_option( 'c1904_cafe_mail_' . $kind, '' ) );
	$txt  = '' !== $mine ? $mine : $default;
	return strtr( $txt, array( '{name}' => c1904_first_name( $u ), '{order}' => c1904_cafe_receipt_no( $o ), '{time}' => $o->eta_at ? mysql2date( 'g:i a', $o->eta_at ) : '' ) );
}

/** The standard opening line of each customer email (managers can overwrite them on the Orders board). */
function c1904_co_mail_defaults() {
	return array(
		'preparing' => array( 'Kitchen started', 'Good news, {name}. The kitchen has started on your order {order}.' ),
		'collected' => array( 'Order collected', 'Thank you, {name}. Order {order} has been collected. We hope you enjoy it, see you again soon.' ),
		'expired'   => array( 'Order not paid', 'Hello {name}, we did not receive payment for order {order}, so we let it go. Nothing was charged. You can order again any time.' ),
		'received'  => array( 'Order received', 'Thank you, {name}. Your order is paid and the kitchen has it. Show this order number when you collect.' ),
		'ready'     => array( 'Order ready', 'Your order {order} is ready to collect now.' ),
		'out'       => array( 'Picked up by the rider', 'Good news, {name}. Your order {order} has been picked up by the rider and is on its way to you.' ),
		'delivered' => array( 'Delivered', 'Your order {order} has been delivered. Enjoy, {name}, and thank you for choosing 1904 Cafe.' ),
		'cancelled' => array( 'Order cancelled', 'Sorry about that. The money is back in your 1904 wallet.' ),
	);
}

function c1904_co_mail_customer( $o, $kind ) {
	$u = get_userdata( (int) $o->customer_id );
	if ( ! $u || ! is_email( $u->user_email ) ) {
		return;
	}
	$no   = c1904_cafe_receipt_no( $o );
	$del  = c1904_co_is_delivery( $o );
	$rows = array( 'Order' => $no, 'Items' => c1904_co_items_text( $o ) );
	if ( $del ) {
		$rows['Delivery fee'] = c1904_naira( $o->delivery_fee );
	}
	$rows['Total'] = c1904_naira( $o->amount );
	$def  = c1904_co_mail_defaults();
	$send = fn( $subject, $kind2 = null, $default = null ) => c1904_mail( array( $u->user_email ), $subject, $rows, c1904_co_text( $kind2 ?? $kind, $default ?? $def[ $kind ][1], $o, $u ) );
	if ( ! empty( $o->handover_code ) && in_array( $kind, array( 'received', 'ready', 'out' ), true ) ) {
		$rows['Hand-over code'] = $o->handover_code . ( $del ? ' (give it to the rider only when your food is in your hands)' : ' (the rider shows it when collecting)' );
	}
	if ( 'preparing' === $kind ) {
		$rows['Pickup time'] = $del ? 'Arriving around ' . mysql2date( 'g:i a', c1904_co_arrival( $o ) ) : 'Around ' . mysql2date( 'g:i a', $o->eta_at );
		$send( 'The kitchen is cooking your 1904 Cafe order' );
	} elseif ( 'collected' === $kind ) {
		$send( 'Thank you from 1904 Cafe' );
	} elseif ( 'expired' === $kind ) {
		$send( 'Your 1904 Cafe order ' . $no . ' was not paid' );
	} elseif ( 'received' === $kind ) {
		if ( $del ) {
			$rows['Arriving'] = 'Around ' . mysql2date( 'g:i a', c1904_co_arrival( $o ) );
			$rows['Delivering to'] = $o->delivery_address . ' (' . $o->delivery_zone . ')';
			$rows['Good to know'] = 'Your food is made fresh to order, then a rider brings it to you. We will email you when the rider picks it up.';
			$send( 'We have your 1904 Cafe order ' . $no, 'received', 'Thank you, {name}. Your order is paid and the kitchen has it. We will bring it to you.' );
		} else {
			$rows['Pickup time'] = 'Around ' . mysql2date( 'g:i a', $o->eta_at ) . ' (about ' . max( 1, c1904_co_left( $o ) ) . ' minutes from now)';
			$rows['Good to know'] = 'Your food is made fresh to order. We will email you again the moment it is ready.';
			$rows['Collect at']   = c1904_cafe_address();
			$rows['Collected by'] = 'DISPATCH' === ( $o->collector ?? 'SELF' ) ? c1904_co_collector_text( $o ) : 'You';
			$send( 'We have your 1904 Cafe order ' . $no );
		}
	} elseif ( 'ready' === $kind ) {
		if ( $del ) {
			$rows['Next'] = 'Your order is packed and waiting for the rider. We will email you as soon as it leaves.';
			$send( 'Your 1904 Cafe order is ready', 'ready', 'Your order {order} is ready and the rider is coming to collect it.' );
		} else {
			$rows['Collect at'] = c1904_cafe_address();
			$send( 'Your 1904 Cafe order is ready' );
		}
	} elseif ( 'out' === $kind ) {
		$rows['Arriving'] = 'Around ' . mysql2date( 'g:i a', c1904_co_arrival( $o ) );
		$rows['Delivering to'] = $o->delivery_address;
		if ( $o->collector_name || $o->collector_phone ) {
			$rows['Your rider'] = trim( $o->collector_name . ( $o->collector_phone ? ' · ' . $o->collector_phone : '' ) );
		}
		$send( 'Your 1904 Cafe order is on its way' );
	} elseif ( 'delivered' === $kind ) {
		$send( 'Your 1904 Cafe order was delivered' );
	} elseif ( 'cancelled' === $kind ) {
		$rows['Reason'] = $o->void_reason ? $o->void_reason : '—';
		$send( 'Your 1904 Cafe order ' . $no . ' was cancelled', 'cancelled', 'WALLET' === $o->payment_method ? $def['cancelled'][1] : 'Sorry about that. Your card payment will be refunded by 1904. Call us if you do not see it in a few days.' );
	}
}

/* ---------- Form handlers ---------- */

// Customer actions (nonce already checked by customer.php for these action names).
add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_customer_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action = sanitize_key( $_POST['c1904_customer_action'] );
		if ( ! in_array( $action, array( 'cafe_order', 'cafe_pay_again', 'cafe_cancel_mine', 'cafe_received', 'addr_save', 'addr_delete', 'addr_default' ), true ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904_' . $action ) ) {
			return;
		}
		$uid  = get_current_user_id();
		$post = wp_unslash( $_POST );

		if ( 0 === strpos( $action, 'addr_' ) ) {
			c1904_addr_handle( $action, $uid, $post );
		}

		if ( 'cafe_order' === $action ) {
			$id = c1904_co_place( $uid, $post );
			if ( is_wp_error( $id ) ) {
				c1904_flash( $id->get_error_message(), 'error' ); // Back to the checkout, still filled in.
				return;
			}
			c1904_co_after_place( $id );
		}

		$o = c1904_co_get( (int) ( $post['order_id'] ?? 0 ) );
		if ( ! $o || (int) $o->customer_id !== $uid ) {
			c1904_redirect_with( c1904_app_link( 'orders' ), 'Order not found.', true );
		}
		$back = c1904_app_link( 'track', array( 'id' => (int) $o->id ) );
		if ( 'cafe_pay_again' === $action ) {
			$url = c1904_co_pay_url( $o );
			if ( is_wp_error( $url ) ) {
				c1904_redirect_with( $back, $url->get_error_message(), true );
			}
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- Paystack checkout.
			exit;
		}
		if ( 'cafe_received' === $action ) {
			$ok = 'OK' === $o->status && ( 'OUT' === $o->stage || ( 'READY' === $o->stage && ! c1904_co_is_delivery( $o ) ) );
			if ( ! $ok ) {
				c1904_redirect_with( $back, c1904_co_is_delivery( $o ) ? 'You can confirm once the rider has picked it up.' : 'You can confirm once the order is ready.', true );
			}
			$r = c1904_co_set_stage( (int) $o->id, 'COLLECTED', 0, array( 'by_customer' => 1 ) );
			c1904_redirect_with( $back, is_wp_error( $r ) ? $r->get_error_message() : 'Thank you. We have noted that you received your order.', is_wp_error( $r ) );
		}
		// cafe_cancel_mine: while the kitchen has not started, a wallet order can be cancelled; an unpaid card order is simply dropped.
		if ( 'PENDING' === $o->status ) {
			global $wpdb;
			$wpdb->update( c1904_table( 'cafe_orders' ), array( 'status' => 'VOID', 'stage' => 'CANCELLED', 'void_reason' => 'Not paid' ), array( 'id' => (int) $o->id, 'status' => 'PENDING' ) );
			c1904_redirect_with( c1904_app_link( 'orders' ), 'Order dropped. Nothing was charged.' );
		}
		if ( 'OK' === $o->status && 'NEW' === $o->stage && 'WALLET' === $o->payment_method ) {
			$r = c1904_co_cancel( (int) $o->id, 'Cancelled by the customer', 0 );
			c1904_redirect_with( $back, is_wp_error( $r ) ? $r->get_error_message() : 'Order cancelled and your wallet was refunded.', is_wp_error( $r ) );
		}
		c1904_redirect_with( $back, 'The kitchen has started on this order. Please call the cafe to change it.', true );
	},
	11
);

/** Staff actions from the Orders board (called first thing by c1904_cafe_handle). */
function c1904_co_staff_handle( $action, array $post, $me ) {
	$orders = c1904_staff_link( 'cafe_orders' );
	if ( 0 === strpos( $action, 'cafe_online_desk_' ) ) {
		c1904_desk_staff( $action, $post, $me );
	}
	if ( 'cafe_online_toggle' === $action ) {
		if ( ! current_user_can( 'c1904_manage' ) ) {
			c1904_redirect_with( $orders, 'Only a manager can switch online orders on or off.', true );
		}
		$on = ! empty( $post['on'] );
		update_site_option( 'c1904_cafe_online', $on ? 1 : 0 );
		c1904_redirect_with( $orders, $on ? 'Online ordering is ON. Customers can order from the app.' : 'Online ordering is paused. Customers see the menu only.' );
	}
	if ( 'cafe_online_delivery' === $action ) {
		if ( ! current_user_can( 'c1904_manage' ) ) {
			c1904_redirect_with( $orders, 'Only a manager can change delivery.', true );
		}
		update_site_option( 'c1904_cafe_delivery', ! empty( $post['on'] ) ? 1 : 0 );
		update_site_option( 'c1904_cafe_zones', sanitize_textarea_field( mb_substr( (string) ( $post['zones'] ?? '' ), 0, 3000 ) ) );
		$n = count( c1904_co_zones() );
		c1904_redirect_with( $orders, ! empty( $post['on'] ) ? ( $n ? 'Delivery is ON for ' . $n . ' area' . ( 1 === $n ? '' : 's' ) . '.' : 'Delivery stays hidden until you add at least one area with a fee.' ) : 'Delivery is OFF. Customers can only pick up.' );
	}
	if ( 'cafe_online_texts' === $action ) {
		if ( ! current_user_can( 'c1904_manage' ) ) {
			c1904_redirect_with( $orders, 'Only a manager can change the email wording.', true );
		}
		foreach ( array_keys( c1904_co_mail_defaults() ) as $k ) {
			update_site_option( 'c1904_cafe_mail_' . $k, sanitize_textarea_field( mb_substr( (string) ( $post[ 'txt_' . $k ] ?? '' ), 0, 400 ) ) );
		}
		c1904_redirect_with( $orders, 'Email wording saved. Leave a box empty to use the standard text.' );
	}
	$id = (int) ( $post['order_id'] ?? 0 );
	if ( 0 === strpos( $action, 'cafe_online_gk_' ) && function_exists( 'c1904_gk_staff' ) ) {
		c1904_gk_staff( $action, $post, $me ); // Gokada delivery (cafe-gokada.php).
	}
	if ( 'cafe_online_note' === $action ) {
		global $wpdb;
		$wpdb->update( c1904_table( 'cafe_orders' ), array( 'staff_note' => sanitize_text_field( mb_substr( (string) ( $post['staff_note'] ?? '' ), 0, 250 ) ) ), array( 'id' => $id, 'source' => 'ONLINE' ) );
		c1904_redirect_with( $orders, 'Note saved on the order.' );
	}
	if ( 'cafe_online_stage' === $action ) {
		$r = c1904_co_set_stage( $id, strtoupper( sanitize_key( $post['stage'] ?? '' ) ), $me, array( 'rider_name' => $post['rider_name'] ?? '', 'rider_phone' => $post['rider_phone'] ?? '', 'code' => $post['code'] ?? '', 'override' => ! empty( $post['override'] ) ) );
		$msg = array( 'PREPARING' => 'Started. The customer has been emailed.', 'READY' => 'Marked ready. The customer has been emailed.', 'OUT' => 'Rider picked it up. The customer has been emailed.', 'COLLECTED' => 'Done.' );
		c1904_redirect_with( $orders, is_wp_error( $r ) ? $r->get_error_message() : ( ( $msg[ $r->stage ] ?? 'Order updated.' ) . ( 'COLLECTED' === $r->stage && c1904_co_is_delivery( $r ) ? ' Delivered, and the customer has been emailed.' : '' ) ), is_wp_error( $r ) );
	}
	if ( 'cafe_online_eta' === $action ) {
		$r = c1904_co_set_eta( $id, (int) ( $post['minutes'] ?? 0 ) );
		c1904_redirect_with( $orders, is_wp_error( $r ) ? $r->get_error_message() : 'Ready time set to about ' . $r . ' minutes from now.', is_wp_error( $r ) );
	}
	if ( 'cafe_online_cancel' === $action ) {
		$reason = sanitize_text_field( $post['reason'] ?? '' );
		if ( '' === $reason ) {
			c1904_redirect_with( $orders, 'Give a short reason, the customer will see it.', true );
		}
		$r = c1904_co_cancel( $id, $reason, $me );
		c1904_redirect_with( $orders, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
	}
	c1904_redirect_with( $orders, 'Unknown action.', true );
}

/* ---------- Customer screens ---------- */

/** JSON the browser needs to build the basket: only what a customer can already see on the menu. */
function c1904_co_menu_json() {
	$out = array();
	$art = array();
	foreach ( c1904_cafe_menu() as $ci => $m ) {
		$st = function_exists( 'c1904_cat_style' ) ? c1904_cat_style( $m['cat']->name, $ci ) : array( 'kind' => 'cup', 'color' => '#2F5D50' );
		if ( function_exists( 'c1904_food_art' ) && ! isset( $art[ $st['kind'] ] ) ) {
			$art[ $st['kind'] ] = c1904_food_art( $st['kind'] );
		}
		foreach ( $m['items'] as $it ) {
			if ( (int) $it->price < 1 ) {
				continue;
			}
			$out[ (int) $it->id ] = array( 'n' => $it->name, 'p' => (int) $it->price, 'm' => c1904_co_item_prep( $it ), 'r' => c1904_co_ready_now( $it ) ? 1 : 0, 'o' => (int) $it->sold_out, 'k' => $st['kind'], 'c' => $st['color'], 'i' => ! empty( $it->photo_url ) ? esc_url_raw( $it->photo_url ) : '' );
		}
	}
	$zones = array();
	if ( c1904_co_delivery_on() ) {
		foreach ( c1904_co_zones() as $z ) {
			$zones[] = array( 'id' => $z['id'], 'n' => $z['name'], 'f' => $z['fee'], 'm' => $z['mins'] );
		}
	}
	return array( 'items' => $out, 'art' => $art, 'zones' => $zones, 'wait' => c1904_co_wait(), 'on' => c1904_co_on(), 'checkout' => c1904_app_link( 'checkout' ), 'menu' => c1904_app_link( 'menu' ) );
}

function c1904_co_print_data() {
	echo '<script>window.C1904CO=' . wp_json_encode( c1904_co_menu_json() ) . ';</script>'; // phpcs:ignore
}

/** The sticky basket bar at the foot of the menu (the script fills in the totals). */
function c1904_co_dock() {
	echo '<div class="ui-dock co-dock" data-co-dock hidden><span class="ui-dock__sum"><small data-co-count>0 items</small><b data-co-total>₦0</b></span><a class="ui-btn" href="' . esc_url( c1904_app_link( 'checkout' ) ) . '">View basket</a></div>'; // phpcs:ignore
}

function c1904_app_screen_checkout() {
	$uid   = get_current_user_id();
	$u     = wp_get_current_user();
	$guest = ! is_user_logged_in();
	if ( ! c1904_co_on() ) {
		echo c1904_empty( 'cup', 'Online ordering is paused', 'You can still look through the menu and order at the counter.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_app_link( 'menu' ) ) . '">See the menu</a>' ); // phpcs:ignore
		return;
	}
	$bal   = $guest ? 0 : c1904_wallet_balance( $uid );
	$card  = c1904_card_enabled();
	$p     = ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && ! empty( $_POST['c1904_customer_action'] ) ) ? wp_unslash( $_POST ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
	$phone = $p['phone'] ?? ( $guest ? '' : get_user_meta( $uid, 'c1904_phone', true ) );
	$name  = $p['name'] ?? ( $guest ? '' : $u->display_name );
	$pay   = $guest ? 'CARD' : ( $p['pay'] ?? 'WALLET' );
	$saved = $guest ? array() : c1904_addr_list( $uid );
	$pick  = '';
	foreach ( $saved as $a ) {
		if ( ! empty( $a['default'] ) ) {
			$pick = $a['id'];
		}
	}
	$coll  = strtoupper( sanitize_key( $p['collector'] ?? 'SELF' ) );
	$fulfil   = strtoupper( sanitize_key( $p['fulfil'] ?? 'PICKUP' ) );
	$zones    = c1904_co_delivery_on() ? c1904_co_zones() : array();
	$zones_on = (bool) $zones || c1904_co_delivery_on();
	$min_fee  = $zones ? min( array_column( $zones, 'fee' ) ) : 0;
	if ( ! $zones_on ) {
		$fulfil = 'PICKUP';
	}
	c1904_co_print_data();
	?>
	<div class="co-empty" data-co-empty hidden>
		<?php echo c1904_empty( 'cup', 'Your basket is empty', 'Pick something delicious from the menu.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_app_link( 'menu' ) ) . '">Open the menu</a>' ); // phpcs:ignore ?>
	</div>
	<form method="post" class="co-checkout" data-co-form data-busy hidden data-fulfil="<?php echo 'DELIVERY' === $fulfil ? 'delivery' : 'pickup'; ?>">
		<?php echo c1904_nonce( $guest ? 'cafe_order_guest' : 'cafe_order' ); // phpcs:ignore ?>
		<div class="co-hero" aria-hidden="false">
			<span class="co-hero__art" aria-hidden="true"><?php echo c1904_food_art( 'burger' ); // phpcs:ignore ?><?php echo c1904_food_art( 'fries' ); // phpcs:ignore ?><?php echo c1904_food_art( 'sweets' ); // phpcs:ignore ?></span>
			<p class="co-hero__hi">Nearly there<?php echo $guest ? '' : ', ' . esc_html( c1904_first_name( $u ) ); ?>!</p>
			<p class="co-hero__sub">Check your basket, pick how you want it, and we will get cooking.</p>
		</div>
		<input type="hidden" name="cart" value="" data-co-cart>
		<input type="hidden" name="order_key" value="<?php echo esc_attr( wp_generate_password( 20, false ) ); ?>">
		<section class="ui-sec">
			<div class="ui-sec__head"><h3><i class="co-n">1</i>Your basket</h3><a href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>">Add more</a></div>
			<div class="co-notice" data-co-notice hidden></div>
			<div class="co-box co-lines" data-co-lines></div>
			<div class="co-box co-sum">
				<p class="co-sum__row"><?php echo c1904_icon( 'clock' ); // phpcs:ignore ?><span><b data-co-when="pickup"><i data-co-kind>Made to order</i> · ready in about <i data-co-eta>30</i> min</b><b data-co-when="delivery">Arriving in about <i data-co-arrive>50</i> min</b><small>Pastries are ready now. Everything else is made fresh.</small></span></p>
				<p class="co-sum__row" data-co-when="pickup"><?php echo c1904_icon( 'home' ); // phpcs:ignore ?><span><b>Collect at the cafe</b><small><?php echo esc_html( c1904_cafe_address() ); ?></small></span></p>
				<p class="co-sum__row" data-co-when="delivery"><?php echo c1904_co_scooter(); // phpcs:ignore ?><span><b>Delivered to your door</b><small>A rider brings it from the cafe. <span data-co-zone-name>Pick your area below.</span></small></span></p>
				<p class="co-sum__line"><span>Food</span><b data-co-sub>₦0</b></p>
				<p class="co-sum__line" data-co-when="delivery"><span>Delivery</span><b data-co-fee>₦0</b></p>
				<p class="co-sum__total"><span>Total to pay</span><b data-co-total>₦0</b></p>
			</div>
		</section>
		<?php if ( $zones_on ) : ?>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3><i class="co-n">2</i>How do you want it?</h3></div>
			<div class="co-how">
				<label class="co-how__opt"><input type="radio" name="fulfil" value="PICKUP" <?php checked( 'DELIVERY' !== $fulfil ); ?>><span class="co-how__body"><span class="co-how__ico"><?php echo c1904_icon( 'cup' ); // phpcs:ignore ?></span><b>Pick up</b><small>Free · at the cafe</small></span></label>
				<label class="co-how__opt"><input type="radio" name="fulfil" value="DELIVERY" <?php checked( 'DELIVERY' === $fulfil ); ?>><span class="co-how__body"><span class="co-how__ico"><?php echo c1904_co_scooter(); // phpcs:ignore ?></span><b>Delivery</b><small><?php echo $min_fee ? 'From ' . esc_html( c1904_naira( $min_fee ) ) . ' · ' : 'Price set by distance · '; ?>to your door</small></span></label>
			</div>
		</section>
		<?php else : ?>
			<input type="hidden" name="fulfil" value="PICKUP">
		<?php endif; ?>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3><i class="co-n"><?php echo $zones_on ? 3 : 2; ?></i><span data-co-when="pickup">Who is collecting</span><span data-co-when="delivery">Where to?</span></h3></div>
			<div class="co-who" data-co-when="pickup">
				<label class="co-who__opt"><input type="radio" name="collector" value="SELF" <?php checked( 'DISPATCH' !== $coll ); ?>><span class="co-who__body"><?php echo c1904_icon( 'user' ); // phpcs:ignore ?><b>I will</b></span></label>
				<label class="co-who__opt"><input type="radio" name="collector" value="DISPATCH" <?php checked( 'DISPATCH' === $coll ); ?>><span class="co-who__body"><?php echo c1904_icon( 'bolt' ); // phpcs:ignore ?><b>My own rider</b></span></label>
			</div>
			<div class="co-box co-fields">
				<div data-co-rider data-co-when="pickup" <?php echo 'DISPATCH' === $coll ? '' : 'hidden'; ?>>
					<label class="ui-field"><span>Rider's name <small>or company</small></span><input type="text" name="rider_name" maxlength="80" value="<?php echo esc_attr( $p['rider_name'] ?? '' ); ?>" placeholder="e.g. Tunde, Gokada"></label>
					<label class="ui-field"><span>Rider's phone <small>if you have it</small></span><input type="tel" name="rider_phone" maxlength="20" inputmode="tel" value="<?php echo esc_attr( $p['rider_phone'] ?? '' ); ?>" placeholder="08012345678"></label>
					<p class="co-hint">Give the rider your order number. We hand the order over once it is ready.</p>
					<hr>
				</div>
				<?php if ( function_exists( 'c1904_dl_checkout' ) && c1904_dl_checkout( $saved, $pick, $p ) ) : else : ?>
				<div class="co-addr" data-co-when="delivery">
					<?php if ( $saved ) : ?>
						<label class="ui-field"><span>Deliver to</span>
							<select name="saved" data-co-saved>
								<option value="">A new address</option>
								<?php foreach ( $saved as $a ) : ?><option value="<?php echo esc_attr( $a['id'] ); ?>" data-area="<?php echo esc_attr( $a['area'] ); ?>" data-addr="<?php echo esc_attr( $a['address'] ); ?>" <?php selected( $p['saved'] ?? $pick, $a['id'] ); ?>><?php echo esc_html( $a['label'] . ' · ' . mb_strimwidth( $a['address'], 0, 40, '…' ) ); ?></option><?php endforeach; ?>
							</select>
						</label>
					<?php endif; ?>
					<label class="ui-field"><span>Delivery area</span>
						<select name="zone" data-co-zone>
							<option value="">Choose your area</option>
							<?php foreach ( $zones as $z ) : ?><option value="<?php echo esc_attr( $z['id'] ); ?>" <?php selected( $p['zone'] ?? '', $z['id'] ); ?>><?php echo esc_html( $z['name'] . ' · ' . c1904_naira( $z['fee'] ) ); ?></option><?php endforeach; ?>
						</select>
					</label>
					<label class="ui-field"><span>Full address <small>with a landmark if you can</small></span><textarea name="address" rows="2" maxlength="240" placeholder="e.g. 12 Bode Thomas Street, near the Total filling station"><?php echo esc_textarea( $p['address'] ?? '' ); ?></textarea></label>
					<?php if ( function_exists( 'c1904_gk_checkout_block' ) ) { c1904_gk_checkout_block(); } ?>
					<label class="co-check"><input type="checkbox" name="save_addr" value="1" <?php checked( ! $saved || ! empty( $p['save_addr'] ) ); ?>> Save this address to my account</label>
					<?php if ( $saved ) : ?><a class="co-hint" href="<?php echo esc_url( c1904_app_link( 'addresses' ) ); ?>">Manage saved addresses</a><?php endif; ?>
					<hr>
				</div>
				<?php endif; ?>
				<label class="ui-field"><span>Your name</span><input type="text" name="name" required maxlength="80" value="<?php echo esc_attr( $name ); ?>" autocomplete="name"></label>
				<label class="ui-field"><span>Your phone number <small data-co-when="delivery">the rider will call it</small></span><input type="tel" name="phone" required maxlength="20" inputmode="tel" value="<?php echo esc_attr( $phone ); ?>" autocomplete="tel" placeholder="08012345678"></label>
				<label class="ui-field"><span>Note for the kitchen <small>optional</small></span><input type="text" name="note" maxlength="200" value="<?php echo esc_attr( $p['note'] ?? '' ); ?>" placeholder="e.g. no onions, extra napkins"></label>
				<?php if ( $guest ) : ?>
					<hr>
					<p class="co-hint"><b>Your 1904 account</b> is made for you when you order, so you can track it and order again. Already have one? <a href="<?php echo esc_url( add_query_arg( 'redirect', rawurlencode( c1904_app_link( 'checkout' ) ), home_url( '/login/' ) ) ); ?>">Log in</a></p>
					<label class="ui-field"><span>Email</span><input type="email" name="email" required autocomplete="email" inputmode="email" value="<?php echo esc_attr( $p['email'] ?? '' ); ?>"></label>
					<label class="ui-field"><span>Choose a password <small>8 characters or more</small></span><input type="password" name="password" required minlength="8" autocomplete="new-password"></label>
				<?php endif; ?>
			</div>
		</section>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3><i class="co-n"><?php echo $zones_on ? 4 : 3; ?></i>Pay with</h3></div>
			<?php if ( $guest ) : ?>
			<input type="hidden" name="pay" value="CARD">
			<div class="co-pay"><span class="co-pay__opt <?php echo $card ? '' : 'is-off'; ?>"><span class="co-pay__body" style="box-shadow:inset 0 0 0 2px #14181F"><?php echo c1904_icon( 'receipt' ); // phpcs:ignore ?><span><b>Card, bank or USSD</b><small><?php echo $card ? 'Pay securely with ' . c1904_card_label() : 'Card payment opens very soon'; ?></small></span></span></span></div>
			<?php else : ?>
			<div class="co-pay">
				<label class="co-pay__opt <?php echo $bal ? '' : 'is-low'; ?>">
					<input type="radio" name="pay" value="WALLET" <?php checked( 'CARD' !== $pay ); ?> data-co-pay="WALLET">
					<span class="co-pay__body"><?php echo c1904_icon( 'wallet' ); // phpcs:ignore ?><span><b>1904 wallet</b><small>Balance <?php echo esc_html( c1904_naira( $bal ) ); ?><em data-co-short hidden> · top up first</em><em class="co-after" data-co-after hidden></em></small></span></span>
				</label>
				<label class="co-pay__opt <?php echo $card ? '' : 'is-off'; ?>">
					<input type="radio" name="pay" value="CARD" <?php checked( 'CARD' === $pay ); ?> <?php disabled( ! $card ); ?> data-co-pay="CARD">
					<span class="co-pay__body"><?php echo c1904_icon( 'receipt' ); // phpcs:ignore ?><span><b>Card, bank or USSD</b><small><?php echo $card ? 'Pay securely with ' . c1904_card_label() : 'Not available yet'; ?></small></span></span>
				</label>
			</div>
			<?php endif; ?>
			<p class="co-hint">Online orders are paid online. Cash is for the counter.</p>
		</section>
		<div class="ui-dock co-bar">
			<span class="ui-dock__sum"><small>Total</small><b data-co-total>₦0</b></span>
			<button class="ui-btn co-go" data-co-go>Place order</button>
			<a class="ui-btn" data-co-topup href="<?php echo esc_url( c1904_app_link( 'wallet' ) ); ?>" hidden>Top up wallet</a>
		</div>
	</form>
	<?php
}

/** Status track: the four steps, ready time, items and what the customer can do. */
function c1904_co_status_card( $o, $full = true ) {
	if ( function_exists( 'c1904_flow_card' ) ) {
		c1904_flow_card( $o, $full ); // New tracking design (cafe-flow.php).
		return;
	}
	$st    = c1904_co_stage_label( $o );
	$steps = c1904_co_stages( $o );
	$keys  = array_keys( $steps );
	$del   = c1904_co_is_delivery( $o );
	$cur   = array_search( $o->stage, $keys, true );
	$dead  = in_array( $o->status, array( 'VOID', 'PENDING' ), true );
	?>
	<article class="co-card co-card--<?php echo esc_attr( $dead ? strtolower( $o->status ) : strtolower( $o->stage ) ); ?>">
		<header>
			<span><small><?php echo esc_html( c1904_cafe_receipt_no( $o ) ); ?> · <?php echo esc_html( mysql2date( 'j M, g:i a', $o->created_at ) ); ?></small><b><?php echo esc_html( $st ); ?></b></span>
			<span class="co-card__amt"><?php echo esc_html( c1904_naira( $o->amount ) ); ?></span>
		</header>
		<?php if ( ! $dead && 'COLLECTED' !== $o->stage ) : ?>
			<div class="co-track" style="--n:<?php echo (int) count( $keys ); ?>;--at:<?php echo false === $cur ? 0 : (int) $cur; ?>">
				<span class="co-track__bar"><i></i></span>
				<span class="co-track__ico" aria-hidden="true"><?php echo $del ? c1904_co_scooter() : c1904_icon( 'cup' ); // phpcs:ignore ?></span>
			</div>
			<ol class="co-steps" style="--n:<?php echo (int) count( $keys ); ?>">
				<?php foreach ( $keys as $i => $k ) : ?>
					<li class="<?php echo false !== $cur && $i < $cur ? 'is-done' : ( $i === $cur ? 'is-now' : '' ); ?>"><i><?php echo false !== $cur && $i < $cur ? c1904_icon( 'check' ) : (int) ( $i + 1 ); // phpcs:ignore ?></i><span><?php echo esc_html( $steps[ $k ] ); ?></span></li>
				<?php endforeach; ?>
			</ol>
			<?php if ( 'OUT' === $o->stage ) : ?>
				<p class="co-now"><b>On its way to you.</b> Arriving around <?php echo esc_html( mysql2date( 'g:i a', c1904_co_arrival( $o ) ) ); ?><?php echo $o->collector_name || $o->collector_phone ? ' · rider ' . esc_html( trim( $o->collector_name . ' ' . $o->collector_phone ) ) : ''; ?></p>
			<?php elseif ( 'READY' === $o->stage && $del ) : ?>
				<p class="co-now"><b>Packed and ready.</b> Waiting for the rider to pick it up.</p>
			<?php elseif ( 'READY' === $o->stage ) : ?>
				<p class="co-now"><b>Ready now.</b> Show order <?php echo esc_html( c1904_cafe_receipt_no( $o ) ); ?> at the counter.</p>
			<?php elseif ( $del ) : ?>
				<p class="co-now"><b>Arriving around <?php echo esc_html( mysql2date( 'g:i a', c1904_co_arrival( $o ) ) ); ?></b> (food ready in about <?php echo (int) max( 1, c1904_co_left( $o ) ); ?> min, then the ride)</p>
			<?php else : ?>
				<p class="co-now"><b>Ready in about <?php echo (int) max( 1, c1904_co_left( $o ) ); ?> min</b> (around <?php echo esc_html( mysql2date( 'g:i a', $o->eta_at ) ); ?>)</p>
			<?php endif; ?>
		<?php endif; ?>
		<?php if ( ! $dead && function_exists( 'c1904_gk_status_block' ) ) { c1904_gk_status_block( $o ); } ?>
		<?php if ( ! $dead && 'COLLECTED' !== $o->stage && ! empty( $o->handover_code ) && '' === (string) ( $o->gk_ref ?? '' ) ) : ?>
			<div class="co-code"><small>Hand-over code</small><b><?php echo esc_html( $o->handover_code ); ?></b><span><?php echo $del ? 'Give this code to the rider when your food is in your hands. Not before.' : 'Your rider will show this code when collecting.'; ?></span></div>
		<?php endif; ?>
		<?php if ( 'COLLECTED' === $o->stage && ! empty( $o->received_at ) ) : ?><p class="co-now"><b>Received.</b> You confirmed this order at <?php echo esc_html( mysql2date( 'g:i a', $o->received_at ) ); ?>.</p><?php endif; ?>
		<p class="co-items"><?php echo esc_html( c1904_co_items_text( $o ) ); ?></p>
		<?php if ( $o->note ) : ?><p class="co-items"><em>Note: <?php echo esc_html( $o->note ); ?></em></p><?php endif; ?>
		<?php if ( $del ) : ?><p class="co-items"><em>Delivering to <?php echo esc_html( $o->delivery_address . ' (' . $o->delivery_zone . ')' ); ?> · delivery <?php echo esc_html( c1904_naira( $o->delivery_fee ) ); ?></em></p><?php endif; ?>
		<?php if ( ! $del && 'DISPATCH' === ( $o->collector ?? '' ) ) : ?><p class="co-items"><em>Collected by <?php echo esc_html( c1904_co_collector_text( $o ) ); ?></em></p><?php endif; ?>
		<?php if ( 'VOID' === $o->status && $o->void_reason ) : ?><p class="co-items"><em><?php echo esc_html( $o->void_reason ); ?></em></p><?php endif; ?>
		<?php
		$again = array();
		foreach ( c1904_cafe_lines( $o ) as $l ) {
			$again[ (int) $l['id'] ] = (int) $l['qty'];
		}
		if ( $again && ( 'COLLECTED' === $o->stage || 'VOID' === $o->status ) && c1904_co_on() ) :
			?>
			<button type="button" class="ui-btn ui-btn--sm ui-btn--ghost co-again" data-co-again="<?php echo esc_attr( wp_json_encode( $again ) ); ?>" data-href="<?php echo esc_url( c1904_app_link( 'checkout' ) ); ?>"><?php echo c1904_icon( 'cup' ); // phpcs:ignore ?>Order again</button>
		<?php endif; ?>
		<?php if ( ! $full ) : ?><a class="co-card__more" href="<?php echo esc_url( c1904_app_link( 'track', array( 'id' => (int) $o->id ) ) ); ?>">Open <?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a><?php endif; ?>
	</article>
	<?php
}

function c1904_app_screen_track() {
	c1904_co_expire_unpaid();
	$uid = get_current_user_id();
	$o   = c1904_co_get( (int) ( $_GET['id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $o || (int) $o->customer_id !== $uid ) {
		echo c1904_empty( 'receipt', 'Order not found', '', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_app_link( 'orders' ) ) . '">My orders</a>' ); // phpcs:ignore
		return;
	}
	// Back from Paystack: confirm the payment right away.
	$ref = sanitize_text_field( wp_unslash( $_GET['reference'] ?? ( $_GET['trxref'] ?? ( $_GET['tx_ref'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $ref && 'PENDING' === $o->status ) {
		$r = c1904_co_settle( $ref );
		$o = c1904_cafe_get_order( (int) $o->id );
		echo '<div class="ui-toast' . ( is_wp_error( $r ) ? ' is-error' : '' ) . '" data-toast>' . c1904_icon( is_wp_error( $r ) ? 'close' : 'check' ) . '<span>' . esc_html( is_wp_error( $r ) ? $r->get_error_message() : 'Payment received. The kitchen has your order.' ) . '</span></div>'; // phpcs:ignore
	}
	$live = 'PENDING' === $o->status || ( 'OK' === $o->status && in_array( $o->stage, array( 'NEW', 'PREPARING', 'READY', 'OUT' ), true ) );
	echo '<div' . ( $live ? ' data-co-refresh="25"' : '' ) . '>';
	if ( ! empty( $_GET['new'] ) && 'OK' === $o->status ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<div class="co-yay"><span class="co-yay__art" aria-hidden="true">' . c1904_food_art( 'burger' ) . c1904_food_art( 'fries' ) . c1904_food_art( 'sweets' ) . '</span><b>Order placed!</b><small>' . ( c1904_co_is_delivery( $o ) ? 'The kitchen has it, and a rider will bring it to you.' : 'The kitchen has it. We will email you when it is ready.' ) . '</small></div>'; // phpcs:ignore
	}
	c1904_co_status_card( $o, true );
	if ( 'PENDING' === $o->status ) {
		echo '<form method="post" data-busy class="co-actions">' . c1904_nonce( 'cafe_pay_again' ) . '<input type="hidden" name="order_id" value="' . (int) $o->id . '"><button class="ui-btn ui-btn--block">' . c1904_icon( 'receipt' ) . 'Pay ' . esc_html( c1904_naira( $o->amount ) ) . ' now</button></form>'; // phpcs:ignore
		echo '<form method="post" data-busy class="co-actions">' . c1904_nonce( 'cafe_cancel_mine' ) . '<input type="hidden" name="order_id" value="' . (int) $o->id . '"><button class="ui-btn ui-btn--ghost ui-btn--block">Drop this order</button></form>'; // phpcs:ignore
	} elseif ( 'OK' === $o->status && ( 'OUT' === $o->stage || ( 'READY' === $o->stage && ! c1904_co_is_delivery( $o ) ) ) ) {
		echo '<form method="post" data-busy class="co-actions">' . c1904_nonce( 'cafe_received' ) . '<input type="hidden" name="order_id" value="' . (int) $o->id . '"><button class="ui-btn ui-btn--block">' . c1904_icon( 'check' ) . 'Order received</button></form><p class="ui-fine co-actions">Tap this once the food is in your hands.</p>'; // phpcs:ignore
	} elseif ( 'OK' === $o->status && 'NEW' === $o->stage && 'WALLET' === $o->payment_method ) {
		echo '<form method="post" class="co-actions" data-confirm="Cancel this order and put the money back in your wallet?" data-confirm-title="Cancel order" data-confirm-ok="Cancel order" data-tone="danger">' . c1904_nonce( 'cafe_cancel_mine' ) . '<input type="hidden" name="order_id" value="' . (int) $o->id . '"><button class="ui-btn ui-btn--ghost ui-btn--block">Cancel order</button></form>'; // phpcs:ignore
	}
	echo '</div>';
	echo '<a class="ui-btn ui-btn--ghost ui-btn--block co-actions" href="' . esc_url( c1904_app_link( 'menu' ) ) . '">' . c1904_icon( 'cup' ) . 'Order something else</a>'; // phpcs:ignore
}

function c1904_app_screen_orders() {
	c1904_co_expire_unpaid();
	$uid  = get_current_user_id();
	$rows = array_values( array_filter( c1904_co_my_orders( $uid ), fn( $o ) => 'VOID' !== $o->status || 'Not paid' !== $o->void_reason ) );
	if ( ! $rows ) {
		echo c1904_empty( 'receipt', 'No orders yet', 'Orders you place from the app show up here, with their progress.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_app_link( 'menu' ) ) . '">Order now</a>' ); // phpcs:ignore
		return;
	}
	$live = false;
	foreach ( $rows as $o ) {
		$live = $live || 'PENDING' === $o->status || ( 'OK' === $o->status && in_array( $o->stage, array( 'NEW', 'PREPARING', 'READY', 'OUT' ), true ) );
	}
	echo '<div' . ( $live ? ' data-co-refresh="30"' : '' ) . '>';
	foreach ( $rows as $o ) {
		c1904_co_status_card( $o, false );
	}
	echo '</div>';
}

/** Banner for the cafe home: orders in progress, or the order-now invitation. */
function c1904_co_home_banner() {
	c1904_co_expire_unpaid();
	$uid    = get_current_user_id();
	$active = c1904_co_active_for( $uid );
	if ( $active ) {
		echo '<div data-co-refresh="30">';
		foreach ( array_slice( $active, 0, 2 ) as $o ) {
			c1904_co_status_card( $o, false );
		}
		echo '</div>';
		return;
	}
	if ( c1904_co_on() ) {
		echo '<a class="sd-order co-cta" href="' . esc_url( c1904_app_link( 'menu' ) ) . '"><span class="sd-order__icon">' . c1904_icon( 'cup' ) . '</span><div><b>Order ahead, skip the queue</b><p>Pick your food, pay from your wallet or by card, and collect when it is ready.</p></div></a>'; // phpcs:ignore
	} else {
		echo '<div class="sd-order"><span class="sd-order__icon">' . c1904_icon( 'cup' ) . '</span><div><b>Order at the counter, pay with your wallet</b><p>Tell the barista your ID <strong>' . esc_html( c1904_customer_code( $uid ) ) . '</strong> and it comes off your balance. Ordering ahead from this app opens soon.</p></div></div>'; // phpcs:ignore
	}
}

/* ---------- Staff: the Online orders board ---------- */

function c1904_co_board() {
	global $wpdb;
	c1904_co_expire_unpaid();
	$t      = c1904_table( 'cafe_orders' );
	$active = $wpdb->get_results( "SELECT * FROM $t WHERE source = 'ONLINE' AND status = 'OK' AND stage IN ('NEW','PREPARING','READY','OUT') ORDER BY FIELD(stage,'READY','OUT','NEW','PREPARING'), eta_at, id" ); // phpcs:ignore
	$on     = c1904_co_on();
	$manage = current_user_can( 'c1904_manage' );
	echo '<section class="ui-sec" data-co-refresh="20"><div class="ui-sec__head"><h3>Online orders <small class="cafe-count">' . count( $active ) . '</small></h3></div>'; // phpcs:ignore
	echo '<div class="co-switch ' . ( $on ? 'is-on' : '' ) . '"><span>' . c1904_icon( 'cup' ) . '<span><b>' . ( $on ? 'Taking online orders' : 'Online orders are paused' ) . '</b><small>' . ( $on ? 'Customers can order from the app now.' : 'Customers can see the menu but cannot order.' ) . '</small></span></span>'; // phpcs:ignore
	if ( $manage ) {
		echo '<form method="post" data-busy>' . c1904_s_nonce( 'cafe_online_toggle' ) . ( $on ? '' : '<input type="hidden" name="on" value="1">' ) . '<button class="ui-btn ui-btn--sm ' . ( $on ? 'ui-btn--ghost' : '' ) . '">' . ( $on ? 'Pause' : 'Start taking orders' ) . '</button></form>'; // phpcs:ignore
	}
	echo '</div>';
	if ( ! $active ) {
		echo c1904_empty( 'cup', 'No online orders waiting', $on ? 'New orders appear here by themselves.' : 'Switch online orders on to start receiving them.' ); // phpcs:ignore
	}
	foreach ( $active as $o ) {
		$left = c1904_co_left( $o );
		?>
		<article class="co-job co-job--<?php echo esc_attr( strtolower( $o->stage ) ); ?>">
			<header>
				<span><b><?php echo esc_html( c1904_cafe_receipt_no( $o ) ); ?> · <?php echo esc_html( $o->customer_name ); ?></b><small><?php echo esc_html( c1904_co_stages( $o )[ $o->stage ] . ( c1904_co_is_delivery( $o ) ? ' · DELIVERY' : ' · pickup' ) . ' · ' . mysql2date( 'g:i a', $o->created_at ) ); ?></small></span>
				<span class="co-job__eta"><?php echo 'OUT' === $o->stage ? 'On the way' : ( 'READY' === $o->stage ? 'Waiting' : esc_html( $left ? $left . ' min' : 'Due' ) ); ?></span>
			</header>
			<ul><?php foreach ( c1904_cafe_lines( $o ) as $l ) : ?><li><b><?php echo (int) $l['qty']; ?>×</b> <?php echo esc_html( $l['name'] ); ?></li><?php endforeach; ?></ul>
			<?php if ( $o->note ) : ?><p class="co-job__note"><?php echo c1904_icon( 'list' ); // phpcs:ignore ?><?php echo esc_html( $o->note ); ?></p><?php endif; ?>
			<form method="post" class="co-job__staffnote" data-busy><?php echo c1904_s_nonce( 'cafe_online_note' ); // phpcs:ignore ?><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="text" name="staff_note" maxlength="250" value="<?php echo esc_attr( $o->staff_note ?? '' ); ?>" placeholder="Staff note (only the team sees it)" aria-label="Staff note"><button class="ui-btn ui-btn--sm ui-btn--ghost">Save</button></form>
			<?php if ( c1904_co_is_delivery( $o ) ) : ?>
				<p class="co-job__who is-dispatch"><?php echo c1904_co_scooter(); // phpcs:ignore ?><span><b>Deliver to <?php echo esc_html( $o->delivery_zone ); ?></b> · <?php echo esc_html( $o->delivery_address ); ?><?php echo $o->collector_name || $o->collector_phone ? '<br>Rider: ' . esc_html( trim( $o->collector_name . ' ' . $o->collector_phone ) ) : ''; ?></span></p>
			<?php else : ?>
				<p class="co-job__who <?php echo 'DISPATCH' === ( $o->collector ?? '' ) ? 'is-dispatch' : ''; ?>"><?php echo c1904_icon( 'user' ); // phpcs:ignore ?>Collected by: <b><?php echo esc_html( c1904_co_collector_text( $o ) ); ?></b></p>
			<?php endif; ?>
			<p class="co-job__meta"><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $o->phone ) ); ?>"><?php echo c1904_icon( 'phone' ); // phpcs:ignore ?><?php echo esc_html( $o->phone ); ?></a><span class="co-job__pay"><b><?php echo esc_html( c1904_naira( $o->amount ) ); ?></b><em><?php echo 'WALLET' === $o->payment_method ? 'Wallet' : 'Card · paid'; ?></em></span></p>
			<div class="co-job__btns">
				<?php if ( 'NEW' === $o->stage ) : ?>
					<form method="post" data-busy><?php echo c1904_s_nonce( 'cafe_online_stage' ); // phpcs:ignore ?><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="hidden" name="stage" value="PREPARING"><button class="ui-btn ui-btn--sm">Start preparing</button></form>
				<?php endif; ?>
				<?php if ( in_array( $o->stage, array( 'NEW', 'PREPARING' ), true ) ) : ?>
					<form method="post" data-busy><?php echo c1904_s_nonce( 'cafe_online_stage' ); // phpcs:ignore ?><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="hidden" name="stage" value="READY"><button class="ui-btn ui-btn--sm">Order is ready</button></form>
					<form method="post" data-busy class="co-job__later"><?php echo c1904_s_nonce( 'cafe_online_eta' ); // phpcs:ignore ?><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="hidden" name="minutes" value="<?php echo (int) ( $left + 10 ); ?>"><button class="ui-btn ui-btn--sm ui-btn--ghost">+10 min</button></form>
				<?php endif; ?>
				<?php if ( 'READY' === $o->stage && ! c1904_co_is_delivery( $o ) ) : ?>
					<form method="post" data-busy><?php echo c1904_s_nonce( 'cafe_online_stage' ); // phpcs:ignore ?><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="hidden" name="stage" value="COLLECTED"><?php echo c1904_co_code_fields( $o ); // phpcs:ignore ?><button class="ui-btn ui-btn--sm">Collected</button></form>
				<?php endif; ?>
				<?php if ( function_exists( 'c1904_gk_board_block' ) ) { c1904_gk_board_block( $o ); } ?>
				<?php if ( 'READY' === $o->stage && c1904_co_is_delivery( $o ) ) : ?>
					<form method="post" data-busy class="co-job__rider"><?php echo c1904_s_nonce( 'cafe_online_stage' ); // phpcs:ignore ?><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="hidden" name="stage" value="OUT"><input type="text" name="rider_name" maxlength="80" placeholder="Rider's name" aria-label="Rider name"><input type="tel" name="rider_phone" maxlength="20" placeholder="Rider's phone" aria-label="Rider phone"><button class="ui-btn ui-btn--sm"><?php echo c1904_co_scooter(); // phpcs:ignore ?>Rider picked it up</button></form>
				<?php endif; ?>
				<?php if ( 'OUT' === $o->stage ) : ?>
					<form method="post" data-busy><?php echo c1904_s_nonce( 'cafe_online_stage' ); // phpcs:ignore ?><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="hidden" name="stage" value="COLLECTED"><?php echo c1904_co_code_fields( $o ); // phpcs:ignore ?><button class="ui-btn ui-btn--sm">Delivered</button></form>
				<?php endif; ?>
			</div>
			<?php if ( 'OUT' !== $o->stage ) : ?>
			<form method="post" class="ui-voidform" data-confirm="Cancel this order<?php echo 'WALLET' === $o->payment_method ? ' and refund the wallet' : ' (you will refund the card in ' . c1904_card_label( c1904_ref_gateway( $o->pay_ref ) ) . ')'; ?>?" data-confirm-title="Cancel online order" data-confirm-ok="Cancel order" data-tone="danger">
				<?php echo c1904_s_nonce( 'cafe_online_cancel' ); // phpcs:ignore ?>
				<input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
				<input type="text" name="reason" required placeholder="Reason (customer sees it)" aria-label="Reason for cancelling">
				<button class="ui-btn ui-btn--sm ui-btn--danger">Cancel</button>
			</form>
			<?php endif; ?>
		</article>
		<?php
	}
	if ( $manage ) {
		$zones = (string) get_site_option( 'c1904_cafe_zones', '' );
		echo '<details class="co-texts"><summary>Delivery areas and fees</summary><form method="post" data-busy>' . c1904_s_nonce( 'cafe_online_delivery' ) . '<p class="ui-fine">Customers can choose delivery once it is on and there is at least one area. One area per line: name | fee | minutes the ride takes (optional, 25 if left out). Example: Ifako-Ijaiye | 1500 | 20</p>'; // phpcs:ignore
		echo '<label class="co-texts__on"><input type="checkbox" name="on" value="1" ' . checked( (bool) get_site_option( 'c1904_cafe_delivery', 0 ), true, false ) . '> Offer delivery to customers</label>'; // phpcs:ignore
		echo '<label class="ui-field"><span>Areas</span><textarea name="zones" rows="6" maxlength="3000" placeholder="Ifako-Ijaiye | 1500 | 20&#10;Ikeja | 2500 | 30&#10;Maryland | 3000 | 35">' . esc_textarea( $zones ) . '</textarea></label>'; // phpcs:ignore
		echo '<button class="ui-btn ui-btn--sm">Save delivery</button></form></details>';
		$lab = array( 'preparing' => 'Kitchen started', 'received' => 'Order received', 'ready' => 'Order ready', 'out' => 'Picked up by the rider', 'delivered' => 'Delivered', 'cancelled' => 'Order cancelled' );
		echo '<details class="co-texts"><summary>Email wording</summary><form method="post" data-busy>' . c1904_s_nonce( 'cafe_online_texts' ) . '<p class="ui-fine">The opening line of each email to customers. You can use {name}, {order} and {time}. Leave a box empty for the standard text.</p>'; // phpcs:ignore
		foreach ( c1904_co_mail_defaults() as $k => $d ) {
			echo '<label class="ui-field"><span>' . esc_html( $d[0] ) . '</span><textarea name="txt_' . esc_attr( $k ) . '" rows="3" maxlength="400" placeholder="' . esc_attr( $d[1] ) . '">' . esc_textarea( get_site_option( 'c1904_cafe_mail_' . $k, '' ) ) . '</textarea></label>'; // phpcs:ignore
		}
		echo '<button class="ui-btn ui-btn--sm">Save wording</button></form></details>';
	}
	echo '</section>';
	c1904_desk_board();
}

/** On the board: the code the rider must give before the order is released (managers can override). */
function c1904_co_code_fields( $o ) {
	if ( empty( $o->handover_code ) || '' !== (string) ( $o->gk_ref ?? '' ) ) {
		return '';
	}
	$h = '<input type="text" name="code" inputmode="numeric" pattern="[0-9]*" maxlength="4" class="co-codein" placeholder="Rider\'s code" aria-label="Hand-over code" autocomplete="off">';
	if ( current_user_can( 'c1904_manage' ) ) {
		$h .= '<label class="co-ovr"><input type="checkbox" name="override" value="1"> No code (manager)</label>';
	}
	return $h;
}

/** After an order is saved: send card orders to Paystack, show wallet orders as placed. */
function c1904_co_after_place( $id ) {
	$o = c1904_cafe_get_order( $id );
	if ( $o && 'PENDING' === $o->status ) {
		$url = c1904_co_pay_url( $o );
		if ( is_wp_error( $url ) ) {
			c1904_redirect_with( c1904_app_link( 'track', array( 'id' => $id ) ), $url->get_error_message(), true );
		}
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- Paystack checkout.
		exit;
	}
	c1904_redirect_with( c1904_app_link( 'track', array( 'id' => $id, 'new' => 1 ) ), 'Order placed and paid from your wallet.' );
}

/* ---------- Ordering without an account: the account is made at checkout ---------- */

add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'cafe_order_guest' !== sanitize_key( $_POST['c1904_customer_action'] ?? '' ) || is_user_logged_in() ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904_cafe_order_guest' ) ) {
			return;
		}
		$post = wp_unslash( $_POST );
		if ( ! c1904_co_on() ) {
			c1904_flash( 'The cafe is not taking online orders right now.', 'error' );
			return;
		}
		if ( c1904_too_many( 'guestorder', 8 ) ) {
			c1904_flash( 'Too many tries from this connection. Please wait a little and try again.', 'error' );
			return;
		}
		$cart = c1904_co_cart( $post['cart'] ?? '' );
		if ( is_wp_error( $cart ) ) {
			c1904_flash( $cart->get_error_message(), 'error' );
			return;
		}
		if ( ! c1904_card_enabled() ) { // Checked first so no account is made for an order that cannot be paid yet.
			c1904_flash( 'Card payment opens very soon. You can still look around, and we will be ready when it does.', 'error' );
			return;
		}
		$uid = c1904_register_customer( array( 'name' => $post['name'] ?? '', 'email' => $post['email'] ?? '', 'phone' => $post['phone'] ?? '', 'password' => $post['password'] ?? '', 'service' => 'cafe' ) );
		if ( is_wp_error( $uid ) ) {
			c1904_flash( $uid->get_error_message(), 'error' );
			return;
		}
		wp_set_current_user( $uid );
		wp_set_auth_cookie( $uid, true );
		c1904_set_side_cookie( 'cafe' );
		$post['pay'] = 'CARD';
		$id          = c1904_co_place( $uid, $post );
		if ( is_wp_error( $id ) ) {
			c1904_redirect_with( c1904_app_link( 'checkout' ), 'Your account is ready. ' . $id->get_error_message(), true );
		}
		c1904_co_after_place( $id );
	},
	11
);

/* ---------- Saved addresses (customer app > Me > Saved addresses) ---------- */

/** @return list<array{id:string,label:string,area:string,address:string,default:int}> */
function c1904_addr_list( $uid ) {
	$a = get_user_meta( $uid, 'c1904_addresses', true );
	return is_array( $a ) ? array_values( $a ) : array();
}

function c1904_addr_put( $uid, array $list ) {
	update_user_meta( $uid, 'c1904_addresses', array_values( $list ) );
}

/** Adds an address (skipping an exact repeat). The first one becomes the default. */
function c1904_addr_add( $uid, array $a ) {
	if ( function_exists( 'c1904_dl_addr_add' ) && c1904_dl_addr_add( $uid, $a ) ) {
		return; // Keeps the map pin (cafe-delivery.php).
	}
	$list = c1904_addr_list( $uid );
	$addr = trim( sanitize_text_field( mb_substr( (string) ( $a['address'] ?? '' ), 0, 240 ) ) );
	if ( '' === $addr || count( $list ) >= 10 ) {
		return;
	}
	foreach ( $list as $x ) {
		if ( 0 === strcasecmp( $x['address'], $addr ) ) {
			return;
		}
	}
	$list[] = array(
		'id'      => 'a' . wp_generate_password( 6, false ),
		'label'   => trim( sanitize_text_field( mb_substr( (string) ( $a['label'] ?? 'Home' ), 0, 30 ) ) ) ?: 'Home',
		'area'    => sanitize_text_field( mb_substr( (string) ( $a['area'] ?? '' ), 0, 60 ) ),
		'address' => $addr,
		'default' => $list ? 0 : 1,
	);
	c1904_addr_put( $uid, $list );
}

function c1904_addr_handle( $action, $uid, array $post ) {
	if ( 'addr_save' === $action && function_exists( 'c1904_dl_addr_save' ) ) {
		c1904_dl_addr_save( $uid, $post ); // Saves with the map pin (cafe-delivery.php).
		return;
	}
	$back = c1904_app_link( 'addresses' );
	$list = c1904_addr_list( $uid );
	$id   = sanitize_key( $post['addr_id'] ?? '' );
	if ( 'addr_delete' === $action ) {
		$was  = null;
		$list = array_values( array_filter( $list, function ( $x ) use ( $id, &$was ) {
			if ( $x['id'] === $id ) {
				$was = $x;
				return false;
			}
			return true;
		} ) );
		if ( $was && ! empty( $was['default'] ) && $list ) {
			$list[0]['default'] = 1;
		}
		c1904_addr_put( $uid, $list );
		c1904_redirect_with( $back, 'Address removed.' );
	}
	if ( 'addr_default' === $action ) {
		foreach ( $list as $k => $x ) {
			$list[ $k ]['default'] = $x['id'] === $id ? 1 : 0;
		}
		c1904_addr_put( $uid, $list );
		c1904_redirect_with( $back, 'Default address updated.' );
	}
	// addr_save: add a new one, or update the one being edited.
	$addr = trim( sanitize_text_field( mb_substr( (string) ( $post['address'] ?? '' ), 0, 240 ) ) );
	if ( mb_strlen( $addr ) < 8 ) {
		c1904_flash( 'Add the full address, with a landmark if you can.', 'error' );
		return;
	}
	$label = trim( sanitize_text_field( mb_substr( (string) ( $post['label'] ?? '' ), 0, 30 ) ) );
	$label = '' === $label ? 'Home' : $label;
	$area  = sanitize_text_field( mb_substr( (string) ( $post['area'] ?? '' ), 0, 60 ) );
	if ( $id ) {
		foreach ( $list as $k => $x ) {
			if ( $x['id'] === $id ) {
				$list[ $k ] = array_merge( $x, array( 'label' => $label, 'area' => $area, 'address' => $addr ) );
			}
		}
		if ( ! empty( $post['make_default'] ) ) {
			foreach ( $list as $k => $x ) {
				$list[ $k ]['default'] = $x['id'] === $id ? 1 : 0;
			}
		}
		c1904_addr_put( $uid, $list );
		c1904_redirect_with( $back, 'Address updated.' );
	}
	if ( count( $list ) >= 10 ) {
		c1904_flash( 'You can save up to 10 addresses. Remove one first.', 'error' );
		return;
	}
	$new = array( 'id' => 'a' . wp_generate_password( 6, false ), 'label' => $label, 'area' => $area, 'address' => $addr, 'default' => ( $list && empty( $post['make_default'] ) ) ? 0 : 1 );
	if ( $new['default'] ) {
		foreach ( $list as $k => $x ) {
			$list[ $k ]['default'] = 0;
		}
	}
	$list[] = $new;
	c1904_addr_put( $uid, $list );
	c1904_redirect_with( $back, 'Address saved.' );
}

function c1904_app_screen_addresses() {
	if ( function_exists( 'c1904_dl_addresses' ) && c1904_dl_addresses() ) {
		return; // Pinned addresses with a price each (cafe-delivery.php).
	}
	$uid   = get_current_user_id();
	$list  = c1904_addr_list( $uid );
	$zones = c1904_co_zones();
	$edit  = null;
	$eid   = sanitize_key( $_GET['edit'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	foreach ( $list as $x ) {
		if ( $eid && $x['id'] === $eid ) {
			$edit = $x;
		}
	}
	$p = ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && ! empty( $_POST['c1904_customer_action'] ) ) ? wp_unslash( $_POST ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
	?>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Your addresses</h3></div>
		<?php if ( ! $list ) : ?>
			<?php echo c1904_empty( 'home', 'No saved addresses yet', 'Save the places you want food delivered to. Add one below, or tick "Save this address" at checkout.' ); // phpcs:ignore ?>
		<?php endif; ?>
		<div class="co-addrs">
			<?php foreach ( $list as $a ) : ?>
				<article class="co-addrcard <?php echo $a['default'] ? 'is-default' : ''; ?>">
					<header><b><?php echo esc_html( $a['label'] ); ?></b><?php if ( $a['default'] ) : ?><em>Default</em><?php endif; ?></header>
					<p><?php echo esc_html( $a['address'] ); ?></p>
					<?php if ( $a['area'] ) : ?><small><?php echo esc_html( $a['area'] ); ?></small><?php endif; ?>
					<div class="co-addrcard__btns">
						<a class="ui-btn ui-btn--sm ui-btn--ghost" href="<?php echo esc_url( c1904_app_link( 'addresses', array( 'edit' => $a['id'] ) ) ); ?>">Edit</a>
						<?php if ( ! $a['default'] ) : ?>
							<form method="post" data-busy><?php echo c1904_nonce( 'addr_default' ); // phpcs:ignore ?><input type="hidden" name="addr_id" value="<?php echo esc_attr( $a['id'] ); ?>"><button class="ui-btn ui-btn--sm ui-btn--ghost">Make default</button></form>
						<?php endif; ?>
						<form method="post" data-confirm="Remove this address?" data-confirm-title="Remove address" data-confirm-ok="Remove" data-tone="danger"><?php echo c1904_nonce( 'addr_delete' ); // phpcs:ignore ?><input type="hidden" name="addr_id" value="<?php echo esc_attr( $a['id'] ); ?>"><button class="ui-btn ui-btn--sm ui-btn--ghost">Remove</button></form>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	</section>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3><?php echo $edit ? 'Edit address' : 'Add an address'; ?></h3><?php if ( $edit ) : ?><a href="<?php echo esc_url( c1904_app_link( 'addresses' ) ); ?>">Cancel</a><?php endif; ?></div>
		<form method="post" class="co-box co-fields" data-busy>
			<?php echo c1904_nonce( 'addr_save' ); // phpcs:ignore ?>
			<input type="hidden" name="addr_id" value="<?php echo esc_attr( $edit['id'] ?? '' ); ?>">
			<label class="ui-field"><span>Label</span><input type="text" name="label" maxlength="30" value="<?php echo esc_attr( $p['label'] ?? ( $edit['label'] ?? '' ) ); ?>" placeholder="Home, Work, Mum's place"></label>
			<?php if ( $zones ) : ?>
				<label class="ui-field"><span>Area</span><select name="area"><option value="">Choose your area</option>
					<?php foreach ( $zones as $z ) : ?><option value="<?php echo esc_attr( $z['name'] ); ?>" <?php selected( $p['area'] ?? ( $edit['area'] ?? '' ), $z['name'] ); ?>><?php echo esc_html( $z['name'] ); ?></option><?php endforeach; ?>
				</select></label>
			<?php else : ?>
				<label class="ui-field"><span>Area <small>e.g. Ikeja</small></span><input type="text" name="area" maxlength="60" value="<?php echo esc_attr( $p['area'] ?? ( $edit['area'] ?? '' ) ); ?>"></label>
			<?php endif; ?>
			<label class="ui-field"><span>Full address <small>with a landmark if you can</small></span><textarea name="address" rows="3" maxlength="240" required placeholder="e.g. 12 Bode Thomas Street, near the Total filling station"><?php echo esc_textarea( $p['address'] ?? ( $edit['address'] ?? '' ) ); ?></textarea></label>
			<label class="co-check"><input type="checkbox" name="make_default" value="1" <?php checked( empty( $list ) || ! empty( $edit['default'] ) ); ?>> Make this my default address</label>
			<button class="ui-btn ui-btn--block"><?php echo $edit ? 'Save changes' : 'Save address'; ?></button>
		</form>
	</section>
	<?php
}

/* ---------- Webhook and scripts ---------- */

// Paystack's webhook already calls c1904_paystack_settle(); that function hands "CF…" references to us (paystack.php).

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! function_exists( 'c1904_is_shell_site' ) || ! c1904_is_shell_site() ) {
			return;
		}
		wp_enqueue_style( 'c1904-co', C1904_URL . 'assets/cafe-online.css', array( 'c1904-app' ), C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/cafe-online.css' ) ); // File time busts the cache on every change.
		wp_enqueue_script( 'c1904-co', C1904_URL . 'assets/cafe-online.js', array( 'c1904-app' ), C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/cafe-online.js' ), true );
	},
	102
);

require_once C1904_DIR . 'includes/cafe-desks.php';
require_once C1904_DIR . 'includes/cafe-gokada.php';

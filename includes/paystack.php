<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function c1904_paystack_secret() {
	if ( defined( 'C1904_PAYSTACK_SECRET' ) && C1904_PAYSTACK_SECRET ) {
		return (string) C1904_PAYSTACK_SECRET; // Preferred: kept in wp-config.php, outside the database.
	}
	return (string) get_site_option( 'c1904_paystack_secret', '' );
}

function c1904_paystack_enabled() {
	return '' !== c1904_paystack_secret();
}

function c1904_paystack_request( $method, $path, $body = null ) {
	$args = array(
		'method'  => $method,
		'timeout' => 30,
		'headers' => array(
			'Authorization' => 'Bearer ' . c1904_paystack_secret(),
			'Content-Type'  => 'application/json',
		),
	);
	if ( null !== $body ) {
		$args['body'] = wp_json_encode( $body );
	}
	$res = wp_remote_request( 'https://api.paystack.co' . $path, $args );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$json = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( empty( $json['status'] ) ) {
		return new WP_Error( 'c1904_paystack', $json['message'] ?? 'Paystack request failed.' );
	}
	return $json['data'];
}

/** Starts a top-up and returns the Paystack checkout URL. */
function c1904_paystack_start_topup( $user_id, $amount ) {
	global $wpdb;
	$amount = (int) $amount;
	$min    = (int) get_site_option( 'c1904_min_topup', 1000 );
	if ( $amount < $min ) {
		return new WP_Error( 'c1904_min', 'The minimum top-up is ' . c1904_naira( $min ) . '.' );
	}
	if ( ! c1904_card_enabled() ) {
		return new WP_Error( 'c1904_off', 'Online top-up is not available yet. You can top up at the counter.' );
	}
	$u   = get_userdata( $user_id );
	$ref = c1904_card_ref( 'C1904-' . $user_id . '-' . strtoupper( wp_generate_password( 12, false ) ) );
	$wpdb->insert(
		c1904_table( 'topups' ),
		array(
			'user_id'    => $user_id,
			'reference'  => $ref,
			'amount'     => $amount,
			'status'     => 'PENDING',
			'created_at' => c1904_now(),
		)
	);
	return c1904_card_checkout( $ref, $u->user_email, $amount, c1904_app_url( '/account/?tab=wallet' ), array( 'c1904_user' => $user_id ), $u->display_name );
}

/** Verifies a reference with Paystack and credits the wallet once. Safe to call repeatedly. */
function c1904_paystack_settle( $reference ) {
	global $wpdb;
	if ( 0 === strpos( $reference, 'CF' ) ) {
		return c1904_co_settle( $reference ); // A cafe online order, not a wallet top-up (cafe-online.php).
	}
	$t     = c1904_table( 'topups' );
	$topup = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE reference = %s", $reference ) ); // phpcs:ignore
	if ( ! $topup ) {
		return new WP_Error( 'c1904_unknown', 'Unknown payment reference.' );
	}
	if ( 'SUCCESS' === $topup->status ) {
		return true;
	}
	$data = c1904_card_verify( $reference );
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	if ( 'success' !== ( $data['status'] ?? '' ) ) {
		if ( in_array( $data['status'] ?? '', array( 'failed', 'abandoned' ), true ) ) {
			$wpdb->update( $t, array( 'status' => 'FAILED' ), array( 'id' => $topup->id ) );
		}
		return new WP_Error( 'c1904_unpaid', 'Payment was not completed.' );
	}
	if ( (int) $data['amount'] !== (int) $topup->amount * 100 || 'NGN' !== ( $data['currency'] ?? '' ) ) {
		return new WP_Error( 'c1904_mismatch', 'Payment amount does not match. Please contact 1904.' );
	}
	$tx = c1904_wallet_apply( $topup->user_id, (int) $topup->amount, 'FUND', ( 'flutterwave' === c1904_ref_gateway( $reference ) ? 'FLW-' : 'PSK-' ) . $reference, 'Online top-up (' . c1904_card_label( c1904_ref_gateway( $reference ) ) . ')' );
	if ( is_wp_error( $tx ) && 'c1904_duplicate' !== $tx->get_error_code() ) {
		return $tx;
	}
	$wpdb->update( $t, array( 'status' => 'SUCCESS', 'paid_at' => c1904_now() ), array( 'id' => $topup->id ) );
	if ( ! is_wp_error( $tx ) ) {
		c1904_send_topup_receipt( $topup->user_id, (int) $topup->amount, $reference );
	}
	return true;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'c1904/v1',
			'/paystack-webhook',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $r ) {
					$raw = $r->get_body();
					$sig = (string) $r->get_header( 'x-paystack-signature' );
					if ( ! c1904_paystack_enabled() || ! hash_equals( hash_hmac( 'sha512', $raw, c1904_paystack_secret() ), $sig ) ) {
						return new WP_REST_Response( array( 'ok' => false ), 401 );
					}
					$e = json_decode( $raw, true );
					if ( 'charge.success' === ( $e['event'] ?? '' ) && ! empty( $e['data']['reference'] ) ) {
						c1904_paystack_settle( sanitize_text_field( $e['data']['reference'] ) );
					}
					return new WP_REST_Response( array( 'ok' => true ), 200 );
				},
			)
		);
	}
);

/* ---------- Flutterwave and the active card gateway (0.27.0) ----------
 * Paystack and Flutterwave both work. Staff pick the active one in More > Prices and settings; if that one has
 * no key yet the other is used. A reference made for Flutterwave ends in -FW, so a payment is always verified
 * with the gateway that took it, even after the active gateway is switched.
 */
function c1904_flw_secret() {
	if ( defined( 'C1904_FLW_SECRET' ) && C1904_FLW_SECRET ) {
		return (string) C1904_FLW_SECRET; // Preferred: kept in wp-config.php, outside the database.
	}
	return (string) get_site_option( 'c1904_flw_secret', '' );
}

function c1904_flw_hash() {
	if ( defined( 'C1904_FLW_HASH' ) && C1904_FLW_HASH ) {
		return (string) C1904_FLW_HASH;
	}
	return (string) get_site_option( 'c1904_flw_hash', '' );
}

function c1904_flw_enabled() {
	return '' !== c1904_flw_secret();
}

/** True when any card gateway has a key. */
function c1904_card_enabled() {
	return c1904_paystack_enabled() || c1904_flw_enabled();
}

/** The gateway new payments use: 'paystack' or 'flutterwave'. */
function c1904_gateway() {
	$pick = 'flutterwave' === get_site_option( 'c1904_gateway', 'paystack' ) ? 'flutterwave' : 'paystack';
	if ( 'flutterwave' === $pick && ! c1904_flw_enabled() && c1904_paystack_enabled() ) {
		return 'paystack';
	}
	if ( 'paystack' === $pick && ! c1904_paystack_enabled() && c1904_flw_enabled() ) {
		return 'flutterwave';
	}
	return $pick;
}

function c1904_card_label( $gateway = '' ) {
	$gateway = $gateway ? $gateway : c1904_gateway();
	return 'flutterwave' === $gateway ? 'Flutterwave' : 'Paystack';
}

/** Which gateway took (or will take) a payment reference. */
function c1904_ref_gateway( $ref ) {
	return preg_match( '/-FW$/', (string) $ref ) ? 'flutterwave' : 'paystack';
}

/** Marks a new reference with the active gateway. */
function c1904_card_ref( $base ) {
	return 'flutterwave' === c1904_gateway() ? $base . '-FW' : $base;
}

function c1904_flw_request( $method, $path, $body = null ) {
	$args = array(
		'method'  => $method,
		'timeout' => 30,
		'headers' => array(
			'Authorization' => 'Bearer ' . c1904_flw_secret(),
			'Content-Type'  => 'application/json',
		),
	);
	if ( null !== $body ) {
		$args['body'] = wp_json_encode( $body );
	}
	$res = wp_remote_request( 'https://api.flutterwave.com/v3' . $path, $args );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$json = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $json ) || 'success' !== ( $json['status'] ?? '' ) ) {
		return new WP_Error( 'c1904_flutterwave', is_array( $json ) && ! empty( $json['message'] ) ? $json['message'] : 'Flutterwave request failed.' );
	}
	return isset( $json['data'] ) ? (array) $json['data'] : array();
}

/**
 * Starts a card payment for a reference made with c1904_card_ref().
 *
 * @return string|WP_Error The checkout URL.
 */
function c1904_card_checkout( $ref, $email, $amount, $callback, array $meta = array(), $name = '' ) {
	$amount = (int) $amount;
	if ( 'flutterwave' === c1904_ref_gateway( $ref ) ) {
		$data = c1904_flw_request(
			'POST',
			'/payments',
			array(
				'tx_ref'       => $ref,
				'amount'       => $amount,
				'currency'     => 'NGN',
				'redirect_url' => $callback,
				'customer'     => array( 'email' => $email, 'name' => (string) $name ),
				'meta'         => $meta,
				'customizations' => array( 'title' => '1904 Solutions' ),
			)
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return empty( $data['link'] ) ? new WP_Error( 'c1904_flutterwave', 'Flutterwave did not give a payment link.' ) : $data['link'];
	}
	$data = c1904_paystack_request(
		'POST',
		'/transaction/initialize',
		array(
			'email'        => $email,
			'amount'       => $amount * 100,
			'currency'     => 'NGN',
			'reference'    => $ref,
			'callback_url' => $callback,
			'metadata'     => $meta,
		)
	);
	return is_wp_error( $data ) ? $data : $data['authorization_url'];
}

/**
 * Asks the gateway that took the payment what happened. Returns the same shape for both:
 * status success|failed|pending, amount in kobo, currency.
 *
 * @return array|WP_Error
 */
function c1904_card_verify( $ref ) {
	if ( 'flutterwave' === c1904_ref_gateway( $ref ) ) {
		if ( ! c1904_flw_enabled() ) {
			return new WP_Error( 'c1904_off', 'Card payment is not set up.' );
		}
		$d = c1904_flw_request( 'GET', '/transactions/verify_by_reference?tx_ref=' . rawurlencode( $ref ) );
		if ( is_wp_error( $d ) ) {
			return $d;
		}
		$st = strtolower( (string) ( $d['status'] ?? '' ) );
		return array(
			'status'   => 'successful' === $st ? 'success' : ( in_array( $st, array( 'failed', 'cancelled' ), true ) ? 'failed' : 'pending' ),
			'amount'   => (int) round( (float) ( $d['amount'] ?? 0 ) * 100 ),
			'currency' => (string) ( $d['currency'] ?? '' ),
		);
	}
	return c1904_paystack_request( 'GET', '/transaction/verify/' . rawurlencode( $ref ) );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'c1904/v1',
			'/flutterwave-webhook',
			array(
				'methods'             => 'POST',
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $r ) {
					$hash = c1904_flw_hash();
					$sent = (string) $r->get_header( 'verif-hash' );
					if ( '' === $hash || ! hash_equals( $hash, $sent ) ) {
						return new WP_REST_Response( array( 'ok' => false ), 401 );
					}
					$e   = json_decode( $r->get_body(), true );
					$ref = sanitize_text_field( (string) ( $e['data']['tx_ref'] ?? '' ) );
					if ( '' !== $ref && 'flutterwave' === c1904_ref_gateway( $ref ) ) {
						c1904_paystack_settle( $ref ); // Verifies with Flutterwave itself, so the webhook body is never trusted.
					}
					return new WP_REST_Response( array( 'ok' => true ), 200 );
				},
			)
		);
	}
);

/** Saves the card gateway choice and keys. Blank key boxes keep what is saved; the secrets are never shown back. */
function c1904_gateway_save( array $post ) {
	update_site_option( 'c1904_gateway', 'flutterwave' === ( $post['gateway'] ?? '' ) ? 'flutterwave' : 'paystack' );
	update_site_option( 'c1904_paystack_public', sanitize_text_field( $post['paystack_public'] ?? '' ) );
	$map = array( 'paystack_secret' => 'c1904_paystack_secret', 'flw_secret' => 'c1904_flw_secret', 'flw_hash' => 'c1904_flw_hash' );
	foreach ( $map as $field => $opt ) {
		$val = sanitize_text_field( $post[ $field ] ?? '' );
		if ( '' !== $val ) {
			update_site_option( $opt, $val );
		}
	}
	if ( ! empty( $post['clear_secret'] ) ) {
		update_site_option( 'c1904_paystack_secret', '' );
	}
	if ( ! empty( $post['clear_flw'] ) ) {
		update_site_option( 'c1904_flw_secret', '' );
		update_site_option( 'c1904_flw_hash', '' );
	}
}

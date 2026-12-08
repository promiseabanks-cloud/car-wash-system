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
	if ( ! c1904_paystack_enabled() ) {
		return new WP_Error( 'c1904_off', 'Online top-up is not available yet. You can top up at the counter.' );
	}
	$u   = get_userdata( $user_id );
	$ref = 'C1904-' . $user_id . '-' . strtoupper( wp_generate_password( 12, false ) );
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
	$data = c1904_paystack_request(
		'POST',
		'/transaction/initialize',
		array(
			'email'        => $u->user_email,
			'amount'       => $amount * 100,
			'currency'     => 'NGN',
			'reference'    => $ref,
			'callback_url' => c1904_app_url( '/account/?tab=wallet' ),
			'metadata'     => array( 'c1904_user' => $user_id ),
		)
	);
	if ( is_wp_error( $data ) ) {
		return $data;
	}
	return $data['authorization_url'];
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
	$data = c1904_paystack_request( 'GET', '/transaction/verify/' . rawurlencode( $reference ) );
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
	$tx = c1904_wallet_apply( $topup->user_id, (int) $topup->amount, 'FUND', 'PSK-' . $reference, 'Online top-up (Paystack)' );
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

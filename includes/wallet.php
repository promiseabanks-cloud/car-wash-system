<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Wallet balance in naira: the sum of the user's ledger. */
function c1904_wallet_balance( $user_id ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(amount),0) FROM ' . c1904_table( 'wallet_tx' ) . ' WHERE user_id = %d', $user_id ) );
}

/**
 * Adds one ledger entry (positive = credit, negative = debit) under a per-user lock,
 * so two clerks can never spend the same balance twice. References are unique, which
 * makes Paystack callbacks and webhooks safe to process more than once.
 *
 * @return int|WP_Error transaction id
 */
function c1904_wallet_apply( $user_id, $amount, $kind, $reference, $description, $actor = 0 ) {
	global $wpdb;
	$user_id = (int) $user_id;
	$amount  = (int) $amount;
	if ( ! $user_id || ! get_userdata( $user_id ) ) {
		return new WP_Error( 'c1904_no_user', 'Customer account not found.' );
	}
	if ( 0 === $amount ) {
		return new WP_Error( 'c1904_zero', 'Amount must not be zero.' );
	}
	$t    = c1904_table( 'wallet_tx' );
	$lock = 'c1904_wallet_' . $user_id;
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) {
		return new WP_Error( 'c1904_busy', 'Wallet is busy, please try again.' );
	}
	try {
		$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE reference = %s", $reference ) ); // phpcs:ignore
		if ( $existing ) {
			return new WP_Error( 'c1904_duplicate', 'This transaction was already recorded.', (int) $existing );
		}
		$balance = c1904_wallet_balance( $user_id );
		if ( $amount < 0 && $balance + $amount < 0 ) {
			return new WP_Error( 'c1904_insufficient', sprintf( 'Insufficient wallet balance (%s available).', c1904_naira( $balance ) ) );
		}
		$ok = $wpdb->insert(
			$t,
			array(
				'user_id'       => $user_id,
				'amount'        => $amount,
				'kind'          => $kind,
				'reference'     => $reference,
				'description'   => $description,
				'balance_after' => $balance + $amount,
				'created_by'    => (int) $actor,
				'created_at'    => c1904_now(),
			)
		);
		if ( ! $ok ) {
			return new WP_Error( 'c1904_db', 'Could not save the wallet transaction.' );
		}
		$id = (int) $wpdb->insert_id;
		do_action( 'c1904_wallet_moved', $user_id, $amount, $balance + $amount, $reference ); // Low balance email (modules/membership-mail.php).
		return $id;
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
}

function c1904_wallet_history( $user_id, $limit = 50 ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'wallet_tx' ) . ' WHERE user_id = %d ORDER BY id DESC LIMIT %d', $user_id, $limit ) );
}

/** Counter top-up: customer pays by cash, POS or transfer at the desk and staff credits the wallet. */
function c1904_wallet_counter_topup( $user_id, $amount, $method, $actor ) {
	$ref = 'DESK-' . strtoupper( wp_generate_password( 10, false ) );
	$id  = c1904_wallet_apply( $user_id, abs( (int) $amount ), 'FUND', $ref, 'Top-up at counter (' . c1904_label( c1904_payment_labels(), $method ) . ')', $actor );
	if ( ! is_wp_error( $id ) ) {
		c1904_send_topup_receipt( $user_id, abs( (int) $amount ), $ref );
	}
	return $id;
}

function c1904_send_topup_receipt( $user_id, $amount, $ref ) {
	$u = get_userdata( $user_id );
	if ( ! $u ) {
		return;
	}
	c1904_mail(
		$u->user_email,
		'Your 1904 wallet was funded with ' . c1904_naira( $amount ),
		array(
			'Amount added' => c1904_naira( $amount ),
			'New balance'  => c1904_naira( c1904_wallet_balance( $user_id ) ),
			'Reference'    => $ref,
			'1904 ID'  => c1904_customer_code( $user_id ),
		),
		'Hi ' . $u->display_name . ', your wallet top-up was successful.'
	);
}

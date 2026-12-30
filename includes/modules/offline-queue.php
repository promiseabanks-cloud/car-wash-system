<?php
/**
 * Offline queue for the Windows desktop app: expenses and stock counts entered without internet, sent later.
 * Owns: the ?oc19q= endpoint on the staff site (load / expense / stock, and members / visit for membership-offline.php). Reuses c1904_record_expense() and c1904_inv_record(),
 * so every rule, role check and alert email is the same as entering the item online. No core file is patched.
 * Idempotent: each queued item has a client key; a repeat returns the first result (option oc19q_<md5 key>).
 *
 * @package 1904-core
 */
defined( 'ABSPATH' ) || exit;

const OC19Q_MAX_FILE = 8 * MB_IN_BYTES;

function oc19q_allowed() {
	return function_exists( 'c1904_is_staff_site' ) && c1904_is_staff_site() && is_user_logged_in() && current_user_can( 'c1904_staff' );
}

function oc19q_load() {
	$inv  = array();
	$side = function_exists( 'c1904_inv_side' ) ? c1904_inv_side() : '';
	if ( $side && function_exists( 'c1904_inv_items' ) ) {
		foreach ( c1904_inv_items() as $it ) {
			$inv[] = array( (int) $it->id, (string) $it->name, (string) $it->unit );
		}
	}
	$can = function_exists( 'c1904_can_expenses' ) && c1904_can_expenses();
	return array(
		'can_expense' => $can,
		'cats'        => $can ? array_values( c1904_expense_categories() ) : array(),
		'sides'       => $can ? c1904_expense_sides() : array(),
		'stock_side'  => $side,
		'stock'       => $inv,
	);
}

/** Runs once per client key. $run returns int id or WP_Error. */
function oc19q_once( $key, $digest, callable $run ) {
	$opt  = 'oc19q_' . md5( $key );
	$prior = get_option( $opt );
	if ( is_array( $prior ) ) {
		return $prior['digest'] === $digest ? (int) $prior['id'] : new WP_Error( 'oc19q', 'This offline entry key was already used for a different entry.' );
	}
	$id = $run();
	if ( ! is_wp_error( $id ) ) {
		add_option( $opt, array( 'digest' => $digest, 'id' => (int) $id, 'uid' => get_current_user_id() ), '', false );
	}
	return $id;
}

function oc19q_expense( array $s ) {
	if ( ! function_exists( 'c1904_record_expense' ) || ! c1904_can_expenses() ) {
		return new WP_Error( 'oc19q', 'This account cannot add expenses.' );
	}
	$p    = is_array( $s['post'] ?? null ) ? $s['post'] : array();
	$post = array();
	foreach ( array( 'category', 'category_other', 'item', 'quantity', 'litres', 'amount', 'spent_on', 'note', 'unit' ) as $k ) {
		$post[ $k ] = isset( $p[ $k ] ) && is_scalar( $p[ $k ] ) ? (string) $p[ $k ] : '';
	}
	$f   = is_array( $s['file'] ?? null ) ? $s['file'] : array();
	$raw = base64_decode( (string) ( $f['b64'] ?? '' ), true );
	if ( false === $raw || '' === $raw || strlen( $raw ) > OC19Q_MAX_FILE ) {
		return new WP_Error( 'oc19q', 'The proof photo is missing or too large.' );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$name = sanitize_file_name( (string) ( $f['name'] ?? 'proof.jpg' ) );
	$tmp  = wp_tempnam( $name );
	if ( ! $tmp || false === file_put_contents( $tmp, $raw ) ) {
		return new WP_Error( 'oc19q', 'The server could not store the proof photo.' );
	}
	// Not a browser upload: expenses.php saves it with wp_handle_sideload when this flag is set.
	$GLOBALS['c1904_proof_sideload'] = true;
	$id = c1904_record_expense( $post, array( 'name' => $name, 'tmp_name' => $tmp, 'size' => strlen( $raw ), 'error' => UPLOAD_ERR_OK, 'type' => '' ), get_current_user_id() );
	unset( $GLOBALS['c1904_proof_sideload'] );
	if ( file_exists( $tmp ) ) {
		@unlink( $tmp ); // phpcs:ignore
	}
	return $id;
}

function oc19q_stock( array $s ) {
	if ( ! function_exists( 'c1904_inv_side' ) || ! ( $side = c1904_inv_side() ) ) {
		return new WP_Error( 'oc19q', 'This account does not count stock.' );
	}
	$counts = is_array( $s['counts'] ?? null ) ? $s['counts'] : array();
	if ( ! $counts || count( $counts ) > 500 ) {
		return new WP_Error( 'oc19q', 'Nothing to save.' );
	}
	$valid = array();
	foreach ( c1904_inv_items() as $it ) {
		$valid[ (int) $it->id ] = true;
	}
	foreach ( $counts as $c ) {
		if ( ! is_array( $c ) || ! isset( $valid[ (int) ( $c['item_id'] ?? 0 ) ] ) || ! is_numeric( $c['qty'] ?? null ) || $c['qty'] < 0 || $c['qty'] > 1000000 ) {
			return new WP_Error( 'oc19q', 'A stock item or quantity is not valid.' );
		}
	}
	foreach ( $counts as $c ) {
		c1904_inv_record( (int) $c['item_id'], $side, (float) $c['qty'], 'Counted offline on the desktop app' );
	}
	return count( $counts );
}

add_action(
	'template_redirect',
	function () {
		if ( ! isset( $_GET['oc19q'] ) ) {
			return;
		}
		nocache_headers();
		if ( ! oc19q_allowed() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! wp_verify_nonce( $_SERVER['HTTP_X_OC19'] ?? '', 'oc19' ) ) { // phpcs:ignore
			wp_send_json( false, 403 );
		}
		$mode = sanitize_key( $_GET['oc19q'] ); // phpcs:ignore
		if ( 'load' === $mode ) {
			wp_send_json( oc19q_load() );
		}
		$s = json_decode( file_get_contents( 'php://input' ), true );
		if ( 'members' === $mode ) {
			$pack = function_exists( 'c1904_mbo_pack' ) ? c1904_mbo_pack( strtoupper( (string) ( is_array( $s ) ? $s['desk'] ?? '' : '' ) ) ) : null;
			wp_send_json( $pack ? $pack : false, $pack ? 200 : 403 );
		}
		if ( ! is_array( $s ) || ! is_string( $s['key'] ?? null ) || ! preg_match( '/^[A-Za-z0-9-]{20,64}$/', $s['key'] ) || ! in_array( $mode, array( 'expense', 'stock', 'visit' ), true ) ) {
			wp_send_json( array( 'error' => 'Bad request.' ), 400 );
		}
		$id = oc19q_once( $s['key'], hash( 'sha256', wp_json_encode( $s ) ), function () use ( $mode, $s ) {
			if ( 'visit' === $mode ) {
				return function_exists( 'c1904_mbo_visit' ) && c1904_mb_counter_ok() ? c1904_mbo_visit( (int) ( $s['uid'] ?? 0 ), (int) ( $s['at'] ?? 0 ), (string) ( $s['want'] ?? '' ), get_current_user_id() ) : new WP_Error( 'oc19q', 'This account cannot check members in.' );
			}
			return 'expense' === $mode ? oc19q_expense( $s ) : oc19q_stock( $s );
		} );
		if ( is_wp_error( $id ) ) {
			wp_send_json( array( 'error' => $id->get_error_message() ), 409 );
		}
		wp_send_json( array( 'id' => (int) $id ) );
	},
	-98
);

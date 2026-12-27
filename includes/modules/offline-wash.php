<?php
/**
 * Offline wash log: the car wash floor keeps logging when the internet is down, and the washes are sent when it returns.
 * Owns: the ?ow19= endpoint on the staff site (me / save / copy), assets/offline-wash.js and .css, transients ow19_<md5 key>.
 *
 * How it works
 * - The log form is saved through ?ow19=save instead of a page post. If the server cannot be reached the wash goes
 *   into IndexedDB on the device and is sent later. It uses c1904_record_wash(), so every rule, price and email is the same.
 * - Each wash carries a key made on the device. Sending it twice gives back the first result, never a second wash.
 * - The wash keeps the time it was logged: the device sends how long ago that was, so a wrong device clock does not matter.
 * - The device keeps one copy of the blank log form (prices, washers, car list; no customers, balances or sales) in the
 *   Cache Storage entry "wash19". The service worker in install.php shows it when a page cannot load.
 *
 * @package 1904-core
 */
defined( 'ABSPATH' ) || exit;

const OW19_MAX_AGE = 7 * DAY_IN_SECONDS;

function ow19_allowed() {
	return function_exists( 'c1904_is_staff_site' ) && c1904_is_staff_site() && ! isset( $_GET['pv19'] ) // phpcs:ignore WordPress.Security.NonceVerification
		&& is_user_logged_in() && c1904_is_staff() && c1904_on_floor( 'carwash' );
}

/** Changes whenever the saved copy of the form would be out of date: person, prices, washers, or the app itself. */
function ow19_sig() {
	$files = array();
	foreach ( array( 'assets/app.css', 'assets/app.js', 'assets/offline-wash.js', 'assets/offline-wash.css', 'includes/staff-screens.php' ) as $f ) {
		$files[] = c1904_asset_ver( $f );
	}
	return md5( wp_json_encode( array( get_current_user_id(), $files, c1904_wash_types(), c1904_has_washers() ? c1904_washer_options( 0 ) : '', get_option( 't14_wash' ) ) ) );
}

/** Saves one wash sent by the device. Returns the wash id or WP_Error. */
function ow19_save( array $s ) {
	parse_str( (string) $s['post'], $post );
	unset( $post['m14'], $post['wash_id'] );
	$age = max( 0, (int) round( ( (float) ( $s['now'] ?? 0 ) - (float) ( $s['at'] ?? 0 ) ) / 1000 ) );
	if ( $age > OW19_MAX_AGE ) {
		return new WP_Error( 'ow19_old', 'This wash is more than 7 days old. Ask the super admin to add it as a missed wash.' );
	}
	$at = $age > 90 ? wp_date( 'Y-m-d H:i:s', time() - $age ) : '';
	if ( array_sum( (array) get_option( 't14_wash', array( 0, 0 ) ) ) && function_exists( 't14_wash' ) ) {
		return t14_wash( $post, get_current_user_id(), $at );
	}
	return c1904_record_wash( $post, get_current_user_id(), $at );
}

/** Runs once per device key, also when the same wash arrives twice at the same moment. */
function ow19_once( array $s ) {
	global $wpdb;
	$name   = 'ow19_' . md5( $s['key'] );
	$digest = md5( get_current_user_id() . '|' . $s['post'] );
	if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $name ) ) ) {
		return new WP_Error( 'ow19_busy', 'Still saving.' );
	}
	$prior = get_transient( $name );
	if ( is_array( $prior ) ) {
		$id = $prior[0] === $digest ? (int) $prior[1] : new WP_Error( 'ow19_used', 'This wash was already saved with other details. Check Today before you log it again.' );
	} else {
		$id = ow19_save( $s );
		if ( ! is_wp_error( $id ) ) {
			set_transient( $name, array( $digest, (int) $id ), 30 * DAY_IN_SECONDS );
		}
	}
	$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	return $id;
}

add_action(
	'template_redirect',
	function () {
		$mode = isset( $_GET['ow19'] ) ? sanitize_key( $_GET['ow19'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $mode, array( 'me', 'save' ), true ) || ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() ) {
			return;
		}
		nocache_headers();
		if ( 'me' === $mode ) { // Who is signed in now, with a fresh token for sending.
			wp_send_json( array( 'uid' => get_current_user_id(), 'can' => ow19_allowed(), 'nonce' => ow19_allowed() ? wp_create_nonce( 'ow19' ) : '' ) );
		}
		if ( ! ow19_allowed() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! wp_verify_nonce( $_SERVER['HTTP_X_OW19'] ?? '', 'ow19' ) ) { // phpcs:ignore
			wp_send_json( array( 'auth' => false ), 403 );
		}
		$s = json_decode( file_get_contents( 'php://input' ), true );
		if ( ! is_array( $s ) || ! is_string( $s['key'] ?? null ) || ! preg_match( '/^[a-f0-9-]{32,40}$/', $s['key'] ) || ! is_string( $s['post'] ?? null ) || strlen( $s['post'] ) > 20000 ) {
			wp_send_json( array( 'error' => 'This wash could not be read.' ), 409 );
		}
		if ( (int) ( $s['uid'] ?? 0 ) !== get_current_user_id() ) {
			wp_send_json( array( 'auth' => false ), 403 );
		}
		ignore_user_abort( true ); // The connection may drop while we save.
		$id = ow19_once( $s );
		if ( is_wp_error( $id ) ) {
			wp_send_json( array( 'error' => $id->get_error_message(), 'code' => $id->get_error_code() ), 'ow19_busy' === $id->get_error_code() ? 503 : 409 );
		}
		$w   = c1904_get_wash( $id );
		$msg = $w ? sprintf( 'Saved: %s %s · %s · %s. Alert sent.', $w->make, $w->plate, c1904_naira( $w->amount ), c1904_label( c1904_payment_labels(), $w->payment_method ) ) : 'Wash saved.';
		wp_send_json( array( 'id' => (int) $id, 'go' => add_query_arg( 'c1904_msg', rawurlencode( $msg ), c1904_staff_link( 'today' ) ) ) );
	},
	-98
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! function_exists( 'c1904_is_shell_site' ) || ! c1904_is_shell_site() || ! c1904_is_staff_site() || isset( $_GET['pv19'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$can = ow19_allowed();
		if ( ! $can && is_user_logged_in() ) {
			return;
		}
		$copy = $can && 'copy' === ( $_GET['ow19'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		wp_enqueue_style( 'c1904-ow', C1904_URL . 'assets/offline-wash.css', array( 'c1904-app' ), c1904_asset_ver( 'assets/offline-wash.css' ) );
		wp_enqueue_script( 'c1904-ow', C1904_URL . 'assets/offline-wash.js', array( 'c1904-app' ), c1904_asset_ver( 'assets/offline-wash.js' ), true );
		wp_localize_script(
			'c1904-ow',
			'C1904OW',
			$can ? array(
				'uid'   => (string) get_current_user_id(),
				'name'  => c1904_first_name( wp_get_current_user() ),
				'nonce' => $copy ? '' : wp_create_nonce( 'ow19' ),
				'sig'   => ow19_sig(),
				'copy'  => $copy ? '1' : '',
			) : array( 'uid' => '0' )
		);
		if ( $copy ) { // The saved copy holds nothing private, so the idle log-out has nothing to protect (and could not log back in offline).
			wp_add_inline_script( 'c1904-sa', 'if(window.C1904SA)C1904SA.in=false;', 'before' );
		}
	},
	102
);

<?php
defined( 'ABSPATH' ) || exit;

/**
 * Staff session rules and the welcome moment (0.22.0 draft).
 *
 * Owns:
 *  - Auto log-out: a staff member who leaves the app for an hour (no taps, no page loads) is logged out, so an
 *    open tab on a shared phone or desk cannot be used by someone else. Server side is the real gate; the browser
 *    script only shows a "Still there?" warning and logs out sooner on a sleeping phone.
 *  - Counter exemption: the cafe counter (and its receipt, orders and customer screens) never idle-logs out. It keeps
 *    itself alive with a ping and is logged out at one fixed end of day (site option c1904_counter_cutoff, hour 0-23,
 *    default 21 = 9 pm Lagos).
 *  - Staff cookies last 12 hours at most (was 14 days).
 *  - The welcome overlay (name, designation, thumbs up) shown once after each staff log-in, and "pick up where you left off".
 *  - Helpers for the staff log-in screen (c1904_sa_designation).
 *
 * Does not touch the 5-try lockout (security.php) or the hidden login gate (login-gate.php).
 */

const C1904_SA_IDLE = HOUR_IN_SECONDS;

/** Hour of day (0-23, site time) when the counter is logged out. */
function c1904_sa_cutoff_hour() {
	$h = (int) get_site_option( 'c1904_counter_cutoff', 21 );
	return ( $h >= 0 && $h <= 23 ) ? $h : 21;
}

/** Nice name for a staff member's job: Head Chef, Barista, CEO, HR, Clerk... */
function c1904_sa_designation( $u ) {
	if ( function_exists( 'cafe1904_service_roles' ) ) {
		$map = cafe1904_service_roles();
		foreach ( (array) $u->roles as $r ) {
			if ( isset( $map[ $r ] ) ) {
				return $map[ $r ];
			}
		}
	}
	return function_exists( 'c1904_role_label' ) ? c1904_role_label( $u ) : 'Team';
}

/** True when this request is the cafe counter or a screen that must stay open all day. */
function c1904_sa_is_counter() {
	$tab = sanitize_key( $_GET['tab'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( isset( $_GET['kitchen'] ) || isset( $_GET['cafe_display'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return true;
	}
	if ( '' === $tab && 'cafe' === sanitize_key( $_GET['app'] ?? '' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return true;
	}
	$yes = in_array( $tab, array( 'cafe', 'cafe_receipt', 'cafe_orders', 'cafe_screen' ), true );
	return (bool) apply_filters( 'c1904_session_counter', $yes, $tab );
}

/** Unix time of the next counter cut-off after $from. */
function c1904_sa_next_cutoff( $from ) {
	$tz   = wp_timezone();
	$d    = ( new DateTimeImmutable( '@' . (int) $from ) )->setTimezone( $tz )->setTime( c1904_sa_cutoff_hour(), 0, 0 );
	$ts   = $d->getTimestamp();
	return $ts > $from ? $ts : $d->modify( '+1 day' )->getTimestamp();
}

/** 'idle', 'eod' or '' for the signed-in user right now. $counter says the request is a counter screen. */
function c1904_sa_expired( $uid, $counter ) {
	$now  = time();
	$seen = (int) get_user_meta( $uid, 'c1904_last_seen', true );
	$in   = (int) get_user_meta( $uid, 'c1904_login_at', true );
	if ( ! $seen || ! $in ) {
		return ''; // Logged in before this feature: start the clock now rather than throw everybody out.
	}
	if ( $counter ) {
		return $now >= c1904_sa_next_cutoff( $in ) ? 'eod' : '';
	}
	return ( $now - $seen ) > C1904_SA_IDLE ? 'idle' : '';
}

function c1904_sa_touch( $uid ) {
	$seen = (int) get_user_meta( $uid, 'c1904_last_seen', true );
	if ( time() - $seen > 30 ) {
		update_user_meta( $uid, 'c1904_last_seen', time() );
	}
}

function c1904_sa_on() {
	return function_exists( 'c1904_is_staff_site' ) && c1904_is_staff_site() && ! ( defined( 'C1904_SESSION_RULES_OFF' ) && C1904_SESSION_RULES_OFF );
}

/** Staff cookies: 12 hours, not 14 days. */
add_filter(
	'auth_cookie_expiration',
	function ( $len, $uid ) {
		return c1904_sa_on() && user_can( $uid, 'c1904_staff' ) ? 12 * HOUR_IN_SECONDS : $len;
	},
	20,
	2
);

/** Start of a session: stamp it and set the one-minute welcome flag. */
add_action(
	'wp_login',
	function ( $login, $user ) {
		if ( ! c1904_sa_on() || ! user_can( $user, 'c1904_staff' ) ) {
			return;
		}
		update_user_meta( $user->ID, 'c1904_login_at', time() );
		update_user_meta( $user->ID, 'c1904_last_seen', time() );
		if ( ! headers_sent() ) {
			setcookie( 'c1904_welcome', '1', time() + 90, '/', '', is_ssl(), false );
		}
	},
	20,
	2
);

/** The gate: full page loads only (not ajax, REST, cron, wp-admin, logout). */
add_action(
	'init',
	function () {
		if ( ! c1904_sa_on() || ! is_user_logged_in() || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}
		if ( false !== strpos( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), '/wp-json/' ) || isset( $_GET['rest_route'] ) || 'logout' === ( $_GET['action'] ?? '' ) ) { // phpcs:ignore
			return;
		}
		$uid = get_current_user_id();
		if ( ! user_can( $uid, 'c1904_staff' ) ) {
			return;
		}
		$why = c1904_sa_expired( $uid, c1904_sa_is_counter() );
		if ( $why ) {
			c1904_sa_end( $uid, $why );
		}
		c1904_sa_touch( $uid );
	},
	5
);

/** Ends the session and sends the person to the log-in screen with a friendly note. */
function c1904_sa_end( $uid, $why ) {
	delete_user_meta( $uid, 'c1904_last_seen' );
	delete_user_meta( $uid, 'c1904_login_at' );
	wp_destroy_current_session();
	wp_clear_auth_cookie();
	wp_set_current_user( 0 );
	nocache_headers();
	wp_safe_redirect( add_query_arg( 'out', $why, home_url( '/' ) ) );
	exit;
}

/** Keep-alive from the browser. counter=1 is honoured only for people who can use the cafe. */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'c1904/v1',
			'/ping',
			array(
				'methods'             => 'POST',
				'permission_callback' => fn() => c1904_sa_on() && current_user_can( 'c1904_staff' ),
				'callback'            => function ( WP_REST_Request $r ) {
					$uid     = get_current_user_id();
					$counter = (bool) $r->get_param( 'counter' ) && ( is_super_admin( $uid ) || ( function_exists( 'c1904_in_unit' ) && c1904_in_unit( 'cafe' ) ) || current_user_can( 'c1904_staff' ) && function_exists( 'cafe1904_service_role' ) && '' !== cafe1904_service_role() );
					$why     = c1904_sa_expired( $uid, $counter );
					if ( $why ) {
						return new WP_REST_Response( array( 'expired' => $why ), 401 );
					}
					if ( $r->get_param( 'active' ) || $counter ) {
						c1904_sa_touch( $uid );
					}
					return rest_ensure_response( array( 'ok' => true ) );
				},
			)
		);
	}
);

/** Assets for the staff site: log-in screen styling, welcome overlay, idle watcher. */
add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! c1904_sa_on() ) {
			return;
		}
		wp_enqueue_style( 'c1904-sa', C1904_URL . 'assets/staff-auth.css', array( 'c1904-app' ), c1904_asset_ver( 'assets/staff-auth.css' ) );
		wp_enqueue_script( 'c1904-sa', C1904_URL . 'assets/staff-auth.js', array( 'c1904-app' ), c1904_asset_ver( 'assets/staff-auth.js' ), true );
		$cfg = array(
			'in'      => false,
			'idleMs'  => C1904_SA_IDLE * 1000,
			'warnMs'  => 120000,
			'ping'    => esc_url_raw( rest_url( 'c1904/v1/ping' ) ),
			'home'    => home_url( '/' ),
		);
		if ( is_user_logged_in() && current_user_can( 'c1904_staff' ) ) {
			$u        = wp_get_current_user();
			$counter  = c1904_sa_is_counter();
			$login_at = (int) get_user_meta( $u->ID, 'c1904_login_at', true );
			$cfg      = array_merge(
				$cfg,
				array(
					'in'      => true,
					'uid'     => $u->ID,
					'name'    => c1904_first_name( $u ),
					'full'    => $u->display_name,
					'role'    => c1904_sa_designation( $u ),
					'email'   => $u->user_email,
					'avatar'  => function_exists( 'c1904_avatar_url' ) ? c1904_avatar_url( $u->ID ) : '',
					'counter' => $counter,
					'cutoff'  => $counter ? c1904_sa_next_cutoff( $login_at ?: time() ) * 1000 : 0,
					'cutHour' => c1904_sa_cutoff_hour(),
					'logout'  => add_query_arg( 'out', $counter ? 'eod' : 'idle', wp_logout_url( home_url( '/' ) ) ),
					'nonce'   => wp_create_nonce( 'wp_rest' ),
					'resume'  => ! current_user_can( 'c1904_manage' ), // Managers and up always start on their overview.
					'greet'   => function_exists( 'c1904_greeting' ) ? c1904_greeting() : 'Welcome',
				)
			);
		}
		wp_localize_script( 'c1904-sa', 'C1904SA', $cfg );
	},
	101
);

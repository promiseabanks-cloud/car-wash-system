<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Hidden log-in address (added in 0.9.0).
 * - wp-login.php, wp-signup.php, wp-activate.php and wp-admin (when logged out) answer "not found".
 * - The WordPress log-in for the super admin lives at a secret address: https://<any site>/<slug>/
 * - WordPress's own password-reset and sign-up pages are switched off; resets go through the
 *   1904 app screens (app.1904solutions.com/?tab=forgot, admin.1904solutions.com/?tab=forgot).
 * - Customers still log in at app.1904solutions.com and staff at admin.1904solutions.com, as before.
 *
 * Emergency switch: define( 'C1904_LOGIN_GATE_OFF', true ); in wp-config.php turns all of this off.
 * The slug is the network option c1904_login_slug (or the constant C1904_LOGIN_SLUG).
 */

function c1904_gate_on() {
	return ! ( defined( 'C1904_LOGIN_GATE_OFF' ) && C1904_LOGIN_GATE_OFF ) && '' !== c1904_login_slug() && ! ( defined( 'WP_CLI' ) && WP_CLI );
}

function c1904_login_slug() {
	if ( defined( 'C1904_LOGIN_SLUG' ) && C1904_LOGIN_SLUG ) {
		return trim( (string) C1904_LOGIN_SLUG, '/' );
	}
	return trim( (string) get_site_option( 'c1904_login_slug', '' ), '/' );
}

/** The request path without the site's own path, e.g. "wp-login.php" or "my-slug". */
function c1904_request_path() {
	$path = rawurldecode( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ) ); // phpcs:ignore
	return trim( preg_replace( '#/+#', '/', $path ), '/' );
}

function c1904_is_gate_request() {
	return c1904_gate_on() && strtolower( c1904_request_path() ) === strtolower( c1904_login_slug() );
}

function c1904_is_blocked_core_page() {
	if ( ! c1904_gate_on() ) {
		return false;
	}
	$file = strtolower( basename( c1904_request_path() ) );
	return in_array( $file, array( 'wp-login.php', 'wp-signup.php', 'wp-activate.php', 'wp-register.php' ), true )
		|| ( 'wp-login.php' === strtolower( basename( (string) ( $_SERVER['SCRIPT_NAME'] ?? '' ) ) ) && ! c1904_is_gate_request() ); // phpcs:ignore
}

function c1904_not_found() {
	nocache_headers();
	status_header( 404 );
	header( 'Content-Type: text/html; charset=utf-8' );
	echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Not found</title>'
		. '<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#0E1B3D;color:#fff;font:16px/1.5 system-ui,sans-serif;text-align:center;padding:24px">'
		. '<div><div style="font:800 32px system-ui;margin-bottom:8px">Page not found</div><p style="opacity:.75;margin:0 0 20px">This page does not exist.</p>'
		. '<a href="' . esc_url( home_url( '/' ) ) . '" style="font-weight:700;color:#FFC531">Go to the home page</a></div></body>';
	exit;
}

/** Where people go to reset a forgotten password now: the staff app's own screen. */
function c1904_forgot_url() {
	return c1904_is_app_site() ? c1904_app_url( '/?tab=forgot' ) : c1904_staff_url( '/?tab=forgot' );
}

/** https://host/wp-login.php?x=1 becomes https://host/<slug>/?x=1 */
function c1904_gate_rewrite( $url ) {
	if ( ! c1904_gate_on() || false === strpos( (string) $url, 'wp-login.php' ) ) {
		return $url;
	}
	return preg_replace( '#/wp-login\.php#', '/' . c1904_login_slug() . '/', $url, 1 );
}

add_action(
	'plugins_loaded',
	function () {
		if ( ! c1904_gate_on() ) {
			return;
		}
		// Short links like /login and /admin must not point at the real log-in page.
		remove_action( 'template_redirect', 'wp_redirect_admin_locations', 1000 );
		if ( c1904_is_gate_request() ) {
			$GLOBALS['pagenow'] = 'wp-login.php'; // phpcs:ignore
		}
	},
	1
);

add_action(
	'wp_loaded',
	function () {
		if ( ! c1904_gate_on() ) {
			return;
		}
		if ( c1904_is_blocked_core_page() ) {
			c1904_not_found();
		}
		$script = strtolower( basename( (string) ( $_SERVER['SCRIPT_NAME'] ?? '' ) ) ); // phpcs:ignore
		if ( is_admin() && ! is_user_logged_in() && ! wp_doing_ajax() && ! wp_doing_cron() && ! in_array( $script, array( 'admin-post.php', 'admin-ajax.php' ), true ) ) {
			// The Novamira connector's sign-in pages must still send a logged-out super admin to log in.
			$page = sanitize_key( $_GET['page'] ?? '' ); // phpcs:ignore
			if ( ! in_array( $page, array( 'novamira-oauth-authorize', 'novamira-oauth-consent', 'novamira-oauth-device' ), true ) ) {
				c1904_not_found();
			}
		}
		if ( c1904_is_gate_request() ) {
			$act = sanitize_key( $_REQUEST['action'] ?? 'login' ); // phpcs:ignore
			if ( in_array( $act, array( 'lostpassword', 'retrievepassword', 'resetpass', 'rp', 'register', 'checkemail' ), true ) ) {
				wp_safe_redirect( c1904_forgot_url() );
				exit;
			}
			if ( ! in_array( $act, array( 'login', 'logout', 'postpass', 'confirm_admin_email', 'confirmaction' ), true ) ) {
				$_REQUEST['action'] = 'login';
				$_GET['action']     = 'login';
			}
			global $error, $interim_login, $action, $user_login; // phpcs:ignore -- wp-login.php expects these in global scope.
			@require_once ABSPATH . 'wp-login.php'; // phpcs:ignore
			exit;
		}
	},
	1
);

foreach ( array( 'site_url', 'network_site_url', 'wp_redirect', 'login_url', 'logout_url' ) as $c1904_hook ) {
	add_filter( $c1904_hook, 'c1904_gate_rewrite', 99 );
}
add_filter(
	'lostpassword_url',
	function ( $url ) {
		return c1904_gate_on() ? c1904_forgot_url() : $url;
	},
	99
);
add_filter(
	'register_url',
	function ( $url ) {
		return c1904_gate_on() ? home_url( '/' ) : $url;
	},
	99
);

// Our own three addresses are safe redirect targets from any of the sites.
add_filter(
	'allowed_redirect_hosts',
	function ( $hosts ) {
		return array_unique( array_merge( (array) $hosts, array( C1904_APP_DOMAIN, C1904_STAFF_DOMAIN, (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) ) ) );
	}
);

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Security hardening (added in 0.9.0):
 * - Log-in limits on every site and every log-in form (wp-login.php, the app and staff screens).
 * - Limits on password-reset and sign-up requests from one address.
 * - XML-RPC off, and the user list hidden from visitors (stops username harvesting).
 * - Safe browser headers.
 * - Expense proofs and staff-report evidence are private: served only through a checked link.
 * - CSV exports cannot smuggle spreadsheet formulas.
 * - Email confirmation for new customer accounts and for email changes.
 */

const C1904_LOGIN_MAX_IP   = 5;   // Failed log-ins from one address before a pause.
const C1904_LOGIN_MAX_USER = 5;   // Failed log-ins on one account (from anywhere) before a pause.
const C1904_LOGIN_WINDOW   = 15 * MINUTE_IN_SECONDS;

/** The visitor's address. Only REMOTE_ADDR: forwarded headers can be faked. */
function c1904_client_ip() {
	return preg_replace( '/[^0-9a-fA-F:.]/', '', (string) ( $_SERVER['REMOTE_ADDR'] ?? '' ) );
}

/** Counts something per key in a network-wide transient. Returns the new count. */
function c1904_bump( $bucket, $key, $ttl ) {
	$k = 'c1904_' . $bucket . '_' . md5( strtolower( (string) $key ) );
	$n = (int) get_site_transient( $k ) + 1;
	set_site_transient( $k, $n, $ttl );
	return $n;
}

function c1904_count( $bucket, $key ) {
	return (int) get_site_transient( 'c1904_' . $bucket . '_' . md5( strtolower( (string) $key ) ) );
}

function c1904_reset_count( $bucket, $key ) {
	delete_site_transient( 'c1904_' . $bucket . '_' . md5( strtolower( (string) $key ) ) );
}

/** The account a log-in name points at (email or username), so both spellings share one counter. */
function c1904_login_key( $username ) {
	$username = trim( (string) $username );
	$u        = is_email( $username ) ? get_user_by( 'email', $username ) : get_user_by( 'login', $username );
	return $u ? 'u' . $u->ID : 'n' . strtolower( $username );
}

function c1904_login_locked( $username ) {
	return c1904_count( 'fail_ip', c1904_client_ip() ) >= C1904_LOGIN_MAX_IP
		|| ( '' !== trim( (string) $username ) && c1904_count( 'fail_user', c1904_login_key( $username ) ) >= C1904_LOGIN_MAX_USER );
}

// Runs after every other check, so a correct password still cannot get through during a pause.
add_filter(
	'authenticate',
	function ( $user, $username, $password ) {
		if ( '' === (string) $username && '' === (string) $password ) {
			return $user;
		}
		if ( c1904_login_locked( $username ) ) {
			return new WP_Error( 'c1904_locked', 'Too many tries. For your safety, log in is paused for 15 minutes. You can reset your password by email meanwhile.' );
		}
		return $user;
	},
	99,
	3
);

add_action(
	'wp_login_failed',
	function ( $username, $error = null ) {
		if ( $error instanceof WP_Error && 'c1904_locked' === $error->get_error_code() ) {
			return; // Do not extend the pause on every blocked try.
		}
		c1904_bump( 'fail_ip', c1904_client_ip(), C1904_LOGIN_WINDOW );
		if ( '' !== trim( (string) $username ) ) {
			c1904_bump( 'fail_user', c1904_login_key( $username ), C1904_LOGIN_WINDOW );
		}
	},
	10,
	2
);

add_action(
	'wp_login',
	function ( $login, $user ) {
		c1904_reset_count( 'fail_user', 'u' . $user->ID );
	},
	10,
	2
);

/** True when this address has asked for $what more than $max times in $ttl. Counts the request. */
function c1904_too_many( $what, $max, $ttl = HOUR_IN_SECONDS ) {
	return c1904_bump( 'req_' . $what, c1904_client_ip(), $ttl ) > $max;
}

/* ---------- Less for attackers to work with ---------- */

add_filter( 'xmlrpc_enabled', '__return_false' );
add_filter( 'xmlrpc_methods', '__return_empty_array' );
add_filter(
	'wp_headers',
	function ( $h ) {
		unset( $h['X-Pingback'] );
		return $h;
	}
);
remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );

// The user list (and the usernames in it) only for people who can manage users.
add_filter(
	'rest_endpoints',
	function ( $endpoints ) {
		if ( current_user_can( 'list_users' ) ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) && '/wp/v2/users/me' !== $route ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}
);

add_filter(
	'wp_sitemaps_add_provider',
	function ( $provider, $name ) {
		return 'users' === $name ? false : $provider;
	},
	10,
	2
);

// ?author=1 and /author/name/ give away log-in names: send visitors to the home page instead.
add_action(
	'template_redirect',
	function () {
		if ( ( is_author() || isset( $_GET['author'] ) ) && ! current_user_can( 'list_users' ) ) { // phpcs:ignore
			wp_safe_redirect( home_url( '/' ), 301 );
			exit;
		}
	},
	1
);

/* ---------- Browser safety headers ---------- */

function c1904_security_headers() {
	if ( headers_sent() ) {
		return;
	}
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: geolocation=(), payment=(), usb=(), interest-cohort=()' );
	if ( is_ssl() ) {
		header( 'Strict-Transport-Security: max-age=31536000' );
	}
}
add_action( 'send_headers', 'c1904_security_headers' );
add_action( 'login_init', 'c1904_security_headers' );
add_action( 'admin_init', 'c1904_security_headers' );

/* ---------- Private files: expense proofs and report evidence ---------- */

/** Folders under the staff site's uploads that must never be opened directly. */
function c1904_private_dirs() {
	return array( '1904-expenses', '1904-reports' );
}

/** Puts a "deny everyone" rule in each private folder. Safe to call often. */
function c1904_protect_private_dirs() {
	$up = wp_upload_dir( null, false );
	foreach ( c1904_private_dirs() as $d ) {
		$dir = $up['basedir'] . '/' . $d;
		if ( is_dir( $dir ) && ! file_exists( $dir . '/.htaccess' ) ) {
			@file_put_contents( $dir . '/.htaccess', "# 1904: private files, served only through the staff app.\nRequire all denied\n" ); // phpcs:ignore
		}
	}
}

/** Checked link to a proof or evidence file, e.g. https://admin.../?c1904_file=expense&id=12 */
function c1904_private_file_url( $kind, $id ) {
	return c1904_staff_url( '/?' . http_build_query( array( 'c1904_file' => $kind, 'id' => (int) $id ) ) );
}

/** May the current user open this file? Returns the relative path or ''. */
function c1904_private_file_for( $kind, $id ) {
	$me = get_current_user_id();
	if ( ! $me ) {
		return '';
	}
	if ( 'expense' === $kind ) {
		$e = c1904_get_expense( $id );
		return ( $e && ( current_user_can( 'c1904_expenses' ) || current_user_can( 'c1904_expense_view' ) ) ) ? ( function_exists( 'c1904_exp_file_for' ) ? c1904_exp_file_for( $e ) : (string) $e->proof_file ) : '';
	}
	if ( 'concern' === $kind ) {
		$c = c1904_get_concern( $id );
		if ( ! $c ) {
			return '';
		}
		$reader = c1904_can_read_concerns() && (int) $c->subject_id !== $me;
		return ( $reader || (int) $c->reporter_id === $me ) ? (string) $c->evidence_file : '';
	}
	return '';
}

add_action(
	'init',
	function () {
		if ( ! isset( $_GET['c1904_file'] ) || ! c1904_is_staff_site() ) { // phpcs:ignore
			return;
		}
		nocache_headers();
		if ( ! is_user_logged_in() ) {
			c1904_redirect_with( c1904_staff_url( '/' ), 'Log in first, then open the link again.', true );
		}
		$kind = sanitize_key( $_GET['c1904_file'] ); // phpcs:ignore
		$rel  = c1904_private_file_for( $kind, (int) ( $_GET['id'] ?? 0 ) ); // phpcs:ignore
		$up   = wp_upload_dir( null, false );
		$path = $rel ? realpath( $up['basedir'] . '/' . ltrim( $rel, '/' ) ) : false;
		$ok   = false;
		foreach ( c1904_private_dirs() as $d ) {
			$root = realpath( $up['basedir'] . '/' . $d );
			if ( $path && $root && 0 === strpos( $path, $root . DIRECTORY_SEPARATOR ) && is_file( $path ) ) {
				$ok = true;
			}
		}
		if ( ! $ok ) {
			status_header( 404 );
			exit( 'Not found or not allowed.' );
		}
		c1904_stream_file( $path );
	},
	2
);

/** Sends a file with Range support, so videos play on iPhones. */
function c1904_stream_file( $path ) {
	$size = filesize( $path );
	$type = wp_check_filetype( $path, c1904_expense_mimes() )['type'];
	$type = $type ? $type : 'application/octet-stream';
	$from = 0;
	$to   = $size - 1;
	if ( isset( $_SERVER['HTTP_RANGE'] ) && preg_match( '/bytes=(\d*)-(\d*)/', (string) $_SERVER['HTTP_RANGE'], $m ) ) {
		if ( '' === $m[1] ) {
			$from = max( 0, $size - (int) $m[2] );
		} else {
			$from = (int) $m[1];
			$to   = '' === $m[2] ? $to : min( $to, (int) $m[2] );
		}
		if ( $from > $to || $from >= $size ) {
			status_header( 416 );
			header( 'Content-Range: bytes */' . $size );
			exit;
		}
		status_header( 206 );
		header( 'Content-Range: bytes ' . $from . '-' . $to . '/' . $size );
	} else {
		status_header( 200 );
	}
	while ( ob_get_level() ) {
		ob_end_clean();
	}
	header( 'Content-Type: ' . $type );
	header( 'Content-Length: ' . ( $to - $from + 1 ) );
	header( 'Accept-Ranges: bytes' );
	header( 'Content-Disposition: inline; filename="' . basename( $path ) . '"' );
	header( 'Cache-Control: private, max-age=600' );
	header( 'X-Content-Type-Options: nosniff' );
	$f = fopen( $path, 'rb' ); // phpcs:ignore
	fseek( $f, $from );
	$left = $to - $from + 1;
	while ( $left > 0 && ! feof( $f ) ) {
		$chunk = fread( $f, (int) min( 1048576, $left ) ); // phpcs:ignore
		echo $chunk; // phpcs:ignore
		$left -= strlen( $chunk );
		flush();
	}
	fclose( $f ); // phpcs:ignore
	exit;
}

/* ---------- CSV exports ---------- */

/** Stops a cell like =HYPERLINK(...) running as a formula when the CSV is opened in Excel. */
function c1904_csv_safe( array $row ) {
	return array_map(
		function ( $v ) {
			if ( is_string( $v ) && '' !== $v && ! is_numeric( $v ) && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				return "'" . $v;
			}
			return $v;
		},
		$row
	);
}

/* ---------- Email confirmation ---------- */

function c1904_email_verified( $uid ) {
	return (bool) get_user_meta( (int) $uid, 'c1904_email_verified', true );
}

/**
 * Makes a one-time link that confirms $email for $uid. The token is stored only as a hash.
 * For an email change, $email is the new address and nothing changes until it is clicked.
 */
function c1904_email_confirm_link( $uid, $email ) {
	$token = wp_generate_password( 32, false );
	update_user_meta(
		$uid,
		'c1904_email_confirm',
		array(
			'hash'    => wp_hash( $token . '|' . strtolower( $email ) ),
			'email'   => $email,
			'expires' => time() + 3 * DAY_IN_SECONDS,
		)
	);
	$site = user_can( $uid, 'c1904_staff' ) && ! get_user_meta( $uid, 'c1904_customer', true ) ? c1904_staff_url( '/' ) : c1904_app_url( '/' );
	return add_query_arg( array( 'c1904_confirm' => (int) $uid . '.' . $token ), $site );
}

function c1904_send_email_confirm( $uid, $email = '' ) {
	$u = get_userdata( $uid );
	if ( ! $u ) {
		return false;
	}
	$email  = $email ? $email : $u->user_email;
	$change = strtolower( $email ) !== strtolower( $u->user_email );
	return c1904_send_email(
		$email,
		$change ? 'Confirm your new 1904 email' : 'Confirm your email for 1904',
		array(
			'title'     => $change ? 'One tap to switch your email.' : 'Confirm it&rsquo;s you.',
			'eyebrow'   => '1904 Car Wash',
			'preheader' => 'Tap the button to confirm this email address.',
			'intro'     => '<p style="margin:0">Hi ' . esc_html( c1904_first_name( $u ) ) . ', ' . ( $change ? 'you asked to log in with <b>' . esc_html( $email ) . '</b> from now on. Tap the button to confirm. Until then, your old email keeps working.' : 'please confirm that <b>' . esc_html( $email ) . '</b> is your email, so receipts and password links reach you.' ) . '</p>',
			'cta'       => array( $change ? 'Confirm new email' : 'Confirm my email', c1904_email_confirm_link( $uid, $email ) ),
			'note'      => 'The link works once and expires in 3 days. If this was not you, ignore this email and nothing changes.',
		)
	);
}

add_action(
	'init',
	function () {
		if ( empty( $_GET['c1904_confirm'] ) || ! c1904_is_shell_site() ) { // phpcs:ignore
			return;
		}
		list( $uid, $token ) = array_pad( explode( '.', sanitize_text_field( wp_unslash( $_GET['c1904_confirm'] ) ), 2 ), 2, '' ); // phpcs:ignore
		$uid  = (int) $uid;
		$data = $uid ? get_user_meta( $uid, 'c1904_email_confirm', true ) : null;
		$home = remove_query_arg( 'c1904_confirm' );
		if ( c1904_too_many( 'confirm', 20 ) || ! is_array( $data ) || $data['expires'] < time() || ! hash_equals( $data['hash'], wp_hash( $token . '|' . strtolower( $data['email'] ) ) ) ) {
			c1904_redirect_with( $home, 'That confirmation link has expired or was already used. Ask for a new one from your profile.', true );
		}
		delete_user_meta( $uid, 'c1904_email_confirm' );
		$u = get_userdata( $uid );
		if ( strtolower( $data['email'] ) !== strtolower( $u->user_email ) ) {
			$other = email_exists( $data['email'] );
			if ( $other && (int) $other !== $uid ) {
				c1904_redirect_with( $home, 'Another account already uses that email.', true );
			}
			$r = wp_update_user( array( 'ID' => $uid, 'user_email' => $data['email'] ) ); // WordPress tells the old address.
			if ( is_wp_error( $r ) ) {
				c1904_redirect_with( $home, $r->get_error_message(), true );
			}
		}
		update_user_meta( $uid, 'c1904_email_verified', current_time( 'mysql' ) );
		c1904_redirect_with( $home, 'Email confirmed. Thank you!' );
	},
	3
);

/** Banner on the customer home until the email is confirmed. */
function c1904_verify_banner() {
	$uid = get_current_user_id();
	if ( ! $uid || c1904_email_verified( $uid ) || ! get_user_meta( $uid, 'c1904_customer', true ) ) {
		return;
	}
	echo '<form method="post" class="ui-replynote">' . c1904_nonce( 'resend_confirm' ) . c1904_icon( 'mail' ) . '<span><b>Please confirm your email</b><small>We sent a link to ' . esc_html( wp_get_current_user()->user_email ) . '. Not there? Check spam, or tap Resend.</small></span><button class="ui-btn ui-btn--sm" type="submit">Resend</button></form>'; // phpcs:ignore
}

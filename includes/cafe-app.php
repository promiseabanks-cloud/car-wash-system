<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * 1904 Cafe app shell and the customer screen (0.14.0).
 *
 * The cafe runs as its own app inside the staff site: its own entry (/?app=cafe), install icon and name,
 * look (cafe green, left rail on tablets, tab bar on phones) and navigation. It uses the same logins,
 * roles and wallet as the car wash app.
 *
 * The customer screen is a public page (/?cafe_display=1) that shows the order as the cashier builds it.
 * A short code on that screen is typed once at the counter to link the two. The page holds no secrets:
 * it only ever receives the item names, prices, photos and totals that a customer would see anyway.
 */

/** True on the cafe app's screens. */
function c1904_cafe_mode() {
	return c1904_is_staff_site() && ! empty( c1904_shell()['cafe'] );
}

/** Tabs of the cafe app: key => [ label, icon, needs manager ]. */
function c1904_cafe_nav() {
	$nav = array(
		'cafe_dash'   => array( 'Stats', 'spark', true ),
		'cafe'        => array( 'Counter', 'cup', false ),
		'cafe_orders' => array( 'Orders', 'receipt', false ),
		'cafe_members' => array( 'Members', 'idcard', false ),
		'cafe_chowdeck' => array( 'Chowdeck', 'bolt', false ),
		'cafe_menu'   => array( 'Menu', 'tag', true ),
		'cafe_sales'  => array( 'Sales', 'chart', true ),
		'cafe_items'  => array( 'Items sold', 'cup', true ),
		'cafe_screen' => array( 'Screen', 'monitor', false ),
	);
	foreach ( $nav as $k => $n ) {
		if ( $n[2] && ! current_user_can( 'c1904_manage' ) ) {
			unset( $nav[ $k ] );
		}
	}
	if ( c1904_multi_unit() && current_user_can( 'c1904_manage' ) ) {
		$nav = array( 'hub' => array( 'Overview', 'home', true ) ) + $nav;
	}
	if ( ! c1904_on_floor( 'cafe' ) ) {
		unset( $nav['cafe'] ); // The counter is for the people who serve.
	}
	if ( ! c1904_multi_unit() ) {
		$nav['profile'] = array( 'Me', 'user', false ); // Cafe-only staff have no More tab.
	}
	return $nav;
}

/* ---------- Idle messages ---------- */

function c1904_cafe_promos_raw() {
	return (string) get_site_option( 'c1904_cafe_promos', '' );
}

function c1904_cafe_promos() {
	$out = array();
	foreach ( preg_split( '/\r?\n/', c1904_cafe_promos_raw() ) as $l ) {
		$l = trim( $l );
		if ( '' !== $l ) {
			$out[] = mb_substr( $l, 0, 120 );
		}
	}
	return array_slice( $out, 0, 8 );
}

/* ---------- Pairing and live state ---------- */

const C1904_CAFE_SCREEN_PREFIX = 'c1904_cs_';

function c1904_cafe_code_ok( $code ) {
	return (bool) preg_match( '/^[A-Z2-9]{6}$/', (string) $code );
}

function c1904_cafe_clean_code( $code ) {
	return strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $code ) );
}

function c1904_cafe_screen_get( $code ) {
	if ( ! c1904_cafe_code_ok( $code ) ) {
		return null;
	}
	$v = get_site_option( C1904_CAFE_SCREEN_PREFIX . $code, null );
	return is_array( $v ) ? $v : null;
}

function c1904_cafe_screen_save( $code, array $v ) {
	$v['seen'] = time();
	update_site_option( C1904_CAFE_SCREEN_PREFIX . $code, $v );
}

function c1904_cafe_screen_new_code() {
	$chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
	for ( $try = 0; $try < 20; $try++ ) {
		$c = '';
		for ( $i = 0; $i < 6; $i++ ) {
			$c .= $chars[ wp_rand( 0, strlen( $chars ) - 1 ) ];
		}
		if ( ! c1904_cafe_screen_get( $c ) ) {
			return $c;
		}
	}
	return '';
}

/** Removes screens nobody has opened for three days. Runs with the daily summary. */
function c1904_cafe_screen_cleanup() {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM $wpdb->sitemeta WHERE meta_key LIKE %s LIMIT 500", $wpdb->esc_like( C1904_CAFE_SCREEN_PREFIX ) . '%' ) ); // phpcs:ignore
	foreach ( (array) $rows as $r ) {
		$v = maybe_unserialize( $r->meta_value );
		if ( ! is_array( $v ) || (int) ( $v['seen'] ?? 0 ) < time() - 3 * DAY_IN_SECONDS ) {
			delete_site_option( $r->meta_key );
		}
	}
}

/** Lines a customer sees for a cart { itemId: qty }, priced from the menu (never from the browser). */
function c1904_cafe_screen_lines( $cart ) {
	$lines = array();
	$total = 0;
	$count = 0;
	foreach ( (array) $cart as $id => $qty ) {
		$qty = max( 0, min( 99, (int) $qty ) );
		$it  = $qty ? c1904_cafe_item( (int) $id ) : null;
		if ( ! $it || ! (int) $it->active ) {
			continue;
		}
		$line    = (int) $it->price * $qty;
		$lines[] = array( 'name' => $it->name, 'qty' => $qty, 'price' => (int) $it->price, 'line' => $line, 'photo' => (string) $it->photo_url );
		$total  += $line;
		$count  += $qty;
	}
	return array( 'lines' => $lines, 'total' => $total, 'count' => $count );
}

/** Tells a linked screen to say thank you after a sale. */
function c1904_cafe_screen_thanks( $code, $o ) {
	$v = c1904_cafe_screen_get( c1904_cafe_clean_code( $code ) );
	if ( ! $v || empty( $v['paired'] ) ) {
		return;
	}
	$v['state']  = 'thanks';
	$v['at']     = time();
	$v['thanks'] = array(
		'no'     => c1904_cafe_receipt_no( $o ),
		'total'  => (int) $o->amount,
		'method' => c1904_label( c1904_payment_labels(), $o->payment_method ),
		'lines'  => array_map( fn( $l ) => array( 'name' => $l['name'], 'qty' => (int) $l['qty'], 'line' => (int) $l['line'] ), c1904_cafe_lines( $o ) ),
	);
	$v['order'] = null;
	c1904_cafe_screen_save( c1904_cafe_clean_code( $code ), $v );
}

/** The menu as the customer screen shows it, plus a short version tag so the screen only reloads it when it changes. */
function c1904_cafe_screen_menu() {
	$out = array();
	foreach ( c1904_cafe_menu() as $g ) {
		$items = array();
		foreach ( $g['items'] as $it ) {
			$items[] = array( 'name' => $it->name, 'price' => (int) $it->price, 'photo' => (string) $it->photo_url, 'out' => (int) $it->sold_out ? 1 : 0, 'desc' => (string) $it->description );
		}
		$out[] = array( 'cat' => $g['cat']->name, 'items' => $items );
	}
	return $out;
}

add_action(
	'rest_api_init',
	function () {
		$ns    = 'c1904/v1';
		$staff = fn() => c1904_is_staff_site() && current_user_can( 'c1904_staff' ) && c1904_in_unit( 'cafe' );
		$open  = fn() => c1904_is_staff_site() && c1904_cafe_enabled();

		// The customer screen asks for a code (or keeps the one it has).
		register_rest_route(
			$ns,
			'/cafe-screen/register',
			array(
				'methods'             => 'POST',
				'permission_callback' => $open,
				'callback'            => function ( WP_REST_Request $r ) {
					$code = c1904_cafe_clean_code( $r->get_param( 'code' ) );
					$v    = c1904_cafe_screen_get( $code );
					if ( ! $v ) {
						if ( c1904_too_many( 'csreg', 30 ) ) {
							return new WP_Error( 'c1904_busy', 'Too many screens asked for a code. Try again later.', array( 'status' => 429 ) );
						}
						$code = c1904_cafe_screen_new_code();
						$v    = array( 'created' => time(), 'paired' => 0, 'state' => 'idle', 'at' => time(), 'order' => null, 'thanks' => null );
					}
					c1904_cafe_screen_save( $code, $v );
					return rest_ensure_response( array( 'code' => $code, 'paired' => ! empty( $v['paired'] ) ) );
				},
			)
		);

		// The customer screen polls this. It only returns what a customer may see.
		register_rest_route(
			$ns,
			'/cafe-screen/state',
			array(
				'methods'             => 'GET',
				'permission_callback' => $open,
				'callback'            => function ( WP_REST_Request $r ) {
					$code = c1904_cafe_clean_code( $r->get_param( 'code' ) );
					$v    = c1904_cafe_screen_get( $code );
					if ( ! $v ) {
						return rest_ensure_response( array( 'known' => false ) );
					}
					$state = (string) ( $v['state'] ?? 'idle' );
					$age   = time() - (int) ( $v['at'] ?? 0 );
					if ( ( 'thanks' === $state && $age > 20 ) || ( 'order' === $state && $age > 600 ) ) {
						$state = 'idle';
					}
					$menu = c1904_cafe_screen_menu();
					$mv   = substr( md5( wp_json_encode( $menu ) . wp_json_encode( c1904_cafe_promos() ) ), 0, 10 );
					$out  = array(
						'known'  => true,
						'paired' => ! empty( $v['paired'] ),
						'state'  => $state,
						'order'  => 'order' === $state ? $v['order'] : null,
						'thanks' => 'thanks' === $state ? $v['thanks'] : null,
						'mv'     => $mv,
					);
					if ( (string) $r->get_param( 'mv' ) !== $mv ) {
						$out['menu']   = $menu;
						$out['promos'] = c1904_cafe_promos();
					}
					$res = rest_ensure_response( $out );
					$res->header( 'Cache-Control', 'no-store' );
					return $res;
				},
			)
		);

		register_rest_route(
			$ns,
			'/cafe-screen/pair',
			array(
				'methods'             => 'POST',
				'permission_callback' => $staff,
				'callback'            => function ( WP_REST_Request $r ) {
					$code = c1904_cafe_clean_code( $r->get_param( 'code' ) );
					$v    = c1904_cafe_screen_get( $code );
					if ( ! $v ) {
						return new WP_Error( 'c1904_pair', 'No screen is showing that code. Check the code on the screen, or refresh the screen.', array( 'status' => 404 ) );
					}
					$v['paired'] = 1;
					$v['by']     = get_current_user_id();
					$v['state']  = 'idle';
					$v['at']     = time();
					c1904_cafe_screen_save( $code, $v );
					return rest_ensure_response( array( 'ok' => true, 'code' => $code ) );
				},
			)
		);

		register_rest_route(
			$ns,
			'/cafe-screen/unpair',
			array(
				'methods'             => 'POST',
				'permission_callback' => $staff,
				'callback'            => function ( WP_REST_Request $r ) {
					$code = c1904_cafe_clean_code( $r->get_param( 'code' ) );
					if ( c1904_cafe_screen_get( $code ) ) {
						delete_site_option( C1904_CAFE_SCREEN_PREFIX . $code ); // The screen asks for a fresh code.
					}
					return rest_ensure_response( array( 'ok' => true ) );
				},
			)
		);

		// The counter sends the cart as ids and quantities; the server prices it from the menu.
		register_rest_route(
			$ns,
			'/cafe-screen/push',
			array(
				'methods'             => 'POST',
				'permission_callback' => $staff,
				'callback'            => function ( WP_REST_Request $r ) {
					$code = c1904_cafe_clean_code( $r->get_param( 'code' ) );
					$v    = c1904_cafe_screen_get( $code );
					if ( ! $v || empty( $v['paired'] ) ) {
						return rest_ensure_response( array( 'ok' => false, 'linked' => false ) );
					}
					$cart = $r->get_param( 'cart' );
					$cart = is_array( $cart ) ? $cart : json_decode( (string) $cart, true );
					$o    = c1904_cafe_screen_lines( $cart );
					if ( ! $o['count'] ) {
						// An empty cart must not wipe a thank-you the customer is still reading.
						if ( 'thanks' === ( $v['state'] ?? '' ) && time() - (int) ( $v['at'] ?? 0 ) < 12 ) {
							return rest_ensure_response( array( 'ok' => true, 'linked' => true ) );
						}
						$v['state'] = 'idle';
						$v['order'] = null;
					} else {
						$v['state'] = 'order';
						$v['order'] = $o;
					}
					$v['at'] = time();
					c1904_cafe_screen_save( $code, $v );
					return rest_ensure_response( array( 'ok' => true, 'linked' => true ) );
				},
			)
		);
	}
);

add_action( C1904_SUMMARY_HOOK, 'c1904_cafe_screen_cleanup' );

/* ---------- The public customer screen page ---------- */

add_filter(
	'template_include',
	function ( $template ) {
		if ( c1904_is_staff_site() && isset( $_GET['cafe_display'] ) && c1904_cafe_enabled() ) { // phpcs:ignore WordPress.Security.NonceVerification
			status_header( 200 );
			nocache_headers();
			header( 'X-Robots-Tag: noindex' );
			return C1904_DIR . 'templates/cafe-display.php';
		}
		return $template;
	},
	101
);

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Customer summary used by the clerk screen. */
function c1904_customer_summary( $user_id ) {
	$u = get_userdata( $user_id );
	if ( ! $u ) {
		return null;
	}
	return array(
		'id'      => $u->ID,
		'code'    => c1904_customer_code( $u->ID ),
		'name'    => $u->display_name,
		'email'   => $u->user_email,
		'phone'   => (string) get_user_meta( $u->ID, 'c1904_phone', true ),
		'avatar'  => c1904_avatar_url( $u->ID ),
		'balance' => c1904_wallet_balance( $u->ID ),
		'member'  => function_exists( 'c1904_mb_brief' ) ? c1904_mb_brief( $u->ID ) : null,
		'cars'    => array_map(
			fn( $c ) => array(
				'id'    => (int) $c->id,
				'make'  => $c->make,
				'model' => $c->model,
				'year'  => $c->year,
				'color' => $c->color,
				'plate' => $c->plate,
				'type'  => c1904_clean_vehicle( $c->vehicle_type ) ? $c->vehicle_type : c1904_guess_vehicle( $c->make, $c->model ),
			),
			c1904_user_cars( $u->ID )
		),
	);
}

/** Finds customers by email, phone, plate, 1904 ID or name. */
function c1904_find_customers( $q, $limit = 8 ) {
	global $wpdb;
	$q = trim( (string) $q );
	if ( strlen( $q ) < 2 ) {
		return array();
	}
	$ids = array();
	$cid = c1904_user_id_from_code( $q );
	if ( $cid ) {
		$ids[] = $cid;
	}
	$like  = '%' . $wpdb->esc_like( $q ) . '%';
	$plate = '%' . $wpdb->esc_like( str_replace( array( ' ', '-' ), '', strtoupper( $q ) ) ) . '%';
	$ids   = array_merge(
		$ids,
		$wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->users WHERE user_email LIKE %s OR display_name LIKE %s LIMIT 20", $like, $like ) ),
		$wpdb->get_col( $wpdb->prepare( "SELECT user_id FROM $wpdb->usermeta WHERE meta_key = 'c1904_phone' AND meta_value LIKE %s LIMIT 20", $like ) ),
		$wpdb->get_col( $wpdb->prepare( 'SELECT user_id FROM ' . c1904_table( 'cars' ) . " WHERE REPLACE(REPLACE(plate,' ',''),'-','') LIKE %s LIMIT 20", $plate ) )
	);
	$out = array();
	foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
		// Only real customers: people with the customer flag set at registration.
		if ( ! get_user_meta( $id, 'c1904_customer', true ) ) {
			continue;
		}
		$s = c1904_customer_summary( $id );
		if ( $s ) {
			$out[] = $s;
		}
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return $out;
}

/** Sorts people so names that start with what was typed come first, then names with a word that starts with it. */
function c1904_rank_by_name( $rows, $q, $key = 'name' ) {
	$q = strtolower( trim( $q ) );
	usort(
		$rows,
		function ( $a, $b ) use ( $q, $key ) {
			$score = function ( $r ) use ( $q, $key ) {
				$n = strtolower( (string) $r[ $key ] );
				if ( 0 === strpos( $n, $q ) ) {
					return 0;
				}
				return preg_match( '/\b' . preg_quote( $q, '/' ) . '/', $n ) ? 1 : 2;
			};
			return $score( $a ) <=> $score( $b ) ?: strcasecmp( $a[ $key ], $b[ $key ] );
		}
	);
	return $rows;
}

/** Walk-in clients (no account) seen in past washes, newest car first. */
function c1904_find_walkins( $where, $args, $limit = 6 ) {
	global $wpdb;
	$t    = c1904_table( 'washes' );
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT client_name, client_phone, make, model, year, color, plate, vehicle_type FROM $t WHERE customer_id = 0 AND ( $where ) ORDER BY id DESC LIMIT 60", $args ) ); // phpcs:ignore
	$out  = array();
	foreach ( $rows as $r ) {
		$k = strtolower( $r->client_name . '|' . $r->client_phone . '|' . $r->plate );
		if ( isset( $out[ $k ] ) ) {
			continue;
		}
		$out[ $k ] = array(
			'kind'  => 'walkin',
			'name'  => $r->client_name,
			'phone' => $r->client_phone,
			'car'   => array( 'make' => $r->make, 'model' => $r->model, 'year' => $r->year, 'color' => $r->color, 'plate' => $r->plate, 'type' => $r->vehicle_type ),
		);
		if ( count( $out ) >= $limit ) {
			break;
		}
	}
	return array_values( $out );
}

/**
 * Suggestions while staff type. $field says which box is asking:
 * customer (any detail), name, phone, plate, or reason (void reasons used before).
 */
function c1904_suggest( $field, $q ) {
	global $wpdb;
	$q = trim( (string) $q );
	if ( '' === $q ) {
		return array();
	}
	$like = '%' . $wpdb->esc_like( $q ) . '%';

	if ( 'reason' === $field ) {
		return array_map(
			fn( $r ) => array( 'kind' => 'text', 'name' => $r ),
			$wpdb->get_col( $wpdb->prepare( 'SELECT void_reason FROM ' . c1904_table( 'washes' ) . " WHERE void_reason LIKE %s GROUP BY void_reason ORDER BY MAX(id) DESC LIMIT 6", $like ) ) // phpcs:ignore
		);
	}

	// One letter only matches the start of a name or word, so "R" does not list everyone with an r.
	if ( strlen( $q ) < 2 ) {
		if ( ! in_array( $field, array( 'customer', 'name' ), true ) ) {
			return array();
		}
		$start = $wpdb->esc_like( $q ) . '%';
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->users WHERE display_name LIKE %s OR display_name LIKE %s LIMIT 40", $start, '% ' . $start ) );
		$cust  = array();
		foreach ( $ids as $id ) {
			if ( get_user_meta( $id, 'c1904_customer', true ) ) {
				$cust[] = c1904_customer_summary( (int) $id );
			}
		}
		$walk = 'name' === $field ? c1904_find_walkins( 'client_name LIKE %s OR client_name LIKE %s', array( $start, '% ' . $start ) ) : array();
	} else {
		$cust = in_array( $field, array( 'customer', 'name', 'phone', 'plate' ), true ) ? c1904_find_customers( $q, 20 ) : array();
		if ( 'name' === $field ) {
			$cust = array_filter( $cust, fn( $c ) => false !== stripos( $c['name'], $q ) );
		} elseif ( 'phone' === $field ) {
			$digits = preg_replace( '/\D/', '', $q );
			$cust   = array_filter( $cust, fn( $c ) => $digits && false !== strpos( preg_replace( '/\D/', '', $c['phone'] ), $digits ) );
		} elseif ( 'plate' === $field ) {
			$p    = str_replace( array( ' ', '-' ), '', strtoupper( $q ) );
			$cust = array_filter( $cust, fn( $c ) => (bool) array_filter( $c['cars'], fn( $car ) => false !== strpos( str_replace( array( ' ', '-' ), '', strtoupper( $car['plate'] ) ), $p ) ) );
		}
		$walk = array();
		if ( 'name' === $field || 'customer' === $field ) {
			$walk = c1904_find_walkins( 'client_name LIKE %s', array( $like ) );
		} elseif ( 'phone' === $field ) {
			$walk = c1904_find_walkins( 'client_phone LIKE %s', array( $like ) );
		} elseif ( 'plate' === $field ) {
			$walk = c1904_find_walkins( "REPLACE(REPLACE(plate,' ',''),'-','') LIKE %s", array( '%' . $wpdb->esc_like( str_replace( array( ' ', '-' ), '', strtoupper( $q ) ) ) . '%' ) );
		}
	}
	$cust = array_map( fn( $c ) => array_merge( $c, array( 'kind' => 'customer' ) ), array_values( array_filter( $cust ) ) );
	$cust = c1904_rank_by_name( $cust, $q );
	// A walk-in who later registered shows once, as the customer.
	$known = array_map( fn( $c ) => strtolower( $c['name'] ), $cust );
	$walk  = array_filter( $walk, fn( $w ) => ! in_array( strtolower( $w['name'] ), $known, true ) );
	return array_slice( array_merge( $cust, c1904_rank_by_name( array_values( $walk ), $q ) ), 0, 8 );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'c1904/v1',
			'/customers',
			array(
				'methods'             => 'GET',
				'permission_callback' => fn() => c1904_is_staff_site() && current_user_can( 'c1904_staff' ),
				'callback'            => fn( WP_REST_Request $r ) => rest_ensure_response( c1904_find_customers( $r->get_param( 'q' ) ) ),
			)
		);
		register_rest_route(
			'c1904/v1',
			'/installed',
			array(
				'methods'             => 'POST',
				'permission_callback' => fn() => c1904_is_staff_site() && current_user_can( 'c1904_staff' ),
				'callback'            => function ( WP_REST_Request $r ) {
					$uid = get_current_user_id();
					if ( ! c1904_app_installed( $uid ) ) {
						update_user_meta( $uid, 'c1904_app_installed', current_time( 'mysql' ) );
					}
					update_user_meta( $uid, 'c1904_app_platform', sanitize_key( (string) $r->get_param( 'platform' ) ) );
					update_user_meta( $uid, 'c1904_app_seen', current_time( 'mysql' ) );
					return rest_ensure_response( array( 'ok' => true ) );
				},
			)
		);
		register_rest_route(
			'c1904/v1',
			'/suggest',
			array(
				'methods'             => 'GET',
				'permission_callback' => fn() => c1904_is_staff_site() && current_user_can( 'c1904_staff' ),
				'callback'            => fn( WP_REST_Request $r ) => rest_ensure_response( c1904_suggest( sanitize_key( $r->get_param( 'field' ) ), sanitize_text_field( (string) $r->get_param( 'q' ) ) ) ),
			)
		);
	}
);

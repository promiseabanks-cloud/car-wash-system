<?php
/**
 * 1904 membership without internet at the counter (1904 Desktop app).
 *
 * While it is online, the app keeps two things on that computer: the list of members, and a pass that lets it make the
 * member code by itself. When the internet goes off:
 * - Member QR still shows. A phone with its own data scans it as usual: the code is signed, so this site can tell that it
 *   is real and only a few minutes old without hearing from the counter.
 * - A phone on the cafe Wi-Fi has no internet either, so the cashier types the person's 1904 ID. The app says in or out from
 *   its own list, saves it, and sends it here when the internet is back (?oc19q=visit, offline-queue.php).
 *
 * Code: D + counter (6) + five-minute slot (5) + signature (12). Prefix: c1904_mbo_. App side: desktop/members.cjs.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

const C1904_MBO_ABC = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

/** What a counter signs its codes with. It changes every day, and a code signed with one more than two days old is refused. */
function c1904_mbo_secret( $desk, $day ) {
	return hash_hmac( 'sha256', 'member-desk|' . $desk . '|' . (int) $day, wp_salt( 'auth' ) );
}

function c1904_mbo_sign( $secret, $text ) {
	$out = '';
	foreach ( array_slice( array_values( unpack( 'C*', hash_hmac( 'sha256', $text, $secret, true ) ) ), 0, 12 ) as $b ) {
		$out .= C1904_MBO_ABC[ $b % 31 ];
	}
	return $out;
}

/** The counter a code made without internet belongs to, or false when it is not real or more than ten minutes away. */
function c1904_mbo_key_ok( $key ) {
	if ( ! preg_match( '/^D([A-Z2-9]{6})([A-Z2-9]{5})([A-Z2-9]{12})$/', (string) $key, $m ) ) {
		return false;
	}
	$slot = 0;
	foreach ( str_split( $m[2] ) as $c ) {
		$n = strpos( C1904_MBO_ABC, $c );
		if ( false === $n ) {
			return false;
		}
		$slot = $slot * 31 + $n;
	}
	if ( abs( intdiv( time(), 300 ) - $slot ) > 2 ) {
		return false;
	}
	$day = intdiv( $slot * 300, DAY_IN_SECONDS );
	for ( $d = $day; $d > $day - 3; $d-- ) {
		if ( hash_equals( c1904_mbo_sign( c1904_mbo_secret( $m[1], $d ), $m[1] . $m[2] ), $m[3] ) ) {
			return $m[1];
		}
	}
	return false;
}

/** What the app keeps for a day without internet: first names and IDs only, no phone numbers. Null when this person may not check members in. */
function c1904_mbo_pack( $desk ) {
	if ( ! function_exists( 'c1904_mb_counter_ok' ) || ! c1904_mb_counter_ok() || ! c1904_cafe_code_ok( $desk ) ) {
		return null;
	}
	global $wpdb;
	$today = c1904_today();
	$in    = array();
	foreach ( c1904_mb_visits( $today ) as $v ) {
		$in[ (int) $v->customer_id ] = $v;
	}
	$list = array();
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT customer_id FROM ' . c1904_table( 'members' ) . " WHERE status = 'OK' AND end_date >= %s", c1904_mb_plus( $today, -30 ) ) ) as $uid ) { // phpcs:ignore
		$u = get_userdata( $uid );
		if ( ! $u ) {
			continue;
		}
		$s      = c1904_mb_state( $uid );
		$v      = $in[ (int) $uid ] ?? null;
		$list[] = array(
			'uid'    => (int) $uid,
			'code'   => c1904_mb_code( $uid ),
			'first'  => c1904_first_name( $u ),
			'end'    => $s['active'] ? $s['end'] : '',
			'washes' => (int) $s['washes_left'],
			'state'  => $v ? ( $v->out_at ? 'out' : 'in' ) : '',
			'at'     => $v ? c1904_mbo_stamp( $v->out_at ? $v->out_at : ( $v->moved_at ? $v->moved_at : $v->created_at ) ) : 0,
		);
	}
	$day = intdiv( time(), DAY_IN_SECONDS );
	return array( 'today' => $today, 'now' => time(), 'desk' => $desk, 'secret' => c1904_mbo_secret( $desk, $day ), 'url' => c1904_mb_key_url( '' ), 'list' => $list );
}

function c1904_mbo_stamp( $local ) {
	return ( new DateTimeImmutable( $local, wp_timezone() ) )->getTimestamp();
}

/**
 * Saves a check-in or check-out made at a counter without internet. $want is what the person was told: in or out.
 * The last thing a person was told stands, so one that arrives late never undoes a newer scan. It can only make the
 * first arrival of that day earlier.
 *
 * @return int|WP_Error visit id
 */
function c1904_mbo_visit( $uid, $at, $want, $staff ) {
	global $wpdb;
	$u = get_userdata( $uid );
	if ( ! $u || ! in_array( $want, array( 'in', 'out' ), true ) || $at > time() + 300 || $at < time() - 7 * DAY_IN_SECONDS ) {
		return new WP_Error( 'c1904_mb', 'This check-in is too old, or the clock on this computer is wrong.' );
	}
	$now = wp_date( 'Y-m-d H:i:s', $at );
	$day = substr( $now, 0, 10 );
	if ( ! c1904_mb_state( $uid, $day )['active'] ) {
		return new WP_Error( 'c1904_mb', c1904_first_name( $u ) . ' had no running membership on ' . c1904_mb_date( $day ) . '.' );
	}
	$t = c1904_table( 'member_visits' );
	$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (customer_id, visit_date, via, staff_id, created_at, moved_at) VALUES (%d, %s, 'STAFF', %d, %s, %s)", $uid, $day, $staff, $now, $now ) ); // phpcs:ignore
	$v = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE customer_id = %d AND visit_date = %s", $uid, $day ) ); // phpcs:ignore
	if ( ! $v ) {
		return new WP_Error( 'c1904_mb', 'The check-in could not be saved.' );
	}
	$moved = $v->moved_at ? $v->moved_at : $v->created_at;
	$set   = $now < $v->created_at ? array( 'created_at' => $now ) : array();
	if ( $now >= $moved && ( $v->out_at ? 'out' : 'in' ) !== $want ) {
		$set += array( 'out_at' => 'out' === $want ? $now : null, 'moved_at' => $now );
	}
	if ( $set ) {
		$wpdb->update( $t, $set, array( 'id' => $v->id ) );
	}
	return (int) $v->id;
}

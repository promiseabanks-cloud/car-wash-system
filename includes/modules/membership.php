<?php
/**
 * 1904 membership: one flat plan, paid monthly or for 3 months.
 *
 * What a member gets: the space with internet and power for 30 days in a row, 4 free car washes a month (one a week),
 * and member rates on events. Replaces the co-working desk plans (day pass, Regular, Resident) that were never switched on.
 *
 * - Dates: the 30 days start the day after joining, so 30 December runs to the end of 29 January. Renewing early adds
 *   30 days to the end; nothing is lost. See c1904_mb_state().
 * - Money: a membership is one row in cafe_orders (source MEMBER), so takings, finance and the day's email count it once.
 * - Free washes: the wash row carries only what was paid. What the free wash would have cost sits in member_washes,
 *   so takings stay true and the washer still earns their share (washers.php).
 * - Short 1904 ID: two letters and two or three digits, e.g. "BE 45". The old 1904-00012 number still finds the same person.
 *
 * Screens: membership-app.php (customers), membership-staff.php (counter, members list, customer screen).
 * Emails and the morning reminders: membership-mail.php. Prefix: c1904_mb_.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

const C1904_MB_DB = '2'; // 2: visits also keep when the person left.

/* ---------- Settings ---------- */

/** One setting, or all of them. Everything Promise may want to change lives in the site option c1904_member. */
function c1904_mb_set( $key = '' ) {
	$saved = get_site_option( 'c1904_member', array() );
	$all   = array_merge(
		array(
			'on'       => 1,                                 // People can join and renew.
			'price'    => 32000,                             // Naira for one month (30 days). 3 months is 3 times this.
			'washes'   => 4,                                 // Free washes in each 30 days.
			'gap'      => 7,                                 // Days from one free wash to the next.
			'wash'     => 'Normal wash',                     // The service that is free.
			'vehicles' => array( 'Sedan', 'SUV', 'SUV plus' ), // Vehicle types it covers.
			'low'      => 5000,                              // Wallet warning when a balance falls under this.
		),
		is_array( $saved ) ? $saved : array()
	);
	return '' === $key ? $all : ( $all[ $key ] ?? null );
}

function c1904_mb_on() {
	return (bool) c1904_mb_set( 'on' );
}

/** Price in naira for 1 or 3 months. */
function c1904_mb_price( $months = 1 ) {
	return max( 0, (int) c1904_mb_set( 'price' ) ) * max( 1, (int) $months );
}

function c1904_mb_terms() {
	return array( 1 => '1 month', 3 => '3 months' );
}

/** The benefits, in the words customers see everywhere (app, website and emails). */
function c1904_mb_perks() {
	$w = (int) c1904_mb_set( 'washes' );
	return array(
		array( 'monitor', 'The space, every day', 'Bring your laptop and work from the cafe any day we are open.' ),
		array( 'bolt', 'Internet and power', 'Fast Wi-Fi and steady power for the whole 30 days.' ),
		array( 'car', $w . ' free car washes', 'One a week, on the house. Drive in and show your 1904 ID.' ),
		array( 'calendar', 'Member rates on events', 'Pay less when you use the space for your event.' ),
	);
}

/* ---------- Tables ---------- */

add_action(
	'init',
	function () {
		if ( C1904_MB_DB === get_site_option( 'c1904_member_db' ) ) {
			return;
		}
		global $wpdb;
		$cs = $wpdb->get_charset_collate();
		$ok = $wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . c1904_table( 'members' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			months tinyint(3) unsigned NOT NULL DEFAULT 1,
			start_date date NOT NULL,
			end_date date NOT NULL,
			amount int(11) NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			sold_by bigint(20) unsigned NOT NULL DEFAULT 0,
			status varchar(8) NOT NULL DEFAULT 'OK',
			mailed varchar(40) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY customer_id (customer_id),
			KEY end_date (end_date),
			KEY order_id (order_id)
		) $cs" ); // phpcs:ignore
		$ok = $wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . c1904_table( 'member_visits' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			visit_date date NOT NULL,
			via varchar(8) NOT NULL DEFAULT 'APP',
			staff_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			out_at datetime NULL DEFAULT NULL,
			moved_at datetime NULL DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY person_day (customer_id,visit_date),
			KEY visit_date (visit_date)
		) $cs" ) && $ok; // phpcs:ignore
		$ok = $wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . c1904_table( 'member_washes' ) . " (
			wash_id bigint(20) unsigned NOT NULL,
			customer_id bigint(20) unsigned NOT NULL,
			value int(11) NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (wash_id),
			KEY customer_id (customer_id)
		) $cs" ) && $ok; // phpcs:ignore
		if ( $ok && ! $wpdb->get_var( 'SHOW COLUMNS FROM ' . c1904_table( 'member_visits' ) . " LIKE 'out_at'" ) ) { // phpcs:ignore
			$ok = false !== $wpdb->query( 'ALTER TABLE ' . c1904_table( 'member_visits' ) . ' ADD out_at datetime NULL DEFAULT NULL, ADD moved_at datetime NULL DEFAULT NULL' ); // phpcs:ignore
		}
		if ( $ok ) {
			update_site_option( 'c1904_member_db', C1904_MB_DB );
		}
	},
	6
);

/* ---------- The short 1904 ID ---------- */

/** Letters and digits only, with the usual mix-ups put right: BE 45, be-45 and BE4S all read as typed on a phone. */
function c1904_mb_clean_id( $raw ) {
	$s = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $raw ) );
	if ( strlen( $s ) < 4 || strlen( $s ) > 5 ) {
		return '';
	}
	$s = strtr( substr( $s, 0, 2 ), array( '0' => 'O', '1' => 'I', '5' => 'S', '8' => 'B' ) ) . strtr( substr( $s, 2 ), array( 'O' => '0', 'I' => '1', 'L' => '1', 'S' => '5', 'B' => '8' ) );
	return preg_match( '/^[A-Z]{2}\d{2,3}$/', $s ) ? $s : '';
}

/** Whose short ID this is, or 0. */
function c1904_mb_user_from_id( $raw ) {
	$id = c1904_mb_clean_id( $raw );
	if ( ! $id ) {
		return 0;
	}
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT user_id FROM $wpdb->usermeta WHERE meta_key = 'c1904_short_id' AND meta_value = %s LIMIT 1", $id ) );
}

/** The person's ID as shown on cards and receipts, e.g. "BE 45". Made the first time it is needed, then never changes. */
function c1904_mb_code( $uid ) {
	$uid = (int) $uid;
	$id  = (string) get_user_meta( $uid, 'c1904_short_id', true );
	if ( '' === $id ) {
		$id = c1904_mb_make_id( $uid );
	}
	return '' === $id ? '' : substr( $id, 0, 2 ) . ' ' . substr( $id, 2 );
}

function c1904_mb_make_id( $uid ) {
	global $wpdb;
	$u = get_userdata( $uid );
	if ( ! $u ) {
		return '';
	}
	$name = strtoupper( preg_replace( '/[^A-Za-z]/', '', remove_accents( function_exists( 'c1904_first_name' ) ? c1904_first_name( $u ) : $u->display_name ) ) );
	$two  = strlen( $name ) >= 2 ? substr( $name, 0, 2 ) : 'CF';
	if ( in_array( $two, array( 'FU', 'KK', 'SS', 'WC' ), true ) ) {
		$two = 'CF';
	}
	if ( ! $wpdb->get_var( "SELECT GET_LOCK('c1904_short_id', 5)" ) ) {
		return '';
	}
	try {
		wp_cache_delete( $uid, 'user_meta' );
		$id = (string) get_user_meta( $uid, 'c1904_short_id', true ); // Another request may have just made it.
		for ( $try = 0; '' === $id && $try < 60; $try++ ) {
			$maybe = $two . ( $try < 30 ? wp_rand( 10, 99 ) : wp_rand( 100, 999 ) );
			if ( ! c1904_mb_user_from_id( $maybe ) ) {
				update_user_meta( $uid, 'c1904_short_id', $maybe );
				$id = $maybe;
			}
		}
		return $id;
	} finally {
		$wpdb->query( "SELECT RELEASE_LOCK('c1904_short_id')" );
	}
}

/* ---------- Where a membership stands ---------- */

function c1904_mb_plus( $date, $days ) {
	return gmdate( 'Y-m-d', strtotime( $date . ' ' . ( $days < 0 ? '-' : '+' ) . abs( (int) $days ) . ' day' ) );
}

/** Whole days from one date to another. */
function c1904_mb_days( $from, $to ) {
	return (int) round( ( strtotime( $to . ' 12:00:00 UTC' ) - strtotime( $from . ' 12:00:00 UTC' ) ) / DAY_IN_SECONDS );
}

function c1904_mb_rows( $uid ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'members' ) . " WHERE customer_id = %d AND status = 'OK' ORDER BY start_date, id", $uid ) ); // phpcs:ignore
}

/**
 * Everything a screen needs to know about one person's membership on a day (today by default).
 *
 * active, ever, end (last day), left (days left after today), month_start and month_end (the 30 days they are in),
 * month_days, washes (allowed), washes_used, washes_left, wash_from (when the next free one can be used), can_wash,
 * visits (days they came in this month), last_end (when it ended, if it did).
 *
 * @param int    $skip_wash a wash to leave out of the count (when that same wash is being corrected).
 */
function c1904_mb_state( $uid, $date = '', $skip_wash = 0 ) {
	global $wpdb;
	$date = $date ? $date : c1904_today();
	$s    = array( 'active' => false, 'ever' => false, 'end' => '', 'left' => 0, 'month_start' => '', 'month_end' => '', 'month_days' => 30, 'washes' => (int) c1904_mb_set( 'washes' ), 'washes_used' => 0, 'washes_left' => 0, 'wash_from' => '', 'can_wash' => false, 'visits' => 0, 'last_end' => '', 'row' => 0 );
	$now  = null;
	foreach ( c1904_mb_rows( $uid ) as $r ) {
		$s['ever'] = true;
		if ( $r->end_date < $date ) {
			$s['last_end'] = max( $s['last_end'], $r->end_date );
			continue;
		}
		$s['end'] = max( $s['end'], $r->end_date );
		if ( $r->start_date <= $date && ( ! $now || $r->start_date > $now->start_date ) ) {
			$now = $r;
		}
	}
	if ( ! $now ) {
		return $s;
	}
	$s['active'] = true;
	$s['row']    = (int) $now->id;
	$s['left']   = c1904_mb_days( $date, $s['end'] );
	// Each 30 days is its own "month". They are counted back from the end, so a first month also holds the day of joining.
	$months           = max( 1, (int) $now->months );
	$after            = min( $months - 1, intdiv( c1904_mb_days( $date, $now->end_date ), 30 ) );
	$s['month_end']   = c1904_mb_plus( $now->end_date, -30 * $after );
	$s['month_start'] = $after === $months - 1 ? $now->start_date : c1904_mb_plus( $s['month_end'], -29 );

	$used             = $wpdb->get_col( $wpdb->prepare( 'SELECT DATE(w.created_at) FROM ' . c1904_table( 'member_washes' ) . ' m JOIN ' . c1904_table( 'washes' ) . " w ON w.id = m.wash_id WHERE m.customer_id = %d AND ( w.status = 'OK' OR w.void_reason = '" . C1904_TA_REASON . "' ) AND w.id <> %d ORDER BY w.created_at", $uid, $skip_wash ) ); // phpcs:ignore
	$in_month         = array_filter( $used, fn( $d ) => $d >= $s['month_start'] && $d <= $s['month_end'] );
	$s['washes_used'] = count( $in_month );
	$s['washes_left'] = max( 0, $s['washes'] - $s['washes_used'] );
	$past             = array_filter( $used, fn( $d ) => $d <= $date );
	$free             = $past ? c1904_mb_plus( max( $past ), (int) c1904_mb_set( 'gap' ) ) : $date;
	$free             = max( $free, $date );
	if ( ! $s['washes_left'] ) {
		$free = max( $free, c1904_mb_plus( $s['month_end'], 1 ) );
	}
	$s['wash_from'] = $free <= $s['end'] && $s['washes'] ? $free : '';
	$s['can_wash']  = $s['washes_left'] > 0 && $free === $date;
	$s['visits']    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . c1904_table( 'member_visits' ) . ' WHERE customer_id = %d AND visit_date BETWEEN %s AND %s', $uid, $s['month_start'], $s['month_end'] ) ); // phpcs:ignore
	return $s;
}

/** "Day" words used on every screen: 12 days left, 1 day left, Last day today. */
function c1904_mb_left_words( $left ) {
	return $left < 1 ? 'Last day today' : $left . ( 1 === $left ? ' day left' : ' days left' );
}

function c1904_mb_date( $ymd, $format = 'j M' ) {
	return $ymd ? mysql2date( $format, $ymd . ' 12:00:00' ) : '';
}

/** What the staff forms and lists carry about a customer. Null when they never joined. */
function c1904_mb_brief( $uid ) {
	$s = c1904_mb_state( $uid );
	if ( ! $s['ever'] ) {
		return null;
	}
	return array(
		'active' => $s['active'],
		'words'  => $s['active'] ? c1904_mb_left_words( $s['left'] ) : 'Ended ' . c1904_mb_date( $s['last_end'] ),
		'washes' => $s['washes_left'],
		'of'     => $s['washes'],
		'can'    => $s['can_wash'],
		'next'   => $s['wash_from'] ? c1904_mb_date( $s['wash_from'], 'l j M' ) : '',
	);
}

/* ---------- Joining and renewing ---------- */

/**
 * Starts or extends a membership.
 *
 * @param string $method WALLET, or CASH, POS or TRANSFER when staff took the money at the counter.
 * @param string $key    one key per form, so a double tap or a refresh never charges twice.
 * @return array|WP_Error  row id, end date, renewed
 */
function c1904_mb_buy( $uid, $months, $method = 'WALLET', $actor = 0, $key = '' ) {
	global $wpdb;
	$uid    = (int) $uid;
	$months = (int) $months;
	$u      = get_userdata( $uid );
	if ( ! $u ) {
		return new WP_Error( 'c1904_mb', 'Customer account not found.' );
	}
	if ( ! c1904_mb_on() ) {
		return new WP_Error( 'c1904_mb', 'Membership is not open right now. Please ask at the counter.' );
	}
	if ( ! isset( c1904_mb_terms()[ $months ] ) ) {
		return new WP_Error( 'c1904_mb', 'Choose 1 month or 3 months.' );
	}
	if ( 'WALLET' !== $method && ( ! $actor || ! in_array( $method, array( 'CASH', 'POS', 'TRANSFER' ), true ) ) ) {
		return new WP_Error( 'c1904_mb', 'Choose how the customer paid.' );
	}
	$price = c1904_mb_price( $months );
	if ( $price < 1 ) {
		return new WP_Error( 'c1904_mb', 'The membership price is not set. Ask a manager to set it.' );
	}
	$key  = 'MB' . substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) $key ), 0, 36 );
	$key  = strlen( $key ) > 8 ? $key : 'MB' . wp_generate_password( 24, false );
	$ot   = c1904_table( 'cafe_orders' );
	$mt   = c1904_table( 'members' );
	$lock = 'c1904_mb_' . $uid;
	if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) {
		return new WP_Error( 'c1904_mb', 'Please try again in a moment.' );
	}
	try {
		$dup = $wpdb->get_row( $wpdb->prepare( "SELECT m.* FROM $mt m JOIN $ot o ON o.id = m.order_id WHERE o.order_key = %s AND m.customer_id = %d", $key, $uid ) ); // phpcs:ignore
		if ( $dup ) {
			return array( 'id' => (int) $dup->id, 'end' => $dup->end_date, 'renewed' => false, 'again' => true );
		}
		if ( 'WALLET' === $method ) {
			$short = $price - c1904_wallet_balance( $uid );
			if ( $short > 0 ) {
				return new WP_Error( 'c1904_mb_short', 'The wallet is ' . c1904_naira( $short ) . ' short of ' . c1904_naira( $price ) . '. Top up first.', array( 'short' => $short ) );
			}
		}
		$words = c1904_mb_terms()[ $months ];
		$tx    = 0;
		if ( 'WALLET' === $method ) {
			$tx = c1904_wallet_apply( $uid, -$price, 'CHARGE', 'MEMB-' . strtoupper( wp_generate_password( 10, false ) ), '1904 membership · ' . $words, $actor );
			if ( is_wp_error( $tx ) ) {
				return $tx;
			}
		}
		$undo = function () use ( $tx, $uid, $price, $actor ) {
			if ( $tx ) {
				c1904_wallet_apply( $uid, $price, 'REFUND', 'MEMBFAIL-' . $tx, 'Refund: membership not saved', $actor );
			}
			return new WP_Error( 'c1904_db', 'Could not save the membership. Nothing was charged. Please try again.' );
		};
		$by = $actor ? get_userdata( $actor ) : null;
		$ok = $wpdb->insert(
			$ot,
			array(
				'order_key'      => $key,
				'items'          => wp_json_encode( array( array( 'id' => 0, 'name' => 'Membership, ' . $words, 'price' => $price, 'qty' => 1, 'line' => $price ) ) ),
				'item_count'     => 1,
				'amount'         => $price,
				'payment_method' => $method,
				'customer_id'    => $uid,
				'customer_name'  => $u->display_name,
				'wallet_tx_id'   => (int) $tx,
				'note'           => '',
				'cashier_id'     => (int) $actor,
				'cashier_name'   => $by ? $by->display_name : 'Member app',
				'status'         => 'OK',
				'created_at'     => c1904_now(),
				'source'         => 'MEMBER',
			)
		);
		if ( ! $ok ) {
			return $undo();
		}
		$oid     = (int) $wpdb->insert_id;
		$s       = c1904_mb_state( $uid );
		$renewed = '' !== $s['end']; // Still running: the new days go on the end.
		$start   = $renewed ? c1904_mb_plus( $s['end'], 1 ) : c1904_today();
		$end     = c1904_mb_plus( $renewed ? $s['end'] : c1904_today(), 30 * $months );
		$ok      = $wpdb->insert( $mt, array( 'customer_id' => $uid, 'months' => $months, 'start_date' => $start, 'end_date' => $end, 'amount' => $price, 'order_id' => $oid, 'sold_by' => (int) $actor, 'status' => 'OK', 'created_at' => c1904_now() ) );
		if ( ! $ok ) {
			$wpdb->delete( $ot, array( 'id' => $oid ) );
			return $undo();
		}
		$id = (int) $wpdb->insert_id;
	} finally {
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
	}
	do_action( 'c1904_mb_started', $uid, $id, $renewed );
	return array( 'id' => $id, 'end' => $end, 'renewed' => $renewed, 'again' => false );
}

/** A membership sale voided on the Sales screen ends that membership; months bought after it move forward to close the gap. */
add_action(
	'c1904_cafe_order_voided',
	function ( $o ) {
		if ( 'MEMBER' !== ( $o->source ?? '' ) ) {
			return;
		}
		global $wpdb;
		$t = c1904_table( 'members' );
		$m = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE order_id = %d AND status = 'OK'", (int) $o->id ) ); // phpcs:ignore
		if ( ! $m ) {
			return;
		}
		$wpdb->update( $t, array( 'status' => 'VOID' ), array( 'id' => (int) $m->id ) );
		$from = max( $m->start_date, c1904_today() );
		if ( $m->end_date >= $from ) {
			$gap = c1904_mb_days( $from, $m->end_date ) + 1;
			$wpdb->query( $wpdb->prepare( "UPDATE $t SET start_date = DATE_SUB(start_date, INTERVAL %d DAY), end_date = DATE_SUB(end_date, INTERVAL %d DAY) WHERE customer_id = %d AND status = 'OK' AND start_date > %s", $gap, $gap, (int) $m->customer_id, $m->start_date ) ); // phpcs:ignore
		}
	}
);

/* ---------- Free car washes ---------- */

/** Does the free wash cover this service on this vehicle? */
function c1904_mb_covers( $item_name, $vehicle ) {
	$name = trim( explode( ' · ', (string) $item_name )[0] );
	return 0 === strcasecmp( $name, (string) c1904_mb_set( 'wash' ) ) && in_array( $vehicle, (array) c1904_mb_set( 'vehicles' ), true );
}

/**
 * Takes the free wash off a wash being logged. Called by the wash log, the tax copy of it and the correction form.
 *
 * @return array|WP_Error|null  items, total and value; null when no free wash was asked for.
 */
function c1904_mb_free_wash( array $in, array $items, $vehicle, $customer_id, $at = '', $wash_id = 0 ) {
	if ( empty( $in['member_wash'] ) ) {
		return null;
	}
	global $wpdb;
	if ( ! $customer_id ) {
		return new WP_Error( 'c1904_mb', 'Search for the member first, then use their free wash.' );
	}
	$wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', 'c1904_mbw_' . (int) $customer_id ) ); // Held until this request ends: two counters cannot use the same wash.
	$s = c1904_mb_state( $customer_id, $at ? substr( $at, 0, 10 ) : '', $wash_id );
	if ( ! $s['active'] ) {
		return new WP_Error( 'c1904_mb', 'This customer does not have a running membership, so there is no free wash to use.' );
	}
	if ( ! $s['can_wash'] ) {
		return new WP_Error( 'c1904_mb', $s['washes_left'] ? 'The last free wash was less than a week ago. The next one is from ' . c1904_mb_date( $s['wash_from'], 'l j M' ) . '.' : 'All ' . $s['washes'] . ' free washes for this month are used.' );
	}
	foreach ( $items as $k => $it ) {
		if ( c1904_mb_covers( $it['name'], $vehicle ) ) {
			$value                 = (int) $it['amount'];
			$items[ $k ]['free']   = $value;
			$items[ $k ]['amount'] = 0;
			return array( $items, array_sum( array_column( $items, 'amount' ) ), $value );
		}
	}
	return new WP_Error( 'c1904_mb', 'The free wash is a ' . c1904_mb_set( 'wash' ) . ' for a ' . implode( ', ', (array) c1904_mb_set( 'vehicles' ) ) . '. Pick that service, or take normal payment.' );
}

/** After the wash is saved: remember (or forget) that it used a free wash. */
function c1904_mb_keep_wash( $wash_id, $customer_id, $value ) {
	global $wpdb;
	$t = c1904_table( 'member_washes' );
	if ( null === $value ) {
		$wpdb->delete( $t, array( 'wash_id' => (int) $wash_id ) );
		return;
	}
	$wpdb->replace( $t, array( 'wash_id' => (int) $wash_id, 'customer_id' => (int) $customer_id, 'value' => (int) $value, 'created_at' => c1904_now() ) );
}

/** What a wash's free service was worth, or null when nothing on it was free. */
function c1904_mb_wash_value( $wash_id ) {
	global $wpdb;
	$v = $wpdb->get_var( $wpdb->prepare( 'SELECT value FROM ' . c1904_table( 'member_washes' ) . ' WHERE wash_id = %d', $wash_id ) ); // phpcs:ignore
	return null === $v ? null : (int) $v;
}

/** What free washes with a washer on them would have cost between two dates: washer pay counts it, takings do not. */
function c1904_mb_free_total( $from, $to ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(m.value),0) FROM ' . c1904_table( 'member_washes' ) . ' m JOIN ' . c1904_table( 'washes' ) . " w ON w.id = m.wash_id WHERE w.status = 'OK' AND w.washer_id > 0 AND w.created_at >= %s AND w.created_at < %s", $from . ' 00:00:00', c1904_mb_plus( $to, 1 ) . ' 00:00:00' ) ); // phpcs:ignore
}

/* ---------- Checking in ---------- */

/** Today's visit of a person, or null: created_at (first in), out_at (left, empty while they are here), moved_at (last scan). */
function c1904_mb_today_visit( $uid ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'member_visits' ) . ' WHERE customer_id = %d AND visit_date = %s', $uid, c1904_today() ) ); // phpcs:ignore
}

/**
 * One code, both ways. The first scan of the day checks a person in, the next one checks them out, and one after that
 * brings them back in. The first time in stands for the day, so a lunch break never counts as a second visit.
 * A second scan within a few seconds is the same scan (a phone that read the code twice), so nothing changes.
 *
 * @param string $via  APP (signed in), ID (typed their ID) or STAFF.
 * @param string $want '' to switch, 'in' to only bring someone back in, 'look' to only read where they stand.
 * @return array status in|back|out|ended|none, repeat (nothing changed), first name, code, at (time of it) and state
 */
function c1904_mb_checkin( $uid, $via = 'APP', $staff = 0, $want = '' ) {
	global $wpdb;
	$u   = get_userdata( $uid );
	$s   = c1904_mb_state( $uid );
	$out = array( 'status' => $s['ever'] ? 'ended' : 'none', 'repeat' => false, 'uid' => (int) $uid, 'first' => $u ? c1904_first_name( $u ) : '', 'code' => c1904_mb_code( $uid ), 'at' => '', 'state' => $s );
	if ( ! $s['active'] ) {
		return $out;
	}
	$t   = c1904_table( 'member_visits' );
	$now = c1904_now();
	$new = 'look' === $want ? 0 : $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $t (customer_id, visit_date, via, staff_id, created_at, moved_at) VALUES (%d, %s, %s, %d, %s, %s)", $uid, c1904_today(), $via, $staff, $now, $now ) ); // phpcs:ignore
	$v   = c1904_mb_today_visit( $uid );
	if ( ! $v ) {
		$out['status'] = 'look' === $want ? '' : $out['status'];
		return $out;
	}
	$moved         = $v->moved_at ? $v->moved_at : $v->created_at;
	$out['repeat'] = ! $new;
	if ( ! $new && 'look' !== $want && ( 'in' === $want ? $v->out_at : strtotime( $now ) - strtotime( $moved ) >= C1904_MB_TWICE ) ) {
		// Only the first of two scans arriving together finds the row as it was.
		$did = $v->out_at
			? $wpdb->query( $wpdb->prepare( "UPDATE $t SET out_at = NULL, moved_at = %s WHERE id = %d AND out_at IS NOT NULL", $now, $v->id ) ) // phpcs:ignore
			: $wpdb->query( $wpdb->prepare( "UPDATE $t SET out_at = %s, moved_at = %s WHERE id = %d AND out_at IS NULL", $now, $now, $v->id ) ); // phpcs:ignore
		$out['repeat'] = ! $did;
		$v             = c1904_mb_today_visit( $uid );
		$moved         = $v->moved_at;
	}
	$out['status'] = $v->out_at ? 'out' : ( $moved > $v->created_at ? 'back' : 'in' );
	$out['at']     = $v->out_at ? $v->out_at : $moved;
	$out['state']  = c1904_mb_state( $uid );
	return $out;
}

/** People who came in on a day, newest first. */
function c1904_mb_visits( $date ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT v.*, u.display_name FROM ' . c1904_table( 'member_visits' ) . " v JOIN $wpdb->users u ON u.ID = v.customer_id WHERE v.visit_date = %s ORDER BY v.id DESC", $date ) ); // phpcs:ignore
}

/* ---------- The code on the customer screen ---------- */

/*
 * The QR carries a key that works for a few minutes, so checking in means standing at the counter.
 * Two short-lived records: c1904_mb_k_<KEY> (what the key opens) and c1904_mb_s_<SCREEN> (what that screen is showing).
 */

const C1904_MB_SHOW = 120;  // Seconds the code stays on the screen after one tap.
const C1904_MB_TWICE = 10;  // Seconds in which a second scan counts as the same one.
const C1904_MB_KEY  = 600;  // Seconds a scanned code still works.

/** Starts showing the code for a screen (or for a staff member's own device when none is linked). */
function c1904_mb_show( $screen ) {
	$old = get_site_transient( 'c1904_mb_s_' . $screen );
	$key = is_array( $old ) && ! empty( $old['key'] ) && time() - (int) $old['made'] < C1904_MB_KEY / 2 ? $old['key'] : '';
	if ( ! $key ) {
		$chars = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
		for ( $i = 0; $i < 8; $i++ ) {
			$key .= $chars[ wp_rand( 0, strlen( $chars ) - 1 ) ];
		}
		$old = array( 'made' => time() );
	}
	$v = array( 'key' => $key, 'made' => (int) $old['made'], 'at' => time(), 'until' => time() + C1904_MB_SHOW, 'in' => array_values( array_filter( (array) ( $old['in'] ?? array() ), fn( $x ) => time() - $x['t'] < 600 ) ) );
	set_site_transient( 'c1904_mb_s_' . $screen, $v, HOUR_IN_SECONDS );
	set_site_transient( 'c1904_mb_k_' . $key, array( 'screen' => $screen, 'at' => time() ), C1904_MB_KEY + C1904_MB_SHOW );
	return $v;
}

function c1904_mb_hide( $screen ) {
	$v = get_site_transient( 'c1904_mb_s_' . $screen );
	if ( is_array( $v ) ) {
		$v['until'] = 0;
		set_site_transient( 'c1904_mb_s_' . $screen, $v, HOUR_IN_SECONDS );
	}
}

/** The screen a scanned key belongs to, or false when the key is unknown or too old. */
function c1904_mb_key_ok( $key ) {
	$key = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $key ) );
	if ( 24 === strlen( $key ) && function_exists( 'c1904_mbo_key_ok' ) ) {
		return c1904_mbo_key_ok( $key ); // Made by a counter without internet (membership-offline.php).
	}
	$v   = strlen( $key ) === 8 ? get_site_transient( 'c1904_mb_k_' . $key ) : false;
	return is_array( $v ) && time() - (int) $v['at'] < C1904_MB_KEY + C1904_MB_SHOW ? $v['screen'] : false;
}

function c1904_mb_key_url( $key ) {
	return c1904_app_url( '/?tab=checkin&k=' . $key );
}

/** Tells the counter and the customer screen who just checked in or out. */
function c1904_mb_tell_screen( $screen, array $r ) {
	$v = get_site_transient( 'c1904_mb_s_' . $screen );
	if ( ! is_array( $v ) ) {
		return;
	}
	foreach ( array_reverse( (array) $v['in'] ) as $x ) {
		if ( $x['uid'] === $r['uid'] ) {
			if ( $x['status'] === $r['status'] && time() - $x['t'] < 60 && ( $r['repeat'] || ! in_array( $r['status'], array( 'in', 'back', 'out' ), true ) ) ) {
				return; // The same phone, reading the code twice.
			}
			break;
		}
	}
	$s       = $r['state'];
	$v['in'] = array_slice(
		array_merge(
			(array) $v['in'],
			array(
				array(
					'n'      => bin2hex( random_bytes( 4 ) ),
					't'      => time(),
					'status' => $r['status'],
					'first'  => $r['first'],
					'code'   => $r['code'],
					'uid'    => $r['uid'],
					'words'  => $s['active'] ? c1904_mb_left_words( $s['left'] ) : ( $s['ever'] ? 'Ended ' . c1904_mb_date( $s['last_end'] ) : 'Not a member yet' ),
					'washes' => $s['active'] ? $s['washes_left'] : 0,
				),
			)
		),
		-12
	);
	if ( in_array( $r['status'], array( 'in', 'back', 'out' ), true ) && $v['until'] > time() ) {
		$v['until'] = max( $v['until'], time() + 30 ); // Room for the next person in the queue.
	}
	set_site_transient( 'c1904_mb_s_' . $screen, $v, HOUR_IN_SECONDS );
}

/* ---------- QR code ---------- */

/** A QR code (version 4, level L, up to 78 plain characters) as one SVG path on a 33 by 33 grid. Same maths as assets/cafe.js. */
function c1904_mb_qr_path( $text ) {
	$n = 33;
	if ( strlen( $text ) > 78 || preg_match( '/[^\x20-\x7e]/', $text ) ) {
		return '';
	}
	$bits = '';
	$push = function ( $x, $len ) use ( &$bits ) {
		$bits .= str_pad( decbin( $x ), $len, '0', STR_PAD_LEFT );
	};
	$push( 4, 4 );
	$push( strlen( $text ), 8 );
	foreach ( str_split( $text ) as $ch ) {
		$push( ord( $ch ), 8 );
	}
	$push( 0, 4 );
	$data = array_map( 'bindec', str_split( $bits, 8 ) );
	for ( $i = 0; count( $data ) < 80; $i++ ) {
		$data[] = $i % 2 ? 17 : 236;
	}
	$mul = function ( $a, $b ) {
		$v = 0;
		while ( $b ) {
			if ( $b & 1 ) {
				$v ^= $a;
			}
			$b >>= 1;
			$a   = ( $a << 1 ) ^ ( $a & 128 ? 285 : 0 );
		}
		return $v;
	};
	$g    = array( 1 );
	$root = 1;
	for ( $i = 0; $i < 20; $i++ ) {
		$t = array_merge( $g, array( 0 ) );
		foreach ( $g as $j => $v ) {
			$t[ $j + 1 ] ^= $mul( $v, $root );
		}
		$g    = $t;
		$root = $mul( $root, 2 );
	}
	$ecc = array_fill( 0, 20, 0 );
	foreach ( $data as $b ) {
		$f     = $b ^ array_shift( $ecc );
		$ecc[] = 0;
		for ( $j = 0; $j < 20; $j++ ) {
			$ecc[ $j ] ^= $mul( $f, $g[ $j + 1 ] );
		}
	}
	$bits = '';
	foreach ( array_merge( $data, $ecc ) as $b ) {
		$push( $b, 8 );
	}
	$m = array_fill( 0, $n, array_fill( 0, $n, null ) );
	for ( $i = 0; $i < $n; $i++ ) {
		$m[6][ $i ] = $m[ $i ][6] = 1 - $i % 2;
	}
	foreach ( array( array( 3, 3 ), array( 29, 3 ), array( 3, 29 ), array( 26, 26 ) ) as $c ) {
		$align = 26 === $c[0];
		$r     = $align ? 2 : 4;
		for ( $i = -$r; $i <= $r; $i++ ) {
			for ( $j = -$r; $j <= $r; $j++ ) {
				$d = max( abs( $i ), abs( $j ) );
				$x = $c[0] + $i;
				$y = $c[1] + $j;
				if ( $x >= 0 && $x < $n && $y >= 0 && $y < $n ) {
					$m[ $y ][ $x ] = (int) ( $align ? 1 !== $d : 2 !== $d && 4 !== $d );
				}
			}
		}
	}
	for ( $i = 0; $i < 15; $i++ ) {
		$b = ( 0x77c4 >> $i ) & 1;
		if ( $i < 8 ) {
			$m[ $i < 6 ? $i : $i + 1 ][8] = $m[8][ 32 - $i ] = $b;
		} else {
			$m[8][ 8 === $i ? 7 : 14 - $i ] = $m[ 18 + $i ][8] = $b;
		}
	}
	$m[25][8] = 1;
	$up       = true;
	$k        = 0;
	for ( $x = 32; $x > 0; $x -= 2 ) {
		if ( 6 === $x ) {
			$x--;
		}
		for ( $i = 0; $i < $n; $i++ ) {
			$y = $up ? 32 - $i : $i;
			for ( $a = $x; $a >= $x - 1; $a-- ) {
				if ( null === $m[ $y ][ $a ] ) {
					$m[ $y ][ $a ] = (int) ( $bits[ $k ] ?? 0 ) ^ (int) ( 0 === ( $a + $y ) % 2 );
					$k++;
				}
			}
		}
		$up = ! $up;
	}
	$path = '';
	foreach ( $m as $y => $row ) {
		for ( $x = 0; $x < $n; $x++ ) {
			if ( ! $row[ $x ] ) {
				continue;
			}
			$w = 1;
			while ( $x + $w < $n && $row[ $x + $w ] ) {
				$w++;
			}
			$path .= "M$x {$y}h{$w}v1h-{$w}z";
			$x    += $w - 1;
		}
	}
	return $path;
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Washers: the people who physically wash the cars (0.10.0).
 * A managed list, separate from staff accounts. Super admins, managers and the CEO
 * (c1904_manage) add and remove washers. Every wash records which washer did it, and
 * each washer earns 40% of every wash they do, totalled per week on the pay screen.
 */

/** Share of each wash a washer earns. */
const C1904_WASHER_SHARE = 0.40;

/** All washers, active first; pass true for only the active ones (the picker and pay). */
function c1904_washers( $active_only = false ) {
	global $wpdb;
	$t   = c1904_table( 'washers' );
	$sql = "SELECT * FROM $t" . ( $active_only ? ' WHERE active = 1' : '' ) . ' ORDER BY active DESC, name'; // phpcs:ignore
	return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
}

function c1904_get_washer( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'washers' ) . ' WHERE id = %d', $id ) );
}

/** True when at least one washer is on the active list (drives the "required" rule on the log form). */
function c1904_has_washers() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . c1904_table( 'washers' ) . ' WHERE active = 1' ) > 0; // phpcs:ignore
}

/**
 * Adds a washer, or brings a removed one with the same name back. Names are unique (case-insensitive).
 *
 * @return string|WP_Error Success message or error.
 */
function c1904_add_washer( $name, $phone, $by ) {
	global $wpdb;
	$name  = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $name ) ) );
	$phone = sanitize_text_field( (string) $phone );
	if ( mb_strlen( $name ) < 2 ) {
		return new WP_Error( 'c1904_washer', 'Enter the washer&rsquo;s name.' );
	}
	$t   = c1904_table( 'washers' );
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE LOWER(name) = %s", strtolower( $name ) ) ); // phpcs:ignore
	if ( $row ) {
		if ( (int) $row->active ) {
			return new WP_Error( 'c1904_washer', esc_html( $row->name ) . ' is already on the list.' );
		}
		$wpdb->update( $t, array( 'active' => 1, 'name' => $name, 'phone' => $phone ), array( 'id' => $row->id ) );
		return $name . ' is back on the washer list.';
	}
	$wpdb->insert(
		$t,
		array(
			'name'       => $name,
			'phone'      => $phone,
			'active'     => 1,
			'created_by' => (int) $by,
			'created_at' => c1904_now(),
		)
	);
	return $name . ' was added to the washer list.';
}

/** Removes a washer from the pickable list. Kept in the table so past washes and pay stay attributed. */
function c1904_remove_washer( $id ) {
	global $wpdb;
	$w = c1904_get_washer( $id );
	if ( ! $w ) {
		return new WP_Error( 'c1904_washer', 'Washer not found.' );
	}
	$wpdb->update( c1904_table( 'washers' ), array( 'active' => 0 ), array( 'id' => (int) $id ) );
	return $w->name . ' was removed from the washer list.';
}

/** <option>s for the washer picker on the log form. */
function c1904_washer_options( $selected = 0 ) {
	$out = '<option value="">Choose the washer</option>';
	foreach ( c1904_washers( true ) as $w ) {
		$out .= sprintf( '<option value="%d"%s>%s</option>', (int) $w->id, selected( (int) $selected, (int) $w->id, false ), esc_html( $w->name ) );
	}
	return $out;
}

/**
 * Earnings per washer over a date range (inclusive), from OK washes.
 *
 * @return array[] Each: name, washer_id, cars, gross, pay. Sorted by pay, highest first.
 */
function c1904_washer_earnings( $from, $to ) {
	global $wpdb;
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			// A member's free wash still earns the washer their share of what it is worth (modules/membership.php).
			'SELECT w.washer_id, MAX(w.washer_name) washer_name, COUNT(*) cars, SUM(w.amount' . ( function_exists( 'c1904_mb_free_total' ) ? ' + COALESCE(m.value,0)' : '' ) . ') gross FROM ' . c1904_table( 'washes' ) . ' w' .
			( function_exists( 'c1904_mb_free_total' ) ? ' LEFT JOIN ' . c1904_table( 'member_washes' ) . ' m ON m.wash_id = w.id' : '' ) .
			" WHERE w.status = 'OK'" . c1904_test_not_sql( 'w.customer_id' ) . " AND w.washer_id > 0 AND w.created_at >= %s AND w.created_at < %s GROUP BY w.washer_id ORDER BY gross DESC",
			$from . ' 00:00:00',
			gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00'
		)
	);
	$out = array();
	foreach ( $rows as $r ) {
		$name    = $r->washer_name;
		$current = c1904_get_washer( (int) $r->washer_id );
		if ( $current ) {
			$name = $current->name;
		}
		$out[] = array(
			'washer_id' => (int) $r->washer_id,
			'name'      => $name,
			'cars'      => (int) $r->cars,
			'gross'     => (int) $r->gross,
			'pay'       => (int) round( (int) $r->gross * C1904_WASHER_SHARE ),
		);
	}
	return $out;
}

/** CSV of washer pay for a date range, for Excel. */
function c1904_export_washer_pay_csv( $from, $to ) {
	$earn = c1904_washer_earnings( $from, $to );
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="1904-washer-pay-' . $from . '-to-' . $to . '.csv"' );
	$f = fopen( 'php://output', 'w' );
	fwrite( $f, "\xEF\xBB\xBF" );
	fputcsv( $f, array( 'Washer', 'Cars washed', 'Wash takings (NGN)', 'Pay 40% (NGN)' ) );
	foreach ( $earn as $e ) {
		fputcsv( $f, c1904_csv_safe( array( $e['name'], $e['cars'], $e['gross'], $e['pay'] ) ) );
	}
	fputcsv( $f, c1904_csv_safe( array( 'TOTAL', array_sum( array_column( $earn, 'cars' ) ), array_sum( array_column( $earn, 'gross' ) ), array_sum( array_column( $earn, 'pay' ) ) ) ) );
	fclose( $f );
	exit;
}

/** The Monday→Sunday week (Lagos) that holds $date, as [from, to] Y-m-d strings. */
function c1904_week_range( $date = '' ) {
	$tz   = new DateTimeZone( 'Africa/Lagos' );
	$d    = new DateTime( $date ? $date : 'now', $tz );
	$d->setTime( 12, 0 );
	$dow  = (int) $d->format( 'N' ); // 1 (Mon) .. 7 (Sun)
	$from = ( clone $d )->modify( '-' . ( $dow - 1 ) . ' days' );
	$to   = ( clone $from )->modify( '+6 days' );
	return array( $from->format( 'Y-m-d' ), $to->format( 'Y-m-d' ) );
}

/** Is this washer still on the active list? (Used when editing an old wash.) */
function c1904_washer_is_listed( $id ) {
	foreach ( c1904_washers( true ) as $w ) {
		if ( (int) $w->id === (int) $id ) {
			return true;
		}
	}
	return false;
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * 0.18.0: editable wash logs, the Radiators service and the "SUV plus" vehicle class.
 *
 * Editing rules:
 * - Managers, the CEO and super admins can correct any wash that is not voided.
 * - A clerk can correct a wash they logged themselves, on the same Lagos day.
 * - The customer link, the date and the person who logged it never change.
 * - Wallet washes stay consistent: a changed amount or method refunds or charges only the difference.
 * - Washer pay, Today totals and reports read from the wash row, so they follow the correction.
 * - Every edit is written to the wash_edits trail (who, when, what changed).
 */

/** One-off setup: audit table, "SUV plus" price rows and Radiators. Runs once per network. */
add_action(
	'init',
	function () {
		if ( get_site_option( 'c1904_v018_done' ) ) {
			return;
		}
		c1904_v018_setup();
	},
	25
);

function c1904_v018_setup() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'wash_edits' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		wash_id bigint(20) unsigned NOT NULL,
		edited_by bigint(20) unsigned NOT NULL DEFAULT 0,
		editor_name varchar(120) NOT NULL DEFAULT '',
		changes longtext NOT NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY wash_id (wash_id)
		) $c;"
	);

	$t = c1904_table( 'wash_types' );
	if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ) ) { // phpcs:ignore
		// "SUV plus" starts with the SUV prices as a placeholder. Change them in More, Prices and settings.
		$suv = $wpdb->get_results( "SELECT * FROM $t WHERE vehicle = 'SUV' ORDER BY sort_order, id" ); // phpcs:ignore
		foreach ( $suv as $w ) {
			$has = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE name = %s AND vehicle = 'SUV plus'", $w->name ) ); // phpcs:ignore
			if ( ! $has ) {
				$wpdb->insert(
					$t,
					array(
						'name'        => $w->name,
						'description' => $w->description,
						'vehicle'     => 'SUV plus',
						'price'       => (int) $w->price,
						'price_max'   => (int) $w->price_max,
						'active'      => (int) $w->active,
						'sort_order'  => (int) $w->sort_order,
					)
				);
			}
		}
		// Radiators: 1,500 for every vehicle type (Bus and Truck share the "Bus or truck" row).
		$next = 1 + (int) $wpdb->get_var( "SELECT MAX(sort_order) FROM $t" ); // phpcs:ignore
		foreach ( array( 'Sedan', 'SUV', 'SUV plus', 'Bus or truck' ) as $veh ) {
			$has = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE name = 'Radiators' AND vehicle = %s", $veh ) ); // phpcs:ignore
			if ( ! $has ) {
				$wpdb->insert( $t, array( 'name' => 'Radiators', 'vehicle' => $veh, 'price' => 1500, 'price_max' => 0, 'active' => 1, 'sort_order' => $next++ ) );
			}
		}
	}
	update_site_option( 'c1904_v018_done', '1' );
}

/** May this person correct this wash? */
function c1904_can_edit_wash( $w ) {
	if ( ! $w || 'VOID' === $w->status || ! c1904_is_staff() ) {
		return false;
	}
	// Only super admin may edit a logged wash (Promise 2026-12-19).
	return is_super_admin();
}

/** Edit history for a set of wash ids, newest first: [wash_id => rows]. */
function c1904_wash_edits_for( array $ids ) {
	global $wpdb;
	$ids = array_filter( array_map( 'intval', $ids ) );
	if ( ! $ids ) {
		return array();
	}
	$t    = c1904_table( 'wash_edits' );
	$rows = $wpdb->get_results( "SELECT * FROM $t WHERE wash_id IN (" . implode( ',', $ids ) . ') ORDER BY id DESC' ); // phpcs:ignore
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$out[ (int) $r->wash_id ][] = $r;
	}
	return $out;
}

/**
 * Applies a correction to a logged wash.
 *
 * @return true|WP_Error
 */
function c1904_update_wash( $id, array $in, $actor ) {
	global $wpdb;
	$old = c1904_get_wash( $id );
	if ( ! $old || 'VOID' === $old->status ) {
		return new WP_Error( 'c1904_edit', 'This wash cannot be edited (not found or voided).' );
	}
	if ( ! c1904_can_edit_wash( $old ) ) {
		return new WP_Error( 'c1904_edit', 'You can only edit washes you logged yourself today. Ask a manager for older ones.' );
	}
	$methods = c1904_payment_methods();
	$times   = c1904_times_of_day();

	$d = array(
		'client_name'    => sanitize_text_field( $in['client_name'] ?? '' ),
		'client_phone'   => sanitize_text_field( $in['client_phone'] ?? '' ),
		'make'           => sanitize_text_field( $in['make'] ?? '' ),
		'model'          => sanitize_text_field( $in['model'] ?? '' ),
		'year'           => substr( preg_replace( '/\D/', '', (string) ( $in['year'] ?? '' ) ), 0, 4 ),
		'color'          => sanitize_text_field( $in['color'] ?? '' ),
		'plate'          => c1904_normalize_plate( $in['plate'] ?? '' ),
		'time_of_day'    => strtoupper( sanitize_key( $in['time_of_day'] ?? '' ) ),
		'payment_method' => strtoupper( sanitize_key( $in['payment_method'] ?? '' ) ),
		'remark'         => sanitize_textarea_field( $in['remark'] ?? '' ),
	);
	if ( '' === $d['client_name'] ) {
		return new WP_Error( 'c1904_field', 'Client name is required.' );
	}
	if ( '' === $d['make'] ) {
		return new WP_Error( 'c1904_field', 'Car make is required.' );
	}
	if ( '' === $d['color'] ) {
		return new WP_Error( 'c1904_field', 'Car colour is required.' );
	}
	if ( '' === $d['plate'] ) {
		return new WP_Error( 'c1904_field', 'Number plate is required.' );
	}
	if ( ! isset( $times[ $d['time_of_day'] ] ) ) {
		return new WP_Error( 'c1904_field', 'Choose morning, afternoon or evening.' );
	}
	if ( ! isset( $methods[ $d['payment_method'] ] ) && ( 'MEMBER' !== $d['payment_method'] || empty( $in['member_wash'] ) ) ) {
		return new WP_Error( 'c1904_field', 'Choose how the customer paid.' );
	}
	// Another log for the same car on the same day (not this one).
	if ( ! c1904_is_plateless( $d['plate'] ) ) {
		$other = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, created_at FROM ' . c1904_table( 'washes' ) . " WHERE status = 'OK' AND id <> %d AND DATE(created_at) = %s AND UPPER(REPLACE(plate,' ','')) = %s LIMIT 1",
				$old->id,
				substr( $old->created_at, 0, 10 ),
				str_replace( ' ', '', $d['plate'] )
			)
		);
		if ( $other ) {
			return new WP_Error( 'c1904_duplicate_wash', $d['plate'] . ' already has another log that day. One log per car: add the service to that log, or ask a manager to void one of them.' );
		}
	}
	$customer_id = (int) $old->customer_id;
	if ( 'WALLET' === $d['payment_method'] && ! $customer_id ) {
		return new WP_Error( 'c1904_field', 'Wallet payment needs a registered customer, and this wash has none.' );
	}
	$d['vehicle_type'] = c1904_clean_vehicle( $in['vehicle_type'] ?? '' );
	if ( ! $d['vehicle_type'] ) {
		$d['vehicle_type'] = c1904_guess_vehicle( $d['make'], $d['model'] );
	}
	$r = c1904_pick_items( $in, $d['vehicle_type'], (array) ( $in['amounts'] ?? array() ), true );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	list( $items, $total ) = $r;
	$free = function_exists( 'c1904_mb_free_wash' ) ? c1904_mb_free_wash( $in, $items, $d['vehicle_type'], (int) $old->customer_id, $old->created_at, (int) $old->id ) : null; // A member's free wash.
	if ( is_wp_error( $free ) ) {
		return $free;
	}
	if ( $free ) {
		list( $items, $total ) = $free;
		$d['payment_method']   = $total ? $d['payment_method'] : 'MEMBER';
	}
	if ( 'MEMBER' === $d['payment_method'] && ( ! $free || $total ) ) {
		return new WP_Error( 'c1904_field', 'Choose how the customer paid for the other services.' );
	}
	$d['wash_type_id'] = $items[0]['id'];
	$d['items']        = wp_json_encode( $items );
	$d['wash_name']    = c1904_items_label( $items );
	$d['amount']       = $total;

	// Washer: keep the old one if they were removed from the list meanwhile and nothing else was picked.
	$wid = (int) ( $in['washer_id'] ?? 0 );
	if ( c1904_has_washers() ) {
		$washer = $wid ? c1904_get_washer( $wid ) : null;
		if ( ! $washer || ( ! (int) $washer->active && $wid !== (int) $old->washer_id ) ) {
			return new WP_Error( 'c1904_field', 'Choose who washed the car.' );
		}
		$d['washer_id']   = $wid;
		$d['washer_name'] = $washer->name;
	} else {
		$d['washer_id']   = (int) $old->washer_id;
		$d['washer_name'] = (string) $old->washer_name;
	}

	// Wallet: move only what changed. Charge or refund before saving so a refusal leaves the wash untouched.
	$was_w    = 'WALLET' === $old->payment_method;
	$is_w     = 'WALLET' === $d['payment_method'];
	$old_amt  = (int) $old->amount;
	$wallet_move = 0; // Positive = refund to the customer, negative = charge.
	if ( $was_w && $is_w ) {
		$wallet_move = $old_amt - $total;
	} elseif ( $was_w ) {
		$wallet_move = $old_amt;
	} elseif ( $is_w ) {
		$wallet_move = -$total;
	}
	$tx_id = 0;
	$ref   = 'EDIT-' . (int) $old->id . '-' . str_replace( '.', '', uniqid( '', true ) );
	if ( 0 !== $wallet_move ) {
		$tx = c1904_wallet_apply(
			$customer_id,
			$wallet_move,
			$wallet_move > 0 ? 'REFUND' : 'CHARGE',
			$ref,
			'Wash corrected: ' . $d['wash_name'] . ' · ' . trim( $d['make'] . ' ' . $d['model'] ) . ' · ' . $d['plate'],
			$actor
		);
		if ( is_wp_error( $tx ) ) {
			return $tx;
		}
		$tx_id = (int) $tx;
		if ( $is_w && ! $was_w ) {
			$d['wallet_tx_id'] = $tx_id;
		}
	}

	// What changed, in plain words, for the trail and the email.
	$labels = array(
		'client_name'    => 'Client',
		'client_phone'   => 'Phone',
		'make'           => 'Make',
		'model'          => 'Model',
		'year'           => 'Year',
		'color'          => 'Colour',
		'plate'          => 'Plate',
		'vehicle_type'   => 'Vehicle type',
		'wash_name'      => 'Services',
		'amount'         => 'Amount',
		'payment_method' => 'Paid by',
		'time_of_day'    => 'Time of day',
		'washer_name'    => 'Washer',
		'remark'         => 'Remark',
	);
	$changes = array();
	foreach ( $labels as $k => $label ) {
		$from = (string) ( $old->$k ?? '' );
		$to   = (string) ( $d[ $k ] ?? '' );
		if ( $from === $to ) {
			continue;
		}
		if ( 'amount' === $k ) {
			$from = c1904_naira( $from );
			$to   = c1904_naira( $to );
		}
		$changes[] = array( $label, $from, $to );
	}
	if ( ! $changes ) {
		return true; // Nothing to save.
	}

	$ok = $wpdb->update( c1904_table( 'washes' ), $d, array( 'id' => (int) $old->id ) );
	if ( false === $ok ) {
		if ( 0 !== $wallet_move ) {
			c1904_wallet_apply( $customer_id, -$wallet_move, $wallet_move > 0 ? 'CHARGE' : 'REFUND', $ref . '-UNDO', 'Edit failed, wallet put back', $actor );
		}
		return new WP_Error( 'c1904_db', 'Could not save the changes.' );
	}

	if ( function_exists( 'c1904_mb_keep_wash' ) ) {
		c1904_mb_keep_wash( (int) $old->id, $customer_id, $free ? $free[2] : null );
	}

	$by = get_userdata( $actor );
	$wpdb->insert(
		c1904_table( 'wash_edits' ),
		array(
			'wash_id'     => (int) $old->id,
			'edited_by'   => (int) $actor,
			'editor_name' => $by ? $by->display_name : '',
			'changes'     => wp_json_encode( $changes ),
			'created_at'  => c1904_now(),
		)
	);
	c1904_notify_wash_edit( c1904_get_wash( $old->id ), $changes, $by, $wallet_move );
	return true;
}

/** The clerk who logged the wash hears about a correction; the customer too when their wallet moved. */
function c1904_notify_wash_edit( $w, array $changes, $by, $wallet_move ) {
	$rows = array(
		'Wash'      => trim( $w->make . ' ' . $w->model ) . ' · ' . $w->plate,
		'Edited by' => $by ? $by->display_name : '',
	);
	foreach ( $changes as $c ) {
		$rows[ $c[0] ] = ( '' === $c[1] ? '(blank)' : $c[1] ) . '  →  ' . ( '' === $c[2] ? '(blank)' : $c[2] );
	}
	$clerk = get_userdata( $w->recorded_by );
	if ( $clerk && ( ! $by || (int) $clerk->ID !== (int) $by->ID ) ) {
		c1904_mail( $clerk->user_email, 'A wash you logged was corrected: ' . $w->plate, $rows, 'A wash you logged was corrected.' );
	}
	c1904_mail( c1904_notify_emails(), 'Wash corrected: ' . $w->plate . ' · ' . c1904_naira( $w->amount ), $rows, 'A logged wash was edited.' );
	if ( $wallet_move && $w->customer_id ) {
		$u = get_userdata( $w->customer_id );
		if ( $u ) {
			c1904_mail(
				$u->user_email,
				'Your 1904 car wash receipt was corrected',
				array(
					'Services'        => $w->wash_name,
					'Amount'          => c1904_naira( $w->amount ),
					'Paid by'         => c1904_label( c1904_payment_labels(), $w->payment_method ),
					'Wallet balance'  => c1904_naira( c1904_wallet_balance( $w->customer_id ) ),
				),
				sprintf( 'Hi %s, we corrected a mistake on your car wash and adjusted your wallet by %s.', $u->display_name, c1904_naira( abs( $wallet_move ) ) )
			);
		}
	}
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Records one wash from the clerk form. Charges the wallet first when paying by wallet,
 * so a failed charge never leaves a "paid" wash behind.
 *
 * @return int|WP_Error wash id
 */
/** $at: when the car was washed (site time), for a wash logged without internet and sent later. Empty = now. */
function c1904_record_wash( array $in, $actor, $at = '' ) {
	global $wpdb;
	$methods = c1904_payment_methods();
	$times   = c1904_times_of_day();

	$d = array(
		'client_name'    => sanitize_text_field( $in['client_name'] ?? '' ),
		'client_phone'   => sanitize_text_field( $in['client_phone'] ?? '' ),
		'customer_id'    => (int) ( $in['customer_id'] ?? 0 ),
		'make'           => sanitize_text_field( $in['make'] ?? '' ),
		'model'          => sanitize_text_field( $in['model'] ?? '' ),
		'year'           => preg_replace( '/\D/', '', (string) ( $in['year'] ?? '' ) ),
		'color'          => sanitize_text_field( $in['color'] ?? '' ),
		'plate'          => c1904_normalize_plate( $in['plate'] ?? '' ),
		'time_of_day'    => sanitize_key( strtolower( $in['time_of_day'] ?? '' ) ),
		'payment_method' => strtoupper( sanitize_key( $in['payment_method'] ?? '' ) ),
		'booking_id'     => (int) ( $in['booking_id'] ?? 0 ),
	);
	$d['time_of_day'] = strtoupper( $d['time_of_day'] );
	$d['year']        = substr( $d['year'], 0, 4 );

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
	if ( $d['customer_id'] && ! get_userdata( $d['customer_id'] ) ) {
		$d['customer_id'] = 0;
	}
	$dup = c1904_duplicate_wash_error( $d['plate'], substr( $at, 0, 10 ) );
	if ( $dup ) {
		return $dup;
	}
	if ( 'WALLET' === $d['payment_method'] && ! $d['customer_id'] ) {
		return new WP_Error( 'c1904_field', 'Wallet payment needs a registered customer. Search for the customer first.' );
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
	$free = function_exists( 'c1904_mb_free_wash' ) ? c1904_mb_free_wash( $in, $items, $d['vehicle_type'], $d['customer_id'], $at ) : null; // A member's free wash.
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
	$d['recorded_by'] = (int) $actor;
	$d['created_at']  = $at ? $at : c1904_now();
	$d['remark']      = sanitize_textarea_field( $in['remark'] ?? '' ); // Clerk's note on the wash (0.11.0).

	// Washer: who physically washed the car. Required once washers are on the list (0.10.0).
	$d['washer_id']   = (int) ( $in['washer_id'] ?? 0 );
	$d['washer_name'] = '';
	if ( c1904_has_washers() ) {
		$washer = $d['washer_id'] ? c1904_get_washer( $d['washer_id'] ) : null;
		if ( ! $washer || ! (int) $washer->active ) {
			return new WP_Error( 'c1904_field', 'Choose who washed the car.' );
		}
		$d['washer_name'] = $washer->name;
	} elseif ( $d['washer_id'] ) {
		$washer           = c1904_get_washer( $d['washer_id'] );
		$d['washer_name'] = $washer ? $washer->name : '';
	}

	if ( 'WALLET' === $d['payment_method'] ) {
		$tx = c1904_wallet_apply(
			$d['customer_id'],
			-$d['amount'],
			'CHARGE',
			'WASH-' . strtoupper( wp_generate_password( 10, false ) ),
			$d['wash_name'] . ' · ' . trim( $d['make'] . ' ' . $d['model'] ) . ' · ' . $d['plate'],
			$actor
		);
		if ( is_wp_error( $tx ) ) {
			return $tx;
		}
		$d['wallet_tx_id'] = $tx;
	}

	if ( ! $wpdb->insert( c1904_table( 'washes' ), $d ) ) {
		return new WP_Error( 'c1904_db', 'Could not save the wash.' );
	}
	$id = (int) $wpdb->insert_id;
	if ( $free ) {
		c1904_mb_keep_wash( $id, $d['customer_id'], $free[2] );
	}

	if ( $d['booking_id'] ) {
		$wpdb->update( c1904_table( 'bookings' ), array( 'status' => 'COMPLETED' ), array( 'id' => $d['booking_id'] ) );
	}

	// A registered customer's new car goes into their garage, so next time it is one tap.
	if ( $d['customer_id'] && ! empty( $in['save_car'] ) ) {
		$known = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . c1904_table( 'cars' ) . " WHERE user_id = %d AND REPLACE(plate,' ','') = %s", $d['customer_id'], str_replace( ' ', '', $d['plate'] ) ) );
		if ( ! $known ) {
			c1904_save_car( $d['customer_id'], $d );
		}
	}

	c1904_notify_wash( $id );
	return $id;
}

function c1904_get_wash( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'washes' ) . ' WHERE id = %d', $id ) );
}

/** Add or update the remark on a logged wash (0.11.0). Any staff member can leave a closing note. */
function c1904_set_wash_remark( $id, $remark ) {
	global $wpdb;
	$w = c1904_get_wash( $id );
	if ( ! $w ) {
		return new WP_Error( 'c1904_wash', 'Wash not found.' );
	}
	$wpdb->update( c1904_table( 'washes' ), array( 'remark' => sanitize_textarea_field( $remark ) ), array( 'id' => (int) $id ) );
	return true;
}

function c1904_notify_wash( $id ) {
	$w = c1904_get_wash( $id );
	if ( ! $w ) {
		return;
	}
	$clerk = get_userdata( $w->recorded_by );
	$car   = trim( $w->make . ' ' . $w->model . ( $w->year ? ' (' . $w->year . ')' : '' ) );
	$rows  = array(
		'Client'       => $w->client_name . ( $w->client_phone ? ' · ' . $w->client_phone : '' ),
		'Car'          => $car . ( $w->vehicle_type ? ' · ' . $w->vehicle_type : '' ),
		'Colour'       => $w->color,
		'Number plate' => $w->plate,
		'Services'     => $w->wash_name,
		'Amount'       => c1904_naira( $w->amount ),
		'Paid by'      => c1904_label( c1904_payment_labels(), $w->payment_method ),
		'Time'         => c1904_label( c1904_times_of_day(), $w->time_of_day ) . ' · ' . mysql2date( 'j M Y, g:i a', $w->created_at ),
		'Logged by'    => $clerk ? $clerk->display_name : '',
	);
	if ( $w->washer_name ) {
		$rows['Washer'] = $w->washer_name;
	}
	if ( ! empty( $w->remark ) ) {
		$rows['Remark'] = $w->remark;
	}
	if ( $w->customer_id ) {
		$rows['1904 ID'] = c1904_customer_code( $w->customer_id );
	}
	if ( 'WALLET' === $w->payment_method ) {
		$rows['Wallet balance left'] = c1904_naira( c1904_wallet_balance( $w->customer_id ) );
	}
	$free = $w->customer_id && function_exists( 'c1904_mb_wash_value' ) && null !== c1904_mb_wash_value( $w->id );
	if ( $free ) {
		$m                          = c1904_mb_state( (int) $w->customer_id );
		$rows['Free washes left']   = $m['washes_left'] . ' of ' . $m['washes'] . ( $m['wash_from'] ? ' · next from ' . c1904_mb_date( $m['wash_from'], 'l j M' ) : '' );
	}

	// Per-wash email goes only to the staff member who logged it (0.9.4).
	// The CEO and manager no longer get a per-wash alert; they receive the 9 pm daily summary instead.
	c1904_send_wash_logged_email( $w, $rows );

	if ( $w->customer_id ) {
		$u = get_userdata( $w->customer_id );
		if ( $u ) {
			unset( $rows['Logged by'] );
			$intro = 'WALLET' === $w->payment_method
				? sprintf( 'Hi %s, %s was taken from your 1904 wallet for your car wash. Your remaining balance is %s.', $u->display_name, c1904_naira( $w->amount ), c1904_naira( c1904_wallet_balance( $u->ID ) ) )
				: sprintf( 'Hi %s, thanks for washing with 1904. Here is your receipt.', $u->display_name );
			if ( $free ) {
				$intro .= ' Your membership covered the ' . strtolower( c1904_mb_set( 'wash' ) ) . '.';
			}
			c1904_mail( $u->user_email, 'Your 1904 car wash receipt', $rows, $intro );
		}
	}
}

/** @return int|WP_Error booking id */
function c1904_create_booking( $user_id, array $in ) {
	global $wpdb;
	$times = c1904_times_of_day();
	$car   = null;
	if ( ! empty( $in['car_id'] ) ) {
		$car = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'cars' ) . ' WHERE id = %d AND user_id = %d', (int) $in['car_id'], $user_id ) );
	}
	if ( ! $car ) {
		return new WP_Error( 'c1904_field', 'Choose one of your cars (add a car first if you have none).' );
	}
	$vehicle = c1904_clean_vehicle( $car->vehicle_type ) ? c1904_clean_vehicle( $car->vehicle_type ) : c1904_guess_vehicle( $car->make, $car->model );
	$r       = c1904_pick_items( $in, $vehicle, array(), false );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	list( $items ) = $r;
	$date = sanitize_text_field( $in['booking_date'] ?? '' );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $date < c1904_today() ) {
		return new WP_Error( 'c1904_field', 'Choose today or a later date.' );
	}
	$tod = strtoupper( sanitize_key( $in['time_of_day'] ?? '' ) );
	if ( ! isset( $times[ $tod ] ) ) {
		return new WP_Error( 'c1904_field', 'Choose morning, afternoon or evening.' );
	}
	$wpdb->insert(
		c1904_table( 'bookings' ),
		array(
			'user_id'      => $user_id,
			'car_id'       => $car->id,
			'make'         => $car->make,
			'model'        => $car->model,
			'color'        => $car->color,
			'plate'        => $car->plate,
			'vehicle_type' => $vehicle,
			'wash_type_id' => $items[0]['id'],
			'items'        => wp_json_encode( $items ),
			'booking_date' => $date,
			'time_of_day'  => $tod,
			'notes'        => sanitize_text_field( $in['notes'] ?? '' ),
			'status'       => 'BOOKED',
			'created_at'   => c1904_now(),
		)
	);
	$id = (int) $wpdb->insert_id;
	$u  = get_userdata( $user_id );
	c1904_mail(
		c1904_notify_emails(),
		sprintf( 'New booking: %s %s · %s %s', $car->make, $car->plate, mysql2date( 'D j M', $date ), $times[ $tod ] ),
		array(
			'Customer' => $u->display_name . ' · ' . c1904_customer_code( $user_id ),
			'Phone'    => (string) get_user_meta( $user_id, 'c1904_phone', true ),
			'Car'      => trim( "$car->make $car->model · $car->color" ) . ' · ' . $vehicle,
			'Plate'    => $car->plate,
			'Services' => c1904_items_label( $items ) . ' · ' . c1904_items_estimate( $items ),
			'When'     => mysql2date( 'l j M Y', $date ) . ', ' . $times[ $tod ],
			'Notes'    => sanitize_text_field( $in['notes'] ?? '' ),
		),
		'A customer booked a wash.'
	);
	return $id;
}

function c1904_bookings_for_date( $date ) {
	global $wpdb;
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM ' . c1904_table( 'bookings' ) . " WHERE booking_date = %s AND status = 'BOOKED' ORDER BY FIELD(time_of_day,'MORNING','AFTERNOON','EVENING'), id",
			$date
		)
	);
}

function c1904_get_booking( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'bookings' ) . ' WHERE id = %d', $id ) );
}

/** Manager-only: cancels a wrongly logged wash and refunds the wallet if it was charged. */
function c1904_void_wash( $id, $reason, $actor ) {
	global $wpdb;
	$w = c1904_get_wash( $id );
	if ( ! $w || 'VOID' === $w->status ) {
		return new WP_Error( 'c1904_void', 'Wash not found or already voided.' );
	}
	if ( 'WALLET' === $w->payment_method && $w->customer_id ) {
		$r = c1904_wallet_apply( $w->customer_id, (int) $w->amount, 'REFUND', 'VOID-' . $w->id, 'Refund: ' . $w->wash_name . ' · ' . $w->plate, $actor );
		if ( is_wp_error( $r ) && 'c1904_duplicate' !== $r->get_error_code() ) {
			return $r;
		}
	}
	$wpdb->update( c1904_table( 'washes' ), array( 'status' => 'VOID', 'void_reason' => sanitize_text_field( $reason ) ), array( 'id' => $w->id ) );
	if ( $w->booking_id ) {
		$wpdb->update( c1904_table( 'bookings' ), array( 'status' => 'BOOKED' ), array( 'id' => $w->booking_id ) );
	}
	$by = get_userdata( $actor );
	c1904_mail(
		c1904_notify_emails(),
		sprintf( 'Wash voided: %s %s · %s', $w->make, $w->plate, c1904_naira( $w->amount ) ),
		array(
			'Wash'      => $w->wash_name . ' · ' . mysql2date( 'j M Y, g:i a', $w->created_at ),
			'Car'       => "$w->make $w->model · $w->plate",
			'Paid by'   => c1904_label( c1904_payment_labels(), $w->payment_method ),
			'Reason'    => $reason,
			'Voided by' => $by ? $by->display_name : '',
		),
		'WALLET' === $w->payment_method ? 'A wash was voided and the wallet refunded.' : 'A wash was voided.'
	);
	return true;
}

function c1904_washes_between( $from, $to ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'washes' ) . ' WHERE created_at >= %s AND created_at < %s ORDER BY id DESC', $from . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00' ) );
}

/** Services picked on a form, checked against the vehicle's price tier (rugs fit any visit). */
function c1904_pick_items( array $in, $vehicle, $agreed, $need_amounts ) {
	$ids = isset( $in['wash_type_ids'] ) ? (array) $in['wash_type_ids'] : array( $in['wash_type_id'] ?? 0 );
	foreach ( $ids as $id ) {
		$w = c1904_wash_type( (int) $id );
		if ( $w && c1904_is_rug( $w ) && in_array( $vehicle, array( 'Maruwa', 'Scooter', 'Bike' ), true ) ) {
			return new WP_Error( 'c1904_field', 'Rugs are not offered for a ' . $vehicle . '. Remove the rug.' );
		}
		if ( $w && ! c1904_is_rug( $w ) && ! c1904_wash_fits( $w, $vehicle ) ) {
			return new WP_Error( 'c1904_field', c1904_wash_label( $w ) . ' is not on the ' . $vehicle . ' price list. Pick the ' . $vehicle . ' option instead.' );
		}
	}
	if ( 'Rug' === $vehicle ) {
		$has = false;
		foreach ( $ids as $id ) {
			$w = c1904_wash_type( (int) $id );
			if ( $w && c1904_is_rug( $w ) ) {
				$has = true;
			}
		}
		if ( ! $has ) {
			return new WP_Error( 'c1904_field', 'Pick the rug size for a rug-only visit.' );
		}
	}
	return c1904_resolve_items( $ids, $agreed, $need_amounts );
}

require_once C1904_DIR . 'includes/wash-edit.php';

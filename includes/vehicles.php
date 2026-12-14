<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Vehicle types decide the price tier. A car's type is picked once (usually filled in
 * automatically from its model) and then filters the wash menu everywhere: the main
 * site price picker, customer bookings and the staff log.
 */

function c1904_vehicle_types() {
	return array( 'Sedan', 'SUV', 'SUV plus', 'Bus', 'Truck', 'Maruwa', 'Scooter', 'Bike', 'Rug' );
}

function c1904_vehicle_blurb( $type ) {
	$b = array(
		'Sedan' => 'Cars, hatchbacks, coupes',
		'SUV'   => 'SUVs, jeeps, pickups, minivans',
		'SUV plus' => 'Bigger than an SUV, not a truck',
		'Maruwa' => 'Tricycles (normal wash only)',
		'Scooter' => 'Scooters and mopeds',
		'Bike' => 'Motorbikes and bicycles',
		'Rug' => 'Rugs on their own (wash only)',
		'Bus'   => 'Vans, buses, coaches',
		'Truck' => 'Lorries, tippers, trailers',
	);
	return $b[ $type ] ?? '';
}

function c1904_clean_vehicle( $type ) {
	foreach ( c1904_vehicle_types() as $t ) {
		if ( 0 === strcasecmp( trim( (string) $type ), $t ) ) {
			return $t;
		}
	}
	return '';
}

/** Body type from the car list (e.g. Mercedes-Benz GLE = SUV). Unknown cars count as Sedan. */
function c1904_guess_vehicle( $make, $model ) {
	$makes = c1904_cars_data()['makes'] ?? array();
	foreach ( $makes as $m => $models ) {
		if ( 0 !== strcasecmp( $m, trim( (string) $make ) ) ) {
			continue;
		}
		foreach ( $models as $row ) {
			if ( 0 === strcasecmp( $row[0], trim( (string) $model ) ) ) {
				return $row[1];
			}
		}
		$types = array_count_values( array_column( $models, 1 ) );
		arsort( $types );
		return (string) key( $types );
	}
	return 'Sedan';
}

function c1904_is_rug( $w ) {
	return false !== stripos( (string) $w->vehicle, 'rug' );
}

/** Does this wash type belong to the vehicle's price tier? "Bus or truck" serves both. */
function c1904_wash_fits( $w, $type ) {
	$v = trim( (string) $w->vehicle );
	if ( 0 === strcasecmp( $v, 'Bus or truck' ) ) {
		return in_array( $type, array( 'Bus', 'Truck' ), true );
	}
	return 0 === strcasecmp( $v, $type ) || ( '' === $v && 'Sedan' === $type );
}

/** Active wash types as plain arrays for the screens and their scripts. */
function c1904_menu() {
	$out = array();
	foreach ( c1904_wash_types() as $w ) {
		$fits = array();
		foreach ( c1904_vehicle_types() as $t ) {
			if ( c1904_wash_fits( $w, $t ) ) {
				$fits[] = $t;
			}
		}
		$out[] = array(
			'id'    => (int) $w->id,
			'name'  => $w->name,
			'label' => c1904_wash_label( $w ),
			'rug'   => c1904_is_rug( $w ),
			'tier'  => $w->vehicle,
			'fits'  => $fits,
			'price' => (int) $w->price,
			'max'   => c1904_wash_is_range( $w ) ? (int) $w->price_max : 0,
			'desc'  => (string) $w->description,
		);
	}
	return $out;
}

/** Validates a list of picked services. Returns [items, total] or WP_Error. */
function c1904_resolve_items( $ids, $agreed = array(), $need_amounts = true ) {
	$items = array();
	$total = 0;
	foreach ( array_unique( array_map( 'intval', (array) $ids ) ) as $id ) {
		$w = $id ? c1904_wash_type( $id ) : null;
		if ( ! $w || ! $w->active ) {
			continue;
		}
		$amount = (int) $w->price;
		if ( c1904_wash_is_range( $w ) ) {
			$a = (int) preg_replace( '/\D/', '', (string) ( $agreed[ $id ] ?? '' ) );
			if ( $need_amounts ) {
				if ( $a < (int) $w->price || $a > (int) $w->price_max ) {
					return new WP_Error( 'c1904_field', 'Enter the agreed amount for ' . c1904_wash_label( $w ) . ', between ' . c1904_naira( $w->price ) . ' and ' . c1904_naira( $w->price_max ) . '.' );
				}
				$amount = $a;
			}
		}
		$items[] = array(
			'id'     => (int) $w->id,
			'name'   => c1904_wash_label( $w ),
			'amount' => $amount,
			'range'  => c1904_wash_is_range( $w ),
		);
		$total  += $amount;
	}
	if ( ! $items ) {
		return new WP_Error( 'c1904_field', 'Choose at least one service.' );
	}
	return array( $items, $total );
}

/** Services on a booking or wash row (older rows only have one wash type). */
function c1904_row_items( $row ) {
	$items = json_decode( (string) ( $row->items ?? '' ), true );
	if ( is_array( $items ) && $items ) {
		return $items;
	}
	$w = c1904_wash_type( (int) $row->wash_type_id );
	return array(
		array(
			'id'     => (int) $row->wash_type_id,
			'name'   => $row->wash_name ?? ( $w ? c1904_wash_label( $w ) : 'Wash' ),
			'amount' => (int) ( $row->amount ?? ( $w ? $w->price : 0 ) ),
			'range'  => $w ? c1904_wash_is_range( $w ) : false,
		),
	);
}

function c1904_items_label( $items ) {
	return implode( ' + ', array_map( fn( $i ) => preg_replace( array( '/ · (Sedan|SUV plus|SUV|Bus|Truck|Maruwa|Scooter|Bike|Bus or truck)$/', '/^Rugs? · /' ), '', $i['name'] ), $items ) );
}

/** Estimated total for a booking: fixed prices plus "from" prices for ranges. */
function c1904_items_estimate( $items ) {
	$sum  = array_sum( array_column( $items, 'amount' ) );
	$from = in_array( true, array_column( $items, 'range' ), true );
	return ( $from ? 'From ' : '' ) . c1904_naira( $sum );
}

function c1904_years() {
	$now = (int) current_time( 'Y' ) + 1;
	return range( $now, 1980 );
}

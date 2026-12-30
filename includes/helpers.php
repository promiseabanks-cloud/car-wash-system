<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Network-wide table name, shared by every site in the network. */
function c1904_table( $name ) {
	global $wpdb;
	return $wpdb->base_prefix . '1904_' . $name;
}

function c1904_naira( $amount ) {
	$a = (float) $amount;
	return '₦' . number_format( $a, abs( $a - round( $a ) ) > 0.004 ? 2 : 0 ); // Kobo only when there are some.
}

function c1904_now() {
	return current_time( 'mysql' );
}

function c1904_today() {
	return current_time( 'Y-m-d' );
}

function c1904_times_of_day() {
	return array(
		'MORNING'   => 'Morning',
		'AFTERNOON' => 'Afternoon',
		'EVENING'   => 'Evening / Night',
	);
}

function c1904_current_time_of_day() {
	$h = (int) current_time( 'G' );
	if ( $h < 12 ) {
		return 'MORNING';
	}
	return $h < 17 ? 'AFTERNOON' : 'EVENING';
}

/** Ways a wash can be paid for. Cash was retired on 3 Nov 2026 and brought back the same day (0.9.3). */
function c1904_payment_methods() {
	return array(
		'CASH'     => 'Cash',
		'POS'      => 'POS / Card',
		'TRANSFER' => 'Bank transfer',
		'WALLET'   => 'Customer wallet',
	);
}

/** Labels for every payment method, so older records always read properly. */
/** Money that came in through the website (card at checkout, or keyed in at the counter) is one channel: WEBSITE. */
function c1904_pay_channel( $method ) {
	$m = (string) $method;
	return 'CARD' === $m ? 'WEBSITE' : $m;
}

function c1904_payment_labels() {
	return c1904_payment_methods() + array( 'CASH' => 'Cash', 'CARD' => 'Website order', 'CHOWDECK' => 'Chowdeck', 'WEBSITE' => 'Website order', 'MEMBER' => 'Membership' );
}

function c1904_label( $map, $key ) {
	return $map[ $key ] ?? $key;
}

function c1904_normalize_plate( $plate ) {
	$plate = strtoupper( trim( preg_replace( '/\s+/', ' ', (string) $plate ) ) );
	return sanitize_text_field( $plate );
}

/**
 * True when a plate stands in for "this car has no number plate" (0.9.5).
 * Such cars are never blocked by the one-wash-per-plate-per-day rule, so several
 * plateless cars can be logged on the same day. Letters and digits are compared, so
 * "N/A", "n.a." and "NONE" all count.
 */
function c1904_is_plateless( $plate ) {
	$p = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $plate ) );
	return '' === $p || in_array( $p, array( 'NONE', 'NA', 'NIL', 'NO', 'NOPLATE', 'NOPLATES', 'NONUMBER', 'UNKNOWN' ), true );
}

/** The 1904 ID shown on cards and receipts: short, e.g. "BE 45" (modules/membership.php). Older receipts carry 1904-00012, which still works. */
function c1904_customer_code( $user_id ) {
	$short = function_exists( 'c1904_mb_code' ) ? c1904_mb_code( $user_id ) : '';
	if ( '' !== $short ) {
		return $short;
	}
	return '1904-' . str_pad( (string) $user_id, 5, '0', STR_PAD_LEFT );
}

function c1904_user_id_from_code( $code ) {
	if ( preg_match( '/^1904-?0*(\d+)$/i', trim( $code ), $m ) ) {
		return (int) $m[1];
	}
	return function_exists( 'c1904_mb_user_from_id' ) ? c1904_mb_user_from_id( $code ) : 0;
}

function c1904_site_url_for( $domain, $path = '/' ) {
	return 'https://' . $domain . $path;
}

function c1904_app_url( $path = '/' ) {
	return c1904_site_url_for( C1904_APP_DOMAIN, $path );
}

function c1904_staff_url( $path = '/' ) {
	return c1904_site_url_for( C1904_STAFF_DOMAIN, $path );
}

/** The public website (1904solutions.com). */
function c1904_main_url( $path = '/' ) {
	return get_home_url( get_main_site_id(), $path );
}

function c1904_is_app_site() {
	return get_blog_details()->domain === C1904_APP_DOMAIN;
}

function c1904_is_staff_site() {
	return get_blog_details()->domain === C1904_STAFF_DOMAIN;
}

function c1904_notify_emails() {
	$raw = (string) get_site_option( 'c1904_notify_emails', '' );
	return array_values( array_filter( array_map( 'trim', preg_split( '/[,\s]+/', $raw ) ), 'is_email' ) );
}

/** Sends a 1904 alert: an intro line and label/value rows in the shared email layout (includes/emails.php). */
function c1904_mail( $to, $subject, $rows, $intro = '' ) {
	if ( empty( $to ) ) {
		return;
	}
	c1904_send_email(
		$to,
		$subject,
		array(
			'title' => esc_html( $subject ),
			'intro' => $intro ? '<p style="margin:0">' . esc_html( $intro ) . '</p>' : '',
			'body'  => c1904_email_rows( $rows ),
		)
	);
}

function c1904_flash( $msg = null, $type = 'ok' ) {
	if ( null !== $msg ) {
		$GLOBALS['c1904_flash'] = array( $msg, $type );
		return '';
	}
	if ( empty( $GLOBALS['c1904_flash'] ) && isset( $_GET['c1904_msg'] ) ) {
		$GLOBALS['c1904_flash'] = array( sanitize_text_field( wp_unslash( $_GET['c1904_msg'] ) ), isset( $_GET['c1904_err'] ) ? 'error' : 'ok' );
	}
	if ( empty( $GLOBALS['c1904_flash'] ) ) {
		return '';
	}
	list( $m, $t ) = $GLOBALS['c1904_flash'];
	return '<div class="c1904-notice c1904-notice-' . esc_attr( $t ) . '">' . esc_html( $m ) . '</div>';
}

/**
 * The page a form was sent from, so the person lands back where they were (0.9.2).
 * wp_get_referer() returns nothing when a form posts to its own URL, which sent people to the home screen.
 */
function c1904_back_url( $fallback ) {
	$ref = wp_get_raw_referer();
	return $ref ? wp_validate_redirect( $ref, $fallback ) : $fallback;
}

function c1904_redirect_with( $url, $msg, $error = false ) {
	$args = array( 'c1904_msg' => rawurlencode( $msg ) );
	if ( $error ) {
		$args['c1904_err'] = 1;
	}
	wp_safe_redirect( add_query_arg( $args, $url ) );
	exit;
}

function c1904_wash_types( $active_only = true ) {
	global $wpdb;
	$t   = c1904_table( 'wash_types' );
	$sql = "SELECT * FROM $t" . ( $active_only ? ' WHERE active = 1' : '' ) . ' ORDER BY sort_order, id';
	return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL
}

function c1904_wash_label( $w ) {
	return '' !== (string) ( $w->vehicle ?? '' ) ? $w->name . ' · ' . $w->vehicle : $w->name;
}

function c1904_wash_is_range( $w ) {
	return (int) ( $w->price_max ?? 0 ) > (int) $w->price;
}

function c1904_wash_price_label( $w ) {
	return c1904_wash_is_range( $w ) ? c1904_naira( $w->price ) . ' to ' . c1904_naira( $w->price_max ) : c1904_naira( $w->price );
}

/** <option>s grouped by vehicle, for the staff log and the customer booking form. */
function c1904_wash_options( $selected = 0 ) {
	$groups = array();
	foreach ( c1904_wash_types() as $w ) {
		$groups[ '' !== $w->vehicle ? $w->vehicle : 'Other' ][] = $w;
	}
	$out = '';
	foreach ( $groups as $g => $rows ) {
		$out .= '<optgroup label="' . esc_attr( $g ) . '">';
		foreach ( $rows as $w ) {
			$out .= sprintf(
				'<option value="%d" data-price="%d" data-max="%d"%s>%s</option>',
				$w->id,
				$w->price,
				c1904_wash_is_range( $w ) ? $w->price_max : 0,
				selected( (int) $selected, (int) $w->id, false ),
				esc_html( c1904_wash_label( $w ) . ' · ' . c1904_wash_price_label( $w ) )
			);
		}
		$out .= '</optgroup>';
	}
	return $out;
}

function c1904_wash_type( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'wash_types' ) . ' WHERE id = %d', $id ) );
}

function c1904_user_cars( $user_id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'cars' ) . ' WHERE user_id = %d ORDER BY id', $user_id ) );
}

function c1904_cars_data() {
	static $data = null;
	if ( null === $data ) {
		$data = json_decode( (string) file_get_contents( C1904_DIR . 'assets/cars.json' ), true );
	}
	return $data;
}

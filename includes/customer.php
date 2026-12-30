<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Customer area on the app site:
 * [c1904_register] [c1904_login] [c1904_account] and the public [c1904_prices].
 */

add_action( 'init', 'c1904_customer_handle_post' );

function c1904_customer_handle_post() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_customer_action'] ) ) {
		return;
	}
	$action = sanitize_key( $_POST['c1904_customer_action'] );
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904_' . $action ) ) {
		c1904_flash( 'Your session expired. Please try again.', 'error' );
		return;
	}
	$back = c1904_back_url( home_url( '/' ) );
	$back = remove_query_arg( array( 'c1904_msg', 'c1904_err', 'reference', 'trxref' ), $back );
	$post = wp_unslash( $_POST );
	// Where to go after logging in: e.g. back to a booking started on the main website.
	$next = (string) ( $post['redirect'] ?? '' );
	$next = $next ? wp_validate_redirect( esc_url_raw( $next ), home_url( '/' ) ) : home_url( '/' );

	if ( 'register' === $action ) {
		if ( c1904_too_many( 'register', 5 ) ) {
			c1904_flash( 'Too many sign-ups from this connection. Please try again in an hour, or call us.', 'error' );
			return;
		}
		$r = c1904_register_customer( $post );
		if ( is_wp_error( $r ) ) {
			c1904_flash( $r->get_error_message(), 'error' );
			return;
		}
		wp_set_current_user( $r );
		wp_set_auth_cookie( $r, true );
		wp_parse_str( (string) wp_parse_url( $next, PHP_URL_QUERY ), $q );
		$then = array( 'then' => 'book' === ( $q['tab'] ?? '' ) ? 'book' : '', 'services' => $q['services'] ?? '', 'vehicle' => $q['vehicle'] ?? '' );
		c1904_set_side_cookie( '' );
		if ( $then['then'] ) {
			update_user_meta( $r, 'c1904_services', 'both' ); // They came to book a wash.
		}
		if ( ! $then['then'] && ! c1904_has_carwash( $r ) && ! in_array( (string) ( $q['tab'] ?? '' ), array( 'cafe', 'menu', 'desk', 'member', 'checkin', 'order' ), true ) ) {
			c1904_redirect_with( c1904_app_link( 'cafe' ), 'Welcome to 1904! Your account is ready.' );
		}
		if ( $then['then'] || in_array( (string) ( $q['tab'] ?? '' ), array( 'cafe', 'menu', 'desk', 'member', 'checkin', 'order' ), true ) ) {
			c1904_redirect_with( $then['then'] ? c1904_app_link( 'car', array_filter( $then ) ) : c1904_app_link( (string) $q['tab'] ), 'Welcome to 1904! Your account is ready.' );
		}
		c1904_redirect_with( c1904_app_link( 'pick' ), 'Welcome to 1904! Where would you like to start?' );
	}

	if ( 'login' === $action ) {
		$u = wp_signon(
			array(
				'user_login'    => sanitize_text_field( $post['email'] ?? '' ),
				'user_password' => (string) ( $post['password'] ?? '' ),
				'remember'      => true,
			),
			is_ssl()
		);
		if ( is_wp_error( $u ) ) {
			c1904_flash( 'c1904_locked' === $u->get_error_code() ? $u->get_error_message() : 'Email or password is incorrect.', 'error' );
			return;
		}
		wp_safe_redirect( $next );
		exit;
	}

	$uid = get_current_user_id();
	if ( ! $uid ) {
		return;
	}

	switch ( $action ) {
		case 'resend_confirm':
			$pending = get_user_meta( $uid, 'c1904_email_confirm', true );
			if ( ! get_transient( 'c1904_confirm_' . $uid ) ) {
				set_transient( 'c1904_confirm_' . $uid, 1, 2 * MINUTE_IN_SECONDS );
				c1904_send_email_confirm( $uid, is_array( $pending ) && ! empty( $pending['email'] ) && $pending['expires'] > time() ? $pending['email'] : '' );
			}
			c1904_redirect_with( $back, 'Link sent. Check your inbox (and spam).' );
			break;

		case 'save_car':
			$id = c1904_save_car( $uid, $post, (int) ( $post['car_id'] ?? 0 ) );
			if ( is_wp_error( $id ) ) {
				c1904_flash( $id->get_error_message(), 'error' );
				return;
			}
			// Coming from a booking: go straight back to it with the new car picked.
			if ( 'book' === ( $post['then'] ?? '' ) ) {
				c1904_redirect_with( c1904_app_link( 'book', array_filter( array( 'car' => $id, 'services' => sanitize_text_field( $post['services'] ?? '' ) ) ) ), 'Car saved. Now pick your services.' );
			}
			c1904_redirect_with( c1904_app_link( 'cars' ), 'Car saved.' );
			break;

		case 'delete_car':
			global $wpdb;
			$wpdb->delete( c1904_table( 'cars' ), array( 'id' => (int) ( $post['car_id'] ?? 0 ), 'user_id' => $uid ) );
			c1904_redirect_with( c1904_app_link( 'cars' ), 'Car removed.' );
			break;

		case 'book':
			$r = c1904_create_booking( $uid, $post );
			if ( is_wp_error( $r ) ) {
				c1904_flash( $r->get_error_message(), 'error' );
				return;
			}
			c1904_redirect_with( c1904_app_link( 'home' ), 'Booked! We will see you then.' );
			break;

		case 'cancel_booking':
			global $wpdb;
			$wpdb->update( c1904_table( 'bookings' ), array( 'status' => 'CANCELLED' ), array( 'id' => (int) ( $post['booking_id'] ?? 0 ), 'user_id' => $uid, 'status' => 'BOOKED' ) );
			c1904_redirect_with( $back, 'Booking cancelled.' );
			break;

		case 'topup':
			$url = c1904_paystack_start_topup( $uid, (int) ( $post['amount'] ?? 0 ) );
			if ( is_wp_error( $url ) ) {
				c1904_redirect_with( $back, $url->get_error_message(), true );
			}
			wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect -- Paystack checkout.
			exit;

		case 'profile':
			$name = sanitize_text_field( $post['name'] ?? '' );
			if ( $name ) {
				wp_update_user( array( 'ID' => $uid, 'display_name' => $name, 'first_name' => $name ) );
			}
			update_user_meta( $uid, 'c1904_phone', sanitize_text_field( $post['phone'] ?? '' ) );
			c1904_redirect_with( $back, 'Profile updated.' );
			break;
	}
}

/** @return int|WP_Error user id */
function c1904_register_customer( array $p ) {
	$name  = sanitize_text_field( $p['name'] ?? '' );
	$email = sanitize_email( $p['email'] ?? '' );
	$phone = sanitize_text_field( $p['phone'] ?? '' );
	$pass  = (string) ( $p['password'] ?? '' );
	if ( ! in_array( sanitize_key( $p['service'] ?? '' ), array( 'cafe', 'carwash', 'both' ), true ) ) {
		return new WP_Error( 'c1904_field', 'Please choose what you need: the cafe, the car wash, or both.' );
	}
	if ( ! $name || ! is_email( $email ) || ! $phone ) {
		return new WP_Error( 'c1904_field', 'Please fill in your name, a valid email and your phone number.' );
	}
	if ( strlen( $pass ) < 8 ) {
		return new WP_Error( 'c1904_field', 'Choose a password of at least 8 characters.' );
	}
	if ( email_exists( $email ) ) {
		return new WP_Error( 'c1904_field', 'An account with this email already exists. Please log in.' );
	}
	$login = sanitize_user( current( explode( '@', $email ) ), true );
	$base  = $login ? $login : 'customer';
	$i     = 1;
	while ( username_exists( $login ) || ! $login ) {
		$login = $base . $i++;
	}
	$id = wp_insert_user(
		array(
			'user_login'   => $login,
			'user_email'   => $email,
			'user_pass'    => $pass,
			'display_name' => $name,
			'first_name'   => $name,
			'role'         => 'subscriber',
		)
	);
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	update_user_meta( $id, 'c1904_phone', $phone );
	update_user_meta( $id, 'c1904_customer', 1 );
	update_user_meta( $id, 'c1904_services', 'cafe' === sanitize_key( $p['service'] ?? '' ) ? 'cafe' : 'both' ); // Car wash (or both) includes the cafe; cafe-only has no car wash.
	c1904_send_customer_welcome( $id );
	c1904_send_email_confirm( $id );
	return $id;
}

// Accept email as the login name everywhere.
add_filter(
	'authenticate',
	function ( $user, $username, $password ) {
		if ( $user instanceof WP_User || ! is_email( $username ) ) {
			return $user;
		}
		$u = get_user_by( 'email', $username );
		return $u ? wp_authenticate_username_password( null, $u->user_login, $password ) : $user;
	},
	20,
	3
);

function c1904_nonce( $action ) {
	return '<input type="hidden" name="c1904_customer_action" value="' . esc_attr( $action ) . '">' .
		'<input type="hidden" name="_c1904" value="' . esc_attr( wp_create_nonce( 'c1904_' . $action ) ) . '">';
}

// The old page shortcodes now live in the app shell; keep them so page content never shows raw tags.
foreach ( array( 'c1904_register', 'c1904_login', 'c1904_account' ) as $c1904_sc ) {
	add_shortcode( $c1904_sc, '__return_empty_string' );
}

add_shortcode(
	'c1904_prices',
	function () {
		$out = '<div class="c1904 c1904-prices">';
		foreach ( c1904_vehicle_types() as $t ) {
			$out .= '<div class="c1904-price"><strong>' . esc_html( $t ) . '</strong><ul>';
			foreach ( c1904_menu() as $m ) {
				if ( in_array( $t, $m['fits'], true ) ) {
					$out .= '<li><span>' . esc_html( $m['name'] ) . '</span><b>' . esc_html( $m['max'] ? c1904_naira( $m['price'] ) . ' to ' . c1904_naira( $m['max'] ) : c1904_naira( $m['price'] ) ) . '</b></li>';
				}
			}
			$out .= '</ul></div>';
		}
		return $out . '</div>';
	}
);

function c1904_upcoming_bookings( $uid ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'bookings' ) . " WHERE user_id = %d AND status = 'BOOKED' AND booking_date >= %s ORDER BY booking_date, FIELD(time_of_day,'MORNING','AFTERNOON','EVENING'), id", $uid, c1904_today() ) );
}

/** Saves a customer's car (new or edited). */
function c1904_save_car( $uid, array $post, $car_id = 0 ) {
	global $wpdb;
	$make  = sanitize_text_field( $post['make'] ?? '' );
	$model = sanitize_text_field( $post['model'] ?? '' );
	$plate = c1904_normalize_plate( $post['plate'] ?? '' );
	if ( ! $make || ! $plate ) {
		return new WP_Error( 'c1904_field', 'Car make and number plate are required.' );
	}
	$type = c1904_clean_vehicle( $post['vehicle_type'] ?? '' );
	$row  = array(
		'make'         => $make,
		'model'        => $model,
		'year'         => substr( preg_replace( '/\D/', '', (string) ( $post['year'] ?? '' ) ), 0, 4 ),
		'color'        => sanitize_text_field( $post['color'] ?? '' ),
		'plate'        => $plate,
		'vehicle_type' => $type ? $type : c1904_guess_vehicle( $make, $model ),
	);
	if ( $car_id ) {
		$wpdb->update( c1904_table( 'cars' ), $row, array( 'id' => (int) $car_id, 'user_id' => (int) $uid ) );
		return (int) $car_id;
	}
	$row['user_id']    = (int) $uid;
	$row['created_at'] = c1904_now();
	$wpdb->insert( c1904_table( 'cars' ), $row );
	return (int) $wpdb->insert_id;
}

function c1904_user_car( $uid, $car_id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'cars' ) . ' WHERE id = %d AND user_id = %d', $car_id, $uid ) );
}

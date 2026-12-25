<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Staff tracker on the staff site: [c1904_staff]
 * Tabs: log a wash, today, bookings, customers & wallets, reports and staff (managers).
 */

add_action( 'init', 'c1904_staff_handle_post' );

function c1904_staff_handle_post() {
	if ( ! c1904_is_staff_site() || ! c1904_is_staff() ) {
		return;
	}
	if ( isset( $_GET['c1904_csv'] ) && current_user_can( 'c1904_manage' ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_c1904'] ?? '' ) ), 'c1904_csv' ) ) {
		c1904_export_csv( sanitize_text_field( wp_unslash( $_GET['from'] ?? c1904_today() ) ), sanitize_text_field( wp_unslash( $_GET['to'] ?? c1904_today() ) ) );
	}
	if ( isset( $_GET['c1904_cafe_csv'] ) && c1904_in_unit( 'cafe' ) && current_user_can( 'c1904_manage' ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_c1904'] ?? '' ) ), 'c1904_cafe_csv' ) ) {
		c1904_cafe_export_csv( sanitize_text_field( wp_unslash( $_GET['from'] ?? c1904_today() ) ), sanitize_text_field( wp_unslash( $_GET['to'] ?? c1904_today() ) ) );
	}
	if ( isset( $_GET['c1904_washer_csv'] ) && current_user_can( 'c1904_manage' ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_c1904'] ?? '' ) ), 'c1904_washer_csv' ) ) {
		c1904_export_washer_pay_csv( sanitize_text_field( wp_unslash( $_GET['from'] ?? c1904_today() ) ), sanitize_text_field( wp_unslash( $_GET['to'] ?? c1904_today() ) ) );
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_staff_action'] ) ) {
		return;
	}
	$action = sanitize_key( $_POST['c1904_staff_action'] );
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904s_' . $action ) ) {
		c1904_flash( 'Your session expired. Please try again.', 'error' );
		return;
	}
	$post = wp_unslash( $_POST );
	$me   = get_current_user_id();
	$base = remove_query_arg( array( 'c1904_msg', 'c1904_err', 'booking' ), c1904_back_url( home_url( '/' ) ) );

	if ( 0 === strpos( $action, 'cafe_' ) ) {
		c1904_cafe_handle( $action, $post, $me );
		return;
	}
	if ( c1904_finance_only() ) {
		c1904_redirect_with( c1904_staff_link( 'fin_today' ), 'That is not part of the finance app.', true );
	}
	if ( c1904_hr_only() ) {
		c1904_redirect_with( c1904_staff_link( 'hr_home' ), 'That is not part of the HR desk.', true );
	}
	if ( ! c1904_in_unit( 'carwash' ) ) {
		// Cafe-only staff have no car wash actions.
		c1904_redirect_with( c1904_staff_link( c1904_home_screen() ), 'That is part of the car wash app.', true );
	}

	switch ( $action ) {
		case 'log_wash':
			$r = c1904_record_wash( $post, $me );
			if ( is_wp_error( $r ) ) {
				c1904_flash( $r->get_error_message(), 'error' ); // Keep the form filled in.
				return;
			}
			$w = c1904_get_wash( $r );
			c1904_redirect_with( c1904_staff_link( 'today' ), sprintf( 'Saved: %s %s · %s · %s. Alert sent.', $w->make, $w->plate, c1904_naira( $w->amount ), c1904_label( c1904_payment_labels(), $w->payment_method ) ) );
			break;

		case 'edit_wash':
			$r = c1904_update_wash( (int) ( $post['wash_id'] ?? 0 ), $post, $me );
			if ( is_wp_error( $r ) ) {
				c1904_flash( $r->get_error_message(), 'error' ); // Keep the form filled in.
				return;
			}
			c1904_redirect_with( c1904_staff_link( 'today' ), 'Wash updated. The change is on record.' );
			break;

		case 'void_wash':
			if ( ! current_user_can( 'c1904_manage' ) ) {
				return;
			}
			$r = c1904_void_wash( (int) ( $post['wash_id'] ?? 0 ), sanitize_text_field( $post['reason'] ?? '' ), $me );
			c1904_redirect_with( $base, is_wp_error( $r ) ? $r->get_error_message() : 'Wash voided.', is_wp_error( $r ) );
			break;

		case 'wash_remark':
			// Any staff member can add or edit the closing remark on a wash (0.11.0).
			c1904_set_wash_remark( (int) ( $post['wash_id'] ?? 0 ), $post['remark'] ?? '' );
			c1904_redirect_with( $base, 'Remark saved.' );
			break;

		case 'save_daily_remark':
			// Every staff member leaves one note per day on how the day went (0.11.0).
			c1904_save_daily_remark( $me, c1904_today(), $post['body'] ?? '' );
			c1904_redirect_with( c1904_staff_link( 'daily' ), '' === trim( (string) ( $post['body'] ?? '' ) ) ? 'Your remark was removed.' : 'Thanks, your daily remark is in.' );
			break;

		case 'counter_topup':
			$uid    = (int) ( $post['customer_id'] ?? 0 );
			$amount = (int) ( $post['amount'] ?? 0 );
			$method = strtoupper( sanitize_key( $post['method'] ?? '' ) );
			if ( $amount <= 0 || ! in_array( $method, array( 'CASH', 'POS', 'TRANSFER' ), true ) ) {
				c1904_redirect_with( $base, 'Enter an amount and how the customer paid.', true );
			}
			$r = c1904_wallet_counter_topup( $uid, $amount, $method, $me );
			if ( ! is_wp_error( $r ) ) {
				$c = get_userdata( $uid );
				c1904_mail(
					c1904_notify_emails(),
					sprintf( 'Wallet top-up at counter: %s · %s', $c->display_name, c1904_naira( $amount ) ),
					array(
						'Customer'    => $c->display_name . ' · ' . c1904_customer_code( $uid ),
						'Amount'      => c1904_naira( $amount ),
						'Paid by'     => c1904_label( c1904_payment_labels(), $method ),
						'New balance' => c1904_naira( c1904_wallet_balance( $uid ) ),
						'By'          => wp_get_current_user()->display_name,
					)
				);
			}
			c1904_redirect_with( $base, is_wp_error( $r ) ? $r->get_error_message() : 'Wallet topped up with ' . c1904_naira( $amount ) . '.', is_wp_error( $r ) );
			break;

		case 'add_staff':
			if ( ! current_user_can( 'c1904_manage' ) ) {
				return;
			}
			$email = sanitize_email( $post['email'] ?? '' );
			$name  = sanitize_text_field( $post['name'] ?? '' );
			$role  = in_array( $post['role'] ?? '', array( 'c1904_manager', 'c1904_admin', 'c1904_ceo', 'c1904_accountant', 'c1904_cfo', 'c1904_hr', 'c1904_cashier' ), true ) ? $post['role'] : 'c1904_clerk';
			if ( ! in_array( $role, array( 'c1904_clerk', 'c1904_admin', 'c1904_cashier' ), true ) && ! current_user_can( 'c1904_ceo' ) ) {
				c1904_redirect_with( $base, 'Only the CEO can add managers, CEOs, accountants and the CFO. You can add clerks and admins.', true );
			}
			$pass  = trim( (string) ( $post['password'] ?? '' ) );
			if ( ! $name || ! is_email( $email ) || ( '' !== $pass && strlen( $pass ) < 8 ) ) {
				c1904_redirect_with( $base, 'Enter a name and a valid email. A starting password needs 8 or more characters, or leave it blank.', true );
			}
			$uid = email_exists( $email );
			$new = ! $uid;
			if ( $new ) {
				$uid = wp_insert_user(
					array(
						'user_login'   => sanitize_user( current( explode( '@', $email ) ) . wp_rand( 10, 99 ), true ),
						'user_email'   => $email,
						'user_pass'    => '' !== $pass ? $pass : wp_generate_password( 24 ),
						'display_name' => $name,
						'first_name'   => $name,
						'role'         => $role,
					)
				);
				if ( is_wp_error( $uid ) ) {
					c1904_redirect_with( $base, $uid->get_error_message(), true );
				}
			} else {
				// An existing account keeps its role unless the person adding them outranks it:
				// only the CEO or a super admin may change a manager, CEO or admin, and nobody can touch a super admin.
				$senior = user_can( $uid, 'c1904_manage' ) || user_can( $uid, 'c1904_ceo' ) || user_can( $uid, 'manage_options' );
				if ( is_super_admin( $uid ) || (int) $uid === (int) $me || ( $senior && ! current_user_can( 'c1904_ceo' ) ) ) {
					c1904_redirect_with( $base, 'That person is already on the team at manager level or above. Only the CEO can change their role.', true );
				}
				add_user_to_blog( get_current_blog_id(), $uid, $role );
			}
			$unit = sanitize_key( $post['unit'] ?? 'carwash' );
			if ( ! in_array( $unit, array( 'carwash', 'cafe', 'both' ), true ) || ( 'both' === $unit && in_array( $role, array( 'c1904_clerk', 'c1904_admin', 'c1904_cashier' ), true ) ) ) {
				$unit = in_array( $role, array( 'c1904_clerk', 'c1904_admin', 'c1904_cashier' ), true ) ? 'carwash' : 'both';
			}
			update_user_meta( $uid, 'c1904_unit', $unit );
			if ( in_array( $role, array( 'c1904_accountant', 'c1904_cfo' ), true ) ) {
				c1904_fin_audit( 'added staff', $name . ' as ' . c1904_role_name( $role ) );
			}
			c1904_send_staff_welcome( $uid, $role, $me, $new );
			c1904_send_staff_added_alerts( $uid, $role, $me );
			c1904_redirect_with( $base, $name . ' is on the team. We emailed them a welcome guide.' );
			break;

		case 'set_unit':
			$r = c1904_set_unit( (int) ( $post['user_id'] ?? 0 ), sanitize_key( $post['unit'] ?? '' ), $me );
			c1904_redirect_with( $base, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;

		case 'change_role':
			// Only the CEO and super admins can change roles (c1904_ceo). Checked here, not just hidden in the screen.
			if ( ! current_user_can( 'c1904_ceo' ) ) {
				c1904_redirect_with( $base, 'Only the CEO can change staff roles.', true );
			}
			$r = c1904_change_staff_role( (int) ( $post['user_id'] ?? 0 ), (string) ( $post['role'] ?? '' ), $me );
			c1904_redirect_with( $base, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;

		case 'remove_staff':
			if ( ! current_user_can( 'c1904_manage' ) ) {
				return;
			}
			$uid = (int) ( $post['user_id'] ?? 0 );
			$senior = user_can( $uid, 'c1904_manage' ) || user_can( $uid, 'c1904_ceo' ) || user_can( $uid, 'manage_options' );
			if ( $uid && $uid !== $me && ! is_super_admin( $uid ) && ( current_user_can( 'c1904_ceo' ) || ! $senior ) ) {
				remove_user_from_blog( $uid, get_current_blog_id() );
			}
			c1904_redirect_with( $base, 'Staff access removed.' );
			break;

		case 'add_washer':
			if ( ! current_user_can( 'c1904_manage' ) ) {
				return;
			}
			$r = c1904_add_washer( $post['washer_name'] ?? '', $post['washer_phone'] ?? '', $me );
			c1904_redirect_with( c1904_staff_link( 'washers' ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;

		case 'remove_washer':
			if ( ! current_user_can( 'c1904_manage' ) ) {
				return;
			}
			$r = c1904_remove_washer( (int) ( $post['washer_id'] ?? 0 ) );
			c1904_redirect_with( c1904_staff_link( 'washers' ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;

		case 'save_prices':
			// Prices and settings, edited inside the staff app (0.10.1). Same guard as the network settings page.
			if ( ! current_user_can( 'manage_network_options' ) ) {
				c1904_redirect_with( c1904_staff_link( 'settings' ), 'Only a super admin can edit prices.', true );
			}
			global $wpdb;
			$t = c1904_table( 'wash_types' );
			foreach ( (array) ( $post['types'] ?? array() ) as $id => $row ) {
				$wpdb->update(
					$t,
					array(
						'name'        => sanitize_text_field( $row['name'] ?? '' ),
						'description' => sanitize_text_field( $row['description'] ?? '' ),
						'vehicle'     => sanitize_text_field( $row['vehicle'] ?? '' ),
						'price'       => max( 0, (int) ( $row['price'] ?? 0 ) ),
						'price_max'   => max( 0, (int) ( $row['price_max'] ?? 0 ) ),
						'sort_order'  => (int) ( $row['sort_order'] ?? 0 ),
						'active'      => empty( $row['active'] ) ? 0 : 1,
					),
					array( 'id' => (int) $id )
				);
			}
			$new = (array) ( $post['new'] ?? array() );
			if ( ! empty( $new['name'] ) ) {
				$wpdb->insert(
					$t,
					array(
						'name'        => sanitize_text_field( $new['name'] ),
						'description' => sanitize_text_field( $new['description'] ?? '' ),
						'vehicle'     => sanitize_text_field( $new['vehicle'] ?? '' ),
						'price'       => max( 0, (int) ( $new['price'] ?? 0 ) ),
						'price_max'   => max( 0, (int) ( $new['price_max'] ?? 0 ) ),
						'sort_order'  => (int) ( $new['sort_order'] ?? 99 ),
						'active'      => 1,
					)
				);
			}
			c1904_redirect_with( c1904_staff_link( 'settings' ), 'Wash types saved.' );
			break;

		case 'save_settings':
			if ( ! current_user_can( 'manage_network_options' ) ) {
				c1904_redirect_with( c1904_staff_link( 'settings' ), 'Only a super admin can edit settings.', true );
			}
			update_site_option( 'c1904_notify_emails', sanitize_textarea_field( $post['notify_emails'] ?? '' ) );
			update_site_option( 'c1904_min_topup', max( 100, (int) ( $post['min_topup'] ?? 1000 ) ) );
			update_site_option( 'c1904_paystack_public', sanitize_text_field( $post['paystack_public'] ?? '' ) );
			$secret = sanitize_text_field( $post['paystack_secret'] ?? '' );
			if ( '' !== $secret ) {
				update_site_option( 'c1904_paystack_secret', $secret );
			}
			if ( ! empty( $post['clear_secret'] ) ) {
				update_site_option( 'c1904_paystack_secret', '' );
			}
			update_site_option( 'c1904_gateway', 'flutterwave' === ( $post['gateway'] ?? '' ) ? 'flutterwave' : 'paystack' );
			foreach ( array( 'flw_secret' => 'flw_secret', 'flw_hash' => 'flw_hash' ) as $field => $opt ) {
				$val = sanitize_text_field( $post[ $field ] ?? '' );
				if ( '' !== $val ) {
					update_site_option( 'c1904_' . $opt, $val );
				}
			}
			if ( ! empty( $post['clear_flw'] ) ) {
				update_site_option( 'c1904_flw_secret', '' );
				update_site_option( 'c1904_flw_hash', '' );
			}
			c1904_redirect_with( c1904_staff_link( 'settings' ), 'Settings saved.' );
			break;
	}
}

/**
 * Change a staff member's role on this staff site (0.9.1).
 * The caller must already be a CEO or super admin. Nobody can change their own role, a super admin
 * or a site admin, and the last CEO cannot be moved down.
 *
 * @return string|WP_Error Success message or error.
 */
function c1904_change_staff_role( $uid, $role, $by ) {
	$roles = array( 'c1904_clerk', 'c1904_admin', 'c1904_cashier', 'c1904_manager', 'c1904_ceo', 'c1904_accountant', 'c1904_cfo', 'c1904_hr' );
	if ( ! current_user_can( 'c1904_ceo' ) ) {
		return new WP_Error( 'c1904_role', 'Only the CEO can change staff roles.' );
	}
	if ( ! in_array( $role, $roles, true ) ) {
		return new WP_Error( 'c1904_role', 'Pick Clerk, Admin, Manager, CEO, Accountant or CFO.' );
	}
	$blog = get_current_blog_id();
	$u    = $uid ? get_userdata( $uid ) : false;
	if ( ! $u || ! is_user_member_of_blog( $uid, $blog ) || ! array_intersect( $roles, (array) $u->roles ) ) {
		return new WP_Error( 'c1904_role', 'That person is not on the staff team.' );
	}
	if ( (int) $uid === (int) $by ) {
		return new WP_Error( 'c1904_role', 'You cannot change your own role. Ask another CEO.' );
	}
	if ( is_super_admin( $uid ) || in_array( 'administrator', (array) $u->roles, true ) ) {
		return new WP_Error( 'c1904_role', 'Admin accounts cannot be changed here.' );
	}
	$old = current( array_intersect( $roles, (array) $u->roles ) );
	if ( $old === $role && 1 === count( (array) $u->roles ) ) {
		return $u->display_name . ' is already a ' . c1904_role_name( $role ) . '.';
	}
	if ( 'c1904_ceo' === $old && 'c1904_ceo' !== $role && count( get_users( array( 'role' => 'c1904_ceo', 'fields' => 'ID', 'blog_id' => $blog ) ) ) <= 1 ) {
		return new WP_Error( 'c1904_role', $u->display_name . ' is the only CEO. Make someone else CEO first.' );
	}
	$u->set_role( $role ); // Replaces every role on this site, so no leftover higher role.
	clean_user_cache( $uid );
	c1904_fin_audit( 'role changed', $u->display_name . ': ' . c1904_role_name( $old ) . ' to ' . c1904_role_name( $role ) );
	c1904_send_role_changed_emails( $uid, $old, $role, $by );
	return sprintf( '%s is now a %s. We emailed them.', $u->display_name, c1904_role_name( $role ) );
}

function c1904_s_nonce( $action ) {
	return '<input type="hidden" name="c1904_staff_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="_c1904" value="' . esc_attr( wp_create_nonce( 'c1904s_' . $action ) ) . '">';
}

add_shortcode( 'c1904_staff', '__return_empty_string' );

require_once C1904_DIR . 'includes/staff-screens.php';

function c1904_export_csv( $from, $to ) {
	$rows = c1904_washes_between( $from, $to );
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="1904-washes-' . $from . '-to-' . $to . '.csv"' );
	$f = fopen( 'php://output', 'w' );
	fwrite( $f, "\xEF\xBB\xBF" );
	fputcsv( $f, array( 'Date', 'Time of day', 'Client', 'Phone', 'Customer ID', 'Make', 'Model', 'Year', 'Colour', 'Plate', 'Vehicle type', 'Services', 'Amount (NGN)', 'Paid by', 'Washer', 'Remark', 'Logged by', 'Status', 'Void reason' ) );
	foreach ( $rows as $w ) {
		$by = get_userdata( $w->recorded_by );
		fputcsv( $f, c1904_csv_safe( array( $w->created_at, c1904_label( c1904_times_of_day(), $w->time_of_day ), $w->client_name, $w->client_phone, $w->customer_id ? c1904_customer_code( $w->customer_id ) : '', $w->make, $w->model, $w->year, $w->color, $w->plate, $w->vehicle_type, $w->wash_name, $w->amount, c1904_label( c1904_payment_labels(), $w->payment_method ), $w->washer_name, $w->remark ?? '', $by ? $by->display_name : '', $w->status, $w->void_reason ) ) );
	}
	fclose( $f );
	exit;
}


<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Roles:
 * - Customers: subscribers of the app site.
 * - Clerks: "Car wash clerk" role on the staff site (c1904_staff).
 * - Managers: "Car wash manager" role or site administrators (c1904_staff + c1904_manage).
 * - CEO: "CEO" role, everything a manager has.
 * - Expenses (c1904_expenses): Managers, the CEO and super admins only.
 */
add_action(
	'init',
	function () {
		if ( ! get_role( 'c1904_clerk' ) ) {
			add_role( 'c1904_clerk', 'Car wash clerk', array( 'read' => true, 'c1904_staff' => true ) );
		}
		if ( ! get_role( 'c1904_manager' ) ) {
			add_role( 'c1904_manager', 'Car wash manager', array( 'read' => true, 'c1904_staff' => true, 'c1904_manage' => true, 'c1904_expenses' => true ) );
		}
		$m = get_role( 'c1904_manager' );
		if ( $m && ! $m->has_cap( 'c1904_expenses' ) ) {
			$m->add_cap( 'c1904_expenses' );
		}
		if ( ! get_role( 'c1904_admin' ) ) {
			// Admin: junior to the manager. A clerk who can also log expenses; no stats, reports, voids or staff accounts.
			add_role( 'c1904_admin', 'Admin', array( 'read' => true, 'c1904_staff' => true, 'c1904_expenses' => true, 'c1904_admin' => true ) );
		}
		if ( ! get_role( 'c1904_cashier' ) ) {
			// Cashier: car wash counter. Logs washes, takes payments (wallet top-ups, bookings) and sees the car wash cashflow, view only.
			add_role( 'c1904_cashier', 'Cashier', array( 'read' => true, 'c1904_staff' => true, 'c1904_cashier' => true ) );
		}
		if ( ! get_role( 'c1904_ceo' ) ) {
			add_role( 'c1904_ceo', 'CEO', array( 'read' => true, 'c1904_staff' => true, 'c1904_manage' => true, 'c1904_expenses' => true, 'c1904_ceo' => true ) );
		}
	}
);

add_filter(
	'user_has_cap',
	function ( $allcaps, $caps, $args, $user ) {
		// Site admins only count as managers on the staff site; super admins everywhere.
		if ( is_super_admin( $user->ID ) || ( ! empty( $allcaps['manage_options'] ) && c1904_is_staff_site() ) ) {
			$allcaps['c1904_staff']  = true;
			$allcaps['c1904_manage'] = true;
		}
		if ( is_super_admin( $user->ID ) ) {
			$allcaps['c1904_expenses'] = true;
			$allcaps['c1904_ceo']      = true;
		}
		return $allcaps;
	},
	10,
	4
);

function c1904_is_staff() {
	return is_user_logged_in() && current_user_can( 'c1904_staff' );
}

// Staff site: nothing is public. The app shell shows a log-in screen to visitors and a
// "staff only" screen to logged-in customers (see c1904_shell()).

// Customers never see wp-admin or the admin bar.
add_action(
	'admin_init',
	function () {
		if ( wp_doing_ajax() || current_user_can( 'edit_posts' ) || current_user_can( 'c1904_staff' ) ) {
			return;
		}
		wp_safe_redirect( c1904_is_app_site() ? home_url( '/account/' ) : home_url( '/' ) );
		exit;
	}
);

add_filter(
	'show_admin_bar',
	function ( $show ) {
		if ( c1904_is_staff_site() && ! current_user_can( 'edit_posts' ) ) {
			return false;
		}
		return current_user_can( 'edit_posts' ) ? $show : false;
	}
);

// After login: staff land on the tracker, customers on their account.
add_filter(
	'login_redirect',
	function ( $redirect, $requested, $user ) {
		if ( is_wp_error( $user ) || ! $user ) {
			return $redirect;
		}
		if ( c1904_is_staff_site() && user_can( $user, 'c1904_staff' ) && ! user_can( $user, 'edit_posts' ) ) {
			return home_url( '/' );
		}
		if ( c1904_is_app_site() && ! user_can( $user, 'edit_posts' ) ) {
			return home_url( '/account/' );
		}
		return $redirect;
	},
	10,
	3
);

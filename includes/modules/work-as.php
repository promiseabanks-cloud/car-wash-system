<?php
/**
 * Work as a role: a super admin does the real work of any staff role, under their own name.
 *
 * "View as" (preview.php) only looks: nothing can be saved there. "Work as" is the real thing. For this one log-in the
 * app treats the super admin as a Cafe Clerk, a Car Wash Manager and so on: same screens, same buttons, same limits.
 * Their account does not change, so every sale, wash and check-in carries their own name.
 *
 * How it works: the chosen role is kept in this browser's log-in session (not in the account), so other devices are not
 * touched and it ends at log out, after 12 hours, or with Exit. On each staff-app request the account's role, side and
 * finance access are read as the chosen role's. Nothing about the account is written while this is on.
 *
 * Only super admins can start it, and a role never gives more than a super admin already has.
 * Prefix: c1904_wa_. Look: assets/work-as.css.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

const C1904_WA_HOURS = 12;

/** key => [ name, role slug, side, what they do, finance access from Finance > Staff access ], in the groups people pick from. */
function c1904_wa_roles() {
	return array(
		'Cafe'     => array(
			'cafe_clerk'   => array( 'Cafe cashier', 'c1904_clerk', 'cafe', 'Counter, orders, member QR' ),
			'waiter'       => array( 'Waiter', 'c1904_waiter', 'cafe', 'Takes and serves orders' ),
			'barista'      => array( 'Barista', 'c1904_barista', 'cafe', 'Drinks station' ),
			'chef'         => array( 'Chef', 'c1904_linechef', 'cafe', 'Kitchen station' ),
			'assistant'    => array( 'Assistant Chef', 'c1904_assistant', 'cafe', 'Kitchen station' ),
			'head_chef'    => array( 'Head Chef', 'c1904_chef', 'cafe', 'Runs the kitchen' ),
			'cafe_admin'   => array( 'Cafe Admin', 'c1904_admin', 'cafe', 'Counter and expenses' ),
			'cafe_manager' => array( 'Cafe Manager', 'c1904_manager', 'cafe', 'Counter, menu, sales, team' ),
		),
		'Car wash' => array(
			'wash_clerk'   => array( 'Car Wash Clerk', 'c1904_clerk', 'carwash', 'Logs washes' ),
			'wash_cashier' => array( 'Car Wash Cashier', 'c1904_cashier', 'carwash', 'Washes, payments, cashflow' ),
			'wash_admin'   => array( 'Car Wash Admin', 'c1904_admin', 'carwash', 'Washes and expenses' ),
			'wash_manager' => array( 'Car Wash Manager', 'c1904_manager', 'carwash', 'Washes, stats, team' ),
		),
		'Office'   => array(
			'manager'     => array( 'Manager, both sides', 'c1904_manager', 'both', 'Cafe and car wash' ),
			'accountant'  => array( 'Accountant', 'c1904_accountant', 'both', 'Finance desk' ),
			'cfo'         => array( 'CFO', 'c1904_cfo', 'both', 'Finance and audit' ),
			'procurement' => array( 'Procurement Officer', 'c1904_procurement', 'both', 'Buying' ),
			'control'     => array( 'Internal Control', 'c1904_control', 'both', 'Checks purchases' ),
			'hr'          => array( 'HR', 'c1904_hr', 'both', 'People and requests' ),
			'ceo'         => array( 'CEO', 'c1904_ceo', 'both', 'Overview and approvals' ),
		),
	);
}

function c1904_wa_role( $key ) {
	foreach ( c1904_wa_roles() as $group ) {
		if ( isset( $group[ $key ] ) ) {
			return $group[ $key ];
		}
	}
	return null;
}

/** The role being worked as in this request: [ key, name, role slug, side ], or null. */
function c1904_wa_now() {
	return $GLOBALS['c1904_wa'] ?? null;
}

/** Saves (or clears) the role on this browser's log-in session. */
function c1904_wa_save( $uid, $key ) {
	$token = wp_get_session_token();
	$store = WP_Session_Tokens::get_instance( $uid );
	$s     = $token ? $store->get( $token ) : null;
	if ( ! $s ) {
		return false;
	}
	if ( $key ) {
		$s['c1904_wa'] = array( 'role' => $key, 'until' => time() + C1904_WA_HOURS * HOUR_IN_SECONDS );
	} else {
		unset( $s['c1904_wa'] );
	}
	$store->update( $token, $s );
	return true;
}

/** Makes this request see the signed-in super admin as someone with $role on $side. Their account is not written to. */
function c1904_wa_apply( WP_User $u, array $role ) {
	global $wpdb;
	$uid    = (int) $u->ID;
	$cap    = $wpdb->get_blog_prefix( 3 ) . 'capabilities';
	$level  = $wpdb->get_blog_prefix( 3 ) . 'user_level';
	$meta   = array( $cap => array( $role[1] => true ), $level => 0, 'c1904_unit' => $role[2] );
	$admins = get_super_admins();
	$rest   = array_values( array_diff( $admins, array( $u->user_login ) ) );

	add_filter( 'pre_site_option_site_admins', static fn() => $rest );
	add_filter( 'pre_update_site_option_site_admins', static fn() => $admins ); // The real list can never be changed from here.
	add_filter( 'pre_option_fv_job_' . $uid, static fn() => 'none' );            // Finance access comes from the role alone.
	add_filter(
		'get_user_metadata',
		static function ( $value, $object, $key, $single ) use ( $uid, $meta ) {
			static $inside = false;
			if ( (int) $object !== $uid || $inside ) {
				return $value;
			}
			if ( '' === (string) $key ) {
				$inside = true;
				$all    = (array) get_user_meta( $uid );
				$inside = false;
				foreach ( $meta as $k => $v ) {
					$all[ $k ] = array( maybe_serialize( $v ) );
				}
				return $all;
			}
			return array_key_exists( $key, $meta ) ? array( $meta[ $key ] ) : $value;
		},
		100,
		4
	);
	foreach ( array( 'add', 'update', 'delete' ) as $op ) {
		add_filter( $op . '_user_metadata', static fn( $go, $object, $key ) => (int) $object === $uid && isset( $meta[ $key ] ) ? false : $go, 100, 3 );
	}
	$u->for_site( 3 ); // Read the role again, now that it answers as the chosen one.
}

function c1904_wa_log( $what, $role ) {
	if ( function_exists( 'c1904_fin_audit' ) ) {
		c1904_fin_audit( 'ACCESS', $what . ' ' . $role[0] );
	}
}

add_action(
	'init',
	static function () {
		if ( 3 !== get_current_blog_id() || ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! is_user_logged_in() || ( is_admin() && ! wp_doing_ajax() ) || isset( $_GET['pv19'] ) || isset( $_GET['viewas'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$u = wp_get_current_user();
		if ( ! is_super_admin( $u->ID ) ) {
			return;
		}
		$GLOBALS['c1904_wa_can'] = true;
		$token = wp_get_session_token();
		$s     = $token ? WP_Session_Tokens::get_instance( $u->ID )->get( $token ) : null;
		$now   = is_array( $s ) && ! empty( $s['c1904_wa'] ) && $s['c1904_wa']['until'] > time() ? $s['c1904_wa']['role'] : '';
		$role  = $now ? c1904_wa_role( $now ) : null;

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['c1904_work_as'] ) ) {
			nocache_headers();
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904_work_as' ) ) {
				c1904_redirect_with( home_url( '/' ), 'That page was open for a long time. Please try again.', true );
			}
			$key = sanitize_key( $_POST['c1904_work_as'] );
			$new = c1904_wa_role( $key );
			if ( 'exit' === $key || ( $new && get_role( $new[1] ) ) ) {
				c1904_wa_save( $u->ID, $new ? $key : '' );
				if ( $new || $role ) {
					c1904_wa_log( $new ? 'Started working as' : 'Stopped working as', $new ? $new : $role );
				}
			}
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		if ( ! $role || ! get_role( $role[1] ) ) {
			return;
		}
		c1904_wa_apply( $u, $role );
		$GLOBALS['c1904_wa'] = array( $now, $role[0], $role[1], $role[2] );
		if ( ! c1904_wa_skip() ) {
			ob_start( 'c1904_wa_dress' ); // From here on: the kitchen and waiter screens print and stop before the theme starts.
		}
	},
	-9990 // After "View as" (-9999), before anything reads the role.
);

/* ---------- The button, the picker and the bar ---------- */

function c1904_wa_form( $inner, $class = '' ) {
	return '<form method="post" action="' . esc_url( home_url( '/' ) ) . '" class="' . esc_attr( $class ) . '"><input type="hidden" name="_c1904" value="' . esc_attr( wp_create_nonce( 'c1904_work_as' ) ) . '">' . $inner . '</form>';
}

function c1904_wa_picker() {
	$now = c1904_wa_now();
	$h   = '';
	foreach ( c1904_wa_roles() as $group => $roles ) {
		$h .= '<h3>' . esc_html( $group ) . '</h3><div class="wa-grid">';
		foreach ( $roles as $k => $r ) {
			if ( get_role( $r[1] ) ) {
				$h .= '<button name="c1904_work_as" value="' . esc_attr( $k ) . '"' . ( $now && $k === $now[0] ? ' class="is-on" aria-current="true"' : '' ) . '><b>' . esc_html( $r[0] ) . '</b><small>' . esc_html( $r[3] ) . '</small></button>';
			}
		}
		$h .= '</div>';
	}
	return '<dialog class="wa" id="wa1904" aria-labelledby="wa1904t"><div class="wa-head"><div><h2 id="wa1904t">Work as</h2><p>You get the same screens and buttons as that role. Sales and records are real, and they carry your name.</p></div><button type="button" class="wa-x" aria-label="Close" onclick="this.closest(\'dialog\').close()">✕</button></div>' . c1904_wa_form( $h ) . '</dialog>';
}

function c1904_wa_bar() {
	$now = c1904_wa_now();
	$me  = wp_get_current_user();
	return '<div class="wa-bar" role="status"><span><i aria-hidden="true"></i>Working as <b>' . esc_html( $now[1] ) . '</b><small>' . esc_html( 'Everything you do is saved under ' . $me->display_name ) . '</small></span><button type="button" onclick="document.getElementById(\'wa1904\').showModal()">Switch</button>' . c1904_wa_form( '<button name="c1904_work_as" value="exit">Exit</button>' ) . '</div>';
}

/** Adds the bar (or the button) to a finished page. Some station screens leave out the body tags, so those are not relied on. */
function c1904_wa_dress( $h ) {
	if ( ! preg_match( '~^\s*<!doctype html~i', $h ) || str_contains( $h, 'id="wa1904"' ) ) {
		return $h;
	}
	$css = '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/work-as.css?ver=' . c1904_asset_ver( 'assets/work-as.css' ) ) . '">';
	if ( c1904_wa_now() ) {
		$tag = preg_match( '~<body\b~i', $h ) ? '~<body\b[^>]*>~i' : '~(?=<(?:header|nav|main|section|div)\b)~i';
		$new = $css . c1904_wa_bar();
	} elseif ( str_contains( $h, '<main' ) && str_contains( $h, '<nav' ) ) {
		$tag = '~<main\b[^>]*>~i';
		$new = $css . '<button type="button" class="wa-open" onclick="document.getElementById(\'wa1904\').showModal()">Work as a role</button>';
	} else {
		return $h;
	}
	$h  = preg_replace_callback( $tag, static fn( $m ) => $m[0] . $new, $h, 1 );
	$at = strripos( $h, '</body>' );
	return false === $at ? $h . c1904_wa_picker() : substr( $h, 0, $at ) . c1904_wa_picker() . substr( $h, $at );
}

function c1904_wa_skip() {
	return isset( $_GET['c1904_file'] ) || isset( $_GET['cafe_display'] ) || wp_doing_ajax() || str_starts_with( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/wp-json/' ); // phpcs:ignore WordPress.Security.NonceVerification
}

add_action(
	'template_redirect',
	static function () {
		if ( ! empty( $GLOBALS['c1904_wa_can'] ) && ! c1904_wa_now() && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && ! c1904_wa_skip() ) {
			ob_start( 'c1904_wa_dress' );
		}
	},
	-10000 // Outside the "View as" link, so the two sit side by side.
);

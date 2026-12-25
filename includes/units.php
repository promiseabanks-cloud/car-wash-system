<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Business units (0.15.0): every staff member works at the Car Wash, the Cafe, or both.
 *
 * - Clerks are Car Wash or Cafe. Their app opens straight on their own side.
 * - Managers can be Car Wash, Cafe or Both. CEO and super admins always see Both.
 * - Anyone with more than one side lands on "Dashboards" after log-in and picks: Car Wash, Cafe, or Combined.
 * - Staff made before this version have no setting: clerks stay on Car Wash, managers get Both.
 */

function c1904_unit_labels() {
	return array( 'carwash' => 'Car Wash', 'cafe' => 'Cafe', 'both' => 'Both' );
}

/** The saved or default unit of a user: carwash, cafe or both. */
function c1904_unit_of( $uid ) {
	$uid = (int) $uid;
	if ( is_super_admin( $uid ) || user_can( $uid, 'c1904_ceo' ) ) {
		return 'both';
	}
	$v = (string) get_user_meta( $uid, 'c1904_unit', true );
	if ( in_array( $v, array( 'carwash', 'cafe', 'both' ), true ) ) {
		// Clerks can be on one side only.
		return ( 'both' === $v && ! user_can( $uid, 'c1904_manage' ) ) ? 'carwash' : $v;
	}
	return user_can( $uid, 'c1904_manage' ) ? 'both' : 'carwash';
}

/** Sides the signed-in user can open: array of 'carwash' and/or 'cafe'. */
function c1904_my_units() {
	$u = c1904_unit_of( get_current_user_id() );
	return 'both' === $u ? array( 'carwash', 'cafe' ) : array( $u );
}

function c1904_in_unit( $unit ) {
	return in_array( $unit, c1904_my_units(), true );
}

/** True when the user can see more than one side, so they get the dashboard picker. */
function c1904_multi_unit() {
	return count( c1904_my_units() ) > 1;
}

/** Where a person starts: the picker for people on both sides, else their own side. */
function c1904_home_screen() {
	if ( function_exists( 'c1904_hr_only' ) && c1904_hr_only() ) {
		return 'hr_home';
	}
	if ( function_exists( 'c1904_finance_only' ) && c1904_finance_only() ) {
		return 'fin_today';
	}
	if ( c1904_multi_unit() ) {
		return 'hub';
	}
	if ( c1904_in_unit( 'cafe' ) ) {
		return current_user_can( 'c1904_manage' ) ? 'cafe_dash' : 'cafe';
	}
	return 'log';
}

/** Screens a Cafe-only person may open besides the cafe ones. */
function c1904_cafe_only_extra() {
	return array( 'profile' );
}

/** Saves a unit for a staff member. Returns a message or WP_Error. */
function c1904_set_unit( $uid, $unit, $by ) {
	$uid  = (int) $uid;
	$user = get_userdata( $uid );
	if ( ! $user || ! in_array( $unit, array( 'carwash', 'cafe', 'both' ), true ) ) {
		return new WP_Error( 'c1904_unit', 'Pick Car Wash, Cafe or Both.' );
	}
	if ( ! current_user_can( 'c1904_manage' ) || ! is_user_member_of_blog( $uid, get_current_blog_id() ) || is_super_admin( $uid ) ) {
		return new WP_Error( 'c1904_unit', 'You cannot change that person.' );
	}
	$senior = user_can( $uid, 'c1904_manage' );
	if ( user_can( $uid, 'c1904_ceo' ) ) {
		return new WP_Error( 'c1904_unit', 'The CEO always sees both sides.' );
	}
	if ( $senior && ! current_user_can( 'c1904_ceo' ) ) {
		return new WP_Error( 'c1904_unit', 'Only the CEO can change a manager.' );
	}
	if ( 'both' === $unit && ! $senior ) {
		return new WP_Error( 'c1904_unit', 'Clerks work at one side. Make them a manager first to give them both.' );
	}
	update_user_meta( $uid, 'c1904_unit', $unit );
	return $user->display_name . ' now works at ' . c1904_unit_labels()[ $unit ] . '.';
}

/** Small chip row to hop between dashboards. $current is carwash, cafe, combined or hub. */
function c1904_unit_switcher( $current ) {
	if ( function_exists( 'c1904_cal_switcher' ) ) {
		return c1904_cal_switcher( $current ); // Adds the Calendar chip (money-calendar.php).
	}
	if ( ! c1904_multi_unit() ) {
		return '';
	}
	$items = array(
		'dashboard' => array( 'Car Wash', 'carwash' ),
		'cafe_dash' => array( 'Cafe', 'cafe' ),
		'combined'  => array( 'Combined', 'combined' ),
	);
	$h = '<div class="ui-hscroll ui-unitswitch" role="navigation" aria-label="Dashboards">';
	foreach ( $items as $tab => $i ) {
		$h .= '<a class="ui-chip' . ( $i[1] === $current ? ' is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( $tab ) ) . '">' . esc_html( $i[0] ) . '</a>';
	}
	return $h . '</div>';
}

/* ---------- Figures ---------- */

/** Cafe takings per day for a date range: [ 'Y-m-d' => [orders, amount] ]. */
function c1904_cafe_daily( $from, $to ) {
	$out = array();
	foreach ( c1904_cafe_orders_between( $from, $to ) as $o ) {
		if ( 'OK' !== $o->status ) {
			continue;
		}
		$d         = substr( (string) $o->created_at, 0, 10 );
		$out[ $d ] = array( ( $out[ $d ][0] ?? 0 ) + 1, ( $out[ $d ][1] ?? 0 ) + (int) $o->amount );
	}
	return $out;
}

/** Figures for today, this week and this month for one side. Returns [ 'today' => [n, ₦], 'yday', 'week', 'lweek', 'month', 'days' (last 7) ]. */
function c1904_unit_figures( $unit ) {
	$today = c1904_today();
	$yday  = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
	$wk0   = gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $today ) ) );
	$lwk0  = gmdate( 'Y-m-d', strtotime( $wk0 . ' -7 days' ) );
	$m0    = substr( $today, 0, 7 ) . '-01';
	$from  = min( $lwk0, $m0 );
	$days  = 'cafe' === $unit ? c1904_cafe_daily( $from, $today ) : c1904_daily_totals();
	$sum   = 'c1904_sum_days';
	$f     = array(
		'today' => $days[ $today ] ?? array( 0, 0 ),
		'yday'  => $days[ $yday ] ?? array( 0, 0 ),
		'week'  => $sum( $days, $wk0, $today ),
		'lweek' => $sum( $days, $lwk0, gmdate( 'Y-m-d', strtotime( $today . ' -7 days' ) ) ),
		'month' => $sum( $days, $m0, $today ),
		'last7' => array(),
	);
	for ( $i = 6; $i >= 0; $i-- ) {
		$d                = gmdate( 'Y-m-d', strtotime( $today . ' -' . $i . ' days' ) );
		$f['last7'][ $d ] = $days[ $d ] ?? array( 0, 0 );
	}
	return $f;
}

/* ---------- Screens ---------- */

/** Soft-tint stat tile in the app's flat style (.ui-stat): label, big number, small line. */
function c1904_stat_tile( $label, $amount, $small = '', $extra = '' ) {
	return '<div class="ui-stat"><span>' . esc_html( $label ) . '</span><b data-count="' . (int) $amount . '">' . esc_html( c1904_naira( $amount ) ) . '</b>' . ( $small ? '<small>' . esc_html( $small ) . '</small>' : '' ) . $extra . '</div>'; // phpcs:ignore
}

/** After log-in for people on both sides: the same greeting as everywhere, then three tiles to pick from. */
function c1904_staff_screen_hub() {
	$me = wp_get_current_user();
	$cw = c1904_unit_figures( 'carwash' );
	$cf = c1904_unit_figures( 'cafe' );
	c1904_hello( $me, c1904_role_label( $me ) );
	$all = $cw['today'][1] + $cf['today'][1];
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Dashboards</h3></div><div class="ui-units">';
	$tiles = array(
		array( 'carwash', 'dashboard', 'car', 'Car Wash', $cw['today'][1], $cw['today'][0] . ' ' . ( 1 === $cw['today'][0] ? 'car' : 'cars' ) . ' today' ),
		array( 'cafe', 'cafe_dash', 'cup', 'Cafe', $cf['today'][1], $cf['today'][0] . ' ' . ( 1 === $cf['today'][0] ? 'order' : 'orders' ) . ' today' ),
		array( 'both', 'combined', 'chart', 'Combined', $all, 'Both together today' ),
	);
	foreach ( $tiles as $t ) {
		echo '<a class="ui-unit ui-unit--' . esc_attr( $t[0] ) . '" href="' . esc_url( c1904_staff_link( $t[1] ) ) . '"><span class="ui-unit__ic">' . c1904_icon( $t[2] ) . '</span><span class="ui-unit__txt"><small>' . esc_html( $t[3] ) . '</small><b data-count="' . (int) $t[4] . '">' . esc_html( c1904_naira( $t[4] ) ) . '</b><em>' . esc_html( $t[5] ) . '</em></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	echo '</div></section>';
}

/** Both sides together, with the same tiles, bars and column chart as the Stats screens. */
function c1904_staff_screen_combined() {
	if ( function_exists( 'c1904_cal_route' ) && c1904_cal_route( 'both' ) ) {
		return;
	}
	$cw = c1904_unit_figures( 'carwash' );
	$cf = c1904_unit_figures( 'cafe' );
	echo c1904_unit_switcher( 'combined' ); // phpcs:ignore
	$n = fn( $k ) => $cw[ $k ][0] + $cf[ $k ][0];
	$m = fn( $k ) => $cw[ $k ][1] + $cf[ $k ][1];
	$s = fn( $c ) => $c . ' ' . ( 1 === $c ? 'sale' : 'sales' );
	echo '<div class="ui-stats"><div class="ui-stat ui-stat--hero"><span>Both together today</span><b data-count="' . (int) $m( 'today' ) . '">' . esc_html( c1904_naira( $m( 'today' ) ) ) . '</b><small>' . esc_html( $s( $n( 'today' ) ) ) . '</small></div>'; // phpcs:ignore
	echo c1904_stat_tile( 'Yesterday', $m( 'yday' ), $s( $n( 'yday' ) ) ); // phpcs:ignore
	echo c1904_stat_tile( 'This week', $m( 'week' ), $s( $n( 'week' ) ), c1904_delta( $m( 'week' ), $m( 'lweek' ), 'last week' ) ); // phpcs:ignore
	echo c1904_stat_tile( 'This month', $m( 'month' ), $s( $n( 'month' ) ) ); // phpcs:ignore
	echo '</div>';

	$tot = max( 1, $m( 'month' ) );
	$cwp = (int) round( $cw['month'][1] / $tot * 100 );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>This month, side by side</h3></div><div class="ui-card ui-bars">';
	foreach ( array( array( 'Car Wash', $cw['month'], $cwp ), array( 'Cafe', $cf['month'], 100 - $cwp ) ) as $b ) {
		echo '<div class="ui-bar"><span>' . esc_html( $b[0] ) . ' <small>' . esc_html( $s( $b[1][0] ) ) . ' · ' . (int) $b[2] . '%</small></span><b>' . esc_html( c1904_naira( $b[1][1] ) ) . '</b><i style="width:' . esc_attr( max( 3, $b[2] ) ) . '%"></i></div>'; // phpcs:ignore
	}
	echo '</div></section>';

	$cols = array();
	foreach ( $cw['last7'] as $d => $t ) {
		$cols[] = array( mysql2date( 'D', $d . ' 12:00:00' ), $t[1] + $cf['last7'][ $d ][1], mysql2date( 'D j M', $d . ' 12:00:00' ) . ' · Car wash ' . c1904_naira( $t[1] ) . ' · Cafe ' . c1904_naira( $cf['last7'][ $d ][1] ) );
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Last 7 days</h3></div><div class="ui-card">' . c1904_column_chart( $cols ) . '</div></section>'; // phpcs:ignore
	echo '<p class="ui-fine">Takings are what customers paid at each side. Car wash expenses and washer pay are on the Car Wash dashboard.</p>';
}

/** Cafe dashboard: takings, last 7 days, selling today. Managers, CEO, super admin. */
function c1904_staff_screen_cafe_dash() {
	if ( function_exists( 'c1904_cal_route' ) && c1904_cal_route( 'cafe' ) ) {
		return;
	}
	$f   = c1904_unit_figures( 'cafe' );
	$ord = fn( $c ) => $c . ' ' . ( 1 === $c ? 'order' : 'orders' );
	echo c1904_unit_switcher( 'cafe' ); // phpcs:ignore
	echo '<div class="ui-stats"><div class="ui-stat ui-stat--hero"><span>Today</span><b data-count="' . (int) $f['today'][1] . '">' . esc_html( c1904_naira( $f['today'][1] ) ) . '</b><small>' . esc_html( $ord( $f['today'][0] ) ) . '</small></div>'; // phpcs:ignore
	echo c1904_stat_tile( 'Yesterday', $f['yday'][1], $ord( $f['yday'][0] ) ); // phpcs:ignore
	echo c1904_stat_tile( 'This week', $f['week'][1], $ord( $f['week'][0] ), c1904_delta( $f['week'][1], $f['lweek'][1], 'last week' ) ); // phpcs:ignore
	echo c1904_stat_tile( 'This month', $f['month'][1], $ord( $f['month'][0] ) ); // phpcs:ignore
	echo '</div>';
	c1904_cafe_glance(); // Menu counters and shortcuts (cafe-admin.php).

	$cols = array();
	foreach ( $f['last7'] as $d => $t ) {
		$cols[] = array( mysql2date( 'D', $d . ' 12:00:00' ), $t[1], mysql2date( 'D j M', $d . ' 12:00:00' ) . ' · ' . c1904_naira( $t[1] ) . ' · ' . $ord( $t[0] ) );
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Last 7 days</h3></div><div class="ui-card">' . c1904_column_chart( $cols ) . '</div></section>'; // phpcs:ignore

	$t = c1904_cafe_totals( c1904_cafe_orders_between( c1904_today(), c1904_today() ) );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Selling today</h3></div>';
	if ( $t['by_item'] ) {
		$max = max( array_column( $t['by_item'], 1 ) );
		echo '<div class="ui-card ui-bars">';
		foreach ( array_slice( $t['by_item'], 0, 6, true ) as $name => $v ) {
			echo '<div class="ui-bar"><span>' . esc_html( $name ) . ' <small>× ' . (int) $v[0] . '</small></span><b>' . esc_html( c1904_naira( $v[1] ) ) . '</b><i style="width:' . esc_attr( max( 3, round( $v[1] / max( 1, $max ) * 100 ) ) ) . '%"></i></div>'; // phpcs:ignore
		}
		echo '</div>';
	} else {
		echo c1904_empty( 'cup', 'No cafe sales yet today', 'Sales rung up at the counter show here.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_staff_link( 'cafe' ) ) . '">Open the counter</a>' ); // phpcs:ignore
	}
	echo '</section>';
}

/** True for a Cashier who has no manager or finance powers. */
function c1904_is_cashier_only() {
	return is_user_logged_in() && current_user_can( 'c1904_cashier' ) && ! current_user_can( 'c1904_finance' ) && ! current_user_can( 'c1904_manage' ) && ! is_super_admin();
}

/** Keeps each person on their own side: returns the screen they may open (or their home screen). */
function c1904_unit_gate( $screen ) {
	if ( 0 === strpos( $screen, 'hr_' ) ) {
		return current_user_can( 'c1904_hr_review' ) ? $screen : c1904_home_screen();
	}
	if ( c1904_hr_only() ) {
		return in_array( $screen, array( 'more', 'profile', 'report', 'expenses', 'expense', 'exp_items', 'exp_day' ), true ) ? $screen : 'hr_home';
	}
	if ( current_user_can( 'c1904_cashier' ) && ! current_user_can( 'c1904_finance' ) && ! current_user_can( 'c1904_manage' ) ) {
		// Cashier: car wash cashflow (view only). Every other finance screen goes back to the log.
		if ( 0 === strpos( $screen, 'fin_' ) ) {
			return 'fin_today' === $screen ? $screen : c1904_home_screen();
		}
	}
	if ( 0 === strpos( $screen, 'fin_' ) ) {
		// Finance screens: Accountant, CFO, CEO and super admins. The audit trail is for the CFO and CEO only.
		if ( ! current_user_can( 'c1904_finance' ) || ( 'fin_audit' === $screen && ! current_user_can( 'c1904_cfo' ) ) ) {
			return c1904_home_screen();
		}
		return $screen;
	}
	if ( c1904_finance_only() ) {
		$ok = array( 'more', 'profile', 'report' );
		if ( current_user_can( 'c1904_expense_view' ) ) {
			$ok[] = 'expenses';
		}
		return in_array( $screen, $ok, true ) ? $screen : 'fin_today';
	}
	$is_cafe = 0 === strpos( $screen, 'cafe' );
	if ( in_array( $screen, array( 'hub', 'combined' ), true ) ) {
		return c1904_multi_unit() ? $screen : c1904_home_screen();
	}
	if ( $is_cafe ) {
		return c1904_in_unit( 'cafe' ) ? $screen : c1904_home_screen();
	}
	if ( ! c1904_in_unit( 'carwash' ) && ! in_array( $screen, c1904_cafe_only_extra(), true ) ) {
		return c1904_home_screen();
	}
	return $screen;
}

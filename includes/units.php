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

/** After log-in for people on both sides: pick a dashboard. */
function c1904_staff_screen_hub() {
	$me    = wp_get_current_user();
	$cw    = c1904_unit_figures( 'carwash' );
	$cf    = c1904_unit_figures( 'cafe' );
	$total = $cw['today'][1] + $cf['today'][1];
	echo '<p class="ui-date">' . esc_html( current_time( 'l j F' ) ) . '</p>';
	echo '<div class="ui-kpis"><div class="ui-kpi ui-kpi--hero"><span>Both together today</span><b>' . esc_html( c1904_naira( $total ) ) . '</b><small>' . (int) ( $cw['today'][0] + $cf['today'][0] ) . ' sales in all</small></div></div>'; // phpcs:ignore
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Choose a dashboard</h3></div><nav class="ui-menu ui-hub">';
	$cards = array(
		array( 'dashboard', 'car', 'Car Wash', $cw['today'][0] . ' ' . ( 1 === $cw['today'][0] ? 'car' : 'cars' ) . ' · ' . c1904_naira( $cw['today'][1] ) . ' today' ),
		array( 'cafe_dash', 'cup', 'Cafe', $cf['today'][0] . ' ' . ( 1 === $cf['today'][0] ? 'order' : 'orders' ) . ' · ' . c1904_naira( $cf['today'][1] ) . ' today' ),
		array( 'combined', 'chart', 'Combined', 'How both are doing together' ),
	);
	foreach ( $cards as $c ) {
		echo '<a class="ui-hub__card" href="' . esc_url( c1904_staff_link( $c[0] ) ) . '">' . c1904_icon( $c[1] ) . '<span><b>' . esc_html( $c[2] ) . '</b><small>' . esc_html( $c[3] ) . '</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	echo '</nav><p class="ui-fine">Want to log a wash or sell at the counter? Open a dashboard, then use its tabs.</p></section>';
	unset( $me );
}

/** Both sides side by side. */
function c1904_staff_screen_combined() {
	$cw  = c1904_unit_figures( 'carwash' );
	$cf  = c1904_unit_figures( 'cafe' );
	echo c1904_unit_switcher( 'combined' ); // phpcs:ignore
	echo '<p class="ui-date">' . esc_html( current_time( 'l j F' ) ) . '</p>';
	$rows = array(
		'today' => 'Today',
		'yday'  => 'Yesterday',
		'week'  => 'This week',
		'month' => 'This month',
	);
	echo '<div class="ui-kpis">';
	$first = true;
	foreach ( $rows as $k => $label ) {
		$all  = $cw[ $k ][1] + $cf[ $k ][1];
		$cnt  = $cw[ $k ][0] + $cf[ $k ][0];
		echo '<div class="ui-kpi' . ( $first ? ' ui-kpi--hero' : '' ) . '"><span>' . esc_html( $label ) . '</span><b>' . esc_html( c1904_naira( $all ) ) . '</b><small>' . (int) $cnt . ' sales</small>'; // phpcs:ignore
		if ( 'week' === $k ) {
			echo c1904_delta( $all, $cw['lweek'][1] + $cf['lweek'][1], 'last week' ); // phpcs:ignore
		}
		echo '</div>';
		$first = false;
	}
	echo '</div>';

	// Who earned what, this month.
	$m_all = max( 1, $cw['month'][1] + $cf['month'][1] );
	$cwp   = round( $cw['month'][1] / $m_all * 100 );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>This month, side by side</h3></div><div class="ui-card ui-bars">';
	foreach ( array( array( 'Car Wash', $cw['month'], $cwp ), array( 'Cafe', $cf['month'], 100 - $cwp ) ) as $b ) {
		echo '<div class="ui-bar"><span>' . esc_html( $b[0] ) . ' <small>' . (int) $b[1][0] . ' sales · ' . (int) $b[2] . '%</small></span><b>' . esc_html( c1904_naira( $b[1][1] ) ) . '</b><i style="width:' . esc_attr( max( 3, (int) $b[2] ) ) . '%"></i></div>'; // phpcs:ignore
	}
	echo '</div></section>';

	// Seven days of takings, both sides added.
	$cols = array();
	foreach ( $cw['last7'] as $d => $t ) {
		$sum    = $t[1] + $cf['last7'][ $d ][1];
		$cols[] = array( mysql2date( 'D', $d . ' 12:00:00' ), $sum, mysql2date( 'D j M', $d . ' 12:00:00' ) . ' · Car wash ' . c1904_naira( $t[1] ) . ' · Cafe ' . c1904_naira( $cf['last7'][ $d ][1] ) );
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Last 7 days, both together</h3></div><div class="ui-card">' . c1904_column_chart( $cols ) . '</div></section>'; // phpcs:ignore
	echo '<p class="ui-fine">Takings are what customers paid at each side. Car wash expenses and washer pay are on the Car Wash dashboard.</p>';
}

/** Cafe dashboard: takings, last 7 days, best sellers today. Managers, CEO, super admin. */
function c1904_staff_screen_cafe_dash() {
	$f = c1904_unit_figures( 'cafe' );
	echo c1904_unit_switcher( 'cafe' ); // phpcs:ignore
	echo '<p class="ui-date">' . esc_html( current_time( 'l j F' ) ) . '</p>';
	$ord = fn( $n ) => $n . ' ' . ( 1 === $n ? 'order' : 'orders' );
	echo '<div class="ui-kpis">';
	echo '<div class="ui-kpi ui-kpi--hero"><span>Today</span><b>' . esc_html( c1904_naira( $f['today'][1] ) ) . '</b><small>' . esc_html( $ord( $f['today'][0] ) ) . '</small>' . c1904_delta( $f['today'][1], $f['yday'][1], 'yesterday' ) . '</div>'; // phpcs:ignore
	echo '<div class="ui-kpi"><span>Yesterday</span><b>' . esc_html( c1904_naira( $f['yday'][1] ) ) . '</b><small>' . esc_html( $ord( $f['yday'][0] ) ) . '</small></div>'; // phpcs:ignore
	echo '<div class="ui-kpi"><span>This week</span><b>' . esc_html( c1904_naira( $f['week'][1] ) ) . '</b><small>' . esc_html( $ord( $f['week'][0] ) ) . '</small>' . c1904_delta( $f['week'][1], $f['lweek'][1], 'last week' ) . '</div>'; // phpcs:ignore
	echo '<div class="ui-kpi"><span>This month</span><b>' . esc_html( c1904_naira( $f['month'][1] ) ) . '</b><small>' . esc_html( $ord( $f['month'][0] ) ) . '</small></div>'; // phpcs:ignore
	echo '</div>';

	$cols = array();
	foreach ( $f['last7'] as $d => $t ) {
		$cols[] = array( mysql2date( 'D', $d . ' 12:00:00' ), $t[1], mysql2date( 'D j M', $d . ' 12:00:00' ) . ' · ' . c1904_naira( $t[1] ) . ' · ' . $ord( $t[0] ) );
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Last 7 days</h3></div><div class="ui-card">' . c1904_column_chart( $cols ) . '</div></section>'; // phpcs:ignore

	$t = c1904_cafe_totals( c1904_cafe_orders_between( c1904_today(), c1904_today() ) );
	if ( $t['by_item'] ) {
		$max = max( array_column( $t['by_item'], 1 ) );
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Selling today</h3></div><div class="ui-card ui-bars">';
		foreach ( array_slice( $t['by_item'], 0, 6, true ) as $name => $v ) {
			echo '<div class="ui-bar"><span>' . esc_html( $name ) . ' <small>× ' . (int) $v[0] . '</small></span><b>' . esc_html( c1904_naira( $v[1] ) ) . '</b><i style="width:' . esc_attr( max( 3, round( $v[1] / max( 1, $max ) * 100 ) ) ) . '%"></i></div>'; // phpcs:ignore
		}
		echo '</div></section>';
	} else {
		echo c1904_empty( 'cup', 'No cafe sales yet today', 'Sales rung up at the counter show here.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_staff_link( 'cafe' ) ) . '">Open the counter</a>' ); // phpcs:ignore
	}
}

/** Keeps each person on their own side: returns the screen they may open (or their home screen). */
function c1904_unit_gate( $screen ) {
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

<?php
/**
 * Overview: the first screen for the people who look after the whole business
 * (super admin, CEO, and managers on both sides). Car Wash and Cafe get equal space.
 *
 * Also here:
 * - the "day line", the small hour-by-hour picture at the foot of the staff sidebar
 *   (cars above the line, cafe orders below it, a sun on the current time);
 * - who works on the floor and so gets "Log a wash" or the cafe counter.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Who gets which tools ---------- */

/** Super admin, site admin or CEO: they oversee both sides and do not log washes or ring up sales. */
function c1904_is_overseer() {
	return is_user_logged_in() && ( is_super_admin() || current_user_can( 'c1904_ceo' ) || in_array( 'administrator', (array) wp_get_current_user()->roles, true ) );
}

/** True when this person works on the floor of a side, so its logging screen is for them. */
function c1904_on_floor( $unit ) {
	return c1904_in_unit( $unit ) && ! c1904_is_overseer() && ! c1904_finance_only() && ! c1904_hr_only();
}

/** The two jobs an overseer still opens the wash form for: correcting a wash and adding a missed one. */
function c1904_log_repair() {
	return isset( $_GET['edit'] ) || ( isset( $_GET['missed'] ) && is_super_admin() ); // phpcs:ignore WordPress.Security.NonceVerification
}

/** Where a person goes instead of a screen that is not theirs to work on, or '' when it is fine. */
function c1904_floor_swap( $screen ) {
	if ( ! c1904_is_overseer() ) {
		return '';
	}
	if ( 'log' === $screen && ! c1904_log_repair() ) {
		return 'hub';
	}
	return 'cafe' === $screen ? 'cafe_dash' : '';
}

/** Old bookmarks and home-screen icons: send overseers from the log or the counter to the right screen. */
add_action(
	'template_redirect',
	function () {
		if ( ! c1904_is_staff_site() || ! is_user_logged_in() || ! c1904_is_staff() || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) ) {
			return;
		}
		$tab = sanitize_key( $_GET['tab'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		$to  = c1904_floor_swap( $tab );
		if ( 'combined' === $tab && 'hub' === c1904_unit_gate( $tab ) ) {
			$to = 'hub';
		}
		if ( $to && wp_safe_redirect( add_query_arg( 'tab', $to, remove_query_arg( 'booking' ) ) ) ) {
			exit;
		}
	},
	-300
);

/* ---------- Numbers ---------- */

/** The table a side's sales are kept in. */
function c1904_side_table( $unit ) {
	return c1904_table( 'cafe' === $unit ? 'cafe_orders' : 'washes' );
}

/** Sales per hour of one day: [ hour => [ count, naira ] ]. */
function c1904_hourly( $unit, $day ) {
	global $wpdb;
	$out = array();
	$sql = 'SELECT HOUR(created_at) h, COUNT(*) c, SUM(amount) s FROM ' . c1904_side_table( $unit ) . " WHERE status = 'OK' AND created_at >= %s AND created_at <= %s GROUP BY HOUR(created_at)";
	foreach ( $wpdb->get_results( $wpdb->prepare( $sql, $day . ' 00:00:00', $day . ' 23:59:59' ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
		$out[ (int) $r->h ] = array( (int) $r->c, (int) $r->s );
	}
	return $out;
}

/** Sales per day of one side: [ 'Y-m-d' => [ count, naira ] ]. */
function c1904_side_days( $unit, $from, $to ) {
	global $wpdb;
	$out = array();
	$sql = 'SELECT SUBSTR(created_at,1,10) d, COUNT(*) c, SUM(amount) s FROM ' . c1904_side_table( $unit ) . " WHERE status = 'OK' AND created_at >= %s AND created_at <= %s GROUP BY SUBSTR(created_at,1,10)";
	foreach ( $wpdb->get_results( $wpdb->prepare( $sql, $from . ' 00:00:00', $to . ' 23:59:59' ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
		$out[ $r->d ] = array( (int) $r->c, (int) $r->s );
	}
	return $out;
}

/** Taken on a side yesterday up to this time of day, so a morning is never compared with a full day. */
function c1904_taken_by_now( $unit, $day ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(amount) FROM ' . c1904_side_table( $unit ) . " WHERE status = 'OK' AND created_at >= %s AND created_at <= %s", $day . ' 00:00:00', $day . ' ' . current_time( 'H:i:s' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL
}

/** Taken on a side per payment method for one day. */
function c1904_paid_by( $unit, $day ) {
	global $wpdb;
	$out = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT payment_method m, SUM(amount) s FROM ' . c1904_side_table( $unit ) . " WHERE status = 'OK' AND created_at >= %s AND created_at <= %s GROUP BY payment_method", $day . ' 00:00:00', $day . ' 23:59:59' ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL
		$ch         = c1904_pay_channel( $r->m );
		$out[ $ch ] = ( $out[ $ch ] ?? 0 ) + (int) $r->s;
	}
	return $out;
}

function c1904_n( $n, $one, $many ) {
	return number_format( $n ) . ' ' . ( 1 === (int) $n ? $one : $many );
}

function c1904_hour_label( $h ) {
	return ( $h % 12 ? $h % 12 : 12 ) . ( $h < 12 ? ' am' : ' pm' );
}

/* ---------- The day line ---------- */

/** First and last hour to draw: the usual day, stretched when something was sold outside it. */
function c1904_day_span( array ...$sets ) {
	$hours = array( 7, 21 );
	foreach ( $sets as $s ) {
		$hours = array_merge( $hours, array_keys( $s ) );
	}
	return array( min( $hours ), max( $hours ) );
}

/**
 * Hour-by-hour bars on one line: Car Wash rises above it, the Cafe hangs below it, both on the same scale.
 *
 * @param array $cw   Hourly car wash figures, or null when this person does not see that side.
 * @param array $cf   Hourly cafe figures, or null.
 * @param int   $k    0 draws counts, 1 draws naira.
 * @param bool  $tips Add a hover note and hour labels (the big version).
 */
function c1904_day_line( $cw, $cf, $k = 0, $tips = false ) {
	list( $a, $b ) = c1904_day_span( (array) $cw, (array) $cf );
	$max           = 1;
	foreach ( array_merge( array_values( (array) $cw ), array_values( (array) $cf ) ) as $v ) {
		$max = max( $max, $v[ $k ] );
	}
	$sides = ( null !== $cw ? 'a' : '' ) . ( null !== $cf ? 'b' : '' );
	$h     = '<div class="ov-line' . ( $tips ? ' ov-line--big' : '' ) . ' ov-line--' . $sides . '" data-dayline data-from="' . (int) $a . '" data-to="' . (int) ( $b + 1 ) . '" style="--n:' . (int) ( $b - $a + 1 ) . '">';
	$now   = (int) current_time( 'G' );
	for ( $i = $a; $i <= $b; $i++ ) {
		$w   = $cw[ $i ] ?? array( 0, 0 );
		$c   = $cf[ $i ] ?? array( 0, 0 );
		$bar = fn( $v ) => $v[ $k ] > 0 ? max( 6, round( $v[ $k ] / $max * 100, 1 ) ) : 0;
		$tip = '';
		if ( $tips ) {
			$p = array( c1904_hour_label( $i ) );
			if ( null !== $cw ) {
				$p[] = 'Car Wash ' . c1904_naira( $w[1] ) . ' (' . c1904_n( $w[0], 'car', 'cars' ) . ')';
			}
			if ( null !== $cf ) {
				$p[] = 'Cafe ' . c1904_naira( $c[1] ) . ' (' . c1904_n( $c[0], 'order', 'orders' ) . ')';
			}
			$t   = implode( ' · ', $p );
			$tip = $i <= $now ? ' data-tip="' . esc_attr( $t ) . '" tabindex="0" aria-label="' . esc_attr( $t ) . '"' : '';
		}
		$h .= '<span class="ov-hr' . ( $i > $now ? ' is-next' : '' ) . '"' . $tip . '>';
		$h .= null !== $cw ? '<i class="ov-up"><b style="height:' . esc_attr( $bar( $w ) ) . '%"></b></i>' : '';
		$h .= null !== $cf ? '<i class="ov-dn"><b style="height:' . esc_attr( $bar( $c ) ) . '%"></b></i>' : '';
		$h .= $tips && 0 === ( $i - $a ) % 3 ? '<small>' . esc_html( c1904_hour_label( $i ) ) . '</small>' : '';
		$h .= '</span>';
	}
	$t   = (int) current_time( 'G' ) + (int) current_time( 'i' ) / 60;
	$pos = max( 0, min( 100, ( $t - $a ) / ( $b + 1 - $a ) * 100 ) );
	return $h . '<em class="ov-now" data-now style="left:' . esc_attr( round( $pos, 2 ) ) . '%"></em></div>';
}

/** Foot of the staff sidebar: date, time and today's rhythm. Counts only, never money. */
function c1904_side_day() {
	$fin = c1904_finance_only() || ( current_user_can( 'c1904_finance' ) && ! c1904_is_cashier_only() );
	$see = fn( $u ) => ! c1904_hr_only() && ( $fin || c1904_in_unit( $u ) );
	$cw  = $see( 'carwash' ) ? c1904_hourly( 'carwash', c1904_today() ) : null;
	$cf  = $see( 'cafe' ) ? c1904_hourly( 'cafe', c1904_today() ) : null;
	$n   = fn( $s ) => array_sum( array_column( (array) $s, 0 ) );
	echo '<div class="ov-side"><p class="ov-side__top"><span>' . esc_html( current_time( 'D j M' ) ) . '</span><b data-ov-clock>' . esc_html( current_time( 'H:i' ) ) . '</b></p>';
	if ( null !== $cw || null !== $cf ) {
		echo '<div aria-hidden="true">' . c1904_day_line( $cw, $cf ) . '</div><p class="ov-side__key">'; // phpcs:ignore
		echo null !== $cw ? '<span><i class="ov-key ov-key--cw"></i>' . esc_html( c1904_n( $n( $cw ), 'car', 'cars' ) ) . '</span>' : '';
		echo null !== $cf ? '<span><i class="ov-key ov-key--cf"></i>' . esc_html( c1904_n( $n( $cf ), 'order', 'orders' ) ) . '</span>' : '';
		echo '</p>';
	}
	echo '</div>';
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( c1904_is_shell_site() && c1904_is_staff_site() && is_user_logged_in() && c1904_is_staff() ) {
			wp_enqueue_style( 'c1904-overview', C1904_URL . 'assets/overview.css', array( 'c1904-app' ), c1904_asset_ver( 'assets/overview.css' ) );
			wp_enqueue_script( 'c1904-overview', C1904_URL . 'assets/overview.js', array( 'c1904-app' ), c1904_asset_ver( 'assets/overview.js' ), true );
			wp_localize_script( 'c1904-overview', 'C1904OV', array( 'offset' => (int) round( (float) get_option( 'gmt_offset' ) * 60 ) ) );
		}
	},
	102
);

/* ---------- Things waiting ---------- */

/** What is waiting for this person: [ icon, title, note, link ]. Only things they can open. */
function c1904_overview_waiting() {
	global $wpdb;
	$uid = get_current_user_id();
	$out = array();
	if ( function_exists( 'fh_who' ) && fh_who() ) {
		$role = fh_who();
		$rows = $wpdb->get_results( 'SELECT * FROM ' . c1904_table( 'rq' ) . " WHERE status NOT IN ('CLOSED','REJECTED')" ); // phpcs:ignore WordPress.DB.PreparedSQL
		$n    = count( array_filter( (array) $rows, fn( $r ) => fh_can( $r, fh_meta( $r ), $role, $uid ) ) );
		if ( $n ) {
			$out[] = array( 'wallet', c1904_n( $n, 'money request', 'money requests' ), 'Waiting for you', fh_url( 'home' ) );
		}
	}
	if ( current_user_can( 'c1904_ceo' ) ) {
		$n = (int) c1904_concern_counts( $uid )['NEW'];
		if ( $n ) {
			$out[] = array( 'flag', c1904_n( $n, 'staff report', 'staff reports' ), 'New and private', c1904_staff_link( 'concerns' ) );
		}
	}
	if ( current_user_can( 'c1904_hr_review' ) ) {
		$n = (int) ( c1904_hr_today_numbers()['pending'] ?? 0 );
		if ( $n ) {
			$out[] = array( 'clock', c1904_n( $n, 'clock-in selfie', 'clock-in selfies' ), 'To check', c1904_staff_link( 'hr_review' ) );
		}
	}
	$n = count( c1904_bookings_for_date( c1904_today() ) );
	if ( $n ) {
		$out[] = array( 'calendar', c1904_n( $n, 'car booked', 'cars booked' ), 'For today', c1904_staff_link( 'bookings' ) );
	}
	$n = c1904_co_queue();
	if ( $n ) {
		$out[] = array( 'cup', c1904_n( $n, 'online cafe order', 'online cafe orders' ), 'Being made now', c1904_staff_link( 'cafe_orders' ) );
	}
	if ( function_exists( 'c1904_low_items' ) && function_exists( 'ivc_can_see' ) && ivc_can_see() ) {
		$low = c1904_low_items();
		if ( $low ) {
			$names = array_column( $low, 'name' );
			$out[] = array( 'box', c1904_n( count( $low ), 'item running low', 'items running low' ), implode( ', ', array_slice( $names, 0, 3 ) ) . ( count( $names ) > 3 ? ' and more' : '' ), ivc_link( 'home' ) );
		}
	}
	return $out;
}

/* ---------- The screen ---------- */

/** Two-colour columns, Car Wash at the foot and Cafe on top, one per day. */
function c1904_overview_columns( array $cw, array $cf, $from, $count ) {
	$days = array();
	$max  = 1;
	for ( $i = 0; $i < $count; $i++ ) {
		$d          = gmdate( 'Y-m-d', strtotime( $from . ' +' . $i . ' days' ) );
		$days[ $d ] = array( $cw[ $d ][1] ?? 0, $cf[ $d ][1] ?? 0 );
		$max        = max( $max, array_sum( $days[ $d ] ) );
	}
	$top = c1904_nice_max( $max );
	$h   = '<div class="ov-cols" style="--n:' . (int) $count . '">';
	foreach ( array( 1, 0.5 ) as $g ) {
		$h .= '<span class="ov-cols__grid" style="bottom:' . ( $g * 100 ) . '%"><em>' . esc_html( c1904_short_naira( $top * $g ) ) . '</em></span>';
	}
	$i = 0;
	foreach ( $days as $d => $v ) {
		$t  = mysql2date( 'D j M', $d . ' 12:00:00' ) . ' · ' . c1904_naira( array_sum( $v ) ) . ' · Car Wash ' . c1904_naira( $v[0] ) . ' · Cafe ' . c1904_naira( $v[1] );
		$h .= '<div class="ov-col' . ( c1904_today() === $d ? ' is-now' : '' ) . '" data-tip="' . esc_attr( $t ) . '" tabindex="0" aria-label="' . esc_attr( $t ) . '">';
		$h .= '<i class="ov-key--cf" style="height:' . esc_attr( round( $v[1] / $top * 100, 2 ) ) . '%"></i><i class="ov-key--cw" style="height:' . esc_attr( round( $v[0] / $top * 100, 2 ) ) . '%"></i>';
		$h .= '<small' . ( 0 !== ( $count - 1 - $i ) % 2 ? ' class="is-alt"' : '' ) . '>' . esc_html( c1904_today() === $d ? 'Today' : mysql2date( 'D', $d . ' 12:00:00' ) ) . '</small></div>';
		$i++;
	}
	return $h . '</div>';
}

function c1904_overview_key() {
	return '<p class="ov-legend"><span><i class="ov-key ov-key--cw"></i>Car Wash</span><span><i class="ov-key ov-key--cf"></i>Cafe</span></p>';
}

/** First screen for people on both sides: how the whole business is doing, both sides equal. */
function c1904_staff_screen_hub() {
	$me    = wp_get_current_user();
	$today = c1904_today();
	$back  = fn( $n, $d = '' ) => gmdate( 'Y-m-d', strtotime( ( $d ? $d : $today ) . ' -' . $n . ' days' ) );
	$yday  = $back( 1 );
	$wk0   = gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $today ) ) );
	$m0    = substr( $today, 0, 7 ) . '-01';
	$from  = min( $back( 7, $wk0 ), $m0, $back( 13 ) );
	$sides = array(
		'carwash' => array( 'Car Wash', 'dashboard', 'car', 'car', 'cars' ),
		'cafe'    => array( 'Cafe', 'cafe_dash', 'cup', 'order', 'orders' ),
	);
	$days  = $hours = array();
	foreach ( $sides as $u => $x ) {
		$days[ $u ]  = c1904_side_days( $u, $from, $today );
		$hours[ $u ] = c1904_hourly( $u, $today );
	}
	$now   = fn( $u ) => $days[ $u ][ $today ] ?? array( 0, 0 );
	$total = $now( 'carwash' )[1] + $now( 'cafe' )[1];
	$ybn   = array( 'carwash' => c1904_taken_by_now( 'carwash', $yday ), 'cafe' => c1904_taken_by_now( 'cafe', $yday ) );

	c1904_hello( $me, c1904_role_label( $me ) );
	// Today, both together.
	echo '<section class="ov-hero"><div class="ov-hero__sum"><p>Taken today</p><b class="ov-hero__n" data-count="' . (int) $total . '">' . esc_html( c1904_naira( $total ) ) . '</b>' . c1904_delta( $total, array_sum( $ybn ), 'this time yesterday' ); // phpcs:ignore
	echo '<ul>';
	foreach ( $sides as $u => $x ) {
		echo '<li><i class="ov-key ov-key--' . ( 'cafe' === $u ? 'cf' : 'cw' ) . '"></i><span>' . esc_html( $x[0] ) . '</span><b>' . esc_html( c1904_naira( $now( $u )[1] ) ) . '</b></li>';
	}
	echo '</ul></div><div class="ov-hero__day"><p class="ov-hero__cap"><span>The day, hour by hour</span><span class="ov-hero__time" data-ov-clock>' . esc_html( current_time( 'H:i' ) ) . '</span></p>' . c1904_day_line( $hours['carwash'], $hours['cafe'], 1, true ) . '</div></section>'; // phpcs:ignore

	// The two sides, equal.
	echo '<section class="ov-two">';
	foreach ( $sides as $u => $x ) {
		$d    = $days[ $u ];
		$t    = $now( $u );
		$week = c1904_sum_days( $d, $wk0, $today );
		$lwk  = c1904_sum_days( $d, $back( 7, $wk0 ), $back( 7 ) );
		$mon  = c1904_sum_days( $d, $m0, $today );
		echo '<a class="ov-side-card ov-side-card--' . ( 'cafe' === $u ? 'cf' : 'cw' ) . '" href="' . esc_url( c1904_staff_link( $x[1] ) ) . '">';
		echo '<span class="ov-side-card__head"><i>' . c1904_icon( $x[2] ) . '</i><strong>' . esc_html( $x[0] ) . '</strong>' . c1904_icon( 'chevron' ) . '</span>'; // phpcs:ignore
		echo '<span class="ov-side-card__now"><b data-count="' . (int) $t[1] . '">' . esc_html( c1904_naira( $t[1] ) ) . '</b><small>' . esc_html( c1904_n( $t[0], $x[3], $x[4] ) ) . ' today</small>' . c1904_delta( $t[1], $ybn[ $u ], 'yesterday' ) . '</span>'; // phpcs:ignore
		echo '<span class="ov-side-card__more"><span><small>This week</small><b>' . esc_html( c1904_naira( $week[1] ) ) . '</b>' . c1904_delta( $week[1], $lwk[1], 'last week' ) . '</span><span><small>This month</small><b>' . esc_html( c1904_naira( $mon[1] ) ) . '</b><em>' . esc_html( c1904_n( $mon[0], $x[3], $x[4] ) ) . '</em></span></span></a>'; // phpcs:ignore
	}
	echo '</section>';

	echo '<div class="ov-grid">';
	echo '<section class="ui-sec ov-days"><div class="ui-sec__head"><h3>Last 14 days</h3>' . c1904_overview_key() . '</div><div class="ui-card">' . c1904_overview_columns( $days['carwash'], $days['cafe'], $back( 13 ), 14 ) . '</div></section>'; // phpcs:ignore

	$wait = c1904_overview_waiting();
	echo '<section class="ui-sec ov-wait"><div class="ui-sec__head"><h3>Needs you</h3></div><div class="ui-card">';
	foreach ( $wait as $w ) {
		echo '<a href="' . esc_url( $w[3] ) . '"><i>' . c1904_icon( $w[0] ) . '</i><span><b>' . esc_html( $w[1] ) . '</b><small>' . esc_html( $w[2] ) . '</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	if ( ! $wait ) {
		echo '<p class="ov-clear"><i>' . c1904_icon( 'check' ) . '</i><span><b>All clear</b><small>Bookings, requests and reports that need you show here.</small></span></p>'; // phpcs:ignore
	}
	echo '</div></section>';

	if ( current_user_can( 'c1904_finance' ) ) {
		c1904_overview_month( $m0, $today );
	}

	$paid = array();
	foreach ( $sides as $u => $x ) {
		foreach ( c1904_paid_by( $u, $today ) as $m => $v ) {
			$paid[ $m ] = ( $paid[ $m ] ?? 0 ) + $v;
		}
	}
	arsort( $paid );
	echo '<section class="ui-sec ov-paid"><div class="ui-sec__head"><h3>How people paid today</h3></div><div class="ui-card ui-bars">';
	foreach ( $paid as $m => $v ) {
		$p = $total ? $v / $total * 100 : 0;
		echo '<div class="ui-bar"><span>' . esc_html( c1904_label( c1904_payment_labels(), $m ) ) . ' <small>' . (int) round( $p ) . '%</small></span><b>' . esc_html( c1904_naira( $v ) ) . '</b><i style="width:' . esc_attr( max( 2, round( $p, 1 ) ) ) . '%"></i></div>';
	}
	if ( ! $paid ) {
		echo '<p class="ui-fine">No payments yet today.</p>';
	}
	echo '</div></section></div>';
}

/** Money in, what went out and what is left this month. Finance people, CEO and super admin. */
function c1904_overview_month( $from, $to ) {
	$p    = c1904_fin_pnl( $from, $to );
	$in   = (int) $p['money']['total'];
	$left = (int) round( $in - $p['washer'] - $p['expenses'] );
	$pct  = fn( $v ) => $in > 0 ? max( 0, min( 100, $v / $in * 100 ) ) : 0;
	echo '<section class="ui-sec ov-month"><div class="ui-sec__head"><h3>' . esc_html( mysql2date( 'F', $from . ' 12:00:00' ) ) . ' so far</h3><a class="ui-link" href="' . esc_url( c1904_staff_link( 'fin_pnl' ) ) . '">Profit and loss</a></div><div class="ui-card">';
	echo '<p class="ov-month__left"><small>' . ( $left < 0 ? 'Spent more than came in' : 'Left after costs' ) . '</small><b>' . esc_html( ( $left < 0 ? '−' : '' ) . c1904_naira( abs( $left ) ) ) . '</b></p>';
	if ( $in > 0 && $left >= 0 ) {
		echo '<div class="ov-split" aria-hidden="true"><i class="is-left" style="width:' . esc_attr( round( $pct( $left ), 2 ) ) . '%"></i><i class="is-washer" style="width:' . esc_attr( round( $pct( $p['washer'] ), 2 ) ) . '%"></i><i class="is-exp" style="width:' . esc_attr( round( $pct( $p['expenses'] ), 2 ) ) . '%"></i></div>';
	}
	echo '<dl><div><dt>Money in</dt><dd>' . esc_html( c1904_naira( $in ) ) . '</dd></div><div><dt><i class="is-washer"></i>Washer pay</dt><dd>−' . esc_html( c1904_naira( $p['washer'] ) ) . '</dd></div><div><dt><i class="is-exp"></i>Expenses</dt><dd>−' . esc_html( c1904_naira( $p['expenses'] ) ) . '</dd></div></dl>';
	echo '</div></section>';
}

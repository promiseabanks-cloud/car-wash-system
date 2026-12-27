<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Wash insights: the one-log-per-car-per-day rule, the "you logged this wash" email,
 * the 9 pm (Lagos) daily summary and the manager dashboard on the staff app.
 */

/* ---------- One log per car per day ---------- */

/** The wash already logged today for this plate, if any (spaces and case ignored). */
function c1904_wash_logged_today( $plate, $day = '' ) {
	global $wpdb;
	$day = $day ? $day : c1904_today();
	// Cars with no plate (NONE, NA, etc.) are never treated as duplicates (0.9.5).
	if ( c1904_is_plateless( $plate ) ) {
		return null;
	}
	$plate = str_replace( ' ', '', c1904_normalize_plate( $plate ) );
	if ( '' === $plate ) {
		return null;
	}
	return $wpdb->get_row(
		$wpdb->prepare(
			'SELECT * FROM ' . c1904_table( 'washes' ) . " WHERE status = 'OK' AND created_at >= %s AND created_at <= %s AND UPPER(REPLACE(plate,' ','')) = %s ORDER BY id LIMIT 1",
			$day . ' 00:00:00',
			$day . ' 23:59:59',
			$plate
		)
	);
}

/** @return WP_Error|null Error when the car was already logged today. */
function c1904_duplicate_wash_error( $plate, $day = '' ) {
	$w = c1904_wash_logged_today( $plate, $day );
	if ( ! $w ) {
		return null;
	}
	$by = get_userdata( $w->recorded_by );
	return new WP_Error(
		'c1904_duplicate_wash',
		sprintf(
			'%s was already logged %s at %s by %s (%s). One log per car: add every service to that log. If it was a mistake, a manager can void it first.',
			$w->plate,
			$day && $day !== c1904_today() ? 'on ' . mysql2date( 'D j M', $w->created_at ) : 'today',
			mysql2date( 'g:i a', $w->created_at ),
			$by ? $by->display_name : 'another staff member',
			$w->wash_name
		)
	);
}

/* ---------- "You logged this wash" ---------- */

function c1904_send_wash_logged_email( $w, array $rows ) {
	$clerk = get_userdata( $w->recorded_by );
	if ( ! $clerk ) {
		return;
	}
	$mine = c1904_staff_day_count( $clerk->ID, substr( $w->created_at, 0, 10 ) );
	unset( $rows['Logged by'] );
	c1904_send_email(
		$clerk->user_email,
		sprintf( 'You logged: %s %s · %s', $w->make, $w->plate, c1904_naira( $w->amount ) ),
		array(
			'title'     => 'Wash logged. ✓',
			'eyebrow'   => '1904 Staff',
			'tone'      => 'mint',
			'preheader' => sprintf( '%s · %s · %s', $w->plate, $w->wash_name, c1904_naira( $w->amount ) ),
			'intro'     => '<p style="margin:0">Hi ' . esc_html( c1904_first_name( $clerk ) ) . ', you just logged this wash. That is <b>' . (int) $mine . ' ' . ( 1 === $mine ? 'car' : 'cars' ) . '</b> for you today.</p>',
			'body'      => c1904_email_rows( $rows ),
			'note'      => 'Something wrong? Ask a manager to void it in <b>Today</b>, then log it again.',
		)
	);
}

function c1904_staff_day_count( $uid, $date ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . c1904_table( 'washes' ) . " WHERE status = 'OK' AND recorded_by = %d AND created_at >= %s AND created_at < %s", $uid, $date . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $date . ' +1 day' ) ) . ' 00:00:00' ) );
}

/* ---------- 9 pm daily summary ---------- */

const C1904_SUMMARY_HOOK = 'c1904_daily_summary';

/** Next 9 pm in Lagos as a Unix timestamp. */
function c1904_next_summary_time() {
	$tz   = new DateTimeZone( 'Africa/Lagos' );
	$now  = new DateTime( 'now', $tz );
	$next = new DateTime( 'today 21:00', $tz );
	if ( $next <= $now ) {
		$next->modify( '+1 day' );
	}
	return $next->getTimestamp();
}

// The staff site owns the schedule; a missed run catches up on the next visit.
add_action(
	'init',
	function () {
		if ( ! c1904_is_staff_site() ) {
			return;
		}
		$at = wp_next_scheduled( C1904_SUMMARY_HOOK );
		if ( ! $at ) {
			wp_schedule_event( c1904_next_summary_time(), 'daily', C1904_SUMMARY_HOOK );
		}
	}
);
add_action( C1904_SUMMARY_HOOK, 'c1904_run_daily_summary' );

/** Sends the summary for a Lagos date once; the managers get the totals, each staff member their own count. */
function c1904_run_daily_summary( $date = '', $force = false ) {
	$tz   = new DateTimeZone( 'Africa/Lagos' );
	$date = $date ? $date : ( new DateTime( 'now', $tz ) )->format( 'Y-m-d' );
	if ( ! $force && get_site_option( 'c1904_summary_sent' ) === $date ) {
		return;
	}
	update_site_option( 'c1904_summary_sent', $date );

	$rows  = array_filter( c1904_washes_between( $date, $date ), fn( $w ) => 'OK' === $w->status );
	$label = wp_date( 'l j F Y', strtotime( $date . ' 12:00:00' ), $tz );
	$total = array_sum( array_map( fn( $w ) => (int) $w->amount, $rows ) );
	$by    = array();
	$pay   = array();
	$makes = array();
	foreach ( $rows as $w ) {
		$by[ $w->recorded_by ]      = array( ( $by[ $w->recorded_by ][0] ?? 0 ) + 1, ( $by[ $w->recorded_by ][1] ?? 0 ) + (int) $w->amount );
		$pay[ $w->payment_method ]  = ( $pay[ $w->payment_method ] ?? 0 ) + (int) $w->amount;
		$m                          = c1904_make_key( $w->make );
		$makes[ $m ]                = ( $makes[ $m ] ?? 0 ) + 1;
	}
	arsort( $makes );

	// Managers and super admins: the whole day.
	$staff_site = get_blog_id_from_url( C1904_STAFF_DOMAIN );
	$managers   = get_users( array( 'blog_id' => $staff_site ? $staff_site : get_current_blog_id(), 'role__in' => array( 'c1904_manager', 'c1904_ceo', 'administrator' ) ) );
	$to         = array();
	foreach ( $managers as $m ) {
		$to[ $m->ID ] = $m->user_email;
	}
	foreach ( get_super_admins() as $login ) {
		$a = get_user_by( 'login', $login );
		if ( $a ) {
			$to[ $a->ID ] = $a->user_email;
		}
	}
	$sum = array( 'Cars washed' => count( $rows ), 'Total taken' => c1904_naira( $total ) );
	foreach ( c1904_payment_methods() as $k => $l ) {
		if ( ! empty( $pay[ $k ] ) ) {
			$sum[ $l ] = c1904_naira( $pay[ $k ] );
		}
	}
	$spent = function_exists( 'c1904_expense_total' ) ? c1904_expense_total( $date, $date ) : 0;
	if ( $spent ) {
		$sum['Spent today']        = c1904_naira( $spent );
		$sum['Left after spending'] = ( $total < $spent ? '−' : '' ) . c1904_naira( abs( $total - $spent ) );
	}
	if ( $makes ) {
		$sum['Most washed make'] = key( $makes ) . ' (' . current( $makes ) . ')';
	}
	$team = array();
	uasort( $by, fn( $a, $b ) => $b[0] <=> $a[0] );
	foreach ( $by as $uid => $t ) {
		$u                                        = get_userdata( $uid );
		$team[ $u ? $u->display_name : 'Unknown' ] = $t[0] . ' ' . ( 1 === $t[0] ? 'car' : 'cars' ) . ' · ' . c1904_naira( $t[1] );
	}
	$body = c1904_email_rows( $sum );
	if ( $team ) {
		$body .= c1904_email_h2( 'By staff' ) . c1904_email_rows( $team );
	}
	if ( $to ) {
		c1904_send_email(
			array_values( array_unique( $to ) ),
			sprintf( 'Car wash today: %d %s · %s', count( $rows ), 1 === count( $rows ) ? 'car' : 'cars', c1904_naira( $total ) ),
			array(
				'title'     => count( $rows ) . ' ' . ( 1 === count( $rows ) ? 'car' : 'cars' ) . ' washed today.',
				'eyebrow'   => '1904 Daily summary',
				'tone'      => 'cobalt',
				'preheader' => $label . ': ' . c1904_naira( $total ) . ' taken.',
				'intro'     => '<p style="margin:0">Here is how the car wash did on <b>' . esc_html( $label ) . '</b>.</p>',
				'body'      => $body,
				'cta'       => array( 'Open the dashboard', c1904_staff_url( '/?tab=dashboard' ) ),
			)
		);
	}

	// Everyone else who logged washes: their own count only.
	foreach ( $by as $uid => $t ) {
		$u = get_userdata( $uid );
		if ( ! $u || isset( $to[ $uid ] ) ) {
			continue;
		}
		c1904_send_email(
			$u->user_email,
			sprintf( 'Your day: %d %s logged', $t[0], 1 === $t[0] ? 'car' : 'cars' ),
			array(
				'title'     => 'You logged ' . (int) $t[0] . ' ' . ( 1 === $t[0] ? 'car' : 'cars' ) . ' today.',
				'eyebrow'   => '1904 Daily summary',
				'tone'      => 'sun',
				'preheader' => 'Thanks for today, ' . c1904_first_name( $u ) . '.',
				'intro'     => '<p style="margin:0">Thanks for today, ' . esc_html( c1904_first_name( $u ) ) . '. Here is what you logged on <b>' . esc_html( $label ) . '</b>.</p>',
				'body'      => c1904_email_rows( array( 'Cars you logged' => $t[0], 'Value' => c1904_naira( $t[1] ) ) ),
			)
		);
	}
}

/* ---------- Dashboard ---------- */

/** "MERCEDES benz " and "Mercedes-Benz" count as one make. */
function c1904_make_key( $make ) {
	$m = ucwords( strtolower( trim( preg_replace( '/\s+/', ' ', (string) $make ) ) ) );
	if ( '' === $m ) {
		return 'Other';
	}
	return preg_match( '/^(mercedes|benz)/i', $m ) ? 'Mercedes-Benz' : $m;
}

/** Cars and money per day for every day with washes: [ 'Y-m-d' => [cars, amount] ]. */
function c1904_daily_totals() {
	global $wpdb;
	$out = array();
	foreach ( $wpdb->get_results( 'SELECT SUBSTR(created_at,1,10) AS d, COUNT(*) AS c, SUM(amount) AS s FROM ' . c1904_table( 'washes' ) . " WHERE status = 'OK' GROUP BY SUBSTR(created_at,1,10)" ) as $r ) {
		$out[ $r->d ] = array( (int) $r->c, (int) $r->s );
	}
	ksort( $out );
	return $out;
}

/** Highest total across groups of days (weeks start Monday). */
function c1904_best_period( array $days, $group ) {
	$sums = array();
	foreach ( $days as $d => $t ) {
		$k          = 'week' === $group ? gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $d ) ) ) : ( 'month' === $group ? substr( $d, 0, 7 ) : $d );
		$sums[ $k ] = array( ( $sums[ $k ][0] ?? 0 ) + $t[0], ( $sums[ $k ][1] ?? 0 ) + $t[1] );
	}
	if ( ! $sums ) {
		return null;
	}
	uasort( $sums, fn( $a, $b ) => $b[1] <=> $a[1] ?: $b[0] <=> $a[0] );
	return array( key( $sums ), current( $sums ) );
}

function c1904_sum_days( array $days, $from, $to ) {
	$c = 0;
	$s = 0;
	foreach ( $days as $d => $t ) {
		if ( $d >= $from && $d <= $to ) {
			$c += $t[0];
			$s += $t[1];
		}
	}
	return array( $c, $s );
}

/** Up/down chip comparing two amounts. */
function c1904_delta( $now, $before, $what = 'yesterday' ) {
	if ( ! $before ) {
		return $now ? '<span class="ui-delta is-up">▲ Ahead of ' . esc_html( $what ) . '</span>' : '';
	}
	$p = round( ( $now - $before ) / $before * 100 );
	$c = $p > 0 ? 'is-up' : ( $p < 0 ? 'is-down' : '' );
	return '<span class="ui-delta ' . $c . '">' . ( $p > 0 ? '▲ ' : ( $p < 0 ? '▼ ' : '' ) ) . abs( $p ) . '% vs ' . esc_html( $what ) . '</span>';
}

/**
 * Column chart in plain HTML, so labels stay crisp at any width. One series, one hue;
 * the latest column is solid and the rest lighter.
 *
 * @param array $cols [ [label, value, tip] ].
 */
function c1904_column_chart( array $cols, $money = true ) {
	$n     = max( 1, count( $cols ) );
	$max   = max( 1, max( array_map( fn( $c ) => $c[1], $cols ) ) );
	$top   = c1904_nice_max( $max );
	$every = max( 1, (int) ceil( $n / 7 ) );
	$h     = '<div class="ui-cols" style="--n:' . (int) $n . '"><div class="ui-cols__plot">';
	foreach ( array( 1, 0.5 ) as $g ) {
		$h .= '<span class="ui-cols__grid" style="bottom:' . ( $g * 100 ) . '%"><em>' . esc_html( $money ? c1904_short_naira( $top * $g ) : (int) ( $top * $g ) ) . '</em></span>';
	}
	foreach ( array_values( $cols ) as $i => $c ) {
		$last = $i === $n - 1;
		$pct  = $c[1] > 0 ? max( 1.5, round( $c[1] / $top * 100, 2 ) ) : 0;
		$h   .= '<div class="ui-cols__col' . ( $last ? ' is-now' : '' ) . '" data-tip="' . esc_attr( $c[2] ) . '" tabindex="0" aria-label="' . esc_attr( $c[2] ) . '">';
		$h   .= '<i style="height:' . esc_attr( $pct ) . '%"></i>';
		$h   .= '<small>' . ( 0 === ( $n - 1 - $i ) % $every ? esc_html( $c[0] ) : '' ) . '</small></div>';
	}
	return $h . '</div></div>';
}

function c1904_nice_max( $v ) {
	$e = pow( 10, floor( log10( max( 1, $v ) ) ) );
	foreach ( array( 1, 2, 2.5, 5, 10 ) as $m ) {
		if ( $m * $e >= $v ) {
			return $m * $e;
		}
	}
	return 10 * $e;
}

function c1904_short_naira( $v ) {
	if ( $v >= 1000000 ) {
		return '₦' . rtrim( rtrim( number_format( $v / 1000000, 1 ), '0' ), '.' ) . 'm';
	}
	if ( $v >= 1000 ) {
		return '₦' . rtrim( rtrim( number_format( $v / 1000, 1 ), '0' ), '.' ) . 'k';
	}
	return '₦' . (int) $v;
}

function c1904_staff_screen_dashboard() {
	if ( function_exists( 'c1904_cal_route' ) && c1904_cal_route( 'carwash' ) ) {
		return;
	}
	global $wpdb;
	$today = c1904_today();
	$yday  = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
	$days  = c1904_daily_totals();
	$t     = $days[ $today ] ?? array( 0, 0 );
	$y     = $days[ $yday ] ?? array( 0, 0 );
	$wk0   = gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $today ) ) );
	$week  = c1904_sum_days( $days, $wk0, $today );
	$lwk   = c1904_sum_days( $days, gmdate( 'Y-m-d', strtotime( $wk0 . ' -7 days' ) ), gmdate( 'Y-m-d', strtotime( $today . ' -7 days' ) ) );
	$month = c1904_sum_days( $days, substr( $today, 0, 7 ) . '-01', $today );
	$cars  = fn( $n ) => $n . ' ' . ( 1 === $n ? 'car' : 'cars' );

	$home = 'dashboard' === c1904_home_screen();
	if ( $home ) {
		c1904_hello( wp_get_current_user(), c1904_role_label( wp_get_current_user() ) );
	}
	echo c1904_unit_switcher( 'carwash' ); // phpcs:ignore
	echo $home ? '' : '<p class="ui-date">' . esc_html( current_time( 'l j F' ) ) . '</p>'; // phpcs:ignore
	echo '<div class="ui-kpis">';
	// Today is compared with yesterday up to the same time, so the morning never looks like a crash.
	$ysame = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(amount) FROM ' . c1904_table( 'washes' ) . " WHERE status = 'OK' AND created_at >= %s AND created_at <= %s", $yday . ' 00:00:00', $yday . ' ' . current_time( 'H:i:s' ) ) );
	echo '<div class="ui-kpi ui-kpi--hero"><span>Today</span><b>' . esc_html( c1904_naira( $t[1] ) ) . '</b><small>' . esc_html( $cars( $t[0] ) ) . '</small>' . c1904_delta( $t[1], $ysame, 'this time yesterday' ) . '</div>'; // phpcs:ignore
	echo '<div class="ui-kpi"><span>Yesterday</span><b>' . esc_html( c1904_naira( $y[1] ) ) . '</b><small>' . esc_html( $cars( $y[0] ) ) . '</small></div>';
	echo '<div class="ui-kpi"><span>This week</span><b>' . esc_html( c1904_naira( $week[1] ) ) . '</b><small>' . esc_html( $cars( $week[0] ) ) . '</small>' . c1904_delta( $week[1], $lwk[1], 'last week' ) . '</div>'; // phpcs:ignore
	echo '<div class="ui-kpi"><span>This month</span><b>' . esc_html( c1904_naira( $month[1] ) ) . '</b><small>' . esc_html( $cars( $month[0] ) ) . '</small></div>';
	echo '</div>';
	c1904_dashboard_expenses( $month[1], $week[1] );

	// Records.
	$bd = c1904_best_period( $days, 'day' );
	$bw = c1904_best_period( $days, 'week' );
	$bm = c1904_best_period( $days, 'month' );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Highs</h3></div><div class="ui-records">';
	foreach (
		array(
			array( 'Best day', $bd, fn( $k ) => mysql2date( 'D j M Y', $k . ' 12:00:00' ), 'sun' ),
			array( 'Best week', $bw, fn( $k ) => 'Week of ' . mysql2date( 'j M Y', $k . ' 12:00:00' ), 'mint' ),
			array( 'Best month', $bm, fn( $k ) => mysql2date( 'F Y', $k . '-01 12:00:00' ), 'coral' ),
		) as $r
	) {
		echo '<div class="ui-record ui-record--' . esc_attr( $r[3] ) . '">' . c1904_icon( 'spark' ) . '<span>' . esc_html( $r[0] ) . '</span>'; // phpcs:ignore
		echo $r[1] ? '<b>' . esc_html( c1904_naira( $r[1][1][1] ) ) . '</b><small>' . esc_html( $cars( $r[1][1][0] ) . ' · ' . $r[2]( $r[1][0] ) ) . '</small>' : '<b>—</b><small>No washes yet</small>'; // phpcs:ignore
		echo '</div>';
	}
	echo '</div></section>';

	// Last 14 days.
	$cols = array();
	for ( $i = 13; $i >= 0; $i-- ) {
		$d      = gmdate( 'Y-m-d', strtotime( $today . " -$i days" ) );
		$v      = $days[ $d ] ?? array( 0, 0 );
		$cols[] = array( mysql2date( 'j M', $d . ' 12:00:00' ), $v[1], mysql2date( 'D j M', $d . ' 12:00:00' ) . ': ' . c1904_naira( $v[1] ) . ' · ' . $cars( $v[0] ) );
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Sales, last 14 days</h3></div><div class="ui-card ui-chartcard">' . c1904_column_chart( $cols ) . '</div></section>'; // phpcs:ignore

	// Last 6 months.
	$cols = array();
	for ( $i = 5; $i >= 0; $i-- ) {
		$m      = gmdate( 'Y-m', strtotime( substr( $today, 0, 7 ) . "-01 -$i months" ) );
		$v      = c1904_sum_days( $days, $m . '-01', $m . '-31' );
		$cols[] = array( mysql2date( 'M', $m . '-01 12:00:00' ), $v[1], mysql2date( 'F Y', $m . '-01 12:00:00' ) . ': ' . c1904_naira( $v[1] ) . ' · ' . $cars( $v[0] ) );
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Sales by month</h3></div><div class="ui-card ui-chartcard">' . c1904_column_chart( $cols ) . '</div></section>'; // phpcs:ignore

	// Top makes and vehicle types.
	$range  = 'all' === ( $_GET['range'] ?? '' ) ? 'all' : 'month';
	$from   = 'all' === $range ? '1970-01-01 00:00:00' : substr( $today, 0, 7 ) . '-01 00:00:00';
	$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT make, vehicle_type, amount FROM ' . c1904_table( 'washes' ) . " WHERE status = 'OK' AND created_at >= %s", $from ) );
	$makes  = array();
	$types  = array();
	foreach ( $rows as $r ) {
		$k           = c1904_make_key( $r->make );
		$makes[ $k ] = array( ( $makes[ $k ][0] ?? 0 ) + 1, ( $makes[ $k ][1] ?? 0 ) + (int) $r->amount );
		$tk          = $r->vehicle_type ? $r->vehicle_type : 'Not set';
		$types[ $tk ] = ( $types[ $tk ] ?? 0 ) + 1;
	}
	uasort( $makes, fn( $a, $b ) => $b[0] <=> $a[0] ?: $b[1] <=> $a[1] );
	$shown = array_slice( $makes, 0, 8, true );
	$rest  = array_slice( $makes, 8, null, true );
	if ( $rest ) {
		$shown['Other makes'] = array( array_sum( array_column( $rest, 0 ) ), array_sum( array_column( $rest, 1 ) ) );
	}
	$all = max( 1, count( $rows ) );
	$top = $shown ? max( array_column( $shown, 0 ) ) : 1;
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Top car makes</h3><div class="ui-seg ui-seg--mini">';
	echo '<a class="' . ( 'month' === $range ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'dashboard', array( 'range' => 'month' ) ) . '#makes' ) . '">This month</a>';
	echo '<a class="' . ( 'all' === $range ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'dashboard', array( 'range' => 'all' ) ) . '#makes' ) . '">All time</a></div></div>';
	echo '<div class="ui-card ui-bars" id="makes">';
	if ( ! $shown ) {
		echo '<p class="ui-fine">No washes in this period.</p>';
	}
	foreach ( $shown as $name => $v ) {
		echo '<div class="ui-bar" data-tip="' . esc_attr( $name . ': ' . $cars( $v[0] ) . ' · ' . c1904_naira( $v[1] ) ) . '"><span>' . esc_html( $name ) . ' <small>' . esc_html( round( $v[0] / $all * 100 ) . '%' ) . '</small></span><b>' . esc_html( $cars( $v[0] ) ) . '</b><i style="width:' . esc_attr( max( 3, round( $v[0] / $top * 100 ) ) ) . '%"></i></div>';
	}
	echo '</div></section>';
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>By vehicle type</h3></div><div class="ui-vehstats">';
	foreach ( c1904_vehicle_types() as $vt ) {
		echo '<div>' . c1904_icon( $vt ) . '<b>' . (int) ( $types[ $vt ] ?? 0 ) . '</b><small>' . esc_html( $vt ) . '</small><small>' . esc_html( round( ( $types[ $vt ] ?? 0 ) / $all * 100 ) . '%' ) . '</small></div>'; // phpcs:ignore
	}
	echo '</div></section>';

	// Staff today.
	$staff = array();
	foreach ( array_filter( c1904_washes_between( $today, $today ), fn( $w ) => 'OK' === $w->status ) as $w ) {
		$staff[ $w->recorded_by ] = ( $staff[ $w->recorded_by ] ?? 0 ) + 1;
	}
	arsort( $staff );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Cars logged today by staff</h3></div><div class="ui-list">';
	if ( ! $staff ) {
		echo c1904_empty( 'users', 'Nothing logged yet today' ); // phpcs:ignore
	}
	foreach ( $staff as $uid => $n ) {
		$u = get_userdata( $uid );
		echo '<div class="ui-item">' . c1904_avatar( $u ? $u : 0 ) . '<span class="ui-item__body"><b>' . esc_html( $u ? $u->display_name : 'Unknown' ) . '</b></span><span class="ui-item__end"><b>' . esc_html( $cars( $n ) ) . '</b></span></div>';
	}
	echo '</div></section>';
	echo '<p class="ui-fine">A summary goes to managers by email every night at 9 pm, and each staff member gets their own count.</p>';
}

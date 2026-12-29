<?php
/**
 * Money calendar: a month calendar for managers, the CEO and super admins.
 * Each day shows the cars washed and the money taken; tapping a day lists every wash,
 * cafe order and expense of that day. Works for Car Wash, Cafe or both together.
 * Opens as ?tab=dashboard|cafe_dash|combined&cal=YYYY-MM (&d=YYYY-MM-DD for one day),
 * so it needs no new screen name in shell.php.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( isset( $_GET['cal'] ) && function_exists( 'c1904_is_staff_site' ) && c1904_is_staff_site() ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_enqueue_style( 'c1904-mc', C1904_URL . 'assets/money-calendar.css', array(), C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/money-calendar.css' ) );
		}
	},
	30
);

/** Which sides this person may open: scope => [ label, screen ]. */
function c1904_cal_scopes() {
	$s = array();
	if ( function_exists( 'c1904_multi_unit' ) && c1904_multi_unit() ) {
		$s['both'] = array( 'Both together', 'combined' );
	}
	if ( c1904_in_unit( 'carwash' ) ) {
		$s['carwash'] = array( 'Car Wash', 'dashboard' );
	}
	if ( c1904_in_unit( 'cafe' ) ) {
		$s['cafe'] = array( 'Cafe', 'cafe_dash' );
	}
	return $s;
}

/** Link to the calendar for a side, month and optional day. */
function c1904_cal_link( $scope, $month = '', $day = '' ) {
	$sc  = c1904_cal_scopes();
	$tab = $sc[ $scope ][1] ?? 'dashboard';
	$a   = array( 'cal' => $month ? $month : substr( c1904_today(), 0, 7 ) );
	if ( $day ) {
		$a['d'] = $day;
	}
	return c1904_staff_link( $tab, $a );
}

/** The chip row at the top of the dashboards: the usual dashboards plus a Calendar chip. */
function c1904_cal_switcher( $current ) {
	$sc = c1904_cal_scopes();
	if ( ! $sc ) {
		return '';
	}
	$multi = function_exists( 'c1904_multi_unit' ) && c1904_multi_unit();
	$h     = '<div class="ui-hscroll ui-unitswitch" role="navigation" aria-label="Dashboards">';
	if ( $multi ) {
		foreach ( array( 'hub' => array( 'Overview', 'hub' ), 'dashboard' => array( 'Car Wash', 'carwash' ), 'cafe_dash' => array( 'Cafe', 'cafe' ) ) as $tab => $i ) {
			$h .= '<a class="ui-chip' . ( $i[1] === $current ? ' is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( $tab ) ) . '">' . esc_html( $i[0] ) . '</a>';
		}
	}
	if ( current_user_can( 'c1904_manage' ) ) {
		$first = $multi ? 'both' : (string) key( $sc );
		$h    .= '<a class="ui-chip mc-chip' . ( 'calendar' === $current ? ' is-on' : '' ) . '" href="' . esc_url( c1904_cal_link( $first ) ) . '">' . c1904_icon( 'calendar' ) . 'Calendar</a>'; // phpcs:ignore
		$h    .= '<a class="ui-chip mc-chip' . ( 'week' === $current ? ' is-on' : '' ) . '" href="' . esc_url( c1904_cal_week_link( $first, 0 ) ) . '">' . c1904_icon( 'calendar' ) . 'This week</a>'; // phpcs:ignore
	}
	return $h . '</div>';
}

/** Short money for a calendar cell: ₦950, ₦12.5k, ₦1.2M. */
function c1904_cal_short( $n ) {
	$n = (int) $n;
	if ( $n >= 1000000 ) {
		return '₦' . rtrim( rtrim( number_format( $n / 1000000, 1 ), '0' ), '.' ) . 'M';
	}
	if ( $n >= 1000 ) {
		return '₦' . rtrim( rtrim( number_format( $n / 1000, $n >= 100000 ? 0 : 1 ), '0' ), '.' ) . 'k';
	}
	return '₦' . $n;
}

/** Link to a Sunday-to-Saturday week: 0 = this week, 1 = last week, and so on. */
function c1904_cal_week_link( $scope, $ago ) {
	$sc  = c1904_cal_scopes();
	$tab = $sc[ $scope ][1] ?? 'dashboard';
	return c1904_staff_link( $tab, array( 'cal' => substr( c1904_today(), 0, 7 ), 'wk' => (int) $ago ) );
}

/** Sunday and Saturday (Y-m-d) of the week $ago weeks back, Lagos time. */
function c1904_cal_week_range( $ago ) {
	$t   = strtotime( c1904_today() . ' 12:00:00 UTC' );
	$sun = $t - (int) gmdate( 'w', $t ) * DAY_IN_SECONDS - (int) $ago * 7 * DAY_IN_SECONDS;
	return array( gmdate( 'Y-m-d', $sun ), gmdate( 'Y-m-d', $sun + 6 * DAY_IN_SECONDS ) );
}

function c1904_cal_week_label( $ago ) {
	return 0 === $ago ? 'This week' : ( 1 === $ago ? 'Last week' : $ago . ' weeks ago' );
}

/** Week view: Sunday to Saturday, tiles, each day, how it was paid. */
function c1904_cal_week( $scope, $ago ) {
	$today = c1904_today();
	list( $from, $to ) = c1904_cal_week_range( $ago );
	$d    = c1904_cal_load( $scope, $from, $to );
	$days = $d['days'];
	$cars = $cw = $ord = $cf = $out = 0;
	foreach ( $days as $v ) {
		$cars += $v['cw'][0] ?? 0;
		$cw   += $v['cw'][1] ?? 0;
		$ord  += $v['cf'][0] ?? 0;
		$cf   += $v['cf'][1] ?? 0;
		$out  += $v['ex'][1] ?? 0;
	}
	$range = mysql2date( 'D j M', $from . ' 12:00:00' ) . ' to ' . mysql2date( 'D j M', $to . ' 12:00:00' );
	echo '<div class="mc-scope" role="tablist" aria-label="Which week">';
	foreach ( array( 0, 1, 2, 3, 4 ) as $w ) {
		echo '<a role="tab" class="' . ( $w === $ago ? 'is-on' : '' ) . '" href="' . esc_url( c1904_cal_week_link( $scope, $w ) ) . '">' . esc_html( c1904_cal_week_label( $w ) ) . '</a>';
	}
	echo '</div>';
	echo '<div class="mc-nav"><a class="mc-nav__b" aria-label="Week before" href="' . esc_url( c1904_cal_week_link( $scope, $ago + 1 ) ) . '">' . c1904_icon( 'back' ) . '</a>'; // phpcs:ignore
	echo '<div class="mc-nav__t"><b>' . esc_html( c1904_cal_week_label( $ago ) ) . '</b><small>' . esc_html( $range ) . ' · Sunday to Saturday</small></div>';
	if ( $ago > 0 ) {
		echo '<a class="mc-nav__b" aria-label="Week after" href="' . esc_url( c1904_cal_week_link( $scope, $ago - 1 ) ) . '">' . c1904_icon( 'chevron' ) . '</a></div>'; // phpcs:ignore
	} else {
		echo '<span class="mc-nav__b is-off" aria-hidden="true">' . c1904_icon( 'chevron' ) . '</span></div>'; // phpcs:ignore
	}
	echo '<div class="ui-stats">';
	if ( 'cafe' !== $scope ) {
		echo '<div class="ui-stat ui-stat--hero"><span>Cars washed, ' . esc_html( strtolower( c1904_cal_week_label( $ago ) ) ) . '</span><b>' . (int) $cars . '</b><small>' . esc_html( c1904_naira( $cw ) ) . ' · voided washes not counted</small></div>'; // phpcs:ignore
	}
	if ( 'carwash' !== $scope ) {
		echo c1904_cal_tile( 'Cafe orders', (string) $ord, c1904_naira( $cf ) ); // phpcs:ignore
	}
	if ( 'both' === $scope ) {
		echo c1904_cal_tile( 'Money in', c1904_naira( $cw + $cf ), 'Car wash + cafe' ); // phpcs:ignore
		if ( current_user_can( 'c1904_expenses' ) ) {
			echo c1904_cal_tile( 'Money out', c1904_naira( $out ), 'Expenses logged' ); // phpcs:ignore
		}
	}
	echo '</div>';
	$max = 1;
	foreach ( $days as $v ) {
		$max = max( $max, ( $v['cw'][0] ?? 0 ) + ( $v['cf'][0] ?? 0 ) );
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Day by day</h3></div><div class="ui-card ui-bars">';
	for ( $i = 0; $i < 7; $i++ ) {
		$date = gmdate( 'Y-m-d', strtotime( $from . ' 12:00:00 UTC' ) + $i * DAY_IN_SECONDS );
		$v    = $days[ $date ] ?? array();
		$n    = ( $v['cw'][0] ?? 0 ) + ( $v['cf'][0] ?? 0 );
		$bits = array();
		if ( 'cafe' !== $scope ) {
			$bits[] = ( $v['cw'][0] ?? 0 ) . ' cars';
		}
		if ( 'carwash' !== $scope ) {
			$bits[] = ( $v['cf'][0] ?? 0 ) . ' orders';
		}
		$bits[] = c1904_naira( ( $v['cw'][1] ?? 0 ) + ( $v['cf'][1] ?? 0 ) );
		$name   = mysql2date( 'D j M', $date . ' 12:00:00' ) . ( $date === $today ? ' (today)' : '' );
		if ( $date > $today ) {
			echo '<div class="ui-bar"><span>' . esc_html( $name ) . '</span><b>—</b><i style="width:0"></i></div>';
			continue;
		}
		echo '<a class="ui-bar" href="' . esc_url( c1904_cal_link( $scope, substr( $date, 0, 7 ), $date ) ) . '"><span>' . esc_html( $name ) . '</span><b>' . esc_html( implode( ' · ', $bits ) ) . '</b><i style="width:' . esc_attr( $n ? max( 3, round( $n / $max * 100 ) ) : 0 ) . '%"></i></a>'; // phpcs:ignore
	}
	echo '</div><p class="mc-key">Tap a day to see every wash.</p></section>';
	c1904_cal_method_card( c1904_cal_by_method( $d['washes'], $d['orders'] ) );
}

/** Called at the top of the three dashboards. Returns true when it drew the calendar instead. */
function c1904_cal_route( $scope ) {
	if ( ! isset( $_GET['cal'] ) || ! current_user_can( 'c1904_manage' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return false;
	}
	$sc = c1904_cal_scopes();
	if ( ! isset( $sc[ $scope ] ) ) {
		return false;
	}
	$today = c1904_today();
	$cal   = sanitize_text_field( wp_unslash( $_GET['cal'] ) ); // phpcs:ignore
	$month = preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $cal ) ? $cal : substr( $today, 0, 7 );
	if ( $month > substr( $today, 0, 7 ) ) {
		$month = substr( $today, 0, 7 );
	}
	$day = sanitize_text_field( wp_unslash( $_GET['d'] ?? '' ) ); // phpcs:ignore
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || ! strtotime( $day ) || $day > $today ) {
		$day = '';
	}

	$wk = isset( $_GET['wk'] ) ? min( 52, absint( $_GET['wk'] ) ) : -1; // phpcs:ignore
	echo c1904_cal_switcher( $wk >= 0 && ! $day ? 'week' : 'calendar' ); // phpcs:ignore
	echo '<div class="mc">';
	if ( count( $sc ) > 1 ) {
		echo '<div class="mc-scope" role="tablist" aria-label="Which side">';
		foreach ( $sc as $k => $v ) {
			echo '<a role="tab" class="' . ( $k === $scope ? 'is-on' : '' ) . '" href="' . esc_url( $wk >= 0 && ! $day ? c1904_cal_week_link( $k, $wk ) : c1904_cal_link( $k, $day ? substr( $day, 0, 7 ) : $month, $day ) ) . '">' . esc_html( $v[0] ) . '</a>';
		}
		echo '</div>';
	}
	if ( $day ) {
		c1904_cal_day( $scope, $day );
	} elseif ( $wk >= 0 ) {
		c1904_cal_week( $scope, $wk );
	} else {
		c1904_cal_month( $scope, $month );
	}
	echo '</div>';
	return true;
}

/** Everything for a date range: rows plus a per-day tally of OK rows. */
function c1904_cal_load( $scope, $from, $to ) {
	$d = array(
		'washes' => array(),
		'orders' => array(),
		'exps'   => array(),
		'days'   => array(),
	);
	$tally = function ( $date, $side, $amount ) use ( &$d ) {
		$cur                        = $d['days'][ $date ][ $side ] ?? array( 0, 0 );
		$d['days'][ $date ][ $side ] = array( $cur[0] + 1, $cur[1] + (int) $amount );
	};
	if ( 'cafe' !== $scope ) {
		$d['washes'] = c1904_washes_between( $from, $to );
		foreach ( $d['washes'] as $w ) {
			if ( 'OK' === $w->status ) {
				$tally( substr( (string) $w->created_at, 0, 10 ), 'cw', $w->amount );
			}
		}
	}
	if ( 'carwash' !== $scope ) {
		$d['orders'] = c1904_cafe_orders_between( $from, $to );
		foreach ( $d['orders'] as $o ) {
			if ( 'OK' === $o->status ) {
				$tally( substr( (string) $o->created_at, 0, 10 ), 'cf', $o->amount );
			}
		}
	}
	if ( 'both' === $scope && current_user_can( 'c1904_expenses' ) ) {
		$d['exps'] = c1904_expenses_between( $from, $to );
		foreach ( $d['exps'] as $e ) {
			if ( 'OK' === $e->status ) {
				$cur                              = $d['days'][ $e->spent_on ]['ex'] ?? array( 0, 0 );
				$d['days'][ $e->spent_on ]['ex'] = array( $cur[0] + 1, $cur[1] + (float) $e->amount );
			}
		}
	}
	return $d;
}

/** Money by payment method for the OK rows of the given washes and orders. */
function c1904_cal_by_method( $washes, $orders, $only = '' ) {
	$by = array();
	foreach ( $washes as $w ) {
		if ( 'OK' === $w->status && ( '' === $only || 0 === strpos( (string) $w->created_at, $only ) ) ) {
			$by[ $w->payment_method ] = ( $by[ $w->payment_method ] ?? 0 ) + (int) $w->amount;
		}
	}
	foreach ( $orders as $o ) {
		if ( 'OK' === $o->status && ( '' === $only || 0 === strpos( (string) $o->created_at, $only ) ) ) {
			$ch        = c1904_pay_channel( $o->payment_method );
			$by[ $ch ] = ( $by[ $ch ] ?? 0 ) + (int) $o->amount;
		}
	}
	arsort( $by );
	return $by;
}

function c1904_cal_method_card( array $by ) {
	if ( ! $by ) {
		return;
	}
	$lab = c1904_payment_labels();
	$max = max( $by );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>How it was paid</h3></div><div class="ui-card ui-bars">';
	foreach ( $by as $m => $amt ) {
		echo '<div class="ui-bar"><span>' . esc_html( c1904_label( $lab, $m ) ) . '</span><b>' . esc_html( c1904_naira( $amt ) ) . '</b><i style="width:' . esc_attr( max( 3, round( $amt / max( 1, $max ) * 100 ) ) ) . '%"></i></div>'; // phpcs:ignore
	}
	echo '</div></section>';
}

function c1904_cal_tile( $label, $value, $small = '', $cls = '' ) {
	return '<div class="ui-stat' . ( $cls ? ' ' . esc_attr( $cls ) : '' ) . '"><span>' . esc_html( $label ) . '</span><b>' . esc_html( $value ) . '</b>' . ( $small ? '<small>' . esc_html( $small ) . '</small>' : '' ) . '</div>'; // phpcs:ignore
}

/** The month view: stat tiles, the calendar grid, how it was paid. */
function c1904_cal_month( $scope, $month ) {
	$today = c1904_today();
	$first = $month . '-01';
	$last  = gmdate( 'Y-m-t', strtotime( $first ) );
	$d     = c1904_cal_load( $scope, $first, $last );
	$days  = $d['days'];

	$cars = $cw = $ord = $cf = $out = 0;
	$best = array( '', 0 );
	$max  = 0;
	foreach ( $days as $date => $v ) {
		$t     = ( $v['cw'][1] ?? 0 ) + ( $v['cf'][1] ?? 0 );
		$cars += $v['cw'][0] ?? 0;
		$cw   += $v['cw'][1] ?? 0;
		$ord  += $v['cf'][0] ?? 0;
		$cf   += $v['cf'][1] ?? 0;
		$out  += $v['ex'][1] ?? 0;
		$max   = max( $max, $t );
		if ( $t > $best[1] ) {
			$best = array( $date, $t );
		}
	}
	$in    = $cw + $cf;
	$prev  = gmdate( 'Y-m', strtotime( $first . ' -1 month' ) );
	$next  = gmdate( 'Y-m', strtotime( $first . ' +1 month' ) );
	$isnow = substr( $today, 0, 7 ) === $month;

	echo '<div class="mc-nav"><a class="mc-nav__b" aria-label="Previous month" href="' . esc_url( c1904_cal_link( $scope, $prev ) ) . '">' . c1904_icon( 'back' ) . '</a>'; // phpcs:ignore
	echo '<div class="mc-nav__t"><b>' . esc_html( mysql2date( 'F Y', $first . ' 12:00:00' ) ) . '</b>' . ( $isnow ? '' : '<a href="' . esc_url( c1904_cal_link( $scope ) ) . '">Back to this month</a>' ) . '</div>'; // phpcs:ignore
	if ( $isnow ) {
		echo '<span class="mc-nav__b is-off" aria-hidden="true">' . c1904_icon( 'chevron' ) . '</span></div>'; // phpcs:ignore
	} else {
		echo '<a class="mc-nav__b" aria-label="Next month" href="' . esc_url( c1904_cal_link( $scope, $next ) ) . '">' . c1904_icon( 'chevron' ) . '</a></div>'; // phpcs:ignore
	}

	$sales = fn( $n ) => $n . ' ' . ( 1 === $n ? 'sale' : 'sales' );
	echo '<div class="ui-stats">';
	echo '<div class="ui-stat ui-stat--hero"><span>Money in, ' . esc_html( mysql2date( 'F', $first . ' 12:00:00' ) ) . '</span><b>' . esc_html( c1904_naira( $in ) ) . '</b><small>' . esc_html( $sales( $cars + $ord ) ) . ( $best[0] ? ' · best day ' . esc_html( mysql2date( 'D j M', $best[0] . ' 12:00:00' ) ) . ' ' . esc_html( c1904_naira( $best[1] ) ) : '' ) . '</small></div>'; // phpcs:ignore
	if ( 'cafe' !== $scope ) {
		echo c1904_cal_tile( 'Cars washed', (string) $cars, c1904_naira( $cw ) ); // phpcs:ignore
	}
	if ( 'carwash' !== $scope ) {
		echo c1904_cal_tile( 'Cafe orders', (string) $ord, c1904_naira( $cf ) ); // phpcs:ignore
	}
	if ( 'both' === $scope && current_user_can( 'c1904_expenses' ) ) {
		echo c1904_cal_tile( 'Money out', c1904_naira( $out ), 'Expenses logged' ); // phpcs:ignore
		echo c1904_cal_tile( 'Left after expenses', c1904_naira( $in - $out ), 'Before washer pay' ); // phpcs:ignore
	}
	echo '</div>';

	// Calendar grid.
	$lead = (int) gmdate( 'N', strtotime( $first ) ) - 1;
	$n    = (int) gmdate( 't', strtotime( $first ) );
	echo '<section class="ui-sec"><div class="ui-card mc-card"><div class="mc-week" aria-hidden="true">';
	foreach ( array( 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun' ) as $w ) {
		echo '<span>' . esc_html( $w ) . '</span>';
	}
	echo '</div><div class="mc-grid">';
	for ( $i = 0; $i < $lead; $i++ ) {
		echo '<i class="mc-pad"></i>';
	}
	for ( $day = 1; $day <= $n; $day++ ) {
		$date = $month . '-' . str_pad( (string) $day, 2, '0', STR_PAD_LEFT );
		if ( $date > $today ) {
			echo '<span class="mc-day is-future"><i class="mc-n">' . (int) $day . '</i></span>';
			continue;
		}
		$v   = $days[ $date ] ?? array();
		$t   = ( $v['cw'][1] ?? 0 ) + ( $v['cf'][1] ?? 0 );
		$lvl = $t > 0 && $max > 0 ? min( 4, 1 + (int) floor( $t / $max * 3.999 ) ) : 0;
		$lab = mysql2date( 'l j F', $date . ' 12:00:00' ) . ': ' . c1904_naira( $t ) . ', ' . ( $v['cw'][0] ?? 0 ) . ' cars, ' . ( $v['cf'][0] ?? 0 ) . ' cafe orders';
		echo '<a class="mc-day mc-l' . (int) $lvl . ( $date === $today ? ' is-today' : '' ) . '" href="' . esc_url( c1904_cal_link( $scope, $month, $date ) ) . '" aria-label="' . esc_attr( $lab ) . '"><i class="mc-n">' . (int) $day . '</i>';
		if ( $t > 0 ) {
			echo '<b>' . esc_html( c1904_cal_short( $t ) ) . '</b><span class="mc-dots">';
			if ( isset( $v['cw'] ) ) {
				echo '<u class="cw">' . (int) $v['cw'][0] . '</u>';
			}
			if ( isset( $v['cf'] ) ) {
				echo '<u class="cf">' . (int) $v['cf'][0] . '</u>';
			}
			echo '</span>';
		}
		echo '</a>';
	}
	echo '</div>';
	echo '<p class="mc-key">' . ( 'cafe' !== $scope ? '<u class="cw">3</u> cars washed ' : '' ) . ( 'carwash' !== $scope ? '<u class="cf">3</u> cafe orders ' : '' ) . '· Tap a day to see every sale.</p></div></section>';

	c1904_cal_method_card( c1904_cal_by_method( $d['washes'], $d['orders'] ) );
}

/** One day: tiles, how it was paid, then every wash, cafe order and expense. */
function c1904_cal_day( $scope, $day ) {
	$today = c1904_today();
	$d     = c1904_cal_load( $scope, $day, $day );
	$v     = $d['days'][ $day ] ?? array();
	$cw    = $v['cw'] ?? array( 0, 0 );
	$cf    = $v['cf'] ?? array( 0, 0 );
	$month = substr( $day, 0, 7 );
	$prev  = gmdate( 'Y-m-d', strtotime( $day . ' -1 day' ) );
	$next  = gmdate( 'Y-m-d', strtotime( $day . ' +1 day' ) );
	$lab   = c1904_payment_labels();

	echo '<div class="mc-nav"><a class="mc-nav__b" aria-label="Previous day" href="' . esc_url( c1904_cal_link( $scope, substr( $prev, 0, 7 ), $prev ) ) . '">' . c1904_icon( 'back' ) . '</a>'; // phpcs:ignore
	echo '<div class="mc-nav__t"><b>' . esc_html( mysql2date( 'l j F Y', $day . ' 12:00:00' ) ) . '</b><a href="' . esc_url( c1904_cal_link( $scope, $month ) ) . '">Back to the calendar</a></div>'; // phpcs:ignore
	if ( $next > $today ) {
		echo '<span class="mc-nav__b is-off" aria-hidden="true">' . c1904_icon( 'chevron' ) . '</span></div>'; // phpcs:ignore
	} else {
		echo '<a class="mc-nav__b" aria-label="Next day" href="' . esc_url( c1904_cal_link( $scope, substr( $next, 0, 7 ), $next ) ) . '">' . c1904_icon( 'chevron' ) . '</a></div>'; // phpcs:ignore
	}

	echo '<div class="ui-stats"><div class="ui-stat ui-stat--hero"><span>Money in</span><b>' . esc_html( c1904_naira( $cw[1] + $cf[1] ) ) . '</b><small>' . (int) ( $cw[0] + $cf[0] ) . ' sales</small></div>'; // phpcs:ignore
	if ( 'cafe' !== $scope ) {
		echo c1904_cal_tile( 'Cars washed', (string) $cw[0], c1904_naira( $cw[1] ) ); // phpcs:ignore
	}
	if ( 'carwash' !== $scope ) {
		echo c1904_cal_tile( 'Cafe orders', (string) $cf[0], c1904_naira( $cf[1] ) ); // phpcs:ignore
	}
	if ( 'both' === $scope && current_user_can( 'c1904_expenses' ) ) {
		echo c1904_cal_tile( 'Money out', c1904_naira( $v['ex'][1] ?? 0 ), 'Expenses logged' ); // phpcs:ignore
	}
	echo '</div>';

	c1904_cal_method_card( c1904_cal_by_method( $d['washes'], $d['orders'] ) );

	if ( 'cafe' !== $scope ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Cars washed</h3></div>';
		if ( ! $d['washes'] ) {
			echo c1904_empty( 'car', 'No washes this day', '' ); // phpcs:ignore
		} else {
			echo '<div class="ui-card mc-rows">';
			foreach ( array_reverse( $d['washes'] ) as $w ) {
				$void = 'OK' !== $w->status;
				$car  = trim( $w->make . ' ' . $w->model );
				$sub  = array_filter( array( $w->wash_name, $w->washer_name ? 'Washer: ' . $w->washer_name : '', $w->client_name ) );
				echo '<div class="mc-row' . ( $void ? ' is-void' : '' ) . '"><span class="mc-row__t">' . esc_html( mysql2date( 'g:i a', $w->created_at ) ) . '</span><div class="mc-row__m"><b>' . esc_html( $w->plate ) . ( $car ? ' <em>' . esc_html( $car ) . '</em>' : '' ) . '</b><small>' . esc_html( implode( ' · ', $sub ) ) . ( $void ? ' · Voided' . ( $w->void_reason ? ': ' . $w->void_reason : '' ) : '' ) . '</small></div><div class="mc-row__a"><b>' . esc_html( c1904_naira( $w->amount ) ) . '</b><small>' . esc_html( c1904_label( $lab, $w->payment_method ) ) . '</small></div></div>'; // phpcs:ignore
			}
			echo '</div>';
		}
		echo '</section>';
	}

	if ( 'carwash' !== $scope ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Cafe orders</h3></div>';
		if ( ! $d['orders'] ) {
			echo c1904_empty( 'cup', 'No cafe orders this day', '' ); // phpcs:ignore
		} else {
			echo '<div class="ui-card mc-rows">';
			foreach ( array_reverse( $d['orders'] ) as $o ) {
				$void  = 'OK' !== $o->status;
				$items = array();
				foreach ( (array) json_decode( (string) $o->items, true ) as $l ) {
					$items[] = (int) ( $l['qty'] ?? 1 ) . '× ' . ( $l['name'] ?? '' );
				}
				$who = array_filter( array( $o->customer_name, $o->cashier_name ? 'Rung by ' . $o->cashier_name : '' ) );
				echo '<div class="mc-row' . ( $void ? ' is-void' : '' ) . '"><span class="mc-row__t">' . esc_html( mysql2date( 'g:i a', $o->created_at ) ) . '</span><div class="mc-row__m"><b>' . esc_html( c1904_cafe_receipt_no( $o ) ) . '</b><small>' . esc_html( implode( ', ', $items ) ) . '</small><small>' . esc_html( implode( ' · ', $who ) ) . ( $void ? ' · Voided' . ( $o->void_reason ? ': ' . $o->void_reason : '' ) : '' ) . '</small></div><div class="mc-row__a"><b>' . esc_html( c1904_naira( $o->amount ) ) . '</b><small>' . esc_html( c1904_label( $lab, $o->payment_method ) ) . '</small></div></div>'; // phpcs:ignore
			}
			echo '</div>';
		}
		echo '</section>';
	}

	if ( 'both' === $scope && current_user_can( 'c1904_expenses' ) ) {
		$exps = array_filter( $d['exps'], fn( $e ) => $e->spent_on === $day );
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Money out</h3></div>';
		if ( ! $exps ) {
			echo c1904_empty( 'wallet', 'No expenses logged', '' ); // phpcs:ignore
		} else {
			echo '<div class="ui-card mc-rows">';
			foreach ( $exps as $e ) {
				$void = 'OK' !== $e->status;
				echo '<div class="mc-row' . ( $void ? ' is-void' : '' ) . '"><span class="mc-row__t">' . esc_html( mysql2date( 'g:i a', $e->created_at ) ) . '</span><div class="mc-row__m"><b>' . esc_html( $e->category ) . '</b><small>' . esc_html( trim( $e->item . ( $e->note ? ' · ' . $e->note : '' ) ) ) . ( $void ? ' · Voided' : '' ) . '</small></div><div class="mc-row__a"><b>' . esc_html( c1904_naira( $e->amount ) ) . '</b></div></div>'; // phpcs:ignore
			}
			echo '</div>';
		}
		echo '</section>';
	}
}

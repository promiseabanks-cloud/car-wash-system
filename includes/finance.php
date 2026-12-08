<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Finance suite, phase 1 (0.16.0): the Accountant and CFO roles, a Finance desk, money in by channel,
 * profit and loss per business, and a permanent audit trail.
 *
 * Roles (staff site):
 * - Accountant (c1904_accountant) and CFO (c1904_cfo): cap c1904_finance. They see only the finance screens, More and their profile.
 * - CEO and super admins also get c1904_finance, and see the audit trail.
 * - Managers and clerks do not see any of it.
 */

add_action(
	'init',
	function () {
		if ( ! get_role( 'c1904_accountant' ) ) {
			add_role( 'c1904_accountant', 'Accountant', array( 'read' => true, 'c1904_staff' => true, 'c1904_finance' => true ) );
		}
		if ( ! get_role( 'c1904_cfo' ) ) {
			add_role( 'c1904_cfo', 'CFO', array( 'read' => true, 'c1904_staff' => true, 'c1904_finance' => true, 'c1904_cfo' => true ) );
		}
		$ceo = get_role( 'c1904_ceo' );
		if ( $ceo && ! $ceo->has_cap( 'c1904_finance' ) ) {
			$ceo->add_cap( 'c1904_finance' );
			$ceo->add_cap( 'c1904_cfo' );
		}
	},
	20
);

add_filter(
	'user_has_cap',
	function ( $allcaps, $caps, $args, $user ) {
		if ( is_super_admin( $user->ID ) ) {
			$allcaps['c1904_finance'] = true;
			$allcaps['c1904_cfo']     = true;
		}
		return $allcaps;
	},
	11,
	4
);

/** True for people who only have the finance side (Accountant, CFO): no wash, booking or cafe screens. */
function c1904_finance_only() {
	return is_user_logged_in() && current_user_can( 'c1904_finance' ) && ! current_user_can( 'c1904_manage' ) && ! is_super_admin();
}

/* ---------- Audit trail ---------- */

/** Writes one line to the audit trail. It cannot be edited or deleted from the app. */
function c1904_fin_audit( $action, $detail = '' ) {
	global $wpdb;
	$u = wp_get_current_user();
	$wpdb->insert(
		c1904_table( 'finance_audit' ),
		array(
			'user_id'    => (int) $u->ID,
			'user_name'  => mb_substr( (string) $u->display_name, 0, 120 ),
			'action'     => mb_substr( sanitize_text_field( $action ), 0, 60 ),
			'detail'     => mb_substr( sanitize_text_field( $detail ), 0, 255 ),
			'created_at' => current_time( 'mysql' ),
		)
	);
}

/** Logs that someone opened a finance screen, at most once an hour per person and screen. */
function c1904_fin_audit_view( $screen ) {
	$k = 'c1904_fv_' . get_current_user_id() . '_' . $screen;
	if ( get_transient( $k ) ) {
		return;
	}
	set_transient( $k, 1, HOUR_IN_SECONDS );
	c1904_fin_audit( 'viewed', $screen );
}

/* ---------- Figures ---------- */

/** The ranges offered on finance screens: key => [label, from, to]. */
function c1904_fin_ranges() {
	$t  = c1904_today();
	$lm = strtotime( 'first day of last month', strtotime( $t ) );
	return array(
		'today' => array( 'Today', $t, $t ),
		'week'  => array( 'This week', gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $t ) ) ), $t ),
		'month' => array( 'This month', gmdate( 'Y-m-01', strtotime( $t ) ), $t ),
		'last'  => array( 'Last month', gmdate( 'Y-m-01', $lm ), gmdate( 'Y-m-t', $lm ) ),
	);
}

function c1904_fin_range() {
	$r = c1904_fin_ranges();
	$k = sanitize_key( $_GET['range'] ?? 'today' ); // phpcs:ignore WordPress.Security.NonceVerification
	$k = isset( $r[ $k ] ) ? $k : 'today';
	return array( $k, $r[ $k ][0], $r[ $k ][1], $r[ $k ][2] );
}

/**
 * Money taken between two dates, from washes and cafe orders that are not voided.
 * Returns [ 'carwash' => [ 'total', 'count', 'by' => method => amount, 'washer_base' ], 'cafe' => [ 'total', 'count', 'by' ], 'by' => method => amount, 'total' ].
 */
function c1904_fin_money( $from, $to ) {
	$out = array(
		'carwash' => array( 'total' => 0, 'count' => 0, 'by' => array(), 'washer_base' => 0 ),
		'cafe'    => array( 'total' => 0, 'count' => 0, 'by' => array() ),
		'by'      => array(),
		'total'   => 0,
	);
	foreach ( c1904_washes_between( $from, $to ) as $w ) {
		if ( 'OK' !== $w->status ) {
			continue;
		}
		$a = (int) $w->amount;
		$m = (string) $w->payment_method;
		$out['carwash']['total']    += $a;
		$out['carwash']['count']    += 1;
		$out['carwash']['by'][ $m ]  = ( $out['carwash']['by'][ $m ] ?? 0 ) + $a;
		$out['by'][ $m ]             = ( $out['by'][ $m ] ?? 0 ) + $a;
		if ( (int) $w->washer_id > 0 ) {
			$out['carwash']['washer_base'] += $a;
		}
	}
	foreach ( c1904_cafe_orders_between( $from, $to ) as $o ) {
		if ( 'OK' !== $o->status ) {
			continue;
		}
		$a = (int) $o->amount;
		$m = (string) $o->payment_method;
		$out['cafe']['total']    += $a;
		$out['cafe']['count']    += 1;
		$out['cafe']['by'][ $m ]  = ( $out['cafe']['by'][ $m ] ?? 0 ) + $a;
		$out['by'][ $m ]          = ( $out['by'][ $m ] ?? 0 ) + $a;
	}
	$out['total'] = $out['carwash']['total'] + $out['cafe']['total'];
	return $out;
}

/** Profit and loss for a range. Washer pay is the 40% share of washes that name a washer. */
function c1904_fin_pnl( $from, $to ) {
	$m      = c1904_fin_money( $from, $to );
	$washer = (int) round( $m['carwash']['washer_base'] * C1904_WASHER_SHARE );
	$exp    = array();
	$etot   = 0;
	foreach ( c1904_expenses_between( $from, $to ) as $e ) {
		if ( 'OK' !== $e->status ) {
			continue;
		}
		$exp[ $e->category ] = ( $exp[ $e->category ] ?? 0 ) + (int) $e->amount;
		$etot               += (int) $e->amount;
	}
	arsort( $exp );
	$cogs     = c1904_fin_cogs( $from, $to );
	$salaries = 0;
	$run_id   = null;
	if ( '01' === substr( $from, 8, 2 ) ) {
		global $wpdb;
		$run = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'pay_runs' ) . " WHERE period = %s AND status <> 'DRAFT'", substr( $from, 0, 7 ) ) ); // phpcs:ignore
		if ( $run ) {
			$salaries = (int) $run->total;
			$run_id   = (int) $run->id;
		}
	}
	$cw_after = $m['carwash']['total'] - $washer;
	return array(
		'money'       => $m,
		'washer'      => $washer,
		'cw_after'    => $cw_after,
		'cafe'        => $m['cafe']['total'],
		'expenses'    => $etot,
		'exp_by'      => $exp,
		'cogs'        => $cogs['cost'],
		'cogs_missing' => $cogs['missing'],
		'salaries'    => $salaries,
		'net'         => $cw_after + $m['cafe']['total'] - $cogs['cost'] - $etot - $salaries,
	);
}

/* ---------- Pieces ---------- */

function c1904_fin_nav() {
	$n = array();
	if ( current_user_can( 'c1904_cfo' ) ) {
		$n['fin_cockpit'] = array( 'Cockpit', 'spark' );
		$n['fin_today']   = array( 'Today', 'chart' );
	} else {
		$n['fin_today'] = array( 'Today', 'chart' );
		$n['fin_recon'] = array( 'Reconcile', 'check' );
	}
	$n['fin_expenses'] = array( 'Expenses', 'receipt' );
	$n['fin_payroll']  = array( 'Payroll', 'wallet' );
	$n['more']         = array( 'More', 'more' );
	return $n;
}

function c1904_fin_range_chips( $screen, $cur ) {
	$h = '<div class="ui-hscroll ui-ranges" role="navigation" aria-label="Period">';
	foreach ( c1904_fin_ranges() as $k => $r ) {
		$h .= '<a class="ui-chip' . ( $k === $cur ? ' is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( $screen, array( 'range' => $k ) ) ) . '">' . esc_html( $r[0] ) . '</a>';
	}
	return $h . '</div>';
}

/** Round chart of money by payment channel. Colours come from the app's theme variables so dark mode follows. */
function c1904_fin_donut( array $by, $total ) {
	$labels = c1904_payment_labels();
	$cols   = array( 'CASH' => 'var(--accent)', 'POS' => 'var(--deep)', 'TRANSFER' => 'var(--sun)', 'WALLET' => 'var(--mint)' );
	$r      = 15.9155; // circumference 100
	$h      = '<div class="fin-donut"><svg viewBox="0 0 42 42" role="img" aria-label="Money by payment channel"><circle cx="21" cy="21" r="' . $r . '" fill="none" stroke="var(--soft)" stroke-width="6"/>';
	$off    = 25;
	$legend = '';
	foreach ( $cols as $k => $col ) {
		$a = (int) ( $by[ $k ] ?? 0 );
		if ( $total > 0 && $a > 0 ) {
			$p  = $a / $total * 100;
			$h .= '<circle class="fin-donut__seg" cx="21" cy="21" r="' . $r . '" fill="none" stroke="' . $col . '" stroke-width="6" stroke-dasharray="' . round( $p, 3 ) . ' ' . round( 100 - $p, 3 ) . '" stroke-dashoffset="' . round( $off, 3 ) . '"/>';
			$off -= $p;
		}
		$legend .= '<li><i style="background:' . $col . '"></i><span>' . esc_html( c1904_label( $labels, $k ) ) . '<small>' . esc_html( c1904_naira( $a ) ) . '</small></span><b>' . ( $total > 0 ? (int) round( $a / $total * 100 ) : 0 ) . '%</b></li>';
	}
	$h .= '</svg><div class="fin-donut__mid"><small>Total</small><b>' . esc_html( c1904_naira( $total ) ) . '</b></div></div><ul class="fin-legend">' . $legend . '</ul>';
	return $h;
}

function c1904_fin_row( $label, $amount, $small = '', $cls = '' ) {
	return '<div class="fin-row ' . esc_attr( $cls ) . '"><span>' . esc_html( $label ) . ( $small ? '<small>' . esc_html( $small ) . '</small>' : '' ) . '</span><b>' . esc_html( ( $amount < 0 ? '-' : '' ) . c1904_naira( abs( $amount ) ) ) . '</b></div>';
}

/* ---------- Screens ---------- */

function c1904_staff_screen_fin_today() {
	c1904_fin_audit_view( 'fin_today' );
	$me                 = wp_get_current_user();
	list( $k, $l, $f, $t ) = c1904_fin_range();
	$m                  = c1904_fin_money( $f, $t );
	c1904_hello( $me, c1904_role_label( $me ) );
	echo c1904_fin_range_chips( 'fin_today', $k ); // phpcs:ignore
	$cash = (int) ( $m['by']['CASH'] ?? 0 );
	$sales = $m['carwash']['count'] + $m['cafe']['count'];
	echo '<div class="ui-stats fin-stats"><div class="ui-stat ui-stat--hero"><span>Money in, ' . esc_html( strtolower( $l ) ) . '</span><b data-count="' . (int) $m['total'] . '">' . esc_html( c1904_naira( $m['total'] ) ) . '</b><small>' . (int) $sales . ' ' . ( 1 === $sales ? 'sale' : 'sales' ) . ' across car wash and cafe</small></div>'; // phpcs:ignore
	echo c1904_stat_tile( 'Car Wash', $m['carwash']['total'], $m['carwash']['count'] . ' cars' ); // phpcs:ignore
	echo c1904_stat_tile( 'Cafe', $m['cafe']['total'], $m['cafe']['count'] . ' orders' ); // phpcs:ignore
	echo c1904_stat_tile( 'Cash to bank', $cash, 'Cash taken, to be counted' ); // phpcs:ignore
	echo c1904_stat_tile( 'Wallet spend', (int) ( $m['by']['WALLET'] ?? 0 ), 'Paid from customer wallets' ); // phpcs:ignore
	echo '</div>';
	echo '<div class="fin-grid"><section class="ui-sec"><div class="ui-sec__head"><h3>Money by channel</h3></div><div class="ui-card">' . c1904_fin_donut( $m['by'], $m['total'] ) . '</div></section>'; // phpcs:ignore
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>By business</h3></div><div class="ui-card">';
	foreach ( array( 'carwash' => 'Car Wash', 'cafe' => 'Cafe' ) as $u => $lab ) {
		$bar = $m['total'] > 0 ? max( 3, (int) round( $m[ $u ]['total'] / $m['total'] * 100 ) ) : 0;
		echo '<div class="ui-bars"><div class="ui-bar"><span>' . esc_html( $lab ) . ' <small>' . (int) $m[ $u ]['count'] . ' ' . ( 'carwash' === $u ? 'cars' : 'orders' ) . '</small></span><b>' . esc_html( c1904_naira( $m[ $u ]['total'] ) ) . '</b><i style="width:' . (int) $bar . '%"></i></div></div>'; // phpcs:ignore
	}
	echo '</div></section></div>';
	echo '<nav class="ui-menu" style="margin-top:16px">';
	$links = array( array( 'fin_pnl', 'spark', 'Profit and loss', array( 'range' => 'month' ) ), array( 'fin_recon', 'check', 'Reconcile and close days', array() ), array( 'fin_costs', 'cup', 'Cafe ingredient costs', array() ) );
	if ( current_user_can( 'c1904_cfo' ) ) {
		$links[] = array( 'fin_budgets', 'tag', 'Budgets', array() );
		$links[] = array( 'fin_audit', 'lock', 'Audit trail', array() );
	}
	foreach ( $links as $l ) {
		echo '<a href="' . esc_url( c1904_staff_link( $l[0], $l[3] ) ) . '">' . c1904_icon( $l[1] ) . '<span>' . esc_html( $l[2] ) . '</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	echo '</nav><p class="ui-fine">Voided sales are left out.</p>';
}

function c1904_staff_screen_fin_pnl() {
	c1904_fin_audit_view( 'fin_pnl' );
	list( $k, $l, $f, $t ) = c1904_fin_range();
	$p                  = c1904_fin_pnl( $f, $t );
	$m                  = $p['money'];
	echo c1904_fin_range_chips( 'fin_pnl', $k ); // phpcs:ignore
	$neg = $p['net'] < 0;
	echo '<div class="ui-stats fin-stats"><div class="ui-stat ui-stat--hero"><span>Net profit, ' . esc_html( strtolower( $l ) ) . '</span><b>' . esc_html( ( $neg ? '-' : '' ) . c1904_naira( abs( $p['net'] ) ) ) . '</b><small>' . esc_html( $f === $t ? mysql2date( 'j M Y', $f ) : mysql2date( 'j M', $f ) . ' to ' . mysql2date( 'j M Y', $t ) ) . '</small></div>'; // phpcs:ignore
	echo c1904_stat_tile( 'Money in', $m['total'], 'Both businesses' ); // phpcs:ignore
	echo c1904_stat_tile( 'Money out', $p['washer'] + $p['expenses'] + $p['cogs'] + $p['salaries'], 'Washers, expenses, ingredients, salaries' ); // phpcs:ignore
	echo '</div><div class="fin-grid">';
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Car Wash</h3></div><div class="ui-card fin-pnl">';
	echo c1904_fin_row( 'Takings', $m['carwash']['total'], $m['carwash']['count'] . ' cars' ); // phpcs:ignore
	echo c1904_fin_row( 'Washer pay (40%)', -$p['washer'], 'Washes with a washer named' ); // phpcs:ignore
	echo c1904_fin_row( 'After washers', $p['cw_after'], '', 'is-total' ); // phpcs:ignore
	echo '</div></section>';
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Cafe</h3></div><div class="ui-card fin-pnl">';
	echo c1904_fin_row( 'Takings', $m['cafe']['total'], $m['cafe']['count'] . ' orders' ); // phpcs:ignore
	echo c1904_fin_row( 'Ingredients', -$p['cogs'], $p['cogs_missing'] ? $p['cogs_missing'] . ' items sold have no cost entered' : 'From the costs you entered' ); // phpcs:ignore
	echo c1904_fin_row( 'After ingredients', $m['cafe']['total'] - $p['cogs'], '', 'is-total' ); // phpcs:ignore
	echo '</div></section></div>';
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Expenses</h3></div><div class="ui-card fin-pnl">';
	if ( ! $p['exp_by'] ) {
		echo '<div class="fin-note">No expenses in this period.</div>';
	}
	foreach ( $p['exp_by'] as $cat => $a ) {
		echo c1904_fin_row( $cat, -$a ); // phpcs:ignore
	}
	echo c1904_fin_row( 'Total expenses', -$p['expenses'], '', 'is-total' ); // phpcs:ignore
	echo '</div></section>';
	if ( $p['salaries'] ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Salaries</h3></div><div class="ui-card fin-pnl">' . c1904_fin_row( 'Salary run for ' . gmdate( 'F Y', strtotime( $f . ' 12:00:00' ) ), -$p['salaries'], 'From the monthly payroll' ) . '</div></section>'; // phpcs:ignore
	}
	echo '<section class="ui-sec"><div class="ui-card fin-pnl">' . c1904_fin_row( 'Net profit', $p['net'], 'After washers, ingredients, expenses and salaries', 'is-total is-net' ) . '</div></section>'; // phpcs:ignore
	echo '<p class="ui-fine">Expenses are not split by business yet, so they are taken off the total. Washer pay follows the weekly 40% rule. Salaries appear for a month once its run is submitted.</p>';
}

function c1904_staff_screen_fin_audit() {
	global $wpdb;
	$rows = $wpdb->get_results( 'SELECT * FROM ' . c1904_table( 'finance_audit' ) . ' ORDER BY id DESC LIMIT 100' ); // phpcs:ignore
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Audit trail</h3></div><div class="ui-list">';
	if ( ! $rows ) {
		echo c1904_empty( 'lock', 'Nothing yet', 'Every time someone opens a finance screen, it is recorded here. Nobody can edit or delete these lines.' ); // phpcs:ignore
	}
	foreach ( $rows as $r ) {
		echo '<div class="ui-item"><span class="ui-item__body"><b>' . esc_html( $r->user_name ) . '</b><small>' . esc_html( ucfirst( $r->action ) . ( $r->detail ? ': ' . str_replace( 'fin_', '', $r->detail ) : '' ) . ' · ' . mysql2date( 'j M, g:i a', $r->created_at ) ) . '</small></span></div>'; // phpcs:ignore
	}
	echo '</div></section><p class="ui-fine">Latest 100 entries. Nobody can edit or delete them.</p>';
}

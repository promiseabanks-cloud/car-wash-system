<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Finance operations (0.20.0): daily cash reconciliation and day close, expense review with the CFO limit,
 * cafe ingredient costs, budgets, the CFO cockpit and a monthly pack email.
 *
 * Own tables and own migration (site option c1904_fin2_db) so the shared db.php is not touched.
 * - Accountant, CFO, CEO, super admin (c1904_finance): reconcile days, review expenses, set cafe costs.
 * - CFO, CEO, super admin (c1904_cfo): cockpit, budgets, reopen a closed day, approve large expenses.
 */

/* ---------- Migration ---------- */

add_action( 'plugins_loaded', 'c1904_fin2_migrate', 30 );

function c1904_fin2_migrate() {
	if ( '1' === (string) get_site_option( 'c1904_fin2_db', '' ) ) {
		return;
	}
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'finance_days' ) . " (
		day date NOT NULL,
		cash_expected bigint(20) NOT NULL DEFAULT 0,
		cash_counted bigint(20) NULL,
		pos_expected bigint(20) NOT NULL DEFAULT 0,
		pos_settled bigint(20) NULL,
		transfer_expected bigint(20) NOT NULL DEFAULT 0,
		transfer_confirmed bigint(20) NULL,
		note varchar(255) NOT NULL DEFAULT '',
		status varchar(8) NOT NULL DEFAULT 'OPEN',
		closed_by bigint(20) unsigned NOT NULL DEFAULT 0,
		closed_at datetime NULL,
		updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
		updated_at datetime NULL,
		PRIMARY KEY  (day)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'finance_exp_review' ) . " (
		expense_id bigint(20) unsigned NOT NULL,
		status varchar(10) NOT NULL DEFAULT 'NEW',
		note varchar(255) NOT NULL DEFAULT '',
		reviewed_by bigint(20) unsigned NOT NULL DEFAULT 0,
		reviewed_at datetime NULL,
		PRIMARY KEY  (expense_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'finance_item_costs' ) . " (
		item_id bigint(20) unsigned NOT NULL,
		cost bigint(20) NOT NULL DEFAULT 0,
		updated_at datetime NULL,
		PRIMARY KEY  (item_id)
		) $c;"
	);
	if ( false === get_site_option( 'c1904_fin_review_from', false ) ) {
		// Expenses logged before today were already seen by the managers; only new ones go to review.
		update_site_option( 'c1904_fin_review_from', (int) $wpdb->get_var( 'SELECT MAX(id) FROM ' . c1904_table( 'expenses' ) ) ); // phpcs:ignore
	}
	update_site_option( 'c1904_fin2_db', '1' );
}

/* ---------- Day reconciliation ---------- */

function c1904_fin_day( $date ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'finance_days' ) . ' WHERE day = %s', $date ) ); // phpcs:ignore
}

/** What the system says should have come in on a day: cash, POS and transfer. */
function c1904_fin_day_expected( $date ) {
	$m = c1904_fin_money( $date, $date );
	return array(
		'cash'     => (int) ( $m['by']['CASH'] ?? 0 ),
		'pos'      => (int) ( $m['by']['POS'] ?? 0 ),
		'transfer' => (int) ( $m['by']['TRANSFER'] ?? 0 ),
		'total'    => (int) $m['total'],
	);
}

function c1904_fin_num( $v ) {
	$v = preg_replace( '/[^0-9]/', '', (string) $v );
	return '' === $v ? null : (int) $v;
}

function c1904_fin_day_save( $date, array $post, $by, $close ) {
	global $wpdb;
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $date > c1904_today() ) {
		return new WP_Error( 'c1904_fin', 'Pick a day that has already started.' );
	}
	$row = c1904_fin_day( $date );
	if ( $row && 'CLOSED' === $row->status ) {
		return new WP_Error( 'c1904_fin', 'That day is closed. Only the CFO can reopen it.' );
	}
	$exp   = c1904_fin_day_expected( $date );
	$cash  = c1904_fin_num( $post['cash_counted'] ?? '' );
	$pos   = c1904_fin_num( $post['pos_settled'] ?? '' );
	$tr    = c1904_fin_num( $post['transfer_confirmed'] ?? '' );
	$note  = sanitize_text_field( $post['note'] ?? '' );
	$data  = array(
		'day'                => $date,
		'cash_expected'      => $exp['cash'],
		'cash_counted'       => $cash,
		'pos_expected'       => $exp['pos'],
		'pos_settled'        => $pos,
		'transfer_expected'  => $exp['transfer'],
		'transfer_confirmed' => $tr,
		'note'               => $note,
		'status'             => 'OPEN',
		'updated_by'         => (int) $by,
		'updated_at'         => current_time( 'mysql' ),
	);
	if ( $close ) {
		if ( null === $cash ) {
			return new WP_Error( 'c1904_fin', 'Enter the cash you counted first.' );
		}
		if ( $exp['pos'] > 0 && null === $pos ) {
			return new WP_Error( 'c1904_fin', 'Enter the POS settlement you received (0 if none yet).' );
		}
		if ( $exp['transfer'] > 0 && null === $tr ) {
			return new WP_Error( 'c1904_fin', 'Enter the transfers you confirmed in the bank (0 if none).' );
		}
		$off = ( $cash - $exp['cash'] ) || ( ( $pos ?? $exp['pos'] ) - $exp['pos'] ) || ( ( $tr ?? $exp['transfer'] ) - $exp['transfer'] );
		if ( $off && '' === $note ) {
			return new WP_Error( 'c1904_fin', 'Something does not match. Say why in the note before closing.' );
		}
		$data['status']    = 'CLOSED';
		$data['closed_by'] = (int) $by;
		$data['closed_at'] = current_time( 'mysql' );
	}
	$wpdb->replace( c1904_table( 'finance_days' ), $data ); // phpcs:ignore
	c1904_fin_audit( $close ? 'day closed' : 'day saved', $date . ' · cash counted ' . ( null === $cash ? '-' : c1904_naira( $cash ) ) . ' vs ' . c1904_naira( $exp['cash'] ) );
	return $close ? mysql2date( 'j M', $date ) . ' is closed.' : 'Saved. You can come back and close the day later.';
}

function c1904_fin_day_reopen( $date, $by ) {
	global $wpdb;
	$row = c1904_fin_day( $date );
	if ( ! current_user_can( 'c1904_cfo' ) ) {
		return new WP_Error( 'c1904_fin', 'Only the CFO or CEO can reopen a day.' );
	}
	if ( ! $row || 'CLOSED' !== $row->status ) {
		return new WP_Error( 'c1904_fin', 'That day is not closed.' );
	}
	$wpdb->update( c1904_table( 'finance_days' ), array( 'status' => 'OPEN', 'updated_by' => (int) $by, 'updated_at' => current_time( 'mysql' ) ), array( 'day' => $date ) );
	c1904_fin_audit( 'day reopened', $date );
	return mysql2date( 'j M', $date ) . ' is open again.';
}

/** Days in the last $n (not counting today) that had takings but were never closed. */
function c1904_fin_unclosed_days( $n = 7 ) {
	$out = array();
	for ( $i = 1; $i <= $n; $i++ ) {
		$d = gmdate( 'Y-m-d', strtotime( c1904_today() . ' -' . $i . ' days' ) );
		$r = c1904_fin_day( $d );
		if ( $r && 'CLOSED' === $r->status ) {
			continue;
		}
		if ( c1904_fin_day_expected( $d )['total'] > 0 ) {
			$out[] = $d;
		}
	}
	return $out;
}

/* ---------- Expense review ---------- */

function c1904_fin_exp_review( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'finance_exp_review' ) . ' WHERE expense_id = %d', $id ) ); // phpcs:ignore
}

/** NEW, QUERIED, CFO (waiting for the CFO), APPROVED. Old expenses count as approved. */
function c1904_fin_exp_status( $e ) {
	$r = c1904_fin_exp_review( $e->id );
	if ( $r ) {
		return $r->status;
	}
	return (int) $e->id <= (int) get_site_option( 'c1904_fin_review_from', 0 ) ? 'APPROVED' : 'NEW';
}

function c1904_fin_exp_set( $id, $status, $by, $note = '' ) {
	global $wpdb;
	$wpdb->replace( c1904_table( 'finance_exp_review' ), array( 'expense_id' => (int) $id, 'status' => $status, 'note' => mb_substr( $note, 0, 255 ), 'reviewed_by' => (int) $by, 'reviewed_at' => current_time( 'mysql' ) ) ); // phpcs:ignore
}

function c1904_fin_exp_approve( $id, $by ) {
	$e = c1904_get_expense( $id );
	if ( ! $e || 'OK' !== $e->status ) {
		return new WP_Error( 'c1904_fin', 'That expense was voided or is missing.' );
	}
	if ( (int) $e->recorded_by === (int) $by ) {
		return new WP_Error( 'c1904_fin', 'You cannot approve an expense you logged yourself.' );
	}
	$st = c1904_fin_exp_status( $e );
	if ( 'CFO' === $st && ! current_user_can( 'c1904_cfo' ) ) {
		return new WP_Error( 'c1904_fin', 'This one is over the limit and needs the CFO.' );
	}
	if ( 'APPROVED' === $st ) {
		return 'Already approved.';
	}
	if ( (int) $e->amount > c1904_pay_limit() && ! current_user_can( 'c1904_cfo' ) ) {
		c1904_fin_exp_set( $id, 'CFO', $by, '' );
		c1904_fin_audit( 'expense sent to CFO', $e->category . ' · ' . c1904_naira( $e->amount ) );
		return 'Over ' . c1904_naira( c1904_pay_limit() ) . ', so it now waits for the CFO.';
	}
	c1904_fin_exp_set( $id, 'APPROVED', $by, '' );
	c1904_fin_audit( 'expense approved', $e->category . ' · ' . c1904_naira( $e->amount ) );
	return 'Approved.';
}

function c1904_fin_exp_query( $id, $by, $note ) {
	$e    = c1904_get_expense( $id );
	$note = sanitize_text_field( $note );
	if ( ! $e || 'OK' !== $e->status ) {
		return new WP_Error( 'c1904_fin', 'That expense was voided or is missing.' );
	}
	if ( '' === $note ) {
		return new WP_Error( 'c1904_fin', 'Say what you want explained.' );
	}
	c1904_fin_exp_set( $id, 'QUERIED', $by, $note );
	c1904_fin_audit( 'expense queried', $e->category . ' · ' . c1904_naira( $e->amount ) . ' · ' . $note );
	return 'Marked as queried.';
}

/* ---------- Cafe ingredient costs ---------- */

function c1904_fin_costs() {
	global $wpdb;
	$out = array();
	foreach ( (array) $wpdb->get_results( 'SELECT item_id, cost FROM ' . c1904_table( 'finance_item_costs' ) ) as $r ) { // phpcs:ignore
		$out[ (int) $r->item_id ] = (int) $r->cost;
	}
	return $out;
}

function c1904_fin_costs_save( array $costs ) {
	global $wpdb;
	$n = 0;
	foreach ( $costs as $id => $v ) {
		$id = (int) $id;
		$v  = c1904_fin_num( $v );
		if ( $id < 1 || ! c1904_cafe_item( $id ) ) {
			continue;
		}
		if ( null === $v ) {
			$wpdb->delete( c1904_table( 'finance_item_costs' ), array( 'item_id' => $id ) );
			continue;
		}
		$wpdb->replace( c1904_table( 'finance_item_costs' ), array( 'item_id' => $id, 'cost' => $v, 'updated_at' => current_time( 'mysql' ) ) ); // phpcs:ignore
		$n++;
	}
	c1904_fin_audit( 'cafe costs saved', $n . ' items' );
	return 'Saved costs for ' . $n . ' ' . ( 1 === $n ? 'item' : 'items' ) . '.';
}

/** Ingredient cost of the cafe orders sold between two dates (items with no cost entered count as zero). */
function c1904_fin_cogs( $from, $to ) {
	$costs = c1904_fin_costs();
	$tot   = 0;
	$miss  = 0;
	foreach ( c1904_cafe_orders_between( $from, $to ) as $o ) {
		if ( 'OK' !== $o->status ) {
			continue;
		}
		foreach ( c1904_cafe_lines( $o ) as $l ) {
			$id = (int) ( $l['id'] ?? 0 );
			if ( isset( $costs[ $id ] ) ) {
				$tot += $costs[ $id ] * (int) ( $l['qty'] ?? 1 );
			} else {
				$miss += (int) ( $l['qty'] ?? 1 );
			}
		}
	}
	return array( 'cost' => $tot, 'missing' => $miss );
}

/* ---------- Budgets ---------- */

function c1904_fin_budgets() {
	$b = get_site_option( 'c1904_fin_budgets', array() );
	return is_array( $b ) ? array_map( 'intval', $b ) : array();
}

/* ---------- Form handling ---------- */

add_action( 'init', 'c1904_fin_ops_handle_post', 9 );

function c1904_fin_ops_handle_post() {
	if ( ! c1904_is_staff_site() || ! is_user_logged_in() || ! current_user_can( 'c1904_finance' ) ) {
		return;
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_staff_action'] ) ) {
		return;
	}
	$action = sanitize_key( $_POST['c1904_staff_action'] );
	if ( 0 !== strpos( $action, 'fin_' ) ) {
		return;
	}
	$_POST['c1904_staff_action'] = '';
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904s_' . $action ) ) {
		c1904_flash( 'Your session expired. Please try again.', 'error' );
		return;
	}
	$post = wp_unslash( $_POST );
	$me   = get_current_user_id();
	$back = function ( $screen, $args, $r ) {
		c1904_redirect_with( c1904_staff_link( $screen, $args ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
	};
	$date = sanitize_text_field( $post['date'] ?? '' );
	switch ( $action ) {
		case 'fin_day_save':
		case 'fin_day_close':
			$back( 'fin_recon', array( 'date' => $date ), c1904_fin_day_save( $date, $post, $me, 'fin_day_close' === $action ) );
			break;
		case 'fin_day_reopen':
			$back( 'fin_recon', array( 'date' => $date ), c1904_fin_day_reopen( $date, $me ) );
			break;
		case 'fin_exp_approve':
			$back( 'fin_expenses', array( 'f' => sanitize_key( $post['f'] ?? '' ) ), c1904_fin_exp_approve( (int) ( $post['expense_id'] ?? 0 ), $me ) );
			break;
		case 'fin_exp_query':
			$back( 'fin_expenses', array( 'f' => sanitize_key( $post['f'] ?? '' ) ), c1904_fin_exp_query( (int) ( $post['expense_id'] ?? 0 ), $me, $post['note'] ?? '' ) );
			break;
		case 'fin_costs_save':
			$back( 'fin_costs', array(), c1904_fin_costs_save( (array) ( $post['cost'] ?? array() ) ) );
			break;
		case 'fin_budget_save':
			if ( ! current_user_can( 'c1904_cfo' ) ) {
				$back( 'fin_today', array(), new WP_Error( 'c1904_fin', 'Only the CFO or CEO can set budgets.' ) );
				break;
			}
			$b = array();
			foreach ( (array) ( $post['budget'] ?? array() ) as $cat => $v ) {
				$v = c1904_fin_num( $v );
				if ( $v ) {
					$b[ sanitize_text_field( $cat ) ] = $v;
				}
			}
			update_site_option( 'c1904_fin_budgets', $b );
			c1904_fin_audit( 'budgets saved', count( $b ) . ' categories' );
			$back( 'fin_budgets', array(), 'Budgets saved.' );
			break;
	}
}

function c1904_fin_form( $action, $inner, $extra = '', $confirm = '' ) {
	return '<form method="post" class="ui-form" ' . ( $confirm ? 'data-confirm="' . esc_attr( $confirm ) . '" data-confirm-title="Please confirm" data-confirm-ok="Yes, continue"' : 'data-busy' ) . '>' . c1904_s_nonce( $action ) . $extra . $inner . '</form>';
}

function c1904_fin_pill( $text, $kind = 'ok' ) {
	$cls = array( 'ok' => 'ui-status--ok', 'warn' => 'ui-status--looking', 'bad' => 'ui-status--new' )[ $kind ] ?? '';
	return '<span class="ui-status ' . esc_attr( $cls ) . '">' . esc_html( $text ) . '</span>';
}

function c1904_fin_signed( $n ) {
	return ( $n < 0 ? '-' : ( $n > 0 ? '+' : '' ) ) . c1904_naira( abs( $n ) );
}

/* ---------- Screens: reconcile ---------- */

function c1904_staff_screen_fin_recon() {
	c1904_fin_audit_view( 'fin_recon' );
	$date = sanitize_text_field( wp_unslash( $_GET['date'] ?? c1904_today() ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $date > c1904_today() ) {
		$date = c1904_today();
	}
	$exp    = c1904_fin_day_expected( $date );
	$row    = c1904_fin_day( $date );
	$closed = $row && 'CLOSED' === $row->status;
	$prev   = gmdate( 'Y-m-d', strtotime( $date . ' -1 day' ) );
	$next   = gmdate( 'Y-m-d', strtotime( $date . ' +1 day' ) );
	echo '<div class="ui-hscroll ui-ranges"><a class="ui-chip" href="' . esc_url( c1904_staff_link( 'fin_recon', array( 'date' => $prev ) ) ) . '">&lsaquo; ' . esc_html( mysql2date( 'j M', $prev ) ) . '</a><span class="ui-chip is-on">' . esc_html( mysql2date( 'D j M', $date ) ) . '</span>' . ( $next <= c1904_today() ? '<a class="ui-chip" href="' . esc_url( c1904_staff_link( 'fin_recon', array( 'date' => $next ) ) ) . '">' . esc_html( mysql2date( 'j M', $next ) ) . ' &rsaquo;</a>' : '' ) . '</div>'; // phpcs:ignore
	echo '<div class="ui-stats fin-stats"><div class="ui-stat ui-stat--hero"><span>Takings, ' . esc_html( mysql2date( 'D j M', $date ) ) . '</span><b data-count="' . (int) $exp['total'] . '">' . esc_html( c1904_naira( $exp['total'] ) ) . '</b><small>' . ( $closed ? 'Day closed ' . esc_html( mysql2date( 'j M, g:i a', $row->closed_at ) ) : 'Day open' ) . '</small></div></div>'; // phpcs:ignore
	$v  = function ( $k ) use ( $row ) {
		return $row && null !== $row->$k ? (int) $row->$k : '';
	};
	$rows = array(
		array( 'Cash', 'cash_counted', $exp['cash'], 'Cash you counted in the till' ),
		array( 'POS', 'pos_settled', $exp['pos'], 'POS money received or settled' ),
		array( 'Bank transfers', 'transfer_confirmed', $exp['transfer'], 'Transfers you saw in the bank' ),
	);
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Match the money</h3></div><div class="ui-card">';
	$f = '';
	foreach ( $rows as $r ) {
		list( $lab, $key, $expected, $hint ) = $r;
		$got  = $row && null !== $row->$key ? (int) $row->$key : null;
		$diff = null === $got ? '' : ( $got === $expected ? c1904_fin_pill( 'Matches' ) : c1904_fin_pill( c1904_fin_signed( $got - $expected ), $got < $expected ? 'bad' : 'warn' ) );
		$f   .= '<div class="fin-row"><span>' . esc_html( $lab ) . '<small>System says ' . esc_html( c1904_naira( $expected ) ) . '</small></span>' . $diff . '</div>';
		$f   .= '<label class="ui-field"><span>' . esc_html( $hint ) . ' (₦)</span><input type="text" inputmode="numeric" name="' . esc_attr( $key ) . '" value="' . esc_attr( '' === $v( $key ) ? '' : number_format( (int) $v( $key ) ) ) . '"' . ( $closed ? ' readonly' : '' ) . '></label>';
	}
	$f .= '<label class="ui-field"><span>Note, needed if something does not match</span><input type="text" name="note" value="' . esc_attr( $row ? $row->note : '' ) . '"' . ( $closed ? ' readonly' : '' ) . '></label>';
	$extra = '<input type="hidden" name="date" value="' . esc_attr( $date ) . '">';
	if ( $closed ) {
		echo $f . '</div>'; // phpcs:ignore
		if ( current_user_can( 'c1904_cfo' ) ) {
			echo c1904_fin_form( 'fin_day_reopen', '<button class="ui-btn ui-btn--block ui-btn--ghost">Reopen this day</button>', $extra, 'Reopen this day so it can be changed?' ); // phpcs:ignore
		} else {
			echo '<p class="ui-fine">This day is closed. Only the CFO or CEO can reopen it.</p>';
		}
	} else {
		$f .= '<button class="ui-btn ui-btn--block ui-btn--ghost" name="c1904_staff_action" value="fin_day_save" formnovalidate>Save for later</button>';
		echo c1904_fin_form( 'fin_day_close', $f . '<button class="ui-btn ui-btn--block">Close the day</button>', $extra ) . '</div>'; // phpcs:ignore
	}
	echo '</section>';

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Last 14 days</h3></div><div class="ui-list">';
	for ( $i = 0; $i < 14; $i++ ) {
		$d  = gmdate( 'Y-m-d', strtotime( c1904_today() . ' -' . $i . ' days' ) );
		$r  = c1904_fin_day( $d );
		$ex = c1904_fin_day_expected( $d );
		if ( $ex['total'] <= 0 && ! $r ) {
			continue;
		}
		$st = $r && 'CLOSED' === $r->status ? ( ( $r->cash_counted - $r->cash_expected ) < 0 ? c1904_fin_pill( 'Cash short ' . c1904_naira( $r->cash_expected - $r->cash_counted ), 'bad' ) : c1904_fin_pill( 'Closed' ) ) : ( $d === c1904_today() ? c1904_fin_pill( 'Open', 'warn' ) : c1904_fin_pill( 'Not closed', 'bad' ) );
		echo '<a class="ui-item" href="' . esc_url( c1904_staff_link( 'fin_recon', array( 'date' => $d ) ) ) . '"><span class="ui-item__body"><b>' . esc_html( mysql2date( 'D j M', $d ) ) . '</b><small>' . esc_html( c1904_naira( $ex['total'] ) ) . ' taken</small></span>' . $st . '</a>'; // phpcs:ignore
	}
	echo '</div></section>';
}

/* ---------- Screens: expense review ---------- */

function c1904_staff_screen_fin_expenses() {
	c1904_fin_audit_view( 'fin_expenses' );
	$f      = sanitize_key( $_GET['f'] ?? 'review' ); // phpcs:ignore WordPress.Security.NonceVerification
	$f      = in_array( $f, array( 'review', 'cfo', 'all' ), true ) ? $f : 'review';
	$t      = c1904_today();
	$from   = 'all' === $f ? gmdate( 'Y-m-01', strtotime( $t . ' -60 days' ) ) : gmdate( 'Y-m-01', strtotime( $t . ' -90 days' ) );
	$all    = array_filter( c1904_expenses_between( $from, $t ), fn( $e ) => 'OK' === $e->status );
	$rows   = array();
	$counts = array( 'review' => 0, 'cfo' => 0 );
	foreach ( $all as $e ) {
		$st = c1904_fin_exp_status( $e );
		if ( in_array( $st, array( 'NEW', 'QUERIED', 'CFO' ), true ) ) {
			$counts['review']++;
		}
		if ( 'CFO' === $st ) {
			$counts['cfo']++;
		}
		if ( 'all' === $f || ( 'cfo' === $f && 'CFO' === $st ) || ( 'review' === $f && in_array( $st, array( 'NEW', 'QUERIED', 'CFO' ), true ) ) ) {
			$rows[] = array( $e, $st );
		}
	}
	echo '<div class="ui-hscroll ui-ranges">';
	foreach ( array( 'review' => 'To review (' . $counts['review'] . ')', 'cfo' => 'Waiting for CFO (' . $counts['cfo'] . ')', 'all' => 'All' ) as $k => $l ) {
		echo '<a class="ui-chip' . ( $k === $f ? ' is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'fin_expenses', array( 'f' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
	}
	echo '</div><section class="ui-sec"><div class="ui-sec__head"><h3>Expenses</h3></div><div class="ui-list">';
	if ( ! $rows ) {
		echo c1904_empty( 'receipt', 'Nothing here', 'New expenses logged by managers show up here to be approved.' ); // phpcs:ignore
	}
	$me = get_current_user_id();
	foreach ( $rows as $r ) {
		list( $e, $st ) = $r;
		$who = get_userdata( $e->recorded_by );
		$rev = c1904_fin_exp_review( $e->id );
		$big = (int) $e->amount > c1904_pay_limit();
		$pill = array( 'NEW' => c1904_fin_pill( 'New', 'warn' ), 'QUERIED' => c1904_fin_pill( 'Queried', 'bad' ), 'CFO' => c1904_fin_pill( 'Needs CFO', 'warn' ), 'APPROVED' => c1904_fin_pill( 'Approved' ) )[ $st ] ?? '';
		echo '<div class="ui-item"><span class="ui-item__body"><b>' . esc_html( $e->category . ( $e->item ? ' · ' . $e->item : '' ) ) . '</b><small>' . esc_html( mysql2date( 'j M', $e->spent_on ) . ' · ' . ( $who ? $who->display_name : 'Staff' ) . ( $big ? ' · over the CFO limit' : '' ) . ( $rev && $rev->note ? ' · ' . $rev->note : '' ) ) . '</small>';
		if ( $e->proof_url ) {
			echo '<a class="ui-link" href="' . esc_url( $e->proof_url ) . '" target="_blank" rel="noopener">See proof</a>';
		}
		$can = 'APPROVED' !== $st && (int) $e->recorded_by !== $me && ( 'CFO' !== $st || current_user_can( 'c1904_cfo' ) );
		if ( $can ) {
			$x = '<input type="hidden" name="expense_id" value="' . (int) $e->id . '"><input type="hidden" name="f" value="' . esc_attr( $f ) . '">';
			echo '<div class="ui-roleform">' . c1904_fin_form( 'fin_exp_approve', '<button class="ui-btn ui-btn--sm">Approve</button>', $x ) . '</div>'; // phpcs:ignore
			echo '<details class="ui-more"><summary>Ask a question</summary>' . c1904_fin_form( 'fin_exp_query', '<label class="ui-field"><span>What should they explain?</span><input type="text" name="note" required></label><button class="ui-btn ui-btn--sm ui-btn--ghost">Mark as queried</button>', $x ) . '</details>'; // phpcs:ignore
		}
		echo '</span><span style="text-align:right"><b>' . esc_html( c1904_naira( $e->amount ) ) . '</b><br>' . $pill . '</span></div>'; // phpcs:ignore
	}
	echo '</div></section><p class="ui-fine">Expenses over ' . esc_html( c1904_naira( c1904_pay_limit() ) ) . ' need the CFO. Nobody approves an expense they logged themselves. Expenses from before this review started count as approved.</p>';
}

/* ---------- Screens: cafe costs, budgets ---------- */

function c1904_staff_screen_fin_costs() {
	c1904_fin_audit_view( 'fin_costs' );
	$costs = c1904_fin_costs();
	$items = c1904_cafe_items();
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Ingredient cost per item</h3></div><div class="ui-card">';
	if ( ! $items ) {
		echo c1904_empty( 'cup', 'No cafe items yet', 'Add the menu first.' ); // phpcs:ignore
		echo '</div></section>';
		return;
	}
	$f = '';
	foreach ( $items as $it ) {
		$c   = $costs[ (int) $it->id ] ?? null;
		$mg  = ( null !== $c && (int) $it->price > 0 ) ? (int) round( ( (int) $it->price - $c ) / (int) $it->price * 100 ) : null;
		$f  .= '<label class="ui-field"><span>' . esc_html( $it->name ) . ' <small>sells at ' . esc_html( (int) $it->price > 0 ? c1904_naira( $it->price ) : 'no price yet' ) . ( null !== $mg ? ' · margin ' . (int) $mg . '%' : '' ) . '</small></span><input type="text" inputmode="numeric" name="cost[' . (int) $it->id . ']" value="' . esc_attr( null === $c ? '' : number_format( $c ) ) . '" placeholder="Cost to make (₦)"></label>';
	}
	echo c1904_fin_form( 'fin_costs_save', $f . '<button class="ui-btn ui-btn--block">Save costs</button>' ) . '</div><p class="ui-fine">Type what one serving costs you in ingredients. Cafe profit then shows takings minus these costs. Leave blank if unknown.</p></section>'; // phpcs:ignore
}

function c1904_staff_screen_fin_budgets() {
	c1904_fin_audit_view( 'fin_budgets' );
	$b   = c1904_fin_budgets();
	$cats = c1904_expense_categories();
	foreach ( array_keys( $b ) as $k ) {
		if ( ! in_array( $k, $cats, true ) ) {
			$cats[] = $k;
		}
	}
	$f = '';
	foreach ( $cats as $c ) {
		$f .= '<label class="ui-field"><span>' . esc_html( $c ) . ' per month (₦)</span><input type="text" inputmode="numeric" name="budget[' . esc_attr( $c ) . ']" value="' . esc_attr( isset( $b[ $c ] ) ? number_format( $b[ $c ] ) : '' ) . '"></label>';
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Monthly budgets</h3></div><div class="ui-card">' . c1904_fin_form( 'fin_budget_save', $f . '<button class="ui-btn ui-btn--block">Save budgets</button>' ) . '</div><p class="ui-fine">The cockpit shows spending against these each month. Leave a category blank for no budget.</p></section>'; // phpcs:ignore
}

/* ---------- CFO cockpit ---------- */

/** The same stretch of last month as this month so far, for a fair comparison. */
function c1904_fin_prev_range() {
	$t     = c1904_today();
	$day   = (int) gmdate( 'j', strtotime( $t ) );
	$first = gmdate( 'Y-m-01', strtotime( 'first day of last month', strtotime( $t ) ) );
	$dim   = (int) gmdate( 't', strtotime( $first ) );
	return array( $first, gmdate( 'Y-m-', strtotime( $first ) ) . sprintf( '%02d', min( $day, $dim ) ) );
}

function c1904_fin_flags() {
	global $wpdb;
	$flags = array();
	$un    = c1904_fin_unclosed_days( 7 );
	if ( $un ) {
		$flags[] = array( count( $un ) . ' ' . ( 1 === count( $un ) ? 'day' : 'days' ) . ' not reconciled this week', 'bad', c1904_staff_link( 'fin_recon', array( 'date' => $un[0] ) ) );
	}
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'finance_days' ) . " WHERE status = 'CLOSED' AND day >= %s AND cash_counted < cash_expected ORDER BY day DESC LIMIT 3", gmdate( 'Y-m-d', strtotime( c1904_today() . ' -14 days' ) ) ) ) as $r ) { // phpcs:ignore
		$flags[] = array( 'Cash short ' . c1904_naira( $r->cash_expected - $r->cash_counted ) . ' on ' . mysql2date( 'j M', $r->day ), 'warn', c1904_staff_link( 'fin_recon', array( 'date' => $r->day ) ) );
	}
	$t    = c1904_today();
	$m0   = gmdate( 'Y-m-01', strtotime( $t ) );
	$p    = c1904_fin_prev_range();
	$now  = array();
	$then = array();
	foreach ( c1904_expenses_between( $m0, $t ) as $e ) {
		if ( 'OK' === $e->status ) {
			$now[ $e->category ] = ( $now[ $e->category ] ?? 0 ) + (int) $e->amount;
		}
	}
	foreach ( c1904_expenses_between( $p[0], $p[1] ) as $e ) {
		if ( 'OK' === $e->status ) {
			$then[ $e->category ] = ( $then[ $e->category ] ?? 0 ) + (int) $e->amount;
		}
	}
	foreach ( $now as $cat => $a ) {
		$b = $then[ $cat ] ?? 0;
		if ( $b > 0 && $a > $b * 1.3 && $a - $b > 5000 ) {
			$flags[] = array( $cat . ' is up ' . (int) round( ( $a / $b - 1 ) * 100 ) . '% on the same days last month', 'warn', c1904_staff_link( 'fin_pnl', array( 'range' => 'month' ) ) );
		}
	}
	foreach ( c1904_fin_budgets() as $cat => $bud ) {
		if ( $bud > 0 && ( $now[ $cat ] ?? 0 ) > $bud ) {
			$flags[] = array( $cat . ' is over budget (' . c1904_naira( $now[ $cat ] ) . ' of ' . c1904_naira( $bud ) . ')', 'bad', c1904_staff_link( 'fin_budgets' ) );
		}
	}
	$w = $wpdb->get_row( $wpdb->prepare( 'SELECT COUNT(*) AS n, SUM(status <> %s) AS v FROM ' . c1904_table( 'washes' ) . ' WHERE created_at >= %s', 'OK', $m0 . ' 00:00:00' ) ); // phpcs:ignore
	if ( $w && (int) $w->n >= 20 && (int) $w->v / (int) $w->n > 0.1 ) {
		$flags[] = array( (int) round( (int) $w->v / (int) $w->n * 100 ) . '% of washes this month were voided', 'warn', '' );
	}
	return $flags;
}

function c1904_staff_screen_fin_cockpit() {
	c1904_fin_audit_view( 'fin_cockpit' );
	$me   = wp_get_current_user();
	$t    = c1904_today();
	$m0   = gmdate( 'Y-m-01', strtotime( $t ) );
	$p    = c1904_fin_pnl( $m0, $t );
	$pr   = c1904_fin_prev_range();
	$pp   = c1904_fin_pnl( $pr[0], $pr[1] );
	$day  = (int) gmdate( 'j', strtotime( $t ) );
	$dim  = (int) gmdate( 't', strtotime( $t ) );
	c1904_hello( $me, c1904_role_label( $me ) );
	$rev  = $p['money']['total'];
	$neg  = $p['net'] < 0;
	echo '<div class="ui-stats fin-stats"><div class="ui-stat ui-stat--hero"><span>Net profit, ' . esc_html( gmdate( 'F', strtotime( $t ) ) ) . ' so far</span><b>' . esc_html( ( $neg ? '-' : '' ) . c1904_naira( abs( $p['net'] ) ) ) . '</b>' . c1904_delta( $p['net'], $pp['net'], 'same days last month' ) . '</div>'; // phpcs:ignore
	echo c1904_stat_tile( 'Revenue', $rev, 'Month to date' ); // phpcs:ignore
	echo c1904_stat_tile( 'Costs', $p['washer'] + $p['expenses'] + $p['cogs'] + $p['salaries'], 'Washers, expenses, ingredients, salaries' ); // phpcs:ignore
	echo c1904_stat_tile( 'Expected by month end', $day > 0 ? (int) round( $rev / $day * $dim ) : 0, 'If sales keep this pace' ); // phpcs:ignore
	$bank = (int) ( $p['money']['by']['CASH'] ?? 0 );
	echo c1904_stat_tile( 'Cash taken', $bank, 'This month' ); // phpcs:ignore
	echo '</div>';

	// Waiting for the CFO.
	$wait = array();
	foreach ( c1904_pay_runs() as $r ) {
		if ( 'PENDING' === $r->status ) {
			$wait[] = array( gmdate( 'F Y', strtotime( $r->period . '-01' ) ) . ' salary run', c1904_naira( $r->total ), c1904_staff_link( 'fin_run', array( 'run' => $r->id ) ) );
		}
	}
	foreach ( c1904_expenses_between( gmdate( 'Y-m-01', strtotime( $t . ' -90 days' ) ), $t ) as $e ) {
		if ( 'OK' === $e->status && 'CFO' === c1904_fin_exp_status( $e ) ) {
			$wait[] = array( $e->category . ( $e->item ? ' · ' . $e->item : '' ), c1904_naira( $e->amount ), c1904_staff_link( 'fin_expenses', array( 'f' => 'cfo' ) ) );
		}
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Waiting for your approval</h3></div><div class="ui-list">';
	if ( ! $wait ) {
		echo c1904_empty( 'check', 'All clear', 'Nothing is waiting for you.' ); // phpcs:ignore
	}
	foreach ( $wait as $w ) {
		echo '<a class="ui-item" href="' . esc_url( $w[2] ) . '"><span class="ui-item__body"><b>' . esc_html( $w[0] ) . '</b></span><b>' . esc_html( $w[1] ) . '</b></a>'; // phpcs:ignore
	}
	echo '</div></section>';

	// Profit by business.
	$cw = $p['cw_after'];
	$cf = $p['cafe'] - $p['cogs'];
	$cwm = $p['money']['carwash']['total'] > 0 ? (int) round( $cw / $p['money']['carwash']['total'] * 100 ) : 0;
	$cfm = $p['cafe'] > 0 ? (int) round( $cf / $p['cafe'] * 100 ) : 0;
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Profit by business</h3></div><div class="ui-card ui-bars">';
	foreach ( array( array( 'Car Wash', $cw, $cwm, 'after washers' ), array( 'Cafe', $cf, $cfm, 'after ingredients' ) ) as $b ) {
		echo '<div class="ui-bar"><span>' . esc_html( $b[0] ) . ' <small>margin ' . (int) $b[2] . '% ' . esc_html( $b[3] ) . '</small></span><b>' . esc_html( c1904_naira( $b[1] ) ) . '</b><i style="width:' . (int) max( 3, min( 100, $b[2] ) ) . '%"></i></div>'; // phpcs:ignore
	}
	echo '</div></section>';

	// Budgets.
	$bud = c1904_fin_budgets();
	if ( $bud ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Budgets this month</h3></div><div class="ui-card ui-bars">';
		foreach ( $bud as $cat => $a ) {
			$spent = (int) ( $p['exp_by'][ $cat ] ?? 0 );
			$pct   = $a > 0 ? (int) round( $spent / $a * 100 ) : 0;
			echo '<div class="ui-bar"><span>' . esc_html( $cat ) . ' <small>' . (int) $pct . '% used</small></span><b>' . esc_html( c1904_naira( $spent ) . ' of ' . c1904_naira( $a ) ) . '</b><i style="width:' . (int) max( 3, min( 100, $pct ) ) . '%' . ( $pct > 100 ? ';background:var(--coral)' : '' ) . '"></i></div>'; // phpcs:ignore
		}
		echo '</div></section>';
	}

	// Flags.
	$flags = c1904_fin_flags();
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Things to look at</h3></div><div class="ui-list">';
	if ( ! $flags ) {
		echo c1904_empty( 'check', 'Nothing unusual', 'No unclosed days, cash gaps or budget overruns.' ); // phpcs:ignore
	}
	foreach ( $flags as $f ) {
		$inner = '<span class="ui-item__body"><b>' . esc_html( $f[0] ) . '</b></span>' . c1904_fin_pill( 'bad' === $f[1] ? 'Act' : 'Watch', $f[1] );
		echo $f[2] ? '<a class="ui-item" href="' . esc_url( $f[2] ) . '">' . $inner . '</a>' : '<div class="ui-item">' . $inner . '</div>'; // phpcs:ignore
	}
	echo '</div></section>';

	// Last 7 days.
	$cols = array();
	for ( $i = 6; $i >= 0; $i-- ) {
		$d      = gmdate( 'Y-m-d', strtotime( $t . ' -' . $i . ' days' ) );
		$m      = c1904_fin_money( $d, $d );
		$cols[] = array( mysql2date( 'D', $d . ' 12:00:00' ), $m['total'], mysql2date( 'D j M', $d . ' 12:00:00' ) . ' · ' . c1904_naira( $m['total'] ) );
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Last 7 days</h3></div><div class="ui-card">' . c1904_column_chart( $cols ) . '</div></section>'; // phpcs:ignore

	echo '<nav class="ui-menu" style="margin-top:16px">';
	foreach ( array( array( 'fin_pnl', 'spark', 'Profit and loss', array( 'range' => 'month' ) ), array( 'fin_recon', 'check', 'Reconcile days', array() ), array( 'fin_costs', 'cup', 'Cafe ingredient costs', array() ), array( 'fin_budgets', 'tag', 'Budgets', array() ), array( 'fin_audit', 'lock', 'Audit trail', array() ) ) as $l ) {
		echo '<a href="' . esc_url( c1904_staff_link( $l[0], $l[3] ) ) . '">' . c1904_icon( $l[1] ) . '<span>' . esc_html( $l[2] ) . '</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	echo '</nav>';
}

/* ---------- Monthly pack (emailed on the 1st) ---------- */

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( 'c1904_fin_monthly' ) ) {
			wp_schedule_event( time() + 600, 'daily', 'c1904_fin_monthly' );
		}
	}
);
add_action( 'c1904_fin_monthly', 'c1904_fin_send_pack' );

function c1904_fin_send_pack( $force = false ) {
	$t = c1904_today();
	if ( ! $force && 1 !== (int) gmdate( 'j', strtotime( $t ) ) ) {
		return false;
	}
	$lm   = strtotime( 'first day of last month', strtotime( $t ) );
	$key  = gmdate( 'Y-m', $lm );
	if ( ! $force && get_site_option( 'c1904_fin_pack_sent' ) === $key ) {
		return false;
	}
	$p  = c1904_fin_pnl( gmdate( 'Y-m-01', $lm ), gmdate( 'Y-m-t', $lm ) );
	$to = array();
	foreach ( get_users( array( 'role__in' => array( 'c1904_cfo', 'c1904_ceo' ) ) ) as $u ) {
		if ( is_email( $u->user_email ) ) {
			$to[] = $u->user_email;
		}
	}
	if ( ! $to ) {
		return false;
	}
	$rows = array(
		'Revenue'            => c1904_naira( $p['money']['total'] ),
		'Car Wash takings'   => c1904_naira( $p['money']['carwash']['total'] ),
		'Cafe takings'       => c1904_naira( $p['cafe'] ),
		'Washer pay'         => c1904_naira( $p['washer'] ),
		'Cafe ingredients'   => c1904_naira( $p['cogs'] ),
		'Expenses'           => c1904_naira( $p['expenses'] ),
		'Salaries'           => c1904_naira( $p['salaries'] ),
		'Net profit'         => ( $p['net'] < 0 ? '-' : '' ) . c1904_naira( abs( $p['net'] ) ),
		'Days not reconciled' => (string) count( c1904_fin_unclosed_days( 31 ) ),
	);
	c1904_send_email(
		$to,
		gmdate( 'F Y', $lm ) . ' finance pack',
		array(
			'title'   => esc_html( gmdate( 'F Y', $lm ) ) . ' in numbers',
			'eyebrow' => '1904 Finance',
			'intro'   => '<p style="margin:0">Here is last month at a glance. Open the cockpit for the detail.</p>',
			'body'    => c1904_email_rows( $rows ),
			'cta'     => array( 'Open the cockpit', c1904_staff_link( 'fin_cockpit' ) ),
		)
	);
	update_site_option( 'c1904_fin_pack_sent', $key );
	return true;
}

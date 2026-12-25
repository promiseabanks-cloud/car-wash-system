<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Payroll (0.17.0): pay profiles, monthly salary runs, CFO approval above a limit, payslips and a bank file.
 *
 * - Accountant, CFO, CEO and super admins (cap c1904_finance) prepare runs, edit pay profiles and mark runs paid.
 * - Only the CFO, CEO and super admins (cap c1904_cfo) approve, and never their own submission. Approval needs the password again.
 * - A run whose total is over the limit (default 500,000, site option c1904_pay_limit) waits for approval; under it, it is approved on submit.
 * - Paid runs are locked. Washers keep their weekly 40% pay screen and are not part of these runs.
 * - Every action is written to the finance audit trail.
 */

function c1904_pay_limit() {
	return max( 0, (int) get_site_option( 'c1904_pay_limit', 500000 ) );
}

function c1904_pay_status_labels() {
	return array( 'DRAFT' => 'Draft', 'PENDING' => 'Waiting for CFO', 'APPROVED' => 'Approved', 'PAID' => 'Paid' );
}

function c1904_pay_status_class( $s ) {
	return array( 'DRAFT' => 'ui-status--looking', 'PENDING' => 'ui-status--looking', 'APPROVED' => 'ui-status--ok', 'PAID' => 'ui-status--ok' )[ $s ] ?? '';
}

/** Everyone on the staff site who can be paid. */
function c1904_pay_staff() {
	return get_users( array( 'role__in' => array( 'c1904_clerk', 'c1904_admin', 'c1904_cashier', 'c1904_manager', 'c1904_ceo', 'c1904_accountant', 'c1904_cfo' ), 'orderby' => 'display_name' ) );
}

function c1904_pay_profile( $uid ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'pay_profiles' ) . ' WHERE user_id = %d', $uid ) ); // phpcs:ignore
}

function c1904_pay_mask( $acct ) {
	$acct = preg_replace( '/\D/', '', (string) $acct );
	return strlen( $acct ) > 6 ? substr( $acct, 0, 4 ) . '••••' . substr( $acct, -2 ) : $acct;
}

function c1904_pay_save_profile( $uid, array $post, $by ) {
	global $wpdb;
	$u = get_userdata( $uid );
	if ( ! $u || ! is_user_member_of_blog( $uid, get_current_blog_id() ) ) {
		return new WP_Error( 'c1904_pay', 'That person is not on the staff team.' );
	}
	$salary = (int) preg_replace( '/\D/', '', (string) ( $post['salary'] ?? '' ) );
	$start  = sanitize_text_field( $post['start_date'] ?? '' );
	$bank   = sanitize_text_field( $post['bank_name'] ?? '' );
	$acct   = preg_replace( '/\D/', '', (string) ( $post['account_no'] ?? '' ) );
	$aname  = sanitize_text_field( $post['account_name'] ?? '' );
	if ( $salary <= 0 ) {
		return new WP_Error( 'c1904_pay', 'Enter the monthly salary.' );
	}
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start ) || ! strtotime( $start ) ) {
		return new WP_Error( 'c1904_pay', 'Enter the date they started.' );
	}
	if ( '' !== $acct && 10 !== strlen( $acct ) ) {
		return new WP_Error( 'c1904_pay', 'A bank account number has 10 digits.' );
	}
	$row = array(
		'user_id'      => (int) $uid,
		'pay_type'     => 'fixed',
		'salary'       => $salary,
		'start_date'   => $start,
		'bank_name'    => $bank,
		'account_no'   => $acct,
		'account_name' => $aname,
		'updated_by'   => (int) $by,
		'updated_at'   => current_time( 'mysql' ),
	);
	$wpdb->replace( c1904_table( 'pay_profiles' ), $row ); // phpcs:ignore
	c1904_fin_audit( 'pay profile saved', $u->display_name . ' · salary ' . c1904_naira( $salary ) . ( $acct ? ' · bank details set' : '' ) );
	return $u->display_name . '\'s pay profile is saved.';
}

/** Days paid in a month for someone who started on $start: [ days, days in month ]. Null when they start after the month. */
function c1904_pay_days( $start, $period ) {
	$first = $period . '-01';
	$dim   = (int) gmdate( 't', strtotime( $first ) );
	$last  = $period . '-' . sprintf( '%02d', $dim );
	if ( $start > $last ) {
		return null;
	}
	if ( $start <= $first ) {
		return array( $dim, $dim );
	}
	return array( $dim - (int) gmdate( 'j', strtotime( $start ) ) + 1, $dim );
}

function c1904_pay_run( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'pay_runs' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
}

function c1904_pay_runs() {
	global $wpdb;
	return $wpdb->get_results( 'SELECT * FROM ' . c1904_table( 'pay_runs' ) . ' ORDER BY period DESC' ); // phpcs:ignore
}

function c1904_pay_lines( $run_id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'pay_lines' ) . ' WHERE run_id = %d ORDER BY name', $run_id ) ); // phpcs:ignore
}

function c1904_pay_line( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'pay_lines' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
}

function c1904_pay_retotal( $run_id ) {
	global $wpdb;
	$t = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT SUM(net) FROM ' . c1904_table( 'pay_lines' ) . ' WHERE run_id = %d', $run_id ) ); // phpcs:ignore
	$wpdb->update( c1904_table( 'pay_runs' ), array( 'total' => $t ), array( 'id' => $run_id ) );
	return $t;
}

/** Builds the draft for a month from everyone's pay profile. */
function c1904_pay_create_run( $period, $by ) {
	global $wpdb;
	if ( ! preg_match( '/^\d{4}-\d{2}$/', $period ) ) {
		return new WP_Error( 'c1904_pay', 'Pick a month.' );
	}
	if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . c1904_table( 'pay_runs' ) . ' WHERE period = %s', $period ) ) ) { // phpcs:ignore
		return new WP_Error( 'c1904_pay', 'There is already a salary run for that month.' );
	}
	$lines = array();
	foreach ( c1904_pay_staff() as $u ) {
		$p = c1904_pay_profile( $u->ID );
		if ( ! $p || (int) $p->salary <= 0 ) {
			continue;
		}
		$d = c1904_pay_days( $p->start_date, $period );
		if ( ! $d ) {
			continue;
		}
		$lines[] = array( $u, $p, $d );
	}
	if ( ! $lines ) {
		return new WP_Error( 'c1904_pay', 'Nobody has a pay profile yet. Add salaries under Pay profiles first.' );
	}
	$wpdb->insert( c1904_table( 'pay_runs' ), array( 'period' => $period, 'status' => 'DRAFT', 'created_by' => (int) $by, 'created_at' => current_time( 'mysql' ) ) );
	$rid = (int) $wpdb->insert_id;
	foreach ( $lines as $l ) {
		list( $u, $p, $d ) = $l;
		$earned            = (int) round( (int) $p->salary * $d[0] / $d[1] );
		$wpdb->insert(
			c1904_table( 'pay_lines' ),
			array(
				'run_id'       => $rid,
				'user_id'      => (int) $u->ID,
				'name'         => $u->display_name,
				'role'         => c1904_role_label( $u ),
				'base'         => (int) $p->salary,
				'days_worked'  => $d[0],
				'days_in_month' => $d[1],
				'earned'       => $earned,
				'adjust'       => 0,
				'adjust_note'  => '',
				'net'          => $earned,
				'bank_name'    => $p->bank_name,
				'account_no'   => $p->account_no,
				'account_name' => $p->account_name,
			)
		);
	}
	c1904_pay_retotal( $rid );
	c1904_fin_audit( 'salary run created', gmdate( 'F Y', strtotime( $period . '-01' ) ) );
	return $rid;
}

function c1904_pay_editable( $run ) {
	return $run && 'DRAFT' === $run->status;
}

function c1904_pay_adjust( $line_id, $kind, $amount, $note ) {
	global $wpdb;
	$l   = c1904_pay_line( $line_id );
	$run = $l ? c1904_pay_run( $l->run_id ) : null;
	if ( ! $l || ! c1904_pay_editable( $run ) ) {
		return new WP_Error( 'c1904_pay', 'This run can no longer be changed.' );
	}
	$amount = (int) preg_replace( '/\D/', '', (string) $amount );
	$note   = sanitize_text_field( $note );
	if ( $amount <= 0 || '' === $note ) {
		return new WP_Error( 'c1904_pay', 'Enter an amount and say what it is for.' );
	}
	$signed = 'deduction' === $kind ? -$amount : $amount;
	$text   = trim( $l->adjust_note . ( $l->adjust_note ? '; ' : '' ) . ( $signed < 0 ? 'Deduction ' : 'Bonus ' ) . c1904_naira( $amount ) . ' (' . $note . ')' );
	$wpdb->update( c1904_table( 'pay_lines' ), array( 'adjust' => (int) $l->adjust + $signed, 'adjust_note' => mb_substr( $text, 0, 255 ), 'net' => max( 0, (int) $l->earned + (int) $l->adjust + $signed ) ), array( 'id' => $line_id ) );
	c1904_pay_retotal( $l->run_id );
	c1904_fin_audit( $signed < 0 ? 'deduction added' : 'bonus added', $l->name . ' · ' . c1904_naira( $amount ) . ' · ' . $note );
	return $l->name . ' updated.';
}

function c1904_pay_clear_adjust( $line_id ) {
	global $wpdb;
	$l   = c1904_pay_line( $line_id );
	$run = $l ? c1904_pay_run( $l->run_id ) : null;
	if ( ! $l || ! c1904_pay_editable( $run ) ) {
		return new WP_Error( 'c1904_pay', 'This run can no longer be changed.' );
	}
	$wpdb->update( c1904_table( 'pay_lines' ), array( 'adjust' => 0, 'adjust_note' => '', 'net' => (int) $l->earned ), array( 'id' => $line_id ) );
	c1904_pay_retotal( $l->run_id );
	c1904_fin_audit( 'adjustments cleared', $l->name );
	return 'Adjustments cleared for ' . $l->name . '.';
}

/** Refreshes bank details on a draft from the latest pay profiles (people may add a bank after the draft was made). */
function c1904_pay_refresh_banks( $run_id ) {
	global $wpdb;
	foreach ( c1904_pay_lines( $run_id ) as $l ) {
		$p = c1904_pay_profile( $l->user_id );
		if ( $p ) {
			$wpdb->update( c1904_table( 'pay_lines' ), array( 'bank_name' => $p->bank_name, 'account_no' => $p->account_no, 'account_name' => $p->account_name ), array( 'id' => $l->id ) );
		}
	}
}

function c1904_pay_submit( $run_id, $by ) {
	global $wpdb;
	$run = c1904_pay_run( $run_id );
	if ( ! c1904_pay_editable( $run ) ) {
		return new WP_Error( 'c1904_pay', 'This run was already submitted.' );
	}
	c1904_pay_refresh_banks( $run_id );
	$missing = array();
	foreach ( c1904_pay_lines( $run_id ) as $l ) {
		if ( '' === $l->bank_name || 10 !== strlen( $l->account_no ) ) {
			$missing[] = $l->name;
		}
	}
	if ( $missing ) {
		return new WP_Error( 'c1904_pay', 'Add bank details first for: ' . implode( ', ', $missing ) . '.' );
	}
	$total = c1904_pay_retotal( $run_id );
	if ( $total <= 0 ) {
		return new WP_Error( 'c1904_pay', 'The total is zero.' );
	}
	$label = gmdate( 'F Y', strtotime( $run->period . '-01' ) );
	if ( $total > c1904_pay_limit() ) {
		$wpdb->update( c1904_table( 'pay_runs' ), array( 'status' => 'PENDING', 'submitted_by' => (int) $by, 'submitted_at' => current_time( 'mysql' ), 'note' => '' ), array( 'id' => $run_id ) );
		c1904_fin_audit( 'salary run submitted', $label . ' · ' . c1904_naira( $total ) . ' · needs CFO' );
		c1904_pay_alert_approvers( $run_id, $label, $total, $by );
		return $label . ' salary run sent to the CFO for approval.';
	}
	$wpdb->update( c1904_table( 'pay_runs' ), array( 'status' => 'APPROVED', 'submitted_by' => (int) $by, 'submitted_at' => current_time( 'mysql' ), 'approved_by' => 0, 'approved_at' => current_time( 'mysql' ), 'note' => 'Under the approval limit' ), array( 'id' => $run_id ) );
	c1904_fin_audit( 'salary run submitted', $label . ' · ' . c1904_naira( $total ) . ' · under limit, approved' );
	return $label . ' salary run is approved (under the CFO limit). You can download the bank file and pay.';
}

function c1904_pay_alert_approvers( $run_id, $label, $total, $by ) {
	$to = array();
	foreach ( get_users( array( 'role__in' => array( 'c1904_cfo', 'c1904_ceo' ) ) ) as $u ) {
		if ( (int) $u->ID !== (int) $by && is_email( $u->user_email ) ) {
			$to[] = $u->user_email;
		}
	}
	if ( ! $to ) {
		return;
	}
	c1904_send_email(
		$to,
		$label . ' salary run needs your approval',
		array(
			'title'   => 'Salary run waiting for approval',
			'eyebrow' => '1904 Finance',
			'intro'   => '<p style="margin:0">The ' . esc_html( $label ) . ' salary run is ready for your approval.</p>',
			'body'    => c1904_email_rows( array( 'Month' => $label, 'Total' => c1904_naira( $total ), 'Approval limit' => c1904_naira( c1904_pay_limit() ) ) ),
			'cta'     => array( 'Review and approve', c1904_staff_link( 'fin_run', array( 'run' => $run_id ) ) ),
		)
	);
}

function c1904_pay_approve( $run_id, $by, $password ) {
	global $wpdb;
	$run = c1904_pay_run( $run_id );
	$u   = get_userdata( $by );
	if ( ! $run || 'PENDING' !== $run->status ) {
		return new WP_Error( 'c1904_pay', 'This run is not waiting for approval.' );
	}
	if ( ! current_user_can( 'c1904_cfo' ) ) {
		return new WP_Error( 'c1904_pay', 'Only the CFO or CEO can approve a salary run.' );
	}
	if ( (int) $run->submitted_by === (int) $by ) {
		return new WP_Error( 'c1904_pay', 'You cannot approve a run you submitted yourself.' );
	}
	if ( ! $u || ! wp_check_password( (string) $password, $u->user_pass, $u->ID ) ) {
		return new WP_Error( 'c1904_pay', 'That password is not right.' );
	}
	$wpdb->update( c1904_table( 'pay_runs' ), array( 'status' => 'APPROVED', 'approved_by' => (int) $by, 'approved_at' => current_time( 'mysql' ) ), array( 'id' => $run_id ) );
	c1904_fin_audit( 'salary run approved', gmdate( 'F Y', strtotime( $run->period . '-01' ) ) . ' · ' . c1904_naira( $run->total ) );
	return 'Approved. The accountant can now download the bank file and pay.';
}

function c1904_pay_reject( $run_id, $by, $note ) {
	global $wpdb;
	$run  = c1904_pay_run( $run_id );
	$note = sanitize_text_field( $note );
	if ( ! $run || 'PENDING' !== $run->status || ! current_user_can( 'c1904_cfo' ) ) {
		return new WP_Error( 'c1904_pay', 'This run is not waiting for approval.' );
	}
	if ( '' === $note ) {
		return new WP_Error( 'c1904_pay', 'Say what needs changing.' );
	}
	$wpdb->update( c1904_table( 'pay_runs' ), array( 'status' => 'DRAFT', 'note' => 'Sent back: ' . $note ), array( 'id' => $run_id ) );
	c1904_fin_audit( 'salary run sent back', gmdate( 'F Y', strtotime( $run->period . '-01' ) ) . ' · ' . $note );
	return 'Sent back to the accountant with your note.';
}

function c1904_pay_mark_paid( $run_id, $by ) {
	global $wpdb;
	$run = c1904_pay_run( $run_id );
	if ( ! $run || 'APPROVED' !== $run->status ) {
		return new WP_Error( 'c1904_pay', 'Only an approved run can be marked paid.' );
	}
	$wpdb->update( c1904_table( 'pay_runs' ), array( 'status' => 'PAID', 'paid_by' => (int) $by, 'paid_at' => current_time( 'mysql' ) ), array( 'id' => $run_id ) );
	c1904_fin_audit( 'salary run marked paid', gmdate( 'F Y', strtotime( $run->period . '-01' ) ) . ' · ' . c1904_naira( $run->total ) );
	return 'Marked as paid. The run is now locked.';
}

function c1904_pay_export_csv( $run_id ) {
	$run = c1904_pay_run( $run_id );
	if ( ! $run || ! in_array( $run->status, array( 'APPROVED', 'PAID' ), true ) ) {
		return;
	}
	c1904_fin_audit( 'bank file downloaded', gmdate( 'F Y', strtotime( $run->period . '-01' ) ) );
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="1904-salaries-' . $run->period . '.csv"' );
	$o = fopen( 'php://output', 'w' );
	fwrite( $o, "\xEF\xBB\xBF" );
	fputcsv( $o, array( 'Name', 'Bank', 'Account number', 'Account name', 'Amount (NGN)', 'Narration' ) );
	foreach ( c1904_pay_lines( $run_id ) as $l ) {
		fputcsv( $o, array( $l->name, $l->bank_name, "\t" . $l->account_no, $l->account_name, (int) $l->net, 'Salary ' . gmdate( 'F Y', strtotime( $run->period . '-01' ) ) ) );
	}
	fclose( $o );
	exit;
}

function c1904_pay_payslip_text( $run, $l ) {
	$m = gmdate( 'F Y', strtotime( $run->period . '-01' ) );
	$t = "1904 Solutions payslip, $m\n" . $l->name . ' (' . $l->role . ")\n";
	$t .= 'Base salary: ' . c1904_naira( $l->base ) . "\n";
	if ( (int) $l->days_worked !== (int) $l->days_in_month ) {
		$t .= 'Days paid: ' . $l->days_worked . ' of ' . $l->days_in_month . "\n";
	}
	$t .= 'Earned: ' . c1904_naira( $l->earned ) . "\n";
	if ( (int) $l->adjust ) {
		$t .= $l->adjust_note . "\n";
	}
	return $t . 'Net pay: ' . c1904_naira( $l->net ) . "\nTo " . $l->bank_name . ' ' . c1904_pay_mask( $l->account_no );
}

function c1904_pay_send_slip( $run_id, $user_id ) {
	$run = c1904_pay_run( $run_id );
	$u   = get_userdata( $user_id );
	$l   = null;
	foreach ( $run ? c1904_pay_lines( $run_id ) : array() as $x ) {
		if ( (int) $x->user_id === (int) $user_id ) {
			$l = $x;
		}
	}
	if ( ! $run || ! $l || ! $u || ! in_array( $run->status, array( 'APPROVED', 'PAID' ), true ) ) {
		return new WP_Error( 'c1904_pay', 'Payslips go out once the run is approved.' );
	}
	$m    = gmdate( 'F Y', strtotime( $run->period . '-01' ) );
	$rows = array( 'Base salary' => c1904_naira( $l->base ) );
	if ( (int) $l->days_worked !== (int) $l->days_in_month ) {
		$rows['Days paid'] = $l->days_worked . ' of ' . $l->days_in_month;
	}
	$rows['Earned'] = c1904_naira( $l->earned );
	if ( (int) $l->adjust ) {
		$rows['Bonus and deductions'] = $l->adjust_note;
	}
	$rows['Net pay'] = c1904_naira( $l->net );
	$rows['Paid to'] = $l->bank_name . ' ' . c1904_pay_mask( $l->account_no );
	$ok              = c1904_send_email(
		$u->user_email,
		'Your ' . $m . ' payslip',
		array(
			'title'   => 'Your payslip,<br>' . esc_html( $m ),
			'eyebrow' => '1904 Solutions',
			'intro'   => '<p style="margin:0">Hi ' . esc_html( c1904_first_name( $u ) ) . ', here is your pay for ' . esc_html( $m ) . '.</p>',
			'body'    => c1904_email_rows( $rows ),
		)
	);
	c1904_fin_audit( 'payslip emailed', $l->name . ' · ' . $m );
	return $ok ? 'Payslip emailed to ' . $u->user_email . '.' : new WP_Error( 'c1904_pay', 'The email could not be sent.' );
}

/* ---------- Form handling ---------- */

add_action( 'init', 'c1904_pay_handle_post', 9 );

function c1904_pay_handle_post() {
	if ( ! c1904_is_staff_site() || ! is_user_logged_in() || ! current_user_can( 'c1904_finance' ) ) {
		return;
	}
	if ( isset( $_GET['c1904_pay_csv'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_c1904'] ?? '' ) ), 'c1904_pay_csv' ) ) {
		c1904_pay_export_csv( (int) $_GET['c1904_pay_csv'] );
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_staff_action'] ) ) {
		return;
	}
	$action = sanitize_key( $_POST['c1904_staff_action'] );
	if ( 0 !== strpos( $action, 'pay_' ) ) {
		return;
	}
	$_POST['c1904_staff_action'] = ''; // The main staff handler must not look at these.
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904s_' . $action ) ) {
		c1904_flash( 'Your session expired. Please try again.', 'error' );
		return;
	}
	$post = wp_unslash( $_POST );
	$me   = get_current_user_id();
	$run  = (int) ( $post['run_id'] ?? 0 );
	$here = c1904_staff_link( $run ? 'fin_run' : 'fin_payroll', $run ? array( 'run' => $run ) : array() );
	switch ( $action ) {
		case 'pay_save_profile':
			$uid = (int) ( $post['user_id'] ?? 0 );
			$r   = c1904_pay_save_profile( $uid, $post, $me );
			c1904_redirect_with( is_wp_error( $r ) ? c1904_staff_link( 'fin_profile', array( 'uid' => $uid ) ) : c1904_staff_link( 'fin_payroll' ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'pay_create_run':
			$r = c1904_pay_create_run( sanitize_text_field( $post['period'] ?? '' ), $me );
			c1904_redirect_with( is_wp_error( $r ) ? c1904_staff_link( 'fin_payroll' ) : c1904_staff_link( 'fin_run', array( 'run' => $r ) ), is_wp_error( $r ) ? $r->get_error_message() : 'Draft built from everyone\'s pay profile.', is_wp_error( $r ) );
			break;
		case 'pay_adjust':
			$r = c1904_pay_adjust( (int) ( $post['line_id'] ?? 0 ), sanitize_key( $post['kind'] ?? '' ), $post['amount'] ?? '', $post['note'] ?? '' );
			c1904_redirect_with( $here, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'pay_clear_adjust':
			$r = c1904_pay_clear_adjust( (int) ( $post['line_id'] ?? 0 ) );
			c1904_redirect_with( $here, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'pay_submit':
			$r = c1904_pay_submit( $run, $me );
			c1904_redirect_with( $here, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'pay_approve':
			$r = c1904_pay_approve( $run, $me, $post['pw'] ?? '' );
			c1904_redirect_with( $here, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'pay_reject':
			$r = c1904_pay_reject( $run, $me, $post['note'] ?? '' );
			c1904_redirect_with( $here, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'pay_mark_paid':
			$r = c1904_pay_mark_paid( $run, $me );
			c1904_redirect_with( $here, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'pay_send_slip':
			$r = c1904_pay_send_slip( $run, (int) ( $post['user_id'] ?? 0 ) );
			c1904_redirect_with( $here, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'pay_set_limit':
			if ( ! current_user_can( 'c1904_cfo' ) ) {
				c1904_redirect_with( $here, 'Only the CFO or CEO can change the limit.', true );
			}
			$n = (int) preg_replace( '/\D/', '', (string) ( $post['limit'] ?? '' ) );
			update_site_option( 'c1904_pay_limit', $n );
			c1904_fin_audit( 'approval limit changed', c1904_naira( $n ) );
			c1904_redirect_with( c1904_staff_link( 'fin_payroll' ), 'Approval limit is now ' . c1904_naira( $n ) . '.' );
			break;
	}
}

/* ---------- Screens ---------- */

function c1904_pay_form( $action, $inner, $extra = '', $confirm = '' ) {
	return '<form method="post" class="ui-form" ' . ( $confirm ? 'data-confirm="' . esc_attr( $confirm ) . '" data-confirm-title="Please confirm" data-confirm-ok="Yes, continue"' : 'data-busy' ) . '>' . c1904_s_nonce( $action ) . $extra . $inner . '</form>';
}

function c1904_staff_screen_fin_payroll() {
	c1904_fin_audit_view( 'fin_payroll' );
	$runs  = c1904_pay_runs();
	$staff = c1904_pay_staff();
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Salary runs</h3></div><div class="ui-list">';
	if ( ! $runs ) {
		echo c1904_empty( 'wallet', 'No salary runs yet', 'Add pay profiles below, then start the first run.' ); // phpcs:ignore
	}
	foreach ( $runs as $r ) {
		echo '<a class="ui-item" href="' . esc_url( c1904_staff_link( 'fin_run', array( 'run' => $r->id ) ) ) . '"><span class="ui-item__body"><b>' . esc_html( gmdate( 'F Y', strtotime( $r->period . '-01' ) ) ) . '</b><small>' . esc_html( c1904_naira( $r->total ) ) . '</small></span><span class="ui-status ' . esc_attr( c1904_pay_status_class( $r->status ) ) . '">' . esc_html( c1904_pay_status_labels()[ $r->status ] ?? $r->status ) . '</span></a>'; // phpcs:ignore
	}
	echo '</div></section>';
	$t = c1904_today();
	$opts = array( substr( $t, 0, 7 ) => gmdate( 'F Y', strtotime( $t ) ), gmdate( 'Y-m', strtotime( 'first day of last month', strtotime( $t ) ) ) => gmdate( 'F Y', strtotime( 'first day of last month', strtotime( $t ) ) ) );
	$sel  = '<label class="ui-field"><span>Month</span><select name="period">';
	foreach ( $opts as $k => $l ) {
		$sel .= '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
	}
	$sel .= '</select></label><button class="ui-btn ui-btn--block">Start salary run</button>';
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Start a run</h3></div><div class="ui-card">' . c1904_pay_form( 'pay_create_run', $sel ) . '<p class="ui-fine">The draft pulls in everyone with a pay profile. People who joined mid-month are paid for the days they worked.</p></div></section>'; // phpcs:ignore

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Pay profiles</h3></div><div class="ui-list">';
	foreach ( $staff as $u ) {
		$p = c1904_pay_profile( $u->ID );
		$s = $p ? c1904_naira( $p->salary ) . ' a month' . ( $p->bank_name && $p->account_no ? ' · ' . $p->bank_name : ' · no bank yet' ) : 'No pay profile yet';
		echo '<a class="ui-item" href="' . esc_url( c1904_staff_link( 'fin_profile', array( 'uid' => $u->ID ) ) ) . '">' . c1904_avatar( $u ) . '<span class="ui-item__body"><b>' . esc_html( $u->display_name ) . '</b><small>' . esc_html( c1904_role_label( $u ) . ' · ' . $s ) . '</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	echo '</div><p class="ui-fine">Washers are paid through the weekly Washer pay screen and are not part of the monthly run.</p></section>';

	$lim = '<label class="ui-field"><span>CFO approves runs above (₦)</span><input type="text" inputmode="numeric" name="limit" value="' . esc_attr( number_format( c1904_pay_limit() ) ) . '"></label>' . ( current_user_can( 'c1904_cfo' ) ? '<button class="ui-btn ui-btn--ghost ui-btn--block">Save limit</button>' : '' );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Approval limit</h3></div><div class="ui-card">' . ( current_user_can( 'c1904_cfo' ) ? c1904_pay_form( 'pay_set_limit', $lim ) : '<p class="ui-fine" style="margin:0">Runs above ' . esc_html( c1904_naira( c1904_pay_limit() ) ) . ' need the CFO. Only the CFO or CEO can change this.</p>' ) . '</div></section>'; // phpcs:ignore
}

function c1904_staff_screen_fin_profile() {
	$uid = (int) ( $_GET['uid'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$u   = get_userdata( $uid );
	if ( ! $u || ! is_user_member_of_blog( $uid, get_current_blog_id() ) ) {
		echo c1904_empty( 'users', 'Person not found', '' ); // phpcs:ignore
		return;
	}
	c1904_fin_audit_view( 'pay_profile_' . $uid );
	$p = c1904_pay_profile( $uid );
	$v = function ( $k, $d = '' ) use ( $p ) {
		return $p ? $p->$k : $d;
	};
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>' . esc_html( $u->display_name ) . '</h3></div><div class="ui-card">';
	$f  = '<label class="ui-field"><span>Monthly salary (₦)</span><input type="text" inputmode="numeric" name="salary" required value="' . esc_attr( $p ? number_format( (int) $p->salary ) : '' ) . '"></label>';
	$f .= '<label class="ui-field"><span>Start date</span><input type="date" name="start_date" required value="' . esc_attr( $v( 'start_date' ) ) . '"></label>';
	$f .= '<label class="ui-field"><span>Bank</span><input type="text" name="bank_name" value="' . esc_attr( $v( 'bank_name' ) ) . '" placeholder="e.g. GTBank, Access, Opay"></label>';
	$f .= '<label class="ui-field"><span>Account number</span><input type="text" inputmode="numeric" name="account_no" maxlength="10" value="' . esc_attr( $v( 'account_no' ) ) . '"></label>';
	$f .= '<label class="ui-field"><span>Account name</span><input type="text" name="account_name" value="' . esc_attr( $v( 'account_name' ) ) . '"></label>';
	$f .= '<button class="ui-btn ui-btn--block">Save pay profile</button>';
	echo c1904_pay_form( 'pay_save_profile', $f, '<input type="hidden" name="user_id" value="' . (int) $uid . '">' ); // phpcs:ignore
	echo '</div><p class="ui-fine">Pay profiles are private to the accountant, CFO and CEO. Every change is written to the audit trail.</p></section>';
}

function c1904_staff_screen_fin_run() {
	$id  = (int) ( $_GET['run'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$run = c1904_pay_run( $id );
	if ( ! $run ) {
		echo c1904_empty( 'wallet', 'Run not found', '' ); // phpcs:ignore
		return;
	}
	c1904_fin_audit_view( 'pay_run_' . $id );
	$lines = c1904_pay_lines( $id );
	$label = gmdate( 'F Y', strtotime( $run->period . '-01' ) );
	$me    = get_current_user_id();
	echo '<div class="ui-stats"><div class="ui-stat ui-stat--hero"><span>' . esc_html( $label ) . ' · ' . esc_html( c1904_pay_status_labels()[ $run->status ] ?? $run->status ) . '</span><b>' . esc_html( c1904_naira( $run->total ) ) . '</b><small>' . count( $lines ) . ' people · CFO approves above ' . esc_html( c1904_naira( c1904_pay_limit() ) ) . '</small></div></div>'; // phpcs:ignore
	if ( $run->note ) {
		echo '<p class="ui-note">' . esc_html( $run->note ) . '</p>';
	}
	$edit = c1904_pay_editable( $run );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>People</h3></div><div class="ui-list">';
	foreach ( $lines as $l ) {
		$bank = ( $l->bank_name && 10 === strlen( $l->account_no ) ) ? $l->bank_name . ' ' . c1904_pay_mask( $l->account_no ) : 'No bank yet';
		$sub  = array( $l->role, $bank );
		if ( (int) $l->days_worked !== (int) $l->days_in_month ) {
			$sub[] = $l->days_worked . ' of ' . $l->days_in_month . ' days';
		}
		if ( $l->adjust_note ) {
			$sub[] = $l->adjust_note;
		}
		echo '<div class="ui-item"><span class="ui-item__body"><b>' . esc_html( $l->name ) . '</b><small>' . esc_html( implode( ' · ', $sub ) ) . '</small>';
		if ( $edit ) {
			$f = '<label class="ui-field"><span>Type</span><select name="kind"><option value="bonus">Bonus</option><option value="deduction">Deduction or advance</option></select></label><label class="ui-field"><span>Amount (₦)</span><input type="text" inputmode="numeric" name="amount" required></label><label class="ui-field"><span>What for</span><input type="text" name="note" required placeholder="e.g. salary advance"></label><button class="ui-btn ui-btn--sm">Add</button>';
			echo '<details class="ui-more"><summary>Bonus or deduction</summary>' . c1904_pay_form( 'pay_adjust', $f, '<input type="hidden" name="run_id" value="' . (int) $id . '"><input type="hidden" name="line_id" value="' . (int) $l->id . '">' ); // phpcs:ignore
			if ( (int) $l->adjust ) {
				echo c1904_pay_form( 'pay_clear_adjust', '<button class="ui-btn ui-btn--sm ui-btn--ghost">Clear adjustments</button>', '<input type="hidden" name="run_id" value="' . (int) $id . '"><input type="hidden" name="line_id" value="' . (int) $l->id . '">' ); // phpcs:ignore
			}
			echo '</details>';
		}
		echo '</span><span style="text-align:right"><b>' . esc_html( c1904_naira( $l->net ) ) . '</b>';
		if ( in_array( $run->status, array( 'APPROVED', 'PAID' ), true ) ) {
			echo '<br><a class="ui-link" href="' . esc_url( c1904_staff_link( 'fin_payslip', array( 'run' => $id, 'uid' => $l->user_id ) ) ) . '">Payslip</a>';
		}
		echo '</span></div>';
	}
	echo '</div></section>';

	if ( $edit ) {
		echo c1904_pay_form( 'pay_submit', '<button class="ui-btn ui-btn--block">' . ( (int) $run->total > c1904_pay_limit() ? 'Submit to CFO for approval' : 'Submit and approve (under the limit)' ) . '</button>', '<input type="hidden" name="run_id" value="' . (int) $id . '">', 'Submit the ' . $label . ' salary run for ' . c1904_naira( $run->total ) . '? You cannot change it afterwards.' ); // phpcs:ignore
	}
	if ( 'PENDING' === $run->status ) {
		if ( current_user_can( 'c1904_cfo' ) && (int) $run->submitted_by !== $me ) {
			echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Your decision</h3></div><div class="ui-card">';
			$f = '<label class="ui-field"><span>Your password</span><input type="password" name="pw" required autocomplete="current-password"></label><button class="ui-btn ui-btn--block">Approve run</button>';
			echo c1904_pay_form( 'pay_approve', $f, '<input type="hidden" name="run_id" value="' . (int) $id . '">' ); // phpcs:ignore
			$g = '<label class="ui-field"><span>What needs changing</span><input type="text" name="note" required></label><button class="ui-btn ui-btn--block ui-btn--ghost">Send back with a note</button>';
			echo c1904_pay_form( 'pay_reject', $g, '<input type="hidden" name="run_id" value="' . (int) $id . '">' ); // phpcs:ignore
			echo '</div></section>';
		} else {
			echo '<p class="ui-note">Waiting for the CFO or CEO. You cannot approve a run you submitted.</p>';
		}
	}
	if ( in_array( $run->status, array( 'APPROVED', 'PAID' ), true ) ) {
		echo '<a class="ui-btn ui-btn--block ui-btn--ghost" href="' . esc_url( add_query_arg( array( 'c1904_pay_csv' => $id, '_c1904' => wp_create_nonce( 'c1904_pay_csv' ) ), c1904_staff_link( 'fin_run', array( 'run' => $id ) ) ) ) . '">' . c1904_icon( 'download' ) . 'Download bank file (CSV)</a>'; // phpcs:ignore
	}
	if ( 'APPROVED' === $run->status ) {
		echo c1904_pay_form( 'pay_mark_paid', '<button class="ui-btn ui-btn--block">Mark as paid</button>', '<input type="hidden" name="run_id" value="' . (int) $id . '">', 'Mark the ' . $label . ' salary run as paid? It will be locked.' ); // phpcs:ignore
	}
	if ( 'PAID' === $run->status ) {
		echo '<p class="ui-fine">Paid ' . esc_html( mysql2date( 'j M Y, g:i a', $run->paid_at ) ) . '. This run is locked.</p>';
	}
}

function c1904_staff_screen_fin_payslip() {
	$id  = (int) ( $_GET['run'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$uid = (int) ( $_GET['uid'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$run = c1904_pay_run( $id );
	$l   = null;
	foreach ( $run ? c1904_pay_lines( $id ) : array() as $x ) {
		if ( (int) $x->user_id === $uid ) {
			$l = $x;
		}
	}
	if ( ! $run || ! $l || ! in_array( $run->status, array( 'APPROVED', 'PAID' ), true ) ) {
		echo c1904_empty( 'receipt', 'No payslip yet', 'Payslips are ready once the run is approved.' ); // phpcs:ignore
		return;
	}
	c1904_fin_audit_view( 'payslip_' . $id . '_' . $uid );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>' . esc_html( $l->name ) . ' · ' . esc_html( gmdate( 'F Y', strtotime( $run->period . '-01' ) ) ) . '</h3></div><div class="ui-card fin-pnl">';
	echo c1904_fin_row( 'Base monthly salary', $l->base ); // phpcs:ignore
	if ( (int) $l->days_worked !== (int) $l->days_in_month ) {
		echo '<div class="fin-row"><span>Days paid</span><b>' . (int) $l->days_worked . ' of ' . (int) $l->days_in_month . '</b></div>';
	}
	echo c1904_fin_row( 'Earned', $l->earned ); // phpcs:ignore
	if ( (int) $l->adjust ) {
		echo c1904_fin_row( 'Bonus and deductions', $l->adjust, $l->adjust_note ); // phpcs:ignore
	}
	echo c1904_fin_row( 'Net pay', $l->net, $l->bank_name . ' ' . c1904_pay_mask( $l->account_no ), 'is-total is-net' ); // phpcs:ignore
	echo '</div></section>';
	echo c1904_pay_form( 'pay_send_slip', '<button class="ui-btn ui-btn--block">Send by email</button>', '<input type="hidden" name="run_id" value="' . (int) $id . '"><input type="hidden" name="user_id" value="' . (int) $uid . '">' ); // phpcs:ignore
	$phone = preg_replace( '/\D/', '', (string) get_user_meta( $uid, 'c1904_phone', true ) );
	if ( $phone ) {
		$phone = ( '0' === $phone[0] ) ? '234' . substr( $phone, 1 ) : $phone;
		echo '<a class="ui-btn ui-btn--block ui-btn--ghost" href="' . esc_url( 'https://wa.me/' . $phone . '?text=' . rawurlencode( c1904_pay_payslip_text( $run, $l ) ) ) . '" target="_blank" rel="noopener">Share on WhatsApp</a>'; // phpcs:ignore
	}
}

<?php
/**
 * Requisitions and the two-sided stock count (2026-12-10).
 *
 * Flow: a head of department asks HR (the procurement officer) in person. HR vets it and raises the
 * requisition form here. Accountant vets it, the CEO approves it, the Accountant releases the money,
 * HR buys and sends proof, the Accountant vets the proof and closes it. Every step is logged.
 *
 * Lives on the Expenses screen (?tab=expenses&rq=list|new|view|stock|count) so shell.php stays untouched.
 * Item categories come from the expenses list. Tables: rq, rq_items, rq_log, rq_files, inv_items, inv_counts.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------- Who is who ---------- */

function c1904_rq_roles() {
	$u = wp_get_current_user();
	return $u && $u->exists() ? (array) $u->roles : array();
}

/** HR is the procurement officer: raises the form, buys, sends proof. */
function c1904_rq_is_hr() {
	return is_user_logged_in() && current_user_can( 'c1904_hr_review' ) && ! current_user_can( 'c1904_manage' );
}

/** Accountant vets, releases the money and closes. */
function c1904_rq_is_acct() {
	return is_user_logged_in() && in_array( 'c1904_accountant', c1904_rq_roles(), true );
}

function c1904_rq_is_ceo() {
	return is_user_logged_in() && ( current_user_can( 'c1904_ceo' ) || is_super_admin() );
}

/** Who may open the screens at all. Admin staff and clerks do not. */
function c1904_rq_can_see() {
	return is_user_logged_in() && ( c1904_rq_is_hr() || c1904_rq_is_acct() || c1904_rq_is_ceo() || current_user_can( 'c1904_manage' ) || in_array( 'c1904_cfo', c1904_rq_roles(), true ) );
}

/** Which role must act next. */
function c1904_rq_turn( $status ) {
	return array( 'ACCOUNTS' => 'acct', 'CEO' => 'ceo', 'APPROVED' => 'acct', 'DISBURSED' => 'hr', 'PROOF' => 'acct' )[ $status ] ?? '';
}

function c1904_rq_my_turn( $status ) {
	$t = c1904_rq_turn( $status );
	return ( 'acct' === $t && c1904_rq_is_acct() ) || ( 'ceo' === $t && c1904_rq_is_ceo() ) || ( 'hr' === $t && c1904_rq_is_hr() );
}

function c1904_rq_states() {
	return array(
		'ACCOUNTS'  => array( 'With accounts', 'The accountant is checking it', 'amber' ),
		'CEO'       => array( 'With the CEO', 'Waiting for the CEO to approve', 'blue' ),
		'APPROVED'  => array( 'Approved', 'Accounts will release the money', 'green' ),
		'DISBURSED' => array( 'Money released', 'HR buys the items and sends proof', 'violet' ),
		'PROOF'     => array( 'Proof sent', 'The accountant is checking what was bought', 'amber' ),
		'CLOSED'    => array( 'Closed', 'Done', 'grey' ),
		'REJECTED'  => array( 'Rejected', 'Stopped', 'red' ),
	);
}

function c1904_rq_turn_label( $status ) {
	return array( 'acct' => 'the accountant', 'ceo' => 'the CEO', 'hr' => 'HR' )[ c1904_rq_turn( $status ) ] ?? '';
}

function c1904_rq_ref( $id ) {
	return 'RQ-' . str_pad( (string) (int) $id, 4, '0', STR_PAD_LEFT );
}

/* ---------- Tables ---------- */

add_action(
	'init',
	function () {
		if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || (int) get_site_option( 'c1904_rq_db', 0 ) >= 1 ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'rq' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(160) NOT NULL DEFAULT '',
			requested_by varchar(120) NOT NULL DEFAULT '',
			dept varchar(80) NOT NULL DEFAULT '',
			side varchar(10) NOT NULL DEFAULT 'general',
			needed_by date NULL,
			note text NULL,
			status varchar(12) NOT NULL DEFAULT 'ACCOUNTS',
			est_total decimal(14,2) NOT NULL DEFAULT 0,
			released decimal(14,2) NULL,
			disb_method varchar(20) NOT NULL DEFAULT '',
			disb_ref varchar(80) NOT NULL DEFAULT '',
			actual_total decimal(14,2) NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			closed_at datetime NULL,
			PRIMARY KEY  (id),
			KEY status (status)
			) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'rq_items' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			rq_id bigint(20) unsigned NOT NULL,
			category varchar(80) NOT NULL DEFAULT '',
			item varchar(160) NOT NULL DEFAULT '',
			qty decimal(12,2) NOT NULL DEFAULT 1,
			unit varchar(20) NOT NULL DEFAULT '',
			est_price decimal(14,2) NOT NULL DEFAULT 0,
			act_qty decimal(12,2) NULL,
			act_amount decimal(14,2) NULL,
			to_stock tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY rq_id (rq_id)
			) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'rq_log' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			rq_id bigint(20) unsigned NOT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_name varchar(120) NOT NULL DEFAULT '',
			role_label varchar(40) NOT NULL DEFAULT '',
			action varchar(40) NOT NULL DEFAULT '',
			note text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY rq_id (rq_id)
			) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'rq_files' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			rq_id bigint(20) unsigned NOT NULL,
			proof_file varchar(255) NOT NULL DEFAULT '',
			proof_kind varchar(10) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY rq_id (rq_id)
			) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'inv_items' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			name varchar(160) NOT NULL DEFAULT '',
			unit varchar(20) NOT NULL DEFAULT '',
			active tinyint(1) NOT NULL DEFAULT 1,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id)
			) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'inv_counts' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			item_id bigint(20) unsigned NOT NULL,
			side varchar(6) NOT NULL DEFAULT 'proc',
			qty decimal(14,2) NOT NULL DEFAULT 0,
			note varchar(160) NOT NULL DEFAULT '',
			counted_by bigint(20) unsigned NOT NULL DEFAULT 0,
			counted_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY item_side (item_id,side)
			) $cs;"
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', c1904_table( 'inv_counts' ) ) ) ) { // phpcs:ignore
			update_site_option( 'c1904_rq_db', 1 );
		}
	},
	9
);

/* ---------- Data ---------- */

function c1904_rq_money( $v ) {
	if ( function_exists( 'c1904_parse_money' ) ) {
		return (float) c1904_parse_money( $v );
	}
	return (float) str_replace( array( ',', '₦', ' ' ), '', (string) $v );
}

function c1904_rq_get( $id ) {
	global $wpdb;
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'rq' ) . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore
	if ( ! $r ) {
		return null;
	}
	$r->items = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'rq_items' ) . ' WHERE rq_id = %d ORDER BY id', (int) $id ) ); // phpcs:ignore
	$r->log   = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'rq_log' ) . ' WHERE rq_id = %d ORDER BY id', (int) $id ) ); // phpcs:ignore
	$r->files = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'rq_files' ) . ' WHERE rq_id = %d ORDER BY id', (int) $id ) ); // phpcs:ignore
	return $r;
}

function c1904_rq_all( $limit = 200 ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'rq' ) . ' ORDER BY id DESC LIMIT %d', (int) $limit ) ); // phpcs:ignore
}

/** How many requisitions wait for the current user. */
function c1904_rq_waiting_count() {
	$n = 0;
	foreach ( c1904_rq_all( 200 ) as $r ) {
		if ( c1904_rq_my_turn( $r->status ) ) {
			$n++;
		}
	}
	return $n;
}

function c1904_rq_log( $id, $action, $note = '' ) {
	global $wpdb;
	$u = wp_get_current_user();
	$wpdb->insert( // phpcs:ignore
		c1904_table( 'rq_log' ),
		array(
			'rq_id'      => (int) $id,
			'user_id'    => (int) $u->ID,
			'user_name'  => mb_substr( (string) $u->display_name, 0, 120 ),
			'role_label' => function_exists( 'c1904_role_label' ) ? mb_substr( (string) c1904_role_label( $u ), 0, 40 ) : '',
			'action'     => mb_substr( $action, 0, 40 ),
			'note'       => $note,
			'created_at' => current_time( 'mysql' ),
		)
	);
	if ( function_exists( 'c1904_fin_audit' ) ) {
		c1904_fin_audit( 'Requisition', c1904_rq_ref( $id ) . ': ' . $action . ( '' !== $note ? ' - ' . mb_substr( $note, 0, 120 ) : '' ) );
	}
}

function c1904_rq_set_status( $id, $status, array $extra = array() ) {
	global $wpdb;
	$wpdb->update( c1904_table( 'rq' ), array_merge( array( 'status' => $status, 'updated_at' => current_time( 'mysql' ) ), $extra ), array( 'id' => (int) $id ) ); // phpcs:ignore
}

function c1904_rq_link( $rq = 'list', $args = array() ) {
	return c1904_staff_link( 'expenses', array_merge( array( 'rq' => $rq ), $args ) );
}

function c1904_rq_users( $role ) {
	return array_map( fn( $u ) => $u->user_email, get_users( array( 'blog_id' => get_current_blog_id(), 'role' => $role ) ) );
}

function c1904_rq_mail( array $to, $subject, array $lines, $id ) {
	$to = array_values( array_filter( array_unique( $to ), 'is_email' ) );
	if ( ! $to ) {
		return;
	}
	wp_mail( $to, $subject, implode( "\n\n", $lines ) . "\n\nOpen it: " . c1904_rq_link( 'view', array( 'id' => (int) $id ) ) . "\n\n1904 Group" );
}

function c1904_rq_creator_email( $rq ) {
	$u = get_userdata( (int) $rq->created_by );
	return $u ? array( $u->user_email ) : array();
}

function c1904_rq_ceo_emails() {
	$to = c1904_rq_users( 'c1904_ceo' );
	if ( ! $to ) {
		foreach ( get_super_admins() as $login ) {
			$u = get_user_by( 'login', $login );
			if ( $u ) {
				$to[] = $u->user_email;
			}
		}
	}
	return $to;
}

/* ---------- Stock data ---------- */

function c1904_inv_items() {
	global $wpdb;
	return (array) $wpdb->get_results( 'SELECT * FROM ' . c1904_table( 'inv_items' ) . ' WHERE active = 1 ORDER BY name' ); // phpcs:ignore
}

/** Latest count per item for one side: item_id => row. */
function c1904_inv_latest( $side ) {
	global $wpdb;
	$out  = array();
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'inv_counts' ) . ' WHERE side = %s ORDER BY id', $side ) ); // phpcs:ignore
	foreach ( $rows as $r ) {
		$out[ (int) $r->item_id ] = $r;
	}
	return $out;
}

function c1904_inv_side() {
	return c1904_rq_is_hr() ? 'proc' : ( c1904_rq_is_acct() ? 'acct' : '' );
}

function c1904_inv_find_or_add( $name, $unit ) {
	global $wpdb;
	$name = mb_substr( trim( $name ), 0, 160 );
	if ( '' === $name ) {
		return 0;
	}
	$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . c1904_table( 'inv_items' ) . ' WHERE LOWER(name) = %s LIMIT 1', strtolower( $name ) ) ); // phpcs:ignore
	if ( $id ) {
		$wpdb->update( c1904_table( 'inv_items' ), array( 'active' => 1 ), array( 'id' => $id ) ); // phpcs:ignore
		return $id;
	}
	$wpdb->insert( c1904_table( 'inv_items' ), array( 'name' => $name, 'unit' => mb_substr( $unit, 0, 20 ), 'active' => 1, 'created_at' => current_time( 'mysql' ) ) ); // phpcs:ignore
	return (int) $wpdb->insert_id;
}

function c1904_inv_record( $item_id, $side, $qty, $note = '' ) {
	global $wpdb;
	$wpdb->insert( // phpcs:ignore
		c1904_table( 'inv_counts' ),
		array(
			'item_id'    => (int) $item_id,
			'side'       => $side,
			'qty'        => round( (float) $qty, 2 ),
			'note'       => mb_substr( $note, 0, 160 ),
			'counted_by' => get_current_user_id(),
			'counted_at' => current_time( 'mysql' ),
		)
	);
}

/* ---------- Actions ---------- */

/** Reads the files picked in a multiple input into the one-file shape the proof saver expects. */
function c1904_rq_uploads( $key ) {
	$out = array();
	$f   = $_FILES[ $key ] ?? null; // phpcs:ignore
	if ( ! $f || ! isset( $f['name'] ) ) {
		return $out;
	}
	$names = (array) $f['name'];
	foreach ( $names as $i => $n ) {
		$err = (int) ( (array) $f['error'] )[ $i ];
		if ( UPLOAD_ERR_NO_FILE === $err || '' === $n ) {
			continue;
		}
		$out[] = array(
			'name'     => $n,
			'type'     => ( (array) $f['type'] )[ $i ] ?? '',
			'tmp_name' => ( (array) $f['tmp_name'] )[ $i ] ?? '',
			'error'    => $err,
			'size'     => ( (array) $f['size'] )[ $i ] ?? 0,
		);
	}
	return array_slice( $out, 0, 8 );
}

add_action( 'init', 'c1904_rq_post', 8 );

function c1904_rq_post() {
	if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! is_user_logged_in() ) {
		return;
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_rq_action'] ) ) { // phpcs:ignore
		return;
	}
	$action = sanitize_key( $_POST['c1904_rq_action'] ); // phpcs:ignore
	$id     = (int) ( $_POST['rq_id'] ?? 0 ); // phpcs:ignore
	$back   = $id ? c1904_rq_link( 'view', array( 'id' => $id ) ) : c1904_rq_link( 'list' );
	if ( ! c1904_rq_can_see() ) {
		c1904_redirect_with( c1904_staff_link( 'more' ), 'You cannot open requisitions.', true );
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904_rq'] ?? '' ) ), 'c1904_rq' ) ) { // phpcs:ignore
		c1904_redirect_with( $back, 'Your session expired. Please try again.', true );
	}
	$post = wp_unslash( $_POST ); // phpcs:ignore
	$note = mb_substr( trim( sanitize_textarea_field( $post['note'] ?? '' ) ), 0, 600 );
	$now  = current_time( 'mysql' );
	global $wpdb;

	/* ---- Stock ---- */
	if ( 'inv_add' === $action ) {
		if ( ! c1904_inv_side() ) {
			c1904_redirect_with( c1904_rq_link( 'stock' ), 'Only HR and the accountant can edit stock.', true );
		}
		$name = sanitize_text_field( $post['name'] ?? '' );
		if ( mb_strlen( $name ) < 2 ) {
			c1904_redirect_with( c1904_rq_link( 'stock' ), 'Type the item name.', true );
		}
		c1904_inv_find_or_add( $name, sanitize_text_field( $post['unit'] ?? '' ) );
		c1904_redirect_with( c1904_rq_link( 'stock' ), 'Added to the stock list.' );
	}
	if ( 'inv_count' === $action ) {
		$side = c1904_inv_side();
		if ( ! $side ) {
			c1904_redirect_with( c1904_rq_link( 'stock' ), 'Only HR and the accountant can count stock.', true );
		}
		$latest = c1904_inv_latest( $side );
		$n      = 0;
		foreach ( (array) ( $post['qty'] ?? array() ) as $item_id => $q ) {
			$item_id = (int) $item_id;
			if ( '' === trim( (string) $q ) || ! $item_id ) {
				continue;
			}
			$q = round( c1904_rq_money( $q ), 2 );
			if ( isset( $latest[ $item_id ] ) && abs( (float) $latest[ $item_id ]->qty - $q ) < 0.005 ) {
				continue; // Unchanged.
			}
			c1904_inv_record( $item_id, $side, $q, mb_substr( sanitize_text_field( $post['count_note'] ?? '' ), 0, 160 ) );
			$n++;
		}
		if ( function_exists( 'c1904_fin_audit' ) ) {
			c1904_fin_audit( 'Stock count', ( 'proc' === $side ? 'Procurement' : 'Accounts' ) . ': ' . $n . ' item(s) updated' );
		}
		c1904_redirect_with( c1904_rq_link( 'stock' ), $n ? $n . ' count' . ( 1 === $n ? '' : 's' ) . ' saved.' : 'Nothing changed.' );
	}

	/* ---- New requisition ---- */
	if ( 'create' === $action ) {
		if ( ! c1904_rq_is_hr() ) {
			c1904_redirect_with( c1904_rq_link( 'list' ), 'Only HR raises a requisition.', true );
		}
		$title = mb_substr( sanitize_text_field( $post['title'] ?? '' ), 0, 160 );
		$who   = mb_substr( sanitize_text_field( $post['requested_by'] ?? '' ), 0, 120 );
		$items = array();
		$total = 0;
		$names = (array) ( $post['it_name'] ?? array() );
		foreach ( $names as $i => $nm ) {
			$nm    = mb_substr( sanitize_text_field( $nm ), 0, 160 );
			$qty   = c1904_rq_money( ( (array) ( $post['it_qty'] ?? array() ) )[ $i ] ?? 0 );
			$price = c1904_rq_money( ( (array) ( $post['it_price'] ?? array() ) )[ $i ] ?? 0 );
			if ( '' === $nm && $qty <= 0 && $price <= 0 ) {
				continue;
			}
			if ( '' === $nm || $qty <= 0 || $price <= 0 ) {
				c1904_redirect_with( c1904_rq_link( 'new' ), 'Each item needs a name, a quantity and a price.', true );
			}
			$items[] = array(
				'category'  => mb_substr( sanitize_text_field( ( (array) ( $post['it_cat'] ?? array() ) )[ $i ] ?? '' ), 0, 80 ),
				'item'      => $nm,
				'qty'       => round( $qty, 2 ),
				'unit'      => mb_substr( sanitize_text_field( ( (array) ( $post['it_unit'] ?? array() ) )[ $i ] ?? '' ), 0, 20 ),
				'est_price' => round( $price, 2 ),
			);
			$total += $qty * $price;
		}
		if ( mb_strlen( $title ) < 3 || mb_strlen( $who ) < 2 || ! $items ) {
			c1904_redirect_with( c1904_rq_link( 'new' ), 'Give it a title, say who asked, and add at least one item.', true );
		}
		$side = in_array( $post['side'] ?? '', array( 'carwash', 'cafe', 'general' ), true ) ? $post['side'] : 'general';
		$need = sanitize_text_field( $post['needed_by'] ?? '' );
		$wpdb->insert( // phpcs:ignore
			c1904_table( 'rq' ),
			array(
				'title'        => $title,
				'requested_by' => $who,
				'dept'         => mb_substr( sanitize_text_field( $post['dept'] ?? '' ), 0, 80 ),
				'side'         => $side,
				'needed_by'    => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $need ) ? $need : null,
				'note'         => $note,
				'status'       => 'ACCOUNTS',
				'est_total'    => round( $total, 2 ),
				'created_by'   => get_current_user_id(),
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( ! $id ) {
			c1904_redirect_with( c1904_rq_link( 'new' ), 'It could not be saved. Please try again.', true );
		}
		foreach ( $items as $it ) {
			$wpdb->insert( c1904_table( 'rq_items' ), array_merge( array( 'rq_id' => $id ), $it ) ); // phpcs:ignore
		}
		c1904_rq_log( $id, 'Raised', 'HR vetted it for ' . $who . '. Estimate ' . c1904_naira( $total ) . '.' . ( '' !== $note ? ' ' . $note : '' ) );
		c1904_rq_mail( c1904_rq_users( 'c1904_accountant' ), 'New requisition ' . c1904_rq_ref( $id ) . ': ' . $title, array( 'HR raised a requisition for ' . $who . '.', $title . ' - estimate ' . c1904_naira( $total ), 'It is waiting for you to vet it.' ), $id );
		c1904_redirect_with( c1904_rq_link( 'view', array( 'id' => $id ) ), 'Sent to the accountant.' );
	}

	/* ---- Steps on an existing one ---- */
	$rq = c1904_rq_get( $id );
	if ( ! $rq ) {
		c1904_redirect_with( c1904_rq_link( 'list' ), 'That requisition was not found.', true );
	}
	$ref = c1904_rq_ref( $id );
	$yes = 'ok' === ( $post['decision'] ?? '' );

	if ( 'acct_vet' === $action && 'ACCOUNTS' === $rq->status && c1904_rq_is_acct() ) {
		if ( $yes ) {
			c1904_rq_log( $id, 'Accounts vetted', $note );
			c1904_rq_set_status( $id, 'CEO' );
			c1904_rq_mail( c1904_rq_ceo_emails(), 'Requisition to approve: ' . $rq->title, array( 'The accountant vetted ' . $ref . ' and sent it to you.', $rq->title . ' - ' . c1904_naira( $rq->est_total ) . ' for ' . $rq->requested_by ), $id );
			c1904_redirect_with( $back, 'Sent to the CEO.' );
		}
		if ( mb_strlen( $note ) < 3 ) {
			c1904_redirect_with( $back, 'Say why you are rejecting it.', true );
		}
		c1904_rq_log( $id, 'Rejected by accounts', $note );
		c1904_rq_set_status( $id, 'REJECTED', array( 'closed_at' => $now ) );
		c1904_rq_mail( c1904_rq_creator_email( $rq ), 'Requisition rejected: ' . $rq->title, array( 'The accountant rejected ' . $ref . '.', '"' . $note . '"' ), $id );
		c1904_redirect_with( $back, 'Rejected. HR has been told.' );
	}
	if ( 'ceo_decide' === $action && 'CEO' === $rq->status && c1904_rq_is_ceo() ) {
		if ( $yes ) {
			c1904_rq_log( $id, 'CEO approved', $note );
			c1904_rq_set_status( $id, 'APPROVED' );
			c1904_rq_mail( array_merge( c1904_rq_users( 'c1904_accountant' ), c1904_rq_creator_email( $rq ) ), 'Requisition approved: ' . $rq->title, array( 'The CEO approved ' . $ref . '.', $rq->title . ' - ' . c1904_naira( $rq->est_total ), 'The accountant can now release the money.' ), $id );
			c1904_redirect_with( $back, 'Approved. Accounts will release the money.' );
		}
		if ( mb_strlen( $note ) < 3 ) {
			c1904_redirect_with( $back, 'Say why you are rejecting it.', true );
		}
		c1904_rq_log( $id, 'Rejected by the CEO', $note );
		c1904_rq_set_status( $id, 'REJECTED', array( 'closed_at' => $now ) );
		c1904_rq_mail( array_merge( c1904_rq_users( 'c1904_accountant' ), c1904_rq_creator_email( $rq ) ), 'Requisition rejected: ' . $rq->title, array( 'The CEO rejected ' . $ref . '.', '"' . $note . '"' ), $id );
		c1904_redirect_with( $back, 'Rejected.' );
	}
	if ( 'disburse' === $action && 'APPROVED' === $rq->status && c1904_rq_is_acct() ) {
		$amt = c1904_rq_money( $post['amount'] ?? 0 );
		if ( $amt <= 0 ) {
			c1904_redirect_with( $back, 'Enter the amount released.', true );
		}
		$m = in_array( $post['method'] ?? '', array( 'Transfer', 'Cash', 'POS' ), true ) ? $post['method'] : 'Transfer';
		$r = mb_substr( sanitize_text_field( $post['reference'] ?? '' ), 0, 80 );
		c1904_rq_log( $id, 'Money released', c1904_naira( $amt ) . ' by ' . $m . ( '' !== $r ? ' (ref ' . $r . ')' : '' ) . ( '' !== $note ? '. ' . $note : '' ) );
		c1904_rq_set_status( $id, 'DISBURSED', array( 'released' => round( $amt, 2 ), 'disb_method' => $m, 'disb_ref' => $r ) );
		c1904_rq_mail( c1904_rq_creator_email( $rq ), 'Money released: ' . $rq->title, array( 'Accounts released ' . c1904_naira( $amt ) . ' for ' . $ref . '.', 'Buy the items, then send the proof and what was bought.' ), $id );
		c1904_redirect_with( $back, 'Recorded. HR has been told to buy.' );
	}
	if ( 'purchase' === $action && 'DISBURSED' === $rq->status && c1904_rq_is_hr() ) {
		$files = c1904_rq_uploads( 'proof' );
		if ( ! $files ) {
			c1904_redirect_with( $back, 'Add at least one photo of the receipt or what was bought.', true );
		}
		$sum  = 0;
		$rows = array();
		foreach ( $rq->items as $it ) {
			$q = c1904_rq_money( ( (array) ( $post['act_qty'] ?? array() ) )[ $it->id ] ?? '' );
			$a = c1904_rq_money( ( (array) ( $post['act_amount'] ?? array() ) )[ $it->id ] ?? '' );
			if ( $a < 0 || $q < 0 ) {
				c1904_redirect_with( $back, 'Quantities and amounts cannot be negative.', true );
			}
			$rows[ (int) $it->id ] = array( $q, $a, ! empty( ( (array) ( $post['to_stock'] ?? array() ) )[ $it->id ] ) );
			$sum                  += $a;
		}
		if ( $sum <= 0 ) {
			c1904_redirect_with( $back, 'Enter what each item cost.', true );
		}
		$saved = array();
		foreach ( $files as $f ) {
			$p = c1904_store_expense_proof( $f, 'requisition', '/1904-expenses/rq/' );
			if ( is_wp_error( $p ) ) {
				c1904_redirect_with( $back, $p->get_error_message(), true );
			}
			$saved[] = $p;
		}
		foreach ( $saved as $p ) {
			$wpdb->insert( c1904_table( 'rq_files' ), array( 'rq_id' => $id, 'proof_file' => $p['file'], 'proof_kind' => $p['kind'], 'created_by' => get_current_user_id(), 'created_at' => $now ) ); // phpcs:ignore
		}
		$byid = array();
		foreach ( $rq->items as $it ) {
			$byid[ (int) $it->id ] = $it;
		}
		foreach ( $rows as $iid => $v ) {
			$wpdb->update( c1904_table( 'rq_items' ), array( 'act_qty' => round( $v[0], 2 ), 'act_amount' => round( $v[1], 2 ), 'to_stock' => $v[2] ? 1 : 0 ), array( 'id' => $iid ) ); // phpcs:ignore
			if ( $v[2] && $v[0] > 0 && isset( $byid[ $iid ] ) ) { // Received into the procurement stock list.
				$sid  = c1904_inv_find_or_add( $byid[ $iid ]->item, $byid[ $iid ]->unit );
				$cur  = c1904_inv_latest( 'proc' );
				$have = isset( $cur[ $sid ] ) ? (float) $cur[ $sid ]->qty : 0;
				if ( $sid ) {
					c1904_inv_record( $sid, 'proc', $have + $v[0], 'Bought on ' . $ref );
				}
			}
		}
		c1904_rq_log( $id, 'Purchase proof sent', 'Spent ' . c1904_naira( $sum ) . ', ' . count( $saved ) . ' file(s).' . ( '' !== $note ? ' ' . $note : '' ) );
		c1904_rq_set_status( $id, 'PROOF', array( 'actual_total' => round( $sum, 2 ) ) );
		c1904_rq_mail( c1904_rq_users( 'c1904_accountant' ), 'Purchase proof to vet: ' . $rq->title, array( 'HR sent what was bought for ' . $ref . '.', 'Spent ' . c1904_naira( $sum ) . ' of ' . c1904_naira( $rq->released ) . ' released.' ), $id );
		c1904_redirect_with( $back, 'Sent to the accountant.' );
	}
	if ( 'close' === $action && 'PROOF' === $rq->status && c1904_rq_is_acct() ) {
		if ( $yes ) {
			c1904_rq_log( $id, 'Closed', 'Proof approved by accounts.' . ( '' !== $note ? ' ' . $note : '' ) );
			c1904_rq_set_status( $id, 'CLOSED', array( 'closed_at' => $now ) );
			c1904_rq_mail( c1904_rq_creator_email( $rq ), 'Requisition closed: ' . $rq->title, array( 'The accountant approved the proof for ' . $ref . '. It is closed.' ), $id );
			c1904_redirect_with( $back, 'Approved. This requisition is closed.' );
		}
		if ( mb_strlen( $note ) < 3 ) {
			c1904_redirect_with( $back, 'Say what HR must fix.', true );
		}
		c1904_rq_log( $id, 'Sent back to HR', $note );
		c1904_rq_set_status( $id, 'DISBURSED' );
		c1904_rq_mail( c1904_rq_creator_email( $rq ), 'Proof sent back: ' . $rq->title, array( 'The accountant sent the proof for ' . $ref . ' back.', '"' . $note . '"' ), $id );
		c1904_redirect_with( $back, 'Sent back to HR.' );
	}
	c1904_redirect_with( $back, 'That step is not available right now.', true );
}

/* ---------- Proof files (own viewer, same private folder) ---------- */

add_action(
	'init',
	function () {
		if ( 'rq' !== ( $_GET['c1904_file'] ?? '' ) || ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() ) { // phpcs:ignore
			return;
		}
		nocache_headers();
		if ( ! is_user_logged_in() || ! c1904_rq_can_see() ) {
			status_header( 403 );
			exit( 'Not allowed.' );
		}
		global $wpdb;
		$rel  = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT proof_file FROM ' . c1904_table( 'rq_files' ) . ' WHERE id = %d', (int) ( $_GET['id'] ?? 0 ) ) ); // phpcs:ignore
		$up   = wp_upload_dir( null, false );
		$path = $rel ? realpath( $up['basedir'] . '/' . ltrim( $rel, '/' ) ) : false;
		$root = realpath( $up['basedir'] . '/1904-expenses' );
		if ( ! $path || ! $root || 0 !== strpos( $path, $root . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) {
			status_header( 404 );
			exit( 'Not found.' );
		}
		c1904_stream_file( $path );
	},
	1
);

/* ---------- Screens ---------- */

function c1904_rq_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	$u    = C1904_URL . 'assets/';
	$v    = C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/requisitions.css' );
	echo '<link rel="stylesheet" href="' . esc_url( $u . 'requisitions.css?v=' . $v ) . '">'; // phpcs:ignore
	echo '<script src="' . esc_url( $u . 'requisitions.js?v=' . $v ) . '" defer></script>'; // phpcs:ignore
}

function c1904_rq_nonce( $action, $id = 0 ) {
	return '<input type="hidden" name="c1904_rq_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="rq_id" value="' . (int) $id . '"><input type="hidden" name="_c1904_rq" value="' . esc_attr( wp_create_nonce( 'c1904_rq' ) ) . '">';
}

function c1904_rq_chip( $status ) {
	$s = c1904_rq_states()[ $status ] ?? array( $status, '', 'grey' );
	return '<span class="rq-chip rq-chip--' . esc_attr( $s[2] ) . '">' . esc_html( $s[0] ) . '</span>';
}

function c1904_rq_side_label( $s ) {
	return array( 'carwash' => 'Car Wash', 'cafe' => 'Cafe', 'general' => 'General' )[ $s ] ?? 'General';
}

/** The two links shown on the normal Expenses screen. */
function c1904_rq_bar() {
	if ( ! c1904_rq_can_see() ) {
		return;
	}
	c1904_rq_assets();
	$n = c1904_rq_waiting_count();
	echo '<div class="rq-bar"><a class="rq-bar__a" href="' . esc_url( c1904_rq_link( 'list' ) ) . '"><b>Requisitions</b><small>' . ( $n ? (int) $n . ' waiting for you' : 'Track every request' ) . '</small>' . ( $n ? '<i class="rq-dot">' . (int) $n . '</i>' : '' ) . '</a><a class="rq-bar__a" href="' . esc_url( c1904_rq_link( 'stock' ) ) . '"><b>Stock</b><small>Procurement and accounts, side by side</small></a></div>'; // phpcs:ignore
}

/** Called at the top of the Expenses screen. True when it drew a screen of its own. */
function c1904_rq_route() {
	$rq = sanitize_key( $_GET['rq'] ?? '' ); // phpcs:ignore
	if ( '' === $rq ) {
		c1904_rq_bar();
		return false;
	}
	if ( ! c1904_rq_can_see() ) {
		return false;
	}
	c1904_rq_assets();
	echo '<div class="rq-top"><a class="rq-back" href="' . esc_url( c1904_staff_link( 'expenses' ) ) . '">' . c1904_icon( 'back' ) . 'Expenses</a><div class="rq-tabs"><a class="' . ( in_array( $rq, array( 'list', 'new', 'view' ), true ) ? 'is-on' : '' ) . '" href="' . esc_url( c1904_rq_link( 'list' ) ) . '">Requisitions</a><a class="' . ( in_array( $rq, array( 'stock', 'count' ), true ) ? 'is-on' : '' ) . '" href="' . esc_url( c1904_rq_link( 'stock' ) ) . '">Stock</a></div></div>'; // phpcs:ignore
	if ( 'new' === $rq && c1904_rq_is_hr() ) {
		c1904_rq_form( (int) ( $_GET['from'] ?? 0 ) ); // phpcs:ignore
	} elseif ( 'view' === $rq ) {
		$r = c1904_rq_get( (int) ( $_GET['id'] ?? 0 ) ); // phpcs:ignore
		if ( $r ) {
			c1904_rq_detail( $r );
		} else {
			echo c1904_empty( 'receipt', 'Not found', 'That requisition is not here.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_rq_link( 'list' ) ) . '">Back to the list</a>' ); // phpcs:ignore
		}
	} elseif ( 'stock' === $rq ) {
		c1904_rq_stock_view( c1904_inv_items(), c1904_inv_latest( 'proc' ), c1904_inv_latest( 'acct' ) );
	} elseif ( 'count' === $rq && c1904_inv_side() ) {
		c1904_rq_count_form( c1904_inv_items(), c1904_inv_latest( c1904_inv_side() ), c1904_inv_side() );
	} else {
		c1904_rq_list( c1904_rq_all(), sanitize_key( $_GET['f'] ?? '' ) ); // phpcs:ignore
	}
	return true;
}

/* ---- List ---- */

function c1904_rq_card( $r ) {
	$st   = c1904_rq_states()[ $r->status ] ?? array( $r->status, '', 'grey' );
	$mine = c1904_rq_my_turn( $r->status );
	$amt  = null !== $r->actual_total ? $r->actual_total : ( null !== $r->released ? $r->released : $r->est_total );
	$wait = c1904_rq_turn( $r->status ) ? 'Waiting on ' . c1904_rq_turn_label( $r->status ) : $st[1];
	return '<a class="rq-card' . ( $mine ? ' is-mine' : '' ) . '" href="' . esc_url( c1904_rq_link( 'view', array( 'id' => (int) $r->id ) ) ) . '"><div class="rq-card__top"><small>' . esc_html( c1904_rq_ref( $r->id ) ) . ' · ' . esc_html( c1904_rq_side_label( $r->side ) ) . '</small>' . c1904_rq_chip( $r->status ) . '</div><b class="rq-card__title">' . esc_html( $r->title ) . '</b><div class="rq-card__row"><span>' . esc_html( $r->requested_by ) . ( $r->dept ? ' · ' . esc_html( $r->dept ) : '' ) . '</span><b>' . esc_html( c1904_naira( $amt ) ) . '</b></div><div class="rq-card__foot">' . ( $mine ? '<em>Your turn</em>' : '<span>' . esc_html( $wait ) . '</span>' ) . '<span>' . esc_html( mysql2date( 'j M', $r->created_at ) ) . '</span></div></a>'; // phpcs:ignore
}

function c1904_rq_list( array $rows, $f = '' ) {
	$open = array_filter( $rows, fn( $r ) => ! in_array( $r->status, array( 'CLOSED', 'REJECTED' ), true ) );
	$mine = array_filter( $rows, fn( $r ) => c1904_rq_my_turn( $r->status ) );
	$done = array_filter( $rows, fn( $r ) => in_array( $r->status, array( 'CLOSED', 'REJECTED' ), true ) );
	$f    = in_array( $f, array( 'mine', 'open', 'done' ), true ) ? $f : ( $mine ? 'mine' : 'open' );
	$show = array( 'mine' => $mine, 'open' => $open, 'done' => $done )[ $f ];
	if ( c1904_rq_is_hr() ) {
		echo '<a class="ui-btn ui-btn--block" href="' . esc_url( c1904_rq_link( 'new' ) ) . '">' . c1904_icon( 'plus' ) . 'New requisition</a>'; // phpcs:ignore
	}
	echo '<div class="ui-hscroll ui-ranges">';
	foreach ( array( 'mine' => array( 'Needs me', $mine ), 'open' => array( 'In progress', $open ), 'done' => array( 'Closed', $done ) ) as $k => $v ) {
		echo '<a class="ui-chip ' . ( $k === $f ? 'is-on' : '' ) . '" href="' . esc_url( c1904_rq_link( 'list', array( 'f' => $k ) ) ) . '">' . esc_html( $v[0] ) . ' <span class="rq-n">' . count( $v[1] ) . '</span></a>';
	}
	echo '</div><div class="rq-cards">';
	if ( ! $show ) {
		echo c1904_empty( 'receipt', 'mine' === $f ? 'Nothing waiting for you' : 'Nothing here yet', c1904_rq_is_hr() ? 'When a head of department asks for something, vet it and raise a requisition.' : 'Requisitions will show here as HR raises them.' ); // phpcs:ignore
	}
	foreach ( $show as $r ) {
		echo c1904_rq_card( $r ); // phpcs:ignore
	}
	echo '</div>';
}

/* ---- Form ---- */

function c1904_rq_item_row( $i, $d = array() ) {
	$units = array( 'pcs', 'kg', 'litres', 'bags', 'boxes', 'packs', 'rolls', 'gallons' );
	$unit  = (string) ( $d['unit'] ?? '' );
	$h     = '<div class="rq-item" data-rq-item><div class="rq-item__head"><b>Item</b><button type="button" class="rq-x" data-rq-del aria-label="Remove this item">' . c1904_icon( 'close' ) . '</button></div>';
	$h    .= '<label class="ui-field"><span>What is it?</span><input type="text" name="it_name[]" value="' . esc_attr( $d['item'] ?? '' ) . '" placeholder="e.g. Car shampoo, 25L" maxlength="160" autocapitalize="sentences"></label>';
	$h    .= '<label class="ui-field"><span>Category <small>same list as expenses</small></span><input type="text" name="it_cat[]" list="rq-cats" value="' . esc_attr( $d['category'] ?? '' ) . '" placeholder="Pick or type" maxlength="80"></label>';
	$h    .= '<div class="rq-grid"><label class="ui-field"><span>Qty</span><input type="text" inputmode="decimal" name="it_qty[]" value="' . esc_attr( $d['qty'] ?? '' ) . '" data-rq-qty placeholder="1"></label>';
	$h    .= '<label class="ui-field"><span>Unit</span><select name="it_unit[]"><option value="">-</option>';
	foreach ( $units as $u ) {
		$h .= '<option' . ( $u === $unit ? ' selected' : '' ) . '>' . esc_html( $u ) . '</option>';
	}
	$h .= '</select></label><label class="ui-field"><span>Price each (₦)</span><input type="text" inputmode="decimal" name="it_price[]" value="' . esc_attr( $d['est_price'] ?? '' ) . '" data-rq-price placeholder="0"></label></div>';
	return $h . '<div class="rq-item__sum">Line total <b data-rq-line>₦0</b></div></div>';
}

function c1904_rq_form( $from = 0 ) {
	$d = array( 'title' => '', 'requested_by' => '', 'dept' => '', 'side' => 'general', 'note' => '', 'items' => array() );
	if ( $from ) {
		$o = c1904_rq_get( $from );
		if ( $o ) {
			$d = array( 'title' => $o->title, 'requested_by' => $o->requested_by, 'dept' => $o->dept, 'side' => $o->side, 'note' => '', 'items' => array_map( fn( $i ) => (array) $i, $o->items ) );
		}
	}
	$cats = c1904_expense_categories();
	if ( function_exists( 'c1904_expense_custom_categories' ) ) {
		$cats = array_merge( $cats, c1904_expense_custom_categories() );
	}
	echo '<form method="post" class="ui-form rq-form" autocomplete="off" data-rq-form data-busy>' . c1904_rq_nonce( 'create' ); // phpcs:ignore
	echo '<datalist id="rq-cats">';
	foreach ( $cats as $c ) {
		echo '<option value="' . esc_attr( $c ) . '">';
	}
	echo '</datalist>';
	echo '<section class="ui-step"><h3><span>1</span>Who is asking?</h3>';
	echo '<p class="ui-fine">Heads of department do not use the app. You vet the request, then raise it here.</p>';
	echo '<label class="ui-field"><span>Head of department</span><input type="text" name="requested_by" required value="' . esc_attr( $d['requested_by'] ) . '" placeholder="Who asked for this?" autocapitalize="words" maxlength="120"></label>';
	echo '<label class="ui-field"><span>Department <small>optional</small></span><input type="text" name="dept" value="' . esc_attr( $d['dept'] ) . '" placeholder="e.g. Kitchen, Wash bay, Office" maxlength="80"></label>';
	echo '<div class="ui-seg ui-seg--chips" role="radiogroup" aria-label="Business">';
	foreach ( array( 'general' => 'General', 'carwash' => 'Car Wash', 'cafe' => 'Cafe' ) as $k => $l ) {
		echo '<label><input type="radio" name="side" value="' . esc_attr( $k ) . '"' . ( $k === $d['side'] ? ' checked' : '' ) . '><span>' . esc_html( $l ) . '</span></label>';
	}
	echo '</div></section>';
	echo '<section class="ui-step"><h3><span>2</span>What is needed?</h3>';
	echo '<label class="ui-field"><span>Title</span><input type="text" name="title" required value="' . esc_attr( $d['title'] ) . '" placeholder="e.g. Monthly washing materials" maxlength="160" autocapitalize="sentences"></label>';
	echo '<div data-rq-items>';
	$rows = $d['items'] ? $d['items'] : array( array() );
	foreach ( $rows as $i => $it ) {
		echo c1904_rq_item_row( $i, $it ); // phpcs:ignore
	}
	echo '</div><template data-rq-tpl>' . c1904_rq_item_row( 0 ) . '</template>'; // phpcs:ignore
	echo '<button type="button" class="ui-btn ui-btn--ghost ui-btn--block" data-rq-add>' . c1904_icon( 'plus' ) . 'Add another item</button>'; // phpcs:ignore
	echo '<div class="rq-total">Estimate <b data-rq-total>₦0</b></div>';
	echo '<label class="ui-field"><span>Needed by <small>optional</small></span><input type="date" name="needed_by"></label>';
	echo '<label class="ui-field"><span>Note <small>optional</small></span><textarea name="note" rows="2" maxlength="600" placeholder="Anything the accountant or CEO should know"></textarea></label></section>';
	echo '<button class="ui-btn ui-btn--block" type="submit">Send to the accountant</button></form>';
}

/* ---- Detail ---- */

function c1904_rq_steps( $status ) {
	$steps = array( 'Raised', 'Accounts', 'CEO', 'Money out', 'Bought', 'Closed' );
	$at    = array( 'ACCOUNTS' => 1, 'CEO' => 2, 'APPROVED' => 3, 'DISBURSED' => 4, 'PROOF' => 5, 'CLOSED' => 6, 'REJECTED' => -1 )[ $status ] ?? 0;
	$h     = '<ol class="rq-steps' . ( -1 === $at ? ' is-rejected' : '' ) . '">';
	foreach ( $steps as $i => $s ) {
		$cls = -1 === $at ? ( 0 === $i ? 'is-done' : '' ) : ( $i < $at ? 'is-done' : ( $i === $at ? 'is-now' : '' ) );
		$h  .= '<li class="' . $cls . '"><i>' . ( 'is-done' === $cls ? c1904_icon( 'check' ) : (int) ( $i + 1 ) ) . '</i><span>' . esc_html( $s ) . '</span></li>';
	}
	return $h . '</ol>';
}

function c1904_rq_qty( $n, $unit = '' ) {
	return rtrim( rtrim( number_format( (float) $n, 2 ), '0' ), '.' ) . ( $unit ? ' ' . $unit : '' );
}

function c1904_rq_detail( $r ) {
	$st    = c1904_rq_states()[ $r->status ] ?? array( $r->status, '', 'grey' );
	$mine  = c1904_rq_my_turn( $r->status );
	$bought = null !== $r->actual_total;
	echo '<section class="rq-head"><div class="rq-head__top"><small>' . esc_html( c1904_rq_ref( $r->id ) ) . ' · ' . esc_html( c1904_rq_side_label( $r->side ) ) . '</small>' . c1904_rq_chip( $r->status ) . '</div><h2>' . esc_html( $r->title ) . '</h2>'; // phpcs:ignore
	echo '<p>' . ( $mine ? '<b>Your turn.</b> ' : '' ) . esc_html( c1904_rq_turn( $r->status ) ? 'Waiting on ' . c1904_rq_turn_label( $r->status ) . '. ' . $st[1] : $st[1] ) . '</p></section>';
	echo c1904_rq_steps( $r->status ); // phpcs:ignore
	echo '<section class="ui-sec"><div class="ui-card rq-facts">';
	foreach ( array(
		'Asked by' => $r->requested_by . ( $r->dept ? ' · ' . $r->dept : '' ),
		'Estimate' => c1904_naira( $r->est_total ),
		'Released' => null !== $r->released ? c1904_naira( $r->released ) . ' · ' . $r->disb_method . ( $r->disb_ref ? ' · ref ' . $r->disb_ref : '' ) : '',
		'Spent'    => $bought ? c1904_naira( $r->actual_total ) : '',
		'Change'   => $bought && null !== $r->released ? c1904_naira( (float) $r->released - (float) $r->actual_total ) : '',
		'Needed by' => $r->needed_by ? mysql2date( 'j M Y', $r->needed_by . ' 12:00:00' ) : '',
	) as $k => $v ) {
		if ( '' !== (string) $v ) {
			echo '<div><span>' . esc_html( $k ) . '</span><b>' . esc_html( $v ) . '</b></div>';
		}
	}
	echo '</div></section>';
	if ( $r->note ) {
		echo '<p class="ui-fine rq-note">' . esc_html( $r->note ) . '</p>';
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Items</h3></div><div class="ui-card rq-lines">';
	foreach ( $r->items as $it ) {
		$line = (float) $it->qty * (float) $it->est_price;
		echo '<div class="rq-line"><div><b>' . esc_html( $it->item ) . '</b><small>' . esc_html( c1904_rq_qty( $it->qty, $it->unit ) ) . ' × ' . esc_html( c1904_naira( $it->est_price ) ) . ( $it->category ? ' · ' . esc_html( $it->category ) : '' ) . '</small>';
		if ( null !== $it->act_amount ) {
			echo '<small class="rq-got">Got ' . esc_html( c1904_rq_qty( $it->act_qty, $it->unit ) ) . ' for ' . esc_html( c1904_naira( $it->act_amount ) ) . ( $it->to_stock ? ' · into stock' : '' ) . '</small>';
		}
		echo '</div><b>' . esc_html( c1904_naira( $line ) ) . '</b></div>';
	}
	echo '</div></section>';
	if ( $r->files ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Proof of purchase</h3></div><div class="rq-proofs">';
		foreach ( $r->files as $f ) {
			$u = add_query_arg( array( 'c1904_file' => 'rq', 'id' => (int) $f->id ), home_url( '/' ) );
			echo '<a href="' . esc_url( $u ) . '" target="_blank" rel="noopener">' . ( 'video' === $f->proof_kind ? '<span class="rq-vid">' . c1904_icon( 'video' ) . '</span>' : '<img loading="lazy" src="' . esc_url( $u ) . '" alt="Proof">' ) . '</a>'; // phpcs:ignore
		}
		echo '</div></section>';
	}
	c1904_rq_actions( $r );
	if ( 'REJECTED' === $r->status && c1904_rq_is_hr() ) {
		echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( c1904_rq_link( 'new', array( 'from' => (int) $r->id ) ) ) . '">Raise it again with changes</a>';
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Tracking</h3></div><ol class="rq-log">';
	foreach ( array_reverse( $r->log ) as $l ) {
		echo '<li><i></i><div><b>' . esc_html( $l->action ) . '</b><small>' . esc_html( $l->user_name ) . ( $l->role_label ? ' · ' . esc_html( $l->role_label ) : '' ) . ' · ' . esc_html( mysql2date( 'j M, g:i a', $l->created_at ) ) . '</small>' . ( $l->note ? '<p>' . esc_html( $l->note ) . '</p>' : '' ) . '</div></li>';
	}
	echo '</ol></section>';
}

function c1904_rq_decide_form( $r, $action, $label_ok, $label_no, $hint ) {
	echo '<section class="ui-sec rq-act"><div class="ui-sec__head"><h3>Your turn</h3></div><form method="post" class="ui-form ui-card" data-busy>' . c1904_rq_nonce( $action, $r->id ); // phpcs:ignore
	echo '<label class="ui-field"><span>Note <small>' . esc_html( $hint ) . '</small></span><textarea name="note" rows="2" maxlength="600"></textarea></label>';
	echo '<div class="rq-btns"><button class="ui-btn" name="decision" value="ok" type="submit">' . esc_html( $label_ok ) . '</button><button class="ui-btn ui-btn--ghost rq-no" name="decision" value="no" type="submit">' . esc_html( $label_no ) . '</button></div></form></section>';
}

function c1904_rq_actions( $r ) {
	if ( ! c1904_rq_my_turn( $r->status ) ) {
		return;
	}
	if ( 'ACCOUNTS' === $r->status ) {
		c1904_rq_decide_form( $r, 'acct_vet', 'Vetted, send to CEO', 'Reject', 'needed if you reject' );
	} elseif ( 'CEO' === $r->status ) {
		c1904_rq_decide_form( $r, 'ceo_decide', 'Approve', 'Reject', 'needed if you reject' );
	} elseif ( 'APPROVED' === $r->status ) {
		echo '<section class="ui-sec rq-act"><div class="ui-sec__head"><h3>Release the money</h3></div><form method="post" class="ui-form ui-card" data-busy>' . c1904_rq_nonce( 'disburse', $r->id ); // phpcs:ignore
		echo '<label class="ui-field"><span>Amount (₦)</span><input type="text" inputmode="decimal" name="amount" value="' . esc_attr( rtrim( rtrim( number_format( (float) $r->est_total, 2, '.', '' ), '0' ), '.' ) ) . '" required></label>';
		echo '<label class="ui-field"><span>How</span><select name="method"><option>Transfer</option><option>Cash</option><option>POS</option></select></label>';
		echo '<label class="ui-field"><span>Reference <small>optional</small></span><input type="text" name="reference" maxlength="80" placeholder="Transfer ref or receipt number"></label>';
		echo '<label class="ui-field"><span>Note <small>optional</small></span><textarea name="note" rows="2" maxlength="600"></textarea></label>';
		echo '<button class="ui-btn ui-btn--block" type="submit">Money released</button></form></section>';
	} elseif ( 'DISBURSED' === $r->status ) {
		echo '<section class="ui-sec rq-act"><div class="ui-sec__head"><h3>What was bought</h3></div><form method="post" enctype="multipart/form-data" class="ui-form ui-card" data-busy>' . c1904_rq_nonce( 'purchase', $r->id ); // phpcs:ignore
		echo '<p class="ui-fine">Released: ' . esc_html( c1904_naira( $r->released ) ) . '. Fill in what you really got and what it cost, then add the receipts or photos.</p>';
		foreach ( $r->items as $it ) {
			echo '<div class="rq-buy"><b>' . esc_html( $it->item ) . '</b><small>Asked for ' . esc_html( c1904_rq_qty( $it->qty, $it->unit ) ) . '</small><div class="rq-grid rq-grid--2"><label class="ui-field"><span>Got</span><input type="text" inputmode="decimal" name="act_qty[' . (int) $it->id . ']" value="' . esc_attr( null !== $it->act_qty ? $it->act_qty : $it->qty ) . '"></label><label class="ui-field"><span>Cost (₦)</span><input type="text" inputmode="decimal" name="act_amount[' . (int) $it->id . ']" value="' . esc_attr( null !== $it->act_amount ? $it->act_amount : (float) $it->qty * (float) $it->est_price ) . '"></label></div><label class="rq-check"><input type="checkbox" name="to_stock[' . (int) $it->id . ']" value="1"' . ( $it->to_stock ? ' checked' : '' ) . '><span>Add to stock</span></label></div>'; // phpcs:ignore
		}
		echo '<label class="ui-field"><span>Receipts and photos <small>up to 8</small></span><input type="file" name="proof[]" accept="image/*,video/*" multiple required></label>';
		echo '<label class="ui-field"><span>Note <small>optional</small></span><textarea name="note" rows="2" maxlength="600"></textarea></label>';
		echo '<button class="ui-btn ui-btn--block" type="submit">Send to accounts</button></form></section>';
	} elseif ( 'PROOF' === $r->status ) {
		c1904_rq_decide_form( $r, 'close', 'Approve and close', 'Send back', 'needed if you send it back' );
	}
}

/* ---- Stock ---- */

function c1904_rq_qty_cell( $row ) {
	if ( ! $row ) {
		return '<em class="rq-none">not counted</em>';
	}
	return '<b>' . esc_html( c1904_rq_qty( $row->qty ) ) . '</b><small>' . esc_html( mysql2date( 'j M', $row->counted_at ) ) . '</small>';
}

function c1904_rq_stock_view( array $items, array $proc, array $acct ) {
	$diff = 0;
	foreach ( $items as $it ) {
		$p = $proc[ (int) $it->id ] ?? null;
		$a = $acct[ (int) $it->id ] ?? null;
		if ( $p && $a && abs( (float) $p->qty - (float) $a->qty ) >= 0.005 ) {
			$diff++;
		}
	}
	$side = c1904_inv_side();
	echo '<section class="rq-head"><h2>Stock, side by side</h2><p>Procurement keeps one count and the accountant takes stock on their own. Any difference shows up in amber.</p>' . ( $diff ? '<p class="rq-warn"><b>' . (int) $diff . '</b> item' . ( 1 === $diff ? '' : 's' ) . ' do not match.</p>' : '' ) . '</section>'; // phpcs:ignore
	if ( $side ) {
		echo '<a class="ui-btn ui-btn--block" href="' . esc_url( c1904_rq_link( 'count' ) ) . '">' . c1904_icon( 'check' ) . ( 'proc' === $side ? 'Update procurement stock' : 'Take stock (accounts)' ) . '</a>'; // phpcs:ignore
	}
	echo '<section class="ui-sec"><div class="ui-card rq-stock"><div class="rq-stock__h"><span>Item</span><span>Procurement</span><span>Accounts</span><span>Gap</span></div>';
	if ( ! $items ) {
		echo '<p class="ui-fine">No stock items yet. Add the first one below.</p>';
	}
	foreach ( $items as $it ) {
		$p   = $proc[ (int) $it->id ] ?? null;
		$a   = $acct[ (int) $it->id ] ?? null;
		$gap = $p && $a ? (float) $a->qty - (float) $p->qty : null;
		$cls = null === $gap ? 'is-open' : ( abs( $gap ) < 0.005 ? 'is-ok' : 'is-off' );
		echo '<div class="rq-stock__r ' . $cls . '"><span><b>' . esc_html( $it->name ) . '</b>' . ( $it->unit ? '<small>' . esc_html( $it->unit ) . '</small>' : '' ) . '</span><span>' . c1904_rq_qty_cell( $p ) . '</span><span>' . c1904_rq_qty_cell( $a ) . '</span><span class="rq-gap">' . ( null === $gap ? '-' : ( abs( $gap ) < 0.005 ? 'Match' : ( $gap > 0 ? '+' : '' ) . esc_html( c1904_rq_qty( $gap ) ) ) ) . '</span></div>'; // phpcs:ignore
	}
	echo '</div></section>';
	if ( $side ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Add an item to the list</h3></div><form method="post" class="ui-form ui-card" data-busy>' . c1904_rq_nonce( 'inv_add' ) . '<div class="rq-grid rq-grid--2"><label class="ui-field"><span>Name</span><input type="text" name="name" required maxlength="160" placeholder="e.g. Car shampoo"></label><label class="ui-field"><span>Unit</span><input type="text" name="unit" maxlength="20" placeholder="litres, bags…"></label></div><button class="ui-btn ui-btn--ghost ui-btn--block" type="submit">Add item</button></form></section>'; // phpcs:ignore
	}
}

function c1904_rq_count_form( array $items, array $mine, $side ) {
	echo '<section class="rq-head"><h2>' . ( 'proc' === $side ? 'Procurement stock' : 'Stock taking' ) . '</h2><p>' . ( 'proc' === $side ? 'Update what you are holding.' : 'Count what is on the shelf. Do not look at the procurement figures first.' ) . ' Leave a box empty to skip it.</p></section>'; // phpcs:ignore
	echo '<form method="post" class="ui-form" data-busy>' . c1904_rq_nonce( 'inv_count' ) . '<div class="ui-card rq-count">'; // phpcs:ignore
	if ( ! $items ) {
		echo '<p class="ui-fine">Add items on the Stock page first.</p>';
	}
	foreach ( $items as $it ) {
		$row = $mine[ (int) $it->id ] ?? null;
		echo '<label class="rq-count__r"><span><b>' . esc_html( $it->name ) . '</b>' . ( $it->unit ? '<small>' . esc_html( $it->unit ) . '</small>' : '' ) . '</span><input type="text" inputmode="decimal" name="qty[' . (int) $it->id . ']" value="' . ( $row ? esc_attr( c1904_rq_qty( $row->qty ) ) : '' ) . '" placeholder="-"></label>'; // phpcs:ignore
	}
	echo '</div><label class="ui-field"><span>Note <small>optional</small></span><input type="text" name="count_note" maxlength="160" placeholder="e.g. Monthly stock take"></label><button class="ui-btn ui-btn--block" type="submit">Save counts</button></form>';
}

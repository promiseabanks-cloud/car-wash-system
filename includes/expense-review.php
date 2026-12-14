<?php
/**
 * Expense review for the Accountant (2026-12-10).
 *
 * The Accountant gets an Expenses tab that is view-only: no adding, no voiding. They can
 * raise a Flag or a Query on any expense. Managers, the CEO and super admins answer it
 * and anyone involved can mark it resolved. Every flag is written to the finance audit trail.
 *
 * Cap c1904_expense_view = may see the Expenses tab and its proofs without being able to log.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Sees expenses (view only) and can raise flags. */
function c1904_exp_can_view() {
	return is_user_logged_in() && current_user_can( 'c1904_expense_view' );
}

/** Raises flags: viewers who are not managers. */
function c1904_exp_can_flag() {
	return c1904_exp_can_view() && ! current_user_can( 'c1904_manage' );
}

/** Answers flags: managers, the CEO and super admins. */
function c1904_exp_can_answer() {
	return is_user_logged_in() && current_user_can( 'c1904_manage' ) && c1904_can_expenses();
}

/* ---------- Setup: capability and table ---------- */

add_action(
	'init',
	function () {
		if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() ) {
			return;
		}
		$r = get_role( 'c1904_accountant' );
		if ( $r && ! $r->has_cap( 'c1904_expense_view' ) ) {
			$r->add_cap( 'c1904_expense_view' );
		}
		if ( $r && ! $r->has_cap( 'c1904_expenses' ) ) {
			$r->add_cap( 'c1904_expenses' ); // Opens the screen; c1904_can_expenses() still says no for view-only people.
		}
		if ( (int) get_site_option( 'c1904_expr_db', 0 ) >= 1 ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$t = c1904_table( 'expense_flags' );
		dbDelta(
			"CREATE TABLE $t (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			expense_id BIGINT UNSIGNED NOT NULL,
			kind VARCHAR(10) NOT NULL DEFAULT 'flag',
			note TEXT NOT NULL,
			raised_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(10) NOT NULL DEFAULT 'open',
			reply TEXT NULL,
			replied_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			replied_at DATETIME NULL,
			closed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			closed_at DATETIME NULL,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY expense_id (expense_id),
			KEY status (status)
		) " . $wpdb->get_charset_collate() . ';'
		);
		update_site_option( 'c1904_expr_db', 1 );
	},
	3
);

/* ---------- Data ---------- */

/** All flags grouped by expense id (the table is small, one read per page). */
function c1904_exp_flag_map( $fresh = false ) {
	static $map = null;
	if ( null === $map || $fresh ) {
		global $wpdb;
		$map  = array();
		$rows = $wpdb->get_results( 'SELECT * FROM ' . c1904_table( 'expense_flags' ) . ' ORDER BY id ASC' ); // phpcs:ignore
		foreach ( (array) $rows as $f ) {
			$map[ (int) $f->expense_id ][] = $f;
		}
	}
	return $map;
}

/** Flags still being worked on, newest first, with their expense. */
function c1904_exp_live_flags( $limit = 8 ) {
	global $wpdb;
	$ft = c1904_table( 'expense_flags' );
	$et = c1904_table( 'expenses' );
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT f.*, e.category, e.amount, e.spent_on, e.item FROM $ft f JOIN $et e ON e.id = f.expense_id WHERE f.status <> 'closed' ORDER BY f.id DESC LIMIT %d", (int) $limit ) ); // phpcs:ignore
}

function c1904_exp_live_count() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . c1904_table( 'expense_flags' ) . " WHERE status <> 'closed'" ); // phpcs:ignore
}

function c1904_exp_user_name( $id ) {
	$u = get_userdata( (int) $id );
	return $u ? $u->display_name : 'Someone';
}

/* ---------- Pieces on the Expenses screen ---------- */

/** Small tag on an expense row when it has a live flag. */
function c1904_exp_review_badge( $expense_id ) {
	$flags = c1904_exp_flag_map()[ (int) $expense_id ] ?? array();
	$state = '';
	foreach ( $flags as $f ) {
		if ( 'open' === $f->status ) {
			$state = 'open';
			break;
		}
		if ( 'answered' === $f->status ) {
			$state = 'answered';
		}
	}
	if ( ! $state ) {
		return '';
	}
	return ' <em class="ui-side-tag ui-side--both">' . ( 'open' === $state ? 'Flagged' : 'Answered' ) . '</em>';
}

function c1904_exp_review_styles() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	echo '<style>.ui-expr{margin-top:14px;padding-top:12px;border-top:1px solid var(--soft,rgba(0,0,0,.1))}.ui-expr h4{margin:0 0 8px;font-size:13px;letter-spacing:.02em}.ui-expr__item{padding:10px 12px;border-radius:12px;background:var(--soft,rgba(0,0,0,.05));margin-bottom:8px}.ui-expr__item p{margin:4px 0 0;font-size:14px;line-height:1.45}.ui-expr__item small{opacity:.7}.ui-expr__reply{padding-left:10px;border-left:2px solid currentColor}.ui-expr textarea,.ui-expr input[type=text]{width:100%;box-sizing:border-box;border:1px solid var(--soft,rgba(0,0,0,.18));border-radius:12px;padding:10px 12px;background:transparent;color:inherit;font:inherit;margin:6px 0}.ui-expr__btns{display:flex;gap:8px;flex-wrap:wrap}.ui-expr form{margin:0}</style>';
}

/** The flag thread on one expense, plus the forms each person may use. */
function c1904_exp_review_card( $e ) {
	$flags  = c1904_exp_flag_map()[ (int) $e->id ] ?? array();
	$can_a  = c1904_exp_can_answer();
	$can_f  = c1904_exp_can_flag();
	$void   = 'VOID' === $e->status;
	if ( ! $flags && ( ! $can_f || $void ) ) {
		return;
	}
	c1904_exp_review_styles();
	echo '<div class="ui-expr"><h4>Flags and queries</h4>';
	foreach ( $flags as $f ) {
		$closed = 'closed' === $f->status;
		echo '<div class="ui-expr__item' . ( $closed ? ' is-closed' : '' ) . '"><b>' . esc_html( 'query' === $f->kind ? 'Query' : 'Flag' ) . '</b> <small>' . esc_html( c1904_exp_user_name( $f->raised_by ) . ' · ' . mysql2date( 'j M, g:i a', $f->created_at ) . ' · ' . ( 'open' === $f->status ? 'waiting for an answer' : ( 'answered' === $f->status ? 'answered' : 'resolved' ) ) ) . '</small><p>' . esc_html( $f->note ) . '</p>';
		if ( $f->reply ) {
			echo '<p class="ui-expr__reply"><b>' . esc_html( c1904_exp_user_name( $f->replied_by ) ) . ':</b> ' . esc_html( $f->reply ) . '</p>';
		}
		if ( ! $closed ) {
			if ( $can_a ) {
				echo '<form method="post">' . c1904_s_nonce( 'answer_flag' ) . '<input type="hidden" name="flag_id" value="' . (int) $f->id . '"><input type="text" name="reply" maxlength="500" required placeholder="' . esc_attr( $f->reply ? 'Update your answer' : 'Your answer' ) . '" aria-label="Your answer"><div class="ui-expr__btns"><button class="ui-btn ui-btn--sm">' . ( $f->reply ? 'Update answer' : 'Answer' ) . '</button></div></form>'; // phpcs:ignore
			}
			if ( $can_a || ( $can_f && (int) $f->raised_by === get_current_user_id() ) ) {
				echo '<form method="post" style="margin-top:6px">' . c1904_s_nonce( 'close_flag' ) . '<input type="hidden" name="flag_id" value="' . (int) $f->id . '"><button class="ui-btn ui-btn--sm ui-btn--ghost">Mark resolved</button></form>'; // phpcs:ignore
			}
		}
		echo '</div>';
	}
	if ( $can_f && ! $void ) {
		echo '<form method="post">' . c1904_s_nonce( 'flag_expense' ) . '<input type="hidden" name="expense_id" value="' . (int) $e->id . '"><textarea name="note" rows="2" maxlength="500" required placeholder="What looks wrong, or what do you need to know?" aria-label="Flag or query note"></textarea><div class="ui-expr__btns"><button class="ui-btn ui-btn--sm" name="kind" value="flag">Flag this</button><button class="ui-btn ui-btn--sm ui-btn--ghost" name="kind" value="query">Ask a question</button></div></form>'; // phpcs:ignore
	}
	echo '</div>';
}

/** Flags waiting on someone, shown at the top of the Expenses screen. */
function c1904_exp_review_banner() {
	if ( ! c1904_exp_can_view() && ! c1904_exp_can_answer() ) {
		return;
	}
	$n = c1904_exp_live_count();
	if ( $n < 1 ) {
		return;
	}
	c1904_exp_review_styles();
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Flagged expenses · ' . (int) $n . '</h3></div><div class="ui-card ui-expr" style="margin-top:0;border-top:0;padding:12px">';
	foreach ( c1904_exp_live_flags( 8 ) as $f ) {
		echo '<div class="ui-expr__item"><b>' . esc_html( $f->category . ' · ' . c1904_naira( $f->amount ) ) . '</b> <small>' . esc_html( mysql2date( 'j M', $f->spent_on . ' 12:00:00' ) . ' · ' . ( 'query' === $f->kind ? 'Query' : 'Flag' ) . ' · ' . ( 'open' === $f->status ? 'waiting for an answer' : 'answered' ) ) . '</small><p>' . esc_html( $f->note ) . '</p></div>';
	}
	if ( $n > 8 ) {
		echo '<p class="ui-fine">And ' . (int) ( $n - 8 ) . ' more. Open an expense to see its thread.</p>';
	}
	echo '</div></section>';
}

/* ---------- Actions ---------- */

function c1904_exp_review_mail( $to, $subject, $lines ) {
	$to = array_filter( array_unique( (array) $to ), 'is_email' );
	if ( ! $to ) {
		return;
	}
	$body = implode( "\n\n", (array) $lines ) . "\n\nOpen it: " . c1904_staff_link( 'expenses' ) . "\n\n1904 Group";
	wp_mail( $to, $subject, $body );
}

add_action( 'init', 'c1904_exp_review_post', 8 );

function c1904_exp_review_post() {
	if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! is_user_logged_in() ) {
		return;
	}
	// Download for Excel: view-only people may take the same CSV.
	if ( isset( $_GET['c1904_exp_csv'] ) && c1904_exp_can_view() && ! c1904_can_expenses() && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_c1904'] ?? '' ) ), 'c1904_exp_csv' ) ) { // phpcs:ignore
		c1904_export_expenses_csv( sanitize_key( $_GET['range'] ?? 'month' ) );
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_staff_action'] ) ) { // phpcs:ignore
		return;
	}
	$action = sanitize_key( $_POST['c1904_staff_action'] ); // phpcs:ignore
	if ( ! in_array( $action, array( 'flag_expense', 'answer_flag', 'close_flag' ), true ) ) {
		return;
	}
	$back = remove_query_arg( array( 'c1904_msg', 'c1904_err' ), c1904_back_url( c1904_staff_link( 'expenses' ) ) );
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904s_' . $action ) ) { // phpcs:ignore
		c1904_redirect_with( $back, 'Your session expired. Please try again.', true );
	}
	global $wpdb;
	$post = wp_unslash( $_POST ); // phpcs:ignore
	$me   = get_current_user_id();
	$ft   = c1904_table( 'expense_flags' );
	$now  = current_time( 'mysql' );

	if ( 'flag_expense' === $action ) {
		if ( ! c1904_exp_can_flag() ) {
			c1904_redirect_with( $back, 'You cannot flag expenses.', true );
		}
		$e = c1904_get_expense( (int) ( $post['expense_id'] ?? 0 ) );
		if ( ! $e || 'OK' !== $e->status ) {
			c1904_redirect_with( $back, 'That expense is not available.', true );
		}
		$note = mb_substr( trim( sanitize_textarea_field( $post['note'] ?? '' ) ), 0, 500 );
		$kind = 'query' === ( $post['kind'] ?? '' ) ? 'query' : 'flag';
		if ( mb_strlen( $note ) < 3 ) {
			c1904_redirect_with( $back, 'Say what looks wrong or what you want to know.', true );
		}
		$wpdb->insert( $ft, array( 'expense_id' => (int) $e->id, 'kind' => $kind, 'note' => $note, 'raised_by' => $me, 'status' => 'open', 'created_at' => $now ) ); // phpcs:ignore
		if ( function_exists( 'c1904_fin_audit' ) ) {
			c1904_fin_audit( 'query' === $kind ? 'Expense query' : 'Expense flag', '#' . (int) $e->id . ' ' . $e->category . ' ' . c1904_naira( $e->amount ) . ': ' . $note );
		}
		$to = c1904_expense_watchers( $me );
		foreach ( get_users( array( 'blog_id' => get_current_blog_id(), 'role' => 'c1904_manager' ) ) as $m ) {
			$to[] = $m->user_email;
		}
		c1904_exp_review_mail( $to, ( 'query' === $kind ? 'Expense question: ' : 'Expense flagged: ' ) . $e->category . ' ' . c1904_naira( $e->amount ), array( c1904_exp_user_name( $me ) . ' ' . ( 'query' === $kind ? 'asked about' : 'flagged' ) . ' an expense.', $e->category . ' · ' . c1904_naira( $e->amount ) . ' · ' . mysql2date( 'j M Y', $e->spent_on . ' 12:00:00' ), '"' . $note . '"' ) );
		c1904_redirect_with( $back, 'Sent. The manager and CEO have been told.' );
	}

	$f = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $ft WHERE id = %d", (int) ( $post['flag_id'] ?? 0 ) ) ); // phpcs:ignore
	if ( ! $f ) {
		c1904_redirect_with( $back, 'That flag was not found.', true );
	}
	if ( 'answer_flag' === $action ) {
		if ( ! c1904_exp_can_answer() ) {
			c1904_redirect_with( $back, 'Only a manager or the CEO can answer.', true );
		}
		$reply = mb_substr( trim( sanitize_textarea_field( $post['reply'] ?? '' ) ), 0, 500 );
		if ( mb_strlen( $reply ) < 2 || 'closed' === $f->status ) {
			c1904_redirect_with( $back, 'Write your answer first.', true );
		}
		$wpdb->update( $ft, array( 'reply' => $reply, 'replied_by' => $me, 'replied_at' => $now, 'status' => 'answered' ), array( 'id' => (int) $f->id ) ); // phpcs:ignore
		$e  = c1904_get_expense( (int) $f->expense_id );
		$ru = get_userdata( (int) $f->raised_by );
		if ( $ru && $e ) {
			c1904_exp_review_mail( $ru->user_email, 'Answer on the ' . $e->category . ' expense', array( c1904_exp_user_name( $me ) . ' answered your ' . ( 'query' === $f->kind ? 'question' : 'flag' ) . '.', $e->category . ' · ' . c1904_naira( $e->amount ), '"' . $reply . '"' ) );
		}
		c1904_redirect_with( $back, 'Answer sent.' );
	}
	// close_flag
	if ( ! ( c1904_exp_can_answer() || ( c1904_exp_can_flag() && (int) $f->raised_by === $me ) ) ) {
		c1904_redirect_with( $back, 'You cannot close this one.', true );
	}
	$wpdb->update( $ft, array( 'status' => 'closed', 'closed_by' => $me, 'closed_at' => $now ), array( 'id' => (int) $f->id ) ); // phpcs:ignore
	if ( function_exists( 'c1904_fin_audit' ) ) {
		c1904_fin_audit( 'Expense flag resolved', 'flag #' . (int) $f->id . ' on expense #' . (int) $f->expense_id );
	}
	c1904_redirect_with( $back, 'Marked resolved.' );
}

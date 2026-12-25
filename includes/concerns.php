<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Staff reports ("concerns"): any staff member can report a colleague (a manager included) or escalate an issue.
 * Only the CEO and super admins can read them (cap c1904_ceo), and never the person a report is about.
 * The sender sees the status, when the CEO first opened it, and the CEO's replies (emailed to them too).
 * Private notes stay with the CEO.
 */

function c1904_concern_topics( $kind ) {
	return 'issue' === $kind
		? array( 'Customer complaint', 'Equipment or supplies', 'Safety', 'Pay or welfare', 'How the shift is run', 'Something else' )
		: array( 'Rudeness or attitude', 'Lateness or absence', 'Money or payments', 'Poor work', 'Harassment or threats', 'Dishonesty or theft', 'Something else' );
}

function c1904_concern_statuses() {
	return array(
		'NEW'      => 'New',
		'LOOKING'  => 'Being looked at',
		'RESOLVED' => 'Resolved',
	);
}

function c1904_can_read_concerns() {
	return is_user_logged_in() && current_user_can( 'c1904_ceo' );
}

/** Staff a report can be about: everyone on the staff site except the sender. */
function c1904_concern_people( $except = 0 ) {
	$site = get_blog_id_from_url( C1904_STAFF_DOMAIN );
	$out  = array();
	$users = get_users(
		array(
			'blog_id'  => $site ? $site : get_current_blog_id(),
			'role__in' => array( 'c1904_clerk', 'c1904_admin', 'c1904_cashier', 'c1904_manager', 'c1904_ceo', 'administrator' ),
			'orderby'  => 'display_name',
		)
	);
	$names = array_count_values( array_map( fn( $u ) => $u->display_name, $users ) );
	foreach ( $users as $u ) {
		if ( (int) $u->ID === (int) $except ) {
			continue;
		}
		$label = $u->display_name . ( $names[ $u->display_name ] > 1 ? ' (' . $u->user_email . ')' : '' );
		$out[] = array( $label, c1904_role_label( $u ), (int) $u->ID );
	}
	return $out;
}

function c1904_get_concern( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'concerns' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
}

/** Reports this reader may see: never ones about themselves. */
function c1904_concerns_for( $uid, $status = 'open' ) {
	global $wpdb;
	$t     = c1904_table( 'concerns' );
	$where = 'open' === $status ? "status IN ('NEW','LOOKING')" : ( 'resolved' === $status ? "status = 'RESOLVED'" : '1=1' );
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE $where AND subject_id <> %d ORDER BY id DESC LIMIT 200", $uid ) ); // phpcs:ignore
}

function c1904_concern_counts( $uid ) {
	global $wpdb;
	$t   = c1904_table( 'concerns' );
	$out = array( 'NEW' => 0, 'LOOKING' => 0, 'RESOLVED' => 0 );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) n FROM $t WHERE subject_id <> %d GROUP BY status", $uid ) ) as $r ) { // phpcs:ignore
		$out[ $r->status ] = (int) $r->n;
	}
	return $out;
}

/** @return int|WP_Error new id */
function c1904_record_concern( array $p, $file, $me ) {
	global $wpdb;
	$kind = 'issue' === ( $p['kind'] ?? '' ) ? 'issue' : 'person';
	$subj = 'person' === $kind ? (int) ( $p['subject_id'] ?? 0 ) : 0;
	if ( 'person' === $kind ) {
		$ok = in_array( $subj, array_column( c1904_concern_people( $me ), 2 ), true );
		if ( ! $ok ) {
			return new WP_Error( 'c1904_concern', 'Pick the person this report is about.' );
		}
	}
	$topic = sanitize_text_field( $p['topic'] ?? '' );
	if ( ! in_array( $topic, c1904_concern_topics( $kind ), true ) ) {
		return new WP_Error( 'c1904_concern', 'Pick what the report is about.' );
	}
	$details = trim( sanitize_textarea_field( $p['details'] ?? '' ) );
	if ( mb_strlen( $details ) < 15 ) {
		return new WP_Error( 'c1904_concern', 'Tell us what happened in a sentence or two.' );
	}
	$day = sanitize_text_field( $p['happened_on'] ?? '' );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || $day > c1904_today() ) {
		$day = c1904_today();
	}
	$ev = array( 'url' => '', 'file' => '', 'kind' => '' );
	if ( $file && UPLOAD_ERR_NO_FILE !== (int) $file['error'] ) {
		$ev = c1904_store_expense_proof( $file, 'report', '/1904-reports/' );
		if ( is_wp_error( $ev ) ) {
			return $ev;
		}
	}
	$now = current_time( 'mysql' );
	$wpdb->insert(
		c1904_table( 'concerns' ),
		array(
			'kind'          => $kind,
			'subject_id'    => $subj,
			'topic'         => $topic,
			'details'       => mb_substr( $details, 0, 4000 ),
			'happened_on'   => $day,
			'evidence_url'  => $ev['url'],
			'evidence_file' => $ev['file'],
			'evidence_kind' => $ev['kind'],
			'reporter_id'   => $me,
			'status'        => 'NEW',
			'outcome'       => '',
			'handled_by'    => 0,
			'created_at'    => $now,
			'updated_at'    => $now,
		)
	);
	$id = (int) $wpdb->insert_id;
	if ( $id ) {
		c1904_send_concern_alert( c1904_get_concern( $id ) );
	}
	return $id ? $id : new WP_Error( 'c1904_concern', 'The report could not be saved. Please try again.' );
}

/** @return true|WP_Error */
/** @return true|WP_Error */
function c1904_update_concern( $id, $status, $note, $reply, $me ) {
	global $wpdb;
	$c = c1904_get_concern( $id );
	if ( ! $c || (int) $c->subject_id === (int) $me ) {
		return new WP_Error( 'c1904_concern', 'That report was not found.' );
	}
	if ( ! isset( c1904_concern_statuses()[ $status ] ) ) {
		return new WP_Error( 'c1904_concern', 'Pick a status.' );
	}
	$reply = trim( $reply );
	if ( 'RESOLVED' === $status && '' === trim( $note ) && '' === $reply && ! c1904_concern_replies( $id ) ) {
		return new WP_Error( 'c1904_concern', 'Before resolving, reply to the sender or add a private note.' );
	}
	c1904_mark_concern_seen( $id, $me );
	$wpdb->update(
		c1904_table( 'concerns' ),
		array( 'status' => $status, 'outcome' => mb_substr( trim( $note ), 0, 2000 ), 'handled_by' => $me, 'updated_at' => current_time( 'mysql' ) ),
		array( 'id' => (int) $id )
	);
	if ( '' !== $reply ) {
		c1904_add_concern_reply( (int) $id, $reply, $me );
	}
	return true;
}

function c1904_concern_replies( $id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'concern_replies' ) . ' WHERE concern_id = %d ORDER BY id', $id ) ); // phpcs:ignore
}

/** First time someone allowed to read it opens the report. The sender sees "Seen by the CEO". */
function c1904_mark_concern_seen( $id, $me ) {
	global $wpdb;
	$t = c1904_table( 'concerns' );
	return (bool) $wpdb->query( $wpdb->prepare( "UPDATE $t SET seen_at = %s, seen_by = %d WHERE id = %d AND seen_at IS NULL AND subject_id <> %d AND reporter_id <> %d", current_time( 'mysql' ), $me, $id, $me, $me ) ); // phpcs:ignore
}

function c1904_add_concern_reply( $id, $body, $me ) {
	global $wpdb;
	$now = current_time( 'mysql' );
	$wpdb->insert( c1904_table( 'concern_replies' ), array( 'concern_id' => $id, 'author_id' => $me, 'body' => mb_substr( $body, 0, 2000 ), 'created_at' => $now ) );
	$wpdb->update( c1904_table( 'concerns' ), array( 'last_reply_at' => $now ), array( 'id' => $id ) );
	c1904_send_concern_reply_email( c1904_get_concern( $id ), $body, $me );
}

/** How the sender sees who replied: "Kemi Ade, CEO". */
function c1904_concern_author( $uid ) {
	$u = get_userdata( $uid );
	return $u ? $u->display_name . ', ' . ( 'Admin' === c1904_role_label( $u ) ? '1904 management' : c1904_role_label( $u ) ) : '1904 management';
}

function c1904_send_concern_reply_email( $c, $body, $me ) {
	$to = $c ? get_userdata( $c->reporter_id ) : null;
	if ( ! $to ) {
		return;
	}
	$what = 'issue' === $c->kind ? 'the issue you escalated (' . strtolower( $c->topic ) . ')' : 'your report (' . strtolower( $c->topic ) . ')';
	c1904_send_email(
		$to->user_email,
		'The CEO replied to your report',
		array(
			'title'     => 'Hi ' . esc_html( c1904_first_name( $to ) ) . ', you have a reply.',
			'eyebrow'   => '1904 Staff reports · Private',
			'tone'      => 'cobalt',
			'preheader' => c1904_concern_author( $me ) . ' replied about ' . $what . '.',
			'intro'     => '<p style="margin:0">' . esc_html( c1904_concern_author( $me ) ) . ' replied about ' . esc_html( $what ) . ', sent on ' . esc_html( mysql2date( 'j M', $c->created_at ) ) . '.</p>',
			'body'      => '<p style="margin:0 0 24px;padding:14px 16px;background:#EEF2FD;border-radius:12px">' . nl2br( esc_html( $body ) ) . '</p>' . c1904_email_rows( array( 'Status' => c1904_concern_statuses()[ $c->status ] ?? $c->status ) ),
			'cta'       => array( 'Open it in the staff app', c1904_staff_url( '/?tab=report#mine' ) ),
		)
	);
}

/** Reports the sender has replies on that they have not opened yet. */
function c1904_concern_unread( $uid ) {
	global $wpdb;
	$t = c1904_table( 'concerns' );
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE reporter_id = %d AND last_reply_at IS NOT NULL AND ( reporter_read_at IS NULL OR reporter_read_at < last_reply_at )", $uid ) ); // phpcs:ignore
}

/** Banner on the staff home screen when the CEO has replied. */
function c1904_concern_banner() {
	$n = is_user_logged_in() ? c1904_concern_unread( get_current_user_id() ) : 0;
	if ( $n ) {
		echo '<a class="ui-replynote" href="' . esc_url( c1904_staff_link( 'report' ) . '#mine' ) . '">' . c1904_icon( 'mail' ) . '<span><b>' . ( 1 === $n ? 'The CEO replied to your report' : 'The CEO replied to ' . $n . ' of your reports' ) . '</b><small>Tap to read it</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'c1904/v1',
			'/concerns/(?P<id>\\d+)/seen',
			array(
				'methods'             => 'POST',
				'permission_callback' => fn() => c1904_is_staff_site() && current_user_can( 'c1904_ceo' ),
				'callback'            => fn( WP_REST_Request $r ) => rest_ensure_response( array( 'seen' => c1904_mark_concern_seen( (int) $r['id'], get_current_user_id() ) ) ),
			)
		);
	}
);

/** CEOs and super admins, minus the sender and the person reported. One email each, never a group email. */
function c1904_concern_readers( $c ) {
	$to = array();
	$site = get_blog_id_from_url( C1904_STAFF_DOMAIN );
	foreach ( get_users( array( 'blog_id' => $site ? $site : get_current_blog_id(), 'role' => 'c1904_ceo' ) ) as $u ) {
		$to[ $u->ID ] = $u->user_email;
	}
	foreach ( get_super_admins() as $login ) {
		$a = get_user_by( 'login', $login );
		if ( $a ) {
			$to[ $a->ID ] = $a->user_email;
		}
	}
	unset( $to[ (int) $c->reporter_id ], $to[ (int) $c->subject_id ] );
	return array_unique( $to );
}

function c1904_concern_title( $c ) {
	if ( 'issue' === $c->kind ) {
		return 'Issue: ' . $c->topic;
	}
	$s = get_userdata( $c->subject_id );
	return 'About ' . ( $s ? $s->display_name : 'a former staff member' );
}

function c1904_send_concern_alert( $c ) {
	if ( ! $c ) {
		return;
	}
	$by   = get_userdata( $c->reporter_id );
	$subj = $c->subject_id ? get_userdata( $c->subject_id ) : null;
	$rows = array( 'Type' => 'issue' === $c->kind ? 'Issue escalated' : 'Report about a staff member' );
	if ( $subj ) {
		$rows['About'] = $subj->display_name . ' (' . c1904_role_label( $subj ) . ')';
	}
	$rows['Topic']   = $c->topic;
	$rows['When']    = mysql2date( 'D j M Y', $c->happened_on . ' 12:00:00' );
	$rows['Sent by'] = $by ? $by->display_name . ' (' . c1904_role_label( $by ) . ')' : '';
	$body = c1904_email_rows( $rows ) . '<p style="margin:0 0 8px;font-weight:700">What happened</p><p style="margin:0 0 24px;padding:14px 16px;background:#F5F3EE;border-radius:12px;white-space:pre-wrap">' . nl2br( esc_html( $c->details ) ) . '</p>';
	if ( $c->evidence_url ) {
		$body .= '<p style="margin:0 0 24px"><a href="' . esc_url( c1904_private_file_url( 'concern', $c->id ) ) . '" style="color:#1F4FD8;font-weight:700">' . ( 'video' === $c->evidence_kind ? 'Watch the video they attached' : 'See the photo they attached' ) . '</a></p>';
	}
	$body .= '<p style="margin:0 0 24px;color:#5A6170;font-size:14px">This is private. Only the CEO and the super admin can see staff reports, and never the person a report is about.</p>';
	foreach ( c1904_concern_readers( $c ) as $email ) {
		c1904_send_email(
			$email,
			'Private staff report: ' . c1904_concern_title( $c ),
			array(
				'title'     => esc_html( c1904_concern_title( $c ) ) . '.',
				'eyebrow'   => '1904 Staff reports · Private',
				'tone'      => 'coral',
				'preheader' => ( $by ? $by->display_name : 'A staff member' ) . ' sent a private report: ' . $c->topic . '.',
				'intro'     => '<p style="margin:0">' . esc_html( $by ? $by->display_name : 'A staff member' ) . ' sent a private report. Please look into it.</p>',
				'body'      => $body,
				'cta'       => array( 'Open staff reports', c1904_staff_url( '/?tab=concerns' ) ),
			)
		);
	}
}

add_action( 'init', 'c1904_concern_handle_post', 9 );

function c1904_concern_handle_post() {
	if ( ! c1904_is_staff_site() || ! is_user_logged_in() || ! c1904_is_staff() ) {
		return;
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return;
	}
	if ( empty( $_POST ) && 'report' === ( $_GET['tab'] ?? '' ) ) {
		c1904_flash( 'That file is too big to upload. Try a shorter video or a photo.', 'error' );
		return;
	}
	$action = sanitize_key( $_POST['c1904_staff_action'] ?? '' );
	if ( ! in_array( $action, array( 'send_concern', 'update_concern' ), true ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904s_' . $action ) ) {
		c1904_flash( 'Your session expired. Please try again.', 'error' );
		$_POST = array();
		return;
	}
	$post = wp_unslash( $_POST );
	$me   = get_current_user_id();
	if ( 'send_concern' === $action ) {
		$file = null;
		foreach ( array( 'evidence', 'evidence_photo', 'evidence_video' ) as $k ) {
			if ( ! $file && ! empty( $_FILES[ $k ] ) && UPLOAD_ERR_NO_FILE !== (int) $_FILES[ $k ]['error'] ) {
				$file = $_FILES[ $k ];
			}
		}
		$r = c1904_record_concern( $post, $file, $me );
		if ( is_wp_error( $r ) ) {
			c1904_flash( $r->get_error_message(), 'error' );
			$_POST['c1904_staff_action'] = '';
			return;
		}
		c1904_redirect_with( c1904_staff_link( 'report', array( 'sent' => 1 ) ) . '#mine', 'Sent privately to the CEO.' );
	}
	if ( ! c1904_can_read_concerns() ) {
		return;
	}
	$reply = sanitize_textarea_field( $post['reply'] ?? '' );
	$r     = c1904_update_concern( (int) ( $post['concern_id'] ?? 0 ), strtoupper( sanitize_key( $post['status'] ?? '' ) ), sanitize_textarea_field( $post['outcome'] ?? '' ), $reply, $me );
	$back  = add_query_arg( 'open', (int) ( $post['concern_id'] ?? 0 ), remove_query_arg( array( 'c1904_msg', 'c1904_err', 'open' ), c1904_back_url( c1904_staff_link( 'concerns' ) ) ) );
	$c     = c1904_get_concern( (int) ( $post['concern_id'] ?? 0 ) );
	$who   = $c ? get_userdata( $c->reporter_id ) : null;
	c1904_redirect_with( $back, is_wp_error( $r ) ? $r->get_error_message() : ( '' !== trim( $reply ) ? 'Reply sent. ' . ( $who ? c1904_first_name( $who ) : 'They' ) . ' will get an email.' : 'Report updated.' ), is_wp_error( $r ) );
}

function c1904_concern_chip( $status ) {
	$label = c1904_concern_statuses()[ $status ] ?? $status;
	return '<span class="ui-status ui-status--' . esc_attr( strtolower( $status ) ) . '">' . esc_html( $label ) . '</span>';
}

/* ---------- Screens ---------- */

function c1904_staff_screen_report() {
	$me   = get_current_user_id();
	$p    = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? wp_unslash( $_POST ) : array();
	$kind = 'issue' === ( $p['kind'] ?? ( $_GET['kind'] ?? '' ) ) ? 'issue' : 'person';
	$sid  = (int) ( $p['subject_id'] ?? 0 );
	$who  = $sid ? get_userdata( $sid ) : null;
	$day  = $p['happened_on'] ?? c1904_today();
	$opts = c1904_concern_people( $me );
	?>
	<div class="ui-private"><?php echo c1904_icon( 'lock' ); // phpcs:ignore ?><p><b>Private.</b> Only the CEO and the super admin can read this. The person you report will not see it.</p></div>

	<form method="post" enctype="multipart/form-data" class="ui-form ui-log ui-concern" autocomplete="off" data-concern data-busy>
		<?php echo c1904_s_nonce( 'send_concern' ); // phpcs:ignore ?>
		<script type="application/json" data-concern-people><?php echo wp_json_encode( $opts ); ?></script>

		<section class="ui-step">
			<h3><span>1</span>What do you want to do?</h3>
			<div class="ui-seg" role="radiogroup">
				<label><input type="radio" name="kind" value="person" <?php checked( 'person', $kind ); ?> data-concern-kind><span><?php echo c1904_icon( 'user' ); // phpcs:ignore ?>Report a person</span></label>
				<label><input type="radio" name="kind" value="issue" <?php checked( 'issue', $kind ); ?> data-concern-kind><span><?php echo c1904_icon( 'flag' ); // phpcs:ignore ?>Escalate an issue</span></label>
			</div>
			<label class="ui-field" data-concern-person <?php echo 'issue' === $kind ? 'hidden' : ''; ?>><span>Who is it about?</span>
				<button type="button" class="ui-picker <?php echo $who ? 'is-set' : ''; ?>" data-concern-pick><?php echo c1904_icon( 'search' ); // phpcs:ignore ?><span data-concern-who><?php echo esc_html( $who ? $who->display_name : 'Search staff by name' ); ?></span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></button>
				<input type="hidden" name="subject_id" value="<?php echo (int) $sid; ?>" data-concern-subject>
			</label>
		</section>

		<section class="ui-step">
			<h3><span>2</span>What happened?</h3>
			<?php foreach ( array( 'person', 'issue' ) as $k ) : ?>
				<div class="ui-field" data-concern-topics="<?php echo esc_attr( $k ); ?>" <?php echo $k === $kind ? '' : 'hidden'; ?>><span>It is about</span>
					<div class="ui-seg ui-seg--chips ui-topics">
						<?php foreach ( c1904_concern_topics( $k ) as $t ) : ?>
							<label><input type="radio" name="topic" value="<?php echo esc_attr( $t ); ?>" <?php checked( $t, $p['topic'] ?? '' ); ?> <?php disabled( $k !== $kind ); ?>><span><?php echo esc_html( $t ); ?></span></label>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endforeach; ?>
			<label class="ui-field"><span>When did it happen?</span><input type="date" name="happened_on" value="<?php echo esc_attr( $day ); ?>" max="<?php echo esc_attr( c1904_today() ); ?>" required></label>
			<label class="ui-field"><span>Tell us what happened</span><textarea name="details" rows="5" required minlength="15" maxlength="4000" placeholder="What happened, who was there, and anything we should know." data-concern-details><?php echo esc_textarea( $p['details'] ?? '' ); ?></textarea></label>
		</section>

		<section class="ui-step">
			<h3><span>3</span>Evidence <small class="ui-optional">optional</small></h3>
			<p class="ui-fine">A photo or short video helps, but you can send the report without one.</p>
			<div class="ui-row2 ui-exp-cams">
				<label class="ui-btn ui-btn--ghost ui-exp-cam"><input type="file" name="evidence_photo" accept="image/*" capture="environment" data-ev-cam><?php echo c1904_icon( 'camera' ); // phpcs:ignore ?>Take photo</label>
				<label class="ui-btn ui-btn--ghost ui-exp-cam"><input type="file" name="evidence_video" accept="video/*" capture="environment" data-ev-cam><?php echo c1904_icon( 'video' ); // phpcs:ignore ?>Record video</label>
			</div>
			<label class="ui-upload" data-ev-drop>
				<input type="file" name="evidence" accept="image/*,video/*" data-ev-file>
				<span class="ui-upload__empty"><?php echo c1904_icon( 'image' ); // phpcs:ignore ?><b>Choose from your phone</b><small>A photo or video you already have.</small></span>
				<span class="ui-upload__full" hidden><span class="ui-upload__media" data-ev-preview></span><span class="ui-upload__meta"><b data-ev-name></b><small data-ev-size></small><em>Tap to change</em></span></span>
			</label>
		</section>

		<button class="ui-btn ui-btn--block ui-btn--danger" type="submit"><?php echo c1904_icon( 'lock' ); // phpcs:ignore ?>Send privately to the CEO</button>
	</form>

	<?php
	global $wpdb;
	$mine = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'concerns' ) . ' WHERE reporter_id = %d ORDER BY COALESCE(last_reply_at, created_at) DESC LIMIT 30', $me ) ); // phpcs:ignore
	if ( $mine ) {
		echo '<section class="ui-sec" id="mine"><div class="ui-sec__head"><h3>What you have sent</h3></div><div class="ui-list">';
		foreach ( $mine as $c ) {
			$replies = c1904_concern_replies( $c->id );
			$fresh   = $c->last_reply_at && ( ! $c->reporter_read_at || $c->reporter_read_at < $c->last_reply_at );
			?>
			<details class="ui-wash ui-concern ui-mine<?php echo $fresh ? ' has-new' : ''; ?>" <?php echo $fresh ? 'open' : ''; ?>>
				<summary>
					<span class="ui-item__icon ui-concern__icon"><?php echo c1904_icon( 'issue' === $c->kind ? 'flag' : 'user' ); // phpcs:ignore ?></span>
					<span class="ui-item__body"><b><?php echo esc_html( c1904_concern_title( $c ) ); ?></b><small><?php echo esc_html( ( 'issue' === $c->kind ? 'Sent ' : $c->topic . ' · ' ) . mysql2date( 'j M', $c->created_at ) ); ?></small>
						<small class="ui-mine__state"><?php echo $fresh ? '<em class="ui-dot"></em>New reply from the CEO' : ( $replies ? count( $replies ) . ( 1 === count( $replies ) ? ' reply' : ' replies' ) : ( $c->seen_at || 'NEW' !== $c->status ? 'Seen by the CEO' : 'Not opened yet' ) ); // phpcs:ignore ?></small></span>
					<span class="ui-item__end"><?php echo c1904_concern_chip( $c->status ); // phpcs:ignore ?></span>
				</summary>
				<div class="ui-concern__text"><small class="ui-mine__label">You wrote</small><?php echo nl2br( esc_html( $c->details ) ); // phpcs:ignore ?></div>
				<div class="ui-thread">
					<p class="ui-thread__seen"><?php echo c1904_icon( $c->seen_at ? 'check' : 'clock' ); // phpcs:ignore ?><?php echo esc_html( $c->seen_at ? 'Seen by the CEO · ' . mysql2date( 'j M, g:i a', $c->seen_at ) : 'Sent. The CEO has not opened it yet.' ); ?></p>
					<?php foreach ( $replies as $rp ) : ?>
						<div class="ui-reply"><?php echo c1904_avatar( $rp->author_id ); // phpcs:ignore ?><div><b><?php echo esc_html( c1904_concern_author( $rp->author_id ) ); ?></b><p><?php echo nl2br( esc_html( $rp->body ) ); // phpcs:ignore ?></p><small><?php echo esc_html( mysql2date( 'j M, g:i a', $rp->created_at ) ); ?></small></div></div>
					<?php endforeach; ?>
				</div>
			</details>
			<?php
		}
		echo '</div><p class="ui-fine">You get an email whenever the CEO replies. Their private notes are not shown here.</p></section>';
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . c1904_table( 'concerns' ) . ' SET reporter_read_at = %s WHERE reporter_id = %d AND last_reply_at IS NOT NULL', current_time( 'mysql' ), $me ) ); // phpcs:ignore
	}
}

function c1904_staff_screen_concerns() {
	$me     = get_current_user_id();
	$filter = sanitize_key( $_GET['show'] ?? 'open' );
	$filter = in_array( $filter, array( 'open', 'resolved', 'all' ), true ) ? $filter : 'open';
	$n      = c1904_concern_counts( $me );
	echo '<div class="ui-private">' . c1904_icon( 'lock' ) . '<p><b>Private.</b> Only you and the other people who run 1904 can see these. Nobody sees a report about themselves.</p></div>'; // phpcs:ignore
	echo '<div class="ui-kpis ui-kpis--concern"><div class="ui-kpi ui-kpi--hero ui-kpi--alert"><span>New</span><b>' . (int) $n['NEW'] . '</b><small>Not opened yet</small></div><div class="ui-kpi"><span>Being looked at</span><b>' . (int) $n['LOOKING'] . '</b></div><div class="ui-kpi"><span>Resolved</span><b>' . (int) $n['RESOLVED'] . '</b></div></div>';
	echo '<div class="ui-hscroll ui-ranges">';
	foreach ( array( 'open' => 'Open', 'resolved' => 'Resolved', 'all' => 'All' ) as $k => $l ) {
		echo '<a class="ui-chip ' . ( $k === $filter ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'concerns', array( 'show' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
	}
	echo '</div>';
	$rows = c1904_concerns_for( $me, $filter );
	echo '<div class="ui-list">';
	if ( ! $rows ) {
		echo c1904_empty( 'check', 'open' === $filter ? 'Nothing open' : 'No reports here', 'open' === $filter ? 'When a staff member reports someone or escalates an issue, it shows up here and you get an email.' : '' ); // phpcs:ignore
	}
	foreach ( $rows as $c ) {
		$by   = get_userdata( $c->reporter_id );
		$subj = $c->subject_id ? get_userdata( $c->subject_id ) : null;
		$hb   = $c->handled_by ? get_userdata( $c->handled_by ) : null;
		?>
		<?php
		$open_it = (int) ( $_GET['open'] ?? 0 ) === (int) $c->id || ( 'NEW' === $c->status && 1 === count( $rows ) );
		if ( $open_it ) {
			c1904_mark_concern_seen( $c->id, $me );
		}
		$replies = c1904_concern_replies( $c->id );
		$first   = $by ? c1904_first_name( $by ) : 'them';
		?>
		<details class="ui-wash ui-concern is-<?php echo esc_attr( strtolower( $c->status ) ); ?>" <?php echo $open_it ? 'open' : ''; ?> <?php echo $c->seen_at ? '' : 'data-concern-seen="' . (int) $c->id . '"'; ?> id="concern-<?php echo (int) $c->id; ?>">
			<summary>
				<?php echo $subj ? c1904_avatar( $subj ) : '<span class="ui-item__icon ui-concern__icon">' . c1904_icon( 'flag' ) . '</span>'; // phpcs:ignore ?>
				<span class="ui-item__body"><b><?php echo esc_html( c1904_concern_title( $c ) ); ?></b><small><?php echo esc_html( ( $subj ? $c->topic . ' · ' : '' ) . 'From ' . ( $by ? $by->display_name : 'someone' ) ); ?></small></span>
				<span class="ui-item__end"><?php echo c1904_concern_chip( $c->status ); // phpcs:ignore ?><small><?php echo esc_html( mysql2date( 'D j M', $c->created_at ) ); ?></small></span>
			</summary>
			<div class="ui-concern__text"><?php echo nl2br( esc_html( $c->details ) ); // phpcs:ignore ?></div>
			<dl>
				<?php if ( $subj ) : ?><dt>About</dt><dd><?php echo esc_html( $subj->display_name . ' · ' . c1904_role_label( $subj ) ); ?></dd><?php endif; ?>
				<dt>Topic</dt><dd><?php echo esc_html( $c->topic ); ?></dd>
				<dt>When</dt><dd><?php echo esc_html( mysql2date( 'l j F Y', $c->happened_on . ' 12:00:00' ) ); ?></dd>
				<dt>Sent by</dt><dd><?php echo esc_html( $by ? $by->display_name . ' · ' . c1904_role_label( $by ) : 'Unknown' ); ?><?php $tel = $by ? (string) get_user_meta( $by->ID, 'c1904_phone', true ) : ''; echo $tel ? ' · <a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $tel ) ) . '">' . esc_html( $tel ) . '</a>' : ''; // phpcs:ignore ?></dd>
				<dt>Sent</dt><dd><?php echo esc_html( mysql2date( 'j M, g:i a', $c->created_at ) ); ?></dd>
				<?php if ( $c->seen_at ) : ?><dt>Opened</dt><dd><?php $sb = get_userdata( $c->seen_by ); echo esc_html( mysql2date( 'j M, g:i a', $c->seen_at ) . ( $sb ? ' by ' . $sb->display_name : '' ) ); ?></dd><?php endif; ?>
				<?php if ( $c->outcome ) : ?><dt>Private notes</dt><dd><?php echo nl2br( esc_html( $c->outcome ) ) . ( $hb ? ' <small>(' . esc_html( $hb->display_name ) . ')</small>' : '' ); // phpcs:ignore ?></dd><?php endif; ?>
			</dl>
			<?php if ( $c->evidence_url ) : ?>
				<div class="ui-exp__proof">
					<?php if ( 'video' === $c->evidence_kind ) : ?>
						<video src="<?php echo esc_url( c1904_private_file_url( 'concern', $c->id ) ); ?>" controls playsinline preload="metadata"></video>
					<?php else : ?>
						<a href="<?php echo esc_url( c1904_private_file_url( 'concern', $c->id ) ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( c1904_private_file_url( 'concern', $c->id ) ); ?>" alt="Evidence" loading="lazy"></a>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php if ( $replies ) : ?>
				<div class="ui-thread">
					<?php foreach ( $replies as $rp ) : ?>
						<div class="ui-reply"><?php echo c1904_avatar( $rp->author_id ); // phpcs:ignore ?><div><b><?php echo esc_html( c1904_concern_author( $rp->author_id ) ); ?> <small>to <?php echo esc_html( $first ); ?></small></b><p><?php echo nl2br( esc_html( $rp->body ) ); // phpcs:ignore ?></p><small><?php echo esc_html( mysql2date( 'j M, g:i a', $rp->created_at ) ); ?></small></div></div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<form method="post" class="ui-form ui-concern__act" data-busy>
				<?php echo c1904_s_nonce( 'update_concern' ); // phpcs:ignore ?>
				<input type="hidden" name="concern_id" value="<?php echo (int) $c->id; ?>">
				<div class="ui-seg ui-seg--sm" role="radiogroup" aria-label="Status">
					<?php foreach ( c1904_concern_statuses() as $k => $l ) : ?>
						<label><input type="radio" name="status" value="<?php echo esc_attr( $k ); ?>" <?php checked( $k, 'NEW' === $c->status ? 'LOOKING' : $c->status ); ?>><span><?php echo esc_html( $l ); ?></span></label>
					<?php endforeach; ?>
				</div>
				<label class="ui-field"><span>Reply to <?php echo esc_html( $first ); ?> <small>they see this and get an email</small></span><textarea name="reply" rows="3" maxlength="2000" placeholder="<?php echo esc_attr( 'e.g. Hi ' . $first . ', I have seen your report and I am looking into it. I will get back to you.' ); ?>"></textarea></label>
				<label class="ui-field"><span>Private notes <small>only you and other admins see these</small></span><textarea name="outcome" rows="2" maxlength="2000" placeholder="What you found and what was done."><?php echo esc_textarea( $c->outcome ); ?></textarea></label>
				<button class="ui-btn ui-btn--sm ui-btn--block">Save</button>
			</form>
		</details>
		<?php
	}
	echo '</div>';
}

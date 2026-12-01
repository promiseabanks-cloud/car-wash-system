<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Daily remarks (0.11.0): at the end of the day every staff member leaves a short note on
 * how the day went. One note per person per day, editable. A shared board, central and
 * visible from the Today screen, so the whole team and the managers can read it.
 */

/** One person's remark for a given day, or null. */
function c1904_daily_remark_get( $staff_id, $date ) {
	global $wpdb;
	$t = c1904_table( 'daily_remarks' );
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE staff_id = %d AND remark_date = %s", $staff_id, $date ) ); // phpcs:ignore
}

/** Every staff remark for a day, newest first. */
function c1904_daily_remarks_for_date( $date ) {
	global $wpdb;
	$t = c1904_table( 'daily_remarks' );
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE remark_date = %s ORDER BY updated_at DESC, id DESC", $date ) ); // phpcs:ignore
}

/** Whether the current user still owes a remark for today. */
function c1904_daily_remark_pending( $staff_id ) {
	$r = c1904_daily_remark_get( $staff_id, c1904_today() );
	return ! ( $r && '' !== trim( (string) $r->body ) );
}

/**
 * Upsert one staff member's remark for a day. An empty body removes it so the board stays clean.
 *
 * @return true|WP_Error
 */
function c1904_save_daily_remark( $staff_id, $date, $body ) {
	global $wpdb;
	$t    = c1904_table( 'daily_remarks' );
	$body = trim( (string) $body );
	$row  = c1904_daily_remark_get( $staff_id, $date );
	if ( '' === $body ) {
		if ( $row ) {
			$wpdb->delete( $t, array( 'id' => $row->id ) );
		}
		return true;
	}
	if ( $row ) {
		$wpdb->update( $t, array( 'body' => $body, 'updated_at' => c1904_now() ), array( 'id' => $row->id ) );
	} else {
		$wpdb->insert(
			$t,
			array(
				'staff_id'    => (int) $staff_id,
				'remark_date' => $date,
				'body'        => $body,
				'created_at'  => c1904_now(),
				'updated_at'  => c1904_now(),
			)
		);
	}
	return true;
}

/** Prompt card pinned to the top of the Today screen: central and very visible, one tap to the board. */
function c1904_daily_banner() {
	if ( ! is_user_logged_in() ) {
		return;
	}
	$pending = c1904_daily_remark_pending( get_current_user_id() );
	$title   = $pending ? 'How did today go?' : 'Your daily remark is in';
	$sub     = $pending ? 'Leave your end-of-day remark for the team' : 'Tap to read the team’s notes or edit yours';
	echo '<a class="ui-cta ui-cta--daily' . ( $pending ? ' is-due' : '' ) . '" href="' . esc_url( c1904_staff_link( 'daily' ) ) . '">' . c1904_icon( 'edit' ) . '<span><b>' . esc_html( $title ) . '</b><small>' . esc_html( $sub ) . '</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
}

/**
 * The daily remark board. Everyone writes their own note for today and reads the whole team's.
 * Managers and the CEO can step back through earlier days.
 */
function c1904_staff_screen_daily() {
	$me    = get_current_user_id();
	$today = c1904_today();
	$date  = sanitize_text_field( wp_unslash( $_GET['d'] ?? $today ) );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $date > $today ) {
		$date = $today;
	}
	$is_today  = ( $date === $today );
	$yesterday = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );

	echo '<p class="ui-date">' . esc_html( $is_today ? 'Today · ' . current_time( 'l j F' ) : mysql2date( 'l j F Y', $date ) ) . '</p>';

	// Day picker: today, yesterday, or jump to any past date.
	echo '<div class="ui-hscroll ui-ranges">';
	echo '<a class="ui-chip ' . ( $is_today ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'daily' ) ) . '">Today</a>';
	echo '<a class="ui-chip ' . ( $date === $yesterday ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'daily', array( 'd' => $yesterday ) ) ) . '">Yesterday</a>';
	echo '</div>';
	echo '<form method="get" class="ui-daterange"><input type="hidden" name="tab" value="daily"><label class="ui-field"><span>Pick a day</span><input type="date" name="d" value="' . esc_attr( $date ) . '" max="' . esc_attr( $today ) . '"></label><button class="ui-btn ui-btn--sm">Show</button></form>';

	// Compose box, for today only. Pre-filled with the person's own note so they can edit it.
	if ( $is_today ) {
		$mine = c1904_daily_remark_get( $me, $today );
		$u    = wp_get_current_user();
		$first = trim( $u->first_name ) !== '' ? trim( $u->first_name ) : strtok( (string) $u->display_name, ' ' );
		$hello = $first ? 'Hi ' . $first . ', how did the day go?' : 'How did the day go?';
		?>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3><?php echo $mine ? 'Edit your remark' : 'Your remark for today'; ?></h3></div>
			<form method="post" class="ui-card ui-form" data-busy>
				<?php echo c1904_s_nonce( 'save_daily_remark' ); // phpcs:ignore ?>
				<label class="ui-field"><span><?php echo esc_html( $hello ); ?></span><textarea name="body" rows="4" placeholder="Closing remarks, what went well, anything to escalate…" maxlength="2000"><?php echo esc_textarea( $mine ? $mine->body : '' ); ?></textarea></label>
				<p class="ui-fine" style="margin-top:0!important">Everyone on the team can read today’s remarks. Leave it blank and save to remove yours.</p>
				<button class="ui-btn ui-btn--block" type="submit"><?php echo $mine ? 'Update remark' : 'Post remark'; ?></button>
			</form>
		</section>
		<?php
	}

	// The team's remarks for the day.
	$rows = c1904_daily_remarks_for_date( $date );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Team remarks</h3><span class="ui-count">' . count( $rows ) . '</span></div><div class="ui-list">';
	if ( ! $rows ) {
		echo c1904_empty( 'edit', 'No remarks yet', $is_today ? 'Be the first to say how today went.' : 'No one left a remark on this day.' ); // phpcs:ignore
	}
	foreach ( $rows as $r ) {
		$u    = get_userdata( $r->staff_id );
		$mine = ( (int) $r->staff_id === (int) $me );
		echo '<article class="ui-card ui-remark">';
		echo '<div class="ui-remark__head">' . c1904_avatar( $u ? $u : (int) $r->staff_id ); // phpcs:ignore
		echo '<span><b>' . esc_html( $u ? $u->display_name : 'Staff' ) . ( $mine ? ' <em class="ui-tag">You</em>' : '' ) . '</b><small>' . esc_html( ( $u ? c1904_role_label( $u ) . ' · ' : '' ) . mysql2date( 'g:i a', $r->updated_at ) ) . '</small></span></div>';
		echo '<p class="ui-remark__body">' . nl2br( esc_html( $r->body ) ) . '</p>';
		echo '</article>';
	}
	echo '</div></section>';
}

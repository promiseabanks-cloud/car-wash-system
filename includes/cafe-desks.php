<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Co-working desks and membership (0.25.0).
 *
 * Customers book a desk for a day from the app and pay from their wallet, or join Regular (12 desk days in 30 days)
 * or Resident (a desk every open day for 30 days). A member books a day without paying again.
 * Staff see today's desks on the cafe Orders board and tick people as arrived. Managers set the seats and switch it on.
 * Own tables and migration (site option c1904_desk_db), no change to db.php. Prices come from the cafe plans option.
 */

const C1904_DESK_DB = '1';

add_action(
	'init',
	function () {
		if ( C1904_DESK_DB === get_site_option( 'c1904_desk_db' ) ) {
			return;
		}
		global $wpdb;
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', c1904_table( 'cafe_orders' ) ) ) ) { // phpcs:ignore
			return;
		}
		$cs = $wpdb->get_charset_collate();
		$wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . c1904_table( 'desk_members' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			plan varchar(12) NOT NULL,
			start_date date NOT NULL,
			end_date date NOT NULL,
			days_total int(11) NOT NULL DEFAULT 0,
			amount int(11) NOT NULL DEFAULT 0,
			wallet_tx_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY customer_id (customer_id)
		) $cs" ); // phpcs:ignore
		$wpdb->query( 'CREATE TABLE IF NOT EXISTS ' . c1904_table( 'desk_bookings' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL,
			member_id bigint(20) unsigned NOT NULL DEFAULT 0,
			book_date date NOT NULL,
			status varchar(10) NOT NULL DEFAULT 'BOOKED',
			amount int(11) NOT NULL DEFAULT 0,
			wallet_tx_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY book_date (book_date),
			KEY customer_id (customer_id)
		) $cs" ); // phpcs:ignore
		update_site_option( 'c1904_desk_db', C1904_DESK_DB );
	},
	6
);

/* ---------- Settings and lookups ---------- */

function c1904_desk_on() {
	return (bool) get_site_option( 'c1904_cafe_desks_on', 0 );
}

function c1904_desk_seats() {
	return max( 1, (int) get_site_option( 'c1904_cafe_seats', 10 ) );
}

function c1904_desk_days_ahead() {
	return 14;
}

/** Plan rules. Regular: 12 desk days in 30 days. Resident: every day for 30 days (0 = no limit). */
function c1904_desk_plan_rules() {
	return array(
		'regular'  => array( 'days' => 12, 'span' => 30 ),
		'resident' => array( 'days' => 0, 'span' => 30 ),
	);
}

function c1904_desk_taken( $date ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . c1904_table( 'desk_bookings' ) . " WHERE book_date = %s AND status IN ('BOOKED','ARRIVED')", $date ) ); // phpcs:ignore
}

function c1904_desk_left( $date ) {
	return max( 0, c1904_desk_seats() - c1904_desk_taken( $date ) );
}

function c1904_desk_date_plus( $date, $days ) {
	return gmdate( 'Y-m-d', strtotime( $date . ' +' . (int) $days . ' day' ) );
}

/** The member's current membership (not expired), or null. */
function c1904_desk_member( $uid ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'desk_members' ) . ' WHERE customer_id = %d AND end_date >= %s ORDER BY id DESC LIMIT 1', $uid, c1904_today() ) ); // phpcs:ignore
}

function c1904_desk_member_used( $m ) {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . c1904_table( 'desk_bookings' ) . " WHERE member_id = %d AND status IN ('BOOKED','ARRIVED','NOSHOW')", (int) $m->id ) ); // phpcs:ignore
}

function c1904_desk_my_bookings( $uid ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'desk_bookings' ) . " WHERE customer_id = %d AND status = 'BOOKED' AND book_date >= %s ORDER BY book_date", $uid, c1904_today() ) ); // phpcs:ignore
}

function c1904_desk_price( $plan ) {
	$saved = get_site_option( 'c1904_cafe_plans', array() );
	return is_array( $saved ) && ! empty( $saved[ $plan ]['price'] ) ? (int) $saved[ $plan ]['price'] : 0;
}

function c1904_desk_mail( $uid, $subject, array $rows, $intro ) {
	$u = get_userdata( $uid );
	if ( $u && is_email( $u->user_email ) ) {
		c1904_mail( array( $u->user_email ), $subject, $rows, $intro );
	}
}

/* ---------- Actions ---------- */

/** Book one desk day. $member is used when the person has days left; otherwise the wallet pays the day pass. */
function c1904_desk_book( $uid, $date ) {
	global $wpdb;
	$today = c1904_today();
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || $date < $today || $date > c1904_desk_date_plus( $today, c1904_desk_days_ahead() ) ) {
		return new WP_Error( 'c1904_desk', 'Choose a day from today up to ' . c1904_desk_days_ahead() . ' days ahead.' );
	}
	$t = c1904_table( 'desk_bookings' );
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE customer_id = %d AND book_date = %s AND status IN ('BOOKED','ARRIVED')", $uid, $date ) ) ) { // phpcs:ignore
		return new WP_Error( 'c1904_desk', 'You already have a desk on ' . mysql2date( 'D j M', $date ) . '.' );
	}
	if ( c1904_desk_left( $date ) < 1 ) {
		return new WP_Error( 'c1904_desk', 'Sorry, every desk is taken on ' . mysql2date( 'D j M', $date ) . '. Try another day.' );
	}
	$m        = c1904_desk_member( $uid );
	$use_mem  = false;
	if ( $m && $m->start_date <= $date && $m->end_date >= $date ) {
		$use_mem = 0 === (int) $m->days_total || c1904_desk_member_used( $m ) < (int) $m->days_total;
	}
	$amount = 0;
	$tx     = 0;
	if ( ! $use_mem ) {
		$amount = c1904_desk_price( 'day' );
		if ( $amount < 1 ) {
			return new WP_Error( 'c1904_desk', 'The day pass price is not set yet. Please ask at the counter.' );
		}
		if ( c1904_wallet_balance( $uid ) < $amount ) {
			return new WP_Error( 'c1904_desk', 'Your wallet balance is too low for a day pass (' . c1904_naira( $amount ) . '). Top up first.' );
		}
		$tx = c1904_wallet_apply( $uid, -$amount, 'CHARGE', 'DESK-' . strtoupper( wp_generate_password( 10, false ) ), '1904 Cafe desk · ' . mysql2date( 'D j M', $date ) );
		if ( is_wp_error( $tx ) ) {
			return $tx;
		}
	}
	$ok = $wpdb->insert( $t, array( 'customer_id' => $uid, 'member_id' => $use_mem ? (int) $m->id : 0, 'book_date' => $date, 'status' => 'BOOKED', 'amount' => $amount, 'wallet_tx_id' => (int) $tx, 'created_at' => c1904_now() ) );
	if ( ! $ok ) {
		if ( $amount ) {
			c1904_wallet_apply( $uid, $amount, 'REFUND', 'DESKFAIL-' . $tx, 'Refund: desk not booked' );
		}
		return new WP_Error( 'c1904_db', 'Could not book the desk. Nothing was charged. Please try again.' );
	}
	$u = get_userdata( $uid );
	c1904_desk_mail(
		$uid,
		'Your 1904 Cafe desk is booked',
		array( 'Day' => mysql2date( 'l j F', $date ), 'Open' => c1904_cafe_hours(), 'Paid' => $use_mem ? 'Included in your membership' : c1904_naira( $amount ) . ' from your wallet', 'Where' => c1904_cafe_address() ),
		'Hello ' . c1904_first_name( $u ) . ', your desk is booked. Just walk in and tell the counter your name. To cancel, open Desks in the app (a day ahead, you get your money or your day back).'
	);
	return $use_mem ? 'Desk booked for ' . mysql2date( 'D j M', $date ) . ', from your membership.' : 'Desk booked for ' . mysql2date( 'D j M', $date ) . '. ' . c1904_naira( $amount ) . ' paid from your wallet.';
}

function c1904_desk_cancel( $uid, $id ) {
	global $wpdb;
	$t = c1904_table( 'desk_bookings' );
	$b = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d AND customer_id = %d", $id, $uid ) ); // phpcs:ignore
	if ( ! $b || 'BOOKED' !== $b->status ) {
		return new WP_Error( 'c1904_desk', 'Booking not found.' );
	}
	if ( $b->book_date <= c1904_today() ) {
		return new WP_Error( 'c1904_desk', 'Desks can be cancelled up to the day before. For today, please call the cafe.' );
	}
	$wpdb->update( $t, array( 'status' => 'CANCELLED' ), array( 'id' => (int) $b->id ) );
	if ( (int) $b->amount > 0 ) {
		c1904_wallet_apply( $uid, (int) $b->amount, 'REFUND', 'DESKCXL-' . (int) $b->id, 'Refund: desk cancelled for ' . mysql2date( 'D j M', $b->book_date ) );
	}
	c1904_desk_mail( $uid, 'Your 1904 Cafe desk was cancelled', array( 'Day' => mysql2date( 'l j F', $b->book_date ), 'Back to you' => (int) $b->amount > 0 ? c1904_naira( $b->amount ) . ' in your wallet' : 'Your desk day, back on your membership' ), 'Your desk booking is cancelled. You are always welcome to book another day.' );
	return (int) $b->amount > 0 ? 'Desk cancelled and ' . c1904_naira( $b->amount ) . ' went back to your wallet.' : 'Desk cancelled. The day is back on your membership.';
}

function c1904_desk_join( $uid, $plan ) {
	global $wpdb;
	$rules = c1904_desk_plan_rules();
	if ( ! isset( $rules[ $plan ] ) ) {
		return new WP_Error( 'c1904_desk', 'Choose a plan.' );
	}
	if ( c1904_desk_member( $uid ) ) {
		return new WP_Error( 'c1904_desk', 'You already have an active membership. You can join again when it ends.' );
	}
	$price = c1904_desk_price( $plan );
	if ( $price < 1 ) {
		return new WP_Error( 'c1904_desk', 'This plan\'s price is not set yet. Please ask at the counter.' );
	}
	if ( c1904_wallet_balance( $uid ) < $price ) {
		return new WP_Error( 'c1904_desk', 'Your wallet balance is too low for this plan (' . c1904_naira( $price ) . '). Top up first.' );
	}
	$tx = c1904_wallet_apply( $uid, -$price, 'CHARGE', 'MEMB-' . strtoupper( wp_generate_password( 10, false ) ), '1904 Cafe ' . ucfirst( $plan ) . ' membership' );
	if ( is_wp_error( $tx ) ) {
		return $tx;
	}
	$start = c1904_today();
	$end   = c1904_desk_date_plus( $start, $rules[ $plan ]['span'] - 1 );
	$ok    = $wpdb->insert( c1904_table( 'desk_members' ), array( 'customer_id' => $uid, 'plan' => $plan, 'start_date' => $start, 'end_date' => $end, 'days_total' => (int) $rules[ $plan ]['days'], 'amount' => $price, 'wallet_tx_id' => (int) $tx, 'created_at' => c1904_now() ) );
	if ( ! $ok ) {
		c1904_wallet_apply( $uid, $price, 'REFUND', 'MEMBFAIL-' . $tx, 'Refund: membership not saved' );
		return new WP_Error( 'c1904_db', 'Could not start the membership. Nothing was charged.' );
	}
	$u = get_userdata( $uid );
	c1904_desk_mail(
		$uid,
		'Welcome to 1904 Cafe ' . ucfirst( $plan ),
		array( 'Plan' => ucfirst( $plan ), 'Runs' => mysql2date( 'j M', $start ) . ' to ' . mysql2date( 'j M Y', $end ), 'Desk days' => $rules[ $plan ]['days'] ? $rules[ $plan ]['days'] . ' in these 30 days' : 'Every day we are open', 'Paid' => c1904_naira( $price ) . ' from your wallet' ),
		'Welcome, ' . c1904_first_name( $u ) . '. Open Desks in the app and pick the days you are coming. Booked days cost nothing more.'
	);
	return ucfirst( $plan ) . ' membership started. Pick your desk days below.';
}

add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_customer_action'] ) || ! is_user_logged_in() ) {
			return;
		}
		$action = sanitize_key( $_POST['c1904_customer_action'] );
		if ( ! in_array( $action, array( 'desk_book', 'desk_cancel', 'desk_join' ), true ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904_' . $action ) ) {
			return;
		}
		$back = c1904_app_link( 'desk' );
		if ( ! c1904_desk_on() ) {
			c1904_redirect_with( $back, 'Desk booking is not open yet.', true );
		}
		$uid  = get_current_user_id();
		$post = wp_unslash( $_POST );
		if ( 'desk_book' === $action ) {
			$r = c1904_desk_book( $uid, sanitize_text_field( ! empty( $post['date_other'] ) ? $post['date_other'] : ( $post['date'] ?? '' ) ) );
		} elseif ( 'desk_cancel' === $action ) {
			$r = c1904_desk_cancel( $uid, (int) ( $post['booking_id'] ?? 0 ) );
		} else {
			$r = c1904_desk_join( $uid, sanitize_key( $post['plan'] ?? '' ) );
		}
		c1904_redirect_with( $back, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
	},
	11
);

/** Staff: mark arrived or no-show, and the manager's settings. Called from c1904_co_staff_handle(). */
function c1904_desk_staff( $action, array $post, $me ) {
	global $wpdb;
	$back = c1904_staff_link( 'cafe_orders' );
	if ( 'cafe_online_desk_settings' === $action ) {
		if ( ! current_user_can( 'c1904_manage' ) ) {
			c1904_redirect_with( $back, 'Only a manager can change desk settings.', true );
		}
		update_site_option( 'c1904_cafe_desks_on', ! empty( $post['on'] ) ? 1 : 0 );
		update_site_option( 'c1904_cafe_seats', max( 1, min( 200, (int) ( $post['seats'] ?? 10 ) ) ) );
		c1904_redirect_with( $back, ! empty( $post['on'] ) ? 'Desk booking is ON with ' . c1904_desk_seats() . ' desks a day.' : 'Desk booking is OFF. Customers see the plans only.' );
	}
	$id = (int) ( $post['booking_id'] ?? 0 );
	$st = 'cafe_online_desk_arrive' === $action ? 'ARRIVED' : ( 'cafe_online_desk_noshow' === $action ? 'NOSHOW' : '' );
	if ( $st ) {
		$wpdb->update( c1904_table( 'desk_bookings' ), array( 'status' => $st ), array( 'id' => $id, 'status' => 'BOOKED' ) );
		c1904_redirect_with( $back, 'ARRIVED' === $st ? 'Marked as arrived.' : 'Marked as no-show.' );
	}
	c1904_redirect_with( $back, 'Unknown action.', true );
}

/* ---------- Customer screen ---------- */

function c1904_desk_app() {
	$uid    = get_current_user_id();
	$plans  = c1904_desk_plans();
	$name   = c1904_first_name( wp_get_current_user() );
	$bal    = c1904_wallet_balance( $uid );
	$m      = c1904_desk_member( $uid );
	$mine   = c1904_desk_my_bookings( $uid );
	$today  = c1904_today();
	$day    = c1904_desk_price( 'day' );
	$rules  = c1904_desk_plan_rules();
	?>
	<header class="sd-deskhead">
		<p class="sd-kicker">Co-working at 1904 Cafe</p>
		<h2>Book your desk.</h2>
		<p>Open <?php echo esc_html( c1904_cafe_hours() ); ?>. Fast Wi-Fi, power and good food within reach.</p>
	</header>
	<?php if ( $m ) : $used = c1904_desk_member_used( $m ); ?>
		<section class="dk-member">
			<span class="dk-member__tag"><?php echo esc_html( ucfirst( $m->plan ) ); ?> member</span>
			<b><?php echo (int) $m->days_total ? esc_html( max( 0, (int) $m->days_total - $used ) . ' of ' . (int) $m->days_total . ' desk days left' ) : 'A desk every day we are open'; ?></b>
			<small>Until <?php echo esc_html( mysql2date( 'j M Y', $m->end_date ) ); ?></small>
		</section>
	<?php endif; ?>
	<?php if ( $mine ) : ?>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3>Your desks</h3></div>
			<?php foreach ( $mine as $b ) : ?>
				<article class="dk-book">
					<span><b><?php echo esc_html( mysql2date( 'l j M', $b->book_date ) ); ?></b><small><?php echo (int) $b->amount ? esc_html( c1904_naira( $b->amount ) . ' · wallet' ) : 'Membership day'; ?><?php echo $b->book_date === $today ? ' · today' : ''; ?></small></span>
					<?php if ( $b->book_date > $today ) : ?>
						<form method="post" data-confirm="Cancel this desk?" data-confirm-title="Cancel desk" data-confirm-ok="Cancel desk" data-tone="danger"><?php echo c1904_nonce( 'desk_cancel' ); // phpcs:ignore ?><input type="hidden" name="booking_id" value="<?php echo (int) $b->id; ?>"><button class="ui-btn ui-btn--sm ui-btn--ghost">Cancel</button></form>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>
	<?php if ( ! c1904_desk_on() ) : ?>
		<div class="sd-order sd-order--soft"><span class="sd-order__icon"><?php echo c1904_icon( 'calendar' ); // phpcs:ignore ?></span><div><b>Desk booking opens soon</b><p>Ask at the counter or on WhatsApp in the meantime.</p></div></div>
	<?php else : ?>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3>Pick a day</h3></div>
			<form method="post" data-busy class="dk-days">
				<?php echo c1904_nonce( 'desk_book' ); // phpcs:ignore ?>
				<div class="dk-chips">
					<?php
					for ( $i = 0; $i <= 6; $i++ ) :
						$d    = c1904_desk_date_plus( $today, $i );
						$left = c1904_desk_left( $d );
						?>
						<label class="dk-chip <?php echo $left ? '' : 'is-full'; ?>"><input type="radio" name="date" value="<?php echo esc_attr( $d ); ?>" <?php echo $left ? '' : 'disabled'; ?> <?php echo 0 === $i && $left ? 'checked' : ''; ?>><span><small><?php echo 0 === $i ? 'Today' : esc_html( mysql2date( 'D', $d ) ); ?></small><b><?php echo esc_html( mysql2date( 'j', $d ) ); ?></b><em><?php echo $left ? esc_html( $left . ' left' ) : 'Full'; ?></em></span></label>
					<?php endfor; ?>
				</div>
				<label class="ui-field dk-more"><span>Or another day (up to <?php echo (int) c1904_desk_days_ahead(); ?> days ahead)</span><input type="date" name="date_other" min="<?php echo esc_attr( $today ); ?>" max="<?php echo esc_attr( c1904_desk_date_plus( $today, c1904_desk_days_ahead() ) ); ?>"></label>
				<p class="ui-fine"><?php echo $m ? 'Your membership covers the day. No extra charge.' : ( $day ? 'Day pass ' . esc_html( c1904_naira( $day ) ) . ', paid from your wallet (balance ' . esc_html( c1904_naira( $bal ) ) . ').' : 'The day pass price is not set yet.' ); ?></p>
				<button class="ui-btn ui-btn--block"><?php echo c1904_icon( 'calendar' ); // phpcs:ignore ?>Book my desk</button>
			</form>
		</section>
	<?php endif; ?>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Memberships</h3></div>
		<div class="sd-plans">
			<?php
			foreach ( $plans as $k => $p ) :
				if ( 'day' === $k ) {
					continue;
				}
				?>
				<article class="sd-plan <?php echo $p['featured'] ? 'is-featured' : ''; ?>">
					<?php if ( $p['featured'] ) : ?><em class="sd-plan__tag">Most popular</em><?php endif; ?>
					<h3><?php echo esc_html( $p['name'] ); ?></h3>
					<p class="sd-plan__for"><?php echo esc_html( $p['for'] ); ?></p>
					<p class="sd-plan__price"><?php echo $p['price'] ? '<b>' . esc_html( c1904_naira( $p['price'] ) ) . '</b><span>' . esc_html( $p['per'] ) . '</span>' : '<b class="is-ask">Ask at the counter</b>'; // phpcs:ignore ?></p>
					<ul><?php foreach ( $p['perks'] as $perk ) : ?><li><?php echo c1904_icon( 'check' ); // phpcs:ignore ?><?php echo esc_html( $perk ); ?></li><?php endforeach; ?></ul>
					<?php if ( c1904_desk_on() && $p['price'] && isset( $rules[ $k ] ) ) : ?>
						<?php if ( $m ) : ?>
							<button type="button" class="ui-btn ui-btn--block ui-btn--ghost" disabled>You are already a member</button>
						<?php else : ?>
							<form method="post" data-busy data-confirm="Join <?php echo esc_attr( $p['name'] ); ?> for <?php echo esc_attr( c1904_naira( $p['price'] ) ); ?> from your wallet?" data-confirm-title="Join <?php echo esc_attr( $p['name'] ); ?>" data-confirm-ok="Join"><?php echo c1904_nonce( 'desk_join' ); // phpcs:ignore ?><input type="hidden" name="plan" value="<?php echo esc_attr( $k ); ?>"><button class="ui-btn ui-btn--block <?php echo $p['featured'] ? '' : 'ui-btn--ghost'; ?>">Join <?php echo esc_html( $p['name'] ); ?></button></form>
						<?php endif; ?>
					<?php else : ?>
						<a class="ui-btn ui-btn--block ui-btn--ghost" href="<?php echo esc_url( c1904_cafe_whatsapp_link( 'Hello 1904 Cafe, this is ' . $name . ' (' . c1904_customer_code( $uid ) . '). I would like the ' . $p['name'] . ' desk plan.' ) ); ?>" target="_blank" rel="noopener">Ask about <?php echo esc_html( $p['name'] ); ?></a>
					<?php endif; ?>
				</article>
			<?php endforeach; ?>
		</div>
	</section>
	<?php
}

/* ---------- Staff board ---------- */

function c1904_desk_board() {
	global $wpdb;
	$bt     = c1904_table( 'desk_bookings' );
	$today  = c1904_today();
	$manage = current_user_can( 'c1904_manage' );
	$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT b.*, u.display_name FROM $bt b LEFT JOIN $wpdb->users u ON u.ID = b.customer_id WHERE b.book_date = %s AND b.status IN ('BOOKED','ARRIVED','NOSHOW') ORDER BY b.id", $today ) ); // phpcs:ignore
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Desks today <small class="cafe-count">' . (int) c1904_desk_taken( $today ) . ' of ' . (int) c1904_desk_seats() . '</small></h3></div>'; // phpcs:ignore
	if ( ! c1904_desk_on() ) {
		echo '<p class="ui-fine">Desk booking is OFF. Customers see the plans only.</p>'; // phpcs:ignore
	}
	if ( ! $rows ) {
		echo c1904_empty( 'monitor', 'No desks booked today', 'Bookings from the app appear here.' ); // phpcs:ignore
	}
	foreach ( $rows as $b ) {
		$m = $b->member_id ? 'Member' : 'Day pass';
		?>
		<article class="dk-book dk-book--<?php echo esc_attr( strtolower( $b->status ) ); ?>">
			<span><b><?php echo esc_html( $b->display_name ); ?></b><small><?php echo esc_html( $m . ' · ' . ( 'BOOKED' === $b->status ? 'expected' : ( 'ARRIVED' === $b->status ? 'arrived' : 'no-show' ) ) ); ?></small></span>
			<?php if ( 'BOOKED' === $b->status ) : ?>
				<span class="dk-book__btns">
					<form method="post" data-busy><?php echo c1904_s_nonce( 'cafe_online_desk_arrive' ); // phpcs:ignore ?><input type="hidden" name="booking_id" value="<?php echo (int) $b->id; ?>"><button class="ui-btn ui-btn--sm">Arrived</button></form>
					<form method="post" data-busy><?php echo c1904_s_nonce( 'cafe_online_desk_noshow' ); // phpcs:ignore ?><input type="hidden" name="booking_id" value="<?php echo (int) $b->id; ?>"><button class="ui-btn ui-btn--sm ui-btn--ghost">No-show</button></form>
				</span>
			<?php endif; ?>
		</article>
		<?php
	}
	$up = array();
	for ( $i = 1; $i <= 6; $i++ ) {
		$d    = c1904_desk_date_plus( $today, $i );
		$up[] = mysql2date( 'D j', $d ) . ': ' . c1904_desk_taken( $d );
	}
	echo '<p class="ui-fine">Booked next days: ' . esc_html( implode( ' · ', $up ) ) . '</p>'; // phpcs:ignore
	if ( $manage ) {
		echo '<details class="co-texts"><summary>Desk settings</summary><form method="post" data-busy>' . c1904_s_nonce( 'cafe_online_desk_settings' ) . '<p class="ui-fine">Customers can book desks once this is on. Day pass, Regular and Resident prices come from the cafe plans (More &gt; Prices and settings).</p>'; // phpcs:ignore
		echo '<label class="co-texts__on"><input type="checkbox" name="on" value="1" ' . checked( c1904_desk_on(), true, false ) . '> Let customers book desks and join plans</label>'; // phpcs:ignore
		echo '<label class="ui-field"><span>Desks available each day</span><input type="number" name="seats" min="1" max="200" value="' . (int) c1904_desk_seats() . '"></label>'; // phpcs:ignore
		echo '<button class="ui-btn ui-btn--sm">Save desks</button></form></details>';
	}
	echo '</section>';
}

<?php
/**
 * Emails for 1904 members and wallets.
 *
 * - Making an account for the cafe or a membership: a short tour of what to do next.
 * - Joining: the full walkthrough with pictures (check in, free washes, ordering, topping up). Renewing: a short receipt.
 * - 5 days before the end, the day before, and once after it has ended. Sent at 9 am Lagos; each goes out once
 *   (members.mailed keeps which), and none go to someone who has already renewed.
 * - Wallet running low: when a payment takes the balance under the amount in settings (₦5,000).
 *
 * Layout: includes/emails.php. Rules: membership.php. Prefix: c1904_mb_.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

function c1904_mb_mail( $u, $subject, array $a ) {
	return c1904_send_email( $u->user_email, $subject, $a + array( 'eyebrow' => '1904 Membership', 'tone' => 'cafe' ) );
}

/* ---------- Making an account ---------- */

add_filter(
	'c1904_customer_welcome',
	function ( $own, $u ) {
		$join = false !== strpos( (string) wp_unslash( $_POST['redirect'] ?? '' ), 'tab=member' ); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput
		if ( ( ! $join && 'cafe' !== c1904_services( $u->ID ) ) || ! c1904_mb_on() ) {
			return $own;
		}
		$price = c1904_naira( c1904_mb_price() );
		$steps = array(
			array( 'img' => 'member-4-wallet.jpg', 'title' => 'Add money to your wallet', 'text' => ( c1904_card_enabled() ? 'Open <b>Wallet</b> and top up by card, bank transfer or USSD, or pay at the counter and we add it for you.' : 'Pay at the counter by cash, card or transfer and give your 1904 ID. We add it to your <b>Wallet</b> while you wait.' ) ),
			array( 'img' => 'member-0-join.jpg', 'title' => 'Become a member', 'text' => 'Open <b>Member</b>, choose 1 or 3 months and pay from your wallet. It is ' . $price . ' a month and starts straight away.' ),
			array( 'img' => 'member-3-order.jpg', 'title' => 'Order from the cafe', 'text' => 'The same wallet pays for food and drinks. Order ahead in <b>Menu</b>, or give your 1904 ID at the counter.' ),
		);
		$body  = c1904_email_rows( array( 'Your 1904 ID' => c1904_customer_code( $u->ID ), 'Log in with' => $u->user_email ) );
		$body .= c1904_email_h2( 'Three things to do next' ) . c1904_email_steps( $join ? $steps : array( $steps[2], $steps[0], $steps[1] ) );
		$first = c1904_first_name( $u );
		return array(
			'subject'   => 'Welcome to 1904, ' . $first . '. Here is how to start',
			'title'     => 'Welcome to 1904,<br>' . esc_html( $first ) . '!',
			'eyebrow'   => '1904 Cafe',
			'tone'      => 'cafe',
			'preheader' => 'Your account and wallet are ready. Your 1904 ID is ' . c1904_customer_code( $u->ID ) . '.',
			'intro'     => '<p style="margin:0">Your account is ready, and it comes with a wallet. Your 1904 ID is <b style="white-space:nowrap">' . esc_html( c1904_customer_code( $u->ID ) ) . '</b>. Keep it handy: it is how we find you at the counter.</p>',
			'body'      => $body,
			'cta'       => $join ? array( 'Finish joining', c1904_app_url( '/?tab=member' ) ) : array( 'Open the 1904 app', c1904_app_url( '/?tab=cafe' ) ),
			'note'      => '<b style="color:#14181F">Tip:</b> on your phone, open the app and choose "Add to home screen" so 1904 sits next to your other apps.',
		);
	},
	10,
	2
);

/* ---------- Joining and renewing ---------- */

add_action(
	'c1904_mb_started',
	function ( $uid, $id, $renewed ) {
		$u = get_userdata( $uid );
		if ( ! $u ) {
			return;
		}
		$s     = c1904_mb_state( $uid );
		$first = c1904_first_name( $u );
		$code  = c1904_mb_code( $uid );
		$row   = array_values( array_filter( c1904_mb_rows( $uid ), fn( $r ) => (int) $r->id === (int) $id ) )[0] ?? null;
		$rows  = array(
			'Your 1904 ID'       => $code,
			'Paid'               => c1904_naira( $row ? $row->amount : 0 ) . ' for ' . ( c1904_mb_terms()[ $row ? (int) $row->months : 1 ] ?? '1 month' ),
			'Runs to the end of' => c1904_mb_date( $s['end'], 'l j F Y' ),
			'Free car washes'    => $s['washes'] . ' every 30 days, one a week',
			'Wallet balance'     => c1904_naira( c1904_wallet_balance( $uid ) ),
		);
		if ( $renewed ) {
			c1904_mb_mail(
				$u,
				'Your 1904 membership is renewed to ' . c1904_mb_date( $s['end'], 'j F' ),
				array(
					'title'     => 'Renewed. Thank you, ' . esc_html( $first ) . '.',
					'preheader' => 'Your new days start when the current ones end, so you lose nothing.',
					'intro'     => '<p style="margin:0">Your new days start when the current ones end, so you lose nothing.</p>',
					'body'      => c1904_email_rows( $rows ),
					'cta'       => array( 'See my membership', c1904_app_url( '/?tab=member' ) ),
				)
			);
			return;
		}
		$body  = c1904_email_rows( $rows );
		$body .= c1904_email_h2( 'How everything works' );
		$body .= c1904_email_steps(
			array(
				array( 'img' => 'member-1-home.jpg', 'title' => 'Your Member page', 'text' => 'Open the app and tap <b>Member</b>. You will see the days you have left, your free washes and how often you came in this month.' ),
				array( 'img' => 'member-2-checkin.jpg', 'title' => 'Scan when you arrive and when you leave', 'text' => 'Ask the cashier to show the member code, then point your phone camera at the customer screen. The first scan of the day checks you in, the next one checks you out. Logged in to the app, it happens at once. If not, type your ID, <b style="white-space:nowrap">' . esc_html( $code ) . '</b>.' ),
				array( 'img' => 'member-5-wash.jpg', 'title' => 'Get your free wash', 'text' => 'Drive in and give your ID, <b style="white-space:nowrap">' . esc_html( $code ) . '</b>. You get one free ' . esc_html( strtolower( c1904_mb_set( 'wash' ) ) ) . ' a week, ' . (int) $s['washes'] . ' in every 30 days. It covers ' . esc_html( c1904_mb_vehicle_words() ) . '.' ),
				array( 'img' => 'member-3-order.jpg', 'title' => 'Eat and drink from your wallet', 'text' => 'Order ahead in <b>Menu</b> and collect it at the counter, or order at the counter and pay with your ID. No cash, no change.' ),
				array( 'img' => 'member-4-wallet.jpg', 'title' => 'Keep your wallet topped up', 'text' => ( c1904_card_enabled() ? 'Add money in <b>Wallet</b>.' : 'Add money at the counter at any time.' ) . ' We email you when it runs low, and again before your membership ends.' ),
			)
		);
		c1904_mb_mail(
			$u,
			'You are a 1904 member, ' . $first . '. Here is how it works',
			array(
				'title'     => 'You are in,<br>' . esc_html( $first ) . '!',
				'preheader' => 'Your 1904 ID is ' . $code . '. Here is how to check in, use your free washes and order.',
				'intro'     => '<p style="margin:0">Your membership has started. The space, internet and power are yours every day we are open, ' . esc_html( c1904_cafe_hours() ) . '. Here is a quick tour so you get everything out of it.</p>',
				'body'      => $body,
				'cta'       => array( 'Open my membership', c1904_app_url( '/?tab=member' ) ),
				'note'      => '<b style="color:#14181F">Planning an event?</b> Members pay less to use the space. Ask at the counter or call ' . esc_html( c1904_business()['phone'] ) . '.<br><b style="color:#14181F">Tip:</b> on your phone, open the app and choose "Add to home screen". Checking in is then one tap away.',
			)
		);
	},
	10,
	3
);

/** "sedans, SUVs and large SUVs", in plain words. */
function c1904_mb_vehicle_words() {
	$w = array( 'Sedan' => 'sedans', 'SUV' => 'SUVs', 'SUV plus' => 'large SUVs', 'Bus' => 'buses', 'Truck' => 'trucks', 'Maruwa' => 'maruwas', 'Scooter' => 'scooters', 'Bike' => 'bikes' );
	$l = array_map( fn( $v ) => $w[ $v ] ?? $v, (array) c1904_mb_set( 'vehicles' ) );
	$z = array_pop( $l );
	return $l ? implode( ', ', $l ) . ' and ' . $z : (string) $z;
}

/* ---------- Reminders, 9 am Lagos ---------- */

add_action(
	'init',
	function () {
		if ( c1904_is_staff_site() && ! wp_next_scheduled( 'c1904_mb_daily' ) ) {
			$t = ( new DateTimeImmutable( 'today 09:00', wp_timezone() ) )->getTimestamp();
			wp_schedule_event( $t > time() ? $t : $t + DAY_IN_SECONDS, 'daily', 'c1904_mb_daily' );
		}
	},
	20
);
add_action( 'c1904_mb_daily', 'c1904_mb_remind' );

/** Sends what is due today. Returns how many went out. */
function c1904_mb_remind() {
	global $wpdb;
	$t     = c1904_table( 'members' );
	$today = c1904_today();
	// The last membership of each person, ending within 5 days or ended in the last 3.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.* FROM $t m WHERE m.status = 'OK' AND m.end_date BETWEEN %s AND %s AND NOT EXISTS (SELECT 1 FROM $t n WHERE n.customer_id = m.customer_id AND n.status = 'OK' AND (n.end_date > m.end_date OR (n.end_date = m.end_date AND n.id > m.id)))", c1904_mb_plus( $today, -3 ), c1904_mb_plus( $today, 5 ) ) ); // phpcs:ignore
	$n    = 0;
	foreach ( (array) $rows as $m ) {
		$left = c1904_mb_days( $today, $m->end_date );
		$kind = $left < 0 ? 'end' : ( $left <= 1 ? '1' : '5' );
		$done = array_filter( explode( ',', (string) $m->mailed ) );
		$u    = get_userdata( $m->customer_id );
		if ( ! $u || in_array( $kind, $done, true ) ) {
			continue;
		}
		$done[] = $kind;
		// Marked first, and only by one run: a second run at the same moment changes no row and stops here.
		if ( ! $wpdb->query( $wpdb->prepare( "UPDATE $t SET mailed = %s WHERE id = %d AND mailed = %s", implode( ',', $done ), $m->id, $m->mailed ) ) ) { // phpcs:ignore
			continue;
		}
		c1904_mb_send_reminder( $u, $m, $left );
		$n++;
	}
	return $n;
}

function c1904_mb_send_reminder( $u, $m, $left ) {
	$price = c1904_mb_price();
	$bal   = c1904_wallet_balance( $u->ID );
	$short = max( 0, $price - $bal );
	$s     = c1904_mb_state( $u->ID, $left < 0 ? $m->end_date : '' );
	$when  = $left < 0 ? 'has ended' : ( 0 === $left ? 'ends today' : ( 1 === $left ? 'ends tomorrow' : 'ends in ' . $left . ' days' ) );
	$rows  = array(
		( $left < 0 ? 'Ended on' : 'Runs to the end of' ) => c1904_mb_date( $m->end_date, 'l j F Y' ),
		'To renew'       => c1904_naira( $price ) . ' for 1 month, ' . c1904_naira( c1904_mb_price( 3 ) ) . ' for 3',
		'Wallet balance' => c1904_naira( $bal ),
	);
	if ( $left >= 0 && $s['can_wash'] ) {
		$rows['Free wash'] = 'One is ready. Use it before the end.';
	}
	c1904_mb_mail(
		$u,
		'Your 1904 membership ' . $when . '. Renew now',
		array(
			'title'     => 'Your membership<br>' . $when . '.',
			'preheader' => $short ? 'Add ' . c1904_naira( $short ) . ' to your wallet and renew in one tap.' : 'You have enough in your wallet. Renew in one tap.',
			'intro'     => '<p style="margin:0">Hi ' . esc_html( c1904_first_name( $u ) ) . ', ' . ( $left < 0 ? 'your membership has ended. Renew to get the space, internet, power and your ' . (int) c1904_mb_set( 'washes' ) . ' free washes back.' : 'renew now and keep working without a break. The new days start when these end, so you lose nothing by renewing early.' ) . '</p>',
			'body'      => c1904_email_rows( $rows ),
			'cta'       => $short ? array( 'Top up ' . c1904_naira( c1904_mb_topup_for( $short ) ) . ' and renew', c1904_app_url( '/?tab=member' ) ) : array( 'Renew now', c1904_app_url( '/?tab=member' ) ),
			'note'      => 'You can also renew at the cafe counter with cash, card or transfer. Your 1904 ID is <b style="color:#14181F;white-space:nowrap">' . esc_html( c1904_mb_code( $u->ID ) ) . '</b>.',
		)
	);
}

/* ---------- Wallet running low ---------- */

add_action(
	'c1904_wallet_moved',
	function ( $uid, $amount, $after, $ref ) {
		$low = (int) c1904_mb_set( 'low' );
		if ( $amount >= 0 || $after >= $low || $after - $amount < $low || 0 === strpos( (string) $ref, 'MEMB-' ) || ! get_user_meta( $uid, 'c1904_customer', true ) ) {
			return; // Only the payment that takes it under the line, so one email until they top up. Joining sends its own email.
		}
		// After everything else: the wallet is still locked here, and a payment that fails a moment later is put back.
		add_action(
			'shutdown',
			function () use ( $uid, $low ) {
				$u   = get_userdata( $uid );
				$bal = c1904_wallet_balance( $uid );
				if ( ! $u || $bal >= $low ) {
					return;
				}
				$s    = c1904_mb_state( $uid );
				$rows = array( 'Wallet balance' => c1904_naira( $bal ), 'Your 1904 ID' => c1904_customer_code( $uid ) );
				if ( $s['active'] ) {
					$rows['Membership'] = c1904_mb_left_words( $s['left'] );
				}
				c1904_send_email(
					$u->user_email,
					'Your 1904 wallet is down to ' . c1904_naira( $bal ),
					array(
						'title'     => 'Your wallet is<br>running low.',
						'eyebrow'   => '1904 Wallet',
						'preheader' => 'You have ' . c1904_naira( $bal ) . ' left. Top up so your next order or wash goes through.',
						'intro'     => '<p style="margin:0">Hi ' . esc_html( c1904_first_name( $u ) ) . ', you have <b>' . esc_html( c1904_naira( $bal ) ) . '</b> left. Top up now so your next order or wash goes through without a stop.</p>',
						'body'      => c1904_email_rows( $rows ),
						'cta'       => array( 'Top up my wallet', c1904_app_url( '/?tab=wallet' ) ),
						'note'      => c1904_card_enabled() ? 'Pay by card, bank transfer or USSD in the app, or top up at the counter.' : 'Top up at the counter by cash, card or transfer. Show your 1904 ID.',
					)
				);
			}
		);
	},
	10,
	4
);

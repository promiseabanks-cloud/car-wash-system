<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Every email the network sends: one bright 1904 layout with the business footer,
 * the customer and staff welcome walkthroughs, "you added a staff member" alerts
 * and the password emails.
 */

/** Business details printed in every email footer. */
function c1904_business() {
	return apply_filters(
		'c1904_business',
		array(
			'name'    => '1904 Solutions',
			'address' => '30A Iju Rd, Ifako-Ijaiye, Lagos 101232',
			'phone'   => '+234 703 607 6757',
			'site'    => '1904solutions.com',
		)
	);
}

/** Walkthrough picture shipped with the plugin (assets/email/). */
function c1904_email_img( $file ) {
	return C1904_URL . 'assets/email/' . $file;
}

/**
 * Builds a full HTML email.
 *
 * @param array $a title, intro (HTML), body (HTML), cta [label, url], note (HTML), preheader, eyebrow, tone (cobalt|sun|mint|coral|cafe).
 */
function c1904_email_html( array $a ) {
	$a    = array_merge( array( 'title' => '', 'intro' => '', 'body' => '', 'cta' => null, 'note' => '', 'preheader' => '', 'eyebrow' => '1904 Solutions', 'tone' => 'cobalt' ), $a );
	$b    = c1904_business();
	$tone = array(
		'cobalt' => array( '#1F4FD8', '#3D6BF0', '#FFFFFF' ),
		'sun'    => array( '#FFC531', '#FFD86B', '#14181F' ),
		'mint'   => array( '#2FBF8F', '#5FD6AE', '#FFFFFF' ),
		'coral'  => array( '#FF6B57', '#FF8C7C', '#FFFFFF' ),
		'cafe'   => array( '#16302A', '#2F5D50', '#F6F3EC' ),
	)[ $a['tone'] ] ?? array( '#1F4FD8', '#3D6BF0', '#FFFFFF' );
	$head = "font-family:'Bricolage Grotesque',Arial,Helvetica,sans-serif";
	$text = "font-family:'DM Sans',Arial,Helvetica,sans-serif";
	$tel  = preg_replace( '/[^0-9+]/', '', $b['phone'] );

	ob_start();
	?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title><?php echo esc_html( wp_strip_all_tags( $a['title'] ) ); ?></title>
<link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@700;800&family=DM+Sans:wght@400;600&display=swap" rel="stylesheet">
<style>
@media (max-width:620px){.c-wrap{padding:12px 8px!important}.c-pad{padding-left:20px!important;padding-right:20px!important}.c-title{font-size:30px!important}.c-step td{display:block!important;width:100%!important;box-sizing:border-box!important}.c-step .c-shot{padding:0!important}.c-step .c-shot img{display:block!important;width:100%!important;max-width:100%!important;border-radius:22px 22px 0 0!important}.c-step .c-txt{padding:18px 20px 22px!important}.c-step .c-num{display:table-cell!important;width:auto!important}}
.c-step td,.c-foot{word-wrap:break-word;overflow-wrap:anywhere}
a{color:#1F4FD8}
</style></head>
<body style="margin:0;padding:0;background:#F5F3EE">
<div style="display:none;max-height:0;overflow:hidden;opacity:0"><?php echo esc_html( $a['preheader'] ); ?></div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F5F3EE"><tr><td class="c-wrap" align="center" style="padding:28px 12px">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px">
	<tr><td style="background:<?php echo esc_attr( $tone[0] ); ?>;background-image:linear-gradient(135deg,<?php echo esc_attr( $tone[0] ); ?>,<?php echo esc_attr( $tone[1] ); ?>);border-radius:28px 28px 0 0;padding:0">
		<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
			<td class="c-pad" style="padding:30px 40px 8px">
				<table role="presentation" cellpadding="0" cellspacing="0"><tr>
					<td style="vertical-align:middle"><img src="<?php echo esc_url( C1904_URL . 'assets/icon-192.png' ); ?>" width="44" height="44" alt="1904" style="display:block;border-radius:12px;border:2px solid rgba(255,255,255,.6)"></td>
					<td style="vertical-align:middle;padding-left:12px;<?php echo $head; // phpcs:ignore ?>;font-weight:800;font-size:16px;color:<?php echo esc_attr( $tone[2] ); ?>;letter-spacing:-.01em"><?php echo esc_html( $a['eyebrow'] ); ?></td>
				</tr></table>
			</td>
			<td align="right" style="padding:26px 34px 0;font-size:0;line-height:0" aria-hidden="true">
				<span style="display:inline-block;width:14px;height:14px;border-radius:50%;background:#FFC531;margin-left:6px"></span><span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:#2FBF8F;margin-left:6px"></span><span style="display:inline-block;width:18px;height:18px;border-radius:50%;background:#FF6B57;margin-left:6px"></span>
			</td>
		</tr>
		<tr><td colspan="2" class="c-pad" style="padding:18px 40px 34px">
			<h1 class="c-title" style="margin:0;<?php echo $head; // phpcs:ignore ?>;font-weight:800;font-size:36px;line-height:1.05;letter-spacing:-.03em;color:<?php echo esc_attr( $tone[2] ); ?>"><?php echo wp_kses_post( $a['title'] ); ?></h1>
		</td></tr></table>
	</td></tr>
	<tr><td class="c-pad" style="background:#FFFFFF;padding:32px 40px 8px;<?php echo $text; // phpcs:ignore ?>;font-size:16px;line-height:1.6;color:#14181F">
		<?php if ( $a['intro'] ) : ?><div style="margin:0 0 22px"><?php echo wp_kses_post( $a['intro'] ); ?></div><?php endif; ?>
		<?php echo $a['body']; // phpcs:ignore -- built from escaped parts. ?>
		<?php if ( $a['cta'] ) : ?>
			<table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 26px"><tr><td style="border-radius:999px;background:#1F4FD8">
				<a href="<?php echo esc_url( $a['cta'][1] ); ?>" style="display:inline-block;padding:15px 30px;<?php echo $head; // phpcs:ignore ?>;font-weight:700;font-size:16px;color:#FFFFFF;text-decoration:none;border-radius:999px"><?php echo esc_html( $a['cta'][0] ); ?> &rarr;</a>
			</td></tr></table>
		<?php endif; ?>
		<?php if ( $a['note'] ) : ?><div style="margin:0 0 26px;padding:16px 18px;background:#F5F3EE;border-radius:16px;font-size:14px;line-height:1.55;color:#5A6170"><?php echo wp_kses_post( $a['note'] ); ?></div><?php endif; ?>
	</td></tr>
	<tr><td class="c-pad c-foot" align="center" style="background:#0E1B3D;border-radius:0 0 28px 28px;padding:30px 40px 32px;text-align:center;<?php echo $text; // phpcs:ignore ?>;font-size:13px;line-height:1.7;color:#AEB9D6">
		<div style="<?php echo $head; // phpcs:ignore ?>;font-weight:800;font-size:17px;color:#FFFFFF;margin-bottom:6px"><?php echo esc_html( $b['name'] ); ?> <span style="color:#FFC531">&#9679;</span></div>
		<?php echo esc_html( $b['address'] ); ?><br>
		<a href="tel:<?php echo esc_attr( $tel ); ?>" style="color:#FFFFFF;text-decoration:none"><?php echo esc_html( $b['phone'] ); ?></a> &nbsp;&middot;&nbsp; <a href="https://<?php echo esc_attr( $b['site'] ); ?>" style="color:#FFC531;text-decoration:none;font-weight:600"><?php echo esc_html( $b['site'] ); ?></a>
		<div style="margin-top:14px;font-size:12px;color:#7F8BAE">Car Wash &middot; 1904 Kids &middot; Cafe</div>
	</td></tr>
</table>
</td></tr></table>
</body></html>
	<?php
	return trim( ob_get_clean() );
}

/** Sends an email built with c1904_email_html(). */
function c1904_send_email( $to, $subject, array $a ) {
	if ( empty( $to ) ) {
		return false;
	}
	if ( empty( $a['preheader'] ) ) {
		$a['preheader'] = wp_strip_all_tags( $a['intro'] ?? '' );
	}
	$headers = array( 'Content-Type: text/html; charset=UTF-8' );
	$list    = array_values( array_unique( array_filter( array_map( 'trim', is_array( $to ) ? $to : explode( ',', $to ) ) ) ) );
	if ( count( $list ) > 1 ) {
		// Group notifications go out as Bcc so recipients never see each other's addresses.
		$headers[] = 'Bcc: ' . implode( ', ', $list );
		$to        = c1904_mail_inbox();
	}
	return wp_mail( $to, $subject, c1904_email_html( $a ), $headers );
}

/** Visible To address for Bcc'd group mail: the support inbox on the main domain. */
function c1904_mail_inbox() {
	return 'support@' . wp_parse_url( network_home_url(), PHP_URL_HOST );
}

/** Label and value rows as an email table. */
function c1904_email_rows( array $rows ) {
	$h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px;border-collapse:collapse">';
	foreach ( $rows as $k => $v ) {
		$h .= '<tr><td style="padding:11px 0;border-bottom:1px solid #EDEAE2;color:#5A6170;font-size:14px;width:42%;vertical-align:top">' . esc_html( $k ) . '</td><td style="padding:11px 0;border-bottom:1px solid #EDEAE2;font-weight:600;font-size:15px;vertical-align:top">' . esc_html( $v ) . '</td></tr>';
	}
	return $h . '</table>';
}

/** Numbered walkthrough steps, each with a snapshot of the screen. */
function c1904_email_steps( array $steps ) {
	$colors = array( '#1F4FD8', '#FFC531', '#2FBF8F', '#FF6B57', '#7B5CF0' );
	$h      = '';
	foreach ( array_values( $steps ) as $i => $s ) {
		$c   = $colors[ $i % count( $colors ) ];
		$ink = '#FFC531' === $c ? '#14181F' : '#FFFFFF';
		$h  .= '<table role="presentation" class="c-step" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 18px;background:#F5F3EE;border-radius:22px;overflow:hidden;table-layout:fixed"><tr>';
		if ( ! empty( $s['img'] ) && file_exists( C1904_DIR . 'assets/email/' . $s['img'] ) ) {
			$h .= '<td class="c-shot" width="210" style="padding:18px 0 18px 18px;vertical-align:middle;text-align:center"><img src="' . esc_url( c1904_email_img( $s['img'] ) ) . '" width="192" alt="' . esc_attr( $s['title'] ) . '" style="display:inline-block;width:192px;max-width:100%;height:auto;border-radius:16px;border:0"></td>';
		}
		$h  .= '<td class="c-txt" style="padding:22px 22px 22px 20px;vertical-align:middle">';
		$h  .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 6px"><tr><td class="c-num" style="padding:0 10px 0 0;vertical-align:middle"><span style="display:inline-block;width:30px;height:30px;line-height:30px;text-align:center;border-radius:50%;background:' . $c . ';color:' . $ink . ';font-weight:800;font-size:14px;font-family:Arial,sans-serif">' . ( $i + 1 ) . '</span></td>';
		$h  .= '<td class="c-num" style="padding:0;vertical-align:middle;font-family:\'Bricolage Grotesque\',Arial,sans-serif;font-weight:800;font-size:19px;line-height:1.2;letter-spacing:-.01em;color:#14181F">' . esc_html( $s['title'] ) . '</td></tr></table>';
		$h  .= '<div style="font-size:14.5px;line-height:1.55;color:#5A6170">' . wp_kses_post( $s['text'] ) . '</div>';
		$h  .= '</td></tr></table>';
	}
	return $h;
}

function c1904_email_h2( $text ) {
	return '<h2 style="margin:8px 0 16px;font-family:\'Bricolage Grotesque\',Arial,sans-serif;font-weight:800;font-size:22px;letter-spacing:-.02em;color:#14181F">' . esc_html( $text ) . '</h2>';
}

/** A one-time link to choose a new password on the app or staff site. */
function c1904_password_link( WP_User $u, $staff ) {
	$key = get_password_reset_key( $u );
	if ( is_wp_error( $key ) ) {
		return $staff ? c1904_staff_url( '/?tab=forgot' ) : c1904_app_url( '/?tab=forgot' );
	}
	$args = array( 'tab' => 'reset', 'key' => $key, 'login' => rawurlencode( $u->user_login ) );
	return add_query_arg( $args, $staff ? c1904_staff_url( '/' ) : c1904_app_url( '/' ) );
}

/* ---------- Welcome emails ---------- */

function c1904_send_customer_welcome( $uid ) {
	$u = get_userdata( $uid );
	if ( ! $u ) {
		return false;
	}
	$own = apply_filters( 'c1904_customer_welcome', null, $u ); // People who came for the cafe or a membership get their own tour (modules/membership-mail.php).
	if ( is_array( $own ) ) {
		return c1904_send_email( $u->user_email, $own['subject'], $own );
	}
	$first = c1904_first_name( $u );
	$body  = c1904_email_rows(
		array(
			'Your 1904 ID' => c1904_customer_code( $uid ),
			'Log in with'  => $u->user_email,
		)
	);
	$body .= c1904_email_h2( 'Your 1904 app in 5 steps' );
	$body .= c1904_email_steps(
		array(
			array( 'img' => 'app-1-home.jpg', 'title' => 'Your home screen', 'text' => 'Your wallet balance, your next booking and your recent washes, all in one place.' ),
			array( 'img' => 'app-2-garage.jpg', 'title' => 'Add your car', 'text' => 'Open <b>Garage</b> and add your car once: make, model, plate and colour. Sedan, SUV or truck sets your prices.' ),
			array( 'img' => 'app-3-book.jpg', 'title' => 'Book a wash', 'text' => 'Tap <b>Book</b>, pick your car, choose your services and a time. You see the total before you confirm.' ),
			array( 'img' => 'app-4-wallet.jpg', 'title' => 'Top up your wallet', 'text' => 'Add money in <b>Wallet</b> and pay for washes at the counter straight from your balance.' ),
			array( 'img' => 'app-5-me.jpg', 'title' => 'Show your ID at the counter', 'text' => 'Your 1904 ID lives in <b>Me</b>. The attendant uses it to find you and charge your wallet.' ),
		)
	);
	return c1904_send_email(
		$u->user_email,
		'Welcome to 1904, ' . $first . ' 🚗✨',
		array(
			'title'     => 'Welcome to 1904,<br>' . esc_html( $first ) . '!',
			'eyebrow'   => '1904 Car Wash',
			'preheader' => 'Your account is ready. Here is how to book your first wash in under a minute.',
			'intro'     => '<p style="margin:0">Your account is ready. Book washes in seconds, keep your cars on file and pay from your wallet at the counter. Here is a quick tour so you know your way around.</p>',
			'body'      => $body,
			'cta'       => array( 'Open the 1904 app', c1904_app_url( '/' ) ),
			'note'      => '<b style="color:#14181F">Tip:</b> on your phone, open the app and choose "Add to home screen" so 1904 sits next to your other apps.<br><b style="color:#14181F">Your password:</b> change it any time in <b>Me &rarr; Change password</b>, or use <a href="' . esc_url( c1904_app_url( '/?tab=forgot' ) ) . '">Forgot password</a> on the log in screen.',
		)
	);
}

/**
 * Tells a new staff member they were added and how the staff app works.
 *
 * @param bool $new_account True when the account was created just now (the manager chose the password).
 */
function c1904_send_staff_welcome( $uid, $role, $by_id, $new_account ) {
	$u = get_userdata( $uid );
	if ( ! $u ) {
		return false;
	}
	$by    = get_userdata( $by_id );
	$label = c1904_role_name( $role );
	$first = c1904_first_name( $u );
	$link  = c1904_password_link( $u, true );

	$body  = c1904_email_rows(
		array(
			'Your role'   => $label,
			'Added by'    => $by ? $by->display_name : '1904 Solutions',
			'Staff app'   => wp_parse_url( c1904_staff_url( '/' ), PHP_URL_HOST ),
			'Log in with' => $u->user_email,
		)
	);
	$body .= '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:0 0 28px"><tr><td style="border-radius:999px;background:#FFC531"><a href="' . esc_url( $link ) . '" style="display:inline-block;padding:13px 24px;font-family:\'Bricolage Grotesque\',Arial,sans-serif;font-weight:700;font-size:15px;color:#14181F;text-decoration:none;border-radius:999px">' . ( $new_account ? 'Set your own password' : 'Change your password' ) . '</a></td></tr></table>';
	$body .= c1904_email_h2( 'Find your way around' );
	$steps = array(
		array( 'img' => 'staff-1-log.jpg', 'title' => 'Log a wash', 'text' => 'Start typing a name, phone or plate and pick the customer from the suggestions. Tick the services, choose cash, POS, transfer or wallet, and save.' ),
		array( 'img' => 'staff-2-today.jpg', 'title' => 'Today', 'text' => 'Every wash logged today with the client, car and amount, plus the totals taken.' ),
		array( 'img' => 'staff-3-bookings.jpg', 'title' => 'Bookings', 'text' => 'Washes customers booked in the app. Tap <b>Start</b> when the car arrives and it fills in the log for you.' ),
		array( 'img' => 'staff-4-customers.jpg', 'title' => 'Customers and wallets', 'text' => 'Search any customer to see their cars and wash history, or top up their wallet at the counter.' ),
	);
	if ( in_array( $role, array( 'c1904_manager', 'c1904_ceo' ), true ) ) {
		$steps[] = array( 'img' => 'staff-5-stats.jpg', 'title' => 'Stats, reports and staff', 'text' => '<b>Stats</b> shows today against yesterday, your best day, week and month, the most washed car makes and what was spent. Under <b>More</b> you will find reports, Excel export and staff accounts. ' . ( 'c1904_ceo' === $role ? 'You can also void washes.' : 'Managers can also void washes.' ) );
		$steps[] = array( 'img' => 'staff-6-expenses.jpg', 'title' => 'Expenses', 'text' => 'Open <b>Expenses</b> to log fuel, water, electricity, washing materials or anything else. Add the amount, the litres for fuel or units for electricity, and a photo or video of the receipt or pump as proof.' );
	}
	$body .= c1904_email_steps( $steps );

	return c1904_send_email(
		$u->user_email,
		'You have been added to the 1904 team as ' . $label,
		array(
			'title'     => 'Welcome to the team, ' . esc_html( $first ) . '!',
			'eyebrow'   => '1904 Staff',
			'tone'      => 'mint',
			'preheader' => 'You are now a ' . $label . ' on the 1904 staff app.',
			'intro'     => '<p style="margin:0">' . esc_html( $by ? $by->display_name : 'A manager' ) . ' added you to the 1904 staff app as a <b>' . esc_html( $label ) . '</b>. ' . ( $new_account ? 'Your manager set a starting password for you. Please choose your own with the button below.' : 'Log in with your usual 1904 email and password.' ) . '</p>',
			'body'      => $body,
			'cta'       => array( 'Open the staff app', c1904_staff_url( '/' ) ),
			'note'      => 'Change your password any time in <b>More &rarr; Change password</b>, or use <a href="' . esc_url( c1904_staff_url( '/?tab=forgot' ) ) . '">Forgot password</a> on the log in screen. The set password button works once and expires in 24 hours.',
		)
	);
}

/** Lets the person who added the staff member, and every super admin, know. */
function c1904_send_staff_added_alerts( $uid, $role, $by_id ) {
	$u     = get_userdata( $uid );
	$by    = get_userdata( $by_id );
	$label = c1904_role_name( $role );
	if ( ! $u ) {
		return;
	}
	$rows = c1904_email_rows(
		array(
			'Name'     => $u->display_name,
			'Email'    => $u->user_email,
			'Role'     => $label,
			'Added by' => $by ? $by->display_name : '',
			'When'     => wp_date( 'j M Y, g:i a' ),
		)
	);
	$base = array(
		'eyebrow' => '1904 Staff',
		'tone'    => 'sun',
		'body'    => $rows,
		'cta'     => array( 'See your team', c1904_staff_url( '/?tab=team' ) ),
		'note'    => esc_html( c1904_first_name( $u ) ) . ' has been sent a welcome email with a walkthrough of the staff app and a link to set their own password. To remove access, open <b>More &rarr; Staff accounts</b>.',
	);
	if ( $by ) {
		c1904_send_email(
			$by->user_email,
			'You added ' . $u->display_name . ' as ' . $label,
			array_merge( $base, array( 'title' => 'You added ' . esc_html( $u->display_name ) . '.', 'intro' => '<p style="margin:0">' . esc_html( $u->display_name ) . ' is now a <b>' . esc_html( $label ) . '</b> on the 1904 staff app.</p>' ) )
		);
	}
	$admins = array();
	foreach ( get_super_admins() as $login ) {
		$a = get_user_by( 'login', $login );
		if ( $a && ( ! $by || $a->ID !== $by->ID ) ) {
			$admins[] = $a->user_email;
		}
	}
	if ( $admins ) {
		c1904_send_email(
			$admins,
			'New staff member: ' . $u->display_name . ' (' . $label . ')',
			array_merge( $base, array( 'title' => 'New ' . esc_html( strtolower( $label ) ) . ' on the team.', 'intro' => '<p style="margin:0">' . esc_html( $by ? $by->display_name : 'A manager' ) . ' added <b>' . esc_html( $u->display_name ) . '</b> as a <b>' . esc_html( $label ) . '</b> on the 1904 staff app.</p>' ) )
		);
	}
}

/** What each staff role can do, in menu order, as key => plain label (0.9.1). */
function c1904_role_powers( $role ) {
	$p = array(
		'log'       => 'Log washes, see Today, start Bookings, and look up customers and top up wallets',
		'concern'   => 'Report a concern privately to the CEO',
	);
	if ( 'c1904_cashier' === $role ) {
		$p += array( 'cashflow' => 'Cashflow: car wash money in by cash, POS, transfer and wallet (view only)' );
	}
	if ( in_array( $role, array( 'c1904_manager', 'c1904_ceo' ), true ) ) {
		$p += array(
			'dashboard' => 'Dashboard and highs: today against yesterday, best day, week and month',
			'expenses'  => 'Expenses: log fuel, water, electricity and materials with proof',
			'reports'   => 'Reports and Excel export for any date range',
			'void'      => 'Void a wash that was logged by mistake',
			'team'      => 'Staff accounts: add and remove clerks',
		);
	}
	if ( 'c1904_ceo' === $role ) {
		$p += array(
			'concerns' => 'Staff reports: read and reply to private reports from the team',
			'roles'    => 'Add managers and CEOs, and change anyone&rsquo;s role',
		);
	}
	return $p;
}

/** Walkthrough steps of the staff app for a role (0.9.1). */
function c1904_role_guide_steps( $role ) {
	$senior = in_array( $role, array( 'c1904_manager', 'c1904_ceo' ), true );
	$steps  = array(
		array( 'img' => 'staff-1-log.jpg', 'title' => 'Log a wash', 'text' => 'Start typing a name, phone or plate and pick the customer from the suggestions. Tick the services, choose cash, POS, transfer or wallet, and save.' ),
		array( 'img' => 'staff-2-today.jpg', 'title' => 'Today', 'text' => 'Every wash logged today with the client, car and amount, plus the totals taken.' . ( $senior ? ' As a ' . c1904_role_name( $role ) . ' you can also <b>void</b> a wash here, with a reason.' : '' ) ),
		array( 'img' => 'staff-3-bookings.jpg', 'title' => 'Bookings', 'text' => 'Washes customers booked in the app. Tap <b>Start</b> when the car arrives and it fills in the log for you.' ),
		array( 'img' => 'staff-4-customers.jpg', 'title' => 'Customers and wallets', 'text' => 'Search any customer to see their cars and wash history, or top up their wallet at the counter.' ),
	);
	if ( 'c1904_cashier' === $role ) {
		$steps[] = array( 'title' => 'Cashflow', 'text' => 'Open <b>Cashflow</b> to see the car wash money taken today or in any period, split by cash, POS, transfer and wallet. You can look but not change anything. When you top up a wallet or log a wash, pick how the customer paid.' );
	}
	if ( $senior ) {
		$steps[] = array( 'img' => 'staff-5-stats.jpg', 'title' => 'Stats and dashboard', 'text' => 'Open <b>Stats</b>, or <b>More &rarr; Dashboard and highs</b>, for today against yesterday, your best day, week and month, the most washed car makes and what was spent.' );
		$steps[] = array( 'img' => 'staff-6-expenses.jpg', 'title' => 'Expenses', 'text' => 'Open <b>Expenses</b> to log fuel, water, electricity, washing materials or anything else. Add the amount, the litres for fuel or units for electricity, and a photo or video of the receipt or pump as proof.' );
		$steps[] = array( 'title' => 'Reports and staff accounts', 'text' => 'Under <b>More</b>: <b>Reports and Excel export</b> gives totals for any dates and a file for Excel. <b>Staff accounts</b> lets you add a clerk and remove a clerk&rsquo;s access.' );
	}
	if ( 'c1904_ceo' === $role ) {
		$steps[] = array( 'title' => 'Managers, CEOs and roles', 'text' => 'In <b>More &rarr; Staff accounts</b> you can also add managers and CEOs. Under each person, pick Clerk, Manager or CEO and tap <b>Change role</b>. You cannot change your own role, and the last CEO cannot be moved down.' );
		$steps[] = array( 'title' => 'Private staff reports', 'text' => 'Open <b>More &rarr; Staff reports</b> to read concerns the team sends privately to the CEO. Mark them Looking or Resolved and reply; only the reporter sees your reply. Reports about you are never shown to you.' );
	}
	$steps[] = array( 'title' => 'Your profile and concerns', 'text' => 'Under <b>More</b> you can edit your photo, phone and email, change your password, and send a private concern to the CEO.' );
	return $steps;
}

/** Tell a staff member their role changed with a guide to their new access, and let the other CEOs and super admins know (0.9.1). */
function c1904_send_role_changed_emails( $uid, $old, $new, $by_id ) {
	$u  = get_userdata( $uid );
	$by = get_userdata( $by_id );
	if ( ! $u ) {
		return;
	}
	$from   = c1904_role_name( $old );
	$to     = c1904_role_name( $new );
	$who    = $by ? $by->display_name : 'The CEO';
	$was    = c1904_role_powers( $old );
	$now    = c1904_role_powers( $new );
	$gained = array_diff_key( $now, $was );
	$lost   = array_diff_key( $was, $now );
	$up     = count( $now ) > count( $was );
	$li     = function ( $items, $mark, $color ) {
		$h = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 24px">';
		foreach ( $items as $t ) {
			$h .= '<tr><td width="28" style="padding:7px 0;vertical-align:top;font-weight:800;font-size:16px;color:' . $color . '">' . $mark . '</td><td style="padding:7px 0;font-size:15px;line-height:1.5;color:#14181F">' . wp_kses_post( $t ) . '</td></tr>';
		}
		return $h . '</table>';
	};

	$body = c1904_email_rows(
		array(
			'Was'        => $from,
			'Now'        => $to,
			'Changed by' => $by ? $by->display_name : '',
			'When'       => wp_date( 'j M Y, g:i a' ),
		)
	);
	if ( $gained ) {
		$body .= c1904_email_h2( 'New for you' ) . $li( $gained, '+', '#137A57' );
	}
	if ( $lost ) {
		$body .= c1904_email_h2( 'No longer in your app' ) . $li( $lost, '&ndash;', '#B23A2B' );
	}
	$body .= c1904_email_h2( 'Find your way around as a ' . $to );
	$body .= c1904_email_steps( c1904_role_guide_steps( $new ) );

	c1904_send_email(
		$u->user_email,
		( $up ? 'You are now a ' : 'Your 1904 staff role is now ' ) . $to,
		array(
			'eyebrow'   => '1904 Staff',
			'tone'      => $up ? 'mint' : 'sun',
			'title'     => ( $up ? 'Congratulations, ' . esc_html( c1904_first_name( $u ) ) . '! ' : '' ) . 'You are now a ' . esc_html( $to ) . '.',
			'preheader' => 'Your role on the 1904 staff app changed from ' . $from . ' to ' . $to . '. Here is what you can do now.',
			'intro'     => '<p style="margin:0">' . esc_html( $who ) . ' changed your role on the 1904 staff app from <b>' . esc_html( $from ) . '</b> to <b>' . esc_html( $to ) . '</b>. Your log in stays the same. Open the app, or pull down to refresh it if it is already open, and your ' . ( $up ? 'new tabs and menu items appear' : 'menu updates' ) . ' straight away.</p>',
			'body'      => $body,
			'cta'       => array( 'Open the staff app', c1904_staff_url( '/' ) ),
			'note'      => 'If you think this change is a mistake, speak to your CEO.',
		)
	);

	$rows = c1904_email_rows(
		array(
			'Name'       => $u->display_name,
			'Was'        => $from,
			'Now'        => $to,
			'Changed by' => $by ? $by->display_name : '',
			'When'       => wp_date( 'j M Y, g:i a' ),
		)
	);
	$list = array();
	foreach ( get_super_admins() as $login ) {
		$a = get_user_by( 'login', $login );
		if ( $a ) {
			$list[ $a->ID ] = $a->user_email;
		}
	}
	foreach ( get_users( array( 'role' => 'c1904_ceo', 'blog_id' => get_current_blog_id() ) ) as $a ) {
		$list[ $a->ID ] = $a->user_email;
	}
	unset( $list[ (int) $by_id ], $list[ (int) $uid ] );
	if ( $list ) {
		c1904_send_email(
			array_values( $list ),
			'Role changed: ' . $u->display_name . ' is now ' . $to,
			array(
				'eyebrow' => '1904 Staff',
				'tone'    => 'sun',
				'title'   => esc_html( $u->display_name ) . ' is now a ' . esc_html( $to ) . '.',
				'intro'   => '<p style="margin:0">' . esc_html( $by ? $by->display_name : 'A CEO' ) . ' changed <b>' . esc_html( $u->display_name ) . '</b> from <b>' . esc_html( $from ) . '</b> to <b>' . esc_html( $to ) . '</b> on the 1904 staff app. They have been emailed a guide to their new access.</p>',
				'body'    => $rows,
				'cta'     => array( 'See your team', c1904_staff_url( '/?tab=team' ) ),
				'note'    => 'Only the CEO and super admins can change roles. If you did not expect this, open <b>More &rarr; Staff accounts</b> and check the team.',
			)
		);
	}
}

/* ---------- Password emails ---------- */

function c1904_send_reset_email( WP_User $u, $staff ) {
	return c1904_send_email(
		$u->user_email,
		'Reset your 1904 password',
		array(
			'title'     => 'Let&rsquo;s get you back in.',
			'eyebrow'   => $staff ? '1904 Staff' : '1904 Car Wash',
			'preheader' => 'Use this link to choose a new password. It expires in 24 hours.',
			'intro'     => '<p style="margin:0">Hi ' . esc_html( c1904_first_name( $u ) ) . ', someone asked to reset the password for <b>' . esc_html( $u->user_email ) . '</b>. Tap the button to choose a new one.</p>',
			'cta'       => array( 'Choose a new password', c1904_password_link( $u, $staff ) ),
			'note'      => 'The link works once and expires in 24 hours. If you did not ask for this, you can ignore this email and your password stays the same.',
		)
	);
}

function c1904_send_password_changed_email( WP_User $u, $staff ) {
	return c1904_send_email(
		$u->user_email,
		'Your 1904 password was changed',
		array(
			'title'     => 'Password changed.',
			'eyebrow'   => $staff ? '1904 Staff' : '1904 Car Wash',
			'tone'      => 'mint',
			'preheader' => 'Your 1904 password was just changed.',
			'intro'     => '<p style="margin:0">Hi ' . esc_html( c1904_first_name( $u ) ) . ', the password for <b>' . esc_html( $u->user_email ) . '</b> was changed on ' . esc_html( wp_date( 'j M Y \a\t g:i a' ) ) . '.</p>',
			'cta'       => array( 'Log in', $staff ? c1904_staff_url( '/' ) : c1904_app_url( '/login/' ) ),
			'note'      => 'Not you? Reset your password straight away with <a href="' . esc_url( $staff ? c1904_staff_url( '/?tab=forgot' ) : c1904_app_url( '/?tab=forgot' ) ) . '">Forgot password</a> and call us on ' . esc_html( c1904_business()['phone'] ) . '.',
		)
	);
}

/* ---------- Every other email gets the same look ---------- */

add_filter(
	'wp_mail_from_name',
	function ( $name ) {
		return 'WordPress' === $name ? '1904 Solutions' : $name;
	}
);

// Plain-text emails from WordPress itself (and anything else) are wrapped in the 1904 layout so the footer is always there.
add_filter(
	'wp_mail',
	function ( $args ) {
		$headers = is_array( $args['headers'] ) ? implode( "\n", $args['headers'] ) : (string) $args['headers'];
		if ( false !== stripos( $headers, 'text/html' ) || false !== stripos( (string) $args['message'], '<html' ) ) {
			return $args;
		}
		$text            = esc_html( (string) $args['message'] );
		$text            = make_clickable( $text );
		$args['message'] = c1904_email_html(
			array(
				'title' => esc_html( wp_specialchars_decode( (string) $args['subject'] ) ),
				'body'  => '<div style="margin:0 0 26px">' . nl2br( $text ) . '</div>',
			)
		);
		$extra           = 'Content-Type: text/html; charset=UTF-8';
		$args['headers'] = is_array( $args['headers'] ) ? array_merge( $args['headers'], array( $extra ) ) : trim( $headers . "\n" . $extra );
		return $args;
	}
);

// Our own screens send their own password emails; skip WordPress's "password changed" note to the site admin.
remove_action( 'after_password_reset', 'wp_password_change_notification' );

// "Forgot password" links on the app and staff sites open the 1904 screen instead of wp-login.php.
add_filter(
	'lostpassword_url',
	function ( $url ) {
		if ( function_exists( 'c1904_is_shell_site' ) && c1904_is_shell_site() ) {
			return home_url( '/?tab=forgot' );
		}
		return $url;
	}
);

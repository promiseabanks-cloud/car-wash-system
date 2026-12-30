<?php
/**
 * 1904 membership in the customer app (app.1904solutions.com).
 *
 * - Member tab (?tab=member): join from the wallet, or see days left, free washes left, days used and past check-ins.
 * - Check in (?tab=checkin&k=KEY): where the code on the counter screen leads. The first scan of the day checks a logged-in
 *   member in, the next one checks them out; everyone else types their 1904 ID. Opened without a key it is a scanner.
 *   The scan is done before the page is drawn and the key leaves the address, so refreshing never scans twice.
 * - A one-line strip on the cafe home, car wash home and wallet.
 *
 * Rules and money: membership.php. Look: assets/membership.css and .js. Prefix: c1904_mb_.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

function c1904_mb_is_app() {
	return function_exists( 'c1904_is_shell_site' ) && c1904_is_shell_site() && ! c1904_is_staff_site();
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! c1904_mb_is_app() ) {
			return;
		}
		wp_enqueue_style( 'c1904-member', C1904_URL . 'assets/membership.css', array( 'c1904-app' ), c1904_asset_ver( 'assets/membership.css' ) );
		if ( in_array( c1904_shell()['screen'], array( 'member', 'checkin' ), true ) ) {
			wp_enqueue_script( 'c1904-member', C1904_URL . 'assets/membership.js', array( 'c1904-app' ), c1904_asset_ver( 'assets/membership.js' ), true );
			wp_localize_script( 'c1904-member', 'C1904MB', array( 'jsqr' => C1904_URL . 'assets/jsqr.min.js?v=' . c1904_asset_ver( 'assets/jsqr.min.js' ), 'link' => c1904_app_link( 'checkin' ) ) );
		}
	},
	103
);

/* ---------- Actions ---------- */

add_action(
	'init',
	function () {
		$action = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? sanitize_key( $_POST['c1904_customer_action'] ?? '' ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $action, array( 'member_join', 'member_id', 'member_stay' ), true ) || ! c1904_mb_is_app() ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904_' . $action ) ) {
			return; // customer.php has already asked them to try again.
		}
		$post = wp_unslash( $_POST );
		if ( 'member_join' === $action && is_user_logged_in() ) {
			$uid = get_current_user_id();
			$r   = c1904_mb_buy( $uid, (int) ( $post['months'] ?? 0 ), 'WALLET', 0, sanitize_text_field( $post['key'] ?? '' ) );
			if ( is_wp_error( $r ) ) {
				if ( 'c1904_mb_short' === $r->get_error_code() ) {
					$short = (int) $r->get_error_data()['short'];
					c1904_redirect_with( c1904_app_link( 'wallet', array( 'amount' => c1904_mb_topup_for( $short ) ) ), 'Add ' . c1904_naira( $short ) . ' or more to your wallet, then join.', true );
				}
				c1904_redirect_with( c1904_app_link( 'member' ), $r->get_error_message(), true );
			}
			if ( ! c1904_has_carwash( $uid ) ) { // Free washes come with it, so the car wash joins a cafe-only account.
				update_user_meta( $uid, 'c1904_services', 'both' );
			}
			c1904_set_side_cookie( 'cafe' );
			c1904_redirect_with( c1904_app_link( 'member' ), ( $r['renewed'] ? 'Renewed. Your membership now runs to ' : 'Welcome, member. You are in until ' ) . c1904_mb_date( $r['end'], 'j F Y' ) . '.' );
		}
		if ( 'member_stay' === $action && is_user_logged_in() ) { // Checked out by mistake: only just after, so nobody checks in from home.
			$v = c1904_mb_today_visit( get_current_user_id() );
			if ( $v && $v->out_at && strtotime( c1904_now() ) - strtotime( $v->out_at ) < C1904_MB_KEY ) {
				c1904_mb_checkin( get_current_user_id(), 'APP', 0, 'in' );
			}
			wp_safe_redirect( c1904_app_link( 'checkin', array( 'now' => 1 ) ) );
			exit;
		}
		if ( 'member_id' === $action ) {
			$GLOBALS['c1904_mb_result'] = c1904_mb_by_id( (string) ( $post['id'] ?? '' ), (string) ( $post['k'] ?? '' ) );
		}
	},
	12
);

/** A signed-in member's scan: switch them in or out, then show where they stand on an address without the key. */
add_action(
	'template_redirect',
	function () {
		$key = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', sanitize_text_field( wp_unslash( $_GET['k'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $key || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! c1904_mb_is_app() || ! is_user_logged_in() || 'checkin' !== c1904_shell()['screen'] ) {
			return;
		}
		$screen = c1904_mb_key_ok( $key );
		if ( ! $screen ) {
			return; // The page says the code has timed out.
		}
		$r = c1904_mb_checkin( get_current_user_id(), 'APP' );
		c1904_mb_tell_screen( $screen, $r );
		nocache_headers();
		wp_safe_redirect( c1904_app_link( 'checkin', array( 'now' => 1 ) ) );
		exit;
	},
	5
);

/** Someone at the counter typed their ID. The key from the screen must be a live one, so nobody can try IDs from home. */
function c1904_mb_by_id( $id, $key ) {
	$screen = c1904_mb_key_ok( $key );
	if ( ! $screen ) {
		return new WP_Error( 'c1904_mb_key', 'That code has timed out. Ask the cashier to show it again.' );
	}
	if ( c1904_too_many( 'mbid', 120, 10 * MINUTE_IN_SECONDS ) || c1904_bump( 'mbkey', $key, 20 * MINUTE_IN_SECONDS ) > 60 ) { // Everyone in the cafe shares one internet address, so this is generous.
		return new WP_Error( 'c1904_mb', 'Too many tries. Please ask the cashier to check you in.' );
	}
	$uid = c1904_mb_user_from_id( $id );
	if ( ! $uid ) {
		return new WP_Error( 'c1904_mb', 'We do not know that ID. It is two letters and two or three numbers, like BE 45.' );
	}
	$r = c1904_mb_checkin( $uid, 'ID' );
	c1904_mb_tell_screen( $screen, $r );
	return $r;
}

/* ---------- Small pieces ---------- */

/** What to top up when a wallet is short: the smallest amount the wallet takes, rounded up to a clean figure. */
function c1904_mb_topup_for( $short ) {
	return max( (int) get_site_option( 'c1904_min_topup', 1000 ), (int) ceil( $short / 500 ) * 500 );
}

/** The benefits as a list. */
function c1904_mb_perk_list() {
	echo '<ul class="mb-perks">';
	foreach ( c1904_mb_perks() as $p ) {
		echo '<li><span>' . c1904_icon( $p[0] ) . '</span><div><b>' . esc_html( $p[1] ) . '</b><small>' . esc_html( $p[2] ) . '</small></div></li>'; // phpcs:ignore
	}
	echo '</ul>';
}

/** One line about membership on other screens. */
function c1904_mb_strip( $where ) {
	$uid = get_current_user_id();
	$s   = $uid ? c1904_mb_state( $uid ) : array( 'active' => false, 'ever' => false );
	if ( ! $s['active'] && ! c1904_mb_on() ) {
		return;
	}
	$icon = 'idcard';
	$link = c1904_app_link( 'member' );
	if ( $s['active'] ) {
		$title = 'carwash' === $where && $s['can_wash'] ? 'Your free wash is ready' : 'Member · ' . c1904_mb_left_words( $s['left'] );
		$text  = 'carwash' === $where && $s['can_wash'] ? 'Drive in and show your 1904 ID, ' . c1904_mb_code( $uid ) . '.' : $s['washes_left'] . ' of ' . $s['washes'] . ' free washes left this month';
		$icon  = 'carwash' === $where ? 'car' : 'idcard';
		if ( $s['left'] <= 5 ) {
			$text = 'Ends ' . c1904_mb_date( $s['end'], 'l j F' ) . '. Renew now and lose no days.';
		}
	} elseif ( $s['ever'] ) {
		$title = 'Your membership ended ' . c1904_mb_date( $s['last_end'], 'j F' );
		$text  = 'Renew for ' . c1904_naira( c1904_mb_price() ) . ' and pick up where you left off.';
	} elseif ( 'wallet' === $where && c1904_wallet_balance( $uid ) >= c1904_mb_price() ) {
		$title = 'You have enough to become a member';
		$text  = c1904_naira( c1904_mb_price() ) . ' for 30 days, with ' . (int) c1904_mb_set( 'washes' ) . ' free car washes.';
	} else {
		$title = 'Become a member';
		$text  = 'Space, internet, power and ' . (int) c1904_mb_set( 'washes' ) . ' free car washes. ' . c1904_naira( c1904_mb_price() ) . ' a month.';
	}
	echo '<a class="mb-strip sd-pop' . ( $s['active'] ? ' is-on' : '' ) . '" href="' . esc_url( $link ) . '"><span class="mb-strip__i">' . c1904_icon( $icon ) . '</span><span class="mb-strip__t"><b>' . esc_html( $title ) . '</b><small>' . esc_html( $text ) . '</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
}

/** Join or renew: pick 1 or 3 months and pay from the wallet, or see how much is missing. */
function c1904_mb_pay_form( $uid, $renew ) {
	$bal = c1904_wallet_balance( $uid );
	$s   = c1904_mb_state( $uid );
	$key = wp_generate_password( 24, false );
	?>
	<form method="post" class="mb-pay" data-busy data-mb-pay data-balance="<?php echo (int) $bal; ?>" data-confirm="Pay for {months} of membership from your wallet?" data-confirm-title="<?php echo $renew ? 'Renew membership' : 'Become a member'; ?>" data-confirm-ok="Yes, pay">
		<?php echo c1904_nonce( 'member_join' ); // phpcs:ignore ?>
		<input type="hidden" name="key" value="<?php echo esc_attr( $key ); ?>">
		<div class="mb-terms" role="radiogroup" aria-label="How long">
			<?php
			foreach ( c1904_mb_terms() as $m => $label ) :
				$price = c1904_mb_price( $m );
				$end   = c1904_mb_plus( $s['end'] ? $s['end'] : c1904_today(), 30 * $m );
				$short = max( 0, $price - $bal );
				?>
				<label class="mb-term"><input type="radio" name="months" value="<?php echo (int) $m; ?>" <?php checked( 1, $m ); ?> data-price="<?php echo (int) $price; ?>" data-top="<?php echo $short ? (int) c1904_mb_topup_for( $short ) : 0; ?>" data-short="<?php echo esc_attr( c1904_naira( $short ) ); ?>" data-after="<?php echo esc_attr( c1904_naira( max( 0, $bal - $price ) ) ); ?>"><span class="mb-term__name"><?php echo esc_html( $label ); ?></span><i aria-hidden="true"><?php echo c1904_icon( 'check' ); // phpcs:ignore ?></i><b><?php echo esc_html( c1904_naira( $price ) ); ?></b><small>Runs to <?php echo esc_html( c1904_mb_date( $end, 'j M Y' ) ); ?></small></label>
			<?php endforeach; ?>
		</div>
		<?php
		$short = max( 0, c1904_mb_price() - $bal );
		$pay   = $renew ? 'Renew from my wallet' : 'Pay from my wallet';
		?>
		<p class="mb-bal"><span>In your wallet</span><b><?php echo esc_html( c1904_naira( $bal ) ); ?></b><small data-mb-note><?php echo esc_html( $short ? 'You need ' . c1904_naira( $short ) . ' more' : c1904_naira( $bal - c1904_mb_price() ) . ' left after this' ); ?></small></p>
		<button class="ui-btn ui-btn--block" data-mb-go <?php echo $short ? 'hidden' : ''; ?>><?php echo esc_html( $pay ); ?></button>
		<a class="ui-btn ui-btn--block" data-mb-top data-href="<?php echo esc_url( c1904_app_link( 'wallet' ) ); ?>" href="<?php echo esc_url( c1904_app_link( 'wallet', array( 'amount' => c1904_mb_topup_for( $short ) ) ) ); ?>" <?php echo $short ? '' : 'hidden'; ?>><?php echo c1904_icon( 'plus' ); // phpcs:ignore ?>Top up my wallet</a>
	</form>
	<?php
}

/* ---------- The Member tab ---------- */

function c1904_mb_app() {
	$uid = get_current_user_id();
	$s   = c1904_mb_state( $uid );
	if ( $s['active'] ) {
		c1904_mb_dashboard( $uid, $s );
		return;
	}
	if ( ! c1904_mb_on() ) {
		echo c1904_empty( 'idcard', 'Membership opens again soon', 'Ask at the counter, or check back here.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_app_link( 'cafe' ) ) . '">Back to the cafe</a>' ); // phpcs:ignore
		return;
	}
	?>
	<div class="mb-two">
		<section class="mb-hero">
			<p class="mb-hero__kick">1904 Membership</p>
			<h2><?php echo $s['ever'] ? 'Good to have you back.' : 'Your place to work, eat and shine.'; ?></h2>
			<p class="mb-hero__price"><b><?php echo esc_html( c1904_naira( c1904_mb_price() ) ); ?></b><span>for 30 days</span></p>
			<p class="mb-hero__sub"><?php echo $s['ever'] ? 'Your last membership ended on ' . esc_html( c1904_mb_date( $s['last_end'], 'j F Y' ) ) . '. Join again and your 1904 ID stays the same.' : 'One plan with everything in it. It starts the moment you pay.'; ?></p>
		</section>
		<section class="mb-join">
			<h3><?php echo $s['ever'] ? 'Renew' : 'Join today'; ?></h3>
			<?php c1904_mb_pay_form( $uid, $s['ever'] ); ?>
		</section>
		<section class="mb-what">
			<h3>What you get</h3>
			<?php c1904_mb_perk_list(); ?>
		</section>
	</div>
	<?php
}

/** Where a member stands: days, free washes, visits, and what to do next. */
function c1904_mb_dashboard( $uid, array $s ) {
	global $wpdb;
	$u      = get_userdata( $uid );
	$all    = $s['left'] > 30 ? 90 : 30;
	$part   = max( 0.02, min( 1, $s['left'] / $all ) );
	$visits = $wpdb->get_results( $wpdb->prepare( 'SELECT visit_date, created_at, out_at, moved_at FROM ' . c1904_table( 'member_visits' ) . ' WHERE customer_id = %d ORDER BY visit_date DESC LIMIT 6', $uid ) ); // phpcs:ignore
	$day    = $visits && c1904_today() === $visits[0]->visit_date ? $visits[0] : null;
	$here   = $day && ! $day->out_at;
	$soon   = $s['left'] <= 5;
	?>
	<div class="mb-two">
		<section class="mb-card">
			<div class="mb-card__top"><span>1904 Member</span><img src="<?php echo esc_url( C1904_URL . 'assets/icon-cafe-192.png' ); ?>" alt="" width="38" height="38"></div>
			<div class="mb-card__mid">
				<div class="mb-ring" role="img" aria-label="<?php echo esc_attr( c1904_mb_left_words( $s['left'] ) ); ?>">
					<svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="52"/><circle class="mb-ring__on" cx="60" cy="60" r="52" pathLength="100" style="--p:<?php echo esc_attr( round( $part * 100, 1 ) ); ?>"/></svg>
					<b><?php echo (int) $s['left']; ?></b><small><?php echo 1 === $s['left'] ? 'day left' : 'days left'; ?></small>
				</div>
				<dl>
					<div><dt>Your 1904 ID</dt><dd class="mb-card__id"><?php echo esc_html( c1904_mb_code( $uid ) ); ?></dd></div>
					<div><dt>Runs to the end of</dt><dd><?php echo esc_html( c1904_mb_date( $s['end'], 'j F Y' ) ); ?></dd></div>
				</dl>
			</div>
			<p class="mb-card__name"><?php echo esc_html( $u->display_name ); ?></p>
		</section>

		<div class="mb-side">
			<a class="mb-scan<?php echo $here ? ' is-in' : ''; ?>" href="<?php echo esc_url( c1904_app_link( 'checkin' ) ); ?>">
				<span class="mb-scan__i"><?php echo c1904_icon( $here ? 'check' : 'scan' ); // phpcs:ignore ?></span>
				<span><b><?php echo $here ? 'You are checked in' : 'Scan to check in'; ?></b><small><?php echo $here ? 'Since ' . esc_html( mysql2date( 'g:i a', $day->moved_at ? $day->moved_at : $day->created_at ) ) . '. Scan again when you leave' : ( $day ? 'You left at ' . esc_html( mysql2date( 'g:i a', $day->out_at ) ) . '. Scan to come back in' : 'Point it at the code on the customer screen' ); ?></small></span>
				<?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?>
			</a>
			<section class="mb-box">
				<header><h3>Free car washes</h3><b><?php echo (int) $s['washes_left']; ?> of <?php echo (int) $s['washes']; ?> left</b></header>
				<div class="mb-pips" aria-hidden="true"><?php for ( $i = 1; $i <= $s['washes']; $i++ ) { echo '<span class="' . ( $i > $s['washes_left'] ? 'is-used' : '' ) . '">' . c1904_icon( 'car' ) . '</span>'; } // phpcs:ignore ?></div>
				<p>
				<?php
				if ( $s['can_wash'] ) {
					echo 'One is ready now. Drive in and give your ID, <b>' . esc_html( c1904_mb_code( $uid ) ) . '</b>.';
				} elseif ( $s['wash_from'] ) {
					echo 'Your next one is ready from <b>' . esc_html( c1904_mb_date( $s['wash_from'], 'l j F' ) ) . '</b>.';
				} else {
					echo 'All used. Renew and you get ' . (int) $s['washes'] . ' more.';
				}
				?>
				</p>
			</section>
			<section class="mb-box mb-month">
				<header><h3>This month</h3><b><?php echo esc_html( c1904_mb_date( $s['month_start'] ) . ' to ' . c1904_mb_date( $s['month_end'] ) ); ?></b></header>
				<div class="mb-nums">
					<span><b><?php echo (int) c1904_mb_days( c1904_today(), $s['month_end'] ); ?></b><small>days left</small></span>
					<span><b><?php echo (int) $s['visits']; ?></b><small><?php echo 1 === $s['visits'] ? 'day you came in' : 'days you came in'; ?></small></span>
					<span><b><?php echo (int) $s['washes_used']; ?></b><small><?php echo 1 === $s['washes_used'] ? 'free wash used' : 'free washes used'; ?></small></span>
				</div>
			</section>
		</div>

		<section class="mb-join<?php echo $soon ? ' is-soon' : ''; ?>">
			<?php if ( $soon ) : ?>
				<h3><?php echo $s['left'] ? 'Your membership ends in ' . (int) $s['left'] . ( 1 === $s['left'] ? ' day' : ' days' ) : 'Today is your last day'; ?></h3>
				<p>Renew now. The new days start when these end, so you lose nothing.</p>
				<?php
				if ( c1904_mb_on() ) {
					c1904_mb_pay_form( $uid, true );
				}
				?>
			<?php elseif ( c1904_mb_on() ) : ?>
				<details><summary><span><b>Add more days</b><small>They start when these end</small></span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></summary><?php c1904_mb_pay_form( $uid, true ); ?></details>
			<?php endif; ?>
		</section>

		<section class="mb-what">
			<h3>Your wallet pays for everything</h3>
			<div class="mb-wallet"><span><small>Balance</small><b><?php echo esc_html( c1904_naira( c1904_wallet_balance( $uid ) ) ); ?></b></span><a class="ui-btn ui-btn--sm ui-btn--ghost" href="<?php echo esc_url( c1904_app_link( 'wallet' ) ); ?>">Top up</a><a class="ui-btn ui-btn--sm" href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>">Order food</a></div>
			<h3>Your benefits</h3>
			<?php c1904_mb_perk_list(); ?>
			<?php if ( $visits ) : ?>
				<h3>Your last visits</h3>
				<ul class="mb-visits"><?php foreach ( $visits as $v ) : ?><li><b><?php echo esc_html( c1904_today() === $v->visit_date ? 'Today' : c1904_mb_date( $v->visit_date, 'l j F' ) ); ?></b><span><?php echo esc_html( mysql2date( 'g:i a', $v->created_at ) . ( $v->out_at ? ' to ' . mysql2date( 'g:i a', $v->out_at ) : '' ) ); ?></span></li><?php endforeach; ?></ul>
			<?php endif; ?>
		</section>
	</div>
	<?php
}

/* ---------- Checking in ---------- */

function c1904_mb_app_checkin() {
	$raw = sanitize_text_field( wp_unslash( $_POST['k'] ?? ( $_GET['k'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$key = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $raw ) );
	$r   = $GLOBALS['c1904_mb_result'] ?? null;
	if ( is_user_logged_in() && null === $r && isset( $_GET['now'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		$r = c1904_mb_checkin( get_current_user_id(), 'APP', 0, 'look' );
	}
	if ( is_array( $r ) && $r['status'] ) {
		c1904_mb_result( $r );
		return;
	}
	$live = $key && c1904_mb_key_ok( $key );
	$err  = is_wp_error( $r ) ? $r->get_error_message() : ( $key && ! $live ? 'That code has timed out. Ask the cashier to show it again, then scan.' : '' );
	?>
	<section class="mb-in">
		<?php if ( $live && ! is_user_logged_in() ) : ?>
			<span class="mb-in__i"><?php echo c1904_icon( 'idcard' ); // phpcs:ignore ?></span>
			<h2>Welcome in</h2>
			<p>Type your 1904 ID to check in or out.</p>
			<form method="post" action="<?php echo esc_url( c1904_app_link( 'checkin', array( 'k' => $key ) ) ); ?>" class="mb-idform" data-busy data-mb-idform>
				<?php echo c1904_nonce( 'member_id' ); // phpcs:ignore ?>
				<input type="hidden" name="k" value="<?php echo esc_attr( $key ); ?>">
				<label><span class="screen-reader-text">Your 1904 ID</span><input name="id" required maxlength="7" autocomplete="off" autocapitalize="characters" autocorrect="off" spellcheck="false" enterkeyhint="go" placeholder="BE 45" data-mb-id value="<?php echo esc_attr( strtoupper( sanitize_text_field( wp_unslash( $_POST['id'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification ?>" <?php echo $err ? 'aria-invalid="true" aria-describedby="mb-err"' : ''; ?>></label>
				<?php if ( $err ) : ?><p class="mb-err" id="mb-err" role="alert"><?php echo esc_html( $err ); ?></p><?php endif; ?>
				<button class="ui-btn ui-btn--block">Continue</button>
			</form>
			<p class="ui-fine">Your ID is in your welcome email and on your receipts. <a href="<?php echo esc_url( add_query_arg( 'redirect', rawurlencode( c1904_app_link( 'checkin', array( 'k' => $key ) ) ), home_url( '/login/' ) ) ); ?>">Log in</a> once on this phone and you will never need to type it.</p>
		<?php else : ?>
			<span class="mb-in__i"><?php echo c1904_icon( 'scan' ); // phpcs:ignore ?></span>
			<h2>Scan to check in or out</h2>
			<p><?php echo $err ? esc_html( $err ) : 'Ask the cashier to show the member code, then point your camera at the customer screen. Scan once when you arrive and once when you leave.'; ?></p>
			<div class="mb-cam" data-mb-cam hidden><video playsinline muted></video><i aria-hidden="true"></i><button type="button" class="ui-iconbtn" data-mb-stop aria-label="Close the camera"><?php echo c1904_icon( 'close' ); // phpcs:ignore ?></button></div>
			<p class="mb-err" role="alert" data-mb-camerr hidden></p>
			<button type="button" class="ui-btn ui-btn--block" data-mb-scan><?php echo c1904_icon( 'camera' ); // phpcs:ignore ?>Open the camera</button>
			<p class="ui-fine">No camera? Give the cashier your 1904 ID<?php echo is_user_logged_in() ? ', <b>' . esc_html( c1904_mb_code( get_current_user_id() ) ) . '</b>,' : ''; ?> and they will do it for you.</p>
		<?php endif; ?>
	</section>
	<?php
}

/** After a scan: in or out, with what is left, or what to do when there is no running membership. */
function c1904_mb_result( array $r ) {
	$s   = $r['state'];
	$own = is_user_logged_in() && get_current_user_id() === $r['uid'];
	if ( in_array( $r['status'], array( 'in', 'back', 'out' ), true ) ) :
		$left = 'out' === $r['status'];
		$at   = mysql2date( 'g:i a', $r['at'] );
		?>
		<section class="mb-in is-yes<?php echo $left ? ' is-out' : ''; ?>" data-mb-ok="<?php echo esc_attr( $r['code'] ); ?>">
			<svg class="mb-tick" viewBox="0 0 96 96" aria-hidden="true"><circle cx="48" cy="48" r="44"/><path d="m29 49.5 13 13 25-27"/></svg>
			<h2><?php echo esc_html( array( 'in' => 'You are in, ', 'back' => 'Welcome back, ', 'out' => 'See you soon, ' )[ $r['status'] ] . $r['first'] ); ?></h2>
			<p><?php echo esc_html( $left ? 'Checked out at ' . $at . '.' : 'Checked in at ' . $at . '. Pick any free spot, and scan again when you leave.' ); ?></p>
			<div class="mb-nums">
				<span><b><?php echo (int) $s['left']; ?></b><small><?php echo 1 === $s['left'] ? 'day left' : 'days left'; ?></small></span>
				<span><b><?php echo (int) $s['washes_left']; ?></b><small><?php echo 1 === $s['washes_left'] ? 'free wash left' : 'free washes left'; ?></small></span>
			</div>
			<?php if ( $s['left'] <= 5 ) : ?>
				<p class="mb-warn">Your membership ends <?php echo esc_html( $s['left'] ? 'on ' . c1904_mb_date( $s['end'], 'l j F' ) : 'today' ); ?>. <a href="<?php echo esc_url( c1904_app_link( 'member' ) ); ?>">Renew now</a></p>
			<?php endif; ?>
			<?php if ( ! $left ) : ?>
				<a class="ui-btn ui-btn--block" href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>"><?php echo c1904_icon( 'cup' ); // phpcs:ignore ?>Order something</a>
			<?php elseif ( $own && strtotime( c1904_now() ) - strtotime( $r['at'] ) < C1904_MB_KEY ) : ?>
				<form method="post" action="<?php echo esc_url( c1904_app_link( 'checkin' ) ); ?>" class="mb-stay" data-busy><?php echo c1904_nonce( 'member_stay' ); // phpcs:ignore ?><button class="ui-btn ui-btn--block">I am still here</button></form>
			<?php endif; ?>
			<?php if ( $own ) : ?>
				<a class="ui-btn ui-btn--ghost ui-btn--block" href="<?php echo esc_url( c1904_app_link( 'member' ) ); ?>">My membership</a>
			<?php endif; ?>
		</section>
		<?php
		return;
	endif;
	?>
	<section class="mb-in">
		<span class="mb-in__i"><?php echo c1904_icon( 'idcard' ); // phpcs:ignore ?></span>
		<h2><?php echo $s['ever'] ? 'Time to renew, ' : 'Almost there, '; ?><?php echo esc_html( $r['first'] ); ?></h2>
		<p><?php echo $s['ever'] ? 'Your membership ended on ' . esc_html( c1904_mb_date( $s['last_end'], 'j F Y' ) ) . '.' : 'You have a 1904 account, but no membership yet.'; ?></p>
		<a class="ui-btn ui-btn--block" href="<?php echo esc_url( c1904_app_link( 'member' ) ); ?>"><?php echo $s['ever'] ? 'Renew' : 'Become a member'; ?> · <?php echo esc_html( c1904_naira( c1904_mb_price() ) ); ?></a>
		<p class="ui-fine">The cashier can also do it for you at the counter.</p>
	</section>
	<?php
}

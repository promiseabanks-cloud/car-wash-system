<?php
/**
 * 1904 membership for staff: one tap to show the check-in code, who is in today, and selling or renewing.
 *
 * - "Member QR" button at the top of every cafe screen (templates/cafe-shell.php). One tap puts the code on the customer
 *   screen for two minutes. It never shows on the cashier's own screen: with no customer screen on, the button helps the
 *   cashier open one, and the code appears there as soon as it is on.
 *   While it shows, everyone who checks in or out pops up on the counter with their days and free washes left.
 * - Members screen (?tab=cafe_members): today's check-ins, check in by ID, sell or renew, the full list, settings (CEO).
 * - Wash log: a member's free wash (c1904_mb_log_box, used by staff-screens.php).
 * - Customer screen: adds the "member" state to the screen's own feed (templates/cafe-display.php shows it).
 *
 * Rules and money: membership.php. Look: assets/membership-staff.css and .js. Prefix: c1904_mb_.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

function c1904_mb_counter_ok() {
	return c1904_is_staff_site() && current_user_can( 'c1904_staff' ) && c1904_in_unit( 'cafe' );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! c1904_is_staff() ) {
			return;
		}
		$s = c1904_shell();
		if ( empty( $s['cafe'] ) && 'log' !== $s['screen'] ) {
			return;
		}
		wp_enqueue_style( 'c1904-member-staff', C1904_URL . 'assets/membership-staff.css', array( 'c1904-app' ), c1904_asset_ver( 'assets/membership-staff.css' ) );
		wp_enqueue_script( 'c1904-member-staff', C1904_URL . 'assets/membership-staff.js', array( 'c1904-app' ), c1904_asset_ver( 'assets/membership-staff.js' ), true );
		wp_localize_script( 'c1904-member-staff', 'C1904MB', array( 'display' => home_url( '/?cafe_display=1' ), 'members' => c1904_staff_link( 'cafe_members' ), 'wash' => c1904_mb_set( 'wash' ), 'vehicles' => array_values( (array) c1904_mb_set( 'vehicles' ) ) ) );
	},
	103
);

/** The one-tap button, in the header of every cafe screen. */
function c1904_mb_top_button() {
	if ( c1904_mb_counter_ok() ) {
		echo '<button type="button" class="mq-btn" data-member-qr aria-pressed="false">' . c1904_icon( 'scan' ) . '<span>Member QR</span></button>'; // phpcs:ignore
	}
}

/* ---------- Talking to the counter and the customer screen ---------- */

/** Customer screens that are linked and switched on right now: code => name, the freshest first. Each screen asks for news every 2 seconds. */
function c1904_mb_screens_on() {
	$on = array();
	foreach ( (array) get_site_transient( 'c1904_mb_screens' ) as $code => $at ) {
		$v = time() - (int) $at < 40 ? c1904_cafe_screen_get( (string) $code ) : null;
		if ( $v && ! empty( $v['paired'] ) ) {
			$on[ $code ] = (int) $at;
		}
	}
	arsort( $on );
	foreach ( $on as $code => $at ) {
		$meta        = get_site_transient( 'cxds_meta_' . $code ); // The name a manager gave it (screen.php).
		$on[ $code ] = ! empty( $meta['name'] ) ? $meta['name'] : 'Screen ' . $code;
	}
	return $on;
}

/** Notes that a linked screen is on. */
function c1904_mb_screen_note( $code ) {
	$all = array_filter( (array) get_site_transient( 'c1904_mb_screens' ), fn( $at ) => time() - (int) $at < 300 );
	if ( time() - (int) ( $all[ $code ] ?? 0 ) >= 8 ) {
		$all[ $code ] = time();
		set_site_transient( 'c1904_mb_screens', $all, HOUR_IN_SECONDS );
	}
}

/**
 * Where the member code goes. Always a customer screen, never the cashier's own: the one this counter is linked to, or
 * the only one that is on. '' when none is on, or when there are several and the counter has not picked one.
 */
function c1904_mb_screen_for( array $wanted, $only = false ) {
	$on = c1904_mb_screens_on();
	foreach ( $wanted as $code ) {
		$code = c1904_cafe_clean_code( $code );
		if ( isset( $on[ $code ] ) ) {
			return array( $code, $on ); // The counter's own choice.
		}
	}
	return array( ! $only && 1 === count( $on ) ? (string) array_key_first( $on ) : '', $only ? array() : $on );
}

add_action(
	'rest_api_init',
	function () {
		$do = function ( WP_REST_Request $r ) {
			nocache_headers();
			switch ( $r['op'] ) {
				case 'show':
					if ( $r['desk'] ) { // The 1904 Desktop app draws its own customer screen on the second display, so it gets the code itself.
						$desk = strtoupper( (string) $r['desk'] );
						if ( ! c1904_cafe_code_ok( $desk ) || c1904_cafe_screen_get( $desk ) ) {
							return new WP_Error( 'c1904_mb_desk', 'Please try again.', array( 'status' => 409 ) );
						}
						$v = c1904_mb_show( $desk );
						return array( 'screen' => $desk, 'name' => 'Second display', 'left' => $v['until'] - time(), 'seen' => array_column( $v['in'], 'n' ), 'qr' => c1904_mb_qr_path( c1904_mb_key_url( $v['key'] ) ) );
					}
					list( $screen, $on ) = c1904_mb_screen_for( array( (string) $r['screen'], (string) $r['code'] ), ! empty( $r['only'] ) );
					if ( '' === $screen ) {
						return array( 'screen' => '', 'on' => array_map( fn( $c, $n ) => array( 'code' => (string) $c, 'name' => $n ), array_keys( $on ), $on ) );
					}
					$v = c1904_mb_show( $screen );
					return array( 'screen' => $screen, 'name' => $on[ $screen ] ?? 'Screen ' . $screen, 'left' => $v['until'] - time(), 'seen' => array_column( $v['in'], 'n' ) );
				case 'hide':
				case 'feed':
					$screen = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $r['screen'] ) );
					if ( ! c1904_cafe_code_ok( $screen ) ) {
						return new WP_Error( 'c1904_mb', 'Unknown screen.', array( 'status' => 400 ) );
					}
					if ( 'hide' === $r['op'] ) {
						c1904_mb_hide( $screen );
						return array( 'left' => 0 );
					}
					$v = get_site_transient( 'c1904_mb_s_' . $screen );
					return is_array( $v ) ? array( 'left' => max( 0, $v['until'] - time() ), 'in' => $v['in'] ) : array( 'left' => 0, 'in' => array() );
				default:
					$uid = c1904_mb_user_from_id( (string) $r['id'] );
					if ( ! $uid ) {
						return new WP_Error( 'c1904_mb', 'No one has that ID. It is two letters and two or three numbers, like BE 45.', array( 'status' => 404 ) );
					}
					$c = c1904_mb_checkin( $uid, 'STAFF', get_current_user_id() );
					$s = $c['state'];
					return array( 'uid' => $uid, 'status' => $c['status'], 'repeat' => $c['repeat'], 'first' => $c['first'], 'code' => $c['code'], 'words' => $s['active'] ? c1904_mb_left_words( $s['left'] ) : ( $s['ever'] ? 'Ended ' . c1904_mb_date( $s['last_end'] ) : 'Not a member yet' ), 'washes' => $s['washes_left'] );
			}
		};
		register_rest_route(
			'c1904/v1',
			'/member/(?P<op>show|hide|feed|checkin)',
			array( 'methods' => 'POST', 'permission_callback' => 'c1904_mb_counter_ok', 'callback' => $do )
		);
	}
);

/** The customer screen asks for news every few seconds: add the code and the last "welcome" to the answer. Runs after every other change to it. */
add_filter(
	'rest_post_dispatch',
	function ( $res, $server, $r ) {
		if ( '/c1904/v1/cafe-screen/state' !== $r->get_route() || ! $r['display'] || 200 !== $res->get_status() ) {
			return $res;
		}
		$a = $res->get_data();
		if ( empty( $a['paired'] ) ) {
			return $res;
		}
		$code = c1904_cafe_clean_code( (string) $r['code'] );
		c1904_mb_screen_note( $code );
		$m    = get_site_transient( 'c1904_mb_s_' . $code );
		if ( ! is_array( $m ) ) {
			return $res;
		}
		$v    = c1904_cafe_screen_get( $code );
		$last = $m['in'] ? end( $m['in'] ) : null;
		$hi   = $last && time() - $last['t'] < 9;
		$sale = in_array( $a['state'] ?? '', array( 'order', 'thanks' ), true ) && (int) ( $v['at'] ?? 0 ) > (int) $m['at']; // An order started after the tap comes first.
		if ( $sale || ( ! $hi && $m['until'] <= time() ) ) {
			return $res;
		}
		$a['state']  = 'member';
		$a['member'] = array(
			'qr' => c1904_mb_qr_path( c1904_mb_key_url( $m['key'] ) ),
			'hi' => $hi ? array( 'n' => $last['n'], 'status' => $last['status'], 'first' => $last['first'], 'words' => $last['words'], 'washes' => (int) $last['washes'] ) : null,
		);
		$res->set_data( $a );
		return $res;
	},
	95,
	3
);

/* ---------- Staff actions ---------- */

add_action(
	'init',
	function () {
		$action = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? sanitize_key( $_POST['c1904_staff_action'] ?? '' ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $action, array( 'member_sell', 'member_settings' ), true ) || ! c1904_mb_counter_ok() ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904s_' . $action ) ) {
			return; // staff.php has already asked them to try again.
		}
		$post = wp_unslash( $_POST );
		$back = c1904_staff_link( 'cafe_members' );
		if ( 'member_sell' === $action ) {
			$uid = (int) ( $post['customer_id'] ?? 0 );
			if ( ! $uid || ! get_user_meta( $uid, 'c1904_customer', true ) ) {
				c1904_redirect_with( $back, 'Pick the customer first.', true );
			}
			$r = c1904_mb_buy( $uid, (int) ( $post['months'] ?? 0 ), sanitize_key( $post['payment_method'] ?? '' ) ? strtoupper( sanitize_key( $post['payment_method'] ) ) : '', get_current_user_id(), sanitize_text_field( $post['key'] ?? '' ) );
			$to = c1904_staff_link( 'cafe_members', array( 'c' => $uid ) );
			if ( is_wp_error( $r ) ) {
				c1904_redirect_with( $to, $r->get_error_message(), true );
			}
			update_user_meta( $uid, 'c1904_services', 'both' );
			c1904_redirect_with( $to, get_userdata( $uid )->display_name . ( $r['renewed'] ? ' is renewed to ' : ' is a member until ' ) . c1904_mb_date( $r['end'], 'j F Y' ) . '.' );
		}
		if ( ! current_user_can( 'c1904_ceo' ) && ! current_user_can( 'manage_network_options' ) ) {
			c1904_redirect_with( $back, 'Only the CEO can change these.', true );
		}
		$price = (int) preg_replace( '/[^0-9]/', '', (string) ( $post['price'] ?? '' ) );
		if ( $price < 100 ) {
			c1904_redirect_with( $back, 'Enter the monthly price in naira.', true );
		}
		$veh = array_values( array_intersect( c1904_vehicle_types(), array_map( 'sanitize_text_field', (array) ( $post['vehicles'] ?? array() ) ) ) );
		$new = array(
			'on'       => empty( $post['on'] ) ? 0 : 1,
			'price'    => $price,
			'washes'   => max( 0, min( 12, (int) ( $post['washes'] ?? 4 ) ) ),
			'gap'      => max( 0, min( 30, (int) ( $post['gap'] ?? 7 ) ) ),
			'low'      => max( 0, (int) preg_replace( '/[^0-9]/', '', (string) ( $post['low'] ?? '' ) ) ),
			'vehicles' => $veh ? $veh : (array) c1904_mb_set( 'vehicles' ),
		);
		update_site_option( 'c1904_member', array_merge( (array) get_site_option( 'c1904_member', array() ), $new ) );
		c1904_redirect_with( $back, 'Membership settings saved.' );
	},
	12
);

/* ---------- The Members screen ---------- */

/** Everyone who has or had a membership: customer_id => last day, newest end first. */
function c1904_mb_everyone() {
	global $wpdb;
	$out = array();
	foreach ( (array) $wpdb->get_results( 'SELECT customer_id, MAX(end_date) AS last_day FROM ' . c1904_table( 'members' ) . " WHERE status = 'OK' GROUP BY customer_id ORDER BY last_day" ) as $r ) { // phpcs:ignore
		$out[ (int) $r->customer_id ] = $r->last_day;
	}
	return $out;
}

function c1904_staff_screen_cafe_members() {
	global $wpdb;
	$today  = c1904_today();
	$all    = c1904_mb_everyone();
	$active = array_filter( $all, fn( $d ) => $d >= $today );
	$soon   = array_filter( $active, fn( $d ) => $d <= c1904_mb_plus( $today, 7 ) );
	$visits = c1904_mb_visits( $today );
	$one    = (int) ( $_GET['c'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$show   = sanitize_key( $_GET['show'] ?? 'active' ); // phpcs:ignore WordPress.Security.NonceVerification

	$here = count( array_filter( $visits, fn( $v ) => ! $v->out_at ) );
	echo '<div class="ui-stats is-tiles"><div class="ui-stat ui-stat--hero"><span>Here now</span><b data-mq-here>' . (int) $here . '</b><small><i data-mq-today>' . count( $visits ) . '</i> came in today</small></div>';
	echo '<div class="ui-stat"><span>Active members</span><b>' . count( $active ) . '</b></div>';
	echo '<div class="ui-stat"><span>Ending in 7 days</span><b>' . count( $soon ) . '</b></div>';
	if ( current_user_can( 'c1904_manage' ) ) {
		$sum = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(amount),0) FROM ' . c1904_table( 'members' ) . " WHERE status = 'OK'" . c1904_test_not_sql() . " AND created_at >= %s", substr( $today, 0, 7 ) . '-01 00:00:00' ) ); // phpcs:ignore
		echo '<div class="ui-stat"><span>Sold this month</span><b data-count="' . (int) $sum . '">' . esc_html( c1904_naira( $sum ) ) . '</b></div>';
	}
	echo '</div>';
	?>
	<div class="mq-grid">
		<div class="mq-col">
			<section class="ui-card mq-check">
				<button type="button" class="ui-btn ui-btn--block mq-big" data-member-qr aria-pressed="false"><?php echo c1904_icon( 'scan' ); // phpcs:ignore ?><span>Show member QR</span></button>
				<form class="mq-id" data-mq-id>
					<label class="ui-field"><span>Or type their 1904 ID</span><input type="text" name="id" required maxlength="7" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="BE 45"></label>
					<button class="ui-btn ui-btn--ghost">Check in or out</button>
				</form>
			</section>
			<section class="ui-sec">
				<div class="ui-sec__head"><h3>In today</h3></div>
				<div class="ui-list" data-mq-list>
					<?php
					if ( ! $visits ) {
						echo c1904_empty( 'idcard', 'No one has checked in yet', 'Members show up here as they scan in and out.' ); // phpcs:ignore
					}
					foreach ( $visits as $v ) {
						$s = c1904_mb_state( (int) $v->customer_id );
						echo '<a class="ui-item' . ( $v->out_at ? ' mq-gone' : '' ) . '" data-mq-row="' . (int) $v->customer_id . '" href="' . esc_url( c1904_staff_link( 'cafe_members', array( 'c' => $v->customer_id ) ) ) . '">' . c1904_avatar( (int) $v->customer_id ) . '<span class="ui-item__body"><b>' . esc_html( $v->display_name ) . '</b><small>' . esc_html( c1904_mb_code( $v->customer_id ) . ' · ' . ( $s['active'] ? c1904_mb_left_words( $s['left'] ) : 'Ended' ) ) . '</small></span><span class="ui-item__end"><b>' . esc_html( mysql2date( 'g:i a', $v->created_at ) ) . '</b><small>' . esc_html( $v->out_at ? 'Left ' . mysql2date( 'g:i a', $v->out_at ) : 'Here now' ) . '</small></span></a>'; // phpcs:ignore
					}
					?>
				</div>
			</section>
		</div>
		<div class="mq-col">
			<?php c1904_mb_sell_card( $one ); ?>
			<section class="ui-sec">
				<div class="ui-sec__head"><h3>All members</h3></div>
				<div class="ui-hscroll ui-ranges">
					<?php
					foreach ( array( 'active' => 'Active ' . count( $active ), 'soon' => 'Ending soon ' . count( $soon ), 'ended' => 'Ended ' . ( count( $all ) - count( $active ) ) ) as $k => $l ) {
						echo '<a class="ui-chip ' . ( $k === $show ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'cafe_members', array( 'show' => $k ) ) ) . '">' . esc_html( $l ) . '</a>';
					}
					?>
				</div>
				<div class="ui-list">
					<?php
					$rows = 'soon' === $show ? $soon : ( 'ended' === $show ? array_reverse( array_diff_key( $all, $active ), true ) : $active );
					if ( ! $rows ) {
						echo c1904_empty( 'users', 'soon' === $show ? 'No one is about to run out' : ( 'ended' === $show ? 'No one has lapsed' : 'No members yet' ), 'active' === $show ? 'Sell the first one above, or send people to 1904solutions.com/membership.' : '' ); // phpcs:ignore
					}
					foreach ( array_slice( $rows, 0, 200, true ) as $uid => $end ) {
						$u = get_userdata( $uid );
						if ( ! $u ) {
							continue;
						}
						$left = c1904_mb_days( $today, $end );
						$tag  = $left < 0 ? 'Ended ' . c1904_mb_date( $end, 'j M Y' ) : c1904_mb_left_words( $left );
						echo '<a class="ui-item" href="' . esc_url( c1904_staff_link( 'cafe_members', array( 'c' => $uid, 'show' => $show ) ) ) . '">' . c1904_avatar( $uid ) . '<span class="ui-item__body"><b>' . esc_html( $u->display_name ) . '</b><small>' . esc_html( c1904_mb_code( $uid ) . ' · ' . (string) get_user_meta( $uid, 'c1904_phone', true ) ) . '</small></span><span class="ui-item__end"><b class="mq-left' . ( $left <= 7 ? ' is-low' : '' ) . '">' . esc_html( $tag ) . '</b></span></a>'; // phpcs:ignore
					}
					?>
				</div>
			</section>
			<?php
			if ( current_user_can( 'c1904_ceo' ) || current_user_can( 'manage_network_options' ) ) {
				c1904_mb_settings_card();
			}
			?>
		</div>
	</div>
	<?php
}

/** Look someone up, see where their membership stands, and sell or renew it. */
function c1904_mb_sell_card( $uid ) {
	$c = $uid ? c1904_customer_summary( $uid ) : null;
	$s = $c ? c1904_mb_state( $uid ) : null;
	?>
	<section class="ui-card ui-form mq-sell" id="sell">
		<h3><?php echo $c ? esc_html( $c['name'] ) : 'Sell or renew'; ?></h3>
		<?php if ( ! $c ) : ?>
			<label class="ui-search"><?php echo c1904_icon( 'search' ); // phpcs:ignore ?><input type="search" placeholder="Name, phone or 1904 ID" aria-label="Find the customer" data-suggest="customer" data-suggest-empty="No customer matches yet." data-mq-find></label>
			<p class="ui-fine">New here? They create their 1904 account on their phone at <b><?php echo esc_html( wp_parse_url( c1904_app_url( '/' ), PHP_URL_HOST ) ); ?></b>, then you will find them here.</p>
		<?php else : ?>
			<div class="mq-who"><?php echo c1904_avatar( $uid ); // phpcs:ignore ?><span><b><?php echo esc_html( $c['code'] ); ?></b><small><?php echo esc_html( implode( ' · ', array_filter( array( $c['phone'], 'Wallet ' . c1904_naira( $c['balance'] ) ) ) ) ); ?></small></span><a class="ui-iconbtn" href="<?php echo esc_url( c1904_staff_link( 'cafe_members' ) ); ?>" aria-label="Pick someone else"><?php echo c1904_icon( 'close' ); // phpcs:ignore ?></a></div>
			<?php if ( $s['active'] ) : ?>
				<div class="mq-facts"><span><b><?php echo (int) $s['left']; ?></b><small><?php echo 1 === $s['left'] ? 'day left' : 'days left'; ?></small></span><span><b><?php echo (int) $s['washes_left']; ?></b><small>free <?php echo 1 === $s['washes_left'] ? 'wash' : 'washes'; ?> left</small></span><span><b><?php echo (int) $s['visits']; ?></b><small><?php echo 1 === $s['visits'] ? 'visit' : 'visits'; ?> this month</small></span></div>
				<p class="ui-fine">Runs to the end of <?php echo esc_html( c1904_mb_date( $s['end'], 'l j F Y' ) ); ?>.</p>
				<?php $v = c1904_mb_today_visit( $uid ); ?>
				<button type="button" class="ui-btn ui-btn--ghost ui-btn--block" data-mq-in="<?php echo esc_attr( $c['code'] ); ?>"><?php echo c1904_icon( 'check' ); // phpcs:ignore ?><span><?php echo $v && ! $v->out_at ? 'Check out' : 'Check in'; ?></span></button>
			<?php elseif ( $s['ever'] ) : ?>
				<p class="mq-ended">Ended on <?php echo esc_html( c1904_mb_date( $s['last_end'], 'j F Y' ) ); ?></p>
			<?php else : ?>
				<p class="ui-fine">Not a member yet.</p>
			<?php endif; ?>
			<?php if ( c1904_mb_on() ) : ?>
			<details class="mq-buy" <?php echo $s['active'] && $s['left'] > 7 ? '' : 'open'; ?>>
				<summary><?php echo $s['active'] ? 'Add more days' : ( $s['ever'] ? 'Renew' : 'Start a membership' ); ?><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></summary>
				<form method="post" class="ui-form" data-busy data-confirm="Sell {months} of membership, paid by {payment_method}?" data-confirm-title="<?php echo esc_attr( $c['name'] ); ?>" data-confirm-ok="Yes, save it">
					<?php echo c1904_s_nonce( 'member_sell' ); // phpcs:ignore ?>
					<input type="hidden" name="customer_id" value="<?php echo (int) $uid; ?>">
					<input type="hidden" name="key" value="<?php echo esc_attr( wp_generate_password( 24, false ) ); ?>">
					<div class="mq-terms" role="radiogroup" aria-label="How long">
						<?php foreach ( c1904_mb_terms() as $m => $l ) : ?>
							<label><input type="radio" name="months" value="<?php echo (int) $m; ?>" <?php checked( 1, $m ); ?>><span><?php echo esc_html( $l ); ?></span><b><?php echo esc_html( c1904_naira( c1904_mb_price( $m ) ) ); ?></b></label>
						<?php endforeach; ?>
					</div>
					<div class="ui-pay" role="radiogroup" aria-label="Payment">
						<?php
						$enough = $c['balance'] >= c1904_mb_price();
						foreach ( array( 'WALLET' => array( 'Wallet', 'user' ), 'CASH' => array( 'Cash', 'wallet' ), 'POS' => array( 'POS', 'tag' ), 'TRANSFER' => array( 'Transfer', 'phone' ) ) as $k => $p ) :
							?>
							<label class="ui-paybtn"><input type="radio" name="payment_method" value="<?php echo esc_attr( $k ); ?>" required <?php echo 'WALLET' === $k ? ( $enough ? 'checked' : 'disabled' ) : ''; ?>><span><?php echo c1904_icon( $p[1] ); // phpcs:ignore ?><?php echo esc_html( $p[0] ); ?></span></label>
						<?php endforeach; ?>
					</div>
					<button class="ui-btn ui-btn--block"><?php echo $s['ever'] ? 'Renew membership' : 'Start membership'; ?></button>
				</form>
			</details>
			<?php endif; ?>
		<?php endif; ?>
	</section>
	<?php
}

function c1904_mb_settings_card() {
	$v = c1904_mb_set();
	?>
	<section class="ui-sec"><details class="ui-card mq-buy mq-set">
		<summary>Price and rules<?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></summary>
		<form method="post" class="ui-form" data-busy>
			<?php echo c1904_s_nonce( 'member_settings' ); // phpcs:ignore ?>
			<label class="ui-check"><input type="checkbox" name="on" value="1" <?php checked( $v['on'] ); ?>><span>People can join and renew</span></label>
			<div class="ui-row2">
				<label class="ui-field"><span>Price for 1 month (₦)</span><input type="number" name="price" min="100" step="100" required inputmode="numeric" value="<?php echo (int) $v['price']; ?>"></label>
				<label class="ui-field"><span>Free washes each month</span><input type="number" name="washes" min="0" max="12" required inputmode="numeric" value="<?php echo (int) $v['washes']; ?>"></label>
			</div>
			<div class="ui-row2">
				<label class="ui-field"><span>Days between free washes</span><input type="number" name="gap" min="0" max="30" required inputmode="numeric" value="<?php echo (int) $v['gap']; ?>"></label>
				<label class="ui-field"><span>Warn when a wallet is under (₦)</span><input type="number" name="low" min="0" step="100" required inputmode="numeric" value="<?php echo (int) $v['low']; ?>"></label>
			</div>
			<fieldset class="mq-veh"><legend>The free <?php echo esc_html( strtolower( $v['wash'] ) ); ?> covers</legend>
				<?php foreach ( c1904_vehicle_types() as $t ) : ?>
					<label class="ui-check"><input type="checkbox" name="vehicles[]" value="<?php echo esc_attr( $t ); ?>" <?php checked( in_array( $t, (array) $v['vehicles'], true ) ); ?>><span><?php echo esc_html( $t ); ?></span></label>
				<?php endforeach; ?>
			</fieldset>
			<p class="ui-fine">3 months costs 3 times the monthly price. A change applies to new sales. The website and app show the new price straight away.</p>
			<button class="ui-btn ui-btn--block">Save</button>
		</form>
	</details></section>
	<?php
}

/* ---------- The wash log ---------- */

/** Shown on the wash form once a member is picked: use a free wash, or when the next one is ready. */
function c1904_mb_log_box( $edit, $posted ) {
	$used = $edit ? c1904_mb_wash_value( (int) $edit->id ) : null;
	$on   = $posted ? ! empty( $posted['member_wash'] ) : null !== $used;
	?>
	<div class="mq-free" data-mq-free data-auto="<?php echo $edit || $posted ? 0 : 1; ?>" data-used="<?php echo null !== $used ? 1 : 0; ?>" hidden>
		<label class="mq-free__row"><input type="checkbox" name="member_wash" value="1" <?php checked( $on ); ?>><span class="mq-free__i"><?php echo c1904_icon( 'idcard' ); // phpcs:ignore ?></span><span class="mq-free__t"><b data-mq-t></b><small data-mq-s></small></span><span class="mq-free__sw" aria-hidden="true"></span></label>
	</div>
	<label hidden data-mq-paid><input type="radio" name="payment_method" value="MEMBER" <?php checked( $edit && 'MEMBER' === $edit->payment_method ); ?>></label>
	<?php
}

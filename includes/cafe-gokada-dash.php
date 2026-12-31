<?php
/**
 * 1904 Cafe: Gokada delivery dashboard (super admin).
 * Lives at ?tab=cafe_pay&view=gokada so the app shell needs no new screen.
 * Sections: Overview, Rides (Gokada's own order list), Ride detail, Test lab, Webhooks, Settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** One-time results (price checks, category lists) carried across the redirect, per user. */
function c1904_gk_flash_put( array $data ) {
	set_transient( 'c1904_gk_res_' . get_current_user_id(), $data, 10 * MINUTE_IN_SECONDS );
}

function c1904_gk_flash_take() {
	$k = 'c1904_gk_res_' . get_current_user_id();
	$d = get_transient( $k );
	delete_transient( $k );
	return is_array( $d ) ? $d : array();
}

/** Wallet balance, cached for a minute so the dashboard stays quick. */
function c1904_gk_wallet( $fresh = false ) {
	$k = 'c1904_gk_wallet';
	$w = $fresh ? false : get_site_transient( $k );
	if ( false === $w ) {
		$j = c1904_gk_request( 'POST', '/account/wallets' );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$w = array( 'balance' => 0.0, 'hold' => 0.0, 'n' => 0, 'at' => c1904_now() );
		foreach ( (array) ( $j['data'] ?? array() ) as $x ) {
			$w['balance'] += (float) ( $x['balance'] ?? 0 );
			$w['hold']    += (float) ( $x['on_hold_amount'] ?? 0 );
			++$w['n'];
		}
		set_site_transient( $k, $w, MINUTE_IN_SECONDS );
	}
	return $w;
}

/** What needs doing before customers can pick Gokada. Each: ok, label, fix hint, section. */
function c1904_gk_checklist() {
	$p = c1904_gk_pickup();
	return array(
		array( '' !== c1904_gk_key(), 'API key saved', 'Paste it in Settings.', 'settings' ),
		array( c1904_gk_category() > 0, 'Food category chosen', 'Test lab, Check connection, then tap Use on a category.', 'lab' ),
		array( '' !== $p['address'] && '' !== $p['lat'] && '' !== $p['lng'], 'Cafe pickup address and map point', 'Settings: address, latitude, longitude.', 'settings' ),
		array( '' !== c1904_gk_phone( $p['phone'] ), 'Cafe phone riders can call', 'Settings: a Nigerian number.', 'settings' ),
		array( '' !== c1904_gk_webhook_key(), 'Webhook key saved', 'Give Gokada the webhook URL, paste their key in Settings.', 'webhooks' ),
		array( (bool) get_site_option( 'c1904_gk_on', 0 ), 'Gokada switched on', 'Tick Gokada delivery in Settings.', 'settings' ),
		array( function_exists( 'c1904_co_delivery_on' ) && c1904_co_delivery_on(), 'Cafe delivery areas on', 'Orders board: switch delivery on and list your areas.', '' ),
		array( function_exists( 'c1904_co_on' ) && c1904_co_on(), 'Cafe taking online orders', 'Orders board: Start taking orders.', '' ),
	);
}

/** Money and counts from our own orders (Gokada cost vs what customers paid). */
function c1904_gk_stats( $days ) {
	global $wpdb;
	$t    = c1904_table( 'cafe_orders' );
	$from = gmdate( 'Y-m-d 00:00:00', strtotime( c1904_now() ) - ( $days - 1 ) * DAY_IN_SECONDS );
	$r    = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, COALESCE(SUM(gk_cost),0) cost, COALESCE(SUM(delivery_fee),0) fees, SUM(gk_state='successful') done FROM $t WHERE gk_ref<>'' AND created_at >= %s", $from ) ); // phpcs:ignore
	return array( 'n' => (int) $r->n, 'cost' => (int) $r->cost, 'fees' => (int) $r->fees, 'done' => (int) $r->done, 'margin' => (int) $r->fees - (int) $r->cost );
}

function c1904_gk_ago( $mysql ) {
	if ( ! $mysql ) {
		return 'never';
	}
	$s = max( 0, strtotime( c1904_now() ) - strtotime( $mysql ) );
	return $s < 60 ? 'just now' : ( $s < 3600 ? floor( $s / 60 ) . ' min ago' : ( $s < 86400 ? floor( $s / 3600 ) . ' h ago' : mysql2date( 'j M, g:i a', $mysql ) ) );
}

/* ---------- The screen ---------- */

function c1904_gk_dashboard() {
	$sec  = sanitize_key( $_GET['sec'] ?? 'overview' ); // phpcs:ignore
	$tabs = array( 'overview' => 'Overview', 'rides' => 'Rides', 'lab' => 'Test lab', 'webhooks' => 'Webhooks', 'settings' => 'Settings' );
	$cur  = 'order' === $sec ? 'rides' : ( isset( $tabs[ $sec ] ) ? $sec : 'overview' );
	$on   = c1904_gk_on() && (bool) get_site_option( 'c1904_gk_on', 0 );
	?>
	<div class="gk-dash">
		<div class="cx-top"><div><span class="cx-eyebrow">Cafe delivery</span><h2>Gokada</h2></div>
			<span class="gk-mode <?php echo c1904_gk_sandbox() ? 'is-sand' : 'is-live'; ?>"><?php echo c1904_gk_sandbox() ? 'Sandbox' : 'Live'; ?></span>
		</div>
		<nav class="gk-tabs" aria-label="Gokada sections">
			<?php foreach ( $tabs as $k => $label ) : ?>
				<a href="<?php echo esc_url( c1904_gk_dash_link( $k ) ); ?>" class="<?php echo $k === $cur ? 'is-on' : ''; ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php
		$res = c1904_gk_flash_take();
		if ( 'order' === $sec ) {
			c1904_gk_sec_order( sanitize_text_field( wp_unslash( $_GET['ref'] ?? '' ) ) ); // phpcs:ignore
		} elseif ( 'rides' === $cur ) {
			c1904_gk_sec_rides();
		} elseif ( 'lab' === $cur ) {
			c1904_gk_sec_lab( $res );
		} elseif ( 'webhooks' === $cur ) {
			c1904_gk_sec_webhooks();
		} elseif ( 'settings' === $cur ) {
			c1904_gk_settings_form();
		} else {
			c1904_gk_sec_overview( $on );
		}
		?>
	</div>
	<?php if ( 'lab' === $cur ) : ?>
		<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
		<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
	<?php endif; ?>
	<script src="<?php echo esc_url( C1904_URL . 'assets/cafe-gokada.js?v=' . C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/cafe-gokada.js' ) ); ?>"></script>
	<?php
}

function c1904_gk_sec_overview( $on ) {
	global $wpdb;
	$list   = c1904_gk_checklist();
	$todo   = count( array_filter( $list, fn( $x ) => ! $x[0] ) );
	$wallet = '' !== c1904_gk_key() ? c1904_gk_wallet() : null;
	$today  = c1904_gk_stats( 1 );
	$week   = c1904_gk_stats( 7 );
	$health = (array) get_site_option( 'c1904_gk_health', array() );
	$last   = $health['last'] ?? null;
	$bad    = $last && ! empty( $health['fail'] ) && $health['fail']['at'] === $last['at'];
	$low    = is_array( $wallet ) && $wallet['balance'] < (int) get_site_option( 'c1904_gk_low', 5000 );
	?>
	<section class="gk-hero <?php echo $on ? 'is-on' : ''; ?>">
		<div class="gk-hero__top">
			<span class="gk-dot"></span>
			<span><b><?php echo $on ? ( $todo ? 'Gokada is on, but customers cannot use it yet' : 'Customers can choose Gokada delivery' ) : 'Gokada is off for customers'; ?></b><small><?php echo $todo ? esc_html( $todo . ' setup step' . ( 1 === $todo ? '' : 's' ) . ' left' ) : 'Everything is set up'; ?><?php echo c1904_gk_sandbox() ? ' · sandbox, no real riders or money' : ''; ?></small></span>
		</div>
		<div class="gk-hero__wallet">
			<small>Gokada wallet</small>
			<?php if ( is_wp_error( $wallet ) ) : ?>
				<b class="gk-hero__err">Could not read it</b><span><?php echo esc_html( $wallet->get_error_message() ); ?></span>
			<?php elseif ( $wallet ) : ?>
				<b data-gk-count="<?php echo (int) $wallet['balance']; ?>"><?php echo esc_html( c1904_naira( (int) $wallet['balance'] ) ); ?></b>
				<span><?php echo $wallet['hold'] > 0 ? esc_html( c1904_naira( (int) $wallet['hold'] ) . ' on hold · ' ) : ''; ?>checked <?php echo esc_html( c1904_gk_ago( $wallet['at'] ) ); ?><?php echo $low ? ' · <b>running low, top up in Gokada</b>' : ''; // phpcs:ignore ?></span>
			<?php else : ?>
				<b>—</b><span>Save your API key to see the balance.</span>
			<?php endif; ?>
		</div>
		<div class="gk-hero__stats">
			<span><b><?php echo (int) $today['n']; ?></b><small>rides today</small></span>
			<span><b><?php echo esc_html( c1904_naira( $week['cost'] ) ); ?></b><small>Gokada cost, 7 days</small></span>
			<span><b><?php echo esc_html( c1904_naira( $week['fees'] ) ); ?></b><small>customers paid, 7 days</small></span>
			<span class="<?php echo $week['margin'] < 0 ? 'is-neg' : ''; ?>"><b><?php echo esc_html( ( $week['margin'] < 0 ? '−' : '' ) . c1904_naira( abs( $week['margin'] ) ) ); ?></b><small>difference</small></span>
		</div>
		<?php if ( $last ) : ?>
			<p class="gk-hero__health <?php echo $bad ? 'is-bad' : ''; ?>"><?php echo $bad ? 'Last call to Gokada failed ' : 'Gokada answered '; ?><?php echo esc_html( c1904_gk_ago( $last['at'] ) . ' · ' . $last['what'] . ( $last['code'] ? ' · ' . $last['code'] : '' ) . ' · ' . $last['ms'] . ' ms' . ( $bad ? ' · ' . $last['msg'] : '' ) ); ?></p>
		<?php endif; ?>
	</section>

	<section class="gk-sec">
		<h3>Setup</h3>
		<ol class="gk-check">
			<?php foreach ( $list as $x ) : ?>
				<li class="<?php echo $x[0] ? 'is-ok' : ''; ?>"><i aria-hidden="true"><?php echo $x[0] ? c1904_icon( 'check' ) : ''; // phpcs:ignore ?></i><span><b><?php echo esc_html( $x[1] ); ?></b><?php if ( ! $x[0] ) : ?><small><?php echo esc_html( $x[2] ); ?><?php echo $x[3] ? ' <a href="' . esc_url( c1904_gk_dash_link( $x[3] ) ) . '">Open</a>' : ' <a href="' . esc_url( c1904_staff_link( 'cafe_orders' ) ) . '">Open</a>'; // phpcs:ignore ?></small><?php endif; ?></span></li>
			<?php endforeach; ?>
		</ol>
	</section>

	<?php
	$t      = c1904_table( 'cafe_orders' );
	$active = $wpdb->get_results( "SELECT * FROM $t WHERE source='ONLINE' AND status='OK' AND fulfil='DELIVERY' AND gk_lat IS NOT NULL AND stage IN ('NEW','PREPARING','READY','OUT') ORDER BY id DESC LIMIT 20" ); // phpcs:ignore
	$done   = $wpdb->get_results( "SELECT * FROM $t WHERE gk_ref<>'' AND stage IN ('COLLECTED','CANCELLED') ORDER BY id DESC LIMIT 8" ); // phpcs:ignore
	?>
	<section class="gk-sec">
		<h3>On the road <small><?php echo count( $active ); ?></small></h3>
		<?php if ( ! $active ) : ?>
			<p class="gk-empty">No Gokada deliveries in progress. New ones show here from the moment a customer pays.</p>
		<?php endif; ?>
		<?php foreach ( $active as $o ) : ?>
			<?php c1904_gk_ride_card( $o ); ?>
		<?php endforeach; ?>
	</section>
	<?php if ( $done ) : ?>
		<section class="gk-sec">
			<h3>Recently finished</h3>
			<?php foreach ( $done as $o ) : ?>
				<?php c1904_gk_ride_card( $o, true ); ?>
			<?php endforeach; ?>
		</section>
	<?php endif; ?>
	<?php
}

/** A cafe order with its ride, for the dashboard. */
function c1904_gk_ride_card( $o, $small = false ) {
	$rider = json_decode( (string) ( $o->gk_rider ?? '' ), true );
	$back  = c1904_gk_dash_link();
	?>
	<article class="gk-ride <?php echo $small ? 'is-small' : ''; ?>">
		<header>
			<span><b><?php echo esc_html( c1904_cafe_receipt_no( $o ) . ' · ' . $o->customer_name ); ?></b><small><?php echo esc_html( $o->delivery_address ); ?></small></span>
			<?php echo $o->gk_ref ? c1904_gk_badge( $o->gk_state ?: 'confirmed' ) : '<em class="gk-badge is-wait">' . esc_html( strtolower( $o->stage ) ) . '</em>'; // phpcs:ignore ?>
		</header>
		<dl>
			<div><dt>Gokada ref</dt><dd><?php echo $o->gk_ref ? '<a href="' . esc_url( c1904_gk_dash_link( 'order', array( 'ref' => $o->gk_ref ) ) ) . '">' . esc_html( $o->gk_ref ) . '</a>' : 'not booked yet'; // phpcs:ignore ?></dd></div>
			<div><dt>Customer paid</dt><dd><?php echo esc_html( c1904_naira( $o->delivery_fee ) ); ?></dd></div>
			<div><dt>Gokada cost</dt><dd><?php echo $o->gk_cost ? esc_html( c1904_naira( $o->gk_cost ) ) : esc_html( 'quote ' . c1904_naira( (int) $o->gk_quote ) ); ?></dd></div>
			<?php if ( ! $small ) : ?>
				<div><dt>Rider</dt><dd><?php echo ! empty( $rider['name'] ) ? esc_html( $rider['name'] . ' ' . ( $rider['phone'] ?? '' ) ) : '—'; ?></dd></div>
				<div><dt>Codes</dt><dd><?php echo $o->gk_otp_pick ? 'pickup <b>' . esc_html( $o->gk_otp_pick ) . '</b> · drop-off <b>' . esc_html( $o->gk_otp_drop ) . '</b>' : '—'; // phpcs:ignore ?></dd></div>
				<div><dt>Updated</dt><dd><?php echo esc_html( c1904_gk_ago( $o->gk_synced ) ); ?></dd></div>
			<?php endif; ?>
		</dl>
		<?php if ( ! empty( $o->gk_error ) && ! $small ) : ?><p class="gk-warn"><?php echo esc_html( $o->gk_error ); ?></p><?php endif; ?>
		<?php if ( ! $small && $o->gk_ref ) : ?>
			<div class="gk-acts">
				<form method="post" data-busy><?php echo c1904_s_nonce( 'cafe_online_gk_refresh' ); // phpcs:ignore ?><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="hidden" name="back" value="<?php echo esc_url( $back ); ?>"><button class="cx-btn cx-btn--sm cx-btn--ghost">Refresh</button></form>
				<?php if ( $o->gk_track_pick ) : ?><a class="cx-btn cx-btn--sm cx-btn--ghost" href="<?php echo esc_url( $o->gk_track_pick ); ?>" target="_blank" rel="noopener">Track</a><?php endif; ?>
				<?php if ( 'READY' === $o->stage ) : ?>
					<form method="post" data-busy data-confirm="Cancel this Gokada ride? The cafe order stays open." data-confirm-title="Cancel ride" data-confirm-ok="Cancel ride" data-tone="danger"><?php echo c1904_s_nonce( 'cafe_online_gk_cancel' ); // phpcs:ignore ?><input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>"><input type="hidden" name="back" value="<?php echo esc_url( $back ); ?>"><button class="cx-btn cx-btn--sm cx-btn--ghost">Cancel ride</button></form>
				<?php endif; ?>
			</div>
		<?php elseif ( ! $small && 'READY' === $o->stage ) : ?>
			<div class="gk-acts"><a class="cx-btn cx-btn--sm" href="<?php echo esc_url( c1904_staff_link( 'cafe_orders' ) ); ?>">Call the rider on the Orders board</a></div>
		<?php endif; ?>
	</article>
	<?php
}

/* ---------- Rides: Gokada's own order list ---------- */

function c1904_gk_sec_rides() {
	global $wpdb;
	if ( '' === c1904_gk_key() ) {
		echo '<p class="gk-empty">Save your API key in Settings to see your Gokada rides.</p>'; // phpcs:ignore
		return;
	}
	$page  = max( 1, (int) ( $_GET['pg'] ?? 1 ) ); // phpcs:ignore
	$state = sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) ); // phpcs:ignore
	$q     = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ); // phpcs:ignore
	$args  = array( 'perPage' => 15, 'page' => $page, 'sort[order]' => 'desc' );
	if ( $state ) {
		$args['state'] = $state;
	}
	if ( $q ) {
		$args['search'] = $q;
	}
	$j = c1904_gk_request( 'GET', '/orders?' . http_build_query( $args ) );
	?>
	<form class="gk-filter" method="get">
		<input type="hidden" name="tab" value="cafe_pay"><input type="hidden" name="view" value="gokada"><input type="hidden" name="sec" value="rides">
		<input type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="Search a reference, e.g. ABCD">
		<select name="state">
			<option value="">All states</option>
			<?php foreach ( array( 'confirmed', 'assigned', 'in-progress', 'successful', 'cancelled', 'suspended' ) as $s ) : ?><option value="<?php echo esc_attr( $s ); ?>" <?php selected( $state, $s ); ?>><?php echo esc_html( ucfirst( str_replace( '-', ' ', $s ) ) ); ?></option><?php endforeach; ?>
		</select>
		<button class="cx-btn cx-btn--sm">Filter</button>
	</form>
	<?php
	if ( is_wp_error( $j ) ) {
		echo '<p class="gk-warn">' . esc_html( $j->get_error_message() ) . '</p>'; // phpcs:ignore
		return;
	}
	$rows = (array) ( $j['data'] ?? array() );
	if ( ! $rows ) {
		echo '<p class="gk-empty">No rides found' . ( $state || $q ? ' for this filter' : ' yet. Book one from the Test lab' ) . '.</p>'; // phpcs:ignore
	}
	$refs  = array_filter( array_map( fn( $x ) => (string) ( $x['reference'] ?? '' ), $rows ) );
	$local = array();
	if ( $refs ) {
		$t  = c1904_table( 'cafe_orders' );
		$in = implode( ',', array_fill( 0, count( $refs ), '%s' ) );
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE gk_ref IN ($in)", ...array_values( $refs ) ) ) as $o ) { // phpcs:ignore
			$local[ $o->gk_ref ] = $o;
		}
	}
	$tests = array_column( c1904_gk_tests(), null, 'ref' );
	echo '<div class="gk-table">'; // phpcs:ignore
	foreach ( $rows as $x ) {
		$ref = (string) ( $x['reference'] ?? '' );
		$o   = $local[ $ref ] ?? null;
		$fin = (array) ( $x['order_finance'] ?? array() );
		echo '<a class="gk-row" href="' . esc_url( c1904_gk_dash_link( 'order', array( 'ref' => $ref ) ) ) . '">'; // phpcs:ignore
		echo '<span><b>' . esc_html( $ref ) . '</b><small>' . esc_html( mysql2date( 'j M, g:i a', (string) ( $x['created_at'] ?? '' ) ) ) . '</small></span>'; // phpcs:ignore
		echo '<span>' . ( $o ? 'Cafe ' . esc_html( c1904_cafe_receipt_no( $o ) ) : ( isset( $tests[ $ref ] ) ? 'Test ride' : 'Not from the app' ) ) . '<small>' . esc_html( (string) ( $fin['payment_status'] ?? '' ) ) . '</small></span>'; // phpcs:ignore
		echo '<span class="gk-row__amt">' . esc_html( c1904_naira( (int) ceil( (float) ( $fin['payable_amount'] ?? 0 ) ) ) ) . c1904_gk_badge( (string) ( $x['state'] ?? '' ) ) . '</span>'; // phpcs:ignore
		echo '</a>'; // phpcs:ignore
	}
	echo '</div><div class="gk-pager">'; // phpcs:ignore
	if ( $page > 1 ) {
		echo '<a class="cx-btn cx-btn--sm cx-btn--ghost" href="' . esc_url( c1904_gk_dash_link( 'rides', array( 'pg' => $page - 1, 'state' => $state, 'q' => $q ) ) ) . '">Newer</a>'; // phpcs:ignore
	}
	if ( ! empty( $j['links']['next'] ) && count( $rows ) >= 15 ) {
		echo '<a class="cx-btn cx-btn--sm cx-btn--ghost" href="' . esc_url( c1904_gk_dash_link( 'rides', array( 'pg' => $page + 1, 'state' => $state, 'q' => $q ) ) ) . '">Older</a>'; // phpcs:ignore
	}
	echo '</div>'; // phpcs:ignore
}

/* ---------- One ride in full ---------- */

function c1904_gk_sec_order( $ref ) {
	global $wpdb;
	if ( '' === $ref ) {
		echo '<p class="gk-empty">No ride chosen.</p>'; // phpcs:ignore
		return;
	}
	$j = c1904_gk_request( 'GET', '/orders/' . rawurlencode( $ref ) );
	$o = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'cafe_orders' ) . ' WHERE gk_ref=%s', $ref ) ); // phpcs:ignore
	echo '<p><a class="gk-back" href="' . esc_url( c1904_gk_dash_link( 'rides' ) ) . '">' . c1904_icon( 'back' ) . 'All rides</a></p>'; // phpcs:ignore
	if ( is_wp_error( $j ) ) {
		echo '<p class="gk-warn">' . esc_html( $j->get_error_message() ) . '</p>'; // phpcs:ignore
		return;
	}
	$d   = (array) ( $j['data'] ?? array() );
	$fin = (array) ( $d['order_finance'] ?? array() );
	$u   = (array) ( $d['order_units'][0] ?? array() );
	if ( $o ) {
		c1904_gk_apply( (int) $o->id, $d ); // Viewing a ride also brings the cafe order up to date.
		$o = c1904_co_get( (int) $o->id );
	} else {
		c1904_gk_test_touch( $ref, $d );
	}
	?>
	<section class="gk-sec gk-detail">
		<header class="gk-detail__head"><span><small>Gokada ride</small><b><?php echo esc_html( $ref ); ?></b></span><?php echo c1904_gk_badge( (string) ( $d['state'] ?? '' ) ); // phpcs:ignore ?></header>
		<dl class="gk-dl">
			<div><dt>Booked</dt><dd><?php echo esc_html( mysql2date( 'j M Y, g:i a', (string) ( $d['created_at'] ?? '' ) ) ); ?></dd></div>
			<div><dt>Parcel</dt><dd><?php echo esc_html( str_replace( '-', ' ', (string) ( $u['state'] ?? '—' ) ) ); ?></dd></div>
			<div><dt>Cafe order</dt><dd><?php echo $o ? esc_html( c1904_cafe_receipt_no( $o ) . ' · ' . $o->customer_name . ' · ' . strtolower( $o->stage ) ) : 'none (test or made outside the app)'; ?></dd></div>
			<div><dt>Cost</dt><dd><?php echo esc_html( c1904_naira( (int) ceil( (float) ( $fin['payable_amount'] ?? 0 ) ) ) . ' · ' . ( $fin['payment_status'] ?? '' ) . ' · ' . ( $fin['payment_method'] ?? '' ) ); ?></dd></div>
			<?php if ( $o ) : ?><div><dt>Customer paid</dt><dd><?php echo esc_html( c1904_naira( $o->delivery_fee ) ); ?></dd></div><?php endif; ?>
			<?php if ( ! empty( $u['notes'] ) ) : ?><div><dt>Note to rider</dt><dd><?php echo esc_html( $u['notes'] ); ?></dd></div><?php endif; ?>
		</dl>
		<div class="gk-stops">
			<?php foreach ( (array) ( $u['order_unit_waypoints'] ?? array() ) as $w ) : $wp = (array) ( $w['waypoint'] ?? array() ); ?>
				<div class="gk-stop is-<?php echo esc_attr( $w['type'] ?? '' ); ?>">
					<i aria-hidden="true"></i>
					<div>
						<small><?php echo 'pickup' === ( $w['type'] ?? '' ) ? 'Pickup' : 'Drop-off'; ?> · <?php echo esc_html( str_replace( '-', ' ', (string) ( $w['state'] ?? '' ) ) ); ?></small>
						<b><?php echo esc_html( (string) ( $wp['location']['address'] ?? '' ) ); ?></b>
						<span><?php echo esc_html( trim( ( $wp['customer_name'] ?? '' ) . ' · ' . ( $wp['customer_phone'] ?? '' ), ' ·' ) ); ?></span>
						<span>Code <b class="gk-otp"><?php echo esc_html( (string) ( $w['otp'] ?? '—' ) ); ?></b><?php echo ! empty( $w['tracking_link'] ) ? ' · <a href="' . esc_url( $w['tracking_link'] ) . '" target="_blank" rel="noopener">tracking link</a>' : ''; // phpcs:ignore ?></span>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
		<?php foreach ( (array) ( $d['order_quote'] ?? array() ) as $q ) : ?>
			<div class="gk-quote"><b><?php echo esc_html( ( $q['title'] ?? 'Total' ) . ' ' . c1904_naira( (int) ceil( (float) ( $q['amount'] ?? 0 ) ) ) ); ?></b><?php foreach ( (array) ( $q['breakdown'] ?? array() ) as $bd ) : ?><span><?php echo esc_html( ( $bd['title'] ?? '' ) . ' ' . c1904_naira( (int) ceil( (float) ( $bd['amount'] ?? 0 ) ) ) ); ?></span><?php endforeach; ?></div>
		<?php endforeach; ?>
		<div class="gk-acts">
			<?php if ( ! in_array( (string) ( $d['state'] ?? '' ), array( 'successful', 'cancelled' ), true ) ) : ?>
				<form method="post" data-busy data-confirm="Cancel ride <?php echo esc_attr( $ref ); ?> with Gokada? Gokada refunds the wallet only if the rider has not picked up yet." data-confirm-title="Cancel ride" data-confirm-ok="Cancel ride" data-tone="danger"><?php echo c1904_s_nonce( 'cafe_online_gk_cancel_ref' ); // phpcs:ignore ?><input type="hidden" name="ref" value="<?php echo esc_attr( $ref ); ?>"><button class="cx-btn cx-btn--sm cx-btn--ghost">Cancel this ride</button></form>
			<?php endif; ?>
			<?php if ( $o && c1904_gk_sandbox() && ! in_array( $o->stage, array( 'COLLECTED', 'CANCELLED' ), true ) ) : ?>
				<a class="cx-btn cx-btn--sm cx-btn--ghost" href="<?php echo esc_url( c1904_gk_dash_link( 'lab', array( 'sim' => $o->id ) ) . '#gk-sim' ); ?>">Simulate events</a>
			<?php endif; ?>
		</div>
		<details class="gk-raw"><summary>What Gokada sent (raw)</summary><pre><?php echo esc_html( wp_json_encode( $d, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></pre></details>
	</section>
	<?php
}

/* ---------- Test lab ---------- */

function c1904_gk_sec_lab( array $res ) {
	global $wpdb;
	$p    = c1904_gk_pickup();
	$sand = c1904_gk_sandbox();
	$cats = (array) get_site_option( 'c1904_gk_cats', array() );
	?>
	<section class="gk-sec">
		<h3><span class="gk-n">1</span>Check the connection</h3>
		<p class="gk-help">Asks Gokada for its parcel categories. If this works, your key and address are right.</p>
		<form method="post" data-busy><?php echo c1904_s_nonce( 'cafe_online_gk_conn' ); // phpcs:ignore ?><button class="cx-btn">Check connection</button></form>
		<?php if ( ! empty( $res['conn'] ) ) : ?><p class="<?php echo $res['conn']['ok'] ? 'gk-ok' : 'gk-warn'; ?>"><?php echo esc_html( $res['conn']['msg'] ); ?></p><?php endif; ?>
		<?php if ( $cats ) : ?>
			<div class="gk-cats">
				<?php foreach ( $cats as $c ) : ?>
					<form method="post" data-busy class="gk-cat <?php echo (int) $c['id'] === c1904_gk_category() ? 'is-on' : ''; ?>"><?php echo c1904_s_nonce( 'cafe_online_gk_usecat' ); // phpcs:ignore ?><input type="hidden" name="cat" value="<?php echo (int) $c['id']; ?>"><span><b>#<?php echo (int) $c['id']; ?> <?php echo esc_html( $c['name'] ); ?></b><small><?php echo esc_html( $c['description'] ); ?></small></span><?php echo (int) $c['id'] === c1904_gk_category() ? '<em class="gk-badge is-ok">in use</em>' : '<button class="cx-btn cx-btn--sm cx-btn--ghost">Use</button>'; // phpcs:ignore ?></form>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</section>

	<section class="gk-sec">
		<h3><span class="gk-n">2</span>Price a drop-off</h3>
		<p class="gk-help">Tap the map where a customer might be. You see Gokada's price and what the customer would pay. Nothing is booked.</p>
		<form method="post" data-busy class="gk-lab" data-gk-lab data-gk-lat="<?php echo esc_attr( $p['lat'] ?: '6.6' ); ?>" data-gk-lng="<?php echo esc_attr( $p['lng'] ?: '3.33' ); ?>">
			<?php echo c1904_s_nonce( 'cafe_online_gk_price' ); // phpcs:ignore ?>
			<div class="gk-map gk-map--lab" data-gk-labmap></div>
			<div class="gk-grid2">
				<label class="ui-field"><span>Latitude</span><input name="lat" required inputmode="decimal" value="<?php echo esc_attr( $res['price']['lat'] ?? '' ); ?>" data-gk-lab-lat></label>
				<label class="ui-field"><span>Longitude</span><input name="lng" required inputmode="decimal" value="<?php echo esc_attr( $res['price']['lng'] ?? '' ); ?>" data-gk-lab-lng></label>
			</div>
			<label class="ui-field"><span>Address <small>optional</small></span><input name="address" maxlength="200" value="<?php echo esc_attr( $res['price']['address'] ?? '' ); ?>"></label>
			<button class="cx-btn">Get price</button>
		</form>
		<?php if ( ! empty( $res['price'] ) ) : $pr = $res['price']; ?>
			<?php if ( ! empty( $pr['error'] ) ) : ?>
				<p class="gk-warn"><?php echo esc_html( $pr['error'] ); ?></p>
			<?php else : ?>
				<div class="gk-price">
					<span><small>Gokada charges you</small><b><?php echo esc_html( c1904_naira( $pr['amount'] ) ); ?></b></span>
					<span><small>Customer pays</small><b><?php echo esc_html( c1904_naira( $pr['fee'] ) ); ?></b></span>
					<span><small>Distance</small><b><?php echo esc_html( number_format( $pr['km'], 1 ) ); ?> km</b></span>
					<?php if ( ! empty( $pr['region'] ) ) : ?><span><small>Gokada region</small><b><?php echo esc_html( $pr['region'] ); ?></b></span><?php endif; ?>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</section>

	<section class="gk-sec">
		<h3><span class="gk-n">3</span>Book a test ride</h3>
		<p class="gk-help"><?php echo $sand ? 'Sandbox: books a pretend ride from the cafe to the pin above. No rider comes and no money moves.' : '<b>Live mode: this books a REAL rider and charges your Gokada wallet.</b>'; // phpcs:ignore ?></p>
		<form method="post" data-busy class="gk-lab2" <?php echo $sand ? '' : 'data-confirm="This books a real Gokada rider and charges your wallet. Continue?" data-confirm-title="Book a real ride" data-confirm-ok="Book it" data-tone="danger"'; ?>>
			<?php echo c1904_s_nonce( 'cafe_online_gk_test' ); // phpcs:ignore ?>
			<input type="hidden" name="lat" value="<?php echo esc_attr( $res['price']['lat'] ?? '' ); ?>" data-gk-lab-lat2><input type="hidden" name="lng" value="<?php echo esc_attr( $res['price']['lng'] ?? '' ); ?>" data-gk-lab-lng2>
			<div class="gk-grid2">
				<label class="ui-field"><span>Drop-off name</span><input name="name" required maxlength="80" value="Test Customer"></label>
				<label class="ui-field"><span>Drop-off phone</span><input name="phone" required inputmode="tel" value="<?php echo esc_attr( $p['phone'] ); ?>"></label>
			</div>
			<label class="ui-field"><span>Drop-off address</span><input name="address" required minlength="5" maxlength="200" value="<?php echo esc_attr( $res['price']['address'] ?? '' ); ?>" placeholder="e.g. 12 Bode Thomas Street, Surulere"></label>
			<button class="cx-btn" <?php echo empty( $res['price']['lat'] ) ? 'data-gk-needpin' : ''; ?>>Book test ride</button>
			<small class="gk-help">Uses the pin from step 2. Price a spot first.</small>
		</form>
		<?php $tests = c1904_gk_tests(); ?>
		<?php if ( $tests ) : ?>
			<div class="gk-table">
				<?php foreach ( array_reverse( $tests ) as $t ) : ?>
					<a class="gk-row" href="<?php echo esc_url( c1904_gk_dash_link( 'order', array( 'ref' => $t['ref'] ) ) ); ?>">
						<span><b><?php echo esc_html( $t['ref'] ); ?></b><small><?php echo esc_html( c1904_gk_ago( $t['at'] ) . ' · ' . ( $t['mode'] ?? '' ) ); ?></small></span>
						<span>Codes <?php echo esc_html( ( $t['otp_pick'] ?? '—' ) . ' / ' . ( $t['otp_drop'] ?? '—' ) ); ?><small><?php echo esc_html( $t['address'] ?? '' ); ?></small></span>
						<span class="gk-row__amt"><?php echo esc_html( c1904_naira( (int) ( $t['cost'] ?? 0 ) ) ); ?><?php echo c1904_gk_badge( $t['state'] ?? 'confirmed' ); // phpcs:ignore ?></span>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</section>

	<?php
	if ( $sand ) :
		$t    = c1904_table( 'cafe_orders' );
		$rows = $wpdb->get_results( "SELECT * FROM $t WHERE gk_ref<>'' AND stage IN ('READY','OUT') ORDER BY id DESC LIMIT 10" ); // phpcs:ignore
		$pick = (int) ( $_GET['sim'] ?? 0 ); // phpcs:ignore
		?>
		<section class="gk-sec" id="gk-sim">
			<h3><span class="gk-n">4</span>Simulate Gokada events</h3>
			<p class="gk-help">The sandbox has no real riders, so nothing moves by itself. Send the webhooks Gokada would send and watch the cafe order, the customer's screen and the emails react. Sandbox only.</p>
			<?php if ( ! $rows ) : ?>
				<p class="gk-empty">To try this, place a delivery order in the app, mark it Ready, then tap Call Gokada rider on the Orders board.</p>
			<?php else : ?>
				<form method="post" data-busy class="gk-sim">
					<?php echo c1904_s_nonce( 'cafe_online_gk_sim' ); // phpcs:ignore ?>
					<label class="ui-field"><span>Order</span><select name="order_id"><?php foreach ( $rows as $o ) : ?><option value="<?php echo (int) $o->id; ?>" <?php selected( $pick, (int) $o->id ); ?>><?php echo esc_html( c1904_cafe_receipt_no( $o ) . ' · ' . $o->gk_ref . ' · ' . ( $o->gk_state ?: 'confirmed' ) ); ?></option><?php endforeach; ?></select></label>
					<div class="gk-simbtns">
						<?php foreach ( array( 'assigned' => '1 · Rider assigned', 'arrived_pick' => '2 · Rider at the cafe', 'picked' => '3 · Picked up', 'arrived_drop' => '4 · Rider at the customer', 'successful' => '5 · Delivered', 'cancelled' => 'Gokada cancels' ) as $k => $label ) : ?>
							<button class="cx-btn cx-btn--sm <?php echo 'cancelled' === $k ? 'cx-btn--ghost' : ''; ?>" name="event" value="<?php echo esc_attr( $k ); ?>"><?php echo esc_html( $label ); ?></button>
						<?php endforeach; ?>
					</div>
				</form>
			<?php endif; ?>
		</section>
	<?php endif; ?>
	<?php
}

/* ---------- Webhooks ---------- */

function c1904_gk_sec_webhooks() {
	global $wpdb;
	$ev   = c1904_table( 'gk_events' );
	$rows = $wpdb->get_results( "SELECT * FROM $ev ORDER BY seen_at DESC LIMIT 60" ); // phpcs:ignore
	$real = $wpdb->get_var( "SELECT MAX(seen_at) FROM $ev WHERE source='gokada'" ); // phpcs:ignore
	?>
	<section class="gk-sec">
		<h3>Where Gokada sends updates</h3>
		<p class="cx-hook"><span>Webhook URL</span><code><?php echo esc_html( c1904_app_url( '/wp-json/c1904/v1/gokada-webhook' ) ); ?></code></p>
		<ul class="gk-facts">
			<li><b>Webhook key:</b> <?php echo '' !== c1904_gk_webhook_key() ? 'saved' : 'not saved yet, so every update is refused'; ?></li>
			<li><b>Last update from Gokada:</b> <?php echo esc_html( c1904_gk_ago( $real ) ); ?></li>
			<li><b>Backup:</b> rides still on the road are re-checked with Gokada every 5 minutes, in case an update is missed.</li>
		</ul>
	</section>
	<section class="gk-sec">
		<h3>Recent events <small><?php echo count( $rows ); ?></small></h3>
		<?php if ( ! $rows ) : ?><p class="gk-empty">No events yet.</p><?php endif; ?>
		<?php foreach ( $rows as $r ) : ?>
			<details class="gk-ev">
				<summary>
					<span><b><?php echo esc_html( $r->event_type ?: 'event' ); ?></b><small><?php echo esc_html( c1904_gk_ago( $r->seen_at ) . ( 'simulated' === $r->source ? ' · simulated' : '' ) . ( (int) $r->hits > 1 ? ' · received ' . (int) $r->hits . '×, handled once' : '' ) ); ?></small></span>
					<span><?php echo esc_html( $r->order_ref ?: '—' ); ?><?php echo $r->state ? ' ' . c1904_gk_badge( $r->state ) : ''; // phpcs:ignore ?><?php echo ! (int) $r->order_id ? '<small>no cafe order</small>' : ''; // phpcs:ignore ?></span>
				</summary>
				<pre><?php echo esc_html( wp_json_encode( json_decode( (string) $r->payload ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) ); ?></pre>
			</details>
		<?php endforeach; ?>
	</section>
	<?php
}

/* ---------- Dashboard actions ---------- */

function c1904_gk_dash_handle( $action, array $post, $me ) {
	if ( 'cafe_online_gk_conn' === $action ) {
		$j = c1904_gk_request( 'POST', '/options/order-unit-categories' );
		if ( is_wp_error( $j ) ) {
			c1904_gk_flash_put( array( 'conn' => array( 'ok' => false, 'msg' => 'Gokada did not accept the call: ' . $j->get_error_message() ) ) );
		} else {
			$cats = array();
			foreach ( (array) ( $j['data'] ?? array() ) as $c ) {
				$cats[] = array( 'id' => (int) ( $c['id'] ?? 0 ), 'name' => sanitize_text_field( (string) ( $c['name'] ?? '' ) ), 'description' => sanitize_text_field( (string) ( $c['description'] ?? '' ) ) );
			}
			update_site_option( 'c1904_gk_cats', $cats );
			c1904_gk_flash_put( array( 'conn' => array( 'ok' => true, 'msg' => 'Connected to Gokada ' . ( c1904_gk_sandbox() ? 'sandbox' : 'live' ) . '. ' . count( $cats ) . ' categories found. Pick the one for food.' ) ) );
		}
		c1904_redirect_with( c1904_gk_dash_link( 'lab' ), is_wp_error( $j ) ? 'Connection failed.' : 'Connected.', is_wp_error( $j ) );
	}
	if ( 'cafe_online_gk_usecat' === $action ) {
		update_site_option( 'c1904_gk_cat', max( 0, (int) ( $post['cat'] ?? 0 ) ) );
		c1904_redirect_with( c1904_gk_dash_link( 'lab' ), 'Category #' . (int) $post['cat'] . ' will be used for cafe deliveries.' );
	}
	if ( 'cafe_online_gk_price' === $action ) {
		$lat  = (float) ( $post['lat'] ?? 0 );
		$lng  = (float) ( $post['lng'] ?? 0 );
		$addr = sanitize_text_field( mb_substr( (string) ( $post['address'] ?? '' ), 0, 200 ) );
		$keep = array( 'lat' => $lat, 'lng' => $lng, 'address' => $addr );
		$p    = c1904_gk_pickup();
		$e    = c1904_gk_estimate( array( 'address' => '' !== $addr ? $addr : 'Test pin ' . round( $lat, 5 ) . ', ' . round( $lng, 5 ), 'lat' => $lat, 'lng' => $lng, 'name' => 'Price check', 'phone' => $p['phone'] ) );
		if ( is_wp_error( $e ) ) {
			c1904_gk_flash_put( array( 'price' => $keep + array( 'error' => $e->get_error_message() ) ) );
		} else {
			c1904_gk_flash_put( array( 'price' => $keep + array( 'amount' => $e['amount'], 'fee' => c1904_gk_customer_fee( $e['amount'] ), 'region' => $e['region'] ?? '', 'km' => '' !== $p['lat'] ? c1904_gk_km( (float) $p['lat'], (float) $p['lng'], $lat, $lng ) : 0 ) ) );
		}
		c1904_redirect_with( c1904_gk_dash_link( 'lab' ), is_wp_error( $e ) ? 'No price for that spot.' : 'Priced.', is_wp_error( $e ) );
	}
	if ( 'cafe_online_gk_test' === $action ) {
		$lat  = (float) ( $post['lat'] ?? 0 );
		$lng  = (float) ( $post['lng'] ?? 0 );
		$addr = sanitize_text_field( mb_substr( (string) ( $post['address'] ?? '' ), 0, 200 ) );
		if ( ! $lat || ! $lng || mb_strlen( $addr ) < 5 ) {
			c1904_redirect_with( c1904_gk_dash_link( 'lab' ), 'Price a spot in step 2 first and type a drop-off address.', true );
		}
		$ext  = 'TEST-' . gmdate( 'ymdHis' );
		$body = c1904_gk_body( array( 'address' => $addr, 'lat' => $lat, 'lng' => $lng, 'name' => sanitize_text_field( (string) ( $post['name'] ?? 'Test Customer' ) ), 'phone' => (string) ( $post['phone'] ?? '' ) ), $ext, '1904 Cafe test ride. Please ignore.' );
		if ( '' === $body['dropoffs'][0]['customer_phone'] || '' === $body['pickups'][0]['customer_phone'] ) {
			c1904_redirect_with( c1904_gk_dash_link( 'lab' ), 'Use a valid Nigerian phone number (and save the cafe phone in Settings).', true );
		}
		$j = c1904_gk_request( 'POST', '/orders/confirm', $body );
		if ( is_wp_error( $j ) ) {
			c1904_redirect_with( c1904_gk_dash_link( 'lab' ), 'Gokada refused the test ride: ' . $j->get_error_message(), true );
		}
		$row     = c1904_gk_row_from_order( (array) ( $j['data'] ?? array() ) );
		$tests   = c1904_gk_tests();
		$tests[] = array( 'ref' => $row['gk_ref'] ?? '', 'at' => c1904_now(), 'mode' => c1904_gk_sandbox() ? 'sandbox' : 'live', 'address' => $addr, 'state' => $row['gk_state'] ?? 'confirmed', 'otp_pick' => $row['gk_otp_pick'] ?? '', 'otp_drop' => $row['gk_otp_drop'] ?? '', 'track' => $row['gk_track_drop'] ?? '', 'cost' => $row['gk_cost'] ?? 0 );
		update_site_option( 'c1904_gk_tests', array_slice( $tests, -20 ) );
		delete_site_transient( 'c1904_gk_wallet' );
		c1904_redirect_with( c1904_gk_dash_link( 'order', array( 'ref' => $row['gk_ref'] ?? '' ) ), 'Test ride ' . ( $row['gk_ref'] ?? '' ) . ' booked.' );
	}
	if ( 'cafe_online_gk_cancel_ref' === $action ) {
		global $wpdb;
		$ref = sanitize_text_field( (string) ( $post['ref'] ?? '' ) );
		$oid = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . c1904_table( 'cafe_orders' ) . ' WHERE gk_ref=%s', $ref ) ); // phpcs:ignore
		if ( $oid ) {
			$r = c1904_gk_cancel_ride( $oid );
		} else {
			$j = c1904_gk_request( 'POST', '/orders/' . rawurlencode( $ref ) . '/cancel' );
			$r = is_wp_error( $j ) ? $j : 'Ride ' . $ref . ' cancelled.';
			if ( ! is_wp_error( $j ) ) {
				c1904_gk_test_touch( $ref, (array) ( $j['data'] ?? array() ) );
			}
		}
		delete_site_transient( 'c1904_gk_wallet' );
		c1904_redirect_with( c1904_gk_dash_link( 'order', array( 'ref' => $ref ) ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
	}
	if ( 'cafe_online_gk_sim' === $action ) {
		if ( ! c1904_gk_sandbox() ) {
			c1904_redirect_with( c1904_gk_dash_link( 'lab' ), 'Simulated events only work in sandbox mode.', true );
		}
		$r = c1904_gk_simulate( (int) ( $post['order_id'] ?? 0 ), sanitize_key( $post['event'] ?? '' ) );
		c1904_redirect_with( c1904_gk_dash_link( 'lab', array( 'sim' => (int) ( $post['order_id'] ?? 0 ) ) ) . '#gk-sim', is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
	}
}

/**
 * Sandbox: sends our own webhook the event Gokada would send, through the real endpoint and key check.
 * Shapes follow the docs' Common Webhook example.
 */
function c1904_gk_simulate( $oid, $kind ) {
	$o = c1904_co_get( $oid );
	if ( ! $o || '' === (string) ( $o->gk_ref ?? '' ) ) {
		return new WP_Error( 'c1904_gk', 'That order has no Gokada ride.' );
	}
	if ( '' === c1904_gk_webhook_key() ) {
		return new WP_Error( 'c1904_gk', 'Save a webhook key in Settings first (any text works for sandbox tests).' );
	}
	$wp    = json_decode( (string) $o->gk_wp, true );
	$wp    = is_array( $wp ) ? $wp : array();
	$pid   = (int) ( array_search( 'pick', $wp, true ) ?: 1 );
	$did   = (int) ( array_search( 'drop', $wp, true ) ?: 2 );
	$state = array( 'assigned' => 'assigned', 'picked' => 'in-progress', 'successful' => 'successful', 'cancelled' => 'cancelled' );
	$unit  = array( 'assigned' => 'driver-en-route', 'picked' => 'picked-up', 'successful' => 'at-destination', 'cancelled' => 'cancelled' );
	$pick  = array( 'assigned' => 'assigned', 'picked' => 'unit-transferred', 'successful' => 'unit-transferred', 'cancelled' => 'cancelled' );
	$drop  = array( 'assigned' => 'assigned', 'picked' => 'started', 'successful' => 'unit-transferred', 'cancelled' => 'cancelled' );
	$drv   = array( 'pilot_id' => 'GOP0000', 'name' => 'Sandbox Rider', 'phone' => '+2348000000000', 'avatar' => '', 'rating' => '4.8' );
	if ( in_array( $kind, array( 'arrived_pick', 'arrived_drop' ), true ) ) {
		$id = 'arrived_pick' === $kind ? $pid : $did;
		$e  = array( 'event_type' => 'order_unit_waypoint.state.updated', 'resource_type' => 'order_unit_waypoint', 'resource_id' => $id, 'data' => array( 'id' => $id, 'type' => 'arrived_pick' === $kind ? 'pickup' : 'dropoff', 'state' => 'arrived' ) );
	} elseif ( isset( $state[ $kind ] ) ) {
		$e = array(
			'event_type'    => 'order.state.updated',
			'resource_type' => 'order',
			'resource_id'   => 1,
			'data'          => array(
				'reference'       => $o->gk_ref,
				'state'           => $state[ $kind ],
				'order_units'     => array( array( 'state' => $unit[ $kind ], 'order_unit_waypoints' => array( array( 'id' => $pid, 'type' => 'pickup', 'state' => $pick[ $kind ], 'otp' => $o->gk_otp_pick ), array( 'id' => $did, 'type' => 'dropoff', 'state' => $drop[ $kind ], 'otp' => $o->gk_otp_drop ) ) ) ),
				'assigned_driver' => 'cancelled' === $kind ? null : $drv,
			),
		);
	} else {
		return new WP_Error( 'c1904_gk', 'Unknown event.' );
	}
	$e['event_timestamp'] = time();
	$e['event_hash']      = md5( 'sim' . wp_generate_password( 16, false ) );
	$e['simulated']       = true;
	$res = wp_remote_post( rest_url( 'c1904/v1/gokada-webhook' ), array( 'timeout' => 25, 'headers' => array( 'Content-Type' => 'application/json', 'X-Webhook-Key' => c1904_gk_webhook_key() ), 'body' => wp_json_encode( $e ) ) );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'c1904_gk', 'Our webhook could not be reached: ' . $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	return 200 === $code ? 'Sent "' . str_replace( '_', ' ', $kind ) . '". The webhook answered 200; see the order, the customer screen and the Webhooks tab.' : new WP_Error( 'c1904_gk', 'Webhook answered HTTP ' . $code . '.' );
}

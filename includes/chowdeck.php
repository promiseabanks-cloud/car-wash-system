<?php
/**
 * 1904 Cafe: Chowdeck link, phase A (super admin).
 *  - Private settings box (secret key, merchant reference, webhook secret). Saved as network options,
 *    never printed back, never in Git.
 *  - Webhook receiver at /wp-json/c1904/v1/chowdeck: checks the x-chowdeck-signature HMAC and logs events.
 *    Signed order events are queued for the Café Counter and prep stations.
 *  - Pastry stock for the day: staff batches (Codex's kitchen form, options k1904_batch_<day>_*) minus paid
 *    sales from every channel. At zero a tracked pastry is marked sold out here and on Chowdeck.
 *    Starts every morning at zero. OFF until a super admin switches it on.
 * Screen: ?tab=cafe_pay&view=chowdeck (hooked from c1904_staff_screen_cafe_pay).
 * Docs: https://chowdeck-api.readme.io/docs/getting-started
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const C1904_CD_BASE = 'https://api.chowdeck.com/merchant';

require_once __DIR__ . '/chowdeck-prices.php';

/* ---------- Settings ---------- */

function c1904_cd_key() {
	return (string) get_site_option( 'c1904_cd_key', '' );
}

function c1904_cd_ref() {
	return (string) get_site_option( 'c1904_cd_ref', '' );
}

function c1904_cd_whsec() {
	return (string) get_site_option( 'c1904_cd_whsec', '' );
}

function c1904_cd_mask( $s ) {
	$s = (string) $s;
	return '' === $s ? '' : str_repeat( '•', 8 ) . substr( $s, -4 );
}

function c1904_cd_link( $args = array() ) {
	return c1904_staff_link( 'cafe_pay', array_merge( array( 'view' => 'chowdeck' ), $args ) );
}

/** Newest first, 40 kept. Payloads are trimmed. Holds order details for a short while, so super admin only. */
function c1904_cd_log( $kind, $msg, $payload = '' ) {
	$log = (array) get_site_option( 'c1904_cd_log', array() );
	array_unshift( $log, array( 't' => current_time( 'mysql' ), 'k' => $kind, 'm' => mb_substr( (string) $msg, 0, 200 ), 'p' => mb_substr( (string) $payload, 0, 6000 ) ) );
	update_site_option( 'c1904_cd_log', array_slice( $log, 0, 40 ), false );
}

/** @return array|WP_Error decoded JSON */
function c1904_cd_request( $method, $path, $body = null, $timeout = 20 ) {
	if ( '' === c1904_cd_key() || '' === c1904_cd_ref() ) {
		return new WP_Error( 'c1904_cd', 'Chowdeck is not set up yet. Save the secret key and merchant reference first.' );
	}
	$args = array(
		'method'  => $method,
		'timeout' => $timeout,
		'headers' => array( 'Authorization' => 'Bearer ' . c1904_cd_key(), 'Content-Type' => 'application/json', 'Accept' => 'application/json' ),
	);
	if ( null !== $body ) {
		$args['body'] = wp_json_encode( $body );
	}
	$res = wp_remote_request( C1904_CD_BASE . '/' . rawurlencode( c1904_cd_ref() ) . $path, $args );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'c1904_cd', 'Could not reach Chowdeck. ' . $res->get_error_message() );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$j    = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( $code >= 200 && $code < 300 ) {
		return is_array( $j ) ? $j : array();
	}
	$msg = is_array( $j ) && ! empty( $j['message'] ) ? (string) $j['message'] : 'Chowdeck answered HTTP ' . $code . '.';
	return new WP_Error( 'c1904_cd', $msg . ' (HTTP ' . $code . ')' );
}

/* ---------- Pastry stock for the day ---------- */

function c1904_ps_on() {
	return (bool) get_site_option( 'c1904_ps_on', 0 );
}

function c1904_ps_items() {
	return array_values( array_filter( array_map( 'intval', (array) get_site_option( 'c1904_ps_items', array() ) ) ) );
}

function c1904_ps_map() {
	return (array) get_site_option( 'c1904_cd_map', array() );
}

function c1904_ps_day() {
	return current_time( 'Y-m-d' );
}

/** item id => quantity made today (batches recorded on the kitchen screen). */
function c1904_ps_made( $day ) {
	global $wpdb;
	$out  = array();
	$vals = $wpdb->get_col( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'k1904_batch_' . $day . '_' ) . '%' ) ); // phpcs:ignore
	foreach ( $vals as $v ) {
		$b = maybe_unserialize( $v );
		if ( is_array( $b ) && ! empty( $b['id'] ) ) {
			$out[ (int) $b['id'] ] = ( $out[ (int) $b['id'] ] ?? 0 ) + (int) ( $b['qty'] ?? 0 );
		}
	}
	return $out;
}

/** item id => quantity sold today, from paid orders on every channel (counter, website, later Chowdeck). */
function c1904_ps_sold( $day ) {
	$out = array();
	foreach ( c1904_cafe_orders_between( $day, $day ) as $o ) {
		if ( 'OK' !== $o->status ) {
			continue;
		}
		foreach ( c1904_cafe_lines( $o ) as $l ) {
			$id         = (int) ( $l['id'] ?? 0 );
			$out[ $id ] = ( $out[ $id ] ?? 0 ) + (int) ( $l['qty'] ?? 0 );
		}
	}
	return $out;
}

function c1904_ps_left( $id, $day = null ) {
	$day = $day ? $day : c1904_ps_day();
	$m   = c1904_ps_made( $day );
	$s   = c1904_ps_sold( $day );
	return (int) ( $m[ $id ] ?? 0 ) - (int) ( $s[ $id ] ?? 0 );
}

/** Used by the counter and website checkout: a message when a tracked pastry cannot be sold in this quantity. */
function c1904_ps_blocks( $it, $qty ) {
	if ( ! c1904_ps_on() || ! in_array( (int) $it->id, c1904_ps_items(), true ) ) {
		return '';
	}
	$left = c1904_ps_left( (int) $it->id );
	if ( $left <= 0 ) {
		return $it->name . ' is finished for now. Please remove it.';
	}
	if ( (int) $qty > $left ) {
		return 'Only ' . $left . ' ' . $it->name . ' left. Please lower the number.';
	}
	return '';
}

/** Makes the menu match the ledger: sold out at zero here and on Chowdeck, back on sale after a new batch. */
function c1904_ps_sync() {
	static $busy = false;
	if ( $busy || ! c1904_ps_on() || ! c1904_is_staff_site() ) { // only the cafe site holds batch data
		return;
	}
	$busy   = true;
	$day    = c1904_ps_day();
	$made   = c1904_ps_made( $day );
	$sold   = c1904_ps_sold( $day );
	$map    = c1904_ps_map();
	$pushed = (array) get_site_option( 'c1904_ps_pushed', array() );
	foreach ( c1904_ps_items() as $id ) {
		$it = c1904_cafe_item( $id );
		if ( ! $it ) {
			continue;
		}
		$out = ( (int) ( $made[ $id ] ?? 0 ) - (int) ( $sold[ $id ] ?? 0 ) ) <= 0;
		if ( (bool) (int) $it->sold_out !== $out ) {
			c1904_cafe_set_soldout( $id, $out );
		}
		if ( ! empty( $map[ $id ] ) && '' !== c1904_cd_key() && ( $pushed[ $id ] ?? null ) !== $out ) {
			$r = c1904_cd_request( 'PUT', '/menu/' . rawurlencode( $map[ $id ] ), array( 'in_stock' => ! $out ) );
			if ( is_wp_error( $r ) ) {
				c1904_cd_log( 'error', $it->name . ': ' . $r->get_error_message() );
			} else {
				$pushed[ $id ] = $out;
				c1904_cd_log( 'stock', $it->name . ( $out ? ' marked out of stock' : ' back in stock' ) . ' on Chowdeck' );
			}
		}
	}
	update_site_option( 'c1904_ps_pushed', $pushed, false );
	$busy = false;
}

add_filter(
	'cron_schedules',
	function ( $s ) {
		$s['c1904_minute'] = array( 'interval' => 60, 'display' => 'Every minute' );
		return $s;
	}
);
add_action( 'c1904_ps_tick', 'c1904_ps_sync' );
add_action(
	'init',
	function () {
		if ( c1904_ps_on() && ! wp_next_scheduled( 'c1904_ps_tick' ) ) {
			wp_schedule_event( time() + 60, 'c1904_minute', 'c1904_ps_tick' );
		}
	}
);
add_action(
	'added_option',
	function ( $name ) {
		if ( 0 === strpos( (string) $name, 'k1904_batch_' ) && c1904_ps_on() ) {
			c1904_ps_sync();
		}
	}
);

/* ---------- Webhook ---------- */

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'c1904/v1',
			'/chowdeck',
			array(
				'methods'             => 'POST',
				'callback'            => 'c1904_cd_webhook',
				'permission_callback' => '__return_true',
			)
		);
	}
);

/** @return string which secret/format matched ('' = none) */
function c1904_cd_sig_match( $body, $sig ) {
	$sig = preg_replace( '/^sha256=/i', '', trim( (string) $sig ) );
	if ( '' === $sig ) {
		return '';
	}
	foreach ( array( 'webhook secret' => c1904_cd_whsec(), 'API secret key' => c1904_cd_key() ) as $label => $secret ) {
		if ( '' === $secret ) {
			continue;
		}
		$raw = hash_hmac( 'sha256', $body, $secret, true );
		if ( hash_equals( bin2hex( $raw ), strtolower( $sig ) ) ) {
			return $label . ', hex';
		}
		if ( hash_equals( base64_encode( $raw ), $sig ) ) {
			return $label . ', base64';
		}
	}
	return '';
}

function c1904_cd_webhook( WP_REST_Request $r ) {
	$body = (string) $r->get_body();
	$sig  = (string) $r->get_header( 'x-chowdeck-signature' );
	// Chowdeck's docs do not say which secret signs the message, so try the webhook secret and the API secret key.
	$how = c1904_cd_sig_match( $body, $sig );
	if ( '' === $how ) {
		return new WP_REST_Response( array( 'ok' => false ), 401 );
	}
	$event = json_decode( $body, true );
	if ( ! is_array( $event ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 400 );
	}
	$staff_site = c1904_is_staff_site();
	if ( ! $staff_site ) {
		switch_to_blog( 3 );
	}
	try {
		$saved = c1904_cdo_receive( $event );
	} finally {
		if ( ! $staff_site ) {
			restore_current_blog();
		}
	}
	if ( is_wp_error( $saved ) ) {
		return new WP_REST_Response( array( 'ok' => false ), 'chowdeck_reference' === $saved->get_error_code() ? 400 : 503 );
	}
	return new WP_REST_Response( array( 'ok' => true ), 200 );
}

/* ---------- Actions from the screen ---------- */

function c1904_cd_post() {
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_cd_action'] ) || ! is_user_logged_in() || ! is_super_admin() ) { // phpcs:ignore
		return;
	}
	if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() ) {
		return;
	}
	$back = c1904_cd_link();
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904_cd'] ?? '' ) ), 'c1904_cd' ) ) { // phpcs:ignore
		c1904_redirect_with( $back, 'Your session expired. Please try again.', true );
	}
	$p      = wp_unslash( $_POST ); // phpcs:ignore
	$action = sanitize_key( $p['c1904_cd_action'] );

	if ( 'save' === $action ) {
		foreach ( array( 'key' => 'c1904_cd_key', 'ref' => 'c1904_cd_ref', 'whsec' => 'c1904_cd_whsec' ) as $f => $opt ) {
			$v = trim( sanitize_text_field( $p[ $f ] ?? '' ) );
			if ( '' !== $v ) { // An empty box keeps what is saved.
				update_site_option( $opt, $v );
			}
		}
		c1904_redirect_with( $back, 'Saved. The keys are stored privately and are not shown again.' );
	}
	if ( 'clear' === $action ) {
		foreach ( array( 'c1904_cd_key', 'c1904_cd_ref', 'c1904_cd_whsec' ) as $opt ) {
			delete_site_option( $opt );
		}
		c1904_redirect_with( $back, 'Chowdeck keys removed.' );
	}
	if ( 'test' === $action ) {
		$r = c1904_cd_request( 'GET', '/orders?per_page=1' );
		if ( is_wp_error( $r ) ) {
			c1904_cd_log( 'error', 'Connection test failed: ' . $r->get_error_message() );
			c1904_redirect_with( $back, 'Chowdeck said no: ' . $r->get_error_message(), true );
		}
		c1904_cd_log( 'test', 'Connection test passed.' );
		c1904_redirect_with( $back, 'Connected. Chowdeck accepted the key and merchant reference.' );
	}
	if ( 'pull_menu' === $action ) {
		$r = c1904_cd_request( 'GET', '/menu' );
		if ( is_wp_error( $r ) ) {
			c1904_redirect_with( $back, 'Could not read the Chowdeck menu: ' . $r->get_error_message(), true );
		}
		$found = array();
		$walk  = function ( $a ) use ( &$walk, &$found ) {
			if ( ! is_array( $a ) ) {
				return;
			}
			if ( isset( $a['reference'], $a['name'] ) && is_string( $a['reference'] ) && is_string( $a['name'] ) ) {
				$found[ $a['reference'] ] = $a['name'];
			}
			foreach ( $a as $v ) {
				$walk( $v );
			}
		};
		$walk( $r );
		$norm = fn( $s ) => preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $s ) );
		$by   = array();
		foreach ( $found as $ref => $name ) {
			$by[ $norm( $name ) ] = $ref;
		}
		$map = c1904_ps_map();
		$n   = 0;
		foreach ( c1904_ps_items() as $id ) {
			$it = c1904_cafe_item( $id );
			if ( $it && isset( $by[ $norm( $it->name ) ] ) ) {
				$map[ $id ] = $by[ $norm( $it->name ) ];
				++$n;
			}
		}
		update_site_option( 'c1904_cd_map', $map, false );
		update_site_option( 'c1904_cd_menu_seen', count( $found ), false );
		c1904_redirect_with( $back, 'Read ' . count( $found ) . ' Chowdeck items and matched ' . $n . ' of your tracked pastries by name.' );
	}
	if ( 'ps_save' === $action ) {
		$ids = array();
		foreach ( (array) ( $p['track'] ?? array() ) as $id ) {
			$it = c1904_cafe_item( (int) $id );
			if ( $it && 9 === (int) $it->category_id && ( ! function_exists( 'k1904_pastries' ) || isset( k1904_pastries()[ (int) $it->id ] ) ) ) {
				$ids[] = (int) $it->id;
			}
		}
		$map = c1904_ps_map();
		foreach ( (array) ( $p['cdref'] ?? array() ) as $id => $ref ) {
			$ref = trim( sanitize_text_field( $ref ) );
			if ( '' === $ref ) {
				unset( $map[ (int) $id ] );
			} else {
				$map[ (int) $id ] = $ref;
			}
		}
		update_site_option( 'c1904_ps_items', $ids );
		update_site_option( 'c1904_cd_map', $map, false );
		update_site_option( 'c1904_ps_on', ! empty( $p['ps_on'] ) ? 1 : 0 );
		delete_site_option( 'c1904_ps_pushed' );
		if ( ! empty( $p['ps_on'] ) ) {
			c1904_ps_sync();
		}
		c1904_redirect_with( $back, ! empty( $p['ps_on'] ) ? 'Pastry stock is on. Tracked pastries now follow the batches and sales.' : 'Saved. Pastry stock is off, so nothing is hidden automatically.' );
	}
	if ( 'sync' === $action ) {
		delete_site_option( 'c1904_ps_pushed' );
		c1904_ps_sync();
		c1904_redirect_with( $back, 'Synced the menu and Chowdeck with today\'s pastry stock.' );
	}
	c1904_cdp_post( $action, $p, $back );
	c1904_redirect_with( $back, 'Nothing to do.', true );
}
add_action( 'init', 'c1904_cd_post', 8 );

/* ---------- Screen ---------- */

function c1904_cd_form_open( $action ) {
	return '<form method="post" class="ui-form" autocomplete="off" data-busy><input type="hidden" name="c1904_cd_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="_c1904_cd" value="' . esc_attr( wp_create_nonce( 'c1904_cd' ) ) . '">';
}

function c1904_cd_dashboard() {
	if ( ! is_super_admin() ) {
		echo c1904_empty( 'lock', 'Super admin only', 'The Chowdeck link is set up by a super admin.' ); // phpcs:ignore
		return;
	}
	$link = '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/chowdeck.css?v=' . C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/chowdeck.css' ) ) . '">';
	echo $link; // phpcs:ignore
	$hook   = rest_url( 'c1904/v1/chowdeck' );
	$keyok  = '' !== c1904_cd_key() && '' !== c1904_cd_ref();
	$day    = c1904_ps_day();
	$made   = c1904_ps_made( $day );
	$sold   = c1904_ps_sold( $day );
	$map    = c1904_ps_map();
	$track  = c1904_ps_items();
	$batchable = function_exists( 'k1904_pastries' ) ? array_keys( k1904_pastries() ) : null;
	$pastry    = array_filter( c1904_cafe_items(), fn( $i ) => 9 === (int) $i->category_id && (int) $i->active );
	echo '<div class="cd-dash"><div class="cx-top"><div><span class="cx-eyebrow">Cafe sales channels</span><h2>Chowdeck</h2><a href="' . esc_url( c1904_staff_link( 'cafe_pay', array( 'view' => 'chowdeck_sales' ) ) ) . '">Open the sales dashboard</a></div><span class="cd-pill ' . ( $keyok ? 'is-on' : '' ) . '">' . ( $keyok ? 'Keys saved' : 'Not set up' ) . '</span></div>'; // phpcs:ignore

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>1. Connect</h3></div><div class="ui-card">' . c1904_cd_form_open( 'save' ); // phpcs:ignore
	echo '<p class="ui-fine">Find these in the Chowdeck dashboard under Developers. They are saved privately on the server and never shown again. Leave a box empty to keep what is saved.</p>';
	foreach ( array( 'key' => array( 'Secret key', c1904_cd_key() ), 'ref' => array( 'Merchant reference', c1904_cd_ref() ), 'whsec' => array( 'Webhook secret', c1904_cd_whsec() ) ) as $f => $v ) {
		echo '<label class="ui-field"><span>' . esc_html( $v[0] ) . ( $v[1] ? ' <small>saved ' . esc_html( c1904_cd_mask( $v[1] ) ) . '</small>' : '' ) . '</span><input type="password" name="' . esc_attr( $f ) . '" autocomplete="new-password" placeholder="' . ( $v[1] ? 'Paste a new one to replace it' : 'Paste here' ) . '"></label>'; // phpcs:ignore
	}
	echo '<button class="ui-btn ui-btn--block" type="submit">Save</button></form>';
	if ( $keyok ) {
		echo c1904_cd_form_open( 'test' ) . '<button class="ui-btn ui-btn--ghost ui-btn--block" type="submit">Test the connection</button></form>'; // phpcs:ignore
	}
	echo '</div></section>';

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>2. Tell Chowdeck where to send orders</h3></div><div class="ui-card"><p class="ui-fine">In Chowdeck developer settings, set the webhook address to:</p><code class="cd-code">' . esc_html( $hook ) . '</code><p class="ui-fine">Use the webhook secret Chowdeck shows there in step 1. For now, events are only logged below, so we can see real orders before importing them.</p></div></section>'; // phpcs:ignore

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>3. Pastry stock, ' . esc_html( mysql2date( 'j M', $day ) ) . '</h3></div><div class="ui-card">' . c1904_cd_form_open( 'ps_save' ); // phpcs:ignore
	echo '<p class="ui-fine">Staff record each batch baked on the kitchen screen. Every paid sale, from the counter or the website, takes from it. At zero the pastry shows sold out on the menu and on Chowdeck. Each morning starts at zero, so a pastry stays sold out until its first batch is recorded.</p>';
	echo '<label class="cd-switch"><input type="checkbox" name="ps_on" value="1"' . ( c1904_ps_on() ? ' checked' : '' ) . '><span>Switch on pastry stock</span></label>';
	echo '<div class="cd-rows"><div class="cd-row cd-row--h"><span>Pastry</span><span>Made</span><span>Sold</span><span>Left</span></div>';
	foreach ( $pastry as $it ) {
		$id   = (int) $it->id;
		$left = (int) ( $made[ $id ] ?? 0 ) - (int) ( $sold[ $id ] ?? 0 );
		$on   = in_array( $id, $track, true );
		$can  = null === $batchable || in_array( $id, $batchable, true );
		echo '<div class="cd-row' . ( $on && $left <= 0 ? ' is-out' : '' ) . '"><label class="cd-name"><input type="checkbox" name="track[]" value="' . $id . '"' . ( $on ? ' checked' : '' ) . ( $can ? '' : ' disabled' ) . '><span>' . esc_html( $it->name ) . ( $can ? '' : ' <small>not on the batch form</small>' ) . '</span></label><b>' . (int) ( $made[ $id ] ?? 0 ) . '</b><b>' . (int) ( $sold[ $id ] ?? 0 ) . '</b><b>' . ( $on ? $left : '-' ) . '</b><label class="cd-ref"><input type="text" name="cdref[' . $id . ']" value="' . esc_attr( $map[ $id ] ?? '' ) . '" placeholder="Chowdeck reference"></label></div>'; // phpcs:ignore
	}
	echo '</div><p class="ui-fine">Tick the pastries to track. Untracked items are never hidden automatically.</p><button class="ui-btn ui-btn--block" type="submit">Save pastry settings</button></form>';
	if ( $keyok ) {
		echo c1904_cd_form_open( 'pull_menu' ) . '<button class="ui-btn ui-btn--ghost ui-btn--block" type="submit">Match pastries to the Chowdeck menu by name</button></form>'; // phpcs:ignore
	}
	if ( c1904_ps_on() ) {
		echo c1904_cd_form_open( 'sync' ) . '<button class="ui-btn ui-btn--ghost ui-btn--block" type="submit">Sync now</button></form>'; // phpcs:ignore
	}
	echo '</div></section>';

	c1904_cdp_section();

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Recent activity</h3></div><div class="ui-card cd-log">';
	$log = (array) get_site_option( 'c1904_cd_log', array() );
	if ( ! $log ) {
		echo '<p class="ui-fine">Nothing yet.</p>';
	}
	foreach ( array_slice( $log, 0, 15 ) as $l ) {
		echo '<details class="cd-ev cd-ev--' . esc_attr( $l['k'] ) . '"><summary><em>' . esc_html( mysql2date( 'j M, g:i a', $l['t'] ) ) . '</em> ' . esc_html( $l['m'] ) . '</summary>' . ( $l['p'] ? '<pre>' . esc_html( $l['p'] ) . '</pre>' : '' ) . '</details>'; // phpcs:ignore
	}
	echo '</div></section>';
	if ( $keyok ) {
		echo '<section class="ui-sec"><div class="ui-card">' . c1904_cd_form_open( 'clear' ) . '<button class="ui-btn ui-btn--ghost ui-btn--block" type="submit">Remove the saved Chowdeck keys</button></form></div></section>'; // phpcs:ignore
	}
	echo '</div>';
}

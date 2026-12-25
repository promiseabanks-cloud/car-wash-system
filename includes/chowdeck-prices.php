<?php
/**
 * 1904 Cafe: automatic Chowdeck prices.
 * A cafe price change (from any screen) is sent to Chowdeck within a minute or two, marked up so Chowdeck's cut
 * leaves the cafe price: Chowdeck price = cafe price / (1 - cut). The cut is the rate on the Chowdeck sales
 * dashboard (20% by default). Items ticked "Same price on Chowdeck" are sent without the markup.
 *  - Works by comparing the menu with the last prices handled (c1904_cdp_seen), so no price screen needs a hook.
 *  - Only items whose cafe price changed are sent; a price edited by hand on Chowdeck is otherwise left alone.
 *  - An item that had no price on Chowdeck is also published there. Nothing else is published or hidden.
 *  - Uses /menu/bulk-update only. Never /menu/bulk-upload, which deactivates every item left out.
 * Chowdeck references are our item ids. Prices go to Chowdeck in kobo.
 * Settings: ?tab=cafe_pay&view=chowdeck, section 4. Loaded from chowdeck.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function c1904_cdp_on() {
	return (bool) get_site_option( 'c1904_cdp_on', 0 );
}

/** Item ids sold on Chowdeck at the cafe price. Bottled water (64) to start with. */
function c1904_cdp_same() {
	return array_map( 'intval', (array) get_site_option( 'c1904_cdp_same', array( 64 ) ) );
}

/** Chowdeck price in naira, rounded up to a whole naira so the cut never leaves less than the cafe price. */
function c1904_cdp_price( $price, $same = false ) {
	$price = (int) $price;
	$keep  = 1 - c1904_cds_rate() / 100;
	if ( $price < 1 || $same || $keep <= 0 ) {
		return $price;
	}
	return (int) ceil( round( $price / $keep, 4 ) );
}

/** What each item looked like when it was last handled: id => "price|same". */
function c1904_cdp_now() {
	$same = c1904_cdp_same();
	$out  = array();
	foreach ( c1904_cafe_items() as $it ) {
		$out[ (int) $it->id ] = (int) $it->price . '|' . ( in_array( (int) $it->id, $same, true ) ? 1 : 0 );
	}
	return $out;
}

/** The Chowdeck menu as reference => [ price in naira, published ], or WP_Error. */
function c1904_cdp_remote() {
	$r = c1904_cd_request( 'GET', '/menu' );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$out = array();
	foreach ( (array) ( $r['data'] ?? array() ) as $m ) {
		if ( is_array( $m ) && isset( $m['reference'], $m['price'] ) ) {
			$out[ (string) $m['reference'] ] = array( 'price' => (int) $m['price'] / 100, 'pub' => ! empty( $m['is_published'] ) );
		}
	}
	return $out ? $out : new WP_Error( 'c1904_cd', 'Chowdeck sent an empty menu.' );
}

/**
 * Sends prices to Chowdeck.
 *
 * @param bool $all true: every item whose Chowdeck price differs. false: only items changed in the cafe since last time.
 * @return array|WP_Error [ sent, missing, failed ] as lists of item names
 */
function c1904_cdp_push( $all = false ) {
	global $wpdb;
	if ( ! $wpdb->get_var( "SELECT GET_LOCK('c1904_cdp', 0)" ) ) {
		return new WP_Error( 'c1904_cd', 'Prices are already being sent. Try again in a minute.' );
	}
	try {
		return c1904_cdp_push_locked( $all );
	} finally {
		$wpdb->query( "SELECT RELEASE_LOCK('c1904_cdp')" );
	}
}

function c1904_cdp_push_locked( $all ) {
	$seen  = (array) get_site_option( 'c1904_cdp_seen', array() );
	$now   = c1904_cdp_now();
	$todo  = $all ? $now : array_filter( $now, fn( $v, $id ) => ( $seen[ $id ] ?? null ) !== $v, ARRAY_FILTER_USE_BOTH );
	$out   = array( 'sent' => array(), 'missing' => array(), 'failed' => array() );
	$items = array();
	$want  = array();
	if ( ! $todo ) {
		return $out;
	}
	$remote = c1904_cdp_remote();
	if ( is_wp_error( $remote ) ) {
		return $remote;
	}
	$by = array();
	foreach ( c1904_cafe_items() as $it ) {
		$by[ (int) $it->id ] = $it;
	}
	foreach ( $todo as $id => $v ) {
		[ $price, $same ] = array_map( 'intval', explode( '|', $v ) );
		$cd = $remote[ (string) $id ] ?? null;
		if ( $price < 1 ) { // No cafe price: Chowdeck is left as it is.
			$seen[ $id ] = $v;
			continue;
		}
		if ( ! $cd ) {
			if ( ( $seen[ $id ] ?? null ) !== $v ) {
				$out['missing'][] = $by[ $id ]->name;
			}
			$seen[ $id ] = $v;
			continue;
		}
		$target = c1904_cdp_price( $price, $same );
		if ( abs( $cd['price'] - $target ) < 0.005 ) {
			$seen[ $id ] = $v;
			continue;
		}
		$row = array( 'reference' => (string) $id, 'price' => $target * 100 );
		if ( ! $all && $cd['price'] <= 0 ) { // First price: put it on sale there too.
			$row['is_published'] = true;
			$row['in_stock']     = ! (int) $by[ $id ]->sold_out;
		}
		$items[]     = $row;
		$want[ $id ] = array( $v, $target );
	}
	if ( $items ) {
		$r = c1904_cd_request( 'PUT', '/menu/bulk-update', array( 'items' => $items ) );
		if ( is_wp_error( $r ) ) {
			update_site_option( 'c1904_cdp_seen', $seen );
			return $r;
		}
		// Trust the menu read back, not the reply.
		$after = c1904_cdp_remote();
		if ( is_wp_error( $after ) ) {
			update_site_option( 'c1904_cdp_seen', $seen );
			return $after;
		}
		foreach ( $want as $id => $w ) {
			if ( abs( ( $after[ (string) $id ]['price'] ?? -1 ) - $w[1] ) < 0.005 ) {
				$seen[ $id ]   = $w[0];
				$out['sent'][] = $by[ $id ]->name . ' ' . c1904_naira( $w[1] );
			} else {
				$out['failed'][] = $by[ $id ]->name;
			}
		}
		$remote = $after;
	}
	update_site_option( 'c1904_cdp_seen', $seen );
	update_site_option( 'c1904_cdp_remote', array( 'at' => c1904_now(), 'p' => array_map( fn( $m ) => $m['price'], $remote ) ) );
	return $out;
}

/** Runs every minute. Without a change it is one small menu read and nothing leaves the server. */
function c1904_cdp_tick() {
	if ( ! c1904_cdp_on() || ! c1904_is_staff_site() || '' === c1904_cd_key() || '' === c1904_cd_ref() ) {
		return;
	}
	$seen = (array) get_site_option( 'c1904_cdp_seen', array() );
	if ( ! array_diff_assoc( c1904_cdp_now(), $seen ) || (int) get_site_option( 'c1904_cdp_wait', 0 ) > time() ) {
		return;
	}
	$r = c1904_cdp_push();
	if ( is_wp_error( $r ) || $r['failed'] ) { // Try again in ten minutes, not every minute.
		update_site_option( 'c1904_cdp_wait', time() + 600 );
		c1904_cd_log( 'error', 'Prices not sent, trying again in 10 minutes: ' . ( is_wp_error( $r ) ? $r->get_error_message() : implode( ', ', $r['failed'] ) ) );
	} else {
		delete_site_option( 'c1904_cdp_wait' );
	}
	c1904_cdp_note( $r );
}

/** Puts what was sent in Recent activity. */
function c1904_cdp_note( $r ) {
	if ( is_wp_error( $r ) ) {
		return;
	}
	if ( $r['sent'] ) {
		c1904_cd_log( 'price', count( $r['sent'] ) . ( 1 === count( $r['sent'] ) ? ' price' : ' prices' ) . ' sent to Chowdeck: ' . implode( ', ', $r['sent'] ), implode( "\n", $r['sent'] ) );
	}
	if ( $r['missing'] ) {
		c1904_cd_log( 'error', 'Not on the Chowdeck menu yet, add it there first: ' . implode( ', ', $r['missing'] ) );
	}
}

add_filter(
	'cron_schedules',
	function ( $s ) {
		$s['c1904_minute'] = array( 'interval' => 60, 'display' => 'Every minute' );
		return $s;
	}
);
add_action( 'c1904_cdp_tick', 'c1904_cdp_tick' );
add_action(
	'init',
	function () {
		if ( c1904_cdp_on() && c1904_is_staff_site() && ! wp_next_scheduled( 'c1904_cdp_tick' ) ) {
			wp_schedule_event( time() + 60, 'c1904_minute', 'c1904_cdp_tick' );
		}
	}
);

/* ---------- Settings, inside the Chowdeck screen ---------- */

/** Handles the two price forms. Called from c1904_cd_post() after its super admin and nonce checks. */
function c1904_cdp_post( $action, $p, $back ) {
	if ( 'price_save' === $action ) {
		$was = c1904_cdp_on();
		$on  = ! empty( $p['cdp_on'] );
		update_site_option( 'c1904_cdp_same', array_values( array_map( 'intval', (array) ( $p['same'] ?? array() ) ) ) );
		if ( $on && ! $was ) { // Start from today's menu, so switching on sends nothing by itself.
			update_site_option( 'c1904_cdp_seen', c1904_cdp_now() );
		}
		update_site_option( 'c1904_cdp_on', $on ? 1 : 0 );
		delete_site_option( 'c1904_cdp_wait' );
		c1904_redirect_with( $back, $on ? 'Automatic prices are on. Chowdeck follows the cafe menu within a minute or two.' : 'Saved. Automatic prices are off.' );
	}
	if ( 'price_all' === $action ) {
		$r = c1904_cdp_push( true );
		if ( is_wp_error( $r ) ) {
			c1904_redirect_with( $back, 'Prices not sent: ' . $r->get_error_message(), true );
		}
		c1904_cdp_note( $r );
		if ( $r['failed'] ) {
			c1904_redirect_with( $back, 'Chowdeck did not take: ' . implode( ', ', $r['failed'] ), true );
		}
		c1904_redirect_with( $back, $r['sent'] ? count( $r['sent'] ) . ' prices sent to Chowdeck.' : 'Chowdeck already has the right prices.' );
	}
}

function c1904_cdp_section() {
	$cut  = rtrim( rtrim( number_format( c1904_cds_rate(), 2 ), '0' ), '.' );
	$same = c1904_cdp_same();
	$last = (array) get_site_option( 'c1904_cdp_remote', array() );
	$cd   = (array) ( $last['p'] ?? array() );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>4. Prices</h3></div><div class="ui-card">' . c1904_cd_form_open( 'price_save' ); // phpcs:ignore
	echo '<p class="ui-fine">When a cafe price changes, Chowdeck is updated within a minute or two. The price is raised so that after Chowdeck takes ' . esc_html( $cut ) . '%, you still receive the cafe price. Example: ' . esc_html( c1904_naira( 1000 ) ) . ' in the cafe is ' . esc_html( c1904_naira( c1904_cdp_price( 1000 ) ) ) . ' on Chowdeck.</p>';
	echo '<label class="cd-switch"><input type="checkbox" name="cdp_on" value="1"' . ( c1904_cdp_on() ? ' checked' : '' ) . '><span>Update Chowdeck prices automatically</span></label>';
	echo '<details><summary class="ui-fine">See every price, or keep an item at the cafe price</summary><p class="ui-fine">Tick an item to sell it on Chowdeck at the cafe price.</p><div class="cd-rows cd-rows--price"><div class="cd-row cd-row--h"><span>Item</span><span>Cafe</span><span>Chowdeck</span></div>';
	foreach ( c1904_cafe_items() as $it ) {
		$id   = (int) $it->id;
		$is   = in_array( $id, $same, true );
		$to   = c1904_cdp_price( $it->price, $is );
		$note = '';
		if ( $cd && $to > 0 ) {
			$note = ! isset( $cd[ $id ] ) ? 'not on Chowdeck' : ( abs( $cd[ $id ] - $to ) >= 0.005 ? 'Chowdeck has ' . c1904_naira( $cd[ $id ] ) : '' );
		}
		echo '<div class="cd-row"><label class="cd-name"><input type="checkbox" name="same[]" value="' . $id . '"' . ( $is ? ' checked' : '' ) . '><span>' . esc_html( $it->name ) . ( $note ? ' <small>' . esc_html( $note ) . '</small>' : '' ) . '</span></label><b>' . ( (int) $it->price ? esc_html( c1904_naira( $it->price ) ) : '-' ) . '</b><b>' . ( $to ? esc_html( c1904_naira( $to ) ) : '-' ) . '</b></div>'; // phpcs:ignore
	}
	echo '</div>' . ( $last ? '<p class="ui-fine">Chowdeck prices last checked ' . esc_html( mysql2date( 'j M, g:i a', $last['at'] ) ) . '.</p>' : '' ) . '</details>';
	echo '<button class="ui-btn ui-btn--block" type="submit">Save price settings</button></form>';
	if ( '' !== c1904_cd_key() && '' !== c1904_cd_ref() ) {
		echo '<div class="cd-price-all">' . c1904_cd_form_open( 'price_all' ) . '<button class="ui-btn ui-btn--ghost ui-btn--block" type="submit">Send all prices to Chowdeck now</button></form></div>'; // phpcs:ignore
	}
	echo '</div></section>';
}

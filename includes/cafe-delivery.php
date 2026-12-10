<?php
/**
 * Cafe delivery checkout built on saved, map-pinned account addresses and the live Gokada price.
 *
 * Customers pin their addresses once in their account (Me > Addresses). At checkout they tap one and the delivery
 * price shows by itself (cafe-gokada.php prices it; the browser's number is never trusted). Everything here is only
 * active while Gokada is switched on; with Gokada off the old area-based screens run untouched.
 *
 * Hooks (small anchored edits in cafe-online.php): c1904_dl_checkout, c1904_dl_addresses, c1904_dl_addr_save,
 * c1904_dl_addr_add. cafe-gokada.php calls c1904_dl_saved_pin when it re-prices an order.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

function c1904_dl_on() {
	return function_exists( 'c1904_gk_on' ) && c1904_gk_on();
}

/** Valid Nigerian lat/lng pair or null. */
function c1904_dl_pin( $lat, $lng ) {
	$lat = (float) preg_replace( '/[^0-9.\-]/', '', (string) $lat );
	$lng = (float) preg_replace( '/[^0-9.\-]/', '', (string) $lng );
	if ( $lat < 4 || $lat > 14 || $lng < 2.5 || $lng > 15 ) {
		return null;
	}
	return array( 'lat' => round( $lat, 7 ), 'lng' => round( $lng, 7 ) );
}

/** The saved address of this customer, with its pin, or null. */
function c1904_dl_saved_pin( $uid, $id ) {
	foreach ( c1904_addr_list( $uid ) as $a ) {
		if ( $a['id'] === $id ) {
			return c1904_dl_pin( $a['lat'] ?? '', $a['lng'] ?? '' );
		}
	}
	return null;
}

/** Leaflet, the page script and styles, printed once per page. */
function c1904_dl_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	$u    = C1904_URL . 'assets/';
	$v    = C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/cafe-delivery.js' );
	$c    = C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/cafe-delivery.css' );
	$g    = C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/cafe-gokada.css' );
	?>
	<link rel="stylesheet" href="<?php echo esc_url( $u . 'cafe-gokada.css?v=' . $g ); ?>">
	<link rel="stylesheet" href="<?php echo esc_url( $u . 'cafe-delivery.css?v=' . $c ); ?>">
	<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
	<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
	<script>window.C1904GK=window.C1904GK||{on:true,fee:0};window.C1904DL={endpoint:<?php echo wp_json_encode( rest_url( 'c1904/v1/gokada-estimate' ) ); ?>};</script>
	<script src="<?php echo esc_url( $u . 'cafe-delivery.js?v=' . $v ); ?>" defer></script>
	<?php
}

/** Map pin picker. $names = array( lat input name, lng input name ). */
function c1904_dl_pin_box( array $names, $lat = '', $lng = '', $price = false ) {
	$p = c1904_gk_pickup();
	?>
	<div class="gk-pin dl-pin" data-dl-pin<?php echo $price ? ' data-dl-fee' : ''; ?> data-cafe-lat="<?php echo esc_attr( $p['lat'] ); ?>" data-cafe-lng="<?php echo esc_attr( $p['lng'] ); ?>">
		<p class="gk-pin__head"><b>Pin the exact spot</b><small>The rider finds you with this pin, and the delivery price comes from it.</small></p>
		<button type="button" class="ui-btn ui-btn--sm ui-btn--ghost" data-dl-locate>Use my location</button>
		<div class="gk-map" data-dl-map aria-label="Map. Tap to place the pin."></div>
		<input type="hidden" name="<?php echo esc_attr( $names[0] ); ?>" value="<?php echo esc_attr( $lat ); ?>" data-dl-lat>
		<input type="hidden" name="<?php echo esc_attr( $names[1] ); ?>" value="<?php echo esc_attr( $lng ); ?>" data-dl-lng>
		<p class="gk-pin__fee" data-dl-msg>Tap the map, or use your location, to drop the pin.</p>
	</div>
	<?php
}

/**
 * Checkout: replaces the area picker and address box while Gokada is on.
 *
 * @param array  $saved Saved addresses (logged-in customers).
 * @param string $pick  Id of the default saved address.
 * @param array  $p     Posted values after a failed submit.
 * @return bool True when it printed the block.
 */
function c1904_dl_checkout( $saved, $pick, $p ) {
	if ( ! c1904_dl_on() ) {
		return false;
	}
	c1904_dl_assets();
	$want = (string) ( $p['saved'] ?? $pick );
	$ok   = array();
	foreach ( $saved as $a ) {
		if ( c1904_dl_pin( $a['lat'] ?? '', $a['lng'] ?? '' ) ) {
			$ok[ $a['id'] ] = true;
		}
	}
	if ( ! isset( $ok[ $want ] ) ) {
		$want = $ok ? (string) array_key_first( $ok ) : '';
	}
	if ( isset( $p['saved'] ) && '' === $p['saved'] ) {
		$want = '';
	}
	?>
	<div class="co-addr dl" data-co-when="delivery" data-dl>
		<?php if ( $saved ) : ?>
			<p class="dl-lead"><b>Deliver to</b><small>Your saved addresses. The price shows by itself.</small></p>
			<div class="dl-list" role="radiogroup" aria-label="Deliver to">
				<?php foreach ( $saved as $a ) : $pin = c1904_dl_pin( $a['lat'] ?? '', $a['lng'] ?? '' ); ?>
					<label class="dl-opt<?php echo $pin ? '' : ' is-off'; ?>">
						<input type="radio" name="saved" value="<?php echo esc_attr( $a['id'] ); ?>" <?php checked( $want, $a['id'] ); ?> <?php disabled( ! $pin ); ?>
							<?php if ( $pin ) : ?>data-lat="<?php echo esc_attr( $pin['lat'] ); ?>" data-lng="<?php echo esc_attr( $pin['lng'] ); ?>"<?php endif; ?> data-address="<?php echo esc_attr( $a['address'] ); ?>">
						<span class="dl-opt__body">
							<span class="dl-opt__txt"><b><?php echo esc_html( $a['label'] ); ?></b><small><?php echo esc_html( $a['address'] ); ?></small></span>
							<?php if ( $pin ) : ?>
								<em class="dl-opt__price" data-dl-price>Checking price…</em>
							<?php else : ?>
								<a class="dl-opt__pin" href="<?php echo esc_url( c1904_app_link( 'addresses', array( 'edit' => $a['id'] ) ) ); ?>">Add a pin</a>
							<?php endif; ?>
						</span>
					</label>
				<?php endforeach; ?>
				<label class="dl-opt dl-opt--new">
					<input type="radio" name="saved" value="" <?php checked( '', $want ); ?>>
					<span class="dl-opt__body"><span class="dl-opt__txt"><b>A new address</b><small>Pin it on the map</small></span><span class="dl-opt__plus" aria-hidden="true">+</span></span>
				</label>
			</div>
			<input type="hidden" name="address" value="" data-dl-saddr disabled>
			<input type="hidden" name="gk_lat" value="" data-dl-slat disabled>
			<input type="hidden" name="gk_lng" value="" data-dl-slng disabled>
		<?php endif; ?>
		<div class="dl-new" data-dl-new <?php echo ( $saved && '' !== $want ) ? 'hidden' : ''; ?>>
			<label class="ui-field"><span>Full address <small>with a landmark if you can</small></span><textarea name="address" rows="2" maxlength="240" placeholder="e.g. 12 Bode Thomas Street, near the Total filling station" <?php echo ( $saved && '' !== $want ) ? 'disabled' : ''; ?>><?php echo esc_textarea( $p['address'] ?? '' ); ?></textarea></label>
			<?php c1904_dl_pin_box( array( 'gk_lat', 'gk_lng' ), (string) ( $p['gk_lat'] ?? '' ), (string) ( $p['gk_lng'] ?? '' ), true ); ?>
			<label class="co-check"><input type="checkbox" name="save_addr" value="1" <?php checked( ! $saved || ! empty( $p['save_addr'] ) ); ?>> Save this address to my account</label>
		</div>
		<?php if ( $saved ) : ?><a class="co-hint" href="<?php echo esc_url( c1904_app_link( 'addresses' ) ); ?>">Manage saved addresses</a><?php endif; ?>
		<hr>
	</div>
	<?php
	return true;
}

/** Me > Addresses with a map pin and the delivery price per address. */
function c1904_dl_addresses() {
	if ( ! c1904_dl_on() ) {
		return false;
	}
	c1904_dl_assets();
	$uid  = get_current_user_id();
	$list = c1904_addr_list( $uid );
	$edit = null;
	$eid  = sanitize_key( $_GET['edit'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	foreach ( $list as $x ) {
		if ( $eid && $x['id'] === $eid ) {
			$edit = $x;
		}
	}
	$p = ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && ! empty( $_POST['c1904_customer_action'] ) ) ? wp_unslash( $_POST ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
	?>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Your delivery addresses</h3></div>
		<?php if ( ! $list ) : ?>
			<?php echo c1904_empty( 'home', 'No saved addresses yet', 'Add the places you want food delivered to, with a pin. At checkout you just tap one and the delivery price shows by itself.' ); // phpcs:ignore ?>
		<?php endif; ?>
		<div class="co-addrs">
			<?php foreach ( $list as $a ) : $pin = c1904_dl_pin( $a['lat'] ?? '', $a['lng'] ?? '' ); ?>
				<article class="co-addrcard <?php echo $a['default'] ? 'is-default' : ''; ?>"<?php if ( $pin ) : ?> data-dl-card data-lat="<?php echo esc_attr( $pin['lat'] ); ?>" data-lng="<?php echo esc_attr( $pin['lng'] ); ?>"<?php endif; ?>>
					<header><b><?php echo esc_html( $a['label'] ); ?></b><?php if ( $a['default'] ) : ?><em>Default</em><?php endif; ?></header>
					<p><?php echo esc_html( $a['address'] ); ?></p>
					<?php if ( $a['area'] ) : ?><small><?php echo esc_html( $a['area'] ); ?></small><?php endif; ?>
					<p class="dl-status <?php echo $pin ? 'is-pinned' : 'is-unpinned'; ?>"><?php echo $pin ? '<span>Pinned</span><i data-dl-price>Checking delivery price…</i>' : '<span>Needs a pin</span><i>Edit it to add one so we can price delivery.</i>'; // phpcs:ignore ?></p>
					<div class="co-addrcard__btns">
						<a class="ui-btn ui-btn--sm ui-btn--ghost" href="<?php echo esc_url( c1904_app_link( 'addresses', array( 'edit' => $a['id'] ) ) ); ?>"><?php echo $pin ? 'Edit' : 'Add a pin'; ?></a>
						<?php if ( ! $a['default'] ) : ?>
							<form method="post" data-busy><?php echo c1904_nonce( 'addr_default' ); // phpcs:ignore ?><input type="hidden" name="addr_id" value="<?php echo esc_attr( $a['id'] ); ?>"><button class="ui-btn ui-btn--sm ui-btn--ghost">Make default</button></form>
						<?php endif; ?>
						<form method="post" data-confirm="Remove this address?" data-confirm-title="Remove address" data-confirm-ok="Remove" data-tone="danger"><?php echo c1904_nonce( 'addr_delete' ); // phpcs:ignore ?><input type="hidden" name="addr_id" value="<?php echo esc_attr( $a['id'] ); ?>"><button class="ui-btn ui-btn--sm ui-btn--ghost">Remove</button></form>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
	</section>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3><?php echo $edit ? 'Edit address' : 'Add an address'; ?></h3><?php if ( $edit ) : ?><a href="<?php echo esc_url( c1904_app_link( 'addresses' ) ); ?>">Cancel</a><?php endif; ?></div>
		<form method="post" class="co-box co-fields" data-busy>
			<?php echo c1904_nonce( 'addr_save' ); // phpcs:ignore ?>
			<input type="hidden" name="addr_id" value="<?php echo esc_attr( $edit['id'] ?? '' ); ?>">
			<label class="ui-field"><span>Label</span><input type="text" name="label" maxlength="30" value="<?php echo esc_attr( $p['label'] ?? ( $edit['label'] ?? '' ) ); ?>" placeholder="Home, Work, Mum's place"></label>
			<label class="ui-field"><span>Area <small>e.g. Ikeja</small></span><input type="text" name="area" maxlength="60" value="<?php echo esc_attr( $p['area'] ?? ( $edit['area'] ?? '' ) ); ?>"></label>
			<label class="ui-field"><span>Full address <small>with a landmark if you can</small></span><textarea name="address" rows="3" maxlength="240" required placeholder="e.g. 12 Bode Thomas Street, near the Total filling station"><?php echo esc_textarea( $p['address'] ?? ( $edit['address'] ?? '' ) ); ?></textarea></label>
			<?php c1904_dl_pin_box( array( 'lat', 'lng' ), (string) ( $p['lat'] ?? ( $edit['lat'] ?? '' ) ), (string) ( $p['lng'] ?? ( $edit['lng'] ?? '' ) ) ); ?>
			<label class="co-check"><input type="checkbox" name="make_default" value="1" <?php checked( empty( $list ) || ! empty( $edit['default'] ) ); ?>> Make this my default address</label>
			<button class="ui-btn ui-btn--block"><?php echo $edit ? 'Save changes' : 'Save address'; ?></button>
		</form>
	</section>
	<?php
	return true;
}

/** Saves an address with its pin (add or edit). Replaces the original save while Gokada is on. */
function c1904_dl_addr_save( $uid, array $post ) {
	$back = c1904_app_link( 'addresses' );
	$list = c1904_addr_list( $uid );
	$id   = sanitize_key( $post['addr_id'] ?? '' );
	$addr = trim( sanitize_text_field( mb_substr( (string) ( $post['address'] ?? '' ), 0, 240 ) ) );
	if ( mb_strlen( $addr ) < 8 ) {
		c1904_flash( 'Add the full address, with a landmark if you can.', 'error' );
		return;
	}
	$pin = c1904_dl_pin( $post['lat'] ?? '', $post['lng'] ?? '' );
	if ( ! $pin ) {
		c1904_flash( 'Drop the pin on the map first, so we can price delivery and the rider can find you.', 'error' );
		return;
	}
	$label = trim( sanitize_text_field( mb_substr( (string) ( $post['label'] ?? '' ), 0, 30 ) ) );
	$label = '' === $label ? 'Home' : $label;
	$area  = sanitize_text_field( mb_substr( (string) ( $post['area'] ?? '' ), 0, 60 ) );
	$rec   = array( 'label' => $label, 'area' => $area, 'address' => $addr, 'lat' => (string) $pin['lat'], 'lng' => (string) $pin['lng'] );
	if ( $id ) {
		foreach ( $list as $k => $x ) {
			if ( $x['id'] === $id ) {
				$list[ $k ] = array_merge( $x, $rec );
			}
		}
		if ( ! empty( $post['make_default'] ) ) {
			foreach ( $list as $k => $x ) {
				$list[ $k ]['default'] = $x['id'] === $id ? 1 : 0;
			}
		}
		c1904_addr_put( $uid, $list );
		c1904_redirect_with( $back, 'Address updated.' );
	}
	if ( count( $list ) >= 10 ) {
		c1904_flash( 'You can save up to 10 addresses. Remove one first.', 'error' );
		return;
	}
	$new = array_merge( array( 'id' => 'a' . wp_generate_password( 6, false ), 'default' => ( $list && empty( $post['make_default'] ) ) ? 0 : 1 ), $rec );
	if ( $new['default'] ) {
		foreach ( $list as $k => $x ) {
			$list[ $k ]['default'] = 0;
		}
	}
	$list[] = $new;
	c1904_addr_put( $uid, $list );
	c1904_redirect_with( $back, 'Address saved.' );
}

/** Adding an address from checkout ("Save this address"): keeps the pin. @return bool True when handled. */
function c1904_dl_addr_add( $uid, array $a ) {
	if ( ! c1904_dl_on() ) {
		return false;
	}
	$list = c1904_addr_list( $uid );
	$addr = trim( sanitize_text_field( mb_substr( (string) ( $a['address'] ?? '' ), 0, 240 ) ) );
	if ( '' === $addr || count( $list ) >= 10 ) {
		return true;
	}
	foreach ( $list as $x ) {
		if ( 0 === strcasecmp( $x['address'], $addr ) ) {
			return true;
		}
	}
	$pin    = c1904_dl_pin( $a['lat'] ?? '', $a['lng'] ?? '' );
	$list[] = array(
		'id'      => 'a' . wp_generate_password( 6, false ),
		'label'   => trim( sanitize_text_field( mb_substr( (string) ( $a['label'] ?? 'Home' ), 0, 30 ) ) ) ?: 'Home',
		'area'    => sanitize_text_field( mb_substr( (string) ( $a['area'] ?? '' ), 0, 60 ) ),
		'address' => $addr,
		'lat'     => $pin ? (string) $pin['lat'] : '',
		'lng'     => $pin ? (string) $pin['lng'] : '',
		'default' => $list ? 0 : 1,
	);
	c1904_addr_put( $uid, $list );
	return true;
}

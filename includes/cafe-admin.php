<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Cafe back office (0.28.0): the menu manager, the product counters on the cafe dashboard and the cafe's own
 * Payments screen. Everything here lives inside the cafe app (admin.<site>/?app=cafe), so a cafe manager never
 * has to visit the car wash side or WordPress. Managers, the CEO and super admins; payment keys are super admin only.
 */

/** How many products are on sale, sold out, or still waiting for a price. */
function c1904_cafe_counts() {
	$out = array( 'all' => 0, 'sale' => 0, 'out' => 0, 'noprice' => 0, 'photos' => 0 );
	foreach ( c1904_cafe_menu_rows() as $it ) {
		++$out['all'];
		if ( (int) $it->price < 1 ) {
			++$out['noprice'];
		} elseif ( (int) $it->sold_out ) {
			++$out['out'];
		} else {
			++$out['sale'];
		}
		if ( ! empty( $it->photo_url ) ) {
			++$out['photos'];
		}
	}
	return $out;
}

/** Each category gets its own colour, the same ones the customer cafe uses, so the back office and the menu feel like one thing. */
function c1904_cafe_cat_colour( $cat_id ) {
	$pal = array( '#FF6B4A', '#F2A900', '#E85C8A', '#7C5CE6', '#2E9BD6', '#2FBF8F', '#8A6A4F', '#D9534F' );
	foreach ( array_values( c1904_cafe_categories() ) as $i => $c ) {
		if ( (int) $c->id === (int) $cat_id ) {
			return $pal[ $i % count( $pal ) ];
		}
	}
	return $pal[0];
}

/** The on sale / sold out / no price bar, as one picture. */
function c1904_cafe_statusbar( array $n ) {
	$t = max( 1, (int) $n['all'] );
	$seg = function ( $count, $cls ) use ( $t ) {
		return $count ? '<i class="' . esc_attr( $cls ) . '" style="flex:' . (int) $count . '"></i>' : '';
	};
	return '<div class="cx-bar" role="img" aria-label="' . (int) $n['sale'] . ' on sale, ' . (int) $n['out'] . ' sold out, ' . (int) $n['noprice'] . ' waiting for a price">' . $seg( $n['sale'], 'is-sale' ) . $seg( $n['out'], 'is-out' ) . $seg( $n['noprice'], 'is-np' ) . ( $n['all'] ? '' : '<i class="is-empty" style="flex:1"></i>' ) . '</div>'; // phpcs:ignore
}

/** Active items that sit in an active category. */
function c1904_cafe_menu_rows() {
	$ids = array();
	foreach ( c1904_cafe_categories() as $c ) {
		$ids[ (int) $c->id ] = true;
	}
	return array_values( array_filter( c1904_cafe_items(), fn( $i ) => isset( $ids[ (int) $i->category_id ] ) ) );
}

/** The menu at a glance, for the top of the cafe dashboard: one dark panel, one picture, three doors. */
function c1904_cafe_glance() {
	$n   = c1904_cafe_counts();
	$row = function ( $cls, $label, $count, $show, $hint ) {
		return '<a class="cx-leg ' . esc_attr( $cls ) . '" href="' . esc_url( c1904_staff_link( 'cafe_menu', array( 'show' => $show ) ) ) . '"><i></i><span>' . esc_html( $label ) . '<small>' . esc_html( $hint ) . '</small></span><b data-count="' . (int) $count . '">' . (int) $count . '</b></a>'; // phpcs:ignore
	};
	$ph = $n['all'] ? (int) round( $n['photos'] / $n['all'] * 100 ) : 0;
	echo '<section class="cx-menu"><div class="cx-menu__top"><span class="cx-eyebrow">Your menu</span><a href="' . esc_url( c1904_staff_link( 'cafe_menu' ) ) . '">Manage all</a></div>'; // phpcs:ignore
	echo '<div class="cx-menu__big"><b data-count="' . (int) $n['sale'] . '">' . (int) $n['sale'] . '</b><span>of ' . (int) $n['all'] . ' products<br>on sale right now</span></div>'; // phpcs:ignore
	echo c1904_cafe_statusbar( $n ); // phpcs:ignore
	echo '<div class="cx-legs">';
	echo $row( 'is-sale', 'On sale', $n['sale'], 'sale', 'Customers can order these' ); // phpcs:ignore
	echo $row( 'is-out', 'Sold out', $n['out'], 'out', 'Paused until you switch them back' ); // phpcs:ignore
	echo $row( 'is-np', 'Needs a price', $n['noprice'], 'noprice', $n['noprice'] ? 'Set a price to put them on sale' : 'Everything is priced' ); // phpcs:ignore
	echo '</div>';
	echo '<div class="cx-photos"><span>Photos</span><div class="cx-photos__bar"><i style="width:' . (int) $ph . '%"></i></div><b>' . (int) $n['photos'] . ' of ' . (int) $n['all'] . '</b></div>'; // phpcs:ignore
	echo '<div class="cx-menu__acts"><a class="cx-btn" href="' . esc_url( c1904_staff_link( 'cafe_item' ) ) . '">' . c1904_icon( 'plus' ) . 'Add a product</a>'; // phpcs:ignore
	if ( current_user_can( 'manage_network_options' ) ) {
		echo '<a class="cx-btn cx-btn--ghost" href="' . esc_url( c1904_staff_link( 'cafe_pay' ) ) . '">' . c1904_icon( 'wallet' ) . 'Payments</a>'; // phpcs:ignore
	}
	echo '</div></section>';
}

/* ---------- Menu manager ---------- */

function c1904_staff_screen_cafe_menu() {
	$cats  = c1904_cafe_categories();
	$items = c1904_cafe_menu_rows();
	$n     = c1904_cafe_counts();
	$show  = sanitize_key( wp_unslash( $_GET['show'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$show  = in_array( $show, array( 'sale', 'out', 'noprice' ), true ) ? $show : '';
	$cat   = (int) ( $_GET['cat'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$q     = trim( sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$link  = fn( $args ) => esc_url( c1904_staff_link( 'cafe_menu', array_filter( array_merge( array( 'show' => $show, 'cat' => $cat, 'q' => $q ), $args ) ) ) );

	echo '<div class="cx-top"><div><span class="cx-eyebrow">Menu</span><h2>' . (int) $n['all'] . ' products</h2></div><a class="cx-btn cx-btn--sm" href="' . esc_url( c1904_staff_link( 'cafe_item', $cat ? array( 'cat' => $cat ) : array() ) ) . '">' . c1904_icon( 'plus' ) . 'Add a product</a></div>'; // phpcs:ignore
	echo c1904_cafe_statusbar( $n ); // phpcs:ignore

	// The counters are also the filters.
	$tiles = array( '' => array( 'All', $n['all'], '' ), 'sale' => array( 'On sale', $n['sale'], 'is-sale' ), 'out' => array( 'Sold out', $n['out'], 'is-out' ), 'noprice' => array( 'Needs price', $n['noprice'], 'is-np' ) );
	echo '<div class="cafe-filters">';
	foreach ( $tiles as $k => $t ) {
		echo '<a class="cafe-fchip ' . esc_attr( $t[2] ) . ( $show === $k ? ' is-on' : '' ) . '" href="' . $link( array( 'show' => $k ) ) . '"><i></i><b>' . (int) $t[1] . '</b><span>' . esc_html( $t[0] ) . '</span></a>'; // phpcs:ignore
	}
	echo '</div>';

	echo '<form method="get" class="cafe-search" role="search"><input type="hidden" name="tab" value="cafe_menu">';
	if ( $show ) {
		echo '<input type="hidden" name="show" value="' . esc_attr( $show ) . '">';
	}
	if ( $cat ) {
		echo '<input type="hidden" name="cat" value="' . (int) $cat . '">';
	}
	echo '<input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="Search products" aria-label="Search products"><button class="ui-btn ui-btn--sm">Search</button></form>'; // phpcs:ignore

	if ( count( $cats ) > 1 ) {
		echo '<div class="ui-hscroll cafe-catchips"><a class="ui-chip' . ( $cat ? '' : ' is-on' ) . '" href="' . $link( array( 'cat' => 0 ) ) . '">All</a>'; // phpcs:ignore
		foreach ( $cats as $c ) {
			echo '<a class="ui-chip' . ( $cat === (int) $c->id ? ' is-on' : '' ) . '" href="' . $link( array( 'cat' => (int) $c->id ) ) . '">' . esc_html( $c->name ) . '</a>'; // phpcs:ignore
		}
		echo '</div>';
	}

	$match = function ( $it ) use ( $show, $q ) {
		if ( 'sale' === $show && ( (int) $it->price < 1 || (int) $it->sold_out ) ) {
			return false;
		}
		if ( 'out' === $show && ( (int) $it->price < 1 || ! (int) $it->sold_out ) ) {
			return false;
		}
		if ( 'noprice' === $show && (int) $it->price >= 1 ) {
			return false;
		}
		return '' === $q || false !== stripos( $it->name . ' ' . $it->description, $q );
	};

	if ( ! $items ) {
		echo c1904_empty( 'cup', 'No products yet', 'Add your first product with a name, price and photo.' ); // phpcs:ignore
	}
	$shown = 0;
	foreach ( $cats as $c ) {
		if ( $cat && (int) $c->id !== $cat ) {
			continue;
		}
		$mine = array_filter( $items, fn( $i ) => (int) $i->category_id === (int) $c->id && $match( $i ) );
		if ( ! $mine && ( $show || $q ) ) {
			continue;
		}
		$shown += count( $mine );
		echo '<section class="ui-sec cx-cat" style="--cc:' . esc_attr( c1904_cafe_cat_colour( $c->id ) ) . '"><div class="ui-sec__head"><h3><i class="cx-dot"></i>' . esc_html( $c->name ) . ' <small class="cafe-count">' . count( $mine ) . '</small></h3><a href="' . esc_url( c1904_staff_link( 'cafe_item', array( 'cat' => (int) $c->id ) ) ) . '">Add here</a></div>'; // phpcs:ignore
		echo '<div class="ui-list">';
		if ( ! $mine ) {
			echo '<p class="ui-fine">Nothing here yet.</p>';
		}
		foreach ( $mine as $it ) {
			c1904_cafe_manage_row( $it );
		}
		echo '</div></section>';
	}
	if ( $items && ! $shown && ( $show || $q ) ) {
		echo c1904_empty( 'tag', 'Nothing matches', 'Try another filter or search.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_staff_link( 'cafe_menu' ) ) . '">Show everything</a>' ); // phpcs:ignore
	}

	// Categories: rename, reorder, remove, add.
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Categories</h3></div><div class="ui-card cafe-cats">';
	foreach ( $cats as $i => $c ) {
		$count = count( array_filter( $items, fn( $x ) => (int) $x->category_id === (int) $c->id ) );
		echo '<div class="cafe-cat">';
		echo '<form method="post" class="cafe-cat__name" data-busy>' . c1904_s_nonce( 'cafe_cat_rename' ) . '<input type="hidden" name="cat_id" value="' . (int) $c->id . '"><input type="text" name="cat_name" value="' . esc_attr( $c->name ) . '" maxlength="80" aria-label="Category name" autocapitalize="words"><button class="ui-btn ui-btn--sm ui-btn--ghost">Rename</button></form>'; // phpcs:ignore
		echo '<div class="cafe-cat__acts">';
		foreach ( array( 'up' => array( 'Move up', $i > 0 ), 'down' => array( 'Move down', $i < count( $cats ) - 1 ) ) as $dir => $d ) {
			if ( $d[1] ) {
				echo '<form method="post" data-busy>' . c1904_s_nonce( 'cafe_cat_move' ) . '<input type="hidden" name="cat_id" value="' . (int) $c->id . '"><input type="hidden" name="dir" value="' . esc_attr( $dir ) . '"><button class="ui-iconbtn" aria-label="' . esc_attr( $d[0] . ' ' . $c->name ) . '">' . ( 'up' === $dir ? '&#8593;' : '&#8595;' ) . '</button></form>'; // phpcs:ignore
			}
		}
		echo '<form method="post" data-confirm="Remove the ' . esc_attr( $c->name ) . ' category and hide all ' . (int) $count . ' of its items from the menu? Past sales stay in the records." data-confirm-title="Remove category" data-confirm-ok="Remove" data-tone="danger">' . c1904_s_nonce( 'cafe_cat_remove' ) . '<input type="hidden" name="cat_id" value="' . (int) $c->id . '"><button class="ui-iconbtn" aria-label="Remove ' . esc_attr( $c->name ) . '">' . c1904_icon( 'trash' ) . '</button></form>'; // phpcs:ignore
		echo '</div></div>';
	}
	?>
		<form method="post" class="cafe-cat cafe-cat--add" data-busy>
			<?php echo c1904_s_nonce( 'cafe_cat_add' ); // phpcs:ignore ?>
			<input type="text" name="cat_name" required maxlength="80" placeholder="New category, e.g. Pastries" aria-label="New category" autocapitalize="words">
			<button class="ui-btn ui-btn--sm">Add</button>
		</form>
	</div></section>
	<?php
}

/** One product card: photo (tap to change), name, big price, status, quick price and availability. */
function c1904_cafe_manage_row( $it ) {
	$noprice = (int) $it->price < 1;
	$out     = (int) $it->sold_out;
	$state   = $noprice ? array( 'is-np', 'Needs a price' ) : ( $out ? array( 'is-out', 'Sold out' ) : array( 'is-sale', 'On sale' ) );
	?>
	<article class="cx-card <?php echo esc_attr( $state[0] ); ?>" style="--cc:<?php echo esc_attr( c1904_cafe_cat_colour( $it->category_id ) ); ?>">
		<div class="cx-card__main">
			<form method="post" enctype="multipart/form-data" class="cafe-photoform" data-busy>
				<?php echo c1904_s_nonce( 'cafe_item_photo' ); // phpcs:ignore ?>
				<input type="hidden" name="item_id" value="<?php echo (int) $it->id; ?>">
				<label class="cafe-photolabel" title="<?php echo empty( $it->photo_url ) ? 'Add a photo' : 'Change photo'; ?>"><?php echo c1904_cafe_thumb( $it, 'cafe-thumb cx-thumb' ); // phpcs:ignore ?><span class="cafe-cam" aria-hidden="true"><?php echo c1904_icon( 'plus' ); // phpcs:ignore ?></span><input type="file" name="photo" accept="image/*" onchange="this.form.submit()" aria-label="Upload a photo for <?php echo esc_attr( $it->name ); ?>"></label>
			</form>
			<a class="cx-card__body" href="<?php echo esc_url( c1904_staff_link( 'cafe_item', array( 'id' => $it->id ) ) ); ?>">
				<span class="cx-pill <?php echo esc_attr( $state[0] ); ?>"><?php echo esc_html( $state[1] ); ?></span>
				<b><?php echo esc_html( $it->name ); ?></b>
				<span class="cx-price"><?php echo $noprice ? 'No price yet' : esc_html( c1904_naira( $it->price ) ); ?></span>
				<?php if ( empty( $it->photo_url ) ) : ?><small>No photo yet. Tap the picture to add one.</small><?php endif; ?>
			</a>
		</div>
		<div class="cafe-acts">
			<form method="post" class="cafe-price" data-busy>
				<?php echo c1904_s_nonce( 'cafe_item_price' ); // phpcs:ignore ?>
				<input type="hidden" name="item_id" value="<?php echo (int) $it->id; ?>">
				<span class="cafe-price__n">&#8358;</span>
				<input type="number" name="price" min="1" step="50" inputmode="numeric" value="<?php echo $noprice ? '' : (int) $it->price; ?>" placeholder="Set price" aria-label="Price for <?php echo esc_attr( $it->name ); ?>">
				<button class="cx-btn cx-btn--sm">Save</button>
			</form>
			<?php if ( ! $noprice ) : ?>
			<form method="post" data-busy>
				<?php echo c1904_s_nonce( 'cafe_item_soldout' ); // phpcs:ignore ?>
				<input type="hidden" name="item_id" value="<?php echo (int) $it->id; ?>">
				<?php if ( ! $out ) : ?><input type="hidden" name="sold_out" value="1"><?php endif; ?>
				<button class="cx-btn cx-btn--sm cx-btn--ghost"><?php echo $out ? 'Back on sale' : 'Sold out'; ?></button>
			</form>
			<?php endif; ?>
		</div>
	</article>
	<?php
}

/* ---------- Payments (super admin) ---------- */

function c1904_staff_screen_cafe_pay() {
	if ( 'chowdeck' === ( $_GET['view'] ?? '' ) && function_exists( 'c1904_cd_dashboard' ) ) { // phpcs:ignore
		c1904_cd_dashboard(); // Chowdeck link (chowdeck.php).
		return;
	}
	if ( 'chowdeck_sales' === ( $_GET['view'] ?? '' ) && function_exists( 'c1904_cds_dashboard' ) ) { // phpcs:ignore
		c1904_cds_dashboard(); // Chowdeck sales (chowdeck-sales.php).
		return;
	}
	if ( 'gokada' === ( $_GET['view'] ?? '' ) && function_exists( 'c1904_gk_dashboard' ) ) { // phpcs:ignore
		c1904_gk_dashboard(); // Gokada delivery dashboard (cafe-gokada-dash.php).
		return;
	}
	$ps   = c1904_paystack_secret();
	$fw   = c1904_flw_secret();
	$cur  = c1904_gateway();
	$live = c1904_card_enabled() ? c1904_card_label() : '';
	$chip = fn( $on ) => '<em class="cafe-state' . ( $on ? ' is-on' : '' ) . '">' . ( $on ? 'Keys saved' : 'Not set up' ) . '</em>';
	?>
	<div class="cx-top"><div><span class="cx-eyebrow">Payments</span><h2>Card gateway</h2></div></div>
	<div class="cx-gwnow <?php echo $live ? 'is-on' : ''; ?>"><i></i><span><?php echo $live ? 'Customers pay by card through <b>' . esc_html( $live ) . '</b>.' : 'No gateway has keys yet, so card payment is off. Customers can still pay from their wallet.'; // phpcs:ignore ?></span></div>
	<form method="post" class="cx-gwform" data-busy autocomplete="off">
		<?php echo c1904_s_nonce( 'cafe_pay_save' ); // phpcs:ignore ?>
		<p class="ui-fine" style="margin:0 0 4px!important">Pick the gateway customers use for cafe orders and wallet top-ups, then paste its keys. If the chosen one has no keys, the other is used.</p>

		<div class="cx-gw">
			<label class="cx-gw__head"><input type="radio" name="gateway" value="paystack" <?php checked( 'paystack', $cur ); ?>><span class="cx-gw__mark">P</span><span class="cx-gw__name">Paystack<small>Cards, bank transfer, USSD</small></span><?php echo $chip( (bool) $ps ); // phpcs:ignore ?></label>
			<div class="cx-gw__body">
				<label class="ui-field"><span>Public key</span><input type="text" name="paystack_public" value="<?php echo esc_attr( (string) get_site_option( 'c1904_paystack_public', '' ) ); ?>" placeholder="pk_test_..." autocapitalize="none" autocomplete="off"></label>
				<label class="ui-field"><span>Secret key</span><input type="password" name="paystack_secret" autocomplete="new-password" placeholder="<?php echo $ps ? esc_attr( 'Saved (' . substr( $ps, 0, 8 ) . '…). Leave blank to keep.' ) : 'sk_test_...'; ?>"></label>
				<?php if ( $ps ) : ?><label class="ui-check"><input type="checkbox" name="clear_secret" value="1"><span>Remove the saved Paystack secret key</span></label><?php endif; ?>
				<p class="cx-hook"><span>Webhook URL</span><code><?php echo esc_html( c1904_app_url( '/wp-json/c1904/v1/paystack-webhook' ) ); ?></code></p>
			</div>
		</div>

		<div class="cx-gw">
			<label class="cx-gw__head"><input type="radio" name="gateway" value="flutterwave" <?php checked( 'flutterwave', $cur ); ?>><span class="cx-gw__mark is-fw">F</span><span class="cx-gw__name">Flutterwave<small>Cards, bank transfer, USSD</small></span><?php echo $chip( (bool) $fw ); // phpcs:ignore ?></label>
			<div class="cx-gw__body">
				<label class="ui-field"><span>Secret key</span><input type="password" name="flw_secret" autocomplete="new-password" placeholder="<?php echo $fw ? esc_attr( 'Saved (' . substr( $fw, 0, 8 ) . '…). Leave blank to keep.' ) : 'FLWSECK_TEST-...'; ?>"></label>
				<label class="ui-field"><span>Webhook secret hash</span><input type="password" name="flw_hash" autocomplete="new-password" placeholder="<?php echo c1904_flw_hash() ? 'Saved. Leave blank to keep.' : 'The hash you set in Flutterwave'; ?>"></label>
				<?php if ( $fw ) : ?><label class="ui-check"><input type="checkbox" name="clear_flw" value="1"><span>Remove the saved Flutterwave keys</span></label><?php endif; ?>
				<p class="cx-hook"><span>Webhook URL</span><code><?php echo esc_html( c1904_app_url( '/wp-json/c1904/v1/flutterwave-webhook' ) ); ?></code></p>
				<p class="ui-fine" style="margin:0!important">In Flutterwave (Settings, Webhooks) pick any secret hash and type the same one above.</p>
			</div>
		</div>

		<p class="ui-fine" style="margin:0!important">Use test keys first. Saved secrets are never shown again, only their first 8 characters.</p>
		<button class="cx-btn cx-btn--block" type="submit">Save payment settings</button>
	</form>
	<?php
	if ( function_exists( 'c1904_gk_dash_link' ) ) {
		echo '<a class="gk-entry" href="' . esc_url( c1904_gk_dash_link() ) . '"><span class="gk-logo" aria-hidden="true">G</span><span><b>Gokada delivery</b><small>' . ( c1904_gk_on() && get_site_option( 'c1904_gk_on', 0 ) ? 'On' : 'Off' ) . ' · ' . ( c1904_gk_sandbox() ? 'sandbox' : 'live' ) . ' · wallet, rides, test lab, settings</small></span><i aria-hidden="true">→</i></a>'; // phpcs:ignore
	}
}

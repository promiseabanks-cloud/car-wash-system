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

/** Active items that sit in an active category. */
function c1904_cafe_menu_rows() {
	$ids = array();
	foreach ( c1904_cafe_categories() as $c ) {
		$ids[ (int) $c->id ] = true;
	}
	return array_values( array_filter( c1904_cafe_items(), fn( $i ) => isset( $ids[ (int) $i->category_id ] ) ) );
}

/** Menu counters and shortcuts for the top of the cafe dashboard. */
function c1904_cafe_glance() {
	$n    = c1904_cafe_counts();
	$tile = function ( $label, $count, $show, $note = '' ) {
		return '<a class="ui-stat cafe-glance" href="' . esc_url( c1904_staff_link( 'cafe_menu', array( 'show' => $show ) ) ) . '"><span>' . esc_html( $label ) . '</span><b data-count="' . (int) $count . '">' . (int) $count . '</b>' . ( $note ? '<small>' . esc_html( $note ) . '</small>' : '' ) . '</a>'; // phpcs:ignore
	};
	echo '<section class="ui-sec cafe-gl"><div class="ui-sec__head"><h3>Your menu</h3><a href="' . esc_url( c1904_staff_link( 'cafe_menu' ) ) . '">Manage</a></div><div class="ui-stats">'; // phpcs:ignore
	echo $tile( 'Products', $n['all'], '', $n['photos'] . ' with photos' ); // phpcs:ignore
	echo $tile( 'On sale', $n['sale'], 'sale', 'Customers can order' ); // phpcs:ignore
	echo $tile( 'Sold out', $n['out'], 'out', 'Hidden from ordering' ); // phpcs:ignore
	echo $tile( 'No price yet', $n['noprice'], 'noprice', $n['noprice'] ? 'Tap to set prices' : 'All priced' ); // phpcs:ignore
	echo '</div><div class="cafe-quick"><a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_staff_link( 'cafe_item' ) ) . '">' . c1904_icon( 'plus' ) . 'Add a product</a>'; // phpcs:ignore
	if ( current_user_can( 'manage_network_options' ) ) {
		echo '<a class="ui-btn ui-btn--sm ui-btn--ghost" href="' . esc_url( c1904_staff_link( 'cafe_pay' ) ) . '">' . c1904_icon( 'wallet' ) . 'Payments</a>'; // phpcs:ignore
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

	echo '<a class="ui-btn ui-btn--block" href="' . esc_url( c1904_staff_link( 'cafe_item' ) ) . '">' . c1904_icon( 'plus' ) . 'Add a product</a>'; // phpcs:ignore

	// Counters double as filters.
	$tiles = array( '' => array( 'Products', $n['all'] ), 'sale' => array( 'On sale', $n['sale'] ), 'out' => array( 'Sold out', $n['out'] ), 'noprice' => array( 'No price', $n['noprice'] ) );
	echo '<div class="cafe-filters">';
	foreach ( $tiles as $k => $t ) {
		echo '<a class="cafe-fchip' . ( $show === $k ? ' is-on' : '' ) . '" href="' . $link( array( 'show' => $k ) ) . '"><b>' . (int) $t[1] . '</b><span>' . esc_html( $t[0] ) . '</span></a>'; // phpcs:ignore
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
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>' . esc_html( $c->name ) . ' <small class="cafe-count">' . count( $mine ) . '</small></h3><a href="' . esc_url( c1904_staff_link( 'cafe_item', array( 'cat' => (int) $c->id ) ) ) . '">Add here</a></div>'; // phpcs:ignore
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

/** One product row: photo (tap to change), name, quick price, availability. */
function c1904_cafe_manage_row( $it ) {
	$noprice = (int) $it->price < 1;
	$out     = (int) $it->sold_out;
	?>
	<div class="ui-item cafe-row cafe-mrow<?php echo $out && ! $noprice ? ' is-out' : ''; ?>">
		<form method="post" enctype="multipart/form-data" class="cafe-photoform" data-busy>
			<?php echo c1904_s_nonce( 'cafe_item_photo' ); // phpcs:ignore ?>
			<input type="hidden" name="item_id" value="<?php echo (int) $it->id; ?>">
			<label class="cafe-photolabel" title="Change photo"><?php echo c1904_cafe_thumb( $it ); // phpcs:ignore ?><span class="cafe-cam" aria-hidden="true"><?php echo c1904_icon( 'plus' ); // phpcs:ignore ?></span><input type="file" name="photo" accept="image/*" onchange="this.form.submit()" aria-label="Upload a photo for <?php echo esc_attr( $it->name ); ?>"></label>
		</form>
		<a class="ui-item__body" href="<?php echo esc_url( c1904_staff_link( 'cafe_item', array( 'id' => $it->id ) ) ); ?>">
			<b><?php echo esc_html( $it->name ); ?></b>
			<small><?php echo $noprice ? 'No price yet' : esc_html( c1904_naira( $it->price ) ); ?><?php echo $out && ! $noprice ? ' · sold out' : ''; ?><?php echo empty( $it->photo_url ) ? ' · no photo' : ''; ?></small>
		</a>
		<div class="cafe-acts">
			<form method="post" class="cafe-price" data-busy>
				<?php echo c1904_s_nonce( 'cafe_item_price' ); // phpcs:ignore ?>
				<input type="hidden" name="item_id" value="<?php echo (int) $it->id; ?>">
				<span class="cafe-price__n">&#8358;</span>
				<input type="number" name="price" min="1" step="50" inputmode="numeric" value="<?php echo $noprice ? '' : (int) $it->price; ?>" placeholder="Price" aria-label="Price for <?php echo esc_attr( $it->name ); ?>">
				<button class="ui-btn ui-btn--sm">Save</button>
			</form>
			<?php if ( ! $noprice ) : ?>
			<form method="post" data-busy>
				<?php echo c1904_s_nonce( 'cafe_item_soldout' ); // phpcs:ignore ?>
				<input type="hidden" name="item_id" value="<?php echo (int) $it->id; ?>">
				<?php if ( ! $out ) : ?><input type="hidden" name="sold_out" value="1"><?php endif; ?>
				<button class="ui-btn ui-btn--sm ui-btn--ghost"><?php echo $out ? 'Back on sale' : 'Sold out'; ?></button>
			</form>
			<?php endif; ?>
		</div>
	</div>
	<?php
}

/* ---------- Payments (super admin) ---------- */

function c1904_staff_screen_cafe_pay() {
	$ps  = c1904_paystack_secret();
	$fw  = c1904_flw_secret();
	$act = c1904_card_enabled() ? c1904_card_label() : '';
	$chip = fn( $on ) => '<em class="cafe-state' . ( $on ? ' is-on' : '' ) . '">' . ( $on ? 'Keys saved' : 'Not set' ) . '</em>';
	?>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Card payments</h3></div>
		<p class="ui-fine" style="margin-top:0!important">Customers pay for cafe orders and wallet top-ups by card, bank or USSD through the gateway chosen here. <?php echo $act ? 'Right now: <b>' . esc_html( $act ) . '</b>.' : 'No gateway has keys yet, so card payment stays off.'; // phpcs:ignore ?></p>
		<form method="post" class="ui-card ui-form" data-busy autocomplete="off">
			<?php echo c1904_s_nonce( 'cafe_pay_save' ); // phpcs:ignore ?>
			<label class="ui-field"><span>Gateway customers use</span><select name="gateway"><option value="paystack" <?php selected( 'paystack', c1904_gateway() ); ?>>Paystack</option><option value="flutterwave" <?php selected( 'flutterwave', c1904_gateway() ); ?>>Flutterwave</option></select></label>

			<h4 class="cafe-h4">Paystack <?php echo $chip( (bool) $ps ); // phpcs:ignore ?></h4>
			<label class="ui-field"><span>Public key</span><input type="text" name="paystack_public" value="<?php echo esc_attr( (string) get_site_option( 'c1904_paystack_public', '' ) ); ?>" placeholder="pk_test_..." autocapitalize="none" autocomplete="off"></label>
			<label class="ui-field"><span>Secret key</span><input type="password" name="paystack_secret" autocomplete="new-password" placeholder="<?php echo $ps ? esc_attr( 'Saved (' . substr( $ps, 0, 8 ) . '…). Leave blank to keep.' ) : 'sk_test_...'; ?>"></label>
			<?php if ( $ps ) : ?><label class="ui-check"><input type="checkbox" name="clear_secret" value="1"><span>Remove the saved Paystack secret key</span></label><?php endif; ?>
			<p class="ui-fine" style="margin-top:0!important">Paystack webhook URL: <code><?php echo esc_html( c1904_app_url( '/wp-json/c1904/v1/paystack-webhook' ) ); ?></code></p>

			<h4 class="cafe-h4">Flutterwave <?php echo $chip( (bool) $fw ); // phpcs:ignore ?></h4>
			<label class="ui-field"><span>Secret key</span><input type="password" name="flw_secret" autocomplete="new-password" placeholder="<?php echo $fw ? esc_attr( 'Saved (' . substr( $fw, 0, 8 ) . '…). Leave blank to keep.' ) : 'FLWSECK_TEST-...'; ?>"></label>
			<label class="ui-field"><span>Webhook secret hash</span><input type="password" name="flw_hash" autocomplete="new-password" placeholder="<?php echo c1904_flw_hash() ? 'Saved. Leave blank to keep.' : 'The hash you set in Flutterwave'; ?>"></label>
			<?php if ( $fw ) : ?><label class="ui-check"><input type="checkbox" name="clear_flw" value="1"><span>Remove the saved Flutterwave keys</span></label><?php endif; ?>
			<p class="ui-fine" style="margin-top:0!important">Flutterwave webhook URL: <code><?php echo esc_html( c1904_app_url( '/wp-json/c1904/v1/flutterwave-webhook' ) ); ?></code>. Pick any secret hash in Flutterwave (Settings, Webhooks) and type the same one here.</p>

			<p class="ui-fine" style="margin-top:0!important">Use test keys first. Saved secrets are never shown again, only their first 8 characters. If the chosen gateway has no key, the other one is used.</p>
			<button class="ui-btn ui-btn--block" type="submit">Save payment settings</button>
		</form>
	</section>
	<?php
}

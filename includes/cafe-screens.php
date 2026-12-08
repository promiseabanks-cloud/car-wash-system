<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* Screens for the 1904 Cafe (0.13.0). Logic and form handling live in cafe.php. */

/** Round photo or cup placeholder for a menu item. */
function c1904_cafe_thumb( $it, $class = 'cafe-thumb' ) {
	if ( ! empty( $it->photo_url ) ) {
		return '<span class="' . esc_attr( $class ) . '"><img src="' . esc_url( $it->photo_url ) . '" alt="" loading="lazy" decoding="async"></span>';
	}
	return '<span class="' . esc_attr( $class ) . ' is-none">' . c1904_icon( 'cup' ) . '</span>';
}

/* ---------- Counter ---------- */

function c1904_staff_screen_cafe() {
	$menu = c1904_cafe_menu();
	$me   = get_current_user_id();
	$mine = array_filter( c1904_cafe_orders_between( c1904_today(), c1904_today() ), fn( $o ) => 'OK' === $o->status && (int) $o->cashier_id === (int) $me );
	$sum  = array_sum( array_map( fn( $o ) => (int) $o->amount, $mine ) );

	if ( ! $menu ) {
		echo c1904_empty( 'cup', 'The menu is empty', 'Add the cafe items and prices first, then orders can be taken here.', current_user_can( 'c1904_manage' ) ? '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_staff_link( 'cafe_menu' ) ) . '">Set up the menu</a>' : '' ); // phpcs:ignore
		return;
	}
	?>
	<form method="post" id="cafe-form" class="cafe" autocomplete="off" data-cafe>
		<?php echo c1904_s_nonce( 'cafe_sale' ); // phpcs:ignore ?>
		<input type="hidden" name="cart" value="{}" data-cafe-cart>
		<input type="hidden" name="order_key" value="<?php echo esc_attr( wp_generate_password( 24, false ) ); ?>">
		<input type="hidden" name="customer_id" value="0" data-cafe-customer-id>

		<input type="hidden" name="screen_code" value="" data-cafe-screen-code>
		<div class="cafe-left">
		<p class="cafe-mine"><span><b><?php echo count( $mine ); ?></b> <?php echo 1 === count( $mine ) ? 'order' : 'orders'; ?> by you today · <b><?php echo esc_html( c1904_naira( $sum ) ); ?></b></span><a class="cafe-link" href="<?php echo esc_url( c1904_staff_link( 'cafe_screen' ) ); ?>" data-cafe-screen-chip><?php echo c1904_icon( 'monitor' ); // phpcs:ignore ?><span>Customer screen: not linked</span></a></p>

		<div class="cafe-bar">
			<label class="ui-search"><?php echo c1904_icon( 'search' ); // phpcs:ignore ?><input type="search" placeholder="Find an item" aria-label="Find an item" data-cafe-search></label>
		</div>
		<div class="ui-hscroll cafe-cats" role="tablist" aria-label="Menu categories">
			<button type="button" class="ui-chip is-on" data-cafe-cat="0">All</button>
			<?php foreach ( $menu as $g ) : ?>
				<button type="button" class="ui-chip" data-cafe-cat="<?php echo (int) $g['cat']->id; ?>"><?php echo esc_html( $g['cat']->name ); ?></button>
			<?php endforeach; ?>
		</div>

		<?php foreach ( $menu as $g ) : ?>
			<section class="cafe-group" data-cafe-group="<?php echo (int) $g['cat']->id; ?>">
				<h3 class="cafe-group__t"><?php echo esc_html( $g['cat']->name ); ?></h3>
				<div class="cafe-grid">
					<?php foreach ( $g['items'] as $it ) : ?>
						<button type="button" class="cafe-tile<?php echo (int) $it->sold_out ? ' is-out' : ''; ?>" data-cafe-item="<?php echo (int) $it->id; ?>" data-name="<?php echo esc_attr( $it->name ); ?>" data-price="<?php echo (int) $it->price; ?>" <?php echo (int) $it->sold_out ? 'disabled' : ''; ?>>
							<?php echo c1904_cafe_thumb( $it ); // phpcs:ignore ?>
							<span class="cafe-tile__name"><?php echo esc_html( $it->name ); ?></span>
							<span class="cafe-tile__price"><?php echo esc_html( c1904_naira( $it->price ) ); ?></span>
							<?php if ( (int) $it->sold_out ) : ?><em class="cafe-tile__tag">Sold out</em><?php else : ?><em class="cafe-tile__qty" hidden data-qty></em><?php endif; ?>
						</button>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endforeach; ?>
		<p class="ui-fine cafe-none" data-cafe-none hidden>No item matches that.</p>
		</div>

		<div class="ui-dock cafe-dock" data-cafe-dock>
			<div class="ui-dock__sum"><small data-cafe-count>Tap items to start</small><b data-cafe-total>₦0</b></div>
			<button type="button" class="ui-btn" data-cafe-open disabled>Review order</button>
		</div>

		<div class="cafe-sheet" data-cafe-sheet hidden>
			<div class="cafe-sheet__scrim" data-cafe-close></div>
			<div class="cafe-sheet__panel" role="dialog" aria-modal="true" aria-label="Current order">
				<div class="cafe-sheet__head"><b>Current order</b><button type="button" class="ui-iconbtn" data-cafe-close aria-label="Close"><?php echo c1904_icon( 'close' ); // phpcs:ignore ?></button></div>
				<div class="cafe-lines" data-cafe-lines></div>
				<div class="cafe-total"><span>Total</span><b data-cafe-total2>₦0</b></div>

				<div class="cafe-pay">
					<span class="cafe-pay__t">Paid by</span>
					<div class="ui-pay" role="radiogroup" aria-label="Payment">
						<?php foreach ( array( 'CASH' => array( 'Cash', 'wallet' ), 'POS' => array( 'POS', 'tag' ), 'TRANSFER' => array( 'Transfer', 'phone' ), 'WALLET' => array( 'Wallet', 'user' ) ) as $k => $p ) : ?>
							<label class="ui-paybtn"><input type="radio" name="payment_method" value="<?php echo esc_attr( $k ); ?>" <?php checked( 'CASH', $k ); ?> required><span><?php echo c1904_icon( $p[1] ); // phpcs:ignore ?><?php echo esc_html( $p[0] ); ?></span></label>
						<?php endforeach; ?>
					</div>
					<p class="cafe-cash" data-cafe-cash-box>
						<label class="ui-field"><span>Cash given <small>optional, to work out change</small></span><input type="number" inputmode="numeric" min="0" step="50" data-cafe-given placeholder="₦"></label>
						<span class="cafe-change" data-cafe-change hidden></span>
					</p>
					<div class="cafe-wallet" data-cafe-wallet hidden>
						<div class="ui-lookup">
							<label class="ui-search"><?php echo c1904_icon( 'search' ); // phpcs:ignore ?><input type="search" placeholder="Customer name, phone or 1904-ID" data-suggest="customer" data-suggest-empty="No customer matches yet." data-cafe-lookup aria-label="Find the customer paying from their wallet"></label>
							<div class="ui-chosen" data-cafe-chosen hidden></div>
						</div>
						<p class="ui-fine" data-cafe-wallet-hint>Search for the customer to charge their wallet.</p>
					</div>
				</div>

				<label class="ui-field"><span>Note <small>optional</small></span><input type="text" name="note" maxlength="200" placeholder="e.g. no sugar, take away"></label>

				<div class="cafe-sheet__go">
					<button type="button" class="ui-btn ui-btn--ghost" data-cafe-clear>Clear</button>
					<button type="submit" class="ui-btn" data-cafe-charge>Take payment</button>
				</div>
			</div>
		</div>
	</form>
	<?php
}

/* ---------- Receipt ---------- */

function c1904_staff_screen_cafe_receipt() {
	$o = c1904_cafe_get_order( (int) ( $_GET['id'] ?? 0 ) );
	if ( ! $o ) {
		echo c1904_empty( 'receipt', 'Receipt not found', '', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_staff_link( 'cafe' ) ) . '">Back to the counter</a>' ); // phpcs:ignore
		return;
	}
	$void = 'VOID' === $o->status;
	$new  = ! empty( $_GET['new'] );
	$wa   = c1904_cafe_whatsapp_url( $o );
	$cust = $o->customer_id ? get_userdata( $o->customer_id ) : null;
	if ( $new ) {
		echo '<p class="cafe-done no-print">' . c1904_icon( 'check' ) . '<span><b>' . esc_html( c1904_naira( $o->amount ) ) . ' received</b> · ' . esc_html( c1904_label( c1904_payment_labels(), $o->payment_method ) ) . ( 'WALLET' === $o->payment_method && $cust ? ' · wallet left ' . esc_html( c1904_naira( c1904_wallet_balance( $cust->ID ) ) ) : '' ) . '</span></p>'; // phpcs:ignore
	}
	?>
	<article class="cafe-receipt" id="cafe-receipt">
		<header>
			<b class="cafe-receipt__brand">1904 CAFE</b>
			<span><?php echo esc_html( c1904_cafe_address() ); ?></span>
			<span><?php echo esc_html( c1904_business()['phone'] ); ?></span>
		</header>
		<div class="cafe-receipt__meta">
			<span>Receipt <b><?php echo esc_html( c1904_cafe_receipt_no( $o ) ); ?></b></span>
			<span><?php echo esc_html( mysql2date( 'j M Y, g:i a', $o->created_at ) ); ?></span>
			<span>Served by <?php echo esc_html( $o->cashier_name ); ?></span>
			<?php if ( $o->customer_name ) : ?><span>Customer <?php echo esc_html( $o->customer_name ); ?></span><?php endif; ?>
		</div>
		<table class="cafe-receipt__lines">
			<?php foreach ( c1904_cafe_lines( $o ) as $l ) : ?>
				<tr><td class="q"><?php echo (int) $l['qty']; ?> ×</td><td><?php echo esc_html( $l['name'] ); ?><?php if ( (int) $l['qty'] > 1 ) : ?><small><?php echo esc_html( c1904_naira( $l['price'] ) ); ?> each</small><?php endif; ?></td><td class="p"><?php echo esc_html( c1904_naira( $l['line'] ) ); ?></td></tr>
			<?php endforeach; ?>
		</table>
		<div class="cafe-receipt__total"><span>TOTAL</span><b><?php echo esc_html( c1904_naira( $o->amount ) ); ?></b></div>
		<div class="cafe-receipt__pay"><span>Paid by</span><b><?php echo esc_html( c1904_label( c1904_payment_labels(), $o->payment_method ) ); ?></b></div>
		<?php if ( $o->note ) : ?><p class="cafe-receipt__note">Note: <?php echo esc_html( $o->note ); ?></p><?php endif; ?>
		<?php if ( $void ) : ?><p class="cafe-receipt__void">VOIDED<?php echo $o->void_reason ? ' · ' . esc_html( $o->void_reason ) : ''; ?></p><?php endif; ?>
		<footer>
			<span>Thank you for visiting 1904!</span>
			<span><?php echo esc_html( c1904_business()['site'] ); ?></span>
		</footer>
	</article>

	<div class="cafe-actions no-print">
		<button type="button" class="ui-btn ui-btn--block" data-cafe-print><?php echo c1904_icon( 'receipt' ); // phpcs:ignore ?>Print receipt</button>
		<a class="ui-btn ui-btn--ghost ui-btn--block" href="<?php echo esc_url( $wa ); ?>" target="_blank" rel="noopener" data-cafe-wa data-wa-text="<?php echo esc_attr( rawurlencode( c1904_cafe_receipt_text( $o ) ) ); ?>"><?php echo c1904_icon( 'phone' ); // phpcs:ignore ?>Send on WhatsApp</a>
		<label class="ui-field cafe-wa-phone"><span>Customer's WhatsApp number <small>optional, saves picking the chat</small></span><input type="tel" inputmode="tel" placeholder="0803 000 0000" data-cafe-wa-phone></label>
		<form method="post" class="cafe-email" data-busy>
			<?php echo c1904_s_nonce( 'cafe_email_receipt' ); // phpcs:ignore ?>
			<input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
			<label class="ui-field"><span>Email the receipt</span><input type="email" name="email" required placeholder="customer@example.com" value="<?php echo esc_attr( $cust ? $cust->user_email : '' ); ?>"></label>
			<button class="ui-btn ui-btn--ghost"><?php echo c1904_icon( 'mail' ); // phpcs:ignore ?>Send</button>
		</form>
		<a class="ui-btn ui-btn--block" href="<?php echo esc_url( c1904_staff_link( 'cafe' ) ); ?>"><?php echo c1904_icon( 'plus' ); // phpcs:ignore ?>New order</a>
	</div>
	<?php
}

/* ---------- Menu manager ---------- */

function c1904_staff_screen_cafe_menu() {
	$cats  = c1904_cafe_categories();
	$items = c1904_cafe_items();
	echo '<a class="ui-btn ui-btn--block" href="' . esc_url( c1904_staff_link( 'cafe_item' ) ) . '">' . c1904_icon( 'plus' ) . 'Add a menu item</a>'; // phpcs:ignore
	if ( ! $items ) {
		echo c1904_empty( 'cup', 'No items yet', 'Add your first item with a name, price and photo. Categories are ready below.' ); // phpcs:ignore
	}
	foreach ( $cats as $c ) {
		$mine = array_filter( $items, fn( $i ) => (int) $i->category_id === (int) $c->id );
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>' . esc_html( $c->name ) . ' <small class="cafe-count">' . count( $mine ) . '</small></h3>';
		echo '<form method="post" data-confirm="Remove the ' . esc_attr( $c->name ) . ' category and hide all ' . count( $mine ) . ' of its items from the menu? Past sales stay in the records." data-confirm-title="Remove category" data-confirm-ok="Remove" data-tone="danger">' . c1904_s_nonce( 'cafe_cat_remove' ) . '<input type="hidden" name="cat_id" value="' . (int) $c->id . '"><button class="ui-iconbtn" aria-label="Remove ' . esc_attr( $c->name ) . '">' . c1904_icon( 'trash' ) . '</button></form></div>'; // phpcs:ignore
		echo '<div class="ui-list">';
		if ( ! $mine ) {
			echo '<p class="ui-fine">Nothing here yet.</p>';
		}
		foreach ( $mine as $it ) {
			?>
			<div class="ui-item cafe-row<?php echo (int) $it->sold_out ? ' is-out' : ''; ?>">
				<?php echo c1904_cafe_thumb( $it ); // phpcs:ignore ?>
				<a class="ui-item__body" href="<?php echo esc_url( c1904_staff_link( 'cafe_item', array( 'id' => $it->id ) ) ); ?>"><b><?php echo esc_html( $it->name ); ?></b><small><?php echo esc_html( c1904_naira( $it->price ) . ( (int) $it->sold_out ? ' · sold out' : '' ) ); ?></small></a>
				<form method="post" data-busy>
					<?php echo c1904_s_nonce( 'cafe_item_soldout' ); // phpcs:ignore ?>
					<input type="hidden" name="item_id" value="<?php echo (int) $it->id; ?>">
					<?php if ( ! (int) $it->sold_out ) : ?><input type="hidden" name="sold_out" value="1"><?php endif; ?>
					<button class="ui-btn ui-btn--sm ui-btn--ghost"><?php echo (int) $it->sold_out ? 'Back on sale' : 'Sold out'; ?></button>
				</form>
			</div>
			<?php
		}
		echo '</div></section>';
	}
	?>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Add a category</h3></div>
		<form method="post" class="ui-card ui-form" data-busy>
			<?php echo c1904_s_nonce( 'cafe_cat_add' ); // phpcs:ignore ?>
			<label class="ui-field"><span>Name</span><input type="text" name="cat_name" required maxlength="80" placeholder="e.g. Pastries" autocapitalize="words"></label>
			<button class="ui-btn ui-btn--block">Add category</button>
		</form>
	</section>
	<?php
}

/** Add or edit one menu item. */
function c1904_staff_screen_cafe_item() {
	$id  = (int) ( $_GET['id'] ?? 0 );
	$it  = $id ? c1904_cafe_item( $id ) : null;
	if ( $id && ( ! $it || ! (int) $it->active ) ) {
		echo c1904_empty( 'cup', 'Item not found', '', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_staff_link( 'cafe_menu' ) ) . '">Back to the menu</a>' ); // phpcs:ignore
		return;
	}
	$p = ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && ! empty( $_POST['c1904_staff_action'] ) ) ? wp_unslash( $_POST ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
	$v = array(
		'name'        => $p['name'] ?? ( $it->name ?? '' ),
		'category_id' => (int) ( $p['category_id'] ?? ( $it->category_id ?? ( $_GET['cat'] ?? 0 ) ) ), // phpcs:ignore
		'price'       => $p['price'] ?? ( $it->price ?? '' ),
		'description' => $p['description'] ?? ( $it->description ?? '' ),
		'sold_out'    => $p ? ! empty( $p['sold_out'] ) : ! empty( $it->sold_out ),
		'prep'        => $p['prep_minutes'] ?? ( ( $it->prep_minutes ?? 0 ) > 0 ? $it->prep_minutes : '' ),
		'ready_now'   => $p ? ! empty( $p['ready_now'] ) : ( (int) ( $it->prep_minutes ?? 0 ) < 0 ),
	);
	?>
	<form method="post" enctype="multipart/form-data" class="ui-card ui-form cafe-itemform" data-busy>
		<?php echo c1904_s_nonce( 'cafe_item_save' ); // phpcs:ignore ?>
		<input type="hidden" name="item_id" value="<?php echo (int) $id; ?>">
		<label class="ui-field"><span>Name</span><input type="text" name="name" required maxlength="120" value="<?php echo esc_attr( $v['name'] ); ?>" placeholder="e.g. Iced latte" autocapitalize="words"></label>
		<div class="ui-row2">
			<label class="ui-field"><span>Category</span>
				<select name="category_id" required>
					<option value="">Choose</option>
					<?php foreach ( c1904_cafe_categories() as $c ) : ?>
						<option value="<?php echo (int) $c->id; ?>" <?php selected( (int) $v['category_id'], (int) $c->id ); ?>><?php echo esc_html( $c->name ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="ui-field"><span>Price (₦)</span><input type="number" name="price" required min="1" step="50" inputmode="numeric" value="<?php echo esc_attr( $v['price'] ); ?>"></label>
		</div>
		<label class="ui-field"><span>Short description <small>optional</small></span><input type="text" name="description" maxlength="255" value="<?php echo esc_attr( $v['description'] ); ?>" placeholder="e.g. Double shot, cold milk, ice"></label>

		<label class="ui-field"><span>Preparation time (minutes) <small>for online orders, blank = <?php echo (int) c1904_co_default_prep(); ?> (made to order)</small></span><input type="number" name="prep_minutes" min="0" max="180" step="1" inputmode="numeric" value="<?php echo esc_attr( $v['prep'] ); ?>" placeholder="<?php echo (int) c1904_co_default_prep(); ?>"></label>

		<label class="ui-check"><input type="checkbox" name="ready_now" value="1" <?php checked( $v['ready_now'] ); ?>><span>Ready now, kept on the shelf (not made to order), e.g. pastries</span></label>

		<div class="ui-field">
			<span>Photo <small>optional, shown on the counter tile</small></span>
			<?php if ( $it && $it->photo_url ) : ?>
				<div class="cafe-photo"><?php echo c1904_cafe_thumb( $it, 'cafe-thumb cafe-thumb--lg' ); // phpcs:ignore ?><label class="ui-check"><input type="checkbox" name="remove_photo" value="1"><span>Remove this photo</span></label></div>
			<?php endif; ?>
			<input type="file" name="photo" accept="image/*" class="cafe-file">
		</div>
		<label class="ui-check"><input type="checkbox" name="sold_out" value="1" <?php checked( $v['sold_out'] ); ?>><span>Sold out for now</span></label>
		<button class="ui-btn ui-btn--block"><?php echo $it ? 'Save item' : 'Add to menu'; ?></button>
	</form>
	<?php
	if ( $it ) {
		echo '<form method="post" class="cafe-remove" data-confirm="Remove ' . esc_attr( $it->name ) . ' from the menu? Past sales stay in the records." data-confirm-title="Remove item" data-confirm-ok="Remove" data-tone="danger">' . c1904_s_nonce( 'cafe_item_remove' ) . '<input type="hidden" name="item_id" value="' . (int) $it->id . '"><button class="ui-btn ui-btn--ghost ui-btn--block">' . c1904_icon( 'trash' ) . 'Remove from menu</button></form>'; // phpcs:ignore
	}
}

/* ---------- Sales records ---------- */

function c1904_staff_screen_cafe_sales() {
	$today  = c1904_today();
	$ranges = array(
		'Today'      => array( $today, $today ),
		'This week'  => array( gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $today ) ) ), $today ),
		'This month' => array( gmdate( 'Y-m-01', strtotime( $today ) ), $today ),
		'Last month' => array( gmdate( 'Y-m-01', strtotime( 'first day of last month', strtotime( $today ) ) ), gmdate( 'Y-m-t', strtotime( 'first day of last month', strtotime( $today ) ) ) ),
	);
	$from = sanitize_text_field( wp_unslash( $_GET['from'] ?? $today ) );
	$to   = sanitize_text_field( wp_unslash( $_GET['to'] ?? $today ) );
	echo '<div class="ui-hscroll ui-ranges">';
	foreach ( $ranges as $l => $r ) {
		echo '<a class="ui-chip ' . ( $r[0] === $from && $r[1] === $to ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'cafe_sales', array( 'from' => $r[0], 'to' => $r[1] ) ) ) . '">' . esc_html( $l ) . '</a>';
	}
	echo '</div><form method="get" class="ui-daterange"><input type="hidden" name="tab" value="cafe_sales"><label class="ui-field"><span>From</span><input type="date" name="from" value="' . esc_attr( $from ) . '"></label><label class="ui-field"><span>To</span><input type="date" name="to" value="' . esc_attr( $to ) . '"></label><button class="ui-btn ui-btn--sm">Show</button></form>'; // phpcs:ignore

	$orders = c1904_cafe_orders_between( $from, $to );
	$t      = c1904_cafe_totals( $orders );
	echo '<div class="ui-stats"><div class="ui-stat ui-stat--hero"><span>Total</span><b data-count="' . (int) $t['total'] . '">' . esc_html( c1904_naira( $t['total'] ) ) . '</b><small>' . (int) $t['orders'] . ' ' . ( 1 === $t['orders'] ? 'order' : 'orders' ) . ' · ' . (int) $t['items'] . ' items</small></div>'; // phpcs:ignore
	foreach ( c1904_payment_methods() as $k => $l ) {
		echo '<div class="ui-stat"><span>' . esc_html( str_replace( array( 'Customer wallet', 'POS / Card', 'Bank transfer' ), array( 'Wallet', 'POS', 'Transfer' ), $l ) ) . '</span><b data-count="' . (int) ( $t['by_method'][ $k ] ?? 0 ) . '">' . esc_html( c1904_naira( $t['by_method'][ $k ] ?? 0 ) ) . '</b></div>'; // phpcs:ignore
	}
	echo '</div>';

	if ( $t['by_item'] ) {
		$max = max( array_column( $t['by_item'], 1 ) );
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Best sellers</h3></div><div class="ui-card ui-bars">';
		foreach ( array_slice( $t['by_item'], 0, 10, true ) as $name => $v ) {
			echo '<div class="ui-bar"><span>' . esc_html( $name ) . ' <small>× ' . (int) $v[0] . '</small></span><b>' . esc_html( c1904_naira( $v[1] ) ) . '</b><i style="width:' . esc_attr( max( 3, round( $v[1] / max( 1, $max ) * 100 ) ) ) . '%"></i></div>'; // phpcs:ignore
		}
		echo '</div></section>';
	}
	if ( $t['by_cashier'] ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>By cashier</h3></div><div class="ui-list">';
		foreach ( $t['by_cashier'] as $name => $v ) {
			echo '<div class="ui-item">' . c1904_icon( 'user' ) . '<span class="ui-item__body"><b>' . esc_html( $name ) . '</b><small>' . (int) $v[0] . ' ' . ( 1 === $v[0] ? 'order' : 'orders' ) . '</small></span><b>' . esc_html( c1904_naira( $v[1] ) ) . '</b></div>'; // phpcs:ignore
		}
		echo '</div></section>';
	}

	echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( add_query_arg( array( 'c1904_cafe_csv' => 1, 'from' => $from, 'to' => $to, '_c1904' => wp_create_nonce( 'c1904_cafe_csv' ) ), home_url( '/' ) ) ) . '">' . c1904_icon( 'download' ) . 'Download for Excel (CSV)</a>'; // phpcs:ignore

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>All orders</h3></div>';
	c1904_cafe_order_list( $orders, true );
	echo '</section>';
}

/** Order cards: tap one for its items, the receipt and (managers) a void form. */
function c1904_cafe_order_list( array $orders, $manage ) {
	echo '<div class="ui-list">';
	if ( ! $orders ) {
		echo c1904_empty( 'cup', 'No cafe orders here yet', 'Orders taken at the counter show up here.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_staff_link( 'cafe' ) ) . '">Open the counter</a>' ); // phpcs:ignore
	}
	foreach ( array_slice( $orders, 0, 150 ) as $o ) {
		$void = 'VOID' === $o->status;
		$lines = c1904_cafe_lines( $o );
		?>
		<details class="ui-wash <?php echo $void ? 'is-void' : ''; ?>">
			<summary>
				<span class="ui-item__icon"><?php echo c1904_icon( 'receipt' ); // phpcs:ignore ?></span>
				<span class="ui-item__body"><b><?php echo esc_html( c1904_cafe_receipt_no( $o ) ); ?> · <?php echo (int) $o->item_count; ?> <?php echo 1 === (int) $o->item_count ? 'item' : 'items'; ?></b><small><?php echo esc_html( implode( ', ', array_map( fn( $l ) => $l['qty'] . '× ' . $l['name'], array_slice( $lines, 0, 3 ) ) ) . ( count( $lines ) > 3 ? '…' : '' ) ); ?></small></span>
				<span class="ui-item__end"><b><?php echo esc_html( c1904_naira( $o->amount ) ); ?></b><small><?php echo esc_html( $void ? 'VOID' : c1904_label( c1904_payment_labels(), $o->payment_method ) . ' · ' . mysql2date( 'j M, g:i a', $o->created_at ) ); ?></small></span>
			</summary>
			<dl>
				<dt>Items</dt><dd><?php echo esc_html( implode( ', ', array_map( fn( $l ) => $l['qty'] . '× ' . $l['name'], $lines ) ) ); ?></dd>
				<dt>Cashier</dt><dd><?php echo esc_html( $o->cashier_name ); ?></dd>
				<?php if ( $o->customer_name ) : ?><dt>Customer</dt><dd><?php echo esc_html( $o->customer_name . ( $o->customer_id ? ' · ' . c1904_customer_code( $o->customer_id ) : '' ) ); ?></dd><?php endif; ?>
				<?php if ( $o->note ) : ?><dt>Note</dt><dd><?php echo esc_html( $o->note ); ?></dd><?php endif; ?>
				<?php if ( $void ) : ?><dt>Voided</dt><dd><?php echo esc_html( $o->void_reason ); ?></dd><?php endif; ?>
			</dl>
			<p class="cafe-sales__links"><a class="ui-btn ui-btn--sm ui-btn--ghost" href="<?php echo esc_url( c1904_staff_link( 'cafe_receipt', array( 'id' => $o->id ) ) ); ?>">Open receipt</a></p>
			<?php if ( ! $void && $manage ) : ?>
				<form method="post" class="ui-voidform" data-confirm="Void this order<?php echo 'WALLET' === $o->payment_method ? ' and refund the customer\'s wallet' : ''; ?>?" data-confirm-title="Void order" data-confirm-ok="Void" data-tone="danger">
					<?php echo c1904_s_nonce( 'cafe_void' ); // phpcs:ignore ?>
					<input type="hidden" name="order_id" value="<?php echo (int) $o->id; ?>">
					<input type="text" name="reason" required placeholder="Reason for voiding" aria-label="Reason for voiding" data-suggest="reason">
					<button class="ui-btn ui-btn--sm ui-btn--danger">Void<?php echo 'WALLET' === $o->payment_method ? ' and refund' : ''; ?></button>
				</form>
			<?php endif; ?>
		</details>
		<?php
	}
	echo '</div>';
}

/* ---------- Orders (today) ---------- */

function c1904_staff_screen_cafe_orders() {
	c1904_co_board();
	$orders = c1904_cafe_orders_between( c1904_today(), c1904_today() );
	$t      = c1904_cafe_totals( $orders );
	echo '<div class="ui-stats"><div class="ui-stat ui-stat--hero"><span>Taken today</span><b data-count="' . (int) $t['total'] . '">' . esc_html( c1904_naira( $t['total'] ) ) . '</b><small>' . (int) $t['orders'] . ' ' . ( 1 === $t['orders'] ? 'order' : 'orders' ) . '</small></div></div>'; // phpcs:ignore
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Today\'s orders</h3></div>';
	c1904_cafe_order_list( $orders, current_user_can( 'c1904_manage' ) );
	echo '</section>';
}

/* ---------- Customer screen: link and messages ---------- */

function c1904_staff_screen_cafe_screen() {
	$url    = c1904_staff_url( '/?cafe_display=1' );
	$manage = current_user_can( 'c1904_manage' );
	?>
	<section class="ui-sec cafe-link-sec" data-cafe-linker>
		<div class="ui-sec__head"><h3>Link a customer screen</h3></div>
		<div class="ui-card ui-form">
			<ol class="cafe-steps">
				<li><b>On the tablet or monitor facing the customer</b>, open this address in the browser, then tap the screen once to go full screen:<br><code class="cafe-url"><?php echo esc_html( preg_replace( '#^https?://#', '', $url ) ); ?></code></li>
				<li>The screen shows a <b>6-character code</b>.</li>
				<li>Type that code here.</li>
			</ol>
			<div data-cafe-linked hidden class="cafe-linked"><?php echo c1904_icon( 'check' ); // phpcs:ignore ?><span><b>Linked to this counter.</b> <small data-cafe-linked-code></small></span><button type="button" class="ui-btn ui-btn--sm ui-btn--ghost" data-cafe-unlink>Unlink</button></div>
			<div data-cafe-linkform>
				<label class="ui-field"><span>Code on the screen</span><input type="text" maxlength="6" autocapitalize="characters" autocomplete="off" class="ui-plate cafe-code" placeholder="ABC123" data-cafe-code></label>
				<button type="button" class="ui-btn ui-btn--block" data-cafe-link>Link the screen</button>
			</div>
			<p class="ui-fine" data-cafe-link-msg></p>
			<a class="ui-btn ui-btn--ghost ui-btn--block" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><?php echo c1904_icon( 'monitor' ); // phpcs:ignore ?>Open the customer screen on this device</a>
		</div>
		<p class="ui-fine">The link belongs to the device you type it on, so each counter links its own screen. While linked, the customer sees the items and the total as you tap, then a thank-you after payment.</p>
	</section>
	<?php if ( $manage ) : ?>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Screen messages</h3></div>
		<form method="post" class="ui-card ui-form" data-busy>
			<?php echo c1904_s_nonce( 'cafe_promos_save' ); // phpcs:ignore ?>
			<label class="ui-field"><span>Messages shown when nobody is ordering</span><textarea name="promos" rows="5" maxlength="1200" placeholder="Fresh pastries baked daily&#10;Pay from your 1904 wallet and skip the change&#10;Ask about our coffee of the day"><?php echo esc_textarea( c1904_cafe_promos_raw() ); ?></textarea></label>
			<p class="ui-fine" style="margin-top:0!important">One message per line. They take turns on the screen, between slides of the menu.</p>
			<button class="ui-btn ui-btn--block">Save messages</button>
		</form>
	</section>
	<?php endif; ?>
	<?php
}

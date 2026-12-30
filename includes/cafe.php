<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * 1904 Cafe (0.13.0): menu manager, counter terminal, receipts and daily sales records.
 * Lives inside the staff app. Switched on by a super admin in Prices and settings (off by default),
 * so shipping the code never changes what the car wash team sees.
 *
 * Access: any staff member can use the counter (cafe screen). Managers, the CEO and super admins
 * (c1904_manage) run the menu, see the sales records, export CSV and void orders.
 * Prices are always read from the menu on the server; the browser only sends item ids and quantities.
 */

/**
 * The cafe is always part of the system (0.15.0). Who sees it is decided by each person's side
 * (Car Wash, Cafe or Both, see units.php), not by a switch in settings.
 */
function c1904_cafe_enabled() {
	return true;
}

/* ---------- Menu: categories and items ---------- */

function c1904_cafe_categories( $active_only = true ) {
	global $wpdb;
	$t = c1904_table( 'cafe_categories' );
	return $wpdb->get_results( "SELECT * FROM $t" . ( $active_only ? ' WHERE active = 1' : '' ) . ' ORDER BY sort_order, id' ); // phpcs:ignore
}

function c1904_cafe_category( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'cafe_categories' ) . ' WHERE id = %d', $id ) );
}

/** Items, in menu order. Active only by default; the manager screen asks for everything that is not deleted. */
function c1904_cafe_items( $active_only = true ) {
	global $wpdb;
	$t = c1904_table( 'cafe_items' );
	return $wpdb->get_results( "SELECT * FROM $t" . ( $active_only ? ' WHERE active = 1' : '' ) . ' ORDER BY sort_order, name, id' ); // phpcs:ignore
}

function c1904_cafe_item( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'cafe_items' ) . ' WHERE id = %d', $id ) );
}

/** The live menu as [ category => [ items ] ], skipping empty categories. Sold-out items stay listed so staff can see them greyed. */
function c1904_cafe_menu() {
	$cats  = c1904_cafe_categories();
	$items = c1904_cafe_items();
	$out   = array();
	foreach ( $cats as $c ) {
		$mine = array_values( array_filter( $items, fn( $i ) => (int) $i->category_id === (int) $c->id ) );
		if ( $mine ) {
			$out[] = array( 'cat' => $c, 'items' => $mine );
		}
	}
	return $out;
}

function c1904_cafe_add_category( $name ) {
	global $wpdb;
	$name = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $name ) ) );
	if ( mb_strlen( $name ) < 2 ) {
		return new WP_Error( 'c1904_cafe', 'Give the category a name, like Hot drinks.' );
	}
	$t   = c1904_table( 'cafe_categories' );
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE LOWER(name) = %s", strtolower( $name ) ) ); // phpcs:ignore
	if ( $row ) {
		if ( (int) $row->active ) {
			return new WP_Error( 'c1904_cafe', $row->name . ' is already a category.' );
		}
		$wpdb->update( $t, array( 'active' => 1 ), array( 'id' => $row->id ) );
		return $row->name . ' is back on the menu.';
	}
	$next = 1 + (int) $wpdb->get_var( "SELECT COALESCE(MAX(sort_order),0) FROM $t" ); // phpcs:ignore
	$wpdb->insert( $t, array( 'name' => $name, 'sort_order' => $next, 'active' => 1 ) );
	return $name . ' category added.';
}

/** Removes a category and hides the items in it (kept in the table so old receipts and reports still read). */
function c1904_cafe_remove_category( $id ) {
	global $wpdb;
	$c = c1904_cafe_category( $id );
	if ( ! $c ) {
		return new WP_Error( 'c1904_cafe', 'Category not found.' );
	}
	$wpdb->update( c1904_table( 'cafe_categories' ), array( 'active' => 0 ), array( 'id' => (int) $id ) );
	$wpdb->update( c1904_table( 'cafe_items' ), array( 'active' => 0 ), array( 'category_id' => (int) $id ) );
	return $c->name . ' and its items were removed from the menu.';
}

/** Renames a category (0.28.0). */
function c1904_cafe_rename_category( $id, $name ) {
	global $wpdb;
	$c    = c1904_cafe_category( $id );
	$name = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $name ) ) );
	if ( ! $c ) {
		return new WP_Error( 'c1904_cafe', 'Category not found.' );
	}
	if ( mb_strlen( $name ) < 2 ) {
		return new WP_Error( 'c1904_cafe', 'Give the category a name, like Hot drinks.' );
	}
	$t   = c1904_table( 'cafe_categories' );
	$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE LOWER(name) = %s AND id <> %d AND active = 1", strtolower( $name ), (int) $id ) ); // phpcs:ignore
	if ( $dup ) {
		return new WP_Error( 'c1904_cafe', $name . ' is already a category.' );
	}
	$wpdb->update( $t, array( 'name' => $name ), array( 'id' => (int) $id ) );
	return 'Category renamed to ' . $name . '.';
}

/** Moves a category up or down the menu by swapping places with its neighbour (0.28.0). */
function c1904_cafe_move_category( $id, $dir ) {
	global $wpdb;
	$cats = array_values( c1904_cafe_categories() );
	foreach ( $cats as $i => $c ) {
		if ( (int) $c->id !== (int) $id ) {
			continue;
		}
		$j = 'up' === $dir ? $i - 1 : $i + 1;
		if ( ! isset( $cats[ $j ] ) ) {
			return 'Already there.';
		}
		$t = c1904_table( 'cafe_categories' );
		// Sort orders can tie, so write a clean 1..n order for every active category.
		$order = $cats;
		$tmp   = $order[ $i ];
		$order[ $i ] = $order[ $j ];
		$order[ $j ] = $tmp;
		foreach ( $order as $n => $c2 ) {
			$wpdb->update( $t, array( 'sort_order' => $n + 1 ), array( 'id' => (int) $c2->id ) );
		}
		return 'Moved.';
	}
	return new WP_Error( 'c1904_cafe', 'Category not found.' );
}

/**
 * Changes only the price of an item, from the menu list (0.28.0). An item that was waiting for a price
 * (price 0, parked as sold out) goes on sale as soon as it gets one.
 *
 * @return string|WP_Error
 */
function c1904_cafe_set_price( $id, $price ) {
	global $wpdb;
	$it    = c1904_cafe_item( $id );
	$price = (int) preg_replace( '/[^0-9]/', '', (string) $price );
	if ( ! $it ) {
		return new WP_Error( 'c1904_cafe', 'Item not found.' );
	}
	if ( $price < 1 ) {
		return new WP_Error( 'c1904_cafe', 'Enter the price in naira.' );
	}
	$row = array( 'price' => $price );
	$was = (int) $it->price < 1 && (int) $it->sold_out;
	if ( $was ) {
		$row['sold_out'] = 0;
	}
	$wpdb->update( c1904_table( 'cafe_items' ), $row, array( 'id' => (int) $id ) );
	return $it->name . ' is now ' . c1904_naira( $price ) . ( $was ? ' and on sale.' : '.' );
}

/** Replaces just the photo of an item, from the menu list (0.28.0). */
function c1904_cafe_set_photo( $id, $file ) {
	global $wpdb;
	$it = c1904_cafe_item( $id );
	if ( ! $it ) {
		return new WP_Error( 'c1904_cafe', 'Item not found.' );
	}
	if ( empty( $file ) || ! isset( $file['error'] ) || UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
		return new WP_Error( 'c1904_cafe', 'Choose a photo first.' );
	}
	$p = c1904_cafe_store_photo( $file );
	if ( is_wp_error( $p ) ) {
		return $p;
	}
	c1904_cafe_delete_photo_file( $it->photo_file );
	$wpdb->update( c1904_table( 'cafe_items' ), array( 'photo_url' => $p['url'], 'photo_file' => $p['file'] ), array( 'id' => (int) $id ) );
	return 'Photo updated for ' . $it->name . '.';
}

/** Allowed menu photo types. */
function c1904_cafe_photo_mimes() {
	return array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif' );
}

/**
 * Saves a menu photo under uploads/1904-cafe/YYYY/MM, shrunk to 900px so the counter loads fast.
 * Menu photos are public (they will show on the customer screen later), so no private folder here.
 *
 * @return array|WP_Error { url, file }
 */
function c1904_cafe_store_photo( $file ) {
	if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
		return new WP_Error( 'c1904_cafe', in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? 'That photo is too big. Try one under 8 MB.' : 'The photo did not upload. Please try again.' );
	}
	if ( (int) $file['size'] > 8 * MB_IN_BYTES ) {
		return new WP_Error( 'c1904_cafe', 'That photo is too big. Try one under 8 MB.' );
	}
	$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], c1904_cafe_photo_mimes() );
	if ( empty( $check['type'] ) ) {
		return new WP_Error( 'c1904_cafe', 'The menu photo must be a JPG, PNG or WebP picture.' );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$sub = '/1904-cafe/' . current_time( 'Y/m' );
	$dir = function ( $u ) use ( $sub ) {
		$u['subdir'] = $sub;
		$u['path']   = $u['basedir'] . $sub;
		$u['url']    = $u['baseurl'] . $sub;
		return $u;
	};
	$ext          = $check['ext'] ? $check['ext'] : 'jpg';
	$file['name'] = 'item-' . wp_generate_password( 12, false ) . '.' . strtolower( $ext );
	add_filter( 'upload_dir', $dir );
	$r = wp_handle_upload( $file, array( 'test_form' => false, 'mimes' => c1904_cafe_photo_mimes() ) );
	remove_filter( 'upload_dir', $dir );
	if ( ! empty( $r['error'] ) ) {
		return new WP_Error( 'c1904_cafe', $r['error'] );
	}
	$ed = wp_get_image_editor( $r['file'] );
	if ( ! is_wp_error( $ed ) ) {
		$ed->resize( 900, 900, false );
		$ed->set_quality( 82 );
		$ed->save( $r['file'] );
	}
	$up = wp_upload_dir();
	return array( 'url' => $r['url'], 'file' => ltrim( str_replace( $up['basedir'], '', $r['file'] ), '/' ) );
}

function c1904_cafe_delete_photo_file( $rel ) {
	if ( $rel && 0 === strpos( $rel, '1904-cafe/' ) && false === strpos( $rel, '..' ) ) {
		$up = wp_upload_dir();
		$p  = $up['basedir'] . '/' . $rel;
		if ( is_file( $p ) ) {
			@unlink( $p ); // phpcs:ignore
		}
	}
}

/**
 * Adds or edits a menu item. $file is the $_FILES entry for the photo (or empty).
 *
 * @return string|WP_Error Success message.
 */
function c1904_cafe_save_item( $id, array $in, $file ) {
	global $wpdb;
	$t     = c1904_table( 'cafe_items' );
	$name  = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( $in['name'] ?? '' ) ) );
	$cat   = (int) ( $in['category_id'] ?? 0 );
	$price = (int) preg_replace( '/[^0-9]/', '', (string) ( $in['price'] ?? '' ) );
	if ( '' === $name ) {
		return new WP_Error( 'c1904_cafe', 'Give the item a name.' );
	}
	if ( ! c1904_cafe_category( $cat ) ) {
		return new WP_Error( 'c1904_cafe', 'Choose a category (add one first if there are none).' );
	}
	if ( $price < 1 ) {
		return new WP_Error( 'c1904_cafe', 'Enter the price in naira.' );
	}
	$row = array(
		'category_id' => $cat,
		'name'        => $name,
		'description' => sanitize_text_field( $in['description'] ?? '' ),
		'price'       => $price,
		'sold_out'    => empty( $in['sold_out'] ) ? 0 : 1,
		'prep_minutes' => ! empty( $in['ready_now'] ) ? -1 : max( 0, min( 180, (int) ( $in['prep_minutes'] ?? 0 ) ) ),
	);
	$old = $id ? c1904_cafe_item( $id ) : null;
	if ( $id && ! $old ) {
		return new WP_Error( 'c1904_cafe', 'Item not found.' );
	}
	$has_file = ! empty( $file ) && isset( $file['error'] ) && UPLOAD_ERR_NO_FILE !== (int) $file['error'];
	if ( $has_file ) {
		$p = c1904_cafe_store_photo( $file );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$row['photo_url']  = $p['url'];
		$row['photo_file'] = $p['file'];
		if ( $old ) {
			c1904_cafe_delete_photo_file( $old->photo_file );
		}
	} elseif ( $old && ! empty( $in['remove_photo'] ) ) {
		c1904_cafe_delete_photo_file( $old->photo_file );
		$row['photo_url']  = '';
		$row['photo_file'] = '';
	}
	if ( $old ) {
		$wpdb->update( $t, $row, array( 'id' => (int) $id ) );
		return $name . ' saved.';
	}
	$row['active']     = 1;
	$row['sort_order'] = 1 + (int) $wpdb->get_var( "SELECT COALESCE(MAX(sort_order),0) FROM $t" ); // phpcs:ignore
	$row['created_at'] = c1904_now();
	$wpdb->insert( $t, $row );
	return $name . ' added to the menu.';
}

function c1904_cafe_set_soldout( $id, $sold_out ) {
	global $wpdb;
	$it = c1904_cafe_item( $id );
	if ( ! $it ) {
		return new WP_Error( 'c1904_cafe', 'Item not found.' );
	}
	$wpdb->update( c1904_table( 'cafe_items' ), array( 'sold_out' => $sold_out ? 1 : 0 ), array( 'id' => (int) $id ) );
	return $it->name . ( $sold_out ? ' is marked sold out.' : ' is back on sale.' );
}

/** Takes an item off the menu. Kept in the table so past receipts and sales reports still read. */
function c1904_cafe_remove_item( $id ) {
	global $wpdb;
	$it = c1904_cafe_item( $id );
	if ( ! $it ) {
		return new WP_Error( 'c1904_cafe', 'Item not found.' );
	}
	$wpdb->update( c1904_table( 'cafe_items' ), array( 'active' => 0 ), array( 'id' => (int) $id ) );
	return $it->name . ' was removed from the menu.';
}

/* ---------- Orders ---------- */

function c1904_cafe_get_order( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'cafe_orders' ) . ' WHERE id = %d', $id ) );
}

/** Café sales reports recognize Chowdeck without offering it at checkout. */
function c1904_cafe_sales_methods() {
	return c1904_cafe_methods() + array( 'CHOWDECK' => 'Chowdeck gross sales' );
}

/**
 * Ways a customer can pay at the cafe counter. Website order = the customer already paid on the website;
 * the cashier keys the order in, it goes to the kitchen like any counter sale and counts as its own channel.
 */
function c1904_cafe_methods() {
	return c1904_payment_methods() + array( 'WEBSITE' => 'Website order' );
}

/**
 * Reference typed for a Website order (the number on the customer's confirmation). Returns the value to
 * store in pay_ref, or a WP_Error when that order is already in the system (auto-arrived or keyed in twice).
 */
function c1904_cafe_web_ref( $raw ) {
	global $wpdb;
	$ref = strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', (string) $raw ) );
	if ( '' === $ref ) {
		return new WP_Error( 'c1904_cafe', 'Type the website order number from the customer\'s confirmation. It stops the same order being entered twice.' );
	}
	$ref = substr( $ref, 0, 30 );
	$t   = c1904_table( 'cafe_orders' );
	if ( preg_match( '/^CF-?0*(\d+)$/', $ref, $m ) ) { // The receipt number of an order that came in by itself.
		$o = $wpdb->get_row( $wpdb->prepare( "SELECT id, source FROM $t WHERE id = %d", (int) $m[1] ) ); // phpcs:ignore
		if ( $o && 'ONLINE' === $o->source ) {
			return new WP_Error( 'c1904_cafe', 'That website order is already in the system and has gone to the kitchen. Do not enter it again.' );
		}
	}
	$ref = 'WEB-' . $ref;
	if ( $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE pay_ref = %s AND status = 'OK'", $ref ) ) ) { // phpcs:ignore
		return new WP_Error( 'c1904_cafe', 'That website order number was already entered. Do not enter it twice.' );
	}
	return $ref;
}

function c1904_cafe_source_label( $source ) {
	return array( 'ONLINE' => 'Online', 'CHOWDECK' => 'Chowdeck', 'MEMBER' => 'Membership' )[ $source ] ?? 'Counter';
}

/** Receipt number printed on the slip, e.g. CF-00012. */
function c1904_cafe_receipt_no( $o ) {
	return 'CF-' . str_pad( (string) (int) $o->id, 5, '0', STR_PAD_LEFT );
}

/** Lines of an order as [ name, price, qty, line ] rows (snapshot taken at the time of sale). */
function c1904_cafe_lines( $o ) {
	$lines = json_decode( (string) $o->items, true );
	return is_array( $lines ) ? $lines : array();
}

/**
 * Rings up a sale. The cart is { itemId: quantity }; names and prices come from the menu, never the browser.
 * Charges the wallet first for wallet sales, so a failed charge never leaves a paid order behind.
 * `order_key` makes a double tap or a refresh safe: the same key returns the order already saved.
 *
 * @return int|WP_Error order id
 */
function c1904_cafe_create_order( array $in, $actor ) {
	global $wpdb;
	$t       = c1904_table( 'cafe_orders' );
	$methods = c1904_cafe_methods();
	$cart    = json_decode( (string) ( $in['cart'] ?? '' ), true );
	if ( ! is_array( $cart ) || ! $cart ) {
		return new WP_Error( 'c1904_cafe', 'Tap some items to start the order first.' );
	}
	$key = substr( preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $in['order_key'] ?? '' ) ), 0, 40 );
	if ( '' === $key ) {
		$key = wp_generate_password( 24, false );
	}
	$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE order_key = %s", $key ) ); // phpcs:ignore
	if ( $dup ) {
		return (int) $dup;
	}
	$method = strtoupper( sanitize_key( $in['payment_method'] ?? '' ) );
	if ( ! isset( $methods[ $method ] ) ) {
		return new WP_Error( 'c1904_cafe', 'Choose how the customer paid.' );
	}

	$lines = array();
	$total = 0;
	$count = 0;
	foreach ( $cart as $id => $qty ) {
		$qty = max( 0, min( 99, (int) $qty ) );
		if ( ! $qty ) {
			continue;
		}
		$it = c1904_cafe_item( (int) $id );
		if ( ! $it || ! (int) $it->active ) {
			return new WP_Error( 'c1904_cafe', 'An item on this order is no longer on the menu. Start the order again.' );
		}
		if ( (int) $it->sold_out ) {
			return new WP_Error( 'c1904_cafe', $it->name . ' is sold out. Remove it to continue.' );
		}
		if ( function_exists( 'c1904_ps_blocks' ) && '' !== ( $ps = c1904_ps_blocks( $it, $qty ) ) ) { // Pastry stock for the day (chowdeck.php).
			return new WP_Error( 'c1904_cafe', $ps );
		}
		$line    = (int) $it->price * $qty;
		$lines[] = array( 'id' => (int) $it->id, 'name' => $it->name, 'price' => (int) $it->price, 'qty' => $qty, 'line' => $line );
		$total  += $line;
		$count  += $qty;
	}
	if ( ! $lines ) {
		return new WP_Error( 'c1904_cafe', 'Tap some items to start the order first.' );
	}
	// One flat takeout pack fee per order when any line is takeout (takeout-fee.php).
	$fee = function_exists( 'c1904_takeout_fee_for' ) ? c1904_takeout_fee_for( $in['takeout'] ?? array(), $cart ) : 0;
	if ( $fee ) {
		$lines[] = c1904_takeout_line( $fee );
		$total  += $fee;
	}

	$customer_id = (int) ( $in['customer_id'] ?? 0 );
	$cust        = $customer_id ? get_userdata( $customer_id ) : null;
	if ( 'WALLET' === $method && ! $cust ) {
		return new WP_Error( 'c1904_cafe', 'Wallet payment needs a registered customer. Search for them first.' );
	}
	$cashier = get_userdata( (int) $actor );
	$order   = array(
		'order_key'      => $key,
		'items'          => wp_json_encode( $lines ),
		'item_count'     => $count,
		'amount'         => $total,
		'payment_method' => $method,
		'customer_id'    => $cust ? (int) $cust->ID : 0,
		'customer_name'  => $cust ? $cust->display_name : sanitize_text_field( $in['customer_name'] ?? '' ),
		'wallet_tx_id'   => 0,
		'note'           => sanitize_text_field( $in['note'] ?? '' ),
		'cashier_id'     => (int) $actor,
		'cashier_name'   => $cashier ? $cashier->display_name : '',
		'status'         => 'OK',
		'created_at'     => c1904_now(),
	);

	if ( 'WEBSITE' === $method ) {
		$web = c1904_cafe_web_ref( $in['web_ref'] ?? '' );
		if ( is_wp_error( $web ) ) {
			return $web;
		}
		$order['pay_ref'] = $web;
	}

	if ( 'WALLET' === $method ) {
		$tx = c1904_wallet_apply( $cust->ID, -$total, 'CHARGE', 'CAFE-' . strtoupper( wp_generate_password( 10, false ) ), '1904 Cafe · ' . $count . ( 1 === $count ? ' item' : ' items' ), $actor );
		if ( is_wp_error( $tx ) ) {
			return $tx;
		}
		$order['wallet_tx_id'] = $tx;
	}

	if ( ! $wpdb->insert( $t, $order ) ) {
		// Same key saved a moment ago (double tap): hand back that order and undo this charge.
		$dup = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE order_key = %s", $key ) ); // phpcs:ignore
		if ( 'WALLET' === $method ) {
			c1904_wallet_apply( $cust->ID, $total, 'REFUND', 'CAFEFAIL-' . $order['wallet_tx_id'], 'Refund: cafe order not saved', $actor );
		}
		return $dup ? (int) $dup : new WP_Error( 'c1904_db', 'Could not save the order. Nothing was charged. Please try again.' );
	}
	return (int) $wpdb->insert_id;
}

/** Voids an order (managers). Wallet sales are refunded to the customer's wallet. */
function c1904_cafe_void_order( $id, $reason, $actor ) {
	global $wpdb;
	$o = c1904_cafe_get_order( $id );
	if ( ! $o || 'VOID' === $o->status ) {
		return new WP_Error( 'c1904_cafe', 'Order not found or already voided.' );
	}
	if ( 'CHOWDECK' === ( $o->source ?? '' ) ) {
		return new WP_Error( 'c1904_cafe', 'Use Chowdeck to cancel or refund this order.' );
	}
	if ( 'WALLET' === $o->payment_method && $o->customer_id ) {
		$r = c1904_wallet_apply( $o->customer_id, (int) $o->amount, 'REFUND', 'CAFEVOID-' . $o->id, 'Refund: 1904 Cafe ' . c1904_cafe_receipt_no( $o ), $actor );
		if ( is_wp_error( $r ) && 'c1904_duplicate' !== $r->get_error_code() ) {
			return $r;
		}
	}
	$wpdb->update(
		c1904_table( 'cafe_orders' ),
		array( 'status' => 'VOID', 'void_reason' => sanitize_text_field( $reason ), 'voided_by' => (int) $actor ),
		array( 'id' => (int) $id )
	);
	do_action( 'c1904_cafe_order_voided', $o, (int) $actor ); // A membership sale also ends the membership.
	$by = get_userdata( $actor );
	c1904_mail(
		c1904_notify_emails(),
		sprintf( 'Cafe order voided: %s · %s', c1904_cafe_receipt_no( $o ), c1904_naira( $o->amount ) ),
		array(
			'Receipt'   => c1904_cafe_receipt_no( $o ) . ' · ' . mysql2date( 'j M Y, g:i a', $o->created_at ),
			'Amount'    => c1904_naira( $o->amount ),
			'Paid by'   => c1904_label( c1904_payment_labels(), $o->payment_method ),
			'Cashier'   => $o->cashier_name,
			'Reason'    => $reason,
			'Voided by' => $by ? $by->display_name : '',
		),
		'WALLET' === $o->payment_method ? 'A cafe order was voided and the wallet refunded.' : 'A cafe order was voided.'
	);
	return true;
}

/** Orders between two Lagos dates (inclusive), newest first. */
function c1904_cafe_orders_between( $from, $to ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'cafe_orders' ) . ' WHERE status <> \'PENDING\' AND NOT ( status = \'VOID\' AND void_reason = \'Not paid\' ) ' . ( function_exists( 'c1904_test_ids' ) && c1904_test_ids() ? ' AND ( status = \'VOID\' OR customer_id NOT IN (' . implode( ',', c1904_test_ids() ) . ') )' : '' ) . ' AND created_at >= %s AND created_at < %s ORDER BY id DESC', $from . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $to . ' +1 day' ) ) . ' 00:00:00' ) );
}

/**
 * Totals for a set of orders (VOID ones skipped): orders, items, takings, by payment method,
 * by item and by cashier. Used by the sales screen and the 9 pm email.
 */
function c1904_cafe_totals( array $orders ) {
	$t = array( 'orders' => 0, 'items' => 0, 'total' => 0, 'by_method' => array(), 'by_item' => array(), 'by_cashier' => array() );
	foreach ( $orders as $o ) {
		if ( 'OK' !== $o->status ) {
			continue;
		}
		$t['orders']++;
		$t['items'] += (int) $o->item_count;
		$t['total'] += (int) $o->amount;
		$ch                    = c1904_pay_channel( $o->payment_method );
		$t['by_method'][ $ch ] = ( $t['by_method'][ $ch ] ?? 0 ) + (int) $o->amount;
		if ( 'CHOWDECK' !== ( $o->source ?? '' ) ) {
			$c = $o->cashier_name ? $o->cashier_name : 'Unknown';
			$t['by_cashier'][ $c ] = array( ( $t['by_cashier'][ $c ][0] ?? 0 ) + 1, ( $t['by_cashier'][ $c ][1] ?? 0 ) + (int) $o->amount );
		}
		foreach ( c1904_cafe_lines( $o ) as $l ) {
			$n                   = $l['name'];
			$t['by_item'][ $n ]  = array( ( $t['by_item'][ $n ][0] ?? 0 ) + (int) $l['qty'], ( $t['by_item'][ $n ][1] ?? 0 ) + (int) $l['line'] );
		}
	}
	uasort( $t['by_item'], fn( $a, $b ) => $b[1] <=> $a[1] );
	uasort( $t['by_cashier'], fn( $a, $b ) => $b[1] <=> $a[1] );
	return $t;
}

/** CSV of cafe orders for Excel: one row per order, items listed in one cell. */
function c1904_cafe_export_csv( $from, $to ) {
	$rows = c1904_cafe_orders_between( $from, $to );
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="1904-cafe-sales-' . $from . '-to-' . $to . '.csv"' );
	$f = fopen( 'php://output', 'w' );
	fwrite( $f, "\xEF\xBB\xBF" );
	fputcsv( $f, array( 'Receipt', 'Date', 'Time', 'Items', 'Item count', 'Amount (NGN)', 'Paid by', 'Customer', '1904 ID', 'Note', 'Cashier', 'Status', 'Void reason', 'Source' ) );
	foreach ( $rows as $o ) {
		$items = implode( '; ', array_map( fn( $l ) => $l['qty'] . ' x ' . $l['name'], c1904_cafe_lines( $o ) ) );
		fputcsv( $f, c1904_csv_safe( array( c1904_cafe_receipt_no( $o ), mysql2date( 'Y-m-d', $o->created_at ), mysql2date( 'H:i', $o->created_at ), $items, $o->item_count, $o->amount, c1904_label( c1904_payment_labels(), $o->payment_method ), $o->customer_name, $o->customer_id ? c1904_customer_code( $o->customer_id ) : '', $o->note, $o->cashier_name, $o->status, $o->void_reason, c1904_cafe_source_label( $o->source ?? '' ) ) ) );
	}
	fclose( $f );
	exit;
}

/* ---------- Receipt ---------- */

/** Where the cafe is, for the receipt header (no postal code, same wording as the website). */
function c1904_cafe_address() {
	return trim( str_replace( ' 101232', '', c1904_business()['address'] ) );
}

/** Plain-text receipt, for WhatsApp and for the email body. */
function c1904_cafe_receipt_text( $o ) {
	$b   = c1904_business();
	$out = array( '1904 CAFE', c1904_cafe_address(), '' );
	$out[] = 'Receipt ' . c1904_cafe_receipt_no( $o );
	$out[] = mysql2date( 'j M Y, g:i a', $o->created_at );
	$out[] = 'Served by ' . $o->cashier_name;
	$out[] = '';
	foreach ( c1904_cafe_lines( $o ) as $l ) {
		$out[] = $l['qty'] . ' x ' . $l['name'] . ' - ' . c1904_naira( $l['line'] );
	}
	$out[] = '';
	$out[] = 'TOTAL ' . c1904_naira( $o->amount );
	$out[] = 'Paid by ' . c1904_label( c1904_payment_labels(), $o->payment_method );
	if ( 'VOID' === $o->status ) {
		$out[] = 'THIS ORDER WAS VOIDED';
	}
	$out[] = '';
	$out[] = 'Thank you for visiting 1904!';
	$out[] = $b['phone'] . ' · ' . $b['site'];
	return implode( "\n", $out );
}

/** wa.me link that opens WhatsApp with the receipt typed in; the cashier picks the chat (or types the number). */
function c1904_cafe_whatsapp_url( $o, $phone = '' ) {
	$digits = preg_replace( '/\D/', '', (string) $phone );
	if ( $digits && '0' === $digits[0] ) {
		$digits = '234' . substr( $digits, 1 ); // Nigerian local number, 0803... to 234803...
	}
	return 'https://wa.me/' . $digits . '?text=' . rawurlencode( c1904_cafe_receipt_text( $o ) );
}

/** Emails the receipt in the shared 1904 layout. */
function c1904_cafe_email_receipt( $o, $email ) {
	if ( ! is_email( $email ) ) {
		return new WP_Error( 'c1904_cafe', 'That email address does not look right.' );
	}
	$rows = array();
	foreach ( c1904_cafe_lines( $o ) as $l ) {
		$rows[ $l['qty'] . ' × ' . $l['name'] ] = c1904_naira( $l['line'] );
	}
	$rows['Total']   = c1904_naira( $o->amount );
	$rows['Paid by'] = c1904_label( c1904_payment_labels(), $o->payment_method );
	$rows['Served by'] = $o->cashier_name;
	$ok = c1904_send_email(
		$email,
		'Your 1904 Cafe receipt ' . c1904_cafe_receipt_no( $o ),
		array(
			'title'   => 'Thanks for visiting 1904 Cafe.',
			'eyebrow' => 'Receipt ' . c1904_cafe_receipt_no( $o ),
			'tone'    => 'mint',
			'intro'   => '<p style="margin:0">Here is your receipt from <b>' . esc_html( mysql2date( 'j M Y, g:i a', $o->created_at ) ) . '</b>.</p>',
			'body'    => c1904_email_rows( $rows ),
		)
	);
	return $ok ? true : new WP_Error( 'c1904_cafe', 'The email could not be sent. Please try again.' );
}

/* ---------- 9 pm summary ---------- */

/** Cafe summary for the managers, once a day with the car wash one. Skipped when nothing was sold and the cafe is off. */
function c1904_cafe_daily_summary( $date = '', $force = false ) {
	if ( ! c1904_cafe_enabled() && ! $force ) {
		return;
	}
	$tz   = new DateTimeZone( 'Africa/Lagos' );
	$date = $date ? $date : ( new DateTime( 'now', $tz ) )->format( 'Y-m-d' );
	if ( ! $force && get_site_option( 'c1904_cafe_summary_sent' ) === $date ) {
		return;
	}
	update_site_option( 'c1904_cafe_summary_sent', $date );
	$orders = c1904_cafe_orders_between( $date, $date );
	$t      = c1904_cafe_totals( $orders );
	if ( ! $t['orders'] && ! $force ) {
		return; // A quiet day does not need an email.
	}
	$label      = wp_date( 'l j F Y', strtotime( $date . ' 12:00:00' ), $tz );
	$staff_site = get_blog_id_from_url( C1904_STAFF_DOMAIN );
	$to         = array();
	foreach ( get_users( array( 'blog_id' => $staff_site ? $staff_site : get_current_blog_id(), 'role__in' => array( 'c1904_manager', 'c1904_ceo', 'administrator' ) ) ) as $m ) {
		$to[ $m->ID ] = $m->user_email;
	}
	foreach ( get_super_admins() as $login ) {
		$a = get_user_by( 'login', $login );
		if ( $a ) {
			$to[ $a->ID ] = $a->user_email;
		}
	}
	$sum = array( 'Orders' => $t['orders'], 'Items sold' => $t['items'], 'Total sales' => c1904_naira( $t['total'] ) );
	foreach ( c1904_cafe_sales_methods() as $k => $l ) {
		if ( ! empty( $t['by_method'][ $k ] ) ) {
			$sum[ $l ] = c1904_naira( $t['by_method'][ $k ] );
		}
	}
	$body = c1904_email_rows( $sum );
	if ( $t['by_item'] ) {
		$top = array();
		foreach ( array_slice( $t['by_item'], 0, 5, true ) as $n => $v ) {
			$top[ $n ] = $v[0] . ' sold · ' . c1904_naira( $v[1] );
		}
		$body .= c1904_email_h2( 'Best sellers' ) . c1904_email_rows( $top );
	}
	if ( $t['by_cashier'] ) {
		$by = array();
		foreach ( $t['by_cashier'] as $n => $v ) {
			$by[ $n ] = $v[0] . ( 1 === $v[0] ? ' order' : ' orders' ) . ' · ' . c1904_naira( $v[1] );
		}
		$body .= c1904_email_h2( 'By cashier' ) . c1904_email_rows( $by );
	}
	if ( $to ) {
		c1904_send_email(
			array_values( array_unique( $to ) ),
			sprintf( 'Cafe today: %d %s · %s', $t['orders'], 1 === $t['orders'] ? 'order' : 'orders', c1904_naira( $t['total'] ) ),
			array(
				'title'     => c1904_naira( $t['total'] ) . ' at the cafe today.',
				'eyebrow'   => '1904 Cafe daily summary',
				'tone'      => 'mint',
				'preheader' => $label . ': ' . $t['orders'] . ' orders.',
				'intro'     => '<p style="margin:0">Here is how the cafe did on <b>' . esc_html( $label ) . '</b>.</p>',
				'body'      => $body,
				'cta'       => array( 'Open the cafe sales', c1904_staff_url( '/?tab=cafe_sales' ) ),
			)
		);
	}
}
add_action( C1904_SUMMARY_HOOK, 'c1904_cafe_daily_summary' );

/* ---------- Form handlers (called from staff.php) ---------- */

/**
 * Handles every cafe_* staff form post. Nonce and staff checks already ran in c1904_staff_handle_post().
 * Redirects with a message and exits, like the other staff actions.
 */
function c1904_cafe_handle( $action, array $post, $me ) {
	$menu = c1904_staff_link( 'cafe_menu' );
	if ( ! c1904_in_unit( 'cafe' ) ) {
		c1904_redirect_with( c1904_staff_link( c1904_home_screen() ), 'You are not set up for the cafe. Ask a manager to add you.', true );
	}
	$manage = current_user_can( 'c1904_manage' );

	if ( 0 === strpos( $action, 'cafe_online_' ) ) {
		c1904_co_staff_handle( $action, $post, $me ); // Online orders board (cafe-online.php).
	}
	if ( 'cafe_sale' === $action ) {
		$r = c1904_cafe_create_order( $post, $me );
		if ( is_wp_error( $r ) ) {
			c1904_redirect_with( c1904_staff_link( 'cafe' ), $r->get_error_message(), true );
		}
		if ( ! empty( $post['screen_code'] ) ) {
			c1904_cafe_screen_thanks( $post['screen_code'], c1904_cafe_get_order( $r ) ); // Customer screen says thank you.
		}
		wp_safe_redirect( c1904_staff_link( 'cafe_receipt', array( 'id' => $r, 'new' => 1 ) ) );
		exit;
	}
	if ( 'cafe_email_receipt' === $action ) {
		$o = c1904_cafe_get_order( (int) ( $post['order_id'] ?? 0 ) );
		if ( ! $o ) {
			c1904_redirect_with( c1904_staff_link( 'cafe' ), 'Order not found.', true );
		}
		$r = c1904_cafe_email_receipt( $o, sanitize_email( $post['email'] ?? '' ) );
		c1904_redirect_with( c1904_staff_link( 'cafe_receipt', array( 'id' => $o->id ) ), is_wp_error( $r ) ? $r->get_error_message() : 'Receipt emailed.', is_wp_error( $r ) );
	}

	// Everything below is for managers, the CEO and super admins.
	if ( ! $manage ) {
		c1904_redirect_with( c1904_staff_link( 'cafe' ), 'Only a manager can do that.', true );
	}
	switch ( $action ) {
		case 'cafe_promos_save':
			update_site_option( 'c1904_cafe_promos', sanitize_textarea_field( $post['promos'] ?? '' ) );
			c1904_redirect_with( c1904_staff_link( 'cafe_screen' ), 'Screen messages saved.' );
			break;
		case 'cafe_cat_add':
			$r = c1904_cafe_add_category( $post['cat_name'] ?? '' );
			c1904_redirect_with( $menu, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'cafe_cat_remove':
			$r = c1904_cafe_remove_category( (int) ( $post['cat_id'] ?? 0 ) );
			c1904_redirect_with( $menu, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'cafe_item_save':
			$id = (int) ( $post['item_id'] ?? 0 );
			$r  = c1904_cafe_save_item( $id, $post, $_FILES['photo'] ?? array() ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( is_wp_error( $r ) ) {
				c1904_flash( $r->get_error_message(), 'error' ); // Back to the form, still filled in.
				return;
			}
			c1904_redirect_with( $menu, $r );
			break;
		case 'cafe_item_price':
			$r = c1904_cafe_set_price( (int) ( $post['item_id'] ?? 0 ), $post['price'] ?? '' );
			c1904_redirect_with( c1904_back_url( $menu ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'cafe_item_photo':
			$r = c1904_cafe_set_photo( (int) ( $post['item_id'] ?? 0 ), $_FILES['photo'] ?? array() ); // phpcs:ignore WordPress.Security.NonceVerification
			c1904_redirect_with( c1904_back_url( $menu ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'cafe_cat_rename':
			$r = c1904_cafe_rename_category( (int) ( $post['cat_id'] ?? 0 ), $post['cat_name'] ?? '' );
			c1904_redirect_with( c1904_back_url( $menu ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'cafe_cat_move':
			$r = c1904_cafe_move_category( (int) ( $post['cat_id'] ?? 0 ), 'up' === ( $post['dir'] ?? '' ) ? 'up' : 'down' );
			c1904_redirect_with( c1904_back_url( $menu ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'cafe_pay_save':
			if ( ! current_user_can( 'manage_network_options' ) ) {
				c1904_redirect_with( $menu, 'Only a super admin can change payment keys.', true );
			}
			c1904_gateway_save( $post );
			c1904_redirect_with( c1904_staff_link( 'cafe_pay' ), 'Payment settings saved.' );
			break;
		case 'cafe_gokada_save':
			if ( ! current_user_can( 'manage_network_options' ) ) {
				c1904_redirect_with( $menu, 'Only a super admin can change Gokada settings.', true );
			}
			c1904_redirect_with( c1904_gk_dash_link( 'settings' ), c1904_gk_save( $post ) );
			break;
		case 'cafe_item_soldout':
			$r = c1904_cafe_set_soldout( (int) ( $post['item_id'] ?? 0 ), ! empty( $post['sold_out'] ) );
			c1904_redirect_with( c1904_back_url( $menu ), is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'cafe_item_remove':
			$r = c1904_cafe_remove_item( (int) ( $post['item_id'] ?? 0 ) );
			c1904_redirect_with( $menu, is_wp_error( $r ) ? $r->get_error_message() : $r, is_wp_error( $r ) );
			break;
		case 'cafe_void':
			$r = c1904_cafe_void_order( (int) ( $post['order_id'] ?? 0 ), sanitize_text_field( $post['reason'] ?? '' ), $me );
			c1904_redirect_with( c1904_back_url( c1904_staff_link( 'cafe_sales' ) ), is_wp_error( $r ) ? $r->get_error_message() : 'Order voided.', is_wp_error( $r ) );
			break;
	}
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Expenses on the staff app (added in 0.7.0).
 * Only Managers, the CEO and super admins (capability c1904_expenses) see or log them.
 * Every expense needs a proof photo or video. Fuel also needs the litres bought,
 * electricity the units bought (both kept in the litres column).
 */

/** Categories offered in the picker. Saved as a network option so the list can grow. Fuel is an item (Running costs), not a category. */
function c1904_expense_categories() {
	$list = get_site_option( 'c1904_expense_categories' );
	if ( ! is_array( $list ) || ! $list ) {
		$list = array( 'Washing materials', 'Water', 'Electricity' );
	}
	$list = array_values( array_filter( array_map( 'sanitize_text_field', $list ) ) );
	// Food, Cleaning supplies and Equipment (and any group made on the items screen) are categories too.
	$more = function_exists( 'c1904_exp_groups' ) ? c1904_exp_groups() : array();
	if ( function_exists( 'c1904_exp_items' ) && get_site_option( 'c1904_exp3_db' ) ) {
		foreach ( c1904_exp_items( true ) as $it ) {
			$more[] = $it->grp;
		}
	}
	foreach ( $more as $g ) {
		if ( ! in_array( strtolower( $g ), array_map( 'strtolower', $list ), true ) ) {
			$list[] = $g;
		}
	}
	// Fuel was a category once. It is now an item under Running costs, so it never shows here.
	$list = array_values( array_filter( $list, fn( $c ) => ! c1904_is_fuel( $c ) && ! c1904_is_fuel_name( $c ) ) );
	// Everyday order: food first, then supplies, running costs, utilities, then anything custom (kept in the order they were added).
	$rank = array( 'food: proteins' => 1, 'food: perishables' => 2, 'food: storables' => 3, 'cleaning supplies' => 4, 'car wash supplies' => 5, 'washing materials' => 6, 'equipment and tools' => 7, 'running costs' => 8, 'water' => 9, 'electricity' => 10 );
	$pos  = array_flip( $list );
	usort( $list, fn( $a, $b ) => ( $rank[ strtolower( $a ) ] ?? 50 ) <=> ( $rank[ strtolower( $b ) ] ?? 50 ) ?: $pos[ $a ] <=> $pos[ $b ] );
	return $list;
}

/** Custom categories typed under "Other" before, most used first, so they show up in the search too. */
function c1904_expense_custom_categories() {
	global $wpdb;
	$known = array_map( 'strtolower', c1904_expense_categories() );
	$rows  = $wpdb->get_col( 'SELECT category FROM ' . c1904_table( 'expenses' ) . " WHERE status = 'OK' GROUP BY category ORDER BY COUNT(*) DESC LIMIT 40" ); // phpcs:ignore
	return array_values( array_filter( (array) $rows, fn( $c ) => ! in_array( strtolower( $c ), $known, true ) && ! c1904_is_fuel( $c ) ) );
}

function c1904_is_fuel( $category ) {
	return 'fuel' === strtolower( trim( (string) $category ) );
}

/** Fuel as an item: petrol, diesel, "fuel for the generator". */
function c1904_is_fuel_name( $name ) {
	return (bool) preg_match( '/\b(fuel|petrol|diesel|pms)\b/i', (string) $name );
}

/** An expense row that is fuel: the old Fuel category, or a fuel item bought under Running costs. */
function c1904_is_fuel_row( $e ) {
	return c1904_is_fuel( $e->category ?? '' ) || c1904_is_fuel_name( $e->item ?? '' );
}

/** What a category is measured in, or null. Stored in the litres column. */
function c1904_expense_measure( $category ) {
	$all = array(
		'fuel'        => array( 'label' => 'Litres', 'field' => 'Litres bought', 'short' => 'L', 'one' => 'litre', 'many' => 'litres', 'ask' => 'Enter how many litres of fuel were bought.', 'hint' => 'Upload the fuel receipt here, then add a photo of the pump meter below.' ),
		'electricity' => array( 'label' => 'Units', 'field' => 'Units bought', 'short' => 'units', 'one' => 'unit', 'many' => 'units', 'ask' => 'Enter how many units of electricity were bought.', 'hint' => 'Snap the token receipt or the meter showing the units, or the payment alert.' ),
	);
	return $all[ strtolower( trim( (string) $category ) ) ] ?? null;
}

/** "25 litres" or "120.5 units" for an expense, or ''. */
function c1904_expense_qty_text( $e ) {
	$m = c1904_expense_measure( $e->category );
	if ( ! $m && c1904_is_fuel_name( $e->item ?? '' ) && (float) $e->litres > 0 ) {
		$m = c1904_expense_measure( 'fuel' ); // Fuel bought as an item.
	}
	$n = (float) $e->litres;
	if ( ! $m || $n <= 0 ) {
		return '';
	}
	return rtrim( rtrim( number_format( $n, 2 ), '0' ), '.' ) . ' ' . ( 1.0 === $n ? $m['one'] : $m['many'] );
}

function c1904_expense_icon( $category ) {
	$map = array( 'fuel' => 'fuel', 'water' => 'drop', 'electricity' => 'bolt', 'washing materials' => 'bucket' );
	return c1904_icon( $map[ strtolower( trim( (string) $category ) ) ] ?? 'receipt' );
}

function c1904_can_expenses() {
	return is_user_logged_in() && current_user_can( 'c1904_expenses' ) && ! ( current_user_can( 'c1904_expense_view' ) && ! current_user_can( 'c1904_manage' ) ); // View-only people (Accountant) hold the cap so the screen opens, but cannot add.
}

/** Which side of the business an expense belongs to. Both = shared (own bucket, never split). */
function c1904_expense_sides() {
	return array( 'carwash' => 'Car Wash', 'cafe' => 'Cafe', 'both' => 'Both' );
}

function c1904_expense_side_label( $e ) {
	$all = c1904_expense_sides();
	$u   = is_object( $e ) ? ( $e->unit ?? 'carwash' ) : (string) $e;
	return $all[ $u ] ?? 'Car Wash';
}

/** Adds the side (unit) and receipt group (batch) columns once. Existing expenses stay Car Wash. */
add_action(
	'init',
	function () {
		if ( (int) get_site_option( 'c1904_exp2_db', 0 ) >= 1 ) {
			return;
		}
		global $wpdb;
		$t = c1904_table( 'expenses' );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM ' . $t . ' LIKE %s', 'unit' ) ) ) { // phpcs:ignore
			$wpdb->query( "ALTER TABLE $t ADD COLUMN unit VARCHAR(10) NOT NULL DEFAULT 'carwash', ADD COLUMN batch VARCHAR(20) NOT NULL DEFAULT '', ADD KEY unit (unit), ADD KEY batch (batch)" ); // phpcs:ignore
		}
		update_site_option( 'c1904_exp2_db', 1 );
	},
	2
);

/** File types accepted as proof: photos and short videos from a phone. */
function c1904_expense_mimes() {
	return array(
		'jpg|jpeg|jpe' => 'image/jpeg',
		'png'          => 'image/png',
		'webp'         => 'image/webp',
		'heic'         => 'image/heic',
		'heif'         => 'image/heif',
		'mp4|m4v'      => 'video/mp4',
		'mov|qt'       => 'video/quicktime',
		'webm'         => 'video/webm',
		'3gp'          => 'video/3gpp',
	);
}

const C1904_EXPENSE_MAX_IMAGE = 20 * MB_IN_BYTES;
const C1904_EXPENSE_MAX_VIDEO = 100 * MB_IN_BYTES;

/**
 * Saves the proof upload under uploads/1904-expenses/YYYY/MM with an unguessable name.
 *
 * @return array|WP_Error { url, file, kind, size }
 */
function c1904_store_expense_proof( $file, $category, $folder = '/1904-expenses/' ) {
	if ( empty( $file ) || ! isset( $file['error'] ) || UPLOAD_ERR_NO_FILE === (int) $file['error'] ) {
		return new WP_Error( 'c1904_proof', 'Add a photo or video of the receipt or pump as proof.' );
	}
	if ( UPLOAD_ERR_OK !== (int) $file['error'] ) {
		return new WP_Error( 'c1904_proof', in_array( (int) $file['error'], array( UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ), true ) ? 'That file is too big. Try a shorter video or a photo.' : 'The proof did not upload. Please try again.' );
	}
	$check = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], c1904_expense_mimes() );
	$type  = (string) ( $check['type'] ? $check['type'] : '' );
	if ( ! $type ) {
		return new WP_Error( 'c1904_proof', 'Proof must be a photo (JPG, PNG, HEIC) or a video (MP4, MOV).' );
	}
	$kind = 0 === strpos( $type, 'video/' ) ? 'video' : 'image';
	if ( (int) $file['size'] > ( 'video' === $kind ? C1904_EXPENSE_MAX_VIDEO : C1904_EXPENSE_MAX_IMAGE ) ) {
		return new WP_Error( 'c1904_proof', 'video' === $kind ? 'Videos can be up to 100 MB. Try a shorter clip.' : 'Photos can be up to 20 MB.' );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$sub = rtrim( $folder, '/' ) . '/' . current_time( 'Y/m' );
	$dir = function ( $u ) use ( $sub ) {
		$u['subdir'] = $sub;
		$u['path']   = $u['basedir'] . $sub;
		$u['url']    = $u['baseurl'] . $sub;
		return $u;
	};
	$ext  = $check['ext'] ? $check['ext'] : pathinfo( $file['name'], PATHINFO_EXTENSION );
	$file['name'] = current_time( 'Ymd' ) . '-' . sanitize_title( $category ) . '-' . wp_generate_password( 16, false ) . '.' . strtolower( $ext );
	add_filter( 'upload_dir', $dir );
	$opts = array( 'test_form' => false, 'mimes' => c1904_expense_mimes() );
	$r    = ! empty( $GLOBALS['c1904_proof_sideload'] ) ? wp_handle_sideload( $file, $opts ) : wp_handle_upload( $file, $opts );
	remove_filter( 'upload_dir', $dir );
	if ( ! empty( $r['error'] ) ) {
		return new WP_Error( 'c1904_proof', $r['error'] );
	}
	// No folder listings.
	$base = dirname( $r['file'] );
	foreach ( array( $base, dirname( $base ), dirname( $base, 2 ) ) as $d ) {
		if ( ! file_exists( $d . '/index.php' ) ) {
			@file_put_contents( $d . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
		}
	}
	c1904_protect_private_dirs();
	$up = wp_upload_dir();
	return array(
		'url'  => $r['url'],
		'file' => ltrim( str_replace( $up['basedir'], '', $r['file'] ), '/' ),
		'kind' => $kind,
		'size' => (int) filesize( $r['file'] ),
	);
}

/**
 * Checks and saves an expense from the form.
 *
 * @return int|WP_Error New expense id.
 */
function c1904_record_expense( array $post, $file, $uid ) {
	global $wpdb;
	$cat = trim( sanitize_text_field( $post['category'] ?? '' ) );
	if ( 'other' === strtolower( $cat ) ) {
		$cat = trim( sanitize_text_field( $post['category_other'] ?? '' ) );
		if ( '' === $cat ) {
			return new WP_Error( 'c1904_exp', 'Type what the expense was for under Other.' );
		}
	}
	if ( '' === $cat ) {
		return new WP_Error( 'c1904_exp', 'Pick a category.' );
	}
	foreach ( c1904_expense_categories() as $known ) { // Keep one spelling: "fuel" becomes "Fuel".
		if ( strtolower( $known ) === strtolower( $cat ) ) {
			$cat = $known;
		}
	}
	$cat    = mb_substr( $cat, 0, 80 );
	$amount = c1904_parse_money( $post['amount'] ?? '' );
	if ( $amount <= 0 ) {
		return new WP_Error( 'c1904_exp', 'Enter the amount spent.' );
	}
	$litres = (float) str_replace( ',', '.', (string) ( $post['litres'] ?? '' ) );
	$measure = c1904_expense_measure( $cat );
	if ( $measure && $litres <= 0 ) {
		return new WP_Error( 'c1904_exp', $measure['ask'] );
	}
	// Fuel bought as an item (Running costs > Petrol): the quantity of the item is the litres.
	$item_id   = (int) ( $post['item_id'] ?? 0 );
	$item      = $item_id && function_exists( 'c1904_exp_item' ) ? c1904_exp_item( $item_id ) : null;
	$fuel_item = ! $measure && c1904_is_fuel_name( $item ? $item->name : ( $post['item'] ?? '' ) );
	if ( $fuel_item && $item ) {
		$litres = (float) str_replace( ',', '', (string) ( $post['qty_num'] ?? '' ) );
	}
	$day = sanitize_text_field( $post['spent_on'] ?? '' );
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) || $day > c1904_today() ) {
		$day = c1904_today();
	}
	$unit = sanitize_key( $post['unit'] ?? '' );
	if ( ! isset( c1904_expense_sides()[ $unit ] ) ) {
		return new WP_Error( 'c1904_exp', 'Pick Car Wash, Cafe or Both for this item.' );
	}
	if ( 'both' === $unit && ( c1904_is_fuel( $cat ) || $fuel_item ) ) {
		return new WP_Error( 'c1904_exp', 'Fuel is for Car Wash or Cafe, not both. Pick one side.' );
	}
	$batch = '';
	$same  = (int) ( $post['same'] ?? 0 );
	if ( $same ) {
		// Another item from a receipt already saved: reuse its proof instead of asking again.
		$src = c1904_get_expense( $same );
		if ( ! $src || ! $src->proof_file ) {
			return new WP_Error( 'c1904_exp', 'The first item of this receipt was not found. Start a new expense.' );
		}
		$batch = $src->batch ? $src->batch : substr( md5( $src->id . wp_generate_password( 8, false ) ), 0, 12 );
		if ( ! $src->batch ) {
			$wpdb->update( c1904_table( 'expenses' ), array( 'batch' => $batch ), array( 'id' => (int) $src->id ) );
		}
		$proof = array( 'url' => $src->proof_url, 'file' => $src->proof_file, 'kind' => $src->proof_kind, 'size' => (int) $src->proof_size );
	} else {
		$proof = c1904_store_expense_proof( $file, $cat );
		if ( is_wp_error( $proof ) ) {
			return $proof;
		}
	}
	$fuel    = (bool) $measure || ( $fuel_item && $litres > 0 );
	$qty_num = 0;
	$flag    = '';
	$early   = null;
	if ( $item ) {
		$qty_num = (float) str_replace( ',', '', (string) ( $post['qty_num'] ?? '' ) );
		if ( $qty_num <= 0 ) {
			return new WP_Error( 'c1904_exp', 'Enter how many ' . ( $item->uom ? $item->uom . ' of ' : '' ) . $item->name . ' you bought.' );
		}
		$early = c1904_exp_early_rebuy( $item, $day );
		$flag  = $early ? 'early_rebuy' : '';
		if ( '' === trim( (string) ( $post['item'] ?? '' ) ) ) {
			$post['item'] = $item->name;
		}
	}
	$wpdb->insert(
		c1904_table( 'expenses' ),
		array(
			'category'    => $cat,
			'item'        => mb_substr( sanitize_text_field( $post['item'] ?? '' ), 0, 160 ),
			'quantity'    => $fuel ? '' : mb_substr( sanitize_text_field( $post['quantity'] ?? '' ), 0, 60 ),
			'litres'      => $fuel ? round( $litres, 2 ) : 0,
			'amount'      => $amount,
			'spent_on'    => $day,
			'note'        => mb_substr( sanitize_text_field( $post['note'] ?? '' ), 0, 255 ),
			'proof_url'   => $proof['url'],
			'proof_file'  => $proof['file'],
			'proof_kind'  => $proof['kind'],
			'proof_size'  => $proof['size'],
			'recorded_by' => (int) $uid,
			'status'      => 'OK',
			'created_at'  => c1904_now(),
			'unit'        => $unit,
			'batch'       => $batch,
			'item_id'     => $item ? (int) $item->id : 0,
			'qty_num'     => $item ? round( $qty_num, 2 ) : 0,
			'flag'        => $flag,
		)
	);
	$id = (int) $wpdb->insert_id;
	if ( ! $id ) {
		return new WP_Error( 'c1904_exp', 'The expense could not be saved. Please try again.' );
	}
	if ( $early ) {
		$GLOBALS['c1904_exp_early'] = sprintf( 'Heads up: %s was bought %d days ago and should last at least %d months, so this is flagged as an early re-buy.', $item->name, $early['ago'], round( $early['gap'] / 30 ) );
	}
	c1904_send_expense_alert( c1904_get_expense( $id ) );
	return $id;
}

function c1904_get_expense( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'expenses' ) . ' WHERE id = %d', $id ) ); // phpcs:ignore
}

/** Expenses with spent_on between two dates (inclusive), newest first. Empty from = all time. */
/** Expenses in a date range. A manager who works on one side only gets that side's expenses. */
function c1904_expenses_between( $from, $to ) {
	$rows = c1904_expenses_between_raw( $from, $to );
	$sc   = function_exists( 'c1904_rq_scope' ) ? c1904_rq_scope() : '';
	if ( $sc ) {
		$rows = array_values( array_filter( (array) $rows, fn( $e ) => ( $e->unit ?? 'carwash' ) === $sc ) );
	}
	return $rows;
}

function c1904_expenses_between_raw( $from, $to ) {
	global $wpdb;
	$t = c1904_table( 'expenses' );
	if ( ! $from ) {
		return $wpdb->get_results( "SELECT * FROM $t ORDER BY spent_on DESC, id DESC" ); // phpcs:ignore
	}
	return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE spent_on >= %s AND spent_on <= %s ORDER BY spent_on DESC, id DESC", $from, $to ) ); // phpcs:ignore
}

/** Total spent (not voided) between two dates; empty from = all time. */
function c1904_expense_total( $from = '', $to = '' ) {
	global $wpdb;
	$t = c1904_table( 'expenses' );
	if ( ! $from ) {
		return round( (float) $wpdb->get_var( "SELECT SUM(amount) FROM $t WHERE status = 'OK'" ), 2 ); // phpcs:ignore
	}
	return round( (float) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(amount) FROM $t WHERE status = 'OK' AND spent_on >= %s AND spent_on <= %s", $from, $to ) ), 2 ); // phpcs:ignore
}

function c1904_void_expense( $id, $reason, $uid ) {
	global $wpdb;
	$e = c1904_get_expense( $id );
	if ( ! $e || 'OK' !== $e->status ) {
		return new WP_Error( 'c1904_exp', 'That expense is already voided.' );
	}
	if ( '' === trim( $reason ) ) {
		return new WP_Error( 'c1904_exp', 'Say why the expense is being voided.' );
	}
	$wpdb->update( c1904_table( 'expenses' ), array( 'status' => 'VOID', 'void_reason' => mb_substr( $reason, 0, 255 ), 'voided_by' => (int) $uid ), array( 'id' => (int) $id ) );
	return true;
}

/** Date ranges used on the Expenses screen and the dashboard. */
function c1904_expense_ranges() {
	$today = c1904_today();
	return array(
		'today' => array( 'Today', $today, $today ),
		'week'  => array( 'This week', gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $today ) ) ), $today ),
		'month' => array( 'This month', gmdate( 'Y-m-01', strtotime( $today ) ), $today ),
		'last'  => array( 'Last month', gmdate( 'Y-m-01', strtotime( 'first day of last month', strtotime( $today ) ) ), gmdate( 'Y-m-t', strtotime( 'first day of last month', strtotime( $today ) ) ) ),
		'all'   => array( 'All time', '', '' ),
	);
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( c1904_is_staff_site() && ( c1904_can_expenses() || current_user_can( 'c1904_expense_view' ) ) ) {
			wp_enqueue_style( 'c1904-exp-sides', C1904_URL . 'assets/exp-sides.css', array( 'c1904-app' ), C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/exp-sides.css' ) );
		}
	},
	31
);

/* ---------- Form handling ---------- */

add_action( 'init', 'c1904_expense_handle_post', 9 );

function c1904_expense_handle_post() {
	if ( ! c1904_is_staff_site() || ! c1904_can_expenses() ) {
		return;
	}
	if ( isset( $_GET['c1904_exp_csv'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_c1904'] ?? '' ) ), 'c1904_exp_csv' ) ) {
		c1904_export_expenses_csv( sanitize_key( $_GET['range'] ?? 'month' ) );
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_staff_action'] ) ) {
		// A post bigger than post_max_size arrives with no fields at all.
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && 'expense' === ( $_GET['tab'] ?? '' ) && empty( $_POST ) ) {
			c1904_flash( 'That file is too big to upload. Try a shorter video or a photo.', 'error' );
		}
		return;
	}
	$action = sanitize_key( $_POST['c1904_staff_action'] );
	if ( ! in_array( $action, array( 'log_expense', 'void_expense' ), true ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904s_' . $action ) ) {
		c1904_flash( 'Your session expired. Please try again.', 'error' );
		$_POST = array();
		return;
	}
	$post = wp_unslash( $_POST );
	$me   = get_current_user_id();
	if ( 'log_expense' === $action ) {
		$file = $_FILES['proof'] ?? null; // Gallery pick; camera buttons fall back to their own fields on old phones.
		foreach ( array( 'proof_photo', 'proof_video' ) as $k ) {
			if ( ( ! $file || UPLOAD_ERR_OK !== (int) $file['error'] ) && ! empty( $_FILES[ $k ] ) && UPLOAD_ERR_OK === (int) $_FILES[ $k ]['error'] ) {
				$file = $_FILES[ $k ];
			}
		}
		$r = c1904_record_expense( $post, $file, $me );
		if ( is_wp_error( $r ) ) {
			c1904_flash( $r->get_error_message(), 'error' ); // The form shows again, filled in.
			$_POST['c1904_staff_action'] = ''; // Stop the staff handler looking at it.
			return;
		}
		if ( function_exists( 'c1904_exp_store_extras' ) ) {
			c1904_exp_store_extras( (int) $r ); // More proof photos (expense-extras.php).
		}
		$e   = c1904_get_expense( $r );
		$msg = sprintf( 'Saved: %s · %s%s · %s.', $e->category, c1904_naira( $e->amount ), c1904_expense_qty_text( $e ) ? ' · ' . c1904_expense_qty_text( $e ) : '', c1904_expense_side_label( $e ) );
		if ( ! empty( $GLOBALS['c1904_exp_early'] ) ) {
			$msg .= ' ' . $GLOBALS['c1904_exp_early'];
		}
		if ( ! empty( $post['add_another'] ) ) {
			c1904_redirect_with( c1904_staff_link( 'expense', array( 'same' => (int) $e->id ) ), $msg . ' Add the next item from the same receipt.' );
		}
		c1904_redirect_with( c1904_staff_link( 'expenses' ), $msg );
	}
	if ( ! current_user_can( 'c1904_manage' ) ) {
		c1904_redirect_with( c1904_staff_link( 'expenses' ), 'Only a manager can void an expense.', true );
	}
	$r = c1904_void_expense( (int) ( $post['expense_id'] ?? 0 ), sanitize_text_field( $post['reason'] ?? '' ), $me );
	$base = remove_query_arg( array( 'c1904_msg', 'c1904_err' ), c1904_back_url( c1904_staff_link( 'expenses' ) ) );
	c1904_redirect_with( $base, is_wp_error( $r ) ? $r->get_error_message() : 'Expense voided.', is_wp_error( $r ) );
}

function c1904_litres( $l ) {
	$l = (float) $l;
	return rtrim( rtrim( number_format( $l, 2 ), '0' ), '.' ) . ' ' . ( 1.0 === $l ? 'litre' : 'litres' );
}

/* ---------- Screens ---------- */

/** Top of the Expenses screen: today's spend, and the buttons for logging. */
function c1904_expense_head() {
	global $wpdb;
	$r     = c1904_expense_ranges();
	$today = c1904_expense_total( $r['today'][1], $r['today'][2] );
	$n     = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . c1904_table( 'expenses' ) . " WHERE status = 'OK' AND spent_on = %s", $r['today'][1] ) ); // phpcs:ignore
	echo '<div class="ui-exphead"><div class="ui-exphead__hero"><small>Spent today</small><b>' . esc_html( c1904_naira( $today ) ) . '</b><small>' . (int) $n . ( 1 === $n ? ' item' : ' items' ) . ' logged</small>';
	echo '<div class="ui-exphead__row"><span>This week <b>' . esc_html( c1904_naira( c1904_expense_total( $r['week'][1], $r['week'][2] ) ) ) . '</b></span><span>This month <b>' . esc_html( c1904_naira( c1904_expense_total( $r['month'][1], $r['month'][2] ) ) ) . '</b></span></div></div>';
	if ( ! c1904_can_expenses() ) {
		echo '</div>';
		if ( function_exists( 'c1904_exp_review_banner' ) ) {
			c1904_exp_review_banner();
		}
		return;
	}
	echo '<div class="ui-exphead__btns">';
	if ( function_exists( 'c1904_staff_screen_exp_day' ) ) {
		echo '<a class="ui-btn ui-btn--block ui-exphead__main" href="' . esc_url( c1904_staff_link( 'exp_day' ) ) . '">' . c1904_icon( 'plus' ) . 'Log today\'s purchases</a>'; // phpcs:ignore
	}
	echo '<a class="ui-btn ui-btn--ghost" href="' . esc_url( c1904_staff_link( 'expense' ) ) . '">Add one expense</a>';
	if ( function_exists( 'c1904_exp_price_movers' ) ) {
		echo '<a class="ui-btn ui-btn--ghost" href="' . esc_url( c1904_staff_link( 'exp_items' ) ) . '">Items and prices</a>';
	}
	echo '</div></div>';
	if ( function_exists( 'c1904_exp_review_banner' ) ) {
		c1904_exp_review_banner();
	}
}

/** Totals tiles: today, this week, this month, all time. */
function c1904_expense_kpis() {
	$r = c1904_expense_ranges();
	echo '<div class="ui-kpis ui-kpis--spend ui-kpis--page">';
	echo '<div class="ui-kpi ui-kpi--hero ui-kpi--spend"><span>Spent this week</span><b>' . esc_html( c1904_naira( c1904_expense_total( $r['week'][1], $r['week'][2] ) ) ) . '</b><small>Since Monday</small></div>';
	echo '<div class="ui-kpi"><span>Today</span><b>' . esc_html( c1904_naira( c1904_expense_total( $r['today'][1], $r['today'][2] ) ) ) . '</b></div>';
	echo '<div class="ui-kpi"><span>This month</span><b>' . esc_html( c1904_naira( c1904_expense_total( $r['month'][1], $r['month'][2] ) ) ) . '</b></div>';
	echo '<div class="ui-kpi"><span>All time</span><b>' . esc_html( c1904_naira( c1904_expense_total() ) ) . '</b></div>';
	echo '</div>';
}

function c1904_staff_screen_expenses() {
	if ( function_exists( 'c1904_rq_route' ) && c1904_rq_route() ) {
		return; // Requisitions and stock draw their own screens (requisitions.php).
	}
	$ranges = c1904_expense_ranges();
	$def    = function_exists( 'c1904_hr_only' ) && c1904_hr_only() ? 'today' : 'month';
	$key    = sanitize_key( $_GET['range'] ?? $def );
	$key    = isset( $ranges[ $key ] ) ? $key : $def;
	$cat    = sanitize_text_field( wp_unslash( $_GET['cat'] ?? '' ) );
	$range  = $ranges[ $key ];
	$sides  = c1904_expense_sides();
	$side   = sanitize_key( $_GET['side'] ?? '' );
	$side   = isset( $sides[ $side ] ) ? $side : '';
	$rows   = c1904_expenses_between( $range[1], $range[2] );
	$ok_all = array_filter( $rows, fn( $e ) => 'OK' === $e->status );
	if ( $side ) {
		$rows = array_filter( $rows, fn( $e ) => ( $e->unit ?? 'carwash' ) === $side );
	}
	$ok = array_filter( $rows, fn( $e ) => 'OK' === $e->status );

	c1904_expense_head();

	echo '<div class="ui-hscroll ui-ranges">';
	foreach ( $ranges as $k => $r ) {
		echo '<a class="ui-chip ' . ( $k === $key ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'expenses', array( 'range' => $k, 'side' => $side ) ) ) . '">' . esc_html( $r[0] ) . '</a>';
	}
	echo '</div>';

	// By side: Car Wash, Cafe and Both (shared) are kept apart, never split.
	$sum = array( 'carwash' => 0, 'cafe' => 0, 'both' => 0 );
	foreach ( $ok_all as $e ) {
		$u         = $e->unit ?? 'carwash';
		$sum[ $u ] = ( $sum[ $u ] ?? 0 ) + (float) $e->amount;
	}
	echo '<div class="ui-sidekpis">';
	foreach ( $sides as $k => $l ) {
		echo '<a class="ui-sidekpi ui-side--' . esc_attr( $k ) . ( $side === $k ? ' is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'expenses', array( 'range' => $key, 'side' => $side === $k ? '' : $k ) ) ) . '"><span>' . esc_html( $l ) . '</span><b>' . esc_html( c1904_naira( $sum[ $k ] ) ) . '</b></a>';
	}
	echo '</div>';

	if ( function_exists( 'c1904_exp_price_movers' ) ) {
		if ( c1904_can_expenses() ) {
			c1904_exp_price_movers();
		}
	}

	if ( function_exists( 'c1904_exp_fuel_panel' ) ) {
		c1904_exp_fuel_panel( $ok_all, $key, $side, $cat ); // Fuel for Car Wash and Cafe (expense-extras.php).
	}

	// By category.
	$by = array();
	foreach ( $ok as $e ) {
		$by[ $e->category ] = array( ( $by[ $e->category ][0] ?? 0 ) + 1, ( $by[ $e->category ][1] ?? 0 ) + (float) $e->amount, ( $by[ $e->category ][2] ?? 0 ) + (float) $e->litres );
	}
	uasort( $by, fn( $a, $b ) => $b[1] <=> $a[1] );
	$total = array_sum( array_column( $by, 1 ) );
	$max   = $by ? max( array_column( $by, 1 ) ) : 1;
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>' . esc_html( $range[0] ) . ': ' . esc_html( c1904_naira( $total ) ) . '</h3></div><div class="ui-card ui-bars ui-bars--spend">';
	if ( ! $by ) {
		echo '<p class="ui-fine">No expenses in this period.</p>';
	}
	foreach ( $by as $name => $t ) {
		$extra = c1904_expense_qty_text( (object) array( 'category' => $name, 'litres' => $t[2] ) );
		$extra = $extra ? ' · ' . $extra : '';
		$on    = strtolower( $cat ) === strtolower( $name );
		echo '<a class="ui-bar' . ( $on ? ' is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'expenses', array( 'range' => $key, 'side' => $side, 'cat' => $on ? '' : $name ) ) . '#list' ) . '"><span>' . esc_html( $name ) . ' <small>× ' . (int) $t[0] . esc_html( $extra ) . '</small></span><b>' . esc_html( c1904_naira( $t[1] ) ) . '</b><i style="width:' . esc_attr( max( 3, round( $t[1] / max( 1, $max ) * 100 ) ) ) . '%"></i></a>';
	}
	echo '</div></section>';

	if ( $cat ) {
		$rows = array_filter( $rows, fn( $e ) => strtolower( $e->category ) === strtolower( $cat ) );
	}
	echo '<section class="ui-sec" id="list"><div class="ui-sec__head"><h3>' . esc_html( $cat ? $cat : 'All expenses' ) . '</h3>';
	if ( $cat ) {
		echo '<a class="ui-link" href="' . esc_url( c1904_staff_link( 'expenses', array( 'range' => $key, 'side' => $side ) ) . '#list' ) . '">Show all</a>';
	}
	echo '</div>';
	c1904_expense_cards( $rows );
	echo '</section>';
	if ( $rows ) {
		echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( add_query_arg( array( 'c1904_exp_csv' => 1, 'range' => $key, 'side' => $side, '_c1904' => wp_create_nonce( 'c1904_exp_csv' ) ), home_url( '/' ) ) ) . '">' . c1904_icon( 'download' ) . 'Download for Excel (CSV)</a>'; // phpcs:ignore
	}
}

function c1904_expense_cards( $rows ) {
	echo '<div class="ui-list">';
	if ( ! $rows ) {
		echo c1904_empty( 'receipt', 'No expenses yet', 'Fuel, water, electricity and washing materials you log show up here.', ( c1904_can_expenses() ? '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_staff_link( 'expense' ) ) . '">Add an expense</a>' : '' ) ); // phpcs:ignore
	}
	foreach ( $rows as $e ) {
		$by   = get_userdata( $e->recorded_by );
		$void = 'VOID' === $e->status;
		$qty  = c1904_expense_qty_text( $e );
		$mea  = c1904_expense_measure( $e->category );
		$what = $qty ? $qty : trim( $e->item . ( $e->quantity ? ' · ' . $e->quantity : '' ), ' ·' );
		?>
		<details class="ui-wash ui-exp <?php echo $void ? 'is-void' : ''; ?>">
			<summary>
				<span class="ui-item__icon ui-exp__icon"><?php echo c1904_expense_icon( $e->category ); // phpcs:ignore ?></span>
				<span class="ui-item__body"><b><?php echo esc_html( $e->category ); ?> <em class="ui-side-tag ui-side--<?php echo esc_attr( $e->unit ?? 'carwash' ); ?>"><?php echo esc_html( c1904_expense_side_label( $e ) ); ?></em><?php echo ! empty( $e->flag ) ? ' <em class="ui-side-tag ui-side--both">Early re-buy</em>' : ''; // phpcs:ignore ?><?php echo function_exists( 'c1904_exp_review_badge' ) ? c1904_exp_review_badge( $e->id ) : ''; // phpcs:ignore ?></b><?php echo $what ? '<small class="ui-wash__car">' . esc_html( $what ) . '</small>' : ''; // phpcs:ignore ?><small><?php echo esc_html( $by ? $by->display_name : '' ); ?></small></span>
				<span class="ui-item__end"><b><?php echo esc_html( c1904_naira( $e->amount ) ); ?></b><small><?php echo esc_html( $void ? 'VOID' : mysql2date( 'D j M', $e->spent_on . ' 12:00:00' ) ); ?></small></span>
			</summary>
			<dl>
				<?php if ( $e->item && $qty ) : ?><dt>Item</dt><dd><?php echo esc_html( $e->item ); ?></dd><?php endif; ?>
				<?php if ( $qty ) : ?><dt><?php echo esc_html( $mea['label'] ); ?></dt><dd><?php echo esc_html( $qty . ' · ' . c1904_naira( $e->amount / $e->litres ) . ' per ' . $mea['one'] ); ?></dd><?php endif; ?>
				<?php if ( $e->item && ! $qty ) : ?><dt>What was bought</dt><dd><?php echo esc_html( $e->item ); ?></dd><?php endif; ?>
				<?php if ( $e->quantity ) : ?><dt>Quantity</dt><dd><?php echo esc_html( $e->quantity ); ?></dd><?php endif; ?>
				<dt>Side</dt><dd><?php echo esc_html( c1904_expense_side_label( $e ) ); ?></dd>
				<?php if ( function_exists( 'c1904_exp_unit_price' ) && ( (float) ( $e->qty_num ?? 0 ) > 0 ) ) : ?><dt>Quantity bought</dt><dd><?php echo esc_html( rtrim( rtrim( number_format( (float) $e->qty_num, 2 ), '0' ), '.' ) . ' · ' . c1904_exp_money( c1904_exp_unit_price( $e ) ) . ' each' ); ?></dd><?php endif; ?>
				<?php if ( ! empty( $e->flag ) ) : ?><dt>Flag</dt><dd>Bought again before its minimum gap (early re-buy)</dd><?php endif; ?>
				<dt>Date</dt><dd><?php echo esc_html( mysql2date( 'l j F Y', $e->spent_on . ' 12:00:00' ) ); ?></dd>
				<?php if ( $e->note ) : ?><dt>Note</dt><dd><?php echo esc_html( $e->note ); ?></dd><?php endif; ?>
				<dt>Logged by</dt><dd><?php echo esc_html( ( $by ? $by->display_name : '' ) . ' · ' . mysql2date( 'j M, g:i a', $e->created_at ) ); ?></dd>
				<?php if ( $void ) : ?><dt>Voided</dt><dd><?php $vb = get_userdata( $e->voided_by ); echo esc_html( $e->void_reason . ( $vb ? ' (' . $vb->display_name . ')' : '' ) ); ?></dd><?php endif; ?>
			</dl>
			<div class="ui-exp__proof">
				<?php if ( 'video' === $e->proof_kind ) : ?>
					<video src="<?php echo esc_url( c1904_private_file_url( 'expense', $e->id ) ); ?>" controls playsinline preload="metadata"></video>
				<?php else : ?>
					<a href="<?php echo esc_url( c1904_private_file_url( 'expense', $e->id ) ); ?>" target="_blank" rel="noopener"><img src="<?php echo esc_url( c1904_private_file_url( 'expense', $e->id ) ); ?>" alt="Proof for <?php echo esc_attr( $e->category ); ?>" loading="lazy"></a>
				<?php endif; ?>
				<a class="ui-link" href="<?php echo esc_url( c1904_private_file_url( 'expense', $e->id ) ); ?>" target="_blank" rel="noopener"><?php echo c1904_icon( 'download' ); // phpcs:ignore ?>Open the proof</a>
				<?php if ( function_exists( 'c1904_exp_extra_gallery' ) ) { c1904_exp_extra_gallery( $e ); } ?>
			</div>
			<?php if ( function_exists( 'c1904_exp_review_card' ) ) { c1904_exp_review_card( $e ); } ?>
			<?php if ( ! $void && current_user_can( 'c1904_manage' ) ) : ?>
				<form method="post" class="ui-voidform" data-void>
					<?php echo c1904_s_nonce( 'void_expense' ); // phpcs:ignore ?>
					<input type="hidden" name="expense_id" value="<?php echo (int) $e->id; ?>">
					<input type="text" name="reason" required placeholder="Reason for voiding" aria-label="Reason for voiding">
					<button class="ui-btn ui-btn--sm ui-btn--danger">Void</button>
				</form>
			<?php endif; ?>
		</details>
		<?php
	}
	echo '</div>';
}

function c1904_staff_screen_expense() {
	$p    = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? wp_unslash( $_POST ) : array();
	$v    = array(
		'category'       => sanitize_text_field( $p['category'] ?? ( $_GET['cat'] ?? '' ) ),
		'category_other' => sanitize_text_field( $p['category_other'] ?? '' ),
		'amount'         => sanitize_text_field( $p['amount'] ?? '' ),
		'litres'         => sanitize_text_field( $p['litres'] ?? '' ),
		'item'           => sanitize_text_field( $p['item'] ?? '' ),
		'quantity'       => sanitize_text_field( $p['quantity'] ?? '' ),
		'spent_on'       => sanitize_text_field( $p['spent_on'] ?? c1904_today() ),
		'note'           => sanitize_text_field( $p['note'] ?? '' ),
		'unit'           => sanitize_key( $p['unit'] ?? ( $_GET['side'] ?? '' ) ),
		'item_id'        => (int) ( $p['item_id'] ?? ( $_GET['item_id'] ?? 0 ) ),
		'qty_num'        => sanitize_text_field( $p['qty_num'] ?? '' ),
	);
	// "Add another item": the receipt proof from the first item is reused.
	$same = (int) ( $p['same'] ?? ( $_GET['same'] ?? 0 ) );
	$src  = $same ? c1904_get_expense( $same ) : null;
	if ( $src && $src->proof_file ) {
		if ( ! $p ) {
			$v['unit']     = $src->unit ?? '';
			$v['spent_on'] = $src->spent_on;
		}
	} else {
		$src  = null;
		$same = 0;
	}
	$opts = array();
	foreach ( c1904_expense_categories() as $c ) {
		$opts[] = array( $c, '' );
	}
	foreach ( c1904_expense_custom_categories() as $c ) {
		$opts[] = array( $c, 'Used before' );
	}
	$opts[] = array( 'Other', 'Type your own' );
	$mea    = c1904_expense_measure( $v['category'] );
	$fuel   = (bool) $mea;
	$mea    = $mea ? $mea : c1904_expense_measure( 'fuel' );
	$other  = 'other' === strtolower( $v['category'] );
	?>
	<form method="post" enctype="multipart/form-data" class="ui-form ui-log ui-expform" autocomplete="off" data-expense data-busy>
		<?php echo c1904_s_nonce( 'log_expense' ); // phpcs:ignore ?>
		<?php if ( $src ) : ?>
			<input type="hidden" name="same" value="<?php echo (int) $src->id; ?>">
			<p class="ui-fine ui-exp-same"><?php echo c1904_icon( 'receipt' ); // phpcs:ignore ?>Another item from the same receipt (<?php echo esc_html( $src->category . ' · ' . c1904_naira( $src->amount ) ); ?>). The proof is already attached.</p>
		<?php endif; ?>
		<script type="application/json" data-exp-cats><?php echo wp_json_encode( $opts ); ?></script>

		<section class="ui-step">
			<h3><span>1</span>Which side is it for?</h3>
			<div class="ui-sidepick" role="radiogroup" aria-label="Side of the business">
				<?php foreach ( c1904_expense_sides() as $k => $l ) : ?>
					<label class="ui-sidepick__opt ui-side--<?php echo esc_attr( $k ); ?>"><input type="radio" name="unit" value="<?php echo esc_attr( $k ); ?>" <?php checked( $v['unit'], $k ); ?> required><span><b><?php echo esc_html( $l ); ?></b><small><?php echo esc_html( array( 'carwash' => 'Washing, fuel, water', 'cafe' => 'Kitchen, drinks, supplies', 'both' => 'Shared by both sides' )[ $k ] ); ?></small></span></label>
				<?php endforeach; ?>
			</div>
		</section>

		<section class="ui-step">
			<h3><span>2</span>What was it for?</h3>
			<label class="ui-field"><span>Category</span>
				<button type="button" class="ui-picker" data-exp-cat-btn><?php echo c1904_icon( 'search' ); // phpcs:ignore ?><span data-exp-cat-label><?php echo esc_html( $v['category'] ? $v['category'] : 'Search or pick a category' ); ?></span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></button>
				<input type="hidden" name="category" value="<?php echo esc_attr( $v['category'] ); ?>" data-exp-cat>
			</label>
			<div class="ui-hscroll ui-exp-quick" aria-label="Quick pick">
				<?php foreach ( c1904_expense_categories() as $c ) : ?>
					<button type="button" class="ui-chip <?php echo strtolower( $c ) === strtolower( $v['category'] ) ? 'is-on' : ''; ?>" data-exp-quick="<?php echo esc_attr( $c ); ?>"><?php echo c1904_expense_icon( $c ); // phpcs:ignore ?><?php echo esc_html( $c ); ?></button>
				<?php endforeach; ?>
				<button type="button" class="ui-chip <?php echo $other ? 'is-on' : ''; ?>" data-exp-quick="Other"><?php echo c1904_icon( 'receipt' ); // phpcs:ignore ?>Other</button>
			</div>
			<label class="ui-field" data-exp-other <?php echo $other ? '' : 'hidden'; ?>><span>What kind of expense?</span><input type="text" name="category_other" value="<?php echo esc_attr( $v['category_other'] ); ?>" placeholder="e.g. Generator repair, Transport" autocapitalize="sentences" maxlength="80"></label>
			<?php if ( function_exists( 'c1904_exp_form_items' ) ) { c1904_exp_form_items( $v['item_id'], $v['qty_num'] ); } ?>
		</section>

		<section class="ui-step">
			<h3><span>3</span>Amount and details</h3>
			<div class="ui-row2">
				<label class="ui-field"><span>Amount spent</span><span class="ui-money"><i>₦</i><input type="text" name="amount" inputmode="decimal" required value="<?php echo esc_attr( $v['amount'] ); ?>" placeholder="0" data-exp-amount></span></label>
				<label class="ui-field" data-exp-fuel <?php echo $fuel ? '' : 'hidden'; ?>><span data-exp-mlabel><?php echo esc_html( $mea['field'] ); ?></span><span class="ui-money ui-money--end"><input type="text" name="litres" inputmode="decimal" value="<?php echo esc_attr( $v['litres'] ); ?>" placeholder="0" data-exp-litres <?php echo $fuel ? 'required' : ''; ?>><i data-exp-munit><?php echo esc_html( $mea['short'] ); ?></i></span></label>
				<script type="application/json" data-exp-measures><?php echo wp_json_encode( array( 'fuel' => c1904_expense_measure( 'fuel' ), 'electricity' => c1904_expense_measure( 'electricity' ) ) ); ?></script>
			</div>
			<p class="ui-fine" data-exp-rate hidden></p>
			<div class="ui-row2" data-exp-items <?php echo $fuel ? 'hidden' : ''; ?>>
				<label class="ui-field"><span>Item bought <small>optional</small></span><input type="text" name="item" value="<?php echo esc_attr( $v['item'] ); ?>" placeholder="e.g. Car shampoo, sponges" data-exp-item autocapitalize="sentences"></label>
				<label class="ui-field"><span>Quantity <small>optional</small></span><input type="text" name="quantity" value="<?php echo esc_attr( $v['quantity'] ); ?>" placeholder="e.g. 2 gallons" data-exp-qty></label>
			</div>
			<div class="ui-row2">
				<label class="ui-field"><span>Date</span><input type="date" name="spent_on" value="<?php echo esc_attr( $v['spent_on'] ); ?>" max="<?php echo esc_attr( c1904_today() ); ?>" required></label>
				<label class="ui-field"><span>Note <small>optional</small></span><input type="text" name="note" value="<?php echo esc_attr( $v['note'] ); ?>" placeholder="e.g. Olat-Deen station" autocapitalize="sentences"></label>
			</div>
		</section>

		<section class="ui-step" <?php echo $src ? 'hidden' : ''; ?>>
			<h3><span>4</span>Receipt and photos</h3>
			<p class="ui-fine" data-exp-proof-hint><?php echo $fuel ? esc_html( $mea['hint'] ) : 'Snap the receipt, the payment alert or the items bought. A short video works too.'; ?></p>
			<div class="ui-row2 ui-exp-cams">
				<label class="ui-btn ui-btn--ghost ui-exp-cam"><input type="file" name="proof_photo" accept="image/*" capture="environment" data-exp-cam><?php echo c1904_icon( 'camera' ); // phpcs:ignore ?>Take photo</label>
				<label class="ui-btn ui-btn--ghost ui-exp-cam"><input type="file" name="proof_video" accept="video/*" capture="environment" data-exp-cam><?php echo c1904_icon( 'video' ); // phpcs:ignore ?>Record video</label>
			</div>
			<label class="ui-upload" data-exp-drop>
				<input type="file" name="proof" accept="image/*,video/*" <?php echo $src ? '' : 'required'; ?> data-exp-file>
				<span class="ui-upload__empty"><?php echo c1904_icon( 'image' ); // phpcs:ignore ?><b>Choose from your phone</b><small>A photo or video you already have. Proof is required.</small></span>
				<span class="ui-upload__full" hidden><span class="ui-upload__media" data-exp-preview></span><span class="ui-upload__meta"><b data-exp-name></b><small data-exp-size></small><em>Tap to change</em></span></span>
			</label>
			<?php if ( function_exists( 'c1904_exp_more_photos' ) ) { c1904_exp_more_photos( (bool) $src ); } ?>
		</section>

		<button class="ui-btn ui-btn--ghost ui-btn--block ui-exp-more" type="submit" name="add_another" value="1"><?php echo c1904_icon( 'plus' ); // phpcs:ignore ?>Save and add another item</button>
		<p class="ui-fine ui-exp-more__hint">Several things on one receipt? Save this item, then add the next with its own category and side. The proof is reused.</p>

		<div class="ui-dock" data-dock>
			<div class="ui-dock__sum"><small data-exp-sumlabel><?php echo esc_html( $v['category'] ? $v['category'] : 'New expense' ); ?></small><b data-exp-sum>₦<?php echo esc_html( number_format( (float) str_replace( ',', '', $v['amount'] ) ) ); ?></b></div>
			<button class="ui-btn" type="submit">Save expense</button>
		</div>
	</form>
	<?php
}

/* ---------- Dashboard section ---------- */

/** Expense tiles on the Stats screen: week, month, all time and what is left after expenses this month. */
function c1904_dashboard_expenses( $month_sales, $week_sales ) {
	if ( ! c1904_can_expenses() ) {
		return;
	}
	$r     = c1904_expense_ranges();
	$week  = c1904_expense_total( $r['week'][1], $r['week'][2] );
	$month = c1904_expense_total( $r['month'][1], $r['month'][2] );
	$all   = c1904_expense_total();
	$left  = (int) $month_sales - $month;
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Expenses</h3><a class="ui-link" href="' . esc_url( c1904_staff_link( 'expenses' ) ) . '">See all</a></div><div class="ui-kpis ui-kpis--spend">';
	echo '<div class="ui-kpi"><span>Spent this week</span><b>' . esc_html( c1904_naira( $week ) ) . '</b><small>' . esc_html( c1904_naira( $week_sales ) ) . ' taken</small></div>';
	echo '<div class="ui-kpi"><span>Spent this month</span><b>' . esc_html( c1904_naira( $month ) ) . '</b><small>' . esc_html( c1904_naira( $month_sales ) ) . ' taken</small></div>';
	echo '<div class="ui-kpi"><span>Spent all time</span><b>' . esc_html( c1904_naira( $all ) ) . '</b></div>';
	echo '<div class="ui-kpi ui-kpi--net ' . ( $left < 0 ? 'is-down' : 'is-up' ) . '"><span>Left this month</span><b>' . esc_html( ( $left < 0 ? '−' : '' ) . c1904_naira( abs( $left ) ) ) . '</b><small>Sales minus expenses</small></div>';
	echo '</div></section>';
}

/* ---------- Email ---------- */

/** Everyone who should hear about a new expense: CEOs and super admins, not the person who logged it. */
function c1904_expense_watchers( $except = 0 ) {
	$to   = array();
	$site = get_blog_id_from_url( C1904_STAFF_DOMAIN );
	foreach ( get_users( array( 'blog_id' => $site ? $site : get_current_blog_id(), 'role' => 'c1904_ceo' ) ) as $u ) {
		$to[ $u->ID ] = $u->user_email;
	}
	foreach ( get_super_admins() as $login ) {
		$a = get_user_by( 'login', $login );
		if ( $a ) {
			$to[ $a->ID ] = $a->user_email;
		}
	}
	unset( $to[ (int) $except ] );
	return array_values( array_unique( $to ) );
}

function c1904_send_expense_alert( $e ) {
	if ( ! $e || ! empty( $GLOBALS['c1904_exp_quiet'] ) ) {
		return;
	}
	$to = c1904_expense_watchers( $e->recorded_by );
	if ( ! $to ) {
		return;
	}
	$by   = get_userdata( $e->recorded_by );
	$rows = array( 'Category' => $e->category, 'Amount' => c1904_naira( $e->amount ) );
	$mea = c1904_expense_measure( $e->category );
	if ( $mea && (float) $e->litres > 0 ) {
		$rows[ $mea['label'] ]          = c1904_expense_qty_text( $e );
		$rows[ 'Per ' . $mea['one'] ] = c1904_naira( $e->amount / $e->litres );
	}
	if ( $e->item ) {
		$rows['What was bought'] = $e->item;
	}
	if ( $e->quantity ) {
		$rows['Quantity'] = $e->quantity;
	}
	$rows['Date'] = mysql2date( 'D j M Y', $e->spent_on . ' 12:00:00' );
	if ( $e->note ) {
		$rows['Note'] = $e->note;
	}
	$rows['Logged by'] = $by ? $by->display_name : '';
	$r                 = c1904_expense_ranges();
	$rows['Spent this month'] = c1904_naira( c1904_expense_total( $r['month'][1], $r['month'][2] ) );
	// Proofs are private, so the email links to them (opens in the staff app) instead of showing them.
	$proof = '<p style="margin:0 0 24px"><a href="' . esc_url( c1904_private_file_url( 'expense', $e->id ) ) . '" style="color:#1F4FD8;font-weight:700">' . ( 'image' === $e->proof_kind ? 'See the proof photo' : 'Watch the proof video' ) . '</a> <span style="color:#5A6170;font-size:13px">(log in to the staff app to open it)</span></p>';
	c1904_send_email(
		$to,
		sprintf( 'Expense: %s · %s', $e->category, c1904_naira( $e->amount ) ),
		array(
			'title'     => esc_html( c1904_naira( $e->amount ) ) . ' spent on ' . esc_html( strtolower( $e->category ) ) . '.',
			'eyebrow'   => '1904 Expenses',
			'tone'      => 'coral',
			'preheader' => ( $by ? $by->display_name : 'A manager' ) . ' logged ' . c1904_naira( $e->amount ) . ' for ' . $e->category . '.',
			'intro'     => '<p style="margin:0">' . esc_html( $by ? $by->display_name : 'A manager' ) . ' logged a new expense with proof.</p>',
			'body'      => c1904_email_rows( $rows ) . $proof,
			'cta'       => array( 'See all expenses', c1904_staff_url( '/?tab=expenses' ) ),
		)
	);
}

/* ---------- Export ---------- */

function c1904_export_expenses_csv( $key ) {
	$ranges = c1904_expense_ranges();
	$r      = $ranges[ $key ] ?? $ranges['month'];
	$rows   = c1904_expenses_between( $r[1], $r[2] );
	$sd     = sanitize_key( $_GET['side'] ?? '' );
	if ( isset( c1904_expense_sides()[ $sd ] ) ) {
		$rows = array_filter( $rows, fn( $e ) => ( $e->unit ?? 'carwash' ) === $sd );
	}
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="1904-expenses-' . sanitize_title( $r[0] ) . '-' . c1904_today() . '.csv"' );
	$f = fopen( 'php://output', 'w' );
	fwrite( $f, "\xEF\xBB\xBF" );
	fputcsv( $f, array( 'Date', 'Side', 'Category', 'What was bought', 'Quantity', 'Litres', 'Units', 'Amount (NGN)', 'Note', 'Logged by', 'Logged at', 'Proof', 'Status', 'Void reason', 'Receipt group' ) );
	foreach ( $rows as $e ) {
		$by = get_userdata( $e->recorded_by );
		fputcsv( $f, c1904_csv_safe( array( $e->spent_on, c1904_expense_side_label( $e ), $e->category, $e->item, $e->quantity, (float) $e->litres > 0 && c1904_is_fuel( $e->category ) ? (float) $e->litres : '', (float) $e->litres > 0 && 'electricity' === strtolower( $e->category ) ? (float) $e->litres : '', $e->amount, $e->note, $by ? $by->display_name : '', $e->created_at, $e->proof_file ? c1904_private_file_url( 'expense', $e->id ) : '', $e->status, $e->void_reason, $e->batch ?? '' ) ) );
	}
	fclose( $f );
	exit;
}

require_once __DIR__ . '/expense-items.php';
require_once __DIR__ . '/expense-day.php';

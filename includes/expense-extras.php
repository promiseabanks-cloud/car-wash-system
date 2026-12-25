<?php
/**
 * Expense extras (staff app):
 *  - amounts with kobo (38,456.98): column becomes DECIMAL(14,2), one parser for every form;
 *  - several proof photos or videos per expense, kept in their own table so the first proof,
 *    the proof link in emails and the CSV keep working as before.
 * The hooks in expenses.php are one-liners that call the functions below.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const C1904_EXP_EXTRA_MAX = 8;

/**
 * Turns what a person typed into naira with kobo.
 * "38,456.98" and "38456.98" are 38456.98. "38,456,98" (comma before the kobo) is read the same way.
 * "1,500" is 1500. Anything else that is not a number is 0.
 */
function c1904_parse_money( $s ) {
	$s = preg_replace( '/[^0-9.,]/', '', (string) $s );
	if ( '' === $s ) {
		return 0.0;
	}
	if ( false === strpos( $s, '.' ) && preg_match( '/,(\d{1,2})$/', $s ) ) {
		$s = preg_replace( '/,(\d{1,2})$/', '.$1', $s ); // Comma used as the decimal mark.
	}
	$s = str_replace( ',', '', $s );
	if ( substr_count( $s, '.' ) > 1 ) { // 1.234.56: keep the last dot as the decimal point.
		$p = strrpos( $s, '.' );
		$s = str_replace( '.', '', substr( $s, 0, $p ) ) . substr( $s, $p );
	}
	return round( (float) $s, 2 );
}

/** Makes the database ready: amount with kobo, and the table for the extra proofs. Runs once. */
function c1904_exp_migrate( $force = false ) {
	global $wpdb;
	if ( ! $force && (int) get_site_option( 'c1904_exp3_db', 0 ) >= 2 ) {
		return;
	}
	$t   = c1904_table( 'expenses' );
	$col = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM ' . $t . ' LIKE %s', 'amount' ) ); // phpcs:ignore
	if ( ! $col ) {
		return; // Not this site's table.
	}
	if ( false === stripos( (string) $col->Type, 'decimal' ) ) { // phpcs:ignore WordPress.NamingConventions
		$wpdb->query( "ALTER TABLE $t MODIFY amount DECIMAL(14,2) NOT NULL DEFAULT 0" ); // phpcs:ignore
	}
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'expense_files' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		expense_id bigint(20) unsigned NOT NULL,
		proof_url varchar(255) NOT NULL DEFAULT '',
		proof_file varchar(255) NOT NULL DEFAULT '',
		proof_kind varchar(10) NOT NULL DEFAULT '',
		proof_size bigint(20) NOT NULL DEFAULT 0,
		label varchar(40) NOT NULL DEFAULT '',
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY expense_id (expense_id)
		) " . $wpdb->get_charset_collate() . ';'
	);
	$col = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM ' . $t . ' LIKE %s', 'amount' ) ); // phpcs:ignore
	$lab = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM ' . c1904_table( 'expense_files' ) . ' LIKE %s', 'label' ) ); // phpcs:ignore
	if ( $col && $lab && false !== stripos( (string) $col->Type, 'decimal' ) ) { // phpcs:ignore WordPress.NamingConventions
		update_site_option( 'c1904_exp3_db', 2 );
	}
}
add_action(
	'init',
	function () {
		if ( function_exists( 'c1904_is_staff_site' ) && c1904_is_staff_site() ) {
			c1904_exp_migrate();
		}
	},
	3
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( function_exists( 'c1904_is_staff_site' ) && c1904_is_staff_site() && in_array( sanitize_key( $_GET['tab'] ?? '' ), array( 'expense', 'expenses' ), true ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$v = C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/expense-extras.js' );
			wp_enqueue_style( 'c1904-exp-extras', C1904_URL . 'assets/expense-extras.css', array(), C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/expense-extras.css' ) );
			wp_enqueue_script( 'c1904-exp-extras', C1904_URL . 'assets/expense-extras.js', array(), $v, true );
		}
	},
	32
);

/* ---------- Saving the extra proofs ---------- */

/** Picks the extra uploads (name proof_more[]) out of $_FILES into a plain list. */
function c1904_exp_extra_uploads() {
	$f = $_FILES['proof_more'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $f || ! isset( $f['name'] ) || ! is_array( $f['name'] ) ) {
		return array();
	}
	$out = array();
	foreach ( array_keys( $f['name'] ) as $i ) {
		if ( UPLOAD_ERR_NO_FILE === (int) $f['error'][ $i ] ) {
			continue;
		}
		$out[] = array(
			'name'     => $f['name'][ $i ],
			'type'     => $f['type'][ $i ],
			'tmp_name' => $f['tmp_name'][ $i ],
			'error'    => $f['error'][ $i ],
			'size'     => $f['size'][ $i ],
		);
	}
	return $out;
}

/** After the expense is saved: stores up to eight more photos or videos for it. Returns how many were kept. */
function c1904_exp_store_extras( $expense_id ) {
	global $wpdb;
	$e = c1904_get_expense( (int) $expense_id );
	if ( ! $e || ! empty( $_POST['same'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		return 0;
	}
	$kept = 0;
	$fail = 0;
	// Pump meter photo: its own labelled upload, kept with the proof.
	$meter = $_FILES['proof_meter'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification
	if ( $meter && ! is_array( $meter['name'] ?? null ) && UPLOAD_ERR_NO_FILE !== (int) ( $meter['error'] ?? UPLOAD_ERR_NO_FILE ) ) {
		$p = c1904_store_expense_proof( $meter, $e->category );
		if ( is_wp_error( $p ) ) {
			$GLOBALS['c1904_exp_early'] = trim( ( $GLOBALS['c1904_exp_early'] ?? '' ) . ' The meter photo could not be saved (' . $p->get_error_message() . ')' );
		} else {
			$wpdb->insert( c1904_table( 'expense_files' ), array( 'expense_id' => (int) $e->id, 'proof_url' => $p['url'], 'proof_file' => $p['file'], 'proof_kind' => $p['kind'], 'proof_size' => $p['size'], 'label' => 'Pump meter', 'created_at' => c1904_now() ) );
			++$kept;
		}
	}
	foreach ( array_slice( c1904_exp_extra_uploads(), 0, C1904_EXP_EXTRA_MAX ) as $file ) {
		$p = c1904_store_expense_proof( $file, $e->category );
		if ( is_wp_error( $p ) ) {
			++$fail;
			continue;
		}
		$wpdb->insert(
			c1904_table( 'expense_files' ),
			array(
				'expense_id' => (int) $e->id,
				'proof_url'  => $p['url'],
				'proof_file' => $p['file'],
				'proof_kind' => $p['kind'],
				'proof_size' => $p['size'],
				'created_at' => c1904_now(),
			)
		);
		++$kept;
	}
	if ( $fail ) {
		$GLOBALS['c1904_exp_early'] = trim( ( $GLOBALS['c1904_exp_early'] ?? '' ) . ' ' . $fail . ( 1 === $fail ? ' extra file' : ' extra files' ) . ' could not be saved (too big or not a photo or video). Open the expense to add proof again if you need it.' );
	}
	return $kept;
}

function c1904_exp_extra_files( $expense_id ) {
	global $wpdb;
	return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'expense_files' ) . ' WHERE expense_id = %d ORDER BY id', (int) $expense_id ) ); // phpcs:ignore
}

/** Which stored file a proof link points at: the first proof, or an extra one (&n=its id). */
function c1904_exp_file_for( $e ) {
	global $wpdb;
	$n = (int) ( $_GET['n'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $n ) {
		return (string) $e->proof_file;
	}
	$f = $wpdb->get_row( $wpdb->prepare( 'SELECT proof_file FROM ' . c1904_table( 'expense_files' ) . ' WHERE id = %d AND expense_id = %d', $n, (int) $e->id ) ); // phpcs:ignore
	return $f ? (string) $f->proof_file : '';
}

/* ---------- Screens ---------- */

/** "More photos" tray on the expense form, under the main proof. */
function c1904_exp_more_photos( $reuse = false ) {
	if ( $reuse ) {
		return;
	}
	$max = C1904_EXP_EXTRA_MAX;
	?>
	<div class="xp-meter" data-xp-meter hidden>
		<p class="xp-more__h"><b>Pump meter photo</b> <small>fuel only</small></p>
		<p class="ui-fine">Snap the pump showing the litres and amount at the filling station, or add a screenshot of it. This is kept separately from the receipt.</p>
		<label class="ui-btn ui-btn--ghost ui-exp-cam"><input type="file" name="proof_meter" accept="image/*" data-xp-meter-in><?php echo c1904_icon( 'camera' ); // phpcs:ignore ?><span data-xp-meter-txt>Take or choose meter photo</span></label>
	</div>
	<div class="xp-more" data-xp-more data-max="<?php echo (int) $max; ?>">
		<p class="xp-more__h"><b>More receipts or photos</b> <small>optional, up to <?php echo (int) $max; ?></small></p>
		<p class="ui-fine">For example a second fuel receipt, or each page of a long receipt.</p>
		<div class="xp-tray" data-xp-tray></div>
		<div class="ui-row2 xp-btns">
			<label class="ui-btn ui-btn--ghost ui-exp-cam"><input type="file" accept="image/*" capture="environment" data-xp-cam><?php echo c1904_icon( 'camera' ); // phpcs:ignore ?>Take another</label>
			<label class="ui-btn ui-btn--ghost ui-exp-cam"><input type="file" accept="image/*,video/*" multiple data-xp-pick><?php echo c1904_icon( 'image' ); // phpcs:ignore ?>Add from phone</label>
		</div>
		<input type="file" name="proof_more[]" multiple hidden data-xp-store>
	</div>
	<?php
}

/** The extra proofs in the opened expense. */
function c1904_exp_extra_gallery( $e ) {
	$files = c1904_exp_extra_files( $e->id );
	if ( ! $files ) {
		return;
	}
	echo '<div class="xp-gal"><p class="xp-gal__h">More proof (' . count( $files ) . ')</p><div class="xp-gal__grid">';
	foreach ( $files as $f ) {
		if ( ! empty( $f->label ) ) {
			echo '<p class="xp-gal__lab">' . esc_html( $f->label ) . '</p>';
		}
		$url = add_query_arg( 'n', (int) $f->id, c1904_private_file_url( 'expense', $e->id ) );
		if ( 'video' === $f->proof_kind ) {
			echo '<video src="' . esc_url( $url ) . '" controls playsinline preload="metadata"></video>';
		} else {
			echo '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener"><img src="' . esc_url( $url ) . '" alt="More proof for ' . esc_attr( $e->category ) . '" loading="lazy"></a>';
		}
	}
	echo '</div></div>';
}

/* ---------- Fuel by side ---------- */

/**
 * "Fuel" panel on the Expenses screen: what Car Wash and the Cafe each spent on fuel in the chosen period,
 * with litres, number of fills and the average price per litre. Shared (Both) fuel is shown on its own line.
 *
 * @param array  $rows Expenses of the period, all sides (voided ones are skipped here).
 * @param string $key  Range key of the screen (today, week, month, last, all).
 * @param string $side Side filter of the screen, or ''.
 * @param string $cat  Category filter of the screen, or ''.
 */
function c1904_exp_fuel_panel( $rows, $key, $side, $cat ) {
	$t = array();
	foreach ( array( 'carwash', 'cafe', 'both' ) as $k ) {
		$t[ $k ] = array( 'amt' => 0.0, 'l' => 0.0, 'n' => 0 );
	}
	foreach ( $rows as $e ) {
		if ( 'OK' !== $e->status || ! c1904_is_fuel_row( $e ) ) {
			continue;
		}
		$u = isset( $t[ $e->unit ?? 'carwash' ] ) ? ( $e->unit ?? 'carwash' ) : 'carwash';
		$t[ $u ]['amt'] += (float) $e->amount;
		$t[ $u ]['l']   += (float) $e->litres;
		$t[ $u ]['n']   += 1;
	}
	$any    = $t['carwash']['n'] + $t['cafe']['n'] + $t['both']['n'];
	$is_cat = (bool) $side; // Cards filter the list by side; fuel is an item now, not a category.
	if ( ! $any && ! $is_cat ) {
		return;
	}
	$fmt_l = fn( $l ) => rtrim( rtrim( number_format( $l, 2 ), '0' ), '.' ) . ' L';
	$names = array( 'carwash' => 'Car Wash', 'cafe' => 'Cafe' );
	$cols  = array( 'carwash' => '#1F4FD8', 'cafe' => '#1F9D6B', 'both' => '#7A5AF8' );
	echo '<section class="ui-sec fu"><div class="ui-sec__head"><h3>Fuel by side</h3>';
	if ( $is_cat ) {
		echo '<a class="ui-link" href="' . esc_url( c1904_staff_link( 'expenses', array( 'range' => $key, 'side' => $side ) ) ) . '">Show all</a>';
	}
	echo '</div><div class="fu-grid">';
	foreach ( $names as $k => $label ) {
		$d  = $t[ $k ];
		$on = $is_cat && $side === $k;
		echo '<a class="fu-card' . ( $on ? ' is-on' : '' ) . '" style="--fu:' . esc_attr( $cols[ $k ] ) . '" href="' . esc_url( c1904_staff_link( 'expenses', array( 'range' => $key, 'side' => $on ? '' : $k ) ) . '#list' ) . '">';
		echo '<span class="fu-card__k">' . esc_html( $label ) . '</span><b>' . esc_html( c1904_naira( $d['amt'] ) ) . '</b>';
		echo '<small>' . ( $d['n'] ? esc_html( $fmt_l( $d['l'] ) . ' · ' . $d['n'] . ( 1 === $d['n'] ? ' fill' : ' fills' ) ) : 'No fuel logged' ) . '</small>';
		if ( $d['l'] > 0 ) {
			echo '<em>' . esc_html( c1904_naira( $d['amt'] / $d['l'] ) ) . ' per litre</em>';
		}
		echo '</a>';
	}
	echo '</div>';
	if ( $t['both']['n'] ) {
		echo '<p class="ui-fine fu-both">' . esc_html( $t['both']['n'] . ( 1 === $t['both']['n'] ? ' older fuel entry' : ' older fuel entries' ) . ' (' . c1904_naira( $t['both']['amt'] ) . ' · ' . $fmt_l( $t['both']['l'] ) . ') still say Both and are not counted above. Fuel now belongs to Car Wash or Cafe, so they need a side.' ) . '</p>';
	}
	if ( ! c1904_can_expenses() ) {
		echo '</section>';
		return;
	}
	echo '<div class="ui-row2 fu-log">';
	foreach ( $names as $k => $label ) {
		echo '<a class="ui-btn ui-btn--ghost" href="' . esc_url( c1904_staff_link( 'expense', array_filter( array( 'side' => $k, 'cat' => 'Running costs', 'item_id' => function_exists( 'exf_fuel_item_id' ) ? exf_fuel_item_id() : 0 ) ) ) ) . '">' . c1904_icon( 'plus' ) . 'Add ' . esc_html( $label ) . ' fuel</a>'; // phpcs:ignore
	}
	echo '</div></section>';
}

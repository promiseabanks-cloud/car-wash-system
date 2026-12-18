<?php
/**
 * Cafe inventory: daily closing count -> material consumed, stock value and reorder alerts.
 *
 * What it does (asked by the accountant, 2026-12-18):
 *  - Purchases come in from an Excel/CSV sheet (the accountant's own "Purchase of inventory" layout), by hand, or from a bought requisition line.
 *  - Each morning the accountant enters the closing stock count for the day before.
 *  - Material consumed = opening stock + purchases - closing count (quantity and value). Yesterday's closing is today's opening.
 *  - Value uses the weighted average cost, so a new purchase at a new price blends in correctly.
 *  - Total inventory value (cost x quantity) for the CEO, and reorder alerts when stock falls to the level set per item.
 *
 * Owns: tables ivc_meta, ivc_buys, ivc_close (own migration, site option c1904_ivc_db); option ivc_hashes (imported file hashes).
 * Reuses: inv_items (the item list from requisitions.php). Never touches the requisition tables or the HR/accounts side-by-side counts.
 * Screens: the Stock area of the Expenses tab, ?tab=expenses&rq=inv&iv=home|count|sheet|upload|buy|items (routed from c1904_rq_route).
 * Prefix: ivc_.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

/* =====================================================================
 * Pure helpers (no WordPress calls: tested from the command line)
 * ===================================================================== */

/** "1,700" -> 1700, "1136..4" -> 1136.4, "" -> null, "abc" -> null. */
function ivc_num( $v ) {
	if ( is_int( $v ) || is_float( $v ) ) {
		return (float) $v;
	}
	$s = preg_replace( '/[^0-9.\-]/', '', str_replace( array( '₦', 'N', ',', ' ' ), '', (string) $v ) );
	$s = preg_replace( '/\.{2,}/', '.', (string) $s );
	if ( '' === $s || '.' === $s || '-' === $s ) {
		return null;
	}
	if ( substr_count( $s, '.' ) > 1 ) {
		$p = explode( '.', $s );
		$s = array_shift( $p ) . '.' . implode( '', $p );
	}
	return is_numeric( $s ) ? (float) $s : null;
}

/** Matching key: upper case, letters and digits, trailing S and E dropped per word (TOMATOES = TOMATOE = TOMATO). */
function ivc_key( $name ) {
	$name  = strtoupper( trim( preg_replace( '/\s+/', ' ', (string) $name ) ) );
	$words = array();
	foreach ( preg_split( '/[^A-Z0-9]+/', $name, -1, PREG_SPLIT_NO_EMPTY ) as $w ) {
		if ( strlen( $w ) > 3 ) {
			$w = preg_replace( '/S$/', '', $w );
			$w = preg_replace( '/E$/', '', $w );
		}
		$words[] = $w;
	}
	return implode( ' ', $words );
}

/** Tidy display name: "TOMATOES KETCHUP" -> "Tomatoes ketchup". */
function ivc_title( $name ) {
	$n = trim( preg_replace( '/\s+/', ' ', (string) $name ) );
	return ucfirst( strtolower( $n ) );
}

/** A day from sheet text such as "16TH DECEMBER" or "16/12/2026". Returns Y-m-d or ''. */
function ivc_find_date( $text, $today ) {
	$t = strtoupper( (string) $text );
	$y = (int) substr( $today, 0, 4 );
	if ( preg_match( '/(\d{1,2})\s*[\/\-.]\s*(\d{1,2})\s*[\/\-.]\s*(\d{2,4})/', $t, $m ) ) {
		$yy = (int) $m[3] < 100 ? 2000 + (int) $m[3] : (int) $m[3];
		return checkdate( (int) $m[2], (int) $m[1], $yy ) ? sprintf( '%04d-%02d-%02d', $yy, $m[2], $m[1] ) : '';
	}
	$months = array( 'JAN' => 1, 'FEB' => 2, 'MAR' => 3, 'APR' => 4, 'MAY' => 5, 'JUN' => 6, 'JUL' => 7, 'AUG' => 8, 'SEP' => 9, 'OCT' => 10, 'NOV' => 11, 'DEC' => 12 );
	if ( preg_match( '/(\d{1,2})\s*(?:ST|ND|RD|TH)?\s*(?:OF\s+)?(JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC)[A-Z]*\s*,?\s*(\d{4})?/', $t, $m ) ) {
		$yy = ! empty( $m[3] ) ? (int) $m[3] : $y;
		$mo = $months[ $m[2] ];
		if ( ! checkdate( $mo, (int) $m[1], $yy ) ) {
			return '';
		}
		$d = sprintf( '%04d-%02d-%02d', $yy, $mo, $m[1] );
		if ( empty( $m[3] ) && $d > gmdate( 'Y-m-d', strtotime( $today . ' +2 days' ) ) ) {
			$d = sprintf( '%04d-%02d-%02d', $yy - 1, $mo, $m[1] ); // "16 December" read in January means last year.
		}
		return $d;
	}
	return '';
}

/**
 * Turns the cells of a purchase sheet into purchase lines, tolerating a messy sheet.
 *
 * @param array  $rows  Rows of cells (strings or numbers).
 * @param string $today Y-m-d.
 * @return array { date, lines[], sheet_total, warnings[] }  Each line: row, name, unit, qty, cost, total, warn[].
 */
function ivc_parse_rows( array $rows, $today ) {
	$out = array( 'date' => '', 'lines' => array(), 'sheet_total' => null, 'warnings' => array() );
	$hdr = -1;
	$map = array();
	foreach ( $rows as $i => $r ) {
		$cells = array_map( fn( $c ) => strtoupper( trim( (string) $c ) ), (array) $r );
		$has_i = false;
		$has_q = false;
		foreach ( $cells as $c ) {
			if ( false !== strpos( $c, 'ITEM' ) || false !== strpos( $c, 'DESCRIPTION' ) ) {
				$has_i = true;
			}
			if ( 'QUANTITY' === $c || 'QTY' === $c || false !== strpos( $c, 'QUANTITY' ) ) {
				$has_q = true;
			}
		}
		if ( $has_i && $has_q ) {
			$hdr = $i;
			foreach ( $cells as $ci => $c ) {
				if ( ! isset( $map['item'] ) && ( false !== strpos( $c, 'ITEM' ) || false !== strpos( $c, 'DESCRIPTION' ) ) ) {
					$map['item'] = $ci;
				} elseif ( ! isset( $map['unit'] ) && ( 'UOM' === $c || false !== strpos( $c, 'UNIT OF' ) || 'UNIT' === $c ) ) {
					$map['unit'] = $ci;
				} elseif ( ! isset( $map['cost'] ) && ( false !== strpos( $c, 'UNIT COST' ) || false !== strpos( $c, 'UNIT PRICE' ) || 'PRICE' === $c || 'RATE' === $c ) ) {
					$map['cost'] = $ci;
				} elseif ( ! isset( $map['qty'] ) && ( false !== strpos( $c, 'QUANTITY' ) || 'QTY' === $c ) ) {
					$map['qty'] = $ci;
				} elseif ( ! isset( $map['total'] ) && ( false !== strpos( $c, 'TOTAL' ) || 'AMOUNT' === $c ) ) {
					$map['total'] = $ci;
				}
			}
			break;
		}
		if ( '' === $out['date'] ) {
			$out['date'] = ivc_find_date( implode( ' ', $cells ), $today );
		}
	}
	if ( $hdr < 0 || ! isset( $map['item'], $map['qty'] ) ) {
		$out['warnings'][] = 'I could not find the heading row (Item description, Quantity). Check the sheet has those headings.';
		return $out;
	}
	$sum = 0.0;
	foreach ( $rows as $i => $r ) {
		if ( $i <= $hdr ) {
			continue;
		}
		$r    = array_values( (array) $r );
		$name = trim( (string) ( $r[ $map['item'] ] ?? '' ) );
		$tot  = isset( $map['total'] ) ? ivc_num( $r[ $map['total'] ] ?? '' ) : null;
		if ( '' === $name ) {
			if ( null !== $tot && $tot > 0 && null === $out['sheet_total'] ) {
				$out['sheet_total'] = $tot; // The unlabelled total line.
			}
			continue;
		}
		if ( 0 === strpos( strtoupper( $name ), 'TOTAL' ) ) {
			$out['sheet_total'] = $tot;
			continue;
		}
		$qty  = ivc_num( $r[ $map['qty'] ] ?? '' );
		$cost = isset( $map['cost'] ) ? ivc_num( $r[ $map['cost'] ] ?? '' ) : null;
		$warn = array();
		if ( null === $qty || $qty <= 0 ) {
			$out['warnings'][] = 'Row ' . ( $i + 1 ) . ' (' . $name . '): no usable quantity, left out.';
			continue;
		}
		if ( null === $cost && null !== $tot && $tot > 0 ) {
			$cost   = $tot / $qty;
			$warn[] = 'Unit cost was blank, worked out from the total.';
		} elseif ( null !== $cost && null !== $tot && $tot > 0 && abs( $cost * $qty - $tot ) > max( 5, 0.02 * $tot ) ) {
			$warn[] = 'Unit cost × quantity (' . number_format( $cost * $qty ) . ') does not match the total (' . number_format( $tot ) . '). Using the total.';
			$cost   = $tot / $qty;
		} elseif ( null === $tot && null !== $cost ) {
			$tot = $cost * $qty;
		}
		if ( null === $cost ) {
			$warn[] = 'No price at all. Added at ₦0, fix it by adding a priced purchase.';
			$cost   = 0.0;
		}
		if ( null === $tot ) {
			$tot = $cost * $qty;
		}
		$unit = strtoupper( trim( (string) ( isset( $map['unit'] ) ? ( $r[ $map['unit'] ] ?? '' ) : '' ) ) );
		$out['lines'][] = array(
			'row'   => $i + 1,
			'name'  => $name,
			'unit'  => $unit,
			'qty'   => round( $qty, 3 ),
			'cost'  => round( $cost, 2 ),
			'total' => round( $tot, 2 ),
			'warn'  => $warn,
		);
		$sum += $tot;
	}
	if ( null !== $out['sheet_total'] && abs( $sum - $out['sheet_total'] ) > 1 ) {
		$out['warnings'][] = 'The lines add up to ₦' . number_format( $sum ) . ' but the sheet says ₦' . number_format( $out['sheet_total'] ) . '. Check before you save.';
	}
	return $out;
}

/**
 * Walks one item's count history.
 *
 * @param array $closes day => closing qty (any order).
 * @param array $buys   list of [day, qty, total].
 * @return array Rows per counted day: day, open_q, open_v, buy_q, buy_v, avg, close_q, used_q, used_v, close_v, days.
 */
function ivc_chain( array $closes, array $buys ) {
	ksort( $closes );
	$rows = array();
	$pq   = 0.0;
	$pv   = 0.0;
	$pd   = null;
	$avg  = 0.0;
	foreach ( $closes as $day => $cq ) {
		$bq = 0.0;
		$bv = 0.0;
		foreach ( $buys as $b ) {
			if ( ( null === $pd || $b[0] > $pd ) && $b[0] <= $day ) {
				$bq += (float) $b[1];
				$bv += (float) $b[2];
			}
		}
		$tq  = $pq + $bq;
		$tv  = $pv + $bv;
		$avg = $tq > 0 ? $tv / $tq : $avg;
		$use = $tq - (float) $cq;
		$rows[] = array(
			'day'     => $day,
			'open_q'  => $pq,
			'open_v'  => $pv,
			'buy_q'   => $bq,
			'buy_v'   => $bv,
			'avg'     => $avg,
			'close_q' => (float) $cq,
			'used_q'  => $use,
			'used_v'  => $use * $avg,
			'close_v' => (float) $cq * $avg,
			'days'    => null === $pd ? 0 : max( 1, (int) round( ( strtotime( $day ) - strtotime( $pd ) ) / 86400 ) ),
		);
		$pq = (float) $cq;
		$pv = (float) $cq * $avg;
		$pd = $day;
	}
	return $rows;
}

/** Stock on hand right now: last count plus anything bought after it. [qty, value, last count day or '']. */
function ivc_on_hand( array $chain, array $buys ) {
	$last = $chain ? end( $chain ) : null;
	$q    = $last ? $last['close_q'] : 0.0;
	$v    = $last ? $last['close_v'] : 0.0;
	$from = $last ? $last['day'] : null;
	foreach ( $buys as $b ) {
		if ( null === $from || $b[0] > $from ) {
			$q += (float) $b[1];
			$v += (float) $b[2];
		}
	}
	return array( $q, $v, $last ? $last['day'] : '' );
}

/** Average use per day over the last 7 counts that have a previous count. Null when unknown. */
function ivc_daily_use( array $chain ) {
	$u = 0.0;
	$d = 0;
	foreach ( array_slice( array_filter( $chain, fn( $r ) => $r['days'] > 0 ), -7 ) as $r ) {
		$u += max( 0, $r['used_q'] );
		$d += $r['days'];
	}
	return $d > 0 && $u > 0 ? $u / $d : null;
}

/** Cells from an .xlsx (first sheet) as rows of strings, or from a .csv. Returns array or WP_Error-like string. */
function ivc_read_sheet( $path, $ext ) {
	$ext = strtolower( $ext );
	if ( 'csv' === $ext || 'txt' === $ext ) {
		$rows = array();
		$h    = fopen( $path, 'r' );
		if ( ! $h ) {
			return 'I could not open that file.';
		}
		while ( ( $r = fgetcsv( $h, 0, ',', '"', '\\' ) ) !== false ) {
			$rows[] = $r;
		}
		fclose( $h );
		return $rows;
	}
	if ( 'xlsx' !== $ext ) {
		return 'Upload an .xlsx or .csv file. (Old .xls files: open them in Excel and Save As .xlsx.)';
	}
	if ( ! class_exists( 'ZipArchive' ) ) {
		return 'This server cannot read .xlsx. Save the sheet as .csv and upload that.';
	}
	$z = new ZipArchive();
	if ( true !== $z->open( $path ) ) {
		return 'That does not look like a real .xlsx file.';
	}
	$shared = array();
	$ss     = $z->getFromName( 'xl/sharedStrings.xml' );
	if ( false !== $ss ) {
		$x = @simplexml_load_string( $ss, 'SimpleXMLElement', LIBXML_NONET );
		if ( $x ) {
			foreach ( $x->si as $si ) {
				$t = '';
				if ( isset( $si->t ) ) {
					$t = (string) $si->t;
				} else {
					foreach ( $si->r as $r ) {
						$t .= (string) $r->t;
					}
				}
				$shared[] = $t;
			}
		}
	}
	$sheet = false;
	foreach ( array( 'xl/worksheets/sheet1.xml' ) as $n ) {
		$sheet = $z->getFromName( $n );
	}
	if ( false === $sheet ) {
		for ( $i = 0; $i < $z->numFiles; $i++ ) {
			$nm = $z->getNameIndex( $i );
			if ( 0 === strpos( $nm, 'xl/worksheets/sheet' ) && '.xml' === substr( $nm, -4 ) ) {
				$sheet = $z->getFromIndex( $i );
				break;
			}
		}
	}
	$z->close();
	$x = false === $sheet ? false : @simplexml_load_string( $sheet, 'SimpleXMLElement', LIBXML_NONET );
	if ( ! $x ) {
		return 'I could not read the first sheet of that file.';
	}
	$rows = array();
	foreach ( $x->sheetData->row as $row ) {
		$r = array();
		foreach ( $row->c as $c ) {
			$ref = (string) $c['r'];
			$col = 0;
			if ( preg_match( '/^([A-Z]+)/', $ref, $m ) ) {
				foreach ( str_split( $m[1] ) as $ch ) {
					$col = $col * 26 + ( ord( $ch ) - 64 );
				}
				--$col;
			} else {
				$col = count( $r );
			}
			$type = (string) $c['t'];
			if ( 's' === $type ) {
				$val = $shared[ (int) $c->v ] ?? '';
			} elseif ( 'inlineStr' === $type ) {
				$val = (string) $c->is->t;
			} else {
				$val = (string) $c->v;
			}
			$r[ $col ] = $val;
		}
		$max = $r ? max( array_keys( $r ) ) : -1;
		$fix = array();
		for ( $i = 0; $i <= $max; $i++ ) {
			$fix[] = $r[ $i ] ?? '';
		}
		$rows[ (int) $row['r'] - 1 ] = $fix;
	}
	ksort( $rows );
	return array_values( $rows );
}

/* =====================================================================
 * Access
 * ===================================================================== */

/** Enters the morning count: accountant and the CEO / super admin. */
function ivc_can_count() {
	return function_exists( 'c1904_rq_is_acct' ) && ( c1904_rq_is_acct() || c1904_rq_is_ceo() );
}

/** Who may open Inventory at all. Built-in rule: the accountant, the CEO and super admin. The super admin can change it under Settings > Who can open what (modules/feature-access.php). */
function ivc_can_see() {
	$built = function_exists( 'c1904_rq_is_acct' ) && ( c1904_rq_is_acct() || c1904_rq_is_ceo() );
	return function_exists( 'c1904_feat_can' ) ? c1904_feat_can( 'inventory', $built ) : $built;
}

/** Adds purchases and items: the same people. */
function ivc_can_buy() {
	return ivc_can_see();
}

/* =====================================================================
 * Tables
 * ===================================================================== */

add_action(
	'init',
	function () {
		if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || (int) get_site_option( 'c1904_ivc_db', 0 ) >= 1 ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'ivc_meta' ) . " (
			item_id bigint(20) unsigned NOT NULL,
			unit_cost decimal(14,2) NOT NULL DEFAULT 0,
			reorder_level decimal(14,3) NOT NULL DEFAULT 0,
			PRIMARY KEY  (item_id)
			) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'ivc_buys' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			item_id bigint(20) unsigned NOT NULL,
			day date NOT NULL,
			qty decimal(14,3) NOT NULL DEFAULT 0,
			unit_cost decimal(14,2) NOT NULL DEFAULT 0,
			total decimal(14,2) NOT NULL DEFAULT 0,
			source varchar(10) NOT NULL DEFAULT 'MANUAL',
			ref varchar(60) NOT NULL DEFAULT '',
			batch varchar(30) NOT NULL DEFAULT '',
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY item_day (item_id,day),
			KEY batch (batch)
			) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'ivc_close' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			item_id bigint(20) unsigned NOT NULL,
			day date NOT NULL,
			qty decimal(14,3) NOT NULL DEFAULT 0,
			open_q decimal(14,3) NOT NULL DEFAULT 0,
			open_v decimal(14,2) NOT NULL DEFAULT 0,
			buy_q decimal(14,3) NOT NULL DEFAULT 0,
			buy_v decimal(14,2) NOT NULL DEFAULT 0,
			avg_cost decimal(14,4) NOT NULL DEFAULT 0,
			used_q decimal(14,3) NOT NULL DEFAULT 0,
			used_v decimal(14,2) NOT NULL DEFAULT 0,
			close_v decimal(14,2) NOT NULL DEFAULT 0,
			counted_by bigint(20) unsigned NOT NULL DEFAULT 0,
			counted_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY item_day (item_id,day)
			) $cs;"
		);
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', c1904_table( 'ivc_close' ) ) ) ) { // phpcs:ignore
			update_site_option( 'c1904_ivc_db', 1 );
		}
	},
	11
);

/* =====================================================================
 * Data
 * ===================================================================== */

function ivc_link( $iv = 'home', $args = array() ) {
	return c1904_rq_link( 'inv', array_merge( array( 'iv' => $iv ), $args ) );
}

/** Everything the screens need: items, buys and counts per item. */
function ivc_load() {
	global $wpdb;
	$items = array();
	$rows  = (array) $wpdb->get_results( 'SELECT i.id, i.name, i.unit, COALESCE(m.unit_cost,0) AS unit_cost, COALESCE(m.reorder_level,0) AS reorder FROM ' . c1904_table( 'inv_items' ) . ' i LEFT JOIN ' . c1904_table( 'ivc_meta' ) . ' m ON m.item_id = i.id WHERE i.active = 1 ORDER BY i.name' ); // phpcs:ignore
	foreach ( $rows as $r ) {
		$items[ (int) $r->id ] = array( 'id' => (int) $r->id, 'name' => $r->name, 'unit' => $r->unit, 'cost' => (float) $r->unit_cost, 'reorder' => (float) $r->reorder, 'buys' => array(), 'closes' => array(), 'chain' => array() );
	}
	foreach ( (array) $wpdb->get_results( 'SELECT item_id, day, qty, total FROM ' . c1904_table( 'ivc_buys' ) . ' ORDER BY day, id' ) as $b ) { // phpcs:ignore
		if ( isset( $items[ (int) $b->item_id ] ) ) {
			$items[ (int) $b->item_id ]['buys'][] = array( $b->day, (float) $b->qty, (float) $b->total );
		}
	}
	foreach ( (array) $wpdb->get_results( 'SELECT item_id, day, qty FROM ' . c1904_table( 'ivc_close' ) . ' ORDER BY day' ) as $c ) { // phpcs:ignore
		if ( isset( $items[ (int) $c->item_id ] ) ) {
			$items[ (int) $c->item_id ]['closes'][ $c->day ] = (float) $c->qty;
		}
	}
	foreach ( $items as $id => $it ) {
		$items[ $id ]['chain'] = ivc_chain( $it['closes'], $it['buys'] );
		$oh                    = ivc_on_hand( $items[ $id ]['chain'], $it['buys'] );
		$items[ $id ]['qty']   = $oh[0];
		$items[ $id ]['value'] = $oh[1];
		$items[ $id ]['last']  = $oh[2];
		$items[ $id ]['use']   = ivc_daily_use( $items[ $id ]['chain'] );
		$items[ $id ]['low']   = $it['reorder'] > 0 && $oh[0] <= $it['reorder'];
	}
	return $items;
}

/** Rewrites the stored figures for one item from its buys and counts, and refreshes its latest cost. */
function ivc_recalc( $item_id ) {
	global $wpdb;
	$item_id = (int) $item_id;
	$buys    = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, qty, total FROM ' . c1904_table( 'ivc_buys' ) . ' WHERE item_id = %d ORDER BY day, id', $item_id ) ) as $b ) { // phpcs:ignore
		$buys[] = array( $b->day, (float) $b->qty, (float) $b->total );
	}
	$closes = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, qty FROM ' . c1904_table( 'ivc_close' ) . ' WHERE item_id = %d', $item_id ) ) as $c ) { // phpcs:ignore
		$closes[ $c->day ] = (float) $c->qty;
	}
	$chain = ivc_chain( $closes, $buys );
	foreach ( $chain as $r ) {
		$wpdb->update( // phpcs:ignore
			c1904_table( 'ivc_close' ),
			array(
				'open_q'   => round( $r['open_q'], 3 ),
				'open_v'   => round( $r['open_v'], 2 ),
				'buy_q'    => round( $r['buy_q'], 3 ),
				'buy_v'    => round( $r['buy_v'], 2 ),
				'avg_cost' => round( $r['avg'], 4 ),
				'used_q'   => round( $r['used_q'], 3 ),
				'used_v'   => round( $r['used_v'], 2 ),
				'close_v'  => round( $r['close_v'], 2 ),
			),
			array( 'item_id' => $item_id, 'day' => $r['day'] )
		);
	}
	$cost = 0.0;
	if ( $chain ) {
		$cost = end( $chain )['avg'];
	}
	$last = $buys ? end( $buys ) : null;
	if ( $last && $last[1] > 0 ) {
		$cost = $last[2] / $last[1]; // Latest price paid is the price to show and re-order at.
	}
	$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . c1904_table( 'ivc_meta' ) . ' (item_id, unit_cost) VALUES (%d, %f) ON DUPLICATE KEY UPDATE unit_cost = VALUES(unit_cost)', $item_id, round( $cost, 2 ) ) ); // phpcs:ignore
}

/** Adds one purchase line and refreshes the item. */
function ivc_add_buy( $item_id, $day, $qty, $total, $source, $ref = '', $batch = '' ) {
	global $wpdb;
	if ( $item_id < 1 || $qty <= 0 ) {
		return 0;
	}
	$wpdb->insert( // phpcs:ignore
		c1904_table( 'ivc_buys' ),
		array(
			'item_id'    => (int) $item_id,
			'day'        => $day,
			'qty'        => round( $qty, 3 ),
			'unit_cost'  => round( $total / $qty, 2 ),
			'total'      => round( $total, 2 ),
			'source'     => substr( $source, 0, 10 ),
			'ref'        => mb_substr( $ref, 0, 60 ),
			'batch'      => substr( $batch, 0, 30 ),
			'created_by' => get_current_user_id(),
			'created_at' => current_time( 'mysql' ),
		)
	);
	return (int) $wpdb->insert_id;
}

/** Hook: a requisition line was received into stock (requisitions.php). Cost is what was really paid. */
add_action(
	'c1904_rq_item_stocked',
	function ( $item_id, $qty, $amount, $ref ) {
		if ( ! function_exists( 'ivc_add_buy' ) || (float) $qty <= 0 ) {
			return;
		}
		if ( ivc_add_buy( (int) $item_id, current_time( 'Y-m-d' ), (float) $qty, (float) $amount, 'REQ', (string) $ref ) ) {
			ivc_recalc( (int) $item_id );
		}
	},
	10,
	4
);

/* =====================================================================
 * Posts
 * ===================================================================== */

function ivc_nonce( $action ) {
	return '<input type="hidden" name="ivc_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="_ivc" value="' . esc_attr( wp_create_nonce( 'ivc' ) ) . '">';
}

function ivc_valid_day( $d, $max_future = 0 ) {
	$d = (string) $d;
	if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) || ! checkdate( (int) substr( $d, 5, 2 ), (int) substr( $d, 8, 2 ), (int) substr( $d, 0, 4 ) ) ) {
		return '';
	}
	return $d <= gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' +' . (int) $max_future . ' days' ) ) ? $d : '';
}

add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['ivc_action'] ) || ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! is_user_logged_in() ) { // phpcs:ignore
			return;
		}
		$action = sanitize_key( $_POST['ivc_action'] ); // phpcs:ignore
		$home   = ivc_link( 'home' );
		if ( ! ivc_can_see() ) {
			c1904_redirect_with( c1904_staff_link( 'more' ), 'You cannot open inventory.', true );
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_ivc'] ?? '' ) ), 'ivc' ) ) { // phpcs:ignore
			c1904_redirect_with( $home, 'Your session expired. Please try again.', true );
		}
		$post  = wp_unslash( $_POST ); // phpcs:ignore
		$today = current_time( 'Y-m-d' );

		/* ---- Morning count ---- */
		if ( 'count' === $action ) {
			$back = ivc_link( 'count' );
			if ( ! ivc_can_count() ) {
				c1904_redirect_with( $home, 'Only the accountant can enter the closing count.', true );
			}
			$day = ivc_valid_day( $post['day'] ?? '' );
			if ( '' === $day ) {
				c1904_redirect_with( $back, 'Pick the day you counted for (not in the future).', true );
			}
			$before = ivc_load();
			$n      = 0;
			global $wpdb;
			foreach ( (array) ( $post['qty'] ?? array() ) as $iid => $v ) {
				$iid = (int) $iid;
				if ( ! isset( $before[ $iid ] ) || '' === trim( (string) $v ) ) {
					continue;
				}
				$q = ivc_num( $v );
				if ( null === $q || $q < 0 ) {
					continue;
				}
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . c1904_table( 'ivc_close' ) . ' (item_id, day, qty, counted_by, counted_at) VALUES (%d, %s, %f, %d, %s) ON DUPLICATE KEY UPDATE qty = VALUES(qty), counted_by = VALUES(counted_by), counted_at = VALUES(counted_at)', $iid, $day, round( $q, 3 ), get_current_user_id(), current_time( 'mysql' ) ) ); // phpcs:ignore
				ivc_recalc( $iid );
				$n++;
			}
			if ( ! $n ) {
				c1904_redirect_with( $back . '&day=' . $day, 'Type at least one closing figure.', true );
			}
			ivc_alert_low( $before );
			c1904_redirect_with( ivc_link( 'sheet', array( 'day' => $day ) ), 'Saved ' . $n . ' count' . ( 1 === $n ? '' : 's' ) . '. Here is what was used.' );
		}

		if ( ! ivc_can_buy() ) {
			c1904_redirect_with( $home, 'You cannot change inventory.', true );
		}

		/* ---- Items and reorder levels ---- */
		if ( 'items' === $action ) {
			global $wpdb;
			foreach ( (array) ( $post['level'] ?? array() ) as $iid => $v ) {
				$lv = ivc_num( $v );
				$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . c1904_table( 'ivc_meta' ) . ' (item_id, reorder_level) VALUES (%d, %f) ON DUPLICATE KEY UPDATE reorder_level = VALUES(reorder_level)', (int) $iid, max( 0, (float) $lv ) ) ); // phpcs:ignore
			}
			$new = sanitize_text_field( $post['new_name'] ?? '' );
			if ( mb_strlen( $new ) >= 2 ) {
				$id = c1904_inv_find_or_add( ivc_title( $new ), strtoupper( sanitize_text_field( $post['new_unit'] ?? '' ) ) );
				$lv = ivc_num( $post['new_level'] ?? '' );
				if ( $id && $lv > 0 ) {
					$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . c1904_table( 'ivc_meta' ) . ' (item_id, reorder_level) VALUES (%d, %f) ON DUPLICATE KEY UPDATE reorder_level = VALUES(reorder_level)', $id, (float) $lv ) ); // phpcs:ignore
				}
			}
			c1904_redirect_with( ivc_link( 'items' ), 'Saved.' );
		}

		/* ---- One purchase by hand (or starting stock) ---- */
		if ( 'buy' === $action ) {
			$back = ivc_link( 'buy' );
			$day  = ivc_valid_day( $post['day'] ?? '', 0 );
			$name = sanitize_text_field( $post['name'] ?? '' );
			$qty  = ivc_num( $post['qty'] ?? '' );
			$cost = ivc_num( $post['cost'] ?? '' );
			if ( '' === $day || mb_strlen( $name ) < 2 || null === $qty || $qty <= 0 ) {
				c1904_redirect_with( $back, 'Fill in the date, the item and a quantity.', true );
			}
			$total = 'unit' === ( $post['cost_kind'] ?? 'unit' ) ? (float) $cost * $qty : (float) $cost;
			$id    = c1904_inv_find_or_add( ivc_title( $name ), strtoupper( sanitize_text_field( $post['unit'] ?? '' ) ) );
			ivc_add_buy( $id, $day, $qty, $total, ! empty( $post['opening'] ) ? 'OPENING' : 'MANUAL', '' );
			ivc_recalc( $id );
			c1904_redirect_with( ivc_link( 'home' ), 'Purchase added.' );
		}

		/* ---- Excel / CSV: step 1 read it ---- */
		if ( 'upload' === $action ) {
			$back = ivc_link( 'upload' );
			$f    = $_FILES['sheet'] ?? null; // phpcs:ignore
			if ( ! $f || ! empty( $f['error'] ) || empty( $f['tmp_name'] ) || ! is_uploaded_file( $f['tmp_name'] ) ) {
				c1904_redirect_with( $back, 'Choose the purchase sheet first.', true );
			}
			if ( (int) $f['size'] > 4 * 1024 * 1024 ) {
				c1904_redirect_with( $back, 'That file is too big (4 MB at most).', true );
			}
			$ext  = strtolower( pathinfo( (string) $f['name'], PATHINFO_EXTENSION ) );
			$rows = ivc_read_sheet( $f['tmp_name'], $ext );
			if ( is_string( $rows ) ) {
				c1904_redirect_with( $back, $rows, true );
			}
			$parsed = ivc_parse_rows( $rows, $today );
			if ( ! $parsed['lines'] ) {
				c1904_redirect_with( $back, $parsed['warnings'][0] ?? 'I found no purchase lines in that file.', true );
			}
			$parsed['hash'] = md5_file( $f['tmp_name'] );
			$parsed['file'] = sanitize_file_name( (string) $f['name'] );
			$token          = wp_generate_password( 12, false );
			set_transient( 'ivc_imp_' . get_current_user_id() . '_' . $token, $parsed, 2 * HOUR_IN_SECONDS );
			c1904_redirect_with( ivc_link( 'upload', array( 'token' => $token ) ), 'Read ' . count( $parsed['lines'] ) . ' lines. Check them, then save.' );
		}

		/* ---- Excel / CSV: step 2 save the checked lines ---- */
		if ( 'import' === $action ) {
			$token  = sanitize_key( $post['token'] ?? '' );
			$parsed = get_transient( 'ivc_imp_' . get_current_user_id() . '_' . $token );
			$back   = ivc_link( 'upload' );
			if ( ! $parsed ) {
				c1904_redirect_with( $back, 'That upload timed out. Please upload it again.', true );
			}
			$day = ivc_valid_day( $post['day'] ?? '', 0 );
			if ( '' === $day ) {
				c1904_redirect_with( ivc_link( 'upload', array( 'token' => $token ) ), 'Pick the date of this purchase.', true );
			}
			$seen = (array) get_site_option( 'ivc_hashes', array() );
			if ( isset( $seen[ $parsed['hash'] ] ) && empty( $post['again'] ) ) {
				c1904_redirect_with( ivc_link( 'upload', array( 'token' => $token ) ), 'This file was already saved on ' . $seen[ $parsed['hash'] ] . '. Tick "Save it again" if you really want it twice.', true );
			}
			$inc   = array_map( 'intval', (array) ( $post['inc'] ?? array() ) );
			$batch = 'X' . gmdate( 'ymdHis' );
			$n     = 0;
			$sum   = 0.0;
			$ids   = array();
			foreach ( $parsed['lines'] as $i => $l ) {
				if ( ! in_array( $i, $inc, true ) ) {
					continue;
				}
				$id = c1904_inv_find_or_add( ivc_title( $l['name'] ), $l['unit'] );
				if ( $id && ivc_add_buy( $id, $day, $l['qty'], $l['total'], 'EXCEL', $parsed['file'], $batch ) ) {
					$ids[ $id ] = 1;
					$n++;
					$sum += $l['total'];
				}
			}
			foreach ( array_keys( $ids ) as $id ) {
				ivc_recalc( $id );
			}
			$seen[ $parsed['hash'] ] = $day;
			update_site_option( 'ivc_hashes', array_slice( $seen, -60, null, true ) );
			delete_transient( 'ivc_imp_' . get_current_user_id() . '_' . $token );
			c1904_redirect_with( ivc_link( 'home' ), 'Saved ' . $n . ' purchase lines, ' . c1904_naira( $sum ) . '.' );
		}
	},
	12
);

/** Emails the accountant and the CEO when a count pushes an item to or below its reorder level. */
function ivc_alert_low( array $before ) {
	$after = ivc_load();
	$new   = array();
	foreach ( $after as $id => $it ) {
		if ( $it['low'] && empty( $before[ $id ]['low'] ) ) {
			$new[] = $it;
		}
	}
	if ( ! $new ) {
		return;
	}
	$lines = array( 'These items are at or below their reorder level after the latest count:' );
	foreach ( $new as $it ) {
		$lines[] = '- ' . $it['name'] . ': ' . c1904_rq_qty( $it['qty'] ) . ' ' . $it['unit'] . ' left (reorder at ' . c1904_rq_qty( $it['reorder'] ) . ')' . ( $it['use'] ? ', about ' . max( 0, floor( $it['qty'] / $it['use'] ) ) . ' day(s) of use' : '' );
	}
	$to = array_merge( c1904_rq_users( 'c1904_accountant' ), c1904_rq_ceo_emails() );
	$to = array_values( array_filter( array_unique( $to ), 'is_email' ) );
	if ( $to ) {
		wp_mail( $to, 'Reorder: ' . count( $new ) . ' item' . ( 1 === count( $new ) ? '' : 's' ) . ' running low', implode( "\n", $lines ) . "\n\nOpen inventory: " . ivc_link( 'home' ) . "\n\n1904 Group" );
	}
}

/** Blank purchase sheet in the accountant's layout. */
add_action(
	'init',
	function () {
		if ( empty( $_GET['ivc_tpl'] ) || ! is_user_logged_in() || ! function_exists( 'c1904_rq_is_acct' ) || ! ivc_can_see() ) { // phpcs:ignore
			return;
		}
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="purchase-sheet-template.csv"' );
		$o = fopen( 'php://output', 'w' );
		fputcsv( $o, array( 'PURCHASE OF INVENTORY FOR CAFE ' . strtoupper( gmdate( 'jS F' ) ) ), ',', '"', '\\' );
		fputcsv( $o, array( 'N', 'ITEM DESCRIPTION', 'UOM', 'UNIT COST', 'QUANTITY', 'TOTAL COST' ), ',', '"', '\\' );
		fputcsv( $o, array( 1, 'PINEAPPLE', 'KG', 1100, 30, 33000 ), ',', '"', '\\' );
		fclose( $o );
		exit;
	},
	13
);

/** CSV of one counted day. */
add_action(
	'init',
	function () {
		if ( empty( $_GET['ivc_csv'] ) || ! is_user_logged_in() || ! function_exists( 'c1904_rq_is_acct' ) || ! ivc_can_see() ) { // phpcs:ignore
			return;
		}
		$day = ivc_valid_day( sanitize_text_field( wp_unslash( $_GET['day'] ?? '' ) ) ); // phpcs:ignore
		if ( '' === $day ) {
			return;
		}
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="inventory-' . $day . '.csv"' );
		$o = fopen( 'php://output', 'w' );
		fputcsv( $o, array( 'N', 'Item', 'UOM', 'Avg unit cost', 'Opening qty', 'Bought qty', 'Bought cost', 'Closing qty', 'Used qty', 'Used value', 'Closing value' ), ',', '"', '\\' );
		$n = 0;
		foreach ( ivc_load() as $it ) {
			foreach ( $it['chain'] as $r ) {
				if ( $r['day'] === $day ) {
					fputcsv( $o, array( ++$n, $it['name'], $it['unit'], round( $r['avg'], 2 ), $r['open_q'], $r['buy_q'], round( $r['buy_v'], 2 ), $r['close_q'], $r['used_q'], round( $r['used_v'], 2 ), round( $r['close_v'], 2 ) ), ',', '"', '\\' );
				}
			}
		}
		fclose( $o );
		exit;
	},
	13
);

/* =====================================================================
 * Screens
 * ===================================================================== */

function ivc_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	$u    = C1904_URL . 'assets/';
	$v    = C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/inventory.css' );
	echo '<link rel="stylesheet" href="' . esc_url( $u . 'inventory.css?v=' . $v ) . '"><script src="' . esc_url( $u . 'inventory.js?v=' . $v ) . '" defer></script>'; // phpcs:ignore
}

function ivc_qty( $n ) {
	$n = round( (float) $n, 3 );
	return rtrim( rtrim( number_format( $n, 3, '.', ',' ), '0' ), '.' );
}

/** Sidebar button: "Inventory" for everyone who can open it. HR and the accountant get it in place of the old Stock button (Stock check is a tab inside). */
add_filter(
	'c1904_staff_nav',
	function ( $nav, $screen = '', $is_cafe = false ) {
		if ( $is_cafe || ! is_array( $nav ) || ! function_exists( 'c1904_rq_is_acct' ) || ! ivc_can_see() ) {
			return $nav;
		}
		$on   = 'expenses' === sanitize_key( $_GET['tab'] ?? '' ) && 'inv' === sanitize_key( $_GET['rq'] ?? '' ); // phpcs:ignore
		$item = array( 'Inventory', 'box', ivc_link( 'home' ), $on );
		$out  = array();
		$done = false;
		foreach ( $nav as $k => $n ) {
			if ( 'rq_stock' === $k ) {
				$out['iv_home'] = $item;
				$done           = true;
				continue;
			}
			if ( 'more' === $k && ! $done ) {
				$out['iv_home'] = $item;
				$done           = true;
			}
			$out[ $k ] = $n;
		}
		if ( ! $done ) {
			$out['iv_home'] = $item;
		}
		return $out;
	},
	10,
	3
);

function ivc_nav( $iv ) {
	$tabs = array( 'home' => 'Overview', 'count' => 'Morning count', 'sheet' => 'Daily sheet', 'upload' => 'Upload', 'items' => 'Items' );
	echo '<nav class="ivc-nav">';
	foreach ( $tabs as $k => $l ) {
		echo '<a class="' . ( $k === $iv || ( 'buy' === $iv && 'upload' === $k ) ? 'is-on' : '' ) . '" href="' . esc_url( ivc_link( $k ) ) . '">' . esc_html( $l ) . '</a>';
	}
	echo '<a href="' . esc_url( c1904_rq_link( 'stock' ) ) . '">Stock check</a><a href="' . esc_url( c1904_rq_link( 'list' ) ) . '">Requisitions</a></nav>';
}

/** Called from c1904_rq_route when rq=inv. Draws the screen. */
function ivc_route() {
	if ( ! ivc_can_see() ) {
		echo c1904_empty( 'receipt', 'Not for your role', 'Inventory is for the accountant and the CEO.', '' ); // phpcs:ignore
		return;
	}
	ivc_assets();
	$iv = sanitize_key( $_GET['iv'] ?? 'home' ); // phpcs:ignore
	echo '<header class="ivc-top"><h2>Inventory</h2><span>Cafe store</span></header>';
	ivc_nav( $iv );
	if ( ! (int) get_site_option( 'c1904_ivc_db', 0 ) ) {
		echo c1904_empty( 'receipt', 'Setting up', 'Inventory is getting its tables ready. Refresh in a moment.' ); // phpcs:ignore
		return;
	}
	$items = ivc_load();
	switch ( $iv ) {
		case 'count':
			ivc_screen_count( $items );
			break;
		case 'sheet':
			ivc_screen_sheet( $items );
			break;
		case 'upload':
			ivc_screen_upload();
			break;
		case 'buy':
			ivc_screen_buy();
			break;
		case 'items':
			ivc_screen_items( $items );
			break;
		default:
			ivc_screen_home( $items );
	}
}

/** "2 x Jollof rice, Chapman" -> [ [name, qty], ... ]. Pure. */
function ivc_parse_item_text( $text ) {
	$out = array();
	foreach ( preg_split( '/\s*,\s*/', trim( (string) $text ), -1, PREG_SPLIT_NO_EMPTY ) as $p ) {
		if ( preg_match( '/^(\d+)\s*[xX×]\s*(.+)$/u', $p, $m ) ) {
			$out[] = array( trim( $m[2] ), (int) $m[1] );
		} else {
			$out[] = array( trim( $p ), 1 );
		}
	}
	return $out;
}

/**
 * What the cafe sold on one day: counter + website orders (every line), and Chowdeck orders (not rejected).
 * Returns { counter: {n, amount}, chowdeck: {n, gross, known}, total, items: name => [qty, amount|null] }.
 */
function ivc_sales( $day ) {
	global $wpdb;
	$out = array( 'counter' => array( 'n' => 0, 'amount' => 0.0 ), 'chowdeck' => array( 'n' => 0, 'gross' => 0.0, 'pending' => 0 ), 'total' => 0.0, 'items' => array() );
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT items, amount FROM ' . c1904_table( 'cafe_orders' ) . " WHERE status = 'OK' AND created_at >= %s AND created_at < %s", $day . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $day . ' +1 day' ) ) . ' 00:00:00' ) ) as $o ) { // phpcs:ignore
		$out['counter']['n']++;
		$out['counter']['amount'] += (float) $o->amount;
		foreach ( (array) json_decode( (string) $o->items, true ) as $l ) {
			if ( empty( $l['id'] ) || empty( $l['name'] ) ) {
				continue; // Fees (id 0) are not food.
			}
			$k = (string) $l['name'];
			$out['items'][ $k ][0] = ( $out['items'][ $k ][0] ?? 0 ) + (int) ( $l['qty'] ?? 1 );
			$out['items'][ $k ][1] = ( $out['items'][ $k ][1] ?? 0 ) + (float) ( $l['line'] ?? 0 );
		}
	}
	if ( get_site_option( 'c1904_cds_db' ) ) {
		$expr = "DATE(CASE WHEN source = 'API' THEN DATE_ADD(placed_at, INTERVAL 1 HOUR) ELSE placed_at END)"; // Webhook times are UTC, Lagos is one hour ahead.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT gross, items FROM ' . c1904_table( 'chowdeck_orders' ) . " WHERE status <> 'rejected' AND $expr = %s", $day ) ) as $o ) { // phpcs:ignore
			$out['chowdeck']['n']++;
			if ( null === $o->gross ) {
				$out['chowdeck']['pending']++;
			} else {
				$out['chowdeck']['gross'] += (float) $o->gross;
			}
			foreach ( ivc_parse_item_text( $o->items ) as $l ) {
				$out['items'][ $l[0] ][0] = ( $out['items'][ $l[0] ][0] ?? 0 ) + $l[1];
				$out['items'][ $l[0] ][1] = $out['items'][ $l[0] ][1] ?? 0;
			}
		}
	}
	$out['total'] = $out['counter']['amount'] + $out['chowdeck']['gross'];
	uasort( $out['items'], fn( $a, $b ) => $b[0] <=> $a[0] );
	return $out;
}

/** Previous / next day arrows around the day, with a tap-to-pick date underneath. */
function ivc_daynav( $iv, $day, $today ) {
	$prev = gmdate( 'Y-m-d', strtotime( $day . ' -1 day' ) );
	$next = gmdate( 'Y-m-d', strtotime( $day . ' +1 day' ) );
	echo '<form method="get" class="ivc-daynav"><input type="hidden" name="tab" value="expenses"><input type="hidden" name="rq" value="inv"><input type="hidden" name="iv" value="' . esc_attr( $iv ) . '">';
	echo '<a class="ivc-daynav__a" href="' . esc_url( ivc_link( $iv, array( 'day' => $prev ) ) ) . '" aria-label="Day before">' . c1904_icon( 'back' ) . '</a>';
	echo '<label class="ivc-daynav__d"><b>' . esc_html( mysql2date( 'l', $day ) ) . '</b><span>' . esc_html( mysql2date( 'j F Y', $day ) ) . ( $day === $today ? ' · today' : '' ) . '</span><input type="date" name="day" value="' . esc_attr( $day ) . '" max="' . esc_attr( $today ) . '" onchange="this.form.submit()"></label>';
	if ( $next <= $today ) {
		echo '<a class="ivc-daynav__a" href="' . esc_url( ivc_link( $iv, array( 'day' => $next ) ) ) . '" aria-label="Next day">' . c1904_icon( 'chevron' ) . '</a>';
	} else {
		echo '<span class="ivc-daynav__a is-off">' . c1904_icon( 'chevron' ) . '</span>';
	}
	echo '</form>';
}

function ivc_tile( $label, $value, $sub = '', $cls = '' ) {
	return '<div class="ivc-tile ' . esc_attr( $cls ) . '"><small>' . esc_html( $label ) . '</small><b>' . esc_html( $value ) . '</b>' . ( '' !== $sub ? '<span>' . esc_html( $sub ) . '</span>' : '' ) . '</div>';
}

function ivc_screen_home( array $items ) {
	$value = 0.0;
	$low   = array();
	$last  = '';
	foreach ( $items as $it ) {
		$value += $it['value'];
		if ( $it['low'] ) {
			$low[] = $it;
		}
		if ( $it['last'] > $last ) {
			$last = $it['last'];
		}
	}
	// Used value per counted day, newest 7.
	$days = array();
	foreach ( $items as $it ) {
		foreach ( $it['chain'] as $r ) {
			$days[ $r['day'] ]['used'] = ( $days[ $r['day'] ]['used'] ?? 0 ) + max( 0, $r['used_v'] );
			$days[ $r['day'] ]['n']    = ( $days[ $r['day'] ]['n'] ?? 0 ) + 1;
		}
	}
	krsort( $days );
	$recent = array_slice( $days, 0, 7, true );
	$used   = $last && isset( $days[ $last ] ) ? $days[ $last ]['used'] : 0;
	$avg    = $recent ? array_sum( array_column( $recent, 'used' ) ) / count( $recent ) : 0;
	echo '<section class="ivc-hero"><div><small>Total inventory value</small><b>' . esc_html( c1904_naira( $value ) ) . '</b><span>' . (int) count( $items ) . ' items, at cost' . ( $last ? ' · last counted ' . esc_html( mysql2date( 'D j M', $last ) ) : ' · not counted yet' ) . '</span></div>';
	echo '<div class="ivc-hero__side"><small>Used at last count</small><b>' . esc_html( $last ? c1904_naira( $used ) : '-' ) . '</b>';
	if ( $last && $avg > 0 && count( $recent ) > 1 ) {
		$d = ( $used - $avg ) / $avg * 100;
		echo '<span class="' . ( $d > 15 ? 'is-up' : ( $d < -15 ? 'is-down' : '' ) ) . '">' . ( $d >= 0 ? '▲ ' : '▼ ' ) . esc_html( number_format( abs( $d ), 0 ) ) . '% vs usual</span>';
	}
	echo '</div></section>';
	echo '<div class="ivc-acts">';
	if ( ivc_can_count() ) {
		echo '<a class="ui-btn" href="' . esc_url( ivc_link( 'count' ) ) . '">' . c1904_icon( 'check' ) . 'Enter closing count</a>'; // phpcs:ignore
	}
	if ( ivc_can_buy() ) {
		echo '<a class="ui-btn ui-btn--ghost" href="' . esc_url( ivc_link( 'upload' ) ) . '">' . c1904_icon( 'download' ) . 'Upload Excel</a><a class="ui-btn ui-btn--ghost" href="' . esc_url( ivc_link( 'buy' ) ) . '">' . c1904_icon( 'addbox' ) . 'Type a purchase</a>'; // phpcs:ignore
	}
	echo '</div>';
	if ( $low ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Reorder now <span class="ivc-n">' . (int) count( $low ) . '</span></h3></div><div class="ivc-cards">';
		foreach ( $low as $it ) {
			$left = $it['use'] ? floor( $it['qty'] / $it['use'] ) : null;
			$pct  = $it['reorder'] > 0 ? max( 4, min( 100, $it['qty'] / $it['reorder'] * 100 ) ) : 0;
			echo '<div class="ivc-card is-low"><b>' . esc_html( $it['name'] ) . '</b><span class="ivc-bar"><i style="width:' . (int) $pct . '%"></i></span><small>' . esc_html( ivc_qty( $it['qty'] ) ) . ' ' . esc_html( $it['unit'] ) . ' left · reorder at ' . esc_html( ivc_qty( $it['reorder'] ) ) . ( null !== $left ? ' · ' . ( $left < 1 ? 'under a day' : (int) $left . ' day' . ( 1 === (int) $left ? '' : 's' ) ) . ' of use' : '' ) . '</small></div>';
		}
		echo '</div></section>';
	}
	if ( $recent ) {
		$max = max( array_column( $recent, 'used' ) ) ?: 1;
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>What the kitchen used</h3></div><div class="ui-card ivc-bars">';
		foreach ( array_reverse( $recent, true ) as $d => $x ) {
			echo '<a href="' . esc_url( ivc_link( 'sheet', array( 'day' => $d ) ) ) . '" class="ivc-bars__c"><i style="height:' . (int) max( 4, round( $x['used'] / $max * 100 ) ) . '%"></i><b>' . esc_html( c1904_naira( round( $x['used'] ) ) ) . '</b><small>' . esc_html( mysql2date( 'D j', $d ) ) . '</small></a>';
		}
		echo '</div></section>';
	}
	usort( $items, fn( $a, $b ) => ( $b['low'] <=> $a['low'] ) ?: strcasecmp( $a['name'], $b['name'] ) );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>All stock</h3></div><input class="ivc-find" type="search" placeholder="Find an item" data-ivc-find autocomplete="off"><div class="ui-card ivc-list" data-ivc-list><div class="ivc-row ivc-row--3 ivc-row--h"><span>Item</span><span class="ivc-r">On hand</span><span class="ivc-r">Value</span></div>';
	if ( ! $items ) {
		echo '<p class="ui-fine">Nothing yet. Upload the purchase sheet to start.</p>';
	}
	foreach ( $items as $it ) {
		echo '<div class="ivc-row ivc-row--3' . ( $it['low'] ? ' is-low' : '' ) . '" data-ivc-name="' . esc_attr( strtolower( $it['name'] ) ) . '"><span><b>' . esc_html( $it['name'] ) . '</b><small>' . ( $it['cost'] > 0 ? esc_html( c1904_naira( $it['cost'] ) ) . ' per ' . esc_html( strtolower( $it['unit'] ?: 'unit' ) ) : 'no price yet' ) . ( $it['last'] ? '' : ' · not counted yet' ) . '</small></span><span class="ivc-r"><b>' . esc_html( ivc_qty( $it['qty'] ) ) . '</b><small>' . esc_html( $it['unit'] ) . '</small></span><span class="ivc-r"><b>' . esc_html( c1904_naira( $it['value'] ) ) . '</b></span></div>';
	}
	echo '<div class="ivc-row ivc-row--3 ivc-row--t"><span><b>Total</b></span><span></span><span class="ivc-r"><b>' . esc_html( c1904_naira( $value ) ) . '</b></span></div></div></section>';
}

function ivc_screen_count( array $items ) {
	if ( ! ivc_can_count() ) {
		echo c1904_empty( 'receipt', 'Accountant only', 'The closing count is entered by the accountant.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( ivc_link( 'home' ) ) . '">Back</a>' ); // phpcs:ignore
		return;
	}
	$today = current_time( 'Y-m-d' );
	$day   = ivc_valid_day( sanitize_text_field( wp_unslash( $_GET['day'] ?? '' ) ) ) ?: gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) ); // phpcs:ignore
	echo '<section class="rq-head"><h2>Closing count</h2><p>Count what is left on the shelf. The system takes it away from what was in the store and shows what the kitchen used.</p></section>';
	ivc_daynav( 'count', $day, $today );
	if ( ! $items ) {
		echo c1904_empty( 'receipt', 'No items yet', 'Upload the purchase sheet first so the items exist.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( ivc_link( 'upload' ) ) . '">Upload purchases</a>' ); // phpcs:ignore
		return;
	}
	echo '<input class="ivc-find" type="search" placeholder="Find an item" data-ivc-find autocomplete="off">';
	echo '<form method="post" class="ui-form" data-busy data-ivc-count>' . ivc_nonce( 'count' ) . '<input type="hidden" name="day" value="' . esc_attr( $day ) . '"><div class="ui-card ivc-list ivc-count" data-ivc-list><div class="ivc-row ivc-row--h"><span>Item</span><span class="ivc-r">In store</span><span class="ivc-r">Left</span><span class="ivc-r">Used</span></div>';
	foreach ( $items as $it ) {
		$closes = $it['closes'];
		$mine   = $closes[ $day ] ?? null;
		unset( $closes[ $day ] );
		$row = null;
		foreach ( ivc_chain( $closes + array( $day => 0 ), $it['buys'] ) as $r ) {
			if ( $r['day'] === $day ) {
				$row = $r;
			}
		}
		$avail = $row ? $row['open_q'] + $row['buy_q'] : 0;
		echo '<label class="ivc-row" data-ivc-name="' . esc_attr( strtolower( $it['name'] ) ) . '" data-avail="' . esc_attr( $avail ) . '" data-cost="' . esc_attr( $row && $avail > 0 ? ( $row['open_v'] + $row['buy_v'] ) / $avail : $it['cost'] ) . '"><span><b>' . esc_html( $it['name'] ) . '</b><small>' . ( $row && $row['buy_q'] > 0 ? 'opening ' . esc_html( ivc_qty( $row['open_q'] ) ) . ' + bought ' . esc_html( ivc_qty( $row['buy_q'] ) ) : 'opening ' . esc_html( ivc_qty( $avail ) ) ) . ' ' . esc_html( $it['unit'] ) . '</small></span><span class="ivc-r"><b>' . esc_html( ivc_qty( $avail ) ) . '</b></span><span class="ivc-r"><input type="text" inputmode="decimal" name="qty[' . (int) $it['id'] . ']" value="' . ( null !== $mine ? esc_attr( ivc_qty( $mine ) ) : '' ) . '" placeholder="-" data-ivc-in></span><span class="ivc-r ivc-used" data-ivc-used>-</span></label>';
	}
	echo '</div><p class="ui-fine">Leave a box empty to skip that item. Saving a day again replaces the earlier figure.</p><div class="ivc-dock"><span data-ivc-progress>0 of ' . (int) count( $items ) . ' counted</span><button class="ui-btn" type="submit">Save count</button></div></form>';
}

function ivc_screen_sheet( array $items ) {
	$today = current_time( 'Y-m-d' );
	$day   = ivc_valid_day( sanitize_text_field( wp_unslash( $_GET['day'] ?? '' ) ) ); // phpcs:ignore
	if ( '' === $day ) {
		$all = array();
		foreach ( $items as $it ) {
			$all = array_merge( $all, array_keys( $it['closes'] ) );
		}
		rsort( $all );
		$day = $all ? $all[0] : gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
	}
	echo '<section class="rq-head"><h2>Daily sheet</h2><p>Opening + bought - closing = used, in quantity and in naira, with what the cafe sold that day.</p></section>';
	ivc_daynav( 'sheet', $day, $today );
	$rows = array();
	foreach ( $items as $it ) {
		foreach ( $it['chain'] as $r ) {
			if ( $r['day'] === $day ) {
				$rows[] = array( $it, $r );
			}
		}
	}
	global $wpdb;
	$bl = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT b.*, i.name, i.unit FROM ' . c1904_table( 'ivc_buys' ) . ' b JOIN ' . c1904_table( 'inv_items' ) . ' i ON i.id = b.item_id WHERE b.day = %s ORDER BY b.id', $day ) ); // phpcs:ignore
	$tu = 0.0;
	$tc = 0.0;
	foreach ( $rows as $x ) {
		$tu += max( 0, $x[1]['used_v'] );
		$tc += $x[1]['close_v'];
	}
	$sold = ivc_sales( $day );
	if ( ! $rows && ! $bl && ! $sold['total'] ) {
		echo c1904_empty( 'receipt', 'Nothing for this day', 'No count, purchase or sale was saved for ' . mysql2date( 'j M Y', $day ) . '.', ivc_can_count() ? '<a class="ui-btn ui-btn--sm" href="' . esc_url( ivc_link( 'count', array( 'day' => $day ) ) ) . '">Enter the count</a>' : '' ); // phpcs:ignore
		return;
	}
	if ( $rows ) {
		$pct = $sold['total'] > 0 ? $tu / $sold['total'] * 100 : null;
		echo '<div class="ivc-kpis"><div class="ivc-kpi"><small>Used</small><b>' . esc_html( c1904_naira( round( $tu ) ) ) . '</b><span>' . (int) count( $rows ) . ' items counted</span></div><div class="ivc-kpi"><small>Sold</small><b>' . esc_html( $sold['total'] > 0 ? c1904_naira( round( $sold['total'] ) ) : '-' ) . '</b><span>' . ( $sold['total'] > 0 ? 'all channels' : 'none recorded' ) . '</span></div><div class="ivc-kpi ' . ( null !== $pct && $pct > 45 ? 'is-warn' : ( null !== $pct ? 'is-good' : '' ) ) . '"><small>Material cost</small><b>' . esc_html( null !== $pct ? number_format( $pct, 0 ) . '%' : '-' ) . '</b><span>of sales</span></div></div>'; // phpcs:ignore
		echo '<div class="ivc-acts"><a class="ui-btn ui-btn--ghost ui-btn--sm" href="' . esc_url( add_query_arg( array( 'ivc_csv' => 1, 'day' => $day ), ivc_link( 'sheet' ) ) ) . '">' . c1904_icon( 'download' ) . 'Download CSV</a></div>'; // phpcs:ignore
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Material consumed</h3></div><div class="ui-card ivc-list ivc-sheet"><div class="ivc-row ivc-row--h"><span>Item</span><span class="ivc-r">Had</span><span class="ivc-r">Left</span><span class="ivc-r">Used</span></div>';
		foreach ( $rows as $x ) {
			list( $it, $r ) = $x;
			$odd = $r['used_q'] < -0.0005;
			echo '<div class="ivc-row' . ( $odd ? ' is-off' : '' ) . '"><span><b>' . esc_html( $it['name'] ) . '</b><small>' . ( $r['buy_q'] > 0 ? 'opening ' . esc_html( ivc_qty( $r['open_q'] ) ) . ' + bought ' . esc_html( ivc_qty( $r['buy_q'] ) ) : 'opening ' . esc_html( ivc_qty( $r['open_q'] ) ) ) . ' · ' . esc_html( c1904_naira( $r['avg'] ) ) . ' each</small>' . ( $odd ? '<small class="ivc-flag">Counted more than was in store. Check the count or a missing purchase.</small>' : '' ) . '</span><span class="ivc-r"><b>' . esc_html( ivc_qty( $r['open_q'] + $r['buy_q'] ) ) . '</b></span><span class="ivc-r"><b>' . esc_html( ivc_qty( $r['close_q'] ) ) . '</b></span><span class="ivc-r"><b>' . esc_html( ivc_qty( $r['used_q'] ) ) . '</b><small>' . esc_html( c1904_naira( $r['used_v'] ) ) . '</small></span></div>';
		}
		echo '<div class="ivc-row ivc-row--t"><span><b>Total used</b><small>Stock value left: ' . esc_html( c1904_naira( $tc ) ) . '</small></span><span></span><span></span><span class="ivc-r"><b>' . esc_html( c1904_naira( $tu ) ) . '</b></span></div></div></section>';
	}
	if ( $sold['total'] > 0 || $sold['items'] ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>What was sold</h3></div><div class="ui-card ivc-list"><div class="ivc-row ivc-row--s ivc-row--h"><span>Channel</span><span class="ivc-r">Orders</span><span class="ivc-r">Sales</span></div>';
		echo '<div class="ivc-row ivc-row--s"><span><b>Counter and website</b></span><span class="ivc-r">' . (int) $sold['counter']['n'] . '</span><span class="ivc-r"><b>' . esc_html( c1904_naira( $sold['counter']['amount'] ) ) . '</b></span></div>';
		echo '<div class="ivc-row ivc-row--s"><span><b>Chowdeck</b>' . ( $sold['chowdeck']['pending'] ? '<small>' . (int) $sold['chowdeck']['pending'] . ' amount still pending</small>' : '' ) . '</span><span class="ivc-r">' . (int) $sold['chowdeck']['n'] . '</span><span class="ivc-r"><b>' . esc_html( c1904_naira( $sold['chowdeck']['gross'] ) ) . '</b></span></div>';
		echo '<div class="ivc-row ivc-row--s ivc-row--t"><span><b>Total sold</b></span><span></span><span class="ivc-r"><b>' . esc_html( c1904_naira( $sold['total'] ) ) . '</b></span></div></div>';
		if ( $sold['items'] ) {
			echo '<div class="ui-card ivc-list ivc-sold"><div class="ivc-row ivc-row--s ivc-row--h"><span>Item sold</span><span class="ivc-r">Qty</span><span class="ivc-r"></span></div>';
			foreach ( array_slice( $sold['items'], 0, 15, true ) as $name => $v ) {
				echo '<div class="ivc-row ivc-row--s"><span><b>' . esc_html( $name ) . '</b></span><span class="ivc-r"><b>' . (int) $v[0] . '</b></span><span class="ivc-r">' . ( $v[1] > 0 ? esc_html( c1904_naira( $v[1] ) ) : '' ) . '</span></div>';
			}
			echo '</div>';
		}
		echo '</section>';
	}
	if ( $bl ) {
		$t = 0.0;
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Purchases on ' . esc_html( mysql2date( 'j M', $day ) ) . '</h3></div><div class="ui-card ivc-list"><div class="ivc-row ivc-row--h"><span>Item</span><span class="ivc-r">Qty</span><span class="ivc-r">Unit cost</span><span class="ivc-r">Total</span></div>';
		foreach ( $bl as $b ) {
			$t += (float) $b->total;
			echo '<div class="ivc-row"><span><b>' . esc_html( $b->name ) . '</b><small>' . esc_html( $b->source ) . '</small></span><span class="ivc-r">' . esc_html( ivc_qty( $b->qty ) ) . ' ' . esc_html( $b->unit ) . '</span><span class="ivc-r">' . esc_html( c1904_naira( $b->unit_cost ) ) . '</span><span class="ivc-r"><b>' . esc_html( c1904_naira( $b->total ) ) . '</b></span></div>';
		}
		echo '<div class="ivc-row ivc-row--t"><span><b>Total purchase</b></span><span></span><span></span><span class="ivc-r"><b>' . esc_html( c1904_naira( $t ) ) . '</b></span></div></div></section>';
	}
}

function ivc_screen_upload() {
	if ( ! ivc_can_buy() ) {
		echo c1904_empty( 'receipt', 'Not for your role', 'The accountant, HR and the CEO add purchases.', '' ); // phpcs:ignore
		return;
	}
	$token  = sanitize_key( $_GET['token'] ?? '' ); // phpcs:ignore
	$parsed = $token ? get_transient( 'ivc_imp_' . get_current_user_id() . '_' . $token ) : false;
	if ( ! $parsed ) {
		echo '<section class="rq-head"><h2>Add purchases</h2><p>Upload the sheet you already keep, or type them in. Either way they land in the same stock.</p></section>';
		echo '<div class="ivc-choice"><form method="post" enctype="multipart/form-data" class="ui-card ivc-choice__c" data-busy>' . ivc_nonce( 'upload' ) . '<span class="ivc-choice__i">' . c1904_icon( 'download' ) . '</span><b>Upload Excel or CSV</b><small>Columns: Item description, UOM, Unit cost, Quantity, Total cost. A messy sheet is fine, you check every line before it is saved.</small><label class="ui-upload ivc-drop"><input type="file" name="sheet" accept=".xlsx,.csv" required><span>Choose the file</span></label><button class="ui-btn ui-btn--block" type="submit">Read the sheet</button><a class="ui-link" href="' . esc_url( add_query_arg( 'ivc_tpl', 1, ivc_link( 'upload' ) ) ) . '">Download a blank sheet to fill</a></form>';
		echo '<a class="ui-card ivc-choice__c" href="' . esc_url( ivc_link( 'buy' ) ) . '"><span class="ivc-choice__i">' . c1904_icon( 'edit' ) . '</span><b>Type a purchase</b><small>One item at a time: date, item, quantity and price. Good for a quick top-up or the stock you already had.</small><span class="ui-btn ui-btn--ghost ui-btn--block">Add by hand</span></a></div>'; // phpcs:ignore
		return;
	}
	$seen  = (array) get_site_option( 'ivc_hashes', array() );
	$known = array();
	global $wpdb;
	foreach ( (array) $wpdb->get_results( 'SELECT id, name FROM ' . c1904_table( 'inv_items' ) . ' WHERE active = 1' ) as $r ) { // phpcs:ignore
		$known[ ivc_key( $r->name ) ] = $r->name;
	}
	$date = $parsed['date'] ?: current_time( 'Y-m-d' );
	$sum  = 0.0;
	echo '<section class="rq-head"><h2>Check the sheet</h2><p><b>' . esc_html( $parsed['file'] ) . '</b>: ' . count( $parsed['lines'] ) . ' lines. Untick any line you do not want.</p></section>';
	foreach ( $parsed['warnings'] as $w ) {
		echo '<p class="rq-warn">' . esc_html( $w ) . '</p>';
	}
	if ( isset( $seen[ $parsed['hash'] ] ) ) {
		echo '<p class="rq-warn">This exact file was already saved for ' . esc_html( mysql2date( 'j M Y', $seen[ $parsed['hash'] ] ) ) . '.</p>';
	}
	echo '<form method="post" class="ui-form" data-busy>' . ivc_nonce( 'import' ) . '<input type="hidden" name="token" value="' . esc_attr( $token ) . '"><label class="ui-field"><span>Date of this purchase' . ( $parsed['date'] ? ' <small>read from the sheet</small>' : '' ) . '</span><input type="date" name="day" value="' . esc_attr( $date ) . '" max="' . esc_attr( current_time( 'Y-m-d' ) ) . '" required></label>';
	echo '<div class="ui-card ivc-list ivc-import"><div class="ivc-row ivc-row--h"><span>Item</span><span class="ivc-r">Qty</span><span class="ivc-r">Unit cost</span><span class="ivc-r">Total</span></div>';
	$keys = array();
	foreach ( $parsed['lines'] as $i => $l ) {
		$k      = ivc_key( $l['name'] );
		$sum   += $l['total'];
		$note   = array();
		if ( isset( $known[ $k ] ) ) {
			$note[] = 'Matches "' . $known[ $k ] . '" already in stock';
		} elseif ( isset( $keys[ $k ] ) ) {
			$note[] = 'Same item as line ' . $keys[ $k ] . ', both are added to it';
		} else {
			$note[] = 'New item';
		}
		$keys[ $k ] = $keys[ $k ] ?? ( $i + 1 );
		echo '<label class="ivc-row' . ( $l['warn'] ? ' is-off' : '' ) . '"><span><input type="checkbox" name="inc[]" value="' . (int) $i . '" checked onchange="this.closest(\'label\').classList.toggle(\'is-skip\',!this.checked)"><i><b>' . esc_html( ivc_title( $l['name'] ) ) . '</b><small>' . esc_html( $l['unit'] ) . ' · ' . esc_html( implode( '. ', $note ) ) . '</small>';
		foreach ( $l['warn'] as $w ) {
			echo '<small class="ivc-flag">' . esc_html( $w ) . '</small>';
		}
		echo '</i></span><span class="ivc-r">' . esc_html( ivc_qty( $l['qty'] ) ) . '</span><span class="ivc-r">' . esc_html( c1904_naira( $l['cost'] ) ) . '</span><span class="ivc-r"><b>' . esc_html( c1904_naira( $l['total'] ) ) . '</b></span></label>';
	}
	echo '<div class="ivc-row ivc-row--t"><span><b>Total purchase</b></span><span></span><span></span><span class="ivc-r"><b>' . esc_html( c1904_naira( $sum ) ) . '</b></span></div></div>';
	if ( isset( $seen[ $parsed['hash'] ] ) ) {
		echo '<label class="ivc-again"><input type="checkbox" name="again" value="1"> Save it again</label>';
	}
	echo '<button class="ui-btn ui-btn--block" type="submit">Save these purchases</button><a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( ivc_link( 'upload' ) ) . '">Start over</a></form>';
}

function ivc_screen_buy() {
	if ( ! ivc_can_buy() ) {
		echo c1904_empty( 'receipt', 'Not for your role', 'The accountant, HR and the CEO add purchases.', '' ); // phpcs:ignore
		return;
	}
	echo '<section class="rq-head"><h2>Add a purchase</h2><p>Type one item you bought. For stock you already had before using this, tick "Starting stock" and set the date to the day before your first count.</p></section>';
	echo '<datalist id="ivc-names">';
	foreach ( c1904_inv_items() as $it ) {
		echo '<option value="' . esc_attr( $it->name ) . '">';
	}
	echo '</datalist><form method="post" class="ui-form ui-card" data-busy>' . ivc_nonce( 'buy' ) . '<label class="ui-field"><span>Date</span><input type="date" name="day" value="' . esc_attr( current_time( 'Y-m-d' ) ) . '" max="' . esc_attr( current_time( 'Y-m-d' ) ) . '" required></label><label class="ui-field"><span>Item</span><input type="text" name="name" list="ivc-names" maxlength="160" required></label><div class="rq-grid rq-grid--2"><label class="ui-field"><span>Quantity</span><input type="text" inputmode="decimal" name="qty" required></label><label class="ui-field"><span>Unit</span><input type="text" name="unit" maxlength="20" placeholder="KG, PKT, BTL"></label></div><div class="rq-grid rq-grid--2"><label class="ui-field"><span>Price</span><input type="text" inputmode="decimal" name="cost" required></label><label class="ui-field"><span>Price is</span><select name="cost_kind"><option value="unit">Per unit</option><option value="total">For the whole quantity</option></select></label></div><label class="ivc-again"><input type="checkbox" name="opening" value="1"> Starting stock (already in the store)</label><button class="ui-btn ui-btn--block" type="submit">Add purchase</button></form>';
}

function ivc_screen_items( array $items ) {
	echo '<section class="rq-head"><h2>Items and reorder levels</h2><p>Set the amount at which you want to be told to buy again. Leave it at 0 for no alert.</p></section>';
	if ( ! ivc_can_buy() ) {
		echo '<p class="ui-fine">View only.</p>';
	}
	echo '<form method="post" class="ui-form" data-busy>' . ivc_nonce( 'items' ) . '<div class="ui-card ivc-list"><div class="ivc-row ivc-row--h"><span>Item</span><span class="ivc-r">On hand</span><span class="ivc-r">Reorder at</span></div>';
	foreach ( $items as $it ) {
		echo '<label class="ivc-row' . ( $it['low'] ? ' is-low' : '' ) . '"><span><b>' . esc_html( $it['name'] ) . '</b><small>' . esc_html( $it['unit'] ) . '</small></span><span class="ivc-r">' . esc_html( ivc_qty( $it['qty'] ) ) . '</span><span class="ivc-r"><input type="text" inputmode="decimal" name="level[' . (int) $it['id'] . ']" value="' . esc_attr( $it['reorder'] > 0 ? ivc_qty( $it['reorder'] ) : '' ) . '" placeholder="0"' . ( ivc_can_buy() ? '' : ' disabled' ) . '></span></label>';
	}
	echo '</div>';
	if ( ivc_can_buy() ) {
		echo '<div class="ui-card"><h3 class="ivc-h3">Add an item</h3><div class="rq-grid rq-grid--2"><label class="ui-field"><span>Name</span><input type="text" name="new_name" maxlength="160"></label><label class="ui-field"><span>Unit</span><input type="text" name="new_unit" maxlength="20" placeholder="KG"></label></div><label class="ui-field"><span>Reorder at</span><input type="text" inputmode="decimal" name="new_level" placeholder="0"></label></div><button class="ui-btn ui-btn--block" type="submit">Save</button>';
	}
	echo '</form>';
}

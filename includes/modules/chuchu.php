<?php
/**
 * Chuchu: the voice and text assistant inside the staff app.
 *
 * - A bar at the top of the staff app lets people ask by voice or text. The browser listens; Gemini thinks and
 *   (optionally) speaks with its own voice. If Gemini's voice is not available the browser voice is used.
 * - Gemini answers by CALLING TOOLS that run here on the server (chu_tool_*). Each person's role decides which tools
 *   exist for them. A tool a role may not use is never offered to Gemini and never runs, so the limit is enforced by
 *   the server, not by asking Gemini to keep quiet.
 * - What leaves the site: business totals, service/item names, and washer first names. Never customer names, phones,
 *   plates, individual salaries, or staff pay lines.
 *
 * Owns: site options chu_on, chu_key (write-only), chu_model, chu_voice, chu_ceo_title; user meta chu_voice.
 * Routes: POST /wp-json/c1904/v1/chuchu/ask and /chuchu/speak. Prefix: chu_.
 * If there is no key, or Gemini fails, Chuchu still answers simple things from the same tools in plain words.
 */
defined( 'ABSPATH' ) || exit;

/* ---------- Settings ---------- */

function chu_on() {
	return (bool) get_site_option( 'chu_on', 0 );
}

function chu_key() {
	return (string) get_site_option( 'chu_key', '' );
}

function chu_model() {
	$m = (string) get_site_option( 'chu_model', 'gemini-3.5-flash-lite' );
	return preg_match( '/^[a-z0-9.\-]{3,60}$/', $m ) ? $m : 'gemini-3.5-flash-lite';
}

function chu_tts_model() {
	return 'gemini-3.1-flash-tts-preview';
}

function chu_link() {
	return c1904_staff_link( 'more', array( 'view' => 'settings', 'sh' => 'chuchu' ) );
}

/** Gemini's own voices. Female first; the default is a warm one. */
function chu_voices() {
	return array(
		'Sulafat'      => array( 'Sulafat', 'Warm, female' ),
		'Achernar'     => array( 'Achernar', 'Soft, female' ),
		'Aoede'        => array( 'Aoede', 'Breezy, female' ),
		'Vindemiatrix' => array( 'Vindemiatrix', 'Gentle, female' ),
		'Kore'         => array( 'Kore', 'Firm, female' ),
		'Leda'         => array( 'Leda', 'Youthful, female' ),
		'Charon'       => array( 'Charon', 'Informative, male' ),
		'Orus'         => array( 'Orus', 'Firm, male' ),
	);
}

function chu_voice() {
	// One voice for everyone, chosen in Chuchu settings.
	$v = (string) get_site_option( 'chu_voice', 'Sulafat' );
	return isset( chu_voices()[ $v ] ) ? $v : 'Sulafat';
}

/* ---------- Who may know what ---------- */

/**
 * The areas this person may ask about. Each flag decides which tools exist for them.
 * money: sales, expenses and profit for the whole business (super admin, CEO, administrator, accountant, CFO).
 * carwash / cafe: managers get the side(s) they work on, which is what their own screens already show.
 */
function chu_scope() {
	$none = array( 'who' => '', 'money' => false, 'carwash' => false, 'cafe' => false );
	if ( ! is_user_logged_in() || ! function_exists( 'c1904_is_staff' ) || ! c1904_is_staff() ) {
		return $none;
	}
	$full = ( function_exists( 'c1904_is_overseer' ) && c1904_is_overseer() ) || current_user_can( 'c1904_finance' ) || current_user_can( 'c1904_cfo' );
	if ( $full ) {
		return array( 'who' => 'full', 'money' => true, 'carwash' => true, 'cafe' => true );
	}
	if ( current_user_can( 'c1904_manage' ) && function_exists( 'c1904_in_unit' ) ) {
		return array( 'who' => 'manager', 'money' => false, 'carwash' => c1904_in_unit( 'carwash' ), 'cafe' => c1904_in_unit( 'cafe' ) );
	}
	return array( 'who' => 'floor', 'money' => false, 'carwash' => false, 'cafe' => false );
}

function chu_tier() {
	$s = chu_scope();
	return $s['who'];
}

/** Screens Chuchu may open for a person, name => [label, tab, args]. */
function chu_screens( array $s ) {
	$all = array(
		'overview' => array( 'the Overview', 'hub', array() ),
		'profit'   => array( 'Profit', 'fin_pnl', array() ),
		'money'    => array( 'Money in', 'fin_today', array() ),
		'cafe'     => array( 'Cafe dashboard', 'cafe_dash', array() ),
		'carwash'  => array( 'Car wash dashboard', 'dashboard', array() ),
		'washers'  => array( 'Washers', 'washers', array() ),
		'expenses' => array( 'Expenses', 'expenses', array() ),
		'settings' => array( 'Settings', 'more', array( 'view' => 'settings' ) ),
	);
	$out = array( 'settings' => $all['settings'] );
	if ( $s['money'] ) {
		return $all;
	}
	if ( $s['carwash'] ) {
		$out['carwash'] = $all['carwash'];
		$out['washers'] = $all['washers'];
	}
	if ( $s['cafe'] ) {
		$out['cafe'] = $all['cafe'];
	}
	return $out;
}

/* ---------- Tools Gemini may call ---------- */

/** Resolves a period name or two dates to [from, to, label]. */
function chu_range( $period, $from = '', $to = '' ) {
	$t = c1904_today();
	$d = fn( $x ) => gmdate( 'Y-m-d', strtotime( $x ) );
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $to ) && $from <= $to && ( strtotime( $to ) - strtotime( $from ) ) < 400 * DAY_IN_SECONDS ) {
		return array( $from, $to, $from . ' to ' . $to );
	}
	switch ( $period ) {
		case 'yesterday':
			$y = $d( $t . ' -1 day' );
			return array( $y, $y, 'yesterday' );
		case 'this_week':
			return array( gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $t ) ) ), $t, 'this week so far' );
		case 'last_week':
			$m = gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $t ) ) );
			return array( $d( $m . ' -7 days' ), $d( $m . ' -1 day' ), 'last week' );
		case 'this_month':
			return array( gmdate( 'Y-m-01', strtotime( $t ) ), $t, 'this month so far' );
		case 'last_month':
			$f = strtotime( 'first day of last month', strtotime( $t ) );
			return array( gmdate( 'Y-m-01', $f ), gmdate( 'Y-m-t', $f ), 'last month' );
		case 'last_7_days':
			return array( $d( $t . ' -6 days' ), $t, 'the last 7 days' );
		case 'last_30_days':
			return array( $d( $t . ' -29 days' ), $t, 'the last 30 days' );
		default:
			return array( $t, $t, 'today' );
	}
}

/** The same length of time just before a range, for "compared with before". */
function chu_prev_range( $from, $to ) {
	$days = (int) round( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1;
	return array( gmdate( 'Y-m-d', strtotime( $from . ' -' . $days . ' days' ) ), gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) ) );
}

function chu_top( array $m, $n, $asc = false ) {
	if ( $asc ) {
		asort( $m );
	} else {
		arsort( $m );
	}
	return array_slice( $m, 0, $n, true );
}

function chu_hours( array $by ) {
	arsort( $by );
	$out = array();
	foreach ( array_slice( $by, 0, 3, true ) as $h => $n ) {
		$out[] = sprintf( '%02d:00', $h ) . ' (' . $n . ')';
	}
	return $out;
}

function chu_tool_overview( array $a, array $s ) {
	if ( ! $s['money'] ) {
		return array( 'error' => 'This person may not see business-wide figures.' );
	}
	list( $f, $t, $label ) = chu_range( $a['period'] ?? 'today', $a['from'] ?? '', $a['to'] ?? '' );
	list( $pf, $pt )       = chu_prev_range( $f, $t );
	$one                   = function ( $x, $y ) {
		$p = c1904_fin_pnl( $x, $y );
		$m = $p['money'];
		return array(
			'car_wash_sales'      => (int) $m['carwash']['total'],
			'car_wash_cars'       => (int) $m['carwash']['count'],
			'cafe_sales'          => (int) $m['cafe']['total'],
			'cafe_orders'         => (int) $m['cafe']['count'],
			'total_sales'         => (int) $m['total'],
			'washer_pay_total'    => (int) $p['washer'],
			'expenses_total'      => (int) round( $p['expenses'] ),
			'top_expense_types'   => array_map( 'intval', array_slice( $p['exp_by'], 0, 6, true ) ),
			'net_profit_or_loss'  => (int) round( $p['net'] ),
			'paid_by'             => array_map( 'intval', $m['by'] ),
		);
	};
	return array( 'period' => $label, 'from' => $f, 'to' => $t, 'figures' => $one( $f, $t ), 'before_that' => array( 'from' => $pf, 'to' => $pt, 'figures' => $one( $pf, $pt ) ) );
}

function chu_wash_stats( $f, $t ) {
	$o = array( 'cars' => 0, 'sales' => 0, 'svc' => array(), 'veh' => array(), 'pay' => array(), 'washer' => array(), 'hour' => array(), 'day' => array(), 'void' => 0 );
	foreach ( c1904_washes_between( $f, $t ) as $w ) {
		if ( 'OK' !== $w->status ) {
			$o['void']++;
			continue;
		}
		$a = (int) $w->amount;
		$o['cars']++;
		$o['sales'] += $a;
		$o['svc'][ $w->wash_name ]            = ( $o['svc'][ $w->wash_name ] ?? 0 ) + 1;
		$o['veh'][ $w->vehicle_type ?: 'Unknown' ] = ( $o['veh'][ $w->vehicle_type ?: 'Unknown' ] ?? 0 ) + 1;
		$o['pay'][ $w->payment_method ]       = ( $o['pay'][ $w->payment_method ] ?? 0 ) + $a;
		$h                                     = (int) substr( (string) $w->created_at, 11, 2 );
		$o['hour'][ $h ]                       = ( $o['hour'][ $h ] ?? 0 ) + 1;
		$d                                     = substr( (string) $w->created_at, 0, 10 );
		$o['day'][ $d ]                        = ( $o['day'][ $d ] ?? 0 ) + $a;
		$n                                     = $w->washer_id > 0 ? preg_split( '/\s+/', trim( (string) $w->washer_name ) )[0] : 'No washer named';
		$o['washer'][ $n ]                     = array( ( $o['washer'][ $n ][0] ?? 0 ) + 1, ( $o['washer'][ $n ][1] ?? 0 ) + $a );
	}
	return $o;
}

function chu_tool_carwash( array $a, array $s ) {
	if ( ! $s['carwash'] ) {
		return array( 'error' => 'This person may not see car wash figures.' );
	}
	list( $f, $t, $label ) = chu_range( $a['period'] ?? 'today', $a['from'] ?? '', $a['to'] ?? '' );
	list( $pf, $pt )       = chu_prev_range( $f, $t );
	$x                     = chu_wash_stats( $f, $t );
	$p                     = chu_wash_stats( $pf, $pt );
	$wash                  = array();
	foreach ( $x['washer'] as $n => $v ) {
		$wash[] = array( 'washer' => $n, 'cars' => $v[0], 'sales' => $v[1] );
	}
	usort( $wash, fn( $q, $r ) => $r['sales'] <=> $q['sales'] );
	$days = $x['day'];
	arsort( $days );
	return array(
		'period'            => $label,
		'from'              => $f,
		'to'                => $t,
		'cars_washed'       => $x['cars'],
		'sales'             => $x['sales'],
		'average_per_car'   => $x['cars'] ? (int) round( $x['sales'] / $x['cars'] ) : 0,
		'washers_ranked_by_sales' => $wash,
		'services_by_count' => chu_top( $x['svc'], 8 ),
		'vehicle_types'     => $x['veh'],
		'paid_by'           => $x['pay'],
		'busiest_hours'     => chu_hours( $x['hour'] ),
		'best_day'          => $days ? array( key( $days ) => current( $days ) ) : null,
		'voided_washes'     => $x['void'],
		'before_that'       => array( 'from' => $pf, 'to' => $pt, 'cars_washed' => $p['cars'], 'sales' => $p['sales'] ),
	);
}

function chu_tool_cafe( array $a, array $s ) {
	if ( ! $s['cafe'] ) {
		return array( 'error' => 'This person may not see cafe figures.' );
	}
	list( $f, $t, $label ) = chu_range( $a['period'] ?? 'today', $a['from'] ?? '', $a['to'] ?? '' );
	list( $pf, $pt )       = chu_prev_range( $f, $t );
	$cats                  = array();
	foreach ( c1904_cafe_categories( false ) as $c ) {
		$cats[ (int) $c->id ] = $c->name;
	}
	$menu = array();
	foreach ( c1904_cafe_items( true ) as $i ) {
		$menu[ (int) $i->id ] = array( $i->name, $cats[ (int) $i->category_id ] ?? 'Other', (bool) $i->sold_out );
	}
	$run = function ( $x, $y ) use ( $menu ) {
		$o = array( 'orders' => 0, 'sales' => 0, 'items' => array(), 'cat' => array(), 'pay' => array(), 'hour' => array(), 'src' => array(), 'void' => 0 );
		foreach ( c1904_cafe_orders_between( $x, $y ) as $r ) {
			if ( 'OK' !== $r->status ) {
				$o['void']++;
				continue;
			}
			$o['orders']++;
			$o['sales']                    += (int) $r->amount;
			$ch                = c1904_pay_channel( $r->payment_method );
			$o['pay'][ $ch ] = ( $o['pay'][ $ch ] ?? 0 ) + (int) $r->amount;
			$h                              = (int) substr( (string) $r->created_at, 11, 2 );
			$o['hour'][ $h ]                = ( $o['hour'][ $h ] ?? 0 ) + 1;
			$src                            = isset( $r->source ) && '' !== $r->source ? (string) $r->source : 'counter';
			$o['src'][ $src ]               = ( $o['src'][ $src ] ?? 0 ) + 1;
			foreach ( c1904_cafe_lines( $r ) as $l ) {
				if ( empty( $l['id'] ) ) {
					continue; // Fees, not menu items.
				}
				$id = (int) $l['id'];
				$n  = $l['name'];
				$c  = $menu[ $id ][1] ?? 'Other';
				$o['items'][ $n ]  = array( ( $o['items'][ $n ][0] ?? 0 ) + (int) $l['qty'], ( $o['items'][ $n ][1] ?? 0 ) + (int) $l['line'] );
				$o['cat'][ $c ]    = array( ( $o['cat'][ $c ][0] ?? 0 ) + (int) $l['qty'], ( $o['cat'][ $c ][1] ?? 0 ) + (int) $l['line'] );
			}
		}
		return $o;
	};
	$x = $run( $f, $t );
	$p = $run( $pf, $pt );
	uasort( $x['items'], fn( $q, $r ) => $r[0] <=> $q[0] );
	$top  = array();
	foreach ( array_slice( $x['items'], 0, 8, true ) as $n => $v ) {
		$top[] = array( 'item' => $n, 'sold' => $v[0], 'sales' => $v[1] );
	}
	$slow = array();
	foreach ( array_slice( array_reverse( $x['items'], true ), 0, 6, true ) as $n => $v ) {
		$slow[] = array( 'item' => $n, 'sold' => $v[0], 'sales' => $v[1] );
	}
	$unsold = array();
	foreach ( $menu as $m ) {
		if ( ! isset( $x['items'][ $m[0] ] ) ) {
			$unsold[] = $m[0];
		}
	}
	$cat = array();
	foreach ( $x['cat'] as $n => $v ) {
		$cat[] = array( 'category' => $n, 'units_sold' => $v[0], 'sales' => $v[1] );
	}
	usort( $cat, fn( $q, $r ) => $r['sales'] <=> $q['sales'] );
	$out = array(
		'period'               => $label,
		'from'                 => $f,
		'to'                   => $t,
		'orders'               => $x['orders'],
		'sales'                => $x['sales'],
		'average_order'        => $x['orders'] ? (int) round( $x['sales'] / $x['orders'] ) : 0,
		'best_sellers'         => $top,
		'slowest_sellers'      => $slow,
		'menu_items_not_sold_at_all' => array_slice( $unsold, 0, 12 ),
		'categories_by_sales'  => $cat,
		'paid_by'              => $x['pay'],
		'orders_by_source'     => $x['src'],
		'busiest_hours'        => chu_hours( $x['hour'] ),
		'voided_orders'        => $x['void'],
		'sold_out_right_now'   => array_values( array_map( fn( $m ) => $m[0], array_filter( $menu, fn( $m ) => $m[2] ) ) ),
		'before_that'          => array( 'from' => $pf, 'to' => $pt, 'orders' => $p['orders'], 'sales' => $p['sales'] ),
	);
	return $out; // A cafe manager's own screens show takings and items, so those stay. Profit and expenses are separate tools.
}

function chu_tool_expenses( array $a, array $s ) {
	if ( ! $s['money'] ) {
		return array( 'error' => 'This person may not see expenses.' );
	}
	list( $f, $t, $label ) = chu_range( $a['period'] ?? 'this_month', $a['from'] ?? '', $a['to'] ?? '' );
	$cat                   = array();
	$unit                  = array();
	$n                     = 0;
	$tot                   = 0;
	foreach ( c1904_expenses_between_raw( $f, $t ) as $e ) {
		if ( 'OK' !== $e->status ) {
			continue;
		}
		$n++;
		$tot                   += (float) $e->amount;
		$cat[ $e->category ]    = ( $cat[ $e->category ] ?? 0 ) + (float) $e->amount;
		$u                      = $e->unit ?? 'carwash';
		$unit[ $u ]             = ( $unit[ $u ] ?? 0 ) + (float) $e->amount;
	}
	return array( 'period' => $label, 'entries' => $n, 'total' => (int) round( $tot ), 'by_type' => array_map( 'intval', chu_top( $cat, 8 ) ), 'by_business' => array_map( 'intval', $unit ) );
}

function chu_tool_concerns( array $a, array $s ) {
	if ( ! $s['money'] ) {
		return array( 'error' => 'This person may not see concerns.' );
	}
	$r  = c1904_fin_ranges();
	$f  = array();
	foreach ( array( 'today' => 'today', 'week' => 'this_week', 'month' => 'this_month' ) as $k => $label ) {
		$p = c1904_fin_pnl( $r[ $k ][1], $r[ $k ][2] );
		$f[ $label ] = array( 'car_wash_sales' => (int) $p['money']['carwash']['total'], 'cafe_sales' => (int) $p['money']['cafe']['total'], 'expenses' => (int) round( $p['expenses'] ), 'net_profit' => (int) round( $p['net'] ) );
	}
	$c = chu_flags( $f );
	$w = chu_range( 'this_week' );
	$l = chu_range( 'last_week' );
	$a1 = chu_wash_stats( $w[0], $w[1] );
	$a2 = chu_wash_stats( $l[0], $l[1] );
	if ( $a2['sales'] > 0 && $a1['sales'] < 0.5 * $a2['sales'] && gmdate( 'N' ) >= 4 ) {
		$c[] = 'Car wash sales this week are less than half of last week.';
	}
	return array( 'concerns' => $c ? $c : array( 'None found by the automatic checks.' ), 'checks_run' => 'loss, expenses over 60% of sales, no sales yet, car wash well below last week' );
}

/** Plain-rule concerns, worked out here so the model does not have to guess. */
function chu_flags( array $f ) {
	$c = array();
	foreach ( array( 'this_week' => 'this week', 'this_month' => 'this month' ) as $k => $l ) {
		if ( empty( $f[ $k ] ) ) {
			continue;
		}
		$x = $f[ $k ];
		$s = $x['car_wash_sales'] + $x['cafe_sales'];
		if ( $x['net_profit'] < 0 ) {
			$c[] = 'Loss ' . $l . ': net profit is negative.';
		}
		if ( $s > 0 && $x['expenses'] > 0.6 * $s ) {
			$c[] = 'Expenses ' . $l . ' are over 60% of sales.';
		}
	}
	$t = $f['today'] ?? array( 'expenses' => 0, 'car_wash_sales' => 0, 'cafe_sales' => 0 );
	if ( $t['expenses'] > 0 && 0 === $t['car_wash_sales'] + $t['cafe_sales'] ) {
		$c[] = 'Money went out today but nothing has been sold yet.';
	}
	return $c;
}

/** The tools this person may use, as Gemini function declarations. */
/** Kitchen: orders flowing through, what was made, pastry batches, order stages. Cafe scope only. */
function chu_tool_kitchen( array $a, array $s ) {
	if ( ! $s['cafe'] ) {
		return array( 'error' => 'This person may not see cafe or kitchen figures.' );
	}
	list( $f, $t, $label ) = chu_range( $a['period'] ?? 'today', $a['from'] ?? '', $a['to'] ?? '' );
	if ( strtotime( $t ) - strtotime( $f ) > 8 * DAY_IN_SECONDS ) {
		$f = gmdate( 'Y-m-d', strtotime( $t . ' -7 days' ) );
	}
	$stage = array();
	$src   = array();
	$made  = array();
	$n     = 0;
	$void  = 0;
	$units = 0;
	$pastry_sold = 0;
	$cats  = array();
	foreach ( c1904_cafe_categories( false ) as $c ) {
		$cats[ (int) $c->id ] = $c->name;
	}
	$item_cat = array();
	foreach ( c1904_cafe_items( true ) as $i ) {
		$item_cat[ (int) $i->id ] = (int) $i->category_id;
	}
	foreach ( c1904_cafe_orders_between( $f, $t ) as $r ) {
		if ( 'OK' !== $r->status ) {
			$void++;
			continue;
		}
		$n++;
		$st           = '' !== trim( (string) $r->stage ) ? (string) $r->stage : 'Paid';
		$stage[ $st ] = ( $stage[ $st ] ?? 0 ) + 1;
		$so           = isset( $r->source ) && '' !== $r->source ? strtolower( (string) $r->source ) : 'counter';
		$src[ $so ]   = ( $src[ $so ] ?? 0 ) + 1;
		foreach ( c1904_cafe_lines( $r ) as $l ) {
			if ( empty( $l['id'] ) ) {
				continue;
			}
			$q                  = (int) $l['qty'];
			$units             += $q;
			$made[ $l['name'] ] = ( $made[ $l['name'] ] ?? 0 ) + $q;
			if ( 9 === ( $item_cat[ (int) $l['id'] ] ?? 0 ) ) {
				$pastry_sold += $q;
			}
		}
	}
	arsort( $made );
	$batches = array();
	$baked   = 0;
	if ( function_exists( 'k1904_batches' ) ) {
		for ( $d = strtotime( $f ); $d <= strtotime( $t ); $d += DAY_IN_SECONDS ) {
			foreach ( k1904_batches( gmdate( 'Y-m-d', $d ) ) as $b ) {
				$batches[] = array( 'day' => gmdate( 'Y-m-d', $d ), 'pastry' => (string) ( $b['name'] ?? '' ), 'batch_number' => (int) ( $b['no'] ?? 0 ), 'time' => (string) ( $b['time'] ?? '' ), 'made' => (int) ( $b['qty'] ?? 0 ) );
				$baked    += (int) ( $b['qty'] ?? 0 );
			}
		}
	}
	$in = 0;
	if ( function_exists( 'k1904_roster' ) && c1904_today() >= $f ) {
		foreach ( k1904_roster( c1904_today() ) as $r ) {
			if ( '' !== $r['times'] ) {
				$in++;
			}
		}
	}
	return array(
		'period'                        => $label,
		'from'                          => $f,
		'to'                            => $t,
		'orders_sent_to_kitchen'        => $n,
		'cancelled_orders'              => $void,
		'orders_by_stage'               => $stage,
		'orders_by_source'              => $src,
		'items_prepared_in_total'       => $units,
		'most_prepared_items'           => array_slice( $made, 0, 10, true ),
		'pastries_sold'                 => $pastry_sold,
		'pastry_batches_recorded'       => $batches,
		'pastries_baked_total'          => $baked,
		'kitchen_staff_clocked_in_today' => $in,
		'note'                          => 'Stage names are the app\'s own. Batches are what the chef recorded as baked.',
	);
}

/* ---------- More areas: bookings, requisitions, stock, attendance, deliveries. Counts and items only: never customer names, phones, plates or individual pay or staff names. ---------- */

function chu_can_requisitions( array $s ) {
	return function_exists( 'c1904_rq_can_see' ) && c1904_rq_can_see();
}

function chu_can_stock( array $s ) {
	return function_exists( 'ivc_can_see' ) && ivc_can_see();
}

function chu_can_attendance( array $s ) {
	return 'full' === $s['who'] || ( is_user_logged_in() && current_user_can( 'c1904_hr_review' ) );
}

function chu_tool_bookings( array $a, array $s ) {
	if ( ! $s['carwash'] ) {
		return array( 'error' => 'This person may not see car wash bookings.' );
	}
	$days = array();
	$all  = 0;
	$type = array();
	for ( $i = 0; $i < 8; $i++ ) {
		$d  = gmdate( 'Y-m-d', strtotime( c1904_today() . " +$i days" ) );
		$by = array();
		$n  = 0;
		foreach ( c1904_bookings_for_date( $d ) as $b ) {
			$n++;
			$by[ strtolower( (string) $b->time_of_day ) ]  = ( $by[ strtolower( (string) $b->time_of_day ) ] ?? 0 ) + 1;
			$vt                                             = '' !== $b->vehicle_type ? $b->vehicle_type : 'other';
			$type[ $vt ]                                    = ( $type[ $vt ] ?? 0 ) + 1;
		}
		$all += $n;
		if ( $n ) {
			$days[] = array( 'date' => $d, 'bookings' => $n, 'by_time_of_day' => $by );
		}
	}
	return array( 'next_8_days_total' => $all, 'days_with_bookings' => $days, 'by_vehicle_type' => $type, 'note' => 'Customer names, plates and phones are never shared.' );
}

function chu_tool_requisitions( array $a, array $s ) {
	if ( ! chu_can_requisitions( $s ) ) {
		return array( 'error' => 'This person may not see requisitions.' );
	}
	$states = function_exists( 'c1904_rq_states' ) ? c1904_rq_states() : array();
	$money  = function_exists( 'c1904_rq_can_money' ) && c1904_rq_can_money();
	$by     = array();
	$open   = array();
	$value  = 0;
	foreach ( c1904_rq_all( 200 ) as $r ) {
		if ( 'full' !== $s['who'] && 'general' !== $r->side && ! ( ( 'cafe' === $r->side && $s['cafe'] ) || ( 'carwash' === $r->side && $s['carwash'] ) ) ) {
			continue;
		}
		$lab        = $states[ $r->status ][0] ?? $r->status;
		$by[ $lab ] = ( $by[ $lab ] ?? 0 ) + 1;
		if ( ! in_array( $r->status, array( 'CLOSED', 'REJECTED' ), true ) ) {
			$row = array( 'title' => $r->title, 'department' => $r->dept, 'side' => $r->side, 'status' => $lab, 'needed_by' => (string) $r->needed_by, 'raised' => substr( (string) $r->created_at, 0, 10 ) );
			if ( $money ) {
				$row['estimated_total'] = (int) $r->est_total;
				$value                 += (int) $r->est_total;
			}
			$open[] = $row;
		}
	}
	$out = array( 'by_status' => $by, 'waiting_for_this_person' => function_exists( 'c1904_rq_waiting_count' ) ? c1904_rq_waiting_count() : 0, 'open_requisitions' => array_slice( $open, 0, 15 ), 'open_count' => count( $open ) );
	if ( $money ) {
		$out['open_estimated_value'] = $value;
	}
	return $out;
}

function chu_tool_stock( array $a, array $s ) {
	if ( ! chu_can_stock( $s ) ) {
		return array( 'error' => 'This person may not see stock.' );
	}
	$items = function_exists( 'ivc_load' ) ? ivc_load() : array();
	$rows  = array();
	$low   = array();
	foreach ( $items as $it ) {
		$row = array( 'item' => $it['name'], 'unit' => $it['unit'], 'on_hand' => round( (float) $it['qty'], 2 ), 'reorder_at' => (float) $it['reorder'], 'low' => (bool) $it['low'], 'used_per_day' => round( (float) $it['use'], 2 ) );
		if ( $s['money'] ) {
			$row['value'] = (int) $it['value'];
		}
		$rows[] = $row;
		if ( $it['low'] ) {
			$low[] = $it['name'];
		}
	}
	usort( $rows, fn( $x, $y ) => (int) $y['low'] <=> (int) $x['low'] );
	return array( 'items_tracked' => count( $rows ), 'running_low' => $low, 'items' => array_slice( $rows, 0, 50 ), 'note' => 'Quantities come from the last stock count plus purchases since.' );
}

function chu_tool_attendance( array $a, array $s ) {
	if ( ! chu_can_attendance( $s ) ) {
		return array( 'error' => 'This person may not see attendance.' );
	}
	global $wpdb;
	$day    = c1904_today();
	$people = function_exists( 'c1904_hr_people' ) ? c1904_hr_people() : array();
	$ids    = array_map( 'intval', wp_list_pluck( $people, 'id' ) );
	$unit   = array();
	foreach ( $people as $p ) {
		$unit[ (int) $p->id ] = (string) $p->unit;
	}
	$in_today = array();
	$late     = array();
	if ( $ids ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT person_id, kind, flags FROM ' . c1904_table( 'hr_attendance' ) . " WHERE status <> 'rejected' AND server_time >= %s AND server_time < %s", $day . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $day . ' +1 day' ) ) . ' 00:00:00' ) ); // phpcs:ignore
		foreach ( (array) $rows as $r ) {
			if ( 'in' === $r->kind ) {
				$in_today[ (int) $r->person_id ] = true;
				if ( false !== strpos( (string) $r->flags, 'late' ) ) {
					$late[ (int) $r->person_id ] = true;
				}
			}
		}
	}
	$now = array();
	foreach ( $ids as $id ) {
		if ( 'in' === c1904_hr_state( $id ) ) {
			$now[ $id ] = true;
		}
	}
	$by = array();
	foreach ( $ids as $id ) {
		$u = $unit[ $id ] ?? 'other';
		if ( ! isset( $by[ $u ] ) ) {
			$by[ $u ] = array( 'staff' => 0, 'clocked_in_today' => 0, 'in_now' => 0, 'late_today' => 0 );
		}
		$by[ $u ]['staff']++;
		$by[ $u ]['clocked_in_today'] += isset( $in_today[ $id ] ) ? 1 : 0;
		$by[ $u ]['in_now']           += isset( $now[ $id ] ) ? 1 : 0;
		$by[ $u ]['late_today']       += isset( $late[ $id ] ) ? 1 : 0;
	}
	return array( 'date' => $day, 'staff_on_clock_list' => count( $ids ), 'clocked_in_today' => count( $in_today ), 'in_now' => count( $now ), 'late_today' => count( $late ), 'not_clocked_in_yet' => count( $ids ) - count( $in_today ), 'by_unit' => $by, 'note' => 'Counts only. Individual staff names are not shared with me.' );
}

function chu_tool_deliveries( array $a, array $s ) {
	if ( ! $s['cafe'] ) {
		return array( 'error' => 'This person may not see cafe deliveries.' );
	}
	global $wpdb;
	list( $f, $t, $label ) = chu_range( $a['period'] ?? 'today', $a['from'] ?? '', $a['to'] ?? '' );
	$tb  = c1904_table( 'cafe_orders' );
	$sql = $wpdb->prepare( "SELECT source, gk_ref, gk_state, delivery_fee, gk_cost, amount, status FROM $tb WHERE status <> 'PENDING'" . c1904_test_not_sql() . " AND created_at >= %s AND created_at < %s", $f . ' 00:00:00', gmdate( 'Y-m-d', strtotime( $t . ' +1 day' ) ) . ' 00:00:00' ); // phpcs:ignore
	$rows = (array) $wpdb->get_results( $sql ); // phpcs:ignore
	$gk   = array( 'rides' => 0 );
	$st   = array();
	$chow = 0;
	$web  = 0;
	$cost = 0;
	$fees = 0;
	$chow_sales = 0;
	foreach ( $rows as $r ) {
		if ( 'OK' !== $r->status ) {
			continue;
		}
		if ( 'CHOWDECK' === $r->source ) {
			$chow++;
			$chow_sales += (int) $r->amount;
		}
		if ( 'ONLINE' === $r->source ) {
			$web++;
		}
		if ( '' !== (string) $r->gk_ref ) {
			$gk['rides']++;
			$k        = '' !== (string) $r->gk_state ? $r->gk_state : 'unknown';
			$st[ $k ] = ( $st[ $k ] ?? 0 ) + 1;
			$cost    += (int) $r->gk_cost;
			$fees    += (int) $r->delivery_fee;
		}
	}
	$out = array( 'period' => $label, 'from' => $f, 'to' => $t, 'own_delivery_rides' => $gk['rides'], 'rides_by_state' => $st, 'chowdeck_orders' => $chow, 'website_orders' => $web );
	if ( $s['money'] ) {
		$out['delivery_fees_charged'] = $fees;
		$out['rider_cost'] = $cost;
		$out['delivery_margin'] = $fees - $cost;
		$out['chowdeck_sales'] = $chow_sales;
	}
	return $out;
}

function chu_declarations( array $s ) {
	$p = array(
		'type'       => 'object',
		'properties' => array(
			'period' => array( 'type' => 'string', 'description' => 'today, yesterday, this_week, last_week, this_month, last_month, last_7_days or last_30_days. Weeks start on Monday.' ),
			'from'   => array( 'type' => 'string', 'description' => 'Optional start date YYYY-MM-DD, used with to instead of period.' ),
			'to'     => array( 'type' => 'string', 'description' => 'Optional end date YYYY-MM-DD.' ),
		),
	);
	$d = array();
	if ( $s['money'] ) {
		$d[] = array( 'name' => 'get_business_overview', 'description' => 'Whole business for a period: car wash and cafe sales, washer pay total, expenses, net profit or loss, how it was paid, and the same figures for the period just before.', 'parameters' => $p );
		$d[] = array( 'name' => 'get_expenses', 'description' => 'Money spent in a period, by type and by business.', 'parameters' => $p );
		$d[] = array( 'name' => 'get_concerns', 'description' => 'Automatic checks for things worth worrying about: losses, high expenses, weak sales.', 'parameters' => array( 'type' => 'object', 'properties' => new stdClass() ) );
	}
	if ( $s['carwash'] ) {
		$d[] = array( 'name' => 'get_carwash', 'description' => 'Car wash for a period: cars and sales, ranking of washers by sales (first names), services, vehicle types, payment methods, busiest hours, best day, voids, and the period before.', 'parameters' => $p );
	}
	if ( $s['cafe'] ) {
		$d[] = array( 'name' => 'get_kitchen', 'description' => 'The kitchen: how many orders came through, what stage orders are at, what items were prepared and how many, pastry batches the chef recorded as baked, pastries sold, and how many kitchen staff clocked in today.', 'parameters' => $p );
		$d[] = array( 'name' => 'get_cafe', 'description' => 'Cafe for a period: orders and sales, best and slowest sellers, categories (pastries vs drinks and so on), menu items that did not sell, busiest hours, order sources such as counter, website or Chowdeck, sold-out items, and the period before.', 'parameters' => $p );
	}
	$none = array( 'type' => 'object', 'properties' => new stdClass() );
	if ( $s['carwash'] ) {
		$d[] = array( 'name' => 'get_bookings', 'description' => 'Car wash bookings customers made online for today and the next 7 days: counts per day, time of day and vehicle type. No customer details.', 'parameters' => $none );
	}
	if ( chu_can_requisitions( $s ) ) {
		$d[] = array( 'name' => 'get_requisitions', 'description' => 'Purchase requisitions: how many at each stage, which are open and waiting, what they are for, and the estimated value where the person may see money.', 'parameters' => $none );
	}
	if ( chu_can_stock( $s ) ) {
		$d[] = array( 'name' => 'get_stock', 'description' => 'Stock on hand for ingredients and supplies: quantity, reorder level, items running low and daily use.', 'parameters' => $none );
	}
	if ( chu_can_attendance( $s ) ) {
		$d[] = array( 'name' => 'get_attendance', 'description' => 'Staff attendance today as counts: on the clock list, clocked in today, in now, late, not yet in, by car wash or cafe. No names.', 'parameters' => $none );
	}
	if ( $s['cafe'] ) {
		$d[] = array( 'name' => 'get_deliveries', 'description' => 'Cafe deliveries for a period: own delivery rides and their state, Chowdeck orders, website orders, and delivery fees against rider cost where money is allowed.', 'parameters' => $p );
	}
	return $d;
}

function chu_run_tool( $name, array $args, array $s ) {
	switch ( $name ) {
		case 'get_business_overview':
			return chu_tool_overview( $args, $s );
		case 'get_expenses':
			return chu_tool_expenses( $args, $s );
		case 'get_concerns':
			return chu_tool_concerns( $args, $s );
		case 'get_carwash':
			return chu_tool_carwash( $args, $s );
		case 'get_cafe':
			return chu_tool_cafe( $args, $s );
		case 'get_kitchen':
			return chu_tool_kitchen( $args, $s );
		case 'get_bookings':
			return chu_tool_bookings( $args, $s );
		case 'get_requisitions':
			return chu_tool_requisitions( $args, $s );
		case 'get_stock':
			return chu_tool_stock( $args, $s );
		case 'get_attendance':
			return chu_tool_attendance( $args, $s );
		case 'get_deliveries':
			return chu_tool_deliveries( $args, $s );
	}
	return array( 'error' => 'No such tool.' );
}

/* ---------- Gemini ---------- */

function chu_gemini( $model, array $body, $timeout = 30 ) {
	$res = wp_remote_post(
		'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent',
		array(
			'timeout' => $timeout,
			'headers' => array( 'Content-Type' => 'application/json', 'x-goog-api-key' => chu_key() ),
			'body'    => wp_json_encode( $body ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return array( 'error' => $res->get_error_message() );
	}
	$j = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return array( 'error' => (string) ( $j['error']['message'] ?? 'Gemini answered with an error.' ), 'code' => (int) wp_remote_retrieve_response_code( $res ), 'status' => (string) ( $j['error']['status'] ?? '' ) );
	}
	return is_array( $j ) ? $j : array( 'error' => 'Unreadable answer from Gemini.' );
}

function chu_system_prompt( array $s, $first ) {
	$today = wp_date( 'l j F Y, g:i a' );
	$p     = "You are Chuchu, the friendly, sharp assistant inside the 1904 Solutions app. 1904 runs a car wash and a cafe in Ifako-Ijaiye, Lagos. You are talking with " . ( $first ? $first : 'a colleague' ) . ". It is $today (Lagos time).\n\n"
		. "Questions often arrive by voice, so words can be misheard (for example 'washer' as 'Walker' or 'Wash her', your own name as 'Churchill'). Work out what they most likely meant instead of repeating the odd word.\n\n"
		. "HOW YOU SPEAK: like a thoughtful colleague on a call, never like a report. Warm, natural, plain English. Usually one to three short sentences, lead with the answer, then offer more with something natural like 'Want me to go into the washers?' Do not list every figure. Pick what matters and say why. Never use markdown, bullet points, tables, emoji or the naira symbol. Write words people can say out loud.\n\n"
		. "MONEY: when you SPEAK an amount, round it and say 'about', like 'about seven thousand four hundred naira' or 'roughly two and a half million naira'. If the person asks for the exact figure, give it exactly (for example '7,365 naira'). Never read long strings of digits.\n\n"
		. "FACTS: you know nothing about the business except what the tools return. Call the tools for any figure, ranking, comparison or trend, and call more than one if needed (for example this week against last week). Never invent or guess numbers. If the tools cannot answer, say so plainly and say what you can do instead. Answer exactly what was asked: if they ask about the car wash only, talk about the car wash only. If they ask who is doing well, name the washers and compare them. Notice and mention anything unusual or worrying, and give an honest verdict such as profit or loss. Washers are called by their first names; do not worry about pronouncing them perfectly.\n\n"
		. "THE QUESTION: answer ONLY the latest question. Earlier messages are background; never repeat or reuse an earlier answer unless asked to, and if the topic changed, call the tools again for the new topic. If the person asks about an area none of your tools covers (for example payroll, individual salaries, customer details or anything you have no tool for), say plainly that you cannot see that yet and offer what you can show, and never answer with figures from a different topic.\n\n"
		. "ACCESS: you can only use the tools you were given. If asked about something outside them, say that is not something they have access to here, in a kind way, and do not hint at the figures.\n\n"
		. "If the person asks to open, show or go to a screen, OR they agree after you offered to open one (for example 'yes', 'go ahead', 'open it'), you MUST end your reply with [[go:NAME]] using one of: " . implode( ', ', array_keys( chu_screens( $s ) ) ) . '.';
	return $p;
}

function chu_ask_gemini( $question, array $s, $history, $first ) {
	if ( '' === chu_key() ) {
		return null;
	}
	$decl     = chu_declarations( $s );
	$contents = array();
	foreach ( array_slice( (array) $history, -6 ) as $h ) {
		if ( is_array( $h ) && in_array( $h['r'] ?? '', array( 'u', 'c' ), true ) ) {
			$contents[] = array( 'role' => 'u' === $h['r'] ? 'user' : 'model', 'parts' => array( array( 'text' => mb_substr( sanitize_text_field( (string) ( $h['t'] ?? '' ) ), 0, 500 ) ) ) );
		}
	}
	$contents[] = array( 'role' => 'user', 'parts' => array( array( 'text' => $question ) ) );
	$body       = array(
		'systemInstruction' => array( 'parts' => array( array( 'text' => chu_system_prompt( $s, $first ) ) ) ),
		'generationConfig'  => array( 'temperature' => 0.6, 'maxOutputTokens' => 1500 ),
	);
	if ( $decl ) {
		$body['tools'] = array( array( 'functionDeclarations' => $decl ) );
	}
	for ( $i = 0; $i < 5; $i++ ) {
		$body['contents'] = $contents;
		$j                = chu_gemini( chu_model(), $body );
		if ( isset( $j['error'] ) ) {
			return array( 'error' => $j );
		}
		$parts = $j['candidates'][0]['content']['parts'] ?? array();
		$calls = array_values( array_filter( $parts, fn( $x ) => isset( $x['functionCall'] ) ) );
		if ( ! $calls ) {
			$txt = '';
			foreach ( $parts as $x ) {
				if ( isset( $x['text'] ) && empty( $x['thought'] ) ) {
					$txt .= $x['text'];
				}
			}
			return array( 'text' => trim( $txt ) );
		}
		$contents[] = array( 'role' => 'model', 'parts' => $parts );
		$resp       = array();
		foreach ( $calls as $c ) {
			$fc     = $c['functionCall'];
			$name   = (string) ( $fc['name'] ?? '' );
			$allowed = array_column( $decl, 'name' );
			$out    = in_array( $name, $allowed, true ) ? chu_run_tool( $name, (array) ( $fc['args'] ?? array() ), $s ) : array( 'error' => 'That tool is not available to this person.' );
			$resp[] = array( 'functionResponse' => array( 'name' => $name, 'response' => array( 'result' => $out ) ) );
		}
		$contents[] = array( 'role' => 'user', 'parts' => $resp );
	}
	return array( 'text' => 'That needed more digging than I could do in one go. Could you ask it a bit more simply?' );
}

/** Simple answer without Gemini, so Chuchu is never silent. */
function chu_plain( array $s, $q ) {
	$say = fn( $n ) => 'about ' . number_format( (int) round( $n, -2 ) ) . ' naira';
	if ( $s['money'] ) {
		$o = chu_tool_overview( array( 'period' => 'today' ), $s );
		$m = chu_tool_overview( array( 'period' => 'this_month' ), $s );
		$f = $o['figures'];
		$g = $m['figures'];
		return 'I am running without my thinking brain at the moment, so here is the quick version. Today we have sold ' . $say( $f['total_sales'] ) . '. This month is ' . $say( $g['total_sales'] ) . ' in sales, and ' . ( $g['net_profit_or_loss'] >= 0 ? 'a profit of ' : 'a loss of ' ) . $say( abs( $g['net_profit_or_loss'] ) ) . '.';
	}
	return 'I cannot think properly right now, but you can use the menu to find what you need.';
}

function chu_wav( $pcm ) {
	$len = strlen( $pcm );
	return 'RIFF' . pack( 'V', 36 + $len ) . 'WAVEfmt ' . pack( 'VvvVVvv', 16, 1, 1, 24000, 48000, 2, 16 ) . 'data' . pack( 'V', $len ) . $pcm;
}

/* ---------- Routes ---------- */

add_action(
	'rest_api_init',
	function () {
		$perm = fn() => chu_on() && '' !== chu_tier();
		register_rest_route( 'c1904/v1', '/chuchu/ask', array( 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => 'chu_rest_ask' ) );
		register_rest_route( 'c1904/v1', '/chuchu/speak', array( 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => 'chu_rest_speak' ) );
		register_rest_route( 'c1904/v1', '/chuchu/voice', array( 'methods' => 'POST', 'permission_callback' => $perm, 'callback' => 'chu_rest_voice' ) );
	}
);

function chu_first_name() {
	$u     = wp_get_current_user();
	$first = function_exists( 'cx1904_given_name' ) ? cx1904_given_name( $u->display_name ) : '';
	return $first ? $first : $u->display_name;
}

function chu_rest_ask( WP_REST_Request $r ) {
	$s = chu_scope();
	$q = mb_substr( trim( sanitize_text_field( (string) $r['q'] ) ), 0, 400 );
	if ( '' === $q ) {
		return array( 'say' => 'Sorry, I did not catch that. Say it again?', 'go' => '' );
	}
	$uid = get_current_user_id();
	$n   = (int) get_transient( 'chu_rate_' . $uid );
	if ( $n >= 40 ) {
		return array( 'say' => 'I need a short breather. Ask me again in a few minutes.', 'go' => '' );
	}
	set_transient( 'chu_rate_' . $uid, $n + 1, 5 * MINUTE_IN_SECONDS );
	$a    = chu_ask_gemini( $q, $s, $r['h'], chu_first_name() );
	$note = '';
	if ( ! $a || isset( $a['error'] ) ) {
		$note = $a['error']['status'] ?? ( '' === chu_key() ? 'NO_KEY' : 'ERROR' );
		$say  = chu_plain( $s, $q );
	} else {
		$say = $a['text'];
	}
	$go = '';
	if ( preg_match( '/\[\[go:([a-z]+)\]\]/i', $say, $m ) ) {
		$say    = trim( str_replace( $m[0], '', $say ) );
		$screens = chu_screens( $s );
		if ( isset( $screens[ strtolower( $m[1] ) ] ) ) {
			$sc = $screens[ strtolower( $m[1] ) ];
			$go = c1904_staff_link( $sc[1], $sc[2] );
		}
	}
	$say = trim( preg_replace( '/[*_#`]+/', '', wp_strip_all_tags( $say ) ) );
	return array( 'say' => $say, 'go' => $go, 'note' => $note );
}

/** Turns text into speech with Gemini's own voice. Returns a WAV as base64, or an error so the browser voice can step in. */
function chu_tts_models() {
	// Fastest first. Each has its own free-tier allowance, so when one is used up the next takes over (same voice name, so it still sounds like Chuchu).
	return array( 'gemini-3.8-flash-lite-tts', 'gemini-3.1-flash-tts-preview', 'gemini-2.5-flash-preview-tts' );
}

function chu_rest_speak( WP_REST_Request $r ) {
	$text = mb_substr( trim( sanitize_text_field( (string) $r['text'] ) ), 0, 700 );
	if ( '' === $text || '' === chu_key() ) {
		return new WP_REST_Response( array( 'error' => 'nospeech' ), 200 );
	}
	$voice = chu_voice();
	$pv    = sanitize_text_field( (string) $r['voice'] );
	if ( '' !== $pv && isset( chu_voices()[ $pv ] ) ) {
		$voice = $pv; // lets the settings page play a sample of a voice
	}
	// Short fixed phrases (like "One moment.") are saved once per voice so they play instantly and cost nothing.
	$cache = '';
	if ( mb_strlen( $text ) <= 60 ) {
		$u     = wp_upload_dir();
		$dir   = trailingslashit( $u['basedir'] ) . 'chuchu-cache/';
		$cache = $dir . md5( 'v2|' . $voice . '|' . $text ) . '.wav';
		if ( is_readable( $cache ) ) {
			return array( 'wav' => base64_encode( (string) file_get_contents( $cache ) ) );
		}
	}
	// Only the words to speak: any instruction put in front gets read aloud by the voice, so the voice itself carries the tone.
	$prompt = $text;
	$last   = '';
	foreach ( chu_tts_models() as $m ) {
		if ( get_transient( 'chu_dead_' . md5( $m ) ) ) {
			continue;
		}
		$j = chu_gemini(
			$m,
			array(
				'contents'         => array( array( 'parts' => array( array( 'text' => $prompt ) ) ) ),
				'generationConfig' => array(
					'responseModalities' => array( 'AUDIO' ),
					'speechConfig'       => array( 'voiceConfig' => array( 'prebuiltVoiceConfig' => array( 'voiceName' => $voice ) ) ),
				),
			),
			25
		);
		if ( isset( $j['error'] ) ) {
			$last = (string) $j['error'];
			if ( 429 === (int) ( $j['code'] ?? 0 ) ) {
				// Used up: skip this model for a while (a day limit says "retry in 20h", a minute limit is short).
				set_transient( 'chu_dead_' . md5( $m ), 1, preg_match( '/\d+h/', $last ) ? 3 * HOUR_IN_SECONDS : 90 );
			}
			continue;
		}
		$b64 = $j['candidates'][0]['content']['parts'][0]['inlineData']['data'] ?? '';
		$pcm = '' === $b64 ? false : base64_decode( $b64, true );
		if ( false === $pcm || strlen( $pcm ) < 200 ) {
			continue;
		}
		$wav = 'RIFF' === substr( $pcm, 0, 4 ) ? $pcm : chu_wav( $pcm );
		if ( '' !== $cache ) {
			wp_mkdir_p( dirname( $cache ) );
			file_put_contents( $cache, $wav ); // phpcs:ignore
		}
		return array( 'wav' => base64_encode( $wav ), 'model' => $m );
	}
	return new WP_REST_Response( array( 'error' => 'tts', 'detail' => $last ? 'limit' : '' ), 200 );
}

function chu_rest_voice( WP_REST_Request $r ) {
	$v = sanitize_text_field( (string) $r['voice'] );
	if ( isset( chu_voices()[ $v ] ) ) {
		update_user_meta( get_current_user_id(), 'chu_voice', $v );
	}
	return array( 'voice' => chu_voice() );
}

/* ---------- The bar on every staff page ---------- */

/** Suggestions shown in an empty chat, matched to what the person may ask about. */
function chu_chips() {
	$s = chu_scope();
	if ( $s['money'] ) {
		return array( 'How are we doing today?', 'Are we making a profit this month?', 'Which washer is leading this week?', 'What is selling best in the cafe?' );
	}
	$c = array();
	if ( $s['carwash'] ) {
		$c[] = 'How is the car wash doing today?';
		$c[] = 'Which washer is leading this week?';
	}
	if ( $s['cafe'] ) {
		$c[] = 'What is selling best today?';
		$c[] = 'Are we selling more pastries or drinks?';
	}
	return $c ? $c : array( 'Where do I find Settings?' );
}

function chu_greeting() {
	$title = current_user_can( 'c1904_ceo' ) ? trim( (string) get_site_option( 'chu_ceo_title', 'Mr.' ) ) : '';
	$who   = trim( $title . ' ' . chu_first_name() );
	$s     = chu_scope();
	$tail  = $s['money'] ? ' Ask me how the businesses are doing.' : ( ( $s['carwash'] || $s['cafe'] ) ? ' Ask me how your side is doing.' : '' );
	return 'Hi ' . $who . ', I am Chuchu. How can I help you today?' . $tail;
}

add_action(
	'wp_footer',
	function () {
		if ( ! chu_on() || '' === chu_tier() || ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || is_admin() ) {
			return;
		}
		$ver    = fn( $f ) => C1904_URL . 'assets/' . $f . '?ver=' . C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/' . $f ); // phpcs:ignore
		$voices = array();
		foreach ( chu_voices() as $k => $v ) {
			$voices[] = array( $k, $v[1] );
		}
		$cfg = array(
			'ask'      => esc_url_raw( rest_url( 'c1904/v1/chuchu/ask' ) ),
			'speak'    => esc_url_raw( rest_url( 'c1904/v1/chuchu/speak' ) ),
			'voiceUrl' => esc_url_raw( rest_url( 'c1904/v1/chuchu/voice' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'greeting' => chu_greeting(),
			'tier'     => chu_tier(),
			'voice'    => chu_voice(),
			'voices'   => $voices,
			'chips'    => chu_chips(),
		);
		echo '<link rel="stylesheet" href="' . esc_url( $ver( 'chuchu.css' ) ) . '">'; // phpcs:ignore
		echo '<script>window.C1904CHU=' . wp_json_encode( $cfg ) . ';</script>';
		echo '<script src="' . esc_url( $ver( 'chuchu.js' ) ) . '" defer></script>' . "\n"; // phpcs:ignore
	},
	98
);

/* ---------- Settings screen (super admin) ---------- */

/** Keys from Google are letters, digits, dashes, underscores and sometimes dots. Anything sensible is accepted. */
function chu_key_ok( $k ) {
	return (bool) preg_match( '/^[A-Za-z0-9._\-]{20,300}$/', $k );
}

add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['chu_act'] ) || ! current_user_can( 'manage_network_options' ) ) { // phpcs:ignore
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_chu'] ?? '' ) ), 'chu_save' ) ) {
			c1904_redirect_with( chu_link(), 'That page expired. Try again.', true );
		}
		$act = sanitize_key( $_POST['chu_act'] );
		if ( 'save' === $act ) {
			update_site_option( 'chu_on', ! empty( $_POST['chu_on'] ) ? 1 : 0 );
			$t = trim( sanitize_text_field( wp_unslash( $_POST['chu_title'] ?? '' ) ) );
			update_site_option( 'chu_ceo_title', mb_substr( $t, 0, 12 ) );
			$v = sanitize_text_field( wp_unslash( $_POST['chu_voice'] ?? '' ) );
			if ( isset( chu_voices()[ $v ] ) ) {
				update_site_option( 'chu_voice', $v );
			}
			$k = trim( (string) wp_unslash( $_POST['chu_key'] ?? '' ) ); // phpcs:ignore
			if ( '' !== $k ) {
				if ( ! chu_key_ok( $k ) ) {
					c1904_redirect_with( chu_link(), 'That does not look like a Gemini key (letters, numbers, dashes, underscores or dots, at least 20 characters). Nothing was changed.', true );
				}
				update_site_option( 'chu_key', $k );
				c1904_redirect_with( chu_link(), 'Saved, key included. Press Test connection to check it.' );
			}
			c1904_redirect_with( chu_link(), 'Saved.' );
		}
		if ( 'remove' === $act ) {
			delete_site_option( 'chu_key' );
			c1904_redirect_with( chu_link(), 'The key was removed.' );
		}
		if ( 'test' === $act ) {
			if ( '' === chu_key() ) {
				c1904_redirect_with( chu_link(), 'No key is saved yet.', true );
			}
			$j = chu_gemini( chu_model(), array( 'contents' => array( array( 'role' => 'user', 'parts' => array( array( 'text' => 'Reply with the single word OK.' ) ) ) ), 'generationConfig' => array( 'maxOutputTokens' => 50 ) ), 20 );
			if ( isset( $j['error'] ) ) {
				c1904_redirect_with( chu_link(), 'Gemini said no: ' . mb_substr( (string) $j['error'], 0, 160 ), true );
			}
			$v = chu_gemini( chu_tts_model(), array( 'contents' => array( array( 'parts' => array( array( 'text' => 'Say: hello' ) ) ) ), 'generationConfig' => array( 'responseModalities' => array( 'AUDIO' ), 'speechConfig' => array( 'voiceConfig' => array( 'prebuiltVoiceConfig' => array( 'voiceName' => 'Sulafat' ) ) ) ) ), 30 );
			$voice_ok = ! isset( $v['error'] ) && ! empty( $v['candidates'][0]['content']['parts'][0]['inlineData']['data'] );
			c1904_redirect_with( chu_link(), 'Connected. Gemini thinking works' . ( $voice_ok ? ' and its voice works too.' : ', but its voice did not answer, so the browser voice will be used.' ) );
		}
	},
	12
);

function chu_screen() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		echo c1904_empty( 'receipt', 'Super admin only', 'Only the super admin can change this.', '' ); // phpcs:ignore
		return;
	}
	$has  = '' !== chu_key();
	$on   = chu_on();
	$pill = fn( $ok, $yes, $no ) => '<em class="sh-chip' . ( $ok ? ' is-on' : '' ) . '">' . esc_html( $ok ? $yes : $no ) . '</em>';
	echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/chuchu-settings.css?v=' . C1904_VERSION ) . '">'; // phpcs:ignore
	echo '<section class="chs-hero"><div class="chs-orb" aria-hidden="true"></div><div><h2>Chuchu</h2><p>Your voice and text assistant. Ask it how the businesses are doing, in plain words.</p></div></section>';
	echo '<div class="chs-status">';
	echo '<div class="chs-s"><span>Assistant</span>' . $pill( $on, 'On', 'Off' ) . '</div>'; // phpcs:ignore
	echo '<div class="chs-s"><span>Gemini key</span>' . $pill( $has, 'Saved', 'Not set' ) . '</div>'; // phpcs:ignore
	echo '</div>';
	echo '<form method="post" class="chs-card" data-busy><input type="hidden" name="_chu" value="' . esc_attr( wp_create_nonce( 'chu_save' ) ) . '">';
	echo '<h3>Switch on</h3><label class="chs-row"><input type="checkbox" name="chu_on" value="1"' . checked( $on, true, false ) . '><span><b>Show Chuchu in the staff app</b><small>Appears at the top for the people listed below.</small></span></label>';
	echo '<h3>Gemini key</h3><label class="chs-field"><span>' . ( $has ? 'A key is saved and hidden. Paste a new one only to replace it.' : 'Paste the key from Google AI Studio.' ) . '</span><input class="ui-in" type="password" name="chu_key" autocomplete="off" placeholder="' . ( $has ? 'Leave empty to keep the saved key' : 'Paste the key here' ) . '"></label>';
	echo '<h3>Voice</h3><label class="chs-field"><span>Chuchu\'s voice, the same for everyone. Press Hear it to listen before you save.</span><select class="ui-in" id="chu-vsel" name="chu_voice">';
	foreach ( chu_voices() as $k => $v ) {
		echo '<option value="' . esc_attr( $k ) . '"' . selected( (string) get_site_option( 'chu_voice', 'Sulafat' ), $k, false ) . '>' . esc_html( $v[0] . ' (' . $v[1] . ')' ) . '</option>';
	}
	echo '</select></label>';
	echo '<div class="chs-actions"><button class="ui-btn ui-btn--ghost" type="button" id="chu-hear">Hear it</button><span class="ui-fine" id="chu-hear-s"></span></div>';
	echo '<script>(function(){var b=document.getElementById("chu-hear"),s=document.getElementById("chu-vsel"),m=document.getElementById("chu-hear-s");if(!b)return;b.addEventListener("click",function(){m.textContent="One moment...";fetch(' . wp_json_encode( esc_url_raw( rest_url( 'c1904/v1/chuchu/speak' ) ) ) . ',{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-WP-Nonce":' . wp_json_encode( wp_create_nonce( 'wp_rest' ) ) . '},body:JSON.stringify({text:"Hello, this is how I sound. How can I help you today?",voice:s.value})}).then(function(r){return r.json()}).then(function(d){if(d&&d.wav){m.textContent="";new Audio("data:audio/wav;base64,"+d.wav).play()}else{m.textContent="The voice is resting for now (free limit). Try again later."}}).catch(function(){m.textContent="Could not play it."})})})();</script>';
	echo '<h3>Greeting</h3><label class="chs-field"><span>Title used when the CEO is greeted</span><input class="ui-in" type="text" name="chu_title" maxlength="12" value="' . esc_attr( (string) get_site_option( 'chu_ceo_title', 'Mr.' ) ) . '"></label>';
	echo '<div class="chs-actions"><button class="ui-btn" type="submit" name="chu_act" value="save">Save</button>';
	if ( $has ) {
		echo '<button class="ui-btn ui-btn--ghost" type="submit" name="chu_act" value="test">Test connection</button><button class="ui-btn ui-btn--ghost" type="submit" name="chu_act" value="remove">Remove key</button>';
	}
	echo '</div></form>';
	echo '<section class="chs-card"><h3>Who can ask what</h3><ul class="chs-list">';
	echo '<li><b>Super admin, CEO, accountant, CFO</b><small>Everything: sales, expenses, profit, car wash, washers, cafe, concerns.</small></li>';
	echo '<li><b>Managers</b><small>Only the side they work on (car wash and washers, or cafe items and orders). No profit or expenses.</small></li>';
	echo '<li><b>Everyone else</b><small>Help finding their way around. No figures at all.</small></li></ul>';
	echo '<p class="ui-fine">The server decides this. Chuchu is never even given figures a person may not see. Washer first names and totals go to Google; customer names, phone numbers, plates and individual pay never do.</p></section>';
	echo '<p class="ui-fine"><a href="' . esc_url( c1904_hub_url() ) . '">Back to Settings</a></p>';
}

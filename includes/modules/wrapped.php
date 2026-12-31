<?php
/**
 * 1904 Wrapped: the year in review for staff, as a full-screen story (car wash, cafe, kitchen, clock app).
 * Address: 1904solutions.com/wrapped/<key>. The key is site option c1904_wrapped_key; without it the page does not
 * exist (normal 404). Washers and clock workers have no logins, so the link itself is the ticket. Delete the option to
 * close the page. Prefix wr_. Reads only; owns that one option and the transient c1904_wrapped2 (10 minutes).
 * Pictures and sound: assets/wrapped/. A dish shows its own menu photo or its name, never another dish. Notes: docs/wrapped/.
 *
 * What counts: washes and cafe orders with status OK. Washes logged by super admins are the tests from before opening and are
 * left out. Punctuality leaves Sundays out (work starts later) and needs WR_MIN_DAYS days, so one good morning cannot win.
 */
defined( 'ABSPATH' ) || exit;

const WR_YEAR     = 2026;
const WR_MIN_DAYS = 5;

/** Clock app person => staff login, because the two lists are separate. Ids only. */
const WR_LINKS = array( 4 => 14, 6 => 16, 7 => 28, 8 => 22, 9 => 21, 10 => 9, 12 => 30, 13 => 26, 14 => 24, 15 => 27, 16 => 23, 17 => 25, 19 => 18, 20 => 33, 21 => 34 );

/** A first name people actually use: the part of the login name that sits inside the clock app name, else the first name. */
function wr_short( $full, $login = '' ) {
	$clean = function ( $s ) {
		return preg_replace( '/^oluwa(?=[a-z]{3,})/', '', strtolower( trim( $s ) ) );
	};
	$first = $clean( strtok( trim( $full ), ' ' ) );
	foreach ( preg_split( '/\s+/', trim( $login ) ) as $t ) {
		$t = $clean( $t );
		if ( strlen( $t ) > 2 && false !== strpos( $first, $t ) ) {
			$first = $t;
			break;
		}
	}
	return ucfirst( $first );
}

function wr_top( $map, $n = 5 ) {
	arsort( $map );
	$out = array();
	foreach ( array_slice( $map, 0, $n, true ) as $k => $v ) {
		$out[] = array( (string) $k, (int) $v );
	}
	return $out;
}

/** Best entry of [ day => number ]: [ day, number ]. */
function wr_best( $map ) {
	$t = wr_top( $map, 1 );
	return $t ? $t[0] : array( '', 0 );
}

function wr_wash_data( $from, $to ) {
	global $wpdb;
	$admins = array();
	foreach ( get_super_admins() as $login ) {
		$u = get_user_by( 'login', $login );
		if ( $u ) {
			$admins[] = (int) $u->ID;
		}
	}
	$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT make,model,color,plate,amount,recorded_by,washer_id,washer_name,created_at FROM ' . c1904_table( 'washes' ) . " WHERE status = 'OK' AND created_at >= %s AND created_at < %s ORDER BY id", $from, $to ) ); // phpcs:ignore
	$model = array();
	$make  = array();
	$color = array();
	$tone  = array();
	$hour  = array_fill( 0, 24, 0 );
	$day   = array();
	$cash  = array();
	$plate = array();
	$who   = array();
	$log   = array();
	$total = 0;
	foreach ( $rows as $r ) {
		if ( in_array( (int) $r->recorded_by, $admins, true ) ) {
			continue;
		}
		++$total;
		$d = substr( $r->created_at, 0, 10 );
		$m = trim( $r->make . ' ' . $r->model );
		if ( $r->model && 'none' !== strtolower( $r->make ) && 'rug' !== strtolower( $r->make ) ) {
			$model[ $m ]      = ( $model[ $m ] ?? 0 ) + 1;
			$make[ $r->make ] = ( $make[ $r->make ] ?? 0 ) + 1;
			if ( $r->color ) {
				$tone[ $m ][ $r->color ] = ( $tone[ $m ][ $r->color ] ?? 0 ) + 1;
			}
		} else {
			$m = '';
		}
		$color[ $r->color ] = ( $color[ $r->color ] ?? 0 ) + 1;
		++$hour[ (int) substr( $r->created_at, 11, 2 ) ];
		$day[ $d ]  = ( $day[ $d ] ?? 0 ) + 1;
		$cash[ $d ] = ( $cash[ $d ] ?? 0 ) + (int) $r->amount;
		$p          = preg_replace( '/[^A-Z0-9]/', '', strtoupper( $r->plate ) );
		if ( $m && preg_match( '/\d{2}/', $p ) ) {
			$plate[ $p ][] = array( $m, $r->color );
		}
		$log[ (int) $r->recorded_by ] = ( $log[ (int) $r->recorded_by ] ?? 0 ) + 1;
		$w                            = (int) $r->washer_id;
		if ( $w ) {
			$who[ $w ]['name']      = $r->washer_name;
			$who[ $w ]['n']         = ( $who[ $w ]['n'] ?? 0 ) + 1;
			$who[ $w ]['day'][ $d ] = ( $who[ $w ]['day'][ $d ] ?? 0 ) + 1;
			if ( $m ) {
				$who[ $w ]['car'][ $m ] = ( $who[ $w ]['car'][ $m ] ?? 0 ) + 1;
			}
		}
	}
	uasort( $plate, fn( $a, $b ) => count( $b ) <=> count( $a ) );
	$reg = $plate ? reset( $plate ) : array();
	$car = array();
	foreach ( $reg as $v ) { // The same plate can be typed with a different model once; the usual one wins.
		$k         = $v[1] . '|' . $v[0];
		$car[ $k ] = ( $car[ $k ] ?? 0 ) + 1;
	}
	$usual = $car ? explode( '|', wr_best( $car )[0] ) : array( '', '' );
	uasort( $who, fn( $a, $b ) => $b['n'] <=> $a['n'] );
	$washers = array();
	foreach ( $who as $id => $w ) {
		$washers[] = array( 'id' => $id, 'name' => $w['name'], 'n' => $w['n'], 'days' => count( $w['day'] ), 'best' => wr_best( $w['day'] ), 'car' => wr_best( $w['car'] ?? array() ) );
	}
	$bc    = wr_best( $day );
	$bm    = wr_best( $cash );
	$paint = array(); // The colour seen most on each top model, so its picture can match the records.
	foreach ( wr_top( $model ) as $t ) {
		$paint[ $t[0] ] = wr_best( $tone[ $t[0] ] ?? array() );
	}
	ksort( $day );
	return array(
		'total'   => $total,
		'models'  => wr_top( $model ),
		'make'    => wr_best( $make ),
		'paint'   => $paint,
		'colors'  => wr_top( $color, 12 ),
		'regular' => array( 'color' => $usual[0], 'car' => $usual[1], 'n' => count( $reg ) ),
		'hours'   => $hour,
		'days'    => $day,
		'washers' => $washers,
		'cars'    => $bc,
		'money'   => array( $bm[0], $bm[1], $day[ $bm[0] ] ?? 0 ),
		'log'     => $log,
	);
}

/** Staff-site options by prefix, unserialised: [ rest of the name => value ]. */
function wr_opts( $blog, $prefix ) {
	global $wpdb;
	$t   = $wpdb->get_blog_prefix( $blog ) . 'options';
	$out = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT option_name n, option_value v FROM $t WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ) as $r ) { // phpcs:ignore
		$v = maybe_unserialize( $r->v );
		if ( is_array( $v ) ) {
			$out[ substr( $r->n, strlen( $prefix ) ) ] = $v;
		}
	}
	return $out;
}

function wr_cafe_data( $from, $to, $blog ) {
	global $wpdb;
	$cat  = array();
	$pics = array();
	$ids  = array();
	foreach ( c1904_cafe_items( false ) as $it ) {
		$cat[ (int) $it->id ]  = (int) $it->category_id;
		$pics[ (int) $it->id ] = (string) ( $it->photo_url ?? '' );
	}
	$bar    = function_exists( 'kb19_items' ) ? kb19_items( true ) : array();
	$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT id,items,amount,cashier_id,created_at FROM ' . c1904_table( 'cafe_orders' ) . " WHERE status = 'OK' AND source <> 'MEMBER' AND created_at >= %s AND created_at < %s ORDER BY id", $from, $to ) ); // phpcs:ignore
	$served = wr_opts( $blog, 'cafe1904_waiter_order_' );
	$sum    = array( 'all' => array(), 'drink' => array(), 'coffee' => array(), 'dish' => array(), 'pastry' => array(), 'side' => array() );
	$n      = array( 'bar' => 0, 'plates' => 0, 'water' => 0, 'items' => 0 );
	$hour   = array_fill( 0, 24, 0 );
	$day    = array();
	$cash   = array();
	$till   = array();
	$wait   = array();
	foreach ( $rows as $r ) {
		$d = substr( $r->created_at, 0, 10 );
		++$hour[ (int) substr( $r->created_at, 11, 2 ) ];
		$day[ $d ]                    = ( $day[ $d ] ?? 0 ) + 1;
		$cash[ $d ]                   = ( $cash[ $d ] ?? 0 ) + (int) $r->amount;
		$till[ (int) $r->cashier_id ] = ( $till[ (int) $r->cashier_id ] ?? 0 ) + 1;
		$count                        = 0;
		foreach ( (array) json_decode( (string) $r->items, true ) as $l ) {
			$id = (int) ( $l['id'] ?? 0 );
			$q  = (int) ( $l['qty'] ?? 0 );
			if ( ! $id || $q < 1 ) {
				continue; // The takeout pack fee is not something anyone ordered.
			}
			$name   = (string) $l['name'];
			$count += $q;
			$ids[ $name ] = $id;
			if ( false !== stripos( $name, 'bottled water' ) ) {
				$n['water'] += $q;
				continue;
			}
			$c    = $cat[ $id ] ?? 0;
			$into = array( 'all' );
			if ( in_array( $c, array( 1, 2, 11, 12 ), true ) ) {
				$into[] = 'drink';
				if ( isset( $bar[ $id ] ) ) {
					$n['bar'] += $q;
				}
				if ( preg_match( '/espresso|americano|cappuccino|latte|mocha/i', $name ) ) {
					$into[] = 'coffee';
				}
			} elseif ( 9 === $c ) {
				$into[] = 'pastry';
			} else {
				$n['plates'] += $q;
				$into[]       = 10 === $c ? 'side' : 'dish';
			}
			foreach ( $into as $k ) {
				$sum[ $k ][ $name ] = ( $sum[ $k ][ $name ] ?? 0 ) + $q;
			}
		}
		$n['items'] += $count;
		$w           = $served[ (string) $r->id ] ?? null;
		if ( $w ) {
			$k                       = (string) $w['id'];
			$wait[ $k ]['name']      = (string) $w['name'];
			$wait[ $k ]['n']         = ( $wait[ $k ]['n'] ?? 0 ) + 1;
			$wait[ $k ]['items']     = ( $wait[ $k ]['items'] ?? 0 ) + $count;
			$wait[ $k ]['day'][ $d ] = ( $wait[ $k ]['day'][ $d ] ?? 0 ) + 1;
		}
	}
	uasort( $wait, fn( $a, $b ) => $b['n'] <=> $a['n'] );
	$waiters = array();
	foreach ( $wait as $k => $w ) {
		$waiters[] = array( 'user' => (int) str_replace( 'staff_', '', $k ), 'name' => wr_short( $w['name'] ), 'n' => $w['n'], 'items' => $w['items'], 'days' => count( $w['day'] ), 'best' => wr_best( $w['day'] ) );
	}
	$baked = array();
	$made  = 0;
	foreach ( wr_opts( $blog, 'k1904_batch_' . WR_YEAR ) as $b ) {
		$made                += (int) $b['qty'];
		$baked[ $b['name'] ] = ( $baked[ $b['name'] ] ?? 0 ) + (int) $b['qty'];
	}
	$bm = wr_best( $cash );
	unset( $till[0] );
	$photo = array();
	foreach ( $ids as $name => $id ) {
		$src = $pics[ $id ] ?? '';
		if ( $src ) { // The shipped copy only counts while the menu still uses that very photo.
			$file           = pathinfo( (string) wp_parse_url( $src, PHP_URL_PATH ), PATHINFO_FILENAME ) . '.webp';
			$photo[ $name ] = file_exists( __DIR__ . '/../../assets/wrapped/menu/' . $file ) ? $file : $src;
		}
	}
	return $n + array(
		'photos'  => $photo,
		'orders'  => count( $rows ),
		'opened'  => $day ? min( array_keys( $day ) ) : '',
		'top'     => wr_top( $sum['all'] ),
		'drinks'  => wr_top( $sum['drink'] ),
		'coffee'  => wr_best( $sum['coffee'] ),
		'dishes'  => wr_top( $sum['dish'] ),
		'side'    => wr_best( $sum['side'] ),
		'pastry'  => wr_top( $sum['pastry'], 8 ),
		'baked'   => $made,
		'bakedby' => wr_best( $baked ),
		'waiters' => $waiters,
		'till'    => $till,
		'hours'   => $hour,
		'busy'    => wr_best( $day ),
		'money'   => array( $bm[0], $bm[1], $day[ $bm[0] ] ?? 0 ),
	);
}

/** Per person: days, days on time, average and earliest arrival (minutes after midnight). Sundays are left out. */
function wr_clock_data( $from, $to ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT person_id,work_date,server_time,flags FROM ' . c1904_table( 'hr_attendance' ) . " WHERE kind = 'in' AND status <> 'rejected' AND server_time >= %s AND server_time < %s AND DAYOFWEEK(work_date) <> 1 ORDER BY server_time", $from, $to ) ); // phpcs:ignore
	$seen = array();
	$out  = array();
	foreach ( $rows as $r ) {
		$k = $r->person_id . $r->work_date;
		if ( isset( $seen[ $k ] ) ) {
			continue; // Only the first clock-in of a day says when someone arrived.
		}
		$seen[ $k ] = 1;
		$m          = (int) substr( $r->server_time, 11, 2 ) * 60 + (int) substr( $r->server_time, 14, 2 );
		$p          = $out[ (int) $r->person_id ] ?? array( 'days' => 0, 'on' => 0, 'sum' => 0, 'min' => 1440, 'when' => '' );
		++$p['days'];
		$p['on']  += in_array( 'late', explode( ',', $r->flags ), true ) ? 0 : 1;
		$p['sum'] += $m;
		if ( $m < $p['min'] ) {
			$p['min']  = $m;
			$p['when'] = $r->work_date;
		}
		$out[ (int) $r->person_id ] = $p;
	}
	foreach ( $out as $id => $p ) {
		$out[ $id ]['avg'] = (int) round( $p['sum'] / $p['days'] );
	}
	return $out;
}

/** A kind title from the job HR typed. People with the same job get different ones. */
function wr_title( $job ) {
	static $used = array();
	$map = array(
		'head chef'         => array( 'Boss of the pots' ),
		'pastry'            => array( 'Chief of dough' ),
		'line cook'         => array( 'Keeper of the flame' ),
		'kitchen'           => array( 'Backbone of the kitchen', 'Hands of gold', 'Prep hero' ),
		'barista'           => array( 'Pour perfectionist' ),
		'wait'              => array( 'Table charmer', 'Fast feet', 'Smile first' ),
		'cashier'           => array( 'Voice of the counter' ),
		'supervisor'        => array( 'Eyes on everything' ),
		'procurement'       => array( 'Finder of all things' ),
		'accountant'        => array( 'Every kobo counted' ),
		'hr'                => array( 'People person' ),
		'admin'             => array( 'Keeper of order', 'Calm in the rush' ),
		'manager'           => array( 'The one with the plan' ),
	);
	foreach ( $map as $k => $v ) {
		if ( false !== stripos( $job, $k ) ) {
			$used[ $k ] = ( $used[ $k ] ?? -1 ) + 1;
			return $v[ $used[ $k ] % count( $v ) ];
		}
	}
	return '1904 original';
}

function wr_data() {
	global $wpdb;
	$from  = WR_YEAR . '-01-01 00:00:00';
	$to    = ( WR_YEAR + 1 ) . '-01-01 00:00:00';
	$blog  = (int) get_blog_id_from_url( C1904_STAFF_DOMAIN );
	$wash  = wr_wash_data( $from, $to );
	$cafe  = wr_cafe_data( $from, $to, $blog );
	$clock = wr_clock_data( $from, $to );
	$tick  = array();
	foreach ( wr_opts( $blog, 'kq19_done_' ) as $t ) {
		$tick[ (int) ( $t['actor'] ?? 0 ) ] = ( $tick[ (int) ( $t['actor'] ?? 0 ) ] ?? 0 ) + 1;
	}
	$bywait = array_column( $cafe['waiters'], null, 'user' );
	$login  = function ( $id ) {
		$u = $id ? get_userdata( $id ) : null;
		return $u ? $u->display_name : '';
	};
	$titles = array( 'Captain Suds', 'The foam machine', 'Shine specialist', 'Spotless finish', 'Quick with the hose' );
	$active = $wpdb->get_col( 'SELECT id FROM ' . c1904_table( 'washers' ) . ' WHERE active = 1' ); // phpcs:ignore
	$crew   = array();
	foreach ( $wash['washers'] as $i => $w ) {
		if ( ! in_array( (string) $w['id'], array_map( 'strval', $active ), true ) ) {
			continue;
		}
		$crew[] = array(
			'name'  => $w['name'],
			'job'   => 'Washer',
			'side'  => 'wash',
			'title' => $titles[ min( $i, 4 ) ],
			'big'   => array( $w['n'], 1 === $w['n'] ? 'wash' : 'washes' ),
			'facts' => array_values( array_filter( array( array( 'Best day', $w['best'][1] . ' on ' . mysql2date( 'j M', $w['best'][0] ) ), array( 'Days with a hose', (string) $w['days'] ), $w['car'][1] > 1 ? array( 'Most washed', $w['car'][0] . ', ' . $w['car'][1] . ' times' ) : null ) ) ),
		);
	}
	$ontime  = array();
	$early   = array();
	$cook    = array();
	$barista = '';
	foreach ( c1904_hr_people() as $p ) {
		$uid  = WR_LINKS[ (int) $p->id ] ?? 0;
		$name = wr_short( $p->name, $login( $uid ) );
		$c    = $clock[ (int) $p->id ] ?? null;
		$job  = trim( str_ireplace( 'administative', 'Administrative', $p->job ) );
		$big  = null;
		$fact = array();
		if ( isset( $bywait[ $uid ] ) ) {
			$b      = $bywait[ $uid ];
			$big    = array( $b['n'], 'orders served' );
			$fact[] = array( 'Items carried', (string) $b['items'] );
			$fact[] = array( 'Best day', $b['best'][1] . ' orders on ' . mysql2date( 'j M', $b['best'][0] ) );
		}
		if ( ! empty( $cafe['till'][ $uid ] ) ) {
			$big = array( $cafe['till'][ $uid ], 'sales rung up' );
		}
		if ( ! empty( $wash['log'][ $uid ] ) ) {
			$l = $wash['log'][ $uid ];
			if ( $big ) {
				$fact[] = array( 'Washes logged too', (string) $l );
			} else {
				$big = array( $l, 'washes logged' );
			}
		}
		if ( ! empty( $tick[ $uid ] ) && $tick[ $uid ] > 9 ) {
			$big = $big ? $big : array( $tick[ $uid ], 'kitchen tickets finished' );
		}
		if ( preg_match( '/chef|cook|kitchen/i', $job ) ) {
			$cook[] = $name;
			if ( ! $big ) {
				$big = preg_match( '/pastry/i', $job ) ? array( $cafe['baked'], 'pastries with the kitchen team' ) : array( $cafe['plates'], 'plates with the kitchen team' );
			}
		}
		if ( preg_match( '/barista/i', $job ) ) {
			$barista = $barista ? $barista : $name;
			$big     = $big ? $big : array( $cafe['bar'], 'drinks from the bar' );
			$fact[]  = array( 'Coffee people asked for most', $cafe['coffee'][0] );
		}
		if ( $c && $c['on'] ) { // Cards only say kind things: a low count is simply not mentioned.
			if ( ! $big && $c['on'] >= WR_MIN_DAYS ) {
				$big = array( $c['on'], 'mornings on time' );
			} elseif ( $c['on'] > 2 ) {
				$fact[] = array( 'Mornings on time', (string) $c['on'] );
			}
			$fact[] = array( 'Earliest clock-in', wr_time( $c['min'] ) . ', ' . mysql2date( 'j M', $c['when'] ) );
		}
		if ( $c && $c['days'] >= WR_MIN_DAYS ) {
			$ontime[] = array( 'name' => $name, 'on' => $c['on'], 'days' => $c['days'], 'avg' => $c['avg'] );
			$early[]  = array( 'name' => $name, 'avg' => $c['avg'], 'min' => $c['min'], 'when' => $c['when'] );
		}
		$crew[] = array(
			'name'  => $name,
			'job'   => 'HRM' === $job ? 'HR' : $job,
			'side'  => 'cafe' === $p->unit ? 'cafe' : 'both',
			'title' => $uid && ( $cafe['waiters'][0]['user'] ?? 0 ) === $uid ? 'Tray commander' : wr_title( $job ),
			'big'   => $big ? $big : array( $wash['total'] + $cafe['orders'], 'washes and orders as one team' ),
			'facts' => array_slice( $fact, 0, 3 ),
		);
	}
	foreach ( $tick as $uid => $n ) { // Kitchen logins that HR has not added to the clock app.
		if ( $n > 9 && ! in_array( $uid, WR_LINKS, true ) && $login( $uid ) ) {
			$cook[] = $login( $uid );
			$crew[] = array( 'name' => $login( $uid ), 'job' => 'Kitchen', 'side' => 'cafe', 'title' => wr_title( 'kitchen' ), 'big' => array( $cafe['plates'], 'plates with the kitchen team' ), 'facts' => array( array( 'Tickets finished', (string) $n ) ) );
		}
	}
	usort( $ontime, fn( $a, $b ) => array( $b['on'] / $b['days'], $b['on'], $a['avg'] ) <=> array( $a['on'] / $a['days'], $a['on'], $b['avg'] ) );
	usort( $early, fn( $a, $b ) => $a['avg'] <=> $b['avg'] );
	arsort( $wash['log'] );
	arsort( $cafe['till'] );
	$name = function ( $uid ) use ( $login ) {
		$h = array_search( $uid, WR_LINKS, true );
		$p = $h ? c1904_hr_person( $h ) : null;
		return $p ? wr_short( $p->name, $login( $uid ) ) : wr_short( $login( $uid ) );
	};
	$logger = $wash['log'] ? array( $name( (int) key( $wash['log'] ) ), (int) reset( $wash['log'] ) ) : array( '', 0 );
	$till   = $cafe['till'] ? array( $name( (int) key( $cafe['till'] ) ), (int) reset( $cafe['till'] ) ) : array( '', 0 );
	unset( $wash['log'], $cafe['till'] );
	$used = array( 'Bottled Water' );
	foreach ( array( 'top', 'drinks', 'dishes', 'pastry' ) as $k ) {
		$used = array_merge( $used, array_column( $cafe[ $k ], 0 ) );
	}
	$photos = array_intersect_key( $cafe['photos'], array_flip( array_merge( $used, array( $cafe['side'][0], $cafe['coffee'][0] ) ) ) );
	unset( $cafe['photos'] );
	return array(
		'year'    => WR_YEAR,
		'photos'  => $photos,
		'wash'    => $wash + array( 'logger' => $logger ),
		'cafe'    => $cafe + array( 'cashier' => $till, 'barista' => $barista, 'cooks' => array_values( array_unique( $cook ) ) ),
		'clock'   => array( 'ontime' => array_slice( $ontime, 0, 5 ), 'never' => count( array_filter( $ontime, fn( $o ) => $o['on'] === $o['days'] ) ), 'early' => $early ? $early[0] : null ),
		'crew'    => $crew,
		'updated' => c1904_now(),
	);
}

function wr_time( $m ) {
	return ( ( intdiv( $m, 60 ) + 11 ) % 12 + 1 ) . ':' . str_pad( (string) ( $m % 60 ), 2, '0', STR_PAD_LEFT ) . ( $m < 720 ? ' am' : ' pm' );
}

function wr_cached() {
	$d = get_site_transient( 'c1904_wrapped2' );
	if ( ! is_array( $d ) ) {
		$d = wr_data();
		set_site_transient( 'c1904_wrapped2', $d, 10 * MINUTE_IN_SECONDS );
	}
	return $d;
}

/** The whole page. $asset( file ) gives an address for a file in assets/. */
function wr_html( $data, $asset, $url ) {
	$v = 0;
	foreach ( array( 'wrapped.js', 'wrapped.css', 'wrapped-audio.js' ) as $f ) {
		$v = max( $v, (int) filemtime( __DIR__ . '/../../assets/' . $f ) );
	}
	foreach ( $data['photos'] as $name => $src ) {
		$data['photos'][ $name ] = false === strpos( $src, '/' ) ? $asset( 'wrapped/menu/' . $src ) : $src;
	}
	ob_start(); ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>1904 Wrapped <?php echo (int) $data['year']; ?></title>
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow, noarchive">
<meta name="referrer" content="no-referrer">
<meta name="theme-color" content="#0b1430">
<meta property="og:title" content="1904 Wrapped <?php echo (int) $data['year']; ?>">
<meta property="og:description" content="Our year in suds, sips and small chops. Tap to see who won what.">
<meta property="og:image" content="<?php echo esc_url( $asset( 'wrapped-og.png' ) ); ?>">
<meta property="og:url" content="<?php echo esc_url( $url ); ?>">
<link rel="icon" href="<?php echo esc_url( $asset( 'icon-192.png' ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( $asset( 'fonts/fonts.css' ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( $asset( 'wrapped.css' ) . '?v=' . $v ); ?>">
</head>
<body>
<div id="wr" class="wait" data-base="<?php echo esc_url( $asset( 'wrapped/' ) ); ?>"></div>
<noscript><p style="padding:40px">1904 Wrapped needs JavaScript. Please open it in Chrome or Safari.</p></noscript>
<script id="wr-data" type="application/json"><?php echo wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE ); ?></script>
<script src="<?php echo esc_url( $asset( 'wrapped/gsap.min.js' ) ); ?>"></script>
<script src="<?php echo esc_url( $asset( 'wrapped-audio.js' ) . '?v=' . $v ); ?>"></script>
<script src="<?php echo esc_url( $asset( 'wrapped.js' ) . '?v=' . $v ); ?>"></script>
</body>
</html>
	<?php
	return ob_get_clean();
}

add_action(
	'template_redirect',
	function () {
		$path = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ); // phpcs:ignore
		if ( ! is_main_site() || ! preg_match( '~^/wrapped/([a-z0-9]{8,40})/?$~', $path, $m ) ) {
			return;
		}
		$key = (string) get_site_option( 'c1904_wrapped_key', '' );
		if ( strlen( $key ) < 8 || ! hash_equals( $key, $m[1] ) ) {
			return;
		}
		nocache_headers();
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, nofollow, noarchive' );
		$base = plugins_url( 'assets/', dirname( __DIR__, 2 ) . '/1904-core.php' );
		echo wr_html( wr_cached(), fn( $f ) => $base . $f, home_url( $path ) ); // phpcs:ignore
		exit;
	},
	0
);

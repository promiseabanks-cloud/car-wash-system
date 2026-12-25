<?php
/** Run: php tests/chowdeck-prices.php. Uses a pretend Chowdeck; nothing leaves this machine. */
if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}
define( 'ABSPATH', __DIR__ );
class WP_Error {
	public function __construct( private string $code, private string $message ) {}
	public function get_error_message() { return $this->message; }
}
class Redirected extends Exception {}
$wpdb = new class {
	public function get_var( $q ) { return 1; }
	public function query( $q ) { return 1; }
};
$opts = array(); $menu = array(); $cd = array(); $puts = array(); $log = array(); $down = false; $deaf = false; $staff = true;
function get_site_option( $k, $d = false ) { global $opts; return $opts[ $k ] ?? $d; }
function update_site_option( $k, $v ) { global $opts; $opts[ $k ] = $v; }
function delete_site_option( $k ) { global $opts; unset( $opts[ $k ] ); }
function is_wp_error( $x ) { return $x instanceof WP_Error; }
function add_filter() {}
function add_action() {}
function c1904_is_staff_site() { global $staff; return $staff; }
function c1904_cds_rate() { return (float) get_site_option( 'c1904_cds_rate', 20 ); }
function c1904_cd_key() { return 'k'; }
function c1904_cd_ref() { return 'r'; }
function c1904_now() { return '2026-12-25 06:00:00'; }
function c1904_naira( $n ) { return 'N' . number_format( $n ); }
function c1904_cd_log( $k, $m, $p = '' ) { global $log; $log[] = "$k: $m"; }
function c1904_redirect_with( $u, $m, $e = false ) { throw new Redirected( $m ); }
function c1904_cafe_items() { global $menu; return array_map( fn( $id, $m ) => (object) array( 'id' => (string) $id, 'name' => $m[0], 'price' => (string) $m[1], 'sold_out' => (string) ( $m[2] ?? 0 ) ), array_keys( $menu ), $menu ); }
function c1904_cd_request( $method, $path, $body = null ) {
	global $cd, $puts, $down, $deaf;
	if ( $down ) { return new WP_Error( 'x', 'down' ); }
	if ( 'GET' === $method ) {
		return array( 'data' => array_map( fn( $r, $m ) => array( 'reference' => (string) $r, 'price' => $m[0], 'is_published' => $m[1] ), array_keys( $cd ), $cd ) );
	}
	if ( 'PUT' !== $method || '/menu/bulk-update' !== $path ) { throw new RuntimeException( "Forbidden call $method $path" ); }
	$puts[] = $body['items'];
	foreach ( $deaf ? array() : $body['items'] as $i ) { $cd[ $i['reference'] ] = array( $i['price'], $i['is_published'] ?? $cd[ $i['reference'] ][1] ); }
	return array( 'status' => 'success' );
}
require dirname( __DIR__ ) . '/includes/chowdeck-prices.php';
$n = 0;
function ok( $c, $what ) { global $n; if ( ! $c ) { fwrite( STDERR, "FAIL: $what\n" ); exit( 1 ); } ++$n; }
function act( $a, $p = array() ) { try { c1904_cdp_post( $a, $p, '' ); } catch ( Redirected $e ) { return $e->getMessage(); } }

// The 20% rule, against the prices already live on Chowdeck.
foreach ( array( 700 => 875, 1000 => 1250, 7500 => 9375, 8000 => 10000, 8500 => 10625, 11500 => 14375, 16500 => 20625, 17500 => 21875 ) as $a => $b ) { ok( $b === c1904_cdp_price( $a ), "$a -> $b" ); }
ok( 500 === c1904_cdp_price( 500, true ), 'same price' );
for ( $i = 1; $i <= 20000; $i++ ) { if ( c1904_cdp_price( $i ) * 0.8 < $i - 0.001 ) { ok( false, "$i leaves less than the cafe price" ); } }

$menu = array( 4 => array( 'Latte', 7500 ), 40 => array( 'Fries', 0, 1 ), 59 => array( 'Banana', 12000 ), 64 => array( 'Water', 500 ) );
$cd   = array( 4 => array( 937500, true ), 40 => array( 0, false ), 59 => array( 0, false ), 64 => array( 50000, true ) );
c1904_cdp_tick(); ok( ! $puts, 'off means off' );
act( 'price_save', array( 'cdp_on' => 1, 'same' => array( '64' ) ) );
c1904_cdp_tick(); ok( ! $puts, 'switching on sends nothing' );

$menu[4][1] = 8000; $staff = false; c1904_cdp_tick(); ok( ! $puts, 'only the staff site sends' ); $staff = true;
c1904_cdp_tick(); ok( array( array( array( 'reference' => '4', 'price' => 1000000 ) ) ) === $puts, 'only the changed item, price only, in kobo' );
c1904_cdp_tick(); ok( 1 === count( $puts ), 'sent once' );

$menu[40] = array( 'Fries', 16500, 0 ); c1904_cdp_tick();
ok( array( 'reference' => '40', 'price' => 2062500, 'is_published' => true, 'in_stock' => true ) === $puts[1][0] && 1 === count( $puts[1] ), 'first price publishes' );
$menu[64][1] = 600; c1904_cdp_tick(); ok( 60000 === $puts[2][0]['price'], 'water has no markup' );
$cd[4][0] = 900000; c1904_cdp_tick(); ok( 3 === count( $puts ), 'a hand edit on Chowdeck is left alone' );
$menu[4][1] = 0; c1904_cdp_tick(); ok( 3 === count( $puts ), 'an empty price is never sent' );

$menu[4][1] = 9000; $down = true; c1904_cdp_tick(); ok( $opts['c1904_cdp_wait'] > time(), 'waits after a failure' );
$down = false; c1904_cdp_tick(); ok( 3 === count( $puts ), 'still waiting' );
$opts['c1904_cdp_wait'] = 0; c1904_cdp_tick(); ok( 1125000 === $cd[4][0], 'retried after the wait' );
$menu[4][1] = 9500; $deaf = true; c1904_cdp_tick(); ok( $opts['c1904_cdp_wait'] > time() && '9000|0' === $opts['c1904_cdp_seen'][4], 'an ignored update is not marked as sent' );
$deaf = false; $opts['c1904_cdp_wait'] = 0; c1904_cdp_tick(); ok( 1187500 === $cd[4][0], 'and is sent again' );

$menu[70] = array( 'New cake', 2000 ); $c = count( $puts ); c1904_cdp_tick(); c1904_cdp_tick();
ok( count( $puts ) === $c && 1 === count( preg_grep( '/New cake/', $log ) ), 'an item not on Chowdeck is reported once' );
act( 'price_all' ); ok( array( 1500000, false ) === $cd[59], 'send all sets the price but does not publish' );
ok( str_contains( act( 'price_all' ), 'already' ), 'send all twice is harmless' );
$c = count( $puts ); $opts['c1904_cds_rate'] = 25; c1904_cdp_tick(); ok( count( $puts ) === $c, 'a new rate waits for the button' );
act( 'price_all' ); ok( 1266700 === $cd[4][0], '9,500 at 25% rounds up to 12,667' );
echo "$n checks passed\n";

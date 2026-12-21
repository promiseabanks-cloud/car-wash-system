<?php

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

define( 'ABSPATH', __DIR__ );
define( 'HOUR_IN_SECONDS', 3600 );

class WP_Error {
	public function __construct( private string $code, private string $message ) {}
	public function get_error_message() { return $this->message; }
}

/** Simulate only the queries the bridge uses to mirror an order and update the ledger. */
class Fixture_DB {
	public array $orders = array();
	public array $ledger = array();
	public int $insert_id = 0;

	public function prepare( $sql, ...$args ) { return array( $sql, $args ); }

	public function get_row( $query ) {
		[ $sql, [ $key ] ] = $query;
		if ( ! str_contains( $sql, 'cafe_orders' ) ) {
			throw new RuntimeException( 'Unexpected query: ' . $sql );
		}
		return isset( $this->orders[ $key ] ) ? (object) $this->orders[ $key ] : null;
	}

	public function insert( $table, $record ) {
		$key = $record['order_key'];
		if ( 'cafe_orders' !== $table || isset( $this->orders[ $key ] ) ) {
			return false;
		}
		$this->orders[ $key ] = $record + array( 'id' => ++$this->insert_id );
		return 1;
	}

	public function update( $table, $values, $where ) {
		if ( 'chowdeck_orders' === $table ) {
			$id = $where['id'];
			$this->ledger[ $id ] = $values + ( $this->ledger[ $id ] ?? array() );
			return 1;
		}
		foreach ( $this->orders as $key => $order ) {
			if ( $order['id'] === $where['id'] ) {
				if ( $values + $order === $order ) {
					return 0;
				}
				$this->orders[ $key ] = $values + $order;
				return 1;
			}
		}
		return 0;
	}
}

function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['hooks'][ $hook ][] = $callback; }
function add_filter( $hook, $callback, $priority = 10 ) { add_action( $hook, $callback, $priority ); }
function c1904_table( $name ) { return $name; }
function c1904_now() { return gmdate( 'Y-m-d H:i:s' ); }
function get_date_from_gmt( $date ) { return $date; }
function get_site_option( $name, $default = false ) { return $GLOBALS['site_options'][ $name ] ?? $default; }
function update_option( $name, $value, $autoload = null ) { $GLOBALS['options'][ $name ] = $value; }
function wp_generate_uuid4() { return uniqid( 'test-', true ); }
function wp_json_encode( $value ) { return json_encode( $value, JSON_THROW_ON_ERROR ); }
function sanitize_text_field( $value ) { return trim( strip_tags( $value ) ); }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function get_current_blog_id() { return 3; }
function c1904_ps_map() { return array( 10 => 'vendor-wings' ); }
function c1904_cds_status( $status ) { return in_array( $status, array( 'received', 'preparing', 'awaiting_pickup', 'success', 'rejected' ), true ) ? $status : ''; }
function c1904_co_ready_now( $item ) { return 30 === $item->id; }
function c1904_cafe_menu() { return array( array( 'cat' => (object) array( 'id' => 1, 'name' => 'Hot drinks' ) ) ); }
function c1904_cafe_items( $active = true ) {
	return array(
		(object) array( 'id' => 10, 'category_id' => 8, 'name' => 'Suya Buttermilk Wings' ),
		(object) array( 'id' => 20, 'category_id' => 1, 'name' => 'Hot Chocolate' ),
		(object) array( 'id' => 30, 'category_id' => 7, 'name' => 'Meat Pie' ),
		(object) array( 'id' => 40, 'category_id' => 1, 'name' => 'Bottled Water' ),
	);
}

function expect( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$wpdb = new Fixture_DB();
$hooks = array();
$site_options = array( 'c1904_cdo_started' => gmdate( 'Y-m-d H:i:s', time() - 4 * HOUR_IN_SECONDS ) );

function c1904_cd_request( $method, $path, $body = null, $timeout = 20 ) {
	expect( 'GET' === $method, 'Looking up a Chowdeck payment must never accept the order.' );
	$order = array( 'id' => 12345678, 'reference' => 'AB123', 'status' => 'received' );
	return match ( $path ) {
		'/order/AB123' => array( 'data' => $order ),
		'/order?page=1&per_page=100' => array( 'data' => array( $order ) ),
		default => new WP_Error( 'fixture_missing', 'Order not found.' ),
	};
}

require __DIR__ . '/../includes/chowdeck-orders.php';
require __DIR__ . '/../includes/modules/station-push.php';

$by_number = c1904_cdo_find_order( '12345678' );
$by_reference = c1904_cdo_find_order( 'AB123' );
expect( $by_number === $by_reference && 'received' === $by_number['status'], 'Order number and order reference must select the same pending provider order.' );
expect( is_wp_error( c1904_cdo_find_order( '5678' ) ), 'Partial order numbers must not match another customer’s order.' );
expect( is_wp_error( c1904_cdo_find_order( '' ) ), 'An empty order number must fail validation.' );
expect( ! $wpdb->orders, 'Manual lookup alone must not put a pending order into Finance.' );

$row = (object) array( 'id' => 1, 'ref' => 'AB123', 'sync_state' => 'queued' );
$items = array(
	array( 'item_id' => 'vendor-wings', 'name' => 'Suya Buttermilk Wings', 'quantity' => 2, 'price_per_quantity' => 1000000 ),
	array( 'reference' => '1904-20', 'name' => 'Hot Chocolate', 'quantity' => 1, 'price_per_quantity' => 785000 ),
	array( 'name' => '  Meat  Pie ', 'quantity' => 1, 'price_per_quantity' => 175000 ),
	array( 'name' => 'Bottled Water', 'quantity' => 1, 'price_per_quantity' => 50000 ),
);
$data = array( 'reference' => $row->ref, 'created_at' => gmdate( 'c', time() - 15 ), 'currency' => 'NGN', 'status' => 'received', 'items' => $items );
$key = c1904_cdo_key( $row->ref );

expect( 'pending' === c1904_cdo_apply( $row, $data ), 'An order awaiting confirmation should stay in the counter inbox.' );
expect( ! $wpdb->orders && empty( $hooks['shutdown'] ), 'An unconfirmed order must not create a sale or notify prep.' );

$data['status'] = 'preparing';
expect( 'sent' === c1904_cdo_apply( $row, $data ), 'Provider confirmation should send the order to prep.' );
$order = (object) $wpdb->orders[ $key ];
$lines = json_decode( $order->items, true, 512, JSON_THROW_ON_ERROR );
expect( array( 10, 20, 30, 40 ) === array_column( $lines, 'id' ), 'Vendor map, reference and normalized local name should map to menu IDs.' );
expect( 30100 === $order->amount && 5 === $order->item_count, 'The mirrored sale should retain provider prices and quantities.' );
expect( 'CHOWDECK' === $order->source && 'DELIVERY' === $order->fulfil && kb19_order_in_prep( $order ), 'The confirmed sale should be an active delivery prep ticket.' );
expect( array( 10 => 'fresh', 30 => 'ready' ) === kb19_items( false ) && array( 20 => 'fresh' ) === kb19_items( true ), 'Food and bar routing should keep pastries out of fresh prep and bottled water out of both stations.' );
expect( 1 === count( $hooks['shutdown'] ), 'The newly confirmed order should schedule one station alert.' );
$first_revision = $options['kq19_revision'];

expect( 'sent' === c1904_cdo_apply( $row, $data ), 'A duplicate confirmation should remain synced.' );
expect( 1 === count( $wpdb->orders ) && 1 === count( $hooks['shutdown'] ), 'Duplicate delivery must not create another sale or station notification.' );
expect( $first_revision === $options['kq19_revision'], 'Duplicate delivery must not invalidate the station queue.' );

$data['status'] = 'received';
expect( 'sent' === c1904_cdo_apply( $row, $data ) && 'preparing' === $wpdb->ledger[ $row->id ]['status'], 'A stale received response must not return a confirmed order to the inbox.' );

$data['status'] = 'rejected';
expect( 'closed' === c1904_cdo_apply( $row, $data ), 'Provider cancellation should close the ledger row.' );
$order = (object) $wpdb->orders[ $key ];
expect( 'VOID' === $order->status && 'CANCELLED' === $order->stage && ! kb19_order_in_prep( $order ), 'A cancelled order must leave both prep queues.' );
expect( $first_revision !== $options['kq19_revision'], 'Cancellation must invalidate the station queue, including after midnight.' );

$data['status'] = 'preparing';
expect( 'closed' === c1904_cdo_apply( $row, $data ) && 'rejected' === $wpdb->ledger[ $row->id ]['status'], 'A stale preparation response must not reopen a cancelled order.' );

$row->id = 2;
$row->ref = 'AB124';
$data['status'] = 'awaiting_pickup';
expect( 'closed' === c1904_cdo_apply( $row, $data ), 'Orders already awaiting a rider should import as closed.' );
expect( ! kb19_order_in_prep( (object) $wpdb->orders[ c1904_cdo_key( $row->ref ) ] ) && 1 === count( $hooks['shutdown'] ), 'Already prepared orders should enter sales history without a new prep alert.' );
$data['status'] = 'preparing';
expect( 'closed' === c1904_cdo_apply( $row, $data ) && 'awaiting_pickup' === $wpdb->ledger[ $row->id ]['status'], 'A stale response must not put an order already awaiting a rider back in prep.' );

$row->id = 3;
$row->ref = 'AB125';
$data['status'] = 'preparing';
$data['items'][] = array( 'name' => 'Needs a menu match', 'quantity' => 1, 'price_per_quantity' => 1000 );
expect( 'mapping' === c1904_cdo_apply( $row, $data ), 'An unmatched item should require review.' );
expect( 2 === count( $wpdb->orders ) && 1 === count( $hooks['shutdown'] ), 'A partially mapped order must not create an incomplete prep ticket.' );

$row->id = 4;
$row->ref = 'AB126';
$data['created_at'] = gmdate( 'c', time() - 3 * HOUR_IN_SECONDS );
$data['items'] = $items;
expect( 'sent' === c1904_cdo_apply( $row, $data ), 'A still-preparing order placed after release must recover after a long outage.' );
expect( kb19_order_in_prep( (object) $wpdb->orders[ c1904_cdo_key( $row->ref ) ] ), 'Recovery should put a still-preparing order in the active queue.' );

echo "Chowdeck preparation fixture passed.\n";

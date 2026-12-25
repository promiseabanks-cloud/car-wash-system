<?php
/**
 * Incoming orders for the Windows desktop app: website orders now, Chowdeck orders when they are imported (source CHOWDECK).
 * Owns: the read-only ?oc19i= endpoint on the staff site. Staff login required; nothing is written.
 * The desktop app polls it and shows a ribbon + an "Online orders" list with a label per source.
 *
 * @package 1904-core
 */
defined( 'ABSPATH' ) || exit;

add_action(
	'init',
	function () {
		if ( ! isset( $_GET['oc19i'] ) || 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore
			return;
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! is_user_logged_in() || ! current_user_can( 'c1904_staff' ) ) {
			status_header( 403 );
			echo wp_json_encode( array( 'ok' => false ) );
			exit;
		}
		global $wpdb;
		$t     = c1904_table( 'cafe_orders' );
		$since = isset( $_GET['since'] ) ? max( 0, (int) $_GET['since'] ) : 0; // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE source IN ('ONLINE','CHOWDECK') AND status = 'OK' AND ( id > %d OR created_at > %s ) ORDER BY id DESC LIMIT 30", $since, gmdate( 'Y-m-d H:i:s', time() - 12 * HOUR_IN_SECONDS ) ) ); // phpcs:ignore
		$out   = array();
		foreach ( (array) $rows as $o ) {
			$lines = function_exists( 'c1904_cafe_lines' ) ? c1904_cafe_lines( $o ) : array();
			$out[] = array(
				'id'     => (int) $o->id,
				'source' => 'CHOWDECK' === $o->source ? 'Chowdeck' : 'Website',
				'name'   => mb_substr( (string) $o->customer_name, 0, 40 ),
				'phone'  => mb_substr( (string) ( $o->phone ?? '' ), 0, 20 ),
				'total'  => (int) $o->amount,
				'fulfil' => mb_substr( (string) ( $o->fulfil ?? '' ), 0, 12 ),
				'stage'  => (string) ( $o->stage ?? '' ),
				'at'     => (string) $o->created_at,
				'lines'  => array_map( fn( $l ) => array( 'qty' => (int) $l['qty'], 'name' => mb_substr( (string) $l['name'], 0, 60 ) ), array_slice( $lines, 0, 30 ) ),
			);
		}
		echo wp_json_encode( array( 'ok' => true, 'orders' => $out ) );
		exit;
	},
	3
);

<?php
/**
 * Plugin Name: 1904 lean requests
 * Description: The cafe counter's background calls (customer screen push and state polling) only need 1904 Core. On those
 *              requests the other network plugins (Fluent Forms, FluentSMTP, Novamira) are not loaded, which makes each call
 *              faster. Every other request loads everything as before. Delete this file to switch it off.
 * Added 2026-12-16 as a temporary speed-up until the site moves to a server with OPcache.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( function () {
	$uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
	if ( false === strpos( $uri, '/c1904/v1/cafe-screen/' ) ) {
		return;
	}
	$keep = array( '1904-core/1904-core.php' );
	add_filter(
		'site_option_active_sitewide_plugins',
		function ( $plugins ) use ( $keep ) {
			return is_array( $plugins ) ? array_intersect_key( $plugins, array_flip( $keep ) ) : $plugins;
		}
	);
	add_filter(
		'option_active_plugins',
		function ( $plugins ) use ( $keep ) {
			return is_array( $plugins ) ? array_values( array_intersect( $plugins, $keep ) ) : $plugins;
		}
	);
} )();

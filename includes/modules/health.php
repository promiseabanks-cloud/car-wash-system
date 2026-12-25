<?php
/**
 * Health page for outage alerts: /wp-json/c1904/v1/health (public, no private details).
 * Answers 200 {"ok":true} when the system works, 503 with the failing part's name when it does not. An outside
 * monitor reads it every few minutes and warns Promise. Checks: database, cafe menu, timed jobs (emails, Chowdeck
 * orders and prices depend on them), a feature module that failed to load, and free disk space.
 * Prefix hl_. Owns no data. Results are reused for 30 seconds so frequent visits cost nothing.
 */
defined( 'ABSPATH' ) || exit;

/** Names of the parts that are failing. Empty means healthy. */
function hl_problems() {
	global $wpdb;
	$bad = array();
	if ( '1' !== (string) $wpdb->get_var( 'SELECT 1' ) ) {
		return array( 'database' );
	}
	if ( (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . c1904_table( 'cafe_items' ) . ' WHERE active = 1' ) < 1 ) {
		$bad[] = 'menu';
	}
	if ( hl_jobs_late() > 20 * MINUTE_IN_SECONDS ) {
		$bad[] = 'timed-jobs';
	}
	if ( get_site_option( 'c1904_modules_err', array() ) ) {
		$bad[] = 'module';
	}
	$free = function_exists( 'disk_free_space' ) ? @disk_free_space( WP_CONTENT_DIR ) : false; // phpcs:ignore
	if ( false !== $free && $free < GB_IN_BYTES ) {
		$bad[] = 'disk';
	}
	return $bad;
}

/** How many seconds the oldest waiting job on this site is overdue. */
function hl_jobs_late() {
	$times = array_filter( array_keys( (array) _get_cron_array() ), 'is_int' );
	return $times ? max( 0, time() - min( $times ) ) : 0;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'c1904/v1',
			'/health',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => function () {
					$bad = get_transient( 'hl_state' );
					if ( ! is_array( $bad ) ) {
						$bad = hl_problems();
						set_transient( 'hl_state', $bad, 30 );
					}
					$res = new WP_REST_Response( $bad ? array( 'ok' => false, 'problem' => $bad ) : array( 'ok' => true ), $bad ? 503 : 200 );
					$res->header( 'Cache-Control', 'no-store' );
					return $res;
				},
			)
		);
	}
);

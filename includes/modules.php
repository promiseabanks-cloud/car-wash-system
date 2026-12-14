<?php
/**
 * Feature modules loader.
 *
 * Every file in includes/modules/ is a self-contained feature module (built by Codex from 11 Dec 2026,
 * moved here from wp-content/novamira-sandbox so the plugin carries everything). They load alphabetically,
 * on plugins_loaded priority 0 (every core include is loaded by then), so their hooks register in the same order as before.
 *
 * Safety: a module that throws while loading is skipped and recorded in option c1904_modules_err; create the file
 * wp-content/1904-modules.off (or define C1904_MODULES_OFF) to skip every module and bring the core back on its own.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

/** Loads every module once. */
function c1904_load_modules() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	if ( ( defined( 'C1904_MODULES_OFF' ) && C1904_MODULES_OFF ) || is_file( WP_CONTENT_DIR . '/1904-modules.off' ) ) {
		return;
	}
	$errors = array();
	foreach ( (array) glob( __DIR__ . '/modules/*.php' ) as $file ) {
		try {
			require_once $file;
		} catch ( \Throwable $e ) {
			$errors[ basename( $file ) ] = $e->getMessage() . ' @' . basename( $e->getFile() ) . ':' . $e->getLine();
		}
	}
	if ( $errors !== get_site_option( 'c1904_modules_err', array() ) ) {
		update_site_option( 'c1904_modules_err', $errors );
	}
}

// After every core include is loaded (core files are pulled in one by one), before anything on init.
add_action( 'plugins_loaded', 'c1904_load_modules', 0 );

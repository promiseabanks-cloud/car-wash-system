<?php
/**
 * Print-invoice button on the staff cafe Counter (before payment).
 * Owns: the inline loader for assets/cafe-invoice.js. Nothing else; no core files are patched.
 * The same asset is bundled into the Windows desktop app.
 *
 * @package 1904-core
 */
defined( 'ABSPATH' ) || exit;

add_action( 'wp_head', function () {
	if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! c1904_is_staff() ) {
		return;
	}
	if ( ( c1904_shell()['render'] ?? '' ) !== 'c1904_staff_screen_cafe' ) {
		return;
	}
	$file = C1904_DIR . 'assets/cafe-invoice.js';
	if ( ! is_readable( $file ) ) {
		return;
	}
	// External file, not inline: the staff page rewrites its HTML, and inline JS full of tags got mangled.
	echo '<script src="' . esc_url( C1904_URL . 'assets/cafe-invoice.js' ) . '?v=' . (int) filemtime( $file ) . '" defer></script>';
}, 30 );

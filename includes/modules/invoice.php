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
	$js   = is_readable( $file ) ? file_get_contents( $file ) : '';
	if ( ! $js || false !== stripos( $js, '</script' ) ) {
		return;
	}
	echo '<script>' . $js . '</script>'; // phpcs:ignore WordPress.Security.EscapeOutput
}, 30 );

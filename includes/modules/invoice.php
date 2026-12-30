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
	// Account to pay to, printed under the total. Set in Settings > Invoice account (site option c1904_invoice_bank).
	echo '<script>window.C1904_INVOICE_BANK=' . wp_json_encode( c1904_invoice_bank() ) . ';</script>';
	echo '<script src="' . esc_url( C1904_URL . 'assets/cafe-invoice.js' ) . '?v=' . (int) filemtime( $file ) . '" defer></script>';
}, 30 );

/** Bank lines printed on the invoice: array of up to 4 short lines (bank, number, name). */
function c1904_invoice_bank() {
	$lines = preg_split( '/\r?\n/', (string) get_site_option( 'c1904_invoice_bank', '' ) );
	$lines = array_slice( array_values( array_filter( array_map( function ( $l ) {
		return mb_substr( trim( wp_strip_all_tags( $l ) ), 0, 40 );
	}, $lines ) ) ), 0, 4 );
	return $lines;
}

// Simple settings page for the account details (super admins).
add_action( 'admin_menu', function () {
	add_options_page( 'Invoice account', 'Invoice account', 'manage_options', 'c1904-invoice-bank', function () {
		if ( isset( $_POST['c1904_invoice_bank'] ) && check_admin_referer( 'c1904_invoice_bank' ) ) {
			update_site_option( 'c1904_invoice_bank', sanitize_textarea_field( wp_unslash( $_POST['c1904_invoice_bank'] ) ) );
			echo '<div class="notice notice-success"><p>Saved.</p></div>';
		}
		echo '<div class="wrap"><h1>Invoice account</h1><p>One line each: bank, account number, account name. Printed under the total as "Account to pay to".</p><form method="post">';
		wp_nonce_field( 'c1904_invoice_bank' );
		echo '<textarea name="c1904_invoice_bank" rows="4" cols="40">' . esc_textarea( (string) get_site_option( 'c1904_invoice_bank', '' ) ) . '</textarea><p><button class="button button-primary">Save</button></p></form></div>';
	} );
} );

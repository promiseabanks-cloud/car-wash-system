<?php
/**
 * New Year look for the website and every app: confetti and fireworks, gold string lights, a party hat on the 1904
 * face and logos, a glowing 2027 that lights up as a password is typed, and a greeting. Decoration only: it never
 * changes an order, a price or a form. It runs from 1 January to the end of 7 January (Lagos time) by itself, and the
 * Christmas look stays off while it runs. The super admin can switch it off early in Settings.
 * All drawing is in assets/newyear.js and assets/newyear.css. If they fail to load, pages look as they always do.
 * Prefix ny_. Site option c1904_newyear: 'off' hides it, anything else follows the dates.
 */
defined( 'ABSPATH' ) || exit;

/** 'newyear' from 1 to 7 January (Lagos dates), otherwise ''. */
function ny_phase( $md = '' ) {
	$md = '' !== $md ? $md : current_time( 'md' );
	return ( $md >= '0101' && $md <= '0107' ) ? 'newyear' : '';
}

/** Should pages be decorated right now? */
function ny_on() {
	return '' !== ny_phase() && 'off' !== get_site_option( 'c1904_newyear', 'auto' );
}

/** Prints the style, the settings and the script at the end of a page. */
function ny_print() {
	static $done = false;
	if ( $done || ! ny_on() || is_admin() || is_embed() || is_customize_preview() ) {
		return;
	}
	$done = true;
	$ver  = fn( $f ) => C1904_URL . 'assets/' . $f . '?ver=' . C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/' . $f ); // phpcs:ignore
	$cfg  = array(
		'year'  => (int) current_time( 'Y' ),
		'until' => (int) current_time( 'Y' ) . '-01-08T00:00:00+01:00', // A page saved by a cache must not keep the decorations after the week.
	);
	echo '<link rel="stylesheet" href="' . esc_url( $ver( 'newyear.css' ) ) . '">'; // phpcs:ignore
	echo '<script>window.C1904NY=' . wp_json_encode( $cfg ) . ';</script>';
	echo '<script src="' . esc_url( $ver( 'newyear.js' ) ) . '" defer></script>' . "\n"; // phpcs:ignore
}
add_action( 'wp_footer', 'ny_print', 99 );
add_action( 'c1904_page_end', 'ny_print' ); // The clock, the customer screen and the table menu print their own page.

/** Settings > New Year look. */
function ny_link() {
	return c1904_staff_link( 'more', array( 'view' => 'settings', 'sh' => 'newyear' ) );
}

add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['ny_save'] ) || ! current_user_can( 'manage_network_options' ) ) { // phpcs:ignore
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_ny'] ?? '' ) ), 'ny_save' ) ) {
			c1904_redirect_with( ny_link(), 'That page expired. Try again.', true );
		}
		$off = 'off' === sanitize_key( $_POST['ny_save'] );
		update_site_option( 'c1904_newyear', $off ? 'off' : 'auto' );
		c1904_redirect_with( ny_link(), $off ? 'The New Year look is off everywhere.' : 'The New Year look is on.' );
	},
	12
);

/** The screen. Called from the Settings hub. */
function ny_screen() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		echo c1904_empty( 'receipt', 'Super admin only', 'Only the super admin can change this.', '' ); // phpcs:ignore
		return;
	}
	$off = 'off' === get_site_option( 'c1904_newyear', 'auto' );
	echo '<section class="sh-head"><h2>New Year look</h2><p>Confetti, fireworks, gold lights and party hats on the website, the log-in pages and the apps. It runs from 1 January to the end of 7 January, then goes away by itself.</p></section>';
	echo '<form method="post" class="ui-card" data-busy><input type="hidden" name="_ny" value="' . esc_attr( wp_create_nonce( 'ny_save' ) ) . '">';
	echo '<p><b>' . esc_html( $off ? 'It is switched off.' : ( ny_on() ? 'It is showing now.' : 'It is waiting for 1 January.' ) ) . '</b></p>';
	echo '<button class="ui-btn ui-btn--block" type="submit" name="ny_save" value="' . ( $off ? 'auto' : 'off' ) . '">' . ( $off ? 'Switch it on' : 'Switch it off' ) . '</button></form>';
	echo '<p class="ui-fine"><a href="' . esc_url( c1904_hub_url() ) . '">Back to Settings</a></p>';
}

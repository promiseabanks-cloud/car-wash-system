<?php
/**
 * Christmas look for the website and every app: snow, string lights, a Santa hat on the 1904 face and logos, a tree
 * that lights up as a password is typed, and a greeting. Decoration only: it never changes an order, a price or a form.
 * Turns itself on on 1 December and off after 6 January. The super admin can switch it off early in Settings.
 * All drawing is in assets/christmas.js and assets/christmas.css. If they fail to load, pages look as they always do.
 * Prefix xm_. Site option c1904_xmas: 'off' hides it, anything else follows the dates.
 */
defined( 'ABSPATH' ) || exit;

/** 'christmas' (to 26 Dec), 'season' (27 to 31 Dec), 'newyear' (1 to 6 Jan), or '' outside the season. Lagos dates. */
function xm_phase( $md = '' ) {
	$md = '' !== $md ? $md : current_time( 'md' );
	if ( $md >= '1201' ) {
		return $md <= '1226' ? 'christmas' : 'season';
	}
	return ''; // January belongs to the New Year look (modules/newyear.php).
}

/** Should pages be decorated right now? */
function xm_on() {
	return '' !== xm_phase() && 'off' !== get_site_option( 'c1904_xmas', 'auto' ) && ! ( function_exists( 'ny_on' ) && ny_on() );
}

/** Prints the style, the settings and the script at the end of a page. */
function xm_print() {
	static $done = false;
	if ( $done || ! xm_on() || is_admin() || is_embed() || is_customize_preview() ) {
		return;
	}
	$done = true;
	$ver  = fn( $f ) => C1904_URL . 'assets/' . $f . '?ver=' . C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/' . $f ); // phpcs:ignore
	$year = (int) current_time( 'Y' ) + ( (int) current_time( 'n' ) > 6 ? 1 : 0 );
	$cfg  = array(
		'phase' => xm_phase(),
		'until' => $year . '-01-07T00:00:00+01:00', // A page saved by a cache must not keep the decorations after the season.
	);
	echo '<link rel="stylesheet" href="' . esc_url( $ver( 'christmas.css' ) ) . '">'; // phpcs:ignore
	echo '<script>window.C1904XM=' . wp_json_encode( $cfg ) . ';</script>';
	echo '<script src="' . esc_url( $ver( 'christmas.js' ) ) . '" defer></script>' . "\n"; // phpcs:ignore
}
add_action( 'wp_footer', 'xm_print', 99 );
add_action( 'c1904_page_end', 'xm_print' ); // The clock, the customer screen and the table menu print their own page.

/** Settings > Christmas look. */
function xm_link() {
	return c1904_staff_link( 'more', array( 'view' => 'settings', 'sh' => 'christmas' ) );
}

add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['xm_save'] ) || ! current_user_can( 'manage_network_options' ) ) { // phpcs:ignore
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_xm'] ?? '' ) ), 'xm_save' ) ) {
			c1904_redirect_with( xm_link(), 'That page expired. Try again.', true );
		}
		$off = 'off' === sanitize_key( $_POST['xm_save'] );
		update_site_option( 'c1904_xmas', $off ? 'off' : 'auto' );
		c1904_redirect_with( xm_link(), $off ? 'The Christmas look is off everywhere.' : 'The Christmas look is on.' );
	},
	12
);

/** The screen. Called from the Settings hub. */
function xm_screen() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		echo c1904_empty( 'receipt', 'Super admin only', 'Only the super admin can change this.', '' ); // phpcs:ignore
		return;
	}
	$off = 'off' === get_site_option( 'c1904_xmas', 'auto' );
	echo '<section class="sh-head"><h2>Christmas look</h2><p>Snow, lights and Santa hats on the website, the log-in pages and the apps. It comes on by itself on 1 December and goes away after 6 January.</p></section>';
	echo '<form method="post" class="ui-card" data-busy><input type="hidden" name="_xm" value="' . esc_attr( wp_create_nonce( 'xm_save' ) ) . '">';
	echo '<p><b>' . esc_html( $off ? 'It is switched off.' : ( xm_on() ? 'It is showing now.' : 'It is waiting for 1 December.' ) ) . '</b></p>';
	echo '<button class="ui-btn ui-btn--block" type="submit" name="xm_save" value="' . ( $off ? 'auto' : 'off' ) . '">' . ( $off ? 'Switch it on' : 'Switch it off' ) . '</button></form>';
	echo '<p class="ui-fine"><a href="' . esc_url( c1904_hub_url() ) . '">Back to Settings</a></p>';
}

<?php
/**
 * Records that a staff member opened the installed app, for every staff role (cafe roles included).
 * The home-screen icon opens /?source=pwa (or /?app=cafe&source=pwa), so the server sees the launch.
 */
defined( 'ABSPATH' ) || exit;
add_action(
	'init',
	function () {
		if ( 'pwa' !== sanitize_key( wp_unslash( $_GET['source'] ?? '' ) ) || ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! is_user_logged_in() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$uid = get_current_user_id();
		if ( ! get_user_meta( $uid, 'c1904_app_installed', true ) ) {
			update_user_meta( $uid, 'c1904_app_installed', current_time( 'mysql' ) );
		}
		$ua   = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ); // phpcs:ignore
		$plat = preg_match( '/iPhone|iPad|iPod/', $ua ) ? 'ios' : ( preg_match( '/Android/', $ua ) ? 'android' : 'desktop' );
		update_user_meta( $uid, 'c1904_app_platform', $plat );
		update_user_meta( $uid, 'c1904_app_seen', current_time( 'mysql' ) );
	},
	20
);

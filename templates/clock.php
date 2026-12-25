<?php
/**
 * The workers' clock app (clock.1904solutions.com). No logins: pick a name, go to the spot, take a selfie.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ver = function ( $f ) {
	$p = C1904_DIR . 'assets/' . $f;
	return file_exists( $p ) ? filemtime( $p ) : C1904_VERSION;
};
// The camera must be allowed on this site (the network-wide header turns off location only).
if ( ! headers_sent() ) {
	header( 'Permissions-Policy: camera=(self), microphone=(self), geolocation=(self), payment=(), usb=()' );
}
$cfg = array(
	'geo'    => (int) get_site_option( 'c1904_hr_geo_radius', 0 ) > 0,
	'rest'   => esc_url_raw( rest_url( 'c1904/v1/clock/' ) ),
	'sw'     => home_url( '/?c1904_sw=1' ),
	'gesture' => c1904_hr_gestures(),
);
?><!doctype html>
<html <?php language_attributes(); ?> data-theme="light">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex,nofollow">
<meta name="theme-color" content="#0E1B3D">
<title>1904 Clock</title>
<link rel="manifest" href="<?php echo esc_url( home_url( '/?c1904_manifest=1' ) ); ?>">
<link rel="icon" type="image/svg+xml" href="<?php echo esc_url( C1904_URL . 'assets/clock-logo.svg' ); ?>">
<link rel="icon" type="image/png" sizes="192x192" href="<?php echo esc_url( C1904_URL . 'assets/clock-icon-192.png' ); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url( C1904_URL . 'assets/clock-icon-180.png' ); ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="1904 Clock">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=DM+Sans:opsz,wght@9..40,400;9..40,600;9..40,700&display=swap">
<link rel="stylesheet" href="<?php echo esc_url( C1904_URL . 'assets/app.css?ver=' . $ver( 'app.css' ) ); ?>">
<link rel="stylesheet" href="<?php echo esc_url( C1904_URL . 'assets/clock.css?ver=' . $ver( 'clock.css' ) ); ?>">
</head>
<body class="ui ui--app ui--bare ui-clock">
<div class="ui-app">
	<aside class="ui-scene ui-scene--backdrop ui-scene--app" aria-hidden="true">
		<i class="ui-scene__glow ui-scene__glow--a"></i><i class="ui-scene__glow ui-scene__glow--b"></i>
		<div class="ui-scene__grid"></div>
	</aside>
	<header class="ui-top"><h1 class="ui-top__title ck-brand"><img src="<?php echo esc_url( C1904_URL . 'assets/clock-mark.svg' ); ?>" alt="" width="30" height="30"><span>1904 Clock</span></h1></header>
	<main class="ui-main" id="clock" data-clock>
		<p class="ui-fine" data-loading>Loading…</p>
	</main>
</div>
<script>window.C1904CLOCK = <?php echo wp_json_encode( $cfg ); ?>;</script>
<script src="<?php echo esc_url( C1904_URL . 'assets/clock.js?ver=' . $ver( 'clock.js' ) ); ?>" defer></script>
<?php do_action( 'c1904_page_end' ); ?>
</body>
</html>

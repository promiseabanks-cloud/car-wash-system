<?php
/**
 * The customer-facing screen for the 1904 Cafe. Public page: it only shows what a customer may see.
 * Full screen on a tablet or monitor. Link it to a counter with the code it shows.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$v = rawurlencode( C1904_VERSION );
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#16302A">
<title>1904 Cafe</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600;12..96,800&family=DM+Sans:opsz,wght@9..40,400;9..40,600;9..40,700&display=swap">
<link rel="stylesheet" href="<?php echo esc_url( C1904_URL . 'assets/cafe-display.css?ver=' . rawurlencode( c1904_asset_ver( 'assets/cafe-display.css' ) ) ); ?>">
</head>
<body class="cd" data-state="boot">
<main class="cd-stage" data-stage>
	<section class="cd-pane cd-pair" data-pane="pair">
		<img src="<?php echo esc_url( C1904_URL . 'assets/icon-cafe-192.png' ); ?>" alt="" width="88" height="88">
		<h1>1904 Cafe</h1>
		<p>To start, type this code on the cafe counter</p>
		<b class="cd-code" data-code>······</b>
		<small>Counter &rsaquo; Screen &rsaquo; Link a customer screen</small>
	</section>

	<section class="cd-pane cd-idle" data-pane="idle" hidden>
		<div class="cd-slide" data-slide></div>
		<footer class="cd-foot"><span>1904 Cafe · <?php echo esc_html( c1904_cafe_address() ); ?></span><b data-clock></b></footer>
	</section>

	<section class="cd-pane cd-order" data-pane="order" hidden>
		<div class="cd-order__list">
			<h2>Your order</h2>
			<div data-lines></div>
		</div>
		<aside class="cd-order__total">
			<span>Total</span>
			<b data-total>₦0</b>
			<small data-count></small>
		</aside>
	</section>

	<section class="cd-pane cd-member" data-pane="member" hidden>
		<div class="cd-member__ask">
			<div>
				<span>1904 Members</span>
				<h1>Scan in, scan out</h1>
				<p>Point your phone camera at the code when you arrive, and again when you leave.</p>
			</div>
			<svg viewBox="-3 -3 39 39" role="img" aria-label="Member code"><path data-member-qr d=""/></svg>
		</div>
		<div class="cd-member__hi" data-member-hi hidden>
			<div class="cd-thanks__tick"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></div>
			<h1 data-member-name></h1>
			<p data-member-words></p>
		</div>
	</section>

	<section class="cd-pane cd-thanks" data-pane="thanks" hidden>
		<div class="cd-thanks__tick"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></div>
		<h1>Thank you!</h1>
		<p data-thanks-paid></p>
		<div class="cd-receipt" data-thanks-receipt></div>
		<small>See you again soon · <?php echo esc_html( c1904_business()['site'] ); ?></small>
	</section>
</main>
<script>window.C1904_DISPLAY = <?php echo wp_json_encode( array( 'rest' => esc_url_raw( rest_url( 'c1904/v1/' ) ) ) ); ?>;</script>
<script src="<?php echo esc_url( C1904_URL . 'assets/cafe-display.js?ver=' . $v ); ?>"></script>
<?php do_action( 'c1904_page_end' ); ?>
</body>
</html>

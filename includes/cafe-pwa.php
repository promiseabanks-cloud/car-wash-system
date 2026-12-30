<?php
/**
 * 1904 Cafe as its own installable app (PWA) on the customer site.
 *
 * - Manifest "1904 Cafe" at /?c1904_manifest=cafeapp (starts on the cafe side, cafe icons, cafe colours).
 * - While the customer is on the cafe side, the page head and the brand logos swap to the cafe ones.
 * - A small "Install 1904 Cafe" bar (Android/desktop prompt, or the Add to Home Screen tip on iPhone).
 * The service worker and shell are unchanged (shell.php registers sw.js for the whole site).
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

/** Customer site, cafe side? */
function c1904_cafe_pwa_active() {
	if ( ! function_exists( 'c1904_is_shell_site' ) || ! c1904_is_shell_site() || c1904_is_staff_site() || ! function_exists( 'c1904_app_side' ) ) {
		return false;
	}
	return 'cafe' === c1904_app_side() || 'cafe' === sanitize_key( $_GET['side'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
}

add_action(
	'init',
	function () {
		if ( empty( $_GET['c1904_manifest'] ) || 'cafeapp' !== sanitize_key( $_GET['c1904_manifest'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! function_exists( 'c1904_is_shell_site' ) || ! c1904_is_shell_site() || c1904_is_staff_site() ) {
			return;
		}
		$i = C1904_URL . 'assets/';
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode(
			array(
				'id'               => '/?side=cafe',
				'name'             => '1904 Cafe',
				'short_name'       => '1904 Cafe',
				'description'      => 'Order ahead, become a member and pay from your 1904 wallet.',
				'lang'             => 'en-NG',
				'start_url'        => home_url( '/?side=cafe&source=pwa' ),
				'scope'            => home_url( '/' ),
				'display'          => 'standalone',
				'orientation'      => 'portrait',
				'background_color' => '#16302A',
				'theme_color'      => '#16302A',
				'categories'       => array( 'food', 'lifestyle' ),
				'icons'            => array(
					array( 'src' => $i . 'icon-cafe-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any' ),
					array( 'src' => $i . 'icon-cafe-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any' ),
					array( 'src' => $i . 'icon-cafe-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ),
				),
				'shortcuts'        => array(
					array( 'name' => 'Menu', 'url' => home_url( '/?tab=menu' ), 'icons' => array( array( 'src' => $i . 'icon-cafe-192.png', 'sizes' => '192x192', 'type' => 'image/png' ) ) ),
					array( 'name' => 'Wallet', 'url' => home_url( '/?tab=wallet' ), 'icons' => array( array( 'src' => $i . 'icon-cafe-192.png', 'sizes' => '192x192', 'type' => 'image/png' ) ) ),
				),
			),
			JSON_UNESCAPED_SLASHES
		);
		exit;
	},
	0
);

// On the cafe side, rewrite the head the shell prints (manifest, icons, title, colour) and the brand logos.
add_action(
	'template_redirect',
	function () {
		if ( ! c1904_cafe_pwa_active() ) {
			return;
		}
		ob_start(
			function ( $html ) {
				$a    = C1904_URL . 'assets/';
				$html = str_replace( '/?c1904_manifest=1', '/?c1904_manifest=cafeapp', $html );
				$html = str_replace( array( $a . 'icon-180.png', $a . 'icon-192.png', $a . 'icon-512.png' ), array( $a . 'icon-cafe-180.png', $a . 'icon-cafe-192.png', $a . 'icon-cafe-512.png' ), $html );
				$html = str_replace( '<meta name="apple-mobile-web-app-title" content="1904">', '<meta name="apple-mobile-web-app-title" content="1904 Cafe">', $html );
				$html = str_replace( '<meta name="apple-mobile-web-app-status-bar-style" content="default">', '<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">', $html );
				return $html;
			}
		);
	},
	20
);

// Install bar.
add_action(
	'wp_footer',
	function () {
		if ( ! c1904_cafe_pwa_active() ) {
			return;
		}
		?>
<div class="cpwa" id="cpwa" hidden>
	<img src="<?php echo esc_url( C1904_URL . 'assets/icon-cafe-192.png' ); ?>" alt="" width="44" height="44">
	<div><b>Install 1904 Cafe</b><small id="cpwa-t">Order faster from your home screen.</small></div>
	<button type="button" class="cpwa__go" id="cpwa-go">Install</button>
	<button type="button" class="cpwa__x" id="cpwa-x" aria-label="Not now">&times;</button>
</div>
<style>
.cpwa{position:fixed;left:12px;right:12px;bottom:calc(86px + env(safe-area-inset-bottom));z-index:60;display:flex;align-items:center;gap:12px;padding:10px 10px 10px 12px;border-radius:18px;background:#16302A;color:#F6F1E6;border:1px solid rgba(246,241,230,.16);animation:cpwa-in .5s cubic-bezier(.2,.7,.2,1) both}
.cpwa[hidden]{display:none}
.cpwa img{border-radius:11px;flex:none}
.cpwa div{flex:1;min-width:0;line-height:1.25}.cpwa b{display:block;font-size:15px}.cpwa small{display:block;font-size:12.5px;opacity:.78}
.cpwa__go{flex:none;border:0;border-radius:999px;padding:10px 18px;font:700 14px inherit;background:#F2B544;color:#16302A;cursor:pointer}
.cpwa__x{flex:none;border:0;background:none;color:inherit;opacity:.6;font-size:24px;line-height:1;padding:4px 8px;cursor:pointer}
@keyframes cpwa-in{from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:none}}
@media (min-width:900px){.cpwa{left:auto;right:24px;bottom:24px;width:360px}}
@media (prefers-reduced-motion:reduce){.cpwa{animation:none}}
</style>
<script>
(function () {
  var bar = document.getElementById('cpwa'); if (!bar) return;
  var K = 'c1904-cafe-pwa-x', ev = null;
  var standalone = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone;
  if (standalone) return;
  try { if (Date.now() - Number(localStorage.getItem(K) || 0) < 7 * 864e5) return; } catch (e) {}
  var ios = /iphone|ipad|ipod/i.test(navigator.userAgent) && !window.MSStream;
  var go = document.getElementById('cpwa-go'), t = document.getElementById('cpwa-t');
  function show() { bar.hidden = false; }
  document.getElementById('cpwa-x').addEventListener('click', function () { bar.hidden = true; try { localStorage.setItem(K, String(Date.now())); } catch (e) {} });
  window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); ev = e; show(); });
  window.addEventListener('appinstalled', function () { bar.hidden = true; });
  go.addEventListener('click', function () {
    if (ev) { ev.prompt(); ev.userChoice.then(function () { ev = null; bar.hidden = true; }); }
    else if (ios) { t.textContent = 'Tap the Share button, then Add to Home Screen.'; go.hidden = true; }
  });
  if (ios && /safari/i.test(navigator.userAgent) && !/crios|fxios/i.test(navigator.userAgent)) { setTimeout(show, 2500); }
})();
</script>
		<?php
	},
	50
);

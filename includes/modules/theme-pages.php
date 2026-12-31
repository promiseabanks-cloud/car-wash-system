<?php
defined( 'ABSPATH' ) || exit;
/**
 * Light and dark on the staff pages that print their own document (Finance, Kitchen, Barista, Waiter, Preferences,
 * Demand, Washer pay, View as). The shell pages get the theme from includes/shell.php; these never had it.
 *
 * It follows the same saved choice (localStorage c1904-theme), adds assets/theme-pages.css and a small switch in the
 * page's top bar. Nothing else on the page changes. Off switch: define( 'C1904_THEME_PAGES_OFF', true ).
 * Prefix: c1904_tp_.
 *
 * @package 1904-core
 */

/** Adds the theme to a finished stand-alone page; every other response passes through untouched. */
function c1904_tp_dress( $h ) {
	if ( ! preg_match( '~^\s*<!doctype html~i', $h ) || str_contains( $h, 'c1904Theme=' ) || ! preg_match( '~title19|id="hint"~', $h ) ) {
		return $h;
	}
	$boot = '<script>(function(){var d=document.documentElement,m=window.matchMedia&&matchMedia("(prefers-color-scheme: dark)");function p(){try{return localStorage.getItem("c1904-theme")||"auto"}catch(e){return"auto"}}window.c1904Theme=function(v){if(v){try{localStorage.setItem("c1904-theme",v)}catch(e){}}var q=p(),t=q==="auto"?(m&&m.matches?"dark":"light"):q;d.setAttribute("data-theme",t);return t};c1904Theme();if(m&&m.addEventListener)m.addEventListener("change",function(){c1904Theme()});addEventListener("storage",function(){c1904Theme()});'
		. 'document.addEventListener("DOMContentLoaded",function(){var b=document.querySelector("body>nav,body>header");if(!b)return;var s=document.createElement("button");s.type="button";s.className="tp-switch no-print";s.setAttribute("aria-label","Switch between light and dark");s.innerHTML=\'<svg class="tp-moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.6A8.2 8.2 0 0 1 9.4 4a8.2 8.2 0 1 0 10.6 10.6z"/></svg><svg class="tp-sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 3v2M12 19v2M3 12h2M19 12h2M5.6 5.6 7 7M17 17l1.4 1.4M5.6 18.4 7 17M17 7l1.4-1.4"/></svg>\';s.onclick=function(){c1904Theme(d.getAttribute("data-theme")==="dark"?"light":"dark")};b.appendChild(s)})})();</script>'
		. '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/theme-pages.css?ver=' . c1904_asset_ver( 'assets/theme-pages.css' ) ) . '">';
	// Before </head>, or before the first visible element on pages that leave the head tags out.
	return preg_replace_callback( '~</head>|(?=<(?:body|header|nav|main)\b)~i', static fn( $m ) => $boot . $m[0], $h, 1 );
}

add_action(
	'template_redirect',
	static function () {
		if ( ( defined( 'C1904_THEME_PAGES_OFF' ) && C1904_THEME_PAGES_OFF ) || ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! is_user_logged_in() || isset( $_GET['c1904_file'] ) || isset( $_GET['cafe_display'] ) || wp_doing_ajax() ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		ob_start( 'c1904_tp_dress' );
	},
	-10001 // Outermost, so it sees the finished page.
);

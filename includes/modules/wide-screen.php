<?php
/**
 * Staff web app uses the full width of a wide screen (no empty strip on the right).
 * Same rules the Windows desktop app already injects into these pages (desktop/ui/desktop.css).
 * Owns: one inline stylesheet on the staff site, screens 900px and wider. Delete this file to undo.
 *
 * @package 1904-core
 */
defined( 'ABSPATH' ) || exit;

add_action( 'wp_head', function () {
	if ( ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! c1904_is_staff() ) {
		return;
	}
	echo '<style id="c1904-wide">@media screen and (min-width:900px){'
		. 'body .ui-main,body .cx-main,body>main{max-width:none!important;min-width:0;box-sizing:border-box}'
		. 'body .ui-main>:not(.cafe-receipt):not(.cafe-actions),body .cx-main>:not(.cafe-receipt):not(.cafe-actions){max-width:none!important}'
		. 'body.ui-side-cafe:not(.ui--bare) .ui-main{width:100%!important;padding-inline:24px!important}'
		. 'body .ui:not(.ui--bare) .ui-main,body.ui:not(.ui--bare) .ui-main,body .cx-main{padding-inline:clamp(16px,2vw,32px)}'
		. '#cafe-form{width:100%!important;max-width:none!important;grid-template-columns:minmax(0,1fr) minmax(330px,30%)!important}'
		. '#cafe-form .cafe-cats{flex-direction:row!important;flex-wrap:wrap!important;gap:8px!important}'
		. '#cafe-form .cafe-cats .ui-chip{flex:0 0 auto!important;width:auto!important}'
		. '#cafe-form .cafe-grid{grid-template-columns:repeat(auto-fill,minmax(min(145px,100%),1fr))!important}'
		. '}</style>';
}, 31 );

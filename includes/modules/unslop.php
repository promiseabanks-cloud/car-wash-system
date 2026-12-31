<?php
defined( 'ABSPATH' ) || exit;
/**
 * Unslop look: the last stylesheet of the 1904 app and staff app.
 *
 * Semantic colour tokens (surface, text, border, accent), the four text styles, 8-point spacing, one outline icon
 * family and Liquid Glass on the floating layer only. It owns assets/unslop.css and nothing else; the token variables
 * (--s1..--s5, --t-title/headline/body/caption) live at the top of assets/app.css.
 *
 * Off switch: define( 'C1904_UNSLOP_OFF', true ) or the site option c1904_unslop_off = 1.
 * Prefix: c1904_unslop_.
 *
 * @package 1904-core
 */

/** True when the look is on. */
function c1904_unslop_on() {
	return ! ( defined( 'C1904_UNSLOP_OFF' ) && C1904_UNSLOP_OFF ) && ! get_site_option( 'c1904_unslop_off' );
}

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( ! c1904_unslop_on() || ! function_exists( 'c1904_is_shell_site' ) || ! c1904_is_shell_site() ) {
			return;
		}
		$deps = array();
		foreach ( wp_styles()->queue as $h ) {
			if ( 0 === strpos( $h, 'c1904' ) ) {
				$deps[] = $h;
			}
		}
		wp_enqueue_style( 'c1904-unslop', C1904_URL . 'assets/unslop.css', $deps, c1904_asset_ver( 'assets/unslop.css' ) );
	},
	999
);

// Some screens print their own stylesheet link inside the page body; loading this once more at the very end keeps it the last word.
add_action(
	'wp_footer',
	function () {
		if ( ! c1904_unslop_on() || ! function_exists( 'c1904_is_shell_site' ) || ! c1904_is_shell_site() ) {
			return;
		}
		echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/unslop.css?ver=' . c1904_asset_ver( 'assets/unslop.css' ) ) . '">' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources
		echo '<script src="' . esc_url( C1904_URL . 'assets/unslop.js?ver=' . c1904_asset_ver( 'assets/unslop.js' ) ) . '" defer></script>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources
	},
	9999
);

// Settings, Work as a role, View as and Printer setup are added to the page by four different modules. Gather them in one row.
add_action(
	'wp_footer',
	function () {
		if ( ! c1904_unslop_on() || ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || ! is_user_logged_in() ) {
			return;
		}
		?>
<script>document.addEventListener('DOMContentLoaded',function(){var m=document.querySelector('main.ui-main'),r,a;if(m&&!document.querySelector('.ov-tools')){a=[m.querySelector(':scope > .quick26'),document.getElementById('viewas19'),document.querySelector('.wa-open'),document.querySelector('.pg-mobile')].filter(Boolean);if(a.length){r=document.createElement('div');r.className='ui-tools no-print';a.forEach(function(e){r.appendChild(e)});m.prepend(r)}}
var b=document.querySelector('.cx-tabs'),t=b&&b.querySelector('.is-active');if(t)b.scrollLeft=t.offsetLeft-(b.clientWidth-t.offsetWidth)/2});</script>
		<?php
	},
	9998
);

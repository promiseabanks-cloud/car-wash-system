<?php
/**
 * Plugin Name: 1904 test copy guard
 * Keeps the test copy harmless: no email leaves it, it cannot contact any outside service, and links point to the
 * test addresses. Installed only by tools/test-copy/copy.sh. Never put this file on the live site.
 */
defined( 'ABSPATH' ) || exit;
if ( 'staging' !== wp_get_environment_type() ) {
	return;
}

add_filter( 'pre_wp_mail', '__return_true', PHP_INT_MAX ); // Pretends the email was sent.
add_filter(
	'pre_http_request',
	function () {
		return new WP_Error( 'test_copy', 'The test copy cannot contact outside services.' );
	},
	PHP_INT_MAX
);
add_filter( 'wp_robots', 'wp_robots_no_robots' );

/** Points live addresses to the test ones. Email addresses are left alone. */
function tc_links( $text ) {
	return preg_replace_callback(
		'~(?<![\w@.-])(?:(admin|app|clock|www1?)\.)?1904solutions\.com~',
		function ( $m ) {
			$sub = $m[1] ?? '';
			return ( in_array( $sub, array( 'admin', 'app', 'clock' ), true ) ? "test-$sub" : 'test' ) . '.1904solutions.com';
		},
		$text
	) ?? $text;
}

ob_start(
	function ( $html ) {
		$html = tc_links( $html );
		if ( false !== stripos( $html, '<body' ) ) {
			$bar  = '<div style="position:fixed;left:50%;bottom:4px;transform:translateX(-50%);z-index:2147483647;background:#b91c1c;color:#fff;font:600 11px/1 sans-serif;padding:5px 10px;border-radius:99px;pointer-events:none">TEST COPY</div>';
			$html = preg_replace( '~</body>~i', $bar . '</body>', $html, 1 ) ?? $html;
		}
		return $html;
	}
);

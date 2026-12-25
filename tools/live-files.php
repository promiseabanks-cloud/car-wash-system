<?php
/**
 * Lists every live 1904 code file with its Git blob id, so Git and the live site can be compared exactly.
 * Paste everything below the guard into Novamira's execute-php, save the "return_value" as live.json, then run:
 *   python3 tools/live-check.py live.json --theme ../1904-solutions-website
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$out = array();
foreach ( array( 'plugin' => WP_PLUGIN_DIR . '/1904-core', 'mu' => WPMU_PLUGIN_DIR, 'theme' => get_theme_root() . '/1904' ) as $part => $dir ) {
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) ) as $f ) {
		if ( ! $f->isFile() || str_contains( $f->getFilename(), '.bak' ) ) {
			continue;
		}
		$s = file_get_contents( $f->getPathname() );
		$out[ $part ][ ltrim( str_replace( $dir, '', $f->getPathname() ), '/' ) ] = sha1( 'blob ' . strlen( $s ) . "\0" . $s );
	}
}
return $out;

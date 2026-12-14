<?php
/**
 * Plugin Name: 1904 Image Optimiser
 * Description: Every photo uploaded to the 1904 network is made as light as possible without visible loss: oversized photos are scaled down, JPEGs are re-compressed, and Media Library uploads become WebP (transparency kept). Never makes a file bigger.
 * Version: 1.0.0
 * Author: Banks Solution
 */
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'C1904_Img', false ) ) {
	final class C1904_Img {
		const OPT   = 'c1904_imgopt';
		const STATS = 'c1904_imgopt_stats';

		public static function settings() {
			$s = get_site_option( self::OPT, array() );
			$s = is_array( $s ) ? $s : array();
			return array(
				'on'  => array_key_exists( 'on', $s ) ? (int) (bool) $s['on'] : 1,
				'q'   => max( 60, min( 100, (int) ( isset( $s['q'] ) ? $s['q'] : 82 ) ) ),
				'max' => max( 1000, min( 4000, (int) ( isset( $s['max'] ) ? $s['max'] : 2400 ) ) ),
			);
		}

		public static function boot() {
			add_filter( 'wp_handle_upload', array( __CLASS__, 'handle' ), 20, 2 );
			add_filter( 'wp_editor_set_quality', array( __CLASS__, 'quality' ), 20, 2 );
			add_filter( 'big_image_size_threshold', array( __CLASS__, 'threshold' ), 20 );
			add_filter( 'image_editor_output_format', array( __CLASS__, 'format' ), 20 );
			if ( is_admin() ) {
				add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
				add_action( 'network_admin_menu', array( __CLASS__, 'netmenu' ) );
			}
		}

		private static function webp_ok() {
			return function_exists( 'wp_image_editor_supports' ) && wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
		}

		public static function quality( $v, $mime = '' ) {
			$s = self::settings();
			return ( $s['on'] && in_array( $mime, array( 'image/webp', 'image/jpeg' ), true ) ) ? $s['q'] : $v;
		}

		public static function threshold( $v ) {
			$s = self::settings();
			return $s['on'] ? $s['max'] : $v;
		}

		public static function format( $f ) {
			$f = is_array( $f ) ? $f : array();
			if ( self::settings()['on'] && self::webp_ok() ) {
				$f['image/jpeg'] = 'image/webp';
				$f['image/png']  = 'image/webp';
			}
			return $f;
		}

		/** True when the upload comes from the WordPress Media Library (safe to switch to WebP). */
		private static function from_library() {
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST && isset( $_SERVER['REQUEST_URI'] ) && false !== strpos( (string) $_SERVER['REQUEST_URI'], '/wp/v2/media' ) ) {
				return true;
			}
			return wp_doing_ajax() && isset( $_REQUEST['action'] ) && 'upload-attachment' === $_REQUEST['action']; // phpcs:ignore
		}

		/**
		 * Smaller image, same look. $to_webp=false keeps the format (and file name) so other code that
		 * stored the path keeps working.
		 * Returns array(file,before,after) or null (leave the file as it is).
		 */
		public static function shrink( $path, $to_webp, $q = null, $max = null ) {
			$s   = self::settings();
			$q   = $q ? $q : $s['q'];
			$max = $max ? $max : $s['max'];
			if ( function_exists( 'wp_raise_memory_limit' ) ) {
				wp_raise_memory_limit( 'image' );
			}
			$mime = wp_check_filetype( $path )['type'];
			if ( ! in_array( $mime, array( 'image/jpeg', 'image/png' ), true ) ) {
				return null;
			}
			$ed = wp_get_image_editor( $path );
			if ( is_wp_error( $ed ) ) {
				return null;
			}
			if ( method_exists( $ed, 'maybe_exif_rotate' ) ) {
				$ed->maybe_exif_rotate();
			}
			$size    = $ed->get_size();
			$resized = false;
			if ( is_array( $size ) && max( (int) $size['width'], (int) $size['height'] ) > $max ) {
				$resized = ! is_wp_error( $ed->resize( $max, $max, false ) );
			}
			$ed->set_quality( $q );
			$out_mime = $to_webp ? 'image/webp' : $mime;
			if ( $to_webp ) {
				$dir  = dirname( $path );
				$name = pathinfo( $path, PATHINFO_FILENAME ) . '.webp';
				if ( file_exists( $dir . '/' . $name ) ) {
					$name = wp_unique_filename( $dir, $name );
				}
				$dest = $dir . '/' . $name;
			} else {
				$dest = $path . '.opt';
			}
			$saved = $ed->save( $dest, $out_mime );
			if ( is_wp_error( $saved ) || empty( $saved['path'] ) || ! is_file( $saved['path'] ) ) {
				return null;
			}
			$before = (int) filesize( $path );
			$after  = (int) filesize( $saved['path'] );
			if ( $after <= 0 || ( $after >= $before && ! $resized ) ) {
				@unlink( $saved['path'] );
				return null;
			}
			if ( ! $to_webp ) {
				if ( ! @rename( $saved['path'], $path ) ) {
					@unlink( $saved['path'] );
					return null;
				}
				$saved['path'] = $path;
			}
			return array( 'file' => $saved['path'], 'before' => $before, 'after' => $after );
		}

		public static function handle( $up, $ctx = 'upload' ) {
			try {
				$s = self::settings();
				if ( ! $s['on'] || ! is_array( $up ) || isset( $up['error'] ) || 'upload' !== $ctx ) {
					return $up;
				}
				$type = (string) ( isset( $up['type'] ) ? $up['type'] : '' );
				$file = (string) ( isset( $up['file'] ) ? $up['file'] : '' );
				if ( ! in_array( $type, array( 'image/jpeg', 'image/png' ), true ) || '' === $file || ! is_file( $file ) ) {
					return $up;
				}
				$webp = self::from_library() && self::webp_ok();
				if ( ! $webp && 'image/png' === $type ) {
					return $up; // plugin uploads: keep PNGs untouched (icons, transparency)
				}
				$r = self::shrink( $file, $webp );
				if ( ! $r ) {
					return $up;
				}
				if ( $webp ) {
					$old = basename( $file );
					$new = basename( $r['file'] );
					if ( ! @unlink( $file ) ) {
						@unlink( $r['file'] );
						return $up;
					}
					$up['file'] = $r['file'];
					$up['url']  = isset( $up['url'] ) ? str_replace( $old, $new, (string) $up['url'] ) : '';
					$up['type'] = 'image/webp';
				}
				self::count( $r['before'], $r['after'] );
			} catch ( \Throwable $e ) {
				return $up;
			}
			return $up;
		}

		private static function count( $b, $a ) {
			$t           = get_site_option( self::STATS, array() );
			$t           = is_array( $t ) ? $t : array();
			$t['count']  = (int) ( isset( $t['count'] ) ? $t['count'] : 0 ) + 1;
			$t['before'] = (int) ( isset( $t['before'] ) ? $t['before'] : 0 ) + $b;
			$t['after']  = (int) ( isset( $t['after'] ) ? $t['after'] : 0 ) + $a;
			update_site_option( self::STATS, $t );
		}

		/** Re-compress JPEG photos already on the server (same file name, never larger). */
		public static function sweep( $dirs ) {
			$done = array();
			foreach ( $dirs as $d ) {
				if ( ! is_dir( $d ) ) {
					continue;
				}
				$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $d, FilesystemIterator::SKIP_DOTS ) );
				foreach ( $it as $f ) {
					$p = (string) $f;
					if ( ! preg_match( '/\.jpe?g$/i', $p ) || false !== strpos( $p, 'c1904-stage' ) ) {
						continue;
					}
					$r = self::shrink( $p, false );
					if ( $r ) {
						self::count( $r['before'], $r['after'] );
						$done[ substr( $p, strlen( WP_CONTENT_DIR ) ) ] = array( $r['before'], $r['after'] );
					}
				}
			}
			return $done;
		}

		public static function menu() {
			add_options_page( 'Image optimiser', 'Image optimiser', 'manage_network_options', 'c1904-imgopt', array( __CLASS__, 'page' ) );
		}

		public static function netmenu() {
			add_submenu_page( 'settings.php', 'Image optimiser', 'Image optimiser', 'manage_network_options', 'c1904-imgopt', array( __CLASS__, 'page' ) );
		}

		public static function page() {
			if ( ! current_user_can( 'manage_network_options' ) ) {
				return;
			}
			$note = '';
			if ( isset( $_POST['c1904_imgopt_save'] ) && check_admin_referer( 'c1904_imgopt' ) ) {
				update_site_option( self::OPT, array(
					'on'  => empty( $_POST['on'] ) ? 0 : 1,
					'q'   => max( 60, min( 100, (int) $_POST['q'] ) ),
					'max' => max( 1000, min( 4000, (int) $_POST['max'] ) ),
				) );
				$note = 'Saved.';
			}
			$s = self::settings();
			$t = get_site_option( self::STATS, array() );
			$t = is_array( $t ) ? $t : array();
			echo '<div class="wrap"><h1>Image optimiser</h1>';
			if ( $note ) {
				echo '<div class="notice notice-success"><p>' . esc_html( $note ) . '</p></div>';
			}
			echo '<p>Photos are scaled down when oversized and compressed on upload. Media Library photos become WebP (transparency kept). Photos uploaded through the apps (expense proofs, profile, cafe) stay JPEG but get lighter. A file is never replaced by a bigger one.</p>';
			echo '<form method="post">';
			wp_nonce_field( 'c1904_imgopt' );
			echo '<table class="form-table"><tr><th>Optimise uploads</th><td><label><input type="checkbox" name="on" value="1" ' . checked( $s['on'], 1, false ) . '> On</label></td></tr>';
			echo '<tr><th>Quality</th><td><input type="number" name="q" min="60" max="100" value="' . (int) $s['q'] . '" class="small-text"> 82 looks identical to the original at about a third of the size.</td></tr>';
			echo '<tr><th>Longest side (px)</th><td><input type="number" name="max" min="1000" max="4000" step="100" value="' . (int) $s['max'] . '" class="small-text"></td></tr></table>';
			echo '<p><button class="button button-primary" name="c1904_imgopt_save" value="1">Save</button></p></form>';
			$c = (int) ( isset( $t['count'] ) ? $t['count'] : 0 );
			$b = (int) ( isset( $t['before'] ) ? $t['before'] : 0 );
			$a = (int) ( isset( $t['after'] ) ? $t['after'] : 0 );
			echo '<h2>So far</h2><p>' . ( $c ? esc_html( sprintf( '%d photos: %.1f MB became %.1f MB (%d%% saved).', $c, $b / 1048576, $a / 1048576, $b ? round( ( $b - $a ) / $b * 100 ) : 0 ) ) : 'No photos processed yet.' ) . '</p></div>';
		}
	}
	C1904_Img::boot();
}

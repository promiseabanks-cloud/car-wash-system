<?php
/**
 * HR attendance (v0.22.0): workers clock in and out with a live selfie at a random spot.
 *
 * Two sides:
 * - clock.1904solutions.com: the workers' own installable app. No logins: pick your name, go to the spot you are
 *   given, take a live selfie that shows the spot sign and does the gesture. The server stamps the time.
 * - admin.1904solutions.com: the HR desk (role HR; managers, CEO and super admins too): people, spots, review, log.
 *
 * Own tables and own migration (site option c1904_hr_db), so db.php is untouched.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'C1904_CLOCK_DOMAIN' ) ) {
	define( 'C1904_CLOCK_DOMAIN', 'clock.1904solutions.com' );
}
define( 'C1904_HR_DB', 6 );
define( 'C1904_HR_TOKEN_TTL', 900 ); // A spot request is good for 15 minutes.

/* ---------- Setup: tables, role, permission ---------- */

function c1904_is_clock_site() {
	$d = get_blog_details();
	return $d && C1904_CLOCK_DOMAIN === $d->domain;
}

add_action(
	'init',
	function () {
		global $wpdb;
		if ( (int) get_site_option( 'c1904_hr_db', 0 ) >= C1904_HR_DB ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'hr_people' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(120) NOT NULL,
			job VARCHAR(80) NOT NULL DEFAULT '',
			unit VARCHAR(10) NOT NULL DEFAULT 'cafe',
			phone VARCHAR(40) NOT NULL DEFAULT '',
			active TINYINT(1) NOT NULL DEFAULT 1,
			created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			ref_att_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			ref_state VARCHAR(8) NOT NULL DEFAULT 'none',
			min_days TINYINT UNSIGNED NOT NULL DEFAULT 0,
			start_time VARCHAR(5) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY active (active)
		) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'hr_plan' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			person_id BIGINT UNSIGNED NOT NULL,
			plan_date DATE NOT NULL,
			set_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY person_date (person_id, plan_date),
			KEY plan_date (plan_date)
		) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'hr_spots' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			name VARCHAR(80) NOT NULL,
			unit VARCHAR(10) NOT NULL DEFAULT 'both',
			active TINYINT(1) NOT NULL DEFAULT 1,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id)
		) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'hr_attendance' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			person_id BIGINT UNSIGNED NOT NULL,
			person_name VARCHAR(120) NOT NULL DEFAULT '',
			unit VARCHAR(10) NOT NULL DEFAULT 'cafe',
			kind VARCHAR(3) NOT NULL,
			server_time DATETIME NOT NULL,
			work_date DATE NOT NULL,
			spot_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			spot_name VARCHAR(80) NOT NULL DEFAULT '',
			gesture VARCHAR(20) NOT NULL DEFAULT '',
			media_path VARCHAR(255) NOT NULL DEFAULT '',
			media_type VARCHAR(60) NOT NULL DEFAULT '',
			lat DECIMAL(9,6) NULL,
			lng DECIMAL(9,6) NULL,
			accuracy INT NULL,
			device_hash VARCHAR(16) NOT NULL DEFAULT '',
			status VARCHAR(10) NOT NULL DEFAULT 'pending',
			flags VARCHAR(120) NOT NULL DEFAULT '',
			source VARCHAR(10) NOT NULL DEFAULT 'self',
			reviewed_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
			reviewed_at DATETIME NULL,
			review_note VARCHAR(255) NOT NULL DEFAULT '',
			client_uid VARCHAR(40) NOT NULL DEFAULT '',
			received_at DATETIME NULL,
			late_reason VARCHAR(200) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY client_uid (client_uid),
			KEY person_time (person_id, server_time),
			KEY work_date (work_date),
			KEY status (status)
		) $cs;"
		);
		dbDelta(
			'CREATE TABLE ' . c1904_table( 'hr_audit' ) . " (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			action VARCHAR(40) NOT NULL,
			detail VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id)
		) $cs;"
		);
		update_site_option( 'c1904_hr_db', C1904_HR_DB );
	},
	4
);

add_action(
	'init',
	function () {
		if ( ! get_role( 'c1904_hr' ) ) {
			add_role( 'c1904_hr', 'HR', array( 'read' => true, 'c1904_staff' => true, 'c1904_hr_review' => true, 'c1904_expenses' => true ) );
		}
		$hr = get_role( 'c1904_hr' );
		if ( $hr && ! $hr->has_cap( 'c1904_expenses' ) ) {
			$hr->add_cap( 'c1904_expenses' );
		}
	}
);

// Managers, the CEO and super admins can use the HR desk too.
add_filter(
	'user_has_cap',
	function ( $allcaps, $caps, $args, $user ) {
		if ( is_super_admin( $user->ID ) || ! empty( $allcaps['c1904_manage'] ) ) {
			$allcaps['c1904_hr_review'] = true;
		}
		return $allcaps;
	},
	20,
	4
);

/** HR people see the HR desk and nothing about washes, sales or money. */
function c1904_hr_only() {
	return is_user_logged_in() && current_user_can( 'c1904_hr_review' ) && ! current_user_can( 'c1904_manage' ) && ! is_super_admin();
}

function c1904_hr_nav() {
	return array(
		'hr_home'   => array( 'Today', 'chart' ),
		'hr_people' => array( 'People', 'users' ),
		'hr_review' => array( 'Review', 'check' ),
		'expenses'  => array( 'Expenses', 'receipt' ),
	) + ( function_exists( 'c1904_rq_nav_stock' ) && c1904_rq_nav_stock() ? array( 'rq_stock' => c1904_rq_nav_stock() ) : array() ) + array(
		'more'      => array( 'More', 'more' ),
	);
}

/* ---------- Data ---------- */

function c1904_hr_units() {
	return array( 'cafe' => 'Cafe', 'carwash' => 'Car Wash', 'both' => 'Both' );
}

function c1904_hr_gestures() {
	return array(
		'two'    => 'hold up two fingers',
		'thumb'  => 'give a thumbs up',
		'wave'   => 'wave at the camera',
		'three'  => 'hold up three fingers',
		'point'  => 'point at the camera',
	);
}

function c1904_hr_people( $active_only = true ) {
	global $wpdb;
	$t = c1904_table( 'hr_people' );
	return $wpdb->get_results( 'SELECT * FROM ' . $t . ( $active_only ? ' WHERE active = 1' : '' ) . ' ORDER BY name ASC' ); // phpcs:ignore
}

function c1904_hr_person( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'hr_people' ) . ' WHERE id = %d', (int) $id ) ); // phpcs:ignore
}

function c1904_hr_spots( $active_only = true ) {
	global $wpdb;
	return $wpdb->get_results( 'SELECT * FROM ' . c1904_table( 'hr_spots' ) . ( $active_only ? ' WHERE active = 1' : '' ) . ' ORDER BY name ASC' ); // phpcs:ignore
}

function c1904_hr_audit( $action, $detail = '' ) {
	global $wpdb;
	$wpdb->insert(
		c1904_table( 'hr_audit' ),
		array(
			'user_id'    => get_current_user_id(),
			'action'     => substr( $action, 0, 40 ),
			'detail'     => substr( $detail, 0, 255 ),
			'created_at' => c1904_now(),
		)
	);
}

/** The latest counted entry for a person (rejected entries are voided). */
function c1904_hr_last( $person_id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM " . c1904_table( 'hr_attendance' ) . " WHERE person_id = %d AND status <> 'rejected' ORDER BY server_time DESC, id DESC LIMIT 1", (int) $person_id ) ); // phpcs:ignore
}

/** 'in' when the person has an open clock-in, else 'out'. */
function c1904_hr_state( $person_id ) {
	$last = c1904_hr_last( $person_id );
	return ( $last && 'in' === $last->kind ) ? 'in' : 'out';
}

/**
 * Face reference: a worker's first photo clock-in is kept as the reference HR compares later selfies to.
 * No face-matching software. States: none (needs a first scan), pending (HR has not confirmed), set.
 */
function c1904_hr_needs_enrol( $p ) {
	return $p && 'none' === ( $p->ref_state ?? 'none' );
}

/** Call before saving a selfie: adds the 'enrol' flag when this photo will be the reference. */
function c1904_hr_enrol_flag( $p, $mime, &$flags ) {
	if ( c1904_hr_needs_enrol( $p ) && 0 === strpos( (string) $mime, 'image/' ) ) {
		$flags[] = 'enrol';
		return true;
	}
	return false;
}

/** Call after the row is saved. */
function c1904_hr_enrol_save( $p, $att_id ) {
	global $wpdb;
	$wpdb->update( c1904_table( 'hr_people' ), array( 'ref_att_id' => (int) $att_id, 'ref_state' => 'pending' ), array( 'id' => (int) $p->id ) );
}

/** A person with a rejected entry in the last 14 days sends a short video next time. */
function c1904_hr_needs_video( $person_id ) {
	global $wpdb;
	$since = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - 14 * DAY_IN_SECONDS ); // phpcs:ignore
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM " . c1904_table( 'hr_attendance' ) . " WHERE person_id = %d AND status = 'rejected' AND server_time >= %s", (int) $person_id, $since ) ); // phpcs:ignore
}

function c1904_hr_start_time() {
	$v = (string) get_site_option( 'c1904_hr_start', '08:00' );
	return preg_match( '/^\d{2}:\d{2}$/', $v ) ? $v : '08:00';
}

/** When this person is expected: their own time if HR set one, else the default. */
function c1904_hr_person_start( $p ) {
	$v = is_object( $p ) ? (string) $p->start_time : '';
	return preg_match( '/^\d{2}:\d{2}$/', $v ) ? $v : c1904_hr_start_time();
}

function c1904_hr_grace() {
	return max( 0, (int) get_site_option( 'c1904_hr_grace', 15 ) );
}

function c1904_hr_distance( $lat1, $lng1, $lat2, $lng2 ) {
	$r  = 6371000;
	$a  = sin( deg2rad( $lat2 - $lat1 ) / 2 ) ** 2 + cos( deg2rad( $lat1 ) ) * cos( deg2rad( $lat2 ) ) * sin( deg2rad( $lng2 - $lng1 ) / 2 ) ** 2;
	return 2 * $r * asin( min( 1, sqrt( $a ) ) );
}

function c1904_hr_flag_labels() {
	return array(
		'late'          => 'Late',
		'far'           => 'Location far from the facility',
		'no_location'   => 'Location not shared',
		'slow'          => 'Took a long time to send',
		'enrol'         => 'First scan: becomes their face reference',
		'offline'       => 'Sent later: time is from the phone',
		'out_of_order'  => 'Two in a row (a clock-in or out is missing)',
		'phone_clock'   => 'Phone clock looked wrong, time set when received',
		'file_pick'     => 'Photo from the phone camera app (not live)',
		'shared_device' => 'Same phone used by someone else',
		'no_clock_out'  => 'Forgot to clock out',
		'manual'        => 'Entered by a manager',
	);
}

function c1904_hr_flag_html( $flags ) {
	$out = '';
	$lab = c1904_hr_flag_labels();
	foreach ( array_filter( explode( ',', (string) $flags ) ) as $f ) {
		$out .= '<span class="hr-flag">' . esc_html( $lab[ $f ] ?? $f ) . '</span>';
	}
	return $out;
}

/* ---------- Clock site: the workers' app ---------- */

// The clock blog must keep Lagos time like the staff site, or every time shows an hour behind.
add_action(
	'init',
	function () {
		if ( c1904_is_clock_site() && '' === (string) get_option( 'timezone_string' ) ) {
			update_option( 'timezone_string', 'Africa/Lagos' );
			update_option( 'gmt_offset', '' );
		}
	},
	2
);

add_filter(
	'template_include',
	function ( $template ) {
		if ( c1904_is_clock_site() && ! is_feed() && ! is_robots() ) {
			status_header( 200 );
			nocache_headers();
			return C1904_DIR . 'templates/clock.php';
		}
		return $template;
	},
	98
);

add_action(
	'init',
	function () {
		if ( ! c1904_is_clock_site() ) {
			return;
		}
		if ( isset( $_GET['c1904_manifest'] ) ) { // phpcs:ignore
			header( 'Content-Type: application/manifest+json; charset=utf-8' );
			echo wp_json_encode(
				array(
					'id'               => '/',
					'name'             => '1904 Clock',
					'short_name'       => '1904 Clock',
					'description'      => 'Clock in and out at work.',
					'start_url'        => home_url( '/?source=pwa' ),
					'scope'            => home_url( '/' ),
					'display'          => 'standalone',
					'orientation'      => 'portrait',
					'background_color' => '#F5F3EE',
					'theme_color'      => '#0E1B3D',
					'icons'            => array(
						array( 'src' => C1904_URL . 'assets/clock-icon-192.png', 'sizes' => '192x192', 'type' => 'image/png' ),
						array( 'src' => C1904_URL . 'assets/clock-icon-512.png', 'sizes' => '512x512', 'type' => 'image/png' ),
						array( 'src' => C1904_URL . 'assets/clock-icon-maskable.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable' ),
					),
				)
			);
			exit;
		}
		if ( isset( $_GET['c1904_sw'] ) ) { // phpcs:ignore
			header( 'Content-Type: application/javascript; charset=utf-8' );
			header( 'Service-Worker-Allowed: /' );
			header( 'Cache-Control: no-cache' );
			readfile( C1904_DIR . 'assets/clock-sw.js' ); // phpcs:ignore
			exit;
		}
	},
	3
);

function c1904_hr_sign( $payload ) {
	$b = rtrim( strtr( base64_encode( wp_json_encode( $payload ) ), '+/', '-_' ), '=' ); // phpcs:ignore
	return $b . '.' . hash_hmac( 'sha256', $b, wp_salt( 'auth' ) );
}

function c1904_hr_unsign( $token ) {
	$parts = explode( '.', (string) $token );
	if ( 2 !== count( $parts ) || ! hash_equals( hash_hmac( 'sha256', $parts[0], wp_salt( 'auth' ) ), $parts[1] ) ) {
		return null;
	}
	$d = json_decode( base64_decode( strtr( $parts[0], '-_', '+/' ) ), true ); // phpcs:ignore
	return is_array( $d ) ? $d : null;
}

/** Simple per-IP limit so the open clock page cannot be hammered. */
function c1904_hr_rate_ok( $bucket, $max, $window ) {
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) $_SERVER['REMOTE_ADDR'] : '0'; // phpcs:ignore
	$key = 'c1904_hr_rl_' . $bucket . '_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= $max ) {
		return false;
	}
	set_transient( $key, $n + 1, $window );
	return true;
}

add_action(
	'rest_api_init',
	function () {
		$only_clock = function () {
			return c1904_is_clock_site();
		};
		register_rest_route( 'c1904/v1', '/clock/people', array( 'methods' => 'GET', 'permission_callback' => $only_clock, 'callback' => 'c1904_hr_rest_people' ) );
		register_rest_route( 'c1904/v1', '/clock/start', array( 'methods' => 'POST', 'permission_callback' => $only_clock, 'callback' => 'c1904_hr_rest_start' ) );
		register_rest_route( 'c1904/v1', '/clock/offline', array( 'methods' => 'POST', 'permission_callback' => $only_clock, 'callback' => 'c1904_hr_rest_offline' ) );
		register_rest_route( 'c1904/v1', '/clock/history', array( 'methods' => 'GET', 'permission_callback' => $only_clock, 'callback' => 'c1904_hr_rest_history' ) );
		register_rest_route( 'c1904/v1', '/clock/plan', array( 'methods' => array( 'GET', 'POST' ), 'permission_callback' => $only_clock, 'callback' => 'c1904_hr_rest_plan' ) );
		register_rest_route( 'c1904/v1', '/clock/reason', array( 'methods' => 'POST', 'permission_callback' => $only_clock, 'callback' => 'c1904_hr_rest_reason' ) );
		register_rest_route( 'c1904/v1', '/clock/submit', array( 'methods' => 'POST', 'permission_callback' => $only_clock, 'callback' => 'c1904_hr_rest_submit' ) );
	}
);

function c1904_hr_mins( $hhmm ) {
	$a = explode( ':', $hhmm );
	return (int) $a[0] * 60 + (int) ( $a[1] ?? 0 );
}

function c1904_hr_rest_people() {
	$out = array();
	foreach ( c1904_hr_people() as $p ) {
		$last    = c1904_hr_last( $p->id );
		$in      = $last && 'in' === $last->kind;
		$ts      = $in ? strtotime( $last->server_time ) : 0;
		$out[] = array( 'id' => (int) $p->id, 'name' => $p->name, 'job' => $p->job, 'state' => $in ? 'in' : 'out', 'video' => c1904_hr_needs_video( $p->id ), 'enrol' => c1904_hr_needs_enrol( $p ), 'min' => (int) $p->min_days, 'start' => c1904_hr_mins( c1904_hr_person_start( $p ) ), 'cut' => c1904_hr_mins( c1904_hr_person_start( $p ) ) + c1904_hr_grace(), 'since' => $in ? gmdate( 'g:i a', $ts ) . ( gmdate( 'Y-m-d', $ts ) === c1904_today() ? '' : gmdate( ' D j M', $ts ) ) : '' );
	}
	$st  = explode( ':', c1904_hr_start_time() );
	$cut = (int) $st[0] * 60 + (int) $st[1] + c1904_hr_grace();
	return rest_ensure_response( array( 'people' => $out, 'spots' => count( c1904_hr_spots() ), 'cut' => $cut, 'start' => (int) $st[0] * 60 + (int) $st[1] ) );
}

function c1904_hr_rest_start( WP_REST_Request $req ) {
	if ( ! c1904_hr_rate_ok( 'start', 300, 600 ) ) {
		return new WP_Error( 'c1904_rate', 'Too many tries. Wait a few minutes and try again.', array( 'status' => 429 ) );
	}
	$p = c1904_hr_person( (int) $req->get_param( 'person_id' ) );
	if ( ! $p || ! $p->active ) {
		return new WP_Error( 'c1904_person', 'Pick your name from the list.', array( 'status' => 400 ) );
	}
	// No fixed spot: workers take the selfie anywhere in the facility.
	$gk   = array_rand( c1904_hr_gestures() );
	$kind = 'in' === c1904_hr_state( $p->id ) ? 'out' : 'in';
	$vid  = c1904_hr_needs_video( $p->id );
	$tok  = c1904_hr_sign(
		array(
			'p' => (int) $p->id,
			'k' => $kind,
			's' => 0,
			'g' => $gk,
			't' => time(),
			'v' => $vid ? 1 : 0,
			'n' => wp_generate_password( 12, false ),
		)
	);
	return rest_ensure_response(
		array(
			'token'   => $tok,
			'kind'    => $kind,
			'spot'    => '',
			'gesture' => c1904_hr_gestures()[ $gk ],
			'video'   => $vid,
			'enrol'   => c1904_hr_needs_enrol( $p ) && ! $vid,
			'name'    => $p->name,
		)
	);
}

/** One uploads folder for the whole network, so the clock site writes and the admin site reads the same files. */
function c1904_hr_uploads() {
	return rtrim( WP_CONTENT_DIR, '/' ) . '/uploads';
}

function c1904_hr_media_types() {
	return array(
		'image/jpeg'      => 'jpg',
		'image/png'       => 'png',
		'image/webp'      => 'webp',
		'video/webm'      => 'webm',
		'video/mp4'       => 'mp4',
		'video/quicktime' => 'mov',
	);
}

function c1904_hr_rest_submit( WP_REST_Request $req ) {
	global $wpdb;
	if ( ! c1904_hr_rate_ok( 'submit', 200, 600 ) ) {
		return new WP_Error( 'c1904_rate', 'Too many tries. Wait a few minutes and try again.', array( 'status' => 429 ) );
	}
	$d = c1904_hr_unsign( (string) $req->get_param( 'token' ) );
	if ( ! $d || ! empty( $d['x'] ) || time() - (int) $d['t'] > C1904_HR_TOKEN_TTL || time() < (int) $d['t'] ) {
		return new WP_Error( 'c1904_token', 'That request ran out. Start again.', array( 'status' => 400 ) );
	}
	if ( get_transient( 'c1904_hr_used_' . $d['n'] ) ) {
		return new WP_Error( 'c1904_token', 'That selfie was already sent.', array( 'status' => 409 ) );
	}
	$p = c1904_hr_person( (int) $d['p'] );
	if ( ! $p || ! $p->active ) {
		return new WP_Error( 'c1904_person', 'You are not on the list. Ask HR.', array( 'status' => 400 ) );
	}
	// The person may have clocked in elsewhere since the request started.
	$kind = 'in' === c1904_hr_state( $p->id ) ? 'out' : 'in';
	if ( $kind !== $d['k'] ) {
		return new WP_Error( 'c1904_state', 'Your status changed. Start again.', array( 'status' => 409 ) );
	}
	$files = $req->get_file_params();
	$f     = $files['media'] ?? null;
	if ( ! $f || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
		return new WP_Error( 'c1904_media', 'The selfie did not upload. Try again.', array( 'status' => 400 ) );
	}
	$fi   = new finfo( FILEINFO_MIME_TYPE );
	$mime = (string) $fi->file( $f['tmp_name'] );
	$mime = preg_replace( '/;.*$/', '', $mime );
	if ( 'video/x-matroska' === $mime ) {
		$mime = 'video/webm'; // MediaRecorder webm is sniffed as matroska by some builds.
	}
	$types = c1904_hr_media_types();
	if ( ! isset( $types[ $mime ] ) ) {
		return new WP_Error( 'c1904_media', 'Send a photo taken with the camera.', array( 'status' => 400 ) );
	}
	$is_video = 0 === strpos( $mime, 'video/' );
	if ( ! empty( $d['v'] ) && ! $is_video ) {
		return new WP_Error( 'c1904_media', 'Please record a short video this time.', array( 'status' => 400 ) );
	}
	if ( (int) $f['size'] > ( $is_video ? 25 * MB_IN_BYTES : 4 * MB_IN_BYTES ) ) {
		return new WP_Error( 'c1904_media', 'That file is too big.', array( 'status' => 413 ) );
	}
	$base = c1904_hr_uploads();
	$sub  = '1904-clock/' . current_time( 'Y/m' );
	$dir  = $base . '/' . $sub;
	wp_mkdir_p( $dir );
	$root = $base . '/1904-clock';
	if ( ! file_exists( $root . '/.htaccess' ) ) {
		file_put_contents( $root . '/.htaccess', "# 1904: private selfies, served only through the HR desk.\nRequire all denied\n" ); // phpcs:ignore
		file_put_contents( $root . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
	}
	$name = current_time( 'Ymd-His' ) . '-' . (int) $p->id . '-' . wp_generate_password( 12, false ) . '.' . $types[ $mime ];
	if ( ! move_uploaded_file( $f['tmp_name'], $dir . '/' . $name ) ) {
		return new WP_Error( 'c1904_media', 'Could not save the selfie. Try again.', array( 'status' => 500 ) );
	}
	// Flags.
	$flags = array();
	$now   = current_time( 'timestamp' ); // phpcs:ignore
	if ( 'in' === $kind ) {
		$limit = strtotime( current_time( 'Y-m-d' ) . ' ' . c1904_hr_person_start( $p ) ) + c1904_hr_grace() * 60;
		if ( $now > $limit ) {
			$flags[] = 'late';
		}
	}
	if ( time() - (int) $d['t'] > 600 ) {
		$flags[] = 'slow';
	}
	if ( $req->get_param( 'fallback' ) ) {
		$flags[] = 'file_pick';
	}
	$lat = $req->get_param( 'lat' );
	$lng = $req->get_param( 'lng' );
	$acc = $req->get_param( 'acc' );
	$hl  = (float) get_site_option( 'c1904_hr_geo_lat', 0 );
	$hg  = (float) get_site_option( 'c1904_hr_geo_lng', 0 );
	$hr  = (int) get_site_option( 'c1904_hr_geo_radius', 0 );
	if ( $hr > 0 && $hl && $hg ) {
		if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
			$gap = c1904_hr_distance( (float) $lat, (float) $lng, $hl, $hg );
			if ( $gap > $hr + min( 200, max( 0, (int) $acc ) ) ) {
				$flags[] = 'far';
			}
		} else {
			$flags[] = 'no_location';
		}
	}
	$dev = preg_replace( '/[^a-zA-Z0-9\-]/', '', (string) $req->get_param( 'device' ) );
	$dh  = $dev ? substr( sha1( $dev . wp_salt( 'auth' ) ), 0, 16 ) : '';
	if ( $dh ) {
		$since = gmdate( 'Y-m-d H:i:s', $now - 20 * MINUTE_IN_SECONDS );
		$other = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . c1904_table( 'hr_attendance' ) . " WHERE device_hash = %s AND person_id <> %d AND server_time >= %s", $dh, (int) $p->id, $since ) ); // phpcs:ignore
		if ( $other ) {
			$flags[] = 'shared_device';
		}
	}
	$enrol = c1904_hr_enrol_flag( $p, $mime, $flags );
	$wpdb->insert(
		c1904_table( 'hr_attendance' ),
		array(
			'person_id'   => (int) $p->id,
			'person_name' => $p->name,
			'unit'        => $p->unit,
			'kind'        => $kind,
			'server_time' => c1904_now(),
			'work_date'   => c1904_today(),
			'spot_id'     => (int) $d['s'],
			'spot_name'   => (string) ( $wpdb->get_var( $wpdb->prepare( 'SELECT name FROM ' . c1904_table( 'hr_spots' ) . ' WHERE id = %d', (int) $d['s'] ) ) ), // phpcs:ignore
			'gesture'     => substr( (string) $d['g'], 0, 20 ),
			'media_path'  => $sub . '/' . $name,
			'media_type'  => $mime,
			'lat'         => is_numeric( $lat ) ? round( (float) $lat, 6 ) : null,
			'lng'         => is_numeric( $lng ) ? round( (float) $lng, 6 ) : null,
			'accuracy'    => is_numeric( $acc ) ? (int) $acc : null,
			'device_hash' => $dh,
			'status'      => 'pending',
			'flags'       => implode( ',', $flags ),
			'source'      => 'self',
			'late_reason' => in_array( 'late', $flags, true ) ? c1904_hr_clean_reason( $req->get_param( 'reason' ) ) : '',
		)
	);
	$new_id = (int) $wpdb->insert_id;
	if ( $enrol ) {
		c1904_hr_enrol_save( $p, $new_id );
	}
	if ( in_array( 'late', $flags, true ) ) {
		c1904_hr_notify_late( $new_id );
	}
	set_transient( 'c1904_hr_used_' . $d['n'], 1, HOUR_IN_SECONDS );
	return rest_ensure_response(
		array(
			'ok'   => true,
			'kind' => $kind,
			'time' => current_time( 'g:i a' ),
			'name' => $p->name,
			'ht'   => c1904_hr_history_token( $p->id ),
			'late' => in_array( 'late', $flags, true ),
			'rt'   => in_array( 'late', $flags, true ) && '' === c1904_hr_clean_reason( $req->get_param( 'reason' ) ) ? c1904_hr_reason_token( $new_id ) : '',
		)
	);
}

/**
 * A clock-in or clock-out that was made with no signal and is sent later.
 * The phone says when it happened, so HR sees the entry flagged "sent later". Safe to send twice (client_uid).
 */
function c1904_hr_rest_offline( WP_REST_Request $req ) {
	global $wpdb;
	if ( ! c1904_hr_rate_ok( 'offline', 300, 600 ) ) {
		return new WP_Error( 'c1904_rate', 'Too many tries. Wait a few minutes and try again.', array( 'status' => 429 ) );
	}
	$t   = c1904_table( 'hr_attendance' );
	$uid = preg_replace( '/[^a-zA-Z0-9\-]/', '', (string) $req->get_param( 'uid' ) );
	if ( strlen( $uid ) < 8 || strlen( $uid ) > 40 ) {
		return new WP_Error( 'c1904_bad', 'That entry is not valid.', array( 'status' => 400 ) );
	}
	$dupe = $wpdb->get_row( $wpdb->prepare( "SELECT kind, person_name, server_time FROM $t WHERE client_uid = %s LIMIT 1", $uid ) ); // phpcs:ignore
	if ( $dupe ) { // Already received: tell the phone it can forget it.
		return rest_ensure_response( array( 'ok' => true, 'dupe' => true, 'kind' => $dupe->kind, 'name' => $dupe->person_name, 'time' => mysql2date( 'g:i a', $dupe->server_time ) ) );
	}
	$p = c1904_hr_person( (int) $req->get_param( 'person_id' ) );
	if ( ! $p || ! $p->active ) {
		return new WP_Error( 'c1904_person', 'This person is not on the list any more. Ask HR.', array( 'status' => 400 ) );
	}
	$kind = 'out' === $req->get_param( 'kind' ) ? 'out' : 'in';
	$gk   = sanitize_text_field( (string) $req->get_param( 'gesture' ) );
	$files = $req->get_file_params();
	$f     = $files['media'] ?? null;
	if ( ! $f || UPLOAD_ERR_OK !== (int) $f['error'] || ! is_uploaded_file( $f['tmp_name'] ) ) {
		return new WP_Error( 'c1904_media', 'The selfie did not upload. Try again.', array( 'status' => 500 ) );
	}
	$fi   = new finfo( FILEINFO_MIME_TYPE );
	$mime = preg_replace( '/;.*$/', '', (string) $fi->file( $f['tmp_name'] ) );
	if ( 'video/x-matroska' === $mime ) {
		$mime = 'video/webm';
	}
	$types = c1904_hr_media_types();
	if ( ! isset( $types[ $mime ] ) ) {
		return new WP_Error( 'c1904_media', 'That file is not a photo or video.', array( 'status' => 400 ) );
	}
	$is_video = 0 === strpos( $mime, 'video/' );
	if ( (int) $f['size'] > ( $is_video ? 25 * MB_IN_BYTES : 4 * MB_IN_BYTES ) ) {
		return new WP_Error( 'c1904_media', 'That file is too big.', array( 'status' => 413 ) );
	}
	// When it happened: the phone's time, unless that is in the future or very old.
	$flags   = array( 'offline' );
	$claimed = (int) $req->get_param( 'claimed' );
	$real    = time();
	if ( $claimed <= 0 || $claimed > $real + 300 || $claimed < $real - 7 * DAY_IN_SECONDS ) {
		$claimed = $real;
		$flags[] = 'phone_clock';
	}
	$stamp = wp_date( 'Y-m-d H:i:s', $claimed );
	$day   = wp_date( 'Y-m-d', $claimed );
	// What came just before this entry for this person?
	$prev = $wpdb->get_var( $wpdb->prepare( "SELECT kind FROM $t WHERE person_id = %d AND status <> 'rejected' AND server_time <= %s ORDER BY server_time DESC, id DESC LIMIT 1", (int) $p->id, $stamp ) ); // phpcs:ignore
	if ( ( 'in' === $kind && 'in' === $prev ) || ( 'out' === $kind && 'out' === $prev ) || ( 'out' === $kind && ! $prev ) ) {
		$flags[] = 'out_of_order';
	}
	$base = c1904_hr_uploads();
	$sub  = '1904-clock/' . wp_date( 'Y/m', $claimed );
	$dir  = $base . '/' . $sub;
	wp_mkdir_p( $dir );
	$root = $base . '/1904-clock';
	if ( ! file_exists( $root . '/.htaccess' ) ) {
		file_put_contents( $root . '/.htaccess', "# 1904: private selfies, served only through the HR desk.\nRequire all denied\n" ); // phpcs:ignore
		file_put_contents( $root . '/index.php', "<?php\n// Silence.\n" ); // phpcs:ignore
	}
	$name = wp_date( 'Ymd-His', $claimed ) . '-' . (int) $p->id . '-' . wp_generate_password( 12, false ) . '.' . $types[ $mime ];
	if ( ! move_uploaded_file( $f['tmp_name'], $dir . '/' . $name ) ) {
		return new WP_Error( 'c1904_media', 'Could not save the selfie. Try again.', array( 'status' => 500 ) );
	}
	if ( 'in' === $kind && strtotime( $stamp ) > strtotime( $day . ' ' . c1904_hr_person_start( $p ) ) + c1904_hr_grace() * 60 ) {
		$flags[] = 'late';
	}
	if ( $req->get_param( 'fallback' ) ) {
		$flags[] = 'file_pick';
	}
	$lat = $req->get_param( 'lat' );
	$lng = $req->get_param( 'lng' );
	$acc = $req->get_param( 'acc' );
	$hr  = (int) get_site_option( 'c1904_hr_geo_radius', 0 );
	$hl  = (float) get_site_option( 'c1904_hr_geo_lat', 0 );
	$hg  = (float) get_site_option( 'c1904_hr_geo_lng', 0 );
	if ( $hr > 0 && $hl && $hg ) {
		if ( is_numeric( $lat ) && is_numeric( $lng ) ) {
			if ( c1904_hr_distance( (float) $lat, (float) $lng, $hl, $hg ) > $hr + min( 200, max( 0, (int) $acc ) ) ) {
				$flags[] = 'far';
			}
		} else {
			$flags[] = 'no_location';
		}
	}
	$dev = preg_replace( '/[^a-zA-Z0-9\-]/', '', (string) $req->get_param( 'device' ) );
	$dh  = $dev ? substr( sha1( $dev . wp_salt( 'auth' ) ), 0, 16 ) : '';
	if ( $dh ) {
		$other = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE device_hash = %s AND person_id <> %d AND server_time BETWEEN %s AND %s", $dh, (int) $p->id, wp_date( 'Y-m-d H:i:s', $claimed - 20 * MINUTE_IN_SECONDS ), $stamp ) ); // phpcs:ignore
		if ( $other ) {
			$flags[] = 'shared_device';
		}
	}
	$enrol = c1904_hr_enrol_flag( $p, $mime, $flags );
	$wpdb->insert(
		$t,
		array(
			'person_id'   => (int) $p->id,
			'person_name' => $p->name,
			'unit'        => $p->unit,
			'kind'        => $kind,
			'server_time' => $stamp,
			'work_date'   => $day,
			'spot_id'     => 0,
			'spot_name'   => '',
			'gesture'     => substr( $gk, 0, 20 ),
			'media_path'  => $sub . '/' . $name,
			'media_type'  => $mime,
			'lat'         => is_numeric( $lat ) ? round( (float) $lat, 6 ) : null,
			'lng'         => is_numeric( $lng ) ? round( (float) $lng, 6 ) : null,
			'accuracy'    => is_numeric( $acc ) ? (int) $acc : null,
			'device_hash' => $dh,
			'status'      => 'pending',
			'flags'       => implode( ',', $flags ),
			'source'      => 'self',
			'client_uid'  => $uid,
			'received_at' => c1904_now(),
			'late_reason' => in_array( 'late', $flags, true ) ? c1904_hr_clean_reason( $req->get_param( 'reason' ) ) : '',
		)
	);
	$new_id = (int) $wpdb->insert_id;
	if ( $enrol ) {
		c1904_hr_enrol_save( $p, $new_id );
	}
	if ( in_array( 'late', $flags, true ) ) {
		c1904_hr_notify_late( $new_id );
	}
	return rest_ensure_response(
		array(
			'ok'   => true,
			'kind' => $kind,
			'time' => mysql2date( 'g:i a', $stamp ),
			'name' => $p->name,
			'ht'   => c1904_hr_history_token( $p->id ),
		)
	);
}


/* ---------- A worker's own hours (week or month) ---------- */

/** A phone gets this after it sends a clock-in, so only that phone can open that worker's history. */
function c1904_hr_clean_reason( $v ) {
	return mb_substr( trim( sanitize_text_field( (string) $v ) ), 0, 200 );
}

/** Who hears about a late arrival: HR logins, the CEO and super admins. */
function c1904_hr_late_watchers() {
	$to   = array(); // HR people only (Promise 2026-12-09): no CEO or super admin copies.
	$site = get_blog_id_from_url( C1904_STAFF_DOMAIN );
	foreach ( get_users( array( 'blog_id' => $site ? $site : get_current_blog_id(), 'role' => 'c1904_hr' ) ) as $u ) {
		$to[] = $u->user_email;
	}
	return array_values( array_unique( array_filter( $to ) ) );
}

function c1904_hr_notify_late( $att_id ) {
	global $wpdb;
	$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'hr_attendance' ) . ' WHERE id = %d', (int) $att_id ) ); // phpcs:ignore
	if ( ! $r || false === strpos( (string) $r->flags, 'late' ) ) {
		return;
	}
	$to = c1904_hr_late_watchers();
	if ( ! $to ) {
		return;
	}
	$when = mysql2date( 'g:i a', $r->server_time );
	$rows = array(
		'Worker'       => $r->person_name,
		'Clocked in'   => $when . ', ' . mysql2date( 'D j M', $r->work_date . ' 12:00:00' ),
		'Work starts'  => date( 'g:i a', strtotime( $r->work_date . ' ' . c1904_hr_person_start( c1904_hr_person( $r->person_id ) ) ) ) . ' (' . c1904_hr_grace() . ' minutes grace)',
		'Reason given' => '' !== $r->late_reason ? $r->late_reason : 'None yet',
	);
	c1904_send_email(
		$to,
		sprintf( 'Late: %s clocked in at %s', $r->person_name, $when ),
		array(
			'title'     => esc_html( $r->person_name ) . ' is late.',
			'eyebrow'   => '1904 HR',
			'tone'      => 'coral',
			'preheader' => $r->person_name . ' clocked in at ' . $when . '.',
			'intro'     => '<p style="margin:0">' . esc_html( $r->person_name ) . ' clocked in after the grace period.</p>',
			'body'      => c1904_email_rows( $rows ),
			'cta'       => array( 'Open HR', c1904_staff_url( '/' ) ),
		)
	);
}

function c1904_hr_reason_token( $att_id ) {
	return c1904_hr_sign( array( 'x' => 'reason', 'a' => (int) $att_id, 't' => time() ) );
}

function c1904_hr_rest_reason( WP_REST_Request $req ) {
	global $wpdb;
	if ( ! c1904_hr_rate_ok( 'reason', 60, 600 ) ) {
		return new WP_Error( 'c1904_rate', 'Too many tries. Wait a few minutes and try again.', array( 'status' => 429 ) );
	}
	$d      = c1904_hr_unsign( (string) $req->get_param( 'rt' ) );
	$reason = c1904_hr_clean_reason( $req->get_param( 'reason' ) );
	if ( ! $d || 'reason' !== ( $d['x'] ?? '' ) || time() - (int) $d['t'] > 2 * HOUR_IN_SECONDS ) {
		return new WP_Error( 'c1904_reason', 'This took too long. Tell HR why you were late.', array( 'status' => 403 ) );
	}
	if ( '' === $reason ) {
		return new WP_Error( 'c1904_reason', 'Say why you were late.', array( 'status' => 400 ) );
	}
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . c1904_table( 'hr_attendance' ) . " SET late_reason = %s WHERE id = %d AND late_reason = '' AND flags LIKE %s", $reason, (int) $d['a'], '%late%' ) ); // phpcs:ignore
	return rest_ensure_response( array( 'ok' => true ) );
}

/** Monday and Sunday of the current week. */
function c1904_hr_week_range() {
	$mon = gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( c1904_today() ) ) );
	return array( $mon, gmdate( 'Y-m-d', strtotime( $mon . ' +6 day' ) ) );
}

/** Days worked so far this week and days still planned for the rest of it. */
function c1904_hr_week_stats( $person_id ) {
	global $wpdb;
	list( $mon, $sun ) = c1904_hr_week_range();
	$done    = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT work_date) FROM ' . c1904_table( 'hr_attendance' ) . " WHERE person_id = %d AND kind = 'in' AND status <> 'rejected' AND work_date BETWEEN %s AND %s", (int) $person_id, $mon, $sun ) ); // phpcs:ignore
	$planned = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . c1904_table( 'hr_plan' ) . ' WHERE person_id = %d AND plan_date > %s AND plan_date <= %s', (int) $person_id, c1904_today(), $sun ) ); // phpcs:ignore
	return array( 'done' => $done, 'planned' => $planned );
}

function c1904_hr_plan_payload( $p ) {
	global $wpdb;
	$today  = c1904_today();
	$picked = $wpdb->get_col( $wpdb->prepare( 'SELECT plan_date FROM ' . c1904_table( 'hr_plan' ) . ' WHERE person_id = %d AND plan_date > %s', (int) $p->id, $today ) ); // phpcs:ignore
	$days   = array();
	for ( $i = 1; $i <= 7; $i++ ) {
		$d      = gmdate( 'Y-m-d', strtotime( $today . " +$i day" ) );
		$days[] = array( 'd' => $d, 'label' => 1 === $i ? 'Tomorrow' : gmdate( 'D j M', strtotime( $d ) ), 'picked' => in_array( $d, $picked, true ) );
	}
	$st = c1904_hr_week_stats( $p->id );
	return array( 'name' => $p->name, 'min' => (int) $p->min_days, 'done' => $st['done'], 'planned' => $st['planned'], 'days' => $days );
}

function c1904_hr_rest_plan( WP_REST_Request $req ) {
	global $wpdb;
	if ( ! c1904_hr_rate_ok( 'plan', 120, 600 ) ) {
		return new WP_Error( 'c1904_rate', 'Too many tries. Wait a few minutes and try again.', array( 'status' => 429 ) );
	}
	$d = c1904_hr_unsign( (string) $req->get_param( 'ht' ) );
	if ( ! $d || 'hist' !== ( $d['x'] ?? '' ) || time() - (int) $d['t'] > 150 * DAY_IN_SECONDS ) {
		return new WP_Error( 'c1904_hist', 'Clock in once on this phone to plan your days.', array( 'status' => 403 ) );
	}
	$p = c1904_hr_person( (int) $d['p'] );
	if ( ! $p || ! $p->active ) {
		return new WP_Error( 'c1904_hist', 'You are not on the list.', array( 'status' => 403 ) );
	}
	if ( 'POST' === $req->get_method() ) {
		$today = c1904_today();
		$ok    = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$ok[] = gmdate( 'Y-m-d', strtotime( $today . " +$i day" ) );
		}
		$want = array_values( array_intersect( $ok, array_map( 'sanitize_text_field', (array) $req->get_param( 'dates' ) ) ) );
		$wpdb->query( 'DELETE FROM ' . c1904_table( 'hr_plan' ) . ' WHERE person_id = ' . (int) $p->id . " AND plan_date IN ('" . implode( "','", $ok ) . "')" ); // phpcs:ignore
		foreach ( $want as $w ) {
			$wpdb->insert( c1904_table( 'hr_plan' ), array( 'person_id' => (int) $p->id, 'plan_date' => $w, 'set_at' => c1904_now() ) );
		}
	}
	return rest_ensure_response( c1904_hr_plan_payload( $p ) );
}

function c1904_hr_history_token( $person_id ) {
	return c1904_hr_sign( array( 'x' => 'hist', 'p' => (int) $person_id, 't' => time() ) );
}

function c1904_hr_rest_history( WP_REST_Request $req ) {
	global $wpdb;
	if ( ! c1904_hr_rate_ok( 'hist', 120, 600 ) ) {
		return new WP_Error( 'c1904_rate', 'Too many tries. Wait a few minutes and try again.', array( 'status' => 429 ) );
	}
	$d = c1904_hr_unsign( (string) $req->get_param( 'ht' ) );
	if ( ! $d || 'hist' !== ( $d['x'] ?? '' ) || time() - (int) $d['t'] > 150 * DAY_IN_SECONDS ) {
		return new WP_Error( 'c1904_hist', 'Clock in once on this phone to see your hours.', array( 'status' => 403 ) );
	}
	$p = c1904_hr_person( (int) $d['p'] );
	if ( ! $p || ! $p->active ) {
		return new WP_Error( 'c1904_hist', 'You are not on the list.', array( 'status' => 403 ) );
	}
	$range  = 'month' === $req->get_param( 'range' ) ? 'month' : 'week';
	$offset = max( -24, min( 0, (int) $req->get_param( 'offset' ) ) );
	$today  = c1904_today();
	if ( 'month' === $range ) {
		$first = gmdate( 'Y-m-01', strtotime( $today . ' ' . $offset . ' month' ) );
		$last  = gmdate( 'Y-m-t', strtotime( $first ) );
		$label = gmdate( 'F Y', strtotime( $first ) );
	} else {
		$mon   = gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $today ) ) );
		$first = gmdate( 'Y-m-d', strtotime( $mon . ' ' . ( $offset * 7 ) . ' day' ) );
		$last  = gmdate( 'Y-m-d', strtotime( $first . ' +6 day' ) );
		$label = gmdate( 'j M', strtotime( $first ) ) . ' to ' . gmdate( 'j M Y', strtotime( $last ) );
	}
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT kind, server_time, work_date, status, flags FROM ' . c1904_table( 'hr_attendance' ) . " WHERE person_id = %d AND work_date BETWEEN %s AND %s AND status <> 'rejected' ORDER BY server_time ASC, id ASC", (int) $p->id, $first, $last ) ); // phpcs:ignore
	$by = array();
	foreach ( $rows as $r ) {
		$by[ $r->work_date ][] = $r;
	}
	$days  = array();
	$tot_s = 0;
	$late  = 0;
	foreach ( $by as $date => $list ) {
		$open = null;
		$sec  = 0;
		$in1  = '';
		$out1 = '';
		$fl   = array();
		$pend = false;
		foreach ( $list as $r ) {
			$ts = strtotime( $r->server_time );
			if ( 'pending' === $r->status ) {
				$pend = true;
			}
			foreach ( array_filter( explode( ',', (string) $r->flags ) ) as $f ) {
				$fl[ $f ] = 1;
			}
			if ( 'in' === $r->kind ) {
				if ( null === $open ) {
					$open = $ts;
				}
				if ( '' === $in1 ) {
					$in1 = gmdate( 'g:i a', $ts );
				}
			} elseif ( null !== $open ) {
				$sec  += max( 0, $ts - $open );
				$open  = null;
				$out1  = gmdate( 'g:i a', $ts );
			}
		}
		$tot_s += $sec;
		if ( isset( $fl['late'] ) ) {
			$late++;
		}
		$days[] = array(
			'd'       => $date,
			'label'   => gmdate( 'D j M', strtotime( $date ) ),
			'in'      => $in1,
			'out'     => $out1,
			'mins'    => (int) round( $sec / 60 ),
			'open'    => null !== $open,
			'late'    => isset( $fl['late'] ),
			'pending' => $pend,
			'forgot'  => isset( $fl['no_clock_out'] ),
		);
	}
	usort(
		$days,
		function ( $a, $b ) {
			return strcmp( $b['d'], $a['d'] );
		}
	);
	return rest_ensure_response(
		array(
			'name'   => $p->name,
			'range'  => $range,
			'offset' => $offset,
			'label'  => $label,
			'older'  => $offset > -24,
			'days'   => $days,
			'totals' => array( 'days' => count( $days ), 'mins' => (int) round( $tot_s / 60 ), 'late' => $late ),
		)
	);
}

/* ---------- HR desk: actions ---------- */

function c1904_hr_link( $screen, $args = array() ) {
	return c1904_staff_link( $screen, $args );
}

add_action(
	'init',
	function () {
		if ( ! c1904_is_staff_site() || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['c1904_hr_action'] ) ) { // phpcs:ignore
			return;
		}
		if ( ! is_user_logged_in() || ! current_user_can( 'c1904_hr_review' ) || ! wp_verify_nonce( (string) ( $_POST['_c1904_hr'] ?? '' ), 'c1904_hr' ) ) { // phpcs:ignore
			c1904_redirect_with( c1904_staff_url( '/' ), 'That did not go through. Please try again.', true );
		}
		global $wpdb;
		$post   = wp_unslash( $_POST ); // phpcs:ignore
		$action = sanitize_key( $post['c1904_hr_action'] );
		$back   = remove_query_arg( array( 'c1904_msg', 'c1904_err' ), c1904_back_url( c1904_hr_link( 'hr_home' ) ) );
		$me     = get_current_user_id();

		if ( 'add_person' === $action ) {
			$name = sanitize_text_field( $post['name'] ?? '' );
			$unit = sanitize_key( $post['unit'] ?? 'cafe' );
			if ( '' === $name ) {
				c1904_redirect_with( $back, 'Enter the worker\'s name.', true );
			}
			$exists = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . c1904_table( 'hr_people' ) . ' WHERE active = 1 AND LOWER(name) = LOWER(%s)', $name ) ); // phpcs:ignore
			if ( $exists ) {
				c1904_redirect_with( $back, $name . ' is already on the list.', true );
			}
			$wpdb->insert(
				c1904_table( 'hr_people' ),
				array(
					'name'       => $name,
					'job'        => sanitize_text_field( $post['job'] ?? '' ),
					'unit'       => isset( c1904_hr_units()[ $unit ] ) ? $unit : 'cafe',
					'phone'      => sanitize_text_field( $post['phone'] ?? '' ),
					'start_time' => preg_match( '/^\d{2}:\d{2}$/', (string) ( $post['start_time'] ?? '' ) ) ? $post['start_time'] : '',
					'active'     => 1,
					'created_by' => $me,
					'created_at' => c1904_now(),
				)
			);
			c1904_hr_audit( 'person added', $name );
			c1904_redirect_with( $back, $name . ' is on the list. They can now clock in.' );
		}
		if ( 'set_start' === $action ) {
			$p = c1904_hr_person( (int) ( $post['id'] ?? 0 ) );
			if ( $p ) {
				$v = preg_match( '/^\d{2}:\d{2}$/', (string) ( $post['start_time'] ?? '' ) ) ? $post['start_time'] : '';
				$wpdb->update( c1904_table( 'hr_people' ), array( 'start_time' => $v ), array( 'id' => (int) $p->id ) );
				c1904_hr_audit( 'start time', $p->name . ' ' . ( $v ? $v : 'default' ) );
				c1904_redirect_with( $back, $p->name . ( $v ? ' is expected at ' . date( 'g:i a', strtotime( $v ) ) . '.' : ' now uses the default start time.' ) );
			}
			c1904_redirect_with( $back, 'Could not find that person.', true );
		}
		if ( 'set_min_days' === $action ) {
			$p = c1904_hr_person( (int) ( $post['id'] ?? 0 ) );
			if ( $p ) {
				$n = max( 0, min( 7, (int) ( $post['min_days'] ?? 0 ) ) );
				$wpdb->update( c1904_table( 'hr_people' ), array( 'min_days' => $n ), array( 'id' => (int) $p->id ) );
				c1904_hr_audit( 'minimum days set', $p->name . ' = ' . $n );
				c1904_redirect_with( $back, $p->name . ( $n ? ' should work at least ' . $n . ' days a week.' : ' has no weekly minimum.' ) );
			}
			c1904_redirect_with( $back, 'Could not find that person.', true );
		}
		if ( 'remove_person' === $action ) {
			$p = c1904_hr_person( (int) ( $post['id'] ?? 0 ) );
			if ( $p ) {
				$wpdb->update( c1904_table( 'hr_people' ), array( 'active' => 0 ), array( 'id' => (int) $p->id ) );
				c1904_hr_audit( 'person removed', $p->name );
				c1904_redirect_with( $back, $p->name . ' was removed from the clock list. Past records stay.' );
			}
			c1904_redirect_with( $back, 'Could not find that person.', true );
		}
		if ( 'rescan_person' === $action ) {
			$p = c1904_hr_person( (int) ( $post['id'] ?? 0 ) );
			if ( $p ) {
				$wpdb->update( c1904_table( 'hr_people' ), array( 'ref_att_id' => 0, 'ref_state' => 'none' ), array( 'id' => (int) $p->id ) );
				c1904_hr_audit( 'face reference reset', $p->name );
				c1904_redirect_with( $back, $p->name . '\'s next clock-in will be saved as their new face reference.' );
			}
			c1904_redirect_with( $back, 'Could not find that person.', true );
		}
		if ( 'add_spot' === $action ) {
			$name = sanitize_text_field( $post['name'] ?? '' );
			$unit = sanitize_key( $post['unit'] ?? 'both' );
			if ( '' === $name ) {
				c1904_redirect_with( $back, 'Give the spot a name, like Back yard.', true );
			}
			$wpdb->insert( c1904_table( 'hr_spots' ), array( 'name' => $name, 'unit' => isset( c1904_hr_units()[ $unit ] ) ? $unit : 'both', 'active' => 1, 'created_at' => c1904_now() ) );
			c1904_hr_audit( 'spot added', $name );
			c1904_redirect_with( $back, $name . ' is now a clock-in spot. Print its sign and put it up.' );
		}
		if ( 'remove_spot' === $action ) {
			$wpdb->update( c1904_table( 'hr_spots' ), array( 'active' => 0 ), array( 'id' => (int) ( $post['id'] ?? 0 ) ) );
			c1904_hr_audit( 'spot removed', '#' . (int) ( $post['id'] ?? 0 ) );
			c1904_redirect_with( $back, 'Spot removed.' );
		}
		if ( 'save_rules' === $action ) {
			$start = preg_match( '/^\d{2}:\d{2}$/', (string) ( $post['start'] ?? '' ) ) ? $post['start'] : '08:00';
			update_site_option( 'c1904_hr_start', $start );
			update_site_option( 'c1904_hr_grace', max( 0, min( 120, (int) ( $post['grace'] ?? 15 ) ) ) );
			update_site_option( 'c1904_hr_keep_days', max( 7, min( 365, (int) ( $post['keep'] ?? 60 ) ) ) );
			update_site_option( 'c1904_hr_geo_lat', is_numeric( $post['lat'] ?? '' ) ? (float) $post['lat'] : 0 );
			update_site_option( 'c1904_hr_geo_lng', is_numeric( $post['lng'] ?? '' ) ? (float) $post['lng'] : 0 );
			update_site_option( 'c1904_hr_geo_radius', max( 0, (int) ( $post['radius'] ?? 0 ) ) );
			c1904_hr_audit( 'rules saved', 'start ' . $start );
			c1904_redirect_with( $back, 'Saved.' );
		}
		if ( in_array( $action, array( 'approve', 'reject', 'approve_clean' ), true ) ) {
			$t = c1904_table( 'hr_attendance' );
			if ( 'approve_clean' === $action ) {
				$n = (int) $wpdb->query( $wpdb->prepare( "UPDATE $t SET status = 'approved', reviewed_by = %d, reviewed_at = %s WHERE status = 'pending' AND flags = ''", $me, c1904_now() ) ); // phpcs:ignore
				c1904_hr_audit( 'approved clean', $n . ' entries' );
				c1904_redirect_with( $back, $n . ' clean ' . ( 1 === $n ? 'entry' : 'entries' ) . ' approved.' );
			}
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", (int) ( $post['id'] ?? 0 ) ) ); // phpcs:ignore
			if ( ! $row ) {
				c1904_redirect_with( $back, 'Could not find that entry.', true );
			}
			if ( 'reject' === $action ) {
				$note = sanitize_text_field( $post['note'] ?? '' );
				if ( '' === $note ) {
					c1904_redirect_with( $back, 'Say why you are rejecting it. The worker is not shown the reason, but it is kept.', true );
				}
				$wpdb->update( $t, array( 'status' => 'rejected', 'reviewed_by' => $me, 'reviewed_at' => c1904_now(), 'review_note' => $note ), array( 'id' => (int) $row->id ) );
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . c1904_table( 'hr_people' ) . " SET ref_att_id = 0, ref_state = 'none' WHERE id = %d AND ref_att_id = %d", (int) $row->person_id, (int) $row->id ) ); // phpcs:ignore
				c1904_hr_audit( 'rejected', $row->person_name . ' ' . $row->kind . ' #' . $row->id . ': ' . $note );
				c1904_redirect_with( $back, $row->person_name . '\'s ' . ( 'in' === $row->kind ? 'clock-in' : 'clock-out' ) . ' was voided. Their next one asks for a short video.' );
			}
			$wpdb->update( $t, array( 'status' => 'approved', 'reviewed_by' => $me, 'reviewed_at' => c1904_now() ), array( 'id' => (int) $row->id ) );
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . c1904_table( 'hr_people' ) . " SET ref_state = 'set' WHERE id = %d AND ref_att_id = %d", (int) $row->person_id, (int) $row->id ) ); // phpcs:ignore
			c1904_hr_audit( 'approved', $row->person_name . ' ' . $row->kind . ' #' . $row->id );
			c1904_redirect_with( $back, 'Approved.' );
		}
		if ( 'manual' === $action ) {
			$p      = c1904_hr_person( (int) ( $post['person_id'] ?? 0 ) );
			$kind   = 'out' === ( $post['kind'] ?? '' ) ? 'out' : 'in';
			$when   = sanitize_text_field( $post['when'] ?? '' );
			$reason = sanitize_text_field( $post['reason'] ?? '' );
			$ts     = strtotime( str_replace( 'T', ' ', $when ) );
			if ( ! $p || ! $ts || '' === $reason ) {
				c1904_redirect_with( $back, 'Pick the person, the date and time, and give a reason.', true );
			}
			$wpdb->insert(
				c1904_table( 'hr_attendance' ),
				array(
					'person_id'   => (int) $p->id,
					'person_name' => $p->name,
					'unit'        => $p->unit,
					'kind'        => $kind,
					'server_time' => gmdate( 'Y-m-d H:i:s', $ts ),
					'work_date'   => gmdate( 'Y-m-d', $ts ),
					'status'      => 'approved',
					'flags'       => 'manual',
					'source'      => 'manual',
					'reviewed_by' => $me,
					'reviewed_at' => c1904_now(),
					'review_note' => $reason,
				)
			);
			c1904_hr_audit( 'manual entry', $p->name . ' ' . $kind . ' ' . gmdate( 'Y-m-d H:i', $ts ) . ': ' . $reason );
			c1904_redirect_with( $back, 'Entry added for ' . $p->name . '.' );
		}
	},
	3
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( c1904_is_staff_site() ) {
			wp_enqueue_style( 'c1904-hr', C1904_URL . 'assets/hr.css', array( 'c1904-app' ), C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/hr.css' ) );
		}
	},
	30
);

function c1904_hr_nonce( $action ) {
	return '<input type="hidden" name="c1904_hr_action" value="' . esc_attr( $action ) . '"><input type="hidden" name="_c1904_hr" value="' . esc_attr( wp_create_nonce( 'c1904_hr' ) ) . '">';
}

/** Selfie and video files: only HR reviewers, and every look is logged. */
add_action(
	'init',
	function () {
		if ( empty( $_GET['c1904_hrfile'] ) || ! c1904_is_staff_site() ) { // phpcs:ignore
			return;
		}
		nocache_headers();
		if ( ! is_user_logged_in() || ! current_user_can( 'c1904_hr_review' ) ) {
			status_header( 403 );
			exit( 'Not allowed.' );
		}
		global $wpdb;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT id, media_path, media_type, person_name FROM ' . c1904_table( 'hr_attendance' ) . ' WHERE id = %d', (int) $_GET['c1904_hrfile'] ) ); // phpcs:ignore
		$root = realpath( c1904_hr_uploads() . '/1904-clock' );
		$path = ( $row && $row->media_path ) ? realpath( c1904_hr_uploads() . '/' . $row->media_path ) : false;
		if ( ! $path || ! $root || 0 !== strpos( $path, $root . DIRECTORY_SEPARATOR ) || ! is_file( $path ) ) {
			status_header( 404 );
			exit( 'Not found.' );
		}
		$key = 'c1904_hr_seen_' . get_current_user_id() . '_' . $row->id;
		if ( ! get_transient( $key ) ) {
			set_transient( $key, 1, HOUR_IN_SECONDS );
			c1904_hr_audit( 'viewed selfie', $row->person_name . ' #' . $row->id );
		}
		$size = filesize( $path );
		$from = 0;
		$to   = $size - 1;
		if ( isset( $_SERVER['HTTP_RANGE'] ) && preg_match( '/bytes=(\d*)-(\d*)/', (string) $_SERVER['HTTP_RANGE'], $m ) ) {
			$from = '' === $m[1] ? max( 0, $size - (int) $m[2] ) : (int) $m[1];
			$to   = ( '' === $m[2] || '' === $m[1] ) ? $to : min( $to, (int) $m[2] );
			if ( $from > $to || $from >= $size ) {
				status_header( 416 );
				exit;
			}
			status_header( 206 );
			header( "Content-Range: bytes $from-$to/$size" );
		}
		header( 'Content-Type: ' . $row->media_type );
		header( 'Accept-Ranges: bytes' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Length: ' . ( $to - $from + 1 ) );
		$h = fopen( $path, 'rb' ); // phpcs:ignore
		fseek( $h, $from );
		$left = $to - $from + 1;
		while ( $left > 0 && ! feof( $h ) ) {
			$chunk = fread( $h, min( 65536, $left ) ); // phpcs:ignore
			echo $chunk; // phpcs:ignore
			$left -= strlen( $chunk );
		}
		fclose( $h ); // phpcs:ignore
		exit;
	},
	2
);

function c1904_hr_media_url( $id ) {
	return home_url( '/?c1904_hrfile=' . (int) $id ); // Screens render on the staff site, so this stays on the same origin.
}

/** CSV of one date range, for payroll and records. */
add_action(
	'init',
	function () {
		if ( empty( $_GET['c1904_hr_csv'] ) || ! c1904_is_staff_site() || ! is_user_logged_in() || ! current_user_can( 'c1904_hr_review' ) ) { // phpcs:ignore
			return;
		}
		if ( ! wp_verify_nonce( (string) ( $_GET['_c1904'] ?? '' ), 'c1904_hr_csv' ) ) { // phpcs:ignore
			return;
		}
		global $wpdb;
		$from = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $_GET['from'] ?? '' ) ) ? $_GET['from'] : c1904_today(); // phpcs:ignore
		$to   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $_GET['to'] ?? '' ) ) ? $_GET['to'] : c1904_today(); // phpcs:ignore
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'hr_attendance' ) . ' WHERE work_date BETWEEN %s AND %s ORDER BY person_name, server_time', $from, $to ) ); // phpcs:ignore
		c1904_hr_audit( 'csv export', $from . ' to ' . $to );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="attendance-' . $from . '-to-' . $to . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore
		fputcsv( $out, array( 'Name', 'Side', 'Date', 'Time', 'In or out', 'Status', 'Spot', 'Flags', 'Source', 'Why late' ) );
		$clean = function ( $v ) {
			$v = (string) $v;
			return preg_match( '/^[=+\-@\t\r]/', $v ) ? "'" . $v : $v;
		};
		foreach ( $rows as $r ) {
			fputcsv( $out, array( $clean( $r->person_name ), $r->unit, $r->work_date, mysql2date( 'H:i', $r->server_time ), $r->kind, $r->status, $clean( $r->spot_name ), $r->flags, $r->source, $clean( $r->late_reason ?? '' ) ) );
		}
		fclose( $out ); // phpcs:ignore
		exit;
	},
	3
);

/* ---------- Daily: close forgotten sessions, delete old selfies ---------- */

add_action(
	'init',
	function () {
		if ( c1904_is_staff_site() && ! wp_next_scheduled( 'c1904_hr_daily' ) ) {
			$t = strtotime( 'today 23:59', current_time( 'timestamp' ) ) - (int) ( get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ); // phpcs:ignore
			wp_schedule_event( $t > time() ? $t : $t + DAY_IN_SECONDS, 'daily', 'c1904_hr_daily' );
		}
	}
);

add_action(
	'c1904_hr_daily',
	function () {
		global $wpdb;
		$t     = c1904_table( 'hr_attendance' );
		$today = c1904_today();
		// Anyone still "in" from a day before today is closed at 23:59 and flagged for HR to fix.
		$open = $wpdb->get_results( $wpdb->prepare( "SELECT a.* FROM $t a WHERE a.kind = 'in' AND a.status <> 'rejected' AND a.work_date < %s AND NOT EXISTS (SELECT 1 FROM $t b WHERE b.person_id = a.person_id AND b.status <> 'rejected' AND b.kind = 'out' AND b.server_time > a.server_time)", $today ) ); // phpcs:ignore
		foreach ( $open as $r ) {
			$wpdb->insert(
				$t,
				array(
					'person_id'   => (int) $r->person_id,
					'person_name' => $r->person_name,
					'unit'        => $r->unit,
					'kind'        => 'out',
					'server_time' => $r->work_date . ' 23:59:00',
					'work_date'   => $r->work_date,
					'status'      => 'pending',
					'flags'       => 'no_clock_out',
					'source'      => 'auto',
				)
			);
		}
		// Approved selfies are deleted after the keep period. The record stays.
		$days = max( 7, (int) get_site_option( 'c1904_hr_keep_days', 60 ) );
		$old  = $wpdb->get_results( $wpdb->prepare( "SELECT id, media_path FROM $t WHERE status = 'approved' AND media_path <> '' AND id NOT IN (SELECT ref_att_id FROM " . c1904_table( 'hr_people' ) . " WHERE active = 1 AND ref_att_id > 0) AND server_time < %s LIMIT 500", gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $days * DAY_IN_SECONDS ) ) ); // phpcs:ignore
		foreach ( $old as $r ) {
			$p    = realpath( c1904_hr_uploads() . '/' . $r->media_path );
			$root = realpath( c1904_hr_uploads() . '/1904-clock' );
			if ( $p && $root && 0 === strpos( $p, $root . DIRECTORY_SEPARATOR ) ) {
				wp_delete_file( $p );
			}
			$wpdb->update( $t, array( 'media_path' => '' ), array( 'id' => (int) $r->id ) );
		}
	}
);

/* ---------- HR desk: screens ---------- */

function c1904_hr_ago( $mysql ) {
	return mysql2date( 'g:i a', $mysql );
}

/** Numbers for the HR home screen. */
function c1904_hr_today_numbers() {
	global $wpdb;
	$t      = c1904_table( 'hr_attendance' );
	$today  = c1904_today();
	$people = c1904_hr_people();
	$ins    = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE work_date = %s AND kind = 'in' AND status <> 'rejected' ORDER BY server_time ASC", $today ) ); // phpcs:ignore
	$by     = array();
	foreach ( $ins as $r ) {
		if ( ! isset( $by[ $r->person_id ] ) ) {
			$by[ $r->person_id ] = $r;
		}
	}
	$in_now = 0;
	$late   = 0;
	foreach ( $people as $p ) {
		if ( 'in' === c1904_hr_state( $p->id ) ) {
			$in_now++;
		}
		if ( isset( $by[ $p->id ] ) && false !== strpos( $by[ $p->id ]->flags, 'late' ) ) {
			$late++;
		}
	}
	$pending = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE status = 'pending'" ); // phpcs:ignore
	$week_from = gmdate( 'Y-m-d', strtotime( 'monday this week', current_time( 'timestamp' ) ) ); // phpcs:ignore
	$wk = $wpdb->get_results( $wpdb->prepare( "SELECT person_id, work_date, MAX(flags LIKE %s) AS late FROM $t WHERE kind = 'in' AND status <> 'rejected' AND work_date >= %s GROUP BY person_id, work_date", '%late%', $week_from ) ); // phpcs:ignore
	$days = array();
	$ot   = 0;
	foreach ( $wk as $r ) {
		$days[ $r->work_date ] = ( $days[ $r->work_date ] ?? 0 ) + 1;
		$ot += $r->late ? 0 : 1;
	}
	return array(
		'people' => $people,
		'by'     => $by,
		'in_now' => $in_now,
		'total'  => count( $people ),
		'late'   => $late,
		'pending'=> $pending,
		'days'   => $days,
		'ontime' => $wk ? (int) round( 100 * $ot / count( $wk ) ) : 100,
		'week'   => $week_from,
	);
}

function c1904_hr_initials( $name ) {
	$parts = preg_split( '/\s+/', trim( $name ) );
	$s     = strtoupper( substr( $parts[0], 0, 1 ) . ( count( $parts ) > 1 ? substr( end( $parts ), 0, 1 ) : '' ) );
	return $s;
}

function c1904_hr_colour( $name ) {
	$c = array( '#1F4FD8', '#FF6B57', '#2FBF8F', '#8A5CF6', '#E58A00', '#0E8A9A', '#B14A8A' );
	return $c[ abs( crc32( $name ) ) % count( $c ) ];
}

function c1904_staff_screen_hr_home() {
	global $wpdb;
	$u = wp_get_current_user();
	c1904_hello( $u, 'HR' );
	$n   = c1904_hr_today_numbers();
	$pct = $n['total'] ? (int) round( 100 * $n['in_now'] / $n['total'] ) : 0;
	$not = 0;
	foreach ( $n['people'] as $p ) {
		if ( ! isset( $n['by'][ $p->id ] ) ) {
			$not++;
		}
	}
	echo '<section class="hr-panel"><div class="hr-panel__top"><div><small>On site right now</small><b class="hr-panel__big">' . (int) $n['in_now'] . '<span> of ' . (int) $n['total'] . '</span></b></div></div>';
	echo '<div class="hr-bar"><i style="width:' . (int) $pct . '%"></i></div>';
	echo '<div class="hr-panel__foot"><span>' . (int) $n['late'] . ' late</span><span>' . (int) $not . ' not in yet</span><span>' . (int) $n['pending'] . ' to check</span></div></section>';
	echo '<div class="ui-stats hr-tiles"><a class="ui-stat hr-t-amber" href="' . esc_url( c1904_hr_link( 'hr_review' ) ) . '"><b>' . (int) $n['pending'] . '</b><small>selfies to check</small></a><div class="ui-stat hr-t-coral"><b>' . (int) $n['late'] . '</b><small>late today</small></div><div class="ui-stat hr-t-blue"><b>' . (int) $n['ontime'] . '%</b><small>on time this week</small></div></div>';

	$lates = $wpdb->get_results( $wpdb->prepare( 'SELECT person_name, server_time, late_reason FROM ' . c1904_table( 'hr_attendance' ) . " WHERE work_date = %s AND kind = 'in' AND status <> 'rejected' AND flags LIKE %s ORDER BY server_time", c1904_today(), '%late%' ) ); // phpcs:ignore
	if ( $lates ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Late today</h3></div><div class="ui-card hr-list">';
		foreach ( $lates as $l ) {
			echo '<div class="hr-row"><span class="hr-av" style="background:' . esc_attr( c1904_hr_colour( $l->person_name ) ) . '">' . esc_html( c1904_hr_initials( $l->person_name ) ) . '</span><div class="hr-row__who"><b>' . esc_html( $l->person_name ) . '</b><small>' . esc_html( mysql2date( 'g:i a', $l->server_time ) ) . ' · ' . ( '' !== $l->late_reason ? esc_html( $l->late_reason ) : 'no reason given' ) . '</small></div></div>'; // phpcs:ignore
		}
		echo '</div></section>';
	}

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Who is in</h3><a href="' . esc_url( c1904_hr_link( 'hr_log' ) ) . '">See all</a></div><div class="ui-card hr-list">';
	if ( ! $n['people'] ) {
		echo c1904_empty( 'users', 'No workers yet', 'Add your workers under People. They pick their name on the clock app.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_hr_link( 'hr_people' ) ) . '">Add workers</a>' ); // phpcs:ignore
	}
	global $wpdb;
	$today_rows = array();
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'hr_attendance' ) . ' WHERE work_date = %s ORDER BY server_time DESC', c1904_today() ) ) as $tr ) { // phpcs:ignore
		$today_rows[ (int) $tr->person_id ][] = $tr;
	}
	foreach ( $n['people'] as $p ) {
		$state = c1904_hr_state( $p->id );
		$in    = $n['by'][ $p->id ] ?? null;
		if ( $in ) {
			$late = false !== strpos( $in->flags, 'late' );
			$chip = 'pending' === $in->status ? array( 'Checking', 'p-pend' ) : ( $late ? array( 'Late', 'p-bad' ) : array( 'On time', 'p-ok' ) );
			if ( 'out' === $state ) {
				$chip = array( 'Left', 'p-grey' );
			}
			$when = ( 'out' === $state ? 'out' : 'in' ) . ' ' . esc_html( c1904_hr_ago( ( 'out' === $state ? ( c1904_hr_last( $p->id )->server_time ?? $in->server_time ) : $in->server_time ) ) );
		} else {
			$chip = array( 'Not in yet', 'p-pend' );
			$when = '';
		}
		$mine = $today_rows[ (int) $p->id ] ?? array();
		$row  = '<span class="hr-av" style="background:' . esc_attr( c1904_hr_colour( $p->name ) ) . '">' . esc_html( c1904_hr_initials( $p->name ) ) . '</span><div class="hr-row__who"><b>' . esc_html( $p->name ) . '</b><small>' . esc_html( trim( $p->job . ', ' . c1904_hr_units()[ $p->unit ], ', ' ) ) . '</small></div><div class="hr-row__st"><span class="hr-pill ' . esc_attr( $chip[1] ) . '">' . esc_html( $chip[0] ) . '</span><small>' . $when . '</small></div>';
		if ( ! $mine ) {
			echo '<div class="hr-row">' . $row . '</div>'; // phpcs:ignore
			continue;
		}
		// Tap a worker to see today's clock-ins with their selfies, and approve or reject right here.
		$todo = 0;
		foreach ( $mine as $m ) {
			if ( 'pending' === $m->status ) {
				$todo++;
			}
		}
		echo '<details class="hr-det"><summary class="hr-row">' . $row . '<span class="hr-det__chev" aria-hidden="true"></span></summary><div class="hr-det__body">'; // phpcs:ignore
		foreach ( $mine as $m ) {
			c1904_hr_review_card( $m );
		}
		echo '</div></details>';
	}
	echo '</div></section>';

	$tmw  = gmdate( 'Y-m-d', strtotime( c1904_today() . ' +1 day' ) );
	$plan = $wpdb->get_results( $wpdb->prepare( 'SELECT p.name, p.job FROM ' . c1904_table( 'hr_plan' ) . ' l JOIN ' . c1904_table( 'hr_people' ) . ' p ON p.id = l.person_id WHERE l.plan_date = %s AND p.active = 1 ORDER BY p.name', $tmw ) ); // phpcs:ignore
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Coming tomorrow</h3><a href="' . esc_url( c1904_hr_link( 'hr_people' ) ) . '">Minimum days</a></div><div class="ui-card hr-list">';
	if ( ! $plan ) {
		echo '<p class="ui-fine" style="margin:12px 14px">Nobody has said they are coming tomorrow yet. Workers with a weekly minimum pick their days when they clock out.</p>';
	}
	foreach ( $plan as $pl ) {
		echo '<div class="hr-row"><span class="hr-av" style="background:' . esc_attr( c1904_hr_colour( $pl->name ) ) . '">' . esc_html( c1904_hr_initials( $pl->name ) ) . '</span><div class="hr-row__who"><b>' . esc_html( $pl->name ) . '</b><small>' . esc_html( $pl->job ) . '</small></div></div>'; // phpcs:ignore
	}
	echo '</div></section>';

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>This week</h3><a href="' . esc_url( c1904_hr_link( 'hr_log' ) ) . '">Report</a></div><div class="ui-card"><div class="hr-week">';
	$max = max( 1, $n['total'] );
	for ( $i = 0; $i < 7; $i++ ) {
		$d    = gmdate( 'Y-m-d', strtotime( $n['week'] . " +$i day" ) );
		$cnt  = (int) ( $n['days'][ $d ] ?? 0 );
		$h    = $cnt ? max( 8, (int) round( 84 * $cnt / $max ) ) : 3;
		echo '<div class="hr-week__d' . ( c1904_today() === $d ? ' is-today' : '' ) . '"><i style="height:' . (int) $h . 'px"></i><small>' . esc_html( gmdate( 'D', strtotime( $d ) ) ) . '</small></div>';
	}
	echo '</div></div></section>';

	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Quick actions</h3></div><div class="ui-stats hr-quick"><a class="ui-stat" href="' . esc_url( c1904_hr_link( 'hr_people' ) ) . '"><b>Add a worker</b><small>Name, job, side</small></a><a class="ui-stat" href="' . esc_url( c1904_hr_link( 'hr_log' ) ) . '"><b>Attendance log</b><small>Every clock-in, with CSV</small></a><a class="ui-stat" href="' . esc_url( c1904_hr_link( 'hr_spots' ) ) . '"><b>Work hours</b><small>Start time and privacy</small></a></div></section>';
}

function c1904_staff_screen_hr_people() {
	$people = c1904_hr_people();
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Clock-in list</h3></div><p class="ui-fine">These names appear on the clock app at ' . esc_html( C1904_CLOCK_DOMAIN ) . '. Workers do not need a login.</p><div class="ui-card hr-list">';
	if ( ! $people ) {
		echo c1904_empty( 'users', 'No workers yet', 'Add your first worker below.' ); // phpcs:ignore
	}
	foreach ( $people as $p ) {
		$last = c1904_hr_last( $p->id );
		echo '<div class="hr-row"><span class="hr-av" style="background:' . esc_attr( c1904_hr_colour( $p->name ) ) . '">' . esc_html( c1904_hr_initials( $p->name ) ) . '</span><div class="hr-row__who"><b>' . esc_html( $p->name ) . '</b><small>' . esc_html( trim( $p->job . ', ' . c1904_hr_units()[ $p->unit ], ', ' ) ) . ( $last ? ' · last ' . esc_html( $last->kind ) . ' ' . esc_html( mysql2date( 'j M, g:i a', $last->server_time ) ) : '' ) . '</small></div>';
		echo '<form method="post" data-confirm="Remove ' . esc_attr( $p->name ) . ' from the clock list? Their past records stay." data-confirm-title="Remove worker" data-confirm-ok="Remove">' . c1904_hr_nonce( 'remove_person' ) . '<input type="hidden" name="id" value="' . (int) $p->id . '"><button class="ui-btn ui-btn--sm ui-btn--ghost">Remove</button></form>'; // phpcs:ignore
		$st = c1904_hr_week_stats( $p->id );
		echo '<div class="hr-face hr-days">';
		if ( (int) $p->min_days ) {
			$left = max( 0, (int) $p->min_days - $st['done'] - $st['planned'] );
			echo '<span class="hr-flag' . ( $left ? ' hr-flag--warn' : '' ) . '">This week: ' . (int) $st['done'] . ' of ' . (int) $p->min_days . ' days' . ( $st['planned'] ? ', ' . (int) $st['planned'] . ' planned' : '' ) . ( $left ? ', ' . (int) $left . ' not planned' : '' ) . '</span>';
		}
		echo '<form method="post" class="hr-mindays">' . c1904_hr_nonce( 'set_start' ) . '<input type="hidden" name="id" value="' . (int) $p->id . '"><label>Starts work at <input type="time" name="start_time" value="' . esc_attr( '' !== (string) $p->start_time ? $p->start_time : '' ) . '" onchange="this.form.submit()"></label><small>' . ( '' !== (string) $p->start_time ? '' : 'Default ' . esc_html( date( 'g:i a', strtotime( c1904_hr_start_time() ) ) ) ) . '</small><noscript><button class="ui-btn ui-btn--sm ui-btn--ghost">Save</button></noscript></form>'; // phpcs:ignore
		echo '<form method="post" class="hr-mindays">' . c1904_hr_nonce( 'set_min_days' ) . '<input type="hidden" name="id" value="' . (int) $p->id . '"><label>Minimum days a week <select name="min_days" onchange="this.form.submit()">'; // phpcs:ignore
		echo '<option value="0"' . selected( 0, (int) $p->min_days, false ) . '>Not set</option>';
		for ( $n = 1; $n <= 7; $n++ ) {
			echo '<option value="' . (int) $n . '"' . selected( $n, (int) $p->min_days, false ) . '>' . (int) $n . '</option>'; // phpcs:ignore
		}
		echo '</select></label><noscript><button class="ui-btn ui-btn--sm ui-btn--ghost">Save</button></noscript></form></div>';
		echo '<div class="hr-face">';
		$face = 'none' === $p->ref_state ? 'Face not scanned yet' : ( 'pending' === $p->ref_state ? 'Face waiting for your check' : 'Face reference saved' );
		if ( 'none' !== $p->ref_state && $p->ref_att_id ) {
			echo '<img class="hr-ref hr-ref--sm" src="' . esc_url( c1904_hr_media_url( $p->ref_att_id ) ) . '" alt="Face reference of ' . esc_attr( $p->name ) . '" loading="lazy">'; // phpcs:ignore
		}
		echo '<span class="hr-flag">' . esc_html( $face ) . '</span>';
		if ( 'none' !== $p->ref_state ) {
			echo '<form method="post" data-confirm="Reset ' . esc_attr( $p->name ) . '\'s face reference? Their next clock-in is saved as the new one." data-confirm-title="Scan face again" data-confirm-ok="Reset">' . c1904_hr_nonce( 'rescan_person' ) . '<input type="hidden" name="id" value="' . (int) $p->id . '"><button class="ui-btn ui-btn--sm ui-btn--ghost">Scan again</button></form>'; // phpcs:ignore
		}
		echo '</div></div>';
	}
	echo '</div></section>';
	?>
	<form method="post" class="ui-step">
		<?php echo c1904_hr_nonce( 'add_person' ); // phpcs:ignore ?>
		<h3><span>+</span>Add a worker</h3>
		<label class="ui-field"><span>Full name</span><input type="text" name="name" required autocapitalize="words"></label>
		<div class="ui-row2">
			<label class="ui-field"><span>Job</span><input type="text" name="job" placeholder="Cook, cleaner, chef"></label>
			<label class="ui-field"><span>Phone <small>optional</small></span><input type="tel" name="phone" inputmode="tel"></label>
		</div>
		<label class="ui-field"><span>Expected clock-in time <small>leave empty to use <?php echo esc_html( date( 'g:i a', strtotime( c1904_hr_start_time() ) ) ); ?></small></span><input type="time" name="start_time"></label>
		<div class="ui-seg ui-seg--chips">
			<?php foreach ( c1904_hr_units() as $k => $l ) : ?>
				<label><input type="radio" name="unit" value="<?php echo esc_attr( $k ); ?>" <?php checked( 'cafe', $k ); ?>><span><?php echo esc_html( $l ); ?></span></label>
			<?php endforeach; ?>
		</div>
		<button class="ui-btn ui-btn--block" type="submit">Add worker</button>
	</form>
	<?php
}

function c1904_staff_screen_hr_review() {
	global $wpdb;
	$t    = c1904_table( 'hr_attendance' );
	$rows = $wpdb->get_results( "SELECT * FROM $t WHERE status = 'pending' AND source <> 'auto' ORDER BY server_time DESC LIMIT 60" ); // phpcs:ignore
	$auto = $wpdb->get_results( "SELECT * FROM $t WHERE status = 'pending' AND source = 'auto' ORDER BY server_time DESC LIMIT 40" ); // phpcs:ignore
	$clean = 0;
	foreach ( $rows as $r ) {
		if ( '' === $r->flags ) {
			$clean++;
		}
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>To check</h3>';
	if ( $clean > 1 ) {
		echo '<form method="post">' . c1904_hr_nonce( 'approve_clean' ) . '<button class="ui-linkbtn">Approve all ' . (int) $clean . ' clean</button></form>'; // phpcs:ignore
	}
	echo '</div><p class="ui-fine">Their time already counts. Look at the face, the sign and the gesture. Reject if it is wrong and the entry is voided.</p><div class="hr-q">';
	if ( ! $rows ) {
		echo c1904_empty( 'check', 'All caught up', 'New selfies show up here as workers clock in.' ); // phpcs:ignore
	}
	foreach ( $rows as $r ) {
		c1904_hr_review_card( $r );
	}
	echo '</div></section>';
	if ( $auto ) {
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Forgot to clock out</h3></div><p class="ui-fine">Closed automatically at 23:59. Add the real time with a manual entry if you know it.</p><div class="ui-card hr-list">';
		foreach ( $auto as $r ) {
			echo '<div class="hr-row"><span class="hr-av" style="background:' . esc_attr( c1904_hr_colour( $r->person_name ) ) . '">' . esc_html( c1904_hr_initials( $r->person_name ) ) . '</span><div class="hr-row__who"><b>' . esc_html( $r->person_name ) . '</b><small>' . esc_html( mysql2date( 'D j M', $r->work_date ) ) . '</small></div><form method="post">' . c1904_hr_nonce( 'approve' ) . '<input type="hidden" name="id" value="' . (int) $r->id . '"><button class="ui-btn ui-btn--sm ui-btn--ghost">Accept 23:59</button></form></div>'; // phpcs:ignore
		}
		echo '</div></section>';
	}
	c1904_hr_manual_form();
}

function c1904_hr_review_card( $r ) {
	$media = $r->media_path ? ( 0 === strpos( (string) $r->media_type, 'video/' ) ? '<video src="' . esc_url( c1904_hr_media_url( $r->id ) ) . '" controls playsinline preload="metadata"></video>' : '<img src="' . esc_url( c1904_hr_media_url( $r->id ) ) . '" alt="Selfie of ' . esc_attr( $r->person_name ) . '" loading="lazy">' ) : '<div class="hr-nomedia">No selfie</div>';
	$gest  = c1904_hr_gestures()[ $r->gesture ] ?? '';
	echo '<article class="ui-card hr-card"><div class="hr-card__media">' . $media . '</div><div class="hr-card__body"><b>' . esc_html( $r->person_name ) . '</b><span class="hr-card__meta">' . ( 'in' === $r->kind ? 'Clock in' : 'Clock out' ) . ' · ' . esc_html( mysql2date( 'D j M, g:i a', $r->server_time ) ) . '</span>'; // phpcs:ignore
	if ( $r->spot_name ) {
		echo '<span class="hr-card__meta">Spot: ' . esc_html( $r->spot_name ) . ( $gest ? ' · ' . esc_html( ucfirst( $gest ) ) : '' ) . '</span>';
	}
	echo '<div class="hr-flags">' . c1904_hr_flag_html( $r->flags ) . '</div>'; // phpcs:ignore
	if ( ! empty( $r->late_reason ) ) {
		echo '<p class="hr-late"><b>Why late:</b> ' . esc_html( $r->late_reason ) . '</p>';
	} elseif ( false !== strpos( (string) $r->flags, 'late' ) && 'in' === $r->kind ) {
		echo '<p class="hr-late hr-late--none">Late, no reason given.</p>';
	}
	if ( in_array( 'enrol', explode( ',', (string) $r->flags ), true ) ) {
		echo '<p class="hr-enrol"><b>First scan.</b> If this is clearly ' . esc_html( $r->person_name ) . ', approve it. It is then kept as their face reference and shown beside every later selfie. If not, reject it and their next clock-in is scanned again.</p>';
	} else {
		$pp = c1904_hr_person( (int) $r->person_id );
		if ( $pp && $pp->ref_att_id && (int) $pp->ref_att_id !== (int) $r->id && 'none' !== $pp->ref_state ) {
			echo '<div class="hr-refbox"><img class="hr-ref" src="' . esc_url( c1904_hr_media_url( $pp->ref_att_id ) ) . '" alt="Face reference of ' . esc_attr( $r->person_name ) . '" loading="lazy"><span>Face reference' . ( 'pending' === $pp->ref_state ? ' (not confirmed yet)' : '' ) . '. Does the selfie show the same person?</span></div>'; // phpcs:ignore
		}
	}
	if ( 'pending' !== $r->status ) {
		$lab = 'approved' === $r->status ? 'Approved' : ( 'rejected' === $r->status ? 'Voided' : ucfirst( $r->status ) );
		echo '<span class="hr-pill ' . ( 'approved' === $r->status ? 'p-ok' : 'p-grey' ) . '">' . esc_html( $lab ) . '</span></div></article>';
		return;
	}
	echo '<form method="post" class="hr-card__act">' . c1904_hr_nonce( 'approve' ) . '<input type="hidden" name="id" value="' . (int) $r->id . '"><button class="ui-btn ui-btn--sm">Approve</button></form>'; // phpcs:ignore
	echo '<form method="post" class="hr-card__rej">' . c1904_hr_nonce( 'reject' ) . '<input type="hidden" name="id" value="' . (int) $r->id . '"><input type="text" name="note" placeholder="Why reject?" aria-label="Reason" required><button class="ui-btn ui-btn--sm ui-btn--ghost">Reject</button></form></div></article>'; // phpcs:ignore
}

function c1904_hr_manual_form() {
	?>
	<form method="post" class="ui-step" style="margin-top:14px">
		<?php echo c1904_hr_nonce( 'manual' ); // phpcs:ignore ?>
		<h3><span>+</span>Manual entry</h3>
		<p class="ui-fine">For a dead phone or a forgotten clock-out. It is marked as entered by a manager and logged.</p>
		<label class="ui-field"><span>Worker</span><select name="person_id" required><option value="">Pick a name</option><?php foreach ( c1904_hr_people() as $p ) : ?><option value="<?php echo (int) $p->id; ?>"><?php echo esc_html( $p->name ); ?></option><?php endforeach; ?></select></label>
		<div class="ui-row2">
			<label class="ui-field"><span>In or out</span><select name="kind"><option value="in">Clock in</option><option value="out">Clock out</option></select></label>
			<label class="ui-field"><span>Date and time</span><input type="datetime-local" name="when" required></label>
		</div>
		<label class="ui-field"><span>Reason</span><input type="text" name="reason" required></label>
		<button class="ui-btn ui-btn--block ui-btn--ghost" type="submit">Add entry</button>
	</form>
	<?php
}

function c1904_staff_screen_hr_spots() {
	?>
	<form method="post" class="ui-step">
		<?php echo c1904_hr_nonce( 'save_rules' ); // phpcs:ignore ?>
		<h3><span>1</span>Work hours and privacy</h3>
		<div class="ui-row2">
			<label class="ui-field"><span>Default work start <small>for everyone without their own</small></span><input type="time" name="start" value="<?php echo esc_attr( c1904_hr_start_time() ); ?>"></label>
			<label class="ui-field"><span>Grace, minutes</span><input type="number" name="grace" min="0" max="120" value="<?php echo (int) c1904_hr_grace(); ?>"></label>
		</div>
		<label class="ui-field"><span>Keep approved selfies for, days</span><input type="number" name="keep" min="7" max="365" value="<?php echo (int) get_site_option( 'c1904_hr_keep_days', 60 ); ?>"></label>
		<p class="ui-fine">Optional: flag clock-ins far from the facility. Leave radius at 0 to switch this off. Indoor location can be off by tens of metres, so it only raises a flag.</p>
		<div class="ui-row2">
			<label class="ui-field"><span>Facility latitude</span><input type="text" name="lat" inputmode="decimal" value="<?php echo esc_attr( (float) get_site_option( 'c1904_hr_geo_lat', 0 ) ?: '' ); ?>"></label>
			<label class="ui-field"><span>Longitude</span><input type="text" name="lng" inputmode="decimal" value="<?php echo esc_attr( (float) get_site_option( 'c1904_hr_geo_lng', 0 ) ?: '' ); ?>"></label>
		</div>
		<label class="ui-field"><span>Radius, metres</span><input type="number" name="radius" min="0" value="<?php echo (int) get_site_option( 'c1904_hr_geo_radius', 0 ); ?>"></label>
		<button class="ui-btn ui-btn--block" type="submit">Save</button>
	</form>
	<?php
}

function c1904_staff_screen_hr_log() {
	global $wpdb;
	$today = c1904_today();
	$from  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $_GET['from'] ?? '' ) ) ? $_GET['from'] : $today; // phpcs:ignore
	$to    = preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) ( $_GET['to'] ?? '' ) ) ? $_GET['to'] : $today; // phpcs:ignore
	$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'hr_attendance' ) . " WHERE work_date BETWEEN %s AND %s AND status <> 'rejected' ORDER BY work_date DESC, person_name ASC, server_time ASC LIMIT 600", $from, $to ) ); // phpcs:ignore
	echo '<form method="get" class="ui-daterange"><input type="hidden" name="tab" value="hr_log"><label class="ui-field"><span>From</span><input type="date" name="from" value="' . esc_attr( $from ) . '"></label><label class="ui-field"><span>To</span><input type="date" name="to" value="' . esc_attr( $to ) . '"></label><button class="ui-btn ui-btn--sm">Show</button></form>';
	echo '<section class="ui-sec"><div class="ui-card hr-list">';
	if ( ! $rows ) {
		echo c1904_empty( 'list', 'Nothing in this range', 'Clock-ins show up here.' ); // phpcs:ignore
	}
	// Pair ins and outs per person per day for hours.
	$by = array();
	foreach ( $rows as $r ) {
		$by[ $r->work_date ][ $r->person_id ][] = $r;
	}
	foreach ( $by as $date => $persons ) {
		echo '<p class="hr-date">' . esc_html( mysql2date( 'l, j F', $date ) ) . '</p>';
		foreach ( $persons as $list ) {
			$in = null;
			$tot = 0;
			$txt = array();
			$flags = '';
			foreach ( $list as $r ) {
				$flags .= ',' . $r->flags;
				if ( 'in' === $r->kind ) {
					$in = $r;
					$txt[] = 'in ' . mysql2date( 'g:i a', $r->server_time );
				} else {
					$txt[] = 'out ' . mysql2date( 'g:i a', $r->server_time );
					if ( $in ) {
						$tot += max( 0, strtotime( $r->server_time ) - strtotime( $in->server_time ) );
						$in = null;
					}
				}
			}
			$flags = implode( ',', array_unique( array_filter( explode( ',', $flags ) ) ) );
			$hrs   = $tot ? sprintf( '%dh %02dm', floor( $tot / 3600 ), floor( ( $tot % 3600 ) / 60 ) ) : '';
			echo '<div class="hr-row"><span class="hr-av" style="background:' . esc_attr( c1904_hr_colour( $list[0]->person_name ) ) . '">' . esc_html( c1904_hr_initials( $list[0]->person_name ) ) . '</span><div class="hr-row__who"><b>' . esc_html( $list[0]->person_name ) . '</b><small>' . esc_html( implode( ', ', $txt ) ) . '</small><div class="hr-flags">' . c1904_hr_flag_html( $flags ) . '</div></div><div class="hr-row__st"><b>' . esc_html( $hrs ) . '</b></div></div>'; // phpcs:ignore
		}
	}
	echo '</div></section>';
	echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( add_query_arg( array( 'c1904_hr_csv' => 1, 'from' => $from, 'to' => $to, '_c1904' => wp_create_nonce( 'c1904_hr_csv' ) ), c1904_staff_url( '/' ) ) ) . '">' . c1904_icon( 'download' ) . 'Download for Excel (CSV)</a>'; // phpcs:ignore
}

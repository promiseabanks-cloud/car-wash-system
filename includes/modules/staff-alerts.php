<?php
/**
 * Phone alerts for the staff app: "New booking" when a customer books a wash.
 * Re-uses the kitchen push keys and sender (station-push.php). Subscriptions live on the staff
 * site (blog 3) as options sa_sub_<hash>. The push carries no text: the service worker asks
 * /?staffAlertFetch=1 what to show (same pattern as the kitchen alerts).
 */
defined( 'ABSPATH' ) || exit;

function sa_on_staff_site() {
	return function_exists( 'kb19_keys' ) && 3 === get_current_blog_id();
}

/** Public key and nonce for the Alerts card on the More screen. */
function sa_alerts_card() {
	if ( ! sa_on_staff_site() || ! current_user_can( 'c1904_staff' ) ) {
		return '';
	}
	$keys = kb19_keys();
	$key  = is_array( $keys ) ? (string) ( $keys['public'] ?? '' ) : '';
	ob_start();
	?>
	<button type="button" data-sa-toggle><?php echo c1904_icon( 'calendar' ); // phpcs:ignore ?><span>Booking alerts <small data-sa-status>Checking…</small></span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></button>
	<button type="button" data-sa-test hidden><?php echo c1904_icon( 'check' ); // phpcs:ignore ?><span>Send me a test alert</span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></button>
	<script>
	(function () {
		var b = document.querySelector('[data-sa-toggle]'), t = document.querySelector('[data-sa-test]'), s = document.querySelector('[data-sa-status]');
		if (!b) return;
		var K = <?php echo wp_json_encode( $key ); ?>, N = <?php echo wp_json_encode( wp_create_nonce( 'wp_rest' ) ); ?>;
		var ios = /iPhone|iPad|iPod/.test(navigator.userAgent);
		function say(x) { s.textContent = x; }
		if (!K || !('PushManager' in window) || !('serviceWorker' in navigator) || !('Notification' in window)) {
			b.disabled = true;
			say(ios ? 'On iPhone, open the app from the Home Screen first.' : 'This browser cannot show alerts.');
			return;
		}
		function call(m, ep) {
			return fetch('/?staffAlert=' + m, { method: 'POST', headers: { 'X-WP-Nonce': N }, credentials: 'same-origin', body: new URLSearchParams({ endpoint: ep }) })
				.then(function (r) { return r.ok ? r.json() : Promise.reject(); });
		}
		function ready() {
			return Promise.race([navigator.serviceWorker.ready, new Promise(function (_, no) { setTimeout(no, 10000); })]);
		}
		function paint(on) { say(on ? 'On for this phone' : 'Off. Tap to turn on'); t.hidden = !on; }
		ready().then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
			var on = !!sub && Notification.permission === 'granted';
			if (on) { call('on', sub.endpoint).catch(function () {}); }
			paint(on);
		}).catch(function () { say('Reload the app to set up alerts.'); });
		b.addEventListener('click', function () {
			b.disabled = true;
			ready().then(function (reg) {
				return reg.pushManager.getSubscription().then(function (sub) {
					if (sub && !t.hidden) { return call('off', sub.endpoint).then(function () { return sub.unsubscribe(); }).then(function () { paint(false); }); }
					return Notification.requestPermission().then(function (p) {
						if (p !== 'granted') { say('Allow notifications in your phone settings, then try again.'); return; }
						var raw = atob(K.replace(/-/g, '+').replace(/_/g, '/') + '=');
						var key = Uint8Array.from(raw, function (c) { return c.charCodeAt(0); });
						return (sub ? Promise.resolve(sub) : reg.pushManager.subscribe({ applicationServerKey: key, userVisibleOnly: true }))
							.then(function (n) { return call('on', n.endpoint); }).then(function () { paint(true); });
					});
				});
			}).catch(function () { say('Could not set up alerts. Install the app and check notification permission.'); }).then(function () { b.disabled = false; });
		});
		t.addEventListener('click', function () {
			ready().then(function (reg) { return reg.pushManager.getSubscription(); }).then(function (sub) {
				if (!sub) throw 0;
				return call('test', sub.endpoint);
			}).then(function (r) { say(r && r.accepted ? 'Test sent. Check your notifications.' : 'Not delivered. Turn alerts off and on again.'); })
				.catch(function () { say('Wait 20 seconds, or turn alerts off and on again.'); });
		});
	})();
	</script>
	<?php
	return ob_get_clean();
}

/** Send one push; the text is parked in a transient the service worker reads back. */
function sa_send( $endpoint, $auth, array $data ) {
	set_transient( 'sa_alert_' . hash( 'sha256', $endpoint ), $data, 180 );
	$r = wp_safe_remote_post(
		$endpoint,
		array(
			'timeout'     => 4,
			'redirection' => 0,
			'headers'     => array( 'Authorization' => $auth, 'TTL' => '120', 'Urgency' => 'high', 'Content-Length' => '0' ),
			'body'        => '',
		)
	);
	return (int) wp_remote_retrieve_response_code( $r );
}

/** Is this stored subscription still owned by a signed-in staff member? */
function sa_sub_valid( $a ) {
	if ( ! is_array( $a ) || empty( $a['endpoint'] ) || empty( $a['user'] ) ) {
		return false;
	}
	$user     = get_userdata( (int) $a['user'] );
	$sessions = get_user_meta( (int) $a['user'], 'session_tokens', true );
	return $user && is_array( $sessions ) && ! empty( $sessions[ $a['session'] ] ) && $sessions[ $a['session'] ]['expiration'] >= time() && user_can( $user, 'c1904_staff' );
}

add_action(
	'init',
	function () {
		if ( ! sa_on_staff_site() ) {
			return;
		}
		if ( isset( $_GET['staffAlertFetch'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			nocache_headers();
			$ep = wp_unslash( $_POST['endpoint'] ?? '' ); // phpcs:ignore
			if ( ! kb19_host( $ep ) || ! is_user_logged_in() ) {
				wp_send_json( false, 403 );
			}
			$h   = hash( 'sha256', $ep );
			$sub = get_option( 'sa_sub_' . $h );
			if ( ! $sub || (int) $sub['user'] !== get_current_user_id() || ! hash_equals( $sub['session'], hash( 'sha256', wp_get_session_token() ) ) ) {
				wp_send_json( false, 403 );
			}
			wp_send_json( get_transient( 'sa_alert_' . $h ) );
		}
		if ( ! isset( $_GET['staffAlert'] ) ) { // phpcs:ignore
			return;
		}
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! is_user_logged_in() || ! current_user_can( 'c1904_staff' ) || ! wp_verify_nonce( $_SERVER['HTTP_X_WP_NONCE'] ?? '', 'wp_rest' ) ) {
			wp_send_json( false, 403 );
		}
		$ep = wp_unslash( $_POST['endpoint'] ?? '' ); // phpcs:ignore
		if ( ! kb19_host( $ep ) ) {
			wp_send_json( false, 400 );
		}
		$key  = 'sa_sub_' . hash( 'sha256', $ep );
		$mode = sanitize_key( $_GET['staffAlert'] ); // phpcs:ignore
		if ( 'off' === $mode ) {
			delete_option( $key );
			wp_send_json( true );
		}
		if ( 'test' === $mode ) {
			$a = get_option( $key );
			if ( ! $a || (int) $a['user'] !== get_current_user_id() || ! hash_equals( $a['session'], hash( 'sha256', wp_get_session_token() ) ) ) {
				wp_send_json( false, 403 );
			}
			$lock = 'sa_test_' . get_current_user_id();
			if ( get_transient( $lock ) ) {
				wp_send_json( false, 429 );
			}
			set_transient( $lock, 1, 20 );
			$auth = kb19_auth( kb19_host( $ep ) );
			if ( ! $auth ) {
				wp_send_json( false, 503 );
			}
			$code = sa_send( $ep, $auth, array( 'title' => '1904 · Test alert', 'body' => 'Booking alerts are connected. No booking was made.', 'url' => home_url( '/' ), 'tag' => 'sa-test' ) );
			if ( in_array( $code, array( 404, 410 ), true ) ) {
				delete_option( $key );
			}
			wp_send_json( array( 'accepted' => $code >= 200 && $code < 300, 'code' => $code ) );
		}
		update_option( $key, array( 'endpoint' => $ep, 'user' => get_current_user_id(), 'session' => hash( 'sha256', wp_get_session_token() ) ), false );
		wp_send_json( true );
	},
	7
);

/** Push to every staff phone that turned alerts on. Runs on the staff site's data. */
function sa_dispatch( $title, $body, $tag ) {
	global $wpdb;
	$switched = get_current_blog_id() !== 3;
	if ( $switched ) {
		switch_to_blog( 3 );
	}
	if ( function_exists( 'kb19_auth' ) ) {
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name LIKE %s", $wpdb->esc_like( 'sa_sub_' ) . '%' ) );
		$auth = array();
		foreach ( (array) $rows as $row ) {
			$a = maybe_unserialize( $row->option_value );
			if ( ! sa_sub_valid( $a ) ) {
				delete_option( $row->option_name );
				continue;
			}
			$host = kb19_host( $a['endpoint'] );
			if ( ! $host ) {
				continue;
			}
			$auth[ $host ] = $auth[ $host ] ?? kb19_auth( $host );
			if ( ! $auth[ $host ] ) {
				continue;
			}
			$code = sa_send( $a['endpoint'], $auth[ $host ], array( 'title' => $title, 'body' => $body, 'url' => c1904_staff_link( 'bookings' ), 'tag' => $tag ) );
			if ( in_array( $code, array( 404, 410 ), true ) ) {
				delete_option( $row->option_name );
			}
		}
	}
	if ( $switched ) {
		restore_current_blog();
	}
}

/** Fired by c1904_create_booking() on the customer site, after the response is on its way. */
add_action(
	'c1904_booking_created',
	function ( $id, $summary ) {
		add_action(
			'shutdown',
			function () use ( $id, $summary ) {
				if ( function_exists( 'fastcgi_finish_request' ) ) {
					fastcgi_finish_request();
				}
				try {
					sa_dispatch( 'New booking', (string) $summary, 'sa-booking-' . (int) $id );
				} catch ( Throwable $e ) {
					error_log( '1904 booking alert failed' );
				}
			},
			100
		);
	},
	10,
	2
);

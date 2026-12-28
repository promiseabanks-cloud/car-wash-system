<?php
/**
 * Chuchu: the voice and text assistant inside the staff app.
 *
 * - A bar at the top of the staff app greets the person and lets them ask by voice or text.
 * - The browser does the listening and speaking (built-in, free). Gemini only writes the answer.
 * - The SERVER decides what each role may know. Gemini is only ever sent totals for the CEO tier
 *   (sales, expenses, profit, flags). Never customer names, plates, phones, or staff pay lines.
 * - Everyone else gets navigation help only, with no business figures at all.
 *
 * Owns: site options chu_on, chu_key (write-only), chu_model, chu_ceo_title. Route POST /wp-json/c1904/v1/chuchu/ask.
 * Prefix: chu_. If no key is set, or Gemini fails, Chuchu still answers from the same totals with plain wording.
 */
defined( 'ABSPATH' ) || exit;

/* ---------- Settings ---------- */

function chu_on() {
	return (bool) get_site_option( 'chu_on', 0 );
}

function chu_key() {
	return (string) get_site_option( 'chu_key', '' );
}

function chu_model() {
	$m = (string) get_site_option( 'chu_model', 'gemini-2.5-flash' );
	return preg_match( '/^[a-z0-9.\-]{3,60}$/', $m ) ? $m : 'gemini-2.5-flash';
}

function chu_link() {
	return c1904_staff_link( 'more', array( 'view' => 'settings', 'sh' => 'chuchu' ) );
}

/** Who sees what. 'ceo' = overseers (full totals); 'floor' = navigation help only. */
function chu_tier() {
	if ( ! is_user_logged_in() || ! function_exists( 'c1904_is_staff' ) || ! c1904_is_staff() ) {
		return '';
	}
	return ( function_exists( 'c1904_is_overseer' ) && c1904_is_overseer() ) ? 'ceo' : 'floor';
}

/** Screens Chuchu may open for a person, name => [label, tab, args]. */
function chu_screens( $tier ) {
	$all = array(
		'overview' => array( 'the Overview', 'hub', array() ),
		'profit'   => array( 'Profit', 'fin_pnl', array() ),
		'money'    => array( 'Money in', 'fin_today', array() ),
		'cafe'     => array( 'Cafe dashboard', 'cafe_dash', array() ),
		'expenses' => array( 'Expenses', 'expenses', array() ),
		'settings' => array( 'Settings', 'more', array( 'view' => 'settings' ) ),
	);
	if ( 'ceo' === $tier ) {
		return $all;
	}
	return array( 'expenses' => $all['expenses'], 'settings' => $all['settings'] );
}

/* ---------- Totals Gemini may see (CEO tier only) ---------- */

function chu_facts() {
	$r   = c1904_fin_ranges();
	$out = array( 'today_date' => c1904_today(), 'currency' => 'Naira' );
	foreach ( array( 'today' => 'today', 'week' => 'this_week', 'month' => 'this_month', 'last' => 'last_month' ) as $k => $label ) {
		$p = c1904_fin_pnl( $r[ $k ][1], $r[ $k ][2] );
		$m = $p['money'];
		$out[ $label ] = array(
			'car_wash_sales'  => (int) $m['carwash']['total'],
			'car_wash_count'  => (int) $m['carwash']['count'],
			'cafe_sales'      => (int) $m['cafe']['total'],
			'cafe_orders'     => (int) $m['cafe']['count'],
			'washer_pay_40pc' => (int) $p['washer'],
			'expenses'        => (int) round( $p['expenses'] ),
			'top_expenses'    => array_map( 'intval', array_slice( $p['exp_by'], 0, 4, true ) ),
			'net_profit'      => (int) round( $p['net'] ),
		);
	}
	$out['concerns'] = chu_flags( $out );
	return $out;
}

/** Plain-rule concerns, worked out here so the model does not have to guess. */
function chu_flags( array $f ) {
	$c = array();
	foreach ( array( 'this_week' => 'this week', 'this_month' => 'this month' ) as $k => $l ) {
		$x = $f[ $k ];
		$s = $x['car_wash_sales'] + $x['cafe_sales'];
		if ( $x['net_profit'] < 0 ) {
			$c[] = 'Loss ' . $l . ': net profit is negative.';
		}
		if ( $s > 0 && $x['expenses'] > 0.6 * $s ) {
			$c[] = 'Expenses ' . $l . ' are over 60% of sales.';
		}
	}
	$t = $f['today'];
	if ( $t['expenses'] > 0 && $t['car_wash_sales'] + $t['cafe_sales'] === 0 ) {
		$c[] = 'Money went out today but nothing has been sold yet.';
	}
	$m = $f['this_month'];
	if ( $m['car_wash_sales'] + $m['cafe_sales'] === 0 ) {
		$c[] = 'No sales recorded this month yet.';
	}
	return $c;
}

/** Same totals in plain words, used when there is no key or Gemini is unreachable. */
function chu_plain( array $f ) {
	$n  = 'c1904_naira';
	$t  = $f['today'];
	$m  = $f['this_month'];
	$s  = $t['car_wash_sales'] + $t['cafe_sales'];
	$ms = $m['car_wash_sales'] + $m['cafe_sales'];
	$o  = 'Today so far: ' . $n( $s ) . ' in sales (car wash ' . $n( $t['car_wash_sales'] ) . ', cafe ' . $n( $t['cafe_sales'] ) . '). This month: ' . $n( $ms ) . ' in sales, ' . $n( $m['expenses'] ) . ' in expenses, ' . ( $m['net_profit'] >= 0 ? 'profit ' : 'loss ' ) . $n( abs( $m['net_profit'] ) ) . '. ';
	$o .= $f['concerns'] ? 'Worth a look: ' . implode( ' ', $f['concerns'] ) : 'Nothing worrying that I can see.';
	return wp_strip_all_tags( html_entity_decode( $o ) );
}

/* ---------- Asking Gemini ---------- */

function chu_ask_gemini( $question, array $ctx, $history ) {
	$key = chu_key();
	if ( '' === $key ) {
		return null;
	}
	$system = "You are Chuchu, the assistant inside the 1904 Solutions app (a car wash and a cafe in Lagos). "
		. "Speak warmly and briefly, in plain words, as if talking out loud: two to five short sentences, no markdown, no lists, no emoji. "
		. "Amounts are in Naira; say them like 'about 85 thousand naira'. Use ONLY the facts given below. If asked something the facts do not cover, say you do not have that yet. "
		. "Never invent figures. Give honest verdicts: say plainly whether the business is making a profit or a loss and why. "
		. "If the person wants to open a screen, set go to one of the allowed screen names, otherwise leave go empty. "
		. 'Reply as JSON: {"say": "...", "go": ""}.';
	$body = array(
		'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
		'contents'          => array(),
		'generationConfig'  => array( 'temperature' => 0.4, 'maxOutputTokens' => 400, 'responseMimeType' => 'application/json' ),
	);
	foreach ( array_slice( (array) $history, -4 ) as $h ) {
		if ( is_array( $h ) && in_array( $h['r'] ?? '', array( 'u', 'c' ), true ) ) {
			$body['contents'][] = array( 'role' => 'u' === $h['r'] ? 'user' : 'model', 'parts' => array( array( 'text' => mb_substr( sanitize_text_field( (string) ( $h['t'] ?? '' ) ), 0, 400 ) ) ) );
		}
	}
	$body['contents'][] = array(
		'role'  => 'user',
		'parts' => array( array( 'text' => "FACTS:\n" . wp_json_encode( $ctx ) . "\n\nQUESTION: " . $question ) ),
	);
	$res = wp_remote_post(
		'https://generativelanguage.googleapis.com/v1beta/models/' . chu_model() . ':generateContent',
		array(
			'timeout' => 20,
			'headers' => array( 'Content-Type' => 'application/json', 'x-goog-api-key' => $key ),
			'body'    => wp_json_encode( $body ),
		)
	);
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return null;
	}
	$j   = json_decode( wp_remote_retrieve_body( $res ), true );
	$txt = $j['candidates'][0]['content']['parts'][0]['text'] ?? '';
	$o   = json_decode( $txt, true );
	if ( ! is_array( $o ) || empty( $o['say'] ) ) {
		return $txt ? array( 'say' => (string) $txt, 'go' => '' ) : null;
	}
	return array( 'say' => (string) $o['say'], 'go' => (string) ( $o['go'] ?? '' ) );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'c1904/v1',
			'/chuchu/ask',
			array(
				'methods'             => 'POST',
				'permission_callback' => fn() => chu_on() && '' !== chu_tier(),
				'callback'            => 'chu_rest_ask',
			)
		);
	}
);

function chu_rest_ask( WP_REST_Request $r ) {
	$tier = chu_tier();
	$q    = mb_substr( trim( sanitize_text_field( (string) $r['q'] ) ), 0, 300 );
	if ( '' === $q ) {
		return array( 'say' => 'I did not catch that. Try again?', 'go' => '' );
	}
	$uid = get_current_user_id();
	$n   = (int) get_transient( 'chu_rate_' . $uid );
	if ( $n >= 30 ) {
		return array( 'say' => 'I am a bit busy right now. Give me a minute and ask again.', 'go' => '' );
	}
	set_transient( 'chu_rate_' . $uid, $n + 1, 5 * MINUTE_IN_SECONDS );

	$screens = chu_screens( $tier );
	$ctx     = array( 'allowed_screens' => array_map( fn( $s ) => $s[0], $screens ) );
	if ( 'ceo' === $tier ) {
		$facts = chu_facts();
		$ctx  += $facts;
	} else {
		$ctx['note'] = 'This person is floor staff. You have NO business figures for them. If they ask about money, sales or profit, say that is for the CEO and managers.';
	}
	$a = chu_ask_gemini( $q, $ctx, $r['h'] );
	if ( ! $a ) {
		$a = array( 'say' => 'ceo' === $tier ? chu_plain( $facts ) : 'I cannot think right now, but you can use the menu to find what you need.', 'go' => '' );
	}
	$go = '';
	if ( $a['go'] ) {
		foreach ( $screens as $k => $s ) {
			if ( 0 === strcasecmp( $a['go'], $k ) || 0 === strcasecmp( $a['go'], $s[0] ) ) {
				$go = c1904_staff_link( $s[1], $s[2] );
			}
		}
	}
	return array( 'say' => wp_strip_all_tags( $a['say'] ), 'go' => $go );
}

/* ---------- The bar on every staff page ---------- */

function chu_greeting() {
	$u     = wp_get_current_user();
	$first = function_exists( 'cx1904_given_name' ) ? cx1904_given_name( $u->display_name ) : '';
	$first = $first ? $first : $u->display_name;
	$title = ( current_user_can( 'c1904_ceo' ) ) ? trim( (string) get_site_option( 'chu_ceo_title', 'Mr.' ) ) : '';
	$who   = trim( $title . ' ' . $first );
	return 'Hi ' . $who . ', I am Chuchu. How can I help you today?' . ( 'ceo' === chu_tier() ? ' Ask me about the cafe, the car wash, or whether we are making profit.' : '' );
}

add_action(
	'wp_footer',
	function () {
		if ( ! chu_on() || '' === chu_tier() || ! function_exists( 'c1904_is_staff_site' ) || ! c1904_is_staff_site() || is_admin() ) {
			return;
		}
		$ver = fn( $f ) => C1904_URL . 'assets/' . $f . '?ver=' . C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/' . $f ); // phpcs:ignore
		$cfg = array(
			'url'      => esc_url_raw( rest_url( 'c1904/v1/chuchu/ask' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'greeting' => chu_greeting(),
			'tier'     => chu_tier(),
		);
		echo '<link rel="stylesheet" href="' . esc_url( $ver( 'chuchu.css' ) ) . '">'; // phpcs:ignore
		echo '<script>window.C1904CHU=' . wp_json_encode( $cfg ) . ';</script>';
		echo '<script src="' . esc_url( $ver( 'chuchu.js' ) ) . '" defer></script>' . "\n"; // phpcs:ignore
	},
	98
);

/* ---------- Settings screen (super admin) ---------- */

add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['chu_save'] ) || ! current_user_can( 'manage_network_options' ) ) { // phpcs:ignore
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_chu'] ?? '' ) ), 'chu_save' ) ) {
			c1904_redirect_with( chu_link(), 'That page expired. Try again.', true );
		}
		update_site_option( 'chu_on', ! empty( $_POST['chu_on'] ) ? 1 : 0 );
		$k = trim( sanitize_text_field( wp_unslash( $_POST['chu_key'] ?? '' ) ) );
		if ( '' !== $k && preg_match( '/^[A-Za-z0-9_\-]{20,80}$/', $k ) ) {
			update_site_option( 'chu_key', $k );
		}
		if ( ! empty( $_POST['chu_clear'] ) ) {
			delete_site_option( 'chu_key' );
		}
		$t = trim( sanitize_text_field( wp_unslash( $_POST['chu_title'] ?? '' ) ) );
		update_site_option( 'chu_ceo_title', mb_substr( $t, 0, 12 ) );
		c1904_redirect_with( chu_link(), 'Chuchu settings saved.' );
	},
	12
);

function chu_screen() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		echo c1904_empty( 'receipt', 'Super admin only', 'Only the super admin can change this.', '' ); // phpcs:ignore
		return;
	}
	$has = '' !== chu_key();
	echo '<section class="sh-head"><h2>Chuchu assistant</h2><p>A voice and text helper at the top of the staff app. The CEO and super admin can ask about sales, expenses and profit. Everyone else gets help finding their way around, with no figures. Only totals are ever sent to Gemini.</p></section>';
	echo '<form method="post" class="ui-card" data-busy><input type="hidden" name="_chu" value="' . esc_attr( wp_create_nonce( 'chu_save' ) ) . '">';
	echo '<p><label><input type="checkbox" name="chu_on" value="1"' . checked( chu_on(), true, false ) . '> Show Chuchu in the staff app</label></p>';
	echo '<p><label>Gemini key (' . ( $has ? 'saved, hidden' : 'not set yet' ) . ')<br><input class="ui-in" type="password" name="chu_key" autocomplete="off" placeholder="' . ( $has ? 'Leave empty to keep the saved key' : 'Paste the key here' ) . '"></label></p>';
	if ( $has ) {
		echo '<p><label><input type="checkbox" name="chu_clear" value="1"> Remove the saved key</label></p>';
	}
	echo '<p><label>Title used for the CEO greeting<br><input class="ui-in" type="text" name="chu_title" maxlength="12" value="' . esc_attr( (string) get_site_option( 'chu_ceo_title', 'Mr.' ) ) . '"></label></p>';
	echo '<p class="ui-fine">Without a key, Chuchu still answers the CEO from the same totals in plain words.</p>';
	echo '<button class="ui-btn ui-btn--block" type="submit" name="chu_save" value="1">Save</button></form>';
	echo '<p class="ui-fine"><a href="' . esc_url( c1904_hub_url() ) . '">Back to Settings</a></p>';
}

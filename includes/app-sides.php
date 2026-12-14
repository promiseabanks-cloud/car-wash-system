<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * One 1904 account, two sides: the Car Wash and the Cafe (customer app, app.1904solutions.com).
 * After logging in people pick a side. The choice sits in a cookie (c1904_side) so the app opens
 * where they left off; logging in again clears it so the picker shows. Wallet, Me and profile are
 * shared by both sides. Each side has its own tabs, colours and home screen.
 */

const C1904_SIDE_COOKIE = 'c1904_side';

/** Screens that belong to one side. Anything else (wallet, me, profile) is shared. */
function c1904_side_screens() {
	return array(
		'carwash' => array( 'home', 'book', 'cars', 'car', 'history', 'prices' ),
		'cafe'    => array( 'cafe', 'menu', 'desk', 'checkout', 'orders', 'track' ),
	);
}

/**
 * Which services an account has: 'cafe' (cafe and co-working only) or 'both' (car wash, with the cafe included).
 * Accounts made before this choice existed have both.
 */
function c1904_services( $uid = 0 ) {
	$uid = $uid ? $uid : get_current_user_id();
	return 'cafe' === get_user_meta( $uid, 'c1904_services', true ) ? 'cafe' : 'both';
}

function c1904_has_carwash( $uid = 0 ) {
	return 'both' === c1904_services( $uid );
}

/** Side chosen on this device: carwash, cafe or ''. A cafe-only account is always on the cafe side. */
function c1904_app_side() {
	if ( is_user_logged_in() && ! c1904_has_carwash() ) {
		return 'cafe';
	}
	$v = sanitize_key( $_COOKIE[ C1904_SIDE_COOKIE ] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	return in_array( $v, array( 'carwash', 'cafe' ), true ) ? $v : '';
}

function c1904_set_side_cookie( $side ) {
	if ( headers_sent() ) {
		return;
	}
	$opts = array( 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax' );
	if ( $side ) {
		$opts['expires'] = time() + 180 * DAY_IN_SECONDS;
		setcookie( C1904_SIDE_COOKIE, $side, $opts );
		$_COOKIE[ C1904_SIDE_COOKIE ] = $side;
	} else {
		$opts['expires'] = time() - DAY_IN_SECONDS;
		setcookie( C1904_SIDE_COOKIE, '', $opts );
		unset( $_COOKIE[ C1904_SIDE_COOKIE ] );
	}
}

/** Bottom tabs for someone who is not logged in yet: the cafe, the menu, and a way in. */
function c1904_guest_nav() {
	return array(
		'cafe'  => array( 'Cafe', 'cup' ),
		'menu'  => array( 'Menu', 'list' ),
		'login' => array( 'Log in', 'user' ),
	);
}

/** Home screen of a side. */
function c1904_side_home( $side ) {
	return 'cafe' === $side ? 'cafe' : 'home';
}

/** Maps the requested tab to a screen: an empty tab opens the side you were on, or the picker. */
function c1904_app_route( $screen ) {
	$alias = array( 'member' => 'desk', 'desks' => 'desk', 'order' => 'menu', 'carwash' => 'home' );
	$screen = $alias[ $screen ] ?? $screen;
	if ( is_user_logged_in() && ! c1904_has_carwash() ) {
		// Cafe-only account: no picker, and the car wash screens offer to add the car wash instead.
		if ( '' === $screen || 'pick' === $screen ) {
			return 'cafe';
		}
		if ( in_array( $screen, c1904_side_screens()['carwash'], true ) ) {
			return 'addwash';
		}
	}
	if ( '' === $screen ) {
		$side   = c1904_app_side();
		$screen = $side ? c1904_side_home( $side ) : 'pick';
	}
	return $screen;
}

/** Which side a screen shows: its own side, or the remembered one for shared screens. */
function c1904_app_side_for( $screen ) {
	foreach ( c1904_side_screens() as $side => $list ) {
		if ( in_array( $screen, $list, true ) ) {
			return $side;
		}
	}
	return 'pick' === $screen ? '' : ( c1904_app_side() ? c1904_app_side() : 'carwash' );
}

/** Bottom tabs for each side. */
function c1904_app_nav( $side ) {
	if ( 'cafe' === $side ) {
		return array(
			'cafe'   => array( 'Cafe', 'cup' ),
			'menu'   => array( 'Menu', 'list' ),
			'desk'   => array( 'Desks', 'monitor' ),
			'wallet' => array( 'Wallet', 'wallet' ),
			'me'     => array( 'Me', 'user' ),
		);
	}
	return array(
		'home'   => array( 'Home', 'home' ),
		'book'   => array( 'Book', 'calendar' ),
		'cars'   => array( 'Garage', 'car' ),
		'wallet' => array( 'Wallet', 'wallet' ),
		'me'     => array( 'Me', 'user' ),
	);
}

function c1904_side_name( $side ) {
	return array( 'cafe' => '1904 Cafe', 'carwash' => '1904 Car Wash' )[ $side ] ?? '1904';
}

// Picking a side (?side=cafe), remembering the side of the screen you open, and showing the picker after each log-in.
add_action(
	'template_redirect',
	function () {
		if ( ! function_exists( 'c1904_is_shell_site' ) || ! c1904_is_shell_site() || c1904_is_staff_site() || ! is_user_logged_in() ) {
			return;
		}
		$pick = sanitize_key( $_GET['side'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( 'carwash' === $pick && ! c1904_has_carwash() ) {
			wp_safe_redirect( c1904_app_link( 'addwash' ) );
			exit;
		}
		if ( in_array( $pick, array( 'carwash', 'cafe' ), true ) ) {
			c1904_set_side_cookie( $pick );
			update_user_meta( get_current_user_id(), 'c1904_last_side', $pick );
			wp_safe_redirect( c1904_app_link( c1904_side_home( $pick ) ) );
			exit;
		}
		$tab = sanitize_key( $_GET['tab'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
		$tab = c1904_app_route( $tab );
		foreach ( c1904_side_screens() as $side => $list ) {
			if ( in_array( $tab, $list, true ) && c1904_app_side() !== $side ) {
				c1904_set_side_cookie( $side );
			}
		}
	},
	5
);

add_action(
	'wp_login',
	function () {
		if ( function_exists( 'c1904_is_staff_site' ) && ! c1904_is_staff_site() ) {
			c1904_set_side_cookie( '' );
		}
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		if ( function_exists( 'c1904_is_shell_site' ) && c1904_is_shell_site() && ! c1904_is_staff_site() ) {
			wp_enqueue_style( 'c1904-sides', C1904_URL . 'assets/app-sides.css', array( 'c1904-app' ), C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/app-sides.css' ) ); // File time busts the cache on every design change.
			wp_enqueue_script( 'c1904-sides', C1904_URL . 'assets/app-sides.js', array( 'c1904-app' ), C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/app-sides.js' ), true );
		}
	},
	101
);

add_filter(
	'document_title_parts',
	function ( $parts ) {
		if ( function_exists( 'c1904_is_shell_site' ) && c1904_is_shell_site() && ! c1904_is_staff_site() ) {
			$s             = c1904_shell();
			$parts['site'] = c1904_side_name( $s['side'] ?? '' );
		}
		return $parts;
	},
	20
);

/* ---------- Shared bits ---------- */

/** Two-way switch between the sides, shown on both home screens. */
function c1904_side_switch( $current ) {
	if ( ! c1904_has_carwash() ) {
		return; // Cafe-only accounts have nothing to switch to.
	}
	$o = array( 'carwash' => array( 'Car Wash', 'car' ), 'cafe' => array( 'Cafe', 'cup' ) );
	echo '<nav class="sd-switch sd-switch--' . esc_attr( $current ) . '" aria-label="Choose Car Wash or Cafe">';
	foreach ( $o as $k => $n ) {
		$on = $k === $current;
		echo '<a href="' . esc_url( add_query_arg( 'side', $k, home_url( '/' ) ) ) . '" class="' . ( $on ? 'is-on' : '' ) . '"' . ( $on ? ' aria-current="page"' : '' ) . '>' . c1904_icon( $n[1] ) . '<span>' . esc_html( $n[0] ) . '</span></a>'; // phpcs:ignore
	}
	echo '<i class="sd-switch__ind" aria-hidden="true"></i></nav>';
}

/** Opening hours, as set for the website (main site option). */
function c1904_cafe_hours() {
	$h = function_exists( 'get_blog_option' ) ? get_blog_option( get_main_site_id(), 't1904_hours', '' ) : get_option( 't1904_hours', '' );
	$h = trim( (string) $h );
	return $h ? preg_replace( '/\s*\n\s*/', ', ', $h ) : 'Monday to Sunday, 9 am to 8 pm';
}

/** Co-working plans with prices from the cafe settings. */
function c1904_desk_plans() {
	$plans = array(
		'day'      => array( 'Day pass', '/ day', 'For the odd day out of the office.', array( 'A desk from opening to closing', 'Wi-Fi and power all day', 'Your first drink on us' ) ),
		'regular'  => array( 'Regular', '/ month', 'For a few days every week.', array( '12 desk days a month', 'Member prices on drinks', 'Skip the queue when ordering opens' ) ),
		'resident' => array( 'Resident', '/ month', 'For the ones who basically live here.', array( 'A desk every day we are open', 'Member prices on everything', 'Your usual order, saved' ) ),
	);
	$saved = get_site_option( 'c1904_cafe_plans', array() );
	$out   = array();
	foreach ( $plans as $k => $p ) {
		if ( is_array( $saved ) && isset( $saved[ $k ]['active'] ) && ! $saved[ $k ]['active'] ) {
			continue;
		}
		$price   = is_array( $saved ) && ! empty( $saved[ $k ]['price'] ) ? (int) $saved[ $k ]['price'] : 0;
		$out[ $k ] = array( 'name' => $p[0], 'per' => $p[1], 'for' => $p[2], 'perks' => $p[3], 'price' => $price, 'featured' => 'regular' === $k );
	}
	return $out;
}

function c1904_cafe_phone_link() {
	$p = c1904_business()['phone'];
	return 'tel:' . preg_replace( '/[^0-9+]/', '', $p );
}

function c1904_cafe_whatsapp_link( $text ) {
	$p = preg_replace( '/[^0-9]/', '', c1904_business()['phone'] );
	return 'https://wa.me/' . $p . '?text=' . rawurlencode( $text );
}

/* ---------- Screens ---------- */

/** After log-in: where to today? */
/** Cafe-only accounts: add the car wash to the account. */
function c1904_app_screen_addwash() {
	if ( c1904_has_carwash() ) {
		echo c1904_empty( 'car', 'Car wash is already on your account', '', '<a class="ui-btn ui-btn--sm" href="' . esc_url( add_query_arg( 'side', 'carwash', home_url( '/' ) ) ) . '">Go to Car Wash</a>' ); // phpcs:ignore
		return;
	}
	?>
	<section class="sd-addwash">
		<span class="sd-addwash__art" aria-hidden="true"><?php echo c1904_side_art( 'carwash' ); // phpcs:ignore ?></span>
		<h2>Add the car wash</h2>
		<p>Your account has the cafe and co-working. Add the car wash to book washes, keep your cars on file and see every receipt. Your wallet, orders and desks stay exactly as they are.</p>
		<form method="post" data-busy>
			<?php echo c1904_nonce( 'add_carwash' ); // phpcs:ignore ?>
			<button class="ui-btn ui-btn--block"><?php echo c1904_icon( 'car' ); // phpcs:ignore ?>Add car wash to my account</button>
		</form>
		<a class="ui-btn ui-btn--ghost ui-btn--block" href="<?php echo esc_url( c1904_app_link( 'cafe' ) ); ?>">Not now</a>
	</section>
	<?php
}

add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || 'add_carwash' !== sanitize_key( $_POST['c1904_customer_action'] ?? '' ) || ! is_user_logged_in() ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904'] ?? '' ) ), 'c1904_add_carwash' ) ) {
			return;
		}
		update_user_meta( get_current_user_id(), 'c1904_services', 'both' );
		c1904_set_side_cookie( 'carwash' );
		c1904_redirect_with( c1904_app_link( 'home' ), 'Car wash added. Welcome aboard.' );
	},
	11
);

function c1904_app_screen_pick() {
	$u    = wp_get_current_user();
	$last = (string) get_user_meta( $u->ID, 'c1904_last_side', true );
	?>
	<section class="sd-pick">
		<a class="ui-welcome__site sd-pick__site" href="<?php echo esc_url( c1904_main_url() ); ?>"><?php echo c1904_icon( 'back' ); // phpcs:ignore ?>1904solutions.com</a>
		<header class="sd-pick__head">
			<img src="<?php echo esc_url( C1904_URL . 'assets/icon-192.png' ); ?>" alt="" width="56" height="56">
			<p class="sd-pick__hi"><?php echo esc_html( c1904_greeting() . ', ' . c1904_first_name( $u ) ); ?></p>
			<h1>Where to today?</h1>
			<p class="sd-pick__sub">One account and one wallet for both. You can switch any time from the top of your home screen.</p>
		</header>
		<div class="sd-pick__doors">
			<a class="sd-door sd-door--wash" href="<?php echo esc_url( add_query_arg( 'side', 'carwash', home_url( '/' ) ) ); ?>">
				<span class="sd-door__art" aria-hidden="true"><?php echo c1904_side_art( 'carwash' ); // phpcs:ignore ?></span>
				<span class="sd-door__body">
					<?php if ( 'carwash' === $last ) : ?><em class="sd-door__last">Last time</em><?php endif; ?>
					<b>1904 Car Wash</b>
					<small>Book a wash, keep your cars on file and see every receipt.</small>
					<span class="sd-door__go">Go to Car Wash <?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></span>
				</span>
			</a>
			<a class="sd-door sd-door--cafe" href="<?php echo esc_url( add_query_arg( 'side', 'cafe', home_url( '/' ) ) ); ?>">
				<span class="sd-door__art" aria-hidden="true"><?php echo c1904_side_art( 'cafe' ); // phpcs:ignore ?></span>
				<span class="sd-door__body">
					<?php if ( 'cafe' === $last ) : ?><em class="sd-door__last">Last time</em><?php endif; ?>
					<b>1904 Cafe</b>
					<small>See the menu, book a desk and pay with your wallet.</small>
					<span class="sd-door__go">Go to Cafe <?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></span>
				</span>
			</a>
		</div>
		<p class="sd-pick__foot"><span><?php echo esc_html( c1904_naira( c1904_wallet_balance( $u->ID ) ) ); ?></span> in your wallet · ID <?php echo esc_html( c1904_customer_code( $u->ID ) ); ?> · <a href="<?php echo esc_url( wp_logout_url( home_url( '/login/' ) ) ); ?>">Log out</a></p>
	</section>
	<?php
}

/** Small drawings for the two doors: a car under foam, and a cup with steam. */
function c1904_side_art( $side ) {
	if ( 'cafe' === $side ) {
		return '<svg viewBox="0 0 120 120"><circle cx="60" cy="60" r="56" class="sd-art__bg"/><g class="sd-art__steam"><path d="M48 40c-6-8 6-12 0-20"/><path d="M60 38c-6-8 6-12 0-20"/><path d="M72 40c-6-8 6-12 0-20"/></g><path class="sd-art__cup" d="M34 50h52v14a26 26 0 0 1-52 0z"/><path class="sd-art__handle" d="M86 56h6a9 9 0 0 1 0 18h-8"/><path class="sd-art__saucer" d="M26 94h68"/></svg>';
	}
	return '<svg viewBox="0 0 120 120"><circle cx="60" cy="60" r="56" class="sd-art__bg"/><g class="sd-art__foam"><circle cx="36" cy="44" r="7"/><circle cx="50" cy="36" r="9"/><circle cx="68" cy="38" r="7"/><circle cx="82" cy="46" r="6"/></g><path class="sd-art__car" d="M24 78v-8l6-14h60l6 14v8z"/><path class="sd-art__glass" d="M36 64l4-8h40l4 8z"/><circle class="sd-art__wheel" cx="40" cy="80" r="7"/><circle class="sd-art__wheel" cx="80" cy="80" r="7"/></svg>';
}

/** Food doodles for the cafe side: the menu uses them wherever an item has no photo. */
function c1904_food_art( $kind ) {
	$a = array(
		'wings'  => '<path d="M30 70c-8-8-6-24 6-34s30-12 38-2-2 26-14 34-22 10-30 2z" fill="#FFE2C2"/><path d="M34 64c-4-6-2-16 6-22s20-8 26-2" fill="none" stroke="#C2410C" stroke-width="4" stroke-linecap="round" opacity=".55"/><path d="M28 72 16 84" stroke="#FFF6E9" stroke-width="7" stroke-linecap="round"/><circle cx="13" cy="80" r="5" fill="#FFF6E9"/><circle cx="20" cy="88" r="5" fill="#FFF6E9"/>',
		'burger' => '<path d="M18 46c0-16 14-26 32-26s32 10 32 26z" fill="#FFD08A"/><path d="M30 32l3 2M46 28l3 2M60 31l3 2M40 40l3 2M56 39l3 2" stroke="#FFF6E9" stroke-width="3" stroke-linecap="round"/><path d="M14 52c6-6 10 4 16-2s10 4 16-2 10 4 16-2 10 4 16-2 8 2 8 2" fill="none" stroke="#7BD389" stroke-width="7" stroke-linecap="round"/><rect x="16" y="58" width="68" height="12" rx="6" fill="#7A3E1D"/><path d="M18 76h64c0 8-8 12-16 12H34c-8 0-16-4-16-12z" fill="#FFD08A"/>',
		'stack'  => '<ellipse cx="50" cy="74" rx="34" ry="9" fill="#F2A65A"/><ellipse cx="50" cy="64" rx="32" ry="9" fill="#FFC47A"/><ellipse cx="50" cy="54" rx="30" ry="9" fill="#F2A65A"/><ellipse cx="50" cy="44" rx="28" ry="9" fill="#FFC47A"/><path d="M26 44c4 6 8-2 12 8s6-4 10 2 6-6 10 4 6-8 14-14" fill="none" stroke="#8B3A1A" stroke-width="5" stroke-linecap="round"/><rect x="42" y="30" width="16" height="10" rx="3" fill="#FFF1A8"/>',
		'fries'  => '<path d="M34 38l-2-22M42 36l-1-24M50 36V14M58 36l1-22M66 38l2-20" stroke="#FFD34D" stroke-width="7" stroke-linecap="round"/><path d="M26 38h48l-6 48H32z" fill="#FF5A4E"/><path d="M34 52c5 6 11 6 16 0s11-6 16 0" fill="none" stroke="#FFF6E9" stroke-width="4" stroke-linecap="round"/>',
		'sweets' => '<circle cx="50" cy="54" r="30" fill="#F2B16B"/><path d="M22 50c2-14 14-24 28-24s26 10 28 24c-4 6-8 0-12 6s-8-2-12 4-8-4-12 2-8-6-12 0-6-4-8-12z" fill="#FF8FB8"/><circle cx="50" cy="52" r="9" fill="#FFF6E9"/><path d="M34 38l4 2M62 36l-3 3M68 48l-4 1M40 30l1 4M56 30l-2 4" stroke="#FFF6E9" stroke-width="3" stroke-linecap="round"/>',
		'cup'    => '<path d="M26 40h44v16a22 22 0 0 1-44 0z" fill="#FFF6E9"/><path d="M70 46h6a8 8 0 0 1 0 16h-7" fill="none" stroke="#FFF6E9" stroke-width="5"/><path d="M38 30c-4-6 4-8 0-14M50 30c-4-6 4-8 0-14" fill="none" stroke="#FFF6E9" stroke-width="4" stroke-linecap="round"/><path d="M20 84h60" stroke="#FFF6E9" stroke-width="5" stroke-linecap="round"/>',
	);
	return '<svg class="sd-food" viewBox="0 0 100 100" aria-hidden="true">' . ( $a[ $kind ] ?? $a['cup'] ) . '</svg>';
}

/** Kind, colour and a happy line for a menu section, from its name. */
function c1904_cat_style( $name, $i = 0 ) {
	$n = strtolower( $name );
	$map = array(
		'wing'    => array( 'wings', '#FF6B4A', 'Saucy, sticky and a little dangerous.' ),
		'burger'  => array( 'burger', '#F2A900', 'Stacked high. Every one comes with fries.' ),
		'sandwich' => array( 'burger', '#F2A900', 'Stacked high. Every one comes with fries.' ),
		'stack'   => array( 'stack', '#E85C8A', 'Golden pancakes and waffles, dripping with syrup.' ),
		'pancake' => array( 'stack', '#E85C8A', 'Golden pancakes and waffles, dripping with syrup.' ),
		'fr'      => array( 'fries', '#7C5CE6', 'Fries, loaded right to the edge.' ),
		'pastr'   => array( 'sweets', '#2E9BD6', 'Warm from the oven. Grab one for the road.' ),
		'sweet'   => array( 'sweets', '#2E9BD6', 'Warm from the oven. Grab one for the road.' ),
		'drink'   => array( 'cup', '#2F5D50', 'Something to sip while you stay.' ),
	);
	foreach ( $map as $k => $v ) {
		if ( false !== strpos( $n, $k ) ) {
			return array( 'kind' => $v[0], 'color' => $v[1], 'line' => $v[2] );
		}
	}
	$c = array( '#FF6B4A', '#F2A900', '#E85C8A', '#7C5CE6', '#2E9BD6', '#2F5D50' );
	return array( 'kind' => 'cup', 'color' => $c[ $i % 6 ], 'line' => 'Made fresh, right here.' );
}

/** Photo of an item, or its section's doodle on the section colour. */
function c1904_dish_face( $it, $st, $class ) {
	if ( ! empty( $it->photo_url ) ) {
		return '<span class="' . esc_attr( $class ) . ' has-photo" style="--c:' . esc_attr( $st['color'] ) . '"><img src="' . esc_url( $it->photo_url ) . '" alt="" loading="lazy" decoding="async"></span>';
	}
	return '<span class="' . esc_attr( $class ) . '" style="--c:' . esc_attr( $st['color'] ) . '">' . c1904_food_art( $st['kind'] ) . '</span>';
}

/** Price sticker: price, or "Price soon" while it is being confirmed. */
function c1904_price_sticker( $it ) {
	if ( (int) $it->price < 1 ) {
		return '<span class="sd-sticker is-soon">Price soon</span>';
	}
	return '<span class="sd-sticker' . ( $it->sold_out ? ' is-out' : '' ) . '">' . esc_html( $it->sold_out ? 'Sold out' : c1904_naira( $it->price ) ) . '</span>';
}

/** Cafe home: a happy hello, the wallet, menu sections, favourites, desks and how to find us. */
function c1904_app_screen_cafe() {
	$uid   = get_current_user_id();
	$u     = wp_get_current_user();
	$menu  = c1904_cafe_menu();
	$plans = c1904_desk_plans();
	$favs  = array();
	foreach ( $menu as $ci => $m ) {
		$st = c1904_cat_style( $m['cat']->name, $ci );
		foreach ( $m['items'] as $it ) {
			if ( ! $it->sold_out && (int) $it->price > 0 && count( array_filter( $favs, fn( $f ) => $f[1]['kind'] === $st['kind'] ) ) < 2 ) {
				$favs[] = array( $it, $st );
			}
		}
	}
	$guest = ! is_user_logged_in();
	if ( ! $guest ) {
		c1904_hello( $u );
		c1904_side_switch( 'cafe' );
		c1904_verify_banner();
	}
	?>
	<section class="sd-hey sd-pop">
		<div class="sd-hey__doodles" aria-hidden="true">
			<span class="sd-float sd-float--a"><?php echo c1904_food_art( 'burger' ); // phpcs:ignore ?></span>
			<span class="sd-float sd-float--b"><?php echo c1904_food_art( 'sweets' ); // phpcs:ignore ?></span>
			<span class="sd-float sd-float--c"><?php echo c1904_food_art( 'fries' ); // phpcs:ignore ?></span>
		</div>
		<p class="sd-hey__kicker">1904 Cafe · made fresh</p>
		<h2>Hungry<?php echo $guest ? '' : ', ' . esc_html( c1904_first_name( $u ) ); ?>?</h2>
		<p class="sd-hey__sub">Wings, burgers, golden stacks, loaded fries and warm pastries.</p>
		<div class="sd-hey__ctas">
			<a class="sd-cta sd-cta--main" href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>">See the menu <?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a>
			<a class="sd-cta" href="<?php echo esc_url( c1904_app_link( 'desk' ) ); ?>"><?php echo c1904_icon( 'monitor' ); // phpcs:ignore ?>Book a desk</a>
		</div>
	</section>

	<?php if ( $menu ) : ?>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3>What are you craving?</h3><a href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>">Full menu</a></div>
			<div class="sd-crave">
				<?php foreach ( $menu as $ci => $m ) : $st = c1904_cat_style( $m['cat']->name, $ci ); ?>
					<a class="sd-crave__tile sd-pop" style="--c:<?php echo esc_attr( $st['color'] ); ?>;--d:<?php echo (int) $ci; ?>" href="<?php echo esc_url( c1904_app_link( 'menu' ) . '#c' . (int) $m['cat']->id ); ?>">
						<?php echo c1904_food_art( $st['kind'] ); // phpcs:ignore ?>
						<b><?php echo esc_html( $m['cat']->name ); ?></b>
						<small><?php echo esc_html( count( $m['items'] ) . ' ' . ( 1 === count( $m['items'] ) ? 'item' : 'items' ) ); ?></small>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( $favs ) : ?>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3>Crowd favourites</h3><a href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>">See all</a></div>
			<div class="ui-hscroll sd-dishes">
				<?php foreach ( array_slice( $favs, 0, 8 ) as $k => $f ) : ?>
					<a class="sd-dish sd-pop" style="--d:<?php echo (int) $k; ?>" href="<?php echo esc_url( c1904_app_link( 'menu' ) . '#i' . (int) $f[0]->id ); ?>">
						<?php echo c1904_dish_face( $f[0], $f[1], 'sd-dish__img' ); // phpcs:ignore ?>
						<?php echo c1904_price_sticker( $f[0] ); // phpcs:ignore ?>
						<b><?php echo esc_html( $f[0]->name ); ?></b>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<?php if ( $guest ) : ?>
		<section class="sd-guest sd-pop">
			<b>Order without any fuss</b>
			<p>Look around, fill your basket and check out. We make your 1904 account for you when you order, so you can track it and reorder.</p>
			<div class="sd-guest__btns"><a class="ui-btn" href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>">See the menu</a><a class="ui-btn ui-btn--ghost" href="<?php echo esc_url( home_url( '/login/' ) ); ?>">I have an account</a></div>
		</section>
	<?php else : ?>
	<div class="ui-wallet sd-wallet">
		<div class="ui-wallet__top"><span>Wallet balance</span><img src="<?php echo esc_url( C1904_URL . 'assets/icon-192.png' ); ?>" alt="" width="34" height="34"></div>
		<b class="ui-wallet__bal" data-count="<?php echo (int) c1904_wallet_balance( $uid ); ?>"><?php echo esc_html( c1904_naira( c1904_wallet_balance( $uid ) ) ); ?></b>
		<div class="ui-wallet__id"><span>Customer ID</span><b><?php echo esc_html( c1904_customer_code( $uid ) ); ?></b></div>
		<div class="ui-wallet__actions">
			<a href="<?php echo esc_url( c1904_app_link( 'wallet' ) ); ?>"><?php echo c1904_icon( 'plus' ); // phpcs:ignore ?>Top up</a>
			<a href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>"><?php echo c1904_icon( 'cup' ); // phpcs:ignore ?>Menu</a>
			<a href="<?php echo esc_url( c1904_app_link( 'desk' ) ); ?>"><?php echo c1904_icon( 'monitor' ); // phpcs:ignore ?>Desks</a>
		</div>
	</div>
	<?php endif; ?>

	<?php c1904_co_home_banner(); ?>

	<?php if ( $plans ) : ?>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3>Work from the cafe</h3><a href="<?php echo esc_url( c1904_app_link( 'desk' ) ); ?>">Desks</a></div>
			<a class="sd-deskcta sd-pop" href="<?php echo esc_url( c1904_app_link( 'desk' ) ); ?>">
				<?php echo c1904_icon( 'monitor' ); // phpcs:ignore ?>
				<span><b>Fast Wi-Fi, power and good food</b><small><?php echo esc_html( count( $plans ) . ' ways to work here' . ( ! empty( $plans['day']['price'] ) ? ', from ' . c1904_naira( $plans['day']['price'] ) . ' a day' : '' ) ); ?></small></span>
				<?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?>
			</a>
		</section>
	<?php endif; ?>

	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Come say hi</h3></div>
		<div class="sd-visit sd-pop">
			<p><?php echo c1904_icon( 'clock' ); // phpcs:ignore ?><span><b>Open</b><?php echo esc_html( c1904_cafe_hours() ); ?></span></p>
			<p><?php echo c1904_icon( 'globe' ); // phpcs:ignore ?><span><b>Where</b><?php echo esc_html( c1904_cafe_address() ); ?>, next to the car wash</span></p>
			<p><?php echo c1904_icon( 'phone' ); // phpcs:ignore ?><span><b>Call</b><a href="<?php echo esc_url( c1904_cafe_phone_link() ); ?>"><?php echo esc_html( c1904_business()['phone'] ); ?></a></span></p>
		</div>
	</section>
	<?php
}

/** The full menu: colourful sections with a doodle, cards with a price sticker. */
function c1904_app_screen_menu() {
	$menu = c1904_cafe_menu();
	if ( ! $menu ) {
		echo c1904_empty( 'cup', 'The menu is being written', 'Check back soon, or ask at the counter what is fresh today.' ); // phpcs:ignore
		return;
	}
	$co = c1904_co_on();
	if ( $co ) {
		c1904_co_print_data();
	}
	echo '<nav class="sd-cats" aria-label="Menu sections" data-menu-cats>';
	foreach ( $menu as $i => $m ) {
		$st = c1904_cat_style( $m['cat']->name, $i );
		echo '<a href="#c' . (int) $m['cat']->id . '" style="--c:' . esc_attr( $st['color'] ) . '" class="' . ( 0 === $i ? 'is-on' : '' ) . '">' . c1904_food_art( $st['kind'] ) . '<span>' . esc_html( $m['cat']->name ) . '</span></a>'; // phpcs:ignore
	}
	echo '</nav>';
	if ( is_user_logged_in() && c1904_co_my_orders( get_current_user_id(), 1 ) ) {
		echo '<a class="co-orderslink" href="' . esc_url( c1904_app_link( 'orders' ) ) . '">' . c1904_icon( 'receipt' ) . '<span>My orders</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	foreach ( $menu as $i => $m ) {
		$st = c1904_cat_style( $m['cat']->name, $i );
		echo '<section class="sd-menusec" id="c' . (int) $m['cat']->id . '" style="--c:' . esc_attr( $st['color'] ) . '" data-menu-sec>';
		echo '<header class="sd-banner sd-pop"><span class="sd-banner__art">' . c1904_food_art( $st['kind'] ) . '</span><div><h3>' . esc_html( $m['cat']->name ) . '</h3><p>' . esc_html( $st['line'] ) . '</p></div><b class="sd-banner__n">' . count( $m['items'] ) . '</b></header>'; // phpcs:ignore
		echo '<div class="sd-grid">';
		foreach ( $m['items'] as $k => $it ) {
			$soon = (int) $it->price < 1;
			$step = '';
			if ( $co && ! $soon && ! $it->sold_out ) { // Online ordering: a + button on every item that can be bought.
				$step = '<span class="co-step sd-card__step" data-co-step="' . (int) $it->id . '"><button type="button" class="co-step__add" data-co-add aria-label="Add ' . esc_attr( $it->name ) . '">' . c1904_icon( 'plus' ) . '</button></span>';
			}
			echo '<article class="sd-card sd-mi sd-pop' . ( ! $soon && $it->sold_out ? ' is-out' : '' ) . '" id="i' . (int) $it->id . '" style="--d:' . (int) ( $k % 4 ) . '">' . c1904_dish_face( $it, $st, 'sd-card__img' ) . c1904_price_sticker( $it ) . '<span class="ui-item__body"><b>' . esc_html( $it->name ) . '</b>' . ( $it->description ? '<small>' . esc_html( $it->description ) . '</small>' : '' ) . '</span>' . $step . '</article>'; // phpcs:ignore
		}
		echo '</div></section>';
	}
	if ( $co ) {
		c1904_co_dock();
		echo '<p class="sd-menufoot">Order ahead and pay from your wallet or by card, then collect at the cafe. You can also order at the counter.</p>';
	} else {
		echo '<p class="sd-menufoot">Order at the counter and pay from your wallet with your customer ID. Ordering ahead from the app opens soon.</p>';
	}
}

/** Co-working: plans, what is included and how to start. */
function c1904_app_screen_desk() {
	if ( function_exists( 'c1904_desk_app' ) ) {
		c1904_desk_app(); // Booking and membership (cafe-desks.php).
		return;
	}
	$plans = c1904_desk_plans();
	$name  = c1904_first_name( wp_get_current_user() );
	?>
	<header class="sd-deskhead">
		<p class="sd-kicker">Co-working at 1904 Cafe</p>
		<h2>A desk, fast Wi-Fi and coffee within reach.</h2>
		<p>Open <?php echo esc_html( c1904_cafe_hours() ); ?>. Come for a day or make it your office.</p>
	</header>
	<div class="sd-plans">
		<?php foreach ( $plans as $k => $p ) : ?>
			<article class="sd-plan <?php echo $p['featured'] ? 'is-featured' : ''; ?>">
				<?php if ( $p['featured'] ) : ?><em class="sd-plan__tag">Most popular</em><?php endif; ?>
				<h3><?php echo esc_html( $p['name'] ); ?></h3>
				<p class="sd-plan__for"><?php echo esc_html( $p['for'] ); ?></p>
				<p class="sd-plan__price"><?php echo $p['price'] ? '<b>' . esc_html( c1904_naira( $p['price'] ) ) . '</b><span>' . esc_html( $p['per'] ) . '</span>' : '<b class="is-ask">Ask at the counter</b>'; // phpcs:ignore ?></p>
				<ul><?php foreach ( $p['perks'] as $perk ) : ?><li><?php echo c1904_icon( 'check' ); // phpcs:ignore ?><?php echo esc_html( $perk ); ?></li><?php endforeach; ?></ul>
				<a class="ui-btn ui-btn--block <?php echo $p['featured'] ? '' : 'ui-btn--ghost'; ?>" href="<?php echo esc_url( c1904_cafe_whatsapp_link( 'Hello 1904 Cafe, this is ' . $name . ' (' . c1904_customer_code( get_current_user_id() ) . '). I would like the ' . $p['name'] . ' desk plan.' ) ); ?>" target="_blank" rel="noopener">Ask about <?php echo esc_html( $p['name'] ); ?></a>
			</article>
		<?php endforeach; ?>
	</div>
	<div class="sd-order sd-order--soft">
		<span class="sd-order__icon"><?php echo c1904_icon( 'wallet' ); // phpcs:ignore ?></span>
		<div><b>Pay with your 1904 wallet</b><p>Desk days and drinks can come off the same balance you use at the car wash. Booking desks from the app is coming soon.</p></div>
	</div>
	<?php
}

/** Is the cafe open right now, read from the hours text ("9 am to 8 pm")? null when the text cannot be read. */
function c1904_cafe_open_now() {
	if ( ! preg_match( '/(\d{1,2})(?::(\d{2}))?\s*(am|pm)\s*(?:to|-|–)\s*(\d{1,2})(?::(\d{2}))?\s*(am|pm)/i', c1904_cafe_hours(), $m ) ) {
		return null;
	}
	$to24 = fn( $h, $min, $ap ) => ( ( (int) $h % 12 ) + ( 'pm' === strtolower( $ap ) ? 12 : 0 ) ) * 60 + (int) $min;
	$open = $to24( $m[1], $m[2] ?? 0, $m[3] );
	$shut = $to24( $m[4], $m[5] ?? 0, $m[6] );
	$now  = (int) current_time( 'G' ) * 60 + (int) current_time( 'i' );
	return $now >= $open && $now < $shut;
}

/** A steaming cup, drawn for the desktop cafe banner. */
function c1904_cafe_cup_art() {
	return '<svg class="cf-cup" viewBox="0 0 220 220" aria-hidden="true">'
		. '<g class="cf-steam" fill="none" stroke="#FFF3E2" stroke-width="7" stroke-linecap="round"><path d="M86 70c-12-14 12-22 0-38"/><path d="M112 66c-12-16 14-24 0-44"/><path d="M138 70c-12-14 12-22 0-38"/></g>'
		. '<ellipse cx="112" cy="196" rx="84" ry="12" fill="#000" opacity=".18"/>'
		. '<path d="M40 96h144l-12 74a26 26 0 0 1-26 22H78a26 26 0 0 1-26-22z" fill="#FFF3E2"/>'
		. '<path d="M184 108h10a22 22 0 0 1 0 44h-14" fill="none" stroke="#FFF3E2" stroke-width="12"/>'
		. '<path d="M40 96h144l-3 18H43z" fill="#F2D7B6"/>'
		. '<ellipse cx="112" cy="96" rx="72" ry="12" fill="#6B3E24"/><ellipse cx="104" cy="94" rx="30" ry="5" fill="#9C6440" opacity=".7"/>'
		. '<path d="M86 140c8-10 18-10 26 0s18 10 26 0" fill="none" stroke="#FF6B4A" stroke-width="7" stroke-linecap="round"/>'
		. '</svg>';
}

/** Desktop cafe banner: brand, a live clock with open or closed, the line, quick facts, a steaming cup and food stickers. */
function c1904_cafe_hero( array $s, array $facts ) {
	$big  = 'menu' === $s['screen'];
	$open = c1904_cafe_open_now();
	?>
	<aside class="cf-hero <?php echo $big ? 'is-big' : 'is-slim'; ?>" aria-label="1904 Cafe">
		<span class="cf-hero__dots" aria-hidden="true"></span>
		<div class="cf-hero__copy">
			<p class="cf-hero__kick">
				<span class="cf-live <?php echo null === $open ? '' : ( $open ? 'is-open' : 'is-shut' ); ?>"><i></i><?php echo null === $open ? 'Today' : ( $open ? 'Open now' : 'Closed now' ); ?></span>
				<span class="cf-clock"><b data-cf-clock><?php echo esc_html( current_time( 'H:i' ) ); ?></b> · <?php echo esc_html( current_time( 'l j F' ) ); ?></span>
			</p>
			<h2 class="cf-hero__line">Order. Sit. <em>Sip.</em></h2>
			<?php if ( $big ) : ?>
				<p class="cf-hero__sub">Saucy wings, stacked burgers, golden fries and warm pastries. Made fresh to order at 1904 Cafe, Ifako-Ijaiye.</p>
			<?php endif; ?>
			<div class="cf-hero__facts">
				<?php foreach ( $facts as $i => $f ) : ?>
					<span class="cf-fact cf-fact--<?php echo (int) $i; ?>"><b><?php echo esc_html( $f[0] ); ?></b><small><?php echo esc_html( $f[1] ); ?></small></span>
				<?php endforeach; ?>
				<span class="cf-fact cf-fact--2"><b>Up to 30 min</b><small>made to order</small></span>
			</div>
		</div>
		<div class="cf-hero__art" aria-hidden="true">
			<span class="cf-blob"></span>
			<?php echo c1904_cafe_cup_art(); // phpcs:ignore ?>
			<span class="cf-sticker cf-sticker--a"><?php echo c1904_food_art( 'burger' ); // phpcs:ignore ?></span>
			<span class="cf-sticker cf-sticker--b"><?php echo c1904_food_art( 'fries' ); // phpcs:ignore ?></span>
			<span class="cf-sticker cf-sticker--c"><?php echo c1904_food_art( 'sweets' ); // phpcs:ignore ?></span>
			<span class="cf-sticker cf-sticker--d"><?php echo c1904_food_art( 'wings' ); // phpcs:ignore ?></span>
		</div>
	</aside>
	<?php
}

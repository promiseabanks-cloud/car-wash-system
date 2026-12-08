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

/** Side chosen on this device: carwash, cafe or ''. */
function c1904_app_side() {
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

/** Home screen of a side. */
function c1904_side_home( $side ) {
	return 'cafe' === $side ? 'cafe' : 'home';
}

/** Maps the requested tab to a screen: an empty tab opens the side you were on, or the picker. */
function c1904_app_route( $screen ) {
	$alias = array( 'member' => 'desk', 'desks' => 'desk', 'order' => 'menu', 'carwash' => 'home' );
	$screen = $alias[ $screen ] ?? $screen;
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
			wp_enqueue_style( 'c1904-sides', C1904_URL . 'assets/app-sides.css', array( 'c1904-app' ), C1904_VERSION );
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

/** Cafe home: greeting, wallet, order-ahead status, today's hours, menu highlights, desks. */
function c1904_app_screen_cafe() {
	$uid   = get_current_user_id();
	$u     = wp_get_current_user();
	$items = array_values( array_filter( c1904_cafe_items(), fn( $i ) => ! $i->sold_out && (int) $i->price > 0 ) );
	$plans = c1904_desk_plans();
	c1904_hello( $u );
	c1904_side_switch( 'cafe' );
	c1904_verify_banner();
	?>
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

	<?php c1904_co_home_banner(); ?>

	<section class="ui-sec">
		<div class="ui-sec__head"><h3>On the menu</h3><a href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>">Full menu</a></div>
		<?php if ( ! $items ) : ?>
			<?php echo c1904_empty( 'cup', 'The menu is being written', 'Check back soon, or ask at the counter what is fresh today.' ); // phpcs:ignore ?>
		<?php else : ?>
			<div class="ui-hscroll sd-dishes">
				<?php foreach ( array_slice( $items, 0, 8 ) as $it ) : ?>
					<a class="sd-dish" href="<?php echo esc_url( c1904_app_link( 'menu' ) . '#i' . (int) $it->id ); ?>">
						<?php echo c1904_cafe_thumb( $it, 'sd-dish__img' ); // phpcs:ignore ?>
						<b><?php echo esc_html( $it->name ); ?></b>
						<small><?php echo esc_html( c1904_naira( $it->price ) ); ?></small>
					</a>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</section>

	<?php if ( $plans ) : ?>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3>Work from the cafe</h3><a href="<?php echo esc_url( c1904_app_link( 'desk' ) ); ?>">Desks</a></div>
			<a class="sd-deskcta" href="<?php echo esc_url( c1904_app_link( 'desk' ) ); ?>">
				<?php echo c1904_icon( 'monitor' ); // phpcs:ignore ?>
				<span><b>Fast Wi-Fi, power and good coffee</b><small><?php echo esc_html( count( $plans ) . ' ways to work here' . ( ! empty( $plans['day']['price'] ) ? ', from ' . c1904_naira( $plans['day']['price'] ) . ' a day' : '' ) ); ?></small></span>
				<?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?>
			</a>
		</section>
	<?php endif; ?>

	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Visit</h3></div>
		<div class="sd-visit">
			<p><?php echo c1904_icon( 'clock' ); // phpcs:ignore ?><span><b>Open</b><?php echo esc_html( c1904_cafe_hours() ); ?></span></p>
			<p><?php echo c1904_icon( 'globe' ); // phpcs:ignore ?><span><b>Where</b><?php echo esc_html( c1904_cafe_address() ); ?>, next to the car wash</span></p>
			<p><?php echo c1904_icon( 'phone' ); // phpcs:ignore ?><span><b>Call</b><a href="<?php echo esc_url( c1904_cafe_phone_link() ); ?>"><?php echo esc_html( c1904_business()['phone'] ); ?></a></span></p>
		</div>
	</section>
	<?php
}

/** The full menu, by category. With online ordering on, priced items get a + button and a basket bar appears. */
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
	echo '<nav class="sd-cats" aria-label="Menu sections">';
	foreach ( $menu as $i => $m ) {
		echo '<a href="#c' . (int) $m['cat']->id . '" class="' . ( 0 === $i ? 'is-on' : '' ) . '">' . esc_html( $m['cat']->name ) . '</a>';
	}
	echo '</nav>';
	if ( c1904_co_my_orders( get_current_user_id(), 1 ) ) {
		echo '<a class="co-orderslink" href="' . esc_url( c1904_app_link( 'orders' ) ) . '">' . c1904_icon( 'receipt' ) . '<span>My orders</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	foreach ( $menu as $m ) {
		echo '<section class="ui-sec sd-menusec" id="c' . (int) $m['cat']->id . '"><div class="ui-sec__head"><h3>' . esc_html( $m['cat']->name ) . '</h3><span>' . count( $m['items'] ) . '</span></div><div class="ui-list">';
		foreach ( $m['items'] as $it ) {
			$priced = (int) $it->price > 0; // Items whose price is not confirmed yet show as coming soon.
			$out    = $priced && $it->sold_out;
			$end    = $priced ? '<b>' . esc_html( c1904_naira( $it->price ) ) . '</b>' . ( $out ? '<small>Sold out</small>' : '' ) : '<small class="sd-soon">Price coming soon</small>';
			if ( $co && $priced && ! $out ) {
				$end .= '<span class="co-step" data-co-step="' . (int) $it->id . '"><button type="button" class="co-step__add" data-co-add aria-label="Add ' . esc_attr( $it->name ) . '">' . c1904_icon( 'plus' ) . '</button></span>'; // phpcs:ignore
			}
			echo '<div class="ui-item sd-mi' . ( $out ? ' is-out' : '' ) . ( $priced ? '' : ' is-soon' ) . '" id="i' . (int) $it->id . '">' . c1904_cafe_thumb( $it, 'sd-mi__img' ) . '<span class="ui-item__body"><b>' . esc_html( $it->name ) . '</b>' . ( $it->description ? '<small>' . esc_html( $it->description ) . '</small>' : '' ) . '</span><span class="ui-item__end">' . $end . '</span></div>'; // phpcs:ignore
		}
		echo '</div></section>';
	}
	if ( $co ) {
		c1904_co_dock();
		echo '<p class="ui-fine sd-fine">Order ahead and pay from your wallet or by card, then collect at the cafe. You can also order at the counter.</p>';
	} else {
		echo '<p class="ui-fine sd-fine">Order at the counter and pay from your wallet with your customer ID. Ordering ahead from the app opens soon.</p>';
	}
}

/** Co-working: plans, what is included and how to start. */
function c1904_app_screen_desk() {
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

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Customer app screens on app.1904solutions.com. Each screen prints its own markup inside the shell.
 */

function c1904_app_auth_screen( $mode ) {
	$v    = fn( $k ) => esc_attr( sanitize_text_field( wp_unslash( $_POST[ $k ] ?? '' ) ) );
	$next = isset( $_GET['redirect'] ) ? esc_url_raw( wp_unslash( $_GET['redirect'] ) ) : ( isset( $_GET['vehicle'] ) || isset( $_GET['services'] ) ? c1904_app_link( 'book', array_filter( array( 'vehicle' => sanitize_text_field( wp_unslash( $_GET['vehicle'] ?? '' ) ), 'services' => sanitize_text_field( wp_unslash( $_GET['services'] ?? '' ) ) ) ) ) : '' );
	$want = sanitize_key( $_GET['tab'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $next && in_array( $want, array( 'book', 'cafe', 'menu', 'desk', 'member', 'checkin', 'order' ), true ) ) {
		$next = c1904_app_link( $want ); // Straight back to what they came for (e.g. the cafe page's order button).
	}
	$keep = $next ? array( 'redirect' => rawurlencode( $next ) ) : array();
	$join = false !== strpos( $next, 'tab=member' ); // Came from the membership page.
	?>
	<section class="ui-welcome sd-welcome">
		<div class="ui-welcome__hero">
			<a class="ui-welcome__site" href="<?php echo esc_url( c1904_main_url() ); ?>"><?php echo c1904_icon( 'back' ); // phpcs:ignore ?>1904solutions.com</a>
			<img src="<?php echo esc_url( C1904_URL . 'assets/icon-512.png' ); ?>" alt="1904" width="76" height="76">
			<p class="sd-kicker sd-kicker--light">1904 Solutions · Ifako-Ijaiye</p>
			<h1><?php echo $join && 'register' === $mode ? 'Become a 1904 member.' : ( 'register' === $mode ? 'One house. One account.' : 'One house. Welcome in.' ); ?></h1>
			<p><?php echo $join && 'register' === $mode ? 'Make your account first. It comes with a wallet, and your membership is paid from it.' : 'Wash your car, grab a bite at the cafe, become a member. One 1904 wallet for all of it.'; ?></p>
			<nav class="sd-xp" aria-label="In the app">
				<span class="sd-xp__i sd-xp--wash"><b><?php echo c1904_icon( 'car' ); // phpcs:ignore ?></b>Car Wash<em>Book, garage, receipts</em></span>
				<span class="sd-xp__i sd-xp--cafe"><b><?php echo c1904_icon( 'cup' ); // phpcs:ignore ?></b>Cafe<em>Menu, order, membership</em></span>
			</nav>
		</div>
		<div class="ui-welcome__card">
			<div class="ui-seg" role="tablist">
				<a href="<?php echo esc_url( add_query_arg( $keep, home_url( '/login/' ) ) ); ?>" class="<?php echo 'login' === $mode ? 'is-on' : ''; ?>">Log in</a>
				<a href="<?php echo esc_url( add_query_arg( $keep, home_url( '/register/' ) ) ); ?>" class="<?php echo 'register' === $mode ? 'is-on' : ''; ?>">Create account</a>
			</div>
			<form method="post" class="ui-form" data-busy>
				<?php echo c1904_nonce( $mode ); // phpcs:ignore ?>
				<input type="hidden" name="redirect" value="<?php echo esc_attr( $next ); ?>">
				<?php if ( 'register' === $mode ) : ?>
					<label class="ui-field"><span>Full name</span><input type="text" name="name" required autocomplete="name" value="<?php echo $v( 'name' ); // phpcs:ignore ?>"></label>
					<label class="ui-field"><span>Phone</span><input type="tel" name="phone" required autocomplete="tel" inputmode="tel" value="<?php echo $v( 'phone' ); // phpcs:ignore ?>" placeholder="0803 000 0000"></label>
					<?php if ( $join ) : // A membership covers the cafe and the car wash. ?>
					<input type="hidden" name="service" value="both">
					<?php else : ?>
					<fieldset class="sd-svc">
						<legend>What do you need?</legend>
						<?php
						$sv  = sanitize_key( wp_unslash( $_POST['service'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
						$svs = array(
							'cafe'    => array( 'cup', 'Cafe and membership', 'Menu, ordering ahead, the member space' ),
							'carwash' => array( 'car', 'Car wash', 'Cafe is included while you wait' ),
							'both'    => array( 'home', 'Both', 'The whole house' ),
						);
						foreach ( $svs as $k => $o ) :
							?>
							<label class="sd-svc__opt"><input type="radio" name="service" value="<?php echo esc_attr( $k ); ?>" required <?php checked( $sv, $k ); ?>><span class="sd-svc__body"><?php echo c1904_icon( $o[0] ); // phpcs:ignore ?><span><b><?php echo esc_html( $o[1] ); ?></b><small><?php echo esc_html( $o[2] ); ?></small></span></span></label>
						<?php endforeach; ?>
					</fieldset>
					<?php endif; ?>
				<?php endif; ?>
				<label class="ui-field"><span>Email</span><input type="email" name="email" required autocomplete="email" inputmode="email" value="<?php echo $v( 'email' ); // phpcs:ignore ?>"></label>
				<label class="ui-field"><span>Password <?php echo 'register' === $mode ? '<small>8 characters or more</small>' : ''; ?></span>
					<span class="ui-pass"><input type="password" name="password" required minlength="<?php echo 'register' === $mode ? 8 : 1; ?>" autocomplete="<?php echo 'register' === $mode ? 'new-password' : 'current-password'; ?>"><button type="button" class="ui-pass__eye" data-reveal-pass>Show</button></span>
				</label>
				<button class="ui-btn ui-btn--block" type="submit"><?php echo 'register' === $mode ? 'Create my account' : 'Log in'; ?></button>
			</form>
			<p class="sd-after"><?php echo $join ? 'Next: add money to your wallet and choose 1 or 3 months.' : ( 'register' === $mode ? 'Cafe only? You can add the car wash any time from your account.' : 'After you log in, choose Car Wash or Cafe.' ); ?></p>
			<p class="ui-fine">
				<?php if ( 'login' === $mode ) : ?>
					<a href="<?php echo esc_url( wp_lostpassword_url( home_url( '/login/' ) ) ); ?>">Forgot your password?</a> ·
				<?php endif; ?>
				<a href="<?php echo esc_url( c1904_main_url( '/car-wash/' ) ); ?>">Car wash</a> ·
				<a href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>">Browse the cafe menu</a>
			</p>
		</div>
	</section>
	<?php
}

function c1904_app_screen_login() {
	c1904_app_auth_screen( 'login' );
}

function c1904_app_screen_register() {
	c1904_app_auth_screen( 'register' );
}

/** Wallet card with balance and the 1904 ID shown at the counter. */
function c1904_wallet_card( $uid, $actions = true ) {
	$bal = c1904_wallet_balance( $uid );
	?>
	<div class="ui-wallet">
		<div class="ui-wallet__top"><span>Wallet balance</span><img src="<?php echo esc_url( C1904_URL . 'assets/icon-192.png' ); ?>" alt="" width="34" height="34"></div>
		<b class="ui-wallet__bal" data-count="<?php echo (int) $bal; ?>"><?php echo esc_html( c1904_naira( $bal ) ); ?></b>
		<div class="ui-wallet__id"><span>Your 1904 ID</span><b><?php echo esc_html( c1904_customer_code( $uid ) ); ?></b></div>
		<?php if ( $actions ) : ?>
			<div class="ui-wallet__actions">
				<a href="<?php echo esc_url( c1904_app_link( 'wallet' ) ); ?>"><?php echo c1904_icon( 'plus' ); // phpcs:ignore ?>Top up</a>
				<a href="<?php echo esc_url( c1904_app_link( 'book' ) ); ?>"><?php echo c1904_icon( 'calendar' ); // phpcs:ignore ?>Book</a>
				<a href="<?php echo esc_url( c1904_app_link( 'history' ) ); ?>"><?php echo c1904_icon( 'list' ); // phpcs:ignore ?>History</a>
			</div>
		<?php endif; ?>
	</div>
	<?php
}

function c1904_booking_card( $b, $cancel = true ) {
	$items = c1904_row_items( $b );
	$today = $b->booking_date === c1904_today();
	?>
	<div class="ui-booking">
		<div class="ui-booking__date <?php echo $today ? 'is-today' : ''; ?>"><small><?php echo esc_html( $today ? 'Today' : mysql2date( 'D', $b->booking_date ) ); ?></small><b><?php echo esc_html( mysql2date( 'j', $b->booking_date ) ); ?></b><small><?php echo esc_html( mysql2date( 'M', $b->booking_date ) ); ?></small></div>
		<div class="ui-booking__body">
			<b><?php echo esc_html( c1904_items_label( $items ) ); ?></b>
			<span><?php echo esc_html( c1904_label( c1904_times_of_day(), $b->time_of_day ) . ' · ' . trim( "$b->make $b->model" ) . ' · ' . $b->plate ); ?></span>
			<span class="ui-booking__price"><?php echo esc_html( c1904_items_estimate( $items ) ); ?></span>
		</div>
		<?php if ( $cancel ) : ?>
			<form method="post" data-confirm="Cancel this booking? You can book again any time." data-confirm-title="Cancel booking" data-confirm-ok="Cancel booking" data-confirm-cancel="Keep it" data-tone="danger">
				<?php echo c1904_nonce( 'cancel_booking' ); // phpcs:ignore ?>
				<input type="hidden" name="booking_id" value="<?php echo (int) $b->id; ?>">
				<button class="ui-iconbtn" aria-label="Cancel booking"><?php echo c1904_icon( 'close' ); // phpcs:ignore ?></button>
			</form>
		<?php endif; ?>
	</div>
	<?php
}

function c1904_wash_row( $w ) {
	?>
	<div class="ui-item">
		<span class="ui-item__icon"><?php echo c1904_vehicle_icon( $w->vehicle_type ); // phpcs:ignore ?></span>
		<span class="ui-item__body"><b><?php echo esc_html( $w->wash_name ); ?></b><small><?php echo esc_html( mysql2date( 'j M Y', $w->created_at ) . ' · ' . trim( "$w->make $w->model" ) . ' · ' . $w->plate ); ?></small></span>
		<span class="ui-item__end"><b><?php echo esc_html( c1904_naira( $w->amount ) ); ?></b><small><?php echo esc_html( c1904_label( c1904_payment_labels(), $w->payment_method ) ); ?></small></span>
	</div>
	<?php
}

function c1904_app_screen_home() {
	global $wpdb;
	$uid      = get_current_user_id();
	$u        = wp_get_current_user();
	$bookings = c1904_upcoming_bookings( $uid );
	$cars     = c1904_user_cars( $uid );
	$washes   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'washes' ) . " WHERE customer_id = %d AND status = 'OK' ORDER BY id DESC LIMIT 3", $uid ) );

	// Back from Paystack checkout.
	$ref = sanitize_text_field( wp_unslash( $_GET['reference'] ?? ( $_GET['tx_ref'] ?? '' ) ) );
	if ( $ref ) {
		$r = c1904_paystack_settle( $ref );
		echo '<div class="ui-toast' . ( is_wp_error( $r ) ? ' is-error' : '' ) . '" data-toast>' . c1904_icon( is_wp_error( $r ) ? 'close' : 'check' ) . '<span>' . esc_html( is_wp_error( $r ) ? $r->get_error_message() : 'Payment received. Your wallet has been topped up.' ) . '</span></div>'; // phpcs:ignore
	}
	?>
	<?php c1904_hello( $u ); ?>
	<?php c1904_side_switch( 'carwash' ); ?>
	<?php c1904_verify_banner(); ?>
	<?php c1904_wallet_card( $uid ); ?>
	<?php
	if ( function_exists( 'c1904_mb_strip' ) ) {
		c1904_mb_strip( 'carwash' );
	}
	?>

	<?php if ( ! $cars ) : ?>
		<a class="ui-cta" href="<?php echo esc_url( c1904_app_link( 'car' ) ); ?>">
			<?php echo c1904_icon( 'car' ); // phpcs:ignore ?><span><b>Add your first car</b><small>Tell us the make, model and type once. We remember it.</small></span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?>
		</a>
	<?php endif; ?>

	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Upcoming</h3><a href="<?php echo esc_url( c1904_app_link( 'book' ) ); ?>">Book a wash</a></div>
		<?php
		if ( ! $bookings ) {
			echo c1904_empty( 'calendar', 'No bookings yet', 'Pick a day and time, then just drive in.', '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_app_link( 'book' ) ) . '">Book a wash</a>' ); // phpcs:ignore
		}
		foreach ( $bookings as $b ) {
			c1904_booking_card( $b );
		}
		?>
	</section>

	<?php if ( $cars ) : ?>
		<section class="ui-sec">
			<div class="ui-sec__head"><h3>Quick book</h3><a href="<?php echo esc_url( c1904_app_link( 'cars' ) ); ?>">Garage</a></div>
			<div class="ui-hscroll">
				<?php foreach ( $cars as $c ) : ?>
					<a class="ui-carchip" href="<?php echo esc_url( c1904_app_link( 'book', array( 'car' => $c->id ) ) ); ?>">
						<?php echo c1904_vehicle_icon( $c->vehicle_type ); // phpcs:ignore ?>
						<b><?php echo esc_html( c1904_car_title( $c ) ); ?></b><small><?php echo esc_html( $c->plate ); ?></small>
					</a>
				<?php endforeach; ?>
			</div>
		</section>
	<?php endif; ?>

	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Recent washes</h3><?php if ( $washes ) : ?><a href="<?php echo esc_url( c1904_app_link( 'history' ) ); ?>">See all</a><?php endif; ?></div>
		<div class="ui-list">
			<?php
			if ( ! $washes ) {
				echo c1904_empty( 'drop', 'No washes yet', 'Your washes and receipts will show up here.' ); // phpcs:ignore
			}
			foreach ( $washes as $w ) {
				c1904_wash_row( $w );
			}
			?>
		</div>
	</section>
	<?php
}

function c1904_app_screen_book() {
	$uid  = get_current_user_id();
	$cars = c1904_user_cars( $uid );
	$want = c1904_clean_vehicle( sanitize_text_field( wp_unslash( $_GET['vehicle'] ?? '' ) ) );
	$svc  = array_filter( array_map( 'trim', explode( '|', sanitize_text_field( wp_unslash( $_GET['services'] ?? '' ) ) ) ) );
	if ( ! $cars ) {
		echo c1904_empty( 'car', 'First, add your car', 'We use its type (sedan, SUV, bus or truck) to show you the right prices.', '<a class="ui-btn" href="' . esc_url( c1904_app_link( 'car', array_filter( array( 'then' => 'book', 'vehicle' => $want, 'services' => implode( '|', $svc ) ) ) ) ) . '">Add a car</a>' ); // phpcs:ignore
		return;
	}
	$post = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? wp_unslash( $_POST ) : array();
	$pick = (int) ( $post['car_id'] ?? ( $_GET['car'] ?? 0 ) );
	$car  = null;
	foreach ( $cars as $c ) {
		if ( (int) $c->id === $pick ) {
			$car = $c;
		}
	}
	if ( ! $car && $want ) {
		foreach ( $cars as $c ) {
			if ( ! $car && $c->vehicle_type === $want ) {
				$car = $c;
			}
		}
	}
	$car     = $car ? $car : $cars[0];
	$vehicle = c1904_clean_vehicle( $car->vehicle_type ) ? $car->vehicle_type : c1904_guess_vehicle( $car->make, $car->model );

	// Services chosen on the website price picker arrive by name.
	$selected = array_map( 'intval', (array) ( $post['wash_type_ids'] ?? array() ) );
	if ( ! $selected && $svc ) {
		foreach ( c1904_menu() as $m ) {
			if ( in_array( strtolower( $m['name'] ), array_map( 'strtolower', $svc ), true ) && ( $m['rug'] || in_array( $vehicle, $m['fits'], true ) ) ) {
				$selected[] = $m['id'];
			}
		}
	}
	$date = sanitize_text_field( $post['booking_date'] ?? c1904_today() );
	$tod  = sanitize_key( strtolower( $post['time_of_day'] ?? strtolower( c1904_current_time_of_day() ) ) );
	?>
	<?php if ( $want && $want !== $vehicle ) : ?>
		<p class="ui-note"><?php echo c1904_icon( 'tag' ); // phpcs:ignore ?>You looked at <?php echo esc_html( $want ); ?> prices on our website. Showing prices for your <?php echo esc_html( $vehicle ); ?> below. <a href="<?php echo esc_url( c1904_app_link( 'car', array( 'then' => 'book', 'vehicle' => $want ) ) ); ?>">Add your <?php echo esc_html( $want ); ?></a></p>
	<?php endif; ?>
	<form method="post" class="ui-form ui-book" data-book data-busy>
		<?php echo c1904_nonce( 'book' ); // phpcs:ignore ?>

		<section class="ui-step">
			<h3><span>1</span>Which car?</h3>
			<div class="ui-hscroll ui-carpick">
				<?php foreach ( $cars as $c ) : ?>
					<?php $t = c1904_clean_vehicle( $c->vehicle_type ) ? $c->vehicle_type : c1904_guess_vehicle( $c->make, $c->model ); ?>
					<label class="ui-carcard">
						<input type="radio" name="car_id" value="<?php echo (int) $c->id; ?>" data-vehicle="<?php echo esc_attr( $t ); ?>" <?php checked( (int) $car->id, (int) $c->id ); ?>>
						<span>
							<?php echo c1904_icon( $t ); // phpcs:ignore ?>
							<b><?php echo esc_html( c1904_car_title( $c ) ); ?></b>
							<small><?php echo esc_html( $c->plate ); ?></small>
							<em><?php echo esc_html( $t ); ?></em>
						</span>
					</label>
				<?php endforeach; ?>
				<a class="ui-carcard ui-carcard--add" href="<?php echo esc_url( c1904_app_link( 'car', array( 'then' => 'book' ) ) ); ?>"><span><?php echo c1904_icon( 'plus' ); // phpcs:ignore ?><b>Add a car</b></span></a>
			</div>
		</section>

		<section class="ui-step">
			<h3><span>2</span>What should we do?</h3>
			<?php echo c1904_service_picker( $vehicle, $selected ); // phpcs:ignore ?>
		</section>

		<section class="ui-step">
			<h3><span>3</span>When?</h3>
			<div class="ui-hscroll ui-days">
				<?php for ( $i = 0; $i < 14; $i++ ) : ?>
					<?php $d = gmdate( 'Y-m-d', strtotime( c1904_today() . " +$i day" ) ); ?>
					<label class="ui-day">
						<input type="radio" name="booking_date" value="<?php echo esc_attr( $d ); ?>" <?php checked( $date, $d ); ?> required>
						<span><small><?php echo esc_html( 0 === $i ? 'Today' : ( 1 === $i ? 'Tmrw' : mysql2date( 'D', $d ) ) ); ?></small><b><?php echo esc_html( mysql2date( 'j', $d ) ); ?></b><small><?php echo esc_html( mysql2date( 'M', $d ) ); ?></small></span>
					</label>
				<?php endfor; ?>
			</div>
			<div class="ui-seg ui-seg--chips" role="radiogroup" aria-label="Time of day">
				<?php foreach ( array( 'MORNING' => 'Morning', 'AFTERNOON' => 'Afternoon', 'EVENING' => 'Evening' ) as $k => $l ) : ?>
					<label><input type="radio" name="time_of_day" value="<?php echo esc_attr( $k ); ?>" <?php checked( strtoupper( $tod ), $k ); ?> required><span><?php echo esc_html( $l ); ?></span></label>
				<?php endforeach; ?>
			</div>
			<label class="ui-field"><span>Anything we should know? <small>optional</small></span><input type="text" name="notes" maxlength="200" value="<?php echo esc_attr( sanitize_text_field( $post['notes'] ?? '' ) ); ?>" placeholder="e.g. Please take extra care with the leather seats"></label>
		</section>

		<div class="ui-dock" data-dock>
			<div class="ui-dock__sum"><small data-sum-count>Pick a service</small><b data-sum>₦0</b></div>
			<button class="ui-btn" type="submit">Book now</button>
		</div>
		<p class="ui-fine">You pay after the wash: cash, wallet, POS or transfer. Prices for rugs, buses and trucks are agreed at the counter.</p>
	</form>
	<?php
}

function c1904_app_screen_cars() {
	$cars = c1904_user_cars( get_current_user_id() );
	if ( ! $cars ) {
		echo c1904_empty( 'car', 'Your garage is empty', 'Add a car once and booking takes two taps.', '<a class="ui-btn" href="' . esc_url( c1904_app_link( 'car' ) ) . '">Add a car</a>' ); // phpcs:ignore
		return;
	}
	echo '<div class="ui-garage">';
	foreach ( $cars as $c ) {
		$t = c1904_clean_vehicle( $c->vehicle_type ) ? $c->vehicle_type : c1904_guess_vehicle( $c->make, $c->model );
		?>
		<article class="ui-car" style="--swatch:<?php echo esc_attr( c1904_swatch( $c->color ) ); ?>">
			<div class="ui-car__art"><?php echo c1904_icon( $t ); // phpcs:ignore ?><span class="ui-car__type"><?php echo esc_html( $t ); ?></span></div>
			<div class="ui-car__body">
				<b><?php echo esc_html( c1904_car_title( $c ) ); ?></b>
				<small><?php echo esc_html( implode( ' · ', array_filter( array( $c->year, $c->color ) ) ) ); ?></small>
				<span class="ui-plateno"><?php echo esc_html( $c->plate ); ?></span>
			</div>
			<div class="ui-car__actions">
				<a class="ui-btn ui-btn--sm" href="<?php echo esc_url( c1904_app_link( 'book', array( 'car' => $c->id ) ) ); ?>">Book</a>
				<a class="ui-iconbtn" href="<?php echo esc_url( c1904_app_link( 'car', array( 'id' => $c->id ) ) ); ?>" aria-label="Edit"><?php echo c1904_icon( 'edit' ); // phpcs:ignore ?></a>
			</div>
		</article>
		<?php
	}
	echo '</div><a class="ui-fab" href="' . esc_url( c1904_app_link( 'car' ) ) . '">' . c1904_icon( 'plus' ) . '<span>Add a car</span></a>'; // phpcs:ignore
}

function c1904_swatch( $color ) {
	$map = array( 'Black' => '#16181d', 'White' => '#e9e6df', 'Silver' => '#c4c8cf', 'Grey' => '#7d838c', 'Gold' => '#c9a54a', 'Champagne' => '#e3d1ad', 'Blue' => '#2357d6', 'Navy Blue' => '#1b2a55', 'Red' => '#d23a32', 'Wine / Burgundy' => '#6d1f2c', 'Green' => '#2f8f5b', 'Army Green' => '#4f5a37', 'Brown' => '#6a4630', 'Beige' => '#d8c7a6', 'Orange' => '#ee7a2b', 'Yellow' => '#f4c430', 'Purple' => '#6b3fa0', 'Pearl White' => '#efebe2' );
	return $map[ $color ] ?? '#1F4FD8';
}

function c1904_app_screen_car() {
	$uid  = get_current_user_id();
	$id   = (int) ( $_GET['id'] ?? 0 );
	$car  = $id ? c1904_user_car( $uid, $id ) : null;
	$post = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? wp_unslash( $_POST ) : array();
	$v    = $post ? $post : ( $car ? (array) $car : array( 'vehicle_type' => sanitize_text_field( wp_unslash( $_GET['vehicle'] ?? '' ) ) ) );
	$then = sanitize_key( $_GET['then'] ?? ( $post['then'] ?? '' ) );
	?>
	<form method="post" class="ui-form" data-busy>
		<?php echo c1904_nonce( 'save_car' ); // phpcs:ignore ?>
		<input type="hidden" name="car_id" value="<?php echo (int) ( $car->id ?? 0 ); ?>">
		<input type="hidden" name="then" value="<?php echo esc_attr( $then ); ?>">
		<input type="hidden" name="services" value="<?php echo esc_attr( sanitize_text_field( wp_unslash( $_GET['services'] ?? ( $post['services'] ?? '' ) ) ) ); ?>">
		<p class="ui-lead"><?php echo $car ? 'Update your car. The type sets which prices you see.' : 'Pick your car from the list. We fill in the type (sedan, SUV, bus or truck) so you always see the right prices.'; ?></p>
		<?php echo c1904_car_fields( $v ); // phpcs:ignore ?>
		<div class="ui-dock"><button class="ui-btn ui-btn--block" type="submit"><?php echo $car ? 'Save changes' : ( 'book' === $then ? 'Save and continue booking' : 'Save car' ); ?></button></div>
	</form>
	<?php if ( $car ) : ?>
		<form method="post" class="ui-danger" data-confirm="Remove this car from your garage?" data-confirm-title="Remove car" data-confirm-ok="Remove car" data-tone="danger">
			<?php echo c1904_nonce( 'delete_car' ); // phpcs:ignore ?>
			<input type="hidden" name="car_id" value="<?php echo (int) $car->id; ?>">
			<button class="ui-btn ui-btn--ghost ui-btn--block"><?php echo c1904_icon( 'trash' ); // phpcs:ignore ?>Remove this car</button>
		</form>
	<?php endif; ?>
	<?php
}

function c1904_app_screen_wallet() {
	$uid = get_current_user_id();
	c1904_wallet_card( $uid, false );
	if ( function_exists( 'c1904_mb_strip' ) ) {
		c1904_mb_strip( 'wallet' );
	}
	?>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Top up</h3></div>
		<?php if ( c1904_card_enabled() ) : ?>
			<form method="post" class="ui-card ui-form" data-busy>
				<?php echo c1904_nonce( 'topup' ); // phpcs:ignore ?>
				<div class="ui-amounts">
					<?php foreach ( array( 2000, 5000, 10000, 20000 ) as $a ) : ?>
						<button type="button" class="ui-chip" data-amount="<?php echo (int) $a; ?>"><?php echo esc_html( c1904_naira( $a ) ); ?></button>
					<?php endforeach; ?>
				</div>
				<label class="ui-field"><span>Amount (₦)</span><input type="number" name="amount" inputmode="numeric" min="<?php echo (int) get_site_option( 'c1904_min_topup', 1000 ); ?>" step="100" required data-amount-input value="<?php echo ! empty( $_GET['amount'] ) ? (int) $_GET['amount'] : ''; // phpcs:ignore WordPress.Security.NonceVerification -- what is missing for a membership. ?>"></label>
				<button class="ui-btn ui-btn--block">Pay with <?php echo esc_html( c1904_card_label() ); ?></button>
				<p class="ui-fine">Card, bank transfer or USSD. Your balance updates as soon as payment is confirmed.</p>
			</form>
		<?php else : ?>
			<div class="ui-card ui-howto">
				<p><b>Top up at the counter</b>Pay by cash, POS or transfer and the attendant adds it to your wallet straight away. Online top-up is coming soon.</p>
				<ol><li>Show your 1904 ID <b><?php echo esc_html( c1904_customer_code( $uid ) ); ?></b></li><li>Tell them how much to add</li><li>You get an email with your new balance</li></ol>
			</div>
		<?php endif; ?>
	</section>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Transactions</h3></div>
		<div class="ui-list">
			<?php
			$rows = c1904_wallet_history( $uid );
			if ( ! $rows ) {
				echo c1904_empty( 'wallet', 'No transactions yet', 'Top-ups and wallet payments will show here.' ); // phpcs:ignore
			}
			foreach ( $rows as $t ) {
				?>
				<div class="ui-item">
					<span class="ui-item__icon <?php echo $t->amount < 0 ? 'is-out' : 'is-in'; ?>"><?php echo c1904_icon( $t->amount < 0 ? 'drop' : 'plus' ); // phpcs:ignore ?></span>
					<span class="ui-item__body"><b><?php echo esc_html( $t->description ); ?></b><small><?php echo esc_html( mysql2date( 'j M Y, g:i a', $t->created_at ) ); ?></small></span>
					<span class="ui-item__end"><b class="<?php echo $t->amount < 0 ? 'is-out' : 'is-in'; ?>"><?php echo esc_html( ( $t->amount < 0 ? '−' : '+' ) . c1904_naira( abs( $t->amount ) ) ); ?></b><small>Bal. <?php echo esc_html( c1904_naira( $t->balance_after ) ); ?></small></span>
				</div>
				<?php
			}
			?>
		</div>
	</section>
	<?php
}

function c1904_app_screen_history() {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'washes' ) . " WHERE customer_id = %d AND status = 'OK' ORDER BY id DESC LIMIT 100", get_current_user_id() ) );
	echo '<div class="ui-list">';
	if ( ! $rows ) {
		echo c1904_empty( 'drop', 'No washes yet', 'Every wash you get at 1904 shows up here with its receipt.' ); // phpcs:ignore
	}
	foreach ( $rows as $w ) {
		c1904_wash_row( $w );
	}
	echo '</div>';
}

function c1904_app_screen_prices() {
	$menu = c1904_menu();
	echo '<div class="ui-seg ui-seg--tabs" data-price-tabs role="tablist">';
	foreach ( c1904_vehicle_types() as $i => $t ) {
		echo '<button type="button" class="' . ( 0 === $i ? 'is-on' : '' ) . '" data-price-tab="' . esc_attr( $t ) . '">' . c1904_icon( $t ) . esc_html( $t ) . '</button>'; // phpcs:ignore
	}
	echo '</div>';
	foreach ( c1904_vehicle_types() as $i => $t ) {
		echo '<div class="ui-list" data-price-list="' . esc_attr( $t ) . '" ' . ( $i ? 'hidden' : '' ) . '>';
		foreach ( $menu as $m ) {
			if ( in_array( $t, $m['fits'], true ) ) {
				echo '<div class="ui-item"><span class="ui-item__body"><b>' . esc_html( $m['name'] ) . '</b>' . ( $m['desc'] ? '<small>' . esc_html( $m['desc'] ) . '</small>' : '' ) . '</span><span class="ui-item__end"><b>' . esc_html( $m['max'] ? c1904_naira( $m['price'] ) . '–' . number_format( $m['max'] ) : c1904_naira( $m['price'] ) ) . '</b></span></div>';
			}
		}
		echo '</div>';
	}
	echo '<p class="ui-subhead">Rugs</p><div class="ui-list">';
	foreach ( $menu as $m ) {
		if ( $m['rug'] ) {
			echo '<div class="ui-item"><span class="ui-item__body"><b>' . esc_html( $m['tier'] ) . '</b></span><span class="ui-item__end"><b>' . esc_html( $m['max'] ? c1904_naira( $m['price'] ) . '–' . number_format( $m['max'] ) : c1904_naira( $m['price'] ) ) . '</b></span></div>';
		}
	}
	echo '</div><p class="ui-fine">Ranges are agreed at the counter based on size.</p>';
}

function c1904_app_screen_me() {
	$uid = get_current_user_id();
	$u   = get_userdata( $uid );
	?>
	<?php c1904_profile_head( $u, implode( ' · ', array_filter( array( $u->user_email, (string) get_user_meta( $uid, 'c1904_phone', true ) ) ) ) ); ?>
	<div class="ui-idcard">
		<span>Your 1904 ID</span>
		<b><?php echo esc_html( c1904_customer_code( $uid ) ); ?></b>
		<small>Show it at the counter to pay from your wallet or use a free wash.</small>
	</div>
	<nav class="ui-menu">
		<a href="<?php echo esc_url( c1904_app_link( 'profile' ) ); ?>"><?php echo c1904_icon( 'user' ); // phpcs:ignore ?><span>Edit profile, photo, phone and email</span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a>
		<a href="<?php echo esc_url( c1904_app_link( 'addresses' ) ); ?>"><?php echo c1904_icon( 'home' ); // phpcs:ignore ?><span>Saved addresses</span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a>
		<?php if ( c1904_has_carwash() ) : ?>
			<?php $other = 'cafe' === c1904_app_side() ? 'carwash' : 'cafe'; ?>
			<a href="<?php echo esc_url( add_query_arg( 'side', $other, home_url( '/' ) ) ); ?>"><?php echo c1904_icon( 'cafe' === $other ? 'cup' : 'car' ); // phpcs:ignore ?><span>Switch to <?php echo esc_html( c1904_side_name( $other ) ); ?></span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a>
			<a href="<?php echo esc_url( c1904_app_link( 'history' ) ); ?>"><?php echo c1904_icon( 'list' ); // phpcs:ignore ?><span>Wash history</span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a>
			<a href="<?php echo esc_url( c1904_app_link( 'prices' ) ); ?>"><?php echo c1904_icon( 'tag' ); // phpcs:ignore ?><span>Car wash prices</span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a>
		<?php else : ?>
			<a href="<?php echo esc_url( c1904_app_link( 'addwash' ) ); ?>"><?php echo c1904_icon( 'car' ); // phpcs:ignore ?><span>Add car wash to your account</span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a>
		<?php endif; ?>
		<a href="<?php echo esc_url( c1904_app_link( 'menu' ) ); ?>"><?php echo c1904_icon( 'cup' ); // phpcs:ignore ?><span>Cafe menu</span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a>
		<a href="<?php echo esc_url( c1904_main_url( '/contact/' ) ); ?>"><?php echo c1904_icon( 'phone' ); // phpcs:ignore ?><span>Contact us</span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a>
		<a href="<?php echo esc_url( c1904_main_url() ); ?>"><?php echo c1904_icon( 'globe' ); // phpcs:ignore ?><span>Go to the main website</span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></a>
		<button type="button" data-install hidden><?php echo c1904_icon( 'download' ); // phpcs:ignore ?><span>Add 1904 to your home screen</span><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></button>
		<?php echo c1904_theme_picker(); // phpcs:ignore ?>
	</nav>
	<?php c1904_password_change_card(); ?>
	<a class="ui-btn ui-btn--ghost ui-btn--block" href="<?php echo esc_url( wp_logout_url( home_url( '/login/' ) ) ); ?>"><?php echo c1904_icon( 'logout' ); // phpcs:ignore ?>Log out</a>
	<?php
}

<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * Staff app screens on admin.1904solutions.com, built for one-handed use on a phone.
 */

function c1904_staff_screen_login() {
	$out  = sanitize_key( $_GET['out'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	$note = array(
		'idle' => array( 'You were away for an hour, so we logged you out to keep the app safe.', 'Log in to pick up where you left off.' ),
		'eod'  => array( 'That is the end of the day. The counter has been logged out.', 'See you tomorrow.' ),
	)[ $out ] ?? null;
	$next = 'cafe' === sanitize_key( $_GET['app'] ?? '' ) || 0 === strpos( sanitize_key( $_GET['tab'] ?? '' ), 'cafe' ) ? home_url( '/?app=cafe' ) : home_url( '/' ); // phpcs:ignore WordPress.Security.NonceVerification
	?>
	<section class="sa-login" data-sa-login>
		<div class="sa-frame">
			<header class="sa-bar">
				<span class="sa-brand"><img src="<?php echo esc_url( C1904_URL . 'assets/icon-192.png' ); ?>" alt="" width="30" height="30"><b>1904</b><span>Solutions</span></span>
				<span class="sa-clock" data-sa-clock><?php echo esc_html( current_time( 'H:i' ) ); ?></span>
			</header>
			<div class="sa-copy">
				<div class="sa-face" data-sa-face data-state="idle" aria-hidden="true"></div>
				<p class="sa-kicker" data-sa-kicker>1904 Staff</p>
				<h1 class="sa-title" data-sa-title>Welcome in.</h1>
				<p class="sa-sub" data-sa-sub>Log in to start your shift.</p>
				<ul class="sa-units" aria-label="1904 Solutions">
					<li>Car Wash</li><li>Cafe</li><li>Kids</li><li>Farms</li>
				</ul>
			</div>
			<div class="sa-card" data-sa-card>
				<div class="sa-card__head">
					<h2 class="sa-card__title">Sign in</h2>
					<span class="sa-card__tag">Staff</span>
				</div>
				<div class="sa-who" data-sa-who hidden>
					<span class="sa-who__av" data-sa-av></span>
					<span class="sa-who__txt"><b data-sa-name></b><small data-sa-role></small></span>
					<button type="button" class="sa-who__not" data-sa-not>Not you?</button>
				</div>
				<?php if ( $note ) : ?>
					<p class="sa-note"><b><?php echo esc_html( $note[0] ); ?></b> <?php echo esc_html( $note[1] ); ?></p>
				<?php endif; ?>
				<form method="post" class="sa-form" data-busy data-sa-form>
					<?php echo c1904_nonce( 'login' ); // phpcs:ignore ?>
					<input type="hidden" name="redirect" value="<?php echo esc_url( $next ); ?>">
					<label class="sa-field"><span>Email</span><input type="email" name="email" required autocomplete="username" inputmode="email" placeholder="you@1904solutions.com" data-sa-email></label>
					<label class="sa-field"><span>Password</span><span class="sa-pass"><input type="password" name="password" required autocomplete="current-password" placeholder="Your password" data-sa-pass><button type="button" class="sa-pass__eye" data-sa-eye aria-label="Show password"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z" fill="none" stroke="currentColor" stroke-width="1.7"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="1.7"/><path class="sa-eye-x" d="M4 20 20 4" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg></button></span></label>
					<button class="sa-go" type="submit"><span data-sa-go>Log in</span><svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
				</form>
				<p class="sa-fine"><a href="<?php echo esc_url( wp_lostpassword_url( home_url( '/' ) ) ); ?>">Forgot your password?</a><span>No account yet? Ask a manager.</span></p>
			</div>
			<footer class="sa-foot"><span>30A Iju Rd, Ifako-Ijaiye, Lagos</span><span>&copy; <?php echo esc_html( current_time( 'Y' ) ); ?> 1904 Solutions</span></footer>
		</div>
	</section>
	<?php
}

function c1904_staff_screen_denied() {
	echo '<section class="ui-welcome ui-welcome--staff"><div class="ui-welcome__hero"><h1>Staff only</h1><p>This app is for the 1904 team. You are logged in as a customer.</p></div><div class="ui-welcome__card">';
	echo '<a class="ui-btn ui-btn--block" href="' . esc_url( c1904_app_url( '/' ) ) . '">Go to my customer account</a>';
	echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">Log out</a></div></section>';
}

function c1904_staff_screen_log() {
	c1904_concern_banner();
	$posted  = 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ? wp_unslash( $_POST ) : array();
	$booking = isset( $_GET['booking'] ) ? c1904_get_booking( (int) $_GET['booking'] ) : null;
	$v       = array(
		'client_name'    => '',
		'client_phone'   => '',
		'customer_id'    => 0,
		'make'           => '',
		'model'          => '',
		'year'           => '',
		'color'          => '',
		'plate'          => '',
		'vehicle_type'   => '',
		'time_of_day'    => c1904_current_time_of_day(),
		'payment_method' => '',
		'booking_id'     => 0,
	);
	$ids     = array();
	// Edit mode (0.18.0): ?edit=<wash id> opens the form filled in with that wash.
	$edit = isset( $_GET['edit'] ) ? c1904_get_wash( (int) $_GET['edit'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification
	if ( $edit && ! c1904_can_edit_wash( $edit ) ) {
		c1904_flash( 'You can only edit washes you logged yourself today. Ask a manager for older ones.', 'error' );
		$edit = null;
	}
	$e_agreed = array();
	$e_washer = 0;
	if ( $edit ) {
		$booking = null;
		foreach ( array( 'client_name', 'client_phone', 'make', 'model', 'year', 'color', 'plate', 'vehicle_type', 'time_of_day', 'payment_method' ) as $k ) {
			$v[ $k ] = (string) $edit->$k;
		}
		$v['customer_id'] = (int) $edit->customer_id;
		$v['booking_id']  = 0;
		if ( ! c1904_clean_vehicle( $v['vehicle_type'] ) ) {
			$v['vehicle_type'] = c1904_guess_vehicle( $edit->make, $edit->model );
		}
		$items = c1904_row_items( $edit );
		$ids   = array_column( $items, 'id' );
		foreach ( $items as $it ) {
			if ( ! empty( $it['range'] ) ) {
				$e_agreed[ (int) $it['id'] ] = (int) $it['amount'];
			}
		}
		$e_washer = (int) $edit->washer_id;
	}
	if ( $booking && 'BOOKED' === $booking->status ) {
		$u   = get_userdata( $booking->user_id );
		$v   = array_merge(
			$v,
			array(
				'client_name'  => $u ? $u->display_name : '',
				'client_phone' => (string) get_user_meta( $booking->user_id, 'c1904_phone', true ),
				'customer_id'  => (int) $booking->user_id,
				'make'         => $booking->make,
				'model'        => $booking->model,
				'color'        => $booking->color,
				'plate'        => $booking->plate,
				'vehicle_type' => $booking->vehicle_type ? $booking->vehicle_type : c1904_guess_vehicle( $booking->make, $booking->model ),
				'booking_id'   => (int) $booking->id,
			)
		);
		$ids = array_column( c1904_row_items( $booking ), 'id' );
	}
	foreach ( $v as $k => $_ ) {
		if ( isset( $posted[ $k ] ) ) {
			$v[ $k ] = sanitize_text_field( $posted[ $k ] );
		}
	}
	if ( isset( $posted['wash_type_ids'] ) ) {
		$ids = array_map( 'intval', (array) $posted['wash_type_ids'] );
	}
	$agreed   = array_map( 'sanitize_text_field', (array) ( $posted['amounts'] ?? array() ) );
	$remark   = isset( $posted['remark'] ) ? sanitize_textarea_field( $posted['remark'] ) : '';
	if ( $edit && ! $posted ) {
		$agreed = $e_agreed;
		$remark = (string) $edit->remark;
	}
	$credit = ( $edit && 'WALLET' === $edit->payment_method ) ? (int) $edit->amount : 0;
	$customer = $v['customer_id'] ? c1904_customer_summary( (int) $v['customer_id'] ) : null;
	$me       = wp_get_current_user();
	if ( ! $v['booking_id'] && ! $posted && ! c1904_log_repair() ) {
		c1904_hello( $me, c1904_role_label( $me ) );
	}
	?>
	<form method="post" class="ui-form ui-log<?php echo $edit ? ' ui-log--edit' : ''; ?>" id="c1904-log" autocomplete="off" data-log data-busy<?php echo $edit ? ' data-credit="' . (int) $credit . '"' : ''; ?>>
		<?php echo c1904_s_nonce( $edit ? 'edit_wash' : 'log_wash' ); // phpcs:ignore ?>
		<?php if ( $edit ) : ?>
			<input type="hidden" name="wash_id" value="<?php echo (int) $edit->id; ?>">
			<p class="ui-note ui-editnote"><?php echo c1904_icon( 'edit' ); // phpcs:ignore ?>Editing the wash for <?php echo esc_html( $edit->plate ); ?> (<?php echo esc_html( mysql2date( 'D j M, g:i a', $edit->created_at ) ); ?>). The change is recorded with your name.<?php echo $credit ? ' This wash was paid from the customer wallet; the wallet is adjusted by the difference.' : ''; ?> <a href="<?php echo esc_url( c1904_staff_link( 'today' ) ); ?>">Cancel</a></p>
		<?php endif; ?>
		<input type="hidden" name="booking_id" value="<?php echo (int) $v['booking_id']; ?>">
		<input type="hidden" name="customer_id" value="<?php echo (int) $v['customer_id']; ?>" data-customer-id>
		<?php if ( $v['booking_id'] ) : ?>
			<p class="ui-note"><?php echo c1904_icon( 'calendar' ); // phpcs:ignore ?>Starting booking #<?php echo (int) $v['booking_id']; ?>. Check the details and save.</p>
		<?php endif; ?>

		<section class="ui-step">
			<h3><span>1</span>Customer</h3>
			<div class="ui-lookup">
				<label class="ui-search"><?php echo c1904_icon( 'search' ); // phpcs:ignore ?><input type="search" placeholder="Name, phone, plate or 1904-ID" data-lookup data-suggest="customer" data-suggest-empty="No one matches yet. Fill in the details below." aria-label="Find a customer"></label>
				<div class="ui-results" data-results></div>
				<div class="ui-chosen" data-chosen <?php echo $customer ? '' : 'hidden'; ?>>
					<?php if ( $customer ) : ?>
						<?php echo c1904_avatar( (int) $customer['id'] ); // phpcs:ignore ?>
						<span><b><?php echo esc_html( $customer['name'] ); ?></b><small><?php echo esc_html( $customer['code'] ); ?> · Wallet <?php echo esc_html( c1904_naira( $customer['balance'] ) ); ?></small></span>
						<button type="button" class="ui-iconbtn" data-clear aria-label="Not this customer"><?php echo c1904_icon( 'close' ); // phpcs:ignore ?></button>
						<script type="application/json" data-customer-json><?php echo wp_json_encode( $customer ); ?></script>
					<?php endif; ?>
				</div>
				<div class="ui-hscroll ui-carpick" data-customer-cars></div>
			</div>
			<div class="ui-row2">
				<label class="ui-field"><span>Client name</span><input type="text" name="client_name" required value="<?php echo esc_attr( $v['client_name'] ); ?>" autocapitalize="words"></label>
				<label class="ui-field"><span>Phone <small>optional</small></span><input type="tel" name="client_phone" inputmode="tel" value="<?php echo esc_attr( $v['client_phone'] ); ?>"></label>
			</div>
		</section>

		<section class="ui-step">
			<h3><span>2</span>Car</h3>
			<?php echo c1904_car_fields( $v, array( 'color_required' => true ) ); // phpcs:ignore ?>
			<label class="ui-check" data-save-car <?php echo $customer && ! $edit ? '' : 'hidden'; ?>><input type="checkbox" name="save_car" value="1" <?php checked( ! empty( $posted['save_car'] ) || ! $posted ); ?>><span>Save this car to the customer's garage if it is new</span></label>
		</section>

		<section class="ui-step">
			<h3><span>3</span>Services</h3>
			<?php echo c1904_service_picker( $v['vehicle_type'] ? $v['vehicle_type'] : 'Sedan', $ids, $agreed, true ); // phpcs:ignore ?>
		</section>

		<section class="ui-step">
			<h3><span>4</span>Washer</h3>
			<?php if ( c1904_has_washers() ) : ?>
				<label class="ui-field"><span>Who washed the car?</span><select name="washer_id" required><?php echo c1904_washer_options( (int) ( $posted['washer_id'] ?? $e_washer ) ); // phpcs:ignore ?><?php echo $edit && $e_washer && ! c1904_washer_is_listed( $e_washer ) ? '<option value="' . (int) $e_washer . '" selected>' . esc_html( $edit->washer_name ) . ' (removed)</option>' : ''; // phpcs:ignore ?></select></label>
			<?php else : ?>
				<input type="hidden" name="washer_id" value="">
				<p class="ui-fine"><?php echo current_user_can( 'c1904_manage' ) ? 'No washers on the list yet. Add them under <b>More &rarr; Washers</b>, then you can pick who washed each car.' : 'No washers on the list yet. Ask a manager to add washers under More.'; // phpcs:ignore ?></p>
			<?php endif; ?>
		</section>

		<section class="ui-step">
			<h3><span>5</span>Time and payment</h3>
			<div class="ui-seg ui-seg--chips" role="radiogroup" aria-label="Time of day">
				<?php foreach ( array( 'MORNING' => 'Morning', 'AFTERNOON' => 'Afternoon', 'EVENING' => 'Evening' ) as $k => $l ) : ?>
					<label><input type="radio" name="time_of_day" value="<?php echo esc_attr( $k ); ?>" <?php checked( $v['time_of_day'], $k ); ?> required><span><?php echo esc_html( $l ); ?></span></label>
				<?php endforeach; ?>
			</div>
			<?php
			if ( function_exists( 'c1904_mb_log_box' ) ) {
				c1904_mb_log_box( $edit, $posted ); // A member's free wash (modules/membership-staff.php).
			}
			?>
			<div class="ui-pay" role="radiogroup" aria-label="Payment">
				<?php foreach ( array( 'CASH' => array( 'Cash', 'wallet' ), 'POS' => array( 'POS', 'tag' ), 'TRANSFER' => array( 'Transfer', 'phone' ), 'WALLET' => array( 'Wallet', 'user' ) ) as $k => $p ) : ?>
					<label class="ui-paybtn"><input type="radio" name="payment_method" value="<?php echo esc_attr( $k ); ?>" <?php checked( $v['payment_method'], $k ); ?> required <?php echo 'WALLET' === $k && ! $customer ? 'disabled' : ''; ?>><span><?php echo c1904_icon( $p[1] ); // phpcs:ignore ?><?php echo esc_html( $p[0] ); ?></span></label>
				<?php endforeach; ?>
			</div>
			<p class="ui-fine" data-wallet-hint><?php echo $customer ? '' : 'Wallet works once you pick a registered customer above.'; ?></p>
		</section>

		<section class="ui-step">
			<h3><span>6</span>Remark <small>optional</small></h3>
			<label class="ui-field"><span>Anything to note about this wash?</span><textarea name="remark" rows="2" placeholder="e.g. heavy stains, customer running late, scratch noticed on bumper…" maxlength="1000"><?php echo esc_textarea( $remark ); ?></textarea></label>
		</section>

		<div class="ui-dock" data-dock>
			<div class="ui-dock__sum"><small data-sum-count>Pick a service</small><b data-sum>₦0</b></div>
			<button class="ui-btn" type="submit"><?php echo $edit ? 'Save changes' : 'Save wash'; ?></button>
		</div>
	</form>
	<?php
}

/** Stat tiles for a set of washes. */
function c1904_staff_stats( $rows ) {
	$by    = array();
	$total = 0;
	foreach ( $rows as $w ) {
		$by[ $w->payment_method ] = ( $by[ $w->payment_method ] ?? 0 ) + $w->amount;
		$total                   += $w->amount;
	}
	echo '<div class="ui-stats"><div class="ui-stat ui-stat--hero"><span>Total</span><b data-count="' . (int) $total . '">' . esc_html( c1904_naira( $total ) ) . '</b><small>' . count( $rows ) . ' ' . ( 1 === count( $rows ) ? 'car' : 'cars' ) . '</small></div>';
	foreach ( c1904_payment_methods() as $k => $l ) {
		echo '<div class="ui-stat"><span>' . esc_html( str_replace( array( 'Customer wallet', 'POS / Card', 'Bank transfer' ), array( 'Wallet', 'POS', 'Transfer' ), $l ) ) . '</span><b data-count="' . (int) ( $by[ $k ] ?? 0 ) . '">' . esc_html( c1904_naira( $by[ $k ] ?? 0 ) ) . '</b></div>';
	}
	echo '</div>';
}

function c1904_staff_wash_cards( $rows ) {
	$manage = current_user_can( 'c1904_manage' );
	$trail  = c1904_wash_edits_for( wp_list_pluck( (array) $rows, 'id' ) );
	echo '<div class="ui-list">';
	if ( ! $rows ) {
		echo c1904_empty( 'drop', 'No washes yet', 'Logged washes show up here.', c1904_on_floor( 'carwash' ) ? '<a class="ui-btn ui-btn--sm" href="' . esc_url( c1904_staff_link( 'log' ) ) . '">Log a wash</a>' : '' ); // phpcs:ignore
	}
	foreach ( $rows as $w ) {
		$by   = get_userdata( $w->recorded_by );
		$void = 'VOID' === $w->status;
		?>
		<details class="ui-wash <?php echo $void ? 'is-void' : ''; ?>">
			<summary>
				<span class="ui-item__icon"><?php echo c1904_vehicle_icon( $w->vehicle_type ); // phpcs:ignore ?></span>
				<span class="ui-item__body"><b><?php echo esc_html( $w->client_name ? $w->client_name : 'Walk-in' ); ?><?php echo $w->customer_id || ! $w->client_name ? '' : ' <em class="ui-tag">Walk-in</em>'; // phpcs:ignore ?></b><small class="ui-wash__car"><?php echo esc_html( implode( ' · ', array_filter( array( $w->plate, trim( "$w->make $w->model" ), $w->vehicle_type ) ) ) ); ?></small><small><?php echo esc_html( $w->wash_name ); ?></small></span>
				<span class="ui-item__end"><b><?php echo esc_html( c1904_naira( $w->amount ) ); ?></b><small><?php echo esc_html( $void ? 'VOID' : c1904_label( array( 'POS' => 'POS', 'CASH' => 'Cash', 'TRANSFER' => 'Transfer', 'WALLET' => 'Wallet', 'MEMBER' => 'Membership' ), $w->payment_method ) . ' · ' . mysql2date( 'g:i a', $w->created_at ) ); ?></small></span>
			</summary>
			<dl>
				<dt>Client</dt><dd><?php echo esc_html( $w->client_name . ( $w->client_phone ? ' · ' . $w->client_phone : '' ) . ( $w->customer_id ? ' · ' . c1904_customer_code( $w->customer_id ) : '' ) ); ?></dd>
				<dt>Car</dt><dd><?php echo esc_html( implode( ' · ', array_filter( array( trim( "$w->make $w->model" ), $w->year, $w->color, $w->vehicle_type ) ) ) ); ?></dd>
				<dt>When</dt><dd><?php echo esc_html( mysql2date( 'D j M, g:i a', $w->created_at ) . ' · ' . c1904_label( c1904_times_of_day(), $w->time_of_day ) ); ?></dd>
				<dt>Logged by</dt><dd><?php echo esc_html( $by ? $by->display_name : '' ); ?></dd>
				<?php if ( $void ) : ?><dt>Voided</dt><dd><?php echo esc_html( $w->void_reason ); ?></dd><?php endif; ?>
			</dl>
			<?php $rem = isset( $w->remark ) ? (string) $w->remark : ''; ?>
			<?php if ( $void ) : ?>
				<?php if ( '' !== trim( $rem ) ) : ?><p class="ui-wash__remark"><?php echo c1904_icon( 'edit' ); // phpcs:ignore ?><span><?php echo nl2br( esc_html( $rem ) ); ?></span></p><?php endif; ?>
			<?php else : ?>
				<form method="post" class="ui-remarkform" data-busy>
					<?php echo c1904_s_nonce( 'wash_remark' ); // phpcs:ignore ?>
					<input type="hidden" name="wash_id" value="<?php echo (int) $w->id; ?>">
					<label class="ui-field"><span>Remark <small>optional</small></span><textarea name="remark" rows="2" placeholder="Closing remark, what you observed, anything to escalate…" maxlength="1000"><?php echo esc_textarea( $rem ); ?></textarea></label>
					<button class="ui-btn ui-btn--sm ui-btn--ghost"><?php echo '' !== trim( $rem ) ? 'Update remark' : 'Add remark'; ?></button>
				</form>
			<?php endif; ?>
			<?php if ( c1904_can_edit_wash( $w ) ) : ?>
				<p class="ui-wash__edit"><a class="ui-btn ui-btn--sm ui-btn--ghost" href="<?php echo esc_url( c1904_staff_link( 'log', array( 'edit' => (int) $w->id ) ) ); ?>"><?php echo c1904_icon( 'edit' ); // phpcs:ignore ?>Edit this wash</a></p>
			<?php endif; ?>
			<?php if ( ! empty( $trail[ (int) $w->id ] ) ) : $last = $trail[ (int) $w->id ][0]; ?>
				<p class="ui-wash__trail"><?php echo c1904_icon( 'edit' ); // phpcs:ignore ?> Edited <?php echo count( $trail[ (int) $w->id ] ) > 1 ? count( $trail[ (int) $w->id ] ) . ' times' : 'once'; ?>, last by <b><?php echo esc_html( $last->editor_name ); ?></b> on <?php echo esc_html( mysql2date( 'j M, g:i a', $last->created_at ) ); ?>.
				<?php if ( $manage ) : foreach ( $trail[ (int) $w->id ] as $t ) : ?>
					<br><b><?php echo esc_html( $t->editor_name ); ?></b> · <?php echo esc_html( mysql2date( 'j M g:i a', $t->created_at ) ); ?>:
					<?php foreach ( (array) json_decode( $t->changes, true ) as $c ) : ?><?php echo esc_html( $c[0] . ' ' . $c[1] . ' → ' . $c[2] ); ?>; <?php endforeach; ?>
				<?php endforeach; endif; ?></p>
			<?php endif; ?>
			<?php if ( $manage && ! $void ) : ?>
				<form method="post" class="ui-voidform" data-void>
					<?php echo c1904_s_nonce( 'void_wash' ); // phpcs:ignore ?>
					<input type="hidden" name="wash_id" value="<?php echo (int) $w->id; ?>">
					<input type="text" name="reason" required placeholder="Reason for voiding" aria-label="Reason for voiding" data-suggest="reason">
					<button class="ui-btn ui-btn--sm ui-btn--danger">Void<?php echo 'WALLET' === $w->payment_method ? ' and refund' : ''; ?></button>
				</form>
			<?php endif; ?>
		</details>
		<?php
	}
	echo '</div>';
}

function c1904_staff_screen_today() {
	$all = c1904_washes_between( c1904_today(), c1904_today() );
	$ok  = array_filter( $all, fn( $w ) => 'OK' === $w->status );
	echo '<p class="ui-date">' . esc_html( current_time( 'l j F' ) ) . '</p>';
	c1904_daily_banner();
	c1904_staff_stats( $ok );
	$n = count( c1904_bookings_for_date( c1904_today() ) );
	if ( $n ) {
		echo '<a class="ui-cta" href="' . esc_url( c1904_staff_link( 'bookings' ) ) . '">' . c1904_icon( 'calendar' ) . '<span><b>' . (int) $n . ' booked for today</b><small>' . ( c1904_on_floor( 'carwash' ) ? 'Tap a booking to start the wash with details filled in.' : 'See who is coming in and when.' ) . '</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Washes</h3></div>';
	c1904_staff_wash_cards( $all );
	echo '</section>';
	if ( c1904_on_floor( 'carwash' ) ) {
		echo '<a class="ui-fab" href="' . esc_url( c1904_staff_link( 'log' ) ) . '">' . c1904_icon( 'plus' ) . '<span>Log a wash</span></a>'; // phpcs:ignore
	} elseif ( is_super_admin() ) {
		echo '<p class="ui-fine"><a class="ui-btn ui-btn--sm ui-btn--ghost" href="' . esc_url( c1904_staff_link( 'log', array( 'missed' => 1 ) ) ) . '">' . c1904_icon( 'plus' ) . 'Add a missed wash</a></p>'; // phpcs:ignore
	}
}

function c1904_staff_screen_bookings() {
	$any = false;
	for ( $i = 0; $i < 7; $i++ ) {
		$date = gmdate( 'Y-m-d', strtotime( c1904_today() . " +$i day" ) );
		$rows = c1904_bookings_for_date( $date );
		if ( ! $rows ) {
			continue;
		}
		$any = true;
		echo '<section class="ui-sec"><div class="ui-sec__head"><h3>' . esc_html( 0 === $i ? 'Today' : ( 1 === $i ? 'Tomorrow' : mysql2date( 'l j M', $date ) ) ) . '</h3><span class="ui-count">' . count( $rows ) . '</span></div><div class="ui-list">';
		foreach ( $rows as $b ) {
			$u     = get_userdata( $b->user_id );
			$items = c1904_row_items( $b );
			?>
			<div class="ui-bk">
				<span class="ui-item__icon"><?php echo c1904_vehicle_icon( $b->vehicle_type ); // phpcs:ignore ?></span>
				<span class="ui-item__body">
					<b><?php echo esc_html( c1904_label( c1904_times_of_day(), $b->time_of_day ) . ' · ' . ( $u ? $u->display_name : '' ) ); ?></b>
					<small><?php echo esc_html( trim( "$b->make $b->model" ) . ' · ' . $b->plate . ( $b->vehicle_type ? ' · ' . $b->vehicle_type : '' ) ); ?></small>
					<small><?php echo esc_html( c1904_items_label( $items ) . ' · ' . c1904_items_estimate( $items ) ); ?></small>
					<?php if ( $b->notes ) : ?><small class="ui-quote">“<?php echo esc_html( $b->notes ); ?>”</small><?php endif; ?>
				</span>
				<?php if ( 0 === $i && c1904_on_floor( 'carwash' ) ) : ?>
					<a class="ui-btn ui-btn--sm" href="<?php echo esc_url( c1904_staff_link( 'log', array( 'booking' => $b->id ) ) ); ?>">Start</a>
				<?php endif; ?>
			</div>
			<?php
		}
		echo '</div></section>';
	}
	if ( ! $any ) {
		echo c1904_empty( 'calendar', 'No bookings this week', 'When customers book in the app, they show up here.' ); // phpcs:ignore
	}
}

function c1904_staff_screen_customers() {
	$q = sanitize_text_field( wp_unslash( $_GET['q'] ?? '' ) );
	?>
	<form method="get" class="ui-searchbar">
		<input type="hidden" name="tab" value="customers">
		<label class="ui-search"><?php echo c1904_icon( 'search' ); // phpcs:ignore ?><input type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="Name, phone, plate or 1904-ID" aria-label="Find a customer" data-suggest="customer" data-suggest-open data-suggest-empty="No customer matches that yet."></label>
		<button class="ui-btn ui-btn--sm">Find</button>
	</form>
	<?php
	if ( ! $q ) {
		c1904_staff_customer_list();
		return;
	}
	echo '<a class="ui-backlink" href="' . esc_url( c1904_staff_link( 'customers' ) ) . '">' . c1904_icon( 'back' ) . 'All customers</a>'; // phpcs:ignore
	$found = c1904_find_customers( $q, 20 );
	if ( ! $found ) {
		echo c1904_empty( 'search', 'No match for “' . $q . '”', 'Check the spelling, or try their phone number or plate.' ); // phpcs:ignore
	}
	foreach ( $found as $c ) {
		?>
		<article class="ui-card ui-cust">
			<div class="ui-cust__head">
				<?php echo c1904_avatar( (int) $c['id'] ); // phpcs:ignore ?>
				<span><b><?php echo esc_html( $c['name'] ); ?></b><small><?php echo esc_html( $c['code'] . ' · ' . $c['phone'] ); ?></small><small><?php echo esc_html( $c['email'] ); ?></small></span>
				<span class="ui-cust__bal"><small>Wallet</small><b><?php echo esc_html( c1904_naira( $c['balance'] ) ); ?></b></span>
			</div>
			<?php if ( $c['cars'] ) : ?>
				<div class="ui-hscroll">
					<?php foreach ( $c['cars'] as $car ) : ?>
						<span class="ui-carchip"><?php echo c1904_vehicle_icon( $car['type'] ); // phpcs:ignore ?><b><?php echo esc_html( trim( $car['make'] . ' ' . $car['model'] ) ); ?></b><small><?php echo esc_html( $car['plate'] ); ?></small></span>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<form method="post" class="ui-topup" data-confirm="Add {amount} to this customer's wallet, paid by {method}?" data-confirm-title="Top up wallet" data-confirm-ok="Top up" data-tone="money">
				<?php echo c1904_s_nonce( 'counter_topup' ); // phpcs:ignore ?>
				<input type="hidden" name="customer_id" value="<?php echo (int) $c['id']; ?>">
				<label class="ui-field"><span>Top up at counter (₦)</span><input type="number" name="amount" min="100" step="100" inputmode="numeric" required></label>
				<div class="ui-seg ui-seg--chips">
					<?php foreach ( array( 'CASH' => 'Cash', 'POS' => 'POS', 'TRANSFER' => 'Transfer' ) as $k => $l ) : ?>
						<label><input type="radio" name="method" value="<?php echo esc_attr( $k ); ?>" <?php checked( 'POS', $k ); ?>><span><?php echo esc_html( $l ); ?></span></label>
					<?php endforeach; ?>
				</div>
				<button class="ui-btn ui-btn--block">Add to wallet</button>
			</form>
			<details class="ui-more">
				<summary>Wash history</summary>
				<?php
				global $wpdb;
				$washes = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . c1904_table( 'washes' ) . " WHERE customer_id = %d AND status = 'OK' ORDER BY id DESC LIMIT 20", $c['id'] ) ); // phpcs:ignore
				if ( ! $washes ) {
					echo '<p class="ui-fine">No washes yet.</p>';
				}
				foreach ( $washes as $w ) {
					echo '<div class="ui-item"><span class="ui-item__body"><b>' . esc_html( $w->wash_name ) . '</b><small>' . esc_html( mysql2date( 'j M Y', $w->created_at ) . ' · ' . $w->plate . ' · ' . trim( "$w->make $w->model" ) ) . '</small></span><span class="ui-item__end"><b>' . esc_html( c1904_naira( $w->amount ) ) . '</b></span></div>';
				}
				?>
			</details>
			<details class="ui-more">
				<summary>Wallet history</summary>
				<?php
				$hist = c1904_wallet_history( $c['id'], 20 );
				if ( ! $hist ) {
					echo '<p class="ui-fine">No transactions yet.</p>';
				}
				foreach ( $hist as $t ) {
					echo '<div class="ui-item"><span class="ui-item__body"><b>' . esc_html( $t->description ) . '</b><small>' . esc_html( mysql2date( 'j M Y g:i a', $t->created_at ) ) . '</small></span><span class="ui-item__end"><b class="' . ( $t->amount < 0 ? 'is-out' : 'is-in' ) . '">' . esc_html( ( $t->amount < 0 ? '−' : '+' ) . c1904_naira( abs( $t->amount ) ) ) . '</b></span></div>';
				}
				?>
			</details>
		</article>
		<?php
	}
}

/** Every registered customer, A to Z, 40 a page. Tapping one opens their card. */
function c1904_staff_customer_list() {
	global $wpdb;
	$per  = 40;
	$page = max( 1, (int) ( $_GET['pg'] ?? 1 ) );
	$uq   = new WP_User_Query(
		array(
			'blog_id'     => 0,
			'meta_key'    => 'c1904_customer',
			'meta_value'  => '1',
			'orderby'     => 'display_name',
			'order'       => 'ASC',
			'number'      => $per,
			'offset'      => ( $page - 1 ) * $per,
			'count_total' => true,
			'fields'      => array( 'ID', 'display_name', 'user_email' ),
		)
	);
	$total = (int) $uq->get_total();
	if ( ! $total ) {
		echo c1904_empty( 'users', 'No customers yet', 'Customers show up here once they sign up in the app.' ); // phpcs:ignore
		return;
	}
	$ids   = array_map( fn( $u ) => (int) $u->ID, $uq->get_results() );
	$plates = array();
	if ( $ids ) {
		foreach ( $wpdb->get_results( 'SELECT user_id, plate FROM ' . c1904_table( 'cars' ) . ' WHERE user_id IN (' . implode( ',', $ids ) . ') ORDER BY id' ) as $c ) { // phpcs:ignore -- ids are ints.
			$plates[ $c->user_id ][] = $c->plate;
		}
	}
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>All customers</h3><span class="ui-count">' . (int) $total . '</span></div><div class="ui-list ui-custlist">';
	$letter = '';
	foreach ( $uq->get_results() as $u ) {
		$l = strtoupper( substr( $u->display_name, 0, 1 ) );
		if ( $l !== $letter ) {
			$letter = $l;
			echo '<div class="ui-custlist__letter">' . esc_html( $l ) . '</div>';
		}
		$phone = (string) get_user_meta( $u->ID, 'c1904_phone', true );
		$cars  = $plates[ $u->ID ] ?? array();
		echo '<a class="ui-item" href="' . esc_url( c1904_staff_link( 'customers', array( 'q' => c1904_customer_code( $u->ID ) ) ) ) . '">';
		echo c1904_avatar( $u ); // phpcs:ignore
		echo '<span class="ui-item__body"><b>' . esc_html( $u->display_name ) . '</b><small>' . esc_html( implode( ' · ', array_filter( array( c1904_customer_code( $u->ID ), $phone ) ) ) ) . '</small>';
		echo '<small>' . esc_html( $cars ? implode( ', ', array_slice( $cars, 0, 3 ) ) . ( count( $cars ) > 3 ? ' +' . ( count( $cars ) - 3 ) : '' ) : 'No cars yet' ) . '</small></span>';
		echo '<span class="ui-item__end"><b>' . esc_html( c1904_naira( c1904_wallet_balance( $u->ID ) ) ) . '</b><small>wallet</small></span>';
		echo '</a>';
	}
	echo '</div>';
	$pages = (int) ceil( $total / $per );
	if ( $pages > 1 ) {
		echo '<nav class="ui-pager">';
		if ( $page > 1 ) {
			echo '<a class="ui-btn ui-btn--ghost ui-btn--sm" href="' . esc_url( c1904_staff_link( 'customers', array( 'pg' => $page - 1 ) ) ) . '">Previous</a>';
		}
		echo '<span>Page ' . (int) $page . ' of ' . (int) $pages . '</span>';
		if ( $page < $pages ) {
			echo '<a class="ui-btn ui-btn--ghost ui-btn--sm" href="' . esc_url( c1904_staff_link( 'customers', array( 'pg' => $page + 1 ) ) ) . '">Next</a>';
		}
		echo '</nav>';
	}
	echo '</section>';
}

function c1904_staff_screen_more() {
	if ( function_exists( 'c1904_hub_route' ) && c1904_hub_route() ) {
		return; // Settings hub (settings-hub.php).
	}
	$u = wp_get_current_user();
	c1904_profile_head( $u, c1904_role_label( $u ) . ' · ' . $u->user_email );
	echo '<nav class="ui-menu">';
	if ( function_exists( 'c1904_hub_more_link' ) ) {
		echo c1904_hub_more_link(); // phpcs:ignore
	}
	if ( current_user_can( 'c1904_ceo' ) ) {
		$open = c1904_concern_counts( $u->ID );
		$new  = (int) $open['NEW'];
		echo '<a href="' . esc_url( c1904_staff_link( 'concerns' ) ) . '">' . c1904_icon( 'flag' ) . '<span>Staff reports <small>Private</small></span>' . ( $new ? '<span class="ui-badge">' . $new . ' new</span>' : '' ) . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	if ( current_user_can( 'c1904_hr_review' ) && ! c1904_hr_only() ) {
		echo '<a href="' . esc_url( c1904_staff_link( 'hr_home' ) ) . '">' . c1904_icon( 'clock' ) . '<span>HR desk <small>Clock-ins, people, selfies</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	if ( current_user_can( 'c1904_finance' ) && ! c1904_finance_only() ) {
		echo '<a href="' . esc_url( c1904_staff_link( 'fin_today' ) ) . '">' . c1904_icon( 'wallet' ) . '<span>Finance desk <small>Money in, profit, audit</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	if ( c1904_multi_unit() ) {
		echo '<a href="' . esc_url( c1904_staff_link( 'hub' ) ) . '">' . c1904_icon( 'chart' ) . '<span>Overview <small>Car Wash and Cafe together</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	if ( c1904_in_unit( 'cafe' ) ) {
		echo '<a href="' . esc_url( home_url( '/?app=cafe' ) ) . '">' . c1904_icon( 'cup' ) . '<span>1904 Cafe app <small>' . ( c1904_on_floor( 'cafe' ) ? 'Counter, orders' : 'Orders' ) . ( current_user_can( 'c1904_manage' ) ? ', menu, sales' : '' ) . '</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	if ( current_user_can( 'c1904_manage' ) && c1904_in_unit( 'carwash' ) ) {
		echo '<a href="' . esc_url( c1904_staff_link( 'customers' ) ) . '">' . c1904_icon( 'users' ) . '<span>Customers and wallets <small>Balances, top-ups, history</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	if ( current_user_can( 'c1904_manage' ) ) {
		echo '<a href="' . esc_url( c1904_staff_link( 'dashboard' ) ) . '">' . c1904_icon( 'spark' ) . '<span>Dashboard and highs</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
		if ( current_user_can( 'c1904_expenses' ) ) {
			echo '<a href="' . esc_url( c1904_staff_link( 'expenses' ) ) . '">' . c1904_icon( 'receipt' ) . '<span>Expenses</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
		}
		echo '<a href="' . esc_url( c1904_staff_link( 'reports' ) ) . '">' . c1904_icon( 'chart' ) . '<span>Reports and Excel export</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
		echo '<a href="' . esc_url( c1904_staff_link( 'team' ) ) . '">' . c1904_icon( 'users' ) . '<span>Staff accounts</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
		echo '<a href="' . esc_url( c1904_staff_link( 'washers' ) ) . '">' . c1904_icon( 'user' ) . '<span>Washers</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
		echo '<a href="' . esc_url( c1904_staff_link( 'pay' ) ) . '">' . c1904_icon( 'wallet' ) . '<span>Washer pay <small>40% per wash, by week</small></span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	if ( current_user_can( 'manage_network_options' ) ) {
		echo '<a href="' . esc_url( c1904_staff_link( 'settings' ) ) . '">' . c1904_icon( 'tag' ) . '<span>Prices and settings</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	}
	echo '<a href="' . esc_url( c1904_staff_link( 'profile' ) ) . '">' . c1904_icon( 'user' ) . '<span>Edit profile, photo, phone and email</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	$unread = c1904_concern_unread( $u->ID );
	echo '<a href="' . esc_url( c1904_staff_link( 'report' ) . ( $unread ? '#mine' : '' ) ) . '">' . c1904_icon( 'lock' ) . '<span>Report a concern <small>' . ( $unread ? 'The CEO replied to you' : 'Private, to the CEO' ) . '</small></span>' . ( $unread ? '<span class="ui-badge ui-badge--blue">' . $unread . ' new</span>' : '' ) . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	echo '<a href="' . esc_url( c1904_app_url( '/' ) ) . '">' . c1904_icon( 'globe' ) . '<span>Open the customer app</span>' . c1904_icon( 'chevron' ) . '</a>'; // phpcs:ignore
	echo '<button type="button" data-install hidden>' . c1904_icon( 'download' ) . '<span>Add to home screen</span>' . c1904_icon( 'chevron' ) . '</button>'; // phpcs:ignore
	echo c1904_theme_picker(); // phpcs:ignore
	echo '</nav>';
	c1904_password_change_card();
	echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( wp_logout_url( home_url( '/' ) ) ) . '">' . c1904_icon( 'logout' ) . 'Log out</a>'; // phpcs:ignore
}

function c1904_staff_screen_reports() {
	$today  = c1904_today();
	$ranges = array(
		'Today'      => array( $today, $today ),
		'This week'  => array( gmdate( 'Y-m-d', strtotime( 'monday this week', strtotime( $today ) ) ), $today ),
		'This month' => array( gmdate( 'Y-m-01', strtotime( $today ) ), $today ),
		'Last month' => array( gmdate( 'Y-m-01', strtotime( 'first day of last month', strtotime( $today ) ) ), gmdate( 'Y-m-t', strtotime( 'first day of last month', strtotime( $today ) ) ) ),
	);
	$from   = sanitize_text_field( wp_unslash( $_GET['from'] ?? $ranges['This month'][0] ) );
	$to     = sanitize_text_field( wp_unslash( $_GET['to'] ?? $today ) );
	$rows   = c1904_washes_between( $from, $to );
	$ok     = array_filter( $rows, fn( $w ) => 'OK' === $w->status );
	echo '<div class="ui-hscroll ui-ranges">';
	foreach ( $ranges as $l => $r ) {
		echo '<a class="ui-chip ' . ( $r[0] === $from && $r[1] === $to ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'reports', array( 'from' => $r[0], 'to' => $r[1] ) ) ) . '">' . esc_html( $l ) . '</a>';
	}
	echo '</div><form method="get" class="ui-daterange"><input type="hidden" name="tab" value="reports"><label class="ui-field"><span>From</span><input type="date" name="from" value="' . esc_attr( $from ) . '"></label><label class="ui-field"><span>To</span><input type="date" name="to" value="' . esc_attr( $to ) . '"></label><button class="ui-btn ui-btn--sm">Show</button></form>';
	c1904_staff_stats( $ok );

	$svc = array();
	$veh = array();
	foreach ( $ok as $w ) {
		foreach ( c1904_row_items( $w ) as $it ) {
			$n          = $it['name'];
			$svc[ $n ]  = array( ( $svc[ $n ][0] ?? 0 ) + 1, ( $svc[ $n ][1] ?? 0 ) + (int) $it['amount'] );
		}
		$t         = $w->vehicle_type ? $w->vehicle_type : 'Not set';
		$veh[ $t ] = array( ( $veh[ $t ][0] ?? 0 ) + 1, ( $veh[ $t ][1] ?? 0 ) + (int) $w->amount );
	}
	uasort( $svc, fn( $a, $b ) => $b[1] <=> $a[1] );
	$max = $svc ? max( array_column( $svc, 1 ) ) : 1;
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>By vehicle</h3></div><div class="ui-vehstats">';
	foreach ( c1904_vehicle_types() as $t ) {
		echo '<div>' . c1904_icon( $t ) . '<b>' . (int) ( $veh[ $t ][0] ?? 0 ) . '</b><small>' . esc_html( $t ) . '</small><small>' . esc_html( c1904_naira( $veh[ $t ][1] ?? 0 ) ) . '</small></div>'; // phpcs:ignore
	}
	echo '</div></section><section class="ui-sec"><div class="ui-sec__head"><h3>By service</h3></div><div class="ui-card ui-bars">';
	if ( ! $svc ) {
		echo '<p class="ui-fine">No washes in this period.</p>';
	}
	foreach ( $svc as $name => $t ) {
		echo '<div class="ui-bar"><span>' . esc_html( $name ) . ' <small>× ' . (int) $t[0] . '</small></span><b>' . esc_html( c1904_naira( $t[1] ) ) . '</b><i style="width:' . esc_attr( max( 3, round( $t[1] / max( 1, $max ) * 100 ) ) ) . '%"></i></div>';
	}
	echo '</div></section>';
	echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( add_query_arg( array( 'c1904_csv' => 1, 'from' => $from, 'to' => $to, '_c1904' => wp_create_nonce( 'c1904_csv' ) ), home_url( '/' ) ) ) . '">' . c1904_icon( 'download' ) . 'Download for Excel (CSV)</a>'; // phpcs:ignore
	// A month is hundreds of cards (over 1 MB of page), so the newest show first and the rest on request.
	$total = count( $rows );
	$cut   = $total > 60 && ! isset( $_GET['all'] ); // phpcs:ignore WordPress.Security.NonceVerification
	echo '<section class="ui-sec" id="washes"><div class="ui-sec__head"><h3>All washes</h3></div>';
	c1904_staff_wash_cards( $cut ? array_slice( $rows, 0, 40 ) : $rows );
	if ( $cut ) {
		echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( c1904_staff_link( 'reports', array( 'from' => $from, 'to' => $to, 'all' => 1 ) ) . '#washes' ) . '">Show all ' . (int) $total . ' washes</a>';
	}
	echo '</section>';
}

/** Whether a staff member has the app on their phone yet. */
function c1904_install_chip( $uid ) {
	$at = c1904_app_installed( $uid );
	if ( ! $at ) {
		return '<span class="ui-chipline is-no">' . c1904_icon( 'download' ) . 'App not installed yet</span>';
	}
	$plat = array( 'android' => 'Android', 'ios' => 'iPhone', 'desktop' => 'computer' )[ (string) get_user_meta( $uid, 'c1904_app_platform', true ) ] ?? '';
	return '<span class="ui-chipline is-yes">' . c1904_icon( 'check' ) . 'App installed' . ( $plat ? ' on ' . esc_html( $plat ) : '' ) . ' · ' . esc_html( mysql2date( 'j M', $at ) ) . '</span>';
}

function c1904_staff_screen_team() {
	$users = get_users( array( 'role__in' => array( 'c1904_clerk', 'c1904_admin', 'c1904_cashier', 'c1904_manager', 'c1904_ceo', 'c1904_accountant', 'c1904_cfo', 'c1904_hr', 'c1904_waiter', 'c1904_kitchen', 'c1904_chef', 'c1904_linechef', 'c1904_assistant', 'c1904_barista' ) ) );
	$boss  = current_user_can( 'c1904_ceo' );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Team</h3></div><div class="ui-list">';
	if ( ! $users ) {
		echo c1904_empty( 'users', 'No clerks yet', 'Add your first clerk below. They log in on their phone with their email.' ); // phpcs:ignore
	}
	foreach ( $users as $u ) {
		$role = c1904_role_label( $u );
		$cafe_names = array( 'c1904_waiter' => 'Waiter', 'c1904_kitchen' => "Café Manager", 'c1904_chef' => 'Head Chef', 'c1904_linechef' => 'Chef', 'c1904_assistant' => 'Assistant Chef', 'c1904_barista' => 'Barista' );
		$is_cafe_role = false;
		foreach ( $cafe_names as $rk => $rl ) {
			if ( in_array( $rk, (array) $u->roles, true ) ) {
				$role         = $rl;
				$is_cafe_role = true;
			}
		}
		$tel = (string) get_user_meta( $u->ID, 'c1904_phone', true );
		echo '<div class="ui-item">' . c1904_avatar( $u ) . '<span class="ui-item__body"><b>' . esc_html( $u->display_name ) . '</b><small>' . esc_html( implode( ' · ', array_filter( array( $role, $u->user_email, $tel ) ) ) ) . '</small>' . c1904_install_chip( $u->ID );
		if ( $boss && ! $is_cafe_role && (int) $u->ID !== get_current_user_id() && ! is_super_admin( $u->ID ) && ! in_array( 'administrator', (array) $u->roles, true ) ) {
			// CEO and super admins can move anyone between Clerk, Manager and CEO (0.9.1).
			$cur = 'c1904_clerk';
			foreach ( array( 'c1904_ceo', 'c1904_cfo', 'c1904_accountant', 'c1904_hr', 'c1904_manager', 'c1904_admin', 'c1904_cashier' ) as $rr ) {
				if ( in_array( $rr, (array) $u->roles, true ) ) {
					$cur = $rr;
					break;
				}
			}
			echo '<form method="post" class="ui-roleform" data-confirm="Make ' . esc_attr( $u->display_name ) . ' a {role}? We will email them a guide to their new access." data-confirm-title="Change role" data-confirm-ok="Change role" data-tone="role">' . c1904_s_nonce( 'change_role' ) . '<input type="hidden" name="user_id" value="' . (int) $u->ID . '"><label><select name="role" aria-label="Role for ' . esc_attr( $u->display_name ) . '">'; // phpcs:ignore
			foreach ( array( 'c1904_clerk' => 'Clerk', 'c1904_admin' => 'Admin', 'c1904_cashier' => 'Cashier', 'c1904_manager' => 'Manager', 'c1904_ceo' => 'CEO', 'c1904_accountant' => 'Accountant', 'c1904_cfo' => 'CFO', 'c1904_hr' => 'HR' ) as $k => $l ) {
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $cur, $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></label><button class="ui-btn ui-btn--sm ui-btn--ghost">Change role</button></form>';
		}
		if ( ! is_super_admin( $u->ID ) && ! user_can( $u, 'c1904_ceo' ) && ( $boss || ! user_can( $u, 'c1904_manage' ) ) ) {
			// Which side they work at (Car Wash, Cafe, or Both for managers).
			$unit = c1904_unit_of( $u->ID );
			echo '<form method="post" class="ui-roleform" data-busy>' . c1904_s_nonce( 'set_unit' ) . '<input type="hidden" name="user_id" value="' . (int) $u->ID . '"><label><select name="unit" aria-label="Works at, ' . esc_attr( $u->display_name ) . '">'; // phpcs:ignore
			foreach ( c1904_unit_labels() as $k => $l ) {
				if ( 'both' === $k && ! user_can( $u, 'c1904_manage' ) ) {
					continue;
				}
				echo '<option value="' . esc_attr( $k ) . '"' . selected( $unit, $k, false ) . '>' . esc_html( $l ) . '</option>';
			}
			echo '</select></label><button class="ui-btn ui-btn--sm ui-btn--ghost">Save side</button></form>';
		} else {
			echo '<small>Works at: Car Wash and Cafe</small>';
		}
		echo '</span>';
		if ( ! $boss && ( user_can( $u, 'c1904_manage' ) || user_can( $u, 'c1904_ceo' ) ) ) { // Managers can only remove clerks.
			echo '</div>';
			continue;
		}
		echo '<form method="post" data-confirm="Remove staff access for ' . esc_attr( $u->display_name ) . '? They will no longer be able to use the staff app." data-confirm-title="Remove staff access" data-confirm-ok="Remove" data-tone="danger">' . c1904_s_nonce( 'remove_staff' ) . '<input type="hidden" name="user_id" value="' . (int) $u->ID . '"><button class="ui-iconbtn" aria-label="Remove">' . c1904_icon( 'trash' ) . '</button></form></div>'; // phpcs:ignore
	}
	echo '</div></section>';
	?>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Add a staff member</h3></div>
		<form method="post" class="ui-card ui-form" data-busy>
			<?php echo c1904_s_nonce( 'add_staff' ); // phpcs:ignore ?>
			<label class="ui-field"><span>Name</span><input type="text" name="name" required autocapitalize="words"></label>
			<label class="ui-field"><span>Email</span><input type="email" name="email" required inputmode="email"></label>
			<label class="ui-field"><span>Starting password <small>optional</small></span><input type="text" name="password" minlength="8" autocomplete="new-password" placeholder="Leave blank to let them choose"></label>
			<div class="ui-seg ui-seg--chips">
				<label><input type="radio" name="role" value="c1904_clerk" checked><span>Clerk</span></label>
				<label><input type="radio" name="role" value="c1904_admin"><span>Admin</span></label>
				<label><input type="radio" name="role" value="c1904_cashier"><span>Cashier</span></label>
				<?php if ( $boss ) : // Only the CEO and super admins can add managers and CEOs. ?>
				<label><input type="radio" name="role" value="c1904_manager"><span>Manager</span></label>
				<label><input type="radio" name="role" value="c1904_ceo"><span>CEO</span></label>
				<label><input type="radio" name="role" value="c1904_accountant"><span>Accountant</span></label>
				<label><input type="radio" name="role" value="c1904_cfo"><span>CFO</span></label>
				<label><input type="radio" name="role" value="c1904_hr"><span>HR</span></label>
				<?php endif; ?>
			</div>
			<p class="ui-fine" style="margin-bottom:6px!important">Works at</p>
			<div class="ui-seg ui-seg--chips">
				<label><input type="radio" name="unit" value="carwash" checked><span>Car Wash</span></label>
				<label><input type="radio" name="unit" value="cafe"><span>Cafe</span></label>
				<?php if ( $boss ) : ?><label><input type="radio" name="unit" value="both"><span>Both</span></label><?php endif; ?>
			</div>
			<p class="ui-fine"><?php echo $boss ? 'Clerks log washes, bookings and top-ups. Managers can also see reports, void washes, add clerks and log expenses. The CEO sees everything a manager does, can add managers and CEOs, and can change anyone&rsquo;s role from the team list above.' : 'Clerks log washes, bookings and top-ups. Only the CEO can add managers.'; ?> We email them a welcome guide with a link to set their own password, and let you know once they are added.</p>
			<button class="ui-btn ui-btn--block">Add staff</button>
		</form>
	</section>
	<?php
}

/** Manage the list of washers (the people who physically wash the cars). Managers, CEO and super admins. */
function c1904_staff_screen_washers() {
	$washers = c1904_washers( true );
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>Washers</h3></div><div class="ui-list">';
	if ( ! $washers ) {
		echo c1904_empty( 'users', 'No washers yet', 'Add the people who wash the cars below. The clerk then picks who washed each car when logging a wash.' ); // phpcs:ignore
	}
	foreach ( $washers as $w ) {
		echo '<div class="ui-item">' . c1904_icon( 'user' ) . '<span class="ui-item__body"><b>' . esc_html( $w->name ) . '</b>' . ( $w->phone ? '<small>' . esc_html( $w->phone ) . '</small>' : '' ) . '</span>'; // phpcs:ignore
		echo '<form method="post" data-confirm="Remove ' . esc_attr( $w->name ) . ' from the washer list? Past washes and pay stay, but they cannot be picked for new washes." data-confirm-title="Remove washer" data-confirm-ok="Remove" data-tone="danger">' . c1904_s_nonce( 'remove_washer' ) . '<input type="hidden" name="washer_id" value="' . (int) $w->id . '"><button class="ui-iconbtn" aria-label="Remove ' . esc_attr( $w->name ) . '">' . c1904_icon( 'trash' ) . '</button></form></div>'; // phpcs:ignore
	}
	echo '</div></section>';
	?>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Add a washer</h3></div>
		<form method="post" class="ui-card ui-form" data-busy>
			<?php echo c1904_s_nonce( 'add_washer' ); // phpcs:ignore ?>
			<label class="ui-field"><span>Name</span><input type="text" name="washer_name" required autocapitalize="words"></label>
			<label class="ui-field"><span>Phone <small>optional</small></span><input type="tel" name="washer_phone" inputmode="tel"></label>
			<p class="ui-fine">Washers are the people who physically wash the cars. When logging a wash, the clerk picks who did it. Each washer earns 40% of every wash they do &mdash; see <b>Washer pay</b> under More.</p>
			<button class="ui-btn ui-btn--block">Add washer</button>
		</form>
	</section>
	<?php
}

/** Weekly washer pay: each washer earns 40% of every wash they do. Managers, CEO and super admins. */
function c1904_staff_screen_pay() {
	$today = c1904_today();
	list( $cw_from, $cw_to ) = c1904_week_range( $today );
	list( $lw_from, $lw_to ) = c1904_week_range( gmdate( 'Y-m-d', strtotime( $cw_from . ' -1 day' ) ) );
	$from   = sanitize_text_field( wp_unslash( $_GET['from'] ?? $cw_from ) );
	$to     = sanitize_text_field( wp_unslash( $_GET['to'] ?? $cw_to ) );
	$ranges = array( 'This week' => array( $cw_from, $cw_to ), 'Last week' => array( $lw_from, $lw_to ) );
	echo '<div class="ui-hscroll ui-ranges">';
	foreach ( $ranges as $l => $r ) {
		echo '<a class="ui-chip ' . ( $r[0] === $from && $r[1] === $to ? 'is-on' : '' ) . '" href="' . esc_url( c1904_staff_link( 'pay', array( 'from' => $r[0], 'to' => $r[1] ) ) ) . '">' . esc_html( $l ) . '</a>'; // phpcs:ignore
	}
	echo '</div><form method="get" class="ui-daterange"><input type="hidden" name="tab" value="pay"><label class="ui-field"><span>From</span><input type="date" name="from" value="' . esc_attr( $from ) . '"></label><label class="ui-field"><span>To</span><input type="date" name="to" value="' . esc_attr( $to ) . '"></label><button class="ui-btn ui-btn--sm">Show</button></form>'; // phpcs:ignore

	$earn  = c1904_washer_earnings( $from, $to );
	$gross = array_sum( array_column( $earn, 'gross' ) );
	$pay   = array_sum( array_column( $earn, 'pay' ) );
	$cars  = array_sum( array_column( $earn, 'cars' ) );
	echo '<div class="ui-stats"><div class="ui-stat ui-stat--hero"><span>Washer pay (40%)</span><b data-count="' . (int) $pay . '">' . esc_html( c1904_naira( $pay ) ) . '</b><small>' . count( $earn ) . ' ' . ( 1 === count( $earn ) ? 'washer' : 'washers' ) . '</small></div><div class="ui-stat"><span>Cars washed</span><b>' . (int) $cars . '</b></div><div class="ui-stat"><span>Wash takings</span><b data-count="' . (int) $gross . '">' . esc_html( c1904_naira( $gross ) ) . '</b></div></div>'; // phpcs:ignore
	echo '<p class="ui-fine">Week of ' . esc_html( mysql2date( 'j M', $from ) ) . ' to ' . esc_html( mysql2date( 'j M Y', $to ) ) . '. Each washer earns 40% of the price of every car they washed. Washes voided by a manager are not counted.</p>'; // phpcs:ignore
	echo '<section class="ui-sec"><div class="ui-sec__head"><h3>By washer</h3></div><div class="ui-list">';
	if ( ! $earn ) {
		echo c1904_empty( 'drop', 'Nothing to pay yet', 'Once a washer is picked on logged washes, their weekly pay shows up here.' ); // phpcs:ignore
	}
	foreach ( $earn as $e ) {
		echo '<div class="ui-item">' . c1904_icon( 'user' ) . '<span class="ui-item__body"><b>' . esc_html( $e['name'] ) . '</b><small>' . (int) $e['cars'] . ' ' . ( 1 === $e['cars'] ? 'car' : 'cars' ) . ' &middot; ' . esc_html( c1904_naira( $e['gross'] ) ) . ' washed</small></span><b>' . esc_html( c1904_naira( $e['pay'] ) ) . '</b></div>'; // phpcs:ignore
	}
	echo '</div></section>';
	echo '<a class="ui-btn ui-btn--ghost ui-btn--block" href="' . esc_url( add_query_arg( array( 'c1904_washer_csv' => 1, 'from' => $from, 'to' => $to, '_c1904' => wp_create_nonce( 'c1904_washer_csv' ) ), home_url( '/' ) ) ) . '">' . c1904_icon( 'download' ) . 'Download for Excel (CSV)</a>'; // phpcs:ignore
}

/**
 * Prices and settings, editable right inside the staff app (0.10.1) so there is no need to open the
 * WordPress dashboard. Same options as the network settings page. Super admins only.
 */
function c1904_staff_screen_settings() {
	if ( ! current_user_can( 'manage_network_options' ) ) {
		echo c1904_empty( 'lock', 'Not available', 'Only a super admin can edit prices and settings.' ); // phpcs:ignore
		return;
	}
	$secret = c1904_paystack_secret();
	$flw    = c1904_flw_secret();
	?>
	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Wash types and prices</h3></div>
		<p class="ui-fine" style="margin-top:0!important">Prices are in naira. For a range (like rugs), put the lowest in <b>Price</b> and the highest in <b>Up to</b>; the clerk then types the agreed amount. Leave <b>Up to</b> empty for a fixed price. Turn <b>Active</b> off to hide a wash without losing its history.</p>
		<form method="post" class="ui-form" data-busy>
			<?php echo c1904_s_nonce( 'save_prices' ); // phpcs:ignore ?>
			<div class="ui-list">
			<?php foreach ( c1904_wash_types( false ) as $w ) : ?>
				<div class="ui-card ui-form">
					<label class="ui-field"><span>Name</span><input type="text" name="types[<?php echo (int) $w->id; ?>][name]" value="<?php echo esc_attr( $w->name ); ?>" autocapitalize="words"></label>
					<div class="ui-row2">
						<label class="ui-field"><span>Vehicle</span><input type="text" name="types[<?php echo (int) $w->id; ?>][vehicle]" value="<?php echo esc_attr( $w->vehicle ); ?>"></label>
						<label class="ui-field"><span>Order</span><input type="number" name="types[<?php echo (int) $w->id; ?>][sort_order]" value="<?php echo (int) $w->sort_order; ?>" inputmode="numeric"></label>
					</div>
					<label class="ui-field"><span>Description <small>optional</small></span><input type="text" name="types[<?php echo (int) $w->id; ?>][description]" value="<?php echo esc_attr( $w->description ); ?>"></label>
					<div class="ui-row2">
						<label class="ui-field"><span>Price (₦)</span><input type="number" min="0" step="50" name="types[<?php echo (int) $w->id; ?>][price]" value="<?php echo (int) $w->price; ?>" inputmode="numeric"></label>
						<label class="ui-field"><span>Up to (₦) <small>optional</small></span><input type="number" min="0" step="50" name="types[<?php echo (int) $w->id; ?>][price_max]" value="<?php echo (int) $w->price_max ? (int) $w->price_max : ''; ?>" inputmode="numeric" placeholder="Fixed"></label>
					</div>
					<label class="ui-check"><input type="checkbox" name="types[<?php echo (int) $w->id; ?>][active]" value="1" <?php checked( $w->active ); ?>><span>Active <?php echo esc_html( '· ' . $w->name ); ?></span></label>
				</div>
			<?php endforeach; ?>
				<details class="ui-card ui-more">
					<summary>Add a new wash type</summary>
					<div class="ui-form" style="margin-top:12px">
						<label class="ui-field"><span>Name</span><input type="text" name="new[name]" placeholder="e.g. Premium wash" autocapitalize="words"></label>
						<div class="ui-row2">
							<label class="ui-field"><span>Vehicle</span><input type="text" name="new[vehicle]" placeholder="Sedan"></label>
							<label class="ui-field"><span>Order</span><input type="number" name="new[sort_order]" value="99" inputmode="numeric"></label>
						</div>
						<label class="ui-field"><span>Description <small>optional</small></span><input type="text" name="new[description]" placeholder="Short description"></label>
						<div class="ui-row2">
							<label class="ui-field"><span>Price (₦)</span><input type="number" min="0" step="50" name="new[price]" inputmode="numeric"></label>
							<label class="ui-field"><span>Up to (₦) <small>optional</small></span><input type="number" min="0" step="50" name="new[price_max]" inputmode="numeric" placeholder="Fixed"></label>
						</div>
						<p class="ui-fine" style="margin-top:0!important">Leave the name blank to skip adding one.</p>
					</div>
				</details>
			</div>
			<button class="ui-btn ui-btn--block" type="submit">Save wash types</button>
		</form>
	</section>

	<section class="ui-sec">
		<div class="ui-sec__head"><h3>Notifications and payments</h3></div>
		<form method="post" class="ui-card ui-form" data-busy>
			<?php echo c1904_s_nonce( 'save_settings' ); // phpcs:ignore ?>
			<label class="ui-field"><span>Wash alert emails</span><textarea name="notify_emails" rows="2" placeholder="owner@example.com, manager@example.com"><?php echo esc_textarea( (string) get_site_option( 'c1904_notify_emails', '' ) ); ?></textarea></label>
			<p class="ui-fine" style="margin-top:0!important">Daily 9pm summaries and counter top-up alerts go here. Separate addresses with commas.</p>
			<label class="ui-field"><span>Minimum online top-up (₦)</span><input type="number" name="min_topup" value="<?php echo (int) get_site_option( 'c1904_min_topup', 1000 ); ?>" inputmode="numeric"></label>
			<label class="ui-field"><span>Paystack public key</span><input type="text" name="paystack_public" value="<?php echo esc_attr( (string) get_site_option( 'c1904_paystack_public', '' ) ); ?>" placeholder="pk_test_..." autocapitalize="none" autocomplete="off"></label>
			<label class="ui-field"><span>Paystack secret key</span><input type="password" name="paystack_secret" autocomplete="off" placeholder="<?php echo $secret ? esc_attr( 'Saved (' . substr( $secret, 0, 8 ) . '…). Leave blank to keep.' ) : 'sk_test_...'; ?>"></label>
			<?php if ( $secret ) : ?>
				<label class="ui-check"><input type="checkbox" name="clear_secret" value="1"><span>Remove the saved secret key</span></label>
			<?php endif; ?>
			<p class="ui-fine" style="margin-top:0!important">Use test keys first. In the Paystack dashboard, set the webhook URL to <code><?php echo esc_html( c1904_app_url( '/wp-json/c1904/v1/paystack-webhook' ) ); ?></code></p>
			<label class="ui-field"><span>Card gateway customers use</span><select name="gateway"><option value="paystack" <?php selected( 'paystack', c1904_gateway() ); ?>>Paystack</option><option value="flutterwave" <?php selected( 'flutterwave', c1904_gateway() ); ?>>Flutterwave</option></select></label>
			<p class="ui-fine" style="margin-top:0!important">Used for wallet top-ups and cafe card orders. If the chosen one has no key yet, the other is used. Payments already started finish with the gateway that took them.</p>
			<label class="ui-field"><span>Flutterwave secret key</span><input type="password" name="flw_secret" autocomplete="off" placeholder="<?php echo $flw ? esc_attr( 'Saved (' . substr( $flw, 0, 8 ) . '…). Leave blank to keep.' ) : 'FLWSECK_TEST-...'; ?>"></label>
			<label class="ui-field"><span>Flutterwave webhook secret hash</span><input type="password" name="flw_hash" autocomplete="off" placeholder="<?php echo c1904_flw_hash() ? 'Saved. Leave blank to keep.' : 'The secret hash you set in Flutterwave'; ?>"></label>
			<?php if ( $flw ) : ?>
				<label class="ui-check"><input type="checkbox" name="clear_flw" value="1"><span>Remove the saved Flutterwave keys</span></label>
			<?php endif; ?>
			<p class="ui-fine" style="margin-top:0!important">Use test keys first. In Flutterwave (Settings, Webhooks), set the URL to <code><?php echo esc_html( c1904_app_url( '/wp-json/c1904/v1/flutterwave-webhook' ) ); ?></code> and a secret hash of your choice, then type the same hash above.</p>
			<button class="ui-btn ui-btn--block" type="submit">Save settings</button>
		</form>
	</section>
	<?php
}

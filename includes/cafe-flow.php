<?php
/**
 * Cafe order flow: the order tracking page and the My orders list (2026-12-10 redesign).
 *
 * c1904_co_status_card() in cafe-online.php hands over to c1904_flow_card() when this file is loaded. All the order
 * logic (stages, ETA, payment, rider hand-over) stays where it was; this is presentation only.
 *
 * @package 1904-core
 */

defined( 'ABSPATH' ) || exit;

/** Page styles, printed once. */
function c1904_flow_assets() {
	static $done = false;
	if ( $done ) {
		return;
	}
	$done = true;
	$u    = C1904_URL . 'assets/';
	$c    = C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/cafe-flow.css' );
	echo '<link rel="stylesheet" href="' . esc_url( $u . 'cafe-flow.css?v=' . $c ) . '">'; // phpcs:ignore
}

/** Small line icons for the stages. */
function c1904_flow_icon( $k ) {
	$s = array(
		'NEW'       => '<path d="M6 3.5h12v17l-2-1.3-2 1.3-2-1.3-2 1.3-2-1.3-2 1.3z"/><path d="M9 8h6M9 11.5h6M9 15h3.5"/>',
		'PREPARING' => '<path d="M12 3c1 3.2 4.5 4.6 4.5 9a4.5 4.5 0 0 1-9 0c0-1.7.7-2.8 1.6-3.8.2 1.4 1 2 1.9 2.3C10.2 7.6 10.6 5.2 12 3z"/>',
		'READY'     => '<path d="M5 8.5h14l-1.2 11H6.2z"/><path d="M9 8.5V7a3 3 0 0 1 6 0v1.5"/>',
		'OUT'       => '<circle cx="6.5" cy="17" r="3"/><circle cx="17.5" cy="17" r="3"/><path d="M9.5 17h5l2.5-7h3M13 10l-1-3H9"/>',
		'COLLECTED' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
		'PIN'       => '<path d="M12 21s6.5-5.8 6.5-11A6.5 6.5 0 0 0 5.5 10c0 5.2 6.5 11 6.5 11z"/><circle cx="12" cy="10" r="2.4"/>',
		'PHONE'     => '<path d="M6.5 4h3l1.4 4-2 1.3a10 10 0 0 0 5.8 5.8l1.3-2 4 1.4v3a2 2 0 0 1-2.2 2A15.5 15.5 0 0 1 4.5 6.2 2 2 0 0 1 6.5 4z"/>',
		'CLOCK'     => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
		'WALLET'    => '<rect x="3" y="6" width="18" height="14" rx="3"/><path d="M3 10h18M16 15h2"/>',
		'BAN'       => '<circle cx="12" cy="12" r="8.5"/><path d="M6 6l12 12"/>',
	);
	return '<svg class="fl-i" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">' . ( $s[ $k ] ?? '' ) . '</svg>';
}

/** Menu pictures by item id (photo or the little food drawing), looked up once per page. */
function c1904_flow_art( $id ) {
	static $m = null;
	if ( null === $m ) {
		$m = function_exists( 'c1904_co_menu_json' ) ? c1904_co_menu_json() : array( 'items' => array(), 'art' => array() );
	}
	$it = $m['items'][ (int) $id ] ?? null;
	if ( ! $it ) {
		return '<span class="fl-thumb" style="--c:#2F5D50">' . c1904_flow_icon( 'NEW' ) . '</span>'; // phpcs:ignore
	}
	if ( ! empty( $it['i'] ) ) {
		return '<span class="fl-thumb has-photo"><img src="' . esc_url( $it['i'] ) . '" alt="" loading="lazy"></span>'; // phpcs:ignore
	}
	return '<span class="fl-thumb" style="--c:' . esc_attr( $it['c'] ?? '#2F5D50' ) . '">' . ( $m['art'][ $it['k'] ?? '' ] ?? '' ) . '</span>'; // phpcs:ignore
}

/** Links that open a place in the phone's map apps. */
function c1904_flow_map_links( $lat, $lng, $text = '' ) {
	$has = '' !== (string) $lat && '' !== (string) $lng && function_exists( 'c1904_dl_pin' ) ? c1904_dl_pin( $lat, $lng ) : null;
	if ( $has ) {
		$q = $has['lat'] . ',' . $has['lng'];
		return array(
			'google' => 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $q ),
			'waze'   => 'https://waze.com/ul?ll=' . rawurlencode( $q ) . '&navigate=yes',
			'apple'  => 'https://maps.apple.com/?ll=' . rawurlencode( $q ) . '&q=' . rawurlencode( $text ?: 'Pin' ),
		);
	}
	$q = rawurlencode( (string) $text );
	return array(
		'google' => 'https://www.google.com/maps/search/?api=1&query=' . $q,
		'waze'   => 'https://waze.com/ul?q=' . $q . '&navigate=yes',
		'apple'  => 'https://maps.apple.com/?q=' . $q,
	);
}

/** Headline and one friendly line for each state. */
function c1904_flow_copy( $o, $del ) {
	if ( 'VOID' === $o->status ) {
		return array( 'Order cancelled', ! empty( $o->void_reason ) ? $o->void_reason : 'This order was cancelled.' );
	}
	if ( 'PENDING' === $o->status ) {
		return array( 'Waiting for payment', 'Pay to send your order to the kitchen. Unpaid orders are dropped after a short while.' );
	}
	switch ( $o->stage ) {
		case 'PREPARING':
			return array( 'Cooking now', 'The kitchen is on it. Hot and fresh is worth the wait.' );
		case 'READY':
			return $del ? array( 'Packed and ready', 'Waiting for the rider to pick it up.' ) : array( 'Ready to collect!', 'Show your order number at the counter.' );
		case 'OUT':
			return array( 'On its way to you', 'Your rider has it. Keep your phone close.' );
		case 'COLLECTED':
			return array( $del ? 'Delivered' : 'Enjoy your meal', 'Thank you for ordering from 1904 Cafe.' );
		default:
			return array( 'Order received', 'The kitchen has your order and will start cooking shortly.' );
	}
}

function c1904_flow_pay_label( $o ) {
	$m = strtoupper( (string) $o->payment_method );
	return array( 'WALLET' => '1904 wallet', 'CARD' => 'Card, bank or USSD', 'CASH' => 'Cash', 'POS' => 'POS', 'TRANSFER' => 'Transfer' )[ $m ] ?? ucfirst( strtolower( $m ) );
}

/** One order: the big tracking page ($full) or a compact row for My orders. */
function c1904_flow_card( $o, $full = true ) {
	c1904_flow_assets();
	$steps = c1904_co_stages( $o );
	$keys  = array_keys( $steps );
	$del   = c1904_co_is_delivery( $o );
	$cur   = array_search( $o->stage, $keys, true );
	$dead  = in_array( $o->status, array( 'VOID', 'PENDING' ), true );
	$done  = ! $dead && 'COLLECTED' === $o->stage;
	$live  = ! $dead && ! $done;
	list( $title, $sub ) = c1904_flow_copy( $o, $del );
	$no    = c1904_cafe_receipt_no( $o );
	$tone  = $dead ? strtolower( $o->status ) : strtolower( $o->stage );
	$eta_t = '';
	$mins  = 0;
	if ( $live && in_array( $o->stage, array( 'NEW', 'PREPARING' ), true ) ) {
		$mins  = (int) max( 1, c1904_co_left( $o ) );
		$eta_t = mysql2date( 'g:i a', $del ? c1904_co_arrival( $o ) : $o->eta_at );
	} elseif ( $live && 'OUT' === $o->stage ) {
		$eta_t = mysql2date( 'g:i a', c1904_co_arrival( $o ) );
	}
	$lines = c1904_cafe_lines( $o );
	$pct   = ( false === $cur || count( $keys ) < 2 ) ? 0 : (int) round( $cur / ( count( $keys ) - 1 ) * 100 );

	if ( ! $full ) { // Compact row for the My orders list.
		$href = c1904_app_link( 'track', array( 'id' => (int) $o->id ) );
		?>
		<a class="fl-row fl-row--<?php echo esc_attr( $tone ); ?>" href="<?php echo esc_url( $href ); ?>">
			<span class="fl-row__ico"><?php echo c1904_flow_icon( $dead ? 'BAN' : ( $o->stage ?: 'NEW' ) ); // phpcs:ignore ?></span>
			<span class="fl-row__main">
				<b><?php echo esc_html( $title ); ?></b>
				<small><?php echo esc_html( $no . ' · ' . mysql2date( 'j M, g:i a', $o->created_at ) ); ?></small>
				<small class="fl-row__items"><?php echo esc_html( c1904_co_items_text( $o ) ); ?></small>
				<?php if ( $live ) : ?>
					<span class="fl-row__bar"><i style="width:<?php echo (int) max( 8, $pct ); ?>%"></i></span>
					<?php if ( $eta_t ) : ?><small class="fl-row__eta"><?php echo esc_html( $mins ? 'About ' . $mins . ' min · ' . $eta_t : 'Arriving around ' . $eta_t ); ?></small><?php endif; ?>
				<?php endif; ?>
			</span>
			<span class="fl-row__end"><b><?php echo esc_html( c1904_naira( $o->amount ) ); ?></b><?php echo c1904_icon( 'chevron' ); // phpcs:ignore ?></span>
		</a>
		<?php
		return;
	}

	$dest_links = null;
	$dest_text  = '';
	if ( $del ) {
		$dest_text  = trim( (string) $o->delivery_address );
		$dest_links = c1904_flow_map_links( $o->gk_lat ?? '', $o->gk_lng ?? '', $dest_text );
	} else {
		$dest_text  = function_exists( 'c1904_cafe_address' ) ? c1904_cafe_address() : '';
		$dest_links = c1904_flow_map_links( '', '', '1904 Cafe, ' . $dest_text );
	}
	?>
	<article class="fl fl--<?php echo esc_attr( $tone ); ?>" data-fl>
		<section class="fl-hero">
			<div class="fl-hero__top"><span class="fl-pill"><?php echo esc_html( $no ); ?></span><span><?php echo esc_html( mysql2date( 'j M · g:i a', $o->created_at ) ); ?></span></div>
			<h2 class="fl-title"><?php echo esc_html( $title ); ?></h2>
			<p class="fl-sub"><?php echo esc_html( $sub ); ?></p>
			<?php if ( $mins ) : ?>
				<div class="fl-eta">
					<b><?php echo (int) $mins; ?></b><span>min<small><?php echo esc_html( ( $del ? 'Arriving around ' : 'Ready around ' ) . $eta_t ); ?></small></span>
				</div>
			<?php elseif ( $live && 'OUT' === $o->stage && $eta_t ) : ?>
				<div class="fl-eta fl-eta--txt"><span><small>Arriving around</small><b><?php echo esc_html( $eta_t ); ?></b></span></div>
			<?php endif; ?>
			<?php if ( ! $dead ) : ?>
				<ol class="fl-steps" style="--n:<?php echo (int) count( $keys ); ?>;--k:<?php echo esc_attr( round( $pct / 100, 3 ) ); ?>">
					<?php foreach ( $keys as $i => $k ) : ?>
						<li class="<?php echo false !== $cur && $i < $cur ? 'is-done' : ( $i === $cur ? 'is-now' : '' ); ?>"><i><?php echo false !== $cur && $i < $cur ? c1904_flow_icon( 'COLLECTED' ) : c1904_flow_icon( $k ); // phpcs:ignore ?></i><span><?php echo esc_html( $steps[ $k ] ); ?></span></li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>

		<?php if ( $live && ! empty( $o->handover_code ) && '' === (string) ( $o->gk_ref ?? '' ) ) : ?>
			<section class="fl-card fl-code">
				<small>Hand-over code</small>
				<b><?php echo esc_html( $o->handover_code ); ?></b>
				<span><?php echo $del ? 'Give this code to the rider once your food is in your hands. Not before.' : 'Your rider will show this code when collecting.'; ?></span>
			</section>
		<?php endif; ?>

		<?php if ( $live && function_exists( 'c1904_gk_status_block' ) ) { c1904_gk_status_block( $o ); } ?>

		<?php if ( ! $dead ) : ?>
		<section class="fl-card fl-where">
			<span class="fl-where__ico"><?php echo $del ? c1904_flow_icon( 'OUT' ) : c1904_flow_icon( 'PIN' ); // phpcs:ignore ?></span>
			<div>
				<small><?php echo $del ? 'Delivering to' : 'Collect from'; ?></small>
				<b><?php echo esc_html( $del ? ( $dest_text ?: 'Your address' ) : '1904 Cafe' ); ?></b>
				<?php if ( $del && $o->delivery_zone ) : ?><span><?php echo esc_html( $o->delivery_zone ); ?></span><?php elseif ( ! $del ) : ?><span><?php echo esc_html( $dest_text ); ?></span><?php endif; ?>
			</div>
			<div class="fl-maps">
				<a href="<?php echo esc_url( $dest_links['google'] ); ?>" target="_blank" rel="noopener"><?php echo c1904_flow_icon( 'PIN' ); // phpcs:ignore ?>Google Maps</a>
				<a href="<?php echo esc_url( $dest_links['waze'] ); ?>" target="_blank" rel="noopener">Waze</a>
				<a href="<?php echo esc_url( $dest_links['apple'] ); ?>" target="_blank" rel="noopener">Apple Maps</a>
			</div>
			<?php if ( ! $del && 'DISPATCH' === ( $o->collector ?? '' ) ) : ?>
				<p class="fl-who"><?php echo c1904_flow_icon( 'OUT' ); // phpcs:ignore ?>Collected by <?php echo esc_html( c1904_co_collector_text( $o ) ); ?></p>
			<?php endif; ?>
			<?php if ( $del && ( $o->collector_name || $o->collector_phone ) ) : ?>
				<p class="fl-who"><?php echo c1904_flow_icon( 'OUT' ); // phpcs:ignore ?>Rider <?php echo esc_html( trim( $o->collector_name ) ); ?>
					<?php if ( $o->collector_phone ) : ?><a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', $o->collector_phone ) ); ?>"><?php echo c1904_flow_icon( 'PHONE' ); // phpcs:ignore ?>Call</a><?php endif; ?></p>
			<?php endif; ?>
		</section>
		<?php endif; ?>

		<section class="fl-card fl-receipt">
			<h3>Your order</h3>
			<ul class="fl-lines">
				<?php foreach ( $lines as $l ) : ?>
					<li><?php echo c1904_flow_art( $l['id'] ); // phpcs:ignore ?><span class="fl-lines__nm"><b><?php echo esc_html( $l['name'] ); ?></b><small><?php echo esc_html( (int) $l['qty'] . ' × ' . c1904_naira( $l['price'] ) ); ?></small></span><b><?php echo esc_html( c1904_naira( $l['line'] ) ); ?></b></li>
				<?php endforeach; ?>
			</ul>
			<?php if ( $o->note ) : ?><p class="fl-note"><b>Your note</b> <?php echo esc_html( $o->note ); ?></p><?php endif; ?>
			<dl class="fl-sum">
				<?php if ( $del && (float) $o->delivery_fee > 0 ) : ?>
					<div><dt>Food</dt><dd><?php echo esc_html( c1904_naira( (float) $o->amount - (float) $o->delivery_fee ) ); ?></dd></div>
					<div><dt>Delivery</dt><dd><?php echo esc_html( c1904_naira( $o->delivery_fee ) ); ?></dd></div>
				<?php endif; ?>
				<div class="is-total"><dt>Total</dt><dd><?php echo esc_html( c1904_naira( $o->amount ) ); ?></dd></div>
				<div><dt>Paid with</dt><dd><?php echo esc_html( c1904_flow_pay_label( $o ) ); ?></dd></div>
				<?php if ( $done && ! empty( $o->received_at ) ) : ?><div><dt>You confirmed</dt><dd><?php echo esc_html( mysql2date( 'g:i a', $o->received_at ) ); ?></dd></div><?php endif; ?>
			</dl>
		</section>
		<?php
		$again = array();
		foreach ( $lines as $l ) {
			$again[ (int) $l['id'] ] = (int) $l['qty'];
		}
		if ( $again && ( $done || 'VOID' === $o->status ) && c1904_co_on() ) :
			?>
			<button type="button" class="ui-btn ui-btn--block co-again" data-co-again="<?php echo esc_attr( wp_json_encode( $again ) ); ?>" data-href="<?php echo esc_url( c1904_app_link( 'checkout' ) ); ?>"><?php echo c1904_icon( 'cup' ); // phpcs:ignore ?>Order the same again</button>
		<?php endif; ?>
	</article>
	<?php
}

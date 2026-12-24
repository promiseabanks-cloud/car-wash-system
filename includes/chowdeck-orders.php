<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Keep provider intake separate from paid counter orders until Chowdeck confirms preparation. */
function c1904_cdo_ref( $value ) {
	return is_string( $value ) && preg_match( '/\A[A-Za-z0-9_-]{1,80}\z/', $value ) ? $value : '';
}

function c1904_cdo_time( $date ) {
	$time = is_string( $date ) ? strtotime( $date ) : false;
	return $time ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $time ) ) : c1904_now();
}

function c1904_cdo_key( $ref ) {
	return 'CD' . substr( hash( 'sha256', $ref ), 0, 38 );
}

function c1904_cdo_row( $id ) {
	global $wpdb;
	$table = c1904_table( 'chowdeck_orders' );
	return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d AND source = 'API'", $id ) ); // phpcs:ignore
}

/** Save the order reference before returning HTTP 200. The worker reads the current order from Chowdeck. */
function c1904_cdo_receive( array $event ) {
	if ( ! str_starts_with( (string) ( $event['category'] ?? '' ), 'ORDER_' ) ) {
		return true;
	}
	$payload = $event['payload'] ?? array();
	$ref = c1904_cdo_ref( $payload['reference'] ?? '' );
	if ( '' === $ref ) {
		return new WP_Error( 'chowdeck_reference', 'Missing order reference.' );
	}
	$id = c1904_cdo_queue( $ref, $payload );
	if ( ! $id ) {
		return new WP_Error( 'chowdeck_save', 'Could not record the order.' );
	}
	if ( ! wp_next_scheduled( 'c1904_cdo_sync', array( $id ) ) ) {
		wp_schedule_single_event( time(), 'c1904_cdo_sync', array( $id ) );
	}
	// Wake the worker even when automatic WP-Cron spawning is disabled in wp-config.
	if ( ! wp_doing_cron() ) {
		spawn_cron( microtime( true ) );
	}
	return true;
}

function c1904_cdo_queue( $ref, array $data ) {
	global $wpdb;
	$table = c1904_table( 'chowdeck_orders' );
	$date = c1904_cdo_time( $data['time_payment_confirmed'] ?? $data['created_at'] ?? null );
	$status = c1904_cds_status( $data['status'] ?? '' ) ?: 'received';
	$names = c1904_cdo_names( $data['items'] ?? array() );
	$saved = $wpdb->query( $wpdb->prepare(
		"INSERT INTO $table (ref, placed_at, updated_at, status, items, rate, source, sync_state)
		 VALUES (%s, %s, %s, %s, %s, %f, 'API', 'queued')
		 ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id),
		 sync_state = IF(source = 'API', sync_state, 'queued'), source = 'API'",
		$ref, $date, c1904_now(), $status, $names, c1904_cds_rate()
	) ); // phpcs:ignore
	return false === $saved ? 0 : (int) $wpdb->insert_id;
}

function c1904_cdo_names( $items ) {
	$names = array();
	foreach ( (array) $items as $item ) {
		if ( ! empty( $item['name'] ) && is_string( $item['name'] ) ) {
			$names[] = (int) ( $item['quantity'] ?? 1 ) . ' × ' . sanitize_text_field( $item['name'] );
		}
	}
	return mb_substr( implode( ', ', $names ), 0, 900 );
}

function c1904_cdo_name_key( $name ) {
	return mb_strtolower( preg_replace( '/\s+/u', ' ', trim( (string) $name ) ) );
}

/** Imported menu references match local IDs. Fall back only to an unambiguous exact name. */
function c1904_cdo_lines( array $data ) {
	$by_name = $by_id = $lines = $missing = array();
	foreach ( c1904_cafe_items( false ) as $item ) {
		$by_id[ (int) $item->id ] = $item;
		$by_name[ c1904_cdo_name_key( $item->name ) ][] = $item;
	}
	$mapped = array_flip( array_filter( c1904_ps_map(), static fn( $id ) => is_string( $id ) || is_int( $id ) ) );
	$subtotal = 0;
	foreach ( (array) ( $data['items'] ?? array() ) as $choice ) {
		$name = sanitize_text_field( $choice['name'] ?? '' );
		$ref = (string) ( $choice['reference'] ?? '' );
		$id = preg_match( '/\A(?:1904-)?(\d+)\z/i', $ref, $match ) ? (int) $match[1] : 0;
		$qty = filter_var( $choice['quantity'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		$kobo = filter_var( $choice['price_per_quantity'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
		if ( false === $qty || false === $kobo ) {
			return new WP_Error( 'chowdeck_items', 'Chowdeck has not supplied complete item prices and quantities.' );
		}
		$subtotal += $qty * $kobo;
		$item = $by_id[ (int) ( $mapped[ (string) ( $choice['item_id'] ?? '' ) ] ?? 0 ) ] ?? null;
		if ( ! $item && isset( $by_id[ $id ] ) && ( str_starts_with( strtolower( $ref ), '1904-' ) || c1904_cdo_name_key( $by_id[ $id ]->name ) === c1904_cdo_name_key( $name ) ) ) {
			$item = $by_id[ $id ];
		}
		$matches = $by_name[ c1904_cdo_name_key( $name ) ] ?? array();
		if ( ! $item && 1 === count( $matches ) ) {
			$item = $matches[0];
		}
		if ( ! $item ) {
			$missing[] = $name ?: ( $ref ?: 'Unnamed item' );
			continue;
		}
		$lines[] = array( 'id' => (int) $item->id, 'name' => $name ?: $item->name, 'qty' => $qty, 'price' => $kobo / 100, 'line' => $qty * $kobo / 100 );
	}
	$items_price = filter_var( $data['items_price'] ?? null, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
	return array( 'lines' => $lines, 'missing' => $missing, 'gross' => ( false === $items_price ? $subtotal : $items_price ) / 100 );
}

/** Reflect current provider state without reopening a ticket after pickup or duplicating the sale. */
function c1904_cdo_apply( $row, array $data ) {
	global $wpdb;
	$ledger = c1904_table( 'chowdeck_orders' );
	$orders = c1904_table( 'cafe_orders' );
	$key = c1904_cdo_key( $row->ref );
	$status = c1904_cds_status( $data['status'] ?? '' );
	if ( '' === $status || 'NGN' !== strtoupper( (string) ( $data['currency'] ?? 'NGN' ) ) ) {
		return new WP_Error( 'chowdeck_status', 'Chowdeck returned an unsupported status or currency.' );
	}
	$when = c1904_cdo_time( $data['time_payment_confirmed'] ?? $data['created_at'] ?? null );
	$local = $wpdb->get_row( $wpdb->prepare( "SELECT id, stage, status FROM $orders WHERE order_key = %s AND source = 'CHOWDECK'", $key ) ); // phpcs:ignore
	if ( $local && ( ( 'VOID' === $local->status && 'rejected' !== $status ) ||
		( 'DONE' === $local->stage && in_array( $status, array( 'received', 'preparing' ), true ) ) ||
		( 'PREPARING' === $local->stage && 'received' === $status ) ) ) {
		return 'PREPARING' === $local->stage ? 'sent' : 'closed';
	}
	$details = c1904_cdo_lines( $data );
	$values = array( 'status' => $status, 'placed_at' => $when, 'updated_at' => c1904_now(), 'items' => c1904_cdo_names( $data['items'] ?? array() ), 'sync_error' => '' );
	if ( ! is_wp_error( $details ) && ! empty( $data['items'] ) ) {
		$values['gross'] = $details['gross'];
	}
	$values['sync_state'] = $row->sync_state;
	$before_release = $when < (string) get_site_option( 'c1904_cdo_started', $when );
	$inserted = 0;
	$prep_changed = false;
	if ( 'rejected' === $status ) {
		$values['sync_state'] = 'closed';
		if ( $local && false === $wpdb->update( $orders, array( 'status' => 'VOID', 'stage' => 'CANCELLED', 'void_reason' => 'Cancelled on Chowdeck' ), array( 'id' => (int) $local->id ) ) ) {
			return new WP_Error( 'chowdeck_save', 'Could not close the Café order.' );
		}
		$prep_changed = $local && 'PREPARING' === $local->stage;
	} elseif ( $before_release && ! $local ) {
		$values['sync_state'] = 'legacy';
	} elseif ( is_wp_error( $details ) || empty( $details['lines'] ) || $details['missing'] ) {
		$values['sync_state'] = 'mapping';
		$values['sync_error'] = mb_substr( is_wp_error( $details ) ? $details->get_error_message() : ( $details['missing'] ? 'Match these items to the Café menu: ' . implode( ', ', $details['missing'] ) : 'Waiting for the order items from Chowdeck.' ), 0, 250 );
		if ( $local && 'PREPARING' === $local->stage ) {
			if ( false === $wpdb->update( $orders, array( 'stage' => 'REVIEW' ), array( 'id' => (int) $local->id ) ) ) {
				return new WP_Error( 'chowdeck_save', 'Could not pause the Café prep ticket.' );
			}
			$prep_changed = true;
		}
	} elseif ( 'received' === $status ) {
		$values['sync_state'] = 'pending';
	} else {
		$active = 'preparing' === $status;
		$values['sync_state'] = $active ? 'sent' : 'closed';
		$lines = $details['lines'];
		$note = 'Chowdeck #' . $row->ref;
		if ( ! empty( $data['customer_note'] ) ) {
			$note .= ' · ' . sanitize_text_field( $data['customer_note'] );
		}
		$sale = array(
			'items' => wp_json_encode( $lines ), 'item_count' => array_sum( array_column( $lines, 'qty' ) ),
			'amount' => (int) round( $details['gross'] ), 'note' => mb_substr( $note, 0, 255 ),
			'stage' => $active ? 'PREPARING' : 'DONE',
		);
		if ( ! $local ) {
			$sale += array(
				'order_key' => $key, 'source' => 'CHOWDECK', 'payment_method' => 'CHOWDECK', 'status' => 'OK',
				'customer_name' => 'Chowdeck #' . $row->ref, 'cashier_id' => 0, 'cashier_name' => 'Chowdeck',
				'created_at' => $when, 'fulfil' => 'DELIVERY',
			);
			if ( ! $wpdb->insert( $orders, $sale ) ) {
				return new WP_Error( 'chowdeck_save', 'Could not add the Café order.' );
			}
			$inserted = (int) $wpdb->insert_id;
			$prep_changed = $active;
		} elseif ( 'OK' === $local->status ) {
			if ( 'DONE' === $local->stage ) {
				$sale['stage'] = 'DONE';
			}
			$changed = $wpdb->update( $orders, $sale, array( 'id' => (int) $local->id ) );
			if ( false === $changed ) {
				return new WP_Error( 'chowdeck_save', 'Could not update the Café order.' );
			}
			$prep_changed = $changed && ( 'PREPARING' === $local->stage || 'PREPARING' === $sale['stage'] );
		}
		if ( $active && $inserted && function_exists( 'kb19_schedule' ) ) {
			kb19_schedule( $inserted );
		}
	}
	if ( $prep_changed ) {
		update_option( 'kq19_revision', wp_generate_uuid4(), false );
	}
	if ( false === $wpdb->update( $ledger, $values, array( 'id' => (int) $row->id ) ) ) {
		return new WP_Error( 'chowdeck_save', 'Could not update the Chowdeck queue.' );
	}
	return $values['sync_state'];
}

/** Auto-send paid Chowdeck orders to the kitchen (default ON). Turn off with option c1904_cdo_auto = '0'. */
function c1904_cdo_auto_on() {
	return '0' !== (string) get_site_option( 'c1904_cdo_auto', '1' );
}

function c1904_cdo_auto_minutes() {
	$m = (int) get_site_option( 'c1904_cdo_auto_minutes', 20 );
	return in_array( $m, array( 10, 15, 20, 25, 30, 40, 60 ), true ) ? $m : 20;
}

/** Serialize confirmation, webhook delivery and reconciliation for one reference. */
function c1904_cdo_sync( $id, $minutes = 0 ) {
	global $wpdb;
	$switched = ! c1904_is_staff_site();
	if ( $switched ) {
		switch_to_blog( 3 );
	}
	$lock = '';
	try {
		$row = c1904_cdo_row( $id );
		if ( ! $row ) {
			return new WP_Error( 'chowdeck_missing', 'This Chowdeck order could not be found.' );
		}
		$lock_name = 'c1904_cd_' . substr( hash( 'sha256', c1904_table( 'chowdeck_orders' ) . ':' . $row->ref ), 0, 45 );
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) ) ) {
			return new WP_Error( 'chowdeck_busy', 'This order is syncing. Try again in a moment.' );
		}
		$lock = $lock_name;
		$path = '/order/' . rawurlencode( $row->ref );
		$data = c1904_cdo_fetch( $path, $row->ref );
		if ( is_wp_error( $data ) ) {
			$wpdb->update( c1904_table( 'chowdeck_orders' ), array( 'updated_at' => c1904_now() ), array( 'id' => (int) $id ) );
			return $data;
		}
		$state = c1904_cdo_apply( $row, $data );
		// Chowdeck orders are already paid: accept and send to the kitchen on arrival. The counter's manual
		// "Accept and send to prep" stays as a backup; both paths only act while the order is still 'pending',
		// so nothing is sent twice. Failed accepts stay 'pending' and the 2-minute reconcile retries them.
		if ( ! $minutes && 'pending' === $state && c1904_cdo_auto_on() && strtotime( (string) $row->placed_at ) > strtotime( c1904_now() ) - 3 * HOUR_IN_SECONDS ) {
			$minutes = c1904_cdo_auto_minutes();
		}
		if ( ! $minutes || 'pending' !== $state ) {
			return $state;
		}
		$accepted = c1904_cd_request( 'PUT', $path . '/accept', array( 'preparation_duration' => $minutes ), 8 );
		$confirmed = c1904_cdo_fetch( $path, $row->ref );
		if ( ! is_wp_error( $confirmed ) && 'received' !== c1904_cds_status( $confirmed['status'] ?? '' ) ) {
			return c1904_cdo_apply( c1904_cdo_row( $id ), $confirmed );
		}
		if ( is_wp_error( $accepted ) && ! is_wp_error( $confirmed ) ) {
			return $accepted;
		}
		return new WP_Error( 'chowdeck_wait', 'Waiting for Chowdeck confirmation. The queue will update automatically.' );
	} finally {
		if ( '' !== $lock ) {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		if ( $switched ) {
			restore_current_blog();
		}
	}
}

function c1904_cdo_fetch( $path, $ref ) {
	$response = c1904_cd_request( 'GET', $path, null, 6 );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	$data = $response['data'] ?? $response;
	return $ref === ( $data['reference'] ?? '' ) ? $data : new WP_Error( 'chowdeck_response', 'Chowdeck did not return this order.' );
}

add_action( 'c1904_cdo_sync', 'c1904_cdo_sync' );

/** Run on the Café site, with one bounded lookup outside the staff pages. */
add_filter( 'cron_schedules', function ( $schedules ) {
	$schedules['c1904_cdo_two_minutes'] = array( 'interval' => 120, 'display' => 'Every two minutes' );
	return $schedules;
} );

add_action( 'init', function () {
	if ( c1904_is_staff_site() && c1904_cd_key() && c1904_cd_ref() && ! wp_next_scheduled( 'c1904_cdo_reconcile' ) ) {
		wp_schedule_event( time() + 120, 'c1904_cdo_two_minutes', 'c1904_cdo_reconcile' );
	}
}, 21 );

add_action( 'c1904_cdo_reconcile', function () {
	global $wpdb;
	if ( ! c1904_cd_key() || ! c1904_cd_ref() ) {
		return;
	}
	$table = c1904_table( 'chowdeck_orders' );
	$recent = c1904_cdo_time( gmdate( 'c', time() - 2 * DAY_IN_SECONDS ) );
	$response = c1904_cd_request( 'GET', '/order?page=1&per_page=50', null, 6 );
	if ( ! is_wp_error( $response ) ) {
		foreach ( (array) ( $response['data'] ?? array() ) as $summary ) {
			$ref = c1904_cdo_ref( $summary['reference'] ?? '' );
			$created = $summary['time_payment_confirmed'] ?? $summary['created_at'] ?? '';
			if ( $ref && $created && c1904_cdo_time( $created ) >= max( $recent, (string) get_site_option( 'c1904_cdo_started', $recent ) ) ) {
				c1904_cdo_queue( $ref, $summary );
			}
		}
	}
	$ids = $wpdb->get_col( $wpdb->prepare(
		"SELECT id FROM $table WHERE source = 'API' AND placed_at >= %s AND sync_state IN ('queued','pending','mapping','sent')
		 ORDER BY (sync_state = 'queued') DESC, updated_at ASC, id ASC LIMIT 3", $recent
	) ); // phpcs:ignore
	foreach ( (array) $ids as $id ) {
		c1904_cdo_sync( (int) $id );
	}
} );

function c1904_cdo_can_counter() {
	return c1904_is_staff_site() && c1904_is_staff() && c1904_in_unit( 'cafe' );
}

/** A displayed order number and API reference must resolve to the same provider order. */
function c1904_cdo_find_order( $number ) {
	$reference = c1904_cdo_ref( $number );
	if ( '' === $reference ) {
		return new WP_Error( 'chowdeck_reference', 'Enter the full Chowdeck order number or reference.' );
	}
	if ( ! ctype_digit( $reference ) ) {
		return c1904_cdo_fetch( '/order/' . rawurlencode( $reference ), $reference );
	}
	$response = c1904_cd_request( 'GET', '/order?page=1&per_page=100', null, 6 );
	if ( is_wp_error( $response ) ) {
		return $response;
	}
	foreach ( (array) ( $response['data'] ?? array() ) as $order ) {
		if ( $reference === (string) ( $order['id'] ?? '' ) && c1904_cdo_ref( $order['reference'] ?? '' ) ) {
			return $order;
		}
	}
	return new WP_Error( 'chowdeck_missing', 'That number was not in recent Chowdeck orders. Check the full number or enter the order reference.' );
}

function c1904_cdo_lookup_panel() {
	?>
	<style>
	.ui-pay--chowdeck{grid-template-columns:repeat(6,minmax(0,1fr))}
	.ui-pay--chowdeck>*{grid-column:span 2}
	.ui-pay--chowdeck>:nth-last-child(-n+2){grid-column:span 3}
	.ui-pay--chowdeck button.ui-paybtn{background:none;border:0;color:inherit;padding:0;font:inherit}
	.ui-pay--chowdeck button.ui-paybtn span{min-height:100%;box-sizing:border-box}
	[data-cdo-lookup]{width:min(420px,calc(100vw - 32px));padding:24px;border:1px solid var(--line);border-radius:20px;background:var(--card);color:var(--ink);box-sizing:border-box}
	[data-cdo-lookup]::backdrop{background:#10181799}
	[data-cdo-lookup] h2{margin:0;font-size:1.3rem}
	[data-cdo-lookup] .cdo-lookup-actions{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:16px}
	</style>
	<dialog data-cdo-lookup aria-labelledby="cdo-lookup-title">
		<h2 id="cdo-lookup-title">Find a Chowdeck order</h2>
		<p class="ui-fine">Look up the paid order, then review its items before accepting it.</p>
		<form method="post" action="<?php echo esc_url( c1904_staff_link( 'cafe_chowdeck' ) ); ?>" data-busy>
			<?php wp_nonce_field( 'c1904_cdo_lookup', '_c1904_cdo' ); ?>
			<input type="hidden" name="c1904_cdo_action" value="lookup">
			<label class="ui-field"><span>Full order number or reference</span><input type="text" name="chowdeck_number" maxlength="80" pattern="[A-Za-z0-9_\-]+" autocomplete="off" spellcheck="false" required autofocus></label>
			<div class="cdo-lookup-actions"><button type="button" class="ui-btn ui-btn--ghost" data-cdo-close>Cancel</button><button type="submit" class="ui-btn">Find order</button></div>
		</form>
	</dialog>
	<script>
	(function(){
	  var lookup=document.querySelector('[data-cdo-lookup]');if(!lookup)return;
	  document.querySelectorAll('[data-cdo-open]').forEach(function(button){
	    button.addEventListener('click',function(){if(!lookup.open)lookup.showModal()});
	  });
	  lookup.querySelector('[data-cdo-close]').addEventListener('click',function(){lookup.close()});
	})();
	</script>
	<?php
}

add_action( 'init', function () {
	if ( empty( $_POST['c1904_cdo_action'] ) || 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! c1904_cdo_can_counter() ) {
		return;
	}
	$link = c1904_staff_link( 'cafe_chowdeck' );
	$id = absint( $_POST['chowdeck_order'] ?? 0 );
	$action = sanitize_key( wp_unslash( $_POST['c1904_cdo_action'] ) );
	$nonce_action = 'lookup' === $action ? 'c1904_cdo_lookup' : 'c1904_cdo_' . $id;
	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_c1904_cdo'] ?? '' ) ), $nonce_action ) ) {
		c1904_redirect_with( $link, 'Your session expired. Please try again.', true );
	}
	if ( 'lookup' === $action ) {
		$provider_order = c1904_cdo_find_order( sanitize_text_field( wp_unslash( $_POST['chowdeck_number'] ?? '' ) ) );
		if ( is_wp_error( $provider_order ) ) {
			c1904_redirect_with( $link, $provider_order->get_error_message(), true );
		}
		$id = c1904_cdo_queue( $provider_order['reference'], $provider_order );
		if ( ! $id ) {
			c1904_redirect_with( $link, 'Could not load that order into the Counter. Try again.', true );
		}
		$target = c1904_staff_link( 'cafe_chowdeck', array( 'chowdeck_order' => $id ) ) . '#cds-order-' . $id;
		$result = c1904_cdo_sync( $id );
		if ( is_wp_error( $result ) ) {
			c1904_redirect_with( $target, $result->get_error_message(), true );
		}
		c1904_redirect_with( $target, 'pending' === $result ? 'Order found. Tap Accept and send to prep.' : 'Order found. Check its current status below.' );
	}
	if ( 'seen' === $action ) {
		global $wpdb;
		$wpdb->update( c1904_table( 'chowdeck_orders' ), array( 'counter_seen' => 1 ), array( 'id' => $id, 'source' => 'API', 'sync_state' => 'sent' ) );
		c1904_redirect_with( $link, 'Acknowledged.' );
	}
	$minutes = absint( $_POST['prep_minutes'] ?? 0 );
	if ( 'accept' !== $action || ! in_array( $minutes, array( 10, 15, 20, 25, 30, 40, 60 ), true ) ) {
		c1904_redirect_with( $link, 'Choose an estimated preparation time.', true );
	}
	$result = c1904_cdo_sync( $id, $minutes );
	if ( is_wp_error( $result ) ) {
		c1904_redirect_with( $link, $result->get_error_message(), true );
	}
	if ( 'sent' !== $result ) {
		c1904_redirect_with( $link, 'Check the order’s current status below.', true );
	}
	c1904_redirect_with( $link, 'Confirmed on Chowdeck and sent to the Café prep queues.' );
}, 22 );

function c1904_cdo_actions( $order ) {
	if ( 'mapping' === $order->sync_state ) {
		return '<p class="ui-fine" role="status">' . esc_html( $order->sync_error ) . '</p>';
	}
	if ( 'queued' === $order->sync_state ) {
		return '<p class="ui-fine">Checking the order with Chowdeck…</p>';
	}
	if ( ! c1904_cdo_can_counter() || ! in_array( $order->sync_state, array( 'pending', 'sent' ), true ) ) {
		return '';
	}
	$html = '<form method="post" class="ui-form cds-service" data-busy>' . wp_nonce_field( 'c1904_cdo_' . $order->id, '_c1904_cdo', true, false ) . '<input type="hidden" name="chowdeck_order" value="' . (int) $order->id . '">';
	if ( 'pending' === $order->sync_state ) {
		$html .= '<label class="ui-field"><span>Preparation time</span><select name="prep_minutes">';
		foreach ( array( 10, 15, 20, 25, 30, 40, 60 ) as $minutes ) {
			$html .= '<option value="' . $minutes . '"' . selected( $minutes, 20, false ) . '>' . $minutes . ' minutes</option>';
		}
		return $html . '</select></label><button class="ui-btn" name="c1904_cdo_action" value="accept">Accept and send to prep</button></form>';
	}
	$notice = '<p class="ui-fine">Confirmed · Sent to the Café prep queues</p>';
	return $notice . ( $order->counter_seen ? '' : $html . '<button class="ui-btn ui-btn--ghost" name="c1904_cdo_action" value="seen">Mark seen</button></form>' );
}

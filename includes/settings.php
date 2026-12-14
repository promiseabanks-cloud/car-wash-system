<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'network_admin_menu',
	function () {
		add_menu_page( '1904 Car Wash', '1904 Car Wash', 'manage_network_options', 'c1904', 'c1904_settings_page', 'dashicons-car', 3 );
	}
);

add_action(
	'network_admin_edit_c1904_save',
	function () {
		check_admin_referer( 'c1904_settings' );
		if ( ! current_user_can( 'manage_network_options' ) ) {
			wp_die( 'Not allowed' );
		}
		global $wpdb;
		$t   = c1904_table( 'wash_types' );
		$do  = sanitize_key( $_POST['do'] ?? '' );
		$msg = 'Saved.';

		if ( 'settings' === $do ) {
			update_site_option( 'c1904_notify_emails', sanitize_textarea_field( wp_unslash( $_POST['notify_emails'] ?? '' ) ) );
			update_site_option( 'c1904_min_topup', max( 100, (int) ( $_POST['min_topup'] ?? 1000 ) ) );
			update_site_option( 'c1904_paystack_public', sanitize_text_field( wp_unslash( $_POST['paystack_public'] ?? '' ) ) );
			$secret = sanitize_text_field( wp_unslash( $_POST['paystack_secret'] ?? '' ) );
			if ( '' !== $secret ) {
				update_site_option( 'c1904_paystack_secret', $secret );
			}
			if ( ! empty( $_POST['clear_secret'] ) ) {
				update_site_option( 'c1904_paystack_secret', '' );
			}
			update_site_option( 'c1904_gateway', 'flutterwave' === ( wp_unslash( $_POST['gateway'] ?? '' ) ) ? 'flutterwave' : 'paystack' );
			foreach ( array( 'flw_secret' => 'flw_secret', 'flw_hash' => 'flw_hash' ) as $field => $opt ) {
				$val = sanitize_text_field( wp_unslash( $_POST[ $field ] ?? '' ) );
				if ( '' !== $val ) {
					update_site_option( 'c1904_' . $opt, $val );
				}
			}
			if ( ! empty( $_POST['clear_flw'] ) ) {
				update_site_option( 'c1904_flw_secret', '' );
				update_site_option( 'c1904_flw_hash', '' );
			}
		} elseif ( 'types' === $do ) {
			foreach ( (array) ( $_POST['types'] ?? array() ) as $id => $row ) {
				$row = wp_unslash( $row );
				$wpdb->update(
					$t,
					array(
						'name'        => sanitize_text_field( $row['name'] ?? '' ),
						'description' => sanitize_text_field( $row['description'] ?? '' ),
						'vehicle'     => sanitize_text_field( $row['vehicle'] ?? '' ),
						'price'       => max( 0, (int) ( $row['price'] ?? 0 ) ),
						'price_max'   => max( 0, (int) ( $row['price_max'] ?? 0 ) ),
						'sort_order'  => (int) ( $row['sort_order'] ?? 0 ),
						'active'      => empty( $row['active'] ) ? 0 : 1,
					),
					array( 'id' => (int) $id )
				);
			}
			$new = wp_unslash( $_POST['new'] ?? array() );
			if ( ! empty( $new['name'] ) ) {
				$wpdb->insert(
					$t,
					array(
						'name'        => sanitize_text_field( $new['name'] ),
						'description' => sanitize_text_field( $new['description'] ?? '' ),
						'vehicle'     => sanitize_text_field( $new['vehicle'] ?? '' ),
						'price'       => max( 0, (int) ( $new['price'] ?? 0 ) ),
						'price_max'   => max( 0, (int) ( $new['price_max'] ?? 0 ) ),
						'sort_order'  => (int) ( $new['sort_order'] ?? 99 ),
						'active'      => 1,
					)
				);
			}
			$msg = 'Wash types saved.';
		}
		wp_safe_redirect( add_query_arg( array( 'page' => 'c1904', 'updated' => rawurlencode( $msg ) ), network_admin_url( 'admin.php' ) ) );
		exit;
	}
);

function c1904_settings_page() {
	$action = network_admin_url( 'edit.php?action=c1904_save' );
	$secret = c1904_paystack_secret();
	?>
	<div class="wrap">
		<h1>1904 Car Wash</h1>
		<?php if ( ! empty( $_GET['updated'] ) ) : ?>
			<div class="notice notice-success"><p><?php echo esc_html( sanitize_text_field( wp_unslash( $_GET['updated'] ) ) ); ?></p></div>
		<?php endif; ?>

		<h2>Wash types and prices</h2>
		<p>Prices are in naira. For a price range (like rugs), put the lowest price in "Price" and the highest in "Up to"; the clerk then types the agreed amount. Leave "Up to" empty for a fixed price. Untick "Active" to hide a wash without losing its history.</p>
		<form method="post" action="<?php echo esc_url( $action ); ?>">
			<?php wp_nonce_field( 'c1904_settings' ); ?>
			<input type="hidden" name="do" value="types">
			<table class="widefat striped" style="max-width:1180px">
				<thead><tr><th>Name</th><th>Vehicle</th><th>Description</th><th>Price (₦)</th><th>Up to (₦)</th><th>Order</th><th>Active</th></tr></thead>
				<tbody>
				<?php foreach ( c1904_wash_types( false ) as $w ) : ?>
					<tr>
						<td><input type="text" name="types[<?php echo (int) $w->id; ?>][name]" value="<?php echo esc_attr( $w->name ); ?>" class="regular-text" style="width:100%"></td>
						<td><input type="text" name="types[<?php echo (int) $w->id; ?>][vehicle]" value="<?php echo esc_attr( $w->vehicle ); ?>" style="width:110px"></td>
						<td><input type="text" name="types[<?php echo (int) $w->id; ?>][description]" value="<?php echo esc_attr( $w->description ); ?>" style="width:100%"></td>
						<td><input type="number" min="0" step="50" name="types[<?php echo (int) $w->id; ?>][price]" value="<?php echo (int) $w->price; ?>" style="width:110px"></td>
						<td><input type="number" min="0" step="50" name="types[<?php echo (int) $w->id; ?>][price_max]" value="<?php echo (int) $w->price_max ? (int) $w->price_max : ''; ?>" style="width:110px"></td>
						<td><input type="number" name="types[<?php echo (int) $w->id; ?>][sort_order]" value="<?php echo (int) $w->sort_order; ?>" style="width:60px"></td>
						<td><input type="checkbox" name="types[<?php echo (int) $w->id; ?>][active]" value="1" <?php checked( $w->active ); ?>></td>
					</tr>
				<?php endforeach; ?>
					<tr>
						<td><input type="text" name="new[name]" placeholder="Add a new wash type" style="width:100%"></td>
						<td><input type="text" name="new[vehicle]" placeholder="Sedan" style="width:110px"></td>
						<td><input type="text" name="new[description]" placeholder="Short description" style="width:100%"></td>
						<td><input type="number" min="0" step="50" name="new[price]" style="width:110px"></td>
						<td><input type="number" min="0" step="50" name="new[price_max]" style="width:110px"></td>
						<td><input type="number" name="new[sort_order]" value="99" style="width:60px"></td>
						<td></td>
					</tr>
				</tbody>
			</table>
			<?php submit_button( 'Save wash types' ); ?>
		</form>

		<h2>Notifications and payments</h2>
		<form method="post" action="<?php echo esc_url( $action ); ?>">
			<?php wp_nonce_field( 'c1904_settings' ); ?>
			<input type="hidden" name="do" value="settings">
			<table class="form-table">
				<tr><th>Wash alert emails</th><td><textarea name="notify_emails" rows="2" class="large-text" placeholder="owner@example.com, manager@example.com"><?php echo esc_textarea( (string) get_site_option( 'c1904_notify_emails', '' ) ); ?></textarea><p class="description">Every logged wash and new booking is emailed here. Separate addresses with commas. Emails go out through FluentSMTP, so set that up for reliable delivery.</p></td></tr>
				<tr><th>Minimum online top-up (₦)</th><td><input type="number" name="min_topup" value="<?php echo (int) get_site_option( 'c1904_min_topup', 1000 ); ?>"></td></tr>
				<tr><th>Paystack public key</th><td><input type="text" name="paystack_public" class="regular-text" value="<?php echo esc_attr( (string) get_site_option( 'c1904_paystack_public', '' ) ); ?>" placeholder="pk_test_..."></td></tr>
				<tr><th>Paystack secret key</th><td>
					<input type="password" name="paystack_secret" class="regular-text" autocomplete="off" placeholder="<?php echo $secret ? esc_attr( 'Saved (' . substr( $secret, 0, 8 ) . '…). Leave blank to keep.' ) : 'sk_test_...'; ?>">
					<?php if ( $secret ) : ?><label><input type="checkbox" name="clear_secret" value="1"> Remove saved key</label><?php endif; ?>
					<p class="description">Use test keys first. In the Paystack dashboard, set the webhook URL to <code><?php echo esc_html( c1904_app_url( '/wp-json/c1904/v1/paystack-webhook' ) ); ?></code></p>
				</td></tr>
				<tr><th>Card gateway</th><td><select name="gateway"><option value="paystack" <?php selected( 'paystack', c1904_gateway() ); ?>>Paystack</option><option value="flutterwave" <?php selected( 'flutterwave', c1904_gateway() ); ?>>Flutterwave</option></select><p class="description">If the chosen one has no key yet, the other is used.</p></td></tr>
				<tr><th>Flutterwave secret key</th><td><input type="password" name="flw_secret" class="regular-text" autocomplete="off" placeholder="<?php echo c1904_flw_secret() ? esc_attr( 'Saved (' . substr( c1904_flw_secret(), 0, 8 ) . '…). Leave blank to keep.' ) : 'FLWSECK_TEST-...'; ?>"></td></tr>
				<tr><th>Flutterwave webhook secret hash</th><td><input type="password" name="flw_hash" class="regular-text" autocomplete="off" placeholder="<?php echo c1904_flw_hash() ? 'Saved. Leave blank to keep.' : 'Same hash as in Flutterwave'; ?>"><?php if ( c1904_flw_secret() ) : ?> <label><input type="checkbox" name="clear_flw" value="1"> Remove saved Flutterwave keys</label><?php endif; ?><p class="description">Webhook URL: <code><?php echo esc_html( c1904_app_url( '/wp-json/c1904/v1/flutterwave-webhook' ) ); ?></code></p></td></tr>
			</table>
			<?php submit_button( 'Save settings' ); ?>
		</form>
	</div>
	<?php
}

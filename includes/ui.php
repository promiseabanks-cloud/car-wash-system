<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Inline line icons (24px grid, stroke = currentColor). */
function c1904_icon( $name, $class = '' ) {
	$p = array(
		'settings' => '<circle cx="12" cy="12" r="3.2"/><path d="M12 3v2.4M12 18.6V21M3 12h2.4M18.6 12H21M5.6 5.6l1.7 1.7M16.7 16.7l1.7 1.7M18.4 5.6l-1.7 1.7M7.3 16.7l-1.7 1.7"/>',
		'home'     => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v9.5h13V10"/><path d="M10 19.5v-5h4v5"/>',
		'calendar' => '<rect x="3.5" y="5" width="17" height="15.5" rx="3"/><path d="M3.5 10h17M8 3v4M16 3v4"/>',
		'car'      => '<path d="M4 15.5V12l2-5h12l2 5v3.5"/><path d="M3 15.5h18v3H3z"/><circle cx="7.5" cy="18.5" r="1.6"/><circle cx="16.5" cy="18.5" r="1.6"/><path d="M6.5 11.5h11"/>',
		'wallet'   => '<rect x="3" y="6" width="18" height="14" rx="3"/><path d="M3 10h18"/><path d="M16 15h2"/><path d="M6 6l9-3 1.5 3"/>',
		'user'     => '<circle cx="12" cy="8.5" r="3.8"/><path d="M4.5 20c1.4-3.8 4.2-5.6 7.5-5.6s6.1 1.8 7.5 5.6"/>',
		'plus'     => '<path d="M12 5v14M5 12h14"/>',
		'list'     => '<path d="M9 6h11M9 12h11M9 18h11"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>',
		'search'   => '<circle cx="11" cy="11" r="6.5"/><path d="m20 20-4.2-4.2"/>',
		'chart'    => '<path d="M4 20V10M10 20V4M16 20v-7M21 20H3"/>',
		'users'    => '<circle cx="9" cy="9" r="3.4"/><path d="M3 19.5c1.1-3.2 3.3-4.8 6-4.8s4.9 1.6 6 4.8"/><path d="M15.5 5.8a3.2 3.2 0 0 1 0 6.3M17.5 14.9c1.8.6 3 2.1 3.6 4.4"/>',
		'more'     => '<circle cx="5" cy="12" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="19" cy="12" r="1.6"/>',
		'chevron'  => '<path d="m9 5 7 7-7 7"/>',
		'back'     => '<path d="m15 5-7 7 7 7"/>',
		'check'    => '<path d="m5 12.5 4.5 4.5L19 7.5"/>',
		'mail'     => '<rect x="3" y="5" width="18" height="14" rx="3"/><path d="m4 7 8 6 8-6"/>',
		'lock'     => '<rect x="4.5" y="10.5" width="15" height="10" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/>',
		'logout'   => '<path d="M15 4h3.5A1.5 1.5 0 0 1 20 5.5v13a1.5 1.5 0 0 1-1.5 1.5H15"/><path d="M10 8l-4 4 4 4M6 12h10"/>',
		'clock'    => '<circle cx="12" cy="12" r="8.5"/><path d="M12 7.5V12l3 2"/>',
		'pin'      => '<path d="M12 21s6-5.6 6-10.5A6 6 0 0 0 6 10.5C6 15.4 12 21 12 21z"/><circle cx="12" cy="10.5" r="2.2"/>',
		'drop'     => '<path d="M12 3.5s6 6.4 6 11a6 6 0 0 1-12 0c0-4.6 6-11 6-11z"/>',
		'spark'    => '<path d="M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M6 18l2.5-2.5M15.5 8.5 18 6"/>',
		'phone'    => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2"/>',
		'sun'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2.5v2.2M12 19.3v2.2M2.5 12h2.2M19.3 12h2.2M5.3 5.3l1.6 1.6M17.1 17.1l1.6 1.6M5.3 18.7l1.6-1.6M17.1 6.9l1.6-1.6"/>',
		'share'    => '<path d="M12 3.5v11M8 7.2l4-3.7 4 3.7"/><path d="M8.5 10.5H7a1.5 1.5 0 0 0-1.5 1.5v7A1.5 1.5 0 0 0 7 20.5h10a1.5 1.5 0 0 0 1.5-1.5v-7a1.5 1.5 0 0 0-1.5-1.5h-1.5"/>',
		'box'      => '<path d="M3.5 8 12 3.5 20.5 8v8L12 20.5 3.5 16z"/><path d="M3.5 8 12 12.5 20.5 8M12 12.5v8"/>',
		'addbox'   => '<rect x="4" y="4" width="16" height="16" rx="4"/><path d="M12 8.5v7M8.5 12h7"/>',
		'dots'     => '<circle cx="12" cy="5.5" r="1.3"/><circle cx="12" cy="12" r="1.3"/><circle cx="12" cy="18.5" r="1.3"/>',
		'moon'     => '<path d="M20 14.6A8.2 8.2 0 0 1 9.4 4a8.2 8.2 0 1 0 10.6 10.6z"/>',
		'globe'    => '<circle cx="12" cy="12" r="8.5"/><path d="M3.5 12h17M12 3.5c2.5 2.6 3.6 5.4 3.6 8.5s-1.1 5.9-3.6 8.5c-2.5-2.6-3.6-5.4-3.6-8.5s1.1-5.9 3.6-8.5z"/>',
		'tag'      => '<path d="M3.5 12.5V4.5h8l9 9-8 8z"/><circle cx="8" cy="9" r="1.4"/>',
		'edit'     => '<path d="M4 20h4L19 9l-4-4L4 16z"/><path d="m13.5 6.5 4 4"/>',
		'trash'    => '<path d="M4.5 7h15M9 7V4.5h6V7M6.5 7l1 13h9l1-13"/>',
		'close'    => '<path d="M6 6l12 12M18 6 6 18"/>',
		'download' => '<path d="M12 4v11M7 10.5l5 5 5-5M4.5 19.5h15"/>',
		'fuel'     => '<path d="M4.5 20.5V5.5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v15"/><path d="M3 20.5h13"/><path d="M7 7.5h5v4H7z"/><path d="M14.5 9.5h2a1.5 1.5 0 0 1 1.5 1.5v5a1.5 1.5 0 0 0 3 0V8l-2.5-2.5"/>',
		'bolt'     => '<path d="M13 3 5 13.5h6L10 21l8-10.5h-6z"/>',
		'bucket'   => '<path d="M5 8h14l-1.6 11.2a1.5 1.5 0 0 1-1.5 1.3H8.1a1.5 1.5 0 0 1-1.5-1.3z"/><path d="M5 8a7 4 0 0 1 14 0"/><circle cx="15.5" cy="4" r="1.2"/><circle cx="18.5" cy="2.8" r=".8"/>',
		'receipt'  => '<path d="M6 3.5h12v17l-2-1.3-2 1.3-2-1.3-2 1.3-2-1.3-2 1.3z"/><path d="M9 8h6M9 11.5h6M9 15h3.5"/>',
		'flag'     => '<path d="M5.5 21V4M5.5 4.5h11.5l-2.2 4.2 2.2 4.3H5.5"/>',
		'video'    => '<rect x="3" y="6.5" width="12.5" height="11" rx="2"/><path d="m15.5 10.5 5-3v9l-5-3"/>',
		'image'    => '<rect x="4" y="4" width="16" height="16" rx="2.5"/><circle cx="9" cy="9.5" r="1.6"/><path d="m4.5 17.5 4.8-4.8 3.4 3.4 2.3-2.3 4.5 4.5"/>',
		'camera'   => '<path d="M4 8.5A1.5 1.5 0 0 1 5.5 7h2.3l1.5-2.2h5.4L16.2 7h2.3A1.5 1.5 0 0 1 20 8.5v9.5a1.5 1.5 0 0 1-1.5 1.5h-13A1.5 1.5 0 0 1 4 18z"/><circle cx="12" cy="13" r="3.6"/>',
		'cup'      => '<path d="M5 8h11v6a5 5 0 0 1-5 5H10a5 5 0 0 1-5-5z"/><path d="M16 9.5h1.5a2.5 2.5 0 0 1 0 5H16"/><path d="M8 3.5c-.8 1 .8 1.6 0 2.8M12 3.5c-.8 1 .8 1.6 0 2.8"/>',
		'idcard'   => '<rect x="3" y="5" width="18" height="14" rx="3"/><circle cx="8.6" cy="10.8" r="1.9"/><path d="M5.8 15.8a2.9 2.9 0 0 1 5.6 0M14.5 10h3.5M14.5 14h3.5"/>',
		'scan'     => '<path d="M4 8.5V6a2 2 0 0 1 2-2h2.5M15.5 4H18a2 2 0 0 1 2 2v2.5M20 15.5V18a2 2 0 0 1-2 2h-2.5M8.5 20H6a2 2 0 0 1-2-2v-2.5"/><path d="M8 8h3v3H8zM13.5 8.2h2.5M13.5 11H16M8 13.8h2.5M8 16h3M13.5 13.5H16V16h-2.5z"/>',
		'monitor'  => '<rect x="3" y="4.5" width="18" height="12.5" rx="2.5"/><path d="M8.5 20.5h7M12 17v3.5"/>',
		'rug'      => '<rect x="5" y="4" width="14" height="16" rx="1.5"/><path d="M8 8h8M8 12h8M8 16h8M5 4 3.5 2.5M19 4l1.5-1.5M5 20l-1.5 1.5M19 20l1.5 1.5"/>',
		'Sedan'    => '<path d="M2.5 15.5v-2.8c0-.7.5-1.3 1.2-1.5L7 10.5l2.8-3h6.4l3.3 3.6c1.2.2 2 1.2 2 2.4v2"/><path d="M2.5 15.5h19"/><circle cx="7" cy="16" r="2"/><circle cx="17" cy="16" r="2"/>',
		'SUV'      => '<path d="M2.5 16V10.5l2-4.5h12l3 4.5 2 1V16"/><path d="M2.5 16h19M4.5 10.5h15"/><circle cx="7" cy="16.5" r="2"/><circle cx="17" cy="16.5" r="2"/><path d="M11 6v4.5"/>',
		'SUV plus' => '<path d="M1.8 16.5V9.5l1.8-4h13.2l3.4 4 1.8 1V16.5"/><path d="M1.8 16.5h20.4M3.6 9.5h16.6M5 3.2h11M8.5 5.5v4M13 5.5v4"/><circle cx="6.5" cy="17" r="2.1"/><circle cx="17.5" cy="17" r="2.1"/>',
		'Maruwa'   => '<path d="M3 15.5h14.5M6 15.5V9h6l2 3.5h3.5"/><path d="M12 9V6.5H9"/><circle cx="6" cy="17" r="2"/><circle cx="17.5" cy="17" r="2"/>',
		'Scooter'  => '<path d="M7.7 17h8.6M18.5 17 15.8 5.5M13.8 5.5h4"/><circle cx="5.5" cy="17" r="2.2"/><circle cx="18.5" cy="17" r="2.2"/>',
		'Bike'     => '<path d="M5.5 16.5 9 9h6l3.5 7.5M9 9l3 7.5L15 9M8 7h2.5M15 9l-1-3h2"/><circle cx="5.5" cy="16.5" r="3"/><circle cx="18.5" cy="16.5" r="3"/>',
		'Rug'      => '<rect x="5" y="4" width="14" height="16" rx="1.5"/><path d="M8 8h8M8 12h8M8 16h8M5 4 3.5 2.5M19 4l1.5-1.5M5 20l-1.5 1.5M19 20l1.5 1.5"/>',
		'Bus'      => '<rect x="2.5" y="5" width="19" height="11" rx="2"/><path d="M2.5 10.5h19M7 5v5.5M12 5v5.5M17 5v5.5"/><circle cx="6.5" cy="17" r="1.8"/><circle cx="17.5" cy="17" r="1.8"/>',
		'Truck'    => '<path d="M2.5 6h11v10h-11zM13.5 9.5h4l3 3.5V16h-7"/><circle cx="6.5" cy="17" r="1.8"/><circle cx="16.5" cy="17" r="1.8"/>',
	);
	return '<svg class="ui-i ' . esc_attr( $class ) . '" viewBox="0 0 24 24" aria-hidden="true">' . ( $p[ $name ] ?? $p['car'] ) . '</svg>';
}

function c1904_vehicle_icon( $type ) {
	return c1904_icon( c1904_clean_vehicle( $type ) ? c1904_clean_vehicle( $type ) : 'Sedan' );
}

function c1904_car_title( $c ) {
	return trim( $c->make . ' ' . $c->model );
}

/**
 * Car details: make and model pickers (searchable sheets on phones), optional year,
 * vehicle type tiles (filled in from the model) and colour swatches.
 */
function c1904_car_fields( $v = array(), $opts = array() ) {
	$v     = wp_parse_args( (array) $v, array( 'make' => '', 'model' => '', 'year' => '', 'color' => '', 'plate' => '', 'vehicle_type' => '' ) );
	$opts  = wp_parse_args( $opts, array( 'color_required' => false ) );
	$cars  = c1904_cars_data();
	$type  = c1904_clean_vehicle( $v['vehicle_type'] );
	$swat  = array(
		'Black'           => '#16181d',
		'White'           => '#ffffff',
		'Silver'          => '#c4c8cf',
		'Grey'            => '#7d838c',
		'Gold'            => '#c9a54a',
		'Champagne'       => '#e3d1ad',
		'Blue'            => '#2357d6',
		'Navy Blue'       => '#1b2a55',
		'Red'             => '#d23a32',
		'Wine / Burgundy' => '#6d1f2c',
		'Green'           => '#2f8f5b',
		'Army Green'      => '#4f5a37',
		'Brown'           => '#6a4630',
		'Beige'           => '#d8c7a6',
		'Orange'          => '#ee7a2b',
		'Yellow'          => '#f4c430',
		'Purple'          => '#6b3fa0',
		'Pearl White'     => '#f4f1ea',
		'Other'           => 'conic-gradient(#d23a32,#f4c430,#2f8f5b,#2357d6,#6b3fa0,#d23a32)',
	);
	ob_start();
	?>
	<div class="ui-carfields" data-carfields>
		<div class="ui-row2">
			<label class="ui-field"><span>Make</span>
				<input type="text" name="make" required autocomplete="off" list="c1904-makes" value="<?php echo esc_attr( $v['make'] ); ?>" placeholder="e.g. Toyota" data-pick="make">
			</label>
			<label class="ui-field"><span>Model</span>
				<input type="text" name="model" autocomplete="off" value="<?php echo esc_attr( $v['model'] ); ?>" placeholder="e.g. Camry" data-pick="model">
			</label>
		</div>
		<datalist id="c1904-makes"><?php foreach ( array_keys( $cars['makes'] ) as $m ) : ?><option value="<?php echo esc_attr( $m ); ?>"><?php endforeach; ?></datalist>

		<div class="ui-field">
			<span>Vehicle type <small data-type-hint><?php echo $type ? '' : 'Picked for you from the model'; ?></small></span>
			<div class="ui-types" role="radiogroup" aria-label="Vehicle type">
				<?php foreach ( c1904_vehicle_types() as $t ) : ?>
					<label class="ui-type">
						<input type="radio" name="vehicle_type" value="<?php echo esc_attr( $t ); ?>" <?php checked( $type, $t ); ?> required>
						<span><?php echo c1904_icon( $t ); // phpcs:ignore ?><b><?php echo esc_html( $t ); ?></b><small><?php echo esc_html( c1904_vehicle_blurb( $t ) ); ?></small></span>
					</label>
				<?php endforeach; ?>
			</div>
		</div>

		<div class="ui-row2">
			<label class="ui-field"><span>Year <small>optional</small></span>
				<select name="year">
					<option value="">Not sure</option>
					<?php foreach ( c1904_years() as $y ) : ?>
						<option <?php selected( (string) $v['year'], (string) $y ); ?>><?php echo (int) $y; ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label class="ui-field"><span>Number plate</span>
				<input type="text" name="plate" required autocomplete="off" autocapitalize="characters" value="<?php echo esc_attr( $v['plate'] ); ?>" placeholder="ABC 123 XY" class="ui-plate">
			</label>
		</div>

		<div class="ui-field">
			<span>Colour<?php echo $opts['color_required'] ? '' : ' <small>optional</small>'; ?></span>
			<div class="ui-swatches" role="radiogroup" aria-label="Colour">
				<?php foreach ( $swat as $name => $hex ) : ?>
					<label class="ui-swatch" title="<?php echo esc_attr( $name ); ?>">
						<input type="radio" name="color" value="<?php echo esc_attr( $name ); ?>" <?php checked( $v['color'], $name ); ?> <?php echo $opts['color_required'] ? 'required' : ''; ?>>
						<span><i style="background:<?php echo esc_attr( $hex ); ?>"></i><?php echo esc_html( $name ); ?></span>
					</label>
				<?php endforeach; ?>
				<?php if ( $v['color'] && ! isset( $swat[ $v['color'] ] ) ) : ?>
					<label class="ui-swatch"><input type="radio" name="color" value="<?php echo esc_attr( $v['color'] ); ?>" checked><span><i></i><?php echo esc_html( $v['color'] ); ?></span></label>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Service cards for one vehicle type. Every service is printed with the types it fits,
 * so the script can switch tiers instantly when the car changes.
 */
function c1904_service_picker( $vehicle, $selected = array(), $agreed = array(), $with_amounts = false ) {
	$vehicle  = c1904_clean_vehicle( $vehicle ) ? c1904_clean_vehicle( $vehicle ) : 'Sedan';
	$selected = array_map( 'intval', (array) $selected );
	$menu     = c1904_menu();
	ob_start();
	echo '<div class="ui-services" data-services data-vehicle="' . esc_attr( $vehicle ) . '">';
	echo '<p class="ui-tier">';
	foreach ( c1904_vehicle_types() as $t ) {
		echo '<span data-tier-icon="' . esc_attr( $t ) . '" ' . ( $t === $vehicle ? '' : 'hidden' ) . '>' . c1904_icon( $t ) . '</span>'; // phpcs:ignore
	}
	echo '<span data-tier>' . esc_html( $vehicle ) . ' prices</span><small>Change the car to see other prices</small></p>';
	foreach ( array( false, true ) as $rugs ) {
		if ( $rugs ) {
			echo '<p class="ui-subhead" data-rugs-head' . ( in_array( $vehicle, array( 'Maruwa', 'Scooter', 'Bike' ), true ) ? ' hidden' : '' ) . '>Rugs <small>add to any visit</small></p>';
		}
		foreach ( $menu as $m ) {
			if ( $m['rug'] !== $rugs ) {
				continue;
			}
			$fits = ( $rugs && ! in_array( $vehicle, array( 'Maruwa', 'Scooter', 'Bike' ), true ) ) || in_array( $vehicle, $m['fits'], true );
			$on   = $fits && in_array( $m['id'], $selected, true );
			$name = $rugs ? $m['tier'] : $m['name'];
			?>
			<label class="ui-service" data-fits="<?php echo esc_attr( $rugs ? 'Sedan SUV SUV_plus Bus Truck Rug' : implode( ' ', array_map( fn( $f ) => str_replace( ' ', '_', $f ), $m['fits'] ) ) ); ?>" data-price="<?php echo (int) $m['price']; ?>" data-max="<?php echo (int) $m['max']; ?>" <?php echo $fits ? '' : 'hidden'; ?>>
				<input type="checkbox" name="wash_type_ids[]" value="<?php echo (int) $m['id']; ?>" <?php checked( $on ); ?> <?php disabled( ! $fits ); ?>>
				<span class="ui-service__body">
					<span class="ui-service__tick"><?php echo c1904_icon( 'check' ); // phpcs:ignore ?></span>
					<span class="ui-service__name"><?php echo esc_html( $name ); ?><?php if ( $m['desc'] ) : ?><small><?php echo esc_html( $m['desc'] ); ?></small><?php endif; ?></span>
					<span class="ui-service__price"><?php echo esc_html( $m['max'] ? c1904_naira( $m['price'] ) . '–' . number_format( $m['max'] ) : c1904_naira( $m['price'] ) ); ?></span>
				</span>
				<?php if ( $with_amounts && $m['max'] ) : ?>
					<span class="ui-service__agree">Agreed amount (₦)
						<input type="number" inputmode="numeric" name="amounts[<?php echo (int) $m['id']; ?>]" min="<?php echo (int) $m['price']; ?>" max="<?php echo (int) $m['max']; ?>" step="500" value="<?php echo esc_attr( $agreed[ $m['id'] ] ?? '' ); ?>" placeholder="<?php echo esc_attr( number_format( $m['price'] ) . ' to ' . number_format( $m['max'] ) ); ?>">
					</span>
				<?php endif; ?>
			</label>
			<?php
		}
	}
	echo '</div>';
	return ob_get_clean();
}

function c1904_empty( $icon, $title, $text = '', $action = '' ) {
	return '<div class="ui-empty">' . c1904_icon( $icon ) . '<b>' . esc_html( $title ) . '</b>' . ( $text ? '<p>' . esc_html( $text ) . '</p>' : '' ) . $action . '</div>';
}

/** "Good morning" in Lagos time. */
function c1904_greeting() {
	$h = (int) current_time( 'G' );
	return $h < 12 ? 'Good morning' : ( $h < 17 ? 'Good afternoon' : 'Good evening' );
}

/** Sun, setting sun and moon for the greeting; the app shows the one for the visitor's own clock. */
function c1904_greet_icons() {
	$h    = (int) current_time( 'G' );
	$now  = $h < 12 ? 'morning' : ( $h < 17 ? 'afternoon' : 'evening' );
	$svgs = array(
		'morning'   => '<circle cx="12" cy="12" r="4.2"/><path d="M12 2.8v2.4M12 18.8v2.4M2.8 12h2.4M18.8 12h2.4M5.5 5.5l1.7 1.7M16.8 16.8l1.7 1.7M5.5 18.5l1.7-1.7M16.8 7.2l1.7-1.7"/>',
		'afternoon' => '<path d="M6.5 16a5.5 5.5 0 0 1 11 0"/><path d="M3 19.5h18M12 6v2.4M4.6 9.6l1.7 1.7M19.4 9.6l-1.7 1.7"/>',
		'evening'   => '<path d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10z"/>',
	);
	$out = '';
	foreach ( $svgs as $k => $d ) {
		$out .= '<svg class="ui-i" viewBox="0 0 24 24" data-greet-icon="' . $k . '"' . ( $k === $now ? '' : ' hidden' ) . ' aria-hidden="true">' . $d . '</svg>';
	}
	return $out;
}

/** Greeting block at the top of a home screen: time of day, first name, date. $tag shows under the date (staff role). */
function c1904_hello( $u, $tag = '' ) {
	?>
	<div class="ui-hello">
		<h2 class="ui-hello__line"><span class="ui-hello__icon"><?php echo c1904_greet_icons(); // phpcs:ignore ?></span><span class="ui-hello__words"><span class="ui-hello__hi" data-greet-text><?php echo esc_html( c1904_greeting() ); ?>,</span> <span class="ui-hello__name"><?php echo esc_html( c1904_first_name( $u ) ); ?></span></span></h2>
		<?php echo c1904_theme_toggle(); // phpcs:ignore ?>
		<p class="ui-hello__meta"><?php if ( $tag ) : ?><span class="ui-hello__tag"><?php echo esc_html( $tag ); ?></span><?php endif; ?><span class="ui-hello__date"><?php echo esc_html( current_time( 'l, j F' ) ); ?></span></p>
		<a class="ui-top__site ui-hello__site" href="<?php echo esc_url( c1904_main_url() ); ?>" aria-label="Go to the main website, 1904solutions.com"><?php echo c1904_icon( 'globe' ); // phpcs:ignore ?><span>1904solutions.com</span></a>
	</div>
	<?php
}

/** Labelled on/off switch for dark mode. */
function c1904_theme_toggle() {
	return '<button type="button" class="ui-switch" role="switch" aria-checked="false" data-theme-toggle><span class="ui-switch__label">Dark mode</span><span class="ui-switch__track"><span class="ui-switch__knob">' . c1904_icon( 'sun' ) . c1904_icon( 'moon' ) . '</span></span></button>';
}

/** Appearance row for the Me / More screens: Auto follows the phone's own setting. */
function c1904_theme_picker() {
	$opts = array( 'auto' => 'Auto', 'light' => 'Light', 'dark' => 'Dark' );
	$out  = '<div class="ui-appearance"><span class="ui-appearance__label">' . c1904_icon( 'moon' ) . '<span>Appearance</span></span><div class="ui-seg ui-seg--sm" role="radiogroup" aria-label="Appearance">';
	foreach ( $opts as $k => $label ) {
		$out .= '<button type="button" role="radio" data-theme-set="' . $k . '">' . $label . '</button>';
	}
	return $out . '</div></div>';
}

/** Staff role as shown to people. */
function c1904_role_label( $u ) {
	if ( is_super_admin( $u->ID ) || in_array( 'administrator', (array) $u->roles, true ) ) {
		return 'Admin';
	}
	if ( in_array( 'c1904_ceo', (array) $u->roles, true ) ) {
		return 'CEO';
	}
	if ( in_array( 'c1904_cfo', (array) $u->roles, true ) ) {
		return 'CFO';
	}
	if ( in_array( 'c1904_accountant', (array) $u->roles, true ) ) {
		return 'Accountant';
	}
	if ( in_array( 'c1904_hr', (array) $u->roles, true ) ) {
		return 'HR';
	}
	if ( in_array( 'c1904_cashier', (array) $u->roles, true ) ) {
		return 'Cashier';
	}
	if ( in_array( 'c1904_manager', (array) $u->roles, true ) ) {
		return 'Manager';
	}
	return in_array( 'c1904_admin', (array) $u->roles, true ) ? 'Admin' : 'Clerk';
}

/** Display name for a staff role slug. */
function c1904_role_name( $role ) {
	return array( 'c1904_ceo' => 'CEO', 'c1904_manager' => 'Manager', 'c1904_admin' => 'Admin', 'c1904_accountant' => 'Accountant', 'c1904_cfo' => 'CFO', 'c1904_hr' => 'HR', 'c1904_cashier' => 'Cashier' )[ $role ] ?? 'Clerk';
}

function c1904_first_name( $u ) {
	$n = trim( (string) $u->display_name );
	return $n ? strtok( $n, ' ' ) : 'there';
}

/** Install screen for staff: phones must install the app before using it, computers get a banner. */
function c1904_install_gate() {
	$logo = esc_url( C1904_URL . 'assets/icon-192.png' );
	?>
	<div class="ui-install" data-install-gate hidden role="dialog" aria-modal="true" aria-labelledby="ui-install-title">
		<div class="ui-install__card">
			<img class="ui-install__icon" src="<?php echo $logo; // phpcs:ignore ?>" alt="" width="76" height="76">
			<h2 id="ui-install-title">Install the 1904 Staff app</h2>
			<p class="ui-install__lead">The team uses 1904 from the home screen. It opens faster, stays logged in and works like a normal app. It takes about 10 seconds.</p>

			<div data-install-os="android">
				<button type="button" class="ui-btn ui-btn--block ui-install__go" data-install-go hidden><?php echo c1904_icon( 'download' ); // phpcs:ignore ?>Install the app</button>
				<ol class="ui-install__steps" data-install-manual>
					<li><span class="ui-install__key"><?php echo c1904_icon( 'dots' ); // phpcs:ignore ?></span><span>Tap the <b>menu</b> button at the top right of Chrome.</span></li>
					<li><span class="ui-install__key"><?php echo c1904_icon( 'download' ); // phpcs:ignore ?></span><span>Tap <b>Install app</b> or <b>Add to Home screen</b>.</span></li>
					<li><span class="ui-install__key"><?php echo c1904_icon( 'check' ); // phpcs:ignore ?></span><span>Tap <b>Install</b>, then open <b>1904 Staff</b> from your home screen.</span></li>
				</ol>
			</div>

			<div data-install-os="ios">
				<ol class="ui-install__steps">
					<li><span class="ui-install__key"><?php echo c1904_icon( 'share' ); // phpcs:ignore ?></span><span>Tap the <b>Share</b> button in Safari's bar.</span></li>
					<li><span class="ui-install__key"><?php echo c1904_icon( 'addbox' ); // phpcs:ignore ?></span><span>Scroll down and tap <b>Add to Home Screen</b>.</span></li>
					<li><span class="ui-install__key"><?php echo c1904_icon( 'check' ); // phpcs:ignore ?></span><span>Tap <b>Add</b>, then open <b>1904 Staff</b> from your home screen.</span></li>
				</ol>
				<p class="ui-install__note" data-install-ios-other hidden>Using Chrome? It works best in Safari. Copy this link and open it in Safari: <b>admin.1904solutions.com</b></p>
				<div class="ui-install__arrow" aria-hidden="true"><?php echo c1904_icon( 'share' ); // phpcs:ignore ?></div>
			</div>

			<div class="ui-install__done" data-install-done hidden>
				<?php echo c1904_icon( 'check' ); // phpcs:ignore ?>
				<b>Installed.</b>
				<span>Close this browser and open <b>1904 Staff</b> from your home screen.</span>
			</div>
			<p class="ui-install__help">Stuck? Ask your manager to help you set it up.</p>
		</div>
	</div>
	<div class="ui-installbar" data-install-bar hidden>
		<img src="<?php echo $logo; // phpcs:ignore ?>" alt="" width="40" height="40">
		<span><b>Install the 1904 Staff app</b><small>Open it from your desktop or taskbar like a normal app.</small></span>
		<button type="button" class="ui-btn" data-install-go>Install</button>
		<button type="button" class="ui-iconbtn" data-install-later aria-label="Not now"><?php echo c1904_icon( 'close' ); // phpcs:ignore ?></button>
	</div>
	<?php
}

/** When the staff app was first opened from the home screen, or empty. */
function c1904_app_installed( $uid ) {
	return (string) get_user_meta( $uid, 'c1904_app_installed', true );
}

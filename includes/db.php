<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function c1904_install() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();

	dbDelta(
		'CREATE TABLE ' . c1904_table( 'wash_types' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(120) NOT NULL,
		description varchar(255) NOT NULL DEFAULT '',
		vehicle varchar(30) NOT NULL DEFAULT '',
		price bigint(20) NOT NULL DEFAULT 0,
		price_max bigint(20) NOT NULL DEFAULT 0,
		active tinyint(1) NOT NULL DEFAULT 1,
		sort_order int(11) NOT NULL DEFAULT 0,
		PRIMARY KEY  (id)
		) $c;"
	);

	dbDelta(
		'CREATE TABLE ' . c1904_table( 'cars' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		make varchar(60) NOT NULL,
		model varchar(60) NOT NULL DEFAULT '',
		year varchar(4) NOT NULL DEFAULT '',
		color varchar(40) NOT NULL DEFAULT '',
		plate varchar(20) NOT NULL,
		vehicle_type varchar(12) NOT NULL DEFAULT '',
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY user_id (user_id),
		KEY plate (plate)
		) $c;"
	);

	dbDelta(
		'CREATE TABLE ' . c1904_table( 'bookings' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		car_id bigint(20) unsigned NOT NULL DEFAULT 0,
		make varchar(60) NOT NULL,
		model varchar(60) NOT NULL DEFAULT '',
		color varchar(40) NOT NULL DEFAULT '',
		plate varchar(20) NOT NULL,
		vehicle_type varchar(12) NOT NULL DEFAULT '',
		wash_type_id bigint(20) unsigned NOT NULL,
		items text NULL,
		booking_date date NOT NULL,
		time_of_day varchar(12) NOT NULL,
		notes varchar(255) NOT NULL DEFAULT '',
		status varchar(12) NOT NULL DEFAULT 'BOOKED',
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY user_id (user_id),
		KEY booking_date (booking_date)
		) $c;"
	);

	dbDelta(
		'CREATE TABLE ' . c1904_table( 'wallet_tx' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		amount bigint(20) NOT NULL,
		kind varchar(12) NOT NULL,
		reference varchar(80) NOT NULL,
		description varchar(255) NOT NULL DEFAULT '',
		balance_after bigint(20) NOT NULL DEFAULT 0,
		created_by bigint(20) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY reference (reference),
		KEY user_id (user_id)
		) $c;"
	);

	dbDelta(
		'CREATE TABLE ' . c1904_table( 'topups' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL,
		reference varchar(80) NOT NULL,
		amount bigint(20) NOT NULL,
		status varchar(12) NOT NULL DEFAULT 'PENDING',
		created_at datetime NOT NULL,
		paid_at datetime NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY reference (reference),
		KEY user_id (user_id)
		) $c;"
	);

	dbDelta(
		'CREATE TABLE ' . c1904_table( 'washes' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		client_name varchar(120) NOT NULL,
		client_phone varchar(30) NOT NULL DEFAULT '',
		customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
		make varchar(60) NOT NULL,
		model varchar(60) NOT NULL DEFAULT '',
		year varchar(4) NOT NULL DEFAULT '',
		color varchar(40) NOT NULL,
		plate varchar(20) NOT NULL,
		vehicle_type varchar(12) NOT NULL DEFAULT '',
		time_of_day varchar(12) NOT NULL,
		wash_type_id bigint(20) unsigned NOT NULL,
		wash_name varchar(255) NOT NULL,
		items text NULL,
		amount bigint(20) NOT NULL,
		payment_method varchar(12) NOT NULL,
		booking_id bigint(20) unsigned NOT NULL DEFAULT 0,
		wallet_tx_id bigint(20) unsigned NOT NULL DEFAULT 0,
		recorded_by bigint(20) unsigned NOT NULL,
		washer_id bigint(20) unsigned NOT NULL DEFAULT 0,
		washer_name varchar(120) NOT NULL DEFAULT '',
		status varchar(10) NOT NULL DEFAULT 'OK',
		void_reason varchar(255) NOT NULL DEFAULT '',
		remark text NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY created_at (created_at),
		KEY plate (plate),
		KEY customer_id (customer_id),
		KEY washer_id (washer_id)
		) $c;"
	);

	// v7: washers, the people who physically wash the cars. Managed list, each earns 40% per wash.
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'washers' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(120) NOT NULL,
		phone varchar(30) NOT NULL DEFAULT '',
		active tinyint(1) NOT NULL DEFAULT 1,
		created_by bigint(20) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY active (active)
		) $c;"
	);

	// v8: daily remarks. One short end-of-day note per staff member per day.
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'daily_remarks' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		staff_id bigint(20) unsigned NOT NULL,
		remark_date date NOT NULL,
		body text NOT NULL,
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY staff_day (staff_id,remark_date),
		KEY remark_date (remark_date)
		) $c;"
	);

	// v4: expenses logged by managers and the CEO, each with a proof photo or video.
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'expenses' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		category varchar(80) NOT NULL,
		item varchar(160) NOT NULL DEFAULT '',
		quantity varchar(60) NOT NULL DEFAULT '',
		litres decimal(10,2) NOT NULL DEFAULT 0,
		amount decimal(14,2) NOT NULL DEFAULT 0,
		spent_on date NOT NULL,
		note varchar(255) NOT NULL DEFAULT '',
		proof_url varchar(255) NOT NULL DEFAULT '',
		proof_file varchar(255) NOT NULL DEFAULT '',
		proof_kind varchar(10) NOT NULL DEFAULT '',
		proof_size bigint(20) NOT NULL DEFAULT 0,
		recorded_by bigint(20) unsigned NOT NULL,
		status varchar(10) NOT NULL DEFAULT 'OK',
		void_reason varchar(255) NOT NULL DEFAULT '',
		voided_by bigint(20) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY spent_on (spent_on),
		KEY category (category)
		) $c;"
	);

	// v10: finance audit trail (who looked at or changed finance data). Never edited or deleted by the app.
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'finance_audit' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		user_id bigint(20) unsigned NOT NULL DEFAULT 0,
		user_name varchar(120) NOT NULL DEFAULT '',
		action varchar(60) NOT NULL,
		detail varchar(255) NOT NULL DEFAULT '',
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY created_at (created_at)
		) $c;"
	);

	// v11: payroll: pay profiles, monthly salary runs and their lines.
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'pay_profiles' ) . " (
		user_id bigint(20) unsigned NOT NULL,
		pay_type varchar(10) NOT NULL DEFAULT 'fixed',
		salary bigint(20) NOT NULL DEFAULT 0,
		start_date date NOT NULL,
		bank_name varchar(80) NOT NULL DEFAULT '',
		account_no varchar(20) NOT NULL DEFAULT '',
		account_name varchar(120) NOT NULL DEFAULT '',
		updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (user_id)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'pay_runs' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		period char(7) NOT NULL,
		status varchar(10) NOT NULL DEFAULT 'DRAFT',
		total bigint(20) NOT NULL DEFAULT 0,
		note varchar(255) NOT NULL DEFAULT '',
		created_by bigint(20) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		submitted_by bigint(20) unsigned NOT NULL DEFAULT 0,
		submitted_at datetime NULL,
		approved_by bigint(20) unsigned NOT NULL DEFAULT 0,
		approved_at datetime NULL,
		paid_by bigint(20) unsigned NOT NULL DEFAULT 0,
		paid_at datetime NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY period (period)
		) $c;"
	);
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'pay_lines' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		run_id bigint(20) unsigned NOT NULL,
		user_id bigint(20) unsigned NOT NULL,
		name varchar(120) NOT NULL,
		role varchar(30) NOT NULL DEFAULT '',
		base bigint(20) NOT NULL DEFAULT 0,
		days_worked int(11) NOT NULL DEFAULT 0,
		days_in_month int(11) NOT NULL DEFAULT 0,
		earned bigint(20) NOT NULL DEFAULT 0,
		adjust bigint(20) NOT NULL DEFAULT 0,
		adjust_note varchar(255) NOT NULL DEFAULT '',
		net bigint(20) NOT NULL DEFAULT 0,
		bank_name varchar(80) NOT NULL DEFAULT '',
		account_no varchar(20) NOT NULL DEFAULT '',
		account_name varchar(120) NOT NULL DEFAULT '',
		PRIMARY KEY  (id),
		KEY run_id (run_id)
		) $c;"
	);

	// v5: private staff reports, read only by the CEO and super admins.
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'concerns' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		kind varchar(10) NOT NULL DEFAULT 'person',
		subject_id bigint(20) unsigned NOT NULL DEFAULT 0,
		topic varchar(80) NOT NULL DEFAULT '',
		details text NOT NULL,
		happened_on date NOT NULL,
		evidence_url varchar(255) NOT NULL DEFAULT '',
		evidence_file varchar(255) NOT NULL DEFAULT '',
		evidence_kind varchar(10) NOT NULL DEFAULT '',
		reporter_id bigint(20) unsigned NOT NULL,
		status varchar(12) NOT NULL DEFAULT 'NEW',
		outcome text NOT NULL,
		handled_by bigint(20) unsigned NOT NULL DEFAULT 0,
		seen_at datetime DEFAULT NULL,
		seen_by bigint(20) unsigned NOT NULL DEFAULT 0,
		last_reply_at datetime DEFAULT NULL,
		reporter_read_at datetime DEFAULT NULL,
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY status (status),
		KEY subject_id (subject_id),
		KEY reporter_id (reporter_id)
		) $c;"
	);

	// v6: replies from the CEO that the sender can read.
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'concern_replies' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		concern_id bigint(20) unsigned NOT NULL,
		author_id bigint(20) unsigned NOT NULL,
		body text NOT NULL,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		KEY concern_id (concern_id)
		) $c;"
	);

	// v9: 1904 Cafe. Menu categories, menu items and the orders rung up at the counter.
	dbDelta(
		'CREATE TABLE ' . c1904_table( 'cafe_categories' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		name varchar(80) NOT NULL,
		sort_order int(11) NOT NULL DEFAULT 0,
		active tinyint(1) NOT NULL DEFAULT 1,
		PRIMARY KEY  (id)
		) $c;"
	);

	dbDelta(
		'CREATE TABLE ' . c1904_table( 'cafe_items' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		category_id bigint(20) unsigned NOT NULL,
		name varchar(120) NOT NULL,
		description varchar(255) NOT NULL DEFAULT '',
		price bigint(20) NOT NULL DEFAULT 0,
		photo_url varchar(255) NOT NULL DEFAULT '',
		photo_file varchar(255) NOT NULL DEFAULT '',
		sold_out tinyint(1) NOT NULL DEFAULT 0,
		active tinyint(1) NOT NULL DEFAULT 1,
		sort_order int(11) NOT NULL DEFAULT 0,
		created_at datetime NULL,
		PRIMARY KEY  (id),
		KEY category_id (category_id)
		) $c;"
	);

	dbDelta(
		'CREATE TABLE ' . c1904_table( 'cafe_orders' ) . " (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		order_key varchar(40) NOT NULL,
		items text NOT NULL,
		item_count int(11) NOT NULL DEFAULT 0,
		amount bigint(20) NOT NULL,
		payment_method varchar(12) NOT NULL,
		customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
		customer_name varchar(120) NOT NULL DEFAULT '',
		wallet_tx_id bigint(20) unsigned NOT NULL DEFAULT 0,
		note varchar(255) NOT NULL DEFAULT '',
		cashier_id bigint(20) unsigned NOT NULL,
		cashier_name varchar(120) NOT NULL DEFAULT '',
		status varchar(10) NOT NULL DEFAULT 'OK',
		void_reason varchar(255) NOT NULL DEFAULT '',
		voided_by bigint(20) unsigned NOT NULL DEFAULT 0,
		created_at datetime NOT NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY order_key (order_key),
		KEY created_at (created_at),
		KEY cashier_id (cashier_id)
		) $c;"
	);

	// Starter categories for a brand new cafe menu. Items and prices are the manager's to add.
	$cc = c1904_table( 'cafe_categories' );
	if ( ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM $cc" ) ) { // phpcs:ignore
		foreach ( array( 'Hot drinks', 'Cold drinks', 'Food', 'Snacks' ) as $i => $n ) {
			$wpdb->insert( $cc, array( 'name' => $n, 'sort_order' => $i + 1, 'active' => 1 ) );
		}
	}

	// 1904 price list (October 2026). price_max above price = a range; the clerk enters the agreed amount.
	$t = c1904_table( 'wash_types' );
	if ( ! (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ) ) { // phpcs:ignore
		foreach ( c1904_default_wash_types() as $i => $d ) {
			$wpdb->insert(
				$t,
				array(
					'name'       => $d[0],
					'vehicle'    => $d[1],
					'price'      => $d[2],
					'price_max'  => $d[3],
					'sort_order' => $i,
				)
			);
		}
	}

	// v3: every car carries a vehicle type (Sedan, SUV, Bus, Truck) that decides its price tier.
	$cars = c1904_table( 'cars' );
	foreach ( (array) $wpdb->get_results( "SELECT id, make, model FROM $cars WHERE vehicle_type = ''" ) as $car ) { // phpcs:ignore
		$wpdb->update( $cars, array( 'vehicle_type' => c1904_guess_vehicle( $car->make, $car->model ) ), array( 'id' => $car->id ) );
	}

	update_site_option( 'c1904_db_version', C1904_DB_VERSION );
}

function c1904_maybe_upgrade() {
	if ( get_site_option( 'c1904_db_version' ) !== C1904_DB_VERSION ) {
		c1904_install();
	}
}

function c1904_default_wash_types() {
	return array(
		array( 'Normal wash', 'Sedan', 1500, 0 ),
		array( 'Normal wash', 'SUV', 2000, 0 ),
		array( 'Body wash', 'Sedan', 1000, 0 ),
		array( 'Body wash', 'SUV', 1500, 0 ),
		array( 'Vacuuming', 'Sedan', 1000, 0 ),
		array( 'Vacuuming', 'SUV', 1000, 0 ),
		array( 'Engine wash', 'Sedan', 2000, 0 ),
		array( 'Engine wash', 'SUV', 3000, 0 ),
		array( 'Buffing and waxing', 'Sedan', 12000, 0 ),
		array( 'Buffing and waxing', 'SUV', 15000, 0 ),
		array( 'Dry wash', 'Sedan', 13000, 0 ),
		array( 'Dry wash', 'SUV', 15000, 0 ),
		array( 'Interior wash', 'Sedan', 18000, 0 ),
		array( 'Interior wash', 'SUV', 23000, 0 ),
		array( 'Rug', 'Small rug', 7000, 15000 ),
		array( 'Rug', 'Big rug', 15000, 25000 ),
		array( 'Normal wash', 'Bus', 3000, 5000 ),
		array( 'Normal wash', 'Truck', 5000, 7000 ),
		array( 'Interior wash', 'Bus', 23000, 0 ),
		array( 'Interior wash', 'Truck', 23000, 0 ),
		array( 'Buffing and waxing', 'Bus or truck', 15000, 0 ),
	);
}

<?php
/**
 * Staff app: Settings hub (super admin and managers).
 * One place that links to every setting: prices, staff, cafe, card payments, Gokada, Chowdeck, finance, tax, HR, printers.
 * Lives at ?tab=more&view=settings so shell.php stays untouched. A "Settings" item is added to the sidebar
 * (templates/shell.php) and to the top of More (staff-screens.php). Each card appears only if the person may open it.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function c1904_hub_allowed() {
	return is_user_logged_in() && function_exists( 'c1904_is_staff_site' ) && c1904_is_staff_site() && ( current_user_can( 'c1904_manage' ) || current_user_can( 'manage_network_options' ) );
}

function c1904_hub_url() {
	return c1904_staff_link( 'more', array( 'view' => 'settings' ) );
}

function c1904_hub_active() {
	return 'more' === sanitize_key( $_GET['tab'] ?? '' ) && 'settings' === sanitize_key( $_GET['view'] ?? '' ); // phpcs:ignore
}

/** Sidebar item: [label, icon, url, active]. Null when this person has no settings to open. */
function c1904_hub_nav() {
	return c1904_hub_allowed() ? array( 'Settings', 'settings', c1904_hub_url(), c1904_hub_active() ) : null;
}

/** First line of the More menu, for phones where the sidebar is not shown. */
function c1904_hub_more_link() {
	if ( ! c1904_hub_allowed() ) {
		return '';
	}
	return '<a href="' . esc_url( c1904_hub_url() ) . '">' . c1904_icon( 'settings' ) . '<span>Settings <small>Prices, payments, delivery, finance, tax, printers</small></span>' . c1904_icon( 'chevron' ) . '</a>';
}

/** Groups of [title, note, url, icon, chip]. Only what this person may open. */
function c1904_hub_groups() {
	$sa    = current_user_can( 'manage_network_options' );
	$mg    = current_user_can( 'c1904_manage' );
	$cafe  = function_exists( 'c1904_in_unit' ) ? ( c1904_in_unit( 'cafe' ) || $sa ) : $sa;
	$l     = fn( $s, $a = array() ) => c1904_staff_link( $s, $a );
	$g     = array();
	$chip  = fn( $on, $yes = 'On', $no = 'Off' ) => array( $on ? $yes : $no, $on );

	$biz = array();
	if ( $sa ) {
		$biz[] = array( 'Prices and wash settings', 'Wash types and prices, alert emails, minimum top-up', $l( 'settings' ), 'tag', null );
	}
	if ( $mg ) {
		$biz[] = array( 'Staff accounts', 'Add people, roles, which business they work in', $l( 'team' ), 'users', null );
		$biz[] = array( 'Washers', 'The list washers are picked from', $l( 'washers' ), 'user', null );
		$biz[] = array( 'Washer pay', '40% per wash, by week', $l( 'pay' ), 'wallet', null );
	}
	if ( $biz ) {
		$g['Business'] = $biz;
	}

	$caf = array();
	if ( $mg && $cafe ) {
		$caf[] = array( 'Cafe menu', 'Items, prices, photos, sold out', $l( 'cafe_menu' ), 'cup', null );
		if ( function_exists( 'c1904_mb_on' ) ) {
			$caf[] = array( 'Membership', 'Members, price, free washes, sell a membership', $l( 'cafe_members' ), 'idcard', $chip( c1904_mb_on() ) );
		}
		$caf[] = array( 'Customer screen', 'Pair the display, promotions', $l( 'cafe_screen' ), 'monitor', null );
		$caf[] = array( '1904 Cafe app', c1904_on_floor( 'cafe' ) ? 'Counter, orders, sales' : 'Orders, menu, sales', home_url( '/?app=cafe' ), 'cup', null );
	}
	if ( $caf ) {
		$g['Cafe'] = $caf;
	}

	$pay = array();
	if ( $sa ) {
		$card  = function_exists( 'c1904_card_enabled' ) && c1904_card_enabled();
		$label = $card && function_exists( 'c1904_card_label' ) ? c1904_card_label() : 'Not set up';
		$pay[] = array( 'Card payments', 'Paystack and Flutterwave keys, which one is used', $l( 'cafe_pay' ), 'wallet', array( $label, $card ) );
		$pay[] = array( 'Gokada delivery', 'Riders, pickup point, dashboard', $l( 'cafe_pay', array( 'view' => 'gokada' ) ), 'pin', $chip( (bool) get_site_option( 'c1904_gk_on', 0 ) ) );
		$keys  = function_exists( 'c1904_cd_key' ) && '' !== c1904_cd_key() && '' !== c1904_cd_ref();
		$pay[] = array( 'Chowdeck', 'Key, webhook, pastry stock', $l( 'cafe_pay', array( 'view' => 'chowdeck' ) ), 'bolt', $chip( $keys, 'Connected', 'Not set up' ) );
	}
	if ( function_exists( 'c1904_cds_can_view' ) && c1904_cds_can_view() ) {
		$pay[] = array( 'Chowdeck sales', 'Orders, gross, 20% cut, net received', $l( 'cafe_pay', array( 'view' => 'chowdeck_sales' ) ), 'bolt', '' );
	}
	if ( $pay ) {
		$g['Payments and sales channels'] = $pay;
	}

	$fin = array();
	if ( current_user_can( 'c1904_finance' ) || $mg ) {
		$fin[] = array( 'Finance desk', 'Money in, history, profit, audit', $l( 'fin_today' ), 'chart', null );
	}
	if ( current_user_can( 'c1904_finance' ) ) {
		$fin[] = array( 'Payroll', 'Salary runs and payslips', $l( 'fin_payroll' ), 'wallet', null );
	}
	if ( current_user_can( 'c1904_expenses' ) ) {
		$fin[] = array( 'Expense items and prices', 'The item list that requisitions and stock use', $l( 'exp_items' ), 'receipt', null );
	}
	if ( function_exists( 'fh_url' ) && $mg ) {
		$fin[] = array( 'Finance staff and budgets', 'Officers, approvals, department budgets', fh_url( 'settings' ), 'users', null );
		$fin[] = array( 'Tax', 'VAT and consumption tax switches and reports', fh_url( 'tax' ), 'receipt', null );
	}
	if ( $fin ) {
		$g['Finance and tax'] = $fin;
	}

	$hr = array();
	if ( current_user_can( 'c1904_hr_review' ) || $mg ) {
		$hr[] = array( 'HR desk', 'Clock-ins, people, selfies', $l( 'hr_home' ), 'clock', null );
		$hr[] = array( 'Work hours', 'Clock-in rules and privacy', $l( 'hr_spots' ), 'clock', null );
	}
	if ( $hr ) {
		$g['People'] = $hr;
	}

	$dev = array();
	if ( $sa && function_exists( 'fa_link' ) ) {
		$dev[] = array( 'Who can open what', 'Choose which roles open Inventory, Requisitions and more', fa_link(), 'users', null );
	}
	if ( $sa ) {
		$dev[] = array( 'Receipt printers', 'Shared printer profiles (opens Network Admin)', network_admin_url( 'settings.php?page=1904-printers' ), 'receipt', null );
	}
	if ( $sa && function_exists( 'xm_link' ) ) {
		$dev[] = array( 'Christmas look', 'Snow, lights and Santa hats on every page', xm_link(), 'bolt', $chip( xm_on() ) );
	}
	if ( $sa && function_exists( 'c1904_ta_link' ) ) {
		$dev[] = array( 'Test accounts', 'Accounts for trying the app. Nothing they do counts in figures', c1904_ta_link(), 'user', $chip( (bool) c1904_test_ids(), 'In use', 'None' ) );
	}
	if ( $sa && function_exists( 'chu_link' ) ) {
		$dev[] = array( 'Chuchu assistant', 'Voice and text helper, Gemini key, on or off', chu_link(), 'bolt', $chip( chu_on() ) );
	}
	$dev[] = array( 'Edit profile', 'Your photo, phone, email and password', $l( 'profile' ), 'user', null );
	$g['Devices and account'] = $dev;
	return $g;
}

function c1904_hub_route() {
	if ( ! c1904_hub_active() || ! c1904_hub_allowed() ) {
		return false;
	}
	if ( 'access' === sanitize_key( $_GET['sh'] ?? '' ) && function_exists( 'fa_screen' ) ) { // phpcs:ignore
		echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/settings-hub.css?v=' . C1904_VERSION ) . '">'; // phpcs:ignore
		fa_screen();
		return true;
	}
	if ( 'christmas' === sanitize_key( $_GET['sh'] ?? '' ) && function_exists( 'xm_screen' ) ) { // phpcs:ignore
		echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/settings-hub.css?v=' . C1904_VERSION ) . '">'; // phpcs:ignore
		xm_screen();
		return true;
	}
	if ( 'tests' === sanitize_key( $_GET['sh'] ?? '' ) && function_exists( 'c1904_ta_screen' ) ) { // phpcs:ignore
		echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/settings-hub.css?v=' . C1904_VERSION ) . '">'; // phpcs:ignore
		c1904_ta_screen();
		return true;
	}
	if ( 'chuchu' === sanitize_key( $_GET['sh'] ?? '' ) && function_exists( 'chu_screen' ) ) { // phpcs:ignore
		echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/settings-hub.css?v=' . C1904_VERSION ) . '">'; // phpcs:ignore
		chu_screen();
		return true;
	}
	echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/settings-hub.css?v=' . C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/settings-hub.css' ) ) . '">'; // phpcs:ignore
	echo '<section class="sh-head"><h2>Settings</h2><p>Everything you can set up, in one place. Tap a card to open it.</p></section>';
	foreach ( c1904_hub_groups() as $title => $items ) {
		echo '<section class="sh-group"><h3>' . esc_html( $title ) . '</h3><div class="sh-grid">';
		foreach ( $items as $i ) {
			echo '<a class="sh-card" href="' . esc_url( $i[2] ) . '"><i class="sh-ic">' . c1904_icon( $i[3] ) . '</i><span class="sh-tx"><b>' . esc_html( $i[0] ) . '</b><small>' . esc_html( $i[1] ) . '</small></span>' . ( $i[4] ? '<em class="sh-chip' . ( $i[4][1] ? ' is-on' : '' ) . '">' . esc_html( $i[4][0] ) . '</em>' : '' ) . '</a>'; // phpcs:ignore
		}
		echo '</div></section>';
	}
	if ( function_exists( 'c1904_takeout_form' ) ) {
		c1904_takeout_form();
	}
	return true;
}

<?php
/**
 * Feature access: the super admin decides which roles can open which feature.
 *
 * Screen: Settings > Who can open what (?tab=more&view=settings&sh=access), super admin only.
 * Until a feature is saved here it keeps its built-in rule, so nothing changes by itself.
 * Once saved, the ticked roles are exactly who can open it (the super admin always can).
 * This controls who can OPEN a feature. What each person can do inside it (approve, count, void) is still set by that feature.
 *
 * Add a feature: one line in fa_features(), then wrap its gate: return c1904_feat_can( 'key', <the old rule> );
 * Stored in site option c1904_feat_access: feature key => list of role slugs.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Roles that can reach the Expenses tab and so can be given a feature that lives there. */
function fa_roles() {
	return array(
		'c1904_admin'      => 'Admin',
		'c1904_manager'    => 'Manager',
		'c1904_ceo'        => 'CEO',
		'c1904_accountant' => 'Accountant',
		'c1904_cfo'        => 'CFO',
		'c1904_hr'         => 'HR',
	);
}

/** key => [ label, what it is, roles that have it today ]. */
function fa_features() {
	return array(
		'inventory'      => array( 'Inventory', 'Morning count, material consumed, stock value, Excel upload', array( 'c1904_accountant', 'c1904_ceo' ) ),
		'requisitions'   => array( 'Requisitions, Stock and Payroll advice', 'Raise and track requests, stock check, HR to accounts payroll advice', array( 'c1904_hr', 'c1904_accountant', 'c1904_ceo', 'c1904_manager', 'c1904_cfo' ) ),
		'chowdeck_sales' => array( 'Chowdeck sales', 'Orders, gross, 20% cut and net received', array( 'c1904_manager', 'c1904_ceo', 'c1904_accountant', 'c1904_cfo' ) ),
	);
}

function fa_saved() {
	$s = get_site_option( 'c1904_feat_access', array() );
	return is_array( $s ) ? $s : array();
}

/** Roles that may open a feature right now (saved list, else today's built-in list). */
function fa_allowed_roles( $key ) {
	$s = fa_saved();
	if ( isset( $s[ $key ] ) && is_array( $s[ $key ] ) ) {
		return array_values( array_intersect( array_keys( fa_roles() ), $s[ $key ] ) );
	}
	$f = fa_features();
	return $f[ $key ][2] ?? array();
}

/**
 * Gate for a feature. $builtin is the feature's old rule, used until the super admin saves that feature here.
 */
function c1904_feat_can( $key, $builtin = false ) {
	if ( ! is_user_logged_in() ) {
		return false;
	}
	if ( is_super_admin() ) {
		return true;
	}
	$s = fa_saved();
	if ( ! isset( $s[ $key ] ) || ! is_array( $s[ $key ] ) ) {
		return (bool) $builtin;
	}
	$u = wp_get_current_user();
	return (bool) array_intersect( (array) $u->roles, $s[ $key ] );
}

function fa_can_edit() {
	return is_user_logged_in() && is_super_admin() && function_exists( 'c1904_is_staff_site' ) && c1904_is_staff_site();
}

function fa_link() {
	return c1904_staff_link( 'more', array( 'view' => 'settings', 'sh' => 'access' ) );
}

add_action(
	'init',
	function () {
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || empty( $_POST['fa_save'] ) || ! fa_can_edit() ) { // phpcs:ignore
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_fa'] ?? '' ) ), 'fa_save' ) ) {
			c1904_redirect_with( fa_link(), 'That page expired. Try again.', true );
		}
		$old   = fa_saved();
		$new   = $old;
		$valid = array_keys( fa_roles() );
		$post  = isset( $_POST['fa'] ) && is_array( $_POST['fa'] ) ? wp_unslash( $_POST['fa'] ) : array(); // phpcs:ignore
		foreach ( array_keys( fa_features() ) as $key ) {
			$picked      = isset( $post[ $key ] ) && is_array( $post[ $key ] ) ? array_map( 'sanitize_key', $post[ $key ] ) : array();
			$new[ $key ] = array_values( array_intersect( $valid, $picked ) );
		}
		update_site_option( 'c1904_feat_access', $new );
		if ( function_exists( 'c1904_finance_audit' ) ) {
			c1904_finance_audit( 'ACCESS', 'Feature access changed', wp_json_encode( $new ) );
		}
		c1904_redirect_with( fa_link(), 'Saved. The change works straight away.' );
	},
	12
);

/** The screen. Called from the Settings hub. */
function fa_screen() {
	if ( ! fa_can_edit() ) {
		echo c1904_empty( 'receipt', 'Super admin only', 'Only the super admin can change who opens what.', '' ); // phpcs:ignore
		return;
	}
	echo '<link rel="stylesheet" href="' . esc_url( C1904_URL . 'assets/feature-access.css?v=' . C1904_VERSION . '.' . (int) @filemtime( C1904_DIR . 'assets/feature-access.css' ) ) . '">'; // phpcs:ignore
	$roles = fa_roles();
	$saved = fa_saved();
	echo '<a class="fa-back" href="' . esc_url( c1904_hub_url() ) . '">' . c1904_icon( 'back' ) . 'Settings</a>';
	echo '<section class="sh-head"><h2>Who can open what</h2><p>Tick the roles that may open each feature. The super admin always can. This is about opening a feature; what a person can do inside it (approve, count, void) stays as the feature sets it.</p></section>';
	echo '<form method="post" class="fa-form" data-busy><input type="hidden" name="fa_save" value="1"><input type="hidden" name="_fa" value="' . esc_attr( wp_create_nonce( 'fa_save' ) ) . '">';
	foreach ( fa_features() as $key => $f ) {
		$on = fa_allowed_roles( $key );
		echo '<section class="ui-card fa-card"><div class="fa-head"><b>' . esc_html( $f[0] ) . '</b><small>' . esc_html( $f[1] ) . '</small>' . ( isset( $saved[ $key ] ) ? '' : '<em>Original rule, not changed yet</em>' ) . '</div><div class="fa-roles">';
		foreach ( $roles as $slug => $label ) {
			echo '<label class="fa-chip"><input type="checkbox" name="fa[' . esc_attr( $key ) . '][]" value="' . esc_attr( $slug ) . '"' . checked( in_array( $slug, $on, true ), true, false ) . '><span>' . esc_html( $label ) . '</span></label>';
		}
		echo '</div></section>';
	}
	echo '<p class="ui-fine">Clerks are not listed: their app has no Expenses tab, which these features live in.</p>';
	echo '<button class="ui-btn ui-btn--block" type="submit">Save access</button></form>';
}

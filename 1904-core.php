<?php
/**
 * Plugin Name: 1904 Core
 * Description: 1904 Solutions car wash system: wash types, customer accounts, wallet, bookings, clerk tracker, reports and email alerts. Shared across the whole network.
 * Version: 0.21.1
 * Author: 1904 Solutions
 * Network: true
 * Requires PHP: 8.0
 * Text Domain: c1904
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'C1904_VERSION', '0.21.1' );
define( 'C1904_DB_VERSION', '11' );
define( 'C1904_DIR', plugin_dir_path( __FILE__ ) );
define( 'C1904_URL', plugin_dir_url( __FILE__ ) );

// Site roles inside the network. Defaults match the live install; override in wp-config if needed.
if ( ! defined( 'C1904_APP_DOMAIN' ) ) {
	define( 'C1904_APP_DOMAIN', 'app.1904solutions.com' );
}
if ( ! defined( 'C1904_STAFF_DOMAIN' ) ) {
	define( 'C1904_STAFF_DOMAIN', 'admin.1904solutions.com' );
}

require_once C1904_DIR . 'includes/helpers.php';
require_once C1904_DIR . 'includes/emails.php';
require_once C1904_DIR . 'includes/vehicles.php';
require_once C1904_DIR . 'includes/ui.php';
require_once C1904_DIR . 'includes/db.php';
require_once C1904_DIR . 'includes/wallet.php';
require_once C1904_DIR . 'includes/test-accounts.php';
require_once C1904_DIR . 'includes/washes.php';
require_once C1904_DIR . 'includes/washers.php';
require_once C1904_DIR . 'includes/paystack.php';
require_once C1904_DIR . 'includes/access.php';
require_once C1904_DIR . 'includes/rest.php';
require_once C1904_DIR . 'includes/settings.php';
require_once C1904_DIR . 'includes/customer.php';
require_once C1904_DIR . 'includes/staff.php';
require_once C1904_DIR . 'includes/shell.php';
require_once C1904_DIR . 'includes/app.php';
require_once C1904_DIR . 'includes/app-sides.php';
require_once C1904_DIR . 'includes/password.php';
require_once C1904_DIR . 'includes/insights.php';
require_once C1904_DIR . 'includes/expenses.php';
require_once C1904_DIR . 'includes/profile.php';
require_once C1904_DIR . 'includes/concerns.php';
require_once C1904_DIR . 'includes/daily.php';
require_once C1904_DIR . 'includes/cafe.php';
require_once C1904_DIR . 'includes/cafe-screens.php';
require_once C1904_DIR . 'includes/cafe-app.php';
require_once C1904_DIR . 'includes/cafe-online.php';
require_once C1904_DIR . 'includes/units.php';
require_once C1904_DIR . 'includes/overview.php';
require_once C1904_DIR . 'includes/finance.php';
require_once C1904_DIR . 'includes/payroll.php';
require_once C1904_DIR . 'includes/hr.php';
require_once C1904_DIR . 'includes/security.php';
require_once C1904_DIR . 'includes/login-gate.php';

register_activation_hook( __FILE__, 'c1904_install' );
add_action( 'plugins_loaded', 'c1904_maybe_upgrade' );

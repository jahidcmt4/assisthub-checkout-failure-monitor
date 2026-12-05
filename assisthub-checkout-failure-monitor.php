<?php
/**
 * Plugin Name:          Assisthub Checkout Failure Monitor
 * Description:          Track failed WooCommerce payments, checkout errors and failed order emails, see which update came before a problem, and get an email alert when failures spike.
 * Version:              1.0.0
 * Author:               wpassisthub
 * Author URI:           https://profiles.wordpress.org/wpassisthub/
 * Text Domain:          assisthub-checkout-failure-monitor
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      10.4
 * License:              GPL v2 or later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package CheckoutMonitor
 */

defined( 'ABSPATH' ) || exit;

define( 'CMFWC_VERSION', '1.0.0' );
define( 'CMFWC_FILE', __FILE__ );
define( 'CMFWC_PATH', plugin_dir_path( __FILE__ ) );
define( 'CMFWC_URL', plugin_dir_url( __FILE__ ) );

require_once CMFWC_PATH . 'includes/class-installer.php';
require_once CMFWC_PATH . 'includes/class-repository.php';
require_once CMFWC_PATH . 'includes/class-settings.php';
require_once CMFWC_PATH . 'includes/class-payment-tracker.php';
require_once CMFWC_PATH . 'includes/class-error-tracker.php';
require_once CMFWC_PATH . 'includes/class-email-tracker.php';
require_once CMFWC_PATH . 'includes/class-update-tracker.php';
require_once CMFWC_PATH . 'includes/class-alerts.php';
require_once CMFWC_PATH . 'includes/class-admin.php';

register_activation_hook( __FILE__, array( 'CMFWC\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CMFWC\Installer', 'deactivate' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', CMFWC_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', CMFWC_FILE, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		CMFWC\Installer::maybe_upgrade();

		// Update history is useful even if WooCommerce is briefly inactive.
		( new CMFWC\Update_Tracker() )->register();

		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		( new CMFWC\Payment_Tracker() )->register();
		( new CMFWC\Error_Tracker() )->register();
		( new CMFWC\Email_Tracker() )->register();
		( new CMFWC\Alerts() )->register();

		if ( is_admin() ) {
			( new CMFWC\Admin() )->register();
		}
	}
);

<?php
/**
 * Plugin Name:       Aiolos Checkout for WooCommerce
 * Plugin URI:        https://aiolosweb.com/aiolos-checkout-pro/
 * Description:       A fast, distraction-free checkout (three steps or one page), a slide-out side cart with a free shipping bar, and a redesigned thank-you page.
 * Version:           1.6.3
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            AiolosWeb
 * Author URI:        https://aiolosweb.com
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       aiolos-checkout-for-woocommerce
 * WC requires at least: 8.5
 * WC tested up to:   11.3
 *
 * @package AiolosCheckout
 */

defined( 'ABSPATH' ) || exit;

define( 'AIOLOS_CHECKOUT_VERSION', '1.6.3' );
define( 'AIOLOS_CHECKOUT_FILE', __FILE__ );
define( 'AIOLOS_CHECKOUT_PATH', plugin_dir_path( __FILE__ ) );
define( 'AIOLOS_CHECKOUT_URL', plugin_dir_url( __FILE__ ) );

require_once AIOLOS_CHECKOUT_PATH . 'src/Autoloader.php';
\AiolosCheckout\Autoloader::register( AIOLOS_CHECKOUT_PATH . 'src/' );

// HPOS: the plugin only uses the WooCommerce CRUD layer. The checkout replaces the classic
// (shortcode) checkout page; a page built with the Checkout block is left as it is.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AIOLOS_CHECKOUT_FILE, true );
		}
	}
);

// On init, not plugins_loaded: the settings carry translated texts, and WordPress 6.7+ expects
// translations no earlier than init. WooCommerce sets itself up on init priority 0.
add_action( 'init', array( \AiolosCheckout\Plugin::class, 'boot' ), 5 );
// Before WooCommerce loads the session (init, priority 0): see SessionGuard.
\AiolosCheckout\Compat\SessionGuard::init();
register_deactivation_hook( __FILE__, array( \AiolosCheckout\Notices\Notices::class, 'unschedule' ) );
// The checkout page gets its Checkout block back if Aiolos Checkout had switched it to the shortcode.
register_deactivation_hook( __FILE__, array( \AiolosCheckout\Checkout\PageMode::class, 'restore' ) );
// After activation the next admin screen is "Start here" (once).
register_activation_hook( __FILE__, array( \AiolosCheckout\Admin\Onboarding::class, 'activate' ) );

<?php
/**
 * Starts the plugin.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout;

use AiolosCheckout\Admin\Admin;
use AiolosCheckout\Admin\Conflicts;
use AiolosCheckout\Cart\CouponLink;
use AiolosCheckout\Cart\FreeShipping;
use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Checkout\Fields;
use AiolosCheckout\Checkout\PageMode;
use AiolosCheckout\Checkout\ThankYouAccount;
use AiolosCheckout\Checkout\Tracking;
use AiolosCheckout\Checkout\ThankYou;
use AiolosCheckout\Compat\Cache;
use AiolosCheckout\Compat\Currency;
use AiolosCheckout\Notices\Notices;
use AiolosCheckout\Rewards\Rewards;
use AiolosCheckout\SideCart\SideCart;

defined( 'ABSPATH' ) || exit;

/**
 * Wires the parts together once WooCommerce is loaded.
 *
 * The Pro add-on (aiolos-checkout-pro) hooks into `aiolos_loaded` and the filters documented in
 * each part; this plugin works fully on its own.
 */
final class Plugin {

	/**
	 * Whether the plugin started.
	 *
	 * @var bool
	 */
	private static $started = false;

	/**
	 * Starts the plugin when WooCommerce is active.
	 */
	public static function boot(): void {
		if ( self::$started ) {
			return;
		}
		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'WC' ) ) {
			add_action( 'admin_notices', array( self::class, 'woocommerce_missing_notice' ) );
			return;
		}
		self::$started = true;

		Migration::run();
		add_action( 'admin_notices', array( self::class, 'old_pro_notice' ) );

		Settings::init();
		Tools\Tools::init();
		Rewards::init();
		Cache::init();
		Currency::init();
		Compat\Shims::init();
		Notices::init();

		if ( is_admin() ) {
			Admin::init();
			PageMode::init();
			Conflicts::init();
		}
		// The field editor also applies to WooCommerce's own (shortcode) checkout.
		Fields::init();
		\AiolosCheckout\Checkout\CustomFields::init();
		Tracking::init();
		CouponLink::init();
		FreeShipping::init();
		\AiolosCheckout\SideCart\Options::init();
		ThankYouAccount::init();
		if ( Settings::enabled( 'checkout_enabled' ) ) {
			Checkout::init();
		}
		if ( Settings::enabled( 'side_cart_enabled' ) ) {
			SideCart::init();
		}
		if ( Settings::enabled( 'thankyou_enabled' ) ) {
			ThankYou::init();
		}

		/**
		 * Fires once the plugin is running (the Pro add-on starts here).
		 *
		 * @since 1.0.0
		 */
		do_action( 'aiolos_loaded' );
	}

	/**
	 * Whether the plugin is running.
	 */
	public static function started(): bool {
		return self::$started;
	}

	/**
	 * Notice when WooCommerce is not active.
	 */
	public static function woocommerce_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Aiolos Checkout needs WooCommerce to be installed and active.', 'aiolos-checkout-for-woocommerce' ) . '</p></div>';
	}

	/**
	 * Aiolos Checkout Pro before 1.5.0 listens to the names this plugin used up to 1.4: it does
	 * nothing until it is updated.
	 */
	public static function old_pro_notice(): void {
		if ( ! defined( 'ACWP_VERSION' ) || version_compare( (string) ACWP_VERSION, '1.5.0', '>=' ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p>' . esc_html__( 'Aiolos Checkout Pro needs updating to 1.5.0 or newer to work with this version of Aiolos Checkout. Update it in Plugins (or from your aiolosweb.com account).', 'aiolos-checkout-for-woocommerce' ) . '</p></div>';
	}

	/**
	 * Absolute URL of a file under assets/.
	 *
	 * @param string $path Path relative to assets/.
	 */
	public static function asset( string $path ): string {
		return AIOLOS_CHECKOUT_URL . 'assets/' . ltrim( $path, '/' );
	}

	/**
	 * Version string for an asset: the file's modification time while developing, else the plugin version.
	 *
	 * @param string $path Path relative to assets/.
	 */
	public static function asset_version( string $path ): string {
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) {
			$file = AIOLOS_CHECKOUT_PATH . 'assets/' . ltrim( $path, '/' );
			if ( is_readable( $file ) ) {
				return (string) filemtime( $file );
			}
		}
		return AIOLOS_CHECKOUT_VERSION;
	}
}

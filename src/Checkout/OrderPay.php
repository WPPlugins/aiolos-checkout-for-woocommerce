<?php
/**
 * The "Pay for order" page.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Checkout;

use AiolosCheckout\Compat\Cache;
use AiolosCheckout\Plugin;
use AiolosCheckout\Settings;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Gives WooCommerce's order-pay page (payment links, "Try again" after a failed bank payment, the
 * receipt pages of redirect gateways such as Eurobank, IRIS and Viva) the checkout's header,
 * design and footer. The form inside is WooCommerce's own (checkout/form-pay.php, printed by its
 * checkout shortcode), with every hook, so gateways work as on any order-pay page.
 */
final class OrderPay {

	/**
	 * Whether this request shows the styled order-pay page.
	 *
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'wp', array( self::class, 'prepare' ), 100 );
		add_action( 'template_redirect', array( self::class, 'take_over' ), 100 );
	}

	/**
	 * Whether this request is the styled order-pay page.
	 */
	public static function active(): bool {
		return self::$active;
	}

	/**
	 * Decides on `wp` whether the page is ours, and sets its assets up.
	 */
	public static function prepare(): void {
		if ( ! function_exists( 'is_checkout_pay_page' ) || ! is_checkout_pay_page() || ! Settings::enabled( 'order_pay_styled' ) || is_customize_preview() || Checkout::bypassed() ) {
			return;
		}
		if ( Settings::enabled( 'checkout_admins_only' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		/**
		 * Filters whether the order-pay page gets the checkout's design.
		 *
		 * @since 1.6.0
		 *
		 * @param bool $style Whether to style it.
		 */
		if ( ! apply_filters( 'aiolos_style_order_pay', true ) ) {
			return;
		}
		self::$active = true;
		Cache::checkout_page();
		nocache_headers();
		// Gateways enqueue their scripts when loaded, before wp_head.
		WC()->payment_gateways()->get_available_payment_gateways();
		add_filter( 'show_admin_bar', '__return_false' );
		add_action( 'wp_head', array( Checkout::class, 'ensure_title' ), 1 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
		if ( Settings::enabled( 'remove_theme_assets' ) ) {
			add_action( 'wp_enqueue_scripts', array( Checkout::class, 'dequeue_theme_assets' ), PHP_INT_MAX );
			add_action( 'wp_head', array( Checkout::class, 'dequeue_theme_assets' ), 1 );
			add_action( 'wp_print_styles', array( Checkout::class, 'dequeue_theme_assets' ), PHP_INT_MAX );
			add_action( 'wp_print_footer_scripts', array( Checkout::class, 'dequeue_theme_assets' ), 1 );
			add_action( 'wp_head', array( Checkout::class, 'isolate_page_hooks' ), -10000 );
			add_action( 'wp_footer', array( Checkout::class, 'isolate_page_hooks' ), -10000 );
		}
		add_action(
			'wp_head',
			static function () {
				Checkout::print_custom_scripts( 'scripts_head' );
			},
			99
		);
		add_action(
			'wp_footer',
			static function () {
				Checkout::print_custom_scripts( 'scripts_footer' );
			},
			99
		);
	}

	/**
	 * Styles: the checkout's stylesheet and colors.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( 'aiolos-checkout', Plugin::asset( 'css/checkout.css' ), array(), Plugin::asset_version( 'css/checkout.css' ) );
		wp_add_inline_style( 'aiolos-checkout', wp_strip_all_tags( Checkout::css_variables() ) );
		// WooCommerce's checkout script handles the payment methods of this form too.
		wp_enqueue_script( 'wc-checkout' );
	}

	/**
	 * Prints the page.
	 */
	public static function take_over(): void {
		if ( ! self::$active ) {
			return;
		}
		if ( Settings::enabled( 'remove_theme_assets' ) ) {
			Checkout::isolate_page_hooks();
		}
		Template::render( 'checkout/order-pay' );
		exit;
	}
}

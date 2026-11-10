<?php
/**
 * Cart-page logic for shops whose customers skip the cart page.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Compat;

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Free-gift, loyalty and auto-coupon plugins do their work when the cart page is shown (on
 * `woocommerce_before_cart`) or when it is updated (`woocommerce_cart_updated`). With the side cart,
 * or with the cart page skipped, that page never loads, so the gift is never added.
 *
 * When the cart changes, a flag is kept in the session; the next time the cart is shown by us (the
 * side cart's or the mini cart's content, our checkout page, an update of our checkout) those
 * hooks fire once: `woocommerce_before_cart` with its output discarded and WooCommerce's notices
 * left as they were, then the totals are calculated again.
 */
final class CartHooks {

	private const FLAG = 'aiolos_cart_page_hooks_due';

	/**
	 * While the hooks run (cart changes they make do not set the flag again).
	 *
	 * @var bool
	 */
	private static $running = false;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'woocommerce_add_to_cart', array( self::class, 'flag' ) );
		add_action( 'woocommerce_cart_item_removed', array( self::class, 'flag' ) );
		add_action( 'woocommerce_cart_item_restored', array( self::class, 'flag' ) );
		add_action( 'woocommerce_after_cart_item_quantity_update', array( self::class, 'flag' ) );
		// The real cart page runs them itself.
		add_action( 'woocommerce_before_cart', array( self::class, 'unflag' ), 0 );

		add_action( 'woocommerce_before_mini_cart', array( self::class, 'maybe_run' ), 1 );
		add_action( 'template_redirect', array( self::class, 'on_checkout_page' ), 98 );
		add_action( 'woocommerce_checkout_update_order_review', array( self::class, 'on_checkout_update' ), 2 );
	}

	/**
	 * Whether this shop needs it.
	 */
	private static function wanted(): bool {
		$default = Settings::enabled( 'side_cart_enabled' ) || Settings::enabled( 'skip_cart_page' );

		/**
		 * Filters whether the cart page's hooks (woocommerce_before_cart, woocommerce_cart_updated)
		 * fire after cart changes made outside the cart page, for free-gift and loyalty plugins.
		 *
		 * @since 1.6.0
		 *
		 * @param bool $run Whether to run them.
		 */
		return (bool) apply_filters( 'aiolos_run_cart_page_hooks', $default );
	}

	/**
	 * The cart changed.
	 */
	public static function flag(): void {
		if ( self::$running || ! function_exists( 'WC' ) || ! WC()->session ) {
			return;
		}
		WC()->session->set( self::FLAG, 1 );
	}

	/**
	 * The cart page is shown.
	 */
	public static function unflag(): void {
		if ( ! self::$running && function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::FLAG, null );
		}
	}

	/**
	 * Our checkout page is about to render.
	 */
	public static function on_checkout_page(): void {
		if ( Checkout::active() ) {
			// The checkout calculates the totals itself right after (Checkout::maybe_take_over()).
			self::maybe_run( false );
		}
	}

	/**
	 * Our checkout is updated (quantities changed in the summary).
	 */
	public static function on_checkout_update(): void {
		if ( Checkout::from_our_form() ) {
			// WooCommerce sets the posted address and shipping choice, then calculates, after this
			// hook: calculating here would use the old ones.
			self::maybe_run( false );
		}
	}

	/**
	 * Fires the cart page's hooks once if the cart changed since.
	 *
	 * @param mixed $recalculate Whether to calculate the totals afterwards (the mini cart's hook
	 *                           passes nothing: yes).
	 */
	public static function maybe_run( $recalculate = true ): void {
		if ( self::$running || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart || ! WC()->session->get( self::FLAG ) || ! self::wanted() ) {
			return;
		}
		WC()->session->set( self::FLAG, null );
		if ( WC()->cart->is_empty() ) {
			return;
		}
		self::$running = true;
		$notices       = function_exists( 'wc_get_notices' ) ? wc_get_notices() : array();
		$printer       = has_action( 'woocommerce_before_cart', 'woocommerce_output_all_notices' );
		if ( false !== $printer ) {
			remove_action( 'woocommerce_before_cart', 'woocommerce_output_all_notices', $printer );
		}
		// phpcs:disable WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's own hooks.
		do_action( 'woocommerce_cart_updated' );
		ob_start();
		try {
			do_action( 'woocommerce_before_cart' );
		} finally {
			ob_end_clean();
		}
		// phpcs:enable
		if ( false !== $printer ) {
			add_action( 'woocommerce_before_cart', 'woocommerce_output_all_notices', $printer );
		}
		// A plugin that printed (and so cleared) the notices: they come back for the page.
		if ( $notices && function_exists( 'wc_set_notices' ) && ! wc_get_notices() ) {
			wc_set_notices( $notices );
		}
		if ( false !== $recalculate ) {
			WC()->cart->calculate_totals();
		}
		self::$running = false;
	}
}

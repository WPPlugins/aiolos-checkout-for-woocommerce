<?php
/**
 * WooCommerce Subscriptions.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Compat\Plugins;

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Compat\Shims;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce Subscriptions.
 *
 * - Recurring totals ("Recurring totals", each renewal's amount and shipping) print in our summary
 *   through `woocommerce_review_order_after_order_total`, as on WooCommerce's checkout; put back if
 *   something took them off, and styled like our totals.
 * - A guest buying a subscription must create an account: required on our checkout as well.
 * - Recurring shipping choices print in the summary, outside the form: compat.js sends them with
 *   the order (generic, for any plugin that prints shipping choices there).
 */
final class Subscriptions extends Shim {

	/**
	 * Whether WooCommerce Subscriptions is active.
	 */
	public static function available(): bool {
		return class_exists( '\WC_Subscriptions_Cart' );
	}

	/**
	 * Name in the admin.
	 */
	public static function label(): string {
		return 'WooCommerce Subscriptions';
	}

	/**
	 * What is done.
	 */
	public static function note(): string {
		return __( 'Supported: recurring totals in the order summary, account required for subscriptions.', 'aiolos-checkout-for-woocommerce' );
	}

	/**
	 * Hooks.
	 */
	public function run(): void {
		add_action( 'woocommerce_review_order_before_order_total', array( self::class, 'keep_recurring_totals' ), 1 );
		add_filter( 'woocommerce_checkout_registration_required', array( self::class, 'registration_required' ), 20 );
	}

	/**
	 * Whether the cart has a subscription.
	 */
	private static function cart_has_subscription(): bool {
		return function_exists( 'WC' ) && WC()->cart && method_exists( '\WC_Subscriptions_Cart', 'cart_contains_subscription' ) && \WC_Subscriptions_Cart::cart_contains_subscription();
	}

	/**
	 * Just before our totals end: recurring totals are hooked after the order total.
	 */
	public static function keep_recurring_totals(): void {
		if ( ! Checkout::active() || ! method_exists( '\WC_Subscriptions_Cart', 'display_recurring_totals' ) ) {
			return;
		}
		if ( ! Shims::find_callback( 'woocommerce_review_order_after_order_total', 'WC_Subscriptions_Cart', 'display_recurring_totals' ) ) {
			add_action( 'woocommerce_review_order_after_order_total', array( '\WC_Subscriptions_Cart', 'display_recurring_totals' ) );
		}
	}

	/**
	 * Guests buying a subscription create an account.
	 *
	 * @param mixed $required Whether registration is required.
	 * @return mixed
	 */
	public static function registration_required( $required ) {
		if ( $required || is_user_logged_in() || ! Checkout::active() ) {
			return $required;
		}
		return self::cart_has_subscription() ? true : $required;
	}

	/**
	 * Recurring rows like our totals: a small heading row, muted amounts.
	 */
	public function checkout_css(): string {
		return ':root .acw-totals tr.recurring-totals th{padding-top:14px;font-weight:600;text-align:left}'
			. ':root .acw-totals tr.recurring-total th,:root .acw-totals tr.recurring-total td{font-size:.9em;color:var(--acw-muted,#6b7280)}'
			. ':root .acw-totals tr.recurring-total td{text-align:right}'
			. ':root .acw-totals tr.recurring-total .first-payment-date{display:block;font-size:.85em}'
			. ':root .acw-totals tr.recurring-total ul#shipping_method{list-style:none;margin:0;padding:0}';
	}
}

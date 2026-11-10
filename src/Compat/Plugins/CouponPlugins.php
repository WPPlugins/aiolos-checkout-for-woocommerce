<?php
/**
 * Coupon plugins: Smart Coupons and Advanced Coupons.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Compat\Plugins;

use AiolosCheckout\Checkout\Checkout;

defined( 'ABSPATH' ) || exit;

/**
 * Smart Coupons and Advanced Coupons list the customer's coupons and store credit on the checkout;
 * a click applies one by filling WooCommerce's coupon form (`form.checkout_coupon`, `#coupon_code`)
 * and submitting it. Our checkout has its own coupon field in the summary instead, so a hidden
 * WooCommerce-shaped form stands in: compat.js sends what is submitted through it to our field
 * (or straight to WooCommerce when the field is turned off), so the message shows where ours do.
 */
final class CouponPlugins extends Shim {

	/**
	 * Whether Smart Coupons is active.
	 */
	private static function smart_coupons(): bool {
		return class_exists( '\WC_Smart_Coupons' );
	}

	/**
	 * Whether Advanced Coupons is active.
	 */
	private static function advanced_coupons(): bool {
		return class_exists( '\ACFWF' ) || function_exists( 'ACFWF' );
	}

	/**
	 * Whether either is active.
	 */
	public static function available(): bool {
		return self::smart_coupons() || self::advanced_coupons();
	}

	/**
	 * Name in the admin.
	 */
	public static function label(): string {
		$names = array();
		if ( self::smart_coupons() ) {
			$names[] = 'Smart Coupons';
		}
		if ( self::advanced_coupons() ) {
			$names[] = 'Advanced Coupons';
		}
		return $names ? implode( ', ', $names ) : __( 'Coupons', 'aiolos-checkout-for-woocommerce' );
	}

	/**
	 * What is done.
	 */
	public static function note(): string {
		return __( 'Supported: coupons and store credit chosen from their list apply through the checkout\'s discount field.', 'aiolos-checkout-for-woocommerce' );
	}

	/**
	 * Hooks.
	 */
	public function run(): void {
		add_action( 'woocommerce_before_checkout_form', array( self::class, 'proxy_form' ), 99 );
	}

	/**
	 * The stand-in coupon form (outside the checkout form: forms cannot be nested).
	 */
	public static function proxy_form(): void {
		static $printed = false;
		if ( $printed || ! Checkout::active() || ! wc_coupons_enabled() ) {
			return;
		}
		$printed = true;
		echo '<form class="checkout_coupon woocommerce-form-coupon acw-coupon-proxy" method="post" hidden aria-hidden="true">';
		echo '<input type="text" name="coupon_code" id="coupon_code" class="input-text" value="" tabindex="-1" autocomplete="off">';
		echo '<button type="submit" name="apply_coupon" value="apply" tabindex="-1">' . esc_html__( 'Apply', 'aiolos-checkout-for-woocommerce' ) . '</button>';
		echo '</form>';
	}

	/**
	 * Script parameters.
	 *
	 * @return array
	 */
	public function script_params(): array {
		return array( 'couponProxy' => true );
	}

	/**
	 * Stays hidden even when a plugin calls jQuery's show() on WooCommerce's coupon form.
	 */
	public function checkout_css(): string {
		return ':root form.acw-coupon-proxy{display:none!important}';
	}
}

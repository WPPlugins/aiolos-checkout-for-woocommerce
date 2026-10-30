<?php
/**
 * Paid shipping out of the way once shipping is free.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Cart;

use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * When a free shipping rate is offered, the paid ones are left out; every rate that costs
 * nothing stays (free shipping, free local pickup, free pickup points).
 */
final class FreeShipping {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		if ( Settings::enabled( 'hide_paid_shipping' ) ) {
			add_filter( 'woocommerce_package_rates', array( self::class, 'rates' ), 100 );
		}
	}

	/**
	 * Keeps the free rates when free shipping is one of them.
	 *
	 * @param array $rates Rates.
	 * @return array
	 */
	public static function rates( $rates ) {
		if ( ! is_array( $rates ) ) {
			return $rates;
		}
		$free              = array_filter(
			$rates,
			static function ( $rate ) {
				return $rate instanceof \WC_Shipping_Rate && 0.0 === (float) $rate->get_cost();
			}
		);
		$has_free_shipping = (bool) array_filter(
			$free,
			static function ( $rate ) {
				return 'free_shipping' === $rate->get_method_id();
			}
		);
		return $has_free_shipping ? $free : $rates;
	}
}

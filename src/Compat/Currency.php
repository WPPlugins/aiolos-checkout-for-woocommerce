<?php
/**
 * Multi-currency and pricing-zone plugins.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Amounts the shop owner types in the settings (reward thresholds, "5 off", the free shipping
 * threshold) are in the shop's base currency. Carts are in the customer's currency, so those
 * amounts are converted before they are compared or shown.
 *
 * Supported: Price Based on Country (free and Pro), WPML / WooCommerce Multilingual, Aelia
 * Currency Switcher, CURCY (WooCommerce Multi Currency), WOOCS / FOX Currency Switcher; any other
 * plugin through the `aiolos_convert_amount` filter.
 *
 * Never twice: when a currency plugin already converts coupon amounts or the free shipping
 * method's minimum by itself, those values are handed over unconverted (see the *_converted_by_others()
 * checks).
 */
final class Currency {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		// WooCommerce Multilingual switches currency only in AJAX actions it knows.
		add_filter( 'wcml_multi_currency_ajax_actions', array( self::class, 'wcml_ajax_actions' ) );
	}

	/**
	 * Our AJAX actions, for WooCommerce Multilingual.
	 *
	 * @param mixed $actions Actions.
	 * @return array
	 */
	public static function wcml_ajax_actions( $actions ): array {
		return array_merge( (array) $actions, array( 'aiolos_sc_get', 'aiolos_sc_update', 'aiolos_sc_restore', 'aiolos_sc_add' ) );
	}

	/**
	 * Converted amounts for the request.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * The shop's base currency.
	 */
	public static function base(): string {
		return (string) get_option( 'woocommerce_currency' );
	}

	/**
	 * The currency the customer sees.
	 */
	public static function current(): string {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : self::base();
	}

	/**
	 * Converts an amount from the base currency to the customer's currency (or pricing zone).
	 *
	 * @param float $amount Amount in the base currency.
	 */
	public static function convert( float $amount ): float {
		if ( $amount <= 0 ) {
			return $amount;
		}
		$key = self::current() . '|' . $amount;
		if ( isset( self::$cache[ $key ] ) ) {
			return self::$cache[ $key ];
		}
		$converted = self::convert_with_plugins( $amount );

		/**
		 * Filters an amount converted from the shop's base currency to the customer's currency.
		 *
		 * @since 1.0.0
		 *
		 * @param float  $converted Converted amount.
		 * @param float  $amount    Amount in the base currency.
		 * @param string $currency  Customer's currency.
		 */
		self::$cache[ $key ] = (float) apply_filters( 'aiolos_convert_amount', $converted, $amount, self::current() );
		return self::$cache[ $key ];
	}

	/**
	 * Conversion by the active multi-currency plugin.
	 *
	 * @param float $amount Amount in the base currency.
	 */
	private static function convert_with_plugins( float $amount ): float {
		// Price Based on Country (zones may keep the base currency with their own exchange rate).
		if ( function_exists( 'wcpbc_the_zone' ) ) {
			$zone = wcpbc_the_zone();
			if ( $zone && is_object( $zone ) ) {
				if ( method_exists( $zone, 'get_exchange_rate_price' ) ) {
					return (float) $zone->get_exchange_rate_price( $amount );
				}
				if ( method_exists( $zone, 'get_exchange_rate' ) ) {
					return $amount * (float) $zone->get_exchange_rate();
				}
			}
			return $amount;
		}

		$base    = self::base();
		$current = self::current();
		if ( $base === $current ) {
			return $amount;
		}

		// WPML / WooCommerce Multilingual.
		if ( has_filter( 'wcml_raw_price_amount' ) ) {
			return (float) apply_filters( 'wcml_raw_price_amount', $amount, $current ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		}
		// Aelia Currency Switcher.
		if ( has_filter( 'wc_aelia_cs_convert' ) ) {
			return (float) apply_filters( 'wc_aelia_cs_convert', $amount, $base, $current ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		}
		// CURCY – WooCommerce Multi Currency.
		if ( function_exists( 'wmc_get_price' ) ) {
			return (float) wmc_get_price( $amount );
		}
		// WOOCS / FOX Currency Switcher.
		if ( isset( $GLOBALS['WOOCS'] ) && is_object( $GLOBALS['WOOCS'] ) && method_exists( $GLOBALS['WOOCS'], 'woocs_exchange_value' ) ) {
			return (float) $GLOBALS['WOOCS']->woocs_exchange_value( $amount );
		}
		return $amount;
	}

	/**
	 * Whether a currency plugin converts fixed coupon amounts by itself (then the reward coupon is
	 * given its amount in the base currency, or it would be converted twice).
	 */
	public static function coupon_amounts_converted_by_others(): bool {
		$key = 'coupon|' . self::current();
		if ( ! isset( self::$cache[ $key ] ) ) {
			$probe = new \WC_Coupon();
			$probe->set_discount_type( 'fixed_cart' );
			$probe->set_amount( 100 );
			self::$cache[ $key ] = abs( (float) $probe->get_amount() - 100 ) > 0.0001;
		}
		return self::$cache[ $key ];
	}

	/**
	 * The amount a fixed reward coupon should carry.
	 *
	 * @param float $amount Amount in the base currency.
	 */
	public static function coupon_amount( float $amount ): float {
		return self::coupon_amounts_converted_by_others() ? $amount : self::convert( $amount );
	}

	/**
	 * The minimum amount of a free shipping method, in the customer's currency.
	 *
	 * @param \WC_Shipping_Method $method Free shipping method instance.
	 */
	public static function free_shipping_minimum( $method ): float {
		$raw  = (float) wc_format_decimal( (string) ( $method->instance_settings['min_amount'] ?? $method->get_option( 'min_amount' ) ) );
		$read = (float) wc_format_decimal( (string) $method->get_option( 'min_amount' ) );
		// A currency plugin that filters the option already converted it.
		return abs( $read - $raw ) > 0.0001 ? $read : self::convert( $raw );
	}
}

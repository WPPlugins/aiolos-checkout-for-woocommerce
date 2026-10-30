<?php
/**
 * Spend-to-unlock progress (free shipping, and in Pro discount tiers).
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Rewards;

use AiolosCheckout\Compat\Currency;
use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Works out how far the cart is from each reward.
 *
 * This plugin shows a single free shipping tier, read from the customer's shipping zone or set by
 * hand: the shipping methods decide what is actually free. The Pro add-on replaces the tiers
 * through `aiolos_reward_tiers` and applies the rewards it unlocks.
 *
 * A tier: id, threshold (float, in the shop's currency), type (free_shipping, fixed, percent),
 * amount (fixed/percent), label (optional).
 */
final class Rewards {

	/**
	 * Progress cached for the request, keyed by cart hash.
	 *
	 * @var array
	 */
	private static $cache = array();

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'woocommerce_after_calculate_totals', array( self::class, 'forget' ) );
	}

	/**
	 * Forgets cached progress after totals change.
	 */
	public static function forget(): void {
		self::$cache = array();
	}

	/**
	 * The configured tiers, ascending by threshold.
	 *
	 * @return array
	 */
	public static function tiers(): array {
		$tiers = array();
		if ( Settings::enabled( 'free_shipping_bar' ) ) {
			$manual    = Settings::get( 'free_shipping_threshold' );
			$is_manual = '' !== $manual && null !== $manual;
			$method    = $is_manual ? null : self::zone_free_shipping();
			$threshold = $is_manual ? (float) $manual : (float) ( $method['min'] ?? 0 );
			if ( $threshold > 0 ) {
				$tiers[] = array(
					'id'               => 'free_shipping',
					'threshold'        => $threshold,
					'type'             => 'free_shipping',
					'amount'           => 0,
					// The zone's minimum is read already in the customer's currency.
					'converted'        => ! $is_manual,
					// The method's own rules, so the bar agrees with the rates at checkout.
					'ignore_discounts' => (bool) ( $method['ignore_discounts'] ?? false ),
					'requires'         => (string) ( $method['requires'] ?? 'min_amount' ),
				);
			}
		}

		/**
		 * Filters the reward tiers.
		 *
		 * @since 1.0.0
		 *
		 * @param array $tiers Tiers (id, threshold, type, amount, label).
		 */
		$tiers = (array) apply_filters( 'aiolos_reward_tiers', $tiers );
		$tiers = array_values(
			array_filter(
				$tiers,
				static function ( $tier ) {
					return is_array( $tier ) && isset( $tier['threshold'], $tier['type'] ) && (float) $tier['threshold'] > 0;
				}
			)
		);
		// Amounts are set in the shop's base currency; the cart is in the customer's.
		foreach ( $tiers as $i => $tier ) {
			$tiers[ $i ]['base_amount'] = (float) ( $tier['base_amount'] ?? ( $tier['amount'] ?? 0 ) );
			if ( empty( $tier['converted'] ) ) {
				$tiers[ $i ]['threshold'] = Currency::convert( (float) $tier['threshold'] );
				if ( 'fixed' === $tier['type'] ) {
					$tiers[ $i ]['amount'] = Currency::convert( (float) ( $tier['amount'] ?? 0 ) );
				}
				$tiers[ $i ]['converted'] = true;
			}
		}
		usort(
			$tiers,
			static function ( $a, $b ) {
				return (float) $a['threshold'] <=> (float) $b['threshold'];
			}
		);
		return $tiers;
	}

	/**
	 * The minimum amount of the "Free shipping" method in the zone of the cart's first package.
	 */
	public static function zone_free_shipping_threshold(): float {
		$method = self::zone_free_shipping();
		return (float) ( $method['min'] ?? 0 );
	}

	/**
	 * The "Free shipping" method of the customer's zone that has the lowest minimum amount:
	 * [ min (customer's currency), ignore_discounts, requires ], or null.
	 */
	public static function zone_free_shipping(): ?array {
		static $busy = false;
		if ( $busy || ! function_exists( 'WC' ) || ! WC()->cart || ! class_exists( '\WC_Shipping_Zones' ) ) {
			return null;
		}
		$busy = true;
		// The destination alone decides the zone. Built here rather than with
		// WC_Cart::get_shipping_packages(), whose filters may ask for the rewards again.
		$customer = WC()->customer;
		$country  = $customer ? (string) $customer->get_shipping_country() : '';
		$package  = array(
			'destination' => array(
				'country'  => '' !== $country ? $country : WC()->countries->get_base_country(),
				'state'    => $customer ? (string) $customer->get_shipping_state() : '',
				'postcode' => $customer ? (string) $customer->get_shipping_postcode() : '',
			),
		);
		$zone     = \WC_Shipping_Zones::get_zone_matching_package( $package );
		$busy     = false;
		$found    = null;
		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( 'free_shipping' !== $method->id ) {
				continue;
			}
			// As WC_Shipping_Free_Shipping::is_available(): "coupon" alone has no amount to reach.
			$requires = (string) $method->get_option( 'requires' );
			$amount   = Currency::free_shipping_minimum( $method );
			if ( $amount > 0 && in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) && ( null === $found || $amount < $found['min'] ) ) {
				$found = array(
					'min'              => $amount,
					'ignore_discounts' => 'yes' === $method->get_option( 'ignore_discounts' ),
					'requires'         => $requires,
				);
			}
		}
		return $found;
	}

	/**
	 * Whether a coupon in the cart grants free shipping.
	 */
	public static function has_free_shipping_coupon(): bool {
		foreach ( WC()->cart ? WC()->cart->get_coupons() : array() as $coupon ) {
			if ( $coupon->get_free_shipping() ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The amount that counts towards the rewards: what WooCommerce's free shipping compares
	 * (displayed subtotal after coupons), not counting the reward discount itself.
	 *
	 * @param bool $ignore_discounts Compare before coupons (the free shipping method's own setting).
	 */
	public static function qualifying_subtotal( bool $ignore_discounts = false ): float {
		$cart = WC()->cart;
		if ( ! $cart ) {
			return 0.0;
		}
		// The same amount WC_Shipping_Free_Shipping::is_available() compares.
		$total = (float) $cart->get_displayed_subtotal();
		if ( ! $ignore_discounts ) {
			if ( $cart->display_prices_including_tax() ) {
				$total -= (float) $cart->get_discount_total() + (float) $cart->get_discount_tax();
			} else {
				$total -= (float) $cart->get_discount_total();
			}
		}

		/**
		 * Filters the amount that counts towards the rewards.
		 *
		 * @since 1.0.0
		 *
		 * @param float    $total Amount.
		 * @param \WC_Cart $cart  Cart.
		 */
		return max( 0.0, (float) apply_filters( 'aiolos_rewards_subtotal', round( $total, wc_get_price_decimals() ), $cart ) );
	}

	/**
	 * Progress of the current cart.
	 *
	 * @return array|null Null when there are no tiers. Keys: tiers (each with unlocked, and the
	 *                    title and inline labels), subtotal, remaining, next (tier or null),
	 *                    percent, max.
	 */
	public static function progress(): ?array {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return null;
		}
		$key = WC()->cart->get_cart_hash() . '|' . Currency::current();
		if ( array_key_exists( $key, self::$cache ) ) {
			return self::$cache[ $key ];
		}
		$tiers = self::tiers();
		if ( ! $tiers ) {
			self::$cache[ $key ] = null;
			return null;
		}
		// A zone's free shipping that counts before discounts is compared before discounts too.
		$ignore = false;
		foreach ( $tiers as $tier ) {
			$ignore = $ignore || ! empty( $tier['ignore_discounts'] );
		}
		$subtotal = self::qualifying_subtotal( $ignore );
		$coupon   = self::has_free_shipping_coupon();
		$next     = null;
		foreach ( $tiers as $i => $tier ) {
			$met = $subtotal >= (float) $tier['threshold'];
			switch ( $tier['requires'] ?? 'min_amount' ) {
				case 'both':
					$unlocked = $met && $coupon;
					break;
				case 'either':
					$unlocked = $met || $coupon;
					break;
				default:
					$unlocked = $met;
			}
			$tiers[ $i ]['unlocked'] = $unlocked;
			$tiers[ $i ]['title']    = self::reward_label( $tier );
			$tiers[ $i ]['inline']   = self::reward_label( $tier, true );
			if ( null === $next && ! $tiers[ $i ]['unlocked'] ) {
				$next = $tiers[ $i ];
			}
		}
		$max      = (float) end( $tiers )['threshold'];
		$progress = array(
			'tiers'     => $tiers,
			'subtotal'  => $subtotal,
			'next'      => $next,
			'remaining' => $next ? max( 0.0, (float) $next['threshold'] - $subtotal ) : 0.0,
			'percent'   => $max > 0 ? min( 100.0, round( $subtotal / $max * 100, 1 ) ) : 100.0,
			'max'       => $max,
		);

		/**
		 * Filters the reward progress of the cart.
		 *
		 * @since 1.0.0
		 *
		 * @param array $progress Progress.
		 */
		self::$cache[ $key ] = (array) apply_filters( 'aiolos_reward_progress', $progress );
		return self::$cache[ $key ];
	}

	/**
	 * What a tier gives, as words ("free shipping", "5,00€ off", "10% off").
	 *
	 * @param array $tier   Tier.
	 * @param bool  $inline For use inside a sentence ("You're 5€ away from free shipping").
	 */
	public static function reward_label( array $tier, bool $inline = false ): string {
		if ( ! empty( $tier['label'] ) ) {
			return (string) $tier['label'];
		}

		/**
		 * Filters the words for a reward (for tier types added by the Pro add-on, such as a gift).
		 *
		 * @since 1.1.0
		 *
		 * @param string|null $label  Words, or null for the default.
		 * @param array       $tier   Tier.
		 * @param bool        $inline For use inside a sentence.
		 */
		$label = apply_filters( 'aiolos_reward_label', null, $tier, $inline );
		if ( is_string( $label ) && '' !== $label ) {
			return $label;
		}
		if ( $inline && 'free_shipping' === $tier['type'] ) {
			return __( 'free shipping', 'aiolos-checkout-for-woocommerce' );
		}
		switch ( $tier['type'] ) {
			case 'fixed':
				/* translators: %s: amount, e.g. 5,00€ */
				return sprintf( __( '%s off', 'aiolos-checkout-for-woocommerce' ), self::short_price( (float) $tier['amount'] ) );
			case 'percent':
				/* translators: %s: percentage, e.g. 10 */
				return sprintf( __( '%s%% off', 'aiolos-checkout-for-woocommerce' ), wc_format_localized_decimal( (string) (float) $tier['amount'] ) );
			default:
				return __( 'Free shipping', 'aiolos-checkout-for-woocommerce' );
		}
	}

	/**
	 * A price as plain text, without decimals when it is a whole amount: 5€, 7.50€.
	 *
	 * @param float $amount Amount.
	 */
	public static function short_price( float $amount ): string {
		$decimals = abs( $amount - round( $amount ) ) < 0.005 ? 0 : wc_get_price_decimals();
		return html_entity_decode( wp_strip_all_tags( wc_price( $amount, array( 'decimals' => $decimals ) ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Whether a free shipping tier is unlocked.
	 */
	public static function free_shipping_unlocked(): bool {
		$progress = self::progress();
		if ( ! $progress ) {
			return false;
		}
		foreach ( $progress['tiers'] as $tier ) {
			if ( 'free_shipping' === $tier['type'] && $tier['unlocked'] ) {
				return true;
			}
		}
		return false;
	}
}

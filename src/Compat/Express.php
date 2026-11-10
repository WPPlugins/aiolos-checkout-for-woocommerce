<?php
/**
 * Express payments (Apple Pay, Google Pay, Link, PayPal buttons).
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Compat;

use AiolosCheckout\Checkout\Checkout;

defined( 'ABSPATH' ) || exit;

/**
 * Wallet buttons place the order with what the wallet gives, without our form, by AJAX or REST
 * requests of their own. Recognised generically (keys and endpoint names the gateways use), so
 * fields the wallet cannot fill (the shipping phone WooCommerce may require) do not make every
 * Apple Pay order fail.
 *
 * On the checkout page, wallet buttons some gateways print above the form (on
 * `woocommerce_before_checkout_form`: Square, WebToffee, Angelleye) are collected into our express
 * area by compat.js, between the markers printed here.
 */
final class Express {

	/**
	 * POST keys gateways send with an express payment.
	 */
	private const KEYS = array(
		'express_payment_type',
		'express_checkout_type',
		'payment_request_type',
		'wc-stripe-payment-request',
		'wcpay-payment-request',
		'wc_stripe_express_checkout',
		'wc-square-digital-wallet-type',
	);

	/**
	 * Endpoint names (wc-ajax, admin-ajax action, REST route) of express payments.
	 */
	private const ENDPOINTS = '/payment[_-]?request|express[_-]?checkout|digital[_-]?wallet|apple[_-]?pay|google[_-]?pay|gpay|(?:wc_stripe|wcpay|ppc)[_-]create[_-]order|ppc-approve-order|wc-stripe\/v1\/checkout/i';

	/**
	 * Result for this request.
	 *
	 * @var bool|null
	 */
	private static $express = null;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'relax_fields' ), PHP_INT_MAX );
		add_action( 'woocommerce_before_checkout_form', array( self::class, 'marker_start' ), -9999 );
		add_action( 'woocommerce_before_checkout_form', array( self::class, 'marker_end' ), PHP_INT_MAX );
	}

	/**
	 * Whether this request places an order through an express payment button.
	 */
	public static function is_express_request(): bool {
		if ( null !== self::$express ) {
			return self::$express;
		}
		$express = false;
		// phpcs:disable WordPress.Security.NonceVerification -- flags only; the gateway and WooCommerce verify the request.
		foreach ( self::KEYS as $key ) {
			if ( isset( $_POST[ $key ] ) && is_scalar( $_POST[ $key ] ) && '' !== (string) wp_unslash( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared to empty only.
				$express = true;
			}
		}
		if ( ! $express ) {
			$names = array();
			foreach ( array( 'wc-ajax', 'action' ) as $key ) {
				if ( isset( $_REQUEST[ $key ] ) && is_string( $_REQUEST[ $key ] ) ) {
					$names[] = sanitize_key( wp_unslash( $_REQUEST[ $key ] ) );
				}
			}
			// phpcs:enable
			$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			if ( false !== strpos( $uri, 'wp-json' ) ) {
				$names[] = (string) wp_parse_url( $uri, PHP_URL_PATH );
			}
			foreach ( $names as $name ) {
				if ( '' !== $name && preg_match( self::ENDPOINTS, $name ) ) {
					$express = true;
				}
			}
		}

		/**
		 * Filters whether this request places an order through an express payment button.
		 *
		 * @since 1.6.0
		 *
		 * @param bool $express Express payment.
		 */
		self::$express = (bool) apply_filters( 'aiolos_express_request', $express );
		return self::$express;
	}

	/**
	 * Wallets do not send a shipping phone: not required for their orders.
	 *
	 * @param mixed $fields Checkout fields.
	 * @return mixed
	 */
	public static function relax_fields( $fields ) {
		if ( ! is_array( $fields ) || ! isset( $fields['shipping']['shipping_phone'] ) || ! is_array( $fields['shipping']['shipping_phone'] ) || ! self::is_express_request() ) {
			return $fields;
		}
		$fields['shipping']['shipping_phone']['required'] = false;
		return $fields;
	}

	/**
	 * Start of what is printed above the checkout form (compat.js takes wallet buttons from here).
	 */
	public static function marker_start(): void {
		if ( Checkout::active() ) {
			echo '<span hidden data-acw-bcf-start></span>';
		}
	}

	/**
	 * End of it.
	 */
	public static function marker_end(): void {
		if ( Checkout::active() ) {
			echo '<span hidden data-acw-bcf-end></span>';
		}
	}
}

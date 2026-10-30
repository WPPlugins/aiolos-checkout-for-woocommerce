<?php
/**
 * Discount codes from links: example.com/?coupon=SUMMER10.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Cart;

use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A link with ?coupon=CODE (to any page of the shop: a newsletter, an ad, a social post) applies
 * the code. With an empty cart the code waits in the customer's session and is applied when the
 * first product is added. WooCommerce checks the code as usual (validity, limits, products).
 *
 * The page applies it when PHP runs; on a page served from a cache the side cart's script asks
 * for it (wc-ajax=aiolos_coupon_link), and a code already applied or waiting is not announced twice.
 */
final class CouponLink {

	public const PARAM    = 'coupon';
	private const SESSION = 'aiolos_pending_coupon';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		if ( ! Settings::enabled( 'coupon_links' ) ) {
			return;
		}
		add_action( 'wp_loaded', array( self::class, 'from_link' ), 30 );
		add_action( 'woocommerce_add_to_cart', array( self::class, 'apply_pending' ), 30 );
		add_action( 'wc_ajax_aiolos_coupon_link', array( self::class, 'ajax' ) );
	}

	/**
	 * Applies a code, or keeps it for the first product.
	 *
	 * @param string $code Code.
	 * @return array{status:string,message:string} status: applied, waiting, known (nothing new) or invalid.
	 */
	public static function handle( string $code ): array {
		$code = wc_format_coupon_code( $code );
		if ( '' === $code || strlen( $code ) > 64 || ! wc_coupons_enabled() || ! WC()->cart || ! WC()->session ) {
			return array(
				'status'  => 'invalid',
				'message' => '',
			);
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		if ( WC()->cart->has_discount( $code ) || ( WC()->cart->is_empty() && WC()->session->get( self::SESSION ) === $code ) ) {
			return array(
				'status'  => 'known',
				'message' => '',
			);
		}
		$coupon = new \WC_Coupon( $code );
		if ( ! $coupon->get_id() ) {
			return array(
				'status'  => 'invalid',
				'message' => __( 'This discount code does not exist.', 'aiolos-checkout-for-woocommerce' ),
			);
		}
		if ( WC()->cart->is_empty() ) {
			WC()->session->set( self::SESSION, $code );
			return array(
				'status'  => 'waiting',
				/* translators: %s: discount code */
				'message' => sprintf( __( 'The code %s will be applied when you add a product to your cart.', 'aiolos-checkout-for-woocommerce' ), strtoupper( $code ) ),
			);
		}
		wc_clear_notices();
		$applied = WC()->cart->apply_coupon( $code );
		$errors  = wc_get_notices( 'error' );
		wc_clear_notices();
		if ( ! $applied ) {
			$first = $errors ? reset( $errors ) : array();
			return array(
				'status'  => 'invalid',
				'message' => wp_strip_all_tags( (string) ( is_array( $first ) ? ( $first['notice'] ?? '' ) : $first ) ),
			);
		}
		return array(
			'status'  => 'applied',
			/* translators: %s: discount code */
			'message' => sprintf( __( 'The code %s was applied to your cart.', 'aiolos-checkout-for-woocommerce' ), strtoupper( $code ) ),
		);
	}

	/**
	 * Reads the code from the link (page requests).
	 */
	public static function from_link(): void {
		// A plain link a customer follows: nothing to protect with a nonce; WooCommerce validates the code.
		if ( is_admin() || wp_doing_ajax() || empty( $_GET[ self::PARAM ] ) || ! function_exists( 'WC' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$result = self::handle( sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $result['message'] ) {
			wc_add_notice( esc_html( $result['message'] ), 'invalid' === $result['status'] ? 'error' : 'success' );
		}
	}

	/**
	 * The same for a page served from a cache (asked by the side cart's script).
	 */
	public static function ajax(): void {
		$code = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- applying a public code to one's own cart; WooCommerce validates it.
		wp_send_json_success( self::handle( $code ) );
	}

	/**
	 * Applies a waiting code once the cart has a product.
	 */
	public static function apply_pending(): void {
		$session = WC()->session;
		$code    = $session ? (string) $session->get( self::SESSION ) : '';
		if ( '' === $code ) {
			return;
		}
		$session->set( self::SESSION, null );
		if ( ! WC()->cart->has_discount( $code ) ) {
			WC()->cart->apply_coupon( $code );
		}
	}
}

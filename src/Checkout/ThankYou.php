<?php
/**
 * The thank-you (order received) page.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Checkout;

use AiolosCheckout\Plugin;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces WooCommerce's checkout/thankyou.php with a confirmation that shows the order's progress.
 *
 * The page stays WooCommerce's (inside the theme, order key checked by WooCommerce), and the
 * template fires the same actions in the same order: woocommerce_before_thankyou,
 * woocommerce_thankyou_{payment method} (bank details, payment instructions) and
 * woocommerce_thankyou (order details table, analytics and conversion pixels).
 */
final class ThankYou {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_locate_template', array( self::class, 'locate_template' ), 20, 2 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
	}

	/**
	 * Uses our thank-you template.
	 *
	 * @param string $template      Found template.
	 * @param string $template_name Template name.
	 */
	public static function locate_template( $template, $template_name ) {
		if ( 'checkout/thankyou.php' === $template_name ) {
			return Template::locate( 'checkout/thankyou' );
		}
		return $template;
	}

	/**
	 * Styles, on the order-received page only.
	 */
	public static function enqueue(): void {
		if ( ! function_exists( 'is_order_received_page' ) || ! is_order_received_page() ) {
			return;
		}
		wp_enqueue_style( 'aiolos-thankyou', Plugin::asset( 'css/thankyou.css' ), array(), Plugin::asset_version( 'css/thankyou.css' ) );
		wp_add_inline_style( 'aiolos-thankyou', wp_strip_all_tags( Checkout::css_variables() ) );
	}

	/**
	 * The order's progress: key => [ label, state (done, current, todo) ].
	 *
	 * @param \WC_Order $order Order.
	 * @return array
	 */
	public static function progress( \WC_Order $order ): array {
		$paid     = $order->is_paid();
		$done     = $order->has_status( 'completed' );
		$awaiting = ! $paid && $order->has_status( array( 'on-hold', 'pending' ) );
		$shipping = $order->needs_shipping_address();

		$steps = array(
			'placed'    => array( __( 'Order placed', 'aiolos-checkout-for-woocommerce' ), 'done' ),
			'paid'      => array( $awaiting ? __( 'Awaiting payment', 'aiolos-checkout-for-woocommerce' ) : __( 'Payment received', 'aiolos-checkout-for-woocommerce' ), $paid || $done ? 'done' : 'current' ),
			'preparing' => array( $shipping ? __( 'Preparing your order', 'aiolos-checkout-for-woocommerce' ) : __( 'Processing', 'aiolos-checkout-for-woocommerce' ), $done ? 'done' : ( $paid ? 'current' : 'todo' ) ),
			'completed' => array( $shipping ? __( 'On its way', 'aiolos-checkout-for-woocommerce' ) : __( 'Completed', 'aiolos-checkout-for-woocommerce' ), $done ? 'done' : 'todo' ),
		);

		// Cash on delivery: WooCommerce counts the order as paid ("processing"), the customer pays last.
		if ( 'cod' === $order->get_payment_method() ) {
			unset( $steps['paid'] );
			$steps['preparing'][1] = $done ? 'done' : 'current';
			$steps['paid']         = array( __( 'Payment on delivery', 'aiolos-checkout-for-woocommerce' ), $done ? 'done' : 'todo' );
		}

		/**
		 * Filters the progress shown on the thank-you page.
		 *
		 * @since 1.1.0
		 *
		 * @param array     $steps key => [ label, state (done, current, todo) ].
		 * @param \WC_Order $order Order.
		 */
		return (array) apply_filters( 'aiolos_thankyou_progress', $steps, $order );
	}
}

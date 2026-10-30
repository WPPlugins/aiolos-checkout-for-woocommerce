<?php
/**
 * The side cart.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\SideCart;

use AiolosCheckout\Cart\CartItem;
use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Plugin;
use AiolosCheckout\Settings;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;

/**
 * A cart panel that slides in from the side.
 *
 * The page carries only an empty shell: its content is WooCommerce cart fragments, fetched with
 * AJAX, so pages served from a cache never show another visitor's cart or a stale one. Every
 * change goes through WooCommerce's cart API and its validation filters (min/max quantities,
 * bundles, subscriptions keep their rules), and answers with the same fragments WooCommerce's own
 * mini cart uses, so theme mini carts update along.
 */
final class SideCart {

	public const NONCE = 'aiolos-side-cart';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_footer', array( self::class, 'render_shell' ), 5 );
		add_filter( 'woocommerce_add_to_cart_fragments', array( self::class, 'fragments' ) );

		foreach ( array( 'aiolos_sc_get', 'aiolos_sc_update', 'aiolos_sc_restore', 'aiolos_sc_add', 'aiolos_sc_coupon', 'aiolos_sc_uncoupon' ) as $action ) {
			add_action( 'wc_ajax_' . $action, array( self::class, 'ajax_' . substr( $action, strlen( 'aiolos_sc_' ) ) ) );
		}

		// "Redirect to the cart page after adding" would send customers away before the side cart
		// can open; while the side cart opens on add, adding stays on the page.
		if ( Settings::enabled( 'side_cart_open_on_add' ) ) {
			add_filter( 'pre_option_woocommerce_cart_redirect_after_add', array( self::class, 'no' ), 20 );
		}

		// A product page form posted to aiolos_sc_add is added to the cart by WooCommerce's own
		// form handler (wp_loaded), which then must not redirect.
		if ( self::is_ajax_add() ) {
			add_filter( 'woocommerce_add_to_cart_redirect', '__return_false', PHP_INT_MAX );
			add_filter( 'pre_option_woocommerce_cart_redirect_after_add', array( self::class, 'no' ), PHP_INT_MAX );
		}
	}

	/**
	 * Option value "no".
	 */
	public static function no(): string {
		return 'no';
	}

	/**
	 * Whether this request is the side cart's add-to-cart.
	 */
	private static function is_ajax_add(): bool {
		return isset( $_GET['wc-ajax'] ) && 'aiolos_sc_add' === $_GET['wc-ajax']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
	}

	/**
	 * Whether the side cart shows on this page.
	 */
	public static function visible(): bool {
		$visible = ! ( function_exists( 'is_cart' ) && is_cart() ) && ! ( function_exists( 'is_checkout' ) && is_checkout() ) && ! Checkout::active() && ! self::in_builder_preview();

		/**
		 * Filters whether the side cart is on this page.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $visible Whether it is.
		 */
		return (bool) apply_filters( 'aiolos_side_cart_visible', $visible );
	}

	/**
	 * Whether the page is being edited in a page builder or the Customizer (the cart would open
	 * over the editor).
	 */
	private static function in_builder_preview(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only checks of editor flags.
		foreach ( array( 'elementor-preview', 'fl_builder', 'et_fb', 'bricks', 'ct_builder', 'brizy-edit-iframe', 'vc_editable', 'tve' ) as $flag ) {
			if ( isset( $_GET[ $flag ] ) ) {
				return true;
			}
		}
		// phpcs:enable
		return is_customize_preview() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_embed();
	}

	/**
	 * Styles and scripts.
	 */
	public static function enqueue(): void {
		if ( ! self::visible() ) {
			return;
		}
		wp_enqueue_style( 'aiolos-side-cart', Plugin::asset( 'css/side-cart.css' ), array(), Plugin::asset_version( 'css/side-cart.css' ) );
		wp_add_inline_style( 'aiolos-side-cart', wp_strip_all_tags( Checkout::css_variables() ) );
		wp_enqueue_script( 'aiolos-side-cart', Plugin::asset( 'js/side-cart.js' ), array( 'jquery' ), Plugin::asset_version( 'js/side-cart.js' ), true );
		wp_localize_script(
			'aiolos-side-cart',
			'aiolosSideCart',
			array(
				'ajaxUrl'     => \WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'openOnAdd'   => Settings::enabled( 'side_cart_open_on_add' ),
				'ajaxSingle'  => Settings::enabled( 'side_cart_ajax_single' ),
				'triggers'    => (string) Settings::get( 'side_cart_triggers' ),
				'couponParam' => Settings::enabled( 'coupon_links' ) ? \AiolosCheckout\Cart\CouponLink::PARAM : '',
				// A product added by a normal (non-AJAX) form post during this request.
				'justAdded'   => did_action( 'woocommerce_add_to_cart' ) > 0 && ! wp_doing_ajax(),
				'i18n'        => array(
					'error'   => __( 'Something went wrong. Please try again.', 'aiolos-checkout-for-woocommerce' ),
					/* translators: %s: product name */
					'removed' => __( '%s was removed.', 'aiolos-checkout-for-woocommerce' ),
					'undo'    => __( 'Undo', 'aiolos-checkout-for-woocommerce' ),
					'coupon'  => __( 'Enter a discount code.', 'aiolos-checkout-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * The empty shell (filled by fragments) and the floating button.
	 */
	public static function render_shell(): void {
		if ( ! self::visible() ) {
			return;
		}
		Template::render( 'side-cart/shell', array( 'button' => (string) Settings::get( 'side_cart_button' ) ) );
	}

	/**
	 * The side cart's fragments, added to every WooCommerce cart fragments answer.
	 *
	 * @param array $fragments Fragments.
	 */
	public static function fragments( $fragments ) {
		$fragments = (array) $fragments;
		$count     = WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;

		$fragments['div.acw-sc-content'] = Template::capture( 'side-cart/content', array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
		$fragments['span.acw-sc-count']  = '<span class="acw-sc-count" data-count="' . esc_attr( (string) $count ) . '">' . esc_html( (string) $count ) . '</span>';
		return $fragments;
	}

	/**
	 * Answers with WooCommerce's cart fragments (and ends the request).
	 *
	 * @param array $extra Extra keys for the answer.
	 */
	private static function send_fragments( array $extra = array() ): void {
		WC()->cart->calculate_totals();
		ob_start();
		woocommerce_mini_cart();
		$mini_cart = ob_get_clean();
		$fragments = apply_filters( 'woocommerce_add_to_cart_fragments', array( 'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>' ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		wp_send_json(
			array_merge(
				array(
					'fragments' => $fragments,
					'cart_hash' => WC()->cart->get_cart_hash(),
					'count'     => (int) WC()->cart->get_cart_contents_count(),
				),
				$extra
			)
		);
	}

	/**
	 * The notices WooCommerce collected during the request, as text, and clears them.
	 *
	 * @param string $type error, success or notice.
	 * @return string[]
	 */
	private static function take_notices( string $type ): array {
		$messages = array();
		foreach ( wc_get_notices( $type ) as $notice ) {
			$text = is_array( $notice ) ? ( $notice['notice'] ?? '' ) : $notice;
			$text = trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
			if ( '' !== $text ) {
				$messages[] = $text;
			}
		}
		return $messages;
	}

	/**
	 * Checks the side cart nonce, or ends the request.
	 */
	private static function verify(): void {
		if ( ! check_ajax_referer( self::NONCE, 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Please refresh the page.', 'aiolos-checkout-for-woocommerce' ) ), 403 );
		}
	}

	/**
	 * Cart fragments (read-only: the panel's first load, cached pages).
	 */
	public static function ajax_get(): void {
		self::send_fragments();
	}

	/**
	 * Changes the quantity of a cart item (0 removes it).
	 */
	public static function ajax_update(): void {
		self::verify();
		$key    = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		$qty    = isset( $_POST['quantity'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		$result = CartItem::set_quantity( $key, $qty );
		self::send_fragments(
			array(
				'errors'  => $result['errors'],
				'removed' => $result['removed'],
			)
		);
	}

	/**
	 * Applies a discount code from the side cart.
	 */
	public static function ajax_coupon(): void {
		self::verify();
		$code = isset( $_POST['code'] ) ? wc_format_coupon_code( sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		wc_clear_notices();
		if ( '' === $code ) {
			self::send_fragments( array( 'errors' => array( __( 'Enter a discount code.', 'aiolos-checkout-for-woocommerce' ) ) ) );
		}
		$applied = WC()->cart->apply_coupon( $code );
		$errors  = self::take_notices( 'error' );
		wc_clear_notices();
		self::send_fragments(
			array(
				'errors'  => $errors,
				'success' => $applied && ! $errors ? __( 'Discount applied.', 'aiolos-checkout-for-woocommerce' ) : '',
			)
		);
	}

	/**
	 * Removes a discount code from the side cart.
	 */
	public static function ajax_uncoupon(): void {
		self::verify();
		$code = isset( $_POST['code'] ) ? wc_format_coupon_code( sanitize_text_field( wp_unslash( $_POST['code'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		if ( '' !== $code && self::coupon_removable( $code ) ) {
			WC()->cart->remove_coupon( $code );
		}
		wc_clear_notices();
		self::send_fragments();
	}

	/**
	 * Whether the customer may remove a code from the side cart (automatic discounts stay).
	 *
	 * @param string $code Coupon code.
	 */
	public static function coupon_removable( string $code ): bool {

		/**
		 * Filters whether a discount code can be removed from the side cart.
		 *
		 * @since 1.1.0
		 *
		 * @param bool   $removable Whether it can.
		 * @param string $code      Coupon code.
		 */
		return (bool) apply_filters( 'aiolos_coupon_removable', true, $code );
	}

	/**
	 * Puts back an item removed a moment ago (Undo).
	 */
	public static function ajax_restore(): void {
		self::verify();
		$key = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		if ( '' !== $key ) {
			WC()->cart->restore_cart_item( $key );
		}
		wc_clear_notices();
		self::send_fragments();
	}

	/**
	 * A product page's add-to-cart form, already handled by WooCommerce's form handler.
	 */
	public static function ajax_add(): void {
		$errors = self::take_notices( 'error' );
		wc_clear_notices();
		if ( $errors ) {
			wp_send_json(
				array(
					'error'  => true,
					'errors' => $errors,
				)
			);
		}
		self::send_fragments( array( 'added' => true ) );
	}
}

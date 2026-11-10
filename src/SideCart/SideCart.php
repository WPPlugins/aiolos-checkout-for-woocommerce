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
		if ( Settings::enabled( 'side_cart_open_on_add' ) || Settings::enabled( 'side_cart_shake' ) ) {
			add_filter( 'pre_option_woocommerce_cart_redirect_after_add', array( self::class, 'no_redirect' ), 20 );
		}

		// Shop and category pages add without reloading, so the side cart can show what was added;
		// the "added to your cart" notice would repeat what the side cart shows.
		if ( Settings::enabled( 'side_cart_force_ajax' ) ) {
			add_filter( 'pre_option_woocommerce_enable_ajax_add_to_cart', array( self::class, 'ajax_add_to_cart' ), 20 );
			if ( Settings::enabled( 'side_cart_open_on_add' ) || Settings::enabled( 'side_cart_shake' ) ) {
				add_filter( 'wc_add_to_cart_message_html', array( self::class, 'added_message' ), 20 );
			}
		}

		// WooCommerce's Mini-Cart block opens its own drawer on add: one drawer is enough.
		add_filter( 'render_block_data', array( self::class, 'mini_cart_block_data' ) );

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
	 * "Redirect to the cart page after adding" off, except for a shop manager viewing the store
	 * without Aiolos Checkout.
	 *
	 * @param mixed $pre Value so far (false: read the option).
	 * @return mixed
	 */
	public static function no_redirect( $pre ) {
		return self::bypassed() ? $pre : 'no';
	}

	/**
	 * WooCommerce's AJAX add to cart on, on the front end only (its settings screen keeps
	 * showing the saved choice).
	 *
	 * @param mixed $pre Value so far (false: read the option).
	 * @return mixed
	 */
	public static function ajax_add_to_cart( $pre ) {
		if ( ( is_admin() && ! wp_doing_ajax() ) || self::bypassed() ) {
			return $pre;
		}
		return 'yes';
	}

	/**
	 * No "added to your cart" notice: the side cart opens or its button moves instead.
	 *
	 * @param mixed $message Notice HTML.
	 * @return mixed
	 */
	public static function added_message( $message ) {
		return self::bypassed() ? $message : '';
	}

	/**
	 * The Mini-Cart block keeps its button (which opens the side cart) but not its own drawer
	 * on add.
	 *
	 * @param array $block Parsed block.
	 * @return array
	 */
	public static function mini_cart_block_data( $block ) {
		if ( is_array( $block ) && 'woocommerce/mini-cart' === ( $block['blockName'] ?? '' ) && ! is_admin() && self::visible() ) {
			$block['attrs']                       = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
			$block['attrs']['addToCartBehaviour'] = 'none';
		}
		return $block;
	}

	/**
	 * Whether the current shop manager chose to see the store without Aiolos Checkout.
	 */
	public static function bypassed(): bool {
		return class_exists( '\AiolosCheckout\Tools\Bypass' ) && is_callable( array( '\AiolosCheckout\Tools\Bypass', 'active' ) ) && \AiolosCheckout\Tools\Bypass::active();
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
		$visible = ! self::bypassed() && ! ( function_exists( 'is_cart' ) && is_cart() ) && ! ( function_exists( 'is_checkout' ) && is_checkout() ) && ! Checkout::active() && ! self::in_builder_preview();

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
		wp_add_inline_style( 'aiolos-side-cart', wp_strip_all_tags( Checkout::css_variables() . self::button_css() ) );
		wp_enqueue_script( 'aiolos-side-cart', Plugin::asset( 'js/side-cart.js' ), array( 'jquery' ), Plugin::asset_version( 'js/side-cart.js' ), true );
		wp_localize_script(
			'aiolos-side-cart',
			'aiolosSideCart',
			array(
				'ajaxUrl'     => \WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'openOnAdd'   => Settings::enabled( 'side_cart_open_on_add' ) && ! Settings::enabled( 'side_cart_shake' ),
				'shake'       => Settings::enabled( 'side_cart_shake' ),
				'buttonEmpty' => Settings::enabled( 'side_cart_button_empty' ),
				'ajaxSingle'  => Settings::enabled( 'side_cart_ajax_single' ),
				'triggers'    => self::triggers(),
				'cartUrl'     => wc_get_cart_url(),
				'couponParam' => Settings::enabled( 'coupon_links' ) ? \AiolosCheckout\Cart\CouponLink::PARAM : '',
				// A product added by a normal (non-AJAX) form post during this request.
				'justAdded'   => did_action( 'woocommerce_add_to_cart' ) > 0 && ! wp_doing_ajax(),
				'i18n'        => array(
					'error'     => __( 'Something went wrong. Please try again.', 'aiolos-checkout-for-woocommerce' ),
					/* translators: %s: product name */
					'removed'   => __( '%s was removed.', 'aiolos-checkout-for-woocommerce' ),
					'undo'      => __( 'Undo', 'aiolos-checkout-for-woocommerce' ),
					'coupon'    => __( 'Enter a discount code.', 'aiolos-checkout-for-woocommerce' ),
					/* translators: %s: product name */
					'added'     => __( 'Added: %s', 'aiolos-checkout-for-woocommerce' ),
					'addedSome' => __( 'Added to your cart.', 'aiolos-checkout-for-woocommerce' ),
					'openCart'  => __( 'Open cart', 'aiolos-checkout-for-woocommerce' ),
					'openCart0' => CartButton::label( 0 ),
				),
			)
		);
	}

	/**
	 * The selectors of links and buttons that open the side cart, each one on its own (the
	 * script skips one a browser cannot read instead of all of them).
	 *
	 * @return string[]
	 */
	public static function triggers(): array {
		$selectors = array(
			'.acw-open-cart',
			'.acw-open-cart > a',
			'.wc-block-mini-cart__button',
			// Links to the cart page only (the script checks where they go).
			'a.added_to_cart',
			'a.wc-forward',
		);
		$selectors = array_merge( $selectors, self::split_selectors( (string) Settings::get( 'side_cart_triggers' ) ) );

		/**
		 * Filters the CSS selectors of elements that open the side cart. A matching link to another
		 * page than the cart (a "Checkout" link, for example) keeps working as a link.
		 *
		 * @since 1.6.0
		 *
		 * @param string[] $selectors Selectors.
		 */
		$selectors = (array) apply_filters( 'aiolos_side_cart_triggers', $selectors );

		$clean = array();
		foreach ( $selectors as $selector ) {
			$selector = is_string( $selector ) ? trim( wp_strip_all_tags( $selector ) ) : '';
			if ( '' !== $selector && strlen( $selector ) < 300 ) {
				$clean[] = $selector;
			}
		}
		return array_values( array_unique( $clean ) );
	}

	/**
	 * A selector list split at its top-level commas (`:is(a, b)` stays whole).
	 *
	 * @param string $selectors Selectors.
	 * @return string[]
	 */
	private static function split_selectors( string $selectors ): array {
		$parts = array();
		$depth = 0;
		$part  = '';
		$len   = strlen( $selectors );
		for ( $i = 0; $i < $len; $i++ ) {
			$char = $selectors[ $i ];
			if ( '(' === $char || '[' === $char ) {
				++$depth;
			} elseif ( ( ')' === $char || ']' === $char ) && $depth > 0 ) {
				--$depth;
			} elseif ( ',' === $char && 0 === $depth ) {
				$parts[] = trim( $part );
				$part    = '';
				continue;
			}
			$part .= $char;
		}
		$parts[] = trim( $part );
		return array_values( array_filter( $parts, 'strlen' ) );
	}

	/**
	 * The floating button's colors, size and place.
	 */
	private static function button_css(): string {
		$color = sanitize_hex_color( (string) Settings::get( 'side_cart_button_color' ) );
		$bg    = sanitize_hex_color( (string) Settings::get( 'side_cart_button_bg' ) );
		$size  = min( 64, max( 18, absint( Settings::get( 'side_cart_button_size', 34 ) ) ) );
		$x     = min( 200, absint( Settings::get( 'side_cart_button_x', 20 ) ) );
		$y     = min( 300, absint( Settings::get( 'side_cart_button_y', 20 ) ) );
		return ':root{--acw-fab-color:' . ( $color ? $color : '#111827' ) . ';--acw-fab-bg:' . ( $bg ? $bg : '#ffffff' ) . ';--acw-fab-icon:' . $size . 'px;--acw-fab-x:' . $x . 'px;--acw-fab-y:' . $y . 'px;}';
	}

	/**
	 * The empty shell (filled by fragments) and the floating button.
	 */
	public static function render_shell(): void {
		if ( ! self::visible() ) {
			return;
		}

		// Payment plugins load their mini cart buttons' scripts on this hook. Fired once, out of
		// sight, unless the theme printed a mini cart already.
		if ( Settings::enabled( 'side_cart_express' ) && ! did_action( 'woocommerce_before_mini_cart' ) ) {
			echo '<div class="acw-sc-hooks" hidden>';
			/** This action is documented in woocommerce/templates/cart/mini-cart.php */
			do_action( 'woocommerce_before_mini_cart' );
			echo '</div>';
		}

		$devices = (string) Settings::get( 'side_cart_button_devices', 'all' );
		Template::render(
			'side-cart/shell',
			array(
				'button'  => (string) Settings::get( 'side_cart_button' ),
				'icon'    => CartButton::icon( '', 0 ),
				'devices' => in_array( $devices, array( 'all', 'desktop', 'mobile' ), true ) ? $devices : 'all',
				'empty'   => Settings::enabled( 'side_cart_button_empty' ),
			)
		);
	}

	/**
	 * The buttons payment plugins add to WooCommerce's mini cart (PayPal, Apple Pay, Google Pay),
	 * without WooCommerce's own "View cart" and "Checkout" (the side cart has its own).
	 */
	public static function express_buttons(): void {
		if ( ! Settings::enabled( 'side_cart_express' ) ) {
			return;
		}
		$hook    = 'woocommerce_widget_shopping_cart_buttons';
		$removed = array();
		foreach ( array( 'woocommerce_widget_shopping_cart_button_view_cart', 'woocommerce_widget_shopping_cart_proceed_to_checkout' ) as $callback ) {
			$priority = has_action( $hook, $callback );
			if ( false !== $priority ) {
				remove_action( $hook, $callback, $priority );
				$removed[ $callback ] = $priority;
			}
		}

		/** This action is documented in woocommerce/templates/cart/mini-cart.php */
		do_action( 'woocommerce_widget_shopping_cart_before_buttons' );
		/** This action is documented in woocommerce/templates/cart/mini-cart.php */
		do_action( 'woocommerce_widget_shopping_cart_buttons' );
		/** This action is documented in woocommerce/templates/cart/mini-cart.php */
		do_action( 'woocommerce_widget_shopping_cart_after_buttons' );

		foreach ( $removed as $callback => $priority ) {
			add_action( $hook, $callback, $priority );
		}
	}

	/**
	 * The side cart's fragments, added to every WooCommerce cart fragments answer.
	 *
	 * @param array $fragments Fragments.
	 */
	public static function fragments( $fragments ) {
		$fragments = (array) $fragments;

		// The count (span.acw-sc-count) comes from CartButton::fragments().
		$fragments['div.acw-sc-content'] = Template::capture( 'side-cart/content', array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
		return $fragments;
	}

	/**
	 * Answers with WooCommerce's cart fragments (and ends the request).
	 *
	 * @param array $extra Extra keys for the answer.
	 */
	private static function send_fragments( array $extra = array() ): void {
		// WooCommerce fires woocommerce_cart_updated when it saves the cart after the totals (as on
		// the cart page); where a store turned that saving off, it is fired here, once.
		$updated = did_action( 'woocommerce_cart_updated' );
		WC()->cart->calculate_totals();
		if ( ! empty( $extra['cart_changed'] ) && did_action( 'woocommerce_cart_updated' ) === $updated ) {
			/** This action is documented in woocommerce/includes/class-wc-cart-session.php */
			do_action( 'woocommerce_cart_updated' );
		}
		unset( $extra['cart_changed'] );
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
		$raw    = isset( $_POST['quantity'] ) && is_scalar( $_POST['quantity'] ) ? sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) : '0'; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify().
		$qty    = is_numeric( $raw ) ? max( 0.0, (float) $raw ) : 0.0;
		$result = CartItem::set_quantity( $key, $qty );
		self::send_fragments(
			array(
				'errors'       => $result['errors'],
				'removed'      => $result['removed'],
				'cart_changed' => true,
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
		self::send_fragments( array( 'cart_changed' => '' !== $key ) );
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

<?php
/**
 * The checkout page.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Checkout;

use AiolosCheckout\Cart\CartItem;
use AiolosCheckout\Compat\Cache;
use AiolosCheckout\Plugin;
use AiolosCheckout\Settings;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the checkout page with a full-page, three-step checkout.
 *
 * Compatibility with payment gateways comes from keeping WooCommerce's contract intact:
 *
 * - the form is WooCommerce's (form.checkout.woocommerce-checkout, the same field names and ids),
 *   submitted by WooCommerce's own checkout.js, so gateways' `checkout_place_order_*` handlers,
 *   tokenization and redirects run as on any classic checkout;
 * - the payment section is printed by `woocommerce_checkout_order_review` (woocommerce_checkout_payment()
 *   and whatever gateways add there) and refreshed by `update_order_review` as usual;
 * - every action of the classic form-checkout.php fires, in the same order, so express buttons
 *   (Stripe, WooPayments, PayPal) and checkout fields added by other plugins appear;
 * - order-pay and order-received stay WooCommerce's pages.
 *
 * What changes: the review table is printed in the side summary (our checkout/review-order.php,
 * same root class so its fragment still updates it), shipping rates move to the Shipping step
 * (their own fragment), and the address is asked once (shipping), with billing "same as shipping"
 * by default.
 */
final class Checkout {

	/**
	 * Name of the hidden field that marks requests coming from this checkout.
	 */
	public const FLAG = 'aiolos_checkout';

	/**
	 * Nonce of the checkout's own requests (summary quantities, account lookup).
	 */
	public const NONCE = 'aiolos-checkout';

	/**
	 * Whether this request shows the checkout.
	 *
	 * @var bool
	 */
	private static $active = false;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'wp', array( self::class, 'prepare' ), 100 );
		add_action( 'template_redirect', array( self::class, 'maybe_take_over' ), 100 );
		add_filter( 'woocommerce_locate_template', array( self::class, 'locate_template' ), 20, 2 );
		add_filter( 'woocommerce_update_order_review_fragments', array( self::class, 'fragments' ) );
		add_filter( 'woocommerce_checkout_posted_data', array( self::class, 'billing_same_as_shipping' ) );
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'checkout_fields' ), 1000 );
		add_filter( 'woocommerce_default_address_fields', array( self::class, 'address_fields' ), 1000 );
		add_filter( 'woocommerce_form_field_args', array( self::class, 'field_args' ), 1000, 3 );
		add_action( 'wc_ajax_aiolos_co_item', array( self::class, 'ajax_item' ) );
		add_action( 'wc_ajax_aiolos_email_check', array( self::class, 'ajax_email_check' ) );
		add_action( 'wc_ajax_aiolos_fresh_nonce', array( self::class, 'ajax_fresh_nonce' ) );
		add_action( 'woocommerce_after_checkout_validation', array( self::class, 'validate_names' ), 10, 2 );
		// Lists sent where WooCommerce expects text (payment_method[]=x) would be kept in the
		// visitor's session and break every later page of theirs with an error 500.
		add_action( 'wp_loaded', array( self::class, 'repair_session' ), 5 );
		add_action( 'wc_ajax_update_order_review', array( self::class, 'guard_request' ), 1 );
		add_action( 'wc_ajax_checkout', array( self::class, 'guard_request' ), 1 );
		add_action( 'woocommerce_before_checkout_process', array( self::class, 'guard_request' ), 1 );
		// The totals refresh redraws the review and payment: without the theme's wrappers there too.
		add_action(
			'woocommerce_checkout_update_order_review',
			static function () {
				if ( self::from_our_form() ) {
					self::isolate_from_theme();
				}
			},
			1
		);
	}

	/**
	 * Drops the values of the checkout requests that must be text but came as lists, before
	 * WooCommerce reads them (and stores them in the session).
	 */
	public static function guard_request(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- nothing is read, only wrong types removed; WooCommerce checks the nonce.
		$text = array( 'payment_method', 'country', 'state', 'postcode', 'city', 'address', 'address_2', 's_country', 's_state', 's_postcode', 's_city', 's_address', 's_address_2', 'has_full_address', 'ship_to_different_address', 'post_data' );
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'email', 'phone' ) as $field ) {
				$text[] = $type . '_' . $field;
			}
		}
		$drop = static function ( array $keys ): void {
			foreach ( $keys as $key ) {
				if ( isset( $_POST[ $key ] ) && ! is_scalar( $_POST[ $key ] ) ) {
					unset( $_POST[ $key ], $_REQUEST[ $key ] );
				}
			}
		};
		// First the address: WooCommerce builds the field list from the country.
		$drop( $text );
		// Then every checkout field of a one-value type (a list in a textarea stops WooCommerce too).
		if ( doing_action( 'woocommerce_before_checkout_process' ) && function_exists( 'WC' ) && WC()->checkout() ) {
			$single = array( 'text', 'textarea', 'email', 'tel', 'password', 'number', 'select', 'radio', 'country', 'state', 'hidden', 'date', 'url' );
			$keys   = array();
			foreach ( (array) WC()->checkout()->get_checkout_fields() as $group ) {
				foreach ( (array) $group as $key => $field ) {
					if ( in_array( $field['type'] ?? 'text', $single, true ) ) {
						$keys[] = (string) $key;
					}
				}
			}
			$drop( $keys );
		}
		if ( isset( $_POST['shipping_method'] ) ) {
			$methods                  = is_array( $_POST['shipping_method'] ) ? array_filter( (array) wc_clean( wp_unslash( $_POST['shipping_method'] ) ), 'is_scalar' ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wc_clean() sanitizes every value.
			$_POST['shipping_method'] = wp_slash( $methods );
		}
		// phpcs:enable
	}

	/**
	 * Puts right a session that already holds a list where WooCommerce expects text.
	 */
	public static function repair_session(): void {
		$session = function_exists( 'WC' ) ? WC()->session : null;
		if ( ! $session || ! method_exists( $session, 'get' ) ) {
			return;
		}
		$payment = $session->get( 'chosen_payment_method' );
		if ( null !== $payment && ! is_scalar( $payment ) ) {
			$session->set( 'chosen_payment_method', '' );
		}
		$shipping = $session->get( 'chosen_shipping_methods' );
		if ( null !== $shipping && ( ! is_array( $shipping ) || count( array_filter( $shipping, 'is_scalar' ) ) !== count( $shipping ) ) ) {
			$session->set( 'chosen_shipping_methods', is_array( $shipping ) ? array_filter( $shipping, 'is_scalar' ) : array() );
		}
	}

	/**
	 * The layout: steps or onepage.
	 */
	public static function layout(): string {
		return 'onepage' === Settings::get( 'checkout_layout' ) ? 'onepage' : 'steps';
	}

	/**
	 * Changes a product's quantity from the order summary (0 removes it).
	 */
	public static function ajax_item(): void {
		if ( ! check_ajax_referer( self::NONCE, 'security', false ) || ! Settings::enabled( 'checkout_edit_cart' ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Please refresh the page.', 'aiolos-checkout-for-woocommerce' ) ), 403 );
		}
		$key    = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$qty    = isset( $_POST['quantity'] ) ? absint( sanitize_text_field( wp_unslash( $_POST['quantity'] ) ) ) : 0;
		$result = CartItem::set_quantity( $key, $qty );
		WC()->cart->calculate_totals();
		wp_send_json_success(
			array(
				'errors'  => $result['errors'],
				'missing' => $result['missing'],
				'empty'   => WC()->cart->is_empty(),
			)
		);
	}

	/**
	 * A new checkout nonce for this visitor: a page left open past its nonce's life (or the
	 * session's) asks for one instead of failing. It is what reloading the checkout would give.
	 */
	public static function ajax_fresh_nonce(): void {
		wp_send_json_success( array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
	}

	/**
	 * Names are not email addresses: customers sometimes type the email into the name box, and some
	 * payment gateways then refuse the order.
	 *
	 * @param array     $data   Posted data.
	 * @param \WP_Error $errors Errors.
	 */
	public static function validate_names( $data, $errors ): void {
		if ( ! is_array( $data ) || ! $errors instanceof \WP_Error || ! self::from_our_form() ) {
			return;
		}
		foreach ( array( 'shipping_first_name', 'shipping_last_name', 'billing_first_name', 'billing_last_name' ) as $key ) {
			if ( isset( $data[ $key ] ) && self::looks_like_email( (string) $data[ $key ] ) ) {
				$errors->add( $key . '_email', self::name_not_email_message(), array( 'id' => $key ) );
			}
		}
	}

	/**
	 * Whether a text is an email address (or contains one).
	 *
	 * @param string $value Text.
	 */
	public static function looks_like_email( string $value ): bool {
		return 1 === preg_match( '/[^\s@]+@[^\s@]+\.[^\s@]{2,}/', $value );
	}

	/**
	 * The message for an email address in a name box.
	 */
	public static function name_not_email_message(): string {
		return __( 'Enter a name here, not an email address.', 'aiolos-checkout-for-woocommerce' );
	}

	/**
	 * Whether an email belongs to an account, for the "Log in" offer. Answers only while checkout
	 * login is allowed, to guests, a limited number of times per visitor and hour.
	 */
	public static function ajax_email_check(): void {
		$exists = false;
		if ( check_ajax_referer( self::NONCE, 'security', false ) && self::login_offer_enabled() ) {
			$email = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
			if ( is_email( $email ) && self::within_lookup_limit() ) {
				$exists = (bool) email_exists( $email );
			}
		}
		wp_send_json_success( array( 'exists' => $exists ) );
	}

	/**
	 * Whether returning customers are offered to log in.
	 */
	public static function login_offer_enabled(): bool {
		return ! is_user_logged_in() && Settings::enabled( 'returning_customer' ) && 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' );
	}

	/**
	 * Counts one account lookup for this visitor; false once the hour's limit is reached.
	 */
	private static function within_lookup_limit(): bool {

		/**
		 * Filters how many emails a visitor can check for an account per hour.
		 *
		 * @since 1.1.0
		 *
		 * @param int $limit Lookups per hour.
		 */
		$limit = (int) apply_filters( 'aiolos_email_check_limit', 10 );
		$ip    = class_exists( '\WC_Geolocation' ) ? (string) \WC_Geolocation::get_ip_address() : '';
		$key   = 'aiolos_ec_' . md5( $ip . '|' . wp_salt( 'nonce' ) );
		$count = (int) get_transient( $key );
		if ( $count >= $limit ) {
			return false;
		}
		set_transient( $key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Whether this request shows (or updates) this checkout.
	 */
	public static function active(): bool {
		return self::$active || self::from_our_form();
	}

	/**
	 * Whether an AJAX request or a checkout submission was sent by this checkout's form.
	 */
	public static function from_our_form(): bool {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- read-only flag; WooCommerce verifies its own nonce before acting.
		if ( isset( $_POST[ self::FLAG ] ) ) {
			return true;
		}
		if ( isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ) {
			parse_str( wp_unslash( $_POST['post_data'] ), $data ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only one key is compared.
			return isset( $data[ self::FLAG ] ) && is_string( $data[ self::FLAG ] ) && '1' === sanitize_key( $data[ self::FLAG ] );
		}
		// phpcs:enable
		return false;
	}

	/**
	 * Whether the checkout should replace this page.
	 */
	private static function should_load(): bool {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || is_wc_endpoint_url( 'order-pay' ) || is_wc_endpoint_url( 'order-received' ) ) {
			return false;
		}
		if ( is_customize_preview() || ! WC()->cart || WC()->cart->is_empty() ) {
			return false;
		}
		if ( Settings::enabled( 'checkout_admins_only' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		if ( self::embedded_checkout_gateway_chosen() ) {
			return false;
		}

		/**
		 * Filters whether the Aiolos checkout replaces this checkout page.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $load Whether to load it.
		 */
		return (bool) apply_filters( 'aiolos_load_checkout', true );
	}

	/**
	 * Whether the chosen payment method replaces the whole checkout with its own (Klarna
	 * Checkout, Nets Easy embedded, Walley, Qliro, Svea): then the page is left to it.
	 */
	private static function embedded_checkout_gateway_chosen(): bool {
		/**
		 * Filters the payment methods that bring their own whole checkout.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $ids Gateway ids.
		 */
		$ids    = (array) apply_filters( 'aiolos_embedded_checkout_gateways', array( 'kco', 'dibs_easy', 'nets_easy', 'walley_checkout', 'collector_checkout', 'qliro_one', 'svea_checkout', 'payson_checkout', 'resurs_checkout' ) );
		$chosen = WC()->session ? WC()->session->get( 'chosen_payment_method' ) : '';
		$chosen = is_scalar( $chosen ) ? (string) $chosen : '';
		if ( '' === $chosen ) {
			$available = WC()->payment_gateways() ? array_keys( WC()->payment_gateways()->get_available_payment_gateways() ) : array();
			$chosen    = (string) reset( $available );
		}
		return '' !== $chosen && in_array( $chosen, $ids, true );
	}

	/**
	 * Decides whether this request shows the checkout and sets the page up for it.
	 */
	public static function prepare(): void {
		if ( ! self::should_load() ) {
			return;
		}
		self::$active = true;

		// Decided on `wp`, before the admin bar is set up (template_redirect, priority 0) and
		// before caches decide whether to store the page.
		Cache::checkout_page();
		nocache_headers();
		add_filter( 'show_admin_bar', '__return_false' );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
		if ( Settings::enabled( 'remove_theme_assets' ) ) {
			add_action( 'wp_enqueue_scripts', array( self::class, 'dequeue_theme_assets' ), PHP_INT_MAX );
			add_action( 'wp_print_styles', array( self::class, 'dequeue_theme_assets' ), PHP_INT_MAX );
			add_action( 'wp_print_footer_scripts', array( self::class, 'dequeue_theme_assets' ), 1 );
		}
	}

	/**
	 * WooCommerce checkout hooks this page fires (its templates and WooCommerce's review and payment).
	 */
	private const HOOKS = array(
		'woocommerce_before_checkout_form',
		'woocommerce_after_checkout_form',
		'woocommerce_checkout_before_customer_details',
		'woocommerce_checkout_after_customer_details',
		'woocommerce_checkout_billing',
		'woocommerce_checkout_shipping',
		'woocommerce_before_checkout_billing_form',
		'woocommerce_after_checkout_billing_form',
		'woocommerce_before_checkout_shipping_form',
		'woocommerce_after_checkout_shipping_form',
		'woocommerce_before_checkout_registration_form',
		'woocommerce_after_checkout_registration_form',
		'woocommerce_before_order_notes',
		'woocommerce_after_order_notes',
		'woocommerce_checkout_before_order_review_heading',
		'woocommerce_checkout_before_order_review',
		'woocommerce_checkout_order_review',
		'woocommerce_checkout_after_order_review',
		'woocommerce_review_order_before_cart_contents',
		'woocommerce_review_order_after_cart_contents',
		'woocommerce_review_order_before_shipping',
		'woocommerce_review_order_after_shipping',
		'woocommerce_review_order_before_order_total',
		'woocommerce_review_order_after_order_total',
		'woocommerce_review_order_before_payment',
		'woocommerce_review_order_after_payment',
		'woocommerce_review_order_before_submit',
		'woocommerce_review_order_after_submit',
		// Field and button markup.
		'woocommerce_form_field_args',
		'woocommerce_form_field',
		'woocommerce_order_button_html',
	);

	/**
	 * Works with any theme: on this page the theme's own code is taken off WooCommerce's checkout
	 * hooks (themes use them to wrap the form in their layout: Blocksy, Astra, Flatsome, Woodmart,
	 * Divi…), and what WooCommerce needs on them comes back if the theme moved it away. Plugins
	 * (payment gateways, invoices, shipping) keep their callbacks.
	 */
	public static function isolate_from_theme(): void {
		global $wp_filter;
		$from_theme = static function ( $callback ): bool {
			try {
				if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
					$callback = explode( '::', $callback, 2 );
				}
				if ( is_array( $callback ) && 2 === count( $callback ) ) {
					$reflection = new \ReflectionMethod( $callback[0], (string) $callback[1] );
				} elseif ( $callback instanceof \Closure || is_string( $callback ) ) {
					$reflection = new \ReflectionFunction( $callback );
				} else {
					return false;
				}
			} catch ( \ReflectionException $e ) {
				return false;
			}
			return self::from_theme_dir( (string) $reflection->getFileName() );
		};

		/**
		 * Filters the hooks the theme's code is taken off while Aiolos Checkout shows the checkout.
		 *
		 * @since 1.4.0
		 *
		 * @param string[] $hooks Hook names.
		 */
		$hooks = (array) apply_filters( 'aiolos_theme_isolated_hooks', self::HOOKS );
		foreach ( $hooks as $hook ) {
			if ( empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof \WP_Hook ) {
				continue;
			}
			foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $entry ) {
					if ( $from_theme( $entry['function'] ) ) {
						remove_action( $hook, $entry['function'], $priority );
					}
				}
			}
		}

		// WooCommerce's own pieces, in case the theme took them off to place them elsewhere.
		$defaults = array(
			array( 'woocommerce_before_checkout_form', 'woocommerce_output_all_notices', 10 ),
			array( 'woocommerce_before_checkout_form', 'woocommerce_checkout_login_form', 10 ),
			array( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', 20 ),
			array( 'woocommerce_checkout_billing', array( WC()->checkout(), 'checkout_form_billing' ), 10 ),
			array( 'woocommerce_checkout_shipping', array( WC()->checkout(), 'checkout_form_shipping' ), 10 ),
		);
		foreach ( $defaults as $default ) {
			if ( false === has_action( $default[0], $default[1] ) ) {
				add_action( $default[0], $default[1], $default[2] );
			}
		}
		// Blocksy's own switch for checkout plugins that bring their layout (it does the same for CheckoutWC).
		$GLOBALS['ct_skip_checkout'] = true;
	}

	/**
	 * Prints the checkout as the whole page.
	 */
	public static function maybe_take_over(): void {
		if ( ! self::$active ) {
			return;
		}

		self::isolate_from_theme();

		// The coupon form (our summary has its own field) and the review table (printed in the
		// summary) leave the classic spots; WooCommerce's login form and notices stay.
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
		remove_action( 'woocommerce_checkout_order_review', 'woocommerce_order_review', 10 );

		// As WC_Shortcode_Checkout::checkout().
		do_action( 'woocommerce_before_checkout_form_cart_notices' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		do_action( 'woocommerce_check_cart_items' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		WC()->cart->calculate_totals();
		$checkout    = WC()->checkout();
		$cart_errors = wc_notice_count( 'error' ) > 0;

		Template::render(
			'checkout/page',
			array(
				'checkout'    => $checkout,
				'cart_errors' => $cart_errors,
				'mode'        => self::address_mode(),
				'steps'       => self::steps(),
			)
		);
		exit;
	}

	/**
	 * Which address the Details step asks for: "shipping" (billing defaults to the same) or
	 * "billing" (nothing to ship, or the shop ships to the billing address only).
	 */
	public static function address_mode(): string {
		$mode = ( WC()->cart && WC()->cart->needs_shipping_address() && ! wc_ship_to_billing_address_only() ) ? 'shipping' : 'billing';

		/**
		 * Filters which address the Details step asks for.
		 *
		 * @since 1.0.0
		 *
		 * @param string $mode shipping or billing.
		 */
		return 'billing' === apply_filters( 'aiolos_address_mode', $mode ) ? 'billing' : 'shipping';
	}

	/**
	 * The steps: key => label.
	 *
	 * @return array
	 */
	public static function steps(): array {
		$steps = array( 'details' => __( 'Details', 'aiolos-checkout-for-woocommerce' ) );
		if ( WC()->cart && WC()->cart->needs_shipping() ) {
			$steps['shipping'] = __( 'Shipping', 'aiolos-checkout-for-woocommerce' );
		}
		$steps['payment'] = __( 'Payment', 'aiolos-checkout-for-woocommerce' );

		/**
		 * Filters the checkout steps.
		 *
		 * @since 1.0.0
		 *
		 * @param array $steps key => label.
		 */
		return (array) apply_filters( 'aiolos_checkout_steps', $steps );
	}

	/**
	 * Label of a button that moves to a step ("Continue to shipping", "Return to details").
	 *
	 * @param string $step      Step key.
	 * @param string $direction next or back.
	 */
	public static function step_button_label( string $step, string $direction ): string {
		$labels = array(
			'next' => array(
				'shipping' => __( 'Continue to shipping', 'aiolos-checkout-for-woocommerce' ),
				'payment'  => __( 'Continue to payment', 'aiolos-checkout-for-woocommerce' ),
			),
			'back' => array(
				'details'  => __( 'Return to details', 'aiolos-checkout-for-woocommerce' ),
				'shipping' => __( 'Return to shipping', 'aiolos-checkout-for-woocommerce' ),
			),
		);
		$label  = $labels[ $direction ][ $step ] ?? __( 'Continue', 'aiolos-checkout-for-woocommerce' );

		/**
		 * Filters the label of a step button.
		 *
		 * @since 1.0.0
		 *
		 * @param string $label     Label.
		 * @param string $step      Step it leads to.
		 * @param string $direction next or back.
		 */
		return (string) apply_filters( 'aiolos_step_button_label', $label, $step, $direction );
	}

	/**
	 * Styles and scripts.
	 */
	public static function enqueue(): void {
		wp_enqueue_style( 'aiolos-checkout', Plugin::asset( 'css/checkout.css' ), array(), Plugin::asset_version( 'css/checkout.css' ) );
		wp_add_inline_style( 'aiolos-checkout', wp_strip_all_tags( self::css_variables() ) );

		// Marks the page as scripted in the <head>, before it is drawn (no flash of the no-JS layout).
		wp_register_script( 'aiolos-checkout-head', false, array(), AIOLOS_CHECKOUT_VERSION, false );
		wp_enqueue_script( 'aiolos-checkout-head' );
		wp_add_inline_script( 'aiolos-checkout-head', "document.documentElement.classList.add('acw-js');" );

		// WooCommerce enqueues wc-checkout on checkout pages; asked for again in case a theme or
		// optimizer removed it, since every gateway depends on it.
		wp_enqueue_script( 'wc-checkout' );
		wp_enqueue_script( 'aiolos-checkout', Plugin::asset( 'js/checkout.js' ), array( 'jquery', 'wc-checkout' ), Plugin::asset_version( 'js/checkout.js' ), true );
		wp_localize_script(
			'aiolos-checkout',
			'aiolosCheckout',
			array(
				'mode'          => self::address_mode(),
				'layout'        => self::layout(),
				'steps'         => array_keys( self::steps() ),
				'sharedKeys'    => self::shared_address_keys(),
				'ajaxUrl'       => \WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'nonce'         => wp_create_nonce( self::NONCE ),
				'mobileSummary' => Settings::get( 'mobile_summary' ),
				'emailSuggest'  => Settings::enabled( 'email_suggestions' ),
				'loginOffer'    => self::login_offer_enabled(),
				'i18n'          => array(
					'required'    => __( 'Enter this to continue.', 'aiolos-checkout-for-woocommerce' ),
					'email'       => __( 'Enter a valid email address.', 'aiolos-checkout-for-woocommerce' ),
					'notEmail'    => self::name_not_email_message(),
					'couponEmpty' => __( 'Enter a discount code.', 'aiolos-checkout-for-woocommerce' ),
					'showSummary' => __( 'Show order summary', 'aiolos-checkout-for-woocommerce' ),
					'hideSummary' => __( 'Hide order summary', 'aiolos-checkout-for-woocommerce' ),
					'noShipping'  => __( 'Choose a shipping method to continue.', 'aiolos-checkout-for-woocommerce' ),
					'pickup'      => __( 'Choose a pickup point for this shipping method to continue.', 'aiolos-checkout-for-woocommerce' ),
					/* translators: %s: suggested email address */
					'didYouMean'  => __( 'Did you mean %s?', 'aiolos-checkout-for-woocommerce' ),
					'welcomeBack' => __( 'Welcome back! Log in for a faster checkout.', 'aiolos-checkout-for-woocommerce' ),
					'logIn'       => __( 'Log in', 'aiolos-checkout-for-woocommerce' ),
					'error'       => __( 'Something went wrong. Please try again.', 'aiolos-checkout-for-woocommerce' ),
				),
			)
		);
	}

	/**
	 * CSS custom properties from the Design settings.
	 */
	public static function css_variables(): string {
		$vars = array(
			'--acw-primary'     => (string) Settings::get( 'color_primary' ),
			'--acw-btn-text'    => (string) Settings::get( 'color_button_text' ),
			'--acw-text'        => (string) Settings::get( 'color_text' ),
			'--acw-muted'       => (string) Settings::get( 'color_muted' ),
			'--acw-success'     => (string) Settings::get( 'color_success' ),
			'--acw-bg'          => (string) Settings::get( 'color_bg' ),
			'--acw-header-bg'   => (string) Settings::get( 'color_header_bg' ),
			'--acw-header-text' => self::is_dark( (string) Settings::get( 'color_header_bg' ) ) ? '#ffffff' : (string) Settings::get( 'color_text' ),
			'--acw-surface'     => (string) Settings::get( 'color_surface' ),
			'--acw-field'       => (string) Settings::get( 'color_field' ),
			'--acw-border'      => (string) Settings::get( 'color_border' ),
			'--acw-radius'      => absint( Settings::get( 'radius' ) ) . 'px',
			'--acw-logo-h'      => absint( Settings::get( 'logo_height' ) ) . 'px',
		);
		if ( 'theme' === Settings::get( 'font' ) ) {
			$vars['--acw-font'] = 'inherit';
		}
		/**
		 * Filters the design's CSS custom properties (name => value). Values are reduced to
		 * characters that cannot end the rule; a font stack may use letters, digits, spaces,
		 * commas, quotes, hyphens and dots.
		 *
		 * @param array<string,string> $vars Custom properties.
		 */
		$vars = (array) apply_filters( 'aiolos_css_variables', $vars );
		$css  = '';
		foreach ( $vars as $name => $value ) {
			if ( ! preg_match( '/^--acw-[a-z0-9-]+$/', (string) $name ) || '' === (string) $value ) {
				continue;
			}
			// Values come from sanitize_hex_color()/absint(); stripped again so nothing closes the rule.
			$allowed = '--acw-font' === $name ? '/[^a-zA-Z0-9 ,"\'.-]/' : '/[^#a-zA-Z0-9.%-]/';
			$css    .= $name . ':' . preg_replace( $allowed, '', (string) $value ) . ';';
		}
		return ':root{' . $css . '}';
	}

	/**
	 * Whether a hex color is dark enough to need light text on it.
	 *
	 * @param string $hex Color (#rgb or #rrggbb).
	 */
	public static function is_dark( string $hex ): bool {
		$hex = ltrim( $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
			return false;
		}
		list( $r, $g, $b ) = array_map( 'hexdec', str_split( $hex, 2 ) );
		return ( 0.299 * $r + 0.587 * $g + 0.114 * $b ) / 255 < 0.5;
	}

	/**
	 * Leaves the theme's styles and scripts (and WooCommerce's general styles, which this page
	 * replaces) off the page. Plugins keep their assets: gateways need them.
	 */
	public static function dequeue_theme_assets(): void {
		$theme_urls = array_unique( array( get_template_directory_uri(), get_stylesheet_directory_uri() ) );
		$from_theme = static function ( $src ) use ( $theme_urls ) {
			if ( ! is_string( $src ) || '' === $src ) {
				return false;
			}
			foreach ( $theme_urls as $url ) {
				if ( 0 === strpos( $src, $url ) || 0 === strpos( $src, wp_make_link_relative( $url ) ) ) {
					return true;
				}
			}
			return false;
		};

		/**
		 * Filters the style handles always removed from the checkout.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $handles Handles.
		 */
		$styles = (array) apply_filters( 'aiolos_removed_styles', array( 'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'woocommerce-blocktheme', 'global-styles', 'classic-theme-styles', 'wc-blocks-style' ) );

		/**
		 * Filters the theme style and script handles kept on the checkout.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $handles Handles.
		 */
		$keep = (array) apply_filters( 'aiolos_kept_theme_assets', array() );

		foreach ( wp_styles()->queue as $handle ) {
			$src = wp_styles()->registered[ $handle ]->src ?? '';
			if ( ! in_array( $handle, $keep, true ) && ( in_array( $handle, $styles, true ) || $from_theme( $src ) ) ) {
				wp_dequeue_style( $handle );
			}
		}
		foreach ( wp_scripts()->queue as $handle ) {
			$src = wp_scripts()->registered[ $handle ]->src ?? '';
			if ( ! in_array( $handle, $keep, true ) && $from_theme( $src ) ) {
				wp_dequeue_script( $handle );
			}
		}
	}

	/**
	 * Uses our review table (the side summary) for this checkout, also in its AJAX updates.
	 *
	 * @param string $template      Found template.
	 * @param string $template_name Template name.
	 */
	public static function locate_template( $template, $template_name ) {
		if ( ! self::active() && ! self::from_our_form() ) {
			return $template;
		}
		if ( 'checkout/review-order.php' === $template_name ) {
			return Template::locate( 'checkout/review-order' );
		}
		// The theme's copies of WooCommerce's checkout templates (yourtheme/woocommerce/checkout/…)
		// are left out: themes change their markup for their own layout, which breaks this one.
		if ( is_string( $template ) && self::from_theme_dir( $template ) && preg_match( '#^(checkout|global)/#', (string) $template_name ) ) {
			$own = WC()->plugin_path() . '/templates/' . $template_name;

			/**
			 * Filters whether the theme's copy of a WooCommerce template is used on Aiolos Checkout's page.
			 *
			 * @since 1.4.0
			 *
			 * @param bool   $allowed       Whether to keep the theme's copy (default false).
			 * @param string $template_name Template name, such as checkout/payment.php.
			 */
			if ( file_exists( $own ) && ! apply_filters( 'aiolos_theme_template_allowed', false, $template_name ) ) {
				return $own;
			}
		}
		return $template;
	}

	/**
	 * Whether a file is part of the active theme (or its parent).
	 *
	 * @param string $file Path.
	 */
	public static function from_theme_dir( string $file ): bool {
		$file = wp_normalize_path( $file );
		foreach ( array_unique( array( get_template_directory(), get_stylesheet_directory() ) ) as $dir ) {
			if ( '' !== $file && 0 === strpos( $file, trailingslashit( wp_normalize_path( $dir ) ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Extra fragments for update_order_review.
	 *
	 * @param array $fragments Fragments.
	 */
	public static function fragments( $fragments ) {
		if ( ! self::from_our_form() ) {
			return $fragments;
		}
		$fragments                          = (array) $fragments;
		$fragments['.acw-shipping-methods'] = Template::capture( 'checkout/shipping-methods' );
		$fragments['.acw-mobile-total']     = '<span class="acw-mobile-total">' . wp_kses_post( WC()->cart->get_total() ) . '</span>';
		return $fragments;
	}

	/**
	 * Billing "same as shipping": the shipping address is the billing address. The fields are also
	 * copied in the browser (so gateways reading the form see them); this is the server's copy.
	 *
	 * @param array $data Posted data.
	 */
	public static function billing_same_as_shipping( $data ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- runs inside WC_Checkout::process_checkout(), after its nonce check.
		if ( ! is_array( $data ) || ! isset( $_POST[ self::FLAG ] ) ) {
			return $data;
		}
		// One phone number is asked: it is the shipping phone too.
		if ( array_key_exists( 'shipping_phone', $data ) && '' === (string) $data['shipping_phone'] && ! empty( $data['billing_phone'] ) ) {
			$data['shipping_phone'] = $data['billing_phone'];
		}
		if ( ! isset( $_POST['aiolos_billing_same'] ) || '1' !== $_POST['aiolos_billing_same'] ) {
			return $data;
		}
		// phpcs:enable
		if ( empty( $data['ship_to_different_address'] ) ) {
			return $data;
		}
		foreach ( self::shared_address_keys() as $key ) {
			if ( array_key_exists( 'shipping_' . $key, $data ) ) {
				$data[ 'billing_' . $key ] = $data[ 'shipping_' . $key ];
			}
		}
		return $data;
	}

	/**
	 * Address keys that exist for both billing and shipping (first_name, country, ...).
	 *
	 * @return string[]
	 */
	public static function shared_address_keys(): array {
		$fields  = WC()->checkout()->get_checkout_fields();
		$billing = array_keys( (array) ( $fields['billing'] ?? array() ) );
		$keys    = array();
		foreach ( array_keys( (array) ( $fields['shipping'] ?? array() ) ) as $key ) {
			$short = substr( $key, strlen( 'shipping_' ) );
			if ( in_array( 'billing_' . $short, $billing, true ) && ! in_array( $short, array( 'email', 'phone' ), true ) ) {
				$keys[] = $short;
			}
		}
		return $keys;
	}

	/**
	 * Placeholders and options of the checkout fields on this checkout.
	 *
	 * @param array $fields Checkout fields.
	 */
	public static function checkout_fields( $fields ) {
		if ( ! self::active() || ! is_array( $fields ) ) {
			return $fields;
		}
		if ( Settings::enabled( 'hide_company' ) ) {
			unset( $fields['billing']['billing_company'], $fields['shipping']['shipping_company'] );
		}
		$placeholders = array(
			'billing_email'      => __( 'you@example.com', 'aiolos-checkout-for-woocommerce' ),
			'billing_phone'      => __( 'For delivery updates only', 'aiolos-checkout-for-woocommerce' ),
			'billing_address_1'  => __( 'Street and number', 'aiolos-checkout-for-woocommerce' ),
			'shipping_address_1' => __( 'Street and number', 'aiolos-checkout-for-woocommerce' ),
		);
		foreach ( $fields as $group => $group_fields ) {
			foreach ( (array) $group_fields as $key => $field ) {
				if ( isset( $placeholders[ $key ] ) && empty( $field['placeholder'] ) ) {
					$fields[ $group ][ $key ]['placeholder'] = $placeholders[ $key ];
				}
			}
		}
		if ( isset( $fields['billing']['billing_email'] ) ) {
			$fields['billing']['billing_email']['autocomplete'] = 'email';
		}
		return $fields;
	}

	/**
	 * Postcode before city, side by side.
	 *
	 * @param array $fields Default address fields.
	 */
	public static function address_fields( $fields ) {
		if ( ! is_array( $fields ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return $fields;
		}
		if ( isset( $fields['postcode'], $fields['city'] ) ) {
			$fields['postcode']['priority'] = 65;
			$fields['postcode']['class']    = array_values( array_diff( (array) ( $fields['postcode']['class'] ?? array() ), array( 'form-row-wide' ) ) );
			$fields['postcode']['class'][]  = 'form-row-first';
			$fields['city']['class']        = array_values( array_diff( (array) ( $fields['city']['class'] ?? array() ), array( 'form-row-wide' ) ) );
			$fields['city']['class'][]      = 'form-row-last';
		}
		return $fields;
	}

	/**
	 * Marks text-like fields for the inset label style.
	 *
	 * @param array  $args  Field arguments.
	 * @param string $key   Field key.
	 * @param mixed  $value Value.
	 */
	public static function field_args( $args, $key, $value ) {
		unset( $value );
		if ( ! self::$active || ! is_array( $args ) ) {
			return $args;
		}
		$inset = array( 'text', 'email', 'tel', 'password', 'number', 'select', 'country', 'state', 'textarea', 'date', 'datetime-local', 'time', 'month', 'week', 'url', 'search' );
		if ( in_array( $args['type'] ?? 'text', $inset, true ) ) {
			$args['class']   = (array) ( $args['class'] ?? array() );
			$args['class'][] = 'acw-inset';
		}
		if ( Settings::enabled( 'address_2_collapsed' ) && in_array( $key, array( 'billing_address_2', 'shipping_address_2' ), true ) ) {
			$args['class']   = (array) ( $args['class'] ?? array() );
			$args['class'][] = 'acw-address-2';
			if ( empty( $args['label'] ) || ( ! empty( $args['label_class'] ) && in_array( 'screen-reader-text', (array) $args['label_class'], true ) ) ) {
				$args['label']       = __( 'Apartment, suite, floor', 'aiolos-checkout-for-woocommerce' );
				$args['label_class'] = array();
			}
		}
		return $args;
	}

	/**
	 * Prints a group of checkout fields.
	 *
	 * @param string   $group   billing, shipping, account or order.
	 * @param string[] $include Only these keys (empty: all).
	 * @param string[] $exclude Not these keys.
	 */
	public static function render_fields( string $group, array $include = array(), array $exclude = array() ): void {
		$checkout = WC()->checkout();
		foreach ( (array) $checkout->get_checkout_fields( $group ) as $key => $field ) {
			if ( ( $include && ! in_array( $key, $include, true ) ) || in_array( $key, $exclude, true ) ) {
				continue;
			}
			woocommerce_form_field( $key, $field, $checkout->get_value( $key ) );
		}
	}

	/**
	 * Billing keys that are part of the address (shown only when billing differs from shipping).
	 *
	 * @return string[]
	 */
	public static function billing_address_keys(): array {
		return array_map(
			static function ( $key ) {
				return 'billing_' . $key;
			},
			self::shared_address_keys()
		);
	}

	/**
	 * Billing fields that are not part of the address and not contact (VAT number, invoice type…):
	 * in shipping mode they are asked on the Details step so they are never hidden.
	 *
	 * @return string[]
	 */
	public static function billing_extra_keys(): array {
		$fields = (array) WC()->checkout()->get_checkout_fields( 'billing' );
		return array_values( array_diff( array_keys( $fields ), self::billing_address_keys(), array( 'billing_email', 'billing_phone' ) ) );
	}

	/**
	 * Whether billing starts as "same as shipping": yes, unless the customer has a saved billing
	 * address that differs from the shipping one.
	 */
	public static function billing_starts_same(): bool {
		$checkout = WC()->checkout();
		foreach ( array( 'address_1', 'postcode', 'country' ) as $key ) {
			$billing  = (string) $checkout->get_value( 'billing_' . $key );
			$shipping = (string) $checkout->get_value( 'shipping_' . $key );
			if ( '' !== $billing && '' !== $shipping && $billing !== $shipping ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The tags and attributes the logo may contain, for wp_kses() when it is printed: the
	 * responsive image WordPress builds, or the site name.
	 *
	 * @return array
	 */
	public static function logo_allowed_html(): array {
		return array(
			'img'  => array(
				'src'           => true,
				'srcset'        => true,
				'sizes'         => true,
				'alt'           => true,
				'class'         => true,
				'width'         => true,
				'height'        => true,
				'loading'       => true,
				'decoding'      => true,
				'fetchpriority' => true,
			),
			'span' => array(
				'class'       => true,
				'aria-hidden' => true,
			),
		);
	}

	/**
	 * The logo, the site logo, or the site name.
	 *
	 * @param bool $own False to skip the logo chosen in the Design settings.
	 */
	public static function logo_html( bool $own = true ): string {
		$id   = $own ? absint( Settings::get( 'logo_id' ) ) : 0;
		$id   = $id ? $id : absint( get_theme_mod( 'custom_logo' ) );
		$name = get_bloginfo( 'name' );
		if ( $id ) {
			$image = wp_get_attachment_image(
				$id,
				'medium',
				false,
				array(
					'class' => 'acw-logo__img',
					'alt'   => $name,
				)
			);
			if ( $image ) {
				return $image;
			}
		}
		return '<span class="acw-logo__mark" aria-hidden="true"></span><span class="acw-logo__name">' . esc_html( $name ) . '</span>';
	}
}

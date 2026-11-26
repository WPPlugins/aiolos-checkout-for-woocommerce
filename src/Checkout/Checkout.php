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
		// Plugins that swap WooCommerce templates after us (shipping and delivery plugins do) must not
		// put WooCommerce's summary table, with a second set of shipping choices, in our summary.
		add_filter( 'wc_get_template', array( self::class, 'own_review_template' ), PHP_INT_MAX, 2 );
		// The same for the other templates of the checkout form: WooCommerce's markup, which gateways expect.
		add_filter( 'wc_get_template', array( self::class, 'lock_templates' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_update_order_review_fragments', array( self::class, 'fragments' ) );
		// Last: our summary, shipping and payment parts are not replaced by other plugins' copies.
		add_filter( 'woocommerce_update_order_review_fragments', array( self::class, 'lock_fragments' ), PHP_INT_MAX );
		add_action( 'template_redirect', array( self::class, 'maybe_skip_cart' ), 5 );
		add_filter( 'woocommerce_countries_allowed_countries', array( self::class, 'highlight_countries' ), 1000 );
		add_filter( 'woocommerce_countries_shipping_countries', array( self::class, 'highlight_countries' ), 1000 );
		add_action( 'woocommerce_review_order_before_submit', array( self::class, 'place_order_total' ), 1000 );
		add_action( 'woocommerce_review_order_before_submit', array( self::class, 'slot_before_place_order' ), 5 );
		add_action( 'woocommerce_review_order_after_submit', array( self::class, 'slot_after_place_order' ), 5 );
		add_action( 'woocommerce_review_order_before_cart_contents', array( self::class, 'check_free_order_state' ), 1 );
		add_filter( 'woocommerce_checkout_posted_data', array( self::class, 'billing_same_as_shipping' ) );
		add_filter( 'woocommerce_checkout_fields', array( self::class, 'checkout_fields' ), 1000 );
		add_filter( 'woocommerce_default_address_fields', array( self::class, 'address_fields' ), 1000 );
		add_filter( 'woocommerce_form_field_args', array( self::class, 'field_args' ), 1000, 3 );
		add_action( 'wc_ajax_aiolos_co_item', array( self::class, 'ajax_item' ) );
		add_action( 'wc_ajax_aiolos_email_check', array( self::class, 'ajax_email_check' ) );
		add_action( 'wc_ajax_aiolos_fresh_nonce', array( self::class, 'ajax_fresh_nonce' ) );
		add_action( 'wc_ajax_aiolos_postcode', array( self::class, 'ajax_postcode' ) );
		Shipping::init();
		OrderPay::init();
		Address::init();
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
					self::page_changes();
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
		self::begin_ajax();
		if ( ! check_ajax_referer( self::NONCE, 'security', false ) || ! Settings::enabled( 'checkout_edit_cart' ) ) {
			self::send_json( false, array( 'message' => __( 'Your session expired. Please refresh the page.', 'aiolos-checkout-for-woocommerce' ) ), 403 );
		}
		$key = isset( $_POST['key'] ) && is_string( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		// Decimal quantities (sold by weight or length) stay as sent; CartItem snaps them to the item's rules.
		$qty    = isset( $_POST['quantity'] ) && is_scalar( $_POST['quantity'] ) && is_numeric( $_POST['quantity'] ) ? max( 0.0, (float) $_POST['quantity'] ) : 0.0;
		$result = CartItem::set_quantity( $key, $qty );
		WC()->cart->calculate_totals();
		self::send_json(
			true,
			array(
				'errors'  => $result['errors'],
				'missing' => $result['missing'],
				'empty'   => WC()->cart->is_empty(),
			)
		);
	}

	/**
	 * Level of the output buffer opened for this AJAX request.
	 *
	 * @var int
	 */
	private static $ajax_level = 0;

	/**
	 * Starts an AJAX answer: whatever other code prints meanwhile (notices, warnings, stray HTML of
	 * hooks) is caught, so the JSON stays readable.
	 */
	private static function begin_ajax(): void {
		ob_start();
		self::$ajax_level = ob_get_level();
	}

	/**
	 * Sends a JSON answer, dropping what was printed since begin_ajax().
	 *
	 * @param bool  $success Success or error.
	 * @param array $data    Data.
	 * @param int   $status  HTTP status.
	 */
	private static function send_json( bool $success, array $data, int $status = 200 ): void {
		while ( self::$ajax_level > 0 && ob_get_level() >= self::$ajax_level ) {
			ob_end_clean();
		}
		if ( $success ) {
			wp_send_json_success( $data, $status );
		}
		wp_send_json_error( $data, $status );
	}

	/**
	 * Checks a postcode for a country with WooCommerce's rules (the checkout asks before leaving the
	 * first step, for countries its own quick check does not know).
	 */
	public static function ajax_postcode(): void {
		self::begin_ajax();
		$valid = true;
		$value = '';
		if ( check_ajax_referer( self::NONCE, 'security', false ) ) {
			$country  = isset( $_POST['country'] ) && is_string( $_POST['country'] ) ? strtoupper( substr( sanitize_key( wp_unslash( $_POST['country'] ) ), 0, 2 ) ) : '';
			$postcode = isset( $_POST['postcode'] ) && is_string( $_POST['postcode'] ) ? substr( sanitize_text_field( wp_unslash( $_POST['postcode'] ) ), 0, 20 ) : '';
			if ( '' !== $country && '' !== $postcode && class_exists( '\WC_Validation' ) ) {
				$value = wc_format_postcode( $postcode, $country );
				$valid = (bool) \WC_Validation::is_postcode( $value, $country );
			}
		}
		self::send_json(
			true,
			array(
				'valid'     => $valid,
				'formatted' => $value,
			)
		);
	}

	/**
	 * A new checkout nonce for this visitor: a page left open past its nonce's life (or the
	 * session's) asks for one instead of failing. It is what reloading the checkout would give.
	 */
	public static function ajax_fresh_nonce(): void {
		self::begin_ajax();
		self::send_json( true, array( 'nonce' => wp_create_nonce( self::NONCE ) ) );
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
		self::begin_ajax();
		$exists = false;
		if ( check_ajax_referer( self::NONCE, 'security', false ) && self::login_offer_enabled() ) {
			$email = isset( $_POST['email'] ) && is_string( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
			if ( is_email( $email ) && self::within_lookup_limit() ) {
				$exists = (bool) email_exists( $email );
			}
		}
		self::send_json( true, array( 'exists' => $exists ) );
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
		if ( is_customize_preview() || ! WC()->cart || WC()->cart->is_empty() || ! self::is_checkout_page() ) {
			return false;
		}
		if ( Settings::enabled( 'checkout_admins_only' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		if ( self::embedded_checkout_gateway_chosen() || self::bypassed() ) {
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
	 * Whether this is WooCommerce's own checkout page (is_checkout() is also true on pages that
	 * plugins turn into checkouts: One Page Checkout products, CartFlows and FunnelKit steps;
	 * those keep their own layout).
	 */
	public static function is_checkout_page(): bool {
		$page = (int) wc_get_page_id( 'checkout' );
		$is   = $page > 0 && ( (int) get_queried_object_id() === $page || is_page( $page ) );

		/**
		 * Filters whether this request is the shop's checkout page, for Aiolos Checkout.
		 *
		 * @since 1.6.0
		 *
		 * @param bool $is Whether it is.
		 */
		return (bool) apply_filters( 'aiolos_is_checkout_page', $is );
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
		self::without_checkout_block();
		// As on WooCommerce's own checkout: totals, fees and shipping plugins test this constant.
		wc_maybe_define_constant( 'WOOCOMMERCE_CHECKOUT', true );
		add_action( 'wp_head', array( self::class, 'ensure_title' ), 1 );
		add_action(
			'wp_head',
			static function () {
				self::print_custom_scripts( 'scripts_head' );
			},
			99
		);
		add_action(
			'wp_footer',
			static function () {
				self::print_custom_scripts( 'scripts_footer' );
			},
			99
		);
		// Payment gateways enqueue their scripts when they are loaded: before wp_head, not during the payment section.
		WC()->payment_gateways()->get_available_payment_gateways();
		WC()->shipping();

		add_filter( 'show_admin_bar', '__return_false' );
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ), 20 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'dedupe_select2' ), PHP_INT_MAX );
		add_action( 'wp_print_footer_scripts', array( self::class, 'dedupe_select2' ), 1 );
		if ( Settings::enabled( 'remove_theme_assets' ) ) {
			add_action( 'wp_enqueue_scripts', array( self::class, 'dequeue_theme_assets' ), PHP_INT_MAX );
			add_action( 'wp_head', array( self::class, 'dequeue_theme_assets' ), 1 );
			add_action( 'wp_print_styles', array( self::class, 'dequeue_theme_assets' ), PHP_INT_MAX );
			add_action( 'wp_print_footer_scripts', array( self::class, 'dequeue_theme_assets' ), 1 );
			// The theme's own output in the page's head and footer (inline styles, menus, popups), taken
			// off once more right before each runs, for callbacks added late.
			add_action( 'wp_head', array( self::class, 'isolate_page_hooks' ), -10000 );
			add_action( 'wp_footer', array( self::class, 'isolate_page_hooks' ), -10000 );
		}
	}

	/**
	 * Whether the shop manager chose to see WooCommerce's own checkout (the admin bar's "View
	 * without it"), when the Tools part that offers it is present.
	 */
	public static function bypassed(): bool {
		$bypass = array( '\AiolosCheckout\Tools\Bypass', 'active' );
		return is_callable( $bypass ) && (bool) call_user_func( $bypass );
	}

	/**
	 * A checkout page built with WooCommerce's Checkout block: for the plugins that look at the page
	 * (has_block() decides which scripts gateways load), it is the classic [woocommerce_checkout]
	 * page this checkout replaces.
	 */
	private static function without_checkout_block(): void {
		global $wp_query;
		$posts = array( $GLOBALS['post'] ?? null, get_queried_object() );
		if ( $wp_query instanceof \WP_Query ) {
			$posts[] = $wp_query->post;
			$posts   = array_merge( $posts, (array) $wp_query->posts );
		}
		foreach ( $posts as $post ) {
			if ( $post instanceof \WP_Post && false !== strpos( (string) $post->post_content, '<!-- wp:woocommerce/checkout' ) ) {
				$post->post_content = '[woocommerce_checkout]';
			}
		}
		// Any other parse of this request (templates, reusable blocks, has_block() on the page's id)
		// leaves the block out.
		add_filter(
			'block_parser_class',
			static function ( $class_name ) {
				return 'WP_Block_Parser' === $class_name ? NonCheckoutBlockParser::class : $class_name;
			}
		);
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
		// How the summary shows cart items (themes restyle them for their own cart).
		'woocommerce_cart_item_name',
		'woocommerce_cart_item_quantity',
		'woocommerce_checkout_cart_item_quantity',
		'woocommerce_cart_item_visible',
		'woocommerce_checkout_cart_item_visible',
		'woocommerce_cart_item_thumbnail',
		'woocommerce_cart_item_subtotal',
		'woocommerce_cart_item_price',
		'woocommerce_cart_item_remove_link',
		'woocommerce_cart_item_class',
		'woocommerce_get_item_data',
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
		$from_theme = array( self::class, 'callback_from_theme' );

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
					if ( call_user_func( $from_theme, $entry['function'] ) ) {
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
		// A product hidden with a blanket __return_false (a theme or snippet tidying its own cart)
		// still belongs in the order summary.
		remove_filter( 'woocommerce_checkout_cart_item_visible', '__return_false' );
		remove_filter( 'woocommerce_cart_item_visible', '__return_false' );
		// Blocksy's own switch for checkout plugins that bring their layout (it does the same for CheckoutWC).
		$GLOBALS['ct_skip_checkout'] = true;
	}

	/**
	 * Whether a hooked callback's code lives in the active theme (or its parent).
	 *
	 * @param mixed $callback Callback as stored in WP_Hook.
	 */
	public static function callback_from_theme( $callback ): bool {
		try {
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}
			if ( is_array( $callback ) && 2 === count( $callback ) && ( is_object( $callback[0] ) || is_string( $callback[0] ) ) ) {
				$reflection = new \ReflectionMethod( $callback[0], (string) $callback[1] );
			} elseif ( $callback instanceof \Closure || is_string( $callback ) ) {
				$reflection = new \ReflectionFunction( $callback );
			} elseif ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$reflection = new \ReflectionMethod( $callback, '__invoke' );
			} else {
				return false;
			}
		} catch ( \ReflectionException $e ) {
			return false;
		}
		return self::from_theme_dir( (string) $reflection->getFileName() );
	}

	/**
	 * The page's head, body opening and footer without the theme's output (its inline styles,
	 * header and menu markup, back-to-top buttons, popups), and without the Customizer's
	 * "Additional CSS" written for the theme's pages. Plugins keep theirs: analytics, chat, consent.
	 */
	public static function isolate_page_hooks(): void {
		global $wp_filter;

		/**
		 * Filters the page hooks the theme's code is taken off on Aiolos Checkout's page.
		 *
		 * @since 1.6.0
		 *
		 * @param string[] $hooks Hook names.
		 */
		$hooks = (array) apply_filters( 'aiolos_theme_isolated_page_hooks', array( 'wp_head', 'wp_body_open', 'wp_footer' ) );
		foreach ( $hooks as $hook ) {
			if ( ! is_string( $hook ) || empty( $wp_filter[ $hook ] ) || ! $wp_filter[ $hook ] instanceof \WP_Hook ) {
				continue;
			}
			foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $entry ) {
					/**
					 * Filters whether a theme callback stays on a page hook of the checkout (a theme
					 * option printing tracking code in the head, for example).
					 *
					 * @since 1.6.0
					 *
					 * @param bool   $keep     Whether to keep it (default false).
					 * @param string $hook     Hook name.
					 * @param mixed  $callback Callback.
					 */
					if ( self::callback_from_theme( $entry['function'] ) && ! apply_filters( 'aiolos_keep_theme_callback', false, $hook, $entry['function'] ) ) {
						// Still run, but only its scripts, noscripts and meta tags are printed:
						// tracking and analytics set in theme options keep working; the theme's
						// styles and markup stay off the page.
						$original = $entry['function'];
						remove_action( $hook, $original, $priority );
						add_action(
							$hook,
							static function () use ( $original ) {
								ob_start();
								try {
									call_user_func( $original );
								} finally {
									$output = (string) ob_get_clean();
								}
								echo self::scripts_only( $output ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the theme's own output, reduced to its script, noscript and meta tags.
							},
							$priority,
							0
						);
					}
				}
			}
		}

		/**
		 * Filters whether the Customizer's "Additional CSS" is printed on the checkout.
		 *
		 * @since 1.6.0
		 *
		 * @param bool $keep Whether to keep it (default false: it is written for the theme's pages).
		 */
		if ( ! apply_filters( 'aiolos_keep_custom_css', false ) ) {
			remove_action( 'wp_head', 'wp_custom_css_cb', 101 );
		}
	}

	/**
	 * A <title> for themes without "title-tag" support (their header.php, which prints it, is not
	 * used on this page).
	 */
	public static function ensure_title(): void {
		if ( ! current_theme_supports( 'title-tag' ) ) {
			echo '<title>' . esc_html( wp_get_document_title() ) . '</title>' . PHP_EOL;
		}
	}

	/**
	 * The <script>, <noscript> and <meta> tags of some HTML, nothing else.
	 *
	 * @param string $html HTML printed by a callback.
	 */
	public static function scripts_only( string $html ): string {
		if ( '' === trim( $html ) || ! preg_match_all( '#<script\b[^>]*>.*?</script\s*>|<noscript\b[^>]*>.*?</noscript\s*>|<meta\b[^>]*>#is', $html, $tags ) ) {
			return '';
		}
		return implode( "\n", $tags[0] ) . "\n";
	}

	/**
	 * The shop's own head and footer code (Checkout settings, "Scripts"), printed raw: only users
	 * allowed unfiltered HTML can save it.
	 *
	 * @param string $key scripts_head or scripts_footer.
	 */
	public static function print_custom_scripts( string $key ): void {
		$code = Settings::get( $key );
		if ( is_string( $code ) && '' !== trim( $code ) ) {
			echo "\n" . $code . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- code saved by a user with unfiltered_html, printed as written (analytics, pixels).
		}
	}

	/**
	 * Changes to WooCommerce's own output on this checkout, on the page and in its AJAX refreshes.
	 */
	public static function page_changes(): void {
		// The terms open in a window over the checkout (see the footer) instead of below the box.
		remove_action( 'woocommerce_checkout_terms_and_conditions', 'wc_terms_and_conditions_page_content', 30 );
	}

	/**
	 * Fires a checkout section hook (woocommerce_checkout_billing, woocommerce_checkout_shipping)
	 * for what other plugins add to it, without WooCommerce's own form, which this page prints
	 * in its own places.
	 *
	 * @param string $hook woocommerce_checkout_billing or woocommerce_checkout_shipping.
	 */
	public static function fire_section_hook( string $hook ): void {
		global $wp_filter;
		if ( ! in_array( $hook, array( 'woocommerce_checkout_billing', 'woocommerce_checkout_shipping' ), true ) ) {
			return;
		}
		$own     = 'woocommerce_checkout_billing' === $hook ? 'checkout_form_billing' : 'checkout_form_shipping';
		$removed = array();
		if ( ! empty( $wp_filter[ $hook ] ) && $wp_filter[ $hook ] instanceof \WP_Hook ) {
			foreach ( $wp_filter[ $hook ]->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $entry ) {
					$function = $entry['function'];
					if ( is_array( $function ) && isset( $function[1] ) && $own === $function[1] ) {
						remove_action( $hook, $function, $priority );
						$removed[] = array( $function, $priority, (int) $entry['accepted_args'] );
					}
				}
			}
		}
		do_action( $hook ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- WooCommerce's own hook.
		foreach ( $removed as $callback ) {
			add_action( $hook, $callback[0], $callback[1], $callback[2] );
		}
	}

	/**
	 * Prints the checkout as the whole page.
	 */
	public static function maybe_take_over(): void {
		if ( ! self::$active ) {
			return;
		}

		self::isolate_from_theme();
		self::page_changes();
		if ( Settings::enabled( 'remove_theme_assets' ) ) {
			self::isolate_page_hooks();
		}

		// The coupon form (our summary has its own field) and the review table (printed in the
		// summary) leave the classic spots; WooCommerce's login form and notices stay.
		remove_action( 'woocommerce_before_checkout_form', 'woocommerce_checkout_coupon_form', 10 );
		remove_action( 'woocommerce_checkout_order_review', 'woocommerce_order_review', 10 );

		// As WC_Shortcode_Checkout::checkout(). What this action prints (WooCommerce 11.3 prints the
		// notices so far on it) goes inside the page, where the notices go: printed here, it would
		// come before <!DOCTYPE html> and the browser would draw the checkout in quirks mode.
		ob_start();
		do_action( 'woocommerce_before_checkout_form_cart_notices' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		$early = (string) ob_get_clean();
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
				'notices'     => $early,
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
		// The country and state dropdowns are WooCommerce's selectWoo: its stylesheet under our own
		// handle, so a site or optimizer that removes "select2" does not take it away (checkout.css
		// also hides the plain select by itself). Not a dependency: without it our stylesheet still loads.
		wp_enqueue_style( 'aiolos-select2', WC()->plugin_url() . '/assets/css/select2.css', array(), defined( 'WC_VERSION' ) ? WC_VERSION : AIOLOS_CHECKOUT_VERSION );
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
				'summaryLabel'  => (string) Settings::get( 'mobile_summary_label' ),
				'persist'       => Settings::enabled( 'field_persistence' ),
				'persistSkip'   => self::persist_excluded(),
				'cartHash'      => WC()->cart ? (string) WC()->cart->get_cart_hash() : '',
				'postcodes'     => Settings::enabled( 'postcode_validation' ),
				'phones'        => Settings::enabled( 'phone_validation' ),
				'phoneRules'    => self::phone_rules(),
				'postcodeRules' => self::postcode_rules(),
				'skipShipping'  => Settings::enabled( 'skip_single_shipping_step' ),
				'debug'         => (bool) apply_filters( 'aiolos_debug_log_enabled', Settings::enabled( 'debug_log' ) ), // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- documented in Tools\Log.
				'i18n'          => array(
					'refreshFailed' => __( 'We could not refresh your order totals.', 'aiolos-checkout-for-woocommerce' ),
					'retry'         => __( 'Try again', 'aiolos-checkout-for-woocommerce' ),
					'postcode'      => __( 'Check the postcode: it does not fit this country.', 'aiolos-checkout-for-woocommerce' ),
					'phone'         => __( 'Check the phone number: it looks incomplete.', 'aiolos-checkout-for-woocommerce' ),
					/* translators: %s: country name */
					'phoneCountry'  => __( 'Check the phone number: it does not look like a phone number in %s.', 'aiolos-checkout-for-woocommerce' ),
					'orderFailed'   => __( 'We could not confirm your order. Please check your email or your bank before trying again, so you are not charged twice.', 'aiolos-checkout-for-woocommerce' ),
					'processing'    => __( 'Placing your order…', 'aiolos-checkout-for-woocommerce' ),
					'errorSummary'  => __( 'Please check the highlighted fields.', 'aiolos-checkout-for-woocommerce' ),
					'close'         => __( 'Close', 'aiolos-checkout-for-woocommerce' ),
					'required'      => __( 'Enter this to continue.', 'aiolos-checkout-for-woocommerce' ),
					'email'         => __( 'Enter a valid email address.', 'aiolos-checkout-for-woocommerce' ),
					'notEmail'      => self::name_not_email_message(),
					'couponEmpty'   => __( 'Enter a discount code.', 'aiolos-checkout-for-woocommerce' ),
					'showSummary'   => __( 'Show order summary', 'aiolos-checkout-for-woocommerce' ),
					'hideSummary'   => __( 'Hide order summary', 'aiolos-checkout-for-woocommerce' ),
					'noShipping'    => __( 'Choose a shipping method to continue.', 'aiolos-checkout-for-woocommerce' ),
					'pickup'        => __( 'Choose a pickup point for this shipping method to continue.', 'aiolos-checkout-for-woocommerce' ),
					/* translators: %s: suggested email address */
					'didYouMean'    => __( 'Did you mean %s?', 'aiolos-checkout-for-woocommerce' ),
					'welcomeBack'   => __( 'Welcome back! Log in for a faster checkout.', 'aiolos-checkout-for-woocommerce' ),
					'logIn'         => __( 'Log in', 'aiolos-checkout-for-woocommerce' ),
					'error'         => __( 'Something went wrong. Please try again.', 'aiolos-checkout-for-woocommerce' ),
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
		// Optional colors: empty follows the stylesheet's fallbacks (derived from the colors above).
		$optional = array(
			'color_button_hover' => '--acw-primary-hover',
			'color_secondary'    => '--acw-secondary',
			'color_qty_bubble'   => '--acw-bubble',
			'color_summary_bg'   => '--acw-summary-bg',
		);
		foreach ( $optional as $key => $name ) {
			$color = sanitize_hex_color( (string) Settings::get( $key ) );
			if ( $color ) {
				$vars[ $name ] = $color;
			}
		}
		// Text on the colored ones stays readable whatever color is chosen.
		$on_color = array(
			'--acw-secondary' => '--acw-secondary-text',
			'--acw-bubble'    => '--acw-bubble-text',
		);
		foreach ( $on_color as $name => $text ) {
			if ( isset( $vars[ $name ] ) ) {
				$vars[ $text ] = self::is_dark( $vars[ $name ] ) ? '#ffffff' : '#111827';
			}
		}
		// Dark backgrounds with dark text chosen (or light on light): the text follows the background.
		if ( self::is_dark( $vars['--acw-bg'] ) === self::is_dark( $vars['--acw-text'] ) ) {
			$dark                      = self::is_dark( $vars['--acw-bg'] );
			$vars['--acw-text']        = $dark ? '#f3f4f6' : '#111827';
			$vars['--acw-muted']       = $dark ? '#a1a1aa' : '#6b7280';
			$vars['--acw-header-text'] = self::is_dark( $vars['--acw-header-bg'] ) ? '#ffffff' : '#111827';
		}
		// The shop's own choices for the remaining colors (empty: derived above or in the stylesheet).
		$more = array(
			'color_summary_text'      => '--acw-summary-text',
			'color_summary_link'      => '--acw-summary-link',
			'color_mobile_bar_bg'     => '--acw-mobile-bar-bg',
			'color_bubble_text'       => '--acw-bubble-text',
			'color_button_hover_text' => '--acw-btn-hover-text',
			'color_secondary_text'    => '--acw-secondary-text',
			'color_secondary_hover'   => '--acw-secondary-hover',
			'color_header_text'       => '--acw-header-text',
			'color_footer_bg'         => '--acw-footer-bg',
			'color_footer_text'       => '--acw-footer-text',
		);
		foreach ( $more as $key => $name ) {
			$color = sanitize_hex_color( (string) Settings::get( $key ) );
			if ( $color ) {
				$vars[ $name ] = $color;
			}
		}
		$vars['--acw-logo-margin'] = absint( Settings::get( 'logo_margin' ) ) . 'px';
		// Fields keep text readable on their own background.
		$vars['--acw-field-text'] = self::is_dark( $vars['--acw-field'] ) === self::is_dark( $vars['--acw-text'] ) ? ( self::is_dark( $vars['--acw-field'] ) ? '#f3f4f6' : '#111827' ) : $vars['--acw-text'];
		// The summary box on its own background (or the surface color).
		$summary_bg = $vars['--acw-summary-bg'] ?? $vars['--acw-surface'];
		if ( self::is_dark( $summary_bg ) !== self::is_dark( $vars['--acw-bg'] ) ) {
			$vars['--acw-summary-text']  = $vars['--acw-summary-text'] ?? ( self::is_dark( $summary_bg ) ? '#f3f4f6' : '#111827' );
			$vars['--acw-summary-muted'] = self::is_dark( $summary_bg ) ? '#cbd5e1' : '#6b7280';
			$vars['--acw-summary-line']  = self::is_dark( $summary_bg ) ? '#ffffff2e' : '#1118271f';
		}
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
	 * WCAG contrast ratio of two hex colors (1 to 21).
	 *
	 * @param string $a Color.
	 * @param string $b Color.
	 */
	public static function contrast( string $a, string $b ): float {
		$luminance = static function ( string $hex ): float {
			$hex = ltrim( $hex, '#' );
			if ( 3 === strlen( $hex ) ) {
				$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
			}
			if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
				return 1.0;
			}
			$channels = array_map(
				static function ( $part ) {
					$c = hexdec( $part ) / 255;
					return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
				},
				str_split( $hex, 2 )
			);
			return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
		};
		$one       = $luminance( $a );
		$two       = $luminance( $b );
		return ( max( $one, $two ) + 0.05 ) / ( min( $one, $two ) + 0.05 );
	}

	/**
	 * The Design tab's readability check: pairs of colors below WCAG's 4.5:1 for text.
	 *
	 * @param string $name  Input name (unused: nothing is saved).
	 * @param mixed  $value Unused.
	 */
	public static function render_contrast( string $name, $value ): void {
		unset( $name, $value );
		$color = static function ( string $key, string $fallback = '' ): string {
			$value = sanitize_hex_color( (string) Settings::get( $key ) );
			return $value ? $value : $fallback;
		};
		$pairs = array(
			array( __( 'Button text on the primary color', 'aiolos-checkout-for-woocommerce' ), $color( 'color_button_text', '#ffffff' ), $color( 'color_primary', '#2b4bff' ) ),
			array( __( 'Text on the page background', 'aiolos-checkout-for-woocommerce' ), $color( 'color_text', '#111827' ), $color( 'color_bg', '#ffffff' ) ),
			array( __( 'Secondary text on the page background', 'aiolos-checkout-for-woocommerce' ), $color( 'color_muted', '#6b7280' ), $color( 'color_bg', '#ffffff' ) ),
			array( __( 'Header text on the header', 'aiolos-checkout-for-woocommerce' ), $color( 'color_header_text', self::is_dark( $color( 'color_header_bg', '#ffffff' ) ) ? '#ffffff' : $color( 'color_text', '#111827' ) ), $color( 'color_header_bg', '#ffffff' ) ),
			array( __( 'Summary text on the summary', 'aiolos-checkout-for-woocommerce' ), $color( 'color_summary_text', $color( 'color_text', '#111827' ) ), $color( 'color_summary_bg', $color( 'color_surface', '#f4f5f7' ) ) ),
			array( __( 'Footer text on the footer', 'aiolos-checkout-for-woocommerce' ), $color( 'color_footer_text', $color( 'color_muted', '#6b7280' ) ), $color( 'color_footer_bg', $color( 'color_bg', '#ffffff' ) ) ),
		);
		$low   = array();
		foreach ( $pairs as $pair ) {
			$ratio = self::contrast( $pair[1], $pair[2] );
			if ( $ratio < 4.5 ) {
				$low[] = sprintf( '%s: %s:1', $pair[0], number_format_i18n( $ratio, 1 ) );
			}
		}
		if ( ! $low ) {
			echo '<p class="description">' . esc_html__( 'All text colors are easy to read on their backgrounds (WCAG AA, 4.5:1 or more).', 'aiolos-checkout-for-woocommerce' ) . '</p>';
			return;
		}
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Some text may be hard to read (WCAG AA asks for 4.5:1 or more):', 'aiolos-checkout-for-woocommerce' ) . '</p><ul>';
		foreach ( $low as $line ) {
			echo '<li>' . esc_html( $line ) . '</li>';
		}
		echo '</ul></div>';
	}

	/**
	 * A content slot: an action at a fixed place of the page, for text, banners or code of the
	 * shop or of other plugins, without template changes.
	 *
	 * Slots: header, before_main, after_main, before_details, after_details, before_shipping,
	 * after_shipping, before_payment, after_payment, summary_top, summary_bottom,
	 * before_place_order, after_place_order, footer. Hook `aiolos_slot_{name}`.
	 *
	 * @param string $name Slot name.
	 */
	public static function slot( string $name ): void {
		$name = sanitize_key( $name );
		if ( '' === $name ) {
			return;
		}

		/**
		 * Fires at a content slot of the checkout (see Checkout::slot() for the list).
		 *
		 * @since 1.6.0
		 */
		do_action( "aiolos_slot_{$name}" );
	}

	/**
	 * Slots around "Place order" (inside WooCommerce's payment section, refreshed with it).
	 */
	public static function slot_before_place_order(): void {
		if ( self::active() ) {
			self::slot( 'before_place_order' );
		}
	}

	/**
	 * Slot under "Place order".
	 */
	public static function slot_after_place_order(): void {
		if ( self::active() ) {
			self::slot( 'after_place_order' );
		}
	}

	/**
	 * Whether the totals are estimates: prices without tax, taxes on, and no address entered yet
	 * (the tax depends on it; US and Canadian shops).
	 */
	public static function totals_estimated(): bool {
		$cart     = WC()->cart;
		$customer = WC()->customer;
		if ( ! $cart || ! wc_tax_enabled() || $cart->display_prices_including_tax() ) {
			return false;
		}
		return ! $customer || ( '' === (string) $customer->get_shipping_postcode() && '' === (string) $customer->get_billing_postcode() && '' === (string) $customer->get_shipping_state() );
	}

	/**
	 * Phone number rules by country, for the check in the browser: calling code, the trunk prefix
	 * dialled at home (0 in most of Europe), the lengths of the national number without it, and a
	 * pattern only where it is certain. A number of a known country that fits none of these is
	 * refused; anything else only gets a hint.
	 *
	 * @return array<string,array{cc:string,trunk:string,len:int[],pattern?:string}>
	 */
	public static function phone_rules(): array {
		$rule  = static function ( string $cc, string $trunk, array $len, string $pattern = '' ): array {
			$out = array(
				'cc'    => $cc,
				'trunk' => $trunk,
				'len'   => $len,
			);
			if ( '' !== $pattern ) {
				$out['pattern'] = $pattern;
			}
			return $out;
		};
		$rules = array(
			'AT' => $rule( '43', '0', range( 4, 13 ) ),
			'BE' => $rule( '32', '0', array( 8, 9 ) ),
			'BG' => $rule( '359', '0', array( 7, 8, 9 ) ),
			'HR' => $rule( '385', '0', array( 8, 9 ) ),
			'CY' => $rule( '357', '', array( 8 ), '^[279]' ),
			'CZ' => $rule( '420', '', array( 9 ) ),
			'DK' => $rule( '45', '', array( 8 ) ),
			'EE' => $rule( '372', '', array( 7, 8 ) ),
			'FI' => $rule( '358', '0', range( 5, 12 ) ),
			'FR' => $rule( '33', '0', array( 9 ), '^[1-9]' ),
			'DE' => $rule( '49', '0', range( 6, 13 ) ),
			'GR' => $rule( '30', '', array( 10 ), '^(2|69)' ),
			'HU' => $rule( '36', '06', array( 8, 9 ) ),
			'IE' => $rule( '353', '0', array( 7, 8, 9 ) ),
			'IT' => $rule( '39', '', range( 6, 11 ) ),
			'LV' => $rule( '371', '', array( 8 ) ),
			'LT' => $rule( '370', '8', array( 8 ) ),
			'LU' => $rule( '352', '', range( 4, 11 ) ),
			'MT' => $rule( '356', '', array( 8 ) ),
			'NL' => $rule( '31', '0', array( 9 ) ),
			'PL' => $rule( '48', '', array( 9 ) ),
			'PT' => $rule( '351', '', array( 9 ) ),
			'RO' => $rule( '40', '0', array( 9 ) ),
			'SK' => $rule( '421', '0', array( 9 ) ),
			'SI' => $rule( '386', '0', array( 8 ) ),
			'ES' => $rule( '34', '', array( 9 ), '^[6-9]' ),
			'SE' => $rule( '46', '0', range( 7, 9 ) ),
			'IS' => $rule( '354', '', array( 7 ) ),
			'LI' => $rule( '423', '', array( 7 ) ),
			'NO' => $rule( '47', '', array( 8 ) ),
			'CH' => $rule( '41', '0', array( 9 ) ),
			'GB' => $rule( '44', '0', array( 9, 10 ) ),
			'US' => $rule( '1', '1', array( 10 ), '^[2-9][0-9]{2}[2-9]' ),
			'CA' => $rule( '1', '1', array( 10 ), '^[2-9][0-9]{2}[2-9]' ),
			'AU' => $rule( '61', '0', array( 9 ), '^[2-478]' ),
			'NZ' => $rule( '64', '0', array( 8, 9, 10 ) ),
		);

		/**
		 * Filters the phone number rules of the checkout's check: country => [ cc (calling code),
		 * trunk (prefix dialled at home, '' for none), len (national number lengths), pattern
		 * (optional regular expression the national number must match) ].
		 *
		 * @since 1.6.0
		 *
		 * @param array $rules Rules.
		 */
		return (array) apply_filters( 'aiolos_phone_rules', $rules );
	}

	/**
	 * Postcode formats by country (regular expressions, tested on the postcode in capitals with
	 * single spaces, as WooCommerce formats it). Other countries are asked to WooCommerce.
	 *
	 * @return array<string,string>
	 */
	public static function postcode_rules(): array {
		$four  = '^[0-9]{4}$';
		$five  = '^[0-9]{5}$';
		$rules = array(
			'AT' => $four,
			'BE' => $four,
			'BG' => $four,
			'HR' => $five,
			'CY' => $four,
			'CZ' => '^[0-9]{3} ?[0-9]{2}$',
			'DK' => '^(DK-?)?[0-9]{4}$',
			'EE' => $five,
			'FI' => $five,
			'FR' => $five,
			'DE' => $five,
			'GR' => '^[0-9]{3} ?[0-9]{2}$',
			'HU' => $four,
			'IE' => '^(?:[AC-FHKNPRTV-Y][0-9]{2}|D6W) ?[0-9AC-FHKNPRTV-Y]{4}$',
			'IT' => $five,
			'LV' => '^(LV-?)?[0-9]{4}$',
			'LT' => '^(LT-?)?[0-9]{5}$',
			'LU' => '^(L-?)?[0-9]{4}$',
			'MT' => '^[A-Z]{3} ?[0-9]{2,4}$',
			'NL' => '^[1-9][0-9]{3} ?[A-Z]{2}$',
			'PL' => '^[0-9]{2}-?[0-9]{3}$',
			'PT' => '^[0-9]{4}-?[0-9]{3}$',
			'RO' => '^[0-9]{6}$',
			'SK' => '^[0-9]{3} ?[0-9]{2}$',
			'SI' => '^(SI-?)?[0-9]{4}$',
			'ES' => '^(0[1-9]|[1-4][0-9]|5[0-2])[0-9]{3}$',
			'SE' => '^[0-9]{3} ?[0-9]{2}$',
			'IS' => '^[0-9]{3}$',
			'LI' => '^94[89][0-9]$',
			'NO' => $four,
			'CH' => $four,
			'GB' => '^(GIR ?0AA|[A-Z]{1,2}[0-9][A-Z0-9]? ?[0-9][A-Z]{2})$',
			'US' => '^[0-9]{5}(-?[0-9]{4})?$',
			'CA' => '^[ABCEGHJ-NPRSTVXY][0-9][ABCEGHJ-NPRSTV-Z] ?[0-9][ABCEGHJ-NPRSTV-Z][0-9]$',
			'AU' => $four,
			'NZ' => $four,
		);

		/**
		 * Filters the postcode formats of the checkout's check: country => regular expression
		 * (JavaScript syntax, tested in capitals). Countries left out are checked by WooCommerce.
		 *
		 * @since 1.6.0
		 *
		 * @param array $rules Rules.
		 */
		return (array) apply_filters( 'aiolos_postcode_rules', $rules );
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
			if ( ! in_array( $handle, $keep, true ) && in_array( $handle, $styles, true ) ) {
				wp_dequeue_style( $handle );
			}
		}
		// The theme's files are unregistered, not only left out of the queue: a plugin asset that
		// lists one as a dependency would bring it back (or, once it is gone, not print at all), so
		// they are also taken out of every dependency list.
		foreach ( array( wp_styles(), wp_scripts() ) as $assets ) {
			$gone = array();
			foreach ( $assets->registered as $handle => $asset ) {
				if ( ! in_array( $handle, $keep, true ) && $from_theme( $asset->src ?? '' ) ) {
					$gone[] = $handle;
				}
			}
			if ( ! $gone ) {
				continue;
			}
			$assets->queue = array_values( array_diff( $assets->queue, $gone ) );
			foreach ( $gone as $handle ) {
				$assets->remove( $handle );
			}
			foreach ( $assets->registered as $asset ) {
				if ( array_intersect( (array) $asset->deps, $gone ) ) {
					$asset->deps = array_values( array_diff( (array) $asset->deps, $gone ) );
				}
			}
		}
	}

	/**
	 * One select2 on this page: WooCommerce's selectWoo. Another copy of select2 that a plugin brings
	 * would draw the country and state dropdowns a second time; its handle stays (scripts that
	 * depend on it still load) but now loads selectWoo instead.
	 */
	public static function dedupe_select2(): void {
		/**
		 * Filters whether other plugins' copies of select2 are replaced by WooCommerce's selectWoo on
		 * the checkout.
		 *
		 * @since 1.6.0
		 *
		 * @param bool $dedupe Whether to replace them (default true).
		 */
		if ( ! function_exists( 'WC' ) || ! apply_filters( 'aiolos_dedupe_select2', true ) || ! wp_script_is( 'selectWoo', 'registered' ) ) {
			return;
		}
		$wc = wp_make_link_relative( WC()->plugin_url() );
		foreach ( wp_scripts()->registered as $handle => $script ) {
			$src = is_string( $script->src ) ? $script->src : '';
			if ( 'selectWoo' === $handle || '' === $src || ! preg_match( '#/(select2|selectwoo)(\.full)?(\.min)?\.js(\?|$)#i', $src ) ) {
				continue;
			}
			if ( false !== strpos( wp_make_link_relative( $src ), $wc ) ) {
				continue; // WooCommerce's own select2 (admin screens) is left alone.
			}
			$script->src  = false;
			$script->deps = array_values( array_unique( array_merge( (array) $script->deps, array( 'selectWoo' ) ) ) );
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
	 * The order summary is always ours on this checkout, whatever other filters chose.
	 *
	 * @param string $template      Template path.
	 * @param string $template_name Template name.
	 * @return string
	 */
	public static function own_review_template( $template, $template_name ) {
		if ( 'checkout/review-order.php' === $template_name && ( self::active() || self::from_our_form() ) ) {
			return Template::locate( 'checkout/review-order' );
		}
		return $template;
	}

	/**
	 * The checkout form's templates stay WooCommerce's (or a theme copy allowed through
	 * `aiolos_theme_template_allowed`) whatever another plugin located: gateways and WooCommerce's
	 * checkout.js rely on their markup. Plugins whose templates belong there (legal checkboxes of
	 * Germanized and German Market) are allowed through `aiolos_template_allowed_paths`.
	 *
	 * @param string $template      Template path.
	 * @param string $template_name Template name.
	 * @return string
	 */
	public static function lock_templates( $template, $template_name ) {
		$locked = array( 'checkout/payment.php', 'checkout/payment-method.php', 'checkout/terms.php', 'checkout/form-login.php', 'checkout/form-coupon.php' );
		if ( ! is_string( $template ) || ! in_array( $template_name, $locked, true ) || ! ( self::active() || self::from_our_form() ) ) {
			return $template;
		}
		$file = wp_normalize_path( $template );

		/**
		 * Filters the folders whose copies of WooCommerce's checkout form templates are kept on
		 * Aiolos Checkout's page.
		 *
		 * @since 1.6.0
		 *
		 * @param string[] $paths         Absolute folders.
		 * @param string   $template_name Template name, such as checkout/terms.php.
		 */
		$allowed   = (array) apply_filters(
			'aiolos_template_allowed_paths',
			array(
				WP_PLUGIN_DIR . '/woocommerce-germanized/',
				WP_PLUGIN_DIR . '/woocommerce-germanized-pro/',
				WP_PLUGIN_DIR . '/woocommerce-german-market/',
			),
			$template_name
		);
		$allowed[] = WC()->plugin_path() . '/templates/';
		$allowed[] = AIOLOS_CHECKOUT_PATH;
		foreach ( $allowed as $path ) {
			if ( is_string( $path ) && '' !== $path && 0 === strpos( $file, trailingslashit( wp_normalize_path( $path ) ) ) ) {
				return $template;
			}
		}
		// A theme copy someone allowed on purpose stays (see locate_template()).
		if ( self::from_theme_dir( $file ) && apply_filters( 'aiolos_theme_template_allowed', false, $template_name ) ) { // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- documented in locate_template().
			return $template;
		}
		$own = WC()->plugin_path() . '/templates/' . $template_name;
		return file_exists( $own ) ? $own : $template;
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
		$fragments['.acw-mobile-total']     = self::mobile_total_html();
		$fragments['.acw-express-state']    = self::express_state_html();
		return $fragments;
	}

	/**
	 * The total in the phone's summary bar (also its fragment).
	 */
	public static function mobile_total_html(): string {
		return '<span class="acw-mobile-total">' . wp_kses_post( WC()->cart->get_total() ) . '</span>';
	}

	/**
	 * The fragments of a totals refresh, checked last: the summary is ours (rebuilt when another
	 * plugin put its own markup under WooCommerce's key), and other plugins' fragments that would
	 * replace the summary, the shipping choices or the payment section are left out. Fragments for
	 * their own elements, also inside those parts, pass.
	 *
	 * @param array $fragments Fragments: selector => HTML.
	 * @return array
	 */
	public static function lock_fragments( $fragments ) {
		if ( ! self::from_our_form() || ! is_array( $fragments ) ) {
			return $fragments;
		}
		$summary = '.woocommerce-checkout-review-order-table';
		if ( ! isset( $fragments[ $summary ] ) || ! is_string( $fragments[ $summary ] ) || false === strpos( $fragments[ $summary ], 'acw-review' ) ) {
			$fragments[ $summary ] = Template::capture( 'checkout/review-order' );
		}
		if ( ! isset( $fragments['.acw-shipping-methods'] ) ) {
			$fragments['.acw-shipping-methods'] = Template::capture( 'checkout/shipping-methods' );
		}
		if ( ! isset( $fragments['.acw-mobile-total'] ) ) {
			$fragments['.acw-mobile-total'] = self::mobile_total_html();
		}
		/**
		 * Filters the fragment selectors kept although they target the checkout's own parts (for
		 * compatibility code that refreshes an element of ours on purpose).
		 *
		 * @since 1.6.0
		 *
		 * @param string[] $own Selectors.
		 */
		$own = (array) apply_filters( 'aiolos_own_fragments', array( $summary, '.woocommerce-checkout-payment', '.acw-shipping-methods', '.acw-mobile-total', '.acw-express-state', '.acw-relocated' ) );
		foreach ( array_keys( $fragments ) as $selector ) {
			// Ours and the Pro add-on's (.acw-*, .acwp-*) always pass; only foreign ones are checked.
			$mine = (bool) preg_match( '/^\s*[.#]acwp?-/', (string) $selector );
			if ( ! $mine && ! in_array( $selector, $own, true ) && self::fragment_targets_ours( (string) $selector ) ) {
				unset( $fragments[ $selector ] );
			}
		}
		return $fragments;
	}

	/**
	 * Whether a fragment's selector replaces one of the checkout's own parts (the element it targets,
	 * the last part of each selector, is one of them).
	 *
	 * @param string $selector jQuery selector.
	 */
	public static function fragment_targets_ours( string $selector ): bool {
		/**
		 * Filters the class and id tokens a fragment from another plugin may not replace.
		 *
		 * @since 1.6.0
		 *
		 * @param string[] $tokens Tokens such as ".shop_table" or "#payment".
		 */
		$protected = (array) apply_filters(
			'aiolos_protected_fragment_tokens',
			array( '.shop_table', '.woocommerce-checkout-review-order-table', '.woocommerce-checkout-review-order', '#order_review', '#payment', '.woocommerce-checkout-payment', '#shipping_method', '.woocommerce-shipping-methods', '.woocommerce-shipping-totals', '.shipping', '#customer_details', '.woocommerce-checkout', '.checkout', '#acw', '#acw-summary' )
		);
		foreach ( explode( ',', $selector ) as $part ) {
			// The element replaced: the last compound of the selector, without pseudo-classes.
			$compounds = preg_split( '/\s*[\s>+~]\s*/', trim( (string) preg_replace( '/:[\w-]+(\([^)]*\))?/', '', $part ) ) );
			$target    = (string) end( $compounds );
			preg_match_all( '/[.#][\w-]+/', $target, $tokens );
			foreach ( $tokens[0] as $token ) {
				if ( in_array( $token, $protected, true ) || 0 === strpos( $token, '.acw-' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * "Total" right above "Place order", for phones, where the summary is folded away. Part of the
	 * payment section, so it is refreshed with it.
	 */
	public static function place_order_total(): void {
		if ( ! self::active() || ! WC()->cart ) {
			return;
		}
		echo '<div class="acw-place-total"><span class="acw-place-total__label">' . esc_html__( 'Total', 'aiolos-checkout-for-woocommerce' ) . '</span> <strong class="acw-place-total__amount">' . wp_kses_post( WC()->cart->get_total() ) . '</strong></div>';
	}

	/**
	 * What the page was built for, sent back with every totals refresh: "shipping:payment" (1 or 0
	 * each), or with "No billing address for free orders" off, "shipping:-".
	 */
	public static function page_state(): string {
		$cart = WC()->cart;
		return ( $cart && $cart->needs_shipping() ? '1' : '0' ) . ':' . ( Settings::enabled( 'hide_billing_free_orders' ) ? ( $cart && $cart->needs_payment() ? '1' : '0' ) : '-' );
	}

	/**
	 * Once the order starts or stops needing shipping (the steps differ), or with "No billing
	 * address for free orders" turns free or stops being free (the fields differ), WooCommerce
	 * reloads the page (what was typed is kept by its session and the field memory).
	 */
	public static function check_free_order_state(): void {
		if ( ! wp_doing_ajax() || ! self::from_our_form() || ! WC()->session || ! WC()->cart ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- read-only, one key is compared; WooCommerce checks the nonce of the refresh.
		$posted = isset( $_POST['post_data'] ) && is_string( $_POST['post_data'] ) ? wp_unslash( $_POST['post_data'] ) : '';
		parse_str( $posted, $data );
		if ( ! isset( $data['aiolos_page_state'] ) || ! is_string( $data['aiolos_page_state'] ) ) {
			return;
		}
		if ( self::page_state() !== $data['aiolos_page_state'] ) {
			WC()->session->set( 'reload_checkout', true );
		}
	}

	/**
	 * Whether billing asks for no address: the setting is on and nothing is to be paid.
	 */
	public static function billing_address_hidden(): bool {
		return Settings::enabled( 'hide_billing_free_orders' ) && WC()->cart && ! WC()->cart->needs_payment();
	}

	/**
	 * Countries chosen in the settings come first in the country dropdowns.
	 *
	 * @param array $countries Code => name.
	 * @return array
	 */
	public static function highlight_countries( $countries ) {
		if ( ! is_array( $countries ) || ! self::active() ) {
			return $countries;
		}
		$first = Settings::get( 'highlighted_countries', array() );
		$top   = array();
		foreach ( is_array( $first ) ? $first : array() as $code ) {
			if ( is_string( $code ) && isset( $countries[ $code ] ) ) {
				$top[ $code ] = $countries[ $code ];
			}
		}
		return $top ? $top + $countries : $countries;
	}

	/**
	 * With "Skip the cart page", the cart page goes to the checkout while it has products. Its own
	 * actions (updates, removals) run before this and redirect by themselves; ?aiolos-cart=1 keeps the
	 * cart page (the checkout's "Return to cart" uses it when the cart has a problem to fix there).
	 * Only a page that is the checkout page itself is left alone: gateways and other plugins make
	 * is_checkout() true on the cart page too.
	 */
	public static function maybe_skip_cart(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- a read-only switch.
		if ( ! Settings::enabled( 'skip_cart_page' ) || ! function_exists( 'is_cart' ) || ! is_cart() || self::is_checkout_page() || isset( $_GET['aiolos-cart'] ) ) {
			return;
		}
		// phpcs:enable
		if ( 'GET' !== ( isset( $_SERVER['REQUEST_METHOD'] ) && is_string( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( $_SERVER['REQUEST_METHOD'] ) ) : 'GET' ) ) {
			return;
		}
		if ( ! WC()->cart || WC()->cart->is_empty() || self::bypassed() || ( Settings::enabled( 'checkout_admins_only' ) && ! current_user_can( 'manage_woocommerce' ) ) ) {
			return;
		}

		/**
		 * Filters whether this visit to the cart page goes to the checkout.
		 *
		 * @since 1.6.0
		 *
		 * @param bool $skip Whether to skip the cart page.
		 */
		if ( ! apply_filters( 'aiolos_skip_cart_page', true ) ) {
			return;
		}
		wp_safe_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * A shipping rate's label as WooCommerce prints it (with `woocommerce_cart_shipping_method_full_label`,
	 * so icons, delivery estimates and converted prices of other plugins stay), split into the name
	 * and the price part for the card.
	 *
	 * @param \WC_Shipping_Rate $rate Rate.
	 * @return array{title:string,price:string} HTML, unescaped.
	 */
	public static function shipping_label_parts( $rate ): array {
		$html  = (string) wc_cart_totals_shipping_method_label( $rate );
		$title = $html;
		$price = '';
		if ( preg_match( '/<(span|bdi)\b[^>]*class="[^"]*\bwoocommerce-Price-amount\b/i', $html, $match, PREG_OFFSET_CAPTURE ) ) {
			$before = substr( $html, 0, $match[0][1] );
			// Only when a name stands before the price (a label written price-first stays whole).
			if ( '' !== trim( wp_strip_all_tags( $before ) ) ) {
				$title = preg_replace( '/\s*:\s*(&nbsp;)?\s*$/', '', $before );
				$price = substr( $html, $match[0][1] );
			}
		}
		return array(
			'title' => (string) $title,
			'price' => (string) $price,
		);
	}

	/**
	 * Parts of field names the browser never keeps between reloads (field memory).
	 *
	 * @return string[]
	 */
	public static function persist_excluded(): array {
		/**
		 * Filters the parts of field names that are never kept in the browser tab (matched anywhere
		 * in the name, ignoring case). Payment boxes, password and card fields are always left out.
		 *
		 * @since 1.6.0
		 *
		 * @param string[] $parts Name parts.
		 */
		$parts = (array) apply_filters( 'aiolos_persist_exclude', array( 'password', 'card', 'cvc', 'cvv', 'iban', 'token', 'nonce', 'security', '_wp', 'payment_method', 'shipping_method', 'terms', 'createaccount', 'aiolos_' ) );
		return array_values( array_filter( array_map( 'strval', array_filter( $parts, 'is_scalar' ) ), 'strlen' ) );
	}

	/**
	 * Everything the customer saves on this order: sale prices and discount codes.
	 */
	public static function order_savings(): float {
		$cart = WC()->cart;
		if ( ! $cart ) {
			return 0.0;
		}
		$saved = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			$saved += CartItem::saving( (array) $item );
		}
		$saved += (float) $cart->get_discount_total() + ( $cart->display_prices_including_tax() ? (float) $cart->get_discount_tax() : 0.0 );
		return round( $saved, wc_get_price_decimals() );
	}

	/**
	 * Whether express payment buttons (Apple Pay, Google Pay, PayPal express…) are hidden: they skip
	 * the form, so they must not be offered while the order needs data only the form collects.
	 */
	public static function express_blocked(): bool {
		// Express payments turned off in the settings: the buttons gateways print here stay hidden.
		$off = 'no' === Settings::get( 'express_checkout', 'yes' );

		/**
		 * Filters whether express payment buttons are hidden on the checkout (required invoice or
		 * custom fields, a pickup point or delivery slot to choose). Re-checked with every refresh.
		 *
		 * @since 1.6.0
		 *
		 * @param bool $blocked Whether they are hidden (default: only when express payments are turned off).
		 */
		return (bool) apply_filters( 'aiolos_express_blocked', $off );
	}

	/**
	 * The express state for the page and its refreshes (checkout.js sets a body class from it).
	 */
	public static function express_state_html(): string {
		return '<span class="acw-express-state" data-blocked="' . ( self::express_blocked() ? '1' : '0' ) . '" hidden></span>';
	}

	/**
	 * What other plugins print under a shipping rate or around the shipping rows, made safe for a
	 * list item: table rows are kept in a table (the browser would drop them otherwise).
	 *
	 * @param string $html Printed HTML.
	 */
	public static function contain_table_rows( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}
		if ( preg_match( '/<t[rdh][\s>]/i', $html ) && ! preg_match( '/<table[\s>]/i', $html ) ) {
			return '<table class="acw-hooked-rows"><tbody>' . $html . '</tbody></table>';
		}
		return $html;
	}

	/**
	 * The shop's policy pages, for the footer and the window that shows them: id => [ label, url ].
	 *
	 * @return array<int,array{0:string,1:string}>
	 */
	public static function policy_pages(): array {
		$pages = array(
			(int) wc_terms_and_conditions_page_id() => __( 'Terms of service', 'aiolos-checkout-for-woocommerce' ),
			(int) get_option( 'wp_page_for_privacy_policy' ) => __( 'Privacy policy', 'aiolos-checkout-for-woocommerce' ),
			(int) get_option( 'woocommerce_refund_returns_page_id' ) => __( 'Refund policy', 'aiolos-checkout-for-woocommerce' ),
		);
		$extra = Settings::get( 'store_policies', array() );
		foreach ( is_array( $extra ) ? $extra : array() as $row ) {
			if ( is_array( $row ) && ! empty( $row['page'] ) && is_scalar( $row['page'] ) ) {
				$pages[ absint( $row['page'] ) ] = isset( $row['label'] ) && is_string( $row['label'] ) && '' !== $row['label'] ? $row['label'] : get_the_title( absint( $row['page'] ) );
			}
		}
		$out = array();
		foreach ( $pages as $id => $label ) {
			if ( $id && 'publish' === get_post_status( $id ) ) {
				$out[ $id ] = array( (string) $label, (string) get_permalink( $id ) );
			}
		}
		return $out;
	}

	/**
	 * A policy page's text for the window, prepared as WooCommerce prepares the terms on the checkout.
	 *
	 * @param int $id Page id.
	 */
	public static function policy_content( int $id ): string {
		$page = get_post( $id );
		if ( ! $page instanceof \WP_Post || 'publish' !== $page->post_status || post_password_required( $page ) ) {
			return '';
		}
		/**
		 * Fires before a policy page's text is prepared for the checkout's window (page builders
		 * switch their content filters here).
		 *
		 * @since 1.6.0
		 *
		 * @param int $id Page id.
		 */
		do_action( 'aiolos_before_policy_content', $id );
		$content = (string) wc_format_content( wp_kses_post( $page->post_content ) );

		/**
		 * Fires after a policy page's text is prepared for the checkout's window.
		 *
		 * @since 1.6.0
		 *
		 * @param int $id Page id.
		 */
		do_action( 'aiolos_after_policy_content', $id );
		return $content;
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
		if ( 'hide' === Settings::get( 'order_notes' ) ) {
			unset( $fields['order']['order_comments'] );
		}
		// Nothing to pay: billing keeps the name, email and phone (and fields of other plugins).
		if ( self::billing_address_hidden() && isset( $fields['billing'] ) && is_array( $fields['billing'] ) ) {
			foreach ( array( 'company', 'country', 'address_1', 'address_2', 'city', 'state', 'postcode' ) as $key ) {
				unset( $fields['billing'][ 'billing_' . $key ] );
			}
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
			// Their order follows each country (postcode first in most of Europe): see Address::locales().
			$fields['postcode']['class']   = array_values( array_diff( (array) ( $fields['postcode']['class'] ?? array() ), array( 'form-row-wide' ) ) );
			$fields['postcode']['class'][] = 'form-row-first';
			$fields['city']['class']       = array_values( array_diff( (array) ( $fields['city']['class'] ?? array() ), array( 'form-row-wide' ) ) );
			$fields['city']['class'][]     = 'form-row-last';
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
		if ( 'above' !== Settings::get( 'label_style' ) && in_array( $args['type'] ?? 'text', $inset, true ) ) {
			$args['class']   = (array) ( $args['class'] ?? array() );
			$args['class'][] = 'acw-inset';
		}
		// Optional company and phone behind "+ Company" / "+ Phone" links, as the apartment line.
		if ( Settings::enabled( 'optional_behind_links' ) && empty( $args['required'] ) && in_array( $key, array( 'billing_company', 'shipping_company', 'billing_phone', 'shipping_phone' ), true ) ) {
			$args['class']   = (array) ( $args['class'] ?? array() );
			$args['class'][] = 'acw-collapsible';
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
	 * The site's own logo, wherever the site set it: the theme's (Customizer, Elementor's Site
	 * Identity), a block theme's Site Logo, or the logo in Elementor's site settings.
	 */
	public static function site_logo_id(): int {
		$id = absint( get_theme_mod( 'custom_logo' ) );
		if ( ! $id ) {
			$id = absint( get_option( 'site_logo' ) );
		}
		if ( ! $id ) {
			$kit = absint( get_option( 'elementor_active_kit' ) );
			$set = $kit ? get_post_meta( $kit, '_elementor_page_settings', true ) : array();
			$id  = is_array( $set ) && isset( $set['site_logo']['id'] ) ? absint( $set['site_logo']['id'] ) : 0;
		}

		/**
		 * Filters the site logo the checkout falls back to when none is chosen in its settings.
		 *
		 * @since 1.5.4
		 *
		 * @param int $id Attachment id (0 for none).
		 */
		return absint( apply_filters( 'aiolos_site_logo_id', $id ) );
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
		$name = get_bloginfo( 'name' );
		foreach ( array_unique( array_filter( array( $own ? absint( Settings::get( 'logo_id' ) ) : 0, self::site_logo_id() ) ) ) as $id ) {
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
		// No logo anywhere: the shop's name alone.
		return '<span class="acw-logo__name">' . esc_html( $name ) . '</span>';
	}
}

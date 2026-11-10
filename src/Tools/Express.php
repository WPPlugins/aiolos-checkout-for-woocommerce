<?php
/**
 * Express payments: where their buttons show, and which gateways bring them.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Apple Pay, Google Pay, PayPal and Link buttons come from the payment plugins. Two settings say
 * where Aiolos Checkout leaves room for them (top of the checkout, side cart); the "Express
 * payments" tab lists the gateways found and whether their own buttons are switched on.
 *
 * Read on the front end with Settings::enabled( 'express_checkout' ) and
 * Settings::enabled( 'side_cart_express' ) (Side cart tab).
 */
final class Express {

	public const TAB = 'express';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'aiolos_settings_fields', array( self::class, 'fields' ), 6 );
		if ( is_admin() ) {
			add_action( 'aiolos_admin_tab_after', array( self::class, 'render' ) );
		}
	}

	/**
	 * The tab and its two settings.
	 *
	 * @param array $fields Schema.
	 * @return array
	 */
	public static function fields( $fields ) {
		$fields              = is_array( $fields ) ? $fields : array();
		$fields[ self::TAB ] = array(
			'label'    => __( 'Express payments', 'aiolos-checkout-for-woocommerce' ),
			'group'    => 'checkout',
			'sections' => array(
				'placements' => array(
					'label'       => __( 'Where the buttons show', 'aiolos-checkout-for-woocommerce' ),
					'description' => __( 'Apple Pay, Google Pay, PayPal and similar one-tap buttons come from your payment plugins; turn them on in each plugin\'s own settings. Here you choose whether Aiolos Checkout shows them at the top of the checkout; the side cart has its own switch in the Side cart tab.', 'aiolos-checkout-for-woocommerce' ),
					'fields'      => array(
						'express_checkout' => array(
							'type'        => 'toggle',
							'label'       => __( 'At the top of the checkout', 'aiolos-checkout-for-woocommerce' ),
							'default'     => 'yes',
							'description' => __( 'Above the contact details, with "or pay below" under them.', 'aiolos-checkout-for-woocommerce' ),
						),
					),
				),
			),
		);
		return $fields;
	}

	/**
	 * Express-capable gateways by id: name, and how to tell whether their buttons are on.
	 *
	 * @return array<string,array{name:string,option?:string,keys?:string[]}>
	 */
	public static function known(): array {
		$known = array(
			'stripe'                     => array(
				'name' => 'WooCommerce Stripe (Apple Pay, Google Pay, Link)',
				'keys' => array( 'express_checkout', 'payment_request' ),
			),
			'woocommerce_payments'       => array(
				'name' => 'WooPayments (Apple Pay, Google Pay, WooPay)',
				'keys' => array( 'payment_request', 'is_woopay_enabled' ),
			),
			'ppcp-gateway'               => array( 'name' => 'WooCommerce PayPal Payments' ),
			'ppcp'                       => array( 'name' => 'Payment Plugins for PayPal' ),
			'square_credit_card'         => array(
				'name' => 'Square (Apple Pay, Google Pay)',
				'keys' => array( 'enable_digital_wallets' ),
			),
			'stripe_applepay'            => array( 'name' => 'Payment Plugins Stripe: Apple Pay' ),
			'stripe_googlepay'           => array( 'name' => 'Payment Plugins Stripe: Google Pay' ),
			'stripe_payment_request'     => array( 'name' => 'Payment Plugins Stripe: Payment Request' ),
			'stripe_link_checkout'       => array( 'name' => 'Payment Plugins Stripe: Link' ),
			'amazon_payments_advanced'   => array( 'name' => 'Amazon Pay' ),
			'mollie_wc_gateway_applepay' => array(
				'name' => 'Mollie: Apple Pay',
				'keys' => array( 'mollie_apple_pay_button_enabled_cart', 'mollie_apple_pay_button_enabled_express_checkout' ),
			),
			'braintree_paypal'           => array( 'name' => 'Braintree: PayPal' ),
			'klarna_payments'            => array(
				'name' => 'Klarna (Express button)',
				'keys' => array( 'express_button_enabled' ),
			),
		);

		/**
		 * Filters the express-capable gateways the Express payments tab looks for.
		 *
		 * @since 1.6.0
		 *
		 * @param array $known Gateway id => [ 'name' => string, 'keys' => setting keys that turn the buttons on ].
		 */
		return (array) apply_filters( 'aiolos_express_gateways', $known );
	}

	/**
	 * The express-capable gateways installed here.
	 *
	 * @return array<int,array{id:string,name:string,enabled:bool,buttons:?bool,url:string}>
	 */
	public static function detected(): array {
		static $found = null;
		if ( null !== $found ) {
			return $found;
		}
		$found = array();
		if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
			return $found;
		}
		$gateways = WC()->payment_gateways()->payment_gateways();
		foreach ( self::known() as $id => $info ) {
			if ( ! isset( $gateways[ $id ] ) || ! is_object( $gateways[ $id ] ) ) {
				continue;
			}
			$gateway = $gateways[ $id ];
			$enabled = 'yes' === ( $gateway->enabled ?? 'no' );
			$buttons = null;
			$keys    = isset( $info['keys'] ) && is_array( $info['keys'] ) ? $info['keys'] : array();
			if ( $keys ) {
				// Read the gateway's saved settings directly: some gateways' methods need a cart or
				// a configured account and fail on an admin screen.
				$settings = get_option( 'woocommerce_' . $id . '_settings', array() );
				$settings = is_array( $settings ) ? $settings : array();
				$buttons  = false;
				foreach ( $keys as $key ) {
					if ( isset( $settings[ $key ] ) && in_array( $settings[ $key ], array( 'yes', '1', 1, true ), true ) ) {
						$buttons = true;
					}
				}
			}
			$found[] = array(
				'id'      => (string) $id,
				'name'    => (string) ( $info['name'] ?? $id ),
				'enabled' => $enabled,
				'buttons' => $enabled ? $buttons : false,
				'url'     => admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . rawurlencode( (string) $id ) ),
			);
		}
		return $found;
	}

	/**
	 * The gateways list, under the tab's settings.
	 *
	 * @param string $tab Tab shown.
	 */
	public static function render( $tab ): void {
		if ( self::TAB !== $tab ) {
			return;
		}
		$found = self::detected();
		?>
		<section class="acw-admin__section acw-card acw-express" id="acw-express-gateways" data-acw-express>
			<header class="acw-card__head">
				<h3><?php esc_html_e( 'Payment plugins with express buttons', 'aiolos-checkout-for-woocommerce' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Found on this site. Each plugin decides on which pages it offers its buttons; the links open its settings.', 'aiolos-checkout-for-woocommerce' ); ?></p>
			</header>
			<div class="acw-rows">
				<?php if ( ! $found ) : ?>
					<p class="acw-express__none" data-acw-express-none><?php esc_html_e( 'No payment plugin with express buttons was found. Stripe, WooPayments, PayPal Payments and Square add them.', 'aiolos-checkout-for-woocommerce' ); ?></p>
				<?php else : ?>
					<ul class="acw-express__list">
						<?php foreach ( $found as $gateway ) : ?>
							<?php
							if ( ! $gateway['enabled'] ) {
								$state = 'off';
								$text  = __( 'Payment method off', 'aiolos-checkout-for-woocommerce' );
							} elseif ( true === $gateway['buttons'] ) {
								$state = 'on';
								$text  = __( 'Express buttons on', 'aiolos-checkout-for-woocommerce' );
							} elseif ( false === $gateway['buttons'] ) {
								$state = 'off';
								$text  = __( 'Express buttons off', 'aiolos-checkout-for-woocommerce' );
							} else {
								$state = 'on';
								$text  = __( 'On (buttons set in the plugin)', 'aiolos-checkout-for-woocommerce' );
							}
							?>
							<li class="acw-express__item" data-acw-express-gateway="<?php echo esc_attr( $gateway['id'] ); ?>">
								<span class="acw-express__name"><?php echo esc_html( $gateway['name'] ); ?></span>
								<span class="acw-pill acw-pill--<?php echo esc_attr( $state ); ?>"><?php echo esc_html( $text ); ?></span>
								<a href="<?php echo esc_url( $gateway['url'] ); ?>"><?php esc_html_e( 'Settings', 'aiolos-checkout-for-woocommerce' ); ?></a>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</div>
		</section>
		<?php
	}
}

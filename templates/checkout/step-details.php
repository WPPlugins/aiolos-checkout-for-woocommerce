<?php
/**
 * Step 1: express checkout, contact, address.
 *
 * Override: yourtheme/aiolos-checkout/checkout/step-details.php.
 *
 * @package AiolosCheckout
 *
 * @var WC_Checkout $checkout Checkout.
 * @var string      $mode     shipping or billing.
 * @var array       $steps    key => label.
 */

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Settings;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;

$aiolos_keys = array_keys( $steps );
$aiolos_next = $aiolos_keys[1] ?? 'payment';
?>
<section class="acw-step is-active" data-step="details" id="acw-step-details" aria-labelledby="acw-contact-heading">
	<?php
	/**
	 * Fires at the top of the Details step.
	 *
	 * @since 1.6.0
	 */
	do_action( 'aiolos_step_details_top' );
	Checkout::slot( 'before_details' );
	?>

	<div class="acw-express" data-acw-express hidden>
		<h2 class="acw-heading"><?php esc_html_e( 'Express checkout', 'aiolos-checkout-for-woocommerce' ); ?></h2>
		<div class="acw-express__buttons" data-acw-express-buttons></div>
		<div class="acw-divider"><span><?php esc_html_e( 'or continue below', 'aiolos-checkout-for-woocommerce' ); ?></span></div>
	</div>

	<?php
	/*
	 * Before and after the customer details as a pair, around them, as WooCommerce's own checkout
	 * does: whatever opens a wrapper in one closes it in the other. Stripe, WooPayments, PayPal and
	 * others print their express buttons in "before"; checkout.js moves what is printed between the
	 * two markers into the express area.
	 */
	?>
	<span hidden data-acw-before-start></span>
	<?php do_action( 'woocommerce_checkout_before_customer_details' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
	<span hidden data-acw-before-end></span>
	<div id="customer_details" class="acw-customer">
		<div class="acw-section">
			<div class="acw-section__head">
				<h2 class="acw-heading" id="acw-contact-heading"><?php esc_html_e( 'Contact', 'aiolos-checkout-for-woocommerce' ); ?></h2>
				<?php if ( ! is_user_logged_in() && 'yes' === get_option( 'woocommerce_enable_checkout_login_reminder' ) ) : ?>
					<a href="#" class="acw-link showlogin"><?php esc_html_e( 'Log in', 'aiolos-checkout-for-woocommerce' ); ?></a>
				<?php endif; ?>
			</div>
			<div class="acw-fields">
				<?php Checkout::render_fields( 'billing', array( 'billing_email' ) ); ?>
			</div>
			<p class="acw-hint"><?php esc_html_e( 'For your order confirmation and tracking link', 'aiolos-checkout-for-woocommerce' ); ?></p>
		</div>

		<div class="acw-section acw-address">
			<?php
			/**
			 * Fires in the address section, before its heading (the Pro add-on puts the
			 * "Delivery | Pickup" choice here).
			 *
			 * @since 1.6.0
			 *
			 * @param string $mode shipping or billing.
			 */
			do_action( 'aiolos_before_address', $mode );
			?>
			<?php if ( 'shipping' === $mode ) : ?>
				<h2 class="acw-heading"><?php esc_html_e( 'Shipping address', 'aiolos-checkout-for-woocommerce' ); ?></h2>
				<div id="ship-to-different-address" class="acw-visually-hidden">
					<input id="ship-to-different-address-checkbox" type="checkbox" name="ship_to_different_address" value="1" checked tabindex="-1" aria-hidden="true">
				</div>
				<div class="woocommerce-shipping-fields">
					<?php do_action( 'woocommerce_before_checkout_shipping_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
					<div class="woocommerce-shipping-fields__field-wrapper acw-fields">
						<?php Checkout::render_fields( 'shipping', array(), array( 'shipping_phone' ) ); ?>
					</div>
					<?php do_action( 'woocommerce_after_checkout_shipping_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
				</div>
				<?php
				// The billing form's hooks fire here, where the customer sees them (consent texts,
				// delivery notes, saved-address pickers), not in the folded "different billing
				// address" box of the payment step.
				?>
				<div class="woocommerce-billing-fields acw-billing-contact">
					<?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
					<div class="acw-fields">
						<?php Checkout::render_fields( 'billing', array_merge( array( 'billing_phone' ), Checkout::billing_extra_keys() ) ); ?>
					</div>
					<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
				</div>
			<?php else : ?>
				<h2 class="acw-heading"><?php esc_html_e( 'Billing address', 'aiolos-checkout-for-woocommerce' ); ?></h2>
				<div class="woocommerce-billing-fields">
					<?php do_action( 'woocommerce_before_checkout_billing_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
					<div class="woocommerce-billing-fields__field-wrapper acw-fields">
						<?php Checkout::render_fields( 'billing', array(), array( 'billing_email' ) ); ?>
					</div>
					<?php do_action( 'woocommerce_after_checkout_billing_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
				</div>
			<?php endif; ?>
		</div>

		<?php
		// WooCommerce's two column hooks, for what other plugins add to them; WooCommerce's own forms
		// on them are printed above (and on the payment step), in this page's order.
		Checkout::fire_section_hook( 'woocommerce_checkout_billing' );
		Checkout::fire_section_hook( 'woocommerce_checkout_shipping' );
		?>

		<?php if ( ! is_user_logged_in() && $checkout->is_registration_enabled() ) : ?>
			<div class="acw-section woocommerce-account-fields">
				<?php if ( ! $checkout->is_registration_required() ) : ?>
					<p class="form-row form-row-wide create-account acw-checkbox">
						<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
							<input class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" id="createaccount" <?php checked( ( true === $checkout->get_value( 'createaccount' ) || ( true === apply_filters( 'woocommerce_create_account_default_checked', false ) ) ), true ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?> type="checkbox" name="createaccount" value="1" />
							<span><?php esc_html_e( 'Create an account for faster checkout next time', 'aiolos-checkout-for-woocommerce' ); ?></span>
						</label>
					</p>
				<?php endif; ?>
				<?php do_action( 'woocommerce_before_checkout_registration_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
				<?php if ( $checkout->get_checkout_fields( 'account' ) ) : ?>
					<div class="create-account acw-fields">
						<?php Checkout::render_fields( 'account' ); ?>
					</div>
				<?php endif; ?>
				<?php do_action( 'woocommerce_after_checkout_registration_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
			</div>
		<?php endif; ?>

		<?php if ( ! isset( $steps['shipping'] ) ) : ?>
			<?php Template::render( 'checkout/order-notes', compact( 'checkout' ) ); ?>
		<?php endif; ?>
	</div>

	<?php do_action( 'woocommerce_checkout_after_customer_details' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>

	<?php
	/**
	 * Fires at the bottom of the Details step, above its button.
	 *
	 * @since 1.6.0
	 */
	do_action( 'aiolos_step_details_bottom' );
	Checkout::slot( 'after_details' );
	?>

	<div class="acw-actions">
		<button type="button" class="acw-button acw-button--primary acw-button--block" data-acw-next="<?php echo esc_attr( $aiolos_next ); ?>">
			<?php echo esc_html( Checkout::step_button_label( $aiolos_next, 'next' ) ); ?>
		</button>
		<?php if ( '' !== (string) Settings::get( 'below_button_text' ) ) : ?>
			<p class="acw-reassure"><?php echo esc_html( Settings::get( 'below_button_text' ) ); ?></p>
		<?php endif; ?>
		<?php
		$aiolos_cart_url = Settings::enabled( 'skip_cart_page' ) ? '' : wc_get_cart_url();

		/**
		 * Filters the "Return to cart" link under the first button ('' hides it).
		 *
		 * @since 1.6.0
		 *
		 * @param string $url Cart URL ('' while "Skip the cart page" is on).
		 */
		$aiolos_cart_url = (string) apply_filters( 'aiolos_return_to_cart_url', $aiolos_cart_url );
		?>
		<?php if ( '' !== $aiolos_cart_url ) : ?>
			<p class="acw-return"><a class="acw-link acw-back acw-return__link" href="<?php echo esc_url( $aiolos_cart_url ); ?>"><span aria-hidden="true">&larr;</span> <?php esc_html_e( 'Return to cart', 'aiolos-checkout-for-woocommerce' ); ?></a></p>
		<?php endif; ?>
	</div>
</section>

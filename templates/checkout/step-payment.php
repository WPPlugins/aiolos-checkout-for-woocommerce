<?php
/**
 * Last step: billing address (when shipping elsewhere) and payment.
 *
 * The payment section is WooCommerce's own (woocommerce_checkout_order_review →
 * woocommerce_checkout_payment()), unchanged: gateways render their fields, buttons and the
 * "Place order" button there and refresh it through update_order_review.
 *
 * Override: yourtheme/aiolos-checkout/checkout/step-payment.php.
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
$aiolos_prev = $aiolos_keys[ count( $aiolos_keys ) - 2 ] ?? 'details';
$aiolos_same = Checkout::billing_starts_same();
$aiolos_rows = array( 'contact' );
if ( 'shipping' === $mode ) {
	$aiolos_rows[] = 'address';
}
if ( isset( $steps['shipping'] ) ) {
	$aiolos_rows[] = 'method';
}
?>
<section class="acw-step" data-step="payment" id="acw-step-payment" aria-labelledby="acw-payment-heading">
	<?php
	/**
	 * Fires at the top of the Payment step.
	 *
	 * @since 1.6.0
	 */
	do_action( 'aiolos_step_payment_top' );
	Checkout::slot( 'before_payment' );
	?>
	<?php Template::render( 'checkout/recap', array( 'rows' => $aiolos_rows ) ); ?>

	<?php if ( 'shipping' === $mode && Checkout::billing_address_hidden() ) : ?>
		<?php // Nothing to pay and no billing address asked: the name comes from the shipping address. ?>
		<input type="hidden" name="aiolos_billing_same" value="1">
	<?php elseif ( 'shipping' === $mode ) : ?>
		<div class="acw-section">
			<h2 class="acw-heading"><?php esc_html_e( 'Billing address', 'aiolos-checkout-for-woocommerce' ); ?></h2>
			<ul class="acw-options acw-options--billing">
				<li class="acw-option<?php echo $aiolos_same ? ' is-selected' : ''; ?>">
					<input type="radio" class="acw-option__input" name="aiolos_billing_same" id="aiolos_billing_same_1" value="1" <?php checked( $aiolos_same ); ?>>
					<label for="aiolos_billing_same_1" class="acw-option__label">
						<span class="acw-option__radio" aria-hidden="true"></span>
						<span class="acw-option__text"><span class="acw-option__title"><?php esc_html_e( 'Same as shipping address', 'aiolos-checkout-for-woocommerce' ); ?></span></span>
					</label>
				</li>
				<li class="acw-option<?php echo $aiolos_same ? '' : ' is-selected'; ?>">
					<input type="radio" class="acw-option__input" name="aiolos_billing_same" id="aiolos_billing_same_0" value="0" <?php checked( ! $aiolos_same ); ?>>
					<label for="aiolos_billing_same_0" class="acw-option__label">
						<span class="acw-option__radio" aria-hidden="true"></span>
						<span class="acw-option__text"><span class="acw-option__title"><?php esc_html_e( 'Use a different billing address', 'aiolos-checkout-for-woocommerce' ); ?></span></span>
					</label>
					<div class="woocommerce-billing-fields acw-option__extra" data-acw-billing<?php echo $aiolos_same ? ' hidden' : ''; ?>>
						<div class="woocommerce-billing-fields__field-wrapper acw-fields">
							<?php Checkout::render_fields( 'billing', Checkout::billing_address_keys() ); ?>
						</div>
					</div>
				</li>
			</ul>
		</div>
	<?php endif; ?>

	<div class="acw-section acw-payment">
		<h2 class="acw-heading" id="acw-payment-heading"><?php esc_html_e( 'Payment', 'aiolos-checkout-for-woocommerce' ); ?></h2>
		<p class="acw-hint acw-hint--top"><?php esc_html_e( 'All transactions are secure and encrypted.', 'aiolos-checkout-for-woocommerce' ); ?></p>

		<?php
		if ( Settings::enabled( 'mobile_coupon' ) ) {
			// Phones: the summary (and its discount field) is folded, so the field is offered here too.
			Template::render(
				'checkout/coupon',
				array(
					'aiolos_coupon_id'    => 'acw-coupon-code-mobile',
					'aiolos_coupon_class' => 'acw-coupon--mobile',
				)
			);
		}
		?>

		<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
		<?php do_action( 'woocommerce_checkout_before_order_review' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
		<div id="order_review" class="woocommerce-checkout-review-order">
			<?php do_action( 'woocommerce_checkout_order_review' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
		</div>
		<?php do_action( 'woocommerce_checkout_after_order_review' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
	</div>

	<?php if ( count( $aiolos_keys ) > 1 ) : ?>
		<div class="acw-actions">
			<button type="button" class="acw-link acw-back" data-acw-goto="<?php echo esc_attr( $aiolos_prev ); ?>">
				<span aria-hidden="true">&larr;</span> <?php echo esc_html( Checkout::step_button_label( $aiolos_prev, 'back' ) ); ?>
			</button>
		</div>
	<?php endif; ?>
	<?php
	/**
	 * Fires at the bottom of the Payment step.
	 *
	 * @since 1.6.0
	 */
	do_action( 'aiolos_step_payment_bottom' );
	Checkout::slot( 'after_payment' );
	?>
</section>

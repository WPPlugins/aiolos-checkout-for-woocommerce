<?php
/**
 * Step 2: shipping method.
 *
 * Override: yourtheme/aiolos-checkout/checkout/step-shipping.php.
 *
 * @package AiolosCheckout
 *
 * @var WC_Checkout $checkout Checkout.
 * @var string      $mode     shipping or billing.
 * @var array       $steps    key => label.
 */

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;
?>
<section class="acw-step" data-step="shipping" id="acw-step-shipping" aria-labelledby="acw-shipping-heading">
	<?php
	/**
	 * Fires at the top of the Shipping step.
	 *
	 * @since 1.6.0
	 */
	do_action( 'aiolos_step_shipping_top' );
	Checkout::slot( 'before_shipping' );
	?>
	<?php Template::render( 'checkout/recap', array( 'rows' => array( 'contact', 'address' ) ) ); ?>

	<div class="acw-section">
		<h2 class="acw-heading" id="acw-shipping-heading"><?php esc_html_e( 'Shipping method', 'aiolos-checkout-for-woocommerce' ); ?></h2>
		<?php Template::render( 'checkout/shipping-methods' ); ?>
		<?php
		ob_start();

		/**
		 * Fires under the shipping methods, outside the part refreshed with the totals (Pro adds the
		 * delivery date and pickup locations here).
		 *
		 * @since 1.3.0
		 */
		do_action( 'aiolos_after_shipping_methods' );
		$aiolos_after_methods = (string) ob_get_clean();
		// Marked when something printed here: the step is then never skipped (see checkout.js).
		?>
		<div class="acw-after-methods" data-acw-after-methods="<?php echo '' !== trim( $aiolos_after_methods ) ? '1' : '0'; ?>">
			<?php echo $aiolos_after_methods; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- other code's output of aiolos_after_shipping_methods, printed as written. ?>
		</div>
	</div>

	<?php Template::render( 'checkout/order-notes', compact( 'checkout' ) ); ?>

	<?php
	/**
	 * Fires at the bottom of the Shipping step, above its buttons.
	 *
	 * @since 1.6.0
	 */
	do_action( 'aiolos_step_shipping_bottom' );
	Checkout::slot( 'after_shipping' );
	?>

	<div class="acw-actions acw-actions--split">
		<button type="button" class="acw-link acw-back" data-acw-goto="details">
			<span aria-hidden="true">&larr;</span> <?php echo esc_html( Checkout::step_button_label( 'details', 'back' ) ); ?>
		</button>
		<button type="button" class="acw-button acw-button--primary" data-acw-next="payment">
			<?php echo esc_html( Checkout::step_button_label( 'payment', 'next' ) ); ?>
		</button>
	</div>
</section>

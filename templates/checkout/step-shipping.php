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
	<?php Template::render( 'checkout/recap', array( 'rows' => array( 'contact', 'address' ) ) ); ?>

	<div class="acw-section">
		<h2 class="acw-heading" id="acw-shipping-heading"><?php esc_html_e( 'Shipping method', 'aiolos-checkout-for-woocommerce' ); ?></h2>
		<?php Template::render( 'checkout/shipping-methods' ); ?>
		<?php
		/**
		 * Fires under the shipping methods, outside the part refreshed with the totals (Pro adds the
		 * delivery date here).
		 *
		 * @since 1.3.0
		 */
		do_action( 'aiolos_after_shipping_methods' );
		?>
	</div>

	<?php Template::render( 'checkout/order-notes', compact( 'checkout' ) ); ?>

	<div class="acw-actions acw-actions--split">
		<button type="button" class="acw-link acw-back" data-acw-goto="details">
			<span aria-hidden="true">&larr;</span> <?php echo esc_html( Checkout::step_button_label( 'details', 'back' ) ); ?>
		</button>
		<button type="button" class="acw-button acw-button--primary" data-acw-next="payment">
			<?php echo esc_html( Checkout::step_button_label( 'payment', 'next' ) ); ?>
		</button>
	</div>
</section>

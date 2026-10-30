<?php
/**
 * Order notes and the fields other plugins add around them.
 *
 * Override: yourtheme/aiolos-checkout/checkout/order-notes.php.
 *
 * @package AiolosCheckout
 *
 * @var WC_Checkout $checkout Checkout.
 */

use AiolosCheckout\Checkout\Checkout;

defined( 'ABSPATH' ) || exit;

$aiolos_notes_on = apply_filters( 'woocommerce_enable_order_notes_field', 'yes' === get_option( 'woocommerce_enable_order_comments', 'yes' ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
$aiolos_has_note = '' !== (string) $checkout->get_value( 'order_comments' );
?>
<div class="acw-section woocommerce-additional-fields">
	<?php do_action( 'woocommerce_before_order_notes', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>

	<?php if ( $aiolos_notes_on ) : ?>
		<button type="button" class="acw-link acw-reveal" data-acw-reveal="acw-order-notes" aria-expanded="<?php echo $aiolos_has_note ? 'true' : 'false'; ?>" aria-controls="acw-order-notes"<?php echo $aiolos_has_note ? ' hidden' : ''; ?>>
			+ <?php esc_html_e( 'Add a note to your order', 'aiolos-checkout-for-woocommerce' ); ?>
		</button>
		<div class="woocommerce-additional-fields__field-wrapper acw-fields" id="acw-order-notes"<?php echo $aiolos_has_note ? '' : ' hidden'; ?>>
			<?php Checkout::render_fields( 'order' ); ?>
		</div>
	<?php endif; ?>

	<?php do_action( 'woocommerce_after_order_notes', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
</div>

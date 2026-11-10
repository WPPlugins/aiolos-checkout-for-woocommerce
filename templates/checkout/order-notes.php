<?php
/**
 * Order notes and the fields other plugins add around them. The before/after hooks fire even when
 * the notes are hidden: plugins print their own (sometimes hidden) inputs there, and WooCommerce
 * its order attribution fields.
 *
 * Only the notes field can be folded behind "Add a note"; other order fields (the shop's extra
 * fields, those of plugins) always show.
 *
 * Override: yourtheme/aiolos-checkout/checkout/order-notes.php.
 *
 * @package AiolosCheckout
 *
 * @var WC_Checkout $checkout Checkout.
 */

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

$aiolos_fields   = (array) $checkout->get_checkout_fields( 'order' );
$aiolos_notes_on = apply_filters( 'woocommerce_enable_order_notes_field', 'yes' === get_option( 'woocommerce_enable_order_comments', 'yes' ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
$aiolos_notes_on = $aiolos_notes_on && isset( $aiolos_fields['order_comments'] );
$aiolos_others   = array_values( array_diff( array_keys( $aiolos_fields ), array( 'order_comments' ) ) );
$aiolos_has_note = '' !== (string) $checkout->get_value( 'order_comments' );
$aiolos_folded   = 'collapsed' === Settings::get( 'order_notes' ) && ! $aiolos_has_note;
?>
<div class="acw-section woocommerce-additional-fields">
	<?php do_action( 'woocommerce_before_order_notes', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>

	<?php if ( $aiolos_others ) : ?>
		<div class="woocommerce-additional-fields__field-wrapper acw-fields acw-order-fields">
			<?php Checkout::render_fields( 'order', $aiolos_others ); ?>
		</div>
	<?php endif; ?>

	<?php if ( $aiolos_notes_on ) : ?>
		<?php if ( $aiolos_folded ) : ?>
			<button type="button" class="acw-link acw-reveal" data-acw-reveal="acw-order-notes" aria-expanded="false" aria-controls="acw-order-notes">
				+ <?php esc_html_e( 'Add a note to your order', 'aiolos-checkout-for-woocommerce' ); ?>
			</button>
		<?php endif; ?>
		<div class="woocommerce-additional-fields__field-wrapper acw-fields" id="acw-order-notes"<?php echo $aiolos_folded ? ' hidden' : ''; ?>>
			<?php Checkout::render_fields( 'order', array( 'order_comments' ) ); ?>
		</div>
	<?php endif; ?>

	<?php do_action( 'woocommerce_after_order_notes', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
</div>

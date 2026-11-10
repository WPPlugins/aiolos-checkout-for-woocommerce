<?php
/**
 * The order summary. Replaces WooCommerce's checkout/review-order.php on this checkout, so it is
 * also the `.woocommerce-checkout-review-order-table` fragment of update_order_review: keep the
 * root element and that class.
 *
 * Totals are a real table and the review-order actions fire, so rows other plugins add (fees,
 * deposits, gift cards, points) show here as on the classic checkout. The shipping ones
 * (woocommerce_review_order_before_shipping / _after_shipping) fire in the Shipping step instead,
 * under the rates (checkout/shipping-methods.php): what plugins print there is about choosing.
 *
 * Override: yourtheme/aiolos-checkout/checkout/review-order.php.
 *
 * @package AiolosCheckout
 */

use AiolosCheckout\Cart\CartItem;
use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Rewards\Rewards;
use AiolosCheckout\Settings;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;

$aiolos_cart   = WC()->cart;
$aiolos_edit   = Settings::enabled( 'checkout_edit_cart' );
$aiolos_remove = Settings::enabled( 'summary_remove_button' );
$aiolos_links  = Settings::enabled( 'summary_item_links' );
$aiolos_saving = Settings::enabled( 'summary_show_savings' );
$aiolos_guess  = Checkout::totals_estimated();

/**
 * Filters the label of the summary's shipping row.
 *
 * @since 1.6.0
 *
 * @param string $label Label.
 */
$aiolos_ship_label = (string) apply_filters( 'aiolos_summary_shipping_label', __( 'Shipping', 'aiolos-checkout-for-woocommerce' ) );
?>
<div class="shop_table woocommerce-checkout-review-order-table acw-review">
	<?php
	if ( Settings::enabled( 'rewards_at_checkout' ) ) {
		// The side cart's free shipping / rewards bar, refreshed with the summary.
		Template::render( 'side-cart/rewards', array( 'progress' => Rewards::progress() ) );
	}
	?>
	<table class="acw-items">
		<caption class="acw-visually-hidden"><?php esc_html_e( 'Products in your order', 'aiolos-checkout-for-woocommerce' ); ?></caption>
		<tbody>
			<?php do_action( 'woocommerce_review_order_before_cart_contents' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
			<?php
			foreach ( $aiolos_cart->get_cart() as $aiolos_key => $aiolos_item ) :
				$aiolos_product = apply_filters( 'woocommerce_cart_item_product', $aiolos_item['data'], $aiolos_item, $aiolos_key ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
				if ( ! $aiolos_product || ! $aiolos_product->exists() || $aiolos_item['quantity'] <= 0 || ! apply_filters( 'woocommerce_checkout_cart_item_visible', true, $aiolos_item, $aiolos_key ) ) { // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
					continue;
				}
				$aiolos_view = CartItem::view( $aiolos_item, (string) $aiolos_key );
				// Images that filters put in the name (themes do, for their own cart) are left out: the summary has its own.
				$aiolos_name = preg_replace( '#<img\b[^>]*>#i', '', (string) $aiolos_view['name'] );
				$aiolos_url  = $aiolos_links ? (string) $aiolos_view['link'] : '';
				if ( '' !== $aiolos_url && false === stripos( $aiolos_name, '<a ' ) ) {
					$aiolos_name = '<a href="' . esc_url( $aiolos_url ) . '">' . $aiolos_name . '</a>';
				}
				$aiolos_qty       = (float) $aiolos_view['quantity'];
				$aiolos_qty_text  = wc_stock_amount( $aiolos_qty );
				$aiolos_editable  = $aiolos_edit && $aiolos_view['editable'];
				$aiolos_removable = $aiolos_edit && $aiolos_remove && $aiolos_view['removable'];
				$aiolos_classes   = trim( 'acw-item ' . (string) $aiolos_view['class'] . ( $aiolos_view['child'] ? ' acw-item--child' : '' ) );
				?>
				<tr class="<?php echo esc_attr( $aiolos_classes ); ?>">
					<td class="acw-item__media">
						<span class="acw-item__thumb"><?php echo wp_kses_post( (string) $aiolos_view['thumbnail'] ); ?></span>
						<span class="acw-item__qty" aria-label="<?php esc_attr_e( 'Quantity', 'aiolos-checkout-for-woocommerce' ); ?>"><?php echo esc_html( (string) $aiolos_qty_text ); ?></span>
					</td>
					<td class="acw-item__info product-name">
						<span class="acw-item__name"><?php echo wp_kses_post( $aiolos_name ); ?></span>
						<?php if ( '' !== (string) $aiolos_view['meta'] ) : ?>
							<span class="acw-item__meta"><?php echo esc_html( (string) $aiolos_view['meta'] ); ?></span>
						<?php endif; ?>
						<?php if ( ! $aiolos_view['child'] && ( $aiolos_editable || $aiolos_removable ) ) : ?>
							<span class="acw-item__edit" data-key="<?php echo esc_attr( $aiolos_key ); ?>" data-qty="<?php echo esc_attr( (string) $aiolos_qty_text ); ?>" data-min="<?php echo esc_attr( (string) $aiolos_view['min'] ); ?>" data-max="<?php echo esc_attr( (string) $aiolos_view['max'] ); ?>" data-step="<?php echo esc_attr( (string) $aiolos_view['step'] ); ?>" data-remove="<?php echo $aiolos_removable ? '1' : '0'; ?>">
								<?php if ( $aiolos_editable ) : ?>
									<span class="acw-stepper" role="group" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Quantity of %s', 'aiolos-checkout-for-woocommerce' ), $aiolos_view['base_name'] ) ); ?>">
										<button type="button" class="acw-stepper__btn" data-acw-co-qty="-1" aria-label="<?php esc_attr_e( 'Decrease quantity', 'aiolos-checkout-for-woocommerce' ); ?>" <?php disabled( ! $aiolos_removable && $aiolos_qty - (float) $aiolos_view['step'] < (float) $aiolos_view['min'] ); ?>>&minus;</button>
										<span class="acw-stepper__value"><?php echo esc_html( (string) $aiolos_qty_text ); ?></span>
										<button type="button" class="acw-stepper__btn" data-acw-co-qty="1" aria-label="<?php esc_attr_e( 'Increase quantity', 'aiolos-checkout-for-woocommerce' ); ?>" <?php disabled( (float) $aiolos_view['max'] > 0 && $aiolos_qty + (float) $aiolos_view['step'] > (float) $aiolos_view['max'] ); ?>>+</button>
									</span>
								<?php endif; ?>
								<?php if ( $aiolos_removable ) : ?>
									<button type="button" class="acw-link acw-item__remove" data-acw-co-remove aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Remove %s from cart', 'aiolos-checkout-for-woocommerce' ), $aiolos_view['base_name'] ) ); ?>"><?php esc_html_e( 'Remove', 'aiolos-checkout-for-woocommerce' ); ?></button>
								<?php endif; ?>
							</span>
						<?php endif; ?>
					</td>
					<td class="acw-item__price product-total">
						<?php if ( $aiolos_saving && '' !== (string) $aiolos_view['regular'] ) : ?>
							<del class="acw-item__regular"><span class="acw-visually-hidden"><?php esc_html_e( 'Regular price:', 'aiolos-checkout-for-woocommerce' ); ?></span> <?php echo wp_kses_post( (string) $aiolos_view['regular'] ); ?></del>
						<?php endif; ?>
						<?php echo wp_kses_post( (string) $aiolos_view['subtotal'] ); ?>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php do_action( 'woocommerce_review_order_after_cart_contents' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
		</tbody>
	</table>

	<?php Template::render( 'checkout/coupon', array( 'aiolos_coupon_id' => 'acw-coupon-code' ) ); ?>

	<table class="acw-totals">
		<caption class="acw-visually-hidden"><?php esc_html_e( 'Order totals', 'aiolos-checkout-for-woocommerce' ); ?></caption>
		<tbody>
			<tr class="cart-subtotal">
				<th scope="row"><?php esc_html_e( 'Subtotal', 'aiolos-checkout-for-woocommerce' ); ?></th>
				<td><?php wc_cart_totals_subtotal_html(); ?></td>
			</tr>

			<?php foreach ( $aiolos_cart->get_coupons() as $aiolos_code => $aiolos_coupon ) : ?>
				<tr class="cart-discount coupon-<?php echo esc_attr( sanitize_title( $aiolos_code ) ); ?>">
					<th scope="row"><?php wc_cart_totals_coupon_label( $aiolos_coupon ); ?></th>
					<td class="acw-saving"><?php wc_cart_totals_coupon_html( $aiolos_coupon ); ?></td>
				</tr>
			<?php endforeach; ?>

			<?php if ( $aiolos_cart->needs_shipping() && $aiolos_cart->show_shipping() ) : ?>
				<?php
				$aiolos_packages = WC()->shipping()->get_packages();
				$aiolos_chosen   = (array) WC()->session->get( 'chosen_shipping_methods', array() );
				$aiolos_ship     = null;
				foreach ( $aiolos_packages as $aiolos_i => $aiolos_package ) {
					$aiolos_rate = $aiolos_package['rates'][ $aiolos_chosen[ $aiolos_i ] ?? '' ] ?? null;
					if ( $aiolos_rate ) {
						$aiolos_ship = (float) $aiolos_ship + (float) $aiolos_rate->get_cost() + ( $aiolos_cart->display_prices_including_tax() ? array_sum( array_map( 'floatval', (array) $aiolos_rate->get_taxes() ) ) : 0 );
					}
				}
				?>
				<tr class="shipping acw-shipping-total">
					<th scope="row"><?php echo esc_html( $aiolos_ship_label ); ?></th>
					<?php if ( null === $aiolos_ship ) : ?>
						<td class="acw-muted"><?php esc_html_e( 'Calculated at next step', 'aiolos-checkout-for-woocommerce' ); ?></td>
					<?php elseif ( $aiolos_ship > 0 ) : ?>
						<td><?php echo wp_kses_post( wc_price( $aiolos_ship ) ); ?></td>
					<?php else : ?>
						<td class="acw-saving acw-free"><?php esc_html_e( 'FREE', 'aiolos-checkout-for-woocommerce' ); ?></td>
					<?php endif; ?>
				</tr>
			<?php elseif ( $aiolos_cart->needs_shipping() ) : ?>
				<tr class="shipping acw-shipping-total">
					<th scope="row"><?php echo esc_html( $aiolos_ship_label ); ?></th>
					<td class="acw-muted"><?php esc_html_e( 'Calculated at next step', 'aiolos-checkout-for-woocommerce' ); ?></td>
				</tr>
			<?php endif; ?>

			<?php foreach ( $aiolos_cart->get_fees() as $aiolos_fee ) : ?>
				<tr class="fee<?php echo (float) $aiolos_fee->total < 0 ? ' acw-saving-row' : ''; ?>">
					<th scope="row"><?php echo esc_html( $aiolos_fee->name ); ?></th>
					<td<?php echo (float) $aiolos_fee->total < 0 ? ' class="acw-saving"' : ''; ?>><?php wc_cart_totals_fee_html( $aiolos_fee ); ?></td>
				</tr>
			<?php endforeach; ?>

			<?php if ( wc_tax_enabled() && ! $aiolos_cart->display_prices_including_tax() ) : ?>
				<?php if ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ) : ?>
					<?php foreach ( $aiolos_cart->get_tax_totals() as $aiolos_code => $aiolos_tax ) : ?>
						<tr class="tax-rate tax-rate-<?php echo esc_attr( sanitize_title( $aiolos_code ) ); ?>">
							<th scope="row"><?php echo esc_html( $aiolos_tax->label ); ?></th>
							<td><?php echo wp_kses_post( $aiolos_tax->formatted_amount ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php else : ?>
					<tr class="tax-total">
						<th scope="row"><?php echo $aiolos_guess ? esc_html__( 'Estimated tax', 'aiolos-checkout-for-woocommerce' ) : esc_html( WC()->countries->tax_or_vat() ); ?></th>
						<td><?php wc_cart_totals_taxes_total_html(); ?></td>
					</tr>
				<?php endif; ?>
			<?php endif; ?>

			<?php do_action( 'woocommerce_review_order_before_order_total' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
			<tr class="order-total">
				<th scope="row"><?php echo $aiolos_guess ? esc_html__( 'Estimated total', 'aiolos-checkout-for-woocommerce' ) : esc_html__( 'Total', 'aiolos-checkout-for-woocommerce' ); ?></th>
				<td><?php wc_cart_totals_order_total_html(); ?></td>
			</tr>
			<?php $aiolos_saved = $aiolos_saving ? Checkout::order_savings() : 0.0; ?>
			<?php if ( $aiolos_saved > 0 ) : ?>
				<tr class="acw-you-save">
					<th scope="row"><?php esc_html_e( 'You save', 'aiolos-checkout-for-woocommerce' ); ?></th>
					<td class="acw-saving"><?php echo wp_kses_post( wc_price( $aiolos_saved ) ); ?></td>
				</tr>
			<?php endif; ?>
			<?php do_action( 'woocommerce_review_order_after_order_total' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
		</tbody>
	</table>
</div>

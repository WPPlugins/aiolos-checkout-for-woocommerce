<?php
/**
 * The order summary. Replaces WooCommerce's checkout/review-order.php on this checkout, so it is
 * also the `.woocommerce-checkout-review-order-table` fragment of update_order_review: keep the
 * root element and that class.
 *
 * Totals are a real table and every review-order action fires, so rows other plugins add (fees,
 * deposits, gift cards, points) show here as on the classic checkout.
 *
 * Override: yourtheme/aiolos-checkout/checkout/review-order.php.
 *
 * @package AiolosCheckout
 */

use AiolosCheckout\Cart\CartItem;
use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

$aiolos_cart = WC()->cart;
$aiolos_edit = Settings::enabled( 'checkout_edit_cart' );
?>
<div class="shop_table woocommerce-checkout-review-order-table acw-review">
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
				$aiolos_meta = CartItem::meta_line( $aiolos_item );
				?>
				<tr class="<?php echo esc_attr( apply_filters( 'woocommerce_cart_item_class', 'cart_item acw-item', $aiolos_item, $aiolos_key ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>">
					<td class="acw-item__media">
						<span class="acw-item__thumb"><?php echo wp_kses_post( CartItem::thumbnail( $aiolos_item, $aiolos_key ) ); ?></span>
						<span class="acw-item__qty" aria-label="<?php esc_attr_e( 'Quantity', 'aiolos-checkout-for-woocommerce' ); ?>"><?php echo esc_html( (string) $aiolos_item['quantity'] ); ?></span>
					</td>
					<td class="acw-item__info product-name">
						<span class="acw-item__name"><?php echo wp_kses_post( CartItem::name( $aiolos_item, $aiolos_key ) ); ?></span>
						<?php if ( '' !== $aiolos_meta ) : ?>
							<span class="acw-item__meta"><?php echo esc_html( $aiolos_meta ); ?></span>
						<?php endif; ?>
						<?php
						if ( $aiolos_edit && ! CartItem::is_child_item( $aiolos_item ) ) :
							$aiolos_editable = CartItem::quantity_editable( $aiolos_item, $aiolos_key );
							$aiolos_max      = CartItem::max_quantity( $aiolos_item );
							$aiolos_name     = wp_strip_all_tags( CartItem::base_name( $aiolos_item ) );
							?>
							<span class="acw-item__edit" data-key="<?php echo esc_attr( $aiolos_key ); ?>" data-qty="<?php echo esc_attr( (string) $aiolos_item['quantity'] ); ?>">
								<?php if ( $aiolos_editable ) : ?>
									<span class="acw-stepper" role="group" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Quantity of %s', 'aiolos-checkout-for-woocommerce' ), $aiolos_name ) ); ?>">
										<button type="button" class="acw-stepper__btn" data-acw-co-qty="-1" aria-label="<?php esc_attr_e( 'Decrease quantity', 'aiolos-checkout-for-woocommerce' ); ?>">&minus;</button>
										<span class="acw-stepper__value"><?php echo esc_html( (string) $aiolos_item['quantity'] ); ?></span>
										<button type="button" class="acw-stepper__btn" data-acw-co-qty="1" aria-label="<?php esc_attr_e( 'Increase quantity', 'aiolos-checkout-for-woocommerce' ); ?>" <?php disabled( $aiolos_max && $aiolos_item['quantity'] >= $aiolos_max ); ?>>+</button>
									</span>
								<?php endif; ?>
								<button type="button" class="acw-link acw-item__remove" data-acw-co-remove aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Remove %s from cart', 'aiolos-checkout-for-woocommerce' ), $aiolos_name ) ); ?>"><?php esc_html_e( 'Remove', 'aiolos-checkout-for-woocommerce' ); ?></button>
							</span>
						<?php endif; ?>
					</td>
					<td class="acw-item__price product-total">
						<?php echo wp_kses_post( CartItem::subtotal( $aiolos_item, $aiolos_key ) ); ?>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php do_action( 'woocommerce_review_order_after_cart_contents' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
		</tbody>
	</table>

	<?php if ( Settings::enabled( 'show_coupon' ) && wc_coupons_enabled() ) : ?>
		<div class="acw-coupon" data-acw-coupon>
			<label class="acw-visually-hidden" for="acw-coupon-code"><?php esc_html_e( 'Discount code', 'aiolos-checkout-for-woocommerce' ); ?></label>
			<input type="text" id="acw-coupon-code" class="acw-coupon__input" placeholder="<?php esc_attr_e( 'Discount code', 'aiolos-checkout-for-woocommerce' ); ?>" autocomplete="off" autocapitalize="characters" spellcheck="false">
			<button type="button" class="acw-button acw-coupon__apply" data-acw-apply-coupon><?php esc_html_e( 'Apply', 'aiolos-checkout-for-woocommerce' ); ?></button>
			<p class="acw-coupon__message" role="status" aria-live="polite"></p>
		</div>
	<?php endif; ?>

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
				<?php do_action( 'woocommerce_review_order_before_shipping' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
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
					<th scope="row"><?php esc_html_e( 'Shipping', 'aiolos-checkout-for-woocommerce' ); ?></th>
					<?php if ( null === $aiolos_ship ) : ?>
						<td class="acw-muted"><?php esc_html_e( 'Calculated at next step', 'aiolos-checkout-for-woocommerce' ); ?></td>
					<?php elseif ( $aiolos_ship > 0 ) : ?>
						<td><?php echo wp_kses_post( wc_price( $aiolos_ship ) ); ?></td>
					<?php else : ?>
						<td class="acw-saving acw-free"><?php esc_html_e( 'FREE', 'aiolos-checkout-for-woocommerce' ); ?></td>
					<?php endif; ?>
				</tr>
				<?php do_action( 'woocommerce_review_order_after_shipping' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
			<?php elseif ( $aiolos_cart->needs_shipping() ) : ?>
				<tr class="shipping acw-shipping-total">
					<th scope="row"><?php esc_html_e( 'Shipping', 'aiolos-checkout-for-woocommerce' ); ?></th>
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
						<th scope="row"><?php echo esc_html( WC()->countries->tax_or_vat() ); ?></th>
						<td><?php wc_cart_totals_taxes_total_html(); ?></td>
					</tr>
				<?php endif; ?>
			<?php endif; ?>

			<?php do_action( 'woocommerce_review_order_before_order_total' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
			<tr class="order-total">
				<th scope="row"><?php esc_html_e( 'Total', 'aiolos-checkout-for-woocommerce' ); ?></th>
				<td><?php wc_cart_totals_order_total_html(); ?></td>
			</tr>
			<?php do_action( 'woocommerce_review_order_after_order_total' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
		</tbody>
	</table>
</div>

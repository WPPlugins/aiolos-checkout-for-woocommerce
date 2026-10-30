<?php
/**
 * Shipping rates of the cart, as selectable cards. Also the `.acw-shipping-methods` fragment of
 * update_order_review: keep the root element and its class.
 *
 * The inputs keep WooCommerce's names (shipping_method[n]) and class, so WooCommerce's checkout.js
 * sends the choice with every update and with the order. `woocommerce_after_shipping_rate` fires
 * under each rate, where pickup-point selectors (BOX NOW, ACS, ELTA, Geniki, Omniva…) print.
 *
 * Override: yourtheme/aiolos-checkout/checkout/shipping-methods.php.
 *
 * @package AiolosCheckout
 */

defined( 'ABSPATH' ) || exit;

$aiolos_packages = WC()->shipping()->get_packages();
$aiolos_chosen   = (array) WC()->session->get( 'chosen_shipping_methods', array() );
$aiolos_incl_tax = WC()->cart->display_prices_including_tax();
$aiolos_has_any  = false;
?>
<div class="acw-shipping-methods">
	<?php if ( ! WC()->cart->needs_shipping() ) : ?>
		<p class="acw-muted"><?php esc_html_e( 'Nothing in your order needs shipping.', 'aiolos-checkout-for-woocommerce' ); ?></p>
	<?php elseif ( ! WC()->cart->show_shipping() || ! $aiolos_packages ) : ?>
		<p class="acw-muted"><?php esc_html_e( 'Enter your shipping address to see the shipping options.', 'aiolos-checkout-for-woocommerce' ); ?></p>
	<?php else : ?>
		<?php
		foreach ( $aiolos_packages as $aiolos_index => $aiolos_package ) :
			$aiolos_rates         = (array) ( $aiolos_package['rates'] ?? array() );
			$aiolos_chosen_method = isset( $aiolos_chosen[ $aiolos_index ] ) ? (string) $aiolos_chosen[ $aiolos_index ] : '';
			if ( ! isset( $aiolos_rates[ $aiolos_chosen_method ] ) && $aiolos_rates ) {
				$aiolos_chosen_method = (string) key( $aiolos_rates );
			}
			$aiolos_has_any = $aiolos_has_any || (bool) $aiolos_rates;
			?>
			<div class="acw-shipping-package" data-index="<?php echo esc_attr( (string) $aiolos_index ); ?>">
				<?php if ( count( $aiolos_packages ) > 1 ) : ?>
					<?php
					/* translators: %d: shipping package number */
					$aiolos_package_name = apply_filters( 'woocommerce_shipping_package_name', ( ( (int) $aiolos_index + 1 ) > 1 ) ? sprintf( _x( 'Shipping %d', 'shipping packages', 'woocommerce' ), ( (int) $aiolos_index + 1 ) ) : _x( 'Shipping', 'shipping packages', 'woocommerce' ), $aiolos_index, $aiolos_package ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.WP.I18n.TextDomainMismatch
					?>
					<h3 class="acw-subheading"><?php echo wp_kses_post( $aiolos_package_name ); ?></h3>
				<?php endif; ?>

				<?php if ( $aiolos_rates ) : ?>
					<ul class="acw-options woocommerce-shipping-methods" id="shipping_method">
						<?php
						foreach ( $aiolos_rates as $aiolos_rate ) :
							$aiolos_id    = 'shipping_method_' . $aiolos_index . '_' . sanitize_title( $aiolos_rate->get_id() );
							$aiolos_cost  = (float) $aiolos_rate->get_cost();
							$aiolos_cost += $aiolos_incl_tax ? array_sum( array_map( 'floatval', (array) $aiolos_rate->get_taxes() ) ) : 0;
							$aiolos_meta  = $aiolos_rate->get_meta_data();
							$aiolos_desc  = (string) ( $aiolos_meta['description'] ?? ( $aiolos_meta['delivery_time'] ?? '' ) );
							?>
							<li class="acw-option<?php echo $aiolos_rate->get_id() === $aiolos_chosen_method ? ' is-selected' : ''; ?>">
								<input type="radio" name="shipping_method[<?php echo esc_attr( (string) $aiolos_index ); ?>]" data-index="<?php echo esc_attr( (string) $aiolos_index ); ?>" id="<?php echo esc_attr( $aiolos_id ); ?>" value="<?php echo esc_attr( $aiolos_rate->get_id() ); ?>" class="shipping_method acw-option__input" <?php checked( $aiolos_rate->get_id(), $aiolos_chosen_method ); ?>>
								<label for="<?php echo esc_attr( $aiolos_id ); ?>" class="acw-option__label">
									<span class="acw-option__radio" aria-hidden="true"></span>
									<span class="acw-option__text">
										<span class="acw-option__title"><?php echo esc_html( $aiolos_rate->get_label() ); ?></span>
										<?php if ( '' !== $aiolos_desc ) : ?>
											<span class="acw-option__desc"><?php echo esc_html( wp_strip_all_tags( $aiolos_desc ) ); ?></span>
										<?php endif; ?>
									</span>
									<span class="acw-option__price<?php echo $aiolos_cost > 0 ? '' : ' is-free'; ?>">
										<?php echo $aiolos_cost > 0 ? wp_kses_post( wc_price( $aiolos_cost ) ) : esc_html__( 'Free', 'aiolos-checkout-for-woocommerce' ); ?>
									</span>
								</label>
								<?php // Pickup-point selectors and notes print here, as WooCommerce prints them; an empty box is hidden. ?>
								<div class="acw-option__extra" data-acw-extra>
									<?php do_action( 'woocommerce_after_shipping_rate', $aiolos_rate, $aiolos_index ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<div class="acw-notice acw-notice--warning">
						<?php echo wp_kses_post( apply_filters( 'woocommerce_no_shipping_available_html', __( 'There are no shipping options available. Please ensure that your address has been entered correctly, or contact us if you need any help.', 'woocommerce' ) ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.WP.I18n.TextDomainMismatch ?>
					</div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	<?php endif; ?>
</div>

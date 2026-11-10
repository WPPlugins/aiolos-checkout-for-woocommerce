<?php
/**
 * Shipping rates of the cart, as selectable cards. Also the `.acw-shipping-methods` fragment of
 * update_order_review: keep the root element and its class.
 *
 * The markup is WooCommerce's cart-shipping.php contract, so carrier plugins (pickup points,
 * lockers) find what they look for: ul#shipping_method.woocommerce-shipping-methods > li >
 * input.shipping_method (name shipping_method[n], id shipping_method_n_rate, data-index) and a
 * label[for] holding wc_cart_totals_shipping_method_label() (with its full-label filter: icons,
 * delivery estimates and converted prices of other plugins stay). `woocommerce_after_shipping_rate`
 * fires inside each li, and `woocommerce_review_order_before_shipping` / `_after_shipping` fire once
 * under the rates (not in the summary), where plugins print their pickup-point buttons and notes.
 *
 * Override: yourtheme/aiolos-checkout/checkout/shipping-methods.php.
 *
 * @package AiolosCheckout
 */

use AiolosCheckout\Checkout\Checkout;

defined( 'ABSPATH' ) || exit;

$aiolos_packages = WC()->shipping()->get_packages();
$aiolos_chosen   = (array) WC()->session->get( 'chosen_shipping_methods', array() );
$aiolos_shows    = WC()->cart->needs_shipping() && WC()->cart->show_shipping();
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
			$aiolos_chosen_method = isset( $aiolos_chosen[ $aiolos_index ] ) && is_scalar( $aiolos_chosen[ $aiolos_index ] ) ? (string) $aiolos_chosen[ $aiolos_index ] : '';
			if ( ! isset( $aiolos_rates[ $aiolos_chosen_method ] ) && $aiolos_rates ) {
				// WooCommerce's own fallback, which also stores it, so the radio and the totals agree.
				$aiolos_chosen_method = (string) wc_get_chosen_shipping_method_for_package( $aiolos_index, $aiolos_package );
				if ( ! isset( $aiolos_rates[ $aiolos_chosen_method ] ) ) {
					$aiolos_chosen_method = (string) key( $aiolos_rates );
				}
			}
			?>
			<div class="acw-shipping-package woocommerce-shipping-totals shipping" data-index="<?php echo esc_attr( (string) $aiolos_index ); ?>">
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
							$aiolos_parts = Checkout::shipping_label_parts( $aiolos_rate );
							$aiolos_free  = (float) $aiolos_rate->get_cost() <= 0;
							$aiolos_meta  = $aiolos_rate->get_meta_data();
							$aiolos_desc  = $aiolos_meta['description'] ?? ( $aiolos_meta['delivery_time'] ?? '' );
							$aiolos_desc  = is_scalar( $aiolos_desc ) ? wp_strip_all_tags( (string) $aiolos_desc ) : '';
							// Carrier plugins print under the rate (pickup-point pickers, notes): collected so table
							// rows can be kept in a table and an empty box left out.
							ob_start();
							do_action( 'woocommerce_after_shipping_rate', $aiolos_rate, $aiolos_index ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
							$aiolos_extra = Checkout::contain_table_rows( (string) ob_get_clean() );
							?>
							<li class="acw-option<?php echo $aiolos_rate->get_id() === $aiolos_chosen_method ? ' is-selected' : ''; ?>">
								<input type="radio" name="shipping_method[<?php echo esc_attr( (string) $aiolos_index ); ?>]" data-index="<?php echo esc_attr( (string) $aiolos_index ); ?>" id="<?php echo esc_attr( $aiolos_id ); ?>" value="<?php echo esc_attr( $aiolos_rate->get_id() ); ?>" class="shipping_method acw-option__input" <?php checked( $aiolos_rate->get_id(), $aiolos_chosen_method ); ?>>
								<label for="<?php echo esc_attr( $aiolos_id ); ?>" class="acw-option__label">
									<span class="acw-option__radio" aria-hidden="true"></span>
									<span class="acw-option__text">
										<span class="acw-option__title"><?php echo wp_kses_post( $aiolos_parts['title'] ); ?></span>
										<?php if ( '' !== $aiolos_desc ) : ?>
											<span class="acw-option__desc"><?php echo esc_html( $aiolos_desc ); ?></span>
										<?php endif; ?>
									</span>
									<?php if ( '' !== $aiolos_parts['price'] ) : ?>
										<span class="acw-option__price"><?php echo wp_kses_post( $aiolos_parts['price'] ); ?></span>
									<?php elseif ( $aiolos_free ) : ?>
										<span class="acw-option__price is-free"><?php esc_html_e( 'Free', 'aiolos-checkout-for-woocommerce' ); ?></span>
									<?php endif; ?>
								</label>
								<div class="acw-option__extra" data-acw-extra<?php echo '' === trim( $aiolos_extra ) ? ' hidden' : ''; ?>>
									<?php echo $aiolos_extra; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- other plugins' output of woocommerce_after_shipping_rate, printed as WooCommerce prints it. ?>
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

	<?php
	if ( $aiolos_shows ) :
		// The summary's shipping hooks belong with the shipping choice: plugins print rows here
		// (pickup-point buttons, delivery notes). Once, under the rates.
		ob_start();
		do_action( 'woocommerce_review_order_before_shipping' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		do_action( 'woocommerce_review_order_after_shipping' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		$aiolos_hooked = (string) ob_get_clean();
		if ( '' !== trim( $aiolos_hooked ) ) :
			?>
			<div class="acw-shipping-hooks">
				<?php echo Checkout::contain_table_rows( $aiolos_hooked ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- other plugins' output of WooCommerce's review-order shipping hooks, printed as WooCommerce prints it. ?>
			</div>
			<?php
		endif;
	endif;
	?>
</div>

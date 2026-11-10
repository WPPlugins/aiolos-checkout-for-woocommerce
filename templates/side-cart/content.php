<?php
/**
 * The side cart's content. Also its cart fragment: keep the root element and its class.
 *
 * Override: yourtheme/aiolos-checkout/side-cart/content.php.
 *
 * @package AiolosCheckout
 *
 * @var string $nonce Nonce for the side cart's requests.
 */

use AiolosCheckout\Cart\CartItem;
use AiolosCheckout\Rewards\Rewards;
use AiolosCheckout\Settings;
use AiolosCheckout\SideCart\CartButton;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;

$aiolos_cart  = WC()->cart;
$aiolos_items = $aiolos_cart ? $aiolos_cart->get_cart() : array();
$aiolos_low   = absint( Settings::get( 'side_cart_low_stock' ) );
$aiolos_trust = Settings::lines( 'side_cart_trust' );
$aiolos_count = $aiolos_cart ? (int) $aiolos_cart->get_cart_contents_count() : 0;
$aiolos_image = absint( Settings::get( 'side_cart_empty_image' ) );
?>
<div class="acw-sc-content" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-count="<?php echo esc_attr( (string) $aiolos_count ); ?>" data-label="<?php echo esc_attr( CartButton::label( $aiolos_count ) ); ?>">
	<?php if ( ! $aiolos_items ) : ?>
		<div class="acw-sc__empty">
			<?php if ( $aiolos_image && wp_attachment_is_image( $aiolos_image ) ) : ?>
				<span class="acw-sc__empty-image"><?php echo wp_get_attachment_image( $aiolos_image, 'medium', false, array( 'alt' => '' ) ); ?></span>
			<?php else : ?>
				<span class="acw-sc__empty-icon" aria-hidden="true">
					<svg width="34" height="34" viewBox="0 0 24 24"><path fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" d="M6 7h12l-1 13H7L6 7Zm3 0V6a3 3 0 0 1 6 0v1"/></svg>
				</span>
			<?php endif; ?>
			<p class="acw-sc__empty-title"><?php esc_html_e( 'Your cart is empty', 'aiolos-checkout-for-woocommerce' ); ?></p>
			<a class="acw-sc-button acw-sc-button--primary" href="<?php echo esc_url( apply_filters( 'woocommerce_return_to_shop_redirect', wc_get_page_permalink( 'shop' ) ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>" data-acw-sc-close>
				<?php esc_html_e( 'Continue shopping', 'aiolos-checkout-for-woocommerce' ); ?>
			</a>
			<?php
			/**
			 * Fires in the empty side cart.
			 *
			 * @since 1.0.0
			 */
			do_action( 'aiolos_side_cart_empty' );
			?>
		</div>
	<?php else : ?>
		<div class="acw-sc__scroll">
			<?php Template::render( 'side-cart/rewards', array( 'progress' => Rewards::progress() ) ); ?>

			<ul class="acw-sc__items">
				<?php
				foreach ( $aiolos_items as $aiolos_key => $aiolos_item ) :
					$aiolos_product = apply_filters( 'woocommerce_cart_item_product', $aiolos_item['data'], $aiolos_item, $aiolos_key ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
					if ( ! $aiolos_product || ! $aiolos_product->exists() || $aiolos_item['quantity'] <= 0 || ! apply_filters( 'woocommerce_widget_cart_item_visible', true, $aiolos_item, $aiolos_key ) ) { // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
						continue;
					}
					$aiolos_view      = CartItem::view( $aiolos_item, $aiolos_key );
					$aiolos_link      = $aiolos_view['link'];
					$aiolos_meta      = $aiolos_view['meta'];
					$aiolos_regular   = $aiolos_view['regular'];
					$aiolos_sale      = $aiolos_view['sale_percent'];
					$aiolos_badge     = CartItem::stock_badge( $aiolos_item, $aiolos_low );
					$aiolos_editable  = $aiolos_view['editable'];
					$aiolos_max       = CartItem::max_quantity( $aiolos_item );
					$aiolos_name      = $aiolos_view['base_name'];
					$aiolos_removable = $aiolos_view['removable'] && apply_filters( 'aiolos_side_cart_item_removable', true, $aiolos_item, $aiolos_key ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
					$aiolos_step      = (float) $aiolos_view['step'];
					$aiolos_qty       = (float) $aiolos_item['quantity'];
					// The lowest the stepper goes: 0 removes the item, unless it cannot be removed.
					$aiolos_floor = $aiolos_removable ? 0 : max( (float) $aiolos_view['min'], $aiolos_step );
					?>
					<li class="acw-sc-item <?php echo esc_attr( $aiolos_view['class'] ); ?>" data-key="<?php echo esc_attr( $aiolos_key ); ?>" data-qty="<?php echo esc_attr( (string) $aiolos_item['quantity'] ); ?>">
						<div class="acw-sc-item__thumb">
							<?php if ( $aiolos_link ) : ?>
								<a href="<?php echo esc_url( $aiolos_link ); ?>" tabindex="-1" aria-hidden="true"><?php echo wp_kses_post( $aiolos_view['thumbnail'] ); ?></a>
							<?php else : ?>
								<?php echo wp_kses_post( $aiolos_view['thumbnail'] ); ?>
							<?php endif; ?>
						</div>
						<div class="acw-sc-item__body">
							<div class="acw-sc-item__top">
								<p class="acw-sc-item__name">
									<?php if ( $aiolos_link ) : ?>
										<a href="<?php echo esc_url( $aiolos_link ); ?>"><?php echo wp_kses_post( $aiolos_view['name'] ); ?></a>
									<?php else : ?>
										<?php echo wp_kses_post( $aiolos_view['name'] ); ?>
									<?php endif; ?>
								</p>
								<div class="acw-sc-item__price">
									<span class="acw-sc-item__now"><?php echo wp_kses_post( $aiolos_view['subtotal'] ); ?></span>
									<?php if ( '' !== $aiolos_regular ) : ?>
										<del class="acw-sc-item__was"><span class="acw-visually-hidden"><?php esc_html_e( 'Regular price:', 'aiolos-checkout-for-woocommerce' ); ?></span> <?php echo wp_kses_post( $aiolos_regular ); ?></del>
									<?php endif; ?>
								</div>
							</div>
							<?php if ( '' !== $aiolos_meta ) : ?>
								<p class="acw-sc-item__meta"><?php echo esc_html( $aiolos_meta ); ?></p>
							<?php endif; ?>
							<?php if ( $aiolos_view['saving'] > 0 || $aiolos_badge ) : ?>
								<p class="acw-sc-item__badges">
									<?php if ( $aiolos_view['saving'] > 0 ) : ?>
										<span class="acw-badge acw-badge--success">
											<?php
											if ( $aiolos_sale ) {
												/* translators: 1: amount saved, 2: discount percentage */
												$aiolos_saving = sprintf( __( 'You save %1$s (−%2$d%%)', 'aiolos-checkout-for-woocommerce' ), $aiolos_view['saving_html'], $aiolos_sale );
											} else {
												/* translators: %s: amount saved */
												$aiolos_saving = sprintf( __( 'You save %s', 'aiolos-checkout-for-woocommerce' ), $aiolos_view['saving_html'] );
											}
											echo wp_kses(
												$aiolos_saving,
												array(
													'span' => array( 'class' => true ),
													'bdi'  => array(),
												)
											);
											?>
										</span>
									<?php endif; ?>
									<?php if ( $aiolos_badge ) : ?>
										<span class="acw-badge acw-badge--<?php echo esc_attr( $aiolos_badge['tone'] ); ?>"><?php echo esc_html( $aiolos_badge['text'] ); ?></span>
									<?php endif; ?>
								</p>
							<?php endif; ?>
							<?php
							/**
							 * Fires under a side cart item's details.
							 *
							 * @since 1.0.0
							 *
							 * @param array  $item Cart item.
							 * @param string $key  Cart item key.
							 */
							do_action( 'aiolos_side_cart_item_after_details', $aiolos_item, $aiolos_key );
							?>
							<?php if ( ! $aiolos_view['child'] ) : // A part of a bundle follows its parent: no controls. ?>
								<div class="acw-sc-item__actions">
									<?php if ( $aiolos_editable ) : ?>
										<div class="acw-qty" role="group" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Quantity of %s', 'aiolos-checkout-for-woocommerce' ), $aiolos_name ) ); ?>">
											<button type="button" class="acw-qty__btn" data-acw-qty="-1" aria-label="<?php esc_attr_e( 'Decrease quantity', 'aiolos-checkout-for-woocommerce' ); ?>" <?php disabled( $aiolos_qty <= $aiolos_floor ); ?>>&minus;</button>
											<input type="number" class="acw-qty__input" value="<?php echo esc_attr( (string) $aiolos_item['quantity'] ); ?>" min="<?php echo esc_attr( (string) $aiolos_floor ); ?>" data-min="<?php echo esc_attr( (string) $aiolos_view['min'] ); ?>" <?php echo $aiolos_max ? 'max="' . esc_attr( (string) $aiolos_max ) . '"' : ''; ?> step="<?php echo esc_attr( (string) $aiolos_step ); ?>" inputmode="<?php echo esc_attr( floor( $aiolos_step ) === $aiolos_step ? 'numeric' : 'decimal' ); ?>" aria-label="<?php esc_attr_e( 'Quantity', 'aiolos-checkout-for-woocommerce' ); ?>">
											<button type="button" class="acw-qty__btn" data-acw-qty="1" aria-label="<?php esc_attr_e( 'Increase quantity', 'aiolos-checkout-for-woocommerce' ); ?>" <?php disabled( $aiolos_max && $aiolos_qty + $aiolos_step > $aiolos_max ); ?>>+</button>
										</div>
									<?php else : ?>
										<span class="acw-sc-item__fixed-qty">
											<?php
											/* translators: %s: quantity */
											echo esc_html( sprintf( __( 'Qty %s', 'aiolos-checkout-for-woocommerce' ), wc_format_localized_decimal( (string) $aiolos_item['quantity'] ) ) );
											?>
										</span>
									<?php endif; ?>
									<?php if ( $aiolos_removable ) : ?>
										<button type="button" class="acw-sc-item__remove" data-acw-remove aria-label="<?php echo esc_attr( sprintf( /* translators: %s: product name */ __( 'Remove %s from cart', 'aiolos-checkout-for-woocommerce' ), $aiolos_name ) ); ?>">
											<?php esc_html_e( 'Remove', 'aiolos-checkout-for-woocommerce' ); ?>
										</button>
									<?php endif; ?>
								</div>
							<?php endif; ?>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>

			<?php
			/**
			 * Fires under the side cart's items (the Pro add-on prints "Complete your order" here).
			 *
			 * @since 1.0.0
			 */
			do_action( 'aiolos_side_cart_after_items' );
			?>
		</div>

		<?php Template::render( 'side-cart/footer', array( 'trust' => $aiolos_trust ) ); ?>
	<?php endif; ?>
</div>

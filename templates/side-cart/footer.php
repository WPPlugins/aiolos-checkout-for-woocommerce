<?php
/**
 * The side cart's totals and buttons.
 *
 * Override: yourtheme/aiolos-checkout/side-cart/footer.php.
 *
 * @package AiolosCheckout
 *
 * @var string[] $trust Reassurance lines.
 */

use AiolosCheckout\Rewards\Rewards;
use AiolosCheckout\Settings;
use AiolosCheckout\SideCart\SideCart;

defined( 'ABSPATH' ) || exit;

$aiolos_cart       = WC()->cart;
$aiolos_coupon_box = Settings::enabled( 'side_cart_coupon' ) && wc_coupons_enabled();

// Shipping: free when a reward or the chosen rate says so, the chosen rate once the customer's
// address is known, otherwise worked out at checkout.
$aiolos_ship = null;
if ( $aiolos_cart->needs_shipping() && $aiolos_cart->show_shipping() && WC()->customer && WC()->customer->has_calculated_shipping() ) {
	$aiolos_chosen = (array) WC()->session->get( 'chosen_shipping_methods', array() );
	foreach ( WC()->shipping()->get_packages() as $aiolos_i => $aiolos_package ) {
		$aiolos_rate = $aiolos_package['rates'][ $aiolos_chosen[ $aiolos_i ] ?? '' ] ?? null;
		if ( $aiolos_rate ) {
			$aiolos_ship = (float) $aiolos_ship + (float) $aiolos_rate->get_cost() + ( $aiolos_cart->display_prices_including_tax() ? array_sum( array_map( 'floatval', (array) $aiolos_rate->get_taxes() ) ) : 0 );
		}
	}
}
// A chosen rate says what shipping costs; the reward bar only says free shipping is available.
$aiolos_free_ship = null !== $aiolos_ship ? $aiolos_ship <= 0 : Rewards::free_shipping_unlocked();
// Shipping left out of the total until it is known.
$aiolos_ship_out = null === $aiolos_ship && ! $aiolos_free_ship;

// Prices shown without tax: the tax is its own row, so the lines add up to the total.
$aiolos_ex_tax = wc_tax_enabled() && ! $aiolos_cart->display_prices_including_tax();
$aiolos_tax    = $aiolos_ex_tax ? (float) $aiolos_cart->get_total_tax() - ( $aiolos_ship_out ? (float) $aiolos_cart->get_shipping_tax() : 0 ) : 0;
?>
<div class="acw-sc__foot">
	<table class="acw-sc__totals">
		<tbody>
			<tr>
				<th scope="row"><?php esc_html_e( 'Subtotal', 'aiolos-checkout-for-woocommerce' ); ?></th>
				<td><?php echo wp_kses_post( $aiolos_cart->get_cart_subtotal() ); ?></td>
			</tr>
			<?php foreach ( $aiolos_cart->get_coupons() as $aiolos_code => $aiolos_coupon ) : ?>
				<tr class="acw-sc__saving">
					<th scope="row">
						<?php wc_cart_totals_coupon_label( $aiolos_coupon ); ?>
						<?php if ( $aiolos_coupon_box && SideCart::coupon_removable( (string) $aiolos_code ) ) : ?>
							<button type="button" class="acw-sc__uncoupon" data-acw-uncoupon="<?php echo esc_attr( (string) $aiolos_code ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: discount code */ __( 'Remove discount code %s', 'aiolos-checkout-for-woocommerce' ), $aiolos_code ) ); ?>">&times;</button>
						<?php endif; ?>
					</th>
					<td>
						<?php
						$aiolos_amount = $aiolos_cart->get_coupon_discount_amount( $aiolos_coupon->get_code(), $aiolos_cart->display_cart_ex_tax );
						echo $aiolos_amount > 0 ? '&minus;' . wp_kses_post( wc_price( $aiolos_amount ) ) : esc_html__( 'Applied', 'aiolos-checkout-for-woocommerce' );
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php foreach ( $aiolos_cart->get_fees() as $aiolos_fee ) : ?>
				<tr<?php echo (float) $aiolos_fee->total < 0 ? ' class="acw-sc__saving"' : ''; ?>>
					<th scope="row"><?php echo esc_html( $aiolos_fee->name ); ?></th>
					<td><?php wc_cart_totals_fee_html( $aiolos_fee ); ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( $aiolos_cart->needs_shipping() ) : ?>
				<tr<?php echo $aiolos_free_ship ? ' class="acw-sc__saving"' : ''; ?>>
					<th scope="row"><?php esc_html_e( 'Shipping', 'aiolos-checkout-for-woocommerce' ); ?></th>
					<td>
						<?php
						if ( $aiolos_free_ship ) {
							esc_html_e( 'FREE', 'aiolos-checkout-for-woocommerce' );
						} elseif ( null !== $aiolos_ship ) {
							echo wp_kses_post( wc_price( $aiolos_ship ) );
						} else {
							echo '<span class="acw-sc__muted">' . esc_html__( 'Calculated at checkout', 'aiolos-checkout-for-woocommerce' ) . '</span>';
						}
						?>
					</td>
				</tr>
			<?php endif; ?>
			<?php if ( $aiolos_tax > 0 ) : ?>
				<tr class="acw-sc__tax">
					<th scope="row"><?php echo esc_html( WC()->countries->tax_or_vat() ); ?></th>
					<td><?php echo wp_kses_post( wc_price( $aiolos_tax ) ); ?></td>
				</tr>
			<?php endif; ?>
			<tr class="acw-sc__total">
				<th scope="row"><?php echo $aiolos_ex_tax ? esc_html__( 'Estimated total', 'aiolos-checkout-for-woocommerce' ) : esc_html__( 'Total', 'aiolos-checkout-for-woocommerce' ); ?></th>
				<td><?php echo wp_kses_post( wc_price( (float) $aiolos_cart->get_total( 'edit' ) - ( $aiolos_ship_out ? (float) $aiolos_cart->get_shipping_total() + (float) $aiolos_cart->get_shipping_tax() : 0 ) ) ); ?></td>
			</tr>
		</tbody>
	</table>
	<p class="acw-sc__note">
		<?php
		if ( $aiolos_ex_tax ) {
			$aiolos_note = $aiolos_tax > 0 ? __( 'Final taxes calculated at checkout.', 'aiolos-checkout-for-woocommerce' ) : __( 'Taxes calculated at checkout.', 'aiolos-checkout-for-woocommerce' );
		} else {
			$aiolos_note = __( 'Taxes included.', 'aiolos-checkout-for-woocommerce' );
		}
		if ( wc_coupons_enabled() && ! $aiolos_coupon_box ) {
			$aiolos_note .= ' ' . __( 'Discounts are applied automatically.', 'aiolos-checkout-for-woocommerce' );
		}

		/**
		 * Filters the small print under the side cart's total.
		 *
		 * @since 1.0.0
		 *
		 * @param string $note Text.
		 */
		echo esc_html( apply_filters( 'aiolos_side_cart_note', $aiolos_note ) );
		?>
	</p>
	<?php if ( $aiolos_coupon_box ) : ?>
		<details class="acw-sc__coupon" data-acw-sc-coupon>
			<summary><?php esc_html_e( 'Add a discount code', 'aiolos-checkout-for-woocommerce' ); ?></summary>
			<div class="acw-sc__coupon-row">
				<label class="acw-visually-hidden" for="acw-sc-coupon-code"><?php esc_html_e( 'Discount code', 'aiolos-checkout-for-woocommerce' ); ?></label>
				<input type="text" id="acw-sc-coupon-code" class="acw-sc__coupon-input" placeholder="<?php esc_attr_e( 'Discount code', 'aiolos-checkout-for-woocommerce' ); ?>" autocomplete="off" autocapitalize="characters" spellcheck="false">
				<button type="button" class="acw-sc-button acw-sc__coupon-apply" data-acw-sc-apply-coupon><?php esc_html_e( 'Apply', 'aiolos-checkout-for-woocommerce' ); ?></button>
			</div>
		</details>
	<?php endif; ?>

	<a class="acw-sc-button acw-sc-button--primary acw-sc-button--checkout" href="<?php echo esc_url( wc_get_checkout_url() ); ?>">
		<?php esc_html_e( 'Checkout', 'aiolos-checkout-for-woocommerce' ); ?>
		<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m-6-6 6 6-6 6"/></svg>
	</a>

	<div class="acw-sc__express">
		<?php
		// Payment plugins' mini cart buttons (PayPal, Apple Pay, Google Pay…).
		SideCart::express_buttons();

		/**
		 * Fires under the side cart's Checkout button: a place for express payment buttons.
		 *
		 * @since 1.0.0
		 */
		do_action( 'aiolos_side_cart_after_checkout_button' );
		?>
	</div>

	<?php if ( Settings::enabled( 'side_cart_continue' ) ) : ?>
		<a class="acw-sc-button acw-sc-button--secondary acw-sc-button--continue" href="<?php echo esc_url( apply_filters( 'woocommerce_return_to_shop_redirect', wc_get_page_permalink( 'shop' ) ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>" data-acw-sc-close>
			<?php esc_html_e( 'Continue shopping', 'aiolos-checkout-for-woocommerce' ); ?>
		</a>
	<?php endif; ?>

	<?php if ( $trust ) : ?>
		<ul class="acw-sc__trust">
			<?php foreach ( $trust as $aiolos_line ) : ?>
				<li><span aria-hidden="true">✓</span> <?php echo esc_html( $aiolos_line ); ?></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</div>

<?php
/**
 * The discount code field (in the summary, and above the payment methods on phones).
 *
 * Override: yourtheme/aiolos-checkout/checkout/coupon.php.
 *
 * @package AiolosCheckout
 *
 * @var string $aiolos_coupon_id Id of the input.
 * @var string $aiolos_coupon_class Extra class of the box.
 */

use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

if ( ! Settings::enabled( 'show_coupon' ) || ! wc_coupons_enabled() ) {
	return;
}
$aiolos_coupon_id    = isset( $aiolos_coupon_id ) && is_string( $aiolos_coupon_id ) ? $aiolos_coupon_id : 'acw-coupon-code';
$aiolos_coupon_class = isset( $aiolos_coupon_class ) && is_string( $aiolos_coupon_class ) ? ' ' . $aiolos_coupon_class : '';
?>
<div class="acw-coupon<?php echo esc_attr( $aiolos_coupon_class ); ?>" data-acw-coupon>
	<label class="acw-visually-hidden" for="<?php echo esc_attr( $aiolos_coupon_id ); ?>"><?php esc_html_e( 'Discount code', 'aiolos-checkout-for-woocommerce' ); ?></label>
	<input type="text" id="<?php echo esc_attr( $aiolos_coupon_id ); ?>" class="acw-coupon__input" placeholder="<?php esc_attr_e( 'Discount code', 'aiolos-checkout-for-woocommerce' ); ?>" autocomplete="off" autocapitalize="characters" spellcheck="false">
	<button type="button" class="acw-button acw-coupon__apply" data-acw-apply-coupon><?php esc_html_e( 'Apply', 'aiolos-checkout-for-woocommerce' ); ?></button>
	<p class="acw-coupon__message" role="status" aria-live="polite"></p>
</div>

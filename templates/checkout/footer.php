<?php
/**
 * Footer of the checkout: the shop's policy pages, the footer text, and the window the policies
 * (and the terms and privacy links next to "Place order") open in, so customers stay on the page.
 *
 * Override: yourtheme/aiolos-checkout/checkout/footer.php.
 *
 * @package AiolosCheckout
 */

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

$aiolos_policies = Checkout::policy_pages();
$aiolos_links    = array();
// The keys filters already know for WooCommerce's and WordPress's own policy pages.
$aiolos_keys = array(
	(int) get_option( 'woocommerce_refund_returns_page_id' ) => 'refund',
	(int) get_option( 'wp_page_for_privacy_policy' ) => 'privacy',
	(int) wc_terms_and_conditions_page_id()          => 'terms',
);
foreach ( $aiolos_policies as $aiolos_id => $aiolos_policy ) {
	$aiolos_links[ $aiolos_keys[ $aiolos_id ] ?? 'page-' . $aiolos_id ] = array( $aiolos_policy[1], $aiolos_policy[0] );
}

/**
 * Filters the footer links of the checkout: key => [ url, label ].
 *
 * @since 1.0.0
 *
 * @param array $links Links.
 */
$aiolos_links       = (array) apply_filters( 'aiolos_footer_links', $aiolos_links );
$aiolos_footer_text = Settings::get( 'footer_text' );
$aiolos_footer_text = is_string( $aiolos_footer_text ) ? trim( $aiolos_footer_text ) : '';
?>
<footer class="acw-footer">
	<?php Checkout::slot( 'footer' ); ?>
	<?php if ( $aiolos_links ) : ?>
		<ul class="acw-footer__links">
			<?php foreach ( $aiolos_links as $aiolos_link ) : ?>
				<?php
				if ( ! is_array( $aiolos_link ) || empty( $aiolos_link[0] ) ) {
					continue;
				}
				?>
				<li><a href="<?php echo esc_url( (string) $aiolos_link[0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) ( $aiolos_link[1] ?? '' ) ); ?></a></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<?php if ( '' !== $aiolos_footer_text ) : ?>
		<div class="acw-footer__text"><?php echo wp_kses_post( wpautop( $aiolos_footer_text ) ); ?></div>
	<?php else : ?>
		<p class="acw-footer__copy">&copy; <?php echo esc_html( wp_date( 'Y' ) . ' ' . get_bloginfo( 'name' ) ); ?></p>
	<?php endif; ?>
</footer>

<?php if ( $aiolos_policies ) : ?>
	<?php // The policies' text, opened by checkout.js in the window below; without it the links open the pages. ?>
	<?php foreach ( $aiolos_policies as $aiolos_id => $aiolos_policy ) : ?>
		<?php $aiolos_content = Checkout::policy_content( (int) $aiolos_id ); ?>
		<?php if ( '' !== trim( $aiolos_content ) ) : ?>
			<template class="acw-policy" data-acw-policy-url="<?php echo esc_url( $aiolos_policy[1] ); ?>" data-acw-policy-title="<?php echo esc_attr( wp_strip_all_tags( get_the_title( (int) $aiolos_id ) ) ); ?>"><?php echo wp_kses_post( $aiolos_content ); ?></template>
		<?php endif; ?>
	<?php endforeach; ?>
	<dialog class="acw-dialog" id="acw-dialog" aria-labelledby="acw-dialog-title">
		<div class="acw-dialog__head">
			<h2 class="acw-dialog__title" id="acw-dialog-title"></h2>
			<button type="button" class="acw-dialog__close" data-acw-dialog-close aria-label="<?php esc_attr_e( 'Close', 'aiolos-checkout-for-woocommerce' ); ?>">
				<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
			</button>
		</div>
		<div class="acw-dialog__body" tabindex="0"></div>
	</dialog>
<?php endif; ?>

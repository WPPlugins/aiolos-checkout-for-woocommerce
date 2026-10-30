<?php
/**
 * The side cart's shell: the panel, and the floating button. The content arrives as a cart
 * fragment (div.acw-sc-content), never from the cached page.
 *
 * Override: yourtheme/aiolos-checkout/side-cart/shell.php.
 *
 * @package AiolosCheckout
 *
 * @var string $button none, bottom-right or bottom-left.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="acw-sc" id="acw-side-cart" hidden>
	<div class="acw-sc__overlay" data-acw-sc-close></div>
	<div class="acw-sc__panel" role="dialog" aria-modal="true" aria-labelledby="acw-sc-title" tabindex="-1">
		<header class="acw-sc__head">
			<h2 class="acw-sc__title" id="acw-sc-title">
				<?php esc_html_e( 'Your cart', 'aiolos-checkout-for-woocommerce' ); ?>
				<span class="acw-sc__title-count">(<span class="acw-sc-count" data-count="0">0</span>)</span>
			</h2>
			<button type="button" class="acw-sc__close" data-acw-sc-close aria-label="<?php esc_attr_e( 'Close cart', 'aiolos-checkout-for-woocommerce' ); ?>">
				<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" d="M6 6l12 12M18 6 6 18"/></svg>
			</button>
		</header>
		<div class="acw-sc-content" aria-busy="true">
			<div class="acw-sc__loading" aria-hidden="true"><span></span><span></span><span></span></div>
		</div>
		<div class="acw-sc__toast" role="status" aria-live="polite"></div>
	</div>
</div>
<?php if ( 'none' !== $button ) : ?>
	<button type="button" class="acw-sc-fab acw-sc-fab--<?php echo esc_attr( $button ); ?>" data-acw-sc-open aria-label="<?php esc_attr_e( 'Open cart', 'aiolos-checkout-for-woocommerce' ); ?>" hidden>
		<svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M6 7h12l-1 13H7L6 7Zm3 0V6a3 3 0 0 1 6 0v1"/></svg>
		<span class="acw-sc-count" data-count="0">0</span>
	</button>
<?php endif; ?>

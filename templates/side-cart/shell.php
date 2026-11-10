<?php
/**
 * The side cart's shell: the panel, and the floating button. The content arrives as a cart
 * fragment (div.acw-sc-content), never from the cached page.
 *
 * Override: yourtheme/aiolos-checkout/side-cart/shell.php.
 *
 * @package AiolosCheckout
 *
 * @var string $button  none, bottom-right or bottom-left.
 * @var string $icon    The button's icon (SVG, already sanitized).
 * @var string $devices all, desktop or mobile.
 * @var bool   $empty   Whether the button shows while the cart is empty.
 */

use AiolosCheckout\SideCart\CartButton;

defined( 'ABSPATH' ) || exit;

$aiolos_icon    = isset( $icon ) && is_string( $icon ) && '' !== $icon ? $icon : CartButton::icon( 'bag', 0 );
$aiolos_devices = isset( $devices ) && in_array( $devices, array( 'all', 'desktop', 'mobile' ), true ) ? $devices : 'all';
$aiolos_empty   = ! empty( $empty );
?>
<div class="acw-sc" id="acw-side-cart" hidden>
	<div class="acw-sc__overlay" data-acw-sc-close></div>
	<div class="acw-sc__panel" role="dialog" aria-modal="true" aria-labelledby="acw-sc-title" tabindex="-1">
		<div class="acw-sc__grip" aria-hidden="true"></div>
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
<?php // Announces additions while the side cart stays closed (its own live regions are hidden then). ?>
<div class="acw-sc-live" role="status" aria-live="polite" aria-atomic="true"></div>
<?php if ( 'none' !== $button ) : ?>
	<button type="button" class="acw-sc-fab acw-sc-fab--<?php echo esc_attr( $button ); ?> acw-sc-fab--on-<?php echo esc_attr( $aiolos_devices ); ?>" data-acw-sc-open aria-controls="acw-side-cart" aria-expanded="false" aria-haspopup="dialog" aria-label="<?php esc_attr_e( 'Open cart', 'aiolos-checkout-for-woocommerce' ); ?>"<?php echo $aiolos_empty ? '' : ' hidden'; ?>>
		<?php echo wp_kses( $aiolos_icon, CartButton::svg_allowed() ); ?>
		<span class="acw-sc-count" data-count="0">0</span>
	</button>
<?php endif; ?>

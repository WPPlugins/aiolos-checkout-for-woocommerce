<?php
/**
 * Header of the checkout and of the pay-for-order page: logo and the secure badge.
 *
 * Override: yourtheme/aiolos-checkout/checkout/header.php.
 *
 * @package AiolosCheckout
 */

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;
?>
<header class="acw-header">
	<div class="acw-header__inner">
		<a class="acw-logo" href="<?php echo esc_url( home_url( '/' ) ); ?>">
			<?php echo wp_kses( Checkout::logo_html(), Checkout::logo_allowed_html() ); ?>
		</a>
		<?php if ( '' !== (string) Settings::get( 'header_text' ) ) : ?>
			<span class="acw-secure">
				<svg width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2a5 5 0 0 0-5 5v3H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-1V7a5 5 0 0 0-5-5Zm-3 8V7a3 3 0 1 1 6 0v3H9Z"/></svg>
				<?php echo esc_html( Settings::get( 'header_text' ) ); ?>
			</span>
		<?php endif; ?>
		<?php Checkout::slot( 'header' ); ?>
	</div>
</header>

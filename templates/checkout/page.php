<?php
/**
 * The checkout page (the whole document).
 *
 * Override: yourtheme/aiolos-checkout/checkout/page.php. Keep the form, its classes and the
 * WooCommerce actions: payment gateways depend on them.
 *
 * @package AiolosCheckout
 *
 * @var WC_Checkout $checkout    Checkout.
 * @var bool        $cart_errors Whether the cart has errors (out of stock…).
 * @var string      $mode        shipping or billing (which address the Details step asks for).
 * @var array       $steps       key => label.
 */

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Settings;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;

$aiolos_summary_open = 'open' === Settings::get( 'mobile_summary' );
$aiolos_trust        = Settings::lines( 'trust_items' );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> class="acw-html">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<?php wp_head(); ?>
</head>
<body <?php body_class( array( 'acw-body', 'woocommerce', 'woocommerce-page', 'woocommerce-checkout', 'acw-mode-' . $mode, 'acw-layout-' . Checkout::layout(), 'acw-logo-' . ( 'center' === Settings::get( 'logo_align' ) ? 'center' : 'left' ) ) ); ?>>
<?php wp_body_open(); ?>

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
	</div>
</header>

<main class="acw-main" id="acw">
	<?php if ( ! $cart_errors && count( $steps ) > 1 && 'steps' === Checkout::layout() ) : ?>
		<nav class="acw-steps" aria-label="<?php esc_attr_e( 'Checkout steps', 'aiolos-checkout-for-woocommerce' ); ?>">
			<ol>
				<?php
				$aiolos_i = 0;
				foreach ( $steps as $aiolos_key => $aiolos_label ) :
					++$aiolos_i;
					?>
					<li class="acw-steps__item<?php echo 1 === $aiolos_i ? ' is-current' : ''; ?>" data-step="<?php echo esc_attr( $aiolos_key ); ?>">
						<button type="button" class="acw-steps__link" data-acw-goto="<?php echo esc_attr( $aiolos_key ); ?>" <?php echo 1 === $aiolos_i ? 'aria-current="step"' : 'disabled'; ?>>
							<span class="acw-steps__num"><?php echo esc_html( (string) $aiolos_i ); ?></span>
							<?php echo esc_html( $aiolos_label ); ?>
						</button>
					</li>
				<?php endforeach; ?>
			</ol>
		</nav>
	<?php endif; ?>

	<div class="acw-layout">
		<aside class="acw-aside<?php echo $aiolos_summary_open ? ' is-open' : ''; ?>" aria-label="<?php esc_attr_e( 'Order summary', 'aiolos-checkout-for-woocommerce' ); ?>">
			<button type="button" class="acw-summary-toggle" aria-controls="acw-summary" aria-expanded="<?php echo $aiolos_summary_open ? 'true' : 'false'; ?>">
				<span class="acw-summary-toggle__label">
					<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" d="M6 7h12l-1 13H7L6 7Zm3 0V6a3 3 0 0 1 6 0v1"/></svg>
					<span class="acw-summary-toggle__text"><?php echo $aiolos_summary_open ? esc_html__( 'Hide order summary', 'aiolos-checkout-for-woocommerce' ) : esc_html__( 'Show order summary', 'aiolos-checkout-for-woocommerce' ); ?></span>
					<svg class="acw-chevron" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
				</span>
				<span class="acw-mobile-total"><?php echo wp_kses_post( WC()->cart->get_total() ); ?></span>
			</button>

			<div class="acw-summary" id="acw-summary">
				<?php woocommerce_order_review(); ?>
			</div>

			<?php if ( $aiolos_trust ) : ?>
				<ul class="acw-trust">
					<?php foreach ( $aiolos_trust as $aiolos_line ) : ?>
						<li><span class="acw-check" aria-hidden="true"></span><?php echo esc_html( $aiolos_line ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<?php
			/**
			 * Fires under the order summary.
			 *
			 * @since 1.0.0
			 */
			do_action( 'aiolos_after_summary' );
			?>
		</aside>

		<div class="acw-primary woocommerce">
			<?php if ( $cart_errors ) : ?>
				<?php wc_print_notices(); ?>
				<p><a class="acw-button" href="<?php echo esc_url( wc_get_cart_url() ); ?>"><?php esc_html_e( 'Return to cart', 'aiolos-checkout-for-woocommerce' ); ?></a></p>
			<?php elseif ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) : ?>
				<?php do_action( 'woocommerce_before_checkout_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
				<p class="acw-notice"><?php echo esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'woocommerce' ) ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.WP.I18n.TextDomainMismatch ?></p>
			<?php else : ?>
				<?php do_action( 'woocommerce_before_checkout_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>

				<form name="checkout" method="post" class="checkout woocommerce-checkout acw-form" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php esc_attr_e( 'Checkout', 'aiolos-checkout-for-woocommerce' ); ?>" novalidate>
					<input type="hidden" name="<?php echo esc_attr( Checkout::FLAG ); ?>" value="1">
					<?php
					Template::render( 'checkout/step-details', compact( 'checkout', 'mode', 'steps' ) );
					if ( isset( $steps['shipping'] ) ) {
						Template::render( 'checkout/step-shipping', compact( 'checkout', 'mode', 'steps' ) );
					}
					Template::render( 'checkout/step-payment', compact( 'checkout', 'mode', 'steps' ) );
					?>
				</form>

				<?php do_action( 'woocommerce_after_checkout_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
			<?php endif; ?>
		</div>
	</div>
</main>

<?php Template::render( 'checkout/footer' ); ?>

<?php wp_footer(); ?>
</body>
</html>

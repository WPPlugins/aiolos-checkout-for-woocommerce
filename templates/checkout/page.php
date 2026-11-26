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
 * @var string      $notices     What woocommerce_before_checkout_form_cart_notices printed (HTML).
 */

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Settings;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;

$aiolos_summary_open = 'open' === Settings::get( 'mobile_summary' );
$aiolos_trust        = Settings::lines( 'trust_items' );
$aiolos_show_label   = '' !== trim( (string) Settings::get( 'mobile_summary_label' ) ) ? (string) Settings::get( 'mobile_summary_label' ) : __( 'Show order summary', 'aiolos-checkout-for-woocommerce' );
$aiolos_classes      = array( 'acw-body', 'woocommerce', 'woocommerce-page', 'woocommerce-checkout', 'acw-mode-' . $mode, 'acw-layout-' . Checkout::layout(), 'acw-logo-' . ( 'center' === Settings::get( 'logo_align' ) ? 'center' : 'left' ) );
$aiolos_classes[]    = 'above' === Settings::get( 'label_style' ) ? 'acw-labels-above' : 'acw-labels-inset';
if ( ! Settings::enabled( 'sticky_summary' ) ) {
	$aiolos_classes[] = 'acw-summary-static';
}
if ( ! Settings::enabled( 'mobile_coupon' ) ) {
	$aiolos_classes[] = 'acw-no-mobile-coupon';
}
if ( Checkout::express_blocked() ) {
	$aiolos_classes[] = 'acw-express-blocked';
}
$aiolos_title = get_the_title( wc_get_page_id( 'checkout' ) );
$aiolos_title = '' !== trim( wp_strip_all_tags( (string) $aiolos_title ) ) ? wp_strip_all_tags( (string) $aiolos_title ) : __( 'Checkout', 'aiolos-checkout-for-woocommerce' );
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?> class="acw-html">
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
	<meta name="robots" content="noindex, nofollow">
	<?php wp_head(); ?>
</head>
<body <?php body_class( $aiolos_classes ); ?>>
<?php wp_body_open(); ?>

<?php Template::render( 'checkout/header' ); ?>

<main class="acw-main" id="acw">
	<?php echo Checkout::express_state_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup with a 0/1 value. ?>
	<h1 class="acw-visually-hidden"><?php echo esc_html( $aiolos_title ); ?></h1>
	<?php // Announces step changes and messages to screen readers. ?>
	<div class="acw-visually-hidden" role="status" aria-live="polite" aria-atomic="true" data-acw-live></div>
	<?php Checkout::slot( 'before_main' ); ?>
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
					<span class="acw-summary-toggle__text"><?php echo $aiolos_summary_open ? esc_html__( 'Hide order summary', 'aiolos-checkout-for-woocommerce' ) : esc_html( $aiolos_show_label ); ?></span>
					<svg class="acw-chevron" width="14" height="14" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
				</span>
				<?php echo wp_kses_post( Checkout::mobile_total_html() ); ?>
			</button>

			<div class="acw-summary" id="acw-summary">
				<?php
				/**
				 * Fires at the top of the order summary box, before the products.
				 *
				 * @since 1.6.0
				 */
				do_action( 'aiolos_summary_top' );
				Checkout::slot( 'summary_top' );
				woocommerce_order_review();
				Checkout::slot( 'summary_bottom' );

				/**
				 * Fires at the bottom of the order summary box, under the totals.
				 *
				 * @since 1.6.0
				 */
				do_action( 'aiolos_summary_bottom' );
				?>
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
			<?php
			// Printed by WooCommerce's notice functions and other plugins' hooks, already escaped there.
			echo $notices ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
			<?php if ( $cart_errors ) : ?>
				<?php wc_print_notices(); ?>
				<p><a class="acw-button" href="<?php echo esc_url( add_query_arg( 'aiolos-cart', '1', wc_get_cart_url() ) ); ?>"><?php esc_html_e( 'Return to cart', 'aiolos-checkout-for-woocommerce' ); ?></a></p>
			<?php elseif ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) : ?>
				<?php do_action( 'woocommerce_before_checkout_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
				<p class="acw-notice"><?php echo esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'woocommerce' ) ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.WP.I18n.TextDomainMismatch ?></p>
			<?php else : ?>
				<?php do_action( 'woocommerce_before_checkout_form', $checkout ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>

				<form name="checkout" method="post" class="checkout woocommerce-checkout acw-form" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data" aria-label="<?php esc_attr_e( 'Checkout', 'aiolos-checkout-for-woocommerce' ); ?>" novalidate>
					<input type="hidden" name="<?php echo esc_attr( Checkout::FLAG ); ?>" value="1">
					<?php // What the page was built for: a refresh that finds the order changed reloads it. ?>
					<input type="hidden" name="aiolos_page_state" value="<?php echo esc_attr( Checkout::page_state() ); ?>">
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
	<?php Checkout::slot( 'after_main' ); ?>
</main>

<?php Template::render( 'checkout/footer' ); ?>

<?php // What plugins print in the footer (scripts, consent banners, chat) stays in its own box. ?>
<div class="acw-wp-footer" id="acw-wp-footer">
<?php wp_footer(); ?>
</div>
</body>
</html>

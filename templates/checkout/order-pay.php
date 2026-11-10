<?php
/**
 * The "Pay for order" page in the checkout's design. The form is WooCommerce's own
 * (checkout/form-pay.php through its checkout shortcode, with all its hooks and the receipt pages
 * of redirect gateways), so payment methods work as on any order-pay page.
 *
 * Override: yourtheme/aiolos-checkout/checkout/order-pay.php. Keep the shortcode output.
 *
 * @package AiolosCheckout
 */

use AiolosCheckout\Settings;
use AiolosCheckout\Template;

defined( 'ABSPATH' ) || exit;

$aiolos_classes = array( 'acw-body', 'acw-order-pay', 'woocommerce', 'woocommerce-page', 'woocommerce-checkout', 'woocommerce-order-pay', 'acw-logo-' . ( 'center' === Settings::get( 'logo_align' ) ? 'center' : 'left' ) );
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

<main class="acw-main acw-pay" id="acw">
	<h1 class="acw-pay__title"><?php esc_html_e( 'Pay for your order', 'aiolos-checkout-for-woocommerce' ); ?></h1>
	<div class="acw-pay__body woocommerce">
		<?php
		// WooCommerce's checkout shortcode, which on this endpoint prints the pay-for-order form (or a
		// gateway's receipt page) with notices and all of WooCommerce's hooks.
		echo \WC_Shortcodes::checkout( array() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WooCommerce's own shortcode output.
		?>
	</div>
</main>

<?php Template::render( 'checkout/footer' ); ?>

<div class="acw-wp-footer" id="acw-wp-footer">
<?php wp_footer(); ?>
</div>
</body>
</html>

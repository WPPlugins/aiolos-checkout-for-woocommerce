<?php
/**
 * Footer of the checkout: the shop's policy pages.
 *
 * Override: yourtheme/aiolos-checkout/checkout/footer.php.
 *
 * @package AiolosCheckout
 */

defined( 'ABSPATH' ) || exit;

$aiolos_links = array();
$aiolos_pages = array(
	'refund'  => array( (int) get_option( 'woocommerce_refund_returns_page_id' ), __( 'Refund policy', 'aiolos-checkout-for-woocommerce' ) ),
	'privacy' => array( (int) get_option( 'wp_page_for_privacy_policy' ), __( 'Privacy policy', 'aiolos-checkout-for-woocommerce' ) ),
	'terms'   => array( (int) wc_terms_and_conditions_page_id(), __( 'Terms of service', 'aiolos-checkout-for-woocommerce' ) ),
);
foreach ( $aiolos_pages as $aiolos_key => $aiolos_page ) {
	if ( $aiolos_page[0] && 'publish' === get_post_status( $aiolos_page[0] ) ) {
		$aiolos_links[ $aiolos_key ] = array( get_permalink( $aiolos_page[0] ), $aiolos_page[1] );
	}
}

/**
 * Filters the footer links of the checkout: key => [ url, label ].
 *
 * @since 1.0.0
 *
 * @param array $links Links.
 */
$aiolos_links = (array) apply_filters( 'aiolos_footer_links', $aiolos_links );
?>
<footer class="acw-footer">
	<?php if ( $aiolos_links ) : ?>
		<ul class="acw-footer__links">
			<?php foreach ( $aiolos_links as $aiolos_link ) : ?>
				<li><a href="<?php echo esc_url( (string) $aiolos_link[0] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( (string) $aiolos_link[1] ); ?></a></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
	<p class="acw-footer__copy">&copy; <?php echo esc_html( wp_date( 'Y' ) . ' ' . get_bloginfo( 'name' ) ); ?></p>
</footer>

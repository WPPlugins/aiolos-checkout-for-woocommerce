<?php
/**
 * What the customer entered on earlier steps, with "Change" links. Filled in by checkout.js.
 *
 * Override: yourtheme/aiolos-checkout/checkout/recap.php.
 *
 * @package AiolosCheckout
 *
 * @var string[] $rows contact, address, method.
 */

defined( 'ABSPATH' ) || exit;

$aiolos_rows = array(
	'contact' => array( __( 'Contact', 'aiolos-checkout-for-woocommerce' ), 'details' ),
	'address' => array( __( 'Ship to', 'aiolos-checkout-for-woocommerce' ), 'details' ),
	'method'  => array( __( 'Method', 'aiolos-checkout-for-woocommerce' ), 'shipping' ),
);

/**
 * Filters the rows of a step's recap (what the customer entered on earlier steps).
 *
 * @since 1.6.0
 *
 * @param string[] $rows        Row keys shown, in order (contact, address, method).
 * @param array    $definitions Row key => [ label, step its "Change" button opens ]; add one for a new row.
 */
$rows = (array) apply_filters( 'aiolos_recap_rows', (array) $rows, $aiolos_rows );

/**
 * Filters the labels and "Change" targets of the recap rows.
 *
 * @since 1.6.0
 *
 * @param array $definitions Row key => [ label, step key ].
 */
$aiolos_rows = (array) apply_filters( 'aiolos_recap_row_definitions', $aiolos_rows );
?>
<dl class="acw-recap">
	<?php
	foreach ( $rows as $aiolos_row ) :
		if ( ! is_string( $aiolos_row ) || ! isset( $aiolos_rows[ $aiolos_row ][1] ) ) {
			continue;
		}
		?>
		<div class="acw-recap__row" data-acw-recap-row="<?php echo esc_attr( $aiolos_row ); ?>">
			<dt><?php echo esc_html( $aiolos_rows[ $aiolos_row ][0] ); ?></dt>
			<dd data-acw-recap="<?php echo esc_attr( $aiolos_row ); ?>"></dd>
			<dd class="acw-recap__change">
				<button type="button" class="acw-link" data-acw-goto="<?php echo esc_attr( $aiolos_rows[ $aiolos_row ][1] ); ?>">
					<?php esc_html_e( 'Change', 'aiolos-checkout-for-woocommerce' ); ?>
				</button>
			</dd>
		</div>
	<?php endforeach; ?>
</dl>

<?php
/**
 * Spend-to-unlock bar.
 *
 * Override: yourtheme/aiolos-checkout/side-cart/rewards.php.
 *
 * @package AiolosCheckout
 *
 * @var array|null $progress Rewards::progress().
 */

use AiolosCheckout\Rewards\Rewards;

defined( 'ABSPATH' ) || exit;

if ( ! $progress ) {
	return;
}
$aiolos_next = $progress['next'];
?>
<div class="acw-rewards">
	<p class="acw-rewards__message">
		<?php if ( $aiolos_next ) : ?>
			<?php
			echo wp_kses(
				sprintf(
					/* translators: 1: amount still to spend, 2: reward, e.g. "free shipping" or "10% off" */
					__( 'You\'re %1$s away from %2$s', 'aiolos-checkout-for-woocommerce' ),
					'<strong>' . wc_price( $progress['remaining'] ) . '</strong>',
					'<strong>' . esc_html( in_array( $aiolos_next['type'], array( 'fixed', 'percent' ), true ) ? sprintf( /* translators: %s: reward, e.g. 10% off */ __( '%s your order', 'aiolos-checkout-for-woocommerce' ), $aiolos_next['inline'] ) : $aiolos_next['inline'] ) . '</strong>'
				),
				array(
					'strong' => array(),
					'span'   => array( 'class' => true ),
					'bdi'    => array(),
				)
			);
			?>
		<?php else : ?>
			<span aria-hidden="true">🎉</span>
			<?php
			$aiolos_last = end( $progress['tiers'] );
			echo wp_kses(
				sprintf(
					/* translators: %s: reward, e.g. "free shipping" or "10% off" */
					__( 'You\'ve unlocked %s!', 'aiolos-checkout-for-woocommerce' ),
					'<strong>' . esc_html( $aiolos_last['inline'] ) . '</strong>'
				),
				array( 'strong' => array() )
			);
			?>
		<?php endif; ?>
	</p>
	<div class="acw-rewards__bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) round( $progress['percent'] ) ); ?>" aria-label="<?php esc_attr_e( 'Progress to the next reward', 'aiolos-checkout-for-woocommerce' ); ?>">
		<span class="acw-rewards__fill" style="width: <?php echo esc_attr( (string) $progress['percent'] ); ?>%"></span>
	</div>
	<ul class="acw-rewards__tiers">
		<?php foreach ( $progress['tiers'] as $aiolos_tier ) : ?>
			<li class="acw-rewards__tier<?php echo $aiolos_tier['unlocked'] ? ' is-unlocked' : ''; ?>">
				<?php if ( $aiolos_tier['unlocked'] ) : ?>
					<span aria-hidden="true">✓</span> <?php echo esc_html( $aiolos_tier['title'] ); ?>
				<?php else : ?>
					<?php
					/* translators: 1: reward, 2: amount to reach */
					echo esc_html( sprintf( __( '%1$s at %2$s', 'aiolos-checkout-for-woocommerce' ), $aiolos_tier['title'], Rewards::short_price( (float) $aiolos_tier['threshold'] ) ) );
					?>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</div>

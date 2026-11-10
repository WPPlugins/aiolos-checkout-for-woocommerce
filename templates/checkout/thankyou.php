<?php
/**
 * The thank-you page. Replaces WooCommerce's checkout/thankyou.php and fires the same actions in
 * the same order: payment instructions and conversion tracking hook into them.
 *
 * Override: yourtheme/aiolos-checkout/checkout/thankyou.php.
 *
 * @package AiolosCheckout
 *
 * @var WC_Order|false $order Order.
 */

use AiolosCheckout\Checkout\ThankYou;

defined( 'ABSPATH' ) || exit;
?>
<div class="woocommerce-order acw-ty">
	<?php if ( $order ) : ?>
		<?php do_action( 'woocommerce_before_thankyou', $order->get_id() ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>

		<?php if ( $order->has_status( 'failed' ) ) : ?>
			<section class="acw-ty__hero acw-ty__hero--failed">
				<h2 class="acw-ty__title"><?php esc_html_e( 'The payment did not go through', 'aiolos-checkout-for-woocommerce' ); ?></h2>
				<p class="woocommerce-notice woocommerce-notice--error woocommerce-thankyou-order-failed"><?php echo wp_kses_post( apply_filters( 'woocommerce_thankyou_order_failed_text', esc_html__( 'Unfortunately your order cannot be processed as the originating bank/merchant has declined your transaction. Please attempt your purchase again.', 'aiolos-checkout-for-woocommerce' ), $order ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?></p>
				<p class="woocommerce-notice woocommerce-notice--error woocommerce-thankyou-order-failed-actions acw-ty__actions">
					<a href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>" class="button pay acw-ty__button"><?php esc_html_e( 'Try again', 'aiolos-checkout-for-woocommerce' ); ?></a>
					<?php if ( is_user_logged_in() ) : ?>
						<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" class="button pay acw-ty__button acw-ty__button--ghost"><?php esc_html_e( 'My account', 'aiolos-checkout-for-woocommerce' ); ?></a>
					<?php endif; ?>
				</p>
			</section>
		<?php else : ?>
			<?php
			$aiolos_first = trim( (string) $order->get_billing_first_name() );
			$aiolos_email = (string) $order->get_billing_email();
			?>
			<section class="acw-ty__hero">
				<span class="acw-ty__check" aria-hidden="true">
					<svg width="28" height="28" viewBox="0 0 24 24" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" d="m5 12.5 4.5 4.5L19 7.5"/></svg>
				</span>
				<p class="acw-ty__eyebrow">
					<?php
					/* translators: %s: order number */
					echo esc_html( sprintf( __( 'Order #%s', 'aiolos-checkout-for-woocommerce' ), $order->get_order_number() ) );
					?>
				</p>
				<h2 class="acw-ty__title">
					<?php
					/* translators: %s: customer's first name */
					echo esc_html( '' !== $aiolos_first ? sprintf( __( 'Thank you, %s!', 'aiolos-checkout-for-woocommerce' ), $aiolos_first ) : __( 'Thank you!', 'aiolos-checkout-for-woocommerce' ) );
					?>
				</h2>
				<p class="woocommerce-notice woocommerce-notice--success woocommerce-thankyou-order-received acw-ty__lead">
					<?php echo wp_kses_post( apply_filters( 'woocommerce_thankyou_order_received_text', esc_html__( 'Your order has been received.', 'aiolos-checkout-for-woocommerce' ), $order ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
					<?php if ( '' !== $aiolos_email ) : ?>
						<?php
						/* translators: %s: email address */
						echo esc_html( sprintf( __( 'A confirmation is on its way to %s.', 'aiolos-checkout-for-woocommerce' ), $aiolos_email ) );
						?>
					<?php endif; ?>
				</p>
				<?php if ( $order->has_status( 'pending' ) && $order->needs_payment() ) : ?>
					<p class="acw-ty__pending" role="status"><?php esc_html_e( 'We are waiting for the payment confirmation from your bank. This usually takes a moment; you will receive an email as soon as it arrives.', 'aiolos-checkout-for-woocommerce' ); ?></p>
				<?php endif; ?>
			</section>

			<ol class="acw-ty__progress" aria-label="<?php esc_attr_e( 'Order progress', 'aiolos-checkout-for-woocommerce' ); ?>">
				<?php foreach ( ThankYou::progress( $order ) as $aiolos_key => $aiolos_step ) : ?>
					<li class="acw-ty__step is-<?php echo esc_attr( (string) $aiolos_step[1] ); ?>"<?php echo 'current' === $aiolos_step[1] ? ' aria-current="step"' : ''; ?>>
						<span class="acw-ty__dot" aria-hidden="true"></span>
						<span class="acw-ty__label"><?php echo esc_html( (string) $aiolos_step[0] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ol>

			<ul class="woocommerce-order-overview woocommerce-thankyou-order-details order_details acw-ty__overview">
				<li class="woocommerce-order-overview__order order">
					<?php esc_html_e( 'Order number', 'aiolos-checkout-for-woocommerce' ); ?>
					<strong><?php echo esc_html( $order->get_order_number() ); ?></strong>
				</li>
				<li class="woocommerce-order-overview__date date">
					<?php esc_html_e( 'Date', 'aiolos-checkout-for-woocommerce' ); ?>
					<strong><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?></strong>
				</li>
				<?php if ( is_user_logged_in() && $order->get_user_id() === get_current_user_id() && '' !== $aiolos_email ) : ?>
					<li class="woocommerce-order-overview__email email">
						<?php esc_html_e( 'Email', 'aiolos-checkout-for-woocommerce' ); ?>
						<strong><?php echo esc_html( $aiolos_email ); ?></strong>
					</li>
				<?php endif; ?>
				<li class="woocommerce-order-overview__total total">
					<?php esc_html_e( 'Total', 'aiolos-checkout-for-woocommerce' ); ?>
					<strong><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></strong>
				</li>
				<?php if ( $order->get_payment_method_title() ) : ?>
					<li class="woocommerce-order-overview__payment-method method">
						<?php esc_html_e( 'Payment method', 'aiolos-checkout-for-woocommerce' ); ?>
						<strong><?php echo wp_kses_post( $order->get_payment_method_title() ); ?></strong>
					</li>
				<?php endif; ?>
			</ul>

			<?php
			/**
			 * Fires under the thank-you page's overview (the Pro add-on prints its offers here).
			 *
			 * @since 1.1.0
			 *
			 * @param WC_Order $order Order.
			 */
			do_action( 'aiolos_thankyou_after_overview', $order );
			?>

			<p class="acw-ty__continue">
				<a class="button acw-ty__button" href="<?php echo esc_url( ThankYou::continue_url() ); ?>"><?php esc_html_e( 'Continue shopping', 'aiolos-checkout-for-woocommerce' ); ?></a>
			</p>
		<?php endif; ?>

		<?php do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
		<?php do_action( 'woocommerce_thankyou', $order->get_id() ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment ?>
	<?php else : ?>
		<?php wc_get_template( 'checkout/order-received.php', array( 'order' => false ) ); ?>
	<?php endif; ?>
</div>

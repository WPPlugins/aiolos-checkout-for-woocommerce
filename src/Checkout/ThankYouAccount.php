<?php
/**
 * "Save your details for next time" on the thank-you page.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Checkout;

use AiolosCheckout\Plugin;
use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * A guest who just ordered can turn the order into an account by choosing a password: the email,
 * name and addresses come from the order, the order (and earlier guest orders with the same email)
 * move to the account, and the customer is logged in. Offered only to the visitor holding the
 * order's key, for a recent order, when no account uses that email yet.
 */
final class ThankYouAccount {

	private const MAX_AGE = 2 * DAY_IN_SECONDS;

	/**
	 * Whether the box was printed on this page.
	 *
	 * @var bool
	 */
	private static $printed = false;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		if ( ! Settings::enabled( 'thankyou_account' ) ) {
			return;
		}
		add_action( 'aiolos_thankyou_after_overview', array( self::class, 'render' ) );
		add_action( 'woocommerce_thankyou', array( self::class, 'render' ), 20 );
		add_action( 'wc_ajax_aiolos_ty_account', array( self::class, 'ajax' ) );
	}

	/**
	 * Whether an order can be turned into an account now.
	 *
	 * @param \WC_Order|false $order Order.
	 */
	public static function eligible( $order ): bool {
		if ( ! $order instanceof \WC_Order || is_user_logged_in() || $order->get_customer_id() || $order->has_status( array( 'failed', 'cancelled' ) ) ) {
			return false;
		}
		$email   = (string) $order->get_billing_email();
		$created = $order->get_date_created();
		return is_email( $email ) && ! email_exists( $email ) && $created && ( time() - $created->getTimestamp() ) < self::MAX_AGE;
	}

	/**
	 * The box.
	 *
	 * @param \WC_Order|int $order Order or id.
	 */
	public static function render( $order ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order );
		if ( self::$printed || ! self::eligible( $order ) ) {
			return;
		}
		self::$printed = true;
		wp_enqueue_script( 'aiolos-thankyou-account', Plugin::asset( 'js/thankyou-account.js' ), array(), Plugin::asset_version( 'js/thankyou-account.js' ), true );
		wp_localize_script(
			'aiolos-thankyou-account',
			'aiolosTyAccount',
			array(
				'url'   => \WC_AJAX::get_endpoint( 'aiolos_ty_account' ),
				'error' => __( 'Something went wrong. Please try again.', 'aiolos-checkout-for-woocommerce' ),
			)
		);
		?>
		<section class="acw-ty-account" data-acw-ty-account>
			<h2 class="acw-ty-account__title"><?php esc_html_e( 'Save your details for next time', 'aiolos-checkout-for-woocommerce' ); ?></h2>
			<p class="acw-ty-account__text">
				<?php
				/* translators: %s: email address */
				echo esc_html( sprintf( __( 'Choose a password to create your account with %s: faster checkout, and your orders in one place.', 'aiolos-checkout-for-woocommerce' ), $order->get_billing_email() ) );
				?>
			</p>
			<form class="acw-ty-account__form" method="post" novalidate>
				<input type="hidden" name="order" value="<?php echo esc_attr( (string) $order->get_id() ); ?>">
				<input type="hidden" name="key" value="<?php echo esc_attr( $order->get_order_key() ); ?>">
				<input type="hidden" name="security" value="<?php echo esc_attr( wp_create_nonce( 'aiolos-ty-account-' . $order->get_id() ) ); ?>">
				<input type="email" name="username" value="<?php echo esc_attr( $order->get_billing_email() ); ?>" autocomplete="username" hidden>
				<label class="acw-ty-account__label" for="acw-ty-password"><?php esc_html_e( 'Password (at least 8 characters)', 'aiolos-checkout-for-woocommerce' ); ?></label>
				<div class="acw-ty-account__row">
					<input type="password" id="acw-ty-password" name="password" minlength="8" required autocomplete="new-password">
					<button type="submit" class="acw-ty__button"><?php esc_html_e( 'Create account', 'aiolos-checkout-for-woocommerce' ); ?></button>
				</div>
				<p class="acw-ty-account__message" role="status" aria-live="polite"></p>
			</form>
		</section>
		<?php
	}

	/**
	 * Creates the account.
	 */
	public static function ajax(): void {
		$order_id = isset( $_POST['order'] ) ? absint( $_POST['order'] ) : 0;
		if ( ! $order_id || ! check_ajax_referer( 'aiolos-ty-account-' . $order_id, 'security', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session expired. Please refresh the page.', 'aiolos-checkout-for-woocommerce' ) ), 403 );
		}
		$order = wc_get_order( $order_id );
		$key   = isset( $_POST['key'] ) ? sanitize_text_field( wp_unslash( $_POST['key'] ) ) : '';
		if ( ! $order || ! hash_equals( (string) $order->get_order_key(), $key ) || ! self::eligible( $order ) ) {
			wp_send_json_error( array( 'message' => __( 'An account can no longer be created from this order. Use "Register" in My account.', 'aiolos-checkout-for-woocommerce' ) ), 409 );
		}
		$password = isset( $_POST['password'] ) && is_string( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- a password is used as typed.
		if ( strlen( $password ) < 8 ) {
			wp_send_json_error( array( 'message' => __( 'Choose a password of at least 8 characters.', 'aiolos-checkout-for-woocommerce' ) ), 400 );
		}

		$email   = (string) $order->get_billing_email();
		$user_id = wc_create_new_customer(
			$email,
			wc_create_new_customer_username(
				$email,
				array(
					'first_name' => $order->get_billing_first_name(),
					'last_name'  => $order->get_billing_last_name(),
				)
			),
			$password,
			array(
				'first_name' => $order->get_billing_first_name(),
				'last_name'  => $order->get_billing_last_name(),
			)
		);
		if ( is_wp_error( $user_id ) ) {
			wp_send_json_error( array( 'message' => wp_strip_all_tags( $user_id->get_error_message() ) ), 400 );
		}

		// The addresses of the order become the account's.
		$customer = new \WC_Customer( $user_id );
		foreach ( array( 'billing', 'shipping' ) as $type ) {
			foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country', 'phone' ) as $field ) {
				$getter = "get_{$type}_{$field}";
				$setter = "set_{$type}_{$field}";
				if ( is_callable( array( $order, $getter ) ) && is_callable( array( $customer, $setter ) ) ) {
					$customer->{$setter}( $order->{$getter}() );
				}
			}
		}
		$customer->set_billing_email( $order->get_billing_email() );
		$customer->save();

		$order->set_customer_id( $user_id );
		$order->add_order_note( __( 'The customer created an account from the thank-you page.', 'aiolos-checkout-for-woocommerce' ) );
		$order->save();
		wc_update_new_customer_past_orders( $user_id );
		wc_set_customer_auth_cookie( $user_id );

		wp_send_json_success(
			array(
				'message'  => __( 'Your account is ready and you are logged in.', 'aiolos-checkout-for-woocommerce' ),
				'link'     => wc_get_page_permalink( 'myaccount' ),
				'linkText' => __( 'Go to My account', 'aiolos-checkout-for-woocommerce' ),
			)
		);
	}
}

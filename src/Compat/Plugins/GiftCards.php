<?php
/**
 * Gift card plugins: PW WooCommerce Gift Cards (free and Pro) and WooCommerce Gift Cards.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Compat\Plugins;

defined( 'ABSPATH' ) || exit;

/**
 * Both print their "redeem a gift card" field through WooCommerce's payment hooks
 * (woocommerce_review_order_before_payment / before_submit), which our payment step fires, and
 * their applied cards as total rows, which our summary prints. What is left:
 *
 * - Enter in their code box would place the order (the box is inside the checkout form): it
 *   applies the card instead.
 * - PW Gift Cards reloads totals only on the cart page: after it redeems or removes a card the
 *   checkout is refreshed.
 * - Their fields get our look.
 */
final class GiftCards extends Shim {

	/**
	 * Whether PW Gift Cards is active.
	 */
	private static function pw(): bool {
		return defined( 'PWGC_GIFT_CARD_NOTIFICATIONS_META_KEY' ) || class_exists( '\PW_Gift_Cards' );
	}

	/**
	 * Whether WooCommerce Gift Cards is active.
	 */
	private static function wc_gc(): bool {
		return function_exists( 'WC_GC' );
	}

	/**
	 * Whether either is active.
	 */
	public static function available(): bool {
		return self::pw() || self::wc_gc();
	}

	/**
	 * Name in the admin.
	 */
	public static function label(): string {
		$names = array();
		if ( self::pw() ) {
			$names[] = 'PW WooCommerce Gift Cards';
		}
		if ( self::wc_gc() ) {
			$names[] = 'WooCommerce Gift Cards';
		}
		return $names ? implode( ', ', $names ) : __( 'Gift cards', 'aiolos-checkout-for-woocommerce' );
	}

	/**
	 * What is done.
	 */
	public static function note(): string {
		return __( 'Supported: the gift card field shows in the payment step and applies with Enter; totals refresh after a card is added or removed.', 'aiolos-checkout-for-woocommerce' );
	}

	/**
	 * Nothing to hook on the server: their hooks fire on our checkout.
	 */
	public function run(): void {
	}

	/**
	 * Script parameters.
	 *
	 * @return array
	 */
	public function script_params(): array {
		$params = array(
			'enterApply'    => array(),
			'refreshOnAjax' => array(),
		);
		if ( self::pw() ) {
			$params['enterApply']['#pwgc-redeem-gift-card-number'] = '#pwgc-redeem-button';
			$params['refreshOnAjax']                               = array( 'pw-gift-cards-redeem', 'pw-gift-cards-remove' );
		}
		if ( self::wc_gc() ) {
			$params['enterApply']['#wc_gc_cart_code'] = '#wc_gc_cart_redeem_send';
		}
		return $params;
	}

	/**
	 * Their redeem fields like ours.
	 */
	public function checkout_css(): string {
		$boxes = ':root .acw-form #pwgc-redeem-gift-card-form,:root .acw-form .add_gift_card_form';
		return $boxes . '{margin:16px 0;padding:14px;border:1px solid var(--acw-border,#e5e7eb);border-radius:var(--acw-radius,8px);background:var(--acw-surface,#fff)}'
			. ':root .acw-form #pwgc-redeem-gift-card-number,:root .acw-form #wc_gc_cart_code{width:100%;min-height:44px;padding:10px 12px;border:1px solid var(--acw-border,#e5e7eb);border-radius:var(--acw-radius,8px);background:var(--acw-field,#fff);color:var(--acw-text,#111827);box-sizing:border-box}'
			. ':root .acw-form #pwgc-redeem-button,:root .acw-form #wc_gc_cart_redeem_send{min-height:44px;margin-top:8px;padding:10px 16px;border:1px solid var(--acw-text,#111827);border-radius:var(--acw-radius,8px);background:transparent;color:var(--acw-text,#111827);cursor:pointer}';
	}
}

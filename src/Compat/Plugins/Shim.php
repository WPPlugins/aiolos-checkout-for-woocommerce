<?php
/**
 * Base of a compatibility shim.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Compat\Plugins;

defined( 'ABSPATH' ) || exit;

/**
 * One other plugin that needs a small adjustment to work with this checkout.
 *
 * A shim is only loaded when available() says its plugin is active (a constant, class or function
 * check), so sites without that plugin never load or run its code. Most plugins need no shim: the
 * checkout keeps WooCommerce's markup and hooks, and generic rules (assets/js/compat.js) cover
 * pickup points and the like for any carrier.
 */
abstract class Shim {

	/**
	 * Whether the other plugin is active. Must be cheap: it runs on every request.
	 */
	abstract public static function available(): bool;

	/**
	 * Adds the hooks (called once, on init, when available).
	 */
	abstract public function run(): void;

	/**
	 * The other plugin's name, for the list in the admin.
	 */
	abstract public static function label(): string;

	/**
	 * What this shim does, in a few words, for the list in the admin.
	 */
	public static function note(): string {
		return __( 'Supported', 'aiolos-checkout-for-woocommerce' );
	}

	/**
	 * Parameters for assets/js/compat.js on the checkout, merged with the other shims' ones.
	 *
	 * Known keys: enterApply (input selector => button selector), refreshOnAjax (admin-ajax or
	 * wc-ajax actions after which the checkout is refreshed), couponProxy (bool).
	 *
	 * @return array
	 */
	public function script_params(): array {
		return array();
	}

	/**
	 * CSS printed with the checkout's styles while this shim is active (selectors already prefixed
	 * with `:root ` so a site's own CSS does not override them).
	 */
	public function checkout_css(): string {
		return '';
	}
}

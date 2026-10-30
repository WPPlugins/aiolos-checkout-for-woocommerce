<?php
/**
 * Warns about other plugins that replace the checkout.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Admin;

use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Two plugins that each draw the whole checkout fight over the same page: fields vanish, scripts
 * run twice, payments fail. While Aiolos Checkout's checkout is on, shop managers are told which
 * other one is active and how to keep a single one.
 */
final class Conflicts {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * Checkout plugins by folder name.
	 *
	 * @return array<string,string> folder => product name.
	 */
	public static function known(): array {
		/**
		 * Filters the plugins that replace WooCommerce's checkout (folder => name).
		 *
		 * @since 1.4.0
		 *
		 * @param array<string,string> $plugins Plugins.
		 */
		return (array) apply_filters(
			'aiolos_conflicting_checkout_plugins',
			array(
				'checkout-for-woocommerce'    => 'CheckoutWC',
				'fluid-checkout'              => 'Fluid Checkout',
				'fluid-checkout-pro'          => 'Fluid Checkout PRO',
				'funnel-builder'              => 'FunnelKit Funnel Builder',
				'funnel-builder-pro'          => 'FunnelKit Funnel Builder Pro',
				'cartflows'                   => 'CartFlows',
				'cartflows-pro'               => 'CartFlows Pro',
				'flux-checkout'               => 'Flux Checkout',
				'iconic-flux-checkout'        => 'Flux Checkout',
				'woocommerce-direct-checkout' => 'Direct Checkout',
				'woo-one-page-checkout'       => 'One Page Checkout',
			)
		);
	}

	/**
	 * Active plugins (and network-active ones) whose folder is in a list.
	 *
	 * @param array<string,string> $list folder => name.
	 * @return string[] Names.
	 */
	public static function active( array $list ): array {
		$plugins = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$plugins = array_merge( $plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$found = array();
		foreach ( $plugins as $plugin ) {
			$folder = strtok( (string) $plugin, '/' );
			if ( isset( $list[ $folder ] ) ) {
				$found[ $list[ $folder ] ] = $list[ $folder ];
			}
		}
		return array_values( $found );
	}

	/**
	 * The warning.
	 */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! Settings::enabled( 'checkout_enabled' ) ) {
			return;
		}
		$found = self::active( self::known() );
		if ( ! $found ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Aiolos Checkout', 'aiolos-checkout-for-woocommerce' ) . ':</strong> ';
		echo esc_html(
			sprintf(
				/* translators: %s: plugin names */
				__( '%s also replaces the checkout. Two checkout plugins on the same page conflict (missing fields, payments that fail): keep one. Either deactivate it, or turn off "Checkout" in Aiolos Checkout > General and keep only the side cart.', 'aiolos-checkout-for-woocommerce' ),
				implode( ', ', $found )
			)
		);
		echo '</p></div>';
	}
}

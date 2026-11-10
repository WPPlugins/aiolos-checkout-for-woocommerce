<?php
/**
 * The tools: bypass, preview, debug log, settings transfer.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Starts the tools and adds the "Tools" tab's settings to the schema.
 */
final class Tools {

	/**
	 * Hooks.
	 */
	public static function init(): void {
		// The schema first: the settings are read (and their defaults cached for the request) as soon
		// as anything asks, so a tab registered after the first read would get no defaults.
		add_filter( 'aiolos_settings_fields', array( self::class, 'fields' ), 5 );
		Express::init();
		// Parts that start after this one add fields too: once all have, the settings are read again
		// so every field has its default.
		add_action( 'aiolos_loaded', array( \AiolosCheckout\Settings::class, 'flush' ), 0 );
		Log::init();
		Bypass::init();
		Preview::init();
		Health::init();
		\AiolosCheckout\I18n\Multilingual::init();
		if ( is_admin() ) {
			Transfer::init();
		}
	}

	/**
	 * The Tools tab's settings.
	 *
	 * @param array $fields Schema.
	 * @return array
	 */
	public static function fields( $fields ) {
		$fields          = is_array( $fields ) ? $fields : array();
		$fields['tools'] = array(
			'label'    => __( 'Tools', 'aiolos-checkout-for-woocommerce' ),
			'group'    => 'system',
			'sections' => array(
				'debug'     => array(
					'label'  => __( 'Troubleshooting', 'aiolos-checkout-for-woocommerce' ),
					'fields' => array(
						'debug_log' => array(
							'type'        => 'toggle',
							'label'       => __( 'Debug log', 'aiolos-checkout-for-woocommerce' ),
							'default'     => 'no',
							'description' => __( 'Writes what the plugin does (orders that could not be placed and why, imports, the bypass) to WooCommerce > Status > Logs, source "aiolos-checkout". Turn it on while looking into a problem, then off again.', 'aiolos-checkout-for-woocommerce' ),
						),
					),
				),
				'uninstall' => array(
					'label'  => __( 'When the plugin is deleted', 'aiolos-checkout-for-woocommerce' ),
					'fields' => array(
						'delete_data_on_uninstall' => array(
							'type'        => 'toggle',
							'label'       => __( 'Delete all settings', 'aiolos-checkout-for-woocommerce' ),
							'default'     => 'no',
							'description' => __( 'Off: deleting the plugin keeps its settings, so installing it again brings everything back. On: deleting it removes its settings too. Orders and coupons are never touched.', 'aiolos-checkout-for-woocommerce' ),
						),
					),
				),
			),
		);
		return $fields;
	}
}

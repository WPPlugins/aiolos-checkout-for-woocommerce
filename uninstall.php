<?php
/**
 * When the plugin is deleted: its scheduled tasks always go; its settings only when "Delete all
 * settings" (Tools tab) is on, so installing it again brings everything back. Orders and coupons
 * are never touched.
 *
 * @package AiolosCheckout
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Whether this site asked for its data to be deleted with the plugin.
 */
function aiolos_uninstall_wanted() {
	$settings = get_option( 'aiolos_settings', array() );
	return is_array( $settings ) && isset( $settings['delete_data_on_uninstall'] ) && 'yes' === $settings['delete_data_on_uninstall'];
}

/**
 * Cleans up the current site.
 */
function aiolos_uninstall_site() {
	// Always: nothing of the plugin may run once its code is gone.
	wp_clear_scheduled_hook( 'aiolos_fetch_notices' );
	wp_clear_scheduled_hook( 'acw_fetch_notices' );
	delete_transient( 'aiolos_activation_redirect' );
	delete_transient( 'aiolos_health_runtime_fresh' );
	delete_option( 'aiolos_health_runtime' );

	if ( ! aiolos_uninstall_wanted() ) {
		return false;
	}
	foreach ( array( 'aiolos_settings', 'aiolos_remote_notices', 'aiolos_checkout_page_switched', 'aiolos_checkout_page_notice', 'aiolos_data_version', 'aiolos_activated', 'acw_settings', 'acw_remote_notices', 'acw_checkout_page_switched', 'acw_checkout_page_notice' ) as $aiolos_option ) {
		delete_option( $aiolos_option );
	}
	delete_post_meta_by_key( '_aiolos_checkout_block_backup' );
	delete_post_meta_by_key( '_acw_checkout_block_backup' );
	return true;
}

$aiolos_deleted = false;
if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $aiolos_site_id ) {
		switch_to_blog( (int) $aiolos_site_id );
		$aiolos_deleted = aiolos_uninstall_site() || $aiolos_deleted;
		restore_current_blog();
	}
} else {
	$aiolos_deleted = aiolos_uninstall_site();
}

// User meta is shared by the sites of a network: removed when any site asked for its data to go.
if ( $aiolos_deleted ) {
	foreach ( array( 'aiolos_dismissed_notices', 'acw_dismissed_notices', 'aiolos_activation_notice' ) as $aiolos_meta ) {
		delete_metadata( 'user', 0, $aiolos_meta, '', true );
	}
}

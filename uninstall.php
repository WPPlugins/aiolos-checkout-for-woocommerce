<?php
/**
 * Removes the plugin's settings when it is deleted. Orders and coupons are never touched.
 *
 * @package AiolosCheckout
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the plugin data of the current site.
 */
function aiolos_uninstall_site() {
	foreach ( array( 'aiolos_settings', 'aiolos_remote_notices', 'aiolos_checkout_page_switched', 'aiolos_checkout_page_notice', 'aiolos_data_version', 'acw_settings', 'acw_remote_notices', 'acw_checkout_page_switched', 'acw_checkout_page_notice' ) as $aiolos_option ) {
		delete_option( $aiolos_option );
	}
	delete_post_meta_by_key( '_aiolos_checkout_block_backup' );
	delete_post_meta_by_key( '_acw_checkout_block_backup' );
	wp_clear_scheduled_hook( 'aiolos_fetch_notices' );
	wp_clear_scheduled_hook( 'acw_fetch_notices' );
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $aiolos_site_id ) {
		switch_to_blog( (int) $aiolos_site_id );
		aiolos_uninstall_site();
		restore_current_blog();
	}
} else {
	aiolos_uninstall_site();
}
delete_metadata( 'user', 0, 'aiolos_dismissed_notices', '', true );
delete_metadata( 'user', 0, 'acw_dismissed_notices', '', true );

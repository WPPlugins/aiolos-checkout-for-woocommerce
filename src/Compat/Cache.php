<?php
/**
 * Compatibility with page caches and asset optimizers.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps caching and optimizing plugins from breaking the checkout or the side cart.
 *
 * - The checkout page is never cached and is left unoptimized (no delayed, deferred, combined or
 *   minified scripts): payment gateways' scripts must run exactly as their authors shipped them.
 * - On other pages the side cart's script (and jQuery, which it needs) is kept out of "delay
 *   JavaScript until interaction", so the cart icon and add-to-cart work on the first click.
 * - The side cart never trusts a cached page: its content is fetched with POST (never cached by
 *   CDNs or page caches) and its nonce arrives with that content.
 * - Saving the settings clears the page caches that hold the old markup.
 *
 * Supported: WP Rocket, LiteSpeed Cache, W3 Total Cache, WP Super Cache, WP Fastest Cache,
 * SiteGround Speed Optimizer, Autoptimize, Perfmatters, FlyingPress, Hummingbird, Cache Enabler,
 * Breeze, Nginx Helper, and any cache honoring DONOTCACHEPAGE.
 */
final class Cache {

	/**
	 * Script file names and inline markers kept out of delay/defer/combine on every page.
	 */
	private const SCRIPT_MARKERS = array( 'aiolos-checkout-for-woocommerce/assets/js/', 'aiolosSideCart', 'aiolosCheckout' );

	/**
	 * Hooks.
	 */
	public static function init(): void {
		// WP Rocket.
		add_filter( 'rocket_delay_js_exclusions', array( self::class, 'append_patterns' ) );
		add_filter( 'rocket_exclude_defer_js', array( self::class, 'append_patterns' ) );
		add_filter( 'rocket_exclude_js', array( self::class, 'append_patterns' ) );
		// LiteSpeed Cache.
		add_filter( 'litespeed_optm_js_defer_exc', array( self::class, 'append_patterns' ) );
		add_filter( 'litespeed_optimize_js_excludes', array( self::class, 'append_patterns' ) );
		// Perfmatters.
		add_filter( 'perfmatters_delay_js_exclusions', array( self::class, 'append_patterns' ) );
		// Autoptimize (comma-separated string).
		add_filter( 'autoptimize_filter_js_exclude', array( self::class, 'append_csv' ) );
		// SiteGround Speed Optimizer (script handles).
		add_filter( 'sgo_javascript_combine_exclude', array( self::class, 'append_handles' ) );
		add_filter( 'sgo_js_minify_exclude', array( self::class, 'append_handles' ) );
		add_filter( 'sgo_js_async_exclude', array( self::class, 'append_handles' ) );
		add_filter( 'sgo_javascript_combine_excluded_inline_content', array( self::class, 'append_inline' ) );

		add_action( 'update_option_aiolos_settings', array( self::class, 'purge_all' ) );
	}

	/**
	 * Called when this request shows the checkout: no page cache, no optimization.
	 */
	public static function checkout_page(): void {
		foreach ( array( 'DONOTCACHEPAGE', 'DONOTCACHEDB', 'DONOTCACHEOBJECT', 'DONOTMINIFY', 'DONOTROCKETOPTIMIZE', 'DONOTDELAYJS' ) as $constant ) {
			if ( ! defined( $constant ) ) {
				define( $constant, true );
			}
		}
		// LiteSpeed Cache: no cache, no optimization on this page.
		do_action( 'litespeed_control_set_nocache', 'Aiolos Checkout' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		do_action( 'litespeed_disable_all', 'Aiolos Checkout' ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		// Autoptimize, Perfmatters, FlyingPress, WP Rocket.
		add_filter( 'autoptimize_filter_noptimize', '__return_true' );
		add_filter( 'perfmatters_delay_js', '__return_false' );
		add_filter( 'perfmatters_defer_js', '__return_false' );
		add_filter( 'flying_press_is_cacheable', '__return_false' );
		add_filter( 'rocket_delay_js_exclusions', array( self::class, 'exclude_everything' ) );
		// Hummingbird.
		add_filter( 'wphb_should_cache_request_pre', '__return_false' );
		add_filter( 'wp_hummingbird_is_active_module_minify', '__return_false' );
	}

	/**
	 * Adds our markers to a list of patterns.
	 *
	 * @param mixed $patterns Patterns.
	 * @return array
	 */
	public static function append_patterns( $patterns ): array {
		$patterns = is_array( $patterns ) ? $patterns : array_filter( array( (string) $patterns ) );
		return array_values( array_unique( array_merge( $patterns, self::SCRIPT_MARKERS, array( '/jquery-?[0-9.]*(.min|.slim|.slim.min)?.js', 'jquery-core', 'jquery-migrate' ) ) ) );
	}

	/**
	 * Adds our markers to a comma-separated list.
	 *
	 * @param mixed $list List.
	 */
	public static function append_csv( $list ): string {
		$list = trim( (string) $list );
		return ( '' === $list ? '' : rtrim( $list, ', ' ) . ', ' ) . implode( ', ', self::SCRIPT_MARKERS );
	}

	/**
	 * Adds our script handles (and jQuery) to a list of handles.
	 *
	 * @param mixed $handles Handles.
	 * @return array
	 */
	public static function append_handles( $handles ): array {
		$handles = is_array( $handles ) ? $handles : array();
		return array_values( array_unique( array_merge( $handles, array( 'aiolos-side-cart', 'aiolos-checkout', 'jquery', 'jquery-core', 'wc-checkout', 'wc-cart-fragments' ) ) ) );
	}

	/**
	 * Adds our inline script markers to a list of inline contents.
	 *
	 * @param mixed $contents Contents.
	 * @return array
	 */
	public static function append_inline( $contents ): array {
		$contents = is_array( $contents ) ? $contents : array();
		return array_values( array_unique( array_merge( $contents, array( 'aiolosSideCart', 'aiolosCheckout', 'wc_checkout_params' ) ) ) );
	}

	/**
	 * WP Rocket: on the checkout, nothing is delayed.
	 *
	 * @param mixed $patterns Patterns.
	 * @return array
	 */
	public static function exclude_everything( $patterns ): array {
		$patterns   = is_array( $patterns ) ? $patterns : array();
		$patterns[] = '(.*)';
		return $patterns;
	}

	/**
	 * Clears the page caches (after the settings change what pages show).
	 */
	public static function purge_all(): void {
		// phpcs:disable WooCommerce.Commenting.CommentHooks.MissingHookComment
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'rocket_clean_minify' ) ) {
			rocket_clean_minify();
		}
		do_action( 'litespeed_purge_all' );
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( class_exists( '\autoptimizeCache' ) && method_exists( '\autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
		}
		if ( class_exists( '\FlyingPress\Purge' ) && method_exists( '\FlyingPress\Purge', 'purge_everything' ) ) {
			\FlyingPress\Purge::purge_everything();
		}
		do_action( 'wphb_clear_page_cache' );
		do_action( 'cache_enabler_clear_complete_cache' );
		do_action( 'breeze_clear_all_cache' );
		do_action( 'rt_nginx_helper_purge_all' );
		// phpcs:enable
	}
}

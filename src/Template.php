<?php
/**
 * Template loading.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout;

defined( 'ABSPATH' ) || exit;

/**
 * Loads a template from the theme (yourtheme/aiolos-checkout/{name}.php) or from the plugin.
 */
final class Template {

	/**
	 * Path of a template.
	 *
	 * @param string $name Name without extension, e.g. "checkout/page".
	 */
	public static function locate( string $name ): string {
		$name  = preg_replace( '#[^a-z0-9/_-]#', '', strtolower( $name ) );
		$theme = locate_template( array( 'aiolos-checkout/' . $name . '.php' ) );
		$path  = $theme ? $theme : AIOLOS_CHECKOUT_PATH . 'templates/' . $name . '.php';

		/**
		 * Filters the path of a template.
		 *
		 * @since 1.0.0
		 *
		 * @param string $path Absolute path.
		 * @param string $name Template name.
		 */
		return (string) apply_filters( 'aiolos_template_path', $path, $name );
	}

	/**
	 * Prints a template.
	 *
	 * @param string $name Name.
	 * @param array  $args Variables for the template.
	 */
	public static function render( string $name, array $args = array() ): void {
		$path = self::locate( $name );
		if ( ! is_readable( $path ) ) {
			return;
		}
		( static function ( $aiolos_template_path, $args ) {
			extract( $args, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			include $aiolos_template_path;
		} )( $path, $args );
	}

	/**
	 * Returns a template's output.
	 *
	 * @param string $name Name.
	 * @param array  $args Variables for the template.
	 */
	public static function capture( string $name, array $args = array() ): string {
		ob_start();
		self::render( $name, $args );
		return (string) ob_get_clean();
	}
}

<?php
/**
 * PSR-4 autoloader for the AiolosCheckout namespace.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout;

defined( 'ABSPATH' ) || exit;

/**
 * Maps AiolosCheckout\Foo\Bar to src/Foo/Bar.php.
 */
final class Autoloader {

	private const PREFIX = 'AiolosCheckout\\';

	/**
	 * Base directory of the namespace.
	 *
	 * @var string
	 */
	private static $base_dir = '';

	/**
	 * Registers the autoloader.
	 *
	 * @param string $base_dir Directory that holds the namespace root, with a trailing slash.
	 */
	public static function register( string $base_dir ): void {
		self::$base_dir = $base_dir;
		spl_autoload_register( array( self::class, 'load' ) );
	}

	/**
	 * Loads a class of this plugin.
	 *
	 * @param string $class_name Fully qualified class name.
	 */
	public static function load( string $class_name ): void {
		if ( 0 !== strpos( $class_name, self::PREFIX ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( self::PREFIX ) );
		$file     = self::$base_dir . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}

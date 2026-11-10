<?php
/**
 * Generic protections of the checkout page against theme and builder output.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Compat;

use AiolosCheckout\Checkout\Checkout;
use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * On our checkout only:
 *
 * - Lazy loading: themes and optimizers swap `src` for `data-src` and rely on their own script,
 *   which may not run on this page: our logo and product images are marked to be skipped by every
 *   common lazy loader, and a `src` already swapped is put back (compat.js does the same for HTML
 *   rewritten after PHP).
 * - Generated CSS: themes and builders write their CSS into uploads (Porto, JupiterX, The7, Avada,
 *   Divi, Beaver Builder, Oxygen…), and builder plugins load their front-end CSS everywhere
 *   (WPBakery, Fusion, Oxygen…). With "Distraction-free page" on, they are left off like the
 *   theme's own files.
 * - Notices: a theme's copy of WooCommerce's notices templates gives other markup than our inline
 *   error handling reads: WooCommerce's own templates are used.
 */
final class Page {

	/**
	 * Classes and attributes lazy loaders (WP Rocket, LiteSpeed, Smush, Jetpack, a3, Perfmatters,
	 * Autoptimize, themes) skip.
	 */
	private const NO_LAZY_CLASSES = 'skip-lazy no-lazy';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_filter( 'wp_get_attachment_image_attributes', array( self::class, 'image_attributes' ), PHP_INT_MAX );
		add_filter( 'woocommerce_cart_item_thumbnail', array( self::class, 'thumbnail_html' ), PHP_INT_MAX );
		add_filter( 'rocket_lazyload_excluded_attributes', array( self::class, 'lazy_excluded_attributes' ) );
		add_filter( 'litespeed_media_lazy_img_cls_excludes', array( self::class, 'lazy_excluded_classes' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'dequeue_generated_css' ), PHP_INT_MAX );
		add_action( 'wp_print_styles', array( self::class, 'dequeue_generated_css' ), PHP_INT_MAX );
		add_action( 'wp_print_footer_scripts', array( self::class, 'dequeue_generated_css' ), 1 );
		add_filter( 'wc_get_template', array( self::class, 'notices_template' ), PHP_INT_MAX - 1, 2 );
	}

	/* ------------------------------------------------------------------ lazy loading */

	/**
	 * Image attributes on our page: skipped by lazy loaders, `src` restored if a theme moved it.
	 *
	 * @param mixed $attr Attributes.
	 * @return mixed
	 */
	public static function image_attributes( $attr ) {
		if ( ! is_array( $attr ) || ! Checkout::active() ) {
			return $attr;
		}
		$class                  = isset( $attr['class'] ) && is_string( $attr['class'] ) ? $attr['class'] : '';
		$attr['class']          = trim( $class . ' ' . self::NO_LAZY_CLASSES );
		$attr['data-no-lazy']   = '1';
		$attr['data-skip-lazy'] = '1';
		$src                    = isset( $attr['src'] ) && is_string( $attr['src'] ) ? $attr['src'] : '';
		if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
			foreach ( array( 'data-src', 'data-lazy-src', 'data-original' ) as $key ) {
				if ( ! empty( $attr[ $key ] ) && is_string( $attr[ $key ] ) ) {
					$attr['src'] = $attr[ $key ];
					break;
				}
			}
		}
		foreach ( array( 'data-srcset', 'data-lazy-srcset' ) as $key ) {
			if ( empty( $attr['srcset'] ) && ! empty( $attr[ $key ] ) && is_string( $attr[ $key ] ) ) {
				$attr['srcset'] = $attr[ $key ];
			}
		}
		return $attr;
	}

	/**
	 * Product thumbnails of the summary: the same marks on every `<img>` of the HTML.
	 *
	 * @param mixed $html Thumbnail HTML.
	 * @return mixed
	 */
	public static function thumbnail_html( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<img' ) || ! Checkout::active() ) {
			return $html;
		}
		return (string) preg_replace_callback(
			'/<img\b([^>]*)>/i',
			static function ( $found ) {
				$attrs = $found[1];
				if ( false === stripos( $attrs, 'data-no-lazy' ) ) {
					$attrs = ' data-no-lazy="1" data-skip-lazy="1"' . $attrs;
				}
				if ( preg_match( '/\bclass\s*=\s*(["\'])(.*?)\1/i', $attrs ) ) {
					if ( ! preg_match( '/\bclass\s*=\s*(["\'])[^"\']*\bskip-lazy\b/i', $attrs ) ) {
						$attrs = (string) preg_replace( '/\bclass\s*=\s*(["\'])/i', 'class=$1' . self::NO_LAZY_CLASSES . ' ', $attrs, 1 );
					}
				} else {
					$attrs = ' class="' . self::NO_LAZY_CLASSES . '"' . $attrs;
				}
				return '<img' . $attrs . '>';
			},
			$html
		);
	}

	/**
	 * WP Rocket: images with our marks are not lazy-loaded.
	 *
	 * @param mixed $attributes Attributes.
	 * @return mixed
	 */
	public static function lazy_excluded_attributes( $attributes ) {
		if ( ! is_array( $attributes ) ) {
			return $attributes;
		}
		$attributes[] = 'data-skip-lazy="1"';
		return array_values( array_unique( $attributes ) );
	}

	/**
	 * LiteSpeed: images with our classes are not lazy-loaded.
	 *
	 * @param mixed $classes Classes.
	 * @return mixed
	 */
	public static function lazy_excluded_classes( $classes ) {
		if ( ! is_array( $classes ) ) {
			return $classes;
		}
		$classes[] = 'skip-lazy';
		return array_values( array_unique( $classes ) );
	}

	/* ------------------------------------------------------------------ generated CSS */

	/**
	 * Markers of generated theme/builder CSS in uploads, and of builder plugins' folders.
	 *
	 * @return array{uploads:string[],plugins:string[]}
	 */
	private static function markers(): array {
		$themes = array_unique( array( (string) get_template(), (string) get_stylesheet() ) );

		/**
		 * Filters the markers of generated CSS left off Aiolos Checkout's page with
		 * "Distraction-free page": folders under uploads (`uploads`) and builder plugin folders
		 * (`plugins`).
		 *
		 * @since 1.6.0
		 *
		 * @param array $markers uploads => string[], plugins => string[].
		 */
		$markers = (array) apply_filters(
			'aiolos_generated_css_markers',
			array(
				'uploads' => array_merge( array_filter( $themes ), array( 'porto_styles', 'jupiterx', 'the7', 'dt-the7', 'fusion-styles', 'avada-styles', 'et-cache', 'bb-theme', 'bb-plugin', 'oxygen', 'astra-addon', 'kadence', 'generateblocks', 'uag-plugin', 'wpbakery', 'js_composer' ) ),
				'plugins' => array( 'js_composer', 'fusion-builder', 'fusion-core', 'oxygen', 'us-core', 'bb-plugin', 'beaver-builder-lite-version', 'bb-theme-builder', 'divi-builder', 'breakdance', 'kingcomposer', 'csshero', 'css-hero' ),
			)
		);
		return array(
			'uploads' => array_values( array_filter( (array) ( $markers['uploads'] ?? array() ), 'is_string' ) ),
			'plugins' => array_values( array_filter( (array) ( $markers['plugins'] ?? array() ), 'is_string' ) ),
		);
	}

	/**
	 * Whether a stylesheet URL is generated theme/builder CSS or a builder plugin's CSS.
	 *
	 * @param mixed $src     Source URL.
	 * @param array $markers Markers.
	 */
	private static function is_generated_css( $src, array $markers ): bool {
		if ( ! is_string( $src ) || '' === $src ) {
			return false;
		}
		$path    = (string) wp_parse_url( $src, PHP_URL_PATH );
		$uploads = wp_get_upload_dir();
		$base    = (string) wp_parse_url( (string) ( $uploads['baseurl'] ?? '' ), PHP_URL_PATH );
		if ( '' !== $base && 0 === strpos( $path, trailingslashit( $base ) ) ) {
			$rest = substr( $path, strlen( trailingslashit( $base ) ) );
			foreach ( $markers['uploads'] as $marker ) {
				if ( '' !== $marker && preg_match( '#(^|/)' . preg_quote( $marker, '#' ) . '([/_.-]|$)#i', $rest ) ) {
					return true;
				}
			}
			return false;
		}
		$plugins = (string) wp_parse_url( plugins_url(), PHP_URL_PATH );
		if ( '' !== $plugins && 0 === strpos( $path, trailingslashit( $plugins ) ) ) {
			$folder = strtok( substr( $path, strlen( trailingslashit( $plugins ) ) ), '/' );
			return in_array( $folder, $markers['plugins'], true );
		}
		return false;
	}

	/**
	 * Leaves generated theme/builder CSS off our page.
	 */
	public static function dequeue_generated_css(): void {
		if ( ! Checkout::active() || ! Settings::enabled( 'remove_theme_assets' ) ) {
			return;
		}
		/** This filter is documented in src/Compat/Plugins/Elementor.php */
		$keep    = (array) apply_filters( 'aiolos_kept_builder_assets', array() );
		$markers = self::markers();
		$styles  = wp_styles();
		foreach ( (array) $styles->queue as $handle ) {
			$handle = (string) $handle;
			if ( in_array( $handle, $keep, true ) || ! isset( $styles->registered[ $handle ] ) ) {
				continue;
			}
			if ( self::is_generated_css( $styles->registered[ $handle ]->src, $markers ) ) {
				$styles->dequeue( $handle );
			}
		}
	}

	/* ------------------------------------------------------------------ notices */

	/**
	 * WooCommerce's own notices templates on our page (and in its AJAX), unless a folder is allowed
	 * through `aiolos_template_allowed_paths` or a theme copy through `aiolos_theme_template_allowed`.
	 *
	 * @param mixed  $template      Located template.
	 * @param string $template_name Template name.
	 * @return mixed
	 */
	public static function notices_template( $template, $template_name ) {
		if ( ! is_string( $template ) || ! is_string( $template_name ) || 0 !== strpos( $template_name, 'notices/' ) || ! Checkout::active() ) {
			return $template;
		}
		$file  = wp_normalize_path( $template );
		$wc    = trailingslashit( wp_normalize_path( WC()->plugin_path() ) ) . 'templates/';
		$own   = $wc . $template_name;
		$alive = 0 === strpos( $file, $wc ) || 0 === strpos( $file, trailingslashit( wp_normalize_path( AIOLOS_CHECKOUT_PATH ) ) );
		if ( $alive || ! file_exists( $own ) ) {
			return $template;
		}
		/** This filter is documented in src/Checkout/Checkout.php */
		$allowed = (array) apply_filters( 'aiolos_template_allowed_paths', array(), $template_name );
		foreach ( $allowed as $path ) {
			if ( is_string( $path ) && '' !== $path && 0 === strpos( $file, trailingslashit( wp_normalize_path( $path ) ) ) ) {
				return $template;
			}
		}
		if ( Checkout::from_theme_dir( $file ) && apply_filters( 'aiolos_theme_template_allowed', false, $template_name ) ) { // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment -- documented in Checkout::locate_template().
			return $template;
		}
		return $own;
	}
}

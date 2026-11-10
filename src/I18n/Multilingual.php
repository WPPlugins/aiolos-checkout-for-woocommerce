<?php
/**
 * WPML and Polylang: the shop owner's texts and pages in the visitor's language.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\I18n;

use AiolosCheckout\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Texts typed into the settings (header badge, footer, trust lines, Pro's bump titles…) are listed
 * in wpml-config.xml, which WPML String Translation and Polylang both read: they register the
 * strings and translate the option when it is read. This class adds what that file cannot do:
 *
 * - Pages chosen in the settings (store policies) open in the visitor's language, with the
 *   translated page's title when the label was the page title.
 * - Polylang with its WPML compatibility turned off (PLL_WPML_COMPAT false) gets the strings
 *   registered with pll_register_string() and translated with pll__().
 * - The settings are read again once the language is known (Polylang can decide it after the
 *   plugin has started).
 *
 * The list of text settings is generated from the schema into keys.php by dev/i18n/wpml-config.mjs.
 */
final class Multilingual {

	public const GROUP = 'Aiolos Checkout';

	/**
	 * Hooks, only with a multilingual plugin.
	 */
	public static function init(): void {
		if ( ! self::wpml() && ! self::polylang() ) {
			return;
		}
		// After the translation plugins' own option filters (they run at 10).
		add_filter( 'option_' . Settings::OPTION, array( self::class, 'translate' ), 20 );
		add_action( 'pll_language_defined', array( Settings::class, 'flush' ) );
		add_action( 'wpml_language_has_switched', array( Settings::class, 'flush' ) );
		if ( self::polylang_without_config() ) {
			add_action( 'admin_init', array( self::class, 'register_strings' ) );
		}
	}

	/**
	 * Whether WPML is active.
	 */
	public static function wpml(): bool {
		return defined( 'ICL_SITEPRESS_VERSION' ) && ! self::polylang();
	}

	/**
	 * Whether Polylang is active.
	 */
	public static function polylang(): bool {
		return defined( 'POLYLANG_VERSION' ) && function_exists( 'pll_get_post' );
	}

	/**
	 * Polylang without its reading of wpml-config.xml: the strings are ours to register.
	 */
	private static function polylang_without_config(): bool {
		return self::polylang() && defined( 'PLL_WPML_COMPAT' ) && ! PLL_WPML_COMPAT && function_exists( 'pll_register_string' );
	}

	/**
	 * The text settings: [ 'texts' => keys, 'lists' => key => columns ].
	 *
	 * @return array{texts:string[],lists:array<string,string[]>}
	 */
	public static function keys(): array {
		static $keys = null;
		if ( null === $keys ) {
			$file = __DIR__ . '/keys.php';
			$data = is_readable( $file ) ? include $file : array();
			$keys = array(
				'texts' => isset( $data['texts'] ) && is_array( $data['texts'] ) ? $data['texts'] : array(),
				'lists' => isset( $data['lists'] ) && is_array( $data['lists'] ) ? $data['lists'] : array(),
			);
			/**
			 * Filters the settings that hold texts for customers (translated by WPML/Polylang).
			 *
			 * @since 1.6.0
			 *
			 * @param array $keys [ 'texts' => string[], 'lists' => [ key => columns ] ].
			 */
			$keys = (array) apply_filters( 'aiolos_translatable_settings', $keys );
		}
		return $keys;
	}

	/**
	 * Whether this request shows the shop to a visitor (not the settings screen, where the saved
	 * values must be shown and saved as they are).
	 */
	private static function front(): bool {
		return ! is_admin() || wp_doing_ajax();
	}

	/**
	 * Translates the read option on the front end.
	 *
	 * @param mixed $value Option value.
	 * @return mixed
	 */
	public static function translate( $value ) {
		if ( ! is_array( $value ) || ! self::front() ) {
			return $value;
		}
		if ( isset( $value['store_policies'] ) && is_array( $value['store_policies'] ) ) {
			$value['store_policies'] = self::policies( $value['store_policies'] );
		}
		if ( self::polylang_without_config() && function_exists( 'pll__' ) ) {
			$value = self::each_text(
				$value,
				static function ( string $text ): string {
					return (string) pll__( $text );
				}
			);
		}
		return $value;
	}

	/**
	 * Store policy pages in the visitor's language.
	 *
	 * @param array $rows Rows: label, page.
	 * @return array
	 */
	private static function policies( array $rows ): array {
		foreach ( $rows as $i => $row ) {
			if ( ! is_array( $row ) || empty( $row['page'] ) || ! is_scalar( $row['page'] ) ) {
				continue;
			}
			$page       = absint( $row['page'] );
			$translated = self::page( $page );
			if ( $translated && $translated !== $page ) {
				// A label that is the page's own title follows the translated page's title.
				$label = isset( $row['label'] ) && is_string( $row['label'] ) ? $row['label'] : '';
				if ( '' === $label || wp_strip_all_tags( get_the_title( $page ) ) === $label ) {
					$rows[ $i ]['label'] = wp_strip_all_tags( get_the_title( $translated ) );
				}
				$rows[ $i ]['page'] = $translated;
			}
		}
		return $rows;
	}

	/**
	 * A page's translation in the current language (the page itself when there is none).
	 *
	 * @param int $page Page id.
	 */
	public static function page( int $page ): int {
		if ( $page <= 0 ) {
			return $page;
		}
		if ( self::polylang() ) {
			$translated = pll_get_post( $page );
			return $translated ? (int) $translated : $page;
		}
		/** WPML's documented filter. */
		$translated = apply_filters( 'wpml_object_id', $page, 'page', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		return $translated ? (int) $translated : $page;
	}

	/**
	 * Applies a callback to every text setting of a settings array.
	 *
	 * @param array    $value    Settings.
	 * @param callable $callback string => string.
	 * @return array
	 */
	private static function each_text( array $value, callable $callback ): array {
		$keys = self::keys();
		foreach ( $keys['texts'] as $key ) {
			if ( isset( $value[ $key ] ) && is_string( $value[ $key ] ) && '' !== $value[ $key ] ) {
				$value[ $key ] = $callback( $value[ $key ] );
			}
		}
		foreach ( $keys['lists'] as $key => $columns ) {
			if ( ! isset( $value[ $key ] ) || ! is_array( $value[ $key ] ) ) {
				continue;
			}
			foreach ( $value[ $key ] as $i => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				foreach ( (array) $columns as $column ) {
					if ( isset( $row[ $column ] ) && is_string( $row[ $column ] ) && '' !== $row[ $column ] ) {
						$value[ $key ][ $i ][ $column ] = $callback( $row[ $column ] );
					}
				}
			}
		}
		return $value;
	}

	/**
	 * Registers the saved texts with Polylang (Languages > Translations).
	 */
	public static function register_strings(): void {
		if ( ! function_exists( 'pll_register_string' ) ) {
			return;
		}
		$saved = get_option( Settings::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			return;
		}
		self::each_text(
			$saved,
			static function ( string $text ): string {
				$lines = count( explode( "\n", $text ) );
				pll_register_string( self::name( $text ), $text, self::GROUP, $lines > 1 );
				return $text;
			}
		);
	}

	/**
	 * A short name for a string in Polylang's list.
	 *
	 * @param string $text Text.
	 */
	private static function name( string $text ): string {
		return wp_html_excerpt( wp_strip_all_tags( $text ), 40, '…' );
	}
}

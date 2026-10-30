<?php
/**
 * Presentation helpers for cart items, shared by the checkout summary and the side cart.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Cart;

defined( 'ABSPATH' ) || exit;

/**
 * Reads cart items through WooCommerce's filters, so other plugins' changes to names, prices,
 * thumbnails and item data (add-ons, bundles, subscriptions) show as on the classic cart.
 */
final class CartItem {

	/**
	 * Product name, as the cart shows it (HTML from filters, made safe).
	 *
	 * @param array  $item Cart item.
	 * @param string $key  Cart item key.
	 */
	public static function name( array $item, string $key ): string {
		$name = apply_filters( 'woocommerce_cart_item_name', self::base_name( $item ), $item, $key ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		return wp_kses_post( (string) $name );
	}

	/**
	 * Product name without the variation's attributes (they are shown on the meta line):
	 * "Classic Cotton T-Shirt", not "Classic Cotton T-Shirt - L, Blue".
	 *
	 * @param array $item Cart item.
	 */
	public static function base_name( array $item ): string {
		$product = $item['data'];
		if ( $product instanceof \WC_Product_Variation ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( $parent ) {
				return $parent->get_name();
			}
		}
		return $product instanceof \WC_Product ? $product->get_name() : '';
	}

	/**
	 * Variation values and item data on one line: "L · Blue · Gift wrap: Yes".
	 *
	 * Plain text (escape it when printing). Attribute values are shown alone (the customer knows what "L" is); other data keeps its label.
	 *
	 * @param array $item Cart item.
	 */
	public static function meta_line( array $item ): string {
		$parts = array();
		foreach ( self::data_list( $item ) as $entry ) {
			$label = trim( wp_strip_all_tags( (string) ( $entry['key'] ?? '' ) ) );
			$value = trim( wp_strip_all_tags( (string) ( $entry['display'] ?? ( $entry['value'] ?? '' ) ) ) );
			if ( '' === $value ) {
				continue;
			}
			if ( '' === $label ) {
				$parts[] = $value;
			} elseif ( ! empty( $entry['aiolos_attribute'] ) ) {
				// "Blue", "One size" read on their own; a short value keeps its name: "Size L", "EU 42".
				$parts[] = ( function_exists( 'mb_strlen' ) ? mb_strlen( $value ) : strlen( $value ) ) <= 3 ? $label . ' ' . $value : $value;
			} else {
				$parts[] = $label . ': ' . $value;
			}
		}
		return implode( ' · ', $parts );
	}

	/**
	 * Variation attributes and item data, as wc_get_formatted_cart_item_data() collects them;
	 * attribute entries are marked aiolos_attribute.
	 *
	 * @param array $item Cart item.
	 * @return array
	 */
	public static function data_list( array $item ): array {
		$product = $item['data'];
		$data    = array();
		if ( $product instanceof \WC_Product && $product->is_type( 'variation' ) && ! empty( $item['variation'] ) && is_array( $item['variation'] ) ) {
			foreach ( $item['variation'] as $name => $value ) {
				$taxonomy = wc_attribute_taxonomy_name( str_replace( 'attribute_pa_', '', urldecode( (string) $name ) ) );
				if ( taxonomy_exists( $taxonomy ) ) {
					$term = get_term_by( 'slug', $value, $taxonomy );
					if ( ! is_wp_error( $term ) && $term && $term->name ) {
						$value = $term->name;
					}
					$label = wc_attribute_label( $taxonomy );
				} else {
					$value = apply_filters( 'woocommerce_variation_option_name', $value, null, $taxonomy, $product ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
					$label = wc_attribute_label( str_replace( 'attribute_', '', (string) $name ), $product );
				}
				if ( '' === (string) $value ) {
					continue;
				}
				$data[] = array(
					'key'              => $label,
					'value'            => $value,
					'aiolos_attribute' => true,
				);
			}
		}
		return (array) apply_filters( 'woocommerce_get_item_data', $data, $item ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
	}

	/**
	 * Line subtotal, as the cart shows it.
	 *
	 * @param array  $item Cart item.
	 * @param string $key  Cart item key.
	 */
	public static function subtotal( array $item, string $key ): string {
		$html = apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $item['data'], $item['quantity'] ), $item, $key ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		return wp_kses_post( (string) $html );
	}

	/**
	 * Regular line subtotal when the product is on sale (for a struck-through price), else ''.
	 *
	 * @param array $item Cart item.
	 */
	public static function regular_subtotal( array $item ): string {
		$product = $item['data'];
		if ( ! $product instanceof \WC_Product || ! $product->is_on_sale() ) {
			return '';
		}
		$regular = (float) $product->get_regular_price();
		if ( $regular <= 0 ) {
			return '';
		}
		$args    = array(
			'qty'   => (int) $item['quantity'],
			'price' => $regular,
		);
		$amount  = WC()->cart->display_prices_including_tax() ? wc_get_price_including_tax( $product, $args ) : wc_get_price_excluding_tax( $product, $args );
		$current = WC()->cart->display_prices_including_tax() ? wc_get_price_including_tax( $product, array( 'qty' => (int) $item['quantity'] ) ) : wc_get_price_excluding_tax( $product, array( 'qty' => (int) $item['quantity'] ) );
		return $amount > $current ? wp_kses_post( wc_price( $amount ) ) : '';
	}

	/**
	 * Sale percentage, e.g. 17, or 0.
	 *
	 * @param array $item Cart item.
	 */
	public static function sale_percent( array $item ): int {
		$product = $item['data'];
		if ( ! $product instanceof \WC_Product || ! $product->is_on_sale() ) {
			return 0;
		}
		$regular = (float) $product->get_regular_price();
		$price   = (float) $product->get_price();
		return ( $regular > 0 && $price < $regular ) ? (int) round( ( 1 - $price / $regular ) * 100 ) : 0;
	}

	/**
	 * Thumbnail HTML.
	 *
	 * @param array  $item Cart item.
	 * @param string $key  Cart item key.
	 * @param string $size Image size.
	 */
	public static function thumbnail( array $item, string $key, string $size = 'woocommerce_thumbnail' ): string {
		$product = $item['data'];
		$html    = apply_filters( 'woocommerce_cart_item_thumbnail', $product->get_image( $size, array( 'loading' => 'lazy' ) ), $item, $key ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		return wp_kses_post( (string) $html );
	}

	/**
	 * Product permalink, or '' when the product is not visible.
	 *
	 * @param array  $item Cart item.
	 * @param string $key  Cart item key.
	 */
	public static function permalink( array $item, string $key ): string {
		$product = $item['data'];
		$link    = apply_filters( 'woocommerce_cart_item_permalink', $product->is_visible() ? $product->get_permalink( $item ) : '', $item, $key ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		return (string) $link;
	}

	/**
	 * Stock badge: [ 'text' => ..., 'tone' => success|warning ] or null.
	 *
	 * @param array $item      Cart item.
	 * @param int   $low_from  Show "Only N left" at or under this stock (0: never).
	 */
	public static function stock_badge( array $item, int $low_from ): ?array {
		$product = $item['data'];
		if ( ! $product instanceof \WC_Product ) {
			return null;
		}
		if ( $product->managing_stock() && $low_from > 0 ) {
			$stock = (int) $product->get_stock_quantity();
			if ( $stock > 0 && $stock <= $low_from ) {
				return array(
					/* translators: %d: units left in stock */
					'text' => sprintf( _n( 'Only %d left', 'Only %d left', $stock, 'aiolos-checkout-for-woocommerce' ), $stock ),
					'tone' => 'warning',
				);
			}
		}
		if ( $product->is_on_backorder( (int) $item['quantity'] ) ) {
			return array(
				'text' => __( 'On backorder', 'aiolos-checkout-for-woocommerce' ),
				'tone' => 'warning',
			);
		}
		return null;
	}

	/**
	 * Whether the quantity can be changed (not sold individually, not locked by another plugin).
	 *
	 * @param array  $item Cart item.
	 * @param string $key  Cart item key.
	 */
	public static function quantity_editable( array $item, string $key ): bool {
		$product  = $item['data'];
		$editable = $product instanceof \WC_Product && ! $product->is_sold_individually() && ! self::is_child_item( $item );

		/**
		 * Filters whether a cart item's quantity can be changed in the side cart.
		 *
		 * @since 1.0.0
		 *
		 * @param bool   $editable Whether it can.
		 * @param array  $item     Cart item.
		 * @param string $key      Cart item key.
		 */
		return (bool) apply_filters( 'aiolos_cart_item_quantity_editable', $editable, $item, $key );
	}

	/**
	 * Whether the item belongs to another item (a product in a bundle, a composite, a grouped
	 * kit): its quantity and removal follow its parent.
	 *
	 * @param array $item Cart item.
	 */
	public static function is_child_item( array $item ): bool {
		foreach ( array( 'bundled_by', 'composite_parent', 'woosb_parent_id', 'wooco_parent_id', 'mnm_container', 'yith_wapo_parent', 'gift_card_parent' ) as $key ) {
			if ( ! empty( $item[ $key ] ) ) {
				return true;
			}
		}

		/**
		 * Filters whether a cart item is part of another item.
		 *
		 * @since 1.0.0
		 *
		 * @param bool  $child Whether it is.
		 * @param array $item  Cart item.
		 */
		return (bool) apply_filters( 'aiolos_cart_item_is_child', false, $item );
	}

	/**
	 * Largest quantity allowed, or 0 for no limit.
	 *
	 * @param array $item Cart item.
	 */
	public static function max_quantity( array $item ): int {
		$product = $item['data'];
		$max     = $product instanceof \WC_Product ? (int) $product->get_max_purchase_quantity() : 0;
		return $max > 0 ? $max : 0;
	}

	/**
	 * Changes a cart item's quantity (0 removes it) through WooCommerce's cart API and the cart
	 * page's validation, which plugins use for their min/max/step rules.
	 *
	 * @param string $key      Cart item key.
	 * @param int    $quantity New quantity.
	 * @return array errors (string[]), removed (key and name of a removed item, or null), missing (bool).
	 */
	public static function set_quantity( string $key, int $quantity ): array {
		$cart   = WC()->cart;
		$item   = '' !== $key ? $cart->get_cart_item( $key ) : array();
		$result = array(
			'errors'  => array(),
			'removed' => null,
			'missing' => false,
		);
		if ( ! $item ) {
			$result['missing'] = true;
			$result['errors']  = array( __( 'This product is no longer in your cart.', 'aiolos-checkout-for-woocommerce' ) );
			return $result;
		}

		wc_clear_notices();
		if ( $quantity <= 0 ) {
			$result['removed'] = array(
				'key'  => $key,
				'name' => wp_strip_all_tags( $item['data']->get_name() ),
			);
			$cart->remove_cart_item( $key );
		} elseif ( self::quantity_editable( $item, $key ) ) {
			$max = self::max_quantity( $item );
			if ( $max > 0 && $quantity > $max ) {
				$quantity = $max;
				/* translators: %d: largest quantity allowed */
				wc_add_notice( sprintf( __( 'You can buy at most %d of this product.', 'aiolos-checkout-for-woocommerce' ), $max ), 'error' );
			}
			if ( apply_filters( 'woocommerce_update_cart_validation', true, $key, $item, $quantity ) ) { // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
				$cart->set_quantity( $key, $quantity, false );
			}
		}
		foreach ( wc_get_notices( 'error' ) as $notice ) {
			$text = is_array( $notice ) ? ( $notice['notice'] ?? '' ) : $notice;
			$text = trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES, 'UTF-8' ) );
			if ( '' !== $text ) {
				$result['errors'][] = $text;
			}
		}
		wc_clear_notices();
		return $result;
	}
}

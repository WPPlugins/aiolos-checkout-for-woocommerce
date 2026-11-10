<?php
/**
 * Block parser without the Checkout block.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Checkout;

defined( 'ABSPATH' ) || exit;

/**
 * Used while Aiolos Checkout shows the checkout: WooCommerce's Checkout block is left out of every
 * parse, so has_block( 'woocommerce/checkout' ) is false and plugins load what the classic checkout
 * needs (gateways enqueue different scripts for the block).
 */
class NonCheckoutBlockParser extends \WP_Block_Parser {

	/**
	 * Parses a document, then drops the Checkout block wherever it is nested.
	 *
	 * @param string $document Document.
	 * @return array[]
	 */
	public function parse( $document ) {
		$this->output = self::without_checkout( (array) parent::parse( $document ) );
		return $this->output;
	}

	/**
	 * The blocks without woocommerce/checkout, recursively.
	 *
	 * @param array $blocks Parsed blocks.
	 * @return array
	 */
	private static function without_checkout( array $blocks ): array {
		$kept = array();
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) || 'woocommerce/checkout' === ( $block['blockName'] ?? '' ) ) {
				continue;
			}
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$block['innerBlocks'] = self::without_checkout( $block['innerBlocks'] );
			}
			$kept[] = $block;
		}
		return $kept;
	}
}

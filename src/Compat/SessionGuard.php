<?php
/**
 * Keeps a request that changed nothing from writing the session back.
 *
 * @package AiolosCheckout
 */

namespace AiolosCheckout\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce saves the whole session row (cart, coupons, notices, chosen shipping…) at the end of
 * any request whose session was marked as changed, and the last request to finish wins. Some code
 * marks it as changed without changing anything: it removes a key and puts the same value back, or
 * writes a value that is replaced again in the same request (payment plugins on every totals
 * calculation, for example). Such a request, if it loaded the session before another request
 * changed it and finishes after, writes the old session back: an item removed from the cart comes
 * back, an item just added disappears, a notice is lost.
 *
 * So, just before WooCommerce saves: when the session's data is exactly what this request loaded,
 * there is nothing to save, and the "changed" mark is taken off. Nothing else changes: a request
 * that did change something saves as before, with every change it made.
 *
 * Only WooCommerce's own session handler (WC_Session_Handler and its subclasses), whose fields are
 * known; the filter aiolos_session_guard turns it off.
 */
final class SessionGuard {

	/**
	 * The session data as loaded, with its customer id.
	 *
	 * @var array{id:string,data:array}|null
	 */
	private static $loaded = null;

	/**
	 * Hooks.
	 */
	public static function init(): void {
		// WooCommerce loads the session in its own init (init, priority 0) and fires this right after.
		add_action( 'woocommerce_init', array( self::class, 'note' ), -1000 );
		// WooCommerce saves at shutdown, priority 20.
		add_action( 'shutdown', array( self::class, 'settle' ), 19 );
	}

	/**
	 * The handler, when it is WooCommerce's own.
	 *
	 * @return \WC_Session_Handler|null
	 */
	private static function session() {
		$session = function_exists( 'WC' ) ? WC()->session : null;
		return $session instanceof \WC_Session_Handler ? $session : null;
	}

	/**
	 * Reads the handler's data and changed mark, or sets the mark.
	 *
	 * @param \WC_Session_Handler $session Handler.
	 * @param bool|null           $dirty   The mark to set, or null to read.
	 * @return array{data:array,dirty:bool}|null
	 */
	private static function state( $session, $dirty = null ) {
		$fn = function ( $dirty ) {
			if ( null !== $dirty ) {
				$this->_dirty = $dirty;
				return null;
			}
			return array(
				'data'  => (array) $this->_data,
				'dirty' => (bool) $this->_dirty,
			);
		};
		return \Closure::bind( $fn, $session, \WC_Session::class )( $dirty );
	}

	/**
	 * Notes the session as loaded.
	 */
	public static function note(): void {
		self::$loaded = null;
		$session      = self::session();
		/**
		 * Filters whether a request that changed nothing in WooCommerce's session skips saving it.
		 *
		 * @since 1.6.3
		 *
		 * @param bool $guard Whether to.
		 */
		if ( ! $session || ! apply_filters( 'aiolos_session_guard', true ) ) {
			return;
		}
		$state = self::state( $session );
		// Already changed while loading (a new session, a guest becoming a customer): leave it be.
		self::$loaded = $state['dirty'] ? null : array(
			'id'   => (string) $session->get_customer_id(),
			'data' => self::sorted( $state['data'] ),
		);
	}

	/**
	 * Just before WooCommerce saves: nothing changed, nothing to save.
	 */
	public static function settle(): void {
		$session = self::session();
		if ( ! $session || null === self::$loaded || (string) $session->get_customer_id() !== self::$loaded['id'] ) {
			return;
		}
		$state = self::state( $session );
		if ( $state['dirty'] && self::sorted( $state['data'] ) === self::$loaded['data'] ) {
			self::state( $session, false );
		}
	}

	/**
	 * The data with its keys in order (removing a key and adding it back moves it to the end).
	 *
	 * @param array $data Data.
	 */
	private static function sorted( array $data ): array {
		ksort( $data );
		return $data;
	}
}

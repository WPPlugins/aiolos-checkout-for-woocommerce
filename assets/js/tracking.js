/**
 * Aiolos Checkout: GA4 ecommerce events into the dataLayer (and gtag()/fbq() when asked and when the
 * site loads them). Data: window.aiolosTracking from Tracking.php; the cart is refreshed with each
 * checkout update (div#aiolos-track-cart, data-cart).
 */
( function ( $, settings ) {
	'use strict';

	if ( ! settings ) {
		return;
	}
	const sent = {};
	const META = {
		begin_checkout: 'InitiateCheckout',
		add_payment_info: 'AddPaymentInfo',
		purchase: 'Purchase',
	};

	function cart() {
		const tag = document.getElementById( 'aiolos-track-cart' );
		if ( tag ) {
			try {
				return JSON.parse( tag.getAttribute( 'data-cart' ) || 'null' );
			} catch ( e ) {}
		}
		return settings.cart || {};
	}

	function send( name, params, once ) {
		if ( once && sent[ name ] ) {
			return;
		}
		sent[ name ] = true;
		const ecommerce = Object.assign( {}, params );
		if ( ! ecommerce.coupon ) {
			delete ecommerce.coupon;
		}
		window.dataLayer = window.dataLayer || [];
		window.dataLayer.push( { ecommerce: null } );
		window.dataLayer.push( { event: name, ecommerce } );

		if ( 'direct' !== settings.mode ) {
			return;
		}
		if ( 'function' === typeof window.gtag ) {
			window.gtag( 'event', name, ecommerce );
		}
		if ( 'function' === typeof window.fbq && META[ name ] ) {
			const meta = {
				currency: ecommerce.currency,
				value: ecommerce.value,
				content_type: 'product',
				content_ids: ( ecommerce.items || [] ).map( ( item ) => item.item_id ),
				num_items: ( ecommerce.items || [] ).reduce( ( sum, item ) => sum + item.quantity, 0 ),
			};
			// Same id as the server side Conversions API can use, so Meta keeps one of the two.
			window.fbq( 'track', META[ name ], meta, ecommerce.transaction_id ? { eventID: 'order-' + ecommerce.transaction_id } : undefined );
		}
	}

	if ( settings.purchase ) {
		send( 'purchase', settings.purchase, true );
		return;
	}

	$( function () {
		send( 'begin_checkout', cart(), true );
	} );

	// WooCommerce's Checkout block: no form events, so the block's own data stores are watched
	// (once the page is ready, when the block has registered them).
	$( function blockEvents() {
		const data = window.wp && window.wp.data;
		if ( ! document.querySelector( 'form.checkout' ) && data && data.select( 'wc/store/checkout' ) ) {
			const blockCart = () => {
				const c = data.select( 'wc/store/cart' ).getCartData() || {};
				const totals = c.totals || {};
				const unit = Math.pow( 10, totals.currency_minor_unit || 0 );
				return {
					currency: totals.currency_code || ( settings.cart || {} ).currency,
					value: Number( totals.total_price || 0 ) / unit,
					coupon: ( c.coupons || [] ).map( ( x ) => x.code ).join( ',' ),
					items: ( c.items || [] ).map( ( item ) => ( {
						item_id: item.sku || String( item.id ),
						item_name: item.name,
						price: Number( ( item.prices || {} ).price || 0 ) / unit,
						quantity: item.quantity,
					} ) ),
				};
			};
			let placed = false;
			data.subscribe( () => {
				const checkout = data.select( 'wc/store/checkout' );
				if ( placed || ! checkout.isProcessing || ! checkout.isProcessing() ) {
					return;
				}
				placed = true;
				const rates = ( ( data.select( 'wc/store/cart' ).getCartData() || {} ).shippingRates || [] ).flatMap( ( p ) => p.shipping_rates || [] );
				const chosen = rates.find( ( r ) => r.selected );
				send( 'add_shipping_info', Object.assign( blockCart(), chosen ? { shipping_tier: chosen.name } : {} ), true );
				const method = data.select( 'wc/store/payment' ) ? data.select( 'wc/store/payment' ).getActivePaymentMethod() : '';
				send( 'add_payment_info', Object.assign( blockCart(), method ? { payment_type: method } : {} ), true );
			} );
		}
	} );

	$( document.body ).on( 'aiolos_step_changed', function ( e, step ) {
		if ( 'payment' !== step ) {
			return;
		}
		const chosen = $( 'input[name^="shipping_method"]:checked' ).closest( 'li, label, .acw-option' ).find( 'label' ).first().text().trim();
		send( 'add_shipping_info', Object.assign( cart(), chosen ? { shipping_tier: chosen } : {} ), true );
	} );

	$( 'form.checkout' ).on( 'checkout_place_order', function () {
		const method = $( 'input[name="payment_method"]:checked' );
		const label = method.length ? $( 'label[for="' + method.attr( 'id' ) + '"]' ).text().trim() : '';
		send( 'add_payment_info', Object.assign( cart(), label ? { payment_type: label } : {} ), true );
		return true;
	} );
}( jQuery, window.aiolosTracking ) );

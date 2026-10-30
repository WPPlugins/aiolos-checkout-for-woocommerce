/**
 * Aiolos side cart.
 *
 * The panel's content is a WooCommerce cart fragment fetched with POST requests (never cached).
 * Listens to WooCommerce's own `added_to_cart` event, so archive "Add to cart" buttons, blocks
 * and other plugins that use it open the cart too.
 */
( function ( $, settings ) {
	'use strict';

	if ( ! settings ) {
		return;
	}

	const $body = $( document.body );
	const root = document.getElementById( 'acw-side-cart' );
	if ( ! root ) {
		return;
	}
	const panel = root.querySelector( '.acw-sc__panel' );
	const i18n = settings.i18n || {};
	let loaded = false;
	let lastFocus = null;
	let busy = 0;
	let toastTimer = null;

	const endpoint = ( name ) => String( settings.ajaxUrl ).replace( '%%endpoint%%', name );
	const content = () => root.querySelector( '.acw-sc-content' );
	const nonce = () => ( content() && content().getAttribute( 'data-nonce' ) ) || '';

	/* ------------------------------------------------------------------ fragments */

	function applyFragments( data ) {
		if ( ! data || ! data.fragments ) {
			return;
		}
		$.each( data.fragments, ( selector, html ) => {
			$( selector ).replaceWith( html );
		} );
		loaded = true;
		fromCache = false;
		const count = parseInt( data.count, 10 );
		updateFab( isNaN( count ) ? null : count );
		saveCache( data );
		$body.trigger( 'wc_fragments_refreshed' ).trigger( 'aiolos_side_cart_updated', [ data ] );
		// Cart and mini cart blocks refresh themselves on this event.
		document.body.dispatchEvent( new window.Event( 'wc-blocks_added_to_cart' ) );
	}

	function updateFab( count ) {
		const fab = document.querySelector( '.acw-sc-fab' );
		if ( ! fab ) {
			return;
		}
		if ( null === count ) {
			const el = content();
			count = el ? parseInt( el.getAttribute( 'data-count' ) || '0', 10 ) : 0;
		}
		fab.hidden = ! count;
		liftFab();
	}

	// Themes pin bars to the bottom of phones (Storefront's handheld bar, sticky "Add to cart",
	// cookie banners): the button sits above them instead of covering them.
	function liftFab() {
		const fab = document.querySelector( '.acw-sc-fab' );
		if ( ! fab || fab.hidden || ! document.elementsFromPoint ) {
			return;
		}
		const rect = fab.getBoundingClientRect();
		const x = rect.left + rect.width / 2;
		let lift = 0;
		[ 4, 24, 48 ].forEach( ( fromBottom ) => {
			document.elementsFromPoint( x, window.innerHeight - fromBottom ).forEach( ( el ) => {
				if ( el === fab || fab.contains( el ) || root.contains( el ) || el === document.body || el === document.documentElement ) {
					return;
				}
				for ( let node = el; node && node !== document.body; node = node.parentElement ) {
					const position = window.getComputedStyle( node ).position;
					if ( 'fixed' === position || 'sticky' === position ) {
						const box = node.getBoundingClientRect();
						if ( box.bottom >= window.innerHeight - 2 && box.height < window.innerHeight / 3 ) {
							lift = Math.max( lift, window.innerHeight - box.top );
						}
						break;
					}
				}
			} );
		} );
		document.documentElement.style.setProperty( '--acw-fab-lift', lift + 'px' );
	}
	window.addEventListener( 'resize', () => window.requestAnimationFrame( liftFab ) );
	window.addEventListener( 'load', liftFab );
	window.setTimeout( liftFab, 1500 ); // Bars that themes show after a delay.

	/* ------------------------------------------------------------------ requests */

	// One request at a time: a quantity change, a removal and a refresh never cross each other
	// (each one is sent with the nonce and cart the previous one left).
	let chain = Promise.resolve();

	function request( action, data, retried ) {
		const result = $.Deferred();
		busy++;
		root.classList.add( 'is-busy' );
		chain = chain.then( () => new Promise( ( done ) => {
			$.ajax( {
				type: 'POST',
				url: endpoint( action ),
				data: Object.assign( { security: nonce() }, data || {} ),
				dataType: 'json',
			} )
				.done( ( response ) => {
					applyFragments( response );
					result.resolve( response );
				} )
				.fail( ( xhr ) => {
					// A page from a cache, or left open for hours, carries an old nonce: the content
					// is fetched again (with this visitor's nonce) and the change sent once more.
					if ( xhr && 403 === xhr.status && ! retried && 'aiolos_sc_get' !== action ) {
						refresh().always( () => request( action, data, true ).then( result.resolve, result.reject ) );
						return;
					}
					const message = xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message;
					toast( message || i18n.error, 'error' );
					result.reject( xhr );
				} )
				.always( () => {
					busy = Math.max( 0, busy - 1 );
					if ( ! busy ) {
						root.classList.remove( 'is-busy' );
					}
					done();
				} );
		} ) );
		return result.promise();
	}

	function refresh() {
		return request( 'aiolos_sc_get' );
	}

	/* ------------------------------------------------------------------ cache */

	// The last content, kept for this tab and reused while the cart, language and currency are
	// the same, so pages do not each ask the server for it.
	const CACHE = 'aiolos_side_cart';
	const cookie = ( name ) => {
		const match = document.cookie.match( new RegExp( '(?:^|;\\s*)' + name + '=([^;]*)' ) );
		return match ? decodeURIComponent( match[ 1 ] ) : '';
	};
	const cacheKey = () => [
		cookie( 'woocommerce_cart_hash' ),
		document.documentElement.lang,
		// Currency switchers' cookies (CURCY, WOOCS, Aelia, WCML, Price Based on Country).
		cookie( 'wmc_current_currency' ), cookie( 'woocs_current_currency' ), cookie( 'aelia_cs_selected_currency' ),
		cookie( 'wcml_client_currency' ), cookie( 'wp_wcpbc_country' ),
	].join( '|' );
	let fromCache = false;

	function saveCache( data ) {
		try {
			const fragments = {};
			[ 'div.acw-sc-content', 'span.acw-sc-count' ].forEach( ( key ) => {
				if ( data.fragments && data.fragments[ key ] ) {
					fragments[ key ] = data.fragments[ key ];
				}
			} );
			window.sessionStorage.setItem( CACHE, JSON.stringify( { key: cacheKey(), time: Date.now(), count: data.count, fragments } ) );
		} catch ( err ) {}
	}

	function loadCache() {
		try {
			const stored = JSON.parse( window.sessionStorage.getItem( CACHE ) || 'null' );
			if ( stored && stored.key === cacheKey() && Date.now() - stored.time < 10 * 60 * 1000 ) {
				$.each( stored.fragments || {}, ( selector, html ) => $( selector ).replaceWith( html ) );
				updateFab( parseInt( stored.count, 10 ) || 0 );
				loaded = true;
				fromCache = true;
				return true;
			}
		} catch ( err ) {}
		return false;
	}

	function clearCache() {
		try {
			window.sessionStorage.removeItem( CACHE );
		} catch ( err ) {}
	}

	/* ------------------------------------------------------------------ open / close */

	function focusables() {
		return Array.prototype.filter.call(
			panel.querySelectorAll( 'a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])' ),
			( el ) => el.offsetWidth || el.offsetHeight
		);
	}

	function open() {
		if ( root.classList.contains( 'is-open' ) ) {
			return;
		}
		lastFocus = document.activeElement;
		root.hidden = false;
		const scrollbar = window.innerWidth - document.documentElement.clientWidth;
		document.documentElement.style.setProperty( '--acw-scrollbar', scrollbar + 'px' );
		document.documentElement.classList.add( 'acw-sc-locked' );
		window.requestAnimationFrame( () => {
			root.classList.add( 'is-open' );
			panel.focus( { preventScroll: true } );
		} );
		if ( ! loaded || fromCache ) {
			refresh();
		}
		// The phone's Back button closes the cart instead of leaving the page.
		try {
			window.history.pushState( Object.assign( {}, window.history.state, { aiolosSideCart: true } ), '' );
		} catch ( err ) {}
		$body.trigger( 'aiolos_side_cart_opened' );
	}

	function close( fromHistory ) {
		if ( ! root.classList.contains( 'is-open' ) ) {
			return;
		}
		if ( true !== fromHistory && window.history.state && window.history.state.aiolosSideCart ) {
			window.history.back(); // Comes back here through popstate.
			return;
		}
		root.classList.remove( 'is-open' );
		document.documentElement.classList.remove( 'acw-sc-locked' );
		window.setTimeout( () => {
			if ( ! root.classList.contains( 'is-open' ) ) {
				root.hidden = true;
			}
		}, 320 );
		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus( { preventScroll: true } );
		}
		$body.trigger( 'aiolos_side_cart_closed' );
	}

	function toast( message, tone, action ) {
		const el = root.querySelector( '.acw-sc__toast' );
		if ( ! el || ! message ) {
			return;
		}
		window.clearTimeout( toastTimer );
		el.className = 'acw-sc__toast is-visible' + ( tone ? ' is-' + tone : '' );
		el.textContent = message;
		if ( action ) {
			const button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'acw-sc__toast-action';
			button.textContent = action.label;
			button.addEventListener( 'click', () => {
				el.classList.remove( 'is-visible' );
				action.run();
			} );
			el.appendChild( document.createTextNode( ' ' ) );
			el.appendChild( button );
		}
		toastTimer = window.setTimeout( () => el.classList.remove( 'is-visible' ), action ? 6000 : 4000 );
	}

	/* ------------------------------------------------------------------ cart changes */

	const pending = {};

	function setQuantity( key, quantity ) {
		window.clearTimeout( pending[ key ] );
		pending[ key ] = window.setTimeout( () => {
			delete pending[ key ];
			request( 'aiolos_sc_update', { key, quantity } ).done( ( data ) => {
				( data.errors || [] ).forEach( ( message ) => toast( message, 'error' ) );
				if ( data.removed ) {
					const removed = data.removed;
					toast( String( i18n.removed ).replace( '%s', removed.name ), null, {
						label: i18n.undo,
						run: () => request( 'aiolos_sc_restore', { key: removed.key } ),
					} );
				}
			} );
		}, 350 );
	}

	$( root ).on( 'click', '[data-acw-qty]', function () {
		const item = this.closest( '.acw-sc-item' );
		const input = item.querySelector( '.acw-qty__input' );
		const max = parseInt( input.getAttribute( 'max' ) || '0', 10 );
		let value = ( parseInt( input.value, 10 ) || 0 ) + parseInt( this.getAttribute( 'data-acw-qty' ), 10 );
		value = Math.max( 0, max ? Math.min( max, value ) : value );
		input.value = value;
		if ( 0 === value ) {
			item.classList.add( 'is-removing' );
		}
		setQuantity( item.getAttribute( 'data-key' ), value );
	} );

	$( root ).on( 'change', '.acw-qty__input', function () {
		const item = this.closest( '.acw-sc-item' );
		const value = Math.max( 0, parseInt( this.value, 10 ) || 0 );
		setQuantity( item.getAttribute( 'data-key' ), value );
	} );

	$( root ).on( 'click', '[data-acw-remove]', function () {
		const item = this.closest( '.acw-sc-item' );
		item.classList.add( 'is-removing' );
		setQuantity( item.getAttribute( 'data-key' ), 0 );
	} );

	function applyCoupon() {
		const input = root.querySelector( '.acw-sc__coupon-input' );
		const code = input ? String( input.value || '' ).trim() : '';
		if ( ! code ) {
			toast( i18n.coupon, 'error' );
			if ( input ) {
				input.focus();
			}
			return;
		}
		request( 'aiolos_sc_coupon', { code } ).done( ( data ) => {
			( data.errors || [] ).forEach( ( message ) => toast( message, 'error' ) );
			if ( data.success ) {
				toast( data.success, 'success' );
				$body.trigger( 'applied_coupon', [ code ] );
			} else {
				// The panel was redrawn: keep the box open with what was typed.
				const details = root.querySelector( '[data-acw-sc-coupon]' );
				const again = root.querySelector( '.acw-sc__coupon-input' );
				if ( details && again ) {
					details.open = true;
					again.value = code;
					again.focus();
				}
			}
		} );
	}

	$( root ).on( 'click', '[data-acw-sc-apply-coupon]', applyCoupon );
	$( root ).on( 'keydown', '.acw-sc__coupon-input', ( e ) => {
		if ( 'Enter' === e.key ) {
			e.preventDefault();
			applyCoupon();
		}
	} );
	$( root ).on( 'click', '[data-acw-uncoupon]', function () {
		const code = this.getAttribute( 'data-acw-uncoupon' );
		request( 'aiolos_sc_uncoupon', { code } ).done( () => $body.trigger( 'removed_coupon', [ code ] ) );
	} );

	$( root ).on( 'click', '[data-acw-sc-close]', function ( e ) {
		if ( 'A' === this.tagName && this.getAttribute( 'href' ) ) {
			// "Continue shopping" on the shop page itself: just close.
			if ( this.href.split( '#' )[ 0 ] !== window.location.href.split( '#' )[ 0 ] ) {
				return;
			}
		}
		e.preventDefault();
		close();
	} );

	root.addEventListener( 'keydown', ( e ) => {
		if ( 'Escape' === e.key ) {
			close();
			return;
		}
		if ( 'Tab' !== e.key ) {
			return;
		}
		const items = focusables();
		if ( ! items.length ) {
			return;
		}
		const first = items[ 0 ];
		const last = items[ items.length - 1 ];
		if ( e.shiftKey && ( document.activeElement === first || document.activeElement === panel ) ) {
			e.preventDefault();
			last.focus();
		} else if ( ! e.shiftKey && document.activeElement === last ) {
			e.preventDefault();
			first.focus();
		}
	} );

	$( document ).on( 'click', '[data-acw-sc-open]', ( e ) => {
		e.preventDefault();
		open();
	} );

	// The theme's cart links open the side cart instead of the cart page.
	let triggers = String( settings.triggers || '' );
	try {
		document.querySelector( triggers || 'acw-none' );
	} catch ( err ) {
		triggers = ''; // An invalid selector in the settings must not stop the side cart.
	}
	if ( triggers ) {
		$( document ).on( 'click', triggers, function ( e ) {
			if ( e.ctrlKey || e.metaKey || e.shiftKey || 1 < e.which ) {
				return;
			}
			e.preventDefault();
			open();
		} );
	}

	// WooCommerce's AJAX add to cart (archives, blocks, other plugins).
	$body.on( 'added_to_cart', ( e, fragments, hash ) => {
		if ( fragments && fragments[ 'div.acw-sc-content' ] ) {
			applyFragments( { fragments, cart_hash: hash } );
		} else {
			refresh();
		}
		if ( settings.openOnAdd ) {
			open();
		}
	} );
	$body.on( 'removed_from_cart wc_cart_emptied', () => refresh() );
	$body.on( 'aiolos_side_cart_open', open );
	$body.on( 'aiolos_side_cart_close', close );

	/* ------------------------------------------------------------------ product page */

	function canAjaxAdd( form ) {
		if ( ! settings.ajaxSingle || ! window.FormData || form.closest( '.product-type-external' ) ) {
			return false;
		}
		const action = form.getAttribute( 'action' ) || window.location.href;
		try {
			if ( new URL( action, window.location.href ).host !== window.location.host ) {
				return false;
			}
		} catch ( err ) {
			return false;
		}
		/**
		 * Lets themes and plugins keep the normal submit for some forms:
		 * $( document.body ).on( 'aiolos_can_ajax_add', ( e, form, state ) => { state.allowed = false; } );
		 */
		const state = { allowed: true };
		$body.trigger( 'aiolos_can_ajax_add', [ form, state ] );
		return state.allowed;
	}

	$( document ).on( 'submit', 'form.cart', function ( e ) {
		const form = this;
		// Another script (product add-ons, a required option) stopped the submit: respect it.
		if ( e.isDefaultPrevented() || ! canAjaxAdd( form ) ) {
			return;
		}
		const button = e.originalEvent && e.originalEvent.submitter ? e.originalEvent.submitter : form.querySelector( '[type="submit"]' );
		if ( button && ( button.disabled || button.classList.contains( 'disabled' ) ) ) {
			return;
		}
		e.preventDefault();
		const data = new window.FormData( form );
		if ( button && button.name && ! data.has( button.name ) ) {
			data.append( button.name, button.value );
		}
		if ( ! data.has( 'add-to-cart' ) ) {
			// Variable products send product_id; WooCommerce's handler needs add-to-cart.
			const id = data.get( 'product_id' ) || ( button && button.value );
			if ( ! id ) {
				return form.submit();
			}
			data.append( 'add-to-cart', id );
		}

		const label = button ? button.innerHTML : '';
		if ( button ) {
			button.classList.add( 'loading' );
			button.setAttribute( 'aria-busy', 'true' );
		}
		$body.trigger( 'adding_to_cart', [ $( button ), {} ] );

		$.ajax( {
			type: 'POST',
			url: endpoint( 'aiolos_sc_add' ),
			data,
			processData: false,
			contentType: false,
			dataType: 'json',
		} )
			.done( ( response ) => {
				if ( ! response || response.error ) {
					open();
					( ( response && response.errors ) || [ i18n.error ] ).forEach( ( message ) => toast( message, 'error' ) );
					return;
				}
				$body.trigger( 'added_to_cart', [ response.fragments, response.cart_hash, $( button ) ] );
			} )
			.fail( ( xhr ) => {
				// No answer at all: the page's own form adds it. Any other answer (a notice before
				// the JSON, an error after adding) may come after the product was added, so the cart
				// is shown as it is instead of adding it a second time.
				if ( ! xhr || 0 === xhr.status || 404 === xhr.status ) {
					form.submit();
					return;
				}
				refresh().always( open );
			} )
			.always( () => {
				if ( button ) {
					button.classList.remove( 'loading' );
					button.classList.add( 'added' );
					button.removeAttribute( 'aria-busy' );
					button.innerHTML = label;
				}
			} );
	} );

	/* ------------------------------------------------------------------ start */

	window.addEventListener( 'popstate', ( e ) => {
		// Only a step back from the entry the cart added closes it.
		if ( root.classList.contains( 'is-open' ) && ! ( e.state && e.state.aiolosSideCart ) ) {
			close( true );
		}
	} );

	// Pages served from a cache carry an empty cart: the real one comes from this tab's copy when
	// the cart has not changed since, otherwise from the server; with no cart, nothing is asked.
	function sync() {
		if ( /(^|;\s*)woocommerce_items_in_cart=1/.test( document.cookie ) ) {
			if ( ! loadCache() ) {
				refresh();
			}
		} else {
			clearCache();
			updateFab( 0 );
		}
	}
	sync();

	// Back/forward cache: the page comes back as it was, the cart may not have.
	window.addEventListener( 'pageshow', ( e ) => {
		if ( e.persisted ) {
			loaded = false;
			sync();
		}
	} );

	// A discount link (?coupon=CODE): on a page served from a cache the server never saw it, so it
	// is asked for here; a code the page already applied comes back as "known" and is not repeated.
	( function couponLink() {
		let url;
		try {
			url = new URL( window.location.href );
		} catch ( err ) {
			return;
		}
		const code = settings.couponParam ? url.searchParams.get( settings.couponParam ) : '';
		if ( ! code ) {
			return;
		}
		url.searchParams.delete( settings.couponParam );
		window.history.replaceState( window.history.state, '', url.toString() );
		$.post( endpoint( 'aiolos_coupon_link' ), { code }, null, 'json' ).done( ( response ) => {
			const data = ( response && response.data ) || {};
			if ( 'applied' === data.status ) {
				loaded = false;
				refresh();
			}
			if ( data.message && 'known' !== data.status ) {
				// The side cart may be closed: a notice of its own at the bottom of the page.
				const note = document.createElement( 'div' );
				note.className = 'acw-sc-notice' + ( 'invalid' === data.status ? ' is-error' : '' );
				note.setAttribute( 'role', 'status' );
				note.textContent = data.message;
				document.body.appendChild( note );
				window.setTimeout( () => note.classList.add( 'is-visible' ), 30 );
				window.setTimeout( () => note.remove(), 7000 );
			}
		} );
	}() );

	// After a non-AJAX add to cart (redirect back to the product), open the cart once.
	if ( settings.openOnAdd && settings.justAdded ) {
		open();
	}
}( jQuery, window.aiolosSideCart ) );

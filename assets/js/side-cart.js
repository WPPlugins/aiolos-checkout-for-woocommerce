/**
 * Aiolos side cart.
 *
 * The panel's content is a WooCommerce cart fragment fetched with POST requests (never cached).
 * Listens to WooCommerce's own `added_to_cart` event and the block themes' native
 * `wc-blocks_added_to_cart`, so archive "Add to cart" buttons, blocks and other plugins that use
 * them open the cart too.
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
	const reducedMotion = window.matchMedia ? window.matchMedia( '(prefers-reduced-motion: reduce)' ) : { matches: false };
	let loaded = false;
	let lastFocus = null;
	let busy = 0;
	let toastTimer = null;
	// Set while this script dispatches the blocks' event itself (it must not answer its own call).
	let selfDispatch = false;
	// When the last addition was handled: one add can arrive as both the jQuery and the native event.
	let lastAdd = 0;
	// The items (key => quantity and name) the panel showed last, to tell what an addition added.
	let known = null;
	// When the panel's content last came from the server: older content is fetched again on open
	// (the cart may have changed in another tab, through the Store API or a block).
	let fetchedAt = 0;
	// Set while this script applies fragments itself.
	let applying = false;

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
		fetchedAt = Date.now();
		const count = parseInt( data.count, 10 );
		updateCount( isNaN( count ) ? null : count );
		known = snapshot();
		saveCache( data );
		applying = true;
		try {
			$body.trigger( 'wc_fragments_refreshed' ).trigger( 'aiolos_side_cart_updated', [ data ] );
		} finally {
			applying = false;
		}
		// Cart and mini cart blocks refresh themselves on this event.
		selfDispatch = true;
		try {
			document.body.dispatchEvent( new window.Event( 'wc-blocks_added_to_cart' ) );
		} catch ( err ) {
		} finally {
			selfDispatch = false;
		}
		markTriggers();
	}

	// The count on the floating button and the cart icons, and their spoken label.
	function updateCount( count ) {
		const el = content();
		if ( null === count ) {
			count = el ? parseInt( el.getAttribute( 'data-count' ) || '0', 10 ) || 0 : 0;
		}
		let label = el && el.getAttribute( 'data-label' );
		if ( ! label || String( count ) !== el.getAttribute( 'data-count' ) ) {
			label = count ? i18n.openCart : i18n.openCart0;
		}
		document.querySelectorAll( '.acw-sc-count' ).forEach( ( badge ) => {
			badge.textContent = String( count );
			badge.setAttribute( 'data-count', String( count ) );
		} );
		document.querySelectorAll( '.acw-sc-fab, .acw-cart-link' ).forEach( ( button ) => {
			if ( label ) {
				button.setAttribute( 'aria-label', label );
			}
		} );
		const fab = document.querySelector( '.acw-sc-fab' );
		if ( fab ) {
			fab.hidden = ! count && ! settings.buttonEmpty;
		}
		liftFab();
	}

	// Themes pin bars to the bottom of phones (Storefront's handheld bar, sticky "Add to cart",
	// cookie banners): the button sits above them instead of covering them.
	function liftFab() {
		const fab = document.querySelector( '.acw-sc-fab' );
		if ( ! fab || fab.hidden || ! fab.offsetWidth || ! document.elementsFromPoint ) {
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
			[ 'div.acw-sc-content', 'span.acw-sc-count', 'span.acw-cart-link__total' ].forEach( ( key ) => {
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
				updateCount( parseInt( stored.count, 10 ) || 0 );
				known = snapshot();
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

	// Everything that opens the side cart says whether it is open.
	function setExpanded( expanded ) {
		document.querySelectorAll( '[aria-controls="acw-side-cart"]' ).forEach( ( el ) => {
			el.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' );
		} );
	}

	function open() {
		if ( root.classList.contains( 'is-open' ) ) {
			return;
		}
		lastFocus = document.activeElement;
		root.hidden = false;
		panel.style.transform = '';
		const scrollbar = window.innerWidth - document.documentElement.clientWidth;
		document.documentElement.style.setProperty( '--acw-scrollbar', scrollbar + 'px' );
		document.documentElement.classList.toggle( 'acw-sc-gutter', scrollbar > 0 );
		document.documentElement.classList.add( 'acw-sc-locked' );
		window.requestAnimationFrame( () => {
			root.classList.add( 'is-open' );
			panel.focus( { preventScroll: true } );
		} );
		if ( ! loaded || fromCache || Date.now() - fetchedAt > 3000 ) {
			refresh();
		}
		// The phone's Back button closes the cart instead of leaving the page.
		try {
			window.history.pushState( Object.assign( {}, window.history.state, { aiolosSideCart: true } ), '' );
		} catch ( err ) {}
		setExpanded( true );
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
		document.documentElement.classList.remove( 'acw-sc-locked', 'acw-sc-gutter' );
		window.setTimeout( () => {
			if ( ! root.classList.contains( 'is-open' ) ) {
				root.hidden = true;
				panel.style.transform = '';
			}
		}, 320 );
		if ( lastFocus && lastFocus.focus ) {
			lastFocus.focus( { preventScroll: true } );
		}
		setExpanded( false );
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

	/* ------------------------------------------------------------------ additions */

	// Items shown now: key => { qty, name }.
	function snapshot() {
		const items = {};
		root.querySelectorAll( '.acw-sc-item[data-key]' ).forEach( ( item ) => {
			const name = item.querySelector( '.acw-sc-item__name' );
			items[ item.getAttribute( 'data-key' ) ] = {
				qty: parseFloat( item.getAttribute( 'data-qty' ) || '0' ) || 0,
				name: name ? name.textContent.replace( /\s+/g, ' ' ).trim() : '',
			};
		} );
		return items;
	}

	// The name of what was just added: the one item that is new or grew, else the button's product.
	function addedName( before, button ) {
		const now = snapshot();
		const grown = Object.keys( now ).filter( ( key ) => ! before[ key ] || now[ key ].qty > before[ key ].qty );
		if ( 1 === grown.length && now[ grown[ 0 ] ].name ) {
			return now[ grown[ 0 ] ].name;
		}
		const el = button && button.jquery ? button[ 0 ] : button;
		if ( el && el.getAttribute ) {
			const name = el.getAttribute( 'data-product_name' );
			if ( name ) {
				return name;
			}
			const product = el.closest && el.closest( '.product' );
			const title = product && product.querySelector( '.product_title' );
			if ( title ) {
				return title.textContent.trim();
			}
		}
		return '';
	}

	// Screen readers hear what was added, also while the side cart stays closed.
	function announce( name ) {
		const live = document.querySelector( '.acw-sc-live' );
		if ( ! live ) {
			return;
		}
		live.textContent = '';
		window.setTimeout( () => {
			live.textContent = name ? String( i18n.added ).replace( '%s', name ) : i18n.addedSome;
		}, 60 );
	}

	// The floating button (and cart icons) move to say "added" when the cart does not open.
	function attention() {
		const kind = settings.shake ? 'is-shake' : 'is-bump';
		document.querySelectorAll( '.acw-sc-fab:not([hidden]), .acw-cart-link' ).forEach( ( el ) => {
			el.classList.remove( 'is-shake', 'is-bump' );
			void el.offsetWidth; // Restarts the animation.
			el.classList.add( kind );
			window.setTimeout( () => el.classList.remove( kind ), reducedMotion.matches ? 1600 : 900 );
		} );
	}

	function handleAdded( fragments, hash, button ) {
		// The same addition reported a second time (jQuery and native events).
		if ( Date.now() - lastAdd < 1000 ) {
			if ( fragments && fragments[ 'div.acw-sc-content' ] ) {
				applyFragments( { fragments, cart_hash: hash } );
			}
			return;
		}
		lastAdd = Date.now();
		const before = known || {};
		const done = () => announce( addedName( before, button ) );
		if ( fragments && fragments[ 'div.acw-sc-content' ] ) {
			applyFragments( { fragments, cart_hash: hash } );
			done();
		} else {
			refresh().done( done );
		}
		if ( settings.openOnAdd ) {
			open();
		} else {
			attention();
		}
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

	// The item's quantity rules (from woocommerce_quantity_input_args): steps of `step`, at least
	// `data-min`, at most `max`; `min` is 0 when the item may be removed.
	function rules( input ) {
		const num = ( value, fallback ) => {
			const parsed = parseFloat( value );
			return isNaN( parsed ) ? fallback : parsed;
		};
		const step = num( input.getAttribute( 'step' ), 1 ) || 1;
		return { step, floor: num( input.getAttribute( 'min' ), 0 ), min: num( input.getAttribute( 'data-min' ), 0 ), max: num( input.getAttribute( 'max' ), 0 ) };
	}

	function snap( input, value ) {
		const r = rules( input );
		if ( value <= 0 || value < r.floor ) {
			return r.floor;
		}
		const base = r.min > 0 ? r.min : 0;
		value = base + Math.round( ( value - base ) / r.step ) * r.step;
		if ( r.min > 0 && value < r.min ) {
			value = r.min; // A typed quantity under the minimum (the − button removes instead).
		}
		if ( r.max > 0 && value > r.max ) {
			value = base + Math.floor( ( r.max - base ) / r.step + 1e-9 ) * r.step;
		}
		return Math.max( r.floor, Math.round( value * 1000 ) / 1000 );
	}

	$( root ).on( 'click', '[data-acw-qty]', function () {
		const item = this.closest( '.acw-sc-item' );
		const input = item.querySelector( '.acw-qty__input' );
		const r = rules( input );
		const current = parseFloat( input.value ) || 0;
		const direction = parseInt( this.getAttribute( 'data-acw-qty' ), 10 );
		let value = current + direction * r.step;
		// One step down from the minimum removes the item (when it may be removed).
		if ( direction < 0 && r.min > 0 && value < r.min ) {
			value = 0;
		}
		value = snap( input, value );
		if ( value === current ) {
			return;
		}
		input.value = value;
		if ( 0 === value ) {
			item.classList.add( 'is-removing' );
		}
		setQuantity( item.getAttribute( 'data-key' ), value );
	} );

	$( root ).on( 'change', '.acw-qty__input', function () {
		const item = this.closest( '.acw-sc-item' );
		const value = snap( this, Math.max( 0, parseFloat( this.value ) || 0 ) );
		this.value = value;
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

	/* ------------------------------------------------------------------ triggers */

	// The theme's cart links, cart icons ([aiolos_cart], .acw-open-cart) and the Mini-Cart block
	// open the side cart instead of the cart page or another drawer. Each selector is checked on
	// its own: one a browser cannot read does not stop the others.
	const triggers = ( Array.isArray( settings.triggers ) ? settings.triggers : String( settings.triggers || '' ).split( ',' ) )
		.map( ( selector ) => String( selector ).trim() )
		.filter( ( selector ) => {
			if ( ! selector ) {
				return false;
			}
			try {
				document.querySelector( selector );
				return true;
			} catch ( err ) {
				return false;
			}
		} )
		.join( ', ' );
	// Always the side cart, wherever these link to.
	const ALWAYS = '.acw-open-cart, .acw-open-cart > a, [data-acw-sc-open]';

	const pathOf = ( url ) => {
		try {
			const parsed = new URL( url, window.location.href );
			return parsed.host + parsed.pathname.replace( /\/+$/, '' );
		} catch ( err ) {
			return '';
		}
	};
	const cartPath = settings.cartUrl ? pathOf( settings.cartUrl ) : '';

	// A link that leads somewhere else than the cart page (a "Checkout" button with the same
	// class) stays a link.
	function leadsElsewhere( el ) {
		if ( el.matches( ALWAYS ) ) {
			return false;
		}
		const link = el.closest( 'a[href]' );
		const href = link ? String( link.getAttribute( 'href' ) || '' ).trim() : '';
		if ( ! href || /^(#|javascript:)/i.test( href ) ) {
			return false;
		}
		return ! cartPath || pathOf( link.href ) !== cartPath;
	}

	function findTrigger( target ) {
		if ( ! triggers || ! target || ! target.closest || root.contains( target ) ) {
			return null;
		}
		const el = target.closest( triggers );
		return el && ! leadsElsewhere( el ) ? el : null;
	}

	// Capture phase, before the theme's or the block's own handlers: they would open a second drawer.
	window.addEventListener( 'click', ( e ) => {
		if ( 0 !== e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey ) {
			return;
		}
		const el = findTrigger( e.target instanceof window.Element ? e.target : e.target && e.target.parentElement );
		if ( ! el ) {
			return;
		}
		e.preventDefault();
		e.stopImmediatePropagation();
		open();
	}, true );

	// Triggers tell assistive technology what they open.
	function markTriggers() {
		if ( ! triggers ) {
			return;
		}
		let found;
		try {
			found = document.querySelectorAll( triggers );
		} catch ( err ) {
			return;
		}
		const expanded = root.classList.contains( 'is-open' ) ? 'true' : 'false';
		found.forEach( ( el ) => {
			if ( root.contains( el ) || leadsElsewhere( el ) || el.hasAttribute( 'aria-controls' ) ) {
				return;
			}
			el.setAttribute( 'aria-controls', 'acw-side-cart' );
			el.setAttribute( 'aria-haspopup', 'dialog' );
			el.setAttribute( 'aria-expanded', expanded );
		} );
	}
	$body.on( 'wc_fragments_loaded wc_fragments_refreshed', markTriggers );
	window.addEventListener( 'load', markTriggers );

	/* ------------------------------------------------------------------ events */

	// WooCommerce's AJAX add to cart (archives, other plugins, this script's product form).
	$body.on( 'added_to_cart', ( e, fragments, hash, button ) => handleAdded( fragments, hash, button ) );

	// Block themes: the Product Button and Add to Cart blocks only send the native event.
	document.body.addEventListener( 'wc-blocks_added_to_cart', () => {
		if ( ! selfDispatch ) {
			handleAdded( null, null, null );
		}
	} );
	document.body.addEventListener( 'wc-blocks_removed_from_cart', () => {
		if ( ! selfDispatch ) {
			refresh();
		}
	} );

	$body.on( 'removed_from_cart wc_cart_emptied', () => refresh() );

	// Another script redrew the panel from its own answer (Pro's order bumps): keep the count, the
	// tab's copy and the known items in step with it.
	$body.on( 'aiolos_side_cart_updated', ( e, data ) => {
		if ( applying || ! data || ! data.fragments || ! data.fragments[ 'div.acw-sc-content' ] ) {
			return;
		}
		fetchedAt = Date.now();
		const count = parseInt( data.count, 10 );
		updateCount( isNaN( count ) ? null : count );
		known = snapshot();
		saveCache( data );
	} );

	// Back to a tab left open: the cart may have changed elsewhere.
	document.addEventListener( 'visibilitychange', () => {
		if ( 'visible' === document.visibilityState && root.classList.contains( 'is-open' ) && Date.now() - fetchedAt > 3000 ) {
			refresh();
		}
	} );
	$body.on( 'aiolos_side_cart_open', open );
	$body.on( 'aiolos_side_cart_close', close );

	/* ------------------------------------------------------------------ swipe to close */

	// Phones (the panel is a bottom sheet there): pull it down to close, from the header or from
	// the list once it is scrolled to the top. Sideways swipes (cross-sells) are left alone.
	const sheet = window.matchMedia ? window.matchMedia( '(max-width: 560px)' ) : { matches: false };
	let drag = null;

	panel.addEventListener( 'touchstart', ( e ) => {
		drag = null;
		if ( ! sheet.matches || 1 !== e.touches.length || ! root.classList.contains( 'is-open' ) ) {
			return;
		}
		const target = e.target instanceof window.Element ? e.target : null;
		if ( ! target || target.closest( 'input, textarea, select, .acw-qty, .acw-sc__toast' ) ) {
			return;
		}
		const scroller = target.closest( '.acw-sc__scroll' );
		if ( scroller && scroller.scrollTop > 0 ) {
			return;
		}
		drag = { x: e.touches[ 0 ].clientX, y: e.touches[ 0 ].clientY, dy: 0, time: Date.now(), active: false };
	}, { passive: true } );

	panel.addEventListener( 'touchmove', ( e ) => {
		if ( ! drag ) {
			return;
		}
		const dx = e.touches[ 0 ].clientX - drag.x;
		const dy = e.touches[ 0 ].clientY - drag.y;
		if ( ! drag.active ) {
			if ( Math.abs( dx ) < 8 && Math.abs( dy ) < 8 ) {
				return;
			}
			if ( dy <= 0 || Math.abs( dx ) > Math.abs( dy ) ) {
				drag = null; // Scrolling up or sideways.
				return;
			}
			drag.active = true;
			drag.time = Date.now();
			panel.classList.add( 'is-dragging' );
		}
		drag.dy = Math.max( 0, dy );
		panel.style.transform = 'translateY(' + drag.dy + 'px)';
		if ( e.cancelable ) {
			e.preventDefault();
		}
	}, { passive: false } );

	function endDrag() {
		const done = drag;
		drag = null;
		if ( ! done || ! done.active ) {
			return;
		}
		panel.classList.remove( 'is-dragging' );
		const speed = done.dy / Math.max( 1, Date.now() - done.time );
		if ( done.dy > Math.min( 140, panel.offsetHeight * 0.25 ) || ( speed > 0.6 && done.dy > 30 ) ) {
			panel.style.transform = 'translateY(100%)';
			close();
		} else {
			panel.style.transform = '';
		}
	}
	panel.addEventListener( 'touchend', endDrag );
	panel.addEventListener( 'touchcancel', endDrag );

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

	// The page's own submit sends the form to its action address, whose query some plugins read on
	// adding (WooCommerce Subscriptions' switch-subscription, item and nonce): the request carries it too.
	function withFormQuery( url, form ) {
		try {
			const target = new URL( url, window.location.href );
			new URL( form.getAttribute( 'action' ) || window.location.href, window.location.href ).searchParams.forEach( ( value, key ) => {
				if ( 'wc-ajax' !== key && ! target.searchParams.has( key ) ) {
					target.searchParams.append( key, value );
				}
			} );
			return target.toString();
		} catch ( err ) {
			return url;
		}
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
			url: withFormQuery( endpoint( 'aiolos_sc_add' ), form ),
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
			known = {};
			updateCount( 0 );
		}
	}
	sync();
	markTriggers();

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

	// A link to #acw-cart (menus, banners, e-mails) opens the side cart.
	function openFromHash() {
		if ( '#acw-cart' !== window.location.hash ) {
			return;
		}
		try {
			window.history.replaceState( window.history.state, '', window.location.href.split( '#' )[ 0 ] );
		} catch ( err ) {}
		open();
	}
	window.addEventListener( 'hashchange', openFromHash );

	// After a non-AJAX add to cart (redirect back to the product), open the cart once.
	if ( settings.justAdded ) {
		if ( settings.openOnAdd ) {
			open();
		} else {
			window.setTimeout( attention, 400 );
			announce( '' );
		}
	} else {
		openFromHash();
	}
}( jQuery, window.aiolosSideCart ) );

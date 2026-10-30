/**
 * Aiolos Checkout: steps, per-step validation, billing "same as shipping", recap, coupon.
 *
 * WooCommerce's checkout.js still owns the form: update_order_review, the submit and the payment
 * gateways' events. This file only moves between steps and keeps fields in sync, so gateways see
 * the same form they would on a classic checkout.
 */
( function ( $, settings ) {
	'use strict';

	if ( ! settings ) {
		return;
	}

	const $doc = $( document );
	const $body = $( document.body );
	const $form = $( 'form.acw-form' );
	if ( ! $form.length ) {
		return;
	}

	const steps = settings.steps || [ 'details', 'payment' ];
	const i18n = settings.i18n || {};
	const onePage = 'onepage' === settings.layout;
	const endpoint = ( name ) => String( settings.ajaxUrl ).replace( '%%endpoint%%', name );
	let current = steps[ 0 ];
	let reached = 0; // Index of the furthest step the customer has reached.
	let pendingCouponMessage = null; // Shown on the summary that replaces the current one.

	const stepEl = ( key ) => $form.find( '.acw-step[data-step="' + key + '"]' );
	const isVisible = ( el ) => !! ( el.offsetWidth || el.offsetHeight || el.getClientRects().length );

	/* ------------------------------------------------------------------ validation */

	function fieldValue( $row ) {
		const $input = $row.find( 'input, select, textarea' ).not( '[type="hidden"]' ).first();
		if ( ! $input.length ) {
			return null;
		}
		if ( $input.is( ':checkbox' ) ) {
			return $input.is( ':checked' ) ? '1' : '';
		}
		if ( $input.is( ':radio' ) ) {
			return $row.find( 'input:radio:checked' ).length ? '1' : '';
		}
		return String( $input.val() || '' ).trim();
	}

	function setError( $row, message ) {
		$row.addClass( 'woocommerce-invalid woocommerce-invalid-required-field' ).removeClass( 'woocommerce-validated' );
		let $msg = $row.find( '.acw-field-error' );
		if ( ! $msg.length ) {
			$msg = $( '<span class="acw-field-error" role="alert"></span>' ).appendTo( $row );
		}
		$msg.text( message );
		$row.find( 'input, select, textarea' ).attr( 'aria-invalid', 'true' );
	}

	function clearError( $row ) {
		$row.removeClass( 'woocommerce-invalid woocommerce-invalid-required-field woocommerce-invalid-email' );
		$row.find( '.acw-field-error' ).remove();
		$row.find( '[aria-invalid]' ).removeAttr( 'aria-invalid' );
	}

	/**
	 * Checks the visible required fields of a step. Returns the first invalid row, or null.
	 *
	 * @param {string}  key    Step.
	 * @param {boolean} silent Do not mark fields.
	 */
	function validateStep( key, silent ) {
		let first = null;
		stepEl( key ).find( '.form-row' ).each( function () {
			const $row = $( this );
			if ( ! isVisible( this ) || $row.closest( '[hidden]' ).length ) {
				return;
			}
			const value = fieldValue( $row );
			if ( null === value ) {
				return;
			}
			let message = '';
			if ( $row.hasClass( 'validate-required' ) && '' === value ) {
				message = i18n.required;
			} else if ( $row.hasClass( 'validate-email' ) && '' !== value && ! /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( value ) ) {
				message = i18n.email;
			} else if ( /_(first|last)_name_field$/.test( this.id ) && /[^\s@]+@[^\s@]+\.[^\s@]{2,}/.test( value ) ) {
				// An email typed into a name box (some payment gateways refuse such orders).
				message = i18n.notEmail;
			}
			if ( message ) {
				if ( ! silent ) {
					setError( $row, message );
				}
				first = first || $row;
			} else if ( ! silent ) {
				clearError( $row );
			}
		} );

		if ( 'shipping' === key ) {
			const $methods = stepEl( key ).find( '.acw-shipping-methods' );
			const hasRates = $methods.find( 'input.shipping_method' ).length > 0;
			const chosen = $methods.find( 'input.shipping_method:checked' ).length > 0;
			if ( ! hasRates || ! chosen ) {
				if ( ! silent ) {
					notice( stepEl( key ), i18n.noShipping );
				}
				first = first || $methods;
			}
			// Pickup points and lockers (BOX NOW, ACS, ELTA, DPD…) print their own required
			// inputs under the chosen rate: they must be filled before the payment step.
			$methods.find( 'input.shipping_method:checked' ).closest( '.acw-option' ).find( '.acw-option__extra' )
				.find( 'select, input:not([type="hidden"]):not([type="button"]), textarea' ).filter( '[required], [aria-required="true"], .validate-required *' )
				.each( function () {
					if ( ! isVisible( this ) || '' !== String( $( this ).val() || '' ).trim() ) {
						return;
					}
					if ( ! silent ) {
						notice( stepEl( key ), i18n.pickup );
						$( this ).attr( 'aria-invalid', 'true' );
					}
					first = first || $( this ).closest( '.acw-option__extra' );
				} );
		}

		/**
		 * Lets other plugins check a step: $( document.body ).on( 'aiolos_validate_step',
		 * ( e, step, state ) => { if ( ... ) { state.valid = false; state.message = '...'; } } );
		 */
		const state = { valid: true, message: '' };
		$body.trigger( 'aiolos_validate_step', [ key, state ] );
		if ( ! state.valid ) {
			if ( ! silent && state.message ) {
				notice( stepEl( key ), state.message );
			}
			first = first || stepEl( key );
		}
		return first;
	}

	function notice( $step, message ) {
		$step.find( '.acw-step-notice' ).remove();
		$( '<div class="acw-notice acw-notice--error acw-step-notice" role="alert"></div>' ).text( message ).prependTo( $step );
	}

	/* ------------------------------------------------------------------ steps */

	function goTo( key, options ) {
		if ( onePage ) {
			return; // Every section is on screen.
		}
		const opts = Object.assign( { validate: true, history: true, focus: true }, options || {} );
		const target = steps.indexOf( key );
		if ( -1 === target || key === current ) {
			return;
		}
		const from = steps.indexOf( current );

		// Forward: every step in between must be complete.
		if ( opts.validate && target > from ) {
			for ( let i = from; i < target; i++ ) {
				const invalid = validateStep( steps[ i ], false );
				if ( invalid ) {
					if ( i !== from ) {
						goTo( steps[ i ], { validate: false } );
					}
					focusRow( invalid );
					return;
				}
			}
		}

		syncBilling();
		$form.find( '.acw-step-notice' ).remove();
		stepEl( current ).removeClass( 'is-active' );
		stepEl( key ).addClass( 'is-active' );
		current = key;
		reached = Math.max( reached, target );
		renderNav();
		fillRecap();

		if ( 'shipping' === key ) {
			$body.trigger( 'update_checkout' );
		}
		if ( 'payment' === key ) {
			// Card fields mounted while hidden (Stripe, Mollie, Revolut) measure themselves again.
			window.dispatchEvent( new Event( 'resize' ) );
			$body.trigger( 'aiolos_payment_step_shown' );
		}
		try {
			window.sessionStorage.setItem( 'aiolos_checkout_step', key );
		} catch ( err ) {}
		if ( opts.history && window.history && window.history.pushState ) {
			window.history.pushState( { acwStep: key }, '', '#' + key );
		}
		$body.trigger( 'aiolos_step_changed', [ key ] );

		const top = $( '#acw' ).offset().top - 8;
		if ( window.scrollY > top ) {
			window.scrollTo( { top, behavior: 'smooth' } );
		}
		if ( opts.focus ) {
			const heading = stepEl( key ).find( '.acw-heading' ).get( 0 );
			if ( heading ) {
				heading.setAttribute( 'tabindex', '-1' );
				heading.focus( { preventScroll: true } );
			}
		}
	}

	function focusRow( $row ) {
		const el = $row.find( 'input, select, textarea' ).filter( ':visible' ).get( 0 ) || $row.get( 0 );
		if ( el ) {
			const rect = el.getBoundingClientRect();
			window.scrollTo( { top: window.scrollY + rect.top - 120, behavior: 'smooth' } );
			if ( el.focus ) {
				el.focus( { preventScroll: true } );
			}
		}
	}

	function renderNav() {
		const index = steps.indexOf( current );
		$( '.acw-steps__item' ).each( function () {
			const $item = $( this );
			const i = steps.indexOf( $item.data( 'step' ) );
			const $button = $item.find( 'button' );
			$item.toggleClass( 'is-current', i === index ).toggleClass( 'is-done', i < index );
			$button.prop( 'disabled', i > reached ).attr( 'aria-current', i === index ? 'step' : null );
		} );
		$( 'body' ).attr( 'data-acw-step', current );
	}

	/* ------------------------------------------------------------------ recap */

	function val( id ) {
		const $el = $( '#' + id );
		if ( ! $el.length ) {
			return '';
		}
		if ( $el.is( 'select' ) ) {
			const text = $el.find( 'option:selected' ).text();
			return $el.val() ? String( text ).trim() : '';
		}
		return String( $el.val() || '' ).trim();
	}

	function fillRecap() {
		const prefix = 'shipping' === settings.mode ? 'shipping_' : 'billing_';
		const city = [ val( prefix + 'postcode' ), val( prefix + 'city' ) ].filter( Boolean ).join( ' ' );
		const address = [ val( prefix + 'address_1' ), val( prefix + 'address_2' ), city, val( prefix + 'state' ), val( prefix + 'country' ) ].filter( Boolean ).join( ', ' );
		$( '[data-acw-recap="contact"]' ).text( val( 'billing_email' ) );
		$( '[data-acw-recap="address"]' ).text( address );

		const $chosen = $( '.acw-shipping-methods input.shipping_method:checked' );
		const parts = [];
		$chosen.each( function () {
			const $label = $( 'label[for="' + this.id + '"]' );
			parts.push( [ $label.find( '.acw-option__title' ).text().trim(), $label.find( '.acw-option__price' ).text().trim() ].filter( Boolean ).join( ' · ' ) );
		} );
		$( '[data-acw-recap="method"]' ).text( parts.join( ', ' ) );
	}

	/* ------------------------------------------------------------------ billing = shipping */

	function billingSame() {
		return 'shipping' === settings.mode && '1' === String( $form.find( 'input[name="aiolos_billing_same"]:checked' ).val() || '1' );
	}

	function syncBilling() {
		if ( ! billingSame() ) {
			return;
		}
		( settings.sharedKeys || [] ).forEach( ( key ) => {
			const $from = $( '#shipping_' + key );
			let $to = $( '#billing_' + key );
			if ( ! $from.length || ! $to.length ) {
				return;
			}
			const value = $from.val();
			if ( $to.val() === value ) {
				return;
			}
			$to.val( value );
			if ( 'country' === key ) {
				// country-select.js swaps the state field for this country; fill it afterwards.
				$to.trigger( 'change' );
				$to = $( '#billing_state' );
				$to.val( $( '#shipping_state' ).val() ).trigger( 'change' );
			} else if ( $to.is( 'select' ) ) {
				$to.trigger( 'change' );
			}
		} );
	}

	/* ------------------------------------------------------------------ small UI */

	function setupAddress2() {
		$form.find( '.form-row.acw-address-2' ).each( function () {
			const $row = $( this );
			if ( $row.data( 'acwReady' ) || '' !== String( $row.find( 'input' ).val() || '' ) ) {
				return;
			}
			$row.data( 'acwReady', true ).attr( 'hidden', true );
			const label = $row.find( 'label' ).first().clone().children().remove().end().text().trim();
			$( '<button type="button" class="acw-link acw-reveal acw-address-2-toggle"></button>' )
				.text( '+ ' + label )
				.insertBefore( $row )
				.on( 'click', function () {
					$( this ).remove();
					$row.removeAttr( 'hidden' ).find( 'input' ).trigger( 'focus' );
				} );
		} );
	}

	// What was printed between the markers around "woocommerce_checkout_before_customer_details"
	// (express buttons) goes into the express area. A wrapper someone opened there (and closes after
	// the details) holds the end marker and the details: it stays, and its earlier children move.
	function collectExpress( buttons ) {
		const start = document.querySelector( '[data-acw-before-start]' );
		const end = document.querySelector( '[data-acw-before-end]' );
		if ( ! start || ! end ) {
			return;
		}
		const move = ( from ) => {
			let node = from;
			while ( node && node !== end ) {
				const next = node.nextSibling;
				if ( node.nodeType === 1 && node.contains( end ) ) {
					move( node.firstChild );
					return;
				}
				if ( node.nodeType === 1 || ( node.nodeType === 3 && node.textContent.trim() ) ) {
					buttons.appendChild( node );
				}
				node = next;
			}
		};
		move( start.nextSibling );
	}

	function setupExpress() {
		const box = document.querySelector( '[data-acw-express]' );
		const buttons = document.querySelector( '[data-acw-express-buttons]' );
		if ( ! box || ! buttons ) {
			return;
		}
		collectExpress( buttons );
		const check = () => {
			// Shown once a gateway has actually rendered a button (most mount asynchronously). Measured
			// laid out but invisible: inside a hidden box every button would measure 0.
			const wasHidden = box.hidden;
			box.classList.add( 'is-probing' );
			box.hidden = false;
			const shown = Array.prototype.some.call( buttons.querySelectorAll( '*' ), ( el ) => {
				if ( ! el.offsetHeight ) {
					return false;
				}
				return 'IFRAME' === el.tagName || 'BUTTON' === el.tagName || 'A' === el.tagName || el.getAttribute( 'role' ) === 'button' || ( el.offsetHeight >= 30 && ! el.children.length );
			} );
			box.classList.remove( 'is-probing' );
			box.hidden = ! shown;
			box.classList.toggle( 'is-visible', shown );
			return wasHidden !== box.hidden;
		};
		check();
		if ( 'MutationObserver' in window ) {
			new window.MutationObserver( () => window.requestAnimationFrame( check ) ).observe( buttons, { childList: true, subtree: true, attributes: true, attributeFilter: [ 'style', 'class', 'hidden' ] } );
		}
		window.setTimeout( check, 1500 );
		window.setTimeout( check, 4000 );
	}

	function setupSummaryToggle() {
		const $aside = $( '.acw-aside' );
		$aside.on( 'click', '.acw-summary-toggle', function () {
			const open = ! $aside.hasClass( 'is-open' );
			$aside.toggleClass( 'is-open', open );
			$( this ).attr( 'aria-expanded', open ? 'true' : 'false' ).find( '.acw-summary-toggle__text' ).text( open ? i18n.hideSummary : i18n.showSummary );
		} );
	}

	function applyCoupon( $box ) {
		const $input = $box.find( '.acw-coupon__input' );
		const $message = $box.find( '.acw-coupon__message' );
		const code = String( $input.val() || '' ).trim();
		if ( ! code ) {
			$message.removeClass( 'is-success' ).addClass( 'is-error' ).text( i18n.couponEmpty );
			$input.trigger( 'focus' );
			return;
		}
		const params = window.wc_checkout_params || {};
		$box.addClass( 'is-loading' );
		$.ajax( {
			type: 'POST',
			url: String( params.wc_ajax_url || settings.ajaxUrl ).replace( '%%endpoint%%', 'apply_coupon' ),
			data: { security: params.apply_coupon_nonce, coupon_code: code, billing_email: $( '#billing_email' ).val() },
			dataType: 'html',
		} )
			.done( ( html ) => {
				const $html = $( '<div></div>' ).html( html );
				const error = $html.find( '.woocommerce-error, .is-error' ).length > 0;
				$body.trigger( error ? 'checkout_error' : 'applied_coupon_in_checkout', [ html ] );
				$body.trigger( 'update_checkout', { update_shipping_method: false } );
				// The summary is replaced by the update; the message is shown again on the new one.
				pendingCouponMessage = { error, text: $html.text().trim() };
			} )
			.always( () => $box.removeClass( 'is-loading' ) );
	}
	/* ------------------------------------------------------------------ summary quantities */

	const pendingQty = {};
	let pendingSummaryError = ''; // Shown on the summary that replaces the current one.

	// A cart change sent while WooCommerce refreshes the totals could be overwritten by that
	// refresh's copy of the session: changes wait for the refresh in flight to finish.
	let updating = false;
	$body.on( 'update_checkout', () => {
		updating = true;
	} );
	$body.on( 'updated_checkout checkout_error', () => {
		updating = false;
	} );

	// Other plugins' requests to WooCommerce (a gateway fetching a token, cart fragments) save the
	// session too: one that read the session before a change and saves it after would put the old
	// cart back. They are counted, changes wait for them, and a change they overlapped is sent again.
	let others = 0;
	let overlapped = false;
	const isOther = ( url ) => /[?&]wc-ajax=/.test( String( url || '' ) ) && ! /wc-ajax=(aiolos_co_item|aiolos_fresh_nonce|update_order_review)/.test( String( url ) );
	const started = () => {
		others++;
		overlapped = true;
	};
	const ended = () => {
		others = Math.max( 0, others - 1 );
	};
	$doc.ajaxSend( ( e, xhr, options ) => {
		if ( isOther( options && options.url ) ) {
			started();
			xhr.always( ended );
		}
	} );
	if ( window.fetch ) {
		const fetch = window.fetch;
		window.fetch = function ( input ) {
			const url = 'string' === typeof input ? input : ( input && input.url ) || '';
			if ( ! isOther( url ) ) {
				return fetch.apply( this, arguments );
			}
			started();
			return fetch.apply( this, arguments ).finally( ended );
		};
	}

	function whenIdle( fn, since ) {
		const start = since || Date.now();
		if ( ( ! updating && 0 === others ) || Date.now() - start > 15000 ) {
			updating = false; // A refresh that never answered is not waited for again.
			fn();
			return;
		}
		window.setTimeout( () => whenIdle( fn, start ), 150 );
	}

	// Sends a cart change when the session is quiet, and sends it again (at most twice) when another
	// request overlapped it. request() must be safe to repeat (it sets a state, it does not add to
	// one) and return a jqXHR; the promise gets the last answer.
	function guard( request ) {
		const result = $.Deferred();
		const attempt = ( n ) => whenIdle( () => {
			overlapped = others > 0;
			request()
				.done( ( response ) => {
					if ( ( overlapped || others > 0 ) && n < 2 ) {
						attempt( n + 1 );
						return;
					}
					result.resolve( response );
				} )
				.fail( ( xhr ) => result.reject( xhr ) );
		} );
		attempt( 0 );
		return result.promise();
	}
	// For add-ons that change the cart from the checkout (order bumps).
	settings.whenIdle = whenIdle;
	settings.guard = guard;

	/* ------------------------------------------------------------------ expired sessions */

	// A page left open for hours outlives its nonce (or the session): instead of "refresh the page",
	// a new nonce is fetched and the request sent once more. send() reads settings.nonce each time.
	function withFreshNonce( send ) {
		const result = $.Deferred();
		send()
			.done( result.resolve )
			.fail( ( xhr ) => {
				if ( ! xhr || 403 !== xhr.status ) {
					result.reject( xhr );
					return;
				}
				$.post( endpoint( 'aiolos_fresh_nonce' ), {}, null, 'json' )
					.done( ( response ) => {
						if ( response && response.data && response.data.nonce ) {
							settings.nonce = response.data.nonce;
						}
						send().done( result.resolve ).fail( result.reject );
					} )
					.fail( () => result.reject( xhr ) );
			} );
		return result.promise();
	}

	// WooCommerce's own totals refresh refused for the same reason: the page is loaded again, once
	// (what was typed is kept by WooCommerce's session and the browser).
	function reloadOnce() {
		let last = 0;
		try {
			last = parseInt( window.sessionStorage.getItem( 'aiolos_session_reload' ) || '0', 10 );
		} catch ( e ) {}
		if ( Date.now() - last < 60000 ) {
			return; // Already tried a moment ago: no reload loop.
		}
		try {
			window.sessionStorage.setItem( 'aiolos_session_reload', String( Date.now() ) );
		} catch ( e ) {}
		window.location.reload();
	}
	$doc.ajaxComplete( ( e, xhr, options ) => {
		if ( options && /[?&]wc-ajax=update_order_review/.test( String( options.url || '' ) ) && xhr && ( 403 === xhr.status || '-1' === String( xhr.responseText || '' ).trim() ) ) {
			reloadOnce();
		}
	} );
	settings.withFreshNonce = withFreshNonce;

	function changeQuantity( $edit, quantity ) {
		const key = String( $edit.data( 'key' ) );
		$edit.attr( 'data-qty', quantity ).find( '.acw-stepper__value' ).text( quantity );
		if ( 0 === quantity ) {
			$edit.closest( '.acw-item' ).addClass( 'is-removing' );
		}
		window.clearTimeout( pendingQty[ key ] );
		const send = () => {
			$( '.acw-review' ).addClass( 'is-busy' );
			guard( () => withFreshNonce( () => $.ajax( {
				type: 'POST',
				url: endpoint( 'aiolos_co_item' ),
				data: { security: settings.nonce, key, quantity },
				dataType: 'json',
			} ) ) )
				.done( ( response ) => {
					const data = ( response && response.data ) || {};
					if ( data.empty ) {
						window.location.reload(); // WooCommerce shows the empty cart page.
						return;
					}
					// A removal sent again finds the product already gone: that is the wanted result.
					const gone = 0 === quantity && data.missing;
					pendingSummaryError = ! gone && data.errors && data.errors.length ? data.errors.join( ' ' ) : '';
					$body.trigger( 'update_checkout', { update_shipping_method: false } );
				} )
				.fail( () => {
					pendingSummaryError = i18n.error;
					$body.trigger( 'update_checkout' );
				} );
		};
		pendingQty[ key ] = window.setTimeout( () => {
			delete pendingQty[ key ];
			send();
		}, 400 );
	}

	$doc.on( 'click', '[data-acw-co-qty]', function () {
		const $edit = $( this ).closest( '.acw-item__edit' );
		const quantity = Math.max( 0, ( parseInt( $edit.attr( 'data-qty' ), 10 ) || 0 ) + parseInt( $( this ).attr( 'data-acw-co-qty' ), 10 ) );
		changeQuantity( $edit, quantity );
	} );
	$doc.on( 'click', '[data-acw-co-remove]', function () {
		changeQuantity( $( this ).closest( '.acw-item__edit' ), 0 );
	} );

	/* ------------------------------------------------------------------ email */

	const DOMAINS = [
		'gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.gr', 'yahoo.co.uk', 'yahoo.de', 'yahoo.fr', 'yahoo.it', 'yahoo.es',
		'hotmail.com', 'hotmail.gr', 'hotmail.co.uk', 'hotmail.de', 'hotmail.fr', 'hotmail.it', 'hotmail.es',
		'outlook.com', 'outlook.com.gr', 'live.com', 'live.gr', 'live.co.uk', 'msn.com', 'windowslive.com',
		'icloud.com', 'me.com', 'mac.com', 'aol.com', 'protonmail.com', 'proton.me', 'mail.com', 'zoho.com',
		'gmx.de', 'gmx.net', 'gmx.com', 'web.de', 't-online.de', 'orange.fr', 'free.fr', 'laposte.net', 'libero.it',
		'virgilio.it', 'otenet.gr', 'forthnet.gr', 'cytanet.com.cy', 'yandex.ru', 'mail.ru', 'seznam.cz', 'wp.pl', 'o2.pl',
	];

	// Damerau–Levenshtein distance (adjacent swaps count as one), enough for short domains.
	function distance( a, b ) {
		const d = [];
		for ( let i = 0; i <= a.length; i++ ) {
			d[ i ] = [ i ];
		}
		for ( let j = 0; j <= b.length; j++ ) {
			d[ 0 ][ j ] = j;
		}
		for ( let i = 1; i <= a.length; i++ ) {
			for ( let j = 1; j <= b.length; j++ ) {
				const cost = a[ i - 1 ] === b[ j - 1 ] ? 0 : 1;
				d[ i ][ j ] = Math.min( d[ i - 1 ][ j ] + 1, d[ i ][ j - 1 ] + 1, d[ i - 1 ][ j - 1 ] + cost );
				if ( i > 1 && j > 1 && a[ i - 1 ] === b[ j - 2 ] && a[ i - 2 ] === b[ j - 1 ] ) {
					d[ i ][ j ] = Math.min( d[ i ][ j ], d[ i - 2 ][ j - 2 ] + 1 );
				}
			}
		}
		return d[ a.length ][ b.length ];
	}

	function suggestEmail( email ) {
		const at = email.lastIndexOf( '@' );
		if ( at < 1 ) {
			return '';
		}
		const domain = email.slice( at + 1 ).toLowerCase();
		if ( domain.length < 4 || -1 !== DOMAINS.indexOf( domain ) ) {
			return '';
		}
		let best = '';
		let bestDistance = 3;
		DOMAINS.forEach( ( candidate ) => {
			const value = distance( domain, candidate );
			if ( value < bestDistance ) {
				best = candidate;
				bestDistance = value;
			}
		} );
		return best ? email.slice( 0, at + 1 ) + best : '';
	}

	function emailHint( $row, kind, build ) {
		$row.find( '.acw-email-hint--' + kind ).remove();
		if ( build ) {
			const $hint = $( '<p class="acw-email-hint acw-email-hint--' + kind + '" role="status"></p>' );
			build( $hint );
			$row.append( $hint );
		}
	}

	let checkedEmail = '';

	function checkEmail() {
		const $input = $( '#billing_email' );
		const $row = $input.closest( '.form-row' );
		const email = String( $input.val() || '' ).trim();
		const valid = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( email );

		if ( settings.emailSuggest ) {
			const suggestion = valid ? suggestEmail( email ) : '';
			emailHint( $row, 'suggest', suggestion ? ( $hint ) => {
				const parts = String( i18n.didYouMean ).split( '%s' );
				const $fix = $( '<button type="button" class="acw-link"></button>' ).text( suggestion ).on( 'click', () => {
					$input.val( suggestion ).trigger( 'change' );
					emailHint( $row, 'suggest', null );
					$input.trigger( 'focus' );
					checkEmail();
				} );
				$hint.append( document.createTextNode( parts[ 0 ] || '' ), $fix, document.createTextNode( parts[ 1 ] || '' ) );
			} : null );
		}

		if ( ! settings.loginOffer || ! valid || email === checkedEmail ) {
			return;
		}
		checkedEmail = email;
		emailHint( $row, 'login', null );
		$.post( endpoint( 'aiolos_email_check' ), { security: settings.nonce, email }, null, 'json' ).done( ( response ) => {
			if ( ! response || ! response.data || ! response.data.exists || String( $input.val() || '' ).trim() !== email ) {
				return;
			}
			emailHint( $row, 'login', ( $hint ) => {
				const $link = $( '<button type="button" class="acw-link"></button>' ).text( i18n.logIn ).on( 'click', () => {
					const $login = $( 'form.woocommerce-form-login' ).first();
					if ( ! $login.length ) {
						return;
					}
					$login.find( '#username' ).val( email );
					$login.stop( true, true ).slideDown( 200, () => {
						$login.get( 0 ).scrollIntoView( { block: 'center', behavior: 'smooth' } );
						$login.find( '#password' ).trigger( 'focus' );
					} );
				} );
				$hint.append( document.createTextNode( i18n.welcomeBack + ' ' ), $link );
			} );
		} );
	}

	$form.on( 'change blur', '#billing_email', checkEmail );

	/* ------------------------------------------------------------------ events */

	$form.on( 'click', '[data-acw-next]', function ( e ) {
		e.preventDefault();
		const $button = $( this );
		const next = String( $button.data( 'acwNext' ) );
		// Rates (and the pickup-point fields under them) are being refreshed: check them once they
		// are in, not the ones about to be replaced.
		if ( $form.find( '.acw-shipping-methods.is-loading' ).length || $form.hasClass( 'processing' ) ) {
			if ( ! $button.hasClass( 'is-waiting' ) ) {
				$button.addClass( 'is-waiting' ).attr( 'aria-busy', 'true' );
				const proceed = () => {
					if ( ! $button.hasClass( 'is-waiting' ) ) {
						return;
					}
					$button.removeClass( 'is-waiting' ).removeAttr( 'aria-busy' );
					$( '.acw-shipping-methods' ).removeClass( 'is-loading' );
					goTo( next );
				};
				$body.one( 'updated_checkout checkout_error', proceed );
				window.setTimeout( proceed, 12000 ); // A request that never answers must not lock the button.
			}
			return;
		}
		goTo( next );
	} );

	$doc.on( 'click', '[data-acw-goto]', function ( e ) {
		e.preventDefault();
		goTo( String( $( this ).data( 'acwGoto' ) ), { validate: steps.indexOf( String( $( this ).data( 'acwGoto' ) ) ) > steps.indexOf( current ) } );
	} );

	$form.on( 'click', '[data-acw-reveal]', function () {
		const $target = $( '#' + $( this ).data( 'acwReveal' ) );
		$target.removeAttr( 'hidden' ).find( 'input, textarea, select' ).first().trigger( 'focus' );
		$( this ).attr( 'aria-expanded', 'true' ).attr( 'hidden', true );
	} );

	// Enter in a field moves to the next step instead of placing the order early.
	$form.on( 'keydown', 'input:not([type="submit"]):not([type="button"])', function ( e ) {
		if ( 'Enter' !== e.key || 'payment' === current ) {
			return;
		}
		if ( $( this ).closest( '.acw-step' ).data( 'step' ) === current ) {
			e.preventDefault();
			stepEl( current ).find( '[data-acw-next]' ).trigger( 'click' );
		}
	} );

	$form.on( 'input change', '.form-row input, .form-row select, .form-row textarea', function () {
		const $row = $( this ).closest( '.form-row' );
		if ( $row.hasClass( 'woocommerce-invalid' ) && '' !== fieldValue( $row ) ) {
			clearError( $row );
		}
	} );

	$form.on( 'change input', '[id^="shipping_"]', function () {
		if ( billingSame() ) {
			window.clearTimeout( this.acwSync );
			this.acwSync = window.setTimeout( syncBilling, 150 );
		}
	} );

	$form.on( 'change', 'input[name="aiolos_billing_same"]', function () {
		const same = billingSame();
		$( '[data-acw-billing]' ).prop( 'hidden', same );
		$( this ).closest( '.acw-options' ).find( '.acw-option' ).each( function () {
			$( this ).toggleClass( 'is-selected', $( this ).find( 'input[name="aiolos_billing_same"]' ).is( ':checked' ) );
		} );
		if ( same ) {
			syncBilling();
		} else {
			$( '[data-acw-billing] input:visible' ).first().trigger( 'focus' );
		}
	} );

	$doc.on( 'change', '.acw-shipping-methods input.shipping_method', function () {
		const $list = $( this ).closest( '.acw-options' );
		$list.find( '.acw-option' ).removeClass( 'is-selected' );
		$( this ).closest( '.acw-option' ).addClass( 'is-selected' );
		stepEl( 'shipping' ).find( '.acw-step-notice' ).remove();
	} );

	// Before WooCommerce posts the order: billing copied from shipping when they are the same. On
	// one page, the sections the steps would have checked are checked here.
	$form.on( 'checkout_place_order', function () {
		syncBilling();
		if ( onePage ) {
			for ( let i = 0; i < steps.length - 1; i++ ) {
				const invalid = validateStep( steps[ i ], false );
				if ( invalid ) {
					focusRow( invalid );
					return false;
				}
			}
		}
		return true;
	} );

	$doc.on( 'click', '[data-acw-apply-coupon]', function ( e ) {
		e.preventDefault();
		applyCoupon( $( this ).closest( '[data-acw-coupon]' ) );
	} );
	$doc.on( 'keydown', '.acw-coupon__input', function ( e ) {
		if ( 'Enter' === e.key ) {
			e.preventDefault();
			applyCoupon( $( this ).closest( '[data-acw-coupon]' ) );
		}
	} );

	// Fields other plugins put next to "Place order" (consent boxes, captchas' companions, gift
	// notes) would be reset when WooCommerce refreshes the payment section: keep what was entered.
	// WooCommerce itself keeps the terms box and the fields inside payment boxes.
	let kept = null;
	$body.on( 'update_checkout', () => {
		$( '.acw-shipping-methods' ).addClass( 'is-loading' );
		kept = {};
		$( '#payment' ).find( 'input, select, textarea' ).not( '[type="hidden"], [type="submit"], [type="button"], [name="payment_method"], [name="terms"], .payment_box *' ).each( function () {
			if ( this.name ) {
				kept[ this.name ] = 'checkbox' === this.type || 'radio' === this.type ? ( this.checked ? this.value : kept[ this.name ] || null ) : $( this ).val();
			}
		} );
	} );
	// A box ticked while the refresh is on its way is kept too.
	$( document ).on( 'change input', '#payment input, #payment select, #payment textarea', function () {
		if ( ! kept || ! this.name || ! Object.prototype.hasOwnProperty.call( kept, this.name ) ) {
			return;
		}
		if ( 'checkbox' === this.type || 'radio' === this.type ) {
			kept[ this.name ] = this.checked ? this.value : ( this.value === kept[ this.name ] ? null : kept[ this.name ] );
		} else {
			kept[ this.name ] = $( this ).val();
		}
	} );
	$body.on( 'updated_checkout', () => {
		if ( ! kept ) {
			return;
		}
		$.each( kept, ( name, value ) => {
			const $field = $( '#payment' ).find( '[name]' ).filter( function () {
				return this.name === name;
			} );
			if ( $field.is( ':checkbox, :radio' ) ) {
				$field.each( function () {
					this.checked = null !== value && this.value === value;
				} );
			} else if ( null !== value ) {
				$field.val( value );
			}
		} );
		kept = null;
	} );
	// The box under a shipping rate holds what other plugins print there (pickup points, notes):
	// with nothing in it, it is hidden.
	const hideEmptyExtras = () => {
		$( '[data-acw-extra]' ).each( function () {
			this.hidden = ! this.children.length && '' === this.textContent.trim();
		} );
	};
	hideEmptyExtras();
	$body.on( 'updated_checkout', function () {
		hideEmptyExtras();
		$( '.acw-shipping-methods' ).removeClass( 'is-loading' );
		fillRecap();
		setupAddress2();
		if ( pendingCouponMessage ) {
			const $message = $( '.acw-coupon__message' );
			$message.toggleClass( 'is-error', pendingCouponMessage.error ).toggleClass( 'is-success', ! pendingCouponMessage.error ).text( pendingCouponMessage.text );
			pendingCouponMessage = null;
		}
		if ( pendingSummaryError ) {
			$( '<p class="acw-notice acw-notice--error acw-summary-error" role="alert"></p>' ).text( pendingSummaryError ).prependTo( '.acw-review' );
			pendingSummaryError = '';
		}
	} );

	// A field error from WooCommerce or a gateway: show the step that holds the field.
	$body.on( 'checkout_error', function () {
		$( '.acw-shipping-methods' ).removeClass( 'is-loading' );
		const $group = $( '.woocommerce-NoticeGroup-checkout' );
		const byId = ( value ) => $group.find( '[data-id]' ).filter( function () {
			return String( $( this ).attr( 'data-id' ) ) === value;
		} );
		if ( billingSame() ) {
			// Billing is a copy of shipping: one message per field, the shipping one.
			$group.find( '[data-id]' ).each( function () {
				const own = String( $( this ).attr( 'data-id' ) );
				if ( 'billing_' === own.slice( 0, 8 ) && byId( 'shipping_' + own.slice( 8 ) ).length ) {
					$( this ).remove();
				}
			} );
		}
		const id = String( $group.find( '[data-id]' ).first().attr( 'data-id' ) || '' ).replace( /[^a-zA-Z0-9_-]/g, '' );
		const $field = id ? $( document.getElementById( id ) ) : $();
		if ( ! $field.length ) {
			return;
		}
		const key = $field.closest( '.acw-step' ).data( 'step' );
		if ( 'billing' === String( id ).slice( 0, 7 ) && billingSame() && 'payment' === key ) {
			// Billing copied from shipping: the shipping field is the one to correct.
			const $shipping = $( document.getElementById( 'shipping' + id.slice( 7 ) ) );
			if ( $shipping.length ) {
				goTo( 'details', { validate: false } );
				setError( $shipping.closest( '.form-row' ), byId( id ).text().trim() );
				focusRow( $shipping.closest( '.form-row' ) );
				return;
			}
		}
		if ( key && key !== current ) {
			goTo( String( key ), { validate: false } );
		}
		$field.closest( '.form-row' ).addClass( 'woocommerce-invalid' );
		focusRow( $field.closest( '.form-row' ) );
	} );

	window.addEventListener( 'popstate', ( e ) => {
		const key = e.state && e.state.acwStep ? e.state.acwStep : steps[ 0 ];
		goTo( key, { validate: false, history: false } );
	} );

	/* ------------------------------------------------------------------ start */

	// Back from a payment page through the browser's back/forward cache: the page is as it was
	// left (maybe mid-request), so the totals and the payment section are fetched again.
	window.addEventListener( 'pageshow', ( e ) => {
		if ( e.persisted ) {
			$form.removeClass( 'processing' ).find( '.blockUI' ).remove();
			$( '.blockUI' ).remove();
			$body.trigger( 'update_checkout' );
		}
	} );

	// Each part on its own: one failing (a theme or plugin changed the markup) leaves the others working.
	const safely = ( fn ) => {
		try {
			fn();
		} catch ( err ) {
			if ( window.console ) {
				window.console.error( 'Aiolos Checkout:', err );
			}
		}
	};

	$( function () {
		[ setupAddress2, setupExpress, setupSummaryToggle, syncBilling, renderNav ].forEach( safely );
		if ( '' !== String( $( '#billing_email' ).val() || '' ) ) {
			safely( checkEmail );
		}
		if ( onePage ) {
			$form.find( '.acw-step' ).addClass( 'is-active' );
			document.body.classList.remove( 'acw-preload' );
			return;
		}

		// Back from a gateway (cancelled payment), a reload or a link: return to the step in the address,
		// or to the last step reached in this tab, when the steps before it are complete.
		let remembered = '';
		try {
			remembered = window.sessionStorage.getItem( 'aiolos_checkout_step' ) || '';
		} catch ( err ) {}
		const wanted = String( window.location.hash || '' ).replace( '#', '' ) || remembered;
		const index = steps.indexOf( wanted );
		if ( index > 0 ) {
			let ok = true;
			for ( let i = 0; i < index; i++ ) {
				if ( validateStep( steps[ i ], true ) ) {
					ok = false;
					break;
				}
			}
			if ( ok ) {
				reached = index;
				goTo( wanted, { validate: false, history: false, focus: false } );
			}
		}
		if ( window.history && window.history.replaceState ) {
			window.history.replaceState( { acwStep: current }, '', '#' + current );
		}
		document.body.classList.remove( 'acw-preload' );
	} );
}( jQuery, window.aiolosCheckout ) );

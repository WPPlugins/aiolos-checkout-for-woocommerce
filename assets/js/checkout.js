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
	const showSummaryLabel = String( settings.summaryLabel || '' ).trim() || i18n.showSummary;
	const onePage = 'onepage' === settings.layout;
	const endpoint = ( name ) => String( settings.ajaxUrl ).replace( '%%endpoint%%', name );
	let current = steps[ 0 ];
	let reached = 0; // Index of the furthest step the customer has reached.
	let pendingCouponMessage = null; // Shown on the summary that replaces the current one.

	const stepEl = ( key ) => $form.find( '.acw-step[data-step="' + key + '"]' );
	const debug = ( ...args ) => {
		if ( settings.debug && window.console && window.console.debug ) {
			window.console.debug( 'Aiolos Checkout:', ...args );
		}
	};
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
		// WooCommerce (9+) prints its own message under the field after a failed order: one is enough.
		$row.find( '.checkout-inline-error-message' ).remove();
		let $msg = $row.find( '.acw-field-error' );
		if ( ! $msg.length ) {
			$msg = $( '<span class="acw-field-error" role="alert"></span>' ).appendTo( $row );
		}
		const id = ( $row.attr( 'id' ) || 'acw-row-' + Math.random().toString( 36 ).slice( 2 ) ) + '-error';
		$msg.attr( 'id', id ).text( message );
		$row.find( 'input, select, textarea' ).not( '[type="hidden"]' ).attr( { 'aria-invalid': 'true', 'aria-describedby': id } );
	}

	function clearError( $row ) {
		$row.removeClass( 'woocommerce-invalid woocommerce-invalid-required-field woocommerce-invalid-email' );
		$row.find( '.acw-field-error' ).remove();
		$row.find( '[aria-invalid]' ).removeAttr( 'aria-invalid' );
		$row.find( '[aria-describedby$="-error"]' ).removeAttr( 'aria-describedby' );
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
			if ( ! silent ) {
				$row.addClass( 'acw-touched' ); // From now on it is also checked when left empty.
			}
			const message = rowProblem( $row, value, true );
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
						// Compatibility code for a carrier may already say what is missing.
						if ( ! stepEl( key ).find( '.acw-pickup-missing' ).filter( ':visible' ).length ) {
							notice( stepEl( key ), i18n.pickup );
						}
						$( this ).attr( 'aria-invalid', 'true' );
					}
					first = first || $( this ).closest( '.acw-option__extra' );
				} );
		}

		/**
		 * Lets other plugins check a step: $( document.body ).on( 'aiolos_validate_step',
		 * ( e, step, state ) => { if ( ... ) { state.valid = false; state.message = '...'; } } );
		 */
		const state = { valid: true, message: '', silent: !! silent };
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

	/**
	 * What is wrong with a field, or ''. Postcodes and phone numbers are checked by country.
	 *
	 * @param {jQuery}  $row     The .form-row.
	 * @param {string}  value    Its value.
	 * @param {boolean} required Whether an empty required field counts.
	 */
	function rowProblem( $row, value, required ) {
		const id = String( $row.attr( 'id' ) || '' );
		if ( '' === value ) {
			return required && $row.hasClass( 'validate-required' ) ? i18n.required : '';
		}
		if ( $row.hasClass( 'validate-email' ) && ! /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test( value ) ) {
			return i18n.email;
		}
		if ( /_(first|last)_name_field$/.test( id ) && /[^\s@]+@[^\s@]+\.[^\s@]{2,}/.test( value ) ) {
			// An email typed into a name box (some payment gateways refuse such orders).
			return i18n.notEmail;
		}
		if ( settings.postcodes && /^(billing|shipping)_postcode_field$/.test( id ) && false === postcodeValid( id.split( '_' )[ 0 ], value ) ) {
			return i18n.postcode;
		}
		if ( settings.phones && /^(billing|shipping)_phone_field$/.test( id ) ) {
			const check = phoneCheck( value, phoneCountry( id ) );
			if ( check.block ) {
				return check.message;
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ postcodes */

	// Formats that are certain; other countries are asked to WooCommerce (its own rules).
	// Formats that are certain, from the server (filter aiolos_postcode_rules); other countries are
	// asked to WooCommerce.
	const POSTCODES = {};
	Object.keys( settings.postcodeRules || {} ).forEach( ( country ) => {
		try {
			POSTCODES[ country ] = new RegExp( settings.postcodeRules[ country ], 'i' );
		} catch ( e ) {}
	} );
	// As wc_format_postcode(): capitals, single spaces.
	const normalPostcode = ( value ) => String( value ).trim().toUpperCase().replace( /\s+/g, ' ' );
	const postcodeCache = {};

	const countryOf = ( type ) => String( $( '#' + type + '_country' ).val() || '' ).toUpperCase();

	// true / false when known, undefined while WooCommerce has not been asked.
	function postcodeValid( type, value ) {
		const country = countryOf( type );
		const code = normalPostcode( value );
		if ( ! country || '' === code ) {
			return undefined;
		}
		if ( POSTCODES[ country ] ) {
			return POSTCODES[ country ].test( code );
		}
		return postcodeCache[ country + '|' + code.toUpperCase() ];
	}

	// Asks WooCommerce about the postcodes of a step it has not checked yet; resolves when answered.
	function checkPostcodes( key ) {
		const asks = [];
		if ( ! settings.postcodes ) {
			return $.when();
		}
		stepEl( key ).find( '#billing_postcode_field, #shipping_postcode_field' ).each( function () {
			if ( ! isVisible( this ) || $( this ).closest( '[hidden]' ).length ) {
				return;
			}
			const type = this.id.split( '_' )[ 0 ];
			const code = String( $( this ).find( 'input' ).val() || '' ).trim();
			const country = countryOf( type );
			if ( '' === code || ! country || undefined !== postcodeValid( type, code ) ) {
				return;
			}
			asks.push(
				$.post( endpoint( 'aiolos_postcode' ), { security: settings.nonce, country, postcode: code }, null, 'json' )
					.then( ( response ) => {
						postcodeCache[ country + '|' + code.toUpperCase() ] = !! ( response && response.data ? response.data.valid : true );
					}, () => {
						postcodeCache[ country + '|' + code.toUpperCase() ] = true; // Unanswered: never blocks.
					} )
			);
		} );
		return asks.length ? $.when.apply( $, asks ) : $.when();
	}

	/* ------------------------------------------------------------------ phone numbers */

	// The shipping phone goes with the shipping country; the one phone asked in shipping mode too.
	const phoneCountry = ( id ) => countryOf( 'shipping_phone_field' === id || ( 'shipping' === settings.mode && $( '#shipping_country' ).length ) ? 'shipping' : 'billing' );

	// { block, message } for a number that cannot be right; { warn } for one that only looks odd.
	function phoneCheck( value, country ) {
		let digits = String( value ).replace( /[\s\-().\/]/g, '' );
		const international = /^(\+|00)/.test( digits );
		digits = digits.replace( /^\+/, '' ).replace( /^00/, '' );
		if ( /\D/.test( digits ) ) {
			return { warn: true };
		}
		const rule = ( settings.phoneRules || {} )[ country ];
		// A known country, and the number is written for it (no other country's calling code).
		if ( rule && ( ! international || 0 === digits.indexOf( rule.cc ) ) ) {
			let national = international ? digits.slice( String( rule.cc ).length ) : digits;
			// "+30 210…", "+44 (0)20…", "020…": the prefix dialled at home goes.
			if ( rule.trunk && 0 === national.indexOf( rule.trunk ) && -1 === ( rule.len || [] ).indexOf( national.length ) ) {
				national = national.slice( String( rule.trunk ).length );
			}
			let ok = -1 !== ( rule.len || [] ).indexOf( national.length );
			if ( ok && rule.pattern ) {
				try {
					ok = new RegExp( rule.pattern ).test( national );
				} catch ( e ) {}
			}
			if ( ok ) {
				return {};
			}
			const name = String( $( '#billing_country, #shipping_country' ).find( 'option' ).filter( function () {
				return this.value === country;
			} ).first().text() || country ).trim();
			return { block: true, message: String( i18n.phoneCountry || '' ).replace( '%s', name ) };
		}
		return digits.length < 6 || digits.length > 15 ? { warn: true } : {};
	}

	// A hint under the field that does not stop the customer (numbers of other countries).
	function phoneHint( $row, show ) {
		$row.find( '.acw-field-hint' ).remove();
		if ( show ) {
			$( '<span class="acw-field-hint" role="status"></span>' ).text( i18n.phone ).appendTo( $row );
		}
	}

	/* ------------------------------------------------------------------ steps */

	function goTo( key, options ) {
		if ( onePage ) {
			return; // Every section is on screen.
		}
		const opts = Object.assign( { validate: true, history: true, focus: true, refresh: true }, options || {} );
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

		if ( 'shipping' === key && opts.refresh ) {
			$body.trigger( 'update_checkout' );
		}
		debug( 'step', key );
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

	function addressLine() {
		const prefix = 'shipping' === settings.mode ? 'shipping_' : 'billing_';
		const skip = [ 'first_name', 'last_name', 'company', 'phone', 'email' ];
		const parts = [];
		stepEl( 'details' ).find( '.form-row[id^="' + prefix + '"]' ).each( function () {
			const key = this.id.slice( prefix.length ).replace( /_field$/, '' );
			if ( -1 !== skip.indexOf( key ) || ! this.querySelector( 'input:not([type="checkbox"]):not([type="radio"]), select, textarea' ) ) {
				return;
			}
			const input = this.querySelector( 'input:not([type="checkbox"]):not([type="radio"]), select, textarea' );
			const value = input && input.id ? val( input.id ) : '';
			if ( value ) {
				parts.push( { key, value } );
			}
		} );
		// "10559 Athens", as written on an envelope.
		const out = [];
		parts.forEach( ( part, i ) => {
			if ( i > 0 && ( ( 'city' === part.key && 'postcode' === parts[ i - 1 ].key ) || ( 'house_number' === part.key && 'address_1' === parts[ i - 1 ].key ) ) ) {
				out[ out.length - 1 ] += ' ' + part.value;
			} else {
				out.push( part.value );
			}
		} );
		return out.join( ', ' );
	}

	function fillRecap() {
		$( '[data-acw-recap="contact"]' ).text( val( 'billing_email' ) );
		$( '[data-acw-recap="address"]' ).text( addressLine() );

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
		$form.find( '.form-row.acw-address-2, .form-row.acw-collapsible' ).each( function () {
			const $row = $( this );
			if ( $row.data( 'acwReady' ) || '' !== String( $row.find( 'input' ).val() || '' ) ) {
				return;
			}
			$row.data( 'acwReady', true ).prop( 'hidden', true );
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
			$( this ).attr( 'aria-expanded', open ? 'true' : 'false' ).find( '.acw-summary-toggle__text' ).text( open ? i18n.hideSummary : showSummaryLabel );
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
				if ( ! error ) {
					$( '.acw-coupon__input' ).val( '' );
				}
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
		document.body.classList.add( 'acw-updating' );
		$( '.acw-summary' ).attr( 'aria-busy', 'true' );
	} );
	$body.on( 'updated_checkout checkout_error', () => {
		updating = false;
		document.body.classList.remove( 'acw-updating' );
		$( '.acw-summary' ).removeAttr( 'aria-busy' );
	} );

	// Other plugins' requests to WooCommerce (a gateway fetching a token, cart fragments) save the
	// session too: one that read the session before a change and saves it after would put the old
	// cart back. They are counted, changes wait for them, and a change they overlapped is sent again.
	let others = 0;
	let overlapped = false;
	const isOther = ( url ) => /[?&]wc-ajax=/.test( String( url || '' ) ) && ! /wc-ajax=(aiolos_co_item|aiolos_fresh_nonce|update_order_review|acwp_bump)\b/.test( String( url ) );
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

	// Steps of the item's own rules (packs of 6, a minimum, a maximum): below the minimum is a
	// removal when removing is offered, above the maximum nothing happens.
	$doc.on( 'click', '[data-acw-co-qty]', function () {
		const $edit = $( this ).closest( '.acw-item__edit' );
		const qty = parseFloat( $edit.attr( 'data-qty' ) ) || 0;
		const step = parseFloat( $edit.attr( 'data-step' ) ) || 1;
		const min = Math.max( step < 1 ? step : 1, parseFloat( $edit.attr( 'data-min' ) ) || 1 );
		const max = parseFloat( $edit.attr( 'data-max' ) ) || 0;
		const direction = parseInt( $( this ).attr( 'data-acw-co-qty' ), 10 ) < 0 ? -1 : 1;
		let quantity = Math.round( ( qty + direction * step ) * 1000 ) / 1000;
		if ( direction < 0 && quantity < min ) {
			if ( '1' !== String( $edit.attr( 'data-remove' ) ) ) {
				return;
			}
			quantity = 0;
		}
		if ( max > 0 && quantity > max ) {
			return;
		}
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

	// Shows the button as working until start()'s done() is called; never longer than 12 seconds
	// (a request that never answers must not lock the button).
	function waitOn( $button, start ) {
		if ( $button.hasClass( 'is-waiting' ) ) {
			return;
		}
		$button.addClass( 'is-waiting' ).attr( 'aria-busy', 'true' );
		let finished = false;
		const done = ( then ) => {
			if ( finished ) {
				return;
			}
			finished = true;
			$button.removeClass( 'is-waiting' ).removeAttr( 'aria-busy' );
			then();
		};
		start( done );
		window.setTimeout( () => done( () => goTo( String( $button.data( 'acwNext' ) ) ) ), 12000 );
	}

	// Runs fn once the totals refresh in flight (or a new one) has answered or failed.
	function afterRefresh( fn, refresh ) {
		$body.one( 'updated_checkout checkout_error aiolos_update_failed', () => window.setTimeout( fn ) );
		if ( refresh ) {
			$body.trigger( 'update_checkout' );
		}
	}

	let skippedShipping = false;

	function nextStep( to, $button ) {
		// Postcodes WooCommerce has to check are asked first.
		const pending = checkPostcodes( current );
		if ( 'pending' === pending.state() ) {
			waitOn( $button, ( done ) => pending.always( () => done( () => nextStep( to, $button ) ) ) );
			return;
		}
		// Rates (and the pickup-point fields under them) are being refreshed: check them once they
		// are in, not the ones about to be replaced.
		if ( $form.find( '.acw-shipping-methods.is-loading' ).length || $form.hasClass( 'processing' ) ) {
			waitOn( $button, ( done ) => afterRefresh( () => {
				$( '.acw-shipping-methods' ).removeClass( 'is-loading' );
				done( () => nextStep( to, $button ) );
			} ) );
			return;
		}
		// One shipping rate and nothing to choose or fill in under it: straight to payment, once the
		// rates for the address just entered are in.
		if ( 'shipping' === to && settings.skipShipping && ! validateStep( current, true ) ) {
			waitOn( $button, ( done ) => afterRefresh( () => done( () => {
				skippedShipping = shippingSkippable();
				$( '.acw-steps__item[data-step="shipping"]' ).toggleClass( 'is-skipped', skippedShipping );
				if ( skippedShipping ) {
					moveNotesToPayment();
					goTo( 'payment' );
				} else {
					goTo( 'shipping', { refresh: false } );
				}
			} ), true ) );
			return;
		}
		goTo( to );
	}

	function shippingSkippable() {
		if ( -1 === steps.indexOf( 'shipping' ) ) {
			return false;
		}
		const $step = stepEl( 'shipping' );
		const $rates = $step.find( '.acw-shipping-methods input.shipping_method' );
		const filled = function () {
			return '' !== this.textContent.trim() || !! this.querySelector( 'input:not([type="hidden"]), select, textarea, button, iframe' );
		};
		if ( 1 !== $rates.length || ! $rates.prop( 'checked' ) || $step.find( '.acw-shipping-methods .acw-notice' ).length ) {
			return false;
		}
		// Anything printed under the rate, around the rates or after them (pickup points, delivery
		// dates, relocated carrier boxes) keeps the step.
		if ( $step.find( '[data-acw-extra], .acw-shipping-hooks, [data-acw-after-methods], .acw-relocated' ).filter( filled ).length ) {
			return false;
		}
		// Other fields of the step, apart from the optional order notes.
		const $others = $step.find( 'input:not([type="hidden"]), select, textarea' ).not( 'input.shipping_method' ).filter( function () {
			return ! $( this ).closest( '.woocommerce-additional-fields' ).length;
		} );
		return ! $others.length && ! $step.find( '.woocommerce-additional-fields .validate-required' ).length;
	}

	// The order notes of a skipped shipping step are offered on the payment step instead.
	function moveNotesToPayment() {
		const $notes = stepEl( 'shipping' ).find( '.woocommerce-additional-fields' );
		if ( $notes.length ) {
			$notes.insertBefore( stepEl( 'payment' ).find( '.acw-payment' ) );
		}
	}

	$form.on( 'click', '[data-acw-next]', function ( e ) {
		e.preventDefault();
		nextStep( String( $( this ).data( 'acwNext' ) ), $( this ) );
	} );

	$doc.on( 'click', '[data-acw-goto]', function ( e ) {
		e.preventDefault();
		let key = String( $( this ).data( 'acwGoto' ) );
		// "Back" from payment passes over a shipping step skipped on the way ("Change" still opens it).
		if ( 'shipping' === key && skippedShipping && $( this ).hasClass( 'acw-back' ) ) {
			key = 'details';
		}
		goTo( key, { validate: steps.indexOf( key ) > steps.indexOf( current ) } );
	} );

	$form.on( 'click', '[data-acw-reveal]', function () {
		const $target = $( '#' + $( this ).data( 'acwReveal' ) );
		$target.removeAttr( 'hidden' ).find( 'input, textarea, select' ).first().trigger( 'focus' );
		$( this ).attr( 'aria-expanded', 'true' ).prop( 'hidden', true );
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

	// A field is checked when the customer leaves it with something typed (or, once a step was
	// refused, also empty), not on the first pass through the form. Payment boxes are the gateways'.
	$form.on( 'focusout', '.acw-step .form-row input, .acw-step .form-row select, .acw-step .form-row textarea', function () {
		const $row = $( this ).closest( '.form-row' );
		if ( $row.closest( '#payment' ).length || ! isVisible( $row.get( 0 ) ) || $row.closest( '[hidden]' ).length ) {
			return;
		}
		const value = fieldValue( $row );
		if ( null === value || ( '' === value && ! $row.hasClass( 'acw-touched' ) ) ) {
			return;
		}
		const id = String( $row.attr( 'id' ) || '' );
		const check = () => {
			const now = fieldValue( $row ) || '';
			const message = rowProblem( $row, now, $row.hasClass( 'acw-touched' ) );
			if ( message ) {
				setError( $row, message );
				debug( 'invalid field', id, message );
				// WooCommerce validates the same field on the same events and, when its own simpler rule
				// passes (a phone of digits only), takes the link to our message off: put it back.
				window.setTimeout( () => {
					const $msg = $row.find( '.acw-field-error' );
					if ( $msg.length ) {
						$row.addClass( 'woocommerce-invalid' ).removeClass( 'woocommerce-validated' );
						$row.find( 'input, select, textarea' ).not( '[type="hidden"]' ).attr( { 'aria-invalid': 'true', 'aria-describedby': $msg.attr( 'id' ) } );
					}
				}, 0 );
			} else if ( $row.hasClass( 'woocommerce-invalid' ) || $row.find( '.acw-field-error' ).length ) {
				clearError( $row );
			}
			if ( settings.phones && /^(billing|shipping)_phone_field$/.test( id ) ) {
				phoneHint( $row, ! message && '' !== now && !! phoneCheck( now, phoneCountry( id ) ).warn );
			}
		};
		if ( /_postcode_field$/.test( id ) ) {
			// WooCommerce answers for countries without a known format; checked once it has.
			checkPostcodes( String( $row.closest( '.acw-step' ).data( 'step' ) ) ).always( check );
			return;
		}
		check();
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

	// An order sent while a totals refresh is on its way (Enter in a field, a keyboard press on the
	// button, a gateway's own button) would be overwritten by that refresh saving the old cart back:
	// it is sent once the refresh has answered (at most 15 seconds later). A refresh not sent yet
	// needs no wait: WooCommerce cancels it when the order is sent.
	let refreshing = 0;
	$doc.ajaxSend( ( e, xhr, options ) => {
		if ( options && /[?&]wc-ajax=update_order_review(?:&|$)/.test( String( options.url || '' ) ) ) {
			refreshing++;
			xhr.always( () => {
				refreshing = Math.max( 0, refreshing - 1 );
			} );
		}
	} );
	let orderWaiting = false;
	$form.on( 'checkout_place_order', function () {
		if ( refreshing > 0 ) {
			if ( ! orderWaiting ) {
				orderWaiting = true;
				$( '#place_order' ).attr( 'aria-busy', 'true' );
				const start = Date.now();
				const retry = () => {
					if ( refreshing > 0 && Date.now() - start < 15000 ) {
						window.setTimeout( retry, 100 );
						return;
					}
					refreshing = 0;
					orderWaiting = false;
					$( '#place_order' ).removeAttr( 'aria-busy' );
					$form.trigger( 'submit' );
				};
				window.setTimeout( retry, 100 );
			}
			return false;
		}
		// Billing copied from shipping when they are the same. On one page, the sections the steps
		// would have checked are checked here.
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
		// After the other handlers of this event (a later one may still stop the order): only shown.
		window.setTimeout( () => {
			setPlacing( true );
			watchPlacing();
		} );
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
		// Payment methods without a description print an empty box under their name.
		$( '#payment .payment_box' ).each( function () {
			const empty = '' === this.textContent.trim() && ! this.querySelector( 'input, select, textarea, iframe, img, button, [id]' );
			this.classList.toggle( 'acw-empty', empty );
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

	// After a failed order (WooCommerce's or a gateway's errors): every field named in the notice
	// is marked with its message, the notice lists them as links, and the first one is shown and
	// focused. Errors that name no field leave the notice focused.
	$body.on( 'checkout_error', function () {
		$( '.acw-shipping-methods' ).removeClass( 'is-loading' );
		const $group = $( '.woocommerce-NoticeGroup-checkout' ).first();
		if ( ! $group.length ) {
			return;
		}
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
		let $first = null;
		$group.find( '[data-id]' ).each( function () {
			const $item = $( this );
			let id = String( $item.attr( 'data-id' ) || '' ).replace( /[^a-zA-Z0-9_-]/g, '' );
			let $field = id ? $( document.getElementById( id ) ) : $();
			if ( id && ! $field.length ) {
				$field = $( document.getElementById( id + '_field' ) );
				$field = $field.length ? $field : $form.find( '[name="' + id + '"], [name="' + id + '[]"]' ).first();
			}
			// Billing copied from shipping: the shipping field is the one to correct.
			if ( $field.length && 'billing_' === id.slice( 0, 8 ) && billingSame() && 'payment' === $field.closest( '.acw-step' ).data( 'step' ) ) {
				const $shipping = $( document.getElementById( 'shipping_' + id.slice( 8 ) ) );
				if ( $shipping.length ) {
					$field = $shipping;
					id = 'shipping_' + id.slice( 8 );
				}
			}
			let $row = $field.closest( '.form-row' );
			if ( ! $row.length && $field.length ) {
				// A field outside WooCommerce's rows (a pickup-point list): its own box.
				$row = $field.closest( 'li, fieldset, .acw-section, div' );
			}
			if ( ! $row.length ) {
				return;
			}
			setError( $row, $item.text().trim() );
			$first = $first || $row;
			// The notice's line becomes a link to the field (its text and markup kept).
			if ( ! $item.find( 'a.acw-error-link' ).length ) {
				const $link = $( '<a class="acw-error-link"></a>' ).attr( 'href', '#' + id );
				$link.append( $item.contents() );
				$item.append( $link );
			}
		} );
		if ( $first ) {
			const key = String( $first.closest( '.acw-step' ).data( 'step' ) || '' );
			if ( key && key !== current ) {
				goTo( key, { validate: false } );
			}
			focusRow( $first );
		} else {
			const group = $group.get( 0 );
			group.setAttribute( 'tabindex', '-1' );
			group.focus( { preventScroll: true } );
		}
	} );
	$doc.on( 'click', '.woocommerce-NoticeGroup-checkout a.acw-error-link', function ( e ) {
		const id = String( $( this ).attr( 'href' ) || '' ).slice( 1 );
		const $row = $( document.getElementById( id ) ).closest( '.form-row' );
		if ( ! $row.length ) {
			return;
		}
		e.preventDefault();
		const key = String( $row.closest( '.acw-step' ).data( 'step' ) || '' );
		if ( key && key !== current ) {
			goTo( key, { validate: false } );
		}
		focusRow( $row );
	} );

	/* ------------------------------------------------------------------ placing the order */

	// "Place order" shows that it works (spinner, aria-busy, disabled) while WooCommerce or a gateway
	// processes the order, and comes back when they stop: an error, a gateway that opened its own
	// window, or a validation that failed before sending.
	let placing = false;
	let placeWatch = null;
	function setPlacing( on ) {
		const button = document.getElementById( 'place_order' );
		if ( button ) {
			button.classList.toggle( 'acw-is-busy', on );
			if ( on ) {
				button.setAttribute( 'aria-busy', 'true' );
				button.disabled = true;
			} else {
				button.removeAttribute( 'aria-busy' );
				button.disabled = false;
			}
		}
		placing = on;
		if ( ! on && placeWatch ) {
			window.clearInterval( placeWatch );
			placeWatch = null;
		}
	}
	function watchPlacing() {
		let idle = 0;
		window.clearInterval( placeWatch );
		placeWatch = window.setInterval( () => {
			// Busy while WooCommerce (or a gateway) marks the form as processing; a short pause first,
			// as gateways add the mark themselves after their own checks.
			idle = $form.hasClass( 'processing' ) ? 0 : idle + 1;
			if ( idle >= 3 ) {
				setPlacing( false );
			} else if ( placing ) {
				const button = document.getElementById( 'place_order' );
				if ( button && ! button.classList.contains( 'acw-is-busy' ) ) {
					setPlacing( true ); // The payment section was redrawn meanwhile.
				}
			}
		}, 150 );
	}
	$body.on( 'checkout_error', () => setPlacing( false ) );

	window.addEventListener( 'popstate', ( e ) => {
		const key = e.state && e.state.acwStep ? e.state.acwStep : steps[ 0 ];
		goTo( key, { validate: false, history: false } );
	} );

	/* ------------------------------------------------------------------ one dropdown per field */

	// A second select2 (another plugin's copy, or a script that runs .select2() on every select)
	// leaves a second dropdown next to the country and state fields: only the live one stays.
	function dedupeSelect2() {
		$form.find( 'select.select2-hidden-accessible' ).each( function () {
			const instance = $( this ).data( 'select2' );
			const live = instance && instance.$container ? instance.$container.get( 0 ) : null;
			if ( ! live ) {
				return;
			}
			$( this ).siblings( '.select2-container' ).add( $( this ).closest( '.woocommerce-input-wrapper, .form-row' ).children( '.select2-container' ) ).each( function () {
				if ( this !== live ) {
					$( this ).remove();
				}
			} );
		} );
	}
	$body.on( 'country_to_state_changed updated_checkout', () => window.setTimeout( dedupeSelect2 ) );

	/* ------------------------------------------------------------------ policies window */

	// The terms, privacy and other policy links (next to "Place order", in the footer) open the
	// page's text in a window over the checkout, so what was entered stays in view. The text is
	// printed in the page (templates of the footer); a link without one opens its page as usual.
	const normalUrl = ( url ) => {
		try {
			const parsed = new window.URL( url, window.location.href );
			return ( parsed.origin + parsed.pathname ).replace( /\/+$/, '' ) + parsed.search;
		} catch ( e ) {
			return '';
		}
	};
	function setupPolicies() {
		const dialog = document.getElementById( 'acw-dialog' );
		if ( ! dialog || 'function' !== typeof dialog.showModal ) {
			return;
		}
		const policies = {};
		document.querySelectorAll( 'template.acw-policy' ).forEach( ( template ) => {
			const url = normalUrl( template.getAttribute( 'data-acw-policy-url' ) || '' );
			if ( url ) {
				policies[ url ] = template;
			}
		} );
		if ( ! Object.keys( policies ).length ) {
			return;
		}
		const body = dialog.querySelector( '.acw-dialog__body' );
		const title = dialog.querySelector( '.acw-dialog__title' );
		let opener = null;
		// Capture phase: before WooCommerce's own terms toggle and any page-builder link handler.
		document.addEventListener( 'click', ( e ) => {
			const link = e.target && e.target.closest ? e.target.closest( 'a[href]' ) : null;
			if ( ! link || e.defaultPrevented || e.ctrlKey || e.metaKey || e.shiftKey || 0 !== e.button || link.closest( '.acw-dialog' ) ) {
				return;
			}
			const template = policies[ normalUrl( link.getAttribute( 'href' ) ) ];
			if ( ! template ) {
				return;
			}
			e.preventDefault();
			e.stopPropagation();
			opener = link;
			title.textContent = template.getAttribute( 'data-acw-policy-title' ) || link.textContent.trim();
			body.textContent = '';
			body.appendChild( template.content.cloneNode( true ) );
			body.scrollTop = 0;
			dialog.showModal();
			document.documentElement.classList.add( 'acw-dialog-open' );
		}, true );
		dialog.addEventListener( 'click', ( e ) => {
			// The close button, or a click on the backdrop (outside the window's box).
			if ( e.target.closest( '[data-acw-dialog-close]' ) || e.target === dialog ) {
				dialog.close();
			}
		} );
		dialog.addEventListener( 'close', () => {
			document.documentElement.classList.remove( 'acw-dialog-open' );
			if ( opener && opener.focus ) {
				opener.focus( { preventScroll: true } );
			}
		} );
	}

	/* ------------------------------------------------------------------ refresh failures */

	// update_order_review that fails (an error 500, a timeout) leaves WooCommerce waiting forever:
	// the loading states are cleared, a waiting button goes on, and "Try again" is offered.
	let refreshTimer = null;
	function refreshFailed() {
		window.clearTimeout( refreshTimer );
		updating = false;
		document.body.classList.remove( 'acw-updating' );
		$( '.acw-summary' ).removeAttr( 'aria-busy' );
		$( '.acw-shipping-methods' ).removeClass( 'is-loading' );
		$( '.woocommerce-checkout-payment, .woocommerce-checkout-review-order-table' ).each( function () {
			if ( $.fn.unblock ) {
				$( this ).unblock();
			}
		} );
		$( '.acw-refresh-error' ).remove();
		const $box = $( '<div class="acw-notice acw-notice--warning acw-refresh-error" role="alert"></div>' ).text( i18n.refreshFailed + ' ' );
		$( '<button type="button" class="acw-link" data-acw-retry></button>' ).text( i18n.retry ).appendTo( $box );
		$box.prependTo( stepEl( current ).length ? stepEl( current ) : $form );
		debug( 'totals refresh failed' );
		$body.trigger( 'aiolos_update_failed' );
	}
	$body.on( 'update_checkout', () => {
		window.clearTimeout( refreshTimer );
		refreshTimer = window.setTimeout( refreshFailed, 25000 );
	} );
	$body.on( 'updated_checkout', () => {
		window.clearTimeout( refreshTimer );
		$( '.acw-refresh-error' ).remove();
	} );
	$doc.ajaxError( ( e, xhr, options, thrown ) => {
		if ( ! options || ! /[?&]wc-ajax=update_order_review/.test( String( options.url || '' ) ) || ! xhr ) {
			return;
		}
		// Replaced by a newer refresh, or an expired session (the page reloads itself then).
		if ( 'abort' === xhr.statusText || 'abort' === thrown || 403 === xhr.status ) {
			return;
		}
		refreshFailed();
	} );
	$doc.on( 'click', '[data-acw-retry]', () => {
		$( '.acw-refresh-error' ).remove();
		$body.trigger( 'update_checkout' );
	} );

	/* ------------------------------------------------------------------ express buttons, shipping choice */

	// Express buttons are hidden while the order needs data only the form collects (the
	// aiolos_express_blocked filter), re-checked with every refresh.
	$body.on( 'updated_checkout', () => {
		const state = document.querySelector( '.acw-express-state' );
		if ( state ) {
			document.body.classList.toggle( 'acw-express-blocked', '1' === state.getAttribute( 'data-blocked' ) );
		}
	} );

	// A rate the customer clicks is their choice: free shipping that appears later does not replace it.
	const $manual = $( '<input type="hidden" name="aiolos_ship_manual" value="0">' ).appendTo( $form );
	$form.on( 'change', 'input.shipping_method', function ( e ) {
		if ( e.originalEvent && e.originalEvent.isTrusted ) {
			$manual.val( '1' );
		}
	} );
	$body.on( 'updated_checkout', () => $manual.val( '0' ) );

	// Gateways that report a card error with their own event, not checkout_error.
	$body.on( 'stripeError', () => goTo( 'payment', { validate: false } ) );

	/* ------------------------------------------------------------------ field memory */

	// What the customer typed is kept in this browser tab (not on the device: sessionStorage), so a
	// reload, a trip to another page or a phone that dropped the page does not empty the form.
	// Payment, password and card fields, checkboxes and radios are never kept; it is cleared once
	// the order is placed. Only empty fields are filled back.
	const MEMORY = 'aiolos_fields';
	const memorySkip = ( settings.persistSkip || [] ).map( ( part ) => String( part ).toLowerCase() );
	function memorable( el ) {
		const type = String( el.type || '' ).toLowerCase();
		const name = String( el.name || '' ).toLowerCase();
		if ( ! name || el.disabled || -1 !== [ 'password', 'hidden', 'file', 'submit', 'button', 'checkbox', 'radio', 'image', 'reset' ].indexOf( type ) ) {
			return false;
		}
		if ( $( el ).closest( '#payment, .payment_box, .woocommerce-account-fields' ).length || /^cc-/.test( String( el.getAttribute( 'autocomplete' ) || '' ) ) ) {
			return false;
		}
		return ! memorySkip.some( ( part ) => -1 !== name.indexOf( part ) );
	}
	function rememberFields() {
		const data = {};
		$form.find( 'input, select, textarea' ).each( function () {
			if ( memorable( this ) ) {
				data[ this.name ] = $( this ).val();
			}
		} );
		try {
			window.sessionStorage.setItem( MEMORY, JSON.stringify( { at: Date.now(), cart: settings.cartHash || '', data } ) );
		} catch ( e ) {}
	}
	function restoreFields() {
		let saved = null;
		try {
			saved = JSON.parse( window.sessionStorage.getItem( MEMORY ) || 'null' );
		} catch ( e ) {}
		if ( ! saved || ! saved.data || Date.now() - ( saved.at || 0 ) > 6 * 3600 * 1000 ) {
			return;
		}
		const fill = ( names ) => names.forEach( ( name ) => {
			const value = saved.data[ name ];
			const field = Array.prototype.find.call( $form.get( 0 ).elements, ( el ) => el.name === name && memorable( el ) );
			if ( ! field || null === value || undefined === value || '' === String( value ) || '' !== String( $( field ).val() || '' ) ) {
				return;
			}
			if ( 'SELECT' === field.tagName && ! Array.prototype.some.call( field.options, ( option ) => option.value === String( value ) ) ) {
				return;
			}
			$( field ).val( value ).trigger( 'change' );
		} );
		const names = Object.keys( saved.data );
		// Countries first: WooCommerce rebuilds the state field for the country.
		fill( names.filter( ( name ) => /country$/.test( name ) ) );
		window.setTimeout( () => {
			fill( names.filter( ( name ) => ! /country$/.test( name ) ) );
			$body.trigger( 'aiolos_fields_restored' );
		}, 60 );
	}
	if ( settings.persist ) {
		let memoryTimer = null;
		$form.on( 'input change', 'input, select, textarea', () => {
			window.clearTimeout( memoryTimer );
			memoryTimer = window.setTimeout( rememberFields, 400 );
		} );
		$form.on( 'checkout_place_order_success', () => {
			try {
				window.sessionStorage.removeItem( MEMORY );
			} catch ( e ) {}
		} );
	}

	/* ------------------------------------------------------------------ the order request failing */

	// The order request lost (network, timeout, an error page): WooCommerce shows the bare error.
	// The order may have been created all the same, so the customer is told to check before trying
	// again; nothing is sent again by itself, and "Place order" is enabled again (checkout_error).
	$doc.ajaxError( ( e, xhr, options, thrown ) => {
		if ( ! options || ! /[?&]wc-ajax=checkout\b/.test( String( options.url || '' ) ) || ! xhr || 'abort' === thrown ) {
			return;
		}
		window.setTimeout( () => {
			const $group = $( '.woocommerce-NoticeGroup-checkout' ).first();
			const $notice = $( '<ul class="woocommerce-error" role="alert"><li></li></ul>' );
			$notice.find( 'li' ).text( i18n.orderFailed );
			if ( $group.length ) {
				$group.empty().append( $notice );
			} else {
				$( '<div class="woocommerce-NoticeGroup woocommerce-NoticeGroup-checkout"></div>' ).append( $notice ).prependTo( $form );
			}
			setPlacing( false );
			announce( i18n.orderFailed );
			debug( 'order request failed', xhr.status, thrown );
		} );
	} );

	/* ------------------------------------------------------------------ notices, announcements */

	// WooCommerce's notice areas speak to screen readers (their class stays: gateways prepend to
	// them); the same message printed twice (by two plugins) is shown once.
	function tidyNotices() {
		$( '.woocommerce-notices-wrapper' ).attr( { role: 'status', 'aria-live': 'polite' } );
		const seen = {};
		$( '.acw-body .woocommerce-error > li, .acw-body .woocommerce-message, .acw-body .woocommerce-info' ).each( function () {
			const text = this.textContent.replace( /\s+/g, ' ' ).trim();
			if ( ! text ) {
				return;
			}
			if ( seen[ text ] ) {
				$( this ).remove();
			}
			seen[ text ] = true;
		} );
		$( '.acw-body .woocommerce-error' ).filter( function () {
			return ! this.children.length;
		} ).remove();
	}
	$body.on( 'updated_checkout checkout_error applied_coupon_in_checkout removed_coupon_in_checkout', () => window.setTimeout( tidyNotices ) );

	// Short messages for screen readers (step changes, a failed order).
	function announce( text ) {
		const live = document.querySelector( '[data-acw-live]' );
		if ( live && text ) {
			live.textContent = '';
			window.setTimeout( () => {
				live.textContent = text;
			}, 50 );
		}
	}
	$body.on( 'aiolos_step_changed', ( e, key ) => {
		const heading = stepEl( key ).find( '.acw-heading' ).first().text().trim();
		const index = steps.indexOf( key );
		announce( [ heading, index >= 0 ? ( index + 1 ) + '/' + steps.length : '' ].filter( Boolean ).join( ' · ' ) );
	} );

	/* ------------------------------------------------------------------ errors and debugging */

	// Errors on this page become an event add-ons can listen to (nothing is sent anywhere):
	// $( document.body ).on( 'aiolos_client_error', ( e, error ) => { ... } ).
	function reportError( message, source, line ) {
		const error = { message: String( message || '' ), source: String( source || '' ), line: line || 0, step: current };
		$body.trigger( 'aiolos_client_error', [ error ] );
		debug( 'error', error );
	}
	window.addEventListener( 'error', ( e ) => reportError( e.message, e.filename, e.lineno ) );

	/* ------------------------------------------------------------------ start */

	// Back from a payment page through the browser's back/forward cache: the page is as it was
	// left (maybe mid-request), so the totals and the payment section are fetched again.
	window.addEventListener( 'pageshow', ( e ) => {
		if ( e.persisted ) {
			$form.removeClass( 'processing' ).find( '.blockUI' ).remove();
			setPlacing( false );
			$( '.blockUI' ).remove();
			$body.trigger( 'update_checkout' );
		}
	} );

	// Each part on its own: one failing (a theme or plugin changed the markup) leaves the others working.
	const safely = ( fn ) => {
		try {
			fn();
		} catch ( err ) {
			reportError( err && err.message ? err.message : String( err ), 'aiolos', 0 );
			if ( window.console ) {
				window.console.error( 'Aiolos Checkout:', err );
			}
		}
	};

	$( function () {
		if ( settings.persist ) {
			safely( restoreFields );
		}
		[ setupAddress2, setupExpress, setupSummaryToggle, syncBilling, renderNav, setupPolicies, dedupeSelect2, tidyNotices ].forEach( safely );
		// Plugins that start their dropdowns late.
		window.setTimeout( () => safely( dedupeSelect2 ), 800 );
		window.setTimeout( () => safely( dedupeSelect2 ), 2500 );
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

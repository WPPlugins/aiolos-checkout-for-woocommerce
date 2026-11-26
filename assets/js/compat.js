/**
 * Aiolos Checkout: generic compatibility with other plugins on the checkout.
 *
 * Nothing here is written for one carrier or one plugin. It keeps working what other plugins do
 * on a WooCommerce checkout:
 * - Pickup points and lockers: when the chosen rate has a required field, or a hidden pickup-point
 *   id the plugin's picker fills, the customer cannot leave the shipping step (or place the order)
 *   until a point is chosen.
 * - Buttons and boxes other plugins' scripts insert next to a shipping rate (beside the radio or
 *   inside its label) move into that rate's box, where they display properly.
 * - Shipping choices printed outside the form (recurring shipping in the summary) are sent with
 *   the order.
 * - Shims' extras: Enter in a gift card box applies the card, a refresh after other plugins' AJAX,
 *   a stand-in for WooCommerce's coupon form.
 */
( function ( $, settings ) {
	'use strict';

	if ( ! settings || ! $ ) {
		return;
	}

	const $body = $( document.body );
	const $form = $( 'form.acw-form' );
	if ( ! $form.length ) {
		return;
	}
	const i18n = settings.i18n || {};

	let pickupPattern = null;
	try {
		pickupPattern = new RegExp( String( settings.pickupPattern || 'locker|point|pickup' ), 'i' );
	} catch ( e ) {
		pickupPattern = /locker|point|pickup/i;
	}
	const notPickup = /nonce|_wp_http|token|security|hash/i;

	const isVisible = ( el ) => !! ( el.offsetWidth || el.offsetHeight || el.getClientRects().length );
	const norm = ( s ) => String( s || '' ).toLowerCase().replace( /[^a-z0-9]/g, '' );
	const commonPrefix = ( a, b ) => {
		let i = 0;
		while ( i < a.length && i < b.length && a[ i ] === b[ i ] ) {
			i++;
		}
		return i;
	};
	const isPickupName = ( el ) => [ el.name, el.id ].some( ( v ) => v && pickupPattern.test( v ) && ! notPickup.test( v ) );
	const empty = ( el ) => '' === String( $( el ).val() || '' ).trim();
	// Shown as far as the rate's own markup goes (the step itself may be hidden: placing the order
	// from the payment step still checks the shipping step's picker).
	const shownIn = ( el, root ) => {
		for ( let node = el; node && node !== root; node = node.parentElement ) {
			if ( node.hidden || 'none' === window.getComputedStyle( node ).display || 'hidden' === window.getComputedStyle( node ).visibility ) {
				return false;
			}
		}
		return true;
	};

	/* ------------------------------------------------------------------ pickup points */

	/**
	 * The chosen rates whose pickup point is missing.
	 *
	 * @return {Array<{li: Element, field: Element}>}
	 */
	function pickupProblems() {
		const problems = [];
		$form.find( '.acw-shipping-methods input.shipping_method' ).filter( function () {
			return 'hidden' === this.type || this.checked;
		} ).each( function () {
			const radio = this;
			const $li = $( radio ).closest( 'li' );
			if ( ! $li.length ) {
				return;
			}
			let bad = null;

			// Fields the plugin marks as required and the customer can see.
			$li.find( 'input, select, textarea' ).not( '.shipping_method' ).each( function () {
				if ( bad || this.disabled || 'hidden' === this.type || /^(button|submit|reset|image)$/.test( this.type ) || ! shownIn( this, $li.get( 0 ) ) ) {
					return;
				}
				const required = this.required || 'true' === this.getAttribute( 'aria-required' ) || $( this ).closest( '.validate-required' ).length > 0;
				if ( ! required ) {
					return;
				}
				if ( 'checkbox' === this.type ) {
					bad = this.checked ? null : this;
				} else if ( 'radio' === this.type ) {
					const name = this.name;
					bad = $li.find( 'input[type="radio"]' ).filter( ( i, el ) => el.name === name && el.checked ).length ? null : this;
				} else if ( empty( this ) ) {
					bad = this;
				}
			} );

			// A hidden pickup-point id filled by the plugin's own picker (map, popup): under the rate,
			// or elsewhere in the form when its name starts like the shipping method's id.
			if ( ! bad ) {
				const method = norm( String( radio.value ).split( ':' )[ 0 ] );
				let hidden = $li.find( 'input[type="hidden"]' ).not( '.shipping_method' ).filter( ( i, el ) => isPickupName( el ) ).get();
				if ( ! hidden.length && method.length >= 3 ) {
					hidden = $form.find( 'input[type="hidden"]' ).filter( ( i, el ) => ! $( el ).closest( '.acw-shipping-methods li' ).length && isPickupName( el ) && commonPrefix( method, norm( el.name || el.id ) ) >= 3 ).get();
				}
				if ( hidden.length && hidden.every( empty ) ) {
					bad = $li.find( '[data-acw-extra] button, [data-acw-extra] a, [data-acw-extra] select' ).filter( ( i, el ) => isVisible( el ) ).get( 0 ) || hidden[ 0 ];
				}
			}

			if ( bad ) {
				problems.push( { li: $li.get( 0 ), field: bad } );
			}
		} );

		// Pickup and delivery UIs moved under the shipping methods from other hooks (Hooks.php):
		// their required fields, and their hidden pickup ids named like the chosen method.
		const methods = $form.find( '.acw-shipping-methods input.shipping_method' ).filter( ( i, el ) => 'hidden' === el.type || el.checked ).map( ( i, el ) => norm( String( el.value ).split( ':' )[ 0 ] ) ).get();
		$form.find( '[data-acw-relocated]' ).each( function () {
			const box = this;
			if ( box.hidden || ! isVisible( box ) ) {
				return;
			}
			let bad = null;
			$( box ).find( 'input, select, textarea' ).each( function () {
				if ( bad || this.disabled || /^(hidden|button|submit|reset|image)$/.test( this.type ) || ! shownIn( this, box ) ) {
					return;
				}
				const required = this.required || 'true' === this.getAttribute( 'aria-required' ) || $( this ).closest( '.validate-required' ).length > 0;
				if ( ! required ) {
					return;
				}
				if ( 'checkbox' === this.type ) {
					bad = this.checked ? null : this;
				} else if ( 'radio' === this.type ) {
					const name = this.name;
					bad = $( box ).find( 'input[type="radio"]' ).filter( ( i, el ) => el.name === name && el.checked ).length ? null : this;
				} else if ( empty( this ) ) {
					bad = this;
				}
			} );
			if ( ! bad ) {
				const hidden = $( box ).find( 'input[type="hidden"]' ).filter( ( i, el ) => isPickupName( el ) && methods.some( ( m ) => m.length >= 3 && commonPrefix( m, norm( el.name || el.id ) ) >= 3 ) ).get();
				if ( hidden.length && hidden.every( empty ) ) {
					bad = $( box ).find( 'button, a, select' ).filter( ( i, el ) => isVisible( el ) ).get( 0 ) || hidden[ 0 ];
				}
			}
			if ( bad ) {
				problems.push( { li: box, field: bad } );
			}
		} );
		return problems;
	}

	function markProblems( problems ) {
		$form.find( '.acw-pickup-missing' ).removeClass( 'acw-pickup-missing' );
		problems.forEach( ( p ) => {
			$( p.li ).addClass( 'acw-pickup-missing' );
			if ( 'hidden' !== p.field.type && $( p.field ).is( 'input, select, textarea' ) ) {
				$( p.field ).attr( 'aria-invalid', 'true' );
			}
		} );
	}

	function focusProblem( problems ) {
		const field = problems[ 0 ] && problems[ 0 ].field;
		const target = field && 'hidden' !== field.type && isVisible( field ) ? field : problems[ 0 ] && problems[ 0 ].li;
		if ( target && target.scrollIntoView ) {
			target.scrollIntoView( { block: 'center', behavior: 'smooth' } );
			if ( target === field && field.focus ) {
				field.focus( { preventScroll: true } );
			}
		}
	}

	// Leaving the shipping step: checkout.js asks every listener before moving on.
	$body.on( 'aiolos_validate_step', function ( e, step, state ) {
		if ( 'shipping' !== step || ! state || 'object' !== typeof state ) {
			return;
		}
		const problems = pickupProblems();
		if ( ! problems.length ) {
			return;
		}
		state.ok = false;
		state.valid = false;
		if ( ! state.message ) {
			state.message = i18n.pickup || '';
		}
		// Marked only when the customer is on that step (or one page): checks made while restoring
		// the step on load are silent.
		const onStep = $form.find( '.acw-step[data-step="shipping"]' ).is( '.is-active' ) || 'onepage' === ( window.aiolosCheckout && window.aiolosCheckout.layout );
		if ( ! state.silent && onStep ) {
			markProblems( problems );
			focusProblem( problems );
		}
	} );

	// Clear the mark once something is chosen.
	$( document ).on( 'change input', '.acw-shipping-methods li [data-acw-extra] :input', function () {
		const $li = $( this ).closest( 'li' );
		$( this ).removeAttr( 'aria-invalid' );
		if ( ! pickupProblems().some( ( p ) => p.li === $li.get( 0 ) ) ) {
			$li.removeClass( 'acw-pickup-missing' );
		}
	} );

	/* ------------------------------------------------------------------ before the order is sent */

	// Fields printed outside the form, in the summary (WooCommerce Subscriptions' recurring
	// shipping, add-ons hooked on the review table) or shipping choices anywhere, go with every
	// update and with the order as hidden copies. Names already in the form, our own controls and
	// order bumps (which save by their own AJAX) are left alone.
	function mirrorOutside() {
		$form.find( '.acw-compat-mirror' ).remove();
		const inside = new Set( $form.find( '[name]' ).map( ( i, el ) => el.name ).get() );
		const added = new Set();
		$( '.acw-aside, .acw-summary' ).find( 'input[name], select[name], textarea[name]' ).add( 'select[name^="shipping_method"], input[name^="shipping_method"]' ).each( function () {
			if ( ! this.name || this.disabled || $form.has( this ).length || inside.has( this.name ) ) {
				return;
			}
			if ( /^(button|submit|reset|image|file)$/.test( this.type ) || $( this ).closest( '[data-acw-no-mirror], [data-acw-coupon], .acw-item__edit, .acwp-bump' ).length ) {
				return;
			}
			if ( ( 'radio' === this.type || 'checkbox' === this.type ) && ! this.checked ) {
				return;
			}
			const values = Array.isArray( $( this ).val() ) ? $( this ).val() : [ $( this ).val() ];
			const key = this.name + '=' + values.join( ',' );
			if ( added.has( key ) || ( added.has( this.name ) && ! /\[\]$/.test( this.name ) && 'checkbox' !== this.type ) ) {
				return;
			}
			added.add( key );
			added.add( this.name );
			values.forEach( ( value ) => {
				$( '<input type="hidden" class="acw-compat-mirror">' ).attr( 'name', this.name ).val( null === value ? '' : value ).appendTo( $form );
			} );
		} );
	}
	// WooCommerce reads the form 5 ms after "update_checkout": copied before that.
	$body.on( 'update_checkout', mirrorOutside );

	// Never returns true: jQuery keeps the last returned value, which would undo another
	// handler's false.
	$form.on( 'checkout_place_order', function () {
		mirrorOutside();
		if ( ! $form.find( '.acw-shipping-methods' ).length ) {
			return undefined;
		}
		const problems = pickupProblems();
		if ( ! problems.length ) {
			return undefined;
		}
		const $back = $form.find( '[data-acw-goto="shipping"]' ).filter( ( i, el ) => isVisible( el ) ).first();
		if ( $back.length ) {
			$back.trigger( 'click' );
		}
		const $step = $form.find( '.acw-step[data-step="shipping"]' );
		const $target = $step.length ? $step : $form;
		$target.find( '.acw-step-notice' ).remove();
		$( '<div class="acw-notice acw-notice--error acw-step-notice" role="alert"></div>' ).text( i18n.pickup || '' ).prependTo( $target );
		markProblems( problems );
		focusProblem( problems );
		return false;
	} );

	/* ------------------------------------------------------------------ inserted next to a rate */

	const OUR_CHILDREN = 'input.shipping_method, label.acw-option__label, [data-acw-extra], script, style, template, noscript';
	const MOVABLE_IN_LABEL = 'button, a.button, select, input:not([type="hidden"]), textarea, iframe, div, section, fieldset, table, ul, ol, p';

	function moveInto( node, extra ) {
		// Plugins that check "is my button there?" by id must not end up with two.
		if ( node.id ) {
			$( extra ).children().filter( ( i, el ) => el !== node && el.id === node.id ).remove();
		} else if ( node.className ) {
			$( extra ).children( '[data-acw-moved]' ).filter( ( i, el ) => el !== node && el.tagName === node.tagName && el.className === node.className && el.textContent === node.textContent ).remove();
		}
		node.setAttribute( 'data-acw-moved', '' );
		extra.appendChild( node );
		extra.hidden = false;
	}

	function sweep() {
		$form.find( '.acw-shipping-methods li' ).each( function () {
			const li = this;
			const extra = $( li ).children( '[data-acw-extra]' ).get( 0 );
			if ( ! extra ) {
				return;
			}
			$( li ).children().not( OUR_CHILDREN ).each( function () {
				moveInto( this, extra );
			} );
			$( li ).children( 'label' ).children().each( function () {
				if ( ! /(^|\s)acw-/.test( this.className || '' ) && $( this ).is( MOVABLE_IN_LABEL ) ) {
					moveInto( this, extra );
				}
			} );
		} );
		// Inserted between the rates (not valid in a list): under the chosen rate.
		$form.find( '.acw-shipping-methods ul' ).each( function () {
			const $list = $( this );
			$list.children().not( 'li, script, style, template' ).each( function () {
				const $li = $list.find( 'input.shipping_method:checked' ).closest( 'li' );
				const extra = ( $li.length ? $li : $list.children( 'li' ).first() ).children( '[data-acw-extra]' ).get( 0 );
				if ( extra ) {
					moveInto( this, extra );
				}
			} );
		} );
	}

	const scope = $form.find( '.acw-step[data-step="shipping"]' ).get( 0 ) || $form.find( '.acw-shipping-methods' ).parent().get( 0 );
	if ( scope && 'MutationObserver' in window ) {
		let queued = false;
		new window.MutationObserver( function ( records ) {
			const relevant = records.some( ( r ) => r.addedNodes.length && ! $( r.target ).closest( '[data-acw-extra]' ).length );
			if ( ! relevant || queued ) {
				return;
			}
			queued = true;
			window.requestAnimationFrame( function () {
				queued = false;
				sweep();
			} );
		} ).observe( scope, { childList: true, subtree: true } );
	}
	sweep();
	$body.on( 'updated_checkout', sweep );

	/* ------------------------------------------------------------------ lazy loading */

	// Themes and optimizers that rewrite <img src> to data-src rely on their own script, which may
	// not run here: the real source is put back on our images.
	const PLACEHOLDER = /^data:|placeholder|lazy|blank\.(gif|png)|spacer/i;
	function restoreLazyImages() {
		$( '[class^="acw-"] img, [class*=" acw-"] img' ).each( function () {
			const src = this.getAttribute( 'src' ) || '';
			const real = this.getAttribute( 'data-src' ) || this.getAttribute( 'data-lazy-src' ) || this.getAttribute( 'data-original' ) || '';
			if ( real && real !== src && ( '' === src || PLACEHOLDER.test( src ) ) ) {
				this.setAttribute( 'src', real );
			}
			const set = this.getAttribute( 'data-srcset' ) || this.getAttribute( 'data-lazy-srcset' ) || '';
			if ( set && ! this.getAttribute( 'srcset' ) ) {
				this.setAttribute( 'srcset', set );
			}
			const sizes = this.getAttribute( 'data-sizes' ) || this.getAttribute( 'data-lazy-sizes' ) || '';
			if ( sizes && 'auto' !== sizes && ! this.getAttribute( 'sizes' ) ) {
				this.setAttribute( 'sizes', sizes );
			}
		} );
	}
	restoreLazyImages();
	$body.on( 'updated_checkout', restoreLazyImages );

	/* ------------------------------------------------------------------ express buttons above the form */

	// Wallet buttons printed on "woocommerce_before_checkout_form" (between the markers of
	// Express.php) join our express area; notices, the login and coupon forms stay. Separators
	// ("— or —") of those gateways are dropped: the express area has its own.
	const WALLET = 'iframe, [id*="payment-request"], [class*="payment-request"], [id*="express"], [class*="express"], [id*="wallet"], [class*="wallet"], [id*="apple-pay"], [class*="apple-pay"], [id*="google-pay"], [class*="google-pay"], [id*="gpay"], [class*="gpay"]';
	const NOT_WALLET = '.woocommerce-notices-wrapper, .woocommerce-form-login, .woocommerce-form-login-toggle, .checkout_coupon, .woocommerce-form-coupon-toggle, .woocommerce-error, .woocommerce-message, .woocommerce-info, form, [data-acw-express]';
	function collectWallets() {
		const start = document.querySelector( '[data-acw-bcf-start]' );
		const end = document.querySelector( '[data-acw-bcf-end]' );
		const buttons = document.querySelector( '[data-acw-express-buttons]' );
		if ( ! start || ! end || ! buttons || start.parentNode !== end.parentNode ) {
			return;
		}
		let node = start.nextSibling;
		while ( node && node !== end ) {
			const next = node.nextSibling;
			if ( 1 === node.nodeType && ! $( node ).is( NOT_WALLET ) ) {
				const label = String( node.id || '' ) + ' ' + String( 'string' === typeof node.className ? node.className : '' );
				if ( /separator|(^|[\s_-])or([\s_-]|$)/i.test( label ) ) {
					node.hidden = true;
				} else if ( $( node ).is( WALLET ) || $( node ).find( WALLET ).length ) {
					buttons.appendChild( node );
				}
			}
			node = next;
		}
		// checkout.js watches the area and shows it once a gateway has rendered a button.
	}
	collectWallets();

	/* ------------------------------------------------------------------ shims' extras */

	// Enter in another plugin's code box (inside the checkout form) applies the code instead of
	// placing the order.
	$.each( settings.enterApply || {}, function ( input, button ) {
		$( document ).on( 'keydown', input, function ( e ) {
			if ( 'Enter' !== e.key ) {
				return;
			}
			e.preventDefault();
			$( button ).filter( ( i, el ) => isVisible( el ) ).first().trigger( 'click' );
		} );
	} );

	// Plugins that change totals by their own AJAX and only reload the cart page.
	const refreshOn = ( settings.refreshOnAjax || [] ).map( String ).filter( Boolean );
	if ( refreshOn.length ) {
		$( document ).ajaxComplete( function ( e, xhr, options ) {
			const data = options && 'string' === typeof options.data ? options.data : '';
			const url = options && options.url ? String( options.url ) : '';
			if ( refreshOn.some( ( action ) => -1 !== data.indexOf( 'action=' + action ) || -1 !== url.indexOf( 'wc-ajax=' + action ) ) ) {
				$body.trigger( 'update_checkout' );
			}
		} );
	}

	// The stand-in for WooCommerce's coupon form: what other plugins submit through it goes to our
	// discount field, or straight to WooCommerce when that field is off.
	if ( settings.couponProxy ) {
		const $proxy = $( 'form.acw-coupon-proxy' );
		$proxy.off( 'submit' ).on( 'submit', function ( e ) {
			e.preventDefault();
			e.stopImmediatePropagation();
			const $input = $( this ).find( '[name="coupon_code"]' );
			const code = String( $input.val() || '' ).trim();
			$input.val( '' );
			if ( ! code ) {
				return false;
			}
			const $field = $( '#acw-coupon-code' );
			const $apply = $( '[data-acw-apply-coupon]' ).first();
			if ( $field.length && $apply.length ) {
				$field.val( code );
				$apply.trigger( 'click' );
				return false;
			}
			const params = window.wc_checkout_params;
			if ( ! params || ! params.wc_ajax_url ) {
				return false;
			}
			$.post( String( params.wc_ajax_url ).replace( '%%endpoint%%', 'apply_coupon' ), {
				security: params.apply_coupon_nonce,
				coupon_code: code,
				billing_email: $form.find( 'input[name="billing_email"]' ).val(),
			} ).always( function ( response ) {
				$form.find( '.acw-compat-coupon-notice' ).remove();
				if ( 'string' === typeof response && response.trim() ) {
					$( '<div class="acw-compat-coupon-notice" role="status"></div>' ).html( response ).prependTo( $form.find( '.acw-step.is-active' ).first().length ? $form.find( '.acw-step.is-active' ).first() : $form );
				}
				$body.trigger( 'applied_coupon_in_checkout', [ code ] );
				$body.trigger( 'update_checkout', { update_shipping_method: false } );
			} );
			return false;
		} );
	}
}( window.jQuery, window.aiolosCompat ) );

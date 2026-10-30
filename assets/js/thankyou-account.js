/**
 * Aiolos Checkout: "Save your details for next time" on the thank-you page (window.aiolosTyAccount).
 */
( function ( settings ) {
	'use strict';

	const box = document.querySelector( '[data-acw-ty-account]' );
	if ( ! box || ! settings ) {
		return;
	}
	const form = box.querySelector( 'form' );
	const message = box.querySelector( '.acw-ty-account__message' );
	const button = form.querySelector( 'button[type="submit"]' );

	function say( text, tone ) {
		message.textContent = text;
		message.className = 'acw-ty-account__message' + ( tone ? ' is-' + tone : '' );
	}

	form.addEventListener( 'submit', ( e ) => {
		e.preventDefault();
		const password = form.querySelector( '[name="password"]' );
		if ( password.value.length < 8 ) {
			say( password.validationMessage || settings.error, 'error' );
			password.focus();
			return;
		}
		button.disabled = true;
		fetch( settings.url, { method: 'POST', body: new FormData( form ), credentials: 'same-origin' } )
			.then( ( response ) => response.json() )
			.then( ( response ) => {
				const data = ( response && response.data ) || {};
				if ( ! response || ! response.success ) {
					say( data.message || settings.error, 'error' );
					button.disabled = false;
					return;
				}
				form.querySelector( '.acw-ty-account__row' ).remove();
				form.querySelector( '.acw-ty-account__label' ).remove();
				say( data.message, 'success' );
				if ( data.link ) {
					const link = document.createElement( 'a' );
					link.href = data.link;
					link.className = 'acw-ty__button acw-ty__button--ghost';
					link.textContent = data.linkText;
					message.after( link );
				}
			} )
			.catch( () => {
				say( settings.error, 'error' );
				button.disabled = false;
			} );
	} );
}( window.aiolosTyAccount ) );

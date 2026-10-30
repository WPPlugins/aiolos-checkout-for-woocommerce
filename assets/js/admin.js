/**
 * Aiolos Checkout settings screen: color pickers, the logo chooser and the Design preview.
 */
( function ( $, settings ) {
	'use strict';

	// Design settings → the preview's custom properties (as Checkout::css_variables()).
	const VARS = {
		color_primary: '--acw-primary',
		color_button_text: '--acw-btn-text',
		color_text: '--acw-text',
		color_muted: '--acw-muted',
		color_success: '--acw-success',
		color_bg: '--acw-bg',
		color_header_bg: '--acw-header-bg',
		color_surface: '--acw-surface',
		color_field: '--acw-field',
		color_border: '--acw-border',
		radius: '--acw-radius',
		logo_height: '--acw-logo-h',
	};

	function field( key ) {
		return $( '[name="acw[' + key + ']"]' ).not( '[type="hidden"]' );
	}

	// As Checkout::is_dark().
	function isDark( hex ) {
		let h = hex.replace( '#', '' );
		if ( 3 === h.length ) {
			h = h.replace( /./g, '$&$&' );
		}
		if ( ! /^[0-9a-f]{6}$/i.test( h ) ) {
			return false;
		}
		const [ r, g, b ] = [ 0, 2, 4 ].map( ( i ) => parseInt( h.substr( i, 2 ), 16 ) );
		return ( 0.299 * r + 0.587 * g + 0.114 * b ) / 255 < 0.5;
	}

	function redraw() {
		const preview = document.querySelector( '[data-acw-preview]' );
		if ( ! preview ) {
			return;
		}
		Object.keys( VARS ).forEach( ( key ) => {
			const $input = field( key );
			if ( ! $input.length ) {
				return;
			}
			let value = String( $input.val() || '' ).trim();
			if ( 'radius' === key || 'logo_height' === key ) {
				value = value === '' ? '' : parseInt( value, 10 ) + 'px';
			}
			if ( value ) {
				preview.style.setProperty( VARS[ key ], value );
			}
		} );
		const header = String( field( 'color_header_bg' ).val() || '' );
		preview.style.setProperty( '--acw-header-text', isDark( header ) ? '#ffffff' : String( field( 'color_text' ).val() || '#111827' ) );
		const font = field( 'font' ).val();
		if ( 'theme' === font ) {
			preview.style.setProperty( '--acw-font', 'inherit' );
		} else if ( 'system' === font ) {
			preview.style.removeProperty( '--acw-font' );
		}
		$( preview ).find( '.acw-preview__page' ).toggleClass( 'is-center', 'center' === field( 'logo_align' ).val() );
		$( document ).trigger( 'acw:preview', [ preview ] );
	}
	settings.redraw = redraw;

	$( function () {
		$( '.acw-color' ).wpColorPicker( {
			change: () => window.setTimeout( redraw ),
			clear: () => window.setTimeout( redraw ),
		} );
		$( document ).on( 'input change', '.acw-admin__panel--design input, .acw-admin__panel--design select', redraw );
		redraw();

		$( document ).on( 'click', '[data-acw-image-choose]', function ( e ) {
			e.preventDefault();
			const $box = $( this ).closest( '[data-acw-image]' );
			const frame = window.wp.media( {
				title: settings.chooseLogo,
				button: { text: settings.useImage },
				library: { type: 'image' },
				multiple: false,
			} );
			frame.on( 'select', () => {
				const image = frame.state().get( 'selection' ).first().toJSON();
				const url = image.sizes && image.sizes.medium ? image.sizes.medium.url : image.url;
				$box.find( 'input[type="hidden"]' ).val( image.id );
				$box.find( '.acw-image__preview' ).attr( 'src', url ).prop( 'hidden', false );
				$box.find( '[data-acw-image-remove]' ).prop( 'hidden', false );
				if ( $box.find( '[name="acw[logo_id]"]' ).length ) {
					$( '[data-acw-preview-logo]' ).empty().append( $( '<img class="acw-logo__img" alt="">' ).attr( 'src', url ) );
				}
			} );
			frame.open();
		} );

		$( document ).on( 'click', '[data-acw-image-remove]', function ( e ) {
			e.preventDefault();
			const $box = $( this ).closest( '[data-acw-image]' );
			$box.find( 'input[type="hidden"]' ).val( '0' );
			$box.find( '.acw-image__preview' ).attr( 'src', '' ).prop( 'hidden', true );
			$( this ).prop( 'hidden', true );
			if ( $box.find( '[name="acw[logo_id]"]' ).length && settings.siteLogo ) {
				$( '[data-acw-preview-logo]' ).html( settings.siteLogo );
			}
		} );

		// News notices: dismissed for this user.
		$( document ).on( 'click', '[data-acw-notice] .acw-remote-notice__close', function () {
			const $box = $( this ).closest( '[data-acw-notice]' );
			$.post( settings.ajaxUrl, { action: 'aiolos_dismiss_notice', id: $box.attr( 'data-acw-notice' ), _wpnonce: $box.attr( 'data-nonce' ) } );
			$box.remove();
		} );

		// Unsaved changes: said in the save bar, and asked about before leaving the page.
		const $form = $( '[data-acw-settings]' );
		if ( $form.length ) {
			const saved = $form.serialize();
			let dirty = false;
			let timer = null;
			const check = () => {
				dirty = $form.serialize() !== saved;
				$( '[data-acw-savebar]' ).toggleClass( 'is-dirty', dirty );
				$( '[data-acw-dirty-note]' ).prop( 'hidden', ! dirty );
			};
			// Pickers and the media frame set values without events of their own: look after any action.
			$( document ).on( 'input change click keyup', () => {
				window.clearTimeout( timer );
				timer = window.setTimeout( check, 250 );
			} );
			$form.on( 'submit', () => {
				dirty = false;
			} );
			window.addEventListener( 'beforeunload', ( e ) => {
				if ( dirty ) {
					e.preventDefault();
					e.returnValue = '';
				}
			} );
		}
	} );
}( jQuery, window.aiolosAdmin || {} ) );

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

	const i18n = settings.i18n || {};

	// Lower case without accents, so "λογοτυπο" finds "Λογότυπο" and "cafe" finds "café".
	function fold( text ) {
		return String( text || '' ).normalize( 'NFD' ).replace( /[̀-ͯ]/g, '' ).toLowerCase();
	}

	// Settings search: every tab's fields (from Admin::search_index()), best matches first.
	function initSearch() {
		const box = document.querySelector( '[data-acw-search]' );
		const index = Array.isArray( settings.search ) ? settings.search : [];
		if ( ! box || ! index.length ) {
			return;
		}
		const input = box.querySelector( 'input' );
		const list = box.querySelector( '.acw-search__results' );
		const status = box.querySelector( '[data-acw-search-status]' );
		const items = index.map( ( item ) => ( {
			item,
			label: fold( item.label ),
			all: fold( [ item.label, item.section, item.tabLabel, item.text ].join( ' ' ) ),
		} ) );
		let active = -1;

		const close = () => {
			list.hidden = true;
			list.textContent = '';
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
			active = -1;
		};
		const highlight = ( n ) => {
			const options = list.querySelectorAll( '[role="option"]' );
			if ( ! options.length ) {
				return;
			}
			active = ( n + options.length ) % options.length;
			options.forEach( ( option, i ) => option.setAttribute( 'aria-selected', i === active ? 'true' : 'false' ) );
			input.setAttribute( 'aria-activedescendant', options[ active ].id );
			options[ active ].scrollIntoView( { block: 'nearest' } );
		};
		const search = () => {
			const words = fold( input.value ).split( /\s+/ ).filter( Boolean );
			if ( ! words.length ) {
				close();
				status.textContent = '';
				return;
			}
			const found = items
				.filter( ( entry ) => words.every( ( word ) => entry.all.includes( word ) ) )
				.map( ( entry ) => {
					// In the name beats in the description; a name that starts with it beats both.
					let score = words.every( ( word ) => entry.label.includes( word ) ) ? 2 : 0;
					score += entry.label.startsWith( words[ 0 ] ) ? 1 : 0;
					score += entry.item.section ? 0 : 0.5;
					return { entry, score };
				} )
				.sort( ( a, b ) => b.score - a.score )
				.slice( 0, 12 );

			list.textContent = '';
			active = -1;
			if ( ! found.length ) {
				const empty = document.createElement( 'li' );
				empty.className = 'acw-search__empty';
				empty.textContent = i18n.noResults || '';
				list.appendChild( empty );
			}
			found.forEach( ( { entry }, i ) => {
				const li = document.createElement( 'li' );
				li.setAttribute( 'role', 'option' );
				li.id = 'acw-search-option-' + i;
				const link = document.createElement( 'a' );
				link.href = entry.item.url;
				link.tabIndex = -1;
				const title = document.createElement( 'span' );
				title.className = 'acw-search__label';
				title.textContent = entry.item.label;
				const where = document.createElement( 'span' );
				where.className = 'acw-search__where';
				where.textContent = entry.item.section ? entry.item.tabLabel + ' › ' + entry.item.section : entry.item.tabLabel;
				link.append( title, where );
				li.appendChild( link );
				list.appendChild( li );
			} );
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			status.textContent = found.length ? String( i18n.results || '%d' ).replace( '%d', String( found.length ) ) : ( i18n.noResults || '' );
		};

		input.addEventListener( 'input', search );
		input.addEventListener( 'focus', () => {
			if ( input.value ) {
				search();
			}
		} );
		input.addEventListener( 'keydown', ( e ) => {
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				if ( list.hidden ) {
					search();
				}
				highlight( active + ( 'ArrowDown' === e.key ? 1 : -1 ) );
			} else if ( 'Enter' === e.key ) {
				const options = list.querySelectorAll( '[role="option"] a' );
				if ( options.length ) {
					e.preventDefault();
					window.location.href = options[ Math.max( 0, active ) ].href;
				}
			} else if ( 'Escape' === e.key ) {
				input.value = '';
				close();
			}
		} );
		// A result on the page shown now: the address changes only by its hash, so jump by hand.
		list.addEventListener( 'click', ( e ) => {
			const link = e.target.closest( 'a' );
			if ( link && link.pathname === window.location.pathname && link.search === window.location.search && link.hash ) {
				e.preventDefault();
				window.history.replaceState( null, '', link.hash );
				close();
				showRow();
			}
		} );
		document.addEventListener( 'click', ( e ) => {
			if ( ! box.contains( e.target ) ) {
				close();
			}
		} );
		// "/" jumps to the search, as on many admin screens (not while typing in a field).
		document.addEventListener( 'keydown', ( e ) => {
			if ( '/' === e.key && ! e.ctrlKey && ! e.metaKey && ! e.altKey && ! /^(input|textarea|select)$/i.test( e.target.tagName ) && ! e.target.isContentEditable ) {
				e.preventDefault();
				input.focus();
			}
		} );
	}

	// The setting a search result points to: scrolled to, highlighted and focused.
	function showRow() {
		const id = decodeURIComponent( window.location.hash.slice( 1 ) );
		if ( 0 !== id.indexOf( 'acw-row-' ) ) {
			return;
		}
		const row = document.getElementById( id );
		if ( ! row ) {
			return;
		}
		row.classList.remove( 'is-found' );
		// Restart the highlight's animation.
		void row.offsetWidth;
		row.classList.add( 'is-found' );
		row.scrollIntoView( { block: 'center' } );
		const control = row.querySelector( 'input:not([type="hidden"]), select, textarea, button' );
		if ( control ) {
			control.focus( { preventScroll: true } );
		}
	}

	// Copy buttons (system information).
	function copy( button ) {
		const target = document.querySelector( button.getAttribute( 'data-acw-copy' ) );
		const note = button.parentNode.querySelector( '[data-acw-copied]' );
		if ( ! target ) {
			return;
		}
		const done = ( ok ) => {
			if ( note ) {
				note.textContent = ok ? i18n.copied || '' : i18n.copyFailed || '';
			}
			if ( ! ok ) {
				target.focus();
				target.select();
			}
		};
		if ( navigator.clipboard && window.isSecureContext ) {
			navigator.clipboard.writeText( target.value ).then( () => done( true ), () => done( false ) );
			return;
		}
		target.focus();
		target.select();
		let ok = false;
		try {
			ok = document.execCommand( 'copy' );
		} catch ( err ) {
			ok = false;
		}
		done( ok );
	}

	$( function () {
		$( '.acw-color' ).wpColorPicker( {
			change: () => window.setTimeout( redraw ),
			clear: () => window.setTimeout( redraw ),
		} );
		$( document ).on( 'input change', '.acw-admin__panel--design input, .acw-admin__panel--design select', redraw );
		redraw();
		initSearch();
		showRow();
		window.addEventListener( 'hashchange', showRow );

		$( document ).on( 'click', '[data-acw-copy]', function ( e ) {
			e.preventDefault();
			copy( this );
		} );

		// Resets and imports replace settings: asked first.
		$( document ).on( 'click', '[data-acw-reset-tab]', function ( e ) {
			const text = String( i18n.confirmReset || '' ).replace( '%s', this.getAttribute( 'data-acw-reset-tab' ) || '' );
			if ( text && ! window.confirm( text ) ) {
				e.preventDefault();
			}
		} );
		$( document ).on( 'submit', '[data-acw-import]', function ( e ) {
			if ( i18n.confirmImport && ! window.confirm( i18n.confirmImport ) ) {
				e.preventDefault();
			}
		} );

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
			// "Reset to defaults" leaves the page on purpose: no question about unsaved changes.
			$( '[data-acw-reset]' ).on( 'submit', () => {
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

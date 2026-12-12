/**
 * Saved shops in the Where to buy editor: a link pasted for a saved shop's website gets the shop's name (and its
 * currency and button text when those are empty) and the merchant's tracking tag. A link with another value of the
 * tag gets a note and a "Use your saved tag" button. Only what the merchant changes is touched: rows already saved
 * keep their links as they are.
 *
 * @version 2.7.0
 * @since   2.7.0
 */
( function () {
	'use strict';

	var cfg, t, shops = {};

	function sprintf( format ) {
		var args = Array.prototype.slice.call( arguments, 1 ),
			next = 0;
		return String( format ).replace( /%(?:(\d+)\$)?([sd])/g, function ( match, position ) {
			var value = position ? args[ parseInt( position, 10 ) - 1 ] : args[ next++ ];
			return ( undefined === value ? '' : String( value ) );
		} );
	}

	// Same as Alg_WC_AEP_Saved_Shops::normalize_domain() for a link.
	function domainOf( url ) {
		var match = /^https?:\/\/(?:[^\/?#@]*@)?([^\/?#:]+)/i.exec( String( url ).trim() ),
			host = match ? match[ 1 ].toLowerCase() : '';
		return ( 0 === host.indexOf( 'www.' ) ? host.slice( 4 ) : host );
	}

	function split( url ) {
		var hash = url.indexOf( '#' ),
			fragment = '',
			query = '',
			q;
		if ( -1 !== hash ) {
			fragment = url.slice( hash );
			url = url.slice( 0, hash );
		}
		q = url.indexOf( '?' );
		if ( -1 !== q ) {
			query = url.slice( q + 1 );
			url = url.slice( 0, q );
		}
		return { base: url, query: query, fragment: fragment };
	}

	function decode( text ) {
		try {
			return decodeURIComponent( String( text ).replace( /\+/g, ' ' ) );
		} catch ( e ) {
			return String( text );
		}
	}

	// Same as Alg_WC_AEP_Saved_Shops::get_param().
	function getParam( url, name ) {
		var parts = split( url );
		if ( ! parts.query ) {
			return [];
		}
		return parts.query.split( '&' ).filter( function ( pair ) {
			return decode( pair.split( '=' )[ 0 ] ) === name;
		} ).map( function ( pair ) {
			var at = pair.indexOf( '=' );
			return -1 === at ? '' : decode( pair.slice( at + 1 ) );
		} );
	}

	function addParam( url, name, value ) {
		var parts = split( url );
		return parts.base + '?' + ( parts.query ? parts.query + '&' : '' ) + encodeURIComponent( name ) + '=' + encodeURIComponent( value ) + parts.fragment;
	}

	// Same as Alg_WC_AEP_Saved_Shops::replace_param(): every value of the tag becomes the saved one.
	function setParam( url, name, value ) {
		var parts = split( url );
		return parts.base + '?' + parts.query.split( '&' ).map( function ( pair ) {
			return decode( pair.split( '=' )[ 0 ] ) === name ? pair.split( '=' )[ 0 ] + '=' + encodeURIComponent( value ) : pair;
		} ).join( '&' ) + parts.fragment;
	}

	function tagText( shop, value ) {
		return shop.tag_name + '=' + ( undefined === value ? shop.tag_value : value );
	}

	function field( row, key ) {
		return row.querySelector( '[data-field="' + key + '"]' );
	}

	function note( row, type, text, action ) {
		var box = row.querySelector( '[data-saved-shop-note]' ),
			span, button;
		if ( ! box ) {
			box = document.createElement( 'div' );
			box.setAttribute( 'data-saved-shop-note', '' );
			box.className = 'alg-wc-aep-saved-shop-note';
			box.setAttribute( 'role', 'status' );
			row.appendChild( box );
		}
		box.textContent = '';
		if ( ! text ) {
			return;
		}
		span = document.createElement( 'p' );
		span.className = 'alg-wc-aep-msg is-' + type;
		span.appendChild( document.createTextNode( text ) );
		if ( action ) {
			button = document.createElement( 'button' );
			button.type = 'button';
			button.className = 'btn btn-text btn-sm alg-wc-aep-msg-action';
			button.setAttribute( 'data-saved-shop-action', action );
			button.textContent = t.useSaved;
			span.appendChild( document.createTextNode( ' ' ) );
			span.appendChild( button );
		}
		box.appendChild( span );
	}

	function setValue( input, value ) {
		if ( input && ! String( input.value ).trim() && value ) {
			input.value = value;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			return true;
		}
		return false;
	}

	// The merchant changed a link: name, currency, button text and tag from the saved shop.
	function apply( row ) {
		var url = field( row, 'url' ),
			link = url ? String( url.value ).trim() : '',
			shop = shops[ domainOf( link ) ],
			values, named;
		if ( ! shop ) {
			note( row, '', '' );
			return;
		}
		named = setValue( field( row, 'shop' ), shop.name );
		setValue( field( row, 'currency' ), shop.currency );
		setValue( field( row, 'button_text' ), shop.button_text );
		if ( ! shop.tag_name ) {
			note( row, 'ok', named ? sprintf( t.named, shop.name ) : '' );
		} else {
			values = getParam( link, shop.tag_name );
			if ( ! values.length ) {
				url.value = addParam( link, shop.tag_name, shop.tag_value );
				note( row, 'ok', sprintf( t.added, shop.name, tagText( shop ) ) );
			} else if ( values.some( function ( value ) {
				return value !== shop.tag_value;
			} ) ) {
				note( row, 'warn', sprintf( t.other, tagText( shop, values[ 0 ] ), tagText( shop ) ), 'use-saved' );
			} else {
				note( row, 'ok', named ? sprintf( t.named, shop.name ) : '' );
			}
		}
		if ( window.algWcAepShops ) {
			window.algWcAepShops.update();
		}
	}

	function useSaved( row ) {
		var url = field( row, 'url' ),
			shop = shops[ domainOf( url.value ) ];
		if ( ! shop || ! shop.tag_name ) {
			return;
		}
		url.value = setParam( String( url.value ).trim(), shop.tag_name, shop.tag_value );
		note( row, 'ok', sprintf( t.used, tagText( shop ) ) );
		if ( window.algWcAepShops ) {
			window.algWcAepShops.update();
		}
		url.focus();
	}

	// A saved shop's name picked in an empty row's "Shop name": its currency and button text when those are empty.
	function pickName( row ) {
		var name = String( field( row, 'shop' ).value ).trim().toLowerCase();
		Object.keys( shops ).forEach( function ( domain ) {
			if ( shops[ domain ].name.toLowerCase() === name ) {
				setValue( field( row, 'currency' ), shops[ domain ].currency );
				setValue( field( row, 'button_text' ), shops[ domain ].button_text );
			}
		} );
	}

	function listNames( root ) {
		if ( ! document.getElementById( 'alg-wc-aep-saved-shop-names' ) ) {
			return;
		}
		Array.prototype.slice.call( root.querySelectorAll( '[data-row] [data-field="shop"]' ) ).forEach( function ( input ) {
			input.setAttribute( 'list', 'alg-wc-aep-saved-shop-names' );
		} );
	}

	function init( api ) {
		var root = api && api.root,
			box = root && root.querySelector( '[data-saved-shops]' );
		if ( ! box || root.getAttribute( 'data-saved-shops-ready' ) ) {
			return;
		}
		try {
			cfg = JSON.parse( box.getAttribute( 'data-saved-shops' ) || '{}' );
		} catch ( e ) {
			return;
		}
		t = cfg.i18n || {};
		( cfg.shops || [] ).forEach( function ( shop ) {
			shops[ shop.domain ] = shop;
		} );
		root.setAttribute( 'data-saved-shops-ready', '1' );
		listNames( root );

		root.addEventListener( 'alg-wc-aep-shops-row-added', function () {
			listNames( root );
		} );
		root.addEventListener( 'change', function ( event ) {
			var row = event.target.closest( '[data-row]' ),
				key = event.target.getAttribute( 'data-field' );
			if ( ! row ) {
				return;
			}
			if ( 'url' === key ) {
				apply( row );
			} else if ( 'shop' === key ) {
				pickName( row );
			}
		} );
		root.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( '[data-saved-shop-action]' );
			if ( button && 'use-saved' === button.getAttribute( 'data-saved-shop-action' ) ) {
				useSaved( button.closest( '[data-row]' ) );
			}
		} );
	}

	if ( window.algWcAepShops ) {
		init( window.algWcAepShops );
	}
	document.addEventListener( 'alg-wc-aep-shops-ready', function ( event ) {
		init( event.detail );
	} );
}() );

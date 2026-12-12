/**
 * Where to buy editor (product data tab): add, remove and move shops, checks as you type, live preview.
 *
 * The rows are plain form fields named alg_wc_aep_shops[i][key], so the product form saves them with or without
 * this script. Other scripts can use window.algWcAepShops (addRow, getRows, update) once the document event
 * "alg-wc-aep-shops-ready" fired, and listen to "alg-wc-aep-shops-change" on the editor.
 *
 * Product types listed in the config's noMainTypes have no main shop (the product keeps its own buy button): the
 * editor hides the main shop part (data-main-only), shows data-no-main-only elements, numbers the shops from 1 and
 * previews the product's own button, then the other shops. It follows the product type field as it changes.
 *
 * @version 2.7.0
 * @since   2.7.0
 */
( function () {
	'use strict';

	var root, list, tpl, cfg, t, announcer;

	function all( selector, context ) {
		return Array.prototype.slice.call( ( context || document ).querySelectorAll( selector ) );
	}

	function sprintf( format ) {
		var args = Array.prototype.slice.call( arguments, 1 ),
			next = 0;
		return String( format ).replace( /%(?:(\d+)\$)?([sd])/g, function ( match, position ) {
			var value = position ? args[ parseInt( position, 10 ) - 1 ] : args[ next++ ];
			return ( undefined === value ? '' : String( value ) );
		} );
	}

	function field( row, key ) {
		return row.querySelector( '[data-field="' + key + '"]' );
	}

	function val( row, key ) {
		var input = field( row, key );
		return input ? String( input.value ).trim() : '';
	}

	function rows() {
		return all( '[data-row]', list );
	}

	function hostOf( url ) {
		var match = /^https?:\/\/(?:[^\/?#@]*@)?([^\/?#:]+)/i.exec( String( url ).trim() );
		return match ? match[ 1 ].toLowerCase() : '';
	}

	function domainOf( url ) {
		var host = hostOf( url );
		return ( 0 === host.indexOf( 'www.' ) ? host.slice( 4 ) : host );
	}

	// Same checks as Alg_WC_AEP_Shops::get_link_problem() and clean_url().
	function linkProblem( url ) {
		var host;
		url = String( url ).trim();
		if ( ! url ) {
			return 'empty';
		}
		if ( ! /^https?:\/\//i.test( url ) ) {
			return 'scheme';
		}
		host = hostOf( url );
		if (
			! host ||
			-1 === host.indexOf( '.' ) ||
			/[%\s<>"'\\]/.test( host ) ||
			'.' === host.charAt( 0 ) ||
			'.' === host.charAt( host.length - 1 )
		) {
			return 'link';
		}
		return '';
	}

	// A link the server would complete with https:// (no scheme at all).
	function canAddHttps( url ) {
		url = String( url ).trim();
		return !! url && '/' !== url.charAt( 0 ) && ! /^[a-z][a-z0-9+.\-]*:(?!\d)/i.test( url );
	}

	function isAmazon( url ) {
		var host = domainOf( url );
		return !! host && ( -1 !== [ 'amzn.to', 'amzn.eu', 'amzn.asia', 'amzn.com', 'a.co' ].indexOf( host ) || /(^|\.)amazon\./.test( host ) );
	}

	// Same as Alg_WC_AEP_Shops::clean_price().
	function cleanPrice( raw ) {
		var price = String( raw ),
			comma, dot, decimal = '', sep, pos, integer, fraction = '';
		if ( -1 !== price.indexOf( '-' ) ) {
			return '';
		}
		price = price.replace( /[^0-9.,]/g, '' );
		if ( ! price || ! /\d/.test( price ) ) {
			return '';
		}
		comma = price.lastIndexOf( ',' );
		dot = price.lastIndexOf( '.' );
		if ( -1 !== comma && -1 !== dot ) {
			decimal = comma > dot ? ',' : '.';
		} else if ( -1 !== comma || -1 !== dot ) {
			sep = -1 !== comma ? ',' : '.';
			pos = -1 !== comma ? comma : dot;
			if ( 2 === price.split( sep ).length && ( cfg.price.decimalSep === sep || 3 !== price.length - pos - 1 ) ) {
				decimal = sep;
			}
		}
		integer = price;
		if ( decimal ) {
			pos = price.lastIndexOf( decimal );
			integer = price.slice( 0, pos );
			fraction = price.slice( pos + 1 ).replace( /\D/g, '' );
		}
		integer = integer.replace( /\D/g, '' ).replace( /^0+/, '' ) || '0';
		return integer + ( fraction ? '.' + fraction : '' );
	}

	// Same as wc_price() as plain text.
	function formatPrice( number, currency ) {
		var decimals = parseInt( cfg.price.decimals, 10 ) || 0,
			value = parseFloat( number ),
			parts, amount, symbol;
		if ( isNaN( value ) ) {
			return '';
		}
		parts = value.toFixed( decimals ).split( '.' );
		amount = parts[ 0 ].replace( /\B(?=(\d{3})+(?!\d))/g, cfg.price.thousandSep );
		if ( decimals > 0 ) {
			amount += cfg.price.decimalSep + parts[ 1 ];
		}
		symbol = Object.prototype.hasOwnProperty.call( cfg.currencies, currency ) ? cfg.currencies[ currency ] : currency;
		return sprintf( cfg.price.format, symbol, amount ).trim();
	}

	function formatDate( ymd ) {
		var match = /^(\d{4})-(\d{2})-(\d{2})$/.exec( ymd || '' ),
			year, month, day, check;
		if ( ! match ) {
			return '';
		}
		year = parseInt( match[ 1 ], 10 );
		month = parseInt( match[ 2 ], 10 );
		day = parseInt( match[ 3 ], 10 );
		check = new Date( year, month - 1, day );
		if ( check.getFullYear() !== year || check.getMonth() !== month - 1 || check.getDate() !== day ) {
			return '';
		}
		return String( cfg.dateFormat ).replace( /\\?[djmnMFYy]/g, function ( c ) {
			if ( '\\' === c.charAt( 0 ) ) {
				return c.slice( 1 );
			}
			switch ( c ) {
				case 'd':
					return ( day < 10 ? '0' : '' ) + day;
				case 'j':
					return String( day );
				case 'm':
					return ( month < 10 ? '0' : '' ) + month;
				case 'n':
					return String( month );
				case 'M':
					return cfg.months[ month - 1 ];
				case 'F':
					return cfg.monthsFull[ month - 1 ];
				case 'Y':
					return String( year );
				case 'y':
					return String( year ).slice( -2 );
			}
			return c;
		} );
	}

	function readRow( row ) {
		var data = {};
		all( '[name^="alg_wc_aep_shops["]', row ).forEach( function ( input ) {
			var key = /\]\[([^\]]+)\]$/.exec( input.name );
			if ( key ) {
				data[ key[ 1 ] ] = String( input.value ).trim();
			}
		} );
		return data;
	}

	// The row as shoppers get it, same as Alg_WC_AEP_Shops::sanitize_row(): a shop name field still showing an old
	// dropdown label (Pro, 2.6.1) keeps the label as it is; a changed shop name replaces the label.
	function effective( data ) {
		var copy = {},
			shown;
		Object.keys( data ).forEach( function ( key ) {
			copy[ key ] = data[ key ];
		} );
		if ( Object.prototype.hasOwnProperty.call( copy, 'shop_was' ) ) {
			shown = copy.shop_was || copy.label || '';
			if ( copy.shop === shown ) {
				copy.shop = copy.shop_was;
			} else {
				copy.label = '';
			}
			delete copy.shop_was;
		}
		return copy;
	}

	// Same as Alg_WC_AEP_Shops::get_base_button_text().
	function baseText( row ) {
		var domain = domainOf( row.url );
		if ( row.button_text ) {
			return row.button_text;
		}
		if ( row.shop ) {
			return sprintf( t.buyAt, row.shop );
		}
		return domain ? sprintf( t.buyAt, domain ) : t.buyProduct;
	}

	function priceText( row ) {
		var price = cleanPrice( row.price || '' );
		return price ? formatPrice( price, row.currency || cfg.productCurrency ) : '';
	}

	function withPrice( text, row ) {
		var price = priceText( row );
		return price ? sprintf( t.withPrice, text, price ) : text;
	}

	// Same as Alg_WC_AEP_Shops::get_option_label().
	function optionLabel( row ) {
		var text = row.label || row.shop || domainOf( row.url ) || baseText( row ),
			price = priceText( row ),
			date = formatDate( row.checked );
		if ( ! price ) {
			return text;
		}
		return date ? sprintf( t.withDate, text, price, date ) : sprintf( t.withPrice, text, price );
	}

	function checkedText( row ) {
		var date = formatDate( row.checked );
		return ( date && priceText( row ) ) ? sprintf( t.checkedOn, date ) : '';
	}

	function mainUrl() {
		var input = document.getElementById( '_product_url' );
		return input ? String( input.value ).trim() : '';
	}

	function mainText() {
		var input = document.getElementById( '_button_text' );
		return ( input && String( input.value ).trim() ) || cfg.defaultMainText;
	}

	function mainName() {
		var input = root.querySelector( '[data-main-shop-name]' );
		return input ? String( input.value ).trim() : '';
	}

	// The product's own price (the sale price while there is one), never for an Amazon main shop.
	function mainPrice() {
		var sale = document.getElementById( '_sale_price' ),
			regular = document.getElementById( '_regular_price' ),
			price = cleanPrice( ( sale && String( sale.value ).trim() ) || ( regular && String( regular.value ).trim() ) || '' );
		return ( price && ! isAmazon( mainUrl() ) ) ? formatPrice( price, cfg.productCurrency ) : '';
	}

	// The product type picked on the product screen (empty when the screen has no type field).
	function productType() {
		var select = document.getElementById( 'product-type' );
		return select ? String( select.value ) : '';
	}

	// The product has a main shop: every type except the ones listed in noMainTypes.
	function hasMain() {
		var types = Array.isArray( cfg.noMainTypes ) ? cfg.noMainTypes : [];
		return -1 === types.indexOf( productType() );
	}

	// Number of the first shop row: 2 after the main shop, else 1.
	function firstNumber() {
		return hasMain() ? 2 : 1;
	}

	function announce( text ) {
		announcer.textContent = '';
		window.setTimeout( function () {
			announcer.textContent = text;
		}, 50 );
	}

	function showJsOnly( context ) {
		all( '[data-js-only]', context ).forEach( function ( el ) {
			el.hidden = false;
		} );
	}

	function renumber() {
		var list_rows = rows(),
			first = firstNumber();
		list_rows.forEach( function ( row, i ) {
			var number = i + first,
				up = row.querySelector( '[data-move="up"]' ),
				down = row.querySelector( '[data-move="down"]' ),
				remove = row.querySelector( '[data-remove]' );
			all( '[name^="alg_wc_aep_shops["]', row ).forEach( function ( el ) {
				el.name = el.name.replace( /^alg_wc_aep_shops\[[^\]]*\]/, 'alg_wc_aep_shops[' + i + ']' );
			} );
			all( '[id^="alg_wc_aep_shops_"]', row ).forEach( function ( el ) {
				el.id = el.id.replace( /^alg_wc_aep_shops_(\d+|x)_/, 'alg_wc_aep_shops_' + i + '_' );
			} );
			all( 'label[for^="alg_wc_aep_shops_"]', row ).forEach( function ( el ) {
				el.htmlFor = el.htmlFor.replace( /^alg_wc_aep_shops_(\d+|x)_/, 'alg_wc_aep_shops_' + i + '_' );
			} );
			all( '[aria-describedby]', row ).forEach( function ( el ) {
				el.setAttribute( 'aria-describedby', el.getAttribute( 'aria-describedby' ).replace( /alg_wc_aep_shops_(\d+|x)_/g, 'alg_wc_aep_shops_' + i + '_' ) );
			} );
			row.querySelector( '[data-number]' ).textContent = String( number );
			if ( up ) {
				up.setAttribute( 'aria-label', sprintf( t.moveUp, number ) );
				up.disabled = ( 0 === i );
			}
			if ( down ) {
				down.setAttribute( 'aria-label', sprintf( t.moveDown, number ) );
				down.disabled = ( i === list_rows.length - 1 );
			}
			if ( remove ) {
				remove.setAttribute( 'aria-label', sprintf( t.remove, number ) );
			}
		} );
	}

	function message( type, text, action, label ) {
		return { type: type, text: text, action: action || '', label: label || '' };
	}

	function renderMessages( row, messages ) {
		var box = row.querySelector( '[data-messages]' ),
			key = JSON.stringify( messages );
		if ( box.getAttribute( 'data-key' ) === key ) {
			return;
		}
		box.setAttribute( 'data-key', key );
		box.textContent = '';
		messages.forEach( function ( m ) {
			var p = document.createElement( 'p' ),
				span = document.createElement( 'span' ),
				button;
			p.className = 'alg-wc-aep-msg is-' + m.type;
			span.textContent = m.text;
			p.appendChild( span );
			if ( m.action ) {
				button = document.createElement( 'button' );
				button.type = 'button';
				button.className = 'btn btn-text btn-sm alg-wc-aep-msg-action';
				button.setAttribute( 'data-action', m.action );
				button.textContent = m.label;
				p.appendChild( document.createTextNode( ' ' ) );
				p.appendChild( button );
			}
			box.appendChild( p );
		} );
	}

	function checkRow( row, index, seen, main ) {
		var data = readRow( row ),
			shopped = effective( data ),
			problem = linkProblem( data.url || '' ),
			typed = ( data.shop || '' ) + ( data.button_text || '' ) + ( data.price || '' ),
			messages = [],
			key, title, placeholder, domain = domainOf( data.url || '' );

		if ( 'empty' === problem ) {
			if ( typed ) {
				messages.push( message( 'warn', t.noLink ) );
			}
		} else if ( 'scheme' === problem ) {
			messages.push( canAddHttps( data.url ) ? message( 'bad', t.badScheme, 'https', t.addHttps ) : message( 'bad', t.badScheme ) );
		} else if ( 'link' === problem ) {
			messages.push( message( 'bad', t.badLink ) );
		} else {
			key = data.url.replace( /\/+$/, '' ).toLowerCase();
			if ( main && key === main ) {
				messages.push( message( 'warn', t.duplicateMain ) );
			} else if ( seen[ key ] ) {
				messages.push( message( 'warn', sprintf( t.duplicate, seen[ key ] ) ) );
			} else {
				seen[ key ] = index + firstNumber();
			}
			if ( cleanPrice( data.price || '' ) && isAmazon( data.url ) ) {
				messages.push( message( 'warn', t.amazon, 'clear-price', t.clearPrice ) );
			}
		}
		renderMessages( row, messages );

		field( row, 'url' ).setAttribute( 'aria-invalid', ( 'scheme' === problem || 'link' === problem ) ? 'true' : 'false' );
		row.classList.toggle( 'has-problem', 'scheme' === problem || 'link' === problem );

		title = data.shop || domain || t.newShop;
		row.querySelector( '[data-title]' ).textContent = title;
		placeholder = ( shopped.shop || domain ) ? baseText( { shop: shopped.shop, url: data.url } ) : sprintf( t.buyAt, '{shop}' );
		field( row, 'button_text' ).setAttribute( 'placeholder', placeholder );

		return { data: shopped, problem: problem };
	}

	function previewSelect( shown, noMain ) {
		var wrap = document.createElement( 'div' ),
			select = document.createElement( 'select' ),
			button = document.createElement( 'span' ),
			first = document.createElement( 'option' );
		wrap.className = 'alg-wc-aep-preview-select';
		select.setAttribute( 'aria-label', t.chooseShop );
		select.setAttribute( 'data-preview-select', '' );
		if ( ! noMain ) {
			first.textContent = mainName() || domainOf( mainUrl() ) || mainText();
			select.appendChild( first );
		}
		shown.forEach( function ( data ) {
			var option = document.createElement( 'option' );
			option.textContent = optionLabel( data );
			select.appendChild( option );
		} );
		button.className = 'alg-wc-aep-preview-button' + ( noMain ? '' : ' is-main' );
		button.textContent = noMain ? baseText( shown[ 0 ] ) : mainText();
		wrap.appendChild( select );
		wrap.appendChild( button );
		return wrap;
	}

	function previewButtons( shown, noMain ) {
		var wrap = document.createElement( 'div' ),
			main = document.createElement( 'span' );
		wrap.className = 'alg-wc-aep-preview-buttons';
		if ( ! noMain ) {
			main.className = 'alg-wc-aep-preview-button is-main';
			main.setAttribute( 'data-preview-button', '' );
			main.textContent = mainText();
			wrap.appendChild( main );
		}
		shown.forEach( function ( data ) {
			var item = document.createElement( 'div' ),
				button = document.createElement( 'span' ),
				date = formatDate( data.checked ),
				small;
			item.className = 'alg-wc-aep-preview-shop';
			button.className = 'alg-wc-aep-preview-button';
			button.setAttribute( 'data-preview-button', '' );
			button.textContent = withPrice( baseText( data ), data );
			item.appendChild( button );
			if ( date && priceText( data ) ) {
				small = document.createElement( 'small' );
				small.className = 'alg-wc-aep-preview-checked';
				small.textContent = sprintf( t.checkedOn, date );
				item.appendChild( small );
			}
			wrap.appendChild( item );
		} );
		return wrap;
	}

	// Same as Alg_WC_AEP_Where_To_Buy::get_list_html(): the main shop first, with the product's price.
	function previewList( shown, noMain ) {
		var list_el = document.createElement( 'ul' ),
			items = noMain ? [] : [ {
				main: true,
				name: mainName() || domainOf( mainUrl() ),
				text: mainText(),
				price: mainPrice(),
				checked: ''
			} ],
			hasPrice;
		shown.forEach( function ( data ) {
			items.push( {
				main: false,
				name: data.shop || data.label || domainOf( data.url ),
				text: baseText( data ),
				price: priceText( data ),
				checked: checkedText( data )
			} );
		} );
		hasPrice = items.some( function ( item ) {
			return !! item.price;
		} );
		list_el.className = 'alg-wc-aep-preview-list';
		items.forEach( function ( item ) {
			var li = document.createElement( 'li' ),
				shop = document.createElement( 'span' ),
				name = document.createElement( 'strong' ),
				price = document.createElement( 'span' ),
				button = document.createElement( 'span' ),
				small;
			li.className = 'alg-wc-aep-preview-list-item' + ( item.main ? ' is-main' : '' );
			shop.className = 'alg-wc-aep-preview-list-shop';
			name.textContent = item.name;
			shop.appendChild( name );
			if ( item.checked ) {
				small = document.createElement( 'small' );
				small.className = 'alg-wc-aep-preview-checked';
				small.textContent = item.checked;
				shop.appendChild( small );
			}
			li.appendChild( shop );
			if ( item.price || hasPrice ) {
				price.className = 'alg-wc-aep-preview-list-price' + ( item.price ? '' : ' is-empty' );
				price.textContent = item.price || t.seePrice;
				li.appendChild( price );
			}
			button.className = 'alg-wc-aep-preview-button' + ( item.main ? ' is-main' : '' );
			button.setAttribute( 'data-preview-button', '' );
			button.textContent = item.text;
			li.appendChild( button );
			list_el.appendChild( li );
		} );
		return list_el;
	}

	// Products without a main shop: the product's own button, then the heading and the other shops.
	function renderNoMainPreview( box, shown, hasBad ) {
		var texts = cfg.noMain || {},
			own = document.createElement( 'p' ),
			button = document.createElement( 'span' ),
			heading, paid, note;
		own.className = 'alg-wc-aep-preview-own';
		button.className = 'alg-wc-aep-preview-button is-main';
		button.textContent = texts.button || t.buyProduct;
		own.appendChild( button );
		box.appendChild( own );
		if ( shown.length ) {
			if ( texts.heading ) {
				heading = document.createElement( 'p' );
				heading.className = 'alg-wc-aep-preview-heading';
				heading.textContent = texts.heading;
				box.appendChild( heading );
			}
			if ( 'list' === cfg.layout ) {
				box.appendChild( previewList( shown, true ) );
			} else if ( 'select' === cfg.layout ) {
				box.appendChild( previewSelect( shown, true ) );
			} else {
				box.appendChild( previewButtons( shown, true ) );
			}
			if ( cfg.note ) {
				paid = document.createElement( 'p' );
				paid.className = 'alg-wc-aep-preview-paid-note';
				paid.textContent = cfg.note;
				box.appendChild( paid );
			}
		}
		if ( texts.note ) {
			note = document.createElement( 'p' );
			note.className = 'alg-wc-aep-preview-note';
			note.textContent = texts.note;
			box.appendChild( note );
		}
		if ( hasBad ) {
			note = document.createElement( 'p' );
			note.className = 'alg-wc-aep-preview-note';
			note.textContent = t.hiddenBad;
			box.appendChild( note );
		}
	}

	function renderPreview( shown, hasBad ) {
		var box = root.querySelector( '[data-preview]' ),
			heading, paid, note;
		box.textContent = '';
		if ( ! hasMain() ) {
			renderNoMainPreview( box, shown, hasBad );
			return;
		}
		if ( ! mainUrl() ) {
			note = document.createElement( 'p' );
			note.className = 'alg-wc-aep-msg is-bad';
			note.textContent = t.mainMissing;
			box.appendChild( note );
			return;
		}
		if ( cfg.heading ) {
			heading = document.createElement( 'p' );
			heading.className = 'alg-wc-aep-preview-heading';
			heading.textContent = cfg.heading;
			box.appendChild( heading );
		}
		if ( 'list' === cfg.layout ) {
			box.appendChild( previewList( shown ) );
		} else if ( 'select' === cfg.layout && shown.length ) {
			box.appendChild( previewSelect( shown ) );
		} else {
			box.appendChild( previewButtons( shown ) );
		}
		if ( cfg.note ) {
			paid = document.createElement( 'p' );
			paid.className = 'alg-wc-aep-preview-paid-note';
			paid.textContent = cfg.note;
			box.appendChild( paid );
		}
		if ( hasBad ) {
			note = document.createElement( 'p' );
			note.className = 'alg-wc-aep-preview-note';
			note.textContent = t.hiddenBad;
			box.appendChild( note );
		}
	}

	function update() {
		var seen = {},
			withMain = hasMain(),
			main = withMain ? mainUrl().replace( /\/+$/, '' ).toLowerCase() : '',
			shown = [],
			hasBad = false,
			mainUrlBox = root.querySelector( '[data-main-url]' );

		all( '[data-main-only]', root ).forEach( function ( el ) {
			el.hidden = ! withMain;
		} );
		all( '[data-no-main-only]', root ).forEach( function ( el ) {
			el.hidden = withMain;
		} );

		rows().forEach( function ( row, i ) {
			var result = checkRow( row, i, seen, main );
			if ( ! result.problem ) {
				shown.push( result.data );
			} else if ( 'empty' !== result.problem ) {
				hasBad = true;
			}
		} );

		root.querySelector( '[data-main-text]' ).textContent = mainText();
		mainUrlBox.textContent = mainUrl() || t.noMainLink;
		if ( root.querySelector( '[data-main-shop-name]' ) ) {
			root.querySelector( '[data-main-shop-name]' ).setAttribute( 'placeholder', domainOf( mainUrl() ) );
		}
		root.querySelector( '[data-main-missing]' ).hidden = !! mainUrl();
		root.querySelector( '[data-empty]' ).hidden = rows().length > 0;
		root.querySelector( '[data-hidden-hint]' ).hidden = ( cfg.singleOn || ! shown.length || ! withMain );

		renderPreview( shown, hasBad );

		root.dispatchEvent( new CustomEvent( 'alg-wc-aep-shops-change', { bubbles: true, detail: { rows: shown } } ) );
	}

	function setValues( row, values ) {
		Object.keys( values || {} ).forEach( function ( key ) {
			var input = field( row, key );
			if ( input && null !== values[ key ] && undefined !== values[ key ] ) {
				input.value = String( values[ key ] );
			}
		} );
	}

	function addRow( values, options ) {
		var fragment = tpl.content.cloneNode( true ),
			row = fragment.querySelector( '[data-row]' );
		options = options || {};
		if ( options.source ) {
			row.setAttribute( 'data-source', String( options.source ) );
		}
		list.appendChild( fragment );
		showJsOnly( row );
		setValues( row, values );
		renumber();
		update();
		if ( window.jQuery ) {
			// WooCommerce's help tips on the new row.
			window.jQuery( document.body ).trigger( 'init_tooltips' );
		}
		root.dispatchEvent( new CustomEvent( 'alg-wc-aep-shops-row-added', { bubbles: true, detail: { row: row } } ) );
		return row;
	}

	function isBlank( row ) {
		return ! all( '[name^="alg_wc_aep_shops["]', row ).some( function ( input ) {
			return 'SELECT' !== input.tagName && String( input.value ).trim();
		} ) && ! val( row, 'currency' );
	}

	function move( row, direction ) {
		var sibling = 'up' === direction ? row.previousElementSibling : row.nextElementSibling,
			again;
		if ( ! sibling ) {
			return;
		}
		if ( 'up' === direction ) {
			list.insertBefore( row, sibling );
		} else {
			list.insertBefore( sibling, row );
		}
		renumber();
		update();
		announce( sprintf( t.moved, rows().indexOf( row ) + firstNumber() ) );
		again = row.querySelector( '[data-move="' + direction + '"]' );
		if ( again.disabled ) {
			again = row.querySelector( '[data-move="' + ( 'up' === direction ? 'down' : 'up' ) + '"]' );
		}
		if ( again && ! again.disabled ) {
			again.focus();
		}
	}

	function remove( row ) {
		var next = row.nextElementSibling || row.previousElementSibling,
			target;
		row.parentNode.removeChild( row );
		renumber();
		update();
		announce( t.removed );
		target = next ? next.querySelector( '[data-remove]' ) : root.querySelector( '[data-add-row]' );
		if ( target ) {
			target.focus();
		}
	}

	function turnOn( link ) {
		var body = new FormData(),
			done = root.querySelector( '[data-turned-on]' );
		body.append( 'action', 'alg_wc_aep_turn_on_where_to_buy' );
		body.append( '_wpnonce', cfg.turnOnNonce );
		link.setAttribute( 'aria-disabled', 'true' );
		window.fetch( cfg.ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' } )
			.then( function ( response ) {
				return response.json();
			} )
			.then( function ( result ) {
				if ( ! result || ! result.success ) {
					throw new Error( 'failed' );
				}
				cfg.singleOn = true;
				done.textContent = t.turnedOn;
				done.hidden = false;
				update();
				done.setAttribute( 'tabindex', '-1' );
				done.focus();
			} )
			.catch( function () {
				link.removeAttribute( 'aria-disabled' );
				done.className = 'alg-wc-aep-msg is-bad';
				done.textContent = t.turnOnFailed;
				done.hidden = false;
			} );
	}

	function bind() {
		list.addEventListener( 'input', function ( event ) {
			var row = event.target.closest( '[data-row]' ),
				label;
			if ( row && 'shop' === event.target.getAttribute( 'data-field' ) ) {
				// A typed shop name replaces an old dropdown label, so the dropdown shows the shop's name.
				label = field( row, 'label' );
				if ( label ) {
					label.value = '';
				}
			}
			update();
		} );
		list.addEventListener( 'change', update );
		list.addEventListener( 'click', function ( event ) {
			var button = event.target.closest( 'button' ),
				row = button && button.closest( '[data-row]' ),
				input;
			if ( ! button || ! row ) {
				return;
			}
			if ( button.hasAttribute( 'data-move' ) ) {
				move( row, button.getAttribute( 'data-move' ) );
			} else if ( button.hasAttribute( 'data-remove' ) ) {
				remove( row );
			} else if ( 'https' === button.getAttribute( 'data-action' ) ) {
				input = field( row, 'url' );
				input.value = ( 0 === input.value.trim().indexOf( '//' ) ? 'https:' : 'https://' ) + input.value.trim();
				update();
				input.focus();
			} else if ( 'clear-price' === button.getAttribute( 'data-action' ) ) {
				input = field( row, 'price' );
				input.value = '';
				update();
				input.focus();
			}
		} );
		root.querySelector( '[data-add-row]' ).addEventListener( 'click', function () {
			var row = addRow();
			announce( t.added );
			field( row, 'shop' ).focus();
		} );
		all( '[data-turn-on]', root ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				event.preventDefault();
				if ( 'true' !== link.getAttribute( 'aria-disabled' ) ) {
					turnOn( link );
				}
			} );
		} );
		all( '[data-goto-general]', root ).forEach( function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				var tab = document.querySelector( '#woocommerce-product-data .general_options a, #woocommerce-product-data .general_tab a' );
				if ( tab ) {
					event.preventDefault();
					tab.click();
					( document.getElementById( '_product_url' ) || tab ).focus();
				}
			} );
		} );
		[ '_product_url', '_button_text', '_regular_price', '_sale_price' ].forEach( function ( id ) {
			var input = document.getElementById( id );
			if ( input ) {
				input.addEventListener( 'input', update );
			}
		} );
		all( '[data-main-shop-name]', root ).forEach( function ( input ) {
			input.addEventListener( 'input', update );
		} );
		if ( document.getElementById( 'product-type' ) ) {
			// A product type change: with or without a main shop.
			document.getElementById( 'product-type' ).addEventListener( 'change', function () {
				renumber();
				update();
			} );
		}
	}

	function init() {
		var current;
		root = document.getElementById( 'alg_wc_aep_where_to_buy_data' );
		if ( ! root || root.getAttribute( 'data-ready' ) ) {
			return;
		}
		list = root.querySelector( '[data-rows]' );
		tpl = document.getElementById( 'alg-wc-aep-shop-row-template' );
		announcer = root.querySelector( '[data-announce]' );
		try {
			cfg = JSON.parse( root.getAttribute( 'data-config' ) || '{}' );
		} catch ( e ) {
			return;
		}
		t = cfg.i18n || {};
		root.setAttribute( 'data-ready', '1' );
		root.classList.add( 'has-js' );

		// The page has one empty row for typing without JavaScript; with it, "Add a shop" adds rows when needed.
		current = rows();
		if ( current.length > 1 && isBlank( current[ current.length - 1 ] ) ) {
			list.removeChild( current[ current.length - 1 ] );
		}

		showJsOnly( root );
		bind();
		renumber();
		update();

		window.algWcAepShops = {
			root: root,
			addRow: addRow,
			getRows: function () {
				return rows().map( readRow );
			},
			update: update
		};
		document.dispatchEvent( new CustomEvent( 'alg-wc-aep-shops-ready', { detail: window.algWcAepShops } ) );
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );

/**
 * AI on the plugin's admin screens: Find shops and Name with AI in the Where to buy tab, the Write with AI panel, the
 * paid link note choices and the AI run screen. Every answer is a suggestion: it lands in the form, and the merchant
 * saves it with Update or Save changes, as with anything typed.
 *
 * @version 2.7.0
 * @since   2.7.0
 */
( function () {
	'use strict';

	var cfg = window.algWcAepAI || {},
		t = cfg.i18n || {};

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

	function el( tag, className, text ) {
		var node = document.createElement( tag );
		if ( className ) {
			node.className = className;
		}
		if ( undefined !== text && null !== text ) {
			node.textContent = String( text );
		}
		return node;
	}

	function button( label, className ) {
		var node = el( 'button', className || 'btn btn-secondary btn-sm', label );
		node.type = 'button';
		return node;
	}

	function value( id ) {
		var input = document.getElementById( id );
		return input ? String( input.value ).trim() : '';
	}

	function fire( input, type ) {
		input.dispatchEvent( new Event( type, { bubbles: true } ) );
	}

	function formatDate( ymd ) {
		var parts = /^(\d{4})-(\d{2})-(\d{2})$/.exec( String( ymd || '' ) );
		if ( ! parts ) {
			return String( ymd || '' );
		}
		try {
			return new Date( +parts[ 1 ], +parts[ 2 ] - 1, +parts[ 3 ] ).toLocaleDateString( document.documentElement.lang || undefined, { day: 'numeric', month: 'short', year: 'numeric' } );
		} catch ( e ) {
			return String( ymd );
		}
	}

	/**
	 * Ask the plugin's REST API. Resolves with { ok, status, data }; never rejects.
	 */
	function api( url, body, method ) {
		var options = {
			method: method || 'POST',
			credentials: 'same-origin',
			headers: { 'X-WP-Nonce': cfg.nonce || '', Accept: 'application/json' }
		};
		if ( undefined !== body && 'GET' !== options.method ) {
			options.headers[ 'Content-Type' ] = 'application/json';
			options.body = JSON.stringify( body );
		}
		return window.fetch( url, options ).then( function ( response ) {
			return response.json().then( function ( data ) {
				return { ok: response.ok, status: response.status, data: data || {} };
			}, function () {
				return { ok: false, status: response.status, data: {} };
			} );
		}, function () {
			return { ok: false, status: 0, data: {} };
		} );
	}

	/**
	 * Show a message in a status box: the text, the credits line, a link (Turn on AI, Buy credits) and Retry.
	 */
	function say( box, type, text, extra ) {
		var p, link, retry;
		extra = extra || {};
		if ( ! box ) {
			return;
		}
		box.textContent = '';
		box.className = box.className.replace( /(^|\s)is-\w+/g, '' ) + ( text ? ' is-' + type : '' );
		if ( ! text ) {
			return;
		}
		// Inside a field description (a paragraph), stay inline.
		p = el( 'SPAN' === box.tagName ? 'span' : 'p', 'alg-wc-aep-ai-says', text );
		if ( extra.credits ) {
			p.appendChild( document.createTextNode( ' ' + extra.credits ) );
		}
		box.appendChild( p );
		if ( extra.link && extra.label ) {
			link = el( 'a', 'btn btn-secondary btn-sm', extra.label );
			link.href = extra.link;
			box.appendChild( link );
			box.appendChild( document.createTextNode( ' ' ) );
		}
		if ( extra.retry ) {
			retry = button( t.retry, 'btn btn-secondary btn-sm' );
			retry.addEventListener( 'click', extra.retry );
			box.appendChild( retry );
		}
	}

	function sayError( box, res, retry ) {
		var data = res.data || {};
		say( box, 'error', data.message || t.error, {
			link: data.link,
			label: data.label,
			retry: ( data.retry || 0 === res.status ) ? retry : null
		} );
	}

	function busy( control, on ) {
		if ( control ) {
			control.disabled = !! on;
			control.setAttribute( 'aria-busy', on ? 'true' : 'false' );
		}
	}

	function creditsLine( data ) {
		return [ data.credits_text, data.balance_text ? sprintf( '(%s)', data.balance_text ) : '' ].join( ' ' ).trim();
	}

	/*
	 * Where to buy tab: Find shops (A1) and Name with AI (A3).
	 */

	function editor( shops ) {
		var root = shops.root,
			ask = root.querySelector( '[data-alg-wc-aep-ai-ask]' ),
			box = root.querySelector( '[data-alg-wc-aep-ai-suggestions]' ),
			status = ask ? ask.querySelector( '[data-alg-wc-aep-ai-status]' ) : null,
			find = ask ? ask.querySelector( '[data-alg-wc-aep-ai="find-shops"]' ) : null,
			name = ask ? ask.querySelector( '[data-alg-wc-aep-ai="name-shops"]' ) : null;

		if ( ! ask || ! box || root.getAttribute( 'data-alg-wc-aep-ai-ready' ) ) {
			return;
		}
		root.setAttribute( 'data-alg-wc-aep-ai-ready', '1' );
		all( '[data-js-only]', ask ).forEach( function ( node ) {
			node.hidden = false;
		} );

		function rowEls() {
			return all( '[data-row]', root );
		}

		function rowsToName() {
			return shops.getRows().map( function ( row, index ) {
				return {
					index: index,
					url: row.url || '',
					shop: row.shop || '',
					button_text: row.button_text || ''
				};
			} ).filter( function ( row ) {
				return /^https?:\/\//i.test( row.url ) && ( ! row.shop || ! row.button_text );
			} );
		}

		function toggleName() {
			if ( name ) {
				name.hidden = ! rowsToName().length;
			}
		}

		function listedUrls() {
			return shops.getRows().map( function ( row ) {
				return row.url || '';
			} ).filter( Boolean );
		}

		function addShop( shop ) {
			var row = shops.addRow( {
					url: shop.url,
					shop: shop.shop,
					price: shop.price || '',
					currency: shop.price ? ( shop.currency || '' ) : '',
					checked: shop.price ? ( shop.checked || '' ) : ''
				}, { source: 'ai' } ),
				url = row.querySelector( '[data-field="url"]' );
			if ( url ) {
				// Saved shops add the merchant's tracking tag on a changed link.
				fire( url, 'change' );
			}
			return row;
		}

		function card( shop, list ) {
			var li = el( 'li', 'alg-wc-aep-ai-suggestion' ),
				head = el( 'p', 'alg-wc-aep-ai-suggestion-head' ),
				link = el( 'a', 'alg-wc-aep-ai-suggestion-link', shop.url ),
				actions = el( 'p', 'alg-wc-aep-ai-suggestion-actions' ),
				add = button( t.add, 'btn btn-primary btn-sm' ),
				dismiss = button( t.dismiss, 'btn btn-text btn-sm' ),
				notes = el( 'ul', 'alg-wc-aep-ai-suggestion-notes' );

			head.appendChild( el( 'strong', '', shop.shop ) );
			head.appendChild( document.createTextNode( ' ' ) );
			head.appendChild( el( 'span', 'chip chip-info alg-wc-aep-ai-chip', t.suggested ) );
			li.appendChild( head );

			link.href = shop.url;
			link.target = '_blank';
			link.rel = 'noopener noreferrer';
			link.title = t.openLink;
			li.appendChild( el( 'p', 'alg-wc-aep-ai-suggestion-url' ) ).appendChild( link );

			if ( shop.amazon ) {
				notes.appendChild( el( 'li', '', t.amazon ) );
			} else if ( shop.price ) {
				notes.appendChild( el( 'li', '', sprintf( t.priceSeen, ( shop.price + ' ' + ( shop.currency || '' ) ).trim(), formatDate( shop.checked ) ) ) );
			} else {
				notes.appendChild( el( 'li', '', t.noPrice ) );
			}
			notes.appendChild( el( 'li', '', shop.saved ? sprintf( t.savedShop, shop.saved ) : t.ownTag ) );
			if ( shop.why ) {
				notes.appendChild( el( 'li', '', sprintf( t.why, shop.why ) ) );
			}
			li.appendChild( notes );

			add.setAttribute( 'aria-label', sprintf( t.addNamed, shop.shop ) );
			dismiss.setAttribute( 'aria-label', sprintf( t.dismissNamed, shop.shop ) );
			add.addEventListener( 'click', function () {
				var row = addShop( shop );
				li.parentNode.removeChild( li );
				say( status, 'success', t.added );
				done( list );
				( row.querySelector( '[data-field="shop"]' ) || row ).focus();
			} );
			dismiss.addEventListener( 'click', function () {
				li.parentNode.removeChild( li );
				done( list );
				( find || status ).focus();
			} );
			actions.appendChild( add );
			actions.appendChild( document.createTextNode( ' ' ) );
			actions.appendChild( dismiss );
			li.appendChild( actions );
			list.appendChild( li );
		}

		function done( list ) {
			if ( ! list.children.length ) {
				box.textContent = '';
				box.hidden = true;
			}
		}

		function showShops( found, intro ) {
			var head = el( 'div', 'alg-wc-aep-ai-suggestions-head' ),
				list = el( 'ul', 'alg-wc-aep-ai-suggestion-list' ),
				addAll = button( t.addAll, 'btn btn-secondary btn-sm' ),
				dismissAll = button( t.dismissAll, 'btn btn-text btn-sm' );

			box.textContent = '';
			if ( ! found.length ) {
				box.hidden = true;
				return;
			}
			head.appendChild( el( 'p', 'alg-wc-aep-ai-suggestions-intro', intro || t.notSaved ) );
			addAll.addEventListener( 'click', function () {
				var first = null;
				all( 'li.alg-wc-aep-ai-suggestion', list ).forEach( function ( li ) {
					var row = addShop( found[ +li.getAttribute( 'data-index' ) ] );
					first = first || row;
					li.parentNode.removeChild( li );
				} );
				say( status, 'success', t.added );
				done( list );
				if ( first ) {
					( first.querySelector( '[data-field="shop"]' ) || first ).focus();
				}
			} );
			dismissAll.addEventListener( 'click', function () {
				list.textContent = '';
				done( list );
				( find || status ).focus();
			} );
			head.appendChild( addAll );
			head.appendChild( document.createTextNode( ' ' ) );
			head.appendChild( dismissAll );
			box.appendChild( head );
			box.appendChild( list );
			found.forEach( function ( shop, i ) {
				card( shop, list );
				list.lastChild.setAttribute( 'data-index', String( i ) );
			} );
			box.hidden = false;
		}

		function runFind() {
			busy( find, true );
			say( status, 'info', t.searching );
			api( cfg.rest + 'find-shops', {
				product_id: cfg.productId || 0,
				name: value( 'title' ),
				main_url: value( '_product_url' ),
				urls: listedUrls()
			} ).then( function ( res ) {
				busy( find, false );
				if ( ! res.ok ) {
					sayError( status, res, runFind );
					return;
				}
				say( status, res.data.shops && res.data.shops.length ? 'success' : 'info', res.data.message, { credits: creditsLine( res.data ) } );
				showShops( res.data.shops || [] );
			} );
		}

		function runName() {
			var todo = rowsToName(),
				sent = shops.getRows().map( function ( row, index ) {
					return {
						index: index,
						url: row.url || '',
						shop: row.shop || '',
						button_text: row.button_text || ''
					};
				} );
			if ( ! todo.length ) {
				return;
			}
			busy( name, true );
			say( status, 'info', t.asking );
			api( cfg.rest + 'name-shops', { product_id: cfg.productId || 0, rows: sent } ).then( function ( res ) {
				var els = rowEls(),
					filled = 0;
				busy( name, false );
				if ( ! res.ok ) {
					sayError( status, res, runName );
					return;
				}
				( res.data.names || [] ).forEach( function ( item ) {
					var row = els[ item.index ],
						url = row ? row.querySelector( '[data-field="url"]' ) : null;
					// Only the same row, and only fields that are still empty.
					if ( ! url || String( url.value ).trim() !== item.url ) {
						return;
					}
					[ 'shop', 'button_text' ].forEach( function ( key ) {
						var input = row.querySelector( '[data-field="' + key + '"]' );
						if ( input && item[ key ] && ! String( input.value ).trim() ) {
							input.value = item[ key ];
							fire( input, 'input' );
							filled++;
						}
					} );
					row.setAttribute( 'data-source', row.getAttribute( 'data-source' ) || 'ai' );
				} );
				shops.update();
				toggleName();
				say( status, 'success', filled ? res.data.message : t.named, { credits: creditsLine( res.data ) } );
			} );
		}

		if ( find ) {
			find.addEventListener( 'click', runFind );
		}
		if ( name ) {
			name.addEventListener( 'click', runName );
		}
		root.addEventListener( 'alg-wc-aep-shops-change', toggleName );
		toggleName();

		// Back from an AI run's "Review and add": its shops, still not saved.
		if ( cfg.run && cfg.run.shops && cfg.run.shops.length ) {
			showShops( cfg.run.shops, sprintf( t.fromRun, cfg.run.date ) + ' ' + t.notSaved );
			openTab();
		}
	}

	// WooCommerce opens the first product data tab when the page is ready, so switch tabs only after the page loads.
	function openTab() {
		var go = function () {
			var tab = document.querySelector( '#woocommerce-product-data a[href="#alg_wc_aep_where_to_buy_data"]' );
			if ( tab ) {
				tab.click();
				window.setTimeout( function () {
					var panel = document.getElementById( 'alg_wc_aep_where_to_buy_data' );
					if ( panel && panel.scrollIntoView ) {
						panel.scrollIntoView( { block: 'start' } );
					}
				}, 50 );
			}
		};
		if ( 'complete' === document.readyState ) {
			window.setTimeout( go, 0 );
		} else {
			window.addEventListener( 'load', function () {
				window.setTimeout( go, 0 );
			} );
		}
	}

	/*
	 * Write with AI panel (A2).
	 */

	function excerptEditor() {
		var mce = window.tinymce && window.tinymce.get ? window.tinymce.get( 'excerpt' ) : null;
		return ( mce && ! mce.isHidden() ) ? mce : null;
	}

	function getExcerpt() {
		var mce = excerptEditor(),
			area = document.getElementById( 'excerpt' );
		if ( mce ) {
			return mce.getContent();
		}
		return area ? area.value : null;
	}

	function setExcerpt( html ) {
		var mce = excerptEditor(),
			area = document.getElementById( 'excerpt' );
		if ( mce ) {
			mce.setContent( html );
			mce.save();
			mce.fire( 'change' );
		}
		if ( area ) {
			area.value = html;
			fire( area, 'input' );
			fire( area, 'change' );
		}
	}

	function escapeHtml( text ) {
		var div = document.createElement( 'div' );
		div.textContent = text;
		return div.innerHTML;
	}

	// Paragraphs of the draft as HTML.
	function shortHtml( text ) {
		return String( text ).split( /\n\s*\n/ ).map( function ( part ) {
			part = part.trim();
			return part ? '<p>' + escapeHtml( part ).replace( /\n/g, '<br />' ) + '</p>' : '';
		} ).join( '\n' );
	}

	// "Heading:" lines and "- item" lines as HTML lists.
	function listHtml( text ) {
		var html = [],
			open = false;
		String( text ).split( '\n' ).forEach( function ( line ) {
			var item = /^\s*[-*•]\s+(.*)$/.exec( line );
			line = line.trim();
			if ( item ) {
				if ( ! open ) {
					html.push( '<ul>' );
					open = true;
				}
				html.push( '<li>' + escapeHtml( item[ 1 ].trim() ) + '</li>' );
				return;
			}
			if ( open ) {
				html.push( '</ul>' );
				open = false;
			}
			if ( line ) {
				html.push( '<p><strong>' + escapeHtml( line.replace( /:$/, '' ) ) + '</strong></p>' );
			}
		} );
		if ( open ) {
			html.push( '</ul>' );
		}
		return html.join( '\n' );
	}

	function draftList( data ) {
		var parts = [];
		[ [ 'pros_heading', 'pros' ], [ 'cons_heading', 'cons' ], [ 'specs_heading', 'specs' ] ].forEach( function ( pair ) {
			var items = data[ pair[ 1 ] ] || [];
			if ( items.length ) {
				parts.push( data[ pair[ 0 ] ] + ':\n' + items.map( function ( item ) {
					return '- ' + item;
				} ).join( '\n' ) );
			}
		} );
		return parts.join( '\n\n' );
	}

	function textPanel( panel ) {
		var box = panel.querySelector( '[data-alg-wc-aep-ai-text]' ),
			write, status, draft, shortArea, listArea, undoRow, action, prevField, readRow, read, notes, typeSelect;

		if ( ! box || box.getAttribute( 'data-ready' ) ) {
			return;
		}
		box.setAttribute( 'data-ready', '1' );
		write = box.querySelector( '[data-alg-wc-aep-ai="product-text"]' );
		status = box.querySelector( '[data-alg-wc-aep-ai-status]' );
		draft = box.querySelector( '[data-alg-wc-aep-ai-draft]' );
		shortArea = document.getElementById( 'alg_wc_aep_ai_draft_short' );
		listArea = document.getElementById( 'alg_wc_aep_ai_draft_list' );
		undoRow = box.querySelector( '[data-alg-wc-aep-ai-undo-row]' );
		action = box.querySelector( '[data-alg-wc-aep-ai-excerpt-action]' );
		prevField = box.querySelector( '[data-alg-wc-aep-ai-prev]' );
		readRow = box.querySelector( '[data-alg-wc-aep-ai-read-row]' );
		read = document.getElementById( 'alg_wc_aep_ai_read' );
		notes = document.getElementById( 'alg_wc_aep_ai_notes' );
		typeSelect = document.getElementById( 'product-type' );

		// For affiliate (external) products only, like the Where to buy tab.
		function toggleType() {
			panel.hidden = !! typeSelect && 'external' !== typeSelect.value;
		}
		function toggleRead() {
			if ( readRow ) {
				readRow.hidden = ! value( '_product_url' );
			}
		}
		if ( typeSelect ) {
			typeSelect.addEventListener( 'change', toggleType );
			if ( window.jQuery ) {
				window.jQuery( typeSelect ).on( 'change', toggleType );
			}
		}
		if ( document.getElementById( '_product_url' ) ) {
			document.getElementById( '_product_url' ).addEventListener( 'input', toggleRead );
		}
		toggleType();
		toggleRead();

		// The short description from before AI: kept from the first "Use" of this visit, or saved with the product.
		function keepPrevious() {
			var current;
			if ( 'used' === action.value ) {
				return true;
			}
			current = getExcerpt();
			if ( null === current ) {
				say( status, 'error', t.noExcerpt );
				return false;
			}
			prevField.value = box.hasAttribute( 'data-prev' ) && 'undone' !== action.value ? box.getAttribute( 'data-prev' ) : current;
			action.value = 'used';
			return true;
		}

		function run() {
			busy( write, true );
			say( status, 'info', t.asking );
			api( cfg.rest + 'product-text', {
				product_id: cfg.productId || 0,
				notes: notes ? notes.value : '',
				read_page: !! ( read && read.checked && readRow && ! readRow.hidden ),
				name: value( 'title' ),
				main_url: value( '_product_url' )
			} ).then( function ( res ) {
				busy( write, false );
				if ( ! res.ok ) {
					sayError( status, res, run );
					return;
				}
				shortArea.value = res.data.short || '';
				listArea.value = draftList( res.data );
				draft.hidden = false;
				say( status, res.data.note ? 'warning' : 'success', res.data.note || t.notSaved, { credits: creditsLine( res.data ) } );
				shortArea.focus();
			} );
		}

		if ( write ) {
			write.addEventListener( 'click', run );
		}
		box.addEventListener( 'click', function ( event ) {
			var use = event.target.closest( '[data-alg-wc-aep-ai-use]' ),
				undo = event.target.closest( '[data-alg-wc-aep-ai-undo]' ),
				current, html;
			if ( use ) {
				if ( ! keepPrevious() ) {
					return;
				}
				if ( 'short' === use.getAttribute( 'data-alg-wc-aep-ai-use' ) ) {
					setExcerpt( shortHtml( shortArea.value ) );
					say( status, 'success', t.useShort );
				} else {
					current = getExcerpt() || '';
					html = listHtml( listArea.value );
					setExcerpt( current.trim() ? current + '\n' + html : html );
					say( status, 'success', t.useList );
				}
				undoRow.hidden = false;
			} else if ( undo ) {
				setExcerpt( 'used' === action.value ? prevField.value : ( box.getAttribute( 'data-prev' ) || '' ) );
				action.value = 'undone';
				prevField.value = '';
				undoRow.hidden = true;
				say( status, 'success', t.undone );
			}
		} );
	}

	/*
	 * Paid link note (A4).
	 */

	function linkNote( trigger ) {
		var out = trigger.parentNode.querySelector( '[data-alg-wc-aep-ai-note-out]' );
		if ( ! out ) {
			out = el( 'span', 'alg-wc-aep-ai-note-out' );
			trigger.parentNode.appendChild( out );
		}
		busy( trigger, true );
		say( out, 'info', t.asking );
		api( cfg.rest + 'link-note', {} ).then( function ( res ) {
			var p;
			busy( trigger, false );
			if ( ! res.ok ) {
				sayError( out, res, function () {
					linkNote( trigger );
				} );
				return;
			}
			say( out, 'success', t.choices, { credits: creditsLine( res.data ) } );
			p = el( 'span', 'alg-wc-aep-ai-note-choices' );
			( res.data.notes || [] ).forEach( function ( note ) {
				var choice = button( note, 'btn btn-secondary btn-sm alg-wc-aep-ai-note-choice' );
				// Filled by the settings screen script, like the ready wordings.
				choice.setAttribute( 'data-alg-wc-aep-fill', note );
				choice.setAttribute( 'data-alg-wc-aep-fill-target', 'alg_wc_external_products_paid_note_text' );
				p.appendChild( choice );
				p.appendChild( document.createTextNode( ' ' ) );
			} );
			out.appendChild( p );
		} );
	}

	/*
	 * AI run screen (bulk Find shops and Name shops).
	 */

	function runScreen( box ) {
		var data, timer = null, waitFor = 5000;
		try {
			data = JSON.parse( box.getAttribute( 'data-alg-wc-aep-ai-run' ) || '{}' );
		} catch ( e ) {
			return;
		}

		function status() {
			var body = box.querySelector( '[data-status]' );
			return body ? body.getAttribute( 'data-status' ) : '';
		}

		function show( res ) {
			var note;
			if ( res.data && res.data.html ) {
				box.innerHTML = res.data.html;
			}
			if ( res.data && res.data.message ) {
				note = el( 'div', 'banner ' + ( res.ok ? 'banner-ok' : 'banner-bad' ) + ' alg-wc-aep-ai-run-message' );
				note.setAttribute( 'role', res.ok ? 'status' : 'alert' );
				note.appendChild( el( 'p', '', res.data.message ) );
				box.insertBefore( note, box.firstChild );
			}
		}

		function poll() {
			window.clearTimeout( timer );
			if ( 'running' !== status() ) {
				return;
			}
			timer = window.setTimeout( function () {
				api( data.url, undefined, 'GET' ).then( function ( res ) {
					if ( res.ok ) {
						// Keep a message shown after Stop, Continue or Retry while the list refreshes.
						var kept = box.querySelector( '.alg-wc-aep-ai-run-message' );
						box.innerHTML = res.data.html;
						if ( kept && 'running' === res.data.status ) {
							box.insertBefore( kept, box.firstChild );
						}
						waitFor = 5000;
					} else if ( 404 === res.status ) {
						show( res );
						return;
					} else {
						waitFor = Math.min( waitFor * 2, 60000 );
					}
					poll();
				} );
			}, waitFor );
		}

		box.addEventListener( 'submit', function ( event ) {
			var form = event.target.closest( '.alg-wc-aep-ai-run-form' ),
				act = form ? form.getAttribute( 'data-do' ) : '',
				submit;
			if ( ! form || ! act ) {
				return;
			}
			event.preventDefault();
			if ( 'stop' === act && ! window.confirm( data.i18n.stopAsk ) ) {
				return;
			}
			submit = form.querySelector( '[type="submit"]' );
			busy( submit, true );
			api( data.url + '/' + act, { product: parseInt( form.getAttribute( 'data-product' ), 10 ) || 0 } ).then( function ( res ) {
				busy( submit, false );
				if ( ! res.ok && ! ( res.data && res.data.message ) ) {
					res.data = { message: data.i18n.error };
				}
				show( res );
				poll();
			} );
		} );
		poll();
	}

	/*
	 * Start.
	 */

	function init() {
		var panel = document.getElementById( 'alg-wc-aep-ai-text' ),
			run = document.querySelector( '[data-alg-wc-aep-ai-run]' );

		if ( 'product' === cfg.screen ) {
			if ( window.algWcAepShops ) {
				editor( window.algWcAepShops );
			}
			document.addEventListener( 'alg-wc-aep-shops-ready', function ( event ) {
				editor( event.detail );
			} );
			if ( panel ) {
				textPanel( panel );
			}
		}
		document.addEventListener( 'click', function ( event ) {
			var trigger = event.target.closest ? event.target.closest( '[data-alg-wc-aep-ai="link-note"]' ) : null;
			if ( trigger ) {
				event.preventDefault();
				linkNote( trigger );
			}
		} );
		if ( run ) {
			runScreen( run );
		}
	}

	if ( 'loading' === document.readyState ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
}() );

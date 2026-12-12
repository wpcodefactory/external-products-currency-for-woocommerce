/**
 * Affiliate & External Products: the settings screen.
 *
 * Switches say On or Off, the save bar says when something changed, the ready wordings fill their text field, the
 * currency example follows the choices and "Cancel" closes the "Restore defaults" question. The screen works without
 * it: every control is a real form field.
 *
 * @version 2.7.0
 * @since   2.7.0
 */
( function () {
	'use strict';

	var app = document.querySelector( '.alg-wc-aep-app' );
	if ( ! app ) {
		return;
	}

	function all( selector, root ) {
		return Array.prototype.slice.call( ( root || document ).querySelectorAll( selector ) );
	}

	// Switches: one On/Off word beside each.
	function state( input ) {
		var label = input.closest( '.toggle' ),
			text = label ? label.querySelector( '.state' ) : null;
		if ( text ) {
			text.textContent = input.checked ? ( text.getAttribute( 'data-on' ) || 'On' ) : ( text.getAttribute( 'data-off' ) || 'Off' );
		}
	}
	all( '.toggle input[type="checkbox"]', app ).forEach( function ( input ) {
		input.addEventListener( 'change', function () {
			state( input );
		} );
	} );

	// Unsaved changes.
	var form = document.getElementById( 'mainform' ),
		dirty = app.querySelector( '[data-alg-wc-aep-dirty]' );
	function changed() {
		if ( dirty ) {
			dirty.hidden = false;
		}
	}
	if ( form ) {
		form.addEventListener( 'input', changed );
		form.addEventListener( 'change', changed );
	}

	// Ready wordings fill their text field.
	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '[data-alg-wc-aep-fill]' ) : null,
			field;
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		field = document.getElementById( button.getAttribute( 'data-alg-wc-aep-fill-target' ) );
		if ( field ) {
			field.value = button.getAttribute( 'data-alg-wc-aep-fill' );
			field.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			field.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			field.focus();
		}
	} );

	// Currency example: "Shoppers see: 389.00 USD".
	var example = app.querySelector( '[data-alg-wc-aep-example]' );
	if ( example ) {
		var cfg = {};
		try {
			cfg = JSON.parse( example.getAttribute( 'data-alg-wc-aep-example' ) || '{}' );
		} catch ( e ) {
			cfg = {};
		}
		var template = document.getElementById( 'alg_wc_external_products_currency_symbol' ),
			custom = document.getElementById( 'alg_wc_external_products_currency_symbol_enabled' ),
			allOn = document.getElementById( 'alg_wc_external_products_currency_all_products_enabled' ),
			code = document.getElementById( 'alg_wc_external_products_currency_all_products' );
		var update = function () {
			var currency = ( allOn && allOn.checked && code ) ? code.value : cfg.store,
				symbol = ( cfg.symbols && cfg.symbols[ currency ] ) ? cfg.symbols[ currency ] : currency,
				sign = symbol;
			if ( custom && custom.checked && template ) {
				sign = template.value.split( '%currency_symbol%' ).join( symbol ).split( '%currency_code%' ).join( currency );
			}
			example.textContent = ( cfg.format || '%1$s%2$s' ).replace( '%1$s', function () {
				return sign;
			} ).replace( '%2$s', function () {
				return cfg.amount || '';
			} );
		};
		[ template, custom, allOn, code ].forEach( function ( el ) {
			if ( el ) {
				el.addEventListener( 'input', update );
				el.addEventListener( 'change', update );
			}
		} );
		update();
	}

	// "Restore defaults": Cancel closes the question.
	all( '[data-alg-wc-aep-close]', app ).forEach( function ( button ) {
		button.hidden = false;
		button.addEventListener( 'click', function () {
			var box = button.closest( 'details' );
			if ( box ) {
				box.open = false;
				var summary = box.querySelector( 'summary' );
				if ( summary ) {
					summary.focus();
				}
			}
		} );
	} );
}() );

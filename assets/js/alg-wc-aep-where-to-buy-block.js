/**
 * Where to buy block: the block editor side (plain JavaScript, no build step).
 *
 * Pick a product (External/Affiliate, plus the types added through `alg_wc_aep_where_to_buy_block_product_types`)
 * through a Store API search, the layout and the heading; the preview is the block as the site prints it. Without a
 * product, a product template uses the product of the page.
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

( function ( wp ) {
	'use strict';

	if ( ! wp || ! wp.blocks || ! wp.element ) {
		return;
	}

	var el               = wp.element.createElement;
	var Fragment         = wp.element.Fragment;
	var useState         = wp.element.useState;
	var useEffect        = wp.element.useEffect;
	var __               = wp.i18n.__;
	var sprintf          = wp.i18n.sprintf;
	var blockEditor      = wp.blockEditor;
	var components       = wp.components;
	var ServerSideRender = wp.serverSideRender;
	var apiFetch         = wp.apiFetch;
	var addQueryArgs     = wp.url.addQueryArgs;
	var decode           = wp.htmlEntities.decodeEntities;
	var BLOCK            = 'alg-wc-aep/where-to-buy';
	var data             = window.algWcAepWhereToBuyBlock || { layouts: [], layout: 'buttons', heading: '', defaultHeading: '' };
	var types            = Array.isArray( data.types ) && data.types.length ? data.types : [ 'external' ];
	var affiliateOnly    = 1 === types.length;

	/**
	 * Product name as plain text.
	 *
	 * @param {Object} product Store API product.
	 * @return {string} Name.
	 */
	function productName( product ) {
		return decode( product && product.name ? String( product.name ) : '' );
	}

	/**
	 * Name of a layout.
	 *
	 * @param {string} value Layout.
	 * @return {string} Name.
	 */
	function layoutName( value ) {
		var found = ( data.layouts || [] ).filter( function ( layout ) {
			return layout.value === value;
		} );
		return found.length ? found[ 0 ].label : value;
	}

	/**
	 * Product search: products of the block's types (External/Affiliate by default) by name or SKU.
	 *
	 * @param {Object}   props          Props.
	 * @param {Function} props.onSelect Called with the chosen product.
	 * @return {Object} Element.
	 */
	function ProductSearch( props ) {
		var searchState  = useState( '' );
		var search       = searchState[ 0 ];
		var setSearch    = searchState[ 1 ];
		var resultsState = useState( [] );
		var results      = resultsState[ 0 ];
		var setResults   = resultsState[ 1 ];
		var busyState    = useState( false );
		var busy         = busyState[ 0 ];
		var setBusy      = busyState[ 1 ];
		var errorState   = useState( '' );
		var error        = errorState[ 0 ];
		var setError     = errorState[ 1 ];
		var term         = search.trim();

		useEffect(
			function () {
				var cancelled = false;
				var timer;
				if ( term.length < 2 ) {
					setResults( [] );
					setError( '' );
					return undefined;
				}
				timer = setTimeout( function () {
					setBusy( true );
					apiFetch( {
						path: addQueryArgs( '/wc/store/v1/products', 1 < types.length ? { search: term, per_page: 20 } : { search: term, type: 'external', per_page: 20 } ),
					} ).then( function ( items ) {
						if ( ! cancelled ) {
							setResults( Array.isArray( items ) ? items.filter( function ( item ) {
								return item && -1 !== types.indexOf( item.type );
							} ) : [] );
							setError( '' );
							setBusy( false );
						}
					} ).catch( function () {
						if ( ! cancelled ) {
							setResults( [] );
							setError( __( 'Products could not be loaded. Please try again.', 'external-products-currency-for-woocommerce' ) );
							setBusy( false );
						}
					} );
				}, 300 );
				return function () {
					cancelled = true;
					clearTimeout( timer );
				};
			},
			[ term ]
		);

		return el(
			'div',
			{ className: 'alg-wc-aep-wtb-search' },
			el( components.SearchControl, {
				label: affiliateOnly ? __( 'Search affiliate products', 'external-products-currency-for-woocommerce' ) : __( 'Search products', 'external-products-currency-for-woocommerce' ),
				placeholder: __( 'Product name', 'external-products-currency-for-woocommerce' ),
				value: search,
				onChange: setSearch,
				__nextHasNoMarginBottom: true,
			} ),
			busy ? el( components.Spinner, null ) : null,
			error ? el( 'p', { role: 'alert' }, error ) : null,
			! busy && ! error && term.length >= 2 && ! results.length ?
				el( 'p', null, affiliateOnly ? __( 'No External/Affiliate product found.', 'external-products-currency-for-woocommerce' ) : __( 'No product found.', 'external-products-currency-for-woocommerce' ) ) :
				null,
			results.length ?
				el(
					'ul',
					{ className: 'alg-wc-aep-wtb-results', style: { listStyle: 'none', margin: '8px 0 0', padding: 0 } },
					results.map( function ( item ) {
						return el(
							'li',
							{ key: item.id, style: { margin: '0 0 4px' } },
							el(
								components.Button,
								{
									variant: 'secondary',
									className: 'alg-wc-aep-wtb-result',
									onClick: function () {
										props.onSelect( item );
										setSearch( '' );
									},
								},
								/* translators: %d: Product ID. */
								productName( item ) || sprintf( __( 'Product %d', 'external-products-currency-for-woocommerce' ), item.id )
							)
						);
					} )
				) :
				null
		);
	}

	/**
	 * Edit.
	 *
	 * @param {Object} props Block props.
	 * @return {Object} Element.
	 */
	function Edit( props ) {
		var attributes    = props.attributes;
		var setAttributes = props.setAttributes;
		var context       = props.context || {};
		var inProduct     = 'product' === context.postType;
		var nameState     = useState( '' );
		var name          = nameState[ 0 ];
		var setName       = nameState[ 1 ];
		var blockProps    = blockEditor.useBlockProps();
		var fromSettings  = data.heading || '';
		var hasHeading    = ( undefined === attributes.heading ? '' !== fromSettings : '' !== attributes.heading );
		var productId     = parseInt( attributes.productId, 10 ) || 0;
		var layouts       = [
			{
				value: '',
				/* translators: %s: Layout of product pages, e.g. Buttons. */
				label: sprintf( __( 'As on product pages (%s)', 'external-products-currency-for-woocommerce' ), layoutName( data.layout ) ),
			},
		].concat( data.layouts || [] );
		var choose = function ( item ) {
			setName( productName( item ) );
			setAttributes( { productId: parseInt( item.id, 10 ) || 0 } );
		};
		var body;

		useEffect(
			function () {
				var cancelled = false;
				if ( ! productId ) {
					setName( '' );
					return undefined;
				}
				apiFetch( { path: '/wc/store/v1/products/' + productId } ).then( function ( product ) {
					if ( ! cancelled ) {
						setName( productName( product ) );
					}
				} ).catch( function () {
					if ( ! cancelled ) {
						setName( '' );
					}
				} );
				return function () {
					cancelled = true;
				};
			},
			[ productId ]
		);

		if ( ! productId && ! inProduct ) {
			body = el(
				components.Placeholder,
				{
					icon: 'store',
					label: __( 'Where to buy', 'external-products-currency-for-woocommerce' ),
					instructions: affiliateOnly ? __( 'Pick an External/Affiliate product to show its shops.', 'external-products-currency-for-woocommerce' ) : __( 'Pick a product to show its shops.', 'external-products-currency-for-woocommerce' ),
				},
				el( ProductSearch, { onSelect: choose } )
			);
		} else {
			body = el(
				components.Disabled,
				null,
				el( ServerSideRender, {
					block: BLOCK,
					attributes: attributes,
					skipBlockSupportAttributes: true,
				} )
			);
		}

		return el(
			Fragment,
			null,
			el(
				blockEditor.InspectorControls,
				null,
				el(
					components.PanelBody,
					{ title: __( 'Product', 'external-products-currency-for-woocommerce' ), initialOpen: true },
					el(
						'p',
						{ className: 'alg-wc-aep-wtb-chosen' },
						productId ?
							/* translators: %s: Product name. */
							sprintf( __( 'Shows: %s', 'external-products-currency-for-woocommerce' ), name || sprintf( __( 'Product %d', 'external-products-currency-for-woocommerce' ), productId ) ) :
							( inProduct ? __( 'Shows the product of this page.', 'external-products-currency-for-woocommerce' ) : __( 'No product chosen yet.', 'external-products-currency-for-woocommerce' ) )
					),
					el( ProductSearch, { onSelect: choose } ),
					productId ?
						el(
							components.Button,
							{
								variant: 'link',
								isDestructive: true,
								onClick: function () {
									setAttributes( { productId: 0 } );
								},
							},
							inProduct ? __( 'Use the product of this page', 'external-products-currency-for-woocommerce' ) : __( 'Remove the product', 'external-products-currency-for-woocommerce' )
						) :
						null
				),
				el(
					components.PanelBody,
					{ title: __( 'Display', 'external-products-currency-for-woocommerce' ), initialOpen: true },
					el( components.SelectControl, {
						label: __( 'How shoppers pick a shop', 'external-products-currency-for-woocommerce' ),
						value: attributes.layout || '',
						options: layouts,
						onChange: function ( value ) {
							setAttributes( { layout: value } );
						},
						__nextHasNoMarginBottom: true,
						__next40pxDefaultSize: true,
					} ),
					el( components.ToggleControl, {
						label: __( 'Show a heading', 'external-products-currency-for-woocommerce' ),
						checked: hasHeading,
						onChange: function ( on ) {
							if ( ! on ) {
								setAttributes( { heading: '' } );
							} else {
								setAttributes( { heading: fromSettings ? undefined : ( data.defaultHeading || __( 'Where to buy', 'external-products-currency-for-woocommerce' ) ) } );
							}
						},
						__nextHasNoMarginBottom: true,
					} ),
					hasHeading ?
						el( components.TextControl, {
							label: __( 'Heading', 'external-products-currency-for-woocommerce' ),
							value: attributes.heading || '',
							placeholder: fromSettings,
							help: fromSettings ? __( 'Leave it empty to use the heading from the settings.', 'external-products-currency-for-woocommerce' ) : '',
							onChange: function ( value ) {
								setAttributes( { heading: value ? value : ( fromSettings ? undefined : '' ) } );
							},
							__nextHasNoMarginBottom: true,
							__next40pxDefaultSize: true,
						} ) :
						null
				)
			),
			el( 'div', blockProps, body )
		);
	}

	wp.blocks.registerBlockType( BLOCK, {
		edit: Edit,
		save: function () {
			return null;
		},
	} );
}( window.wp ) );

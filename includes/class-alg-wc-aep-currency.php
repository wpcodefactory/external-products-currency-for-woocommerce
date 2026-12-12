<?php
/**
 * Advanced External Products for WooCommerce - Currency Class
 *
 * @version 2.7.0
 * @since   2.3.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Currency' ) ) :

	/**
	 * Alg_WC_AEP_Currency class.
	 *
	 * The currency changes only while an external product's own price is built: its price HTML (single, lists,
	 * blocks, Store API), its structured data offer, its Store API prices and the price labels on its edit screen.
	 * Never page-wide: the store's own products, cart, mini cart and totals keep the store currency.
	 *
	 * @version 2.7.0
	 * @since   2.3.0
	 */
	class Alg_WC_AEP_Currency {

		/**
		 * Product context: the products whose own price is being built, innermost last.
		 *
		 * A `null` entry masks an outer product, e.g. an own product's price built inside an external product's price
		 * filters keeps the store currency.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var array
		 */
		protected $context = array();

		/**
		 * True while the product currency is looked up (guards against loops through other filters).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var bool
		 */
		protected $busy = false;

		/**
		 * True while the price labels of an external product's edit screen are printed.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var bool
		 */
		protected $admin_pricing = false;

		/**
		 * Product classes that use WooCommerce's own `get_price_html()` (class name => bool).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var array
		 */
		protected $core_price_html = array();

		/**
		 * Per-product currency (the "Partner currency" field), while "Per product" is on.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var Alg_WC_AEP_Currency_Per_Product|null
		 */
		public $per_product = null;

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.3.0
		 *
		 * @todo (feature) Customizable currency symbol: per product?
		 * @todo (feature) Customizable price format (all products and per product)?
		 * @todo (feature) Option to set custom currency directly (e.g., virtual currency)?
		 */
		public function __construct() {
			// Hooks.
			add_filter( 'woocommerce_currency', array( $this, 'change_currency_code' ), PHP_INT_MAX );
			add_filter( 'woocommerce_currency_symbol', array( $this, 'change_currency_symbol' ), PHP_INT_MAX, 2 );

			// Product context: price HTML (first and last of the filter, so every price filter sees the product currency).
			add_filter( 'woocommerce_get_price_html', array( $this, 'price_html_start' ), PHP_INT_MIN, 2 );
			add_filter( 'woocommerce_get_price_html', array( $this, 'context_end' ), PHP_INT_MAX );

			// Product context: structured data offer.
			add_filter( 'woocommerce_structured_data_product_offer', array( $this, 'structured_data_offer_start' ), PHP_INT_MIN, 2 );
			add_filter( 'woocommerce_structured_data_product_offer', array( $this, 'context_end' ), PHP_INT_MAX );

			// Product context: Store API product prices.
			add_filter( 'rest_request_after_callbacks', array( $this, 'store_api_response' ), 10, 3 );

			// Product context: price labels on the product edit screen.
			if ( is_admin() ) {
				add_action( 'woocommerce_product_options_external', array( $this, 'admin_pricing_start' ), PHP_INT_MAX );
				add_action( 'woocommerce_product_options_general_product_data', array( $this, 'admin_pricing_end' ), PHP_INT_MIN );
			}

			// Per product (in free since 2.7.0; the Pro feature of 2.6.1, same meta).
			if ( 'yes' === get_option( 'alg_wc_external_products_currency_per_product_enabled', 'no' ) && ! alg_wc_aep_is_per_product_dormant( 'currency' ) ) {
				$this->per_product = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-currency-per-product.php';
			}

			// Module loaded action.
			do_action( 'alg_wc_aep_currency_module_loaded', $this );
		}

		/**
		 * Get product currency.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The external product.
		 *
		 * @return string|false The currency code, or false when the product keeps the store currency.
		 */
		public function get_product_currency( $product ) {
			$external_currency = apply_filters( 'alg_wc_advanced_external_products_currency', false, $product );
			if ( false !== $external_currency ) {
				return $external_currency;
			} elseif ( 'yes' === get_option( 'alg_wc_external_products_currency_all_products_enabled', 'no' ) ) {
				return get_option( 'alg_wc_external_products_currency_all_products', get_option( 'woocommerce_currency' ) );
			}

			return false;
		}

		/**
		 * Needs context: the product is external and its price looks different from the store's (currency or symbol).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param mixed $product The product.
		 *
		 * @return bool
		 */
		public function needs_context( $product ) {
			if (
				! is_a( $product, 'WC_Product' ) ||
				! alg_wc_aep_is_external_product( $product )
			) {
				return false;
			}

			if ( 'yes' === get_option( 'alg_wc_external_products_currency_symbol_enabled', 'no' ) ) {
				return true;
			}

			$this->busy = true;
			$currency   = $this->get_product_currency( $product );
			$this->busy = false;

			return ( false !== $currency );
		}

		/**
		 * Get context product.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return WC_Product|null The external product whose price is being built, if any.
		 */
		public function get_context_product() {
			$product = end( $this->context );
			return ( is_a( $product, 'WC_Product' ) ? $product : null );
		}

		/**
		 * Context end: closes the context opened at the start of the same filter.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param mixed $value The filtered value, returned unchanged.
		 *
		 * @return mixed
		 */
		public function context_end( $value ) {
			array_pop( $this->context );
			return $value;
		}

		/**
		 * Price HTML start: rebuilds an external product's price in its own currency and opens its context.
		 *
		 * An own product's price built while an external product's price is open (nested price filters) is rebuilt in
		 * the store currency.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string          $price_html The price HTML.
		 * @param WC_Product|null $product    The product.
		 *
		 * @return string
		 */
		public function price_html_start( $price_html, $product = null ) {
			if ( ! $this->needs_context( $product ) ) {
				$outer           = $this->get_context_product();
				$this->context[] = null;
				if ( null === $outer || ! is_a( $product, 'WC_Product' ) ) {
					return $price_html;
				}
				return $this->get_core_price_html( $product, $price_html );
			}

			$this->context[] = $product;

			return $this->get_core_price_html( $product, $price_html );
		}

		/**
		 * Get core price HTML: the price HTML as `WC_Product::get_price_html()` builds it, in the currency of the open
		 * context.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product    The product.
		 * @param string     $price_html The price HTML to keep when the product builds its price in its own way.
		 *
		 * @return string
		 */
		public function get_core_price_html( $product, $price_html ) {
			if (
				'' === $product->get_price() ||
				! $this->is_core_price_html( $product )
			) {
				return $price_html;
			}

			// Same as `WC_Product::get_price_html()`.
			if ( $product->is_on_sale() ) {
				return wc_format_sale_price(
					wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) ),
					wc_get_price_to_display( $product )
				) . $product->get_price_suffix();
			}

			return wc_price( wc_get_price_to_display( $product ) ) . $product->get_price_suffix();
		}

		/**
		 * Is core price HTML: the product class uses WooCommerce's own `get_price_html()`.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 *
		 * @return bool
		 */
		public function is_core_price_html( $product ) {
			$class = get_class( $product );
			if ( ! isset( $this->core_price_html[ $class ] ) ) {
				try {
					$method                          = new ReflectionMethod( $product, 'get_price_html' );
					$this->core_price_html[ $class ] = ( 'WC_Product' === $method->getDeclaringClass()->getName() );
				} catch ( ReflectionException $e ) {
					$this->core_price_html[ $class ] = false;
				}
			}
			return $this->core_price_html[ $class ];
		}

		/**
		 * Structured data offer start: the offer's `priceCurrency` values follow the product, and its context opens.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array           $markup_offer The offer markup.
		 * @param WC_Product|null $product      The product.
		 *
		 * @return array
		 */
		public function structured_data_offer_start( $markup_offer, $product = null ) {
			if ( ! is_array( $markup_offer ) || ! $this->needs_context( $product ) ) {
				$this->context[] = null;
				return $markup_offer;
			}

			$this->context[] = $product;

			return $this->set_price_currency( $markup_offer, get_woocommerce_currency() );
		}

		/**
		 * Set every `priceCurrency` value of a structured data array.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $data     Structured data.
		 * @param string $currency Currency code.
		 *
		 * @return array
		 */
		public function set_price_currency( $data, $currency ) {
			foreach ( $data as $key => $value ) {
				if ( 'priceCurrency' === $key ) {
					$data[ $key ] = $currency;
				} elseif ( is_array( $value ) ) {
					$data[ $key ] = $this->set_price_currency( $value, $currency );
				}
			}
			return $data;
		}

		/**
		 * Store API response: external products' prices in their own currency.
		 *
		 * Covers the product routes (all products, one product), over HTTP and internal requests. The cart and
		 * checkout routes keep the store currency.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param mixed           $response The response.
		 * @param mixed           $handler  The route handler.
		 * @param WP_REST_Request $request  The request.
		 *
		 * @return mixed
		 */
		public function store_api_response( $response, $handler, $request ) {
			if (
				! ( $response instanceof WP_REST_Response ) ||
				! ( $request instanceof WP_REST_Request ) ||
				! preg_match( '#^/wc/store(?:/v\d+)?/products(?:/|$)#', (string) $request->get_route() ) ||
				! class_exists( '\Automattic\WooCommerce\StoreApi\Formatters\CurrencyFormatter' )
			) {
				return $response;
			}

			$data = $response->get_data();
			if ( ! is_array( $data ) ) {
				return $response;
			}

			if ( isset( $data['id'], $data['prices'] ) ) {
				$data = $this->store_api_product( $data );
			} else {
				foreach ( $data as $key => $item ) {
					if ( is_array( $item ) && isset( $item['id'], $item['prices'] ) ) {
						$data[ $key ] = $this->store_api_product( $item );
					}
				}
			}

			$response->set_data( $data );

			return $response;
		}

		/**
		 * Store API product: currency fields of one product's prices.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $item Store API product data.
		 *
		 * @return array
		 */
		public function store_api_product( $item ) {
			if ( ! isset( $item['type'] ) || 'external' !== $item['type'] ) {
				return $item;
			}

			$product = wc_get_product( $item['id'] );
			if ( ! $this->needs_context( $product ) ) {
				return $item;
			}

			$is_object       = is_object( $item['prices'] );
			$this->context[] = $product;
			$formatter       = new \Automattic\WooCommerce\StoreApi\Formatters\CurrencyFormatter();
			$prices          = $formatter->format( (array) $item['prices'] );
			array_pop( $this->context );

			$item['prices'] = ( $is_object ? (object) $prices : $prices );

			return $item;
		}

		/**
		 * Admin pricing start: the price labels on an external product's edit screen show its currency.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function admin_pricing_start() {
			$product = alg_wc_aep_get_current_product();
			if ( $this->admin_pricing || ! $this->needs_context( $product ) ) {
				return;
			}

			$this->admin_pricing = true;
			$this->context[]     = $product;
		}

		/**
		 * Admin pricing end.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function admin_pricing_end() {
			if ( $this->admin_pricing ) {
				$this->admin_pricing = false;
				array_pop( $this->context );
			}
		}

		/**
		 * Change currency code.
		 *
		 * @version 2.7.0
		 * @since   1.0.0
		 *
		 * @param string $currency The current currency code.
		 *
		 * @return string The modified currency code.
		 */
		public function change_currency_code( $currency ) {
			$product = $this->get_context_product();
			if ( ! $product || $this->busy ) {
				return $currency;
			}

			$this->busy        = true;
			$external_currency = $this->get_product_currency( $product );
			$this->busy        = false;

			return ( false !== $external_currency ? $external_currency : $currency );
		}

		/**
		 * Change currency symbol.
		 *
		 * @version 2.7.0
		 * @since   2.1.0
		 *
		 * @param string $currency_symbol The current currency symbol.
		 * @param string $currency The current currency code.
		 *
		 * @return string The modified currency symbol.
		 */
		public function change_currency_symbol( $currency_symbol, $currency ) {
			if ( 'yes' !== get_option( 'alg_wc_external_products_currency_symbol_enabled', 'no' ) ) {
				return $currency_symbol;
			}
			if ( ! $this->get_context_product() ) {
				return $currency_symbol;
			}

			return str_replace(
				array( '%currency_symbol%', '%currency_code%' ),
				array( $currency_symbol, $currency ),
				get_option( 'alg_wc_external_products_currency_symbol', '%currency_symbol%' )
			);
		}
	}

endif;

return new Alg_WC_AEP_Currency();

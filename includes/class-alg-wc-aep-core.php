<?php
/**
 * Advanced External Products for WooCommerce - Core Class
 *
 * @version 2.7.0
 * @since   1.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Core' ) ) :

	/**
	 * Alg_WC_AEP_Core class.
	 *
	 * @version 2.7.0
	 * @since   1.0.0
	 */
	class Alg_WC_AEP_Core {

		/**
		 * Modules.
		 *
		 * @version 2.4.0
		 * @since   2.4.0
		 *
		 * @var array
		 */
		public $modules = array();

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   1.0.0
		 */
		public function __construct() {
			// Functions.
			require_once plugin_dir_path( __FILE__ ) . 'alg-wc-aep-functions.php';

			// Shops data (Where to buy rows).
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-shops.php';

			// Saved shops: name, website and tracking tag, offered in the Where to buy editor (Products > Saved shops).
			$this->modules['saved_shops'] = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-saved-shops.php';

			// Shops in the WooCommerce product CSV export and import.
			$this->modules['csv'] = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-csv.php';

			// Currency.
			if ( 'yes' === get_option( 'alg_wc_external_products_currency_enabled', 'yes' ) ) {
				$this->modules['currency'] = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-currency.php';
			}

			// Links.
			if ( 'yes' === get_option( 'alg_wc_external_products_links_enabled', 'yes' ) ) {
				$this->modules['links'] = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-links.php';
			}

			// Multiple product URLs.
			if ( 'yes' === get_option( 'alg_wc_external_products_multiple_urls_enabled', 'yes' ) ) {
				$this->modules['multiple_urls'] = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-multiple-urls.php';

				// The "Shops" column on Products.
				if ( is_admin() ) {
					$this->modules['products_column'] = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-products-column.php';
				}
			}

			// Where to buy in posts and pages: the shortcode and the block (registered even while shops are turned off).
			$this->modules['where_to_buy_posts'] = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-where-to-buy-posts.php';

			// Paid links: `rel="sponsored noopener"` on partner links (after the other modules, so its list filter runs last).
			$this->modules['paid_links'] = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-paid-links.php';

			// AI: find shops, write product text, name shops and the paid link note, on WPFactory AI credits.
			$this->modules['ai'] = require_once plugin_dir_path( __FILE__ ) . 'ai/class-alg-wc-aep-ai.php';

			// Core loaded action.
			do_action( 'alg_wc_advanced_external_products_core_loaded', $this );
		}
	}

endif;

return new Alg_WC_AEP_Core();

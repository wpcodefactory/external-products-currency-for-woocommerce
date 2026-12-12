<?php
/**
 * Advanced External Products for WooCommerce - Main Class
 *
 * @version 2.7.0
 * @since   1.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP' ) ) :

	/**
	 * Alg_WC_AEP class.
	 *
	 * @version 2.7.0
	 * @since   1.0.0
	 */
	final class Alg_WC_AEP {

		/**
		 * Plugin version.
		 *
		 * @version 1.0.0
		 * @since   1.0.0
		 *
		 * @var string
		 */
		public $version = ALG_WC_AEP_VERSION;

		/**
		 * Core.
		 *
		 * @version 2.5.0
		 * @since   2.5.0
		 *
		 * @var Alg_WC_AEP_Core
		 */
		public $core;

		/**
		 * Instance.
		 *
		 * @version 2.6.0
		 * @since   1.0.0
		 *
		 * @var Alg_WC_AEP
		 */
		protected static $instance = null;

		/**
		 * Main Alg_WC_AEP Instance.
		 *
		 * Ensures only one instance of Alg_WC_AEP is loaded or can be loaded.
		 *
		 * @version 2.6.0
		 * @since   1.0.0
		 *
		 * @static
		 *
		 * @return Alg_WC_AEP
		 */
		public static function instance() {
			if ( is_null( self::$instance ) ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Alg_WC_AEP Constructor.
		 *
		 * @version 2.7.0
		 * @since   1.0.0
		 *
		 * @access public
		 */
		public function __construct() {
			// Check for active WooCommerce plugin.
			if ( ! function_exists( 'WC' ) ) {
				return;
			}

			// Load libs (always: the AI library answers REST requests and scheduled jobs too).
			require_once plugin_dir_path( ALG_WC_AEP_FILE ) . 'vendor/autoload.php';

			// Declare compatibility with custom order tables for WooCommerce.
			add_action( 'before_woocommerce_init', array( $this, 'wc_declare_compatibility' ) );

			// Pro.
			if ( 'external-products-currency-for-woocommerce-pro.php' === basename( ALG_WC_AEP_FILE ) ) {
				require_once plugin_dir_path( __FILE__ ) . 'pro/class-alg-wc-aep-pro.php';
			}

			// Include required files.
			$this->includes();

			// Install type: stored on the first load after an update (an existing store), see `alg_wc_aep_is_legacy_store()`.
			alg_wc_aep_get_install_type();

			// Admin.
			if ( is_admin() ) {
				$this->admin();
			}
		}

		/**
		 * WC declare compatibility.
		 *
		 * @version 2.4.3
		 * @since   2.4.3
		 *
		 * @see https://developer.woocommerce.com/docs/features/high-performance-order-storage/recipe-book/
		 */
		public function wc_declare_compatibility() {
			if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
				$files = (
					defined( 'ALG_WC_AEP_FILE_FREE' ) ?
					array( ALG_WC_AEP_FILE, ALG_WC_AEP_FILE_FREE ) :
					array( ALG_WC_AEP_FILE )
				);
				foreach ( $files as $file ) {
					\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
						'custom_order_tables',
						$file,
						true
					);
				}
			}
		}

		/**
		 * Include required core files used in admin and on the frontend.
		 *
		 * @version 2.5.0
		 * @since   1.0.0
		 */
		public function includes() {
			// Core.
			$this->core = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-core.php';
		}

		/**
		 * Admin.
		 *
		 * @version 2.7.0
		 * @since   2.0.0
		 */
		public function admin() {
			// The house look of the plugin's admin parts, and the settings screen under the WPFactory menu.
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-admin-ui.php';
			require_once plugin_dir_path( __FILE__ ) . 'settings/class-alg-wc-aep-settings.php';

			// Action links.
			add_filter(
				'plugin_action_links_' . plugin_basename( ALG_WC_AEP_FILE ),
				array( $this, 'action_links' )
			);

			// "Recommendations" page.
			add_action(
				'init',
				array( $this, 'add_cross_selling_library' )
			);

			// Version update.
			if ( get_option( 'alg_wc_advanced_external_products_version', '' ) !== $this->version ) {
				add_action(
					'admin_init',
					array( $this, 'version_updated' )
				);
			}
		}

		/**
		 * Show action links on the plugin screen.
		 *
		 * @version 2.7.0
		 * @since   1.0.0
		 *
		 * @param mixed $links Plugin action links.
		 *
		 * @return array
		 */
		public function action_links( $links ) {
			$custom_links = array();

			$custom_links[] = '<a href="' . esc_url( Alg_WC_AEP_Admin_UI::settings_url() ) . '">' .
				__( 'Settings', 'external-products-currency-for-woocommerce' ) .
			'</a>';

			if ( 'external-products-currency-for-woocommerce.php' === basename( ALG_WC_AEP_FILE ) ) {
				$custom_links[] = '<a target="_blank" style="font-weight: bold; color: green;" href="https://wpfactory.com/item/advanced-external-products-for-woocommerce/">' .
					__( 'Go Pro', 'external-products-currency-for-woocommerce' ) .
				'</a>';
			}

			return array_merge( $custom_links, $links );
		}

		/**
		 * Add cross selling library.
		 *
		 * @version 2.5.0
		 * @since   2.5.0
		 */
		public function add_cross_selling_library() {
			if ( ! class_exists( '\WPFactory\WPFactory_Cross_Selling\WPFactory_Cross_Selling' ) ) {
				return;
			}

			$cross_selling = new \WPFactory\WPFactory_Cross_Selling\WPFactory_Cross_Selling();
			$cross_selling->setup( array( 'plugin_file_path' => ALG_WC_AEP_FILE ) );
			$cross_selling->init();
		}

		/**
		 * Version updated.
		 *
		 * @version 2.0.0
		 * @since   2.0.0
		 */
		public function version_updated() {
			update_option( 'alg_wc_advanced_external_products_version', $this->version );
		}

		/**
		 * Get the plugin url.
		 *
		 * @version 2.2.0
		 * @since   1.0.0
		 *
		 * @return string
		 */
		public function plugin_url() {
			return untrailingslashit( plugin_dir_url( ALG_WC_AEP_FILE ) );
		}

		/**
		 * Get the plugin path.
		 *
		 * @version 2.2.0
		 * @since   1.0.0
		 *
		 * @return string
		 */
		public function plugin_path() {
			return untrailingslashit( plugin_dir_path( ALG_WC_AEP_FILE ) );
		}
	}

endif;

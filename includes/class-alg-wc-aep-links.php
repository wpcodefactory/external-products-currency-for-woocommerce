<?php
/**
 * Advanced External Products for WooCommerce - Links Class
 *
 * @version 2.7.0
 * @since   2.3.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Links' ) ) :

	/**
	 * Alg_WC_AEP_Links class.
	 *
	 * @version 2.7.0
	 * @since   2.3.0
	 */
	class Alg_WC_AEP_Links {

		/**
		 * Add-to-cart form started.
		 *
		 * @version 2.5.0
		 * @since   2.5.0
		 *
		 * @var bool
		 */
		public $add_to_cart_form_started;

		/**
		 * Storefront sticky add-to-cart bar started.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var bool
		 */
		public $sticky_started = false;

		/**
		 * Per-product new tab (the "Open in a new tab" fields), while "Per product" is on.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var Alg_WC_AEP_Links_Per_Product|null
		 */
		public $per_product = null;

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.3.0
		 *
		 * @todo (dev) Alternative way for opening link in new tab (e.g., replace whole `external.php` template)?
		 */
		public function __construct() {
			// Hooks.
			add_action( 'woocommerce_before_add_to_cart_form', array( $this, 'add_to_cart_single_start' ) );
			add_action( 'woocommerce_after_add_to_cart_form', array( $this, 'add_to_cart_single_end' ) );
			add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'add_to_cart_loop' ), PHP_INT_MAX, 2 );

			// Storefront sticky add-to-cart bar (printed at priority 999).
			add_action( 'storefront_after_footer', array( $this, 'sticky_start' ), 998 );
			add_action( 'storefront_after_footer', array( $this, 'sticky_end' ), 1000 );

			// Per product (in free since 2.7.0; the Pro feature of 2.6.1, same meta).
			if (
				(
					'yes' === get_option( 'alg_wc_external_products_link_per_product_single_enabled', 'no' ) ||
					'yes' === get_option( 'alg_wc_external_products_link_per_product_loop_enabled', 'no' )
				) &&
				! alg_wc_aep_is_per_product_dormant( 'links' )
			) {
				$this->per_product = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-links-per-product.php';
			}

			// Module loaded action.
			do_action( 'alg_wc_aep_links_module_loaded', $this );
		}

		/**
		 * Is new tab: should this external product's link open in a new tab?
		 *
		 * The per-product choice comes first, then the setting for all products (on by default for new installs).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product, or false for the current product.
		 * @param string           $place   "single" or "loop".
		 *
		 * @return bool
		 */
		public function is_new_tab( $product = false, $place = 'single' ) {
			$product = ( is_a( $product, 'WC_Product' ) ? $product : alg_wc_aep_get_current_product() );

			if ( 'loop' === $place ) {
				$value = ( 'no' !== get_option( 'alg_wc_external_products_link_new_tab_loop_enabled', alg_wc_aep_get_new_tab_default() ) );
				return (bool) apply_filters( 'alg_wc_advanced_external_products_link_loop', $value, $product );
			}

			$value = ( 'no' !== get_option( 'alg_wc_external_products_link_new_tab_single_enabled', alg_wc_aep_get_new_tab_default() ) );
			return (bool) apply_filters( 'alg_wc_advanced_external_products_link_single', $value, $product );
		}

		/**
		 * Add-to-cart loop.
		 *
		 * A link that opens in a new tab says so to screen readers: " (opens in a new tab)", visually hidden.
		 *
		 * @version 2.7.0
		 * @since   2.0.0
		 *
		 * @param string     $link    The add-to-cart link HTML.
		 * @param WC_Product $product The product object.
		 *
		 * @return string Modified add-to-cart link HTML.
		 */
		public function add_to_cart_loop( $link, $product ) {
			if ( alg_wc_aep_is_external_product( $product ) ) {
				if ( ! $this->is_new_tab( $product, 'loop' ) ) {
					return $link;
				}
				return alg_wc_aep_add_new_tab_hint( str_replace( '<a', '<a target="_blank"', $link ), 'a' );
			}
			return $link;
		}

		/**
		 * Add-to-cart single start.
		 *
		 * @version 2.7.0
		 * @since   2.0.0
		 */
		public function add_to_cart_single_start() {
			if ( alg_wc_aep_is_external_product() ) {
				if ( ! $this->is_new_tab( false, 'single' ) ) {
					return;
				}
				$this->add_to_cart_form_started = true;
				ob_start();
			}
		}

		/**
		 * Add-to-cart single end.
		 *
		 * The shop button says so to screen readers: " (opens in a new tab)", visually hidden.
		 *
		 * @version 2.7.0
		 * @since   2.0.0
		 */
		public function add_to_cart_single_end() {
			if (
				alg_wc_aep_is_external_product() &&
				! empty( $this->add_to_cart_form_started )
			) {
				$output = ob_get_clean();
				$output = alg_wc_aep_add_new_tab_hint( str_replace( '<form', '<form target="_blank"', $output ), 'button' );
				echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				$this->add_to_cart_form_started = false;
			}
		}

		/**
		 * Sticky start: Storefront's sticky add-to-cart bar on an external product page.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function sticky_start() {
			if (
				function_exists( 'is_product' ) && is_product() &&
				alg_wc_aep_is_external_product() &&
				$this->is_new_tab( false, 'single' )
			) {
				$this->sticky_started = true;
				ob_start();
			}
		}

		/**
		 * Sticky end: the bar's button follows the new tab setting, and says so to screen readers.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function sticky_end() {
			if ( $this->sticky_started ) {
				$this->sticky_started = false;
				$output               = ob_get_clean();
				$output               = preg_replace_callback(
					'~<a\b[^>]*class="storefront-sticky-add-to-cart__content-button[^>]*>.*?</a>~is',
					function ( $m ) {
						return alg_wc_aep_add_new_tab_hint( str_replace( 'class="storefront-sticky-add-to-cart__content-button', 'target="_blank" class="storefront-sticky-add-to-cart__content-button', $m[0] ), 'a' );
					},
					$output
				);
				echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}

endif;

return new Alg_WC_AEP_Links();

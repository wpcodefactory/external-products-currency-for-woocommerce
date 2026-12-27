<?php
/**
 * Advanced External Products for WooCommerce - Links Section Settings
 *
 * @version 2.7.0
 * @since   2.3.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products\Settings
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Settings_Links' ) ) :

	/**
	 * Alg_WC_AEP_Settings_Links class.
	 *
	 * @version 2.7.0
	 * @since   2.3.0
	 */
	class Alg_WC_AEP_Settings_Links extends Alg_WC_AEP_Settings_Section {

		/**
		 * Constructor.
		 *
		 * @version 2.5.0
		 * @since   2.3.0
		 */
		public function __construct() {
			$this->id   = 'links';
			$this->desc = __( 'Links', 'external-products-currency-for-woocommerce' );
			parent::__construct();
		}

		/**
		 * Get settings.
		 *
		 * The switch of the whole part (`alg_wc_aep_module`) shows only while it is off.
		 *
		 * @version 2.8.1
		 * @since   2.3.0
		 */
		public function get_settings() {
			// A free store that moved from Pro before 2.7.0: the per-product boxes show off until they are saved.
			$dormant = alg_wc_aep_is_per_product_dormant( 'links' );
			/**
			 * Filters the fields of the Links card of the settings screen.
			 *
			 * @since 2.7.0
			 *
			 * @param array $settings Fields.
			 */
			return (array) apply_filters( 'alg_wc_aep_links_settings', array(
				array(
					'title' => __( 'Links', 'external-products-currency-for-woocommerce' ),
					'desc'  => __( 'Open partner shops in a new tab, so your store stays open.', 'external-products-currency-for-woocommerce' ),
					'type'  => 'title',
					'id'    => 'alg_wc_external_products_link_options',
				),
				array(
					'title'             => __( 'Links are turned off.', 'external-products-currency-for-woocommerce' ),
					'desc'              => (
						alg_wc_aep_is_paid_links_on() ?
						__( 'Partner links open in the same tab. They are still marked as paid. Turn Links on to use the settings below.', 'external-products-currency-for-woocommerce' ) :
						__( 'Partner links open in the same tab and are not marked as paid. Turn them on to use the settings below.', 'external-products-currency-for-woocommerce' )
					),
					'id'                => 'alg_wc_external_products_links_enabled',
					'default'           => 'yes',
					'type'              => 'checkbox',
					'alg_wc_aep_module' => true,
				),
				array(
					'type' => 'sectionend',
					'id'   => 'alg_wc_external_products_link_options',
				),

				array(
					'title' => __( 'Open partner shops in a new tab', 'external-products-currency-for-woocommerce' ),
					'type'  => 'title',
					'id'    => 'alg_wc_external_products_links_all_products_options',
				),
				array(
					'title'   => __( 'On product pages', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'The buy button and every shop on the product page. Screen readers hear "opens in a new tab".', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_link_new_tab_single_enabled',
					'default' => alg_wc_aep_get_new_tab_default(),
					'type'    => 'checkbox',
				),
				array(
					'title'   => __( 'In shop and category lists', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'The buttons on product cards in your shop, categories and product blocks.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_link_new_tab_loop_enabled',
					'default' => alg_wc_aep_get_new_tab_default(),
					'type'    => 'checkbox',
				),
				array(
					'type' => 'sectionend',
					'id'   => 'alg_wc_external_products_links_all_products_options',
				),

				array(
					'title' => __( 'Paid links', 'external-products-currency-for-woocommerce' ),
					'type'  => 'title',
					'id'    => 'alg_wc_external_products_links_paid_options',
				),
				array(
					'title'   => __( 'Mark links as paid', 'external-products-currency-for-woocommerce' ),
					'desc'    => sprintf(
						/* translators: %s: rel="sponsored noopener" */
						__( 'Adds %s to every partner link, the way Google asks sites to mark affiliate links.', 'external-products-currency-for-woocommerce' ),
						'<code>rel="sponsored noopener"</code>'
					),
					'id'      => 'alg_wc_external_products_link_paid_enabled',
					'default' => alg_wc_aep_get_paid_links_default(),
					'type'    => 'checkbox',
				),
				array(
					'type' => 'sectionend',
					'id'   => 'alg_wc_external_products_links_paid_options',
				),

				array(
					'title' => __( 'Each product', 'external-products-currency-for-woocommerce' ),
					'type'  => 'title',
					'id'    => 'alg_wc_external_products_links_per_product_options',
				) + ( $dormant ? array( 'desc' => '<span class="alg-wc-aep-per-product-dormant">' . esc_html( __( 'Turned off after moving from Pro. Tick and save to use your saved product values again.', 'external-products-currency-for-woocommerce' ) ) . '</span>' ) : array() ),
				array(
					'title'   => __( 'Let each product choose for its product page', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'Adds an "Open in a new tab on the product page" field to each affiliate product (General tab), so one product can differ from the setting above.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_link_per_product_single_enabled',
					'default' => 'no',
					'type'    => 'checkbox',
				) + ( $dormant ? array( 'value' => 'no' ) : array() ),
				array(
					'title'   => __( 'Let each product choose for shop lists', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'Adds an "Open in a new tab in shop lists" field to each affiliate product (General tab), so one product can differ from the setting above.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_link_per_product_loop_enabled',
					'default' => 'no',
					'type'    => 'checkbox',
				) + ( $dormant ? array( 'value' => 'no' ) : array() ),
				array(
					'type' => 'sectionend',
					'id'   => 'alg_wc_external_products_links_per_product_options',
				),

			) );
		}
	}

endif;

return new Alg_WC_AEP_Settings_Links();

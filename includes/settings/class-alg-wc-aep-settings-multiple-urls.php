<?php
/**
 * Advanced External Products for WooCommerce - Multiple URLs Section Settings
 *
 * @version 2.7.0
 * @since   2.3.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products\Settings
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Settings_Multiple_URLs' ) ) :

	/**
	 * Alg_WC_AEP_Settings_Multiple_URLs class.
	 *
	 * @version 2.7.0
	 * @since   2.3.0
	 */
	class Alg_WC_AEP_Settings_Multiple_URLs extends Alg_WC_AEP_Settings_Section {

		/**
		 * Constructor.
		 *
		 * @version 2.3.0
		 * @since   2.3.0
		 */
		public function __construct() {
			$this->id   = 'multiple-urls';
			$this->desc = __( 'Multiple URLs', 'external-products-currency-for-woocommerce' );
			parent::__construct();
		}

		/**
		 * Get settings.
		 *
		 * Product pages: the layout ("Buttons" and "List with prices"; Pro adds "Dropdown"), the heading above the shops
		 * and the paid link note. Existing stores keep their 2.6.1 output: buttons, no heading, no note. New installs
		 * show the shops on product pages and in lists. Pro adds its own controls through `alg_wc_aep_multiple_urls_settings`.
		 * The switch of the whole part (`alg_wc_aep_module`) shows only while it is off.
		 *
		 * @version 2.7.0
		 * @since   2.3.0
		 */
		public function get_settings() {
			$settings = array(
				array(
					'title' => __( 'Where to buy', 'external-products-currency-for-woocommerce' ),
					'desc'  => __( 'List more shops on each affiliate product. You add the shops on the product, in its Where to buy tab.', 'external-products-currency-for-woocommerce' ),
					'type'  => 'title',
					'id'    => 'alg_wc_external_products_multiple_urls_options',
				),
				array(
					'title'             => __( 'Where to buy is turned off.', 'external-products-currency-for-woocommerce' ),
					'desc'              => __( 'Products show only their own buy button, and the Where to buy tab is hidden. Turn it on to use the settings below.', 'external-products-currency-for-woocommerce' ),
					'id'                => 'alg_wc_external_products_multiple_urls_enabled',
					'default'           => 'yes',
					'type'              => 'checkbox',
					'alg_wc_aep_module' => true,
				),
				array(
					'type' => 'sectionend',
					'id'   => 'alg_wc_external_products_multiple_urls_options',
				),

				array(
					'title' => __( 'Product pages', 'external-products-currency-for-woocommerce' ),
					'type'  => 'title',
					'id'    => 'alg_wc_external_products_multiple_urls_single_options',
				),
				array(
					'title'   => __( 'Show the shops on product pages', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'Every shop you added to a product shows under its buy button.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_multiple_urls_single_enabled',
					'default' => alg_wc_aep_get_where_to_buy_default(),
					'type'    => 'checkbox',
				),
				array(
					'title'   => __( 'How shoppers pick a shop', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'Buttons: one button per shop. List with prices: each shop with its price and a button.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_multiple_urls_single_template',
					'default' => 'buttons',
					'type'    => 'radio',
					'options' => alg_wc_aep_get_single_layouts(),
				),
				array(
					'title'   => __( 'Heading above the shops', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'Leave it empty to show no heading.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_multiple_urls_single_heading',
					'default' => alg_wc_aep_get_default_heading(),
					'type'    => 'text',
				),
				array(
					'title'   => __( 'Paid link note', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'Show a short line under the shops, for example "Paid links". You choose the wording for your country.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_paid_note_enabled',
					'default' => 'no',
					'type'    => 'checkbox',
				),
				array(
					'title'                 => __( 'Paid link note text', 'external-products-currency-for-woocommerce' ),
					'desc'                  => $this->get_paid_note_choices_html(),
					'id'                    => 'alg_wc_external_products_paid_note_text',
					'default'               => alg_wc_aep_get_paid_note_choices()['paid']['text'],
					'type'                  => 'textarea',
					'custom_attributes'     => array( 'rows' => 2 ),
					'alg_wc_aep_parent'     => 'alg_wc_external_products_paid_note_enabled',
					'alg_wc_aep_hide_label' => true,
				),
				array(
					'type' => 'sectionend',
					'id'   => 'alg_wc_external_products_multiple_urls_single_options',
				),

				array(
					'title' => __( 'Shop and category lists', 'external-products-currency-for-woocommerce' ),
					'type'  => 'title',
					'id'    => 'alg_wc_external_products_multiple_urls_loop_options',
				),
				array(
					'title'   => __( 'Show the shops in shop and category lists', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'On the product cards of your shop and category pages.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_multiple_urls_loop_enabled',
					'default' => alg_wc_aep_get_where_to_buy_default(),
					'type'    => 'checkbox',
				),
				array(
					'title'   => __( 'Also in related products, upsells and product blocks', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'For block themes and product blocks on any page. Classic themes show the shops in every list, related products and upsells included, with the setting above.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_multiple_urls_blocks_enabled',
					'default' => alg_wc_aep_get_product_blocks_default(),
					'type'    => 'checkbox',
				),
				array(
					'title'   => __( 'In shop and category lists, show', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'The "More shops" link opens the product page at its shops and keeps product cards the same height. It needs the shops on product pages; without them lists show all shops.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_multiple_urls_loop_display',
					'default' => alg_wc_aep_get_lists_display_default(),
					'type'    => 'radio',
					'options' => alg_wc_aep_get_lists_displays(),
				),
				array(
					'type' => 'sectionend',
					'id'   => 'alg_wc_external_products_multiple_urls_loop_options',
				),

			);

			/**
			 * Filters the settings of the Multiple URLs (Where to buy) section. Pro adds its own controls here.
			 *
			 * @since 2.7.0
			 *
			 * @param array $settings Settings.
			 */
			return apply_filters( 'alg_wc_aep_multiple_urls_settings', $settings );
		}

		/**
		 * Get the ready wordings of the paid link note as buttons that fill the text field.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function get_paid_note_choices_html() {
			$html = '<span>' . esc_html__( 'Ready to use:', 'external-products-currency-for-woocommerce' ) . '</span>';
			foreach ( alg_wc_aep_get_paid_note_choices() as $choice ) {
				$html .= ' <button type="button" class="btn btn-secondary btn-sm" data-alg-wc-aep-fill="' . esc_attr( $choice['text'] ) . '" data-alg-wc-aep-fill-target="alg_wc_external_products_paid_note_text">' .
					esc_html( $choice['name'] ) .
				'</button>';
			}
			/**
			 * Filters the ready wordings of the paid link note (HTML), e.g. to add "Write with AI".
			 *
			 * @since 2.7.0
			 *
			 * @param string $html Ready wordings.
			 */
			return apply_filters( 'alg_wc_aep_paid_note_choices_html', $html );
		}
	}

endif;

return new Alg_WC_AEP_Settings_Multiple_URLs();

<?php
/**
 * Advanced External Products for WooCommerce - Currency Section Settings
 *
 * @version 2.7.0
 * @since   1.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products\Settings
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Settings_Currency' ) ) :

	/**
	 * Alg_WC_AEP_Settings_Currency class.
	 *
	 * @version 2.7.0
	 * @since   1.0.0
	 */
	class Alg_WC_AEP_Settings_Currency extends Alg_WC_AEP_Settings_Section {

		/**
		 * Constructor.
		 *
		 * @version 2.3.0
		 * @since   1.0.0
		 */
		public function __construct() {
			$this->id   = '';
			$this->desc = __( 'Currency', 'external-products-currency-for-woocommerce' );
			parent::__construct();
		}

		/**
		 * Get settings.
		 *
		 * The currency is a label for the partner's price, never a conversion: the screen says so (D15). "Each product"
		 * adds the "Partner currency" field to each affiliate product (in free since 2.7.0). The switch of the whole
		 * part (`alg_wc_aep_module`) shows only while it is off.
		 *
		 * @version 2.7.0
		 * @since   1.0.0
		 */
		public function get_settings() {
			// A free store that moved from Pro before 2.7.0: the per-product box shows off until it is ticked and saved.
			$dormant = alg_wc_aep_is_per_product_dormant( 'currency' );
			return array(
				array(
					'title'             => __( 'Currency', 'external-products-currency-for-woocommerce' ),
					'desc'              => $this->get_intro(),
					'type'              => 'title',
					'id'                => 'alg_wc_external_products_currency_options',
					'alg_wc_aep_banner' => true,
				),
				array(
					'title'             => __( 'Currency is turned off.', 'external-products-currency-for-woocommerce' ),
					'desc'              => __( 'Affiliate prices show in your store currency. Turn it on to use the settings below.', 'external-products-currency-for-woocommerce' ),
					'id'                => 'alg_wc_external_products_currency_enabled',
					'default'           => 'yes',
					'type'              => 'checkbox',
					'alg_wc_aep_module' => true,
				),
				array(
					'title'   => __( 'Show affiliate prices in the partner shop\'s currency', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'One partner currency for all affiliate products. Type their prices in this currency, as the partner shows them.', 'external-products-currency-for-woocommerce' ),
					'id'      => 'alg_wc_external_products_currency_all_products_enabled',
					'default' => 'no',
					'type'    => 'checkbox',
				),
				array(
					'title'             => __( 'Partner currency', 'external-products-currency-for-woocommerce' ),
					'desc'              => __( 'For all affiliate products. A shop on a product can have its own.', 'external-products-currency-for-woocommerce' ),
					'id'                => 'alg_wc_external_products_currency_all_products',
					'default'           => get_option( 'woocommerce_currency' ),
					'type'              => 'select',
					'options'           => $this->get_currency_options(),
					'alg_wc_aep_parent' => 'alg_wc_external_products_currency_all_products_enabled',
				),
				array(
					'title'   => __( 'Let each product choose its currency', 'external-products-currency-for-woocommerce' ),
					'desc'    => __( 'Adds a "Partner currency" field to each affiliate product (General tab), for products a partner sells in another currency. A product left on "Default" uses the currency above.', 'external-products-currency-for-woocommerce' ) . ( $dormant ? ' <span class="alg-wc-aep-per-product-dormant">' . esc_html( __( 'Turned off after moving from Pro. Tick and save to use your saved product values again.', 'external-products-currency-for-woocommerce' ) ) . '</span>' : '' ),
					'id'      => 'alg_wc_external_products_currency_per_product_enabled',
					'default' => 'no',
					'type'    => 'checkbox',
				) + ( $dormant ? array( 'value' => 'no' ) : array() ),
				array(
					'title'              => __( 'Change how the currency shows', 'external-products-currency-for-woocommerce' ),
					'desc'               => __( 'Codes are clearest when shops use different currencies.', 'external-products-currency-for-woocommerce' ),
					'id'                 => 'alg_wc_external_products_currency_symbol_enabled',
					'default'            => 'no',
					'type'               => 'checkbox',
					'alg_wc_aep_example' => true,
				),
				array(
					'title'             => __( 'Currency sign', 'external-products-currency-for-woocommerce' ),
					'desc'              => $this->get_symbol_choices_html(),
					'id'                => 'alg_wc_external_products_currency_symbol',
					'default'           => '%currency_symbol%',
					'type'              => 'text',
					'alg_wc_aep_raw'    => true,
					'alg_wc_aep_parent' => 'alg_wc_external_products_currency_symbol_enabled',
				),
				array(
					'type' => 'sectionend',
					'id'   => 'alg_wc_external_products_currency_options',
				),
			);
		}

		/**
		 * Get the intro of the Currency section: what the setting does, and that prices are not converted.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function get_intro() {
			return __( 'Show affiliate prices in the partner shop\'s currency.', 'external-products-currency-for-woocommerce' ) . ' ' .
				sprintf(
					/* translators: %s: Store currency code, e.g. EUR. */
					__( 'This changes the currency sign only. Prices are not converted, and your own products and the cart stay in your store currency (%s).', 'external-products-currency-for-woocommerce' ),
					get_option( 'woocommerce_currency' )
				);
		}

		/**
		 * Get the currencies to choose from: "US dollar (USD)".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array Code => name.
		 */
		public function get_currency_options() {
			$res = array();
			foreach ( get_woocommerce_currencies() as $code => $name ) {
				$res[ $code ] = sprintf(
					/* translators: 1: Currency name, e.g. Pound sterling. 2: Currency code, e.g. GBP. */
					__( '%1$s (%2$s)', 'external-products-currency-for-woocommerce' ),
					$name,
					$code
				);
			}
			return $res;
		}

		/**
		 * Get the ready choices of the currency sign: the symbol or the code, as buttons that fill the field.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function get_symbol_choices_html() {
			$html = '<span>' . esc_html__( 'Ready to use:', 'external-products-currency-for-woocommerce' ) . '</span>';
			foreach (
				array(
					'%currency_symbol%'                   => __( 'Symbol', 'external-products-currency-for-woocommerce' ),
					'%currency_code%'                     => __( 'Code', 'external-products-currency-for-woocommerce' ),
					'%currency_symbol% %currency_code%' => __( 'Symbol and code', 'external-products-currency-for-woocommerce' ),
				) as $template => $name
			) {
				$html .= ' <button type="button" class="btn btn-secondary btn-sm" data-alg-wc-aep-fill="' . esc_attr( $template ) . '" data-alg-wc-aep-fill-target="alg_wc_external_products_currency_symbol">' . esc_html( $name ) . '</button>';
			}
			return $html . ' <span>' . sprintf(
				/* Translators: %s: Placeholder list. */
				esc_html__( 'Available placeholders: %s.', 'external-products-currency-for-woocommerce' ),
				'<code>%currency_symbol%</code>, <code>%currency_code%</code>'
			) . '</span>';
		}
	}

endif;

return new Alg_WC_AEP_Settings_Currency();

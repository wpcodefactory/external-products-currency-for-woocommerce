<?php
/**
 * Advanced External Products for WooCommerce - Currency per Product Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Currency_Per_Product' ) ) :

	/**
	 * Alg_WC_AEP_Currency_Per_Product class.
	 *
	 * The "Partner currency" field of each affiliate product (General tab), on while "Per product" is on in the
	 * Currency settings. Same meta, nonce and result as the Pro feature of 2.6.1 (in free since 2.7.0): the currency is
	 * a label for the partner's price, never a conversion. The field also shows on new products and right after a type
	 * change to External/Affiliate.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Currency_Per_Product {

		/**
		 * Meta key.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var string
		 */
		public $meta_key = '_alg_wc_external_product_currency';

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			// Hooks.
			add_filter( 'alg_wc_advanced_external_products_currency', array( $this, 'currency' ), 10, 2 );

			// Admin field.
			if ( is_admin() ) {
				add_action( 'woocommerce_product_options_external', array( $this, 'add_admin_field' ) );
				add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_admin_field' ) );
			}
		}

		/**
		 * Get the currency a product uses when its field is on "Default": the currency for all affiliate products, else
		 * the store currency.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string Currency code.
		 */
		public function get_default_currency() {
			if ( 'yes' === get_option( 'alg_wc_external_products_currency_all_products_enabled', 'no' ) ) {
				return (string) get_option( 'alg_wc_external_products_currency_all_products', get_option( 'woocommerce_currency' ) );
			}
			return (string) get_option( 'woocommerce_currency' );
		}

		/**
		 * Add admin field (inside WooCommerce's External/Affiliate options, which WooCommerce shows and hides with the
		 * product type, so it is there on new products too).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function add_admin_field() {
			$options = array(
				/* translators: %s: Currency code, e.g. USD. */
				'' => sprintf( __( 'Default (%s)', 'external-products-currency-for-woocommerce' ), $this->get_default_currency() ),
			);
			foreach ( get_woocommerce_currencies() as $code => $name ) {
				/* translators: 1: Currency name, e.g. Pound sterling. 2: Currency code, e.g. GBP. */
				$options[ $code ] = sprintf( __( '%1$s (%2$s)', 'external-products-currency-for-woocommerce' ), $name, $code );
			}

			woocommerce_wp_select(
				array(
					'id'          => $this->meta_key,
					'label'       => __( 'Partner currency', 'external-products-currency-for-woocommerce' ),
					'desc_tip'    => true,
					'description' => __( 'The currency of this product\'s price at the partner shop. It changes the currency sign only: the price is not converted, so type it as the partner shows it.', 'external-products-currency-for-woocommerce' ),
					'options'     => $options,
					'default'     => '',
				)
			);
			wp_nonce_field(
				'alg_wc_external_product_currency',
				'_alg_wc_external_product_currency_nonce'
			);
		}

		/**
		 * Save admin field with the product (WooCommerce saves the product right after).
		 *
		 * Needs the field's nonce and `edit_product`; only "Default" (empty) or a WooCommerce currency code is saved, only
		 * for External/Affiliate products, and only when it changed.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product being saved.
		 */
		public function save_admin_field( $product ) {
			if (
				! isset( $_POST[ $this->meta_key ], $_POST['_alg_wc_external_product_currency_nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_POST['_alg_wc_external_product_currency_nonce'] ) ),
					'alg_wc_external_product_currency'
				)
			) {
				return;
			}

			if (
				! is_a( $product, 'WC_Product' ) ||
				! $product->get_id() ||
				! current_user_can( 'edit_product', $product->get_id() ) ||
				! $product->is_type( 'external' )
			) {
				return;
			}

			// Only "Default" (empty) or a WooCommerce currency code.
			$currency = sanitize_text_field( wp_unslash( $_POST[ $this->meta_key ] ) );
			if (
				'' !== $currency &&
				! array_key_exists( $currency, get_woocommerce_currencies() )
			) {
				return;
			}

			if ( (string) $product->get_meta( $this->meta_key ) === $currency ) {
				return;
			}

			$product->update_meta_data( $this->meta_key, $currency );
		}

		/**
		 * Currency.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string|false $currency The current currency.
		 * @param WC_Product   $product  The product object.
		 *
		 * @return string|false The currency if set, false otherwise.
		 */
		public function currency( $currency, $product ) {
			if ( ! is_a( $product, 'WC_Product' ) ) {
				return $currency;
			}
			$_currency = $product->get_meta( $this->meta_key );
			return (
				'' !== $_currency ?
				$_currency :
				false
			);
		}
	}

endif;

return new Alg_WC_AEP_Currency_Per_Product();

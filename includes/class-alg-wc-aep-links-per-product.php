<?php
/**
 * Advanced External Products for WooCommerce - Links per Product Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Links_Per_Product' ) ) :

	/**
	 * Alg_WC_AEP_Links_Per_Product class.
	 *
	 * The "Open in a new tab" fields of each affiliate product (General tab), on while "Per product" is on in the Links
	 * settings (one switch for product pages, one for lists). Same meta, nonces and result as the Pro feature of 2.6.1
	 * (in free since 2.7.0). The fields also show on new products and right after a type change to External/Affiliate.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Links_Per_Product {

		/**
		 * Meta key single (empty while the product pages field is off).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var string
		 */
		public $meta_key_single = '';

		/**
		 * Meta key loop (empty while the lists field is off).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var string
		 */
		public $meta_key_loop = '';

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			// Per product: Single.
			if ( 'yes' === get_option( 'alg_wc_external_products_link_per_product_single_enabled', 'no' ) ) {
				$this->meta_key_single = '_alg_wc_external_product_link_new_tab_enabled';
				add_filter( 'alg_wc_advanced_external_products_link_single', array( $this, 'link_single' ), 10, 2 );
				if ( is_admin() ) {
					add_action( 'woocommerce_product_options_external', array( $this, 'add_admin_field_single' ) );
					add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_admin_field_single' ) );
				}
			}

			// Per product: Loop.
			if ( 'yes' === get_option( 'alg_wc_external_products_link_per_product_loop_enabled', 'no' ) ) {
				$this->meta_key_loop = '_alg_wc_external_product_link_loop_new_tab_enabled';
				add_filter( 'alg_wc_advanced_external_products_link_loop', array( $this, 'link_loop' ), 10, 2 );
				if ( is_admin() ) {
					add_action( 'woocommerce_product_options_external', array( $this, 'add_admin_field_loop' ) );
					add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_admin_field_loop' ) );
				}
			}
		}

		/**
		 * Get the options of a new tab field: "Default" shows what the setting for all products does.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $option The setting for all products.
		 *
		 * @return array
		 */
		public function get_field_options( $option ) {
			$on = ( 'no' !== get_option( $option, alg_wc_aep_get_new_tab_default() ) );
			return array(
				'' => (
					$on ?
					__( 'Default (Yes)', 'external-products-currency-for-woocommerce' ) :
					__( 'Default (No)', 'external-products-currency-for-woocommerce' )
				),
				'yes' => __( 'Yes', 'external-products-currency-for-woocommerce' ),
				'no'  => __( 'No', 'external-products-currency-for-woocommerce' ),
			);
		}

		/**
		 * Add admin field single.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function add_admin_field_single() {
			woocommerce_wp_select(
				array(
					'id'          => $this->meta_key_single,
					'label'       => __( 'Open in a new tab on the product page', 'external-products-currency-for-woocommerce' ),
					'desc_tip'    => true,
					'description' => __( 'Opens the partner shop in a new tab, so your store stays open. "Default" follows the Links settings.', 'external-products-currency-for-woocommerce' ),
					'options'     => $this->get_field_options( 'alg_wc_external_products_link_new_tab_single_enabled' ),
					'default'     => '',
				)
			);
			wp_nonce_field(
				'alg_wc_external_product_link_new_tab',
				'_alg_wc_external_product_link_new_tab_nonce'
			);
		}

		/**
		 * Add admin field loop.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function add_admin_field_loop() {
			woocommerce_wp_select(
				array(
					'id'          => $this->meta_key_loop,
					'label'       => __( 'Open in a new tab in shop lists', 'external-products-currency-for-woocommerce' ),
					'desc_tip'    => true,
					'description' => __( 'Opens the partner shop in a new tab from shop and category lists. "Default" follows the Links settings.', 'external-products-currency-for-woocommerce' ),
					'options'     => $this->get_field_options( 'alg_wc_external_products_link_new_tab_loop_enabled' ),
					'default'     => '',
				)
			);
			wp_nonce_field(
				'alg_wc_external_product_link_loop_new_tab',
				'_alg_wc_external_product_link_loop_new_tab_nonce'
			);
		}

		/**
		 * Save admin field single.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product being saved.
		 */
		public function save_admin_field_single( $product ) {
			$this->save_field( $product, $this->meta_key_single, '_alg_wc_external_product_link_new_tab_nonce', 'alg_wc_external_product_link_new_tab' );
		}

		/**
		 * Save admin field loop.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product being saved.
		 */
		public function save_admin_field_loop( $product ) {
			$this->save_field( $product, $this->meta_key_loop, '_alg_wc_external_product_link_loop_new_tab_nonce', 'alg_wc_external_product_link_loop_new_tab' );
		}

		/**
		 * Save a field with the product (WooCommerce saves the product right after).
		 *
		 * Needs the field's nonce and `edit_product`; only "Default" (empty), "yes" or "no" is saved, only for
		 * External/Affiliate products, and only when it changed.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product      The product being saved.
		 * @param string     $meta_key     Meta key (also the field name).
		 * @param string     $nonce_name   Nonce field name.
		 * @param string     $nonce_action Nonce action.
		 */
		public function save_field( $product, $meta_key, $nonce_name, $nonce_action ) {
			if (
				'' === $meta_key ||
				! isset( $_POST[ $meta_key ], $_POST[ $nonce_name ] ) ||
				! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ $nonce_name ] ) ), $nonce_action )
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

			// Only "Default" (empty), "yes" or "no".
			$value = sanitize_text_field( wp_unslash( $_POST[ $meta_key ] ) );
			if ( ! in_array( $value, array( '', 'yes', 'no' ), true ) ) {
				return;
			}

			if ( (string) $product->get_meta( $meta_key ) === $value ) {
				return;
			}

			$product->update_meta_data( $meta_key, $value );
		}

		/**
		 * Link single.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param bool            $value   The current value of the link single setting.
		 * @param WC_Product|null $product The product (the current product when not given).
		 *
		 * @return bool
		 */
		public function link_single( $value, $product = null ) {
			if ( ! is_a( $product, 'WC_Product' ) ) {
				$product = alg_wc_aep_get_current_product();
			}
			if ( ! $product ) {
				return $value;
			}

			$_link_new_tab = $product->get_meta( $this->meta_key_single );
			if ( '' !== $_link_new_tab ) {
				return ( 'yes' === $_link_new_tab );
			}

			return $value;
		}

		/**
		 * Link loop.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param bool            $value   The current value of the link loop setting.
		 * @param WC_Product|null $product The current product object.
		 *
		 * @return bool
		 */
		public function link_loop( $value, $product = null ) {
			if ( ! is_a( $product, 'WC_Product' ) ) {
				return $value;
			}

			$_link_new_tab = $product->get_meta( $this->meta_key_loop );
			if ( '' !== $_link_new_tab ) {
				return ( 'yes' === $_link_new_tab );
			}

			return $value;
		}
	}

endif;

return new Alg_WC_AEP_Links_Per_Product();

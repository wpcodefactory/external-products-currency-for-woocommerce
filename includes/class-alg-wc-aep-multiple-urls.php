<?php
/**
 * Advanced External Products for WooCommerce - Multiple URLs Class
 *
 * @version 2.7.0
 * @since   2.3.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Multiple_URLs' ) ) :

	/**
	 * Alg_WC_AEP_Multiple_URLs class.
	 *
	 * @version 2.7.0
	 * @since   2.3.0
	 */
	class Alg_WC_AEP_Multiple_URLs {

		/**
		 * URL.
		 *
		 * @version 2.4.3
		 * @since   2.4.3
		 *
		 * @var string|false
		 */
		public $url;

		/**
		 * Button text.
		 *
		 * @version 2.4.3
		 * @since   2.4.3
		 *
		 * @var string|false
		 */
		public $txt;

		/**
		 * Where to buy editor (admin only).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var Alg_WC_AEP_Shops_Editor|null
		 */
		public $editor = null;

		/**
		 * Where to buy block on product pages (heading, layouts, paid link note).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var Alg_WC_AEP_Where_To_Buy|null
		 */
		public $where_to_buy = null;

		/**
		 * Shops in lists built with blocks, the "More shops" link and the Add to Cart with Options block.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var Alg_WC_AEP_Lists|null
		 */
		public $lists = null;

		/**
		 * Constructor.
		 *
		 * The "Extra product URLs" textarea is replaced by the Where to buy editor (product data tab) since 2.7.0; a
		 * request that still posts the textarea field (an import, a custom form) is saved the old way.
		 *
		 * @version 2.7.0
		 * @since   2.3.0
		 *
		 * @todo (feature) Multiple URLs by IP (country), user role, etc; e.g.: `https://example.com|Buy at example.com|administrator`?
		 */
		public function __construct() {
			// Props.
			$this->url = false;
			$this->txt = false;

			// Single and Loop.
			add_action( 'woocommerce_after_add_to_cart_form', array( $this, 'single' ) );
			add_action( 'woocommerce_after_shop_loop_item', array( $this, 'loop' ) );

			// Where to buy block on product pages.
			$this->where_to_buy = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-where-to-buy.php';

			// Lists built with blocks (related products, upsells, cross-sells, product collections), "More shops" links.
			$this->lists = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-lists.php';

			// URL and Text (the list button's label for screen readers names the same shop).
			add_action( 'woocommerce_product_add_to_cart_url', array( $this, 'set_url' ) );
			add_action( 'woocommerce_product_add_to_cart_text', array( $this, 'set_txt' ) );
			add_action( 'woocommerce_product_single_add_to_cart_text', array( $this, 'set_txt' ) );
			add_filter( 'woocommerce_product_add_to_cart_description', array( $this, 'set_txt' ) );

			// Admin.
			if ( is_admin() ) {
				$this->editor = require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-shops-editor.php';
			}
			add_action( 'save_post_product', array( $this, 'save_admin_field' ), PHP_INT_MAX );

			// Module loaded action.
			do_action( 'alg_wc_aep_multiple_urls_module_loaded', $this );
		}

		/**
		 * Save admin field: the "Extra product URLs" text, for requests that post it and not the Where to buy editor.
		 *
		 * @version 2.7.0
		 * @since   2.3.0
		 *
		 * @param int $post_id The ID of the post being saved.
		 */
		public function save_admin_field( $post_id ) {
			if (
				! isset( $_REQUEST['_alg_wc_aep_product_urls'] ) || // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				isset( $_POST['alg_wc_aep_shops_editor'] ) // phpcs:ignore WordPress.Security.NonceVerification.Missing
			) {
				return;
			}

			$product = wc_get_product( $post_id );
			if ( ! $product ) {
				return;
			}

			if (
				! isset( $_POST['_alg_wc_aep_product_urls_nonce'] ) ||
				! wp_verify_nonce(
					sanitize_text_field( wp_unslash( $_POST['_alg_wc_aep_product_urls_nonce'] ) ),
					'alg_wc_aep_product_urls'
				) ||
				! current_user_can( 'edit_product', $post_id )
			) {
				return;
			}

			$product->add_meta_data(
				'_alg_wc_aep_product_urls',
				sanitize_textarea_field( wp_unslash( $_REQUEST['_alg_wc_aep_product_urls'] ) ),
				true
			);
			$product->save();
		}

		/**
		 * Add admin field: the "Extra product URLs" textarea.
		 *
		 * Not shown since 2.7.0 (the Where to buy editor replaced it); kept for code that calls it.
		 *
		 * @version 2.5.0
		 * @since   2.3.0
		 */
		public function add_admin_field() {
			if ( ! alg_wc_aep_is_external_product() ) {
				return;
			}

			$this->woocommerce_wp_textarea_input(
				array(
					'id'          => '_alg_wc_aep_product_urls',
					'label'       => __( 'Extra product URLs', 'external-products-currency-for-woocommerce' ),
					'placeholder' => '',
					'desc_tip'    => (
						__( 'Additional URLs. One URL per line.', 'external-products-currency-for-woocommerce' ) . ' ' .
						__( 'Please note that the main/default "Product URL" option must also be set.', 'external-products-currency-for-woocommerce' )
					),
					'description' => sprintf(
						/* Translators: %1$s: First format, %2$s: Second format, %3$s: Third format. */
						__( 'Accepted formats: %1$s, %2$s or %3$s.', 'external-products-currency-for-woocommerce' ),
						'<code>url</code>',
						'<code>url|button_text</code>',
						'<code>url|button_text|option_label</code>'
					),
					'style'       => 'height:100px;',
				)
			);
			wp_nonce_field(
				'alg_wc_aep_product_urls',
				'_alg_wc_aep_product_urls_nonce'
			);
		}

		/**
		 * WooCommerce WP textarea input.
		 *
		 * `description` and `desc_tip` modifications.
		 *
		 * @version 2.6.0
		 * @since   2.4.2
		 *
		 * @param array        $field Field settings.
		 * @param WC_Data|null $data  The WooCommerce data object (optional).
		 *
		 * @see https://github.com/woocommerce/woocommerce/blob/8.0.1/plugins/woocommerce/includes/admin/wc-meta-box-functions.php#L105
		 */
		public function woocommerce_wp_textarea_input( $field, ?WC_Data $data = null ) {
			global $post;

			$field['placeholder']   = $field['placeholder'] ?? '';
			$field['class']         = $field['class'] ?? 'short';
			$field['style']         = $field['style'] ?? '';
			$field['wrapper_class'] = $field['wrapper_class'] ?? '';
			$field['value']         = (
				$field['value'] ??
				Automattic\WooCommerce\Utilities\OrderUtil::get_post_or_object_meta( $post, $data, $field['id'], true )
			);
			$field['name']          = $field['name'] ?? $field['id'];
			$field['rows']          = $field['rows'] ?? 2;
			$field['cols']          = $field['cols'] ?? 20;

			// Custom attribute handling.
			$custom_attributes = array();

			if (
				! empty( $field['custom_attributes'] ) &&
				is_array( $field['custom_attributes'] )
			) {
				foreach ( $field['custom_attributes'] as $attribute => $value ) {
					$custom_attributes[] = esc_attr( $attribute ) . '="' . esc_attr( $value ) . '"';
				}
			}

			echo '<p class="form-field ' . esc_attr( $field['id'] ) . '_field ' . esc_attr( $field['wrapper_class'] ) . '">
				<label for="' . esc_attr( $field['id'] ) . '">' .
					wp_kses_post( $field['label'] ) .
				'</label>';

			if ( ! empty( $field['desc_tip'] ) ) {
				echo wc_help_tip( $field['desc_tip'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}

			echo '<textarea' .
				' class="' . esc_attr( $field['class'] ) . '"' .
				' style="' . esc_attr( $field['style'] ) . '"' .
				' name="' . esc_attr( $field['name'] ) . '"' .
				' id="' . esc_attr( $field['id'] ) . '"' .
				' placeholder="' . esc_attr( $field['placeholder'] ) . '"' .
				' rows="' . esc_attr( $field['rows'] ) . '"' .
				' cols="' . esc_attr( $field['cols'] ) . '"' .
				' ' . implode( ' ', $custom_attributes ) . // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			'>' .
				esc_textarea( $field['value'] ) .
			'</textarea> ';

			if ( ! empty( $field['description'] ) ) {
				echo '<span class="description" style="display: block; clear: both; margin-left: 0;">' .
					wp_kses_post( $field['description'] ) .
				'</span>';
			}

			echo '</p>';
		}

		/**
		 * Get URLs: the product's extra shops, read through the shops data (`alg_wc_aep_get_shops()`).
		 *
		 * Each item: `url`, `txt` and `label` (`false` when empty), then the row keys `shop`, `button_text`, `price`,
		 * `currency` and `checked`. Old link texts are read as before: one line per shop, `url`, `url|button text` or
		 * `url|button text|label`, split on any line break, empty lines and lines without an `http` or `https` link
		 * skipped.
		 *
		 * @version 2.7.0
		 * @since   2.3.0
		 *
		 * @param WC_Product|false $product Product object or false for the current product.
		 *
		 * @return array
		 */
		public function get_urls( $product = false ) {
			$product = ( is_a( $product, 'WC_Product' ) ? $product : alg_wc_aep_get_current_product( $product ) );
			if ( ! $product ) {
				return array();
			}

			return array_map( array( 'Alg_WC_AEP_Shops', 'get_url_data' ), alg_wc_aep_get_shops( $product ) );
		}

		/**
		 * Set data.
		 *
		 * A link without its own button text gets a neutral text naming its shop ("Buy at {shop}", else its domain),
		 * never the main button text. A shop with a price shows it after the text.
		 *
		 * @version 2.7.0
		 * @since   2.3.0
		 *
		 * @param array $data Data (an item of `get_urls()`).
		 */
		public function set_data( $data ) {
			$this->url = $data['url'];
			$this->txt = Alg_WC_AEP_Shops::get_button_text(
				Alg_WC_AEP_Shops::get_row_from_url_data( $data ),
				alg_wc_aep_get_current_product(),
				'button'
			);
		}

		/**
		 * Clear data.
		 *
		 * @version 2.3.0
		 * @since   2.3.0
		 */
		public function clear_data() {
			$this->url = false;
			$this->txt = false;
		}

		/**
		 * Set URL.
		 *
		 * @version 2.6.0
		 * @since   2.3.0
		 *
		 * @param string $url URL to set.
		 */
		public function set_url( $url ) {
			return ( false !== $this->url ? $this->url : $url );
		}

		/**
		 * Set text.
		 *
		 * @version 2.6.0
		 * @since   2.3.0
		 *
		 * @param string $txt Text to set.
		 */
		public function set_txt( $txt ) {
			return ( false !== $this->txt ? $this->txt : $txt );
		}

		/**
		 * Loop.
		 *
		 * Every list that runs WooCommerce's classic list hooks: shop and category pages, related products, upsells,
		 * cross-sells and `[products]` shortcodes in classic themes, and shop and category pages in block themes (there,
		 * with "Related products, upsells and product blocks" on, the product's button block shows the shops instead).
		 * A shop with a price and a "checked on" date gets a small line with the date under its button. While lists show
		 * the first shop only, the other shops are one "More shops" link.
		 *
		 * @version 2.7.0
		 * @since   2.3.0
		 */
		public function loop() {
			if (
				apply_filters( 'alg_wc_aep_multiple_urls_loop', true ) &&
				alg_wc_aep_is_where_to_buy_on( 'loop' ) &&
				alg_wc_aep_is_external_product()
			) {
				// Block shop and category pages: the product's button block already shows its shops.
				if ( is_object( $this->lists ) && $this->lists->take_archive_item( alg_wc_aep_get_current_product() ) ) {
					return;
				}
				$urls = $this->get_urls();
				if ( ! empty( $urls ) && alg_wc_aep_is_lists_short() && is_object( $this->lists ) ) {
					echo $this->lists->get_more_html( alg_wc_aep_get_current_product(), count( $urls ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					return;
				}
				foreach ( $urls as $data ) {
					$this->set_data( $data );
					woocommerce_template_loop_add_to_cart();
					$this->clear_data();
					echo Alg_WC_AEP_Shops::get_checked_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
		}

		/**
		 * Single.
		 *
		 * A shop with a price and a "checked on" date gets a small line with the date under its button. Inside the Add
		 * to Cart with Options block the block's product button gets the shops instead (when that block shows the Where
		 * to buy block, see `Alg_WC_AEP_Lists::is_block_single()`), so no form is printed inside its form.
		 *
		 * @version 2.7.0
		 * @since   2.3.0
		 */
		public function single() {
			if (
				apply_filters( 'alg_wc_aep_multiple_urls_single', true ) &&
				alg_wc_aep_is_where_to_buy_on( 'single' ) &&
				alg_wc_aep_is_external_product() &&
				! ( is_object( $this->where_to_buy ) && $this->where_to_buy->is_in_block_form( alg_wc_aep_get_current_product() ) )
			) {
				remove_action( 'woocommerce_after_add_to_cart_form', array( $this, 'single' ) );
				foreach ( $this->get_urls() as $data ) {
					$this->set_data( $data );
					woocommerce_external_add_to_cart();
					$this->clear_data();
					echo Alg_WC_AEP_Shops::get_checked_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				add_action( 'woocommerce_after_add_to_cart_form', array( $this, 'single' ) );
			}
		}
	}

endif;

return new Alg_WC_AEP_Multiple_URLs();

<?php
/**
 * Advanced External Products for WooCommerce - Where to Buy in Posts Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Where_To_Buy_Posts' ) ) :

	/**
	 * Alg_WC_AEP_Where_To_Buy_Posts class.
	 *
	 * The Where to buy block of a product anywhere: the `[alg_wc_aep_where_to_buy]` shortcode and the "Where to buy"
	 * block (`alg-wc-aep/where-to-buy`), for review articles in posts and pages, and inside product templates.
	 *
	 * Shortcode: `[alg_wc_aep_where_to_buy id="123" layout="buttons|list" heading="..."]`. Without `id`: the current
	 * product (inside a product list or on a product page). Without `layout` or `heading`: as on product pages; an
	 * empty `heading` shows none. Pro adds `layout="select"` (Dropdown).
	 *
	 * A product that can not be shown (not an External/Affiliate product with a product URL, not published) prints
	 * nothing for visitors and a short note for people who can edit the post.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Where_To_Buy_Posts {

		/**
		 * Shortcode tag.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const SHORTCODE = 'alg_wc_aep_where_to_buy';

		/**
		 * Block name.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const BLOCK = 'alg-wc-aep/where-to-buy';

		/**
		 * Editor script handle.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const EDITOR_SCRIPT = 'alg-wc-aep-where-to-buy-block';

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			add_action( 'init', array( $this, 'register' ) );
			add_action( 'enqueue_block_editor_assets', array( $this, 'editor_data' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		}

		/**
		 * Register the shortcode, the editor script and the block.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function register() {
			add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );

			if ( ! function_exists( 'register_block_type' ) ) {
				return;
			}

			$plugin = alg_wc_advanced_external_products();
			$file   = '/assets/js/alg-wc-aep-where-to-buy-block.js';
			wp_register_script(
				self::EDITOR_SCRIPT,
				$plugin->plugin_url() . $file,
				array( 'wp-api-fetch', 'wp-block-editor', 'wp-blocks', 'wp-components', 'wp-element', 'wp-html-entities', 'wp-i18n', 'wp-server-side-render', 'wp-url' ),
				ALG_WC_AEP_VERSION . '.' . (int) @filemtime( $plugin->plugin_path() . $file ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				true
			);
			wp_set_script_translations( self::EDITOR_SCRIPT, 'external-products-currency-for-woocommerce', $plugin->plugin_path() . '/langs' );

			register_block_type(
				$plugin->plugin_path() . '/blocks/where-to-buy',
				array(
					'render_callback' => array( $this, 'render_block' ),
				)
			);
		}

		/**
		 * Editor data: the layouts this edition offers and the product page settings, for the block's controls.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function editor_data() {
			if ( ! wp_script_is( self::EDITOR_SCRIPT, 'registered' ) ) {
				return;
			}
			$layouts = array();
			foreach ( alg_wc_aep_get_single_layouts() as $value => $label ) {
				$layouts[] = array(
					'value' => (string) $value,
					'label' => (string) $label,
				);
			}
			$data = array(
				'layouts'        => $layouts,
				'layout'         => alg_wc_aep_get_single_layout(),
				'heading'        => alg_wc_aep_get_where_to_buy_heading(),
				'defaultHeading' => alg_wc_aep_get_default_heading(),
				'types'          => self::get_product_types(),
			);
			wp_add_inline_script( self::EDITOR_SCRIPT, 'window.algWcAepWhereToBuyBlock = ' . wp_json_encode( $data ) . ';', 'before' );
		}

		/**
		 * Get the product types the block and its editor notes cover: "external", plus the types added through the
		 * filter below.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array
		 */
		public static function get_product_types() {
			/**
			 * Filters the product types the block's product search offers.
			 *
			 * @since 2.7.0
			 *
			 * @param array $types Product types (default: "external").
			 */
			$types = (array) apply_filters( 'alg_wc_aep_where_to_buy_block_product_types', array( 'external' ) );
			return array_values( array_unique( array_merge( array( 'external' ), array_filter( array_map( 'sanitize_key', array_filter( $types, 'is_string' ) ) ) ) ) );
		}

		/**
		 * Enqueue the style in the page head when the post shows the shortcode (blocks enqueue it themselves).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function enqueue() {
			$post = get_post();
			if ( is_singular() && $post && has_shortcode( (string) $post->post_content, self::SHORTCODE ) ) {
				wp_enqueue_style( Alg_WC_AEP_Where_To_Buy::STYLE );
			}
		}

		/**
		 * Shortcode.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array|string $atts Attributes: `id`, `layout`, `heading`.
		 *
		 * @return string
		 */
		public function shortcode( $atts ) {
			$atts = shortcode_atts(
				array(
					'id'      => '',
					'layout'  => '',
					'heading' => null,
				),
				( is_array( $atts ) ? $atts : array() ),
				self::SHORTCODE
			);

			return $this->render(
				array(
					'productId' => absint( $atts['id'] ),
					'layout'    => sanitize_key( (string) $atts['layout'] ),
					'heading'   => ( null === $atts['heading'] ? null : sanitize_text_field( (string) $atts['heading'] ) ),
				),
				$this->get_current_product()
			);
		}

		/**
		 * Get current product: the post being shown, when it is a product (a product page, an item of a product list).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return WC_Product|false
		 */
		public function get_current_product() {
			$post = get_post();
			return ( $post && 'product' === $post->post_type ? wc_get_product( $post->ID ) : false );
		}

		/**
		 * Render the block.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array         $attributes Attributes: `productId`, `layout`, `heading`.
		 * @param string        $content    Content (none).
		 * @param WP_Block|null $block      The block (its `postId` context is the current product in product templates).
		 *
		 * @return string
		 */
		public function render_block( $attributes, $content = '', $block = null ) {
			$attributes = ( is_array( $attributes ) ? $attributes : array() );
			$current    = false;
			if ( is_object( $block ) && ! empty( $block->context['postId'] ) && 'product' === get_post_type( (int) $block->context['postId'] ) ) {
				$current = wc_get_product( (int) $block->context['postId'] );
			}
			if ( ! $current ) {
				$current = $this->get_current_product();
			}

			$html = $this->render(
				array(
					'productId' => ( isset( $attributes['productId'] ) ? absint( $attributes['productId'] ) : 0 ),
					'layout'    => ( isset( $attributes['layout'] ) ? sanitize_key( (string) $attributes['layout'] ) : '' ),
					'heading'   => ( isset( $attributes['heading'] ) && is_string( $attributes['heading'] ) ? sanitize_text_field( $attributes['heading'] ) : null ),
				),
				$current
			);
			if ( '' === $html ) {
				return '';
			}

			return '<div ' . get_block_wrapper_attributes( array( 'class' => 'alg-wc-aep-where-to-buy-block' ) ) . '>' . $html . '</div>';
		}

		/**
		 * Render: the Where to buy block of the product, or the note for editors.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array            $args    `productId` (0: the current product), `layout`, `heading` (null: as on product
		 *                                  pages).
		 * @param WC_Product|false $current The current product.
		 *
		 * @return string
		 */
		public function render( $args, $current = false ) {
			$id      = (int) $args['productId'];
			$product = ( $id > 0 ? wc_get_product( $id ) : $current );
			$wtb     = $this->get_where_to_buy();

			if ( ! $wtb ) {
				return $this->get_editor_note( __( 'Where to buy: shops are turned off (Multiple URLs settings), so nothing shows here.', 'external-products-currency-for-woocommerce' ) );
			}

			if ( ! $wtb->can_show( $product ) ) {
				// Only External/Affiliate products, unless the filter adds other product types.
				$affiliate_only = ( array( 'external' ) === self::get_product_types() );
				$product_id     = ( $id > 0 ? $id : ( is_a( $product, 'WC_Product' ) ? $product->get_id() : 0 ) );
				if ( $id < 1 && ! $product ) {
					$note = ( $affiliate_only ?
						__( 'Where to buy: choose an External/Affiliate product to show its shops.', 'external-products-currency-for-woocommerce' ) :
						__( 'Where to buy: choose a product to show its shops.', 'external-products-currency-for-woocommerce' ) );
				} elseif ( $affiliate_only ) {
					$note = sprintf(
						/* translators: %d: Product ID. */
						__( 'Where to buy: product %d is not a published External/Affiliate product with a product URL, so nothing shows here.', 'external-products-currency-for-woocommerce' ),
						$product_id
					);
				} else {
					$note = sprintf(
						/* translators: %d: Product ID. */
						__( 'Where to buy: product %d is not published or has no shops to show now, so nothing shows here.', 'external-products-currency-for-woocommerce' ),
						$product_id
					);
				}
				return $this->get_editor_note( $note );
			}

			return $wtb->get_html(
				$product,
				array(
					'layout'  => (string) $args['layout'],
					'heading' => $args['heading'],
				)
			);
		}

		/**
		 * Get the Where to buy renderer (none while the Multiple URLs section is turned off).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return Alg_WC_AEP_Where_To_Buy|null
		 */
		public function get_where_to_buy() {
			$module = ( alg_wc_advanced_external_products()->core->modules['multiple_urls'] ?? null );
			return ( is_object( $module ) && is_object( $module->where_to_buy ) ? $module->where_to_buy : null );
		}

		/**
		 * Get editor note: a short note for people who can edit the post; nothing for visitors.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $note The note.
		 *
		 * @return string
		 */
		public function get_editor_note( $note ) {
			$post_id = (int) get_the_ID();
			$can     = ( $post_id > 0 ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_posts' ) );
			if ( ! $can ) {
				return '';
			}
			return '<p class="alg-wc-aep-wtb-editor-note">' . esc_html( $note ) . ' ' .
				'<small>' . esc_html__( 'Only people who can edit this page see this note.', 'external-products-currency-for-woocommerce' ) . '</small>' .
			'</p>';
		}
	}

endif;

return new Alg_WC_AEP_Where_To_Buy_Posts();

<?php
/**
 * Advanced External Products for WooCommerce - Lists Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Lists' ) ) :

	/**
	 * Alg_WC_AEP_Lists class.
	 *
	 * The other shops of external products in lists built with blocks, and the "More shops" link.
	 *
	 * Lists that run WooCommerce's classic list hooks (classic themes everywhere, shop and category pages in block
	 * themes) print the shops through `Alg_WC_AEP_Multiple_URLs::loop()`, as in 2.6.1. Lists built with blocks that do
	 * not run those hooks (product collections on any page, related products, upsells and cross-sells blocks, the cart
	 * block's cross-sells) get them here, after the block's own button, while "Also in related products, upsells and
	 * product blocks" is on. Each shop is the same Add to Cart button block, pointed at that shop.
	 *
	 * The Add to Cart with Options block (product pages in block themes) prints its button as a block too: there the
	 * Where to buy block (heading, layout, note) is built around that button.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Lists {

		/**
		 * Add to Cart with Options blocks being printed.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var int
		 */
		protected $with_options = 0;

		/**
		 * A shop button is being printed (no shops for it).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var bool
		 */
		protected $rendering = false;

		/**
		 * Products of block shop and category pages whose shops this class printed (the classic list hook skips them).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var array Product ID => true.
		 */
		protected $archive_items = array();

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			add_filter( 'render_block_woocommerce/product-button', array( $this, 'product_button' ), 10, 3 );
			add_filter( 'render_block_data', array( $this, 'with_options_start' ), 10, 1 );
			add_filter( 'render_block_woocommerce/add-to-cart-with-options', array( $this, 'with_options_end' ), PHP_INT_MAX, 1 );
		}

		/**
		 * Get the multiple URLs module.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return Alg_WC_AEP_Multiple_URLs|null
		 */
		public function get_module() {
			$module = ( alg_wc_advanced_external_products()->core->modules['multiple_urls'] ?? null );
			return ( is_object( $module ) ? $module : null );
		}

		/**
		 * With options start: an Add to Cart with Options block starts.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $parsed_block The block.
		 *
		 * @return array
		 */
		public function with_options_start( $parsed_block ) {
			if ( is_array( $parsed_block ) && isset( $parsed_block['blockName'] ) && 'woocommerce/add-to-cart-with-options' === $parsed_block['blockName'] ) {
				++$this->with_options;
			}
			return $parsed_block;
		}

		/**
		 * With options end: an Add to Cart with Options block is printed.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $content The block's HTML.
		 *
		 * @return string
		 */
		public function with_options_end( $content ) {
			if ( $this->with_options > 0 ) {
				--$this->with_options;
			}
			return $content;
		}

		/**
		 * Is an Add to Cart with Options block being printed?
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function is_in_add_to_cart_with_options() {
			return ( $this->with_options > 0 );
		}

		/**
		 * Does the Add to Cart with Options block show the Where to buy block around its button? When product pages
		 * show the shops and "Also in ... product blocks" is on, or a 2.7.0 choice is in use (a heading, the list, the
		 * paid link note, "More shops" links). Otherwise it shows what 2.6.1 showed.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 *
		 * @return bool
		 */
		public function is_block_single( $product ) {
			$module = $this->get_module();
			if ( ! $module || ! is_object( $module->where_to_buy ) || ! $module->where_to_buy->is_on( $product ) ) {
				return false;
			}
			return ( alg_wc_aep_is_product_blocks_on() || $module->where_to_buy->needs_style() || alg_wc_aep_is_lists_short() );
		}

		/**
		 * Are the shops shown in lists built with blocks: lists show the shops and "Also in ... product blocks" is on.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function is_block_lists_on() {
			return (
				alg_wc_aep_is_where_to_buy_on( 'loop' ) &&
				alg_wc_aep_is_product_blocks_on() &&
				apply_filters( 'alg_wc_aep_multiple_urls_loop', true )
			);
		}

		/**
		 * Get the product of a block: from its context, else the current product.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $context The block's context.
		 *
		 * @return WC_Product|false
		 */
		public function get_block_product( $context ) {
			if ( ! empty( $context['postId'] ) ) {
				$product = wc_get_product( (int) $context['postId'] );
				if ( $product ) {
					return $product;
				}
			}
			return alg_wc_aep_get_current_product();
		}

		/**
		 * Product button: the Add to Cart button block of an external product gets its other shops.
		 *
		 * Shop and category pages of block themes also run the classic list hooks (WooCommerce marks their blocks
		 * `isInherited`): with "Related products, upsells and product blocks" on, the shops go here as product buttons
		 * and `Alg_WC_AEP_Multiple_URLs::loop()` prints nothing for that product (the classic buttons do not fit the
		 * block product card); with it off, `loop()` prints them, as in 2.6.1.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string        $content  The block's HTML.
		 * @param array         $block    The block.
		 * @param WP_Block|null $instance The block instance.
		 *
		 * @return string
		 */
		public function product_button( $content, $block, $instance = null ) {
			if ( $this->rendering || ! is_array( $block ) || '' === trim( (string) $content ) ) {
				return $content;
			}
			$context = ( is_object( $instance ) && isset( $instance->context ) && is_array( $instance->context ) ? $instance->context : array() );
			$product = $this->get_block_product( $context );
			if ( ! $product || ! alg_wc_aep_is_external_product( $product ) || '' === (string) $product->add_to_cart_url() ) {
				return $content;
			}

			if ( ! empty( $context['woocommerce/isDescendantOfAddToCartWithOptions'] ) ) {
				return ( $this->is_block_single( $product ) ? $this->single_block( $content, $block, $context, $product ) : $content );
			}

			if ( ! $this->is_block_lists_on() ) {
				return $content;
			}

			if ( ! empty( $block['attrs']['isInherited'] ) ) {
				$this->archive_items[ $product->get_id() ] = true;
			}

			return $this->get_block_shops_html( $block, $context, $product, $content );
		}

		/**
		 * Get the shops of a product in a list built with blocks: the block's own button, then one Add to Cart button
		 * block per other shop, stacked in one column inside the product card (or the "More shops" link under the
		 * button), aligned like the block's own button.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array      $block   The button block.
		 * @param array      $context The block's context.
		 * @param WC_Product $product The product.
		 * @param string     $content The block's own button.
		 *
		 * @return string
		 */
		public function get_block_shops_html( $block, $context, $product, $content = '' ) {
			$module = $this->get_module();
			$urls   = ( $module ? $module->get_urls( $product ) : array() );
			if ( empty( $urls ) ) {
				return $content;
			}
			$align = $this->get_align_class( $block );

			if ( alg_wc_aep_is_lists_short() ) {
				return $content . $this->get_more_html( $product, count( $urls ), $align );
			}

			$html = $content;
			foreach ( $urls as $data ) {
				$html .= $this->render_shop_button( $block, $context, $product, $data ) . Alg_WC_AEP_Shops::get_checked_html( $data );
			}

			wp_enqueue_style( Alg_WC_AEP_Where_To_Buy::STYLE );
			return '<div class="' . esc_attr( trim( 'alg-wc-aep-list-shops ' . $align ) ) . '">' . $html . '</div>';
		}

		/**
		 * Render shop button: the Add to Cart button block again, pointed at one of the other shops (its link, its
		 * button text and its screen reader label), so it looks and behaves like the block's own button.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array      $block       The button block.
		 * @param array      $context     The block's context.
		 * @param WC_Product $the_product The product (the current product while the button is printed: the shop's
		 *                                button text takes its currency).
		 * @param array      $data        The shop (an item of `get_urls()`).
		 *
		 * @return string
		 */
		public function render_shop_button( $block, $context, $the_product, $data ) {
			$module = $this->get_module();
			if ( ! $module ) {
				return '';
			}

			$previous           = ( $GLOBALS['product'] ?? null ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$GLOBALS['product'] = $the_product; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

			$this->rendering = true;
			$module->set_data( $data );
			$html = ( new WP_Block( $block, $context ) )->render();
			$module->clear_data();
			$this->rendering = false;

			$GLOBALS['product'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

			return (string) $html;
		}

		/**
		 * Take archive item: did the product's button block on a block shop or category page get its shops? Asked once
		 * per product card by the classic list hook, which then prints nothing.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 *
		 * @return bool
		 */
		public function take_archive_item( $product ) {
			if ( ! is_a( $product, 'WC_Product' ) || empty( $this->archive_items[ $product->get_id() ] ) ) {
				return false;
			}
			unset( $this->archive_items[ $product->get_id() ] );
			return true;
		}

		/**
		 * Get align class: the text alignment of the button block (core's `has-text-align-*`).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $block The button block.
		 *
		 * @return string
		 */
		public function get_align_class( $block ) {
			$align = ( isset( $block['attrs']['textAlign'] ) ? sanitize_html_class( (string) $block['attrs']['textAlign'] ) : '' );
			return ( '' !== $align ? 'has-text-align-' . $align : '' );
		}

		/**
		 * Get more HTML: "2 more shops", a link to the product page's Where to buy block.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 * @param int              $count   Number of other shops.
		 * @param string           $class   Extra class (alignment).
		 *
		 * @return string
		 */
		public function get_more_html( $product, $count, $class = '' ) {
			$count = (int) $count;
			if ( ! is_a( $product, 'WC_Product' ) || $count < 1 ) {
				return '';
			}
			$url  = $product->get_permalink() . '#' . Alg_WC_AEP_Where_To_Buy::ANCHOR;
			$text = sprintf(
				/* translators: %s: Number of other shops, e.g. 2. */
				_n( '%s more shop', '%s more shops', $count, 'external-products-currency-for-woocommerce' ),
				number_format_i18n( $count )
			);
			$label = sprintf(
				/* translators: 1: Number of other shops, e.g. 2. 2: Product name. */
				_n( '%1$s more shop for %2$s', '%1$s more shops for %2$s', $count, 'external-products-currency-for-woocommerce' ),
				number_format_i18n( $count ),
				wp_strip_all_tags( $product->get_name() )
			);
			return '<p class="' . esc_attr( trim( 'alg-wc-aep-more-shops ' . $class ) ) . '">' .
				'<a href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label ) . '">' . esc_html( $text ) . '</a>' .
			'</p>';
		}

		/**
		 * Single block: the Where to buy block around the button of the Add to Cart with Options block (links only:
		 * that block prints its own form). List with prices: the list. Buttons: the block's button, then one button per
		 * shop. The Pro dropdown keeps its own markup, inside the heading and the note.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string     $content The button's HTML.
		 * @param array      $block   The button block.
		 * @param array      $context The block's context.
		 * @param WC_Product $product The product.
		 *
		 * @return string
		 */
		public function single_block( $content, $block, $context, $product ) {
			$module = $this->get_module();
			$wtb    = $module->where_to_buy;
			$layout = alg_wc_aep_get_single_layout();
			$head   = alg_wc_aep_get_where_to_buy_heading();
			$note   = alg_wc_aep_get_paid_note();
			$anchor = $wtb->get_anchor_id( $product );

			wp_enqueue_style( Alg_WC_AEP_Where_To_Buy::STYLE );

			if ( 'list' === $layout ) {
				return $wtb->get_list_html( $product, $head, $note, false, $anchor );
			}

			$new_tab = alg_wc_aep_is_new_tab( $product, 'single' );
			$html    = $this->get_single_link_html( $content, $new_tab );
			if ( 'buttons' === $layout && apply_filters( 'alg_wc_aep_multiple_urls_single', true ) ) {
				foreach ( $module->get_urls( $product ) as $data ) {
					$html .= $this->get_single_link_html( $this->render_shop_button( $block, $context, $product, $data ), $new_tab ) .
						Alg_WC_AEP_Shops::get_checked_html( $data );
				}
			}

			return $wtb->get_open_html( $layout, $head, $anchor ) .
				'<div class="alg-wc-aep-wtb-block-buttons">' . $html . '</div>' .
			$wtb->get_close_html( $head, $note );
		}

		/**
		 * Get single link HTML: a shop button of the Add to Cart with Options block with the Links settings applied
		 * (WooCommerce opens external shops in a new tab there): the new tab or not, the screen reader text, and
		 * `rel="sponsored noopener"` while links are marked as paid.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $html    The button's HTML.
		 * @param bool   $new_tab Opens in a new tab.
		 *
		 * @return string
		 */
		public function get_single_link_html( $html, $new_tab ) {
			$html = (string) $html;
			if ( ! $new_tab ) {
				if ( class_exists( 'WP_HTML_Tag_Processor' ) ) {
					$tags = new WP_HTML_Tag_Processor( $html );
					while ( $tags->next_tag( 'a' ) ) {
						if ( '_blank' === $tags->get_attribute( 'target' ) ) {
							$tags->remove_attribute( 'target' );
						}
					}
					$html = $tags->get_updated_html();
				}
			} else {
				$html = alg_wc_aep_add_new_tab_hint( $html, 'a' );
			}
			if ( alg_wc_aep_is_paid_links_on() ) {
				$html = alg_wc_aep_add_rel_to_html( $html, 'sponsored noopener', '', 'a' );
			}
			return $html;
		}
	}

endif;

return new Alg_WC_AEP_Lists();

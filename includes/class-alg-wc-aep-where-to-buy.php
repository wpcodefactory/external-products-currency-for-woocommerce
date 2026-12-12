<?php
/**
 * Advanced External Products for WooCommerce - Where to Buy Block Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Where_To_Buy' ) ) :

	/**
	 * Alg_WC_AEP_Where_To_Buy class.
	 *
	 * What shoppers see on the product page of an external product while Where to buy is on for product pages: an
	 * optional heading, the shops in the chosen layout and an optional paid link note.
	 *
	 * Layouts: "buttons" (WooCommerce's button for the main shop, then one button per shop, as before), "list" (a
	 * compact list: shop name, price, button; the main shop first) and, in Pro, "select" (a dropdown). The buttons and
	 * dropdown layouts print exactly what they printed before when there is no heading and no note.
	 *
	 * The same block in posts and pages (shortcode and block): `get_html()`, links only (no forms).
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Where_To_Buy {

		/**
		 * Style handle.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const STYLE = 'alg-wc-aep-where-to-buy';

		/**
		 * ID of the product page's Where to buy block: lists link to it ("More shops").
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const ANCHOR = 'alg-wc-aep-where-to-buy';

		/**
		 * The product page's anchor is printed (once per page).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var bool
		 */
		protected $anchor_done = false;

		/**
		 * One state per product being printed (`wrap`, `note`, `restore`).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var array
		 */
		protected $stack = array();

		/**
		 * Blocks printed on this page (for unique heading IDs).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var int
		 */
		protected $count = 0;

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			// WooCommerce prints the main shop form at priority 30 (classic templates and the Add to Cart form block).
			add_action( 'woocommerce_external_add_to_cart', array( $this, 'before' ), 29 );
			add_action( 'woocommerce_external_add_to_cart', array( $this, 'after' ), 31 );
			add_action( 'init', array( $this, 'register_style' ) );
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
		}

		/**
		 * Register the style (product pages, the shortcode and the block, in the editor too).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function register_style() {
			$plugin = alg_wc_advanced_external_products();
			$file   = '/assets/css/alg-wc-aep-where-to-buy.css';
			$ver    = ALG_WC_AEP_VERSION . '.' . (int) @filemtime( $plugin->plugin_path() . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_register_style( self::STYLE, $plugin->plugin_url() . $file, array(), $ver );
		}

		/**
		 * Get the anchor ID for a product's block: the product page's own product gets it, once per page.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 *
		 * @return string Empty when this block gets no anchor.
		 */
		public function get_anchor_id( $product ) {
			if (
				$this->anchor_done ||
				! function_exists( 'is_product' ) || ! is_product() ||
				! is_a( $product, 'WC_Product' ) || (int) $product->get_id() !== (int) get_queried_object_id()
			) {
				return '';
			}
			$this->anchor_done = true;
			return self::ANCHOR;
		}

		/**
		 * Is the Add to Cart with Options block being printed? Its product button gets the block instead (the lists
		 * class prints it), so the classic hooks inside it print nothing of their own.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 *
		 * @return bool
		 */
		public function is_in_block_form( $product ) {
			$module = ( alg_wc_advanced_external_products()->core->modules['multiple_urls'] ?? null );
			return (
				is_object( $module ) && is_object( $module->lists ) &&
				$module->lists->is_in_add_to_cart_with_options() &&
				$module->lists->is_block_single( $product )
			);
		}

		/**
		 * Is on for a product: Where to buy is on for product pages and the product is external with a link.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 *
		 * @return bool
		 */
		public function is_on( $product ) {
			return (
				alg_wc_aep_is_where_to_buy_on( 'single' ) &&
				$product &&
				alg_wc_aep_is_external_product( $product ) &&
				'' !== (string) $product->add_to_cart_url()
			);
		}

		/**
		 * Needs style: the block adds something of its own (a list, a heading or a note).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function needs_style() {
			return (
				'list' === alg_wc_aep_get_single_layout() ||
				'' !== alg_wc_aep_get_where_to_buy_heading() ||
				'' !== alg_wc_aep_get_paid_note()
			);
		}

		/**
		 * Register the style; enqueue it in the page head on external product pages that need it (blocks printed
		 * elsewhere, for example by a shortcode, enqueue it themselves).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function enqueue() {
			if ( ! wp_style_is( self::STYLE, 'registered' ) ) {
				$this->register_style();
			}

			if ( function_exists( 'is_product' ) && is_product() ) {
				$product = wc_get_product( get_queried_object_id() );
				if ( $this->is_on( $product ) && $this->needs_style() ) {
					wp_enqueue_style( self::STYLE );
				}
			}
		}

		/**
		 * Before the main shop form: the heading (buttons and dropdown), or the whole list instead of the form.
		 *
		 * The product page's own product gets the anchor ID; while lists show "More shops" links, its block always
		 * has a wrapper to carry it. Inside the Add to Cart with Options block nothing is printed here: the block's
		 * product button gets the Where to buy block (see `Alg_WC_AEP_Lists::single_block()`).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function before() {
			$product = alg_wc_aep_get_current_product();
			$state   = array(
				'wrap'    => false,
				'note'    => '',
				'restore' => false,
			);

			if ( $this->is_on( $product ) && ! $this->is_in_block_form( $product ) ) {
				$layout  = alg_wc_aep_get_single_layout();
				$heading = alg_wc_aep_get_where_to_buy_heading();
				$note    = alg_wc_aep_get_paid_note();
				$short   = alg_wc_aep_is_lists_short();

				if ( 'list' === $layout ) {
					$priority = has_action( 'woocommerce_external_add_to_cart', 'woocommerce_external_add_to_cart' );
					if ( false !== $priority ) {
						remove_action( 'woocommerce_external_add_to_cart', 'woocommerce_external_add_to_cart', $priority );
						$state['restore'] = $priority;
					}
					wp_enqueue_style( self::STYLE );
					echo $this->get_list_html( $product, $heading, $note, false, $this->get_anchor_id( $product ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				} elseif ( '' !== $heading || '' !== $note || $short ) {
					if ( '' !== $heading || '' !== $note ) {
						wp_enqueue_style( self::STYLE );
					}
					echo $this->get_open_html( $layout, $heading, $this->get_anchor_id( $product ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					$state['wrap'] = ( '' !== $heading ? 'section' : 'div' );
					$state['note'] = $note;
				}
			}

			$this->stack[] = $state;
		}

		/**
		 * After the main shop form (and the other shops' buttons): the note, or the main form put back after the list.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function after() {
			$state = array_pop( $this->stack );
			if ( ! is_array( $state ) ) {
				return;
			}
			if ( false !== $state['restore'] ) {
				add_action( 'woocommerce_external_add_to_cart', 'woocommerce_external_add_to_cart', $state['restore'] );
			}
			if ( $state['wrap'] ) {
				echo $this->get_note_html( $state['note'] ) . '</' . esc_attr( $state['wrap'] ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		/**
		 * Get open HTML: the block's start and its heading.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $layout  Layout.
		 * @param string $heading Heading (empty: none).
		 * @param string $anchor  The block's ID (empty: none).
		 *
		 * @return string
		 */
		public function get_open_html( $layout, $heading, $anchor = '' ) {
			++$this->count;
			$class = 'alg-wc-aep-where-to-buy alg-wc-aep-where-to-buy-' . sanitize_html_class( $layout );
			$attr  = ( '' !== $anchor ? ' id="' . esc_attr( $anchor ) . '"' : '' );
			if ( '' === $heading ) {
				return '<div class="' . esc_attr( $class ) . '"' . $attr . '>';
			}
			$id = 'alg-wc-aep-wtb-heading-' . $this->count;
			return '<section class="' . esc_attr( $class ) . '"' . $attr . ' aria-labelledby="' . esc_attr( $id ) . '">' .
				'<h2 class="alg-wc-aep-wtb-heading" id="' . esc_attr( $id ) . '">' . esc_html( $heading ) . '</h2>';
		}

		/**
		 * Get close HTML: the block's end, after the paid link note.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $heading Heading (empty: none).
		 * @param string $note    Paid link note (empty: none).
		 *
		 * @return string
		 */
		public function get_close_html( $heading, $note ) {
			return $this->get_note_html( $note ) . ( '' !== $heading ? '</section>' : '</div>' );
		}

		/**
		 * Get note HTML: the paid link note (plain text, simple links allowed).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $note Note (empty: none).
		 *
		 * @return string
		 */
		public function get_note_html( $note ) {
			if ( '' === $note ) {
				return '';
			}
			$allowed = array(
				'a'      => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
				'strong' => array(),
				'em'     => array(),
				'br'     => array(),
			);
			return '<p class="alg-wc-aep-paid-note">' . wp_kses( $note, $allowed ) . '</p>';
		}

		/**
		 * Get list items: the main shop first, then the other shops.
		 *
		 * Each item: `main`, `name`, `url`, `text` (button), `price` (HTML, empty when the shop has none), `checked`
		 * (the "Price checked on" text). The main shop's price is the product's own price, except for Amazon links:
		 * Amazon allows prices only from its own feed. Other shops show the price typed for them, never the product's.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 * @param string     $context "list" (List with prices: the text without the price) or "button" (Buttons in
		 *                            posts: the price follows the text).
		 * @param bool       $all     Every shop, whatever the product page shows (the shortcode and the block).
		 *
		 * @return array
		 */
		public function get_list_items( $product, $context = 'list', $all = false ) {
			$main_url  = (string) $product->add_to_cart_url();
			$main_name = alg_wc_aep_get_main_shop_name( $product );
			$items     = array(
				array(
					'main'    => true,
					'name'    => ( '' !== $main_name ? $main_name : alg_wc_aep_get_shop_domain( $main_url ) ),
					'url'     => $main_url,
					'text'    => (string) $product->single_add_to_cart_text(),
					'price'   => ( alg_wc_aep_is_amazon_url( $main_url ) ? '' : (string) $product->get_price_html() ),
					'checked' => '',
				),
			);

			if ( $all || apply_filters( 'alg_wc_aep_multiple_urls_single', true ) ) {
				foreach ( alg_wc_aep_get_shops( $product ) as $row ) {
					$row     = Alg_WC_AEP_Shops::get_row( $row );
					$name    = ( '' !== $row['shop'] ? $row['shop'] : ( '' !== $row['label'] ? $row['label'] : alg_wc_aep_get_shop_domain( $row['url'] ) ) );
					$items[] = array(
						'main'    => false,
						'name'    => $name,
						'url'     => $row['url'],
						'text'    => Alg_WC_AEP_Shops::get_button_text( $row, $product, ( 'button' === $context ? 'button' : 'list' ) ),
						'price'   => Alg_WC_AEP_Shops::get_price_html( $row, $product ),
						'checked' => Alg_WC_AEP_Shops::get_checked_text( $row ),
					);
				}
			}

			/**
			 * Filters the shops of the "List with prices" layout (and of the buttons in posts).
			 *
			 * @since 2.7.0
			 *
			 * @param array      $items   Items: main, name, url, text, price (HTML), checked.
			 * @param WC_Product $product The product.
			 * @param string     $context "list" or "button".
			 */
			return (array) apply_filters( 'alg_wc_aep_where_to_buy_list_items', $items, $product, $context );
		}

		/**
		 * Get button class of a shop link: the theme's button, the main shop as the theme's main button.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param bool $main The main shop.
		 *
		 * @return string
		 */
		public function get_button_class( $main ) {
			$theme = ( function_exists( 'wc_wp_theme_get_element_class_name' ) ? (string) wc_wp_theme_get_element_class_name( 'button' ) : '' );
			return 'button' . ( $main ? ' alt' : '' ) . ' alg-wc-aep-wtb-button' . ( '' !== $theme ? ' ' . $theme : '' );
		}

		/**
		 * Can show: a published external product with a shop link that the visitor may see.
		 *
		 * Other products only through `alg_wc_aep_where_to_buy_can_show` (they have no main shop: the block lists their
		 * other shops), with the same password and status checks.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 *
		 * @return bool
		 */
		public function can_show( $product ) {
			if (
				! is_a( $product, 'WC_Product' ) ||
				post_password_required( $product->get_id() ) ||
				( 'publish' !== $product->get_status() && ! current_user_can( 'read_post', $product->get_id() ) )
			) {
				return false;
			}
			$ok = (
				alg_wc_aep_is_external_product( $product ) &&
				'' !== alg_wc_aep_get_shop_url( (string) $product->add_to_cart_url() )
			);
			/**
			 * Filters whether a product's Where to buy block shows in posts and pages (shortcode, block). Products that
			 * are not External/Affiliate have no main shop: only their other shops are listed.
			 *
			 * @since 2.7.0
			 *
			 * @param bool       $ok      Shows (a published or readable External/Affiliate product with a shop link).
			 * @param WC_Product $product The product (not password protected, published or readable).
			 */
			return (bool) apply_filters( 'alg_wc_aep_where_to_buy_can_show', $ok, $product );
		}

		/**
		 * Get HTML: the Where to buy block of a product in posts and pages (shortcode, block): heading, the shops in the
		 * chosen layout, the paid link note. Links only, no forms, so the block also works inside other forms.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 * @param array      $args    `layout` (empty or not offered: as on product pages), `heading` (null: as on
		 *                            product pages; empty: none).
		 *
		 * @return string Empty when the product can not be shown.
		 */
		public function get_html( $product, $args = array() ) {
			if ( ! $this->can_show( $product ) ) {
				return '';
			}
			/**
			 * Filters the arguments of a product's Where to buy block in posts and pages, before the defaults apply.
			 *
			 * @since 2.7.0
			 *
			 * @param array      $args    `layout`, `heading` (null or missing: as on product pages).
			 * @param WC_Product $product The product.
			 */
			$args    = (array) apply_filters( 'alg_wc_aep_where_to_buy_html_args', (array) $args, $product );
			$args    = wp_parse_args(
				$args,
				array(
					'layout'  => '',
					'heading' => null,
				)
			);
			$layout  = (string) $args['layout'];
			$layout  = ( '' !== $layout && array_key_exists( $layout, alg_wc_aep_get_single_layouts() ) ? $layout : alg_wc_aep_get_single_layout() );
			$heading = ( null === $args['heading'] ? alg_wc_aep_get_where_to_buy_heading() : trim( sanitize_text_field( (string) $args['heading'] ) ) );
			$note    = alg_wc_aep_get_paid_note();

			wp_enqueue_style( self::STYLE );

			/**
			 * Filters the Where to buy block of a product in posts and pages (shortcode, block).
			 *
			 * @since 2.7.0
			 *
			 * @param string     $html    HTML.
			 * @param WC_Product $product The product.
			 * @param string     $layout  Layout.
			 */
			return (string) apply_filters( 'alg_wc_aep_where_to_buy_html', $this->get_layout_html( $product, $layout, $heading, $note ), $product, $layout );
		}

		/**
		 * Get layout HTML: the Where to buy block in posts and pages in a layout.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 * @param string     $layout  Layout.
		 * @param string     $heading Heading (empty: none).
		 * @param string     $note    Paid link note (empty: none).
		 *
		 * @return string
		 */
		public function get_layout_html( $product, $layout, $heading, $note ) {
			if ( 'list' === $layout ) {
				return $this->get_list_html( $product, $heading, $note, true );
			}
			if ( 'buttons' !== $layout ) {
				/**
				 * Filters the Where to buy block in posts for a layout other than Buttons and List with prices.
				 *
				 * @since 2.7.0
				 *
				 * @param string     $html    HTML (empty: the Buttons layout is used).
				 * @param string     $layout  Layout.
				 * @param WC_Product $product The product.
				 * @param string     $heading Heading (empty: none).
				 * @param string     $note    Paid link note (empty: none).
				 */
				$html = (string) apply_filters( 'alg_wc_aep_where_to_buy_layout_html', '', $layout, $product, $heading, $note );
				if ( '' !== $html ) {
					return $html;
				}
			}
			return $this->get_buttons_html( $product, $heading, $note );
		}

		/**
		 * Get buttons HTML: the "Buttons" layout in posts, one link button per shop, the main shop first.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 * @param string     $heading Heading (empty: none).
		 * @param string     $note    Paid link note (empty: none).
		 *
		 * @return string
		 */
		public function get_buttons_html( $product, $heading, $note ) {
			$new_tab = alg_wc_aep_is_new_tab( $product, 'single' );
			$attrs   = $this->get_link_attributes( $new_tab );

			$html = $this->get_open_html( 'buttons', $heading ) . '<ul class="alg-wc-aep-wtb-buttons">';
			foreach ( $this->get_list_items( $product, 'button', true ) as $item ) {
				$url = esc_url( isset( $item['url'] ) ? $item['url'] : '', array( 'http', 'https' ) );
				if ( '' === $url ) {
					continue;
				}
				$checked = ( isset( $item['checked'] ) ? (string) $item['checked'] : '' );
				$html   .= '<li class="alg-wc-aep-wtb-buttons-item">' .
					'<a class="' . esc_attr( $this->get_button_class( ! empty( $item['main'] ) ) ) . '" href="' . $url . '"' . $attrs . '>' .
						esc_html( isset( $item['text'] ) ? $item['text'] : '' ) .
						( $new_tab ? alg_wc_aep_get_new_tab_hint() : '' ) .
					'</a>' .
					( '' !== $checked ? '<small class="alg-wc-aep-wtb-checked">' . esc_html( $checked ) . '</small>' : '' ) .
				'</li>';
			}
			return $html . '</ul>' . $this->get_close_html( $heading, $note );
		}

		/**
		 * Get link attributes of a partner link: target and rel.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param bool $new_tab Opens in a new tab.
		 *
		 * @return string
		 */
		public function get_link_attributes( $new_tab ) {
			$rel = '';
			if ( alg_wc_aep_is_paid_links_on() ) {
				$rel = alg_wc_aep_merge_rel( $rel, 'sponsored noopener' );
			}
			if ( $new_tab ) {
				$rel = alg_wc_aep_merge_rel( $rel, 'noopener' );
			}
			return ( $new_tab ? ' target="_blank"' : '' ) . ( '' !== $rel ? ' rel="' . esc_attr( $rel ) . '"' : '' );
		}

		/**
		 * Get list HTML: the "List with prices" layout.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 * @param string     $heading Heading (empty: none).
		 * @param string     $note    Paid link note (empty: none).
		 * @param bool       $all     Every shop, whatever the product page shows (the shortcode and the block).
		 * @param string     $anchor  The block's ID (empty: none).
		 *
		 * @return string
		 */
		public function get_list_html( $product, $heading, $note, $all = false, $anchor = '' ) {
			$items     = $this->get_list_items( $product, 'list', $all );
			$has_price = false;
			foreach ( $items as $item ) {
				if ( isset( $item['price'] ) && '' !== $item['price'] ) {
					$has_price = true;
					break;
				}
			}
			$new_tab = alg_wc_aep_is_new_tab( $product, 'single' );
			$attrs   = $this->get_link_attributes( $new_tab );

			$html = $this->get_open_html( 'list', $heading, $anchor ) . '<ul class="alg-wc-aep-wtb-list">';
			foreach ( $items as $item ) {
				$url = esc_url( isset( $item['url'] ) ? $item['url'] : '', array( 'http', 'https' ) );
				if ( '' === $url ) {
					continue;
				}
				$main    = ! empty( $item['main'] );
				$price   = ( isset( $item['price'] ) ? (string) $item['price'] : '' );
				$checked = ( isset( $item['checked'] ) ? (string) $item['checked'] : '' );
				$button  = $this->get_button_class( $main );

				$html .= '<li class="alg-wc-aep-wtb-item' . ( $main ? ' is-main' : '' ) . '">';
				$html .= '<div class="alg-wc-aep-wtb-shop"><span class="alg-wc-aep-wtb-shop-name">' . esc_html( isset( $item['name'] ) ? $item['name'] : '' ) . '</span>';
				if ( '' !== $checked ) {
					$html .= '<small class="alg-wc-aep-wtb-checked">' . esc_html( $checked ) . '</small>';
				}
				$html .= '</div>';
				if ( '' !== $price ) {
					$html .= '<div class="alg-wc-aep-wtb-price">' . wp_kses_post( $price ) . '</div>';
				} elseif ( $has_price ) {
					$html .= '<div class="alg-wc-aep-wtb-price is-empty">' . esc_html__( 'See the price at the shop', 'external-products-currency-for-woocommerce' ) . '</div>';
				}
				$html .= '<a class="' . esc_attr( $button ) . '" href="' . $url . '"' . $attrs . '>' .
					esc_html( isset( $item['text'] ) ? $item['text'] : '' ) .
					( $new_tab ? alg_wc_aep_get_new_tab_hint() : '' ) .
				'</a>';
				$html .= '</li>';
			}
			$html .= '</ul>' . $this->get_close_html( $heading, $note );

			return $html;
		}
	}

endif;

return new Alg_WC_AEP_Where_To_Buy();

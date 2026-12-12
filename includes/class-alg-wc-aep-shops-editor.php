<?php
/**
 * Advanced External Products for WooCommerce - Shops Editor Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Shops_Editor' ) ) :

	/**
	 * Alg_WC_AEP_Shops_Editor class.
	 *
	 * The "Where to buy" product data tab: one row per extra shop (shop name, link, button text, price, currency, date
	 * the price was checked), with checks, a live preview and the "saved but hidden" hint. Shown while the product type
	 * is External/Affiliate, also on new products and right after a type change. Plain inputs with array names, so it
	 * saves without JavaScript too.
	 *
	 * Other product types can get the tab through `alg_wc_aep_where_to_buy_editor_product_types`: they have no main shop
	 * (the product keeps its own buy button), so the main shop part is hidden for them (elements marked
	 * `data-main-only`; elements marked `data-no-main-only` show instead).
	 *
	 * Extension points: actions `alg_wc_aep_where_to_buy_editor_head`, `alg_wc_aep_where_to_buy_editor_before_rows`,
	 * `alg_wc_aep_where_to_buy_editor_after_rows` and `alg_wc_aep_where_to_buy_editor_row_fields`; filters
	 * `alg_wc_aep_where_to_buy_editor_product_types` and `alg_wc_aep_where_to_buy_editor_config`; in the browser
	 * `window.algWcAepShops` (`addRow()`, `getRows()`, `update()`) and the events `alg-wc-aep-shops-ready` (document)
	 * and `alg-wc-aep-shops-change` (editor).
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Shops_Editor {

		/**
		 * Nonce action of the editor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const NONCE = 'alg_wc_aep_shops';

		/**
		 * Action (admin-post and AJAX) and nonce action that turns on Where to buy on product pages.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const TURN_ON = 'alg_wc_aep_turn_on_where_to_buy';

		/**
		 * Index used in the row template (the browser replaces it).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const TEMPLATE_INDEX = 'x';

		/**
		 * Number of the first shop row: 2 after a main shop, 1 for products without one.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var int
		 */
		protected $first_number = 2;

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_tab' ) );
			add_action( 'woocommerce_product_data_panels', array( $this, 'render_panel' ) );
			add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
			add_action( 'admin_notices', array( $this, 'admin_notices' ) );
			add_action( 'admin_post_' . self::TURN_ON, array( $this, 'turn_on' ) );
			add_action( 'wp_ajax_' . self::TURN_ON, array( $this, 'turn_on' ) );
		}

		/**
		 * Is product screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function is_product_screen() {
			$screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
			return ( $screen && 'product' === $screen->id );
		}

		/**
		 * Get the product types whose product screen shows the Where to buy tab and saves its shops.
		 *
		 * External/Affiliate always; other types only when added through the filter. Those types have no main shop: the
		 * product keeps its own buy button and lists the other shops only.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array Product types, "external" first.
		 */
		public function get_product_types() {
			/**
			 * Filters the product types whose product screen shows the Where to buy tab and saves its shops.
			 *
			 * @since 2.7.0
			 *
			 * @param array $types Product types (default: "external").
			 */
			$types = (array) apply_filters( 'alg_wc_aep_where_to_buy_editor_product_types', array( 'external' ) );
			$types = array_filter( array_map( 'sanitize_key', array_filter( $types, 'is_string' ) ) );
			return array_values( array_unique( array_merge( array( 'external' ), $types ) ) );
		}

		/**
		 * Is the product of a type without a main shop (a type added through the filter, not External/Affiliate)?
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 *
		 * @return bool
		 */
		public function is_no_main( $product ) {
			return (
				is_a( $product, 'WC_Product' ) &&
				! $product->is_type( 'external' ) &&
				in_array( $product->get_type(), $this->get_product_types(), true )
			);
		}

		/**
		 * Add the "Where to buy" tab, shown while the product type is External/Affiliate (or another type added through
		 * `alg_wc_aep_where_to_buy_editor_product_types`).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $tabs Product data tabs.
		 *
		 * @return array
		 */
		public function add_tab( $tabs ) {
			$tabs['alg_wc_aep_where_to_buy'] = array(
				'label'    => __( 'Where to buy', 'external-products-currency-for-woocommerce' ),
				'target'   => 'alg_wc_aep_where_to_buy_data',
				'class'    => array_map(
					function ( $type ) {
						return 'show_if_' . $type;
					},
					$this->get_product_types()
				),
				'priority' => 15,
			);
			return $tabs;
		}

		/**
		 * Enqueue the editor script on product screens (its look is in the plugin's admin stylesheet).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function enqueue() {
			if ( ! $this->is_product_screen() ) {
				return;
			}
			list( $url, $ver ) = Alg_WC_AEP_Admin_UI::asset( '/assets/js/alg-wc-aep-shops-editor.js' );
			wp_enqueue_script( 'alg-wc-aep-shops-editor', $url, array(), $ver, true );
		}

		/**
		 * Get current product of the edit screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return WC_Product|false
		 */
		public function get_screen_product() {
			global $post;
			return ( $post && isset( $post->ID ) ? wc_get_product( $post->ID ) : false );
		}

		/**
		 * Is Where to buy on for product pages.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function is_single_on() {
			return alg_wc_aep_is_where_to_buy_on( 'single' );
		}

		/**
		 * Get main shop URL of the product (WooCommerce's own Product URL).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 *
		 * @return string
		 */
		public function get_main_url( $product ) {
			return ( $product && is_callable( array( $product, 'get_product_url' ) ) ? (string) $product->get_product_url( 'edit' ) : '' );
		}

		/**
		 * Get main shop button text (what shoppers see on the main button).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 *
		 * @return string
		 */
		public function get_main_text( $product ) {
			if ( $product && is_callable( array( $product, 'get_button_text' ) ) && '' !== (string) $product->get_button_text( 'edit' ) ) {
				return (string) $product->get_button_text( 'edit' );
			}
			return $this->get_default_main_text();
		}

		/**
		 * Get WooCommerce's default button text for external products.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function get_default_main_text() {
			$external = new WC_Product_External();
			return (string) $external->single_add_to_cart_text();
		}

		/**
		 * Get the editor's settings for the browser.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 *
		 * @return array
		 */
		public function get_config( $product ) {
			global $wp_locale;

			$symbols = array();
			foreach ( array_keys( get_woocommerce_currencies() ) as $code ) {
				$symbols[ $code ] = html_entity_decode( get_woocommerce_currency_symbol( $code ), ENT_QUOTES, 'UTF-8' );
			}

			$months      = array();
			$months_full = array();
			for ( $i = 1; $i <= 12; $i++ ) {
				$month         = $wp_locale->get_month( $i );
				$months[]      = $wp_locale->get_month_abbrev( $month );
				$months_full[] = $month;
			}

			/**
			 * Filters how the editor previews the shops on the product page: "buttons" or "select".
			 *
			 * @since 2.7.0
			 *
			 * @param string           $layout  Layout.
			 * @param WC_Product|false $product The product.
			 */
			$layout = apply_filters( 'alg_wc_aep_where_to_buy_preview_layout', alg_wc_aep_get_single_layout(), $product );

			$config = array(
				'productCurrency' => Alg_WC_AEP_Shops::get_product_currency( $product ? $product : null ),
				'currencies'      => $symbols,
				'price'           => array(
					'decimals'    => wc_get_price_decimals(),
					'decimalSep'  => wc_get_price_decimal_separator(),
					'thousandSep' => wc_get_price_thousand_separator(),
					'format'      => html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' ),
				),
				'dateFormat'      => Alg_WC_AEP_Shops::get_date_format(),
				'months'          => $months,
				'monthsFull'      => $months_full,
				'defaultMainText' => $this->get_default_main_text(),
				'layout'          => ( in_array( $layout, array( 'select', 'list' ), true ) ? $layout : 'buttons' ),
				'heading'         => alg_wc_aep_get_where_to_buy_heading(),
				'note'            => wp_strip_all_tags( alg_wc_aep_get_paid_note() ),
				'singleOn'        => $this->is_single_on(),
				'noMainTypes'     => array_values( array_diff( $this->get_product_types(), array( 'external' ) ) ),
				'noMain'          => array(
					'heading' => '',
					'button'  => '',
					'note'    => '',
				),
				'ajaxUrl'         => admin_url( 'admin-ajax.php' ),
				'turnOnNonce'     => wp_create_nonce( self::TURN_ON ),
				'i18n'            => array(
					/* translators: %s: Shop name or domain, e.g. Summit Outfitters. */
					'buyAt'         => __( 'Buy at %s', 'external-products-currency-for-woocommerce' ),
					'buyProduct'    => __( 'Buy product', 'external-products-currency-for-woocommerce' ),
					/* translators: 1: Button text or shop name, e.g. "Buy at Summit Outfitters". 2: Price at that shop, e.g. "389,00 $". */
					'withPrice'     => __( '%1$s (%2$s)', 'external-products-currency-for-woocommerce' ),
					/* translators: 1: Shop name, e.g. "Summit Outfitters". 2: Price at that shop, e.g. "389,00 $". 3: Date the price was checked, e.g. 3 Dec 2026. */
					'withDate'      => __( '%1$s (%2$s, checked on %3$s)', 'external-products-currency-for-woocommerce' ),
					'seePrice'      => __( 'See the price at the shop', 'external-products-currency-for-woocommerce' ),
					/* translators: %s: Date, e.g. 3 Dec 2026. */
					'checkedOn'     => __( 'Price checked on %s', 'external-products-currency-for-woocommerce' ),
					'newShop'       => __( 'New shop', 'external-products-currency-for-woocommerce' ),
					/* translators: %d: Shop number in the list, e.g. 2. */
					'moveUp'        => __( 'Move shop %d up', 'external-products-currency-for-woocommerce' ),
					/* translators: %d: Shop number in the list, e.g. 2. */
					'moveDown'      => __( 'Move shop %d down', 'external-products-currency-for-woocommerce' ),
					/* translators: %d: Shop number in the list, e.g. 2. */
					'remove'        => __( 'Remove shop %d', 'external-products-currency-for-woocommerce' ),
					/* translators: %d: New position of the shop in the list, e.g. 3. */
					'moved'         => __( 'Shop moved to position %d.', 'external-products-currency-for-woocommerce' ),
					'removed'       => __( 'Shop removed. It is deleted when you update the product.', 'external-products-currency-for-woocommerce' ),
					'added'         => __( 'Shop added.', 'external-products-currency-for-woocommerce' ),
					'badScheme'     => $this->get_message( 'scheme' ),
					'badLink'       => $this->get_message( 'link' ),
					'noLink'        => $this->get_message( 'empty' ),
					'duplicateMain' => $this->get_message( 'duplicate_main' ),
					/* translators: %d: Shop number in the list, e.g. 2. */
					'duplicate'     => __( 'Shop %d has the same link.', 'external-products-currency-for-woocommerce' ),
					'amazon'        => $this->get_message( 'amazon' ),
					'addHttps'      => __( 'Add https://', 'external-products-currency-for-woocommerce' ),
					'clearPrice'    => __( 'Clear the price', 'external-products-currency-for-woocommerce' ),
					'hiddenBad'     => __( 'Shops with a link to fix are not shown to shoppers.', 'external-products-currency-for-woocommerce' ),
					'mainMissing'   => $this->get_message( 'main_missing' ),
					'noMainLink'    => __( 'No link yet', 'external-products-currency-for-woocommerce' ),
					'chooseShop'    => __( 'Choose a shop', 'external-products-currency-for-woocommerce' ),
					'turnedOn'      => __( 'Where to buy is on. Shoppers now see these shops on product pages.', 'external-products-currency-for-woocommerce' ),
					'turnOnFailed'  => __( 'Where to buy could not be turned on here. Use the settings link instead.', 'external-products-currency-for-woocommerce' ),
				),
			);

			/**
			 * Filters the editor's settings for the browser. `noMain` (`heading`, `button`, `note`) is what the preview
			 * shows for product types without a main shop: the heading above the shops, the text of the product's own
			 * button and a note under the preview.
			 *
			 * @since 2.7.0
			 *
			 * @param array            $config  Settings.
			 * @param WC_Product|false $product The product.
			 */
			return (array) apply_filters( 'alg_wc_aep_where_to_buy_editor_config', $config, $product );
		}

		/**
		 * Get a message shown in the editor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id Message ID.
		 *
		 * @return string
		 */
		public function get_message( $id ) {
			switch ( $id ) {
				case 'scheme':
					return __( 'This link must start with https:// or http://. Shoppers would land on a broken page.', 'external-products-currency-for-woocommerce' );
				case 'link':
					return __( 'This link is not a complete web address. Shoppers would land on a broken page.', 'external-products-currency-for-woocommerce' );
				case 'empty':
					return __( 'This shop has no link yet. Rows without a link are not saved.', 'external-products-currency-for-woocommerce' );
				case 'duplicate_main':
					return __( 'The main shop has the same link.', 'external-products-currency-for-woocommerce' );
				case 'amazon':
					return __( 'Amazon allows prices only from its own product feed. Leave the price empty for Amazon links.', 'external-products-currency-for-woocommerce' );
				case 'main_missing':
					return __( 'Add the Product URL in the General tab first. Without it, shoppers see no shops at all.', 'external-products-currency-for-woocommerce' );
			}
			return '';
		}

		/**
		 * Render the "Where to buy" panel.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_panel() {
			$product  = $this->get_screen_product();
			$rows     = ( $product ? Alg_WC_AEP_Shops::get_rows( $product, 'edit' ) : array() );
			$main_url = $this->get_main_url( $product );
			$panel_id = 'alg_wc_aep_where_to_buy_data';
			$no_main  = $this->is_no_main( $product );

			$this->first_number = ( $no_main ? 1 : 2 );
			?>
			<div id="<?php echo esc_attr( $panel_id ); ?>" class="panel hidden alg-wc-aep-ui alg-wc-aep-wtb" data-config="<?php echo esc_attr( wp_json_encode( $this->get_config( $product ) ) ); ?>">
				<noscript><style>#woocommerce-product-data #<?php echo esc_html( $panel_id ); ?>.hidden{display:flex}</style></noscript>
				<div class="alg-wc-aep-wtb-head">
					<h2 class="alg-wc-aep-wtb-title"><?php esc_html_e( 'Where to buy', 'external-products-currency-for-woocommerce' ); ?></h2>
					<p class="alg-wc-aep-wtb-intro" data-main-only<?php echo ( $no_main ? ' hidden' : '' ); ?>><?php esc_html_e( 'Shoppers see these shops after the main shop, in this order. Empty rows are skipped.', 'external-products-currency-for-woocommerce' ); ?></p>
					<?php
					/**
					 * Fires in the head of the Where to buy editor, after its intro (e.g. the intro for product types
					 * without a main shop, marked `data-no-main-only`).
					 *
					 * @since 2.7.0
					 *
					 * @param WC_Product|false $product The product.
					 * @param bool             $no_main The product's type has no main shop.
					 */
					do_action( 'alg_wc_aep_where_to_buy_editor_head', $product, $no_main );
					?>
					<noscript><p class="alg-wc-aep-wtb-intro"><?php esc_html_e( 'To remove a shop, empty its link and update the product.', 'external-products-currency-for-woocommerce' ); ?></p></noscript>
				</div>

				<?php $this->render_hidden_hint( $product, ( $no_main ? array() : $rows ) ); ?>

				<?php
				/**
				 * Fires before the shop rows of the Where to buy editor.
				 *
				 * @since 2.7.0
				 *
				 * @param WC_Product|false $product The product.
				 * @param array            $rows    The rows as stored.
				 */
				do_action( 'alg_wc_aep_where_to_buy_editor_before_rows', $product, $rows );
				?>

				<?php $this->render_main_shop( $product, $main_url, $no_main ); ?>

				<ol class="alg-wc-aep-shop-rows" data-rows>
					<?php
					$context = array(
						'main_url' => $main_url,
						'seen'     => array(),
					);
					foreach ( $rows as $index => $row ) {
						$this->render_row( $row, $index, $product, $context );
					}
					// One empty row: a new shop is typed straight in (the browser adds more with "Add a shop").
					$this->render_row( array(), count( $rows ), $product );
					?>
				</ol>
				<p class="alg-wc-aep-empty" data-empty hidden><?php esc_html_e( 'No other shops yet.', 'external-products-currency-for-woocommerce' ); ?></p>
				<template id="alg-wc-aep-shop-row-template"><?php $this->render_row( array(), self::TEMPLATE_INDEX, $product ); ?></template>

				<p class="alg-wc-aep-add-row" data-js-only hidden>
					<button type="button" class="btn btn-secondary btn-sm" data-add-row><?php esc_html_e( 'Add a shop', 'external-products-currency-for-woocommerce' ); ?></button>
				</p>

				<?php
				/**
				 * Fires after the shop rows of the Where to buy editor (saved shops, suggestions).
				 *
				 * @since 2.7.0
				 *
				 * @param WC_Product|false $product The product.
				 * @param array            $rows    The rows as stored.
				 */
				do_action( 'alg_wc_aep_where_to_buy_editor_after_rows', $product, $rows );
				?>

				<div class="alg-wc-aep-preview" data-js-only hidden>
					<h3 class="alg-wc-aep-preview-title"><?php esc_html_e( 'What shoppers see on the product page', 'external-products-currency-for-woocommerce' ); ?></h3>
					<div class="alg-wc-aep-preview-body" data-preview></div>
				</div>
				<p class="screen-reader-text" data-announce aria-live="polite"></p>

				<input type="hidden" name="alg_wc_aep_shops_editor" value="1" />
				<?php wp_nonce_field( self::NONCE, '_alg_wc_aep_shops_nonce', false ); ?>
			</div>
			<?php
		}

		/**
		 * Render the "saved but hidden" hint: the product has shops, product pages do not show them.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 * @param array            $rows    The rows.
		 */
		public function render_hidden_hint( $product, $rows ) {
			$show = ( ! $this->is_single_on() && ! empty( $rows ) );
			?>
			<div class="alg-wc-aep-msg is-warn alg-wc-aep-hidden-hint" data-hidden-hint<?php echo ( $show ? '' : ' hidden' ); ?>>
				<p><strong><?php esc_html_e( 'Shops are saved but hidden on your store.', 'external-products-currency-for-woocommerce' ); ?></strong> <?php esc_html_e( 'Turn on Where to buy to show them on product pages.', 'external-products-currency-for-woocommerce' ); ?></p>
				<p class="alg-wc-aep-hidden-hint-actions">
					<?php if ( current_user_can( 'manage_woocommerce' ) ) : ?>
						<a class="btn btn-primary btn-sm" data-turn-on href="<?php echo esc_url( $this->get_turn_on_url( $product ) ); ?>"><?php esc_html_e( 'Turn on Where to buy', 'external-products-currency-for-woocommerce' ); ?></a>
						<a class="btn btn-text btn-sm" href="<?php echo esc_url( $this->get_settings_url() ); ?>"><?php esc_html_e( 'Open the settings', 'external-products-currency-for-woocommerce' ); ?></a>
					<?php else : ?>
						<?php esc_html_e( 'Ask a store manager to turn on Where to buy in the settings.', 'external-products-currency-for-woocommerce' ); ?>
					<?php endif; ?>
				</p>
			</div>
			<div class="alg-wc-aep-msg is-ok" data-turned-on role="status" hidden></div>
			<?php
		}

		/**
		 * Get turn on URL (works without JavaScript; the editor uses AJAX so typed rows are not lost).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 *
		 * @return string
		 */
		public function get_turn_on_url( $product ) {
			return wp_nonce_url(
				add_query_arg(
					array(
						'action'     => self::TURN_ON,
						'product_id' => ( $product ? $product->get_id() : 0 ),
					),
					admin_url( 'admin-post.php' )
				),
				self::TURN_ON
			);
		}

		/**
		 * Get settings URL (the Where to buy settings).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function get_settings_url() {
			// Built here, not with Alg_WC_AEP_Admin_UI: the editor also renders where only the core is loaded (WP-CLI, REST).
			return admin_url( 'admin.php?page=alg-wc-aep-settings' ) . '#where-to-buy';
		}

		/**
		 * Render the main shop: WooCommerce's own Product URL and Button text, edited in the General tab.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product  The product.
		 * @param string           $main_url The Product URL.
		 * @param bool             $no_main  The product's type has no main shop (the part starts hidden).
		 */
		public function render_main_shop( $product, $main_url, $no_main = false ) {
			?>
			<div class="alg-wc-aep-main-shop" data-main data-main-only<?php echo ( $no_main ? ' hidden' : '' ); ?>>
				<span class="alg-wc-aep-shop-row-number" aria-hidden="true">1</span>
				<div class="alg-wc-aep-main-shop-body">
					<p class="alg-wc-aep-main-shop-title">
						<strong><?php esc_html_e( 'Main shop', 'external-products-currency-for-woocommerce' ); ?></strong>
						<span class="alg-wc-aep-main-shop-text" data-main-text><?php echo esc_html( $this->get_main_text( $product ) ); ?></span>
					</p>
					<p class="alg-wc-aep-main-shop-link" data-main-url><?php echo esc_html( '' !== $main_url ? $main_url : __( 'No link yet', 'external-products-currency-for-woocommerce' ) ); ?></p>
					<?php $this->render_main_shop_name( $product, $main_url ); ?>
					<?php
					/**
					 * Fires inside the main shop of the Where to buy editor, after its "Shop name" field.
					 *
					 * @since 2.7.0
					 *
					 * @param WC_Product|false $product  The product.
					 * @param string           $main_url The Product URL.
					 */
					do_action( 'alg_wc_aep_where_to_buy_editor_main_fields', $product, $main_url );
					?>
					<p class="description">
						<?php
						printf(
							/* translators: %s: "General tab" link. */
							esc_html__( 'The main shop is the Product URL and Button text in the %s.', 'external-products-currency-for-woocommerce' ),
							'<a href="#general_product_data" data-goto-general>' . esc_html__( 'General tab', 'external-products-currency-for-woocommerce' ) . '</a>'
						);
						?>
					</p>
					<p class="alg-wc-aep-msg is-bad" data-main-missing<?php echo ( '' === $main_url ? '' : ' hidden' ); ?>><?php echo esc_html( $this->get_message( 'main_missing' ) ); ?></p>
				</div>
			</div>
			<?php
		}

		/**
		 * Render the main shop's name field: the "Shop name" of the main shop, else the dropdown's default label
		 * (Pro, 2.6.1), so the merchant sees and can change it.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product  The product.
		 * @param string           $main_url The Product URL.
		 */
		public function render_main_shop_name( $product, $main_url ) {
			$stored = ( $product ? trim( (string) $product->get_meta( '_alg_wc_aep_main_shop_name' ) ) : '' );
			$shown  = ( $product ? alg_wc_aep_get_main_shop_name( $product ) : '' );
			?>
			<p class="alg-wc-aep-field alg-wc-aep-field-main-shop-name">
				<span class="alg-wc-aep-label-line">
					<label for="alg_wc_aep_main_shop_name"><?php esc_html_e( 'Shop name', 'external-products-currency-for-woocommerce' ); ?> <span class="alg-wc-aep-optional"><?php esc_html_e( 'optional', 'external-products-currency-for-woocommerce' ); ?></span></label>
					<?php echo wc_help_tip( $this->get_shop_name_help( 'main' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</span>
				<input type="text" id="alg_wc_aep_main_shop_name" name="alg_wc_aep_main_shop_name" value="<?php echo esc_attr( $shown ); ?>" placeholder="<?php echo esc_attr( alg_wc_aep_get_shop_domain( $main_url ) ); ?>" data-main-shop-name autocomplete="off" />
				<input type="hidden" name="alg_wc_aep_main_shop_name_was" value="<?php echo esc_attr( $stored ); ?>" />
			</p>
			<?php
		}

		/**
		 * Get the help of the "Shop name" fields.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $context "main" (the main shop) or "row" (the other shops).
		 *
		 * @return string
		 */
		public function get_shop_name_help( $context = 'row' ) {
			$help = (
				'main' === $context ?
				__( 'Shoppers see this name next to the main shop in the List with prices layout. When it is empty, they see the shop\'s web address.', 'external-products-currency-for-woocommerce' ) :
				__( 'Shoppers see this name in the List with prices layout. A button without its own text says "Buy at" and this name.', 'external-products-currency-for-woocommerce' )
			);

			/**
			 * Filters the help of the "Shop name" fields in the Where to buy editor.
			 *
			 * @since 2.7.0
			 *
			 * @param string $help    Help text.
			 * @param string $context "main" or "row".
			 */
			return (string) apply_filters( 'alg_wc_aep_where_to_buy_editor_shop_name_help', $help, $context );
		}

		/**
		 * Render one shop row.
		 *
		 * Field names: `alg_wc_aep_shops[{index}][{key}]`, IDs: `alg_wc_aep_shops_{index}_{key}`. Fields added through
		 * `alg_wc_aep_where_to_buy_editor_row_fields` follow the same pattern, so the browser renumbers them too.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array            $row     The row.
		 * @param int|string       $index   Row index (0 based), or the template index.
		 * @param WC_Product|false $product The product.
		 * @param array            $context `main_url` and `seen` (links of the rows above), for the duplicate check.
		 */
		public function render_row( $row, $index, $product, &$context = array() ) {
			$row      = Alg_WC_AEP_Shops::get_row( $row );
			$id       = 'alg_wc_aep_shops_' . $index;
			$name     = 'alg_wc_aep_shops[' . $index . ']';
			$number   = ( is_int( $index ) ? $index + $this->first_number : $this->first_number );
			$domain   = alg_wc_aep_get_shop_domain( $row['url'] );
			$shown    = ( '' !== $row['shop'] ? $row['shop'] : $row['label'] );
			$title    = ( '' !== $shown ? $shown : ( '' !== $domain ? $domain : __( 'New shop', 'external-products-currency-for-woocommerce' ) ) );
			$messages = ( is_int( $index ) ? $this->get_row_messages( $row, $context, $index ) : array() );
			$problem  = Alg_WC_AEP_Shops::get_link_problem( $row['url'] );
			$invalid  = ( in_array( $problem, array( 'scheme', 'link' ), true ) );
			$currency = Alg_WC_AEP_Shops::get_product_currency( $product ? $product : null );
			/* translators: %d: Shop number in the list, e.g. 2. */
			$move_up = sprintf( __( 'Move shop %d up', 'external-products-currency-for-woocommerce' ), $number );
			/* translators: %d: Shop number in the list, e.g. 2. */
			$move_down = sprintf( __( 'Move shop %d down', 'external-products-currency-for-woocommerce' ), $number );
			/* translators: %d: Shop number in the list, e.g. 2. */
			$remove = sprintf( __( 'Remove shop %d', 'external-products-currency-for-woocommerce' ), $number );
			/* translators: %s: Currency code, e.g. USD. */
			$product_currency = sprintf( __( 'Product currency (%s)', 'external-products-currency-for-woocommerce' ), $currency );
			$currencies       = array();
			foreach ( get_woocommerce_currencies() as $code => $currency_name ) {
				/* translators: 1: Currency name, e.g. Pound sterling. 2: Currency code, e.g. GBP. */
				$currencies[ $code ] = sprintf( __( '%1$s (%2$s)', 'external-products-currency-for-woocommerce' ), $currency_name, $code );
			}
			?>
			<li class="alg-wc-aep-shop-row" data-row>
				<div class="alg-wc-aep-shop-row-head">
					<span class="alg-wc-aep-shop-row-number" data-number aria-hidden="true"><?php echo esc_html( $number ); ?></span>
					<span class="alg-wc-aep-shop-row-title" data-title><?php echo esc_html( $title ); ?></span>
					<span class="alg-wc-aep-shop-row-tools" data-js-only hidden>
						<button type="button" class="btn btn-secondary btn-sm" data-move="up" aria-label="<?php echo esc_attr( $move_up ); ?>"><?php esc_html_e( 'Up', 'external-products-currency-for-woocommerce' ); ?></button>
						<button type="button" class="btn btn-secondary btn-sm" data-move="down" aria-label="<?php echo esc_attr( $move_down ); ?>"><?php esc_html_e( 'Down', 'external-products-currency-for-woocommerce' ); ?></button>
						<button type="button" class="btn btn-danger btn-sm alg-wc-aep-remove" data-remove aria-label="<?php echo esc_attr( $remove ); ?>"><?php esc_html_e( 'Remove', 'external-products-currency-for-woocommerce' ); ?></button>
					</span>
				</div>
				<div class="alg-wc-aep-shop-row-grid">
					<p class="alg-wc-aep-field alg-wc-aep-field-shop">
						<span class="alg-wc-aep-label-line">
							<label for="<?php echo esc_attr( $id ); ?>_shop"><?php esc_html_e( 'Shop name', 'external-products-currency-for-woocommerce' ); ?></label>
							<?php echo wc_help_tip( $this->get_shop_name_help( 'row' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</span>
						<input type="text" id="<?php echo esc_attr( $id ); ?>_shop" name="<?php echo esc_attr( $name ); ?>[shop]" value="<?php echo esc_attr( $shown ); ?>" data-field="shop" autocomplete="off" />
						<input type="hidden" id="<?php echo esc_attr( $id ); ?>_shop_was" name="<?php echo esc_attr( $name ); ?>[shop_was]" value="<?php echo esc_attr( $row['shop'] ); ?>" data-field="shop_was" />
					</p>
					<p class="alg-wc-aep-field alg-wc-aep-field-url">
						<label for="<?php echo esc_attr( $id ); ?>_url"><?php esc_html_e( 'Link to this product at the shop', 'external-products-currency-for-woocommerce' ); ?></label>
						<input type="text" inputmode="url" id="<?php echo esc_attr( $id ); ?>_url" name="<?php echo esc_attr( $name ); ?>[url]" value="<?php echo esc_attr( $row['url'] ); ?>" data-field="url" placeholder="https://" autocomplete="off" spellcheck="false" aria-describedby="<?php echo esc_attr( $id ); ?>_messages"<?php echo ( $invalid ? ' aria-invalid="true"' : '' ); ?> />
					</p>
					<p class="alg-wc-aep-field alg-wc-aep-field-button-text">
						<label for="<?php echo esc_attr( $id ); ?>_button_text"><?php esc_html_e( 'Button text', 'external-products-currency-for-woocommerce' ); ?> <span class="alg-wc-aep-optional"><?php esc_html_e( 'optional', 'external-products-currency-for-woocommerce' ); ?></span></label>
						<input type="text" id="<?php echo esc_attr( $id ); ?>_button_text" name="<?php echo esc_attr( $name ); ?>[button_text]" value="<?php echo esc_attr( $row['button_text'] ); ?>" data-field="button_text" placeholder="<?php echo esc_attr( $this->get_button_placeholder( $row ) ); ?>" autocomplete="off" />
					</p>
					<p class="alg-wc-aep-field alg-wc-aep-field-price">
						<label for="<?php echo esc_attr( $id ); ?>_price"><?php esc_html_e( 'Price at this shop', 'external-products-currency-for-woocommerce' ); ?> <span class="alg-wc-aep-optional"><?php esc_html_e( 'optional', 'external-products-currency-for-woocommerce' ); ?></span></label>
						<input type="text" inputmode="decimal" id="<?php echo esc_attr( $id ); ?>_price" name="<?php echo esc_attr( $name ); ?>[price]" value="<?php echo esc_attr( '' !== $row['price'] ? wc_format_localized_price( $row['price'] ) : '' ); ?>" data-field="price" autocomplete="off" />
					</p>
					<p class="alg-wc-aep-field alg-wc-aep-field-currency">
						<span class="alg-wc-aep-label-line">
							<label for="<?php echo esc_attr( $id ); ?>_currency"><?php esc_html_e( 'Currency', 'external-products-currency-for-woocommerce' ); ?> <span class="alg-wc-aep-optional"><?php esc_html_e( 'optional', 'external-products-currency-for-woocommerce' ); ?></span></label>
							<?php echo wc_help_tip( __( 'The currency of the price at this shop, as the shop shows it. It is a label only: the price is not converted.', 'external-products-currency-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</span>
						<select id="<?php echo esc_attr( $id ); ?>_currency" name="<?php echo esc_attr( $name ); ?>[currency]" data-field="currency">
							<option value=""><?php echo esc_html( $product_currency ); ?></option>
							<?php foreach ( $currencies as $code => $currency_label ) : ?>
								<option value="<?php echo esc_attr( $code ); ?>"<?php selected( $row['currency'], $code ); ?>><?php echo esc_html( $currency_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p class="alg-wc-aep-field alg-wc-aep-field-checked">
						<label for="<?php echo esc_attr( $id ); ?>_checked"><?php esc_html_e( 'Prices checked on', 'external-products-currency-for-woocommerce' ); ?> <span class="alg-wc-aep-optional"><?php esc_html_e( 'optional', 'external-products-currency-for-woocommerce' ); ?></span></label>
						<input type="date" id="<?php echo esc_attr( $id ); ?>_checked" name="<?php echo esc_attr( $name ); ?>[checked]" value="<?php echo esc_attr( $row['checked'] ); ?>" data-field="checked" />
					</p>
					<input type="hidden" id="<?php echo esc_attr( $id ); ?>_label" name="<?php echo esc_attr( $name ); ?>[label]" value="<?php echo esc_attr( $row['label'] ); ?>" data-field="label" />
					<?php
					/**
					 * Fires inside a shop row of the Where to buy editor, after its fields.
					 *
					 * Name fields `alg_wc_aep_shops[{index}][your_key]` with IDs `alg_wc_aep_shops_{index}_your_key`
					 * and keep the value through `alg_wc_aep_sanitize_shop_row`.
					 *
					 * @since 2.7.0
					 *
					 * @param array            $row     The row.
					 * @param int|string       $index   Row index, or "x" in the row template.
					 * @param WC_Product|false $product The product.
					 */
					do_action( 'alg_wc_aep_where_to_buy_editor_row_fields', $row, $index, $product );
					?>
				</div>
				<div class="alg-wc-aep-shop-row-messages" id="<?php echo esc_attr( $id ); ?>_messages" data-messages>
					<?php foreach ( $messages as $message ) : ?>
						<p class="alg-wc-aep-msg is-<?php echo esc_attr( $message['type'] ); ?>"><?php echo esc_html( $message['text'] ); ?></p>
					<?php endforeach; ?>
				</div>
			</li>
			<?php
		}

		/**
		 * Get button placeholder: the text shoppers see when the button text is left empty.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $row The row.
		 *
		 * @return string
		 */
		public function get_button_placeholder( $row ) {
			if ( '' === $row['shop'] && '' === alg_wc_aep_get_shop_domain( $row['url'] ) ) {
				/* translators: %s: Shop name or domain, e.g. Summit Outfitters. */
				return sprintf( __( 'Buy at %s', 'external-products-currency-for-woocommerce' ), '{shop}' );
			}
			$row['button_text'] = '';
			return Alg_WC_AEP_Shops::get_base_button_text( $row );
		}

		/**
		 * Get row messages: link checks, duplicates and the Amazon price note (the browser runs the same checks live).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $row     The row.
		 * @param array $context `main_url` and `seen` (links of the rows above, by key), updated here.
		 * @param int   $index   Row index (shop number minus 2: the main shop is number 1).
		 *
		 * @return array Messages: `type` ("bad" or "warn") and `text`.
		 */
		public function get_row_messages( $row, &$context, $index = 0 ) {
			$messages = array();
			$problem  = Alg_WC_AEP_Shops::get_link_problem( $row['url'] );
			if ( 'scheme' === $problem || 'link' === $problem ) {
				$messages[] = array(
					'type' => 'bad',
					'text' => $this->get_message( $problem ),
				);
				return $messages;
			}
			if ( '' !== $problem ) {
				return $messages;
			}

			$key  = $this->get_link_key( $row['url'] );
			$main = ( isset( $context['main_url'] ) ? $this->get_link_key( $context['main_url'] ) : '' );
			if ( '' !== $main && $main === $key ) {
				$messages[] = array(
					'type' => 'warn',
					'text' => $this->get_message( 'duplicate_main' ),
				);
			} elseif ( isset( $context['seen'][ $key ] ) ) {
				$messages[] = array(
					'type' => 'warn',
					/* translators: %d: Shop number in the list, e.g. 2. */
					'text' => sprintf( __( 'Shop %d has the same link.', 'external-products-currency-for-woocommerce' ), $context['seen'][ $key ] ),
				);
			} else {
				$context['seen'][ $key ] = absint( $index ) + $this->first_number;
			}

			if ( Alg_WC_AEP_Shops::needs_amazon_note( $row ) ) {
				$messages[] = array(
					'type' => 'warn',
					'text' => $this->get_message( 'amazon' ),
				);
			}

			return $messages;
		}

		/**
		 * Get link key for the duplicate check: no trailing slash, lower case.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url Link.
		 *
		 * @return string
		 */
		public function get_link_key( $url ) {
			return strtolower( rtrim( trim( (string) $url ), '/' ) );
		}

		/**
		 * Save the editor's rows with the product (WooCommerce saves the product right after).
		 *
		 * Needs the editor's nonce and `edit_product` for this product; only for External/Affiliate products and the
		 * types added through `alg_wc_aep_where_to_buy_editor_product_types` (rows of a product switched to another type
		 * are kept as they are). Rows that did not change are not written again.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product being saved.
		 */
		public function save( $product ) {
			if ( ! isset( $_POST['alg_wc_aep_shops_editor'], $_POST['_alg_wc_aep_shops_nonce'] ) ) {
				return;
			}
			if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_alg_wc_aep_shops_nonce'] ) ), self::NONCE ) ) {
				return;
			}
			if (
				! is_a( $product, 'WC_Product' ) ||
				! $product->get_id() ||
				! current_user_can( 'edit_product', $product->get_id() ) ||
				! in_array( $product->get_type(), $this->get_product_types(), true )
			) {
				return;
			}

			if ( $product->is_type( 'external' ) ) {
				$this->save_main_shop_name( $product );
			}

			$raw = ( isset( $_POST['alg_wc_aep_shops'] ) && is_array( $_POST['alg_wc_aep_shops'] ) ? wp_unslash( $_POST['alg_wc_aep_shops'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized field by field in sanitize_rows().

			$skipped = array();
			$rows    = Alg_WC_AEP_Shops::sanitize_rows( $raw, $skipped );
			if ( ! empty( $skipped ) ) {
				set_transient( $this->get_skipped_key( $product->get_id() ), $skipped, 10 * MINUTE_IN_SECONDS );
			}

			if ( Alg_WC_AEP_Shops::get_rows( $product, 'edit' ) === $rows ) {
				return;
			}

			Alg_WC_AEP_Shops::set_rows( $product, $rows );
		}

		/**
		 * Save the main shop's name (called from `save()`, after its nonce and capability checks).
		 *
		 * A name left as shown changes nothing. A changed name is stored in `_alg_wc_aep_main_shop_name`; the dropdown's
		 * default label (Pro, 2.6.1), when the product has one, follows it, so the dropdown and a downgrade show the new
		 * name. An emptied name removes both.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product being saved.
		 */
		public function save_main_shop_name( $product ) {
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in save().
			if ( ! isset( $_POST['alg_wc_aep_main_shop_name'] ) ) {
				return;
			}
			$name = Alg_WC_AEP_Shops::clean_text( sanitize_text_field( wp_unslash( $_POST['alg_wc_aep_main_shop_name'] ) ) );
			$was  = (
				isset( $_POST['alg_wc_aep_main_shop_name_was'] ) ?
				Alg_WC_AEP_Shops::clean_text( sanitize_text_field( wp_unslash( $_POST['alg_wc_aep_main_shop_name_was'] ) ) ) :
				trim( (string) $product->get_meta( '_alg_wc_aep_main_shop_name' ) )
			);
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$label = trim( (string) $product->get_meta( '_alg_wc_aep_product_urls_default_label' ) );
			$shown = ( '' !== $was ? $was : $label );
			if ( $name === $shown ) {
				return;
			}

			if ( '' === $name ) {
				$product->delete_meta_data( '_alg_wc_aep_main_shop_name' );
			} else {
				$product->update_meta_data( '_alg_wc_aep_main_shop_name', $name );
			}
			if ( '' !== $label ) {
				if ( '' === $name ) {
					$product->delete_meta_data( '_alg_wc_aep_product_urls_default_label' );
				} else {
					$product->update_meta_data( '_alg_wc_aep_product_urls_default_label', $name );
				}
			}
		}

		/**
		 * Get skipped rows transient key (per user and product).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param int $product_id Product ID.
		 *
		 * @return string
		 */
		public function get_skipped_key( $product_id ) {
			return 'alg_wc_aep_shops_skipped_' . get_current_user_id() . '_' . absint( $product_id );
		}

		/**
		 * Admin notices on the product screen: rows not saved, Where to buy turned on.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function admin_notices() {
			if ( ! $this->is_product_screen() ) {
				return;
			}

			if ( isset( $_GET['alg_wc_aep_where_to_buy_on'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				echo '<div class="notice notice-success is-dismissible alg-wc-aep-ui alg-wc-aep-notice"><p>' . esc_html__( 'Where to buy is on. Shoppers now see the shops on product pages.', 'external-products-currency-for-woocommerce' ) . '</p></div>';
			}

			$product = $this->get_screen_product();
			if ( ! $product ) {
				return;
			}
			$key     = $this->get_skipped_key( $product->get_id() );
			$skipped = get_transient( $key );
			if ( empty( $skipped ) || ! is_array( $skipped ) ) {
				return;
			}
			delete_transient( $key );

			echo '<div class="notice notice-warning alg-wc-aep-ui alg-wc-aep-notice alg-wc-aep-skipped-notice"><p><strong>' . esc_html(
				sprintf(
					/* translators: %d: Number of shops. */
					_n( 'Where to buy: %d shop was not saved.', 'Where to buy: %d shops were not saved.', count( $skipped ), 'external-products-currency-for-woocommerce' ),
					count( $skipped )
				)
			) . '</strong> ' . esc_html__( 'Open the Where to buy tab, add a working link and update the product.', 'external-products-currency-for-woocommerce' ) . '</p><ul>';
			foreach ( $skipped as $item ) {
				$shop   = ( isset( $item['shop'] ) && '' !== $item['shop'] ? $item['shop'] : __( 'A shop', 'external-products-currency-for-woocommerce' ) );
				$reason = (
					isset( $item['reason'] ) && 'no_link' === $item['reason'] ?
					__( 'no link', 'external-products-currency-for-woocommerce' ) :
					sprintf(
						/* translators: %s: The link as typed. */
						__( '"%s" is not a working link (it must start with https:// or http://)', 'external-products-currency-for-woocommerce' ),
						isset( $item['link'] ) ? $item['link'] : ''
					)
				);
				/* translators: 1: Shop name. 2: Reason, e.g. "no link". */
				echo '<li>' . esc_html( sprintf( __( '%1$s: %2$s', 'external-products-currency-for-woocommerce' ), $shop, $reason ) ) . '</li>';
			}
			echo '</ul></div>';
		}

		/**
		 * Turn on Where to buy on product pages (one click from the hint). Nonce and `manage_woocommerce` needed.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function turn_on() {
			$ajax  = wp_doing_ajax();
			$nonce = ( isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '' );
			if ( ! wp_verify_nonce( $nonce, self::TURN_ON ) || ! current_user_can( 'manage_woocommerce' ) ) {
				$message = __( 'Sorry, you are not allowed to change this setting.', 'external-products-currency-for-woocommerce' );
				if ( $ajax ) {
					wp_send_json_error( array( 'message' => $message ), 403 );
				}
				wp_die( esc_html( $message ), '', array( 'response' => 403, 'back_link' => true ) );
			}

			update_option( 'alg_wc_external_products_multiple_urls_single_enabled', 'yes' );

			if ( $ajax ) {
				wp_send_json_success( array( 'message' => __( 'Where to buy is on. Shoppers now see these shops on product pages.', 'external-products-currency-for-woocommerce' ) ) );
			}

			$product_id = ( isset( $_REQUEST['product_id'] ) ? absint( $_REQUEST['product_id'] ) : 0 );
			$url        = (
				$product_id && current_user_can( 'edit_product', $product_id ) ?
				get_edit_post_link( $product_id, 'raw' ) :
				$this->get_settings_url()
			);
			wp_safe_redirect( add_query_arg( 'alg_wc_aep_where_to_buy_on', '1', $url ) );
			exit;
		}
	}

endif;

return new Alg_WC_AEP_Shops_Editor();

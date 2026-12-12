<?php
/**
 * Advanced External Products for WooCommerce - AI Admin Class
 *
 * Where AI shows in wp-admin: "Find shops with AI" and "Name with AI" in the product's Where to buy tab (A1, A3), the
 * "Write with AI" panel on the product screen (A2), "Write with AI" next to the paid link note setting (A4) and the
 * credits link on the plugin's screens. Answers are suggestions: rows and texts land in the form, and the merchant
 * saves them with Update (or Save changes), as with anything typed.
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_AI_Admin' ) ) :

	/**
	 * Alg_WC_AEP_AI_Admin class.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_AI_Admin {

		/**
		 * Nonce action of the Write with AI panel (saved with the product).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const NONCE = 'alg_wc_aep_ai_text';

		/**
		 * The AI.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var Alg_WC_AEP_AI
		 */
		public $ai;

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param Alg_WC_AEP_AI $ai The AI.
		 */
		public function __construct( $ai ) {
			$this->ai = $ai;
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
			add_action( 'alg_wc_aep_where_to_buy_editor_before_rows', array( $this, 'render_editor_tools' ), 5 );
			add_action( 'alg_wc_aep_where_to_buy_editor_after_rows', array( $this, 'render_editor_suggestions' ), 5 );
			add_action( 'add_meta_boxes_product', array( $this, 'add_meta_box' ) );
			add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ), 20 );
			add_filter( 'alg_wc_aep_paid_note_choices_html', array( $this, 'paid_note_button' ) );
			add_action( 'alg_wc_aep_admin_header_actions', array( $this, 'header_pill' ) );
		}

		/**
		 * Get the screen the AI script serves: product, settings, run or saved-shops ('' for none).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function get_screen() {
			$screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
			if ( ! $screen ) {
				return '';
			}
			if ( 'product' === $screen->id ) {
				return 'product';
			}
			$page = Alg_WC_AEP_Admin_UI::current_page();
			if ( Alg_WC_AEP_Settings::PAGE === $page ) {
				return 'settings';
			}
			if ( Alg_WC_AEP_AI_Bulk::PAGE === $page ) {
				return 'run';
			}
			return '';
		}

		/**
		 * Enqueue the AI script on the screens that have AI buttons (its look is in the plugin's admin stylesheet).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function enqueue() {
			$screen = $this->get_screen();
			if ( '' === $screen || ! $this->ai->is_available() ) {
				return;
			}
			if ( 'product' === $screen && ! current_user_can( 'edit_products' ) ) {
				return;
			}
			if ( 'product' !== $screen && ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			list( $url, $ver ) = Alg_WC_AEP_Admin_UI::asset( '/assets/js/alg-wc-aep-ai.js' );
			wp_enqueue_script( 'alg-wc-aep-ai', $url, ( 'product' === $screen && wp_script_is( 'alg-wc-aep-shops-editor', 'registered' ) ? array( 'alg-wc-aep-shops-editor' ) : array() ), $ver, true );
			wp_localize_script( 'alg-wc-aep-ai', 'algWcAepAI', $this->get_config( $screen ) );
		}

		/**
		 * Get the script's settings.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $screen Screen.
		 *
		 * @return array
		 */
		public function get_config( $screen ) {
			$off  = $this->ai->not_connected();
			$data = (array) $off->get_error_data();
			$cfg  = array(
				'screen'      => $screen,
				'rest'        => esc_url_raw( rest_url( Alg_WC_AEP_AI::NS . '/ai/' ) ),
				'nonce'       => wp_create_nonce( 'wp_rest' ),
				'ready'       => $this->ai->ready(),
				'usesCredits' => $this->ai->uses_credits(),
				'notReady'    => array(
					'message' => $off->get_error_message(),
					'link'    => ( ! empty( $data['link'] ) ? esc_url_raw( $data['link'] ) : '' ),
					'label'   => (string) $data['label'],
				),
				'cost'        => array(
					'findShops'   => $this->ai->cost_text( 'find-shops' ),
					'productText' => $this->ai->cost_text( 'product-text' ),
					'nameShops'   => $this->ai->cost_text( 'name-shops' ),
					'linkNote'    => $this->ai->cost_text( 'link-note' ),
				),
				'i18n'        => $this->get_i18n(),
			);
			if ( 'product' === $screen ) {
				global $post;
				$cfg['productId'] = ( $post && isset( $post->ID ) ? (int) $post->ID : 0 );
				$cfg['run']       = $this->get_run_suggestions( $cfg['productId'] );
			}
			return $cfg;
		}

		/**
		 * Get the texts of the script.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array
		 */
		public function get_i18n() {
			return array(
				'asking'        => __( 'Asking the AI...', 'external-products-currency-for-woocommerce' ),
				'searching'     => __( 'Searching the web for shops. This can take a minute...', 'external-products-currency-for-woocommerce' ),
				'error'         => __( 'Something went wrong. Please try again.', 'external-products-currency-for-woocommerce' ),
				'retry'         => __( 'Retry', 'external-products-currency-for-woocommerce' ),
				'suggested'     => __( 'Suggested by AI', 'external-products-currency-for-woocommerce' ),
				'add'           => __( 'Add', 'external-products-currency-for-woocommerce' ),
				'addAll'        => __( 'Add all', 'external-products-currency-for-woocommerce' ),
				'dismiss'       => __( 'Dismiss', 'external-products-currency-for-woocommerce' ),
				'dismissAll'    => __( 'Dismiss all', 'external-products-currency-for-woocommerce' ),
				/* translators: %s: Shop name. */
				'addNamed'      => __( 'Add %s', 'external-products-currency-for-woocommerce' ),
				/* translators: %s: Shop name. */
				'dismissNamed'  => __( 'Dismiss %s', 'external-products-currency-for-woocommerce' ),
				'added'         => __( 'Shop added from the AI suggestions. Update the product to save it.', 'external-products-currency-for-woocommerce' ),
				'notSaved'      => __( 'Not saved until you add them and update the product.', 'external-products-currency-for-woocommerce' ),
				/* translators: 1: Price, e.g. "379,00 EUR". 2: Date, e.g. 5 Dec 2026. */
				'priceSeen'     => __( 'Price seen: %1$s on %2$s. Check it before you save.', 'external-products-currency-for-woocommerce' ),
				'noPrice'       => __( 'No price seen.', 'external-products-currency-for-woocommerce' ),
				'amazon'        => __( 'Amazon link: no price, Amazon allows prices only from its own feed.', 'external-products-currency-for-woocommerce' ),
				/* translators: %s: Saved shop name. */
				'savedShop'     => __( 'Saved shop %s: your tracking tag is added when you add it.', 'external-products-currency-for-woocommerce' ),
				'ownTag'        => __( 'Add your own tracking tag to this link before you save.', 'external-products-currency-for-woocommerce' ),
				/* translators: %s: Why the AI thinks it is the same product. */
				'why'           => __( 'Why: %s', 'external-products-currency-for-woocommerce' ),
				/* translators: %s: Date, e.g. 5 Dec 2026. */
				'fromRun'       => __( 'Found by Find shops with AI on %s.', 'external-products-currency-for-woocommerce' ),
				'openLink'      => __( 'Open the shop page in a new tab', 'external-products-currency-for-woocommerce' ),
				'named'         => __( 'Filled by AI. Check it, then update the product.', 'external-products-currency-for-woocommerce' ),
				'useShort'      => __( 'Short description replaced. Update the product to save it.', 'external-products-currency-for-woocommerce' ),
				'useList'       => __( 'Pros and cons added to the short description. Update the product to save it.', 'external-products-currency-for-woocommerce' ),
				'undone'        => __( 'The short description from before is back. Update the product to save it.', 'external-products-currency-for-woocommerce' ),
				'noExcerpt'     => __( 'The short description box is not on this screen. Copy the text from the draft.', 'external-products-currency-for-woocommerce' ),
				'choices'       => __( 'AI suggestions: click one to put it in the field, then save. You choose the wording for your country.', 'external-products-currency-for-woocommerce' ),
			);
		}

		/**
		 * Get the shops a Find shops run found for a product, when the merchant came from the run's "Review and add".
		 * Shops of websites the product lists by now are left out.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param int $product_id Product ID.
		 *
		 * @return array|null `shops`, `date`.
		 */
		public function get_run_suggestions( $product_id ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only: which run's suggestions to show.
			$id  = ( isset( $_GET['alg_wc_aep_ai_run'] ) ? sanitize_key( wp_unslash( $_GET['alg_wc_aep_ai_run'] ) ) : '' );
			$run = ( '' !== $id && $product_id ? $this->ai->bulk->get_run( $id ) : null );
			if ( ! $run || ! isset( $run['items'][ $product_id ] ) || 'found' !== $run['items'][ $product_id ]['state'] ) {
				return null;
			}
			$product = wc_get_product( $product_id );
			$listed  = array();
			foreach ( $this->ai->listed_links( $product ) as $url ) {
				$listed[ alg_wc_aep_get_shop_domain( $url ) ] = true;
			}
			$shops = array();
			foreach ( $run['items'][ $product_id ]['shops'] as $shop ) {
				if ( ! isset( $listed[ alg_wc_aep_get_shop_domain( $shop['url'] ) ] ) ) {
					$shops[] = $shop;
				}
			}
			return array(
				'shops' => $shops,
				'date'  => wp_date( get_option( 'date_format' ), (int) $run['items'][ $product_id ]['done'] ),
			);
		}

		/**
		 * Get the "Turn on AI" link, or a note for people who may not connect.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string HTML.
		 */
		public function turn_on_html() {
			if ( $this->ai->can_connect() ) {
				return '<a class="btn btn-secondary btn-sm alg-wc-aep-ai-btn" href="' . esc_url( $this->ai->screen_url() ) . '">' . esc_html__( 'Turn on AI', 'external-products-currency-for-woocommerce' ) . '</a>';
			}
			return '<span class="muted">' . esc_html__( 'Ask a site administrator to turn on AI.', 'external-products-currency-for-woocommerce' ) . '</span>';
		}

		/**
		 * Get the credits link (pill) for people who may open the AI Credits screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string HTML.
		 */
		public function pill_html() {
			if ( ! $this->ai->library() || ! $this->ai->uses_credits() || ! $this->ai->can_connect() ) {
				return '';
			}
			return '<span class="alg-wc-aep-ai-pill">' . wp_kses(
				$this->ai->library()->pill( Alg_WC_AEP_AI::PRODUCT ),
				array(
					'a' => array(
						'class' => true,
						'href'  => true,
					),
				)
			) . '</span>';
		}

		/**
		 * Credits link in the header of the plugin's own screens.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function header_pill() {
			echo $this->pill_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill_html().
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Where to buy tab: Find shops (A1) and Name shops (A3).
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Render the AI buttons at the top of the Where to buy tab.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 */
		public function render_editor_tools( $product ) {
			if ( ! $this->ai->is_available() || ! current_user_can( 'edit_products' ) ) {
				return;
			}
			echo '<div class="alg-wc-aep-ai-ask" data-alg-wc-aep-ai-ask>';
			if ( $this->ai->ready() ) {
				echo '<p class="alg-wc-aep-ai-buttons">';
				echo '<button type="button" class="btn btn-secondary btn-sm alg-wc-aep-ai-btn" data-alg-wc-aep-ai="find-shops" data-js-only hidden>' . esc_html__( 'Find shops with AI', 'external-products-currency-for-woocommerce' ) . $this->cost_html( 'find-shops' ) . '</button> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in cost_html().
				echo '<button type="button" class="btn btn-secondary btn-sm alg-wc-aep-ai-btn" data-alg-wc-aep-ai="name-shops" hidden>' . esc_html__( 'Name with AI', 'external-products-currency-for-woocommerce' ) . $this->cost_html( 'name-shops' ) . '</button> '; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in cost_html().
				echo $this->pill_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in pill_html().
				echo '</p>';
				$hint = trim( __( 'Searches the web for shops that sell this exact product.', 'external-products-currency-for-woocommerce' ) . ' ' . $this->ai->balance_hint() );
				echo '<p class="muted" data-js-only hidden>' . esc_html( $hint ) . '</p>';
				echo '<noscript><p class="muted">' . esc_html__( 'Find shops with AI needs JavaScript.', 'external-products-currency-for-woocommerce' ) . '</p></noscript>';
			} else {
				echo '<p class="alg-wc-aep-ai-buttons">' . $this->turn_on_html() . ' <span class="muted">' . esc_html( trim( __( 'Find more shops that sell this product with AI.', 'external-products-currency-for-woocommerce' ) . ' ' . $this->ai->balance_hint() ) ) . '</span></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in turn_on_html().
			}
			echo '<div class="alg-wc-aep-ai-status" data-alg-wc-aep-ai-status role="status" aria-live="polite"></div>';
			echo '</div>';
		}

		/**
		 * Get the cost part of a button: " about 30 credits".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $job Job.
		 *
		 * @return string HTML.
		 */
		public function cost_html( $job ) {
			$cost = $this->ai->cost_text( $job );
			return ( '' !== $cost ? ' <span class="alg-wc-aep-ai-cost">' . esc_html( $cost ) . '</span>' : '' );
		}

		/**
		 * Render the box the AI suggestions go in, after the shop rows.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_editor_suggestions() {
			if ( $this->ai->is_available() && current_user_can( 'edit_products' ) ) {
				echo '<div class="alg-wc-aep-ai-suggestions" data-alg-wc-aep-ai-suggestions hidden></div>';
			}
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Write with AI panel (A2).
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Add the Write with AI panel to the product screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function add_meta_box() {
			if ( ! $this->ai->is_available() || ! current_user_can( 'edit_products' ) ) {
				return;
			}
			add_meta_box( 'alg-wc-aep-ai-text', __( 'Write with AI', 'external-products-currency-for-woocommerce' ), array( $this, 'render_meta_box' ), 'product', 'side', 'low' );
		}

		/**
		 * Render the Write with AI panel.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_Post $post The product post.
		 */
		public function render_meta_box( $post ) {
			$saved = metadata_exists( 'post', $post->ID, Alg_WC_AEP_AI::META_PREV_EXCERPT );
			$prev  = ( $saved ? (string) get_post_meta( $post->ID, Alg_WC_AEP_AI::META_PREV_EXCERPT, true ) : '' );
			echo '<div class="alg-wc-aep-ui alg-wc-aep-ai-text" data-alg-wc-aep-ai-text' . ( $saved ? ' data-prev="' . esc_attr( $prev ) . '"' : '' ) . '>';
			if ( ! $this->ai->ready() ) {
				echo '<p>' . esc_html( $this->ai->not_connected()->get_error_message() ) . '</p><p>' . $this->turn_on_html() . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in turn_on_html().
			}
			echo '<p><label for="alg_wc_aep_ai_notes"><strong>' . esc_html__( 'Your notes', 'external-products-currency-for-woocommerce' ) . '</strong></label>';
			echo '<textarea id="alg_wc_aep_ai_notes" class="input" rows="4" placeholder="' . esc_attr__( 'What you found when you tried it: weight, fit, what you liked, what was not great.', 'external-products-currency-for-woocommerce' ) . '"></textarea></p>';
			echo '<p data-alg-wc-aep-ai-read-row><label><input type="checkbox" id="alg_wc_aep_ai_read" checked /> ' . esc_html__( 'Also read the main shop\'s product page', 'external-products-currency-for-woocommerce' ) . '</label></p>';
			if ( $this->ai->ready() ) {
				echo '<p><button type="button" class="btn btn-primary btn-sm alg-wc-aep-ai-btn" data-alg-wc-aep-ai="product-text">' . esc_html__( 'Write with AI', 'external-products-currency-for-woocommerce' ) . $this->cost_html( 'product-text' ) . '</button></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in cost_html().
			}
			echo '<div class="alg-wc-aep-ai-draft" data-alg-wc-aep-ai-draft hidden>';
			echo '<p><span class="chip chip-info alg-wc-aep-ai-chip">' . esc_html__( 'Suggested by AI', 'external-products-currency-for-woocommerce' ) . '</span></p>';
			echo '<p><label for="alg_wc_aep_ai_draft_short"><strong>' . esc_html__( 'Short description', 'external-products-currency-for-woocommerce' ) . '</strong></label>';
			echo '<textarea id="alg_wc_aep_ai_draft_short" class="input" rows="6"></textarea></p>';
			echo '<p><label for="alg_wc_aep_ai_draft_list"><strong>' . esc_html__( 'Pros, cons and key specs', 'external-products-currency-for-woocommerce' ) . '</strong></label>';
			echo '<textarea id="alg_wc_aep_ai_draft_list" class="input" rows="7"></textarea></p>';
			echo '<p class="alg-wc-aep-ai-actions"><button type="button" class="btn btn-primary btn-sm" data-alg-wc-aep-ai-use="short">' . esc_html__( 'Use as short description', 'external-products-currency-for-woocommerce' ) . '</button> ';
			echo '<button type="button" class="btn btn-secondary btn-sm" data-alg-wc-aep-ai-use="list">' . esc_html__( 'Insert pros and cons', 'external-products-currency-for-woocommerce' ) . '</button></p>';
			echo '</div>';
			echo '<div class="alg-wc-aep-ai-undo" data-alg-wc-aep-ai-undo-row' . ( $saved ? '' : ' hidden' ) . '><p><span data-alg-wc-aep-ai-undo-text>' . esc_html__( 'The short description was written with AI.', 'external-products-currency-for-woocommerce' ) . '</span> <button type="button" class="btn btn-text btn-sm" data-alg-wc-aep-ai-undo>' . esc_html__( 'Undo', 'external-products-currency-for-woocommerce' ) . '</button></p></div>';
			echo '<div class="alg-wc-aep-ai-status" data-alg-wc-aep-ai-status role="status" aria-live="polite"></div>';
			echo '<p class="muted small">' . esc_html__( 'Uses only your notes and the shop\'s page, rewritten in your store language. Check the facts before you publish.', 'external-products-currency-for-woocommerce' ) . '</p>';
			echo '<noscript><p class="muted small">' . esc_html__( 'Write with AI needs JavaScript.', 'external-products-currency-for-woocommerce' ) . '</p></noscript>';
			echo '<input type="hidden" name="alg_wc_aep_ai_excerpt_action" value="" data-alg-wc-aep-ai-excerpt-action />';
			echo '<input type="hidden" name="alg_wc_aep_ai_prev_excerpt" value="" data-alg-wc-aep-ai-prev />';
			wp_nonce_field( self::NONCE, '_alg_wc_aep_ai_text_nonce', false );
			echo '</div>';
		}

		/**
		 * Save the Undo text with the product: "Use" keeps the short description from before, "Undo" forgets it.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 */
		public function save_product( $product ) {
			if (
				! isset( $_POST['_alg_wc_aep_ai_text_nonce'] ) ||
				! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['_alg_wc_aep_ai_text_nonce'] ) ), self::NONCE ) ||
				! current_user_can( 'edit_post', $product->get_id() )
			) {
				return;
			}
			$action = ( isset( $_POST['alg_wc_aep_ai_excerpt_action'] ) ? sanitize_key( wp_unslash( $_POST['alg_wc_aep_ai_excerpt_action'] ) ) : '' );
			if ( 'used' === $action ) {
				$product->update_meta_data( Alg_WC_AEP_AI::META_PREV_EXCERPT, wp_kses_post( wp_unslash( isset( $_POST['alg_wc_aep_ai_prev_excerpt'] ) ? $_POST['alg_wc_aep_ai_prev_excerpt'] : '' ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized with wp_kses_post().
			} elseif ( 'undone' === $action ) {
				$product->delete_meta_data( Alg_WC_AEP_AI::META_PREV_EXCERPT );
			}
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Paid link note (A4).
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Add "Write with AI" after the ready wordings of the paid link note.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $html Ready wordings (buttons).
		 *
		 * @return string
		 */
		public function paid_note_button( $html ) {
			if ( ! $this->ai->is_available() || ! current_user_can( 'manage_woocommerce' ) ) {
				return $html;
			}
			if ( ! $this->ai->ready() ) {
				return ( $this->ai->can_connect() ? $html . ' <a class="btn btn-secondary btn-sm alg-wc-aep-ai-btn" href="' . esc_url( $this->ai->screen_url() ) . '">' . esc_html__( 'Turn on AI to write it with AI', 'external-products-currency-for-woocommerce' ) . '</a>' : $html );
			}
			return $html . ' <button type="button" class="btn btn-secondary btn-sm alg-wc-aep-ai-btn" data-alg-wc-aep-ai="link-note">' . esc_html__( 'Write with AI', 'external-products-currency-for-woocommerce' ) . $this->cost_html( 'link-note' ) . '</button>' .
				'<span class="alg-wc-aep-ai-note-out" data-alg-wc-aep-ai-note-out role="status" aria-live="polite"></span>';
		}
	}

endif;

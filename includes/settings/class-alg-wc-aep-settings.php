<?php
/**
 * Affiliate & External Products for WooCommerce - Settings
 *
 * One settings screen under the WPFactory menu (Where to buy, Links, Currency), in place of the three WooCommerce
 * settings sections of 2.6.1. The fields come from the same section classes and filters
 * (`woocommerce_get_settings_alg_wc_advanced_external_products_{section}`, `alg_wc_aep_multiple_urls_settings`) and
 * are saved by WooCommerce's own `WC_Admin_Settings::save_fields()`: the same option keys, defaults and sanitizing.
 * The old WooCommerce tab address opens this screen.
 *
 * @version 2.7.0
 * @since   1.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products\Settings
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Settings' ) ) :

	/**
	 * Alg_WC_AEP_Settings class.
	 *
	 * @version 2.7.0
	 * @since   1.0.0
	 */
	class Alg_WC_AEP_Settings {

		/**
		 * Page slug.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const PAGE = 'alg-wc-aep-settings';

		/**
		 * The 2.6.1 WooCommerce settings tab (its address opens this screen).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const OLD_TAB = 'alg_wc_advanced_external_products';

		/**
		 * Capability.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const CAP = 'manage_woocommerce';

		/**
		 * Nonce actions: save, restore defaults, hide the checklist.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const NONCE   = 'alg_wc_aep_settings';
		const RESTORE = 'alg_wc_aep_restore_settings';
		const HIDE    = 'alg_wc_aep_hide_checklist';

		/**
		 * Option: the "Getting started" checklist was hidden.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const CHECKLIST_OPTION = 'alg_wc_external_products_checklist_hidden';

		/**
		 * ID (the settings hooks keep the 2.6.1 tab ID).
		 *
		 * @version 2.7.0
		 * @since   1.0.0
		 *
		 * @var string
		 */
		public $id = 'alg_wc_advanced_external_products';

		/**
		 * Page hook suffix.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var string
		 */
		public $hook = '';

		/**
		 * Cards of the screen: section ID => card ID, in screen order.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var array
		 */
		public $cards = array(
			'multiple-urls' => 'where-to-buy',
			'links'         => 'links',
			''              => 'currency',
		);

		/**
		 * Field types the screen shows (and saves).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var array
		 */
		public $types = array( 'checkbox', 'radio', 'select', 'text', 'textarea', 'number' );

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   1.0.0
		 */
		public function __construct() {
			add_filter( 'woocommerce_admin_settings_sanitize_option', array( $this, 'maybe_unsanitize_option' ), PHP_INT_MAX, 3 );
			add_action( 'init', array( $this, 'init_menu' ) );
			add_action( 'admin_menu', array( $this, 'add_page' ), 30 );
			add_action( 'admin_init', array( $this, 'maybe_redirect_old_screen' ), 1 );
		}

		/**
		 * Maybe unsanitize option.
		 *
		 * @version 2.1.0
		 * @since   2.1.0
		 *
		 * @param mixed $value     The sanitized value.
		 * @param array $option    The option array.
		 * @param mixed $raw_value The raw value.
		 *
		 * @return mixed The unsanitized value.
		 *
		 * @todo (dev) `wp_kses_post`?
		 */
		public function maybe_unsanitize_option( $value, $option, $raw_value ) {
			return (
				! empty( $option['alg_wc_aep_raw'] ) ?
				wp_kses_post( trim( $raw_value ) ) :
				$value
			);
		}

		/**
		 * Create the shared WPFactory menu (the library adds it on `admin_menu`, priority 9).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function init_menu() {
			if ( class_exists( '\WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu' ) ) {
				\WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu::get_instance();
			}
		}

		/**
		 * Add the screen to the WPFactory menu (WooCommerce's menu without the library).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function add_page() {
			$parent = 'woocommerce';
			if ( class_exists( '\WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu' ) ) {
				$parent = \WPFactory\WPFactory_Admin_Menu\WPFactory_Admin_Menu::get_instance()->get_menu_slug();
			}
			$name       = ( defined( 'ALG_WC_AEP_ADMIN_NAME' ) ? ALG_WC_AEP_ADMIN_NAME : 'Affiliate & External Products' );
			$this->hook = (string) add_submenu_page( $parent, $name, $name, self::CAP, self::PAGE, array( $this, 'render' ), 30 );
			if ( '' !== $this->hook ) {
				add_action( 'load-' . $this->hook, array( $this, 'load' ) );
			}
		}

		/**
		 * Get the screen URL.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $args Query arguments.
		 * @param string $part Part of the screen: where-to-buy, links or currency.
		 *
		 * @return string
		 */
		public static function url( $args = array(), $part = '' ) {
			return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) ) . ( '' !== $part ? '#' . $part : '' );
		}

		/**
		 * The 2.6.1 address of the settings (WooCommerce > Settings > the plugin's tab, any section) opens this screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function maybe_redirect_old_screen() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read only: a redirect, nothing is saved.
			if (
				wp_doing_ajax() ||
				! isset( $_GET['page'], $_GET['tab'] ) || ! is_scalar( $_GET['page'] ) || ! is_scalar( $_GET['tab'] ) ||
				'wc-settings' !== sanitize_key( wp_unslash( $_GET['page'] ) ) ||
				self::OLD_TAB !== sanitize_key( wp_unslash( $_GET['tab'] ) )
			) {
				return;
			}
			$section = ( isset( $_GET['section'] ) && is_scalar( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '' );
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			$parts = array(
				'links'         => 'links',
				'multiple-urls' => 'where-to-buy',
			);
			wp_safe_redirect( self::url( array(), ( isset( $parts[ $section ] ) ? $parts[ $section ] : '' ) ) );
			exit;
		}

		/**
		 * Load the section classes (they add the fields through the settings filters).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function load_sections() {
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-settings-section.php';
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-settings-currency.php';
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-settings-links.php';
			require_once plugin_dir_path( __FILE__ ) . 'class-alg-wc-aep-settings-multiple-urls.php';
		}

		/**
		 * Get the fields of a section, as the 2.6.1 WooCommerce section got them.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $section Section: "" (Currency), "links" or "multiple-urls".
		 *
		 * @return array
		 */
		public function get_fields( $section ) {
			$this->load_sections();
			return (array) apply_filters( 'woocommerce_get_settings_' . $this->id . '_' . $section, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		}

		/**
		 * Is a field an option (not a title or a section end).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $field Field.
		 *
		 * @return bool
		 */
		public function is_option( $field ) {
			return ( isset( $field['id'], $field['type'] ) && ! in_array( $field['type'], array( 'title', 'sectionend' ), true ) );
		}

		/**
		 * Is a field shown on the screen (and so saved). A switch that turns a whole part on shows only while that
		 * part is off.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $field Field.
		 *
		 * @return bool
		 */
		public function is_shown( $field ) {
			if ( ! $this->is_option( $field ) || ! in_array( $field['type'], $this->types, true ) ) {
				return false;
			}
			return ! ( ! empty( $field['alg_wc_aep_module'] ) && 'yes' === $this->get_value( $field ) );
		}

		/**
		 * Get the fields shown on the screen, all sections: the fields a save stores.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array
		 */
		public function get_shown_fields() {
			$res = array();
			foreach ( array_keys( $this->cards ) as $section ) {
				foreach ( $this->get_fields( $section ) as $field ) {
					if ( $this->is_shown( $field ) ) {
						$res[] = $field;
					}
				}
			}
			return $res;
		}

		/**
		 * Get a field's value as WooCommerce shows it (the field's own "value" first, e.g. per-product options kept
		 * unused after a move from Pro).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $field Field.
		 *
		 * @return mixed
		 */
		public function get_value( $field ) {
			if ( isset( $field['value'] ) ) {
				return $field['value'];
			}
			$value = get_option( $field['id'], null );
			return ( null === $value ? ( isset( $field['default'] ) ? $field['default'] : '' ) : $value );
		}

		/**
		 * Load the screen: handle the forms (save, restore defaults, hide the checklist), then the script.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function load() {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
			if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) ) {
				return;
			}
			if ( ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'external-products-currency-for-woocommerce' ), '', array( 'response' => 403 ) );
			}
			if ( isset( $_POST['alg_wc_aep_restore'] ) ) {
				check_admin_referer( self::RESTORE, '_alg_wc_aep_restore_nonce' );
				$this->restore();
				wp_safe_redirect( self::url( array( 'restored' => 1 ) ) );
				exit;
			}
			if ( isset( $_POST['alg_wc_aep_hide_checklist'] ) ) {
				check_admin_referer( self::HIDE, '_alg_wc_aep_hide_nonce' );
				update_option( self::CHECKLIST_OPTION, 'yes', false );
				wp_safe_redirect( self::url() );
				exit;
			}
			if ( isset( $_POST['save'] ) ) {
				check_admin_referer( self::NONCE, '_alg_wc_aep_settings_nonce' );
				$this->save();
				wp_safe_redirect( self::url( array( 'saved' => 1 ) ) );
				exit;
			}
		}

		/**
		 * Save: WooCommerce stores the fields shown on the screen, as the 2.6.1 sections did.
		 *
		 * @version 2.7.0
		 * @since   1.0.0
		 */
		public function save() {
			if ( ! class_exists( 'WC_Admin_Settings' ) ) {
				include_once WC()->plugin_path() . '/includes/admin/class-wc-admin-settings.php';
			}
			$fields = $this->get_shown_fields();
			WC_Admin_Settings::save_fields( $fields );
			// Per-product options kept unused after a move from Pro: a save uses them as shown on the screen.
			alg_wc_aep_wake_per_product( 'currency' );
			alg_wc_aep_wake_per_product( 'links' );
			/**
			 * Fires after the settings screen was saved.
			 *
			 * @since 2.7.0
			 *
			 * @param array $fields The fields saved.
			 */
			do_action( 'alg_wc_aep_settings_saved', $fields );
		}

		/**
		 * Restore defaults: the options of every field are deleted, so each takes its default again (as the 2.6.1
		 * "Reset section settings" did, for all sections). Shops on products are not touched.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function restore() {
			foreach ( array_keys( $this->cards ) as $section ) {
				foreach ( $this->get_fields( $section ) as $field ) {
					if ( $this->is_option( $field ) ) {
						$id = explode( '[', $field['id'] );
						delete_option( $id[0] );
					}
				}
			}
			alg_wc_aep_wake_per_product( 'currency' );
			alg_wc_aep_wake_per_product( 'links' );
			/**
			 * Fires after the settings were restored to their defaults.
			 *
			 * @since 2.7.0
			 */
			do_action( 'alg_wc_aep_settings_restored' );
		}

		/**
		 * Enqueue the screen's script.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function enqueue() {
			list( $url, $ver ) = Alg_WC_AEP_Admin_UI::asset( '/assets/js/alg-wc-aep-admin.js' );
			wp_enqueue_script( 'alg-wc-aep-admin', $url, array(), $ver, true );
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Screen.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Render the screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render() {
			if ( ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to change these settings.', 'external-products-currency-for-woocommerce' ), '', array( 'response' => 403 ) );
			}
			Alg_WC_AEP_Admin_UI::open(
				'settings',
				array(
					'eyebrow' => __( 'Settings', 'external-products-currency-for-woocommerce' ),
					'title'   => __( 'Where to buy, links and currency', 'external-products-currency-for-woocommerce' ),
					'lead'    => __( 'Show every shop that sells your affiliate products, with prices, and open partner shops in a new tab.', 'external-products-currency-for-woocommerce' ),
				)
			);
			$this->render_messages();
			echo '<div class="stack">';
			$this->render_start();
			echo '<div class="grid">';
			echo '<form id="mainform" class="stack alg-wc-aep-settings-form" method="post" action="' . esc_url( self::url() ) . '">';
			wp_nonce_field( self::NONCE, '_alg_wc_aep_settings_nonce' );
			foreach ( $this->cards as $section => $card ) {
				$this->render_card( $section, $card );
			}
			$this->render_savebar();
			echo '</form>';
			echo '<aside class="stack" aria-label="' . esc_attr__( 'More', 'external-products-currency-for-woocommerce' ) . '">';
			$this->render_saved_shops_card();
			$this->render_pro_card();
			echo '</aside>';
			echo '</div></div>';
			// "Restore defaults" posts this form (its button sits in the save bar).
			echo '<form id="alg-wc-aep-restore" method="post" action="' . esc_url( self::url() ) . '">';
			wp_nonce_field( self::RESTORE, '_alg_wc_aep_restore_nonce' );
			echo '</form>';
			Alg_WC_AEP_Admin_UI::close();
		}

		/**
		 * Render the message after a save or a restore.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_messages() {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read only: which message to show.
			if ( isset( $_GET['saved'] ) ) {
				echo '<div id="message" class="notice notice-success is-dismissible alg-wc-aep-ui alg-wc-aep-notice"><p>' . esc_html__( 'Your settings have been saved.', 'external-products-currency-for-woocommerce' ) . '</p></div>';
			} elseif ( isset( $_GET['restored'] ) ) {
				echo '<div id="message" class="notice notice-success is-dismissible alg-wc-aep-ui alg-wc-aep-notice"><p>' . esc_html__( 'The default settings are back. Shops on your products were not touched.', 'external-products-currency-for-woocommerce' ) . '</p></div>';
			}
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
		}

		/**
		 * Count the affiliate products, and those with more than one shop.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array `total` and `multi`.
		 */
		public function count_products() {
			global $wpdb;
			$base  = "FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type'
				INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = 'external'";
			$where = "WHERE p.post_type = 'product' AND p.post_status NOT IN ( 'trash', 'auto-draft' )";
			return array(
				'total' => (int) $wpdb->get_var( "SELECT COUNT( DISTINCT p.ID ) {$base} {$where}" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				'multi' => (int) $wpdb->get_var( "SELECT COUNT( DISTINCT p.ID ) {$base} INNER JOIN {$wpdb->postmeta} lm ON lm.post_id = p.ID AND lm.meta_key = '_alg_wc_aep_product_urls' AND lm.meta_value <> '' {$where}" ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			);
		}

		/**
		 * Render the start of the screen: the first-run card while no product has a second shop, and the "Getting
		 * started" checklist until its steps are done or it is hidden.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_start() {
			$count = $this->count_products();
			if ( 0 === $count['multi'] ) {
				$this->render_empty( $count );
			}
			$steps = $this->get_steps( $count );
			$done  = count( wp_list_filter( $steps, array( 'done' => true ) ) );
			if ( $done === count( $steps ) || 'yes' === get_option( self::CHECKLIST_OPTION, 'no' ) ) {
				return;
			}
			?>
			<section class="card" aria-labelledby="alg-wc-aep-start-title">
				<div class="card-head">
					<div>
						<h2 class="card-title" id="alg-wc-aep-start-title"><?php esc_html_e( 'Getting started', 'external-products-currency-for-woocommerce' ); ?></h2>
						<p class="card-sub">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: Steps done. 2: Number of steps. */
									_n( '%1$s of %2$s step done', '%1$s of %2$s steps done', count( $steps ), 'external-products-currency-for-woocommerce' ),
									number_format_i18n( $done ),
									number_format_i18n( count( $steps ) )
								)
							);
							?>
						</p>
					</div>
					<form method="post" action="<?php echo esc_url( self::url() ); ?>">
						<?php wp_nonce_field( self::HIDE, '_alg_wc_aep_hide_nonce' ); ?>
						<button type="submit" class="btn btn-text btn-sm" name="alg_wc_aep_hide_checklist" value="1"><?php esc_html_e( 'Hide', 'external-products-currency-for-woocommerce' ); ?></button>
					</form>
				</div>
				<div class="steps">
					<?php foreach ( $steps as $step ) : ?>
						<div class="step<?php echo ( $step['done'] ? '' : ' todo' ); ?>">
							<span>
								<?php if ( $step['done'] ) : ?>
									<span class="chip chip-ok"><?php esc_html_e( 'Done', 'external-products-currency-for-woocommerce' ); ?></span>
								<?php else : ?>
									<span class="chip"><?php esc_html_e( 'To do', 'external-products-currency-for-woocommerce' ); ?></span>
								<?php endif; ?>
							</span>
							<p class="row-title"><?php echo esc_html( $step['title'] ); ?></p>
							<p class="row-meta"><?php echo esc_html( $step['text'] ); ?></p>
							<?php if ( ! empty( $step['link'] ) ) : ?>
								<div class="act"><a class="btn btn-text btn-sm" href="<?php echo esc_url( $step['link'] ); ?>"><?php echo esc_html( $step['label'] ); ?></a></div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
			<?php
		}

		/**
		 * Get the steps of the "Getting started" checklist.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $count Product counts.
		 *
		 * @return array
		 */
		public function get_steps( $count ) {
			$wtb      = ( 'yes' === get_option( 'alg_wc_external_products_multiple_urls_enabled', 'yes' ) );
			$links    = ( 'yes' === get_option( 'alg_wc_external_products_links_enabled', 'yes' ) );
			$single   = ( $wtb && alg_wc_aep_is_where_to_buy_on( 'single' ) );
			$loop     = ( $wtb && alg_wc_aep_is_where_to_buy_on( 'loop' ) );
			$new_tab  = ( $links && 'yes' === get_option( 'alg_wc_external_products_link_new_tab_single_enabled', alg_wc_aep_get_new_tab_default() ) );
			$note     = ( $wtb && 'yes' === get_option( 'alg_wc_external_products_paid_note_enabled', 'no' ) );
			$products = admin_url( 'edit.php?post_type=product&product_type=external' );
			return array(
				array(
					'done'  => ( $count['multi'] > 0 ),
					'title' => __( 'Shops added', 'external-products-currency-for-woocommerce' ),
					'text'  => sprintf(
						/* translators: 1: Products with more than one shop. 2: Affiliate products. */
						_n( '%1$s of %2$s affiliate product has 2 or more shops.', '%1$s of %2$s affiliate products have 2 or more shops.', $count['total'], 'external-products-currency-for-woocommerce' ),
						number_format_i18n( $count['multi'] ),
						number_format_i18n( $count['total'] )
					),
					'link'  => $products,
					'label' => __( 'See products', 'external-products-currency-for-woocommerce' ),
				),
				array(
					'done'  => $single,
					'title' => __( 'Shown on product pages', 'external-products-currency-for-woocommerce' ),
					'text'  => ( $single ?
						( $loop ? __( 'Where to buy is on for product pages and lists.', 'external-products-currency-for-woocommerce' ) : __( 'Where to buy is on for product pages.', 'external-products-currency-for-woocommerce' ) ) :
						__( 'Turn on "Show the shops on product pages" below.', 'external-products-currency-for-woocommerce' ) ),
					'link'  => ( $single ? '' : '#where-to-buy' ),
					'label' => __( 'Turn it on', 'external-products-currency-for-woocommerce' ),
				),
				array(
					'done'  => $new_tab,
					'title' => __( 'Partner shops open in a new tab', 'external-products-currency-for-woocommerce' ),
					'text'  => ( $new_tab ?
						__( 'Your store stays open in the shopper\'s tab.', 'external-products-currency-for-woocommerce' ) :
						__( 'Turn it on below so your store stays open.', 'external-products-currency-for-woocommerce' ) ),
					'link'  => ( $new_tab ? '' : '#links' ),
					'label' => __( 'Turn it on', 'external-products-currency-for-woocommerce' ),
				),
				array(
					'done'  => $note,
					'title' => __( 'Paid link note', 'external-products-currency-for-woocommerce' ),
					'text'  => ( $note ?
						__( 'Shoppers see your note under the shops.', 'external-products-currency-for-woocommerce' ) :
						__( 'Not added yet. Many countries ask sites to mark paid links.', 'external-products-currency-for-woocommerce' ) ),
					'link'  => ( $note ? '' : '#row-alg_wc_external_products_paid_note_enabled' ),
					'label' => __( 'Add a note', 'external-products-currency-for-woocommerce' ),
				),
			);
		}

		/**
		 * Render the first-run card: no product has a second shop yet (or there is no affiliate product).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $count Product counts.
		 */
		public function render_empty( $count ) {
			$ai = ( class_exists( 'Alg_WC_AEP_AI' ) ? Alg_WC_AEP_AI::instance() : null );
			?>
			<section class="card" aria-labelledby="alg-wc-aep-empty-title">
				<div class="empty">
					<?php echo Alg_WC_AEP_Admin_UI::brand_mark( 64 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in brand_mark(). ?>
					<?php if ( 0 === $count['total'] ) : ?>
						<h2 id="alg-wc-aep-empty-title"><?php esc_html_e( 'No affiliate products yet', 'external-products-currency-for-woocommerce' ); ?></h2>
						<p><?php esc_html_e( 'Add a product and choose External/Affiliate product as its type. Then add the shops that sell it in its Where to buy tab.', 'external-products-currency-for-woocommerce' ); ?></p>
						<div class="actions">
							<a class="btn btn-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=product' ) ); ?>"><?php esc_html_e( 'Add an affiliate product', 'external-products-currency-for-woocommerce' ); ?></a>
						</div>
					<?php else : ?>
						<h2 id="alg-wc-aep-empty-title"><?php esc_html_e( 'No shops added yet', 'external-products-currency-for-woocommerce' ); ?></h2>
						<p>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: Number of affiliate products. */
									_n( 'Your %s affiliate product links to one shop. Open it and add the other shops that sell it, with their prices if you like.', 'Your %s affiliate products each link to one shop. Open one and add the other shops that sell it, with their prices if you like.', $count['total'], 'external-products-currency-for-woocommerce' ),
									number_format_i18n( $count['total'] )
								)
							);
							?>
						</p>
						<div class="actions">
							<a class="btn btn-primary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&product_type=external' ) ); ?>"><?php esc_html_e( 'Add shops to a product', 'external-products-currency-for-woocommerce' ); ?></a>
							<?php if ( $ai && $ai->is_available() ) : ?>
								<a class="btn btn-secondary alg-wc-aep-ai-btn" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&alg_wc_aep_shops=one' ) ); ?>"><?php esc_html_e( 'Find shops with AI', 'external-products-currency-for-woocommerce' ); ?></a>
							<?php endif; ?>
						</div>
						<?php if ( $ai && $ai->is_available() ) : ?>
							<p class="hint">
								<?php
								$cost = $ai->cost_text( 'find-shops', 1 );
								echo esc_html(
									trim(
										__( 'On Products, tick the products, then choose "Find shops with AI" in Bulk actions. AI searches the web for shops that sell the same product.', 'external-products-currency-for-woocommerce' ) .
										( '' !== $cost ? ' ' . sprintf(
											/* translators: %s: Cost, e.g. "about 30 credits". */
											__( 'It costs %s per product.', 'external-products-currency-for-woocommerce' ),
											$cost
										) : '' ) .
										' ' . $ai->balance_hint()
									)
								);
								?>
							</p>
						<?php endif; ?>
					<?php endif; ?>
				</div>
			</section>
			<?php
		}

		/**
		 * Render a card: one settings section.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $section Section ID.
		 * @param string $card    Card ID (the screen part).
		 */
		public function render_card( $section, $card ) {
			$fields   = $this->get_fields( $section );
			$children = array();
			foreach ( $fields as $field ) {
				if ( $this->is_shown( $field ) && ! empty( $field['alg_wc_aep_parent'] ) ) {
					$children[ $field['alg_wc_aep_parent'] ][] = $field;
				}
			}
			$head  = null;
			$label = null;
			$rows  = '';
			foreach ( $fields as $field ) {
				if ( ! isset( $field['type'] ) ) {
					continue;
				}
				if ( 'title' === $field['type'] ) {
					if ( null === $head ) {
						$head = $field;
					} else {
						$label = $field;
					}
					continue;
				}
				if ( 'sectionend' === $field['type'] || ! $this->is_shown( $field ) || ! empty( $field['alg_wc_aep_parent'] ) ) {
					continue;
				}
				if ( null !== $label ) {
					$rows .= '<div class="section-label">' . esc_html( isset( $label['title'] ) ? $label['title'] : '' ) .
						( ! empty( $label['desc'] ) ? '<span class="hint">' . wp_kses_post( $label['desc'] ) . '</span>' : '' ) . '</div>';
					$label = null;
				}
				$rows .= $this->get_row_html( $field, ( isset( $children[ $field['id'] ] ) ? $children[ $field['id'] ] : array() ) );
				$rows .= $this->get_pro_previews_html( $section, $field['id'] );
			}
			$rows .= $this->get_pro_previews_html( $section );
			$title = ( $head && isset( $head['title'] ) ? $head['title'] : '' );
			$desc  = ( $head && ! empty( $head['desc'] ) ? $head['desc'] : '' );
			?>
			<section class="card" id="<?php echo esc_attr( $card ); ?>" aria-labelledby="<?php echo esc_attr( $card ); ?>-title">
				<div class="card-head">
					<div>
						<h2 class="card-title" id="<?php echo esc_attr( $card ); ?>-title"><?php echo esc_html( $title ); ?></h2>
						<?php if ( '' !== $desc && empty( $head['alg_wc_aep_banner'] ) ) : ?>
							<p class="card-sub"><?php echo wp_kses_post( $desc ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( '' !== $desc && ! empty( $head['alg_wc_aep_banner'] ) ) : ?>
					<div class="setting"><div class="sub"><div class="banner banner-info"><span><?php echo wp_kses_post( $desc ); ?></span></div></div></div>
				<?php endif; ?>
				<?php echo $rows; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in get_row_html(). ?>
			</section>
			<?php
		}

		/**
		 * Get the Pro settings of a card, shown in free as disabled previews.
		 *
		 * Each preview names where it goes: `after` a field ID, or the end of the card when empty. The previews are
		 * text only: they have no option key, so free never reads or saves them.
		 *
		 * @version 2.7.1
		 * @since   2.7.1
		 *
		 * @param string $section Section ID.
		 *
		 * @return array
		 */
		public function get_pro_previews( $section ) {
			$previews = array(
				'multiple-urls' => array(
					array(
						'after' => 'alg_wc_external_products_multiple_urls_single_template',
						'title' => __( 'Dropdown layout', 'external-products-currency-for-woocommerce' ),
						'desc'  => __( 'Shoppers pick a shop from a dropdown list, then go to it. Saves space when a product has many shops.', 'external-products-currency-for-woocommerce' ),
					),
					array(
						'after' => 'alg_wc_external_products_paid_note_enabled',
						'label' => __( 'Products you sell yourself', 'external-products-currency-for-woocommerce' ),
						'title' => __( 'Shops on products you sell yourself', 'external-products-currency-for-woocommerce' ),
						'desc'  => __( 'Your simple and variable products get the Where to buy tab too, so shoppers can also buy elsewhere. You can show these shops only when the product is out of stock.', 'external-products-currency-for-woocommerce' ),
					),
					array(
						'after' => 'alg_wc_external_products_paid_note_enabled',
						'label' => __( 'Shops by country', 'external-products-currency-for-woocommerce' ),
						'title' => __( 'Show the visitor\'s country shop first', 'external-products-currency-for-woocommerce' ),
						'desc'  => __( 'For products sold in several countries, for example at Amazon US, UK and DE. Shoppers see the shop for their country first, and you can hide shops meant for other countries.', 'external-products-currency-for-woocommerce' ),
					),
				),
				'links'         => array(
					array(
						'after' => '',
						'label' => __( 'Click counts', 'external-products-currency-for-woocommerce' ),
						'title' => __( 'Count clicks on partner shops', 'external-products-currency-for-woocommerce' ),
						'desc'  => __( 'See which shop your shoppers pick, per product and shop. Counted on your own site, with no personal data and no cookies.', 'external-products-currency-for-woocommerce' ),
					),
					array(
						'after' => '',
						'label' => __( 'Link check', 'external-products-currency-for-woocommerce' ),
						'title' => __( 'Check shop links every week', 'external-products-currency-for-woocommerce' ),
						'desc'  => __( 'Every shop link on your products is checked once a week, and links that stopped working are listed for you.', 'external-products-currency-for-woocommerce' ),
					),
				),
			);
			return ( isset( $previews[ $section ] ) ? $previews[ $section ] : array() );
		}

		/**
		 * Get the disabled previews of Pro settings that go after a field, or the ones not shown yet at the end of the
		 * card. Free only: prints nothing when Pro runs (Pro shows the real fields). The switches have no name, so
		 * nothing is sent or saved.
		 *
		 * @version 2.7.1
		 * @since   2.7.1
		 *
		 * @param string $section Section ID.
		 * @param string $after   Field ID just shown, or '' for the end of the card.
		 *
		 * @return string HTML.
		 */
		public function get_pro_previews_html( $section, $after = '' ) {
			static $done = array();
			if ( alg_wc_aep_is_pro() ) {
				return '';
			}
			$html = '';
			foreach ( $this->get_pro_previews( $section ) as $i => $preview ) {
				$key = $section . '-' . $i;
				if ( isset( $done[ $key ] ) || ( '' !== $after && $after !== $preview['after'] ) ) {
					continue;
				}
				$done[ $key ] = true;
				$id           = 'alg-wc-aep-pro-preview-' . sanitize_html_class( $key );
				if ( ! empty( $preview['label'] ) ) {
					$html .= '<div class="section-label">' . esc_html( $preview['label'] ) . '</div>';
				}
				$html .= '<div class="setting is-pro-preview" id="row-' . esc_attr( $id ) . '"><div>' .
					'<p class="row-title"><span id="' . esc_attr( $id ) . '-title">' . esc_html( $preview['title'] ) . '</span> ' . $this->get_pro_badge_html() . '</p>' .
					'<p class="row-meta">' . esc_html( $preview['desc'] ) . '</p>' .
					'</div><div class="ctl"><label class="toggle"><input type="checkbox" id="' . esc_attr( $id ) . '" disabled="disabled" aria-labelledby="' . esc_attr( $id ) . '-title" />' .
					'<span class="switch" aria-hidden="true"></span><span class="state" aria-hidden="true">' . esc_html__( 'Off', 'external-products-currency-for-woocommerce' ) . '</span></label></div></div>';
			}
			return $html;
		}

		/**
		 * Get the "Pro" badge of a disabled preview, linked to the Pro page.
		 *
		 * @version 2.7.1
		 * @since   2.7.1
		 *
		 * @return string HTML.
		 */
		public function get_pro_badge_html() {
			return '<a class="alg-wc-aep-pro-badge" href="https://wpfactory.com/item/advanced-external-products-for-woocommerce/" target="_blank" rel="noopener" aria-label="' .
				esc_attr__( 'Available in Pro (opens in a new tab)', 'external-products-currency-for-woocommerce' ) . '">' .
				esc_html__( 'Pro', 'external-products-currency-for-woocommerce' ) . '</a>';
		}

		/**
		 * Get the "You will need Pro" note of a disabled preview, linked to the Pro page.
		 *
		 * @version 2.7.1
		 * @since   2.7.1
		 *
		 * @return string HTML.
		 */
		public function get_pro_note_html() {
			return sprintf(
				/* translators: %s: Pro plugin name, linked. */
				esc_html__( 'You will need %s.', 'external-products-currency-for-woocommerce' ),
				'<a href="https://wpfactory.com/item/advanced-external-products-for-woocommerce/" target="_blank" rel="noopener">' .
					esc_html__( 'Affiliate & External Products for WooCommerce Pro', 'external-products-currency-for-woocommerce' ) .
					'<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'external-products-currency-for-woocommerce' ) . '</span></a>'
			);
		}

		/**
		 * Get the help line of a field (its `desc_tip`, then its `desc`).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $field Field.
		 *
		 * @return string HTML.
		 */
		public function get_meta_html( $field ) {
			$parts = array();
			foreach ( array( 'desc_tip', 'desc' ) as $key ) {
				if ( ! empty( $field[ $key ] ) && is_string( $field[ $key ] ) ) {
					$parts[] = wp_kses_post( $field[ $key ] );
				}
			}
			return implode( ' ', $parts );
		}

		/**
		 * Get a settings row: title and help left, control right, sub-fields below.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $field    Field.
		 * @param array $children Fields shown under it.
		 *
		 * @return string HTML.
		 */
		public function get_row_html( $field, $children = array() ) {
			$id    = $field['id'];
			$title = ( isset( $field['title'] ) ? $field['title'] : '' );
			$meta  = $this->get_meta_html( $field );
			if ( ! empty( $field['alg_wc_aep_example'] ) ) {
				$meta .= ( '' !== $meta ? ' ' : '' ) . $this->get_example_html();
			}

			// A switch that turns a whole part on: shown only while it is off, as a warning.
			if ( ! empty( $field['alg_wc_aep_module'] ) ) {
				return '<div class="setting is-module" id="row-' . esc_attr( $id ) . '"><div class="sub"><div class="banner banner-warn">' .
					'<span><b id="' . esc_attr( $id ) . '-title">' . esc_html( $title ) . '</b> ' . $meta . '</span>' .
					$this->get_toggle_html( $field ) . '</div></div></div>';
			}

			$labelled = in_array( $field['type'], array( 'checkbox', 'radio' ), true ) && ! $this->is_select_radio( $field );
			$html     = '<div class="setting" id="row-' . esc_attr( $id ) . '"><div>';
			$html    .= ( $labelled ?
				'<p class="row-title" id="' . esc_attr( $id ) . '-title">' . esc_html( $title ) . '</p>' :
				'<label class="row-title" id="' . esc_attr( $id ) . '-title" for="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</label>' );
			$html    .= ( '' !== $meta ? '<p class="row-meta">' . $meta . '</p>' : '' );
			$html    .= '</div><div class="ctl">' . $this->get_control_html( $field ) . '</div>';
			if ( ! empty( $children ) ) {
				$html .= '<div class="sub">';
				foreach ( $children as $child ) {
					$html .= $this->get_child_html( $child );
				}
				$html .= '</div>';
			}
			return $html . '</div>';
		}

		/**
		 * Get a field shown under another one (e.g. the paid link note text under its switch).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $field Field.
		 *
		 * @return string HTML.
		 */
		public function get_child_html( $field ) {
			$id    = $field['id'];
			$title = ( isset( $field['title'] ) ? $field['title'] : '' );
			$html  = '<div class="field" id="row-' . esc_attr( $id ) . '">';
			$html .= '<label class="label' . ( ! empty( $field['alg_wc_aep_hide_label'] ) ? ' screen-reader-text' : '' ) . '" id="' . esc_attr( $id ) . '-title" for="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</label>';
			$html .= $this->get_control_html( $field );
			$meta  = $this->get_meta_html( $field );
			if ( '' !== $meta ) {
				$html .= '<div class="choice-row hint">' . $meta . '</div>';
			}
			return $html . '</div>';
		}

		/**
		 * Is a radio field shown as a select (long choices).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $field Field.
		 *
		 * @return bool
		 */
		public function is_select_radio( $field ) {
			if ( 'radio' !== $field['type'] ) {
				return false;
			}
			$options = ( isset( $field['options'] ) ? (array) $field['options'] : array() );
			if ( count( $options ) > 3 ) {
				return true;
			}
			foreach ( $options as $label ) {
				if ( function_exists( 'mb_strlen' ) ? mb_strlen( wp_strip_all_tags( (string) $label ) ) > 22 : strlen( wp_strip_all_tags( (string) $label ) ) > 22 ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Get a switch.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $field Field.
		 *
		 * @return string HTML.
		 */
		public function get_toggle_html( $field ) {
			$on = ( 'yes' === $this->get_value( $field ) );
			return '<label class="toggle"><input type="checkbox" id="' . esc_attr( $field['id'] ) . '" name="' . esc_attr( $field['id'] ) . '" value="1"' . checked( $on, true, false ) . ' aria-labelledby="' . esc_attr( $field['id'] ) . '-title" />' .
				'<span class="switch" aria-hidden="true"></span><span class="state" aria-hidden="true" data-on="' . esc_attr__( 'On', 'external-products-currency-for-woocommerce' ) . '" data-off="' . esc_attr__( 'Off', 'external-products-currency-for-woocommerce' ) . '">' .
				esc_html( $on ? __( 'On', 'external-products-currency-for-woocommerce' ) : __( 'Off', 'external-products-currency-for-woocommerce' ) ) . '</span></label>';
		}

		/**
		 * Get a field's control.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $field Field.
		 *
		 * @return string HTML.
		 */
		public function get_control_html( $field ) {
			$id      = $field['id'];
			$value   = $this->get_value( $field );
			$options = ( isset( $field['options'] ) ? (array) $field['options'] : array() );
			$attrs   = '';
			if ( ! empty( $field['custom_attributes'] ) && is_array( $field['custom_attributes'] ) ) {
				foreach ( $field['custom_attributes'] as $attr => $attr_value ) {
					$attrs .= ' ' . esc_attr( $attr ) . '="' . esc_attr( $attr_value ) . '"';
				}
			}
			if ( ! empty( $field['placeholder'] ) ) {
				$attrs .= ' placeholder="' . esc_attr( $field['placeholder'] ) . '"';
			}
			switch ( $field['type'] ) {
				case 'checkbox':
					return $this->get_toggle_html( $field );
				case 'radio':
					if ( $this->is_select_radio( $field ) ) {
						// A saved value that is not a choice stays as it is (a radio would not send it).
						if ( ! in_array( (string) $value, array_map( 'strval', array_keys( $options ) ), true ) ) {
							$options = array( (string) $value => (string) $value ) + $options;
						}
						return $this->get_select_html( $id, $value, $options, $attrs );
					}
					$html = '<fieldset class="seg" aria-labelledby="' . esc_attr( $id ) . '-title">';
					foreach ( $options as $key => $label ) {
						$html .= '<label><input type="radio" name="' . esc_attr( $id ) . '" value="' . esc_attr( $key ) . '"' . checked( (string) $key, (string) $value, false ) . ' /><span>' . esc_html( $label ) . '</span></label>';
					}
					return $html . '</fieldset>';
				case 'select':
					return $this->get_select_html( $id, $value, $options, $attrs );
				case 'textarea':
					return '<textarea class="input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '"' . $attrs . '>' . esc_textarea( (string) $value ) . '</textarea>';
				case 'number':
					return '<input type="number" class="input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( (string) $value ) . '"' . $attrs . ' />';
			}
			return '<input type="text" class="input" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '" value="' . esc_attr( (string) $value ) . '"' . $attrs . ' />';
		}

		/**
		 * Get a select.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $id      Field ID.
		 * @param mixed  $value   Value.
		 * @param array  $options Options.
		 * @param string $attrs   More attributes (escaped).
		 *
		 * @return string HTML.
		 */
		public function get_select_html( $id, $value, $options, $attrs = '' ) {
			$html = '<select class="select" id="' . esc_attr( $id ) . '" name="' . esc_attr( $id ) . '"' . $attrs . '>';
			foreach ( $options as $key => $label ) {
				$html .= '<option value="' . esc_attr( $key ) . '"' . selected( (string) $key, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			return $html . '</select>';
		}

		/**
		 * Get the currency example: what shoppers see with the choices on the screen ("389.00 USD").
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string HTML.
		 */
		public function get_example_html() {
			$store    = (string) get_option( 'woocommerce_currency' );
			$currency = ( 'yes' === get_option( 'alg_wc_external_products_currency_all_products_enabled', 'no' ) ? (string) get_option( 'alg_wc_external_products_currency_all_products', $store ) : $store );
			$symbols  = array_map(
				function ( $symbol ) {
					return html_entity_decode( (string) $symbol, ENT_QUOTES, 'UTF-8' );
				},
				get_woocommerce_currency_symbols()
			);
			$symbol   = ( isset( $symbols[ $currency ] ) ? $symbols[ $currency ] : $currency );
			$sign     = ( 'yes' === get_option( 'alg_wc_external_products_currency_symbol_enabled', 'no' ) ?
				str_replace( array( '%currency_symbol%', '%currency_code%' ), array( $symbol, $currency ), (string) get_option( 'alg_wc_external_products_currency_symbol', '%currency_symbol%' ) ) :
				$symbol );
			$format   = html_entity_decode( get_woocommerce_price_format(), ENT_QUOTES, 'UTF-8' );
			$amount   = number_format( 389, wc_get_price_decimals(), wc_get_price_decimal_separator(), wc_get_price_thousand_separator() );
			$config   = array(
				'store'   => $store,
				'symbols' => $symbols,
				'format'  => $format,
				'amount'  => $amount,
			);
			return esc_html__( 'Shoppers see:', 'external-products-currency-for-woocommerce' ) . ' <b data-alg-wc-aep-example="' . esc_attr( wp_json_encode( $config ) ) . '">' . esc_html( str_replace( array( '%1$s', '%2$s' ), array( $sign, $amount ), $format ) ) . '</b>';
		}

		/**
		 * Render the save bar: Save changes, and "Restore defaults", asked first in place.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_savebar() {
			?>
			<div class="savebar">
				<div class="actions">
					<span class="small muted" data-alg-wc-aep-dirty hidden><?php esc_html_e( 'Unsaved changes', 'external-products-currency-for-woocommerce' ); ?></span>
					<button type="submit" class="btn btn-primary" name="save" value="<?php esc_attr_e( 'Save changes', 'external-products-currency-for-woocommerce' ); ?>"><?php esc_html_e( 'Save changes', 'external-products-currency-for-woocommerce' ); ?></button>
				</div>
				<details class="restore">
					<summary><?php esc_html_e( 'Restore defaults', 'external-products-currency-for-woocommerce' ); ?></summary>
					<div class="confirm">
						<p><b><?php esc_html_e( 'Restore the default settings?', 'external-products-currency-for-woocommerce' ); ?></b> <?php esc_html_e( 'The switches and texts on this screen go back to their defaults. Shops on your products are not touched.', 'external-products-currency-for-woocommerce' ); ?></p>
						<div class="actions">
							<button type="button" class="btn btn-secondary btn-sm" data-alg-wc-aep-close hidden><?php esc_html_e( 'Cancel', 'external-products-currency-for-woocommerce' ); ?></button>
							<button type="submit" class="btn btn-danger btn-sm" form="alg-wc-aep-restore" name="alg_wc_aep_restore" value="1"><?php esc_html_e( 'Restore defaults', 'external-products-currency-for-woocommerce' ); ?></button>
						</div>
					</div>
				</details>
			</div>
			<?php
		}

		/**
		 * Render the Saved shops card.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_saved_shops_card() {
			$count = count( alg_wc_aep_get_saved_shops() );
			?>
			<section class="card" aria-labelledby="alg-wc-aep-saved-title">
				<div class="card-head">
					<h2 class="card-title" id="alg-wc-aep-saved-title"><?php esc_html_e( 'Saved shops', 'external-products-currency-for-woocommerce' ); ?></h2>
					<span class="chip">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: Number of saved shops. */
								_n( '%s shop', '%s shops', $count, 'external-products-currency-for-woocommerce' ),
								number_format_i18n( $count )
							)
						);
						?>
					</span>
				</div>
				<div class="card-body small muted"><?php esc_html_e( 'Shops you link to often, with your tracking tag. When a partner changes your tag, change it once there.', 'external-products-currency-for-woocommerce' ); ?></div>
				<div class="card-foot"><span></span><a class="btn btn-secondary btn-sm" href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&page=alg-wc-aep-saved-shops' ) ); ?>"><?php esc_html_e( 'Manage saved shops', 'external-products-currency-for-woocommerce' ); ?></a></div>
			</section>
			<?php
		}

		/**
		 * Render the "What Pro adds" card (free only: information, no control).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_pro_card() {
			if ( alg_wc_aep_is_pro() ) {
				return;
			}
			/**
			 * Filters the lines of the "What Pro adds" card.
			 *
			 * @since 2.7.0
			 *
			 * @param array $lines Lines.
			 */
			$lines = (array) apply_filters(
				'alg_wc_aep_pro_features',
				array(
					__( 'A Dropdown layout: shoppers pick a shop from a list, then go', 'external-products-currency-for-woocommerce' ),
					__( 'Click counts per shop, counted on your site with no personal data', 'external-products-currency-for-woocommerce' ),
					__( 'Shops on products you sell yourself ("Also available at")', 'external-products-currency-for-woocommerce' ),
					__( 'Different shops for each variation', 'external-products-currency-for-woocommerce' ),
					__( 'The visitor\'s country decides which shop comes first', 'external-products-currency-for-woocommerce' ),
					__( 'A weekly check for shop links that stopped working', 'external-products-currency-for-woocommerce' ),
				)
			);
			?>
			<section class="card alg-wc-aep-pro-box" aria-labelledby="alg-wc-aep-pro-title">
				<div class="card-head"><h2 class="card-title" id="alg-wc-aep-pro-title"><?php esc_html_e( 'What Pro adds', 'external-products-currency-for-woocommerce' ); ?></h2></div>
				<div class="card-body small">
					<ul class="points">
						<?php foreach ( $lines as $line ) : ?>
							<li><?php echo esc_html( $line ); ?></li>
						<?php endforeach; ?>
					</ul>
					<p class="muted alg-wc-aep-pro-note"><?php esc_html_e( 'Everything on this screen stays free.', 'external-products-currency-for-woocommerce' ); ?></p>
				</div>
				<div class="card-foot"><span></span><a class="btn btn-primary btn-sm" href="https://wpfactory.com/item/advanced-external-products-for-woocommerce/" target="_blank" rel="noopener"><?php esc_html_e( 'See Pro on wpfactory.com', 'external-products-currency-for-woocommerce' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'external-products-currency-for-woocommerce' ); ?></span></a></div>
			</section>
			<?php
		}
	}

endif;

return new Alg_WC_AEP_Settings();

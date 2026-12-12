<?php
/**
 * Advanced External Products for WooCommerce - Paid Links Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Paid_Links' ) ) :

	/**
	 * Alg_WC_AEP_Paid_Links class.
	 *
	 * "Mark links as paid": every partner link and shop form the plugin shows gets `rel="sponsored noopener"`, merged
	 * with the `rel` it already has (WooCommerce's `nofollow` on list buttons stays). On for new installs; existing
	 * stores keep their links as they were and get a one-click notice on the plugin's screens.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Paid_Links {

		/**
		 * Option: "Mark links as paid" ("yes" or "no").
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const OPTION = 'alg_wc_external_products_link_paid_enabled';

		/**
		 * Option: the notice for existing stores was answered with "Not now".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const NOTICE_OPTION = 'alg_wc_external_products_link_paid_notice';

		/**
		 * Admin-post action and nonce action of the notice.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const ACTION = 'alg_wc_aep_paid_links';

		/**
		 * Relations added to partner links.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const REL = 'sponsored noopener';

		/**
		 * Output buffer levels opened around the shop forms of a product page.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var array
		 */
		protected $levels = array();

		/**
		 * Output buffer level of the Storefront sticky bar.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var int|false
		 */
		protected $sticky_level = false;

		/**
		 * Constructor.
		 *
		 * The list filter runs after the new tab and the Pro dropdown filters (same priority, added later).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			// Product pages: the main shop form, the other shops' forms and the Pro dropdown form.
			add_action( 'woocommerce_external_add_to_cart', array( $this, 'single_start' ), 1 );
			add_action( 'woocommerce_external_add_to_cart', array( $this, 'single_end' ), 99 );

			// Lists.
			add_filter( 'woocommerce_loop_add_to_cart_link', array( $this, 'loop' ), PHP_INT_MAX, 2 );

			// Storefront sticky add-to-cart bar (printed at priority 999, the new tab bar at 998 and 1000).
			add_action( 'storefront_after_footer', array( $this, 'sticky_start' ), 997 );
			add_action( 'storefront_after_footer', array( $this, 'sticky_end' ), 1001 );

			// Notice for existing stores.
			if ( is_admin() ) {
				add_action( 'admin_notices', array( $this, 'admin_notice' ) );
				add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_notice' ) );
			}
		}

		/**
		 * Is settings screen: the plugin's settings screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function is_settings_screen() {
			return ( Alg_WC_AEP_Settings::PAGE === Alg_WC_AEP_Admin_UI::current_page() );
		}

		/**
		 * Is on.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function is_on() {
			return alg_wc_aep_is_paid_links_on();
		}

		/**
		 * Single start: buffer the shop forms of an external product.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function single_start() {
			if ( $this->is_on() && alg_wc_aep_is_external_product() ) {
				ob_start();
				$this->levels[] = ob_get_level();
			}
		}

		/**
		 * Single end: the shop forms get the relations (links of the List with prices layout have them already; a link
		 * in the paid link note is not a partner link).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function single_end() {
			if ( empty( $this->levels ) ) {
				return;
			}
			$level = array_pop( $this->levels );
			if ( ob_get_level() !== $level ) {
				return;
			}
			echo alg_wc_aep_add_rel_to_html( ob_get_clean(), self::REL, '', 'form' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		/**
		 * Loop: list buttons (and the Pro dropdown form on lists) of external products.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string     $link    The add-to-cart link HTML.
		 * @param WC_Product $product The product.
		 *
		 * @return string
		 */
		public function loop( $link, $product = null ) {
			if ( ! $this->is_on() || ! alg_wc_aep_is_external_product( $product ) ) {
				return $link;
			}
			return alg_wc_aep_add_rel_to_html( $link, self::REL );
		}

		/**
		 * Sticky start: Storefront's sticky add-to-cart bar on an external product page.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function sticky_start() {
			if (
				$this->is_on() &&
				function_exists( 'is_product' ) && is_product() &&
				alg_wc_aep_is_external_product()
			) {
				ob_start();
				$this->sticky_level = ob_get_level();
			}
		}

		/**
		 * Sticky end: the bar's button gets the relations.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function sticky_end() {
			if ( false === $this->sticky_level ) {
				return;
			}
			$level              = $this->sticky_level;
			$this->sticky_level = false;
			if ( ob_get_level() !== $level ) {
				return;
			}
			echo alg_wc_aep_add_rel_to_html( ob_get_clean(), self::REL, 'storefront-sticky-add-to-cart__content-button', 'a' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		/**
		 * Is notice screen: the plugin's settings and the product screens.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function is_notice_screen() {
			$screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
			if ( ! $screen ) {
				return false;
			}
			if ( in_array( $screen->id, array( 'product', 'edit-product' ), true ) ) {
				return true;
			}
			return $this->is_settings_screen();
		}

		/**
		 * Should the notice show: existing store, links not marked yet, not answered with "Not now".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function needs_notice() {
			return (
				alg_wc_aep_is_legacy_store() &&
				! $this->is_on() &&
				'dismissed' !== get_option( self::NOTICE_OPTION, '' ) &&
				current_user_can( 'manage_woocommerce' )
			);
		}

		/**
		 * Get notice URL ("Turn on" or "Not now"): works without JavaScript, nonce protected.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $choice "on" or "later".
		 *
		 * @return string
		 */
		public function get_notice_url( $choice ) {
			return wp_nonce_url(
				add_query_arg(
					array(
						'action' => self::ACTION,
						'choice' => $choice,
					),
					admin_url( 'admin-post.php' )
				),
				self::ACTION
			);
		}

		/**
		 * Admin notice: the one-click question for existing stores, and the answer after a click.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function admin_notice() {
			if ( ! $this->is_notice_screen() ) {
				return;
			}

			$done = ( isset( $_GET['alg_wc_aep_paid_links'] ) ? sanitize_key( wp_unslash( $_GET['alg_wc_aep_paid_links'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( 'on' === $done && $this->is_on() ) {
				echo '<div class="notice notice-success is-dismissible alg-wc-aep-ui alg-wc-aep-notice alg-wc-aep-paid-links-done"><p>' .
					esc_html__( 'Your partner links are now marked as paid links.', 'external-products-currency-for-woocommerce' ) .
				'</p></div>';
				return;
			}

			if ( ! $this->needs_notice() ) {
				return;
			}
			?>
			<div class="notice notice-info alg-wc-aep-ui alg-wc-aep-notice alg-wc-aep-paid-links-notice">
				<p>
					<strong><?php esc_html_e( 'Mark your partner links as paid links?', 'external-products-currency-for-woocommerce' ); ?></strong>
					<?php esc_html_e( 'Google asks sites to mark affiliate links.', 'external-products-currency-for-woocommerce' ); ?>
					<?php
					printf(
						/* translators: %s: rel="sponsored noopener" */
						esc_html__( 'This adds %s to every partner link the plugin shows.', 'external-products-currency-for-woocommerce' ),
						'<code>rel="sponsored noopener"</code>'
					);
					?>
				</p>
				<p class="actions">
					<a class="btn btn-primary btn-sm" href="<?php echo esc_url( $this->get_notice_url( 'on' ) ); ?>"><?php esc_html_e( 'Turn on', 'external-products-currency-for-woocommerce' ); ?></a>
					<a class="btn btn-secondary btn-sm" href="<?php echo esc_url( $this->get_notice_url( 'later' ) ); ?>"><?php esc_html_e( 'Not now', 'external-products-currency-for-woocommerce' ); ?></a>
				</p>
			</div>
			<?php
		}

		/**
		 * Handle the notice: "Turn on" marks the links as paid, "Not now" hides the notice. Nonce and
		 * `manage_woocommerce` needed.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function handle_notice() {
			$nonce = ( isset( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : '' );
			if ( ! wp_verify_nonce( $nonce, self::ACTION ) || ! current_user_can( 'manage_woocommerce' ) ) {
				wp_die(
					esc_html__( 'Sorry, you are not allowed to change this setting.', 'external-products-currency-for-woocommerce' ),
					'',
					array(
						'response'  => 403,
						'back_link' => true,
					)
				);
			}

			$choice = ( isset( $_REQUEST['choice'] ) ? sanitize_key( wp_unslash( $_REQUEST['choice'] ) ) : '' );
			if ( 'on' === $choice ) {
				update_option( self::OPTION, 'yes' );
			} elseif ( 'later' === $choice ) {
				update_option( self::NOTICE_OPTION, 'dismissed', false );
			}

			$back = wp_get_referer();
			if ( ! $back ) {
				$back = Alg_WC_AEP_Admin_UI::settings_url( 'links' );
			}
			$back = remove_query_arg( array( 'alg_wc_aep_paid_links' ), $back );
			wp_safe_redirect( 'on' === $choice ? add_query_arg( 'alg_wc_aep_paid_links', 'on', $back ) : $back );
			exit;
		}
	}

endif;

return new Alg_WC_AEP_Paid_Links();

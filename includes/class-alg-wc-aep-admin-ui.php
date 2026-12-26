<?php
/**
 * Affiliate & External Products for WooCommerce - Admin UI
 *
 * The Minimal Design look of the plugin's admin parts: one scoped stylesheet (`assets/css/alg-wc-aep-admin.css`),
 * the header bar and page head of the plugin's own screens (Settings, Saved shops, Find shops with AI).
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Admin_UI' ) ) :

	/**
	 * Alg_WC_AEP_Admin_UI class.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Admin_UI {

		/**
		 * Stylesheet handle.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const STYLE = 'alg-wc-aep-admin';

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 5 );
			add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		}

		/**
		 * Get the page of the current admin request (`page` query argument).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public static function current_page() {
			return ( isset( $_GET['page'] ) && is_scalar( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen check only.
		}

		/**
		 * Get the pages of the plugin's own screens.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array
		 */
		public static function app_pages() {
			/**
			 * Filters the pages of the plugin's own screens (they get the house look and the top bar).
			 *
			 * @since 2.7.0
			 *
			 * @param array $pages Page slugs.
			 */
			return (array) apply_filters( 'alg_wc_aep_admin_app_pages', array( 'alg-wc-aep-settings', 'alg-wc-aep-saved-shops', 'alg-wc-aep-ai-run' ) );
		}

		/**
		 * Is the current request one of the plugin's own screens.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public static function is_app_screen() {
			return in_array( self::current_page(), self::app_pages(), true );
		}

		/**
		 * Is the current screen one with plugin parts: the plugin's own screens, the product edit screen and Products.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public static function is_ui_screen() {
			if ( self::is_app_screen() ) {
				return true;
			}
			$screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
			return ( $screen && in_array( $screen->id, array( 'product', 'edit-product' ), true ) );
		}

		/**
		 * Get an asset's URL and version (the file time, so browsers load a changed file).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $file Path from the plugin folder, e.g. `/assets/css/alg-wc-aep-admin.css`.
		 *
		 * @return array URL and version.
		 */
		public static function asset( $file ) {
			$plugin = alg_wc_advanced_external_products();
			return array(
				$plugin->plugin_url() . $file,
				ALG_WC_AEP_VERSION . '.' . (int) @filemtime( $plugin->plugin_path() . $file ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			);
		}

		/**
		 * Enqueue the stylesheet on the screens with plugin parts.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function enqueue() {
			if ( ! self::is_ui_screen() ) {
				return;
			}
			list( $url, $ver ) = self::asset( '/assets/css/alg-wc-aep-admin.css' );
			wp_enqueue_style( self::STYLE, $url, array(), $ver );
		}

		/**
		 * Body class of the plugin's own screens.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $classes Body classes.
		 *
		 * @return string
		 */
		public function body_class( $classes ) {
			return ( self::is_app_screen() ? $classes . ' alg-wc-aep-app-screen' : $classes );
		}

		/**
		 * Get the URL of the settings screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $part Part of the screen to open: where-to-buy, links or currency.
		 *
		 * @return string
		 */
		public static function settings_url( $part = '' ) {
			return admin_url( 'admin.php?page=alg-wc-aep-settings' ) . ( '' !== $part ? '#' . $part : '' );
		}

		/**
		 * Get the plugin's icon (its WordPress.org icon) as an image.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param int $size Size in pixels.
		 *
		 * @return string
		 */
		public static function brand_mark( $size = 32 ) {
			list( $url ) = self::asset( '/assets/img/icon.svg' );
			return '<img class="brand-mark" src="' . esc_url( $url ) . '" width="' . (int) $size . '" height="' . (int) $size . '" alt="">';
		}

		/**
		 * Get the items of the top bar menu.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $current Current screen: settings, saved-shops or ai-run.
		 *
		 * @return array
		 */
		public static function nav( $current ) {
			$items = array(
				'settings'    => array(
					'label' => __( 'Settings', 'external-products-currency-for-woocommerce' ),
					'url'   => self::settings_url(),
				),
				'saved-shops' => array(
					'label' => __( 'Saved shops', 'external-products-currency-for-woocommerce' ),
					'url'   => admin_url( 'edit.php?post_type=product&page=alg-wc-aep-saved-shops' ),
				),
			);
			$ai  = ( class_exists( 'Alg_WC_AEP_AI' ) ? Alg_WC_AEP_AI::instance() : null );
			$run = ( $ai && $ai->bulk ? $ai->bulk->last_run() : null );
			if ( $run || 'ai-run' === $current ) {
				$items['ai-run'] = array(
					'label' => __( 'Find shops', 'external-products-currency-for-woocommerce' ),
					'url'   => admin_url( 'edit.php?post_type=product&page=alg-wc-aep-ai-run' ),
					'count' => ( $run && $ai->bulk->is_active( $run ) ? __( 'running', 'external-products-currency-for-woocommerce' ) : '' ),
				);
			}
			/**
			 * Filters the items of the top bar menu of the plugin's own screens.
			 *
			 * @since 2.7.0
			 *
			 * @param array  $items   Items: ID => `label`, `url`, optional `count`.
			 * @param string $current Current screen.
			 */
			return (array) apply_filters( 'alg_wc_aep_admin_nav', $items, $current );
		}

		/**
		 * Open one of the plugin's own screens: the white header bar (the plugin's logo, name and version left;
		 * Documentation and Support right; the screens as tabs in its second row), then the page head.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $current Current screen: settings, saved-shops or ai-run.
		 * @param array  $head    Page head: eyebrow, title, lead and actions (HTML, escaped by the caller).
		 */
		public static function open( $current, $head ) {
			$head = wp_parse_args(
				$head,
				array(
					'eyebrow' => '',
					'title'   => '',
					'lead'    => '',
					'actions' => '',
				)
			);
			$name = ( defined( 'ALG_WC_AEP_ADMIN_NAME' ) ? ALG_WC_AEP_ADMIN_NAME : 'Affiliate & External Products' );
			$new  = ' <span class="screen-reader-text">' . esc_html__( '(opens in a new tab)', 'external-products-currency-for-woocommerce' ) . '</span>';
			?>
			<div class="wrap alg-wc-aep-ui alg-wc-aep-app" data-screen="<?php echo esc_attr( $current ); ?>">
				<header class="alg-wc-aep-header">
					<div class="alg-wc-aep-header__main">
						<div class="alg-wc-aep-header__brand">
							<?php echo self::brand_mark( 40 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in brand_mark(). ?>
							<div>
								<?php if ( 'settings' === $current ) : ?>
									<span class="alg-wc-aep-header__name"><?php echo esc_html( $name ); ?></span>
								<?php else : ?>
									<a class="alg-wc-aep-header__name" href="<?php echo esc_url( self::settings_url() ); ?>"><?php echo esc_html( $name ); ?></a>
								<?php endif; ?>
								<span class="alg-wc-aep-header__version">
									<?php
									/* translators: %s: Plugin version. */
									echo esc_html( sprintf( __( 'Version %s', 'external-products-currency-for-woocommerce' ), ALG_WC_AEP_VERSION ) );
									?>
								</span>
							</div>
						</div>
						<div class="alg-wc-aep-header__links top-right">
							<?php
							/**
							 * Fires in the header bar of the plugin's own screens (the AI credits pill).
							 *
							 * @since 2.7.0
							 *
							 * @param string $screen Screen: settings, saved-shops or ai-run.
							 */
							do_action( 'alg_wc_aep_admin_header_actions', $current );
							?>
							<a href="https://wpfactory.com/docs/external-products-currency/" target="_blank" rel="noopener"><?php esc_html_e( 'Documentation', 'external-products-currency-for-woocommerce' ); ?><?php echo $new; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></a>
							<a href="https://wpfactory.com/contact-us/" target="_blank" rel="noopener"><?php esc_html_e( 'Support', 'external-products-currency-for-woocommerce' ); ?><?php echo $new; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></a>
						</div>
					</div>
					<nav class="nav alg-wc-aep-header__tabs" aria-label="<?php echo esc_attr( $name ); ?>">
						<?php foreach ( self::nav( $current ) as $id => $item ) : ?>
							<a href="<?php echo esc_url( $item['url'] ); ?>"<?php echo ( $id === $current ? ' class="on current" aria-current="page"' : '' ); ?>><?php echo esc_html( $item['label'] ); ?><?php echo ( ! empty( $item['count'] ) ? ' <span class="count">' . esc_html( $item['count'] ) . '</span>' : '' ); ?></a>
						<?php endforeach; ?>
					</nav>
				</header>
				<div class="page">
					<hr class="wp-header-end">
					<div class="page-head">
						<div>
							<?php if ( '' !== $head['eyebrow'] ) : ?>
								<div class="eyebrow"><?php echo esc_html( $head['eyebrow'] ); ?></div>
							<?php endif; ?>
							<h1><?php echo esc_html( $head['title'] ); ?></h1>
							<?php if ( '' !== $head['lead'] ) : ?>
								<p class="lead"><?php echo esc_html( $head['lead'] ); ?></p>
							<?php endif; ?>
						</div>
						<?php if ( '' !== $head['actions'] ) : ?>
							<div class="head-actions"><?php echo $head['actions']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the caller. ?></div>
						<?php endif; ?>
					</div>
			<?php
		}

		/**
		 * Close one of the plugin's own screens.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public static function close() {
			echo '</div></div>';
		}
	}

endif;

return new Alg_WC_AEP_Admin_UI();

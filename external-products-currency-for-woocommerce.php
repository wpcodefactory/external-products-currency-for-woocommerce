<?php
/**
 * Plugin Name: Affiliate & External Products for WooCommerce: Where to Buy, Prices & New Tab
 * Plugin URI: https://wpfactory.com/item/advanced-external-products-for-woocommerce/
 * Description: List every shop that sells your affiliate products, with its price, so shoppers pick where to buy while your store stays open.
 * Version: 2.7.1
 * Author: WPFactory
 * Author URI: https://wpfactory.com
 * Requires at least: 5.6
 * Requires PHP: 7.4
 * Text Domain: external-products-currency-for-woocommerce
 * Domain Path: /langs
 * WC tested up to: 11.3
 * Requires Plugins: woocommerce
 * License: GNU General Public License v3.0
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( 'external-products-currency-for-woocommerce.php' === basename( __FILE__ ) ) {
	if ( ! function_exists( 'alg_wc_advanced_external_products_is_pro_activated' ) ) {
		/**
		 * Check if Pro plugin version is activated.
		 *
		 * @version 2.6.0
		 * @since   2.2.0
		 */
		function alg_wc_advanced_external_products_is_pro_activated() {
			$plugin = 'external-products-currency-for-woocommerce-pro/external-products-currency-for-woocommerce-pro.php';
			return (
				in_array( $plugin, (array) get_option( 'active_plugins', array() ), true ) ||
				(
					is_multisite() &&
					array_key_exists( $plugin, (array) get_site_option( 'active_sitewide_plugins', array() ) )
				)
			);
		}
	}

	if ( alg_wc_advanced_external_products_is_pro_activated() ) {
		defined( 'ALG_WC_AEP_FILE_FREE' ) || define( 'ALG_WC_AEP_FILE_FREE', __FILE__ );
		return;
	}
}

/**
 * Plugin version.
 */
defined( 'ALG_WC_AEP_VERSION' ) || define( 'ALG_WC_AEP_VERSION', '2.7.1' );

/**
 * Plugin file.
 */
defined( 'ALG_WC_AEP_FILE' ) || define( 'ALG_WC_AEP_FILE', __FILE__ );

/**
 * Plugin name inside wp-admin (menus, the AI Credits screen). A brand name, so not translated.
 */
defined( 'ALG_WC_AEP_ADMIN_NAME' ) || define( 'ALG_WC_AEP_ADMIN_NAME', 'Affiliate & External Products' );

if ( ! function_exists( 'alg_wc_aep_activation_hook' ) ) {
	/**
	 * Activation hook: records whether this is a new install or a store that already has plugin data.
	 *
	 * Runs in the activation request, before the plugin is loaded, so it loads the functions file itself.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @see alg_wc_aep_is_legacy_store()
	 */
	function alg_wc_aep_activation_hook() {
		require_once plugin_dir_path( __FILE__ ) . 'includes/alg-wc-aep-functions.php';
		alg_wc_aep_get_install_type( true );
	}
}

/**
 * Activation (works for the free and the Pro main file).
 */
register_activation_hook( __FILE__, 'alg_wc_aep_activation_hook' );

/**
 * Activation of this edition's own install steps (Pro: its database table), when the edition has them. A closure, so
 * it reads this file's folder even when the other edition defined the functions above first.
 *
 * @version 2.7.0
 * @since   2.7.0
 */
register_activation_hook(
	__FILE__,
	function () {
		$file = plugin_dir_path( __FILE__ ) . 'includes/pro/alg-wc-aep-pro-activation.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Include main class file.
 */
require_once plugin_dir_path( __FILE__ ) . 'includes/class-alg-wc-aep.php';

if ( ! function_exists( 'alg_wc_advanced_external_products' ) ) {
	/**
	 * Returns the main instance of Alg_WC_AEP to prevent the need to use globals.
	 *
	 * @version 2.0.0
	 * @since   1.0.0
	 */
	function alg_wc_advanced_external_products() {
		return Alg_WC_AEP::instance();
	}
}

/**
 * Initialize the plugin.
 */
add_action( 'plugins_loaded', 'alg_wc_advanced_external_products' );

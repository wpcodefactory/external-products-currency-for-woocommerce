<?php
/**
 * Advanced External Products for WooCommerce - Section Settings
 *
 * @version 2.7.0
 * @since   1.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products\Settings
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Settings_Section' ) ) :

	/**
	 * Alg_WC_AEP_Settings_Section class.
	 *
	 * A part of the settings screen. Its fields come through the 2.6.1 filter
	 * `woocommerce_get_settings_alg_wc_advanced_external_products_{id}`.
	 *
	 * @version 2.7.0
	 * @since   1.0.0
	 */
	class Alg_WC_AEP_Settings_Section {

		/**
		 * ID.
		 *
		 * @version 2.5.0
		 * @since   2.5.0
		 *
		 * @var string
		 */
		public $id;

		/**
		 * Description.
		 *
		 * @version 2.5.0
		 * @since   2.5.0
		 *
		 * @var string
		 */
		public $desc;

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   1.0.0
		 */
		public function __construct() {
			add_filter(
				'woocommerce_get_settings_alg_wc_advanced_external_products_' . $this->id,
				array( $this, 'get_settings' ),
				PHP_INT_MAX
			);
		}
	}

endif;

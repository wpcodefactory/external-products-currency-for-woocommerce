<?php
/**
 * Advanced External Products for WooCommerce - CSV Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_CSV' ) ) :

	/**
	 * Alg_WC_AEP_CSV class.
	 *
	 * The shops in the WooCommerce product CSV exporter and importer: "Main shop name" and, per shop, "Shop 1 name",
	 * "Shop 1 link", "Shop 1 button text", "Shop 1 dropdown label", "Shop 1 price", "Shop 1 currency" and "Shop 1
	 * price checked on" (as many shop columns as the product with the most shops). Prices are exported with a dot
	 * ("12.50"). An import goes through the same checks as the Where to buy editor and keeps the 2.6.1 meta in sync.
	 * A file exported by 2.6.1 with "Export custom meta" ("Meta: _alg_wc_aep_product_urls") is read too.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_CSV {

		/**
		 * Column ID (the choice on the export screen) and prefix of the column keys.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const COLUMN = 'alg_wc_aep_shops';

		/**
		 * Column fields and their row keys, in column order.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const FIELDS = array(
			'name'     => 'shop',
			'link'     => 'url',
			'button'   => 'button_text',
			'label'    => 'label',
			'price'    => 'price',
			'currency' => 'currency',
			'checked'  => 'checked',
		);

		/**
		 * Legacy meta key (2.6.1 shop lines).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const LEGACY_META = '_alg_wc_aep_product_urls';

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			// Export.
			add_filter( 'woocommerce_product_export_product_default_columns', array( $this, 'add_export_column' ) );
			add_filter( 'woocommerce_product_export_column_names', array( $this, 'remove_base_column' ) );
			add_filter( 'woocommerce_product_export_row_data', array( $this, 'export_row' ), 10, 3 );

			// Import.
			add_filter( 'woocommerce_csv_product_import_mapping_default_columns', array( $this, 'add_import_default_columns' ) );
			add_filter( 'woocommerce_csv_product_import_mapping_special_columns', array( $this, 'add_import_special_columns' ) );
			add_filter( 'woocommerce_csv_product_import_mapping_options', array( $this, 'add_import_options' ), 10, 2 );
			add_filter( 'woocommerce_product_importer_formatting_callbacks', array( $this, 'set_import_callbacks' ), 10, 2 );
			add_filter( 'woocommerce_product_import_pre_insert_product_object', array( $this, 'import_product' ), 10, 2 );
		}

		/**
		 * Get the column headers: `main` and one format per field (`%d` is the shop number).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param bool $translate False for the English headers (files made in a store in another language).
		 *
		 * @return array
		 */
		public function get_headers( $translate = true ) {
			return array(
				'main'     => ( $translate ? __( 'Main shop name', 'external-products-currency-for-woocommerce' ) : 'Main shop name' ),
				/* translators: %d: Shop number. */
				'name'     => ( $translate ? __( 'Shop %d name', 'external-products-currency-for-woocommerce' ) : 'Shop %d name' ),
				/* translators: %d: Shop number. */
				'link'     => ( $translate ? __( 'Shop %d link', 'external-products-currency-for-woocommerce' ) : 'Shop %d link' ),
				/* translators: %d: Shop number. */
				'button'   => ( $translate ? __( 'Shop %d button text', 'external-products-currency-for-woocommerce' ) : 'Shop %d button text' ),
				/* translators: %d: Shop number. */
				'label'    => ( $translate ? __( 'Shop %d dropdown label', 'external-products-currency-for-woocommerce' ) : 'Shop %d dropdown label' ),
				/* translators: %d: Shop number. */
				'price'    => ( $translate ? __( 'Shop %d price', 'external-products-currency-for-woocommerce' ) : 'Shop %d price' ),
				/* translators: %d: Shop number. */
				'currency' => ( $translate ? __( 'Shop %d currency', 'external-products-currency-for-woocommerce' ) : 'Shop %d currency' ),
				/* translators: %d: Shop number. */
				'checked'  => ( $translate ? __( 'Shop %d price checked on', 'external-products-currency-for-woocommerce' ) : 'Shop %d price checked on' ),
			);
		}

		/**
		 * Add the "Where to buy shops" choice to the export screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $columns Default columns.
		 *
		 * @return array
		 */
		public function add_export_column( $columns ) {
			$columns[ self::COLUMN ] = __( 'Where to buy shops', 'external-products-currency-for-woocommerce' );
			return $columns;
		}

		/**
		 * Remove the choice itself from the file's columns: the shop columns are added per product.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $columns Column names.
		 *
		 * @return array
		 */
		public function remove_base_column( $columns ) {
			if ( is_array( $columns ) ) {
				unset( $columns[ self::COLUMN ] );
			}
			return $columns;
		}

		/**
		 * Get a price for the file: a plain number with a dot.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $price Stored price.
		 *
		 * @return string
		 */
		public function get_export_price( $price ) {
			$price = trim( (string) $price );
			return ( '' === $price ? '' : wc_format_decimal( $price ) );
		}

		/**
		 * Export a product's shops.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array                   $row      Row data.
		 * @param WC_Product              $product  The product.
		 * @param WC_Product_CSV_Exporter $exporter The exporter.
		 *
		 * @return array
		 */
		public function export_row( $row, $product, $exporter ) {
			if (
				! is_array( $row ) ||
				! is_a( $product, 'WC_Product' ) ||
				! is_object( $exporter ) ||
				! method_exists( $exporter, 'is_column_exporting' ) ||
				! $exporter->is_column_exporting( self::COLUMN )
			) {
				return $row;
			}

			$rows = Alg_WC_AEP_Shops::get_rows( $product, 'edit' );
			$main = alg_wc_aep_get_main_shop_name( $product );
			if ( empty( $rows ) && '' === $main ) {
				return $row;
			}

			// Columns for this product's shops (added once, like WooCommerce's attribute columns).
			$headers = $this->get_headers();
			$names   = $exporter->get_column_names();
			$add     = array( self::COLUMN . ':main' => $headers['main'] );
			foreach ( array_keys( $rows ) as $i ) {
				foreach ( array_keys( self::FIELDS ) as $field ) {
					$add[ self::COLUMN . ':' . $field . ( $i + 1 ) ] = sprintf( $headers[ $field ], $i + 1 );
				}
			}
			$missing = array_diff_key( $add, (array) $names );
			if ( ! empty( $missing ) ) {
				$exporter->set_column_names( array_merge( (array) $names, $missing ) );
			}

			$row[ self::COLUMN . ':main' ] = $main;
			foreach ( $rows as $i => $shop ) {
				foreach ( self::FIELDS as $field => $key ) {
					$value = ( isset( $shop[ $key ] ) && is_scalar( $shop[ $key ] ) ? (string) $shop[ $key ] : '' );
					if ( 'price' === $key ) {
						$value = $this->get_export_price( $value );
					}
					$row[ self::COLUMN . ':' . $field . ( $i + 1 ) ] = $value;
				}
			}

			return $row;
		}

		/**
		 * Map "Main shop name" on import (in the store's language and in English).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $columns Header => key.
		 *
		 * @return array
		 */
		public function add_import_default_columns( $columns ) {
			foreach ( array( true, false ) as $translate ) {
				$headers                      = $this->get_headers( $translate );
				$columns[ $headers['main'] ] = self::COLUMN . ':main';
			}
			return $columns;
		}

		/**
		 * Map "Shop 1 name" and the other shop columns on import. "price checked on" goes before "price": the first
		 * match wins.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $columns Header format => key prefix.
		 *
		 * @return array
		 */
		public function add_import_special_columns( $columns ) {
			$order = array( 'checked', 'name', 'link', 'button', 'label', 'price', 'currency' );
			foreach ( array( true, false ) as $translate ) {
				$headers = $this->get_headers( $translate );
				foreach ( $order as $field ) {
					if ( ! isset( $columns[ $headers[ $field ] ] ) ) {
						$columns[ $headers[ $field ] ] = self::COLUMN . ':' . $field;
					}
				}
			}
			return $columns;
		}

		/**
		 * Add the shop fields to the "Map to field" choices of the import screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $options Choices.
		 * @param string $item    The column's key (its number is the shop number).
		 *
		 * @return array
		 */
		public function add_import_options( $options, $item = '' ) {
			$index   = ( preg_match( '/\d+/', (string) $item, $matches ) ? (int) $matches[0] : 1 );
			$headers = $this->get_headers();
			$choices = array( self::COLUMN . ':main' => $headers['main'] );
			foreach ( array_keys( self::FIELDS ) as $field ) {
				$choices[ self::COLUMN . ':' . $field . $index ] = sprintf( $headers[ $field ], $index );
			}
			$options[ self::COLUMN ] = array(
				'name'    => __( 'Where to buy shops', 'external-products-currency-for-woocommerce' ),
				'options' => $choices,
			);
			return $options;
		}

		/**
		 * Keep links as they are in the file (WooCommerce's default cleaning drops `%20` and the like); the import
		 * checks them like the editor does.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $callbacks Formatting callbacks, one per column.
		 * @param object $importer  The importer.
		 *
		 * @return array
		 */
		public function set_import_callbacks( $callbacks, $importer ) {
			if ( ! is_array( $callbacks ) || ! is_object( $importer ) || ! method_exists( $importer, 'get_mapped_keys' ) ) {
				return $callbacks;
			}
			foreach ( (array) $importer->get_mapped_keys() as $index => $key ) {
				if ( ! is_string( $key ) || ! array_key_exists( $index, $callbacks ) ) {
					continue;
				}
				if ( preg_match( '/^' . self::COLUMN . ':link\d+$/', $key ) ) {
					$callbacks[ $index ] = array( $this, 'parse_link' );
				} elseif ( 0 === strpos( $key, self::COLUMN . ':' ) ) {
					$callbacks[ $index ] = array( $this, 'parse_text' );
				} elseif ( 'meta:' . self::LEGACY_META === $key ) {
					$callbacks[ $index ] = array( $this, 'parse_legacy_text' );
				}
			}
			return $callbacks;
		}

		/**
		 * Undo the export's protection of a cell against spreadsheet formulas: "'=..." back to "=...".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $value Value.
		 *
		 * @return string
		 */
		public function unescape( $value ) {
			$value = (string) $value;
			if ( "'" === substr( $value, 0, 1 ) && in_array( substr( $value, 1, 1 ), array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
				$value = substr( $value, 1 );
			}
			return $value;
		}

		/**
		 * Parse a link from the file (checked later, with the row).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $value Value.
		 *
		 * @return string
		 */
		public function parse_link( $value ) {
			return trim( $this->unescape( $value ) );
		}

		/**
		 * Parse a shop text from the file (checked later, with the row).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $value Value.
		 *
		 * @return string
		 */
		public function parse_text( $value ) {
			return wc_clean( $this->unescape( $value ) );
		}

		/**
		 * Parse the 2.6.1 shop lines from the file: tags removed, line breaks and `&` in links kept (checked later, with
		 * the rows).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $value Value.
		 *
		 * @return string
		 */
		public function parse_legacy_text( $value ) {
			return trim( wp_strip_all_tags( $this->unescape( $value ) ) );
		}

		/**
		 * Import a product's shops (before WooCommerce saves it).
		 *
		 * Shop columns in the file replace the product's shops (empty columns remove them). Without shop columns, a
		 * "Meta: _alg_wc_aep_product_urls" column (2.6.1) is read as the shop list. "Main shop name" sets the main shop's
		 * name.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 * @param array      $data    Imported data.
		 *
		 * @return WC_Product
		 */
		public function import_product( $product, $data ) {
			if ( ! is_a( $product, 'WC_Product' ) || ! is_array( $data ) ) {
				return $product;
			}

			$raw = array();
			$has = false;
			foreach ( $data as $key => $value ) {
				if ( is_string( $key ) && preg_match( '/^' . self::COLUMN . ':(' . implode( '|', array_keys( self::FIELDS ) ) . ')(\d+)$/', $key, $matches ) ) {
					$has = true;
					$raw[ (int) $matches[2] ][ self::FIELDS[ $matches[1] ] ] = ( is_scalar( $value ) ? (string) $value : '' );
				}
			}

			if ( $has ) {
				ksort( $raw );
				Alg_WC_AEP_Shops::set_rows( $product, Alg_WC_AEP_Shops::sanitize_rows( Alg_WC_AEP_Shops::to_raw_rows( array_values( $raw ) ) ) );
			} elseif ( $this->has_legacy_meta( $data ) ) {
				// The 2.6.1 lines were set by WooCommerce: read them with the stored names and prices, check them and save
				// both metas.
				$rows = Alg_WC_AEP_Shops::get_rows( $product, 'edit' );
				Alg_WC_AEP_Shops::set_rows( $product, Alg_WC_AEP_Shops::sanitize_rows( Alg_WC_AEP_Shops::to_raw_rows( $rows ) ) );
			}

			if ( array_key_exists( self::COLUMN . ':main', $data ) ) {
				$this->import_main_shop_name( $product, $data[ self::COLUMN . ':main' ] );
			}

			return $product;
		}

		/**
		 * Does the imported data have the 2.6.1 shop lines (a "Meta: _alg_wc_aep_product_urls" column).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $data Imported data.
		 *
		 * @return bool
		 */
		public function has_legacy_meta( $data ) {
			if ( empty( $data['meta_data'] ) || ! is_array( $data['meta_data'] ) ) {
				return false;
			}
			foreach ( $data['meta_data'] as $meta ) {
				if ( isset( $meta['key'] ) && self::LEGACY_META === $meta['key'] ) {
					return true;
				}
			}
			return false;
		}

		/**
		 * Import the main shop's name, as the editor saves it: the same name changes nothing; another name is stored and
		 * the dropdown's default label (Pro, 2.6.1), when the product has one, follows it; an empty name removes both.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 * @param string     $value   Name from the file.
		 */
		public function import_main_shop_name( $product, $value ) {
			$name = Alg_WC_AEP_Shops::clean_text( is_scalar( $value ) ? (string) $value : '' );
			if ( alg_wc_aep_get_main_shop_name( $product ) === $name ) {
				return;
			}
			$label = trim( (string) $product->get_meta( '_alg_wc_aep_product_urls_default_label' ) );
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
	}

endif;

return new Alg_WC_AEP_CSV();

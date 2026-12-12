<?php
/**
 * Advanced External Products for WooCommerce - Shops Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Shops' ) ) :

	/**
	 * Alg_WC_AEP_Shops class.
	 *
	 * A product's extra shops ("Where to buy") as rows: `shop` (shop name), `url`, `button_text`, `label` (dropdown
	 * label), `price`, `currency` and `checked` (the date the price was checked, Y-m-d). Every value is a string, empty
	 * when not set. The main shop stays WooCommerce's own Product URL and Button text.
	 *
	 * Storage: `_alg_wc_aep_shops` holds the rows and a hash of the legacy text written with them. The legacy meta
	 * `_alg_wc_aep_product_urls` (one `url|button text|label` line per shop, the format of 2.6.1 and imports) is written
	 * from the rows on every save, so a downgrade shows the same buttons. When the legacy text was changed by something
	 * else (an import, another plugin, WP-CLI), the legacy text wins: the rows are read from it again, and rows with the
	 * same link keep their shop name, price, currency and date.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Shops {

		/**
		 * Rows meta key.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const META = '_alg_wc_aep_shops';

		/**
		 * Legacy meta key (2.6.1 format).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const LEGACY_META = '_alg_wc_aep_product_urls';

		/**
		 * Row keys, in order.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const KEYS = array( 'shop', 'url', 'button_text', 'label', 'price', 'currency', 'checked' );

		/**
		 * Get rows.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|int $product The product.
		 * @param string         $context "view" (filtered, what shoppers see) or "edit" (as stored, for the editor).
		 *
		 * @return array
		 */
		public static function get_rows( $product, $context = 'view' ) {
			$product = self::get_product( $product );
			if ( ! $product ) {
				return array();
			}

			$legacy = $product->get_meta( self::LEGACY_META );
			$legacy = ( is_string( $legacy ) ? $legacy : '' );
			$stored = self::get_stored( $product );

			if ( null === $stored ) {
				$rows = self::parse_legacy( $legacy );
			} elseif ( hash_equals( $stored['legacy_hash'], self::get_legacy_hash( $legacy ) ) ) {
				$rows = self::filter_rows( $stored['rows'] );
			} else {
				// Changed outside the editor: the legacy text wins.
				$rows = self::merge_rows( self::parse_legacy( $legacy ), $stored['rows'] );
			}

			if ( 'view' === $context ) {
				/**
				 * Filters a product's extra shops before shoppers see them.
				 *
				 * @since 2.7.0
				 *
				 * @param array      $rows    Rows: shop, url, button_text, label, price, currency, checked.
				 * @param WC_Product $product The product.
				 */
				$rows = apply_filters( 'alg_wc_aep_shops', $rows, $product );
			}

			return ( is_array( $rows ) ? array_values( $rows ) : array() );
		}

		/**
		 * Get product.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|int $product The product or its ID.
		 *
		 * @return WC_Product|false
		 */
		public static function get_product( $product ) {
			if ( is_a( $product, 'WC_Product' ) ) {
				return $product;
			}
			if ( is_numeric( $product ) && $product > 0 ) {
				return wc_get_product( (int) $product );
			}
			return false;
		}

		/**
		 * Get stored data: the rows meta when it is valid, else `null`.
		 *
		 * Arrays as saved by the editor; a JSON string (an import of the meta) is read too.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 *
		 * @return array|null
		 */
		public static function get_stored( $product ) {
			$data = $product->get_meta( self::META );
			if ( is_string( $data ) && '' !== $data ) {
				$data = json_decode( $data, true );
			}

			if (
				! is_array( $data ) ||
				! isset( $data['rows'], $data['legacy_hash'] ) ||
				! is_array( $data['rows'] ) ||
				! is_string( $data['legacy_hash'] )
			) {
				return null;
			}

			return $data;
		}

		/**
		 * Parse the legacy text: one line per shop, `url`, `url|button text` or `url|button text|label`.
		 *
		 * Same rules as 2.7.0 always read it: lines split on any line break, empty lines and lines without an `http` or
		 * `https` link skipped.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $text The legacy text.
		 *
		 * @return array Rows.
		 */
		public static function parse_legacy( $text ) {
			if ( ! is_string( $text ) || '' === trim( $text ) ) {
				return array();
			}

			$rows = array();
			foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
				$parts = array_map( 'trim', explode( '|', $line ) );
				$url   = alg_wc_aep_get_shop_url( $parts[0] );
				if ( '' === $url ) {
					continue;
				}
				$rows[] = self::get_row(
					array(
						'url'         => $url,
						'button_text' => ( isset( $parts[1] ) ? $parts[1] : '' ),
						'label'       => ( isset( $parts[2] ) ? $parts[2] : '' ),
					)
				);
			}

			return $rows;
		}

		/**
		 * Get a full row: every key, string values. Extra keys (added by extensions) are kept after the known ones.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $row The row.
		 *
		 * @return array
		 */
		public static function get_row( $row ) {
			$row = ( is_array( $row ) ? $row : array() );
			$res = array();
			foreach ( self::KEYS as $key ) {
				$res[ $key ] = ( isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? (string) $row[ $key ] : '' );
			}
			foreach ( $row as $key => $value ) {
				if ( is_string( $key ) && ! array_key_exists( $key, $res ) ) {
					$res[ $key ] = $value;
				}
			}
			return $res;
		}

		/**
		 * Filter stored rows: full rows with a usable link only.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $rows Stored rows.
		 *
		 * @return array
		 */
		public static function filter_rows( $rows ) {
			$res = array();
			foreach ( (array) $rows as $row ) {
				$row = self::get_row( $row );
				if ( '' === alg_wc_aep_get_shop_url( $row['url'] ) ) {
					continue;
				}
				$res[] = $row;
			}
			return $res;
		}

		/**
		 * Merge rows: rows read from the legacy text keep the shop name, price, currency and date of the stored row with
		 * the same link.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $legacy_rows Rows from the legacy text.
		 * @param array $stored_rows Stored rows.
		 *
		 * @return array
		 */
		public static function merge_rows( $legacy_rows, $stored_rows ) {
			$stored = array_values( self::filter_rows( $stored_rows ) );
			$used   = array();
			foreach ( $legacy_rows as $i => $row ) {
				foreach ( $stored as $j => $old ) {
					if ( isset( $used[ $j ] ) || $old['url'] !== $row['url'] ) {
						continue;
					}
					$used[ $j ] = true;
					foreach ( array( 'shop', 'price', 'currency', 'checked' ) as $key ) {
						$legacy_rows[ $i ][ $key ] = $old[ $key ];
					}
					break;
				}
			}
			return $legacy_rows;
		}

		/**
		 * Get legacy hash: line breaks, spaces around lines and empty lines do not count as a change.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $text The legacy text.
		 *
		 * @return string
		 */
		public static function get_legacy_hash( $text ) {
			$lines = array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) $text ) ), 'strlen' );
			return md5( implode( "\n", $lines ) );
		}

		/**
		 * Build the legacy text from rows: `url|button text|label` lines, CRLF as the product form saves textareas.
		 *
		 * The button text is the one shoppers see (the default "Buy at ..." when the row has none) and the label falls
		 * back to the shop name, so 2.6.1 shows the same buttons. A `|` inside a value can not be stored in this format:
		 * it becomes `%7C` in links and `/` in texts.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $rows Rows.
		 *
		 * @return string
		 */
		public static function build_legacy( $rows ) {
			$lines = array();
			foreach ( $rows as $row ) {
				$row   = self::get_row( $row );
				$text  = self::get_base_button_text( $row );
				$label = ( '' !== $row['label'] ? $row['label'] : $row['shop'] );
				$line  = str_replace( '|', '%7C', $row['url'] ) . '|' . str_replace( '|', '/', $text );
				if ( '' !== $label ) {
					$line .= '|' . str_replace( '|', '/', $label );
				}
				$lines[] = $line;
			}
			return implode( "\r\n", $lines );
		}

		/**
		 * Set rows on a product (saved with the product): both metas, or neither when there are no rows.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 * @param array      $rows    Clean rows (see `sanitize_rows()`).
		 */
		public static function set_rows( $product, $rows ) {
			$rows = array_values( array_map( array( __CLASS__, 'get_row' ), (array) $rows ) );

			if ( empty( $rows ) ) {
				$product->delete_meta_data( self::LEGACY_META );
				$product->delete_meta_data( self::META );
				return;
			}

			$legacy = self::build_legacy( $rows );
			$product->update_meta_data( self::LEGACY_META, $legacy );
			$product->update_meta_data(
				self::META,
				array(
					'version'     => 1,
					'legacy_hash' => self::get_legacy_hash( $legacy ),
					'rows'        => $rows,
				)
			);
		}

		/**
		 * Sanitize rows sent by the editor (unslashed). Rows without anything typed are dropped; rows without a usable
		 * link are dropped and listed in `$skipped`.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $raw_rows Raw rows.
		 * @param array $skipped  Filled with the dropped rows: `reason` ("no_link" or "bad_link") and `link`.
		 *
		 * @return array Clean rows.
		 */
		public static function sanitize_rows( $raw_rows, &$skipped = array() ) {
			$skipped = array();
			$rows    = array();
			foreach ( (array) $raw_rows as $raw ) {
				if ( ! is_array( $raw ) ) {
					continue;
				}
				$row = self::sanitize_row( $raw );
				if ( is_wp_error( $row ) ) {
					if ( 'empty' !== $row->get_error_code() ) {
						$skipped[] = array(
							'reason' => $row->get_error_code(),
							'link'   => sanitize_text_field( isset( $raw['url'] ) && is_scalar( $raw['url'] ) ? (string) $raw['url'] : '' ),
							'shop'   => sanitize_text_field( isset( $raw['shop'] ) && is_scalar( $raw['shop'] ) ? (string) $raw['shop'] : '' ),
						);
					}
					continue;
				}
				$rows[] = $row;
			}
			return $rows;
		}

		/**
		 * Get rows ready for `sanitize_rows()` again: stored prices ("1.500", a dot as the decimal separator) get the
		 * store's decimal separator, so they are read as 1.5 and not 1500. Used when stored rows (or rows from a CSV
		 * file, where prices have a dot) are checked again.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $rows Rows.
		 *
		 * @return array
		 */
		public static function to_raw_rows( $rows ) {
			$decimal = wc_get_price_decimal_separator();
			foreach ( (array) $rows as $i => $row ) {
				if ( ! is_array( $row ) || ! isset( $row['price'] ) || ! is_scalar( $row['price'] ) ) {
					continue;
				}
				$price = trim( (string) $row['price'] );
				if ( '.' !== $decimal && preg_match( '/^\d+\.\d+$/', $price ) ) {
					$rows[ $i ]['price'] = str_replace( '.', $decimal, $price );
				}
			}
			return (array) $rows;
		}

		/**
		 * Sanitize one row.
		 *
		 * The editor shows an old dropdown label (2.6.1 `url|text|label`) in the "Shop name" field when the row has no
		 * shop name, and posts the stored shop name as `shop_was`. A name left as shown keeps the row as stored (the
		 * dropdown shows the same label); a changed name becomes the shop name and replaces the label, so the dropdown
		 * follows it.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $raw Raw row (unslashed).
		 *
		 * @return array|WP_Error The clean row, or an error: "empty" (nothing typed), "no_link", "bad_link".
		 */
		public static function sanitize_row( $raw ) {
			$value = function ( $key ) use ( $raw ) {
				return ( isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : '' );
			};

			$row = array(
				'shop'        => self::clean_text( $value( 'shop' ) ),
				'url'         => self::clean_url( $value( 'url' ) ),
				'button_text' => self::clean_text( $value( 'button_text' ) ),
				'label'       => self::clean_text( $value( 'label' ) ),
				'price'       => self::clean_price( $value( 'price' ) ),
				'currency'    => self::clean_currency( $value( 'currency' ) ),
				'checked'     => self::clean_date( $value( 'checked' ) ),
			);

			if ( isset( $raw['shop_was'] ) && is_scalar( $raw['shop_was'] ) ) {
				$was   = self::clean_text( $value( 'shop_was' ) );
				$shown = ( '' !== $was ? $was : $row['label'] );
				if ( $row['shop'] === $shown ) {
					$row['shop'] = $was;
				} else {
					$row['label'] = '';
				}
			}

			if ( '' === $row['url'] ) {
				if ( '' !== trim( $value( 'url' ) ) ) {
					return new WP_Error( 'bad_link' );
				}
				$typed = trim( $value( 'shop' ) . $value( 'button_text' ) . $value( 'price' ) );
				return new WP_Error( '' === $typed ? 'empty' : 'no_link' );
			}

			/**
			 * Filters a shop row saved by the editor. Extensions add their own keys here.
			 *
			 * @since 2.7.0
			 *
			 * @param array $row Clean row.
			 * @param array $raw Raw row (unslashed).
			 */
			return self::get_row( apply_filters( 'alg_wc_aep_sanitize_shop_row', $row, $raw ) );
		}

		/**
		 * Clean text: one line, no tags, no `\` (meta arrays lose it on save).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $text Text.
		 *
		 * @return string
		 */
		public static function clean_text( $text ) {
			return sanitize_text_field( str_replace( '\\', '', (string) $text ) );
		}

		/**
		 * Clean a link typed in the editor: `http` or `https` with a full domain. A link without a scheme gets
		 * `https://`; `javascript:`, `ftp:`, relative links and the like are refused.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url The link.
		 *
		 * @return string The clean link, or an empty string.
		 */
		public static function clean_url( $url ) {
			$url = trim( (string) $url );
			if ( '' === $url ) {
				return '';
			}

			if ( 0 === strpos( $url, '//' ) ) {
				$url = 'https:' . $url;
			} elseif ( ! preg_match( '#^[a-z][a-z0-9+.\-]*://#i', $url ) ) {
				if ( '/' === $url[0] || preg_match( '#^[a-z][a-z0-9+.\-]*:(?!\d)#i', $url ) ) {
					// Relative link, or a scheme such as javascript: or mailto: (a port like example.test:8080 is fine).
					return '';
				}
				$url = 'https://' . $url;
			}

			$url = alg_wc_aep_get_shop_url( $url );
			if ( '' === $url ) {
				return '';
			}

			$host = (string) wp_parse_url( $url, PHP_URL_HOST );
			if (
				false === strpos( $host, '.' ) ||
				preg_match( '/[%\s<>"\'\\\\]/', $host ) ||
				'.' === substr( $host, 0, 1 ) ||
				'.' === substr( $host, -1 )
			) {
				return '';
			}

			return $url;
		}

		/**
		 * Clean a price: "389,00", "389.00", "1.234,56", "1,234.56", "1 234,56 €" all work. Negative prices are refused.
		 *
		 * A single `,` or `.` is the decimal separator when it is the store's, or when it is not followed by exactly
		 * three digits; otherwise it separates thousands.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $price The price.
		 *
		 * @return string A decimal number with a dot, or an empty string.
		 */
		public static function clean_price( $price ) {
			$price = (string) $price;
			if ( false !== strpos( $price, '-' ) ) {
				return '';
			}
			$price = preg_replace( '/[^0-9.,]/', '', $price );
			if ( '' === $price || ! preg_match( '/\d/', $price ) ) {
				return '';
			}

			$last_comma = strrpos( $price, ',' );
			$last_dot   = strrpos( $price, '.' );
			$decimal    = '';
			if ( false !== $last_comma && false !== $last_dot ) {
				$decimal = ( $last_comma > $last_dot ? ',' : '.' );
			} elseif ( false !== $last_comma || false !== $last_dot ) {
				$sep = ( false !== $last_comma ? ',' : '.' );
				$pos = ( false !== $last_comma ? $last_comma : $last_dot );
				if (
					1 === substr_count( $price, $sep ) &&
					( wc_get_price_decimal_separator() === $sep || 3 !== strlen( $price ) - $pos - 1 )
				) {
					$decimal = $sep;
				}
			}

			if ( '' !== $decimal ) {
				$pos      = strrpos( $price, $decimal );
				$integer  = substr( $price, 0, $pos );
				$fraction = preg_replace( '/\D/', '', substr( $price, $pos + 1 ) );
			} else {
				$integer  = $price;
				$fraction = '';
			}
			$integer = ltrim( preg_replace( '/\D/', '', $integer ), '0' );
			$integer = ( '' === $integer ? '0' : $integer );

			return wc_format_decimal( $integer . ( '' !== $fraction ? '.' . $fraction : '' ) );
		}

		/**
		 * Clean a currency: a WooCommerce currency code, else an empty string (the product's currency).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $currency Currency code.
		 *
		 * @return string
		 */
		public static function clean_currency( $currency ) {
			$currency = strtoupper( trim( (string) $currency ) );
			return ( '' !== $currency && array_key_exists( $currency, get_woocommerce_currencies() ) ? $currency : '' );
		}

		/**
		 * Clean a date: Y-m-d, else an empty string.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $date Date.
		 *
		 * @return string
		 */
		public static function clean_date( $date ) {
			$date = trim( (string) $date );
			$time = DateTime::createFromFormat( '!Y-m-d', $date );
			return ( $time && $time->format( 'Y-m-d' ) === $date ? $date : '' );
		}

		/**
		 * Get a row from the data `get_urls()` returns (`url`, `txt`, `label` and, since 2.7.0, the row keys).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $data URL data.
		 *
		 * @return array
		 */
		public static function get_row_from_url_data( $data ) {
			$data = ( is_array( $data ) ? $data : array() );
			if ( ! isset( $data['button_text'] ) ) {
				$data['button_text'] = ( isset( $data['txt'] ) && false !== $data['txt'] ? $data['txt'] : '' );
			}
			if ( isset( $data['label'] ) && false === $data['label'] ) {
				$data['label'] = '';
			}
			return self::get_row( $data );
		}

		/**
		 * Get URL data (the shape `get_urls()` returns): `url`, `txt` and `label` (`false` when empty), then the row.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $row The row.
		 *
		 * @return array
		 */
		public static function get_url_data( $row ) {
			$row  = self::get_row( $row );
			$data = array(
				'url'   => $row['url'],
				'txt'   => ( '' !== $row['button_text'] ? $row['button_text'] : false ),
				'label' => ( '' !== $row['label'] ? $row['label'] : false ),
			);
			foreach ( $row as $key => $value ) {
				if ( ! array_key_exists( $key, $data ) ) {
					$data[ $key ] = $value;
				}
			}
			return $data;
		}

		/**
		 * Get base button text (without the price): the row's own text, else "Buy at {shop}", else "Buy at {domain}".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $row The row.
		 *
		 * @return string
		 */
		public static function get_base_button_text( $row ) {
			if ( '' !== $row['button_text'] ) {
				return $row['button_text'];
			}
			if ( '' !== $row['shop'] ) {
				return sprintf(
					/* translators: %s: Shop name or domain, e.g. Summit Outfitters. */
					__( 'Buy at %s', 'external-products-currency-for-woocommerce' ),
					$row['shop']
				);
			}
			return alg_wc_aep_get_default_button_text( $row['url'] );
		}

		/**
		 * Get button text: what a shop's button says.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array           $row     The row.
		 * @param WC_Product|null $product The product (for its currency).
		 * @param string          $context "button" (buttons: the price follows the text), "select" (the dropdown's
		 *                                 button: no price, the option shows it) or "list" (List with prices: no
		 *                                 price, the list shows it).
		 *
		 * @return string
		 */
		public static function get_button_text( $row, $product = null, $context = 'button' ) {
			$row  = self::get_row( $row );
			$text = self::get_base_button_text( $row );
			if ( 'button' === $context ) {
				$text = self::add_price( $text, $row, $product );
			}

			/**
			 * Filters the text of a shop's button.
			 *
			 * @since 2.7.0
			 *
			 * @param string          $text    Button text.
			 * @param array           $row     The row.
			 * @param WC_Product|null $product The product.
			 * @param string          $context "button", "select" or "list".
			 */
			return apply_filters( 'alg_wc_aep_shop_button_text', $text, $row, $product, $context );
		}

		/**
		 * Get option label: a shop's name in the dropdown, with its price and the date the price was checked.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array           $row      The row.
		 * @param WC_Product|null $product  The product (for its currency).
		 * @param string          $fallback Used when the row has neither label nor shop name.
		 *
		 * @return string
		 */
		public static function get_option_label( $row, $product = null, $fallback = '' ) {
			$row   = self::get_row( $row );
			$label = ( '' !== $row['label'] ? $row['label'] : ( '' !== $row['shop'] ? $row['shop'] : $fallback ) );

			/**
			 * Filters a shop's label in the dropdown.
			 *
			 * @since 2.7.0
			 *
			 * @param string          $label   Label with the price (and the date it was checked).
			 * @param array           $row     The row.
			 * @param WC_Product|null $product The product.
			 */
			return apply_filters( 'alg_wc_aep_shop_option_label', self::add_price( $label, $row, $product, true ), $row, $product );
		}

		/**
		 * Add price: "Buy at Summit Outfitters (389,00 $)" when the row has a price; with the date the price was
		 * checked when asked: "Summit Outfitters (389,00 $, checked on 3 Dec 2026)".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string          $text      Text.
		 * @param array           $row       The row.
		 * @param WC_Product|null $product   The product.
		 * @param bool            $with_date Add the "checked on" date when the row has one.
		 *
		 * @return string
		 */
		public static function add_price( $text, $row, $product = null, $with_date = false ) {
			$price = self::get_price_text( $row, $product );
			if ( '' === $price ) {
				return $text;
			}
			$date = ( $with_date ? self::clean_date( self::get_row( $row )['checked'] ) : '' );
			if ( '' !== $date ) {
				return sprintf(
					/* translators: 1: Shop name, e.g. "Summit Outfitters". 2: Price at that shop, e.g. "389,00 $". 3: Date the price was checked, e.g. 3 Dec 2026. */
					__( '%1$s (%2$s, checked on %3$s)', 'external-products-currency-for-woocommerce' ),
					$text,
					$price,
					self::format_date( $date )
				);
			}
			return sprintf(
				/* translators: 1: Button text or shop name, e.g. "Buy at Summit Outfitters". 2: Price at that shop, e.g. "389,00 $". */
				__( '%1$s (%2$s)', 'external-products-currency-for-woocommerce' ),
				$text,
				$price
			);
		}

		/**
		 * Get currency: the row's own, else the product's (the partner currency set for it, else the store currency).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array           $row     The row.
		 * @param WC_Product|null $product The product.
		 *
		 * @return string
		 */
		public static function get_currency( $row, $product = null ) {
			return ( '' !== $row['currency'] ? $row['currency'] : self::get_product_currency( $product ) );
		}

		/**
		 * Get product currency: the partner currency set for the product (Currency section), else the store currency.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|null $product The product.
		 *
		 * @return string
		 */
		public static function get_product_currency( $product = null ) {
			$module = ( function_exists( 'alg_wc_advanced_external_products' ) ? ( alg_wc_advanced_external_products()->core->modules['currency'] ?? null ) : null );
			if ( is_a( $product, 'WC_Product' ) && is_object( $module ) && method_exists( $module, 'get_product_currency' ) ) {
				$currency = $module->get_product_currency( $product );
				if ( is_string( $currency ) && '' !== $currency ) {
					return $currency;
				}
			}
			return (string) get_option( 'woocommerce_currency' );
		}

		/**
		 * Get price HTML: the shop's price as typed, in its currency (never converted).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array           $row     The row.
		 * @param WC_Product|null $product The product.
		 *
		 * @return string HTML, or an empty string when the row has no price.
		 */
		public static function get_price_html( $row, $product = null ) {
			$row = self::get_row( $row );
			if ( '' === $row['price'] ) {
				return '';
			}
			return wc_price( $row['price'], array( 'currency' => self::get_currency( $row, $product ) ) );
		}

		/**
		 * Get price text: the price as plain text, e.g. "389,00 $".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array           $row     The row.
		 * @param WC_Product|null $product The product.
		 *
		 * @return string
		 */
		public static function get_price_text( $row, $product = null ) {
			$html = self::get_price_html( $row, $product );
			if ( '' === $html ) {
				return '';
			}
			return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
		}

		/**
		 * Get checked text: "Price checked on 3 Dec 2026" when the row has a price and a date.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $row The row.
		 *
		 * @return string
		 */
		public static function get_checked_text( $row ) {
			$row = self::get_row( $row );
			if ( '' === $row['price'] || '' === self::clean_date( $row['checked'] ) ) {
				return '';
			}
			return sprintf(
				/* translators: %s: Date, e.g. 3 Dec 2026. */
				__( 'Price checked on %s', 'external-products-currency-for-woocommerce' ),
				self::format_date( $row['checked'] )
			);
		}

		/**
		 * Get checked HTML: the checked text as a small line, shown under a shop's button.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $row The row (or the data `get_urls()` returns).
		 *
		 * @return string
		 */
		public static function get_checked_html( $row ) {
			$text = self::get_checked_text( self::get_row_from_url_data( $row ) );
			return ( '' === $text ? '' : '<p class="alg-wc-aep-shop-checked"><small>' . esc_html( $text ) . '</small></p>' );
		}

		/**
		 * Get date format for the checked date.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public static function get_date_format() {
			/* translators: Date format for the date a shop's price was checked, e.g. 3 Dec 2026. See https://www.php.net/manual/datetime.format.php */
			return _x( 'j M Y', 'price checked date format', 'external-products-currency-for-woocommerce' );
		}

		/**
		 * Format a Y-m-d date for shoppers.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $date Date, Y-m-d.
		 *
		 * @return string
		 */
		public static function format_date( $date ) {
			$time = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
			return ( $time ? wp_date( self::get_date_format(), $time->getTimestamp(), wp_timezone() ) : '' );
		}

		/**
		 * Is Amazon URL: amazon.* domains (any country) and Amazon short links.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url The link.
		 *
		 * @return bool
		 */
		public static function is_amazon_url( $url ) {
			$host = alg_wc_aep_get_shop_domain( $url );
			if ( '' === $host ) {
				return false;
			}
			return (
				in_array( $host, array( 'amzn.to', 'amzn.eu', 'amzn.asia', 'amzn.com', 'a.co' ), true ) ||
				1 === preg_match( '/(^|\.)amazon\./', $host )
			);
		}

		/**
		 * Needs Amazon note: an Amazon link with a typed price (Amazon allows prices only from its own feed).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $row The row.
		 *
		 * @return bool
		 */
		public static function needs_amazon_note( $row ) {
			$row = self::get_row( $row );
			return ( '' !== $row['price'] && self::is_amazon_url( $row['url'] ) );
		}

		/**
		 * Get link problem of a link as typed in the editor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url The link as typed.
		 *
		 * @return string "" (fine), "empty", "scheme" (missing or not http/https) or "link" (not a full address).
		 */
		public static function get_link_problem( $url ) {
			$url = trim( (string) $url );
			if ( '' === $url ) {
				return 'empty';
			}
			if ( ! preg_match( '#^https?://#i', $url ) ) {
				return 'scheme';
			}
			return ( '' === self::clean_url( $url ) ? 'link' : '' );
		}
	}

endif;

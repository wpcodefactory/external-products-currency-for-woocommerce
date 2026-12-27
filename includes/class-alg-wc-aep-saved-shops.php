<?php
/**
 * Advanced External Products for WooCommerce - Saved Shops Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Saved_Shops' ) ) :

	/**
	 * Alg_WC_AEP_Saved_Shops class.
	 *
	 * Saved shops: the shops a merchant links to often, each with its website (domain), an optional tracking tag
	 * (`tag_name=tag_value`), currency and button text. Stored in the `alg_wc_external_products_saved_shops` option,
	 * keyed by domain.
	 *
	 * In the Where to buy editor, a link pasted for a saved shop's website gets the shop's name and the tag (in the
	 * browser, see `assets/js/alg-wc-aep-saved-shops.js`). Product links are never changed silently: when a saved shop's
	 * tag changes, the Saved shops screen counts the products whose links still carry another tag and offers to update
	 * them, one tag at a time, after a review step (nonce and `manage_woocommerce`). Links without the tag are left alone.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Saved_Shops {

		/**
		 * Option.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const OPTION = 'alg_wc_external_products_saved_shops';

		/**
		 * Admin page slug (under Products).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const PAGE = 'alg-wc-aep-saved-shops';

		/**
		 * Action (admin-post) and nonce action: save a shop.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const SAVE = 'alg_wc_aep_save_saved_shop';

		/**
		 * Action (admin-post) and nonce action: delete a shop.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const DELETE = 'alg_wc_aep_delete_saved_shop';

		/**
		 * Action (admin-post) and nonce action: update the tag on product links.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const UPDATE = 'alg_wc_aep_update_saved_shop_links';

		/**
		 * Capability for the screen and its actions.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const CAP = 'manage_woocommerce';

		/**
		 * Most products listed on the review screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const LIST_MAX = 50;

		/**
		 * Product links (cached per request).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @var array|null
		 */
		protected static $links = null;

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			if ( is_admin() ) {
				add_action( 'admin_menu', array( $this, 'add_page' ) );
				add_action( 'admin_post_' . self::SAVE, array( $this, 'save_shop' ) );
				add_action( 'admin_post_' . self::DELETE, array( $this, 'delete_shop' ) );
				add_action( 'admin_post_' . self::UPDATE, array( $this, 'update_links' ) );
				add_action( 'alg_wc_aep_where_to_buy_editor_after_rows', array( $this, 'render_editor_data' ), 10, 2 );
				add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_editor' ) );
			}
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Data.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get the saved shops, by domain, sorted by name.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array
		 */
		public static function get_shops() {
			$res = array();
			foreach ( (array) get_option( self::OPTION, array() ) as $raw ) {
				$shop = self::clean_shop( $raw );
				if ( ! is_wp_error( $shop ) ) {
					$res[ $shop['domain'] ] = $shop;
				}
			}
			uasort(
				$res,
				function ( $a, $b ) {
					return strcasecmp( $a['name'], $b['name'] );
				}
			);
			return $res;
		}

		/**
		 * Get the saved shop of a link or domain.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url A link, or a domain.
		 *
		 * @return array|null
		 */
		public static function get_shop( $url ) {
			$domain = self::normalize_domain( $url );
			$shops  = self::get_shops();
			return ( '' !== $domain && isset( $shops[ $domain ] ) ? $shops[ $domain ] : null );
		}

		/**
		 * Save the shops.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $shops Clean shops.
		 */
		public static function set_shops( $shops ) {
			$shops = array_values( (array) $shops );
			if ( empty( $shops ) ) {
				delete_option( self::OPTION );
				return;
			}
			if ( false === get_option( self::OPTION, false ) ) {
				add_option( self::OPTION, $shops, '', false );
			} else {
				update_option( self::OPTION, $shops, false );
			}
		}

		/**
		 * Normalize a domain: "https://www.Shop.example.test/item?x=1" and "shop.example.test" give "shop.example.test".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $text A link or a domain.
		 *
		 * @return string The domain, or an empty string when it is not a usable domain.
		 */
		public static function normalize_domain( $text ) {
			$text = strtolower( trim( (string) $text ) );
			if ( '' === $text ) {
				return '';
			}
			if ( false !== strpos( $text, '://' ) ) {
				$host = wp_parse_url( $text, PHP_URL_HOST );
				$text = ( is_string( $host ) ? $host : '' );
			} else {
				$text = preg_replace( '#^//#', '', $text );
				$text = preg_split( '#[/?\#:]#', $text )[0];
			}
			if ( 0 === strpos( $text, 'www.' ) ) {
				$text = substr( $text, 4 );
			}
			if (
				false === strpos( $text, '.' ) ||
				! preg_match( '/^[a-z0-9.-]+$/', $text ) ||
				'.' === substr( $text, 0, 1 ) ||
				'.' === substr( $text, -1 )
			) {
				return '';
			}
			return $text;
		}

		/**
		 * Clean a tag name: the name of a link parameter, e.g. "tag" or "ref".
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $name Tag name.
		 *
		 * @return string
		 */
		public static function clean_tag_name( $name ) {
			return preg_replace( '/[^A-Za-z0-9_.\-\[\]]/', '', trim( (string) $name ) );
		}

		/**
		 * Clean a tag value: one line, no spaces and no characters that end a link parameter.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $value Tag value.
		 *
		 * @return string
		 */
		public static function clean_tag_value( $value ) {
			return preg_replace( '/[\s&#?=<>"\'\\\\]/', '', sanitize_text_field( (string) $value ) );
		}

		/**
		 * Clean a shop.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $raw Raw shop (unslashed).
		 *
		 * @return array|WP_Error The clean shop, or an error: "no_name", "no_domain", "tag" (a tag name without a value,
		 *                        or the other way round).
		 */
		public static function clean_shop( $raw ) {
			$raw   = ( is_array( $raw ) ? $raw : array() );
			$value = function ( $key ) use ( $raw ) {
				return ( isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? (string) $raw[ $key ] : '' );
			};
			$shop  = array(
				'name'        => Alg_WC_AEP_Shops::clean_text( $value( 'name' ) ),
				'domain'      => self::normalize_domain( $value( 'domain' ) ),
				'tag_name'    => self::clean_tag_name( $value( 'tag_name' ) ),
				'tag_value'   => self::clean_tag_value( $value( 'tag_value' ) ),
				'currency'    => Alg_WC_AEP_Shops::clean_currency( $value( 'currency' ) ),
				'button_text' => Alg_WC_AEP_Shops::clean_text( $value( 'button_text' ) ),
			);
			if ( '' === $shop['name'] ) {
				return new WP_Error( 'no_name' );
			}
			if ( '' === $shop['domain'] ) {
				return new WP_Error( 'no_domain' );
			}
			if ( ( '' === $shop['tag_name'] ) !== ( '' === $shop['tag_value'] ) ) {
				return new WP_Error( 'tag' );
			}
			return $shop;
		}

		/**
		 * Get the tag of a shop as shown: "tag=trailhead-21", empty when the shop has none.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $shop  The shop.
		 * @param string $value Another value (empty: the shop's).
		 *
		 * @return string
		 */
		public static function get_tag_text( $shop, $value = '' ) {
			if ( '' === $shop['tag_name'] ) {
				return '';
			}
			return $shop['tag_name'] . '=' . ( '' !== $value ? $value : $shop['tag_value'] );
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Link parameters.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Split a link: the part before the query, the query and the fragment (with its "#").
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url The link.
		 *
		 * @return array `base`, `query`, `fragment`.
		 */
		public static function split_url( $url ) {
			$url      = (string) $url;
			$fragment = '';
			$pos      = strpos( $url, '#' );
			if ( false !== $pos ) {
				$fragment = substr( $url, $pos );
				$url      = substr( $url, 0, $pos );
			}
			$query = '';
			$pos   = strpos( $url, '?' );
			if ( false !== $pos ) {
				$query = substr( $url, $pos + 1 );
				$url   = substr( $url, 0, $pos );
			}
			return array(
				'base'     => $url,
				'query'    => $query,
				'fragment' => $fragment,
			);
		}

		/**
		 * Get the values of a link parameter, decoded, in order.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url  The link.
		 * @param string $name Parameter name.
		 *
		 * @return array Empty when the link has no such parameter.
		 */
		public static function get_param( $url, $name ) {
			$parts  = self::split_url( $url );
			$values = array();
			if ( '' === $parts['query'] || '' === $name ) {
				return $values;
			}
			foreach ( explode( '&', $parts['query'] ) as $pair ) {
				$kv = explode( '=', $pair, 2 );
				if ( rawurldecode( $kv[0] ) === $name ) {
					$values[] = rawurldecode( str_replace( '+', ' ', isset( $kv[1] ) ? $kv[1] : '' ) );
				}
			}
			return $values;
		}

		/**
		 * Replace a link parameter's value where it is `$from`; everything else in the link stays as it is.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $url  The link.
		 * @param string $name Parameter name.
		 * @param string $from Old value (decoded).
		 * @param string $to   New value.
		 *
		 * @return string
		 */
		public static function replace_param( $url, $name, $from, $to ) {
			$parts = self::split_url( $url );
			if ( '' === $parts['query'] || '' === $name ) {
				return (string) $url;
			}
			$pairs = explode( '&', $parts['query'] );
			foreach ( $pairs as $i => $pair ) {
				$kv = explode( '=', $pair, 2 );
				if (
					rawurldecode( $kv[0] ) === $name &&
					rawurldecode( str_replace( '+', ' ', isset( $kv[1] ) ? $kv[1] : '' ) ) === $from
				) {
					$pairs[ $i ] = $kv[0] . '=' . rawurlencode( $to );
				}
			}
			return $parts['base'] . '?' . implode( '&', $pairs ) . $parts['fragment'];
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Product links.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get every product's partner links: the main shop (Product URL) and the other shops (Where to buy).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param bool $refresh Read again.
		 *
		 * @return array Product ID => `name` and `links` (each `url` and `main`).
		 */
		public static function get_product_links( $refresh = false ) {
			if ( null !== self::$links && ! $refresh ) {
				return self::$links;
			}
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT pm.post_id, pm.meta_key, pm.meta_value, p.post_title FROM {$wpdb->postmeta} pm
					INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
					WHERE pm.meta_key IN ( %s, %s ) AND pm.meta_value <> '' AND p.post_type = 'product'
					AND p.post_status NOT IN ( 'trash', 'auto-draft' )
					ORDER BY pm.post_id, pm.meta_key, pm.meta_id",
					'_product_url',
					Alg_WC_AEP_Shops::LEGACY_META
				),
				ARRAY_A
			);
			$res = array();
			foreach ( (array) $rows as $row ) {
				$id = (int) $row['post_id'];
				if ( ! isset( $res[ $id ] ) ) {
					$res[ $id ] = array(
						'name'  => (string) $row['post_title'],
						'links' => array(),
					);
				}
				if ( '_product_url' === $row['meta_key'] ) {
					$res[ $id ]['links'][] = array(
						'url'  => (string) $row['meta_value'],
						'main' => true,
					);
				} else {
					foreach ( Alg_WC_AEP_Shops::parse_legacy( (string) $row['meta_value'] ) as $shop_row ) {
						$res[ $id ]['links'][] = array(
							'url'  => $shop_row['url'],
							'main' => false,
						);
					}
				}
			}
			self::$links = $res;
			return $res;
		}

		/**
		 * Get a saved shop's use on products: the products that link to its website and, when it has a tag, the products
		 * whose links carry another value of its tag.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $shop The shop.
		 *
		 * @return array `products` (IDs), `other` (old value => product IDs), `untagged` (product IDs).
		 */
		public static function get_usage( $shop ) {
			$res = array(
				'products' => array(),
				'other'    => array(),
				'untagged' => array(),
			);
			foreach ( self::get_product_links() as $id => $data ) {
				foreach ( $data['links'] as $link ) {
					if ( self::normalize_domain( $link['url'] ) !== $shop['domain'] ) {
						continue;
					}
					$res['products'][ $id ] = $id;
					if ( '' === $shop['tag_name'] ) {
						continue;
					}
					$values = self::get_param( $link['url'], $shop['tag_name'] );
					if ( empty( $values ) ) {
						$res['untagged'][ $id ] = $id;
					}
					foreach ( $values as $value ) {
						if ( $value !== $shop['tag_value'] ) {
							$res['other'][ $value ][ $id ] = $id;
						}
					}
				}
			}
			$res['products'] = array_values( $res['products'] );
			$res['untagged'] = array_values( $res['untagged'] );
			foreach ( $res['other'] as $value => $ids ) {
				$res['other'][ $value ] = array_values( $ids );
			}
			return $res;
		}

		/**
		 * Get the websites products link to that are not saved shops yet, most used first.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param int $max Most websites returned.
		 *
		 * @return array Domain => `products` (count) and `tag_name`, `tag_value` (the parameter all its links share, if
		 *               any).
		 */
		public static function get_found( $max = 20 ) {
			$saved = self::get_shops();
			$found = array();
			foreach ( self::get_product_links() as $id => $data ) {
				foreach ( $data['links'] as $link ) {
					$domain = self::normalize_domain( $link['url'] );
					if ( '' === $domain || isset( $saved[ $domain ] ) ) {
						continue;
					}
					if ( ! isset( $found[ $domain ] ) ) {
						$found[ $domain ] = array(
							'products' => array(),
							'pairs'    => null,
						);
					}
					$found[ $domain ]['products'][ $id ] = true;
					$parts = self::split_url( $link['url'] );
					$pairs = ( '' === $parts['query'] ? array() : explode( '&', $parts['query'] ) );
					$found[ $domain ]['pairs'] = (
						null === $found[ $domain ]['pairs'] ?
						$pairs :
						array_values( array_intersect( $found[ $domain ]['pairs'], $pairs ) )
					);
				}
			}
			$res = array();
			foreach ( $found as $domain => $data ) {
				$tag = array( '', '' );
				foreach ( (array) $data['pairs'] as $pair ) {
					$kv = explode( '=', $pair, 2 );
					if ( isset( $kv[1] ) && '' !== $kv[1] && '' !== self::clean_tag_name( rawurldecode( $kv[0] ) ) ) {
						$tag = array( self::clean_tag_name( rawurldecode( $kv[0] ) ), self::clean_tag_value( rawurldecode( $kv[1] ) ) );
						break;
					}
				}
				$res[ $domain ] = array(
					'products'  => count( $data['products'] ),
					'tag_name'  => $tag[0],
					'tag_value' => $tag[1],
				);
			}
			uksort(
				$res,
				function ( $a, $b ) use ( $res ) {
					return ( $res[ $b ]['products'] - $res[ $a ]['products'] ) ?: strcmp( $a, $b );
				}
			);
			return array_slice( $res, 0, max( 1, (int) $max ), true );
		}

		/**
		 * Update the tag on one product's links to a saved shop: where the tag is `$from`, it becomes the shop's tag. The
		 * main shop (Product URL) and the other shops (saved through the shops sanitizer, the legacy meta kept in sync).
		 *
		 * @version 2.8.1
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 * @param array      $shop    The saved shop.
		 * @param string     $from    Old tag value.
		 *
		 * @return bool True when a link changed (the product is saved).
		 */
		public static function update_product_links( $product, $shop, $from ) {
			$changed = false;
			$links   = array();
			$main    = ( is_callable( array( $product, 'get_product_url' ) ) ? (string) $product->get_product_url( 'edit' ) : '' );
			if ( '' !== $main && self::normalize_domain( $main ) === $shop['domain'] ) {
				$new = self::replace_param( $main, $shop['tag_name'], $from, $shop['tag_value'] );
				if ( $new !== $main ) {
					$product->set_product_url( $new );
					$links[ $main ] = $new;
					$changed        = true;
				}
			}
			$rows      = Alg_WC_AEP_Shops::get_rows( $product, 'edit' );
			$rows_done = false;
			foreach ( $rows as $i => $row ) {
				if ( self::normalize_domain( $row['url'] ) !== $shop['domain'] ) {
					continue;
				}
				$new = self::replace_param( $row['url'], $shop['tag_name'], $from, $shop['tag_value'] );
				if ( $new !== $row['url'] ) {
					$rows[ $i ]['url']    = $new;
					$links[ $row['url'] ] = $new;
					$rows_done            = true;
				}
			}
			if ( $rows_done ) {
				Alg_WC_AEP_Shops::set_rows( $product, Alg_WC_AEP_Shops::sanitize_rows( Alg_WC_AEP_Shops::to_raw_rows( $rows ) ) );
				$changed = true;
			}
			if ( $changed ) {
				/**
				 * Fires when the plugin changes the links of a product's shops, before the product is saved, so data stored
				 * under a shop's link can follow it.
				 *
				 * @since 2.8.1
				 *
				 * @param WC_Product $product The product (or variation) with the new links.
				 * @param array      $links   Old link => new link.
				 */
				do_action( 'alg_wc_aep_shop_links_changed', $product, $links );
				$product->save();
			}
			return $changed;
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Admin screen.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Add the Saved shops page under Products.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function add_page() {
			add_submenu_page(
				'edit.php?post_type=product',
				__( 'Saved shops', 'external-products-currency-for-woocommerce' ),
				__( 'Saved shops', 'external-products-currency-for-woocommerce' ),
				self::CAP,
				self::PAGE,
				array( $this, 'render_page' )
			);
		}

		/**
		 * Get the page URL.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $args Query arguments.
		 *
		 * @return string
		 */
		public static function get_page_url( $args = array() ) {
			return add_query_arg(
				array_merge(
					array(
						'post_type' => 'product',
						'page'      => self::PAGE,
					),
					array_map( 'rawurlencode', $args )
				),
				admin_url( 'edit.php' )
			);
		}

		/**
		 * Get a GET value of the screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $key Key.
		 *
		 * @return string
		 */
		public function get_arg( $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read only: picks what the screen shows.
			return ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : '' );
		}

		/**
		 * Render the page.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_page() {
			if ( ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to manage saved shops.', 'external-products-currency-for-woocommerce' ), '', array( 'response' => 403 ) );
			}
			$shops  = self::get_shops();
			$action = $this->get_arg( 'action' );
			$shop   = ( '' !== $this->get_arg( 'shop' ) && isset( $shops[ $this->get_arg( 'shop' ) ] ) ? $shops[ $this->get_arg( 'shop' ) ] : null );
			Alg_WC_AEP_Admin_UI::open(
				'saved-shops',
				array(
					'eyebrow' => __( 'Where to buy', 'external-products-currency-for-woocommerce' ),
					'title'   => __( 'Saved shops', 'external-products-currency-for-woocommerce' ),
					'lead'    => __( 'Shops you link to often, with your tracking tag. When you paste a link to one of them in a product\'s Where to buy tab, its name and your tag are added. When a partner changes your tag, change it here, then update the products that still use the old one.', 'external-products-currency-for-woocommerce' ),
					'actions' => ( 'add' !== $action && 'edit' !== $action ?
						'<a class="btn btn-primary" href="' . esc_url( self::get_page_url( array( 'action' => 'add' ) ) . '#alg-wc-aep-saved-shop-form' ) . '">' . esc_html__( 'Add a shop', 'external-products-currency-for-woocommerce' ) . '</a>' :
						'' ),
				)
			);
			$this->render_notices();
			echo '<div class="stack">';
			if ( 'review' === $action && $shop ) {
				$this->render_review( $shop, $this->get_arg( 'from' ) );
			} elseif ( 'delete' === $action && $shop ) {
				$this->render_delete( $shop );
			} elseif ( 'edit' === $action && $shop ) {
				$this->render_form( $shop, $shop['domain'] );
			} else {
				$this->render_list( $shops );
				$this->render_found();
				$this->render_form(
					array(
						'name'        => $this->get_arg( 'name' ),
						'domain'      => $this->get_arg( 'domain' ),
						'tag_name'    => $this->get_arg( 'tag_name' ),
						'tag_value'   => $this->get_arg( 'tag_value' ),
						'currency'    => '',
						'button_text' => '',
					),
					''
				);
			}
			echo '</div>';
			Alg_WC_AEP_Admin_UI::close();
		}

		/**
		 * Render the notices of the screen (after a save, a delete or an update).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_notices() {
			$error = get_transient( $this->get_error_key() );
			if ( is_array( $error ) && ! empty( $error['code'] ) ) {
				delete_transient( $this->get_error_key() );
				echo '<div class="notice notice-error alg-wc-aep-ui alg-wc-aep-notice"><p>' . esc_html( $this->get_error_message( $error['code'] ) ) . '</p></div>';
			}
			$saved = $this->get_arg( 'saved' );
			if ( '' !== $saved ) {
				$shop  = self::get_shop( $saved );
				$text  = __( 'Shop saved.', 'external-products-currency-for-woocommerce' );
				$usage = ( $shop ? self::get_usage( $shop ) : null );
				if ( $usage && ! empty( $usage['other'] ) ) {
					$count = count( array_unique( array_merge( ...array_values( $usage['other'] ) ) ) );
					$text .= ' ' . sprintf(
						/* translators: %d: Number of products. */
						_n( '%d product still links to this shop with another tag. You can update it below.', '%d products still link to this shop with another tag. You can update them below.', $count, 'external-products-currency-for-woocommerce' ),
						$count
					);
				}
				echo '<div class="notice notice-success is-dismissible alg-wc-aep-ui alg-wc-aep-notice"><p>' . esc_html( $text ) . '</p></div>';
			}
			if ( '' !== $this->get_arg( 'deleted' ) ) {
				echo '<div class="notice notice-success is-dismissible alg-wc-aep-ui alg-wc-aep-notice"><p>' . esc_html__( 'Shop deleted. Products keep their links.', 'external-products-currency-for-woocommerce' ) . '</p></div>';
			}
			if ( '' !== $this->get_arg( 'updated' ) ) {
				$count = absint( $this->get_arg( 'updated' ) );
				echo '<div class="notice notice-success is-dismissible alg-wc-aep-ui alg-wc-aep-notice"><p>' . esc_html(
					sprintf(
						/* translators: %d: Number of products. */
						_n( 'Updated %d product. Its links now use your tag.', 'Updated %d products. Their links now use your tag.', $count, 'external-products-currency-for-woocommerce' ),
						$count
					)
				) . '</p></div>';
			}
		}

		/**
		 * Get an error message.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $code Error code.
		 *
		 * @return string
		 */
		public function get_error_message( $code ) {
			switch ( $code ) {
				case 'no_name':
					return __( 'The shop was not saved: add its name.', 'external-products-currency-for-woocommerce' );
				case 'no_domain':
					return __( 'The shop was not saved: add its website, for example shop.example.com.', 'external-products-currency-for-woocommerce' );
				case 'tag':
					return __( 'The shop was not saved: add both the tag name and your tag, or leave both empty.', 'external-products-currency-for-woocommerce' );
				case 'exists':
					return __( 'The shop was not saved: another saved shop has the same website.', 'external-products-currency-for-woocommerce' );
				case 'nothing':
					return __( 'No product links were changed. They may have been updated already.', 'external-products-currency-for-woocommerce' );
			}
			return __( 'Something went wrong. Please try again.', 'external-products-currency-for-woocommerce' );
		}

		/**
		 * Get the error transient key (per user).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return string
		 */
		public function get_error_key() {
			return 'alg_wc_aep_saved_shops_error_' . get_current_user_id();
		}

		/**
		 * Render the list of saved shops, with their use on products and the update offers.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $shops Saved shops.
		 */
		public function render_list( $shops ) {
			if ( empty( $shops ) ) {
				?>
				<section class="card alg-wc-aep-saved-shops-empty" aria-labelledby="alg-wc-aep-saved-empty-title">
					<div class="empty">
						<h2 id="alg-wc-aep-saved-empty-title"><?php esc_html_e( 'No saved shops yet', 'external-products-currency-for-woocommerce' ); ?></h2>
						<p><?php esc_html_e( 'Add the shops you link to most, or save one from the websites your products already link to.', 'external-products-currency-for-woocommerce' ); ?></p>
					</div>
				</section>
				<?php
				return;
			}
			$currencies = get_woocommerce_currencies();
			?>
			<section class="card" aria-labelledby="alg-wc-aep-saved-list-title">
				<div class="card-head">
					<h2 class="card-title" id="alg-wc-aep-saved-list-title"><?php esc_html_e( 'Your saved shops', 'external-products-currency-for-woocommerce' ); ?></h2>
					<span class="chip">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: Number of saved shops. */
								_n( '%s shop', '%s shops', count( $shops ), 'external-products-currency-for-woocommerce' ),
								number_format_i18n( count( $shops ) )
							)
						);
						?>
					</span>
				</div>
				<div role="list">
					<?php foreach ( $shops as $shop ) : ?>
						<?php
						$usage = self::get_usage( $shop );
						$meta  = array( $shop['domain'] );
						if ( '' !== $shop['currency'] ) {
							$meta[] = ( isset( $currencies[ $shop['currency'] ] ) ? $currencies[ $shop['currency'] ] . ' (' . $shop['currency'] . ')' : $shop['currency'] );
						}
						if ( '' !== $shop['button_text'] ) {
							/* translators: %s: Button text, e.g. "Buy at PeakGear UK". */
							$meta[] = sprintf( __( 'Button: %s', 'external-products-currency-for-woocommerce' ), $shop['button_text'] );
						}
						$meta[] = sprintf(
							/* translators: %d: Number of products. */
							_n( 'On %d product', 'On %d products', count( $usage['products'] ), 'external-products-currency-for-woocommerce' ),
							count( $usage['products'] )
						);
						?>
						<div class="row" role="listitem" data-shop="<?php echo esc_attr( $shop['domain'] ); ?>">
							<div class="row-main">
								<p class="row-title">
									<?php echo esc_html( $shop['name'] ); ?>
									<?php if ( '' !== $shop['tag_name'] ) : ?>
										<code><?php echo esc_html( self::get_tag_text( $shop ) ); ?></code>
									<?php else : ?>
										<span class="chip"><?php esc_html_e( 'No tag', 'external-products-currency-for-woocommerce' ); ?></span>
									<?php endif; ?>
								</p>
								<p class="row-meta"><?php echo esc_html( implode( ' / ', $meta ) ); ?></p>
								<?php
								foreach ( $usage['other'] as $value => $ids ) {
									echo '<p class="alg-wc-aep-saved-shop-other">' . esc_html(
										sprintf(
											/* translators: 1: Number of products. 2: Old tag, e.g. tag=trailhead-20. */
											_n( '%1$d product uses %2$s.', '%1$d products use %2$s.', count( $ids ), 'external-products-currency-for-woocommerce' ),
											count( $ids ),
											self::get_tag_text( $shop, (string) $value )
										)
									) . ' <a href="' . esc_url(
										self::get_page_url(
											array(
												'action' => 'review',
												'shop'   => $shop['domain'],
												'from'   => (string) $value,
											)
										)
									) . '">' . esc_html(
										sprintf(
											/* translators: %d: Number of products. */
											_n( 'Review and update %d product', 'Review and update %d products', count( $ids ), 'external-products-currency-for-woocommerce' ),
											count( $ids )
										)
									) . '</a></p>';
								}
								?>
							</div>
							<div class="row-actions">
								<a class="btn btn-secondary btn-sm" href="<?php echo esc_url( self::get_page_url( array( 'action' => 'edit', 'shop' => $shop['domain'] ) ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: Shop name. */ __( 'Edit %s', 'external-products-currency-for-woocommerce' ), $shop['name'] ) ); ?>"><?php esc_html_e( 'Edit', 'external-products-currency-for-woocommerce' ); ?></a>
								<a class="btn btn-danger btn-sm" href="<?php echo esc_url( self::get_page_url( array( 'action' => 'delete', 'shop' => $shop['domain'] ) ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: Shop name. */ __( 'Delete %s', 'external-products-currency-for-woocommerce' ), $shop['name'] ) ); ?>"><?php esc_html_e( 'Delete', 'external-products-currency-for-woocommerce' ); ?></a>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
			<?php
		}

		/**
		 * Render the websites found on products that are not saved shops yet.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function render_found() {
			$found = self::get_found();
			if ( empty( $found ) ) {
				return;
			}
			?>
			<section class="card" aria-labelledby="alg-wc-aep-found-title">
				<div class="card-head">
					<div>
						<h2 class="card-title" id="alg-wc-aep-found-title"><?php esc_html_e( 'Found on your products', 'external-products-currency-for-woocommerce' ); ?></h2>
						<p class="card-sub"><?php esc_html_e( 'Websites your products link to that are not saved shops yet. Save one to pick it next time.', 'external-products-currency-for-woocommerce' ); ?></p>
					</div>
				</div>
				<div role="list">
					<?php foreach ( $found as $domain => $data ) : ?>
						<div class="row" role="listitem" data-found="<?php echo esc_attr( $domain ); ?>">
							<div class="row-main">
								<p class="row-title">
									<?php echo esc_html( $domain ); ?>
									<?php if ( '' !== $data['tag_name'] ) : ?>
										<code><?php echo esc_html( $data['tag_name'] . '=' . $data['tag_value'] ); ?></code>
									<?php endif; ?>
								</p>
								<p class="row-meta">
									<?php
									echo esc_html(
										sprintf(
											/* translators: %d: Number of products. */
											_n( 'On %d product', 'On %d products', $data['products'], 'external-products-currency-for-woocommerce' ),
											$data['products']
										) . ( '' !== $data['tag_name'] ? ', ' . __( 'the same tag on every link', 'external-products-currency-for-woocommerce' ) : '' )
									);
									?>
								</p>
							</div>
							<div class="row-actions">
								<a class="btn btn-secondary btn-sm" href="
								<?php
								echo esc_url(
									self::get_page_url(
										array(
											'name'      => $domain,
											'domain'    => $domain,
											'tag_name'  => $data['tag_name'],
											'tag_value' => $data['tag_value'],
										)
									) . '#alg-wc-aep-saved-shop-form'
								);
								?>
								" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: Website, e.g. shop.example.com. */ __( 'Save %s as a shop', 'external-products-currency-for-woocommerce' ), $domain ) ); ?>"><?php esc_html_e( 'Save as a shop', 'external-products-currency-for-woocommerce' ); ?></a>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</section>
			<?php
		}

		/**
		 * Render the add or edit form.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $shop The shop (values to show).
		 * @param string $was  Domain of the shop being edited (empty: a new shop).
		 */
		public function render_form( $shop, $was ) {
			$editing = ( '' !== $was );
			$prefix  = 'alg_wc_aep_saved_shop_';
			$opt     = ' <span class="opt">' . esc_html__( 'optional', 'external-products-currency-for-woocommerce' ) . '</span>';
			?>
			<section class="card" id="alg-wc-aep-saved-shop-form" aria-labelledby="alg-wc-aep-saved-shop-form-title">
				<div class="card-head">
					<h2 class="card-title" id="alg-wc-aep-saved-shop-form-title">
						<?php
						echo esc_html(
							$editing ?
							/* translators: %s: Shop name. */
							sprintf( __( 'Edit %s', 'external-products-currency-for-woocommerce' ), $shop['name'] ) :
							__( 'Add a saved shop', 'external-products-currency-for-woocommerce' )
						);
						?>
					</h2>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="alg-wc-aep-saved-shop-form">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::SAVE ); ?>" />
					<input type="hidden" name="was" value="<?php echo esc_attr( $was ); ?>" />
					<?php wp_nonce_field( self::SAVE, '_alg_wc_aep_saved_shop_nonce' ); ?>
					<div class="card-body stack">
						<div class="form-grid">
							<div class="field">
								<label class="label" for="<?php echo esc_attr( $prefix ); ?>name"><?php esc_html_e( 'Shop name', 'external-products-currency-for-woocommerce' ); ?></label>
								<input type="text" class="input" id="<?php echo esc_attr( $prefix ); ?>name" name="shop[name]" value="<?php echo esc_attr( $shop['name'] ); ?>" required autocomplete="off" />
							</div>
							<div class="field">
								<label class="label" for="<?php echo esc_attr( $prefix ); ?>domain"><?php esc_html_e( 'Shop website', 'external-products-currency-for-woocommerce' ); ?></label>
								<input type="text" class="input" id="<?php echo esc_attr( $prefix ); ?>domain" name="shop[domain]" value="<?php echo esc_attr( $shop['domain'] ); ?>" placeholder="shop.example.com" required autocomplete="off" spellcheck="false" aria-describedby="<?php echo esc_attr( $prefix ); ?>domain_help" />
								<p class="hint" id="<?php echo esc_attr( $prefix ); ?>domain_help"><?php esc_html_e( 'Links to this website get this shop\'s name and your tag in the Where to buy tab. A product link works too.', 'external-products-currency-for-woocommerce' ); ?></p>
							</div>
							<div class="field">
								<label class="label" for="<?php echo esc_attr( $prefix ); ?>tag_name"><?php esc_html_e( 'Tag name', 'external-products-currency-for-woocommerce' ); ?><?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></label>
								<input type="text" class="input" id="<?php echo esc_attr( $prefix ); ?>tag_name" name="shop[tag_name]" value="<?php echo esc_attr( $shop['tag_name'] ); ?>" placeholder="tag" autocomplete="off" spellcheck="false" aria-describedby="<?php echo esc_attr( $prefix ); ?>tag_help" />
							</div>
							<div class="field">
								<label class="label" for="<?php echo esc_attr( $prefix ); ?>tag_value"><?php esc_html_e( 'Your tag', 'external-products-currency-for-woocommerce' ); ?><?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></label>
								<input type="text" class="input" id="<?php echo esc_attr( $prefix ); ?>tag_value" name="shop[tag_value]" value="<?php echo esc_attr( $shop['tag_value'] ); ?>" placeholder="yourstore-21" autocomplete="off" spellcheck="false" aria-describedby="<?php echo esc_attr( $prefix ); ?>tag_help" />
							</div>
							<p class="hint wide" id="<?php echo esc_attr( $prefix ); ?>tag_help"><?php esc_html_e( 'The tracking tag the partner gave you, as it shows in your links: for "?tag=yourstore-21" the tag name is "tag" and your tag is "yourstore-21".', 'external-products-currency-for-woocommerce' ); ?></p>
							<div class="field">
								<label class="label" for="<?php echo esc_attr( $prefix ); ?>currency"><?php esc_html_e( 'Currency', 'external-products-currency-for-woocommerce' ); ?><?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></label>
								<select class="select" id="<?php echo esc_attr( $prefix ); ?>currency" name="shop[currency]" aria-describedby="<?php echo esc_attr( $prefix ); ?>currency_help">
									<option value=""><?php esc_html_e( 'Product currency', 'external-products-currency-for-woocommerce' ); ?></option>
									<?php foreach ( get_woocommerce_currencies() as $code => $name ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>"<?php selected( $shop['currency'], $code ); ?>><?php echo esc_html( sprintf( /* translators: 1: Currency name, e.g. Pound sterling. 2: Currency code, e.g. GBP. */ __( '%1$s (%2$s)', 'external-products-currency-for-woocommerce' ), $name, $code ) ); ?></option>
									<?php endforeach; ?>
								</select>
								<p class="hint" id="<?php echo esc_attr( $prefix ); ?>currency_help"><?php esc_html_e( 'The currency of prices at this shop. It is a label only: prices are not converted.', 'external-products-currency-for-woocommerce' ); ?></p>
							</div>
							<div class="field">
								<label class="label" for="<?php echo esc_attr( $prefix ); ?>button_text"><?php esc_html_e( 'Button text', 'external-products-currency-for-woocommerce' ); ?><?php echo $opt; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?></label>
								<input type="text" class="input" id="<?php echo esc_attr( $prefix ); ?>button_text" name="shop[button_text]" value="<?php echo esc_attr( $shop['button_text'] ); ?>" placeholder="<?php echo esc_attr( sprintf( /* translators: %s: Shop name or domain, e.g. Summit Outfitters. */ __( 'Buy at %s', 'external-products-currency-for-woocommerce' ), '' !== $shop['name'] ? $shop['name'] : '{shop}' ) ); ?>" autocomplete="off" />
							</div>
						</div>
						<?php if ( $editing && '' !== $shop['tag_name'] ) : ?>
							<div class="banner banner-info"><p><?php esc_html_e( 'Changing your tag does not change any product link by itself. After you save, this screen counts the products that still use the old tag and offers to update them.', 'external-products-currency-for-woocommerce' ); ?></p></div>
						<?php endif; ?>
					</div>
					<div class="card-foot">
						<span></span>
						<div class="actions">
							<?php if ( $editing ) : ?>
								<a class="btn btn-text btn-sm" href="<?php echo esc_url( self::get_page_url() ); ?>"><?php esc_html_e( 'Cancel', 'external-products-currency-for-woocommerce' ); ?></a>
							<?php endif; ?>
							<button type="submit" class="btn btn-primary"><?php echo esc_html( $editing ? __( 'Save shop', 'external-products-currency-for-woocommerce' ) : __( 'Add shop', 'external-products-currency-for-woocommerce' ) ); ?></button>
						</div>
					</div>
				</form>
			</section>
			<?php
		}

		/**
		 * Render the review step of an update: the products whose links use the old tag, and the update button.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array  $shop The shop.
		 * @param string $from Old tag value.
		 */
		public function render_review( $shop, $from ) {
			$usage = self::get_usage( $shop );
			$ids   = ( isset( $usage['other'][ $from ] ) ? $usage['other'][ $from ] : array() );
			$links = self::get_product_links();
			?>
			<section class="card" aria-labelledby="alg-wc-aep-review-title">
				<div class="card-head">
					<h2 class="card-title" id="alg-wc-aep-review-title">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: Shop name. */
								__( 'Update links to %s', 'external-products-currency-for-woocommerce' ),
								$shop['name']
							)
						);
						?>
					</h2>
				</div>
				<?php if ( empty( $ids ) || '' === $shop['tag_name'] ) : ?>
					<div class="card-body"><p><?php esc_html_e( 'No product uses this tag any more.', 'external-products-currency-for-woocommerce' ); ?></p></div>
					<div class="card-foot"><span></span><a class="btn btn-secondary btn-sm" href="<?php echo esc_url( self::get_page_url() ); ?>"><?php esc_html_e( 'Back to saved shops', 'external-products-currency-for-woocommerce' ); ?></a></div>
				</section>
					<?php
					return;
				endif;
				?>
				<div class="card-body stack">
					<p class="alg-wc-aep-review-summary">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: Number of products. 2: Old tag, e.g. tag=trailhead-20. 3: New tag, e.g. tag=trailhead-21. 4: Website, e.g. shop.example.com. */
								_n( '%1$d product links to %4$s with %2$s. Its links get %3$s; everything else in them stays as it is.', '%1$d products link to %4$s with %2$s. Their links get %3$s; everything else in them stays as it is.', count( $ids ), 'external-products-currency-for-woocommerce' ),
								count( $ids ),
								self::get_tag_text( $shop, $from ),
								self::get_tag_text( $shop ),
								$shop['domain']
							)
						);
						?>
					</p>
					<ul class="alg-wc-aep-review-products">
						<?php foreach ( array_slice( $ids, 0, self::LIST_MAX ) as $id ) : ?>
							<li><a href="<?php echo esc_url( (string) get_edit_post_link( $id ) ); ?>"><?php echo esc_html( '' !== $links[ $id ]['name'] ? $links[ $id ]['name'] : '#' . $id ); ?></a></li>
						<?php endforeach; ?>
						<?php if ( count( $ids ) > self::LIST_MAX ) : ?>
							<li>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: Number of products. */
										_n( 'and %d more product', 'and %d more products', count( $ids ) - self::LIST_MAX, 'external-products-currency-for-woocommerce' ),
										count( $ids ) - self::LIST_MAX
									)
								);
								?>
							</li>
						<?php endif; ?>
					</ul>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="card-foot">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::UPDATE ); ?>" />
					<input type="hidden" name="shop" value="<?php echo esc_attr( $shop['domain'] ); ?>" />
					<input type="hidden" name="from" value="<?php echo esc_attr( $from ); ?>" />
					<?php wp_nonce_field( self::UPDATE, '_alg_wc_aep_update_nonce' ); ?>
					<span></span>
					<div class="actions">
						<a class="btn btn-text btn-sm" href="<?php echo esc_url( self::get_page_url() ); ?>"><?php esc_html_e( 'Cancel', 'external-products-currency-for-woocommerce' ); ?></a>
						<button type="submit" class="btn btn-primary">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: Number of products. */
									_n( 'Update %d product', 'Update %d products', count( $ids ), 'external-products-currency-for-woocommerce' ),
									count( $ids )
								)
							);
							?>
						</button>
					</div>
				</form>
			</section>
			<?php
		}

		/**
		 * Render the delete step.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $shop The shop.
		 */
		public function render_delete( $shop ) {
			?>
			<section class="card" aria-labelledby="alg-wc-aep-delete-title">
				<div class="card-head">
					<h2 class="card-title" id="alg-wc-aep-delete-title">
						<?php
						/* translators: %s: Shop name. */
						echo esc_html( sprintf( __( 'Delete %s?', 'external-products-currency-for-woocommerce' ), $shop['name'] ) );
						?>
					</h2>
				</div>
				<div class="card-body"><p><?php esc_html_e( 'Products keep their links; only the saved name and tag are removed.', 'external-products-currency-for-woocommerce' ); ?></p></div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="card-foot">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::DELETE ); ?>" />
					<input type="hidden" name="shop" value="<?php echo esc_attr( $shop['domain'] ); ?>" />
					<?php wp_nonce_field( self::DELETE, '_alg_wc_aep_delete_nonce' ); ?>
					<span></span>
					<div class="actions">
						<a class="btn btn-text btn-sm" href="<?php echo esc_url( self::get_page_url() ); ?>"><?php esc_html_e( 'Cancel', 'external-products-currency-for-woocommerce' ); ?></a>
						<button type="submit" class="btn btn-secondary alg-wc-aep-delete-btn"><?php esc_html_e( 'Delete shop', 'external-products-currency-for-woocommerce' ); ?></button>
					</div>
				</form>
			</section>
			<?php
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Actions (admin-post): nonce and `manage_woocommerce` each.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Check the nonce and the capability of an action; stops with a 403 when either fails.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $action     Nonce action.
		 * @param string $nonce_name Nonce field.
		 */
		public function check_request( $action, $nonce_name ) {
			$nonce = ( isset( $_POST[ $nonce_name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $nonce_name ] ) ) : '' );
			if ( ! wp_verify_nonce( $nonce, $action ) || ! current_user_can( self::CAP ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to manage saved shops.', 'external-products-currency-for-woocommerce' ), '', array( 'response' => 403, 'back_link' => true ) );
			}
		}

		/**
		 * Redirect to the screen and stop.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $args Query arguments.
		 */
		public function redirect( $args = array() ) {
			wp_safe_redirect( self::get_page_url( $args ) );
			exit;
		}

		/**
		 * Save a shop (add, or edit when `was` names a saved shop).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function save_shop() {
			$this->check_request( self::SAVE, '_alg_wc_aep_saved_shop_nonce' );

			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in check_request().
			$raw = ( isset( $_POST['shop'] ) && is_array( $_POST['shop'] ) ? wp_unslash( $_POST['shop'] ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized in clean_shop().
			$was = ( isset( $_POST['was'] ) ? self::normalize_domain( sanitize_text_field( wp_unslash( $_POST['was'] ) ) ) : '' );
			// phpcs:enable WordPress.Security.NonceVerification.Missing

			$shop  = self::clean_shop( $raw );
			$shops = self::get_shops();
			$back  = ( '' !== $was && isset( $shops[ $was ] ) ? array( 'action' => 'edit', 'shop' => $was ) : array() );
			if ( is_wp_error( $shop ) ) {
				set_transient( $this->get_error_key(), array( 'code' => $shop->get_error_code() ), 5 * MINUTE_IN_SECONDS );
				$this->redirect( $back );
			}
			if ( isset( $shops[ $shop['domain'] ] ) && $shop['domain'] !== $was ) {
				set_transient( $this->get_error_key(), array( 'code' => 'exists' ), 5 * MINUTE_IN_SECONDS );
				$this->redirect( $back );
			}

			if ( '' !== $was ) {
				unset( $shops[ $was ] );
			}
			$shops[ $shop['domain'] ] = $shop;
			self::set_shops( $shops );

			$this->redirect( array( 'saved' => $shop['domain'] ) );
		}

		/**
		 * Delete a shop (products keep their links).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function delete_shop() {
			$this->check_request( self::DELETE, '_alg_wc_aep_delete_nonce' );
			$domain = ( isset( $_POST['shop'] ) ? self::normalize_domain( sanitize_text_field( wp_unslash( $_POST['shop'] ) ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked in check_request().
			$shops  = self::get_shops();
			if ( isset( $shops[ $domain ] ) ) {
				unset( $shops[ $domain ] );
				self::set_shops( $shops );
			}
			$this->redirect( array( 'deleted' => '1' ) );
		}

		/**
		 * Update the products whose links to a saved shop carry the old tag `from`: the tag becomes the shop's tag.
		 * Products the user may not edit are skipped.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function update_links() {
			$this->check_request( self::UPDATE, '_alg_wc_aep_update_nonce' );
			// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked in check_request().
			$domain = ( isset( $_POST['shop'] ) ? self::normalize_domain( sanitize_text_field( wp_unslash( $_POST['shop'] ) ) ) : '' );
			$from   = ( isset( $_POST['from'] ) ? sanitize_text_field( wp_unslash( $_POST['from'] ) ) : '' );
			// phpcs:enable WordPress.Security.NonceVerification.Missing
			$shop = self::get_shop( $domain );
			if ( ! $shop || '' === $shop['tag_name'] || $from === $shop['tag_value'] ) {
				set_transient( $this->get_error_key(), array( 'code' => 'nothing' ), 5 * MINUTE_IN_SECONDS );
				$this->redirect();
			}
			$usage   = self::get_usage( $shop );
			$ids     = ( isset( $usage['other'][ $from ] ) ? $usage['other'][ $from ] : array() );
			$updated = 0;
			foreach ( $ids as $id ) {
				if ( ! current_user_can( 'edit_product', $id ) ) {
					continue;
				}
				$product = wc_get_product( $id );
				if ( $product && self::update_product_links( $product, $shop, $from ) ) {
					++$updated;
				}
			}
			self::$links = null;
			if ( 0 === $updated ) {
				set_transient( $this->get_error_key(), array( 'code' => 'nothing' ), 5 * MINUTE_IN_SECONDS );
				$this->redirect();
			}
			$this->redirect( array( 'updated' => (string) $updated ) );
		}

		/*
		 * ------------------------------------------------------------------------------------------------------------
		 * Where to buy editor.
		 * ------------------------------------------------------------------------------------------------------------
		 */

		/**
		 * Get the saved shops for the editor script.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return array
		 */
		public function get_editor_config() {
			return array(
				'shops' => array_values( self::get_shops() ),
				'i18n'  => array(
					/* translators: 1: Shop name. 2: Tag, e.g. tag=trailhead-21. */
					'added'    => __( 'Saved shop %1$s: its name and your tag %2$s were added.', 'external-products-currency-for-woocommerce' ),
					/* translators: %s: Shop name. */
					'named'    => __( 'Saved shop %s: its name was added.', 'external-products-currency-for-woocommerce' ),
					/* translators: 1: Tag in the link, e.g. tag=old-20. 2: Saved tag, e.g. tag=trailhead-21. */
					'other'    => __( 'This link has %1$s. Your saved tag for this shop is %2$s.', 'external-products-currency-for-woocommerce' ),
					'useSaved' => __( 'Use your saved tag', 'external-products-currency-for-woocommerce' ),
					/* translators: %s: Tag, e.g. tag=trailhead-21. */
					'used'     => __( 'Your saved tag %s is in the link now.', 'external-products-currency-for-woocommerce' ),
				),
			);
		}

		/**
		 * Render the saved shops part of the Where to buy editor: the shop names to pick from, the data for the script
		 * and a link to the screen.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product|false $product The product.
		 * @param array            $rows    The rows as stored.
		 */
		public function render_editor_data( $product, $rows ) {
			$shops = self::get_shops();
			?>
			<div class="alg-wc-aep-saved-shops-editor" data-saved-shops="<?php echo esc_attr( wp_json_encode( $this->get_editor_config() ) ); ?>">
				<?php if ( ! empty( $shops ) ) : ?>
					<datalist id="alg-wc-aep-saved-shop-names">
						<?php foreach ( $shops as $shop ) : ?>
							<option value="<?php echo esc_attr( $shop['name'] ); ?>"></option>
						<?php endforeach; ?>
					</datalist>
				<?php endif; ?>
				<p class="muted">
					<?php
					if ( empty( $shops ) ) {
						esc_html_e( 'Link to the same shops often? Save them once with your tracking tag, and their name and tag are added when you paste a link.', 'external-products-currency-for-woocommerce' );
					} else {
						echo esc_html(
							sprintf(
								/* translators: %d: Number of saved shops. */
								_n( '%d saved shop: paste a link to it and its name and your tag are added.', '%d saved shops: paste a link to one of them and its name and your tag are added.', count( $shops ), 'external-products-currency-for-woocommerce' ),
								count( $shops )
							)
						);
					}
					if ( current_user_can( self::CAP ) ) {
						echo ' <a href="' . esc_url( self::get_page_url() ) . '">' . esc_html__( 'Manage saved shops', 'external-products-currency-for-woocommerce' ) . '</a>';
					}
					?>
				</p>
			</div>
			<?php
		}

		/**
		 * Enqueue the editor script on product screens when there are saved shops.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function enqueue_editor() {
			$screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
			if ( ! $screen || 'product' !== $screen->id || empty( self::get_shops() ) ) {
				return;
			}
			$plugin = alg_wc_advanced_external_products();
			$file   = '/assets/js/alg-wc-aep-saved-shops.js';
			$ver    = ALG_WC_AEP_VERSION . '.' . (int) @filemtime( $plugin->plugin_path() . $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_enqueue_script( 'alg-wc-aep-saved-shops', $plugin->plugin_url() . $file, array( 'alg-wc-aep-shops-editor' ), $ver, true );
		}
	}

endif;

return new Alg_WC_AEP_Saved_Shops();

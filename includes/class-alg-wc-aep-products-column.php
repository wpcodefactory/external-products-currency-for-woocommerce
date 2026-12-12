<?php
/**
 * Advanced External Products for WooCommerce - Products Column Class
 *
 * @version 2.7.0
 * @since   2.7.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Alg_WC_AEP_Products_Column' ) ) :

	/**
	 * Alg_WC_AEP_Products_Column class.
	 *
	 * The "Shops" column on Products (count, names, and a note only when something needs a look) and the "Affiliate
	 * with one shop" view. Admin only; nothing changes for shoppers.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 */
	class Alg_WC_AEP_Products_Column {

		/**
		 * Column ID.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const COLUMN = 'alg_wc_aep_shops';

		/**
		 * Query var of the "Affiliate with one shop" view.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		const VIEW_VAR = 'alg_wc_aep_shops';

		/**
		 * Constructor.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function __construct() {
			add_filter( 'manage_edit-product_columns', array( $this, 'add_column' ), 20 );
			add_action( 'manage_product_posts_custom_column', array( $this, 'render_column' ), 10, 2 );
			add_filter( 'views_edit-product', array( $this, 'add_view' ) );
			add_action( 'pre_get_posts', array( $this, 'filter_view' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 20 );
		}

		/**
		 * Give the Shops column room: the Products list has a fixed table layout, and a column without a width gets
		 * almost none there.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 */
		public function enqueue() {
			$screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
			if ( ! $screen || 'edit-product' !== $screen->id ) {
				return;
			}
			wp_register_style( 'alg-wc-aep-products-column', false, array(), ALG_WC_AEP_VERSION );
			wp_enqueue_style( 'alg-wc-aep-products-column' );
			wp_add_inline_style( 'alg-wc-aep-products-column', 'table.wp-list-table .column-' . self::COLUMN . '{width:14%;}' );
		}

		/**
		 * Add the "Shops" column after the price (or before the date).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $columns Columns.
		 *
		 * @return array
		 */
		public function add_column( $columns ) {
			if ( ! is_array( $columns ) || isset( $columns[ self::COLUMN ] ) ) {
				return $columns;
			}
			$after = ( isset( $columns['price'] ) ? 'price' : '' );
			$res   = array();
			foreach ( $columns as $key => $title ) {
				if ( '' === $after && 'date' === $key ) {
					$res[ self::COLUMN ] = __( 'Shops', 'external-products-currency-for-woocommerce' );
				}
				$res[ $key ] = $title;
				if ( $after === $key ) {
					$res[ self::COLUMN ] = __( 'Shops', 'external-products-currency-for-woocommerce' );
				}
			}
			if ( ! isset( $res[ self::COLUMN ] ) ) {
				$res[ self::COLUMN ] = __( 'Shops', 'external-products-currency-for-woocommerce' );
			}
			return $res;
		}

		/**
		 * Get a product's shops for the column: the main link and the extra shops, with a name each.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product The product.
		 *
		 * @return array `names` (shop names), `count` (links typed), `fix` (links that do not work).
		 */
		public function get_summary( $product ) {
			$names = array();
			$count = 0;
			$fix   = 0;

			$main = trim( (string) $product->get_product_url( 'edit' ) );
			if ( '' !== $main ) {
				$count++;
				if ( '' !== Alg_WC_AEP_Shops::get_link_problem( $main ) ) {
					$fix++;
				}
				$name    = alg_wc_aep_get_main_shop_name( $product );
				$names[] = ( '' !== $name ? $name : alg_wc_aep_get_shop_domain( $main ) );
			}

			foreach ( Alg_WC_AEP_Shops::get_rows( $product, 'edit' ) as $row ) {
				$count++;
				if ( '' !== Alg_WC_AEP_Shops::get_link_problem( $row['url'] ) ) {
					$fix++;
				}
				$name    = ( '' !== $row['shop'] ? $row['shop'] : ( '' !== $row['label'] ? $row['label'] : alg_wc_aep_get_shop_domain( $row['url'] ) ) );
				$names[] = $name;
			}

			return array(
				'names' => array_values( array_filter( $names, 'strlen' ) ),
				'count' => $count,
				'fix'   => $fix,
			);
		}

		/**
		 * Render the column.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param string $column  Column ID.
		 * @param int    $post_id Product ID.
		 */
		public function render_column( $column, $post_id ) {
			if ( self::COLUMN !== $column ) {
				return;
			}
			$product = wc_get_product( $post_id );
			if ( ! $product ) {
				return;
			}

			echo '<div class="alg-wc-aep-ui alg-wc-aep-shops-cell">';
			$this->render_summary( $product );
			echo '</div>';
		}

		/**
		 * Render the summary of a product's shops: how many, links to fix, and the shop names.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WC_Product $product Product.
		 */
		public function render_summary( $product ) {
			if ( ! $product->is_type( 'external' ) ) {
				echo '<span class="muted">' . esc_html__( 'Sold here', 'external-products-currency-for-woocommerce' ) . '</span>';
				return;
			}

			$summary = $this->get_summary( $product );
			if ( 0 === $summary['count'] ) {
				echo '<span class="chip chip-bad alg-wc-aep-shops-note">' . esc_html__( 'No link yet', 'external-products-currency-for-woocommerce' ) . '</span>';
				return;
			}

			echo '<strong>' . esc_html(
				sprintf(
					/* translators: %d: Number of shops. */
					_n( '%d shop', '%d shops', $summary['count'], 'external-products-currency-for-woocommerce' ),
					$summary['count']
				)
			) . '</strong>';
			if ( $summary['fix'] > 0 ) {
				echo ' <span class="chip chip-bad alg-wc-aep-shops-note">' . esc_html(
					sprintf(
						/* translators: %d: Number of links. */
						_n( '%d link to fix', '%d links to fix', $summary['fix'], 'external-products-currency-for-woocommerce' ),
						$summary['fix']
					)
				) . '</span>';
			} elseif ( 1 === $summary['count'] ) {
				echo ' <span class="chip chip-warn alg-wc-aep-shops-note">' . esc_html__( 'Only one', 'external-products-currency-for-woocommerce' ) . '</span>';
			}
			if ( ! empty( $summary['names'] ) ) {
				echo '<span class="alg-wc-aep-shops-names">' . esc_html( implode( ', ', $summary['names'] ) ) . '</span>';
			}
		}

		/**
		 * Count the affiliate products with one shop: a main link and no extra shops (trash and auto drafts left out,
		 * as in "All").
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return int
		 */
		public function count_one_shop() {
			global $wpdb;
			return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				"SELECT COUNT( DISTINCT p.ID ) FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->term_relationships} tr ON tr.object_id = p.ID
				INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type'
				INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = 'external'
				INNER JOIN {$wpdb->postmeta} pu ON pu.post_id = p.ID AND pu.meta_key = '_product_url' AND pu.meta_value <> ''
				LEFT JOIN {$wpdb->postmeta} lm ON lm.post_id = p.ID AND lm.meta_key = '_alg_wc_aep_product_urls' AND lm.meta_value <> ''
				WHERE p.post_type = 'product' AND p.post_status NOT IN ( 'trash', 'auto-draft' ) AND lm.meta_id IS NULL"
			);
		}

		/**
		 * Is the "Affiliate with one shop" view on.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @return bool
		 */
		public function is_view_on() {
			return ( isset( $_GET[ self::VIEW_VAR ] ) && 'one' === sanitize_key( wp_unslash( $_GET[ self::VIEW_VAR ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		/**
		 * Add the "Affiliate with one shop" view (when there is such a product, or while it is on).
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param array $views Views.
		 *
		 * @return array
		 */
		public function add_view( $views ) {
			if ( ! current_user_can( 'edit_products' ) ) {
				return $views;
			}
			$count = $this->count_one_shop();
			$on    = $this->is_view_on();
			if ( 0 === $count && ! $on ) {
				return $views;
			}
			$url = add_query_arg(
				array(
					'post_type'    => 'product',
					self::VIEW_VAR => 'one',
				),
				admin_url( 'edit.php' )
			);
			if ( $on ) {
				// The other views lose "current" while this one is on.
				foreach ( (array) $views as $key => $view ) {
					$views[ $key ] = str_replace( array( ' class="current"', ' aria-current="page"' ), '', (string) $view );
				}
			}
			$views[ self::VIEW_VAR ] = sprintf(
				'<a href="%1$s"%2$s>%3$s <span class="count">(%4$s)</span></a>',
				esc_url( $url ),
				( $on ? ' class="current" aria-current="page"' : '' ),
				esc_html__( 'Affiliate with one shop', 'external-products-currency-for-woocommerce' ),
				esc_html( number_format_i18n( $count ) )
			);
			return $views;
		}

		/**
		 * Filter the Products list while the view is on: affiliate products with a main link and no extra shops.
		 *
		 * @version 2.7.0
		 * @since   2.7.0
		 *
		 * @param WP_Query $query The query.
		 */
		public function filter_view( $query ) {
			if ( ! is_admin() || ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) || ! $this->is_view_on() ) {
				return;
			}
			$screen = ( function_exists( 'get_current_screen' ) ? get_current_screen() : null );
			if ( $screen && 'edit-product' !== $screen->id ) {
				return;
			}

			$tax_query   = ( is_array( $query->get( 'tax_query' ) ) ? $query->get( 'tax_query' ) : array() );
			$tax_query[] = array(
				'taxonomy' => 'product_type',
				'field'    => 'slug',
				'terms'    => array( 'external' ),
			);
			$query->set( 'tax_query', $tax_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query

			$meta_query   = ( is_array( $query->get( 'meta_query' ) ) ? $query->get( 'meta_query' ) : array() );
			$meta_query[] = array(
				'key'     => '_product_url',
				'value'   => '',
				'compare' => '!=',
			);
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => '_alg_wc_aep_product_urls',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_alg_wc_aep_product_urls',
					'value'   => '',
					'compare' => '=',
				),
			);
			$query->set( 'meta_query', $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
	}

endif;

return new Alg_WC_AEP_Products_Column();

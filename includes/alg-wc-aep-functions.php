<?php
/**
 * Advanced External Products for WooCommerce - Functions
 *
 * @version 2.7.0
 * @since   2.0.0
 *
 * @author WPFactory
 *
 * @package WPFactory\WC_Advanced_External_Products\Functions
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'alg_wc_aep_get_current_product' ) ) {
	/**
	 * Get current product.
	 *
	 * @version 2.3.0
	 * @since   2.3.0
	 *
	 * @param WC_Product|false $the_product The product to get.
	 *
	 * @return WC_Product|false
	 */
	function alg_wc_aep_get_current_product( $the_product = false ) {
		$product = wc_get_product( $the_product );

		if (
			! $product ||
			! is_object( $product ) ||
			! is_a( $product, 'WC_Product' )
		) {
			global $product;
		}

		if (
			! $product ||
			! is_object( $product ) ||
			! is_a( $product, 'WC_Product' )
		) {
			return false;
		}

		return $product;
	}
}

if ( ! function_exists( 'alg_wc_aep_is_external_product' ) ) {
	/**
	 * Is external product.
	 *
	 * @version 2.3.0
	 * @since   2.0.0
	 *
	 * @param WC_Product|false $product The product to check.
	 *
	 * @return bool
	 */
	function alg_wc_aep_is_external_product( $product = false ) {
		if (
			! $product ||
			! is_object( $product ) ||
			! is_a( $product, 'WC_Product' )
		) {
			$product = alg_wc_aep_get_current_product( $product );
		}

		return (
			$product &&
			method_exists( $product, 'is_type' ) &&
			$product->is_type( 'external' )
		);
	}
}

if ( ! function_exists( 'alg_wc_aep_has_plugin_data' ) ) {
	/**
	 * Has plugin data.
	 *
	 * True when the site has any option or post meta stored by this plugin (any version).
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return bool
	 */
	function alg_wc_aep_has_plugin_data() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$option = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT option_id FROM {$wpdb->options} WHERE ( option_name LIKE %s OR option_name LIKE %s ) AND option_name <> %s LIMIT 1",
				$wpdb->esc_like( 'alg_wc_external_products_' ) . '%',
				$wpdb->esc_like( 'alg_wc_advanced_external_products_' ) . '%',
				'alg_wc_external_products_install'
			)
		);
		if ( null !== $option ) {
			return true;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$meta = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s OR meta_key LIKE %s LIMIT 1",
				$wpdb->esc_like( '_alg_wc_aep_' ) . '%',
				$wpdb->esc_like( '_alg_wc_external_product_' ) . '%'
			)
		);

		return ( null !== $meta );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_install_type' ) ) {
	/**
	 * Get install type: "legacy" (a store that used the plugin before 2.7.0) or "new".
	 *
	 * Decided once and stored in the `alg_wc_external_products_install` option, never recomputed. "new" only when the
	 * activation hook runs on a site with no plugin option and no plugin meta at all. Any other first load (a plain file
	 * update without activation, with or without plugin data) counts as "legacy".
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param bool $is_activation True when called from the activation hook.
	 *
	 * @return string "legacy" or "new".
	 */
	function alg_wc_aep_get_install_type( $is_activation = false ) {
		static $type = null;

		if ( null !== $type ) {
			return $type;
		}

		$stored = get_option( 'alg_wc_external_products_install', false );
		if (
			is_array( $stored ) &&
			isset( $stored['type'] ) &&
			in_array( $stored['type'], array( 'legacy', 'new' ), true )
		) {
			$type = $stored['type'];
			return $type;
		}

		$type  = ( $is_activation && ! alg_wc_aep_has_plugin_data() ? 'new' : 'legacy' );
		$value = array(
			'type'  => $type,
			'since' => '2.7.0',
			'time'  => time(),
		);
		if ( false === $stored ) {
			add_option( 'alg_wc_external_products_install', $value, '', true );
		} else {
			update_option( 'alg_wc_external_products_install', $value );
		}
		if ( 'legacy' === $type ) {
			alg_wc_aep_maybe_set_per_product_dormant();
		}

		return $type;
	}
}

if ( ! function_exists( 'alg_wc_aep_is_legacy_store' ) ) {
	/**
	 * Is legacy store.
	 *
	 * True for stores that used the plugin before 2.7.0: they keep what they had. New install defaults apply only
	 * when this returns false.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return bool
	 */
	function alg_wc_aep_is_legacy_store() {
		return ( 'new' !== alg_wc_aep_get_install_type() );
	}
}

if ( ! function_exists( 'alg_wc_aep_is_pro' ) ) {
	/**
	 * Is this the Pro plugin running (free returns early when Pro is active)?
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return bool
	 */
	function alg_wc_aep_is_pro() {
		return ( defined( 'ALG_WC_AEP_FILE' ) && 'external-products-currency-for-woocommerce-pro.php' === basename( ALG_WC_AEP_FILE ) );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_per_product_options' ) ) {
	/**
	 * Get the per-product options (a Pro feature until 2.7.0), by settings section: "currency" and "links".
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return array
	 */
	function alg_wc_aep_get_per_product_options() {
		return array(
			'currency' => array( 'alg_wc_external_products_currency_per_product_enabled' ),
			'links'    => array( 'alg_wc_external_products_link_per_product_single_enabled', 'alg_wc_external_products_link_per_product_loop_enabled' ),
		);
	}
}

if ( ! function_exists( 'alg_wc_aep_maybe_set_per_product_dormant' ) ) {
	/**
	 * On the first 2.7.0 load of an existing free store (Pro not active), keep the per-product options it kept from
	 * Pro unused, as 2.6.1 free did: `alg_wc_external_products_per_product_dormant` = "yes". The options and the
	 * product values stay as they are; saving the section with the box ticked uses them again.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @see alg_wc_aep_is_per_product_dormant()
	 */
	function alg_wc_aep_maybe_set_per_product_dormant() {
		if ( alg_wc_aep_is_pro() ) {
			return;
		}
		foreach ( alg_wc_aep_get_per_product_options() as $ids ) {
			foreach ( $ids as $id ) {
				if ( 'yes' === get_option( $id, 'no' ) ) {
					add_option( 'alg_wc_external_products_per_product_dormant', 'yes' );
					return;
				}
			}
		}
	}
}

if ( ! function_exists( 'alg_wc_aep_is_per_product_dormant' ) ) {
	/**
	 * Are the per-product options of a section kept unused (a free store that moved from Pro before 2.7.0)?
	 *
	 * The option is "yes" (both sections) or the one section left after the other was saved. Pro ignores it.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $section "currency" or "links".
	 *
	 * @return bool
	 */
	function alg_wc_aep_is_per_product_dormant( $section ) {
		if ( alg_wc_aep_is_pro() ) {
			return false;
		}
		alg_wc_aep_get_install_type(); // The first 2.7.0 load decides it.
		$value = get_option( 'alg_wc_external_products_per_product_dormant', '' );
		return ( 'yes' === $value || $section === $value );
	}
}

if ( ! function_exists( 'alg_wc_aep_wake_per_product' ) ) {
	/**
	 * The merchant saved a section with per-product options: they are used as saved from now on. The option is
	 * removed once no other section is left unused.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $section "currency" or "links".
	 */
	function alg_wc_aep_wake_per_product( $section ) {
		if ( alg_wc_aep_is_pro() || ! alg_wc_aep_is_per_product_dormant( $section ) ) {
			return;
		}
		$value = get_option( 'alg_wc_external_products_per_product_dormant', '' );
		$other = ( 'currency' === $section ? 'links' : 'currency' );
		if ( 'yes' === $value ) {
			foreach ( alg_wc_aep_get_per_product_options()[ $other ] as $id ) {
				if ( 'yes' === get_option( $id, 'no' ) ) {
					update_option( 'alg_wc_external_products_per_product_dormant', $other );
					return;
				}
			}
		}
		delete_option( 'alg_wc_external_products_per_product_dormant' );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_shop_url' ) ) {
	/**
	 * Get shop URL.
	 *
	 * Only `http` and `https` links with a host can become shopper buttons.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $url The URL to check.
	 *
	 * @return string The cleaned URL, or an empty string when it can not be used.
	 */
	function alg_wc_aep_get_shop_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}

		$url = esc_url_raw( $url, array( 'http', 'https' ) );
		if ( '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		if (
			empty( $parts['scheme'] ) ||
			! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ||
			empty( $parts['host'] )
		) {
			return '';
		}

		return $url;
	}
}

if ( ! function_exists( 'alg_wc_aep_get_shop_domain' ) ) {
	/**
	 * Get shop domain, e.g. `shop.example.com` for `https://www.shop.example.com/item?ref=1`.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $url The shop URL.
	 *
	 * @return string The domain, or an empty string.
	 */
	function alg_wc_aep_get_shop_domain( $url ) {
		$host = wp_parse_url( trim( (string) $url ), PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return '';
		}

		$host = strtolower( $host );

		return ( 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_default_button_text' ) ) {
	/**
	 * Get default button text for an extra shop link that has no text of its own.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $url The shop URL.
	 *
	 * @return string
	 */
	function alg_wc_aep_get_default_button_text( $url ) {
		$domain = alg_wc_aep_get_shop_domain( $url );

		if ( '' === $domain ) {
			return __( 'Buy product', 'external-products-currency-for-woocommerce' );
		}

		return sprintf(
			/* translators: %s: Shop domain, e.g. shop.example.com. */
			__( 'Buy at %s', 'external-products-currency-for-woocommerce' ),
			$domain
		);
	}
}

if ( ! function_exists( 'alg_wc_aep_get_shops' ) ) {
	/**
	 * Get a product's extra shops ("Where to buy") as rows: shop, url, button_text, label, price, currency, checked.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @see Alg_WC_AEP_Shops::get_rows()
	 *
	 * @param WC_Product|int $product The product or its ID.
	 * @param string         $context "view" (what shoppers see) or "edit" (as stored).
	 *
	 * @return array
	 */
	function alg_wc_aep_get_shops( $product, $context = 'view' ) {
		return Alg_WC_AEP_Shops::get_rows( $product, $context );
	}
}

if ( ! function_exists( 'alg_wc_aep_update_shops' ) ) {
	/**
	 * Update a product's extra shops: sanitizes the rows, writes the shops and the legacy links meta, saves the product.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @see Alg_WC_AEP_Shops::sanitize_rows()
	 *
	 * @param WC_Product|int $product The product or its ID.
	 * @param array          $rows    Rows (unslashed).
	 *
	 * @return array|false The saved rows, or false when the product does not exist.
	 */
	function alg_wc_aep_update_shops( $product, $rows ) {
		$product = Alg_WC_AEP_Shops::get_product( $product );
		if ( ! $product ) {
			return false;
		}
		$rows = Alg_WC_AEP_Shops::sanitize_rows( $rows );
		Alg_WC_AEP_Shops::set_rows( $product, $rows );
		$product->save();
		return $rows;
	}
}

if ( ! function_exists( 'alg_wc_aep_get_shop_button_text' ) ) {
	/**
	 * Get the text of a shop's button, with its price when it has one.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param array           $row     The row.
	 * @param WC_Product|null $product The product (for its currency).
	 * @param string          $context "button" or "select".
	 *
	 * @return string
	 */
	function alg_wc_aep_get_shop_button_text( $row, $product = null, $context = 'button' ) {
		return Alg_WC_AEP_Shops::get_button_text( $row, $product, $context );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_shop_price_html' ) ) {
	/**
	 * Get a shop's price as HTML, in its currency (never converted); empty when the shop has no price.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param array           $row     The row.
	 * @param WC_Product|null $product The product (for its currency).
	 *
	 * @return string
	 */
	function alg_wc_aep_get_shop_price_html( $row, $product = null ) {
		return Alg_WC_AEP_Shops::get_price_html( $row, $product );
	}
}

if ( ! function_exists( 'alg_wc_aep_is_amazon_url' ) ) {
	/**
	 * Is the link an Amazon link (amazon.* in any country, or an Amazon short link)?
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $url The link.
	 *
	 * @return bool
	 */
	function alg_wc_aep_is_amazon_url( $url ) {
		return Alg_WC_AEP_Shops::is_amazon_url( $url );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_single_layouts' ) ) {
	/**
	 * Get the layouts of the Where to buy block on product pages: "buttons" and "list" (Pro adds "select").
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return array Layout ID => name.
	 */
	function alg_wc_aep_get_single_layouts() {
		/**
		 * Filters the layouts of the Where to buy block on product pages.
		 *
		 * @since 2.7.0
		 *
		 * @param array $layouts Layout ID => name.
		 */
		$layouts = apply_filters(
			'alg_wc_aep_single_layouts',
			array(
				'buttons' => __( 'Buttons', 'external-products-currency-for-woocommerce' ),
				'list'    => __( 'List with prices', 'external-products-currency-for-woocommerce' ),
			)
		);
		return ( is_array( $layouts ) && ! empty( $layouts ) ? $layouts : array( 'buttons' => __( 'Buttons', 'external-products-currency-for-woocommerce' ) ) );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_single_layout' ) ) {
	/**
	 * Get the layout of the Where to buy block on product pages. A stored layout that is not offered (the Pro
	 * dropdown after a switch to free) shows the buttons, as before.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return string "buttons", "list" or a layout added through `alg_wc_aep_single_layouts`.
	 */
	function alg_wc_aep_get_single_layout() {
		$layout = (string) get_option( 'alg_wc_external_products_multiple_urls_single_template', 'buttons' );
		return ( array_key_exists( $layout, alg_wc_aep_get_single_layouts() ) ? $layout : 'buttons' );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_default_heading' ) ) {
	/**
	 * Get the default heading above the shops: "Where to buy" for new installs, none for existing stores.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return string
	 */
	function alg_wc_aep_get_default_heading() {
		return ( alg_wc_aep_is_legacy_store() ? '' : __( 'Where to buy', 'external-products-currency-for-woocommerce' ) );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_where_to_buy_heading' ) ) {
	/**
	 * Get the heading above the shops on product pages (empty: no heading).
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return string
	 */
	function alg_wc_aep_get_where_to_buy_heading() {
		return trim( (string) get_option( 'alg_wc_external_products_multiple_urls_single_heading', alg_wc_aep_get_default_heading() ) );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_paid_note_choices' ) ) {
	/**
	 * Get the ready wordings of the paid link note.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return array ID => array( `name`, `text` ).
	 */
	function alg_wc_aep_get_paid_note_choices() {
		return array(
			'paid'   => array(
				'name' => __( 'Paid links', 'external-products-currency-for-woocommerce' ),
				'text' => __( 'Paid links: we may earn a commission when you buy through them.', 'external-products-currency-for-woocommerce' ),
			),
			'amazon' => array(
				'name' => __( 'Amazon wording', 'external-products-currency-for-woocommerce' ),
				'text' => __( 'As an Amazon Associate I earn from qualifying purchases.', 'external-products-currency-for-woocommerce' ),
			),
		);
	}
}

if ( ! function_exists( 'alg_wc_aep_get_paid_note' ) ) {
	/**
	 * Get the paid link note shown under the shops (empty when the note is off).
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return string
	 */
	function alg_wc_aep_get_paid_note() {
		if ( 'yes' !== get_option( 'alg_wc_external_products_paid_note_enabled', 'no' ) ) {
			return '';
		}
		$choices = alg_wc_aep_get_paid_note_choices();
		return trim( (string) get_option( 'alg_wc_external_products_paid_note_text', $choices['paid']['text'] ) );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_paid_links_default' ) ) {
	/**
	 * Get the default of "Mark links as paid": on for new installs, off for existing stores.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return string "yes" or "no".
	 */
	function alg_wc_aep_get_paid_links_default() {
		return ( alg_wc_aep_is_legacy_store() ? 'no' : 'yes' );
	}
}

if ( ! function_exists( 'alg_wc_aep_is_paid_links_on' ) ) {
	/**
	 * Is "Mark links as paid" on: partner links get `rel="sponsored noopener"`.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return bool
	 */
	function alg_wc_aep_is_paid_links_on() {
		return ( 'yes' === get_option( 'alg_wc_external_products_link_paid_enabled', alg_wc_aep_get_paid_links_default() ) );
	}
}

if ( ! function_exists( 'alg_wc_aep_merge_rel' ) ) {
	/**
	 * Merge link relations: the existing ones first, then the added ones, each once (case does not matter).
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string       $rel The existing `rel` value.
	 * @param string|array $add Relations to add, e.g. "sponsored noopener".
	 *
	 * @return string
	 */
	function alg_wc_aep_merge_rel( $rel, $add ) {
		$add    = ( is_array( $add ) ? implode( ' ', $add ) : (string) $add );
		$tokens = preg_split( '/\s+/', trim( (string) $rel . ' ' . $add ), -1, PREG_SPLIT_NO_EMPTY );
		$res    = array();
		foreach ( $tokens as $token ) {
			$key = strtolower( $token );
			if ( ! isset( $res[ $key ] ) ) {
				$res[ $key ] = $token;
			}
		}
		return implode( ' ', $res );
	}
}

if ( ! function_exists( 'alg_wc_aep_add_rel_to_html' ) ) {
	/**
	 * Add link relations to the links (`<a>`) and shop forms (`<form class="cart">`) in an HTML part, merged with the
	 * `rel` they already have.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $html  HTML.
	 * @param string $add   Relations to add, e.g. "sponsored noopener".
	 * @param string $class Only tags with this class (empty: every `<a>` and every `<form class="cart">`).
	 * @param string $tags  "a|form" (links and shop forms), "a" or "form".
	 *
	 * @return string
	 */
	function alg_wc_aep_add_rel_to_html( $html, $add, $class = '', $tags = 'a|form' ) {
		if ( '' === trim( (string) $add ) || false === stripos( (string) $html, '<' ) ) {
			return (string) $html;
		}
		$tags = implode( '|', array_intersect( explode( '|', (string) $tags ), array( 'a', 'form' ) ) );
		if ( '' === $tags ) {
			return (string) $html;
		}
		return preg_replace_callback(
			'~<(' . $tags . ')\b([^>]*)>~i',
			function ( $m ) use ( $add, $class ) {
				$attrs   = $m[2];
				$classes = ( preg_match( '~\sclass\s*=\s*("|\')(.*?)\1~is', $attrs, $c ) ? preg_split( '/\s+/', $c[2], -1, PREG_SPLIT_NO_EMPTY ) : array() );
				if ( 'form' === strtolower( $m[1] ) && ! in_array( 'cart', $classes, true ) ) {
					return $m[0];
				}
				if ( '' !== $class && ! in_array( $class, $classes, true ) ) {
					return $m[0];
				}
				if ( preg_match( '~\srel\s*=\s*("|\')(.*?)\1~is', $attrs, $r ) ) {
					$rel   = alg_wc_aep_merge_rel( html_entity_decode( $r[2], ENT_QUOTES, 'UTF-8' ), $add );
					$attrs = str_replace( $r[0], ' rel="' . esc_attr( $rel ) . '"', $attrs );
				} else {
					$attrs = rtrim( $attrs ) . ' rel="' . esc_attr( alg_wc_aep_merge_rel( '', $add ) ) . '"';
				}
				return '<' . $m[1] . $attrs . '>';
			},
			(string) $html
		);
	}
}

if ( ! function_exists( 'alg_wc_aep_get_new_tab_hint' ) ) {
	/**
	 * Get the new tab hint for screen readers: " (opens in a new tab)", visually hidden.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $format "html" (a visually hidden span) or "text".
	 *
	 * @return string
	 */
	function alg_wc_aep_get_new_tab_hint( $format = 'html' ) {
		$text = __( '(opens in a new tab)', 'external-products-currency-for-woocommerce' );
		if ( 'text' === $format ) {
			return ' ' . $text;
		}
		return '<span class="screen-reader-text alg-wc-aep-new-tab"> ' . esc_html( $text ) . '</span>';
	}
}

if ( ! function_exists( 'alg_wc_aep_add_new_tab_hint' ) ) {
	/**
	 * Add the new tab hint to a link (`<a>`) or to the shop button of a form: the visually hidden text goes inside,
	 * before the closing tag, and an `aria-label` (it replaces the text for screen readers) gets the hint too.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $html HTML of one link, or of a form with a `single_add_to_cart_button`.
	 * @param string $tag  "a" (the last link) or "button" (the shop buttons of forms).
	 *
	 * @return string
	 */
	function alg_wc_aep_add_new_tab_hint( $html, $tag = 'a' ) {
		$html = (string) $html;
		if ( false !== strpos( $html, 'alg-wc-aep-new-tab' ) ) {
			return $html;
		}
		$hint = alg_wc_aep_get_new_tab_hint();
		$text = alg_wc_aep_get_new_tab_hint( 'text' );

		$label = function ( $open ) use ( $text ) {
			return preg_replace_callback(
				'~(\saria-label\s*=\s*)("|\')(.*?)\2~is',
				function ( $m ) use ( $text ) {
					// An empty label names nothing (the button's text does): it stays empty.
					if ( '' === trim( $m[3] ) ) {
						return $m[0];
					}
					return $m[1] . $m[2] . $m[3] . esc_attr( $text ) . $m[2];
				},
				$open,
				1
			);
		};

		if ( 'button' === $tag ) {
			return preg_replace_callback(
				'~(<button\b[^>]*\bsingle_add_to_cart_button\b[^>]*>)(.*?)(</button>)~is',
				function ( $m ) use ( $hint, $label ) {
					return $label( $m[1] ) . $m[2] . $hint . $m[3];
				},
				$html
			);
		}

		$pos = strripos( $html, '</a>' );
		if ( false === $pos ) {
			return $html;
		}
		$html  = substr_replace( $html, $hint, $pos, 0 );
		$start = strripos( substr( $html, 0, $pos ), '<a' );
		if ( false !== $start && preg_match( '~<a\b[^>]*>~i', $html, $open, 0, $start ) ) {
			$html = substr_replace( $html, $label( $open[0] ), $start, strlen( $open[0] ) );
		}
		return $html;
	}
}

if ( ! function_exists( 'alg_wc_aep_is_new_tab' ) ) {
	/**
	 * Does this product's partner link open in a new tab (Links settings, or the product's own choice)?
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param WC_Product|false $product The product, or false for the current product.
	 * @param string           $place   "single" or "loop".
	 *
	 * @return bool
	 */
	function alg_wc_aep_is_new_tab( $product = false, $place = 'single' ) {
		$links = ( function_exists( 'alg_wc_advanced_external_products' ) ? ( alg_wc_advanced_external_products()->core->modules['links'] ?? null ) : null );
		return ( is_object( $links ) && method_exists( $links, 'is_new_tab' ) && $links->is_new_tab( $product, $place ) );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_where_to_buy_default' ) ) {
	/**
	 * Get the default of "Show the shops on product pages" and "Show the shops in shop and category lists": on for new
	 * installs, off for existing stores (2.6.1 showed the other shops only after the merchant turned them on).
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return string "yes" or "no".
	 */
	function alg_wc_aep_get_where_to_buy_default() {
		return ( alg_wc_aep_is_legacy_store() ? 'no' : 'yes' );
	}
}

if ( ! function_exists( 'alg_wc_aep_is_where_to_buy_on' ) ) {
	/**
	 * Are the other shops shown on product pages ("single") or in shop and category lists ("loop")?
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $place "single" or "loop".
	 *
	 * @return bool
	 */
	function alg_wc_aep_is_where_to_buy_on( $place = 'single' ) {
		$option = (
			'loop' === $place ?
			'alg_wc_external_products_multiple_urls_loop_enabled' :
			'alg_wc_external_products_multiple_urls_single_enabled'
		);
		return ( 'yes' === get_option( $option, alg_wc_aep_get_where_to_buy_default() ) );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_new_tab_default' ) ) {
	/**
	 * Get the default of "Open partner shops in a new tab" (product pages and lists): on for new installs, off for
	 * existing stores.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return string "yes" or "no".
	 */
	function alg_wc_aep_get_new_tab_default() {
		return ( alg_wc_aep_is_legacy_store() ? 'no' : 'yes' );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_saved_shops' ) ) {
	/**
	 * Get the saved shops: the shops a merchant links to often, each with its website and tracking tag.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @see Alg_WC_AEP_Saved_Shops::get_shops()
	 *
	 * @return array Shops, by domain: `name`, `domain`, `tag_name`, `tag_value`, `currency`, `button_text`.
	 */
	function alg_wc_aep_get_saved_shops() {
		return ( class_exists( 'Alg_WC_AEP_Saved_Shops' ) ? Alg_WC_AEP_Saved_Shops::get_shops() : array() );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_saved_shop' ) ) {
	/**
	 * Get the saved shop of a link (same website), or null.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param string $url A link, or a domain.
	 *
	 * @return array|null
	 */
	function alg_wc_aep_get_saved_shop( $url ) {
		return ( class_exists( 'Alg_WC_AEP_Saved_Shops' ) ? Alg_WC_AEP_Saved_Shops::get_shop( $url ) : null );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_product_blocks_default' ) ) {
	/**
	 * Get the default of "Also in related products, upsells and product blocks": on for new installs, off for existing
	 * stores (2.6.1 showed the other shops only in lists that run the classic WooCommerce hooks).
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return string "yes" or "no".
	 */
	function alg_wc_aep_get_product_blocks_default() {
		return ( alg_wc_aep_is_legacy_store() ? 'no' : 'yes' );
	}
}

if ( ! function_exists( 'alg_wc_aep_is_product_blocks_on' ) ) {
	/**
	 * Is "Also in related products, upsells and product blocks" on: lists and product pages built with blocks (product
	 * collections on any page, related products, upsells and cross-sells blocks, the Add to Cart with Options block)
	 * show the shops too.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return bool
	 */
	function alg_wc_aep_is_product_blocks_on() {
		return ( 'yes' === get_option( 'alg_wc_external_products_multiple_urls_blocks_enabled', alg_wc_aep_get_product_blocks_default() ) );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_lists_displays' ) ) {
	/**
	 * Get what shop and category lists can show: all shops, or the first shop and a "More shops" link.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return array ID => name.
	 */
	function alg_wc_aep_get_lists_displays() {
		return array(
			'all'   => __( 'All shops', 'external-products-currency-for-woocommerce' ),
			'first' => __( 'The first shop and a "More shops" link', 'external-products-currency-for-woocommerce' ),
		);
	}
}

if ( ! function_exists( 'alg_wc_aep_get_lists_display_default' ) ) {
	/**
	 * Get the default of "In shop and category lists, show": the first shop and a "More shops" link for new installs,
	 * all shops for existing stores (as 2.6.1 showed them).
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return string "first" or "all".
	 */
	function alg_wc_aep_get_lists_display_default() {
		return ( alg_wc_aep_is_legacy_store() ? 'all' : 'first' );
	}
}

if ( ! function_exists( 'alg_wc_aep_is_lists_short' ) ) {
	/**
	 * Do lists show only the first shop and a "More shops" link? Only while product pages show the shops (the link
	 * opens the product page at its Where to buy block); otherwise lists show all shops.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @return bool
	 */
	function alg_wc_aep_is_lists_short() {
		return (
			'first' === get_option( 'alg_wc_external_products_multiple_urls_loop_display', alg_wc_aep_get_lists_display_default() ) &&
			alg_wc_aep_is_where_to_buy_on( 'single' )
		);
	}
}

if ( ! function_exists( 'alg_wc_aep_get_where_to_buy_html' ) ) {
	/**
	 * Get the Where to buy block of a product, as the shortcode and the block print it.
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @see Alg_WC_AEP_Where_To_Buy::get_html()
	 *
	 * @param WC_Product|int $product The product or its ID.
	 * @param array          $args    `layout` (empty: as on product pages), `heading` (null: as on product pages).
	 *
	 * @return string Empty when the product has no shop to show.
	 */
	function alg_wc_aep_get_where_to_buy_html( $product, $args = array() ) {
		$module = ( function_exists( 'alg_wc_advanced_external_products' ) ? ( alg_wc_advanced_external_products()->core->modules['multiple_urls'] ?? null ) : null );
		if ( ! is_object( $module ) || ! is_object( $module->where_to_buy ) ) {
			return '';
		}
		$product = ( is_a( $product, 'WC_Product' ) ? $product : wc_get_product( $product ) );
		return ( $product ? $module->where_to_buy->get_html( $product, $args ) : '' );
	}
}

if ( ! function_exists( 'alg_wc_aep_get_main_shop_name' ) ) {
	/**
	 * Get the main shop's name: the "Shop name" of the main shop, else the dropdown's default label (Pro, 2.6.1).
	 *
	 * @version 2.7.0
	 * @since   2.7.0
	 *
	 * @param WC_Product $product The product.
	 *
	 * @return string Empty when the main shop has no name.
	 */
	function alg_wc_aep_get_main_shop_name( $product ) {
		if ( ! is_a( $product, 'WC_Product' ) ) {
			return '';
		}
		$name = trim( (string) $product->get_meta( '_alg_wc_aep_main_shop_name' ) );
		return ( '' !== $name ? $name : trim( (string) $product->get_meta( '_alg_wc_aep_product_urls_default_label' ) ) );
	}
}

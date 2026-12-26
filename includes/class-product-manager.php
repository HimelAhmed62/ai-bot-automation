<?php
/**
 * Live WooCommerce Product Integration using WooCommerce CRUD APIs.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

class AMA_Product_Manager {

	/**
	 * Search WooCommerce products by keyword, name, or SKU.
	 *
	 * @param string $query Search query.
	 * @param int    $limit Max items to return.
	 * @return array List of matching products with live details.
	 */
	public static function search_products( string $query, int $limit = 5 ): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return [];
		}

		$query = sanitize_text_field( $query );
		if ( empty( $query ) ) {
			return [];
		}

		$limit = min( max( 1, $limit ), 10 );

		// Query products published in catalog
		$products = wc_get_products( [
			'status'     => 'publish',
			'limit'      => $limit,
			's'          => $query,
			'visibility' => 'catalog',
		] );

		// If no results, attempt search by SKU
		if ( empty( $products ) && function_exists( 'wc_get_product_id_by_sku' ) ) {
			$sku_id = wc_get_product_id_by_sku( $query );
			if ( $sku_id ) {
				$prod = wc_get_product( $sku_id );
				if ( $prod && 'publish' === $prod->get_status() ) {
					$products = [ $prod ];
				}
			}
		}

		$results = [];
		foreach ( $products as $product ) {
			$formatted = self::format_product_data( $product, true );
			if ( ! empty( $formatted ) ) {
				$results[] = $formatted;
			}
		}

		return $results;
	}

	/**
	 * Retrieve full live details for a single product ID.
	 *
	 * @param int $product_id Product or Variation ID.
	 * @return array|null Product details or null if not found.
	 */
	public static function get_product_details( int $product_id ): ?array {
		if ( ! function_exists( 'wc_get_product' ) || $product_id <= 0 ) {
			return null;
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return null;
		}

		return self::format_product_data( $product, true );
	}

	/**
	 * Read custom age/size-wise prices and color swatches from the active iche-kidswear theme meta.
	 *
	 * @param int   $product_id WooCommerce product ID.
	 * @param float $base_price Product base regular/current price fallback.
	 * @return array{age_prices_text:string, age_prices_list:array, colors:array}
	 */
	public static function get_theme_custom_age_prices( int $product_id, float $base_price = 0 ): array {
		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' )
			? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' )
			: '৳';

		$age_prices_list = [];
		$age_price_parts = [];
		$colors          = [];

		if ( $product_id <= 0 || ! function_exists( 'get_post_meta' ) ) {
			return [ 'age_prices_text' => '', 'age_prices_list' => [], 'colors' => [] ];
		}

		$archetype = class_exists( 'Iche_Product_Archetypes' ) ? Iche_Product_Archetypes::get_archetype( $product_id ) : 'baby_kids';

		if ( 'baby_kids' === $archetype ) {
			$baby_ages = get_post_meta( $product_id, '_iche_baby_ages', true );
			if ( ( empty( $baby_ages ) || ! is_array( $baby_ages ) ) && class_exists( 'Iche_Product_Settings' ) ) {
				$global_ages = Iche_Product_Settings::get_ages();
				$baby_ages   = [];
				foreach ( (array) $global_ages as $ga ) {
					$baby_ages[] = [ 'enabled' => 'yes', 'age' => $ga, 'price' => '', 'stock' => 'instock' ];
				}
			}

			if ( is_array( $baby_ages ) ) {
				foreach ( $baby_ages as $row ) {
					if ( isset( $row['enabled'] ) && 'no' === $row['enabled'] ) {
						continue;
					}
					$age_val = trim( (string) ( $row['age'] ?? '' ) );
					if ( '' === $age_val ) {
						continue;
					}
					$p_price = $row['price'] ?? '';
					if ( '' !== $p_price ) {
						$age_price = (float) $p_price;
					} elseif ( class_exists( 'Iche_Product_Settings' ) ) {
						$global_def = Iche_Product_Settings::get_age_default_price( $age_val );
						$age_price  = ( '' !== $global_def && (float) $global_def > 0 ) ? (float) $global_def : $base_price;
					} else {
						$age_price = $base_price;
					}
					$in_stock = ( ( $row['stock'] ?? 'instock' ) !== 'outofstock' );
					if ( $age_price > 0 ) {
						$age_prices_list[] = [ 'age' => $age_val, 'price' => $age_price, 'in_stock' => $in_stock ];
						$age_price_parts[] = $age_val . ': ' . $currency_symbol . $age_price . ( $in_stock ? '' : ' [Out of Stock]' );
					}
				}
			}
		} elseif ( 'womens_fashion' === $archetype ) {
			$women_sizes = get_post_meta( $product_id, '_iche_women_sizes', true );
			if ( is_array( $women_sizes ) ) {
				foreach ( $women_sizes as $wrow ) {
					if ( isset( $wrow['enabled'] ) && 'no' === $wrow['enabled'] ) {
						continue;
					}
					$sz_val = trim( (string) ( $wrow['size'] ?? '' ) );
					if ( '' === $sz_val ) {
						continue;
					}
					$sz_price = ( '' !== ( $wrow['price'] ?? '' ) ) ? (float) $wrow['price'] : $base_price;
					$in_stock = ( ( $wrow['stock'] ?? 'instock' ) !== 'outofstock' );
					if ( $sz_price > 0 ) {
						$age_prices_list[] = [ 'age' => $sz_val, 'price' => $sz_price, 'in_stock' => $in_stock ];
						$age_price_parts[] = $sz_val . ': ' . $currency_symbol . $sz_price . ( $in_stock ? '' : ' [Out of Stock]' );
					}
				}
			}
		}

		// Collect theme color swatches if available
		if ( class_exists( 'Iche_Product_Frontend' ) && method_exists( 'Iche_Product_Frontend', 'get_product_color_swatches' ) ) {
			$ctx      = ( 'womens_fashion' === $archetype ) ? 'women' : 'baby';
			$swatches = Iche_Product_Frontend::get_product_color_swatches( $product_id, $ctx );
			foreach ( (array) $swatches as $sw ) {
				if ( ! empty( $sw['name'] ) ) {
					$colors[] = trim( (string) $sw['name'] );
				}
			}
		}

		return [
			'age_prices_text' => implode( ', ', $age_price_parts ),
			'age_prices_list' => $age_prices_list,
			'colors'          => array_values( array_unique( $colors ) ),
		];
	}

	/**
	 * Resolve the exact unit price for a given baby_age / size from theme age-wise pricing or Dress Catalog.
	 *
	 * @param int    $product_id     WooCommerce Product ID.
	 * @param string $baby_age       Customer baby age / size string (e.g. "3 বছর", "3.5 Years").
	 * @param float  $fallback_price Default WC product price if no age match found.
	 * @return float Resolved price.
	 */
	public static function resolve_age_price( int $product_id, string $baby_age, float $fallback_price ): float {
		$baby_age = trim( $baby_age );
		if ( $product_id <= 0 || '' === $baby_age ) {
			return $fallback_price;
		}

		// Convert Bengali digits to English digits for numeric matching
		$bn = [ '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ];
		$en = [ '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ];
		$norm_input = mb_strtolower( str_replace( $bn, $en, $baby_age ) );

		$theme_data = self::get_theme_custom_age_prices( $product_id, $fallback_price );
		$list       = $theme_data['age_prices_list'] ?? [];

		// Fallback to ama_dress_catalog variants / age_price_text if theme meta list is empty
		if ( empty( $list ) && function_exists( 'get_option' ) ) {
			$catalog = get_option( 'ama_dress_catalog', [] );
			if ( is_array( $catalog ) ) {
				foreach ( $catalog as $dress ) {
					if ( (int) ( $dress['wc_product_id'] ?? 0 ) === $product_id ) {
						if ( ! empty( $dress['variants'] ) && is_array( $dress['variants'] ) ) {
							foreach ( $dress['variants'] as $v ) {
								if ( ! empty( $v['age'] ) && ! empty( $v['price'] ) ) {
									$list[] = [ 'age' => (string) $v['age'], 'price' => (float) $v['price'] ];
								}
							}
						} elseif ( ! empty( $dress['age_price_text'] ) ) {
							foreach ( explode( ',', (string) $dress['age_price_text'] ) as $part ) {
								if ( preg_match( '/^([^:]+):\s*[^\d]*(\d+(?:\.\d+)?)/u', trim( $part ), $pm ) ) {
									$list[] = [ 'age' => trim( $pm[1] ), 'price' => (float) $pm[2] ];
								}
							}
						}
						break;
					}
				}
			}
		}

		if ( empty( $list ) ) {
			return $fallback_price;
		}

		// 1. Direct exact / substring match
		foreach ( $list as $row ) {
			$row_age = mb_strtolower( str_replace( $bn, $en, trim( (string) ( $row['age'] ?? '' ) ) ) );
			if ( '' !== $row_age && ( $row_age === $norm_input || str_contains( $row_age, $norm_input ) || str_contains( $norm_input, $row_age ) ) ) {
				if ( (float) ( $row['price'] ?? 0 ) > 0 ) {
					return (float) $row['price'];
				}
			}
		}

		// 2. Numeric age / range matching (e.g., "3.5" matches "3-4 Years" or "3 Years" or closest upper bracket)
		if ( preg_match( '/(\d+(?:\.\d+)?)/', $norm_input, $nm ) ) {
			$target_num  = (float) $nm[1];
			$best_price  = null;
			$best_diff   = PHP_FLOAT_MAX;

			foreach ( $list as $row ) {
				$row_age = mb_strtolower( str_replace( $bn, $en, trim( (string) ( $row['age'] ?? '' ) ) ) );
				$row_p   = (float) ( $row['price'] ?? 0 );
				if ( $row_p <= 0 ) {
					continue;
				}
				// Range like "2-3" or "3-4"
				if ( preg_match( '/(\d+(?:\.\d+)?)\s*[-–to]+\s*(\d+(?:\.\d+)?)/', $row_age, $rm ) ) {
					$min_a = (float) $rm[1];
					$max_a = (float) $rm[2];
					if ( $target_num >= $min_a && $target_num <= $max_a ) {
						return $row_p;
					}
					$diff = min( abs( $target_num - $min_a ), abs( $target_num - $max_a ) );
					if ( $diff < $best_diff ) {
						$best_diff  = $diff;
						$best_price = $row_p;
					}
				} elseif ( preg_match( '/(\d+(?:\.\d+)?)/', $row_age, $sm ) ) {
					$val = (float) $sm[1];
					if ( abs( $val - $target_num ) < 0.01 ) {
						return $row_p;
					}
					// Prefer nearest bracket (slight preference to rounding up for 3.5 -> 4 if exact diff ties)
					$diff = abs( $val - $target_num );
					if ( $diff < $best_diff ) {
						$best_diff  = $diff;
						$best_price = $row_p;
					}
				}
			}

			if ( null !== $best_price && $best_diff <= 1.5 ) {
				return $best_price;
			}
		}

		return $fallback_price;
	}

	/**
	 * Build a short, 100% ASCII-readable product link (e.g. https://site.com/?p=123)
	 * instead of long percent-encoded Bangla slugs.
	 *
	 * @param int    $product_id   WooCommerce product ID.
	 * @param string $fallback_url Optional fallback URL.
	 * @return string Readable short URL or empty string.
	 */
	public static function get_short_readable_link( int $product_id, string $fallback_url = '' ): string {
		if ( $product_id > 0 && function_exists( 'home_url' ) ) {
			return home_url( '/d/' . $product_id );
		}
		if ( '' !== $fallback_url ) {
			return rawurldecode( $fallback_url );
		}
		return '';
	}

	/**
	 * Format WC_Product object into structured array.
	 *
	 * @param WC_Product $product
	 * @param bool       $include_variations Whether to fetch variation details.
	 * @return array
	 */
	public static function format_product_data( WC_Product $product, bool $include_variations = true ): array {
		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '৳';
		$is_variable     = $product->is_type( 'variable' );

		$image_id  = $product->get_image_id();
		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';

		// Categories
		$categories = wc_get_product_category_list( $product->get_id(), ', ' );
		$categories = wp_strip_all_tags( $categories );

		$short_desc = trim( wp_strip_all_tags( (string) $product->get_short_description() ) );
		$full_desc  = trim( wp_strip_all_tags( (string) $product->get_description() ) );
		$combined_desc = trim( $short_desc . ( $short_desc && $full_desc ? "\n" : '' ) . $full_desc );
		if ( '' !== $combined_desc ) {
			$combined_desc = wp_trim_words( $combined_desc, 200, '…' );
		}

		$short_link = ! empty( $image_url ) ? self::get_short_readable_link( $product->get_id(), $product->get_permalink() ) : '';

		$data = [
			'id'              => $product->get_id(),
			'name'            => $product->get_name(),
			'permalink'       => $short_link,
			'short_link'      => $short_link,
			'type'            => $product->get_type(),
			'sku'             => $product->get_sku(),
			'price'           => (float) $product->get_price(),
			'regular_price'   => (float) $product->get_regular_price(),
			'sale_price'      => (float) $product->get_sale_price(),
			'currency_symbol' => $currency_symbol,
			'formatted_price' => $currency_symbol . wc_format_decimal( $product->get_price(), 2 ),
			'is_on_sale'      => $product->is_on_sale(),
			'is_in_stock'     => $product->is_in_stock(),
			'stock_status'    => $product->get_stock_status(),
			'stock_quantity'  => $product->get_stock_quantity(),
			'description'     => $combined_desc,
			'image_url'       => $image_url,
			'categories'      => $categories,
			'is_variable'     => $is_variable,
			'attributes'      => [],
			'variations'      => [],
		];

		// If variable, collect attributes and active variations
		if ( $is_variable && $include_variations && method_exists( $product, 'get_available_variations' ) ) {
			// Attributes
			$attributes = $product->get_attributes();
			foreach ( $attributes as $attr_name => $attribute ) {
				if ( is_a( $attribute, 'WC_Product_Attribute' ) && $attribute->get_variation() ) {
					$label = wc_attribute_label( $attr_name );
					$options = $attribute->get_options();

					if ( $attribute->is_taxonomy() ) {
						$terms = wc_get_product_terms( $product->get_id(), $attr_name, [ 'fields' => 'names' ] );
						$options = is_array( $terms ) ? $terms : [];
					}

					$data['attributes'][] = [
						'slug'    => $attr_name,
						'label'   => $label,
						'options' => $options,
					];
				}
			}

			// Variations
			$available_variations = $product->get_available_variations();
			foreach ( $available_variations as $var_data ) {
				$var_obj = wc_get_product( $var_data['variation_id'] );
				if ( ! $var_obj ) {
					continue;
				}

				$data['variations'][] = [
					'id'              => $var_data['variation_id'],
					'sku'             => $var_obj->get_sku(),
					'price'           => (float) $var_obj->get_price(),
					'formatted_price' => $currency_symbol . wc_format_decimal( $var_obj->get_price(), 2 ),
					'is_in_stock'     => $var_obj->is_in_stock(),
					'stock_quantity'  => $var_obj->get_stock_quantity(),
					'attributes'      => $var_data['attributes'] ?? [],
					'image_url'       => $var_data['image']['url'] ?? $image_url,
				];
			}

			if ( ! empty( $data['variations'] ) ) {
				$age_prices = [];
				foreach ( $data['variations'] as $v ) {
					$attr_label = implode( ' / ', array_filter( array_values( (array) ( $v['attributes'] ?? [] ) ) ) );
					$age_prices[] = ( $attr_label ?: ( '#' . $v['id'] ) ) . ': ' . $currency_symbol . $v['price'] . ( $v['is_in_stock'] ? '' : ' [Out of Stock]' );
				}
				$data['age_price_breakdown'] = implode( ', ', array_unique( $age_prices ) );
				$data['formatted_price']     = 'Age-based: ' . $data['age_price_breakdown'];
			}
		}

		$theme_custom = self::get_theme_custom_age_prices( $product->get_id(), (float) ( $product->get_regular_price() ?: $product->get_price() ) );
		if ( ! empty( $theme_custom['age_prices_text'] ) ) {
			$data['age_price_breakdown'] = $theme_custom['age_prices_text'];
			$data['formatted_price']     = 'Age-based: ' . $theme_custom['age_prices_text'];
		}
		if ( ! empty( $theme_custom['colors'] ) ) {
			$data['custom_colors'] = $theme_custom['colors'];
		}

		return $data;
	}

	/**
	 * Validate a product and variation before order drafting or placement.
	 * Returns verified live price, live stock, and exact title.
	 *
	 * @param int   $product_id
	 * @param int   $variation_id
	 * @param int   $quantity
	 * @return array ['valid' => bool, 'product' => WC_Product|null, 'price' => float, 'error' => string]
	 */
	public static function validate_selection( int $product_id, int $variation_id = 0, int $quantity = 1 ): array {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return [ 'valid' => false, 'error' => 'WooCommerce is not active.' ];
		}

		if ( $quantity < 1 ) {
			return [ 'valid' => false, 'error' => 'Quantity must be at least 1.' ];
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== $product->get_status() ) {
			return [ 'valid' => false, 'error' => 'Product not found or unavailable.' ];
		}

		$target_product = $product;

		// If product is variable, require variation
		if ( $product->is_type( 'variable' ) ) {
			if ( empty( $variation_id ) ) {
				return [
					'valid' => false,
					'error' => sprintf( 'Product "%s" requires selecting options (e.g. Size or Color).', $product->get_name() ),
				];
			}

			$variation = wc_get_product( $variation_id );
			if ( ! $variation || ! $variation->is_type( 'variation' ) || $variation->get_parent_id() !== $product_id ) {
				return [ 'valid' => false, 'error' => 'Invalid product variation selected.' ];
			}

			$target_product = $variation;
		}

		// Check stock
		if ( ! $target_product->is_in_stock() ) {
			return [
				'valid' => false,
				'error' => sprintf( '"%s" is currently out of stock.', $target_product->get_name() ),
			];
		}

		// Check stock quantity if managed
		if ( $target_product->managing_stock() ) {
			$stock_qty = $target_product->get_stock_quantity();
			if ( null !== $stock_qty && $stock_qty < $quantity && ! $target_product->backorders_allowed() ) {
				return [
					'valid' => false,
					'error' => sprintf( 'Only %d item(s) available in stock.', $stock_qty ),
				];
			}
		}

		$price = (float) $target_product->get_price();

		return [
			'valid'          => true,
			'product'        => $target_product,
			'parent_product' => $product,
			'price'          => $price,
			'title'          => $target_product->get_name(),
			'error'          => '',
		];
	}

	/**
	 * Sync published WooCommerce products (images, live prices, colors, ages/sizes, stock) into ama_dress_catalog.
	 *
	 * @return array{synced:int, total:int, types:array}
	 */
	public static function sync_to_dress_catalog(): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return [ 'synced' => 0, 'total' => 0, 'types' => [] ];
		}

		$products = wc_get_products( [
			'status'  => 'publish',
			'limit'   => 100,
			'orderby' => 'date',
			'order'   => 'DESC',
		] );

		$catalog = get_option( 'ama_dress_catalog', [] );
		if ( ! is_array( $catalog ) ) {
			$catalog = [];
		}

		$dress_types = get_option( 'ama_dress_types', [ 'Co-ords Set', 'Skirt Set' ] );
		if ( ! is_array( $dress_types ) ) {
			$dress_types = [ 'Co-ords Set', 'Skirt Set' ];
		}

		$existing_by_wc_id = [];
		foreach ( $catalog as $idx => $item ) {
			if ( ! empty( $item['wc_product_id'] ) ) {
				$existing_by_wc_id[ (int) $item['wc_product_id'] ] = $idx;
			}
		}

		$currency_symbol = function_exists( 'get_woocommerce_currency_symbol' )
			? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' )
			: '৳';

		$synced = 0;
		foreach ( $products as $product ) {
			$wc_id     = $product->get_id();
			$image_id  = $product->get_image_id();
			$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'large' ) : '';

			$terms      = get_the_terms( $wc_id, 'product_cat' );
			$dress_type = 'Co-ords Set';
			if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $t ) {
					if ( 'uncategorized' !== $t->slug ) {
						$dress_type = $t->name;
						break;
					}
				}
			}
			if ( ! in_array( $dress_type, $dress_types, true ) ) {
				$dress_types[] = $dress_type;
			}

			$colors     = [];
			$age_prices = [];

			$theme_custom = self::get_theme_custom_age_prices( $wc_id, (float) ( $product->get_regular_price() ?: $product->get_price() ) );
			if ( ! empty( $theme_custom['age_prices_text'] ) ) {
				$age_prices[] = $theme_custom['age_prices_text'];
			}
			if ( ! empty( $theme_custom['colors'] ) ) {
				foreach ( $theme_custom['colors'] as $tc ) {
					$colors[] = $tc . ' (In Stock)';
				}
			}

			if ( empty( $age_prices ) && $product->is_type( 'variable' ) ) {
				foreach ( $product->get_children() as $var_id ) {
					$var = wc_get_product( $var_id );
					if ( ! $var || 'publish' !== $var->get_status() ) {
						continue;
					}
					$attrs     = $var->get_attributes();
					$var_price = $var->get_price();
					$in_stock  = $var->is_in_stock();

					$age_label   = '';
					$color_label = '';
					foreach ( $attrs as $attr_key => $attr_val ) {
						if ( empty( $attr_val ) ) {
							continue;
						}
						$k_low = strtolower( $attr_key );
						if ( str_contains( $k_low, 'color' ) || str_contains( $k_low, 'colour' ) ) {
							$color_label = $attr_val . ( $in_stock ? ' (In Stock)' : ' (Out of Stock)' );
						} else {
							$age_label = $attr_val;
						}
					}
					if ( $color_label && ! in_array( $color_label, $colors, true ) ) {
						$colors[] = $color_label;
					}
					if ( '' !== $var_price ) {
						$label        = $age_label ?: $var->get_name();
						$age_prices[] = $label . ': ' . $currency_symbol . $var_price;
					}
				}
			} elseif ( empty( $age_prices ) ) {
				$p_price = $product->get_price();
				if ( '' !== $p_price ) {
					$age_prices[] = $currency_symbol . $p_price;
				}
			}

			if ( empty( $colors ) ) {
				$color_attr = $product->get_attribute( 'pa_color' ) ?: $product->get_attribute( 'color' );
				$stock_lbl  = $product->is_in_stock() ? 'In Stock' : 'Out of Stock';
				$colors[]   = $color_attr ? ( $color_attr . ' (' . $stock_lbl . ')' ) : $stock_lbl;
			}

			$age_price_text = implode( ', ', array_unique( $age_prices ) );
			$color_text     = implode( ', ', array_unique( $colors ) );
			$short_desc     = trim( wp_strip_all_tags( (string) $product->get_short_description() ) );
			$full_desc      = trim( wp_strip_all_tags( (string) $product->get_description() ) );
			$combined_notes = trim( $short_desc . ( $short_desc && $full_desc ? ' | ' : '' ) . $full_desc );

			$prev_sig = '';
			if ( isset( $existing_by_wc_id[ $wc_id ] ) ) {
				$prev_sig = $catalog[ $existing_by_wc_id[ $wc_id ] ]['ai_visual_signature'] ?? '';
			}

			$entry = [
				'id'                  => 'wc_' . $wc_id,
				'wc_product_id'       => $wc_id,
				'dress_type'          => $dress_type,
				'name'                => $product->get_name(),
				'color'               => $color_text,
				'age_price_text'      => $age_price_text,
				'age'                 => $age_price_text,
				'price'               => (string) $product->get_price(),
				'notes'               => $combined_notes ? wp_trim_words( $combined_notes, 120, '…' ) : '',
				'image_url'           => $image_url ?: '',
				'permalink'           => ! empty( $image_url ) ? self::get_short_readable_link( $wc_id, (string) get_permalink( $wc_id ) ) : '',
				'ai_visual_signature' => $prev_sig,
			];

			if ( isset( $existing_by_wc_id[ $wc_id ] ) ) {
				$catalog[ $existing_by_wc_id[ $wc_id ] ] = $entry;
			} else {
				$catalog[] = $entry;
			}
			$synced++;
		}

		update_option( 'ama_dress_types', array_values( array_unique( $dress_types ) ) );
		update_option( 'ama_dress_catalog', $catalog );

		return [
			'synced' => $synced,
			'total'  => count( $catalog ),
			'types'  => $dress_types,
		];
	}
}


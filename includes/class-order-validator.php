<?php
/**
 * Order details and product availability validator.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

class AMA_Order_Validator {

	/**
	 * Validate complete order draft fields, product stock, and compute totals.
	 *
	 * @param array $items Array of items [{product_id, variation_id, quantity}].
	 * @param array $customer Array with name, phone, address, city.
	 * @return array Validation result with 'valid' (bool), 'errors' (array), 'validated_items' (array), 'totals' (array).
	 */
	public static function validate_draft( array $items, array $customer ): array {
		$errors          = [];
		$validated_items = [];
		$subtotal        = 0.0;

		// 1. Validate Customer Details
		$name = sanitize_text_field( $customer['name'] ?? '' );
		if ( empty( $name ) || mb_strlen( $name ) < 2 ) {
			$errors['name'] = __( 'Customer name is required.', 'ai-messenger-automation' );
		}

		$phone = sanitize_text_field( $customer['phone'] ?? '' );
		$clean_phone = AMA_Security::sanitize_phone( $phone );
		if ( empty( $clean_phone ) || ! AMA_Security::validate_phone( $clean_phone ) ) {
			$errors['phone'] = __( 'A valid contact phone number is required (e.g., 017XXXXXXXX).', 'ai-messenger-automation' );
		}

		$address = sanitize_textarea_field( $customer['address'] ?? '' );
		if ( empty( $address ) || mb_strlen( $address ) < 6 ) {
			$errors['address'] = __( 'Full delivery address is required.', 'ai-messenger-automation' );
		}

		// 2. Validate Items & Stock
		if ( empty( $items ) || ! is_array( $items ) ) {
			$errors['items'] = __( 'No products selected for the order.', 'ai-messenger-automation' );
		} else {
			foreach ( $items as $idx => $item ) {
				$prod_id = absint( $item['product_id'] ?? 0 );
				$var_id  = absint( $item['variation_id'] ?? 0 );
				$qty     = max( 1, absint( $item['quantity'] ?? 1 ) );

				$check = AMA_Product_Manager::validate_selection( $prod_id, $var_id, $qty );

				if ( ! $check['valid'] ) {
					$errors[ 'item_' . $idx ] = $check['error'];
					continue;
				}

				$baby_age         = sanitize_text_field( $item['baby_age'] ?? '' );
				$customer_color   = sanitize_text_field( $item['customer_color'] ?? '' );
				$product_comments = sanitize_textarea_field( $item['product_comments'] ?? '' );
				$design_image     = esc_url_raw( $item['design_image'] ?? '' );

				// Use admin-overridden unit price if explicitly provided; otherwise resolve age-wise price + website discount
				if ( isset( $item['custom_unit_price'] ) && is_numeric( $item['custom_unit_price'] ) && (float) $item['custom_unit_price'] >= 0 ) {
					$unit_price = (float) $item['custom_unit_price'];
				} else {
					$unit_price = AMA_Product_Manager::resolve_age_price( $prod_id, $baby_age, (float) $check['price'] );

					// Apply configured website price discount if enabled
					if ( ! empty( AMA_Settings::get( 'enable_website_discount', 0 ) ) ) {
						$disc_val  = max( 0, (float) AMA_Settings::get( 'website_discount_value', 0 ) );
						$disc_type = (string) AMA_Settings::get( 'website_discount_type', 'percent' );
						if ( $disc_val > 0 ) {
							if ( 'percent' === $disc_type ) {
								$unit_price = max( 0.0, round( $unit_price * ( 1 - min( 100, $disc_val ) / 100 ), 2 ) );
							} else {
								$unit_price = max( 0.0, round( $unit_price - $disc_val, 2 ) );
							}
						}
					}
				}

				$line_total = $unit_price * $qty;
				$subtotal  += $line_total;

				// Reflect customer's chosen color directly in the product title
				$item_title = (string) $check['title'];
				if ( '' !== $customer_color ) {
					if ( preg_match( '/\|\s*(?:রং|কালার)\s*[–\-:].*$/u', $item_title ) ) {
						$item_title = preg_replace( '/\|\s*(?:রং|কালার)\s*[–\-:].*$/u', '| কালার – ' . $customer_color, $item_title );
					} else {
						$item_title .= ' (' . $customer_color . ')';
					}
				}

				$validated_items[] = [
					'product_id'           => $prod_id,
					'variation_id'         => $var_id,
					'name'                 => $item_title,
					'quantity'             => $qty,
					'unit_price'           => $unit_price,
					'line_total'           => $line_total,
					'baby_age'             => $baby_age,
					'customer_color'       => $customer_color,
					'product_comments'     => $product_comments,
					'design_image'         => $design_image,
					'variation_attributes' => $item['variation_attributes'] ?? [],
				];
			}
		}

		// 3. Shipping Calculation
		$city          = sanitize_text_field( $customer['city'] ?? '' );
		$shipping_cost = ( isset( $customer['custom_shipping_cost'] ) && is_numeric( $customer['custom_shipping_cost'] ) && (float) $customer['custom_shipping_cost'] >= 0 )
			? (float) $customer['custom_shipping_cost']
			: self::calculate_shipping_cost( $address, $city );
		$tax_amount    = 0.0;
		$grand_total   = $subtotal + $shipping_cost + $tax_amount;

		return [
			'valid'           => empty( $errors ),
			'errors'          => $errors,
			'validated_items' => $validated_items,
			'totals'          => [
				'subtotal'      => $subtotal,
				'shipping_cost' => $shipping_cost,
				'tax_amount'    => $tax_amount,
				'total'         => $grand_total,
				'currency'      => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'BDT',
			],
		];
	}

	/**
	 * Calculate shipping cost based on delivery destination (Inside vs Outside Dhaka).
	 *
	 * @param string $address Full delivery address.
	 * @param string $city City/district name.
	 * @return float Shipping amount.
	 */
	public static function calculate_shipping_cost( string $address, string $city = '' ): float {
		$inside_cost  = (float) AMA_Settings::get( 'inside_dhaka_shipping_cost', 80.00 );
		$outside_cost = (float) AMA_Settings::get( 'outside_dhaka_shipping_cost', 130.00 );

		$combined_text = mb_strtolower( $city . ' ' . $address );

		// Check if address mentions Dhaka
		if ( str_contains( $combined_text, 'dhaka' ) || str_contains( $combined_text, 'ঢাকা' ) ) {
			return $inside_cost;
		}

		return $outside_cost;
	}
}


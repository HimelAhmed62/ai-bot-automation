<?php
/**
 * Order Draft management and WooCommerce CRUD Order placement.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Order_Manager {

	/**
	 * Create or update active order draft for a conversation.
	 *
	 * @param int    $conversation_id
	 * @param string $psid
	 * @param array  $items
	 * @param array  $customer_details
	 * @return array ['success' => bool, 'draft' => array, 'errors' => array]
	 */
	public static function create_or_update_draft( int $conversation_id, string $psid, array $items, array $customer_details ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_order_drafts';

		// Run validation
		$validation = AMA_Order_Validator::validate_draft( $items, $customer_details );
		if ( ! $validation['valid'] ) {
			AMA_Logger::warning( AMA_Logger::CAT_ORDER_VALIDATION, 'Order draft validation failed.', $validation['errors'], (string) $conversation_id );
			return [
				'success' => false,
				'errors'  => $validation['errors'],
			];
		}

		$totals          = $validation['totals'];
		$validated_items = $validation['validated_items'];

		// Look for existing active draft for this conversation
		$existing_draft = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE conversation_id = %d AND status IN ('drafting', 'review', 'awaiting_confirmation') ORDER BY id DESC LIMIT 1",
				$conversation_id
			),
			ARRAY_A
		);

		$items_json    = wp_json_encode( $validated_items );
		$customer_json = wp_json_encode( $customer_details );

		if ( $existing_draft ) {
			$wpdb->update(
				$table,
				[
					'items_json'            => $items_json,
					'customer_details_json' => $customer_json,
					'subtotal'              => $totals['subtotal'],
					'shipping_cost'         => $totals['shipping_cost'],
					'tax_amount'            => $totals['tax_amount'],
					'total'                 => $totals['total'],
					'currency'              => $totals['currency'],
					'status'                => 'awaiting_confirmation',
					'updated_at'            => current_time( 'mysql' ),
				],
				[ 'id' => $existing_draft['id'] ],
				[ '%s', '%s', '%f', '%f', '%f', '%f', '%s', '%s', '%s' ],
				[ '%d' ]
			);

			$draft_id = (int) $existing_draft['id'];
		} else {
			// Idempotency key per unique conversation draft session
			$idempotency_key = 'draft_' . md5( $conversation_id . '_' . $psid . '_' . microtime( true ) );

			$wpdb->insert(
				$table,
				[
					'conversation_id'       => $conversation_id,
					'psid'                  => $psid,
					'status'                => 'awaiting_confirmation',
					'idempotency_key'       => $idempotency_key,
					'items_json'            => $items_json,
					'customer_details_json' => $customer_json,
					'subtotal'              => $totals['subtotal'],
					'shipping_cost'         => $totals['shipping_cost'],
					'tax_amount'            => $totals['tax_amount'],
					'total'                 => $totals['total'],
					'currency'              => $totals['currency'],
					'created_at'            => current_time( 'mysql' ),
				],
				[ '%d', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%s', '%s' ]
			);

			$draft_id = (int) $wpdb->insert_id;
		}

		$draft = self::get_draft_by_id( $draft_id );

		// Sync/Auto-fill Magic Link record (if theme's Magic Order option is used)
		if ( $draft ) {
			$magic_token = self::sync_magic_link_record( $draft, 0 );
			if ( '' !== $magic_token ) {
				$cd = $draft['customer_details'] ?? [];
				$cd['magic_token'] = $magic_token;
				$cd['magic_url']   = function_exists( 'home_url' ) ? home_url( '/magic/?token=' . $magic_token ) : '';
				$wpdb->update(
					$table,
					[ 'customer_details_json' => wp_json_encode( $cd ) ],
					[ 'id' => $draft_id ],
					[ '%s' ],
					[ '%d' ]
				);
				$draft['customer_details'] = $cd;
			}
		}

		// Sync customer contact details without overwriting the original Facebook profile name
		if ( ! empty( $customer_details['phone'] ) || ! empty( $customer_details['address'] ) || ! empty( $customer_details['city'] ) ) {
			AMA_Customer_Manager::update_customer( $psid, [
				'phone'     => $customer_details['phone'] ?? '',
				'address_1' => $customer_details['address'] ?? '',
				'city'      => $customer_details['city'] ?? '',
			] );
		}

		return [
			'success' => true,
			'draft'   => $draft,
			'errors'  => [],
		];
	}

	/**
	 * Get draft by ID.
	 *
	 * @param int $draft_id
	 * @return array|null
	 */
	public static function get_draft_by_id( int $draft_id ): ?array {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_order_drafts';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $draft_id ), ARRAY_A );

		if ( ! $row ) {
			return null;
		}

		$row['items']            = json_decode( $row['items_json'] ?? '[]', true ) ?: [];
		$row['customer_details'] = json_decode( $row['customer_details_json'] ?? '[]', true ) ?: [];

		return $row;
	}

	/**
	 * Get current active draft for a conversation.
	 *
	 * @param int $conversation_id
	 * @return array|null
	 */
	public static function get_active_draft( int $conversation_id ): ?array {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_order_drafts';
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE conversation_id = %d AND status IN ('drafting', 'review', 'awaiting_confirmation') ORDER BY id DESC LIMIT 1",
				$conversation_id
			),
			ARRAY_A
		);

		if ( ! $row ) {
			return null;
		}

		$row['items']            = json_decode( $row['items_json'] ?? '[]', true ) ?: [];
		$row['customer_details'] = json_decode( $row['customer_details_json'] ?? '[]', true ) ?: [];

		return $row;
	}

	/**
	 * Format complete order summary in customer's preferred language.
	 *
	 * @param array  $draft
	 * @param string $language 'bn' or 'en'.
	 * @return string Formatted message.
	 */
	public static function format_order_summary( array $draft, string $language = 'bn' ): string {
		$items    = $draft['items'] ?? [];
		$customer = $draft['customer_details'] ?? [];
		$symbol   = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '৳';

		if ( 'bn' === $language ) {
			$lines   = [];
			$lines[] = "📋 আপনার অর্ডারের বিবরণ (Order Summary):";
			$lines[] = "━━━━━━━━━━━━━━━━━━━━";

			foreach ( $items as $it ) {
				$var_info = '';
				if ( ! empty( $it['variation_attributes'] ) && is_array( $it['variation_attributes'] ) ) {
					$attrs = [];
					foreach ( $it['variation_attributes'] as $k => $v ) {
						$attrs[] = esc_html( $v );
					}
					$var_info = ' (' . implode( ', ', $attrs ) . ')';
				}
				$lines[] = sprintf( "🛍️ %s%s x %d = %s%s", $it['name'], $var_info, $it['quantity'], $symbol, wc_format_decimal( $it['line_total'], 2 ) );
				if ( ! empty( $it['baby_age'] ) ) {
					$lines[] = "   📏 বয়স / সাইজ: " . $it['baby_age'];
				}
				if ( ! empty( $it['customer_color'] ) ) {
					$lines[] = "   🎨 কালার: " . $it['customer_color'];
				}
				if ( ! empty( $it['product_comments'] ) ) {
					$lines[] = "   📝 কাস্টম নোট: " . $it['product_comments'];
				}
			}

			$lines[] = "────────────────────";
			$lines[] = sprintf( "পণ্য মূল্য (Subtotal): %s%s", $symbol, wc_format_decimal( $draft['subtotal'], 2 ) );
			$lines[] = sprintf( "ডেলিভারি চার্জ (Shipping): %s%s", $symbol, wc_format_decimal( $draft['shipping_cost'], 2 ) );
			$lines[] = sprintf( "সর্বমোট (Total): %s%s", $symbol, wc_format_decimal( $draft['total'], 2 ) );
			$lines[] = "━━━━━━━━━━━━━━━━━━━━";
			$lines[] = "👤 ডেলিভারি তথ্য:";
			$lines[] = "নাম: " . ( $customer['name'] ?? '' );
			$lines[] = "মোবাইল: " . ( $customer['phone'] ?? '' );
			$lines[] = "ঠিকানা: " . ( $customer['address'] ?? '' );
			$lines[] = "পেমেন্ট: ক্যাশ অন ডেলিভারি (Cash on Delivery)";
			$lines[] = "━━━━━━━━━━━━━━━━━━━━";

			$prompt = AMA_Settings::get( 'confirmation_prompt_bn' ) ?: "আপনি কি এই অর্ডারটি কনফার্ম করতে চান? (হ্যাঁ / না)";
			$lines[] = "\n" . $prompt;

			return implode( "\n", $lines );
		}

		// English format
		$lines   = [];
		$lines[] = "📋 Order Summary:";
		$lines[] = "━━━━━━━━━━━━━━━━━━━━";

		foreach ( $items as $it ) {
			$lines[] = sprintf( "🛍️ %s x %d = %s%s", $it['name'], $it['quantity'], $symbol, wc_format_decimal( $it['line_total'], 2 ) );
		}

		$lines[] = "────────────────────";
		$lines[] = sprintf( "Subtotal: %s%s", $symbol, wc_format_decimal( $draft['subtotal'], 2 ) );
		$lines[] = sprintf( "Shipping: %s%s", $symbol, wc_format_decimal( $draft['shipping_cost'], 2 ) );
		$lines[] = sprintf( "Total: %s%s", $symbol, wc_format_decimal( $draft['total'], 2 ) );
		$lines[] = "━━━━━━━━━━━━━━━━━━━━";
		$lines[] = "👤 Delivery Details:";
		$lines[] = "Name: " . ( $customer['name'] ?? '' );
		$lines[] = "Phone: " . ( $customer['phone'] ?? '' );
		$lines[] = "Address: " . ( $customer['address'] ?? '' );
		$lines[] = "Payment: Cash on Delivery";
		$lines[] = "━━━━━━━━━━━━━━━━━━━━";

		$prompt = AMA_Settings::get( 'confirmation_prompt_en' ) ?: "Would you like to confirm this order? (Yes / No)";
		$lines[] = "\n" . $prompt;

		return implode( "\n", $lines );
	}

	/**
	 * Create WooCommerce order using WooCommerce CRUD API after explicit confirmation.
	 * Includes idempotency check and live revalidation.
	 *
	 * @param int $draft_id Order draft ID.
	 * @return array ['success' => bool, 'order_id' => int, 'error' => string]
	 */
	public static function create_wc_order_from_draft( int $draft_id ): array {
		global $wpdb;

		$drafts_table = $wpdb->prefix . 'ama_order_drafts';
		$draft        = self::get_draft_by_id( $draft_id );

		if ( ! $draft ) {
			return [
				'success' => false,
				'error'   => 'Draft order not found.',
			];
		}

		// Idempotency: If order was already placed, return the existing order ID immediately
		if ( 'placed' === $draft['status'] && ! empty( $draft['wc_order_id'] ) ) {
			return [
				'success'  => true,
				'order_id' => (int) $draft['wc_order_id'],
			];
		}

		if ( ! function_exists( 'wc_create_order' ) ) {
			return [
				'success' => false,
				'error'   => 'WooCommerce order creation function is not available.',
			];
		}

		// Revalidate stock & live availability one final time before placing order
		$items    = $draft['items'];
		$customer = $draft['customer_details'];

		$validation = AMA_Order_Validator::validate_draft( $items, $customer );
		if ( ! $validation['valid'] ) {
			$first_error = reset( $validation['errors'] );
			$wpdb->update( $drafts_table, [ 'status' => 'failed', 'error_message' => $first_error ], [ 'id' => $draft_id ] );
			AMA_Logger::error( AMA_Logger::CAT_ORDER_CREATION, 'Final stock/price check failed: ' . $first_error, $validation['errors'], (string) $draft_id );
			return [
				'success' => false,
				'error'   => $first_error,
			];
		}

		try {
			// Create WC_Order object
			$order = wc_create_order();
			if ( is_wp_error( $order ) || ! is_a( $order, 'WC_Order' ) ) {
				throw new Exception( 'Failed to initialize WC_Order.' );
			}

			// Add line items
			foreach ( $validation['validated_items'] as $it ) {
				$prod_to_add = ! empty( $it['variation_id'] ) ? wc_get_product( $it['variation_id'] ) : wc_get_product( $it['product_id'] );
				if ( ! $prod_to_add ) {
					throw new Exception( sprintf( 'Could not load product ID %d', $it['product_id'] ) );
				}

				$item_id = $order->add_product( $prod_to_add, $it['quantity'], [
					'subtotal' => $it['unit_price'] * $it['quantity'],
					'total'    => $it['unit_price'] * $it['quantity'],
				] );

				if ( ! $item_id ) {
					throw new Exception( sprintf( 'Failed to add item %s to order.', $it['name'] ) );
				}

				// Persist custom title (with customer's chosen color), age, color, measurements/comments & design image
				$line_item = method_exists( $order, 'get_item' ) ? $order->get_item( $item_id ) : null;
				if ( $line_item ) {
					if ( ! empty( $it['name'] ) ) {
						$line_item->set_name( sanitize_text_field( $it['name'] ) );
					}
					if ( ! empty( $it['baby_age'] ) ) {
						$line_item->add_meta_data( 'বয়স (Age)', sanitize_text_field( $it['baby_age'] ) );
					}
					if ( ! empty( $it['customer_color'] ) ) {
						$line_item->add_meta_data( 'কালার (Color)', sanitize_text_field( $it['customer_color'] ) );
					}
					if ( ! empty( $it['product_comments'] ) ) {
						$cmt = sanitize_textarea_field( $it['product_comments'] );
						$line_item->add_meta_data( 'কাস্টম কমেন্ট / নির্দেশনা', $cmt );
						$line_item->add_meta_data( '_iche_item_comment', $cmt );
					}
					if ( ! empty( $it['design_image'] ) ) {
						$d_img = self::maybe_sideload_reference_image( (string) $it['design_image'] );
						if ( '' !== $d_img ) {
							$line_item->add_meta_data( 'ডিজাইন রেফারেন্স ইমেজ', $d_img );
							$line_item->add_meta_data( '_iche_design_image_url', $d_img );
						}
					}
					$line_item->save();
				}
			}

			// Set customer address details
			$name_parts = explode( ' ', trim( $customer['name'] ?? '' ), 2 );
			$first_name = $name_parts[0] ?? '';
			$last_name  = $name_parts[1] ?? '';

			$address_data = [
				'first_name' => $first_name,
				'last_name'  => $last_name,
				'phone'      => $customer['phone'] ?? '',
				'email'      => $customer['email'] ?? '',
				'address_1'  => $customer['address'] ?? '',
				'city'       => $customer['city'] ?? 'Dhaka',
				'country'    => 'BD',
			];

			$order->set_address( $address_data, 'billing' );
			$order->set_address( $address_data, 'shipping' );

			// Add shipping item
			$shipping_cost = (float) $validation['totals']['shipping_cost'];
			if ( $shipping_cost > 0 ) {
				$shipping_item = new WC_Order_Item_Shipping();
				$shipping_item->set_method_title( __( 'Standard Delivery', 'ai-messenger-automation' ) );
				$shipping_item->set_method_id( 'flat_rate' );
				$shipping_item->set_total( $shipping_cost );
				$order->add_item( $shipping_item );
			}

			// Payment method: Cash on Delivery
			if ( AMA_Settings::get( 'enable_cod', 1 ) ) {
				$order->set_payment_method( 'cod' );
				$order->set_payment_method_title( __( 'Cash on Delivery', 'ai-messenger-automation' ) );
			}

			// Order Metadata & Tracking
			$order->update_meta_data( '_ama_psid', $draft['psid'] );
			$order->update_meta_data( '_ama_conversation_id', $draft['conversation_id'] );
			$order->update_meta_data( '_ama_order_draft_id', $draft['id'] );
			$order->update_meta_data( '_ama_source', 'Facebook Messenger' );

			// Courier & Private Staff-Only Notes (compatible with Magic Order & WooCommerce staff notes)
			$courier_note = trim( (string) ( $customer['courier_note'] ?? '' ) );
			if ( '' !== $courier_note ) {
				$order->update_meta_data( '_iche_courier_note', sanitize_textarea_field( $courier_note ) );
				$order->set_customer_note( sanitize_textarea_field( $courier_note ) );
			}
			$private_note = trim( (string) ( $customer['private_note'] ?? '' ) );
			if ( '' !== $private_note ) {
				$order->update_meta_data( '_iche_private_note', sanitize_textarea_field( $private_note ) );
				$order->add_order_note( sprintf( '[Private Staff Note] %s', sanitize_textarea_field( $private_note ) ), 0, false );
			}

			// Notes
			/* translators: 1: Draft order ID, 2: Customer Facebook PSID. */
			$order->add_order_note( sprintf( __( 'Order placed automatically via Ai Bot automation (Draft ID #%1$d, PSID: %2$s).', 'ai-messenger-automation' ), $draft_id, $draft['psid'] ) );

			// Recalculate totals
			$order->calculate_totals();

			// Set configured default status
			$target_status = AMA_Settings::get( 'default_order_status', 'wc-on-hold' );
			$target_status = str_replace( 'wc-', '', $target_status );
			$order->set_status( $target_status, __( 'Order created from Messenger conversation.', 'ai-messenger-automation' ) );

			$order_id = $order->save();

			if ( ! $order_id ) {
				throw new Exception( 'Failed to save WooCommerce order.' );
			}

			// Mark draft as placed
			$wpdb->update(
				$drafts_table,
				[
					'status'        => 'placed',
					'wc_order_id'   => $order_id,
					'placed_at'     => current_time( 'mysql' ),
					'error_message' => null,
				],
				[ 'id' => $draft_id ],
				[ '%s', '%d', '%s', '%s' ],
				[ '%d' ]
			);

			// Update linked Magic Link record with WooCommerce Order ID
			self::sync_magic_link_record( $draft, (int) $order_id );

			AMA_Logger::info( AMA_Logger::CAT_ORDER_CREATION, sprintf( 'WooCommerce order #%d successfully created from Draft #%d.', $order_id, $draft_id ), null, (string) $order_id );

			return [
				'success'  => true,
				'order_id' => $order_id,
			];
		} catch ( Throwable $e ) {
			$error_message = $e->getMessage();
			AMA_Logger::error( AMA_Logger::CAT_ORDER_CREATION, 'WooCommerce order creation failed: ' . $error_message, [ 'draft_id' => $draft_id ] );

			$wpdb->update(
				$drafts_table,
				[
					'status'        => 'failed',
					'error_message' => substr( $error_message, 0, 500 ),
				],
				[ 'id' => $draft_id ],
				[ '%s', '%s' ],
				[ '%d' ]
			);

			return [
				'success' => false,
				'error'   => $error_message,
			];
		}
	}

	/**
	 * Auto-fill & sync a Magic Link record in `_iche_magic_links` so Magic Portal & staff notes
	 * always have the relevant product, customer color, age, body/measurement comments & private note.
	 */
	public static function sync_magic_link_record( array $draft, int $wc_order_id = 0 ): string {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) || ! function_exists( 'wc_get_product' ) ) {
			return '';
		}

		$items    = $draft['items'] ?? [];
		$customer = $draft['customer_details'] ?? [];
		if ( empty( $items ) ) {
			return '';
		}

		$formatted_items = [];
		foreach ( $items as $it ) {
			$pid  = absint( $it['product_id'] ?? 0 );
			$prod = $pid > 0 ? wc_get_product( $pid ) : null;
			$img  = ( $prod && $prod->get_image_id() ) ? ( wp_get_attachment_image_url( $prod->get_image_id(), 'medium' ) ?: '' ) : '';

			$age_val     = sanitize_text_field( $it['baby_age'] ?? '' );
			$color_val   = sanitize_text_field( $it['customer_color'] ?? '' );
			$comment_val = sanitize_textarea_field( $it['product_comments'] ?? '' );
			if ( '' === $comment_val ) {
				$auto_parts = array_filter( [
					$age_val ? ( 'বয়স/সাইজ: ' . $age_val ) : '',
					$color_val ? ( 'কালার: ' . $color_val ) : '',
				] );
				$comment_val = implode( ' | ', $auto_parts );
			}

			$formatted_items[] = [
				'product_id'      => $pid,
				'product_title'   => sanitize_text_field( $it['name'] ?? ( $prod ? $prod->get_name() : 'Dress' ) ),
				'product_image'   => $img,
				'regular_price'   => $prod ? (float) $prod->get_regular_price() : (float) ( $it['unit_price'] ?? 0 ),
				'custom_price'    => (float) ( $it['unit_price'] ?? 0 ),
				'quantity'        => max( 1, absint( $it['quantity'] ?? 1 ) ),
				'subtotal'        => (float) ( $it['line_total'] ?? 0 ),
				'size'            => $age_val,
				'color'           => $color_val,
				'design_image'    => esc_url_raw( $it['design_image'] ?? '' ),
				'design_image_id' => 0,
				'comment'         => $comment_val,
			];
		}

		$first_it = $formatted_items[0];
		$token    = ! empty( $customer['magic_token'] )
			? sanitize_text_field( $customer['magic_token'] )
			: substr( md5( 'ama_' . ( $draft['id'] ?? uniqid() ) . '_' . ( $draft['psid'] ?? '' ) ), 0, 8 );

		$private_note = trim( (string) ( $customer['private_note'] ?? '' ) );
		if ( '' === $private_note ) {
			$auto_notes = array_filter( [
				'FB Messenger AI Order',
				! empty( $first_it['size'] ) ? ( 'Age/Size: ' . $first_it['size'] ) : '',
				! empty( $first_it['color'] ) ? ( 'Color: ' . $first_it['color'] ) : '',
				! empty( $first_it['comment'] ) ? ( 'Measurements/Notes: ' . $first_it['comment'] ) : '',
			] );
			$private_note = implode( ' | ', $auto_notes );
		}

		$courier_note = trim( (string) ( $customer['courier_note'] ?? '' ) );
		if ( '' === $courier_note ) {
			$courier_note = (string) ( $first_it['comment'] ?? '' );
		}

		$magic_data = [
			'token'            => $token,
			'type'             => 'magic_link',
			'items'            => $formatted_items,
			'items_count'      => count( $formatted_items ),
			'product_id'       => $first_it['product_id'],
			'product_title'    => $first_it['product_title'],
			'product_image'    => $first_it['product_image'],
			'regular_price'    => $first_it['regular_price'],
			'custom_price'     => (float) ( $draft['subtotal'] ?? 0 ),
			'quantity'         => array_sum( array_column( $formatted_items, 'quantity' ) ),
			'delivery_charge'  => (float) ( $draft['shipping_cost'] ?? 0 ),
			'total'            => (float) ( $draft['total'] ?? 0 ),
			'customer_name'    => sanitize_text_field( $customer['name'] ?? '' ),
			'customer_phone'   => sanitize_text_field( $customer['phone'] ?? '' ),
			'customer_address' => sanitize_textarea_field( $customer['address'] ?? '' ),
			'customer_city'    => sanitize_text_field( $customer['city'] ?? 'Dhaka' ),
			'courier_note'     => sanitize_textarea_field( $courier_note ),
			'private_note'     => sanitize_textarea_field( $private_note ),
			'customer_note'    => sanitize_textarea_field( $courier_note ),
			'created_at'       => current_time( 'mysql' ),
			'creator'          => 'Ai Bot automation',
			'status'           => $wc_order_id > 0 ? 'ordered' : 'active',
			'order_id'         => $wc_order_id,
		];

		$all_links = get_option( '_iche_magic_links', [] );
		if ( ! is_array( $all_links ) ) {
			$all_links = [];
		}
		$all_links[ $token ] = $magic_data;
		if ( count( $all_links ) > 250 ) {
			$all_links = array_slice( $all_links, -250, null, true );
		}
		update_option( '_iche_magic_links', $all_links, false );

		return $token;
	}

	/**
	 * Download an external Facebook CDN image to WordPress uploads so order reference images never expire.
	 */
	private static function maybe_sideload_reference_image( string $url ): string {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			return '';
		}
		if ( function_exists( 'home_url' ) ) {
			$site_host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
			$url_host  = (string) wp_parse_url( $url, PHP_URL_HOST );
			if ( '' !== $site_host && $site_host === $url_host ) {
				return $url;
			}
		}
		if ( ! function_exists( 'wp_remote_get' ) || ! function_exists( 'wp_upload_bits' ) ) {
			return $url;
		}
		$http_get = function_exists( 'wp_safe_remote_get' ) ? 'wp_safe_remote_get' : 'wp_remote_get';
		$res      = $http_get( $url, [ 'timeout' => 15, 'sslverify' => true ] );
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return $url;
		}
		$body = wp_remote_retrieve_body( $res );
		if ( empty( $body ) || strlen( $body ) > 5 * 1024 * 1024 ) {
			return $url;
		}
		if ( function_exists( 'getimagesizefromstring' ) && false === @getimagesizefromstring( $body ) ) {
			return $url;
		}
		$mime = (string) wp_remote_retrieve_header( $res, 'content-type' );
		$ext  = str_contains( $mime, 'png' ) ? 'png' : ( str_contains( $mime, 'webp' ) ? 'webp' : 'jpg' );
		$up   = wp_upload_bits( 'ama-ref-' . substr( md5( $url ), 0, 10 ) . '.' . $ext, null, $body );
		if ( empty( $up['error'] ) && ! empty( $up['url'] ) ) {
			return esc_url_raw( $up['url'] );
		}
		return $url;
	}
}


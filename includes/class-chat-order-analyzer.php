<?php
/**
 * Chat Order Analyzer: Extracts manual order details from agent/customer conversations
 * and stores them separately in ama_order_drafts with status 'manual_extracted'.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Chat_Order_Analyzer {

	const STATUS_MANUAL_EXTRACTED = 'manual_extracted';

	/**
	 * Analyze a conversation's recent messages and extract manual order details.
	 *
	 * @param int  $conv_id Conversation ID.
	 * @param bool $use_ai  Whether to also attempt AI-assisted JSON extraction.
	 * @return array{success:bool, extracted:array, draft_id:int, message:string}
	 */
	public static function analyze_and_save( int $conv_id, bool $use_ai = false ): array {
		global $wpdb;

		$conv_table   = $wpdb->prefix . 'ama_conversations';
		$msg_table    = $wpdb->prefix . 'ama_messages';
		$draft_table  = $wpdb->prefix . 'ama_order_drafts';

		$conv = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$conv_table} WHERE id = %d", $conv_id ), ARRAY_A );
		if ( ! $conv ) {
			return [
				'success'   => false,
				'extracted' => [],
				'draft_id'  => 0,
				'message'   => __( 'Conversation not found.', 'ai-messenger-automation' ),
			];
		}

		$messages = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT direction, sender_type, message_text, created_at FROM {$msg_table} WHERE conversation_id = %d AND message_text IS NOT NULL AND message_text != '' ORDER BY created_at DESC, id DESC LIMIT 30",
				$conv_id
			),
			ARRAY_A
		) ?: [];

		if ( empty( $messages ) ) {
			return [
				'success'   => false,
				'extracted' => [],
				'draft_id'  => 0,
				'message'   => __( 'No messages to analyze.', 'ai-messenger-automation' ),
			];
		}

		$messages  = array_reverse( $messages );
		$extracted = self::extract_from_messages( $messages, $conv );

		if ( $use_ai && class_exists( 'AMA_AI_Engine' ) ) {
			$ai_refined = self::try_ai_extraction( $messages, $conv );
			if ( ! empty( $ai_refined ) ) {
				foreach ( [ 'name', 'phone', 'address', 'items_note' ] as $k ) {
					if ( ! empty( $ai_refined[ $k ] ) ) {
						$extracted[ $k ] = $ai_refined[ $k ];
					}
				}
				if ( ! empty( $ai_refined['total'] ) && (float) $ai_refined['total'] > 0 ) {
					$extracted['total'] = (float) $ai_refined['total'];
				}
			}
		}

		// Require at least a phone number or (address + items_note) to consider it an order
		if ( empty( $extracted['phone'] ) && ( empty( $extracted['address'] ) || empty( $extracted['items_note'] ) ) ) {
			return [
				'success'   => false,
				'extracted' => $extracted,
				'draft_id'  => 0,
				'message'   => __( 'No manual order details (phone/address) detected in this chat yet.', 'ai-messenger-automation' ),
			];
		}

		$psid = (string) $conv['psid'];

		// Sync customer contact details if we found phone/address (preserve original Facebook profile name)
		if ( class_exists( 'AMA_Customer_Manager' ) && ! empty( $psid ) ) {
			$cust_update = [];
			if ( ! empty( $extracted['phone'] ) ) {
				$cust_update['phone'] = $extracted['phone'];
			}
			if ( ! empty( $extracted['address'] ) ) {
				$cust_update['address_1'] = $extracted['address'];
			}
			if ( ! empty( $cust_update ) ) {
				AMA_Customer_Manager::update_customer( $psid, $cust_update );
			}
		}

		// Do not overwrite an already placed WooCommerce order
		$existing_placed = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$draft_table} WHERE conversation_id = %d AND status = 'placed' LIMIT 1",
				$conv_id
			)
		);

		$existing_manual_id = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$draft_table} WHERE conversation_id = %d AND status = %s ORDER BY id DESC LIMIT 1",
				$conv_id,
				self::STATUS_MANUAL_EXTRACTED
			)
		);

		$customer_json = wp_json_encode( [
			'name'    => $extracted['name'],
			'phone'   => $extracted['phone'],
			'address' => $extracted['address'],
			'source'  => 'manual_chat_analysis',
		] );

		$items_json = wp_json_encode( [
			[
				'name'     => $extracted['items_note'] ?: __( 'Manual Chat Order', 'ai-messenger-automation' ),
				'quantity' => $extracted['quantity'],
				'total'    => $extracted['total'],
			],
		] );

		$total_val = (float) $extracted['total'];
		$ship_val  = (float) $extracted['shipping_cost'];
		$sub_val   = max( 0, $total_val - $ship_val );

		if ( $existing_manual_id > 0 ) {
			$wpdb->update(
				$draft_table,
				[
					'items_json'            => $items_json,
					'customer_details_json' => $customer_json,
					'subtotal'              => $sub_val,
					'shipping_cost'         => $ship_val,
					'total'                 => $total_val,
				],
				[ 'id' => $existing_manual_id ],
				[ '%s', '%s', '%f', '%f', '%f' ],
				[ '%d' ]
			);
			$draft_id = $existing_manual_id;
		} else {
			$wpdb->insert(
				$draft_table,
				[
					'conversation_id'       => $conv_id,
					'psid'                  => $psid,
					'status'                => self::STATUS_MANUAL_EXTRACTED,
					'idempotency_key'       => 'manual_' . $conv_id . '_' . md5( $customer_json . $items_json ),
					'items_json'            => $items_json,
					'customer_details_json' => $customer_json,
					'subtotal'              => $sub_val,
					'shipping_cost'         => $ship_val,
					'tax_amount'            => 0,
					'total'                 => $total_val,
					'currency'              => 'BDT',
					'created_at'            => current_time( 'mysql' ),
				],
				[ '%d', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%s', '%s' ]
			);
			$draft_id = (int) $wpdb->insert_id;
		}

		return [
			'success'         => true,
			'extracted'       => $extracted,
			'draft_id'        => $draft_id,
			'has_placed_wc'   => ! empty( $existing_placed ),
			'message'         => __( 'Manual order details extracted and saved.', 'ai-messenger-automation' ),
		];
	}

	/**
	 * Fast regex/heuristic extractor for Bangla, Banglish, and English Messenger chats.
	 *
	 * @param array $messages Conversation messages.
	 * @param array $conv     Conversation row.
	 * @return array
	 */
	public static function extract_from_messages( array $messages, array $conv ): array {
		$name       = ( ! empty( $conv['customer_name'] ) && ! in_array( $conv['customer_name'], [ 'Guest', 'Guest Customer', 'Customer' ], true ) )
			? trim( (string) $conv['customer_name'] )
			: '';
		$phone      = '';
		$address    = '';
		$items_list = [];
		$total      = 0.0;
		$quantity   = 1;

		$bn_digits = [ '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ];
		$en_digits = [ '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ];

		foreach ( $messages as $m ) {
			$raw = trim( (string) ( $m['message_text'] ?? '' ) );
			if ( '' === $raw ) {
				continue;
			}

			$normalized = str_replace( $bn_digits, $en_digits, $raw );
			$lines      = preg_split( '/\r\n|\r|\n/', $normalized );

			foreach ( $lines as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}

				// 1. BD Mobile Phone (01XXXXXXXXX or +8801XXXXXXXXX)
				if ( preg_match( '/(?:\+?88)?(01[3-9]\d{8})\b/', preg_replace( '/[\s\-]+/', '', $line ), $pm ) ) {
					$phone = $pm[1];
				}

				// 2. Labeled Name
				if ( preg_match( '/^(?:name|নাম|customer\s*name)\s*[:\-]\s*(.+)$/iu', $line, $nm ) ) {
					$name = sanitize_text_field( trim( $nm[1] ) );
				}

				// 3. Labeled Address or Address Keywords
				if ( preg_match( '/^(?:address|delivery\s*address|location|ঠিকানা|ডেলিভারি\s*ঠিকানা)\s*[:\-]\s*(.+)$/iu', $line, $am ) ) {
					$address = sanitize_text_field( trim( $am[1] ) );
				} elseif ( empty( $address ) && preg_match( '/\b(?:dhaka|mirpur|uttara|dhanmondi|banani|gulshan|mohammadpur|bashundhara|chattogram|chittagong|sylhet|rajshahi|khulna|barishal|cumilla|gazipur|narayanganj|savar|road|house|sector|block|thana|জেলা|থানা|রোড|বাসা|মিরপুর|উত্তরা|ধানমন্ডি|ঢাকা)\b/iu', $line ) ) {
					// Avoid capturing long AI greeting paragraphs
					if ( mb_strlen( $line ) <= 180 && ( 'incoming' === $m['direction'] || 'human_agent' === $m['sender_type'] ) ) {
						$address = sanitize_text_field( $line );
					}
				}

				// 4. Labeled Product / Order Item
				if ( preg_match( '/^(?:product|item|items|order|size|পণ্য|আইটেম|অর্ডার|সাইজ)\s*[:\-]\s*(.+)$/iu', $line, $im ) ) {
					$items_list[] = sanitize_text_field( trim( $im[1] ) );
				} elseif ( ( 'incoming' === $m['direction'] || 'human_agent' === $m['sender_type'] ) && preg_match( '/\b(?:\d+\s*(?:pcs|pc|ta|ti|টা|টি|পিস)|size\s*[:\-]?\s*\w+|frock|panjabi|kurti|co-?ords|shirt|pant|ফ্রক|পাঞ্জাবি|জামা|সেট)\b/iu', $line ) ) {
					if ( mb_strlen( $line ) <= 140 ) {
						$items_list[] = sanitize_text_field( $line );
					}
				}

				// 5. Total / Price amount
				if ( preg_match( '/(?:total|মোট|সর্বমোট|bill|বিল|amount|price|দাম)\s*[:\-]?\s*(?:৳|tk|bdt|টাকা)?\s*(\d{2,6})/iu', $line, $tm ) ) {
					$total = (float) $tm[1];
				} elseif ( 0.0 === $total && preg_match( '/(?:৳\s*(\d{2,6})|(\d{2,6})\s*(?:tk|bdt|টাকা))/iu', $line, $pm2 ) ) {
					$total = (float) ( ! empty( $pm2[1] ) ? $pm2[1] : $pm2[2] );
				}
			}
		}

		$inside_rate  = (float) AMA_Settings::get( 'shipping_inside_dhaka', 80 );
		$outside_rate = (float) AMA_Settings::get( 'shipping_outside_dhaka', 130 );
		$is_dhaka     = ! empty( $address ) && (bool) preg_match( '/dhaka|ঢাকা|mirpur|uttara|dhanmondi|gulshan|banani|mohammadpur|bashundhara|savar/iu', $address );
		$shipping     = $is_dhaka ? $inside_rate : $outside_rate;

		$items_note = ! empty( $items_list ) ? implode( ' | ', array_unique( array_slice( $items_list, 0, 3 ) ) ) : '';

		return [
			'name'          => $name ?: __( 'Guest Customer', 'ai-messenger-automation' ),
			'phone'         => $phone,
			'address'       => $address,
			'items_note'    => $items_note,
			'quantity'      => $quantity,
			'shipping_cost' => $shipping,
			'total'         => $total,
		];
	}

	/**
	 * Optional AI-assisted structured extraction for messy unstructured conversations.
	 *
	 * @param array $messages
	 * @param array $conv
	 * @return array
	 */
	private static function try_ai_extraction( array $messages, array $conv ): array {
		$transcript_lines = [];
		foreach ( array_slice( $messages, -15 ) as $m ) {
			$who = ( 'incoming' === $m['direction'] ) ? 'Customer' : 'Agent';
			$transcript_lines[] = $who . ': ' . $m['message_text'];
		}

		$prompt = "Extract the confirmed or discussed manual order details from this Messenger chat into strict JSON ONLY (no markdown, no explanation). Keys: {\"name\":\"\",\"phone\":\"\",\"address\":\"\",\"items_note\":\"\",\"total\":0}.\n\nChat:\n" . implode( "\n", $transcript_lines );

		try {
			$engine   = new AMA_AI_Engine();
			$response = $engine->generate_reply(
				[ [ 'role' => 'user', 'content' => $prompt ] ],
				'You are a strict JSON data extractor. Return only valid JSON.'
			);

			$raw_text = trim( (string) ( $response['text'] ?? '' ) );
			$raw_text = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', $raw_text );
			$decoded  = json_decode( $raw_text, true );

			if ( is_array( $decoded ) ) {
				return [
					'name'       => sanitize_text_field( (string) ( $decoded['name'] ?? '' ) ),
					'phone'      => sanitize_text_field( (string) ( $decoded['phone'] ?? '' ) ),
					'address'    => sanitize_textarea_field( (string) ( $decoded['address'] ?? '' ) ),
					'items_note' => sanitize_text_field( (string) ( $decoded['items_note'] ?? '' ) ),
					'total'      => (float) ( $decoded['total'] ?? 0 ),
				];
			}
		} catch ( \Throwable $e ) {
			// Fall back silently to heuristic extraction
		}

		return [];
	}
}

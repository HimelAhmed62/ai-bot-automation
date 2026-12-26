<?php
/**
 * Conversation State Machine and Context Manager.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Conversation_Manager {

	// 13 Official States
	const STATE_NEW                      = 'NEW';
	const STATE_GREETING                 = 'GREETING';
	const STATE_PRODUCT_DISCOVERY        = 'PRODUCT_DISCOVERY';
	const STATE_PRODUCT_SELECTED         = 'PRODUCT_SELECTED';
	const STATE_COLLECTING_NAME          = 'COLLECTING_NAME';
	const STATE_COLLECTING_PHONE         = 'COLLECTING_PHONE';
	const STATE_COLLECTING_ADDRESS       = 'COLLECTING_ADDRESS';
	const STATE_COLLECTING_ORDER_DETAILS = 'COLLECTING_ORDER_DETAILS';
	const STATE_ORDER_REVIEW             = 'ORDER_REVIEW';
	const STATE_AWAITING_CONFIRMATION    = 'AWAITING_CONFIRMATION';
	const STATE_ORDER_CREATED            = 'ORDER_CREATED';
	const STATE_HUMAN_HANDOVER           = 'HUMAN_HANDOVER';
	const STATE_CANCELLED                = 'CANCELLED';

	/**
	 * Get or create conversation record for PSID.
	 *
	 * @param string $psid Facebook PSID.
	 * @return array Conversation row.
	 */
	public static function get_or_create( string $psid ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_conversations';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE psid = %s", $psid ), ARRAY_A );

		if ( $row ) {
			if ( empty( $row['customer_name'] ) || in_array( $row['customer_name'], [ 'Guest', 'Guest Customer' ], true ) ) {
				$cust = AMA_Customer_Manager::get_or_create( $psid );
				$resolved_name = ! empty( $cust['full_name'] ) ? $cust['full_name'] : trim( ( $cust['first_name'] ?? '' ) . ' ' . ( $cust['last_name'] ?? '' ) );
				if ( ! empty( $resolved_name ) ) {
					$wpdb->update( $table, [ 'customer_name' => $resolved_name ], [ 'id' => $row['id'] ], [ '%s' ], [ '%d' ] );
					$row['customer_name'] = $resolved_name;
				}
			}
			return $row;
		}

		// Ensure customer record exists
		$customer = AMA_Customer_Manager::get_or_create( $psid );

		$data = [
			'psid'               => $psid,
			'customer_id'        => $customer['id'] ?? null,
			'customer_name'      => $customer['full_name'] ?? null,
			'status'             => 'active',
			'current_state'      => self::STATE_NEW,
			'preferred_language' => $customer['preferred_language'] ?? 'bn',
			'human_takeover'     => 0,
			'last_message_at'    => current_time( 'mysql' ),
			'created_at'         => current_time( 'mysql' ),
		];

		$inserted = $wpdb->insert( $table, $data );
		$id       = (int) $wpdb->insert_id;

		if ( ! $inserted || empty( $id ) ) {
			// In case of concurrent request or duplicate PSID, re-query
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE psid = %s", $psid ), ARRAY_A );
			if ( $row ) {
				return $row;
			}
			if ( ! empty( $wpdb->last_error ) ) {
				AMA_Logger::error( AMA_Logger::CAT_DATABASE, 'Failed to create conversation: ' . $wpdb->last_error, [ 'psid' => $psid ] );
			}
		}

		return array_merge( [ 'id' => $id ], $data );
	}

	/**
	 * Update conversation state safely.
	 *
	 * @param int    $conversation_id
	 * @param string $new_state
	 * @return bool
	 */
	public static function transition_state( int $conversation_id, string $new_state ): bool {
		global $wpdb;

		$valid_states = [
			self::STATE_NEW,
			self::STATE_GREETING,
			self::STATE_PRODUCT_DISCOVERY,
			self::STATE_PRODUCT_SELECTED,
			self::STATE_COLLECTING_NAME,
			self::STATE_COLLECTING_PHONE,
			self::STATE_COLLECTING_ADDRESS,
			self::STATE_COLLECTING_ORDER_DETAILS,
			self::STATE_ORDER_REVIEW,
			self::STATE_AWAITING_CONFIRMATION,
			self::STATE_ORDER_CREATED,
			self::STATE_HUMAN_HANDOVER,
			self::STATE_CANCELLED,
		];

		if ( ! in_array( $new_state, $valid_states, true ) ) {
			return false;
		}

		$table = $wpdb->prefix . 'ama_conversations';
		$wpdb->update(
			$table,
			[
				'current_state'   => $new_state,
				'last_message_at' => current_time( 'mysql' ),
			],
			[ 'id' => $conversation_id ],
			[ '%s', '%s' ],
			[ '%d' ]
		);

		return true;
	}

	/**
	 * Detect customer language from incoming text.
	 *
	 * @param string $text
	 * @return string 'bn' or 'en'
	 */
	public static function detect_language( string $text ): string {
		// Bengali Unicode range: \x{0980}-\x{09FF}
		if ( preg_match( '/[\x{0980}-\x{09FF}]/u', $text ) ) {
			return 'bn';
		}

		return 'en';
	}

	/**
	 * Check if customer message signifies affirmative confirmation of the pending order.
	 *
	 * @param string $text
	 * @return bool
	 */
	public static function is_affirmative_confirmation( string $text ): bool {
		$text = trim( mb_strtolower( $text ) );

		$affirmative_tokens = [
			'হ্যাঁ',
			'হ্যা',
			'হা',
			'কনফার্ম',
			'কনফার্ম করুন',
			'অর্ডার কনফার্ম',
			'অর্ডার দিন',
			'অর্ডার কনফার্ম করুন',
			'পাঠিয়ে দিন',
			'পাঠান',
			'ঠিক আছে',
			'নিব',
			'নিবো',
			'yes',
			'confirm',
			'confirmed',
			'proceed',
			'ok',
			'okay',
			'send it',
			'sure',
			'yep',
			'yeah',
		];

		foreach ( $affirmative_tokens as $token ) {
			if ( $text === $token || str_starts_with( $text, $token . ' ' ) || str_ends_with( $text, ' ' . $token ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check if customer message signifies cancellation or refusal.
	 *
	 * @param string $text
	 * @return bool
	 */
	public static function is_cancellation( string $text ): bool {
		$text = trim( mb_strtolower( $text ) );

		$cancel_tokens = [
			'না',
			'বাতিল',
			'বাতিল করুন',
			'দরকার নেই',
			'লাগবে না',
			'পরে নিব',
			'চাই না',
			'cancel',
			'no',
			'abort',
			'stop',
			'dont order',
			"don't order",
		];

		foreach ( $cancel_tokens as $token ) {
			if ( $text === $token || str_starts_with( $text, $token . ' ' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Build AI message history context for a conversation.
	 * Groups consecutive same-role messages into clean alternating turns and preserves timestamps/agent context.
	 *
	 * @param int $conversation_id
	 * @param int $limit Max past messages to include.
	 * @return array
	 */
	public static function build_history_context( int $conversation_id, int $limit = 30 ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_messages';
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT direction, sender_type, message_text, created_at FROM {$table} WHERE conversation_id = %d AND message_text IS NOT NULL AND message_text != '' ORDER BY created_at DESC, id DESC LIMIT %d",
				$conversation_id,
				$limit
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return [];
		}

		// Reverse to chronological order
		$rows = array_reverse( $rows );

		$messages = [];
		foreach ( $rows as $row ) {
			$role      = 'incoming' === $row['direction'] ? 'user' : 'assistant';
			$clean_txt = AMA_Security::sanitize_for_prompt( (string) $row['message_text'] );
			if ( '' === $clean_txt ) {
				continue;
			}
			// Avoid AI mimicking internal card/image placeholders in its text replies
			$clean_txt = preg_replace( '/\[(Product Card|Product Image):([^\]]+)\]/i', '(Shared $1:$2)', $clean_txt );

			$time_tag = ! empty( $row['created_at'] ) ? substr( (string) $row['created_at'], 0, 16 ) : '';
			if ( 'assistant' === $role && 'human_agent' === ( $row['sender_type'] ?? '' ) ) {
				$clean_txt = '[Human Agent' . ( $time_tag ? ' ' . $time_tag : '' ) . ']: ' . $clean_txt;
			} elseif ( 'user' === $role && $time_tag ) {
				$clean_txt = '[' . $time_tag . '] ' . $clean_txt;
			}

			$last_idx = count( $messages ) - 1;
			if ( $last_idx >= 0 && $messages[ $last_idx ]['role'] === $role ) {
				$messages[ $last_idx ]['content'] .= "\n" . $clean_txt;
			} else {
				$messages[] = [
					'role'    => $role,
					'content' => $clean_txt,
				];
			}
		}

		return $messages;
	}

	/**
	 * Record a message in wp_ama_messages.
	 *
	 * @param int    $conversation_id
	 * @param string $psid
	 * @param string $direction 'incoming' or 'outgoing'
	 * @param string $sender_type 'customer', 'ai', 'human_agent', 'system'
	 * @param string $text
	 * @param string|null $mid
	 * @param array|null  $metadata
	 * @param array|null  $attachments
	 * @return int Inserted message ID.
	 */
	public static function record_message( int $conversation_id, string $psid, string $direction, string $sender_type, string $text, ?string $mid = null, ?array $metadata = null, ?array $attachments = null ): int {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_messages';

		$inserted = $wpdb->insert(
			$table,
			[
				'conversation_id'  => $conversation_id,
				'psid'             => $psid,
				'mid'              => $mid ?: ( 'gen_' . md5( microtime( true ) . wp_rand() ) ),
				'direction'        => $direction,
				'sender_type'      => $sender_type,
				'message_text'     => $text,
				'attachments_json' => ! empty( $attachments ) ? wp_json_encode( $attachments ) : null,
				'metadata_json'    => ! empty( $metadata ) ? wp_json_encode( $metadata ) : null,
				'delivery_status'  => 'delivered',
				'created_at'       => current_time( 'mysql' ),
			],
			[ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
		);

		// Update conversation last_message_at
		$conv_table = $wpdb->prefix . 'ama_conversations';
		$wpdb->update(
			$conv_table,
			[ 'last_message_at' => current_time( 'mysql' ) ],
			[ 'id' => $conversation_id ]
		);

		if ( ! $inserted && ! empty( $mid ) ) {
			$existing_id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE mid = %s", $mid ) );
			if ( $existing_id ) {
				return (int) $existing_id;
			}
		}

		return $inserted ? (int) $wpdb->insert_id : 0;
	}
}


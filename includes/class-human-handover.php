<?php
/**
 * Human Handover and Live Agent Takeover management.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Human_Handover {

	/**
	 * Check whether an incoming customer message contains handover trigger keywords.
	 *
	 * @param string $text Message content.
	 * @return bool True if handover requested.
	 */
	public static function check_handover_trigger( string $text ): bool {
		$keywords_setting = AMA_Settings::get( 'handover_keywords', '' );
		if ( empty( $keywords_setting ) ) {
			return false;
		}

		$keywords = array_filter( array_map( 'trim', explode( ',', mb_strtolower( $keywords_setting ) ) ) );
		$lowered  = mb_strtolower( $text );

		foreach ( $keywords as $kw ) {
			if ( ! empty( $kw ) && str_contains( $lowered, $kw ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Activate human takeover for a conversation.
	 *
	 * @param int    $conversation_id
	 * @param string $reason
	 * @return bool
	 */
	public static function activate_takeover( int $conversation_id, string $reason = 'Manual takeover' ): bool {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_conversations';
		$updated = $wpdb->update(
			$table,
			[
				'human_takeover' => 1,
				'current_state'  => 'HUMAN_HANDOVER',
				'updated_at'     => current_time( 'mysql' ),
			],
			[ 'id' => $conversation_id ],
			[ '%d', '%s', '%s' ],
			[ '%d' ]
		);

		if ( $updated !== false ) {
			AMA_Logger::info( AMA_Logger::CAT_GENERAL, 'Human takeover activated: ' . $reason, null, (string) $conversation_id );

			// Record a clear internal system handover note in the chat thread for admin visibility
			$conv_row = $wpdb->get_row( $wpdb->prepare( "SELECT psid FROM {$table} WHERE id = %d", $conversation_id ), ARRAY_A );
			if ( ! empty( $conv_row['psid'] ) && class_exists( 'AMA_Conversation_Manager' ) ) {
				$note_text = sprintf(
					/* translators: %s: Handover reason text. */
					__( '🤖 AI Handover Notice: I chatted up to this point and paused because "%s". Please continue this conversation.', 'ai-messenger-automation' ),
					sanitize_text_field( $reason )
				);
				AMA_Conversation_Manager::record_message(
					$conversation_id,
					(string) $conv_row['psid'],
					'outgoing',
					'system',
					$note_text,
					'handover_' . $conversation_id . '_' . time(),
					[
						'source'      => 'handover_alert',
						'reason'      => sanitize_text_field( $reason ),
						'needs_human' => 1,
						'internal'    => 1,
					]
				);
			}

			// Bump alert flag so admin UI highlights Needs Human immediately
			update_option( 'ama_needs_human_last_at', current_time( 'mysql' ), false );
			return true;
		}

		return false;
	}

	/**
	 * Resume automated AI handling for a conversation.
	 *
	 * @param int $conversation_id
	 * @return bool
	 */
	public static function resume_ai( int $conversation_id ): bool {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_conversations';
		$updated = $wpdb->update(
			$table,
			[
				'human_takeover' => 0,
				'current_state'  => 'GREETING',
				'updated_at'     => current_time( 'mysql' ),
			],
			[ 'id' => $conversation_id ],
			[ '%d', '%s', '%s' ],
			[ '%d' ]
		);

		if ( $updated !== false ) {
			AMA_Logger::info( AMA_Logger::CAT_GENERAL, 'AI automation resumed by admin.', null, (string) $conversation_id );
			return true;
		}

		return false;
	}

	/**
	 * Send manual human agent response to Facebook Messenger.
	 *
	 * @param int    $conversation_id
	 * @param string $psid
	 * @param string $text
	 * @return array ['success' => bool, 'error' => string]
	 */
	public static function send_human_reply( int $conversation_id, string $psid, string $text ): array {
		global $wpdb;

		$text = sanitize_textarea_field( $text );
		if ( empty( $text ) ) {
			return [ 'success' => false, 'error' => 'Message text cannot be empty.' ];
		}

		// Send via Facebook API
		$res = AMA_Facebook_API::send_text( $psid, $text );

		if ( ! empty( $res['success'] ) ) {
			// Record in messages table (avoid silent failure if webhook echo already inserted same mid)
			$messages_table = $wpdb->prefix . 'ama_messages';
			$mid            = ! empty( $res['mid'] ) ? (string) $res['mid'] : ( 'human_' . md5( microtime( true ) . $text ) );
			$existing_id    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$messages_table} WHERE mid = %s LIMIT 1", $mid ) );

			if ( ! $existing_id ) {
				$inserted = $wpdb->insert(
					$messages_table,
					[
						'conversation_id' => $conversation_id,
						'psid'            => $psid,
						'mid'             => $mid,
						'direction'       => 'outgoing',
						'sender_type'     => 'human_agent',
						'message_text'    => $text,
						'delivery_status' => 'delivered',
						'created_at'      => current_time( 'mysql' ),
					],
					[ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
				);

				if ( false === $inserted && class_exists( 'AMA_Logger' ) ) {
					AMA_Logger::error( AMA_Logger::CAT_GENERAL, 'Failed to save human reply in DB: ' . $wpdb->last_error, [ 'conv_id' => $conversation_id, 'mid' => $mid ] );
				}
			}

			// Update conversation last interaction & auto-clear Needs Human alert
			$now        = current_time( 'mysql' );
			$conv_table = $wpdb->prefix . 'ama_conversations';
			$wpdb->update(
				$conv_table,
				[
					'human_takeover'  => 1, // Keep takeover on while human agent is replying
					'last_message_at' => $now,
					'updated_at'      => $now,
				],
				[ 'id' => $conversation_id ],
				[ '%d', '%s', '%s' ],
				[ '%d' ]
			);
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$conv_table} SET current_state = 'HUMAN_REPLIED', updated_at = %s WHERE id = %d AND current_state = 'HUMAN_HANDOVER'",
					$now,
					$conversation_id
				)
			);

			return [ 'success' => true, 'mid' => $mid ];
		}

		return [
			'success' => false,
			'error'   => $res['error'] ?? 'Failed to send message via Facebook API.',
		];
	}
}


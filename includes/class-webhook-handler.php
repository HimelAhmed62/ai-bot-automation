<?php
/**
 * REST API Webhook Controller for Meta Messenger Platform.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.Security.NonceVerification.Recommended -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Webhook_Handler {

	const ROUTE_NAMESPACE = 'ai-messenger-automation/v1';
	const ROUTE_WEBHOOK   = '/webhook';

	/**
	 * Register REST routes for both with and without trailing slash.
	 */
	public static function register_routes(): void {
		$routes = [ self::ROUTE_WEBHOOK, self::ROUTE_WEBHOOK . '/' ];

		foreach ( $routes as $route ) {
			register_rest_route(
				self::ROUTE_NAMESPACE,
				$route,
				[
					[
						'methods'             => WP_REST_Server::READABLE,
						'callback'            => [ __CLASS__, 'handle_verification' ],
						'permission_callback' => '__return_true',
					],
					[
						'methods'             => WP_REST_Server::CREATABLE,
						'callback'            => [ __CLASS__, 'handle_incoming_event' ],
						'permission_callback' => '__return_true',
					],
				]
			);
		}
	}

	/**
	 * Handle Meta Webhook GET Verification challenge.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response|void
	 */
	public static function handle_verification( WP_REST_Request $request ) {
		$mode         = $request->get_param( 'hub_mode' ) ?: $request->get_param( 'hub.mode' );
		$verify_token = $request->get_param( 'hub_verify_token' ) ?: $request->get_param( 'hub.verify_token' );
		$challenge    = $request->get_param( 'hub_challenge' ) ?: $request->get_param( 'hub.challenge' );

		// Fallback check in $_GET for environments where REST request parser alters dot notation
		if ( empty( $mode ) ) {
			$mode = sanitize_text_field( wp_unslash( $_GET['hub_mode'] ?? ( $_GET['hub.mode'] ?? '' ) ) );
		}
		if ( empty( $verify_token ) ) {
			$verify_token = sanitize_text_field( wp_unslash( $_GET['hub_verify_token'] ?? ( $_GET['hub.verify_token'] ?? '' ) ) );
		}
		if ( empty( $challenge ) ) {
			$challenge = sanitize_text_field( wp_unslash( $_GET['hub_challenge'] ?? ( $_GET['hub.challenge'] ?? '' ) ) );
		}

		$expected_token = AMA_Settings::get( 'fb_verify_token' );

		if ( 'subscribe' === $mode && ! empty( $verify_token ) && hash_equals( (string) $expected_token, (string) $verify_token ) ) {
			AMA_Logger::info( AMA_Logger::CAT_WEBHOOK, 'Meta webhook verification challenge passed.' );

			// Meta requires raw verbatim challenge output with HTTP 200
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
			echo esc_html( sanitize_text_field( (string) $challenge ) );
			exit;
		}

		AMA_Logger::warning( AMA_Logger::CAT_WEBHOOK, 'Meta webhook verification failed: Token mismatch or invalid mode.', [
			'received_mode'  => $mode,
			'received_token' => $verify_token ? substr( (string) $verify_token, 0, 4 ) . '***' : 'none',
		] );

		return new WP_REST_Response( [ 'error' => 'Forbidden' ], 403 );
	}

	/**
	 * Extract signature header across all server and proxy environments.
	 *
	 * @param WP_REST_Request $request
	 * @return string
	 */
	public static function extract_signature_header( WP_REST_Request $request ): string {
		$sig = $request->get_header( 'x-hub-signature-256' )
			?: $request->get_header( 'x_hub_signature_256' )
			?: ( isset( $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ) ) : '' )
			?: ( isset( $_SERVER['REDIRECT_HTTP_X_HUB_SIGNATURE_256'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REDIRECT_HTTP_X_HUB_SIGNATURE_256'] ) ) : '' )
			?: ( isset( $_SERVER['X_HUB_SIGNATURE_256'] ) ? sanitize_text_field( wp_unslash( $_SERVER['X_HUB_SIGNATURE_256'] ) ) : '' );

		if ( empty( $sig ) && function_exists( 'getallheaders' ) ) {
			$all = getallheaders();
			if ( is_array( $all ) ) {
				foreach ( $all as $k => $v ) {
					if ( 0 === strcasecmp( $k, 'x-hub-signature-256' ) ) {
						$sig = $v;
						break;
					}
				}
			}
		}

		return trim( (string) $sig );
	}

	/**
	 * Handle incoming Meta Webhook POST payload.
	 *
	 * @param WP_REST_Request $request Request instance.
	 * @return WP_REST_Response
	 */
	public static function handle_incoming_event( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		// Self-healing database check
		AMA_Database::ensure_tables_exist();

		$raw_payload = $request->get_body();
		if ( empty( $raw_payload ) ) {
			$raw_payload = file_get_contents( 'php://input' ) ?: '';
		}

		$signature  = self::extract_signature_header( $request );
		$app_secret = AMA_Settings::get( 'fb_app_secret' );

		// 1. Validate Signature if App Secret is configured
		if ( ! empty( $app_secret ) ) {
			if ( empty( $signature ) || ! AMA_Security::verify_meta_signature( $raw_payload, $signature, $app_secret ) ) {
				$secret_len = strlen( (string) $app_secret );
				$is_hex_32  = ( 32 === $secret_len && ctype_xdigit( $app_secret ) );

				AMA_Logger::error( AMA_Logger::CAT_SECURITY, 'Webhook signature verification failed.', [
					'ip'                => isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
					'signature_present' => ! empty( $signature ),
					'signature_prefix'  => ! empty( $signature ) ? substr( $signature, 0, 14 ) . '...' : 'none',
					'payload_bytes'     => strlen( (string) $raw_payload ),
					'secret_length'     => $secret_len,
					'secret_format'     => $is_hex_32 ? 'valid_32_hex' : ( $secret_len . '_chars_unexpected' ),
				] );

				$diag_reason = $is_hex_32
					? 'Signature mismatch (check App Secret in Meta App Basic Settings)'
					: sprintf( 'App Secret format mismatch: length %d (expected 32 hex chars)', $secret_len );

				// Record failed verification in webhook events for audit diagnostics
				self::record_rejected_event( 'signature_failed', 403, $diag_reason );

				return new WP_REST_Response( [ 'error' => 'Invalid signature' ], 403 );
			}
		}

		$data = json_decode( $raw_payload, true );
		if ( empty( $data ) || ! is_array( $data ) ) {
			return new WP_REST_Response( [ 'status' => 'INVALID_JSON' ], 400 );
		}

		$object_type = $data['object'] ?? '';
		if ( 'page' !== $object_type ) {
			return new WP_REST_Response( [ 'status' => 'IGNORED_NON_PAGE' ], 200 );
		}

		$entries = $data['entry'] ?? [];
		if ( ! is_array( $entries ) ) {
			return new WP_REST_Response( [ 'status' => 'INVALID_ENTRIES' ], 400 );
		}

		$configured_page_id = trim( (string) AMA_Settings::get( 'fb_page_id' ) );
		$events_queued      = 0;

		foreach ( $entries as $entry ) {
			$entry_page_id = trim( (string) ( $entry['id'] ?? '' ) );

			// Check Page ID matching (Requirement 7)
			if ( ! empty( $configured_page_id ) && ! empty( $entry_page_id ) && $configured_page_id !== $entry_page_id ) {
				AMA_Logger::warning( AMA_Logger::CAT_WEBHOOK, 'Incoming webhook Page ID mismatch.', [
					'entry_page_id'      => $entry_page_id,
					'configured_page_id' => $configured_page_id,
				] );
				// If this event belongs to a different page, skip it safely
				continue;
			}

			// Collect events from messaging, standby, or page changes (Requirement 8)
			$raw_events = self::extract_messaging_events_from_entry( $entry );

			foreach ( $raw_events as $event ) {
				$queued = self::queue_messaging_event( $event, $entry_page_id, $object_type );
				if ( $queued ) {
					$events_queued++;
				}
			}
		}

		return new WP_REST_Response( [
			'status'        => 'EVENT_RECEIVED',
			'events_queued' => $events_queued,
		], 200 );
	}

	/**
	 * Extract messaging events from entry supporting messaging, standby, and changes.
	 *
	 * @param array $entry Single entry element from Meta webhook payload.
	 * @return array Array of messaging events.
	 */
	public static function extract_messaging_events_from_entry( array $entry ): array {
		$events = [];

		// Standard Messenger Platform events
		if ( ! empty( $entry['messaging'] ) && is_array( $entry['messaging'] ) ) {
			foreach ( $entry['messaging'] as $ev ) {
				if ( is_array( $ev ) ) {
					$events[] = $ev;
				}
			}
		}

		// Standby channel (Handover protocol / Page Inbox)
		if ( ! empty( $entry['standby'] ) && is_array( $entry['standby'] ) ) {
			foreach ( $entry['standby'] as $ev ) {
				if ( is_array( $ev ) ) {
					$ev['_channel'] = 'standby';
					$events[]       = $ev;
				}
			}
		}

		// Page Webhook changes field
		if ( ! empty( $entry['changes'] ) && is_array( $entry['changes'] ) ) {
			foreach ( $entry['changes'] as $change ) {
				if ( isset( $change['field'] ) && 'messages' === $change['field'] && ! empty( $change['value'] ) && is_array( $change['value'] ) ) {
					$events[] = $change['value'];
				}
			}
		}

		return $events;
	}

	/**
	 * Enqueue and process a messaging event.
	 *
	 * @param array  $event Single messaging event from payload.
	 * @param string $entry_page_id Page ID from entry.
	 * @param string $object_type Webhook object (e.g. 'page').
	 * @return bool True if queued/processed, false if ignored.
	 */
	public static function queue_messaging_event( array $event, string $entry_page_id = '', string $object_type = 'page' ): bool {
		global $wpdb;

		$sender_id    = trim( (string) ( $event['sender']['id'] ?? '' ) );
		$recipient_id = trim( (string) ( $event['recipient']['id'] ?? '' ) );
		$message      = $event['message'] ?? [];
		$postback     = $event['postback'] ?? [];
		$mid          = $message['mid'] ?? ( $postback['mid'] ?? null );
		$is_echo      = ! empty( $message['is_echo'] );

		// Determine event type
		$event_type = 'message';
		if ( isset( $event['sender_action'] ) && in_array( $event['sender_action'], [ 'typing_on', 'typing_off' ], true ) ) {
			$event_type = $event['sender_action'];
		} elseif ( isset( $event['typing'] ) ) {
			$event_type = ! empty( $event['typing']['on'] ) || 'on' === $event['typing'] ? 'typing_on' : 'typing_off';
		} elseif ( ! empty( $postback ) ) {
			$event_type = 'postback';
		} elseif ( isset( $event['_channel'] ) && 'standby' === $event['_channel'] ) {
			$event_type = 'standby';
		} elseif ( isset( $event['delivery'] ) ) {
			$event_type = 'delivery';
		} elseif ( isset( $event['read'] ) ) {
			$event_type = 'read';
		}

		$page_id = ! empty( $entry_page_id ) ? $entry_page_id : $recipient_id;
		$configured_page_id = trim( (string) AMA_Settings::get( 'fb_page_id' ) );

		// Handle customer typing indicator events without queuing as chat messages
		if ( 'typing_on' === $event_type || 'typing_off' === $event_type ) {
			if ( ! empty( $sender_id ) && ( empty( $configured_page_id ) || $sender_id !== $configured_page_id ) ) {
				$typing_key = 'ama_cust_typing_' . md5( $sender_id );
				if ( 'typing_on' === $event_type ) {
					if ( function_exists( 'set_transient' ) ) {
						set_transient( $typing_key, 1, 10 );
					}
				} elseif ( function_exists( 'delete_transient' ) ) {
					delete_transient( $typing_key );
				}
			}
			return false;
		}

		// Clear typing indicator once an actual incoming customer message arrives
		if ( ! empty( $sender_id ) && ! $is_echo && ( empty( $configured_page_id ) || $sender_id !== $configured_page_id ) ) {
			if ( function_exists( 'delete_transient' ) ) {
				delete_transient( 'ama_cust_typing_' . md5( $sender_id ) );
			}
		}

		// 1. Safe Metadata Logging (Requirement 6) - No secrets, tokens, or customer text
		AMA_Logger::info( AMA_Logger::CAT_WEBHOOK, 'Meta incoming webhook event metadata.', [
			'object'       => sanitize_text_field( $object_type ),
			'entry_id'     => sanitize_text_field( $page_id ),
			'sender_id'    => sanitize_text_field( $sender_id ),
			'recipient_id' => sanitize_text_field( $recipient_id ),
			'event_type'   => sanitize_text_field( $event_type ),
			'message_id'   => sanitize_text_field( (string) ( $mid ?? 'none' ) ),
			'is_echo'      => $is_echo ? 1 : 0,
		] );

		// Handle delivery & read (seen) receipts to update message status live, then return false
		if ( 'delivery' === $event_type || 'read' === $event_type ) {
			self::process_receipt_event( $event_type, $event, $sender_id );
			return false;
		}

		// Record outgoing replies sent directly by human agents on Facebook Page / Meta Business Suite,
		// while still returning false so AI automation never replies to echo events.
		if ( $is_echo || ( ! empty( $configured_page_id ) && $sender_id === $configured_page_id ) ) {
			self::record_page_echo_message( $event, $page_id );
			return false;
		}

		if ( empty( $sender_id ) ) {
			return false;
		}

		// Generate unique event ID
		$event_id = ! empty( $mid ) ? 'mid_' . md5( $mid ) : 'evt_' . md5( wp_json_encode( $event ) . microtime( true ) );

		// Check duplicate event idempotency
		$events_table = $wpdb->prefix . 'ama_webhook_events';
		$exists       = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$events_table} WHERE event_id = %s", $event_id ) );

		if ( $exists ) {
			AMA_Logger::info( AMA_Logger::CAT_WEBHOOK, 'Ignoring duplicate webhook event: ' . $event_id );
			return false;
		}

		// Record in events table
		$wpdb->insert(
			$events_table,
			[
				'event_id'     => $event_id,
				'psid'         => $sender_id,
				'page_id'      => $page_id,
				'event_type'   => $event_type,
				'http_status'  => 200,
				'status'       => 'pending',
				'payload_json' => wp_json_encode( $event ),
				'created_at'   => current_time( 'mysql' ),
			],
			[ '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' ]
		);

		if ( ! empty( $wpdb->last_error ) ) {
			AMA_Logger::error( AMA_Logger::CAT_DATABASE, 'Webhook event insert error: ' . $wpdb->last_error, [
				'event_id' => $event_id,
			] );
		}

		// Dispatch: Immediate real-time execution so conversation and AI reply appear without waiting for cron!
		self::execute_event( $event_id, $event );

		return true;
	}

	/**
	 * Record outgoing echo messages sent by a human agent from Facebook Page Inbox / Meta Business Suite.
	 * Skips messages already recorded by our AI/dashboard (deduplicated by mid).
	 *
	 * @param array  $event   Raw Meta messaging event.
	 * @param string $page_id Page ID.
	 */
	public static function record_page_echo_message( array $event, string $page_id = '' ): void {
		global $wpdb;

		$recipient_id = trim( (string) ( $event['recipient']['id'] ?? '' ) );
		if ( empty( $recipient_id ) || ( ! empty( $page_id ) && $recipient_id === $page_id ) ) {
			return;
		}

		$message     = $event['message'] ?? [];
		$mid         = ! empty( $message['mid'] ) ? (string) $message['mid'] : null;
		$text        = trim( (string) ( $message['text'] ?? '' ) );
		$raw_attachments = ! empty( $message['attachments'] ) && is_array( $message['attachments'] ) ? $message['attachments'] : null;
		$attachments     = null;
		if ( $raw_attachments ) {
			$attachments = [];
			$seen_att    = [];
			foreach ( $raw_attachments as $att ) {
				if ( ! is_array( $att ) ) {
					continue;
				}
				$att_type   = (string) ( $att['type'] ?? 'image' );
				$att_url    = (string) ( $att['payload']['url'] ?? ( $att['url'] ?? '' ) );
				$sticker_id = (string) ( $att['payload']['sticker_id'] ?? '' );
				$clean_url  = $att_url ? (string) strtok( $att_url, '?#' ) : '';
				$base_file  = $clean_url ? basename( $clean_url ) : '';
				$dedup_key  = $sticker_id ? 'sticker:' . $sticker_id : ( ( 'image' === $att_type || 'sticker' === $att_type ) && $base_file ? 'img:' . $base_file : ( $clean_url ? 'url:' . $clean_url : '' ) );
				if ( $dedup_key && isset( $seen_att[ $dedup_key ] ) ) {
					continue;
				}
				if ( $dedup_key ) {
					$seen_att[ $dedup_key ] = true;
				}
				$attachments[] = $att;
			}
		}

		if ( '' === $text && empty( $attachments ) ) {
			return;
		}

		if ( '' === $text && ! empty( $attachments ) ) {
			$text = '[Attachment sent]';
		}

		// Skip if this mid was already recorded when sent by AI or WP Dashboard
		if ( ! empty( $mid ) ) {
			$msg_table = $wpdb->prefix . 'ama_messages';
			$exists    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$msg_table} WHERE mid = %s", $mid ) );
			if ( $exists ) {
				return;
			}
		}

		$conv = AMA_Conversation_Manager::get_or_create( $recipient_id );
		if ( empty( $conv['id'] ) ) {
			return;
		}

		// Skip if this echo came from our own Meta App ID (bot's own message)
		$echo_app_id       = trim( (string) ( $message['app_id'] ?? '' ) );
		$configured_app_id = trim( (string) AMA_Settings::get( 'fb_app_id' ) );
		$is_own_app_echo   = ( ! empty( $echo_app_id ) && ! empty( $configured_app_id ) && $echo_app_id === $configured_app_id );

		// Fallback dedup ONLY for AI/WP-dashboard rows that don't yet have a Meta `m_` message ID (within 60s).
		// Never drop distinct human/admin messages that share text (e.g. "hi", "ok") or multiple "[Attachment sent]" images.
		$msg_table = $wpdb->prefix . 'ama_messages';
		$dup_id    = null;
		if ( '[Attachment sent]' !== $text ) {
			$like_human = $wpdb->esc_like( 'human_' ) . '%';
			$like_ai    = $wpdb->esc_like( 'ai_' ) . '%';
			$dup_id     = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$msg_table}
					 WHERE conversation_id = %d
					   AND direction = 'outgoing'
					   AND message_text = %s
					   AND (mid IS NULL OR mid = '' OR mid LIKE %s OR mid LIKE %s)
					   AND created_at >= DATE_SUB(%s, INTERVAL 60 SECOND)
					 LIMIT 1",
					(int) $conv['id'],
					$text,
					$like_human,
					$like_ai,
					current_time( 'mysql' )
				)
			);
		} else {
			$like_card = $wpdb->esc_like( '[Product Card:' ) . '%';
			$like_img  = $wpdb->esc_like( '[Product Image:' ) . '%';
			$like_ai   = $wpdb->esc_like( 'ai_' ) . '%';
			$dup_id    = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$msg_table}
					 WHERE conversation_id = %d
					   AND direction = 'outgoing'
					   AND (message_text LIKE %s OR message_text LIKE %s)
					   AND (mid IS NULL OR mid = '' OR mid LIKE %s)
					   AND created_at >= DATE_SUB(%s, INTERVAL 3 MINUTE)
					 LIMIT 1",
					(int) $conv['id'],
					$like_card,
					$like_img,
					$like_ai,
					current_time( 'mysql' )
				)
			);
		}
		if ( $dup_id ) {
			if ( ! empty( $mid ) ) {
				$wpdb->update( $msg_table, [ 'mid' => $mid ], [ 'id' => (int) $dup_id ], [ '%s' ], [ '%d' ] );
			}
			return;
		}
		if ( $is_own_app_echo ) {
			return;
		}

		AMA_Conversation_Manager::record_message(
			(int) $conv['id'],
			$recipient_id,
			'outgoing',
			'human_agent',
			$text,
			$mid,
			[
				'source' => 'facebook_page_echo',
				'app_id' => $message['app_id'] ?? null,
			],
			$attachments
		);

		$now              = current_time( 'mysql' );
		$was_human_active = ! empty( $conv['human_takeover'] );

		// Pause AI auto-reply and automatically clear Needs Human alert since a Facebook agent is actively replying.
		// Do NOT call AMA_Human_Handover::activate_takeover() here because that sets current_state back to HUMAN_HANDOVER
		// and emits a redundant "AI Handover Notice" message in the thread.
		$wpdb->update(
			$wpdb->prefix . 'ama_conversations',
			[
				'human_takeover'  => 1,
				'current_state'   => 'HUMAN_REPLIED',
				'last_message_at' => $now,
				'updated_at'      => $now,
			],
			[ 'id' => (int) $conv['id'] ],
			[ '%d', '%s', '%s', '%s' ],
			[ '%d' ]
		);

		if ( ! $was_human_active && class_exists( 'AMA_Logger' ) ) {
			AMA_Logger::info( AMA_Logger::CAT_GENERAL, 'AI paused & Needs Human cleared automatically: admin replied directly from Facebook.', null, (string) $conv['id'] );
		}

		if ( class_exists( 'AMA_Chat_Order_Analyzer' ) ) {
			AMA_Chat_Order_Analyzer::analyze_and_save( (int) $conv['id'], false );
		}
	}

	/**
	 * Process Meta Messenger read (seen) and delivery receipts to update outgoing message statuses.
	 *
	 * @param string $event_type 'read' or 'delivery'
	 * @param array  $event      Raw Meta messaging event.
	 * @param string $psid       Customer PSID (sender of the receipt).
	 */
	public static function process_receipt_event( string $event_type, array $event, string $psid ): void {
		global $wpdb;

		if ( empty( $psid ) ) {
			return;
		}

		$msg_table = $wpdb->prefix . 'ama_messages';

		if ( 'read' === $event_type ) {
			$watermark_ms = (int) ( $event['read']['watermark'] ?? 0 );
			if ( $watermark_ms > 0 ) {
				$ts_sec        = (int) floor( $watermark_ms / 1000 );
				$gmt_dt        = gmdate( 'Y-m-d H:i:s', $ts_sec );
				$local_dt      = function_exists( 'get_date_from_gmt' ) ? get_date_from_gmt( $gmt_dt, 'Y-m-d H:i:s' ) : $gmt_dt;

				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$msg_table} SET delivery_status = 'seen' WHERE psid = %s AND direction = 'outgoing' AND created_at <= %s",
						$psid,
						$local_dt
					)
				);
			}
		} elseif ( 'delivery' === $event_type ) {
			$mids = $event['delivery']['mids'] ?? [];
			if ( is_array( $mids ) && ! empty( $mids ) ) {
				foreach ( $mids as $mid ) {
					$wpdb->query(
						$wpdb->prepare(
							"UPDATE {$msg_table} SET delivery_status = 'delivered' WHERE mid = %s AND delivery_status != 'seen'",
							(string) $mid
						)
					);
				}
			}
		}
	}

	/**
	 * Process webhook event directly with parsed event in memory or by ID.
	 *
	 * @param string     $event_id The stored event ID.
	 * @param array|null $event_data Optional pre-parsed event array.
	 */
	public static function execute_event( string $event_id, ?array $event_data = null ): void {
		global $wpdb;

		$events_table = $wpdb->prefix . 'ama_webhook_events';

		$row      = $wpdb->get_row( $wpdb->prepare( "SELECT attempts FROM {$events_table} WHERE event_id = %s", $event_id ), ARRAY_A );
		$attempts = (int) ( $row['attempts'] ?? 0 ) + 1;

		$wpdb->update(
			$events_table,
			[
				'status'   => 'processing',
				'attempts' => $attempts,
			],
			[ 'event_id' => $event_id ],
			[ '%s', '%d' ],
			[ '%s' ]
		);

		$event = $event_data;
		if ( empty( $event ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT payload_json FROM {$events_table} WHERE event_id = %s", $event_id ), ARRAY_A );
			if ( ! empty( $row['payload_json'] ) ) {
				$event = json_decode( $row['payload_json'], true );
			}
		}

		if ( empty( $event ) ) {
			$wpdb->update( $events_table, [ 'status' => 'failed', 'error_message' => 'Malformed payload' ], [ 'event_id' => $event_id ] );
			return;
		}

		try {
			AMA_Message_Handler::handle_event( $event );

			$wpdb->update(
				$events_table,
				[
					'status'        => 'processed',
					'processed_at'  => current_time( 'mysql' ),
					'error_message' => null,
				],
				[ 'event_id' => $event_id ]
			);
		} catch ( Throwable $e ) {
			AMA_Logger::error( AMA_Logger::CAT_WEBHOOK, 'Error processing event ' . $event_id . ': ' . $e->getMessage(), [
				'trace' => $e->getTraceAsString(),
			] );

			$wpdb->update(
				$events_table,
				[
					'status'        => 'failed',
					'error_message' => substr( $e->getMessage(), 0, 500 ),
				],
				[ 'event_id' => $event_id ]
			);
		}
	}

	/**
	 * Process webhook event by ID (called by Action Scheduler or WP-Cron).
	 *
	 * @param string|array $event_id The stored event ID or array of args.
	 */
	public static function process_event_by_id( $event_id ): void {
		if ( is_array( $event_id ) ) {
			$event_id = $event_id['event_id'] ?? ( $event_id[0] ?? '' );
		}
		$event_id = (string) $event_id;
		if ( ! empty( $event_id ) ) {
			self::execute_event( $event_id );
		}
	}

	/**
	 * Record a rejected event for diagnostics without storing unauthorized data.
	 *
	 * @param string $event_id Event identifier.
	 * @param int    $http_status HTTP status code returned.
	 * @param string $reason Reason for rejection.
	 */
	private static function record_rejected_event( string $event_id, int $http_status, string $reason ): void {
		global $wpdb;

		$events_table = $wpdb->prefix . 'ama_webhook_events';
		$wpdb->insert(
			$events_table,
			[
				'event_id'      => $event_id . '_' . wp_rand( 1000, 9999 ),
				'psid'          => 'unknown',
				'page_id'       => null,
				'event_type'    => 'rejected',
				'http_status'   => $http_status,
				'status'        => 'rejected',
				'payload_json'  => '{}',
				'error_message' => $reason,
				'created_at'    => current_time( 'mysql' ),
			],
			[ '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' ]
		);
	}
}

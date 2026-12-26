<?php
/**
 * Facebook Graph API & Messenger Platform client.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Facebook_API {

	const GRAPH_URL = 'https://graph.facebook.com';

	/**
	 * Send a text message to a Facebook PSID.
	 *
	 * @param string $psid Facebook Page-Scoped ID.
	 * @param string $text Message content.
	 * @param array  $quick_replies Optional quick replies.
	 * @param string $messaging_type 'RESPONSE' or 'MESSAGE_TAG'.
	 * @param string $tag Optional message tag e.g. 'POST_PURCHASE_UPDATE'.
	 * @return array Array with 'success' (bool), 'mid' (string|null), and 'error' (string|null).
	 */
	public static function send_text( string $psid, string $text, array $quick_replies = [], string $messaging_type = 'RESPONSE', string $tag = '' ): array {
		$message = [ 'text' => $text ];

		if ( ! empty( $quick_replies ) ) {
			$message['quick_replies'] = $quick_replies;
		}

		$payload = [
			'recipient'      => [ 'id' => $psid ],
			'message'        => $message,
			'messaging_type' => $messaging_type,
		];

		if ( 'MESSAGE_TAG' === $messaging_type && ! empty( $tag ) ) {
			$payload['tag'] = $tag;
		}

		return self::send_api_request( 'me/messages', 'POST', $payload );
	}

	/**
	 * Send an image attachment message to a Facebook Messenger user.
	 *
	 * @param string $psid Facebook PSID.
	 * @param string $image_url Public image URL.
	 * @return array API response array.
	 */
	public static function send_image( string $psid, string $image_url ): array {
		$image_url = esc_url_raw( $image_url );
		if ( empty( $psid ) || empty( $image_url ) ) {
			return [ 'success' => false, 'error' => 'Missing PSID or image URL.' ];
		}

		$payload = [
			'recipient'      => [ 'id' => $psid ],
			'messaging_type' => 'RESPONSE',
			'message'        => [
				'attachment' => [
					'type'    => 'image',
					'payload' => [
						'url'         => $image_url,
						'is_reusable' => true,
					],
				],
			],
		];

		return self::send_api_request( 'me/messages', 'POST', $payload );
	}

	/**
	 * Send typing indicator (typing_on or typing_off) or mark_seen.
	 *
	 * @param string $psid Facebook PSID.
	 * @param string $action 'typing_on', 'typing_off', or 'mark_seen'.
	 * @return bool
	 */
	public static function send_sender_action( string $psid, string $action = 'typing_on' ): bool {
		$valid_actions = [ 'typing_on', 'typing_off', 'mark_seen' ];
		if ( ! in_array( $action, $valid_actions, true ) ) {
			return false;
		}

		$payload = [
			'recipient'     => [ 'id' => $psid ],
			'sender_action' => $action,
		];

		$res = self::send_api_request( 'me/messages', 'POST', $payload, false );
		return ! empty( $res['success'] );
	}

	/**
	 * Send structured generic template (Product card / summary).
	 *
	 * @param string $psid Facebook PSID.
	 * @param array  $elements Array of element cards.
	 * @return array Result array.
	 */
	public static function send_generic_template( string $psid, array $elements ): array {
		$payload = [
			'recipient'      => [ 'id' => $psid ],
			'message'        => [
				'attachment' => [
					'type'    => 'template',
					'payload' => [
						'template_type' => 'generic',
						'elements'      => $elements,
					],
				],
			],
			'messaging_type' => 'RESPONSE',
		];

		return self::send_api_request( 'me/messages', 'POST', $payload );
	}

	/**
	 * Fetch Facebook user profile name via Graph API.
	 *
	 * @param string $psid User PSID.
	 * @return array User profile data or empty array on failure.
	 */
	public static function get_user_profile( string $psid ): array {
		$version = AMA_Settings::get( 'fb_api_version', 'v21.0' );
		$token   = AMA_Settings::get( 'fb_page_access_token' );

		if ( empty( $token ) ) {
			return [];
		}

		$url = sprintf( '%s/%s/%s?fields=first_name,last_name,name,profile_pic&access_token=%s', self::GRAPH_URL, $version, $psid, rawurlencode( $token ) );

		$response = wp_remote_get(
			$url,
			[
				'timeout'   => 10,
				'sslverify' => true,
			]
		);

		if ( is_wp_error( $response ) ) {
			AMA_Logger::error( AMA_Logger::CAT_FACEBOOK, 'Failed to fetch user profile: ' . $response->get_error_message(), null, $psid );
			return [];
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $body ) || isset( $body['error'] ) ) {
			// Try fallback without profile_pic in case profile_pic permission is restricted
			$fallback_url = sprintf( '%s/%s/%s?fields=first_name,last_name,name&access_token=%s', self::GRAPH_URL, $version, $psid, rawurlencode( $token ) );
			$fb_res       = wp_remote_get( $fallback_url, [ 'timeout' => 8, 'sslverify' => true ] );
			if ( ! is_wp_error( $fb_res ) && 200 === wp_remote_retrieve_response_code( $fb_res ) ) {
				$body = json_decode( wp_remote_retrieve_body( $fb_res ), true );
			}
		}

		if ( empty( $body ) || isset( $body['error'] ) ) {
			// 3rd Fallback: Page Conversations API (works with pages_messaging even if direct PSID profile is restricted)
			$page_id = trim( (string) AMA_Settings::get( 'fb_page_id' ) );
			if ( ! empty( $page_id ) ) {
				$conv_url = sprintf(
					'%s/%s/%s/conversations?user_id=%s&fields=participants&access_token=%s',
					self::GRAPH_URL,
					$version,
					$page_id,
					rawurlencode( $psid ),
					rawurlencode( $token )
				);
				$conv_res = wp_remote_get( $conv_url, [ 'timeout' => 8, 'sslverify' => true ] );
				if ( ! is_wp_error( $conv_res ) && 200 === wp_remote_retrieve_response_code( $conv_res ) ) {
					$conv_body    = json_decode( wp_remote_retrieve_body( $conv_res ), true );
					$participants = $conv_body['data'][0]['participants']['data'] ?? [];
					foreach ( $participants as $p ) {
						if ( isset( $p['id'] ) && (string) $p['id'] === $psid && ! empty( $p['name'] ) ) {
							$full_name = trim( (string) $p['name'] );
							$parts     = preg_split( '/\s+/', $full_name, 2 );
							return [
								'first_name'  => $parts[0] ?? $full_name,
								'last_name'   => $parts[1] ?? '',
								'full_name'   => $full_name,
								'profile_pic' => '',
							];
						}
					}
				}
			}

			$err = isset( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code;
			AMA_Logger::warning( AMA_Logger::CAT_FACEBOOK, 'Facebook user profile retrieval notice: ' . $err, null, $psid );
			return [];
		}

		return [
			'first_name'  => $body['first_name'] ?? '',
			'last_name'   => $body['last_name'] ?? '',
			'full_name'   => $body['name'] ?? trim( ( $body['first_name'] ?? '' ) . ' ' . ( $body['last_name'] ?? '' ) ),
			'profile_pic' => $body['profile_pic'] ?? '',
		];
	}

	/**
	 * Sync recent messages & participant name from Facebook Graph API Conversations endpoint.
	 * Captures manual replies sent directly from Facebook Page Inbox / Meta Business Suite.
	 *
	 * @param string $psid    Customer PSID.
	 * @param int    $conv_id Local conversation ID.
	 * @return string Resolved customer name if found, or empty string.
	 */
	public static function sync_conversation_history( string $psid, int $conv_id ): string {
		global $wpdb;

		$token   = AMA_Settings::get( 'fb_page_access_token' );
		$page_id = trim( (string) AMA_Settings::get( 'fb_page_id' ) );
		$version = AMA_Settings::get( 'fb_api_version', 'v21.0' );

		if ( empty( $token ) || empty( $page_id ) || empty( $psid ) || empty( $conv_id ) ) {
			return '';
		}

		$url = sprintf(
			'%s/%s/%s/conversations?user_id=%s&fields=participants,messages.limit(25){id,message,from,created_time,attachments}&access_token=%s',
			self::GRAPH_URL,
			$version,
			rawurlencode( $page_id ),
			rawurlencode( $psid ),
			rawurlencode( $token )
		);

		$response = wp_remote_get( $url, [ 'timeout' => 10, 'sslverify' => true ] );
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		$conv = $body['data'][0] ?? null;
		if ( empty( $conv ) || ! is_array( $conv ) ) {
			return '';
		}

		// 1. Resolve customer name from participants
		$resolved_name = '';
		$participants  = $conv['participants']['data'] ?? [];
		foreach ( $participants as $p ) {
			if ( isset( $p['id'] ) && (string) $p['id'] === $psid && ! empty( $p['name'] ) ) {
				$resolved_name = sanitize_text_field( trim( (string) $p['name'] ) );
				break;
			}
		}

		if ( ! empty( $resolved_name ) ) {
			$wpdb->update(
				$wpdb->prefix . 'ama_conversations',
				[ 'customer_name' => $resolved_name ],
				[ 'id' => $conv_id ],
				[ '%s' ],
				[ '%d' ]
			);
			$wpdb->update(
				$wpdb->prefix . 'ama_customers',
				[ 'full_name' => $resolved_name ],
				[ 'psid' => $psid ],
				[ '%s' ],
				[ '%s' ]
			);
		}

		// 2. Sync messages (oldest first)
		$fb_messages = $conv['messages']['data'] ?? [];
		if ( empty( $fb_messages ) || ! is_array( $fb_messages ) ) {
			return $resolved_name;
		}

		$fb_messages     = array_reverse( $fb_messages );
		$msg_table       = $wpdb->prefix . 'ama_messages';
		$latest_synced   = '';

		foreach ( $fb_messages as $fm ) {
			$mid     = trim( (string) ( $fm['id'] ?? '' ) );
			$text    = trim( (string) ( $fm['message'] ?? '' ) );
			$from_id = trim( (string) ( $fm['from']['id'] ?? '' ) );

			$attachments = null;
			if ( ! empty( $fm['attachments']['data'] ) && is_array( $fm['attachments']['data'] ) ) {
				$attachments = [];
				$seen_keys   = [];
				foreach ( $fm['attachments']['data'] as $att ) {
					$att_url = $att['image_data']['url'] ?? ( $att['video_data']['url'] ?? ( $att['file_url'] ?? '' ) );
					if ( ! empty( $att_url ) ) {
						$clean_url = strtok( $att_url, '?#' );
						$base_file = basename( (string) $clean_url );
						$att_type  = ! empty( $att['image_data'] ) ? 'image' : ( ! empty( $att['video_data'] ) ? 'video' : 'file' );
						$dedup_key = ( 'image' === $att_type && $base_file ) ? 'img:' . $base_file : 'url:' . $clean_url;
						if ( isset( $seen_keys[ $dedup_key ] ) ) {
							continue;
						}
						$seen_keys[ $dedup_key ] = true;
						$attachments[] = [
							'type'    => $att_type,
							'payload' => [ 'url' => $att_url ],
							'title'   => $att['name'] ?? '',
						];
					}
				}
			}

			if ( '' === $text && empty( $attachments ) ) {
				continue;
			}
			if ( '' === $text && ! empty( $attachments ) ) {
				$text = ( $from_id === $page_id ) ? '[Attachment sent]' : '[Attachment received]';
			}

			// Skip if mid already exists
			if ( ! empty( $mid ) ) {
				$exists = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$msg_table} WHERE mid = %s", $mid ) );
				if ( $exists ) {
					continue;
				}
			}

			// Deduplicate against locally sent messages that might not have stored the Graph mid
			$created_gmt   = ! empty( $fm['created_time'] ) ? gmdate( 'Y-m-d H:i:s', strtotime( $fm['created_time'] ) ) : gmdate( 'Y-m-d H:i:s' );
			$created_local = function_exists( 'get_date_from_gmt' ) ? get_date_from_gmt( $created_gmt, 'Y-m-d H:i:s' ) : $created_gmt;

			$dup_id = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$msg_table} WHERE conversation_id = %d AND message_text = %s AND ABS(TIMESTAMPDIFF(SECOND, created_at, %s)) < 180 LIMIT 1",
					$conv_id,
					$text,
					$created_local
				)
			);
			if ( $dup_id ) {
				if ( ! empty( $mid ) ) {
					$wpdb->update( $msg_table, [ 'mid' => $mid ], [ 'id' => (int) $dup_id ], [ '%s' ], [ '%d' ] );
				}
				continue;
			}

			$is_from_page = ( $from_id === $page_id );
			$direction    = $is_from_page ? 'outgoing' : 'incoming';
			$sender_type  = $is_from_page ? 'human_agent' : 'customer';

			$wpdb->insert(
				$msg_table,
				[
					'conversation_id'  => $conv_id,
					'psid'             => $psid,
					'mid'              => $mid ?: ( 'fb_' . md5( $conv_id . $text . $created_local ) ),
					'direction'        => $direction,
					'sender_type'      => $sender_type,
					'message_text'     => $text,
					'attachments_json' => ! empty( $attachments ) ? wp_json_encode( $attachments ) : null,
					'metadata_json'    => $is_from_page ? wp_json_encode( [ 'source' => 'facebook_page_echo' ] ) : null,
					'delivery_status'  => 'delivered',
					'created_at'       => $created_local,
				],
				[ '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' ]
			);

			if ( '' === $latest_synced || $created_local > $latest_synced ) {
				$latest_synced = $created_local;
			}
		}

		// Ensure conversation last_message_at reflects the latest synced message timestamp
		if ( '' !== $latest_synced ) {
			$conv_table = $wpdb->prefix . 'ama_conversations';
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$conv_table} SET last_message_at = %s WHERE id = %d AND (last_message_at IS NULL OR last_message_at < %s)",
					$latest_synced,
					$conv_id,
					$latest_synced
				)
			);
		}

		return $resolved_name;
	}

	/**
	 * Test connection and validate configured Page Access Token.
	 *
	 * @return array ['success' => bool, 'page_name' => string, 'page_id' => string, 'error' => string]
	 */
	public static function test_connection(): array {
		$version = AMA_Settings::get( 'fb_api_version', 'v21.0' );
		$token   = AMA_Settings::get( 'fb_page_access_token' );

		if ( empty( $token ) ) {
			return [
				'success' => false,
				'error'   => __( 'Page Access Token is not configured.', 'ai-messenger-automation' ),
			];
		}

		// Query id and name (avoiding restricted fields like 'link' which require Page Public Metadata Access)
		$url = sprintf( '%s/%s/me?fields=id,name&access_token=%s', self::GRAPH_URL, $version, rawurlencode( $token ) );

		$response = wp_remote_get(
			$url,
			[
				'timeout'   => 15,
				'sslverify' => true,
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success' => false,
				'error'   => $response->get_error_message(),
			];
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		// If error 100 or missing permission, attempt minimal fallback with id only
		if ( ( 200 !== $code || isset( $body['error'] ) ) && isset( $body['error']['code'] ) && 100 === (int) $body['error']['code'] ) {
			$fallback_url = sprintf( '%s/%s/me?fields=id&access_token=%s', self::GRAPH_URL, $version, rawurlencode( $token ) );
			$fallback_res = wp_remote_get( $fallback_url, [ 'timeout' => 15, 'sslverify' => true ] );

			if ( ! is_wp_error( $fallback_res ) && 200 === wp_remote_retrieve_response_code( $fallback_res ) ) {
				$fallback_body = json_decode( wp_remote_retrieve_body( $fallback_res ), true );
				if ( ! empty( $fallback_body['id'] ) ) {
					return [
						'success'   => true,
						'page_name' => 'Facebook Page (ID: ' . $fallback_body['id'] . ')',
						'page_id'   => $fallback_body['id'],
						'notice'    => __( 'Connected! Tip: Add the "pages_read_engagement" permission to your Page Access Token to display full page details.', 'ai-messenger-automation' ),
					];
				}
			}
		}

		if ( 200 !== $code || empty( $body ) || isset( $body['error'] ) ) {
			$raw_msg  = $body['error']['message'] ?? ( 'Facebook API responded with HTTP ' . $code );
			$err_code = $body['error']['code'] ?? $code;

			// Translate error 100 to actionable steps for the admin
			if ( 100 === (int) $err_code || str_contains( $raw_msg, 'pages_read_engagement' ) || str_contains( $raw_msg, 'permission' ) ) {
				$msg = __( 'Meta Permission Notice: Your Page Access Token needs the "pages_messaging" and "pages_read_engagement" permissions. In Meta Graph API Explorer or App Dashboard, ensure both permissions are granted when generating the token.', 'ai-messenger-automation' );
			} else {
				$msg = $raw_msg;
			}

			return [
				'success' => false,
				'error'   => $msg,
			];
		}

		return [
			'success'   => true,
			'page_name' => $body['name'] ?? 'Connected Page',
			'page_id'   => $body['id'] ?? '',
		];
	}

	/**
	 * Low-level API request wrapper to Meta Graph API.
	 *
	 * @param string $endpoint API endpoint (e.g. 'me/messages').
	 * @param string $method HTTP method ('GET', 'POST').
	 * @param array  $body Payload data.
	 * @param bool   $log_errors Whether to log failures.
	 * @return array
	 */
	public static function send_api_request( string $endpoint, string $method = 'POST', array $body = [], bool $log_errors = true ): array {
		$version = AMA_Settings::get( 'fb_api_version', 'v21.0' );
		$token   = AMA_Settings::get( 'fb_page_access_token' );

		if ( empty( $token ) ) {
			if ( $log_errors ) {
				AMA_Logger::error( AMA_Logger::CAT_FACEBOOK, 'Cannot send Messenger request: Page Access Token is missing.' );
			}
			return [
				'success' => false,
				'error'   => 'Missing Page Access Token',
			];
		}

		$url = sprintf( '%s/%s/%s', self::GRAPH_URL, $version, ltrim( $endpoint, '/' ) );

		$args = [
			'method'    => $method,
			'timeout'   => 20,
			'sslverify' => true,
			'headers'   => [
				'Content-Type'  => 'application/json',
				'Authorization' => 'Bearer ' . $token,
			],
		];

		if ( ! empty( $body ) ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			$error_msg = $response->get_error_message();
			if ( $log_errors ) {
				AMA_Logger::error( AMA_Logger::CAT_FACEBOOK, 'Meta API Request failed: ' . $error_msg, [ 'endpoint' => $endpoint ] );
			}
			return [
				'success' => false,
				'error'   => $error_msg,
			];
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$data     = json_decode( $raw_body, true );

		if ( $code >= 200 && $code < 300 && ( empty( $data['error'] ) ) ) {
			return [
				'success'    => true,
				'mid'        => $data['message_id'] ?? null,
				'message_id' => $data['message_id'] ?? null,
				'data'       => $data,
			];
		}

		$err_message = $data['error']['message'] ?? ( 'HTTP ' . $code . ': ' . $raw_body );
		$err_code    = $data['error']['code'] ?? $code;

		if ( $log_errors ) {
			AMA_Logger::error(
				AMA_Logger::CAT_FACEBOOK,
				sprintf( 'Meta API Error [%s]: %s', $err_code, $err_message ),
				[
					'endpoint' => $endpoint,
					'code'     => $code,
					'error'    => $data['error'] ?? null,
				]
			);
		}

		return [
			'success' => false,
			'error'   => $err_message,
			'code'    => $err_code,
		];
	}
}


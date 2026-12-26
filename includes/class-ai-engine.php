<?php
/**
 * AI Engine coordinator, tool definitions, and provider abstraction.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


interface AMA_AI_Provider_Interface {
	/**
	 * Send chat completion request with system prompt, messages, and optional tools.
	 *
	 * @param array $messages Conversation messages array [['role' => 'user'|'assistant'|'system', 'content' => ...]].
	 * @param array $tools Available tool definitions.
	 * @param array $options Model options (temperature, max_tokens, etc.).
	 * @return array ['success' => bool, 'content' => string, 'tool_calls' => array, 'usage' => array, 'error' => string]
	 */
	public function chat( array $messages, array $tools = [], array $options = [] ): array;

	/**
	 * Test provider connectivity.
	 *
	 * @return array ['success' => bool, 'message' => string]
	 */
	public function test_connection(): array;
}

class AMA_AI_Engine {

	/**
	 * Get an instance of the configured AI provider.
	 *
	 * @param string|null $override_provider Optional override ('openai' or 'ollama').
	 * @return AMA_AI_Provider_Interface|null
	 */
	public static function get_provider( ?string $override_provider = null ): ?AMA_AI_Provider_Interface {
		$selected = $override_provider ?: AMA_Settings::get( 'ai_provider', 'gemini' );

		if ( 'gemini' === $selected ) {
			return new AMA_Gemini_Provider();
		}

		if ( 'ollama' === $selected ) {
			return new AMA_Ollama_Provider();
		}

		return new AMA_OpenAI_Provider();
	}

	/**
	 * Generate AI response with automatic fallback if configured.
	 *
	 * @param array $messages History messages.
	 * @param array $tools Tool definitions.
	 * @return array Response structure.
	 */
	public static function generate_response( array $messages, array $tools = [] ): array {
		$primary = AMA_Settings::get( 'ai_provider', 'gemini' );

		if ( 'fallback' === $primary ) {
			// Try Gemini first, then OpenAI, then Ollama
			$gemini = new AMA_Gemini_Provider();
			$res    = $gemini->chat( $messages, $tools );
			if ( ! empty( $res['success'] ) ) {
				return $res;
			}

			AMA_Logger::warning( AMA_Logger::CAT_AI, 'Primary provider (Gemini) failed in fallback mode. Falling back to OpenAI.', [ 'error' => $res['error'] ?? '' ] );

			$openai = new AMA_OpenAI_Provider();
			$res2   = $openai->chat( $messages, $tools );
			if ( ! empty( $res2['success'] ) ) {
				return $res2;
			}

			AMA_Logger::warning( AMA_Logger::CAT_AI, 'Secondary provider (OpenAI) failed in fallback mode. Falling back to Ollama.', [ 'error' => $res2['error'] ?? '' ] );

			$fallback_provider = new AMA_Ollama_Provider();
			return $fallback_provider->chat( $messages, $tools );
		}

		$provider = self::get_provider( $primary );
		if ( ! $provider ) {
			return [
				'success' => false,
				'error'   => 'No valid AI provider configured.',
			];
		}

		return $provider->chat( $messages, $tools );
	}

	/**
	 * Record token usage & optional rate-limit headers for display in AI Settings.
	 */
	public static function record_token_usage( string $provider, string $model, array $usage, array $rate_limits = [] ): void {
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return;
		}

		$stats = get_option( 'ama_ai_token_stats', [] );
		if ( ! is_array( $stats ) ) {
			$stats = [];
		}

		$today = function_exists( 'current_time' ) ? current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' );
		$entry = $stats[ $provider ] ?? [
			'date'             => $today,
			'today_tokens'     => 0,
			'today_prompt'     => 0,
			'today_completion' => 0,
			'today_requests'   => 0,
			'total_tokens'     => 0,
			'last_model'       => '',
			'rate_limits'      => [],
			'updated_at'       => '',
		];

		if ( ( $entry['date'] ?? '' ) !== $today ) {
			$entry['date']             = $today;
			$entry['today_tokens']     = 0;
			$entry['today_prompt']     = 0;
			$entry['today_completion'] = 0;
			$entry['today_requests']   = 0;
		}

		$prompt     = (int) ( $usage['prompt_tokens'] ?? 0 );
		$completion = (int) ( $usage['completion_tokens'] ?? 0 );
		$total      = (int) ( $usage['total_tokens'] ?? ( $prompt + $completion ) );

		$entry['today_prompt']     += $prompt;
		$entry['today_completion'] += $completion;
		$entry['today_tokens']     += $total;
		$entry['today_requests']   += 1;
		$entry['total_tokens']     += $total;
		$entry['last_model']        = $model;
		$entry['updated_at']        = function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );

		if ( ! empty( $rate_limits ) ) {
			$entry['rate_limits'] = $rate_limits;
		}

		$stats[ $provider ] = $entry;
		update_option( 'ama_ai_token_stats', $stats, false );
	}

	/**
	 * Get token usage & rate-limit stats for a provider.
	 */
	public static function get_token_stats( string $provider ): array {
		if ( ! function_exists( 'get_option' ) ) {
			return [];
		}
		$stats = get_option( 'ama_ai_token_stats', [] );
		$entry = is_array( $stats ) && isset( $stats[ $provider ] ) && is_array( $stats[ $provider ] ) ? $stats[ $provider ] : [];
		$today = function_exists( 'current_time' ) ? current_time( 'Y-m-d' ) : gmdate( 'Y-m-d' );

		if ( ! empty( $entry ) && ( $entry['date'] ?? '' ) !== $today ) {
			$entry['date']             = $today;
			$entry['today_tokens']     = 0;
			$entry['today_prompt']     = 0;
			$entry['today_completion'] = 0;
			$entry['today_requests']   = 0;
		}

		return $entry;
	}

	/**
	 * Analyze previous chat history (grouped chronologically by conversation) so the AI model
	 * learns store tone, real human-agent Q&A patterns, FAQs, and negotiation style (never old prices).
	 *
	 * @param int    $limit Number of recent messages to analyze (50 - 1000).
	 * @param string $mode  'manual' or 'auto'.
	 * @return array ['success' => bool, 'knowledge' => string, 'count' => int, 'conversations_count' => int, 'trained_at' => string, 'message' => string, 'error' => string]
	 */
	public static function learn_from_chat_history( int $limit = 500, string $mode = 'manual' ): array {
		global $wpdb;

		if ( empty( $wpdb ) ) {
			return [ 'success' => false, 'error' => 'Database not available.' ];
		}

		$limit     = max( 50, min( 1000, $limit ) );
		$msg_table = $wpdb->prefix . 'ama_messages';

		// ONLY select conversations where a HUMAN agent actually replied (never learn from AI-only chats)
		$human_conv_ids = $wpdb->get_col(
			"SELECT DISTINCT conversation_id FROM {$msg_table} WHERE direction = 'outgoing' AND sender_type = 'human_agent'"
		) ?: [];
		$human_conv_ids = array_values( array_filter( array_map( 'absint', $human_conv_ids ) ) );

		if ( empty( $human_conv_ids ) ) {
			return [
				'success' => false,
				'error'   => __( 'No human-agent conversations found to learn from yet. Reply manually to a few customer chats first so AI can learn your polite style!', 'ai-messenger-automation' ),
			];
		}

		$id_placeholders = implode( ',', array_fill( 0, count( $human_conv_ids ), '%d' ) );
		$like_attach     = $wpdb->esc_like( '[Attachment' ) . '%';
		$like_cust_sent  = $wpdb->esc_like( '[Customer sent' ) . '%';
		$query_args      = array_merge( $human_conv_ids, [ $like_attach, $like_cust_sent, $limit ] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, conversation_id, direction, sender_type, message_text, created_at
				 FROM {$msg_table}
				 WHERE conversation_id IN ({$id_placeholders})
				   AND sender_type IN ('customer', 'human_agent')
				   AND message_text IS NOT NULL AND message_text != ''
				   AND message_text NOT LIKE %s AND message_text NOT LIKE %s
				 ORDER BY created_at DESC, id DESC
				 LIMIT %d",
				$query_args
			),
			ARRAY_A
		) ?: [];

		if ( empty( $rows ) ) {
			return [
				'success' => false,
				'error'   => __( 'No usable human-agent chat messages found to learn from yet.', 'ai-messenger-automation' ),
			];
		}

		// Reverse to chronological order and group by conversation_id so Q&A context is preserved
		$rows                = array_reverse( $rows );
		$by_conv             = [];
		$max_msg_id          = 0;
		$human_replies_count = 0;
		$customer_msgs_count = 0;
		$sample_human        = [];

		foreach ( $rows as $r ) {
			$mid = (int) ( $r['id'] ?? 0 );
			if ( $mid > $max_msg_id ) {
				$max_msg_id = $mid;
			}
			$cid = (int) ( $r['conversation_id'] ?? 0 );
			if ( ! isset( $by_conv[ $cid ] ) ) {
				$by_conv[ $cid ] = [];
			}

			// Strip currency numbers so old prices are never memorized
			$clean_txt = preg_replace( '/(?:৳|tk|bdt|টাকা)\s*\d+|\d+\s*(?:৳|tk|bdt|টাকা)/iu', '[PRICE]', trim( (string) $r['message_text'] ) );

			$who = 'Customer';
			if ( 'incoming' !== ( $r['direction'] ?? '' ) ) {
				if ( 'human_agent' === ( $r['sender_type'] ?? '' ) ) {
					$who = 'Store (Human Agent)';
					$human_replies_count++;
					if ( count( $sample_human ) < 5 && mb_strlen( $clean_txt ) >= 12 ) {
						$sample_human[] = mb_substr( $clean_txt, 0, 140 );
					}
				} else {
					$who = 'Store (AI)';
				}
			} else {
				$customer_msgs_count++;
			}

			$by_conv[ $cid ][] = $who . ': ' . mb_substr( $clean_txt, 0, 220 );
		}

		$blocks = [];
		foreach ( $by_conv as $cid => $conv_lines ) {
			$blocks[] = '--- Chat #' . $cid . " ---\n" . implode( "\n", $conv_lines );
		}

		$transcript = implode( "\n\n", $blocks );
		if ( mb_strlen( $transcript ) > 26000 ) {
			$transcript = mb_substr( $transcript, -26000 );
		}

		$training_prompt = "Analyze ONLY these HUMAN-AGENT store Messenger conversations (grouped by Chat #) and build a practical AI Brain Knowledge Guide so the AI replies just like the store's best polite human agent.\n"
			. "STRICT RULES:\n"
			. "1. ALWAYS maintain a POLITE, WARM, RESPECTFUL, and helpful customer-service tone. Filter out and never imitate any abrupt, rushed, or impolite wording.\n"
			. "2. NEVER include or mention ANY specific product price or amount from the chat history. All product prices MUST come strictly from the live Dress Catalog & WooCommerce.\n"
			. "3. Focus on 'Store (Human Agent)' replies — learn how the owner/moderator politely greets, answers questions, handles sizing/age queries, and closes orders.\n"
			. "4. Extract structured bullet points for:\n"
			. "   (a) Polite Store Greeting, Voice & Language Style (Bangla/Banglish/English phrasing)\n"
			. "   (b) Common Customer FAQs & Store Policies (delivery time, inside/outside Dhaka charges policy, courier, fabric quality, sizing, exchange, COD)\n"
			. "   (c) Best-Practice Polite Q&A Patterns learned from human replies\n"
			. "   (d) Diplomatic & Polite Price Negotiation / Discount Handling\n\n"
			. "Human-Agent Chat History:\n" . $transcript;

		$res = self::generate_response(
			[
				[ 'role' => 'system', 'content' => 'You are an expert e-commerce AI trainer. Learn store tone, FAQs, and human agent Q&A patterns. Never include product prices from chat history.' ],
				[ 'role' => 'user', 'content' => $training_prompt ],
			],
			[]
		);

		$used_fallback = false;
		if ( empty( $res['success'] ) || empty( $res['content'] ) ) {
			// Graceful local fallback so learning always works and displays real extracted patterns
			$used_fallback = true;
			$fallback_lines = [
				'## Store Tone & Communication Style',
				'- Analyzed ' . count( $rows ) . ' messages across ' . count( $by_conv ) . ' conversations (' . $human_replies_count . ' human agent replies).',
				'- Always keep replies polite, concise, warm, and natural in the customer\'s language (Bangla / Banglish / English).',
				'- NEVER quote old prices from chat history — always read live prices from the Dress Catalog & WooCommerce.',
				'',
				'## Learned Store Reply Samples (Prices Redacted)',
			];
			if ( ! empty( $sample_human ) ) {
				foreach ( $sample_human as $sh ) {
					$fallback_lines[] = '- "' . $sh . '"';
				}
			} else {
				$fallback_lines[] = '- No human agent replies recorded yet. Reply manually to a few customer chats and re-run learning to capture your exact style!';
			}
			$knowledge = implode( "\n", $fallback_lines );
		} else {
			$knowledge = sanitize_textarea_field( trim( (string) $res['content'] ) );
		}

		$count      = count( $rows );
		$conv_count = count( $by_conv );
		$trained_at = function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );

		update_option( 'ama_ai_brain_knowledge', $knowledge );
		update_option( 'ama_ai_brain_meta', [
			'count'               => $count,
			'conversations_count' => $conv_count,
			'human_replies_count' => $human_replies_count,
			'customer_msgs_count' => $customer_msgs_count,
			'sample_human'        => $sample_human,
			'trained_at'          => $trained_at,
			'mode'                => $used_fallback ? 'local_fallback' : $mode,
			'last_msg_id'         => $max_msg_id,
		] );

		AMA_Logger::info( AMA_Logger::CAT_AI, sprintf( 'AI Brain learned from %d messages (%d human replies) across %d conversations (%s).', $count, $human_replies_count, $conv_count, $used_fallback ? 'local_fallback' : $mode ) );

		return [
			'success'             => true,
			'knowledge'           => $knowledge,
			'count'               => $count,
			'conversations_count' => $conv_count,
			'human_replies_count' => $human_replies_count,
			'trained_at'          => $trained_at,
			'message'             => $used_fallback
				/* translators: 1: Total messages analyzed, 2: Admin replies count, 3: Number of chats analyzed. */
				? sprintf( __( 'Learned locally from %1$d messages (%2$d your replies) across %3$d chats!', 'ai-messenger-automation' ), $count, $human_replies_count, $conv_count )
				/* translators: 1: Total messages analyzed, 2: Admin replies count, 3: Number of chats analyzed. */
				: sprintf( __( 'AI Brain learned from %1$d messages (%2$d your replies) across %3$d chats (prices excluded)!', 'ai-messenger-automation' ), $count, $human_replies_count, $conv_count ),
		];
	}

	/**
	 * Daily scheduled cron handler: automatically learn from new chat history when enabled.
	 */
	public static function run_scheduled_learning(): void {
		if ( ! AMA_Settings::get( 'auto_learn_chat_history', 1 ) ) {
			return;
		}

		global $wpdb;
		if ( empty( $wpdb ) ) {
			return;
		}

		$meta       = get_option( 'ama_ai_brain_meta', [] );
		$last_id    = (int) ( $meta['last_msg_id'] ?? 0 );
		$msg_table  = $wpdb->prefix . 'ama_messages';
		$latest_id  = (int) $wpdb->get_var( "SELECT MAX(id) FROM {$msg_table} WHERE direction = 'outgoing' AND sender_type = 'human_agent'" );

		// Skip if no new human-agent replies arrived since last learning run
		if ( $latest_id <= $last_id ) {
			return;
		}

		$limit = absint( AMA_Settings::get( 'auto_learn_message_limit', 500 ) ) ?: 500;
		self::learn_from_chat_history( $limit, 'auto' );
	}

	/**
	 * Available Tool / Function definitions provided to the AI model.
	 */
	public static function get_tool_definitions(): array {
		return [
			[
				'type'     => 'function',
				'function' => [
					'name'        => 'search_products',
					'description' => 'Search products in WooCommerce by keyword, product name, or category.',
					'parameters'  => [
						'type'       => 'object',
						'properties' => [
							'query' => [
								'type'        => 'string',
								'description' => 'Keyword or product name to search for (e.g. "kids dress", "t-shirt", "panjabi").',
							],
							'limit' => [
								'type'        => 'integer',
								'description' => 'Maximum number of results to return (default: 5).',
							],
						],
						'required'   => [ 'query' ],
					],
				],
			],
			[
				'type'     => 'function',
				'function' => [
					'name'        => 'get_product_details',
					'description' => 'Retrieve detailed information for a specific product including price, variations, attributes, and stock status.',
					'parameters'  => [
						'type'       => 'object',
						'properties' => [
							'product_id' => [
								'type'        => 'integer',
								'description' => 'The WooCommerce Product ID.',
							],
						],
						'required'   => [ 'product_id' ],
					],
				],
			],
			[
				'type'     => 'function',
				'function' => [
					'name'        => 'build_order_draft',
					'description' => 'Create or update the pending order draft with customer and item details. Once built, a formal summary MUST be shown to the customer asking for confirmation.',
					'parameters'  => [
						'type'       => 'object',
						'properties' => [
							'product_id' => [
								'type'        => 'integer',
								'description' => 'The WooCommerce Product ID.',
							],
							'variation_id' => [
								'type'        => 'integer',
								'description' => 'The WooCommerce Variation ID (if variable product).',
							],
							'quantity' => [
								'type'        => 'integer',
								'description' => 'Quantity requested by customer.',
							],
							'customer_name' => [
								'type'        => 'string',
								'description' => 'Full name of the customer.',
							],
							'customer_phone' => [
								'type'        => 'string',
								'description' => 'Customer contact phone number.',
							],
							'customer_address' => [
								'type'        => 'string',
								'description' => 'Full delivery address with area / district.',
							],
							'city' => [
								'type'        => 'string',
								'description' => 'Delivery city or district (e.g. "Dhaka", "Chittagong").',
							],
							'baby_age' => [
								'type'        => 'string',
								'description' => 'Customer baby age or selected dress size (e.g. "3.5 Years", "৩.৫ বছর").',
							],
							'customer_color' => [
								'type'        => 'string',
								'description' => 'Exact dress color(s) chosen by the customer (e.g. "লাল", "Pink", "সবুজ জামা, সাদা পাজামা").',
							],
							'product_comments' => [
								'type'        => 'string',
								'description' => 'Product tailoring/measurement comments: baby age, body size, chest, length, sleeve, or custom fit instructions.',
							],
							'private_note' => [
								'type'        => 'string',
								'description' => 'Internal staff-only private note summarizing key chat details (color choice, measurements, discount/offer, urgency, special requests).',
							],
						],
						'required'   => [ 'product_id', 'quantity', 'customer_name', 'customer_phone', 'customer_address' ],
					],
				],
			],
			[
				'type'     => 'function',
				'function' => [
					'name'        => 'send_catalog_photos',
					'description' => 'Call this whenever the customer asks to see collections, designs, or dress photos (e.g., "আপনার কাছে কোন কোন কালেকশন আছে?", "ছবি দেখান", "show me your designs"). Sends real photos from the Dress Catalog directly on Messenger.',
					'parameters'  => [
						'type'       => 'object',
						'properties' => [
							'dress_type' => [
								'type'        => 'string',
								'description' => 'Optional dress type/category filter (e.g., Co-ords Set, Skirt Set, Frock). Leave empty to show popular designs from all types.',
							],
							'limit'      => [
								'type'        => 'integer',
								'description' => 'How many design photos to send (default 4, max 8).',
							],
						],
					],
				],
			],
			[
				'type'     => 'function',
				'function' => [
					'name'        => 'request_human_handover',
					'description' => 'Call this if the customer explicitly requests to speak with a human agent or if the query cannot be handled safely by AI.',
					'parameters'  => [
						'type'       => 'object',
						'properties' => [
							'reason' => [
								'type'        => 'string',
								'description' => 'Reason for handover.',
							],
						],
						'required'   => [ 'reason' ],
					],
				],
			],
		];
	}
}


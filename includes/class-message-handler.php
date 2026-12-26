<?php
/**
 * Master message processor and orchestrator.
 *
 * @package AIMessengerAutomation
 */

defined('ABSPATH') || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Message_Handler
{

	/**
	 * Process a single incoming messaging event.
	 *
	 * @param array $event Webhook event data.
	 */
	public static function handle_event(array $event): void
	{
		$sender_id = $event['sender']['id'] ?? '';
		if (empty($sender_id)) {
			return;
		}

		// Extract message content or quick reply or postback
		$message = $event['message'] ?? [];
		$postback = $event['postback'] ?? [];
		$text = $message['text'] ?? ($postback['payload'] ?? ($postback['title'] ?? ($message['quick_reply']['payload'] ?? '')));
		$mid = $message['mid'] ?? null;
		$attachments = $message['attachments'] ?? [];

		// Rate limiting check
		if (!AMA_Security::check_rate_limit($sender_id)) {
			AMA_Logger::warning(AMA_Logger::CAT_SECURITY, 'Rate limit exceeded for PSID: ' . $sender_id);
			return;
		}

		// Get or create conversation record
		$conversation = AMA_Conversation_Manager::get_or_create($sender_id);
		$conv_id = (int) $conversation['id'];

		// Handle attachment-only messages (photos, voice notes, stickers, videos, shared posts, files)
		if (empty($text) && !empty($attachments)) {
			$sticker_id = (string) ($message['sticker_id'] ?? '');
			$has_real_image = false;
			$has_audio = false;
			$fallback_label = '';

			foreach ($attachments as $att) {
				$att_type = $att['type'] ?? '';
				if (!empty($att['payload']['sticker_id'])) {
					$sticker_id = (string) $att['payload']['sticker_id'];
				}
				if ('image' === $att_type && !empty($att['payload']['url']) && empty($sticker_id)) {
					$has_real_image = true;
				} elseif ('audio' === $att_type && !empty($att['payload']['url'])) {
					$has_audio = true;
				} elseif ('video' === $att_type) {
					$fallback_label = '[Customer sent a video]';
				} elseif ('location' === $att_type) {
					$fallback_label = '[Customer shared a delivery location]';
				} elseif ('fallback' === $att_type) {
					$att_title = trim((string) ($att['title'] ?? ($att['payload']['title'] ?? '')));
					$fallback_label = $att_title ? ('[Customer shared a post/link: ' . $att_title . ']') : '[Customer shared a post/link]';
				} elseif ('file' === $att_type) {
					$fallback_label = '[Customer sent a file]';
				}
			}

			if (!empty($sticker_id)) {
				$thumbs_ids = ['369239263222822', '369239343222814', '369239383222810'];
				$text = in_array($sticker_id, $thumbs_ids, true)
					? '[Customer sent a Thumbs-Up 👍]'
					: '[Customer sent a sticker]';
			} elseif ($has_audio) {
				$text = '[Customer sent a voice message]';
			} elseif ($has_real_image) {
				$text = '[Customer sent an image]';
			} elseif (!empty($fallback_label)) {
				$text = $fallback_label;
			} else {
				$text = '[Customer sent an attachment]';
			}
		}

		if (empty($text)) {
			return;
		}

		// Detect and update language
		$detected_lang = AMA_Conversation_Manager::detect_language($text);
		$lang = $conversation['preferred_language'] ?: $detected_lang;

		// 0. Check if AI Bot Auto Reply is globally disabled
		if (!AMA_Settings::is_auto_reply_enabled()) {
			AMA_Conversation_Manager::record_message($conv_id, $sender_id, 'incoming', 'customer', $text, $mid, null, $attachments);
			AMA_Logger::info(AMA_Logger::CAT_GENERAL, 'Incoming message received. AI Auto-Reply is currently OFF; response suppressed.', ['text' => $text], (string) $conv_id);
			return;
		}

		// 1. Check if Human Takeover is active
		if (!empty($conversation['human_takeover'])) {
			// Record incoming message for admin to see in dashboard, but do not reply automatically
			AMA_Conversation_Manager::record_message($conv_id, $sender_id, 'incoming', 'customer', $text, $mid, null, $attachments);
			AMA_Logger::info(AMA_Logger::CAT_GENERAL, 'Incoming message logged during active human takeover. AI response suppressed.', null, (string) $conv_id);
			return;
		}

		// 2. Check for explicit Handover Trigger Keywords
		if (AMA_Human_Handover::check_handover_trigger($text)) {
			AMA_Conversation_Manager::record_message($conv_id, $sender_id, 'incoming', 'customer', $text, $mid, null, $attachments);
			AMA_Human_Handover::activate_takeover($conv_id, 'Keyword trigger: ' . $text);

			$handover_msg = ('bn' === $lang)
				? (AMA_Settings::get('handover_message_bn') ?: 'আপনাকে ধন্যবাদ। আমাদের একজন প্রতিনিধি শীঘ্রই আপনার সাথে যুক্ত হবেন।')
				: (AMA_Settings::get('handover_message_en') ?: 'Thank you. A customer support agent will connect with you shortly.');

			AMA_Facebook_API::send_text($sender_id, $handover_msg);
			AMA_Conversation_Manager::record_message($conv_id, $sender_id, 'outgoing', 'system', $handover_msg);
			return;
		}

		// Record the incoming message
		$recorded_msg_id = AMA_Conversation_Manager::record_message($conv_id, $sender_id, 'incoming', 'customer', $text, $mid, null, $attachments);

		// Show typing indicator
		AMA_Facebook_API::send_sender_action($sender_id, 'typing_on');

		// Optional configurable AI reply delay / debounce window (0-60s)
		$reply_delay = min(60, absint(AMA_Settings::get('ai_reply_delay', 0)));
		global $wpdb;
		$msg_table = $wpdb->prefix . 'ama_messages';

		if ($reply_delay > 0 && 'cli' !== php_sapi_name()) {
			// Record latest incoming message ID marker for this conversation
			if (function_exists('update_option')) {
				update_option('ama_latest_in_' . $conv_id, $recorded_msg_id, false);
			}

			sleep($reply_delay);

			// Fresh DB check: if ANY newer incoming message arrived during the delay window,
			// let that newer request batch ALL messages and send ONE single reply.
			$latest_in_id = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT MAX(id) FROM {$msg_table} WHERE conversation_id = %d AND direction = 'incoming'",
					$conv_id
				)
			);
			if ($latest_in_id > $recorded_msg_id) {
				return;
			}
		}

		// Atomic per-conversation reply lock to prevent simultaneous duplicate AI replies
		$lock_key   = 'ama_reply_lock_' . $conv_id;
		$lock_token = (string) microtime(true);
		$has_lock   = true;
		if ('cli' !== php_sapi_name() && function_exists('get_transient') && function_exists('set_transient')) {
			$existing_lock = get_transient($lock_key);
			if (!empty($existing_lock)) {
				// Another worker is already sending the batched reply for this conversation
				return;
			}
			set_transient($lock_key, $lock_token, 20);
		}

		try {
			// Batch ALL un-replied incoming messages (text + image attachments) since the last outgoing message
			$merged_text        = $text;
			$merged_attachments = $attachments;
			if ($reply_delay > 0 && 'cli' !== php_sapi_name()) {
				$last_out_id = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT MAX(id) FROM {$msg_table} WHERE conversation_id = %d AND direction = 'outgoing'",
						$conv_id
					)
				);
				$unreplied_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT id, message_text, attachments_json FROM {$msg_table}
						 WHERE conversation_id = %d AND direction = 'incoming' AND id > %d
						 ORDER BY id ASC",
						$conv_id,
						$last_out_id
					),
					ARRAY_A
				) ?: [];

				if (count($unreplied_rows) > 1) {
					$text_parts = [];
					$att_parts  = [];
					foreach ($unreplied_rows as $ur) {
						$utxt = trim((string) ($ur['message_text'] ?? ''));
						if ('' !== $utxt && !preg_match('/^\[(customer sent|attachment|image|photo|media)/i', $utxt)) {
							$text_parts[] = $utxt;
						}
						if (!empty($ur['attachments_json'])) {
							$decoded_att = json_decode((string) $ur['attachments_json'], true);
							if (is_array($decoded_att)) {
								foreach ($decoded_att as $da) {
									$att_parts[] = $da;
								}
							}
						}
					}
					if (!empty($text_parts)) {
						$merged_text = implode("\n", $text_parts);
					}
					if (!empty($att_parts)) {
						$merged_attachments = $att_parts;
					}
				}
			}

			// Re-check latest incoming ID right before sending (handles edge-case race during batch query)
			if ($reply_delay > 0 && 'cli' !== php_sapi_name()) {
				$final_latest_id = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT MAX(id) FROM {$msg_table} WHERE conversation_id = %d AND direction = 'incoming'",
						$conv_id
					)
				);
				if ($final_latest_id > $recorded_msg_id) {
					return;
				}
			}

			// 3. State Machine: Check if awaiting explicit order confirmation
			$current_state = $conversation['current_state'];

			if (AMA_Conversation_Manager::STATE_AWAITING_CONFIRMATION === $current_state) {
				$active_draft = AMA_Order_Manager::get_active_draft($conv_id);

				if ($active_draft) {
					// Affirmative confirmation check
					if (AMA_Conversation_Manager::is_affirmative_confirmation($merged_text)) {
						self::execute_order_placement($conv_id, $sender_id, $active_draft, $lang);
						AMA_Facebook_API::send_sender_action($sender_id, 'typing_off');
						return;
					}

					// Cancellation check
					if (AMA_Conversation_Manager::is_cancellation($merged_text)) {
						self::execute_order_cancellation($conv_id, $sender_id, $active_draft, $lang);
						AMA_Facebook_API::send_sender_action($sender_id, 'typing_off');
						return;
					}
				}
			}

			// 4. Generate ONE single AI response using ALL batched text + image attachments
			self::process_ai_dialogue($conv_id, $sender_id, $merged_text, $conversation, $lang, $merged_attachments);

			AMA_Facebook_API::send_sender_action($sender_id, 'typing_off');
		} finally {
			if ($has_lock && 'cli' !== php_sapi_name() && function_exists('delete_transient')) {
				delete_transient($lock_key);
			}
		}
	}

	/**
	 * Process dialogue using AI Engine with tool calls.
	 */
	private static function process_ai_dialogue(int $conv_id, string $psid, string $user_text, array $conversation, string $lang, array $attachments = []): void
	{
		$system_prompt = AMA_Settings::get('system_prompt', AMA_Settings::get_default_system_prompt());

		// Append dynamic context: current state, currency, store name
		$store_name = get_bloginfo('name');
		$currency_symbol = function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '৳';
		$context_extra = "\n\nStore Name: " . $store_name . " | Currency: " . $currency_symbol . " | Current Conversation State: " . $conversation['current_state'];

		// Sync recent Facebook conversation history (with 20s cooldown) so AI always sees latest human/Facebook replies
		global $wpdb;
		$sync_lock_key = 'ama_fb_sync_' . $conv_id;
		$should_sync   = function_exists('get_transient') ? !get_transient($sync_lock_key) : false;
		if ($should_sync && method_exists('AMA_Facebook_API', 'sync_conversation_history')) {
			if (function_exists('set_transient')) {
				set_transient($sync_lock_key, 1, 20);
			}
			AMA_Facebook_API::sync_conversation_history($psid, $conv_id);
		}

		// Inject Returning Customer Profile & Previous Order History
		$cust_row = $wpdb->get_row(
			$wpdb->prepare("SELECT full_name, phone, address_1, city FROM {$wpdb->prefix}ama_customers WHERE psid = %s LIMIT 1", $psid),
			ARRAY_A
		);
		$past_orders = $wpdb->get_results(
			$wpdb->prepare("SELECT id, status, total, items_json, wc_order_id, created_at FROM {$wpdb->prefix}ama_order_drafts WHERE psid = %s ORDER BY id DESC LIMIT 3", $psid),
			ARRAY_A
		) ?: [];

		$cust_display_name = !empty($cust_row['full_name']) ? $cust_row['full_name'] : ($conversation['customer_name'] ?? '');
		if (!empty($cust_display_name) || !empty($cust_row['phone']) || !empty($cust_row['address_1']) || !empty($past_orders)) {
			$context_extra .= "\n\n=== CUSTOMER PROFILE & PREVIOUS HISTORY ===\n";
			if (!empty($cust_display_name) && !in_array($cust_display_name, ['Guest', 'Guest Customer', 'Customer'], true)) {
				$context_extra .= 'Customer Name: ' . $cust_display_name . "\n";
			}
			if (!empty($cust_row['phone'])) {
				$context_extra .= 'Saved Phone: ' . $cust_row['phone'] . "\n";
			}
			if (!empty($cust_row['address_1'])) {
				$context_extra .= 'Saved Address: ' . trim($cust_row['address_1'] . ' ' . ($cust_row['city'] ?? '')) . "\n";
			}
			if (!empty($past_orders)) {
				$context_extra .= "Previous Orders/Drafts:\n";
				foreach ($past_orders as $po) {
					$po_items = json_decode($po['items_json'] ?? '[]', true) ?: [];
					$po_names = array_filter(array_map(function ($it) {
						return $it['name'] ?? '';
					}, $po_items));
					$context_extra .= sprintf(
						"- Draft #%d (%s) | Total: %s%s | Items: %s | Date: %s\n",
						(int) $po['id'],
						$po['status'],
						$currency_symbol,
						number_format((float) $po['total'], 0),
						implode(', ', $po_names) ?: 'N/A',
						$po['created_at']
					);
				}
			}
			$context_extra .= "INSTRUCTION FOR RETURNING CUSTOMER: Always check the previous conversation history and saved profile above before replying. Greet them warmly by name if known, maintain continuity with what they previously asked or ordered, and if phone/address are already saved, just confirm if they want to use the same delivery details.\n";
		}

		// Append Trained AI Brain Knowledge (Store Voice, FAQs & Diplomatic Negotiation — No Old Prices)
		$brain_knowledge = trim((string) get_option('ama_ai_brain_knowledge', ''));
		if (!empty($brain_knowledge)) {
			$context_extra .= "\n\n=== TRAINED AI BRAIN (STORE VOICE & FAQs) ===\n" . $brain_knowledge;
		}
		$store_url          = function_exists('home_url') ? home_url('/') : '';
		$website_suggestion = !empty(AMA_Settings::get('enable_website_suggestion', 1));
		$discount_note = '';
		if (!empty(AMA_Settings::get('enable_website_discount', 0))) {
			$d_val   = max(0, (float) AMA_Settings::get('website_discount_value', 0));
			$d_type  = (string) AMA_Settings::get('website_discount_type', 'percent');
			$d_label = trim((string) AMA_Settings::get('website_discount_label', 'Special Offer')) ?: 'Special Offer';
			if ($d_val > 0) {
				$d_str = ('percent' === $d_type) ? ($d_val . '% OFF') : ($currency_symbol . $d_val . ' OFF');
				$discount_note = "\n\n=== ACTIVE WEBSITE DISCOUNT OFFER ===\n"
					. "- Offer Name: " . $d_label . " (" . $d_str . " on website prices).\n"
					. "- When quoting a price for the specific dress & age the customer asked about, calculate and share the discounted offer price clearly (e.g. রেগুলার প্রাইস ৳X, অফারে পাচ্ছেন ৳Y).";
			}
		}

		$link_policy = $website_suggestion
			? "- Whenever you discuss, recommend, or match a product that HAS a product image, ALWAYS share its short Website Product Link (shown as 'Link:' below, e.g. ichekidswear.xyz/d/123). NEVER share a product link if the product has NO image (no 'Link:' shown).\n"
			: "- WEBSITE SUGGESTION IS DISABLED: NEVER share any website URL, product link, or ask the customer to visit the website.\n";

		$enable_image_policy   = !empty(AMA_Settings::get('enable_strict_image_policy', 1));
		$enable_age_price_rule = !empty(AMA_Settings::get('enable_age_price_rule', 1));
		$enable_seq_continuity = !empty(AMA_Settings::get('enable_sequence_continuity', 1));

		if ($enable_image_policy) {
			$context_extra .= "\n\n=== STRICT IMAGE CROSS-MATCH & 3-CASE CLASSIFICATION (MANDATORY) ===\n"
				. "- Inspect EVERY image sent by the customer (product, dress, cosmetics, person photo, random/weird/accidental image).\n"
				. "- CASE A (Matches our Dress Catalog): Reply with exact Dress Name, available Colors/Stock, and ONLY the price for the baby's age they asked about.\n"
				. "- CASE B (Business-related kids dress / clothing, but NOT confidently matched in our catalog): NEVER guess a name or price! Immediately call request_human_handover with reason 'Unrecognized business-related product photo — needs human agent' and politely ask for their PHONE NUMBER so a representative can contact them directly.\n"
				. "- CASE C (Unrelated product like cosmetics/electronics, unrelated adult/non-matching dress on a person, or weird/accidental image): Politely clarify that we do NOT sell that type of product (e.g., 'দুঃখিত, এই ধরনের প্রোডাক্ট আমরা সেল করি না।') or, if it looks sent by mistake, politely ask if they shared it accidentally and offer help with our kids' dress collection. Do NOT guess prices or hand over unrelated spam.\n";
		}

		$age_price_line = $enable_age_price_rule
			? "- NEVER share prices of all dresses at once, and NEVER dump the full list of all age-wise prices at once! ONLY quote the price of the specific dress and specific baby age/size the customer asked about. If the customer has NOT mentioned their baby's age yet, do NOT list all age prices — warmly ask their baby's age first.\n"
			: '';

		$context_extra .= "\n=== STRICT PRICE, AGE, SIZE, LINK & OBJECTION POLICY ===\n"
			. "- NEVER use or guess any price from old chat memory. ALWAYS quote prices strictly from the Trained Dress Catalog or WooCommerce tools.\n"
			. $age_price_line
			. $link_policy
			. "- LINK & CARD ONCE ONLY: Only share the product link ONCE when the product is first identified or asked about. NEVER repeat product descriptions, prices, or links if you ALREADY shared them in the last 3-4 messages!\n"
			. "- If a customer asks about dress SIZE, measurements (মাপ/লম্বা/বডি), or age-fit: check the product's 'Sizes/Details', 'WooCommerce Price & Age', and 'Trained AI Brain' (or call get_product_details / search_products). Share the specific measurement/size for their baby's age clearly (if exact inch measurements aren't in the product description, use your knowledge of standard kids' dress measurements for that age and mention it as standard size). Also ask politely whether they want any specific/custom measurement (নির্দিষ্ট কোনো মাপ/সাইজ নিতে চান কিনা).\n"
			. "- CUSTOM ANY COLOR AVAILABLE: We are a custom boutique — we can provide/make ANY color the customer wants! If a customer asks for a different color or custom color (e.g. 'অন্য কালার হবে?', 'লাল/হলুদ/পিঙ্ক কালারে হবে?'), ALWAYS say warmly that we can make it in any color they prefer (জি, আপনার পছন্দের যেকোনো কালারেই দেওয়া যাবে!) and ask which color they want.\n"
			. "- HANDLING PRICE OBJECTIONS ('dam beshi', 'kom hobe na?', 'discount den'):\n"
			. "  * If an Active Website Discount Offer is enabled below, politely offer THAT exact discount.\n"
			. "  * 1st Objection: Politely explain the value in 1-2 short lines (e.g., 100% handwork + premium cotton) and state that the price is fixed.\n"
			. "  * 2nd Objection (e.g. 'dam bashi'): Do NOT repeat the whole pitch or send the product link/card again. Be empathetic, ultra-short, and offer a helpful reassurance (e.g. 'বুঝতে পারছি, তবে পুরো ড্রেসটাই নিখুঁত হাতের কাজ আর প্রিমিয়াম কটন হওয়ায় আমাদের প্রাইসটা একদম ফিক্সড রাখা হয়েছে। আমাদের পেজে তুলনামূলক কম বাজেটের মধ্যেও কিছু সুন্দর কালেকশন আছে, দেখতে চাইলে জানাবেন!')."
			. $discount_note . "\n\n"
			. "=== CAREFUL SALES DEAL & PREVIOUS CHAT CONTINUITY RULES ===\n"
			. "- ALWAYS read the ENTIRE conversation history of this specific customer above before writing your reply, and make sure every reply aligns 100% with the exact previous messages (same dress, same age, same color, same context — never reset or ignore what was just discussed).\n"
			. "- NEVER re-ask for information the customer already provided earlier in this chat (such as baby's age, dress choice, color, quantity, phone number, or delivery address). Acknowledge what they already shared and move the sale forward smoothly.\n"
			. "- If a [Human Agent] already replied earlier in this chat, strictly respect and continue from what the Human Agent said or agreed upon — NEVER contradict or reset an ongoing deal.\n"
			. "- Be 100% accurate and careful with every sales detail: double-check dress name, age-wise price, color availability, and delivery charge before confirming. When calling build_order_draft, ALWAYS pass: customer_color (customer's exact chosen color), baby_age (baby's age/size), product_comments (body size, length, chest, age & tailoring notes), and private_note (smart staff-only summary from chat). If a customer has a special custom request, complaint, or unclear payment/order issue, politely hand over to a human agent using request_human_handover instead of guessing.\n\n";

		// Smart Conversation Sequence, Time-Gap & Order-Memory Continuity (MANDATORY)
		$last_out_time = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT created_at FROM {$wpdb->prefix}ama_messages WHERE conversation_id = %d AND direction = 'outgoing' ORDER BY id DESC LIMIT 1",
				$conv_id
			)
		);
		$last_order_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, wc_order_id, status, total, items_json, created_at FROM {$wpdb->prefix}ama_order_drafts WHERE conversation_id = %d ORDER BY id DESC LIMIT 1",
				$conv_id
			),
			ARRAY_A
		);
		if (!empty($last_order_row)) {
			$ord_ref = !empty($last_order_row['wc_order_id']) ? ('#' . $last_order_row['wc_order_id']) : ('Draft #' . $last_order_row['id']);
			$context_extra .= "\n=== CUSTOMER PREVIOUS ORDER MEMORY ===\n"
				. "- This customer has a previous order {$ord_ref} (Status: {$last_order_row['status']}, Total: {$currency_symbol}" . number_format((float) $last_order_row['total'], 0) . ", Date: " . substr((string) $last_order_row['created_at'], 0, 10) . ").\n"
				. "- If they ask about their order/status/product ('কি অবস্থা?', 'অর্ডারের খবর'), remember and refer to {$ord_ref} naturally!\n";
		}

		if (!empty($last_out_time) && $enable_seq_continuity) {
			$now_ts      = function_exists('current_time') ? (int) current_time('timestamp') : time();
			$last_out_ts = strtotime((string) $last_out_time);
			$hours_gap   = ($last_out_ts > 0) ? max(0, ($now_ts - $last_out_ts) / 3600) : 0;

			if ($hours_gap < 24) {
				$context_extra .= "\n=== ONGOING CHAT SEQUENCE — NO RESET / NO RE-GREETING (STRICT) ===\n"
					. "- You or a Human Agent ALREADY chatted with this customer recently (" . round($hours_gap, 1) . " hour(s) ago).\n"
					. "- READ the previous chat sequence above BEFORE replying and CONTINUE from the exact same step (same dress, same age, same color, same context).\n"
					. "- Even if the customer suddenly sends 'Hello', 'Hi', 'হ্যালো', or a random short ping mid-conversation, DO NOT say 'Assalamu Alaikum' again and DO NOT restart from scratch! Acknowledge warmly in 2-3 words (e.g., 'জি, বলুন!') and continue right where the conversation left off.\n\n";
			} else {
				$days_gap = max(1, (int) round($hours_gap / 24));
				$context_extra .= "\n=== RETURNING CUSTOMER SEQUENCE (" . $days_gap . " DAY(S) LATER) ===\n"
					. "- This customer last chatted " . $days_gap . " day(s) ago — they are a RETURNING customer, NOT a stranger.\n"
					. "- You MAY greet warmly once with 'Assalamu Alaikum' (or polite greeting), AND remember/reference their previous conversation or order naturally instead of starting completely cold.\n\n";
			}
		}

		$enable_catalog_photos = !empty(AMA_Settings::get('enable_send_catalog_photos', 1));
		if ($enable_catalog_photos) {
			$context_extra .= "\n=== SHOWING COLLECTION / CATALOG PHOTOS ===\n"
				. "- If the customer asks what collections/designs you have or asks to see photos (e.g., 'কোন কোন কালেকশন আছে?', 'কালেকশন দেখান', 'ছবি দেখান', 'show designs'), ALWAYS call the send_catalog_photos tool (with optional dress_type) so the real catalog photos are sent directly to them on Messenger.\n\n";
		}

		$reply_style   = (string) AMA_Settings::get('ai_reply_style', 'natural');
		$max_emojis    = max(0, min(3, absint(AMA_Settings::get('ai_max_emojis', 1))));
		$plain_only    = !empty(AMA_Settings::get('enable_plain_text_only', 1));
		$no_robotic    = !empty(AMA_Settings::get('enable_no_robotic_openers', 1));
		$non_pushy     = !empty(AMA_Settings::get('enable_non_pushy_tone', 1));
		$custom_tone   = trim((string) AMA_Settings::get('custom_human_tone_note', ''));

		$length_guide = ('ultra_short' === $reply_style)
			? '1 to 2 very short sentences (fast mobile chat style).'
			: (('detailed' === $reply_style)
				? '3 to 5 clear, helpful, well-structured sentences.'
				: '1 to 3 short, natural, human-like sentences (Bangladeshi F-Commerce style).');

		$emoji_guide = ($max_emojis === 0)
			? 'Do NOT use any emojis.'
			: ('Use at most ' . $max_emojis . ' natural emoji(s) per message, only when appropriate.');

		$context_extra .= "=== F-COMMERCE STYLE & HUMAN-LIKE TONE (VISUAL SETTINGS) ===\n"
			. "- Reply length: {$length_guide} {$emoji_guide}\n"
			. ($plain_only ? "- PLAIN TEXT ONLY (NO MARKDOWN): NEVER use **bold**, *italic*, # headings, or backticks — Facebook Messenger displays raw asterisks (*). Write clean plain text only.\n" : '')
			. ($no_robotic ? "- NO ROBOTIC OPENERS: NEVER use repetitive robotic phrases like 'ভাইয়া, আপনার পাঠানো ছবিটিতে...', 'আপনার পাঠানো ছবিটি আমাদের...', or 'আমাদের ক্যাটাগরির সাথে হুবহু মিলে গেছে'. Use a natural, polite tone (e.g., 'জি', or direct natural sentences — only use আপু/ভাইয়া naturally when appropriate, not robotically on every message).\n" : '')
			. ($non_pushy ? "- NATURAL & NON-PUSHY TONE: Do NOT sound overly salesy or pushy! NEVER say 'জানালে আমি অর্ডার কনফার্ম করতে পারব' or push them to order before they ask to buy.\n" : '')
			. ('' !== $custom_tone ? "- ADMIN CUSTOM TONE INSTRUCTION: {$custom_tone}\n" : '')
			. "\n"
			. "=== VOICE, EMOJI, STICKER & ATTACHMENT HANDLING ===\n"
			. "- If customer sends an emoji (e.g. 👍, ❤️, 😍, 🙏, 😊, 👋) or a sticker ([Customer sent a Thumbs-Up 👍] / [Customer sent a sticker]): check the previous chat context first! If you just showed a dress/price, warmly ask if they liked it and ask their baby's age/size or if they want to order. If it's a greeting, welcome them warmly and ask how you can help. If it's after an order confirmation, thank them warmly.\n"
			. "- If customer sends a voice message, listen carefully to the attached audio and answer every question they asked directly in their language (Bengali/English).\n"
			. "- If customer sends a video, file, or shared post/link, acknowledge warmly and invite them to share a screenshot/photo or name of the dress so you can check live stock, age-wise price, and colors immediately.";

		// Append Trained Dress Catalog
		$dress_catalog = get_option('ama_dress_catalog', []);
		$catalog_images = [];
		if (is_array($dress_catalog) && !empty($dress_catalog)) {
			$context_extra .= "\n\n=== TRAINED DRESS CATALOG (USE THESE EXACT PRICES) ===\n";
			foreach ($dress_catalog as $idx => $dress) {
				$num = $idx + 1;
				$d_type         = $dress['dress_type'] ?? 'Co-ords Set';
				$wc_pid         = ! empty($dress['wc_product_id']) ? (int) $dress['wc_product_id'] : 0;
				$age_price_info = $dress['age_price_text'] ?? '';
				$wc_permalink   = $dress['permalink'] ?? '';
				$wc_desc_notes  = $dress['notes'] ?? '';
				$has_image      = ! empty($dress['image_url']);

				// Always refresh live price, stock, link & size/description from WooCommerce if linked
				if ($wc_pid > 0 && function_exists('wc_get_product')) {
					$wc_prod = wc_get_product($wc_pid);
					if ($wc_prod && 'publish' === $wc_prod->get_status()) {
						$has_image = $has_image || ! empty($wc_prod->get_image_id());
						if ($has_image && $website_suggestion) {
							$wc_permalink = AMA_Product_Manager::get_short_readable_link($wc_pid, (string) $wc_prod->get_permalink());
						} else {
							$wc_permalink = '';
						}
						$live_desc = trim(wp_strip_all_tags($wc_prod->get_short_description() . ' ' . $wc_prod->get_description()));
						if ('' !== $live_desc) {
							$wc_desc_notes = wp_trim_words($live_desc, 100, '…');
						}
						$theme_custom = AMA_Product_Manager::get_theme_custom_age_prices($wc_pid, (float) ($wc_prod->get_regular_price() ?: $wc_prod->get_price()));
						if (!empty($theme_custom['age_prices_text'])) {
							$age_price_info = $theme_custom['age_prices_text'];
						} elseif ($wc_prod->is_type('variable')) {
							$live_ap = [];
							foreach ($wc_prod->get_children() as $vid) {
								$vobj = wc_get_product($vid);
								if ($vobj && '' !== $vobj->get_price()) {
									$v_attrs = implode(' ', array_filter($vobj->get_attributes()));
									$live_ap[] = ($v_attrs ?: $vobj->get_name()) . ': ' . $currency_symbol . $vobj->get_price() . ($vobj->is_in_stock() ? '' : ' [Out of Stock]');
								}
							}
							if (!empty($live_ap)) {
								$age_price_info = implode(', ', $live_ap);
							}
						} elseif ('' !== $wc_prod->get_price()) {
							// Preserve custom age-wise prices if already configured in Dress Catalog; only use simple WC price if empty.
							if ('' === trim((string) $age_price_info)) {
								$age_price_info = $currency_symbol . $wc_prod->get_price() . ($wc_prod->is_in_stock() ? ' (In Stock)' : ' (Out of Stock)');
							} else {
								$age_price_info .= $wc_prod->is_in_stock() ? ' (In Stock)' : ' (Out of Stock)';
							}
						}
					}
				} elseif ($has_image && $website_suggestion && ! empty($wc_permalink)) {
					$wc_permalink = AMA_Product_Manager::get_short_readable_link($wc_pid, $wc_permalink);
				} else {
					$wc_permalink = '';
				}

				if ('' === $age_price_info) {
					if (!empty($dress['variants']) && is_array($dress['variants'])) {
						$v_strings = [];
						foreach ($dress['variants'] as $v) {
							$v_strings[] = ($v['age'] ?? '') . ': ' . $currency_symbol . ($v['price'] ?? '');
						}
						$age_price_info = implode(', ', $v_strings);
					} else {
						$age_price_info = ($dress['age'] ?? '') . ': ' . $currency_symbol . ($dress['price'] ?? '');
					}
				}

				$line = sprintf(
					"[Dress #%d] %sType: %s | Name: %s | Colors & Stock: %s | WooCommerce Price & Age: %s",
					$num,
					$wc_pid > 0 ? ('WC Product ID: ' . $wc_pid . ' | ') : '',
					$d_type,
					$dress['name'] ?? '',
					$dress['color'] ?? '',
					$age_price_info
				);
				if (!empty($wc_permalink)) {
					$line .= ' | Link: ' . $wc_permalink;
				}
				if (!empty($wc_desc_notes)) {
					$line .= ' | Sizes/Details: ' . $wc_desc_notes;
				}
				if (!empty($dress['ai_visual_signature'])) {
					$line .= ' | Visual Features: ' . $dress['ai_visual_signature'];
				}
				$context_extra .= $line . "\n";

				$cat_img_url = $dress['image_url'] ?? '';
				if ($wc_pid > 0 && !empty($wc_prod) && $wc_prod->get_image_id()) {
					$med_url = wp_get_attachment_image_url($wc_prod->get_image_id(), 'medium');
					if (!empty($med_url)) {
						$cat_img_url = $med_url;
					}
				}
				if (!empty($cat_img_url) && count($catalog_images) < 40) {
					$catalog_images[] = [
						'label' => sprintf('Catalog Dress #%d (Type: %s | Name: %s | Colors & Stock: %s | Age & Prices: %s%s)', $num, $d_type, $dress['name'] ?? '', $dress['color'] ?? '', $age_price_info, !empty($wc_permalink) ? (' | Link: ' . $wc_permalink) : ''),
						'url' => $cat_img_url,
					];
				}
			}
		}

		// Also include any published WooCommerce products with images not yet in $catalog_images (up to 40 total)
		if (count($catalog_images) < 40 && function_exists('wc_get_products')) {
			$existing_urls = array_column($catalog_images, 'url');
			$wc_extra = wc_get_products(['status' => 'publish', 'limit' => 40, 'orderby' => 'date', 'order' => 'DESC']);
			foreach ($wc_extra as $wcp) {
				if (count($catalog_images) >= 40) {
					break;
				}
				$img_id = $wcp->get_image_id();
				if (!$img_id) {
					continue;
				}
				$m_url = wp_get_attachment_image_url($img_id, 'medium') ?: wp_get_attachment_image_url($img_id, 'full');
				if (empty($m_url) || in_array($m_url, $existing_urls, true)) {
					continue;
				}
				$pid = $wcp->get_id();
				$plink = $website_suggestion ? AMA_Product_Manager::get_short_readable_link($pid, (string) $wcp->get_permalink()) : '';
				$tc = AMA_Product_Manager::get_theme_custom_age_prices($pid, (float) ($wcp->get_regular_price() ?: $wcp->get_price()));
				$p_info = !empty($tc['age_prices_text']) ? $tc['age_prices_text'] : ($currency_symbol . $wcp->get_price());
				$catalog_images[] = [
					'label' => sprintf('WC Product #%d (Name: %s | Age & Prices: %s%s)', $pid, $wcp->get_name(), $p_info, $plink ? (' | Link: ' . $plink) : ''),
					'url' => $m_url,
				];
				$existing_urls[] = $m_url;
			}
		}

		$messages = [
			['role' => 'system', 'content' => $system_prompt . $context_extra],
		];

		// Include past history (up to 30 recent messages merged into clean alternating turns for full continuity)
		$history = AMA_Conversation_Manager::build_history_context($conv_id, 30);
		foreach ($history as $h) {
			$messages[] = $h;
		}

		// Attach customer image URLs (excluding stickers) and voice/audio URLs for multimodal Gemini understanding
		$customer_image_urls = [];
		$customer_audio_urls = [];
		if (!empty($attachments) && is_array($attachments)) {
			foreach ($attachments as $att) {
				$att_type = $att['type'] ?? '';
				$att_url  = $att['payload']['url'] ?? '';
				if ('image' === $att_type && !empty($att_url) && empty($att['payload']['sticker_id']) && !str_contains((string) $user_text, 'Thumbs-Up') && !str_contains((string) $user_text, 'sticker]')) {
					$customer_image_urls[] = $att_url;
				} elseif ('audio' === $att_type && !empty($att_url)) {
					$customer_audio_urls[] = $att_url;
				}
			}
		}

		if (!empty($customer_audio_urls)) {
			$audio_note = "\n[VOICE MESSAGE INSTRUCTIONS: Listen carefully to the customer's voice message (Bengali/English/Banglish). Understand their exact question, dress/age/color/order/delivery request, check the previous chat history and Dress Catalog / WooCommerce tools, and reply naturally and helpfully in their language.]";
			$last_idx = count($messages) - 1;
			if ($last_idx >= 1 && 'user' === ($messages[$last_idx]['role'] ?? '')) {
				$messages[$last_idx]['content'] .= $audio_note;
				$messages[$last_idx]['audio_urls'] = $customer_audio_urls;
			} else {
				$messages[] = [
					'role'       => 'user',
					'content'    => ($user_text ?: 'Customer sent a voice message') . $audio_note,
					'audio_urls' => $customer_audio_urls,
				];
			}
		}

		// Only re-attach a recent customer image if the customer is giving a short age/size/availability follow-up (e.g. "3.5", "eita ache?") AND NOT a price objection or already-answered discussion
		$is_price_objection = (bool) preg_match('/dam|দাম|kom|কম|discount|ডিসকাউন্ট|beshi|বেশি|bashi|fixed|ফিক্সড/iu', $user_text);
		$is_image_followup  = (bool) preg_match('/^\s*\d+(?:[.,]\d+)?\s*(?:bochor|বছর|year|yr|yrs|month|mas|মাস)?\s*$|^eita|eta|এটা|এইটা|ache|আছে|price|কত|koto|size|সাইজ|map|মাপ/iu', trim($user_text));
		if (empty($customer_image_urls) && empty($customer_audio_urls) && !$is_price_objection && $is_image_followup && mb_strlen(trim($user_text)) <= 30) {
			$recent_img_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT attachments_json FROM {$wpdb->prefix}ama_messages WHERE conversation_id = %d AND direction = 'incoming' AND attachments_json IS NOT NULL ORDER BY created_at DESC, id DESC LIMIT 3",
					$conv_id
				),
				ARRAY_A
			) ?: [];
			foreach ($recent_img_rows as $rir) {
				$atts = json_decode((string) $rir['attachments_json'], true);
				if (is_array($atts)) {
					foreach ($atts as $att) {
						if (($att['type'] ?? '') === 'image' && !empty($att['payload']['url']) && empty($att['payload']['sticker_id'])) {
							$customer_image_urls[] = $att['payload']['url'];
							break 2;
						}
					}
				}
			}
		}

		if (!empty($customer_image_urls)) {
			$vision_note = "\n[STRICT IMAGE ANALYSIS & COLOR-MATCHING RULES: "
				. "1. FIRST carefully analyze the customer's image and identify these exact details: "
				. "(a) Dress Type: Co-ords (জামা + প্যান্ট/পাজামা), Skirt Set (জামা + স্কার্ট), or Frock (ফ্রক); "
				. "(b) Jama/Top Color (জামার কালার, e.g. গোলাপি/Pink, বেগুনি/Purple, গাঢ় নীল/Dark Blue); "
				. "(c) Pant/Skirt Color (প্যান্ট বা স্কার্টের কালার, e.g. সাদা/White, নীল/Blue); and "
				. "(d) Embroidery/print design. "
				. "2. SECOND compare against each [ITEM #N] catalog image below. BOTH Jama Color AND Pant/Skirt Color AND Dress Type MUST match the SAME catalog image! NEVER match a Pink Jama + White Pant dress to a Dark Blue dress, or a Purple Top + White Skirt to a Blue Frock! "
				. "3. IN YOUR REPLY: Briefly mention the analyzed details of the dress from the photo (যেমন: ড্রেসটি কোন টাইপ—কো-অর্ডস নাকি স্কার্ট সেট নাকি ফ্রক, জামার কালার এবং প্যান্ট/স্কার্টের কালার কী). "
				. "4. ONLY IF an exact color + type match exists in our catalog: share ONLY the exact age's price (if age is known; otherwise warmly ask baby's age without listing all prices)" . ($website_suggestion ? ", and share the short Link" : "") . ". "
				. "5. IF NO catalog image has the exact same Jama Color + Pant/Skirt Color + Dress Type: DO NOT link or suggest a wrong-colored dress! Honestly state the color/type you see in their photo and politely say this exact photo isn't matched in our catalog — and let them know if they want this design or any custom color (যেকোনো কালার দেওয়া যাবে), they can share the dress name or details. NEVER output [Product Card: ...] text.]";
			$last_idx = count($messages) - 1;
			if ($last_idx >= 1 && 'user' === ($messages[$last_idx]['role'] ?? '')) {
				$messages[$last_idx]['content'] .= $vision_note;
				$messages[$last_idx]['image_urls'] = $customer_image_urls;
				$messages[$last_idx]['catalog_images'] = $catalog_images;
			} else {
				$messages[] = [
					'role' => 'user',
					'content' => ($user_text ?: 'Customer sent an image') . $vision_note,
					'image_urls' => $customer_image_urls,
					'catalog_images' => $catalog_images,
				];
			}
		}

		$tools = AMA_AI_Engine::get_tool_definitions();
		if ( empty( AMA_Settings::get( 'enable_auto_order_creation', 1 ) ) ) {
			$tools = array_values( array_filter( $tools, function ( $t ) {
				return ( $t['function']['name'] ?? '' ) !== 'build_order_draft';
			} ) );
		}

		// First call to AI
		$response = AMA_AI_Engine::generate_response($messages, $tools);

		if (empty($response['success'])) {
			$err_reason = sanitize_text_field($response['error'] ?? 'AI could not generate a confident reply');
			AMA_Logger::error(
				AMA_Logger::CAT_AI,
				'AI generation failed.',
				['error' => $err_reason],
				$psid
			);

			// Only escalate to Needs Human when admin explicitly enabled Auto-Handover on AI Error
			if (!empty(AMA_Settings::get('enable_auto_handover_on_fail', 0))) {
				AMA_Human_Handover::activate_takeover($conv_id, 'AI could not reply: ' . mb_substr($err_reason, 0, 120));
				if (!empty(AMA_Settings::get('enable_handover_reply', 1))) {
					$handover_msg = ('bn' === $lang)
						? (AMA_Settings::get('handover_message_bn') ?: 'আপনাকে ধন্যবাদ। আমাদের একজন প্রতিনিধি শীঘ্রই আপনার সাথে যুক্ত হবেন।')
						: (AMA_Settings::get('handover_message_en') ?: 'Thank you. A customer support agent will connect with you shortly.');
					AMA_Facebook_API::send_text($psid, $handover_msg);
					AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'system', $handover_msg);
				}
			}
			return;
		}

		$tool_calls = $response['tool_calls'] ?? [];

		// Handle Tool Calls if any
		if (!empty($tool_calls)) {
			foreach ($tool_calls as $tool_call) {
				$func_name = $tool_call['function']['name'] ?? '';
				$raw_args = $tool_call['function']['arguments'] ?? '{}';
				$args = is_array($raw_args) ? $raw_args : json_decode($raw_args, true);
				$args = is_array($args) ? $args : [];

				if ('search_products' === $func_name) {
					$query = $args['query'] ?? '';
					$limit = isset($args['limit']) ? absint($args['limit']) : 4;
					$results = AMA_Product_Manager::search_products($query, $limit);

					// Append tool call and result to message history for second AI turn
					$messages[] = [
						'role' => 'assistant',
						'content' => null,
						'tool_calls' => [$tool_call],
					];
					$messages[] = [
						'role' => 'tool',
						'tool_call_id' => $fn_name_for_tool ?? $func_name,
						'content' => wp_json_encode($results),
					];

					// Ask AI to generate natural customer-facing summary of found products
					$second_res = AMA_AI_Engine::generate_response($messages);
					if (!empty($second_res['content'])) {
						$s_res = AMA_Facebook_API::send_text($psid, $second_res['content']);
						AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $second_res['content'], $s_res['mid'] ?? ($s_res['message_id'] ?? null), ['tool' => 'search_products']);
						self::maybe_send_product_card_for_reply($psid, $conv_id, $second_res['content'], $dress_catalog);

						// If customer asked to see photos/images, also share WooCommerce product images
						if (!empty($results) && preg_match('/ছবি|ফটো|দেখান|দেখতে|pic|photo|image|picture/iu', $user_text)) {
							$sent_imgs = 0;
							foreach ($results as $prod_item) {
								if ($sent_imgs >= 3) break;
								if (!empty($prod_item['image_url'])) {
									$img_res = AMA_Facebook_API::send_image($psid, $prod_item['image_url']);
									if (!empty($img_res['success'])) {
										$sent_imgs++;
										AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', '[Product Image: ' . ($prod_item['name'] ?? '') . ']', $img_res['message_id'] ?? null, ['product_id' => $prod_item['id'] ?? 0], [['type' => 'image', 'payload' => ['url' => $prod_item['image_url']]]]);
									}
								}
							}
						}

						AMA_Conversation_Manager::transition_state($conv_id, AMA_Conversation_Manager::STATE_PRODUCT_DISCOVERY);
						return;
					}
				} elseif ('send_product_image' === $func_name) {
					$prod_id = absint($args['product_id'] ?? 0);
					$img_url = esc_url_raw($args['image_url'] ?? '');
					$caption = sanitize_text_field($args['caption'] ?? '');

					if ($prod_id > 0 && empty($img_url) && function_exists('wc_get_product')) {
						$wc_p = wc_get_product($prod_id);
						if ($wc_p && $wc_p->get_image_id()) {
							$img_url = wp_get_attachment_image_url($wc_p->get_image_id(), 'large') ?: '';
						}
					}

					if (!empty($img_url)) {
						$img_res = AMA_Facebook_API::send_image($psid, $img_url);
						AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $caption ?: '[Product Image]', $img_res['message_id'] ?? null, ['tool' => 'send_product_image', 'product_id' => $prod_id], [['type' => 'image', 'payload' => ['url' => $img_url]]]);
					}
					if (!empty($caption)) {
						$cap_res = AMA_Facebook_API::send_text($psid, $caption);
						AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $caption, $cap_res['message_id'] ?? null);
					}
					return;
				} elseif ('get_product_details' === $func_name) {
					$prod_id = absint($args['product_id'] ?? 0);
					$details = AMA_Product_Manager::get_product_details($prod_id);

					$messages[] = [
						'role' => 'assistant',
						'content' => null,
						'tool_calls' => [$tool_call],
					];
					$messages[] = [
						'role' => 'tool',
						'tool_call_id' => $func_name,
						'content' => wp_json_encode($details),
					];

					$second_res = AMA_AI_Engine::generate_response($messages);
					if (!empty($second_res['content'])) {
						$d_res = AMA_Facebook_API::send_text($psid, $second_res['content']);
						AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $second_res['content'], $d_res['mid'] ?? ($d_res['message_id'] ?? null));
						self::maybe_send_product_card_for_reply($psid, $conv_id, $second_res['content'], $dress_catalog);
						AMA_Conversation_Manager::transition_state($conv_id, AMA_Conversation_Manager::STATE_PRODUCT_SELECTED);
						return;
					}
				} elseif ('build_order_draft' === $func_name) {
					// Backend independently validates everything
					$prod_id      = absint($args['product_id'] ?? 0);
					$var_id       = absint($args['variation_id'] ?? 0);
					$qty          = max(1, absint($args['quantity'] ?? 1));
					$c_name       = sanitize_text_field($args['customer_name'] ?? '');
					$c_phone      = sanitize_text_field($args['customer_phone'] ?? '');
					$c_addr       = sanitize_textarea_field($args['customer_address'] ?? '');
					$c_city       = sanitize_text_field($args['city'] ?? '');
					$baby_age     = sanitize_text_field($args['baby_age'] ?? '');
					$cust_color   = sanitize_text_field($args['customer_color'] ?? '');
					$prod_comment = sanitize_textarea_field($args['product_comments'] ?? '');
					$priv_note    = sanitize_textarea_field($args['private_note'] ?? '');

					// Attach most recent customer design reference image from this chat if available
					$ref_img_url = !empty($customer_image_urls[0]) ? esc_url_raw($customer_image_urls[0]) : '';
					if ('' === $ref_img_url) {
						$last_img_json = $wpdb->get_var(
							$wpdb->prepare(
								"SELECT attachments_json FROM {$wpdb->prefix}ama_messages WHERE conversation_id = %d AND direction = 'incoming' AND attachments_json IS NOT NULL ORDER BY created_at DESC, id DESC LIMIT 1",
								$conv_id
							)
						);
						if ($last_img_json) {
							$atts_dec = json_decode((string) $last_img_json, true);
							if (is_array($atts_dec)) {
								foreach ($atts_dec as $ad) {
									if (($ad['type'] ?? '') === 'image' && !empty($ad['payload']['url']) && empty($ad['payload']['sticker_id'])) {
										$ref_img_url = esc_url_raw($ad['payload']['url']);
										break;
									}
								}
							}
						}
					}

					$items = [
						[
							'product_id'       => $prod_id,
							'variation_id'     => $var_id,
							'quantity'         => $qty,
							'baby_age'         => $baby_age,
							'customer_color'   => $cust_color,
							'product_comments' => $prod_comment,
							'design_image'     => $ref_img_url,
						],
					];

					$cust_details = [
						'name'         => $c_name,
						'phone'        => $c_phone,
						'address'      => $c_addr,
						'city'         => $c_city,
						'private_note' => $priv_note,
					];

					$draft_res = AMA_Order_Manager::create_or_update_draft($conv_id, $psid, $items, $cust_details);

					if ($draft_res['success']) {
						// State transition to AWAITING_CONFIRMATION
						AMA_Conversation_Manager::transition_state($conv_id, AMA_Conversation_Manager::STATE_AWAITING_CONFIRMATION);

						// Format summary & quick reply buttons
						$summary_msg = AMA_Order_Manager::format_order_summary($draft_res['draft'], $lang);

						$quick_replies = [
							[
								'content_type' => 'text',
								'title' => ('bn' === $lang) ? 'হ্যাঁ, কনফার্ম করুন' : 'Yes, Confirm',
								'payload' => 'CONFIRM_ORDER',
							],
							[
								'content_type' => 'text',
								'title' => ('bn' === $lang) ? 'না, বাতিল করুন' : 'No, Cancel',
								'payload' => 'CANCEL_ORDER',
							],
						];

						$sum_res = AMA_Facebook_API::send_text($psid, $summary_msg, $quick_replies);
						AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $summary_msg, $sum_res['mid'] ?? ($sum_res['message_id'] ?? null), ['action' => 'order_summary_presented']);
						return;
					} else {
						// Validation error in draft: inform user what is missing/invalid
						$err_text = implode("\n", $draft_res['errors']);
						$msg_to_user = ('bn' === $lang)
							? "অর্ডারটি সাজাতে কিছু তথ্যের প্রয়োজন:\n" . $err_text
							: "We need a bit more info to prepare your order:\n" . $err_text;

						AMA_Facebook_API::send_text($psid, $msg_to_user);
						AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $msg_to_user);
						return;
					}
				} elseif ('send_catalog_photos' === $func_name) {
					if (empty(AMA_Settings::get('enable_send_catalog_photos', 1))) {
						continue;
					}
					$req_type = mb_strtolower(trim((string) ($args['dress_type'] ?? '')));
					$limit    = max(1, min(8, absint($args['limit'] ?? 4)));

					$all_items  = get_option('ama_dress_catalog', []);
					$candidates = [];
					if (is_array($all_items)) {
						foreach (array_reverse($all_items) as $it) {
							if (empty($it['image_url'])) {
								continue;
							}
							if ('' !== $req_type) {
								$it_type = mb_strtolower((string) ($it['dress_type'] ?? ''));
								$it_name = mb_strtolower((string) ($it['name'] ?? ''));
								if (strpos($it_type, $req_type) === false && strpos($it_name, $req_type) === false) {
									continue;
								}
							}
							$candidates[] = $it;
							if (count($candidates) >= $limit) {
								break;
							}
						}
						// Fallback: if filtered type had no matches, send latest items from all types
						if (empty($candidates) && '' !== $req_type) {
							foreach (array_reverse($all_items) as $it) {
								if (empty($it['image_url'])) {
									continue;
								}
								$candidates[] = $it;
								if (count($candidates) >= $limit) {
									break;
								}
							}
						}
					}

					$sent_names = [];
					foreach ($candidates as $cand) {
						$img_url = esc_url_raw($cand['image_url']);
						$img_res = AMA_Facebook_API::send_image($psid, $img_url);
						if (!empty($img_res['success'])) {
							$sent_names[] = (string) ($cand['name'] ?? 'Design');
							AMA_Conversation_Manager::record_message(
								$conv_id,
								$psid,
								'outgoing',
								'ai',
								'[Catalog Photo: ' . ($cand['name'] ?? 'Design') . ']',
								$img_res['mid'] ?? ($img_res['message_id'] ?? null),
								['source' => 'catalog_photos'],
								[
									[
										'type'    => 'image',
										'payload' => ['url' => $img_url],
									],
								]
							);
						}
					}

					if (!empty($sent_names)) {
						$ask_msg = ('bn' === $lang)
							? 'আমাদের কিছু সুন্দর কালেকশন পাঠালাম। এর মধ্যে কোন ডিজাইনটি আপনার পছন্দ হয়েছে এবং বেবির বয়স কত জানাবেন? 😊'
							: 'Here are some of our collections! Which design would you like, and what is your baby\'s age? 😊';
					} else {
						$ask_msg = ('bn' === $lang)
							? 'দুঃখিত, এই মুহূর্তে ক্যাটালগে ছবি লোড করা যায়নি। আমাদের প্রতিনিধি শীঘ্রই আপনাকে ছবি পাঠিয়ে দেবেন।'
							: 'Sorry, we could not load catalog photos right now. Our team will share them with you shortly.';
					}
					$ask_res = AMA_Facebook_API::send_text($psid, $ask_msg);
					AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $ask_msg, $ask_res['mid'] ?? ($ask_res['message_id'] ?? null));
					return;
				} elseif ('request_human_handover' === $func_name) {
					$reason = $args['reason'] ?? 'AI requested handover';
					AMA_Human_Handover::activate_takeover($conv_id, $reason);

					if (!empty(AMA_Settings::get('enable_handover_reply', 1))) {
						$handover_msg = ('bn' === $lang)
							? (AMA_Settings::get('handover_message_bn') ?: 'আপনাকে ধন্যবাদ। আমাদের একজন প্রতিনিধি শীঘ্রই আপনার সাথে যুক্ত হবেন।')
							: (AMA_Settings::get('handover_message_en') ?: 'Thank you. A customer support agent will connect with you shortly.');

						AMA_Facebook_API::send_text($psid, $handover_msg);
						AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'system', $handover_msg);
					}
					return;
				}
			}
		}

		// Standard text response
		$reply_text = self::clean_messenger_text(trim($response['content'] ?? ''));
		if (!empty($reply_text)) {
			$send_res = AMA_Facebook_API::send_text($psid, $reply_text);
			$status = (!empty($send_res['success'])) ? 'delivered' : 'failed';
			AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $reply_text, $send_res['mid'] ?? ($send_res['message_id'] ?? null), [
				'provider' => $response['provider'] ?? 'gemini',
				'model' => $response['model'] ?? '',
				'delivery_status' => $status,
				'facebook_error' => $send_res['error'] ?? null,
			]);

			if (empty($send_res['success'])) {
				AMA_Logger::error(AMA_Logger::CAT_FACEBOOK, 'Failed to deliver AI reply to Messenger PSID: ' . $psid . ' - Error: ' . ($send_res['error'] ?? 'Unknown'));
			} else {
				// Safety sync: if the AI wrote a handover promise in plain text without invoking request_human_handover,
				// immediately pause AI & flag the chat as Needs Human (without sending a duplicate handover message).
				if (self::reply_promises_human_handover($reply_text)) {
					AMA_Human_Handover::activate_takeover($conv_id, 'AI escalated to human agent in reply');
				} else {
					self::maybe_send_product_card_for_reply($psid, $conv_id, $reply_text, $dress_catalog);
				}
			}
		}
	}

	/**
	 * Detect whether an AI reply explicitly told the customer that a human representative will connect.
	 */
	private static function reply_promises_human_handover(string $text): bool
	{
		if ('' === $text) {
			return false;
		}
		$patterns = [
			'/প্রতিনিধি.{0,35}(যুক্ত হবেন|যোগাযোগ করবেন|জানিয়ে দিচ্ছি|জানিয়ে দিচ্ছি|জানাচ্ছি|কথা বলবেন|রিপ্লাই দেবেন)/iu',
			'/আমাদের (একজন )?(টিম|এজেন্ট|অ্যাডমিন|প্রতিনিধি).{0,35}(শীঘ্রই|দ্রুত|খুব শীঘ্রই)/iu',
			'/(human|live|support)?\s*(agent|representative|admin|team).{0,30}(connect|contact|reach out|reply|assist|get back).{0,20}(shortly|soon|with you)/iu',
		];
		foreach ($patterns as $pat) {
			if (preg_match($pat, $text)) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Strip Markdown asterisks/backticks, hallucinated [Product Card] tags, and shorten store product URLs for Messenger.
	 */
	private static function clean_messenger_text(string $text): string
	{
		if ('' === $text) {
			return '';
		}
		$text = preg_replace('/\[(Product Card|Product Image):[^\]]*\]/i', '', $text);
		$text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);
		$text = preg_replace('/(?<!\S)\*([^\*\n]+?)\*(?!\S)/u', '$1', $text);
		$text = str_replace('`', '', $text);

		$website_suggestion = !empty(AMA_Settings::get('enable_website_suggestion', 1));
		if (function_exists('home_url')) {
			$host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
			if ($host !== '') {
				$q_host = preg_quote($host, '/');
				if ($website_suggestion) {
					$text = preg_replace('/https?:\/\/(?:www\.)?' . $q_host . '\/?(?:\?p=|d\/)(\d+)/i', $host . '/d/$1', $text);
				} else {
					$text = preg_replace('/(?:https?:\/\/)?(?:www\.)?' . $q_host . '[^\s]*/i', '', $text);
				}
			}
		}

		return trim(preg_replace("/\n{3,}/", "\n\n", $text));
	}

	/**
	 * When an AI reply includes a readable short product link (?p=ID or /d/ID), send a Messenger
	 * product card WITH its image (never send a card/link without an image).
	 */
	private static function maybe_send_product_card_for_reply(string $psid, int $conv_id, string $reply_text, array $dress_catalog): void
	{
		if (empty(AMA_Settings::get('enable_website_suggestion', 1))) {
			return;
		}
		if (empty($reply_text) || ! preg_match_all('/(?:https?:\/\/[^\s\)\]>]+|[a-z0-9.-]+\.[a-z]{2,}\/d\/\d+)/i', $reply_text, $matches)) {
			return;
		}

		$elements = [];
		$seen_ids = [];
		foreach ($matches[0] as $raw_url) {
			$url = rtrim($raw_url, '.,;!?"\'');
			if (!preg_match('/^https?:\/\//i', $url)) {
				$url = 'https://' . $url;
			}
			$pid = 0;
			if (preg_match('/(?:[?&]p=|\/d\/)(\d+)/', $url, $m)) {
				$pid = (int) $m[1];
			}

			$title = '';
			$img   = '';
			$sub   = '';

			if ($pid > 0 && function_exists('wc_get_product')) {
				$prod = wc_get_product($pid);
				if ($prod && 'publish' === $prod->get_status() && $prod->get_image_id()) {
					$img   = wp_get_attachment_image_url($prod->get_image_id(), 'large') ?: '';
					$title = $prod->get_name();
					$url   = AMA_Product_Manager::get_short_readable_link($pid, (string) $prod->get_permalink());
				}
			}

			if (empty($img) && ! empty($dress_catalog)) {
				foreach ($dress_catalog as $item) {
					$item_pid = ! empty($item['wc_product_id']) ? (int) $item['wc_product_id'] : 0;
					$item_url = ! empty($item['permalink']) ? $item['permalink'] : '';
					if (($pid > 0 && $item_pid === $pid) || ($item_url && $item_url === $url)) {
						if (! empty($item['image_url'])) {
							$img   = $item['image_url'];
							$title = $item['name'] ?? ($title ?: 'Dress');
							$sub   = $item['age_price_text'] ?? '';
							$url   = $item_pid > 0 ? AMA_Product_Manager::get_short_readable_link($item_pid, $url) : rawurldecode($url);
						}
						break;
					}
				}
			}

			// Never send a card if there is no product image
			if (empty($img) || empty($title)) {
				continue;
			}
			$key = $pid > 0 ? ('p_' . $pid) : md5($url);
			if (isset($seen_ids[$key])) {
				continue;
			}
			$seen_ids[$key] = true;

			$elements[] = [
				'title'          => mb_substr($title, 0, 80),
				'image_url'      => $img,
				'subtitle'       => mb_substr($sub ?: 'View age-wise sizes & order on website', 0, 80),
				'default_action' => [
					'type' => 'web_url',
					'url'  => $url,
				],
				'buttons'        => [
					[
						'type'  => 'web_url',
						'url'   => $url,
						'title' => 'View & Order',
					],
				],
			];
			if (count($elements) >= 3) {
				break;
			}
		}

		if (! empty($elements)) {
			// Avoid sending the exact same product card again if it was already sent in the last 10 messages
			global $wpdb;
			$card_marker = '[Product Card: ' . $elements[0]['title'] . ']';
			$already_sent_card = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM (SELECT message_text FROM {$wpdb->prefix}ama_messages WHERE conversation_id = %d ORDER BY created_at DESC, id DESC LIMIT 10) recent WHERE message_text = %s",
					$conv_id,
					$card_marker
				)
			);
			if ($already_sent_card > 0) {
				return;
			}
			$card_res = AMA_Facebook_API::send_generic_template($psid, $elements);
			if (! empty($card_res['success'])) {
				AMA_Conversation_Manager::record_message(
					$conv_id,
					$psid,
					'outgoing',
					'ai',
					'[Product Card: ' . $elements[0]['title'] . ']',
					$card_res['message_id'] ?? null,
					['type' => 'product_card'],
					[['type' => 'image', 'payload' => ['url' => $elements[0]['image_url']]]]
				);
			}
		}
	}

	/**
	 * Execute WooCommerce order creation upon affirmative customer confirmation.
	 */
	private static function execute_order_placement(int $conv_id, string $psid, array $draft, string $lang): void
	{
		$placement = AMA_Order_Manager::create_wc_order_from_draft((int) $draft['id']);

		if ($placement['success']) {
			AMA_Conversation_Manager::transition_state($conv_id, AMA_Conversation_Manager::STATE_ORDER_CREATED);

			$order_id = $placement['order_id'];
			$symbol = function_exists('get_woocommerce_currency_symbol') ? html_entity_decode(get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8') : '৳';

			if ('bn' === $lang) {
				$msg = sprintf(
					"🎉 অভিনন্দন! আপনার অর্ডারটি সফলভাবে সম্পন্ন হয়েছে।\n\n📦 অর্ডার আইডি: #%d\n💰 সর্বমোট মূল্য: %s%s (ক্যাশ অন ডেলিভারি)\n\nআমাদের ডেলিভারি টিম শীঘ্রই পণ্যটি আপনার ঠিকানায় পৌঁছে দেবে। আমাদের সাথে থাকার জন্য ধন্যবাদ!",
					$order_id,
					$symbol,
					wc_format_decimal($draft['total'], 2)
				);
			} else {
				$msg = sprintf(
					"🎉 Congratulations! Your order has been placed successfully.\n\n📦 Order ID: #%d\n💰 Total: %s%s (Cash on Delivery)\n\nOur team will process and deliver your package soon. Thank you for shopping with us!",
					$order_id,
					$symbol,
					wc_format_decimal($draft['total'], 2)
				);
			}

			// Send with post-purchase update tag if possible
			$ord_res = AMA_Facebook_API::send_text($psid, $msg, [], 'RESPONSE');
			AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $msg, $ord_res['mid'] ?? ($ord_res['message_id'] ?? null), ['order_id' => $order_id]);
		} else {
			// Order creation failed
			AMA_Logger::error(AMA_Logger::CAT_ORDER_CREATION, 'Order placement error: ' . $placement['error'], null, (string) $draft['id']);

			$msg = ('bn' === $lang)
				? 'দুঃখিত, অর্ডারটি কনফার্ম করার সময় একটি ত্রুটি ঘটেছে: ' . $placement['error'] . '। অনুগ্রহ করে কিছুক্ষণ পর চেষ্টা করুন অথবা আমাদের প্রতিনিধির সাথে যোগাযোগ করুন।'
				: 'Sorry, an error occurred while confirming your order: ' . $placement['error'] . '. Please contact support.';

			AMA_Facebook_API::send_text($psid, $msg);
			AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'system', $msg);
		}
	}

	/**
	 * Execute order cancellation on customer cancellation request.
	 */
	private static function execute_order_cancellation(int $conv_id, string $psid, array $draft, string $lang): void
	{
		global $wpdb;

		$drafts_table = $wpdb->prefix . 'ama_order_drafts';
		$wpdb->update($drafts_table, ['status' => 'cancelled'], ['id' => $draft['id']]);

		AMA_Conversation_Manager::transition_state($conv_id, AMA_Conversation_Manager::STATE_CANCELLED);

		$msg = ('bn' === $lang)
			? 'আপনার অনুরোধ অনুযায়ী অর্ডারটি বাতিল করা হয়েছে। আপনি যদি অন্য কোনো পণ্য দেখতে চান, আমাকে জানাতে পারেন!'
			: 'Your order draft has been cancelled as requested. Let us know if you would like to explore other items!';

		AMA_Facebook_API::send_text($psid, $msg);
		AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $msg);
	}

	/**
	 * Handle unsupported attachments gracefully.
	 */
	private static function handle_unsupported_attachment(int $conv_id, string $psid, array $attachments, ?string $mid): void
	{
		AMA_Conversation_Manager::record_message(
			$conv_id,
			$psid,
			'incoming',
			'customer',
			'[Attachment received]',
			$mid,
			['attachments' => $attachments],
			$attachments
		);

		$reply = 'আমরা আপনার পাঠানো ফাইল/সংযুক্তি পেয়েছি। আপনি যদি কোনো নির্দিষ্ট পণ্য বা অর্ডার সম্পর্কে জানতে চান, অনুগ্রহ করে টেক্সট লিখে মেসেজ দিন।';
		AMA_Facebook_API::send_text($psid, $reply);
		AMA_Conversation_Manager::record_message($conv_id, $psid, 'outgoing', 'ai', $reply);
	}
}


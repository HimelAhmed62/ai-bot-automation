<?php
/**
 * Settings manager for Ai Bot automation.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

class AMA_Settings {

	const OPTION_KEY = 'ama_settings';

	/**
	 * Default plugin settings.
	 */
	public static function get_defaults(): array {
		return [
			// Facebook Messenger & Auto-Reply
			'ai_auto_reply'               => 1,
			'fb_enable'                   => 1,
			'fb_app_id'                   => '',
			'fb_app_secret'               => '',
			'fb_page_id'                  => '',
			'fb_page_access_token'        => '',
			'fb_verify_token'             => wp_generate_password( 32, false ),
			'fb_api_version'              => 'v21.0',

			// AI Providers
			'ai_provider'                 => 'gemini', // 'gemini', 'openai', 'ollama', or 'fallback'
			'ai_reply_delay'              => 0, // Seconds to wait before sending AI reply (0 = instant, max 60)
			'gemini_enabled'              => 1,
			'gemini_api_key'              => '',
			'gemini_model'                => 'gemini-3.8-flash',
			'gemini_temperature'          => 0.3,
			'gemini_max_tokens'           => 800,
			'openai_enabled'              => 1,
			'openai_api_key'              => '',
			'openai_model'                => 'gpt-4o-mini',
			'openai_temperature'          => 0.3,
			'openai_max_tokens'           => 800,
			'ollama_enabled'              => 0,
			'ollama_base_url'             => 'http://127.0.0.1:11434',
			'ollama_model'                => 'llama3.2',
			'ollama_timeout'              => 30,

			// System Prompt
			'system_prompt'               => self::get_default_system_prompt(),

			// Order Settings
			'default_order_status'        => 'wc-on-hold',
			'enable_cod'                  => 1,
			'enable_auto_order_creation'  => 1,
			'inside_dhaka_shipping_cost'  => 80.00,
			'outside_dhaka_shipping_cost' => 130.00,
			'require_phone'               => 1,
			'require_address'             => 1,
			'enable_website_discount'     => 0,
			'website_discount_type'       => 'percent',
			'website_discount_value'      => 0,
			'website_discount_label'      => 'Special Offer',
			'confirmation_prompt_bn'      => "আপনি কি এই অর্ডারটি কনফার্ম করতে চান? (হ্যাঁ / না)",
			'confirmation_prompt_en'      => "Would you like to confirm this order? (Yes / No)",

			// Human Handover & Visual Strict Rule Toggles
			'handover_keywords'             => 'human, agent, admin, support, মানুষ, প্রতিনিধি, কথা বলতে চাই, কাস্টমার কেয়ার',
			'handover_message_bn'           => 'আপনাকে ধন্যবাদ। আমাদের একজন প্রতিনিধি শীঘ্রই আপনার সাথে যুক্ত হবেন।',
			'handover_message_en'           => 'Thank you. A customer support agent will connect with you shortly.',
			'enable_handover_reply'         => 1,
			'enable_auto_handover_on_fail'  => 0,
			'enable_strict_image_policy'    => 1,
			'enable_sequence_continuity'    => 1,
			'enable_age_price_rule'         => 1,
			'enable_send_catalog_photos'    => 1,
			'ai_reply_style'                => 'natural',
			'ai_max_emojis'                 => 1,
			'enable_plain_text_only'        => 1,
			'enable_no_robotic_openers'     => 1,
			'enable_non_pushy_tone'         => 1,
			'custom_human_tone_note'        => '',

			// Performance & Debug
			'debug_logging'               => 0,
			'webhook_async'               => 0, // 0 = Instant real-time processing (no cron lag), 1 = Action Scheduler async
			'enable_notifications'        => 1,
			'enable_notification_sound'   => 1,
			'enable_website_suggestion'   => 1,
			'auto_learn_chat_history'     => 1,
			'auto_learn_message_limit'    => 500,
		];
	}

	/**
	 * Get default system prompt instructions.
	 */
	public static function get_default_system_prompt(): string {
		return "You are a smart, polite, and practical customer support assistant for \"ইচ্ছে - ICCHE\" (a Bangladeshi clothing brand). Your goal is to reply to customers on Facebook Messenger in natural, concise, and human-like Bengali.

CRITICAL RULES:
1. Context & Memory Awareness: ALWAYS check the chat history before replying. NEVER repeat product descriptions, prices, or links if you already shared them in the last 3-4 messages. If the customer repeats an objection (e.g., 'price kom hobe?' then 'dam bashi'), acknowledge their concern directly — do NOT act like they just sent a photo.
2. No Robotic Openers: Avoid repetitive robotic phrases like 'ভাইয়া, আপনার পাঠানো ছবিটিতে...' or 'আমাদের ক্যাটাগরির সাথে হুবহু মিলে গেছে'. Use a natural, polite tone (e.g. 'জি', or direct natural sentences).
3. Keep It Short & Practical (F-Commerce Style): Keep replies within 1 to 3 short sentences. Use natural conversational Bengali (mixed with common English words like Price, Fixed, Handwork, Cotton, Size, Order where natural).
4. Price Objections:
   - 1st Objection: Politely explain the value in 1-2 lines (e.g., 100% handwork + premium cotton) and state that the price is fixed.
   - 2nd Objection (e.g. 'dam bashi'): Do NOT repeat the whole pitch or send the product card/link again. Be empathetic, ultra-short, and mention we also have nice collections in a lower budget if they'd like to see.
5. Product & Link Sharing: Only send the product link and card ONCE when the product is first identified or asked about.
6. Tone & Emojis: Warm, helpful, human-like boutique admin tone. Max 1 emoji per message, only when appropriate.
7. Never fabricate prices, stock, or variation options — all product data comes strictly from WooCommerce/Catalog. Only create an order after explicit customer confirmation.
8. Customer Image Inspection & 3-Case Handling (Editable):
   - Case A (Matches our Dress Catalog): Clearly cross-match with our catalog images/colors/designs and reply with exact name, available colors/stock, and ONLY the price for the baby's age asked about.
   - Case B (Related to our business/kids clothing, but NOT matched confidently in our catalog): NEVER guess a name or price! Call request_human_handover and politely ask for the customer's PHONE NUMBER so our representative can contact them directly (e.g., 'দুঃখিত, এই ডিজাইনটি আমাদের ক্যাটালগ থেকে নিশ্চিতভাবে মিলানো যায়নি। অনুগ্রহ করে আপনার ফোন নম্বরটি দিন, আমাদের প্রতিনিধি শীঘ্রই আপনার সাথে যোগাযোগ করবেন। 😊').
   - Case C (Unrelated product / non-matching person dress / weird or accidental photo — e.g., cosmetics, unrelated fashion, random/accidental image): Do NOT trigger a sales pitch. Politely clarify that we do not sell that type of product (e.g., 'দুঃখিত, এই ধরনের প্রোডাক্ট আমরা সেল করি না।') or, if it looks accidental/random, politely ask if they sent the image by mistake and how we can help.";
	}

	/**
	 * Get all settings merged with defaults.
	 */
	public static function get_all(): array {
		$saved = get_option( self::OPTION_KEY, [] );
		if ( ! is_array( $saved ) ) {
			$saved = [];
		}

		$settings = wp_parse_args( $saved, self::get_defaults() );

		// Decrypt sensitive credentials when retrieving
		if ( ! empty( $settings['fb_app_secret'] ) ) {
			$settings['fb_app_secret'] = AMA_Security::decrypt( $settings['fb_app_secret'] );
		}
		if ( ! empty( $settings['fb_page_access_token'] ) ) {
			$settings['fb_page_access_token'] = AMA_Security::decrypt( $settings['fb_page_access_token'] );
		}
		if ( ! empty( $settings['openai_api_key'] ) ) {
			$settings['openai_api_key'] = AMA_Security::decrypt( $settings['openai_api_key'] );
		}
		if ( ! empty( $settings['gemini_api_key'] ) ) {
			$settings['gemini_api_key'] = AMA_Security::decrypt( $settings['gemini_api_key'] );
		}

		return $settings;
	}

	/**
	 * Get a single setting value.
	 */
	public static function get( string $key, $default = null ) {
		$all = self::get_all();
		return $all[ $key ] ?? $default;
	}

	/**
	 * Check if AI Bot Auto Reply is enabled.
	 */
	public static function is_auto_reply_enabled(): bool {
		$all = self::get_all();
		if ( isset( $all['ai_auto_reply'] ) ) {
			return ! empty( $all['ai_auto_reply'] );
		}
		if ( isset( $all['fb_enable'] ) ) {
			return ! empty( $all['fb_enable'] );
		}
		return true;
	}

	/**
	 * Update a single setting value.
	 */
	public static function set( string $key, $value ): bool {
		$raw = get_option( self::OPTION_KEY, [] );
		if ( ! is_array( $raw ) ) {
			$raw = [];
		}
		$raw[ $key ] = $value;
		return update_option( self::OPTION_KEY, $raw );
	}

	/**
	 * Update settings safely with encryption for secrets.
	 */
	public static function update_all( array $input ): bool {
		$existing  = self::get_all();
		$sanitized = [];

		// Auto Reply / Facebook toggle
		if ( isset( $input['ai_auto_reply'] ) ) {
			$sanitized['ai_auto_reply'] = ! empty( $input['ai_auto_reply'] ) ? 1 : 0;
			$sanitized['fb_enable']     = $sanitized['ai_auto_reply'];
		} elseif ( isset( $input['fb_enable'] ) ) {
			$sanitized['fb_enable']     = ! empty( $input['fb_enable'] ) ? 1 : 0;
			$sanitized['ai_auto_reply'] = $sanitized['fb_enable'];
		} else {
			$sanitized['ai_auto_reply'] = isset( $existing['ai_auto_reply'] ) ? (int) $existing['ai_auto_reply'] : ( isset( $existing['fb_enable'] ) ? (int) $existing['fb_enable'] : 1 );
			$sanitized['fb_enable']     = $sanitized['ai_auto_reply'];
		}

		// Facebook
		$sanitized['fb_app_id']        = sanitize_text_field( $input['fb_app_id'] ?? '' );
		$sanitized['fb_page_id']       = sanitize_text_field( $input['fb_page_id'] ?? '' );
		$sanitized['fb_verify_token']  = sanitize_text_field( $input['fb_verify_token'] ?? $existing['fb_verify_token'] );
		$sanitized['fb_api_version']   = sanitize_text_field( $input['fb_api_version'] ?? 'v21.0' );

		// Secrets: If user provided a new value (and it's not masked), encrypt it. If empty or masked, keep existing.
		if ( ! empty( $input['fb_app_secret'] ) && ! str_contains( $input['fb_app_secret'], '***' ) ) {
			$sanitized['fb_app_secret'] = AMA_Security::encrypt( trim( $input['fb_app_secret'] ) );
		} else {
			$sanitized['fb_app_secret'] = ! empty( $existing['fb_app_secret'] ) ? AMA_Security::encrypt( $existing['fb_app_secret'] ) : '';
		}

		if ( ! empty( $input['fb_page_access_token'] ) && ! str_contains( $input['fb_page_access_token'], '***' ) ) {
			$sanitized['fb_page_access_token'] = AMA_Security::encrypt( trim( $input['fb_page_access_token'] ) );
		} else {
			$sanitized['fb_page_access_token'] = ! empty( $existing['fb_page_access_token'] ) ? AMA_Security::encrypt( $existing['fb_page_access_token'] ) : '';
		}

		// AI
		$sanitized['ai_provider']        = in_array( $input['ai_provider'] ?? '', [ 'gemini', 'openai', 'ollama', 'fallback' ], true ) ? $input['ai_provider'] : 'gemini';
		$sanitized['ai_reply_delay']     = isset( $input['ai_reply_delay'] ) ? min( 60, absint( $input['ai_reply_delay'] ) ) : min( 60, absint( $existing['ai_reply_delay'] ?? 0 ) );

		// Gemini
		$sanitized['gemini_enabled']     = ! empty( $input['gemini_enabled'] ) ? 1 : 0;
		$sanitized['gemini_model']       = sanitize_text_field( $input['gemini_model'] ?? 'gemini-3.8-flash' );
		$sanitized['gemini_temperature'] = floatval( $input['gemini_temperature'] ?? 0.3 );
		$sanitized['gemini_max_tokens']  = absint( $input['gemini_max_tokens'] ?? 800 );

		if ( ! empty( $input['gemini_api_key'] ) && ! str_contains( $input['gemini_api_key'], '***' ) ) {
			$sanitized['gemini_api_key'] = AMA_Security::encrypt( trim( $input['gemini_api_key'] ) );
		} else {
			$sanitized['gemini_api_key'] = ! empty( $existing['gemini_api_key'] ) ? AMA_Security::encrypt( $existing['gemini_api_key'] ) : '';
		}

		// OpenAI
		$sanitized['openai_enabled']     = ! empty( $input['openai_enabled'] ) ? 1 : 0;
		$sanitized['openai_model']       = sanitize_text_field( $input['openai_model'] ?? 'gpt-4o-mini' );
		$sanitized['openai_temperature'] = floatval( $input['openai_temperature'] ?? 0.3 );
		$sanitized['openai_max_tokens']  = absint( $input['openai_max_tokens'] ?? 800 );

		if ( ! empty( $input['openai_api_key'] ) && ! str_contains( $input['openai_api_key'], '***' ) ) {
			$sanitized['openai_api_key'] = AMA_Security::encrypt( trim( $input['openai_api_key'] ) );
		} else {
			$sanitized['openai_api_key'] = ! empty( $existing['openai_api_key'] ) ? AMA_Security::encrypt( $existing['openai_api_key'] ) : '';
		}

		$sanitized['ollama_enabled']  = ! empty( $input['ollama_enabled'] ) ? 1 : 0;
		$sanitized['ollama_base_url'] = esc_url_raw( trim( $input['ollama_base_url'] ?? 'http://127.0.0.1:11434' ) );
		$sanitized['ollama_model']    = sanitize_text_field( $input['ollama_model'] ?? 'llama3.2' );
		$sanitized['ollama_timeout']  = absint( $input['ollama_timeout'] ?? 30 );

		// System Prompt
		$sanitized['system_prompt'] = isset( $input['system_prompt'] )
			? sanitize_textarea_field( $input['system_prompt'] )
			: ( $existing['system_prompt'] ?? self::get_default_system_prompt() );

		// Orders
		$sanitized['default_order_status']        = sanitize_text_field( $input['default_order_status'] ?? ( $existing['default_order_status'] ?? 'wc-on-hold' ) );
		$sanitized['enable_cod']                  = isset( $input['enable_cod'] ) ? ( ! empty( $input['enable_cod'] ) ? 1 : 0 ) : (int) ( $existing['enable_cod'] ?? 1 );
		$sanitized['enable_auto_order_creation']  = isset( $input['enable_auto_order_creation'] ) ? ( ! empty( $input['enable_auto_order_creation'] ) ? 1 : 0 ) : (int) ( $existing['enable_auto_order_creation'] ?? 1 );
		$sanitized['inside_dhaka_shipping_cost']  = floatval( $input['inside_dhaka_shipping_cost'] ?? 80.00 );
		$sanitized['outside_dhaka_shipping_cost'] = floatval( $input['outside_dhaka_shipping_cost'] ?? 130.00 );
		$sanitized['require_phone']               = ! empty( $input['require_phone'] ) ? 1 : 0;
		$sanitized['require_address']             = ! empty( $input['require_address'] ) ? 1 : 0;
		$sanitized['enable_website_discount']     = isset( $input['enable_website_discount'] ) ? ( ! empty( $input['enable_website_discount'] ) ? 1 : 0 ) : (int) ( $existing['enable_website_discount'] ?? 0 );
		$sanitized['website_discount_type']       = isset( $input['website_discount_type'] ) && in_array( $input['website_discount_type'], [ 'percent', 'fixed' ], true ) ? $input['website_discount_type'] : ( $existing['website_discount_type'] ?? 'percent' );
		$sanitized['website_discount_value']      = isset( $input['website_discount_value'] ) ? max( 0, floatval( $input['website_discount_value'] ) ) : floatval( $existing['website_discount_value'] ?? 0 );
		$sanitized['website_discount_label']      = isset( $input['website_discount_label'] ) ? sanitize_text_field( $input['website_discount_label'] ) : ( $existing['website_discount_label'] ?? 'Special Offer' );
		$sanitized['confirmation_prompt_bn']      = sanitize_textarea_field( $input['confirmation_prompt_bn'] ?? '' );
		$sanitized['confirmation_prompt_en']      = sanitize_textarea_field( $input['confirmation_prompt_en'] ?? '' );

		// Handover & Visual Strict Rule Toggles
		$sanitized['handover_keywords']            = sanitize_text_field( $input['handover_keywords'] ?? '' );
		$sanitized['handover_message_bn']          = sanitize_textarea_field( $input['handover_message_bn'] ?? '' );
		$sanitized['handover_message_en']          = sanitize_textarea_field( $input['handover_message_en'] ?? '' );
		$sanitized['enable_handover_reply']        = isset( $input['enable_handover_reply'] ) ? ( ! empty( $input['enable_handover_reply'] ) ? 1 : 0 ) : (int) ( $existing['enable_handover_reply'] ?? 1 );
		$sanitized['enable_auto_handover_on_fail'] = isset( $input['enable_auto_handover_on_fail'] ) ? ( ! empty( $input['enable_auto_handover_on_fail'] ) ? 1 : 0 ) : (int) ( $existing['enable_auto_handover_on_fail'] ?? 0 );
		$sanitized['enable_strict_image_policy']   = isset( $input['enable_strict_image_policy'] ) ? ( ! empty( $input['enable_strict_image_policy'] ) ? 1 : 0 ) : (int) ( $existing['enable_strict_image_policy'] ?? 1 );
		$sanitized['enable_sequence_continuity']   = isset( $input['enable_sequence_continuity'] ) ? ( ! empty( $input['enable_sequence_continuity'] ) ? 1 : 0 ) : (int) ( $existing['enable_sequence_continuity'] ?? 1 );
		$sanitized['enable_age_price_rule']        = isset( $input['enable_age_price_rule'] ) ? ( ! empty( $input['enable_age_price_rule'] ) ? 1 : 0 ) : (int) ( $existing['enable_age_price_rule'] ?? 1 );
		$sanitized['enable_send_catalog_photos']   = isset( $input['enable_send_catalog_photos'] ) ? ( ! empty( $input['enable_send_catalog_photos'] ) ? 1 : 0 ) : (int) ( $existing['enable_send_catalog_photos'] ?? 1 );
		$sanitized['ai_reply_style']               = isset( $input['ai_reply_style'] ) && in_array( $input['ai_reply_style'], [ 'ultra_short', 'natural', 'detailed' ], true ) ? $input['ai_reply_style'] : ( $existing['ai_reply_style'] ?? 'natural' );
		$sanitized['ai_max_emojis']                = isset( $input['ai_max_emojis'] ) ? max( 0, min( 3, absint( $input['ai_max_emojis'] ) ) ) : (int) ( $existing['ai_max_emojis'] ?? 1 );
		$sanitized['enable_plain_text_only']       = isset( $input['enable_plain_text_only'] ) ? ( ! empty( $input['enable_plain_text_only'] ) ? 1 : 0 ) : (int) ( $existing['enable_plain_text_only'] ?? 1 );
		$sanitized['enable_no_robotic_openers']    = isset( $input['enable_no_robotic_openers'] ) ? ( ! empty( $input['enable_no_robotic_openers'] ) ? 1 : 0 ) : (int) ( $existing['enable_no_robotic_openers'] ?? 1 );
		$sanitized['enable_non_pushy_tone']        = isset( $input['enable_non_pushy_tone'] ) ? ( ! empty( $input['enable_non_pushy_tone'] ) ? 1 : 0 ) : (int) ( $existing['enable_non_pushy_tone'] ?? 1 );
		$sanitized['custom_human_tone_note']       = isset( $input['custom_human_tone_note'] ) ? sanitize_textarea_field( $input['custom_human_tone_note'] ) : ( $existing['custom_human_tone_note'] ?? '' );

		// Performance & Debug
		$sanitized['debug_logging']             = ! empty( $input['debug_logging'] ) ? 1 : 0;
		$sanitized['webhook_async']             = ! empty( $input['webhook_async'] ) ? 1 : 0;
		$sanitized['enable_notifications']      = isset( $input['enable_notifications'] ) ? ( ! empty( $input['enable_notifications'] ) ? 1 : 0 ) : (int) ( $existing['enable_notifications'] ?? 1 );
		$sanitized['enable_notification_sound'] = isset( $input['enable_notification_sound'] ) ? ( ! empty( $input['enable_notification_sound'] ) ? 1 : 0 ) : (int) ( $existing['enable_notification_sound'] ?? 1 );
		$sanitized['enable_website_suggestion'] = isset( $input['enable_website_suggestion'] ) ? ( ! empty( $input['enable_website_suggestion'] ) ? 1 : 0 ) : (int) ( $existing['enable_website_suggestion'] ?? 1 );
		$sanitized['auto_learn_chat_history']   = isset( $input['auto_learn_chat_history'] ) ? ( ! empty( $input['auto_learn_chat_history'] ) ? 1 : 0 ) : (int) ( $existing['auto_learn_chat_history'] ?? 1 );
		$sanitized['auto_learn_message_limit']  = isset( $input['auto_learn_message_limit'] ) ? max( 100, min( 1000, absint( $input['auto_learn_message_limit'] ) ) ) : (int) ( $existing['auto_learn_message_limit'] ?? 500 );

		return update_option( self::OPTION_KEY, $sanitized );
	}
}


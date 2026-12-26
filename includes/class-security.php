<?php
/**
 * Security, encryption, signature verification, and sanitization.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

class AMA_Security {

	/**
	 * Verify Meta Webhook SHA-256 HMAC Signature.
	 *
	 * @param string $payload Raw HTTP request payload.
	 * @param string $signature_header The X-Hub-Signature-256 header.
	 * @param string $app_secret The configured Facebook App Secret.
	 * @return bool True if valid, false otherwise.
	 */
	public static function verify_meta_signature( string $payload, string $signature_header, string $app_secret ): bool {
		$app_secret       = trim( $app_secret );
		$signature_header = trim( $signature_header );

		if ( empty( $signature_header ) || empty( $app_secret ) ) {
			return false;
		}

		// Header is usually in the format: sha256=<hash>
		$parts = explode( '=', $signature_header, 2 );
		if ( count( $parts ) !== 2 || strtolower( trim( $parts[0] ) ) !== 'sha256' ) {
			return false;
		}

		$provided_hash = trim( $parts[1] );
		if ( empty( $provided_hash ) ) {
			return false;
		}

		$expected_hash = hash_hmac( 'sha256', $payload, $app_secret );

		return hash_equals( $expected_hash, $provided_hash );
	}

	/**
	 * Encrypt sensitive credentials for database storage.
	 *
	 * @param string $plaintext Value to encrypt.
	 * @return string Encrypted base64 encoded string.
	 */
	public static function encrypt( string $plaintext ): string {
		$plaintext = trim( preg_replace( '/[\x00-\x1F\x7F\xA0]/u', '', (string) $plaintext ) );

		if ( empty( $plaintext ) ) {
			return '';
		}

		if ( ! extension_loaded( 'openssl' ) ) {
			return base64_encode( $plaintext ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		}

		$key       = self::get_encryption_key();
		$cipher    = 'aes-256-cbc';
		$ivlen     = openssl_cipher_iv_length( $cipher );
		$iv        = openssl_random_pseudo_bytes( $ivlen );
		$encrypted = openssl_encrypt( $plaintext, $cipher, $key, 0, $iv );

		if ( false === $encrypted ) {
			return $plaintext;
		}

		return base64_encode( $iv . '::' . $encrypted ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
	}

	/**
	 * Decrypt stored credential.
	 *
	 * @param string $ciphertext Encrypted base64 string.
	 * @return string Decrypted plaintext.
	 */
	public static function decrypt( string $ciphertext ): string {
		if ( empty( $ciphertext ) ) {
			return '';
		}

		$raw = base64_decode( $ciphertext, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		if ( false === $raw ) {
			return $ciphertext;
		}

		if ( ! str_contains( $raw, '::' ) ) {
			return $raw;
		}

		$parts = explode( '::', $raw, 2 );
		if ( count( $parts ) !== 2 ) {
			return $ciphertext;
		}

		$key       = self::get_encryption_key();
		$cipher    = 'aes-256-cbc';
		$iv        = $parts[0];
		$encrypted = $parts[1];

		$decrypted = openssl_decrypt( $encrypted, $cipher, $key, 0, $iv );
		return false !== $decrypted ? $decrypted : $ciphertext;
	}

	/**
	 * Derive encryption key from WordPress salts.
	 *
	 * @return string 32-byte key.
	 */
	private static function get_encryption_key(): string {
		$salt = defined( 'AUTH_KEY' ) ? AUTH_KEY : 'ama-fallback-encryption-salt-key';
		if ( defined( 'SECURE_AUTH_KEY' ) ) {
			$salt .= SECURE_AUTH_KEY;
		}
		return hash( 'sha256', $salt, true );
	}

	/**
	 * Sanitize and normalize Bangladesh or international phone numbers.
	 *
	 * @param string $phone Raw phone string.
	 * @return string Clean phone number (e.g. 01712345678 or +8801712345678).
	 */
	public static function sanitize_phone( string $phone ): string {
		// Convert Bengali digits to English digits
		$bn_digits = [ '০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯' ];
		$en_digits = [ '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ];
		$phone     = str_replace( $bn_digits, $en_digits, $phone );

		// Strip everything except numbers and leading plus
		$cleaned = preg_replace( '/[^\d+]/', '', $phone );
		if ( null === $cleaned ) {
			return '';
		}

		return trim( $cleaned );
	}

	/**
	 * Validate phone number format (supports Bangladesh mobile formats: 013-019).
	 *
	 * @param string $phone Sanitized phone string.
	 * @return bool True if valid phone.
	 */
	public static function validate_phone( string $phone ): bool {
		$cleaned = self::sanitize_phone( $phone );

		// Match Bangladesh format: +8801XXXXXXXXX or 8801XXXXXXXXX or 01XXXXXXXXX (11 digits starting with 013-019)
		if ( preg_match( '/^(?:\+?88)?01[3-9]\d{8}$/', $cleaned ) ) {
			return true;
		}

		// Fallback for general valid phone numbers (10 to 15 digits)
		if ( preg_match( '/^\+?[0-9]{10,15}$/', $cleaned ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Sanitize customer input to guard against prompt injection and malicious control sequences.
	 *
	 * @param string $text Raw input message.
	 * @return string Sanitized message for AI consumption.
	 */
	public static function sanitize_for_prompt( string $text ): string {
		$text = wp_strip_all_tags( $text );

		// Remove null bytes and dangerous control characters
		$text = str_replace( [ "\0", "\r" ], [ '', '' ], $text );

		// Guard against attempts to inject artificial system role tags
		$blocked_tags = [
			'system:',
			'<|im_start|>',
			'<|im_end|>',
			'<|endoftext|>',
			'[INST]',
			'[/INST]',
			'<<SYS>>',
			'<</SYS>>',
			'### Instruction:',
			'### Human:',
			'### Assistant:',
		];

		foreach ( $blocked_tags as $tag ) {
			$text = str_ireplace( $tag, ' ', $text );
		}

		// Truncate excessively long individual incoming messages (limit to 2000 chars)
		if ( mb_strlen( $text ) > 2000 ) {
			$text = mb_substr( $text, 0, 2000 );
		}

		return trim( $text );
	}

	/**
	 * Check rate limit for a specific PSID (e.g., max 30 messages in 1 minute).
	 *
	 * @param string $psid Facebook PSID.
	 * @param int    $max_requests Max allowed requests.
	 * @param int    $period_seconds Time period in seconds.
	 * @return bool True if allowed, false if rate limited.
	 */
	public static function check_rate_limit( string $psid, int $max_requests = 30, int $period_seconds = 60 ): bool {
		$transient_key = 'ama_rate_' . md5( $psid );
		$count         = (int) get_transient( $transient_key );

		if ( $count >= $max_requests ) {
			return false;
		}

		set_transient( $transient_key, $count + 1, $period_seconds );
		return true;
	}

	/**
	 * Verify current user has admin permissions and validate nonce.
	 *
	 * @param string $nonce Nonce string.
	 * @param string $action Nonce action name.
	 * @return bool True if authorized, false otherwise.
	 */
	public static function verify_admin( string $nonce, string $action = 'ama_admin_nonce' ): bool {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		return (bool) wp_verify_nonce( $nonce, $action );
	}

	/**
	 * Strip sensitive keys from data before logging or returning.
	 *
	 * @param mixed $data Array or object.
	 * @return mixed Masked data.
	 */
	public static function mask_secrets( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}

		$sensitive_keys = [
			'app_secret',
			'page_access_token',
			'api_key',
			'gemini_api_key',
			'openai_api_key',
			'x-goog-api-key',
			'token',
			'verify_token',
			'authorization',
			'x-hub-signature-256',
			'password',
		];

		foreach ( $data as $key => $val ) {
			if ( is_array( $val ) ) {
				$data[ $key ] = self::mask_secrets( $val );
			} elseif ( is_string( $key ) && in_array( strtolower( $key ), $sensitive_keys, true ) ) {
				$data[ $key ] = '***REDACTED***';
			}
		}

		return $data;
	}
}


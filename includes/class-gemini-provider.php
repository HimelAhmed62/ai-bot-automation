<?php
/**
 * Google Gemini API Provider implementation.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

class AMA_Gemini_Provider implements AMA_AI_Provider_Interface {

	const API_BASE = 'https://generativelanguage.googleapis.com/v1beta/models';

	/**
	 * Send chat completion request to Google Gemini API.
	 *
	 * @param array $messages Standard message list [['role' => 'user'|'assistant'|'system', 'content' => ...]].
	 * @param array $tools Available OpenAI-style tool definitions.
	 * @param array $options Generation options.
	 * @return array
	 */
	public function chat( array $messages, array $tools = [], array $options = [] ): array {
		$api_key = AMA_Settings::get( 'gemini_api_key' );
		if ( empty( $api_key ) ) {
			return [
				'success' => false,
				'error'   => 'Google Gemini API key is missing.',
			];
		}

		$model       = $options['model'] ?? AMA_Settings::get( 'gemini_model', 'gemini-3.8-flash' );
		$temperature = isset( $options['temperature'] ) ? floatval( $options['temperature'] ) : floatval( AMA_Settings::get( 'gemini_temperature', 0.3 ) );
		$max_tokens  = isset( $options['max_tokens'] ) ? absint( $options['max_tokens'] ) : absint( AMA_Settings::get( 'gemini_max_tokens', 800 ) );

		// Separate system prompt(s) and chat contents (concatenate so zero instructions are ever overwritten)
		$system_parts = [];
		$contents     = [];

		foreach ( $messages as $msg ) {
			$role    = $msg['role'] ?? 'user';
			$content = $msg['content'] ?? '';

			if ( 'system' === $role ) {
				$sys_txt = trim( (string) $content );
				if ( '' !== $sys_txt ) {
					$system_parts[] = $sys_txt;
				}
				continue;
			}

			// Map assistant -> model
			$gemini_role = ( 'assistant' === $role ) ? 'model' : 'user';

			if ( 'tool' === $role ) {
				// Tool response in Gemini
				$contents[] = [
					'role'  => 'function',
					'parts' => [
						[
							'functionResponse' => [
								'name'     => $msg['tool_call_id'] ?? 'tool_result',
								'response' => [ 'content' => (string) $content ],
							],
						],
					],
				];
			} elseif ( 'assistant' === $role && ! empty( $msg['tool_calls'] ) && is_array( $msg['tool_calls'] ) ) {
				// Preserve model functionCall turn so subsequent functionResponse is valid
				$fc_parts = [];
				foreach ( $msg['tool_calls'] as $tc ) {
					$fn_name = $tc['function']['name'] ?? '';
					$raw_arg = $tc['function']['arguments'] ?? '{}';
					$fn_args = is_array( $raw_arg ) ? $raw_arg : ( json_decode( (string) $raw_arg, true ) ?: [] );
					if ( '' !== $fn_name ) {
						$fc_parts[] = [
							'functionCall' => [
								'name' => $fn_name,
								'args' => ! empty( $fn_args ) ? $fn_args : new stdClass(),
							],
						];
					}
				}
				if ( ! empty( $fc_parts ) ) {
					$contents[] = [
						'role'  => 'model',
						'parts' => $fc_parts,
					];
				}
			} elseif ( ! empty( $content ) || ! empty( $msg['image_urls'] ) || ! empty( $msg['audio_urls'] ) ) {
				$parts = [];
				if ( ! empty( $content ) ) {
					$parts[] = [ 'text' => (string) $content ];
				}
				if ( ! empty( $msg['audio_urls'] ) && is_array( $msg['audio_urls'] ) ) {
					$loaded_audio = false;
					foreach ( $msg['audio_urls'] as $aud_url ) {
						$inline_aud = self::fetch_media_inline_part( (string) $aud_url, 'audio' );
						if ( $inline_aud ) {
							$parts[] = [ 'text' => '=== CUSTOMER VOICE MESSAGE (LISTEN & REPLY CAREFULLY) ===' ];
							$parts[] = $inline_aud;
							$loaded_audio = true;
						}
					}
					if ( ! $loaded_audio ) {
						$parts[] = [ 'text' => '[SYSTEM NOTE: Customer voice message could not be downloaded. Politely let them know and ask them to type their question or send a dress photo.]' ];
					}
				}
				if ( ! empty( $msg['image_urls'] ) && is_array( $msg['image_urls'] ) ) {
					$loaded_customer_img = false;
					foreach ( $msg['image_urls'] as $img_url ) {
						$inline = self::fetch_image_inline_part( (string) $img_url );
						if ( $inline ) {
							$parts[] = [ 'text' => '=== CUSTOMER SENT THIS DRESS IMAGE (IDENTIFY THIS) ===' ];
							$parts[] = $inline;
							$loaded_customer_img = true;
						}
					}
					if ( ! $loaded_customer_img ) {
						$parts[] = [ 'text' => '[SYSTEM NOTE: Customer image could not be downloaded. Do NOT guess. Reply that our representative will check stock and inform them shortly.]' ];
					}
				}
				if ( ! empty( $msg['catalog_images'] ) && is_array( $msg['catalog_images'] ) ) {
					$parts[] = [ 'text' => '=== OUR STORE DRESS CATALOG IMAGES FOR STRICT VISUAL CROSS-CHECK ===' ];
					foreach ( $msg['catalog_images'] as $c_idx => $cat_img ) {
						$inline = self::fetch_image_inline_part( (string) ( $cat_img['url'] ?? '' ) );
						if ( $inline ) {
							$parts[] = [ 'text' => '[ITEM #' . ( $c_idx + 1 ) . '] ' . (string) ( $cat_img['label'] ?? 'Catalog Dress:' ) ];
							$parts[] = $inline;
						}
					}
				}
				if ( ! empty( $parts ) ) {
					$contents[] = [
						'role'  => $gemini_role,
						'parts' => $parts,
					];
				}
			}
		}

		// Ensure at least one content entry exists
		if ( empty( $contents ) ) {
			$contents[] = [
				'role'  => 'user',
				'parts' => [ [ 'text' => 'Hello' ] ],
			];
		}

		$body = [
			'contents'         => $contents,
			'generationConfig' => [
				'temperature'     => $temperature,
				'maxOutputTokens' => $max_tokens,
			],
		];

		if ( ! empty( $system_parts ) ) {
			$body['system_instruction'] = [
				'parts' => [
					[ 'text' => implode( "\n\n", $system_parts ) ],
				],
			];
		}

		// Translate tool declarations to Gemini schema
		if ( ! empty( $tools ) ) {
			$gemini_functions = [];
			foreach ( $tools as $t ) {
				if ( isset( $t['function'] ) ) {
					$fn = $t['function'];
					$gemini_functions[] = [
						'name'        => $fn['name'],
						'description' => $fn['description'] ?? '',
						'parameters'  => $fn['parameters'] ?? new stdClass(),
					];
				}
			}

			if ( ! empty( $gemini_functions ) ) {
				$body['tools'] = [
					[ 'function_declarations' => $gemini_functions ],
				];
			}
		}

		// Clean endpoint without exposing the API key in the URL query string
		$endpoint = sprintf( '%s/%s:generateContent', self::API_BASE, rawurlencode( $model ) );

		$response = wp_remote_post(
			$endpoint,
			[
				'headers'   => [
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $api_key,
				],
				'body'      => wp_json_encode( $body ),
				'timeout'   => 35,
				'sslverify' => true,
			]
		);

		if ( is_wp_error( $response ) ) {
			$err = $response->get_error_message();
			$sanitized_err = str_replace( $api_key, '***REDACTED***', $err );
			AMA_Logger::error( AMA_Logger::CAT_AI, 'Google Gemini HTTP request error: ' . $sanitized_err, [ 'model' => $model ] );
			return [
				'success' => false,
				'error'   => $sanitized_err,
			];
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$data     = json_decode( $raw_body, true );

		if ( 200 !== $code || empty( $data['candidates'] ) ) {
			$raw_err = $data['error']['message'] ?? ( 'Gemini API HTTP ' . $code . ': ' . $raw_body );
			$sanitized_err = str_replace( $api_key, '***REDACTED***', $raw_err );

			// Check for model not found / deprecated error
			if ( 404 === $code || str_contains( $sanitized_err, 'models/' ) || str_contains( $sanitized_err, 'not found' ) ) {
				$sanitized_err = sprintf(
					/* translators: %s: AI model name. */
					__( 'Model "%s" is not available or not supported on your API plan. Please switch to "gemini-3.8-flash" in AI Settings.', 'ai-messenger-automation' ),
					esc_html( $model )
				);
			}

			AMA_Logger::error(
				AMA_Logger::CAT_AI,
				'Google Gemini API Error: ' . $sanitized_err,
				[
					'code'  => $code,
					'model' => $model,
				]
			);

			return [
				'success' => false,
				'error'   => $sanitized_err,
			];
		}

		$candidate  = $data['candidates'][0] ?? [];
		$parts      = $candidate['content']['parts'] ?? [];
		$text_out   = '';
		$tool_calls = [];

		foreach ( $parts as $part ) {
			if ( isset( $part['text'] ) ) {
				$text_out .= $part['text'];
			}

			if ( isset( $part['functionCall'] ) ) {
				$fc = $part['functionCall'];
				$tool_calls[] = [
					'id'       => 'call_' . wp_generate_password( 8, false ),
					'type'     => 'function',
					'function' => [
						'name'      => $fc['name'] ?? '',
						'arguments' => wp_json_encode( $fc['args'] ?? [] ),
					],
				];
			}
		}

		$usage = [
			'prompt_tokens'     => $data['usageMetadata']['promptTokenCount'] ?? 0,
			'completion_tokens' => $data['usageMetadata']['candidatesTokenCount'] ?? 0,
			'total_tokens'      => $data['usageMetadata']['totalTokenCount'] ?? 0,
		];

		if ( class_exists( 'AMA_AI_Engine' ) ) {
			AMA_AI_Engine::record_token_usage( 'gemini', $model, $usage );
		}

		return [
			'success'    => true,
			'content'    => trim( $text_out ),
			'tool_calls' => $tool_calls,
			'usage'      => $usage,
			'provider'   => 'gemini',
			'model'      => $model,
		];
	}

	/**
	 * Download an image URL and convert it to a Gemini inline_data part.
	 *
	 * @param string $url Image URL.
	 * @return array|null
	 */
	private static function fetch_image_inline_part( string $url ): ?array {
		return self::fetch_media_inline_part( $url, 'image' );
	}

	/**
	 * Download an image or audio URL and convert it to a Gemini inline_data part.
	 *
	 * @param string $url  Media URL.
	 * @param string $kind 'image' or 'audio'.
	 * @return array|null
	 */
	private static function fetch_media_inline_part( string $url, string $kind = 'image' ): ?array {
		if ( empty( $url ) || ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return null;
		}

		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, [ 'http', 'https' ], true ) ) {
			return null;
		}

		$max_bytes    = ( 'audio' === $kind ) ? 10 * 1024 * 1024 : 5 * 1024 * 1024;
		$default_mime = ( 'audio' === $kind ) ? 'audio/mp4' : 'image/jpeg';

		// Read local WordPress uploads directly from disk (avoids HTTP loopback timeouts)
		if ( 'image' === $kind && function_exists( 'wp_upload_dir' ) ) {
			$uploads = wp_upload_dir();
			$baseurl = $uploads['baseurl'] ?? '';
			$basedir = $uploads['basedir'] ?? '';
			if ( ! empty( $baseurl ) && ! empty( $basedir ) && str_starts_with( $url, $baseurl ) ) {
				$rel_path   = substr( $url, strlen( $baseurl ) );
				$local_path = $basedir . $rel_path;
				$real_base  = realpath( $basedir );
				$real_file  = realpath( $local_path );
				if ( $real_base && $real_file && str_starts_with( $real_file, $real_base ) && file_exists( $real_file ) && filesize( $real_file ) <= $max_bytes ) {
					$raw = file_get_contents( $real_file );
					if ( false !== $raw ) {
						$mime = function_exists( 'mime_content_type' ) ? mime_content_type( $real_file ) : $default_mime;
						if ( empty( $mime ) || ! str_starts_with( (string) $mime, 'image/' ) ) {
							$mime = $default_mime;
						}
						return [
							'inline_data' => [
								'mime_type' => $mime,
								'data'      => base64_encode( $raw ),
							],
						];
					}
				}
			}
		}

		$http_get = function_exists( 'wp_safe_remote_get' ) ? 'wp_safe_remote_get' : 'wp_remote_get';
		$res      = $http_get(
			$url,
			[
				'timeout'     => 20,
				'redirection' => 5,
				'sslverify'   => true,
				'user-agent'  => 'Mozilla/5.0 (compatible; AIMessengerBot/1.1)',
			]
		);
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			AMA_Logger::warning( AMA_Logger::CAT_AI, 'Failed to download media for AI analysis.', [
				'kind'  => $kind,
				'url'   => substr( $url, 0, 120 ),
				'error' => is_wp_error( $res ) ? $res->get_error_message() : ( 'HTTP ' . wp_remote_retrieve_response_code( $res ) ),
			] );
			return null;
		}

		$body = wp_remote_retrieve_body( $res );
		if ( empty( $body ) || strlen( $body ) > $max_bytes ) {
			return null;
		}

		$mime = wp_remote_retrieve_header( $res, 'content-type' );
		if ( is_string( $mime ) && str_contains( $mime, ';' ) ) {
			$mime = trim( explode( ';', $mime )[0] );
		}
		if ( 'audio' === $kind ) {
			if ( empty( $mime ) || ( ! str_starts_with( (string) $mime, 'audio/' ) && 'video/mp4' !== $mime ) ) {
				$mime = 'audio/mp4';
			}
		} elseif ( empty( $mime ) || ! str_starts_with( (string) $mime, 'image/' ) ) {
			$mime = $default_mime;
		}

		return [
			'inline_data' => [
				'mime_type' => $mime,
				'data'      => base64_encode( $body ),
			],
		];
	}

	/**
	 * Test Google Gemini connection.
	 *
	 * @return array
	 */
	public function test_connection(): array {
		$api_key = AMA_Settings::get( 'gemini_api_key' );
		if ( empty( $api_key ) ) {
			return [
				'success' => false,
				'message' => __( 'Google Gemini API key is not configured.', 'ai-messenger-automation' ),
			];
		}

		$model = AMA_Settings::get( 'gemini_model', 'gemini-3.8-flash' );

		$res = $this->chat(
			[
				[ 'role' => 'user', 'content' => 'Hello. Reply with the single word "READY".' ],
			],
			[],
			[ 'max_tokens' => 10 ]
		);

		if ( ! empty( $res['success'] ) ) {
			return [
				'success' => true,
				/* translators: %s: AI model name. */
				'message' => sprintf( __( 'Google Gemini connection successful! (Model: %s)', 'ai-messenger-automation' ), esc_html( $model ) ),
			];
		}

		return [
			'success' => false,
			'message' => $res['error'] ?? __( 'Google Gemini connection failed.', 'ai-messenger-automation' ),
		];
	}

	/**
	 * Fetch live active Gemini models that support generateContent from the Gemini API.
	 *
	 * @param string|null $override_key Optional unsaved API key from settings input.
	 * @return array ['success' => bool, 'models' => array, 'error' => string]
	 */
	public function list_models( ?string $override_key = null ): array {
		$api_key = ! empty( $override_key ) ? trim( $override_key ) : AMA_Settings::get( 'gemini_api_key' );
		if ( empty( $api_key ) || str_contains( $api_key, '***' ) || '********' === $api_key ) {
			$api_key = AMA_Settings::get( 'gemini_api_key' );
		}

		if ( empty( $api_key ) ) {
			return [
				'success' => false,
				'models'  => [],
				'error'   => __( 'Google Gemini API key is not configured.', 'ai-messenger-automation' ),
			];
		}

		$endpoint = self::API_BASE . '?pageSize=100';
		$response = wp_remote_get(
			$endpoint,
			[
				'headers'   => [
					'x-goog-api-key' => $api_key,
				],
				'timeout'   => 15,
				'sslverify' => true,
			]
		);

		if ( is_wp_error( $response ) ) {
			$err = str_replace( $api_key, '***REDACTED***', $response->get_error_message() );
			return [
				'success' => false,
				'models'  => [],
				'error'   => $err,
			];
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $data['models'] ) || ! is_array( $data['models'] ) ) {
			$err = $data['error']['message'] ?? ( 'Gemini API HTTP ' . $code );
			return [
				'success' => false,
				'models'  => [],
				'error'   => str_replace( $api_key, '***REDACTED***', $err ),
			];
		}

		$models = [];
		foreach ( $data['models'] as $m ) {
			$methods = $m['supportedGenerationMethods'] ?? [];
			if ( ! is_array( $methods ) || ! in_array( 'generateContent', $methods, true ) ) {
				continue;
			}

			$raw_name = (string) ( $m['name'] ?? '' );
			$id       = preg_replace( '/^models\//', '', $raw_name );
			if ( '' === $id || str_contains( $id, 'embedding' ) || str_contains( $id, 'aqa' ) ) {
				continue;
			}

			$models[] = [
				'id'                 => $id,
				'display_name'       => (string) ( $m['displayName'] ?? $id ),
				'description'        => (string) ( $m['description'] ?? '' ),
				'input_token_limit'  => (int) ( $m['inputTokenLimit'] ?? 0 ),
				'output_token_limit' => (int) ( $m['outputTokenLimit'] ?? 0 ),
				'version'            => (string) ( $m['version'] ?? '' ),
			];
		}

		// Sort newest/recommended Gemini models first
		usort( $models, function ( $a, $b ) {
			$score_a = ( str_contains( $a['id'], 'flash' ) ? 2 : 0 ) + ( str_contains( $a['id'], 'latest' ) ? 1 : 0 );
			$score_b = ( str_contains( $b['id'], 'flash' ) ? 2 : 0 ) + ( str_contains( $b['id'], 'latest' ) ? 1 : 0 );
			if ( $score_a !== $score_b ) {
				return $score_b <=> $score_a;
			}
			return strcmp( $b['id'], $a['id'] );
		} );

		return [
			'success' => true,
			'models'  => $models,
			'error'   => '',
		];
	}
}


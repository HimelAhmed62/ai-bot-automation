<?php
/**
 * OpenAI API Provider implementation.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

class AMA_OpenAI_Provider implements AMA_AI_Provider_Interface {

	const API_URL = 'https://api.openai.com/v1/chat/completions';

	/**
	 * Send chat completion request.
	 *
	 * @param array $messages
	 * @param array $tools
	 * @param array $options
	 * @return array
	 */
	public function chat( array $messages, array $tools = [], array $options = [] ): array {
		$api_key = AMA_Settings::get( 'openai_api_key' );
		if ( empty( $api_key ) ) {
			return [
				'success' => false,
				'error'   => 'OpenAI API key is missing.',
			];
		}

		$model       = $options['model'] ?? AMA_Settings::get( 'openai_model', 'gpt-4o-mini' );
		$temperature = isset( $options['temperature'] ) ? floatval( $options['temperature'] ) : floatval( AMA_Settings::get( 'openai_temperature', 0.3 ) );
		$max_tokens  = isset( $options['max_tokens'] ) ? absint( $options['max_tokens'] ) : absint( AMA_Settings::get( 'openai_max_tokens', 800 ) );

		$body = [
			'model'       => $model,
			'messages'    => $messages,
			'temperature' => $temperature,
			'max_tokens'  => $max_tokens,
		];

		if ( ! empty( $tools ) ) {
			$body['tools']       = $tools;
			$body['tool_choice'] = 'auto';
		}

		$response = wp_remote_post(
			self::API_URL,
			[
				'headers'   => [
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $api_key,
				],
				'body'      => wp_json_encode( $body ),
				'timeout'   => 35,
				'sslverify' => true,
			]
		);

		if ( is_wp_error( $response ) ) {
			$err = $response->get_error_message();
			AMA_Logger::error( AMA_Logger::CAT_AI, 'OpenAI HTTP request error: ' . $err );
			return [
				'success' => false,
				'error'   => $err,
			];
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$data     = json_decode( $raw_body, true );

		if ( 200 !== $code || empty( $data['choices'] ) ) {
			$err_msg = $data['error']['message'] ?? ( 'OpenAI HTTP ' . $code . ': ' . $raw_body );
			AMA_Logger::error( AMA_Logger::CAT_AI, 'OpenAI API Error: ' . $err_msg, [ 'code' => $code ] );
			return [
				'success' => false,
				'error'   => $err_msg,
			];
		}

		$choice     = $data['choices'][0]['message'] ?? [];
		$content    = $choice['content'] ?? '';
		$tool_calls = $choice['tool_calls'] ?? [];
		$usage      = $data['usage'] ?? [];

		$rate_limits = [
			'limit_tokens'       => wp_remote_retrieve_header( $response, 'x-ratelimit-limit-tokens' ) ?: '',
			'remaining_tokens'   => wp_remote_retrieve_header( $response, 'x-ratelimit-remaining-tokens' ) ?: '',
			'limit_requests'     => wp_remote_retrieve_header( $response, 'x-ratelimit-limit-requests' ) ?: '',
			'remaining_requests' => wp_remote_retrieve_header( $response, 'x-ratelimit-remaining-requests' ) ?: '',
			'reset_tokens'       => wp_remote_retrieve_header( $response, 'x-ratelimit-reset-tokens' ) ?: '',
		];

		if ( class_exists( 'AMA_AI_Engine' ) ) {
			AMA_AI_Engine::record_token_usage( 'openai', $model, $usage, array_filter( $rate_limits ) );
		}

		return [
			'success'    => true,
			'content'    => (string) $content,
			'tool_calls' => $tool_calls,
			'usage'      => $usage,
			'provider'   => 'openai',
			'model'      => $model,
		];
	}

	/**
	 * Test OpenAI connection.
	 *
	 * @return array
	 */
	public function test_connection(): array {
		$api_key = AMA_Settings::get( 'openai_api_key' );
		if ( empty( $api_key ) ) {
			return [
				'success' => false,
				'message' => __( 'OpenAI API key is not configured.', 'ai-messenger-automation' ),
			];
		}

		$model = AMA_Settings::get( 'openai_model', 'gpt-4o-mini' );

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
				/* translators: %s: OpenAI model name. */
				'message' => sprintf( __( 'OpenAI connection successful! (Model: %s)', 'ai-messenger-automation' ), esc_html( $model ) ),
			];
		}

		return [
			'success' => false,
			'message' => $res['error'] ?? __( 'Connection failed.', 'ai-messenger-automation' ),
		];
	}

	/**
	 * Fetch live active chat models from OpenAI API.
	 *
	 * @param string|null $override_key Optional unsaved API key.
	 * @return array
	 */
	public function list_models( ?string $override_key = null ): array {
		$api_key = ! empty( $override_key ) ? trim( $override_key ) : AMA_Settings::get( 'openai_api_key' );
		if ( empty( $api_key ) || str_contains( $api_key, '***' ) || '********' === $api_key ) {
			$api_key = AMA_Settings::get( 'openai_api_key' );
		}

		if ( empty( $api_key ) ) {
			return [
				'success' => false,
				'models'  => [],
				'error'   => __( 'OpenAI API key is not configured.', 'ai-messenger-automation' ),
			];
		}

		$response = wp_remote_get(
			'https://api.openai.com/v1/models',
			[
				'headers'   => [
					'Authorization' => 'Bearer ' . $api_key,
				],
				'timeout'   => 15,
				'sslverify' => true,
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success' => false,
				'models'  => [],
				'error'   => $response->get_error_message(),
			];
		}

		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 !== $code || empty( $data['data'] ) || ! is_array( $data['data'] ) ) {
			$err = $data['error']['message'] ?? ( 'OpenAI HTTP ' . $code );
			return [
				'success' => false,
				'models'  => [],
				'error'   => $err,
			];
		}

		$models = [];
		foreach ( $data['data'] as $m ) {
			$id = (string) ( $m['id'] ?? '' );
			if ( '' === $id ) {
				continue;
			}
			// Keep chat-capable GPT & o-series models
			if ( ! preg_match( '/^(gpt-|o1|o3|o4|chatgpt-)/i', $id ) ) {
				continue;
			}
			if ( preg_match( '/(realtime|audio|transcribe|tts|image|dall-e|embedding|moderation|whisper|search)/i', $id ) ) {
				continue;
			}
			$models[] = [
				'id'           => $id,
				'display_name' => $id,
				'created'      => (int) ( $m['created'] ?? 0 ),
			];
		}

		usort( $models, function ( $a, $b ) {
			return ( $b['created'] ?? 0 ) <=> ( $a['created'] ?? 0 );
		} );

		return [
			'success' => true,
			'models'  => $models,
			'error'   => '',
		];
	}
}


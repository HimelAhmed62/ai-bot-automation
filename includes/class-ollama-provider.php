<?php
/**
 * Ollama API Provider implementation.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

class AMA_Ollama_Provider implements AMA_AI_Provider_Interface {

	/**
	 * Send chat completion request to Ollama.
	 *
	 * @param array $messages
	 * @param array $tools
	 * @param array $options
	 * @return array
	 */
	public function chat( array $messages, array $tools = [], array $options = [] ): array {
		$base_url = rtrim( AMA_Settings::get( 'ollama_base_url', 'http://127.0.0.1:11434' ), '/' );
		$model    = $options['model'] ?? AMA_Settings::get( 'ollama_model', 'llama3.2' );
		$timeout  = isset( $options['timeout'] ) ? absint( $options['timeout'] ) : absint( AMA_Settings::get( 'ollama_timeout', 30 ) );

		$endpoint = $base_url . '/api/chat';

		$body = [
			'model'    => $model,
			'messages' => $messages,
			'stream'   => false,
		];

		if ( ! empty( $tools ) ) {
			$body['tools'] = $tools;
		}

		$ssl_verify = ( str_starts_with( strtolower( $base_url ), 'https://' ) && ! str_contains( $base_url, '127.0.0.1' ) && ! str_contains( $base_url, 'localhost' ) );

		$response = wp_remote_post(
			$endpoint,
			[
				'headers'   => [ 'Content-Type' => 'application/json' ],
				'body'      => wp_json_encode( $body ),
				'timeout'   => $timeout,
				'sslverify' => $ssl_verify,
			]
		);

		if ( is_wp_error( $response ) ) {
			$err = $response->get_error_message();
			AMA_Logger::error( AMA_Logger::CAT_AI, 'Ollama HTTP connection error: ' . $err, [ 'base_url' => $base_url ] );
			return [
				'success' => false,
				'error'   => 'Could not connect to Ollama endpoint: ' . $err,
			];
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$data     = json_decode( $raw_body, true );

		if ( 200 !== $code || empty( $data['message'] ) ) {
			$err_msg = $data['error'] ?? ( 'Ollama HTTP ' . $code . ': ' . $raw_body );
			AMA_Logger::error( AMA_Logger::CAT_AI, 'Ollama API error: ' . $err_msg );
			return [
				'success' => false,
				'error'   => $err_msg,
			];
		}

		$msg        = $data['message'];
		$content    = $msg['content'] ?? '';
		$tool_calls = $msg['tool_calls'] ?? [];

		// Normalize tool calls if Ollama returns them in slightly different shape
		$normalized_tools = [];
		if ( ! empty( $tool_calls ) && is_array( $tool_calls ) ) {
			foreach ( $tool_calls as $tc ) {
				if ( isset( $tc['function'] ) ) {
					$normalized_tools[] = [
						'id'       => $tc['id'] ?? ( 'call_' . wp_generate_password( 8, false ) ),
						'type'     => 'function',
						'function' => [
							'name'      => $tc['function']['name'] ?? '',
							'arguments' => is_string( $tc['function']['arguments'] ) ? $tc['function']['arguments'] : wp_json_encode( $tc['function']['arguments'] ?? [] ),
						],
					];
				}
			}
		}

		$usage = [
			'prompt_tokens'     => $data['prompt_eval_count'] ?? 0,
			'completion_tokens' => $data['eval_count'] ?? 0,
			'total_tokens'      => ( $data['prompt_eval_count'] ?? 0 ) + ( $data['eval_count'] ?? 0 ),
		];

		if ( class_exists( 'AMA_AI_Engine' ) ) {
			AMA_AI_Engine::record_token_usage( 'ollama', $model, $usage );
		}

		return [
			'success'    => true,
			'content'    => (string) $content,
			'tool_calls' => $normalized_tools,
			'usage'      => $usage,
			'provider'   => 'ollama',
			'model'      => $model,
		];
	}

	/**
	 * Test Ollama connectivity and verify model existence via /api/tags.
	 *
	 * @return array
	 */
	public function test_connection(): array {
		$base_url = rtrim( AMA_Settings::get( 'ollama_base_url', 'http://127.0.0.1:11434' ), '/' );
		$model    = AMA_Settings::get( 'ollama_model', 'llama3.2' );

		$endpoint = $base_url . '/api/tags';

		$ssl_verify = ( str_starts_with( strtolower( $base_url ), 'https://' ) && ! str_contains( $base_url, '127.0.0.1' ) && ! str_contains( $base_url, 'localhost' ) );

		$response = wp_remote_get(
			$endpoint,
			[
				'timeout'   => 10,
				'sslverify' => $ssl_verify,
			]
		);

		if ( is_wp_error( $response ) ) {
			return [
				'success' => false,
				/* translators: 1: Ollama server URL, 2: Error message. */
				'message' => sprintf( __( 'Could not connect to Ollama at %1$s: %2$s', 'ai-messenger-automation' ), esc_html( $base_url ), esc_html( $response->get_error_message() ) ),
			];
		}

		$code     = wp_remote_retrieve_response_code( $response );
		$raw_body = wp_remote_retrieve_body( $response );
		$data     = json_decode( $raw_body, true );

		if ( 200 !== $code || ! isset( $data['models'] ) ) {
			return [
				'success' => false,
				/* translators: 1: HTTP status code, 2: Response body excerpt. */
				'message' => sprintf( __( 'Ollama responded with HTTP %1$d: %2$s', 'ai-messenger-automation' ), $code, esc_html( substr( $raw_body, 0, 150 ) ) ),
			];
		}

		$installed_models = [];
		foreach ( $data['models'] as $m ) {
			$name = $m['name'] ?? '';
			$installed_models[] = $name;
			if ( str_starts_with( $name, $model ) || $name === $model || str_starts_with( $name, $model . ':' ) ) {
				return [
					'success' => true,
					/* translators: %s: Installed Ollama model name. */
					'message' => sprintf( __( 'Ollama reachable! Model "%s" is ready.', 'ai-messenger-automation' ), esc_html( $name ) ),
				];
			}
		}

		return [
			'success' => true,
			'message' => sprintf(
				/* translators: 1: Requested model name, 2: Comma-separated installed model names, 3: Model name for ollama pull command. */
				__( 'Ollama server reachable, but model "%1$s" was not found in installed models (%2$s). You may need to run `ollama pull %3$s`.', 'ai-messenger-automation' ),
				esc_html( $model ),
				esc_html( implode( ', ', array_slice( $installed_models, 0, 5 ) ) ),
				esc_html( $model )
			),
		];
	}

	/**
	 * Fetch installed models from Ollama /api/tags.
	 *
	 * @param string|null $override_url Optional base URL.
	 * @return array
	 */
	public function list_models( ?string $override_url = null ): array {
		$base_url   = rtrim( $override_url ?: AMA_Settings::get( 'ollama_base_url', 'http://127.0.0.1:11434' ), '/' );
		$ssl_verify = ( str_starts_with( strtolower( $base_url ), 'https://' ) && ! str_contains( $base_url, '127.0.0.1' ) && ! str_contains( $base_url, 'localhost' ) );
		$response   = wp_remote_get(
			$base_url . '/api/tags',
			[
				'timeout'   => 10,
				'sslverify' => $ssl_verify,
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

		if ( 200 !== $code || empty( $data['models'] ) || ! is_array( $data['models'] ) ) {
			return [
				'success' => false,
				'models'  => [],
				'error'   => 'Ollama HTTP ' . $code,
			];
		}

		$models = [];
		foreach ( $data['models'] as $m ) {
			$name = (string) ( $m['name'] ?? '' );
			if ( '' === $name ) {
				continue;
			}
			$models[] = [
				'id'           => $name,
				'display_name' => $name,
				'size_gb'      => ! empty( $m['size'] ) ? round( (float) $m['size'] / 1073741824, 1 ) : 0,
			];
		}

		return [
			'success' => true,
			'models'  => $models,
			'error'   => '',
		];
	}
}


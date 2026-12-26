<?php
/**
 * AI Provider Settings View.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

$settings = AMA_Settings::get_all();
$auto_reply_on = AMA_Settings::is_auto_reply_enabled();
ob_start();
AMA_Admin::render_auto_reply_toggle();
?>
<button type="button" class="ama-btn ama-btn-outline" id="btn-test-ai">
	<span class="dashicons dashicons-rest-api"></span> <?php esc_html_e( 'Test AI Connection', 'ai-messenger-automation' ); ?>
</button>
<?php
$topbar_actions = ob_get_clean();

AMA_Admin::render_shell_start(
	'ai-settings',
	__( 'AI Engine Settings', 'ai-messenger-automation' ),
	__( 'Configure Google Gemini, OpenAI, Ollama, and AI Bot Auto Reply behavior.', 'ai-messenger-automation' ),
	$topbar_actions
);
?>

	<div class="ama-test-result" id="ai-test-result" style="display: none; margin-bottom: 20px;"></div>

	<form id="ama-ai-settings-form" class="ama-form">
		<!-- AI Bot Auto Reply Master Card -->
		<div class="ama-card ama-auto-reply-card" style="margin-bottom: 24px; border-left: 4px solid <?php echo $auto_reply_on ? '#10b981' : '#ef4444'; ?>;">
			<div class="ama-card-body" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; padding: 18px 24px;">
				<div style="max-width: 700px;">
					<h3 style="margin: 0 0 6px 0; display: flex; align-items: center; gap: 10px;">
						<span class="dashicons dashicons-format-chat" style="color: var(--ama-primary); font-size: 22px; width: 22px; height: 22px;"></span>
						<span><?php esc_html_e( 'AI Bot Auto Reply', 'ai-messenger-automation' ); ?></span>
						<span class="ama-badge <?php echo $auto_reply_on ? 'badge-success' : 'badge-danger'; ?>" id="ama-auto-reply-status-badge">
							<?php echo $auto_reply_on ? esc_html__( 'Currently Active (ON)', 'ai-messenger-automation' ) : esc_html__( 'Currently Paused (OFF)', 'ai-messenger-automation' ); ?>
						</span>
					</h3>
					<p class="description" style="margin: 0; font-size: 13px; line-height: 1.5;">
						<?php esc_html_e( 'Toggle to immediately turn the AI bot auto-replies ON or OFF. When turned OFF, incoming customer messages will still be received and stored in WordPress conversations, but the AI bot will NOT send automatic replies. Live human agents can reply manually anytime from the Conversations tab.', 'ai-messenger-automation' ); ?>
					</p>
				</div>
				<div>
					<label class="ama-switch-label">
						<input type="checkbox" id="ama-settings-auto-reply-toggle" name="ai_auto_reply" value="1" <?php checked( $auto_reply_on, true ); ?>>
						<span class="ama-switch-slider"></span>
						<strong id="ama-settings-auto-reply-text" style="font-size: 14px; min-width: 110px;"><?php echo $auto_reply_on ? esc_html__( 'Auto-Reply ON', 'ai-messenger-automation' ) : esc_html__( 'Auto-Reply OFF', 'ai-messenger-automation' ); ?></strong>
					</label>
				</div>
			</div>
		</div>
		<div class="ama-card" style="margin-bottom: 20px;">
			<div class="ama-card-body" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; padding: 16px 24px;">
				<div style="max-width: 680px;">
					<label for="ai_reply_delay" style="margin: 0 0 4px 0;"><strong><?php esc_html_e( 'AI Reply Delay (Seconds)', 'ai-messenger-automation' ); ?></strong></label>
					<p class="description" style="margin: 0;">
						<?php esc_html_e( 'Control how many seconds the AI waits after receiving a message before replying (0 = Instant, 3–15s = Human-like delay & waits for multi-part messages).', 'ai-messenger-automation' ); ?>
					</p>
				</div>
				<div style="display: flex; align-items: center; gap: 8px;">
					<input type="number" id="ai_reply_delay" name="ai_reply_delay" min="0" max="60" value="<?php echo esc_attr( (int) ( $settings['ai_reply_delay'] ?? 0 ) ); ?>" style="width: 90px; text-align: center; font-weight: 700;">
					<span class="description"><?php esc_html_e( 'sec (0–60)', 'ai-messenger-automation' ); ?></span>
				</div>
			</div>
		</div>

		<!-- Live Notifications & Sound Switches -->
		<div class="ama-card" style="margin-bottom: 20px;">
			<div class="ama-card-header">
				<h2>
					<span class="dashicons dashicons-bell" style="color: var(--ama-primary);"></span>
					<?php esc_html_e( 'Live Message Notifications & Sound', 'ai-messenger-automation' ); ?>
				</h2>
				<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="btn-test-notif-sound">
					<span class="dashicons dashicons-controls-volumeon"></span> <?php esc_html_e( 'Test Sound', 'ai-messenger-automation' ); ?>
				</button>
			</div>
			<div class="ama-card-body" style="display: flex; flex-direction: column; gap: 14px;">
				<div>
					<input type="hidden" name="enable_notifications" value="0">
					<label class="ama-switch-label">
						<input type="checkbox" id="enable_notifications" name="enable_notifications" value="1" <?php checked( (int) ( $settings['enable_notifications'] ?? 1 ), 1 ); ?>>
						<span class="ama-switch-slider"></span>
						<strong><?php esc_html_e( 'Enable Live Bubble & Banner Notifications for New Messages', 'ai-messenger-automation' ); ?></strong>
					</label>
				</div>
				<div>
					<input type="hidden" name="enable_notification_sound" value="0">
					<label class="ama-switch-label">
						<input type="checkbox" id="enable_notification_sound" name="enable_notification_sound" value="1" <?php checked( (int) ( $settings['enable_notification_sound'] ?? 1 ), 1 ); ?>>
						<span class="ama-switch-slider"></span>
						<strong><?php esc_html_e( 'Enable Notification Sound Alert', 'ai-messenger-automation' ); ?></strong>
					</label>
				</div>
				<div>
					<input type="hidden" name="enable_website_suggestion" value="0">
					<label class="ama-switch-label">
						<input type="checkbox" id="enable_website_suggestion" name="enable_website_suggestion" value="1" <?php checked( (int) ( $settings['enable_website_suggestion'] ?? 1 ), 1 ); ?>>
						<span class="ama-switch-slider"></span>
						<strong><?php esc_html_e( 'Enable Website Link & Product Card Suggestion', 'ai-messenger-automation' ); ?></strong>
					</label>
					<p class="description" style="margin: 4px 0 0 54px;">
						<?php esc_html_e( 'When OFF, AI will NOT share website links or send website product cards in Messenger replies.', 'ai-messenger-automation' ); ?>
					</p>
				</div>
			</div>
		</div>

		<!-- Provider Selection Card -->
		<div class="ama-card">
			<div class="ama-card-header">
				<h2><?php esc_html_e( 'Active Provider', 'ai-messenger-automation' ); ?></h2>
			</div>
			<div class="ama-card-body">
				<div class="ama-radio-group">
					<label class="ama-radio-card <?php echo 'gemini' === $settings['ai_provider'] ? 'active' : ''; ?>">
						<input type="radio" name="ai_provider" value="gemini" <?php checked( $settings['ai_provider'], 'gemini' ); ?>>
						<div class="ama-radio-content">
							<strong><?php esc_html_e( 'Google Gemini', 'ai-messenger-automation' ); ?></strong>
							<p><?php esc_html_e( 'Gemini 1.5 Flash / 2.0 Flash. Ultra-fast, highly accurate in Bengali & English.', 'ai-messenger-automation' ); ?></p>
						</div>
					</label>

					<label class="ama-radio-card <?php echo 'openai' === $settings['ai_provider'] ? 'active' : ''; ?>">
						<input type="radio" name="ai_provider" value="openai" <?php checked( $settings['ai_provider'], 'openai' ); ?>>
						<div class="ama-radio-content">
							<strong><?php esc_html_e( 'OpenAI', 'ai-messenger-automation' ); ?></strong>
							<p><?php esc_html_e( 'Cloud-based models (GPT-4o mini, GPT-4o). Fast and capable.', 'ai-messenger-automation' ); ?></p>
						</div>
					</label>

					<label class="ama-radio-card <?php echo 'ollama' === $settings['ai_provider'] ? 'active' : ''; ?>">
						<input type="radio" name="ai_provider" value="ollama" <?php checked( $settings['ai_provider'], 'ollama' ); ?>>
						<div class="ama-radio-content">
							<strong><?php esc_html_e( 'Ollama (Self-Hosted)', 'ai-messenger-automation' ); ?></strong>
							<p><?php esc_html_e( 'Local or self-hosted LLMs (Llama 3.2, Mistral, Qwen 2.5). 100% private.', 'ai-messenger-automation' ); ?></p>
						</div>
					</label>

					<label class="ama-radio-card <?php echo 'fallback' === $settings['ai_provider'] ? 'active' : ''; ?>">
						<input type="radio" name="ai_provider" value="fallback" <?php checked( $settings['ai_provider'], 'fallback' ); ?>>
						<div class="ama-radio-content">
							<strong><?php esc_html_e( 'Automatic Fallback', 'ai-messenger-automation' ); ?></strong>
							<p><?php esc_html_e( 'Primary Gemini, auto-fails over to OpenAI then Ollama if an outage occurs.', 'ai-messenger-automation' ); ?></p>
						</div>
					</label>
				</div>
			</div>
		</div>

		<!-- Provider Configurations Grid -->
		<?php $active_provider = $settings['ai_provider'] ?: 'gemini'; ?>
		<div class="ama-grid-2col ama-provider-configs-grid <?php echo 'fallback' !== $active_provider ? 'is-single-provider' : ''; ?>" id="ama-provider-configs-grid" style="margin-bottom: 20px;">
			<!-- Google Gemini Settings -->
			<div class="ama-card ama-provider-config-card" data-provider="gemini" style="<?php echo in_array( $active_provider, [ 'gemini', 'fallback' ], true ) ? '' : 'display:none;'; ?>">
				<div class="ama-card-header">
					<h2><?php esc_html_e( 'Google Gemini Configuration', 'ai-messenger-automation' ); ?></h2>
				</div>
				<div class="ama-card-body">
					<div class="ama-form-group">
						<label for="gemini_api_key"><strong><?php esc_html_e( 'Google Gemini API Key', 'ai-messenger-automation' ); ?></strong></label>
						<div class="ama-password-wrapper">
							<input type="password" id="gemini_api_key" name="gemini_api_key" class="regular-text" value="<?php echo ! empty( $settings['gemini_api_key'] ) ? '********' : ''; ?>" placeholder="AIzaSy...">
							<button type="button" class="ama-toggle-pwd-btn" title="Show/Hide Key" aria-label="Toggle password visibility">
								<span class="dashicons dashicons-visibility"></span>
							</button>
						</div>
						<p class="description"><?php esc_html_e( 'Obtain free or pay-as-you-go key from Google AI Studio (aistudio.google.com).', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-form-group">
						<div class="ama-model-label-row">
							<label for="gemini_model" style="margin:0;"><strong><?php esc_html_e( 'Model', 'ai-messenger-automation' ); ?></strong></label>
							<button type="button" class="ama-btn ama-btn-outline ama-btn-sm ama-refresh-models-btn" data-provider="gemini">
								<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Refresh Live Models', 'ai-messenger-automation' ); ?>
							</button>
						</div>
						<?php
						$current_gemini_model = $settings['gemini_model'] ?: 'gemini-3.8-flash';
						$preset_models        = [ 'gemini-3.8-flash', 'gemini-1.5-flash', 'gemini-1.5-pro' ];
						$is_custom            = ! in_array( $current_gemini_model, $preset_models, true );
						$gemini_stats         = AMA_AI_Engine::get_token_stats( 'gemini' );
						?>
						<select id="gemini_model_select" class="regular-text" data-saved-model="<?php echo esc_attr( $current_gemini_model ); ?>" style="margin-bottom: 6px;">
							<option value="gemini-3.8-flash" <?php selected( $current_gemini_model, 'gemini-3.8-flash' ); ?>>gemini-3.8-flash (Recommended - Fast, Accurate, Bengali Support)</option>
							<option value="gemini-1.5-flash" <?php selected( $current_gemini_model, 'gemini-1.5-flash' ); ?>>gemini-1.5-flash</option>
							<option value="gemini-1.5-pro" <?php selected( $current_gemini_model, 'gemini-1.5-pro' ); ?>>gemini-1.5-pro (High Complexity Reasoning)</option>
							<?php if ( $is_custom ) : ?>
								<option value="<?php echo esc_attr( $current_gemini_model ); ?>" selected><?php echo esc_html( $current_gemini_model ); ?></option>
							<?php endif; ?>
							<option value="custom"><?php esc_html_e( 'Custom / Other Model...', 'ai-messenger-automation' ); ?></option>
						</select>
						<input type="text" id="gemini_model" name="gemini_model" class="regular-text" value="<?php echo esc_attr( $current_gemini_model ); ?>" style="display:none; margin-top:6px;" placeholder="e.g. gemini-2.5-flash">
						<div class="ama-model-quota-box" id="ama-gemini-token-info" data-today-tokens="<?php echo esc_attr( (int) ( $gemini_stats['today_tokens'] ?? 0 ) ); ?>" data-today-requests="<?php echo esc_attr( (int) ( $gemini_stats['today_requests'] ?? 0 ) ); ?>" data-total-tokens="<?php echo esc_attr( (int) ( $gemini_stats['total_tokens'] ?? 0 ) ); ?>">
							<div class="ama-quota-status" id="ama-gemini-models-status"><?php esc_html_e( 'Click "Refresh Live Models" or enter API key to load active models & limits.', 'ai-messenger-automation' ); ?></div>
							<div class="ama-quota-metrics">
								<span><strong><?php esc_html_e( 'Input Limit:', 'ai-messenger-automation' ); ?></strong> <em id="ama-gemini-input-limit">—</em></span>
								<span><strong><?php esc_html_e( 'Output Limit:', 'ai-messenger-automation' ); ?></strong> <em id="ama-gemini-output-limit">—</em></span>
								<span><strong><?php esc_html_e( 'Today Used:', 'ai-messenger-automation' ); ?></strong> <em id="ama-gemini-today-used"><?php echo esc_html( number_format( (int) ( $gemini_stats['today_tokens'] ?? 0 ) ) ); ?></em> tokens</span>
								<span><strong><?php esc_html_e( 'Total Used:', 'ai-messenger-automation' ); ?></strong> <em id="ama-gemini-total-used"><?php echo esc_html( number_format( (int) ( $gemini_stats['total_tokens'] ?? 0 ) ) ); ?></em></span>
							</div>
						</div>
					</div>

					<div class="ama-form-group">
						<label for="gemini_temperature"><strong><?php esc_html_e( 'Temperature (0.0 - 1.0)', 'ai-messenger-automation' ); ?></strong></label>
						<input type="number" step="0.1" min="0" max="1" id="gemini_temperature" name="gemini_temperature" class="small-text" value="<?php echo esc_attr( $settings['gemini_temperature'] ); ?>">
						<p class="description"><?php esc_html_e( 'Recommended 0.2 - 0.4 for consistent e-commerce order collection.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-form-group">
						<label for="gemini_max_tokens"><strong><?php esc_html_e( 'Max Output Tokens', 'ai-messenger-automation' ); ?></strong></label>
						<input type="number" min="100" max="65536" id="gemini_max_tokens" name="gemini_max_tokens" class="small-text" value="<?php echo esc_attr( $settings['gemini_max_tokens'] ); ?>">
					</div>
				</div>
			</div>

			<!-- OpenAI Settings -->
			<div class="ama-card ama-provider-config-card" data-provider="openai" style="<?php echo in_array( $active_provider, [ 'openai', 'fallback' ], true ) ? '' : 'display:none;'; ?>">
				<div class="ama-card-header">
					<h2><?php esc_html_e( 'OpenAI Configuration', 'ai-messenger-automation' ); ?></h2>
				</div>
				<div class="ama-card-body">
					<div class="ama-form-group">
						<label for="openai_api_key"><strong><?php esc_html_e( 'OpenAI API Key', 'ai-messenger-automation' ); ?></strong></label>
						<div class="ama-password-wrapper">
							<input type="password" id="openai_api_key" name="openai_api_key" class="regular-text" value="<?php echo ! empty( $settings['openai_api_key'] ) ? '********' : ''; ?>" placeholder="sk-proj-...">
							<button type="button" class="ama-toggle-pwd-btn" title="Show/Hide Key" aria-label="Toggle password visibility">
								<span class="dashicons dashicons-visibility"></span>
							</button>
						</div>
						<p class="description"><?php esc_html_e( 'Stored encrypted using WordPress salts.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-form-group">
						<div class="ama-model-label-row">
							<label for="openai_model" style="margin:0;"><strong><?php esc_html_e( 'Model', 'ai-messenger-automation' ); ?></strong></label>
							<button type="button" class="ama-btn ama-btn-outline ama-btn-sm ama-refresh-models-btn" data-provider="openai">
								<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Refresh Live Models', 'ai-messenger-automation' ); ?>
							</button>
						</div>
						<?php
						$openai_stats = AMA_AI_Engine::get_token_stats( 'openai' );
						$oa_limits    = $openai_stats['rate_limits'] ?? [];
						?>
						<select id="openai_model" name="openai_model" class="regular-text" data-saved-model="<?php echo esc_attr( $settings['openai_model'] ); ?>">
							<option value="gpt-4o-mini" <?php selected( $settings['openai_model'], 'gpt-4o-mini' ); ?>>gpt-4o-mini (Recommended - Fast & Cost Efficient)</option>
							<option value="gpt-4o" <?php selected( $settings['openai_model'], 'gpt-4o' ); ?>>gpt-4o (High capability)</option>
							<option value="gpt-3.5-turbo" <?php selected( $settings['openai_model'], 'gpt-3.5-turbo' ); ?>>gpt-3.5-turbo</option>
							<?php if ( ! in_array( $settings['openai_model'], [ 'gpt-4o-mini', 'gpt-4o', 'gpt-3.5-turbo' ], true ) && ! empty( $settings['openai_model'] ) ) : ?>
								<option value="<?php echo esc_attr( $settings['openai_model'] ); ?>" selected><?php echo esc_html( $settings['openai_model'] ); ?></option>
							<?php endif; ?>
						</select>
						<div class="ama-model-quota-box" id="ama-openai-token-info">
							<div class="ama-quota-status" id="ama-openai-models-status"><?php esc_html_e( 'Click "Refresh Live Models" or enter API key to load active models.', 'ai-messenger-automation' ); ?></div>
							<div class="ama-quota-metrics">
								<span><strong><?php esc_html_e( 'Remaining (TPM):', 'ai-messenger-automation' ); ?></strong> <em id="ama-openai-remaining"><?php echo ! empty( $oa_limits['remaining_tokens'] ) ? esc_html( number_format( (int) $oa_limits['remaining_tokens'] ) . ' / ' . number_format( (int) ( $oa_limits['limit_tokens'] ?? 0 ) ) ) : '—'; ?></em></span>
								<span><strong><?php esc_html_e( 'Req Remaining:', 'ai-messenger-automation' ); ?></strong> <em id="ama-openai-req-remaining"><?php echo ! empty( $oa_limits['remaining_requests'] ) ? esc_html( number_format( (int) $oa_limits['remaining_requests'] ) . ' / ' . number_format( (int) ( $oa_limits['limit_requests'] ?? 0 ) ) ) : '—'; ?></em></span>
								<span><strong><?php esc_html_e( 'Today Used:', 'ai-messenger-automation' ); ?></strong> <em id="ama-openai-today-used"><?php echo esc_html( number_format( (int) ( $openai_stats['today_tokens'] ?? 0 ) ) ); ?></em> tokens</span>
							</div>
						</div>
					</div>

					<div class="ama-form-group">
						<label for="openai_temperature"><strong><?php esc_html_e( 'Temperature (0.0 - 1.0)', 'ai-messenger-automation' ); ?></strong></label>
						<input type="number" step="0.1" min="0" max="1" id="openai_temperature" name="openai_temperature" class="small-text" value="<?php echo esc_attr( $settings['openai_temperature'] ); ?>">
						<p class="description"><?php esc_html_e( 'Lower values (0.2 - 0.4) are more deterministic for order taking.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-form-group">
						<label for="openai_max_tokens"><strong><?php esc_html_e( 'Max Output Tokens', 'ai-messenger-automation' ); ?></strong></label>
						<input type="number" min="100" max="16384" id="openai_max_tokens" name="openai_max_tokens" class="small-text" value="<?php echo esc_attr( $settings['openai_max_tokens'] ); ?>">
					</div>
				</div>
			</div>

			<!-- Ollama Settings -->
			<div class="ama-card ama-provider-config-card" data-provider="ollama" style="<?php echo in_array( $active_provider, [ 'ollama', 'fallback' ], true ) ? '' : 'display:none;'; ?>">
				<div class="ama-card-header">
					<h2><?php esc_html_e( 'Ollama Configuration', 'ai-messenger-automation' ); ?></h2>
				</div>
				<div class="ama-card-body">
					<div class="ama-form-group">
						<label for="ollama_base_url"><strong><?php esc_html_e( 'Ollama Base URL', 'ai-messenger-automation' ); ?></strong></label>
						<input type="url" id="ollama_base_url" name="ollama_base_url" class="regular-text" value="<?php echo esc_attr( $settings['ollama_base_url'] ); ?>" placeholder="http://127.0.0.1:11434">
						<p class="description"><?php esc_html_e( 'Local endpoint or network server running Ollama.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-form-group">
						<div class="ama-model-label-row">
							<label for="ollama_model" style="margin:0;"><strong><?php esc_html_e( 'Model Name', 'ai-messenger-automation' ); ?></strong></label>
							<button type="button" class="ama-btn ama-btn-outline ama-btn-sm ama-refresh-models-btn" data-provider="ollama">
								<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Refresh Local Models', 'ai-messenger-automation' ); ?>
							</button>
						</div>
						<select id="ollama_model_select" class="regular-text" data-saved-model="<?php echo esc_attr( $settings['ollama_model'] ); ?>" style="display:none; margin-bottom:6px;"></select>
						<input type="text" id="ollama_model" name="ollama_model" class="regular-text" value="<?php echo esc_attr( $settings['ollama_model'] ); ?>" placeholder="e.g. llama3.2, mistral, qwen2.5">
						<div class="ama-model-quota-box" id="ama-ollama-token-info">
							<div class="ama-quota-status" id="ama-ollama-models-status"><?php esc_html_e( 'Must be pulled and available in Ollama.', 'ai-messenger-automation' ); ?></div>
						</div>
					</div>

					<div class="ama-form-group">
						<label for="ollama_timeout"><strong><?php esc_html_e( 'Request Timeout (seconds)', 'ai-messenger-automation' ); ?></strong></label>
						<input type="number" min="5" max="120" id="ollama_timeout" name="ollama_timeout" class="small-text" value="<?php echo esc_attr( $settings['ollama_timeout'] ); ?>">
					</div>
				</div>
			</div>
		</div>

		<!-- Chat History Auto-Learning & System Prompt Card -->
		<?php
		$brain_meta    = get_option( 'ama_ai_brain_meta', [] );
		$auto_learn_on = (int) ( $settings['auto_learn_chat_history'] ?? 1 );
		?>
		<div class="ama-card" style="margin-bottom: 20px;">
			<div class="ama-card-body" style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; padding: 16px 24px;">
				<div style="max-width: 620px;">
					<h3 style="margin: 0 0 4px 0; display: flex; align-items: center; gap: 8px; font-size: 15px;">
						<span class="dashicons dashicons-welcome-learn-more" style="color: var(--ama-primary);"></span>
						<span><?php esc_html_e( 'Learn from Previous Chat History', 'ai-messenger-automation' ); ?></span>
						<?php if ( ! empty( $brain_meta['trained_at'] ) ) : ?>
							<span class="ama-badge badge-success" id="ama-aisettings-brain-badge">
								<?php
								/* translators: %d: Number of learned messages. */
								printf( esc_html__( '%d msgs learned', 'ai-messenger-automation' ), (int) ( $brain_meta['count'] ?? 0 ) );
								?>
							</span>
						<?php else : ?>
							<span class="ama-badge badge-neutral" id="ama-aisettings-brain-badge"><?php esc_html_e( 'Not learned yet', 'ai-messenger-automation' ); ?></span>
						<?php endif; ?>
					</h3>
					<p class="description" style="margin: 0;">
						<?php esc_html_e( 'AI analyzes past customer & human-agent conversations (grouped by chat) to learn store tone, FAQs, and negotiation style — without memorizing old prices.', 'ai-messenger-automation' ); ?>
					</p>
				</div>
				<div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
					<input type="hidden" name="auto_learn_chat_history" value="0">
					<label class="ama-switch-label">
						<input type="checkbox" id="auto_learn_chat_history" name="auto_learn_chat_history" value="1" <?php checked( $auto_learn_on, 1 ); ?>>
						<span class="ama-switch-slider"></span>
						<strong><?php esc_html_e( 'Auto-Learn Daily', 'ai-messenger-automation' ); ?></strong>
					</label>
					<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="btn-quick-learn-ai">
						<span class="dashicons dashicons-update"></span> <?php esc_html_e( 'Learn Now', 'ai-messenger-automation' ); ?>
					</button>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-dress-catalog' ) ); ?>" class="ama-btn ama-btn-outline ama-btn-sm">
						<?php esc_html_e( 'View Learned Knowledge', 'ai-messenger-automation' ); ?> &rarr;
					</a>
				</div>
			</div>
		</div>

		<div class="ama-form-actions">
			<button type="submit" class="button button-primary button-large ama-save-btn">
				<?php esc_html_e( 'Save AI Settings', 'ai-messenger-automation' ); ?>
			</button>
			<span class="spinner"></span>
		</div>
	</form>
<?php AMA_Admin::render_shell_end(); ?>


<?php
/**
 * Facebook Connection Settings View.
 *
 * @package AIMessengerAutomation
 */

defined('ABSPATH') || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.Security.NonceVerification.Recommended -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


$settings = AMA_Settings::get_all();
$webhook_url = get_rest_url(null, 'ai-messenger-automation/v1/webhook');
ob_start();
AMA_Admin::render_auto_reply_toggle();
?>
<button type="button" class="ama-btn ama-btn-outline" id="btn-test-facebook">
	<span class="dashicons dashicons-update"></span>
	<?php esc_html_e('Test Facebook Connection', 'ai-messenger-automation'); ?>
</button>
<?php
$topbar_actions = ob_get_clean();

AMA_Admin::render_shell_start(
	'facebook-settings',
	__('Facebook Connection', 'ai-messenger-automation'),
	__('Connect your Facebook Page to WordPress via Meta Messenger Platform.', 'ai-messenger-automation'),
	$topbar_actions
);
?>

<div class="ama-grid-2col">
	<!-- Left: Connection Form -->
	<div class="ama-card">
		<div class="ama-card-header">
			<h2><?php esc_html_e('Credentials & API Configuration', 'ai-messenger-automation'); ?></h2>
		</div>
		<div class="ama-card-body">
			<form id="ama-facebook-settings-form" class="ama-form">
				<div class="ama-form-group">
					<label class="ama-switch-label">
						<input type="checkbox" id="fb_enable" name="fb_enable" value="1" <?php checked($settings['fb_enable'], 1); ?>>
						<span class="ama-switch-slider"></span>
						<strong><?php esc_html_e('Enable Facebook Messenger Automation & AI Auto-Reply', 'ai-messenger-automation'); ?></strong>
					</label>
					<p class="description">
						<?php esc_html_e('Toggle to activate or pause the automated responses on Facebook Messenger.', 'ai-messenger-automation'); ?>
					</p>
				</div>

				<hr class="ama-divider">

				<div class="ama-form-group">
					<label
						for="fb_page_id"><strong><?php esc_html_e('Facebook Page ID', 'ai-messenger-automation'); ?></strong></label>
					<input type="text" id="fb_page_id" name="fb_page_id" class="regular-text"
						value="<?php echo esc_attr($settings['fb_page_id']); ?>" placeholder="e.g. 109283746592837">
					<p class="description">
						<?php esc_html_e('Found in your Facebook Page About tab or Meta Business Suite.', 'ai-messenger-automation'); ?>
					</p>
				</div>

				<div class="ama-form-group">
					<label
						for="fb_app_id"><strong><?php esc_html_e('Facebook App ID', 'ai-messenger-automation'); ?></strong></label>
					<input type="text" id="fb_app_id" name="fb_app_id" class="regular-text"
						value="<?php echo esc_attr($settings['fb_app_id']); ?>" placeholder="e.g. 987654321098765">
				</div>

				<div class="ama-form-group">
					<label
						for="fb_app_secret"><strong><?php esc_html_e('Facebook App Secret', 'ai-messenger-automation'); ?></strong></label>
					<div class="ama-password-wrapper">
						<input type="password" id="fb_app_secret" name="fb_app_secret" class="regular-text"
							value="<?php echo !empty($settings['fb_app_secret']) ? '********' : ''; ?>"
							placeholder="Enter 32-character App Secret">
						<button type="button" class="ama-toggle-pwd-btn" title="Show/Hide Secret"
							aria-label="Toggle password visibility">
							<span class="dashicons dashicons-visibility"></span>
						</button>
					</div>
					<p class="description">
						<?php esc_html_e('Found in Meta Developers → App Settings → Basic → App Secret (click "Show"). Must be the 32-character hexadecimal key.', 'ai-messenger-automation'); ?><br>
						<span
							style="color: var(--ama-text-muted); font-size: 11px;"><?php esc_html_e('💡 Note: If you leave this field empty, signature verification is bypassed for testing while still verifying tokens.', 'ai-messenger-automation'); ?></span>
					</p>
				</div>

				<div class="ama-form-group">
					<label
						for="fb_page_access_token"><strong><?php esc_html_e('Page Access Token (Permanent / Long-Lived)', 'ai-messenger-automation'); ?></strong></label>
					<textarea id="fb_page_access_token" name="fb_page_access_token" class="large-text code" rows="3"
						placeholder="EAAB..."><?php echo !empty($settings['fb_page_access_token']) ? '********' : ''; ?></textarea>
					<p class="description">
						<?php esc_html_e('Must be generated with `pages_messaging` and `pages_read_engagement` (or `pages_show_list`) permissions. Stored encrypted.', 'ai-messenger-automation'); ?>
					</p>
				</div>

				<div class="ama-form-group">
					<label
						for="fb_api_version"><strong><?php esc_html_e('Graph API Version', 'ai-messenger-automation'); ?></strong></label>
					<input type="text" id="fb_api_version" name="fb_api_version" class="small-text"
						value="<?php echo esc_attr($settings['fb_api_version'] ?: 'v21.0'); ?>">
					<p class="description"><?php esc_html_e('Default is v21.0.', 'ai-messenger-automation'); ?></p>
				</div>

				<div class="ama-form-group ama-buttons-row"
					style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
					<button type="submit" class="button button-primary button-large ama-save-btn">
						<?php esc_html_e('Save Facebook Settings', 'ai-messenger-automation'); ?>
					</button>
					<button type="button" class="button button-secondary button-large btn-run-fb-test">
						<span class="dashicons dashicons-update"></span>
						<?php esc_html_e('Test Connection', 'ai-messenger-automation'); ?>
					</button>
					<span class="spinner"></span>
				</div>
			</form>

			<div class="ama-test-result fb-test-result-box" style="display: none; margin-top: 15px;"></div>

			<!-- Live Message Simulation & Verification -->
			<div class="ama-simulator-box"
				style="margin-top: 25px; padding-top: 18px; border-top: 1px solid var(--ama-border);">
				<h3><span class="dashicons dashicons-testimonial"></span>
					<?php esc_html_e('Live Message Simulation & Verification', 'ai-messenger-automation'); ?></h3>
				<p class="description">
					<?php esc_html_e('Send a simulated customer inquiry to test your AI conversation pipeline immediately and see it in the Conversations tab.', 'ai-messenger-automation'); ?>
				</p>

				<div class="ama-form-group" style="margin-top: 12px;">
					<input type="text" id="sim-message-input" class="large-text ama-sim-full-input"
						value="হ্যালো, আপনাদের কি কোনো ড্রেস বা বাচ্চাদের কালেকশন আছে?"
						placeholder="Type message to simulate...">
				</div>

				<div class="ama-sim-btn-row">
					<button type="button" class="button button-secondary ama-sim-run-btn" id="btn-simulate-message">
						<span class="dashicons dashicons-controls-play" aria-hidden="true"></span>
						<span><?php esc_html_e('Simulate Incoming Message & Generate AI Reply', 'ai-messenger-automation'); ?></span>
					</button>
					<span class="spinner" id="sim-spinner"></span>
				</div>

				<div id="sim-result-box" style="display: none; margin-top: 14px;"></div>
			</div>
		</div>
	</div>

	<!-- Right: Webhook Setup & Documentation Card -->
	<div class="ama-card">
		<div class="ama-card-header">
			<h2><?php esc_html_e('Meta Webhook Configuration', 'ai-messenger-automation'); ?></h2>
		</div>
		<div class="ama-card-body">
			<?php
			global $wpdb;
			$events_table = $wpdb->prefix . 'ama_webhook_events';
			$conv_table = $wpdb->prefix . 'ama_conversations';
			$events_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$events_table}");
			$processed_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$events_table} WHERE status = 'processed'");
			$failed_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$events_table} WHERE status = 'failed' OR status = 'rejected'");
			$conv_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$conv_table}");
			$last_event = $wpdb->get_var("SELECT created_at FROM {$events_table} ORDER BY id DESC LIMIT 1");
			?>

			<!-- Diagnostics Strip -->
			<div class="ama-diagnostics-box"
				style="background: var(--ama-bg-elevated, #0a1330); border: 1px solid var(--ama-border); border-radius: 8px; padding: 12px 14px; margin-bottom: 16px;">
				<div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px;">
					<strong><?php esc_html_e('Live Webhook Status:', 'ai-messenger-automation'); ?></strong>
					<span class="ama-badge <?php echo $events_count > 0 ? 'badge-success' : 'badge-warning'; ?>">
						<?php
						if ( $events_count > 0 ) {
							/* translators: %d: Number of webhook events received. */
							printf( esc_html__( '%d Events Received', 'ai-messenger-automation' ), absint( $events_count ) );
						} else {
							esc_html_e( '0 Events Received', 'ai-messenger-automation' );
						}
						?>
					</span>
				</div>
				<?php if ($events_count === 0): ?>
					<p class="description text-danger" style="margin: 0; font-size: 12px;">
						⚠️
						<?php esc_html_e('No webhook messages received from Facebook yet. In Meta Developers, make sure you clicked "Subscribe" next to your Page!', 'ai-messenger-automation'); ?>
					</p>
				<?php else: ?>
					<p class="description text-muted" style="margin: 0; font-size: 11px;">
						<?php
						/* translators: 1: Timestamp of last webhook event, 2: Total conversation count. */
						printf( esc_html__( 'Last event received: %1$s | Total conversations: %2$d', 'ai-messenger-automation' ), esc_html( $last_event ), absint( $conv_count ) );
						?>
					</p>
				<?php endif; ?>
			</div>
			<p><?php esc_html_e('Copy these values into your Meta Developer App → Messenger → Webhooks configuration:', 'ai-messenger-automation'); ?>
			</p>

			<div class="ama-code-box">
				<label><strong><?php esc_html_e('Callback URL', 'ai-messenger-automation'); ?></strong></label>
				<div class="ama-copy-input">
					<input type="text" readonly value="<?php echo esc_url($webhook_url); ?>" class="code"
						id="ama-webhook-url">
					<button type="button" class="button button-secondary copy-btn"
						data-target="ama-webhook-url"><?php esc_html_e('Copy', 'ai-messenger-automation'); ?></button>
				</div>
			</div>

			<div class="ama-code-box">
				<label><strong><?php esc_html_e('Verify Token', 'ai-messenger-automation'); ?></strong></label>
				<div class="ama-copy-input">
					<input type="text" readonly value="<?php echo esc_attr($settings['fb_verify_token']); ?>"
						class="code" id="ama-verify-token">
					<button type="button" class="button button-secondary copy-btn"
						data-target="ama-verify-token"><?php esc_html_e('Copy', 'ai-messenger-automation'); ?></button>
				</div>
			</div>

			<div class="ama-notice-box">
				<h4><?php esc_html_e('Required Webhook Subscription Fields:', 'ai-messenger-automation'); ?></h4>
				<ul class="ama-check-list">
					<li><code>messages</code> —
						<?php esc_html_e('Receives customer messages and replies.', 'ai-messenger-automation'); ?>
					</li>
					<li><code>messaging_postbacks</code> —
						<?php esc_html_e('Receives button and quick reply clicks.', 'ai-messenger-automation'); ?>
					</li>
				</ul>
			</div>

			<div class="ama-test-result" id="fb-test-result" style="display: none;"></div>
		</div>
	</div>
</div>

<!-- Webhook Live Diagnostics & Audit Log Card -->
<div class="ama-card" style="margin-top: 24px;">
	<div class="ama-card-header"
		style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
		<div>
			<h2 style="margin: 0;"><span class="dashicons dashicons-rest-api"></span>
				<?php esc_html_e('Incoming Webhook Diagnostics & Audit Log', 'ai-messenger-automation'); ?></h2>
			<p class="description" style="margin: 4px 0 0;">
				<?php esc_html_e('Real-time inspection of incoming Meta Webhook events, signatures, HTTP statuses, and processing results.', 'ai-messenger-automation'); ?>
			</p>
		</div>
		<div>
			<button type="button" class="button button-secondary" id="btn-refresh-diagnostics">
				<span class="dashicons dashicons-update"></span>
				<?php esc_html_e('Refresh Diagnostics', 'ai-messenger-automation'); ?>
			</button>
		</div>
	</div>
	<div class="ama-card-body">
		<!-- Diagnostics Summary Bar -->
		<div class="ama-stats-grid"
			style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 15px; margin-bottom: 20px;">
			<div class="ama-stat-card"
				style="background: var(--ama-bg-elevated, #0a1330); border: 1px solid var(--ama-border); border-radius: 8px; padding: 12px 16px;">
				<span class="text-muted"
					style="font-size: 12px; display: block;"><?php esc_html_e('Total Webhook Events', 'ai-messenger-automation'); ?></span>
				<strong class="ama-stat-number" id="diag-events-count"
					style="font-size: 22px; color: var(--ama-primary);"><?php echo esc_html($events_count); ?></strong>
			</div>
			<div class="ama-stat-card"
				style="background: var(--ama-bg-elevated, #0a1330); border: 1px solid var(--ama-border); border-radius: 8px; padding: 12px 16px;">
				<span class="text-muted"
					style="font-size: 12px; display: block;"><?php esc_html_e('Processed Successfully', 'ai-messenger-automation'); ?></span>
				<strong class="ama-stat-number" id="diag-processed-count"
					style="font-size: 22px; color: var(--ama-success);"><?php echo esc_html($processed_count); ?></strong>
			</div>
			<div class="ama-stat-card"
				style="background: var(--ama-bg-elevated, #0a1330); border: 1px solid var(--ama-border); border-radius: 8px; padding: 12px 16px;">
				<span class="text-muted"
					style="font-size: 12px; display: block;"><?php esc_html_e('Failed / Rejected', 'ai-messenger-automation'); ?></span>
				<strong class="ama-stat-number" id="diag-failed-count"
					style="font-size: 22px; color: var(--ama-danger);"><?php echo esc_html($failed_count); ?></strong>
			</div>
			<div class="ama-stat-card"
				style="background: var(--ama-bg-elevated, #0a1330); border: 1px solid var(--ama-border); border-radius: 8px; padding: 12px 16px;">
				<span class="text-muted"
					style="font-size: 12px; display: block;"><?php esc_html_e('Last Event Received', 'ai-messenger-automation'); ?></span>
				<strong id="diag-last-event"
					style="font-size: 14px; font-weight: 600; display: block; margin-top: 4px;"><?php echo $last_event ? esc_html(human_time_diff(strtotime($last_event), current_time('timestamp')) . ' ago') : esc_html__('Never', 'ai-messenger-automation'); ?></strong>
			</div>
		</div>

		<!-- Diagnostics Events Table Container (10 per page) -->
		<div id="diagnostics-table-container">
			<?php
			$diag_per_page = 10;
			$diag_total_pg = max( 1, (int) ceil( $events_count / $diag_per_page ) );
			$diag_page     = max( 1, min( $diag_total_pg, absint( $_GET['diag_page'] ?? 1 ) ) );
			$diag_offset   = ( $diag_page - 1 ) * $diag_per_page;
			$recent_events = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT id, event_id, psid, page_id, event_type, http_status, status, attempts, processed_at, error_message, created_at
					 FROM {$events_table}
					 ORDER BY id DESC
					 LIMIT %d OFFSET %d",
					$diag_per_page,
					$diag_offset
				),
				ARRAY_A
			) ?: [];
			require plugin_dir_path(__FILE__) . 'partials/webhook-diagnostics-table.php';
			?>
			<?php if ( $diag_total_pg > 1 ) :
				$fb_base_url = admin_url( 'admin.php?page=ama-facebook-settings' );
				?>
				<div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding-top: 14px; border-top: 1px solid var(--dd-border-soft); margin-top: 12px;">
					<span class="ama-cell-muted">
						<?php
						/* translators: 1: Start item index, 2: End item index, 3: Total events count. */
						printf( esc_html__( 'Showing %1$d–%2$d of %3$d event(s) (10 per page)', 'ai-messenger-automation' ), absint( $diag_offset + 1 ), absint( min( $diag_offset + $diag_per_page, $events_count ) ), absint( $events_count ) );
						?>
					</span>
					<div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
						<?php if ( $diag_page > 1 ) : ?>
							<a class="ama-btn ama-btn-outline ama-btn-xs" href="<?php echo esc_url( add_query_arg( 'diag_page', $diag_page - 1, $fb_base_url ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'ai-messenger-automation' ); ?></a>
						<?php endif; ?>
						<?php
						$ds = max( 1, $diag_page - 2 );
						$de = min( $diag_total_pg, $diag_page + 2 );
						for ( $p = $ds; $p <= $de; $p++ ) :
							?>
							<a class="ama-btn ama-btn-xs <?php echo ( $p === $diag_page ) ? 'ama-btn-coral' : 'ama-btn-outline'; ?>" href="<?php echo esc_url( add_query_arg( 'diag_page', $p, $fb_base_url ) ); ?>"><?php echo esc_html( $p ); ?></a>
						<?php endfor; ?>
						<?php if ( $diag_page < $diag_total_pg ) : ?>
							<a class="ama-btn ama-btn-outline ama-btn-xs" href="<?php echo esc_url( add_query_arg( 'diag_page', $diag_page + 1, $fb_base_url ) ); ?>"><?php esc_html_e( 'Next', 'ai-messenger-automation' ); ?> &rarr;</a>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>
<?php AMA_Admin::render_shell_end(); ?>
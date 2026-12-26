<?php
/**
 * Webhook Diagnostics Table Partial.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

$configured_page_id = trim( (string) AMA_Settings::get( 'fb_page_id' ) );
?>

<?php if ( empty( $recent_events ) ) : ?>
	<div style="text-align: center; padding: 30px; color: #64748b;">
		<span class="dashicons dashicons-rest-api" style="font-size: 36px; width: 36px; height: 36px; margin-bottom: 8px;"></span>
		<p style="margin: 0; font-size: 13px;">
			<?php esc_html_e( 'No webhook events recorded yet.', 'ai-messenger-automation' ); ?>
		</p>
		<p style="margin: 4px 0 0; font-size: 12px; color: #94a3b8;">
			<?php esc_html_e( 'Send a message to your Facebook Page in Messenger or use "Simulate Incoming Message" above to test the pipeline.', 'ai-messenger-automation' ); ?>
		</p>
	</div>
<?php else : ?>
	<table class="wp-list-table widefat fixed striped" style="margin-top: 10px; border: 1px solid var(--ama-border);">
		<thead>
			<tr>
				<th style="width: 17%;"><?php esc_html_e( 'Received Time', 'ai-messenger-automation' ); ?></th>
				<th style="width: 13%;"><?php esc_html_e( 'Event Type', 'ai-messenger-automation' ); ?></th>
				<th style="width: 15%;"><?php esc_html_e( 'Sender (PSID)', 'ai-messenger-automation' ); ?></th>
				<th style="width: 16%;"><?php esc_html_e( 'Target Page ID', 'ai-messenger-automation' ); ?></th>
				<th style="width: 12%;"><?php esc_html_e( 'HTTP Status', 'ai-messenger-automation' ); ?></th>
				<th style="width: 12%;"><?php esc_html_e( 'Status', 'ai-messenger-automation' ); ?></th>
				<th style="width: 15%;"><?php esc_html_e( 'Diagnostics Note', 'ai-messenger-automation' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $recent_events as $ev ) :
				$raw_psid = $ev['psid'] ?? '';
				if ( strlen( $raw_psid ) > 8 ) {
					$masked_psid = substr( $raw_psid, 0, 3 ) . '***' . substr( $raw_psid, -4 );
				} else {
					$masked_psid = $raw_psid ?: 'unknown';
				}

				$page_match = true;
				if ( ! empty( $configured_page_id ) && ! empty( $ev['page_id'] ) ) {
					$page_match = ( $configured_page_id === (string) $ev['page_id'] );
				}

				$http_status = (int) ( $ev['http_status'] ?? 200 );
				$status_class = 'badge-secondary';
				if ( 'processed' === $ev['status'] ) {
					$status_class = 'badge-success';
				} elseif ( 'pending' === $ev['status'] || 'processing' === $ev['status'] ) {
					$status_class = 'badge-warning';
				} elseif ( 'failed' === $ev['status'] || 'rejected' === $ev['status'] ) {
					$status_class = 'badge-danger';
				}
				?>
				<tr>
					<td>
						<strong><?php echo esc_html( human_time_diff( strtotime( $ev['created_at'] ), current_time( 'timestamp' ) ) . ' ago' ); ?></strong><br>
						<span style="font-size: 11px; color: #64748b;"><?php echo esc_html( $ev['created_at'] ); ?></span>
					</td>
					<td>
						<span class="ama-badge badge-secondary"><?php echo esc_html( strtoupper( $ev['event_type'] ?? 'MESSAGE' ) ); ?></span>
					</td>
					<td>
						<code><?php echo esc_html( $masked_psid ); ?></code>
					</td>
					<td>
						<?php if ( ! empty( $ev['page_id'] ) ) : ?>
							<code><?php echo esc_html( $ev['page_id'] ); ?></code>
							<?php if ( $page_match ) : ?>
								<span class="dashicons dashicons-yes-alt" style="color: var(--ama-success); font-size: 16px;" title="<?php esc_attr_e( 'Matches configured Page ID', 'ai-messenger-automation' ); ?>"></span>
							<?php else : ?>
								<span class="dashicons dashicons-warning" style="color: var(--ama-danger); font-size: 16px;" title="<?php esc_attr_e( 'Mismatch with configured Page ID', 'ai-messenger-automation' ); ?>"></span>
							<?php endif; ?>
						<?php else : ?>
							<span style="color: #94a3b8;">—</span>
						<?php endif; ?>
					</td>
					<td>
						<span class="ama-badge <?php echo 200 === $http_status ? 'badge-success' : 'badge-danger'; ?>">
							<?php echo 200 === $http_status ? '200 OK' : esc_html( $http_status ); ?>
						</span>
					</td>
					<td>
						<span class="ama-badge <?php echo esc_attr( $status_class ); ?>">
							<?php echo esc_html( ucfirst( $ev['status'] ) ); ?>
						</span>
					</td>
					<td>
						<?php if ( ! empty( $ev['error_message'] ) ) : ?>
							<span style="color: var(--ama-danger); font-size: 11px;"><?php echo esc_html( $ev['error_message'] ); ?></span>
						<?php elseif ( 'processed' === $ev['status'] ) : ?>
							<span style="color: var(--ama-success); font-size: 11px;"><?php esc_html_e( 'Processed by AI Engine', 'ai-messenger-automation' ); ?></span>
						<?php else : ?>
							<span style="color: #64748b; font-size: 11px;">—</span>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
<?php endif; ?>


<?php
/**
 * Order & Automation Settings View.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

$settings = AMA_Settings::get_all();

// Fetch WooCommerce order statuses
$statuses = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : [
	'wc-on-hold'    => 'On-hold',
	'wc-processing' => 'Processing',
	'wc-pending'    => 'Pending payment',
];
ob_start();
AMA_Admin::render_auto_reply_toggle();
$topbar_actions = ob_get_clean();

AMA_Admin::render_shell_start(
	'order-settings',
	__( 'Order & Handover Settings', 'ai-messenger-automation' ),
	__( 'Configure order defaults, shipping rules, confirmation prompts, and human handover keywords.', 'ai-messenger-automation' ),
	$topbar_actions
);
?>

	<form id="ama-order-settings-form" class="ama-form">
		<div class="ama-grid-2col">
			<!-- Order Settings Card -->
			<div class="ama-card">
				<div class="ama-card-header">
					<h2><?php esc_html_e( 'WooCommerce Order Settings', 'ai-messenger-automation' ); ?></h2>
				</div>
				<div class="ama-card-body">
					<div class="ama-form-group">
						<label for="default_order_status"><strong><?php esc_html_e( 'Default Order Status', 'ai-messenger-automation' ); ?></strong></label>
						<select id="default_order_status" name="default_order_status" class="regular-text">
							<?php foreach ( $statuses as $slug => $label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $settings['default_order_status'], $slug ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Status assigned to orders created via Messenger (Recommended: On-hold).', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-form-group">
						<input type="hidden" name="enable_cod" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_cod" value="1" <?php checked( $settings['enable_cod'], 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Enable Cash on Delivery (COD)', 'ai-messenger-automation' ); ?></strong>
						</label>
					</div>

					<div class="ama-form-group">
						<input type="hidden" name="enable_auto_order_creation" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_auto_order_creation" value="1" <?php checked( (int) ( $settings['enable_auto_order_creation'] ?? 1 ), 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Enable Auto Order Creation in Messenger', 'ai-messenger-automation' ); ?></strong>
						</label>
						<p class="description"><?php esc_html_e( 'When disabled, AI answers queries without automatically creating WooCommerce orders.', 'ai-messenger-automation' ); ?></p>
					</div>

					<hr class="ama-divider">

					<div class="ama-form-group">
						<label for="inside_dhaka_shipping_cost"><strong><?php esc_html_e( 'Inside Dhaka Delivery Charge (৳)', 'ai-messenger-automation' ); ?></strong></label>
						<input type="number" step="1" id="inside_dhaka_shipping_cost" name="inside_dhaka_shipping_cost" class="small-text" value="<?php echo esc_attr( $settings['inside_dhaka_shipping_cost'] ); ?>">
					</div>

					<div class="ama-form-group">
						<label for="outside_dhaka_shipping_cost"><strong><?php esc_html_e( 'Outside Dhaka Delivery Charge (৳)', 'ai-messenger-automation' ); ?></strong></label>
						<input type="number" step="1" id="outside_dhaka_shipping_cost" name="outside_dhaka_shipping_cost" class="small-text" value="<?php echo esc_attr( $settings['outside_dhaka_shipping_cost'] ); ?>">
					</div>

					<hr class="ama-divider">

					<?php $disc_enabled = ! empty( $settings['enable_website_discount'] ); ?>
					<div class="ama-form-group">
						<input type="hidden" name="enable_website_discount" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" id="enable_website_discount" name="enable_website_discount" value="1" <?php checked( $disc_enabled, true ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Offer Discount on Website Prices', 'ai-messenger-automation' ); ?></strong>
							<span class="ama-badge <?php echo $disc_enabled ? 'badge-success' : 'badge-neutral'; ?>" id="ama-discount-status-badge" style="margin-left: 6px;">
								<?php echo $disc_enabled ? esc_html__( 'Enabled', 'ai-messenger-automation' ) : esc_html__( 'Disabled', 'ai-messenger-automation' ); ?>
							</span>
						</label>
						<p class="description"><?php esc_html_e( 'When enabled, AI will offer and apply this discount on top of website prices.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-form-group" id="ama-discount-fields-wrap" style="<?php echo $disc_enabled ? 'display: flex;' : 'display: none;'; ?> gap: 12px; flex-wrap: wrap; align-items: flex-end;">
						<div>
							<label for="website_discount_type"><strong><?php esc_html_e( 'Discount Type', 'ai-messenger-automation' ); ?></strong></label>
							<select id="website_discount_type" name="website_discount_type" style="min-width: 140px;">
								<option value="percent" <?php selected( $settings['website_discount_type'] ?? 'percent', 'percent' ); ?>><?php esc_html_e( 'Percentage (%)', 'ai-messenger-automation' ); ?></option>
								<option value="fixed" <?php selected( $settings['website_discount_type'] ?? 'percent', 'fixed' ); ?>><?php esc_html_e( 'Flat Amount (৳)', 'ai-messenger-automation' ); ?></option>
							</select>
						</div>
						<div>
							<label for="website_discount_value"><strong><?php esc_html_e( 'Discount Value', 'ai-messenger-automation' ); ?></strong></label>
							<input type="number" step="1" min="0" id="website_discount_value" name="website_discount_value" class="small-text" value="<?php echo esc_attr( (float) ( $settings['website_discount_value'] ?? 0 ) ); ?>">
						</div>
						<div style="flex: 1; min-width: 160px;">
							<label for="website_discount_label"><strong><?php esc_html_e( 'Offer Label', 'ai-messenger-automation' ); ?></strong></label>
							<input type="text" id="website_discount_label" name="website_discount_label" class="regular-text" value="<?php echo esc_attr( $settings['website_discount_label'] ?? 'Special Offer' ); ?>" placeholder="e.g. Special Offer / Eid Offer">
						</div>
					</div>
				</div>
			</div>

			<!-- Handover & Confirmation Prompts Card -->
			<div class="ama-card">
				<div class="ama-card-header">
					<h2><?php esc_html_e( 'Confirmation & Human Handover', 'ai-messenger-automation' ); ?></h2>
				</div>
				<div class="ama-card-body">
					<div class="ama-form-group">
						<label for="confirmation_prompt_bn"><strong><?php esc_html_e( 'Confirmation Prompt (Bangla)', 'ai-messenger-automation' ); ?></strong></label>
						<input type="text" id="confirmation_prompt_bn" name="confirmation_prompt_bn" class="large-text" value="<?php echo esc_attr( $settings['confirmation_prompt_bn'] ); ?>">
					</div>

					<div class="ama-form-group">
						<label for="confirmation_prompt_en"><strong><?php esc_html_e( 'Confirmation Prompt (English)', 'ai-messenger-automation' ); ?></strong></label>
						<input type="text" id="confirmation_prompt_en" name="confirmation_prompt_en" class="large-text" value="<?php echo esc_attr( $settings['confirmation_prompt_en'] ); ?>">
					</div>

					<hr class="ama-divider">

					<div class="ama-form-group">
						<label for="handover_keywords"><strong><?php esc_html_e( 'Human Handover Trigger Keywords', 'ai-messenger-automation' ); ?></strong></label>
						<input type="text" id="handover_keywords" name="handover_keywords" class="large-text" value="<?php echo esc_attr( $settings['handover_keywords'] ); ?>" placeholder="human, agent, admin, মানুষ, কথা বলতে চাই">
						<p class="description"><?php esc_html_e( 'Comma-separated keywords that automatically pause AI and alert human support.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-form-group">
						<label for="handover_message_bn"><strong><?php esc_html_e( 'Handover Response Notice (Bangla)', 'ai-messenger-automation' ); ?></strong></label>
						<textarea id="handover_message_bn" name="handover_message_bn" rows="2" class="large-text"><?php echo esc_textarea( $settings['handover_message_bn'] ); ?></textarea>
					</div>

					<div class="ama-form-group">
						<input type="hidden" name="debug_logging" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="debug_logging" value="1" <?php checked( $settings['debug_logging'], 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Enable Detailed Debug Logging', 'ai-messenger-automation' ); ?></strong>
						</label>
					</div>
				</div>
			</div>
		</div>

		<div class="ama-form-actions">
			<button type="submit" class="button button-primary button-large ama-save-btn">
				<?php esc_html_e( 'Save Order Settings', 'ai-messenger-automation' ); ?>
			</button>
			<span class="spinner"></span>
		</div>
	</form>
<?php AMA_Admin::render_shell_end(); ?>


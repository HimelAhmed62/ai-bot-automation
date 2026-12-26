<?php
/**
 * Admin Dress Catalog & Unified AI Instructions View.
 * Grouped by Dress Types (Co-ords Set, Skirt Set, + custom types), with multi-image design upload,
 * text-field Age & Price, text-field Colors & Stock, AI Brain 500-message training, and unified instructions.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

$dress_types = get_option( 'ama_dress_types', [ 'Co-ords Set', 'Skirt Set' ] );
if ( ! is_array( $dress_types ) || empty( $dress_types ) ) {
	$dress_types = [ 'Co-ords Set', 'Skirt Set' ];
}

$catalog = get_option( 'ama_dress_catalog', [] );
if ( ! is_array( $catalog ) ) {
	$catalog = [];
}

$system_prompt   = AMA_Settings::get( 'system_prompt', AMA_Settings::get_default_system_prompt() );
$brain_knowledge = get_option( 'ama_ai_brain_knowledge', '' );
$brain_meta      = get_option( 'ama_ai_brain_meta', [] );

ob_start();
?>
<button type="button" class="ama-btn ama-btn-coral" id="btn-sync-wc-catalog">
	<span class="dashicons dashicons-update"></span>
	<span><?php esc_html_e( 'Sync from WooCommerce', 'ai-messenger-automation' ); ?></span>
</button>
<?php
$topbar_actions = ob_get_clean();

AMA_Admin::render_shell_start(
	'dress-catalog',
	__( 'Catalog & AI Train', 'ai-messenger-automation' ),
	__( 'Manage your dress catalog, strict AI rules, and chat-history learning in three clean tabs.', 'ai-messenger-automation' ),
	$topbar_actions
);
?>

<!-- Clean 3-Tab Separation: 1. Strict Rules & Prompt → 2. AI Chat Learning → 3. Dress Catalog -->
<div class="ama-studio-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Catalog and AI Training Sections', 'ai-messenger-automation' ); ?>">
	<button type="button" class="ama-studio-tab-btn active" data-studio-tab="rules" role="tab" aria-selected="true">
		<span class="dashicons dashicons-shield-alt"></span>
		<span><?php esc_html_e( 'Strict Rules & Prompt', 'ai-messenger-automation' ); ?></span>
	</button>
	<button type="button" class="ama-studio-tab-btn" data-studio-tab="learning" role="tab" aria-selected="false">
		<span class="dashicons dashicons-welcome-learn-more"></span>
		<span><?php esc_html_e( 'AI Chat Learning', 'ai-messenger-automation' ); ?></span>
	</button>
	<button type="button" class="ama-studio-tab-btn" data-studio-tab="catalog" role="tab" aria-selected="false">
		<span class="dashicons dashicons-format-image"></span>
		<span>
			<?php
			/* translators: %d: Number of catalog items. */
			printf( esc_html__( 'Dress Catalog (%d)', 'ai-messenger-automation' ), (int) count( $catalog ) );
			?>
		</span>
	</button>
</div>

<!-- TAB 3: Dress Catalog (Sleek 2-Column Split: Form Left + Saved Collection Right) -->
<div class="ama-studio-pane" data-studio-pane="catalog" style="display: none;">
<div class="ama-catalog-split">
	<div class="ama-card ama-catalog-form-card">
		<div class="ama-card-header">
			<h2>
				<span class="dashicons dashicons-plus-alt2" style="color: var(--ama-primary);"></span>
				<?php esc_html_e( 'Add Dress Designs by Type', 'ai-messenger-automation' ); ?>
			</h2>
		</div>
		<div class="ama-card-body">
			<!-- Quick Add New Dress Type -->
			<div class="ama-form-group" style="background: var(--ama-bg-elevated, #0a1330); padding: 12px; border-radius: 10px; border: 1px solid var(--ama-border); margin-bottom: 16px;">
				<label for="new_dress_type_input" style="font-size: 12px;"><strong><?php esc_html_e( 'Dress Type (Add New Type Anytime)', 'ai-messenger-automation' ); ?></strong></label>
				<div style="display: flex; gap: 8px; margin-top: 6px;">
					<input type="text" id="new_dress_type_input" placeholder="e.g. Frock, Panjabi Set, Gown" style="flex: 1; min-width: 0;">
					<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="btn-add-dress-type">
						<span class="dashicons dashicons-plus"></span> <?php esc_html_e( 'Add Type', 'ai-messenger-automation' ); ?>
					</button>
				</div>
			</div>

			<form id="ama-add-dress-form" class="ama-form" enctype="multipart/form-data">
				<div class="ama-form-group-row">
					<div class="ama-form-group" style="margin: 0;">
						<label for="dress_type_select"><strong><?php esc_html_e( 'Dress Type', 'ai-messenger-automation' ); ?></strong></label>
						<select id="dress_type_select" name="dress_type" required style="width: 100%;">
							<?php foreach ( $dress_types as $dt ) : ?>
								<option value="<?php echo esc_attr( $dt ); ?>"><?php echo esc_html( $dt ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div class="ama-form-group" style="margin: 0;">
						<label for="dress_name"><strong><?php esc_html_e( 'Design Name / Code', 'ai-messenger-automation' ); ?></strong></label>
						<input type="text" id="dress_name" name="name" placeholder="e.g. Butterfly Floral / #C-102" required style="width: 100%;">
					</div>
				</div>

				<div class="ama-form-group" style="margin-top: 14px;">
					<label for="dress_image_file"><strong><?php esc_html_e( 'Upload Design Image(s)', 'ai-messenger-automation' ); ?></strong></label>
					<div class="ama-dress-upload-box ama-multi-upload-box" id="ama-dress-upload-box" title="<?php esc_attr_e( 'Click to upload one or more dress design photos', 'ai-messenger-automation' ); ?>">
						<div id="dress-preview-grid" class="ama-upload-preview-grid" style="display: none;"></div>
						<div class="ama-upload-placeholder" id="dress-upload-placeholder">
							<span class="dashicons dashicons-format-image"></span>
							<span><?php esc_html_e( 'Click or Drop Photo(s)', 'ai-messenger-automation' ); ?></span>
						</div>
					</div>
					<input type="file" id="dress_image_file" name="dress_image_files[]" accept="image/*" multiple style="display: none;">
					<p class="description"><?php esc_html_e( 'Single or multiple photos supported. AI cross-matches customer images against these photos.', 'ai-messenger-automation' ); ?></p>
				</div>

				<div class="ama-form-group-row">
					<div class="ama-form-group" style="margin: 0;">
						<label for="dress_color"><strong><?php esc_html_e( 'Colors & Stock', 'ai-messenger-automation' ); ?></strong></label>
						<input type="text" id="dress_color" name="color" placeholder="e.g. Pink, Rani (In Stock)" required style="width: 100%;">
					</div>
					<div class="ama-form-group" style="margin: 0;">
						<label for="dress_notes"><strong><?php esc_html_e( 'Fabric / Notes', 'ai-messenger-automation' ); ?></strong></label>
						<input type="text" id="dress_notes" name="notes" placeholder="e.g. Soft Cotton" style="width: 100%;">
					</div>
				</div>

				<div class="ama-form-group" style="margin-top: 14px;">
					<div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; margin-bottom: 6px;">
						<label for="dress_age_price" style="margin: 0;"><strong><?php esc_html_e( 'Age & Price Builder', 'ai-messenger-automation' ); ?></strong></label>
						<div style="display: flex; gap: 6px; flex-wrap: wrap;">
							<button type="button" class="ama-btn ama-btn-outline ama-btn-xs ama-ap-preset" data-preset="baby"><?php esc_html_e( 'Baby 1-6Y', 'ai-messenger-automation' ); ?></button>
							<button type="button" class="ama-btn ama-btn-outline ama-btn-xs ama-ap-preset" data-preset="kids"><?php esc_html_e( 'Kids 2-10Y', 'ai-messenger-automation' ); ?></button>
							<button type="button" class="ama-btn ama-btn-outline ama-btn-xs ama-ap-preset" data-preset="single"><?php esc_html_e( 'Single', 'ai-messenger-automation' ); ?></button>
						</div>
					</div>
					<div id="ama-age-price-rows" style="display: flex; flex-direction: column; gap: 6px; margin-bottom: 8px;">
						<div class="ama-ap-row" style="display: flex; gap: 6px; align-items: center;">
							<input type="text" class="ama-ap-age" placeholder="Age/Size (e.g. 1-2Y)" value="1-2Y" style="flex: 1; min-width: 0;">
							<input type="number" class="ama-ap-price" placeholder="Price ৳" value="850" min="0" style="width: 110px;">
							<button type="button" class="ama-btn ama-btn-outline ama-btn-xs ama-ap-remove" title="<?php esc_attr_e( 'Remove row', 'ai-messenger-automation' ); ?>">&times;</button>
						</div>
					</div>
					<button type="button" class="ama-btn ama-btn-outline ama-btn-xs" id="btn-add-ap-row" style="margin-bottom: 8px;">
						<span class="dashicons dashicons-plus"></span> <?php esc_html_e( 'Add Row', 'ai-messenger-automation' ); ?>
					</button>
					<input type="text" id="dress_age_price" name="age_price_text" placeholder="e.g. 1-2Y: 850, 3-4Y: 950" value="1-2Y: 850" required style="width: 100%;">
				</div>

				<div class="ama-form-actions">
					<button type="submit" class="ama-btn ama-btn-coral" id="btn-save-dress">
						<span class="dashicons dashicons-saved"></span>
						<span><?php esc_html_e( 'Upload & Train Design(s)', 'ai-messenger-automation' ); ?></span>
					</button>
					<span class="spinner" id="dress-save-spinner"></span>
				</div>
			</form>
		</div>
	</div><!-- End Add Form Card -->

	<!-- Right Column: Trained Dress Collection -->
	<div class="ama-panel" style="min-width: 0;">
		<div class="ama-panel-header">
			<div>
				<h2 class="ama-panel-title">
					<?php esc_html_e( 'Trained Dress Collection', 'ai-messenger-automation' ); ?>
					<span class="ama-tag tag-neutral" id="ama-dress-count-tag"><?php echo esc_html( count( $catalog ) ); ?></span>
				</h2>
				<p class="ama-panel-sub"><?php esc_html_e( 'AI matches customer photos, colors, and age-wise prices from this list.', 'ai-messenger-automation' ); ?></p>
			</div>
			<div class="ama-filter-pills" id="ama-dress-type-filters">
				<button type="button" class="ama-pill active" data-type="all"><?php esc_html_e( 'All', 'ai-messenger-automation' ); ?></button>
				<?php foreach ( $dress_types as $dt ) : ?>
					<button type="button" class="ama-pill" data-type="<?php echo esc_attr( $dt ); ?>"><?php echo esc_html( $dt ); ?></button>
				<?php endforeach; ?>
			</div>
		</div>

		<?php if ( empty( $catalog ) ) : ?>
			<div class="ama-empty-state" id="ama-dress-empty">
				<span class="dashicons dashicons-format-image"></span>
				<p><?php esc_html_e( 'No designs uploaded yet. Add your first dress design on the left or sync from WooCommerce.', 'ai-messenger-automation' ); ?></p>
			</div>
			<div class="ama-dress-grid" id="ama-dress-grid" style="display: none;"></div>
		<?php else : ?>
			<div class="ama-dress-grid" id="ama-dress-grid">
				<?php foreach ( array_reverse( $catalog ) as $item ) :
					$item_type      = $item['dress_type'] ?? 'Co-ords Set';
					$item_age_price = $item['age_price_text'] ?? trim( ( $item['age'] ?? '' ) . ( ! empty( $item['price'] ) ? ': ৳' . $item['price'] : '' ) );
					?>
					<div class="ama-dress-card" data-id="<?php echo esc_attr( $item['id'] ); ?>" data-type="<?php echo esc_attr( $item_type ); ?>">
						<div class="ama-dress-thumb">
							<?php if ( ! empty( $item['image_url'] ) ) : ?>
								<img src="<?php echo esc_url( $item['image_url'] ); ?>" alt="<?php echo esc_attr( $item['name'] ); ?>" loading="lazy">
							<?php else : ?>
								<div class="ama-dress-no-img"><span class="dashicons dashicons-format-image"></span></div>
							<?php endif; ?>
							<span class="ama-dress-price-pill"><?php echo esc_html( $item_type ); ?></span>
						</div>
						<div class="ama-dress-body">
							<h4 class="ama-dress-title"><?php echo esc_html( $item['name'] ); ?></h4>
							<div class="ama-dress-meta" style="margin-bottom: 6px;">
								<span class="ama-tag tag-neutral">🎨 <?php echo esc_html( $item['color'] ); ?></span>
							</div>
							<?php if ( ! empty( $item_age_price ) ) : ?>
								<div class="ama-variant-chip" style="margin-bottom: 4px;">
									<span><?php echo esc_html( $item_age_price ); ?></span>
								</div>
							<?php endif; ?>
							<?php if ( ! empty( $item['notes'] ) ) : ?>
								<div class="ama-cell-muted" style="margin-top: 4px;"><?php echo esc_html( $item['notes'] ); ?></div>
							<?php endif; ?>
							<div class="ama-dress-actions" style="gap: 8px;">
								<button type="button" class="ama-btn ama-btn-outline ama-btn-xs ama-edit-dress-btn"
									data-id="<?php echo esc_attr( $item['id'] ); ?>"
									data-type="<?php echo esc_attr( $item_type ); ?>"
									data-name="<?php echo esc_attr( $item['name'] ); ?>"
									data-color="<?php echo esc_attr( $item['color'] ); ?>"
									data-age-price="<?php echo esc_attr( $item_age_price ); ?>"
									data-notes="<?php echo esc_attr( $item['notes'] ?? '' ); ?>"
									data-image="<?php echo esc_attr( $item['image_url'] ?? '' ); ?>">
									<span class="dashicons dashicons-edit"></span> <?php esc_html_e( 'Edit', 'ai-messenger-automation' ); ?>
								</button>
								<button type="button" class="ama-btn ama-btn-outline ama-btn-xs ama-delete-dress-btn" data-id="<?php echo esc_attr( $item['id'] ); ?>">
									<span class="dashicons dashicons-trash"></span> <?php esc_html_e( 'Remove', 'ai-messenger-automation' ); ?>
								</button>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</div><!-- .ama-catalog-split -->
</div><!-- End TAB 3: Dress Catalog -->

<!-- TAB 1: Strict Rules & AI System Prompt (DEFAULT ACTIVE) -->
<div class="ama-studio-pane" data-studio-pane="rules">
	<div class="ama-card" style="margin-bottom: 20px;">
		<div class="ama-card-header">
			<h2>
				<span class="dashicons dashicons-shield-alt" style="color: var(--ama-primary);"></span>
				<?php esc_html_e( 'AI System Prompt & Strict Instructions', 'ai-messenger-automation' ); ?>
			</h2>
			<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="btn-reset-default-prompt">
				<span class="dashicons dashicons-image-rotate"></span> <?php esc_html_e( 'Reset Default', 'ai-messenger-automation' ); ?>
			</button>
		</div>
		<div class="ama-card-body">
			<form id="ama-system-prompt-form" class="ama-form">
				<div class="ama-form-group">
					<p class="description" style="margin: 0 0 8px 0;">
						<?php esc_html_e( 'AI strictly follows these instructions along with your Dress Collection (types, designs, colors, stock & age-prices).', 'ai-messenger-automation' ); ?>
					</p>
					<textarea id="system_prompt" name="system_prompt" rows="18" class="large-text code" style="line-height: 1.55; white-space: pre-wrap;"><?php echo esc_textarea( $system_prompt ); ?></textarea>
					<div class="ama-prompt-counter-bar">
						<span class="ama-prompt-counter">
							<span id="prompt-words">0</span> <?php esc_html_e( 'words', 'ai-messenger-automation' ); ?> &bull;
							<span id="prompt-chars">0</span> <?php esc_html_e( 'characters', 'ai-messenger-automation' ); ?>
						</span>
					</div>
				</div>
				<div class="ama-form-actions">
					<button type="submit" class="ama-btn ama-btn-coral" id="btn-save-system-prompt">
						<span class="dashicons dashicons-yes"></span>
						<span><?php esc_html_e( 'Save AI Instructions', 'ai-messenger-automation' ); ?></span>
					</button>
					<span class="spinner" id="prompt-save-spinner"></span>
				</div>
			</form>
		</div>
	</div>

	<!-- Visual & Editable Handover + Strict Rule Controls (No Hidden Backend Rules) -->
	<?php $all_settings = AMA_Settings::get_all(); ?>
	<div class="ama-card" style="margin-bottom: 20px;">
		<div class="ama-card-header">
			<div>
				<h2 style="margin: 0;">
					<span class="dashicons dashicons-admin-settings" style="color: var(--dd-cyan);"></span>
					<?php esc_html_e( 'Visual AI Rules & Human Handover Controls', 'ai-messenger-automation' ); ?>
				</h2>
				<p class="ama-panel-sub" style="margin-top: 4px;">
					<?php esc_html_e( 'Toggle every strict rule ON/OFF and customize the exact handover reply your AI Bot sends — nothing is hardcoded behind your back.', 'ai-messenger-automation' ); ?>
				</p>
			</div>
		</div>
		<div class="ama-card-body">
			<form class="ama-form" id="ama-visual-rules-form">
				<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; margin-bottom: 18px;">
					<div class="ama-notice-box" style="margin: 0;">
						<input type="hidden" name="enable_handover_reply" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_handover_reply" value="1" <?php checked( (int) ( $all_settings['enable_handover_reply'] ?? 1 ), 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Send Handover Reply to Customer', 'ai-messenger-automation' ); ?></strong>
						</label>
						<p class="description" style="margin: 6px 0 0 0;"><?php esc_html_e( 'Always send the polite handover message below whenever a chat is handed to a human.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-amber);">
						<input type="hidden" name="enable_auto_handover_on_fail" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_auto_handover_on_fail" value="1" <?php checked( (int) ( $all_settings['enable_auto_handover_on_fail'] ?? 0 ), 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Auto-Handover on AI Error', 'ai-messenger-automation' ); ?></strong>
						</label>
						<p class="description" style="margin: 6px 0 0 0;"><?php esc_html_e( 'Keep OFF to prevent temporary API glitches from moving simple chats to Needs Human.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-cyan);">
						<input type="hidden" name="enable_strict_image_policy" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_strict_image_policy" value="1" <?php checked( (int) ( $all_settings['enable_strict_image_policy'] ?? 1 ), 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Strict 3-Case Image Cross-Match', 'ai-messenger-automation' ); ?></strong>
						</label>
						<p class="description" style="margin: 6px 0 0 0;"><?php esc_html_e( 'Match catalog photos, ask phone for unmatched dresses, politely decline unrelated images.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-green);">
						<input type="hidden" name="enable_sequence_continuity" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_sequence_continuity" value="1" <?php checked( (int) ( $all_settings['enable_sequence_continuity'] ?? 1 ), 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Strict Sequence & Time-Gap Continuity', 'ai-messenger-automation' ); ?></strong>
						</label>
						<p class="description" style="margin: 6px 0 0 0;"><?php esc_html_e( 'Never re-greet within 24h; remember previous human chats & orders seamlessly.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-violet);">
						<input type="hidden" name="enable_age_price_rule" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_age_price_rule" value="1" <?php checked( (int) ( $all_settings['enable_age_price_rule'] ?? 1 ), 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Age-Specific Price Only', 'ai-messenger-automation' ); ?></strong>
						</label>
						<p class="description" style="margin: 6px 0 0 0;"><?php esc_html_e( 'Quote ONLY the price for the baby age asked about (never dump full price lists).', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-primary);">
						<input type="hidden" name="enable_send_catalog_photos" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_send_catalog_photos" value="1" <?php checked( (int) ( $all_settings['enable_send_catalog_photos'] ?? 1 ), 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Send Catalog Photos on Request', 'ai-messenger-automation' ); ?></strong>
						</label>
						<p class="description" style="margin: 6px 0 0 0;"><?php esc_html_e( 'When customers ask to see collections/designs, AI sends real Dress Catalog photos and asks which one they want.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-green);">
						<input type="hidden" name="enable_plain_text_only" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_plain_text_only" value="1" <?php checked( (int) ( $all_settings['enable_plain_text_only'] ?? 1 ), 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Plain Text Only (No Markdown)', 'ai-messenger-automation' ); ?></strong>
						</label>
						<p class="description" style="margin: 6px 0 0 0;"><?php esc_html_e( 'Removes raw **bold** or # markdown so replies look 100% human on Messenger.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-cyan);">
						<input type="hidden" name="enable_no_robotic_openers" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_no_robotic_openers" value="1" <?php checked( (int) ( $all_settings['enable_no_robotic_openers'] ?? 1 ), 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Avoid Robotic Openers', 'ai-messenger-automation' ); ?></strong>
						</label>
						<p class="description" style="margin: 6px 0 0 0;"><?php esc_html_e( 'Prevents repetitive bot phrases and keeps greetings natural like a real boutique admin.', 'ai-messenger-automation' ); ?></p>
					</div>

					<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-amber);">
						<input type="hidden" name="enable_non_pushy_tone" value="0">
						<label class="ama-switch-label">
							<input type="checkbox" name="enable_non_pushy_tone" value="1" <?php checked( (int) ( $all_settings['enable_non_pushy_tone'] ?? 1 ), 1 ); ?>>
							<span class="ama-switch-slider"></span>
							<strong><?php esc_html_e( 'Warm Non-Pushy Tone', 'ai-messenger-automation' ); ?></strong>
						</label>
						<p class="description" style="margin: 6px 0 0 0;"><?php esc_html_e( 'Helps customers politely without pressuring them to order immediately.', 'ai-messenger-automation' ); ?></p>
					</div>
				</div>

				<div class="ama-form-group-row" style="margin-bottom: 14px;">
					<div class="ama-form-group" style="margin: 0;">
						<label for="ai_reply_style"><strong><?php esc_html_e( 'Reply Length & Style', 'ai-messenger-automation' ); ?></strong></label>
						<select id="ai_reply_style" name="ai_reply_style" style="width: 100%; height: 38px;">
							<option value="ultra_short" <?php selected( $all_settings['ai_reply_style'] ?? 'natural', 'ultra_short' ); ?>><?php esc_html_e( 'Ultra Short (1–2 quick lines)', 'ai-messenger-automation' ); ?></option>
							<option value="natural" <?php selected( $all_settings['ai_reply_style'] ?? 'natural', 'natural' ); ?>><?php esc_html_e( 'Natural F-Commerce (1–3 short sentences)', 'ai-messenger-automation' ); ?></option>
							<option value="detailed" <?php selected( $all_settings['ai_reply_style'] ?? 'natural', 'detailed' ); ?>><?php esc_html_e( 'Detailed Helpful (3–5 sentences)', 'ai-messenger-automation' ); ?></option>
						</select>
					</div>
					<div class="ama-form-group" style="margin: 0;">
						<label for="ai_max_emojis"><strong><?php esc_html_e( 'Max Emojis Per Reply', 'ai-messenger-automation' ); ?></strong></label>
						<select id="ai_max_emojis" name="ai_max_emojis" style="width: 100%; height: 38px;">
							<option value="0" <?php selected( (int) ( $all_settings['ai_max_emojis'] ?? 1 ), 0 ); ?>><?php esc_html_e( '0 — No Emojis (Formal)', 'ai-messenger-automation' ); ?></option>
							<option value="1" <?php selected( (int) ( $all_settings['ai_max_emojis'] ?? 1 ), 1 ); ?>><?php esc_html_e( '1 — Subtle & Natural (Recommended)', 'ai-messenger-automation' ); ?></option>
							<option value="2" <?php selected( (int) ( $all_settings['ai_max_emojis'] ?? 1 ), 2 ); ?>><?php esc_html_e( '2 — Friendly & Expressive', 'ai-messenger-automation' ); ?></option>
						</select>
					</div>
				</div>

				<div class="ama-form-group" style="margin-bottom: 14px;">
					<label for="custom_human_tone_note"><strong><?php esc_html_e( 'Custom Extra Tone / Conversation Rule (Optional)', 'ai-messenger-automation' ); ?></strong></label>
					<textarea id="custom_human_tone_note" name="custom_human_tone_note" rows="2" placeholder="<?php esc_attr_e( 'e.g. Always say "আপু" politely, reply in Banglish if customer uses Banglish, keep answers super concise.', 'ai-messenger-automation' ); ?>" style="width: 100%;"><?php echo esc_textarea( $all_settings['custom_human_tone_note'] ?? '' ); ?></textarea>
				</div>

				<div style="display: contents;">

				<div class="ama-form-group-row" style="margin-bottom: 14px;">
					<div class="ama-form-group" style="margin: 0;">
						<label for="handover_message_bn"><strong><?php esc_html_e( 'Handover Message (Bengali)', 'ai-messenger-automation' ); ?></strong></label>
						<textarea id="handover_message_bn" name="handover_message_bn" rows="3" style="width: 100%;"><?php echo esc_textarea( $all_settings['handover_message_bn'] ?? '' ); ?></textarea>
					</div>
					<div class="ama-form-group" style="margin: 0;">
						<label for="handover_message_en"><strong><?php esc_html_e( 'Handover Message (English)', 'ai-messenger-automation' ); ?></strong></label>
						<textarea id="handover_message_en" name="handover_message_en" rows="3" style="width: 100%;"><?php echo esc_textarea( $all_settings['handover_message_en'] ?? '' ); ?></textarea>
					</div>
				</div>

				<div class="ama-form-group">
					<label for="handover_keywords"><strong><?php esc_html_e( 'Handover Trigger Keywords (comma-separated)', 'ai-messenger-automation' ); ?></strong></label>
					<input type="text" id="handover_keywords" name="handover_keywords" value="<?php echo esc_attr( $all_settings['handover_keywords'] ?? '' ); ?>" style="width: 100%;">
				</div>

				<div class="ama-form-actions">
					<button type="submit" class="ama-btn ama-btn-coral ama-save-btn">
						<span class="dashicons dashicons-saved"></span>
						<span><?php esc_html_e( 'Save Visual Rules & Handover Settings', 'ai-messenger-automation' ); ?></span>
					</button>
				</div>
				</div>
			</form>
		</div>
	</div>
</div><!-- End TAB 2 -->

<!-- TAB 3: AI Chat Learning -->
<div class="ama-studio-pane" data-studio-pane="learning" style="display: none;">
<div class="ama-card" style="margin-bottom: 20px;">
	<div class="ama-card-header">
		<div>
			<h2 style="margin: 0;">
				<span class="dashicons dashicons-welcome-learn-more" style="color: var(--ama-primary);"></span>
				<?php esc_html_e( 'AI Brain Training (Previous 500 Messages)', 'ai-messenger-automation' ); ?>
			</h2>
			<p class="ama-panel-sub" style="margin-top: 4px;">
				<?php esc_html_e( 'Learns strictly from HUMAN-AGENT conversations only (never AI-only chats), capturing your polite tone, FAQs, and reply style — while ignoring old prices.', 'ai-messenger-automation' ); ?>
			</p>
		</div>
		<div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
			<?php
			$auto_learn_on = (int) AMA_Settings::get( 'auto_learn_chat_history', 1 );
			$brain_limit   = (int) AMA_Settings::get( 'auto_learn_message_limit', 500 );
			?>
			<label class="ama-switch-label" style="margin-right: 4px;" title="<?php esc_attr_e( 'Automatically learn from new chat history daily', 'ai-messenger-automation' ); ?>">
				<input type="checkbox" id="ama-auto-learn-toggle" value="1" <?php checked( $auto_learn_on, 1 ); ?>>
				<span class="ama-switch-slider"></span>
				<span style="font-size: 12px; font-weight: 600;"><?php esc_html_e( 'Auto-Learn Daily', 'ai-messenger-automation' ); ?></span>
			</label>
			<select id="ama-brain-limit-select" style="width: auto; min-width: 115px; height: 34px; font-size: 12px;">
				<option value="200" <?php selected( $brain_limit, 200 ); ?>><?php esc_html_e( 'Last 200 Msgs', 'ai-messenger-automation' ); ?></option>
				<option value="500" <?php selected( $brain_limit, 500 ); ?>><?php esc_html_e( 'Last 500 Msgs', 'ai-messenger-automation' ); ?></option>
				<option value="1000" <?php selected( $brain_limit, 1000 ); ?>><?php esc_html_e( 'Last 1000 Msgs', 'ai-messenger-automation' ); ?></option>
			</select>
			<?php if ( ! empty( $brain_meta['trained_at'] ) ) : ?>
				<span class="ama-tag tag-success" id="ama-brain-status-tag">
					<?php
					printf(
						/* translators: 1: Number of messages learned, 2: Number of chats analyzed. */
						esc_html__( 'Learned (%1$d msgs, %2$d chats)', 'ai-messenger-automation' ),
						(int) ( $brain_meta['count'] ?? 0 ),
						(int) ( $brain_meta['conversations_count'] ?? 0 )
					);
					?>
				</span>
			<?php else : ?>
				<span class="ama-tag tag-neutral" id="ama-brain-status-tag"><?php esc_html_e( 'Not Trained Yet', 'ai-messenger-automation' ); ?></span>
			<?php endif; ?>
			<button type="button" class="ama-btn ama-btn-coral" id="btn-train-ai-brain">
				<span class="dashicons dashicons-update"></span>
				<span><?php esc_html_e( 'Learn from Chat History', 'ai-messenger-automation' ); ?></span>
			</button>
		</div>
	</div>
	<div class="ama-card-body">
		<!-- Visual "What AI Learned" Summary Grid -->
		<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin-bottom: 16px;">
			<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-primary);">
				<div class="ama-cell-muted"><?php esc_html_e( 'Chats Analyzed', 'ai-messenger-automation' ); ?></div>
				<strong style="font-size: 20px; color: var(--dd-n100);"><?php echo esc_html( (int) ( $brain_meta['conversations_count'] ?? 0 ) ); ?></strong>
			</div>
			<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-cyan);">
				<div class="ama-cell-muted"><?php esc_html_e( 'Messages Read', 'ai-messenger-automation' ); ?></div>
				<strong style="font-size: 20px; color: var(--dd-n100);"><?php echo esc_html( (int) ( $brain_meta['count'] ?? 0 ) ); ?></strong>
			</div>
			<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-green);">
				<div class="ama-cell-muted"><?php esc_html_e( 'Your Replies Learned', 'ai-messenger-automation' ); ?></div>
				<strong style="font-size: 20px; color: var(--dd-n100);"><?php echo esc_html( (int) ( $brain_meta['human_replies_count'] ?? 0 ) ); ?></strong>
			</div>
			<div class="ama-notice-box" style="margin: 0; border-left-color: var(--dd-amber);">
				<div class="ama-cell-muted"><?php esc_html_e( 'Last Trained', 'ai-messenger-automation' ); ?></div>
				<strong style="font-size: 13px; color: var(--dd-n100);"><?php echo ! empty( $brain_meta['trained_at'] ) ? esc_html( wp_date( 'M j, g:i A', strtotime( $brain_meta['trained_at'] ) ) ) : esc_html__( 'Never', 'ai-messenger-automation' ); ?></strong>
			</div>
		</div>

		<?php if ( ! empty( $brain_meta['sample_human'] ) && is_array( $brain_meta['sample_human'] ) ) : ?>
			<div class="ama-notice-box" style="margin: 0 0 14px 0;">
				<h4 style="margin: 0 0 6px 0;"><?php esc_html_e( 'Sample Replies Learned from Your Chats (Prices Removed):', 'ai-messenger-automation' ); ?></h4>
				<ul class="ama-check-list" style="margin: 0;">
					<?php foreach ( array_slice( $brain_meta['sample_human'], 0, 4 ) as $sample_r ) : ?>
						<li>“<?php echo esc_html( $sample_r ); ?>”</li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<form id="ama-ai-brain-form" class="ama-form">
			<div class="ama-form-group">
				<label for="ama_ai_brain_knowledge"><strong><?php esc_html_e( 'Editable AI Brain Knowledge (Active in Every Reply)', 'ai-messenger-automation' ); ?></strong></label>
				<textarea id="ama_ai_brain_knowledge" name="brain_knowledge" rows="7" placeholder="<?php esc_attr_e( 'Click "Learn from Chat History" above to extract your tone, common FAQs, and diplomatic price-negotiation responses...', 'ai-messenger-automation' ); ?>"><?php echo esc_textarea( $brain_knowledge ); ?></textarea>
			</div>
			<div class="ama-form-actions">
				<button type="submit" class="ama-btn ama-btn-outline" id="btn-save-ai-brain">
					<span class="dashicons dashicons-saved"></span>
					<span><?php esc_html_e( 'Save Brain Knowledge', 'ai-messenger-automation' ); ?></span>
				</button>
				<span class="spinner" id="brain-save-spinner"></span>
			</div>
		</form>
	</div>
</div>
</div><!-- End TAB 3 Learning -->

<!-- Add Dress Type Confirmation Modal (Type CONFIRM to proceed) -->
<div class="ama-modal" id="ama-add-type-confirm-modal" role="dialog" aria-modal="true" style="display: none;">
	<div class="ama-modal-content" style="max-width: 420px;">
		<div class="ama-modal-header">
			<h3><?php esc_html_e( 'Confirm New Dress Type', 'ai-messenger-automation' ); ?></h3>
			<span class="ama-modal-close" id="ama-close-add-type-modal">&times;</span>
		</div>
		<div class="ama-modal-body">
			<form id="ama-add-type-confirm-form">
				<p style="margin-top: 0;">
					<?php esc_html_e( 'You are about to add a new dress type:', 'ai-messenger-automation' ); ?>
					<strong id="ama-confirm-type-name" style="color: var(--dd-primary);"></strong>
				</p>
				<div class="ama-form-group" style="margin: 14px 0 18px;">
					<label for="ama-type-confirm-input">
						<?php esc_html_e( 'Type CONFIRM below and press Enter to confirm:', 'ai-messenger-automation' ); ?>
					</label>
					<input type="text" id="ama-type-confirm-input" autocomplete="off" placeholder="CONFIRM" style="width: 100%; height: 40px; padding: 0 12px; margin-top: 6px; letter-spacing: 0.08em; font-weight: 600;">
				</div>
				<div style="display: flex; justify-content: flex-end; gap: 10px;">
					<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="ama-cancel-add-type-btn"><?php esc_html_e( 'Cancel', 'ai-messenger-automation' ); ?></button>
					<button type="submit" class="ama-btn ama-btn-coral ama-btn-sm" id="ama-submit-add-type-btn" disabled><?php esc_html_e( 'Confirm & Add Type', 'ai-messenger-automation' ); ?></button>
				</div>
			</form>
		</div>
	</div>
</div>

<!-- Edit Dress Modal -->
<div class="ama-modal" id="ama-edit-dress-modal" style="display: none;">
	<div class="ama-modal-content" style="max-width: 500px; border-radius: 16px; overflow: hidden;">
		<div class="ama-modal-header" style="background: var(--ama-bg-elevated, #0a1330);">
			<h3 style="margin: 0; font-size: 16px;"><?php esc_html_e( 'Edit Dress Design', 'ai-messenger-automation' ); ?></h3>
			<span class="ama-modal-close" id="ama-close-edit-dress-modal">&times;</span>
		</div>
		<div class="ama-modal-body">
			<form id="ama-edit-dress-form" class="ama-form" enctype="multipart/form-data">
				<input type="hidden" id="edit_dress_id" name="item_id" value="">

				<div class="ama-form-group" style="display: flex; align-items: center; gap: 14px;">
					<img id="edit_dress_preview" src="" alt="" style="width: 72px; height: 72px; border-radius: 10px; object-fit: cover; border: 1px solid var(--ama-border); background: var(--ama-bg-elevated, #0a1330); flex-shrink: 0;">
					<div style="flex: 1; min-width: 0;">
						<label for="edit_dress_image_file"><strong><?php esc_html_e( 'Change Photo (Optional)', 'ai-messenger-automation' ); ?></strong></label>
						<input type="file" id="edit_dress_image_file" name="edit_dress_image" accept="image/*" style="width: 100%;">
					</div>
				</div>

				<div class="ama-form-group">
					<label for="edit_dress_type"><strong><?php esc_html_e( 'Dress Type', 'ai-messenger-automation' ); ?></strong></label>
					<select id="edit_dress_type" name="dress_type" required>
						<?php foreach ( $dress_types as $dt ) : ?>
							<option value="<?php echo esc_attr( $dt ); ?>"><?php echo esc_html( $dt ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="ama-form-group">
					<label for="edit_dress_name"><strong><?php esc_html_e( 'Dress / Design Name', 'ai-messenger-automation' ); ?></strong></label>
					<input type="text" id="edit_dress_name" name="name" required>
				</div>

				<div class="ama-form-group">
					<label for="edit_dress_color"><strong><?php esc_html_e( 'Available Colors & Stock', 'ai-messenger-automation' ); ?></strong></label>
					<input type="text" id="edit_dress_color" name="color" required>
				</div>

				<div class="ama-form-group">
					<label for="edit_dress_age_price"><strong><?php esc_html_e( 'Age & Price Details', 'ai-messenger-automation' ); ?></strong></label>
					<input type="text" id="edit_dress_age_price" name="age_price_text" required>
				</div>

				<div class="ama-form-group">
					<label for="edit_dress_notes"><strong><?php esc_html_e( 'Fabric / Notes (Optional)', 'ai-messenger-automation' ); ?></strong></label>
					<input type="text" id="edit_dress_notes" name="notes">
				</div>

				<div style="display: flex; justify-content: flex-end; gap: 10px;">
					<button type="button" class="ama-btn ama-btn-outline" id="btn-cancel-edit-dress"><?php esc_html_e( 'Cancel', 'ai-messenger-automation' ); ?></button>
					<button type="submit" class="ama-btn ama-btn-coral" id="btn-save-edit-dress">
						<span class="dashicons dashicons-yes"></span>
						<span><?php esc_html_e( 'Save Changes', 'ai-messenger-automation' ); ?></span>
					</button>
				</div>
			</form>
		</div>
	</div>
</div>

<?php AMA_Admin::render_shell_end(); ?>

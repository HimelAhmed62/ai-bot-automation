<?php
/**
 * Admin Conversations View (Modern Live Inbox & Chatbot Workspace).
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.Security.NonceVerification.Recommended -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


global $wpdb;

$table_conv = $wpdb->prefix . 'ama_conversations';
$table_msg  = $wpdb->prefix . 'ama_messages';

// Pagination
$per_page     = 25;
$current_page = max( 1, absint( $_GET['paged'] ?? 1 ) );
$offset       = ( $current_page - 1 ) * $per_page;

$search      = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
$filter      = sanitize_key( $_GET['filter'] ?? 'all' );
$custom_date = sanitize_text_field( wp_unslash( $_GET['date'] ?? '' ) );
$day         = sanitize_key( $_GET['day'] ?? ( $custom_date ? 'custom' : 'today' ) );

$filter_parts = AMA_Admin::build_conversation_filter_where( $filter, $day, $custom_date );
$where        = [ $filter_parts['where'] ];
$vals         = $filter_parts['vals'];

if ( ! empty( $search ) ) {
	$where[] = '(c.customer_name LIKE %s OR c.psid LIKE %s)';
	$vals[]  = '%' . $wpdb->esc_like( $search ) . '%';
	$vals[]  = '%' . $wpdb->esc_like( $search ) . '%';
}

$where_sql = implode( ' AND ', $where );

if ( ! empty( $vals ) ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$total_rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_conv} c WHERE {$where_sql}", $vals ) );
} else {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$total_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_conv} c WHERE {$where_sql}" );
}
$total_pages = ceil( $total_rows / $per_page );

// Counts for filter pills (respecting active day/date filter)
$day_only_parts = AMA_Admin::build_conversation_filter_where( 'all', $day, $custom_date );
$day_where_sql  = $day_only_parts['where'];
$day_vals       = $day_only_parts['vals'];

$count_with_day = function( string $extra_sql ) use ( $wpdb, $table_conv, $day_where_sql, $day_vals ): int {
	if ( ! empty( $day_vals ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_conv} c WHERE {$day_where_sql} AND {$extra_sql}", $day_vals ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_conv} c WHERE {$day_where_sql} AND {$extra_sql}" );
};

$all_count         = $count_with_day( '1=1' );
$needs_human_count = $count_with_day( "c.human_takeover = 1 AND c.current_state = 'HUMAN_HANDOVER'" );
$human_count       = $count_with_day( 'c.human_takeover = 1' );
$ai_count          = max( 0, $all_count - $human_count );
$table_drafts   = $wpdb->prefix . 'ama_order_drafts';
$pipeline_count = $count_with_day( "(c.current_state IN ('PRODUCT_SELECTED','COLLECTING_NAME','COLLECTING_PHONE','COLLECTING_ADDRESS','COLLECTING_ORDER_DETAILS','ORDER_REVIEW','AWAITING_CONFIRMATION','ORDER_CREATED') OR EXISTS (SELECT 1 FROM {$table_drafts} d WHERE d.conversation_id = c.id AND d.status != 'cancelled'))" );

$query_vals    = array_merge( $vals, [ $per_page, $offset ] );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
$conversations = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT c.*,
		(SELECT m.message_text FROM {$table_msg} m WHERE m.conversation_id = c.id ORDER BY m.created_at DESC, m.id DESC LIMIT 1) AS last_msg_text,
		(SELECT m.sender_type FROM {$table_msg} m WHERE m.conversation_id = c.id ORDER BY m.created_at DESC, m.id DESC LIMIT 1) AS last_sender,
		(SELECT COUNT(*) FROM {$table_msg} m2 WHERE m2.conversation_id = c.id AND m2.direction = 'incoming' AND m2.delivery_status != 'read') AS unread_count
		FROM {$table_conv} c
		WHERE {$where_sql}
		ORDER BY COALESCE(c.last_message_at, c.updated_at) DESC
		LIMIT %d OFFSET %d",
		$query_vals
	),
	ARRAY_A
) ?: [];

ob_start();
AMA_Admin::render_auto_reply_toggle();
?>
<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="btn-open-mark-all-read" title="<?php esc_attr_e( 'Mark all unread messages as read', 'ai-messenger-automation' ); ?>">
	<span class="dashicons dashicons-yes-alt"></span>
	<span><?php esc_html_e( 'Read All', 'ai-messenger-automation' ); ?></span>
</button>
<div class="ama-topbar-search">
	<span class="dashicons dashicons-search"></span>
	<input type="search" id="ama-inbox-search" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Filter inbox by name or PSID...', 'ai-messenger-automation' ); ?>">
</div>
<?php
$topbar_actions = ob_get_clean();

AMA_Admin::render_shell_start(
	'conversations',
	__( 'Live Inbox & Chatbot', 'ai-messenger-automation' ),
	__( 'Monitor AI conversations in real time, inspect customer context, and take over anytime.', 'ai-messenger-automation' ),
	$topbar_actions
);
?>

<div class="ama-inbox-shell">
	<!-- Left Sidebar: Conversation List -->
	<div class="ama-inbox-list-panel">
		<div class="ama-inbox-list-header">
			<?php
			$base_url_args = [ 'page' => 'ama-conversations' ];
			if ( 'all' !== $day && '' !== $day ) {
				$base_url_args['day'] = $day;
			}
			if ( '' !== $custom_date ) {
				$base_url_args['date'] = $custom_date;
			}
			$pill_url = function( string $f ) use ( $base_url_args ): string {
				$args = $base_url_args;
				if ( 'all' !== $f ) {
					$args['filter'] = $f;
				}
				return add_query_arg( $args, admin_url( 'admin.php' ) );
			};
			?>
			<div class="ama-inbox-pills">
				<a href="<?php echo esc_url( $pill_url( 'all' ) ); ?>" data-filter-pill="all" class="ama-pill <?php echo 'all' === $filter ? 'active' : ''; ?>">
					<?php
					/* translators: %d: Total conversations count. */
					printf( esc_html__( 'All (%d)', 'ai-messenger-automation' ), absint( $all_count ) );
					?>
				</a>
				<a href="<?php echo esc_url( $pill_url( 'ai' ) ); ?>" data-filter-pill="ai" class="ama-pill <?php echo 'ai' === $filter ? 'active' : ''; ?>">
					<?php
					/* translators: %d: AI-handled conversations count. */
					printf( esc_html__( 'AI (%d)', 'ai-messenger-automation' ), absint( $ai_count ) );
					?>
				</a>
				<a href="<?php echo esc_url( $pill_url( 'needs_human' ) ); ?>" data-filter-pill="needs_human" class="ama-pill <?php echo 'needs_human' === $filter ? 'active' : ''; ?> <?php echo $needs_human_count > 0 ? 'ama-blink-tab' : ''; ?>">
					<?php if ( $needs_human_count > 0 ) : ?><span class="ama-blink-dot" aria-hidden="true"></span><?php endif; ?>
					<span class="ama-pill-label">
						<?php
						/* translators: %d: Conversations needing human attention. */
						printf( esc_html__( 'Needs Human (%d)', 'ai-messenger-automation' ), absint( $needs_human_count ) );
						?>
					</span>
				</a>
				<a href="<?php echo esc_url( $pill_url( 'human' ) ); ?>" data-filter-pill="human" class="ama-pill <?php echo 'human' === $filter ? 'active' : ''; ?>">
					<?php
					/* translators: %d: Human-handled conversations count. */
					printf( esc_html__( 'Human (%d)', 'ai-messenger-automation' ), absint( $human_count ) );
					?>
				</a>
				<a href="<?php echo esc_url( $pill_url( 'pipeline' ) ); ?>" data-filter-pill="pipeline" class="ama-pill <?php echo 'pipeline' === $filter ? 'active' : ''; ?>">
					<?php
					/* translators: %d: Order pipeline conversations count. */
					printf( esc_html__( 'Order Pipeline (%d)', 'ai-messenger-automation' ), absint( $pipeline_count ) );
					?>
				</a>
			</div>

			<div class="ama-day-filter-bar" style="display:flex; align-items:center; gap:6px; flex-wrap:wrap;">
				<select id="ama-inbox-day-filter" class="ama-day-select" style="flex:1; min-width:120px;" aria-label="<?php esc_attr_e( 'Filter by day', 'ai-messenger-automation' ); ?>">
					<option value="today" <?php selected( $day, 'today' ); ?>><?php esc_html_e( 'Today', 'ai-messenger-automation' ); ?></option>
					<option value="yesterday" <?php selected( $day, 'yesterday' ); ?>><?php esc_html_e( 'Yesterday', 'ai-messenger-automation' ); ?></option>
					<option value="7d" <?php selected( $day, '7d' ); ?>><?php esc_html_e( 'Last 7 Days', 'ai-messenger-automation' ); ?></option>
					<option value="month" <?php selected( $day, 'month' ); ?>><?php esc_html_e( 'This Month', 'ai-messenger-automation' ); ?></option>
					<option value="30d" <?php selected( $day, '30d' ); ?>><?php esc_html_e( 'Last 30 Days', 'ai-messenger-automation' ); ?></option>
					<option value="all" <?php selected( $day, 'all' ); ?>><?php esc_html_e( 'All Days', 'ai-messenger-automation' ); ?></option>
					<option value="custom" <?php selected( ! empty( $custom_date ), true ); ?>><?php esc_html_e( 'Pick Date...', 'ai-messenger-automation' ); ?></option>
				</select>
				<input type="date" id="ama-inbox-date-picker" class="ama-date-input" value="<?php echo esc_attr( $custom_date ); ?>" style="<?php echo ! empty( $custom_date ) ? '' : 'display:none;'; ?> width:100%;">
			</div>
		</div>

		<div class="ama-inbox-items" id="ama-inbox-items">
			<?php if ( empty( $conversations ) ) : ?>
				<div class="ama-empty-state" style="padding: 40px 20px;">
					<span class="dashicons dashicons-format-chat"></span>
					<p><?php esc_html_e( 'No conversations found matching criteria.', 'ai-messenger-automation' ); ?></p>
				</div>
			<?php else : ?>
				<?php foreach ( $conversations as $c ) :
					$cust_name    = $c['customer_name'] ?: __( 'Guest Customer', 'ai-messenger-automation' );
					$initials     = mb_strtoupper( mb_substr( trim( $cust_name ), 0, 2 ) );
					$is_human     = ! empty( $c['human_takeover'] );
					$unread_count = (int) ( $c['unread_count'] ?? 0 );
					$preview      = ! empty( $c['last_msg_text'] ) ? wp_trim_words( $c['last_msg_text'], 10, '…' ) : __( 'No messages yet', 'ai-messenger-automation' );
					$time_ago     = human_time_diff( strtotime( $c['last_message_at'] ?: $c['updated_at'] ), current_time( 'timestamp' ) );
					$state_lbl    = ucwords( strtolower( str_replace( '_', ' ', (string) $c['current_state'] ) ) );
					?>
					<div class="ama-inbox-item conv-row <?php echo $unread_count > 0 ? 'is-unread' : ''; ?>"
						data-id="<?php echo esc_attr( $c['id'] ); ?>"
						data-psid="<?php echo esc_attr( $c['psid'] ); ?>"
						data-name="<?php echo esc_attr( $cust_name ); ?>"
						data-takeover="<?php echo esc_attr( $c['human_takeover'] ); ?>"
						data-search="<?php echo esc_attr( strtolower( $cust_name . ' ' . $c['psid'] . ' ' . $preview ) ); ?>">
						<div class="ama-inbox-avatar">
							<span><?php echo esc_html( $initials ); ?></span>
							<span class="ama-mode-dot <?php echo $is_human ? 'is-human' : 'is-ai'; ?>" title="<?php echo $is_human ? esc_attr__( 'Human Takeover', 'ai-messenger-automation' ) : esc_attr__( 'AI Active', 'ai-messenger-automation' ); ?>"></span>
						</div>
						<div class="ama-inbox-item-body">
							<div class="ama-inbox-item-top">
								<strong class="ama-inbox-name"><?php echo esc_html( $cust_name ); ?></strong>
								<span class="ama-inbox-time"><?php echo esc_html( $time_ago ); ?></span>
							</div>
							<div class="ama-inbox-preview-row">
								<div class="ama-inbox-preview"><?php echo esc_html( $preview ); ?></div>
								<?php if ( $unread_count > 0 ) : ?>
									<span class="ama-unread-badge"><?php echo esc_html( $unread_count ); ?></span>
								<?php endif; ?>
							</div>
							<div class="ama-inbox-meta">
								<span class="ama-tag tag-neutral"><?php echo esc_html( $state_lbl ); ?></span>
								<?php if ( $is_human ) : ?>
									<span class="ama-tag tag-warning"><?php esc_html_e( 'Human', 'ai-messenger-automation' ); ?></span>
								<?php else : ?>
									<span class="ama-tag tag-success"><?php esc_html_e( 'AI', 'ai-messenger-automation' ); ?></span>
								<?php endif; ?>
							</div>
						</div>
						<button type="button" class="ama-open-chat-btn sr-only" style="display:none;" data-id="<?php echo esc_attr( $c['id'] ); ?>" data-psid="<?php echo esc_attr( $c['psid'] ); ?>" data-name="<?php echo esc_attr( $cust_name ); ?>" data-takeover="<?php echo esc_attr( $c['human_takeover'] ); ?>"></button>
					</div>
				<?php endforeach; ?>
			<?php endif; ?>
		</div>

		<?php if ( $total_pages > 1 ) : ?>
			<div class="ama-inbox-pagination">
				<?php
				echo wp_kses_post( paginate_links( [
					'base'      => add_query_arg( 'paged', '%#%' ),
					'format'    => '',
					'prev_text' => '&laquo;',
					'next_text' => '&raquo;',
					'total'     => $total_pages,
					'current'   => $current_page,
				] ) );
				?>
			</div>
		<?php endif; ?>
	</div>

	<!-- Right Workspace: Active Chat Thread & Context -->
	<div class="ama-chat-workspace" id="ama-chat-inspector">
		<div class="ama-chat-ws-header">
			<div class="ama-chat-ws-user">
				<div class="ama-chat-ws-avatar" id="chat-customer-avatar">AI</div>
				<div>
					<div class="ama-chat-ws-title-row">
						<h3 id="chat-customer-name"><?php esc_html_e( 'Select a conversation', 'ai-messenger-automation' ); ?></h3>
						<span class="ama-tag tag-neutral" id="chat-state-badge" style="display: none;"></span>
					</div>
					<div class="ama-chat-ws-sub">
						<span id="chat-customer-psid" class="ama-cell-muted"></span>
					</div>
				</div>
			</div>
			<div class="ama-chat-ws-actions" style="display: none;" id="chat-controls">
				<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="ama-toggle-inbox-list-btn" title="<?php esc_attr_e( 'Hide / Unhide conversation list', 'ai-messenger-automation' ); ?>">
					<span class="dashicons dashicons-list-view"></span>
					<span class="ama-list-toggle-label"><?php esc_html_e( 'Hide List', 'ai-messenger-automation' ); ?></span>
				</button>
				<button type="button" class="ama-btn ama-btn-coral ama-btn-sm" id="btn-analyze-chat-order" title="<?php esc_attr_e( 'Preview & create order from this chat', 'ai-messenger-automation' ); ?>">
					<span class="dashicons dashicons-cart"></span>
					<span><?php esc_html_e( 'Create Order', 'ai-messenger-automation' ); ?></span>
				</button>
				<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="btn-refresh-thread" title="<?php esc_attr_e( 'Refresh messages', 'ai-messenger-automation' ); ?>">
					<span class="dashicons dashicons-update"></span>
					<span><?php esc_html_e( 'Refresh', 'ai-messenger-automation' ); ?></span>
				</button>
				<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="btn-toggle-takeover">
					<?php esc_html_e( 'Take Over Conversation', 'ai-messenger-automation' ); ?>
				</button>
			</div>
		</div>

		<!-- Customer & Order Context Strip -->
		<div class="ama-chat-context-strip" id="chat-context-strip" style="display: none;"></div>

		<!-- Scrollable Chat Body -->
		<div class="ama-chat-ws-body chat-body" id="chat-body">
			<div class="chat-placeholder">
				<div class="ama-placeholder-icon">
					<span class="dashicons dashicons-format-chat"></span>
				</div>
				<h4><?php esc_html_e( 'Your Live Messenger Inbox', 'ai-messenger-automation' ); ?></h4>
				<p><?php esc_html_e( 'Select any conversation from the left to inspect AI replies, view attachments, or take over manually.', 'ai-messenger-automation' ); ?></p>
			</div>
			<div class="chat-thread" id="chat-thread" style="display: none;"></div>
		</div>

		<!-- Composer with Quick Replies -->
		<div class="ama-chat-ws-composer" id="chat-composer" style="display: none;">
			<div class="ama-quick-replies">
				<span class="ama-qr-label"><?php esc_html_e( 'Quick Reply:', 'ai-messenger-automation' ); ?></span>
				<button type="button" class="ama-qr-chip" data-text="আসসালামু আলাইকুম! কীভাবে সাহায্য করতে পারি?"><?php esc_html_e( 'Greeting', 'ai-messenger-automation' ); ?></button>
				<button type="button" class="ama-qr-chip" data-text="অর্ডার কনফার্ম করতে আপনার নাম, ফোন নম্বর এবং ডেলিভারি ঠিকানা দিন।"><?php esc_html_e( 'Ask Address', 'ai-messenger-automation' ); ?></button>
				<button type="button" class="ama-qr-chip" data-text="ঢাকার ভেতরে ডেলিভারি চার্জ ৮০ টাকা এবং ঢাকার বাইরে ১৩০ টাকা।"><?php esc_html_e( 'Delivery Charge', 'ai-messenger-automation' ); ?></button>
				<button type="button" class="ama-qr-chip" data-text="ধন্যবাদ! আপনার অর্ডারটি কনফার্ম করা হয়েছে।"><?php esc_html_e( 'Order Confirmed', 'ai-messenger-automation' ); ?></button>
			</div>
			<form id="ama-manual-reply-form">
				<input type="hidden" id="reply-conv-id" value="">
				<input type="hidden" id="reply-psid" value="">
				<div class="ama-composer-box">
					<textarea id="reply-text" rows="2" placeholder="<?php esc_attr_e( 'Type a manual reply (Enter to send, Shift+Enter for new line)...', 'ai-messenger-automation' ); ?>"></textarea>
					<button type="submit" class="ama-btn ama-btn-coral" id="btn-send-reply">
						<span><?php esc_html_e( 'Send', 'ai-messenger-automation' ); ?></span>
						<span class="dashicons dashicons-arrow-right-alt"></span>
					</button>
				</div>
			</form>
		</div>
	</div>
</div>

<!-- Mark All Read Confirmation Popup -->
<div class="ama-modal" id="ama-mark-all-read-modal" style="display: none;">
	<div class="ama-modal-content" style="max-width: 420px; border-radius: 16px; overflow: hidden;">
		<div class="ama-modal-header" style="background: var(--ama-bg-elevated, #0a1330);">
			<h3 style="margin: 0; font-size: 16px;"><?php esc_html_e( 'Mark All Messages as Read?', 'ai-messenger-automation' ); ?></h3>
			<span class="ama-modal-close" id="ama-close-read-all-modal">&times;</span>
		</div>
		<div class="ama-modal-body">
			<p class="description" style="margin: 0 0 18px 0;">
				<?php esc_html_e( 'All unread customer messages and notification badges will be marked as read.', 'ai-messenger-automation' ); ?>
			</p>
			<div style="display: flex; justify-content: flex-end; gap: 10px;">
				<button type="button" class="ama-btn ama-btn-outline" id="btn-cancel-read-all"><?php esc_html_e( 'Cancel', 'ai-messenger-automation' ); ?></button>
				<button type="button" class="ama-btn ama-btn-coral" id="btn-confirm-mark-all-read">
					<span class="dashicons dashicons-yes"></span>
					<span><?php esc_html_e( 'Yes, Mark All Read', 'ai-messenger-automation' ); ?></span>
				</button>
			</div>
		</div>
	</div>
</div>

<!-- Create Order from Chat Preview & Confirm Modal (Modern Magic-Order Style) -->
<div class="ama-modal" id="ama-chat-order-preview-modal" style="display: none;">
	<div class="ama-modal-content ama-op-modal-content">
		<div class="ama-modal-header ama-op-modal-header">
			<div>
				<h3 style="margin: 0; font-size: 16px;">🛍️ <?php esc_html_e( 'Order Preview & Magic Link', 'ai-messenger-automation' ); ?></h3>
				<p style="margin: 2px 0 0; font-size: 12px; color: var(--ama-text-muted);"><?php esc_html_e( 'Review chat details, edit notes/price, generate a Magic Link, or confirm order.', 'ai-messenger-automation' ); ?></p>
			</div>
			<span class="ama-modal-close" id="ama-close-order-preview-modal">&times;</span>
		</div>
		<div class="ama-modal-body ama-op-modal-body">
			<form id="ama-chat-order-preview-form" class="ama-form">
				<input type="hidden" id="op-conv-id" value="">
				<input type="hidden" id="op-psid" value="">

				<!-- Section 1: Customer Details -->
				<div class="ama-op-section">
					<div class="ama-op-section-title">👤 <?php esc_html_e( '1. Customer & Delivery Details', 'ai-messenger-automation' ); ?></div>
					<div class="ama-op-grid-2">
						<div class="ama-form-group">
							<label for="op-customer-name"><strong><?php esc_html_e( 'Customer Name *', 'ai-messenger-automation' ); ?></strong></label>
							<input type="text" id="op-customer-name" required>
						</div>
						<div class="ama-form-group">
							<label for="op-customer-phone"><strong><?php esc_html_e( 'Phone Number *', 'ai-messenger-automation' ); ?></strong></label>
							<input type="text" id="op-customer-phone" required placeholder="01XXXXXXXXX">
						</div>
						<div class="ama-form-group">
							<label for="op-customer-address"><strong><?php esc_html_e( 'Delivery Address *', 'ai-messenger-automation' ); ?></strong></label>
							<input type="text" id="op-customer-address" required>
						</div>
						<div class="ama-form-group">
							<label for="op-customer-city"><strong><?php esc_html_e( 'City / District', 'ai-messenger-automation' ); ?></strong></label>
							<input type="text" id="op-customer-city" placeholder="Dhaka">
						</div>
					</div>
				</div>

				<!-- Section 2: Editable Notes (Courier & Private Staff Note) -->
				<div class="ama-op-section">
					<div class="ama-op-section-title">📝 <?php esc_html_e( '2. Notes (Editable)', 'ai-messenger-automation' ); ?></div>
					<div class="ama-op-grid-2">
						<div class="ama-form-group">
							<label for="op-courier-note"><strong>🚚 <?php esc_html_e( 'Courier Note (কুরিয়ার নোট)', 'ai-messenger-automation' ); ?></strong></label>
							<textarea id="op-courier-note" rows="2" placeholder="<?php esc_attr_e( 'Delivery instructions for courier...', 'ai-messenger-automation' ); ?>"></textarea>
						</div>
						<div class="ama-form-group">
							<label for="op-private-note" style="color: var(--ama-warning);"><strong>🔒 <?php esc_html_e( 'Private Note (Staff Only)', 'ai-messenger-automation' ); ?></strong></label>
							<textarea id="op-private-note" rows="2" placeholder="<?php esc_attr_e( 'Internal staff note from chat...', 'ai-messenger-automation' ); ?>"></textarea>
						</div>
					</div>
				</div>

				<!-- Section 3: Product & Customization -->
				<div class="ama-op-section">
					<div class="ama-op-section-title">👗 <?php esc_html_e( '3. Product & Customization', 'ai-messenger-automation' ); ?></div>
					<div class="ama-op-grid-2">
						<div class="ama-form-group">
							<label for="op-product-id"><strong><?php esc_html_e( 'Relevant Product *', 'ai-messenger-automation' ); ?></strong></label>
							<select id="op-product-id" required></select>
						</div>
						<div class="ama-form-group">
							<label for="op-quantity"><strong><?php esc_html_e( 'Quantity', 'ai-messenger-automation' ); ?></strong></label>
							<input type="number" id="op-quantity" min="1" value="1">
						</div>
						<div class="ama-form-group">
							<label for="op-baby-age"><strong><?php esc_html_e( 'Baby Age / Size', 'ai-messenger-automation' ); ?></strong></label>
							<input type="text" id="op-baby-age" placeholder="e.g. 3 বছর">
						</div>
						<div class="ama-form-group">
							<label for="op-customer-color"><strong><?php esc_html_e( 'Customer Chosen Color', 'ai-messenger-automation' ); ?></strong></label>
							<input type="text" id="op-customer-color" placeholder="e.g. সাদা জামা, কালো প্যান্ট">
						</div>
					</div>
					<div class="ama-form-group" style="margin-top: 8px;">
						<label for="op-product-comments"><strong><?php esc_html_e( 'Product Comments (Body Size / Measurements)', 'ai-messenger-automation' ); ?></strong></label>
						<textarea id="op-product-comments" rows="2" placeholder="<?php esc_attr_e( 'Body size, length, chest or tailoring notes...', 'ai-messenger-automation' ); ?>"></textarea>
					</div>
					<div class="ama-op-ref-wrap" id="op-design-image-wrap" style="display: none;">
						<img id="op-design-image-thumb" src="" alt="Reference" class="ama-op-ref-thumb">
						<div style="flex:1; min-width:0;">
							<label for="op-design-image" style="font-size:12px;"><strong>🖼️ <?php esc_html_e( 'Customer Reference Image URL', 'ai-messenger-automation' ); ?></strong></label>
							<input type="url" id="op-design-image" placeholder="https://...">
						</div>
					</div>
				</div>

				<!-- Pricing Summary Bar -->
				<div class="ama-op-pricing-bar">
					<div class="ama-op-pricing-inputs">
						<label><?php esc_html_e( 'Unit Price (৳)', 'ai-messenger-automation' ); ?>
							<input type="number" id="op-unit-price" step="1" min="0">
						</label>
						<label><?php esc_html_e( 'Delivery (৳)', 'ai-messenger-automation' ); ?>
							<input type="number" id="op-shipping-cost" step="1" min="0">
						</label>
					</div>
					<div class="ama-op-total-box">
						<span><?php esc_html_e( 'Grand Total:', 'ai-messenger-automation' ); ?></span>
						<strong id="op-grand-total">৳0</strong>
					</div>
				</div>

				<!-- Magic Link Result Box -->
				<div id="op-magic-link-result" class="ama-op-magic-box" style="display: none;">
					<input type="text" id="op-magic-link-url" readonly>
					<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="btn-copy-op-magic-link">📋 <?php esc_html_e( 'Copy Link', 'ai-messenger-automation' ); ?></button>
				</div>

				<div class="ama-op-footer">
					<button type="button" class="ama-btn ama-btn-outline" id="btn-cancel-order-preview"><?php esc_html_e( 'Cancel', 'ai-messenger-automation' ); ?></button>
					<button type="button" class="ama-btn ama-btn-outline" id="btn-generate-chat-magic-link">
						<span>🔗 <?php esc_html_e( 'Generate Magic Link', 'ai-messenger-automation' ); ?></span>
					</button>
					<button type="submit" class="ama-btn ama-btn-coral" id="btn-confirm-chat-order">
						<span class="dashicons dashicons-yes-alt"></span>
						<span><?php esc_html_e( 'Confirm & Create Order', 'ai-messenger-automation' ); ?></span>
					</button>
				</div>
			</form>
		</div>
	</div>
</div>

<?php AMA_Admin::render_shell_end(); ?>

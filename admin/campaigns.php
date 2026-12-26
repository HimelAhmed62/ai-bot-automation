<?php
/**
 * Admin Follow-up, Promotional & Custom Broadcast View.
 * Targets customers who have NOT placed an order yet (automatically excluding ordered customers).
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.Security.NonceVerification.Recommended -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


global $wpdb;

$table_conv   = $wpdb->prefix . 'ama_conversations';
$table_drafts = $wpdb->prefix . 'ama_order_drafts';
$table_msg    = $wpdb->prefix . 'ama_messages';

$today     = current_time( 'Y-m-d' );
$yesterday = gmdate( 'Y-m-d', strtotime( '-1 day', strtotime( $today ) ) );

// Audience filter params
$aud_mode = sanitize_key( $_GET['aud_mode'] ?? 'today' );
if ( ! in_array( $aud_mode, [ 'today', 'yesterday', '3d', '7d', '30d', 'all', 'custom' ], true ) ) {
	$aud_mode = 'today';
}
$aud_from = sanitize_text_field( wp_unslash( $_GET['aud_from'] ?? '' ) );
$aud_to   = sanitize_text_field( wp_unslash( $_GET['aud_to'] ?? '' ) );
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $aud_from ) ) {
	$aud_from = '';
}
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $aud_to ) ) {
	$aud_to = '';
}

$filter_from = '';
$filter_to   = '';
if ( 'today' === $aud_mode ) {
	$filter_from = $today;
	$filter_to   = $today;
} elseif ( 'yesterday' === $aud_mode ) {
	$filter_from = $yesterday;
	$filter_to   = $yesterday;
} elseif ( '3d' === $aud_mode ) {
	$filter_from = gmdate( 'Y-m-d', strtotime( '-2 days', strtotime( $today ) ) );
	$filter_to   = $today;
} elseif ( '7d' === $aud_mode ) {
	$filter_from = gmdate( 'Y-m-d', strtotime( '-6 days', strtotime( $today ) ) );
	$filter_to   = $today;
} elseif ( '30d' === $aud_mode ) {
	$filter_from = gmdate( 'Y-m-d', strtotime( '-29 days', strtotime( $today ) ) );
	$filter_to   = $today;
} elseif ( 'custom' === $aud_mode ) {
	$filter_from = $aud_from ?: $today;
	$filter_to   = $aud_to ?: $filter_from;
}

// Fetch contacts & exclude ordered customers
$total_customers = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_conv}" );
$ordered_psids   = $wpdb->get_col(
	"SELECT DISTINCT psid FROM {$table_drafts} WHERE status IN ('placed', 'manual_extracted') OR wc_order_id IS NOT NULL"
) ?: [];

$non_ordered_rows = $wpdb->get_results(
	"SELECT id, psid, customer_name, current_state, last_message_at, updated_at
	 FROM {$table_conv}
	 ORDER BY COALESCE(last_message_at, updated_at) DESC",
	ARRAY_A
) ?: [];

$all_non_ordered      = [];
$filtered_non_ordered = [];
foreach ( $non_ordered_rows as $r ) {
	if ( in_array( $r['psid'], $ordered_psids, true ) ) {
		continue;
	}
	$all_non_ordered[] = $r;
	$conv_date = substr( (string) ( $r['last_message_at'] ?: $r['updated_at'] ), 0, 10 );
	$in_range  = true;
	if ( $filter_from && $conv_date < $filter_from ) {
		$in_range = false;
	}
	if ( $filter_to && $conv_date > $filter_to ) {
		$in_range = false;
	}
	if ( $in_range ) {
		$filtered_non_ordered[] = $r;
	}
}

$non_ordered_count = count( $all_non_ordered );
$filtered_count    = count( $filtered_non_ordered );
$ordered_count     = max( 0, $total_customers - $non_ordered_count );

// 20-per-page pagination for Non-Ordered Customers
$per_page    = 20;
$total_pages = max( 1, (int) ceil( $filtered_count / $per_page ) );
$paged       = max( 1, min( $total_pages, absint( $_GET['paged'] ?? 1 ) ) );
$offset      = ( $paged - 1 ) * $per_page;
$page_rows   = array_slice( $filtered_non_ordered, $offset, $per_page );

// Sent Broadcast History Filter (Date-wise counts ONLY — no repetitive message dump)
$sent_mode = sanitize_key( $_GET['sent_mode'] ?? 'today' );
if ( ! in_array( $sent_mode, [ 'today', 'yesterday', '7d', '30d', 'all', 'custom' ], true ) ) {
	$sent_mode = 'today';
}
$sent_custom_date = sanitize_text_field( wp_unslash( $_GET['sent_date'] ?? '' ) );
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $sent_custom_date ) ) {
	$sent_custom_date = '';
}

$sent_where = "direction = 'outgoing' AND metadata_json LIKE %s";
$sent_args  = [ '%"broadcast_campaign"%' ];
if ( 'today' === $sent_mode ) {
	$sent_where .= ' AND DATE(created_at) = %s';
	$sent_args[] = $today;
} elseif ( 'yesterday' === $sent_mode ) {
	$sent_where .= ' AND DATE(created_at) = %s';
	$sent_args[] = $yesterday;
} elseif ( '7d' === $sent_mode ) {
	$sent_where .= ' AND created_at >= %s';
	$sent_args[] = gmdate( 'Y-m-d', strtotime( '-6 days', strtotime( $today ) ) ) . ' 00:00:00';
} elseif ( '30d' === $sent_mode ) {
	$sent_where .= ' AND created_at >= %s';
	$sent_args[] = gmdate( 'Y-m-d', strtotime( '-29 days', strtotime( $today ) ) ) . ' 00:00:00';
} elseif ( 'custom' === $sent_mode && $sent_custom_date ) {
	$sent_where .= ' AND DATE(created_at) = %s';
	$sent_args[] = $sent_custom_date;
}

// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$sent_summary_rows = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT DATE(created_at) AS sent_day,
			COUNT(*) AS total_sent,
			COUNT(DISTINCT psid) AS unique_customers,
			SUM(CASE WHEN metadata_json LIKE %s THEN 1 ELSE 0 END) AS followup_cnt,
			SUM(CASE WHEN metadata_json LIKE %s THEN 1 ELSE 0 END) AS promo_cnt,
			SUM(CASE WHEN metadata_json LIKE %s THEN 1 ELSE 0 END) AS custom_cnt
		 FROM {$table_msg}
		 WHERE {$sent_where}
		 GROUP BY DATE(created_at)
		 ORDER BY sent_day DESC",
		array_merge( [ '%"followup"%', '%"promo"%', '%"custom"%' ], $sent_args )
	),
	ARRAY_A
) ?: [];

$sent_total_all_time = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT COUNT(*) FROM {$table_msg} WHERE direction = 'outgoing' AND metadata_json LIKE %s",
		'%"broadcast_campaign"%'
	)
);
$sent_total_filtered = 0;
foreach ( $sent_summary_rows as $sr ) {
	$sent_total_filtered += (int) $sr['total_sent'];
}

$base_url = admin_url( 'admin.php?page=ama-campaigns' );

AMA_Admin::render_shell_start(
	'campaigns',
	__( 'Follow-up & Broadcast', 'ai-messenger-automation' ),
	__( 'Send date-targeted follow-up, promotional, or custom messages to non-ordered customers.', 'ai-messenger-automation' )
);
?>

<!-- Audience & Delivery KPI Summary -->
<div class="dd-kpi-grid" style="margin-bottom: 4px;">
	<div class="dd-kpi-card">
		<div class="dd-kpi-top">
			<span class="dd-kpi-title-wrap">
				<span class="dashicons dashicons-groups" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Target Audience', 'ai-messenger-automation' ); ?></span>
			</span>
		</div>
		<div class="dd-kpi-bottom">
			<span class="dd-kpi-value"><?php echo esc_html( number_format_i18n( $filtered_count ) ); ?></span>
			<span class="dd-kpi-badge is-info"><?php esc_html_e( 'matched', 'ai-messenger-automation' ); ?></span>
		</div>
		<div class="dd-kpi-sub">
			<?php
			/* translators: %d: Total non-ordered contacts count. */
			printf( esc_html__( 'Out of %d total non-ordered contacts', 'ai-messenger-automation' ), absint( $non_ordered_count ) );
			?>
		</div>
	</div>

	<div class="dd-kpi-card is-cyan">
		<div class="dd-kpi-top">
			<span class="dd-kpi-title-wrap">
				<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Excluded (Ordered)', 'ai-messenger-automation' ); ?></span>
			</span>
		</div>
		<div class="dd-kpi-bottom">
			<span class="dd-kpi-value"><?php echo esc_html( number_format_i18n( $ordered_count ) ); ?></span>
			<span class="dd-kpi-badge is-up"><?php esc_html_e( 'safe', 'ai-messenger-automation' ); ?></span>
		</div>
		<div class="dd-kpi-sub"><?php esc_html_e( 'AI & manual orders auto-excluded', 'ai-messenger-automation' ); ?></div>
	</div>

	<div class="dd-kpi-card is-green">
		<div class="dd-kpi-top">
			<span class="dd-kpi-title-wrap">
				<span class="dashicons dashicons-megaphone" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Messages Sent', 'ai-messenger-automation' ); ?></span>
			</span>
		</div>
		<div class="dd-kpi-bottom">
			<span class="dd-kpi-value"><?php echo esc_html( number_format_i18n( $sent_total_filtered ) ); ?></span>
			<span class="dd-kpi-badge is-up"><?php esc_html_e( 'delivered', 'ai-messenger-automation' ); ?></span>
		</div>
		<div class="dd-kpi-sub">
			<?php
			/* translators: %d: Total all-time broadcast messages sent. */
			printf( esc_html__( 'All-time broadcast sent: %d', 'ai-messenger-automation' ), absint( $sent_total_all_time ) );
			?>
		</div>
	</div>

	<div class="dd-kpi-card is-amber">
		<div class="dd-kpi-top">
			<span class="dd-kpi-title-wrap">
				<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Total Contacts', 'ai-messenger-automation' ); ?></span>
			</span>
		</div>
		<div class="dd-kpi-bottom">
			<span class="dd-kpi-value"><?php echo esc_html( number_format_i18n( $total_customers ) ); ?></span>
		</div>
		<div class="dd-kpi-sub"><?php esc_html_e( 'All synced Messenger threads', 'ai-messenger-automation' ); ?></div>
	</div>
</div>

<!-- Broadcast Composer -->
<div class="ama-card">
	<div class="ama-card-header">
		<h2>
			<span class="dashicons dashicons-megaphone" style="color: var(--ama-primary);"></span>
			<?php esc_html_e( 'Send Follow-up / Promotional Message', 'ai-messenger-automation' ); ?>
		</h2>
		<div class="ama-filter-pills" id="ama-campaign-type-pills" style="margin-top: 0;">
			<button type="button" class="ama-pill active ama-campaign-preset" data-type="followup" data-msg="আসসালামু আলাইকুম! আমাদের বাচ্চাদের ড্রেস কালেকশন থেকে আপনার পছন্দের ড্রেসটি কি এখনো অর্ডার করতে চান? অর্ডার করতে চাইলে বা সাইজ/কালার জানতে রিপ্লাই দিন, আমরা সাহায্য করছি! 😊">
				<?php esc_html_e( 'Follow-up Message', 'ai-messenger-automation' ); ?>
			</button>
			<button type="button" class="ama-pill ama-campaign-preset" data-type="promo" data-msg="🎉 আমাদের নতুন কালেকশন চলে এসেছে! প্রিমিয়াম কোয়ালিটির বাচ্চাদের Co-ords Set ও Skirt Set এখন সীমিত স্টকে পাওয়া যাচ্ছে। পছন্দের ড্রেসটি বুক করতে এখনই মেসেজ দিন!">
				<?php esc_html_e( 'Promotional Message', 'ai-messenger-automation' ); ?>
			</button>
			<button type="button" class="ama-pill ama-campaign-preset" data-type="custom" data-msg="">
				<?php esc_html_e( 'Custom Message', 'ai-messenger-automation' ); ?>
			</button>
		</div>
	</div>
	<div class="ama-card-body">
		<form id="ama-broadcast-form" class="ama-form">
			<input type="hidden" id="broadcast_type" name="campaign_type" value="followup">
			<div class="ama-form-group">
				<label for="broadcast_message"><strong><?php esc_html_e( 'Message Content', 'ai-messenger-automation' ); ?></strong></label>
				<textarea id="broadcast_message" name="message" rows="4" required placeholder="<?php esc_attr_e( 'Write your follow-up, promotional, or custom message...', 'ai-messenger-automation' ); ?>">আসসালামু আলাইকুম! আমাদের বাচ্চাদের ড্রেস কালেকশন থেকে আপনার পছন্দের ড্রেসটি কি এখনো অর্ডার করতে চান? অর্ডার করতে চাইলে বা সাইজ/কালার জানতে রিপ্লাই দিন, আমরা সাহায্য করছি! 😊</textarea>
				<p class="description">
					<?php
					/* translators: %d: Matching non-ordered customers count. */
					printf( esc_html__( 'Currently %d non-ordered customer(s) match the selected audience filter below. Ordered customers are always excluded automatically.', 'ai-messenger-automation' ), absint( $filtered_count ) );
					?>
				</p>
			</div>

			<div class="ama-form-actions ama-buttons-row">
				<button type="button" class="ama-btn ama-btn-coral" id="btn-open-broadcast-modal" <?php echo $non_ordered_count === 0 ? 'disabled' : ''; ?>>
					<span class="dashicons dashicons-controls-play"></span>
					<span>
						<?php
						/* translators: %d: Matching recipients count. */
						printf( esc_html__( 'Select Dates & Send (%d)', 'ai-messenger-automation' ), absint( $filtered_count ) );
						?>
					</span>
				</button>
				<span class="spinner" id="broadcast-spinner"></span>
			</div>
			<div id="ama-broadcast-result" style="display: none; margin-top: 14px;"></div>
		</form>
	</div>
</div>

<!-- Sent Broadcast Delivery Stats (Grouped by Date — Clean Numbers Only) -->
<div class="ama-panel" id="ama-sent-report">
	<div class="ama-panel-header">
		<div>
			<h2 class="ama-panel-title">
				<span class="dashicons dashicons-chart-bar" style="color: var(--dd-cyan);"></span>
				<?php esc_html_e( 'Sent Broadcast Report (By Date)', 'ai-messenger-automation' ); ?>
			</h2>
			<p class="ama-panel-sub"><?php esc_html_e( 'See exactly how many customers received a broadcast on each date without repeating full message texts.', 'ai-messenger-automation' ); ?></p>
		</div>
		<span class="dd-kpi-badge is-up" style="font-size: 12px; padding: 6px 12px;">
			<?php
			/* translators: %d: Total sent broadcast messages in selected period. */
			printf( esc_html__( 'Total Sent: %d', 'ai-messenger-automation' ), absint( $sent_total_filtered ) );
			?>
		</span>
	</div>

	<div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
		<div class="ama-filter-pills" style="margin-top: 0;">
			<?php
			$sent_tabs = [
				'today'     => __( 'Today', 'ai-messenger-automation' ),
				'yesterday' => __( 'Yesterday', 'ai-messenger-automation' ),
				'7d'        => __( 'Last 7 Days', 'ai-messenger-automation' ),
				'30d'       => __( 'Last 30 Days', 'ai-messenger-automation' ),
				'all'       => __( 'All Time', 'ai-messenger-automation' ),
			];
			foreach ( $sent_tabs as $k => $lbl ) :
				$url = add_query_arg( [ 'sent_mode' => $k, 'sent_date' => '' ], $base_url );
				?>
				<a href="<?php echo esc_url( $url ); ?>" class="ama-pill <?php echo ( $sent_mode === $k ) ? 'active' : ''; ?>" style="text-decoration: none;">
					<?php echo esc_html( $lbl ); ?>
				</a>
			<?php endforeach; ?>
		</div>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
			<input type="hidden" name="page" value="ama-campaigns">
			<input type="hidden" name="sent_mode" value="custom">
			<input type="hidden" name="aud_mode" value="<?php echo esc_attr( $aud_mode ); ?>">
			<input type="date" name="sent_date" value="<?php echo esc_attr( $sent_custom_date ?: $today ); ?>" style="height: 34px; padding: 0 10px;">
			<button type="submit" class="ama-btn ama-btn-outline ama-btn-sm"><?php esc_html_e( 'Check Date', 'ai-messenger-automation' ); ?></button>
		</form>
	</div>

	<div class="ama-table-wrap">
		<?php if ( empty( $sent_summary_rows ) ) : ?>
			<div class="ama-empty-state" style="padding: 26px 16px;">
				<span class="dashicons dashicons-email-alt"></span>
				<p><?php esc_html_e( 'No broadcast messages recorded for this date filter yet.', 'ai-messenger-automation' ); ?></p>
			</div>
		<?php else : ?>
			<table class="ama-modern-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'ai-messenger-automation' ); ?></th>
						<th><?php esc_html_e( 'Total Sent', 'ai-messenger-automation' ); ?></th>
						<th><?php esc_html_e( 'Unique Customers', 'ai-messenger-automation' ); ?></th>
						<th><?php esc_html_e( 'Follow-up', 'ai-messenger-automation' ); ?></th>
						<th><?php esc_html_e( 'Promo', 'ai-messenger-automation' ); ?></th>
						<th><?php esc_html_e( 'Custom', 'ai-messenger-automation' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $sent_summary_rows as $sr ) : ?>
						<tr>
							<td>
								<div class="ama-cell-strong"><?php echo esc_html( wp_date( 'M j, Y', strtotime( $sr['sent_day'] ) ) ); ?></div>
								<div class="ama-cell-muted"><?php echo esc_html( $sr['sent_day'] ); ?></div>
							</td>
							<td><span class="ama-tag tag-success"><?php echo esc_html( number_format_i18n( (int) $sr['total_sent'] ) ); ?> <?php esc_html_e( 'sent', 'ai-messenger-automation' ); ?></span></td>
							<td class="ama-cell-strong"><?php echo esc_html( number_format_i18n( (int) $sr['unique_customers'] ) ); ?></td>
							<td><?php echo esc_html( (int) $sr['followup_cnt'] ); ?></td>
							<td><?php echo esc_html( (int) $sr['promo_cnt'] ); ?></td>
							<td><?php echo esc_html( (int) $sr['custom_cnt'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
</div>

<!-- Date Selection Popup Modal for Broadcast -->
<div class="ama-modal" id="ama-broadcast-date-modal" style="display: none;">
	<div class="ama-modal-content" style="max-width: 480px;">
		<div class="ama-modal-header">
			<h3 style="margin: 0; font-size: 16px;"><?php esc_html_e( 'Select Message Date to Send', 'ai-messenger-automation' ); ?></h3>
			<span class="ama-modal-close" id="ama-close-broadcast-modal">&times;</span>
		</div>
		<div class="ama-modal-body">
			<!-- Step 1: Date Selection -->
			<div id="ama-broadcast-step-1">
				<p class="description" style="margin-top: 0;">
					<?php esc_html_e( 'Choose whether to send to all non-ordered customers or only those who messaged on a specific date / date range.', 'ai-messenger-automation' ); ?>
				</p>

				<div class="ama-form-group" style="margin-bottom: 14px;">
					<div class="ama-filter-pills" id="ama-broadcast-date-presets">
						<button type="button" class="ama-pill active ama-date-preset" data-mode="all"><?php esc_html_e( 'All Dates', 'ai-messenger-automation' ); ?></button>
						<button type="button" class="ama-pill ama-date-preset" data-mode="today"><?php esc_html_e( 'Today', 'ai-messenger-automation' ); ?></button>
						<button type="button" class="ama-pill ama-date-preset" data-mode="yesterday"><?php esc_html_e( 'Yesterday', 'ai-messenger-automation' ); ?></button>
						<button type="button" class="ama-pill ama-date-preset" data-mode="custom"><?php esc_html_e( 'Custom Date', 'ai-messenger-automation' ); ?></button>
					</div>
				</div>

				<div id="ama-broadcast-custom-dates" class="ama-date-range-card" style="display: none;">
					<div class="ama-date-quick-chips">
						<button type="button" class="ama-date-quick-chip" data-days="3"><?php esc_html_e( 'Last 3 Days', 'ai-messenger-automation' ); ?></button>
						<button type="button" class="ama-date-quick-chip" data-days="7"><?php esc_html_e( 'Last 7 Days', 'ai-messenger-automation' ); ?></button>
						<button type="button" class="ama-date-quick-chip" data-days="30"><?php esc_html_e( 'Last 30 Days', 'ai-messenger-automation' ); ?></button>
					</div>
					<div class="ama-date-inputs-row">
						<div class="ama-date-field">
							<label for="broadcast_date_from"><?php esc_html_e( 'From Date', 'ai-messenger-automation' ); ?></label>
							<div class="ama-date-input-wrap">
								<span class="dashicons dashicons-calendar-alt"></span>
								<input type="date" id="broadcast_date_from" value="<?php echo esc_attr( $filter_from ?: $today ); ?>">
							</div>
						</div>
						<div class="ama-date-arrow">&rarr;</div>
						<div class="ama-date-field">
							<label for="broadcast_date_to"><?php esc_html_e( 'To Date', 'ai-messenger-automation' ); ?></label>
							<div class="ama-date-input-wrap">
								<span class="dashicons dashicons-calendar-alt"></span>
								<input type="date" id="broadcast_date_to" value="<?php echo esc_attr( $filter_to ?: $today ); ?>">
							</div>
						</div>
					</div>
				</div>

				<div class="ama-alert-strip is-healthy" style="margin-bottom: 16px;">
					<span id="ama-broadcast-target-summary">
						<?php
						/* translators: %d: Matching non-ordered recipients count. */
						printf( esc_html__( 'Recipients matching selection: %d non-ordered customer(s)', 'ai-messenger-automation' ), absint( $filtered_count ) );
						?>
					</span>
				</div>

				<div style="display: flex; justify-content: flex-end; gap: 10px;">
					<button type="button" class="ama-btn ama-btn-outline" id="btn-cancel-broadcast-modal"><?php esc_html_e( 'Cancel', 'ai-messenger-automation' ); ?></button>
					<button type="button" class="ama-btn ama-btn-coral" id="btn-broadcast-next-step">
						<span><?php esc_html_e( 'Continue', 'ai-messenger-automation' ); ?></span> &rarr;
					</button>
				</div>
			</div>

			<!-- Step 2: Final Confirmation -->
			<div id="ama-broadcast-step-2" style="display: none;">
				<div class="ama-alert-strip is-warning" style="margin-bottom: 14px;">
					<strong><?php esc_html_e( 'Final Confirmation:', 'ai-messenger-automation' ); ?></strong>
					<span><?php esc_html_e( 'Please review before sending. Messages will be delivered immediately on Facebook Messenger.', 'ai-messenger-automation' ); ?></span>
				</div>

				<div class="ama-date-range-card" style="margin-bottom: 16px;">
					<div style="font-size: 12.5px; margin-bottom: 6px;">
						<strong><?php esc_html_e( 'Target Date:', 'ai-messenger-automation' ); ?></strong>
						<span id="ama-confirm-date-label"></span>
					</div>
					<div style="font-size: 12.5px; margin-bottom: 8px;">
						<strong><?php esc_html_e( 'Recipients:', 'ai-messenger-automation' ); ?></strong>
						<span id="ama-confirm-count-label" style="color: var(--dd-primary); font-weight: 700;"></span>
					</div>
					<div style="font-size: 12px; background: var(--ama-bg-elevated, #0a1330); border: 1px solid var(--ama-border); border-radius: 8px; padding: 10px; color: var(--ama-text-soft, #aeb9e1); white-space: pre-wrap;" id="ama-confirm-msg-preview"></div>
				</div>

				<div style="display: flex; justify-content: flex-end; gap: 10px;">
					<button type="button" class="ama-btn ama-btn-outline" id="btn-broadcast-back">&larr; <?php esc_html_e( 'Back', 'ai-messenger-automation' ); ?></button>
					<button type="button" class="ama-btn ama-btn-coral" id="btn-confirm-send-broadcast">
						<span class="dashicons dashicons-yes"></span>
						<span><?php esc_html_e( 'Yes, Send Now', 'ai-messenger-automation' ); ?></span>
					</button>
				</div>
			</div>
		</div>
	</div>
</div>

<!-- Non-Ordered Customers List (Date Filtered + 20 Per Page Pagination) -->
<div class="ama-panel" id="ama-non-ordered-list">
	<div class="ama-panel-header">
		<div>
			<h2 class="ama-panel-title"><?php esc_html_e( 'Non-Ordered Customers List', 'ai-messenger-automation' ); ?></h2>
			<p class="ama-panel-sub">
				<?php
				if ( $filtered_count > 0 ) {
					printf(
						/* translators: 1: Start item index, 2: End item index, 3: Total filtered customers. */
						esc_html__( 'Showing %1$d–%2$d of %3$d customer(s) (20 per page)', 'ai-messenger-automation' ),
						absint( $offset + 1 ),
						absint( min( $offset + $per_page, $filtered_count ) ),
						absint( $filtered_count )
					);
				} else {
					esc_html_e( 'No customers match this date range.', 'ai-messenger-automation' );
				}
				?>
			</p>
		</div>
	</div>

	<!-- Audience Date Filter Bar -->
	<div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 16px;">
		<div class="ama-filter-pills" style="margin-top: 0;">
			<?php
			$aud_tabs = [
				'today'     => __( 'Today', 'ai-messenger-automation' ),
				'yesterday' => __( 'Yesterday', 'ai-messenger-automation' ),
				'3d'        => __( 'Last 3 Days', 'ai-messenger-automation' ),
				'7d'        => __( 'Last 7 Days', 'ai-messenger-automation' ),
				'30d'       => __( 'Last 30 Days', 'ai-messenger-automation' ),
				'all'       => __( 'All Dates', 'ai-messenger-automation' ),
			];
			foreach ( $aud_tabs as $k => $lbl ) :
				$url = add_query_arg( [ 'aud_mode' => $k, 'aud_from' => '', 'aud_to' => '', 'paged' => 1, 'sent_mode' => $sent_mode, 'sent_date' => $sent_custom_date ], $base_url );
				?>
				<a href="<?php echo esc_url( $url ); ?>" class="ama-pill <?php echo ( $aud_mode === $k ) ? 'active' : ''; ?>" style="text-decoration: none;">
					<?php echo esc_html( $lbl ); ?>
				</a>
			<?php endforeach; ?>
		</div>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
			<input type="hidden" name="page" value="ama-campaigns">
			<input type="hidden" name="aud_mode" value="custom">
			<input type="hidden" name="sent_mode" value="<?php echo esc_attr( $sent_mode ); ?>">
			<input type="hidden" name="sent_date" value="<?php echo esc_attr( $sent_custom_date ); ?>">
			<input type="date" name="aud_from" value="<?php echo esc_attr( $filter_from ?: $today ); ?>" style="height: 34px; padding: 0 10px;">
			<span class="ama-cell-muted">&rarr;</span>
			<input type="date" name="aud_to" value="<?php echo esc_attr( $filter_to ?: $today ); ?>" style="height: 34px; padding: 0 10px;">
			<button type="submit" class="ama-btn ama-btn-outline ama-btn-sm"><?php esc_html_e( 'Filter', 'ai-messenger-automation' ); ?></button>
		</form>
	</div>

	<div class="ama-table-wrap">
		<?php if ( empty( $page_rows ) ) : ?>
			<div class="ama-empty-state">
				<span class="dashicons dashicons-yes-alt"></span>
				<p><?php esc_html_e( 'No non-ordered customers found for this filter.', 'ai-messenger-automation' ); ?></p>
			</div>
		<?php else : ?>
			<table class="ama-modern-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Customer', 'ai-messenger-automation' ); ?></th>
						<th><?php esc_html_e( 'Stage', 'ai-messenger-automation' ); ?></th>
						<th><?php esc_html_e( 'Last Active', 'ai-messenger-automation' ); ?></th>
						<th style="text-align: right;"><?php esc_html_e( 'Action', 'ai-messenger-automation' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $page_rows as $c ) :
						$conv_date = substr( (string) ( $c['last_message_at'] ?: $c['updated_at'] ), 0, 10 );
						?>
						<tr class="ama-non-ordered-row" data-date="<?php echo esc_attr( $conv_date ); ?>">
							<td>
								<div class="ama-cell-strong"><?php echo esc_html( $c['customer_name'] ?: __( 'Guest Customer', 'ai-messenger-automation' ) ); ?></div>
								<div class="ama-cell-muted"><?php echo esc_html( $c['psid'] ); ?></div>
							</td>
							<td><span class="ama-tag tag-neutral"><?php echo esc_html( ucwords( strtolower( str_replace( '_', ' ', (string) $c['current_state'] ) ) ) ); ?></span></td>
							<td>
								<div class="ama-cell-muted"><?php echo esc_html( human_time_diff( strtotime( $c['last_message_at'] ?: $c['updated_at'] ), current_time( 'timestamp' ) ) . ' ago' ); ?></div>
								<div class="ama-cell-muted" style="font-size: 11px;"><?php echo esc_html( $conv_date ); ?></div>
							</td>
							<td style="text-align: right;">
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-conversations&open_conv=' . $c['id'] ) ); ?>" class="ama-btn ama-btn-outline ama-btn-xs">
									<?php esc_html_e( 'Open Chat', 'ai-messenger-automation' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding-top: 16px; border-top: 1px solid var(--dd-border-soft); margin-top: 12px;">
					<span class="ama-cell-muted">
						<?php
						/* translators: 1: Current page number, 2: Total pages count. */
						printf( esc_html__( 'Page %1$d of %2$d', 'ai-messenger-automation' ), absint( $paged ), absint( $total_pages ) );
						?>
					</span>
					<div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
						<?php if ( $paged > 1 ) : ?>
							<a class="ama-btn ama-btn-outline ama-btn-xs" href="<?php echo esc_url( add_query_arg( [ 'aud_mode' => $aud_mode, 'aud_from' => $aud_from, 'aud_to' => $aud_to, 'sent_mode' => $sent_mode, 'sent_date' => $sent_custom_date, 'paged' => $paged - 1 ], $base_url ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'ai-messenger-automation' ); ?></a>
						<?php endif; ?>
						<?php
						$start_p = max( 1, $paged - 2 );
						$end_p   = min( $total_pages, $paged + 2 );
						for ( $p = $start_p; $p <= $end_p; $p++ ) :
							$p_url = add_query_arg( [ 'aud_mode' => $aud_mode, 'aud_from' => $aud_from, 'aud_to' => $aud_to, 'sent_mode' => $sent_mode, 'sent_date' => $sent_custom_date, 'paged' => $p ], $base_url );
							?>
							<a class="ama-btn ama-btn-xs <?php echo ( $p === $paged ) ? 'ama-btn-coral' : 'ama-btn-outline'; ?>" href="<?php echo esc_url( $p_url ); ?>"><?php echo esc_html( $p ); ?></a>
						<?php endfor; ?>
						<?php if ( $paged < $total_pages ) : ?>
							<a class="ama-btn ama-btn-outline ama-btn-xs" href="<?php echo esc_url( add_query_arg( [ 'aud_mode' => $aud_mode, 'aud_from' => $aud_from, 'aud_to' => $aud_to, 'sent_mode' => $sent_mode, 'sent_date' => $sent_custom_date, 'paged' => $paged + 1 ], $base_url ) ); ?>"><?php esc_html_e( 'Next', 'ai-messenger-automation' ); ?> &rarr;</a>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div>

<?php AMA_Admin::render_shell_end(); ?>

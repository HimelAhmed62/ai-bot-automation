<?php
/**
 * Admin Logs View (20 per page + Day-wise & Calendar Filter).
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


$today     = current_time( 'Y-m-d' );
$yesterday = gmdate( 'Y-m-d', strtotime( '-1 day', strtotime( $today ) ) );

$category_filter = sanitize_key( $_GET['category'] ?? '' );
$level_filter    = sanitize_key( $_GET['level'] ?? '' );
$search          = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
$day_filter      = sanitize_key( $_GET['day'] ?? 'today' );
$date_from       = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) );
$date_to         = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) );
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) ) {
	$date_from = '';
}
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) ) {
	$date_to = '';
}

$query_from = $date_from;
$query_to   = $date_to;
if ( 'today' === $day_filter ) {
	$query_from = $today;
	$query_to   = $today;
} elseif ( 'yesterday' === $day_filter ) {
	$query_from = $yesterday;
	$query_to   = $yesterday;
} elseif ( '7d' === $day_filter ) {
	$query_from = gmdate( 'Y-m-d', strtotime( '-6 days', strtotime( $today ) ) );
	$query_to   = $today;
} elseif ( '30d' === $day_filter ) {
	$query_from = gmdate( 'Y-m-d', strtotime( '-29 days', strtotime( $today ) ) );
	$query_to   = $today;
}

$per_page     = 20;
$current_page = max( 1, absint( $_GET['paged'] ?? 1 ) );

$log_data = AMA_Logger::get_logs( [
	'category'  => $category_filter,
	'level'     => $level_filter,
	'search'    => $search,
	'date_from' => $query_from,
	'date_to'   => $query_to,
	'page'      => $current_page,
	'per_page'  => $per_page,
] );

$logs        = $log_data['items'];
$total_rows  = (int) $log_data['total'];
$total_pages = max( 1, (int) ceil( $total_rows / $per_page ) );
$offset      = ( $current_page - 1 ) * $per_page;
$logs_base   = admin_url( 'admin.php?page=ama-logs' );

ob_start();
AMA_Admin::render_auto_reply_toggle();
?>
<button type="button" class="ama-btn ama-btn-outline" id="btn-clear-logs">
	<span class="dashicons dashicons-trash"></span> <?php esc_html_e( 'Clear Logs', 'ai-messenger-automation' ); ?>
</button>
<?php
$topbar_actions = ob_get_clean();

AMA_Admin::render_shell_start(
	'logs',
	__( 'System Logs & Diagnostics', 'ai-messenger-automation' ),
	__( 'Monitor Facebook API calls, AI completions, order creations, and webhook events (20 per page).', 'ai-messenger-automation' ),
	$topbar_actions
);
?>

<!-- Filter Bar (Day-wise + Calendar + Category + Level + Search) -->
<div class="ama-card ama-filter-card" style="margin-bottom: 16px;">
	<div class="ama-card-body">
		<div class="ama-filter-pills" style="margin-top: 0; margin-bottom: 14px;">
			<?php
			$day_tabs = [
				'today'     => __( 'Today', 'ai-messenger-automation' ),
				'yesterday' => __( 'Yesterday', 'ai-messenger-automation' ),
				'7d'        => __( 'Last 7 Days', 'ai-messenger-automation' ),
				'30d'       => __( 'Last 30 Days', 'ai-messenger-automation' ),
				'all'       => __( 'All Days', 'ai-messenger-automation' ),
			];
			foreach ( $day_tabs as $dk => $dlbl ) :
				$durl = add_query_arg( [
					'day'       => $dk,
					'category'  => $category_filter,
					'level'     => $level_filter,
					's'         => $search,
					'date_from' => '',
					'date_to'   => '',
					'paged'     => 1,
				], $logs_base );
				?>
				<a href="<?php echo esc_url( $durl ); ?>" class="ama-pill <?php echo ( $day_filter === $dk && ! $date_from && ! $date_to ) ? 'active' : ''; ?>" style="text-decoration: none;">
					<?php echo esc_html( $dlbl ); ?>
				</a>
			<?php endforeach; ?>
		</div>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="ama-filter-form">
			<input type="hidden" name="page" value="ama-logs">
			<div style="display: flex; align-items: flex-end; gap: 10px; flex-wrap: wrap;">
				<div class="ama-filter-item">
					<label for="log_date_from" style="display:block; font-size:11.5px; margin-bottom:4px;"><strong><?php esc_html_e( 'From Date', 'ai-messenger-automation' ); ?></strong></label>
					<input type="date" name="date_from" id="log_date_from" value="<?php echo esc_attr( $query_from ); ?>">
				</div>

				<div class="ama-filter-item">
					<label for="log_date_to" style="display:block; font-size:11.5px; margin-bottom:4px;"><strong><?php esc_html_e( 'To Date', 'ai-messenger-automation' ); ?></strong></label>
					<input type="date" name="date_to" id="log_date_to" value="<?php echo esc_attr( $query_to ); ?>">
				</div>

				<div class="ama-filter-item">
					<label for="category" style="display:block; font-size:11.5px; margin-bottom:4px;"><strong><?php esc_html_e( 'Category', 'ai-messenger-automation' ); ?></strong></label>
					<select name="category" id="category" style="height: 34px;">
						<option value=""><?php esc_html_e( 'All Categories', 'ai-messenger-automation' ); ?></option>
						<option value="facebook" <?php selected( $category_filter, 'facebook' ); ?>>Facebook API</option>
						<option value="webhook" <?php selected( $category_filter, 'webhook' ); ?>>Webhook</option>
						<option value="ai" <?php selected( $category_filter, 'ai' ); ?>>AI Provider</option>
						<option value="product" <?php selected( $category_filter, 'product' ); ?>>Product Lookup</option>
						<option value="order_validation" <?php selected( $category_filter, 'order_validation' ); ?>>Order Validation</option>
						<option value="order_creation" <?php selected( $category_filter, 'order_creation' ); ?>>Order Creation</option>
						<option value="security" <?php selected( $category_filter, 'security' ); ?>>Security</option>
					</select>
				</div>

				<div class="ama-filter-item">
					<label for="level" style="display:block; font-size:11.5px; margin-bottom:4px;"><strong><?php esc_html_e( 'Level', 'ai-messenger-automation' ); ?></strong></label>
					<select name="level" id="level" style="height: 34px;">
						<option value=""><?php esc_html_e( 'All Levels', 'ai-messenger-automation' ); ?></option>
						<option value="info" <?php selected( $level_filter, 'info' ); ?>>Info</option>
						<option value="warning" <?php selected( $level_filter, 'warning' ); ?>>Warning</option>
						<option value="error" <?php selected( $level_filter, 'error' ); ?>>Error</option>
						<option value="debug" <?php selected( $level_filter, 'debug' ); ?>>Debug</option>
					</select>
				</div>

				<div class="ama-filter-item" style="flex: 1; min-width: 180px;">
					<label for="s" style="display:block; font-size:11.5px; margin-bottom:4px;"><strong><?php esc_html_e( 'Search', 'ai-messenger-automation' ); ?></strong></label>
					<input type="search" name="s" id="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search log message...', 'ai-messenger-automation' ); ?>" style="width: 100%; height: 34px;">
				</div>

				<div style="display: flex; gap: 8px; align-items: center;">
					<button type="submit" class="ama-btn ama-btn-coral ama-btn-sm" style="height: 34px;"><?php esc_html_e( 'Filter', 'ai-messenger-automation' ); ?></button>
					<?php if ( $category_filter || $level_filter || $search || $date_from || $date_to || 'all' !== $day_filter ) : ?>
						<a href="<?php echo esc_url( $logs_base ); ?>" class="ama-btn ama-btn-outline ama-btn-sm" style="height: 34px;"><?php esc_html_e( 'Reset', 'ai-messenger-automation' ); ?></a>
					<?php endif; ?>
				</div>
			</div>
		</form>
	</div>
</div>

<!-- Log Table (20 per page) -->
<div class="ama-panel" id="ama-logs-table">
	<div class="ama-panel-header">
		<div>
			<h2 class="ama-panel-title"><?php esc_html_e( 'Log Entries', 'ai-messenger-automation' ); ?></h2>
			<p class="ama-panel-sub">
				<?php
				if ( $total_rows > 0 ) {
					printf(
						/* translators: 1: Start record index, 2: End record index, 3: Total records count. */
						esc_html__( 'Showing %1$d–%2$d of %3$d record(s) (20 per page)', 'ai-messenger-automation' ),
						absint( $offset + 1 ),
						absint( min( $offset + $per_page, $total_rows ) ),
						absint( $total_rows )
					);
				} else {
					esc_html_e( 'No log records found matching the filter.', 'ai-messenger-automation' );
				}
				?>
			</p>
		</div>
	</div>

	<div class="ama-table-wrap">
		<?php if ( empty( $logs ) ) : ?>
			<div class="ama-empty-state">
				<span class="dashicons dashicons-media-text"></span>
				<p><?php esc_html_e( 'No log records found matching the criteria.', 'ai-messenger-automation' ); ?></p>
			</div>
		<?php else : ?>
			<table class="ama-modern-table">
				<thead>
					<tr>
						<th style="width: 155px;"><?php esc_html_e( 'Timestamp', 'ai-messenger-automation' ); ?></th>
						<th style="width: 95px;"><?php esc_html_e( 'Level', 'ai-messenger-automation' ); ?></th>
						<th style="width: 135px;"><?php esc_html_e( 'Category', 'ai-messenger-automation' ); ?></th>
						<th style="width: 120px;"><?php esc_html_e( 'Reference ID', 'ai-messenger-automation' ); ?></th>
						<th><?php esc_html_e( 'Message', 'ai-messenger-automation' ); ?></th>
						<th style="width: 85px; text-align: right;"><?php esc_html_e( 'Context', 'ai-messenger-automation' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $logs as $l ) :
						$level_class = 'tag-neutral';
						if ( 'warning' === $l['level'] ) {
							$level_class = 'tag-warning';
						} elseif ( 'error' === $l['level'] ) {
							$level_class = 'tag-danger';
						} elseif ( 'info' === $l['level'] ) {
							$level_class = 'tag-success';
						}
						?>
						<tr>
							<td><span class="ama-cell-muted"><?php echo esc_html( $l['created_at'] ); ?></span></td>
							<td><span class="ama-tag <?php echo esc_attr( $level_class ); ?>"><?php echo esc_html( strtoupper( $l['level'] ) ); ?></span></td>
							<td><code><?php echo esc_html( $l['category'] ); ?></code></td>
							<td><span class="ama-cell-muted"><?php echo esc_html( $l['reference_id'] ?: '—' ); ?></span></td>
							<td><div class="ama-msg-preview"><?php echo esc_html( $l['message'] ); ?></div></td>
							<td style="text-align: right;">
								<?php if ( ! empty( $l['context_json'] ) && '{}' !== $l['context_json'] && 'null' !== $l['context_json'] ) : ?>
									<button type="button" class="ama-btn ama-btn-outline ama-btn-xs ama-view-context-btn" data-context="<?php echo esc_attr( $l['context_json'] ); ?>">
										<?php esc_html_e( 'View', 'ai-messenger-automation' ); ?>
									</button>
								<?php else : ?>
									<span class="ama-cell-muted">—</span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) :
				$pg_base_args = array_filter( [
					'day'       => $day_filter,
					'date_from' => $date_from,
					'date_to'   => $date_to,
					'category'  => $category_filter,
					'level'     => $level_filter,
					's'         => $search,
				] );
				?>
				<div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding-top: 16px; border-top: 1px solid var(--dd-border-soft); margin-top: 12px;">
					<span class="ama-cell-muted">
						<?php
						/* translators: 1: Current page number, 2: Total pages count. */
						printf( esc_html__( 'Page %1$d of %2$d', 'ai-messenger-automation' ), absint( $current_page ), absint( $total_pages ) );
						?>
					</span>
					<div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
						<?php if ( $current_page > 1 ) : ?>
							<a class="ama-btn ama-btn-outline ama-btn-xs" href="<?php echo esc_url( add_query_arg( array_merge( $pg_base_args, [ 'paged' => $current_page - 1 ] ), $logs_base ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'ai-messenger-automation' ); ?></a>
						<?php endif; ?>
						<?php
						$sp = max( 1, $current_page - 2 );
						$ep = min( $total_pages, $current_page + 2 );
						for ( $p = $sp; $p <= $ep; $p++ ) :
							?>
							<a class="ama-btn ama-btn-xs <?php echo ( $p === $current_page ) ? 'ama-btn-coral' : 'ama-btn-outline'; ?>" href="<?php echo esc_url( add_query_arg( array_merge( $pg_base_args, [ 'paged' => $p ] ), $logs_base ) ); ?>"><?php echo esc_html( $p ); ?></a>
						<?php endfor; ?>
						<?php if ( $current_page < $total_pages ) : ?>
							<a class="ama-btn ama-btn-outline ama-btn-xs" href="<?php echo esc_url( add_query_arg( array_merge( $pg_base_args, [ 'paged' => $current_page + 1 ] ), $logs_base ) ); ?>"><?php esc_html_e( 'Next', 'ai-messenger-automation' ); ?> &rarr;</a>
						<?php endif; ?>
					</div>
				</div>
			<?php endif; ?>
		<?php endif; ?>
	</div>
</div>

<!-- Modal for Context Payload Inspection -->
<div id="ama-context-modal" class="ama-modal" style="display: none;">
	<div class="ama-modal-content">
		<div class="ama-modal-header">
			<h3><?php esc_html_e( 'Log Context Payload', 'ai-messenger-automation' ); ?></h3>
			<span class="ama-modal-close">&times;</span>
		</div>
		<div class="ama-modal-body">
			<pre id="ama-context-payload-pre" class="code"></pre>
		</div>
	</div>
</div>
<?php AMA_Admin::render_shell_end(); ?>

<?php
/**
 * Admin Orders & Drafts View.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.Security.NonceVerification.Recommended -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


global $wpdb;

$table_drafts = $wpdb->prefix . 'ama_order_drafts';

$per_page     = 20;
$current_page = max( 1, absint( $_GET['paged'] ?? 1 ) );
$offset       = ( $current_page - 1 ) * $per_page;

$status_filter = sanitize_key( $_GET['status'] ?? 'all' );
$search        = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
$date_from     = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) );
$date_to       = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) );
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) ) {
	$date_from = '';
}
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) ) {
	$date_to = '';
}

$where = [ '1=1' ];
$vals  = [];

if ( 'all' !== $status_filter && ! empty( $status_filter ) ) {
	$where[] = 'status = %s';
	$vals[]  = $status_filter;
}

if ( ! empty( $date_from ) ) {
	$where[] = 'created_at >= %s';
	$vals[]  = $date_from . ' 00:00:00';
}
if ( ! empty( $date_to ) ) {
	$where[] = 'created_at <= %s';
	$vals[]  = $date_to . ' 23:59:59';
}

if ( ! empty( $search ) ) {
	$where[] = '(customer_details_json LIKE %s OR psid LIKE %s)';
	$vals[]  = '%' . $wpdb->esc_like( $search ) . '%';
	$vals[]  = '%' . $wpdb->esc_like( $search ) . '%';
}

$where_sql  = implode( ' AND ', $where );
if ( ! empty( $vals ) ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$total_rows = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_drafts} WHERE {$where_sql}", $vals ) );
} else {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$total_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_drafts} WHERE {$where_sql}" );
}
$total_pages = ceil( $total_rows / $per_page );

$query_vals = array_merge( $vals, [ $per_page, $offset ] );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
$drafts = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table_drafts} WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d", $query_vals ), ARRAY_A ) ?: [];
ob_start();
AMA_Admin::render_auto_reply_toggle();
?>
<button type="button" class="ama-btn ama-btn-coral" id="btn-bulk-analyze-chats" title="<?php esc_attr_e( 'Scan all previous conversations to extract manual orders', 'ai-messenger-automation' ); ?>">
	<span class="dashicons dashicons-search"></span>
	<span><?php esc_html_e( 'Analyze Previous Chats', 'ai-messenger-automation' ); ?></span>
</button>
<?php
$topbar_actions = ob_get_clean();

AMA_Admin::render_shell_start(
	'orders',
	__( 'AI Orders & Drafts', 'ai-messenger-automation' ),
	__( 'Review WooCommerce orders created via Facebook Messenger conversations.', 'ai-messenger-automation' ),
	$topbar_actions
);
?>

	<!-- Filter Tabs -->
	<?php
	$manual_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_drafts} WHERE status = 'manual_extracted'" );
	?>
	<div class="ama-table-toolbar">
		<div class="ama-filter-pills">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-orders' ) ); ?>" class="ama-pill <?php echo 'all' === $status_filter ? 'active' : ''; ?>" style="text-decoration:none;"><?php esc_html_e( 'All', 'ai-messenger-automation' ); ?> (<?php echo esc_html( $total_rows ); ?>)</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-orders&status=manual_extracted' ) ); ?>" class="ama-pill <?php echo 'manual_extracted' === $status_filter ? 'active' : ''; ?>" style="text-decoration:none;">
				<?php
				/* translators: %d: Number of manually extracted orders. */
				printf( esc_html__( 'Manual Orders (Chat) (%d)', 'ai-messenger-automation' ), absint( $manual_count ) );
				?>
			</a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-orders&status=placed' ) ); ?>" class="ama-pill <?php echo 'placed' === $status_filter ? 'active' : ''; ?>" style="text-decoration:none;"><?php esc_html_e( 'Placed (WooCommerce)', 'ai-messenger-automation' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-orders&status=awaiting_confirmation' ) ); ?>" class="ama-pill <?php echo 'awaiting_confirmation' === $status_filter ? 'active' : ''; ?>" style="text-decoration:none;"><?php esc_html_e( 'Awaiting Confirmation', 'ai-messenger-automation' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-orders&status=failed' ) ); ?>" class="ama-pill <?php echo 'failed' === $status_filter ? 'active' : ''; ?>" style="text-decoration:none;"><?php esc_html_e( 'Failed', 'ai-messenger-automation' ); ?></a>
		</div>

		<form method="get" class="ama-search-form" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
			<input type="hidden" name="page" value="ama-orders">
			<input type="hidden" name="status" value="<?php echo esc_attr( $status_filter ); ?>">
			<input type="date" name="date_from" value="<?php echo esc_attr( $date_from ); ?>" title="<?php esc_attr_e( 'From Date', 'ai-messenger-automation' ); ?>">
			<span class="ama-cell-muted">&rarr;</span>
			<input type="date" name="date_to" value="<?php echo esc_attr( $date_to ); ?>" title="<?php esc_attr_e( 'To Date', 'ai-messenger-automation' ); ?>">
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search by customer or phone...', 'ai-messenger-automation' ); ?>">
			<button type="submit" class="ama-btn ama-btn-outline ama-btn-sm"><?php esc_html_e( 'Filter', 'ai-messenger-automation' ); ?></button>
			<?php if ( $date_from || $date_to || $search ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-orders&status=' . urlencode( $status_filter ) ) ); ?>" class="ama-btn ama-btn-outline ama-btn-sm"><?php esc_html_e( 'Reset', 'ai-messenger-automation' ); ?></a>
			<?php endif; ?>
		</form>
	</div>

	<div class="ama-card">
		<div class="ama-card-body p-0">
			<?php if ( empty( $drafts ) ) : ?>
				<div class="ama-empty-state">
					<span class="dashicons dashicons-cart"></span>
					<p><?php esc_html_e( 'No orders found matching the filter criteria.', 'ai-messenger-automation' ); ?></p>
				</div>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped">
					<thead>
						<tr>
							<th style="width: 80px;"><?php esc_html_e( 'Draft ID', 'ai-messenger-automation' ); ?></th>
							<th><?php esc_html_e( 'Customer Details', 'ai-messenger-automation' ); ?></th>
							<th><?php esc_html_e( 'Items', 'ai-messenger-automation' ); ?></th>
							<th><?php esc_html_e( 'Total', 'ai-messenger-automation' ); ?></th>
							<th><?php esc_html_e( 'Status', 'ai-messenger-automation' ); ?></th>
							<th><?php esc_html_e( 'WC Order', 'ai-messenger-automation' ); ?></th>
							<th><?php esc_html_e( 'Date', 'ai-messenger-automation' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'ai-messenger-automation' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $drafts as $d ) :
							$cust  = json_decode( $d['customer_details_json'] ?? '[]', true ) ?: [];
							$items = json_decode( $d['items_json'] ?? '[]', true ) ?: [];
							$st    = $d['status'];

							$badge_class = 'badge-info';
							$status_label = ucwords( str_replace( '_', ' ', $st ) );
							if ( 'placed' === $st ) $badge_class = 'badge-success';
							if ( 'failed' === $st ) $badge_class = 'badge-danger';
							if ( 'cancelled' === $st ) $badge_class = 'badge-secondary';
							if ( 'manual_extracted' === $st ) {
								$badge_class  = 'badge-warning';
								$status_label = __( 'Manual (Chat)', 'ai-messenger-automation' );
							}
						?>
							<tr>
								<td><strong>#<?php echo esc_html( $d['id'] ); ?></strong></td>
								<td>
									<strong><?php echo esc_html( $cust['name'] ?? '—' ); ?></strong>
									<div class="text-xs text-muted">📞 <?php echo esc_html( $cust['phone'] ?? '—' ); ?></div>
									<div class="text-xs text-muted" title="<?php echo esc_attr( $cust['address'] ?? '' ); ?>">📍 <?php echo esc_html( wp_trim_words( $cust['address'] ?? '—', 6 ) ); ?></div>
								</td>
								<td>
									<?php foreach ( $items as $it ) : ?>
										<div class="text-xs">
											• <?php echo esc_html( $it['name'] ?? '' ); ?> &times; <?php echo esc_html( $it['quantity'] ?? 1 ); ?>
										</div>
									<?php endforeach; ?>
								</td>
								<td>
									<strong><?php echo esc_html( $d['currency'] . ' ' . number_format( (float) $d['total'], 2 ) ); ?></strong>
									<div class="text-xs text-muted">
										<?php
										/* translators: %s: Formatted shipping cost. */
										printf( esc_html__( 'Shipping: %s', 'ai-messenger-automation' ), esc_html( number_format( (float) $d['shipping_cost'], 2 ) ) );
										?>
									</div>
								</td>
								<td>
									<span class="ama-badge <?php echo esc_attr( $badge_class ); ?>"><?php echo esc_html( $status_label ); ?></span>
									<?php if ( ! empty( $d['error_message'] ) ) : ?>
										<div class="text-xs text-danger" title="<?php echo esc_attr( $d['error_message'] ); ?>">
											⚠️ <?php echo esc_html( wp_trim_words( $d['error_message'], 5 ) ); ?>
										</div>
									<?php endif; ?>
								</td>
								<td>
									<?php if ( ! empty( $d['wc_order_id'] ) ) : ?>
										<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $d['wc_order_id'] . '&action=edit' ) ); ?>" class="button button-small" target="_blank">
											#<?php echo esc_html( $d['wc_order_id'] ); ?> &rarr;
										</a>
									<?php else : ?>
										<span class="text-muted">—</span>
									<?php endif; ?>
								</td>
								<td>
									<span title="<?php echo esc_attr( $d['created_at'] ); ?>">
										<?php echo esc_html( human_time_diff( strtotime( $d['created_at'] ) ) . ' ' . __( 'ago', 'ai-messenger-automation' ) ); ?>
									</span>
								</td>
								<td>
									<?php if ( 'failed' === $st || ( 'awaiting_confirmation' === $st && empty( $d['wc_order_id'] ) ) ) : ?>
										<button type="button" class="button button-small button-secondary ama-retry-order-btn" data-draft-id="<?php echo esc_attr( $d['id'] ); ?>">
											<?php esc_html_e( 'Retry Order', 'ai-messenger-automation' ); ?>
										</button>
									<?php else : ?>
										<span class="dashicons dashicons-yes text-success" title="<?php esc_attr_e( 'Complete', 'ai-messenger-automation' ); ?>"></span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<!-- Pagination -->
		<?php if ( $total_pages > 1 ) : ?>
			<div class="tablenav">
				<div class="tablenav-pages">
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
			</div>
		<?php endif; ?>
	</div>
<?php AMA_Admin::render_shell_end(); ?>


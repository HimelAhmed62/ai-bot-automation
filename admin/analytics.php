<?php
/**
 * Admin Analytics View (Daily Messages, Replies, & Confirmed Orders).
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.Security.NonceVerification.Recommended -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


global $wpdb;

$table_conv   = $wpdb->prefix . 'ama_conversations';
$table_msg    = $wpdb->prefix . 'ama_messages';
$table_drafts = $wpdb->prefix . 'ama_order_drafts';

$days = absint( $_GET['days'] ?? 14 );
if ( ! in_array( $days, [ 7, 14, 30 ], true ) ) {
	$days = 14;
}

$today_date = current_time( 'Y-m-d' );
$range_mode = sanitize_key( $_GET['range'] ?? 'preset' );
$custom_from = sanitize_text_field( wp_unslash( $_GET['date_from'] ?? '' ) );
$custom_to   = sanitize_text_field( wp_unslash( $_GET['date_to'] ?? '' ) );
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_from ) ) {
	$custom_from = '';
}
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_to ) ) {
	$custom_to = '';
}

if ( 'custom' === $range_mode && $custom_from ) {
	$start_date = $custom_from;
	$end_date   = ( $custom_to && $custom_to >= $custom_from ) ? $custom_to : $custom_from;
	$days       = (int) floor( ( strtotime( $end_date ) - strtotime( $start_date ) ) / DAY_IN_SECONDS ) + 1;
	$days       = max( 1, min( 366, $days ) );
} else {
	$range_mode = 'preset';
	$end_date   = $today_date;
	$start_date = gmdate( 'Y-m-d', strtotime( '-' . ( $days - 1 ) . ' days', strtotime( $today_date ) ) );
}
$start_dt = $start_date . ' 00:00:00';
$end_dt   = $end_date . ' 23:59:59';

// 1. Daily Unique Customers Chatted & Message Counts
$msg_rows = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT DATE(created_at) AS d,
			COUNT(DISTINCT CASE WHEN direction = 'incoming' THEN psid END) AS unique_customers,
			SUM(CASE WHEN direction = 'incoming' THEN 1 ELSE 0 END) AS incoming_cnt,
			SUM(CASE WHEN direction = 'outgoing' AND sender_type = 'ai' THEN 1 ELSE 0 END) AS ai_cnt,
			SUM(CASE WHEN direction = 'outgoing' AND sender_type = 'human_agent' THEN 1 ELSE 0 END) AS human_cnt
		 FROM {$table_msg}
		 WHERE created_at >= %s AND created_at <= %s
		 GROUP BY DATE(created_at)",
		$start_dt,
		$end_dt
	),
	ARRAY_A
) ?: [];

$total_unique_customers_period = (int) $wpdb->get_var(
	$wpdb->prepare(
		"SELECT COUNT(DISTINCT psid) FROM {$table_msg} WHERE direction = 'incoming' AND created_at >= %s AND created_at <= %s",
		$start_dt,
		$end_dt
	)
);

$msg_by_day = [];
foreach ( $msg_rows as $r ) {
	$msg_by_day[ $r['d'] ] = $r;
}

// 2. Daily New Conversations
$conv_rows = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT DATE(created_at) AS d, COUNT(*) AS cnt
		 FROM {$table_conv}
		 WHERE created_at >= %s AND created_at <= %s
		 GROUP BY DATE(created_at)",
		$start_dt,
		$end_dt
	),
	ARRAY_A
) ?: [];

$conv_by_day = [];
foreach ( $conv_rows as $r ) {
	$conv_by_day[ $r['d'] ] = (int) $r['cnt'];
}

// 3. Daily Confirmed Orders (AI placed + manual_extracted)
$order_rows = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT DATE(created_at) AS d,
			SUM(CASE WHEN status = 'placed' OR wc_order_id IS NOT NULL THEN 1 ELSE 0 END) AS placed_cnt,
			SUM(CASE WHEN status = 'manual_extracted' THEN 1 ELSE 0 END) AS manual_cnt,
			SUM(CASE WHEN status IN ('placed', 'manual_extracted') OR wc_order_id IS NOT NULL THEN total ELSE 0 END) AS revenue
		 FROM {$table_drafts}
		 WHERE created_at >= %s AND created_at <= %s
		 GROUP BY DATE(created_at)",
		$start_dt,
		$end_dt
	),
	ARRAY_A
) ?: [];

$orders_by_day = [];
foreach ( $order_rows as $r ) {
	$orders_by_day[ $r['d'] ] = $r;
}

// Build complete date series
$daily_stats     = [];
$sum_incoming    = 0;
$sum_ai          = 0;
$sum_human       = 0;
$sum_new_conv    = 0;
$sum_placed      = 0;
$sum_manual      = 0;
$sum_revenue     = 0.0;
$max_customers   = 1;

for ( $i = 0; $i < $days; $i++ ) {
	$d = gmdate( 'Y-m-d', strtotime( "+{$i} days", strtotime( $start_date ) ) );

	$uniq_c  = (int) ( $msg_by_day[ $d ]['unique_customers'] ?? 0 );
	$inc     = (int) ( $msg_by_day[ $d ]['incoming_cnt'] ?? 0 );
	$ai      = (int) ( $msg_by_day[ $d ]['ai_cnt'] ?? 0 );
	$hum     = (int) ( $msg_by_day[ $d ]['human_cnt'] ?? 0 );
	$new_c   = (int) ( $conv_by_day[ $d ] ?? 0 );
	$placed  = (int) ( $orders_by_day[ $d ]['placed_cnt'] ?? 0 );
	$manual  = (int) ( $orders_by_day[ $d ]['manual_cnt'] ?? 0 );
	$rev     = (float) ( $orders_by_day[ $d ]['revenue'] ?? 0 );

	$sum_incoming += $inc;
	$sum_ai       += $ai;
	$sum_human    += $hum;
	$sum_new_conv += $new_c;
	$sum_placed   += $placed;
	$sum_manual   += $manual;
	$sum_revenue  += $rev;

	if ( $uniq_c > $max_customers ) {
		$max_customers = $uniq_c;
	}

	$daily_stats[] = [
		'date'             => $d,
		'label'            => gmdate( 'M j', strtotime( $d ) ),
		'is_today'         => ( $d === $today_date ),
		'unique_customers' => $uniq_c,
		'incoming'         => $inc,
		'ai'               => $ai,
		'human'            => $hum,
		'new_conv'         => $new_c,
		'placed'           => $placed,
		'manual'           => $manual,
		'confirmed'        => $placed + $manual,
		'revenue'          => $rev,
	];
}

$total_confirmed = $sum_placed + $sum_manual;
$today_row       = end( $daily_stats ) ?: [ 'unique_customers' => 0, 'incoming' => 0, 'confirmed' => 0 ];
$conv_rate       = $total_unique_customers_period > 0 ? round( ( $total_confirmed / $total_unique_customers_period ) * 100, 1 ) : 0;

ob_start();
?>
<div class="ama-filter-pills">
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-analytics&days=7' ) ); ?>" class="ama-pill <?php echo 7 === $days ? 'active' : ''; ?>" style="text-decoration:none;"><?php esc_html_e( '7 Days', 'ai-messenger-automation' ); ?></a>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-analytics&days=14' ) ); ?>" class="ama-pill <?php echo 14 === $days ? 'active' : ''; ?>" style="text-decoration:none;"><?php esc_html_e( '14 Days', 'ai-messenger-automation' ); ?></a>
	<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-analytics&days=30' ) ); ?>" class="ama-pill <?php echo 30 === $days ? 'active' : ''; ?>" style="text-decoration:none;"><?php esc_html_e( '30 Days', 'ai-messenger-automation' ); ?></a>
</div>
<?php
$topbar_actions = ob_get_clean();

AMA_Admin::render_shell_start(
	'analytics',
	__( 'Analytics & Reports', 'ai-messenger-automation' ),
	/* translators: %d: Number of days in report period. */
	sprintf( __( 'Daily individual customers chatted, replies, and confirmed orders (Last %d days)', 'ai-messenger-automation' ), absint( $days ) ),
	$topbar_actions
);
?>

<!-- 6-Column Summary KPI Cards -->
<div class="ama-kpi-grid">
	<div class="ama-kpi-card accent-coral">
		<div class="ama-kpi-label"><?php esc_html_e( 'Individual Customers', 'ai-messenger-automation' ); ?></div>
		<div class="ama-kpi-value"><?php echo esc_html( number_format_i18n( $total_unique_customers_period ) ); ?></div>
		<div class="ama-kpi-sub">
			<?php
			/* translators: 1: Today's unique customer count, 2: Total incoming messages formatted. */
			printf( esc_html__( 'Today: %1$d | Msgs: %2$s', 'ai-messenger-automation' ), (int) $today_row['unique_customers'], esc_html( number_format_i18n( $sum_incoming ) ) );
			?>
		</div>
	</div>

	<div class="ama-kpi-card">
		<div class="ama-kpi-label"><?php esc_html_e( 'Outgoing Replies', 'ai-messenger-automation' ); ?></div>
		<div class="ama-kpi-value text-coral"><?php echo esc_html( number_format_i18n( $sum_ai + $sum_human ) ); ?></div>
		<div class="ama-kpi-sub">
			<?php
			/* translators: 1: AI replies count, 2: Human agent replies count. */
			printf( esc_html__( 'AI: %1$d | Agent: %2$d', 'ai-messenger-automation' ), absint( $sum_ai ), absint( $sum_human ) );
			?>
		</div>
	</div>

	<div class="ama-kpi-card">
		<div class="ama-kpi-label"><?php esc_html_e( 'New Customers', 'ai-messenger-automation' ); ?></div>
		<div class="ama-kpi-value"><?php echo esc_html( number_format_i18n( $sum_new_conv ) ); ?></div>
		<div class="ama-kpi-sub">
			<?php
			/* translators: %d: Number of days. */
			printf( esc_html__( 'Last %d days', 'ai-messenger-automation' ), absint( $days ) );
			?>
		</div>
	</div>

	<div class="ama-kpi-card accent-gold">
		<div class="ama-kpi-label"><?php esc_html_e( 'Confirmed Orders', 'ai-messenger-automation' ); ?></div>
		<div class="ama-kpi-value"><?php echo esc_html( number_format_i18n( $total_confirmed ) ); ?></div>
		<div class="ama-kpi-sub">
			<?php
			/* translators: 1: Today's confirmed orders, 2: AI placed orders, 3: Manual orders. */
			printf( esc_html__( 'Today: %1$d | AI: %2$d | Manual: %3$d', 'ai-messenger-automation' ), (int) $today_row['confirmed'], absint( $sum_placed ), absint( $sum_manual ) );
			?>
		</div>
	</div>

	<div class="ama-kpi-card">
		<div class="ama-kpi-label"><?php esc_html_e( 'Order Revenue', 'ai-messenger-automation' ); ?></div>
		<div class="ama-kpi-value">৳<?php echo esc_html( number_format( $sum_revenue, 0 ) ); ?></div>
		<div class="ama-kpi-sub"><?php esc_html_e( 'Confirmed + Manual', 'ai-messenger-automation' ); ?></div>
	</div>

	<div class="ama-kpi-card">
		<div class="ama-kpi-label"><?php esc_html_e( 'Conversion Rate', 'ai-messenger-automation' ); ?></div>
		<div class="ama-kpi-value"><?php echo esc_html( $conv_rate ); ?>%</div>
		<div class="ama-kpi-sub"><?php esc_html_e( 'Orders per customer', 'ai-messenger-automation' ); ?></div>
	</div>
</div>

<!-- Daily Individual Customers vs Confirmed Orders Visual Chart -->
<div class="ama-panel">
	<div class="ama-panel-header">
		<div>
			<h2 class="ama-panel-title"><?php esc_html_e( 'Daily Individual Customers & Confirmed Orders', 'ai-messenger-automation' ); ?></h2>
			<p class="ama-panel-sub"><?php esc_html_e( 'Compare daily unique customers chatted against confirmed orders.', 'ai-messenger-automation' ); ?></p>
		</div>
		<div class="ama-chart-legend">
			<span class="ama-legend-item"><span class="ama-legend-dot dot-coral"></span> <?php esc_html_e( 'Unique Customers', 'ai-messenger-automation' ); ?></span>
			<span class="ama-legend-item"><span class="ama-legend-dot dot-emerald"></span> <?php esc_html_e( 'Confirmed Orders', 'ai-messenger-automation' ); ?></span>
		</div>
	</div>

	<div class="ama-chart-scroll">
		<div class="ama-chart-bars">
			<?php foreach ( $daily_stats as $st ) :
				$h_cust = $st['unique_customers'] > 0 ? max( 6, round( ( $st['unique_customers'] / $max_customers ) * 100 ) ) : 2;
				$h_ord  = $st['confirmed'] > 0 ? max( 10, min( 100, round( ( $st['confirmed'] / max( 1, $max_customers ) ) * 100 ) ) ) : 2;
				?>
				<div class="ama-chart-col <?php echo $st['is_today'] ? 'is-today' : ''; ?>" title="<?php echo esc_attr( $st['label'] . ': ' . $st['unique_customers'] . ' customers, ' . $st['confirmed'] . ' orders' ); ?>">
					<div class="ama-chart-values">
						<span class="val-inc"><?php echo esc_html( $st['unique_customers'] ); ?></span>
						<?php if ( $st['confirmed'] > 0 ) : ?>
							<span class="val-ord">/<?php echo esc_html( $st['confirmed'] ); ?></span>
						<?php endif; ?>
					</div>
					<div class="ama-chart-bar-pair">
						<div class="ama-bar ama-bar-incoming" style="height: <?php echo esc_attr( $h_cust ); ?>%;"></div>
						<div class="ama-bar ama-bar-orders" style="height: <?php echo esc_attr( $h_ord ); ?>%;"></div>
					</div>
					<div class="ama-chart-label"><?php echo esc_html( $st['label'] ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</div>

<!-- Detailed Daily Breakdown Table (10 Dates Per Page + Custom Date Filter) -->
<?php
$bd_rows_all   = array_reverse( $daily_stats );
$bd_total      = count( $bd_rows_all );
$bd_per_page   = 10;
$bd_total_pg   = max( 1, (int) ceil( $bd_total / $bd_per_page ) );
$bd_paged      = max( 1, min( $bd_total_pg, absint( $_GET['bd_page'] ?? 1 ) ) );
$bd_offset     = ( $bd_paged - 1 ) * $bd_per_page;
$bd_page_rows  = array_slice( $bd_rows_all, $bd_offset, $bd_per_page );
$analytics_url = admin_url( 'admin.php?page=ama-analytics' );
?>
<div class="ama-panel" id="ama-daily-breakdown">
	<div class="ama-panel-header">
		<div>
			<h2 class="ama-panel-title"><?php esc_html_e( 'Daily Breakdown', 'ai-messenger-automation' ); ?></h2>
			<p class="ama-panel-sub">
				<?php
				printf(
					/* translators: 1: Start date index, 2: End date index, 3: Total dates count. */
					esc_html__( 'Showing %1$d–%2$d of %3$d date(s) (10 per page)', 'ai-messenger-automation' ),
					absint( $bd_total > 0 ? $bd_offset + 1 : 0 ),
					absint( min( $bd_offset + $bd_per_page, $bd_total ) ),
					absint( $bd_total )
				);
				?>
			</p>
		</div>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
			<input type="hidden" name="page" value="ama-analytics">
			<input type="hidden" name="range" value="custom">
			<input type="date" name="date_from" value="<?php echo esc_attr( $start_date ); ?>" style="height: 34px;">
			<span class="ama-cell-muted">&rarr;</span>
			<input type="date" name="date_to" value="<?php echo esc_attr( $end_date ); ?>" style="height: 34px;">
			<button type="submit" class="ama-btn ama-btn-outline ama-btn-sm"><?php esc_html_e( 'Filter Dates', 'ai-messenger-automation' ); ?></button>
			<?php if ( 'custom' === $range_mode ) : ?>
				<a href="<?php echo esc_url( add_query_arg( [ 'days' => 14 ], $analytics_url ) ); ?>" class="ama-btn ama-btn-outline ama-btn-sm"><?php esc_html_e( 'Reset', 'ai-messenger-automation' ); ?></a>
			<?php endif; ?>
		</form>
	</div>
	<div class="ama-table-wrap">
		<table class="ama-modern-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Date', 'ai-messenger-automation' ); ?></th>
					<th><?php esc_html_e( 'Unique Customers', 'ai-messenger-automation' ); ?></th>
					<th><?php esc_html_e( 'Total Msgs', 'ai-messenger-automation' ); ?></th>
					<th><?php esc_html_e( 'AI Replies', 'ai-messenger-automation' ); ?></th>
					<th><?php esc_html_e( 'Human Replies', 'ai-messenger-automation' ); ?></th>
					<th><?php esc_html_e( 'New Chats', 'ai-messenger-automation' ); ?></th>
					<th><?php esc_html_e( 'AI Orders', 'ai-messenger-automation' ); ?></th>
					<th><?php esc_html_e( 'Manual Orders', 'ai-messenger-automation' ); ?></th>
					<th><?php esc_html_e( 'Confirmed Total', 'ai-messenger-automation' ); ?></th>
					<th style="text-align: right;"><?php esc_html_e( 'Revenue', 'ai-messenger-automation' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $bd_page_rows as $row ) : ?>
					<tr>
						<td>
							<span class="ama-cell-strong"><?php echo esc_html( gmdate( 'D, M j, Y', strtotime( $row['date'] ) ) ); ?></span>
							<?php if ( $row['is_today'] ) : ?>
								<span class="ama-tag tag-success" style="margin-left: 6px;"><?php esc_html_e( 'Today', 'ai-messenger-automation' ); ?></span>
							<?php endif; ?>
						</td>
						<td><strong><?php echo esc_html( number_format_i18n( $row['unique_customers'] ) ); ?></strong></td>
						<td class="ama-cell-muted"><?php echo esc_html( number_format_i18n( $row['incoming'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['ai'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['human'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['new_conv'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['placed'] ) ); ?></td>
						<td><?php echo esc_html( number_format_i18n( $row['manual'] ) ); ?></td>
						<td>
							<?php if ( $row['confirmed'] > 0 ) : ?>
								<span class="ama-tag tag-success"><?php echo esc_html( $row['confirmed'] ); ?></span>
							<?php else : ?>
								<span class="ama-cell-muted">0</span>
							<?php endif; ?>
						</td>
						<td style="text-align: right;">
							<strong>৳<?php echo esc_html( number_format( $row['revenue'], 0 ) ); ?></strong>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<?php if ( $bd_total_pg > 1 ) :
			$pg_args = ( 'custom' === $range_mode )
				? [ 'range' => 'custom', 'date_from' => $start_date, 'date_to' => $end_date ]
				: [ 'days' => $days ];
			?>
			<div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; padding-top: 16px; border-top: 1px solid var(--dd-border-soft); margin-top: 12px;">
				<span class="ama-cell-muted">
					<?php
					/* translators: 1: Current page number, 2: Total pages count. */
					printf( esc_html__( 'Page %1$d of %2$d', 'ai-messenger-automation' ), absint( $bd_paged ), absint( $bd_total_pg ) );
					?>
				</span>
				<div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
					<?php if ( $bd_paged > 1 ) : ?>
						<a class="ama-btn ama-btn-outline ama-btn-xs" href="<?php echo esc_url( add_query_arg( array_merge( $pg_args, [ 'bd_page' => $bd_paged - 1 ] ), $analytics_url ) ); ?>">&larr; <?php esc_html_e( 'Previous', 'ai-messenger-automation' ); ?></a>
					<?php endif; ?>
					<?php
					$s_p = max( 1, $bd_paged - 2 );
					$e_p = min( $bd_total_pg, $bd_paged + 2 );
					for ( $p = $s_p; $p <= $e_p; $p++ ) :
						?>
						<a class="ama-btn ama-btn-xs <?php echo ( $p === $bd_paged ) ? 'ama-btn-coral' : 'ama-btn-outline'; ?>" href="<?php echo esc_url( add_query_arg( array_merge( $pg_args, [ 'bd_page' => $p ] ), $analytics_url ) ); ?>"><?php echo esc_html( $p ); ?></a>
					<?php endfor; ?>
					<?php if ( $bd_paged < $bd_total_pg ) : ?>
						<a class="ama-btn ama-btn-outline ama-btn-xs" href="<?php echo esc_url( add_query_arg( array_merge( $pg_args, [ 'bd_page' => $bd_paged + 1 ] ), $analytics_url ) ); ?>"><?php esc_html_e( 'Next', 'ai-messenger-automation' ); ?> &rarr;</a>
					<?php endif; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>
</div>

<?php AMA_Admin::render_shell_end(); ?>

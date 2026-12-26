<?php
/**
 * Admin Dashboard View — Dashdark X Architecture
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.Security.NonceVerification.Recommended -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


global $wpdb;

$table_conv   = $wpdb->prefix . 'ama_conversations';
$table_msg    = $wpdb->prefix . 'ama_messages';
$table_drafts = $wpdb->prefix . 'ama_order_drafts';

$today_date = current_time( 'Y-m-d' );
$yesterday  = gmdate( 'Y-m-d', strtotime( '-1 day', strtotime( $today_date ) ) );

// Top Time Filter parameters (default: Today)
$tf_mode = sanitize_key( $_GET['tf'] ?? 'today' );
if ( ! in_array( $tf_mode, [ 'today', 'yesterday', '7d', '12d', '30d', 'all', 'custom' ], true ) ) {
	$tf_mode = 'today';
}
$tf_from = sanitize_text_field( wp_unslash( $_GET['tf_from'] ?? '' ) );
$tf_to   = sanitize_text_field( wp_unslash( $_GET['tf_to'] ?? '' ) );
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $tf_from ) ) {
	$tf_from = '';
}
if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $tf_to ) ) {
	$tf_to = '';
}

$kpi_from = '';
$kpi_to   = '';
$tf_label = __( 'All Time', 'ai-messenger-automation' );
$series_days = 12;
$start_date  = gmdate( 'Y-m-d', strtotime( '-11 days', strtotime( $today_date ) ) );
$end_date    = $today_date;

if ( 'today' === $tf_mode ) {
	$kpi_from = $today_date;
	$kpi_to   = $today_date;
	$tf_label = __( 'Today', 'ai-messenger-automation' );
	$series_days = 7;
	$start_date  = gmdate( 'Y-m-d', strtotime( '-6 days', strtotime( $today_date ) ) );
} elseif ( 'yesterday' === $tf_mode ) {
	$kpi_from = $yesterday;
	$kpi_to   = $yesterday;
	$tf_label = __( 'Yesterday', 'ai-messenger-automation' );
	$series_days = 7;
	$start_date  = gmdate( 'Y-m-d', strtotime( '-6 days', strtotime( $today_date ) ) );
} elseif ( '7d' === $tf_mode ) {
	$kpi_from = gmdate( 'Y-m-d', strtotime( '-6 days', strtotime( $today_date ) ) );
	$kpi_to   = $today_date;
	$tf_label = __( 'Last 7 Days', 'ai-messenger-automation' );
	$series_days = 7;
	$start_date  = $kpi_from;
} elseif ( '12d' === $tf_mode ) {
	$kpi_from = gmdate( 'Y-m-d', strtotime( '-11 days', strtotime( $today_date ) ) );
	$kpi_to   = $today_date;
	$tf_label = __( 'Last 12 Days', 'ai-messenger-automation' );
	$series_days = 12;
	$start_date  = $kpi_from;
} elseif ( '30d' === $tf_mode ) {
	$kpi_from = gmdate( 'Y-m-d', strtotime( '-29 days', strtotime( $today_date ) ) );
	$kpi_to   = $today_date;
	$tf_label = __( 'Last 30 Days', 'ai-messenger-automation' );
	$series_days = 30;
	$start_date  = $kpi_from;
} elseif ( 'custom' === $tf_mode && $tf_from ) {
	$kpi_from = $tf_from;
	$kpi_to   = ( $tf_to && $tf_to >= $tf_from ) ? $tf_to : $tf_from;
	$tf_label = $kpi_from === $kpi_to ? $kpi_from : ( $kpi_from . ' → ' . $kpi_to );
	$start_date  = $kpi_from;
	$end_date    = $kpi_to;
	$series_days = max( 1, min( 60, (int) floor( ( strtotime( $end_date ) - strtotime( $start_date ) ) / DAY_IN_SECONDS ) + 1 ) );
}

$conv_where = '1=1';
$conv_args  = [];
$ord_where  = '1=1';
$ord_args   = [];
if ( $kpi_from && $kpi_to ) {
	$conv_where = 'COALESCE(last_message_at, updated_at) >= %s AND COALESCE(last_message_at, updated_at) <= %s';
	$conv_args  = [ $kpi_from . ' 00:00:00', $kpi_to . ' 23:59:59' ];
	$ord_where  = 'created_at >= %s AND created_at <= %s';
	$ord_args   = [ $kpi_from . ' 00:00:00', $kpi_to . ' 23:59:59' ];
}

$prep_count = static function ( string $sql, array $args ) use ( $wpdb ): int {
	if ( ! empty( $args ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $args ) );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	return (int) $wpdb->get_var( $sql );
};

// Core KPI metrics (respecting active top time filter)
$total_conv    = $prep_count( "SELECT COUNT(*) FROM {$table_conv} WHERE {$conv_where}", $conv_args );
$active_conv   = $prep_count( "SELECT COUNT(*) FROM {$table_conv} WHERE status = 'active' AND {$conv_where}", $conv_args );
$human_conv    = $prep_count( "SELECT COUNT(*) FROM {$table_conv} WHERE human_takeover = 1 AND {$conv_where}", $conv_args );
$ai_conv       = max( 0, $total_conv - $human_conv );
$auto_rate     = $total_conv > 0 ? (int) round( ( $ai_conv / $total_conv ) * 100 ) : 100;

$total_orders   = $prep_count( "SELECT COUNT(*) FROM {$table_drafts} WHERE wc_order_id IS NOT NULL AND {$ord_where}", $ord_args );
$pending_drafts = $prep_count( "SELECT COUNT(*) FROM {$table_drafts} WHERE status = 'awaiting_confirmation' AND {$ord_where}", $ord_args );
$failed_orders  = $prep_count( "SELECT COUNT(*) FROM {$table_drafts} WHERE status = 'failed' AND {$ord_where}", $ord_args );
$rev_sql = "SELECT COALESCE(SUM(total), 0) FROM {$table_drafts} WHERE (wc_order_id IS NOT NULL OR status IN ('placed', 'manual_extracted')) AND {$ord_where}";
if ( ! empty( $ord_args ) ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$total_revenue = (float) $wpdb->get_var( $wpdb->prepare( $rev_sql, $ord_args ) );
} else {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
	$total_revenue = (float) $wpdb->get_var( $rev_sql );
}

// Build dynamic time series for charts
$start_dt = $start_date . ' 00:00:00';
$end_dt   = $end_date . ' 23:59:59';

$daily_msgs_rows = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT DATE(created_at) AS d,
			SUM(CASE WHEN direction = 'incoming' THEN 1 ELSE 0 END) AS incoming_cnt,
			SUM(CASE WHEN direction = 'outgoing' AND sender_type = 'ai' THEN 1 ELSE 0 END) AS ai_cnt
		 FROM {$table_msg}
		 WHERE created_at >= %s AND created_at <= %s
		 GROUP BY DATE(created_at)",
		$start_dt,
		$end_dt
	),
	ARRAY_A
) ?: [];

$daily_orders_rows = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT DATE(created_at) AS d,
			COUNT(*) AS ord_cnt,
			COALESCE(SUM(total), 0) AS ord_rev
		 FROM {$table_drafts}
		 WHERE created_at >= %s AND created_at <= %s
		 GROUP BY DATE(created_at)",
		$start_dt,
		$end_dt
	),
	ARRAY_A
) ?: [];

$msg_map = [];
foreach ( $daily_msgs_rows as $r ) {
	$msg_map[ $r['d'] ] = $r;
}
$ord_map = [];
foreach ( $daily_orders_rows as $r ) {
	$ord_map[ $r['d'] ] = $r;
}

$series_labels   = [];
$series_incoming = [];
$series_ai       = [];
$series_orders   = [];
$series_rev      = [];

for ( $i = 0; $i < $series_days; $i++ ) {
	$d = gmdate( 'Y-m-d', strtotime( "+{$i} days", strtotime( $start_date ) ) );
	$series_labels[]   = gmdate( 'M j', strtotime( $d ) );
	$series_incoming[] = (int) ( $msg_map[ $d ]['incoming_cnt'] ?? 0 );
	$series_ai[]       = (int) ( $msg_map[ $d ]['ai_cnt'] ?? 0 );
	$series_orders[]   = (int) ( $ord_map[ $d ]['ord_cnt'] ?? 0 );
	$series_rev[]      = (float) ( $ord_map[ $d ]['ord_rev'] ?? 0 );
}

$total_msgs_12d = array_sum( $series_incoming ) + array_sum( $series_ai );
$total_ord_12d  = array_sum( $series_orders );
$max_line_val   = max( 4, max( array_merge( $series_incoming, $series_ai, [ 0 ] ) ) );
$max_bar_val    = max( 4, max( array_merge( $series_orders, $series_incoming, [ 0 ] ) ) );

// Helper to build SVG polyline/area paths
$chart_w = 680;
$chart_h = 210;
$pad_l   = 38;
$pad_r   = 12;
$pad_t   = 16;
$pad_b   = 28;
$plot_w  = $chart_w - $pad_l - $pad_r;
$plot_h  = $chart_h - $pad_t - $pad_b;

$pts_in = [];
$pts_ai = [];
$step_x = ( $series_days > 1 ) ? ( $plot_w / ( $series_days - 1 ) ) : $plot_w;

for ( $i = 0; $i < $series_days; $i++ ) {
	$x    = round( $pad_l + ( $i * $step_x ), 1 );
	$y_in = round( $pad_t + $plot_h - ( ( $series_incoming[ $i ] / $max_line_val ) * $plot_h ), 1 );
	$y_ai = round( $pad_t + $plot_h - ( ( $series_ai[ $i ] / $max_line_val ) * $plot_h ), 1 );
	$pts_in[] = [ 'x' => $x, 'y' => $y_in, 'v' => $series_incoming[ $i ], 'label' => $series_labels[ $i ] ];
	$pts_ai[] = [ 'x' => $x, 'y' => $y_ai, 'v' => $series_ai[ $i ], 'label' => $series_labels[ $i ] ];
}

$build_smooth_path = static function ( array $points ) use ( $pad_t, $plot_h ): string {
	$count = count( $points );
	if ( $count === 0 ) {
		return '';
	}
	$min_y = $pad_t;
	$max_y = $pad_t + $plot_h;
	$d     = 'M ' . $points[0]['x'] . ' ' . $points[0]['y'];
	for ( $i = 1; $i < $count; $i++ ) {
		$prev = $points[ $i - 1 ];
		$curr = $points[ $i ];
		$dx   = ( $curr['x'] - $prev['x'] ) * 0.4;
		$cx1  = round( $prev['x'] + $dx, 1 );
		$cx2  = round( $curr['x'] - $dx, 1 );
		$cy1  = max( $min_y, min( $max_y, $prev['y'] ) );
		$cy2  = max( $min_y, min( $max_y, $curr['y'] ) );
		$d   .= " C {$cx1} {$cy1}, {$cx2} {$cy2}, {$curr['x']} {$curr['y']}";
	}
	return $d;
};

$line_in_d = $build_smooth_path( $pts_in );
$line_ai_d = $build_smooth_path( $pts_ai );
$base_y    = $pad_t + $plot_h;
$area_in_d = $line_in_d . " L {$pts_in[ $series_days - 1 ]['x']} {$base_y} L {$pts_in[0]['x']} {$base_y} Z";
$area_ai_d = $line_ai_d . " L {$pts_ai[ $series_days - 1 ]['x']} {$base_y} L {$pts_ai[0]['x']} {$base_y} Z";

// State Breakdown for Semi-Circle Gauge & Filter Pills
$state_rows = $wpdb->get_results( "SELECT current_state, COUNT(*) as cnt FROM {$table_conv} GROUP BY current_state", ARRAY_A ) ?: [];
$state_map  = [];
foreach ( $state_rows as $sr ) {
	$state_map[ strtoupper( (string) $sr['current_state'] ) ] = (int) $sr['cnt'];
}
$count_new        = $state_map['NEW'] ?? 0;
$count_browsing   = ( $state_map['BROWSING'] ?? 0 ) + ( $state_map['PRODUCT_INQUIRY'] ?? 0 );
$count_order_flow = ( $state_map['COLLECTING_INFO'] ?? 0 ) + ( $state_map['ORDER_COLLECTION'] ?? 0 ) + ( $state_map['CART'] ?? 0 );
$count_confirm    = $state_map['AWAITING_CONFIRMATION'] ?? 0;
$count_completed  = ( $state_map['COMPLETED'] ?? 0 ) + ( $state_map['ORDER_PLACED'] ?? 0 );

// Semi-circle arc gauge math (radius 100, semi circumference ~314.16)
$arc_r    = 100;
$arc_len  = M_PI * $arc_r;
$g_total  = max( 1, $count_browsing + $count_order_flow + $count_confirm + $count_completed + $count_new );
$seg1_len = round( ( ( $count_browsing + $count_new ) / $g_total ) * $arc_len, 2 );
$seg2_len = round( ( $count_order_flow / $g_total ) * $arc_len, 2 );
$seg3_len = round( ( ( $count_confirm + $count_completed ) / $g_total ) * $arc_len, 2 );

// Recent Conversations
$recent_conversations = $wpdb->get_results(
	"SELECT c.*, 
		(SELECT m.message_text FROM {$table_msg} m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_msg_text,
		(SELECT m.sender_type FROM {$table_msg} m WHERE m.conversation_id = c.id ORDER BY m.id DESC LIMIT 1) AS last_sender
	 FROM {$table_conv} c
	 ORDER BY c.updated_at DESC
	 LIMIT 12",
	ARRAY_A
) ?: [];

// Recent Orders
$recent_orders = $wpdb->get_results( "SELECT * FROM {$table_drafts} ORDER BY updated_at DESC LIMIT 6", ARRAY_A ) ?: [];

// Status Flags & Greeting
$auto_reply_on = AMA_Settings::is_auto_reply_enabled();
$fb_enabled    = (bool) AMA_Settings::get( 'fb_enable' );
$fb_token      = AMA_Settings::get( 'fb_page_access_token' );
$fb_page_id    = AMA_Settings::get( 'fb_page_id' );
$fb_connected  = ( $fb_enabled && ! empty( $fb_token ) );
$ai_provider   = AMA_Settings::get( 'ai_provider', 'gemini' );
$ai_label      = ( 'gemini' === $ai_provider ) ? 'Gemini Flash' : ( ( 'openai' === $ai_provider ) ? 'OpenAI GPT-4o' : ( ( 'ollama' === $ai_provider ) ? 'Ollama Local' : 'Auto Fallback' ) );

$current_user = wp_get_current_user();
$display_name = $current_user->display_name ?: $current_user->user_login ?: __( 'User', 'ai-messenger-automation' );
$greeting_name = ucfirst( $display_name );

// Topbar Right Actions
ob_start();
?>
<button type="button" class="ama-live-pill <?php echo $auto_reply_on ? 'is-on' : 'is-off'; ?>" id="ama-global-auto-reply-btn" data-enabled="<?php echo $auto_reply_on ? '1' : '0'; ?>" title="<?php esc_attr_e( 'Click to toggle AI Auto-Reply ON or OFF', 'ai-messenger-automation' ); ?>">
	<span class="ama-live-dot"></span>
	<span class="ama-toggle-text"><?php echo $auto_reply_on ? esc_html__( 'AI Live', 'ai-messenger-automation' ) : esc_html__( 'AI Paused', 'ai-messenger-automation' ); ?></span>
</button>

<div class="ama-topbar-search">
	<span class="dashicons dashicons-search" aria-hidden="true"></span>
	<input type="search" id="ama-dashboard-search" placeholder="<?php esc_attr_e( 'Search customer, PSID...', 'ai-messenger-automation' ); ?>">
</div>

<button type="button" class="ama-btn ama-btn-coral" id="ama-open-sim-btn">
	<span class="dashicons dashicons-controls-play" aria-hidden="true"></span>
	<span><?php esc_html_e( 'Simulate AI', 'ai-messenger-automation' ); ?></span>
</button>
<?php
$topbar_actions = ob_get_clean();

AMA_Admin::render_shell_start(
	'dashboard',
	/* translators: %s: Logged-in administrator display name. */
	sprintf( __( 'Welcome back, %s', 'ai-messenger-automation' ), $greeting_name ),
	__( 'Monitor Messenger conversations, AI automation performance, and WooCommerce orders', 'ai-messenger-automation' ),
	$topbar_actions
);
?>

<!-- Top Time Filter Bar -->
<?php $dash_base_url = admin_url( 'admin.php?page=ai-messenger-automation' ); ?>
<div class="ama-card" style="padding: 12px 16px;">
	<div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
		<div class="ama-filter-pills" style="margin-top: 0;">
			<?php
			$tf_tabs = [
				'today'     => __( 'Today', 'ai-messenger-automation' ),
				'yesterday' => __( 'Yesterday', 'ai-messenger-automation' ),
				'7d'        => __( '7 Days', 'ai-messenger-automation' ),
				'12d'       => __( '12 Days', 'ai-messenger-automation' ),
				'30d'       => __( '30 Days', 'ai-messenger-automation' ),
				'all'       => __( 'All Time', 'ai-messenger-automation' ),
			];
			foreach ( $tf_tabs as $tk => $tlbl ) :
				?>
				<a href="<?php echo esc_url( add_query_arg( [ 'tf' => $tk ], $dash_base_url ) ); ?>" class="ama-pill <?php echo ( $tf_mode === $tk ) ? 'active' : ''; ?>" style="text-decoration: none;">
					<?php echo esc_html( $tlbl ); ?>
				</a>
			<?php endforeach; ?>
		</div>

		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
			<input type="hidden" name="page" value="ai-messenger-automation">
			<input type="hidden" name="tf" value="custom">
			<input type="date" name="tf_from" value="<?php echo esc_attr( $kpi_from ?: $start_date ); ?>" title="<?php esc_attr_e( 'From Date', 'ai-messenger-automation' ); ?>">
			<span class="ama-cell-muted">&rarr;</span>
			<input type="date" name="tf_to" value="<?php echo esc_attr( $kpi_to ?: $end_date ); ?>" title="<?php esc_attr_e( 'To Date', 'ai-messenger-automation' ); ?>">
			<button type="submit" class="ama-btn ama-btn-outline ama-btn-sm" style="height: 34px;"><?php esc_html_e( 'Apply', 'ai-messenger-automation' ); ?></button>
		</form>
	</div>
</div>

<!-- Row 1: 4-Column Dashdark X KPI Stat Cards -->
<section class="dd-kpi-grid" aria-label="<?php esc_attr_e( 'Key Performance Metrics', 'ai-messenger-automation' ); ?>">
	<article class="dd-kpi-card">
		<div class="dd-kpi-top">
			<span class="dd-kpi-title-wrap">
				<span class="dashicons dashicons-format-chat" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Total Conversations', 'ai-messenger-automation' ); ?></span>
			</span>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-conversations' ) ); ?>" class="dd-kpi-more" title="<?php esc_attr_e( 'View Live Inbox', 'ai-messenger-automation' ); ?>">&bull;&bull;&bull;</a>
		</div>
		<div class="dd-kpi-bottom">
			<span class="dd-kpi-value"><?php echo esc_html( number_format_i18n( $total_conv ) ); ?></span>
			<span class="dd-kpi-badge is-up">
				<?php
				/* translators: %d: Active conversations count. */
				printf( esc_html__( '%d active', 'ai-messenger-automation' ), absint( $active_conv ) );
				?>
			</span>
		</div>
		<div class="dd-kpi-sub">
			<?php
			/* translators: %d: Messages count in last 12 days. */
			printf( esc_html__( '%d messages in last 12 days', 'ai-messenger-automation' ), absint( $total_msgs_12d ) );
			?>
		</div>
	</article>

	<article class="dd-kpi-card is-cyan">
		<div class="dd-kpi-top">
			<span class="dd-kpi-title-wrap">
				<span class="dashicons dashicons-rest-api" aria-hidden="true"></span>
				<span><?php esc_html_e( 'AI-Handled Chats', 'ai-messenger-automation' ); ?></span>
			</span>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-ai-settings' ) ); ?>" class="dd-kpi-more" title="<?php esc_attr_e( 'AI Engine Settings', 'ai-messenger-automation' ); ?>">&bull;&bull;&bull;</a>
		</div>
		<div class="dd-kpi-bottom">
			<span class="dd-kpi-value"><?php echo esc_html( number_format_i18n( $ai_conv ) ); ?></span>
			<span class="dd-kpi-badge is-info">
				<?php
				/* translators: %d: Percentage of chats handled automatically by AI. */
				printf( esc_html__( '%d%% auto', 'ai-messenger-automation' ), absint( $auto_rate ) );
				?>
			</span>
		</div>
		<div class="dd-kpi-sub"><?php echo esc_html( $ai_label ); ?></div>
	</article>

	<article class="dd-kpi-card is-green">
		<div class="dd-kpi-top">
			<span class="dd-kpi-title-wrap">
				<span class="dashicons dashicons-cart" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Orders Placed', 'ai-messenger-automation' ); ?></span>
			</span>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-orders' ) ); ?>" class="dd-kpi-more" title="<?php esc_attr_e( 'View AI Orders', 'ai-messenger-automation' ); ?>">&bull;&bull;&bull;</a>
		</div>
		<div class="dd-kpi-bottom">
			<span class="dd-kpi-value"><?php echo esc_html( number_format_i18n( $total_orders ) ); ?></span>
			<span class="dd-kpi-badge is-up">৳<?php echo esc_html( number_format( $total_revenue, 0 ) ); ?></span>
		</div>
		<div class="dd-kpi-sub">
			<?php
			/* translators: %d: Order drafts created in last 12 days. */
			printf( esc_html__( '%d drafts created in 12 days', 'ai-messenger-automation' ), absint( $total_ord_12d ) );
			?>
		</div>
	</article>

	<article class="dd-kpi-card is-amber">
		<div class="dd-kpi-top">
			<span class="dd-kpi-title-wrap">
				<span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
				<span><?php esc_html_e( 'Needs Attention', 'ai-messenger-automation' ); ?></span>
			</span>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-conversations&filter=human' ) ); ?>" class="dd-kpi-more" title="<?php esc_attr_e( 'Open Takeover Queue', 'ai-messenger-automation' ); ?>">&bull;&bull;&bull;</a>
		</div>
		<div class="dd-kpi-bottom">
			<span class="dd-kpi-value"><?php echo esc_html( number_format_i18n( $human_conv + $pending_drafts ) ); ?></span>
			<span class="dd-kpi-badge <?php echo ( $failed_orders > 0 ) ? 'is-down' : 'is-warn'; ?>">
				<?php
				if ( $failed_orders > 0 ) {
					/* translators: %d: Failed orders count. */
					printf( esc_html__( '%d failed', 'ai-messenger-automation' ), absint( $failed_orders ) );
				} else {
					/* translators: %d: Pending drafts count. */
					printf( esc_html__( '%d pending', 'ai-messenger-automation' ), absint( $pending_drafts ) );
				}
				?>
			</span>
		</div>
		<div class="dd-kpi-sub">
			<?php
			/* translators: 1: Human takeover conversations count, 2: Pending drafts awaiting confirmation. */
			printf( esc_html__( '%1$d human takeover · %2$d awaiting', 'ai-messenger-automation' ), absint( $human_conv ), absint( $pending_drafts ) );
			?>
		</div>
	</article>
</section>

<!-- Row 2: Dashdark X Asymmetric Bento Analytics Grid -->
<section class="dd-bento-grid" aria-label="<?php esc_attr_e( 'Activity Analytics', 'ai-messenger-automation' ); ?>">
	<!-- Left Hero Smooth Area Chart -->
	<div class="dd-card">
		<div class="dd-card-head">
			<div>
				<div class="dd-card-eyebrow"><?php esc_html_e( 'Conversation & AI Reply Trend', 'ai-messenger-automation' ); ?></div>
				<div class="dd-card-metric-row">
					<span class="dd-card-metric"><?php echo esc_html( number_format_i18n( $total_msgs_12d ) ); ?> <?php esc_html_e( 'msgs', 'ai-messenger-automation' ); ?></span>
					<span class="dd-kpi-badge is-up"><?php echo esc_html( $auto_rate ); ?>% <?php esc_html_e( 'AI', 'ai-messenger-automation' ); ?></span>
				</div>
			</div>
			<div style="display:flex; align-items:center; gap:14px; flex-wrap:wrap;">
				<div class="dd-legend">
					<span class="dd-legend-item"><span class="dd-dot dd-dot-magenta"></span><?php esc_html_e( 'Customer', 'ai-messenger-automation' ); ?></span>
					<span class="dd-legend-item"><span class="dd-dot dd-dot-cyan"></span><?php esc_html_e( 'AI Replies', 'ai-messenger-automation' ); ?></span>
				</div>
				<span class="dd-date-pill"><?php esc_html_e( 'Last 12 days', 'ai-messenger-automation' ); ?></span>
			</div>
		</div>

		<div class="dd-chart-box" id="dd-trend-chart-wrap">
			<div class="dd-chart-tooltip" id="dd-chart-tooltip"></div>
			<svg viewBox="0 0 <?php echo esc_attr( $chart_w ); ?> <?php echo esc_attr( $chart_h ); ?>" preserveAspectRatio="xMidYMid meet" role="img" aria-label="<?php esc_attr_e( 'Customer vs AI Replies trend chart', 'ai-messenger-automation' ); ?>">
				<defs>
					<linearGradient id="ddAreaMagenta" x1="0" y1="0" x2="0" y2="1">
						<stop offset="0%" stop-color="#CB3CFF" stop-opacity="0.32"/>
						<stop offset="100%" stop-color="#CB3CFF" stop-opacity="0.01"/>
					</linearGradient>
					<linearGradient id="ddAreaCyan" x1="0" y1="0" x2="0" y2="1">
						<stop offset="0%" stop-color="#00C2FF" stop-opacity="0.28"/>
						<stop offset="100%" stop-color="#00C2FF" stop-opacity="0.01"/>
					</linearGradient>
				</defs>

				<?php for ( $g = 0; $g <= 4; $g++ ) :
					$gy = round( $pad_t + ( ( $plot_h / 4 ) * $g ), 1 );
					$gv = (int) round( $max_line_val * ( 1 - ( $g / 4 ) ) );
					?>
					<line x1="<?php echo esc_attr( $pad_l ); ?>" y1="<?php echo esc_attr( $gy ); ?>" x2="<?php echo esc_attr( $chart_w - $pad_r ); ?>" y2="<?php echo esc_attr( $gy ); ?>" stroke="rgba(126,137,172,0.16)" stroke-dasharray="3 4"/>
					<text x="<?php echo esc_attr( $pad_l - 8 ); ?>" y="<?php echo esc_attr( $gy + 4 ); ?>" text-anchor="end" fill="#7E89AC" font-size="10" font-family="Mona Sans, sans-serif"><?php echo esc_html( $gv ); ?></text>
				<?php endfor; ?>

				<path d="<?php echo esc_attr( $area_in_d ); ?>" fill="url(#ddAreaMagenta)"/>
				<path d="<?php echo esc_attr( $area_ai_d ); ?>" fill="url(#ddAreaCyan)"/>
				<path d="<?php echo esc_attr( $line_in_d ); ?>" fill="none" stroke="#CB3CFF" stroke-width="2.4" stroke-linecap="round"/>
				<path d="<?php echo esc_attr( $line_ai_d ); ?>" fill="none" stroke="#00C2FF" stroke-width="2.2" stroke-linecap="round"/>

				<?php for ( $i = 0; $i < $series_days; $i++ ) :
					$px = $pts_in[ $i ]['x'];
					if ( $i === 0 || $i === $series_days - 1 || $i % 2 === 0 ) : ?>
						<text x="<?php echo esc_attr( $px ); ?>" y="<?php echo esc_attr( $chart_h - 6 ); ?>" text-anchor="middle" fill="#7E89AC" font-size="10" font-family="Mona Sans, sans-serif"><?php echo esc_html( $series_labels[ $i ] ); ?></text>
					<?php endif; ?>
					<circle class="dd-pt-hit" cx="<?php echo esc_attr( $px ); ?>" cy="<?php echo esc_attr( $pts_in[ $i ]['y'] ); ?>" r="3.5" fill="#CB3CFF" stroke="#0B1739" stroke-width="1.5"
						data-label="<?php echo esc_attr( $series_labels[ $i ] ); ?>"
						data-in="<?php echo esc_attr( $series_incoming[ $i ] ); ?>"
						data-ai="<?php echo esc_attr( $series_ai[ $i ] ); ?>"
						data-ord="<?php echo esc_attr( $series_orders[ $i ] ); ?>"
						style="cursor:pointer;"/>
					<circle cx="<?php echo esc_attr( $pts_ai[ $i ]['x'] ); ?>" cy="<?php echo esc_attr( $pts_ai[ $i ]['y'] ); ?>" r="3" fill="#00C2FF" stroke="#0B1739" stroke-width="1.5" style="pointer-events:none;"/>
				<?php endfor; ?>
			</svg>
		</div>
	</div>

	<!-- Right Stacked 2 Mini Cards -->
	<div class="dd-bento-stack">
		<!-- Top Mini Card: Dual Vertical Bar Chart -->
		<div class="dd-card">
			<div class="dd-card-head" style="margin-bottom:8px;">
				<div>
					<div class="dd-card-eyebrow">
						<span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
						<?php esc_html_e( 'Total Revenue', 'ai-messenger-automation' ); ?>
					</div>
					<div class="dd-card-metric-row">
						<span class="dd-card-metric">৳<?php echo esc_html( number_format( $total_revenue, 0 ) ); ?></span>
						<span class="dd-kpi-badge is-up">
							<?php
							/* translators: %d: Total placed orders count. */
							printf( esc_html__( '%d orders', 'ai-messenger-automation' ), absint( $total_orders ) );
							?>
						</span>
					</div>
				</div>
			</div>

			<div class="dd-mini-chart">
				<svg viewBox="0 0 320 96" preserveAspectRatio="none" aria-hidden="true">
					<?php
					$bar_gap = 320 / $series_days;
					for ( $i = 0; $i < $series_days; $i++ ) :
						$bx = round( $i * $bar_gap + 6, 1 );
						$h1 = max( 6, round( ( $series_incoming[ $i ] / $max_bar_val ) * 82, 1 ) );
						$h2 = max( 4, round( ( $series_orders[ $i ] / $max_bar_val ) * 82, 1 ) );
						?>
						<rect x="<?php echo esc_attr( $bx ); ?>" y="<?php echo esc_attr( 88 - $h1 ); ?>" width="5" height="<?php echo esc_attr( $h1 ); ?>" rx="2.5" fill="#CB3CFF"/>
						<rect x="<?php echo esc_attr( $bx + 7 ); ?>" y="<?php echo esc_attr( 88 - $h2 ); ?>" width="5" height="<?php echo esc_attr( $h2 ); ?>" rx="2.5" fill="#00C2FF"/>
					<?php endfor; ?>
				</svg>
			</div>

			<div class="dd-card-foot">
				<span><?php esc_html_e( 'Last 12 days activity', 'ai-messenger-automation' ); ?></span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-analytics' ) ); ?>"><?php esc_html_e( 'View report', 'ai-messenger-automation' ); ?></a>
			</div>
		</div>

		<!-- Bottom Mini Card: Live Sparkline -->
		<div class="dd-card">
			<div class="dd-card-head" style="margin-bottom:8px;">
				<div>
					<div class="dd-card-eyebrow">
						<span class="dashicons dashicons-clock" aria-hidden="true"></span>
						<?php esc_html_e( 'Active Chats', 'ai-messenger-automation' ); ?>
					</div>
					<div class="dd-card-metric-row">
						<span class="dd-card-metric"><?php echo esc_html( number_format_i18n( $active_conv ) ); ?></span>
						<span class="dd-kpi-badge <?php echo $auto_reply_on ? 'is-up' : 'is-down'; ?>">
							<?php echo $auto_reply_on ? esc_html__( 'Live', 'ai-messenger-automation' ) : esc_html__( 'Paused', 'ai-messenger-automation' ); ?>
						</span>
					</div>
				</div>
			</div>

			<div class="dd-mini-chart">
				<svg viewBox="0 0 320 96" preserveAspectRatio="none" aria-hidden="true">
					<?php
					$sp_pts = [];
					$sp_step = 310 / max( 1, $series_days - 1 );
					for ( $i = 0; $i < $series_days; $i++ ) {
						$sx = round( 5 + $i * $sp_step, 1 );
						$sy = round( 84 - ( ( $series_ai[ $i ] / $max_line_val ) * 70 ), 1 );
						$sp_pts[] = "{$sx},{$sy}";
					}
					?>
					<polyline fill="none" stroke="#9A91FB" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round" points="<?php echo esc_attr( implode( ' ', $sp_pts ) ); ?>"/>
				</svg>
			</div>

			<div class="dd-card-foot">
				<span class="dd-legend-item">
					<span class="dd-dot <?php echo $fb_connected ? 'dd-dot-green' : 'dd-dot-amber'; ?>"></span>
					<?php echo $fb_connected ? esc_html__( 'Facebook connected', 'ai-messenger-automation' ) : esc_html__( 'Setup needed', 'ai-messenger-automation' ); ?>
				</span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-conversations' ) ); ?>"><?php esc_html_e( 'Open inbox', 'ai-messenger-automation' ); ?></a>
			</div>
		</div>
	</div>
</section>

<!-- Row 3: Section Title + Split Grid (Stage Arc Gauge & Recent Orders) -->
<div class="dd-section-bar">
	<h2 class="dd-section-title"><?php esc_html_e( 'Operations overview', 'ai-messenger-automation' ); ?></h2>
	<div class="dd-section-actions">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-analytics' ) ); ?>" class="ama-btn ama-btn-outline ama-btn-sm">
			<?php esc_html_e( 'Full Analytics', 'ai-messenger-automation' ); ?>
		</a>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-orders' ) ); ?>" class="ama-btn ama-btn-coral ama-btn-sm">
			<?php esc_html_e( 'Manage Orders', 'ai-messenger-automation' ); ?>
		</a>
	</div>
</div>

<section class="dd-split-grid">
	<!-- Left Card: Signature Dashdark X Semi-Circle Arc Gauge -->
	<div class="dd-card">
		<div class="dd-card-head" style="margin-bottom:4px;">
			<div>
				<div class="dd-card-eyebrow"><?php esc_html_e( 'Pipeline breakdown', 'ai-messenger-automation' ); ?></div>
				<h3 style="margin:0; font-size:16px; font-weight:600; color:var(--dd-n100);"><?php esc_html_e( 'Conversations by stage', 'ai-messenger-automation' ); ?></h3>
			</div>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-conversations' ) ); ?>" class="dd-date-pill"><?php esc_html_e( 'Inbox', 'ai-messenger-automation' ); ?> &rarr;</a>
		</div>

		<div class="dd-gauge-wrap">
			<svg viewBox="0 0 240 135" aria-label="<?php esc_attr_e( 'Conversation stage gauge', 'ai-messenger-automation' ); ?>">
				<path d="M 20 120 A 100 100 0 0 1 220 120" fill="none" stroke="rgba(52,59,79,0.45)" stroke-width="16" stroke-linecap="round"/>
				<?php if ( $total_conv > 0 ) : ?>
					<path d="M 20 120 A 100 100 0 0 1 220 120" fill="none" stroke="#CB3CFF" stroke-width="16" stroke-linecap="round"
						stroke-dasharray="<?php echo esc_attr( $seg1_len . ' ' . ( $arc_len * 2 ) ); ?>"
						stroke-dashoffset="0"/>
					<path d="M 20 120 A 100 100 0 0 1 220 120" fill="none" stroke="#9A91FB" stroke-width="16" stroke-linecap="round"
						stroke-dasharray="<?php echo esc_attr( $seg2_len . ' ' . ( $arc_len * 2 ) ); ?>"
						stroke-dashoffset="<?php echo esc_attr( -$seg1_len ); ?>"/>
					<path d="M 20 120 A 100 100 0 0 1 220 120" fill="none" stroke="#00C2FF" stroke-width="16" stroke-linecap="round"
						stroke-dasharray="<?php echo esc_attr( $seg3_len . ' ' . ( $arc_len * 2 ) ); ?>"
						stroke-dashoffset="<?php echo esc_attr( -( $seg1_len + $seg2_len ) ); ?>"/>
				<?php else : ?>
					<path d="M 20 120 A 100 100 0 0 1 220 120" fill="none" stroke="url(#ddAreaMagenta)" stroke-width="16" stroke-linecap="round"/>
				<?php endif; ?>
			</svg>
			<div class="dd-gauge-center">
				<div class="dd-gauge-value"><?php echo esc_html( number_format_i18n( $total_conv ) ); ?></div>
				<div class="dd-gauge-label"><?php esc_html_e( 'Total conversations', 'ai-messenger-automation' ); ?></div>
			</div>
		</div>

		<div class="dd-gauge-list">
			<div class="dd-gauge-row">
				<span class="dd-legend-item"><span class="dd-dot dd-dot-magenta"></span><?php esc_html_e( 'New & Browsing', 'ai-messenger-automation' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $count_new + $count_browsing ) ); ?></strong>
			</div>
			<div class="dd-gauge-row">
				<span class="dd-legend-item"><span class="dd-dot dd-dot-violet"></span><?php esc_html_e( 'Order Flow', 'ai-messenger-automation' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $count_order_flow ) ); ?></strong>
			</div>
			<div class="dd-gauge-row">
				<span class="dd-legend-item"><span class="dd-dot dd-dot-cyan"></span><?php esc_html_e( 'Confirm & Completed', 'ai-messenger-automation' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $count_confirm + $count_completed ) ); ?></strong>
			</div>
			<div class="dd-gauge-row">
				<span class="dd-legend-item"><span class="dd-dot dd-dot-amber"></span><?php esc_html_e( 'Human Takeover', 'ai-messenger-automation' ); ?></span>
				<strong><?php echo esc_html( number_format_i18n( $human_conv ) ); ?></strong>
			</div>
		</div>
	</div>

	<!-- Right Card: Recent Orders Data Table -->
	<div class="dd-card">
		<div class="dd-card-head">
			<h3 style="margin:0; font-size:16px; font-weight:600; color:var(--dd-n100);"><?php esc_html_e( 'Recent orders', 'ai-messenger-automation' ); ?></h3>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-orders' ) ); ?>" class="dd-date-pill"><?php esc_html_e( 'All Orders', 'ai-messenger-automation' ); ?> &rarr;</a>
		</div>

		<div class="ama-table-wrap">
			<?php if ( empty( $recent_orders ) ) : ?>
				<div class="ama-empty-state">
					<span class="dashicons dashicons-cart"></span>
					<p><?php esc_html_e( 'No orders generated yet. Confirmed Messenger orders will appear here.', 'ai-messenger-automation' ); ?></p>
				</div>
			<?php else : ?>
				<table class="ama-modern-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Order', 'ai-messenger-automation' ); ?></th>
							<th><?php esc_html_e( 'Customer', 'ai-messenger-automation' ); ?></th>
							<th><?php esc_html_e( 'Status', 'ai-messenger-automation' ); ?></th>
							<th style="text-align:right;"><?php esc_html_e( 'Total', 'ai-messenger-automation' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $recent_orders as $ord ) :
							$cust      = json_decode( $ord['customer_details_json'] ?? '[]', true ) ?: [];
							$st        = $ord['status'];
							$tag_class = 'tag-neutral';
							if ( 'placed' === $st ) {
								$tag_class = 'tag-success';
							} elseif ( 'failed' === $st ) {
								$tag_class = 'tag-danger';
							} elseif ( 'awaiting_confirmation' === $st ) {
								$tag_class = 'tag-warning';
							}
							?>
							<tr>
								<td>
									<?php if ( ! empty( $ord['wc_order_id'] ) ) : ?>
										<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $ord['wc_order_id'] . '&action=edit' ) ); ?>" target="_blank" class="ama-cell-strong" style="text-decoration:none;">#<?php echo esc_html( $ord['wc_order_id'] ); ?></a>
									<?php else : ?>
										<span class="ama-cell-strong">#<?php echo esc_html( $ord['id'] ); ?></span>
									<?php endif; ?>
									<div class="ama-cell-muted"><?php echo esc_html( wp_date( 'M j, g:i A', strtotime( $ord['updated_at'] ) ) ); ?></div>
								</td>
								<td>
									<div class="ama-cell-strong"><?php echo esc_html( $cust['name'] ?? __( 'Pending Customer', 'ai-messenger-automation' ) ); ?></div>
									<div class="ama-cell-muted"><?php echo esc_html( $cust['phone'] ?? substr( $ord['psid'], 0, 14 ) ); ?></div>
								</td>
								<td>
									<span class="ama-tag <?php echo esc_attr( $tag_class ); ?>">
										<?php echo esc_html( ucwords( str_replace( '_', ' ', $st ) ) ); ?>
									</span>
								</td>
								<td style="text-align:right;">
									<span class="ama-cell-strong">৳<?php echo esc_html( number_format( (float) $ord['total'], 0 ) ); ?></span>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
	</div>
</section>

<!-- System Health / Alert Strip -->
<?php if ( ! $fb_connected || ! $auto_reply_on || $failed_orders > 0 ) : ?>
	<div class="ama-alert-strip is-warning">
		<div class="ama-alert-text">
			<strong><?php esc_html_e( 'Attention Required:', 'ai-messenger-automation' ); ?></strong>
			<span>
				<?php
				$alerts = [];
				if ( ! $fb_connected ) {
					$alerts[] = __( 'Facebook Page is not connected', 'ai-messenger-automation' );
				}
				if ( ! $auto_reply_on ) {
					$alerts[] = __( 'AI Auto-Reply is currently paused (OFF)', 'ai-messenger-automation' );
				}
				if ( $failed_orders > 0 ) {
					/* translators: %d: Failed WooCommerce order drafts count. */
					$alerts[] = sprintf( __( '%d failed WooCommerce order draft(s) need review', 'ai-messenger-automation' ), absint( $failed_orders ) );
				}
				echo esc_html( implode( ' · ', $alerts ) );
				?>
			</span>
		</div>
		<?php if ( ! $fb_connected ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-facebook-settings' ) ); ?>" class="ama-btn ama-btn-coral ama-btn-sm">
				<?php esc_html_e( 'Connect Facebook', 'ai-messenger-automation' ); ?>
			</a>
		<?php elseif ( $failed_orders > 0 ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-orders&status=failed' ) ); ?>" class="ama-btn ama-btn-coral ama-btn-sm">
				<?php esc_html_e( 'Review Orders', 'ai-messenger-automation' ); ?>
			</a>
		<?php else : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-ai-settings' ) ); ?>" class="ama-btn ama-btn-coral ama-btn-sm">
				<?php esc_html_e( 'AI Settings', 'ai-messenger-automation' ); ?>
			</a>
		<?php endif; ?>
	</div>
<?php else : ?>
	<div class="ama-alert-strip is-healthy">
		<div class="ama-alert-text">
			<strong><?php esc_html_e( 'System Active:', 'ai-messenger-automation' ); ?></strong>
			<span>
				<?php
				printf(
					/* translators: 1: Connected Facebook Page ID, 2: Active AI engine label. */
					esc_html__( 'Facebook Page (%1$s) Connected · %2$s Engine Ready · WooCommerce CRUD Real-time · Confirmation Safeguard Enforced', 'ai-messenger-automation' ),
					esc_html( $fb_page_id ?: 'Active' ),
					esc_html( $ai_label )
				);
				?>
			</span>
		</div>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-facebook-settings' ) ); ?>" class="ama-btn ama-btn-outline ama-btn-sm">
			<?php esc_html_e( 'Diagnostics', 'ai-messenger-automation' ); ?>
		</a>
	</div>
<?php endif; ?>

<!-- Interactive AI Message Simulator (Toggleable) -->
<div class="ama-panel ama-simulator-panel" id="ama-simulator-panel" style="display: none;">
	<div class="ama-panel-header">
		<div>
			<h2 class="ama-panel-title">
				<span class="dashicons dashicons-controls-play" style="color:var(--dd-primary);"></span>
				<?php esc_html_e( 'Interactive AI Message Simulator', 'ai-messenger-automation' ); ?>
			</h2>
			<p class="ama-panel-sub"><?php esc_html_e( 'Test incoming customer messages, AI responses, and WooCommerce product lookup in real-time.', 'ai-messenger-automation' ); ?></p>
		</div>
		<div class="ama-sim-actions" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
			<span class="spinner" id="sim-spinner"></span>
			<button type="button" class="ama-btn ama-btn-coral ama-btn-sm" id="btn-simulate-message">
				<span class="dashicons dashicons-arrow-right-alt"></span> <?php esc_html_e( 'Run Simulation', 'ai-messenger-automation' ); ?>
			</button>
			<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="ama-close-sim-btn">
				<?php esc_html_e( 'Close', 'ai-messenger-automation' ); ?>
			</button>
		</div>
	</div>
	<div class="ama-simulator-input-wrap">
		<input type="text" id="sim-message-input" value="হ্যালো, আপনাদের বাচ্চাদের ফ্রকের কালেকশন ও প্রাইস কত?" placeholder="<?php esc_attr_e( 'Type customer inquiry in Bengali or English...', 'ai-messenger-automation' ); ?>">
	</div>
	<div id="sim-result-box" style="display: none; margin-top: 12px;"></div>
</div>

<!-- Row 4: Full-Width Recent Conversations Table with Stage Filter Pills -->
<div class="ama-panel">
	<div class="ama-panel-header" style="margin-bottom:8px;">
		<div>
			<h2 class="ama-panel-title"><?php esc_html_e( 'Recent Conversations', 'ai-messenger-automation' ); ?></h2>
			<p class="ama-panel-sub"><?php esc_html_e( 'Filter by conversation stage or jump directly into a thread', 'ai-messenger-automation' ); ?></p>
		</div>
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-conversations' ) ); ?>" class="ama-btn ama-btn-outline ama-btn-sm">
			<?php esc_html_e( 'Full Inbox', 'ai-messenger-automation' ); ?> &rarr;
		</a>
	</div>

	<div class="ama-filter-pills" id="ama-stage-filters" style="margin-bottom: 16px;">
		<button type="button" class="ama-pill active" data-filter="all">
			<?php
			/* translators: %d: Total conversations count. */
			printf( esc_html__( 'All (%d)', 'ai-messenger-automation' ), absint( $total_conv ) );
			?>
		</button>
		<button type="button" class="ama-pill" data-filter="NEW">
			<?php
			/* translators: %d: New conversations count. */
			printf( esc_html__( 'New (%d)', 'ai-messenger-automation' ), absint( $count_new ) );
			?>
		</button>
		<button type="button" class="ama-pill" data-filter="BROWSING">
			<?php
			/* translators: %d: Browsing stage conversations count. */
			printf( esc_html__( 'Browsing (%d)', 'ai-messenger-automation' ), absint( $count_browsing ) );
			?>
		</button>
		<button type="button" class="ama-pill" data-filter="ORDER_FLOW">
			<?php
			/* translators: %d: Order flow conversations count. */
			printf( esc_html__( 'Order Flow (%d)', 'ai-messenger-automation' ), absint( $count_order_flow ) );
			?>
		</button>
		<button type="button" class="ama-pill" data-filter="AWAITING_CONFIRMATION">
			<?php
			/* translators: %d: Awaiting confirmation conversations count. */
			printf( esc_html__( 'Awaiting Confirm (%d)', 'ai-messenger-automation' ), absint( $count_confirm ) );
			?>
		</button>
		<button type="button" class="ama-pill" data-filter="COMPLETED">
			<?php
			/* translators: %d: Completed conversations count. */
			printf( esc_html__( 'Completed (%d)', 'ai-messenger-automation' ), absint( $count_completed ) );
			?>
		</button>
		<button type="button" class="ama-pill" data-filter="HUMAN">
			<?php
			/* translators: %d: Human takeover conversations count. */
			printf( esc_html__( 'Human Takeover (%d)', 'ai-messenger-automation' ), absint( $human_conv ) );
			?>
		</button>
	</div>

	<div class="ama-table-wrap">
		<?php if ( empty( $recent_conversations ) ) : ?>
			<div class="ama-empty-state">
				<span class="dashicons dashicons-format-chat"></span>
				<p><?php esc_html_e( 'No conversations recorded yet. Connect Facebook or click "Simulate AI" above to test.', 'ai-messenger-automation' ); ?></p>
			</div>
		<?php else : ?>
			<table class="ama-modern-table" id="ama-dashboard-conv-table">
				<thead>
					<tr>
						<th style="width: 100px;"><?php esc_html_e( 'Conv #', 'ai-messenger-automation' ); ?></th>
						<th style="width: 190px;"><?php esc_html_e( 'Customer', 'ai-messenger-automation' ); ?></th>
						<th><?php esc_html_e( 'Latest Message & Context', 'ai-messenger-automation' ); ?></th>
						<th style="width: 170px;"><?php esc_html_e( 'Stage & Mode', 'ai-messenger-automation' ); ?></th>
						<th style="width: 120px;"><?php esc_html_e( 'Updated', 'ai-messenger-automation' ); ?></th>
						<th style="width: 120px; text-align: right;"><?php esc_html_e( 'Actions', 'ai-messenger-automation' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $recent_conversations as $c ) :
						$state_upper = strtoupper( (string) ( $c['current_state'] ?? 'NEW' ) );
						$is_human    = ! empty( $c['human_takeover'] );
						$filter_tag  = $state_upper;
						if ( in_array( $state_upper, [ 'PRODUCT_INQUIRY', 'BROWSING' ], true ) ) {
							$filter_tag = 'BROWSING';
						} elseif ( in_array( $state_upper, [ 'COLLECTING_INFO', 'ORDER_COLLECTION', 'CART' ], true ) ) {
							$filter_tag = 'ORDER_FLOW';
						} elseif ( in_array( $state_upper, [ 'COMPLETED', 'ORDER_PLACED' ], true ) ) {
							$filter_tag = 'COMPLETED';
						}
						$msg_preview = ! empty( $c['last_msg_text'] ) ? wp_trim_words( $c['last_msg_text'], 18, '…' ) : __( 'No messages yet', 'ai-messenger-automation' );
						$sender_tag  = ( 'customer' === ( $c['last_sender'] ?? '' ) ) ? __( 'Customer:', 'ai-messenger-automation' ) : __( 'AI:', 'ai-messenger-automation' );
						?>
						<tr class="ama-conv-row-item"
							data-stage="<?php echo esc_attr( $filter_tag ); ?>"
							data-human="<?php echo $is_human ? '1' : '0'; ?>"
							data-search="<?php echo esc_attr( strtolower( ( $c['customer_name'] ?? '' ) . ' ' . ( $c['psid'] ?? '' ) . ' ' . $msg_preview ) ); ?>">
							<td>
								<div class="ama-cell-strong">#<?php echo esc_html( $c['id'] ); ?></div>
								<div class="ama-cell-muted"><?php echo esc_html( strtoupper( $c['preferred_language'] ?: 'BN' ) ); ?></div>
							</td>
							<td>
								<div class="ama-cell-strong"><?php echo esc_html( $c['customer_name'] ?: __( 'Guest Customer', 'ai-messenger-automation' ) ); ?></div>
								<div class="ama-cell-muted"><?php echo esc_html( substr( $c['psid'], 0, 14 ) ); ?>…</div>
							</td>
							<td>
								<div class="ama-msg-preview">
									<span class="ama-sender-prefix"><?php echo esc_html( $sender_tag ); ?></span>
									<?php echo esc_html( $msg_preview ); ?>
								</div>
							</td>
							<td>
								<div class="ama-pill-stack" style="display:flex; flex-direction:column; gap:5px; align-items:flex-start;">
									<span class="ama-tag tag-neutral"><?php echo esc_html( ucwords( strtolower( str_replace( '_', ' ', $state_upper ) ) ) ); ?></span>
									<?php if ( $is_human ) : ?>
										<span class="ama-tag tag-warning"><?php esc_html_e( 'Human Takeover', 'ai-messenger-automation' ); ?></span>
									<?php else : ?>
										<span class="ama-tag tag-success"><?php esc_html_e( 'AI Active', 'ai-messenger-automation' ); ?></span>
									<?php endif; ?>
								</div>
							</td>
							<td>
								<div class="ama-cell-muted">
									<?php echo esc_html( human_time_diff( strtotime( $c['updated_at'] ), current_time( 'timestamp' ) ) . ' ago' ); ?>
								</div>
							</td>
							<td style="text-align: right;">
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-conversations&open_conv=' . $c['id'] ) ); ?>" class="ama-btn ama-btn-coral ama-btn-xs">
									<?php esc_html_e( 'View Thread', 'ai-messenger-automation' ); ?>
								</a>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
</div>

<?php AMA_Admin::render_shell_end(); ?>

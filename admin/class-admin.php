<?php
/**
 * Admin controller, menus, assets enqueue, and AJAX endpoints.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.Security.NonceVerification.Recommended -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Admin {

	/**
	 * Initialize admin hooks.
	 */
	public function init(): void {
		add_action( 'admin_menu', [ $this, 'register_admin_menus' ] );
		add_action( 'admin_bar_menu', [ $this, 'register_admin_bar_item' ], 85 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'admin_init', [ $this, 'maybe_render_standalone_portal' ], 20 );
		add_action( 'admin_footer', [ __CLASS__, 'render_global_chat_widget' ] );

		// AJAX handlers
		add_action( 'wp_ajax_ama_save_settings', [ $this, 'ajax_save_settings' ] );
		add_action( 'wp_ajax_ama_test_facebook', [ $this, 'ajax_test_facebook' ] );
		add_action( 'wp_ajax_ama_test_ai', [ $this, 'ajax_test_ai' ] );
		add_action( 'wp_ajax_ama_fetch_live_models', [ $this, 'ajax_fetch_live_models' ] );
		add_action( 'wp_ajax_ama_toggle_takeover', [ $this, 'ajax_toggle_takeover' ] );
		add_action( 'wp_ajax_ama_send_manual_message', [ $this, 'ajax_send_manual_message' ] );
		add_action( 'wp_ajax_ama_retry_order', [ $this, 'ajax_retry_order' ] );
		add_action( 'wp_ajax_ama_clear_logs', [ $this, 'ajax_clear_logs' ] );
		add_action( 'wp_ajax_ama_get_conversation_messages', [ $this, 'ajax_get_conversation_messages' ] );
		add_action( 'wp_ajax_ama_simulate_test_message', [ $this, 'ajax_simulate_test_message' ] );
		add_action( 'wp_ajax_ama_refresh_webhook_diagnostics', [ $this, 'ajax_refresh_webhook_diagnostics' ] );
		add_action( 'wp_ajax_ama_toggle_auto_reply', [ $this, 'ajax_toggle_auto_reply' ] );
		add_action( 'wp_ajax_ama_poll_inbox', [ $this, 'ajax_poll_inbox' ] );
		add_action( 'wp_ajax_ama_analyze_chat_order', [ $this, 'ajax_analyze_chat_order' ] );
		add_action( 'wp_ajax_ama_confirm_chat_order', [ $this, 'ajax_confirm_chat_order' ] );
		add_action( 'wp_ajax_ama_generate_chat_magic_link', [ $this, 'ajax_generate_chat_magic_link' ] );
		add_action( 'wp_ajax_ama_bulk_analyze_chats', [ $this, 'ajax_bulk_analyze_chats' ] );
		add_action( 'wp_ajax_ama_save_dress_item', [ $this, 'ajax_save_dress_item' ] );
		add_action( 'wp_ajax_ama_update_dress_item', [ $this, 'ajax_update_dress_item' ] );
		add_action( 'wp_ajax_ama_delete_dress_item', [ $this, 'ajax_delete_dress_item' ] );
		add_action( 'wp_ajax_ama_save_strict_instructions', [ $this, 'ajax_save_strict_instructions' ] );
		add_action( 'wp_ajax_ama_save_system_prompt', [ $this, 'ajax_save_system_prompt' ] );
		add_action( 'wp_ajax_ama_train_ai_brain', [ $this, 'ajax_train_ai_brain' ] );
		add_action( 'wp_ajax_ama_save_ai_brain', [ $this, 'ajax_save_ai_brain' ] );
		add_action( 'wp_ajax_ama_toggle_auto_learn', [ $this, 'ajax_toggle_auto_learn' ] );
		add_action( 'wp_ajax_ama_add_dress_type', [ $this, 'ajax_add_dress_type' ] );
		add_action( 'wp_ajax_ama_send_broadcast', [ $this, 'ajax_send_broadcast' ] );
		add_action( 'wp_ajax_ama_check_new_messages', [ $this, 'ajax_check_new_messages' ] );
		add_action( 'wp_ajax_ama_mark_all_read', [ $this, 'ajax_mark_all_read' ] );
		add_action( 'wp_ajax_ama_sync_wc_catalog', [ $this, 'ajax_sync_wc_catalog' ] );
	}

	/**
	 * Register Chatbot icon & quick menu in the WordPress top Admin Bar (right after "+ New").
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar
	 */
	public function register_admin_bar_item( $wp_admin_bar ): void {
		if ( ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		global $wpdb;
		$table_conv        = $wpdb->prefix . 'ama_conversations';
		$needs_human_count = 0;

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_conv ) ) === $table_conv ) {
			$since_24h         = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - DAY_IN_SECONDS );
			$cleared_at        = (string) get_option( 'ama_sidebar_badges_cleared_at', '' );
			$badge_since       = ( $cleared_at && $cleared_at > $since_24h ) ? $cleared_at : $since_24h;
			$needs_human_count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table_conv} WHERE human_takeover = 1 AND current_state = 'HUMAN_HANDOVER' AND COALESCE(last_message_at, updated_at) >= %s",
					$badge_since
				)
			);
		}

		$badge_html = $needs_human_count > 0
			? sprintf( '<span id="ama-ab-nh-badge" class="ama-ab-badge ama-blink-alert">%d!</span>', $needs_human_count )
			: '<span id="ama-ab-nh-badge" class="ama-ab-badge" style="display:none;">0</span>';

		$title = sprintf(
			'<span class="ab-icon dashicons dashicons-format-chat ama-ab-chat-icon" aria-hidden="true"></span><span class="ab-label">%s</span>%s',
			esc_html__( 'AI Bot', 'ai-messenger-automation' ),
			$badge_html
		);

		$wp_admin_bar->add_node( [
			'id'    => 'ama-chatbot-topbar',
			'title' => $title,
			'href'  => admin_url( 'admin.php?page=ai-messenger-automation' ),
			'meta'  => [
				'title' => __( 'Open AI Bot Dashboard', 'ai-messenger-automation' ),
			],
		] );

		$wp_admin_bar->add_node( [
			'parent' => 'ama-chatbot-topbar',
			'id'     => 'ama-chatbot-inbox',
			'title'  => $needs_human_count > 0
				/* translators: %d: Number of conversations needing human attention. */
				? sprintf( esc_html__( 'Live Inbox (%d Needs Human)', 'ai-messenger-automation' ), absint( $needs_human_count ) )
				: esc_html__( 'Live Inbox', 'ai-messenger-automation' ),
			'href'   => admin_url( 'admin.php?page=ama-conversations' ),
		] );

		$wp_admin_bar->add_node( [
			'parent' => 'ama-chatbot-topbar',
			'id'     => 'ama-chatbot-orders',
			'title'  => esc_html__( 'AI Orders', 'ai-messenger-automation' ),
			'href'   => admin_url( 'admin.php?page=ama-orders' ),
		] );

		$wp_admin_bar->add_node( [
			'parent' => 'ama-chatbot-topbar',
			'id'     => 'ama-chatbot-catalog',
			'title'  => esc_html__( 'Catalog & AI Train', 'ai-messenger-automation' ),
			'href'   => admin_url( 'admin.php?page=ama-dress-catalog' ),
		] );

		$wp_admin_bar->add_node( [
			'parent' => 'ama-chatbot-topbar',
			'id'     => 'ama-chatbot-settings',
			'title'  => esc_html__( 'AI Engine', 'ai-messenger-automation' ),
			'href'   => admin_url( 'admin.php?page=ama-ai-settings' ),
		] );
	}

	/**
	 * Register Admin Menus.
	 */
	public function register_admin_menus(): void {
		$capability = 'manage_options';

		// Main Menu
		add_menu_page(
			__( 'AI Bot', 'ai-messenger-automation' ),
			__( 'AI Bot', 'ai-messenger-automation' ),
			$capability,
			'ai-messenger-automation',
			[ $this, 'render_dashboard_page' ],
			'dashicons-format-chat',
			56
		);

		// Register sub-pages hidden from the WP sidebar hover flyout (all URLs & permissions remain valid inside the AI Bot portal).
		add_submenu_page(
			null,
			__( 'Conversations - AI Bot', 'ai-messenger-automation' ),
			__( 'Live Inbox', 'ai-messenger-automation' ),
			$capability,
			'ama-conversations',
			[ $this, 'render_conversations_page' ]
		);

		add_submenu_page(
			null,
			__( 'Orders - AI Bot', 'ai-messenger-automation' ),
			__( 'AI Orders', 'ai-messenger-automation' ),
			$capability,
			'ama-orders',
			[ $this, 'render_orders_page' ]
		);

		add_submenu_page(
			null,
			__( 'Analytics - AI Bot', 'ai-messenger-automation' ),
			__( 'Analytics', 'ai-messenger-automation' ),
			$capability,
			'ama-analytics',
			[ $this, 'render_analytics_page' ]
		);

		add_submenu_page(
			null,
			__( 'Follow-up & Promo - AI Bot', 'ai-messenger-automation' ),
			__( 'Follow-up & Promo', 'ai-messenger-automation' ),
			$capability,
			'ama-campaigns',
			[ $this, 'render_campaigns_page' ]
		);

		add_submenu_page(
			null,
			__( 'Facebook & Webhooks - AI Bot', 'ai-messenger-automation' ),
			__( 'Facebook & Webhooks', 'ai-messenger-automation' ),
			$capability,
			'ama-facebook-settings',
			[ $this, 'render_facebook_settings_page' ]
		);

		add_submenu_page(
			null,
			__( 'AI Engine - AI Bot', 'ai-messenger-automation' ),
			__( 'AI Engine', 'ai-messenger-automation' ),
			$capability,
			'ama-ai-settings',
			[ $this, 'render_ai_settings_page' ]
		);

		add_submenu_page(
			null,
			__( 'Catalog & AI Train - AI Bot', 'ai-messenger-automation' ),
			__( 'Catalog & AI Train', 'ai-messenger-automation' ),
			$capability,
			'ama-dress-catalog',
			[ $this, 'render_dress_catalog_page' ]
		);

		add_submenu_page(
			null,
			__( 'Order Rules - AI Bot', 'ai-messenger-automation' ),
			__( 'Order Rules', 'ai-messenger-automation' ),
			$capability,
			'ama-order-settings',
			[ $this, 'render_order_settings_page' ]
		);

		add_submenu_page(
			null,
			__( 'System Logs - AI Bot', 'ai-messenger-automation' ),
			__( 'System Logs', 'ai-messenger-automation' ),
			$capability,
			'ama-logs',
			[ $this, 'render_logs_page' ]
		);

		add_submenu_page(
			null,
			__( 'Help & Documentation - AI Bot', 'ai-messenger-automation' ),
			__( 'Help & Docs', 'ai-messenger-automation' ),
			$capability,
			'ama-documentation',
			[ $this, 'render_documentation_page' ]
		);
	}

	/**
	 * Enqueue Admin Styles and Scripts on our plugin pages.
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Load lightweight global chat widget assets on ALL WP Admin pages for logged-in admins
		self::enqueue_global_chat_widget_assets();
	}

	/**
	 * Enqueue chat widget CSS/JS globally for logged-in admins (WP Admin + Frontend).
	 */
	public static function enqueue_global_chat_widget_assets(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$css_path      = AMA_PLUGIN_DIR . 'assets/css/admin.css';
		$theme_path    = AMA_PLUGIN_DIR . 'assets/css/dashdark-theme.css';
		$js_path       = AMA_PLUGIN_DIR . 'assets/js/admin.js';
		$css_ver       = file_exists( $css_path ) ? (string) filemtime( $css_path ) : AMA_VERSION;
		$theme_ver     = file_exists( $theme_path ) ? (string) filemtime( $theme_path ) : AMA_VERSION;
		$js_ver        = file_exists( $js_path ) ? (string) filemtime( $js_path ) : AMA_VERSION;

		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style(
			'ama-font-mona-sans',
			'https://fonts.googleapis.com/css2?family=Mona+Sans:ital,wght@0,400;0,500;0,600;0,700;1,400&display=swap',
			[],
			AMA_VERSION
		);
		wp_enqueue_style(
			'ama-admin-css',
			AMA_PLUGIN_URL . 'assets/css/admin.css',
			[ 'dashicons', 'ama-font-mona-sans' ],
			$css_ver
		);
		if ( file_exists( $theme_path ) ) {
			wp_enqueue_style(
				'ama-dashdark-theme',
				AMA_PLUGIN_URL . 'assets/css/dashdark-theme.css',
				[ 'ama-admin-css' ],
				$theme_ver
			);
		}

		wp_enqueue_script(
			'ama-admin-js',
			AMA_PLUGIN_URL . 'assets/js/admin.js',
			[ 'jquery' ],
			$js_ver,
			true
		);

		wp_localize_script( 'ama-admin-js', 'amaAdmin', [
			'ajaxUrl'              => admin_url( 'admin-ajax.php' ),
			'nonce'                => wp_create_nonce( 'ama_admin_nonce' ),
			'inboxUrl'             => admin_url( 'admin.php?page=ama-conversations' ),
			'notificationsEnabled' => (int) AMA_Settings::get( 'enable_notifications', 1 ),
			'notificationSound'    => (int) AMA_Settings::get( 'enable_notification_sound', 1 ),
			'i18n'                 => [
				'saving'       => __( 'Saving...', 'ai-messenger-automation' ),
				'saved'        => __( 'Settings saved successfully!', 'ai-messenger-automation' ),
				'testing'      => __( 'Testing connection...', 'ai-messenger-automation' ),
				'confirmClear' => __( 'Are you sure you want to clear logs?', 'ai-messenger-automation' ),
				'sending'      => __( 'Sending...', 'ai-messenger-automation' ),
			],
			'defaultPrompt' => AMA_Settings::get_default_system_prompt(),
		] );
	}

	/**
	 * Render global floating chat icon, mini-chat popup, and live banner for logged-in admins.
	 */
	public static function render_global_chat_widget(): void {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<!-- Global Responsive Live Notification Banner & Floating Bubble -->
		<div id="ama-live-banner" class="ama-live-banner" style="display: none;">
			<div class="ama-live-banner-icon"><span class="dashicons dashicons-format-chat"></span></div>
			<div class="ama-live-banner-body">
				<div class="ama-live-banner-title" id="ama-banner-name">New Message</div>
				<div class="ama-live-banner-text" id="ama-banner-text"></div>
			</div>
			<div class="ama-live-banner-actions">
				<a href="#" id="ama-banner-open-link" class="ama-btn ama-btn-coral ama-btn-xs"><?php esc_html_e( 'Open', 'ai-messenger-automation' ); ?></a>
				<button type="button" id="ama-banner-close" class="ama-banner-close-btn" aria-label="Close">&times;</button>
			</div>
		</div>

		<button type="button" id="ama-live-bubble" class="ama-live-bubble" data-conv-id="" data-psid="" data-name="" title="<?php esc_attr_e( 'Messenger Quick Chat', 'ai-messenger-automation' ); ?>">
			<span class="dashicons dashicons-format-chat"></span>
			<span class="ama-live-bubble-count" id="ama-live-bubble-count" style="display: none;">0</span>
		</button>

		<!-- Facebook-Style Expandable Mini Chat Popup -->
		<div id="ama-mini-chat-popup" class="ama-mini-chat-popup" style="display: none;">
			<div class="ama-mini-chat-header">
				<div class="ama-mini-chat-user">
					<span class="ama-mini-chat-avatar" id="ama-mini-avatar">CU</span>
					<div>
						<div class="ama-mini-chat-name" id="ama-mini-name">Customer</div>
						<div class="ama-mini-chat-sub"><?php esc_html_e( 'Messenger Chat', 'ai-messenger-automation' ); ?></div>
					</div>
				</div>
				<div class="ama-mini-chat-actions">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-conversations' ) ); ?>" id="ama-mini-open-full" class="ama-mini-icon-btn" title="<?php esc_attr_e( 'Open in Full Inbox', 'ai-messenger-automation' ); ?>">
						<span class="dashicons dashicons-external"></span>
					</a>
					<button type="button" id="ama-mini-close-btn" class="ama-mini-icon-btn" title="<?php esc_attr_e( 'Minimize', 'ai-messenger-automation' ); ?>">&minus;</button>
				</div>
			</div>
			<div class="ama-mini-chat-body" id="ama-mini-chat-body">
				<div class="ama-mini-chat-thread" id="ama-mini-chat-thread"></div>
			</div>
			<form id="ama-mini-reply-form" class="ama-mini-chat-composer">
				<input type="text" id="ama-mini-reply-input" placeholder="<?php esc_attr_e( 'Write a reply...', 'ai-messenger-automation' ); ?>" autocomplete="off">
				<button type="submit" class="ama-btn ama-btn-coral ama-btn-xs" id="ama-mini-send-btn">
					<span class="dashicons dashicons-arrow-right-alt"></span>
				</button>
			</form>
		</div>
		<?php
	}

	/**
	 * Render all plugin pages as a standalone full-screen portal (separate from WP Admin chrome).
	 */
	public function maybe_render_standalone_portal(): void {
		if ( ! is_admin() || wp_doing_ajax() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$page = sanitize_key( $_GET['page'] ?? '' );
		$routes = [
			'ai-messenger-automation' => [ 'callback' => 'render_dashboard_page',         'title' => __( 'Dashboard — AI Bot', 'ai-messenger-automation' ) ],
			'ama-conversations'       => [ 'callback' => 'render_conversations_page',     'title' => __( 'Live Inbox — AI Bot', 'ai-messenger-automation' ) ],
			'ama-orders'              => [ 'callback' => 'render_orders_page',            'title' => __( 'AI Orders — AI Bot', 'ai-messenger-automation' ) ],
			'ama-analytics'           => [ 'callback' => 'render_analytics_page',         'title' => __( 'Analytics — AI Bot', 'ai-messenger-automation' ) ],
			'ama-campaigns'           => [ 'callback' => 'render_campaigns_page',         'title' => __( 'Follow-up & Broadcast — AI Bot', 'ai-messenger-automation' ) ],
			'ama-facebook-settings'   => [ 'callback' => 'render_facebook_settings_page', 'title' => __( 'Facebook Setup — AI Bot', 'ai-messenger-automation' ) ],
			'ama-ai-settings'         => [ 'callback' => 'render_ai_settings_page',       'title' => __( 'AI Engine — AI Bot', 'ai-messenger-automation' ) ],
			'ama-dress-catalog'       => [ 'callback' => 'render_dress_catalog_page',     'title' => __( 'Catalog & AI Train — AI Bot', 'ai-messenger-automation' ) ],
			'ama-order-settings'      => [ 'callback' => 'render_order_settings_page',    'title' => __( 'Order Settings — AI Bot', 'ai-messenger-automation' ) ],
			'ama-logs'                => [ 'callback' => 'render_logs_page',              'title' => __( 'Logs & Diagnostics — AI Bot', 'ai-messenger-automation' ) ],
			'ama-documentation'       => [ 'callback' => 'render_documentation_page',     'title' => __( 'Help & Docs — AI Bot', 'ai-messenger-automation' ) ],
		];

		if ( ! isset( $routes[ $page ] ) ) {
			return;
		}

		wp_enqueue_style( 'dashicons' );
		$this->enqueue_assets( 'toplevel_page_ai-messenger-automation' );

		$callback = $routes[ $page ]['callback'];
		$doc_title = $routes[ $page ]['title'];
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?php echo esc_html( $doc_title ); ?></title>
	<?php if ( function_exists( 'wp_site_icon' ) ) { wp_site_icon(); } ?>
	<script>
	(function(){try{if(localStorage.getItem('ama_theme_mode')==='light'){document.documentElement.classList.add('ama-theme-light');}}catch(e){}})();
	</script>
	<link rel="preconnect" href="https://fonts.googleapis.com">
	<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
	<?php
	wp_print_styles( [ 'dashicons', 'ama-font-mona-sans', 'ama-admin-css', 'ama-dashdark-theme' ] );
	wp_print_head_scripts();
	?>
</head>
<body class="ama-standalone-body">
	<?php $this->$callback(); ?>
	<?php wp_print_footer_scripts(); ?>
</body>
</html>
		<?php
		exit;
	}

	// Render Page Callbacks
	public function render_dashboard_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/dashboard.php';
	}

	/**
	 * Render the modern SaaS App Shell start (dark sidebar + warm cream main canvas).
	 *
	 * @param string $active_tab Active page slug key.
	 * @param string $title      Page title.
	 * @param string $subtitle   Page subtitle.
	 * @param string $actions    Optional HTML for top-right header actions.
	 */
	public static function render_shell_start( string $active_tab = 'dashboard', string $title = '', string $subtitle = '', string $actions = '' ): void {
		global $wpdb;

		$table_conv   = $wpdb->prefix . 'ama_conversations';
		$table_drafts = $wpdb->prefix . 'ama_order_drafts';
		$table_logs   = $wpdb->prefix . 'ama_logs';

		$since_24h   = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - DAY_IN_SECONDS );
		$cleared_at  = (string) get_option( 'ama_sidebar_badges_cleared_at', '' );
		$badge_since = ( $cleared_at && $cleared_at > $since_24h ) ? $cleared_at : $since_24h;

		$conv_count        = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_conv} WHERE COALESCE(last_message_at, updated_at) >= %s", $badge_since ) );
		$needs_human_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_conv} WHERE human_takeover = 1 AND current_state = 'HUMAN_HANDOVER' AND COALESCE(last_message_at, updated_at) >= %s", $badge_since ) );
		$orders_count      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_drafts} WHERE created_at >= %s", $badge_since ) );
		$error_count       = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_logs} WHERE level = 'error' AND created_at >= %s", $badge_since ) );

		$current_user = wp_get_current_user();
		$display_name = $current_user->display_name ?: $current_user->user_login ?: 'Admin';
		$avatar_url   = get_avatar_url( $current_user->ID, [ 'size' => 64 ] );
		$user_role    = ! empty( $current_user->roles ) ? ucfirst( str_replace( '_', ' ', $current_user->roles[0] ) ) : 'Website Admin';

		$dashboard_group = [
			'dashboard' => [
				'title' => __( 'Overview', 'ai-messenger-automation' ),
				'icon'  => 'dashicons-grid-view',
				'page'  => 'ai-messenger-automation',
			],
			'analytics' => [
				'title' => __( 'Analytics', 'ai-messenger-automation' ),
				'icon'  => 'dashicons-chart-bar',
				'page'  => 'ama-analytics',
			],
			'conversations' => [
				'title'      => __( 'Live Inbox', 'ai-messenger-automation' ),
				'icon'       => 'dashicons-format-chat',
				'page'       => 'ama-conversations',
				'badge'      => $needs_human_count > 0 ? $needs_human_count . '!' : ( $conv_count > 0 ? $conv_count : null ),
				'badge_type' => $needs_human_count > 0 ? 'warning ama-blink-alert' : 'neutral',
			],
			'orders' => [
				'title'      => __( 'AI Orders', 'ai-messenger-automation' ),
				'icon'       => 'dashicons-cart',
				'page'       => 'ama-orders',
				'badge'      => $orders_count > 0 ? $orders_count : null,
				'badge_type' => 'neutral',
			],
		];

		$nav_groups = [
			__( 'AUTOMATION', 'ai-messenger-automation' ) => [
				'campaigns' => [
					'title' => __( 'Follow-up & Promo', 'ai-messenger-automation' ),
					'icon'  => 'dashicons-megaphone',
					'page'  => 'ama-campaigns',
				],
				'dress-catalog' => [
					'title' => __( 'Catalog & AI Train', 'ai-messenger-automation' ),
					'icon'  => 'dashicons-format-image',
					'page'  => 'ama-dress-catalog',
				],
			],
			__( 'CONFIGURATION', 'ai-messenger-automation' ) => [
				'ai-settings' => [
					'title' => __( 'AI Engine', 'ai-messenger-automation' ),
					'icon'  => 'dashicons-rest-api',
					'page'  => 'ama-ai-settings',
				],
				'facebook-settings' => [
					'title' => __( 'Facebook & Webhooks', 'ai-messenger-automation' ),
					'icon'  => 'dashicons-facebook',
					'page'  => 'ama-facebook-settings',
				],
				'order-settings' => [
					'title' => __( 'Order Settings', 'ai-messenger-automation' ),
					'icon'  => 'dashicons-admin-settings',
					'page'  => 'ama-order-settings',
				],
			],
			__( 'SYSTEM', 'ai-messenger-automation' ) => [
				'logs' => [
					'title'      => __( 'Logs & Diagnostics', 'ai-messenger-automation' ),
					'icon'       => 'dashicons-list-view',
					'page'       => 'ama-logs',
					'badge'      => $error_count > 0 ? $error_count : null,
					'badge_type' => 'danger',
				],
				'documentation' => [
					'title' => __( 'Help & Docs', 'ai-messenger-automation' ),
					'icon'  => 'dashicons-book-alt',
					'page'  => 'ama-documentation',
				],
			],
		];

		// Dynamic site branding (white-label ready: take clean brand name before any '|' suffix)
		$raw_site_name = trim( (string) get_bloginfo( 'name' ) );
		$brand_parts   = explode( '|', $raw_site_name );
		$clean_brand   = trim( $brand_parts[0] ?? '' );
		$clean_brand   = trim( preg_replace( '/\s*plugin\s*development\s*/i', '', $clean_brand ) );
		if ( '' === $clean_brand ) {
			$clean_brand = __( 'Store', 'ai-messenger-automation' );
		}
		$site_name     = $clean_brand . ' | ' . __( 'AI Bot', 'ai-messenger-automation' );
		$site_logo_url  = '';
		$custom_logo_id = get_theme_mod( 'custom_logo' );
		if ( $custom_logo_id ) {
			$site_logo_url = (string) wp_get_attachment_image_url( $custom_logo_id, 'thumbnail' );
		}
		if ( '' === $site_logo_url && function_exists( 'get_site_icon_url' ) ) {
			$site_logo_url = (string) get_site_icon_url( 64 );
		}
		?>
		<div class="wrap ama-wrap ama-app-shell ama-dashdark" id="ama-app-shell">
			<aside class="ama-sidebar" id="ama-sidebar" aria-label="<?php esc_attr_e( 'Main Navigation', 'ai-messenger-automation' ); ?>">
				<div class="ama-sidebar-brand">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=ai-messenger-automation' ) ); ?>" class="ama-brand-left">
						<div class="ama-brand-logo <?php echo $site_logo_url ? 'has-site-logo' : ''; ?>" aria-hidden="true">
							<?php if ( $site_logo_url ) : ?>
								<img src="<?php echo esc_url( $site_logo_url ); ?>" alt="<?php echo esc_attr( $site_name ); ?>" style="width: 30px; height: 30px; border-radius: 8px; object-fit: cover; display: block;">
							<?php else : ?>
								<svg width="26" height="26" viewBox="0 0 28 28" fill="none" xmlns="http://www.w3.org/2000/svg">
									<defs>
										<linearGradient id="amaLogoGrad" x1="0" y1="0" x2="28" y2="28" gradientUnits="userSpaceOnUse">
											<stop stop-color="#CB3CFF"/>
											<stop offset="1" stop-color="#00C2FF"/>
										</linearGradient>
									</defs>
									<rect width="28" height="28" rx="8" fill="url(#amaLogoGrad)"/>
									<path d="M14 6l1.7 5.3L21 13l-5.3 1.7L14 20l-1.7-5.3L7 13l5.3-1.7L14 6z" fill="#FFFFFF"/>
								</svg>
							<?php endif; ?>
						</div>
						<div class="ama-brand-text">
							<div class="ama-brand-name" title="<?php echo esc_attr( $site_name ); ?>"><?php echo esc_html( $site_name ); ?></div>
							<div class="ama-brand-sub"><?php esc_html_e( 'Messenger Sales & Order Bot', 'ai-messenger-automation' ); ?></div>
						</div>
					</a>
					<button type="button" class="ama-sidebar-collapse-btn ama-collapse-pulse" id="ama-sidebar-toggle" title="<?php esc_attr_e( 'Collapse / Expand Sidebar', 'ai-messenger-automation' ); ?>" aria-label="<?php esc_attr_e( 'Collapse / Expand Sidebar', 'ai-messenger-automation' ); ?>">
						<svg class="ama-collapse-icon" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
							<rect x="2" y="2.5" width="12" height="11" rx="2" stroke="currentColor" stroke-width="1.4"/>
							<path d="M6 2.5V13.5" stroke="currentColor" stroke-width="1.4"/>
							<path class="ama-collapse-arrow" d="M10.5 6.2L8.7 8L10.5 9.8" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
						</svg>
					</button>
				</div>

				<div class="ama-sidebar-search-wrap">
					<span class="dashicons dashicons-search" aria-hidden="true"></span>
					<input type="search" id="ama-sidebar-search" class="ama-sidebar-search-input" placeholder="<?php esc_attr_e( 'Search for...', 'ai-messenger-automation' ); ?>" autocomplete="off">
				</div>

				<nav class="ama-sidebar-nav" id="ama-sidebar-nav">
					<!-- Primary Fixed Navigation Group (No Collapse) -->
					<div class="ama-nav-group">
						<div class="ama-nav-group-label"><?php esc_html_e( 'DASHBOARD', 'ai-messenger-automation' ); ?></div>
						<?php foreach ( $dashboard_group as $key => $item ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $item['page'] ) ); ?>"
							   class="ama-sidebar-link <?php echo ( $active_tab === $key ) ? 'active' : ''; ?>"
							   data-nav-key="<?php echo esc_attr( $key ); ?>"
							   data-nav-label="<?php echo esc_attr( strtolower( $item['title'] ) ); ?>"
							   title="<?php echo esc_attr( $item['title'] ); ?>">
								<span class="dashicons <?php echo esc_attr( $item['icon'] ); ?>"></span>
								<span class="ama-link-text"><?php echo esc_html( $item['title'] ); ?></span>
								<?php if ( isset( $item['badge'] ) && $item['badge'] !== null ) : ?>
									<span class="ama-sidebar-badge badge-<?php echo esc_attr( $item['badge_type'] ?? 'neutral' ); ?>">
										<?php echo esc_html( $item['badge'] ); ?>
									</span>
								<?php endif; ?>
							</a>
						<?php endforeach; ?>
					</div>

					<?php foreach ( $nav_groups as $group_label => $items ) : ?>
						<?php if ( __( 'CONFIGURATION', 'ai-messenger-automation' ) === $group_label ) : ?>
							<div class="ama-sidebar-divider" role="separator"></div>
						<?php endif; ?>
						<div class="ama-nav-group">
							<div class="ama-nav-group-label"><?php echo esc_html( $group_label ); ?></div>
							<?php foreach ( $items as $key => $item ) : ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $item['page'] ) ); ?>"
								   class="ama-sidebar-link <?php echo ( $active_tab === $key ) ? 'active' : ''; ?>"
								   data-nav-label="<?php echo esc_attr( strtolower( $item['title'] ) ); ?>"
								   title="<?php echo esc_attr( $item['title'] ); ?>">
									<span class="dashicons <?php echo esc_attr( $item['icon'] ); ?>"></span>
									<span class="ama-link-text"><?php echo esc_html( $item['title'] ); ?></span>
									<?php if ( isset( $item['badge'] ) && $item['badge'] !== null ) : ?>
										<span class="ama-sidebar-badge badge-<?php echo esc_attr( $item['badge_type'] ?? 'neutral' ); ?>">
											<?php echo esc_html( $item['badge'] ); ?>
										</span>
									<?php endif; ?>
								</a>
							<?php endforeach; ?>
						</div>
					<?php endforeach; ?>
				</nav>

				<div class="ama-sidebar-footer">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=ama-conversations' ) ); ?>" class="ama-sidebar-cta">
						<span><?php esc_html_e( 'Open Live Inbox', 'ai-messenger-automation' ); ?></span>
						<span aria-hidden="true">&rarr;</span>
					</a>

					<div class="ama-user-card">
						<img src="<?php echo esc_url( $avatar_url ); ?>" alt="" class="ama-user-avatar">
						<div class="ama-user-info">
							<div class="ama-user-name"><?php echo esc_html( $display_name ); ?></div>
							<div class="ama-user-role"><?php echo esc_html( $user_role ); ?></div>
						</div>
					</div>
					<div class="ama-footer-btns">
						<a href="<?php echo esc_url( admin_url() ); ?>" class="ama-footer-btn ama-btn-wp">
							<?php esc_html_e( 'WP Admin', 'ai-messenger-automation' ); ?>
						</a>
						<a href="<?php echo esc_url( wp_logout_url( admin_url() ) ); ?>" class="ama-footer-btn ama-btn-logout">
							<?php esc_html_e( 'Logout', 'ai-messenger-automation' ); ?>
						</a>
					</div>
				</div>
			</aside>
			<div class="ama-sidebar-backdrop" id="ama-sidebar-backdrop"></div>

			<main class="ama-main-canvas">
				<header class="ama-topbar">
					<div class="ama-topbar-left">
						<button type="button" class="ama-mobile-menu-btn" id="ama-mobile-menu-btn" aria-label="<?php esc_attr_e( 'Menu', 'ai-messenger-automation' ); ?>">
							<span class="dashicons dashicons-menu"></span>
						</button>
						<div class="ama-topbar-title-wrap">
							<div class="ama-topbar-title-row">
								<h1 class="ama-page-title"><?php echo esc_html( $title ); ?></h1>
								<button type="button" class="ama-hide-info-btn" id="ama-toggle-header-info" title="<?php esc_attr_e( 'Hide / Unhide header details', 'ai-messenger-automation' ); ?>">
									<span class="dashicons dashicons-visibility"></span>
									<span class="ama-hide-info-label"><?php esc_html_e( 'Hide', 'ai-messenger-automation' ); ?></span>
								</button>
							</div>
							<?php if ( ! empty( $subtitle ) ) : ?>
								<p class="ama-page-subtitle"><?php echo esc_html( $subtitle ); ?></p>
							<?php endif; ?>
						</div>
					</div>
					<div class="ama-topbar-actions">
						<?php if ( ! empty( $actions ) ) : ?>
							<div class="ama-topbar-page-actions">
								<?php echo $actions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</div>
						<?php endif; ?>
						<div class="ama-topbar-theme-wrap">
							<button type="button" class="ama-theme-toggle-btn" id="ama-theme-toggle-btn" title="<?php esc_attr_e( 'Switch Dark / Light Mode', 'ai-messenger-automation' ); ?>" aria-label="<?php esc_attr_e( 'Switch Dark / Light Mode', 'ai-messenger-automation' ); ?>">
								<span class="ama-theme-icon-dark" aria-hidden="true">&#9790;</span>
								<span class="ama-theme-icon-light" aria-hidden="true">&#9728;</span>
								<span class="ama-theme-toggle-label"><?php esc_html_e( 'Light', 'ai-messenger-automation' ); ?></span>
							</button>
						</div>
					</div>
				</header>
				<div class="ama-canvas-body">
		<?php
	}

	/**
	 * Render the modern SaaS App Shell closing tags.
	 */
	public static function render_shell_end(): void {
		?>
				</div><!-- .ama-canvas-body -->
			</main><!-- .ama-main-canvas -->
		</div><!-- .ama-app-shell -->
		<!-- Custom Theme Switch Confirmation Modal -->
		<div class="ama-theme-modal-backdrop" id="ama-theme-confirm-modal" role="dialog" aria-modal="true" aria-labelledby="ama-theme-modal-title" style="display: none;">
			<div class="ama-theme-modal-card">
				<div class="ama-theme-modal-icon" id="ama-theme-modal-icon" aria-hidden="true">&#9728;</div>
				<h3 id="ama-theme-modal-title"><?php esc_html_e( 'Switch to Light Mode?', 'ai-messenger-automation' ); ?></h3>
				<p id="ama-theme-modal-desc"><?php esc_html_e( 'The dashboard appearance will update immediately and be saved for your browser.', 'ai-messenger-automation' ); ?></p>
				<div class="ama-theme-modal-actions">
					<button type="button" class="ama-btn ama-btn-outline ama-btn-sm" id="ama-theme-cancel-btn"><?php esc_html_e( 'Cancel', 'ai-messenger-automation' ); ?></button>
					<button type="button" class="ama-btn ama-btn-coral ama-btn-sm" id="ama-theme-confirm-btn"><?php esc_html_e( 'Switch Theme', 'ai-messenger-automation' ); ?></button>
				</div>
			</div>
		</div>
		<?php
		self::render_global_chat_widget();
	}

	/**
	 * Render the modern top navigation tab bar (legacy helper kept for backward compatibility).
	 *
	 * @param string $active_tab
	 */
	public static function render_nav_tabs( string $active_tab = 'dashboard' ): void {
		$tabs = [
			'dashboard'         => [ 'title' => __( 'Dashboard', 'ai-messenger-automation' ), 'icon' => 'dashicons-dashboard', 'page' => 'ai-messenger-automation' ],
			'conversations'     => [ 'title' => __( 'Conversations', 'ai-messenger-automation' ), 'icon' => 'dashicons-format-chat', 'page' => 'ama-conversations' ],
			'ai-settings'       => [ 'title' => __( 'AI Engine', 'ai-messenger-automation' ), 'icon' => 'dashicons-rest-api', 'page' => 'ama-ai-settings' ],
			'facebook-settings' => [ 'title' => __( 'Facebook & Webhooks', 'ai-messenger-automation' ), 'icon' => 'dashicons-facebook', 'page' => 'ama-facebook-settings' ],
			'order-settings'    => [ 'title' => __( 'Order Settings', 'ai-messenger-automation' ), 'icon' => 'dashicons-admin-settings', 'page' => 'ama-order-settings' ],
			'orders'            => [ 'title' => __( 'Orders', 'ai-messenger-automation' ), 'icon' => 'dashicons-cart', 'page' => 'ama-orders' ],
			'logs'              => [ 'title' => __( 'Logs & Diagnostics', 'ai-messenger-automation' ), 'icon' => 'dashicons-list-view', 'page' => 'ama-logs' ],
			'documentation'     => [ 'title' => __( 'Help & Docs', 'ai-messenger-automation' ), 'icon' => 'dashicons-book-alt', 'page' => 'ama-documentation' ],
		];
		?>
		<nav class="ama-nav-tabs">
			<?php foreach ( $tabs as $key => $tab ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $tab['page'] ) ); ?>" class="ama-nav-tab <?php echo ( $active_tab === $key ) ? 'active' : ''; ?>">
					<span class="dashicons <?php echo esc_attr( $tab['icon'] ); ?>"></span>
					<span><?php echo esc_html( $tab['title'] ); ?></span>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Render the AI Bot Auto-Reply global toggle widget.
	 */
	public static function render_auto_reply_toggle(): void {
		$enabled = AMA_Settings::is_auto_reply_enabled();
		?>
		<button type="button" class="ama-live-pill ama-btn-toggle-auto-reply <?php echo $enabled ? 'is-on ama-status-on' : 'is-off ama-status-off'; ?>" id="ama-global-auto-reply-btn" data-enabled="<?php echo $enabled ? '1' : '0'; ?>" title="<?php esc_attr_e( 'Toggle AI Bot Auto-Reply ON / OFF', 'ai-messenger-automation' ); ?>">
			<span class="ama-live-dot"></span>
			<span class="ama-toggle-text"><?php echo $enabled ? esc_html__( 'AI Live', 'ai-messenger-automation' ) : esc_html__( 'AI Off', 'ai-messenger-automation' ); ?></span>
		</button>
		<?php
	}

	public function render_conversations_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/conversations.php';
	}

	public function render_orders_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/orders.php';
	}

	public function render_analytics_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/analytics.php';
	}

	public function render_campaigns_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/campaigns.php';
	}

	public function render_facebook_settings_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/facebook-settings.php';
	}

	public function render_ai_settings_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/ai-settings.php';
	}

	public function render_dress_catalog_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/dress-catalog.php';
	}

	public function render_order_settings_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/order-settings.php';
	}

	public function render_logs_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/logs.php';
	}

	public function render_documentation_page(): void {
		require_once AMA_PLUGIN_DIR . 'admin/documentation.php';
	}

	// AJAX Handlers

	/**
	 * AJAX: Save settings form.
	 */
	public function ajax_save_settings(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized access.', 'ai-messenger-automation' ) ], 403 );
		}

		$form_data = [];
		if ( isset( $_POST['form_data'] ) ) {
			// Do not run sanitize_text_field on the raw serialized query string as it strips newlines, colons, and spaces. Values are sanitized inside AMA_Settings::update_all().
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			parse_str( wp_unslash( $_POST['form_data'] ), $form_data );
		}

		$existing = AMA_Settings::get_all();
		$merged   = array_merge( $existing, $form_data );

		$saved = AMA_Settings::update_all( $merged );

		if ( $saved ) {
			wp_send_json_success( [ 'message' => __( 'Settings updated successfully.', 'ai-messenger-automation' ) ] );
		} else {
			wp_send_json_success( [ 'message' => __( 'No changes were made or settings updated.', 'ai-messenger-automation' ) ] );
		}
	}

	/**
	 * AJAX: Test Facebook connection.
	 */
	public function ajax_test_facebook(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$res = AMA_Facebook_API::test_connection();
		if ( ! empty( $res['success'] ) ) {
			/* translators: 1: Facebook Page name, 2: Facebook Page ID. */
			$msg = sprintf( __( 'Connected successfully to Facebook Page "%1$s" (ID: %2$s)!', 'ai-messenger-automation' ), esc_html( $res['page_name'] ), esc_html( $res['page_id'] ) );
			if ( ! empty( $res['notice'] ) ) {
				$msg .= ' ' . esc_html( $res['notice'] );
			}
			wp_send_json_success( [
				'message' => $msg,
			] );
		} else {
			wp_send_json_error( [
				'message' => $res['error'] ?? __( 'Failed to connect to Meta Graph API.', 'ai-messenger-automation' ),
			] );
		}
	}

	/**
	 * AJAX: Test AI provider connectivity.
	 */
	public function ajax_test_ai(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$provider_name = sanitize_key( $_POST['provider'] ?? AMA_Settings::get( 'ai_provider', 'openai' ) );
		$provider      = AMA_AI_Engine::get_provider( $provider_name );

		if ( ! $provider ) {
			wp_send_json_error( [ 'message' => __( 'Invalid AI provider selected.', 'ai-messenger-automation' ) ] );
		}

		$res = $provider->test_connection();
		if ( ! empty( $res['success'] ) ) {
			wp_send_json_success( [ 'message' => $res['message'] ] );
		} else {
			wp_send_json_error( [ 'message' => $res['message'] ] );
		}
	}

	/**
	 * AJAX: Fetch live active models and token limit/usage stats from AI provider API.
	 */
	public function ajax_fetch_live_models(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$provider_name = sanitize_key( $_POST['provider'] ?? 'gemini' );
		$override_val  = isset( $_POST['credential'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['credential'] ) ) ) : null;
		if ( '' === $override_val || '********' === $override_val ) {
			$override_val = null;
		}

		$result = [ 'success' => false, 'models' => [], 'error' => 'Invalid provider' ];
		if ( 'gemini' === $provider_name ) {
			$result = ( new AMA_Gemini_Provider() )->list_models( $override_val );
		} elseif ( 'openai' === $provider_name ) {
			$result = ( new AMA_OpenAI_Provider() )->list_models( $override_val );
		} elseif ( 'ollama' === $provider_name ) {
			$result = ( new AMA_Ollama_Provider() )->list_models( $override_val );
		}

		$token_stats = class_exists( 'AMA_AI_Engine' ) ? AMA_AI_Engine::get_token_stats( $provider_name ) : [];

		if ( ! empty( $result['success'] ) ) {
			wp_send_json_success( [
				'provider'    => $provider_name,
				'models'      => $result['models'] ?? [],
				'token_stats' => $token_stats,
			] );
		} else {
			wp_send_json_error( [
				'provider'    => $provider_name,
				'message'     => $result['error'] ?? __( 'Failed to fetch live models.', 'ai-messenger-automation' ),
				'token_stats' => $token_stats,
			] );
		}
	}

	/**
	 * AJAX: Toggle human takeover for a conversation.
	 */
	public function ajax_toggle_takeover(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$conv_id = absint( $_POST['conversation_id'] ?? 0 );
		$action  = sanitize_key( $_POST['takeover_action'] ?? 'toggle' );

		global $wpdb;
		$table = $wpdb->prefix . 'ama_conversations';
		$conv  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $conv_id ), ARRAY_A );

		if ( ! $conv ) {
			wp_send_json_error( [ 'message' => __( 'Conversation not found.', 'ai-messenger-automation' ) ] );
		}

		$is_takeover = ! empty( $conv['human_takeover'] );
		$new_state   = ( 'resume' === $action || $is_takeover ) ? 0 : 1;

		if ( 1 === $new_state ) {
			AMA_Human_Handover::activate_takeover( $conv_id, 'Admin manual toggle' );
		} else {
			AMA_Human_Handover::resume_ai( $conv_id );
		}

		wp_send_json_success( [
			'human_takeover' => $new_state,
			'message'        => ( 1 === $new_state ) ? __( 'Human takeover activated. AI is paused.', 'ai-messenger-automation' ) : __( 'AI automation resumed.', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * AJAX: Toggle AI Bot Auto-Reply globally ON or OFF.
	 */
	public function ajax_toggle_auto_reply(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$current   = AMA_Settings::is_auto_reply_enabled() ? 1 : 0;
		$new_state = isset( $_POST['enabled'] ) ? ( ! empty( $_POST['enabled'] ) ? 1 : 0 ) : ( $current ? 0 : 1 );

		AMA_Settings::set( 'ai_auto_reply', $new_state );
		AMA_Settings::set( 'fb_enable', $new_state );

		wp_send_json_success( [
			'enabled' => $new_state,
			'message' => $new_state
				? __( 'AI Bot Auto-Reply is now ON (Active).', 'ai-messenger-automation' )
				: __( 'AI Bot Auto-Reply is now PAUSED (OFF).', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * AJAX: Send manual admin reply to Messenger conversation.
	 */
	public function ajax_send_manual_message(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$conv_id = absint( $_POST['conversation_id'] ?? 0 );
		$psid    = sanitize_text_field( wp_unslash( $_POST['psid'] ?? '' ) );
		$text    = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );

		if ( empty( $conv_id ) || empty( $psid ) || empty( $text ) ) {
			wp_send_json_error( [ 'message' => __( 'Missing required fields.', 'ai-messenger-automation' ) ] );
		}

		$result = AMA_Human_Handover::send_human_reply( $conv_id, $psid, $text );

		if ( ! empty( $result['success'] ) ) {
			if ( class_exists( 'AMA_Chat_Order_Analyzer' ) ) {
				AMA_Chat_Order_Analyzer::analyze_and_save( $conv_id, false );
			}
			wp_send_json_success( [ 'message' => __( 'Message sent successfully!', 'ai-messenger-automation' ) ] );
		} else {
			wp_send_json_error( [ 'message' => $result['error'] ?? __( 'Failed to send message.', 'ai-messenger-automation' ) ] );
		}
	}

	/**
	 * AJAX: Retry placing a failed or pending order draft.
	 */
	public function ajax_retry_order(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$draft_id = absint( $_POST['draft_id'] ?? 0 );
		if ( empty( $draft_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid draft ID.', 'ai-messenger-automation' ) ] );
		}

		$res = AMA_Order_Manager::create_wc_order_from_draft( $draft_id );

		if ( ! empty( $res['success'] ) ) {
			wp_send_json_success( [
				/* translators: %d: Created WooCommerce order ID. */
				'message'  => sprintf( __( 'Order #%d created successfully!', 'ai-messenger-automation' ), absint( $res['order_id'] ) ),
				'order_id' => $res['order_id'],
			] );
		} else {
			wp_send_json_error( [ 'message' => $res['error'] ?? __( 'Order placement failed.', 'ai-messenger-automation' ) ] );
		}
	}

	/**
	 * AJAX: Clear logs.
	 */
	public function ajax_clear_logs(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$days = isset( $_POST['days'] ) ? absint( $_POST['days'] ) : 0;
		AMA_Logger::purge_logs( $days );

		wp_send_json_success( [ 'message' => __( 'Logs cleared successfully.', 'ai-messenger-automation' ) ] );
	}

	/**
	 * AJAX: Fetch conversation messages for thread viewer.
	 */
	public function ajax_get_conversation_messages(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$conv_id = absint( $_POST['conversation_id'] ?? 0 );
		if ( empty( $conv_id ) ) {
			wp_send_json_error( [ 'message' => 'Invalid conversation ID' ] );
		}

		global $wpdb;
		$conv_table   = $wpdb->prefix . 'ama_conversations';
		$conversation = $wpdb->get_row(
			$wpdb->prepare( "SELECT * FROM {$conv_table} WHERE id = %d", $conv_id ),
			ARRAY_A
		);

		$psid          = $conversation['psid'] ?? '';
		$customer_name = ! empty( $conversation['customer_name'] ) && ! in_array( $conversation['customer_name'], [ 'Guest', 'Guest Customer' ], true )
			? $conversation['customer_name']
			: '';

		// Sync recent messages (including manual replies sent on Facebook) & customer name from Graph API
		if ( ! empty( $psid ) ) {
			$synced_name = AMA_Facebook_API::sync_conversation_history( $psid, $conv_id );
			if ( ! empty( $synced_name ) && empty( $customer_name ) ) {
				$customer_name = $synced_name;
			}
		}

		// If customer name is missing, attempt to resolve from customers, orders, or Facebook Graph API
		if ( empty( $customer_name ) && ! empty( $psid ) ) {
			// 1. Check ama_customers table
			$cust = $wpdb->get_row( $wpdb->prepare( "SELECT full_name, first_name, last_name FROM {$wpdb->prefix}ama_customers WHERE psid = %s", $psid ), ARRAY_A );
			if ( ! empty( $cust['full_name'] ) ) {
				$customer_name = trim( $cust['full_name'] );
			} elseif ( ! empty( $cust['first_name'] ) || ! empty( $cust['last_name'] ) ) {
				$customer_name = trim( ( $cust['first_name'] ?? '' ) . ' ' . ( $cust['last_name'] ?? '' ) );
			}

			// 2. Check draft order
			if ( empty( $customer_name ) ) {
				$draft = $wpdb->get_row( $wpdb->prepare( "SELECT customer_details_json FROM {$wpdb->prefix}ama_order_drafts WHERE conversation_id = %d ORDER BY id DESC LIMIT 1", $conv_id ), ARRAY_A );
				if ( ! empty( $draft['customer_details_json'] ) ) {
					$cd = json_decode( $draft['customer_details_json'], true );
					if ( ! empty( $cd['name'] ) ) {
						$customer_name = sanitize_text_field( $cd['name'] );
					}
				}
			}

			// 3. Check Facebook Graph API
			if ( empty( $customer_name ) ) {
				$fb_profile = AMA_Facebook_API::get_user_profile( $psid );
				if ( ! empty( $fb_profile['full_name'] ) ) {
					$customer_name = sanitize_text_field( $fb_profile['full_name'] );
				} elseif ( ! empty( $fb_profile['first_name'] ) || ! empty( $fb_profile['last_name'] ) ) {
					$customer_name = sanitize_text_field( trim( ( $fb_profile['first_name'] ?? '' ) . ' ' . ( $fb_profile['last_name'] ?? '' ) ) );
				}
			}

			// Update records if resolved
			if ( ! empty( $customer_name ) ) {
				$wpdb->update( $conv_table, [ 'customer_name' => $customer_name ], [ 'id' => $conv_id ], [ '%s' ], [ '%d' ] );
				$wpdb->update( $wpdb->prefix . 'ama_customers', [ 'full_name' => $customer_name ], [ 'psid' => $psid ], [ '%s' ], [ '%s' ] );
				if ( $conversation ) {
					$conversation['customer_name'] = $customer_name;
				}
			}
		}

		$table = $wpdb->prefix . 'ama_messages';

		// Mark incoming customer messages as read by admin when thread is opened
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET delivery_status = 'read' WHERE conversation_id = %d AND direction = 'incoming' AND delivery_status != 'read'",
				$conv_id
			)
		);

		$items = $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} WHERE conversation_id = %d ORDER BY created_at ASC, id ASC", $conv_id ),
			ARRAY_A
		);

		// Format items and decode attachments if needed
		if ( ! empty( $items ) ) {
			foreach ( $items as &$item ) {
				if ( ! empty( $item['attachments_json'] ) && is_string( $item['attachments_json'] ) ) {
					$decoded = json_decode( $item['attachments_json'], true );
					if ( json_last_error() === JSON_ERROR_NONE ) {
						$item['attachments'] = $decoded;
					}
				}
			}
			unset( $item );
		}

		// Fetch customer profile & latest order draft for practical chat context
		$customer_row = ! empty( $psid )
			? $wpdb->get_row( $wpdb->prepare( "SELECT phone, email, address_1, city FROM {$wpdb->prefix}ama_customers WHERE psid = %s", $psid ), ARRAY_A )
			: null;
		$latest_order = $wpdb->get_row(
			$wpdb->prepare( "SELECT id, status, total, currency, wc_order_id, customer_details_json FROM {$wpdb->prefix}ama_order_drafts WHERE conversation_id = %d ORDER BY id DESC LIMIT 1", $conv_id ),
			ARRAY_A
		);

		$order_cust = ! empty( $latest_order['customer_details_json'] ) ? ( json_decode( $latest_order['customer_details_json'], true ) ?: [] ) : [];
		$cust_phone = $customer_row['phone'] ?? ( $order_cust['phone'] ?? '' );
		$cust_addr  = trim( ( $customer_row['address_1'] ?? ( $order_cust['address'] ?? '' ) ) . ' ' . ( $customer_row['city'] ?? ( $order_cust['city'] ?? '' ) ) );

		wp_send_json_success( [
			'messages'     => $items ?: [],
			'conversation' => [
				'id'                 => $conv_id,
				'psid'               => $conversation['psid'] ?? $psid,
				'customer_name'      => ! empty( $customer_name ) ? $customer_name : ( ! empty( $conversation['customer_name'] ) ? $conversation['customer_name'] : 'Customer' ),
				'human_takeover'     => (int) ( $conversation['human_takeover'] ?? 0 ),
				'current_state'      => $conversation['current_state'] ?? '',
				'preferred_language' => $conversation['preferred_language'] ?? 'bn',
				'customer_phone'     => $cust_phone,
				'customer_address'   => $cust_addr,
				'latest_order'       => $latest_order ? [
					'id'          => (int) $latest_order['id'],
					'status'      => $latest_order['status'],
					'total'       => (float) $latest_order['total'],
					'currency'    => $latest_order['currency'] ?: 'BDT',
					'wc_order_id' => ! empty( $latest_order['wc_order_id'] ) ? (int) $latest_order['wc_order_id'] : null,
					'wc_edit_url' => ! empty( $latest_order['wc_order_id'] ) ? admin_url( 'post.php?post=' . (int) $latest_order['wc_order_id'] . '&action=edit' ) : '',
				] : null,
			],
		] );
	}

	/**
	 * AJAX: Real-time live inbox polling (updates conversation list, messages, and seen statuses).
	 */
	public function ajax_poll_inbox(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		global $wpdb;
		$table_conv = $wpdb->prefix . 'ama_conversations';
		$table_msg  = $wpdb->prefix . 'ama_messages';

		$active_conv_id = absint( $_POST['active_conv_id'] ?? 0 );
		$filter         = sanitize_key( $_POST['filter'] ?? 'all' );
		$custom_date    = sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) );
		$day            = sanitize_key( $_POST['day'] ?? ( $custom_date ? 'custom' : 'today' ) );
		$sync_fb        = ! empty( $_POST['sync_fb'] );

		$filter_parts = self::build_conversation_filter_where( $filter, $day, $custom_date );
		$where        = $filter_parts['where'];
		$vals         = $filter_parts['vals'];

		if ( $active_conv_id > 0 ) {
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$table_msg} SET delivery_status = 'read' WHERE conversation_id = %d AND direction = 'incoming' AND delivery_status != 'read'",
					$active_conv_id
				)
			);
		}

		if ( ! empty( $vals ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT c.*,
						(SELECT m.message_text FROM {$table_msg} m WHERE m.conversation_id = c.id ORDER BY m.created_at DESC, m.id DESC LIMIT 1) AS last_msg_text,
						(SELECT COUNT(*) FROM {$table_msg} m2 WHERE m2.conversation_id = c.id AND m2.direction = 'incoming' AND m2.delivery_status != 'read') AS unread_count
					 FROM {$table_conv} c
					 WHERE {$where}
					 ORDER BY COALESCE(c.last_message_at, c.updated_at) DESC
					 LIMIT 25",
					$vals
				),
				ARRAY_A
			) ?: [];
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$rows = $wpdb->get_results(
				"SELECT c.*,
					(SELECT m.message_text FROM {$table_msg} m WHERE m.conversation_id = c.id ORDER BY m.created_at DESC, m.id DESC LIMIT 1) AS last_msg_text,
					(SELECT COUNT(*) FROM {$table_msg} m2 WHERE m2.conversation_id = c.id AND m2.direction = 'incoming' AND m2.delivery_status != 'read') AS unread_count
				 FROM {$table_conv} c
				 WHERE {$where}
				 ORDER BY COALESCE(c.last_message_at, c.updated_at) DESC
				 LIMIT 25",
				ARRAY_A
			) ?: [];
		}

		$conversations = [];
		foreach ( $rows as $r ) {
			$conversations[] = [
				'id'             => (int) $r['id'],
				'psid'           => $r['psid'],
				'customer_name'  => $r['customer_name'] ?: __( 'Guest Customer', 'ai-messenger-automation' ),
				'current_state'  => ucwords( strtolower( str_replace( '_', ' ', (string) $r['current_state'] ) ) ),
				'human_takeover' => (int) $r['human_takeover'],
				'unread_count'   => (int) ( $r['unread_count'] ?? 0 ),
				'last_msg_text'  => ! empty( $r['last_msg_text'] ) ? wp_trim_words( $r['last_msg_text'], 10, '…' ) : __( 'No messages yet', 'ai-messenger-automation' ),
				'is_typing'      => ! empty( $r['psid'] ) ? (bool) get_transient( 'ama_cust_typing_' . md5( $r['psid'] ) ) : false,
				'time_ago'       => human_time_diff( strtotime( $r['last_message_at'] ?: $r['updated_at'] ), current_time( 'timestamp' ) ),
			];
		}

		$active_messages = null;
		$active_conv     = null;
		if ( $active_conv_id > 0 ) {
			$conv_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_conv} WHERE id = %d", $active_conv_id ), ARRAY_A );
			if ( $conv_row ) {
				if ( $sync_fb && ! empty( $conv_row['psid'] ) ) {
					AMA_Facebook_API::sync_conversation_history( $conv_row['psid'], $active_conv_id );
					$conv_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_conv} WHERE id = %d", $active_conv_id ), ARRAY_A );
				}

				$active_messages = $wpdb->get_results(
					$wpdb->prepare( "SELECT * FROM {$table_msg} WHERE conversation_id = %d ORDER BY created_at ASC, id ASC", $active_conv_id ),
					ARRAY_A
				) ?: [];

				foreach ( $active_messages as &$item ) {
					if ( ! empty( $item['attachments_json'] ) && is_string( $item['attachments_json'] ) ) {
						$decoded = json_decode( $item['attachments_json'], true );
						if ( json_last_error() === JSON_ERROR_NONE ) {
							$item['attachments'] = $decoded;
						}
					}
				}
				unset( $item );

				$active_conv = [
					'id'             => (int) $conv_row['id'],
					'psid'           => $conv_row['psid'],
					'customer_name'  => $conv_row['customer_name'] ?: 'Customer',
					'human_takeover' => (int) $conv_row['human_takeover'],
					'current_state'  => $conv_row['current_state'],
					'is_typing'      => ! empty( $conv_row['psid'] ) ? (bool) get_transient( 'ama_cust_typing_' . md5( $conv_row['psid'] ) ) : false,
				];
			}
		}

		// Live counts for filter pills (scoped to the active day/date filter)
		$count_for_filter = function ( string $mode ) use ( $wpdb, $table_conv, $day, $custom_date ): int {
			$fp = self::build_conversation_filter_where( $mode, $day, $custom_date );
			if ( ! empty( $fp['vals'] ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
				return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_conv} c WHERE {$fp['where']}", $fp['vals'] ) );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table_conv} c WHERE {$fp['where']}" );
		};

		$counts = [
			'all'         => $count_for_filter( 'all' ),
			'ai'          => $count_for_filter( 'ai' ),
			'needs_human' => $count_for_filter( 'needs_human' ),
			'human'       => $count_for_filter( 'human' ),
			'pipeline'    => $count_for_filter( 'pipeline' ),
		];

		// Live sidebar badge counts (last 24h or since last Read All clear)
		$since_24h   = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - DAY_IN_SECONDS );
		$cleared_at  = (string) get_option( 'ama_sidebar_badges_cleared_at', '' );
		$badge_since = ( $cleared_at && $cleared_at > $since_24h ) ? $cleared_at : $since_24h;

		$sidebar = [
			'conv_count'        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_conv} WHERE COALESCE(last_message_at, updated_at) >= %s", $badge_since ) ),
			'needs_human_count' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table_conv} WHERE human_takeover = 1 AND current_state = 'HUMAN_HANDOVER' AND COALESCE(last_message_at, updated_at) >= %s", $badge_since ) ),
		];

		wp_send_json_success( [
			'conversations'   => $conversations,
			'active_messages' => $active_messages,
			'active_conv'     => $active_conv,
			'counts'          => $counts,
			'sidebar'         => $sidebar,
		] );
	}

	/**
	 * Build shared SQL WHERE clause & values for conversation mode (All/AI/Human/Order Pipeline)
	 * and day-basis filter (today/yesterday/7d/30d/custom YYYY-MM-DD).
	 */
	public static function build_conversation_filter_where( string $filter = 'all', string $day = 'all', string $custom_date = '' ): array {
		global $wpdb;

		$where = [ '1=1' ];
		$vals  = [];

		if ( 'needs_human' === $filter ) {
			$where[] = "c.human_takeover = 1 AND c.current_state = 'HUMAN_HANDOVER'";
		} elseif ( 'human' === $filter ) {
			$where[] = 'c.human_takeover = 1';
		} elseif ( 'ai' === $filter ) {
			$where[] = 'c.human_takeover = 0';
		} elseif ( 'pipeline' === $filter ) {
			$table_drafts = $wpdb->prefix . 'ama_order_drafts';
			$where[]      = "(c.current_state IN ('PRODUCT_SELECTED','COLLECTING_NAME','COLLECTING_PHONE','COLLECTING_ADDRESS','COLLECTING_ORDER_DETAILS','ORDER_REVIEW','AWAITING_CONFIRMATION','ORDER_CREATED') OR EXISTS (SELECT 1 FROM {$table_drafts} d WHERE d.conversation_id = c.id AND d.status != 'cancelled'))";
		}

		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_date ) ) {
			$where[] = 'DATE(COALESCE(c.last_message_at, c.updated_at)) = %s';
			$vals[]  = $custom_date;
		} elseif ( 'today' === $day ) {
			$where[] = 'DATE(COALESCE(c.last_message_at, c.updated_at)) = %s';
			$vals[]  = current_time( 'Y-m-d' );
		} elseif ( 'yesterday' === $day ) {
			$where[] = 'DATE(COALESCE(c.last_message_at, c.updated_at)) = %s';
			$vals[]  = gmdate( 'Y-m-d', current_time( 'timestamp' ) - DAY_IN_SECONDS );
		} elseif ( '7d' === $day ) {
			$where[] = 'COALESCE(c.last_message_at, c.updated_at) >= %s';
			$vals[]  = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( 7 * DAY_IN_SECONDS ) );
		} elseif ( 'month' === $day ) {
			$where[] = 'COALESCE(c.last_message_at, c.updated_at) >= %s';
			$vals[]  = current_time( 'Y-m-01 00:00:00' );
		} elseif ( '30d' === $day ) {
			$where[] = 'COALESCE(c.last_message_at, c.updated_at) >= %s';
			$vals[]  = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( 30 * DAY_IN_SECONDS ) );
		}

		return [
			'where' => implode( ' AND ', $where ),
			'vals'  => $vals,
		];
	}

	/**
	 * AJAX: Analyze conversation messages to prepare an Order Preview for admin confirmation.
	 */
	public function ajax_analyze_chat_order(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$conv_id = absint( $_POST['conversation_id'] ?? 0 );
		if ( empty( $conv_id ) ) {
			wp_send_json_error( [ 'message' => __( 'Invalid conversation ID.', 'ai-messenger-automation' ) ] );
		}

		global $wpdb;
		$conv = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ama_conversations WHERE id = %d", $conv_id ), ARRAY_A );
		if ( ! $conv ) {
			wp_send_json_error( [ 'message' => __( 'Conversation not found.', 'ai-messenger-automation' ) ] );
		}

		$psid     = (string) ( $conv['psid'] ?? '' );
		$res      = AMA_Chat_Order_Analyzer::analyze_and_save( $conv_id, true );
		$ex       = $res['extracted'] ?? [];
		$cust_row = $psid ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ama_customers WHERE psid = %s", $psid ), ARRAY_A ) : null;
		$draft    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}ama_order_drafts WHERE conversation_id = %d AND status != 'manual_extracted' ORDER BY id DESC LIMIT 1", $conv_id ), ARRAY_A );

		$draft_items = $draft ? ( json_decode( $draft['items_json'] ?? '[]', true ) ?: [] ) : [];
		$draft_cust  = $draft ? ( json_decode( $draft['customer_details_json'] ?? '[]', true ) ?: [] ) : [];
		$first_item  = $draft_items[0] ?? [];

		$products_list = [];
		if ( function_exists( 'wc_get_products' ) ) {
			$wc_prods = wc_get_products( [ 'status' => 'publish', 'limit' => 80, 'orderby' => 'date', 'order' => 'DESC' ] );
			foreach ( $wc_prods as $wp ) {
				$products_list[] = [
					'id'    => $wp->get_id(),
					'name'  => $wp->get_name(),
					'price' => (float) $wp->get_price(),
				];
			}
		}

		$name    = $draft_cust['name'] ?? ( $ex['name'] ?? ( $cust_row['full_name'] ?? ( $conv['customer_name'] ?? '' ) ) );
		$phone   = $draft_cust['phone'] ?? ( $ex['phone'] ?? ( $cust_row['phone'] ?? '' ) );
		$address = $draft_cust['address'] ?? ( $ex['address'] ?? ( $cust_row['address_1'] ?? '' ) );
		$city    = $draft_cust['city'] ?? ( $ex['city'] ?? ( $cust_row['city'] ?? 'Dhaka' ) );
		$prod_id = absint( $first_item['product_id'] ?? ( $products_list[0]['id'] ?? 0 ) );
		$qty     = max( 1, absint( $first_item['quantity'] ?? 1 ) );
		$age     = $first_item['baby_age'] ?? '';
		$color   = $first_item['customer_color'] ?? '';
		$comment = $first_item['product_comments'] ?? ( $ex['items_note'] ?? '' );
		$priv    = $draft_cust['private_note'] ?? ( $ex['notes'] ?? '' );
		$courier = $draft_cust['courier_note'] ?? '';
		$des_img = $first_item['design_image'] ?? '';
		if ( '' === $des_img ) {
			$last_img_json = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT attachments_json FROM {$wpdb->prefix}ama_messages WHERE conversation_id = %d AND direction = 'incoming' AND attachments_json IS NOT NULL ORDER BY created_at DESC, id DESC LIMIT 1",
					$conv_id
				)
			);
			if ( $last_img_json ) {
				$atts_dec = json_decode( (string) $last_img_json, true );
				if ( is_array( $atts_dec ) ) {
					foreach ( $atts_dec as $ad ) {
						if ( ( $ad['type'] ?? '' ) === 'image' && ! empty( $ad['payload']['url'] ) && empty( $ad['payload']['sticker_id'] ) ) {
							$des_img = esc_url_raw( $ad['payload']['url'] );
							break;
						}
					}
				}
			}
		}
		$u_price = isset( $first_item['unit_price'] ) ? (float) $first_item['unit_price'] : (float) ( $ex['total'] ?? ( $products_list[0]['price'] ?? 0 ) );
		$ship    = AMA_Order_Validator::calculate_shipping_cost( (string) $address, (string) $city );

		wp_send_json_success( [
			'extracted' => $ex,
			'preview'   => [
				'conversation_id'  => $conv_id,
				'psid'             => $psid,
				'customer_name'    => $name,
				'customer_phone'   => $phone,
				'customer_address' => $address,
				'city'             => $city,
				'product_id'       => $prod_id,
				'quantity'         => $qty,
				'baby_age'         => $age,
				'customer_color'   => $color,
				'product_comments' => $comment,
				'courier_note'     => $courier,
				'private_note'     => $priv,
				'design_image'     => $des_img,
				'unit_price'       => $u_price,
				'shipping_cost'    => $ship,
			],
			'products'  => $products_list,
			'message'   => __( 'Order preview ready. Review and confirm!', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * Build draft payload from Order Preview modal POST fields.
	 */
	private function build_preview_draft_from_post(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Called exclusively from nonce-verified AJAX handlers.
		$conv_id = absint( $_POST['conversation_id'] ?? 0 );
		$psid    = sanitize_text_field( wp_unslash( $_POST['psid'] ?? '' ) );
		$prod_id = absint( $_POST['product_id'] ?? 0 );
		$qty     = max( 1, absint( $_POST['quantity'] ?? 1 ) );

		$item = [
			'product_id'       => $prod_id,
			'variation_id'     => 0,
			'quantity'         => $qty,
			'baby_age'         => sanitize_text_field( wp_unslash( $_POST['baby_age'] ?? '' ) ),
			'customer_color'   => sanitize_text_field( wp_unslash( $_POST['customer_color'] ?? '' ) ),
			'product_comments' => sanitize_textarea_field( wp_unslash( $_POST['product_comments'] ?? '' ) ),
			'design_image'     => esc_url_raw( wp_unslash( $_POST['design_image'] ?? '' ) ),
		];
		if ( isset( $_POST['unit_price'] ) && '' !== $_POST['unit_price'] ) {
			$item['custom_unit_price'] = max( 0, floatval( $_POST['unit_price'] ) );
		}

		$cust = [
			'name'         => sanitize_text_field( wp_unslash( $_POST['customer_name'] ?? '' ) ),
			'phone'        => sanitize_text_field( wp_unslash( $_POST['customer_phone'] ?? '' ) ),
			'address'      => sanitize_textarea_field( wp_unslash( $_POST['customer_address'] ?? '' ) ),
			'city'         => sanitize_text_field( wp_unslash( $_POST['city'] ?? '' ) ),
			'courier_note' => sanitize_textarea_field( wp_unslash( $_POST['courier_note'] ?? '' ) ),
			'private_note' => sanitize_textarea_field( wp_unslash( $_POST['private_note'] ?? '' ) ),
		];
		if ( isset( $_POST['shipping_cost'] ) && '' !== $_POST['shipping_cost'] ) {
			$cust['custom_shipping_cost'] = max( 0, floatval( $_POST['shipping_cost'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		return AMA_Order_Manager::create_or_update_draft( $conv_id, $psid, [ $item ], $cust );
	}

	/**
	 * AJAX: Generate a Magic Link directly from the Order Preview modal.
	 */
	public function ajax_generate_chat_magic_link(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$draft_res = $this->build_preview_draft_from_post();
		if ( empty( $draft_res['success'] ) ) {
			$errs = ! empty( $draft_res['errors'] ) ? implode( ' ', $draft_res['errors'] ) : __( 'Validation failed.', 'ai-messenger-automation' );
			wp_send_json_error( [ 'message' => $errs ] );
		}

		$magic_url = $draft_res['draft']['customer_details']['magic_url'] ?? '';
		if ( '' === $magic_url ) {
			$token     = AMA_Order_Manager::sync_magic_link_record( $draft_res['draft'], 0 );
			$magic_url = $token ? home_url( '/magic/?token=' . $token ) : '';
		}

		wp_send_json_success( [
			'magic_url' => $magic_url,
			'message'   => __( 'Magic Link generated!', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * AJAX: Confirm Order Preview from Chat and create the WooCommerce order.
	 */
	public function ajax_confirm_chat_order(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$conv_id   = absint( $_POST['conversation_id'] ?? 0 );
		$draft_res = $this->build_preview_draft_from_post();
		if ( empty( $draft_res['success'] ) ) {
			$errs = ! empty( $draft_res['errors'] ) ? implode( ' ', $draft_res['errors'] ) : __( 'Validation failed.', 'ai-messenger-automation' );
			wp_send_json_error( [ 'message' => $errs ] );
		}

		$placement = AMA_Order_Manager::create_wc_order_from_draft( (int) $draft_res['draft']['id'] );
		if ( empty( $placement['success'] ) ) {
			wp_send_json_error( [ 'message' => $placement['error'] ?? __( 'Failed to create WooCommerce order.', 'ai-messenger-automation' ) ] );
		}

		AMA_Conversation_Manager::transition_state( $conv_id, AMA_Conversation_Manager::STATE_ORDER_CREATED );

		$order_id = (int) $placement['order_id'];
		wp_send_json_success( [
			'order_id'    => $order_id,
			'wc_edit_url' => admin_url( 'post.php?post=' . $order_id . '&action=edit' ),
			/* translators: %d: Created WooCommerce order ID. */
			'message'     => sprintf( __( 'WooCommerce Order #%d created successfully!', 'ai-messenger-automation' ), $order_id ),
		] );
	}

	/**
	 * AJAX: Bulk-analyze all previous conversations to extract manual orders.
	 */
	public function ajax_bulk_analyze_chats(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		global $wpdb;
		$conv_table = $wpdb->prefix . 'ama_conversations';
		$conv_ids   = $wpdb->get_col( "SELECT id FROM {$conv_table} ORDER BY updated_at DESC LIMIT 100" ) ?: [];

		$analyzed  = 0;
		$extracted = 0;

		foreach ( $conv_ids as $cid ) {
			$analyzed++;
			$res = AMA_Chat_Order_Analyzer::analyze_and_save( (int) $cid, false );
			if ( ! empty( $res['success'] ) ) {
				$extracted++;
			}
		}

		wp_send_json_success( [
			'analyzed'  => $analyzed,
			'extracted' => $extracted,
			'message'   => sprintf(
				/* translators: 1: Conversations analyzed count, 2: Manual orders extracted count. */
				__( 'Analyzed %1$d conversation(s) and extracted %2$d manual order(s).', 'ai-messenger-automation' ),
				$analyzed,
				$extracted
			),
			'redirect_url' => admin_url( 'admin.php?page=ama-orders&status=manual_extracted' ),
		] );
	}

	/**
	 * AJAX: Save one or multiple dress designs under a Dress Type.
	 */
	public function ajax_save_dress_item(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$dress_type     = sanitize_text_field( wp_unslash( $_POST['dress_type'] ?? 'Co-ords Set' ) );
		$name           = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$color          = sanitize_text_field( wp_unslash( $_POST['color'] ?? '' ) );
		$age_price_text = sanitize_text_field( wp_unslash( $_POST['age_price_text'] ?? '' ) );
		$notes          = sanitize_text_field( wp_unslash( $_POST['notes'] ?? '' ) );

		if ( empty( $name ) || empty( $age_price_text ) ) {
			wp_send_json_error( [ 'message' => __( 'Dress name and Age & Price are required.', 'ai-messenger-automation' ) ] );
		}

		$uploaded_files = [];
		if ( ! empty( $_FILES['dress_image_files']['name'] ) && is_array( $_FILES['dress_image_files']['name'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			$file_count = count( $_FILES['dress_image_files']['name'] );
			for ( $i = 0; $i < $file_count; $i++ ) {
				if ( empty( $_FILES['dress_image_files']['name'][ $i ] ) ) {
					continue;
				}
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$single_file = [
					'name'     => isset( $_FILES['dress_image_files']['name'][ $i ] ) ? sanitize_file_name( wp_unslash( $_FILES['dress_image_files']['name'][ $i ] ) ) : '',
					'type'     => isset( $_FILES['dress_image_files']['type'][ $i ] ) ? sanitize_mime_type( wp_unslash( $_FILES['dress_image_files']['type'][ $i ] ) ) : '',
					// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Uploaded temp path passed directly to wp_handle_upload().
					'tmp_name' => isset( $_FILES['dress_image_files']['tmp_name'][ $i ] ) ? wp_unslash( $_FILES['dress_image_files']['tmp_name'][ $i ] ) : '',
					'error'    => isset( $_FILES['dress_image_files']['error'][ $i ] ) ? absint( $_FILES['dress_image_files']['error'][ $i ] ) : UPLOAD_ERR_NO_FILE,
					'size'     => isset( $_FILES['dress_image_files']['size'][ $i ] ) ? absint( $_FILES['dress_image_files']['size'][ $i ] ) : 0,
				];
				$upload = wp_handle_upload(
					$single_file,
					[
						'test_form' => false,
						'mimes'     => [
							'jpg|jpeg|jpe' => 'image/jpeg',
							'png'          => 'image/png',
							'webp'         => 'image/webp',
							'gif'          => 'image/gif',
						],
					]
				);
				if ( empty( $upload['error'] ) && ! empty( $upload['url'] ) ) {
					$uploaded_files[] = [
						'url'  => esc_url_raw( $upload['url'] ),
						'file' => $upload['file'] ?? '',
					];
				}
			}
		}

		if ( empty( $uploaded_files ) ) {
			wp_send_json_error( [ 'message' => __( 'Please upload at least one dress image.', 'ai-messenger-automation' ) ] );
		}

		$catalog = get_option( 'ama_dress_catalog', [] );
		if ( ! is_array( $catalog ) ) {
			$catalog = [];
		}

		$added_items = [];
		$total_files = count( $uploaded_files );
		foreach ( $uploaded_files as $idx => $uf ) {
			$design_title     = ( $total_files > 1 ) ? ( $name . ' #' . ( $idx + 1 ) ) : $name;
			$visual_signature = ! empty( $uf['file'] ) ? self::analyze_dress_image_signature( $uf['file'], $design_title, $color ) : '';

			$item = [
				'id'                  => uniqid( 'dress_', true ),
				'dress_type'          => $dress_type,
				'name'                => $design_title,
				'color'               => $color,
				'age_price_text'      => $age_price_text,
				'age'                 => $age_price_text,
				'price'               => $age_price_text,
				'notes'               => $notes,
				'image_url'           => $uf['url'],
				'ai_visual_signature' => $visual_signature,
			];

			$catalog[]     = $item;
			$added_items[] = $item;
		}

		update_option( 'ama_dress_catalog', $catalog );

		wp_send_json_success( [
			'items'   => $added_items,
			'count'   => count( $catalog ),
			/* translators: 1: Number of designs uploaded, 2: Dress category type name. */
			'message' => sprintf( __( '%1$d design(s) uploaded & trained under %2$s!', 'ai-messenger-automation' ), count( $added_items ), $dress_type ),
		] );
	}

	/**
	 * AJAX: Delete a dress item from the AI catalog.
	 */
	public function ajax_delete_dress_item(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$item_id = sanitize_text_field( wp_unslash( $_POST['item_id'] ?? '' ) );
		$catalog = get_option( 'ama_dress_catalog', [] );
		if ( ! is_array( $catalog ) ) {
			$catalog = [];
		}

		$catalog = array_values( array_filter( $catalog, function ( $it ) use ( $item_id ) {
			return ( $it['id'] ?? '' ) !== $item_id;
		} ) );

		update_option( 'ama_dress_catalog', $catalog );

		wp_send_json_success( [
			'count'   => count( $catalog ),
			'message' => __( 'Dress removed from catalog.', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * AJAX: Update an existing dress item in the AI catalog.
	 */
	public function ajax_update_dress_item(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$item_id        = sanitize_text_field( wp_unslash( $_POST['item_id'] ?? '' ) );
		$dress_type     = sanitize_text_field( wp_unslash( $_POST['dress_type'] ?? 'Co-ords Set' ) );
		$name           = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
		$color          = sanitize_text_field( wp_unslash( $_POST['color'] ?? '' ) );
		$age_price_text = sanitize_text_field( wp_unslash( $_POST['age_price_text'] ?? '' ) );
		$notes          = sanitize_text_field( wp_unslash( $_POST['notes'] ?? '' ) );

		if ( empty( $item_id ) || empty( $name ) || empty( $age_price_text ) ) {
			wp_send_json_error( [ 'message' => __( 'Dress name and Age & Price are required.', 'ai-messenger-automation' ) ] );
		}

		$catalog = get_option( 'ama_dress_catalog', [] );
		if ( ! is_array( $catalog ) ) {
			$catalog = [];
		}

		$updated_item = null;
		foreach ( $catalog as &$it ) {
			if ( ( $it['id'] ?? '' ) !== $item_id ) {
				continue;
			}

			$it['dress_type']     = $dress_type;
			$it['name']           = $name;
			$it['color']          = $color;
			$it['age_price_text'] = $age_price_text;
			$it['age']            = $age_price_text;
			$it['price']          = $age_price_text;
			$it['notes']          = $notes;

			if ( ! empty( $_FILES['edit_dress_image']['name'] ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
				$upload = wp_handle_upload(
					$_FILES['edit_dress_image'],
					[
						'test_form' => false,
						'mimes'     => [
							'jpg|jpeg|jpe' => 'image/jpeg',
							'png'          => 'image/png',
							'webp'         => 'image/webp',
							'gif'          => 'image/gif',
						],
					]
				);
				if ( ! empty( $upload['error'] ) ) {
					wp_send_json_error( [ 'message' => $upload['error'] ] );
				}
				if ( ! empty( $upload['url'] ) ) {
					$it['image_url'] = esc_url_raw( $upload['url'] );
					if ( ! empty( $upload['file'] ) ) {
						$it['ai_visual_signature'] = self::analyze_dress_image_signature( $upload['file'], $name, $color );
					}
				}
			}

			$updated_item = $it;
			break;
		}
		unset( $it );

		if ( ! $updated_item ) {
			wp_send_json_error( [ 'message' => __( 'Dress item not found.', 'ai-messenger-automation' ) ] );
		}

		update_option( 'ama_dress_catalog', $catalog );

		wp_send_json_success( [
			'item'    => $updated_item,
			'message' => __( 'Dress updated successfully!', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * AJAX: Save common strict AI instructions.
	 */
	public function ajax_save_strict_instructions(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$instructions = sanitize_textarea_field( wp_unslash( $_POST['strict_instructions'] ?? '' ) );
		update_option( 'ama_strict_instructions', $instructions );

		wp_send_json_success( [
			'message' => __( 'Strict AI instructions saved!', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * AJAX: Save AI System Prompt & Behavior Instructions from Dress Catalog page.
	 */
	public function ajax_save_system_prompt(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$prompt = sanitize_textarea_field( wp_unslash( $_POST['system_prompt'] ?? '' ) );
		if ( '' === trim( $prompt ) ) {
			$prompt = AMA_Settings::get_default_system_prompt();
		}
		AMA_Settings::set( 'system_prompt', $prompt );

		wp_send_json_success( [
			'message' => __( 'AI System Prompt & Behavior Instructions saved!', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * AJAX: Analyze previous chat messages (grouped by conversation) to train AI Brain.
	 */
	public function ajax_train_ai_brain(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$limit = absint( $_POST['limit'] ?? AMA_Settings::get( 'auto_learn_message_limit', 500 ) );
		if ( $limit < 50 ) {
			$limit = 500;
		}
		AMA_Settings::set( 'auto_learn_message_limit', min( 1000, $limit ) );

		$res = AMA_AI_Engine::learn_from_chat_history( $limit, 'manual' );
		if ( empty( $res['success'] ) ) {
			wp_send_json_error( [ 'message' => $res['error'] ?? __( 'AI learning failed.', 'ai-messenger-automation' ) ] );
		}

		wp_send_json_success( [
			'knowledge'           => $res['knowledge'],
			'count'               => $res['count'],
			'conversations_count' => $res['conversations_count'],
			'trained_at'          => $res['trained_at'],
			'message'             => $res['message'],
		] );
	}

	/**
	 * AJAX: Toggle daily automatic chat-history learning.
	 */
	public function ajax_toggle_auto_learn(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$enabled = ! empty( $_POST['enabled'] ) ? 1 : 0;
		AMA_Settings::set( 'auto_learn_chat_history', $enabled );

		wp_send_json_success( [
			'enabled' => $enabled,
			'message' => $enabled
				? __( 'Auto-learn from daily chat history enabled!', 'ai-messenger-automation' )
				: __( 'Auto-learn paused.', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * AJAX: Save manually edited AI Brain Knowledge.
	 */
	public function ajax_save_ai_brain(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$knowledge = sanitize_textarea_field( wp_unslash( $_POST['brain_knowledge'] ?? '' ) );
		update_option( 'ama_ai_brain_knowledge', $knowledge );

		wp_send_json_success( [
			'message' => __( 'AI Brain knowledge saved!', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * AJAX: Add a new custom Dress Type (e.g. Frock, Panjabi Set, Gown).
	 */
	public function ajax_add_dress_type(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$new_type = sanitize_text_field( wp_unslash( $_POST['dress_type'] ?? '' ) );
		if ( '' === $new_type ) {
			wp_send_json_error( [ 'message' => __( 'Please enter a dress type name.', 'ai-messenger-automation' ) ] );
		}

		$types = get_option( 'ama_dress_types', [ 'Co-ords Set', 'Skirt Set' ] );
		if ( ! is_array( $types ) ) {
			$types = [ 'Co-ords Set', 'Skirt Set' ];
		}

		if ( ! in_array( $new_type, $types, true ) ) {
			$types[] = $new_type;
			update_option( 'ama_dress_types', $types );
		}

		wp_send_json_success( [
			'types'    => $types,
			'new_type' => $new_type,
			/* translators: %s: Added dress type name. */
			'message'  => sprintf( __( 'Dress type "%s" added!', 'ai-messenger-automation' ), $new_type ),
		] );
	}

	/**
	 * AJAX: Send Follow-up, Promotional, or Custom Broadcast to all customers who have NOT ordered yet.
	 */
	public function ajax_send_broadcast(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$message       = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
		$campaign_type = sanitize_key( $_POST['campaign_type'] ?? 'followup' );
		$date_from     = sanitize_text_field( wp_unslash( $_POST['date_from'] ?? '' ) );
		$date_to       = sanitize_text_field( wp_unslash( $_POST['date_to'] ?? '' ) );

		if ( '' === trim( $message ) ) {
			wp_send_json_error( [ 'message' => __( 'Message content cannot be empty.', 'ai-messenger-automation' ) ] );
		}

		global $wpdb;
		$table_conv   = $wpdb->prefix . 'ama_conversations';
		$table_drafts = $wpdb->prefix . 'ama_order_drafts';

		$ordered_psids = $wpdb->get_col(
			"SELECT DISTINCT psid FROM {$table_drafts} WHERE status IN ('placed', 'manual_extracted') OR wc_order_id IS NOT NULL"
		) ?: [];

		$where_sql = '1=1';
		$vals      = [];
		if ( ! empty( $date_from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) ) {
			$where_sql .= ' AND COALESCE(last_message_at, updated_at) >= %s';
			$vals[]     = $date_from . ' 00:00:00';
		}
		if ( ! empty( $date_to ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) ) {
			$where_sql .= ' AND COALESCE(last_message_at, updated_at) <= %s';
			$vals[]     = $date_to . ' 23:59:59';
		}

		if ( ! empty( $vals ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$all_convs = $wpdb->get_results( $wpdb->prepare( "SELECT id, psid FROM {$table_conv} WHERE {$where_sql} ORDER BY id DESC", $vals ), ARRAY_A ) ?: [];
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
			$all_convs = $wpdb->get_results( "SELECT id, psid FROM {$table_conv} WHERE {$where_sql} ORDER BY id DESC", ARRAY_A ) ?: [];
		}

		$sent_count   = 0;
		$failed_count = 0;

		foreach ( $all_convs as $c ) {
			if ( in_array( $c['psid'], $ordered_psids, true ) ) {
				continue;
			}

			$res = AMA_Facebook_API::send_text( $c['psid'], $message );
			if ( ! empty( $res['success'] ) ) {
				$sent_count++;
				AMA_Conversation_Manager::record_message(
					(int) $c['id'],
					$c['psid'],
					'outgoing',
					'human_agent',
					$message,
					$res['message_id'] ?? null,
					[
						'source'        => 'broadcast_campaign',
						'campaign_type' => $campaign_type,
					]
				);
			} else {
				$failed_count++;
			}
		}

		wp_send_json_success( [
			'sent'    => $sent_count,
			'failed'  => $failed_count,
			'message' => sprintf(
				/* translators: 1: Successfully sent count, 2: Failed send count. */
				__( 'Broadcast complete: Sent to %1$d non-ordered customer(s), %2$d failed.', 'ai-messenger-automation' ),
				$sent_count,
				$failed_count
			),
		] );
	}

	/**
	 * AJAX: Lightweight global check for new incoming customer messages & unread count.
	 */
	public function ajax_check_new_messages(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		global $wpdb;
		$table_msg  = $wpdb->prefix . 'ama_messages';
		$table_conv = $wpdb->prefix . 'ama_conversations';

		$unread_total = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$table_msg} WHERE direction = 'incoming' AND delivery_status != 'read'"
		);

		$latest = $wpdb->get_row(
			"SELECT m.id, m.conversation_id, m.message_text, c.customer_name
			 FROM {$table_msg} m
			 LEFT JOIN {$table_conv} c ON c.id = m.conversation_id
			 WHERE m.direction = 'incoming'
			 ORDER BY m.id DESC
			 LIMIT 1",
			ARRAY_A
		);

		wp_send_json_success( [
			'unread_total' => $unread_total,
			'latest'       => $latest ? [
				'id'            => (int) $latest['id'],
				'conv_id'       => (int) $latest['conversation_id'],
				'customer_name' => $latest['customer_name'] ?: __( 'Customer', 'ai-messenger-automation' ),
				'message_text'  => wp_trim_words( (string) $latest['message_text'], 14, '…' ),
				'conv_url'      => admin_url( 'admin.php?page=ama-conversations&open_conv=' . (int) $latest['conversation_id'] ),
			] : null,
		] );
	}

	/**
	 * AJAX: Mark all unread incoming customer messages as read.
	 */
	public function ajax_mark_all_read(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		global $wpdb;
		$table_msg  = $wpdb->prefix . 'ama_messages';
		$table_conv = $wpdb->prefix . 'ama_conversations';

		// Strictly LOCAL database updates only — NEVER calls Facebook API or sends seen/check marks to customers.
		$updated_msgs = (int) $wpdb->query(
			"UPDATE {$table_msg} SET delivery_status = 'read' WHERE direction = 'incoming' AND delivery_status != 'read'"
		);
		$cleared_human = (int) $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table_conv} SET current_state = 'REVIEWED', updated_at = %s WHERE current_state = 'HUMAN_HANDOVER' AND human_takeover = 1",
				current_time( 'mysql' )
			)
		);
		// Clear all 24h sidebar counter badges locally (zero data deleted, zero FB API call).
		update_option( 'ama_sidebar_badges_cleared_at', current_time( 'mysql' ), false );

		wp_send_json_success( [
			'updated'       => $updated_msgs,
			'cleared_human' => $cleared_human,
			'message'       => __( 'All messages & Needs Human alerts cleared locally (nothing sent to customers)!', 'ai-messenger-automation' ),
		] );
	}

	/**
	 * AJAX: Sync WooCommerce products (images, live prices, colors, sizes) into Dress Catalog.
	 */
	public function ajax_sync_wc_catalog(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$res = AMA_Product_Manager::sync_to_dress_catalog();
		wp_send_json_success( [
			'synced'  => $res['synced'],
			'total'   => $res['total'],
			'message' => sprintf(
				/* translators: %d: Number of WooCommerce products synced. */
				__( 'Synced %d WooCommerce product(s) into AI Dress Catalog!', 'ai-messenger-automation' ),
				$res['synced']
			),
		] );
	}

	/**
	 * Analyze an uploaded dress image file with Gemini Vision to store a visual signature for matching.
	 *
	 * @param string $file_path Local path to uploaded image.
	 * @param string $name      Dress name.
	 * @param string $color     Dress color(s).
	 * @return string Concise visual description or empty string.
	 */
	private static function analyze_dress_image_signature( string $file_path, string $name, string $color ): string {
		$api_key = AMA_Settings::get( 'gemini_api_key' );
		if ( empty( $api_key ) || ! file_exists( $file_path ) || filesize( $file_path ) > 3 * 1024 * 1024 ) {
			return '';
		}

		$raw = file_get_contents( $file_path );
		if ( false === $raw ) {
			return '';
		}

		$mime = function_exists( 'mime_content_type' ) ? mime_content_type( $file_path ) : 'image/jpeg';
		if ( empty( $mime ) || ! str_starts_with( (string) $mime, 'image/' ) ) {
			$mime = 'image/jpeg';
		}

		$model    = AMA_Settings::get( 'gemini_model', 'gemini-3.8-flash' );
		$endpoint = AMA_Gemini_Provider::API_BASE . '/' . $model . ':generateContent';

		$prompt = sprintf(
			'Describe this kids dress ("%s", colors: %s) in 2 concise sentences focusing on exact visual features (fabric texture, embroidery/print pattern, neckline, sleeves, border, silhouette) so it can be matched if a customer sends a photo of it later.',
			$name,
			$color
		);

		$res = wp_remote_post(
			$endpoint,
			[
				'timeout' => 15,
				'headers' => [
					'Content-Type'   => 'application/json',
					'x-goog-api-key' => $api_key,
				],
				'body'    => wp_json_encode( [
					'contents' => [
						[
							'role'  => 'user',
							'parts' => [
								[ 'text' => $prompt ],
								[
									'inline_data' => [
										'mime_type' => $mime,
										'data'      => base64_encode( $raw ),
									],
								],
							],
						],
					],
					'generationConfig' => [
						'temperature'     => 0.2,
						'maxOutputTokens' => 180,
					],
				] ),
			]
		);

		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return '';
		}

		$data = json_decode( wp_remote_retrieve_body( $res ), true );
		$text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';

		return sanitize_text_field( trim( (string) $text ) );
	}

	/**
	 * AJAX: Simulate incoming customer message to test pipeline and generate live conversation.
	 */
	public function ajax_simulate_test_message(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		$test_text = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? 'হ্যালো, আপনাদের কালেকশন দেখতে চাই।' ) );
		if ( empty( $test_text ) ) {
			$test_text = 'হ্যালো, আপনাদের কী কী পণ্য বা অফার আছে?';
		}

		$current_user = wp_get_current_user();
		$user_id      = $current_user->ID ? $current_user->ID : 1;
		$psid         = 'test_psid_' . substr( md5( 'admin_test_' . $user_id ), 0, 10 );
		$page_id      = AMA_Settings::get( 'fb_page_id' ) ?: '1317788741427459';

		$mock_event = [
			'sender'    => [ 'id' => $psid ],
			'recipient' => [ 'id' => $page_id ],
			'message'   => [
				'mid'  => 'sim_' . md5( microtime( true ) . wp_rand() ),
				'text' => $test_text,
			],
		];

		try {
			AMA_Message_Handler::handle_event( $mock_event );

			$conv = AMA_Conversation_Manager::get_or_create( $psid );
			global $wpdb;
			$table_msg   = $wpdb->prefix . 'ama_messages';
			$last_ai_msg = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT message_text FROM {$table_msg} WHERE conversation_id = %d AND direction = 'outgoing' ORDER BY id DESC LIMIT 1",
					$conv['id']
				)
			);

			wp_send_json_success( [
				'message'         => __( 'Test message successfully received and processed by AI!', 'ai-messenger-automation' ),
				'conversation_id' => $conv['id'],
				'customer_text'   => $test_text,
				'ai_response'     => $last_ai_msg ?: __( 'AI response generated.', 'ai-messenger-automation' ),
				'conv_url'        => admin_url( 'admin.php?page=ama-conversations' ),
			] );
		} catch ( Throwable $e ) {
			wp_send_json_error( [
				'message' => 'Pipeline Error: ' . $e->getMessage(),
			] );
		}
	}

	/**
	 * AJAX: Refresh webhook diagnostics data.
	 */
	public function ajax_refresh_webhook_diagnostics(): void {
		check_ajax_referer( 'ama_admin_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Unauthorized.', 'ai-messenger-automation' ) ] );
		}

		global $wpdb;
		AMA_Database::ensure_tables_exist();

		$events_table    = $wpdb->prefix . 'ama_webhook_events';
		$events_count    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events_table}" );
		$processed_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events_table} WHERE status = 'processed'" );
		$failed_count    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events_table} WHERE status = 'failed' OR status = 'rejected'" );
		$last_event      = $wpdb->get_var( "SELECT created_at FROM {$events_table} ORDER BY id DESC LIMIT 1" );

		$recent_events = $wpdb->get_results(
			"SELECT id, event_id, psid, page_id, event_type, http_status, status, attempts, processed_at, error_message, created_at FROM {$events_table} ORDER BY id DESC LIMIT 10",
			ARRAY_A
		) ?: [];

		ob_start();
		require plugin_dir_path( __FILE__ ) . 'partials/webhook-diagnostics-table.php';
		$html = ob_get_clean();

		wp_send_json_success( [
			'html'            => $html,
			'events_count'    => $events_count,
			'processed_count' => $processed_count,
			'failed_count'    => $failed_count,
			'last_event'      => $last_event ? human_time_diff( strtotime( $last_event ), current_time( 'timestamp' ) ) . ' ago' : __( 'Never', 'ai-messenger-automation' ),
		] );
	}
}


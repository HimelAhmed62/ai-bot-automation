<?php
/**
 * Main plugin orchestrator.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

class AMA_Plugin {

	/**
	 * Run the plugin.
	 */
	public function run(): void {
		$this->load_dependencies();
		$this->register_hooks();
	}

	/**
	 * Load core class files.
	 */
	private function load_dependencies(): void {
		require_once AMA_PLUGIN_DIR . 'includes/class-database.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-security.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-logger.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-settings.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-facebook-api.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-webhook-handler.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-ai-engine.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-gemini-provider.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-openai-provider.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-ollama-provider.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-product-manager.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-customer-manager.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-order-validator.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-order-manager.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-chat-order-analyzer.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-human-handover.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-conversation-manager.php';
		require_once AMA_PLUGIN_DIR . 'includes/class-message-handler.php';

		require_once AMA_PLUGIN_DIR . 'admin/class-admin.php';
	}

	/**
	 * Register actions and filters.
	 */
	private function register_hooks(): void {
		// REST API Webhook endpoints
		add_action( 'rest_api_init', [ 'AMA_Webhook_Handler', 'register_routes' ] );

		// Ultra-short product link redirect: /d/<product_id> -> product page
		add_action( 'template_redirect', [ __CLASS__, 'handle_short_product_redirect' ], 1 );

		// Action Scheduler background webhook event consumer
		add_action( 'ama_process_webhook_event', [ 'AMA_Webhook_Handler', 'process_event_by_id' ] );

		// WP Cron fallback background consumer
		add_action( 'ama_process_webhook_event_cron', [ 'AMA_Webhook_Handler', 'process_event_by_id' ] );

		// Database schema check on admin init
		if ( is_admin() ) {
			add_action( 'admin_init', [ 'AMA_Database', 'check_updates' ] );

			$admin = new AMA_Admin();
			$admin->init();
		} else {
			// Frontend floating chat icon & mini-chat for logged-in admins
			add_action( 'wp_enqueue_scripts', [ 'AMA_Admin', 'enqueue_global_chat_widget_assets' ] );
			add_action( 'wp_footer', [ 'AMA_Admin', 'render_global_chat_widget' ] );
		}

		// Log auto-purge daily cron
		add_action( 'ama_daily_log_cleanup', [ 'AMA_Logger', 'purge_logs' ] );
		if ( ! wp_next_scheduled( 'ama_daily_log_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'ama_daily_log_cleanup' );
		}

		// Automatic AI Brain learning from previous chat history (daily cron)
		add_action( 'ama_daily_ai_brain_learn', [ 'AMA_AI_Engine', 'run_scheduled_learning' ] );
		if ( ! wp_next_scheduled( 'ama_daily_ai_brain_learn' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'ama_daily_ai_brain_learn' );
		}
	}

	/**
	 * Redirect ultra-short /d/<id> links to the WooCommerce product page.
	 */
	public static function handle_short_product_redirect(): void {
		$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path    = (string) wp_parse_url( $req_uri, PHP_URL_PATH );
		if ( preg_match( '#/d/(\d+)/?$#', $path, $m ) ) {
			$pid = absint( $m[1] );
			if ( $pid > 0 ) {
				$target = get_permalink( $pid ) ?: home_url( '/?p=' . $pid );
				wp_safe_redirect( $target, 301 );
				exit;
			}
		}
	}
}


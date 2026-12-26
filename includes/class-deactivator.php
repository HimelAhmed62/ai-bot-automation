<?php
/**
 * Fired during plugin deactivation.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

class AMA_Deactivator {

	/**
	 * Clean up scheduled cron jobs upon deactivation.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'ama_process_webhook_event_cron' );
		wp_clear_scheduled_hook( 'ama_daily_log_cleanup' );
		flush_rewrite_rules();
	}
}


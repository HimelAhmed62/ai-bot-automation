<?php
/**
 * Fired during plugin activation.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

class AMA_Activator {

	/**
	 * Activate plugin: install tables, register defaults, flush rules.
	 */
	public static function activate(): void {
		// Create or update database tables
		AMA_Database::create_tables();

		// Set default settings if not exists
		if ( false === get_option( AMA_Settings::OPTION_KEY ) ) {
			update_option( AMA_Settings::OPTION_KEY, AMA_Settings::get_defaults() );
		}

		// Flush rewrite rules for REST endpoints
		flush_rewrite_rules();
	}
}


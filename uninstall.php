<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * @package AIMessengerAutomation
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Check if user requested complete data removal
$settings = get_option( 'ama_settings', [] );
$clean_on_uninstall = ! empty( $settings['clean_on_uninstall'] );

if ( $clean_on_uninstall ) {
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-database.php';
	AMA_Database::drop_tables();

	delete_option( 'ama_settings' );
	delete_option( 'ama_db_version' );
}


<?php
/**
 * Database schema management and migrations.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Database {

	/**
	 * Database version.
	 */
	const DB_VERSION = '1.1.0';

	/**
	 * Database version option key.
	 */
	const DB_VERSION_OPTION = 'ama_db_version';

	/**
	 * Create or upgrade custom database tables.
	 */
	public static function create_tables(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		// Table 1: Conversations
		$table_conversations = $wpdb->prefix . 'ama_conversations';
		$sql_conversations   = "CREATE TABLE {$table_conversations} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			psid varchar(100) NOT NULL,
			customer_id bigint(20) unsigned DEFAULT NULL,
			customer_name varchar(255) DEFAULT NULL,
			status varchar(50) NOT NULL DEFAULT 'active',
			current_state varchar(50) NOT NULL DEFAULT 'NEW',
			preferred_language varchar(10) NOT NULL DEFAULT 'bn',
			human_takeover tinyint(1) NOT NULL DEFAULT 0,
			last_message_at datetime DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_psid (psid),
			KEY idx_status (status),
			KEY idx_current_state (current_state),
			KEY idx_human_takeover (human_takeover),
			KEY idx_last_message_at (last_message_at)
		) {$charset_collate};";

		// Table 2: Messages
		$table_messages = $wpdb->prefix . 'ama_messages';
		$sql_messages   = "CREATE TABLE {$table_messages} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			psid varchar(100) NOT NULL,
			mid varchar(255) DEFAULT NULL,
			direction varchar(20) NOT NULL DEFAULT 'incoming',
			sender_type varchar(30) NOT NULL DEFAULT 'customer',
			message_text longtext DEFAULT NULL,
			attachments_json longtext DEFAULT NULL,
			metadata_json longtext DEFAULT NULL,
			delivery_status varchar(50) NOT NULL DEFAULT 'delivered',
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_mid (mid),
			KEY idx_conversation_id (conversation_id),
			KEY idx_psid (psid),
			KEY idx_direction (direction),
			KEY idx_created_at (created_at)
		) {$charset_collate};";

		// Table 3: Customers
		$table_customers = $wpdb->prefix . 'ama_customers';
		$sql_customers   = "CREATE TABLE {$table_customers} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			psid varchar(100) NOT NULL,
			first_name varchar(100) DEFAULT NULL,
			last_name varchar(100) DEFAULT NULL,
			full_name varchar(255) DEFAULT NULL,
			phone varchar(50) DEFAULT NULL,
			email varchar(150) DEFAULT NULL,
			address_1 text DEFAULT NULL,
			city varchar(100) DEFAULT NULL,
			state varchar(100) DEFAULT NULL,
			postcode varchar(20) DEFAULT NULL,
			country varchar(10) DEFAULT 'BD',
			preferred_language varchar(10) DEFAULT 'bn',
			wc_customer_id bigint(20) unsigned DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_customer_psid (psid),
			KEY idx_phone (phone),
			KEY idx_wc_customer_id (wc_customer_id)
		) {$charset_collate};";

		// Table 4: Order Drafts
		$table_order_drafts = $wpdb->prefix . 'ama_order_drafts';
		$sql_order_drafts   = "CREATE TABLE {$table_order_drafts} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			psid varchar(100) NOT NULL,
			status varchar(50) NOT NULL DEFAULT 'drafting',
			idempotency_key varchar(100) NOT NULL,
			items_json longtext NOT NULL,
			customer_details_json longtext NOT NULL,
			subtotal decimal(10,2) NOT NULL DEFAULT '0.00',
			shipping_cost decimal(10,2) NOT NULL DEFAULT '0.00',
			tax_amount decimal(10,2) NOT NULL DEFAULT '0.00',
			total decimal(10,2) NOT NULL DEFAULT '0.00',
			currency varchar(10) NOT NULL DEFAULT 'BDT',
			wc_order_id bigint(20) unsigned DEFAULT NULL,
			confirmation_requested_at datetime DEFAULT NULL,
			confirmed_at datetime DEFAULT NULL,
			placed_at datetime DEFAULT NULL,
			error_message text DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_idempotency_key (idempotency_key),
			KEY idx_draft_conversation_id (conversation_id),
			KEY idx_draft_psid (psid),
			KEY idx_draft_status (status),
			KEY idx_wc_order_id (wc_order_id)
		) {$charset_collate};";

		// Table 5: Logs
		$table_logs = $wpdb->prefix . 'ama_logs';
		$sql_logs   = "CREATE TABLE {$table_logs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			category varchar(50) NOT NULL,
			level varchar(20) NOT NULL DEFAULT 'info',
			reference_id varchar(100) DEFAULT NULL,
			message text NOT NULL,
			context_json longtext DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY idx_category (category),
			KEY idx_level (level),
			KEY idx_reference_id (reference_id),
			KEY idx_log_created_at (created_at)
		) {$charset_collate};";

		// Table 6: Webhook Events
		$table_webhook_events = $wpdb->prefix . 'ama_webhook_events';
		$sql_webhook_events   = "CREATE TABLE {$table_webhook_events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event_id varchar(100) NOT NULL,
			psid varchar(100) DEFAULT NULL,
			page_id varchar(100) DEFAULT NULL,
			event_type varchar(50) NOT NULL DEFAULT 'message',
			http_status int(5) NOT NULL DEFAULT 200,
			status varchar(50) NOT NULL DEFAULT 'pending',
			payload_json longtext NOT NULL,
			attempts int(11) NOT NULL DEFAULT 0,
			processed_at datetime DEFAULT NULL,
			error_message text DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY uq_event_id (event_id),
			KEY idx_event_status (status),
			KEY idx_event_psid (psid),
			KEY idx_event_page_id (page_id),
			KEY idx_event_created_at (created_at)
		) {$charset_collate};";

		dbDelta( $sql_conversations );
		dbDelta( $sql_messages );
		dbDelta( $sql_customers );
		dbDelta( $sql_order_drafts );
		dbDelta( $sql_logs );
		dbDelta( $sql_webhook_events );

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Ensure critical database tables exist, self-healing if needed.
	 */
	public static function ensure_tables_exist(): void {
		global $wpdb;
		$table_name   = $wpdb->prefix . 'ama_webhook_events';
		$table_exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table_name ) ) === $table_name;
		if ( ! $table_exists ) {
			self::create_tables();
		}
	}

	/**
	 * Check if database update is required.
	 */
	public static function check_updates(): void {
		global $wpdb;
		$table_name    = $wpdb->prefix . 'ama_conversations';
		$installed_ver = get_option( self::DB_VERSION_OPTION );
		$table_exists  = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table_name ) ) === $table_name;

		if ( $installed_ver !== self::DB_VERSION || ! $table_exists ) {
			self::create_tables();
		}
	}

	/**
	 * Drop all plugin tables (used during uninstall if configured).
	 */
	public static function drop_tables(): void {
		global $wpdb;

		$tables = [
			$wpdb->prefix . 'ama_conversations',
			$wpdb->prefix . 'ama_messages',
			$wpdb->prefix . 'ama_customers',
			$wpdb->prefix . 'ama_order_drafts',
			$wpdb->prefix . 'ama_logs',
			$wpdb->prefix . 'ama_webhook_events',
		];

		foreach ( $tables as $table ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DROP TABLE IF EXISTS {$table}" );
		}

		delete_option( self::DB_VERSION_OPTION );
	}
}


<?php
/**
 * Dedicated logging service with automatic secret redaction.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Logger {

	/**
	 * Log categories.
	 */
	const CAT_FACEBOOK         = 'facebook';
	const CAT_WEBHOOK          = 'webhook';
	const CAT_AI               = 'ai';
	const CAT_PRODUCT          = 'product';
	const CAT_ORDER_VALIDATION = 'order_validation';
	const CAT_ORDER_CREATION   = 'order_creation';
	const CAT_DELIVERY         = 'delivery';
	const CAT_SECURITY         = 'security';
	const CAT_GENERAL          = 'general';

	/**
	 * Insert a log record into wp_ama_logs.
	 *
	 * @param string $category Log category.
	 * @param string $level Log level: 'info', 'warning', 'error', 'debug'.
	 * @param string $message Descriptive log message.
	 * @param mixed  $context Context data or array (will be masked and JSON encoded).
	 * @param string $reference_id Optional reference ID (conversation ID, order ID, or mid).
	 * @return int Inserted ID or 0 on failure.
	 */
	public static function log( string $category, string $level, string $message, $context = null, string $reference_id = '' ): int {
		global $wpdb;

		// Mask sensitive details
		if ( null !== $context ) {
			$context = AMA_Security::mask_secrets( $context );
			$context_json = is_string( $context ) ? $context : wp_json_encode( $context );
		} else {
			$context_json = null;
		}

		$table = $wpdb->prefix . 'ama_logs';

		$inserted = $wpdb->insert(
			$table,
			[
				'category'     => sanitize_key( $category ),
				'level'        => sanitize_key( $level ),
				'reference_id' => sanitize_text_field( $reference_id ),
				'message'      => sanitize_textarea_field( $message ),
				'context_json' => $context_json,
				'created_at'   => current_time( 'mysql' ),
			],
			[ '%s', '%s', '%s', '%s', '%s', '%s' ]
		);

		return $inserted ? (int) $wpdb->insert_id : 0;
	}

	public static function info( string $category, string $message, $context = null, string $reference_id = '' ): int {
		return self::log( $category, 'info', $message, $context, $reference_id );
	}

	public static function warning( string $category, string $message, $context = null, string $reference_id = '' ): int {
		return self::log( $category, 'warning', $message, $context, $reference_id );
	}

	public static function error( string $category, string $message, $context = null, string $reference_id = '' ): int {
		return self::log( $category, 'error', $message, $context, $reference_id );
	}

	public static function debug( string $category, string $message, $context = null, string $reference_id = '' ): int {
		// Only log debug if debug mode is enabled in settings
		$settings = get_option( 'ama_settings', [] );
		if ( empty( $settings['debug_logging'] ) ) {
			return 0;
		}
		return self::log( $category, 'debug', $message, $context, $reference_id );
	}

	/**
	 * Retrieve filtered logs for admin table.
	 *
	 * @param array $args Query arguments.
	 * @return array Array with 'items' and 'total'.
	 */
	public static function get_logs( array $args = [] ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_logs';

		$defaults = [
			'category'     => '',
			'level'        => '',
			'reference_id' => '',
			'search'       => '',
			'date_from'    => '',
			'date_to'      => '',
			'per_page'     => 20,
			'page'         => 1,
			'order_by'     => 'id',
			'order'        => 'DESC',
		];

		$args = wp_parse_args( $args, $defaults );

		$where  = [ '1=1' ];
		$values = [];

		if ( ! empty( $args['category'] ) ) {
			$where[]  = 'category = %s';
			$values[] = $args['category'];
		}

		if ( ! empty( $args['level'] ) ) {
			$where[]  = 'level = %s';
			$values[] = $args['level'];
		}

		if ( ! empty( $args['reference_id'] ) ) {
			$where[]  = 'reference_id = %s';
			$values[] = $args['reference_id'];
		}

		if ( ! empty( $args['search'] ) ) {
			$where[]  = 'message LIKE %s';
			$values[] = '%' . $wpdb->esc_like( $args['search'] ) . '%';
		}

		if ( ! empty( $args['date_from'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $args['date_from'] ) ) {
			$where[]  = 'created_at >= %s';
			$values[] = $args['date_from'] . ' 00:00:00';
		}

		if ( ! empty( $args['date_to'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', (string) $args['date_to'] ) ) {
			$where[]  = 'created_at <= %s';
			$values[] = $args['date_to'] . ' 23:59:59';
		}

		$where_clause = implode( ' AND ', $where );

		// Count total
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$where_clause}";
		if ( ! empty( $values ) ) {
			$count_sql = $wpdb->prepare( $count_sql, $values ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		$total = (int) $wpdb->get_var( $count_sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		// Query items
		$offset    = ( max( 1, (int) $args['page'] ) - 1 ) * (int) $args['per_page'];
		$order_col = in_array( $args['order_by'], [ 'id', 'created_at', 'level', 'category' ], true ) ? $args['order_by'] : 'id';
		$order_dir = 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';

		$query_sql = "SELECT * FROM {$table} WHERE {$where_clause} ORDER BY {$order_col} {$order_dir} LIMIT %d OFFSET %d";
		$query_vals = array_merge( $values, [ (int) $args['per_page'], (int) $offset ] );

		$prepared = $wpdb->prepare( $query_sql, $query_vals ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$items    = $wpdb->get_results( $prepared, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

		return [
			'items' => $items ?: [],
			'total' => $total,
		];
	}

	/**
	 * Clear logs older than X days or truncate entirely.
	 *
	 * @param int $days Number of days to retain (0 to clear all).
	 * @return int Number of rows deleted.
	 */
	public static function purge_logs( int $days = 30 ): int {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_logs';

		if ( 0 === $days ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return (int) $wpdb->query( "TRUNCATE TABLE {$table}" );
		}

		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) );
	}
}


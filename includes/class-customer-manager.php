<?php
/**
 * Customer records management and synchronization with WooCommerce.
 *
 * @package AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom wp_ama_* tables require real-time uncached prepared queries; GET filters and Meta webhook GET verification are read-only.


class AMA_Customer_Manager {

	/**
	 * Get or create customer by Facebook PSID.
	 *
	 * @param string $psid Facebook PSID.
	 * @return array Customer row.
	 */
	public static function get_or_create( string $psid ): array {
		global $wpdb;

		$table = $wpdb->prefix . 'ama_customers';
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE psid = %s", $psid ), ARRAY_A );

		if ( $row ) {
			// If name is empty, attempt to resolve from Facebook Graph API
			if ( empty( $row['full_name'] ) ) {
				$fb_profile = AMA_Facebook_API::get_user_profile( $psid );
				$full_name  = $fb_profile['full_name'] ?? '';
				if ( ! empty( $full_name ) ) {
					self::update_customer( $psid, [
						'full_name'  => $full_name,
						'first_name' => $fb_profile['first_name'] ?? '',
						'last_name'  => $fb_profile['last_name'] ?? '',
					] );
					$row['full_name']  = $full_name;
					$row['first_name'] = $fb_profile['first_name'] ?? '';
					$row['last_name']  = $fb_profile['last_name'] ?? '';
				}
			}
			return $row;
		}

		// Try fetching profile from Facebook
		$fb_profile = AMA_Facebook_API::get_user_profile( $psid );
		$full_name  = $fb_profile['full_name'] ?? '';
		$first_name = $fb_profile['first_name'] ?? '';
		$last_name  = $fb_profile['last_name'] ?? '';

		$data = [
			'psid'               => $psid,
			'first_name'         => $first_name,
			'last_name'          => $last_name,
			'full_name'          => $full_name,
			'preferred_language' => 'bn',
			'created_at'         => current_time( 'mysql' ),
		];

		$wpdb->insert( $table, $data );
		$id = $wpdb->insert_id;

		return array_merge( [ 'id' => $id ], $data );
	}

	/**
	 * Update customer information (phone, address, name, city).
	 *
	 * @param string $psid
	 * @param array  $fields
	 * @return bool
	 */
	public static function update_customer( string $psid, array $fields ): bool {
		global $wpdb;

		$table  = $wpdb->prefix . 'ama_customers';
		$update = [];

		if ( isset( $fields['full_name'] ) && ! empty( $fields['full_name'] ) ) {
			$clean_name   = sanitize_text_field( $fields['full_name'] );
			$placeholders = [ '', 'Guest', 'Guest Customer', 'Customer', 'Facebook User' ];
			$existing_cust_name = (string) $wpdb->get_var(
				$wpdb->prepare( "SELECT full_name FROM {$table} WHERE psid = %s LIMIT 1", $psid )
			);
			$existing_conv_name = (string) $wpdb->get_var(
				$wpdb->prepare( "SELECT customer_name FROM {$wpdb->prefix}ama_conversations WHERE psid = %s LIMIT 1", $psid )
			);

			// Preserve the original Facebook profile name; only fill if missing/placeholder or explicitly forced.
			$force_fb = ! empty( $fields['force_fb_name'] );
			if ( $force_fb || in_array( trim( $existing_cust_name ), $placeholders, true ) ) {
				$update['full_name'] = $clean_name;
			}
			if ( $force_fb || in_array( trim( $existing_conv_name ), $placeholders, true ) ) {
				$wpdb->update(
					$wpdb->prefix . 'ama_conversations',
					[ 'customer_name' => $clean_name ],
					[ 'psid' => $psid ],
					[ '%s' ],
					[ '%s' ]
				);
			}
		}
		if ( isset( $fields['phone'] ) && ! empty( $fields['phone'] ) ) {
			$update['phone'] = AMA_Security::sanitize_phone( $fields['phone'] );
		}
		if ( isset( $fields['email'] ) && ! empty( $fields['email'] ) ) {
			$update['email'] = sanitize_email( $fields['email'] );
		}
		if ( isset( $fields['address_1'] ) && ! empty( $fields['address_1'] ) ) {
			$update['address_1'] = sanitize_textarea_field( $fields['address_1'] );
		}
		if ( isset( $fields['city'] ) && ! empty( $fields['city'] ) ) {
			$update['city'] = sanitize_text_field( $fields['city'] );
		}
		if ( isset( $fields['preferred_language'] ) && ! empty( $fields['preferred_language'] ) ) {
			$update['preferred_language'] = sanitize_key( $fields['preferred_language'] );
		}
		if ( isset( $fields['wc_customer_id'] ) && ! empty( $fields['wc_customer_id'] ) ) {
			$update['wc_customer_id'] = absint( $fields['wc_customer_id'] );
		}

		if ( empty( $update ) ) {
			return true;
		}

		$updated = $wpdb->update( $table, $update, [ 'psid' => $psid ] );
		return false !== $updated;
	}

	/**
	 * Find or create a WordPress user / WC Customer for order linking.
	 *
	 * @param array $customer_data
	 * @return int WC Customer User ID or 0 for guest.
	 */
	public static function find_or_link_wc_customer( array $customer_data ): int {
		if ( ! function_exists( 'wc_create_new_customer' ) ) {
			return 0;
		}

		$email = ! empty( $customer_data['email'] ) ? sanitize_email( $customer_data['email'] ) : '';
		$phone = ! empty( $customer_data['phone'] ) ? AMA_Security::sanitize_phone( $customer_data['phone'] ) : '';

		// Check by email if present
		if ( ! empty( $email ) ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				return $user->ID;
			}
		}

		// Or generate guest customer link
		return 0;
	}
}


<?php
/**
 * Plugin Name:       AI Bot Automation by Himel
 * Plugin URI:        https://github.com/HimelAhmed62
 * Description:       Intelligent, self-contained Facebook Messenger automation for WooCommerce powered by Google Gemini, OpenAI and Ollama. Collects orders and creates them with explicit customer confirmation.
 * Version:           2.2.2
 * Author:            Himel Ahmed
 * Author URI:        https://github.com/HimelAhmed62
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ai-messenger-automation
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      8.1
 * WC requires at least: 7.0
 * WC tested up to:   9.5
 *
 * @package           AIMessengerAutomation
 */

defined( 'ABSPATH' ) || exit;

// Plugin Constants
define( 'AMA_VERSION', '2.2.2' );
define( 'AMA_PLUGIN_FILE', __FILE__ );
define( 'AMA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'AMA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'AMA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Check requirements before booting.
 */
function ama_check_requirements(): bool {
	// PHP version check
	if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
		add_action( 'admin_notices', function() {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Ai Bot automation requires PHP version 8.1 or higher.', 'ai-messenger-automation' ) . '</p></div>';
		} );
		return false;
	}

	// WooCommerce active check
	if ( ! in_array( 'woocommerce/woocommerce.php', apply_filters( 'active_plugins', get_option( 'active_plugins' ) ), true ) &&
	     ! ( is_multisite() && array_key_exists( 'woocommerce/woocommerce.php', get_site_option( 'active_sitewide_plugins', [] ) ) ) ) {
		add_action( 'admin_notices', function() {
			echo '<div class="notice notice-warning"><p>' . esc_html__( 'Ai Bot automation requires WooCommerce to be installed and active.', 'ai-messenger-automation' ) . '</p></div>';
		} );
		return false;
	}

	return true;
}

/**
 * Declare High-Performance Order Storage (HPOS) compatibility for WooCommerce.
 */
add_action( 'before_woocommerce_init', function() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

/**
 * Load plugin after plugins have loaded.
 */
function ama_init(): void {
	if ( ! ama_check_requirements() ) {
		return;
	}

	require_once AMA_PLUGIN_DIR . 'includes/class-plugin.php';
	$plugin = new AMA_Plugin();
	$plugin->run();
}
add_action( 'plugins_loaded', 'ama_init' );

/**
 * Activation Hook.
 */
register_activation_hook( __FILE__, function() {
	require_once AMA_PLUGIN_DIR . 'includes/class-database.php';
	require_once AMA_PLUGIN_DIR . 'includes/class-settings.php';
	require_once AMA_PLUGIN_DIR . 'includes/class-activator.php';
	AMA_Activator::activate();
} );

/**
 * Deactivation Hook.
 */
register_deactivation_hook( __FILE__, function() {
	require_once AMA_PLUGIN_DIR . 'includes/class-deactivator.php';
	AMA_Deactivator::deactivate();
} );


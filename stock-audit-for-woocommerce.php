<?php
/**
 * Plugin Name: Stock Audit for WooCommerce
 * Description: The stock audit trail for WooCommerce: every unit in and out with its source and reason, physical counts that find the difference, and the cost of what went missing.
 * Author: FME Addons
 * Author URI: https://woocommerce.com/vendor/fmeaddons
 * Version: 1.0.0
 * Text Domain: stock-audit-for-woocommerce
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 * License: GPL-2.0+
 * License URI: http://www.gnu.org/licenses/gpl-2.0.txt
 * WC requires at least: 11.2
 * WC tested up to: 11.3
 * Requires PHP: 7.4
 * Requires at least: 7.1
 * Tested up to: 7.2
 *
 * @package EXT_SIA
 */

namespace EXT_SIA;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Plugin constants.
 * EXT_SIA_VERSION and the Version header above are the only places the version is set.
 */
if ( ! defined( 'EXT_SIA_VERSION' ) ) {
	define( 'EXT_SIA_VERSION', '1.0.0' );
}
if ( ! defined( 'EXT_SIA_FILE' ) ) {
	define( 'EXT_SIA_FILE', __FILE__ );
}
if ( ! defined( 'EXT_SIA_PLUGIN_DIR' ) ) {
	define( 'EXT_SIA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'EXT_SIA_PLUGIN_URL' ) ) {
	define( 'EXT_SIA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'EXT_SIA_PLUGIN_BASENAME' ) ) {
	define( 'EXT_SIA_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}
if ( ! defined( 'EXT_SIA_ASSETS_DIR' ) ) {
	define( 'EXT_SIA_ASSETS_DIR', EXT_SIA_PLUGIN_DIR . 'assets/' );
}
if ( ! defined( 'EXT_SIA_ASSETS_URL' ) ) {
	define( 'EXT_SIA_ASSETS_URL', EXT_SIA_PLUGIN_URL . 'assets/' );
}
if ( ! defined( 'EXT_SIA_TEXT_DOMAIN' ) ) {
	define( 'EXT_SIA_TEXT_DOMAIN', 'stock-audit-for-woocommerce' );
}

require_once __DIR__ . '/Core/Autoloader.php';

/**
 * Plugin activation handler.
 *
 * Creates the plugin's tables and grants capabilities on this site, or on
 * every site when network activated.
 *
 * @since 1.0.0
 * @param bool $network_wide Whether the plugin is being network activated.
 * @return void
 */
function ext_sia_activate( $network_wide = false ) {
	if ( ! class_exists( 'WooCommerce', false ) ) {
		deactivate_plugins( EXT_SIA_PLUGIN_BASENAME );
		wp_die(
			esc_html__( 'Stock Audit for WooCommerce requires WooCommerce to be installed and active.', 'stock-audit-for-woocommerce' ),
			esc_html__( 'Plugin dependency error', 'stock-audit-for-woocommerce' ),
			array( 'back_link' => true )
		);
	}
	\EXT_SIA\Core\Installer::activate( $network_wide );
}

/**
 * Deactivation removes this plugin's scheduled actions only. Data and settings stay.
 *
 * @since 1.0.0
 * @return void
 */
function ext_sia_deactivate() {
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'ext_sia' );
	}
}

register_activation_hook( __FILE__, 'EXT_SIA\\ext_sia_activate' );
register_deactivation_hook( __FILE__, 'EXT_SIA\\ext_sia_deactivate' );

/**
 * Settings link on the Plugins screen. Shown only when WooCommerce is available.
 *
 * @param array<string, mixed> $links Plugin action links.
 * @return array<string, mixed>
 */
function ext_sia_settings_link( $links ) {
	if ( ! class_exists( 'WooCommerce', false ) ) {
		return $links;
	}
	$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=stock-audit' ) ) . '">' . esc_html__( 'Settings', 'stock-audit-for-woocommerce' ) . '</a>';
	array_unshift( $links, $settings_link );
	return $links;
}
add_filter( 'plugin_action_links_' . EXT_SIA_PLUGIN_BASENAME, 'EXT_SIA\\ext_sia_settings_link' );

/**
 * Load translations on init.
 *
 * @return void
 */
function ext_sia_load_textdomain() {
	// Bundled translations live in this plugin's languages directory; this extension is not loaded from WordPress.org.
	load_plugin_textdomain( 'stock-audit-for-woocommerce', false, dirname( EXT_SIA_PLUGIN_BASENAME ) . '/languages' ); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- The plugin is sold on WooCommerce.com, not WordPress.org, so WordPress does not load its bundled translations by itself.
}

/**
 * Declare HPOS and Cart/Checkout blocks compatibility before WooCommerce initializes.
 *
 * @return void
 */
function ext_sia_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', EXT_SIA_FILE, true );
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', EXT_SIA_FILE, true );
	}
}

/**
 * Start the plugin after WooCommerce is available.
 * If WooCommerce is missing, deactivate this plugin.
 *
 * @return void
 */
function ext_sia_bootstrap() {
	if ( ! class_exists( 'WooCommerce', false ) ) {
		ext_sia_deactivate_for_missing_woocommerce();
		return;
	}
	\EXT_SIA\Plugin::boot();
}

/**
 * Deactivate this plugin when WooCommerce is not active.
 *
 * @return void
 */
function ext_sia_deactivate_for_missing_woocommerce() {
	if ( ! function_exists( 'deactivate_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	deactivate_plugins( EXT_SIA_PLUGIN_BASENAME );

	// Clear WordPress's activation flag so "Plugin activated" is not shown. The value is not used.
	unset( $_GET['activate'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only removes WordPress's activation flag so no "Plugin activated" notice shows; the value is not read.

	add_action( 'admin_notices', 'EXT_SIA\\ext_sia_missing_woocommerce_notice' );
}

/**
 * Admin notice when WooCommerce is missing or has been deactivated.
 *
 * @return void
 */
function ext_sia_missing_woocommerce_notice() {
	if ( ! current_user_can( 'activate_plugins' ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p>';
	echo esc_html__( 'Stock Audit for WooCommerce was deactivated because WooCommerce is not active.', 'stock-audit-for-woocommerce' );
	echo '</p></div>';
}

add_action( 'before_woocommerce_init', 'EXT_SIA\\ext_sia_declare_compatibility' );
add_action( 'init', 'EXT_SIA\\ext_sia_load_textdomain', 0 );
add_action( 'plugins_loaded', 'EXT_SIA\\ext_sia_bootstrap', 20 );
add_action( 'wp_initialize_site', array( '\EXT_SIA\Core\Installer', 'onNewSite' ), 20 );
add_filter( 'wpmu_drop_tables', array( '\EXT_SIA\Core\Installer', 'onDropSiteTables' ) );

<?php
/**
 * Plugin Interface
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Defines the contract for plugin functionality and lifecycle hooks.
 *
 * The plugin has no storefront output, so the reference plugin's wp_head,
 * wp_footer and the_content methods are not part of this contract.
 *
 * @since 1.0.0
 */
interface PluginInterface {

	/**
	 * Runs once when the plugin boots (inside plugins_loaded).
	 *
	 * @return void
	 */
	public function onPluginsLoaded();

	/**
	 * Hook for init action.
	 *
	 * @return void
	 */
	public function onInit();

	/**
	 * Hook for admin_enqueue_scripts action.
	 *
	 * @param string $hook_suffix The current admin page.
	 * @return void
	 */
	public function onAdminEnqueueScripts( $hook_suffix );

	/**
	 * Hook for admin_menu action.
	 *
	 * @return void
	 */
	public function onAdminMenu();

	/**
	 * Hook for admin_init action.
	 *
	 * @return void
	 */
	public function onAdminInit();

	/**
	 * Hook for rest_api_init action.
	 *
	 * @return void
	 */
	public function onRestApiInit();

	/**
	 * Plugin activation hook.
	 *
	 * @param bool $network_wide Whether the plugin is network activated.
	 * @return void
	 */
	public function onActivate( $network_wide = false );

	/**
	 * Plugin deactivation hook.
	 *
	 * @return void
	 */
	public function onDeactivate();

	/**
	 * Plugin uninstall method.
	 *
	 * @return void
	 */
	public function uninstall();
}

<?php
/**
 * Base plugin
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Wires WordPress lifecycle hooks to the PluginInterface methods.
 *
 * The constructor runs inside plugins_loaded, so onPluginsLoaded() is called
 * directly instead of being hooked (a hook added now would never fire).
 *
 * @since 1.0.0
 */
abstract class BasePlugin implements PluginInterface {

	/**
	 * Plugin display name.
	 *
	 * @var string
	 */
	protected $plugin_name;

	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	protected $version;

	/**
	 * Constructor.
	 *
	 * @param string $plugin_name Plugin display name.
	 * @param string $version     Plugin version.
	 */
	public function __construct( $plugin_name, $version ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;

		$this->init_hooks();
		$this->onPluginsLoaded();
	}

	/**
	 * Register lifecycle hooks.
	 *
	 * @return void
	 */
	protected function init_hooks() {
		add_action( 'init', array( $this, 'onInit' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'onAdminEnqueueScripts' ) );
		add_action( 'admin_menu', array( $this, 'onAdminMenu' ) );
		add_action( 'admin_init', array( $this, 'onAdminInit' ) );
		add_action( 'rest_api_init', array( $this, 'onRestApiInit' ) );
	}

	/**
	 * Override in child class if needed.
	 *
	 * @param bool $network_wide Whether the plugin is network activated.
	 * @return void
	 */
	public function onActivate( $network_wide = false ) {
	}

	/**
	 * Override in child class if needed.
	 *
	 * @return void
	 */
	public function onDeactivate() {
	}

	/**
	 * Override in child class if needed.
	 *
	 * @return void
	 */
	public function onPluginsLoaded() {
	}

	/**
	 * Override in child class if needed.
	 *
	 * @return void
	 */
	public function onInit() {
	}

	/**
	 * Override in child class if needed.
	 *
	 * @param string $hook_suffix The current admin page.
	 * @return void
	 */
	public function onAdminEnqueueScripts( $hook_suffix ) {
	}

	/**
	 * Override in child class if needed.
	 *
	 * @return void
	 */
	public function onAdminMenu() {
	}

	/**
	 * Override in child class if needed.
	 *
	 * @return void
	 */
	public function onAdminInit() {
	}

	/**
	 * Override in child class if needed.
	 *
	 * @return void
	 */
	public function onRestApiInit() {
	}

	/**
	 * Add an action.
	 *
	 * @param string   $hook          Hook name.
	 * @param callable $function_to_add Callback.
	 * @param int      $priority      Priority.
	 * @param int      $accepted_args Number of arguments.
	 * @return void
	 */
	protected function addAction( $hook, $function_to_add, $priority = 10, $accepted_args = 1 ) {
		add_action( $hook, $function_to_add, $priority, $accepted_args );
	}

	/**
	 * Add a filter.
	 *
	 * @param string   $tag           Hook name.
	 * @param callable $function_to_add Callback.
	 * @param int      $priority      Priority.
	 * @param int      $accepted_args Number of arguments.
	 * @return void
	 */
	protected function addFilter( $tag, $function_to_add, $priority = 10, $accepted_args = 1 ) {
		add_filter( $tag, $function_to_add, $priority, $accepted_args );
	}

	/**
	 * Override in child class if needed.
	 *
	 * @return void
	 */
	public function uninstall() {
	}
}

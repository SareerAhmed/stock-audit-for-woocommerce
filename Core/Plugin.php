<?php
/**
 * Plugin.json reader
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads plugin.json and gives the plugin's name, path, URL, namespace and version.
 *
 * @package EXT_SIA\Core
 * @since 1.0.0
 */
class Plugin {

	/**
	 * Stores the plugin configuration.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config = null;

	/**
	 * Get the plugin namespace with a trailing backslash, from plugin.json.
	 *
	 * @since 1.0.0
	 * @return string The plugin namespace, or an empty string when plugin.json has none.
	 */
	public static function namespace() {
		$namespace = self::getConfig( 'namespace' );
		return is_string( $namespace ) && '' !== $namespace ? $namespace . '\\' : '';
	}

	/**
	 * Get the plugin prefix from plugin.json.
	 *
	 * @since 1.0.0
	 * @return string|null
	 */
	public static function prefix() {
		return self::getConfig( 'prefix' );
	}

	/**
	 * Get the plugin configuration.
	 *
	 * @since 1.0.0
	 * @param string|null $key Optional. The specific configuration key to retrieve.
	 * @return mixed|null The configuration value or null if not found.
	 */
	public static function getConfig( $key = null ) {
		if ( null === self::$config ) {
			$config_file  = self::getPluginPath() . '/plugin.json';
			self::$config = array();
			if ( is_readable( $config_file ) ) {
				$data = json_decode( (string) file_get_contents( $config_file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file inside the plugin; WP_Filesystem is not available this early.
				if ( is_array( $data ) ) {
					self::$config = $data;
				}
			}
		}

		if ( null === $key ) {
			return self::$config;
		}

		return isset( self::$config[ $key ] ) ? self::$config[ $key ] : null;
	}

	/**
	 * Get the plugin folder name.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function getPluginName() {
		return basename( self::getPluginPath() );
	}

	/**
	 * Get the plugin path, without a trailing slash.
	 *
	 * @since 1.0.0
	 * @return string The full path to the plugin directory.
	 */
	public static function getPluginPath() {
		return dirname( __DIR__ );
	}

	/**
	 * Get the plugin URL, without a trailing slash.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function getPluginUrl() {
		return untrailingslashit( plugins_url( '', self::getPluginPath() . '/plugin.json' ) );
	}

	/**
	 * Get the version from plugin.json.
	 *
	 * @since 1.0.0
	 * @return string|null
	 */
	public static function getVersion() {
		return self::getConfig( 'version' );
	}
}

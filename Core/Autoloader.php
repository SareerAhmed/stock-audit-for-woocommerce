<?php
/**
 * Autoloader
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/Plugin.php';

/**
 * Autoloader class for automatically loading classes.
 *
 * Maps the plugin namespace from plugin.json to folders and files:
 * EXT_SIA\Core\Woo\WooSettings → Core/Woo/WooSettings.php,
 * EXT_SIA\Models\Ledger → Models/Ledger.php.
 *
 * The plugin folder is found from this file's location, so the plugin works
 * from any plugins directory.
 *
 * @package EXT_SIA\Core
 * @since 1.0.0
 */
class Autoloader {

	/**
	 * Register the autoloader.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( self::class, 'autoload' ) );
	}

	/**
	 * Autoload the given class.
	 *
	 * @since 1.0.0
	 * @param string $class_name The fully-qualified class name.
	 * @return void
	 */
	public static function autoload( $class_name ) {
		$prefix = Plugin::namespace();
		if ( '' === $prefix ) {
			return;
		}

		$len = strlen( $prefix );
		if ( strncmp( $prefix, $class_name, $len ) !== 0 ) {
			return;
		}

		$base_dir = Plugin::getPluginPath() . '/';

		// Convert namespace separators to "/" and drop anything that is not a class name character.
		$relative_class = substr( $class_name, $len );
		$relative_class = preg_replace( '/[^A-Za-z0-9_\/]/', '', str_replace( '\\', '/', $relative_class ) );
		$file           = $base_dir . $relative_class . '.php';

		// The file must exist and stay inside the plugin folder.
		$real_file = file_exists( $file ) ? realpath( $file ) : false;
		$real_base = realpath( $base_dir );
		if ( false !== $real_file && false !== $real_base && 0 === strpos( $real_file, $real_base ) ) {
			require $real_file; // nosemgrep -- path or nonce checked by this class.
		}
	}
}

// Register the autoloader.
Autoloader::register();

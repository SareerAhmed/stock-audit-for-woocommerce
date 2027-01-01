<?php
/**
 * Plugin resolver
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds which plugin (or theme) started a stock change by walking the call
 * stack once, and maps a plugin folder to its name (SPEC 11.3 "other plugins").
 *
 * WordPress core, WooCommerce and this plugin are skipped, so the first
 * remaining file under the plugins, mu-plugins or themes folder is the caller.
 *
 * @package EXT_SIA\Services\Ledger
 * @since 1.0.0
 */
class PluginResolver {

	/**
	 * Transient that caches folder => plugin name.
	 */
	const NAMES_TRANSIENT = 'ext_sia_plugin_names';

	/**
	 * Plugin folders that are never reported as the caller.
	 *
	 * @var string[]|null
	 */
	private static $ignored = null;

	/**
	 * Request cache of folder => name.
	 *
	 * @var array<int|string, string>|null
	 */
	private static $names = null;

	/**
	 * Slug of the plugin or theme that called into WooCommerce, or ''.
	 *
	 * Plugins: the folder name (or file name for single-file plugins).
	 * Must-use plugins: "mu:{file}". Themes: "theme:{folder}".
	 *
	 * @param array<int, array<string, mixed>>|null $trace Optional backtrace (for tests). Default: the current one.
	 * @return string
	 */
	public static function callerSlug( $trace = null ) {
		if ( null === $trace ) {
			$trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 60 ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Needed to name the plugin that changed stock (SPEC 11.3).
		}

		$plugins = self::normalise( WP_PLUGIN_DIR );
		$mu      = self::normalise( WPMU_PLUGIN_DIR );
		$themes  = self::normalise( get_theme_root() );
		$ignored = self::ignoredFolders();

		foreach ( $trace as $frame ) {
			if ( empty( $frame['file'] ) ) {
				continue;
			}
			$file = wp_normalize_path( $frame['file'] ); // PHP reports included files by their real path.

			if ( 0 === strpos( $file, $plugins . '/' ) ) {
				$folder = strtok( substr( $file, strlen( $plugins ) + 1 ), '/' );
				if ( in_array( $folder, $ignored, true ) ) {
					continue;
				}
				return sanitize_title( preg_replace( '/\.php$/', '', $folder ) );
			}
			if ( 0 === strpos( $file, $mu . '/' ) ) {
				return 'mu:' . sanitize_title( preg_replace( '/\.php$/', '', basename( $file ) ) );
			}
			if ( 0 === strpos( $file, $themes . '/' ) ) {
				return 'theme:' . sanitize_title( strtok( substr( $file, strlen( $themes ) + 1 ), '/' ) );
			}
		}
		return '';
	}

	/**
	 * Display name for a plugin slug from callerSlug(). Falls back to the slug.
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	public static function nameFor( $slug ) {
		$slug = (string) $slug;
		if ( '' === $slug || false !== strpos( $slug, ':' ) ) {
			return $slug;
		}
		$names = self::names();
		return isset( $names[ $slug ] ) ? $names[ $slug ] : $slug;
	}

	/**
	 * What to show for a ledger line's source: the label of a source key this plugin
	 * stores, else the plugin's name for a plugin folder (SPEC 7.1), else the source. The stored
	 * source stays the folder or key, which does not change when a plugin is renamed.
	 *
	 * @param string $type   Line type.
	 * @param string $source Stored source.
	 * @return string
	 */
	public static function sourceLabel( $type, $source ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- Kept for callers; a plugin folder is named on any line, a sale taken again by a plugin too.
		$source = (string) $source;
		$label  = Labels::source( $source );
		return $label !== $source ? $label : self::nameFor( $source );
	}

	/**
	 * Drops the cached name map. Hooked to plugin activation/deactivation/upgrade.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$names = null;
		delete_transient( self::NAMES_TRANSIENT );
	}

	/**
	 * Folder => plugin name, cached for a day.
	 *
	 * @return array<string, mixed>
	 */
	private static function names() {
		if ( null !== self::$names ) {
			return self::$names;
		}
		$names = get_transient( self::NAMES_TRANSIENT );
		if ( ! is_array( $names ) ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$names = array();
			foreach ( get_plugins() as $file => $data ) {
				$folder           = sanitize_title( preg_replace( '/\.php$/', '', strtok( $file, '/' ) ) );
				$names[ $folder ] = isset( $data['Name'] ) ? (string) $data['Name'] : $folder;
			}
			set_transient( self::NAMES_TRANSIENT, $names, DAY_IN_SECONDS );
		}
		self::$names = $names;
		return $names;
	}

	/**
	 * WooCommerce and this plugin, which are never "other plugins".
	 *
	 * @return string[]
	 */
	private static function ignoredFolders() {
		if ( null === self::$ignored ) {
			$folders = array( basename( EXT_SIA_PLUGIN_DIR ) );
			if ( defined( 'WC_PLUGIN_FILE' ) ) {
				$folders[] = basename( dirname( WC_PLUGIN_FILE ) );
			}
			/**
			 * Filters plugin folders that are never named as the source of a stock change.
			 *
			 * @since 1.0.0
			 * @param string[] $folders Plugin folder names.
			 */
			self::$ignored = (array) apply_filters( 'ext_sia_ignored_caller_plugins', $folders );
		}
		return self::$ignored;
	}

	/**
	 * Normalises a path: forward slashes, real path when it exists, no trailing slash.
	 *
	 * @param string $path Path.
	 * @return string
	 */
	private static function normalise( $path ) {
		$real = realpath( $path );
		return untrailingslashit( wp_normalize_path( false !== $real ? $real : $path ) );
	}
}

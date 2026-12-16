<?php
/**
 * Uninstaller
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Removes this plugin's data on uninstall, but only when the merchant chose
 * "Remove all data on uninstall" (SPEC 7.11: the default is to keep history).
 *
 * Scheduled actions are always removed. Products, orders and their stock are never touched.
 */
class Uninstaller {

	/**
	 * Run cleanup for the current site, or every site on a network.
	 *
	 * @return void
	 */
	public static function uninstall() {
		if ( is_multisite() ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::cleanupSite();
				restore_current_blog();
			}
			return;
		}
		self::cleanupSite();
	}

	/**
	 * Whether the merchant asked for data removal on this site.
	 *
	 * Reads the stored option directly: the settings classes need WooCommerce, which may be inactive during uninstall.
	 *
	 * @return bool
	 */
	public static function shouldRemoveData() {
		$settings = get_option( \EXT_SIA\Etc\Configs::EXT_SETTINGS_KEY, array() );
		$value    = isset( $settings['uninstall']['remove_data'] ) ? $settings['uninstall']['remove_data'] : false;
		return \EXT_SIA\Services\Flag::isOn( $value );
	}

	/**
	 * Clean up the current site.
	 *
	 * @return void
	 */
	public static function cleanupSite() {
		// Data never moved from the old "sia" prefix is moved first, then kept or removed like the rest.
		PrefixMigration::run();
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'ext_sia' );
		}

		if ( ! self::shouldRemoveData() ) {
			return;
		}

		global $wpdb;

		foreach ( Installer::models() as $model ) {
			$model::dropTable();
		}

		delete_option( \EXT_SIA\Etc\Configs::EXT_SETTINGS_KEY );
		delete_option( Installer::OPTION_VERSION );
		self::deleteOptionLike( $wpdb->esc_like( 'ext_sia_' ) . '%' );
		self::deleteOptionLike( $wpdb->esc_like( '_transient_ext_sia_' ) . '%' );
		self::deleteOptionLike( $wpdb->esc_like( '_transient_timeout_ext_sia_' ) . '%' );

		$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => 'ext_sia_saved_views' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Uninstall removes every row for this plugin's user meta key.
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_ext_sia_cost' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Uninstall removes every row for this plugin's product meta key.

		Capabilities::remove();
		self::removeExportFiles();
	}

	/**
	 * Removes the export folder (uploads/ext-sia-exports) of the current site.
	 *
	 * @return void
	 */
	private static function removeExportFiles() {
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . 'ext-sia-exports/';
		if ( ! is_dir( $dir ) ) {
			return;
		}
		// scandir(), not glob() with GLOB_BRACE: that flag does not exist on some
		// systems (Alpine Linux, Solaris), and the folder holds .htaccess too.
		$names = scandir( $dir );
		foreach ( false === $names ? array() : $names as $name ) {
			if ( is_file( $dir . $name ) ) {
				wp_delete_file( $dir . $name );
			}
		}
		@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The plugin's own, now empty, folder.
	}

	/**
	 * Delete options matching a LIKE pattern. The pattern must already be escaped.
	 *
	 * @param string $like Escaped LIKE pattern including the trailing wildcard.
	 * @return void
	 */
	private static function deleteOptionLike( $like ) {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall lists matching options so each one is deleted. A cached list could leave options behind.
		if ( ! is_array( $names ) ) {
			return;
		}
		foreach ( $names as $name ) {
			if ( is_string( $name ) && ( 0 === strpos( $name, 'ext_sia_' ) || 0 === strpos( $name, '_transient_ext_sia_' ) || 0 === strpos( $name, '_transient_timeout_ext_sia_' ) ) ) {
				delete_option( $name );
			}
		}
	}
}

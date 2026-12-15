<?php
/**
 * Base model
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared helpers for models that own a custom table.
 *
 * Each model declares TABLE (suffix after $wpdb->prefix) and schema(); the
 * table is created with dbDelta() exactly like the reference's UsageLogs.
 *
 * @since 1.0.0
 */
abstract class BaseModel {

	/**
	 * Table suffix after $wpdb->prefix. Override in each model.
	 */
	const TABLE = '';

	/**
	 * CREATE TABLE statement for dbDelta().
	 *
	 * @param string $table           Prefixed table name.
	 * @param string $charset_collate Charset and collation clause.
	 * @return string
	 */
	abstract protected static function schema( $table, $charset_collate );

	/**
	 * Prefixed table name for the current site.
	 *
	 * @return string
	 */
	public static function tableName() {
		global $wpdb;
		return $wpdb->prefix . static::TABLE;
	}

	/**
	 * Create or update the table.
	 *
	 * @return void
	 */
	public static function createTable() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( static::schema( static::tableName(), $wpdb->get_charset_collate() ) );
	}

	/**
	 * Drop the table. Used only by the uninstaller when the merchant chose to remove data.
	 *
	 * @return void
	 */
	public static function dropTable() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( static::tableName() ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- Uninstall drops this plugin's own table; the name is a class constant plus the site prefix.
	}

	/**
	 * Whether the table exists.
	 *
	 * @return bool
	 */
	public static function tableExists() {
		global $wpdb;
		$table = static::tableName();
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema check; a cached answer could be stale right after install.
	}
}

<?php
/**
 * PrefixMigration
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-time move of a site's data from the old "sia" prefix to "ext_sia"
 * (docs/PREFIX-CHANGE-PLAN.md): tables, options, product/order/user meta,
 * capabilities and the Stock Counter role, scheduled actions and the export folder.
 *
 * Runs for the current site at the start of Installer::install() and of the
 * uninstall cleanup, and only while the old schema option sia_db_version
 * exists, so it does nothing on new sites and nothing the second time.
 * The old data always wins over anything the new code created before the
 * move (empty tables and default reasons).
 *
 * @since 1.0.0
 */
class PrefixMigration {

	/**
	 * Old schema version option: present only on sites installed before the rename.
	 */
	const OLD_VERSION_OPTION = 'sia_db_version';

	/**
	 * Old prefix and new prefix of every stored name.
	 */
	const OLD = 'sia_';
	const NEW = 'ext_sia_';

	/**
	 * Options moved to their new names (old suffix after "sia_").
	 */
	const OPTIONS = array(
		'settings',
		'rebuild_progress',
		'db_check_interval',
		'db_check_last',
		'alert_frequency',
		'webhook_secret',
		'cycle_plan',
	);

	/**
	 * Cached values with fixed names, removed instead of moved (rebuilt on demand).
	 */
	const TRANSIENTS = array( 'sia_ledger_filter_options', 'sia_plugin_names' );

	/**
	 * Product meta keys moved to their new names.
	 */
	const PRODUCT_META = array( '_sia_cost', '_sia_demo' );

	/**
	 * Order meta keys moved through the order API (HPOS safe).
	 */
	const ORDER_META = array( '_sia_demo' );

	/**
	 * User meta keys moved to their new names.
	 */
	const USER_META = array( 'sia_saved_views' );

	/**
	 * Old capabilities, in the same order as Capabilities::all().
	 */
	const OLD_CAPS = array( 'sia_view_ledger', 'sia_adjust_stock', 'sia_count_stock', 'sia_approve', 'sia_manage_settings' );

	/**
	 * Old Stock Counter role.
	 */
	const OLD_ROLE = 'sia_stock_counter';

	/**
	 * Old Action Scheduler group.
	 */
	const OLD_GROUP = 'sia';

	/**
	 * Old export folder name inside uploads.
	 */
	const OLD_EXPORT_DIR = 'sia-exports';

	/**
	 * Whether the current site still holds data under the old prefix.
	 *
	 * @return bool
	 */
	public static function needed() {
		return false !== get_option( self::OLD_VERSION_OPTION, false );
	}

	/**
	 * Move the current site's data when it still uses the old prefix.
	 *
	 * @return bool Whether anything was moved.
	 */
	public static function run() {
		if ( ! self::needed() ) {
			return false;
		}

		self::moveTables();
		self::moveOptions();
		self::moveProductMeta();
		self::moveOrderMeta();
		self::moveUserMeta();
		self::moveCapabilities();
		self::moveSchedules();
		self::moveExportFolder();

		// Last: the old version option is what marks the site as not moved yet.
		delete_option( self::OLD_VERSION_OPTION );

		/**
		 * Fires after a site's data moved from the old "sia" prefix to "ext_sia".
		 *
		 * @since 1.0.0
		 */
		do_action( 'ext_sia_prefix_migrated' );

		return true;
	}

	/**
	 * Old table name for a model: the same suffix with the old prefix.
	 *
	 * @param string $model Model class.
	 * @return string
	 */
	public static function oldTableName( $model ) {
		global $wpdb;
		return $wpdb->prefix . self::OLD . substr( $model::TABLE, strlen( self::NEW ) );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $table Full table name.
	 * @return bool
	 */
	private static function tableExists( $table ) {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time schema check during the prefix move.
	}

	/**
	 * Rename every old table. A new table that already exists is one the new
	 * code created before the move (empty, or holding only default reasons): it
	 * is dropped so the old table with the merchant's data takes its name.
	 *
	 * @return void
	 */
	private static function moveTables() {
		global $wpdb;
		foreach ( Installer::models() as $model ) {
			$old = self::oldTableName( $model );
			$new = (string) $model::tableName();
			if ( ! self::tableExists( $old ) ) {
				continue;
			}
			if ( self::tableExists( $new ) ) {
				$wpdb->query( 'DROP TABLE `' . esc_sql( $new ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- Drops this plugin's own table created before the move; the old table with the data replaces it. Name is a class constant plus the site prefix.
			}
			$wpdb->query( 'RENAME TABLE `' . esc_sql( $old ) . '` TO `' . esc_sql( $new ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- One-time rename of this plugin's own table; names are class constants plus the site prefix.
		}
	}

	/**
	 * Move options (keeping their autoload setting), drop cached values and
	 * unfinished export cursors.
	 *
	 * @return void
	 */
	private static function moveOptions() {
		global $wpdb;
		foreach ( self::OPTIONS as $suffix ) {
			$old = self::OLD . $suffix;
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $old ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the autoload flag, which get_option() does not return.
			if ( ! $row ) {
				continue;
			}
			$autoload = in_array( $row->autoload, array( 'no', 'off', 'auto-off' ), true ) ? false : null;
			update_option( self::NEW . $suffix, get_option( $old ), $autoload );
			delete_option( $old );
		}
		foreach ( self::TRANSIENTS as $name ) {
			delete_transient( $name );
		}
		$like = $wpdb->esc_like( self::OLD . 'export_cursor_' ) . '%';
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ) as $name ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Option names are per export id; no API lists them.
			delete_option( $name );
		}
	}

	/**
	 * Rename product meta keys. Products are posts; orders are left to moveOrderMeta().
	 *
	 * @return void
	 */
	private static function moveProductMeta() {
		global $wpdb;
		foreach ( self::PRODUCT_META as $key ) {
			$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time key rename on products only; one query instead of a load and save per product.
				$wpdb->prepare(
					"UPDATE {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id SET m.meta_key = %s WHERE m.meta_key = %s AND p.post_type IN ('product', 'product_variation')",
					'_' . self::NEW . substr( $key, strlen( '_' . self::OLD ) ),
					$key
				)
			);
		}
		wp_cache_flush_group( 'post_meta' );
	}

	/**
	 * Move order meta through the order API, so HPOS and the posts copy stay in step.
	 *
	 * @return void
	 */
	private static function moveOrderMeta() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		foreach ( self::ORDER_META as $key ) {
			$new    = '_' . self::NEW . substr( $key, strlen( '_' . self::OLD ) );
			$orders = wc_get_orders(
				array(
					'limit'    => -1,
					'type'     => 'shop_order',
					'status'   => array_keys( wc_get_order_statuses() ),
					'meta_key' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time move; only demo orders carry this key.
				)
			);
			foreach ( $orders as $order ) {
				$order->update_meta_data( $new, $order->get_meta( $key ) );
				$order->delete_meta_data( $key );
				$order->save();
			}
		}
	}

	/**
	 * Rename user meta keys.
	 *
	 * @return void
	 */
	private static function moveUserMeta() {
		global $wpdb;
		foreach ( self::USER_META as $key ) {
			$wpdb->update( $wpdb->usermeta, array( 'meta_key' => self::NEW . substr( $key, strlen( self::OLD ) ) ), array( 'meta_key' => $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One-time key rename for this plugin's user meta.
		}
		wp_cache_flush_group( 'user_meta' );
	}

	/**
	 * Give every role and user that had an old capability the new one, move
	 * Stock Counter users to the new role, then remove the old names.
	 *
	 * @return void
	 */
	private static function moveCapabilities() {
		$map = array_combine( self::OLD_CAPS, Capabilities::all() );

		foreach ( array_keys( wp_roles()->roles ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role || self::OLD_ROLE === $role_name ) {
				continue;
			}
			foreach ( $map as $old => $new ) {
				if ( isset( $role->capabilities[ $old ] ) ) {
					$role->add_cap( $new, (bool) $role->capabilities[ $old ] );
					$role->remove_cap( $old );
				}
			}
		}

		// The new role with its capabilities, before users move to it.
		Capabilities::add();

		$users = get_users(
			array(
				'role'   => self::OLD_ROLE,
				'fields' => 'all',
			)
		);
		foreach ( $users as $user ) {
			$user->add_role( Capabilities::COUNTER_ROLE );
			$user->remove_role( self::OLD_ROLE );
		}

		// Capabilities given to single users.
		$users = get_users(
			array(
				'capability__in' => self::OLD_CAPS,
				'fields'         => 'all',
			)
		);
		foreach ( $users as $user ) {
			foreach ( $map as $old => $new ) {
				if ( isset( $user->caps[ $old ] ) ) {
					$user->add_cap( $new, (bool) $user->caps[ $old ] );
					$user->remove_cap( $old );
				}
			}
		}

		remove_role( self::OLD_ROLE );
	}

	/**
	 * Drop the old group's scheduled actions; Scheduler schedules the new ones.
	 *
	 * @return void
	 */
	private static function moveSchedules() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), self::OLD_GROUP );
		}
	}

	/**
	 * Rename the export folder, so finished exports can still be downloaded.
	 *
	 * @return void
	 */
	private static function moveExportFolder() {
		$uploads = wp_upload_dir( null, false );
		if ( empty( $uploads['basedir'] ) ) {
			return;
		}
		$base = trailingslashit( $uploads['basedir'] );
		$old  = $base . self::OLD_EXPORT_DIR;
		$new  = $base . 'ext-sia-exports';
		if ( is_dir( $old ) && ! file_exists( $new ) ) {
			rename( $old, $new ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- One-time folder rename in uploads; WP_Filesystem may need credentials during a request.
		}
	}
}

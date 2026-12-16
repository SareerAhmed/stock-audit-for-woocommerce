<?php
/**
 * Installer
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates and upgrades the plugin's tables and grants capabilities.
 *
 * Runs on activation and again on init whenever the stored schema version
 * differs from DB_VERSION (the reference's maybeInstall() pattern, with one
 * version option for all tables).
 *
 * @since 1.0.0
 */
class Installer {

	/**
	 * Schema version. Bump when any createTable() changes.
	 */
	const DB_VERSION = '11';

	/**
	 * Option holding the installed schema version.
	 */
	const OPTION_VERSION = 'ext_sia_db_version';

	/**
	 * Set on activation: the next admin page queues again any count or bulk
	 * adjustment whose waiting steps deactivation removed.
	 */
	const RESUME_OPTION = 'ext_sia_resume_jobs';

	/**
	 * Model classes that own a table.
	 *
	 * @return string[]
	 */
	public static function models() {
		return array(
			\EXT_SIA\Models\Ledger::class,
			\EXT_SIA\Models\Events::class,
			\EXT_SIA\Models\Reasons::class,
			\EXT_SIA\Models\PriceHistory::class,
			\EXT_SIA\Models\Counts::class,
			\EXT_SIA\Models\CountLines::class,
			\EXT_SIA\Models\CountScans::class,
			\EXT_SIA\Models\Adjustments::class,
			\EXT_SIA\Models\AdjustmentLines::class,
			\EXT_SIA\Models\Anomalies::class,
			\EXT_SIA\Models\PeriodTotals::class,
			\EXT_SIA\Models\ReportsSchedule::class,
			\EXT_SIA\Models\Exports::class,
		);
	}

	/**
	 * Create or upgrade all tables for the current site, grant capabilities and store the schema version.
	 *
	 * @return void
	 */
	public static function install() {
		// Before any table is created: move data still under the old "sia" prefix (DB version 11).
		PrefixMigration::run();
		foreach ( self::models() as $model ) {
			$model::createTable();
		}
		Capabilities::add();
		\EXT_SIA\Services\Reasons\ReasonRepository::flush();
		\EXT_SIA\Services\Reasons\ReasonRepository::seedDefaults();
		\EXT_SIA\Services\Counts\CountApplier::backfillValues();
		update_option( self::OPTION_VERSION, self::DB_VERSION, false );

		/**
		 * Fires after the plugin's tables and capabilities are installed or upgraded on a site.
		 *
		 * @since 1.0.0
		 */
		do_action( 'ext_sia_installed' );
	}

	/**
	 * Install when the stored schema version is not the current one.
	 *
	 * @return void
	 */
	public static function maybeInstall() {
		if ( get_option( self::OPTION_VERSION ) === self::DB_VERSION ) {
			return;
		}
		self::install();
	}

	/**
	 * Activation: install on this site, or on every site when network activated.
	 *
	 * @param bool $network_wide Whether the plugin is being network activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ) {
		if ( is_multisite() && $network_wide ) {
			$site_ids = get_sites(
				array(
					'fields' => 'ids',
					'number' => 0,
				)
			);
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::install();
				\EXT_SIA\Services\History\HistoryRebuilder::onActivate();
				update_option( self::RESUME_OPTION, 1, false );
				restore_current_blog();
			}
			return;
		}
		self::install();
		// First activation: queue rebuilding past sales and refunds (M12).
		\EXT_SIA\Services\History\HistoryRebuilder::onActivate();
		update_option( self::RESUME_OPTION, 1, false );
	}

	/**
	 * On the first admin page after activation: queues again the counts and
	 * bulk adjustments left half applied or half undone when the plugin was
	 * deactivated (deactivation removes this plugin's waiting steps).
	 *
	 * @return void
	 */
	public static function resumeJobs() {
		if ( ! get_option( self::RESUME_OPTION, false ) || ! Scheduler::available() ) {
			return;
		}
		delete_option( self::RESUME_OPTION );
		\EXT_SIA\Services\Counts\CountApplier::resumeStalled();
		\EXT_SIA\Services\Adjustments\AdjustmentService::resumeStalled();
	}

	/**
	 * Install on a new site of a network where the plugin is network activated.
	 *
	 * @param \WP_Site $site New site.
	 * @return void
	 */
	public static function onNewSite( $site ) {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( EXT_SIA_PLUGIN_BASENAME ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::install();
		restore_current_blog();
	}

	/**
	 * Remove a deleted site's tables (WordPress passes them through this filter).
	 *
	 * @param string[] $tables Table names WordPress will drop for the site.
	 * @return string[]
	 */
	public static function onDropSiteTables( $tables ) {
		foreach ( self::models() as $model ) {
			$tables[] = $model::tableName();
		}
		return $tables;
	}
}

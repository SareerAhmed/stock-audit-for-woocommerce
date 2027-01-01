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
 * Cleans up on uninstall without deleting any data (SPEC 7.11, owner's
 * decision 2026-12-31): the stock history, counts, settings and the Stock
 * Counter role are kept, so reinstalling the plugin continues the same
 * ledger. Scheduled actions are removed. Products, orders and their stock
 * are never touched.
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
	 * Clean up the current site.
	 *
	 * @return void
	 */
	public static function cleanupSite() {
		// Data never moved from the old "sia" prefix is moved, so it is kept with the rest.
		PrefixMigration::run();
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), 'ext_sia' );
		}
	}
}

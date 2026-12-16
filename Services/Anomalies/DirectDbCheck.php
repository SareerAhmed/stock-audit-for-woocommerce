<?php
/**
 * Direct database check
 *
 * @package EXT_SIA\Services\Anomalies
 */

namespace EXT_SIA\Services\Anomalies;

use EXT_SIA\Core\Scheduler;
use EXT_SIA\Services\Cost\PriceSnapshot;
use EXT_SIA\Services\Counts\CountBuilder;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Services\Reports\StockAsOf;
use EXT_SIA\Services\SettingsReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class DirectDbCheck
 *
 * Finds stock changed outside WordPress (raw SQL on `_stock`), SPEC 7.1:
 * in the background, compares every stock owner's `_stock` with the
 * `qty_after` of its last ledger line. A difference is written as a ledger
 * line of type "direct_db" with source "unknown" ("Direct database
 * change"), which the unknown-source rule flags. Products with no ledger
 * line yet have no baseline and are skipped.
 *
 * Runs on the interval in Settings → Background checks (Action Scheduler,
 * hook `ext_sia_direct_db_check`), or now from the Anomalies page.
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies
 * @since 1.0.0
 */
class DirectDbCheck {

	/**
	 * Action Scheduler hook.
	 */
	const HOOK = 'ext_sia_direct_db_check';

	/**
	 * Option holding the interval the action was scheduled with.
	 */
	const OPTION = 'ext_sia_db_check_interval';

	/**
	 * Option holding the last run: time (UTC) and changes found.
	 */
	const LAST_RUN = 'ext_sia_db_check_last';

	/**
	 * Intervals in seconds.
	 */
	const INTERVALS = array(
		'hourly'     => HOUR_IN_SECONDS,
		'twicedaily' => 12 * HOUR_IN_SECONDS,
		'daily'      => DAY_IN_SECONDS,
	);

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( 'admin_init', array( __CLASS__, 'maybeSchedule' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'maybeSchedule' ) );
	}

	/**
	 * Keeps the recurring action in step with the setting.
	 *
	 * @return void
	 */
	public static function maybeSchedule() {
		if ( ! Scheduler::available() ) {
			return;
		}
		$interval = (string) SettingsReader::value( 'background_checks', 'db_check_interval', 'daily' );
		$current  = (string) get_option( self::OPTION, '' );
		$has      = Scheduler::has( self::HOOK );
		if ( $interval === $current && ( $has || 'off' === $interval ) ) {
			return;
		}
		Scheduler::cancel( self::HOOK );
		if ( isset( self::INTERVALS[ $interval ] ) ) {
			Scheduler::recurring( time() + 10 * MINUTE_IN_SECONDS, self::INTERVALS[ $interval ], self::HOOK );
		}
		update_option( self::OPTION, $interval, false );
	}

	/**
	 * Compares live stock with the ledger and records differences.
	 *
	 * @return int Changes found.
	 */
	public static function run() {
		$owners = CountBuilder::owners();
		$found  = 0;
		foreach ( array_chunk( $owners, 1000 ) as $chunk ) {
			// The newest line of each product, whatever its location: balances are totals.
			$last = StockAsOf::lastLines( $chunk );
			foreach ( StockAsOf::currentStock( $chunk ) as $id => $qty ) {
				if ( ! isset( $last[ $id ] ) ) {
					continue;
				}
				$before = (float) $last[ $id ]->qty_after;
				if ( abs( $qty - $before ) < 0.0001 ) {
					continue;
				}
				$product = wc_get_product( $id );
				LedgerWriter::write(
					array_merge(
						PriceSnapshot::forProduct( $product ),
						array(
							'product_id' => $id,
							'parent_id'  => $product ? (int) $product->get_parent_id() : 0,
							'type'       => 'direct_db',
							'source'     => 'unknown',
							'qty_before' => $before,
							'qty_change' => $qty - $before,
							'qty_after'  => $qty,
							'user_id'    => 0,
							'event_id'   => null,
							'note'       => __( 'Found by the direct database check: stock was changed without WordPress.', 'stock-audit-for-woocommerce' ),
						)
					)
				);
				++$found;
			}
			wp_cache_flush_runtime();
		}
		update_option(
			self::LAST_RUN,
			array(
				'at'    => current_time( 'mysql', true ),
				'found' => $found,
			),
			false
		);
		return $found;
	}
}

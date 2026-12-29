<?php
/**
 * Direct database check
 *
 * @package EXT_SIA\Services\Anomalies
 */

namespace EXT_SIA\Services\Anomalies;

use EXT_SIA\Core\Scheduler;
use EXT_SIA\Services\Cost\PriceSnapshot;
use EXT_SIA\Services\History\HistoryRebuilder;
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
	 * Compares live stock with the ledger and records differences. A
	 * difference is first explained by order movements the ledger missed
	 * (stock reduced or put back while the plugin was off): those are written
	 * as rebuilt lines of their orders. What is left is written as a direct
	 * database change.
	 *
	 * @return int Changes found that no order explains.
	 */
	public static function run() {
		$owners = CountBuilder::owners();
		$found  = 0;
		$orders = 0;
		foreach ( array_chunk( $owners, 1000 ) as $chunk ) {
			// The newest line of each product, whatever its location: balances are totals.
			$last  = StockAsOf::lastLines( $chunk );
			$diffs = array();
			foreach ( StockAsOf::currentStock( $chunk ) as $id => $qty ) {
				if ( ! isset( $last[ $id ] ) ) {
					continue;
				}
				$before = (float) $last[ $id ]->qty_after;
				if ( abs( $qty - $before ) < 0.0001 ) {
					continue;
				}
				$diffs[ $id ] = array(
					'before' => $before,
					'qty'    => (float) $qty,
					'after'  => (int) strtotime( $last[ $id ]->created_at . ' UTC' ),
				);
			}
			$missed = self::missedOrderLines( $diffs );
			foreach ( $diffs as $id => $diff ) {
				$product = wc_get_product( $id );
				$running = $diff['before'];
				foreach ( isset( $missed[ $id ] ) ? $missed[ $id ] : array() as $line ) {
					$at = (int) $line['at'];
					unset( $line['at'] );
					LedgerWriter::write(
						array_merge(
							$line,
							array(
								'qty_before' => $running,
								'qty_after'  => $running + (float) $line['qty_change'],
								'created_at' => gmdate( 'Y-m-d H:i:s', $at ),
							)
						)
					);
					$running += (float) $line['qty_change'];
					++$orders;
				}
				if ( abs( $diff['qty'] - $running ) < 0.0001 ) {
					continue;
				}
				LedgerWriter::write(
					array_merge(
						PriceSnapshot::forProduct( $product ),
						array(
							'product_id' => $id,
							'parent_id'  => $product ? (int) $product->get_parent_id() : 0,
							'type'       => 'direct_db',
							'source'     => 'unknown',
							'qty_before' => $running,
							'qty_change' => $diff['qty'] - $running,
							'qty_after'  => $diff['qty'],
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
				'at'          => current_time( 'mysql', true ),
				'found'       => $found,
				'from_orders' => $orders,
			),
			false
		);
		return $found;
	}

	/**
	 * Order movements the ledger missed, for products whose stock differs:
	 * orders changed since the oldest of their last ledger lines are read
	 * once, then each product's notes after its own last line.
	 *
	 * @param array<int, array<string, mixed>> $diffs Product id => before, qty, after (timestamp of its last line).
	 * @return array<int, array<int, array<string, mixed>>> Product id => lines (HistoryRebuilder::missedLines()), oldest first.
	 */
	private static function missedOrderLines( array $diffs ) {
		if ( ! $diffs ) {
			return array();
		}
		$since = min( wp_list_pluck( $diffs, 'after' ) );
		$ids   = wc_get_orders(
			array(
				'type'          => 'shop_order',
				'status'        => array_keys( wc_get_order_statuses() ),
				'date_modified' => '>=' . $since,
				'limit'         => -1,
				'return'        => 'ids',
			)
		);
		$out   = array();
		foreach ( (array) $ids as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}
			foreach ( $diffs as $id => $diff ) {
				foreach ( HistoryRebuilder::missedLines( $order, $id, $diff['after'] ) as $line ) {
					$out[ $id ][] = $line;
				}
			}
		}
		foreach ( $out as $id => $lines ) {
			usort(
				$lines,
				function ( $a, $b ) {
					return $a['at'] <=> $b['at'];
				}
			);
			$out[ $id ] = $lines;
		}
		return $out;
	}
}

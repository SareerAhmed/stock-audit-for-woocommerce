<?php
/**
 * Applies and undoes approved counts
 *
 * @package EXT_SIA\Services\Counts
 */

namespace EXT_SIA\Services\Counts;

use EXT_SIA\Core\Scheduler;
use EXT_SIA\Models\CountLines;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Cost\CostResolver;
use EXT_SIA\Services\Ledger\EventGrouper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountApplier
 *
 * Apply (SPEC 7.3 "Counting while trading"): each accepted line changes
 * stock by counted − expected at the moment it was counted, as a delta
 * (increase / decrease, never "set"), so sales made between counting and
 * applying are kept. Every change is a ledger line of type "count" in one
 * event, with the line's quantity before and after: that is the backup the
 * undo works from.
 *
 * Undo: reverses each line's own applied change as a "count_undo" ledger
 * line, so later sales, refunds and receipts stay counted, and any past
 * count (not only the last) can be undone. Products deleted since are
 * skipped and listed.
 *
 * Large counts run in batches through Action Scheduler, like adjustments;
 * a conditional UPDATE claims each line so it is never applied twice.
 *
 * @package EXT_SIA\Services\Counts
 * @since 1.0.0
 */
class CountApplier {

	/**
	 * Lines per batch.
	 */
	const BATCH = 100;

	/**
	 * Action Scheduler hooks.
	 */
	const HOOK_APPLY = 'ext_sia_count_apply_batch';
	const HOOK_UNDO  = 'ext_sia_count_undo_batch';

	/**
	 * Registers the background callbacks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK_APPLY, array( __CLASS__, 'backgroundApply' ) );
		add_action( self::HOOK_UNDO, array( __CLASS__, 'backgroundUndo' ) );
	}

	/**
	 * Starts applying an approved count.
	 *
	 * @param int  $id      Count id.
	 * @param int  $user_id User.
	 * @param bool $sync    Apply every batch in this request.
	 * @return object|\WP_Error
	 */
	public static function apply( $id, $user_id, $sync = false ) {
		$row = CountSession::find( $id );
		if ( ! $row ) {
			return CountSession::notFound();
		}
		$fields = $row->approved_by ? array() : array( 'approved_by' => (int) $user_id );
		if ( 'approved' !== $row->status || ! CountSession::transition( $id, 'approved', 'applying', $fields ) ) {
			return CountSession::error( 'ext_sia_count_state', __( 'Only an approved count can be applied, and only once.', 'stock-audit-for-woocommerce' ), 409 );
		}
		if ( $sync || self::pending( $id, 'apply' ) <= self::BATCH || ! Scheduler::available() ) {
			do {
				$done = self::applyBatch( $id );
			} while ( ! $done );
		} else {
			Scheduler::enqueue( self::HOOK_APPLY, array( (int) $id ) );
		}
		return CountSession::find( $id );
	}

	/**
	 * Queues again every count left half applied or half undone with no step
	 * waiting (deactivation removes this plugin's waiting steps). Each batch
	 * picks up only the lines not yet done, so nothing is applied twice.
	 *
	 * @return void
	 */
	public static function resumeStalled() {
		global $wpdb;
		$table = \EXT_SIA\Models\Counts::tableName();
		$rows  = $wpdb->get_results( "SELECT id, status FROM {$table} WHERE status IN ('applying','undoing')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant; read once after activation.
		foreach ( (array) $rows as $row ) {
			$hook = 'applying' === $row->status ? self::HOOK_APPLY : self::HOOK_UNDO;
			if ( ! Scheduler::has( $hook, array( (int) $row->id ) ) ) {
				Scheduler::enqueue( $hook, array( (int) $row->id ) );
			}
		}
	}

	/**
	 * Action Scheduler callback: one batch, then queues the next.
	 *
	 * @param int $id Count id.
	 * @return void
	 */
	public static function backgroundApply( $id ) {
		if ( ! self::applyBatch( (int) $id ) ) {
			Scheduler::enqueue( self::HOOK_APPLY, array( (int) $id ), false );
		}
	}

	/**
	 * Applies up to BATCH accepted lines.
	 *
	 * @param int $id Count id.
	 * @return bool True when finished.
	 */
	public static function applyBatch( $id ) {
		global $wpdb;
		$row = CountSession::find( $id );
		if ( ! $row || 'applying' !== $row->status ) {
			return true;
		}
		$user_id  = (int) ( $row->approved_by ? $row->approved_by : $row->created_by );
		$event_id = (int) $row->event_id;
		if ( ! $event_id ) {
			$event_id = EventGrouper::open( 'count', self::source( $row ), $user_id );
			self::update( $id, array( 'event_id' => $event_id ) );
		}

		$table   = CountLines::tableName();
		$lines   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE count_id = %d AND status = 'accepted' AND result IS NULL ORDER BY id LIMIT %d", $id, self::BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		$written = 0;
		foreach ( $lines as $line ) {
			if ( ! self::claim( $line->id, null, 'working' ) ) {
				continue;
			}
			$outcome = CountSession::outcome( $line );
			$change  = null === $outcome['change'] ? 0.0 : (float) wc_stock_amount( $outcome['change'] );
			$values  = self::values( (int) $line->product_id );
			if ( 0.0 === $change ) {
				self::updateLine(
					$line->id,
					array_merge(
						$values,
						array(
							'result'         => 'unchanged',
							'applied_change' => 0,
						)
					)
				);
				continue;
			}
			$result = AdjustmentService::changeStock(
				(int) $line->product_id,
				array(
					'type'      => 'count',
					'source'    => self::source( $row ),
					'reason_id' => $line->reason_id ? (int) $line->reason_id : null,
					'note'      => sprintf(
						/* translators: 1: counted quantity, 2: expected quantity */
						__( 'Counted %1$s, expected %2$s', 'stock-audit-for-woocommerce' ),
						wc_stock_amount( $outcome['counted'] ),
						wc_stock_amount( $outcome['expected'] )
					),
					'ref_type'  => 'count',
					'ref_id'    => (int) $id,
					'event_id'  => $event_id ? $event_id : null,
					'user_id'   => $user_id,
				),
				function ( $product ) use ( $change, $row ) {
					\EXT_SIA\Services\Adjustments\StockChanger::change( $product, $change > 0 ? 'increase' : 'decrease', abs( $change ), $row->location_id );
				}
			);
			if ( $result['ledger_id'] ) {
				++$written;
			}
			self::updateLine(
				$line->id,
				array_merge(
					$values,
					array(
						'result'         => $result['result'],
						'applied_change' => 'applied' === $result['result'] ? (float) $result['after'] - (float) $result['before'] : 0,
						'ledger_id'      => $result['ledger_id'],
					)
				)
			);
		}
		EventGrouper::bump( $event_id, $written );

		if ( self::pending( $id, 'apply' ) ) {
			return false;
		}
		CountSession::transition( $id, 'applying', 'applied', array( 'applied_at' => gmdate( 'Y-m-d H:i:s' ) ) );

		/**
		 * Fires when a stock count has been applied.
		 *
		 * @since 1.0.0
		 * @param int    $id  Count id.
		 * @param object $row Count row.
		 */
		do_action( 'ext_sia_count_applied', (int) $id, CountSession::find( $id ) );
		return true;
	}

	/**
	 * Undoes an applied count.
	 *
	 * @param int  $id      Count id.
	 * @param int  $user_id User.
	 * @param bool $sync    Undo every batch in this request.
	 * @return object|\WP_Error
	 */
	public static function undo( $id, $user_id, $sync = false ) {
		$row = CountSession::find( $id );
		if ( ! $row ) {
			return CountSession::notFound();
		}
		if ( ! CountSession::transition( $id, 'applied', 'undoing', array( 'undone_by' => (int) $user_id ) ) ) {
			return CountSession::error( 'ext_sia_count_state', __( 'Only an applied count can be undone, and only once.', 'stock-audit-for-woocommerce' ), 409 );
		}
		if ( $sync || self::pending( $id, 'undo' ) <= self::BATCH || ! Scheduler::available() ) {
			do {
				$done = self::undoBatch( $id );
			} while ( ! $done );
		} else {
			Scheduler::enqueue( self::HOOK_UNDO, array( (int) $id ) );
		}
		return CountSession::find( $id );
	}

	/**
	 * Action Scheduler callback for undo.
	 *
	 * @param int $id Count id.
	 * @return void
	 */
	public static function backgroundUndo( $id ) {
		if ( ! self::undoBatch( (int) $id ) ) {
			Scheduler::enqueue( self::HOOK_UNDO, array( (int) $id ), false );
		}
	}

	/**
	 * Undoes up to BATCH applied lines.
	 *
	 * @param int $id Count id.
	 * @return bool True when finished.
	 */
	public static function undoBatch( $id ) {
		global $wpdb;
		$row = CountSession::find( $id );
		if ( ! $row || 'undoing' !== $row->status ) {
			return true;
		}
		$event_id = (int) $row->undo_event_id;
		if ( ! $event_id ) {
			$event_id = EventGrouper::open( 'count_undo', self::source( $row ), (int) $row->undone_by );
			self::update( $id, array( 'undo_event_id' => $event_id ) );
		}

		$table   = CountLines::tableName();
		$lines   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE count_id = %d AND result = 'applied' ORDER BY id LIMIT %d", $id, self::BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		$written = 0;
		foreach ( $lines as $line ) {
			if ( ! self::claim( $line->id, 'applied', 'undoing' ) ) {
				continue;
			}
			$delta   = (float) $line->applied_change;
			$context = array(
				'type'      => 'count_undo',
				'source'    => self::source( $row ),
				'reason_id' => $line->reason_id ? (int) $line->reason_id : null,
				/* translators: %d: count id */
				'note'      => sprintf( __( 'Undo of stock count #%d', 'stock-audit-for-woocommerce' ), $id ),
				'ref_type'  => 'count',
				'ref_id'    => (int) $id,
				'event_id'  => $event_id ? $event_id : null,
				'user_id'   => (int) $row->undone_by,
			);
			if ( $line->ledger_id ) {
				$context['corrects_id'] = (int) $line->ledger_id;
			}
			$result = AdjustmentService::changeStock(
				(int) $line->product_id,
				$context,
				function ( $product ) use ( $delta, $row ) {
					\EXT_SIA\Services\Adjustments\StockChanger::change( $product, $delta > 0 ? 'decrease' : 'increase', abs( $delta ), $row->location_id );
				}
			);
			if ( $result['ledger_id'] ) {
				++$written;
			}
			self::updateLine(
				$line->id,
				array(
					'result'         => 'skipped' === $result['result'] ? 'undo_skipped' : 'undone',
					'undo_ledger_id' => $result['ledger_id'],
				)
			);
		}
		EventGrouper::bump( $event_id, $written );

		if ( self::pending( $id, 'undo' ) ) {
			return false;
		}
		CountSession::transition( $id, 'undoing', 'undone', array( 'undone_at' => gmdate( 'Y-m-d H:i:s' ) ) );

		/**
		 * Fires when a stock count has been undone.
		 *
		 * @since 1.0.0
		 * @param int    $id  Count id.
		 * @param object $row Count row.
		 */
		do_action( 'ext_sia_count_undone', (int) $id, CountSession::find( $id ) );
		return true;
	}

	/**
	 * Lines an undo could not restore (product deleted or no longer
	 * tracking stock), for the "cannot be restored" note.
	 *
	 * @param int $id Count id.
	 * @return array<string, mixed> product_id, applied_change.
	 */
	public static function skippedOnUndo( $id ) {
		global $wpdb;
		$table = CountLines::tableName();
		return $wpdb->get_results( $wpdb->prepare( "SELECT product_id, applied_change FROM {$table} WHERE count_id = %d AND result = 'undo_skipped' ORDER BY id", $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * Ledger source text of a count.
	 *
	 * @param object $row Count.
	 * @return string
	 */
	public static function source( $row ) {
		/* translators: %d: count id */
		return sprintf( __( 'Stock count #%d', 'stock-audit-for-woocommerce' ), (int) $row->id );
	}

	/**
	 * Lines still waiting.
	 *
	 * @param int    $id   Count id.
	 * @param string $what apply or undo.
	 * @return int
	 */
	private static function pending( $id, $what ) {
		global $wpdb;
		$table = CountLines::tableName();
		$where = 'apply' === $what ? "status = 'accepted' AND result IS NULL" : "result = 'applied'";
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE count_id = %d AND {$where}", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant; $where is a fixed string.
	}

	/**
	 * Claims a line so two batches never apply it twice.
	 *
	 * @param int         $line_id Line id.
	 * @param string|null $from    Expected result (null = not started).
	 * @param string      $to      New result.
	 * @return bool
	 */
	private static function claim( $line_id, $from, $to ) {
		global $wpdb;
		$table = CountLines::tableName();
		if ( null === $from ) {
			return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET result = %s WHERE id = %d AND result IS NULL", $to, $line_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		}
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET result = %s WHERE id = %d AND result = %s", $to, $line_id, $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * Updates count columns.
	 *
	 * @param int                  $id     Id.
	 * @param array<string, mixed> $fields Columns.
	 * @return void
	 */
	private static function update( $id, array $fields ) {
		global $wpdb;
		$wpdb->update( \EXT_SIA\Models\Counts::tableName(), $fields, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
	}

	/**
	 * Unit cost and selling price of a product now, kept on the count line
	 * so the variance report values it as it was on the day (SPEC 7.4).
	 *
	 * @param int $product_id Product id.
	 * @return array<string, mixed> unit_cost, unit_price (null when the product has none).
	 */
	public static function values( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array(
				'unit_cost'  => null,
				'unit_price' => null,
			);
		}
		$price = $product->get_price( 'edit' );
		return array(
			'unit_cost'  => CostResolver::unitCost( $product ),
			'unit_price' => is_numeric( $price ) ? (float) $price : null,
		);
	}

	/**
	 * Upgrade to DB version 6: gives lines of counts applied before then a
	 * cost and price, from their ledger line, else the product's values now.
	 * Only fills empty values, so it is safe to run again.
	 *
	 * @return int Lines filled.
	 */
	public static function backfillValues() {
		global $wpdb;
		$lines  = CountLines::tableName();
		$counts = \EXT_SIA\Models\Counts::tableName();
		$ledger = \EXT_SIA\Models\Ledger::tableName();
		$filled = (int) $wpdb->query( "UPDATE {$lines} l INNER JOIN {$ledger} g ON g.id = l.ledger_id SET l.unit_cost = g.unit_cost, l.unit_price = g.unit_price WHERE l.unit_cost IS NULL AND l.unit_price IS NULL AND ( g.unit_cost IS NOT NULL OR g.unit_price IS NOT NULL )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table names from class constants; no input.
		$rows   = $wpdb->get_results( "SELECT l.id, l.product_id FROM {$lines} l INNER JOIN {$counts} c ON c.id = l.count_id WHERE c.status IN ('applied','undone') AND l.status = 'accepted' AND l.unit_cost IS NULL AND l.unit_price IS NULL LIMIT 5000" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table names from class constants; no input.
		foreach ( $rows as $row ) {
			$values = self::values( (int) $row->product_id );
			if ( null !== $values['unit_cost'] || null !== $values['unit_price'] ) {
				self::updateLine( (int) $row->id, $values );
				++$filled;
			}
		}
		return $filled;
	}

	/**
	 * Updates a line.
	 *
	 * @param int                  $line_id Line id.
	 * @param array<string, mixed> $fields  Columns.
	 * @return void
	 */
	private static function updateLine( $line_id, array $fields ) {
		global $wpdb;
		$wpdb->update( CountLines::tableName(), $fields, array( 'id' => (int) $line_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
	}
}

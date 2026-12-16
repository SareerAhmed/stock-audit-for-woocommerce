<?php
/**
 * Data integrity check of the stock ledger and the tables that point to it.
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

use EXT_SIA\Models\AdjustmentLines;
use EXT_SIA\Models\Adjustments;
use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\CountScans;
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\Reasons;
use EXT_SIA\Services\Counts\CountBuilder;
use EXT_SIA\Services\Counts\CountSession;
use EXT_SIA\Services\Reports\StockAsOf;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads the ledger and reports every place where it does not add up. Changes
 * nothing. Used by `wp ext-sia verify` and by the tests.
 *
 * Checks (numbers as in the command's help):
 *
 * 1. The last quantity line of every managed product or variation equals its
 *    live stock (`_stock`). Balances on lines are the product's total stock,
 *    also on lines tagged with a Multi Locations location (BUILD-PLAN §5.15),
 *    so this is checked per product, not per location.
 * 2. qty_before + qty_change = qty_after on every line.
 * 3. Each line starts where the previous line of the same product ended
 *    (date order, then id; setting lines carry no movement and are skipped).
 * 4. No order item took more stock than it ordered, and no item was reduced
 *    twice without a cancellation in between (double reduction).
 * 5. Applied adjustments and counts match the ledger lines they wrote; held
 *    or unapplied ones wrote none.
 * 6. Undone adjustments and counts have matching reverse lines.
 * 7. No orphan rows (lines of a missing count or adjustment, unknown reason,
 *    event or corrected line).
 *
 * Lines removed by retention are not orphans: a reference to a line id below
 * the oldest line left is treated as trimmed.
 *
 * @package EXT_SIA
 * @subpackage Services\Ledger
 * @since 1.0.0
 */
class IntegrityCheck {

	/**
	 * Quantities equal within this.
	 */
	const EPSILON = 0.00005;

	/**
	 * Products read per query in the chain check.
	 */
	const BATCH = 200;

	/**
	 * Product ids to limit the product checks to (null = all).
	 *
	 * @var int[]|null
	 */
	private $products = null;

	/**
	 * Violations found.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $violations = array();

	/**
	 * Notes that are not violations (e.g. products with no ledger line yet).
	 *
	 * @var array<int, string>
	 */
	private $notes = array();

	/**
	 * Oldest ledger line id left (references below it were trimmed).
	 *
	 * @var int
	 */
	private $minLedgerId = 0;

	/**
	 * Runs every check.
	 *
	 * @param array<string, mixed> $args products (int[]): only these products and
	 *                                   variations for checks 1–4, and only counts
	 *                                   and adjustments with a line for one of them
	 *                                   for checks 5–6 (check 7 always covers the
	 *                                   whole store).
	 * @return array<string, mixed> violations (list of check, code, message, product_id,
	 *                              ledger_id, ref), notes (string[]), checked (counts).
	 */
	public static function run( array $args = array() ) {
		$check = new self();
		if ( isset( $args['products'] ) && is_array( $args['products'] ) ) {
			$check->products = array_values( array_unique( array_filter( array_map( 'absint', $args['products'] ) ) ) );
		}
		return $check->all();
	}

	/**
	 * Runs the checks.
	 *
	 * @return array<string, mixed>
	 */
	private function all() {
		global $wpdb;
		$this->minLedgerId = (int) $wpdb->get_var( 'SELECT MIN( id ) FROM ' . Ledger::tableName() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table name from a class constant.

		$checked = array(
			'products' => $this->checkLiveStock(),
			'lines'    => $this->checkLineArithmetic(),
		);
		$this->checkChains();
		$checked['order_items'] = $this->checkOrderItems();
		$checked['documents']   = $this->checkDocuments( 'adjustment' ) + $this->checkDocuments( 'count' );
		$this->checkOrphans();

		return array(
			'violations' => $this->violations,
			'notes'      => $this->notes,
			'checked'    => $checked,
		);
	}

	/**
	 * Check 1: last line equals live stock.
	 *
	 * @return int Products compared.
	 */
	private function checkLiveStock() {
		$owners = CountBuilder::owners();
		if ( null !== $this->products ) {
			$owners = array_values( array_intersect( $owners, $this->products ) );
		}
		$compared = 0;
		$no_lines = 0;
		foreach ( array_chunk( $owners, 1000 ) as $chunk ) {
			$last = StockAsOf::lastLines( $chunk );
			foreach ( StockAsOf::currentStock( $chunk ) as $id => $qty ) {
				if ( ! isset( $last[ $id ] ) ) {
					++$no_lines;
					continue;
				}
				++$compared;
				$after = (float) $last[ $id ]->qty_after;
				if ( abs( $after - (float) $qty ) > self::EPSILON ) {
					$this->add(
						1,
						'live_stock',
						/* translators: 1: product id, 2: quantity on the last ledger line, 3: live stock */
						sprintf( __( 'Product #%1$d: the last ledger line ends at %2$s but the live stock is %3$s.', 'stock-audit-for-woocommerce' ), $id, self::qty( $after ), self::qty( (float) $qty ) ),
						$id,
						(int) $last[ $id ]->id
					);
				}
			}
			wp_cache_flush_runtime();
		}
		if ( $no_lines ) {
			/* translators: %d: number of products */
			$this->notes[] = sprintf( _n( '%d managed product has no ledger line yet (its stock has not changed since the plugin was activated).', '%d managed products have no ledger line yet (their stock has not changed since the plugin was activated).', $no_lines, 'stock-audit-for-woocommerce' ), $no_lines );
		}
		return $compared;
	}

	/**
	 * Check 2: before + change = after on every line.
	 *
	 * @return int Lines in scope.
	 */
	private function checkLineArithmetic() {
		global $wpdb;
		$table = Ledger::tableName();
		$where = $this->productWhere( 'product_id' );
		$rows  = $wpdb->get_results( "SELECT id, product_id, qty_before, qty_change, qty_after FROM {$table} WHERE ABS( qty_before + qty_change - qty_after ) > " . self::EPSILON . $where . ' ORDER BY id LIMIT 1000' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; the product filter holds integers only.
		foreach ( $rows as $row ) {
			$this->add(
				2,
				'line_arithmetic',
				/* translators: 1: ledger line id, 2: before, 3: change, 4: after */
				sprintf( __( 'Line #%1$d: %2$s + %3$s is not %4$s.', 'stock-audit-for-woocommerce' ), (int) $row->id, self::qty( (float) $row->qty_before ), self::qty( (float) $row->qty_change ), self::qty( (float) $row->qty_after ) ),
				(int) $row->product_id,
				(int) $row->id
			);
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE 1 = 1" . $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; the product filter holds integers only.
	}

	/**
	 * Check 3: each line starts where the previous one ended.
	 *
	 * @return void
	 */
	private function checkChains() {
		global $wpdb;
		$table = Ledger::tableName();
		$ids   = null !== $this->products ? $this->products : array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT product_id FROM {$table} ORDER BY product_id" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		foreach ( array_chunk( $ids, self::BATCH ) as $chunk ) {
			$in    = implode( ',', array_map( 'intval', $chunk ) );
			$lines = $wpdb->get_results( "SELECT id, product_id, qty_before, qty_after FROM {$table} WHERE " . StockAsOf::MOVES . " AND product_id IN ({$in}) ORDER BY product_id, created_at, id" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; ids are integers.
			$prev  = null;
			foreach ( $lines as $line ) {
				if ( $prev && (int) $prev->product_id === (int) $line->product_id && abs( (float) $prev->qty_after - (float) $line->qty_before ) > self::EPSILON ) {
					$this->add(
						3,
						'chain',
						/* translators: 1: ledger line id, 2: its quantity before, 3: previous line id, 4: previous line's quantity after */
						sprintf( __( 'Line #%1$d starts at %2$s but line #%3$d before it ended at %4$s.', 'stock-audit-for-woocommerce' ), (int) $line->id, self::qty( (float) $line->qty_before ), (int) $prev->id, self::qty( (float) $prev->qty_after ) ),
						(int) $line->product_id,
						(int) $line->id
					);
				}
				$prev = $line;
			}
		}
	}

	/**
	 * Check 4: no double reduction of an order item.
	 *
	 * @return int Order items with order lines in scope.
	 */
	private function checkOrderItems() {
		global $wpdb;
		$table = Ledger::tableName();
		$where = $this->productWhere( 'product_id' );
		$rows  = $wpdb->get_results( "SELECT order_id, order_item_id, product_id, SUM( type = 'sale' ) AS sales, SUM( type = 'cancel' ) AS cancels, SUM( qty_change ) AS net, MIN( CASE WHEN type = 'sale' THEN qty_change END ) AS biggest FROM {$table} WHERE order_item_id IS NOT NULL AND is_rebuilt = 0 AND type IN ( 'sale', 'order_edit', 'cancel', 'refund' )" . $where . ' GROUP BY order_id, order_item_id, product_id HAVING sales >= 2' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; the product filter holds integers only.
		foreach ( $rows as $row ) {
			$taken   = - (float) $row->net;
			$item    = \WC_Order_Factory::get_order_item( (int) $row->order_item_id );
			$ordered = $item ? (float) $item->get_quantity() : - (float) $row->biggest;
			$twice   = (int) $row->sales - (int) $row->cancels >= 2;
			if ( ! $twice && $taken <= $ordered + self::EPSILON ) {
				continue;
			}
			$this->add(
				4,
				'double_reduction',
				/* translators: 1: order id, 2: order item id, 3: number of sale lines, 4: units taken, 5: units ordered */
				sprintf( __( 'Order #%1$d item #%2$d has %3$d sale lines and took %4$s units for %5$s ordered.', 'stock-audit-for-woocommerce' ), (int) $row->order_id, (int) $row->order_item_id, (int) $row->sales, self::qty( $taken ), self::qty( $ordered ) ),
				(int) $row->product_id,
				0,
				'order:' . (int) $row->order_id
			);
		}
		return (int) $wpdb->get_var( "SELECT COUNT( DISTINCT order_item_id ) FROM {$table} WHERE order_item_id IS NOT NULL" . $where ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; the product filter holds integers only.
	}

	/**
	 * Checks 5 and 6 for adjustments or counts.
	 *
	 * @param string $kind adjustment or count.
	 * @return int Documents checked.
	 */
	private function checkDocuments( $kind ) {
		global $wpdb;
		$ledger = Ledger::tableName();
		if ( 'adjustment' === $kind ) {
			$docs       = Adjustments::tableName();
			$lines      = AdjustmentLines::tableName();
			$parent     = 'adjustment_id';
			$delta      = 'l.qty_after - l.qty_before';
			$types      = "'adjustment','receipt'";
			$undo_type  = 'adjustment_undo';
			$applied    = array( 'applied', 'undoing', 'undone' );
			$untouched  = array( 'pending', 'approved', 'rejected' );
			$label      = __( 'Adjustment', 'stock-audit-for-woocommerce' );
			$doc_status = 'status';
		} else {
			$docs       = Counts::tableName();
			$lines      = CountLines::tableName();
			$parent     = 'count_id';
			$delta      = 'l.applied_change';
			$types      = "'count'";
			$undo_type  = 'count_undo';
			$applied    = array( 'applied', 'undoing', 'undone' );
			$untouched  = array_merge( CountSession::CANCELLABLE, array( 'cancelled' ) );
			$label      = __( 'Count', 'stock-audit-for-woocommerce' );
			$doc_status = 'status';
		}

		$scope = '';
		if ( null !== $this->products ) {
			$scope = " WHERE id IN ( SELECT {$parent} FROM {$lines} WHERE 1 = 1" . $this->productWhere( 'product_id' ) . ' )';
		}
		$rows = $wpdb->get_results( "SELECT id, {$doc_status} AS status FROM {$docs}{$scope} ORDER BY id" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table names and columns from this method; the product filter holds integers only.
		foreach ( $rows as $doc ) {
			$id = (int) $doc->id;
			// Ledger movements written for this document, per product.
			$written = array();
			$undone  = array();
			$moves   = $wpdb->get_results( $wpdb->prepare( "SELECT product_id, type, SUM( qty_change ) AS qty, COUNT(*) AS n FROM {$ledger} WHERE ref_type = %s AND ref_id = %d AND type IN ( {$types}, %s ) GROUP BY product_id, type", $kind, $id, $undo_type ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; types are constants of this method.
			foreach ( $moves as $move ) {
				if ( $undo_type === $move->type ) {
					$undone[ (int) $move->product_id ] = ( isset( $undone[ (int) $move->product_id ] ) ? $undone[ (int) $move->product_id ] : 0.0 ) + (float) $move->qty;
				} else {
					$written[ (int) $move->product_id ] = ( isset( $written[ (int) $move->product_id ] ) ? $written[ (int) $move->product_id ] : 0.0 ) + (float) $move->qty;
				}
			}

			if ( in_array( $doc->status, $untouched, true ) ) {
				if ( $written || $undone ) {
					/* translators: 1: Adjustment or Count, 2: id, 3: status */
					$this->add( 5, 'unapplied_changed_stock', sprintf( __( '%1$s #%2$d is "%3$s" but has ledger lines.', 'stock-audit-for-woocommerce' ), $label, $id, $doc->status ), 0, 0, $kind . ':' . $id );
				}
				continue;
			}
			if ( ! in_array( $doc->status, $applied, true ) ) {
				continue; // Applying right now: checked once it ends.
			}

			// Check 5: per product, the lines' recorded changes equal the ledger.
			$expected = array();
			$trimmed  = array();
			$items    = $wpdb->get_results( $wpdb->prepare( "SELECT l.id, l.product_id, l.result, l.ledger_id, l.undo_ledger_id, {$delta} AS delta FROM {$lines} l WHERE l.{$parent} = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table names and columns from this method.
			foreach ( $items as $item ) {
				$pid = (int) $item->product_id;
				if ( $this->isTrimmed( $item->ledger_id ) || $this->isTrimmed( $item->undo_ledger_id ) ) {
					$trimmed[ $pid ] = true; // Retention removed its ledger lines: nothing left to compare.
					continue;
				}
				if ( $item->ledger_id ) {
					$expected[ $pid ] = ( isset( $expected[ $pid ] ) ? $expected[ $pid ] : 0.0 ) + (float) $item->delta;
				} elseif ( 'applied' === $item->result ) {
					/* translators: 1: Adjustment or Count, 2: id, 3: line id */
					$this->add( 5, 'applied_without_line', sprintf( __( '%1$s #%2$d: line #%3$d is applied but has no ledger line.', 'stock-audit-for-woocommerce' ), $label, $id, (int) $item->id ), $pid, 0, $kind . ':' . $id );
				}
				if ( 'undone' === $doc->status ) {
					$this->checkUndoneItem( $kind, $id, $label, $item );
				}
			}
			foreach ( array_unique( array_merge( array_keys( $expected ), array_keys( $written ) ) ) as $pid ) {
				if ( isset( $trimmed[ $pid ] ) ) {
					continue;
				}
				$want = isset( $expected[ $pid ] ) ? $expected[ $pid ] : 0.0;
				$got  = isset( $written[ $pid ] ) ? $written[ $pid ] : 0.0;
				if ( abs( $want - $got ) > self::EPSILON ) {
					/* translators: 1: Adjustment or Count, 2: id, 3: product id, 4: change recorded on its lines, 5: change in the ledger */
					$this->add( 5, 'document_mismatch', sprintf( __( '%1$s #%2$d, product #%3$d: its lines record %4$s but the ledger has %5$s.', 'stock-audit-for-woocommerce' ), $label, $id, $pid, self::qty( $want ), self::qty( $got ) ), $pid, 0, $kind . ':' . $id );
				}
			}

			// Check 6: an undone document reversed what it applied, nothing more.
			if ( 'undone' === $doc->status ) {
				$reversible = array();
				foreach ( $items as $item ) {
					if ( $item->ledger_id && 'undone' === $item->result && ! isset( $trimmed[ (int) $item->product_id ] ) ) {
						$reversible[ (int) $item->product_id ] = ( isset( $reversible[ (int) $item->product_id ] ) ? $reversible[ (int) $item->product_id ] : 0.0 ) - (float) $item->delta;
					}
				}
				foreach ( array_unique( array_merge( array_keys( $reversible ), array_keys( $undone ) ) ) as $pid ) {
					if ( isset( $trimmed[ $pid ] ) ) {
						continue;
					}
					$want = isset( $reversible[ $pid ] ) ? $reversible[ $pid ] : 0.0;
					$got  = isset( $undone[ $pid ] ) ? $undone[ $pid ] : 0.0;
					if ( abs( $want - $got ) > self::EPSILON ) {
						/* translators: 1: Adjustment or Count, 2: id, 3: product id, 4: expected reverse change, 5: reverse change in the ledger */
						$this->add( 6, 'undo_mismatch', sprintf( __( '%1$s #%2$d, product #%3$d: the undo should reverse %4$s but the ledger has %5$s.', 'stock-audit-for-woocommerce' ), $label, $id, $pid, self::qty( $want ), self::qty( $got ) ), $pid, 0, $kind . ':' . $id );
					}
				}
			} elseif ( $undone && 'applied' === $doc->status ) {
				/* translators: 1: Adjustment or Count, 2: id, 3: status */
				$this->add( 6, 'undo_lines_not_undone', sprintf( __( '%1$s #%2$d has undo lines but is "%3$s".', 'stock-audit-for-woocommerce' ), $label, $id, $doc->status ), 0, 0, $kind . ':' . $id );
			}
		}
		return count( $rows );
	}

	/**
	 * Check 6 for one line of an undone document.
	 *
	 * @param string $kind  adjustment or count.
	 * @param int    $id    Document id.
	 * @param string $label Adjustment or Count.
	 * @param object $item  Line.
	 * @return void
	 */
	private function checkUndoneItem( $kind, $id, $label, $item ) {
		global $wpdb;
		if ( ! $item->ledger_id ) {
			return;
		}
		$pid = (int) $item->product_id;
		$ref = $kind . ':' . $id;
		if ( 'undo_skipped' === $item->result ) {
			$product = wc_get_product( $pid );
			if ( $product && $product->managing_stock() ) {
				/* translators: 1: Adjustment or Count, 2: id, 3: product id */
				$this->add( 6, 'undo_skipped_existing', sprintf( __( '%1$s #%2$d: product #%3$d still exists and manages stock but its undo was skipped.', 'stock-audit-for-woocommerce' ), $label, $id, $pid ), $pid, 0, $ref );
			}
			return;
		}
		if ( 'undone' !== $item->result ) {
			/* translators: 1: Adjustment or Count, 2: id, 3: line id, 4: result */
			$this->add( 6, 'not_undone', sprintf( __( '%1$s #%2$d is undone but line #%3$d is "%4$s".', 'stock-audit-for-woocommerce' ), $label, $id, (int) $item->id, (string) $item->result ), $pid, 0, $ref );
			return;
		}
		if ( ! $item->undo_ledger_id ) {
			return; // Nothing to reverse (stock was already where the undo would put it).
		}
		$undo = $wpdb->get_row( $wpdb->prepare( 'SELECT id, corrects_id FROM ' . Ledger::tableName() . ' WHERE id = %d', (int) $item->undo_ledger_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table name from a class constant.
		if ( $undo && (int) $undo->corrects_id !== (int) $item->ledger_id ) {
			/* translators: 1: Adjustment or Count, 2: id, 3: undo line id, 4: line it should point to */
			$this->add( 6, 'undo_not_linked', sprintf( __( '%1$s #%2$d: undo line #%3$d does not point to line #%4$d.', 'stock-audit-for-woocommerce' ), $label, $id, (int) $undo->id, (int) $item->ledger_id ), $pid, (int) $undo->id, $ref );
		}
	}

	/**
	 * Check 7: orphan rows.
	 *
	 * @return void
	 */
	private function checkOrphans() {
		global $wpdb;
		$ledger      = Ledger::tableName();
		$counts      = Counts::tableName();
		$count_lines = CountLines::tableName();
		$scans       = CountScans::tableName();
		$adjust      = Adjustments::tableName();
		$adj_lines   = AdjustmentLines::tableName();
		$reasons     = Reasons::tableName();
		$events      = Events::tableName();
		$min         = (int) $this->minLedgerId;

		$queries = array(
			'count_line_without_count'       => array(
				"SELECT l.id FROM {$count_lines} l LEFT JOIN {$counts} c ON c.id = l.count_id WHERE c.id IS NULL",
				/* translators: %d: row id */
				__( 'Count line #%d belongs to a count that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'scan_without_count'             => array(
				"SELECT s.id FROM {$scans} s LEFT JOIN {$counts} c ON c.id = s.count_id WHERE c.id IS NULL",
				/* translators: %d: row id */
				__( 'Scan #%d belongs to a count that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'scan_without_line'              => array(
				"SELECT s.id FROM {$scans} s LEFT JOIN {$count_lines} l ON l.id = s.line_id WHERE s.line_id IS NOT NULL AND l.id IS NULL",
				/* translators: %d: row id */
				__( 'Scan #%d points to a count line that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'adjustment_line_without_parent' => array(
				"SELECT l.id FROM {$adj_lines} l LEFT JOIN {$adjust} a ON a.id = l.adjustment_id WHERE a.id IS NULL",
				/* translators: %d: row id */
				__( 'Adjustment line #%d belongs to an adjustment that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'ledger_unknown_reason'          => array(
				"SELECT g.id FROM {$ledger} g LEFT JOIN {$reasons} r ON r.id = g.reason_id WHERE g.reason_id IS NOT NULL AND r.id IS NULL",
				/* translators: %d: row id */
				__( 'Ledger line #%d has a reason that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'ledger_unknown_event'           => array(
				"SELECT g.id FROM {$ledger} g LEFT JOIN {$events} e ON e.id = g.event_id WHERE g.event_id IS NOT NULL AND e.id IS NULL",
				/* translators: %d: row id */
				__( 'Ledger line #%d belongs to an event that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'ledger_unknown_correction'      => array(
				"SELECT g.id FROM {$ledger} g LEFT JOIN {$ledger} o ON o.id = g.corrects_id WHERE g.corrects_id IS NOT NULL AND g.corrects_id >= {$min} AND o.id IS NULL",
				/* translators: %d: row id */
				__( 'Ledger line #%d corrects a line that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'count_line_unknown_ledger'      => array(
				"SELECT l.id FROM {$count_lines} l LEFT JOIN {$ledger} g ON g.id = l.ledger_id WHERE l.ledger_id IS NOT NULL AND l.ledger_id >= {$min} AND g.id IS NULL",
				/* translators: %d: row id */
				__( 'Count line #%d points to a ledger line that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'count_line_unknown_undo'        => array(
				"SELECT l.id FROM {$count_lines} l LEFT JOIN {$ledger} g ON g.id = l.undo_ledger_id WHERE l.undo_ledger_id IS NOT NULL AND l.undo_ledger_id >= {$min} AND g.id IS NULL",
				/* translators: %d: row id */
				__( 'Count line #%d points to an undo line that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'adjustment_line_unknown_ledger' => array(
				"SELECT l.id FROM {$adj_lines} l LEFT JOIN {$ledger} g ON g.id = l.ledger_id WHERE l.ledger_id IS NOT NULL AND l.ledger_id >= {$min} AND g.id IS NULL",
				/* translators: %d: row id */
				__( 'Adjustment line #%d points to a ledger line that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'adjustment_line_unknown_undo'   => array(
				"SELECT l.id FROM {$adj_lines} l LEFT JOIN {$ledger} g ON g.id = l.undo_ledger_id WHERE l.undo_ledger_id IS NOT NULL AND l.undo_ledger_id >= {$min} AND g.id IS NULL",
				/* translators: %d: row id */
				__( 'Adjustment line #%d points to an undo line that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'count_line_unknown_reason'      => array(
				"SELECT l.id FROM {$count_lines} l LEFT JOIN {$reasons} r ON r.id = l.reason_id WHERE l.reason_id IS NOT NULL AND r.id IS NULL",
				/* translators: %d: row id */
				__( 'Count line #%d has a reason that does not exist.', 'stock-audit-for-woocommerce' ),
			),
			'adjustment_unknown_reason'      => array(
				"SELECT a.id FROM {$adjust} a LEFT JOIN {$reasons} r ON r.id = a.reason_id WHERE a.reason_id IS NOT NULL AND r.id IS NULL",
				/* translators: %d: row id */
				__( 'Adjustment #%d has a reason that does not exist.', 'stock-audit-for-woocommerce' ),
			),
		);
		foreach ( $queries as $code => $query ) {
			$ids = $wpdb->get_col( $query[0] . ' LIMIT 1000' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table names from class constants; no input.
			foreach ( $ids as $orphan ) {
				$this->add( 7, $code, sprintf( $query[1], (int) $orphan ), 0, 0, $code . ':' . (int) $orphan );
			}
		}
	}

	/**
	 * Whether a referenced ledger line id was removed by retention.
	 *
	 * @param mixed $id Ledger line id or null.
	 * @return bool
	 */
	private function isTrimmed( $id ) {
		return $id && (int) $id < $this->minLedgerId;
	}

	/**
	 * " AND column IN (...)" for the product filter, or "".
	 *
	 * @param string $column Column.
	 * @return string
	 */
	private function productWhere( $column ) {
		if ( null === $this->products ) {
			return '';
		}
		if ( ! $this->products ) {
			return ' AND 1 = 0';
		}
		return ' AND ' . $column . ' IN (' . implode( ',', array_map( 'intval', $this->products ) ) . ')';
	}

	/**
	 * Records a violation.
	 *
	 * @param int    $check      Check number.
	 * @param string $code       Code.
	 * @param string $message    Message.
	 * @param int    $product_id Product.
	 * @param int    $ledger_id  Ledger line.
	 * @param string $ref        Other reference.
	 * @return void
	 */
	private function add( $check, $code, $message, $product_id = 0, $ledger_id = 0, $ref = '' ) {
		$this->violations[] = array(
			'check'      => (int) $check,
			'code'       => $code,
			'message'    => $message,
			'product_id' => (int) $product_id,
			'ledger_id'  => (int) $ledger_id,
			'ref'        => (string) $ref,
		);
	}

	/**
	 * Quantity for messages.
	 *
	 * @param float $qty Quantity.
	 * @return string
	 */
	private static function qty( $qty ) {
		return wc_format_decimal( $qty, false, true );
	}
}

<?php
/**
 * Stock as of a date
 *
 * @package EXT_SIA\Services\Reports
 */

namespace EXT_SIA\Services\Reports;

use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PeriodTotals;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Cost\CostResolver;
use EXT_SIA\Services\Counts\CountBuilder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class StockAsOf
 *
 * Stock of every product at a moment, by replaying the ledger (SPEC 7.1,
 * 7.6): the `qty_after` of each product's last line at or before the moment
 * (ordered by date, then id); before its first line, that line's
 * `qty_before`; with no line at all, the stock now. `setting` lines carry
 * the stock unchanged and are left out.
 *
 * Values at the moment: the cost from the product's cost history when it
 * has one, else the cost stored on the ledger line used, else today's cost;
 * the selling price stored on that line, else today's price. "Now" reads
 * live stock, cost and price. No cost = valued at the price, flagged.
 *
 * Rows are keyed "product_id|location_id" (location 0 = none) so stock per
 * location works once the Multi Locations integration writes location lines.
 *
 * Lines removed by retention are replaced by their monthly totals
 * (`ext_sia_period_totals`), so a past moment still has a figure.
 *
 * @package EXT_SIA
 * @subpackage Services\Reports
 * @since 1.0.0
 */
class StockAsOf {

	/**
	 * Quantity lines (everything but setting changes).
	 */
	const MOVES = "type <> 'setting'";

	/**
	 * Stock of every product at a moment.
	 *
	 * @param string $utc       UTC 'Y-m-d H:i:s'.
	 * @param bool   $inclusive Include lines written at that exact second.
	 * @return array<string, mixed> key => array( product_id, location_id, qty, unit_cost, unit_price, unit_value, cost_gap, value, retail, source ).
	 */
	public static function at( $utc, $inclusive = true ) {
		if ( strtotime( $utc . ' UTC' ) >= time() - 5 ) {
			return self::now();
		}

		$rows = array();
		foreach ( self::edgeLines( $utc, $inclusive, 'last' ) as $key => $line ) {
			$rows[ $key ] = self::row( $line, (float) $line->qty_after, 'ledger' );
		}
		// Older lines summarised by retention: the monthly totals.
		foreach ( self::summaries( $utc ) as $key => $row ) {
			if ( ! isset( $rows[ $key ] ) ) {
				$rows[ $key ] = $row;
			}
		}
		// After retention, a product whose first kept month is later than the
		// moment starts where that month opened (not at today's stock).
		foreach ( self::laterSummaries( $utc ) as $key => $row ) {
			if ( ! isset( $rows[ $key ] ) ) {
				$rows[ $key ] = $row;
			}
		}
		foreach ( self::edgeLines( $utc, $inclusive, 'first' ) as $key => $line ) {
			if ( ! isset( $rows[ $key ] ) ) {
				$rows[ $key ] = self::row( $line, (float) $line->qty_before, 'later_line' );
			}
		}

		$seen = array();
		foreach ( $rows as $row ) {
			$seen[ $row['product_id'] ] = true;
		}
		$missing = array_values(
			array_filter(
				CountBuilder::owners(),
				function ( $id ) use ( $seen ) {
					return ! isset( $seen[ $id ] );
				}
			)
		);
		foreach ( self::currentStock( $missing ) as $id => $qty ) {
			$rows[ $id . '|0' ] = array(
				'product_id'  => $id,
				'location_id' => null,
				'qty'         => $qty,
				'unit_cost'   => null,
				'unit_price'  => null,
				'source'      => 'unchanged',
			);
		}

		$history = self::costHistory( array_keys( $seen + array_flip( $missing ) ), $utc );
		return self::finish( $rows, $history );
	}

	/**
	 * Live stock, cost and price of every stock owner.
	 *
	 * @return array<string, mixed> Rows as at().
	 */
	public static function now() {
		$rows = array();
		foreach ( self::currentStock( CountBuilder::owners() ) as $id => $qty ) {
			$rows[ $id . '|0' ] = array(
				'product_id'  => $id,
				'location_id' => null,
				'qty'         => $qty,
				'unit_cost'   => null,
				'unit_price'  => null,
				'source'      => 'now',
			);
		}
		return self::finish( $rows, array(), true );
	}

	/**
	 * Stock from retention's monthly totals (`ext_sia_period_totals`) at a
	 * moment: the closing of the latest summarised month that ended by then,
	 * or the opening of the month the moment falls in. Trimmed history is
	 * known month by month, not inside a month.
	 *
	 * @param string $utc Moment.
	 * @return array<string, mixed> key => row.
	 */
	public static function summaries( $utc ) {
		global $wpdb;
		$table = PeriodTotals::tableName();
		if ( ! $wpdb->get_var( "SELECT 1 FROM {$table} LIMIT 1" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; cheap check before the real query.
			return array();
		}
		$moment = ( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() );
		$month  = $moment->format( 'Y-m' );
		$ends   = \EXT_SIA\Utils\DateRange::endUtc( $moment->format( 'Y-m-t' ) );
		$rows   = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; latest summary per product and location.
			$wpdb->prepare(
				"SELECT t.* FROM {$table} t INNER JOIN ( SELECT product_id, location_id, MAX( period ) AS period FROM {$table} WHERE period <= %s GROUP BY product_id, location_id ) m ON m.product_id = t.product_id AND m.location_id = t.location_id AND m.period = t.period", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name.
				$month
			)
		);
		$out    = array();
		foreach ( $rows as $row ) {
			$closing = $row->period < $month || $utc >= $ends;
			$qty     = (float) ( $closing ? $row->closing : $row->opening );
			$value   = (float) ( $closing ? $row->closing_value : $row->opening_value );
			$out[ (int) $row->product_id . '|' . (int) $row->location_id ] = array(
				'product_id'  => (int) $row->product_id,
				'location_id' => $row->location_id ? (int) $row->location_id : null,
				'qty'         => $qty,
				'unit_cost'   => $qty && ! $row->cost_gaps ? round( $value / $qty, 6 ) : null,
				'unit_price'  => null,
				'source'      => 'summary',
			);
		}
		return $out;
	}

	/**
	 * Opening stock of each product's first summarised month after the month
	 * of a moment: for products with no summary up to then (retention
	 * trimmed their early history). Nothing moved before that month's
	 * opening, so it is also the stock at the moment.
	 *
	 * @param string $utc Moment.
	 * @return array<string, mixed> key => row.
	 */
	public static function laterSummaries( $utc ) {
		global $wpdb;
		$table = PeriodTotals::tableName();
		if ( ! $wpdb->get_var( "SELECT 1 FROM {$table} LIMIT 1" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; cheap check before the real query.
			return array();
		}
		$month = ( new \DateTimeImmutable( $utc, new \DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( 'Y-m' );
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; earliest later summary per product and location.
			$wpdb->prepare(
				"SELECT t.* FROM {$table} t INNER JOIN ( SELECT product_id, location_id, MIN( period ) AS period FROM {$table} WHERE period > %s GROUP BY product_id, location_id ) m ON m.product_id = t.product_id AND m.location_id = t.location_id AND m.period = t.period", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name.
				$month
			)
		);
		$out   = array();
		foreach ( $rows as $row ) {
			$qty   = (float) $row->opening;
			$value = (float) $row->opening_value;
			$out[ (int) $row->product_id . '|' . (int) $row->location_id ] = array(
				'product_id'  => (int) $row->product_id,
				'location_id' => $row->location_id ? (int) $row->location_id : null,
				'qty'         => $qty,
				'unit_cost'   => $qty && ! $row->cost_gaps ? round( $value / $qty, 6 ) : null,
				'unit_price'  => null,
				'source'      => 'summary',
			);
		}
		return $out;
	}

	/**
	 * Each product's last line at or before (or first line after) a moment.
	 *
	 * @param string $utc       Moment.
	 * @param bool   $inclusive Lines at that second count as before.
	 * @param string $edge      'last' (before) or 'first' (after).
	 * @return object[] key => line.
	 */
	public static function edgeLines( $utc, $inclusive, $edge ) {
		global $wpdb;
		$table = Ledger::tableName();
		$op    = 'last' === $edge ? ( $inclusive ? '<=' : '<' ) : ( $inclusive ? '>' : '>=' );
		$pick  = 'last' === $edge ? 'MAX' : 'MIN';
		$keys  = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate over the plugin's own ledger.
			$wpdb->prepare(
				"SELECT {$pick}( CONCAT( created_at, '|', LPAD( id, 20, '0' ) ) ) FROM {$table} WHERE " . self::MOVES . " AND created_at {$op} %s GROUP BY product_id, COALESCE( location_id, 0 )", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Table name, operator and function chosen above.
				$utc
			)
		);
		$ids   = array();
		foreach ( $keys as $key ) {
			$ids[] = (int) substr( (string) $key, strrpos( (string) $key, '|' ) + 1 );
		}
		$out = array();
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$in    = implode( ',', array_map( 'intval', $chunk ) );
			$lines = $wpdb->get_results( "SELECT id, product_id, location_id, qty_before, qty_after, unit_cost, unit_price FROM {$table} WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; ids are integers.
			foreach ( $lines as $line ) {
				$out[ (int) $line->product_id . '|' . (int) $line->location_id ] = $line;
			}
		}
		return $out;
	}

	/**
	 * Each product's newest quantity line, whatever its location. Balances on
	 * lines are the product's total stock, also on lines tagged with a
	 * location (BUILD-PLAN §5.15), so this is what live stock must equal.
	 *
	 * @param int[] $ids Product ids.
	 * @return array<int, object> product id => line (id, product_id, location_id, qty_after).
	 */
	public static function lastLines( array $ids ) {
		global $wpdb;
		$table = Ledger::tableName();
		$out   = array();
		foreach ( array_chunk( array_map( 'intval', $ids ), 1000 ) as $chunk ) {
			$in   = implode( ',', $chunk );
			$keys = $wpdb->get_col( "SELECT MAX( CONCAT( created_at, '|', LPAD( id, 20, '0' ) ) ) FROM {$table} WHERE " . self::MOVES . " AND product_id IN ({$in}) GROUP BY product_id" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; ids are integers.
			if ( ! $keys ) {
				continue;
			}
			$line_ids = array();
			foreach ( $keys as $key ) {
				$line_ids[] = (int) substr( (string) $key, strrpos( (string) $key, '|' ) + 1 );
			}
			$lines = $wpdb->get_results( "SELECT id, product_id, location_id, qty_after, created_at FROM {$table} WHERE id IN (" . implode( ',', $line_ids ) . ')' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; ids are integers.
			foreach ( $lines as $line ) {
				$out[ (int) $line->product_id ] = $line;
			}
		}
		return $out;
	}

	/**
	 * Cost of products at a moment from their cost history (only products
	 * that have one): the last change at or before it, else the old value of
	 * the first change after it.
	 *
	 * @param int[]  $ids Product ids.
	 * @param string $utc Moment.
	 * @return array<int, float|null> product id => cost (null = no cost then).
	 */
	public static function costHistory( array $ids, $utc ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$table = PriceHistory::tableName();
		$out   = array();
		foreach ( array( 'first', 'last' ) as $edge ) {
			$pick = 'last' === $edge ? 'MAX' : 'MIN';
			$op   = 'last' === $edge ? '<=' : '>';
			$keys = $wpdb->get_col( $wpdb->prepare( "SELECT {$pick}( CONCAT( created_at, '|', LPAD( id, 20, '0' ) ) ) FROM {$table} WHERE field = 'cost' AND created_at {$op} %s GROUP BY product_id", $utc ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; operator and function chosen above.
			$rows = array();
			foreach ( array_chunk( $keys, 1000 ) as $chunk ) {
				$in   = implode(
					',',
					array_map(
						function ( $key ) {
							return (int) substr( (string) $key, strrpos( (string) $key, '|' ) + 1 );
						},
						$chunk
					)
				);
				$rows = array_merge( $rows, $wpdb->get_results( "SELECT product_id, old_value, new_value FROM {$table} WHERE id IN ({$in})" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; ids are integers.
			}
			foreach ( $rows as $row ) {
				// "last" runs second and wins over "first".
				$value                         = 'last' === $edge ? $row->new_value : $row->old_value;
				$out[ (int) $row->product_id ] = is_numeric( $value ) ? (float) $value : null;
			}
		}
		$wanted = array_flip( array_map( 'intval', $ids ) );
		return array_intersect_key( $out, $wanted );
	}

	/**
	 * `_stock` of products now, in one query per 1,000.
	 *
	 * @param int[] $ids Product ids.
	 * @return array<int, float> id => quantity.
	 */
	public static function currentStock( array $ids ) {
		global $wpdb;
		$out = array();
		foreach ( array_chunk( array_map( 'intval', $ids ), 1000 ) as $chunk ) {
			$in   = implode( ',', $chunk );
			$rows = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_stock' AND post_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Product meta (products are posts); ids are integers.
			foreach ( $chunk as $id ) {
				$out[ $id ] = 0.0;
			}
			foreach ( $rows as $row ) {
				$out[ (int) $row->post_id ] = (float) $row->meta_value;
			}
		}
		return $out;
	}

	/**
	 * A row from a ledger line.
	 *
	 * @param object $line   Line.
	 * @param float  $qty    Quantity.
	 * @param string $source Where the quantity came from.
	 * @return array<string, mixed>
	 */
	private static function row( $line, $qty, $source ) {
		return array(
			'product_id'  => (int) $line->product_id,
			'location_id' => $line->location_id ? (int) $line->location_id : null,
			'qty'         => $qty,
			'unit_cost'   => null === $line->unit_cost ? null : (float) $line->unit_cost,
			'unit_price'  => null === $line->unit_price ? null : (float) $line->unit_price,
			'source'      => $source,
		);
	}

	/**
	 * Fills values: cost history first, then the line's own values, then
	 * today's (only products that need it are loaded).
	 *
	 * @param array<string, mixed>   $rows    Rows.
	 * @param array<int, float|null> $history product id => cost from history.
	 * @param bool                   $live    Use today's cost and price for every row.
	 * @return array<string, mixed>
	 */
	private static function finish( array $rows, array $history, $live = false ) {
		$need = array();
		foreach ( $rows as $row ) {
			$id = $row['product_id'];
			if ( $live || ( null === $row['unit_cost'] && ! array_key_exists( $id, $history ) ) || null === $row['unit_price'] ) {
				$need[ $id ] = true;
			}
		}
		$current = self::currentValues( array_keys( $need ) );

		foreach ( $rows as $key => $row ) {
			$id   = $row['product_id'];
			$now  = isset( $current[ $id ] ) ? $current[ $id ] : array(
				'cost'  => null,
				'price' => null,
			);
			$cost = $row['unit_cost'];
			if ( $live ) {
				$cost = $now['cost'];
			} elseif ( array_key_exists( $id, $history ) ) {
				$cost = $history[ $id ];
			} elseif ( null === $cost ) {
				$cost = $now['cost'];
			}
			$price = $live || null === $row['unit_price'] ? $now['price'] : $row['unit_price'];
			$value = CostResolver::valuationCost( $cost, $price );

			$rows[ $key ]['unit_cost']  = $cost;
			$rows[ $key ]['unit_price'] = $price;
			$rows[ $key ]['cost_gap']   = $value['gap'];
			$rows[ $key ]['unit_value'] = $value['value'];
			$rows[ $key ]['value']      = round( $row['qty'] * $value['value'], 4 );
			$rows[ $key ]['retail']     = round( $row['qty'] * ( null === $price ? 0.0 : (float) $price ), 4 );
		}
		return $rows;
	}

	/**
	 * Today's cost and price of products, read in bulk.
	 *
	 * @param int[] $ids Product ids.
	 * @return array<int, array<string, float|null>> id => cost, price.
	 */
	private static function currentValues( array $ids ) {
		return CostResolver::currentValues( $ids );
	}
}

<?php
/**
 * Period report
 *
 * @package EXT_SIA\Services\Reports
 */

namespace EXT_SIA\Services\Reports;

use EXT_SIA\Utils\DateRange;
use EXT_SIA\Models\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PeriodReport
 *
 * Opening stock + movements = closing stock for a period, in units and at
 * cost, per product, category, location and for the store (SPEC 7.1, 7.6).
 *
 * Opening is the stock just before the first day starts, closing the stock
 * at the end of the last day, both by replaying the ledger (StockAsOf).
 * Movements are the ledger lines in between, grouped by kind and valued at
 * the cost stored on each line. When opening + movements does not reach
 * closing (a change the ledger did not see, a product deleted), the gap is
 * shown as "Not explained" instead of being hidden, so every row balances.
 * In value, "Cost changes" is the part of the closing value that comes from
 * cost changes during the period.
 *
 * @package EXT_SIA
 * @subpackage Services\Reports
 * @since 1.0.0
 */
class PeriodReport {

	/**
	 * Movement kinds and the ledger types in each. "other" takes the rest.
	 */
	const BUCKETS = array(
		'sales'         => array( 'sale', 'order_edit' ),
		'cancellations' => array( 'cancel' ),
		'refunds'       => array( 'refund' ),
		'receipts'      => array( 'receipt' ),
		'adjustments'   => array( 'adjustment', 'adjustment_undo', 'manual', 'correction' ),
		'counts'        => array( 'count', 'count_undo' ),
		'transfers'     => array( 'transfer_in', 'transfer_out' ),
		'other'         => array(),
	);

	/**
	 * Row orders.
	 */
	const ORDERS = array( 'closing_value', 'movement', 'unexplained', 'opening_value' );

	/**
	 * The report.
	 *
	 * @param string               $from    First day, store time 'Y-m-d'.
	 * @param string               $to      Last day, store time 'Y-m-d'.
	 * @param array<string, mixed> $filters category (int), location ('' | 'none' | id).
	 * @return array<string, mixed> from, to, rows (all, unsorted), totals, groups (category, location).
	 */
	public static function run( $from, $to, array $filters = array() ) {
		$opening = StockAsOf::at( DateRange::startUtc( $from ), false );
		$closing = StockAsOf::at( DateRange::endUtc( $to ), true );
		$moves   = self::movements( DateRange::startUtc( $from ), DateRange::endUtc( $to ) );

		$keys = array_unique( array_merge( array_keys( $opening ), array_keys( $closing ), array_keys( $moves ) ) );

		$allowed = null;
		if ( ! empty( $filters['category'] ) ) {
			$wanted  = array_flip( ProductInfo::withChildren( (int) $filters['category'] ) );
			$ids     = array_unique(
				array_map(
					function ( $key ) {
						return (int) strtok( $key, '|' );
					},
					$keys
				)
			);
			$allowed = array();
			foreach ( ProductInfo::categories( $ids ) as $id => $terms ) {
				if ( array_intersect_key( array_flip( $terms ), $wanted ) ) {
					$allowed[ $id ] = true;
				}
			}
		}
		$location = isset( $filters['location'] ) ? (string) $filters['location'] : '';

		$cells     = array();
		$locations = array();
		foreach ( $keys as $key ) {
			list( $id, $loc ) = array_map( 'intval', explode( '|', $key ) );
			if ( null !== $allowed && ! isset( $allowed[ $id ] ) ) {
				continue;
			}
			if ( '' !== $location && ( 'none' === $location ? 0 : (int) $location ) !== $loc ) {
				continue;
			}
			$cell              = self::cell(
				isset( $opening[ $key ] ) ? $opening[ $key ] : null,
				isset( $closing[ $key ] ) ? $closing[ $key ] : null,
				isset( $moves[ $key ] ) ? $moves[ $key ] : null
			);
			$cells[ $id ]      = isset( $cells[ $id ] ) ? self::add( $cells[ $id ], $cell ) : $cell;
			$locations[ $loc ] = isset( $locations[ $loc ] ) ? self::add( $locations[ $loc ], $cell ) : $cell;
		}

		$rows   = array();
		$totals = self::blank();
		foreach ( $cells as $id => $cell ) {
			$rows[ $id ] = array_merge( array( 'product_id' => $id ), $cell );
			$totals      = self::add( $totals, $cell );
		}

		$by_category = array();
		foreach ( ProductInfo::categories( array_keys( $cells ) ) as $id => $terms ) {
			foreach ( $terms as $term ) {
				$by_category[ $term ] = isset( $by_category[ $term ] ) ? self::add( $by_category[ $term ], $cells[ $id ] ) : $cells[ $id ];
			}
		}

		return array(
			'from'   => $from,
			'to'     => $to,
			'rows'   => $rows,
			'totals' => self::rounded( $totals ),
			'groups' => array(
				'category' => self::groupRows( $by_category, 'category' ),
				'location' => self::groupRows( $locations, 'location' ),
			),
		);
	}

	/**
	 * One page of rows with product details.
	 *
	 * @param array<string, mixed> $report   Result of run().
	 * @param int                  $page     Page.
	 * @param int                  $per_page Rows per page (0 = all).
	 * @param string               $orderby  One of ORDERS.
	 * @param bool                 $moved    Only products with movements or an unexplained gap.
	 * @return array<string, mixed> items, total.
	 */
	public static function page( array $report, $page = 1, $per_page = 50, $orderby = 'closing_value', $moved = true ) {
		$rows = array_values( $report['rows'] );
		if ( $moved ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) {
						return 0.0 !== (float) $row['moved'] || 0.0 !== (float) $row['unexplained'];
					}
				)
			);
		}
		$orderby = in_array( $orderby, self::ORDERS, true ) ? $orderby : 'closing_value';
		usort(
			$rows,
			function ( $a, $b ) use ( $orderby ) {
				$x = 'movement' === $orderby ? $a['moved'] : ( 'unexplained' === $orderby ? abs( $a['unexplained_value'] ) : $a[ $orderby ] );
				$y = 'movement' === $orderby ? $b['moved'] : ( 'unexplained' === $orderby ? abs( $b['unexplained_value'] ) : $b[ $orderby ] );
				return $y == $x ? $a['product_id'] <=> $b['product_id'] : ( $y <=> $x ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Numbers from sums.
			}
		);
		$total = count( $rows );
		if ( $per_page ) {
			$rows = array_slice( $rows, ( max( 1, (int) $page ) - 1 ) * $per_page, $per_page );
		}
		$items = array();
		foreach ( $rows as $row ) {
			$items[] = array_merge( ProductInfo::details( $row['product_id'] ), self::rounded( $row ) );
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Movement labels.
	 *
	 * @return array<string, mixed> bucket => label.
	 */
	public static function labels() {
		return array(
			'sales'         => __( 'Sales', 'stock-audit-for-woocommerce' ),
			'cancellations' => __( 'Cancelled orders', 'stock-audit-for-woocommerce' ),
			'refunds'       => __( 'Refunds', 'stock-audit-for-woocommerce' ),
			'receipts'      => __( 'Goods received', 'stock-audit-for-woocommerce' ),
			'adjustments'   => __( 'Adjustments', 'stock-audit-for-woocommerce' ),
			'counts'        => __( 'Stock counts', 'stock-audit-for-woocommerce' ),
			'transfers'     => __( 'Transfers', 'stock-audit-for-woocommerce' ),
			'other'         => __( 'Other', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * Ledger movements per product, location and kind.
	 *
	 * @param string $start UTC start (inclusive).
	 * @param string $end   UTC end (inclusive).
	 * @return array<string, mixed> key => bucket => array( units, value, gaps ).
	 */
	public static function movements( $start, $end ) {
		global $wpdb;
		$case = 'CASE';
		foreach ( self::BUCKETS as $bucket => $types ) {
			if ( $types ) {
				$case .= " WHEN type IN ('" . implode( "','", array_map( 'esc_sql', $types ) ) . "') THEN '" . esc_sql( $bucket ) . "'";
			}
		}
		$case .= " ELSE 'other' END";
		$table = Ledger::tableName();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate over the plugin's own ledger.
			$wpdb->prepare(
				"SELECT product_id, COALESCE( location_id, 0 ) AS loc, {$case} AS bucket, SUM( qty_change ) AS units, SUM( ROUND( qty_change * COALESCE( unit_cost, unit_price, 0 ), 4 ) ) AS value, SUM( unit_cost IS NULL ) AS gaps FROM {$table} WHERE " . StockAsOf::MOVES . ' AND created_at >= %s AND created_at <= %s GROUP BY product_id, loc, bucket', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Table name and a CASE built from class constants.
				$start,
				$end
			)
		);
		$out   = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->product_id . '|' . (int) $row->loc ][ $row->bucket ] = array(
				'units' => (float) $row->units,
				'value' => (float) $row->value,
				'gaps'  => (int) $row->gaps,
			);
		}
		return self::addSummaries( $out, $start, $end );
	}

	/**
	 * Adds retention's monthly totals for months that lie wholly inside
	 * the range (their lines are gone; a month only partly inside cannot be
	 * split).
	 *
	 * @param array<string, mixed> $out   Movements so far.
	 * @param string               $start UTC start.
	 * @param string               $end   UTC end.
	 * @return array<string, mixed>
	 */
	private static function addSummaries( array $out, $start, $end ) {
		global $wpdb;
		$table = \EXT_SIA\Models\PeriodTotals::tableName();
		if ( ! $wpdb->get_var( "SELECT 1 FROM {$table} LIMIT 1" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; cheap check.
			return $out;
		}
		$months = array();
		$month  = ( new \DateTimeImmutable( $start, new \DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->modify( 'first day of this month' );
		for ( $i = 0; $i < 1200; $i++ ) {
			$first = DateRange::startUtc( $month->format( 'Y-m-01' ) );
			$last  = DateRange::endUtc( $month->format( 'Y-m-t' ) );
			if ( $first > $end ) {
				break;
			}
			if ( $first >= $start && $last <= $end ) {
				$months[] = $month->format( 'Y-m' );
			}
			$month = $month->modify( 'first day of next month' );
		}
		if ( ! $months ) {
			return $out;
		}
		$in   = implode( ',', array_fill( 0, count( $months ), '%s' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE period IN ({$in})", $months ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin table; one placeholder per month.
		foreach ( $rows as $row ) {
			$key = (int) $row->product_id . '|' . (int) $row->location_id;
			foreach ( array_keys( self::BUCKETS ) as $bucket ) {
				if ( 0.0 === (float) $row->{$bucket} && 0.0 === (float) $row->{$bucket . '_value'} ) {
					continue;
				}
				if ( ! isset( $out[ $key ][ $bucket ] ) ) {
					$out[ $key ][ $bucket ] = array(
						'units' => 0.0,
						'value' => 0.0,
						'gaps'  => 0,
					);
				}
				$out[ $key ][ $bucket ]['units'] += (float) $row->{$bucket};
				$out[ $key ][ $bucket ]['value'] += (float) $row->{$bucket . '_value'};
				$out[ $key ][ $bucket ]['gaps']  += (int) $row->cost_gaps;
			}
		}
		return $out;
	}

	/**
	 * One product (and location): opening, movements, closing, gaps.
	 *
	 * @param array<string, mixed>|null $open  Opening row.
	 * @param array<string, mixed>|null $close Closing row.
	 * @param array<string, mixed>|null $moves Movements by bucket.
	 * @return array<string, mixed>
	 */
	public static function cell( $open, $close, $moves ) {
		$cell = self::blank();

		$cell['products']      = 1;
		$cell['opening']       = $open ? (float) $open['qty'] : 0.0;
		$cell['opening_value'] = $open ? (float) $open['value'] : 0.0;
		$cell['closing']       = $close ? (float) $close['qty'] : 0.0;
		$cell['closing_value'] = $close ? (float) $close['value'] : 0.0;
		$cell['cost_gaps']     = ( $open && $open['cost_gap'] && $open['qty'] ) || ( $close && $close['cost_gap'] && $close['qty'] ) ? 1 : 0;

		$units = 0.0;
		$value = 0.0;
		foreach ( (array) $moves as $bucket => $move ) {
			$cell[ $bucket ]            += $move['units'];
			$cell[ $bucket . '_value' ] += $move['value'];
			$units                      += $move['units'];
			$value                      += $move['value'];
			$cell['moved']              += abs( $move['units'] );
			if ( $move['gaps'] ) {
				$cell['cost_gaps'] = 1;
			}
		}
		$cell['unexplained'] = round( $cell['closing'] - $cell['opening'] - $units, 4 );

		$unit = $close ? (float) $close['unit_value'] : ( $open ? (float) $open['unit_value'] : 0.0 );

		$cell['unexplained_value'] = round( $cell['unexplained'] * $unit, 4 );
		$cell['revaluation']       = round( $cell['closing_value'] - $cell['opening_value'] - $value - $cell['unexplained_value'], 4 );
		return $cell;
	}

	/**
	 * Empty figures.
	 *
	 * @return array<string, mixed>
	 */
	private static function blank() {
		$cell = array(
			'opening'           => 0.0,
			'opening_value'     => 0.0,
			'unexplained'       => 0.0,
			'unexplained_value' => 0.0,
			'revaluation'       => 0.0,
			'closing'           => 0.0,
			'closing_value'     => 0.0,
			'moved'             => 0.0,
			'cost_gaps'         => 0,
			'products'          => 0,
		);
		foreach ( array_keys( self::BUCKETS ) as $bucket ) {
			$cell[ $bucket ]            = 0.0;
			$cell[ $bucket . '_value' ] = 0.0;
		}
		return $cell;
	}

	/**
	 * Adds two sets of figures.
	 *
	 * @param array<string, mixed> $a First.
	 * @param array<string, mixed> $b Second.
	 * @return array<string, mixed>
	 */
	private static function add( array $a, array $b ) {
		foreach ( $b as $key => $value ) {
			if ( 'product_id' !== $key && isset( $a[ $key ] ) ) {
				$a[ $key ] += $value;
			}
		}
		return $a;
	}

	/**
	 * Figures rounded for output.
	 *
	 * @param array<string, mixed> $cell Figures.
	 * @return array<string, mixed>
	 */
	private static function rounded( array $cell ) {
		foreach ( $cell as $key => $value ) {
			if ( is_float( $value ) ) {
				$cell[ $key ] = round( $value, 4 );
			}
		}
		return $cell;
	}

	/**
	 * Group rows with labels, largest closing value first.
	 *
	 * @param array<int, array<string, mixed>> $groups key => figures.
	 * @param string                           $by     category or location.
	 * @return array<int, array<string, mixed>>
	 */
	private static function groupRows( array $groups, $by ) {
		$out = array();
		foreach ( $groups as $key => $cell ) {
			$out[] = array_merge(
				array(
					'key'   => 'location' === $by ? ( $key ? (int) $key : null ) : (int) $key,
					'label' => 'location' === $by ? VarianceReport::locationLabel( $key ? (int) $key : null ) : ProductInfo::categoryName( (int) $key ),
				),
				self::rounded( $cell )
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['closing_value'] <=> $a['closing_value'];
			}
		);
		return $out;
	}
}

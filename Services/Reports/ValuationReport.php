<?php
/**
 * Stock valuation (stock as of a date)
 *
 * @package EXT_SIA\Services\Reports
 */

namespace EXT_SIA\Services\Reports;

use EXT_SIA\Utils\DateRange;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ValuationReport
 *
 * Stock and its value at cost and at retail, now or at the end of any past
 * day, per product, category and location (SPEC 7.6). Past figures come
 * from replaying the ledger (StockAsOf). Products without a cost are valued
 * at their selling price and flagged.
 *
 * @package EXT_SIA
 * @subpackage Services\Reports
 * @since 1.0.0
 */
class ValuationReport {

	/**
	 * Row orders.
	 */
	const ORDERS = array( 'value', 'retail', 'qty', 'product' );

	/**
	 * The report.
	 *
	 * @param string               $date    Store date 'Y-m-d' (end of that day), or '' for now.
	 * @param array<string, mixed> $filters category (int), location ('' | 'none' | id), gaps (bool: only products without cost), zero (bool: include zero stock).
	 * @return array<string, mixed> date, rows (unsorted, keyed by product), totals, groups.
	 */
	public static function run( $date = '', array $filters = array() ) {
		$date  = (string) $date;
		$stock = ( '' === $date || $date >= DateRange::today() ) ? StockAsOf::now() : StockAsOf::at( DateRange::endUtc( $date ), true );

		$allowed = null;
		if ( ! empty( $filters['category'] ) ) {
			$wanted  = array_flip( ProductInfo::withChildren( (int) $filters['category'] ) );
			$allowed = array();
			$ids     = array_unique( wp_list_pluck( $stock, 'product_id' ) );
			foreach ( ProductInfo::categories( $ids ) as $id => $terms ) {
				if ( array_intersect_key( array_flip( $terms ), $wanted ) ) {
					$allowed[ $id ] = true;
				}
			}
		}
		$location = isset( $filters['location'] ) ? (string) $filters['location'] : '';

		$rows      = array();
		$locations = array();
		foreach ( $stock as $row ) {
			$id  = $row['product_id'];
			$loc = (int) $row['location_id'];
			if ( null !== $allowed && ! isset( $allowed[ $id ] ) ) {
				continue;
			}
			if ( '' !== $location && ( 'none' === $location ? 0 : (int) $location ) !== $loc ) {
				continue;
			}
			if ( empty( $filters['zero'] ) && 0.0 === (float) $row['qty'] ) {
				continue;
			}
			if ( ! empty( $filters['gaps'] ) && ! $row['cost_gap'] ) {
				continue;
			}
			$cell              = self::cell( $row );
			$rows[ $id ]       = isset( $rows[ $id ] ) ? self::add( $rows[ $id ], $cell ) : array_merge( $cell, array( 'unit_cost' => $row['unit_cost'], 'unit_price' => $row['unit_price'] ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short merge.
			$locations[ $loc ] = isset( $locations[ $loc ] ) ? self::add( $locations[ $loc ], $cell ) : $cell;
		}

		$totals = self::blank();
		foreach ( $rows as $cell ) {
			$totals = self::add( $totals, $cell );
		}
		$by_category = array();
		foreach ( ProductInfo::categories( array_keys( $rows ) ) as $id => $terms ) {
			foreach ( $terms as $term ) {
				$by_category[ $term ] = isset( $by_category[ $term ] ) ? self::add( $by_category[ $term ], $rows[ $id ] ) : self::add( self::blank(), $rows[ $id ] );
			}
		}

		return array(
			'date'   => '' === $date ? DateRange::today() : $date,
			'live'   => '' === $date || $date >= DateRange::today(),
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
	 * @return array<string, mixed> items, total.
	 */
	public static function page( array $report, $page = 1, $per_page = 50, $orderby = 'value' ) {
		$rows = array();
		foreach ( $report['rows'] as $id => $row ) {
			$rows[] = array_merge( array( 'product_id' => (int) $id ), $row );
		}
		$orderby = in_array( $orderby, self::ORDERS, true ) ? $orderby : 'value';
		$names   = array();
		if ( 'product' === $orderby ) {
			foreach ( $rows as $row ) {
				$names[ $row['product_id'] ] = strtolower( (string) get_the_title( $row['product_id'] ) );
			}
		}
		usort(
			$rows,
			function ( $a, $b ) use ( $orderby, $names ) {
				if ( 'product' === $orderby ) {
					return strcmp( $names[ $a['product_id'] ], $names[ $b['product_id'] ] );
				}
				return $b[ $orderby ] == $a[ $orderby ] ? $a['product_id'] <=> $b['product_id'] : ( $b[ $orderby ] <=> $a[ $orderby ] ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Numbers from sums.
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
	 * Figures of one stock row.
	 *
	 * @param array<string, mixed> $row StockAsOf row.
	 * @return array<string, mixed>
	 */
	private static function cell( array $row ) {
		$cell             = self::blank();
		$cell['qty']      = (float) $row['qty'];
		$cell['value']    = (float) $row['value'];
		$cell['retail']   = (float) $row['retail'];
		$cell['products'] = 1;
		if ( $row['cost_gap'] && $row['qty'] ) {
			$cell['cost_gaps'] = 1;
			$cell['gap_value'] = (float) $row['value'];
		}
		if ( $row['qty'] < 0 ) {
			$cell['negative'] = 1;
		}
		return $cell;
	}

	/**
	 * Empty figures.
	 *
	 * @return array<string, mixed>
	 */
	private static function blank() {
		return array(
			'products'  => 0,
			'qty'       => 0.0,
			'value'     => 0.0,
			'retail'    => 0.0,
			'cost_gaps' => 0,
			'gap_value' => 0.0,
			'negative'  => 0,
		);
	}

	/**
	 * Adds figures (other keys of $a are kept).
	 *
	 * @param array<string, mixed> $a First.
	 * @param array<string, mixed> $b Second.
	 * @return array<string, mixed>
	 */
	private static function add( array $a, array $b ) {
		foreach ( array_keys( self::blank() ) as $key ) {
			$a[ $key ] = ( isset( $a[ $key ] ) ? $a[ $key ] : 0 ) + ( isset( $b[ $key ] ) ? $b[ $key ] : 0 );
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
	 * Group rows with labels, largest value first.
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
				self::rounded( array_intersect_key( $cell, self::blank() ) )
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['value'] <=> $a['value'];
			}
		);
		return $out;
	}
}

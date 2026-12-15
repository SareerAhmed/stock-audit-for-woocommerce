<?php
/**
 * Shrinkage dashboard
 *
 * @package EXT_SIA\Services\Reports
 */

namespace EXT_SIA\Services\Reports;

use EXT_SIA\Models\Ledger;
use EXT_SIA\Services\Ledger\Labels;
use EXT_SIA\Services\Ledger\LedgerQuery;
use EXT_SIA\Services\Reasons\ReasonRepository;
use EXT_SIA\Utils\DateRange;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ShrinkageReport
 *
 * Value of missing stock over a date range (SPEC 7.5): ledger lines whose
 * reason counts as shrinkage and that took stock away (count corrections
 * included), less the undo lines that gave it back. Shown as a loss, so
 * positive: units, at cost (price when there is no cost) and at retail,
 * from the values stored on each line.
 *
 * Every figure is built from a set of ledger filters run through
 * LedgerQuery::where(), the query behind the Stock Ledger page, and
 * carries a link to that page with the same filters: the ledger view's
 * totals equal the figure (shown there with the opposite sign, as stock
 * taken away).
 *
 * Products are grouped by stock owner as the ledger's product filter
 * matches them: a variation's lines under its parent. A category row
 * holds its products and those of its child categories, as the ledger's
 * category filter does; a product in two categories is in both rows.
 *
 * @package EXT_SIA
 * @subpackage Services\Reports
 * @since 1.0.0
 */
class ShrinkageReport {

	/**
	 * Ledger types that make up sales, for the shrinkage rate.
	 */
	const SALES_TYPES = array( 'sale', 'order_edit', 'cancel', 'refund' );

	/**
	 * Groups.
	 */
	const GROUPS = array( 'reason', 'product', 'category', 'user', 'location' );

	/**
	 * Report filters to ledger filters.
	 *
	 * @param array<string, mixed> $input from, to (store dates), category, location (id or 'none'), user (id or 'none'), reason.
	 * @return array<string, mixed> Ledger filters (without shrinkage).
	 */
	public static function filters( array $input ) {
		$range = StockReportExport::period( $input );
		$out   = array(
			'from' => $range['from'],
			'to'   => $range['to'],
		);
		foreach ( array( 'category', 'reason' ) as $key ) {
			if ( ! empty( $input[ $key ] ) && absint( $input[ $key ] ) ) {
				$out[ $key ] = array( absint( $input[ $key ] ) );
			}
		}
		foreach ( array( 'location', 'user' ) as $key ) {
			if ( ! isset( $input[ $key ] ) || '' === (string) $input[ $key ] ) {
				continue;
			}
			if ( 'none' === (string) $input[ $key ] ) {
				$out[ 'no_' . $key ] = 1;
			} elseif ( absint( $input[ $key ] ) ) {
				$out[ $key ] = array( absint( $input[ $key ] ) );
			}
		}
		return $out;
	}

	/**
	 * The dashboard.
	 *
	 * @param array<string, mixed> $input Report input (see filters()).
	 * @param int                  $top   Rows per group.
	 * @return array<string, mixed> from, to, totals, sales, rate, previous, groups, trend, ledger (link).
	 */
	public static function run( array $input, $top = 10 ) {
		$base   = self::filters( $input );
		$shrink = array_merge( $base, array( 'shrinkage' => 1 ) );

		$totals = self::figures( $shrink );
		$sales  = self::sales( $base );

		$days       = (int) round( ( strtotime( $base['to'] ) - strtotime( $base['from'] ) ) / DAY_IN_SECONDS ) + 1;
		$prev_to    = gmdate( 'Y-m-d', strtotime( $base['from'] . ' -1 day' ) );
		$prev       = array_merge(
			$base,
			array(
				'from' => gmdate( 'Y-m-d', strtotime( $prev_to . ' -' . ( $days - 1 ) . ' days' ) ),
				'to'   => $prev_to,
			)
		);
		$previous   = self::figures( array_merge( $prev, array( 'shrinkage' => 1 ) ) );
		$prev_sales = self::sales( $prev );

		$groups = array();
		foreach ( self::GROUPS as $by ) {
			$groups[ $by ] = self::groups( $shrink, $by, $top );
		}

		return array(
			'from'     => $base['from'],
			'to'       => $base['to'],
			'totals'   => $totals,
			'sales'    => $sales,
			'rate'     => self::rate( $totals, $sales ),
			'previous' => array(
				'from'   => $prev['from'],
				'to'     => $prev['to'],
				'totals' => $previous,
				'sales'  => $prev_sales,
				'rate'   => self::rate( $previous, $prev_sales ),
				'change' => $previous['cost'] ? round( ( $totals['cost'] - $previous['cost'] ) / abs( $previous['cost'] ) * 100, 2 ) : null,
			),
			'groups'   => $groups,
			'trend'    => self::trend( $base ),
		);
	}

	/**
	 * Loss figures for ledger filters, with the link to those lines.
	 *
	 * @param array<string, mixed> $filters Ledger filters.
	 * @return array<string, mixed> lines, units, cost, retail, cost_gaps, ledger_url.
	 */
	public static function figures( array $filters ) {
		$t = LedgerQuery::totals( $filters );
		return array(
			'lines'      => $t['count'],
			'units'      => self::flip( $t['qty_change'] ),
			'cost'       => self::flip( $t['value'] ),
			'retail'     => self::flip( $t['retail'] ),
			'cost_gaps'  => $t['cost_gaps'],
			'ledger_url' => Labels::ledgerUrl( $filters ),
		);
	}

	/**
	 * Net sales (sold less refunded and cancelled) at retail and at cost.
	 *
	 * @param array<string, mixed> $base Ledger filters without shrinkage, reason or user.
	 * @return array<string, mixed> lines, units, cost, retail, cost_gaps, ledger_url.
	 */
	public static function sales( array $base ) {
		unset( $base['reason'], $base['user'], $base['no_user'], $base['shrinkage'] );
		return self::figures( array_merge( $base, array( 'type' => self::SALES_TYPES ) ) );
	}

	/**
	 * Totals per reason, product, category, staff member or location,
	 * largest loss at cost first.
	 *
	 * @param array<string, mixed> $filters Ledger filters (shrinkage included).
	 * @param string               $by      One of GROUPS.
	 * @param int                  $limit   Rows (0 = all).
	 * @return array<int, array<string, mixed>> key, label, lines, units, cost, retail, cost_gaps, ledger_url.
	 */
	public static function groups( array $filters, $by, $limit = 10 ) {
		global $wpdb;
		$where = LedgerQuery::where( LedgerQuery::sanitize( $filters ) );
		if ( null === $where ) {
			return array();
		}
		list( $sql_where, $params ) = $where;

		$table  = Ledger::tableName();
		$column = array(
			'reason'   => LedgerQuery::reasonSql(),
			'product'  => 'CASE WHEN parent_id > 0 THEN parent_id ELSE product_id END',
			'category' => 'CASE WHEN parent_id > 0 THEN parent_id ELSE product_id END',
			'user'     => 'user_id',
			'location' => 'COALESCE( location_id, 0 )',
		)[ $by ];
		$sql    = "SELECT {$column} AS group_key, COUNT(*) AS line_count, SUM( qty_change ) AS qty, SUM( ROUND( qty_change * COALESCE( unit_cost, unit_price, 0 ), 4 ) ) AS value, SUM( ROUND( qty_change * COALESCE( unit_price, 0 ), 4 ) ) AS retail, SUM( unit_cost IS NULL AND qty_change <> 0 ) AS gaps FROM {$table} WHERE {$sql_where} GROUP BY group_key";
		$rows   = $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; the WHERE comes from LedgerQuery (placeholders only) and the grouping expression from the list above.

		$cells = array();
		foreach ( $rows as $row ) {
			$cells[ (int) $row->group_key ] = array(
				'lines'     => (int) $row->line_count,
				'units'     => self::flip( $row->qty ),
				'cost'      => self::flip( $row->value ),
				'retail'    => self::flip( $row->retail ),
				'cost_gaps' => (int) $row->gaps,
			);
		}
		if ( 'category' === $by ) {
			$cells = self::byCategory( $cells );
		}

		$out = array();
		foreach ( $cells as $key => $cell ) {
			$drill = $filters;
			switch ( $by ) {
				case 'reason':
					$drill['reason'] = array( $key );
					break;
				case 'product':
					$drill['product'] = array( $key );
					break;
				case 'category':
					$drill['category'] = array( $key );
					break;
				case 'user':
					unset( $drill['user'], $drill['no_user'] );
					if ( $key ) {
						$drill['user'] = array( $key );
					} else {
						$drill['no_user'] = 1;
					}
					break;
				case 'location':
					unset( $drill['location'], $drill['no_location'] );
					if ( $key ) {
						$drill['location'] = array( $key );
					} else {
						$drill['no_location'] = 1;
					}
					break;
			}
			$out[] = array_merge(
				array(
					'key'   => 'location' === $by && ! $key ? null : $key,
					'label' => self::label( $by, $key ),
				),
				$cell,
				array( 'ledger_url' => Labels::ledgerUrl( $drill ) )
			);
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $b['cost'] == $a['cost'] ? $b['units'] <=> $a['units'] : ( $b['cost'] <=> $a['cost'] ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Sums.
			}
		);
		if ( 'product' === $by ) {
			foreach ( $out as $i => $row ) {
				$details               = ProductInfo::details( $row['key'] );
				$out[ $i ]['sku']      = $details['sku'];
				$out[ $i ]['edit_url'] = $details['edit_url'];
			}
		}
		return $limit ? array_slice( $out, 0, $limit ) : $out;
	}

	/**
	 * Shrinkage and sales per month: the 12 months up to the month the
	 * range ends in, each with its ledger link.
	 *
	 * @param array<string, mixed> $base Ledger filters (without shrinkage).
	 * @return array<int, array<string, mixed>> month ('Y-m'), label, cost, retail, units, sales, rate, ledger_url.
	 */
	public static function trend( array $base ) {
		$end = \DateTimeImmutable::createFromFormat( '!Y-m-d', $base['to'], wp_timezone() );
		$out = array();
		for ( $i = 11; $i >= 0; $i-- ) {
			$month  = $end->modify( 'first day of this month' )->modify( '-' . $i . ' months' );
			$range  = array_merge(
				$base,
				array(
					'from' => $month->format( 'Y-m-d' ),
					'to'   => $month->modify( 'last day of this month' )->format( 'Y-m-d' ),
				)
			);
			$shrink = self::figures( array_merge( $range, array( 'shrinkage' => 1 ) ) );
			$sales  = self::sales( $range );
			$out[]  = array(
				'month'      => $month->format( 'Y-m' ),
				'label'      => wp_date( 'M Y', $month->getTimestamp() ),
				'units'      => $shrink['units'],
				'cost'       => $shrink['cost'],
				'retail'     => $shrink['retail'],
				'lines'      => $shrink['lines'],
				'sales'      => $sales['retail'],
				'rate'       => self::rate( $shrink, $sales ),
				'ledger_url' => $shrink['ledger_url'],
			);
		}
		return $out;
	}

	/**
	 * Shrinkage as a share of net sales, both at retail (percent).
	 *
	 * @param array<string, mixed> $shrink Loss figures.
	 * @param array<string, mixed> $sales  Sales figures.
	 * @return float|null Null when there were no sales.
	 */
	public static function rate( array $shrink, array $sales ) {
		return $sales['retail'] > 0 ? round( $shrink['retail'] / $sales['retail'] * 100, 2 ) : null;
	}

	/**
	 * Owner cells to category rows (each category with its descendants).
	 *
	 * @param array<int, mixed> $cells owner id => figures.
	 * @return array<int, array<int|string, float|int>> term id => figures.
	 */
	private static function byCategory( array $cells ) {
		$out = array();
		foreach ( ProductInfo::categories( array_keys( $cells ) ) as $owner => $terms ) {
			$all = array();
			foreach ( $terms as $term ) {
				$all[] = $term;
				foreach ( get_ancestors( $term, 'product_cat', 'taxonomy' ) as $ancestor ) {
					$all[] = (int) $ancestor;
				}
			}
			foreach ( array_unique( $all ) as $term ) {
				if ( ! isset( $out[ $term ] ) ) {
					$out[ $term ] = array_fill_keys( array_keys( $cells[ $owner ] ), 0 );
				}
				foreach ( $cells[ $owner ] as $k => $v ) {
					$out[ $term ][ $k ] += $v;
				}
			}
		}
		foreach ( $out as $term => $cell ) {
			foreach ( array( 'units', 'cost', 'retail' ) as $k ) {
				$out[ $term ][ $k ] = round( $cell[ $k ], 4 );
			}
		}
		return $out;
	}

	/**
	 * Group label.
	 *
	 * @param string $by  Group.
	 * @param int    $key Key.
	 * @return string
	 */
	private static function label( $by, $key ) {
		switch ( $by ) {
			case 'reason':
				$reason = $key ? ReasonRepository::find( $key ) : null;
				return $reason ? $reason->label : __( 'No reason', 'stock-audit-for-woocommerce' );
			case 'product':
				return ProductInfo::details( $key )['name'];
			case 'category':
				return ProductInfo::categoryName( $key );
			case 'user':
				if ( ! $key ) {
					return __( 'No user (system)', 'stock-audit-for-woocommerce' );
				}
				$user = get_userdata( $key );
				/* translators: %d: user id */
				return $user ? $user->display_name : sprintf( __( 'Deleted user #%d', 'stock-audit-for-woocommerce' ), $key );
			case 'location':
				return VarianceReport::locationLabel( $key ? $key : null );
		}
		return (string) $key;
	}

	/**
	 * A stock change as a loss (taken away = positive), rounded.
	 *
	 * @param mixed $value Sum of changes.
	 * @return float
	 */
	private static function flip( $value ) {
		$value = round( - (float) $value, 4 );
		return 0.0 === $value ? 0.0 : $value; // No "-0".
	}
}

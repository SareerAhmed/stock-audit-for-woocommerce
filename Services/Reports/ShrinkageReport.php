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
	 * A line's stock owner: a variation's parent, else the product.
	 */
	const OWNER_SQL = 'CASE WHEN parent_id > 0 THEN parent_id ELSE product_id END';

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
		// A staff member's figures go by LedgerQuery::staffSql(): undo lines
		// count for the person whose change they reverse.
		foreach ( array(
			'location' => 'location',
			'user'     => 'staff',
		) as $key => $filter ) {
			if ( ! isset( $input[ $key ] ) || '' === (string) $input[ $key ] ) {
				continue;
			}
			if ( 'none' === (string) $input[ $key ] ) {
				$out[ 'no_' . $filter ] = 1;
			} elseif ( absint( $input[ $key ] ) ) {
				$out[ $filter ] = array( absint( $input[ $key ] ) );
			}
		}
		return $out;
	}

	/**
	 * The dashboard. Read in four passes over the ledger, however many
	 * products and months: shrinkage by period and stock owner (totals,
	 * products, categories), shrinkage by reason, staff member and location,
	 * sales by period and month, and shrinkage by month (the trend).
	 *
	 * @param array<string, mixed> $input Report input (see filters()).
	 * @param int                  $top   Rows per group.
	 * @return array<string, mixed> from, to, totals, sales, rate, previous, groups, trend, ledger (link).
	 */
	public static function run( array $input, $top = 10 ) {
		$base   = self::filters( $input );
		$shrink = array_merge( $base, array( 'shrinkage' => 1 ) );

		$days    = (int) round( ( strtotime( $base['to'] ) - strtotime( $base['from'] ) ) / DAY_IN_SECONDS ) + 1;
		$prev_to = gmdate( 'Y-m-d', strtotime( $base['from'] . ' -1 day' ) );
		$prev    = array_merge(
			$base,
			array(
				'from' => gmdate( 'Y-m-d', strtotime( $prev_to . ' -' . ( $days - 1 ) . ' days' ) ),
				'to'   => $prev_to,
			)
		);
		$both    = array_merge( $base, array( 'from' => $prev['from'] ) );
		$period  = self::rangeKey( array( $base, $prev ) );

		$sums   = array( self::emptyCell(), self::emptyCell() );
		$owners = array();
		foreach ( self::sums(
			array_merge( $both, array( 'shrinkage' => 1 ) ),
			array(
				'period' => $period,
				'owner'  => array( self::OWNER_SQL, array() ),
			)
		) as $row ) {
			if ( null === $row->period ) {
				continue;
			}
			$cell                       = self::cell( $row );
			$sums[ (int) $row->period ] = self::add( $sums[ (int) $row->period ], $cell );
			if ( 0 === (int) $row->period ) {
				$owners[ (int) $row->owner ] = $cell;
			}
		}
		$totals   = self::figures( $sums[0], $shrink );
		$previous = self::figures( $sums[1], array_merge( $prev, array( 'shrinkage' => 1 ) ) );

		$months      = self::months( $base['to'] );
		$sales       = array( self::emptyCell(), self::emptyCell() );
		$month_sales = array_fill( 0, 12, self::emptyCell() );
		$sales_span  = array_merge(
			$base,
			array(
				'from' => min( $prev['from'], $months[0]['from'] ),
				'to'   => max( $base['to'], $months[11]['to'] ),
			)
		);
		foreach ( self::sums(
			self::salesFilters( $sales_span ),
			array(
				'period' => $period,
				'month'  => self::rangeKey( $months ),
			)
		) as $row ) {
			$cell = self::cell( $row );
			if ( null !== $row->period ) {
				$sales[ (int) $row->period ] = self::add( $sales[ (int) $row->period ], $cell );
			}
			if ( null !== $row->month ) {
				$month_sales[ (int) $row->month ] = self::add( $month_sales[ (int) $row->month ], $cell );
			}
		}
		$sales_now  = self::figures( $sales[0], self::salesFilters( $base ) );
		$prev_sales = self::figures( $sales[1], self::salesFilters( $prev ) );

		$cells = array(
			'reason'   => array(),
			'user'     => array(),
			'location' => array(),
		);
		$keys  = array();
		foreach ( array_keys( $cells ) as $by ) {
			$keys[ $by ] = array( self::groupSql( $by ), array() );
		}
		foreach ( self::sums( $shrink, $keys ) as $row ) {
			$cell = self::cell( $row );
			foreach ( array_keys( $cells ) as $by ) {
				$key                  = (int) $row->$by;
				$cells[ $by ][ $key ] = isset( $cells[ $by ][ $key ] ) ? self::add( $cells[ $by ][ $key ], $cell ) : $cell;
			}
		}
		$cells['product']  = $owners;
		$cells['category'] = self::byCategory( $owners );

		$groups = array();
		foreach ( self::GROUPS as $by ) {
			$groups[ $by ] = self::rows( $shrink, $by, $cells[ $by ], $top );
		}

		return array(
			'from'     => $base['from'],
			'to'       => $base['to'],
			'totals'   => $totals,
			'sales'    => $sales_now,
			'rate'     => self::rate( $totals, $sales_now ),
			'previous' => array(
				'from'   => $prev['from'],
				'to'     => $prev['to'],
				'totals' => $previous,
				'sales'  => $prev_sales,
				'rate'   => self::rate( $previous, $prev_sales ),
				'change' => $previous['cost'] ? round( ( $totals['cost'] - $previous['cost'] ) / abs( $previous['cost'] ) * 100, 2 ) : null,
			),
			'groups'   => $groups,
			'trend'    => self::trend( $base, $months, $month_sales ),
		);
	}

	/**
	 * Ledger filters for net sales (sold less refunded and cancelled): the
	 * report's filters without shrinkage, reason or staff member, and only
	 * sales types.
	 *
	 * @param array<string, mixed> $base Ledger filters.
	 * @return array<string, mixed>
	 */
	private static function salesFilters( array $base ) {
		unset( $base['reason'], $base['user'], $base['no_user'], $base['staff'], $base['no_staff'], $base['shrinkage'] );
		return array_merge( $base, array( 'type' => self::SALES_TYPES ) );
	}

	/**
	 * Totals per reason, product, category, staff member or location,
	 * largest loss at cost first, in one pass.
	 *
	 * @param array<string, mixed> $filters Ledger filters (shrinkage included).
	 * @param string               $by      One of GROUPS.
	 * @param int                  $limit   Rows (0 = all).
	 * @return array<int, array<string, mixed>> key, label, lines, units, cost, retail, cost_gaps, ledger_url.
	 */
	public static function groups( array $filters, $by, $limit = 10 ) {
		$cells = array();
		foreach ( self::sums( $filters, array( 'group_key' => array( self::groupSql( $by ), array() ) ) ) as $row ) {
			$cells[ (int) $row->group_key ] = self::cell( $row );
		}
		if ( 'category' === $by ) {
			$cells = self::byCategory( $cells );
		}
		return self::rows( $filters, $by, $cells, $limit );
	}

	/**
	 * What lines are grouped by.
	 *
	 * @param string $by One of GROUPS.
	 * @return string SQL expression.
	 */
	private static function groupSql( $by ) {
		switch ( $by ) {
			case 'reason':
				return LedgerQuery::reasonSql();
			case 'user':
				return LedgerQuery::staffSql();
			case 'location':
				return 'COALESCE( location_id, 0 )';
		}
		return self::OWNER_SQL;
	}

	/**
	 * Group cells to report rows: largest loss at cost first, cut to the
	 * limit, then labelled and linked (only the rows kept).
	 *
	 * @param array<string, mixed>             $filters Ledger filters of the figures.
	 * @param string                           $by      One of GROUPS.
	 * @param array<int, array<string, mixed>> $cells   key => figures.
	 * @param int                              $limit   Rows (0 = all).
	 * @return array<int, array<string, mixed>>
	 */
	private static function rows( array $filters, $by, array $cells, $limit ) {
		uksort(
			$cells,
			function ( $a, $b ) use ( $cells ) {
				$x = $cells[ $a ];
				$y = $cells[ $b ];
				return $y['cost'] == $x['cost'] ? $y['units'] <=> $x['units'] : ( $y['cost'] <=> $x['cost'] ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- Sums.
			}
		);
		if ( $limit ) {
			$cells = array_slice( $cells, 0, $limit, true );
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
					unset( $drill['user'], $drill['no_user'], $drill['staff'], $drill['no_staff'] );
					if ( $key ) {
						$drill['staff'] = array( $key );
					} else {
						$drill['no_staff'] = 1;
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
			$row = array_merge(
				array(
					'key'   => 'location' === $by && ! $key ? null : $key,
					'label' => self::label( $by, $key ),
				),
				$cell,
				array( 'ledger_url' => Labels::ledgerUrl( $drill ) )
			);
			if ( 'product' === $by ) {
				$details         = ProductInfo::details( $key );
				$row['sku']      = $details['sku'];
				$row['edit_url'] = $details['edit_url'];
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * The 12 months up to the month a date is in.
	 *
	 * @param string $to Store date (Y-m-d).
	 * @return array<int, array<string, mixed>> start (DateTimeImmutable), from, to (store dates).
	 */
	private static function months( $to ) {
		$end    = \DateTimeImmutable::createFromFormat( '!Y-m-d', $to, wp_timezone() );
		$months = array();
		for ( $i = 11; $i >= 0; $i-- ) {
			$month    = $end->modify( 'first day of this month' )->modify( '-' . $i . ' months' );
			$months[] = array(
				'start' => $month,
				'from'  => $month->format( 'Y-m-d' ),
				'to'    => $month->modify( 'last day of this month' )->format( 'Y-m-d' ),
			);
		}
		return $months;
	}

	/**
	 * Shrinkage and sales per month, each with its ledger link; the
	 * shrinkage read in one pass over the months.
	 *
	 * @param array<string, mixed>             $base   Ledger filters (without shrinkage).
	 * @param array<int, array<string, mixed>> $months See months().
	 * @param array<int, array<string, mixed>> $sales  Sales figures per month.
	 * @return array<int, array<string, mixed>> month ('Y-m'), label, cost, retail, units, sales, rate, ledger_url.
	 */
	private static function trend( array $base, array $months, array $sales ) {
		$shrink = array_fill( 0, 12, self::emptyCell() );
		$year   = array_merge(
			$base,
			array(
				'from'      => $months[0]['from'],
				'to'        => $months[11]['to'],
				'shrinkage' => 1,
			)
		);
		foreach ( self::sums( $year, array( 'month' => self::rangeKey( $months ) ) ) as $row ) {
			if ( null !== $row->month ) {
				$shrink[ (int) $row->month ] = self::cell( $row );
			}
		}

		$out = array();
		foreach ( $months as $i => $month ) {
			$out[] = array(
				'month'      => $month['start']->format( 'Y-m' ),
				'label'      => wp_date( 'M Y', $month['start']->getTimestamp() ),
				'units'      => $shrink[ $i ]['units'],
				'cost'       => $shrink[ $i ]['cost'],
				'retail'     => $shrink[ $i ]['retail'],
				'lines'      => $shrink[ $i ]['lines'],
				'sales'      => $sales[ $i ]['retail'],
				'rate'       => self::rate( $shrink[ $i ], $sales[ $i ] ),
				'ledger_url' => Labels::ledgerUrl(
					array_merge(
						$base,
						array(
							'from'      => $month['from'],
							'to'        => $month['to'],
							'shrinkage' => 1,
						)
					)
				),
			);
		}
		return $out;
	}

	/**
	 * Sums of the lines matching ledger filters, grouped by some keys: one
	 * pass over the ledger.
	 *
	 * @param array<string, mixed>                                $filters Ledger filters.
	 * @param array<string, array<int, string|array<int, mixed>>> $keys    alias => array( SQL expression, its placeholder values ).
	 * @return object[] Rows: the key aliases, line_count, qty, value, retail, gaps.
	 */
	private static function sums( array $filters, array $keys ) {
		global $wpdb;
		$where = LedgerQuery::where( LedgerQuery::sanitize( $filters ) );
		if ( null === $where ) {
			return array();
		}
		list( $sql_where, $where_params ) = $where;

		$select = array();
		$params = array();
		foreach ( $keys as $alias => $key ) {
			$select[] = $key[0] . ' AS ' . $alias;
			$params   = array_merge( $params, $key[1] );
		}
		$params = array_merge( $params, $where_params );
		$table  = Ledger::tableName();
		$sql    = 'SELECT ' . implode( ', ', $select ) . ", COUNT(*) AS line_count, SUM( qty_change ) AS qty, SUM( ROUND( qty_change * COALESCE( unit_cost, unit_price, 0 ), 4 ) ) AS value, SUM( ROUND( qty_change * COALESCE( unit_price, 0 ), 4 ) ) AS retail, SUM( unit_cost IS NULL AND qty_change <> 0 ) AS gaps FROM {$table} WHERE {$sql_where} GROUP BY " . implode( ', ', array_keys( $keys ) );
		return $params ? $wpdb->get_results( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; the WHERE comes from LedgerQuery (placeholders only), the keys are this class's expressions with placeholders.
	}

	/**
	 * Which of some date ranges a line falls in, as LedgerQuery::where()
	 * turns their dates into times; NULL for none.
	 *
	 * @param array<int, array<string, mixed>> $ranges from, to (store dates).
	 * @return array<int, string|array<int, string>> SQL expression, its placeholder values.
	 */
	private static function rangeKey( array $ranges ) {
		$sql    = 'CASE';
		$params = array();
		foreach ( array_values( $ranges ) as $i => $range ) {
			$sql     .= ' WHEN created_at >= %s AND created_at <= %s THEN ' . (int) $i;
			$params[] = get_gmt_from_date( $range['from'] . ' 00:00:00' );
			$params[] = get_gmt_from_date( $range['to'] . ' 23:59:59' );
		}
		return array( $sql . ' END', $params );
	}

	/**
	 * A row of sums as loss figures.
	 *
	 * @param object $row line_count, qty, value, retail, gaps.
	 * @return array<string, mixed> lines, units, cost, retail, cost_gaps.
	 */
	private static function cell( $row ) {
		return array(
			'lines'     => (int) $row->line_count,
			'units'     => self::flip( $row->qty ),
			'cost'      => self::flip( $row->value ),
			'retail'    => self::flip( $row->retail ),
			'cost_gaps' => (int) $row->gaps,
		);
	}

	/**
	 * No lines.
	 *
	 * @return array<string, mixed> lines, units, cost, retail, cost_gaps.
	 */
	private static function emptyCell() {
		return array(
			'lines'     => 0,
			'units'     => 0.0,
			'cost'      => 0.0,
			'retail'    => 0.0,
			'cost_gaps' => 0,
		);
	}

	/**
	 * Two sets of loss figures added up.
	 *
	 * @param array<string, mixed> $a Figures.
	 * @param array<string, mixed> $b Figures.
	 * @return array<string, mixed>
	 */
	private static function add( array $a, array $b ) {
		return array(
			'lines'     => $a['lines'] + $b['lines'],
			'units'     => round( $a['units'] + $b['units'], 4 ),
			'cost'      => round( $a['cost'] + $b['cost'], 4 ),
			'retail'    => round( $a['retail'] + $b['retail'], 4 ),
			'cost_gaps' => $a['cost_gaps'] + $b['cost_gaps'],
		);
	}

	/**
	 * Loss figures with the link to their lines.
	 *
	 * @param array<string, mixed> $cell    Figures.
	 * @param array<string, mixed> $filters Ledger filters of those lines.
	 * @return array<string, mixed> lines, units, cost, retail, cost_gaps, ledger_url.
	 */
	private static function figures( array $cell, array $filters ) {
		$cell['ledger_url'] = Labels::ledgerUrl( $filters );
		return $cell;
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

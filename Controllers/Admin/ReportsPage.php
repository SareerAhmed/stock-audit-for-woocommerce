<?php
/**
 * Stock Reports page
 *
 * @package EXT_SIA\Controllers\Admin
 */

namespace EXT_SIA\Controllers\Admin;

use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ReportsPage
 *
 * Stock Reports: shrinkage (SPEC 7.5), count variance (SPEC 7.4), period
 * report and stock valuation (SPEC 7.1, 7.6), as tabs. Filters are GET
 * arguments, so every view can be shared as a link.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Admin
 * @since 1.0.0
 */
class ReportsPage {

	const SLUG     = 'ext-sia-reports';
	const PER_PAGE = 50;

	/**
	 * Filter keys of each tab.
	 */
	const KEYS = array(
		'shrinkage' => array( 'from', 'to', 'category', 'location', 'user', 'reason' ),
		'variance'  => array( 'after', 'before', 'count', 'category', 'location', 'counter', 'reason', 'differences', 'orderby' ),
		'period'    => array( 'from', 'to', 'category', 'location', 'all', 'orderby' ),
		'valuation' => array( 'date', 'category', 'location', 'gaps', 'zero', 'orderby' ),
	);

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		View::adminEcho( 'admin.reports.page', self::data() );
	}

	/**
	 * Tabs: key => label.
	 *
	 * @return array<string, string>
	 */
	public static function tabs() {
		return array(
			'shrinkage' => __( 'Shrinkage', 'stock-audit-for-woocommerce' ),
			'variance'  => __( 'Count variance', 'stock-audit-for-woocommerce' ),
			'period'    => __( 'Period report', 'stock-audit-for-woocommerce' ),
			'valuation' => __( 'Stock valuation', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * Introduction of each tab.
	 *
	 * @param string $tab Tab.
	 * @return string
	 */
	public static function intro( $tab ) {
		$intros = array(
			'shrinkage' => __( 'The value of missing stock: everything taken away for a reason marked as shrinkage, with its share of sales. Every figure opens the ledger lines behind it.', 'stock-audit-for-woocommerce' ),
			'variance'  => __( 'What counts found against what the system expected, for every applied count: in units, at cost and at retail, with accuracy and the products that are often wrong.', 'stock-audit-for-woocommerce' ),
			'period'    => __( 'Opening stock, everything that moved it and closing stock for a period, in units and at cost. Anything the ledger cannot explain is shown, not hidden.', 'stock-audit-for-woocommerce' ),
			'valuation' => __( 'Stock and its value at cost and at retail, now or at the end of any past day, worked out from the ledger.', 'stock-audit-for-woocommerce' ),
		);
		return $intros[ $tab ];
	}

	/**
	 * Page data.
	 *
	 * @return array<string, mixed>
	 */
	public static function data() {
		$tab = AdminUi::arg( 'tab', 'shrinkage' );
		if ( ! isset( self::KEYS[ $tab ] ) ) {
			$tab = 'shrinkage';
		}
		$filters = array();
		foreach ( self::KEYS[ $tab ] as $key ) {
			$value = AdminUi::arg( $key );
			if ( '' !== $value ) {
				$filters[ $key ] = $value;
			}
		}
		$data = array(
			'tab'        => $tab,
			'filters'    => $filters,
			'paged'      => AdminUi::intArg( 'paged', 1 ),
			'group'      => AdminUi::arg( 'group' ),
			'categories' => AdminUi::terms( 'product_cat' ),
		);
		switch ( $tab ) {
			case 'variance':
				$report = self::variance( $filters, $data['paged'] );
				break;
			case 'period':
				$report = self::period( $filters, $data['paged'] );
				break;
			case 'valuation':
				$report = self::valuation( $filters, $data['paged'] );
				break;
			default:
				$report = self::shrinkage( $filters );
		}
		return array_merge( $data, $report );
	}

	/**
	 * Link to the page with filters.
	 *
	 * @param string               $tab     Tab.
	 * @param array<string, mixed> $filters Filters and other arguments.
	 * @return string
	 */
	public static function link( $tab, array $filters = array() ) {
		return AdminUi::url( self::SLUG, array_merge( array( 'tab' => $tab ), $filters ) );
	}

	/**
	 * Loads a report.
	 *
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Parameters.
	 * @return array{report: mixed, total: int, pages: int, error: string}
	 */
	private static function load( $route, array $params ) {
		$answer = AdminUi::rest( 'GET', $route, AdminUi::clean( $params ) );
		return array(
			'report' => $answer['ok'] ? (array) $answer['data'] : null,
			'total'  => $answer['total'],
			'pages'  => $answer['pages'],
			'error'  => $answer['error'],
		);
	}

	/**
	 * Shrinkage dashboard data.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<string, mixed>
	 */
	private static function shrinkage( array $filters ) {
		$reasons = array_values(
			array_filter(
				(array) AdminUi::get( '/reasons', array( 'status' => 'all' ) ),
				function ( $reason ) {
					return ! empty( $reason['is_shrinkage'] );
				}
			)
		);
		return array_merge(
			self::load( '/reports/shrinkage', $filters ),
			array( 'reasons' => $reasons )
		);
	}

	/**
	 * Variance report data.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @param int                  $paged   Page.
	 * @return array<string, mixed>
	 */
	private static function variance( array $filters, $paged ) {
		$query   = self::varianceQuery( $filters );
		$history = AdminUi::intArg( 'history' );
		return array_merge(
			self::load(
				'/reports/variance',
				$query + array(
					'page'     => $paged,
					'per_page' => self::PER_PAGE,
				)
			),
			array(
				'query'    => $query,
				'reasons'  => (array) AdminUi::get( '/reasons' ),
				'problems' => (array) AdminUi::get( '/reports/variance/products', $query + array( 'per_page' => 10 ) ),
				'history'  => $history ? (array) AdminUi::get( '/reports/variance/products/' . $history ) : null,
			)
		);
	}

	/**
	 * Variance filters as the REST routes want them (dates as the start and
	 * end of the day, the count as a list).
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<string, mixed>
	 */
	public static function varianceQuery( array $filters ) {
		$query = $filters;
		if ( ! empty( $filters['after'] ) ) {
			$query['after'] = $filters['after'] . 'T00:00:00';
		}
		if ( ! empty( $filters['before'] ) ) {
			$query['before'] = $filters['before'] . 'T23:59:59';
		}
		if ( ! empty( $filters['count'] ) ) {
			$query['count'] = array_map( 'absint', explode( ',', (string) $filters['count'] ) );
		}
		$query['differences'] = ! empty( $filters['differences'] );
		if ( ! $query['differences'] ) {
			unset( $query['differences'] );
		}
		return $query;
	}

	/**
	 * Period report data.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @param int                  $paged   Page.
	 * @return array<string, mixed>
	 */
	private static function period( array $filters, $paged ) {
		$params = $filters;
		if ( ! empty( $params['all'] ) ) {
			$params['all'] = true;
		}
		return self::load(
			'/reports/period',
			$params + array(
				'page'     => $paged,
				'per_page' => self::PER_PAGE,
			)
		);
	}

	/**
	 * Valuation data.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @param int                  $paged   Page.
	 * @return array<string, mixed>
	 */
	private static function valuation( array $filters, $paged ) {
		$params = $filters;
		foreach ( array( 'gaps', 'zero' ) as $flag ) {
			if ( ! empty( $params[ $flag ] ) ) {
				$params[ $flag ] = true;
			}
		}
		return self::load(
			'/reports/valuation',
			$params + array(
				'page'     => $paged,
				'per_page' => self::PER_PAGE,
			)
		);
	}

	/**
	 * Period preset labels.
	 *
	 * @return array<string, string>
	 */
	public static function presetLabels() {
		return array(
			'this_month'   => __( 'This month', 'stock-audit-for-woocommerce' ),
			'last_month'   => __( 'Last month', 'stock-audit-for-woocommerce' ),
			'this_quarter' => __( 'This quarter', 'stock-audit-for-woocommerce' ),
			'last_quarter' => __( 'Last quarter', 'stock-audit-for-woocommerce' ),
			'this_year'    => __( 'This year', 'stock-audit-for-woocommerce' ),
			'last_year'    => __( 'Last year', 'stock-audit-for-woocommerce' ),
			'this_week'    => __( 'This week', 'stock-audit-for-woocommerce' ),
			'last_week'    => __( 'Last week', 'stock-audit-for-woocommerce' ),
			'today'        => __( 'Today', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * Class of a signed figure.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function signClass( $value ) {
		$value = (float) $value;
		if ( 0.0 === $value ) {
			return 'ext-sia-diff';
		}
		return 'ext-sia-diff ext-sia-diff--' . ( $value < 0 ? 'down' : 'up' );
	}
}

<?php
/**
 * REST: reports
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Utils\DateRange;
use EXT_SIA\Services\Reports\PeriodReport;
use EXT_SIA\Services\Reports\ShrinkageReport;
use EXT_SIA\Services\Reports\StockReportExport;
use EXT_SIA\Services\Reports\ValuationReport;
use EXT_SIA\Services\Reports\VarianceExport;
use EXT_SIA\Services\Reports\VarianceReport;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ReportsController
 *
 * GET /ext-sia/v1/reports/variance: totals, groups and one page of lines.
 * GET /ext-sia/v1/reports/variance/products: products ranked by how often their
 * count was wrong. GET /ext-sia/v1/reports/variance/products/{id}: one
 * product's count history. GET /ext-sia/v1/reports/period: opening, movements
 * and closing for a period. GET /ext-sia/v1/reports/valuation: stock and value
 * now or at the end of a past day. GET /ext-sia/v1/reports/shrinkage: loss by
 * reason, product, category, staff and location with ledger links.
 * Read-only, `ext_sia_view_ledger`.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class ReportsController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'reports';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		$permission = $this->allowAny( array( Capabilities::VIEW_LEDGER ) );

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/variance',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'variance' ),
					'permission_callback' => $permission,
					'args'                => array_merge(
						$this->filterArgs(),
						array(
							'orderby'  => array(
								'type'    => 'string',
								'enum'    => VarianceReport::ORDERS,
								'default' => 'value',
							),
							'page'     => array(
								'type'    => 'integer',
								'minimum' => 1,
								'default' => 1,
							),
							'per_page' => array(
								'type'    => 'integer',
								'minimum' => 1,
								'maximum' => 200,
								'default' => 50,
							),
						)
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/variance/products',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'products' ),
					'permission_callback' => $permission,
					'args'                => array_merge(
						$this->filterArgs(),
						array(
							'page'     => array(
								'type'    => 'integer',
								'minimum' => 1,
								'default' => 1,
							),
							'per_page' => array(
								'type'    => 'integer',
								'minimum' => 1,
								'maximum' => 200,
								'default' => 10,
							),
						)
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/variance/products/(?P<id>\d+)',
			array(
				'args' => array( 'id' => $this->idArg() ),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'history' ),
					'permission_callback' => $permission,
				),
			)
		);

		$stock_args = array(
			'category' => array( 'type' => 'integer' ),
			'location' => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
			),
			'page'     => array(
				'type'    => 'integer',
				'minimum' => 1,
				'default' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'minimum' => 1,
				'maximum' => 200,
				'default' => 50,
			),
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/period',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'period' ),
					'permission_callback' => $permission,
					'args'                => array_merge(
						$stock_args,
						array(
							'from'    => array(
								'type'    => 'string',
								'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
							),
							'to'      => array(
								'type'    => 'string',
								'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
							),
							'all'     => array(
								'type'    => 'boolean',
								'default' => false,
							),
							'orderby' => array(
								'type'    => 'string',
								'enum'    => PeriodReport::ORDERS,
								'default' => 'closing_value',
							),
						)
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/valuation',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'valuation' ),
					'permission_callback' => $permission,
					'args'                => array_merge(
						$stock_args,
						array(
							'date'    => array(
								'type'    => 'string',
								'pattern' => '^(\\d{4}-\\d{2}-\\d{2})?$',
							),
							'gaps'    => array(
								'type'    => 'boolean',
								'default' => false,
							),
							'zero'    => array(
								'type'    => 'boolean',
								'default' => false,
							),
							'orderby' => array(
								'type'    => 'string',
								'enum'    => ValuationReport::ORDERS,
								'default' => 'value',
							),
						)
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/shrinkage',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'shrinkage' ),
					'permission_callback' => $permission,
					'args'                => array(
						'from'     => array(
							'type'    => 'string',
							'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
						),
						'to'       => array(
							'type'    => 'string',
							'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
						),
						'category' => array( 'type' => 'integer' ),
						'reason'   => array( 'type' => 'integer' ),
						'location' => array(
							'type'    => 'string',
							'pattern' => '^(none|\\d+)?$',
						),
						'user'     => array(
							'type'    => 'string',
							'pattern' => '^(none|\\d+)?$',
						),
					),
				),
			)
		);
	}

	/**
	 * Shrinkage dashboard.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function shrinkage( $request ) {
		$input = $this->stockInput( $request, array( 'from', 'to', 'reason', 'user' ) );
		$data  = ShrinkageReport::run( $input );

		$data['presets'] = $this->presets();
		$data['exports'] = StockReportExport::urls(
			'shrinkage',
			array_merge(
				$input,
				array(
					'from' => $data['from'],
					'to'   => $data['to'],
				)
			)
		);
		return $this->respond( $data );
	}

	/**
	 * Period report: opening + movements = closing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function period( $request ) {
		$input  = $this->stockInput( $request, array( 'from', 'to', 'all', 'orderby' ) );
		$range  = StockReportExport::period( $input );
		$report = PeriodReport::run( $range['from'], $range['to'], StockReportExport::filters( $input ) );
		$page   = PeriodReport::page( $report, (int) $request['page'], (int) $request['per_page'], (string) $request['orderby'], ! $request['all'] );

		$response = $this->respond(
			array(
				'from'      => $range['from'],
				'to'        => $range['to'],
				'totals'    => $report['totals'],
				'movements' => PeriodReport::labels(),
				'presets'   => $this->presets(),
				'groups'    => $report['groups'],
				'rows'      => $page['items'],
				'exports'   => StockReportExport::urls( 'period', array_merge( $input, $range ) ),
			)
		);
		return $this->paged( $response, $page['total'], (int) $request['per_page'] );
	}

	/**
	 * Stock valuation, now or at the end of a past day.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function valuation( $request ) {
		$input  = $this->stockInput( $request, array( 'date', 'gaps', 'zero', 'orderby' ) );
		$report = ValuationReport::run( isset( $input['date'] ) ? (string) $input['date'] : '', StockReportExport::filters( $input ) );
		$page   = ValuationReport::page( $report, (int) $request['page'], (int) $request['per_page'], (string) $request['orderby'] );

		$response = $this->respond(
			array(
				'date'    => $report['date'],
				'live'    => $report['live'],
				'totals'  => $report['totals'],
				'groups'  => $report['groups'],
				'rows'    => $page['items'],
				'exports' => StockReportExport::urls( 'valuation', $input ),
			)
		);
		return $this->paged( $response, $page['total'], (int) $request['per_page'] );
	}

	/**
	 * Named periods with their dates.
	 *
	 * @return array<string, mixed> preset => from, to.
	 */
	private function presets() {
		$out = array();
		foreach ( DateRange::PRESETS as $preset ) {
			$out[ $preset ] = DateRange::preset( $preset );
		}
		return $out;
	}

	/**
	 * Input of the stock reports.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @param string[]         $keys    Report's own keys.
	 * @return array<string, mixed>
	 */
	private function stockInput( $request, array $keys ) {
		$out = array();
		foreach ( array_merge( array( 'category', 'location' ), $keys ) as $key ) {
			if ( null !== $request[ $key ] && '' !== $request[ $key ] ) {
				$out[ $key ] = $request[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Adds the paging headers.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param int               $total    Rows.
	 * @param int               $per_page Per page.
	 * @return \WP_REST_Response
	 */
	private function paged( $response, $total, $per_page ) {
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $total / max( 1, $per_page ) ) ) );
		return $response;
	}

	/**
	 * Variance report.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function variance( $request ) {
		$input   = $this->input( $request );
		$filters = VarianceReport::filters( $input );
		$lines   = VarianceReport::lines( $filters, (int) $request['page'], (int) $request['per_page'], (string) $request['orderby'] );
		$groups  = array();
		foreach ( VarianceReport::GROUPS as $by ) {
			$groups[ $by ] = VarianceReport::groups( $filters, $by, 'count' === $by ? 50 : 200 );
		}
		$response = $this->respond(
			array(
				'totals'  => VarianceReport::totals( $filters ),
				'groups'  => $groups,
				'lines'   => $lines['items'],
				'exports' => VarianceExport::urls( array_merge( $this->rawInput( $request ), array( 'orderby' => (string) $request['orderby'] ) ) ),
			)
		);
		$response->header( 'X-WP-Total', (string) $lines['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $lines['total'] / max( 1, (int) $request['per_page'] ) ) ) );
		return $response;
	}

	/**
	 * Products ranked by how often they were wrong.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function products( $request ) {
		$result   = VarianceReport::products( VarianceReport::filters( $this->input( $request ) ), (int) $request['page'], (int) $request['per_page'] );
		$response = $this->respond( $result['items'] );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		return $response;
	}

	/**
	 * One product's counts.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function history( $request ) {
		return $this->respond( VarianceReport::history( (int) $request['id'] ) );
	}

	/**
	 * Filter arguments shared by the variance routes. Dates are store time.
	 *
	 * @return array<string, mixed>
	 */
	private function filterArgs() {
		return array(
			'after'       => array(
				'type'   => 'string',
				'format' => 'date-time',
			),
			'before'      => array(
				'type'   => 'string',
				'format' => 'date-time',
			),
			'count'       => array(
				'type'  => 'array',
				'items' => array( 'type' => 'integer' ),
			),
			'category'    => array( 'type' => 'integer' ),
			'location'    => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_key',
			),
			'counter'     => array( 'type' => 'integer' ),
			'reason'      => array( 'type' => 'integer' ),
			'differences' => array(
				'type'    => 'boolean',
				'default' => false,
			),
		);
	}

	/**
	 * Filter input as received (for export links).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function rawInput( $request ) {
		$out = array();
		foreach ( array_keys( $this->filterArgs() ) as $key ) {
			if ( null !== $request[ $key ] ) {
				$out[ $key ] = $request[ $key ];
			}
		}
		return $out;
	}

	/**
	 * Filter input with dates turned to UTC.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function input( $request ) {
		$input = $this->rawInput( $request );
		foreach ( array( 'after', 'before' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$input[ $key ] = get_gmt_from_date( $input[ $key ] );
			}
		}
		return $input;
	}
}

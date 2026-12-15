<?php
/**
 * REST: adjustments and goods received
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Reasons\ReasonRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AdjustmentsController
 *
 * - GET  /ext-sia/v1/adjustments                list (status, kind, page, per_page)
 * - POST /ext-sia/v1/adjustments                create; applied now, in the background, or held for approval
 * - POST /ext-sia/v1/adjustments/preview        the change each line would make, totals, whether approval is needed
 * - GET  /ext-sia/v1/adjustments/{id}           one adjustment with its lines
 * - POST /ext-sia/v1/adjustments/{id}/approve   ext_sia_approve
 * - POST /ext-sia/v1/adjustments/{id}/reject    ext_sia_approve
 * - POST /ext-sia/v1/adjustments/{id}/undo      ext_sia_adjust_stock and ext_sia_approve
 *
 * Preview is a POST because an adjustment can list any number of products.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class AdjustmentsController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'adjustments';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		$adjust  = $this->allowAny( array( Capabilities::ADJUST_STOCK ) );
		$read    = $this->allowAny( array( Capabilities::ADJUST_STOCK, Capabilities::APPROVE ) );
		$approve = $this->allowAny( array( Capabilities::APPROVE ) );
		$body    = $this->bodyArgs();

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getItems' ),
					'permission_callback' => $read,
					'args'                => array(
						'status'   => array(
							'type'    => array( 'array', 'string' ),
							'default' => array(),
						),
						'kind'     => array(
							'type'    => 'string',
							'enum'    => array( '', 'adjustment', 'receipt' ),
							'default' => '',
						),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 20,
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createItem' ),
					'permission_callback' => $adjust,
					'args'                => $body,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/preview',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'preview' ),
					'permission_callback' => $adjust,
					'args'                => $body,
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>[\d]+)',
			array(
				'args' => array( 'id' => $this->idArg() ),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getItem' ),
					'permission_callback' => $read,
				),
			)
		);

		$actions = array(
			'approve' => $approve,
			'reject'  => $approve,
			'undo'    => function () {
				if ( current_user_can( Capabilities::ADJUST_STOCK ) && current_user_can( Capabilities::APPROVE ) ) {
					return true;
				}
				return new \WP_Error( 'ext_sia_rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'stock-audit-for-woocommerce' ), array( 'status' => rest_authorization_required_code() ) );
			},
		);
		foreach ( $actions as $action => $permission ) {
			register_rest_route(
				$this->namespace,
				'/' . $this->rest_base . '/(?P<id>[\d]+)/' . $action,
				array(
					'args' => array( 'id' => $this->idArg() ),
					array(
						'methods'             => \WP_REST_Server::CREATABLE,
						'callback'            => array( $this, $action ),
						'permission_callback' => $permission,
						'args'                => 'reject' === $action ? array(
							'note' => array(
								'type'              => 'string',
								'default'           => '',
								'sanitize_callback' => 'sanitize_textarea_field',
							),
						) : array(),
					),
				)
			);
		}
	}

	/**
	 * Arguments of create and preview.
	 *
	 * @return array<string, mixed>
	 */
	private function bodyArgs() {
		return array(
			'kind'      => array(
				'type'    => 'string',
				'enum'    => AdjustmentService::KINDS,
				'default' => 'adjustment',
			),
			'mode'      => array(
				'type'    => 'string',
				'enum'    => AdjustmentService::MODES,
				'default' => 'add',
			),
			'reason'    => array(
				'type'    => array( 'integer', 'string' ),
				'default' => '',
			),
			'note'      => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_textarea_field',
			),
			'supplier'  => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'reference' => array(
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'location'  => array(
				'type'    => 'integer',
				'minimum' => 0,
				'default' => 0,
			),
			'lines'     => array(
				'type'     => 'array',
				'required' => true,
				'items'    => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array(
							'type'    => 'integer',
							'minimum' => 1,
						),
						'code'       => array(
							'type'      => 'string',
							'maxLength' => 191,
						),
						'qty'        => array(
							'type'     => 'number',
							'required' => true,
						),
						'mode'       => array(
							'type' => 'string',
							'enum' => AdjustmentService::MODES,
						),
					),
				),
			),
		);
	}

	/**
	 * Input for the service from a request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function input( $request ) {
		return array(
			'kind'      => $request['kind'],
			'mode'      => $request['mode'],
			'reason'    => $request['reason'],
			'note'      => $request['note'],
			'supplier'  => $request['supplier'],
			'reference' => $request['reference'],
			'location'  => $request['location'],
			'lines'     => (array) $request['lines'],
		);
	}

	/**
	 * List.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function getItems( $request ) {
		$status   = $request['status'];
		$status   = is_array( $status ) ? $status : array_filter( explode( ',', (string) $status ) );
		$result   = AdjustmentService::query(
			array(
				'status'   => array_map( 'sanitize_key', $status ),
				'kind'     => $request['kind'],
				'page'     => $request['page'],
				'per_page' => $request['per_page'],
			)
		);
		$response = $this->respond( array_map( array( $this, 'present' ), $result['items'] ) );
		$response->header( 'X-WP-Total', (string) $result['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $result['total'] / $request['per_page'] ) ) );
		return $response;
	}

	/**
	 * One adjustment with lines.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function getItem( $request ) {
		$row = AdjustmentService::find( $request['id'] );
		if ( ! $row ) {
			return new \WP_Error( 'ext_sia_adjustment_not_found', __( 'Adjustment not found.', 'stock-audit-for-woocommerce' ), array( 'status' => 404 ) );
		}
		return $this->respond( $this->present( $row, true ) );
	}

	/**
	 * Preview.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview( $request ) {
		$plan = AdjustmentService::plan( $this->input( $request ), get_current_user_id() );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$plan['lines'] = array_map(
			function ( $line ) {
				return array_merge( $line, $this->productInfo( $line['product_id'] ) );
			},
			$plan['lines']
		);
		return $this->respond( $plan );
	}

	/**
	 * Create.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function createItem( $request ) {
		$row = AdjustmentService::create( $this->input( $request ), get_current_user_id() );
		return is_wp_error( $row ) ? $row : $this->respond( $this->present( $row, true ), 201 );
	}

	/**
	 * Approve.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function approve( $request ) {
		$row = AdjustmentService::approve( $request['id'], get_current_user_id() );
		return is_wp_error( $row ) ? $row : $this->respond( $this->present( $row, true ) );
	}

	/**
	 * Reject.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function reject( $request ) {
		$row = AdjustmentService::reject( $request['id'], get_current_user_id(), $request['note'] );
		return is_wp_error( $row ) ? $row : $this->respond( $this->present( $row, true ) );
	}

	/**
	 * Undo.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function undo( $request ) {
		$row = AdjustmentService::undo( $request['id'], get_current_user_id() );
		return is_wp_error( $row ) ? $row : $this->respond( $this->present( $row, true ) );
	}

	/**
	 * API shape of an adjustment.
	 *
	 * @param object $row        Adjustment.
	 * @param bool   $with_lines Include lines.
	 * @return array<string, mixed>
	 */
	public function present( $row, $with_lines = false ) {
		$reason = $row->reason_id ? ReasonRepository::find( (int) $row->reason_id ) : null;
		$out    = array(
			'id'          => (int) $row->id,
			'kind'        => (string) $row->kind,
			'status'      => (string) $row->status,
			'reason_id'   => $row->reason_id ? (int) $row->reason_id : null,
			'reason'      => $reason ? (string) $reason->label : '',
			'note'        => (string) $row->note,
			'supplier'    => (string) $row->supplier,
			'reference'   => (string) $row->reference,
			'source'      => AdjustmentService::source( $row ),
			'line_count'  => (int) $row->line_count,
			'qty_total'   => (float) $row->qty_total,
			'value_total' => null === $row->value_total ? null : (float) $row->value_total,
			'created_by'  => $this->userName( $row->created_by ),
			'approved_by' => $row->approved_by ? $this->userName( $row->approved_by ) : '',
			'undone_by'   => $row->undone_by ? $this->userName( $row->undone_by ) : '',
			'created_at'  => mysql_to_rfc3339( $row->created_at ),
			'applied_at'  => $row->applied_at ? mysql_to_rfc3339( $row->applied_at ) : null,
			'undone_at'   => $row->undone_at ? mysql_to_rfc3339( $row->undone_at ) : null,
			'event_id'    => $row->event_id ? (int) $row->event_id : null,
			'ledger_url'  => $row->event_id ? \EXT_SIA\Services\Ledger\Labels::ledgerUrl( array( 'event' => (int) $row->event_id ) ) : '',
			'labels_url'  => \EXT_SIA\Services\Labels\LabelSheet::url( 'adjustment', (int) $row->id, 'receipt' === $row->kind ? array( 'per_unit' => 1 ) : array() ),
		);
		if ( $with_lines ) {
			$out['lines'] = array();
			foreach ( AdjustmentService::lines( $row->id ) as $line ) {
				$info           = $this->productInfo( (int) $line->product_id );
				$planned        = 'pending' === $row->status && null !== $info['stock_quantity']
					? AdjustmentService::changeFor( $line->mode, (float) $line->qty, (float) $info['stock_quantity'] )
					: null;
				$out['lines'][] = array_merge(
					$info,
					array(
						'id'             => (int) $line->id,
						'mode'           => (string) $line->mode,
						'qty'            => (float) $line->qty,
						'qty_before'     => null === $line->qty_before ? null : (float) $line->qty_before,
						'qty_after'      => null === $line->qty_after ? null : (float) $line->qty_after,
						'planned_change' => $planned,
						'result'         => (string) $line->result,
						'ledger_id'      => $line->ledger_id ? (int) $line->ledger_id : null,
						'undo_ledger_id' => $line->undo_ledger_id ? (int) $line->undo_ledger_id : null,
					)
				);
			}
		}
		return $out;
	}

	/**
	 * Name, SKU and current stock of a product.
	 *
	 * @param int $product_id Product id.
	 * @return array<string, mixed>
	 */
	private function productInfo( $product_id ) {
		$product = wc_get_product( $product_id );
		return array(
			'product_id'     => (int) $product_id,
			'name'           => $product ? wp_strip_all_tags( $product->get_formatted_name() ) : '#' . $product_id,
			'sku'            => $product ? (string) $product->get_sku( 'edit' ) : '',
			'stock_quantity' => $product && $product->managing_stock() ? (float) $product->get_stock_quantity( 'edit' ) : null,
		);
	}

	/**
	 * Display name.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	private function userName( $user_id ) {
		$user = $user_id ? get_userdata( (int) $user_id ) : null;
		return $user ? $user->display_name : ( $user_id ? '#' . (int) $user_id : __( 'System', 'stock-audit-for-woocommerce' ) );
	}
}

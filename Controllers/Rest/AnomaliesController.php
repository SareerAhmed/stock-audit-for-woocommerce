<?php
/**
 * REST: anomalies
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Alerts\WebhookChannel;
use EXT_SIA\Services\Anomalies\AnomalyEngine;
use EXT_SIA\Services\Anomalies\AnomalyRecorder;
use EXT_SIA\Services\Anomalies\DirectDbCheck;
use EXT_SIA\Services\Ledger\Labels;
use EXT_SIA\Services\Reports\ProductInfo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AnomaliesController
 *
 * GET  /ext-sia/v1/anomalies                flags (status, rule, product), newest first
 * POST /ext-sia/v1/anomalies/{id}/review    mark reviewed with a note (`ext_sia_approve`)
 * POST /ext-sia/v1/tools/check-db           run the direct database check now (`ext_sia_manage_settings`)
 *
 * Reading needs `ext_sia_view_ledger`.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class AnomaliesController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'anomalies';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'items' ),
					'permission_callback' => $this->allowAny( array( Capabilities::VIEW_LEDGER ) ),
					'args'                => array(
						'status'   => array(
							'type'    => 'string',
							'enum'    => array( 'open', 'reviewed', 'all' ),
							'default' => 'open',
						),
						'rule'     => array(
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_key',
						),
						'product'  => array( 'type' => 'integer' ),
						'flag'     => array( 'type' => 'integer' ),
						'page'     => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 100,
							'default' => 50,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/review',
			array(
				'args' => array( 'id' => $this->idArg() ),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'review' ),
					'permission_callback' => $this->allowAny( array( Capabilities::APPROVE ) ),
					'args'                => array(
						'note' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_textarea_field',
							'validate_callback' => function ( $value ) {
								return is_string( $value ) && '' !== trim( $value );
							},
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/tools/check-db',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'checkDb' ),
					'permission_callback' => $this->allowAny( array( Capabilities::MANAGE_SETTINGS ) ),
				),
			)
		);
	}

	/**
	 * Flags.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function items( $request ) {
		if ( $request['flag'] ) {
			$row  = AnomalyRecorder::find( (int) $request['flag'] );
			$page = array(
				'items' => $row ? array( $row ) : array(),
				'total' => $row ? 1 : 0,
			);
		} else {
			$page = AnomalyRecorder::page(
				array(
					'status'  => 'all' === $request['status'] ? '' : (string) $request['status'],
					'rule'    => (string) $request['rule'],
					'product' => (int) $request['product'],
				),
				(int) $request['page'],
				(int) $request['per_page']
			);
		}

		$rules = array();
		foreach ( AnomalyEngine::rules() as $id => $class ) {
			$rules[] = array(
				'id'    => $id,
				'label' => $class::label(),
			);
		}
		$last = get_option( DirectDbCheck::LAST_RUN, array() );
		$data = array(
			'items'    => array_map( array( $this, 'present' ), $page['items'] ),
			'rules'    => $rules,
			'open'     => AnomalyRecorder::openCounts(),
			'db_check' => array(
				'last_run' => ! empty( $last['at'] ) ? mysql_to_rfc3339( $last['at'] ) : null,
				'found'    => isset( $last['found'] ) ? (int) $last['found'] : null,
			),
		);
		if ( current_user_can( Capabilities::MANAGE_SETTINGS ) ) {
			$data['webhook_secret'] = WebhookChannel::secret();
		}
		$response = $this->respond( $data );
		$response->header( 'X-WP-Total', (string) $page['total'] );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $page['total'] / max( 1, (int) $request['per_page'] ) ) ) );
		return $response;
	}

	/**
	 * Marks a flag reviewed.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function review( $request ) {
		$row = AnomalyRecorder::review( (int) $request['id'], get_current_user_id(), (string) $request['note'] );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		return $this->respond( $this->present( $row ) );
	}

	/**
	 * Runs the direct database check now.
	 *
	 * @return \WP_REST_Response
	 */
	public function checkDb() {
		return $this->respond( array( 'found' => DirectDbCheck::run() ) );
	}

	/**
	 * A flag for the API.
	 *
	 * @param object $row Flag.
	 * @return array<string, mixed>
	 */
	public function present( $row ) {
		$ids      = AnomalyRecorder::ledgerIds( $row );
		$reviewer = $row->reviewed_by ? get_userdata( (int) $row->reviewed_by ) : null;
		$product  = $row->product_id ? ProductInfo::details( (int) $row->product_id ) : null;
		return array(
			'id'          => (int) $row->id,
			'rule'        => (string) $row->rule,
			'title'       => AnomalyEngine::label( $row->rule ),
			'text'        => AnomalyEngine::describe( $row ),
			'severity'    => (string) $row->severity,
			'status'      => (string) $row->status,
			'product'     => $product,
			'ledger_ids'  => $ids,
			'ledger_url'  => $ids ? Labels::ledgerUrl( array( 'line' => $ids ) ) : '',
			'details'     => AnomalyRecorder::details( $row ),
			'created_at'  => mysql_to_rfc3339( $row->created_at ),
			'reviewed_by' => $reviewer ? $reviewer->display_name : null,
			'review_note' => null === $row->review_note ? null : (string) $row->review_note,
			'reviewed_at' => $row->reviewed_at ? mysql_to_rfc3339( $row->reviewed_at ) : null,
			'alerted_at'  => $row->alerted_at ? mysql_to_rfc3339( $row->alerted_at ) : null,
		);
	}
}

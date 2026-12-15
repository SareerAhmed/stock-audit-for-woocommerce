<?php
/**
 * REST: scheduled reports
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Export\ExportBuilder;
use EXT_SIA\Services\Export\ScheduledReports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SchedulesController
 *
 * GET    /ext-sia/v1/schedules             every scheduled report
 * POST   /ext-sia/v1/schedules             add one
 * DELETE /ext-sia/v1/schedules/{id}        remove one
 * POST   /ext-sia/v1/schedules/{id}/send   send it now
 *
 * All need `ext_sia_manage_settings`.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class SchedulesController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'schedules';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		$permission = $this->allowAny( array( Capabilities::MANAGE_SETTINGS ) );
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'items' ),
					'permission_callback' => $permission,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createItem' ),
					'permission_callback' => $permission,
					'args'                => array(
						'report'     => array(
							'type'     => 'string',
							'enum'     => ExportBuilder::REPORTS,
							'required' => true,
						),
						'format'     => array(
							'type'    => 'string',
							'enum'    => ExportBuilder::FORMATS,
							'default' => 'csv',
						),
						'frequency'  => array(
							'type'    => 'string',
							'enum'    => array_keys( ScheduledReports::FREQUENCIES ),
							'default' => 'monthly',
						),
						'filters'    => array(
							'type'    => 'object',
							'default' => array(),
						),
						'recipients' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				'args' => array( 'id' => $this->idArg() ),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'deleteItem' ),
					'permission_callback' => $permission,
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/send',
			array(
				'args' => array( 'id' => $this->idArg() ),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'sendItem' ),
					'permission_callback' => $permission,
				),
			)
		);
	}

	/**
	 * Every schedule.
	 *
	 * @return \WP_REST_Response
	 */
	public function items() {
		return $this->respond( array_map( array( ScheduledReports::class, 'present' ), ScheduledReports::all() ) );
	}

	/**
	 * Adds one.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function createItem( $request ) {
		$row = ScheduledReports::create( $request->get_params(), get_current_user_id() );
		return is_wp_error( $row ) ? $row : $this->respond( ScheduledReports::present( $row ), 201 );
	}

	/**
	 * Removes one.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function deleteItem( $request ) {
		if ( ! ScheduledReports::delete( (int) $request['id'] ) ) {
			return new \WP_Error( 'ext_sia_schedule_not_found', __( 'Schedule not found.', 'stock-audit-for-woocommerce' ), array( 'status' => 404 ) );
		}
		return $this->respond( array( 'deleted' => true ) );
	}

	/**
	 * Sends one now.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function sendItem( $request ) {
		$result = ScheduledReports::send( (int) $request['id'] );
		return is_wp_error( $result ) ? $result : $this->respond( ScheduledReports::present( ScheduledReports::find( (int) $request['id'] ) ) );
	}
}

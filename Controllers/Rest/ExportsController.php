<?php
/**
 * REST: exports
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Export\ExportBuilder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ExportsController
 *
 * POST /ext-sia/v1/exports        queue an export (report, format, filters)
 * GET  /ext-sia/v1/exports        the current user's recent exports
 * GET  /ext-sia/v1/exports/{id}   one export; while the page waits on it, a
 *                             queued step is built here too (the step is
 *                             claimed atomically, see ExportBuilder)
 *
 * All need `ext_sia_view_ledger`; an export belongs to its creator (people who
 * manage settings may see all).
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class ExportsController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'exports';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		$permission = $this->allowAny( array( Capabilities::VIEW_LEDGER ) );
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
						'report'  => array(
							'type'     => 'string',
							'enum'     => ExportBuilder::REPORTS,
							'required' => true,
						),
						'format'  => array(
							'type'     => 'string',
							'enum'     => ExportBuilder::FORMATS,
							'required' => true,
						),
						'filters' => array(
							'type'    => 'object',
							'default' => array(),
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
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'item' ),
					'permission_callback' => $permission,
				),
			)
		);
	}

	/**
	 * Recent exports.
	 *
	 * @return \WP_REST_Response
	 */
	public function items() {
		return $this->respond( array_map( array( ExportBuilder::class, 'present' ), ExportBuilder::recent( get_current_user_id() ) ) );
	}

	/**
	 * Queues an export.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function createItem( $request ) {
		$row = ExportBuilder::create( (string) $request['report'], (string) $request['format'], (array) $request['filters'], get_current_user_id() );
		return is_wp_error( $row ) ? $row : $this->respond( ExportBuilder::present( $row ), 202 );
	}

	/**
	 * One export (builds a waiting step when asked about it).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function item( $request ) {
		$row = ExportBuilder::find( (int) $request['id'] );
		if ( ! $row || ! ExportBuilder::canSee( $row ) ) {
			return new \WP_Error( 'ext_sia_export_not_found', __( 'Export not found.', 'stock-audit-for-woocommerce' ), array( 'status' => 404 ) );
		}
		if ( 'queued' === $row->status ) {
			ExportBuilder::step( (int) $row->id );
			$row = ExportBuilder::find( (int) $row->id );
		}
		return $this->respond( ExportBuilder::present( $row ) );
	}
}

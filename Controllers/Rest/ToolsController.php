<?php
/**
 * REST: tools
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\History\HistoryRebuilder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ToolsController
 *
 * GET  /ext-sia/v1/tools/rebuild-history   progress of the history rebuild
 * POST /ext-sia/v1/tools/rebuild-history   start it (months)
 *
 * Both need `ext_sia_manage_settings`. (`POST /tools/check-db` lives in
 * AnomaliesController.)
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class ToolsController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'tools';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/rebuild-history',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'progress' ),
					'permission_callback' => $this->allowAny( array( Capabilities::MANAGE_SETTINGS ) ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'start' ),
					'permission_callback' => $this->allowAny( array( Capabilities::MANAGE_SETTINGS ) ),
					'args'                => array(
						'months' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 120,
						),
					),
				),
			)
		);
	}

	/**
	 * Progress.
	 *
	 * @return \WP_REST_Response
	 */
	public function progress() {
		return $this->respond( $this->present( HistoryRebuilder::progress() ) );
	}

	/**
	 * Starts a rebuild in the background.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function start( $request ) {
		$progress = HistoryRebuilder::start( $request['months'] ? (int) $request['months'] : HistoryRebuilder::months() );
		return is_wp_error( $progress ) ? $progress : $this->respond( $this->present( $progress ), 202 );
	}

	/**
	 * Progress for the API (dates as RFC 3339).
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @return array<string, mixed>
	 */
	private function present( array $progress ) {
		foreach ( array( 'since', 'cutoff', 'started_at', 'finished_at' ) as $key ) {
			$progress[ $key ] = empty( $progress[ $key ] ) ? null : mysql_to_rfc3339( $progress[ $key ] );
		}
		foreach ( array( 'months', 'total', 'done', 'lines', 'products' ) as $key ) {
			$progress[ $key ] = (int) $progress[ $key ];
		}
		return $progress;
	}
}

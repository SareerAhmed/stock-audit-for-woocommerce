<?php
/**
 * REST: saved ledger views
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Ledger\SavedViews;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SavedViewsController
 *
 * GET / POST /ext-sia/v1/saved-views and DELETE /ext-sia/v1/saved-views/{id}, always
 * for the current user only.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class SavedViewsController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'saved-views';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		$allow = $this->allowAny( array( Capabilities::VIEW_LEDGER ) );

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getItems' ),
					'permission_callback' => $allow,
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createItem' ),
					'permission_callback' => $allow,
					'args'                => array(
						'name'    => array(
							'type'     => 'string',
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
			'/' . $this->rest_base . '/(?P<id>[a-f0-9]{1,32})',
			array(
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'deleteItem' ),
					'permission_callback' => $allow,
				),
			)
		);
	}

	/**
	 * The current user's views.
	 *
	 * @return \WP_REST_Response
	 */
	public function getItems() {
		return $this->respond( SavedViews::all( get_current_user_id() ) );
	}

	/**
	 * Saves a view.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function createItem( $request ) {
		$filters = $request['filters'];
		return $this->respond( SavedViews::save( get_current_user_id(), (string) $request['name'], is_array( $filters ) ? $filters : array() ), 201 );
	}

	/**
	 * Deletes a view.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function deleteItem( $request ) {
		if ( ! SavedViews::delete( get_current_user_id(), (string) $request['id'] ) ) {
			return new \WP_Error( 'ext_sia_view_not_found', __( 'Saved view not found.', 'stock-audit-for-woocommerce' ), array( 'status' => 404 ) );
		}
		return $this->respond( array( 'deleted' => true ) );
	}
}

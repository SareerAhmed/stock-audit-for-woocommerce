<?php
/**
 * Reasons REST controller
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Reasons\ReasonRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * `ext-sia/v1/reasons` (SPEC 7.2, 11.6).
 *
 * GET    /reasons          list (status=active|archived|all)
 * POST   /reasons          create
 * GET    /reasons/{id}     one reason
 * PATCH  /reasons/{id}     update, or archive with status=archived
 * DELETE /reasons/{id}     delete a reason that was never used (409 otherwise)
 *
 * Reading needs view ledger, adjust stock or count stock; changing needs
 * manage settings.
 *
 * @package EXT_SIA\Controllers\Rest
 * @since 1.0.0
 */
class ReasonsController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'reasons';

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		$read  = $this->allowAny( array( Capabilities::VIEW_LEDGER, Capabilities::ADJUST_STOCK, Capabilities::COUNT_STOCK ) );
		$write = $this->allowAny( array( Capabilities::MANAGE_SETTINGS ) );

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getItems' ),
					'permission_callback' => $read,
					'args'                => array(
						'status' => array(
							'type'    => 'string',
							'enum'    => array( 'active', 'archived', 'all' ),
							'default' => 'active',
						),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'createItem' ),
					'permission_callback' => $write,
					'args'                => $this->fieldArgs( true ),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				'args'   => array( 'id' => $this->idArg() ),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getItem' ),
					'permission_callback' => $read,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'updateItem' ),
					'permission_callback' => $write,
					'args'                => array_merge(
						$this->fieldArgs( false ),
						array(
							'status' => array(
								'type' => 'string',
								'enum' => ReasonRepository::STATUSES,
							),
						)
					),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'deleteItem' ),
					'permission_callback' => $write,
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Lists reasons.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function getItems( $request ) {
		$status = 'all' === $request['status'] ? null : $request['status'];
		return $this->respond( array_map( array( ReasonRepository::class, 'toArray' ), ReasonRepository::all( $status ) ) );
	}

	/**
	 * One reason.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function getItem( $request ) {
		$row = ReasonRepository::find( $request['id'] );
		if ( ! $row ) {
			return new \WP_Error( 'ext_sia_reason_not_found', __( 'Reason not found.', 'stock-audit-for-woocommerce' ), array( 'status' => 404 ) );
		}
		return $this->respond( ReasonRepository::toArray( $row ) );
	}

	/**
	 * Creates a reason.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function createItem( $request ) {
		$id = ReasonRepository::create( $this->fields( $request ) );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		return $this->respond( ReasonRepository::toArray( ReasonRepository::find( $id ) ), 201 );
	}

	/**
	 * Updates or archives a reason.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function updateItem( $request ) {
		$data = $this->fields( $request );
		if ( null !== $request['status'] ) {
			$data['status'] = $request['status'];
		}
		$result = ReasonRepository::update( $request['id'], $data );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->respond( ReasonRepository::toArray( ReasonRepository::find( $request['id'] ) ) );
	}

	/**
	 * Deletes an unused reason.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function deleteItem( $request ) {
		$result = ReasonRepository::delete( $request['id'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return $this->respond(
			array(
				'deleted' => true,
				'id'      => (int) $request['id'],
			)
		);
	}

	/**
	 * Reason schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'ext_sia_reason',
			'type'       => 'object',
			'properties' => array(
				'id'             => array(
					'type'     => 'integer',
					'readonly' => true,
				),
				'label'          => array( 'type' => 'string' ),
				'slug'           => array( 'type' => 'string' ),
				'direction'      => array(
					'type' => 'string',
					'enum' => ReasonRepository::DIRECTIONS,
				),
				'is_shrinkage'   => array( 'type' => 'boolean' ),
				'note_required'  => array( 'type' => 'boolean' ),
				'photo_required' => array( 'type' => 'boolean' ),
				'sort'           => array( 'type' => 'integer' ),
				'status'         => array(
					'type' => 'string',
					'enum' => ReasonRepository::STATUSES,
				),
			),
		);
	}

	/**
	 * Arguments for create and update.
	 *
	 * @param bool $creating Whether the label is required.
	 * @return array<string, mixed>
	 */
	private function fieldArgs( $creating ) {
		return array(
			'label'          => array(
				'type'              => 'string',
				'required'          => $creating,
				'sanitize_callback' => 'sanitize_text_field',
			),
			'slug'           => array(
				'type'              => 'string',
				'sanitize_callback' => 'sanitize_title',
			),
			'direction'      => array(
				'type' => 'string',
				'enum' => ReasonRepository::DIRECTIONS,
			),
			'is_shrinkage'   => array( 'type' => 'boolean' ),
			'note_required'  => array( 'type' => 'boolean' ),
			'photo_required' => array( 'type' => 'boolean' ),
			'sort'           => array( 'type' => 'integer' ),
		);
	}

	/**
	 * Fields sent with the request.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array<string, mixed>
	 */
	private function fields( $request ) {
		$data = array();
		foreach ( array( 'label', 'slug', 'direction', 'is_shrinkage', 'note_required', 'photo_required', 'sort' ) as $key ) {
			if ( null !== $request[ $key ] ) {
				$data[ $key ] = $request[ $key ];
			}
		}
		return $data;
	}
}

<?php
/**
 * REST: locations and transfers
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Adjustments\StockChanger;
use EXT_SIA\Services\Adjustments\TransferService;
use EXT_SIA\Services\Locations\LocationRepository;
use EXT_SIA\Services\Locations\OwnLocations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LocationsController
 *
 * GET    /ext-sia/v1/locations         all locations (own and Extendons); with
 *                                   ?product=, only that product's locations and
 *                                   its stock at each (id 0 = default location)
 * POST   /ext-sia/v1/locations         add an own location (name)
 * PUT    /ext-sia/v1/locations/{id}    rename an own location
 * DELETE /ext-sia/v1/locations/{id}    delete an own location that holds no stock
 * POST   /ext-sia/v1/transfers         move stock between two locations
 *
 * Reading needs `ext_sia_view_ledger`, `ext_sia_adjust_stock` or `ext_sia_count_stock`;
 * transfers need `ext_sia_adjust_stock`; adding, renaming and deleting
 * locations need `ext_sia_manage_settings`.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class LocationsController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'locations';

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
					'permission_callback' => $this->allowAny( array( Capabilities::VIEW_LEDGER, Capabilities::ADJUST_STOCK, Capabilities::COUNT_STOCK ) ),
					'args'                => array(
						'product' => array( 'type' => 'integer' ),
					),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create' ),
					'permission_callback' => $this->allowAny( array( Capabilities::MANAGE_SETTINGS ) ),
					'args'                => array( 'name' => $this->nameArg() ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)',
			array(
				array(
					'methods'             => 'PUT, PATCH, POST',
					'callback'            => array( $this, 'rename' ),
					'permission_callback' => $this->allowAny( array( Capabilities::MANAGE_SETTINGS ) ),
					'args'                => array( 'name' => $this->nameArg() ),
				),
				array(
					'methods'             => \WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete' ),
					'permission_callback' => $this->allowAny( array( Capabilities::MANAGE_SETTINGS ) ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/transfers',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'transfer' ),
					'permission_callback' => $this->allowAny( array( Capabilities::ADJUST_STOCK ) ),
					'args'                => array(
						'product_id' => array(
							'type'     => 'integer',
							'required' => true,
						),
						'from'       => array(
							'type'     => 'integer',
							'required' => true,
						),
						'to'         => array(
							'type'     => 'integer',
							'required' => true,
						),
						'qty'        => array(
							'type'     => 'number',
							'required' => true,
						),
						'note'       => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_textarea_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Locations (and a product's stock at each).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function items( $request ) {
		$product = (int) $request['product'];
		if ( ! $product ) {
			return $this->respond( StockChanger::locations() );
		}
		$allowed = StockChanger::locationsFor( $product );
		$out     = array();
		if ( OwnLocations::active() && OwnLocations::handles( $product ) ) {
			$out[] = array(
				'id'    => 0,
				'name'  => OwnLocations::defaultName(),
				'stock' => OwnLocations::defaultStock( $product ),
			);
		}
		foreach ( StockChanger::locations() as $location ) {
			if ( in_array( (int) $location['id'], $allowed, true ) ) {
				$location['stock'] = StockChanger::stockAt( $product, (int) $location['id'] );
				$out[]             = $location;
			}
		}
		return $this->respond( $out );
	}

	/**
	 * Adds an own location.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( $request ) {
		return $this->respond( LocationRepository::create( (string) $request['name'] ), 201 );
	}

	/**
	 * Renames an own location.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rename( $request ) {
		return $this->respond( LocationRepository::rename( (int) $request['id'], (string) $request['name'] ) );
	}

	/**
	 * Deletes an own location that holds no stock.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete( $request ) {
		return $this->respond( LocationRepository::delete( (int) $request['id'] ) );
	}

	/**
	 * The name argument.
	 *
	 * @return array<string, mixed>
	 */
	private function nameArg() {
		return array(
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'sanitize_text_field',
		);
	}

	/**
	 * A transfer.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function transfer( $request ) {
		$result = TransferService::transfer( (int) $request['product_id'], (int) $request['from'], (int) $request['to'], (float) $request['qty'], (string) $request['note'], get_current_user_id() );
		return is_wp_error( $result ) ? $result : $this->respond( $result, 201 );
	}
}

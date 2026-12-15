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

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LocationsController
 *
 * GET  /ext-sia/v1/locations            locations from an integration (empty without one);
 *                                   with ?product=, that product's stock at each
 * POST /ext-sia/v1/transfers            move stock between two locations
 *
 * Reading needs `ext_sia_view_ledger`, `ext_sia_adjust_stock` or `ext_sia_count_stock`;
 * transfers need `ext_sia_adjust_stock`.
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
		$out     = array();
		foreach ( StockChanger::locations() as $location ) {
			if ( $product ) {
				$location['stock'] = StockChanger::stockAt( $product, (int) $location['id'] );
			}
			$out[] = $location;
		}
		return $this->respond( $out );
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

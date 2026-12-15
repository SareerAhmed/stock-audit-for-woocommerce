<?php
/**
 * REST: price and cost history
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Cost\CostResolver;
use EXT_SIA\Services\Cost\PriceHistoryRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PriceHistoryController
 *
 * GET /ext-sia/v1/products/{id}/price-history: regular, sale, sale dates and cost
 * changes of a product (and, optionally, its variations), newest first
 * (SPEC 7.7). Read-only: history rows are never edited.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class PriceHistoryController extends BaseRestController {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'products';

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public function registerRoutes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<id>\d+)/price-history',
			array(
				'args'   => array( 'id' => $this->idArg() ),
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'getItems' ),
					'permission_callback' => $this->allowAny( array( Capabilities::VIEW_LEDGER ) ),
					'args'                => array(
						'field'              => array(
							'type'  => 'array',
							'items' => array(
								'type' => 'string',
								'enum' => PriceHistoryRepository::FIELDS,
							),
						),
						'include_variations' => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'after'              => array(
							'type'   => 'string',
							'format' => 'date-time',
						),
						'before'             => array(
							'type'   => 'string',
							'format' => 'date-time',
						),
						'per_page'           => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 500,
							'default' => 100,
						),
						'page'               => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * History rows.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function getItems( $request ) {
		$product = wc_get_product( (int) $request['id'] );
		if ( ! $product ) {
			return new \WP_Error( 'ext_sia_product_not_found', __( 'Product not found.', 'stock-audit-for-woocommerce' ), array( 'status' => 404 ) );
		}

		$ids = array( $product->get_id() );
		if ( $request['include_variations'] ) {
			$ids = array_merge( $ids, $product->get_children() );
		}

		$per_page = (int) $request['per_page'];
		$args     = array(
			'limit'  => $per_page,
			'offset' => ( (int) $request['page'] - 1 ) * $per_page,
		);
		if ( ! empty( $request['field'] ) ) {
			$args['field'] = (array) $request['field'];
		}
		foreach ( array( 'after', 'before' ) as $key ) {
			if ( ! empty( $request[ $key ] ) ) {
				$args[ $key ] = get_gmt_from_date( $request[ $key ] );
			}
		}

		$rows     = PriceHistoryRepository::forProducts( $ids, $args );
		$response = $this->respond( array_map( array( PriceHistoryRepository::class, 'toArray' ), $rows ) );
		$response->header( 'X-EXT-SIA-Cost-Source', CostResolver::source() );
		return $response;
	}

	/**
	 * Item schema.
	 *
	 * @return array<string, mixed>
	 */
	public function get_item_schema() {
		if ( $this->schema ) {
			return $this->add_additional_fields_schema( $this->schema );
		}
		$this->schema = array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'ext_sia_price_history',
			'type'       => 'object',
			'properties' => array(
				'id'         => array( 'type' => 'integer' ),
				'product_id' => array( 'type' => 'integer' ),
				'field'      => array(
					'type' => 'string',
					'enum' => PriceHistoryRepository::FIELDS,
				),
				'old_value'  => array( 'type' => array( 'string', 'null' ) ),
				'new_value'  => array( 'type' => array( 'string', 'null' ) ),
				'user_id'    => array( 'type' => 'integer' ),
				'source'     => array( 'type' => 'string' ),
				'created_at' => array(
					'type'   => 'string',
					'format' => 'date-time',
				),
			),
		);
		return $this->add_additional_fields_schema( $this->schema );
	}
}

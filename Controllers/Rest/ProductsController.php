<?php
/**
 * REST: product lookup for the admin screens
 *
 * @package EXT_SIA\Controllers\Rest
 */

namespace EXT_SIA\Controllers\Rest;

use EXT_SIA\Core\BaseRestController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\Adjustments\AdjustmentService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ProductsController
 *
 * GET /ext-sia/v1/products/search?search=… (name or SKU, variations included) and
 * ?include=1,2 (labels for ids already in a filter). Lets users with only the
 * plugin's capabilities pick products without WooCommerce's REST permissions.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Rest
 * @since 1.0.0
 */
class ProductsController extends BaseRestController {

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
			'/' . $this->rest_base . '/search',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search' ),
					'permission_callback' => $this->allowAny( array( Capabilities::VIEW_LEDGER, Capabilities::ADJUST_STOCK, Capabilities::COUNT_STOCK ) ),
					'args'                => array(
						'search'  => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'include' => array(
							'type'    => array( 'array', 'string' ),
							'default' => array(),
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/lookup',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'lookup' ),
					'permission_callback' => $this->allowAny( array( Capabilities::ADJUST_STOCK, Capabilities::COUNT_STOCK ) ),
					'args'                => array(
						'code' => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}

	/**
	 * Finds one product by a scanned or typed code: SKU first, then the
	 * GTIN/UPC/EAN/ISBN field (VERIFY-NOTES M6).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function lookup( $request ) {
		$code    = trim( (string) $request['code'] );
		$id      = AdjustmentService::findByCode( $code );
		$product = $id ? wc_get_product( $id ) : null;
		if ( ! $product ) {
			/* translators: %s: scanned code */
			return new \WP_Error( 'ext_sia_code_not_found', sprintf( __( 'No product has the code "%s".', 'stock-audit-for-woocommerce' ), $code ), array( 'status' => 404 ) );
		}
		return $this->respond( $this->row( $product ) );
	}

	/**
	 * Matching products (at most 20).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function search( $request ) {
		$include = $request['include'];
		$include = array_slice( array_filter( array_map( 'absint', is_array( $include ) ? $include : explode( ',', (string) $include ) ) ), 0, 100 );

		if ( $include ) {
			$ids = $include;
		} else {
			$term = trim( (string) $request['search'] );
			if ( strlen( $term ) < 2 ) {
				return $this->respond( array() );
			}
			/**
			 * WC_Data_Store passes calls through to the product data store, which has search_products().
			 *
			 * @var \WC_Product_Data_Store_CPT $store
			 */
			$store = \WC_Data_Store::load( 'product' );
			$ids   = $store->search_products( $term, '', true, false, 20 );
		}

		$out = array();
		foreach ( array_filter( array_map( 'absint', (array) $ids ) ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$out[] = $this->row( $product );
		}
		return $this->respond( $out );
	}

	/**
	 * API shape of a product. Stock is left out for users who may only
	 * count, so a blind count cannot be read through product search
	 * (SPEC 7.3 acceptance).
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, mixed>
	 */
	private function row( $product ) {
		$row = array(
			'id'             => $product->get_id(),
			'name'           => wp_strip_all_tags( $product->get_formatted_name() ),
			'sku'            => (string) $product->get_sku( 'edit' ),
			'type'           => $product->get_type(),
			'parent_id'      => $product->get_parent_id(),
			'manage_stock'   => $product->managing_stock(),
			'stock_quantity' => $product->managing_stock() ? (float) $product->get_stock_quantity( 'edit' ) : null,
		);
		if ( ! self::maySeeStock() ) {
			unset( $row['stock_quantity'] );
		}
		return $row;
	}

	/**
	 * Whether the current user may see stock quantities.
	 *
	 * @return bool
	 */
	public static function maySeeStock() {
		foreach ( array( Capabilities::VIEW_LEDGER, Capabilities::ADJUST_STOCK, Capabilities::APPROVE ) as $cap ) {
			if ( current_user_can( $cap ) ) {
				return true;
			}
		}
		return false;
	}
}

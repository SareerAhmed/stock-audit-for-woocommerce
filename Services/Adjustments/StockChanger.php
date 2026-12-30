<?php
/**
 * One place where Stock Audit changes stock
 *
 * @package EXT_SIA\Services\Adjustments
 */

namespace EXT_SIA\Services\Adjustments;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class StockChanger
 *
 * Adjustments, counts, undos, corrections and transfers change stock here
 * (always inside AdjustmentService::changeStock(), which sets the ledger
 * context). By default through WooCommerce's wc_update_product_stock();
 * an integration that keeps stock per location (Multi Locations) takes
 * over with `ext_sia_stock_change` for the products it manages, so its
 * location figures and WooCommerce's total stay in step.
 *
 * @package EXT_SIA
 * @subpackage Services\Adjustments
 * @since 1.0.0
 */
class StockChanger {

	/**
	 * Changes a product's stock.
	 *
	 * @param \WC_Product $product     Product (the stock owner).
	 * @param string      $operation   set, increase or decrease.
	 * @param float       $qty         Quantity (positive; the target for set).
	 * @param int|null    $location_id Location (integrations), null = default.
	 * @return mixed New stock, or what the integration returned.
	 */
	public static function change( $product, $operation, $qty, $location_id = null ) {
		/**
		 * Lets an integration make the change instead (return non-null).
		 *
		 * @since 1.0.0
		 * @param mixed       $result      Null to let WooCommerce do it.
		 * @param \WC_Product $product     Product.
		 * @param string      $operation   set, increase or decrease.
		 * @param float       $qty         Quantity.
		 * @param int|null    $location_id Location.
		 */
		$result = apply_filters( 'ext_sia_stock_change', null, $product, $operation, (float) $qty, $location_id ? (int) $location_id : null );
		if ( null !== $result ) {
			return $result;
		}
		return wc_update_product_stock( $product, (float) $qty, $operation ); // @phpstan-ignore argument.type (WooCommerce documents int, but passes the value to wc_stock_amount(), which keeps decimal stock where the store allows it; verified in WooCommerce 11.3.2.)
	}

	/**
	 * Stock of a product at a location (integrations), else its stock.
	 *
	 * @param int      $product_id  Product.
	 * @param int|null $location_id Location.
	 * @return float
	 */
	public static function stockAt( $product_id, $location_id ) {
		/**
		 * Stock of a product at a location; null when not known.
		 *
		 * @since 1.0.0
		 * @param float|null $qty         Quantity.
		 * @param int        $product_id  Product.
		 * @param int|null   $location_id Location.
		 */
		$qty = apply_filters( 'ext_sia_location_stock', null, (int) $product_id, $location_id ? (int) $location_id : null );
		if ( null !== $qty ) {
			return (float) $qty;
		}
		return \EXT_SIA\Services\Counts\CountSession::liveStock( (int) $product_id );
	}

	/**
	 * Locations from integrations.
	 *
	 * @return array<int, array<string, mixed>> id, name.
	 */
	public static function locations() {
		/**
		 * Stock locations (id, name). Empty when no integration provides them.
		 *
		 * @since 1.0.0
		 * @param array<int, array<string, mixed>> $locations Locations.
		 */
		return array_values( (array) apply_filters( 'ext_sia_locations', array() ) );
	}

	/**
	 * Locations a product may use (adjustments, counts and transfers refuse
	 * others). Empty when it keeps no stock by location.
	 *
	 * @param int $product_id Product (stock owner).
	 * @return int[] Location ids.
	 */
	public static function locationsFor( $product_id ) {
		/**
		 * Location ids a product may use.
		 *
		 * @since 1.0.0
		 * @param int[] $ids        Location ids.
		 * @param int   $product_id Product.
		 */
		return array_values( array_unique( array_map( 'intval', (array) apply_filters( 'ext_sia_product_locations', array(), (int) $product_id ) ) ) );
	}
}

<?php
/**
 * Price and cost snapshot for a ledger line
 *
 * @package EXT_SIA\Services\Cost
 */

namespace EXT_SIA\Services\Cost;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PriceSnapshot
 *
 * The unit cost and unit price stored on every ledger line at write time, so
 * past reports never change when the cost or price changes later (SPEC 11.4).
 *
 * @package EXT_SIA
 * @subpackage Services\Cost
 * @since 1.0.0
 */
class PriceSnapshot {

	/**
	 * Unit cost and unit price of a product now; a key is left out when
	 * there is no value (the column stays NULL).
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, mixed>
	 */
	public static function forProduct( $product ) {
		$snapshot = array();
		if ( ! $product instanceof \WC_Product ) {
			return $snapshot;
		}

		$cost = CostResolver::unitCost( $product );
		if ( null !== $cost ) {
			$snapshot['unit_cost'] = $cost;
		}

		$price = $product->get_price( 'edit' );
		if ( '' !== $price && null !== $price && is_numeric( $price ) ) {
			$snapshot['unit_price'] = (float) $price;
		}

		return $snapshot;
	}
}

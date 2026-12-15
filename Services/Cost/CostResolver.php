<?php
/**
 * Cost source
 *
 * @package EXT_SIA\Services\Cost
 */

namespace EXT_SIA\Services\Cost;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CostResolver
 *
 * Where a product's unit cost comes from (SPEC 7.6, 11.4): WooCommerce's own
 * Cost of Goods field when that feature is on, otherwise our `_ext_sia_cost`
 * meta. A product with neither has no cost (null), which reports flag as a gap
 * and value at the selling price instead.
 *
 * @package EXT_SIA
 * @subpackage Services\Cost
 * @since 1.0.0
 */
class CostResolver {

	/**
	 * Our fallback cost meta key (products and variations).
	 */
	const META = '_ext_sia_cost';

	/**
	 * WooCommerce's cost meta key (written only when COGS is on).
	 */
	const COGS_META = '_cogs_total_value';

	/**
	 * Whether WooCommerce's Cost of Goods feature is on.
	 *
	 * @return bool
	 */
	public static function cogsEnabled() {
		if ( ! class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			return false;
		}
		return \Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' );
	}

	/**
	 * Which source is in use: 'cogs' or 'ext_sia'.
	 *
	 * @return string
	 */
	public static function source() {
		return self::cogsEnabled() ? 'cogs' : 'ext_sia';
	}

	/**
	 * Meta key holding the cost for the source in use.
	 *
	 * @return string
	 */
	public static function activeMetaKey() {
		return self::cogsEnabled() ? self::COGS_META : self::META;
	}

	/**
	 * Unit cost of a product now, or null when it has none.
	 *
	 * @param \WC_Product|int $product Product or id.
	 * @return float|null
	 */
	public static function unitCost( $product ) {
		$product = $product instanceof \WC_Product ? $product : wc_get_product( $product );
		if ( ! $product ) {
			return null;
		}

		$cost = self::cogsEnabled() ? self::fromCogs( $product ) : self::fromMeta( $product );

		/**
		 * Filters a product's unit cost (null = no cost).
		 *
		 * @since 1.0.0
		 * @param float|null  $cost    Unit cost.
		 * @param \WC_Product $product Product.
		 * @param string      $source  'cogs' or 'ext_sia'.
		 */
		$cost = apply_filters( 'ext_sia_unit_cost', $cost, $product, self::source() );
		return is_numeric( $cost ) ? (float) $cost : null;
	}

	/**
	 * Cost to value stock at: the unit cost, or the selling price with the gap
	 * flagged when there is no cost (SPEC 7.6).
	 *
	 * @param float|null $unit_cost  Unit cost (null = none).
	 * @param float|null $unit_price Selling price (null = none).
	 * @return array<string, mixed> value (float), gap (bool).
	 */
	public static function valuationCost( $unit_cost, $unit_price ) {
		if ( null !== $unit_cost && '' !== $unit_cost ) {
			return array(
				'value' => (float) $unit_cost,
				'gap'   => false,
			);
		}
		return array(
			'value' => ( null === $unit_price || '' === $unit_price ) ? 0.0 : (float) $unit_price,
			'gap'   => true,
		);
	}

	/**
	 * Our fallback field value as stored on this product (no parent), or ''.
	 *
	 * @param int $product_id Product id.
	 * @return string
	 */
	public static function fallbackValue( $product_id ) {
		$value = get_post_meta( (int) $product_id, self::META, true );
		return is_numeric( $value ) ? (string) $value : '';
	}

	/**
	 * Saves our fallback field (empty deletes it). Does nothing when COGS is on.
	 *
	 * @param \WC_Product $product Product (saved by the caller).
	 * @param mixed       $raw     Posted value.
	 * @return void
	 */
	public static function setFallback( $product, $raw ) {
		if ( self::cogsEnabled() || ! $product instanceof \WC_Product ) {
			return;
		}
		$value = wc_format_decimal( sanitize_text_field( (string) $raw ) );
		if ( '' === $value || ! is_numeric( $value ) || (float) $value < 0 ) {
			$product->delete_meta_data( self::META );
			return;
		}
		$product->update_meta_data( self::META, $value );
	}

	/**
	 * Cost from WooCommerce COGS. Uses the total value (what WooCommerce puts
	 * on orders, parent cost included for variations); null when neither the
	 * product nor, for a variation, its parent has a value.
	 *
	 * @param \WC_Product $product Product.
	 * @return float|null
	 */
	private static function fromCogs( $product ) {
		if ( ! method_exists( $product, 'get_cogs_total_value' ) ) {
			return null;
		}
		$own = $product->get_cogs_value();
		if ( null === $own && $product->is_type( 'variation' ) ) {
			$parent = wc_get_product( $product->get_parent_id() );
			if ( ! $parent || null === $parent->get_cogs_value() ) {
				return null;
			}
		} elseif ( null === $own ) {
			return null;
		}
		return (float) $product->get_cogs_total_value();
	}

	/**
	 * Cost from our `_ext_sia_cost` meta; a variation without one uses its parent's.
	 *
	 * @param \WC_Product $product Product.
	 * @return float|null
	 */
	private static function fromMeta( $product ) {
		$value = $product->get_meta( self::META, true, 'edit' );
		if ( is_numeric( $value ) ) {
			return (float) $value;
		}
		if ( $product->is_type( 'variation' ) && $product->get_parent_id() ) {
			$parent = self::fallbackValue( $product->get_parent_id() );
			return '' === $parent ? null : (float) $parent;
		}
		return null;
	}
}

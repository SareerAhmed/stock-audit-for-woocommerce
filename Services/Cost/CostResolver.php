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
	 * Today's unit cost and selling price (`get_price( 'edit' )`) of many
	 * products. Same figures as unitCost() and the product object, but read
	 * from the database in a few queries per 1,000 products instead of
	 * loading every product: a valuation of 50,000 products took over a
	 * minute that way (testing phase 6). When a filter can change a cost
	 * (ours, or WooCommerce's Cost of Goods filters), products are loaded as
	 * before so the filters run.
	 *
	 * @param int[] $ids Product or variation ids.
	 * @return array<int, array<string, float|null>> id => cost, price (ids that are not products are left out).
	 */
	public static function currentValues( array $ids ) {
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$cogs = self::cogsEnabled();
		if ( has_filter( 'ext_sia_unit_cost' ) || ( $cogs && ( has_filter( 'woocommerce_load_product_cogs_value' ) || has_filter( 'woocommerce_load_product_cogs_is_additive_flag' ) || has_filter( 'woocommerce_get_product_cogs_total_value' ) ) ) ) {
			return self::loadedValues( $ids );
		}

		global $wpdb;
		$out = array();
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$in    = implode( ',', $chunk );
			$posts = $wpdb->get_results( "SELECT ID, post_type, post_parent FROM {$wpdb->posts} WHERE ID IN ({$in}) AND post_type IN ( 'product', 'product_variation' )", OBJECT_K ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Products are posts; ids are integers.
			if ( ! $posts ) {
				continue;
			}
			$parents = array();
			foreach ( $posts as $post ) {
				if ( 'product_variation' === $post->post_type && (int) $post->post_parent ) {
					$parents[] = (int) $post->post_parent;
				}
			}
			$cost_key = $cogs ? self::COGS_META : self::META;
			$meta     = self::metaValues( array_keys( $posts ), array( '_price', $cost_key, '_cogs_value_is_additive' ) );
			$parent   = self::metaValues( array_unique( $parents ), array( $cost_key ) );
			foreach ( $posts as $id => $post ) {
				$id         = (int) $id;
				$own        = isset( $meta[ $id ][ $cost_key ] ) ? $meta[ $id ][ $cost_key ] : '';
				$up         = (int) $post->post_parent;
				$above      = 'product_variation' === $post->post_type && isset( $parent[ $up ][ $cost_key ] ) ? $parent[ $up ][ $cost_key ] : '';
				$price      = isset( $meta[ $id ]['_price'] ) ? $meta[ $id ]['_price'] : '';
				$additive   = isset( $meta[ $id ]['_cogs_value_is_additive'] ) && 'yes' === $meta[ $id ]['_cogs_value_is_additive'];
				$variation  = 'product_variation' === $post->post_type;
				$out[ $id ] = array(
					'cost'  => $cogs ? self::cogsCost( $own, $above, $variation, $additive ) : self::metaCost( $own, $above, $variation && $up ),
					'price' => is_numeric( $price ) ? (float) $price : null,
				);
			}
		}
		return $out;
	}

	/**
	 * The same as currentValues(), but by loading each product, so filters run.
	 *
	 * @param int[] $ids Product ids.
	 * @return array<int, array<string, float|null>> id => cost, price.
	 */
	private static function loadedValues( array $ids ) {
		$out = array();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			_prime_post_caches( $chunk, false, true );
			foreach ( $chunk as $id ) {
				$product = wc_get_product( $id );
				if ( ! $product ) {
					continue;
				}
				$price      = $product->get_price( 'edit' );
				$out[ $id ] = array(
					'cost'  => self::unitCost( $product ),
					'price' => is_numeric( $price ) ? (float) $price : null,
				);
			}
			wp_cache_flush_runtime();
		}
		return $out;
	}

	/**
	 * The first value of some meta keys for some posts, as
	 * get_post_meta( $id, $key, true ) returns it.
	 *
	 * @param int[]    $ids  Post ids.
	 * @param string[] $keys Meta keys.
	 * @return array<int, array<string, string>> id => key => value.
	 */
	private static function metaValues( array $ids, array $keys ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', array_map( 'intval', $ids ) );
		$keys = array_values( array_unique( $keys ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ({$in}) AND meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') ORDER BY meta_id', $keys ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Product meta; ids are integers, one placeholder per key.
		$out  = array();
		foreach ( $rows as $row ) {
			if ( ! isset( $out[ (int) $row->post_id ][ $row->meta_key ] ) ) {
				$out[ (int) $row->post_id ][ $row->meta_key ] = (string) $row->meta_value;
			}
		}
		return $out;
	}

	/**
	 * The same as fromMeta(), on stored values.
	 *
	 * @param string $own       The product's `_ext_sia_cost`.
	 * @param string $above     The parent's, for a variation.
	 * @param bool   $variation Whether it is a variation with a parent.
	 * @return float|null
	 */
	private static function metaCost( $own, $above, $variation ) {
		if ( is_numeric( $own ) ) {
			return (float) $own;
		}
		return $variation && is_numeric( $above ) ? (float) $above : null;
	}

	/**
	 * The same as fromCogs(), on stored values, following WooCommerce: a product's value
	 * of 0 is no value; a variation's total is its own value, or its
	 * parent's when it has none, or both added up when "additive" is set.
	 *
	 * @param string $own       The product's `_cogs_total_value`.
	 * @param string $above     The parent's, for a variation.
	 * @param bool   $variation Whether it is a variation.
	 * @param bool   $additive  The variation's "additive" flag.
	 * @return float|null
	 */
	private static function cogsCost( $own, $above, $variation, $additive ) {
		$own_value = '' === $own ? null : (float) $own;
		if ( ! $variation ) {
			return null === $own_value || 0.0 === $own_value ? null : $own_value;
		}
		$parent_value = '' === $above ? null : (float) $above;
		$parent_value = 0.0 === $parent_value ? null : $parent_value;
		if ( null === $own_value && null === $parent_value ) {
			return null;
		}
		$parent_effective = null === $parent_value ? 0.0 : $parent_value;
		if ( $additive ) {
			return $parent_effective + ( null === $own_value ? 0.0 : $own_value );
		}
		return null === $own_value ? $parent_effective : $own_value;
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

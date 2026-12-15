<?php
/**
 * Count scope builder
 *
 * @package EXT_SIA\Services\Counts
 */

namespace EXT_SIA\Services\Counts;

use EXT_SIA\Models\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountBuilder
 *
 * Turns a count's kind and scope into the products to count (SPEC 7.3):
 * full (every product that tracks stock), partial (filters below) or cycle
 * (an explicit list from a cycle plan).
 *
 * Scope keys: product (ids), category (ids, children included), tag (ids),
 * stock_status (instock / outofstock / onbackorder), best_sellers and
 * slow_movers ({ limit, days }), random (sample size). Supplier, location
 * and integration filters plug in through `ext_sia_count_scope_products`.
 *
 * Only stock owners are listed: a variation that uses its parent's stock is
 * counted as the parent (VERIFY-NOTES M7).
 *
 * @package EXT_SIA\Services\Counts
 * @since 1.0.0
 */
class CountBuilder {

	/**
	 * Kinds.
	 */
	const KINDS = array( 'full', 'partial', 'cycle' );

	/**
	 * Cleans a raw scope.
	 *
	 * @param array<string, mixed> $raw Raw scope.
	 * @return array<string, mixed>
	 */
	public static function sanitizeScope( array $raw ) {
		$ids   = function ( $value ) {
			$list = is_array( $value ) ? $value : explode( ',', (string) $value );
			return array_values( array_unique( array_filter( array_map( 'absint', $list ) ) ) );
		};
		$scope = array();
		foreach ( array( 'product', 'category', 'tag' ) as $key ) {
			if ( ! empty( $raw[ $key ] ) ) {
				$scope[ $key ] = $ids( $raw[ $key ] );
			}
		}
		if ( ! empty( $raw['stock_status'] ) ) {
			$statuses              = is_array( $raw['stock_status'] ) ? $raw['stock_status'] : explode( ',', (string) $raw['stock_status'] );
			$scope['stock_status'] = array_values( array_intersect( array_map( 'sanitize_key', $statuses ), array( 'instock', 'outofstock', 'onbackorder' ) ) );
		}
		foreach ( array( 'best_sellers', 'slow_movers' ) as $key ) {
			if ( ! empty( $raw[ $key ] ) ) {
				$value         = (array) $raw[ $key ];
				$scope[ $key ] = array(
					'limit' => max( 1, min( 100000, absint( $value['limit'] ?? 50 ) ) ),
					'days'  => max( 1, min( 3650, absint( $value['days'] ?? 90 ) ) ),
				);
			}
		}
		if ( ! empty( $raw['random'] ) ) {
			$scope['random'] = max( 1, min( 100000, absint( $raw['random'] ) ) );
		}
		// A location from an integration (Multi Locations): the count covers
		// the products stocked there and expects their stock there.
		if ( ! empty( $raw['location'] ) && absint( $raw['location'] ) ) {
			$scope['location'] = absint( $raw['location'] );
		}
		return array_filter( $scope );
	}

	/**
	 * Products to count.
	 *
	 * @param string               $kind  full, partial or cycle.
	 * @param array<string, mixed> $scope Clean scope.
	 * @return array<string, mixed> ids (int[]), note (string).
	 */
	public static function build( $kind, array $scope ) {
		$note = '';
		if ( 'cycle' === $kind ) {
			$ids = self::owners( $scope['product'] ?? array() );
		} else {
			$ids = self::owners();
			if ( 'partial' === $kind ) {
				if ( ! empty( $scope['product'] ) ) {
					$ids = array_values( array_intersect( $ids, self::owners( $scope['product'] ) ) );
				}
				if ( ! empty( $scope['category'] ) ) {
					$ids = self::inTerms( $ids, $scope['category'], 'product_cat' );
				}
				if ( ! empty( $scope['tag'] ) ) {
					$ids = self::inTerms( $ids, $scope['tag'], 'product_tag' );
				}
				if ( ! empty( $scope['stock_status'] ) ) {
					$ids = self::withStockStatus( $ids, $scope['stock_status'] );
				}
				if ( ! empty( $scope['best_sellers'] ) ) {
					list( $ids, $note ) = self::bySales( $ids, $scope['best_sellers'], true );
				}
				if ( ! empty( $scope['slow_movers'] ) ) {
					list( $ids, $note ) = self::bySales( $ids, $scope['slow_movers'], false );
				}
				if ( ! empty( $scope['random'] ) && count( $ids ) > $scope['random'] ) {
					$ids = self::sample( $ids, $scope['random'] );
				}
			}
		}

		/**
		 * Filters the products in a new count (supplier, location and
		 * integration filters hook in here).
		 *
		 * @since 1.0.0
		 * @param int[]  $ids   Stock-owner product ids.
		 * @param string $kind  full, partial or cycle.
		 * @param array  $scope Scope.
		 */
		$ids = (array) apply_filters( 'ext_sia_count_scope_products', $ids, $kind, $scope );
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		sort( $ids );
		return array(
			'ids'  => $ids,
			'note' => $note,
		);
	}

	/**
	 * Products and variations that track their own stock (optionally only
	 * those given, or owning the stock of those given).
	 *
	 * @param int[]|null $only Product ids.
	 * @return int[]
	 */
	public static function owners( $only = null ) {
		global $wpdb;
		if ( null !== $only ) {
			$only = array_values( array_filter( array_map( 'absint', (array) $only ) ) );
			if ( ! $only ) {
				return array();
			}
			$owners = array();
			foreach ( $only as $id ) {
				$product = wc_get_product( $id );
				if ( ! $product ) {
					continue;
				}
				if ( $product->is_type( 'variable' ) && ! $product->managing_stock() ) {
					// A variable product without its own stock: count its variations.
					foreach ( $product->get_children() as $child ) {
						$owners[] = (int) $child;
					}
					continue;
				}
				$owners[] = (int) $product->get_stock_managed_by_id();
			}
			return array_values( array_intersect( array_unique( $owners ), self::owners() ) );
		}

		return array_map(
			'intval',
			$wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Products are posts in every WooCommerce version (orders are never read here); one query lists every stock owner.
				"SELECT p.ID FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_manage_stock' AND m.meta_value = 'yes'
				LEFT JOIN {$wpdb->posts} parent ON parent.ID = p.post_parent AND p.post_type = 'product_variation'
				WHERE p.post_type IN ( 'product', 'product_variation' )
				AND p.post_status NOT IN ( 'trash', 'auto-draft' )
				AND ( p.post_type = 'product' OR ( parent.ID IS NOT NULL AND parent.post_status NOT IN ( 'trash', 'auto-draft' ) ) )
				ORDER BY p.ID"
			)
		);
	}

	/**
	 * Owners whose product (or parent) has one of the terms or their children.
	 *
	 * @param int[]  $ids      Owner ids.
	 * @param int[]  $term_ids Term ids.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function inTerms( array $ids, array $term_ids, $taxonomy ) {
		$all = array();
		foreach ( $term_ids as $term_id ) {
			$all[] = (int) $term_id;
			$kids  = get_term_children( (int) $term_id, $taxonomy );
			if ( is_array( $kids ) ) {
				$all = array_merge( $all, array_map( 'intval', $kids ) );
			}
		}
		$objects = get_objects_in_term( array_unique( $all ), $taxonomy );
		if ( is_wp_error( $objects ) || ! $objects ) {
			return array();
		}
		$in = array_flip( array_map( 'intval', $objects ) );
		return array_values(
			array_filter(
				$ids,
				function ( $id ) use ( $in ) {
					$parent = (int) wp_get_post_parent_id( $id );
					return isset( $in[ $id ] ) || ( $parent && isset( $in[ $parent ] ) );
				}
			)
		);
	}

	/**
	 * Owners with one of the stock statuses.
	 *
	 * @param int[]    $ids      Owner ids.
	 * @param string[] $statuses Statuses.
	 * @return int[]
	 */
	private static function withStockStatus( array $ids, array $statuses ) {
		if ( ! $ids || ! $statuses ) {
			return array();
		}
		global $wpdb;
		$keep = array();
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$id_marks     = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			$status_marks = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
			$keep         = array_merge(
				$keep,
				$wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_stock_status' AND post_id IN ({$id_marks}) AND meta_value IN ({$status_marks})", array_merge( $chunk, $statuses ) ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built per value.
			);
		}
		return array_values( array_intersect( $ids, array_map( 'intval', $keep ) ) );
	}

	/**
	 * Best sellers (most units sold) or slow movers (fewest) in the last days.
	 *
	 * @param int[]                $ids  Owner ids.
	 * @param array<string, mixed> $args limit, days.
	 * @param bool                 $best Best sellers (true) or slow movers (false).
	 * @return array<int, array<int, int>|string> ids, note.
	 */
	private static function bySales( array $ids, array $args, $best ) {
		$units = self::unitsSold( $args['days'] );
		$note  = '';
		if ( null === $units ) {
			$units = array();
			foreach ( $ids as $id ) {
				$units[ $id ] = (float) get_post_meta( $id, 'total_sales', true );
			}
			$note = __( 'The stock ledger has no sales yet, so all-time sales from WooCommerce were used.', 'stock-audit-for-woocommerce' );
		}
		$ranked = array();
		foreach ( $ids as $id ) {
			$ranked[ $id ] = $units[ $id ] ?? 0.0;
		}
		uksort(
			$ranked,
			function ( $a, $b ) use ( $ranked, $best ) {
				if ( $ranked[ $a ] === $ranked[ $b ] ) {
					return $a <=> $b;
				}
				return $best ? $ranked[ $b ] <=> $ranked[ $a ] : $ranked[ $a ] <=> $ranked[ $b ];
			}
		);
		return array( array_slice( array_keys( $ranked ), 0, $args['limit'] ), $note );
	}

	/**
	 * Units sold per product in the last days, from the ledger (sales minus
	 * restocked refunds). Null when the ledger has no sales at all.
	 *
	 * @param int $days Days.
	 * @return array<int, float>|null product id => units.
	 */
	public static function unitsSold( $days ) {
		global $wpdb;
		$table = Ledger::tableName();
		if ( ! $wpdb->get_var( "SELECT 1 FROM {$table} WHERE type = 'sale' LIMIT 1" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
			return null;
		}
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate over the plugin's own ledger.
			$wpdb->prepare(
				"SELECT product_id, SUM( -qty_change ) AS units FROM {$table} WHERE type IN ( 'sale', 'refund' ) AND created_at >= %s GROUP BY product_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
				gmdate( 'Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS )
			)
		);
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->product_id ] = (float) $row->units;
		}
		return $out;
	}

	/**
	 * Random sample.
	 *
	 * @param int[] $ids  Ids.
	 * @param int   $size Size.
	 * @return int[]
	 */
	private static function sample( array $ids, $size ) {
		for ( $i = count( $ids ) - 1; $i > 0; $i-- ) {
			$j         = wp_rand( 0, $i );
			$tmp       = $ids[ $i ];
			$ids[ $i ] = $ids[ $j ];
			$ids[ $j ] = $tmp;
		}
		return array_slice( $ids, 0, $size );
	}
}

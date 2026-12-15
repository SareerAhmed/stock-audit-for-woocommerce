<?php
/**
 * Product details for reports
 *
 * @package EXT_SIA\Services\Reports
 */

namespace EXT_SIA\Services\Reports;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ProductInfo
 *
 * Bulk lookups reports need for many products at once: the categories of
 * each product (a variation's come from its parent, VERIFY-NOTES M8), and
 * name / SKU / edit link for the rows shown.
 *
 * @package EXT_SIA
 * @subpackage Services\Reports
 * @since 1.0.0
 */
class ProductInfo {

	/**
	 * Category ids of products.
	 *
	 * @param int[] $ids Product or variation ids.
	 * @return array<int, array<int, int>> id => int[] term ids.
	 */
	public static function categories( array $ids ) {
		global $wpdb;
		$owner = array();
		foreach ( array_chunk( array_map( 'intval', $ids ), 1000 ) as $chunk ) {
			$in   = implode( ',', $chunk );
			$rows = $wpdb->get_results( "SELECT ID, CASE WHEN post_type = 'product_variation' THEN post_parent ELSE ID END AS owner FROM {$wpdb->posts} WHERE ID IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Products are posts; ids are integers.
			foreach ( $rows as $row ) {
				$owner[ (int) $row->ID ] = (int) $row->owner;
			}
		}
		$terms = array();
		foreach ( array_chunk( array_values( array_unique( $owner ) ), 1000 ) as $chunk ) {
			$in   = implode( ',', array_map( 'intval', $chunk ) );
			$rows = $wpdb->get_results( "SELECT tr.object_id, tt.term_id FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_cat' WHERE tr.object_id IN ({$in})" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Core term tables; ids are integers.
			foreach ( $rows as $row ) {
				$terms[ (int) $row->object_id ][] = (int) $row->term_id;
			}
		}
		$out = array();
		foreach ( $ids as $id ) {
			$id         = (int) $id;
			$out[ $id ] = isset( $owner[ $id ], $terms[ $owner[ $id ] ] ) ? $terms[ $owner[ $id ] ] : array();
		}
		return $out;
	}

	/**
	 * A category and all its children.
	 *
	 * @param int $term_id Category.
	 * @return int[]
	 */
	public static function withChildren( $term_id ) {
		$children = get_term_children( (int) $term_id, 'product_cat' );
		return array_merge( array( (int) $term_id ), is_array( $children ) ? array_map( 'intval', $children ) : array() );
	}

	/**
	 * Name, SKU, category names and edit link (deleted products keep their id).
	 *
	 * @param int $product_id Product id.
	 * @return array<string, mixed>
	 */
	public static function details( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array(
				'product_id' => (int) $product_id,
				/* translators: %d: product id */
				'name'       => sprintf( __( 'Deleted product #%d', 'stock-audit-for-woocommerce' ), $product_id ),
				'sku'        => '',
				'categories' => array(),
				'edit_url'   => '',
			);
		}
		$owner = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		$terms = get_the_terms( $owner, 'product_cat' );
		return array(
			'product_id' => (int) $product_id,
			'name'       => wp_strip_all_tags( $product->get_name() ),
			'sku'        => (string) $product->get_sku(),
			'categories' => is_array( $terms ) ? array_values( wp_list_pluck( $terms, 'name' ) ) : array(),
			'edit_url'   => (string) get_edit_post_link( $owner, 'raw' ),
		);
	}

	/**
	 * Category name.
	 *
	 * @param int $term_id Term id.
	 * @return string
	 */
	public static function categoryName( $term_id ) {
		$term = get_term( (int) $term_id, 'product_cat' );
		return $term && ! is_wp_error( $term ) ? $term->name : '#' . (int) $term_id;
	}
}

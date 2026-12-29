<?php
/**
 * Price and cost history storage
 *
 * @package EXT_SIA\Services\Cost
 */

namespace EXT_SIA\Services\Cost;

use EXT_SIA\Models\PriceHistory;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PriceHistoryRepository
 *
 * Writes and reads `ext_sia_price_history` (SPEC 7.7, 11.2): one row per change
 * of regular price, sale price, sale dates or cost, with who, when and
 * source. Rows are never updated or deleted.
 *
 * @package EXT_SIA
 * @subpackage Services\Cost
 * @since 1.0.0
 */
class PriceHistoryRepository {

	/**
	 * Fields recorded.
	 */
	const FIELDS = array( 'regular', 'sale', 'sale_from', 'sale_to', 'cost' );

	/**
	 * Price meta key => field. Cost is added by fieldForMeta() for the cost
	 * source in use.
	 */
	const PRICE_META = array(
		'_regular_price'         => 'regular',
		'_sale_price'            => 'sale',
		'_sale_price_dates_from' => 'sale_from',
		'_sale_price_dates_to'   => 'sale_to',
	);

	/**
	 * Field recorded for a meta key, or '' when the key is not tracked.
	 *
	 * @param string $meta_key Meta key.
	 * @return string
	 */
	public static function fieldForMeta( $meta_key ) {
		if ( isset( self::PRICE_META[ $meta_key ] ) ) {
			return self::PRICE_META[ $meta_key ];
		}
		return CostResolver::activeMetaKey() === $meta_key ? 'cost' : '';
	}

	/**
	 * Normalises a stored value: '' / null => null; numbers without trailing
	 * zeros; anything else clipped to 64 characters.
	 *
	 * @param mixed $value Raw value.
	 * @return string|null
	 */
	public static function normalise( $value ) {
		if ( null === $value || false === $value || is_array( $value ) || is_object( $value ) ) {
			return null;
		}
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		if ( is_numeric( $value ) ) {
			$value = wc_format_decimal( $value, false, true );
		}
		return substr( $value, 0, 64 );
	}

	/**
	 * Whether two normalised values are the same (numbers compared as numbers).
	 *
	 * @param string|null $a Value.
	 * @param string|null $b Value.
	 * @return bool
	 */
	public static function same( $a, $b ) {
		if ( is_numeric( $a ) && is_numeric( $b ) ) {
			return abs( (float) $a - (float) $b ) < 0.0000001;
		}
		return $a === $b;
	}

	/**
	 * Records one change. Returns the new row id, or 0 when nothing changed
	 * or the row was filtered out.
	 *
	 * @param array<string, mixed> $row product_id, field, old_value, new_value; optional user_id, source, created_at.
	 * @return int
	 */
	public static function record( array $row ) {
		global $wpdb;

		$field = isset( $row['field'] ) ? (string) $row['field'] : '';
		$old   = self::normalise( isset( $row['old_value'] ) ? $row['old_value'] : null );
		$new   = self::normalise( isset( $row['new_value'] ) ? $row['new_value'] : null );
		if ( empty( $row['product_id'] ) || ! in_array( $field, self::FIELDS, true ) || self::same( $old, $new ) ) {
			return 0;
		}

		$row = array(
			'product_id' => absint( $row['product_id'] ),
			'field'      => $field,
			'old_value'  => $old,
			'new_value'  => $new,
			'user_id'    => isset( $row['user_id'] ) ? absint( $row['user_id'] ) : get_current_user_id(),
			'source'     => substr( sanitize_text_field( isset( $row['source'] ) ? (string) $row['source'] : '' ), 0, 64 ),
			'created_at' => isset( $row['created_at'] ) ? (string) $row['created_at'] : current_time( 'mysql', true ),
		);

		/**
		 * Filters a price history row before it is written. Return an empty
		 * array to skip it.
		 *
		 * @since 1.0.0
		 * @param array $row Column => value.
		 */
		$row = apply_filters( 'ext_sia_price_history_entry_data', $row );
		if ( empty( $row ) || ! is_array( $row ) ) {
			return 0;
		}

		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Append-only plugin table; insert() prepares the values.
			PriceHistory::tableName(),
			$row,
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		if ( ! $ok ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;

		/**
		 * Fires after a price or cost change is recorded.
		 *
		 * @since 1.0.0
		 * @param int   $id  Row id.
		 * @param array $row Column => value.
		 */
		do_action( 'ext_sia_price_history_added', $id, $row );

		return $id;
	}

	/**
	 * Rows for products, newest first.
	 *
	 * @param int[]                $product_ids Product (and variation) ids.
	 * @param array<string, mixed> $args        field (string|string[]), after / before (UTC 'Y-m-d H:i:s'), limit (1–500), offset.
	 * @return object[]
	 */
	public static function forProducts( array $product_ids, array $args = array() ) {
		global $wpdb;

		$product_ids = array_values( array_filter( array_map( 'absint', $product_ids ) ) );
		if ( ! $product_ids ) {
			return array();
		}

		$where  = array( 'product_id IN (' . implode( ',', array_fill( 0, count( $product_ids ), '%d' ) ) . ')' );
		$params = $product_ids;

		if ( ! empty( $args['field'] ) ) {
			$fields = array_values( array_intersect( (array) $args['field'], self::FIELDS ) );
			if ( ! $fields ) {
				return array();
			}
			$where[] = 'field IN (' . implode( ',', array_fill( 0, count( $fields ), '%s' ) ) . ')';
			$params  = array_merge( $params, $fields );
		}
		if ( ! empty( $args['after'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = (string) $args['after'];
		}
		if ( ! empty( $args['before'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = (string) $args['before'];
		}

		$limit    = isset( $args['limit'] ) ? min( 500, max( 1, (int) $args['limit'] ) ) : 100;
		$offset   = isset( $args['offset'] ) ? max( 0, (int) $args['offset'] ) : 0;
		$params[] = $limit;
		$params[] = $offset;

		$table = PriceHistory::tableName();
		$sql   = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d';

		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; placeholders built above, values prepared.
	}

	/**
	 * Row as an API array.
	 *
	 * @param object $row Row.
	 * @return array<string, mixed>
	 */
	public static function toArray( $row ) {
		return array(
			'id'           => (int) $row->id,
			'product_id'   => (int) $row->product_id,
			'field'        => (string) $row->field,
			'old_value'    => null === $row->old_value ? null : (string) $row->old_value,
			'new_value'    => null === $row->new_value ? null : (string) $row->new_value,
			'user_id'      => (int) $row->user_id,
			'source'       => (string) $row->source,
			'source_label' => \EXT_SIA\Services\Ledger\Labels::source( (string) $row->source ),
			'created_at'   => mysql_to_rfc3339( $row->created_at ),
		);
	}
}

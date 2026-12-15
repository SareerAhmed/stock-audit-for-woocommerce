<?php
/**
 * Ledger writer
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

use EXT_SIA\Models\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The only code that writes ext_sia_ledger rows. One prepared INSERT per line.
 * There is no update or delete: the ledger is append-only (SPEC 7.1).
 *
 * @package EXT_SIA\Services\Ledger
 * @since 1.0.0
 */
class LedgerWriter {

	/**
	 * Allowed columns and their formats.
	 */
	const COLUMNS = array(
		'product_id'    => '%d',
		'parent_id'     => '%d',
		'location_id'   => '%d',
		'event_id'      => '%d',
		'type'          => '%s',
		'source'        => '%s',
		'reason_id'     => '%d',
		'qty_before'    => '%f',
		'qty_change'    => '%f',
		'qty_after'     => '%f',
		'unit_cost'     => '%f',
		'unit_price'    => '%f',
		'user_id'       => '%d',
		'order_id'      => '%d',
		'order_item_id' => '%d',
		'ref_type'      => '%s',
		'ref_id'        => '%d',
		'corrects_id'   => '%d',
		'note'          => '%s',
		'attachment_id' => '%d',
		'is_rebuilt'    => '%d',
		'setting'       => '%s',
		'old_value'     => '%s',
		'new_value'     => '%s',
		'created_at'    => '%s',
	);

	/**
	 * Columns that may be NULL.
	 */
	const NULLABLE = array( 'location_id', 'event_id', 'reason_id', 'unit_cost', 'unit_price', 'order_id', 'order_item_id', 'ref_type', 'ref_id', 'corrects_id', 'note', 'attachment_id', 'setting', 'old_value', 'new_value' );

	/**
	 * Id of the last line written in this request.
	 *
	 * @var int
	 */
	private static $lastId = 0;

	/**
	 * Id of the last line written in this request, or 0.
	 *
	 * @return int
	 */
	public static function lastId() {
		return self::$lastId;
	}

	/**
	 * Writes one ledger line.
	 *
	 * Required: product_id, type, qty_before, qty_after (qty_change is worked
	 * out when missing). Missing user_id, created_at and event_id are filled in.
	 *
	 * @param array<string, mixed> $line Column => value.
	 * @return int New line id, or 0 on failure.
	 */
	public static function write( array $line ) {
		global $wpdb;

		$line = self::prepare( $line );

		/**
		 * Filters a ledger line before it is written.
		 *
		 * Return an empty array to skip the line.
		 *
		 * @since 1.0.0
		 * @param array $line Column => value.
		 */
		$line = apply_filters( 'ext_sia_ledger_entry_data', $line );
		if ( empty( $line ) || ! is_array( $line ) || empty( $line['product_id'] ) ) {
			return 0;
		}

		$line = array_intersect_key( $line, self::COLUMNS );
		// $wpdb->insert() writes NULL for null values whatever the format.
		$formats = array();
		foreach ( array_keys( $line ) as $column ) {
			$formats[] = self::COLUMNS[ $column ];
		}

		$ok = $wpdb->insert( Ledger::tableName(), $line, $formats ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Append-only plugin table; insert() prepares the values.
		if ( ! $ok ) {
			return 0;
		}
		$id           = (int) $wpdb->insert_id;
		self::$lastId = $id;

		/**
		 * Fires after a ledger line is written.
		 *
		 * @since 1.0.0
		 * @param int   $id   Ledger line id.
		 * @param array $line Column => value.
		 */
		do_action( 'ext_sia_ledger_entry_added', $id, $line );

		return $id;
	}

	/**
	 * Fills defaults and casts values.
	 *
	 * @param array<string, mixed> $line Raw line.
	 * @return array<string, mixed>
	 */
	private static function prepare( array $line ) {
		$line = array_intersect_key( $line, self::COLUMNS );

		$line['product_id'] = isset( $line['product_id'] ) ? absint( $line['product_id'] ) : 0;
		$line['type']       = isset( $line['type'] ) ? sanitize_key( $line['type'] ) : 'plugin';
		$line['source']     = isset( $line['source'] ) ? (string) $line['source'] : '';
		$line['qty_before'] = isset( $line['qty_before'] ) ? (float) $line['qty_before'] : 0.0;
		$line['qty_after']  = isset( $line['qty_after'] ) ? (float) $line['qty_after'] : $line['qty_before'];
		$line['qty_change'] = isset( $line['qty_change'] ) ? (float) $line['qty_change'] : $line['qty_after'] - $line['qty_before'];
		$line['user_id']    = isset( $line['user_id'] ) ? absint( $line['user_id'] ) : get_current_user_id();
		$line['created_at'] = ! empty( $line['created_at'] ) ? (string) $line['created_at'] : gmdate( 'Y-m-d H:i:s' );
		$line['is_rebuilt'] = empty( $line['is_rebuilt'] ) ? 0 : 1;
		$line['parent_id']  = isset( $line['parent_id'] ) ? absint( $line['parent_id'] ) : self::parentOf( $line['product_id'] );

		if ( ! array_key_exists( 'event_id', $line ) ) {
			$line['event_id'] = EventGrouper::eventFor( $line['type'], $line['source'], $line['user_id'], empty( $line['order_id'] ) ? 0 : (int) $line['order_id'] );
		}

		foreach ( self::NULLABLE as $column ) {
			if ( ! isset( $line[ $column ] ) || '' === $line[ $column ] ) {
				$line[ $column ] = null;
			}
		}
		foreach ( array( 'setting', 'old_value', 'new_value', 'ref_type' ) as $column ) {
			if ( null !== $line[ $column ] ) {
				$line[ $column ] = substr( sanitize_text_field( (string) $line[ $column ] ), 0, 32 );
			}
		}
		if ( null !== $line['note'] ) {
			$line['note'] = sanitize_textarea_field( (string) $line['note'] );
		}
		return $line;
	}

	/**
	 * Parent product id for a variation, else 0. Uses the cached post.
	 *
	 * @param int $product_id Product id.
	 * @return int
	 */
	private static function parentOf( $product_id ) {
		$post = get_post( $product_id );
		return ( $post && 'product_variation' === $post->post_type ) ? (int) $post->post_parent : 0;
	}
}

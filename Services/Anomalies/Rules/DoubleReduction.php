<?php
/**
 * Rule: an order reduced stock twice
 *
 * @package EXT_SIA\Services\Anomalies\Rules
 */

namespace EXT_SIA\Services\Anomalies\Rules;

use EXT_SIA\Models\Ledger;
use EXT_SIA\Services\Anomalies\AnomalyRecorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A second sale line for the same order item, and the units taken away
 * for that item (sales and order edits, less cancellations and refunds)
 * now exceed the item's quantity (VERIFY-NOTES M11).
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies\Rules
 * @since 1.0.0
 */
class DoubleReduction extends Rule {

	const ID = 'double_reduction';

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Order reduced stock twice', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Check.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return array<string, mixed>|null
	 */
	public static function check( array $line ) {
		if ( 'sale' !== $line['type'] || empty( $line['order_item_id'] ) ) {
			return null;
		}
		global $wpdb;
		$table = Ledger::tableName();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, type, qty_change FROM {$table} WHERE order_id = %d AND order_item_id = %d AND type IN ('sale','order_edit','cancel','refund') ORDER BY id", (int) $line['order_id'], (int) $line['order_item_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; uses the order_id index.
		$sales = array_filter(
			$rows,
			function ( $row ) {
				return 'sale' === $row->type;
			}
		);
		if ( count( $sales ) < 2 ) {
			return null;
		}
		$taken = -array_sum( wp_list_pluck( $rows, 'qty_change' ) );
		$item  = \WC_Order_Factory::get_order_item( (int) $line['order_item_id'] );
		$qty   = $item ? (float) $item->get_quantity() : 0.0;
		$key   = 'item:' . (int) $line['order_item_id'];
		if ( $taken <= $qty || AnomalyRecorder::exists( self::ID, null, $key ) ) {
			return null;
		}
		return array(
			'product_id' => (int) $line['product_id'],
			'ledger_ids' => array_map( 'intval', wp_list_pluck( $rows, 'id' ) ),
			'severity'   => 'critical',
			'details'    => array(
				'key'      => $key,
				'order_id' => (int) $line['order_id'],
				'ordered'  => $qty,
				'taken'    => $taken,
			),
		);
	}

	/**
	 * Sentence.
	 *
	 * @param array<string, mixed> $details Details.
	 * @return string
	 */
	public static function describe( array $details ) {
		/* translators: 1: order number, 2: units taken, 3: units ordered */
		return sprintf( __( 'Order #%1$d took %2$s units for an item of %3$s.', 'stock-audit-for-woocommerce' ), isset( $details['order_id'] ) ? $details['order_id'] : 0, wc_format_decimal( isset( $details['taken'] ) ? $details['taken'] : 0, false, true ), wc_format_decimal( isset( $details['ordered'] ) ? $details['ordered'] : 0, false, true ) );
	}
}

<?php
/**
 * Ledger corrections
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

use EXT_SIA\Models\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Corrections are new ledger lines that point to the line they correct
 * (corrects_id). Ledger lines are never edited or deleted (SPEC 7.1).
 *
 * @package EXT_SIA\Services\Ledger
 * @since 1.0.0
 */
class Correction {

	/**
	 * Records a correction of a ledger line.
	 *
	 * With a non-zero qty_change, the product's stock is changed through
	 * WooCommerce and the resulting line is linked to the original. With no
	 * quantity change (wrong reason or note), a zero-quantity line is written.
	 *
	 * @param int                  $original_id Ledger line being corrected.
	 * @param array<string, mixed> $args        qty_change (float), reason_id (int), note (string).
	 * @return int|\WP_Error New ledger line id.
	 */
	public static function record( $original_id, array $args = array() ) {
		$original = self::find( $original_id );
		if ( ! $original ) {
			return new \WP_Error( 'ext_sia_ledger_not_found', __( 'Ledger line not found.', 'stock-audit-for-woocommerce' ) );
		}

		$qty_change = isset( $args['qty_change'] ) ? (float) $args['qty_change'] : 0.0;
		if ( 0.0 === $qty_change && empty( $args['reason_id'] ) && '' === trim( isset( $args['note'] ) ? (string) $args['note'] : '' ) ) {
			return new \WP_Error( 'ext_sia_correction_empty', __( 'A correction needs a quantity change, a reason or a note.', 'stock-audit-for-woocommerce' ) );
		}
		$context = array(
			'type'        => 'correction',
			'source'      => 'correction',
			'corrects_id' => (int) $original->id,
			'reason_id'   => isset( $args['reason_id'] ) ? absint( $args['reason_id'] ) : null,
			'note'        => isset( $args['note'] ) ? (string) $args['note'] : null,
		);

		if ( 0.0 !== $qty_change ) {
			$product = wc_get_product( (int) $original->product_id );
			if ( ! $product || ! $product->managing_stock() ) {
				return new \WP_Error( 'ext_sia_not_managed', __( 'This product does not manage stock.', 'stock-audit-for-woocommerce' ) );
			}
			$before = LedgerWriter::lastId();
			RequestContext::with(
				$context,
				function () use ( $product, $qty_change ) {
					wc_update_product_stock( $product, abs( $qty_change ), $qty_change > 0 ? 'increase' : 'decrease' ); // @phpstan-ignore argument.type (WooCommerce documents int, but passes the value to wc_stock_amount(), which keeps decimal stock where the store allows it; verified in WooCommerce 11.3.2.)
				}
			);
			$after = LedgerWriter::lastId();
			return $after > $before ? $after : new \WP_Error( 'ext_sia_not_written', __( 'The correction was not recorded.', 'stock-audit-for-woocommerce' ) );
		}

		$qty     = (float) $original->qty_after;
		$product = wc_get_product( (int) $original->product_id );
		if ( $product && $product->managing_stock() ) {
			$qty = (float) $product->get_stock_quantity( 'edit' );
		}
		$id = LedgerWriter::write(
			array_merge(
				$context,
				array(
					'product_id'  => (int) $original->product_id,
					'parent_id'   => (int) $original->parent_id,
					'location_id' => $original->location_id,
					'qty_before'  => $qty,
					'qty_change'  => 0,
					'qty_after'   => $qty,
				)
			)
		);
		return $id ? $id : new \WP_Error( 'ext_sia_not_written', __( 'The correction was not recorded.', 'stock-audit-for-woocommerce' ) );
	}

	/**
	 * Loads a ledger line.
	 *
	 * @param int $id Line id.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Ledger::tableName();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}
}

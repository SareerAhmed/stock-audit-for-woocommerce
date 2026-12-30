<?php
/**
 * Transfers between locations
 *
 * @package EXT_SIA\Services\Adjustments
 */

namespace EXT_SIA\Services\Adjustments;

use EXT_SIA\Services\Integrations\MultiLocations;
use EXT_SIA\Services\Locations\OwnLocations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class TransferService
 *
 * Moves stock from one location to another (SPEC 7.2). A product kept by
 * Extendons Multi Locations moves through that plugin; any other product
 * through Stock Audit's own locations (OwnLocations, BUILD-PLAN 5.22,
 * where 0 is the default location). With Extendons the stock moves through that plugin's own stock service. Its
 * first move lowers WooCommerce's total and its second puts it back, so the
 * ledger records a `transfer_out` line at the source and a `transfer_in`
 * line at the destination, under one event, balancing (total → total − qty
 * → total).
 *
 * @package EXT_SIA
 * @subpackage Services\Adjustments
 * @since 1.0.0
 */
class TransferService {

	/**
	 * Moves stock.
	 *
	 * @param int    $product_id Product (stock owner).
	 * @param int    $from       Location (own locations: 0 = default).
	 * @param int    $to         Location (own locations: 0 = default).
	 * @param float  $qty        Quantity (whole units with Multi Locations).
	 * @param string $note       Note.
	 * @param int    $user_id    User.
	 * @return array<string, mixed>|\WP_Error out, in (ledger line ids).
	 */
	public static function transfer( $product_id, $from, $to, $qty, $note, $user_id ) {
		$product_id = absint( $product_id );
		$from       = absint( $from );
		$to         = absint( $to );
		if ( ! MultiLocations::active() || ! \EXT_MIM\Models\ProductInventoryModel::usesMultiInventory( $product_id ) ) {
			if ( ! OwnLocations::active() ) {
				return self::error( 'ext_sia_transfer_unavailable', __( 'Transfers need at least one stock location. Add one under Stock Locations.', 'stock-audit-for-woocommerce' ) );
			}
			return OwnLocations::transfer( $product_id, $from, $to, (float) $qty, $note, $user_id );
		}
		$qty     = (int) round( (float) $qty );
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->managing_stock() ) {
			return self::error( 'ext_sia_transfer_product', __( 'This product does not keep stock by location.', 'stock-audit-for-woocommerce' ) );
		}
		$slices = MultiLocations::slices( $product_id );
		if ( ! $from || ! $to || $from === $to || ! isset( $slices[ $from ], $slices[ $to ] ) ) {
			return self::error( 'ext_sia_transfer_locations', __( 'Choose two different locations that both stock this product.', 'stock-audit-for-woocommerce' ) );
		}
		if ( $qty <= 0 ) {
			return self::error( 'ext_sia_transfer_qty', __( 'Enter a quantity above 0.', 'stock-audit-for-woocommerce' ) );
		}
		if ( $qty > $slices[ $from ] ) {
			/* translators: %s: stock at the source location */
			return self::error( 'ext_sia_transfer_short', sprintf( __( 'Only %s in stock at that location.', 'stock-audit-for-woocommerce' ), wc_format_decimal( $slices[ $from ], false, true ) ) );
		}

		// Each move changes WooCommerce's total for a moment (out, then back
		// in), so the ledger records both; the context makes them a transfer.
		$base  = array(
			'source'   => 'transfer',
			'user_id'  => (int) $user_id,
			'note'     => '' !== (string) $note ? sanitize_textarea_field( (string) $note ) : null,
			'ref_type' => 'transfer',
		);
		$move  = function ( $location, $change ) use ( $product_id ) {
			return function () use ( $product_id, $location, $change ) {
				\EXT_MIM\Services\StockMovementService::adjust( $product_id, $location, $change, 'manual_adjust', array( 'note' => 'Stock Audit transfer' ) );
			};
		};
		$out   = AdjustmentService::changeStock(
			$product_id,
			array_merge(
				$base,
				array(
					'type'        => 'transfer_out',
					'location_id' => $from,
					'ref_id'      => $to,
				)
			),
			$move( $from, -$qty )
		);
		$event = 0;
		if ( $out['ledger_id'] ) {
			global $wpdb;
			$table = \EXT_SIA\Models\Ledger::tableName();
			$event = (int) $wpdb->get_var( $wpdb->prepare( "SELECT event_id FROM {$table} WHERE id = %d", $out['ledger_id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
		}
		$in = AdjustmentService::changeStock(
			$product_id,
			array_merge(
				$base,
				array(
					'type'        => 'transfer_in',
					'location_id' => $to,
					'ref_id'      => $from,
					'event_id'    => $event ? $event : null,
				)
			),
			$move( $to, $qty )
		);
		MultiLocations::forget( $product_id );

		$after = MultiLocations::slices( $product_id );
		if ( abs( $after[ $from ] - ( $slices[ $from ] - $qty ) ) > 0.0001 || abs( $after[ $to ] - ( $slices[ $to ] + $qty ) ) > 0.0001 ) {
			return self::error( 'ext_sia_transfer_failed', __( 'The stock could not be moved.', 'stock-audit-for-woocommerce' ), 500 );
		}

		return array(
			'out' => (int) $out['ledger_id'],
			'in'  => (int) $in['ledger_id'],
		);
	}

	/**
	 * Error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return \WP_Error
	 */
	private static function error( $code, $message, $status = 400 ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}

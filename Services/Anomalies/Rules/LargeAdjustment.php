<?php
/**
 * Rule: adjustment above a set quantity or value
 *
 * @package EXT_SIA\Services\Anomalies\Rules
 */

namespace EXT_SIA\Services\Anomalies\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * An adjustment or manual edit that changes stock by more than the
 * "Flag adjustments above quantity" or "… above value" setting (value at
 * cost, price when there is no cost). 0 turns each check off. A
 * product's first line (its initial stock) is not an adjustment.
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies\Rules
 * @since 1.0.0
 */
class LargeAdjustment extends Rule {

	const ID = 'large_adjustment';

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Large adjustment', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Check.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return array<string, mixed>|null
	 */
	public static function check( array $line ) {
		if ( ! in_array( $line['type'], array( 'adjustment', 'manual' ), true ) ) {
			return null;
		}
		$max_qty   = (float) self::setting( 'large_adjustment_qty', 0 );
		$max_value = (float) self::setting( 'large_adjustment_value', 0 );
		$qty       = abs( (float) $line['qty_change'] );
		$unit      = null !== $line['unit_cost'] ? (float) $line['unit_cost'] : (float) $line['unit_price'];
		$value     = round( $qty * $unit, 4 );
		$over_qty  = $max_qty > 0 && $qty > $max_qty;
		$over_val  = $max_value > 0 && $value > $max_value;
		if ( ( ! $over_qty && ! $over_val ) || self::isFirstLine( $line ) ) {
			return null;
		}
		return array(
			'product_id' => (int) $line['product_id'],
			'ledger_ids' => array( (int) $line['id'] ),
			'severity'   => 'warning',
			'details'    => array(
				'change' => (float) $line['qty_change'],
				'value'  => $value,
				'user'   => (int) $line['user_id'],
			),
		);
	}

	/**
	 * Whether the line is the product's first, from zero.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return bool
	 */
	private static function isFirstLine( array $line ) {
		if ( 0.0 !== (float) $line['qty_before'] ) {
			return false;
		}
		global $wpdb;
		$table = \EXT_SIA\Models\Ledger::tableName();
		return ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE product_id = %d AND id < %d LIMIT 1", (int) $line['product_id'], (int) $line['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; product index.
	}

	/**
	 * Sentence.
	 *
	 * @param array<string, mixed> $details Details.
	 * @return string
	 */
	public static function describe( array $details ) {
		/* translators: 1: change, 2: value */
		return sprintf( __( 'Stock changed by %1$s units (%2$s) in one adjustment.', 'stock-audit-for-woocommerce' ), wc_format_decimal( isset( $details['change'] ) ? $details['change'] : 0, false, true ), wp_strip_all_tags( html_entity_decode( wc_price( isset( $details['value'] ) ? $details['value'] : 0 ), ENT_QUOTES, 'UTF-8' ) ) );
	}
}

<?php
/**
 * Rule: negative stock without backorders
 *
 * @package EXT_SIA\Services\Anomalies\Rules
 */

namespace EXT_SIA\Services\Anomalies\Rules;

use EXT_SIA\Services\Anomalies\AnomalyRecorder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stock went below zero on a product that does not allow backorders
 * (`backorders_allowed()`, VERIFY-NOTES M11). One open flag per product.
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies\Rules
 * @since 1.0.0
 */
class NegativeStock extends Rule {

	const ID = 'negative_stock';

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Negative stock without backorders', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Check.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return array<string, mixed>|null
	 */
	public static function check( array $line ) {
		if ( (float) $line['qty_after'] >= 0 || (float) $line['qty_change'] >= 0 ) {
			return null;
		}
		$product = wc_get_product( (int) $line['product_id'] );
		if ( ! $product || $product->backorders_allowed() || AnomalyRecorder::exists( self::ID, (int) $line['product_id'] ) ) {
			return null;
		}
		return array(
			'product_id' => (int) $line['product_id'],
			'ledger_ids' => array( (int) $line['id'] ),
			'severity'   => 'critical',
			'details'    => array( 'qty' => (float) $line['qty_after'] ),
		);
	}

	/**
	 * Sentence.
	 *
	 * @param array<string, mixed> $details Details.
	 * @return string
	 */
	public static function describe( array $details ) {
		/* translators: %s: stock quantity */
		return sprintf( __( 'Stock fell to %s and backorders are not allowed.', 'stock-audit-for-woocommerce' ), wc_format_decimal( isset( $details['qty'] ) ? $details['qty'] : 0, false, true ) );
	}
}

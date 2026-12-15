<?php
/**
 * Rule: a change with no known source
 *
 * @package EXT_SIA\Services\Anomalies\Rules
 */

namespace EXT_SIA\Services\Anomalies\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A stock change whose source could not be told (source "unknown"),
 * including changes the direct database check finds.
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies\Rules
 * @since 1.0.0
 */
class UnknownSource extends Rule {

	const ID = 'unknown_source';

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Change with no known source', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Check.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return array<string, mixed>|null
	 */
	public static function check( array $line ) {
		if ( 'unknown' !== $line['source'] || 0.0 === (float) $line['qty_change'] ) {
			return null;
		}
		return array(
			'product_id' => (int) $line['product_id'],
			'ledger_ids' => array( (int) $line['id'] ),
			'severity'   => 'direct_db' === $line['type'] ? 'critical' : 'warning',
			'details'    => array(
				'direct_db' => 'direct_db' === $line['type'],
				'change'    => (float) $line['qty_change'],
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
		$change = wc_format_decimal( isset( $details['change'] ) ? $details['change'] : 0, false, true );
		$change = ( (float) $change > 0 ? '+' : '' ) . $change;
		if ( ! empty( $details['direct_db'] ) ) {
			/* translators: %s: change */
			return sprintf( __( 'Stock changed by %s directly in the database (found by the background check).', 'stock-audit-for-woocommerce' ), $change );
		}
		/* translators: %s: change */
		return sprintf( __( 'Stock changed by %s and the source could not be identified.', 'stock-audit-for-woocommerce' ), $change );
	}
}

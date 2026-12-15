<?php
/**
 * Rule: a count differs by more than the set value
 *
 * @package EXT_SIA\Services\Anomalies\Rules
 */

namespace EXT_SIA\Services\Anomalies\Rules;

use EXT_SIA\Models\CountLines;
use EXT_SIA\Services\Anomalies\AnomalyRecorder;
use EXT_SIA\Services\Counts\CountSession;
use EXT_SIA\Services\Reports\VarianceReport;
use EXT_SIA\Services\SettingsReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Variance alert (SPEC 7.8): when a count is applied and its differences
 * at cost, in either direction, add up to more than "Variance alert above
 * value" (Counts settings; 0 = off). Evidence: the count's ledger lines
 * that changed stock. Runs on `ext_sia_count_applied`, not per line.
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies\Rules
 * @since 1.0.0
 */
class CountVariance extends Rule {

	const ID = 'count_variance';

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Count variance above limit', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Lines are not checked one by one.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return null
	 */
	public static function check( array $line ) {
		return null;
	}

	/**
	 * After a count is applied.
	 *
	 * @param int $count_id Count.
	 * @return int Flag id or 0.
	 */
	public static function onCount( $count_id ) {
		$limit = (float) SettingsReader::value( 'counts', 'variance_alert_value', 0 );
		if ( $limit <= 0 ) {
			return 0;
		}
		$totals = VarianceReport::totals( VarianceReport::filters( array( 'count' => array( (int) $count_id ) ) ) );
		if ( (float) $totals['cost_abs'] <= $limit || AnomalyRecorder::exists( self::ID, null, 'count:' . (int) $count_id ) ) {
			return 0;
		}
		global $wpdb;
		$table = CountLines::tableName();
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ledger_id FROM {$table} WHERE count_id = %d AND ledger_id IS NOT NULL ORDER BY id LIMIT 500", (int) $count_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
		$count = CountSession::find( (int) $count_id );
		return AnomalyRecorder::record(
			self::ID,
			null,
			$ids,
			'warning',
			array(
				'key'      => 'count:' . (int) $count_id,
				'count_id' => (int) $count_id,
				'title'    => $count ? $count->title : '',
				'cost'     => (float) $totals['cost'],
				'cost_abs' => (float) $totals['cost_abs'],
				'limit'    => $limit,
			)
		);
	}

	/**
	 * Sentence.
	 *
	 * @param array<string, mixed> $details Details.
	 * @return string
	 */
	public static function describe( array $details ) {
		$money = function ( $value ) {
			return wp_strip_all_tags( html_entity_decode( wc_price( $value ), ENT_QUOTES, 'UTF-8' ) );
		};
		/* translators: 1: count title, 2: amount, 3: limit */
		return sprintf( __( 'Count "%1$s" was off by %2$s at cost (limit %3$s).', 'stock-audit-for-woocommerce' ), isset( $details['title'] ) ? $details['title'] : '', $money( isset( $details['cost_abs'] ) ? $details['cost_abs'] : 0 ), $money( isset( $details['limit'] ) ? $details['limit'] : 0 ) );
	}
}

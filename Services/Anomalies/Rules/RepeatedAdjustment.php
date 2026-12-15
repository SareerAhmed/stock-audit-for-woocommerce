<?php
/**
 * Rule: repeated adjustments by one user on one product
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
 * One user adjusted (or edited by hand) the same product at least the set
 * number of times within the set window. One open flag per user and
 * product per window.
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies\Rules
 * @since 1.0.0
 */
class RepeatedAdjustment extends Rule {

	const ID = 'repeated_adjustment';

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Repeated adjustments', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Check.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return array<string, mixed>|null
	 */
	public static function check( array $line ) {
		if ( empty( $line['user_id'] ) || ! in_array( $line['type'], array( 'adjustment', 'manual' ), true ) ) {
			return null;
		}
		$count = max( 2, (int) self::setting( 'repeated_adjust_count', 3 ) );
		$hours = max( 1, (int) self::setting( 'repeated_adjust_hours', 24 ) );
		$since = gmdate( 'Y-m-d H:i:s', strtotime( $line['created_at'] . ' UTC' ) - $hours * HOUR_IN_SECONDS );
		global $wpdb;
		$table = Ledger::tableName();
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE product_id = %d AND user_id = %d AND type IN ('adjustment','manual') AND created_at >= %s AND created_at <= %s ORDER BY id", (int) $line['product_id'], (int) $line['user_id'], $since, $line['created_at'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; uses the product_created index.
		$key   = 'user:' . (int) $line['user_id'];
		if ( count( $ids ) < $count || AnomalyRecorder::exists( self::ID, (int) $line['product_id'], $key, $since ) ) {
			return null;
		}
		return array(
			'product_id' => (int) $line['product_id'],
			'ledger_ids' => array_map( 'intval', $ids ),
			'severity'   => 'warning',
			'details'    => array(
				'key'   => $key,
				'user'  => (int) $line['user_id'],
				'times' => count( $ids ),
				'hours' => $hours,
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
		$user = ! empty( $details['user'] ) ? get_userdata( (int) $details['user'] ) : null;
		/* translators: 1: user name, 2: times, 3: hours */
		return sprintf( __( '%1$s adjusted this product %2$d times within %3$d hours.', 'stock-audit-for-woocommerce' ), $user ? $user->display_name : __( 'A user', 'stock-audit-for-woocommerce' ), isset( $details['times'] ) ? $details['times'] : 0, isset( $details['hours'] ) ? $details['hours'] : 0 );
	}
}

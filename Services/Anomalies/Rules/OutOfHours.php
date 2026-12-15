<?php
/**
 * Rule: change outside business hours
 *
 * @package EXT_SIA\Services\Anomalies\Rules
 */

namespace EXT_SIA\Services\Anomalies\Rules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A change made by a staff member (not a customer order) outside the
 * business days and hours in the settings, in store time. A "to" before
 * "from" means hours across midnight.
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies\Rules
 * @since 1.0.0
 */
class OutOfHours extends Rule {

	const ID = 'out_of_hours';

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Change outside business hours', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Check.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return array<string, mixed>|null
	 */
	public static function check( array $line ) {
		if ( empty( $line['user_id'] ) || in_array( $line['type'], array_merge( self::ORDER_TYPES, array( 'setting' ) ), true ) || 0.0 === (float) $line['qty_change'] ) {
			return null;
		}
		$at = ( new \DateTimeImmutable( $line['created_at'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() );
		if ( self::inHours( $at ) ) {
			return null;
		}
		return array(
			'product_id' => (int) $line['product_id'],
			'ledger_ids' => array( (int) $line['id'] ),
			'severity'   => 'info',
			'details'    => array(
				'user' => (int) $line['user_id'],
				'at'   => $at->format( 'Y-m-d H:i' ),
			),
		);
	}

	/**
	 * Whether a store-time moment is within business days and hours.
	 *
	 * @param \DateTimeImmutable $at Moment in store time.
	 * @return bool
	 */
	public static function inHours( \DateTimeImmutable $at ) {
		$days = \EXT_SIA\Services\SettingsReader::jsonList( self::setting( 'business_days', array( '1', '2', '3', '4', '5' ) ) );
		$days = array_map( 'strval', $days );
		$from = self::minutes( self::setting( 'business_hours_from', '09:00' ), 9 * 60 );
		$to   = self::minutes( self::setting( 'business_hours_to', '18:00' ), 18 * 60 );
		$now  = (int) $at->format( 'G' ) * 60 + (int) $at->format( 'i' );
		$day  = $at->format( 'w' );
		if ( $from <= $to ) {
			return in_array( $day, $days, true ) && $now >= $from && $now < $to;
		}
		// Across midnight: the evening belongs to today, the early hours to yesterday.
		if ( $now >= $from ) {
			return in_array( $day, $days, true );
		}
		return $now < $to && in_array( $at->modify( '-1 day' )->format( 'w' ), $days, true );
	}

	/**
	 * Sentence.
	 *
	 * @param array<string, mixed> $details Details.
	 * @return string
	 */
	public static function describe( array $details ) {
		$user = ! empty( $details['user'] ) ? get_userdata( (int) $details['user'] ) : null;
		/* translators: 1: user name, 2: store date and time */
		return sprintf( __( '%1$s changed stock at %2$s, outside business hours.', 'stock-audit-for-woocommerce' ), $user ? $user->display_name : __( 'A user', 'stock-audit-for-woocommerce' ), isset( $details['at'] ) ? $details['at'] : '' );
	}

	/**
	 * "HH:MM" to minutes after midnight.
	 *
	 * @param mixed $value    Setting.
	 * @param int   $fallback When not a time.
	 * @return int
	 */
	private static function minutes( $value, $fallback ) {
		if ( preg_match( '/^(\d{1,2}):(\d{2})$/', trim( (string) $value ), $m ) && (int) $m[1] < 24 && (int) $m[2] < 60 ) {
			return (int) $m[1] * 60 + (int) $m[2];
		}
		return $fallback;
	}
}

<?php
/**
 * Date ranges in store time
 *
 * @package EXT_SIA\Utils
 */

namespace EXT_SIA\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class DateRange
 *
 * Turns store-time dates and named periods (this month, last quarter …)
 * into UTC boundaries for queries. The ledger stores UTC; people think in
 * store days, so a day runs from 00:00:00 to 23:59:59 store time.
 *
 * @package EXT_SIA
 * @subpackage Utils
 * @since 1.0.0
 */
class DateRange {

	/**
	 * Named periods.
	 */
	const PRESETS = array( 'today', 'this_week', 'last_week', 'this_month', 'last_month', 'this_quarter', 'last_quarter', 'this_year', 'last_year' );

	/**
	 * Store-time dates of a named period.
	 *
	 * @param string   $preset One of PRESETS.
	 * @param int|null $now    Unix time (tests).
	 * @return array<string, mixed> from, to ('Y-m-d'), or empty when unknown.
	 */
	public static function preset( $preset, $now = null ) {
		$today = ( new \DateTimeImmutable( '@' . ( null === $now ? time() : (int) $now ) ) )->setTimezone( wp_timezone() )->setTime( 0, 0 );
		$start = (int) get_option( 'start_of_week', 1 );
		switch ( $preset ) {
			case 'today':
				return self::pair( $today, $today );
			case 'this_week':
			case 'last_week':
				$back  = ( (int) $today->format( 'w' ) - $start + 7 ) % 7;
				$first = $today->modify( '-' . $back . ' days' );
				if ( 'last_week' === $preset ) {
					$first = $first->modify( '-7 days' );
				}
				return self::pair( $first, $first->modify( '+6 days' ) );
			case 'this_month':
				return self::pair( $today->modify( 'first day of this month' ), $today->modify( 'last day of this month' ) );
			case 'last_month':
				return self::pair( $today->modify( 'first day of last month' ), $today->modify( 'last day of last month' ) );
			case 'this_quarter':
			case 'last_quarter':
				$month = (int) $today->format( 'n' );
				$first = $today->setDate( (int) $today->format( 'Y' ), $month - ( ( $month - 1 ) % 3 ), 1 );
				if ( 'last_quarter' === $preset ) {
					$first = $first->modify( '-3 months' );
				}
				return self::pair( $first, $first->modify( '+3 months' )->modify( '-1 day' ) );
			case 'this_year':
				return self::pair( $today->setDate( (int) $today->format( 'Y' ), 1, 1 ), $today->setDate( (int) $today->format( 'Y' ), 12, 31 ) );
			case 'last_year':
				$year = (int) $today->format( 'Y' ) - 1;
				return self::pair( $today->setDate( $year, 1, 1 ), $today->setDate( $year, 12, 31 ) );
		}
		return array();
	}

	/**
	 * UTC moment a store day starts.
	 *
	 * @param string $date Store date 'Y-m-d'.
	 * @return string UTC 'Y-m-d H:i:s', or '' when not a date.
	 */
	public static function startUtc( $date ) {
		$day = self::day( $date );
		return $day ? $day->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : '';
	}

	/**
	 * UTC moment a store day ends (23:59:59).
	 *
	 * @param string $date Store date 'Y-m-d'.
	 * @return string UTC 'Y-m-d H:i:s', or '' when not a date.
	 */
	public static function endUtc( $date ) {
		$day = self::day( $date );
		return $day ? $day->setTime( 23, 59, 59 )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : '';
	}

	/**
	 * Today in store time.
	 *
	 * @return string 'Y-m-d'.
	 */
	public static function today() {
		return wp_date( 'Y-m-d' );
	}

	/**
	 * A store-time day, or null.
	 *
	 * @param string $date 'Y-m-d'.
	 * @return \DateTimeImmutable|null
	 */
	private static function day( $date ) {
		$date = trim( (string) $date );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return null;
		}
		$day = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		return $day && $day->format( 'Y-m-d' ) === $date ? $day : null;
	}

	/**
	 * Two days as 'Y-m-d'.
	 *
	 * @param \DateTimeImmutable $from From.
	 * @param \DateTimeImmutable $to   To.
	 * @return array<string, mixed>
	 */
	private static function pair( $from, $to ) {
		return array(
			'from' => $from->format( 'Y-m-d' ),
			'to'   => $to->format( 'Y-m-d' ),
		);
	}
}

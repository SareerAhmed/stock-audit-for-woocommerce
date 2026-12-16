<?php
/**
 * History retention
 *
 * @package EXT_SIA\Services\Retention
 */

namespace EXT_SIA\Services\Retention;

use EXT_SIA\Core\Scheduler;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PeriodTotals;
use EXT_SIA\Services\Reports\PeriodReport;
use EXT_SIA\Services\Reports\StockAsOf;
use EXT_SIA\Services\SettingsReader;
use EXT_SIA\Utils\DateRange;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class RetentionService
 *
 * "Keep history for a set period" (SPEC 7.11): ledger lines older than the
 * chosen number of months (at least 12) are summarised into monthly totals
 * per product and location (`ext_sia_period_totals`: opening, every kind of
 * movement, closing, in units and at cost) and then deleted, oldest month
 * first, one month at a time. Stock as of a date and the period report
 * read the totals for those months, so whole-month figures stay the same.
 * What is lost is the detail: single lines, reasons, users, and figures
 * inside a trimmed month. "Forever" (the default) trims nothing.
 *
 * Runs daily in the background (Action Scheduler `ext_sia_retention_run`),
 * a few months per run.
 *
 * @package EXT_SIA
 * @subpackage Services\Retention
 * @since 1.0.0
 */
class RetentionService {

	/**
	 * Hook.
	 */
	const HOOK = 'ext_sia_retention_run';

	/**
	 * Months handled per run; lines deleted per query.
	 */
	const MONTHS_PER_RUN = 3;
	const DELETE_BATCH   = 5000;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( 'admin_init', array( __CLASS__, 'maybeSchedule' ) );
	}

	/**
	 * Daily while retention is on.
	 *
	 * @return void
	 */
	public static function maybeSchedule() {
		if ( ! Scheduler::available() ) {
			return;
		}
		$on = (bool) self::months();
		if ( $on && ! Scheduler::has( self::HOOK ) ) {
			Scheduler::recurring( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK );
		} elseif ( ! $on && Scheduler::has( self::HOOK ) ) {
			Scheduler::cancel( self::HOOK );
		}
	}

	/**
	 * Months of detail to keep, or 0 when history is kept forever.
	 *
	 * @return int
	 */
	public static function months() {
		if ( 'limited' !== (string) SettingsReader::value( 'retention', 'retention_mode', 'forever' ) ) {
			return 0;
		}
		return max( 12, (int) SettingsReader::value( 'retention', 'retention_months', 24 ) );
	}

	/**
	 * First store day kept in detail ('Y-m-01').
	 *
	 * @param int      $months Months kept.
	 * @param int|null $now    Unix time (tests).
	 * @return string
	 */
	public static function keepFrom( $months, $now = null ) {
		$today = ( new \DateTimeImmutable( '@' . ( null === $now ? time() : (int) $now ) ) )->setTimezone( wp_timezone() );
		return $today->modify( 'first day of this month' )->modify( '-' . (int) $months . ' months' )->format( 'Y-m-01' );
	}

	/**
	 * Summarises and trims up to a few of the oldest months.
	 *
	 * @param int $limit Months this run.
	 * @return string[] Months trimmed ('Y-m').
	 */
	public static function run( $limit = self::MONTHS_PER_RUN ) {
		$months = self::months();
		if ( ! $months ) {
			return array();
		}
		$cutoff = DateRange::startUtc( self::keepFrom( $months ) );
		$done   = array();
		for ( $i = 0; $i < (int) $limit; $i++ ) {
			$month = self::oldestMonth( $cutoff );
			if ( ! $month ) {
				break;
			}
			self::trimMonth( $month );
			$done[] = $month;
		}
		return $done;
	}

	/**
	 * Oldest month (store time) with lines before the cutoff.
	 *
	 * @param string $cutoff UTC.
	 * @return string 'Y-m' or ''.
	 */
	public static function oldestMonth( $cutoff ) {
		global $wpdb;
		$table  = Ledger::tableName();
		$oldest = $wpdb->get_var( $wpdb->prepare( "SELECT MIN( created_at ) FROM {$table} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; created_at index.
		if ( ! $oldest ) {
			return '';
		}
		return ( new \DateTimeImmutable( $oldest, new \DateTimeZone( 'UTC' ) ) )->setTimezone( wp_timezone() )->format( 'Y-m' );
	}

	/**
	 * Writes a month's totals, checks them, and deletes its lines.
	 *
	 * @param string $month 'Y-m' (store time).
	 * @return int Rows written.
	 */
	public static function trimMonth( $month ) {
		global $wpdb;
		$first = $month . '-01';
		$last  = ( new \DateTimeImmutable( $first ) )->format( 'Y-m-t' );
		$start = DateRange::startUtc( $first );
		$end   = DateRange::endUtc( $last );

		$open  = StockAsOf::at( $start, false );
		$close = StockAsOf::at( $end, true );
		$moves = PeriodReport::movements( $start, $end );

		$ledger = Ledger::tableName();
		$counts = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT product_id, COALESCE( location_id, 0 ) AS loc, COUNT(*) AS n FROM {$ledger} WHERE created_at >= %s AND created_at <= %s GROUP BY product_id, loc", $start, $end ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
			$counts[ (int) $row->product_id . '|' . (int) $row->loc ] = (int) $row->n;
		}

		$table   = PeriodTotals::tableName();
		$written = 0;
		foreach ( $moves as $key => $buckets ) {
			list( $product, $location ) = array_map( 'intval', explode( '|', $key ) );
			$cell                       = PeriodReport::cell( isset( $open[ $key ] ) ? $open[ $key ] : null, isset( $close[ $key ] ) ? $close[ $key ] : null, $buckets );
			$row                        = array(
				'period'      => $month,
				'product_id'  => $product,
				'location_id' => $location,
				'cost_gaps'   => $cell['cost_gaps'] ? 1 : 0,
				'line_count'  => isset( $counts[ $key ] ) ? $counts[ $key ] : 0,
				'created_at'  => current_time( 'mysql', true ),
			);
			foreach ( array( 'opening', 'closing', 'unexplained' ) as $field ) {
				$row[ $field ]            = round( $cell[ $field ], 4 );
				$row[ $field . '_value' ] = round( $cell[ $field . '_value' ], 6 );
			}
			$row['revaluation_value'] = round( $cell['revaluation'], 6 );
			foreach ( array_keys( PeriodReport::BUCKETS ) as $bucket ) {
				$row[ $bucket ]            = round( $cell[ $bucket ], 4 );
				$row[ $bucket . '_value' ] = round( $cell[ $bucket . '_value' ], 6 );
			}
			$wpdb->replace( $table, $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; replace() prepares the values; writes are not cached.
			++$written;
		}

		// Delete the month's lines only after its totals are written.
		do {
			$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$ledger} WHERE created_at >= %s AND created_at <= %s LIMIT %d", $start, $end, self::DELETE_BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; retention, chosen in the settings.
		} while ( self::DELETE_BATCH === $deleted );

		/**
		 * Fires after a month of ledger lines was summarised and removed.
		 *
		 * @since 1.0.0
		 * @param string $month   'Y-m'.
		 * @param int    $written Summary rows.
		 */
		do_action( 'ext_sia_retention_month_trimmed', $month, $written );
		return $written;
	}
}

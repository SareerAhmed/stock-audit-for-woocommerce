<?php
/**
 * Scheduled reports
 *
 * @package EXT_SIA\Services\Export
 */

namespace EXT_SIA\Services\Export;

use EXT_SIA\Core\Scheduler;
use EXT_SIA\Models\ReportsSchedule;
use EXT_SIA\Utils\DateRange;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ScheduledReports
 *
 * Reports emailed on a schedule (SPEC 7.9), for example the monthly stock
 * reconciliation for the accountant. Each schedule names a report, a
 * format, filters, recipients (addresses and roles) and a frequency. It
 * covers the period that just ended: yesterday (daily), last week (weekly)
 * or last month (monthly); a valuation is the stock at the end of it.
 * Sent at 07:00 store time; an hourly Action Scheduler check
 * (`ext_sia_scheduled_reports_run`) sends what is due.
 *
 * @package EXT_SIA
 * @subpackage Services\Export
 * @since 1.0.0
 */
class ScheduledReports {

	/**
	 * Hook.
	 */
	const HOOK = 'ext_sia_scheduled_reports_run';

	/**
	 * Frequencies and the period each covers.
	 */
	const FREQUENCIES = array(
		'daily'   => 'yesterday',
		'weekly'  => 'last_week',
		'monthly' => 'last_month',
	);

	/**
	 * Attachments larger than this are sent as a download link instead.
	 */
	const MAX_ATTACHMENT = 8388608;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'runDue' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( 'admin_init', array( __CLASS__, 'maybeSchedule' ) );
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'emailClasses' ) );
	}

	/**
	 * Adds the email to WooCommerce.
	 *
	 * @param string[] $emails Email classes.
	 * @return array<string, mixed>
	 */
	public static function emailClasses( $emails ) {
		$emails['EXT_SIA_Scheduled_Report'] = new ScheduledReportEmail();
		return $emails;
	}

	/**
	 * Hourly check while any schedule exists.
	 *
	 * @return void
	 */
	public static function maybeSchedule() {
		if ( ! Scheduler::available() ) {
			return;
		}
		$has = (bool) self::all();
		if ( $has && ! Scheduler::has( self::HOOK ) ) {
			Scheduler::recurring( time() + 5 * MINUTE_IN_SECONDS, HOUR_IN_SECONDS, self::HOOK );
		} elseif ( ! $has && Scheduler::has( self::HOOK ) ) {
			Scheduler::cancel( self::HOOK );
		}
	}

	/**
	 * Creates a schedule.
	 *
	 * @param array<string, mixed> $input   report, format, frequency, filters, recipients (emails, roles).
	 * @param int                  $user_id Creator.
	 * @return object|\WP_Error
	 */
	public static function create( array $input, $user_id ) {
		$report     = isset( $input['report'] ) ? (string) $input['report'] : '';
		$format     = isset( $input['format'] ) ? (string) $input['format'] : 'csv';
		$frequency  = isset( $input['frequency'] ) ? (string) $input['frequency'] : 'monthly';
		$recipients = RecipientList::clean( isset( $input['recipients'] ) ? $input['recipients'] : array() );
		if ( ! in_array( $report, ExportBuilder::REPORTS, true ) || ! in_array( $format, ExportBuilder::FORMATS, true ) || ! isset( self::FREQUENCIES[ $frequency ] ) ) {
			return new \WP_Error( 'ext_sia_schedule_invalid', __( 'Choose a report, a format and how often.', 'stock-audit-for-woocommerce' ), array( 'status' => 400 ) );
		}
		if ( ! $recipients['emails'] && ! $recipients['roles'] ) {
			return new \WP_Error( 'ext_sia_schedule_recipients', __( 'Add at least one email address or role.', 'stock-audit-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$filters = ExportBuilder::cleanFilters( isset( $input['filters'] ) && is_array( $input['filters'] ) ? $input['filters'] : array() );
		unset( $filters['from'], $filters['to'], $filters['date'], $filters['after'], $filters['before'] );

		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table; insert() prepares the values.
			ReportsSchedule::tableName(),
			array(
				'report'     => $report,
				'filters'    => wp_json_encode( $filters ),
				'format'     => $format,
				'recipients' => wp_json_encode( $recipients ),
				'frequency'  => $frequency,
				'next_run'   => self::nextRun( $frequency ),
				'created_by' => (int) $user_id,
				'created_at' => current_time( 'mysql', true ),
			)
		);
		$id = (int) $wpdb->insert_id; // Before maybeSchedule(): Action Scheduler's insert would replace it.
		self::maybeSchedule();
		return self::find( $id );
	}

	/**
	 * Deletes a schedule.
	 *
	 * @param int $id Id.
	 * @return bool
	 */
	public static function delete( $id ) {
		global $wpdb;
		$done = (bool) $wpdb->delete( ReportsSchedule::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
		self::maybeSchedule();
		return $done;
	}

	/**
	 * Sends every schedule that is due.
	 *
	 * @return int Sent.
	 */
	public static function runDue() {
		global $wpdb;
		$table = ReportsSchedule::tableName();
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE next_run IS NOT NULL AND next_run <= %s ORDER BY next_run LIMIT 20", current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; next_run index.
		$sent  = 0;
		foreach ( $ids as $id ) {
			// Move next_run first, so a slow or failing send is not repeated every hour.
			$row = self::find( (int) $id );
			$wpdb->update( $table, array( 'next_run' => self::nextRun( $row->frequency ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
			$sent += true === self::send( (int) $id ) ? 1 : 0;
		}
		return $sent;
	}

	/**
	 * Builds and emails one schedule now.
	 *
	 * @param int $id Id.
	 * @return true|\WP_Error
	 * @throws \RuntimeException Caught inside: recorded as the schedule's last error.
	 */
	public static function send( $id ) {
		global $wpdb;
		$row = self::find( $id );
		if ( ! $row ) {
			return new \WP_Error( 'ext_sia_schedule_not_found', __( 'Schedule not found.', 'stock-audit-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$emails = RecipientList::emails( self::decode( $row->recipients ) );
		$result = true;
		$path   = '';
		$link   = '';
		try {
			if ( ! $emails ) {
				throw new \RuntimeException( __( 'No recipient has an email address.', 'stock-audit-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stored, escaped where shown.
			}
			$filters = array_merge( self::decode( $row->filters ), self::range( $row->frequency ) );
			$path    = ExportBuilder::dir() . 'scheduled-' . (int) $row->id . '-' . wp_generate_password( 12, false ) . '.' . $row->format;
			$rows    = ExportBuilder::buildFile( $row->report, $row->format, $filters, $path );
			if ( filesize( $path ) > self::MAX_ATTACHMENT ) {
				$link = self::keepAsExport( $row, $filters, $path, $rows );
			}
			$email = WC()->mailer()->get_emails()['EXT_SIA_Scheduled_Report'] ?? null;
			$sent  = $email instanceof ScheduledReportEmail && $email->trigger( $row, $emails, $filters, $link ? '' : $path, $link, $rows );
			if ( ! $sent ) {
				throw new \RuntimeException( __( 'The email could not be sent (is the email turned off under WooCommerce → Settings → Emails?).', 'stock-audit-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stored, escaped where shown.
			}
			$status = 'sent';
			$error  = null;
		} catch ( \Throwable $e ) {
			$status = 'failed';
			$error  = substr( $e->getMessage(), 0, 500 );
			$result = new \WP_Error( 'ext_sia_schedule_failed', $error, array( 'status' => 500 ) );
		}
		// The file is kept only when it became a download (too large to attach).
		if ( $path && ! $link && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
			ReportsSchedule::tableName(),
			array(
				'last_run'    => current_time( 'mysql', true ),
				'last_status' => $status,
				'last_error'  => $error,
			),
			array( 'id' => (int) $id )
		);
		return $result;
	}

	/**
	 * Store dates the schedule covers now.
	 *
	 * @param string $frequency Frequency.
	 * @return array<string, mixed> from, to, date.
	 */
	public static function range( $frequency ) {
		$preset = isset( self::FREQUENCIES[ $frequency ] ) ? self::FREQUENCIES[ $frequency ] : 'last_month';
		if ( 'yesterday' === $preset ) {
			$day   = wp_date( 'Y-m-d', time() - DAY_IN_SECONDS );
			$range = array(
				'from' => $day,
				'to'   => $day,
			);
		} else {
			$range = DateRange::preset( $preset );
		}
		$range['date'] = $range['to'];
		return $range;
	}

	/**
	 * Next send time: 07:00 store time on the next day, first day of the
	 * week or first of the month.
	 *
	 * @param string   $frequency Frequency.
	 * @param int|null $now       Unix time (tests).
	 * @return string UTC.
	 */
	public static function nextRun( $frequency, $now = null ) {
		$now  = null === $now ? time() : (int) $now;
		$next = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( wp_timezone() )->setTime( 7, 0 );
		if ( 'monthly' === $frequency ) {
			$next = $next->modify( 'first day of next month' );
		} else {
			$next = $next->modify( '+1 day' );
			if ( 'weekly' === $frequency ) {
				$start = (int) get_option( 'start_of_week', 1 );
				while ( (int) $next->format( 'w' ) !== $start ) {
					$next = $next->modify( '+1 day' );
				}
			}
		}
		return $next->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Every schedule.
	 *
	 * @return object[]
	 */
	public static function all() {
		global $wpdb;
		$table = ReportsSchedule::tableName();
		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table, no user values.
	}

	/**
	 * One schedule.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = ReportsSchedule::tableName();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
	}

	/**
	 * Schedule for the API.
	 *
	 * @param object $row Schedule.
	 * @return array<string, mixed>
	 */
	public static function present( $row ) {
		return array(
			'id'          => (int) $row->id,
			'report'      => (string) $row->report,
			'format'      => (string) $row->format,
			'frequency'   => (string) $row->frequency,
			'filters'     => self::decode( $row->filters ),
			'recipients'  => RecipientList::clean( self::decode( $row->recipients ) ),
			'next_run'    => $row->next_run ? mysql_to_rfc3339( $row->next_run ) : null,
			'last_run'    => $row->last_run ? mysql_to_rfc3339( $row->last_run ) : null,
			'last_status' => $row->last_status ? (string) $row->last_status : null,
			'last_error'  => $row->last_error ? (string) $row->last_error : null,
		);
	}

	/**
	 * A large file stays as a download for the schedule's creator.
	 *
	 * @param object               $row     Schedule.
	 * @param array<string, mixed> $filters Filters used.
	 * @param string               $path    File.
	 * @param int                  $rows    Rows.
	 * @return string Download page link (login needed).
	 */
	private static function keepAsExport( $row, array $filters, $path, $rows ) {
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table; insert() prepares the values.
			\EXT_SIA\Models\Exports::tableName(),
			array(
				'report'       => $row->report,
				'filters'      => wp_json_encode( $filters ),
				'format'       => $row->format,
				'status'       => 'done',
				'file_name'    => basename( $path ),
				'row_count'    => (int) $rows,
				'created_by'   => (int) $row->created_by,
				'created_at'   => current_time( 'mysql', true ),
				'completed_at' => current_time( 'mysql', true ),
				'expires_at'   => gmdate( 'Y-m-d H:i:s', time() + ExportBuilder::KEEP_DAYS * DAY_IN_SECONDS ),
			)
		);
		return admin_url( 'admin.php?page=ext-sia-tools#ext-sia-exports' );
	}

	/**
	 * JSON column to array.
	 *
	 * @param string|null $json JSON.
	 * @return array<string, mixed>
	 */
	private static function decode( $json ) {
		$value = json_decode( (string) $json, true );
		return is_array( $value ) ? $value : array();
	}
}

<?php
/**
 * Scheduled counts and staff notification
 *
 * @package EXT_SIA\Services\Counts
 */

namespace EXT_SIA\Services\Counts;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\Scheduler;
use EXT_SIA\Models\CountLines;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountScheduler
 *
 * A draft with `scheduled_for` is opened by Action Scheduler at that time
 * (SPEC 7.3). Whenever a count opens, scheduled or by hand, each assigned
 * counter gets the "Stock count opened" WooCommerce email; with nobody
 * assigned, the person who created it does.
 *
 * @package EXT_SIA\Services\Counts
 * @since 1.0.0
 */
class CountScheduler {

	/**
	 * Action Scheduler hook.
	 */
	const HOOK_OPEN = 'ext_sia_count_open_scheduled';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK_OPEN, array( __CLASS__, 'openScheduled' ) );
		add_action( 'ext_sia_count_opened', array( __CLASS__, 'notify' ), 10, 2 ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( 'ext_sia_count_cancelled', array( __CLASS__, 'unschedule' ) );
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'emailClasses' ) );
	}

	/**
	 * Adds the email to WooCommerce.
	 *
	 * @param string[] $emails Email classes.
	 * @return array<string, mixed>
	 */
	public static function emailClasses( $emails ) {
		$emails['EXT_SIA_Count_Opened'] = new CountOpenedEmail();
		return $emails;
	}

	/**
	 * Schedules a draft to open at a time.
	 *
	 * @param int $id        Count id.
	 * @param int $timestamp UTC timestamp.
	 * @return bool|\WP_Error
	 */
	public static function schedule( $id, $timestamp ) {
		$row = CountSession::find( $id );
		if ( ! $row ) {
			return CountSession::notFound();
		}
		if ( 'draft' !== $row->status ) {
			return CountSession::error( 'ext_sia_count_state', __( 'Only a draft can be scheduled.', 'stock-audit-for-woocommerce' ), 409 );
		}
		if ( $timestamp <= time() ) {
			return CountSession::error( 'ext_sia_count_schedule', __( 'Choose a date and time in the future.', 'stock-audit-for-woocommerce' ) );
		}
		if ( ! Scheduler::available() ) {
			return CountSession::error( 'ext_sia_count_schedule', __( 'Scheduling needs WooCommerce\'s Action Scheduler, which is not running.', 'stock-audit-for-woocommerce' ), 500 );
		}
		global $wpdb;
		$wpdb->update( \EXT_SIA\Models\Counts::tableName(), array( 'scheduled_for' => gmdate( 'Y-m-d H:i:s', (int) $timestamp ) ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
		Scheduler::at( (int) $timestamp, self::HOOK_OPEN, array( (int) $id ) );
		return true;
	}

	/**
	 * Action Scheduler callback: opens the draft if it is still a draft.
	 *
	 * @param int $id Count id.
	 * @return void
	 */
	public static function openScheduled( $id ) {
		$row = CountSession::find( (int) $id );
		if ( $row && 'draft' === $row->status ) {
			CountSession::open( (int) $id );
		}
	}

	/**
	 * Removes a waiting open.
	 *
	 * @param int $id Count id.
	 * @return void
	 */
	public static function unschedule( $id ) {
		Scheduler::cancel( self::HOOK_OPEN, array( (int) $id ) );
	}

	/**
	 * Emails the assigned counters of a count that just opened.
	 *
	 * @param int    $id  Count id.
	 * @param object $row Count.
	 * @return int Emails sent.
	 */
	public static function notify( $id, $row ) {
		if ( ! function_exists( 'WC' ) || ! WC()->mailer() ) {
			return 0;
		}
		global $wpdb;
		$table    = CountLines::tableName();
		$assigned = $wpdb->get_results( $wpdb->prepare( "SELECT assigned_to, COUNT(*) AS n FROM {$table} WHERE count_id = %d AND assigned_to IS NOT NULL GROUP BY assigned_to", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		$people   = array();
		foreach ( $assigned as $item ) {
			$people[ (int) $item->assigned_to ] = (int) $item->n;
		}
		if ( ! $people && $row->created_by && user_can( (int) $row->created_by, Capabilities::COUNT_STOCK ) ) {
			$people[ (int) $row->created_by ] = 0;
		}

		$emails = WC()->mailer()->get_emails();
		$email  = isset( $emails['EXT_SIA_Count_Opened'] ) && $emails['EXT_SIA_Count_Opened'] instanceof CountOpenedEmail ? $emails['EXT_SIA_Count_Opened'] : null;
		if ( ! $email ) {
			return 0;
		}
		$sent = 0;
		foreach ( $people as $user_id => $lines ) {
			if ( $email->trigger( $row, $user_id, $lines ) ) {
				++$sent;
			}
		}
		return $sent;
	}

	/**
	 * Reads a site-time date ("2026-12-20 08:00" or ISO 8601) as a UTC
	 * timestamp.
	 *
	 * @param string $value Date.
	 * @return int|null
	 */
	public static function parse( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return null;
		}
		try {
			$date = new \DateTimeImmutable( $value, wp_timezone() );
		} catch ( \Exception $e ) {
			return null;
		}
		return $date->getTimestamp();
	}
}

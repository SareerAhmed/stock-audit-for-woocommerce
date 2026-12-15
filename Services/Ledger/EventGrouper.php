<?php
/**
 * Event grouper
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

use EXT_SIA\Models\Events;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Groups the ledger lines of one request (a bulk edit, an import batch, a
 * CLI command) under one ext_sia_events row (SPEC 7.1).
 *
 * Order lines (sale, cancel, refund, order_edit) are already grouped by
 * order_id, so they get no event: checkout stays at one INSERT per order line
 * (SPEC 11.3 performance rule). The event row is created with the request's
 * first other line; its line_count is written once at shutdown.
 *
 * @package EXT_SIA\Services\Ledger
 * @since 1.0.0
 */
class EventGrouper {

	/**
	 * Types that are grouped by order instead of by event.
	 */
	const ORDER_TYPES = array( 'sale', 'cancel', 'refund', 'order_edit' );

	/**
	 * Current event id, or 0.
	 *
	 * @var int
	 */
	private static $eventId = 0;

	/**
	 * Lines added to the current event.
	 *
	 * @var int
	 */
	private static $lines = 0;

	/**
	 * Whether the shutdown flush is registered.
	 *
	 * @var bool
	 */
	private static $shutdownHooked = false;

	/**
	 * Event id for a new line, creating the request's event when needed.
	 *
	 * @param string $type     Ledger type.
	 * @param string $source   Ledger source.
	 * @param int    $user_id  User id.
	 * @param int    $order_id Order id, if the line belongs to an order.
	 * @return int|null Null for order lines.
	 */
	public static function eventFor( $type, $source, $user_id, $order_id = 0 ) {
		if ( $order_id || in_array( $type, self::ORDER_TYPES, true ) ) {
			return null;
		}

		if ( 0 === self::$eventId ) {
			global $wpdb;
			$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table; insert() prepares the values.
				Events::tableName(),
				array(
					'kind'       => $type,
					'source'     => $source,
					'user_id'    => (int) $user_id,
					'line_count' => 0,
					'created_at' => gmdate( 'Y-m-d H:i:s' ),
				),
				array( '%s', '%s', '%d', '%d', '%s' )
			);
			if ( ! $ok ) {
				return null;
			}
			self::$eventId = (int) $wpdb->insert_id;
			if ( ! self::$shutdownHooked ) {
				self::$shutdownHooked = true;
				add_action( 'shutdown', array( __CLASS__, 'flush' ) );
			}
		}

		++self::$lines;
		return self::$eventId;
	}

	/**
	 * Opens an event that outlives one request (an adjustment applied in
	 * background batches). Lines join it by passing `event_id` in the
	 * RequestContext; each batch adds its lines with bump().
	 *
	 * @param string $kind    Kind (ledger type).
	 * @param string $source  Source.
	 * @param int    $user_id User id.
	 * @return int Event id, 0 on failure.
	 */
	public static function open( $kind, $source, $user_id ) {
		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table; insert() prepares the values.
			Events::tableName(),
			array(
				'kind'       => (string) $kind,
				'source'     => (string) $source,
				'user_id'    => (int) $user_id,
				'line_count' => 0,
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%d', '%d', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Adds lines to an event opened with open().
	 *
	 * @param int $event_id Event id.
	 * @param int $lines    Lines added.
	 * @return void
	 */
	public static function bump( $event_id, $lines ) {
		if ( $event_id <= 0 || $lines <= 0 ) {
			return;
		}
		global $wpdb;
		$table = Events::tableName();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET line_count = line_count + %d WHERE id = %d", (int) $lines, (int) $event_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * Current event id (0 when none).
	 *
	 * @return int
	 */
	public static function currentId() {
		return self::$eventId;
	}

	/**
	 * Writes the line count of the current event and starts a new one.
	 * Called at shutdown, and between CLI / Action Scheduler batches.
	 *
	 * @return void
	 */
	public static function flush() {
		if ( self::$eventId > 0 ) {
			global $wpdb;
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
				Events::tableName(),
				array( 'line_count' => self::$lines ),
				array( 'id' => self::$eventId ),
				array( '%d' ),
				array( '%d' )
			);
		}
		self::$eventId = 0;
		self::$lines   = 0;
	}
}

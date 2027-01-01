<?php
/**
 * Count lifecycle, scans, recounts and approval
 *
 * @package EXT_SIA\Services\Counts
 */

namespace EXT_SIA\Services\Counts;

use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\CountScans;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Reasons\ReasonRepository;
use EXT_SIA\Services\SettingsReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountSession
 *
 * Lifecycle (SPEC 7.3): draft → open → counting (⇄ paused) → in_review
 * (recounts) → awaiting_approval → approved → applying → applied →
 * undoing → undone; cancelled from any state before applying.
 *
 * Line statuses: pending (not counted), counted, recount (asked for),
 * recounted, accepted, not_counted (still pending when counting finished).
 *
 * Counting while the store trades: every save of a line stores the live
 * stock at that moment (expected_at_count, or recount_expected for a
 * recount), so apply can write counted − expected as a delta.
 *
 * Several counters at once: each scan is stored once per client_uuid
 * (unique key), lines are created with INSERT … ON DUPLICATE KEY UPDATE on
 * (count_id, product_id), and tally scans add in SQL, so concurrent scans
 * are never lost or counted twice.
 *
 * @package EXT_SIA\Services\Counts
 * @since 1.0.0
 */
class CountSession {

	/**
	 * States in which counters may scan first counts.
	 */
	const COUNTING_STATES = array( 'open', 'counting' );

	/**
	 * States a count can be cancelled from.
	 */
	const CANCELLABLE = array( 'draft', 'open', 'counting', 'paused', 'in_review', 'awaiting_approval', 'approved' );

	/*
	 * ------------------------------------------------------------------
	 * Create.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Creates a draft count with its lines.
	 *
	 * @param array<string, mixed> $input   title, kind, scope, blind, note, sections ({ product_id: section }),
	 *                       assign_to (user id for every line), scheduled_for (site time; opens then),
	 *                       open (bool: open now).
	 * @param int                  $user_id Creator.
	 * @return object|\WP_Error Count row.
	 */
	public static function create( array $input, $user_id ) {
		$when = null;
		if ( ! empty( $input['scheduled_for'] ) ) {
			$when = CountScheduler::parse( $input['scheduled_for'] );
			if ( null === $when || $when <= time() ) {
				return self::error( 'ext_sia_count_schedule', __( 'Choose a date and time in the future.', 'stock-audit-for-woocommerce' ) );
			}
		}
		$assign = isset( $input['assign_to'] ) ? absint( $input['assign_to'] ) : 0;
		if ( $assign && ! user_can( $assign, \EXT_SIA\Core\Capabilities::COUNT_STOCK ) ) {
			return self::error( 'ext_sia_count_assignee', __( 'This person cannot count stock.', 'stock-audit-for-woocommerce' ) );
		}
		$kind  = isset( $input['kind'] ) && in_array( $input['kind'], CountBuilder::KINDS, true ) ? $input['kind'] : 'full';
		$scope = CountBuilder::sanitizeScope( isset( $input['scope'] ) ? (array) $input['scope'] : array() );
		if ( 'cycle' === $kind && empty( $scope['product'] ) ) {
			return self::error( 'ext_sia_count_scope', __( 'A cycle count needs its list of products.', 'stock-audit-for-woocommerce' ) );
		}
		$built = CountBuilder::build( $kind, $scope );
		if ( ! $built['ids'] ) {
			return self::error( 'ext_sia_count_empty', __( 'No products that track stock match this count.', 'stock-audit-for-woocommerce' ) );
		}

		$title = isset( $input['title'] ) ? trim( sanitize_text_field( (string) $input['title'] ) ) : '';
		if ( '' === $title ) {
			/* translators: %s: date */
			$title = sprintf( __( 'Stock count %s', 'stock-audit-for-woocommerce' ), wp_date( get_option( 'date_format' ) ) );
		}
		$note = isset( $input['note'] ) ? sanitize_textarea_field( (string) $input['note'] ) : '';
		if ( '' !== $built['note'] ) {
			$note = trim( $note . "\n" . $built['note'] );
		}

		global $wpdb;
		$ok = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table; insert() prepares the values.
			Counts::tableName(),
			array(
				'title'       => substr( $title, 0, 191 ),
				'kind'        => $kind,
				'scope'       => wp_json_encode( $scope ),
				'location_id' => ! empty( $scope['location'] ) ? (int) $scope['location'] : null,
				'blind'       => empty( $input['blind'] ) ? 0 : 1,
				'status'      => 'draft',
				'note'        => $note,
				'line_count'  => count( $built['ids'] ),
				'created_by'  => (int) $user_id,
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%s' )
		);
		if ( ! $ok ) {
			return self::error( 'ext_sia_count_not_saved', __( 'The count could not be saved.', 'stock-audit-for-woocommerce' ), 500 );
		}
		$id       = (int) $wpdb->insert_id;
		$sections = isset( $input['sections'] ) && is_array( $input['sections'] ) ? $input['sections'] : array();
		$table    = CountLines::tableName();
		foreach ( array_chunk( $built['ids'], 500 ) as $chunk ) {
			$values = array();
			$args   = array();
			foreach ( $chunk as $product_id ) {
				$section  = isset( $sections[ $product_id ] ) ? substr( sanitize_text_field( (string) $sections[ $product_id ] ), 0, 64 ) : '';
				$values[] = '(%d, %d, %s, %s)';
				array_push( $args, $id, $product_id, $section, 'pending' );
			}
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (count_id, product_id, section, status) VALUES " . implode( ',', $values ), $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin table; one placeholder group per line.
		}
		if ( $assign ) {
			self::assign( $id, $assign, array() );
		}
		if ( null !== $when ) {
			$scheduled = CountScheduler::schedule( $id, $when );
			if ( is_wp_error( $scheduled ) ) {
				return $scheduled;
			}
		} elseif ( ! empty( $input['open'] ) ) {
			return self::open( $id );
		}
		return self::find( $id );
	}

	/*
	 * ------------------------------------------------------------------
	 * Lifecycle.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Opens a draft for counting.
	 *
	 * @param int $id Count id.
	 * @return object|\WP_Error
	 */
	public static function open( $id ) {
		$row = self::move( $id, array( 'draft' ), 'open', array( 'opened_at' => gmdate( 'Y-m-d H:i:s' ) ), __( 'Only a draft can be opened.', 'stock-audit-for-woocommerce' ) );
		if ( ! is_wp_error( $row ) ) {
			/**
			 * Fires when a count opens for counting (scheduled or by hand).
			 * CountScheduler emails the assigned counters.
			 *
			 * @since 1.0.0
			 * @param int    $id  Count id.
			 * @param object $row Count.
			 */
			do_action( 'ext_sia_count_opened', (int) $id, $row );
		}
		return $row;
	}

	/**
	 * Pauses counting: scans are refused until resumed.
	 *
	 * @param int $id Count id.
	 * @return object|\WP_Error
	 */
	public static function pause( $id ) {
		return self::move( $id, array( 'open', 'counting' ), 'paused', array(), __( 'Only a count being counted can be paused.', 'stock-audit-for-woocommerce' ) );
	}

	/**
	 * Resumes a paused count.
	 *
	 * @param int $id Count id.
	 * @return object|\WP_Error
	 */
	public static function resume( $id ) {
		return self::move( $id, array( 'paused' ), 'counting', array(), __( 'Only a paused count can be resumed.', 'stock-audit-for-woocommerce' ) );
	}

	/**
	 * Cancels a count. Nothing changes in stock.
	 *
	 * @param int $id Count id.
	 * @return object|\WP_Error
	 */
	public static function cancel( $id ) {
		$row = self::move( $id, self::CANCELLABLE, 'cancelled', array(), __( 'This count can no longer be cancelled.', 'stock-audit-for-woocommerce' ) );
		if ( ! is_wp_error( $row ) ) {
			/**
			 * Fires when a count is cancelled.
			 *
			 * @since 1.0.0
			 * @param int $id Count id.
			 */
			do_action( 'ext_sia_count_cancelled', (int) $id );
		}
		return $row;
	}

	/**
	 * Ends counting: lines never counted become not_counted, lines that
	 * differ by more than the tolerance are sent for recount. Goes to
	 * in_review when recounts are needed, else awaiting_approval.
	 *
	 * @param int $id Count id.
	 * @return object|\WP_Error
	 */
	public static function finish( $id ) {
		$row = self::find( $id );
		if ( ! $row ) {
			return self::notFound();
		}
		if ( ! in_array( $row->status, array( 'open', 'counting', 'paused' ), true ) ) {
			return self::error( 'ext_sia_count_state', __( 'Counting has already finished for this count.', 'stock-audit-for-woocommerce' ), 409 );
		}
		if ( ! self::transition( $id, $row->status, 'finishing' ) ) {
			return self::error( 'ext_sia_count_state', __( 'This count changed in the meantime. Reload and try again.', 'stock-audit-for-woocommerce' ), 409 );
		}

		global $wpdb;
		$table = CountLines::tableName();
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'not_counted' WHERE count_id = %d AND status = 'pending'", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.

		if ( self::recountEnabled() ) {
			$tolerance = self::tolerance();
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'recount' WHERE count_id = %d AND status = 'counted' AND ABS( counted_qty - expected_at_count ) > %f", $id, $tolerance ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		}
		$next = self::hasLines( $id, 'recount' ) ? 'in_review' : 'awaiting_approval';
		self::transition( $id, 'finishing', $next, array( 'finished_at' => gmdate( 'Y-m-d H:i:s' ) ) );
		return self::find( $id );
	}

	/*
	 * ------------------------------------------------------------------
	 * Scans.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Records a scan or a typed quantity.
	 *
	 * @param int                  $id      Count id.
	 * @param int                  $user_id Counter.
	 * @param array<string, mixed> $args    client_uuid, code | product_id | line_id, qty, mode (add = tally / add a number;
	 *                       set = this is the quantity), device.
	 * @return array<string, mixed>|\WP_Error line (counter view), duplicate (bool).
	 */
	public static function scan( $id, $user_id, array $args ) {
		global $wpdb;
		$row = self::find( $id );
		if ( ! $row ) {
			return self::notFound();
		}
		if ( 'paused' === $row->status ) {
			return self::error( 'ext_sia_count_paused', __( 'This count is paused. Scans are not saved until it is resumed.', 'stock-audit-for-woocommerce' ), 409 );
		}
		if ( ! in_array( $row->status, array( 'open', 'counting', 'in_review' ), true ) ) {
			return self::error( 'ext_sia_count_closed', __( 'This count is not open for counting.', 'stock-audit-for-woocommerce' ), 409 );
		}

		$mode = isset( $args['mode'] ) && 'set' === $args['mode'] ? 'set' : 'add';
		$qty  = isset( $args['qty'] ) && is_numeric( $args['qty'] ) ? (float) wc_stock_amount( $args['qty'] ) : 1.0;
		if ( $qty < 0 || ( 'add' === $mode && 0.0 === $qty ) ) {
			return self::error( 'ext_sia_count_qty', __( 'Enter a quantity of 0 or more.', 'stock-audit-for-woocommerce' ) );
		}

		$line = self::resolveLine( $row, $args );
		if ( is_wp_error( $line ) ) {
			return $line;
		}

		// One row per client scan: a retry from the offline queue is stored once.
		$uuid = isset( $args['client_uuid'] ) ? substr( preg_replace( '/[^A-Za-z0-9\-_]/', '', (string) $args['client_uuid'] ), 0, 64 ) : '';
		if ( '' === $uuid ) {
			$uuid = wp_generate_uuid4();
		}
		$scans    = CountScans::tableName();
		$inserted = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; INSERT IGNORE on the unique (count_id, client_uuid) key is the duplicate guard.
			$wpdb->prepare(
				"INSERT IGNORE INTO {$scans} (count_id, line_id, code, qty, user_id, device, client_uuid, created_at) VALUES (%d, %d, %s, %f, %d, %s, %s, %s)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
				$id,
				$line->id,
				substr( sanitize_text_field( (string) ( $args['code'] ?? '' ) ), 0, 191 ),
				'set' === $mode ? -1 - $qty : $qty,
				$user_id,
				substr( sanitize_text_field( (string) ( $args['device'] ?? '' ) ), 0, 64 ),
				$uuid,
				gmdate( 'Y-m-d H:i:s' )
			)
		);
		if ( ! $inserted ) {
			return array(
				'line'      => self::counterLine( self::line( $line->id ), $row ),
				'duplicate' => true,
			);
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		// At a location (Multi Locations) the count expects that location's stock.
		$expected = $row->location_id ? \EXT_SIA\Services\Adjustments\StockChanger::stockAt( (int) $line->product_id, (int) $row->location_id ) : self::liveStock( (int) $line->product_id );
		$table    = CountLines::tableName();
		$fresh    = self::line( $line->id );

		if ( in_array( $fresh->status, array( 'recount', 'recounted' ), true ) ) {
			if ( self::secondCounter() && (int) $fresh->counted_by === (int) $user_id ) {
				$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Undo the scan row of a refused recount.
					$scans,
					array(
						'count_id'    => $id,
						'client_uuid' => $uuid,
					)
				);
				return self::error( 'ext_sia_count_second_counter', __( 'This line must be recounted by someone other than the first counter.', 'stock-audit-for-woocommerce' ), 409 );
			}
			$set = 'set' === $mode ? $wpdb->prepare( 'recount_qty = %f', $qty ) : $wpdb->prepare( 'recount_qty = COALESCE(recount_qty, 0) + %f', $qty );
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET {$set}, recount_by = %d, recount_expected = %f, recount_at = %s, status = 'recounted' WHERE id = %d", $user_id, $expected, $now, $line->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; $set is prepared above.
			if ( 'in_review' === $row->status && ! self::hasLines( $id, 'recount' ) ) {
				self::transition( $id, 'in_review', 'awaiting_approval' );
			}
		} else {
			if ( 'in_review' === $row->status ) {
				$wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Undo the scan row of a refused scan.
					$scans,
					array(
						'count_id'    => $id,
						'client_uuid' => $uuid,
					)
				);
				return self::error( 'ext_sia_count_review', __( 'Counting has finished; only lines sent for recount can be counted now.', 'stock-audit-for-woocommerce' ), 409 );
			}
			$set = 'set' === $mode ? $wpdb->prepare( 'counted_qty = %f', $qty ) : $wpdb->prepare( 'counted_qty = COALESCE(counted_qty, 0) + %f', $qty );
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET {$set}, counted_by = %d, expected_at_count = %f, counted_at = %s, status = 'counted' WHERE id = %d", $user_id, $expected, $now, $line->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; $set is prepared above.
			if ( 'open' === $row->status ) {
				self::transition( $id, 'open', 'counting' );
			}
		}

		return array(
			'line'      => self::counterLine( self::line( $line->id ), self::find( $id ) ),
			'duplicate' => false,
		);
	}

	/**
	 * Finds or adds the line a scan is for.
	 *
	 * @param object               $count Count.
	 * @param array<string, mixed> $args  code | product_id | line_id.
	 * @return object|\WP_Error
	 */
	private static function resolveLine( $count, array $args ) {
		global $wpdb;
		$table = CountLines::tableName();
		if ( ! empty( $args['line_id'] ) ) {
			$line = self::line( (int) $args['line_id'] );
			if ( ! $line || (int) $line->count_id !== (int) $count->id ) {
				return self::error( 'ext_sia_count_line', __( 'This line is not part of the count.', 'stock-audit-for-woocommerce' ), 404 );
			}
			return $line;
		}

		$product_id = ! empty( $args['product_id'] ) ? absint( $args['product_id'] ) : 0;
		$code       = isset( $args['code'] ) ? (string) $args['code'] : '';
		if ( ! $product_id && '' !== trim( $code ) ) {
			$product_id = AdjustmentService::findByCode( $code );
		}
		$product = $product_id ? wc_get_product( $product_id ) : null;
		if ( ! $product ) {
			return '' !== trim( $code )
				/* translators: %s: scanned code */
				? self::error( 'ext_sia_code_not_found', sprintf( __( 'No product has the code "%s".', 'stock-audit-for-woocommerce' ), sanitize_text_field( $code ) ), 404 )
				: self::error( 'ext_sia_count_line', __( 'Product not found.', 'stock-audit-for-woocommerce' ), 404 );
		}
		$owner_id = (int) $product->get_stock_managed_by_id();
		$owner    = $owner_id === $product->get_id() ? $product : wc_get_product( $owner_id );
		if ( ! $owner || ! $owner->managing_stock() ) {
			return self::error( 'ext_sia_not_managed', __( 'This product does not track stock.', 'stock-audit-for-woocommerce' ), 400 );
		}

		$line_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE count_id = %d AND product_id = %d", $count->id, $owner_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		if ( ! $line_id ) {
			if ( 'in_review' === $count->status ) {
				return self::error( 'ext_sia_count_review', __( 'Counting has finished; only lines sent for recount can be counted now.', 'stock-audit-for-woocommerce' ), 409 );
			}
			// Found on the shelf but not on the list: add it. The unique key makes
			// two counters adding the same product at once end with one line.
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (count_id, product_id, section, status) VALUES (%d, %d, %s, 'pending') ON DUPLICATE KEY UPDATE id = id", $count->id, $owner_id, 'added' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
			$counts = Counts::tableName();
			$wpdb->query( $wpdb->prepare( "UPDATE {$counts} SET line_count = ( SELECT COUNT(*) FROM {$table} WHERE count_id = %d ) WHERE id = %d", $count->id, $count->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table names from class constants.
			$line_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE count_id = %d AND product_id = %d", $count->id, $owner_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		}
		return self::line( $line_id );
	}

	/*
	 * ------------------------------------------------------------------
	 * Assignment and approval.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Assigns lines to a counter (0 = unassigned).
	 *
	 * @param int                  $id      Count id.
	 * @param int                  $user_id Counter, 0 to clear.
	 * @param array<string, mixed> $which   line_ids (int[]) or section (string); empty = every line.
	 * @return int|\WP_Error Lines changed.
	 */
	public static function assign( $id, $user_id, array $which ) {
		global $wpdb;
		$row = self::find( $id );
		if ( ! $row ) {
			return self::notFound();
		}
		if ( in_array( $row->status, array( 'applying', 'applied', 'undoing', 'undone', 'cancelled' ), true ) ) {
			return self::error( 'ext_sia_count_state', __( 'This count is closed.', 'stock-audit-for-woocommerce' ), 409 );
		}
		if ( $user_id && ! user_can( (int) $user_id, \EXT_SIA\Core\Capabilities::COUNT_STOCK ) ) {
			return self::error( 'ext_sia_count_assignee', __( 'This person cannot count stock.', 'stock-audit-for-woocommerce' ) );
		}
		$table  = CountLines::tableName();
		$value  = $user_id ? (int) $user_id : null;
		$where  = $wpdb->prepare( 'count_id = %d', $id );
		$ids    = array_filter( array_map( 'absint', (array) ( $which['line_ids'] ?? array() ) ) );
		$assign = null === $value ? 'assigned_to = NULL' : $wpdb->prepare( 'assigned_to = %d', $value );
		if ( $ids ) {
			$where .= ' AND id IN (' . implode( ',', $ids ) . ')';
		} elseif ( isset( $which['section'] ) && '' !== $which['section'] ) {
			$where .= $wpdb->prepare( ' AND section = %s', sanitize_text_field( (string) $which['section'] ) );
		}
		return (int) $wpdb->query( "UPDATE {$table} SET {$assign} WHERE {$where}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Parts prepared above; ids are absint.
	}

	/**
	 * Approves counted lines, and sends others back for recount. When every
	 * counted line is accepted, the count is approved and can be applied.
	 *
	 * @param int                  $id      Count id.
	 * @param int                  $user_id Approver.
	 * @param array<string, mixed> $args    accept (int[] or 'all'), send_back (int[]), reasons ({ line_id: reason }),
	 *                       reason (default for accepted differences).
	 * @return object|\WP_Error
	 */
	public static function approve( $id, $user_id, array $args ) {
		global $wpdb;
		$row = self::find( $id );
		if ( ! $row ) {
			return self::notFound();
		}
		if ( ! in_array( $row->status, array( 'awaiting_approval', 'in_review' ), true ) ) {
			return self::error( 'ext_sia_count_state', __( 'Only a count whose counting has finished can be approved.', 'stock-audit-for-woocommerce' ), 409 );
		}

		$default = ReasonRepository::resolve( $args['reason'] ?? 'count-correction' );
		$default = $default ? (int) $default->id : null;
		$reasons = isset( $args['reasons'] ) && is_array( $args['reasons'] ) ? $args['reasons'] : array();
		$table   = CountLines::tableName();

		$back = array_filter( array_map( 'absint', (array) ( $args['send_back'] ?? array() ) ) );
		if ( $back ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'recount', recount_qty = NULL, recount_by = NULL, recount_expected = NULL, recount_at = NULL WHERE count_id = %d AND status IN ('counted','recounted') AND id IN (" . implode( ',', $back ) . ')', $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; ids are absint.
		}

		$accept = $args['accept'] ?? array();
		if ( 'all' === $accept ) {
			$accept = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE count_id = %d AND status IN ('counted','recounted')", $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		}
		foreach ( array_diff( array_filter( array_map( 'absint', (array) $accept ) ), $back ) as $line_id ) {
			$reason = $default;
			if ( isset( $reasons[ $line_id ] ) ) {
				$chosen = ReasonRepository::resolve( $reasons[ $line_id ] );
				$reason = $chosen ? (int) $chosen->id : $default;
			}
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'accepted', reason_id = %d WHERE id = %d AND count_id = %d AND status IN ('counted','recounted')", (int) $reason, $line_id, $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		}

		if ( self::hasLines( $id, 'recount' ) ) {
			self::transition( $id, $row->status, 'in_review' );
		} elseif ( ! self::hasLines( $id, 'counted' ) && ! self::hasLines( $id, 'recounted' ) ) {
			if ( ! self::hasLines( $id, 'accepted' ) ) {
				return self::error( 'ext_sia_count_nothing', __( 'No counted lines to approve.', 'stock-audit-for-woocommerce' ) );
			}
			self::transition( $id, $row->status, 'approved', array( 'approved_by' => (int) $user_id ) );
		} elseif ( 'in_review' === $row->status ) {
			self::transition( $id, 'in_review', 'awaiting_approval' );
		}
		return self::find( $id );
	}

	/*
	 * ------------------------------------------------------------------
	 * Reading.
	 * ------------------------------------------------------------------
	 */

	/**
	 * One count.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Counts::tableName();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * A count a user may see: approvers see every count; counters see the
	 * counts they created and the counts they may work on (see query()).
	 * Used by the REST API and the count screen.
	 *
	 * @param int $id      Count id.
	 * @param int $user_id User.
	 * @return object|\WP_Error
	 */
	public static function visibleTo( $id, $user_id ) {
		$row = self::find( $id );
		if ( ! $row || ! $user_id ) {
			return self::notFound();
		}
		if ( user_can( (int) $user_id, \EXT_SIA\Core\Capabilities::APPROVE ) ) {
			return $row;
		}
		$found = self::query(
			array(
				'id'       => (int) $row->id,
				'for_user' => (int) $user_id,
			)
		);
		return $found['total'] ? $row : self::notFound();
	}

	/**
	 * One line.
	 *
	 * @param int $line_id Line id.
	 * @return object|null
	 */
	public static function line( $line_id ) {
		global $wpdb;
		$table = CountLines::tableName();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $line_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * Lines of a count, paged.
	 *
	 * @param int                  $id   Count id.
	 * @param array<string, mixed> $args status (string[]), section, assigned_to (int; -1 = mine or unassigned for user),
	 *                    user_id, page, per_page.
	 * @return array<string, mixed> items, total.
	 */
	public static function lines( $id, array $args = array() ) {
		global $wpdb;
		$table  = CountLines::tableName();
		$where  = array( $wpdb->prepare( 'count_id = %d', $id ) );
		$status = array_filter( array_map( 'sanitize_key', (array) ( $args['status'] ?? array() ) ) );
		if ( $status ) {
			$where[] = "status IN ('" . implode( "','", array_map( 'esc_sql', $status ) ) . "')";
		}
		if ( isset( $args['section'] ) && '' !== $args['section'] ) {
			$where[] = $wpdb->prepare( 'section = %s', (string) $args['section'] );
		}
		if ( ! empty( $args['mine'] ) ) {
			$where[] = $wpdb->prepare( '( assigned_to IS NULL OR assigned_to = %d )', (int) $args['user_id'] );
		}
		$per_page = max( 1, min( 500, (int) ( $args['per_page'] ?? 100 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$sql      = implode( ' AND ', $where );
		$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$sql}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Parts prepared above.
		$items    = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$sql} ORDER BY section, id LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Parts prepared above.
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * A line as a counter may see it. In blind mode nothing about expected
	 * or current stock is included (SPEC 7.3 acceptance).
	 *
	 * @param object $line  Line.
	 * @param object $count Count.
	 * @return array<string, mixed>
	 */
	public static function counterLine( $line, $count ) {
		$product = wc_get_product( (int) $line->product_id );
		$recount = in_array( $line->status, array( 'recount', 'recounted' ), true );
		$out     = array(
			'id'          => (int) $line->id,
			'product_id'  => (int) $line->product_id,
			'name'        => $product ? wp_strip_all_tags( $product->get_name() ) : '#' . (int) $line->product_id,
			'sku'         => $product ? (string) $product->get_sku( 'edit' ) : '',
			'image'       => $product && $product->get_image_id() ? (string) wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' ) : '',
			'section'     => (string) $line->section,
			'assigned_to' => $line->assigned_to ? (int) $line->assigned_to : null,
			'status'      => (string) $line->status,
			'recount'     => $recount,
			'counted_qty' => $recount
				? ( null === $line->recount_qty ? null : (float) $line->recount_qty )
				: ( null === $line->counted_qty ? null : (float) $line->counted_qty ),
		);
		if ( ! (int) $count->blind ) {
			$out['stock_quantity'] = $product && $product->managing_stock() ? (float) $product->get_stock_quantity( 'edit' ) : null;
		}
		return $out;
	}

	/**
	 * Final quantity and change of a line: the recount wins over the first
	 * count, each against the stock at the moment it was counted.
	 *
	 * @param object $line Line.
	 * @return array<string, mixed> counted, expected, change (all null when not counted).
	 */
	public static function outcome( $line ) {
		if ( null !== $line->recount_qty ) {
			$counted  = (float) $line->recount_qty;
			$expected = (float) $line->recount_expected;
		} elseif ( null !== $line->counted_qty ) {
			$counted  = (float) $line->counted_qty;
			$expected = (float) $line->expected_at_count;
		} else {
			return array(
				'counted'  => null,
				'expected' => null,
				'change'   => null,
			);
		}
		return array(
			'counted'  => $counted,
			'expected' => $expected,
			'change'   => $counted - $expected,
		);
	}

	/**
	 * Counts, newest first.
	 *
	 * @param array<string, mixed> $args status (string[]), id, for_user (int: only counts this counter may see), page, per_page.
	 * @return array<string, mixed> items, total.
	 */
	public static function query( array $args ) {
		global $wpdb;
		$table  = Counts::tableName();
		$lines  = CountLines::tableName();
		$where  = array( '1=1' );
		$status = array_filter( array_map( 'sanitize_key', (array) ( $args['status'] ?? array() ) ) );
		if ( $status ) {
			$where[] = "c.status IN ('" . implode( "','", array_map( 'esc_sql', $status ) ) . "')";
		}
		if ( ! empty( $args['id'] ) ) {
			$where[] = $wpdb->prepare( 'c.id = %d', (int) $args['id'] );
		}
		if ( ! empty( $args['for_user'] ) ) {
			// A counter sees counts they created, and counts being counted
			// that have no assignments or some lines assigned to them.
			$where[] = $wpdb->prepare( "( c.created_by = %d OR ( c.status IN ('open','counting','paused','in_review') AND ( NOT EXISTS ( SELECT 1 FROM {$lines} l WHERE l.count_id = c.id AND l.assigned_to IS NOT NULL ) OR EXISTS ( SELECT 1 FROM {$lines} l2 WHERE l2.count_id = c.id AND l2.assigned_to = %d ) ) ) )", (int) $args['for_user'], (int) $args['for_user'] ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		}
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$sql      = implode( ' AND ', $where );
		$total    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} c WHERE {$sql}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Parts prepared above.
		$items    = $wpdb->get_results( $wpdb->prepare( "SELECT c.* FROM {$table} c WHERE {$sql} ORDER BY c.id DESC LIMIT %d OFFSET %d", $per_page, ( $page - 1 ) * $per_page ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Parts prepared above.
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Section names of a count.
	 *
	 * @param int $id Count id.
	 * @return string[]
	 */
	public static function sections( $id ) {
		global $wpdb;
		$table = CountLines::tableName();
		return $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT section FROM {$table} WHERE count_id = %d AND section <> '' ORDER BY section", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * Line totals per status.
	 *
	 * @param int $id Count id.
	 * @return array<string, mixed> status => lines.
	 */
	public static function progress( $id ) {
		global $wpdb;
		$table = CountLines::tableName();
		$out   = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM {$table} WHERE count_id = %d GROUP BY status", $id ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
			$out[ $row->status ] = (int) $row->n;
		}
		return $out;
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Live stock as stored (no object cache), so the expected quantity is the
	 * one at this moment even while other requests sell.
	 *
	 * @param int $product_id Stock owner.
	 * @return float
	 */
	public static function liveStock( $product_id ) {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock' LIMIT 1", $product_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must read the stored value at this moment, not a cached one.
		return is_numeric( $value ) ? (float) $value : 0.0;
	}

	/**
	 * Whether recounts are asked for.
	 *
	 * @return bool
	 */
	public static function recountEnabled() {
		return \EXT_SIA\Services\Flag::isOn( SettingsReader::value( 'counts', 'recount_enabled', true ) );
	}

	/**
	 * Difference (units) allowed before a recount.
	 *
	 * @return float
	 */
	public static function tolerance() {
		return max( 0.0, (float) SettingsReader::value( 'counts', 'recount_tolerance', 0 ) );
	}

	/**
	 * Whether a recount must be done by a second counter.
	 *
	 * @return bool
	 */
	public static function secondCounter() {
		return \EXT_SIA\Services\Flag::isOn( SettingsReader::value( 'counts', 'recount_second_counter', false ) );
	}

	/**
	 * Whether lines with a status exist.
	 *
	 * @param int    $id     Count id.
	 * @param string $status Status.
	 * @return bool
	 */
	public static function hasLines( $id, $status ) {
		global $wpdb;
		$table = CountLines::tableName();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE count_id = %d AND status = %s LIMIT 1", $id, $status ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * Moves a count between states, returning the row or an error.
	 *
	 * @param int                  $id      Count id.
	 * @param string[]             $from    Allowed current states.
	 * @param string               $to      New state.
	 * @param array<string, mixed> $fields  Other columns.
	 * @param string               $message Error when not allowed.
	 * @return object|\WP_Error
	 */
	private static function move( $id, array $from, $to, array $fields, $message ) {
		$row = self::find( $id );
		if ( ! $row ) {
			return self::notFound();
		}
		if ( ! in_array( $row->status, $from, true ) || ! self::transition( $id, $row->status, $to, $fields ) ) {
			return self::error( 'ext_sia_count_state', $message, 409 );
		}
		return self::find( $id );
	}

	/**
	 * Atomic state change.
	 *
	 * @param int                  $id     Count id.
	 * @param string               $from   Expected state.
	 * @param string               $to     New state.
	 * @param array<string, mixed> $fields Other columns.
	 * @return bool
	 */
	public static function transition( $id, $from, $to, array $fields = array() ) {
		global $wpdb;
		$fields['status'] = $to;
		return (bool) $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
			Counts::tableName(),
			$fields,
			array(
				'id'     => (int) $id,
				'status' => $from,
			)
		);
	}

	/**
	 * 404 error.
	 *
	 * @return \WP_Error
	 */
	public static function notFound() {
		return self::error( 'ext_sia_count_not_found', __( 'Count not found.', 'stock-audit-for-woocommerce' ), 404 );
	}

	/**
	 * Error with a status.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return \WP_Error
	 */
	public static function error( $code, $message, $status = 400 ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}

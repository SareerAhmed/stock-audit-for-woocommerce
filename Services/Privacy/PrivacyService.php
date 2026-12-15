<?php
/**
 * Personal data export and erase
 *
 * @package EXT_SIA\Services\Privacy
 */

namespace EXT_SIA\Services\Privacy;

use EXT_SIA\Models\Adjustments;
use EXT_SIA\Models\Anomalies;
use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\CountScans;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Exports;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Models\ReportsSchedule;
use EXT_SIA\Services\Ledger\Labels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PrivacyService
 *
 * WordPress personal data tools (SPEC 7.12, BUILD-PLAN N12).
 *
 * Export lists the stock changes a user made (ledger), the price and cost
 * changes, their anomaly reviews and the scheduled reports sent to their
 * address. Erase removes the user from the stock history but keeps the
 * quantities: the user id becomes 0 on every row (ledger, price history,
 * events, counts, scans, adjustments, reviews, exports, schedules), their
 * name, login and email are cut out of the notes on their own lines and
 * reviews, their address is taken off scheduled reports and their saved
 * ledger views are deleted. Stock figures, dates and reasons stay, so
 * reports and balances do not change.
 *
 * @package EXT_SIA
 * @subpackage Services\Privacy
 * @since 1.0.0
 */
class PrivacyService {

	/**
	 * Rows per export page.
	 */
	const PAGE = 200;

	/**
	 * Registers the tools.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'admin_init', array( __CLASS__, 'policyText' ) );
	}

	/**
	 * Exporter.
	 *
	 * @param array<string, mixed> $exporters Exporters.
	 * @return array<string, mixed>
	 */
	public static function exporters( $exporters ) {
		$exporters['stock-audit-for-woocommerce'] = array(
			'exporter_friendly_name' => __( 'Stock Audit for WooCommerce', 'stock-audit-for-woocommerce' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	/**
	 * Eraser.
	 *
	 * @param array<string, mixed> $erasers Erasers.
	 * @return array<string, mixed>
	 */
	public static function erasers( $erasers ) {
		$erasers['stock-audit-for-woocommerce'] = array(
			'eraser_friendly_name' => __( 'Stock Audit for WooCommerce', 'stock-audit-for-woocommerce' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	/**
	 * Suggested privacy policy text.
	 *
	 * @return void
	 */
	public static function policyText() {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content(
				__( 'Stock Audit for WooCommerce', 'stock-audit-for-woocommerce' ),
				wp_kses_post( wpautop( __( 'When a staff member changes stock, counts stock, changes a price or cost, or reviews a stock alert, the store records who did it and when, with any note they wrote. This history is kept for stock control and accounting, for as long as the store\'s retention setting says. On request, the person\'s details are removed from it while the stock figures stay.', 'stock-audit-for-woocommerce' ) ) )
			);
		}
	}

	/**
	 * One page of a user's data.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (1-based).
	 * @return array<string, mixed> data, done.
	 */
	public static function export( $email, $page = 1 ) {
		global $wpdb;
		$user = get_user_by( 'email', $email );
		$data = array();
		$page = max( 1, (int) $page );
		if ( $user ) {
			$id     = (int) $user->ID;
			$offset = ( $page - 1 ) * self::PAGE;
			$ledger = Ledger::tableName();
			$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$ledger} WHERE user_id = %d ORDER BY id LIMIT %d OFFSET %d", $id, self::PAGE, $offset ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; user index.
			foreach ( $rows as $row ) {
				$product = wc_get_product( (int) $row->product_id );
				$data[]  = array(
					'group_id'    => 'ext-sia-stock-changes',
					'group_label' => __( 'Stock changes', 'stock-audit-for-woocommerce' ),
					'item_id'     => 'ext-sia-ledger-' . (int) $row->id,
					'data'        => array_filter(
						array(
							array(
								'name'  => __( 'Date', 'stock-audit-for-woocommerce' ),
								'value' => get_date_from_gmt( $row->created_at ),
							),
							array(
								'name'  => __( 'Product', 'stock-audit-for-woocommerce' ),
								'value' => $product ? $product->get_name() : '#' . (int) $row->product_id,
							),
							array(
								'name'  => __( 'Change', 'stock-audit-for-woocommerce' ),
								'value' => wc_format_decimal( $row->qty_change, false, true ),
							),
							array(
								'name'  => __( 'Type', 'stock-audit-for-woocommerce' ),
								'value' => Labels::type( $row->type ),
							),
							null === $row->note || '' === $row->note ? null : array(
								'name'  => __( 'Note', 'stock-audit-for-woocommerce' ),
								'value' => $row->note,
							),
						)
					),
				);
			}
			$more = count( $rows ) === self::PAGE;

			if ( 1 === $page ) {
				$data = array_merge( $data, self::otherData( $user ) );
			}
			return array(
				'data' => $data,
				'done' => ! $more,
			);
		}
		return array(
			'data' => self::scheduleData( $email ),
			'done' => true,
		);
	}

	/**
	 * Removes a user from the stock history (quantities kept).
	 *
	 * Done in one call: a few UPDATE statements cover every row, so the
	 * page WordPress passes is not needed.
	 *
	 * @param string $email Email.
	 * @param int    $page  Page (unused).
	 * @return array<string, mixed> items_removed, items_retained, messages, done.
	 */
	public static function erase( $email, $page = 1 ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WordPress passes the page.
		global $wpdb;
		$user    = get_user_by( 'email', $email );
		$removed = false;

		// Their address on scheduled reports (also for people without an account).
		$table = ReportsSchedule::tableName();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, recipients FROM {$table} WHERE recipients LIKE %s", '%' . $wpdb->esc_like( $email ) . '%' ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
			$recipients           = json_decode( (string) $row->recipients, true );
			$recipients           = is_array( $recipients ) ? $recipients : array();
			$recipients['emails'] = array_values(
				array_filter(
					isset( $recipients['emails'] ) ? (array) $recipients['emails'] : array(),
					function ( $address ) use ( $email ) {
						return strtolower( $address ) !== strtolower( $email );
					}
				)
			);
			$wpdb->update( $table, array( 'recipients' => wp_json_encode( $recipients ) ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
			$removed = true;
		}

		if ( ! $user ) {
			return self::eraseResult( $removed, false, array() );
		}
		$id    = (int) $user->ID;
		$words = array_values(
			array_unique(
				array_filter(
					array( (string) $user->user_email, (string) $user->user_login, (string) $user->display_name ),
					static function ( $word ) {
						return '' !== $word;
					}
				)
			)
		);

		// Names in notes on their own lines and reviews, before the ids go.
		foreach ( $words as $word ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . Ledger::tableName() . ' SET note = REPLACE( note, %s, %s ) WHERE user_id = %d AND note IS NOT NULL', $word, '[removed]', $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table.
			$wpdb->query( $wpdb->prepare( 'UPDATE ' . Anomalies::tableName() . ' SET review_note = REPLACE( review_note, %s, %s ) WHERE reviewed_by = %d AND review_note IS NOT NULL', $word, '[removed]', $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table.
		}

		$columns = array(
			array( Ledger::tableName(), 'user_id', 0 ),
			array( PriceHistory::tableName(), 'user_id', 0 ),
			array( Events::tableName(), 'user_id', 0 ),
			array( CountScans::tableName(), 'user_id', 0 ),
			array( CountLines::tableName(), 'counted_by', null ),
			array( CountLines::tableName(), 'recount_by', null ),
			array( CountLines::tableName(), 'assigned_to', null ),
			array( Counts::tableName(), 'created_by', 0 ),
			array( Counts::tableName(), 'approved_by', null ),
			array( Counts::tableName(), 'undone_by', null ),
			array( Adjustments::tableName(), 'created_by', 0 ),
			array( Adjustments::tableName(), 'approved_by', null ),
			array( Adjustments::tableName(), 'undone_by', null ),
			array( Anomalies::tableName(), 'reviewed_by', null ),
			array( Exports::tableName(), 'created_by', 0 ),
			array( ReportsSchedule::tableName(), 'created_by', 0 ),
		);
		foreach ( $columns as $column ) {
			$set = null === $column[2] ? 'NULL' : (string) (int) $column[2];
			$n   = $wpdb->query( $wpdb->prepare( "UPDATE {$column[0]} SET {$column[1]} = {$set} WHERE {$column[1]} = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin tables and columns from the list above.
			if ( $n ) {
				$removed = true;
			}
		}
		if ( delete_user_meta( $id, 'ext_sia_saved_views' ) ) {
			$removed = true;
		}
		\EXT_SIA\Services\Ledger\LedgerQuery::flushOptions();

		return self::eraseResult(
			$removed,
			true,
			array( __( 'Stock history was kept for accounting: quantities, dates and reasons stay; the person\'s name was removed from it.', 'stock-audit-for-woocommerce' ) )
		);
	}

	/**
	 * Price changes, reviews and schedules of a user.
	 *
	 * @param \WP_User $user User.
	 * @return array<int, array<string, mixed>>
	 */
	private static function otherData( $user ) {
		global $wpdb;
		$data   = array();
		$prices = PriceHistory::tableName();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$prices} WHERE user_id = %d ORDER BY id LIMIT 1000", $user->ID ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
			$data[] = array(
				'group_id'    => 'ext-sia-price-changes',
				'group_label' => __( 'Price and cost changes', 'stock-audit-for-woocommerce' ),
				'item_id'     => 'ext-sia-price-' . (int) $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Date', 'stock-audit-for-woocommerce' ),
						'value' => get_date_from_gmt( $row->created_at ),
					),
					array(
						'name'  => __( 'Product ID', 'stock-audit-for-woocommerce' ),
						'value' => (int) $row->product_id,
					),
					array(
						'name'  => Labels::priceField( $row->field ),
						'value' => (string) $row->old_value . ' → ' . (string) $row->new_value,
					),
				),
			);
		}
		$flags = Anomalies::tableName();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, rule, review_note, reviewed_at FROM {$flags} WHERE reviewed_by = %d ORDER BY id LIMIT 1000", $user->ID ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
			$data[] = array(
				'group_id'    => 'ext-sia-reviews',
				'group_label' => __( 'Stock alert reviews', 'stock-audit-for-woocommerce' ),
				'item_id'     => 'ext-sia-review-' . (int) $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Reviewed', 'stock-audit-for-woocommerce' ),
						'value' => $row->reviewed_at ? get_date_from_gmt( $row->reviewed_at ) : '',
					),
					array(
						'name'  => __( 'Note', 'stock-audit-for-woocommerce' ),
						'value' => (string) $row->review_note,
					),
				),
			);
		}
		return array_merge( $data, self::scheduleData( $user->user_email ) );
	}

	/**
	 * Scheduled reports sent to an address.
	 *
	 * @param string $email Email.
	 * @return array<int, array<string, array<int, array<string, string>>|string>>
	 */
	private static function scheduleData( $email ) {
		global $wpdb;
		$data  = array();
		$table = ReportsSchedule::tableName();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT id, report, frequency, recipients FROM {$table} WHERE recipients LIKE %s", '%' . $wpdb->esc_like( $email ) . '%' ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
			$data[] = array(
				'group_id'    => 'ext-sia-scheduled-reports',
				'group_label' => __( 'Scheduled stock reports', 'stock-audit-for-woocommerce' ),
				'item_id'     => 'ext-sia-schedule-' . (int) $row->id,
				'data'        => array(
					array(
						'name'  => __( 'Report', 'stock-audit-for-woocommerce' ),
						'value' => (string) $row->report . ' (' . (string) $row->frequency . ')',
					),
					array(
						'name'  => __( 'Sent to', 'stock-audit-for-woocommerce' ),
						'value' => $email,
					),
				),
			);
		}
		return $data;
	}

	/**
	 * Eraser result.
	 *
	 * @param bool     $removed  Something removed.
	 * @param bool     $retained Something kept.
	 * @param string[] $messages Messages.
	 * @return array<string, mixed>
	 */
	private static function eraseResult( $removed, $retained, array $messages ) {
		return array(
			'items_removed'  => (bool) $removed,
			'items_retained' => (bool) $retained,
			'messages'       => $messages,
			'done'           => true,
		);
	}
}

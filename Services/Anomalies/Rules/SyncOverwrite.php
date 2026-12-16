<?php
/**
 * Rule: a sync overwrote stock after a sale
 *
 * @package EXT_SIA\Services\Anomalies\Rules
 */

namespace EXT_SIA\Services\Anomalies\Rules;

use EXT_SIA\Models\Ledger;
use EXT_SIA\Services\Ledger\PluginResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A change from outside the checkout (API, import, another plugin, a
 * scheduled task, WP-CLI, a manual edit, unknown) put stock back to what
 * it was before a sale recorded a few seconds earlier: a set-stock that
 * ignored the sale. The window is 120 seconds (filter
 * `ext_sia_sync_overwrite_window`).
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies\Rules
 * @since 1.0.0
 */
class SyncOverwrite extends Rule {

	const ID = 'sync_overwrite';

	/**
	 * Types that can carry a sync.
	 */
	const SYNC_TYPES = array( 'api', 'import', 'plugin', 'cron', 'cli', 'manual', 'direct_meta', 'direct_db' );

	/**
	 * Name.
	 *
	 * @return string
	 */
	public static function label() {
		return __( 'Sync overwrote a sale', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Check.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return array<string, mixed>|null
	 */
	public static function check( array $line ) {
		if ( (float) $line['qty_change'] <= 0 || ! in_array( $line['type'], self::SYNC_TYPES, true ) ) {
			return null;
		}
		/**
		 * Seconds after a sale in which a set-stock back to the pre-sale
		 * quantity counts as overwriting it.
		 *
		 * @since 1.0.0
		 * @param int $seconds Window.
		 */
		$window = (int) apply_filters( 'ext_sia_sync_overwrite_window', 120 );
		global $wpdb;
		$table = Ledger::tableName();
		$since = gmdate( 'Y-m-d H:i:s', strtotime( $line['created_at'] . ' UTC' ) - $window );
		$sale  = $wpdb->get_row( $wpdb->prepare( "SELECT id, order_id, qty_before FROM {$table} WHERE product_id = %d AND type = 'sale' AND id < %d AND created_at >= %s AND created_at <= %s ORDER BY id DESC LIMIT 1", (int) $line['product_id'], (int) $line['id'], $since, $line['created_at'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; uses the product_created index.
		if ( ! $sale || abs( (float) $sale->qty_before - (float) $line['qty_after'] ) > 0.0001 ) {
			return null;
		}
		return array(
			'product_id' => (int) $line['product_id'],
			'ledger_ids' => array( (int) $sale->id, (int) $line['id'] ),
			'severity'   => 'critical',
			'details'    => array(
				'order_id' => (int) $sale->order_id,
				'source'   => PluginResolver::sourceLabel( isset( $line['type'] ) ? (string) $line['type'] : '', (string) $line['source'] ),
				'qty'      => (float) $line['qty_after'],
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
		/* translators: 1: source, 2: stock, 3: order number */
		return sprintf( __( 'A change from "%1$s" set stock back to %2$s right after order #%3$d took stock.', 'stock-audit-for-woocommerce' ), isset( $details['source'] ) ? $details['source'] : '', wc_format_decimal( isset( $details['qty'] ) ? $details['qty'] : 0, false, true ), isset( $details['order_id'] ) ? $details['order_id'] : 0 );
	}
}

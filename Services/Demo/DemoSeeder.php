<?php
/**
 * Demo data for reviewers
 *
 * @package EXT_SIA\Services\Demo
 */

namespace EXT_SIA\Services\Demo;

use EXT_SIA\Models\AdjustmentLines;
use EXT_SIA\Models\Adjustments;
use EXT_SIA\Models\Anomalies;
use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\CountScans;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Alerts\AlertDispatcher;
use EXT_SIA\Services\Cost\CostResolver;
use EXT_SIA\Services\Counts\CountApplier;
use EXT_SIA\Services\Counts\CountSession;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class DemoSeeder
 *
 * Fills a store with sample stock history through the plugin's real flows
 * (SPEC 10: "demo site with sample history, a finished count and shrinkage
 * data"): eight products in a "Stock Audit demo" category with prices and
 * costs; goods received; customer orders (one refunded with restock);
 * adjustments for damage, theft and loss (one undone); and a finished,
 * applied count with differences. Everything is marked so `remove()` takes
 * it all out again. No alert is sent while seeding.
 *
 * @package EXT_SIA
 * @subpackage Services\Demo
 * @since 1.0.0
 */
class DemoSeeder {

	/**
	 * Meta key marking demo products and orders.
	 */
	const META = '_ext_sia_demo';

	/**
	 * Count and adjustment marker.
	 */
	const MARK = '[Demo]';

	/**
	 * Products: name, SKU, price, cost, stock.
	 */
	const PRODUCTS = array(
		array( 'Demo canvas tote', 'DEMO-TOTE', 18, 7.5, 40 ),
		array( 'Demo ceramic mug', 'DEMO-MUG', 12, 4, 60 ),
		array( 'Demo notebook A5', 'DEMO-NOTE', 9, 3.2, 80 ),
		array( 'Demo water bottle', 'DEMO-BOTTLE', 22, 9, 30 ),
		array( 'Demo phone stand', 'DEMO-STAND', 15, 5.5, 25 ),
		array( 'Demo desk lamp', 'DEMO-LAMP', 45, 21, 12 ),
		array( 'Demo wool scarf', 'DEMO-SCARF', 29, 11, 20 ),
		array( 'Demo gift card holder', 'DEMO-GIFT', 6, 1.8, 0 ),
	);

	/**
	 * Seeds the demo store.
	 *
	 * @param int $user_id User the changes are made as.
	 * @return array<string, mixed>|\WP_Error Summary: products, orders, adjustments, count.
	 */
	public static function seed( $user_id ) {
		if ( self::productIds() ) {
			return new \WP_Error( 'ext_sia_demo_exists', __( 'The demo data is already there. Remove it first.', 'stock-audit-for-woocommerce' ) );
		}
		wp_set_current_user( (int) $user_id );
		$quiet = has_action( 'ext_sia_anomaly_flagged', array( AlertDispatcher::class, 'onFlag' ) );
		remove_action( 'ext_sia_anomaly_flagged', array( AlertDispatcher::class, 'onFlag' ) );

		$term = term_exists( 'Stock Audit demo', 'product_cat' );
		$term = $term ? $term : wp_insert_term( 'Stock Audit demo', 'product_cat' );
		if ( is_wp_error( $term ) ) {
			if ( $quiet ) {
				add_action( 'ext_sia_anomaly_flagged', array( AlertDispatcher::class, 'onFlag' ) );
			}
			return $term;
		}
		$cat = is_array( $term ) ? (int) $term['term_id'] : (int) $term;

		$ids = array();
		foreach ( self::PRODUCTS as $row ) {
			$product = new \WC_Product_Simple();
			$product->set_name( $row[0] );
			$product->set_sku( $row[1] );
			$product->set_regular_price( (string) $row[2] );
			$product->set_manage_stock( true );
			$product->set_stock_quantity( 0 );
			$product->set_category_ids( array( $cat ) );
			$product->update_meta_data( self::META, '1' );
			CostResolver::setFallback( $product, $row[3] );
			$product->save();
			$ids[ $row[1] ] = $product->get_id();
		}

		// Goods received from the supplier.
		$lines = array();
		foreach ( self::PRODUCTS as $row ) {
			if ( $row[4] ) {
				$lines[] = array(
					'product_id' => $ids[ $row[1] ],
					'qty'        => $row[4],
				);
			}
		}
		$adjustments   = array();
		$adjustments[] = self::adjust( 'receipt', 'received', $lines, self::MARK . ' Opening delivery, PO 1001', $user_id, 'Northwind Supplies', 'PO 1001' );

		// Customer orders, one refunded with restock.
		$orders = array();
		foreach ( array(
			array(
				'DEMO-MUG'  => 3,
				'DEMO-NOTE' => 5,
			),
			array(
				'DEMO-TOTE'   => 2,
				'DEMO-BOTTLE' => 1,
			),
			array(
				'DEMO-LAMP'  => 1,
				'DEMO-SCARF' => 2,
			),
			array(
				'DEMO-MUG'   => 4,
				'DEMO-STAND' => 2,
			),
		) as $items ) {
			$order = wc_create_order( array( 'customer_id' => (int) $user_id ) );
			foreach ( $items as $sku => $qty ) {
				$order->add_product( wc_get_product( $ids[ $sku ] ), $qty );
			}
			$order->update_meta_data( self::META, '1' );
			$order->calculate_totals();
			$order->set_status( 'processing' );
			$order->save();
			$orders[] = $order->get_id();
		}
		$refund_order = wc_get_order( $orders[1] );
		foreach ( $refund_order->get_items() as $item_id => $item ) {
			if ( $item instanceof \WC_Order_Item_Product && (int) $item->get_product_id() === $ids['DEMO-TOTE'] ) {
				wc_create_refund(
					array(
						'order_id'      => $refund_order->get_id(),
						'amount'        => 18,
						'reason'        => 'Demo: customer return',
						'line_items'    => array(
							$item_id => array(
								'qty'          => 1,
								'refund_total' => 18,
							),
						),
						'restock_items' => true,
					)
				);
			}
		}

		// Shrinkage: damage, theft, loss; and one mistake undone.
		$adjustments[] = self::adjust( 'adjustment', 'damaged', array( array( 'product_id' => $ids['DEMO-MUG'], 'qty' => 2 ) ), self::MARK . ' Two mugs broke on the shelf', $user_id ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short lines.
		$adjustments[] = self::adjust( 'adjustment', 'theft', array( array( 'product_id' => $ids['DEMO-LAMP'], 'qty' => 1 ) ), self::MARK . ' Display lamp missing after the weekend', $user_id ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short lines.
		$adjustments[] = self::adjust( 'adjustment', 'lost', array( array( 'product_id' => $ids['DEMO-SCARF'], 'qty' => 1 ) ), self::MARK . ' Not found after moving stock', $user_id ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short lines.
		$mistake       = self::adjust( 'adjustment', 'damaged', array( array( 'product_id' => $ids['DEMO-NOTE'], 'qty' => 10 ) ), self::MARK . ' Entered by mistake (undone)', $user_id ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Short lines.
		$adjustments[] = $mistake;
		if ( $mistake ) {
			AdjustmentService::undo( $mistake, $user_id, true );
		}

		// A count of every demo product, with differences, applied.
		$count    = CountSession::create(
			array(
				'title' => self::MARK . ' Monthly shelf count',
				'kind'  => 'cycle',
				'scope' => array( 'product' => array_values( $ids ) ),
				'blind' => true,
			),
			$user_id
		);
		$counted  = array(
			'DEMO-TOTE'   => 38,
			'DEMO-MUG'    => 50,
			'DEMO-NOTE'   => 75,
			'DEMO-BOTTLE' => 29,
			'DEMO-STAND'  => 21,
			'DEMO-LAMP'   => 10,
			'DEMO-SCARF'  => 17,
			'DEMO-GIFT'   => 3,
		);
		$count_id = 0;
		if ( ! is_wp_error( $count ) ) {
			$count_id = (int) $count->id;
			CountSession::open( $count_id );
			foreach ( $counted as $sku => $qty ) {
				CountSession::scan(
					$count_id,
					$user_id,
					array(
						'product_id' => $ids[ $sku ],
						'qty'        => $qty,
						'mode'       => 'set',
					)
				);
			}
			CountSession::finish( $count_id );
			// Lines sent to recount (when recounts are on) are recounted the same.
			foreach ( CountSession::lines( $count_id, array( 'status' => array( 'recount' ) ) )['items'] as $line ) {
				CountSession::scan(
					$count_id,
					$user_id,
					array(
						'line_id' => (int) $line->id,
						'qty'     => $counted[ array_search( (int) $line->product_id, $ids, true ) ],
						'mode'    => 'set',
					)
				);
			}
			CountSession::approve( $count_id, $user_id, array( 'accept' => 'all' ) );
			CountApplier::apply( $count_id, $user_id );
		}

		// Mark what the demo raised as already sent, so no alert goes out.
		global $wpdb;
		$in    = implode( ',', array_map( 'intval', $ids ) );
		$flags = Anomalies::tableName();
		$wpdb->query( $wpdb->prepare( "UPDATE {$flags} SET alerted_at = %s WHERE alerted_at IS NULL AND product_id IN ({$in})", current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; ids are integers.
		if ( $quiet ) {
			add_action( 'ext_sia_anomaly_flagged', array( AlertDispatcher::class, 'onFlag' ) );
		}

		return array(
			'products'    => count( $ids ),
			'orders'      => count( $orders ),
			'adjustments' => count( array_filter( $adjustments ) ),
			'count'       => $count_id,
		);
	}

	/**
	 * Removes all demo data: products, orders, counts, adjustments, their
	 * ledger lines, price history, flags and the demo category.
	 *
	 * @return array<string, mixed> Removed: products, orders, counts, adjustments.
	 */
	public static function remove() {
		global $wpdb;
		$ids    = self::productIds();
		$orders = wc_get_orders(
			array(
				'limit'      => -1,
				'return'     => 'ids',
				'type'       => 'shop_order',
				'meta_key'   => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- A handful of demo orders.
				'meta_value' => 1, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Same.
			)
		);
		foreach ( $orders as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				foreach ( $order->get_refunds() as $refund ) {
					$refund->delete( true );
				}
				$order->delete( true );
			}
		}

		$like   = $wpdb->esc_like( self::MARK ) . '%';
		$table  = Counts::tableName();
		$counts = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE title LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
		foreach ( $counts as $id ) {
			$wpdb->delete( CountScans::tableName(), array( 'count_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
			$wpdb->delete( CountLines::tableName(), array( 'count_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
			$wpdb->delete( Counts::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
		}
		$table       = Adjustments::tableName();
		$adjustments = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$table} WHERE note LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
		foreach ( $adjustments as $id ) {
			$wpdb->delete( AdjustmentLines::tableName(), array( 'adjustment_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
			$wpdb->delete( Adjustments::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
		}
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
			}
			foreach ( array( Ledger::tableName(), PriceHistory::tableName(), Anomalies::tableName() ) as $table ) {
				$wpdb->delete( $table, array( 'product_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin tables.
			}
		}
		$term = term_exists( 'Stock Audit demo', 'product_cat' );
		if ( $term ) {
			wp_delete_term( (int) ( is_array( $term ) ? $term['term_id'] : $term ), 'product_cat' );
		}
		\EXT_SIA\Services\Ledger\LedgerQuery::flushOptions();
		return array(
			'products'    => count( $ids ),
			'orders'      => count( $orders ),
			'counts'      => count( $counts ),
			'adjustments' => count( $adjustments ),
		);
	}

	/**
	 * Demo product ids.
	 *
	 * @return int[]
	 */
	public static function productIds() {
		global $wpdb;
		return array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = 'product'", self::META ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Products are posts; a handful of demo products.
	}

	/**
	 * One adjustment or receipt, applied now.
	 *
	 * @param string                           $kind      adjustment or receipt.
	 * @param string                           $reason    Reason slug.
	 * @param array<int, array<string, mixed>> $lines     Lines.
	 * @param string                           $note      Note.
	 * @param int                              $user_id   User.
	 * @param string                           $supplier  Supplier.
	 * @param string                           $reference Reference.
	 * @return int Adjustment id (0 on failure).
	 */
	private static function adjust( $kind, $reason, array $lines, $note, $user_id, $supplier = '', $reference = '' ) {
		$row = AdjustmentService::create(
			array(
				'kind'      => $kind,
				'mode'      => 'receipt' === $kind ? 'add' : 'remove',
				'reason'    => $reason,
				'note'      => $note,
				'supplier'  => $supplier,
				'reference' => $reference,
				'lines'     => $lines,
			),
			$user_id,
			true
		);
		if ( is_wp_error( $row ) ) {
			return 0;
		}
		if ( 'pending' === $row->status ) {
			AdjustmentService::approve( (int) $row->id, $user_id, true );
		}
		return (int) $row->id;
	}
}

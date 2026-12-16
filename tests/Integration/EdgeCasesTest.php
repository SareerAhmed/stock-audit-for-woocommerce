<?php
/**
 * Edge cases of stock capture (testing phase 3): decimal and negative stock,
 * backorders, stock not tracked, deleted products, guest checkout, changes of
 * zero, one product twice in an order, bundles. Every test ends with the
 * ledger integrity check (VerifiesLedger).
 *
 * Runs against the local site (see tests/bootstrap.php). Everything created
 * here is removed in tear_down().
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Etc\Configs;
use EXT_SIA\Models\AdjustmentLines;
use EXT_SIA\Models\Adjustments;
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Integrations\OrderItemLinks;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\IntegrityCheck;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Edge cases.
 */
class EdgeCasesTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Products to delete.
	 *
	 * @var int[]
	 */
	private $products = array();

	/**
	 * Orders to delete.
	 *
	 * @var \WC_Order[]
	 */
	private $orders = array();

	/**
	 * UTC start time.
	 *
	 * @var string
	 */
	private $started = '';

	/**
	 * Settings as they were.
	 *
	 * @var mixed
	 */
	private $savedSettings = null;

	/**
	 * Fresh state.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		$this->started       = current_time( 'mysql', true );
		$this->savedSettings = get_option( Configs::EXT_SETTINGS_KEY, null );
		StockCaptureController::reset();
		EventGrouper::flush();
		add_filter( 'pre_wp_mail', '__return_true' );
		update_option( 'woocommerce_manage_stock', 'yes' );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * Removes everything the test created.
	 *
	 * @return void
	 */
	protected function tear_down() {
		global $wpdb;
		StockCaptureController::reset();
		EventGrouper::flush();
		remove_filter( 'woocommerce_stock_amount', 'floatval' );
		if ( ! has_filter( 'woocommerce_stock_amount', 'intval' ) ) {
			add_filter( 'woocommerce_stock_amount', 'intval' );
		}
		remove_filter( 'ext_sia_ledger_entry_data', array( OrderItemLinks::class, 'link' ), 20 );

		foreach ( $this->orders as $order ) {
			$order->delete( true );
		}
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Adjustments::tableName() . ' WHERE created_at >= %s', $this->started ) ) as $id ) { // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( AdjustmentLines::tableName(), array( 'adjustment_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( Adjustments::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( array_reverse( $this->products ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
			}
		}
		if ( $this->products ) {
			$in = implode( ',', array_map( 'intval', $this->products ) );
			$wpdb->query( 'DELETE FROM ' . Ledger::tableName() . " WHERE product_id IN ({$in})" ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->query( 'DELETE FROM ' . PriceHistory::tableName() . " WHERE product_id IN ({$in})" ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		$wpdb->query( $wpdb->prepare( 'DELETE e FROM ' . Events::tableName() . ' e LEFT JOIN ' . Ledger::tableName() . ' l ON l.event_id = e.id WHERE l.id IS NULL AND e.created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.

		if ( null === $this->savedSettings ) {
			delete_option( Configs::EXT_SETTINGS_KEY );
		} else {
			update_option( Configs::EXT_SETTINGS_KEY, $this->savedSettings );
		}
		remove_filter( 'pre_wp_mail', '__return_true' );
		parent::tear_down();
	}

	/**
	 * Decimal stock (a store that sells by weight): quantities keep their
	 * decimals on every line.
	 *
	 * @return void
	 */
	public function test_decimal_stock() {
		remove_filter( 'woocommerce_stock_amount', 'intval' );
		add_filter( 'woocommerce_stock_amount', 'floatval' );

		$a = $this->product( 10.5 );
		$this->sale( $a, 1.25 );
		$row = AdjustmentService::create(
			array(
				'mode'   => 'remove',
				'reason' => 'damaged',
				'lines'  => array(
					array(
						'product_id' => $a,
						'qty'        => 0.75,
					),
				),
			),
			get_current_user_id(),
			true
		);
		$this->assertSame( 'applied', $row->status );

		$lines = $this->lines( $a );
		$this->assertCount( 2, $lines );
		$this->assertEquals( array( 10.5, -1.25, 9.25 ), $this->qty( $lines[0] ) );
		$this->assertEquals( array( 9.25, -0.75, 8.5 ), $this->qty( $lines[1] ) );
		$this->assertEquals( 8.5, $this->stock( $a ) );
	}

	/**
	 * Backorders: an order for more than is in stock takes stock below zero,
	 * and the line records it.
	 *
	 * @return void
	 */
	public function test_backorders_and_negative_stock() {
		$a     = $this->product( 1, 'notify' );
		$order = $this->order( array( array( $a, 3 ) ) );
		$order->update_status( 'processing' );

		$lines = $this->lines( $a );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'sale', $lines[0]->type );
		$this->assertEquals( array( 1, -3, -2 ), $this->qty( $lines[0] ) );
		$this->assertEquals( -2, $this->stock( $a ) );

		$order->update_status( 'cancelled' );
		$lines = $this->lines( $a );
		$this->assertCount( 2, $lines );
		$this->assertSame( 'cancel', $lines[1]->type );
		$this->assertEquals( array( -2, 3, 1 ), $this->qty( $lines[1] ) );
	}

	/**
	 * Stock not tracked: orders and saves write no stock line, and the
	 * product is not checked by verify.
	 *
	 * @return void
	 */
	public function test_stock_not_tracked() {
		$a     = $this->product( null );
		$order = $this->order( array( array( $a, 2 ) ) );
		$order->update_status( 'processing' );
		$product = wc_get_product( $a );
		$product->set_regular_price( '12' );
		$product->save();

		$this->assertSame( array(), $this->lines( $a ) );
		$result = IntegrityCheck::run( array( 'products' => array( $a ) ) );
		$this->assertSame( 0, $result['checked']['products'] );
	}

	/**
	 * Guest checkout: the sale line has no user and still names the order.
	 *
	 * @return void
	 */
	public function test_guest_checkout() {
		wp_set_current_user( 0 );
		$a     = $this->product( 5 );
		$order = $this->order( array( array( $a, 1 ) ) );
		$this->assertSame( 0, $order->get_customer_id() );
		$order->update_status( 'processing' );

		$lines = $this->lines( $a );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'sale', $lines[0]->type );
		$this->assertEquals( 0, $lines[0]->user_id );
		$this->assertEquals( $order->get_id(), $lines[0]->order_id );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * One product on two lines of one order: one sale line per order line,
	 * and not reported as a double reduction.
	 *
	 * @return void
	 */
	public function test_same_product_twice_in_one_order() {
		$a     = $this->product( 10 );
		$order = $this->order( array( array( $a, 2 ), array( $a, 3 ) ) );
		$order->update_status( 'processing' );

		$lines = $this->lines( $a );
		$this->assertCount( 2, $lines );
		$this->assertNotEquals( $lines[0]->order_item_id, $lines[1]->order_item_id, 'Each line names its own order item.' );
		$this->assertEquals( array( 10, -2, 8 ), $this->qty( $lines[0] ) );
		$this->assertEquals( array( 8, -3, 5 ), $this->qty( $lines[1] ) );
		$this->assertEquals( 5, $this->stock( $a ) );
		$this->assertNotContains( 'double_reduction', $this->ledgerProblems( array( $a ) ) );
	}

	/**
	 * A change of zero writes nothing: same stock saved, an adjustment that
	 * sets the stock it already has.
	 *
	 * @return void
	 */
	public function test_zero_change_writes_nothing() {
		$a       = $this->product( 7 );
		$product = wc_get_product( $a );
		$product->set_stock_quantity( 7 );
		$product->save();
		wc_update_product_stock( $a, 7, 'set' );
		$row = AdjustmentService::create(
			array(
				'mode'   => 'set',
				'reason' => 'count-correction',
				'lines'  => array(
					array(
						'product_id' => $a,
						'qty'        => 7,
					),
				),
			),
			get_current_user_id(),
			true
		);
		$this->assertSame( array(), $this->lines( $a ) );
		$this->assertNotWPError( $row );
		$this->assertSame( 'unchanged', $this->adjustmentResult( (int) $row->id ) );
	}

	/**
	 * Deleted product: its ledger lines stay (history), it is no longer a
	 * product to check, and cancelling its old order writes no line for it.
	 *
	 * @return void
	 */
	public function test_deleted_product_keeps_history() {
		$a     = $this->product( 4 );
		$order = $this->order( array( array( $a, 1 ) ) );
		$order->update_status( 'processing' );
		$this->assertCount( 1, $this->lines( $a ) );

		wc_get_product( $a )->delete( true );
		$this->assertCount( 1, $this->lines( $a ), 'History stays after the product is deleted.' );

		wc_get_order( $order->get_id() )->update_status( 'cancelled' );
		$this->assertCount( 1, $this->lines( $a ), 'Nothing to return stock to.' );
		$this->assertSame( 0, IntegrityCheck::run( array( 'products' => array( $a ) ) )['checked']['products'] );
	}

	/**
	 * Bundles: each bundled item is its own order item with its own sale line,
	 * linked to the bundle's order line. Product Bundles is not installed
	 * here, so its container function is stood in for (same name and
	 * arguments as in Product Bundles; the stand-in reads a test meta key).
	 *
	 * @return void
	 */
	public function test_bundled_items_link_to_their_bundle() {
		if ( ! function_exists( 'wc_pb_get_bundled_order_item_container' ) ) {
			require_once dirname( __DIR__ ) . '/fixtures/product-bundles-stand-in.php';
		} elseif ( ! defined( 'EXT_SIA_TEST_PB_STAND_IN' ) ) {
			$this->markTestSkipped( 'Product Bundles is active: tested against the real plugin in IntegrationsTest instead.' );
		}
		add_filter( 'ext_sia_ledger_entry_data', array( OrderItemLinks::class, 'link' ), 20 );

		$box      = $this->product( null );
		$a        = $this->product( 6 );
		$b        = $this->product( 6 );
		$order    = $this->order( array( array( $box, 1 ), array( $a, 2 ), array( $b, 1 ) ) );
		$box_item = $this->itemIdFor( $order, $box );
		foreach ( $order->get_items() as $item ) {
			if ( (int) $item->get_product_id() !== $box ) {
				$item->update_meta_data( '_ext_sia_test_bundled_by', $box_item );
				$item->save();
			}
		}
		$order = wc_get_order( $order->get_id() );
		$order->update_status( 'processing' );

		$this->assertSame( array(), $this->lines( $box ), 'The bundle itself tracks no stock.' );
		foreach ( array( $a, $b ) as $id ) {
			$lines = $this->lines( $id );
			$this->assertCount( 1, $lines );
			$this->assertSame( 'bundle', $lines[0]->ref_type );
			$this->assertEquals( $box_item, $lines[0]->ref_id );
			$this->assertEquals( $this->itemIdFor( $order, $id ), $lines[0]->order_item_id );
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Fails on a WP_Error.
	 *
	 * @param mixed $value Value.
	 * @return void
	 */
	private function assertNotWPError( $value ) {
		$this->assertFalse( is_wp_error( $value ), is_wp_error( $value ) ? $value->get_error_message() : '' );
	}

	/**
	 * Result of an adjustment's first line.
	 *
	 * @param int $id Adjustment.
	 * @return string
	 */
	private function adjustmentResult( $id ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT result FROM ' . AdjustmentLines::tableName() . ' WHERE adjustment_id = %d ORDER BY id LIMIT 1', $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Before, change, after of a line.
	 *
	 * @param object $line Line.
	 * @return float[]
	 */
	private function qty( $line ) {
		return array( (float) $line->qty_before, (float) $line->qty_change, (float) $line->qty_after );
	}

	/**
	 * A sale as the ledger records it.
	 *
	 * @param int   $id  Product.
	 * @param float $qty Units.
	 * @return void
	 */
	private function sale( $id, $qty ) {
		\EXT_SIA\Services\Ledger\RequestContext::with(
			array(
				'type'   => 'sale',
				'source' => 'test',
			),
			function () use ( $id, $qty ) {
				wc_update_product_stock( $id, $qty, 'decrease' );
			}
		);
	}

	/**
	 * Ledger lines of a product, oldest first.
	 *
	 * @param int $id Product.
	 * @return object[]
	 */
	private function lines( $id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . " WHERE product_id = %d AND type <> 'setting' ORDER BY created_at, id", $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Stock now.
	 *
	 * @param int $id Product.
	 * @return float
	 */
	private function stock( $id ) {
		wp_cache_delete( $id, 'post_meta' );
		return (float) wc_get_product( $id )->get_stock_quantity( 'edit' );
	}

	/**
	 * Simple product (creation lines removed).
	 *
	 * @param float|null $stock      Stock, null = not tracked.
	 * @param string     $backorders no, notify or yes.
	 * @return int
	 */
	private function product( $stock, $backorders = 'no' ) {
		global $wpdb;
		$product = new \WC_Product_Simple();
		$product->set_name( 'SIA edge test' );
		$product->set_regular_price( '10' );
		if ( null !== $stock ) {
			$product->set_manage_stock( true );
			$product->set_backorders( $backorders );
			$product->set_stock_quantity( $stock );
		}
		$product->save();
		$this->products[] = $product->get_id();
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $product->get_id() ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		StockCaptureController::reset();
		return $product->get_id();
	}

	/**
	 * Pending order (no stock change yet).
	 *
	 * @param array<int, array{0: int, 1: int}> $lines Product, quantity.
	 * @return \WC_Order
	 */
	private function order( array $lines ) {
		$order = wc_create_order();
		foreach ( $lines as $line ) {
			$order->add_product( wc_get_product( $line[0] ), $line[1] );
		}
		$order->calculate_totals();
		$order->save();
		$this->orders[] = $order;
		return wc_get_order( $order->get_id() );
	}

	/**
	 * Order item id holding a product (first match).
	 *
	 * @param \WC_Order $order      Order.
	 * @param int       $product_id Product.
	 * @return int
	 */
	private function itemIdFor( $order, $product_id ) {
		foreach ( wc_get_order( $order->get_id() )->get_items() as $item_id => $item ) {
			if ( (int) $item->get_product_id() === (int) $product_id || (int) $item->get_variation_id() === (int) $product_id ) {
				return (int) $item_id;
			}
		}
		return 0;
	}

	/**
	 * An administrator's id.
	 *
	 * @return int
	 */
	private function adminId() {
		$ids = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		return (int) $ids[0];
	}
}

<?php
/**
 * Data integrity check (`wp ext-sia verify`): each check finds what it should
 * and nothing on clean data.
 *
 * Runs against the local site (see tests/bootstrap.php). Everything created
 * here is removed in tear_down().
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Core\Scheduler;
use EXT_SIA\Etc\Configs;
use EXT_SIA\Models\AdjustmentLines;
use EXT_SIA\Models\Adjustments;
use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\CountScans;
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Counts\CountApplier;
use EXT_SIA\Services\Counts\CountSession;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\IntegrityCheck;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Integrity check.
 */
class IntegrityCheckTest extends TestCase {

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
	 * Rows to delete: table => ids.
	 *
	 * @var array<string, int[]>
	 */
	private $rows = array();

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
		// Counts go straight to approval: no recounts.
		update_option(
			Configs::EXT_SETTINGS_KEY,
			array(
				'counts' => array(
					'recount_enabled' => array( 'value' => false ),
				),
			)
		);
		wp_set_current_user( $this->adminId() );
		// These tests break the ledger on purpose and check the result themselves.
		$this->ledgerMayNotAddUp( 'Planted problems.' );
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
		Scheduler::cancel( AdjustmentService::HOOK_APPLY );
		Scheduler::cancel( AdjustmentService::HOOK_UNDO );
		Scheduler::cancel( CountApplier::HOOK_APPLY );
		Scheduler::cancel( CountApplier::HOOK_UNDO );

		foreach ( $this->orders as $order ) {
			$order->delete( true );
		}
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Adjustments::tableName() . ' WHERE created_at >= %s', $this->started ) ) as $id ) { // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( AdjustmentLines::tableName(), array( 'adjustment_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( Adjustments::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Counts::tableName() . ' WHERE created_at >= %s', $this->started ) ) as $id ) { // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( CountScans::tableName(), array( 'count_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( CountLines::tableName(), array( 'count_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( Counts::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( $this->rows as $table => $ids ) {
			foreach ( $ids as $id ) {
				$wpdb->delete( $table, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			}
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
	 * Normal work (adjustment and its undo, a count and its undo, an order and
	 * a refund) leaves nothing to report.
	 *
	 * @return void
	 */
	public function test_normal_history_adds_up() {
		$a = $this->product( 10 );
		$b = $this->product( 5 );

		$adjustment = $this->adjust( $a, 'set', 4 );
		$order      = $this->order( array( array( $a, 2 ), array( $b, 1 ) ) );
		wc_create_refund(
			array(
				'order_id'      => $order->get_id(),
				'amount'        => 0,
				'restock_items' => true,
				'line_items'    => array(
					$this->itemIdFor( $order, $b ) => array(
						'qty'          => 1,
						'refund_total' => 0,
					),
				),
			)
		);
		$this->assertSame( 'undone', AdjustmentService::undo( (int) $adjustment->id, get_current_user_id() )->status );

		$count = $this->applyCount(
			array( $a, $b ),
			array(
				$a => 3,
				$b => 8,
			)
		);
		$this->assertSame( 'applied', $count->status );
		$this->assertSame( 'undone', CountApplier::undo( (int) $count->id, get_current_user_id() )->status );

		$this->assertLedgerAddsUp( array( $a, $b ) );
		$result = IntegrityCheck::run( array( 'products' => array( $a, $b ) ) );
		$this->assertSame( 2, $result['checked']['products'] );
		$this->assertSame( 2, $result['checked']['documents'] );
	}

	/**
	 * Check 1: stock changed behind the ledger's back.
	 *
	 * @return void
	 */
	public function test_live_stock_differs_from_last_line() {
		global $wpdb;
		$a = $this->product( 10 );
		$this->adjust( $a, 'set', 7 );
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = '9' WHERE post_id = %d AND meta_key = '_stock'", $a ) ); // phpcs:ignore WordPress.DB -- Test: a write that bypasses WooCommerce on purpose.
		wp_cache_delete( $a, 'post_meta' );

		$this->assertSame( array( 'live_stock' ), $this->ledgerProblems( array( $a ) ) );
	}

	/**
	 * Checks 2 and 3: a line that does not add up, and a gap between lines.
	 *
	 * @return void
	 */
	public function test_line_arithmetic_and_chain() {
		$a = $this->product( 10 );
		$this->line( $a, 10, -2, 7, 'manual' ); // 10 - 2 is not 7.
		$this->assertContains( 'line_arithmetic', $this->ledgerProblems( array( $a ) ) );

		$b = $this->product( 10 );
		$this->line( $b, 10, -2, 8, 'manual' );
		$this->line( $b, 9, -1, 8, 'manual' ); // Starts at 9 where the last line ended at 8.
		$problems = $this->ledgerProblems( array( $b ) );
		$this->assertContains( 'chain', $problems );
		$this->assertNotContains( 'line_arithmetic', $problems );
	}

	/**
	 * Setting lines carry no movement and do not break the chain.
	 *
	 * @return void
	 */
	public function test_setting_lines_are_not_movements() {
		$a = $this->product( 10 );
		$this->line( $a, 10, -2, 8, 'manual' );
		$this->line( $a, 0, 0, 0, 'setting' );
		$this->line( $a, 8, 2, 10, 'manual' );
		$this->assertLedgerAddsUp( array( $a ) );
	}

	/**
	 * Check 4: one order item reduced twice.
	 *
	 * @return void
	 */
	public function test_double_reduction() {
		$a     = $this->product( 10 );
		$order = $this->order( array( array( $a, 2 ) ) );
		$this->assertLedgerAddsUp( array( $a ), 'One reduction is fine.' );

		// A second reduction of the same item, as a plugin conflict would make it.
		global $wpdb;
		$item = $this->itemIdFor( $order, $a );
		\EXT_SIA\Services\Ledger\RequestContext::with(
			array(
				'type'   => 'sale',
				'source' => 'test',
			),
			function () use ( $a ) {
				wc_update_product_stock( $a, 2, 'decrease' );
			}
		);
		$wpdb->update(
			Ledger::tableName(),
			array(
				'order_id'      => $order->get_id(),
				'order_item_id' => $item,
			),
			array( 'id' => LedgerWriter::lastId() )
		); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertCount( 2, $this->ledgerLines( $a, 'sale' ) );
		$this->assertSame( array( 'double_reduction' ), $this->ledgerProblems( array( $a ) ) );
	}

	/**
	 * Check 5: an adjustment whose lines and ledger disagree, and a held one
	 * that changed stock.
	 *
	 * @return void
	 */
	public function test_adjustment_mismatch() {
		global $wpdb;
		$a   = $this->product( 10 );
		$row = $this->adjust( $a, 'remove', 3 );
		$this->assertLedgerAddsUp( array( $a ) );

		$wpdb->query( $wpdb->prepare( 'UPDATE ' . AdjustmentLines::tableName() . ' SET qty_after = qty_after - 1 WHERE adjustment_id = %d', (int) $row->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertSame( array( 'document_mismatch' ), $this->ledgerProblems( array( $a ) ) );

		$wpdb->update( Adjustments::tableName(), array( 'status' => 'pending' ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertSame( array( 'unapplied_changed_stock' ), $this->ledgerProblems( array( $a ) ) );
	}

	/**
	 * Check 5 for counts: an applied line with no ledger line.
	 *
	 * @return void
	 */
	public function test_count_line_applied_without_ledger_line() {
		global $wpdb;
		$a     = $this->product( 10 );
		$count = $this->applyCount( array( $a ), array( $a => 6 ) );
		$this->assertLedgerAddsUp( array( $a ) );

		$wpdb->update( CountLines::tableName(), array( 'ledger_id' => null ), array( 'count_id' => (int) $count->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$problems = $this->ledgerProblems( array( $a ) );
		$this->assertContains( 'applied_without_line', $problems );
		$this->assertContains( 'document_mismatch', $problems, 'The ledger has -4 the lines no longer account for.' );
	}

	/**
	 * Check 6: an undone adjustment whose reverse line is missing.
	 *
	 * @return void
	 */
	public function test_undo_without_reverse_line() {
		global $wpdb;
		$a   = $this->product( 10 );
		$row = $this->adjust( $a, 'add', 5 );
		AdjustmentService::undo( (int) $row->id, get_current_user_id() );
		$this->assertLedgerAddsUp( array( $a ) );

		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Ledger::tableName() . " WHERE type = 'adjustment_undo' AND ref_id = %d", (int) $row->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$wpdb->update( AdjustmentLines::tableName(), array( 'undo_ledger_id' => null ), array( 'adjustment_id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertContains( 'undo_mismatch', $this->ledgerProblems( array( $a ) ) );
	}

	/**
	 * Check 6: an undo skipped for a product that still exists.
	 *
	 * @return void
	 */
	public function test_undo_skipped_for_existing_product() {
		global $wpdb;
		$a     = $this->product( 10 );
		$count = $this->applyCount( array( $a ), array( $a => 12 ) );
		CountApplier::undo( (int) $count->id, get_current_user_id() );
		$this->assertLedgerAddsUp( array( $a ) );

		$wpdb->update( CountLines::tableName(), array( 'result' => 'undo_skipped' ), array( 'count_id' => (int) $count->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertContains( 'undo_skipped_existing', $this->ledgerProblems( array( $a ) ) );
	}

	/**
	 * Check 7: orphan rows anywhere in the store.
	 *
	 * @return void
	 */
	public function test_orphans() {
		global $wpdb;
		$a = $this->product( 10 );

		$wpdb->insert(
			CountLines::tableName(),
			array(
				'count_id'   => 999999999,
				'product_id' => $a,
				'status'     => 'pending',
			)
		); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->rows[ CountLines::tableName() ][] = (int) $wpdb->insert_id;
		$orphan_line                             = (int) $wpdb->insert_id;

		$line = $this->line( $a, 10, -1, 9, 'manual', array( 'reason_id' => 999999999 ) );

		$codes = array();
		foreach ( IntegrityCheck::run( array( 'products' => array( $a ) ) )['violations'] as $violation ) {
			$codes[ $violation['ref'] ] = $violation['code'];
		}
		$this->assertSame( 'count_line_without_count', $codes[ 'count_line_without_count:' . $orphan_line ] ?? '' );
		$this->assertSame( 'ledger_unknown_reason', $codes[ 'ledger_unknown_reason:' . $line ] ?? '' );
	}

	/**
	 * Lines trimmed by retention are not reported as missing.
	 *
	 * @return void
	 */
	public function test_trimmed_lines_are_not_orphans() {
		global $wpdb;
		$a   = $this->product( 10 );
		$row = $this->adjust( $a, 'remove', 2 );
		// Retention removed the adjustment's line; a newer line remains.
		wc_update_product_stock( $a, 1, 'decrease' );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Ledger::tableName() . " WHERE type = 'adjustment' AND ref_id = %d", (int) $row->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$old = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT ledger_id FROM ' . AdjustmentLines::tableName() . ' WHERE adjustment_id = %d', (int) $row->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertGreaterThan( 0, $old );

		/*
		 * Retention trims the oldest lines first, so the removed line must be
		 * below the oldest line left. Lines older than it that other tests or
		 * an earlier run left on this site are hidden inside a transaction
		 * (the plugin's tables are InnoDB) and put back by the rollback.
		 */
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB -- Test-only: isolates the next deletion.
		try {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Ledger::tableName() . ' WHERE id < %d', $old ) ); // phpcs:ignore WordPress.DB -- Test-only query, rolled back below.
			$min = (int) $wpdb->get_var( 'SELECT MIN( id ) FROM ' . Ledger::tableName() ); // phpcs:ignore WordPress.DB -- Test-only query.
			$this->assertGreaterThan( $old, $min );
			$problems = $this->ledgerProblems( array( $a ) );
		} finally {
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore WordPress.DB -- Test-only: puts the hidden lines back.
		}
		$this->assertSame( array(), $problems );
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * One-line adjustment, applied.
	 *
	 * @param int    $id   Product.
	 * @param string $mode set, add or remove.
	 * @param float  $qty  Quantity.
	 * @return object
	 */
	private function adjust( $id, $mode, $qty ) {
		$row = AdjustmentService::create(
			array(
				'mode'   => $mode,
				'reason' => 'count-correction',
				'lines'  => array(
					array(
						'product_id' => $id,
						'qty'        => $qty,
					),
				),
			),
			get_current_user_id()
		);
		$this->assertNotWPError( $row );
		$this->assertSame( 'applied', $row->status );
		return $row;
	}

	/**
	 * Counts products to the given quantities and applies the count.
	 *
	 * @param int[]             $ids     Products.
	 * @param array<int, float> $counted Product => counted quantity.
	 * @return object Count.
	 */
	private function applyCount( array $ids, array $counted ) {
		$row = CountSession::create(
			array(
				'kind'  => 'cycle',
				'scope' => array( 'product' => $ids ),
			),
			get_current_user_id()
		);
		$this->assertNotWPError( $row );
		CountSession::open( $row->id );
		foreach ( $counted as $id => $qty ) {
			$this->assertNotWPError(
				CountSession::scan(
					$row->id,
					get_current_user_id(),
					array(
						'product_id' => $id,
						'qty'        => $qty,
						'mode'       => 'set',
					)
				)
			);
		}
		CountSession::finish( $row->id );
		CountSession::approve( $row->id, get_current_user_id(), array( 'accept' => 'all' ) );
		return CountApplier::apply( $row->id, get_current_user_id() );
	}

	/**
	 * Writes a raw ledger line.
	 *
	 * @param int                  $id     Product.
	 * @param float                $before Before.
	 * @param float                $change Change.
	 * @param float                $after  After.
	 * @param string               $type   Type.
	 * @param array<string, mixed> $extra  More columns.
	 * @return int Line id.
	 */
	private function line( $id, $before, $change, $after, $type, array $extra = array() ) {
		return LedgerWriter::write(
			array_merge(
				array(
					'product_id' => $id,
					'type'       => $type,
					'source'     => 'test',
					'qty_before' => $before,
					'qty_change' => $change,
					'qty_after'  => $after,
				),
				$extra
			)
		);
	}

	/**
	 * Ledger lines of a product, oldest first.
	 *
	 * @param int    $id   Product.
	 * @param string $type Type.
	 * @return object[]
	 */
	private function ledgerLines( $id, $type ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE product_id = %d AND type = %s ORDER BY id', $id, $type ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Simple product with tracked stock (creation lines removed).
	 *
	 * @param float $stock Stock.
	 * @return int
	 */
	private function product( $stock ) {
		global $wpdb;
		$product = new \WC_Product_Simple();
		$product->set_name( 'SIA verify test' );
		$product->set_regular_price( '10' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $stock );
		$product->save();
		$this->products[] = $product->get_id();
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $product->get_id() ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		StockCaptureController::reset();
		return $product->get_id();
	}

	/**
	 * Paid order (stock reduced).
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
		$order->update_status( 'processing' );
		StockCaptureController::reset();
		return wc_get_order( $order->get_id() );
	}

	/**
	 * Order item id holding a product.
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
	 * Asserts not a WP_Error.
	 *
	 * @param mixed  $actual  Value.
	 * @param string $message Message.
	 * @return void
	 */
	private function assertNotWPError( $actual, $message = '' ) {
		$this->assertNotInstanceOf( \WP_Error::class, $actual, $message . ( is_wp_error( $actual ) ? ' ' . $actual->get_error_message() : '' ) );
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

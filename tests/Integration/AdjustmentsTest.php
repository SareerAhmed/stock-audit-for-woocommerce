<?php
/**
 * Module 6 tests: adjustments, goods received, approval thresholds, undo and
 * background batches (SPEC 7.2).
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
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Adjustments.
 */
class AdjustmentsTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Products to delete.
	 *
	 * @var int[]
	 */
	private $products = array();

	/**
	 * Users to delete.
	 *
	 * @var int[]
	 */
	private $users = array();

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
		Scheduler::cancel( AdjustmentService::HOOK_APPLY );
		Scheduler::cancel( AdjustmentService::HOOK_UNDO );

		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Adjustments::tableName() . ' WHERE created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( $ids as $id ) {
			$wpdb->delete( AdjustmentLines::tableName(), array( 'adjustment_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( Adjustments::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( array_chunk( array_reverse( $this->products ), 200 ) as $chunk ) {
			foreach ( $chunk as $id ) {
				$product = wc_get_product( $id );
				if ( $product ) {
					$product->delete( true );
				}
			}
			$in = implode( ',', array_map( 'intval', $chunk ) );
			$wpdb->query( 'DELETE FROM ' . Ledger::tableName() . " WHERE product_id IN ({$in})" ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->query( 'DELETE FROM ' . PriceHistory::tableName() . " WHERE product_id IN ({$in})" ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		$wpdb->query( $wpdb->prepare( 'DELETE e FROM ' . Events::tableName() . ' e LEFT JOIN ' . Ledger::tableName() . ' l ON l.event_id = e.id WHERE l.id IS NULL AND e.created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.

		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->users as $user_id ) {
			wp_delete_user( $user_id );
		}
		if ( null === $this->savedSettings ) {
			delete_option( Configs::EXT_SETTINGS_KEY );
		} else {
			update_option( Configs::EXT_SETTINGS_KEY, $this->savedSettings );
		}
		remove_filter( 'pre_wp_mail', '__return_true' );
		parent::tear_down();
	}

	/*
	 * ------------------------------------------------------------------
	 * Plan and apply.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Set, add and remove in one adjustment; one reason; one ledger line per
	 * product, all in one event and pointing to the adjustment.
	 *
	 * @return void
	 */
	public function test_set_add_remove_with_one_reason() {
		$a = $this->product( 10 );
		$b = $this->product( 10 );
		$c = $this->product( 10 );

		$row = AdjustmentService::create(
			array(
				'mode'   => 'add',
				'reason' => 'count-correction',
				'note'   => 'Shelf check',
				'lines'  => array(
					array(
						'product_id' => $a,
						'qty'        => 4,
						'mode'       => 'set',
					),
					array(
						'product_id' => $b,
						'qty'        => 3,
					),
					array(
						'product_id' => $c,
						'qty'        => 2,
						'mode'       => 'remove',
					),
				),
			),
			get_current_user_id()
		);

		$this->assertSame( 'applied', $row->status );
		$this->assertEquals( 4, $this->stock( $a ) );
		$this->assertEquals( 13, $this->stock( $b ) );
		$this->assertEquals( 8, $this->stock( $c ) );
		$this->assertEquals( 11, $row->qty_total, '6 + 3 + 2 units moved.' );

		$lines = $this->ledger( array( $a, $b, $c ) );
		$this->assertCount( 3, $lines );
		$this->assertSame( array( 'adjustment' ), array_unique( wp_list_pluck( $lines, 'type' ) ) );
		$this->assertSame( array( (string) $row->id ), array_unique( wp_list_pluck( $lines, 'ref_id' ) ) );
		$this->assertSame( array( 'Shelf check' ), array_unique( wp_list_pluck( $lines, 'note' ) ) );
		$this->assertSame( array( (string) $row->event_id ), array_unique( wp_list_pluck( $lines, 'event_id' ) ) );
		$this->assertEquals( 3, $this->eventLines( $row->event_id ) );
	}

	/**
	 * Preview changes nothing and reports each line's problem.
	 *
	 * @return void
	 */
	public function test_preview_and_line_errors() {
		$a       = $this->product( 5 );
		$no      = $this->product( null );
		$missing = 999999999;

		$plan = AdjustmentService::plan(
			array(
				'mode'   => 'remove',
				'reason' => 'damaged',
				'lines'  => array(
					array(
						'product_id' => $a,
						'qty'        => 2,
					),
					array(
						'product_id' => $no,
						'qty'        => 1,
					),
					array(
						'product_id' => $missing,
						'qty'        => 1,
					),
					array(
						'product_id' => $a,
						'qty'        => 1,
					),
					array(
						'code' => 'no-such-code-' . wp_generate_password( 6, false ),
						'qty'  => 1,
					),
				),
			),
			get_current_user_id()
		);
		$this->assertCount( 1, $plan['lines'] );
		$this->assertEquals( -2, $plan['lines'][0]['change'] );
		$this->assertEquals( 3, $plan['lines'][0]['after'] );
		$this->assertSame( array( 1, 2, 3, 4 ), wp_list_pluck( $plan['errors'], 'index' ) );
		$this->assertEquals( 5, $this->stock( $a ), 'Preview changes no stock.' );

		$this->assertTrue(
			is_wp_error(
				AdjustmentService::create(
					array(
						'lines' => array(
							array(
								'product_id' => $a,
								'qty'        => 1,
							),
						),
					),
					get_current_user_id()
				)
			),
			'A reason is required.'
		);
		$wrong = AdjustmentService::create(
			array(
				'mode'   => 'add',
				'reason' => 'damaged',
				'lines'  => array(
					array(
						'product_id' => $a,
						'qty'        => 1,
					),
				),
			),
			get_current_user_id()
		);
		$this->assertSame( 'ext_sia_adjustment_invalid', $wrong->get_error_code(), '"Damaged" cannot raise stock.' );
	}

	/**
	 * A variation that uses its parent's stock is adjusted on the parent.
	 *
	 * @return void
	 */
	public function test_parent_managed_variation() {
		list( $parent, $variation ) = $this->variableWithParentStock( 8 );
		$row                        = AdjustmentService::create(
			array(
				'mode'   => 'remove',
				'reason' => 'lost',
				'lines'  => array(
					array(
						'product_id' => $variation,
						'qty'        => 3,
					),
				),
			),
			get_current_user_id()
		);
		$this->assertSame( 'applied', $row->status );
		$this->assertEquals( 5, $this->stock( $parent ) );
		$this->assertEquals( $parent, (int) AdjustmentService::lines( $row->id )[0]->product_id );
	}

	/**
	 * Goods received: SKU code, supplier, reference, default reason "Received".
	 *
	 * @return void
	 */
	public function test_goods_received_by_code() {
		$sku = 'SIA-GR-' . wp_generate_password( 6, false );
		$a   = $this->product( 2, $sku );
		$row = AdjustmentService::create(
			array(
				'kind'      => 'receipt',
				'supplier'  => 'Acme Ltd',
				'reference' => 'PO-77',
				'lines'     => array(
					array(
						'code' => $sku,
						'qty'  => 12,
					),
				),
			),
			get_current_user_id()
		);
		$this->assertSame( 'applied', $row->status );
		$this->assertSame( 'Acme Ltd', $row->supplier );
		$this->assertSame( 'PO-77', $row->reference );
		$this->assertEquals( 14, $this->stock( $a ) );
		$line = $this->ledger( array( $a ) )[0];
		$this->assertSame( 'receipt', $line->type );
		$this->assertSame( 'goods_received', $line->source );
		$this->assertEquals( \EXT_SIA\Services\Reasons\ReasonRepository::findBySlug( 'received' )->id, $line->reason_id );

		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/products/lookup' );
		$request->set_query_params( array( 'code' => $sku ) );
		$this->assertSame( $a, rest_do_request( $request )->get_data()['id'] );
		$request->set_query_params( array( 'code' => 'nothing-' . wp_generate_password( 6, false ) ) );
		$this->assertSame( 404, rest_do_request( $request )->get_status() );
	}

	/*
	 * ------------------------------------------------------------------
	 * Approval.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Above the threshold: pending, no stock change; approve applies it,
	 * reject never does. An approver is not held.
	 *
	 * @return void
	 */
	public function test_threshold_holds_until_approved() {
		$this->thresholds( 5, 0 );
		$a     = $this->product( 20 );
		$clerk = $this->user( 'subscriber', array( 'ext_sia_adjust_stock' ) );
		$input = array(
			'mode'   => 'remove',
			'reason' => 'damaged',
			'lines'  => array(
				array(
					'product_id' => $a,
					'qty'        => 6,
				),
			),
		);

		wp_set_current_user( $clerk );
		$held = AdjustmentService::create( $input, $clerk );
		$this->assertSame( 'pending', $held->status );
		$this->assertEquals( 20, $this->stock( $a ), 'Pending changes no stock.' );
		$this->assertCount( 0, $this->ledger( array( $a ) ) );

		$approve = new \WP_REST_Request( 'POST', '/ext-sia/v1/adjustments/' . $held->id . '/approve' );
		$this->assertSame( 403, rest_do_request( $approve )->get_status(), 'The clerk cannot approve.' );

		wp_set_current_user( $this->adminId() );
		$response = rest_do_request( $approve );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'applied', $response->get_data()['status'] );
		$this->assertEquals( 14, $this->stock( $a ) );
		$this->assertSame( 409, rest_do_request( $approve )->get_status(), 'Approved only once.' );

		wp_set_current_user( $clerk );
		$rejected = AdjustmentService::create( $input, $clerk );
		wp_set_current_user( $this->adminId() );
		$reject = new \WP_REST_Request( 'POST', '/ext-sia/v1/adjustments/' . $rejected->id . '/reject' );
		$reject->set_body_params( array( 'note' => 'Not on the shelf' ) );
		$this->assertSame( 'rejected', rest_do_request( $reject )->get_data()['status'] );
		$this->assertEquals( 14, $this->stock( $a ) );

		// The list names who reviewed it with the right word.
		$name = get_userdata( $this->adminId() )->display_name;
		$html = $this->historyPage( 'rejected' );
		$this->assertStringContainsString( 'Rejected by ' . $name, $html );
		$this->assertStringNotContainsString( 'Approved by', $html );
		$this->assertStringContainsString( 'Approved by ' . $name, $this->historyPage( 'applied' ) );

		$own = AdjustmentService::create( $input, $this->adminId() );
		$this->assertSame( 'applied', $own->status, 'An approver is not held.' );
		$this->assertEquals( $this->adminId(), $own->approved_by );
	}

	/**
	 * The value threshold uses cost; products without a cost add no value.
	 *
	 * @return void
	 */
	public function test_value_threshold() {
		$this->thresholds( 0, 50 );
		$a = $this->product( 20 );
		update_post_meta( $a, '_ext_sia_cost', '10' );
		$clerk = $this->user( 'subscriber', array( 'ext_sia_adjust_stock' ) );

		$plan = AdjustmentService::plan(
			array(
				'mode'   => 'remove',
				'reason' => 'damaged',
				'lines'  => array(
					array(
						'product_id' => $a,
						'qty'        => 6,
					),
				),
			),
			$clerk
		);
		$this->assertEquals( 60, $plan['value_total'] );
		$this->assertTrue( $plan['needs_approval'] );

		$receipt = AdjustmentService::plan(
			array(
				'kind'  => 'receipt',
				'lines' => array(
					array(
						'product_id' => $a,
						'qty'        => 600,
					),
				),
			),
			$clerk
		);
		$this->assertFalse( $receipt['needs_approval'], 'Goods received are not held.' );
	}

	/*
	 * ------------------------------------------------------------------
	 * Undo.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Undo reverses only the adjustment's own change; a sale made since stays
	 * counted. Undo is once only and needs adjust + approve.
	 *
	 * @return void
	 */
	public function test_undo_keeps_later_sales() {
		$a   = $this->product( 10 );
		$b   = $this->product( 10 );
		$row = AdjustmentService::create(
			array(
				'mode'   => 'set',
				'reason' => 'count-correction',
				'lines'  => array(
					array(
						'product_id' => $a,
						'qty'        => 4,
					),
					array(
						'product_id' => $b,
						'qty'        => 15,
					),
				),
			),
			get_current_user_id()
		);
		wc_update_product_stock( $a, 1, 'decrease' );
		wc_update_product_stock( $b, 2, 'decrease' );

		$clerk = $this->user( 'subscriber', array( 'ext_sia_adjust_stock' ) );
		wp_set_current_user( $clerk );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/adjustments/' . $row->id . '/undo' ) )->get_status() );

		wp_set_current_user( $this->adminId() );
		$response = rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/adjustments/' . $row->id . '/undo' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'undone', $response->get_data()['status'] );
		$this->assertEquals( 9, $this->stock( $a ), '4 - 1 sold + 6 back.' );
		$this->assertEquals( 8, $this->stock( $b ), '15 - 2 sold - 5 back.' );

		$undo_lines = array_values( wp_list_filter( $this->ledger( array( $a, $b ) ), array( 'type' => 'adjustment_undo' ) ) );
		$this->assertCount( 2, $undo_lines );
		$this->assertNotEmpty( $undo_lines[0]->corrects_id, 'Undo points to the line it reverses.' );
		$this->assertSame( 409, rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/adjustments/' . $row->id . '/undo' ) )->get_status() );
	}

	/*
	 * ------------------------------------------------------------------
	 * Background batches.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Large adjustment: applied in Action Scheduler batches of 100, one event.
	 * Undo runs in batches too.
	 *
	 * 250 products by default (about 5 minutes here). SPEC 7.2's 1,000+ case:
	 * EXT_SIA_BATCH_TEST_SIZE=1050 phpunit --group slow (about 22 minutes on the
	 * dev site; passed 2026-12-14).
	 *
	 * @group slow
	 * @return void
	 */
	public function test_large_adjustment_runs_in_batches_as_one_event() {
		$this->assertTrue( Scheduler::available(), 'Action Scheduler is needed for this test.' );
		$size  = (int) getenv( 'EXT_SIA_BATCH_TEST_SIZE' );
		$count = max( 101, $size > 0 ? $size : 250 );
		$lines = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$lines[] = array(
				'product_id' => $this->product( 10 ),
				'qty'        => 1,
			);
		}

		$row = AdjustmentService::create(
			array(
				'mode'   => 'remove',
				'reason' => 'expired',
				'lines'  => $lines,
			),
			get_current_user_id()
		);
		$this->assertSame( 'applying', $row->status, 'Large adjustments go to the background.' );
		$this->assertTrue( Scheduler::has( AdjustmentService::HOOK_APPLY, array( (int) $row->id ) ) );

		$batches = $this->drain( AdjustmentService::HOOK_APPLY, $row->id );
		$this->assertSame( (int) ceil( $count / AdjustmentService::BATCH ), $batches );
		$row = AdjustmentService::find( $row->id );
		$this->assertSame( 'applied', $row->status );
		$this->assertEquals( 9, $this->stock( end( $lines )['product_id'] ) );

		global $wpdb;
		$events = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT event_id FROM ' . Ledger::tableName() . ' WHERE ref_type = %s AND ref_id = %d AND type = %s', 'adjustment', $row->id, 'adjustment' ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertSame( array( (string) $row->event_id ), $events, 'One grouped event.' );
		$this->assertEquals( $count, $this->eventLines( $row->event_id ) );

		$undo = AdjustmentService::undo( $row->id, get_current_user_id() );
		$this->assertSame( 'undoing', $undo->status );
		$this->drain( AdjustmentService::HOOK_UNDO, $row->id );
		$this->assertSame( 'undone', AdjustmentService::find( $row->id )->status );
		$this->assertEquals( 10, $this->stock( $lines[0]['product_id'] ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * REST and CLI.
	 * ------------------------------------------------------------------
	 */

	/**
	 * REST create, list, one item, preview; permissions.
	 *
	 * @return void
	 */
	public function test_rest_routes() {
		$a       = $this->product( 3 );
		$request = new \WP_REST_Request( 'POST', '/ext-sia/v1/adjustments/preview' );
		$request->set_header( 'Content-Type', 'application/json' );
		$body = wp_json_encode(
			array(
				'mode'   => 'add',
				'reason' => 'received',
				'lines'  => array(
					array(
						'product_id' => $a,
						'qty'        => 2,
					),
				),
			)
		);
		$request->set_body( $body );
		$preview = rest_do_request( $request );
		$this->assertSame( 200, $preview->get_status() );
		$this->assertEquals( 5, $preview->get_data()['lines'][0]['after'] );
		$this->assertEquals( 3, $this->stock( $a ) );

		$create = new \WP_REST_Request( 'POST', '/ext-sia/v1/adjustments' );
		$create->set_header( 'Content-Type', 'application/json' );
		$create->set_body( $body );
		$created = rest_do_request( $create );
		$this->assertSame( 201, $created->get_status() );
		$this->assertSame( 'applied', $created->get_data()['status'] );
		$this->assertEquals( 5, $this->stock( $a ) );

		$list = new \WP_REST_Request( 'GET', '/ext-sia/v1/adjustments' );
		$list->set_query_params( array( 'status' => 'applied' ) );
		$items = rest_do_request( $list )->get_data();
		$this->assertSame( $created->get_data()['id'], $items[0]['id'] );

		$one = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/adjustments/' . $created->get_data()['id'] ) )->get_data();
		$this->assertSame( 'applied', $one['lines'][0]['result'] );
		$this->assertStringContainsString( 'event=', $one['ledger_url'] );

		wp_set_current_user( $this->user( 'customer' ) );
		$this->assertSame( 403, rest_do_request( $create )->get_status() );
		$this->assertSame( 403, rest_do_request( $list )->get_status() );
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Runs queued batches the way Action Scheduler would.
	 *
	 * @param string $hook Hook.
	 * @param int    $id   Adjustment id.
	 * @return int Batches run.
	 */
	private function drain( $hook, $id ) {
		$runs = 0;
		while ( Scheduler::has( $hook, array( (int) $id ) ) && $runs < 50 ) {
			Scheduler::cancel( $hook, array( (int) $id ) );
			do_action( $hook, (int) $id );
			++$runs;
		}
		return $runs;
	}

	/**
	 * Sets approval thresholds.
	 *
	 * @param float $qty   Quantity.
	 * @param float $value Value.
	 * @return void
	 */
	private function thresholds( $qty, $value ) {
		update_option(
			Configs::EXT_SETTINGS_KEY,
			array(
				'reasons_and_approvals' => array(
					'approval_qty_threshold'   => array( 'value' => $qty ),
					'approval_value_threshold' => array( 'value' => $value ),
				),
			)
		);
	}

	/**
	 * Ledger lines of products, oldest first.
	 *
	 * @param int[] $ids Product ids.
	 * @return object[]
	 */
	private function ledger( array $ids ) {
		global $wpdb;
		$in = implode( ',', array_map( 'intval', $ids ) );
		return $wpdb->get_results( 'SELECT * FROM ' . Ledger::tableName() . " WHERE product_id IN ({$in}) ORDER BY id" ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Line count of an event.
	 *
	 * @param int $event_id Event id.
	 * @return int
	 */
	private function eventLines( $event_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT line_count FROM ' . Events::tableName() . ' WHERE id = %d', $event_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Stock now.
	 *
	 * @param int $id Product id.
	 * @return float
	 */
	private function stock( $id ) {
		wp_cache_delete( $id, 'post_meta' );
		return (float) wc_get_product( $id )->get_stock_quantity( 'edit' );
	}

	/**
	 * Simple product (creation lines removed).
	 *
	 * @param float|null $stock Stock, null = not tracked.
	 * @param string     $sku   SKU.
	 * @return int
	 */
	private function product( $stock, $sku = '' ) {
		global $wpdb;
		$product = new \WC_Product_Simple();
		$product->set_name( 'SIA adjust test' );
		if ( '' !== $sku ) {
			$product->set_sku( $sku );
		}
		if ( null !== $stock ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $stock );
		}
		$product->save();
		$this->products[] = $product->get_id();
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $product->get_id() ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		StockCaptureController::reset();
		return $product->get_id();
	}

	/**
	 * Variable product whose variation uses the parent's stock.
	 *
	 * @param float $stock Parent stock.
	 * @return int[] Parent id, variation id.
	 */
	private function variableWithParentStock( $stock ) {
		global $wpdb;
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S' ) );
		$attribute->set_variation( true );

		$parent = new \WC_Product_Variable();
		$parent->set_name( 'SIA adjust variable' );
		$parent->set_attributes( array( $attribute ) );
		$parent->set_manage_stock( true );
		$parent->set_stock_quantity( $stock );
		$parent->save();
		$this->products[] = $parent->get_id();

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => 'S' ) );
		$variation->set_regular_price( '5' );
		$variation->save();
		$this->products[] = $variation->get_id();

		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $parent->get_id() ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		StockCaptureController::reset();
		return array( $parent->get_id(), $variation->get_id() );
	}

	/**
	 * Creates a user, optionally with extra capabilities.
	 *
	 * @param string   $role Role.
	 * @param string[] $caps Capabilities.
	 * @return int
	 */
	private function user( $role, array $caps = array() ) {
		$id   = wp_insert_user(
			array(
				'user_login' => 'ext_sia_adj_' . wp_generate_password( 8, false, false ),
				'user_pass'  => wp_generate_password( 24 ),
				'user_email' => 'ext_sia_adj_' . wp_generate_password( 8, false, false ) . '@example.invalid',
				'role'       => $role,
			)
		);
		$user = get_user_by( 'id', $id );
		foreach ( $caps as $cap ) {
			$user->add_cap( $cap );
		}
		$this->users[] = $id;
		return $id;
	}

	/**
	 * The adjustments list for one status, as the admin page renders it.
	 *
	 * @param string $status Status filter.
	 * @return string
	 */
	private function historyPage( $status ) {
		$_GET = array(
			'page'   => 'ext-sia-adjustments',
			'tab'    => 'history',
			'status' => $status,
		);
		ob_start();
		\EXT_SIA\Controllers\BackendController::renderPage();
		$html = (string) ob_get_clean();
		$_GET = array();
		return $html;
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

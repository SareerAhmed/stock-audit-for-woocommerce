<?php
/**
 * Rebuilt history (M12)
 *
 * @package EXT_SIA\Tests\Integration
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Etc\Configs;
use EXT_SIA\Services\Anomalies\DirectDbCheck;
use EXT_SIA\Models\Anomalies;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\History\HistoryRebuilder;
use EXT_SIA\Services\History\OrderNoteParser;
use EXT_SIA\Services\Reports\StockAsOf;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class HistoryRebuildTest
 *
 * Orders dated before the live ledger starts ("base"), with notes in the
 * wording WooCommerce writes (VERIFY-NOTES M12), one in another language,
 * and one order with no notes. P has stock 20 now and no live lines:
 *
 * - A: reduced 3 (base −15 d), refund restock 1 (base −10 d)
 * - B: reduced 4 (base −8 d), stock put back 4 (base −7 d)
 * - C: reduced 2, note in French wording (base −5 d)
 * - D: admin item edit −1 (base −3 d)
 * - E (Q, stock 5 now): no notes, `_reduced_stock` 2, paid base −4 d
 * - G: reduced 9 at base −60 d: outside a 1-month window
 *
 * P moves −5 in the window, so its rebuilt opening balance is 25; Q's is 7.
 *
 * The rebuild reads every order of the site in the window; tear_down
 * removes all rebuilt lines and restores the progress option.
 */
class HistoryRebuildTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Products made.
	 *
	 * @var int[]
	 */
	private $products = array();

	/**
	 * Orders made.
	 *
	 * @var \WC_Order[]
	 */
	private $orders = array();

	/**
	 * Users made.
	 *
	 * @var int[]
	 */
	private $users = array();

	/**
	 * Progress option before the test.
	 *
	 * @var mixed
	 */
	private $savedProgress = false;

	/**
	 * Settings before the test.
	 *
	 * @var mixed
	 */
	private $savedSettings = null;

	/**
	 * The site's own rebuild steps waiting in Action Scheduler before the test
	 * (a rebuild queued by activation), put back afterwards.
	 *
	 * @var array<int, array{hook: string, args: array<int|string, mixed>}>
	 */
	private $savedActions = array();

	/**
	 * The site's own rebuilt ledger lines before the test (a rebuild in a test
	 * replaces them), put back afterwards.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $savedRebuilt = array();

	/**
	 * Saves options; admin.
	 */
	protected function set_up() {
		parent::set_up();
		$this->savedProgress = get_option( HistoryRebuilder::OPTION, false );
		global $wpdb;
		$this->savedRebuilt  = (array) $wpdb->get_results( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE is_rebuilt = 1', ARRAY_A ); // phpcs:ignore WordPress.DB -- Test-only query: the site's own rebuilt lines, put back in tear_down().
		$this->savedSettings = get_option( Configs::EXT_SETTINGS_KEY, null );
		// Each test starts with no rebuild: a site whose own rebuild is still running
		// (just activated) has its waiting steps set aside and put back in tear_down().
		$this->savedActions = array();
		foreach ( array( HistoryRebuilder::HOOK_BATCH, HistoryRebuilder::HOOK_BALANCE ) as $hook ) {
			$waiting = function_exists( 'as_get_scheduled_actions' ) ? as_get_scheduled_actions(
				array(
					'hook'     => $hook,
					'group'    => \EXT_SIA\Core\Scheduler::GROUP,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => -1,
				)
			) : array();
			foreach ( $waiting as $action ) {
				$this->savedActions[] = array(
					'hook' => $hook,
					'args' => $action->get_args(),
				);
			}
			\EXT_SIA\Core\Scheduler::cancel( $hook );
		}
		delete_option( HistoryRebuilder::OPTION );
		StockCaptureController::reset();
		update_option( 'woocommerce_manage_stock', 'yes' );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * Removes everything made.
	 */
	protected function tear_down() {
		global $wpdb;
		\EXT_SIA\Core\Scheduler::cancel( HistoryRebuilder::HOOK_BATCH );
		\EXT_SIA\Core\Scheduler::cancel( HistoryRebuilder::HOOK_BALANCE );
		// Rebuilt lines are replaced by a rebuild: drop the test's and put the
		// site's own back (order_gap lines included), with their ids.
		$wpdb->query( 'DELETE FROM ' . Ledger::tableName() . ' WHERE is_rebuilt = 1' ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( $this->savedRebuilt as $row ) {
			$wpdb->insert( Ledger::tableName(), $row ); // phpcs:ignore WordPress.DB -- Test-only: restores the site's own lines.
		}
		foreach ( $this->orders as $order ) {
			$order->delete( true );
		}
		foreach ( array_reverse( $this->products ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
			}
			$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->users as $user_id ) {
			wp_delete_user( $user_id );
		}
		if ( false === $this->savedProgress ) {
			delete_option( HistoryRebuilder::OPTION );
		} else {
			update_option( HistoryRebuilder::OPTION, $this->savedProgress, false );
		}
		foreach ( $this->savedActions as $action ) {
			\EXT_SIA\Core\Scheduler::enqueue( $action['hook'], $action['args'] );
		}
		if ( null === $this->savedSettings ) {
			delete_option( Configs::EXT_SETTINGS_KEY );
		} else {
			update_option( Configs::EXT_SETTINGS_KEY, $this->savedSettings );
		}
		StockCaptureController::reset();
		parent::tear_down();
	}

	/**
	 * Note parsing does not depend on the translated words.
	 */
	public function test_note_parser() {
		$mug = OrderNoteParser::itemChanges( 'Stock levels reduced: Mug (26&rarr;23), Big Mug (5&rarr;4)', array( 'Mug' ) );
		$this->assertCount( 1, $mug, '"Mug" does not match inside "Big Mug".' );
		$this->assertEquals( array( 26, 23 ), array( $mug[0]['from'], $mug[0]['to'] ) );
		$this->assertCount( 1, OrderNoteParser::itemChanges( 'Stock levels reduced: Mug (26&rarr;23), Big Mug (5&rarr;4)', array( 'Big Mug' ) ) );
		$tissu = OrderNoteParser::itemChanges( 'Niveaux de stock réduits : Tissu (4,5→2)', array( 'Tissu' ) );
		$this->assertEquals( array( 4.5, 2 ), array( $tissu[0]['from'], $tissu[0]['to'] ), 'Decimal comma, French wording.' );
		$this->assertEquals( 0.0, OrderNoteParser::itemChanges( 'Adjusted stock: Cap &ndash; 3&rarr;0', array( 'Cap' ) )[0]['to'] );
		$this->assertSame( array(), OrderNoteParser::itemChanges( 'Order status changed from Pending to Processing.', array( 'Mug' ) ) );

		$this->assertEquals(
			array(
				'from' => 3,
				'to'   => 5,
			),
			OrderNoteParser::refundChange( 'Bestand von Artikel #12 wurde von 3 auf 5 erhöht.', 12 )
		);
		$this->assertNull( OrderNoteParser::refundChange( 'Item #123 stock increased from 3 to 5.', 12 ), '#12 is not #123.' );
		$this->assertNull( OrderNoteParser::refundChange( 'Item #12 stock increased from 5 to 3.', 12 ), 'A restock goes up.' );
	}

	/**
	 * The rebuild writes the order movements with balances worked back from
	 * today's stock and an opening balance; re-running replaces them.
	 */
	public function test_rebuild() {
		list( $p, $q, $base, $outside ) = $this->scenario();

		$progress = HistoryRebuilder::start( 1, true );
		$this->assertSame( 'done', $progress['status'] );
		$this->assertGreaterThanOrEqual( 5, $progress['done'] );
		$this->assertGreaterThanOrEqual( 2, $progress['products'] );

		$lines = $this->rebuilt( $p );
		$this->assertSame(
			array( 'rebuilt', 'sale', 'refund', 'sale', 'cancel', 'sale', 'order_edit' ),
			wp_list_pluck( $lines, 'type' ),
			'Oldest first: opening balance, then each order movement.'
		);
		$this->assertSame(
			array( 0.0, -3.0, 1.0, -4.0, 4.0, -2.0, -1.0 ),
			array_map( 'floatval', wp_list_pluck( $lines, 'qty_change' ) )
		);
		$this->assertSame(
			array( 25.0, 22.0, 23.0, 19.0, 23.0, 21.0, 20.0 ),
			array_map( 'floatval', wp_list_pluck( $lines, 'qty_after' ) ),
			'Worked back from today\'s 20.'
		);
		foreach ( $lines as $i => $line ) {
			$this->assertSame( '1', (string) $line->is_rebuilt );
			if ( $i ) {
				$this->assertEquals( (float) $lines[ $i - 1 ]->qty_after, (float) $line->qty_before, 'Each line starts where the last ended.' );
				$this->assertSame( 'order_note', $line->source );
				$this->assertNotEmpty( $line->order_id );
				$this->assertEquals( 10, (float) $line->unit_price, 'Price from the order item.' );
			}
		}
		$this->assertSame( 'rebuilt', $lines[0]->source );
		$this->assertEquals( 25, (float) $lines[0]->qty_before );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', strtotime( $base . ' UTC -1 month' ) ), $lines[0]->created_at, 'At the start of the window.' );
		$this->assertSame( 'Rebuilt opening balance', \EXT_SIA\Services\Ledger\Labels::type( 'rebuilt' ) );

		$q_lines = $this->rebuilt( $q );
		$this->assertSame( array( 'rebuilt', 'sale' ), wp_list_pluck( $q_lines, 'type' ) );
		$this->assertSame( 'order_items', $q_lines[1]->source, 'No notes: from the order items.' );
		$this->assertEquals( array( 7, 5 ), array( (float) $q_lines[0]->qty_after, (float) $q_lines[1]->qty_after ) );

		$this->assertSame( 0, $this->linesForOrder( $outside ), 'Older than the window.' );

		// Stock as of a date now has history.
		$this->assertEquals( 25, StockAsOf::at( gmdate( 'Y-m-d H:i:s', strtotime( $base . ' UTC -20 days' ) ) )[ $p . '|0' ]['qty'] );
		$this->assertEquals( 23, StockAsOf::at( gmdate( 'Y-m-d H:i:s', strtotime( $base . ' UTC -6 days' ) ) )[ $p . '|0' ]['qty'] );

		// Again: replaced, not added to.
		HistoryRebuilder::start( 1, true );
		$this->assertCount( 7, $this->rebuilt( $p ) );
	}

	/**
	 * Notes after the live ledger started are not rebuilt (the live ledger
	 * has them); balances anchor on the first live line.
	 */
	public function test_live_ledger_wins() {
		global $wpdb;
		list( $p, , $base ) = $this->scenario();
		// A live line at "base": the stock was 30 then (not today's 20).
		$wpdb->insert( // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			Ledger::tableName(),
			array(
				'product_id' => $p,
				'parent_id'  => 0,
				'type'       => 'manual',
				'source'     => 'test',
				'qty_before' => 30,
				'qty_change' => -10,
				'qty_after'  => 20,
				'user_id'    => 0,
				'is_rebuilt' => 0,
				'created_at' => $base,
			)
		);
		// A note after base on order A.
		$this->note( $this->orders[0], 'Stock levels reduced: SIA rebuild P (20&rarr;19)', gmdate( 'Y-m-d H:i:s', strtotime( $base . ' UTC +1 hour' ) ) );

		HistoryRebuilder::start( 1, true );
		$lines = $this->rebuilt( $p );
		$this->assertCount( 7, $lines, 'The later note is not rebuilt.' );
		$this->assertEquals( 30, (float) end( $lines )->qty_after, 'Anchored on the live line\'s stock before.' );
		$this->assertEquals( 35, (float) $lines[0]->qty_after );
	}

	/**
	 * A sale made while the plugin was off (after the live ledger started)
	 * is written from the order's note by the direct database check, as a
	 * rebuilt line of that order; only the rest of the difference is an
	 * unknown change. Running the check or a rebuild again adds nothing and
	 * keeps that line.
	 *
	 * @return void
	 */
	public function test_sale_while_plugin_was_off() {
		global $wpdb;
		$p    = $this->product( 'SIA gap P', 7 );
		$base = gmdate( 'Y-m-d H:i:s', time() - 2 * HOUR_IN_SECONDS );
		$wpdb->insert( // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			Ledger::tableName(),
			array(
				'product_id' => $p,
				'parent_id'  => 0,
				'type'       => 'manual',
				'source'     => 'test',
				'qty_before' => 0,
				'qty_change' => 10,
				'qty_after'  => 10,
				'user_id'    => 0,
				'is_rebuilt' => 0,
				'created_at' => $base,
			)
		);
		// Plugin off: the order took 2 (WooCommerce's note), and 1 more went by raw SQL. Stock is 7.
		$order = $this->order( $p, 2, gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) );
		$this->note( $order, 'Stock levels reduced: SIA gap P (10&rarr;8)', gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ) );

		$this->assertSame( 1, DirectDbCheck::run(), 'Only the raw SQL change is unknown.' );
		$lines = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE product_id = %d AND created_at > %s ORDER BY created_at, id', $p, $base ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertCount( 2, $lines );
		$this->assertSame( 'sale', $lines[0]->type );
		$this->assertSame( HistoryRebuilder::SOURCE_GAP, $lines[0]->source );
		$this->assertSame( '1', (string) $lines[0]->is_rebuilt );
		$this->assertSame( $order->get_id(), (int) $lines[0]->order_id );
		$this->assertEquals( array( 10, -2, 8 ), array( (float) $lines[0]->qty_before, (float) $lines[0]->qty_change, (float) $lines[0]->qty_after ) );
		$this->assertSame( 'direct_db', $lines[1]->type );
		$this->assertEquals( array( 8, -1, 7 ), array( (float) $lines[1]->qty_before, (float) $lines[1]->qty_change, (float) $lines[1]->qty_after ) );

		$this->assertSame( 0, DirectDbCheck::run(), 'Nothing left to explain.' );
		HistoryRebuilder::start( 1, true );
		$this->assertSame( 1, $this->linesForOrder( $order->get_id() ), 'A rebuild keeps the line and adds no copy.' );
		$this->assertLedgerAddsUp( array( $p ) );
		$wpdb->delete( Anomalies::tableName(), array( 'product_id' => $p ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Deactivating the plugin while a rebuild runs removes its waiting steps.
	 * The rebuild must not stay "running" for ever: reactivation queues it
	 * again, and Tools can start it again.
	 */
	public function test_rebuild_cut_short_by_deactivation_can_run_again() {
		$this->scenario();
		$this->assertSame( 'running', HistoryRebuilder::start( 1 )['status'] );

		\EXT_SIA\ext_sia_deactivate();
		$this->assertFalse( \EXT_SIA\Core\Scheduler::has( HistoryRebuilder::HOOK_BATCH ), 'Deactivation removed the waiting step.' );

		HistoryRebuilder::onActivate();
		$this->assertSame( 'queued', HistoryRebuilder::progress()['status'], 'Reactivation queues the rebuild again.' );

		update_option( HistoryRebuilder::OPTION, array_merge( HistoryRebuilder::progress(), array( 'status' => 'running' ) ), false );
		$again = HistoryRebuilder::start( 1 );
		$this->assertFalse( is_wp_error( $again ), 'Tools can start a rebuild that has nothing left waiting.' );
		$this->assertSame( 'running', $again['status'] );
		$this->assertTrue( \EXT_SIA\Core\Scheduler::has( HistoryRebuilder::HOOK_BATCH ) );
		$this->assertSame( 'ext_sia_rebuild_running', HistoryRebuilder::start( 1 )->get_error_code(), 'A rebuild with a waiting step still refuses a second start.' );
	}

	/**
	 * Background run through the batch and balance steps; activation; REST.
	 */
	public function test_background_activation_and_rest() {
		list( $p ) = $this->scenario();

		$started = HistoryRebuilder::start( 1 );
		$this->assertSame( 'running', $started['status'] );
		$this->assertNotFalse( \EXT_SIA\Core\Scheduler::next( HistoryRebuilder::HOOK_BATCH, array( 1 ) ) );
		$this->assertSame( 'ext_sia_rebuild_running', HistoryRebuilder::start( 1 )->get_error_code() );
		$page = 1;
		while ( HistoryRebuilder::batch( $page, true ) ) {
			++$page;
		}
		$this->assertSame( 'balancing', HistoryRebuilder::progress()['status'] );
		HistoryRebuilder::balance( 0 );
		$this->assertSame( 'done', HistoryRebuilder::progress()['status'] );
		$this->assertCount( 7, $this->rebuilt( $p ) );

		delete_option( HistoryRebuilder::OPTION );
		HistoryRebuilder::onActivate();
		$this->assertSame( 'queued', HistoryRebuilder::progress()['status'] );
		HistoryRebuilder::onActivate();
		$this->assertSame( 'queued', HistoryRebuilder::progress()['status'], 'Only once.' );
		delete_option( HistoryRebuilder::OPTION );
		update_option( Configs::EXT_SETTINGS_KEY, array( 'history_rebuild' => array( 'rebuild_enabled' => false ) ) );
		HistoryRebuilder::onActivate();
		$this->assertSame( 'skipped', HistoryRebuilder::progress()['status'] );

		$get = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/tools/rebuild-history' ) );
		$this->assertSame( 200, $get->get_status() );
		$this->assertSame( 'skipped', $get->get_data()['status'] );
		$post = new \WP_REST_Request( 'POST', '/ext-sia/v1/tools/rebuild-history' );
		$post->set_param( 'months', 1 );
		$response = rest_do_request( $post );
		$this->assertSame( 202, $response->get_status() );
		$this->assertSame( 'running', $response->get_data()['status'] );
		$this->assertSame( 1, $response->get_data()['months'] );

		$manager       = wp_insert_user(
			array(
				'user_login' => 'ext_sia_rb_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => 'ext_sia_stock_counter',
			)
		);
		$this->users[] = $manager;
		wp_set_current_user( $manager );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/tools/rebuild-history' ) )->get_status() );
	}

	/**
	 * Products and orders described in the class comment.
	 *
	 * @return array P, Q, base (UTC), order G id.
	 */
	private function scenario() {
		global $wpdb;
		$p = $this->product( 'SIA rebuild P', 20 );
		$q = $this->product( 'SIA rebuild Q', 5 );

		$min  = $wpdb->get_var( 'SELECT MIN( created_at ) FROM ' . Ledger::tableName() . ' WHERE is_rebuilt = 0' ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$base = $min ? (string) $min : current_time( 'mysql', true );
		if ( ! $min ) {
			// Empty ledger (a fresh test site): the rebuild would take "now" as
			// the start of the live ledger, read seconds after this line. One
			// live line on a third product pins that start to $base.
			\EXT_SIA\Services\Ledger\LedgerWriter::write(
				array(
					'product_id' => $this->product( 'SIA rebuild anchor', 1 ),
					'type'       => 'manual',
					'source'     => 'test',
					'qty_before' => 0,
					'qty_change' => 1,
					'qty_after'  => 1,
					'created_at' => $base,
				)
			);
		}
		$day = function ( $days ) use ( $base ) {
			return gmdate( 'Y-m-d H:i:s', strtotime( $base . ' UTC -' . $days . ' days' ) );
		};

		$a = $this->order( $p, 3, $day( 15 ) );
		$this->note( $a, 'Stock levels reduced: SIA rebuild P (26&rarr;23)', $day( 15 ) );
		$this->note( $a, 'Item #' . $p . ' stock increased from 23 to 24.', $day( 10 ) );
		$b = $this->order( $p, 4, $day( 8 ) );
		$this->note( $b, 'Stock levels reduced: SIA rebuild P (24&rarr;20)', $day( 8 ) );
		$this->note( $b, 'Stock levels increased: SIA rebuild P (20&rarr;24)', $day( 7 ) );
		$c = $this->order( $p, 2, $day( 5 ) );
		$this->note( $c, 'Niveaux de stock réduits : SIA rebuild P (24&rarr;22)', $day( 5 ) );
		$d = $this->order( $p, 1, $day( 3 ) );
		$this->note( $d, 'Adjusted stock: SIA rebuild P (22&rarr;21)', $day( 3 ) );
		$this->note( $d, 'Order status changed from Pending payment to Processing.', $day( 3 ) );

		$e = $this->order( $q, 2, $day( 4 ) );
		foreach ( $e->get_items() as $item ) {
			$item->update_meta_data( '_reduced_stock', 2 );
			$item->save();
		}
		$e->set_date_paid( strtotime( $day( 4 ) . ' UTC' ) );
		$e->save();

		$g = $this->order( $p, 9, $day( 60 ) );
		$this->note( $g, 'Stock levels reduced: SIA rebuild P (40&rarr;31)', $day( 60 ) );

		return array( $p, $q, $base, $g->get_id() );
	}

	/**
	 * Product with stock now and no ledger lines.
	 *
	 * @param string $name  Name.
	 * @param int    $stock Stock.
	 * @return int
	 */
	private function product( $name, $stock ) {
		global $wpdb;
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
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
	 * A pending order dated in the past (no stock change now).
	 *
	 * @param int    $product_id Product.
	 * @param int    $qty        Quantity.
	 * @param string $date       UTC date.
	 * @return \WC_Order
	 */
	private function order( $product_id, $qty, $date ) {
		$order = wc_create_order();
		$order->add_product( wc_get_product( $product_id ), $qty );
		$order->set_date_created( strtotime( $date . ' UTC' ) );
		$order->calculate_totals( false );
		$order->save();
		$this->orders[] = $order;
		return $order;
	}

	/**
	 * A private note dated in the past.
	 *
	 * @param \WC_Order $order Order.
	 * @param string    $text  Text.
	 * @param string    $date  UTC date.
	 * @return void
	 */
	private function note( $order, $text, $date ) {
		$id = $order->add_order_note( $text );
		wp_update_comment(
			array(
				'comment_ID'       => $id,
				'comment_date'     => get_date_from_gmt( $date ),
				'comment_date_gmt' => $date,
			)
		);
	}

	/**
	 * Rebuilt lines of a product, oldest first.
	 *
	 * @param int $id Product.
	 * @return object[]
	 */
	private function rebuilt( $id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE product_id = %d AND is_rebuilt = 1 ORDER BY created_at, id', $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Rebuilt lines of an order.
	 *
	 * @param int $order_id Order.
	 * @return int
	 */
	private function linesForOrder( $order_id ) {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Ledger::tableName() . ' WHERE order_id = %d AND is_rebuilt = 1', $order_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * An administrator.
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

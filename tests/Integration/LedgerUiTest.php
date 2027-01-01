<?php
/**
 * Module 5 tests: ledger filters, pages, saved views, corrections, product
 * history panel and order box (SPEC 7.1).
 *
 * Runs against the local site (see tests/bootstrap.php). Everything created
 * here is removed in tear_down().
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\BackendController;
use EXT_SIA\Controllers\OrderController;
use EXT_SIA\Controllers\ProductController;
use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Cost\PriceChart;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\Labels;
use EXT_SIA\Services\Ledger\LedgerQuery;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Services\Ledger\SavedViews;
use EXT_SIA\Services\Reasons\ReasonRepository;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Ledger UI back end.
 */
class LedgerUiTest extends TestCase {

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
	 * Users to delete.
	 *
	 * @var int[]
	 */
	private $users = array();

	/**
	 * Category term ids to delete.
	 *
	 * @var int[]
	 */
	private $terms = array();

	/**
	 * Ledger line ids written directly by the tests.
	 *
	 * @var int[]
	 */
	private $lineIds = array();

	/**
	 * UTC start time.
	 *
	 * @var string
	 */
	private $started = '';

	/**
	 * The admin's saved views before the test (kept for the dev site).
	 *
	 * @var mixed
	 */
	private $savedViews = '';

	/**
	 * Fresh state.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		$this->started    = current_time( 'mysql', true );
		$this->savedViews = get_user_meta( $this->adminId(), SavedViews::META, true );
		delete_user_meta( $this->adminId(), SavedViews::META );
		StockCaptureController::reset();
		EventGrouper::flush();
		LedgerQuery::flushOptions();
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
		$event_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT event_id FROM ' . Ledger::tableName() . ' WHERE created_at >= %s AND event_id IS NOT NULL', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		StockCaptureController::reset();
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
		foreach ( $this->lineIds as $id ) {
			$wpdb->delete( Ledger::tableName(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		$wpdb->query( $wpdb->prepare( 'DELETE h FROM ' . PriceHistory::tableName() . " h LEFT JOIN {$wpdb->posts} p ON p.ID = h.product_id WHERE p.ID IS NULL AND h.created_at >= %s", $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( array_unique( array_map( 'intval', $event_ids ) ) as $event_id ) {
			$wpdb->delete( Events::tableName(), array( 'id' => $event_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( $this->terms as $term_id ) {
			wp_delete_term( $term_id, 'product_cat' );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->users as $user_id ) {
			wp_delete_user( $user_id );
		}
		delete_user_meta( $this->adminId(), SavedViews::META );
		if ( ! empty( $this->savedViews ) ) {
			update_user_meta( $this->adminId(), SavedViews::META, $this->savedViews );
		}
		LedgerQuery::flushOptions();
		remove_filter( 'pre_wp_mail', '__return_true' );
		// Event rows written during this test that no longer have any ledger line.
		$wpdb->query( $wpdb->prepare( 'DELETE e FROM ' . Events::tableName() . ' e LEFT JOIN ' . Ledger::tableName() . ' l ON l.event_id = e.id WHERE l.id IS NULL AND e.created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		parent::tear_down();
	}

	/*
	 * ------------------------------------------------------------------
	 * Filters and pages.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Raw filters from URLs are cleaned: lists, bad dates, unknown keys.
	 *
	 * @return void
	 */
	public function test_sanitize_filters() {
		$clean = LedgerQuery::sanitize(
			array(
				'product' => '12, 7,abc,0,12',
				'source'  => array( 'product_screen', '<b>x</b>' ),
				'order'   => '33',
				'from'    => '2026-02-30',
				'to'      => '2026-03-01',
				'evil'    => 'DROP TABLE',
				'sku'     => '',
			)
		);
		$this->assertSame(
			array(
				'product' => array( 12, 7 ),
				'source'  => array( 'product_screen', 'x' ),
				'order'   => 33,
				'to'      => '2026-03-01',
			),
			$clean
		);
	}

	/**
	 * Every SPEC 7.1 filter narrows the lines; a parent includes its variations.
	 *
	 * @return void
	 */
	public function test_each_filter() {
		$this->ledgerMayNotAddUp( 'Writes made-up ledger lines to filter and page through; stock is not changed.' );
		$term          = wp_insert_term( 'SIA UI cat ' . wp_generate_password( 6, false ), 'product_cat' );
		$this->terms[] = (int) $term['term_id'];

		$a = $this->product( 'SIA-UI-A-' . wp_generate_password( 6, false ) );
		$a->set_category_ids( array( (int) $term['term_id'] ) );
		$a->save();
		list( $parent, $variation ) = $this->variable();
		$other_user                 = $this->user( 'shop_manager' );
		$reason                     = ReasonRepository::findBySlug( 'damaged' );

		$l1   = $this->line(
			$a->get_id(),
			-2,
			array(
				'type'      => 'manual',
				'source'    => 'product_screen',
				'reason_id' => (int) $reason->id,
			)
		);
		$l2   = $this->line(
			$a->get_id(),
			-1,
			array(
				'type'     => 'sale',
				'source'   => 'checkout',
				'order_id' => 987654,
			)
		);
		$l3   = $this->line(
			$variation->get_id(),
			5,
			array(
				'type'      => 'import',
				'source'    => 'stock.csv',
				'parent_id' => $parent->get_id(),
				'user_id'   => $other_user,
				'event_id'  => 424242,
			)
		);
		$l4   = $this->line(
			$variation->get_id(),
			1,
			array(
				'type'       => 'manual',
				'source'     => 'quick_edit',
				'parent_id'  => $parent->get_id(),
				'created_at' => '2020-01-15 10:00:00',
			)
		);
		$mine = array( $a->get_id(), $parent->get_id() );

		$this->assertSame( array( $l2, $l1 ), $this->ids( array( 'product' => array( $a->get_id() ) ) ) );
		$this->assertSame( array( $l3, $l4 ), $this->ids( array( 'product' => array( $parent->get_id() ) ) ), 'Parent includes variations.' );
		$this->assertSame( array( $l2, $l1 ), $this->ids( array( 'sku' => $a->get_sku() ) ) );
		$this->assertSame( array(), $this->ids( array( 'sku' => 'no-such-sku-' . wp_generate_password( 8, false ) ) ) );
		$this->assertSame( array( $l2, $l1 ), $this->ids( array( 'category' => array( (int) $term['term_id'] ) ) ) );
		$this->assertSame(
			array( $l1 ),
			$this->ids(
				array(
					'product' => $mine,
					'reason'  => array( (int) $reason->id ),
				)
			)
		);
		$this->assertSame(
			array( $l3 ),
			$this->ids(
				array(
					'product' => $mine,
					'source'  => array( 'stock.csv' ),
				)
			)
		);
		$this->assertSame(
			array( $l2 ),
			$this->ids(
				array(
					'product' => $mine,
					'type'    => array( 'sale' ),
				)
			)
		);
		$this->assertSame(
			array( $l3 ),
			$this->ids(
				array(
					'product' => $mine,
					'user'    => array( $other_user ),
				)
			)
		);
		$this->assertSame( array( $l2 ), $this->ids( array( 'order' => 987654 ) ) );
		$this->assertSame( array( $l3 ), $this->ids( array( 'event' => 424242 ) ) );
		$this->assertSame(
			array( $l4 ),
			$this->ids(
				array(
					'product' => $mine,
					'to'      => '2020-01-31',
				)
			)
		);
		$this->assertSame(
			array( $l3, $l2, $l1 ),
			$this->ids(
				array(
					'product' => $mine,
					'from'    => '2021-01-01',
				)
			)
		);

		$totals = LedgerQuery::totals( array( 'product' => $mine ) );
		$this->assertSame( 4, $totals['count'] );
		$this->assertEquals( 3, $totals['qty_change'] );
	}

	/**
	 * Cursor pages: no line twice, none skipped, also when times are equal.
	 *
	 * @return void
	 */
	public function test_cursor_pages() {
		$this->ledgerMayNotAddUp( 'Writes made-up ledger lines to filter and page through; stock is not changed.' );
		$a   = $this->product();
		$ids = array();
		for ( $i = 0; $i < 5; $i++ ) {
			$ids[] = $this->line( $a->get_id(), 1, array( 'created_at' => '2026-06-01 12:00:00' ) );
		}
		$ids[] = $this->line( $a->get_id(), 1, array( 'created_at' => '2026-06-02 12:00:00' ) );

		$seen   = array();
		$cursor = '';
		$pages  = 0;
		do {
			$page   = LedgerQuery::page( array( 'product' => array( $a->get_id() ) ), 2, $cursor );
			$seen   = array_merge( $seen, array_map( 'intval', wp_list_pluck( $page['lines'], 'id' ) ) );
			$cursor = $page['next_cursor'];
			++$pages;
		} while ( $cursor && $pages < 10 );

		$expected = array_merge( array( end( $ids ) ), array_reverse( array_slice( $ids, 0, 5 ) ) );
		$this->assertSame( $expected, $seen );
		$this->assertSame( 3, $pages );
		$this->assertNull( LedgerQuery::decodeCursor( 'not-a-cursor' ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * REST.
	 * ------------------------------------------------------------------
	 */

	/**
	 * GET /ledger with URL-style filters; read needs ext_sia_view_ledger; lines
	 * cannot be edited or deleted.
	 *
	 * @return void
	 */
	public function test_rest_ledger_and_permissions() {
		$this->ledgerMayNotAddUp( 'Writes made-up ledger lines to filter and page through; stock is not changed.' );
		$a  = $this->product();
		$id = $this->line( $a->get_id(), -3, array( 'note' => 'Broken box' ) );

		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/ledger' );
		$request->set_query_params(
			array(
				'product' => (string) $a->get_id(),
				'totals'  => true,
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertCount( 1, $data['lines'] );
		$this->assertSame( $id, $data['lines'][0]['id'] );
		$this->assertSame( 'Broken box', $data['lines'][0]['note'] );
		$this->assertSame( $a->get_sku(), $data['lines'][0]['sku'] );
		$this->assertSame( 1, $data['totals']['count'] );

		$totals = new \WP_REST_Request( 'GET', '/ext-sia/v1/ledger/totals' );
		$totals->set_query_params( array( 'product' => (string) $a->get_id() ) );
		$this->assertSame(
			array(
				'count'      => 1,
				'qty_change' => -3.0,
				'value'      => 0.0,
				'retail'     => 0.0,
				'cost_gaps'  => 1,
			),
			rest_do_request( $totals )->get_data(),
			'The test line has no stored cost or price.'
		);

		foreach ( array( 'PUT', 'PATCH', 'DELETE' ) as $method ) {
			$status = rest_do_request( new \WP_REST_Request( $method, '/ext-sia/v1/ledger/' . $id ) )->get_status();
			$this->assertContains( $status, array( 404, 405 ), "$method must not exist." );
		}

		wp_set_current_user( $this->user( 'customer' ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );
	}

	/**
	 * A correction is a new line pointing to the original; stock changes; the
	 * original is untouched. Needs ext_sia_adjust_stock.
	 *
	 * @return void
	 */
	public function test_rest_correction() {
		$a = $this->product();
		wc_update_product_stock( $a, 4, 'decrease' );
		$original = $this->lastLine( $a->get_id() );

		$request = new \WP_REST_Request( 'POST', '/ext-sia/v1/ledger/' . $original->id . '/corrections' );
		$request->set_body_params(
			array(
				'qty_change' => 1,
				'reason'     => 'count-correction',
				'note'       => 'One was found',
			)
		);
		$response = rest_do_request( $request );
		$this->assertSame( 201, $response->get_status() );
		$line = $response->get_data();
		$this->assertSame( (int) $original->id, $line['corrects_id'] );
		$this->assertSame( 'correction', $line['type'] );
		$this->assertEquals( 1, $line['qty_change'] );
		$this->assertSame( 'One was found', $line['note'] );
		$this->assertEquals( 7, wc_get_product( $a->get_id() )->get_stock_quantity() );
		$this->assertEquals( -4, $this->lineById( $original->id )->qty_change, 'Original line unchanged.' );

		$viewer = $this->user( 'subscriber' );
		get_user_by( 'id', $viewer )->add_cap( 'ext_sia_view_ledger' );
		wp_set_current_user( $viewer );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	/**
	 * B11: a correction with no change, no reason and no note is refused;
	 * a note alone is enough.
	 *
	 * @return void
	 */
	public function test_empty_correction_is_refused() {
		$a = $this->product();
		wc_update_product_stock( $a, 1, 'decrease' );
		$original = $this->lastLine( $a->get_id() );

		$request = new \WP_REST_Request( 'POST', '/ext-sia/v1/ledger/' . $original->id . '/corrections' );
		$request->set_body_params( array() );
		$response = rest_do_request( $request );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'ext_sia_correction_empty', $response->get_data()['code'] );
		$this->assertSame( (int) $original->id, (int) $this->lastLine( $a->get_id() )->id, 'Nothing written.' );

		$request->set_body_params( array( 'note' => '   ' ) );
		$this->assertSame( 400, rest_do_request( $request )->get_status(), 'Spaces are not a note.' );

		$request->set_body_params( array( 'note' => 'Wrong box' ) );
		$this->assertSame( 201, rest_do_request( $request )->get_status() );
	}

	/**
	 * B12: the source keys this plugin stores are shown as words; free text
	 * (a count's name, a CLI command) is shown as it is.
	 *
	 * @return void
	 */
	public function test_source_labels() {
		$this->assertSame( 'Bulk edit', Labels::source( 'bulk_edit' ) );
		$this->assertSame( 'Quick edit', Labels::source( 'quick_edit' ) );
		$this->assertSame( 'Checkout (blocks)', Labels::source( 'store-api' ) );
		$this->assertSame( 'WordPress admin', Labels::source( 'admin' ) );
		$this->assertSame( 'Correction', Labels::source( 'correction' ) );
		$this->assertSame( 'Must-use plugin: my-tool', Labels::source( 'mu:my-tool' ) );
		$this->assertSame( 'Stock count #12', Labels::source( 'Stock count #12' ) );
		$this->assertSame( 'wp eval-file', Labels::source( 'wp eval-file' ) );

		$a = $this->product();
		wc_update_product_stock( $a, 1, 'decrease' );
		$line = LedgerQuery::present( array( $this->lastLine( $a->get_id() ) ) )[0];
		$this->assertNotSame( '', $line['source_label'] );
		$this->assertStringNotContainsString( '_', $line['source_label'], 'No raw key: ' . $line['source'] );

		$options = LedgerQuery::filterOptions();
		foreach ( $options['sources'] as $source ) {
			$this->assertArrayHasKey( $source, $options['source_labels'] );
		}
	}

	/**
	 * Saved views: save, replace by name, list per user, delete; REST too.
	 *
	 * @return void
	 */
	public function test_saved_views() {
		$admin = $this->adminId();
		$view  = SavedViews::save(
			$admin,
			'Shrink',
			array(
				'type' => 'manual,adjustment',
				'junk' => 1,
			)
		);
		$this->assertSame( array( 'type' => array( 'manual', 'adjustment' ) ), $view['filters'] );

		$again = SavedViews::save( $admin, 'shrink', array( 'reason' => '3' ) );
		$this->assertSame( $view['id'], $again['id'], 'Same name replaces.' );
		$this->assertCount( 1, SavedViews::all( $admin ) );
		$this->assertTrue( is_wp_error( SavedViews::save( $admin, '  ', array() ) ) );

		$other = $this->user( 'shop_manager' );
		$this->assertSame( array(), SavedViews::all( $other ), 'Views are per user.' );

		$request = new \WP_REST_Request( 'POST', '/ext-sia/v1/saved-views' );
		$request->set_body_params(
			array(
				'name'    => 'Last week',
				'filters' => array( 'from' => '2026-12-01' ),
			)
		);
		$created = rest_do_request( $request );
		$this->assertSame( 201, $created->get_status() );
		$this->assertCount( 2, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/saved-views' ) )->get_data() );

		$delete = rest_do_request( new \WP_REST_Request( 'DELETE', '/ext-sia/v1/saved-views/' . $created->get_data()['id'] ) );
		$this->assertSame( 200, $delete->get_status() );
		$this->assertSame( 404, rest_do_request( new \WP_REST_Request( 'DELETE', '/ext-sia/v1/saved-views/' . $created->get_data()['id'] ) )->get_status() );
	}

	/**
	 * Product search by SKU and by ids.
	 *
	 * @return void
	 */
	public function test_product_search() {
		$a       = $this->product( 'SIA-FIND-' . wp_generate_password( 6, false ) );
		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/products/search' );
		$request->set_query_params( array( 'search' => $a->get_sku() ) );
		$found = rest_do_request( $request )->get_data();
		$this->assertContains( $a->get_id(), wp_list_pluck( $found, 'id' ) );

		$request->set_query_params( array( 'include' => (string) $a->get_id() ) );
		$rows = rest_do_request( $request )->get_data();
		$this->assertSame( $a->get_id(), $rows[0]['id'] );
		$this->assertEquals( 10, $rows[0]['stock_quantity'] );
	}

	/**
	 * Filter options list sources, types and users from the ledger.
	 *
	 * @return void
	 */
	public function test_filter_options() {
		$this->ledgerMayNotAddUp( 'Writes made-up ledger lines to filter and page through; stock is not changed.' );
		$a = $this->product();
		$this->line( $a->get_id(), 1, array( 'source' => 'ext-sia-ui-test-source' ) );
		$data = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/ledger/filter-options' ) )->get_data();
		$this->assertContains( 'ext-sia-ui-test-source', $data['sources'] );
		$this->assertNotEmpty( $data['reasons'] );
		$this->assertArrayHasKey( 'categories', $data );
	}

	/*
	 * ------------------------------------------------------------------
	 * Panels and pages.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Product history box: lines, link, price chart and price table.
	 *
	 * @return void
	 */
	public function test_product_history_panel() {
		$a = $this->product();
		wc_update_product_stock( $a, 6, 'set' );
		$a = wc_get_product( $a->get_id() );
		$a->set_regular_price( '12' );
		$a->set_sale_price( '9' );
		$a->save();

		$data = ProductController::historyData( wc_get_product( $a->get_id() ) );
		$this->assertCount( 1, $data['lines'] );
		$this->assertStringContainsString( 'product=' . $a->get_id(), $data['ledger_url'] );
		$this->assertCount( 2, $data['price_rows'] );
		$this->assertNotNull( $data['chart'] );

		ob_start();
		ProductController::renderHistoryBox( get_post( $a->get_id() ) );
		$html = ob_get_clean();
		$this->assertStringContainsString( '<svg', $html );
		$this->assertStringContainsString( 'Regular price', $html );
		$this->assertStringContainsString( 'ext-sia-panel__table', $html );
	}

	/**
	 * Price chart: a step line per series; no sale price = gap.
	 *
	 * @return void
	 */
	public function test_price_chart_geometry() {
		$a     = $this->product();
		$rows  = array(
			(object) array(
				'id'         => 1,
				'field'      => 'regular',
				'old_value'  => '10',
				'new_value'  => '12',
				'created_at' => '2026-01-10 00:00:00',
			),
			(object) array(
				'id'         => 2,
				'field'      => 'sale',
				'old_value'  => null,
				'new_value'  => '9',
				'created_at' => '2026-01-20 00:00:00',
			),
			(object) array(
				'id'         => 3,
				'field'      => 'sale',
				'old_value'  => '9',
				'new_value'  => null,
				'created_at' => '2026-01-25 00:00:00',
			),
		);
		$chart = PriceChart::build( $a, $rows, strtotime( '2026-02-01 00:00:00 UTC' ) );
		$this->assertSame( array( 'regular', 'sale' ), wp_list_pluck( $chart['series'], 'key' ) );
		$this->assertCount( 1, $chart['series'][0]['points'] );
		$this->assertSame( 1, substr_count( $chart['series'][1]['path'], 'H' ), 'Sale line only while the sale price was set.' );
		$this->assertSame( '#257de0', $chart['series'][0]['color'] );
		$this->assertNull( PriceChart::build( $a, array() ) );
	}

	/**
	 * Order box: the order's lines, oldest first, with a ledger link; the box
	 * is added on the order screen only.
	 *
	 * @return void
	 */
	public function test_order_stock_movements_box() {
		global $wp_meta_boxes;
		$a     = $this->product();
		$order = wc_create_order();
		$order->add_product( $a, 2 );
		$order->save();
		$this->orders[] = $order;
		wc_reduce_stock_levels( $order->get_id() );

		$data = OrderController::boxData( $order->get_id() );
		$this->assertCount( 1, $data['lines'] );
		$this->assertSame( 'sale', $data['lines'][0]['type'] );
		$this->assertEquals( -2, $data['lines'][0]['qty_change'] );
		$this->assertStringContainsString( 'order=' . $order->get_id(), $data['ledger_url'] );

		require_once ABSPATH . 'wp-admin/includes/admin.php';
		include_once WC()->plugin_path() . '/includes/admin/wc-admin-functions.php';
		set_current_screen( 'dashboard' );
		$screen = \Automattic\WooCommerce\Utilities\OrderUtil::get_order_admin_screen();
		OrderController::addBox( $screen, $order );
		$this->assertArrayHasKey( 'ext-sia-stock-movements', $wp_meta_boxes[ $screen ]['normal']['low'] );
		unset( $wp_meta_boxes[ $screen ] );

		OrderController::addBox( 'product', $order );
		$this->assertFalse( isset( $wp_meta_boxes['product']['normal']['low']['ext-sia-stock-movements'] ) );
		$GLOBALS['current_screen'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Undo set_current_screen().
	}

	/**
	 * Admin page renders as a server-rendered page; links carry filters.
	 *
	 * @return void
	 */
	public function test_ledger_page_and_links() {
		$_GET['page'] = 'ext-sia-ledger';
		try {
			ob_start();
			BackendController::renderPage();
			$html = ob_get_clean();
		} finally {
			unset( $_GET['page'] );
		}
		$this->assertStringContainsString( 'ext-sia-page ext-sia-ledger-page', $html );
		$this->assertStringNotContainsString( 'ext-sia-admin-root', $html );

		$url = Labels::ledgerUrl(
			array(
				'product' => array( 5, 6 ),
				'from'    => '2026-01-01',
			)
		);
		$this->assertStringContainsString( 'page=ext-sia-ledger', $url );
		$this->assertStringContainsString( 'product=5%2C6', $url );
		$this->assertStringContainsString( 'from=2026-01-01', $url );

		$boot = BackendController::bootData( 'ledger' );
		$this->assertSame( 'ledger', $boot['page'] );
		$this->assertArrayHasKey( 'symbol', $boot['currency'] );
	}

	/**
	 * The yes/no filters (shrinkage, no_user, no_location) work from a link:
	 * the shrinkage dashboard's drill-down opens the ledger with
	 * `shrinkage=1`, which the page passes to REST as int 1. REST takes 1,
	 * "1", true and "true"; "0" and false leave the filter off.
	 *
	 * @return void
	 */
	public function test_flag_filters_from_links_and_rest() {
		foreach ( array( 'shrinkage', 'no_user', 'no_location' ) as $flag ) {
			$_GET = array(
				'page' => 'ext-sia-ledger',
				$flag  => '1',
			);
			try {
				ob_start();
				BackendController::renderPage();
				$html = ob_get_clean();
			} finally {
				$_GET = array();
			}
			$this->assertStringNotContainsString( 'Invalid parameter', $html, $flag );
		}

		foreach ( array( 1, '1', true, 'true', '0', false ) as $value ) {
			$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/ledger' );
			$request->set_query_params( array( 'shrinkage' => $value ) );
			$this->assertSame( 200, rest_do_request( $request )->get_status(), var_export( $value, true ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Assertion message.
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Line ids for filters, newest first.
	 *
	 * @param array $filters Filters.
	 * @return int[]
	 */
	private function ids( array $filters ) {
		$page = LedgerQuery::page( $filters, 100 );
		return array_map( 'intval', wp_list_pluck( $page['lines'], 'id' ) );
	}

	/**
	 * Writes a ledger line directly.
	 *
	 * @param int   $product_id Product id.
	 * @param float $change     Change.
	 * @param array $extra      Other columns.
	 * @return int
	 */
	private function line( $product_id, $change, array $extra = array() ) {
		static $tick = 0;
		++$tick;
		$id              = LedgerWriter::write(
			array_merge(
				array(
					'product_id' => $product_id,
					'type'       => 'manual',
					'source'     => 'test',
					'qty_before' => 10,
					'qty_change' => $change,
					'qty_after'  => 10 + $change,
					'event_id'   => null,
					'created_at' => gmdate( 'Y-m-d H:i:s', strtotime( '2026-11-01 00:00:00 UTC' ) + $tick ),
				),
				$extra
			)
		);
		$this->lineIds[] = $id;
		return $id;
	}

	/**
	 * Newest line of a product.
	 *
	 * @param int $product_id Product id.
	 * @return object
	 */
	private function lastLine( $product_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE product_id = %d ORDER BY id DESC LIMIT 1', $product_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * A line by id.
	 *
	 * @param int $id Id.
	 * @return object
	 */
	private function lineById( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Simple product with stock 10 (creation lines removed).
	 *
	 * @param string $sku SKU.
	 * @return \WC_Product_Simple
	 */
	private function product( $sku = '' ) {
		$product = new \WC_Product_Simple();
		$product->set_name( 'SIA UI test product' );
		$product->set_regular_price( '10' );
		$product->set_sku( '' !== $sku ? $sku : 'SIA-UI-' . wp_generate_password( 8, false ) );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 10 );
		$product->save();
		$this->products[] = $product->get_id();
		$this->clear( $product->get_id() );
		return wc_get_product( $product->get_id() );
	}

	/**
	 * Variable product with one stocked variation.
	 *
	 * @return array Parent, variation.
	 */
	private function variable() {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$parent = new \WC_Product_Variable();
		$parent->set_name( 'SIA UI variable' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$this->products[] = $parent->get_id();

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => 'S' ) );
		$variation->set_regular_price( '5' );
		$variation->set_manage_stock( true );
		$variation->set_stock_quantity( 3 );
		$variation->save();
		$this->products[] = $variation->get_id();
		$this->clear( $parent->get_id() );
		$this->clear( $variation->get_id() );
		return array( $parent, $variation );
	}

	/**
	 * Removes a product's creation lines.
	 *
	 * @param int $product_id Product id.
	 * @return void
	 */
	private function clear( $product_id ) {
		global $wpdb;
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $product_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $product_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		StockCaptureController::reset();
	}

	/**
	 * Creates a user.
	 *
	 * @param string $role Role.
	 * @return int
	 */
	private function user( $role ) {
		$id            = wp_insert_user(
			array(
				'user_login' => 'ext_sia_ui_' . wp_generate_password( 8, false, false ),
				'user_pass'  => wp_generate_password( 24 ),
				'user_email' => 'ext_sia_ui_' . wp_generate_password( 8, false, false ) . '@example.invalid',
				'role'       => $role,
			)
		);
		$this->users[] = $id;
		return $id;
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

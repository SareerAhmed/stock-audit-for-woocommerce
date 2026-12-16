<?php
/**
 * Period report, stock as of a date and valuation (M9)
 *
 * @package EXT_SIA\Tests\Integration
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Utils\DateRange;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Services\Reports\PeriodReport;
use EXT_SIA\Services\Reports\ProductInfo;
use EXT_SIA\Services\Reports\StockAsOf;
use EXT_SIA\Services\Reports\StockReportExport;
use EXT_SIA\Services\Reports\ValuationReport;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class StockReportsTest
 *
 * A ledger written by hand with known dates, so every figure can be
 * worked out on paper:
 *
 * A (cost 4, later 5; price 10): 03-01 +10 manual, 03-10 sale −3,
 *   03-12 refund +1, 03-20 receipt +6 at cost 5, 03-25 setting change,
 *   04-05 adjustment −2. Stock now 12. Cost history 03-11: 4 → 4.5,
 *   03-20: 4.5 → 5.
 * B (no cost; price 5): 02-15 +6 manual, 03-15 count −2. Stock now 4.
 * C (cost 2; price 3): 02-01 +5, 03-05 sale −1, 03-25 manual +2 whose
 *   qty_before is 7, not 4: 3 units changed outside the ledger. Now 9.
 * All lines at 12:00 UTC, so the store day is the same in any time zone
 * within ±11 hours.
 */
class StockReportsTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Products made.
	 *
	 * @var int[]
	 */
	private $products = array();

	/**
	 * Category.
	 *
	 * @var int
	 */
	private $term = 0;

	/**
	 * Costs for the cost filter.
	 *
	 * @var array
	 */
	private $costs = array();

	/**
	 * Users made.
	 *
	 * @var int[]
	 */
	private $users = array();

	/**
	 * Cost filter, admin.
	 */
	protected function set_up() {
		parent::set_up();
		StockCaptureController::reset();
		EventGrouper::flush();
		update_option( 'woocommerce_manage_stock', 'yes' );
		add_filter( 'ext_sia_unit_cost', array( $this, 'filterCost' ), 10, 2 );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * Removes everything made.
	 */
	protected function tear_down() {
		global $wpdb;
		remove_filter( 'ext_sia_unit_cost', array( $this, 'filterCost' ), 10 );
		foreach ( array_reverse( $this->products ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
			}
			$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		if ( $this->term ) {
			wp_delete_term( $this->term, 'product_cat' );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->users as $user_id ) {
			wp_delete_user( $user_id );
		}
		StockCaptureController::reset();
		parent::tear_down();
	}

	/**
	 * Store-time periods and day boundaries.
	 */
	public function test_date_ranges() {
		$tz = get_option( 'timezone_string' );
		update_option( 'timezone_string', 'Asia/Karachi' );
		try {
			$now = strtotime( '2026-05-20 10:00:00 UTC' );
			$this->assertSame(
				array(
					'from' => '2026-04-01',
					'to'   => '2026-04-30',
				),
				DateRange::preset( 'last_month', $now )
			);
			$this->assertSame(
				array(
					'from' => '2026-04-01',
					'to'   => '2026-06-30',
				),
				DateRange::preset( 'this_quarter', $now )
			);
			$this->assertSame(
				array(
					'from' => '2026-01-01',
					'to'   => '2026-03-31',
				),
				DateRange::preset( 'last_quarter', $now )
			);
			$this->assertSame(
				array(
					'from' => '2025-01-01',
					'to'   => '2025-12-31',
				),
				DateRange::preset( 'last_year', $now )
			);
			$this->assertSame(
				array(
					'from' => '2026-05-20',
					'to'   => '2026-05-20',
				),
				DateRange::preset( 'today', $now )
			);
			$this->assertSame( array(), DateRange::preset( 'nonsense', $now ) );
			// Karachi is UTC+5: the store day starts at 19:00 UTC the day before.
			$this->assertSame( '2026-02-28 19:00:00', DateRange::startUtc( '2026-03-01' ) );
			$this->assertSame( '2026-03-31 18:59:59', DateRange::endUtc( '2026-03-31' ) );
			$this->assertSame( '', DateRange::startUtc( '2026-02-30' ) );
			$this->assertSame( '', DateRange::endUtc( 'yesterday' ) );
		} finally {
			update_option( 'timezone_string', $tz );
		}
	}

	/**
	 * Stock at a moment is the ledger replayed to that moment.
	 */
	public function test_stock_as_of_replays_the_ledger() {
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines with fixed dates, including a gap; stock is not changed.' );
		list( $a, $b, $c ) = $this->scenario();

		$cases = array(
			array( '2026-01-15 00:00:00', true, 0, 0, 0 ),          // Before every line: first line's "before".
			array( '2026-02-20 00:00:00', true, 0, 6, 5 ),
			array( '2026-03-10 11:59:59', true, 10, 6, 4 ),
			array( '2026-03-10 12:00:00', true, 7, 6, 4 ),          // A line at that second counts.
			array( '2026-03-10 12:00:00', false, 10, 6, 4 ),        // Unless asked not to.
			array( '2026-03-31 23:00:00', true, 14, 4, 9 ),         // Setting line ignored.
			array( '2026-04-30 00:00:00', true, 12, 4, 9 ),
		);
		foreach ( $cases as $case ) {
			$rows = StockAsOf::at( $case[0], $case[1] );
			$this->assertEquals( $case[2], $rows[ $a . '|0' ]['qty'], 'A at ' . $case[0] );
			$this->assertEquals( $case[3], $rows[ $b . '|0' ]['qty'], 'B at ' . $case[0] );
			$this->assertEquals( $case[4], $rows[ $c . '|0' ]['qty'], 'C at ' . $case[0] );
		}

		// Cost from history beats the cost stored on the line; B has none.
		$rows = StockAsOf::at( '2026-03-12 23:00:00' );
		$this->assertEquals( 4.5, $rows[ $a . '|0' ]['unit_cost'] );
		$this->assertEquals( 36, $rows[ $a . '|0' ]['value'] );
		$this->assertEquals( 80, $rows[ $a . '|0' ]['retail'] );
		$this->assertTrue( $rows[ $b . '|0' ]['cost_gap'] );
		$this->assertEquals( 30, $rows[ $b . '|0' ]['value'], 'No cost: valued at price.' );
		$rows = StockAsOf::at( '2026-03-10 23:00:00' );
		$this->assertEquals( 4, $rows[ $a . '|0' ]['unit_cost'], 'Before the change: its old value.' );

		// Now = live stock and today's cost.
		$now = StockAsOf::now();
		$this->assertEquals( 12, $now[ $a . '|0' ]['qty'] );
		$this->assertEquals( 60, $now[ $a . '|0' ]['value'] );
		$this->assertEquals( 9, $now[ $c . '|0' ]['qty'] );
		$this->assertEquals( $now, StockAsOf::at( gmdate( 'Y-m-d H:i:s', time() + 60 ) ), 'A future moment is now.' );
	}

	/**
	 * Opening + movements = closing for every row, in units and at cost.
	 */
	public function test_period_report_balances() {
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines with fixed dates, including a gap; stock is not changed.' );
		list( $a, $b, $c ) = $this->scenario();
		$report            = PeriodReport::run( '2026-03-01', '2026-03-31', array( 'category' => $this->term ) );

		$this->assertEqualsCanonicalizing( array( $a, $b, $c ), array_keys( $report['rows'] ), 'Only this category.' );

		$ra = $report['rows'][ $a ];
		$this->assertEquals( array( 0, 10, -3, 1, 6, 14 ), array( $ra['opening'], $ra['adjustments'], $ra['sales'], $ra['refunds'], $ra['receipts'], $ra['closing'] ) );
		$this->assertEquals( 0, $ra['other'], 'Setting lines are not movements.' );
		$this->assertEquals( array( 40, -12, 4, 30, 70 ), array( $ra['adjustments_value'], $ra['sales_value'], $ra['refunds_value'], $ra['receipts_value'], $ra['closing_value'] ) );
		$this->assertEquals( 8, $ra['revaluation'], 'Cost went from 4 to 5 on 8 units.' );

		$rb = $report['rows'][ $b ];
		$this->assertEquals( array( 6, -2, 4, 30, -10, 20 ), array( $rb['opening'], $rb['counts'], $rb['closing'], $rb['opening_value'], $rb['counts_value'], $rb['closing_value'] ) );
		$this->assertSame( 1, $rb['cost_gaps'] );

		$rc = $report['rows'][ $c ];
		$this->assertEquals( array( 5, -1, 2, 3, 9 ), array( $rc['opening'], $rc['sales'], $rc['adjustments'], $rc['unexplained'], $rc['closing'] ) );
		$this->assertEquals( 6, $rc['unexplained_value'] );

		$buckets = array_keys( PeriodReport::BUCKETS );
		foreach ( array_merge( $report['rows'], array( 'totals' => $report['totals'] ) ) as $key => $row ) {
			$units = $row['opening'] + $row['unexplained'];
			$value = $row['opening_value'] + $row['unexplained_value'] + $row['revaluation'];
			foreach ( $buckets as $bucket ) {
				$units += $row[ $bucket ];
				$value += $row[ $bucket . '_value' ];
			}
			$this->assertEqualsWithDelta( $row['closing'], $units, 0.0001, 'Units balance: ' . $key );
			$this->assertEqualsWithDelta( $row['closing_value'], $value, 0.0001, 'Value balances: ' . $key );
		}

		$t = $report['totals'];
		$this->assertEquals( array( 11, -4, 1, 6, 12, -2, 3, 27 ), array( $t['opening'], $t['sales'], $t['refunds'], $t['receipts'], $t['adjustments'], $t['counts'], $t['unexplained'], $t['closing'] ) );
		$this->assertSame( 3, $t['products'] );

		// The same period ends where the next one starts.
		$april = PeriodReport::run( '2026-04-01', '2026-04-30', array( 'category' => $this->term ) );
		$this->assertEquals( $t['closing'], $april['totals']['opening'] );
		$this->assertEquals( $t['closing_value'], $april['totals']['opening_value'] );
		$this->assertEquals( -2, $april['totals']['adjustments'] );

		// Category groups, store group; unmoved products hidden unless asked.
		$this->assertSame( $this->term, $report['groups']['category'][0]['key'] );
		$this->assertEquals( 27, $report['groups']['category'][0]['closing'] );
		$this->assertEquals( 27, $report['groups']['location'][0]['closing'] );
		$this->assertSame( 0, PeriodReport::page( PeriodReport::run( '2026-05-01', '2026-05-31', array( 'category' => $this->term ) ) )['total'] );
		$this->assertSame( 3, PeriodReport::page( PeriodReport::run( '2026-05-01', '2026-05-31', array( 'category' => $this->term ) ), 1, 50, 'closing_value', false )['total'] );
		$page = PeriodReport::page( $report, 1, 50, 'unexplained' );
		$this->assertSame( $c, $page['items'][0]['product_id'] );
		$this->assertSame( 'SIA report C', $page['items'][0]['name'] );
	}

	/**
	 * Valuation at a past date, now, gaps, groups.
	 */
	public function test_valuation() {
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines with fixed dates, including a gap; stock is not changed.' );
		list( $a, $b, $c ) = $this->scenario();
		$filters           = array( 'category' => $this->term );

		$march = ValuationReport::run( '2026-03-31', $filters );
		$this->assertFalse( $march['live'] );
		$this->assertEquals( array( 3, 27, 108, 187, 1, 20, 0 ), array_values( $march['totals'] ), 'A 14×5 + B 4×5 (price) + C 9×2.' );

		$now = ValuationReport::run( '', $filters );
		$this->assertTrue( $now['live'] );
		$this->assertEquals( 12 * 5 + 20 + 18, $now['totals']['value'] );

		$gaps = ValuationReport::run( '2026-03-31', array_merge( $filters, array( 'gaps' => true ) ) );
		$this->assertSame( array( $b ), array_keys( $gaps['rows'] ) );

		$feb = ValuationReport::run( '2026-02-20', $filters );
		$this->assertSame( 2, $feb['totals']['products'], 'A had no stock yet.' );
		$this->assertSame( 3, ValuationReport::run( '2026-02-20', array_merge( $filters, array( 'zero' => true ) ) )['totals']['products'] );

		$page = ValuationReport::page( $march, 1, 2, 'value' );
		$this->assertSame( 3, $page['total'] );
		$this->assertSame( array( $a, $b ), wp_list_pluck( $page['items'], 'product_id' ) );
		$this->assertEquals( 108, $march['groups']['category'][0]['value'] );
	}

	/**
	 * A variation takes its parent's categories.
	 */
	public function test_variation_categories_come_from_parent() {
		$this->term = (int) wp_insert_term( 'SIA report cat ' . wp_generate_password( 6, false ), 'product_cat' )['term_id'];
		$parent     = new \WC_Product_Variable();
		$parent->set_name( 'SIA report variable' );
		$parent->set_category_ids( array( $this->term ) );
		$parent->save();
		$this->products[] = $parent->get_id();
		$variation        = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->save();
		$this->products[] = $variation->get_id();

		$this->assertSame( array( $this->term ), ProductInfo::categories( array( $variation->get_id() ) )[ $variation->get_id() ] );
		$this->assertSame( array( 'SIA report variable' ), array( wc_get_product( $parent->get_id() )->get_name() ) );
	}

	/**
	 * Exports add up to the screen; REST routes, links and permissions.
	 */
	public function test_exports_and_rest() {
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines with fixed dates, including a gap; stock is not changed.' );
		$this->scenario();
		$input = array(
			'from'     => '2026-03-01',
			'to'       => '2026-03-31',
			'category' => $this->term,
		);
		$table = StockReportExport::periodTable( $input );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = wp_tempnam( 'ext-sia-period' );
		$this->assertSame( 3, StockReportExport::csv( $table, $file ) );
		$rows = array_map( 'str_getcsv', file( $file, FILE_IGNORE_NEW_LINES ) );
		unlink( $file );
		$head    = array_map(
			function ( $cell ) {
				return preg_replace( '/^\xEF\xBB\xBF/', '', $cell );
			},
			array_shift( $rows )
		);
		$closing = array_search( 'Closing value', $head, true );
		$opening = array_search( 'Opening', $head, true );
		$this->assertNotFalse( $closing );
		$this->assertEqualsWithDelta( $table['totals']['closing_value'], array_sum( array_column( $rows, $closing ) ), 0.0001 );
		$this->assertEqualsWithDelta( $table['totals']['opening'], array_sum( array_column( $rows, $opening ) ), 0.0001 );

		$xlsx = StockReportExport::xlsx( $table );
		$this->assertSame( 'PK', substr( $xlsx, 0, 2 ) );
		if ( class_exists( 'ZipArchive' ) ) {
			$path = wp_tempnam( 'ext-sia-xlsx' );
			file_put_contents( $path, $xlsx ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
			$zip = new \ZipArchive();
			$this->assertTrue( $zip->open( $path ) );
			$this->assertNotFalse( simplexml_load_string( $zip->getFromName( 'xl/worksheets/sheet2.xml' ) ) );
			$this->assertStringContainsString( 'SIA report C', $zip->getFromName( 'xl/worksheets/sheet2.xml' ) );
			$zip->close();
			unlink( $path );
		}
		$this->assertSame( '%PDF', substr( StockReportExport::pdf( $table ), 0, 4 ) );
		$valuation = StockReportExport::valuationTable(
			array(
				'date'     => '2026-03-31',
				'category' => $this->term,
			)
		);
		$this->assertSame( '%PDF', substr( StockReportExport::pdf( $valuation ), 0, 4 ) );
		$file = wp_tempnam( 'ext-sia-val' );
		$this->assertSame( 3, StockReportExport::csv( $valuation, $file ) );
		unlink( $file );

		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/period' );
		$request->set_query_params( $input );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '3', $response->get_headers()['X-WP-Total'] );
		$data = $response->get_data();
		$this->assertEquals( 27, $data['totals']['closing'] );
		$this->assertStringNotContainsString( '&amp;', $data['exports']['csv'] );
		$this->assertStringContainsString( 'report=period', $data['exports']['csv'] );
		$this->assertArrayHasKey( 'last_month', $data['presets'] );

		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/valuation' );
		$request->set_query_params(
			array(
				'date'     => '2026-03-31',
				'category' => $this->term,
			)
		);
		$data = rest_do_request( $request )->get_data();
		$this->assertEquals( 108, $data['totals']['value'] );

		$bad = new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/period' );
		$bad->set_query_params( array( 'from' => '1 March' ) );
		$this->assertSame( 400, rest_do_request( $bad )->get_status() );

		$customer      = wp_insert_user(
			array(
				'user_login' => 'ext_sia_rep_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => 'customer',
			)
		);
		$this->users[] = $customer;
		wp_set_current_user( $customer );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/valuation' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/period' ) )->get_status() );
	}

	/**
	 * Cost filter for the test products.
	 *
	 * @param mixed       $cost    Cost.
	 * @param \WC_Product $product Product.
	 * @return mixed
	 */
	public function filterCost( $cost, $product ) {
		return array_key_exists( $product->get_id(), $this->costs ) ? $this->costs[ $product->get_id() ] : $cost;
	}

	/**
	 * The products and ledger described in the class comment.
	 *
	 * @return int[] A, B, C.
	 */
	private function scenario() {
		$this->term = (int) wp_insert_term( 'SIA report cat ' . wp_generate_password( 6, false ), 'product_cat' )['term_id'];
		$a          = $this->product( 'SIA report A', 12, '10', 5 );
		$b          = $this->product( 'SIA report B', 4, '5', null );
		$c          = $this->product( 'SIA report C', 9, '3', 2 );

		$this->line( $a, '2026-03-01', 'manual', 0, 10, 4, 10 );
		$this->line( $a, '2026-03-10', 'sale', 10, -3, 4, 10 );
		$this->line( $a, '2026-03-12', 'refund', 7, 1, 4, 10 );
		$this->line( $a, '2026-03-20', 'receipt', 8, 6, 5, 10 );
		$this->line( $a, '2026-03-25', 'setting', 14, 0, 5, 10 );
		$this->line( $a, '2026-04-05', 'adjustment', 14, -2, 5, 10 );
		$this->line( $b, '2026-02-15', 'manual', 0, 6, null, 5 );
		$this->line( $b, '2026-03-15', 'count', 6, -2, null, 5 );
		$this->line( $c, '2026-02-01', 'manual', 0, 5, 2, 3 );
		$this->line( $c, '2026-03-05', 'sale', 5, -1, 2, 3 );
		$this->line( $c, '2026-03-25', 'manual', 7, 2, 2, 3 );

		global $wpdb;
		foreach ( array( array( '4', '4.5', '2026-03-11' ), array( '4.5', '5', '2026-03-20' ) ) as $change ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
				PriceHistory::tableName(),
				array(
					'product_id' => $a,
					'field'      => 'cost',
					'old_value'  => $change[0],
					'new_value'  => $change[1],
					'user_id'    => 0,
					'source'     => 'test',
					'created_at' => $change[2] . ' 12:00:00',
				)
			);
		}
		return array( $a, $b, $c );
	}

	/**
	 * Product in the test category with live stock and price, no ledger lines.
	 *
	 * @param string     $name  Name.
	 * @param int        $stock Stock now.
	 * @param string     $price Price.
	 * @param float|null $cost  Cost now (null = none).
	 * @return int
	 */
	private function product( $name, $stock, $price, $cost ) {
		global $wpdb;
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( $price );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $stock );
		$product->set_category_ids( array( $this->term ) );
		$product->save();
		$id                 = $product->get_id();
		$this->products[]   = $id;
		$this->costs[ $id ] = $cost;
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		StockCaptureController::reset();
		return $id;
	}

	/**
	 * A ledger line at 12:00 UTC on a day.
	 *
	 * @param int        $id     Product.
	 * @param string     $day    'Y-m-d'.
	 * @param string     $type   Type.
	 * @param float      $before Stock before.
	 * @param float      $change Change.
	 * @param float|null $cost   Unit cost.
	 * @param float      $price  Unit price.
	 * @return void
	 */
	private function line( $id, $day, $type, $before, $change, $cost, $price ) {
		LedgerWriter::write(
			array(
				'product_id' => $id,
				'type'       => $type,
				'source'     => 'test',
				'qty_before' => $before,
				'qty_change' => $change,
				'qty_after'  => $before + $change,
				'unit_cost'  => $cost,
				'unit_price' => $price,
				'event_id'   => null,
				'setting'    => 'setting' === $type ? 'backorders' : null,
				'created_at' => $day . ' 12:00:00',
			)
		);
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

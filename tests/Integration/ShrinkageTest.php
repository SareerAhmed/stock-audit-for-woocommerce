<?php
/**
 * Shrinkage dashboard (M10)
 *
 * @package EXT_SIA\Tests\Integration
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\LedgerQuery;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Services\Reasons\ReasonRepository;
use EXT_SIA\Services\Reports\ShrinkageReport;
use EXT_SIA\Services\Reports\StockReportExport;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class ShrinkageTest
 *
 * March 2026, categories Top > Kid. P1 (simple, in Kid; cost 4, price 10)
 * and V (variation of P2, in Top; cost 2, price 5):
 *
 * - P1 damaged −2 by the staff member: 8 / 20
 * - P1 theft −1, no user: 4 / 10
 * - V count correction −3 by the staff member: 6 / 15
 * - V count correction +1: found extra, not shrinkage
 * - P1 adjustment damaged −1 and its undo +1: nets to 0
 * - P1 count undo −1 (reverses a line that added stock): not shrinkage
 * - P1 received +10: not shrinkage
 * - P1 lost −1 with no cost (price 10): 10 / 10, a cost gap
 * - P1 damaged −4, reason corrected to "sample": not shrinkage
 * - P1 sample −2, reason corrected to "theft": 8 / 20
 * - Sales: sale −5 and refund +1 at price 10: net sales 40 at retail
 *
 * Shrinkage 9 units, 36 at cost, 75 at retail, rate 187.5%. February:
 * P1 damaged −1 = 4 at cost (the previous period).
 */
class ShrinkageTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Products made.
	 *
	 * @var int[]
	 */
	private $products = array();

	/**
	 * Terms made.
	 *
	 * @var int[]
	 */
	private $terms = array();

	/**
	 * Users made.
	 *
	 * @var int[]
	 */
	private $users = array();

	/**
	 * Cleans the capture state; admin.
	 */
	protected function set_up() {
		parent::set_up();
		StockCaptureController::reset();
		EventGrouper::flush();
		ReasonRepository::seedDefaults();
		update_option( 'woocommerce_manage_stock', 'yes' );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * Removes everything made.
	 */
	protected function tear_down() {
		global $wpdb;
		foreach ( array_reverse( $this->products ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
			}
			$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( array_reverse( $this->terms ) as $term ) {
			wp_delete_term( $term, 'product_cat' );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->users as $user_id ) {
			wp_delete_user( $user_id );
		}
		StockCaptureController::reset();
		parent::tear_down();
	}

	/**
	 * Totals, rate, previous period, groups and trend.
	 */
	public function test_shrinkage_figures() {
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines with fixed dates and costs; stock is not changed.' );
		list( $p1, $p2, $staff, $top, $kid ) = $this->scenario();
		$report                              = ShrinkageReport::run( $this->input( $top ) );

		$t = $report['totals'];
		$this->assertEquals( array( 7, 9, 36, 75, 1 ), array( $t['lines'], $t['units'], $t['cost'], $t['retail'], $t['cost_gaps'] ) );
		$this->assertEquals( 40, $report['sales']['retail'] );
		$this->assertEquals( 187.5, $report['rate'] );
		$this->assertSame( '2026-01-29', $report['previous']['from'] );
		$this->assertSame( '2026-02-28', $report['previous']['to'] );
		$this->assertEquals( 4, $report['previous']['totals']['cost'] );
		$this->assertEquals( 800, $report['previous']['change'] );
		$this->assertNull( $report['previous']['rate'], 'No sales then.' );

		$reasons = array();
		foreach ( $report['groups']['reason'] as $row ) {
			$reasons[ ReasonRepository::find( $row['key'] )->slug ] = array( $row['units'], $row['cost'] );
		}
		$this->assertEquals(
			array(
				'theft'            => array( 3, 12 ),
				'lost'             => array( 1, 10 ),
				'damaged'          => array( 2, 8 ),
				'count-correction' => array( 3, 6 ),
			),
			$reasons,
			'Largest loss first; corrected reasons count under their new reason.'
		);

		$products = wp_list_pluck( $report['groups']['product'], 'cost', 'key' );
		$this->assertEquals(
			array(
				$p1 => 30,
				$p2 => 6,
			),
			$products,
			'A variation under its product.'
		);
		$categories = wp_list_pluck( $report['groups']['category'], 'cost', 'key' );
		$this->assertEquals(
			array(
				$top => 36,
				$kid => 30,
			),
			$categories,
			'A category includes its children.'
		);
		$users = wp_list_pluck( $report['groups']['user'], 'cost', 'key' );
		$this->assertEquals(
			array(
				0      => 22,
				$staff => 14,
			),
			$users
		);
		$this->assertCount( 1, $report['groups']['location'] );
		$this->assertNull( $report['groups']['location'][0]['key'] );

		$trend = wp_list_pluck( $report['trend'], 'cost', 'month' );
		$this->assertCount( 12, $trend );
		$this->assertSame( '2025-04', array_key_first( $trend ) );
		$this->assertEquals( 36, $trend['2026-03'] );
		$this->assertEquals( 4, $trend['2026-02'] );

		// Filters narrow everything.
		$theft = ShrinkageReport::run( array_merge( $this->input( $top ), array( 'reason' => ReasonRepository::findBySlug( 'theft' )->id ) ) );
		$this->assertEquals( 12, $theft['totals']['cost'] );
		$system = ShrinkageReport::run( array_merge( $this->input( $top ), array( 'user' => 'none' ) ) );
		$this->assertEquals( 22, $system['totals']['cost'] );
		$this->assertEquals( 40, $system['sales']['retail'], 'Sales are not narrowed by staff member.' );
		$this->assertEquals( 30, ShrinkageReport::run( $this->input( $kid ) )['totals']['cost'] );
	}

	/**
	 * The dashboard reads the ledger in a fixed number of passes, and
	 * reasons as they stand come from the short list of corrected lines,
	 * not a lookup per line: with 2 million lines the dashboard took over
	 * two minutes (testing phase 6, bug 9).
	 */
	public function test_report_reads_the_ledger_in_few_passes() {
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines with fixed dates and costs; stock is not changed.' );
		list( , , , $top ) = $this->scenario();
		$table             = Ledger::tableName();
		$queries           = array();
		$capture           = function ( $sql ) use ( &$queries, $table ) {
			if ( false !== strpos( $sql, $table ) && false !== stripos( $sql, 'SUM(' ) ) {
				$queries[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $capture );
		try {
			$report = ShrinkageReport::run( $this->input( $top ) );
		} finally {
			remove_filter( 'query', $capture );
		}
		$this->assertEquals( 36, $report['totals']['cost'] );
		$this->assertLessThanOrEqual( 4, count( $queries ), 'Shrinkage by period and product, by reason, staff and location, by month; sales by period and month.' );
		foreach ( $queries as $sql ) {
			$this->assertStringNotContainsString( 'corrects_id =', $sql, 'No lookup per line.' );
		}
	}

	/**
	 * A group shows its top rows, and only those rows look up their product:
	 * with 30,000 products in the shrinkage, labelling every row made the
	 * dashboard take a minute (testing phase 6, bug 10).
	 */
	public function test_groups_label_only_the_rows_shown() {
		global $wpdb;
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines for products that do not exist; stock is not changed.' );
		$damaged = (int) ReasonRepository::findBySlug( 'damaged' )->id;
		$ids     = array();
		$add     = function ( $from, $to, $loss ) use ( &$ids, $damaged ) {
			for ( $i = $from; $i <= $to; $i++ ) {
				$id               = 990000000 + $i;
				$ids[]            = $id;
				$this->products[] = $id;
				$this->line( $id, 0, '2026-03-02', 'adjustment', -$loss( $i ), 1, 2, $damaged, 0 );
			}
		};
		$lookups = function () use ( &$ids, $wpdb ) {
			$filters = array(
				'product'   => $ids,
				'shrinkage' => 1,
				'from'      => '2026-03-01',
				'to'        => '2026-03-31',
			);
			wp_cache_flush();
			$count = 0;
			$spy   = function ( $sql ) use ( &$count, $wpdb ) {
				if ( false !== strpos( $sql, $wpdb->posts ) ) {
					++$count;
				}
				return $sql;
			};
			add_filter( 'query', $spy );
			try {
				$rows = ShrinkageReport::groups( $filters, 'product', 3 );
			} finally {
				remove_filter( 'query', $spy );
			}
			return array( $rows, $count );
		};

		$add(
			1,
			5,
			function ( $i ) {
				return 100 + $i;
			}
		);
		list( $rows, $few ) = $lookups();
		$this->assertSame( array( 990000005, 990000004, 990000003 ), wp_list_pluck( $rows, 'key' ), 'Largest loss first.' );
		$this->assertSame( 'Deleted product #990000005', $rows[0]['label'] );

		$add(
			6,
			40,
			function ( $i ) {
				return $i - 5;
			}
		);
		list( $rows, $many ) = $lookups();
		$this->assertSame( array( 990000005, 990000004, 990000003 ), wp_list_pluck( $rows, 'key' ) );
		$this->assertSame( $few, $many, 'More rows in the group, same product lookups.' );
	}

	/**
	 * SPEC 7.5 acceptance: every figure links to a ledger view whose total
	 * equals the figure.
	 */
	public function test_every_figure_matches_its_ledger_view() {
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines with fixed dates and costs; stock is not changed.' );
		list( , , , $top ) = $this->scenario();
		$report            = ShrinkageReport::run( $this->input( $top ), 0 );

		$figures = array(
			'totals'   => $report['totals'],
			'sales'    => $report['sales'],
			'previous' => $report['previous']['totals'],
		);
		foreach ( $report['groups'] as $by => $rows ) {
			foreach ( $rows as $i => $row ) {
				$figures[ $by . ' ' . $i ] = $row;
			}
		}
		foreach ( $report['trend'] as $month ) {
			$figures[ 'month ' . $month['month'] ] = $month;
		}
		$this->assertGreaterThan( 15, count( $figures ) );

		foreach ( $figures as $name => $figure ) {
			$this->assertStringStartsWith( admin_url( 'admin.php?page=ext-sia-ledger' ), $figure['ledger_url'], $name );
			wp_parse_str( (string) wp_parse_url( $figure['ledger_url'], PHP_URL_QUERY ), $query );
			$ledger = LedgerQuery::totals( $query );
			$this->assertEqualsWithDelta( -$figure['cost'], $ledger['value'], 0.0001, 'At cost: ' . $name );
			if ( isset( $figure['units'] ) ) {
				$this->assertEqualsWithDelta( -$figure['units'], $ledger['qty_change'], 0.0001, 'Units: ' . $name );
			}
			if ( isset( $figure['lines'] ) ) {
				$this->assertSame( $figure['lines'], $ledger['count'], 'Lines: ' . $name );
			}
			// The ledger page lists the same lines it totals.
			$page = LedgerQuery::page( $query, 200 );
			$this->assertEqualsWithDelta( $ledger['qty_change'], array_sum( wp_list_pluck( $page['lines'], 'qty_change' ) ), 0.0001, 'Listed: ' . $name );
		}
	}

	/**
	 * B16: an undo counts for the staff member whose change it reverses, not
	 * for the person who pressed Undo (who showed a negative figure), and the
	 * staff rows still equal their ledger views.
	 */
	public function test_undo_counts_for_the_person_who_made_the_change() {
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines with fixed dates and costs; stock is not changed.' );
		list( $a, , $staff, $top ) = $this->scenario();
		$undoer                    = $this->adminId();
		$damaged                   = (int) ReasonRepository::findBySlug( 'damaged' )->id;

		$x = $this->line( $a, 0, '2026-03-20', 'adjustment', -3, 4, 10, $damaged, $staff );
		$this->line( $a, 0, '2026-03-21', 'adjustment_undo', 3, 4, 10, $damaged, $undoer, $x );

		$report = ShrinkageReport::run( $this->input( $top ), 0 );
		$users  = wp_list_pluck( $report['groups']['user'], 'cost', 'key' );
		$this->assertEquals( 14, $users[ $staff ], 'The undone loss nets to 0 for the staff member.' );
		$this->assertEquals( 22, $users[0] );
		$this->assertTrue( ! isset( $users[ $undoer ] ) || 0.0 === (float) $users[ $undoer ], 'No negative shrinkage for the person who undid it.' );
		$this->assertEquals( 36, $report['totals']['cost'], 'Totals unchanged.' );

		foreach ( $report['groups']['user'] as $row ) {
			wp_parse_str( (string) wp_parse_url( $row['ledger_url'], PHP_URL_QUERY ), $query );
			$this->assertEqualsWithDelta( -$row['cost'], LedgerQuery::totals( $query )['value'], 0.0001, 'Staff row ' . $row['key'] );
		}

		$only = ShrinkageReport::run( array_merge( $this->input( $top ), array( 'user' => $undoer ) ) );
		$this->assertEquals( 0, $only['totals']['cost'], 'Filtering by the person who undid it shows nothing.' );
	}

	/**
	 * Ledger filters added for the dashboard.
	 */
	public function test_ledger_filters() {
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines with fixed dates and costs; stock is not changed.' );
		list( $p1, , , $top ) = $this->scenario();
		$this->assertSame(
			array(
				'shrinkage'   => 1,
				'no_location' => 1,
			),
			LedgerQuery::sanitize(
				array(
					'shrinkage'   => '1',
					'no_user'     => '0',
					'no_location' => 'true',
				)
			)
		);

		// A reason filter matches a line's reason as it stands after a correction.
		$sample = LedgerQuery::totals(
			array(
				'product' => array( $p1 ),
				'reason'  => array( ReasonRepository::findBySlug( 'sample' )->id ),
			)
		);
		$this->assertSame( 2, $sample['count'], 'The damaged line corrected to sample and that correction; not the sample line corrected to theft.' );
		$this->assertEquals( -4, $sample['qty_change'] );

		$all = LedgerQuery::totals(
			array(
				'category' => array( $top ),
				'from'     => '2026-03-01',
				'to'       => '2026-03-31',
			)
		);
		$this->assertEquals( 1, $all['cost_gaps'], 'Only the lost line has no cost.' );
		$this->assertArrayHasKey( 'retail', $all );
	}

	/**
	 * REST route, permissions, export.
	 */
	public function test_rest_and_export() {
		$this->ledgerMayNotAddUp( 'Report fixture: made-up ledger lines with fixed dates and costs; stock is not changed.' );
		list( , , , $top ) = $this->scenario();
		$request           = new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/shrinkage' );
		$request->set_query_params( $this->input( $top ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertEquals( 36, $data['totals']['cost'] );
		$this->assertStringContainsString( 'report=shrinkage', $data['exports']['xlsx'] );
		$this->assertStringNotContainsString( '&amp;', $data['exports']['xlsx'] );
		$this->assertArrayHasKey( 'this_month', $data['presets'] );

		$bad = new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/shrinkage' );
		$bad->set_query_params( array( 'user' => 'someone' ) );
		$this->assertSame( 400, rest_do_request( $bad )->get_status() );

		$table = StockReportExport::shrinkageTable( $this->input( $top ) );
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = wp_tempnam( 'ext-sia-shrink' );
		$this->assertSame( 2, StockReportExport::csv( $table, $file ) );
		$rows = array_map( 'str_getcsv', file( $file, FILE_IGNORE_NEW_LINES ) );
		unlink( $file );
		$head = array_shift( $rows );
		$this->assertEqualsWithDelta( 36, array_sum( array_column( $rows, array_search( 'Loss at cost', $head, true ) ) ), 0.0001 );
		$this->assertSame( '%PDF', substr( StockReportExport::pdf( $table ), 0, 4 ) );
		$this->assertSame( 'PK', substr( StockReportExport::xlsx( $table ), 0, 2 ) );

		$customer      = wp_insert_user(
			array(
				'user_login' => 'ext_sia_shr_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => 'customer',
			)
		);
		$this->users[] = $customer;
		wp_set_current_user( $customer );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/shrinkage' ) )->get_status() );
	}

	/**
	 * March 2026 in a category.
	 *
	 * @param int $category Category.
	 * @return array
	 */
	private function input( $category ) {
		return array(
			'from'     => '2026-03-01',
			'to'       => '2026-03-31',
			'category' => $category,
		);
	}

	/**
	 * The ledger described in the class comment.
	 *
	 * @return array P1, P2, staff user, Top, Kid.
	 */
	private function scenario() {
		$top           = (int) wp_insert_term( 'SIA shrink top ' . wp_generate_password( 6, false ), 'product_cat' )['term_id'];
		$kid           = (int) wp_insert_term( 'SIA shrink kid ' . wp_generate_password( 6, false ), 'product_cat', array( 'parent' => $top ) )['term_id'];
		$this->terms[] = $top;
		$this->terms[] = $kid;
		clean_term_cache( array( $top, $kid ), 'product_cat' );
		delete_option( 'product_cat_children' );

		$staff         = wp_insert_user(
			array(
				'user_login' => 'ext_sia_shr_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => 'shop_manager',
			)
		);
		$this->users[] = $staff;

		$p1 = new \WC_Product_Simple();
		$p1->set_name( 'SIA shrink P1' );
		$p1->set_regular_price( '10' );
		$p1->set_manage_stock( true );
		$p1->set_stock_quantity( 50 );
		$p1->set_category_ids( array( $kid ) );
		$p1->save();
		$p2 = new \WC_Product_Variable();
		$p2->set_name( 'SIA shrink P2' );
		$p2->set_category_ids( array( $top ) );
		$p2->save();
		$v = new \WC_Product_Variation();
		$v->set_parent_id( $p2->get_id() );
		$v->set_regular_price( '5' );
		$v->set_manage_stock( true );
		$v->set_stock_quantity( 20 );
		$v->save();
		$this->products = array( $p1->get_id(), $p2->get_id(), $v->get_id() );
		global $wpdb;
		foreach ( $this->products as $id ) {
			$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		StockCaptureController::reset();

		$r = function ( $slug ) {
			return (int) ReasonRepository::findBySlug( $slug )->id;
		};
		$a = $p1->get_id();
		$b = $v->get_id();
		$p = $p2->get_id();

		$this->line( $a, 0, '2026-03-02', 'adjustment', -2, 4, 10, $r( 'damaged' ), $staff );
		$this->line( $a, 0, '2026-03-03', 'adjustment', -1, 4, 10, $r( 'theft' ), 0 );
		$this->line( $b, $p, '2026-03-04', 'count', -3, 2, 5, $r( 'count-correction' ), $staff );
		$this->line( $b, $p, '2026-03-04', 'count', 1, 2, 5, $r( 'count-correction' ), $staff );
		$this->line( $a, 0, '2026-03-05', 'adjustment', -1, 4, 10, $r( 'damaged' ), 0 );
		$this->line( $a, 0, '2026-03-06', 'adjustment_undo', 1, 4, 10, $r( 'damaged' ), 0 );
		$this->line( $a, 0, '2026-03-07', 'count_undo', -1, 4, 10, $r( 'count-correction' ), 0 );
		$this->line( $a, 0, '2026-03-08', 'receipt', 10, 4, 10, $r( 'received' ), 0 );
		$this->line( $a, 0, '2026-03-09', 'adjustment', -1, null, 10, $r( 'lost' ), 0 );
		$x = $this->line( $a, 0, '2026-03-10', 'adjustment', -4, 4, 10, $r( 'damaged' ), 0 );
		$y = $this->line( $a, 0, '2026-03-11', 'adjustment', -2, 4, 10, $r( 'sample' ), 0 );
		$this->line( $a, 0, '2026-03-12', 'correction', 0, 4, 10, $r( 'sample' ), 0, $x );
		$this->line( $a, 0, '2026-03-12', 'correction', 0, 4, 10, $r( 'theft' ), 0, $y );
		$this->line( $a, 0, '2026-03-15', 'sale', -5, 4, 10, null, 0 );
		$this->line( $a, 0, '2026-03-16', 'refund', 1, 4, 10, null, 0 );
		$this->line( $a, 0, '2026-02-10', 'adjustment', -1, 4, 10, $r( 'damaged' ), 0 );

		return array( $a, $p, $staff, $top, $kid );
	}

	/**
	 * A ledger line at 12:00 UTC.
	 *
	 * @param int        $id       Product.
	 * @param int        $parent_id Parent id.
	 * @param string     $day      Day.
	 * @param string     $type     Type.
	 * @param float      $change   Change.
	 * @param float|null $cost     Cost.
	 * @param float      $price    Price.
	 * @param int|null   $reason   Reason id.
	 * @param int        $user     User.
	 * @param int|null   $corrects Line corrected.
	 * @return int
	 */
	private function line( $id, $parent_id, $day, $type, $change, $cost, $price, $reason, $user, $corrects = null ) {
		return LedgerWriter::write(
			array(
				'product_id'  => $id,
				'parent_id'   => $parent_id,
				'type'        => $type,
				'source'      => 'test',
				'reason_id'   => $reason,
				'user_id'     => $user,
				'qty_before'  => 50,
				'qty_change'  => $change,
				'qty_after'   => 50 + $change,
				'unit_cost'   => $cost,
				'unit_price'  => $price,
				'corrects_id' => $corrects,
				'event_id'    => null,
				'created_at'  => $day . ' 12:00:00',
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

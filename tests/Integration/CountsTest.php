<?php
/**
 * Module 7a tests: stock counts (SPEC 7.3) - builder, lifecycle, scans,
 * concurrent counters, blind mode, counting while trading, recounts,
 * partial approval, apply and undo.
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
use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\CountScans;
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Counts\CountApplier;
use EXT_SIA\Services\Counts\CountBuilder;
use EXT_SIA\Controllers\CountScreenController;
use EXT_SIA\Services\Counts\CountScheduler;
use EXT_SIA\Services\Counts\CountSession;
use EXT_SIA\Services\Counts\CountSheetPdf;
use EXT_SIA\Services\Counts\CyclePlanner;
use EXT_SIA\Services\Reports\VarianceExport;
use EXT_SIA\Services\Reports\VarianceReport;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Counts.
 */
class CountsTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Products to delete.
	 *
	 * @var int[]
	 */
	private $products = array();

	/**
	 * Terms to delete.
	 *
	 * @var int[]
	 */
	private $terms = array();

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
	 * Cycle plan as it was.
	 *
	 * @var mixed
	 */
	private $savedPlan = null;

	/**
	 * Emails sent during the test.
	 *
	 * @var array[]
	 */
	private $mails = array();

	/**
	 * Unit costs given by the ext_sia_unit_cost filter, by product id.
	 *
	 * @var array
	 */
	private $costs = array();

	/**
	 * Fresh state; recounts off unless a test turns them on.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		$this->started       = current_time( 'mysql', true );
		$this->savedSettings = get_option( Configs::EXT_SETTINGS_KEY, null );
		$this->savedPlan     = get_option( CyclePlanner::OPTION, null );
		$this->mails         = array();
		add_filter( 'pre_wp_mail', array( $this, 'captureMail' ), 5, 2 );
		$this->costs = array();
		add_filter( 'ext_sia_unit_cost', array( $this, 'filterCost' ), 10, 2 );
		StockCaptureController::reset();
		EventGrouper::flush();
		add_filter( 'pre_wp_mail', '__return_true' );
		update_option( 'woocommerce_manage_stock', 'yes' );
		$this->recounts( false );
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
		Scheduler::cancel( CountApplier::HOOK_APPLY );
		Scheduler::cancel( CountApplier::HOOK_UNDO );
		Scheduler::cancel( CountScheduler::HOOK_OPEN );
		Scheduler::cancel( CyclePlanner::HOOK );
		if ( null === $this->savedPlan ) {
			delete_option( CyclePlanner::OPTION );
		} else {
			update_option( CyclePlanner::OPTION, $this->savedPlan );
			if ( ! empty( $this->savedPlan['enabled'] ) ) {
				CyclePlanner::save( $this->savedPlan );
			}
		}
		remove_filter( 'pre_wp_mail', array( $this, 'captureMail' ), 5 );
		remove_filter( 'ext_sia_unit_cost', array( $this, 'filterCost' ), 10 );

		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Counts::tableName() . ' WHERE created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( $ids as $id ) {
			$wpdb->delete( CountScans::tableName(), array( 'count_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( CountLines::tableName(), array( 'count_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( Counts::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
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
		foreach ( $this->terms as $term ) {
			wp_delete_term( $term[0], $term[1] );
		}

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
	 * Builder.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Partial counts by category (children included), tag, stock status and
	 * random sample; only stock owners are listed.
	 *
	 * @return void
	 */
	public function test_builder_filters_and_stock_owners() {
		$parent_cat = $this->term( 'product_cat' );
		$child_cat  = $this->term( 'product_cat', $parent_cat );
		$tag        = $this->term( 'product_tag' );

		$a                          = $this->product( 5, '', array( $parent_cat ) );
		$b                          = $this->product( 0, '', array( $child_cat ), array( $tag ) );
		$c                          = $this->product( 5, '', array(), array( $tag ) );
		$d                          = $this->product( null, '', array( $parent_cat ) );
		list( $parent, $variation ) = $this->variableWithParentStock( 4, array( $parent_cat ) );

		$built = CountBuilder::build( 'partial', CountBuilder::sanitizeScope( array( 'category' => $parent_cat ) ) );
		$this->assertSame( array( $a, $b, $parent ), $built['ids'], 'Child category included; untracked product and parent-stock variation left out.' );

		$built = CountBuilder::build( 'partial', CountBuilder::sanitizeScope( array( 'tag' => array( $tag ) ) ) );
		$this->assertSame( array( $b, $c ), $built['ids'] );

		$built = CountBuilder::build(
			'partial',
			CountBuilder::sanitizeScope(
				array(
					'category'     => $parent_cat,
					'stock_status' => 'outofstock',
				)
			)
		);
		$this->assertSame( array( $b ), $built['ids'] );

		$built = CountBuilder::build( 'cycle', CountBuilder::sanitizeScope( array( 'product' => array( $variation, $c, $d ) ) ) );
		$this->assertSame( array( $c, $parent ), $built['ids'], 'Scanning list resolved to stock owners.' );

		$built = CountBuilder::build(
			'partial',
			CountBuilder::sanitizeScope(
				array(
					'category' => $parent_cat,
					'random'   => 2,
				)
			)
		);
		$this->assertCount( 2, $built['ids'] );
		$this->assertEmpty( array_diff( $built['ids'], array( $a, $b, $parent ) ) );

		$full = CountSession::create( array( 'kind' => 'full' ), get_current_user_id() );
		$this->assertGreaterThanOrEqual( 4, (int) $full->line_count );
		$lines = wp_list_pluck( CountSession::lines( (int) $full->id, array( 'per_page' => 500 ) )['items'], 'product_id' );
		$this->assertNotContains( (string) $variation, $lines );
		$this->assertNotContains( (string) $d, $lines );
		CountSession::cancel( (int) $full->id );

		$this->assertWPError( CountSession::create( array( 'kind' => 'cycle' ), get_current_user_id() ) );
	}

	/**
	 * Best sellers and slow movers use the ledger's sales.
	 *
	 * @return void
	 */
	public function test_best_sellers_and_slow_movers() {
		$cat   = $this->term( 'product_cat' );
		$fast  = $this->product( 50, '', array( $cat ) );
		$mid   = $this->product( 50, '', array( $cat ) );
		$still = $this->product( 50, '', array( $cat ) );
		$this->sale( $fast, 9 );
		$this->sale( $mid, 3 );

		$best = CountBuilder::build(
			'partial',
			CountBuilder::sanitizeScope(
				array(
					'category'     => $cat,
					'best_sellers' => array(
						'limit' => 2,
						'days'  => 30,
					),
				)
			)
		);
		$this->assertSame( array( $fast, $mid ), $best['ids'] );

		$slow = CountBuilder::build(
			'partial',
			CountBuilder::sanitizeScope(
				array(
					'category'    => $cat,
					'slow_movers' => array(
						'limit' => 1,
						'days'  => 30,
					),
				)
			)
		);
		$this->assertSame( array( $still ), $slow['ids'] );
	}

	/*
	 * ------------------------------------------------------------------
	 * Lifecycle and scans.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Draft, open, counting, paused, finish, approve, apply; wrong moves refused.
	 *
	 * @return void
	 */
	public function test_lifecycle_is_enforced() {
		$a     = $this->product( 10, 'SIA-CNT-A' );
		$count = $this->makeCount( array( $a ) );
		$this->assertSame( 'draft', $count->status );
		$this->assertWPError( CountSession::scan( $count->id, get_current_user_id(), array( 'code' => 'SIA-CNT-A' ) ), 'No scans in a draft.' );
		$this->assertWPError( CountApplier::apply( $count->id, get_current_user_id() ) );

		$this->assertSame( 'open', CountSession::open( $count->id )->status );
		$this->assertWPError( CountSession::open( $count->id ) );
		$this->scanOk( $count->id, array( 'code' => 'SIA-CNT-A' ) );
		$this->assertSame( 'counting', CountSession::find( $count->id )->status );

		$this->assertSame( 'paused', CountSession::pause( $count->id )->status );
		$paused = CountSession::scan( $count->id, get_current_user_id(), array( 'code' => 'SIA-CNT-A' ) );
		$this->assertSame( 'ext_sia_count_paused', $paused->get_error_code() );
		$this->assertSame( 'counting', CountSession::resume( $count->id )->status );

		$this->assertSame( 'awaiting_approval', CountSession::finish( $count->id )->status );
		$this->assertWPError( CountSession::scan( $count->id, get_current_user_id(), array( 'code' => 'SIA-CNT-A' ) ) );
		$this->assertWPError( CountApplier::apply( $count->id, get_current_user_id() ), 'Not approved yet.' );

		$this->assertSame( 'approved', CountSession::approve( $count->id, get_current_user_id(), array( 'accept' => 'all' ) )->status );
		$this->assertSame( 'applied', CountApplier::apply( $count->id, get_current_user_id() )->status );
		$this->assertEquals( 1, $this->stock( $a ) );
		$this->assertWPError( CountSession::cancel( $count->id ), 'Applied counts cannot be cancelled.' );
		$this->assertWPError( CountApplier::apply( $count->id, get_current_user_id() ), 'Only once.' );

		$other = $this->makeCount( array( $a ) );
		$this->assertSame( 'cancelled', CountSession::cancel( $other->id )->status );
	}

	/**
	 * Tally mode adds one per scan, quantity mode sets the number, a retried
	 * scan (same client_uuid) is stored once, a product found on the shelf
	 * but not on the list is added, unknown codes are refused.
	 *
	 * @return void
	 */
	public function test_tally_quantity_retry_and_added_products() {
		$a     = $this->product( 10, 'SIA-CNT-T1' );
		$b     = $this->product( 4, 'SIA-CNT-T2' );
		$count = $this->makeCount( array( $a ), true );

		$this->scanOk(
			$count->id,
			array(
				'code'        => 'SIA-CNT-T1',
				'client_uuid' => 'u1',
			)
		);
		$this->scanOk(
			$count->id,
			array(
				'code'        => 'SIA-CNT-T1',
				'client_uuid' => 'u2',
			)
		);
		$retry = CountSession::scan(
			$count->id,
			get_current_user_id(),
			array(
				'code'        => 'SIA-CNT-T1',
				'client_uuid' => 'u2',
			)
		);
		$this->assertTrue( $retry['duplicate'] );
		$this->assertEquals( 2, $retry['line']['counted_qty'] );

		$this->scanOk(
			$count->id,
			array(
				'code' => 'SIA-CNT-T1',
				'qty'  => 5,
			)
		);
		$line = $this->scanOk(
			$count->id,
			array(
				'product_id' => $a,
				'qty'        => 9,
				'mode'       => 'set',
			)
		);
		$this->assertEquals( 9, $line['counted_qty'], 'Quantity mode replaces the tally.' );

		$added = $this->scanOk( $count->id, array( 'code' => 'SIA-CNT-T2' ) );
		$this->assertSame( 'added', $added['section'] );
		$this->assertSame( 2, (int) CountSession::find( $count->id )->line_count );

		$this->assertSame( 'ext_sia_code_not_found', CountSession::scan( $count->id, get_current_user_id(), array( 'code' => 'NO-SUCH-CODE' ) )->get_error_code() );
		$this->assertWPError(
			CountSession::scan(
				$count->id,
				get_current_user_id(),
				array(
					'code' => 'SIA-CNT-T1',
					'qty'  => 0,
				)
			)
		);
	}

	/**
	 * Two counters in two PHP processes scan the same product at the same
	 * time, each scan sent twice (offline retry): no scan lost, none counted
	 * twice (SPEC 7.3 acceptance).
	 *
	 * @return void
	 */
	public function test_two_counters_at_once_never_lose_or_double_a_scan() {
		$a      = $this->product( 100, 'SIA-CNT-CONC' );
		$count  = $this->makeCount( array( $a ), true );
		$first  = $this->user( 'ext_sia_stock_counter' );
		$second = $this->user( 'ext_sia_stock_counter' );
		$scans  = 40;

		$worker = dirname( __DIR__ ) . '/fixtures/count-scan-worker.php';
		$load   = ABSPATH . 'wp-load.php';
		$procs  = array();
		$pipes  = array();
		foreach ( array(
			$first  => 'one',
			$second => 'two',
		) as $user => $prefix ) {
			$cmd = array( PHP_BINARY, $worker, $load, (string) $count->id, (string) $user, 'SIA-CNT-CONC', (string) $scans, $prefix );
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Test only: two real processes are the point of the test.
			$procs[] = proc_open(
				$cmd,
				array(
					1 => array( 'pipe', 'w' ),
					2 => array( 'pipe', 'w' ),
				),
				$p
			);
			$pipes[] = $p;
		}
		$saved = 0;
		foreach ( $procs as $i => $proc ) {
			$out    = stream_get_contents( $pipes[ $i ][1] );
			$errors = stream_get_contents( $pipes[ $i ][2] );
			fclose( $pipes[ $i ][1] );
			fclose( $pipes[ $i ][2] );
			$this->assertSame( 0, proc_close( $proc ), $errors );
			$saved += (int) trim( $out );
		}

		$this->assertSame( 2 * $scans, $saved, 'Each first attempt saved, each retry recognised.' );
		$lines = CountSession::lines( (int) $count->id )['items'];
		$this->assertCount( 1, $lines );
		$this->assertEquals( 2 * $scans, (float) $lines[0]->counted_qty );
		global $wpdb;
		$this->assertSame( 2 * $scans, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . CountScans::tableName() . ' WHERE count_id = %d', $count->id ) ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/*
	 * ------------------------------------------------------------------
	 * Counting while trading, recounts, approval.
	 * ------------------------------------------------------------------
	 */

	/**
	 * A sale between counting and applying is not a loss; a real shortage
	 * is applied as a delta on top of the sale.
	 *
	 * @return void
	 */
	public function test_sale_during_count_is_not_a_loss() {
		$a     = $this->product( 10, 'SIA-CNT-S1' );
		$b     = $this->product( 10, 'SIA-CNT-S2' );
		$count = $this->makeCount( array( $a, $b ), true );
		$this->scanOk(
			$count->id,
			array(
				'product_id' => $a,
				'qty'        => 10,
				'mode'       => 'set',
			)
		);
		$this->scanOk(
			$count->id,
			array(
				'product_id' => $b,
				'qty'        => 8,
				'mode'       => 'set',
			)
		);

		$this->sale( $a, 3 );
		$this->sale( $b, 2 );
		CountSession::finish( $count->id );
		CountSession::approve( $count->id, get_current_user_id(), array( 'accept' => 'all' ) );
		$applied = CountApplier::apply( $count->id, get_current_user_id() );

		$this->assertSame( 'applied', $applied->status );
		$this->assertEquals( 7, $this->stock( $a ), 'Counted what was expected: the sale stays, no loss.' );
		$this->assertEquals( 6, $this->stock( $b ), '2 short at count time, applied on top of the sale.' );
		$count_lines = wp_list_filter( $this->ledger( array( $a, $b ) ), array( 'type' => 'count' ) );
		$this->assertCount( 1, $count_lines );
		$line = reset( $count_lines );
		$this->assertEquals( -2, (float) $line->qty_change );
		$this->assertSame( (string) $applied->event_id, (string) $line->event_id );
		$this->assertSame( 'count', $line->ref_type );
	}

	/**
	 * Lines past the tolerance go to recount; a second counter can be
	 * required; the recount (against stock when recounted) wins; lines can
	 * be sent back and others accepted with their own reason.
	 *
	 * @return void
	 */
	public function test_recounts_second_counter_and_partial_approval() {
		$this->recounts( true, 1, true );
		$a       = $this->product( 10 );
		$b       = $this->product( 10 );
		$c       = $this->product( 10 );
		$count   = $this->makeCount( array( $a, $b, $c ), true );
		$counter = $this->user( 'ext_sia_stock_counter' );
		$other   = $this->user( 'ext_sia_stock_counter' );

		wp_set_current_user( $counter );
		CountSession::scan(
			$count->id,
			$counter,
			array(
				'product_id' => $a,
				'qty'        => 9,
				'mode'       => 'set',
			)
		);
		CountSession::scan(
			$count->id,
			$counter,
			array(
				'product_id' => $b,
				'qty'        => 6,
				'mode'       => 'set',
			)
		);
		CountSession::scan(
			$count->id,
			$counter,
			array(
				'product_id' => $c,
				'qty'        => 13,
				'mode'       => 'set',
			)
		);
		$this->assertSame( 'in_review', CountSession::finish( $count->id )->status );
		$progress = CountSession::progress( $count->id );
		$this->assertSame( 1, $progress['counted'], 'A differs by 1: within tolerance.' );
		$this->assertSame( 2, $progress['recount'] );

		$line_b = $this->lineFor( $count->id, $b );
		$same   = CountSession::scan(
			$count->id,
			$counter,
			array(
				'line_id' => $line_b->id,
				'qty'     => 7,
				'mode'    => 'set',
			)
		);
		$this->assertSame( 'ext_sia_count_second_counter', $same->get_error_code() );
		$this->assertSame(
			'ext_sia_count_review',
			CountSession::scan(
				$count->id,
				$other,
				array(
					'product_id' => $a,
					'qty'        => 9,
					'mode'       => 'set',
				)
			)->get_error_code(),
			'Only recount lines after counting.'
		);

		$this->sale( $b, 1 );
		wp_set_current_user( $other );
		CountSession::scan(
			$count->id,
			$other,
			array(
				'line_id' => $line_b->id,
				'qty'     => 5,
				'mode'    => 'set',
			)
		);
		CountSession::scan(
			$count->id,
			$other,
			array(
				'product_id' => $c,
				'qty'        => 12,
				'mode'       => 'set',
			)
		);
		$this->assertSame( 'awaiting_approval', CountSession::find( $count->id )->status );

		wp_set_current_user( $this->adminId() );
		$line_a = $this->lineFor( $count->id, $a );
		$line_c = $this->lineFor( $count->id, $c );
		$row    = CountSession::approve(
			$count->id,
			get_current_user_id(),
			array(
				'accept'    => array( $line_a->id, $line_b->id ),
				'send_back' => array( $line_c->id ),
				'reasons'   => array( $line_b->id => 'damaged' ),
			)
		);
		$this->assertSame( 'in_review', $row->status, 'C was sent back.' );
		$this->assertSame( 'damaged', \EXT_SIA\Services\Reasons\ReasonRepository::find( (int) $this->lineFor( $count->id, $b )->reason_id )->slug );
		$this->assertSame( 'count-correction', \EXT_SIA\Services\Reasons\ReasonRepository::find( (int) $this->lineFor( $count->id, $a )->reason_id )->slug );

		CountSession::scan(
			$count->id,
			$other,
			array(
				'line_id' => $line_c->id,
				'qty'     => 11,
				'mode'    => 'set',
			)
		);
		$this->assertSame( 'approved', CountSession::approve( $count->id, get_current_user_id(), array( 'accept' => 'all' ) )->status );
		CountApplier::apply( $count->id, get_current_user_id() );

		$this->assertEquals( 9, $this->stock( $a ) );
		$this->assertEquals( 5, $this->stock( $b ), 'Recount 5 against 9 at recount time.' );
		$this->assertEquals( 11, $this->stock( $c ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * Undo.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Undo of an older count (not the last) gives correct stock; sales since
	 * stay; a deleted product is listed as not restorable.
	 *
	 * @return void
	 */
	public function test_undo_any_past_count() {
		$a    = $this->product( 10 );
		$gone = $this->product( 10 );

		$first = $this->makeCount( array( $a, $gone ), true );
		$this->scanOk(
			$first->id,
			array(
				'product_id' => $a,
				'qty'        => 7,
				'mode'       => 'set',
			)
		);
		$this->scanOk(
			$first->id,
			array(
				'product_id' => $gone,
				'qty'        => 12,
				'mode'       => 'set',
			)
		);
		$this->applyAll( $first->id );
		$this->assertEquals( 7, $this->stock( $a ) );

		$second = $this->makeCount( array( $a ), true );
		$this->scanOk(
			$second->id,
			array(
				'product_id' => $a,
				'qty'        => 9,
				'mode'       => 'set',
			)
		);
		$this->applyAll( $second->id );
		$this->assertEquals( 9, $this->stock( $a ) );

		$this->sale( $a, 1 );
		wc_get_product( $gone )->delete( true );

		$request  = new \WP_REST_Request( 'POST', '/ext-sia/v1/counts/' . $first->id . '/undo' );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'undone', $response->get_data()['status'] );
		$this->assertEquals( 11, $this->stock( $a ), '9 - 1 sold + 3 back from the first count.' );
		$this->assertCount( 1, $response->get_data()['skipped'] );
		$this->assertSame( $gone, $response->get_data()['skipped'][0]['product_id'] );

		$undo = array_values( wp_list_filter( $this->ledger( array( $a ) ), array( 'type' => 'count_undo' ) ) );
		$this->assertCount( 1, $undo );
		$this->assertNotEmpty( $undo[0]->corrects_id );
		$this->assertSame( 409, rest_do_request( $request )->get_status(), 'Only once.' );
	}

	/*
	 * ------------------------------------------------------------------
	 * REST and blind mode.
	 * ------------------------------------------------------------------
	 */

	/**
	 * In blind mode no expected or current stock reaches a counter: not in
	 * lines, scan answers, count details or product search.
	 *
	 * @return void
	 */
	public function test_blind_mode_sends_no_stock_to_counters() {
		$a       = $this->product( 37, 'SIA-CNT-BLIND' );
		$count   = $this->makeCount( array( $a ), true, array( 'blind' => true ) );
		$counter = $this->user( 'ext_sia_stock_counter' );
		wp_set_current_user( $counter );

		$bodies = array();
		$scan   = new \WP_REST_Request( 'POST', '/ext-sia/v1/counts/' . $count->id . '/scans' );
		$scan->set_body_params( array( 'code' => 'SIA-CNT-BLIND' ) );
		$bodies[] = rest_do_request( $scan );
		$batch    = new \WP_REST_Request( 'POST', '/ext-sia/v1/counts/' . $count->id . '/scans' );
		$batch->set_header( 'Content-Type', 'application/json' );
		$batch->set_body(
			wp_json_encode(
				array(
					'scans' => array(
						array(
							'code'        => 'SIA-CNT-BLIND',
							'client_uuid' => 'b1',
						),
					),
				)
			)
		);
		$bodies[] = rest_do_request( $batch );
		$bodies[] = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/counts/' . $count->id . '/lines' ) );
		$bodies[] = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/counts/' . $count->id ) );
		$listed   = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/counts' ) );
		// Only this test's count: other counts on the site are not its business.
		$listed->set_data(
			array_values(
				array_filter(
					(array) $listed->get_data(),
					function ( $item ) use ( $count ) {
						return (int) $item['id'] === (int) $count->id;
					}
				)
			)
		);
		$bodies[] = $listed;
		$lookup   = new \WP_REST_Request( 'GET', '/ext-sia/v1/products/lookup' );
		$lookup->set_query_params( array( 'code' => 'SIA-CNT-BLIND' ) );
		$bodies[] = rest_do_request( $lookup );
		$search   = new \WP_REST_Request( 'GET', '/ext-sia/v1/products/search' );
		$search->set_query_params( array( 'search' => 'SIA-CNT-BLIND' ) );
		$bodies[] = rest_do_request( $search );

		foreach ( $bodies as $i => $response ) {
			$this->assertLessThan( 300, $response->get_status(), 'Request ' . $i . ': ' . wp_json_encode( $response->get_data() ) );
			$json = wp_json_encode( $response->get_data() );
			$this->assertStringNotContainsString( 'stock_quantity', $json, 'Request ' . $i );
			$this->assertStringNotContainsString( 'expected', $json, 'Request ' . $i );
			// The number 37 on its own (not part of an id, a nonce or a time).
			$this->assertDoesNotMatchRegularExpression( '/(?<![\w.:-])37(?![\w.:])/', $json, 'Request ' . $i . ' leaks the stock figure.' );
		}
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/counts/' . $count->id . '/approve' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/counts/' . $count->id . '/apply' ) )->get_status() );

		wp_set_current_user( $this->adminId() );
		$lines = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/counts/' . $count->id . '/lines' ) )->get_data();
		$this->assertEquals( 37, $lines[0]['expected_at_count'], 'Approvers see the expected quantity.' );
		$this->assertEquals( 2, $lines[0]['counted_qty'] );
	}

	/**
	 * Create, list, assign, quantity entry and approve-and-apply through
	 * REST; counters only see counts they may work on; customers nothing.
	 *
	 * @return void
	 */
	public function test_rest_routes_and_assignment() {
		$a = $this->product( 6 );
		$b = $this->product( 6 );

		$create = new \WP_REST_Request( 'POST', '/ext-sia/v1/counts' );
		$create->set_header( 'Content-Type', 'application/json' );
		$create->set_body(
			wp_json_encode(
				array(
					'title'    => 'Aisle 3',
					'kind'     => 'cycle',
					'scope'    => array( 'product' => array( $a, $b ) ),
					'sections' => array(
						$a => 'Shelf 1',
						$b => 'Shelf 2',
					),
				)
			)
		);
		$created = rest_do_request( $create );
		$this->assertSame( 201, $created->get_status() );
		$id = $created->get_data()['id'];
		$this->assertSame( 2, $created->get_data()['line_count'] );
		$this->assertSame( 200, rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/counts/' . $id . '/open' ) )->get_status() );

		$counter  = $this->user( 'ext_sia_stock_counter' );
		$stranger = $this->user( 'ext_sia_stock_counter' );
		$assign   = new \WP_REST_Request( 'POST', '/ext-sia/v1/counts/' . $id . '/assign' );
		$assign->set_body_params(
			array(
				'user_id' => $counter,
				'section' => 'Shelf 1',
			)
		);
		$this->assertSame( 1, rest_do_request( $assign )->get_data()['lines'] );

		wp_set_current_user( $stranger );
		$this->assertNotContains( $id, wp_list_pluck( (array) rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/counts' ) )->get_data(), 'id' ), 'Not listed for a counter it is not assigned to.' );
		$this->assertSame( 404, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/counts/' . $id ) )->get_status() );

		wp_set_current_user( $counter );
		$mine = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/counts/' . $id . '/lines' ) )->get_data();
		$this->assertCount( 2, $mine, 'Own line plus the unassigned one.' );
		$this->assertArrayHasKey( 'stock_quantity', $mine[0], 'Not blind: counters see stock.' );
		foreach ( $mine as $line ) {
			$entry = new \WP_REST_Request( 'POST', '/ext-sia/v1/counts/' . $id . '/lines/' . $line['id'] );
			$entry->set_body_params( array( 'qty' => 5 ) );
			$this->assertSame( 200, rest_do_request( $entry )->get_status() );
		}
		$this->assertSame( 'awaiting_approval', rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/counts/' . $id . '/finish' ) )->get_data()['status'] );

		wp_set_current_user( $this->adminId() );
		$approve = new \WP_REST_Request( 'POST', '/ext-sia/v1/counts/' . $id . '/approve' );
		$approve->set_body_params( array( 'apply' => true ) );
		$done = rest_do_request( $approve );
		$this->assertSame( 'applied', $done->get_data()['status'] );
		$this->assertEquals( 5, $this->stock( $a ) );
		$this->assertEquals( 5, $this->stock( $b ) );
		$this->assertStringContainsString( 'event=', $done->get_data()['ledger_url'] );

		wp_set_current_user( $this->user( 'customer' ) );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/counts' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( $create )->get_status() );
	}

	/*
	 * ------------------------------------------------------------------
	 * Module 7b: sheets, scheduling, cycle plan, count screen.
	 * ------------------------------------------------------------------
	 */

	/**
	 * The paper sheet lists what is left to count, hides stock on blind
	 * counts, and renders as a PDF.
	 *
	 * @return void
	 */
	public function test_count_sheet_html_and_pdf() {
		$a = $this->product( 7, 'SIA-SHEET-A-' . wp_generate_password( 4, false, false ) );
		$b = $this->product( 3, 'SIA-SHEET-B-' . wp_generate_password( 4, false, false ) );

		$open = $this->makeCount(
			array( $a, $b ),
			true,
			array(
				'blind'    => false,
				'sections' => array(
					$a => 'Shelf 1',
					$b => 'Shelf 2',
				),
			)
		);
		$html = CountSheetPdf::html( $open );
		$this->assertStringContainsString( 'Shelf 1', $html );
		$this->assertStringContainsString( 'Shelf 2', $html );
		$this->assertStringContainsString( wc_get_product( $a )->get_sku(), $html );
		$this->assertStringContainsString( 'In stock', $html, 'Not blind: the stock column is printed.' );

		$this->scanOk(
			$open->id,
			array(
				'product_id' => $a,
				'qty'        => 7,
				'mode'       => 'set',
			)
		);
		$left = CountSheetPdf::html( CountSession::find( $open->id ) );
		$this->assertStringNotContainsString( wc_get_product( $a )->get_sku(), $left, 'Counted lines are left off by default.' );
		$this->assertStringContainsString( wc_get_product( $a )->get_sku(), CountSheetPdf::html( CountSession::find( $open->id ), array( 'all' => 1 ) ) );
		$only = CountSheetPdf::html( CountSession::find( $open->id ), array( 'section' => 'Shelf 2' ) );
		$this->assertStringNotContainsString( 'Shelf 1', $only );

		$blind = $this->makeCount( array( $a, $b ), true, array( 'blind' => true ) );
		$this->assertStringNotContainsString( 'In stock', CountSheetPdf::html( $blind ), 'Blind: no stock column.' );

		$pdf = CountSheetPdf::render( $blind );
		$this->assertNotWPError( $pdf );
		$this->assertStringStartsWith( '%PDF-', $pdf );

		$url = CountSheetPdf::url( $blind->id, array( 'section' => 'Shelf 1' ) );
		$this->assertStringContainsString( 'action=' . CountSheetPdf::ACTION, $url );
		$this->assertStringContainsString( '_wpnonce=', $url );
	}

	/**
	 * A scheduled draft opens on time and emails the assigned counter.
	 *
	 * @return void
	 */
	public function test_scheduled_count_opens_and_emails_staff() {
		$a       = $this->product( 4 );
		$counter = $this->user( 'ext_sia_stock_counter' );
		$draft   = $this->makeCount( array( $a ), false, array( 'assign_to' => $counter ) );

		$this->assertWPError( CountScheduler::schedule( $draft->id, time() - 60 ), 'Past dates are refused.' );
		$when = time() + DAY_IN_SECONDS;
		$this->assertTrue( CountScheduler::schedule( $draft->id, $when ) );
		$this->assertSame( gmdate( 'Y-m-d H:i:s', $when ), CountSession::find( $draft->id )->scheduled_for );
		$this->assertSame( $when, Scheduler::next( CountScheduler::HOOK_OPEN, array( (int) $draft->id ) ) );

		$this->mails = array();
		CountScheduler::openScheduled( $draft->id );
		$this->assertSame( 'open', CountSession::find( $draft->id )->status );
		$this->assertCount( 1, $this->mails, 'One email to the assigned counter.' );
		$this->assertSame( get_userdata( $counter )->user_email, is_array( $this->mails[0]['to'] ) ? $this->mails[0]['to'][0] : $this->mails[0]['to'] );
		$this->assertStringContainsString( 'page=' . CountScreenController::SLUG, $this->mails[0]['message'] );

		CountScheduler::openScheduled( $draft->id );
		$this->assertCount( 1, $this->mails, 'Running twice does nothing.' );
		$this->assertWPError( CountScheduler::schedule( $draft->id, $when ), 'Only drafts can be scheduled.' );

		// Cancelling a scheduled draft removes the waiting action.
		$other = $this->makeCount( array( $a ), false );
		CountScheduler::schedule( $other->id, $when );
		CountSession::cancel( $other->id );
		$this->assertEmpty( Scheduler::next( CountScheduler::HOOK_OPEN, array( (int) $other->id ) ) );

		// REST: create with a date in store time.
		$create = new \WP_REST_Request( 'POST', '/ext-sia/v1/counts' );
		$create->set_header( 'Content-Type', 'application/json' );
		$create->set_body(
			wp_json_encode(
				array(
					'kind'          => 'cycle',
					'scope'         => array( 'product' => array( $a ) ),
					'scheduled_for' => wp_date( 'Y-m-d\TH:i', $when ),
				)
			)
		);
		$created = rest_do_request( $create );
		$this->assertSame( 201, $created->get_status(), wp_json_encode( $created->get_data() ) );
		$this->assertSame( 'draft', $created->get_data()['status'] );
		$this->assertNotEmpty( $created->get_data()['scheduled_for'] );
	}

	/**
	 * ABC classes follow sales value; due products become a cycle count.
	 *
	 * @return void
	 */
	public function test_cycle_plan_classifies_and_creates_counts() {
		global $wpdb;
		$star  = $this->product( 50 );
		$still = $this->product( 50 );
		$wpdb->insert( // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			Ledger::tableName(),
			array(
				'product_id' => $star,
				'type'       => 'sale',
				'source'     => 'test',
				'qty_before' => 60,
				'qty_change' => -10,
				'qty_after'  => 50,
				'unit_price' => 10000000,
				'created_at' => current_time( 'mysql', true ),
			)
		);

		$plan = CyclePlanner::save(
			array(
				'enabled'   => false,
				'a_share'   => 80,
				'b_share'   => 15,
				'a_days'    => 30,
				'b_days'    => 90,
				'c_days'    => 180,
				'max_lines' => 1,
				'blind'     => true,
			)
		);
		$this->assertNotWPError( $plan );
		$classes = CyclePlanner::classify();
		$this->assertSame( 'A', $classes[ $star ]['class'], 'The product with most of the sales is A.' );
		$this->assertSame( 'C', $classes[ $still ]['class'], 'No sales: C.' );

		$this->assertNull( CyclePlanner::run(), 'Plan off: the daily run does nothing.' );
		$count = CyclePlanner::run( true );
		$this->assertNotWPError( $count );
		$this->assertSame( 'open', $count->status );
		$this->assertSame( 1, (int) $count->blind );
		$line = $this->lineFor( $count->id, $star );
		$this->assertNotNull( $line, 'A products are counted first.' );
		$this->assertSame( 'Group A', $line->section );
		$this->assertNotContains( $star, CyclePlanner::due()['ids'], 'Not due again while in an open count.' );
		$due = CyclePlanner::due();
		$this->assertSame( count( $due['ids'] ), array_sum( wp_list_pluck( $due['summary'], 'due' ) ), 'B13: the table and the "Create a count now" button agree.' );

		// Once applied, it is not due until its interval has passed.
		wp_set_current_user( $this->adminId() );
		$this->scanOk(
			$count->id,
			array(
				'product_id' => $star,
				'qty'        => 50,
				'mode'       => 'set',
			)
		);
		$this->applyAll( $count->id );
		$this->assertNotContains( $star, CyclePlanner::due()['ids'] );

		$this->assertWPError(
			CyclePlanner::save(
				array(
					'a_share' => 90,
					'b_share' => 20,
				)
			),
			'Shares over 100% are refused.'
		);

		$enabled = CyclePlanner::save( array_merge( CyclePlanner::get(), array( 'enabled' => true ) ) );
		$this->assertNotWPError( $enabled );
		$this->assertNotEmpty( Scheduler::next( CyclePlanner::HOOK ), 'Enabled: a daily run is scheduled.' );
		// Deactivating the plugin removes waiting actions; the next admin page
		// (or Action Scheduler start) puts the daily run back.
		Scheduler::cancel( CyclePlanner::HOOK );
		CyclePlanner::maybeSchedule();
		$this->assertNotEmpty( Scheduler::next( CyclePlanner::HOOK ), 'The daily run comes back after deactivation.' );
		CyclePlanner::save( array_merge( CyclePlanner::get(), array( 'enabled' => false ) ) );
		$this->assertEmpty( Scheduler::next( CyclePlanner::HOOK ) );
		CyclePlanner::maybeSchedule();
		$this->assertEmpty( Scheduler::next( CyclePlanner::HOOK ), 'A plan that is off stays off.' );

		// REST.
		$get = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/cycle-plan' ) );
		$this->assertSame( 200, $get->get_status() );
		$this->assertArrayHasKey( 'summary', $get->get_data() );
		$counters = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/counts/counters' ) );
		$this->assertSame( 200, $counters->get_status() );

		wp_set_current_user( $this->user( 'ext_sia_stock_counter' ) );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/cycle-plan' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/cycle-plan/run' ) )->get_status() );
	}

	/**
	 * Count-only staff land on the count screen; others keep their pages.
	 *
	 * @return void
	 */
	public function test_count_only_users_land_on_the_count_screen() {
		$counter = get_userdata( $this->user( 'ext_sia_stock_counter' ) );
		$manager = get_userdata( $this->adminId() );
		$screen  = admin_url( 'admin.php?page=' . CountScreenController::SLUG );

		$this->assertTrue( CountScreenController::countOnly( $counter ) );
		$this->assertFalse( CountScreenController::countOnly( $manager ) );
		$this->assertSame( $screen, CountScreenController::loginRedirect( admin_url(), '', $counter ) );
		$this->assertSame( $screen, CountScreenController::loginRedirect( admin_url(), admin_url(), $counter ) );
		$this->assertSame( admin_url(), CountScreenController::loginRedirect( admin_url(), admin_url(), $manager ) );
		$this->assertSame( 'https://example.invalid/', CountScreenController::loginRedirect( 'https://example.invalid/', 'https://example.invalid/', $counter ), 'A front-end destination is kept.' );
	}

	/**
	 * The count page is a normal admin page: it lists the counts a
	 * counter may work on, shows a picked count's lines, and keeps the
	 * admin menu (no body class that hides it).
	 *
	 * @return void
	 */
	public function test_count_page_lists_counts_and_shows_lines() {
		$a       = $this->product( 4, 'SIA-CNT-PAGE-A' );
		$b       = $this->product( 6, 'SIA-CNT-PAGE-B' );
		$count   = $this->makeCount( array( $a, $b ), true, array( 'title' => 'Page test count' ) );
		$counter = $this->user( 'ext_sia_stock_counter' );
		wp_set_current_user( $counter );

		$this->assertFalse( method_exists( CountScreenController::class, 'bodyClass' ), 'No body class turns the page into a bare full-screen app.' );
		$this->assertStringNotContainsString( 'adminmenu', (string) file_get_contents( EXT_SIA_PLUGIN_DIR . 'view/adminhtml/web/src/count/count.scss' ), 'The page styles leave the admin menu alone.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local source file.

		$html = $this->countPage( 0 );
		$this->assertStringContainsString( 'class="wrap ext-sia-count"', $html );
		$this->assertStringContainsString( 'wp-heading-inline', $html );
		$this->assertStringContainsString( 'Page test count', $html );
		$this->assertStringContainsString( '0 of 2 counted', $html );
		$this->assertStringContainsString( esc_url( CountScreenController::url( $count->id ) ), $html );
		$this->assertStringNotContainsString( 'Manage counts', $html, 'Counters get no link to the manager screens.' );

		$this->scanOk( $count->id, array( 'code' => 'SIA-CNT-PAGE-A' ) );
		$html = $this->countPage( $count->id );
		$this->assertStringContainsString( 'data-count="' . (int) $count->id . '"', $html );
		$this->assertStringContainsString( 'SIA-CNT-PAGE-A', $html );
		$this->assertStringContainsString( 'SIA-CNT-PAGE-B', $html );
		$this->assertStringContainsString( '1 of 2 left', $html );
		$this->assertStringContainsString( 'id="ext-sia-code"', $html );
		$this->assertStringContainsString( 'Finish counting', $html );
		$this->assertSame( (int) $count->id, CountScreenController::bootData()['countId'] );

		wp_set_current_user( $this->adminId() );
		$this->assertStringContainsString( 'Manage counts', $this->countPage( 0 ) );
	}

	/**
	 * A blind count's page carries no stock figures, and a count the user
	 * may not see (or a bad id) falls back to the list with a notice.
	 *
	 * @return void
	 */
	public function test_count_page_blind_and_hidden_counts() {
		$a       = $this->product( 41, 'SIA-CNT-PAGE-BLIND' );
		$blind   = $this->makeCount( array( $a ), true, array( 'blind' => true ) );
		$counter = $this->user( 'ext_sia_stock_counter' );
		wp_set_current_user( $counter );

		$html = $this->countPage( $blind->id );
		$this->assertStringContainsString( 'SIA-CNT-PAGE-BLIND', $html );
		$this->assertStringNotContainsString( 'stock_quantity', $html );
		$this->assertDoesNotMatchRegularExpression( '/(?<![\w.:#-])41(?![\w.:%])/', $html, 'The page leaks the stock figure.' );

		// Approvers see the same counter view of a blind count here.
		wp_set_current_user( $this->adminId() );
		$this->assertDoesNotMatchRegularExpression( '/(?<![\w.:#-])41(?![\w.:%])/', $this->countPage( $blind->id ) );
		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/counts/' . $blind->id . '/lines' );
		$request->set_query_params( array( 'view' => 'counter' ) );
		$json = wp_json_encode( rest_do_request( $request )->get_data() );
		$this->assertStringNotContainsString( 'expected_at_count', $json );
		$this->assertStringNotContainsString( 'stock_quantity', $json );

		// Assigned to someone else: a counter can't open it.
		$other = $this->makeCount( array( $a ), true );
		$this->assertNotWPError( CountSession::assign( $other->id, $this->adminId(), array() ) );
		wp_set_current_user( $counter );
		$this->assertWPError( CountSession::visibleTo( $other->id, $counter ) );
		$this->assertWPError( CountSession::visibleTo( $blind->id, 0 ) );
		$this->assertNotWPError( CountSession::visibleTo( $blind->id, $counter ) );
		$this->assertNotWPError( CountSession::visibleTo( $other->id, $this->adminId() ) );

		foreach ( array( $other->id, 999999999 ) as $id ) {
			$html = $this->countPage( $id );
			$this->assertStringContainsString( 'notice-error', $html, 'Count ' . $id );
			$this->assertStringNotContainsString( 'id="ext-sia-code"', $html, 'Count ' . $id );
			$this->assertSame( 0, CountScreenController::bootData()['countId'] );
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Module 8: variance report.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Units, cost, retail, accuracy, groups and filters add up, and the
	 * exports carry the same lines as the screen.
	 *
	 * @return void
	 */
	public function test_variance_report_totals_lines_and_exports() {
		$cat   = $this->term( 'product_cat' );
		$child = $this->term( 'product_cat', $cat );
		$a     = $this->priced( 10, '9', array( $child ) );
		$b     = $this->priced( 6, '5', array( $cat ) );
		$v     = $this->ownStockVariation( 3, '6', array( $child ) );

		$this->costs = array(
			$a => 4.0,
			$v => 2.5,
		);
		$count       = $this->makeCount( array( $a, $b, $v ), true );
		$this->scanOk(
			$count->id,
			array(
				'product_id' => $a,
				'qty'        => 8,
				'mode'       => 'set',
			)
		);
		$this->scanOk(
			$count->id,
			array(
				'product_id' => $b,
				'qty'        => 6,
				'mode'       => 'set',
			)
		);
		$this->scanOk(
			$count->id,
			array(
				'product_id' => $v,
				'qty'        => 4,
				'mode'       => 'set',
			)
		);
		$this->applyAll( $count->id );

		$filters = VarianceReport::filters( array( 'count' => array( $count->id ) ) );
		$totals  = VarianceReport::totals( $filters );
		$this->assertSame( 3, $totals['lines'] );
		$this->assertSame( 1, $totals['exact'] );
		$this->assertEquals( -1, $totals['units'] );
		$this->assertEquals( 2, $totals['missing_units'] );
		$this->assertEquals( 1, $totals['extra_units'] );
		$this->assertEquals( -5.5, $totals['cost'], 'A: -2 x 4.00, V: +1 x 2.50.' );
		$this->assertEquals( -12, $totals['retail'], 'A: -2 x 9, V: +1 x 6.' );
		$this->assertEquals( 77.5, $totals['expected_cost'], 'B has no cost: valued at its price (6 x 5).' );
		$this->assertSame( 1, $totals['cost_gaps'] );
		$this->assertEquals( 33.33, $totals['accuracy'] );
		$this->assertEquals( 86.45, $totals['value_accuracy'], '1 - 10.50 / 77.50.' );

		$lines = VarianceReport::lines( $filters, 1, 50 );
		$this->assertSame( 3, $lines['total'] );
		$this->assertEqualsWithDelta( $totals['cost'], array_sum( wp_list_pluck( $lines['items'], 'diff_cost' ) ), 0.00001 );
		$this->assertEqualsWithDelta( $totals['retail'], array_sum( wp_list_pluck( $lines['items'], 'diff_retail' ) ), 0.00001 );
		$this->assertSame( $a, $lines['items'][0]['product_id'], 'Largest value difference first.' );
		$this->assertSame( 'Count correction', $lines['items'][0]['reason'] );

		// Categories: children included; a variation uses its parent's.
		$this->assertSame(
			3,
			VarianceReport::totals(
				VarianceReport::filters(
					array(
						'count'    => array( $count->id ),
						'category' => $cat,
					)
				)
			)['lines']
		);
		$this->assertSame(
			2,
			VarianceReport::totals(
				VarianceReport::filters(
					array(
						'count'    => array( $count->id ),
						'category' => $child,
					)
				)
			)['lines']
		);
		$groups = wp_list_pluck( VarianceReport::groups( $filters, 'category' ), 'lines', 'key' );
		$this->assertSame( 2, $groups[ $child ] );
		$this->assertSame( 1, $groups[ $cat ] );
		$this->assertSame( 3, VarianceReport::groups( $filters, 'counter' )[0]['lines'] );
		$this->assertSame(
			2,
			VarianceReport::totals(
				VarianceReport::filters(
					array(
						'count'       => array( $count->id ),
						'differences' => true,
					)
				)
			)['lines']
		);

		// Often wrong: only products with a difference.
		$ranked = VarianceReport::products( $filters );
		$this->assertSame( 2, $ranked['total'] );
		$this->assertNotContains( $b, wp_list_pluck( $ranked['items'], 'product_id' ) );

		// Values stay as they were on the day.
		$this->costs[ $a ] = 100.0;
		$product           = wc_get_product( $a );
		$product->set_regular_price( '500' );
		$product->save();
		$this->assertEquals( -5.5, VarianceReport::totals( $filters )['cost'] );

		// CSV: the same lines, adding up to the same totals.
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = wp_tempnam( 'ext-sia-variance' );
		$this->assertSame( 3, VarianceExport::csv( $filters, $file ) );
		$rows = array_map( 'str_getcsv', array_filter( explode( "\n", (string) file_get_contents( $file ) ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Test reads a temporary file.
		wp_delete_file( $file );
		$this->assertCount( 4, $rows, 'Heading and three lines.' );
		$this->assertEqualsWithDelta( $totals['cost'], array_sum( array_map( 'floatval', array_column( array_slice( $rows, 1 ), 16 ) ) ), 0.00001 );
		$this->assertEqualsWithDelta( $totals['retail'], array_sum( array_map( 'floatval', array_column( array_slice( $rows, 1 ), 17 ) ) ), 0.00001 );

		// Excel: a valid workbook with summary and lines.
		$xlsx = VarianceExport::xlsx( $filters );
		$this->assertStringStartsWith( "PK\x03\x04", $xlsx );
		if ( class_exists( 'ZipArchive' ) ) {
			$path = wp_tempnam( 'ext-sia-variance' );
			file_put_contents( $path, $xlsx ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Test writes a temporary file.
			$zip = new \ZipArchive();
			$this->assertTrue( $zip->open( $path ) );
			$sheet = (string) $zip->getFromName( 'xl/worksheets/sheet2.xml' );
			$zip->close();
			wp_delete_file( $path );
			$this->assertNotFalse( simplexml_load_string( $sheet ) );
			$this->assertSame( 5, substr_count( $sheet, '<row ' ), 'Heading, three lines, total.' );
			$this->assertStringContainsString( '<v>-5.5</v>', $sheet );
		}

		// PDF.
		$this->assertStringStartsWith( '%PDF-', VarianceExport::pdf( $filters ) );

		// Undone counts leave the report but stay in the product's history.
		$this->assertSame( 'undone', CountApplier::undo( $count->id, get_current_user_id(), true )->status );
		$this->assertSame( 0, VarianceReport::totals( $filters )['lines'] );
		$history = VarianceReport::history( $a );
		$this->assertCount( 1, $history );
		$this->assertSame( 'undone', $history[0]['count_status'] );
	}

	/**
	 * REST: totals and links for ledger viewers, nothing for counters.
	 *
	 * @return void
	 */
	public function test_variance_rest_routes() {
		$a           = $this->priced( 5, '10' );
		$this->costs = array( $a => 3.0 );
		$count       = $this->makeCount( array( $a ), true );
		$this->scanOk(
			$count->id,
			array(
				'product_id' => $a,
				'qty'        => 4,
				'mode'       => 'set',
			)
		);
		$this->applyAll( $count->id );

		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/variance' );
		$request->set_query_params( array( 'count' => array( $count->id ) ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertEquals( -3, $data['totals']['cost'] );
		$this->assertEquals( -10, $data['totals']['retail'] );
		$this->assertSame( '1', $response->get_headers()['X-WP-Total'] );
		$this->assertArrayHasKey( 'category', $data['groups'] );
		$this->assertStringNotContainsString( '&amp;', $data['exports']['csv'], 'Links in JSON are not HTML-escaped.' );
		$this->assertStringContainsString( 'count=' . $count->id, $data['exports']['csv'] );
		$this->assertStringContainsString( '_wpnonce=', $data['exports']['xlsx'] );

		$history = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/variance/products/' . $a ) );
		$this->assertCount( 1, $history->get_data() );

		wp_set_current_user( $this->user( 'ext_sia_stock_counter' ) );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/reports/variance/products' ) )->get_status() );
	}

	/**
	 * Lines applied before DB version 6 get their values from the ledger,
	 * else from the product now.
	 *
	 * @return void
	 */
	public function test_backfill_of_line_values() {
		global $wpdb;
		$a           = $this->priced( 5, '10' );
		$b           = $this->priced( 2, '7' );
		$this->costs = array(
			$a => 3.0,
			$b => 1.0,
		);
		$count       = $this->makeCount( array( $a, $b ), true );
		$this->scanOk(
			$count->id,
			array(
				'product_id' => $a,
				'qty'        => 4,
				'mode'       => 'set',
			)
		);
		$this->scanOk(
			$count->id,
			array(
				'product_id' => $b,
				'qty'        => 2,
				'mode'       => 'set',
			)
		);
		$this->applyAll( $count->id );
		$this->assertEquals( 3, $this->lineFor( $count->id, $a )->unit_cost, 'Stored when applied.' );

		$wpdb->query( $wpdb->prepare( 'UPDATE ' . CountLines::tableName() . ' SET unit_cost = NULL, unit_price = NULL WHERE count_id = %d', $count->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->costs[ $a ] = 50.0;
		$this->assertGreaterThanOrEqual( 2, CountApplier::backfillValues() );
		$this->assertEquals( 3, $this->lineFor( $count->id, $a )->unit_cost, 'From its ledger line, not today\'s cost.' );
		$this->assertEquals( 1, $this->lineFor( $count->id, $b )->unit_cost, 'No ledger line (no difference): today\'s cost.' );
		$this->assertEquals( 7, $this->lineFor( $count->id, $b )->unit_price );
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Test unit costs.
	 *
	 * @param float|null  $cost    Cost.
	 * @param \WC_Product $product Product.
	 * @return float|null
	 */
	public function filterCost( $cost, $product ) {
		return array_key_exists( $product->get_id(), $this->costs ) ? $this->costs[ $product->get_id() ] : $cost;
	}

	/**
	 * Simple product with a price.
	 *
	 * @param float  $stock Stock.
	 * @param string $price Regular price.
	 * @param int[]  $cats  Categories.
	 * @return int
	 */
	private function priced( $stock, $price, array $cats = array() ) {
		$id      = $this->product( $stock, '', $cats );
		$product = wc_get_product( $id );
		$product->set_regular_price( $price );
		$product->save();
		return $id;
	}

	/**
	 * Variation with its own stock and price; categories on the parent.
	 *
	 * @param float  $stock Stock.
	 * @param string $price Price.
	 * @param int[]  $cats  Parent categories.
	 * @return int Variation id.
	 */
	private function ownStockVariation( $stock, $price, array $cats ) {
		global $wpdb;
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'M' ) );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'SIA variance variable' );
		$parent->set_attributes( array( $attribute ) );
		$parent->set_category_ids( $cats );
		$parent->save();
		$this->products[] = $parent->get_id();

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => 'M' ) );
		$variation->set_regular_price( $price );
		$variation->set_manage_stock( true );
		$variation->set_stock_quantity( $stock );
		$variation->save();
		$this->products[] = $variation->get_id();
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $variation->get_id() ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		StockCaptureController::reset();
		return $variation->get_id();
	}

	/**
	 * Records an email instead of sending it.
	 *
	 * @param mixed $result Short-circuit value.
	 * @param array $atts   to, subject, message, headers, attachments.
	 * @return mixed
	 */
	public function captureMail( $result, $atts ) {
		$this->mails[] = $atts;
		return $result;
	}

	/**
	 * Asserts a WP_Error.
	 *
	 * @param mixed  $actual  Value.
	 * @param string $message Message.
	 * @return void
	 */
	private function assertWPError( $actual, $message = '' ) {
		$this->assertInstanceOf( \WP_Error::class, $actual, $message );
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
	 * Creates a cycle count of products, optionally opened.
	 *
	 * @param int[] $ids   Products.
	 * @param bool  $open  Open it.
	 * @param array $extra Other input.
	 * @return object
	 */
	private function makeCount( array $ids, $open = false, array $extra = array() ) {
		$row = CountSession::create(
			array_merge(
				array(
					'kind'  => 'cycle',
					'scope' => array( 'product' => $ids ),
				),
				$extra
			),
			get_current_user_id()
		);
		$this->assertNotWPError( $row );
		return $open ? CountSession::open( $row->id ) : $row;
	}

	/**
	 * Scan that must succeed; returns the counter line.
	 *
	 * @param int   $id   Count id.
	 * @param array $args Scan.
	 * @return array
	 */
	private function scanOk( $id, array $args ) {
		$result = CountSession::scan( $id, get_current_user_id(), $args );
		$this->assertNotWPError( $result );
		return $result['line'];
	}

	/**
	 * Finish, accept all, apply.
	 *
	 * @param int $id Count id.
	 * @return void
	 */
	private function applyAll( $id ) {
		CountSession::finish( $id );
		CountSession::approve( $id, get_current_user_id(), array( 'accept' => 'all' ) );
		$this->assertSame( 'applied', CountApplier::apply( $id, get_current_user_id() )->status );
	}

	/**
	 * Line of a product in a count.
	 *
	 * @param int $id         Count id.
	 * @param int $product_id Product.
	 * @return object
	 */
	private function lineFor( $id, $product_id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . CountLines::tableName() . ' WHERE count_id = %d AND product_id = %d', $id, $product_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * A sale as the ledger records it.
	 *
	 * @param int $id  Product.
	 * @param int $qty Units.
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
	 * Recount settings.
	 *
	 * @param bool  $on        Recounts on.
	 * @param float $tolerance Tolerance.
	 * @param bool  $second    Second counter.
	 * @return void
	 */
	private function recounts( $on, $tolerance = 0, $second = false ) {
		update_option(
			Configs::EXT_SETTINGS_KEY,
			array(
				'counts' => array(
					'recount_enabled'        => array( 'value' => $on ),
					'recount_tolerance'      => array( 'value' => $tolerance ),
					'recount_second_counter' => array( 'value' => $second ),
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
	 * Term.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $parent_id Parent term.
	 * @return int
	 */
	private function term( $taxonomy, $parent_id = 0 ) {
		$term          = wp_insert_term( 'SIA count ' . wp_generate_password( 6, false, false ), $taxonomy, array( 'parent' => $parent_id ) );
		$this->terms[] = array( (int) $term['term_id'], $taxonomy );
		return (int) $term['term_id'];
	}

	/**
	 * Simple product (creation lines removed).
	 *
	 * @param float|null $stock Stock, null = not tracked.
	 * @param string     $sku   SKU.
	 * @param int[]      $cats  Categories.
	 * @param int[]      $tags  Tags.
	 * @return int
	 */
	private function product( $stock, $sku = '', array $cats = array(), array $tags = array() ) {
		global $wpdb;
		$product = new \WC_Product_Simple();
		$product->set_name( 'SIA count test' );
		if ( '' !== $sku ) {
			$product->set_sku( $sku );
		}
		if ( null !== $stock ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( $stock );
		}
		if ( $cats ) {
			$product->set_category_ids( $cats );
		}
		if ( $tags ) {
			$product->set_tag_ids( $tags );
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
	 * @param int[] $cats  Categories.
	 * @return int[] Parent id, variation id.
	 */
	private function variableWithParentStock( $stock, array $cats = array() ) {
		global $wpdb;
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S' ) );
		$attribute->set_variation( true );

		$parent = new \WC_Product_Variable();
		$parent->set_name( 'SIA count variable' );
		$parent->set_attributes( array( $attribute ) );
		$parent->set_manage_stock( true );
		$parent->set_stock_quantity( $stock );
		$parent->set_category_ids( $cats );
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
				'user_login' => 'ext_sia_cnt_' . wp_generate_password( 8, false, false ),
				'user_pass'  => wp_generate_password( 24 ),
				'user_email' => 'ext_sia_cnt_' . wp_generate_password( 8, false, false ) . '@example.invalid',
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
	 * The count page as a user sees it.
	 *
	 * @param int $count_id Count id in the address, 0 for none.
	 * @return string
	 */
	private function countPage( $count_id ) {
		$_GET['count'] = (string) (int) $count_id;
		CountScreenController::reset();
		ob_start();
		CountScreenController::render();
		$html = (string) ob_get_clean();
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

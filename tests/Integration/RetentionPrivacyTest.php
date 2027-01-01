<?php
/**
 * Retention, privacy and status (M15)
 *
 * @package EXT_SIA\Tests\Integration
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Etc\Configs;
use EXT_SIA\Models\Anomalies;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PeriodTotals;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Models\ReportsSchedule;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Services\Privacy\PrivacyService;
use EXT_SIA\Services\Reports\PeriodReport;
use EXT_SIA\Services\Reports\StockAsOf;
use EXT_SIA\Services\Retention\RetentionService;
use EXT_SIA\Services\Status\StatusReport;
use EXT_SIA\Utils\DateRange;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class RetentionPrivacyTest
 *
 * Retention: a product with lines over 18 months, two of them more than
 * 12 months old ... trimmed with "keep 12 months"; every whole-month period
 * report and every month-end stock figure must be the same before and
 * after. Privacy: a user's export, and an erase that keeps the quantities.
 * Status: the WooCommerce section and Site Health tests.
 */
class RetentionPrivacyTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Posts made.
	 *
	 * @var int[]
	 */
	private $posts = array();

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
	 * Settings before.
	 *
	 * @var mixed
	 */
	private $savedSettings = null;

	/**
	 * Test start.
	 *
	 * @var string
	 */
	private $started = '';

	/**
	 * Settings saved; admin.
	 */
	protected function set_up() {
		parent::set_up();
		$this->started       = gmdate( 'Y-m-d H:i:s', time() - 1 );
		$this->savedSettings = get_option( Configs::EXT_SETTINGS_KEY, null );
		StockCaptureController::reset();
		update_option( 'woocommerce_manage_stock', 'yes' );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * Removes everything made.
	 */
	protected function tear_down() {
		global $wpdb;
		foreach ( array_reverse( $this->posts ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
			}
			$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( PeriodTotals::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( Anomalies::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ReportsSchedule::tableName() . ' WHERE created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( $this->terms as $term ) {
			wp_delete_term( $term, 'product_cat' );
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
		StockCaptureController::reset();
		parent::tear_down();
	}

	/**
	 * Whole-month reports and month-end stock are the same after trimming.
	 */
	public function test_retention_keeps_reports() {
		$term          = (int) wp_insert_term( 'SIA retention ' . wp_generate_password( 6, false ), 'product_cat' )['term_id'];
		$this->terms[] = $term;
		$p             = $this->product( 'SIA retention P', $term );
		$q             = $this->product( 'SIA retention Q', $term );

		// 18 months of lines, the first ones before any retained month.
		$start = ( new \DateTimeImmutable( 'now', wp_timezone() ) )->modify( 'first day of this month' )->modify( '-18 months' );
		$stock = array(
			$p => 0.0,
			$q => 0.0,
		);
		$types = array( 'receipt', 'sale', 'adjustment', 'count', 'refund', 'sale', 'cancel', 'manual' );
		for ( $m = 0; $m < 18; $m++ ) {
			$month = $start->modify( '+' . $m . ' months' );
			foreach ( array( $p, $q ) as $i => $id ) {
				foreach ( array( 3, 11, 26 ) as $j => $day ) {
					$type   = $types[ ( $m + $j + $i ) % count( $types ) ];
					$change = in_array( $type, array( 'sale', 'adjustment' ), true ) ? -( 1 + $j ) : ( 2 + $j + $i );
					$this->line( $id, $type, $stock[ $id ], $change, 4 + ( $m % 3 ), $month->format( 'Y-m-' ) . sprintf( '%02d', $day ) . ' 10:00:00', $m % 2 ? 2 : null );
					$stock[ $id ] += $change;
				}
			}
			// A gap the ledger never saw (stock changed outside WordPress).
			if ( 4 === $m ) {
				$stock[ $p ] += 5;
			}
		}
		update_post_meta( $p, '_stock', $stock[ $p ] );
		update_post_meta( $q, '_stock', $stock[ $q ] );
		StockCaptureController::reset();

		$months = array();
		for ( $m = 0; $m < 18; $m++ ) {
			$months[] = $start->modify( '+' . $m . ' months' );
		}
		$before = $this->snapshot( $months, $term, $p, $q );

		update_option(
			Configs::EXT_SETTINGS_KEY,
			array(
				'retention' => array(
					'retention_mode'   => 'limited',
					'retention_months' => 12,
				),
			)
		);
		$this->assertSame( 12, RetentionService::months() );
		$keep    = RetentionService::keepFrom( 12 );
		$trimmed = RetentionService::run( 100 );
		$this->assertNotEmpty( $trimmed );
		$this->assertSame( $start->format( 'Y-m' ), $trimmed[0], 'Oldest month first.' );

		global $wpdb;
		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Ledger::tableName() . ' WHERE product_id IN (%d, %d) AND created_at < %s', $p, $q, DateRange::startUtc( $keep ) ) ), 'Lines older than 12 months are gone.' ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertGreaterThan( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Ledger::tableName() . ' WHERE product_id = %d', $p ) ), 'Recent lines stay.' ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertGreaterThan( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . PeriodTotals::tableName() . ' WHERE product_id = %d', $p ) ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.

		$after = $this->snapshot( $months, $term, $p, $q );

		// Before the first kept month, a product starts where that month
		// opened (here 0), not at today's stock.
		$early = StockAsOf::at( DateRange::endUtc( $start->modify( '-1 month' )->format( 'Y-m-t' ) ), true );
		foreach ( array( $p, $q ) as $id ) {
			$this->assertEqualsWithDelta( 0, $early[ $id . '|0' ]['qty'], 0.0001, 'Stock before the history began.' );
		}

		foreach ( $before as $label => $figures ) {
			foreach ( $figures as $key => $value ) {
				$this->assertEqualsWithDelta( $value, $after[ $label ][ $key ], 0.0001, $label . ' ' . $key );
			}
		}

		// Nothing more to trim; "forever" trims nothing.
		$this->assertSame( array(), RetentionService::run( 100 ) );
		update_option( Configs::EXT_SETTINGS_KEY, array( 'retention' => array( 'retention_mode' => 'forever' ) ) );
		$this->assertSame( 0, RetentionService::months() );
		$this->assertSame( array(), RetentionService::run( 100 ) );
		$this->assertSame( '2025-05-01', RetentionService::keepFrom( 12, strtotime( '2026-05-20 12:00:00 UTC' ) ) );
	}

	/**
	 * Export lists a user's data; erase removes the person and keeps the
	 * quantities.
	 */
	public function test_privacy_export_and_erase() {
		$user          = wp_insert_user(
			array(
				'user_login'   => 'ext_sia_pv_' . wp_generate_password( 6, false ),
				'user_pass'    => wp_generate_password(),
				'user_email'   => 'sia.privacy.' . strtolower( wp_generate_password( 6, false ) ) . '@example.com',
				'display_name' => 'Zara Privacy',
				'role'         => 'shop_manager',
			)
		);
		$this->users[] = $user;
		$email         = get_userdata( $user )->user_email;
		$p             = $this->product( 'SIA privacy P', 0 );

		$line = LedgerWriter::write(
			array(
				'product_id' => $p,
				'type'       => 'adjustment',
				'source'     => 'test',
				'qty_before' => 10,
				'qty_change' => -2,
				'qty_after'  => 8,
				'user_id'    => $user,
				'note'       => 'Broken in transit, checked by Zara Privacy',
				'event_id'   => null,
			)
		);
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			PriceHistory::tableName(),
			array(
				'product_id' => $p,
				'field'      => 'regular',
				'old_value'  => '10',
				'new_value'  => '12',
				'user_id'    => $user,
				'source'     => 'test',
				'created_at' => current_time( 'mysql', true ),
			)
		);
		$wpdb->insert( // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			Anomalies::tableName(),
			array(
				'rule'        => 'large_adjustment',
				'product_id'  => $p,
				'status'      => 'reviewed',
				'reviewed_by' => $user,
				'review_note' => 'Asked ' . $email . ' to recount',
				'created_at'  => current_time( 'mysql', true ),
			)
		);
		$flag = (int) $wpdb->insert_id;
		$wpdb->insert( // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			ReportsSchedule::tableName(),
			array(
				'report'     => 'period',
				'recipients' => wp_json_encode(
					array(
						'emails' => array( $email, 'boss@example.com' ),
						'roles'  => array(),
					)
				),
				'frequency'  => 'monthly',
				'created_by' => $user,
				'created_at' => current_time( 'mysql', true ),
			)
		);
		$schedule = (int) $wpdb->insert_id;
		update_user_meta( $user, 'ext_sia_saved_views', array( array( 'name' => 'Mine' ) ) );

		$this->assertArrayHasKey( 'stock-audit-for-woocommerce', apply_filters( 'wp_privacy_personal_data_exporters', array() ) );
		$this->assertArrayHasKey( 'stock-audit-for-woocommerce', apply_filters( 'wp_privacy_personal_data_erasers', array() ) );

		$export = PrivacyService::export( $email, 1 );
		$this->assertTrue( $export['done'] );
		$groups = array_count_values( wp_list_pluck( $export['data'], 'group_id' ) );
		$this->assertSame( 1, $groups['ext-sia-stock-changes'] );
		$this->assertSame( 1, $groups['ext-sia-price-changes'] );
		$this->assertSame( 1, $groups['ext-sia-reviews'] );
		$this->assertSame( 1, $groups['ext-sia-scheduled-reports'] );
		$this->assertStringContainsString( 'Zara Privacy', wp_json_encode( $export['data'] ) );

		$result = PrivacyService::erase( $email, 1 );
		$this->assertTrue( $result['items_removed'] );
		$this->assertTrue( $result['items_retained'] );
		$this->assertTrue( $result['done'] );

		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE id = %d', $line ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertSame( '0', (string) $row->user_id );
		$this->assertSame( 'Broken in transit, checked by [removed]', $row->note );
		$this->assertEquals( array( 10, -2, 8 ), array( (float) $row->qty_before, (float) $row->qty_change, (float) $row->qty_after ), 'Quantities stay.' );
		$this->assertSame( '0', (string) $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ' . PriceHistory::tableName() . ' WHERE product_id = %d', $p ) ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$review = $wpdb->get_row( $wpdb->prepare( 'SELECT reviewed_by, review_note FROM ' . Anomalies::tableName() . ' WHERE id = %d', $flag ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertNull( $review->reviewed_by );
		$this->assertSame( 'Asked [removed] to recount', $review->review_note );
		$recipients = json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT recipients FROM ' . ReportsSchedule::tableName() . ' WHERE id = %d', $schedule ) ), true ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertSame( array( 'boss@example.com' ), $recipients['emails'] );
		$this->assertSame( '', get_user_meta( $user, 'ext_sia_saved_views', true ) );
		$this->assertSame( array(), PrivacyService::export( $email, 1 )['data'] );

		// Someone without an account: only their address on schedules.
		$this->assertFalse( PrivacyService::erase( 'nobody.' . wp_generate_password( 6, false ) . '@example.com', 1 )['items_removed'] );
		$this->assertTrue( PrivacyService::erase( 'boss@example.com', 1 )['items_removed'] );
	}

	/**
	 * WooCommerce status section and Site Health.
	 */
	public function test_status() {
		$facts = StatusReport::facts();
		foreach ( array( 'version', 'database', 'lines', 'retention', 'rebuild', 'late_jobs', 'export_dir', 'integrations' ) as $key ) {
			$this->assertArrayHasKey( $key, $facts );
		}
		$this->assertFalse( $facts['database'][3] );

		ob_start();
		do_action( 'woocommerce_system_status_report' );
		$html = ob_get_clean();
		$this->assertStringContainsString( 'id="status-stock-audit"', $html );
		$this->assertStringContainsString( 'data-export-label="Stock Audit for WooCommerce"', $html );

		$tests = apply_filters( 'site_status_tests', array( 'direct' => array() ) );
		foreach ( array( 'ext_sia_database', 'ext_sia_background', 'ext_sia_export_files' ) as $test ) {
			$this->assertArrayHasKey( $test, $tests['direct'] );
		}
		$this->assertSame( 'good', StatusReport::testDatabase()['status'] );
		$this->assertSame( 'good', StatusReport::testExportFolder()['status'] );
		$this->assertArrayHasKey( 'stock-audit-for-woocommerce', apply_filters( 'debug_information', array() ) );

		$job = as_schedule_single_action( time() - 2 * HOUR_IN_SECONDS, 'ext_sia_test_late_job', array(), 'ext_sia' );
		try {
			$this->assertGreaterThanOrEqual( 1, StatusReport::lateJobs() );
			$this->assertSame( 'recommended', StatusReport::testBackground()['status'] );
		} finally {
			as_unschedule_all_actions( 'ext_sia_test_late_job', array(), 'ext_sia' );
		}
		$this->assertNotEmpty( $job );
	}

	/**
	 * Figures for each month, each pair of months and month-end stock.
	 *
	 * @param \DateTimeImmutable[] $months Months.
	 * @param int                  $term   Category.
	 * @param int                  $p      Product.
	 * @param int                  $q      Product.
	 * @return array label => key => value.
	 */
	private function snapshot( array $months, $term, $p, $q ) {
		$out = array();
		foreach ( $months as $i => $month ) {
			$from   = $month->format( 'Y-m-01' );
			$to     = $month->format( 'Y-m-t' );
			$report = PeriodReport::run( $from, $to, array( 'category' => $term ) );
			$t      = $report['totals'];
			$out[ 'month ' . $month->format( 'Y-m' ) ] = array_intersect_key( $t, array_flip( array( 'opening', 'closing', 'sales', 'refunds', 'receipts', 'adjustments', 'counts', 'cancellations', 'other', 'unexplained', 'opening_value', 'closing_value', 'sales_value', 'receipts_value', 'unexplained_value', 'revaluation' ) ) );
			$at                                        = StockAsOf::at( DateRange::endUtc( $to ), true );
			$out[ 'stock ' . $month->format( 'Y-m' ) ] = array(
				'p'       => $at[ $p . '|0' ]['qty'],
				'q'       => $at[ $q . '|0' ]['qty'],
				'p_value' => $at[ $p . '|0' ]['value'],
			);
			if ( $i > 0 ) {
				$two                                     = PeriodReport::run( $months[ $i - 1 ]->format( 'Y-m-01' ), $to, array( 'category' => $term ) )['totals'];
				$out[ 'two ' . $month->format( 'Y-m' ) ] = array_intersect_key( $two, array_flip( array( 'opening', 'closing', 'sales', 'unexplained', 'closing_value' ) ) );
			}
		}
		return $out;
	}

	/**
	 * A ledger line.
	 *
	 * @param int        $id     Product.
	 * @param string     $type   Type.
	 * @param float      $before Before.
	 * @param float      $change Change.
	 * @param float      $cost   Cost.
	 * @param string     $local  Store date and time.
	 * @param float|null $price  Price.
	 * @return void
	 */
	private function line( $id, $type, $before, $change, $cost, $local, $price ) {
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
				'is_rebuilt' => 1,
				'created_at' => get_gmt_from_date( $local ),
			)
		);
	}

	/**
	 * Product (no ledger lines).
	 *
	 * @param string $name Name.
	 * @param int    $term Category.
	 * @return int
	 */
	private function product( $name, $term ) {
		global $wpdb;
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( '10' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 0 );
		if ( $term ) {
			$product->set_category_ids( array( $term ) );
		}
		$product->save();
		$this->posts[] = $product->get_id();
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $product->get_id() ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $product->get_id() ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		StockCaptureController::reset();
		return $product->get_id();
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

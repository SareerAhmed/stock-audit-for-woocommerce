<?php
/**
 * Exports and scheduled reports (M13)
 *
 * @package EXT_SIA\Tests\Integration
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Models\Exports;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Models\ReportsSchedule;
use EXT_SIA\Services\Export\ExportBuilder;
use EXT_SIA\Services\Export\RecipientList;
use EXT_SIA\Services\Export\ScheduledReports;
use EXT_SIA\Services\Ledger\LedgerQuery;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class ExportsTest
 *
 * Every report in every format; the ledger CSV built in steps with no row
 * limit and no line lost or repeated between steps; the PDF cap; the
 * atomic claim; REST, ownership and cleanup; scheduled reports with
 * recipients from addresses and roles, timing and failures.
 */
class ExportsTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Products made.
	 *
	 * @var int[]
	 */
	private $products = array();

	/**
	 * Users made.
	 *
	 * @var int[]
	 */
	private $users = array();

	/**
	 * Test start (UTC).
	 *
	 * @var string
	 */
	private $started = '';

	/**
	 * Mails caught.
	 *
	 * @var array
	 */
	private $mails = array();

	/**
	 * Attachments that existed when the mail was sent.
	 *
	 * @var array
	 */
	private $attached = array();

	/**
	 * Admin, mail catcher.
	 */
	protected function set_up() {
		parent::set_up();
		$this->started = gmdate( 'Y-m-d H:i:s', time() - 1 );
		StockCaptureController::reset();
		update_option( 'woocommerce_manage_stock', 'yes' );
		add_filter( 'pre_wp_mail', array( $this, 'catchMail' ), 10, 2 );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * Removes everything made.
	 */
	protected function tear_down() {
		global $wpdb;
		remove_filter( 'pre_wp_mail', array( $this, 'catchMail' ), 10 );
		remove_all_filters( 'ext_sia_export_chunk' );
		remove_all_filters( 'ext_sia_export_pdf_rows' );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Exports::tableName() . ' WHERE created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( $rows as $row ) {
			$path = ExportBuilder::path( $row );
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
			delete_option( 'ext_sia_export_cursor_' . md5( $path ) );
			\EXT_SIA\Core\Scheduler::cancel( ExportBuilder::HOOK, array( (int) $row->id ) );
			$wpdb->delete( Exports::tableName(), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . ReportsSchedule::tableName() . ' WHERE created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		ScheduledReports::maybeSchedule();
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
		StockCaptureController::reset();
		parent::tear_down();
	}

	/**
	 * Every report as CSV, Excel and PDF.
	 */
	public function test_every_report_and_format() {
		$id = $this->product( 'SIA export A', 10 );
		wc_update_product_stock( $id, 3, 'decrease' );
		$p = wc_get_product( $id );
		$p->set_regular_price( '12' );
		$p->save();

		foreach ( ExportBuilder::REPORTS as $report ) {
			foreach ( ExportBuilder::FORMATS as $format ) {
				$path = ExportBuilder::dir() . 'test-' . $report . '.' . $format;
				$rows = ExportBuilder::buildFile(
					$report,
					$format,
					array(
						'range'   => 'this_year',
						'product' => array( $id ),
					),
					$path
				);
				$head = file_get_contents( $path, false, null, 0, 4 ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
				$this->assertSame(
					array(
						'csv'  => "\xEF\xBB\xBF",
						'xlsx' => 'PK',
						'pdf'  => '%PDF',
					)[ $format ],
					substr( $head, 0, 'csv' === $format ? 3 : ( 'xlsx' === $format ? 2 : 4 ) ),
					$report . ' ' . $format
				);
				$this->assertIsInt( $rows );
				wp_delete_file( $path );
			}
		}

		// The ledger CSV holds this product's lines, newest first.
		$path = ExportBuilder::dir() . 'test-ledger.csv';
		$this->assertSame( LedgerQuery::totals( array( 'product' => array( $id ) ) )['count'], ExportBuilder::buildFile( 'ledger', 'csv', array( 'product' => array( $id ) ), $path ) );
		$lines = array_map( 'str_getcsv', file( $path, FILE_IGNORE_NEW_LINES ) );
		wp_delete_file( $path );
		$this->assertSame( "\xEF\xBB\xBFDate", $lines[0][0] );
		$this->assertContains( 'Change at cost', $lines[0] );
		$this->assertEquals( -3, $lines[1][ array_search( 'Change', $lines[0], true ) ] );

		// Price history: the price change.
		$path = ExportBuilder::dir() . 'test-ph.csv';
		$this->assertGreaterThanOrEqual( 1, ExportBuilder::buildFile( 'price_history', 'csv', array( 'product' => array( $id ) ), $path ) );
		$this->assertStringContainsString( 'Regular price', file_get_contents( $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
		$rows = array_map( 'str_getcsv', file( $path, FILE_IGNORE_NEW_LINES ) );
		wp_delete_file( $path );
		$new = array_search( 'New value', $rows[0], true );
		$this->assertSame( '12', $rows[1][ $new ], 'B12: prices are numbers a spreadsheet can add, not "$12.00".' );

		// Columns can be changed.
		add_filter(
			'ext_sia_export_columns',
			function () {
				return array(
					'id'    => 'ID',
					'extra' => 'Extra',
				);
			}
		);
		add_filter(
			'ext_sia_export_cell',
			function ( $value, $key ) {
				return 'extra' === $key ? 'x' : $value;
			},
			10,
			2
		);
		$path = ExportBuilder::dir() . 'test-cols.csv';
		ExportBuilder::buildFile( 'ledger', 'csv', array( 'product' => array( $id ) ), $path );
		$lines = array_map( 'str_getcsv', file( $path, FILE_IGNORE_NEW_LINES ) );
		wp_delete_file( $path );
		remove_all_filters( 'ext_sia_export_columns' );
		remove_all_filters( 'ext_sia_export_cell' );
		$this->assertSame( array( 'ID', 'Extra' ), array( str_replace( "\xEF\xBB\xBF", '', $lines[0][0] ), $lines[0][1] ) );
		$this->assertSame( 'x', $lines[1][1] );
	}

	/**
	 * The period export's lines add up to the report's totals: products that
	 * did not move are in it too (they hold opening and closing stock).
	 *
	 * @return void
	 */
	public function test_period_export_lines_add_up_to_totals() {
		$term  = (int) wp_insert_term( 'SIA export period ' . wp_generate_password( 6, false ), 'product_cat' )['term_id'];
		$moved = $this->product( 'SIA export moved', 10 );
		$still = $this->product( 'SIA export still', 4 );
		foreach ( array( $moved, $still ) as $id ) {
			wp_set_object_terms( $id, array( $term ), 'product_cat' );
		}
		wc_update_product_stock( $moved, 3, 'decrease' );

		$today  = current_time( 'Y-m-d' );
		$totals = \EXT_SIA\Services\Reports\PeriodReport::run( $today, $today, array( 'category' => $term ) )['totals'];
		$path   = ExportBuilder::dir() . 'test-period.csv';
		$rows   = ExportBuilder::buildFile(
			'period',
			'csv',
			array(
				'from'     => $today,
				'to'       => $today,
				'category' => $term,
			),
			$path
		);
		$lines  = array_map( 'str_getcsv', file( $path, FILE_IGNORE_NEW_LINES ) );
		wp_delete_file( $path );
		wp_delete_term( $term, 'product_cat' );

		$this->assertSame( 2, $rows, 'The product that did not move is listed.' );
		foreach ( array(
			'Opening'       => 'opening',
			'Closing'       => 'closing',
			'Closing value' => 'closing_value',
		) as $heading => $key ) {
			$col = array_search( $heading, $lines[0], true );
			$sum = 0.0;
			foreach ( array_slice( $lines, 1 ) as $line ) {
				$sum += (float) $line[ $col ];
			}
			$this->assertEqualsWithDelta( (float) $totals[ $key ], $sum, 0.0001, $heading );
		}
	}

	/**
	 * The ledger CSV is built in steps: every line once, the byte order
	 * mark once; the export is claimed one step at a time.
	 */
	public function test_ledger_csv_in_steps() {
		$this->ledgerMayNotAddUp( 'Writes hundreds of made-up ledger lines to export; stock is not changed.' );
		$id = $this->product( 'SIA export B', 0 );
		$this->bulkLines( $id, 650 );
		add_filter(
			'ext_sia_export_chunk',
			function () {
				return 200;
			}
		);

		$row = ExportBuilder::create( 'ledger', 'csv', array( 'product' => array( $id ) ), get_current_user_id() );
		$this->assertSame( 'queued', $row->status );
		$this->assertNotFalse( \EXT_SIA\Core\Scheduler::next( ExportBuilder::HOOK, array( (int) $row->id ) ) );

		$steps = 0;
		do {
			$status = ExportBuilder::step( (int) $row->id );
			++$steps;
		} while ( 'queued' === $status && $steps < 20 );
		$this->assertSame( 'done', $status );
		$this->assertSame( 4, $steps, '650 lines in steps of 200.' );

		$row  = ExportBuilder::find( (int) $row->id );
		$path = ExportBuilder::path( $row );
		$this->assertSame( 650, (int) $row->row_count );
		$text = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
		$this->assertSame( 1, substr_count( $text, "\xEF\xBB\xBF" ), 'Byte order mark once.' );
		$lines = array_map( 'str_getcsv', explode( "\n", trim( $text ) ) );
		array_shift( $lines );
		$ids = array_map( 'intval', array_column( $lines, 1 ) );
		$this->assertCount( 650, $ids );
		$this->assertCount( 650, array_unique( $ids ), 'No line repeated between steps.' );

		// Claimed: a step on a running or finished export does nothing.
		$this->assertSame( 'done', ExportBuilder::step( (int) $row->id ) );
		$this->assertSame( 650, (int) ExportBuilder::find( (int) $row->id )->row_count );
	}

	/**
	 * A PDF lists at most the cap and says so; totals still cover all.
	 */
	public function test_pdf_cap() {
		$this->ledgerMayNotAddUp( 'Writes made-up ledger lines to export; stock is not changed.' );
		$id = $this->product( 'SIA export C', 0 );
		$this->bulkLines( $id, 30 );
		add_filter(
			'ext_sia_export_pdf_rows',
			function () {
				return 10;
			}
		);
		$path = ExportBuilder::dir() . 'test-cap.pdf';
		$this->assertSame( 10, ExportBuilder::buildFile( 'ledger', 'pdf', array( 'product' => array( $id ) ), $path ) );
		$this->assertSame( '%PDF', file_get_contents( $path, false, null, 0, 4 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
		wp_delete_file( $path );

		$xlsx = ExportBuilder::dir() . 'test-cap.xlsx';
		$this->assertSame( 30, ExportBuilder::buildFile( 'ledger', 'xlsx', array( 'product' => array( $id ) ), $xlsx ), 'Excel has no cap.' );
		wp_delete_file( $xlsx );
	}

	/**
	 * REST: queue, build while waiting, ownership, download link; the
	 * folder is closed to the web; expired exports are removed.
	 */
	public function test_rest_ownership_and_cleanup() {
		$id      = $this->product( 'SIA export D', 4 );
		$request = new \WP_REST_Request( 'POST', '/ext-sia/v1/exports' );
		$request->set_body_params(
			array(
				'report'  => 'valuation',
				'format'  => 'csv',
				'filters' => array( 'zero' => true ),
			)
		);
		$created = rest_do_request( $request );
		$this->assertSame( 202, $created->get_status() );
		$this->assertSame( 'queued', $created->get_data()['status'] );
		$this->assertNull( $created->get_data()['download_url'] );

		$export = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/exports/' . $created->get_data()['id'] ) )->get_data();
		$this->assertSame( 'done', $export['status'], 'Built while the page waits.' );
		$this->assertStringContainsString( 'action=' . ExportBuilder::ACTION, $export['download_url'] );
		$this->assertStringContainsString( '_wpnonce=', $export['download_url'] );
		$this->assertStringNotContainsString( '&amp;', $export['download_url'] );
		$this->assertMatchesRegularExpression( '/^stock-valuation-\d{4}-\d{2}-\d{2}-\d+\.csv$/', $export['file_name'] );
		$this->assertContains( $export['id'], wp_list_pluck( rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/exports' ) )->get_data(), 'id' ) );

		$bad = new \WP_REST_Request( 'POST', '/ext-sia/v1/exports' );
		$bad->set_body_params(
			array(
				'report' => 'secrets',
				'format' => 'csv',
			)
		);
		$this->assertSame( 400, rest_do_request( $bad )->get_status() );

		$dir = ExportBuilder::dir();
		$this->assertFileExists( $dir . '.htaccess' );
		$this->assertStringContainsString( 'deny', strtolower( file_get_contents( $dir . '.htaccess' ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.

		// Another viewer cannot see it.
		$other = $this->user( 'customer' );
		get_userdata( $other )->add_cap( 'ext_sia_view_ledger' );
		wp_set_current_user( $other );
		$this->assertSame( 404, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/exports/' . $export['id'] ) )->get_status() );
		$this->assertFalse( ExportBuilder::canSee( ExportBuilder::find( $export['id'] ) ) );
		$this->assertSame( array(), rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/exports' ) )->get_data() );
		wp_set_current_user( $this->user( 'customer' ) );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/exports' ) )->get_status() );
		wp_set_current_user( $this->adminId() );

		// Expired: file and row removed.
		global $wpdb;
		$row  = ExportBuilder::find( $export['id'] );
		$path = ExportBuilder::path( $row );
		$this->assertFileExists( $path );
		$wpdb->update( Exports::tableName(), array( 'expires_at' => '2000-01-01 00:00:00' ), array( 'id' => $export['id'] ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertGreaterThanOrEqual( 1, ExportBuilder::cleanup() );
		$this->assertFileDoesNotExist( $path );
		$this->assertNull( ExportBuilder::find( $export['id'] ) );
		$this->assertNotSame( 0, $id );
	}

	/**
	 * Scheduled reports: validation, timing, the period covered, recipients
	 * from addresses and roles, the attachment, failures, REST.
	 */
	public function test_scheduled_reports() {
		$this->product( 'SIA export E', 6 );
		$manager = $this->user( 'shop_manager' );
		$email   = get_userdata( $manager )->user_email;

		$this->assertSame( 'ext_sia_schedule_invalid', ScheduledReports::create( array( 'report' => 'x' ), 1 )->get_error_code() );
		$this->assertSame( 'ext_sia_schedule_recipients', ScheduledReports::create( array( 'report' => 'period' ), 1 )->get_error_code() );

		$tz = get_option( 'timezone_string' );
		update_option( 'timezone_string', 'Asia/Karachi' );
		try {
			$now = strtotime( '2026-05-20 10:00:00 UTC' ); // 15:00 in Karachi.
			$this->assertSame( '2026-06-01 02:00:00', ScheduledReports::nextRun( 'monthly', $now ), '1 June 07:00 store time.' );
			$this->assertSame( '2026-05-21 02:00:00', ScheduledReports::nextRun( 'daily', $now ) );
			update_option( 'start_of_week', 1 );
			$this->assertSame( '2026-05-25 02:00:00', ScheduledReports::nextRun( 'weekly', $now ), 'Next Monday.' );
		} finally {
			update_option( 'timezone_string', $tz );
		}
		$last = ScheduledReports::range( 'monthly' );
		$this->assertSame( wp_date( 'Y-m-01', strtotime( 'first day of last month' ) ), $last['from'] );
		$this->assertSame( $last['to'], $last['date'] );
		$this->assertSame( wp_date( 'Y-m-d', time() - DAY_IN_SECONDS ), ScheduledReports::range( 'daily' )['from'] );

		$this->assertSame(
			array(
				'emails' => array( 'a@example.com', 'b@example.com' ),
				'roles'  => array( 'shop_manager' ),
			),
			RecipientList::clean(
				array(
					'emails' => "a@example.com, nope\nb@example.com;a@example.com",
					'roles'  => array( 'shop_manager', 'no_such_role' ),
				)
			)
		);
		$this->assertContains( strtolower( $email ), RecipientList::emails( array( 'roles' => array( 'shop_manager' ) ) ) );

		$row = ScheduledReports::create(
			array(
				'report'     => 'period',
				'format'     => 'xlsx',
				'frequency'  => 'monthly',
				'filters'    => array(
					'from'     => '2020-01-01',
					'category' => '',
				),
				'recipients' => array(
					'emails' => 'accountant@example.com',
					'roles'  => array( 'shop_manager' ),
				),
			),
			get_current_user_id()
		);
		$this->assertSame( ScheduledReports::nextRun( 'monthly' ), $row->next_run );
		$this->assertSame( array(), json_decode( $row->filters, true ), 'Dates come from the schedule, not the filters.' );
		$this->assertNotFalse( \EXT_SIA\Core\Scheduler::next( ScheduledReports::HOOK ) );

		$this->assertTrue( ScheduledReports::send( (int) $row->id ) );
		$this->assertCount( 1, $this->mails );
		$to = is_array( $this->mails[0]['to'] ) ? implode( ',', $this->mails[0]['to'] ) : $this->mails[0]['to'];
		$this->assertStringContainsString( 'accountant@example.com', $to );
		$this->assertStringContainsString( strtolower( $email ), strtolower( $to ) );
		$this->assertStringContainsString( 'Stock period report', $this->mails[0]['subject'] );
		$this->assertStringContainsString( $last['from'], $this->mails[0]['subject'] );
		$this->assertCount( 1, $this->attached[0] );
		$this->assertStringEndsWith( '.xlsx', $this->attached[0][0]['name'] );
		$this->assertTrue( $this->attached[0][0]['existed'] );
		$this->assertFileDoesNotExist( $this->attached[0][0]['name'], 'Removed after sending.' );
		$sent = ScheduledReports::find( (int) $row->id );
		$this->assertSame( 'sent', $sent->last_status );

		// Due: sent by the hourly check, next run moved on.
		global $wpdb;
		$wpdb->update( ReportsSchedule::tableName(), array( 'next_run' => '2000-01-01 00:00:00' ), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertGreaterThanOrEqual( 1, ScheduledReports::runDue() );
		$this->assertSame( ScheduledReports::nextRun( 'monthly' ), ScheduledReports::find( (int) $row->id )->next_run );
		$this->assertCount( 2, $this->mails );

		// A role nobody has: the send fails and says why.
		$empty = ScheduledReports::create(
			array(
				'report'     => 'valuation',
				'recipients' => array( 'roles' => array( 'ext_sia_stock_counter' ) ),
			),
			get_current_user_id()
		);
		if ( get_users( array( 'role' => 'ext_sia_stock_counter' ) ) ) {
			$this->markTestSkipped( 'The site has stock counters; this case needs none.' );
		}
		$this->assertWPErrorCode( 'ext_sia_schedule_failed', ScheduledReports::send( (int) $empty->id ) );
		$this->assertSame( 'failed', ScheduledReports::find( (int) $empty->id )->last_status );

		// REST.
		$list = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/schedules' ) );
		$this->assertSame( 200, $list->get_status() );
		$this->assertContains( (int) $row->id, wp_list_pluck( $list->get_data(), 'id' ) );
		$post = new \WP_REST_Request( 'POST', '/ext-sia/v1/schedules' );
		$post->set_body_params(
			array(
				'report'     => 'shrinkage',
				'format'     => 'pdf',
				'frequency'  => 'weekly',
				'recipients' => array( 'emails' => 'x@example.com' ),
			)
		);
		$made = rest_do_request( $post );
		$this->assertSame( 201, $made->get_status() );
		$this->assertSame( 'weekly', $made->get_data()['frequency'] );
		$this->assertSame( 200, rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/schedules/' . $made->get_data()['id'] . '/send' ) )->get_status() );
		$this->assertSame( 200, rest_do_request( new \WP_REST_Request( 'DELETE', '/ext-sia/v1/schedules/' . $made->get_data()['id'] ) )->get_status() );
		$this->assertSame( 404, rest_do_request( new \WP_REST_Request( 'DELETE', '/ext-sia/v1/schedules/' . $made->get_data()['id'] ) )->get_status() );
		$viewer = $this->user( 'customer' );
		get_userdata( $viewer )->add_cap( 'ext_sia_view_ledger' );
		wp_set_current_user( $viewer );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/schedules' ) )->get_status(), 'Schedules need ext_sia_manage_settings.' );
	}

	/**
	 * Mail catcher (records whether attachments existed at send time).
	 *
	 * @param mixed $result Result.
	 * @param array $atts   Mail.
	 * @return bool
	 */
	public function catchMail( $result, $atts ) {
		$this->mails[]    = $atts;
		$this->attached[] = array_map(
			function ( $file ) {
				return array(
					'name'    => $file,
					'existed' => file_exists( $file ),
				);
			},
			(array) ( isset( $atts['attachments'] ) ? $atts['attachments'] : array() )
		);
		return true;
	}

	/**
	 * Many ledger lines for a product, written directly.
	 *
	 * @param int $id    Product.
	 * @param int $count Lines.
	 * @return void
	 */
	private function bulkLines( $id, $count ) {
		global $wpdb;
		$table = Ledger::tableName();
		for ( $i = 0; $i < $count; $i += 100 ) {
			$values = array();
			$end    = min( $count, $i + 100 );
			for ( $j = $i; $j < $end; $j++ ) {
				$values[] = $wpdb->prepare( "(%d, 0, 'manual', 'test', %f, 1, %f, 0, %s)", $id, $j, $j + 1, gmdate( 'Y-m-d H:i:s', time() - 100000 + $j ) );
			}
			$wpdb->query( "INSERT INTO {$table} (product_id, parent_id, type, source, qty_before, qty_change, qty_after, user_id, created_at) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
	}

	/**
	 * Product with stock (creation lines removed).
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
	 * A user.
	 *
	 * @param string $role Role.
	 * @return int
	 */
	private function user( $role ) {
		$id            = wp_insert_user(
			array(
				'user_login' => 'ext_sia_ex_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'user_email' => 'ext_sia_ex_' . strtolower( wp_generate_password( 6, false ) ) . '@example.com',
				'role'       => $role,
			)
		);
		$this->users[] = $id;
		return $id;
	}

	/**
	 * Error code check.
	 *
	 * @param string $code   Code.
	 * @param mixed  $actual Value.
	 * @return void
	 */
	private function assertWPErrorCode( $code, $actual ) {
		$this->assertInstanceOf( \WP_Error::class, $actual );
		$this->assertSame( $code, $actual->get_error_code() );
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

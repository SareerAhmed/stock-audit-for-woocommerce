<?php
/**
 * Anomalies, direct database check and alerts (M11)
 *
 * @package EXT_SIA\Tests\Integration
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Etc\Configs;
use EXT_SIA\Models\Anomalies;
use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\CountScans;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Alerts\AlertDispatcher;
use EXT_SIA\Services\Alerts\WebhookChannel;
use EXT_SIA\Services\Anomalies\AnomalyEngine;
use EXT_SIA\Services\Anomalies\AnomalyRecorder;
use EXT_SIA\Services\Anomalies\DirectDbCheck;
use EXT_SIA\Services\Anomalies\Rules\OutOfHours;
use EXT_SIA\Services\Counts\CountApplier;
use EXT_SIA\Services\Counts\CountSession;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\LedgerQuery;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class AnomaliesTest
 *
 * Each rule of SPEC 7.8 fires on a seeded case, links to its evidence and
 * does not fire twice for the same case; flags are reviewed with a note;
 * alerts go out at once or as a digest, by email, Slack and webhook, and
 * only to the URLs entered. Outgoing HTTP is caught by pre_http_request:
 * nothing leaves the machine.
 */
class AnomaliesTest extends TestCase {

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
	 * Test start (UTC).
	 *
	 * @var string
	 */
	private $started = '';

	/**
	 * Settings before the test.
	 *
	 * @var mixed
	 */
	private $savedSettings = null;

	/**
	 * Mails caught.
	 *
	 * @var array
	 */
	private $mails = array();

	/**
	 * HTTP requests caught.
	 *
	 * @var array
	 */
	private $http = array();

	/**
	 * Settings, catchers, admin.
	 */
	protected function set_up() {
		parent::set_up();
		$this->started       = gmdate( 'Y-m-d H:i:s', time() - 1 );
		$this->savedSettings = get_option( Configs::EXT_SETTINGS_KEY, null );
		$this->settings( array() );
		StockCaptureController::reset();
		EventGrouper::flush();
		update_option( 'woocommerce_manage_stock', 'yes' );
		add_filter( 'pre_wp_mail', array( $this, 'catchMail' ), 10, 2 );
		add_filter( 'pre_http_request', array( $this, 'catchHttp' ), 10, 3 );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * Removes everything made.
	 */
	protected function tear_down() {
		global $wpdb;
		remove_filter( 'pre_wp_mail', array( $this, 'catchMail' ), 10 );
		remove_filter( 'pre_http_request', array( $this, 'catchHttp' ), 10 );
		foreach ( $this->orders as $order ) {
			$order->delete( true );
		}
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
			$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . Anomalies::tableName() . ' WHERE created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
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
	 * A raw SQL change to _stock is found by the next check, written as a
	 * direct database change with source "unknown", and flagged.
	 */
	public function test_direct_database_change() {
		global $wpdb;
		$id = $this->product( 10 );
		$this->assertSame( 0, DirectDbCheck::run(), 'Ledger and stock agree.' );

		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = '7' WHERE post_id = %d AND meta_key = '_stock'", $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		wp_cache_flush();

		$this->assertSame( 1, DirectDbCheck::run() );
		$line = $this->lastLine( $id );
		$this->assertSame( 'direct_db', $line->type );
		$this->assertSame( 'unknown', $line->source );
		$this->assertEquals( array( 10, -3, 7 ), array( (float) $line->qty_before, (float) $line->qty_change, (float) $line->qty_after ) );

		// Product creation in a test has no known source either: look at the direct one.
		$flags = array_values(
			array_filter(
				$this->flags( 'unknown_source', $id ),
				function ( $flag ) {
					return ! empty( AnomalyRecorder::details( $flag )['direct_db'] );
				}
			)
		);
		$this->assertCount( 1, $flags );
		$this->assertSame( 'critical', $flags[0]->severity );
		$this->assertSame( array( (int) $line->id ), AnomalyRecorder::ledgerIds( $flags[0] ) );
		$this->assertStringContainsString( 'directly in the database', AnomalyEngine::describe( $flags[0] ) );
		$this->assertSame( 0, DirectDbCheck::run(), 'Recorded once.' );
		$this->assertSame( 0, get_option( DirectDbCheck::LAST_RUN )['found'] );
	}

	/**
	 * Lines tagged with a location (Multi Locations) carry the product's total
	 * stock. The check compares live stock with the product's newest line,
	 * whatever its location: no false change from an older untagged line, and
	 * a real change on a product with only tagged lines is still found.
	 */
	public function test_direct_database_check_with_location_lines() {
		global $wpdb;
		$id = $this->product( 10 ); // Creation line: no location, ends at 10.
		\EXT_SIA\Services\Ledger\LedgerWriter::write(
			array(
				'product_id'  => $id,
				'type'        => 'sale',
				'source'      => 'test',
				'location_id' => 3,
				'qty_before'  => 10,
				'qty_change'  => -2,
				'qty_after'   => 8,
			)
		);
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = '8' WHERE post_id = %d AND meta_key = '_stock'", $id ) ); // phpcs:ignore WordPress.DB -- Test: the location plugin's own write, already in the ledger.
		wp_cache_flush();
		$this->assertSame( 0, DirectDbCheck::run(), 'Stock 8 is where the newest line ends.' );

		$wpdb->delete(
			\EXT_SIA\Models\Ledger::tableName(),
			array(
				'product_id'  => $id,
				'location_id' => null,
			)
		); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value = '5' WHERE post_id = %d AND meta_key = '_stock'", $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		wp_cache_flush();
		$this->assertSame( 1, DirectDbCheck::run(), 'Only location lines: still checked.' );
		$line = $this->lastLine( $id );
		$this->assertSame( 'direct_db', $line->type );
		$this->assertEquals( array( 8, -3, 5 ), array( (float) $line->qty_before, (float) $line->qty_change, (float) $line->qty_after ) );
	}

	/**
	 * Negative stock without backorders; not with backorders; once.
	 */
	public function test_negative_stock() {
		$a = $this->product( 1 );
		$b = $this->product( 1, 'yes' );
		wc_update_product_stock( $a, 3, 'decrease' );
		wc_update_product_stock( $b, 3, 'decrease' );
		wc_update_product_stock( $a, 1, 'decrease' );

		$flags = $this->flags( 'negative_stock', $a );
		$this->assertCount( 1, $flags, 'One open flag per product.' );
		$this->assertSame( 'critical', $flags[0]->severity );
		$this->assertCount( 0, $this->flags( 'negative_stock', $b ), 'Backorders allowed.' );
		$this->assertSame( array( (int) $this->firstLine( $a, 'qty_after < 0 AND qty_change < 0' )->id ), AnomalyRecorder::ledgerIds( $flags[0] ) );
	}

	/**
	 * An order item whose stock was reduced twice; then a sync that sets
	 * stock back to before the sale.
	 */
	public function test_double_reduction_and_sync_overwrite() {
		$this->ledgerMayNotAddUp( 'Writes a double reduction and a sync overwrite on purpose for the rules to find.' );
		$id    = $this->product( 10 );
		$order = wc_create_order();
		$order->add_product( wc_get_product( $id ), 2 );
		$order->save();
		$this->orders[] = $order;

		wc_reduce_stock_levels( $order->get_id() );
		$this->assertCount( 0, $this->flags( 'double_reduction', $id ), 'One reduction is normal.' );

		foreach ( $order->get_items() as $item ) {
			$item->delete_meta_data( '_reduced_stock' );
			$item->save();
		}
		wc_reduce_stock_levels( wc_get_order( $order->get_id() ) );

		$flags = $this->flags( 'double_reduction', $id );
		$this->assertCount( 1, $flags );
		$this->assertCount( 2, AnomalyRecorder::ledgerIds( $flags[0] ), 'Both sale lines.' );
		$this->assertSame( 4.0, (float) AnomalyRecorder::details( $flags[0] )['taken'] );
		$this->assertStringContainsString( '#' . $order->get_id(), AnomalyEngine::describe( $flags[0] ) );

		// A sync puts the stock back to 8, what it was before the last sale.
		$sale = $this->lastLine( $id );
		$this->assertEquals( 8, $sale->qty_before );
		$sync  = $this->line( $id, 'api', 2, 6, array( 'source' => 'rest_api' ) );
		$flags = $this->flags( 'sync_overwrite', $id );
		$this->assertCount( 1, $flags );
		$this->assertSame( array( (int) $sale->id, $sync ), AnomalyRecorder::ledgerIds( $flags[0] ) );

		// Too late, or to another quantity: no flag.
		$other = $this->product( 10 );
		$this->line( $other, 'sale', -1, 10, array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() - 600 ) ) );
		$this->line( $other, 'api', 1, 9 );
		$this->assertCount( 0, $this->flags( 'sync_overwrite', $other ) );
	}

	/**
	 * Large, repeated and out-of-hours adjustments; unknown source.
	 */
	public function test_adjustment_rules() {
		$this->ledgerMayNotAddUp( 'Writes made-up ledger lines (dates, sizes) for the rules to judge; stock is not changed.' );
		$this->settings(
			array(
				'alerts' => array(
					'large_adjustment_qty'   => 5,
					'large_adjustment_value' => 100,
					'repeated_adjust_count'  => 3,
					'repeated_adjust_hours'  => 24,
					'business_days'          => array( '1', '2', '3', '4', '5' ),
					'business_hours_from'    => '09:00',
					'business_hours_to'      => '18:00',
				),
			)
		);
		$staff = $this->user( 'shop_manager' );
		// The product's initial stock line is written at the real time of the
		// run; made with no signed-in user it is not a staff change, so the
		// out-of-hours checks below do not depend on when the suite runs.
		wp_set_current_user( 0 );
		$id = $this->product( 100 );
		wp_set_current_user( $this->adminId() );
		$in = get_gmt_from_date( '2026-03-09 10:00:00' ); // Monday.

		$this->line(
			$id,
			'adjustment',
			-5,
			100,
			array(
				'unit_cost'  => 4,
				'user_id'    => $staff,
				'created_at' => $in,
			)
		);
		$this->assertCount( 0, $this->flags( 'large_adjustment', $id ), '5 is not above 5; 20 not above 100.' );
		$big = $this->line(
			$id,
			'adjustment',
			-6,
			95,
			array(
				'unit_cost'  => 4,
				'user_id'    => $staff,
				'created_at' => $in,
			)
		);
		$this->assertSame( array( $big ), AnomalyRecorder::ledgerIds( $this->flags( 'large_adjustment', $id )[0] ) );
		$this->line(
			$id,
			'manual',
			-1,
			89,
			array(
				'unit_cost'  => 200,
				'user_id'    => $staff,
				'created_at' => $in,
			)
		);
		$this->assertCount( 2, $this->flags( 'large_adjustment', $id ), 'Value 200 is above 100.' );

		$fresh = $this->product( 0 );
		global $wpdb;
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $fresh ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->line(
			$fresh,
			'manual',
			500,
			0,
			array(
				'user_id'    => $staff,
				'created_at' => $in,
			)
		);
		$this->assertCount( 0, $this->flags( 'large_adjustment', $fresh ), 'Initial stock of a new product is not an adjustment.' );

		$repeated = $this->flags( 'repeated_adjustment', $id );
		$this->assertCount( 1, $repeated, 'Third adjustment by the same user in 24 hours.' );
		$this->assertCount( 3, AnomalyRecorder::ledgerIds( $repeated[0] ) );
		$this->line(
			$id,
			'adjustment',
			-1,
			88,
			array(
				'user_id'    => $staff,
				'created_at' => $in,
			)
		);
		$this->assertCount( 1, $this->flags( 'repeated_adjustment', $id ), 'Not again while open in the window.' );
		$this->assertCount( 0, $this->flags( 'out_of_hours', $id ), 'Monday 10:00.' );

		$night = $this->line(
			$id,
			'adjustment',
			-1,
			87,
			array(
				'user_id'    => $staff,
				'created_at' => get_gmt_from_date( '2026-03-08 03:00:00' ),
			)
		); // Sunday.
		$this->assertSame( array( $night ), AnomalyRecorder::ledgerIds( $this->flags( 'out_of_hours', $id )[0] ) );
		$this->line( $id, 'sale', -1, 86, array( 'created_at' => get_gmt_from_date( '2026-03-08 03:00:00' ) ) );
		$this->assertCount( 1, $this->flags( 'out_of_hours', $id ), 'Customer orders at night are normal.' );

		$tz = wp_timezone();
		$this->assertTrue( OutOfHours::inHours( new \DateTimeImmutable( '2026-03-10 17:59', $tz ) ) );
		$this->assertFalse( OutOfHours::inHours( new \DateTimeImmutable( '2026-03-10 18:00', $tz ) ) );
		$this->settings(
			array(
				'alerts' => array(
					'business_days'       => array( '1', '2', '3', '4', '5' ),
					'business_hours_from' => '22:00',
					'business_hours_to'   => '06:00',
				),
			)
		);
		$this->assertTrue( OutOfHours::inHours( new \DateTimeImmutable( '2026-03-10 23:00', $tz ) ), 'Night shift, Tuesday evening.' );
		$this->assertTrue( OutOfHours::inHours( new \DateTimeImmutable( '2026-03-11 05:00', $tz ) ), 'Tuesday night shift, early Wednesday.' );
		$this->assertTrue( OutOfHours::inHours( new \DateTimeImmutable( '2026-03-14 05:00', $tz ) ), 'Saturday 05:00 is still Friday\'s night shift.' );
		$this->assertFalse( OutOfHours::inHours( new \DateTimeImmutable( '2026-03-15 05:00', $tz ) ), 'Sunday 05:00 would be Saturday\'s shift: not a business day.' );

		$unknown = $this->line( $id, 'plugin', -2, 86, array( 'source' => 'unknown' ) );
		$flags   = $this->flags( 'unknown_source', $id );
		$last    = end( $flags );
		$this->assertSame( 'warning', $last->severity, 'Newest: the plugin change (the first is the test product creation).' );
		$this->assertSame( array( $unknown ), AnomalyRecorder::ledgerIds( $last ) );

		// Evidence opens in the ledger.
		$this->assertSame( 3, LedgerQuery::totals( array( 'line' => AnomalyRecorder::ledgerIds( $repeated[0] ) ) )['count'] );
	}

	/**
	 * A count off by more than the set value raises a flag when applied.
	 */
	public function test_count_variance_alert() {
		$this->settings(
			array(
				'counts' => array(
					'variance_alert_value' => 10,
					'recount_enabled'      => false,
				),
			)
		);
		add_filter( 'ext_sia_unit_cost', array( $this, 'costFive' ), 10, 2 );
		try {
			$small = $this->countAndApply( 10, 9 );
			$this->assertCount( 0, $this->flags( 'count_variance', null ), '5 at cost is within 10.' );
			$big = $this->countAndApply( 10, 7 );
		} finally {
			remove_filter( 'ext_sia_unit_cost', array( $this, 'costFive' ), 10 );
		}
		$flags = $this->flags( 'count_variance', null );
		$this->assertCount( 1, $flags );
		$details = AnomalyRecorder::details( $flags[0] );
		$this->assertSame( (int) $big->id, $details['count_id'] );
		$this->assertEquals( 15, $details['cost_abs'] );
		$this->assertCount( 1, AnomalyRecorder::ledgerIds( $flags[0] ) );
		$this->assertSame( 'count', LedgerQuery::page( array( 'line' => AnomalyRecorder::ledgerIds( $flags[0] ) ) )['lines'][0]->type );
		$this->assertNotSame( $small->id, $big->id );
	}

	/**
	 * Alerts at once: email, Slack and signed webhook, sent once, and only
	 * to the URLs entered.
	 */
	public function test_immediate_alerts() {
		$this->settings(
			array(
				'alerts' => array(
					'alert_frequency'   => 'immediate',
					'alert_emails'      => "stock@example.com\nnot-an-email\nboss@example.com",
					'slack_webhook_url' => 'https://hooks.slack.example/services/T/B/X',
					'webhook_url'       => 'https://erp.example/sia',
				),
			)
		);
		$id = $this->product( 1 );
		wc_update_product_stock( $id, 2, 'decrease' );
		$this->assertCount( 1, $this->flags( 'negative_stock', $id ) );

		$this->assertGreaterThanOrEqual( 1, AlertDispatcher::send(), 'Product creation in a test is flagged too (no known source).' );
		$this->assertCount( 1, $this->mails );
		$this->assertSame( array( 'stock@example.com', 'boss@example.com' ), array_map( 'trim', explode( ',', is_array( $this->mails[0]['to'] ) ? implode( ',', $this->mails[0]['to'] ) : $this->mails[0]['to'] ) ) );
		$this->assertStringContainsString( 'Negative stock without backorders', $this->mails[0]['message'] );

		$this->assertSame( array( 'https://hooks.slack.example/services/T/B/X', 'https://erp.example/sia' ), wp_list_pluck( $this->http, 'url' ), 'Only the URLs entered.' );
		$slack = json_decode( $this->http[0]['args']['body'], true );
		$this->assertStringContainsString( 'Negative stock without backorders', $slack['text'] );
		$hook = $this->http[1]['args'];
		$this->assertSame( 'sha256=' . hash_hmac( 'sha256', $hook['body'], WebhookChannel::secret() ), $hook['headers']['X-EXT-SIA-Signature'] );
		$body = json_decode( $hook['body'], true );
		$this->assertSame( 'ext_sia.alerts', $body['event'] );
		$this->assertContains( 'negative_stock', wp_list_pluck( $body['alerts'], 'rule' ) );

		$this->assertSame( 0, AlertDispatcher::send(), 'Each flag is sent once.' );
		$this->assertNotNull( $this->flags( 'negative_stock', $id )[0]->alerted_at );
	}

	/**
	 * Digest: nothing at once; all unsent flags in one message; no calls
	 * when no URL is entered.
	 */
	public function test_digest_and_no_urls() {
		$this->settings( array( 'alerts' => array( 'alert_frequency' => 'weekly' ) ) );
		$this->assertSame( 'weekly', AlertDispatcher::frequency() );
		$a = $this->product( 0 );
		$b = $this->product( 0 );
		wc_update_product_stock( $a, 1, 'decrease' );
		wc_update_product_stock( $b, 1, 'decrease' );
		AlertDispatcher::onFlag();
		$this->assertCount( 0, $this->mails, 'Nothing at once.' );

		$this->assertGreaterThanOrEqual( 2, AlertDispatcher::digest() );
		$this->assertCount( 1, $this->mails, 'One digest.' );
		$this->assertStringContainsString( 'since the last digest', $this->mails[0]['message'] );
		$this->assertSame( get_option( 'admin_email' ), $this->mails[0]['to'] );
		$this->assertCount( 0, $this->http, 'No URL entered, no outbound call.' );

		AlertDispatcher::maybeSchedule();
		$this->assertNotFalse( \EXT_SIA\Core\Scheduler::next( AlertDispatcher::HOOK_DIGEST ) );
		$this->settings( array( 'alerts' => array( 'alert_frequency' => 'immediate' ) ) );
		AlertDispatcher::maybeSchedule();
		$this->assertFalse( (bool) \EXT_SIA\Core\Scheduler::next( AlertDispatcher::HOOK_DIGEST ) );
	}

	/**
	 * REST list, review with a note, permissions, database check route.
	 */
	public function test_rest() {
		$id = $this->product( 0 );
		wc_update_product_stock( $id, 1, 'decrease' );
		$flag = $this->flags( 'negative_stock', $id )[0];

		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/anomalies' );
		$request->set_query_params(
			array(
				'product' => $id,
				'rule'    => 'negative_stock',
			)
		);
		$data = rest_do_request( $request )->get_data();
		$this->assertSame( (int) $flag->id, $data['items'][0]['id'] );
		$this->assertSame( 'Negative stock without backorders', $data['items'][0]['title'] );
		$this->assertStringContainsString( 'line=', $data['items'][0]['ledger_url'] );
		$this->assertArrayHasKey( 'webhook_secret', $data );
		$this->assertGreaterThanOrEqual( 1, $data['open']['negative_stock'] );

		$review = new \WP_REST_Request( 'POST', '/ext-sia/v1/anomalies/' . $flag->id . '/review' );
		$this->assertSame( 400, rest_do_request( $review )->get_status(), 'A note is required.' );
		$review->set_param( 'note', '  ' );
		$this->assertSame( 400, rest_do_request( $review )->get_status() );
		$review->set_param( 'note', 'Shelf recount done; supplier short-shipped.' );
		$reviewed = rest_do_request( $review )->get_data();
		$this->assertSame( 'reviewed', $reviewed['status'] );
		$this->assertSame( 'Shelf recount done; supplier short-shipped.', $reviewed['review_note'] );
		$this->assertNotNull( $reviewed['reviewed_by'] );

		wc_update_product_stock( $id, 1, 'decrease' );
		$this->assertCount( 1, $this->flags( 'negative_stock', $id ), 'A reviewed flag does not block a new one.' );

		$this->assertSame( 200, rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/tools/check-db' ) )->get_status() );

		$counter = $this->user( 'ext_sia_stock_counter' );
		wp_set_current_user( $counter );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/anomalies' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'POST', '/ext-sia/v1/tools/check-db' ) )->get_status() );
		$viewer = $this->user( 'customer' );
		get_userdata( $viewer )->add_cap( 'ext_sia_view_ledger' );
		wp_set_current_user( $viewer );
		$list = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/anomalies' ) );
		$this->assertSame( 200, $list->get_status() );
		$this->assertArrayNotHasKey( 'webhook_secret', $list->get_data(), 'Only for people who manage settings.' );
		$this->assertSame( 403, rest_do_request( $review )->get_status(), 'Reviewing needs ext_sia_approve.' );
	}

	/**
	 * Rebuilt history lines are not checked.
	 */
	public function test_rebuilt_lines_are_ignored() {
		$this->ledgerMayNotAddUp( 'Writes made-up rebuilt lines; stock is not changed.' );
		$id = $this->product( 0 );
		$this->line( $id, 'sale', -5, 0, array( 'is_rebuilt' => 1 ) );
		$this->assertCount( 0, $this->flags( 'negative_stock', $id ) );
	}

	/**
	 * Mail catcher.
	 *
	 * @param mixed $result Result.
	 * @param array $atts   Mail.
	 * @return bool
	 */
	public function catchMail( $result, $atts ) {
		$this->mails[] = $atts;
		return true;
	}

	/**
	 * HTTP catcher: answers 200 without sending anything.
	 *
	 * @param mixed  $pre  Pre.
	 * @param array  $args Args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function catchHttp( $pre, $args, $url ) {
		$this->http[] = array(
			'url'  => $url,
			'args' => $args,
		);
		return array(
			'headers'  => array(),
			'body'     => 'ok',
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
		);
	}

	/**
	 * Cost 5 for the count test products.
	 *
	 * @param mixed       $cost    Cost.
	 * @param \WC_Product $product Product.
	 * @return mixed
	 */
	public function costFive( $cost, $product ) {
		return in_array( $product->get_id(), $this->products, true ) ? 5.0 : $cost;
	}

	/**
	 * Counts one new product (stock $stock) as $counted and applies it.
	 *
	 * @param int $stock   Stock.
	 * @param int $counted Counted.
	 * @return object Count.
	 */
	private function countAndApply( $stock, $counted ) {
		$id    = $this->product( $stock );
		$count = CountSession::create(
			array(
				'kind'  => 'cycle',
				'scope' => array( 'product' => array( $id ) ),
			),
			get_current_user_id()
		);
		CountSession::open( $count->id );
		CountSession::scan(
			$count->id,
			get_current_user_id(),
			array(
				'product_id' => $id,
				'qty'        => $counted,
				'mode'       => 'set',
			)
		);
		CountSession::finish( $count->id );
		CountSession::approve( $count->id, get_current_user_id(), array( 'accept' => 'all' ) );
		$applied = CountApplier::apply( $count->id, get_current_user_id() );
		$this->assertSame( 'applied', $applied->status );
		return $applied;
	}

	/**
	 * Saves plugin settings (sections merged over defaults).
	 *
	 * @param array $sections section => field => value.
	 * @return void
	 */
	private function settings( array $sections ) {
		$base = array(
			'alerts' => array(
				'business_days'       => array( '0', '1', '2', '3', '4', '5', '6' ),
				'business_hours_from' => '00:00',
				'business_hours_to'   => '23:59',
			),
		);
		foreach ( $sections as $section => $fields ) {
			$base[ $section ] = array_merge( isset( $base[ $section ] ) ? $base[ $section ] : array(), $fields );
		}
		update_option( Configs::EXT_SETTINGS_KEY, $base );
	}

	/**
	 * Flags of a rule for a product (null = any product), oldest first.
	 *
	 * @param string   $rule Rule.
	 * @param int|null $id   Product.
	 * @return object[]
	 */
	private function flags( $rule, $id ) {
		global $wpdb;
		$table = Anomalies::tableName();
		if ( null === $id ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE rule = %s AND created_at >= %s ORDER BY id", $rule, $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE rule = %s AND product_id = %d AND status = 'open' ORDER BY id", $rule, $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * A ledger line written directly (rules run on it).
	 *
	 * @param int    $id     Product.
	 * @param string $type   Type.
	 * @param float  $change Change.
	 * @param float  $before Stock before.
	 * @param array  $extra  Other columns.
	 * @return int
	 */
	private function line( $id, $type, $change, $before, array $extra = array() ) {
		return LedgerWriter::write(
			array_merge(
				array(
					'product_id' => $id,
					'type'       => $type,
					'source'     => 'test',
					'qty_before' => $before,
					'qty_change' => $change,
					'qty_after'  => $before + $change,
					'unit_price' => 10,
					'event_id'   => null,
					'created_at' => current_time( 'mysql', true ),
				),
				$extra
			)
		);
	}

	/**
	 * Simple product with stock.
	 *
	 * @param int    $stock      Stock.
	 * @param string $backorders no or yes.
	 * @return int
	 */
	private function product( $stock, $backorders = 'no' ) {
		$product = new \WC_Product_Simple();
		$product->set_name( 'SIA anomaly test' );
		$product->set_regular_price( '10' );
		$product->set_sku( 'SIA-AN-' . wp_generate_password( 8, false ) );
		$product->set_manage_stock( true );
		$product->set_backorders( $backorders );
		$product->set_stock_quantity( $stock );
		$product->save();
		$this->products[] = $product->get_id();
		StockCaptureController::reset();
		return $product->get_id();
	}

	/**
	 * Newest line of a product.
	 *
	 * @param int $id Product.
	 * @return object
	 */
	private function lastLine( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE product_id = %d ORDER BY id DESC LIMIT 1', $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * First line of a product matching a condition.
	 *
	 * @param int    $id    Product.
	 * @param string $where SQL condition (test constant).
	 * @return object
	 */
	private function firstLine( $id, $where ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . " WHERE product_id = %d AND {$where} ORDER BY id LIMIT 1", $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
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
				'user_login' => 'ext_sia_an_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'user_email' => 'ext_sia_an_' . wp_generate_password( 6, false ) . '@example.com',
				'role'       => $role,
			)
		);
		$this->users[] = $id;
		return $id;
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

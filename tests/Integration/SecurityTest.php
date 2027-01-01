<?php
/**
 * Security tests (testing phase 4, docs/SECURITY-AUDIT.md): what a Stock
 * Counter can reach by REST and by URL, count actions on counts the user
 * cannot see, spreadsheet formulas in CSV exports.
 *
 * Runs against the local site (see tests/bootstrap.php). Everything created
 * here is removed in tear_down().
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\BackendController;
use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Etc\Configs;
use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\CountScans;
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Alerts\SlackChannel;
use EXT_SIA\Services\Alerts\WebhookChannel;
use EXT_SIA\Services\Counts\CountSession;
use EXT_SIA\Services\Export\CsvWriter;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Security.
 */
class SecurityTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Routes a Stock Counter may use (method and route pattern). Everything
	 * else under ext-sia/v1 must refuse them.
	 */
	const COUNTER_ROUTES = array(
		'GET /ext-sia/v1/reasons',
		'GET /ext-sia/v1/reasons/(?P<id>\d+)',
		'GET /ext-sia/v1/products/search',
		'GET /ext-sia/v1/products/lookup',
		'GET /ext-sia/v1/counts',
		'POST /ext-sia/v1/counts',
		'GET /ext-sia/v1/counts/(?P<id>[\d]+)',
		'GET /ext-sia/v1/counts/(?P<id>[\d]+)/lines',
		'POST /ext-sia/v1/counts/(?P<id>[\d]+)/scans',
		'POST /ext-sia/v1/counts/(?P<id>[\d]+)/lines/(?P<line>[\d]+)',
		'POST /ext-sia/v1/counts/(?P<id>[\d]+)/open',
		'POST /ext-sia/v1/counts/(?P<id>[\d]+)/pause',
		'POST /ext-sia/v1/counts/(?P<id>[\d]+)/resume',
		'POST /ext-sia/v1/counts/(?P<id>[\d]+)/finish',
		'GET /ext-sia/v1/locations',
	);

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
		wp_set_current_user( $this->adminId() );
		foreach ( $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Counts::tableName() . ' WHERE created_at >= %s', $this->started ) ) as $id ) { // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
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

	/**
	 * A Stock Counter is refused by every plugin route except the count
	 * screen's own (ledger, adjustments, reports, settings, exports, tools).
	 * Each route is called with valid-looking arguments, so the refusal comes
	 * from the permission check and not from argument validation.
	 *
	 * @return void
	 */
	public function test_counter_is_refused_every_route_outside_counting() {
		$counter = $this->user( Capabilities::COUNTER_ROLE );
		$checked = 0;
		foreach ( rest_get_server()->get_routes( 'ext-sia/v1' ) as $route => $handlers ) {
			if ( '/ext-sia/v1' === $route ) {
				continue;
			}
			foreach ( $handlers as $handler ) {
				foreach ( array_keys( $handler['methods'] ) as $method ) {
					$key = $method . ' ' . $route;
					$this->assertIsCallable( $handler['permission_callback'], $key . ' has a permission check.' );

					wp_set_current_user( $counter );
					$request = new \WP_REST_Request( $method, preg_replace( '/\(\?P<[a-z_]+>[^)]+\)/', '1', $route ) );
					$allowed = call_user_func( $handler['permission_callback'], $request );
					if ( in_array( $key, self::COUNTER_ROUTES, true ) ) {
						$this->assertTrue( $allowed, $key . ' is part of counting.' );
					} else {
						$this->assertWPError( $allowed, $key . ' must refuse a Stock Counter.' );
						$this->assertSame( 403, $allowed->get_error_data()['status'], $key );
					}

					wp_set_current_user( 0 );
					$this->assertWPError( call_user_func( $handler['permission_callback'], $request ), $key . ' must refuse a visitor.' );
					++$checked;
				}
			}
		}
		$this->assertGreaterThan( 50, $checked );
	}

	/**
	 * A Stock Counter has none of the capabilities of the plugin's admin
	 * screens, so WordPress refuses the pages by URL.
	 *
	 * @return void
	 */
	public function test_counter_cannot_open_admin_screens() {
		$counter = $this->user( Capabilities::COUNTER_ROLE );
		foreach ( array( Capabilities::VIEW_LEDGER, Capabilities::ADJUST_STOCK, Capabilities::APPROVE, Capabilities::MANAGE_SETTINGS, 'manage_woocommerce', 'edit_products' ) as $cap ) {
			$this->assertFalse( user_can( $counter, $cap ), $cap );
		}
		$this->assertTrue( user_can( $counter, Capabilities::COUNT_STOCK ) );

		$pages = BackendController::pages();
		$this->assertNotEmpty( $pages );
		foreach ( $pages as $slug => $page ) {
			$this->assertFalse( user_can( $counter, $page['capability'] ), $slug . ' must be closed to a Stock Counter.' );
		}
	}

	/**
	 * WooCommerce keeps users without `edit_posts` or `manage_woocommerce` out
	 * of wp-admin; the Stock Counter role is let in (to its count screen),
	 * other such users are not. Logging in on My account sends a counter to
	 * the count screen.
	 *
	 * @return void
	 */
	public function test_counter_may_enter_wp_admin() {
		$counter  = $this->user( Capabilities::COUNTER_ROLE );
		$customer = $this->user( 'customer' );
		$screen   = admin_url( 'admin.php?page=' . \EXT_SIA\Controllers\CountScreenController::SLUG );

		wp_set_current_user( $counter );
		$this->assertFalse( apply_filters( 'woocommerce_prevent_admin_access', true ), 'A Stock Counter reaches wp-admin.' );
		$this->assertSame( $screen, apply_filters( 'woocommerce_login_redirect', wc_get_page_permalink( 'myaccount' ), get_userdata( $counter ) ) );

		wp_set_current_user( $customer );
		$this->assertTrue( apply_filters( 'woocommerce_prevent_admin_access', true ), 'A customer is still kept out.' );
		$this->assertSame( 'https://example.test/', apply_filters( 'woocommerce_login_redirect', 'https://example.test/', get_userdata( $customer ) ) );

		wp_set_current_user( $this->adminId() );
	}

	/**
	 * A counter cannot open, pause, resume or finish a count they cannot see
	 * (another person's draft, or lines assigned only to someone else).
	 *
	 * @return void
	 */
	public function test_counter_cannot_change_counts_they_cannot_see() {
		$this->recountsOff();
		$counter = $this->user( Capabilities::COUNTER_ROLE );
		$other   = $this->user( Capabilities::COUNTER_ROLE );
		$a       = $this->product( 5 );

		$draft = CountSession::create(
			array(
				'kind'  => 'cycle',
				'scope' => array( 'product' => array( $a ) ),
			),
			get_current_user_id()
		);
		$this->assertNotWPError( $draft );

		$theirs = CountSession::open(
			CountSession::create(
				array(
					'kind'  => 'cycle',
					'scope' => array( 'product' => array( $a ) ),
				),
				get_current_user_id()
			)->id
		);
		$this->assertNotWPError( CountSession::assign( (int) $theirs->id, $other, array() ) );

		wp_set_current_user( $counter );
		$this->assertSame( 404, $this->post( $draft->id, 'open' )->get_status(), 'Another person\'s draft.' );
		foreach ( array( 'pause', 'finish' ) as $action ) {
			$this->assertSame( 404, $this->post( $theirs->id, $action )->get_status(), $action . ' on a count assigned to someone else.' );
		}
		wp_set_current_user( $this->adminId() );
		$this->assertSame( 'draft', CountSession::find( $draft->id )->status );
		$this->assertSame( 'open', CountSession::find( $theirs->id )->status );

		// Paused by the approver: still not theirs to resume.
		$this->assertNotWPError( CountSession::pause( (int) $theirs->id ) );
		wp_set_current_user( $counter );
		$this->assertSame( 404, $this->post( $theirs->id, 'resume' )->get_status() );

		// The count that is theirs still works.
		wp_set_current_user( $other );
		$this->assertSame( 200, $this->post( $theirs->id, 'resume' )->get_status() );
		$this->assertSame( 200, $this->post( $theirs->id, 'finish' )->get_status() );

		// And their own draft.
		wp_set_current_user( $counter );
		$own = rest_do_request(
			$this->request(
				'POST',
				'/ext-sia/v1/counts',
				array(
					'kind'  => 'cycle',
					'scope' => array( 'product' => array( $a ) ),
				)
			)
		);
		$this->assertSame( 201, $own->get_status() );
		$this->assertSame( 200, $this->post( $own->get_data()['id'], 'open' )->get_status() );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * A user who may only count cannot read stock by making a count of their
	 * own that is not blind: counts they create are always blind (product
	 * search hides stock from them for the same reason, SPEC 7.3).
	 *
	 * @return void
	 */
	public function test_counter_cannot_read_stock_through_own_count() {
		$this->recountsOff();
		$counter = $this->user( Capabilities::COUNTER_ROLE );
		$a       = $this->product( 17 );

		wp_set_current_user( $counter );
		$created = rest_do_request(
			$this->request(
				'POST',
				'/ext-sia/v1/counts',
				array(
					'kind'  => 'cycle',
					'scope' => array( 'product' => array( $a ) ),
					'blind' => false,
					'open'  => true,
				)
			)
		);
		$this->assertSame( 201, $created->get_status() );
		$this->assertTrue( $created->get_data()['blind'], 'Counts made by count-only users are blind.' );
		$id = $created->get_data()['id'];
		if ( 'draft' === $created->get_data()['status'] ) {
			$this->assertSame( 200, $this->post( $id, 'open' )->get_status() );
		}
		$lines = rest_do_request( $this->request( 'GET', '/ext-sia/v1/counts/' . $id . '/lines' ) );
		$this->assertSame( 200, $lines->get_status() );
		$this->assertNotEmpty( $lines->get_data() );
		foreach ( $lines->get_data() as $line ) {
			$this->assertArrayNotHasKey( 'stock_quantity', $line );
			$this->assertArrayNotHasKey( 'expected_at_count', $line );
			$this->assertArrayNotHasKey( 'difference', $line );
		}
		// The stock figure is nowhere in the answer: no value is 17, and no text holds
		// it. Ids are numbers, so an id such as 9175 is not mistaken for the stock.
		$shown = $lines->get_data();
		array_walk_recursive(
			$shown,
			function ( $value, $key ) {
				if ( is_numeric( $value ) ) {
					$this->assertNotEquals( 17, (float) $value, 'Stock figure in "' . $key . '".' );
				} elseif ( is_string( $value ) ) {
					$this->assertDoesNotMatchRegularExpression( '/(?<![0-9])17(?![0-9])/', $value, 'Stock figure in "' . $key . '".' );
				}
			}
		);

		// A manager still chooses.
		wp_set_current_user( $this->adminId() );
		$open = rest_do_request(
			$this->request(
				'POST',
				'/ext-sia/v1/counts',
				array(
					'kind'  => 'cycle',
					'scope' => array( 'product' => array( $a ) ),
					'blind' => false,
				)
			)
		);
		$this->assertFalse( $open->get_data()['blind'] );
	}

	/**
	 * Slack and webhook alerts go only through wp_safe_remote_post(), which
	 * refuses loopback, private and link-local addresses.
	 *
	 * @return void
	 */
	public function test_alert_webhooks_refuse_internal_addresses() {
		$seen    = array();
		$capture = function ( $pre, $args, $url ) use ( &$seen ) {
			$seen[] = array( $url, ! empty( $args['reject_unsafe_urls'] ) );
			return $pre;
		};
		add_filter( 'pre_http_request', $capture, 10, 3 );
		$alert = array(
			'title'      => 'Test',
			'product'    => '',
			'text'       => 'Test',
			'review_url' => admin_url(),
		);
		foreach ( array( 'http://127.0.0.1/hook', 'http://10.0.0.5/hook', 'http://169.254.169.254/latest/meta-data/', 'http://localhost/hook' ) as $url ) {
			$this->assertFalse( WebhookChannel::send( $url, array( $alert ), false ), $url );
			$this->assertFalse( SlackChannel::send( $url, array( $alert ), false ), $url );
		}
		remove_filter( 'pre_http_request', $capture, 10 );
		$this->assertCount( 8, $seen );
		foreach ( $seen as $call ) {
			$this->assertTrue( $call[1], $call[0] . ' is sent with reject_unsafe_urls.' );
		}
	}

	/**
	 * Text that a spreadsheet would run as a formula is written as text.
	 *
	 * @return void
	 */
	public function test_csv_cells_that_start_a_formula_are_text() {
		foreach ( array( '=HYPERLINK("http://x","y")', '+1+1', '-2+3', '@SUM(A1)', "\tTab", "\rReturn" ) as $value ) {
			$this->assertSame( "'" . $value, CsvWriter::cell( $value ), $value );
		}
		$this->assertSame( 'Plain name', CsvWriter::cell( 'Plain name' ) );
		$this->assertSame( '-2', CsvWriter::cell( -2 ), 'Numbers stay numbers.' );
		$this->assertSame( '1.5', CsvWriter::cell( 1.5 ) );

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$file = wp_tempnam( 'ext-sia-csv' );
		$csv  = new CsvWriter( $file );
		$csv->row( array( '=1+1', 'ok', 3 ) );
		$csv->close();
		$text = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the test's own temporary file.
		wp_delete_file( $file );
		$this->assertStringContainsString( "'=1+1,ok,3", $text );
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * POST to a count action.
	 *
	 * @param int    $id     Count.
	 * @param string $action Action.
	 * @return \WP_REST_Response
	 */
	private function post( $id, $action ) {
		return rest_do_request( $this->request( 'POST', '/ext-sia/v1/counts/' . (int) $id . '/' . $action ) );
	}

	/**
	 * REST request with a JSON body.
	 *
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param array  $body   Body.
	 * @return \WP_REST_Request
	 */
	private function request( $method, $route, array $body = array() ) {
		$request = new \WP_REST_Request( $method, $route );
		if ( $body ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $body ) );
		}
		return $request;
	}

	/**
	 * Recounts off, so finishing goes straight to approval.
	 *
	 * @return void
	 */
	private function recountsOff() {
		update_option(
			Configs::EXT_SETTINGS_KEY,
			array(
				'counts' => array(
					'recount_enabled' => array( 'value' => false ),
				),
			)
		);
	}

	/**
	 * Fails on a WP_Error.
	 *
	 * @param mixed $value Value.
	 * @return void
	 */
	private function assertNotWPError( $value ) {
		$this->assertFalse( is_wp_error( $value ), is_wp_error( $value ) ? $value->get_error_message() : '' );
	}

	/**
	 * Fails unless a WP_Error.
	 *
	 * @param mixed  $value   Value.
	 * @param string $message Message.
	 * @return void
	 */
	private function assertWPError( $value, $message = '' ) {
		$this->assertTrue( is_wp_error( $value ), $message );
	}

	/**
	 * Simple product with managed stock (creation lines removed).
	 *
	 * @param float $stock Stock.
	 * @return int
	 */
	private function product( $stock ) {
		global $wpdb;
		$product = new \WC_Product_Simple();
		$product->set_name( 'SIA security test' );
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
	 * New user.
	 *
	 * @param string $role Role.
	 * @return int
	 */
	private function user( $role ) {
		$id            = wp_insert_user(
			array(
				'user_login' => 'ext_sia_sec_' . wp_generate_password( 8, false, false ),
				'user_pass'  => wp_generate_password( 24 ),
				'user_email' => 'ext_sia_sec_' . wp_generate_password( 8, false, false ) . '@example.invalid',
				'role'       => $role,
			)
		);
		$this->users[] = (int) $id;
		return (int) $id;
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

<?php
/**
 * Module 2 tests: ledger writer and source detection (SPEC 7.1).
 *
 * Runs against the local site (see tests/bootstrap.php). Every product, order
 * and ledger line created here is removed in tear_down().
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Ledger\Correction;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * One test per SPEC 7.1 source, plus balance, grouping, settings and corrections.
 */
class StockCaptureTest extends TestCase {

	use VerifiesLedger;

	/**
	 * UTC time the test started (price history cleanup).
	 *
	 * @var string
	 */
	private $started = '';

	/**
	 * Product ids to delete.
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
	 * Files and folders to delete.
	 *
	 * @var string[]
	 */
	private $paths = array();

	/**
	 * Event ids created by tests.
	 *
	 * @var int[]
	 */
	private $events = array();

	/**
	 * Fresh request state; no e-mails.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		$this->started = current_time( 'mysql', true );
		StockCaptureController::reset();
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
		$event_ids = array();
		foreach ( $this->products as $id ) {
			$event_ids = array_merge( $event_ids, $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT event_id FROM ' . Ledger::tableName() . ' WHERE product_id = %d AND event_id IS NOT NULL', $id ) ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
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
		}
		// Price history of products (and their variations) deleted above, written during this test.
		$wpdb->query( $wpdb->prepare( 'DELETE h FROM ' . PriceHistory::tableName() . " h LEFT JOIN {$wpdb->posts} p ON p.ID = h.product_id WHERE p.ID IS NULL AND h.created_at >= %s", $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( array_unique( array_merge( $event_ids, $this->events ) ) as $event_id ) {
			$wpdb->delete( Events::tableName(), array( 'id' => (int) $event_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( array_reverse( $this->paths ) as $path ) {
			if ( is_dir( $path ) ) {
				rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
			} elseif ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
		}
		remove_filter( 'pre_wp_mail', '__return_true' );
		remove_all_filters( 'wp_doing_ajax' );
		unset( $_POST['file'], $_REQUEST['woocommerce_quick_edit'], $_REQUEST['woocommerce_quick_edit_nonce'] );
		// Event rows written during this test that no longer have any ledger line.
		$wpdb->query( $wpdb->prepare( 'DELETE e FROM ' . Events::tableName() . ' e LEFT JOIN ' . Ledger::tableName() . ' l ON l.event_id = e.id WHERE l.id IS NULL AND e.created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		parent::tear_down();
	}

	/*
	 * ------------------------------------------------------------------
	 * Orders.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Checkout: one "sale" line per order line, tagged with order and item.
	 *
	 * @return void
	 */
	public function test_sale_writes_one_line_per_order_line() {
		$a     = $this->product( 10 );
		$b     = $this->product( 5 );
		$order = $this->order( array( array( $a, 2 ), array( $b, 1 ) ) );

		$order->update_status( 'processing' );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'sale', $lines[0]->type );
		$this->assertEquals( -2, $lines[0]->qty_change );
		$this->assertEquals( 10, $lines[0]->qty_before );
		$this->assertEquals( 8, $lines[0]->qty_after );
		$this->assertEquals( $order->get_id(), $lines[0]->order_id );
		$this->assertEquals( $this->itemIdFor( $order, $a ), $lines[0]->order_item_id );
		$this->assertNull( $lines[0]->event_id, 'Order lines are grouped by order, not by event.' );
		$this->assertCount( 1, $this->lines( $b->get_id() ) );
	}

	/**
	 * Checkout performance rule: exactly one INSERT per order line, nothing else written by us.
	 *
	 * @return void
	 */
	public function test_sale_uses_one_insert_per_order_line() {
		$a     = $this->product( 10 );
		$b     = $this->product( 10 );
		$order = $this->order( array( array( $a, 1 ), array( $b, 1 ) ) );

		$writes  = array();
		$counter = function ( $sql ) use ( &$writes ) {
			if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b[^;]*ext_sia_/i', $sql ) ) {
				$writes[] = $sql;
			}
			return $sql;
		};
		add_filter( 'query', $counter );
		wc_reduce_stock_levels( $order->get_id() );
		remove_filter( 'query', $counter );

		$this->assertCount( 2, $writes );
		foreach ( $writes as $sql ) {
			$this->assertStringContainsString( Ledger::tableName(), $sql );
		}
	}

	/**
	 * Cancel after a sale: one "cancel" line returning the stock.
	 *
	 * @return void
	 */
	public function test_cancel_returns_stock_in_one_line() {
		$a     = $this->product( 10 );
		$order = $this->order( array( array( $a, 3 ) ) );
		$order->update_status( 'processing' );
		$order->update_status( 'cancelled' );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 2, $lines );
		$this->assertSame( 'cancel', $lines[1]->type );
		$this->assertSame( 'cancelled', $lines[1]->source );
		$this->assertEquals( 3, $lines[1]->qty_change );
		$this->assertEquals( 10, $lines[1]->qty_after );
		$this->assertEquals( $order->get_id(), $lines[1]->order_id );
	}

	/**
	 * Failed order after a sale: "cancel" line with source "failed".
	 *
	 * @return void
	 */
	public function test_failed_order_returns_stock() {
		$a     = $this->product( 10 );
		$order = $this->order( array( array( $a, 1 ) ) );
		$order->update_status( 'on-hold' );
		$order->update_status( 'failed' );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 2, $lines );
		$this->assertSame( 'cancel', $lines[1]->type );
		$this->assertSame( 'failed', $lines[1]->source );
	}

	/**
	 * Refund with restock: one "refund" line with the refund as reference.
	 *
	 * @return void
	 */
	public function test_refund_with_restock() {
		$a     = $this->product( 10 );
		$order = $this->order( array( array( $a, 3 ) ) );
		$order->update_status( 'processing' );
		$item_id = $this->itemIdFor( $order, $a );

		$refund = wc_create_refund(
			array(
				'order_id'      => $order->get_id(),
				'amount'        => 10,
				'line_items'    => array(
					$item_id => array(
						'qty'          => 2,
						'refund_total' => 10,
					),
				),
				'restock_items' => true,
			)
		);
		$this->assertNotInstanceOf( \WP_Error::class, $refund );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 2, $lines );
		$this->assertSame( 'refund', $lines[1]->type );
		$this->assertEquals( 2, $lines[1]->qty_change );
		$this->assertEquals( 9, $lines[1]->qty_after );
		$this->assertSame( 'refund', $lines[1]->ref_type );
		$this->assertEquals( $refund->get_id(), $lines[1]->ref_id );
		$this->assertEquals( $item_id, $lines[1]->order_item_id );
	}

	/**
	 * Admin order screen item edit: one "order_edit" line.
	 *
	 * @return void
	 */
	public function test_admin_order_item_edit() {
		if ( ! function_exists( 'wc_maybe_adjust_line_item_product_stock' ) ) {
			require_once WC_ABSPATH . 'includes/admin/wc-admin-functions.php';
		}
		$a     = $this->product( 10 );
		$order = $this->order( array( array( $a, 2 ) ) );
		$order->update_status( 'processing' );

		$item = $order->get_item( $this->itemIdFor( $order, $a ) );
		$item->set_quantity( 5 );
		$item->save();
		wc_maybe_adjust_line_item_product_stock( $item );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 2, $lines );
		$this->assertSame( 'order_edit', $lines[1]->type );
		$this->assertSame( 'order_screen', $lines[1]->source );
		$this->assertEquals( -3, $lines[1]->qty_change );
		$this->assertEquals( 5, $lines[1]->qty_after );
		$this->assertEquals( $item->get_id(), $lines[1]->order_item_id );
	}

	/*
	 * ------------------------------------------------------------------
	 * Product screens, import, API, CLI, plugins.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Product edit screen save.
	 *
	 * @return void
	 */
	public function test_product_screen_edit() {
		$a = $this->product( 10 );
		do_action( 'woocommerce_admin_process_product_object', $a );
		$a->set_stock_quantity( 12 );
		$a->save();

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'manual', $lines[0]->type );
		$this->assertSame( 'product_screen', $lines[0]->source );
		$this->assertEquals( 2, $lines[0]->qty_change );
		$this->assertEquals( get_current_user_id(), $lines[0]->user_id );
	}

	/**
	 * Quick edit save.
	 *
	 * @return void
	 */
	public function test_quick_edit() {
		$a                                        = $this->product( 10 );
		$_REQUEST['woocommerce_quick_edit']       = '1';
		$_REQUEST['woocommerce_quick_edit_nonce'] = wp_create_nonce( 'woocommerce_quick_edit_nonce' );
		do_action( 'woocommerce_product_bulk_and_quick_edit', $a->get_id(), get_post( $a->get_id() ) );
		$a->set_stock_quantity( 4 );
		$a->save();

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'quick_edit', $lines[0]->source );
		$this->assertEquals( -6, $lines[0]->qty_change );
	}

	/**
	 * Bulk edit of two products: one line each, grouped in one event.
	 *
	 * @return void
	 */
	public function test_bulk_edit_groups_lines_in_one_event() {
		$a                                        = $this->product( 10 );
		$b                                        = $this->product( 20 );
		$_REQUEST['woocommerce_quick_edit_nonce'] = wp_create_nonce( 'woocommerce_quick_edit_nonce' );
		do_action( 'woocommerce_product_bulk_and_quick_edit', $a->get_id(), get_post( $a->get_id() ) );
		foreach ( array( $a, $b ) as $product ) {
			wc_update_product_stock( $product, 5, 'increase', true );
			$product->save();
		}
		$event_id = EventGrouper::currentId();
		EventGrouper::flush();

		$la = $this->lines( $a->get_id() );
		$lb = $this->lines( $b->get_id() );
		$this->assertCount( 1, $la );
		$this->assertCount( 1, $lb );
		$this->assertSame( 'bulk_edit', $la[0]->source );
		$this->assertEquals( 5, $la[0]->qty_change );
		$this->assertEquals( 25, $lb[0]->qty_after );
		$this->assertGreaterThan( 0, $event_id );
		$this->assertEquals( $event_id, $la[0]->event_id );
		$this->assertEquals( $event_id, $lb[0]->event_id );

		global $wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT line_count FROM ' . Events::tableName() . ' WHERE id = %d', $event_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertEquals( 2, $count );
	}

	/**
	 * A product save outside quick/bulk edit (REST, variations, plugins) fires
	 * WooCommerce's bulk-and-quick-edit hook too; later stock changes in the
	 * request must not be labelled as bulk edit.
	 *
	 * @return void
	 */
	public function test_product_save_is_not_labelled_bulk_edit() {
		$a = $this->product( 10 );
		$b = $this->product( 10 );
		wp_update_post(
			array(
				'ID'         => $a->get_id(),
				'post_title' => 'SIA test product renamed',
			)
		);
		update_post_meta( $b->get_id(), '_stock', 4 );

		$lines = $this->lines( $b->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'direct_meta', $lines[0]->type );
		$this->assertNotSame( 'bulk_edit', $lines[0]->source );

		wc_update_product_stock( $a, 1, 'decrease' );
		$this->assertNotSame( 'bulk_edit', $this->lines( $a->get_id() )[0]->source );
	}

	/**
	 * CSV import through WooCommerce's importer: source is the file name.
	 *
	 * @return void
	 */
	public function test_csv_import_tags_file_name() {
		$a    = $this->product( 10 );
		$dir  = trailingslashit( get_temp_dir() ) . 'ext-sia-test-' . wp_generate_password( 6, false );
		$file = $dir . '/spring-stock.csv';
		wp_mkdir_p( $dir );
		$this->paths[] = $dir;
		$this->paths[] = $file;
		file_put_contents( $file, "ID,Manage stock?,Stock\n" . $a->get_id() . ",1,17\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.

		if ( ! class_exists( 'WC_Product_CSV_Importer' ) ) {
			require_once WC_ABSPATH . 'includes/import/class-wc-product-csv-importer.php';
		}
		add_filter( 'wp_doing_ajax', '__return_true' );
		$_POST['file'] = $file;

		$importer = new \WC_Product_CSV_Importer(
			$file,
			array(
				'mapping'         => array(
					'ID'            => 'id',
					'Manage stock?' => 'manage_stock',
					'Stock'         => 'stock_quantity',
				),
				'update_existing' => true,
				'parse'           => true,
			)
		);
		$result   = $importer->import();
		$this->assertCount( 1, $result['updated'], 'Importer should update the product.' );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'import', $lines[0]->type );
		$this->assertSame( 'spring-stock.csv', $lines[0]->source );
		$this->assertEquals( 7, $lines[0]->qty_change );
	}

	/**
	 * REST update with a WooCommerce API key: source is the key description.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 * @return void
	 */
	public function test_rest_update_names_api_key() {
		global $wpdb;
		define( 'REST_REQUEST', true );

		$a        = $this->product( 10 );
		$user_id  = $this->adminId();
		$consumer = 'ck_' . wc_rand_hash();
		$wpdb->insert( // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->prefix . 'woocommerce_api_keys',
			array(
				'user_id'         => $user_id,
				'description'     => 'SIA test ERP',
				'permissions'     => 'read_write',
				'consumer_key'    => wc_api_hash( $consumer ),
				'consumer_secret' => 'cs_' . wc_rand_hash(),
				'truncated_key'   => substr( $consumer, -7 ),
			)
		);
		$key_id                   = (int) $wpdb->insert_id;
		$_SERVER['PHP_AUTH_USER'] = $consumer;
		wp_set_current_user( $user_id );

		try {
			$request = new \WP_REST_Request( 'PUT', '/wc/v3/products/' . $a->get_id() );
			$request->set_body_params( array( 'stock_quantity' => 3 ) );
			$response = rest_do_request( $request );
			$this->assertSame( 200, $response->get_status() );

			$lines = $this->lines( $a->get_id() );
			$this->assertCount( 1, $lines );
			$this->assertSame( 'api', $lines[0]->type );
			$this->assertSame( 'SIA test ERP', $lines[0]->source );
			$this->assertSame( 'api_key', $lines[0]->ref_type );
			$this->assertEquals( $key_id, $lines[0]->ref_id );
			$this->assertEquals( -7, $lines[0]->qty_change );
		} finally {
			$wpdb->delete( $wpdb->prefix . 'woocommerce_api_keys', array( 'key_id' => $key_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			unset( $_SERVER['PHP_AUTH_USER'] );
		}
	}

	/**
	 * WP-CLI: a real `wp eval` run against this site.
	 *
	 * @return void
	 */
	public function test_wp_cli_update() {
		$wp = trim( (string) shell_exec( 'command -v wp 2>/dev/null' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Test runs WP-CLI in a separate process.
		if ( '' === $wp ) {
			$this->markTestSkipped( 'WP-CLI not installed.' );
		}
		$a    = $this->product( 10 );
		$code = 'wc_update_product_stock( ' . (int) $a->get_id() . ', 6, "set" );';
		exec( escapeshellarg( $wp ) . ' --path=' . escapeshellarg( ABSPATH ) . ' eval ' . escapeshellarg( $code ) . ' 2>&1', $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Test runs WP-CLI in a separate process.
		$this->assertSame( 0, $status, implode( "\n", $output ) );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'cli', $lines[0]->type );
		$this->assertSame( 'wp eval', $lines[0]->source );
		$this->assertEquals( -4, $lines[0]->qty_change );
	}

	/**
	 * Another plugin calling wc_update_product_stock(): type "plugin", its folder as source.
	 *
	 * @return void
	 */
	public function test_third_party_plugin_is_named() {
		$a      = $this->product( 10 );
		$folder = WP_PLUGIN_DIR . '/ext-sia-test-caller-' . wp_generate_password( 6, false, false );
		$file   = $folder . '/caller.php';
		wp_mkdir_p( $folder );
		$this->paths[] = $folder;
		$this->paths[] = $file;
		$function      = 'ext_sia_test_caller_' . wp_generate_password( 8, false, false );
		file_put_contents( $file, "<?php\nfunction {$function}( \$id ) { wc_update_product_stock( \$id, 2, 'decrease' ); }\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
		require $file;

		$function( $a->get_id() );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'plugin', $lines[0]->type );
		$this->assertSame( strtolower( basename( $folder ) ), $lines[0]->source );
		$this->assertEquals( -2, $lines[0]->qty_change );
	}

	/**
	 * B15: a plugin that reduces an order's stock a second time while
	 * WooCommerce reduces it is named on that line (the order is kept);
	 * WooCommerce's own line stays a sale.
	 *
	 * @return void
	 */
	public function test_plugin_reducing_during_an_order_is_named() {
		$a      = $this->product( 10 );
		$folder = WP_PLUGIN_DIR . '/ext-sia-test-double-' . strtolower( wp_generate_password( 6, false, false ) );
		$file   = $folder . '/caller.php';
		wp_mkdir_p( $folder );
		$this->paths[] = $folder;
		$this->paths[] = $file;
		$function      = 'ext_sia_test_double_' . wp_generate_password( 8, false, false );
		file_put_contents( $file, "<?php\nfunction {$function}( \$item ) { \$p = \$item->get_product(); if ( \$p ) { wc_update_product_stock( \$p, 1, 'decrease' ); } }\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
		require $file;
		add_action( 'woocommerce_reduce_order_item_stock', $function );

		try {
			$order = $this->order( array( array( $a, 2 ) ) );
			$order->update_status( 'processing' );
		} finally {
			remove_action( 'woocommerce_reduce_order_item_stock', $function );
		}

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 2, $lines );
		$by_type = array();
		foreach ( $lines as $line ) {
			$by_type[ $line->type ] = $line;
		}
		$this->assertEquals( -2, $by_type['sale']->qty_change );
		$this->assertArrayHasKey( 'plugin', $by_type, 'The second reduction is not labelled a sale.' );
		$this->assertSame( strtolower( basename( $folder ) ), $by_type['plugin']->source );
		$this->assertEquals( -1, $by_type['plugin']->qty_change );
		$this->assertEquals( $order->get_id(), $by_type['plugin']->order_id, 'The order is kept.' );
		$this->assertEquals( 7, wc_get_product( $a->get_id() )->get_stock_quantity() );
	}

	/**
	 * B15: a plugin that runs WooCommerce's stock reduction again for a paid
	 * order is named as the source of the second sale lines; the first keep
	 * the order's channel, and the double reduction check still finds them.
	 *
	 * @return void
	 */
	public function test_repeated_order_reduction_names_the_plugin() {
		$a      = $this->product( 10 );
		$folder = WP_PLUGIN_DIR . '/ext-sia-test-again-' . strtolower( wp_generate_password( 6, false, false ) );
		$file   = $folder . '/caller.php';
		wp_mkdir_p( $folder );
		$this->paths[] = $folder;
		$this->paths[] = $file;
		$function      = 'ext_sia_test_again_' . wp_generate_password( 8, false, false );
		file_put_contents( $file, "<?php\nfunction {$function}( \$order ) { foreach ( \$order->get_items() as \$item ) { \$item->delete_meta_data( '_reduced_stock' ); \$item->save(); } \$order->get_data_store()->set_stock_reduced( \$order->get_id(), false ); wc_reduce_stock_levels( \$order->get_id() ); }\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
		require $file;

		$order = $this->order( array( array( $a, 1 ) ) );
		$order->update_status( 'processing' );
		$function( wc_get_order( $order->get_id() ) );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 2, $lines );
		$sources = wp_list_pluck( $lines, 'source' );
		$this->assertContains( strtolower( basename( $folder ) ), $sources, 'The second run names the plugin.' );
		$this->assertSame( array( 'sale', 'sale' ), array_values( wp_list_pluck( $lines, 'type' ) ) );
		$this->assertEquals( 8, wc_get_product( $a->get_id() )->get_stock_quantity() );
		$this->ledgerMayNotAddUp( 'Deliberate double reduction.' );
	}

	/**
	 * SPEC 7.1: other plugins are identified by plugin name. The ledger keeps the folder
	 * (stable, used by the filter) and shows the plugin's name on the ledger page, in the
	 * source filter and in the ledger export.
	 *
	 * @return void
	 */
	public function test_third_party_plugin_is_shown_by_name() {
		$a      = $this->product( 10 );
		$folder = WP_PLUGIN_DIR . '/ext-sia-test-named-' . strtolower( wp_generate_password( 6, false, false ) );
		$file   = $folder . '/caller.php';
		$slug   = basename( $folder );
		wp_mkdir_p( $folder );
		$this->paths[] = $folder;
		$this->paths[] = $file;
		$function      = 'ext_sia_test_named_' . wp_generate_password( 8, false, false );
		file_put_contents( $file, "<?php\n/**\n * Plugin Name: Ext Sia Test Warehouse Sync\n */\nfunction {$function}( \$id ) { wc_update_product_stock( \$id, 3, 'decrease' ); }\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
		require $file;
		wp_clean_plugins_cache( false );
		\EXT_SIA\Services\Ledger\PluginResolver::flush();
		\EXT_SIA\Services\Ledger\LedgerQuery::flushOptions();

		try {
			$function( $a->get_id() );

			$lines = $this->lines( $a->get_id() );
			$this->assertCount( 1, $lines );
			$this->assertSame( $slug, $lines[0]->source, 'The stored source stays the folder.' );

			$shown = \EXT_SIA\Services\Ledger\LedgerQuery::present( $lines );
			$this->assertSame( $slug, $shown[0]['source'] );
			$this->assertSame( 'Ext Sia Test Warehouse Sync', $shown[0]['source_label'], 'The ledger page shows the plugin name.' );

			$options = \EXT_SIA\Services\Ledger\LedgerQuery::filterOptions();
			$this->assertContains( $slug, $options['sources'] );
			$this->assertSame( 'Ext Sia Test Warehouse Sync', $options['source_labels'][ $slug ], 'The source filter shows the plugin name.' );

			$columns = array_keys( \EXT_SIA\Services\Export\ExportBuilder::columns( 'ledger' ) );
			$cells   = array();
			\EXT_SIA\Services\Export\ExportBuilder::eachRow(
				'ledger',
				array( 'product' => array( $a->get_id() ) ),
				static function ( array $row ) use ( &$cells, $columns ) {
					$cells[] = array_combine( $columns, $row );
				}
			);
			$this->assertCount( 1, $cells );
			$this->assertSame( 'Ext Sia Test Warehouse Sync', $cells[0]['source'], 'The ledger export shows the plugin name.' );
		} finally {
			\EXT_SIA\Services\Ledger\PluginResolver::flush();
			\EXT_SIA\Services\Ledger\LedgerQuery::flushOptions();
		}
	}

	/**
	 * Action Scheduler action: type "cron", the action hook as source.
	 *
	 * @return void
	 */
	public function test_scheduled_action() {
		$a         = $this->product( 10 );
		$action_id = as_enqueue_async_action( 'ext_sia_test_stock_job', array(), 'ext-sia-test' );
		try {
			do_action( 'action_scheduler_begin_execute', $action_id, 'test' );
			wc_update_product_stock( $a, 1, 'increase' );
			do_action( 'action_scheduler_after_execute', $action_id, null, 'test' );
		} finally {
			as_unschedule_all_actions( 'ext_sia_test_stock_job', array(), 'ext-sia-test' );
		}

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'cron', $lines[0]->type );
		$this->assertSame( 'ext_sia_test_stock_job', $lines[0]->source );
	}

	/**
	 * A direct update_post_meta( $id, '_stock', … ) gets type "direct_meta".
	 *
	 * @return void
	 */
	public function test_direct_meta_write() {
		$a = $this->product( 10 );
		update_post_meta( $a->get_id(), '_stock', 13 );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'direct_meta', $lines[0]->type );
		$this->assertEquals( 10, $lines[0]->qty_before );
		$this->assertEquals( 3, $lines[0]->qty_change );
		$this->assertEquals( 13, $lines[0]->qty_after );
	}

	/*
	 * ------------------------------------------------------------------
	 * Ledger rules.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Running balance: each line starts where the previous ended; the last
	 * line ends at the live stock.
	 *
	 * @return void
	 */
	public function test_running_balance_matches_live_stock() {
		$a     = $this->product( 20 );
		$order = $this->order( array( array( $a, 4 ) ) );
		$order->update_status( 'processing' );
		wc_update_product_stock( $a, 3, 'increase' );
		update_post_meta( $a->get_id(), '_stock', 30 );
		$a = wc_get_product( $a->get_id() );
		$a->set_stock_quantity( 1 );
		$a->save();
		$order->update_status( 'cancelled' );

		$lines = $this->lines( $a->get_id(), false );
		$this->assertCount( 5, $lines );
		$previous = 20.0;
		foreach ( $lines as $line ) {
			$this->assertEquals( $previous, (float) $line->qty_before, 'Line ' . $line->id . ' starts where the last ended.' );
			$this->assertEquals( (float) $line->qty_after, (float) $line->qty_before + (float) $line->qty_change );
			$previous = (float) $line->qty_after;
		}
		$this->assertEquals( (float) wc_get_product( $a->get_id() )->get_stock_quantity(), $previous );
	}

	/**
	 * Variations have their own ledger, linked to the parent.
	 *
	 * @return void
	 */
	public function test_variation_has_own_ledger_under_parent() {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'SIA test variable' );
		$parent->save();
		$this->products[] = $parent->get_id();

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '5' );
		$variation->set_manage_stock( true );
		$variation->set_stock_quantity( 8 );
		$variation->save();
		$this->products[] = $variation->get_id();
		$this->clearLines( $variation->get_id() );

		wc_update_product_stock( $variation, 2, 'decrease' );

		$lines = $this->lines( $variation->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertEquals( $parent->get_id(), $lines[0]->parent_id );
		$this->assertEquals( 6, $lines[0]->qty_after );
		$this->assertCount( 0, $this->lines( $parent->get_id() ), 'The parent has no quantity line of its own.' );
	}

	/**
	 * Stock status, manage stock and backorder changes are recorded.
	 *
	 * @return void
	 */
	public function test_setting_changes_are_recorded() {
		$a = $this->product( 10 );
		$a->set_backorders( 'notify' );
		$a->save();
		$a->set_manage_stock( false );
		$a->set_stock_status( 'outofstock' );
		$a->save();

		$settings = array();
		foreach ( $this->lines( $a->get_id(), false ) as $line ) {
			$this->assertSame( 'setting', $line->type );
			$this->assertEquals( 0, $line->qty_change );
			$settings[] = $line->setting . ':' . $line->old_value . '>' . $line->new_value;
		}
		// WooCommerce resets backorders to "no" when stock is no longer managed; that is recorded too.
		sort( $settings );
		$this->assertSame(
			array( 'backorders:no>notify', 'backorders:notify>no', 'manage_stock:yes>no', 'stock_status:instock>outofstock' ),
			$settings
		);
	}

	/**
	 * Corrections are new lines pointing to the original; the original is unchanged.
	 *
	 * @return void
	 */
	public function test_corrections_link_to_original() {
		$a = $this->product( 10 );
		wc_update_product_stock( $a, 4, 'decrease' );
		$original = $this->lines( $a->get_id() )[0];

		$fix = Correction::record(
			(int) $original->id,
			array(
				'qty_change' => 1,
				'note'       => 'Miscounted',
			)
		);
		$this->assertIsInt( $fix );
		$zero = Correction::record( (int) $original->id, array( 'note' => 'Wrong reason' ) );
		$this->assertIsInt( $zero );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 3, $lines );
		$this->assertEquals( $original, $lines[0], 'The original line is never changed.' );
		$this->assertSame( 'correction', $lines[1]->type );
		$this->assertEquals( $original->id, $lines[1]->corrects_id );
		$this->assertEquals( 1, $lines[1]->qty_change );
		$this->assertSame( 'Miscounted', $lines[1]->note );
		$this->assertEquals( $original->id, $lines[2]->corrects_id );
		$this->assertEquals( 0, $lines[2]->qty_change );
		$this->assertEquals( 7, $lines[2]->qty_after );
	}

	/**
	 * The writer has no way to change or remove a line.
	 *
	 * @return void
	 */
	public function test_ledger_writer_is_append_only() {
		$methods = array_map(
			function ( $method ) {
				return strtolower( $method->getName() );
			},
			( new \ReflectionClass( LedgerWriter::class ) )->getMethods( \ReflectionMethod::IS_PUBLIC )
		);
		$this->assertSame( array( 'lastid', 'write' ), array_values( array_diff( $methods, array() ) ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Creates a simple product with managed stock, then clears its creation lines.
	 *
	 * @param float $qty Starting stock.
	 * @return \WC_Product_Simple
	 */
	private function product( $qty ) {
		$product = new \WC_Product_Simple();
		$product->set_name( 'SIA test product' );
		$product->set_regular_price( '10' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( $qty );
		$product->save();
		$this->products[] = $product->get_id();
		$this->clearLines( $product->get_id() );
		StockCaptureController::reset();
		return wc_get_product( $product->get_id() );
	}

	/**
	 * Creates a pending order.
	 *
	 * @param array $lines Array of array( product, qty ).
	 * @return \WC_Order
	 */
	private function order( array $lines ) {
		$order = wc_create_order();
		foreach ( $lines as $line ) {
			$order->add_product( $line[0], $line[1] );
		}
		$order->calculate_totals();
		$order->save();
		$this->orders[] = $order;
		return wc_get_order( $order->get_id() );
	}

	/**
	 * Order item id holding a product.
	 *
	 * @param \WC_Order   $order   Order.
	 * @param \WC_Product $product Product.
	 * @return int
	 */
	private function itemIdFor( $order, $product ) {
		foreach ( wc_get_order( $order->get_id() )->get_items() as $item_id => $item ) {
			if ( (int) $item->get_product_id() === (int) $product->get_id() || (int) $item->get_variation_id() === (int) $product->get_id() ) {
				return (int) $item_id;
			}
		}
		return 0;
	}

	/**
	 * Ledger lines of a product, oldest first.
	 *
	 * @param int  $product_id   Product id.
	 * @param bool $only_qty     Leave out 'setting' lines.
	 * @return object[]
	 */
	private function lines( $product_id, $only_qty = true ) {
		global $wpdb;
		$sql = 'SELECT * FROM ' . Ledger::tableName() . ' WHERE product_id = %d' . ( $only_qty ? " AND type <> 'setting'" : '' ) . ' ORDER BY id';
		return $wpdb->get_results( $wpdb->prepare( $sql, $product_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Removes a product's lines (creation lines are not under test).
	 *
	 * @param int $product_id Product id.
	 * @return void
	 */
	private function clearLines( $product_id ) {
		global $wpdb;
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $product_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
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

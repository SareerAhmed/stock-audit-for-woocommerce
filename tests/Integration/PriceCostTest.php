<?php
/**
 * Module 4 tests: price and cost history, cost source (SPEC 7.6, 7.7, 11.4).
 *
 * Runs against the local site (see tests/bootstrap.php). Every product, ledger
 * line and history row created here is removed in tear_down(). COGS is
 * switched on with a pre_option filter only, never saved.
 *
 * @package EXT_SIA
 */

// phpcs:disable WordPress.Security.NonceVerification.Missing -- Tests fill $_POST to simulate the product form.

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\PriceCaptureController;
use EXT_SIA\Controllers\ProductController;
use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Cost\CostResolver;
use EXT_SIA\Services\Cost\PriceHistoryRepository;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Price history capture, cost resolution and ledger cost snapshots.
 */
class PriceCostTest extends TestCase {

	use VerifiesLedger;

	/**
	 * UTC time the test started (clean-up).
	 *
	 * @var string
	 */
	private $started = '';

	/**
	 * Product ids to delete (children before parents at the end).
	 *
	 * @var int[]
	 */
	private $products = array();

	/**
	 * COGS option filter name.
	 */
	const COGS_OPTION = 'pre_option_woocommerce_feature_cost_of_goods_sold_enabled';

	/**
	 * Fresh request state.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		$this->started = current_time( 'mysql', true );
		StockCaptureController::reset();
		PriceCaptureController::reset();
		ProductController::reset();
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
		foreach ( array_reverse( $this->products ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
			}
		}
		foreach ( $this->products as $id ) {
			$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( array_unique( $event_ids ) as $event_id ) {
			$wpdb->delete( Events::tableName(), array( 'id' => (int) $event_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		remove_all_filters( self::COGS_OPTION );
		remove_all_filters( 'ext_sia_unit_cost' );
		$_POST    = array();
		$_REQUEST = array();
		EventGrouper::flush();
		// Event rows written during this test that no longer have any ledger line.
		$wpdb->query( $wpdb->prepare( 'DELETE e FROM ' . Events::tableName() . ' e LEFT JOIN ' . Ledger::tableName() . ' l ON l.event_id = e.id WHERE l.id IS NULL AND e.created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		parent::tear_down();
	}

	/*
	 * ------------------------------------------------------------------
	 * Price history.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Regular, sale and sale date changes: one row each, with who and source.
	 *
	 * @return void
	 */
	public function test_price_changes_are_recorded_with_who_and_source() {
		$a = $this->product();
		do_action( 'woocommerce_admin_process_product_object', $a );
		$a->set_regular_price( '12.50' );
		$a->set_sale_price( '9' );
		$a->set_date_on_sale_from( '2027-01-01' );
		$a->set_date_on_sale_to( '2027-01-31' );
		$a->save();

		$rows = $this->history( $a->get_id() );
		$this->assertSame( array( 'regular', 'sale', 'sale_from', 'sale_to' ), wp_list_pluck( $rows, 'field' ) );
		$this->assertSame( '10', $rows[0]->old_value );
		$this->assertSame( '12.5', $rows[0]->new_value );
		$this->assertNull( $rows[1]->old_value );
		$this->assertSame( '9', $rows[1]->new_value );
		$this->assertSame( (string) $a->get_date_on_sale_from( 'edit' )->getTimestamp(), $rows[2]->new_value );
		foreach ( $rows as $row ) {
			$this->assertSame( 'product_screen', $row->source );
			$this->assertEquals( get_current_user_id(), $row->user_id );
		}
	}

	/**
	 * Saving without a price change writes nothing; "10" and "10.00" are the same.
	 *
	 * @return void
	 */
	public function test_unchanged_price_writes_nothing() {
		$a = $this->product();
		$a->set_name( 'SIA renamed' );
		$a->save();
		update_post_meta( $a->get_id(), '_regular_price', '10.00' );
		$this->assertCount( 0, $this->history( $a->get_id() ) );
	}

	/**
	 * Removing the sale price is recorded with an empty new value.
	 *
	 * @return void
	 */
	public function test_clearing_sale_price_is_recorded() {
		$a = $this->product();
		$a->set_sale_price( '8' );
		$a->save();
		$this->clearHistory( $a->get_id() );

		$a = wc_get_product( $a->get_id() );
		$a->set_sale_price( '' );
		$a->save();

		$rows = $this->history( $a->get_id() );
		$this->assertCount( 1, $rows );
		$this->assertSame( 'sale', $rows[0]->field );
		$this->assertSame( '8', $rows[0]->old_value );
		$this->assertNull( $rows[0]->new_value );
	}

	/**
	 * A direct meta write (another plugin, SQL-less code) is recorded too.
	 *
	 * @return void
	 */
	public function test_direct_meta_price_write_is_recorded() {
		$a = $this->product();
		update_post_meta( $a->get_id(), '_regular_price', '15' );

		$rows = $this->history( $a->get_id() );
		$this->assertCount( 1, $rows );
		$this->assertSame( '10', $rows[0]->old_value );
		$this->assertSame( '15', $rows[0]->new_value );
		$this->assertNotSame( '', $rows[0]->source );
	}

	/**
	 * Variations keep their own history; the REST endpoint can include them.
	 *
	 * @return void
	 */
	public function test_variation_history_and_rest_endpoint() {
		list( $parent, $variation ) = $this->variable();
		$variation->set_regular_price( '7' );
		$variation->save();

		$rows = $this->history( $variation->get_id() );
		$this->assertCount( 1, $rows );
		$this->assertSame( '5', $rows[0]->old_value );

		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/products/' . $parent->get_id() . '/price-history' );
		$request->set_query_params( array( 'include_variations' => true ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertCount( 1, $data );
		$this->assertSame( $variation->get_id(), $data[0]['product_id'] );
		$this->assertSame( 'regular', $data[0]['field'] );
		$this->assertSame( 'ext_sia', $response->get_headers()['X-EXT-SIA-Cost-Source'] );

		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/products/' . $parent->get_id() . '/price-history' );
		$this->assertCount( 0, rest_do_request( $request )->get_data(), 'Without include_variations only the parent rows are returned.' );

		wp_set_current_user( 0 );
		$this->assertSame( 401, rest_do_request( $request )->get_status() );
	}

	/*
	 * ------------------------------------------------------------------
	 * Cost source.
	 * ------------------------------------------------------------------
	 */

	/**
	 * COGS off: our `_ext_sia_cost` is the cost; a variation without one uses its parent's.
	 *
	 * @return void
	 */
	public function test_fallback_cost_when_cogs_is_off() {
		$this->assertFalse( CostResolver::cogsEnabled() );
		list( $parent, $variation ) = $this->variable();
		$parent->update_meta_data( CostResolver::META, '3.25' );
		$parent->save();

		$this->assertSame( 3.25, CostResolver::unitCost( $parent->get_id() ) );
		$this->assertSame( 3.25, CostResolver::unitCost( $variation->get_id() ), 'Variation inherits the parent cost.' );

		$variation = wc_get_product( $variation->get_id() );
		$variation->update_meta_data( CostResolver::META, '4' );
		$variation->save();
		$this->assertSame( 4.0, CostResolver::unitCost( $variation->get_id() ) );

		$cost_rows = $this->history( $variation->get_id(), 'cost' );
		$this->assertCount( 1, $cost_rows );
		$this->assertNull( $cost_rows[0]->old_value );
		$this->assertSame( '4', $cost_rows[0]->new_value );
	}

	/**
	 * COGS on: WooCommerce's cost is used; `_ext_sia_cost` is ignored and its
	 * history follows `_cogs_total_value`.
	 *
	 * @return void
	 */
	public function test_core_cogs_cost_when_on() {
		$this->enableCogs();
		$this->assertTrue( CostResolver::cogsEnabled() );

		$a = $this->product();
		$a->update_meta_data( CostResolver::META, '99' );
		$a->set_cogs_value( 4.5 );
		$a->save();

		$this->assertSame( 4.5, CostResolver::unitCost( $a->get_id() ) );
		$cost_rows = $this->history( $a->get_id(), 'cost' );
		$this->assertCount( 1, $cost_rows, '_ext_sia_cost changes are not cost history while COGS is on.' );
		$this->assertSame( '4.5', $cost_rows[0]->new_value );

		list( $parent, $variation ) = $this->variable();
		$parent->set_cogs_value( 2.0 );
		$parent->save();
		$this->assertSame( 2.0, CostResolver::unitCost( $variation->get_id() ), 'Variation without its own cost uses the parent cost.' );

		$variation = wc_get_product( $variation->get_id() );
		$variation->set_cogs_value( 1.0 );
		$variation->set_cogs_value_is_additive( true );
		$variation->save();
		$this->assertSame( 3.0, CostResolver::unitCost( $variation->get_id() ), 'Additive: parent + variation.' );
	}

	/**
	 * Ledger lines keep the cost and price of their time.
	 *
	 * @return void
	 */
	public function test_ledger_line_keeps_cost_at_write_time() {
		$a = $this->product();
		$a->update_meta_data( CostResolver::META, '4' );
		$a->save();

		wc_update_product_stock( $a, 8, 'set' );
		$a = wc_get_product( $a->get_id() );
		$a->update_meta_data( CostResolver::META, '6' );
		$a->set_regular_price( '20' );
		$a->save();
		wc_update_product_stock( $a, 5, 'set' );

		$lines = $this->lines( $a->get_id() );
		$this->assertCount( 2, $lines );
		$this->assertEquals( 4, $lines[0]->unit_cost );
		$this->assertEquals( 10, $lines[0]->unit_price );
		$this->assertEquals( 6, $lines[1]->unit_cost );
		$this->assertEquals( 20, $lines[1]->unit_price );
	}

	/**
	 * No cost: the line has NULL cost and valuation falls back to price with a gap flag.
	 *
	 * @return void
	 */
	public function test_missing_cost_is_flagged() {
		$a = $this->product();
		$this->assertNull( CostResolver::unitCost( $a ) );

		wc_update_product_stock( $a, 4, 'set' );
		$lines = $this->lines( $a->get_id() );
		$this->assertNull( $lines[0]->unit_cost );

		$this->assertSame(
			array(
				'value' => 10.0,
				'gap'   => true,
			),
			CostResolver::valuationCost( $lines[0]->unit_cost, $lines[0]->unit_price )
		);
		$this->assertSame(
			array(
				'value' => 0.0,
				'gap'   => false,
			),
			CostResolver::valuationCost( '0', '10' ),
			'A cost of zero is a cost, not a gap.'
		);
	}

	/**
	 * The `ext_sia_unit_cost` filter can supply a cost (e.g. from another cost plugin).
	 *
	 * @return void
	 */
	public function test_unit_cost_filter() {
		$a = $this->product();
		add_filter(
			'ext_sia_unit_cost',
			function () {
				return 1.75;
			}
		);
		$this->assertSame( 1.75, CostResolver::unitCost( $a ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * Fallback cost field.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Product screen: field shown and saved when COGS is off, hidden when on.
	 *
	 * @return void
	 */
	public function test_cost_field_on_product_screen() {
		global $post;
		include_once WC()->plugin_path() . '/includes/admin/wc-meta-box-functions.php';
		$a    = $this->product();
		$post = get_post( $a->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride -- Local variable inside a test method, not the global $post.

		ob_start();
		ProductController::renderCostField();
		$this->assertStringContainsString( 'name="_ext_sia_cost"', ob_get_clean() );

		$_POST = array(
			'_wpnonce'      => wp_create_nonce( 'update-post_' . $a->get_id() ),
			'_ext_sia_cost' => '2,5',
		);
		update_option( 'woocommerce_price_decimal_sep', ',' );
		try {
			ProductController::saveCostField( $a );
			$a->save();
		} finally {
			update_option( 'woocommerce_price_decimal_sep', '.' );
		}
		$this->assertSame( '2.5', CostResolver::fallbackValue( $a->get_id() ) );

		$_POST['_ext_sia_cost'] = '';
		$a                      = wc_get_product( $a->get_id() );
		ProductController::saveCostField( $a );
		$a->save();
		$this->assertSame( '', CostResolver::fallbackValue( $a->get_id() ), 'Empty clears the cost.' );

		$this->enableCogs();
		ob_start();
		ProductController::renderCostField();
		$this->assertSame( '', ob_get_clean() );
	}

	/**
	 * Without a valid nonce the field is not saved.
	 *
	 * @return void
	 */
	public function test_cost_field_needs_nonce() {
		$a     = $this->product();
		$_POST = array(
			'_wpnonce'      => 'bad',
			'_ext_sia_cost' => '3',
		);
		ProductController::saveCostField( $a );
		$a->save();
		$this->assertSame( '', CostResolver::fallbackValue( $a->get_id() ) );
	}

	/**
	 * Variation field is saved per index.
	 *
	 * @return void
	 */
	public function test_variation_cost_field() {
		list( $parent, $variation ) = $this->variable();
		$_POST                      = array(
			'security'               => wp_create_nonce( 'save-variations' ),
			'ext_sia_variation_cost' => array( 0 => '1.2' ),
		);
		ProductController::saveVariationCostField( $variation, 0 );
		$variation->save();
		$this->assertSame( '1.2', CostResolver::fallbackValue( $variation->get_id() ) );
	}

	/**
	 * REST: `ext_sia_cost` can be read and written on products.
	 *
	 * @return void
	 */
	public function test_rest_sia_cost_field() {
		$a       = $this->product();
		$request = new \WP_REST_Request( 'PUT', '/wc/v3/products/' . $a->get_id() );
		$request->set_body_params( array( 'ext_sia_cost' => '5.5' ) );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '5.5', $response->get_data()['ext_sia_cost'] );
		$this->assertSame( 5.5, CostResolver::unitCost( $a->get_id() ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Switches COGS on for this test only.
	 *
	 * @return void
	 */
	private function enableCogs() {
		add_filter(
			self::COGS_OPTION,
			function () {
				return 'yes';
			}
		);
	}

	/**
	 * Simple product, price 10, stock 10, history cleared.
	 *
	 * @return \WC_Product_Simple
	 */
	private function product() {
		$product = new \WC_Product_Simple();
		$product->set_name( 'SIA price test' );
		$product->set_regular_price( '10' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 10 );
		$product->save();
		$this->products[] = $product->get_id();
		$this->clearLines( $product->get_id() );
		$this->clearHistory( $product->get_id() );
		StockCaptureController::reset();
		return wc_get_product( $product->get_id() );
	}

	/**
	 * Variable product with one variation (price 5, stock 8), history cleared.
	 *
	 * @return array Parent, variation.
	 */
	private function variable() {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );

		$parent = new \WC_Product_Variable();
		$parent->set_name( 'SIA price variable' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$this->products[] = $parent->get_id();

		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_attributes( array( 'size' => 'S' ) );
		$variation->set_regular_price( '5' );
		$variation->set_manage_stock( true );
		$variation->set_stock_quantity( 8 );
		$variation->save();
		$this->products[] = $variation->get_id();

		foreach ( array( $parent->get_id(), $variation->get_id() ) as $id ) {
			$this->clearLines( $id );
			$this->clearHistory( $id );
		}
		StockCaptureController::reset();
		return array( wc_get_product( $parent->get_id() ), wc_get_product( $variation->get_id() ) );
	}

	/**
	 * History rows of a product, oldest first.
	 *
	 * @param int    $product_id Product id.
	 * @param string $field      Only this field ('' = all).
	 * @return object[]
	 */
	private function history( $product_id, $field = '' ) {
		$args = array( 'limit' => 500 );
		if ( '' !== $field ) {
			$args['field'] = $field;
		}
		return array_reverse( PriceHistoryRepository::forProducts( array( $product_id ), $args ) );
	}

	/**
	 * Ledger quantity lines, oldest first.
	 *
	 * @param int $product_id Product id.
	 * @return object[]
	 */
	private function lines( $product_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . " WHERE product_id = %d AND type <> 'setting' ORDER BY id", $product_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Removes ledger lines.
	 *
	 * @param int $product_id Product id.
	 * @return void
	 */
	private function clearLines( $product_id ) {
		global $wpdb;
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $product_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Removes history rows.
	 *
	 * @param int $product_id Product id.
	 * @return void
	 */
	private function clearHistory( $product_id ) {
		global $wpdb;
		$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $product_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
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

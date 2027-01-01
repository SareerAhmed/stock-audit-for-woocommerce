<?php
/**
 * Own storage locations (BUILD-PLAN 5.22)
 *
 * @package EXT_SIA\Tests\Integration
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\ProductLocationsController;
use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Models\AdjustmentLines;
use EXT_SIA\Models\Adjustments;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Adjustments\StockChanger;
use EXT_SIA\Services\Adjustments\TransferService;
use EXT_SIA\Services\Counts\CountBuilder;
use EXT_SIA\Services\Counts\CountSession;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Locations\LocationRepository;
use EXT_SIA\Services\Locations\OwnLocations;
use EXT_SIA\Services\Reports\VarianceReport;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class OwnLocationsTest
 *
 * Product P has 20 in stock; location W (warehouse) is added by each test.
 */
class OwnLocationsTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Posts made (products, locations).
	 *
	 * @var int[]
	 */
	private $posts = array();

	/**
	 * Test start (UTC).
	 *
	 * @var string
	 */
	private $started = '';

	/**
	 * Admin; clean capture state.
	 */
	protected function set_up() {
		parent::set_up();
		$this->started = gmdate( 'Y-m-d H:i:s', time() - 1 );
		StockCaptureController::reset();
		EventGrouper::flush();
		OwnLocations::forgetList();
		update_option( 'woocommerce_manage_stock', 'yes' );
		add_filter( 'pre_wp_mail', '__return_true' );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * Removes everything made.
	 */
	protected function tear_down() {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Adjustments::tableName() . ' WHERE created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( $ids as $id ) {
			$wpdb->delete( AdjustmentLines::tableName(), array( 'adjustment_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( Adjustments::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( array_reverse( $this->posts ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
				$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
				$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			} else {
				wp_delete_post( $id, true );
			}
		}
		OwnLocations::forgetList();
		remove_filter( 'pre_wp_mail', '__return_true' );
		StockCaptureController::reset();
		parent::tear_down();
	}

	/**
	 * A transfer moves stock between the default location and W; the total
	 * stays; the ledger gets a balanced pair under one event.
	 */
	public function test_transfer_keeps_the_total() {
		$w = $this->location( 'Warehouse T1' );
		$p = $this->product( 'Own loc T1', 20 );

		$result = TransferService::transfer( $p, 0, $w, 5, 'To the back', get_current_user_id() );
		$this->assertNotWPError( $result );
		$this->assertSame( 20.0, $this->stock( $p ), 'The total does not change.' );
		$this->assertSame( 5.0, OwnLocations::stockOf( $p, $w ) );
		$this->assertSame( 15.0, OwnLocations::stockOf( $p, 0 ) );

		$out = $this->line( $result['out'] );
		$in  = $this->line( $result['in'] );
		$this->assertSame( 'transfer_out', $out->type );
		$this->assertNull( $out->location_id, 'Out of the default location.' );
		$this->assertSame( -5.0, (float) $out->qty_change );
		$this->assertSame( 'transfer_in', $in->type );
		$this->assertSame( $w, (int) $in->location_id );
		$this->assertSame( 20.0, (float) $in->qty_after );
		$this->assertSame( (int) $out->event_id, (int) $in->event_id );
		$this->assertSame( 'To the back', $in->note );

		// And back.
		$this->assertNotWPError( TransferService::transfer( $p, $w, 0, 2, '', get_current_user_id() ) );
		$this->assertSame( 3.0, OwnLocations::stockOf( $p, $w ) );
		$this->assertSame( 'Warehouse T1', VarianceReport::locationLabel( $w ) );
		$this->assertSame( 'Default location', VarianceReport::locationLabel( null ) );
	}

	/**
	 * Wrong transfers are refused and change nothing.
	 */
	public function test_bad_transfers_are_refused() {
		$w = $this->location( 'Warehouse T2' );
		$p = $this->product( 'Own loc T2', 4 );

		$this->assertSame( 'ext_sia_transfer_short', TransferService::transfer( $p, 0, $w, 5, '', get_current_user_id() )->get_error_code() );
		$this->assertSame( 'ext_sia_transfer_short', TransferService::transfer( $p, $w, 0, 1, '', get_current_user_id() )->get_error_code() );
		$this->assertSame( 'ext_sia_transfer_locations', TransferService::transfer( $p, $w, $w, 1, '', get_current_user_id() )->get_error_code() );
		$this->assertSame( 'ext_sia_transfer_locations', TransferService::transfer( $p, 0, 999999, 1, '', get_current_user_id() )->get_error_code() );
		$this->assertSame( 'ext_sia_transfer_qty', TransferService::transfer( $p, 0, $w, 0, '', get_current_user_id() )->get_error_code() );
		$this->assertSame( 4.0, $this->stock( $p ) );
		$this->assertSame( 0.0, OwnLocations::stockOf( $p, $w ) );
	}

	/**
	 * Sales and other outside changes land in the default location.
	 */
	public function test_outside_changes_use_the_default_location() {
		$w = $this->location( 'Warehouse T3' );
		$p = $this->product( 'Own loc T3', 20 );
		TransferService::transfer( $p, 0, $w, 5, '', get_current_user_id() );

		wc_update_product_stock( $p, 3, 'decrease' );
		$this->assertSame( 17.0, $this->stock( $p ) );
		$this->assertSame( 5.0, OwnLocations::stockOf( $p, $w ), 'The warehouse keeps its stock.' );
		$this->assertSame( 12.0, OwnLocations::stockOf( $p, 0 ) );
		$this->assertNull( $this->lastLine( $p )->location_id );
	}

	/**
	 * Adjustments and goods received at W change the total and W, with the
	 * location on the line; W never goes below 0.
	 */
	public function test_adjustments_at_a_location() {
		$w = $this->location( 'Warehouse T4' );
		$p = $this->product( 'Own loc T4', 20 );

		$this->adjust( $p, 'add', 4, $w );
		$this->assertSame( 24.0, $this->stock( $p ) );
		$this->assertSame( 4.0, OwnLocations::stockOf( $p, $w ) );
		$this->assertSame( $w, (int) $this->lastLine( $p )->location_id );
		$this->assertSame( 4.0, (float) $this->lastLine( $p )->qty_change );

		$this->adjust( $p, 'set', 1, $w );
		$this->assertSame( 21.0, $this->stock( $p ) );
		$this->assertSame( 1.0, OwnLocations::stockOf( $p, $w ) );

		$prepared = AdjustmentService::plan(
			array(
				'mode'     => 'remove',
				'reason'   => 'count-correction',
				'location' => $w,
				'lines'    => array(
					array(
						'product_id' => $p,
						'qty'        => 2,
					),
				),
			),
			get_current_user_id()
		);
		$this->assertNotWPError( $prepared );
		$this->assertCount( 1, $prepared['errors'], 'Removing more than W holds is refused.' );
		$this->assertSame( array( $w ), array_values( array_intersect( array( $w ), StockChanger::locationsFor( $p ) ) ) );
	}

	/**
	 * A count at W covers the products kept there and expects W's stock.
	 */
	public function test_counts_at_a_location() {
		$w     = $this->location( 'Warehouse T5' );
		$p     = $this->product( 'Own loc T5', 20 );
		$other = $this->product( 'Own loc T5 other', 7 );
		TransferService::transfer( $p, 0, $w, 6, '', get_current_user_id() );

		$built = CountBuilder::build( 'partial', array( 'location' => $w ) );
		$this->assertContains( $p, $built['ids'] );
		$this->assertNotContains( $other, $built['ids'] );
		$this->assertSame( 6.0, StockChanger::stockAt( $p, $w ) );
		$this->assertSame( 20.0, StockChanger::stockAt( $p, null ), 'No location = the whole stock.' );
	}

	/**
	 * Locations: names are unique; a location with stock cannot be deleted.
	 */
	public function test_add_rename_delete() {
		$w = $this->location( 'Warehouse T6' );
		$this->assertSame( 'ext_sia_location_name', LocationRepository::create( 'warehouse t6' )->get_error_code() );
		$this->assertSame( 'ext_sia_location_name', LocationRepository::create( 'Default location' )->get_error_code() );
		$this->assertSame( 'ext_sia_location_name', LocationRepository::create( '  ' )->get_error_code() );
		$this->assertNotWPError( LocationRepository::rename( $w, 'Back room T6' ) );
		$this->assertSame( 'Back room T6', get_the_title( $w ) );

		$p = $this->product( 'Own loc T6', 5 );
		TransferService::transfer( $p, 0, $w, 2, '', get_current_user_id() );
		$this->assertSame( 'ext_sia_location_has_stock', LocationRepository::delete( $w )->get_error_code() );

		TransferService::transfer( $p, $w, 0, 2, '', get_current_user_id() );
		$this->assertNotWPError( LocationRepository::delete( $w ) );
		$this->assertFalse( OwnLocations::isOwn( $w ) );
		$this->assertSame( '', get_post_meta( $p, OwnLocations::META, true ), 'The product forgets the location.' );
		$this->assertSame( 'ext_sia_location_not_found', LocationRepository::delete( $w )->get_error_code() );
	}

	/**
	 * Product screen fields move stock between W and the default location.
	 */
	public function test_product_screen_fields() {
		$w = $this->location( 'Warehouse T7' );
		$p = $this->product( 'Own loc T7', 10 );

		ProductLocationsController::apply(
			$p,
			array(
				$w => array(
					'qty' => '4',
					'was' => '0',
				),
			),
			'product_screen'
		);
		$this->assertSame( 4.0, OwnLocations::stockOf( $p, $w ) );
		$this->assertSame( 10.0, $this->stock( $p ) );
		$this->assertSame( 'product_screen', $this->lastLine( $p )->source );

		// A field left as it was changes nothing.
		ProductLocationsController::apply(
			$p,
			array(
				$w => array(
					'qty' => '4',
					'was' => '4',
				),
			),
			'product_screen'
		);
		$this->assertSame( 4.0, OwnLocations::stockOf( $p, $w ) );

		$data = ProductLocationsController::fieldData( $p, 'ext_sia_location_stock' );
		$this->assertSame( 6.0, $data['default_qty'] );
	}

	/**
	 * REST: a product's locations with its stock; default first.
	 */
	public function test_rest_lists_a_products_locations() {
		$w = $this->location( 'Warehouse T8' );
		$p = $this->product( 'Own loc T8', 9 );
		TransferService::transfer( $p, 0, $w, 3, '', get_current_user_id() );

		$request = new \WP_REST_Request( 'GET', '/ext-sia/v1/locations' );
		$request->set_query_params( array( 'product' => $p ) );
		$response = rest_do_request( $request );
		$data     = $response->get_data();
		$this->assertSame( 0, $data[0]['id'] );
		$this->assertSame( 6.0, $data[0]['stock'] );
		$stock = array_column( $data, 'stock', 'id' );
		$this->assertSame( 3.0, $stock[ $w ] );

		$create = new \WP_REST_Request( 'POST', '/ext-sia/v1/locations' );
		$create->set_body_params( array( 'name' => 'Shelf T8' ) );
		$made = rest_do_request( $create );
		$this->assertSame( 201, $made->get_status() );
		$this->posts[] = (int) $made->get_data()['id'];
	}

	/**
	 * A location.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	private function location( $name ) {
		$made = LocationRepository::create( $name );
		$this->assertNotWPError( $made );
		$this->posts[] = (int) $made['id'];
		return (int) $made['id'];
	}

	/**
	 * Adjustment, applied now.
	 *
	 * @param int    $id       Product.
	 * @param string $mode     add, remove or set.
	 * @param float  $qty      Quantity.
	 * @param int    $location Location.
	 * @return void
	 */
	private function adjust( $id, $mode, $qty, $location ) {
		$row = AdjustmentService::create(
			array(
				'mode'     => $mode,
				'reason'   => 'count-correction',
				'location' => $location,
				'lines'    => array(
					array(
						'product_id' => $id,
						'qty'        => $qty,
					),
				),
			),
			get_current_user_id(),
			true
		);
		$this->assertNotWPError( $row );
		StockCaptureController::reset();
	}

	/**
	 * Simple product.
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
		$this->posts[] = $product->get_id();
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $product->get_id() ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		StockCaptureController::reset();
		return $product->get_id();
	}

	/**
	 * Stock now.
	 *
	 * @param int $id Product.
	 * @return float
	 */
	private function stock( $id ) {
		return CountSession::liveStock( $id );
	}

	/**
	 * A ledger line.
	 *
	 * @param int $id Line id.
	 * @return object
	 */
	private function line( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Newest line of a product (not setting lines).
	 *
	 * @param int $id Product.
	 * @return object
	 */
	private function lastLine( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . " WHERE product_id = %d AND type <> 'setting' ORDER BY id DESC LIMIT 1", $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Not a WP_Error.
	 *
	 * @param mixed $value Value.
	 * @return void
	 */
	private function assertNotWPError( $value ) {
		$this->assertNotInstanceOf( \WP_Error::class, $value, is_wp_error( $value ) ? $value->get_error_message() : '' );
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

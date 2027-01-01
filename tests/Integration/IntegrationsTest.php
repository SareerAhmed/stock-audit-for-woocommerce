<?php
/**
 * Integrations (M14): Multi Locations, Subscriptions, order item links
 *
 * @package EXT_SIA\Tests\Integration
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Models\AdjustmentLines;
use EXT_SIA\Models\Adjustments;
use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\CountScans;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Adjustments\StockChanger;
use EXT_SIA\Services\Adjustments\TransferService;
use EXT_SIA\Services\Counts\CountApplier;
use EXT_SIA\Services\Counts\CountSession;
use EXT_SIA\Services\Integrations\MultiLocations;
use EXT_SIA\Services\Integrations\OrderItemLinks;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class IntegrationsTest
 *
 * Runs against the real Extendons Multi Locations and WooCommerce
 * Subscriptions when they are active on the test site (skipped otherwise).
 * Product P keeps 10 at location A (its default) and 5 at location B.
 */
class IntegrationsTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Posts made (products, locations).
	 *
	 * @var int[]
	 */
	private $posts = array();

	/**
	 * Orders made.
	 *
	 * @var \WC_Order[]
	 */
	private $orders = array();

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
		update_option( 'woocommerce_manage_stock', 'yes' );
		add_filter( 'pre_wp_mail', '__return_true' );
		wp_set_current_user( $this->adminId() );
	}

	/**
	 * Removes everything made.
	 */
	protected function tear_down() {
		global $wpdb;
		foreach ( $this->orders as $order ) {
			$order->delete( true );
		}
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Counts::tableName() . ' WHERE created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( $ids as $id ) {
			$wpdb->delete( CountScans::tableName(), array( 'count_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( CountLines::tableName(), array( 'count_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( Counts::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM ' . Adjustments::tableName() . ' WHERE created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( $ids as $id ) {
			$wpdb->delete( AdjustmentLines::tableName(), array( 'adjustment_id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( Adjustments::tableName(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( array_reverse( $this->posts ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
			} else {
				wp_delete_post( $id, true );
			}
			$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->delete( PriceHistory::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			if ( MultiLocations::active() ) {
				$wpdb->delete( $wpdb->prefix . 'ext_mim_stock_logs', array( 'post_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			}
		}
		remove_filter( 'pre_wp_mail', '__return_true' );
		StockCaptureController::reset();
		parent::tear_down();
	}

	/**
	 * Adjustments at a location go through Multi Locations; lines carry it.
	 */
	public function test_adjustments_at_locations() {
		list( $p, $a, $b ) = $this->locationProduct();

		$this->adjust( $p, 'remove', 2, $b );
		$this->assertSame(
			array(
				$a => 10.0,
				$b => 3.0,
			),
			MultiLocations::slices( $p )
		);
		$this->assertEquals( 13, $this->stock( $p ) );
		$line = $this->lastLine( $p );
		$this->assertSame( 'adjustment', $line->type );
		$this->assertSame( (string) $b, (string) $line->location_id );
		$this->assertEquals( array( 15, -2, 13 ), array( (float) $line->qty_before, (float) $line->qty_change, (float) $line->qty_after ) );

		$this->adjust( $p, 'add', 4, 0 );
		$this->assertSame(
			array(
				$a => 14.0,
				$b => 3.0,
			),
			MultiLocations::slices( $p ),
			'No location: its default.'
		);
		$this->assertSame( (string) $a, (string) $this->lastLine( $p )->location_id );

		$this->adjust( $p, 'set', 8, $b );
		$this->assertSame( 8.0, MultiLocations::slices( $p )[ $b ], 'Set at a location sets that location.' );
		$this->assertEquals( 22, $this->stock( $p ) );

		$plan = AdjustmentService::plan(
			array(
				'mode'     => 'set',
				'reason'   => 'count-correction',
				'location' => $b,
				'lines'    => array(
					array(
						'product_id' => $p,
						'qty'        => 6,
					),
				),
			),
			get_current_user_id()
		);
		$this->assertEquals( array( 8, -2 ), array( $plan['lines'][0]['current'], $plan['lines'][0]['change'] ), 'The plan works from the location\'s stock.' );

		// A product that does not use locations still goes through WooCommerce.
		$plain = $this->product( 'SIA int plain', 5 );
		$this->adjust( $plain, 'remove', 1, 0 );
		$this->assertEquals( 4, $this->stock( $plain ) );
		$this->assertNull( $this->lastLine( $plain )->location_id );
	}

	/**
	 * The plugin's order movements become sale and cancel lines with the
	 * order, item and location.
	 */
	public function test_order_movements() {
		list( $p, , $b ) = $this->locationProduct();
		$order           = wc_create_order();
		$item            = $order->get_item( $order->add_product( wc_get_product( $p ), 2 ) );
		$order->save();
		$this->orders[] = $order;

		\EXT_MIM\Services\StockMovementService::adjust( $p, $b, -2, 'order_placed', array( 'order_id' => $order->get_id() ) );
		$line = $this->lastLine( $p );
		$this->assertSame( 'sale', $line->type );
		$this->assertSame( 'multi_locations', $line->source );
		$this->assertSame( (string) $order->get_id(), (string) $line->order_id );
		$this->assertSame( (string) $item->get_id(), (string) $line->order_item_id );
		$this->assertSame( (string) $b, (string) $line->location_id );
		$this->assertEquals( -2, $line->qty_change );

		\EXT_MIM\Services\StockMovementService::adjust( $p, $b, 2, 'order_cancelled', array( 'order_id' => $order->get_id() ) );
		$this->assertSame( 'cancel', $this->lastLine( $p )->type );
		\EXT_MIM\Services\StockMovementService::adjust(
			$p,
			$b,
			-1,
			'manual_adjust',
			array(
				'order_id' => $order->get_id(),
				'note'     => 'Location assigned',
			)
		);
		$this->assertSame( 'order_edit', $this->lastLine( $p )->type );
	}

	/**
	 * Transfers: paired lines under one event, totals unchanged.
	 */
	public function test_transfers() {
		list( $p, $a, $b ) = $this->locationProduct();

		$result = TransferService::transfer( $p, $a, $b, 4, 'Back room to shop', get_current_user_id() );
		$this->assertIsArray( $result );
		$this->assertSame(
			array(
				$a => 6.0,
				$b => 9.0,
			),
			MultiLocations::slices( $p )
		);
		$this->assertEquals( 15, $this->stock( $p ), 'The total does not change.' );

		global $wpdb;
		$out = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE id = %d', $result['out'] ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$in  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . ' WHERE id = %d', $result['in'] ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertSame( array( 'transfer_out', 'transfer_in' ), array( $out->type, $in->type ) );
		$this->assertSame( array( (string) $a, (string) $b ), array( (string) $out->location_id, (string) $in->location_id ) );
		$this->assertNotEmpty( $out->event_id );
		$this->assertSame( $out->event_id, $in->event_id, 'One event.' );
		$this->assertEquals( array( 15, 11, 11, 15 ), array( (float) $out->qty_before, (float) $out->qty_after, (float) $in->qty_before, (float) $in->qty_after ) );
		$this->assertSame( 'Back room to shop', $in->note );
		$this->assertSame( 2, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Ledger::tableName() . ' WHERE product_id = %d AND created_at >= %s', $p, $this->started ) ), 'No other line: the moves themselves are not recorded twice.' ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.

		$this->assertSame( 'ext_sia_transfer_short', TransferService::transfer( $p, $a, $b, 7, '', 1 )->get_error_code() );
		$this->assertSame( 'ext_sia_transfer_locations', TransferService::transfer( $p, $a, $a, 1, '', 1 )->get_error_code() );
		$this->assertSame( 'ext_sia_transfer_product', TransferService::transfer( $this->product( 'SIA int plain', 3 ), $a, $b, 1, '', 1 )->get_error_code() );

		$request = new \WP_REST_Request( 'POST', '/ext-sia/v1/transfers' );
		$request->set_body_params(
			array(
				'product_id' => $p,
				'from'       => $b,
				'to'         => $a,
				'qty'        => 1,
			)
		);
		$this->assertSame( 201, rest_do_request( $request )->get_status() );
		$list = new \WP_REST_Request( 'GET', '/ext-sia/v1/locations' );
		$list->set_query_params( array( 'product' => $p ) );
		$stock = wp_list_pluck( rest_do_request( $list )->get_data(), 'stock', 'id' );
		$this->assertEquals( 7, $stock[ $a ] );
		$this->assertEquals( 8, $stock[ $b ] );
		$this->assertSame( get_the_title( $b ), apply_filters( 'ext_sia_location_label', 'x', $b ) );
	}

	/**
	 * One save that changes two locations becomes two lines.
	 */
	public function test_save_of_several_locations_splits_the_line() {
		list( $p, $a, $b )         = $this->locationProduct();
		$default                   = \EXT_MIM\Models\ProductInventoryModel::getDefault( $p );
		$rows                      = \EXT_MIM\Models\ProductInventoryModel::getRows( $p );
		$default['quantity']       = 12;
		$rows[0]['stock_quantity'] = 1;
		\EXT_MIM\Models\ProductInventoryModel::save( $p, true, $default, $rows );
		\EXT_MIM\Services\ProductInventoryService::syncWooStock( $p, true, $default, $rows );

		global $wpdb;
		$lines = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . " WHERE product_id = %d AND created_at >= %s AND type <> 'setting' ORDER BY id", $p, $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$this->assertCount( 2, $lines );
		$by = array();
		foreach ( $lines as $line ) {
			$by[ (int) $line->location_id ] = (float) $line->qty_change;
		}
		$this->assertEquals(
			array(
				$a => 2,
				$b => -4,
			),
			$by
		);
		$this->assertEquals( (float) $lines[0]->qty_after, (float) $lines[1]->qty_before, 'Chained.' );
		$this->assertEquals( 13, (float) $lines[1]->qty_after );
		$this->assertSame( $lines[0]->event_id, $lines[1]->event_id );
	}

	/**
	 * A count at a location covers the products there, expects their stock
	 * there and applies there.
	 */
	public function test_count_at_location() {
		list( $p, $a, $b ) = $this->locationProduct();
		$elsewhere         = $this->product( 'SIA int elsewhere', 3 );
		\EXT_MIM\Models\ProductInventoryModel::save(
			$elsewhere,
			true,
			array(
				'quantity'    => 3,
				'location_id' => $a,
			),
			array()
		);

		$count = CountSession::create(
			array(
				'kind'  => 'full',
				'scope' => array( 'location' => $b ),
			),
			get_current_user_id()
		);
		$this->assertSame( (string) $b, (string) $count->location_id );
		$ids = wp_list_pluck( CountSession::lines( $count->id )['items'], 'product_id' );
		$this->assertContains( $p, array_map( 'intval', $ids ) );
		$this->assertNotContains( $elsewhere, array_map( 'intval', $ids ), 'Not stocked at B.' );

		$settings = get_option( \EXT_SIA\Etc\Configs::EXT_SETTINGS_KEY, null );
		update_option( \EXT_SIA\Etc\Configs::EXT_SETTINGS_KEY, array( 'counts' => array( 'recount_enabled' => false ) ) );
		try {
			CountSession::open( $count->id );
			CountSession::scan(
				$count->id,
				get_current_user_id(),
				array(
					'product_id' => $p,
					'qty'        => 2,
					'mode'       => 'set',
				)
			);
			$line = null;
			foreach ( CountSession::lines( $count->id )['items'] as $l ) {
				if ( (int) $l->product_id === $p ) {
					$line = $l;
				}
			}
			$this->assertEquals( 5, $line->expected_at_count, 'Expected: stock at B, not the total 15.' );
			CountSession::finish( $count->id );
			CountSession::approve( $count->id, get_current_user_id(), array( 'accept' => 'all' ) );
			$this->assertSame( 'applied', CountApplier::apply( $count->id, get_current_user_id() )->status );
		} finally {
			if ( null === $settings ) {
				delete_option( \EXT_SIA\Etc\Configs::EXT_SETTINGS_KEY );
			} else {
				update_option( \EXT_SIA\Etc\Configs::EXT_SETTINGS_KEY, $settings );
			}
		}
		$this->assertSame(
			array(
				$a => 10.0,
				$b => 2.0,
			),
			MultiLocations::slices( $p )
		);
		$last = $this->lastLine( $p );
		$this->assertSame( 'count', $last->type );
		$this->assertSame( (string) $b, (string) $last->location_id );
		$this->assertEquals( -3, $last->qty_change );
	}

	/**
	 * Subscription orders link their stock lines to the subscription.
	 */
	public function test_subscription_link() {
		if ( ! function_exists( 'wcs_create_subscription' ) ) {
			$this->markTestSkipped( 'WooCommerce Subscriptions is not active.' );
		}
		$id    = $this->product( 'SIA int sub', 5 );
		$order = wc_create_order( array( 'customer_id' => $this->adminId() ) );
		$order->add_product( wc_get_product( $id ), 1 );
		$order->save();
		$this->orders[] = $order;
		$sub            = wcs_create_subscription(
			array(
				'order_id'         => $order->get_id(),
				'customer_id'      => $this->adminId(),
				'billing_period'   => 'month',
				'billing_interval' => 1,
			)
		);
		$this->assertNotWPError( $sub );
		$this->orders[] = $sub;

		$line = OrderItemLinks::link(
			array(
				'type'     => 'sale',
				'order_id' => $order->get_id(),
			)
		);
		$this->assertSame( 'subscription', $line['ref_type'] );
		$this->assertSame( $sub->get_id(), $line['ref_id'] );

		$plain = wc_create_order();
		$plain->save();
		$this->orders[] = $plain;
		$this->assertArrayNotHasKey(
			'ref_type',
			OrderItemLinks::link(
				array(
					'type'     => 'sale',
					'order_id' => $plain->get_id(),
				)
			),
			'An order without a subscription.'
		);
		$this->assertSame(
			'count',
			OrderItemLinks::link(
				array(
					'type'     => 'sale',
					'order_id' => $order->get_id(),
					'ref_type' => 'count',
				)
			)['ref_type'],
			'A reference already set is kept.'
		);
	}

	/**
	 * Without an integration, the stock changer is WooCommerce's.
	 */
	public function test_stock_changer_default() {
		$id = $this->product( 'SIA int default', 4 );
		StockChanger::change( wc_get_product( $id ), 'decrease', 1 );
		$this->assertEquals( 3, $this->stock( $id ) );
		$this->assertEquals( 3, StockChanger::stockAt( $id, null ) );
		// The site may have its own storage locations (the owner's "warehouse").
		if ( ! MultiLocations::active() && array() === \EXT_SIA\Services\Locations\OwnLocations::all() ) {
			$this->assertSame( array(), StockChanger::locations() );
		}
	}

	/**
	 * P with 10 at A (default) and 5 at B.
	 *
	 * @return int[] P, A, B.
	 */
	private function locationProduct() {
		if ( ! MultiLocations::active() ) {
			$this->markTestSkipped( 'Multi Locations Inventory Management is not active.' );
		}
		$a       = $this->location( 'SIA test location A' );
		$b       = $this->location( 'SIA test location B' );
		$p       = $this->product( 'SIA int P', 0 );
		$default = array(
			'quantity'    => 10,
			'location_id' => $a,
		);
		$rows    = array(
			array(
				'location_id'    => $b,
				'stock_quantity' => 5,
			),
		);
		\EXT_MIM\Models\ProductInventoryModel::save( $p, true, $default, $rows );
		\EXT_MIM\Services\ProductInventoryService::syncWooStock( $p, true, $default, $rows );
		global $wpdb;
		$wpdb->delete( Ledger::tableName(), array( 'product_id' => $p ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		MultiLocations::forget( $p );
		StockCaptureController::reset();
		EventGrouper::flush();
		$this->started = gmdate( 'Y-m-d H:i:s', time() - 1 );
		$this->assertEquals( 15, $this->stock( $p ) );
		return array( $p, $a, $b );
	}

	/**
	 * A location post.
	 *
	 * @param string $name Name.
	 * @return int
	 */
	private function location( $name ) {
		$id            = wp_insert_post(
			array(
				'post_type'   => 'ext_mim_location',
				'post_status' => 'publish',
				'post_title'  => $name,
			)
		);
		$this->posts[] = $id;
		return $id;
	}

	/**
	 * Adjustment, applied now.
	 *
	 * @param int    $id       Product.
	 * @param string $mode     add, remove or set.
	 * @param float  $qty      Quantity.
	 * @param int    $location Location (0 = default).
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

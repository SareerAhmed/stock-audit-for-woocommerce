<?php
/**
 * Module 3 tests: reasons and manual-change prompts (SPEC 7.2).
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Integration;

// phpcs:disable WordPress.Security.NonceVerification.Missing -- Tests build $_POST themselves; the code under test verifies the nonces.

use EXT_SIA\Controllers\ProductController;
use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Etc\Configs;
use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Models\Reasons;
use EXT_SIA\Services\Reasons\ReasonPolicy;
use EXT_SIA\Services\Reasons\ReasonRepository;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Reasons, the reason policy, and each place a manual change can carry a reason.
 */
class ReasonsTest extends TestCase {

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
	 * Reason ids created by tests.
	 *
	 * @var int[]
	 */
	private $reasons = array();

	/**
	 * User ids to delete.
	 *
	 * @var int[]
	 */
	private $users = array();

	/**
	 * Attachment ids to delete.
	 *
	 * @var int[]
	 */
	private $attachments = array();

	/**
	 * Settings before the test.
	 *
	 * @var mixed
	 */
	private $savedSettings;

	/**
	 * Fresh state, admin user, default settings.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		$this->started       = current_time( 'mysql', true );
		$this->savedSettings = get_option( Configs::EXT_SETTINGS_KEY, null );
		delete_option( Configs::EXT_SETTINGS_KEY );
		ReasonRepository::flush();
		ReasonRepository::seedDefaults();
		StockCaptureController::reset();
		ProductController::reset();
		wp_set_current_user( $this->adminId() );
		$_POST    = array();
		$_REQUEST = array();
	}

	/**
	 * Removes what the test created.
	 *
	 * @return void
	 */
	protected function tear_down() {
		global $wpdb;
		$_POST                     = array();
		$_REQUEST                  = array();
		$GLOBALS['current_screen'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Undo set_current_screen() from adminScreen().
		StockCaptureController::reset();
		ProductController::reset();
		remove_all_filters( 'ext_sia_reason_required' );
		remove_all_filters( 'ext_sia_block_redirect' );
		remove_all_filters( 'wp_die_handler' );
		foreach ( array_reverse( $this->products ) as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$product->delete( true );
			}
			$wpdb->delete( Ledger::tableName(), array( 'product_id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		// Price history of products (and their variations) deleted above, written during this test.
		$wpdb->query( $wpdb->prepare( 'DELETE h FROM ' . PriceHistory::tableName() . " h LEFT JOIN {$wpdb->posts} p ON p.ID = h.product_id WHERE p.ID IS NULL AND h.created_at >= %s", $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$wpdb->query( 'DELETE e FROM ' . Events::tableName() . ' e LEFT JOIN ' . Ledger::tableName() . ' l ON l.event_id = e.id WHERE l.id IS NULL' ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( $this->reasons as $id ) {
			$wpdb->delete( Reasons::tableName(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( $this->attachments as $id ) {
			wp_delete_attachment( $id, true );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->users as $id ) {
			wp_delete_user( $id );
		}
		ReasonRepository::flush();
		if ( null === $this->savedSettings ) {
			delete_option( Configs::EXT_SETTINGS_KEY );
		} else {
			update_option( Configs::EXT_SETTINGS_KEY, $this->savedSettings );
		}
		// Event rows written during this test that no longer have any ledger line.
		$wpdb->query( $wpdb->prepare( 'DELETE e FROM ' . Events::tableName() . ' e LEFT JOIN ' . Ledger::tableName() . ' l ON l.event_id = e.id WHERE l.id IS NULL AND e.created_at >= %s', $this->started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		parent::tear_down();
	}

	/*
	 * ------------------------------------------------------------------
	 * Reason list.
	 * ------------------------------------------------------------------
	 */

	/**
	 * The 11 SPEC reasons are seeded with direction and shrinkage, once.
	 *
	 * @return void
	 */
	public function test_default_reasons_are_seeded_once() {
		$this->assertSame( 0, ReasonRepository::seedDefaults(), 'Seeding again adds nothing.' );
		$slugs = array( 'damaged', 'lost', 'theft', 'count-correction', 'received', 'customer-return', 'supplier-return', 'sample', 'promotion-donation', 'expired', 'internal-use' );
		foreach ( $slugs as $slug ) {
			$this->assertNotNull( ReasonRepository::findBySlug( $slug ), $slug . ' missing' );
		}
		$this->assertSame( 'out', ReasonRepository::findBySlug( 'theft' )->direction );
		$this->assertEquals( 1, ReasonRepository::findBySlug( 'theft' )->is_shrinkage );
		$this->assertSame( 'in', ReasonRepository::findBySlug( 'received' )->direction );
		$this->assertEquals( 0, ReasonRepository::findBySlug( 'received' )->is_shrinkage );
		$this->assertSame( 'either', ReasonRepository::findBySlug( 'count-correction' )->direction );
	}

	/**
	 * Custom reasons: all fields, unique names, valid direction.
	 *
	 * @return void
	 */
	public function test_custom_reason_fields_and_validation() {
		$id  = $this->reason(
			array(
				'label'          => 'Water leak',
				'direction'      => 'out',
				'is_shrinkage'   => true,
				'note_required'  => true,
				'photo_required' => true,
			)
		);
		$row = ReasonRepository::find( $id );
		$this->assertSame( 'water-leak', $row->slug );
		$this->assertEquals( 1, $row->is_shrinkage );
		$this->assertEquals( 1, $row->note_required );
		$this->assertEquals( 1, $row->photo_required );
		$this->assertSame( 'active', $row->status );

		$duplicate = ReasonRepository::create( array( 'label' => 'Water leak' ) );
		$this->assertSame( 'ext_sia_reason_exists', $duplicate->get_error_code() );
		$this->assertSame(
			'ext_sia_reason_invalid',
			ReasonRepository::create(
				array(
					'label'     => 'X',
					'direction' => 'sideways',
				)
			)->get_error_code()
		);
		$this->assertSame( 'ext_sia_reason_invalid', ReasonRepository::create( array( 'label' => '  ' ) )->get_error_code() );
	}

	/**
	 * Used reasons can be archived, not deleted; unused ones can be deleted.
	 *
	 * @return void
	 */
	public function test_used_reason_is_archived_not_deleted() {
		$unused = $this->reason( array( 'label' => 'Unused reason' ) );
		$this->assertTrue( ReasonRepository::delete( $unused ) );
		$this->assertNull( ReasonRepository::find( $unused ) );

		$used    = $this->reason( array( 'label' => 'Used reason' ) );
		$product = $this->product( 10 );
		\EXT_SIA\Services\Ledger\RequestContext::with(
			array( 'reason_id' => $used ),
			function () use ( $product ) {
				wc_update_product_stock( $product, 1, 'decrease' );
			}
		);
		$this->assertTrue( ReasonRepository::isUsed( $used ) );
		$this->assertSame( 'ext_sia_reason_in_use', ReasonRepository::delete( $used )->get_error_code() );
		$this->assertTrue( ReasonRepository::archive( $used ) );

		$active_ids = wp_list_pluck( ReasonRepository::all( 'active' ), 'id' );
		$this->assertNotContains( (string) $used, array_map( 'strval', $active_ids ) );
		$this->assertSame(
			'ext_sia_reason_invalid',
			ReasonPolicy::validate(
				array(
					'reason' => $used,
					'change' => -1,
				)
			)->get_error_code()
		);
	}

	/*
	 * ------------------------------------------------------------------
	 * Policy.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Required per role on screens (default: administrator, shop manager);
	 * not on REST/CLI; the filter can change it.
	 *
	 * @return void
	 */
	public function test_reason_required_per_role_and_filter() {
		$admin  = $this->adminId();
		$editor = $this->user( 'editor' );

		$this->assertTrue( ReasonPolicy::isRequired( $admin, 'product_screen' ) );
		$this->assertTrue( ReasonPolicy::isRequired( $admin, 'bulk_edit' ) );
		$this->assertFalse( ReasonPolicy::isRequired( $editor, 'product_screen' ) );
		$this->assertFalse( ReasonPolicy::isRequired( $admin, 'rest' ) );
		$this->assertFalse( ReasonPolicy::isRequired( $admin, 'cli' ) );

		add_filter(
			'ext_sia_reason_required',
			function ( $required, $user_id, $context ) {
				return 'rest' === $context ? true : $required;
			},
			10,
			3
		);
		$this->assertTrue( ReasonPolicy::isRequired( $admin, 'rest' ) );
	}

	/**
	 * Direction, note and photo rules; no reason needed when nothing changes.
	 *
	 * @return void
	 */
	public function test_validate_rules() {
		$this->assertIsArray( ReasonPolicy::validate( array( 'change' => 0 ) ) );
		$this->assertSame( 'ext_sia_reason_required', ReasonPolicy::validate( array( 'change' => -1 ) )->get_error_code() );
		$this->assertSame(
			'ext_sia_reason_direction',
			ReasonPolicy::validate(
				array(
					'reason' => 'received',
					'change' => -2,
				)
			)->get_error_code()
		);
		$this->assertSame(
			'ext_sia_reason_direction',
			ReasonPolicy::validate(
				array(
					'reason' => 'damaged',
					'change' => 2,
				)
			)->get_error_code()
		);
		$this->assertIsArray(
			ReasonPolicy::validate(
				array(
					'reason' => 'count-correction',
					'change' => 2,
				)
			)
		);

		$strict = $this->reason(
			array(
				'label'          => 'Strict reason',
				'direction'      => 'out',
				'note_required'  => true,
				'photo_required' => true,
			)
		);
		$this->assertSame(
			'ext_sia_note_required',
			ReasonPolicy::validate(
				array(
					'reason' => $strict,
					'change' => -1,
				)
			)->get_error_code()
		);
		$this->assertSame(
			'ext_sia_photo_required',
			ReasonPolicy::validate(
				array(
					'reason' => $strict,
					'change' => -1,
					'note'   => 'x',
				)
			)->get_error_code()
		);
		$this->assertStringContainsString(
			'product screen',
			ReasonPolicy::validate(
				array(
					'reason'      => $strict,
					'change'      => -1,
					'note'        => 'x',
					'allow_photo' => false,
				)
			)->get_error_message()
		);

		$image = $this->image();
		$clean = ReasonPolicy::validate(
			array(
				'reason'        => 'strict-reason',
				'change'        => -1,
				'note'          => '<b>Broken</b> shelf',
				'attachment_id' => $image,
			)
		);
		$this->assertSame( $strict, $clean['reason_id'] );
		$this->assertSame( 'Broken shelf', $clean['note'] );
		$this->assertSame( $image, $clean['attachment_id'] );
	}

	/*
	 * ------------------------------------------------------------------
	 * Product screen.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Saving a product with changed stock and no reason saves nothing.
	 *
	 * @return void
	 */
	public function test_product_screen_without_reason_saves_nothing() {
		$product = $this->product( 10 );
		$this->adminScreen();
		$_POST = $this->productForm( $product->get_id(), array( '_stock' => '4' ) );

		$blocked = null;
		add_filter(
			'ext_sia_block_redirect',
			function () {
				throw new \RuntimeException( 'blocked' );
			}
		);
		try {
			wp_update_post(
				array(
					'ID'         => $product->get_id(),
					'post_title' => 'Renamed while blocked',
				)
			);
		} catch ( \RuntimeException $e ) {
			$blocked = $e->getMessage();
		}

		$this->assertSame( 'blocked', $blocked );
		$this->assertSame( 'SIA reason product', get_post( $product->get_id() )->post_title, 'Post not saved.' );
		$this->assertEquals( 10, wc_get_product( $product->get_id() )->get_stock_quantity(), 'Stock not saved.' );
		$this->assertCount( 0, $this->lines( $product->get_id() ) );
		$this->assertSame( 'ext_sia_reason_required', ProductController::checkProductForm( $product->get_id(), $_POST )->get_error_code() );
		if ( class_exists( '\WC_Admin_Meta_Boxes' ) ) {
			$this->assertStringStartsWith( 'The product was not saved.', (string) end( \WC_Admin_Meta_Boxes::$meta_box_errors ), 'B17: the message says nothing was saved.' );
			\WC_Admin_Meta_Boxes::$meta_box_errors = array();
		}
	}

	/**
	 * With a reason, the product screen save records reason and note on the line.
	 *
	 * @return void
	 */
	public function test_product_screen_reason_reaches_ledger() {
		$product = $this->product( 10 );
		$_POST   = $this->productForm(
			$product->get_id(),
			array(
				'_stock'              => '7',
				'ext_sia_reason'      => (string) ReasonRepository::findBySlug( 'theft' )->id,
				'ext_sia_reason_note' => 'Shelf 4 empty',
			)
		);
		$this->assertIsArray( ProductController::checkProductForm( $product->get_id(), $_POST ) );

		do_action( 'woocommerce_admin_process_product_object', $product );
		$product->set_stock_quantity( 7 );
		$product->save();

		$lines = $this->lines( $product->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'product_screen', $lines[0]->source );
		$this->assertEquals( ReasonRepository::findBySlug( 'theft' )->id, $lines[0]->reason_id );
		$this->assertSame( 'Shelf 4 empty', $lines[0]->note );
	}

	/**
	 * A user whose role does not need a reason can save without one.
	 *
	 * @return void
	 */
	public function test_role_without_requirement_saves_without_reason() {
		$product = $this->product( 10 );
		wp_set_current_user( $this->user( 'shop_manager' ) );
		update_option(
			Configs::EXT_SETTINGS_KEY,
			array( 'reasons_and_approvals' => array( 'reason_required_roles' => array( 'value' => array( 'administrator' ) ) ) )
		);
		$this->assertIsArray( ProductController::checkProductForm( $product->get_id(), $this->productForm( $product->get_id(), array( '_stock' => '3' ) ) ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * Variations.
	 * ------------------------------------------------------------------
	 */

	/**
	 * A variation stock change without a reason is not saved; with one, it is
	 * recorded with the reason.
	 *
	 * @return void
	 */
	public function test_variation_reason() {
		if ( ! class_exists( '\WC_Admin_Meta_Boxes' ) ) {
			require_once WC_ABSPATH . 'includes/admin/class-wc-admin-meta-boxes.php';
		}
		$variation = $this->variation( 8 );
		$_POST     = array(
			'security'                => wp_create_nonce( 'save-variations' ),
			'variable_manage_stock'   => array( 0 => 'on' ),
			'variable_stock'          => array( 0 => '5' ),
			'variable_original_stock' => array( 0 => '8' ),
		);

		$variation->set_stock_quantity( 5 );
		do_action( 'woocommerce_admin_process_variation_object', $variation, 0 );
		$variation->save();
		do_action( 'woocommerce_save_product_variation', $variation->get_id(), 0 );

		$this->assertEquals( 8, wc_get_product( $variation->get_id() )->get_stock_quantity(), 'Stock change dropped.' );
		$this->assertCount( 0, $this->lines( $variation->get_id() ) );
		$this->assertNotEmpty( \WC_Admin_Meta_Boxes::$meta_box_errors );
		\WC_Admin_Meta_Boxes::$meta_box_errors = array();

		$variation                         = wc_get_product( $variation->get_id() );
		$_POST['ext_sia_variation_reason'] = array( 0 => 'lost' );
		$_POST['ext_sia_variation_note']   = array( 0 => 'Not found in bin' );
		$variation->set_stock_quantity( 5 );
		do_action( 'woocommerce_admin_process_variation_object', $variation, 0 );
		$variation->save();
		do_action( 'woocommerce_save_product_variation', $variation->get_id(), 0 );

		$lines = $this->lines( $variation->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertEquals( ReasonRepository::findBySlug( 'lost' )->id, $lines[0]->reason_id );
		$this->assertSame( 'Not found in bin', $lines[0]->note );
		$this->assertSame( 'variation_screen', $lines[0]->source );
	}

	/*
	 * ------------------------------------------------------------------
	 * Quick and bulk edit.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Quick edit without a reason stops before WordPress saves.
	 *
	 * @return void
	 */
	public function test_quick_edit_without_reason_is_stopped() {
		$product = $this->product( 10 );
		$_POST   = array(
			'_inline_edit'  => wp_create_nonce( 'inlineeditnonce' ),
			'post_ID'       => (string) $product->get_id(),
			'_manage_stock' => '1',
			'_stock'        => '6',
		);
		add_filter(
			'wp_die_handler',
			function () {
				return function ( $message ) {
					throw new \RuntimeException( esc_html( (string) $message ) );
				};
			}
		);

		$message = '';
		try {
			ProductController::guardQuickEdit();
		} catch ( \RuntimeException $e ) {
			$message = $e->getMessage();
		}
		$this->assertStringContainsString( 'Choose a reason', $message );

		$_POST['ext_sia_reason'] = (string) ReasonRepository::findBySlug( 'sample' )->id;
		ProductController::guardQuickEdit(); // No exception now.
		$this->assertIsArray( ProductController::checkQuickEdit( $product->get_id(), $_POST ) );
	}

	/**
	 * Quick edit with a reason: the line carries it.
	 *
	 * @return void
	 */
	public function test_quick_edit_reason_reaches_ledger() {
		$product                                  = $this->product( 10 );
		$_POST                                    = array(
			'_inline_edit'           => wp_create_nonce( 'inlineeditnonce' ),
			'woocommerce_quick_edit' => '1',
			'ext_sia_reason'         => 'sample',
			'ext_sia_reason_note'    => 'Trade fair',
		);
		$_REQUEST['woocommerce_quick_edit']       = '1';
		$_REQUEST['woocommerce_quick_edit_nonce'] = wp_create_nonce( 'woocommerce_quick_edit_nonce' );
		do_action( 'woocommerce_product_bulk_and_quick_edit', $product->get_id(), get_post( $product->get_id() ) );
		$product->set_stock_quantity( 9 );
		$product->save();

		$lines = $this->lines( $product->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'quick_edit', $lines[0]->source );
		$this->assertEquals( ReasonRepository::findBySlug( 'sample' )->id, $lines[0]->reason_id );
		$this->assertSame( 'Trade fair', $lines[0]->note );
	}

	/**
	 * Bulk edit: increase/decrease need a reason of the right direction;
	 * "set to" accepts any reason; a blocked bulk edit leaves a notice.
	 *
	 * @return void
	 */
	public function test_bulk_edit_rules_and_notice() {
		$this->assertSame(
			'ext_sia_reason_required',
			ProductController::checkBulkEdit(
				array(
					'change_stock' => '2',
					'_stock'       => '5',
				)
			)->get_error_code()
		);
		$this->assertSame(
			'ext_sia_reason_direction',
			ProductController::checkBulkEdit(
				array(
					'change_stock'   => '3',
					'_stock'         => '5',
					'ext_sia_reason' => 'received',
				)
			)->get_error_code()
		);
		$this->assertIsArray(
			ProductController::checkBulkEdit(
				array(
					'change_stock'   => '1',
					'_stock'         => '5',
					'ext_sia_reason' => 'received',
				)
			)
		);
		$this->assertIsArray( ProductController::checkBulkEdit( array( 'change_stock' => '' ) ), 'No stock change, no reason needed.' );

		$_REQUEST = array(
			'_wpnonce'     => wp_create_nonce( 'bulk-posts' ),
			'bulk_edit'    => 'Update',
			'post_type'    => 'product',
			'change_stock' => '2',
			'_stock'       => '5',
		);
		add_filter( 'ext_sia_block_redirect', '__return_false' );
		ProductController::guardBulkEdit();
		$key = ProductController::BULK_NOTICE . get_current_user_id();
		$this->assertNotEmpty( get_transient( $key ) );
		ob_start();
		ProductController::bulkNotice();
		$this->assertStringContainsString( 'Bulk edit was not saved', ob_get_clean() );
		$this->assertFalse( get_transient( $key ), 'Notice shown once.' );
	}

	/*
	 * ------------------------------------------------------------------
	 * REST and WP-CLI.
	 * ------------------------------------------------------------------
	 */

	/**
	 * REST product update with ext_sia_reason / ext_sia_note; wrong reasons are rejected
	 * and nothing is saved.
	 *
	 * @return void
	 */
	public function test_rest_product_update_with_reason() {
		$product = $this->product( 10 );

		$response = $this->restPut(
			$product->get_id(),
			array(
				'stock_quantity' => 12,
				'ext_sia_reason' => 'damaged',
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'ext_sia_reason_direction', $response->get_data()['code'] );
		$this->assertEquals( 10, wc_get_product( $product->get_id() )->get_stock_quantity() );

		$response = $this->restPut(
			$product->get_id(),
			array(
				'stock_quantity' => 12,
				'ext_sia_reason' => 'customer-return',
				'ext_sia_note'   => 'RMA 88',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$lines = $this->lines( $product->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertEquals( ReasonRepository::findBySlug( 'customer-return' )->id, $lines[0]->reason_id );
		$this->assertSame( 'RMA 88', $lines[0]->note );

		// No reason is fine for REST by default.
		$this->assertSame( 200, $this->restPut( $product->get_id(), array( 'stock_quantity' => 11 ) )->get_status() );
		// Unless the filter requires one.
		add_filter( 'ext_sia_reason_required', '__return_true' );
		$response = $this->restPut( $product->get_id(), array( 'stock_quantity' => 10 ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertEquals( 11, wc_get_product( $product->get_id() )->get_stock_quantity() );
	}

	/**
	 * WP-CLI: `wp wc product update --ext_sia_reason --ext_sia_note` (a real command).
	 *
	 * @return void
	 */
	public function test_wp_cli_update_with_reason() {
		$wp = trim( (string) shell_exec( 'command -v wp 2>/dev/null' ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Test runs WP-CLI in a separate process.
		if ( '' === $wp ) {
			$this->markTestSkipped( 'WP-CLI not installed.' );
		}
		$product = $this->product( 10 );
		$command = escapeshellarg( $wp ) . ' --path=' . escapeshellarg( ABSPATH ) . ' wc product update ' . (int) $product->get_id()
			. ' --stock_quantity=4 --ext_sia_reason=expired --ext_sia_note=' . escapeshellarg( 'Batch 12 expired' ) . ' --user=' . (int) $this->adminId() . ' 2>&1';
		exec( $command, $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- Test runs WP-CLI in a separate process.
		$this->assertSame( 0, $status, implode( "\n", $output ) );

		$lines = $this->lines( $product->get_id() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'cli', $lines[0]->type );
		$this->assertEquals( ReasonRepository::findBySlug( 'expired' )->id, $lines[0]->reason_id );
		$this->assertSame( 'Batch 12 expired', $lines[0]->note );
	}

	/**
	 * The ext-sia/v1/reasons routes: list, create, archive, refuse delete of a used reason,
	 * and permissions.
	 *
	 * @return void
	 */
	public function test_reasons_rest_endpoints() {
		$list = rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/reasons' ) );
		$this->assertSame( 200, $list->get_status() );
		$this->assertContains( 'damaged', wp_list_pluck( $list->get_data(), 'slug' ) );

		$create = new \WP_REST_Request( 'POST', '/ext-sia/v1/reasons' );
		$create->set_body_params(
			array(
				'label'     => 'Mould',
				'direction' => 'out',
			)
		);
		$created = rest_do_request( $create );
		$this->assertSame( 201, $created->get_status() );
		$id              = $created->get_data()['id'];
		$this->reasons[] = $id;

		$product = $this->product( 5 );
		\EXT_SIA\Services\Ledger\RequestContext::with(
			array( 'reason_id' => $id ),
			function () use ( $product ) {
				wc_update_product_stock( $product, 1, 'decrease' );
			}
		);
		$delete = rest_do_request( new \WP_REST_Request( 'DELETE', '/ext-sia/v1/reasons/' . $id ) );
		$this->assertSame( 409, $delete->get_status() );

		$archive = new \WP_REST_Request( 'PATCH', '/ext-sia/v1/reasons/' . $id );
		$archive->set_body_params( array( 'status' => 'archived' ) );
		$this->assertSame( 'archived', rest_do_request( $archive )->get_data()['status'] );

		wp_set_current_user( $this->user( 'customer' ) );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/reasons' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( $create )->get_status() );

		wp_set_current_user( $this->user( 'ext_sia_stock_counter' ) );
		$this->assertSame( 200, rest_do_request( new \WP_REST_Request( 'GET', '/ext-sia/v1/reasons' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( $create )->get_status() );
	}

	/**
	 * A reason belongs to the quantity line, not to the setting line it causes.
	 *
	 * @return void
	 */
	public function test_setting_lines_do_not_carry_reason() {
		$product = $this->product( 2 );
		\EXT_SIA\Services\Ledger\RequestContext::with(
			array(
				'reason_id' => ReasonRepository::findBySlug( 'lost' )->id,
				'note'      => 'Gone',
			),
			function () use ( $product ) {
				wc_update_product_stock( $product, 2, 'decrease' );
			}
		);
		global $wpdb;
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT type, reason_id, note FROM ' . Ledger::tableName() . ' WHERE product_id = %d ORDER BY id', $product->get_id() ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		$types = wp_list_pluck( $rows, 'type' );
		$this->assertContains( 'setting', $types, 'Going to 0 changes the stock status.' );
		foreach ( $rows as $row ) {
			if ( 'setting' === $row->type ) {
				$this->assertNull( $row->reason_id );
				$this->assertNull( $row->note );
			} else {
				$this->assertNotNull( $row->reason_id );
			}
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Creates a simple product and clears its creation lines.
	 *
	 * @param float $qty Stock.
	 * @return \WC_Product
	 */
	private function product( $qty ) {
		$product = new \WC_Product_Simple();
		$product->set_name( 'SIA reason product' );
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
	 * Creates a variation with managed stock.
	 *
	 * @param float $qty Stock.
	 * @return \WC_Product_Variation
	 */
	private function variation( $qty ) {
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'SIA reason variable' );
		$parent->save();
		$this->products[] = $parent->get_id();
		$variation        = new \WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '5' );
		$variation->set_manage_stock( true );
		$variation->set_stock_quantity( $qty );
		$variation->save();
		$this->products[] = $variation->get_id();
		$this->clearLines( $variation->get_id() );
		StockCaptureController::reset();
		return wc_get_product( $variation->get_id() );
	}

	/**
	 * Posted product edit form.
	 *
	 * @param int   $id     Product id.
	 * @param array $fields Extra fields.
	 * @return array
	 */
	private function productForm( $id, array $fields ) {
		return array_merge(
			array(
				'_wpnonce'        => wp_create_nonce( 'update-post_' . $id ),
				'action'          => 'editpost',
				'post_ID'         => (string) $id,
				'_manage_stock'   => 'yes',
				'_original_stock' => (string) wc_get_product( $id )->get_stock_quantity(),
			),
			$fields
		);
	}

	/**
	 * Makes is_admin() true.
	 *
	 * @return void
	 */
	private function adminScreen() {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
		set_current_screen( 'product' );
	}

	/**
	 * Creates a reason and remembers it for clean-up.
	 *
	 * @param array $data Reason data.
	 * @return int
	 */
	private function reason( array $data ) {
		$id = ReasonRepository::create( $data );
		$this->assertIsInt( $id );
		$this->reasons[] = $id;
		return $id;
	}

	/**
	 * Creates an image attachment.
	 *
	 * @return int
	 */
	private function image() {
		$id                  = wp_insert_attachment(
			array(
				'post_title'     => 'SIA evidence',
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
			),
			'ext-sia-evidence.png'
		);
		$this->attachments[] = $id;
		return (int) $id;
	}

	/**
	 * Creates a user with a role.
	 *
	 * @param string $role Role.
	 * @return int
	 */
	private function user( $role ) {
		$id            = wp_insert_user(
			array(
				'user_login' => 'ext_sia_test_' . wp_generate_password( 8, false, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => $role,
			)
		);
		$this->users[] = $id;
		return $id;
	}

	/**
	 * PUT /wc/v3/products/{id}.
	 *
	 * @param int   $id   Product id.
	 * @param array $body Body.
	 * @return \WP_REST_Response
	 */
	private function restPut( $id, array $body ) {
		StockCaptureController::reset();
		ProductController::reset();
		$request = new \WP_REST_Request( 'PUT', '/wc/v3/products/' . $id );
		$request->set_body_params( $body );
		return rest_do_request( $request );
	}

	/**
	 * Quantity lines of a product.
	 *
	 * @param int $product_id Product id.
	 * @return object[]
	 */
	private function lines( $product_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Ledger::tableName() . " WHERE product_id = %d AND type <> 'setting' ORDER BY id", $product_id ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
	}

	/**
	 * Removes a product's lines.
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

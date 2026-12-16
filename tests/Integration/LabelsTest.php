<?php
/**
 * Barcode labels: Code 128 encoding, label codes, sources, sheet and PDF.
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\StockCaptureController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Adjustments\AdjustmentService;
use EXT_SIA\Services\Labels\Code128;
use EXT_SIA\Services\Labels\LabelSheet;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class LabelsTest
 */
class LabelsTest extends TestCase {

	use VerifiesLedger;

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
	 * Admin user.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		StockCaptureController::reset();
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		wp_set_current_user( (int) $admins[0] );
	}

	/**
	 * Removes what the test made.
	 *
	 * @return void
	 */
	protected function tear_down() {
		global $wpdb;
		StockCaptureController::reset();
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
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->users as $user_id ) {
			wp_delete_user( $user_id );
		}
		parent::tear_down();
	}

	/**
	 * Symbol values worked out by hand from ISO/IEC 15417: set B text, and
	 * digits in set C with an odd last digit in set B.
	 *
	 * @return void
	 */
	public function test_code128_values_and_widths() {
		// Values: S 51, I 41, A 33, dash 13, 4 is 20, 2 is 18. Check digit is 81.
		$this->assertSame( array( 104, 51, 41, 33, 13, 20, 18, 81, 106 ), Code128::values( 'SIA-42' ) );
		// Pairs 12 and 34 in set C, then Code B and 5 (value 21). Check digit is 54.
		$this->assertSame( array( 105, 12, 34, 100, 21, 54, 106 ), Code128::values( '12345' ) );
		$this->assertSame( array(), Code128::values( 'CAFÉ' ), 'Not printable ASCII.' );
		$this->assertSame( array(), Code128::values( '' ) );

		// Every symbol is 11 modules, the stop symbol 13.
		$this->assertSame( 11 * 8 + 13, array_sum( Code128::widths( 'SIA-42' ) ) );
		$this->assertSame( 11 * 8 + 13 + 20, Code128::modules( 'SIA-42' ) );
		foreach ( Code128::PATTERNS as $value => $pattern ) {
			$this->assertSame( 106 === $value ? 13 : 11, array_sum( str_split( $pattern ) ), 'Symbol ' . $value );
		}
		$this->assertStringStartsWith( '<svg', Code128::svg( 'SIA-42' ) );
	}

	/**
	 * SKU first, then GTIN, then "SIA-<id>"; every printed code scans back
	 * to its product.
	 *
	 * @return void
	 */
	public function test_label_codes_scan_back_to_the_product() {
		$suffix   = strtoupper( wp_generate_password( 6, false, false ) );
		$with_sku = $this->product( 'Label SKU', 'LBL-' . $suffix );
		$no_codes = $this->product( 'Label none', '' );
		$unicode  = $this->product( 'Label unicode', 'ÇA-' . $suffix );
		$too_long = $this->product( 'Label long', str_repeat( 'LONG', 12 ) . $suffix );

		$this->assertSame( 'LBL-' . $suffix, LabelSheet::code( wc_get_product( $with_sku ) ) );
		$this->assertSame( 'SIA-' . $no_codes, LabelSheet::code( wc_get_product( $no_codes ) ) );
		$this->assertSame( 'SIA-' . $unicode, LabelSheet::code( wc_get_product( $unicode ) ), 'A SKU a barcode cannot hold falls back.' );

		$product = wc_get_product( $no_codes );
		if ( method_exists( $product, 'set_global_unique_id' ) ) {
			$gtin = '20' . str_pad( (string) wp_rand( 0, 99999999999 ), 11, '0', STR_PAD_LEFT );
			$product->set_global_unique_id( $gtin );
			$product->save();
			$this->assertSame( $gtin, LabelSheet::code( wc_get_product( $no_codes ) ), 'GTIN when there is no SKU.' );
		}

		$label = LabelSheet::label( wc_get_product( $too_long ), LabelSheet::layout( 'a4-40' ) );
		$this->assertSame( 'SIA-' . $too_long, $label['code'], 'A code too long for the label falls back.' );
		$this->assertGreaterThanOrEqual( LabelSheet::MIN_MODULE, $label['module'] );
		$this->assertLessThanOrEqual( 52.5 - 4, $label['width'] );

		foreach ( array( $with_sku, $no_codes, $unicode, $too_long ) as $id ) {
			$this->assertSame( $id, AdjustmentService::findByCode( LabelSheet::code( wc_get_product( $id ) ) ) );
			$this->assertSame( $id, AdjustmentService::findByCode( 'SIA-' . $id ), 'The own code always works.' );
		}
		$this->assertSame( $no_codes, LabelSheet::productFromLabelCode( 'sia-' . $no_codes ), 'Lower case from a scanner.' );
		$this->assertSame( 0, LabelSheet::productFromLabelCode( 'SIA-0' ) );
		$this->assertSame( 0, LabelSheet::productFromLabelCode( 'SIA-12x' ) );
		$this->assertSame( 0, LabelSheet::productFromLabelCode( 'XSIA-' . $no_codes ) );

		wc_get_product( $with_sku )->delete( false );
		$this->assertSame( 0, LabelSheet::productFromLabelCode( 'SIA-' . $with_sku ), 'Trashed product.' );
	}

	/**
	 * Variable products print their variations; the sheet skips used
	 * labels, repeats copies and fills pages.
	 *
	 * @return void
	 */
	public function test_sheet_from_products() {
		$simple                         = $this->product( 'Label simple <b>bold</b>', 'LBS-' . strtoupper( wp_generate_password( 6, false, false ) ) );
		list( $parent, $var_a, $var_b ) = $this->variable();

		$items = LabelSheet::fromProducts( array( $simple, $parent, $simple ) );
		$this->assertSame( array( array( $simple, 1 ), array( $var_a, 1 ), array( $var_b, 1 ) ), $items );

		$html = LabelSheet::html(
			$items,
			array(
				'layout' => 'a4-24',
				'skip'   => 2,
				'copies' => 2,
			)
		);
		$this->assertSame( 6, substr_count( $html, 'class="label"' ), '3 products × 2 copies.' );
		$this->assertSame( 6, substr_count( $html, 'data:image/svg+xml;base64,' ) );
		$this->assertStringContainsString( esc_html( wc_get_product( $simple )->get_sku() ), $html );
		$this->assertStringContainsString( 'SIA-' . $var_a, $html );
		$this->assertStringNotContainsString( '<b>bold</b>', $html, 'Names are plain text.' );
		$this->assertStringContainsString( 'top: 0.5mm', $html, 'Row 1 starts at the layout top.' );
		$this->assertStringNotContainsString( 'left: 0mm; top: 0.5mm', $html, 'The first 2 cells are skipped.' );

		$many = array_fill( 0, 25, array( $simple, 1 ) );
		$this->assertSame( 2, substr_count( LabelSheet::html( $many, array( 'layout' => 'a4-24' ) ), 'class="page"' ), '25 labels on 24-label sheets: 2 pages.' );
		$this->assertStringContainsString( 'No products', LabelSheet::html( array() ) );

		$pdf = LabelSheet::render( $items, array( 'layout' => 'letter-30' ) );
		$this->assertNotWPError( $pdf );
		$this->assertStringStartsWith( '%PDF-', $pdf );
	}

	/**
	 * Links, the products bulk action and who may print.
	 *
	 * @return void
	 */
	public function test_links_bulk_action_and_permissions() {
		$url = LabelSheet::url( 'products', array( 5, 6 ), array( 'layout' => 'a4-40' ) );
		$this->assertStringContainsString( 'action=' . LabelSheet::ACTION, $url );
		$this->assertStringContainsString( '_wpnonce=', $url );
		$this->assertStringContainsString( 'ids=5%2C6', $url );
		$this->assertStringNotContainsString( '&amp;', $url );

		$this->assertArrayHasKey( LabelSheet::BULK_ACTION, LabelSheet::addBulkAction( array() ) );
		$this->assertStringContainsString( 'source=products', LabelSheet::handleBulkAction( 'back', LabelSheet::BULK_ACTION, array( 7 ) ) );
		$this->assertSame( 'back', LabelSheet::handleBulkAction( 'back', 'trash', array( 7 ) ) );

		$counter = wp_insert_user(
			array(
				'user_login' => 'sia_label_counter_' . wp_generate_password( 6, false, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => Capabilities::COUNTER_ROLE,
			)
		);
		$this->assertIsInt( $counter );
		$this->users[] = $counter;
		wp_set_current_user( $counter );
		$this->assertTrue( LabelSheet::canPrint( 'count' ) );
		$this->assertFalse( LabelSheet::canPrint( 'products' ), 'Counters print labels only for their counts.' );
		$this->assertArrayNotHasKey( LabelSheet::BULK_ACTION, LabelSheet::addBulkAction( array() ) );
		$this->assertInstanceOf( \WP_Error::class, LabelSheet::fromCount( 0 ) );
	}

	/**
	 * Name lines and bar width.
	 *
	 * @return void
	 */
	public function test_name_lines_and_module_size() {
		$this->assertSame( array( 'Short' ), LabelSheet::nameLines( 'Short', 70 ) );
		$lines = LabelSheet::nameLines( str_repeat( 'word ', 40 ), 52.5 );
		$this->assertCount( 2, $lines );
		$this->assertStringEndsWith( '…', $lines[1] );
		$this->assertSame( LabelSheet::MAX_MODULE, LabelSheet::moduleSize( 'A', 66 ) );
		$this->assertSame( 0.0, LabelSheet::moduleSize( str_repeat( 'X', 60 ), 48.5 ) );
	}

	/**
	 * Fails with the error message when a value is a WP_Error.
	 *
	 * @param mixed $actual Value.
	 * @return void
	 */
	private function assertNotWPError( $actual ) {
		$this->assertFalse( is_wp_error( $actual ), is_wp_error( $actual ) ? $actual->get_error_message() : '' );
	}

	/**
	 * Simple product.
	 *
	 * @param string $name Name.
	 * @param string $sku  SKU.
	 * @return int
	 */
	private function product( $name, $sku ) {
		$product = new \WC_Product_Simple();
		$product->set_name( $name );
		if ( '' !== $sku ) {
			$product->set_sku( $sku );
		}
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 5 );
		$product->save();
		$this->products[] = $product->get_id();
		return $product->get_id();
	}

	/**
	 * Variable product with two variations and no SKUs.
	 *
	 * @return int[] Parent id, variation ids.
	 */
	private function variable() {
		$attribute = new \WC_Product_Attribute();
		$attribute->set_name( 'Size' );
		$attribute->set_options( array( 'S', 'M' ) );
		$attribute->set_visible( true );
		$attribute->set_variation( true );
		$parent = new \WC_Product_Variable();
		$parent->set_name( 'Label variable' );
		$parent->set_attributes( array( $attribute ) );
		$parent->save();
		$this->products[] = $parent->get_id();
		$ids              = array( $parent->get_id() );
		foreach ( array( 'S', 'M' ) as $size ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $parent->get_id() );
			$variation->set_attributes( array( 'size' => $size ) );
			$variation->set_manage_stock( true );
			$variation->set_stock_quantity( 2 );
			$variation->save();
			$this->products[] = $variation->get_id();
			$ids[]            = $variation->get_id();
		}
		return $ids;
	}
}

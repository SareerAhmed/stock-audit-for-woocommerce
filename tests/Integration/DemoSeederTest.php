<?php
/**
 * The demo store (`wp ext-sia demo`): seeding creates a working store whose
 * ledger adds up, a second seed is refused, and removing takes away every
 * demo row and nothing else.
 *
 * Runs against the local site (see tests/bootstrap.php). Everything created
 * here is removed by the test itself (DemoSeeder::remove()).
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Models\Adjustments;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Services\Demo\DemoSeeder;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Tests\Support\VerifiesLedger;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Demo seeder.
 */
class DemoSeederTest extends TestCase {

	use VerifiesLedger;

	/**
	 * Whether this test seeded the demo store (and so may remove it).
	 *
	 * @var bool
	 */
	private $seeded = false;

	/**
	 * Quiet mail.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		EventGrouper::flush();
		add_filter( 'pre_wp_mail', '__return_true' );
	}

	/**
	 * Removes the demo store if a failed assertion left it behind.
	 *
	 * @return void
	 */
	protected function tear_down() {
		// Only what this test seeded: demo data the site had before is left alone.
		if ( $this->seeded && DemoSeeder::productIds() ) {
			DemoSeeder::remove();
		}
		EventGrouper::flush();
		remove_filter( 'pre_wp_mail', '__return_true' );
		parent::tear_down();
	}

	/**
	 * Seed, refuse a second seed, remove.
	 *
	 * @return void
	 */
	public function test_seed_then_remove() {
		global $wpdb;
		$this->assertSame( array(), DemoSeeder::productIds(), 'The test site already has demo data; run wp ext-sia demo --remove first.' );

		$summary      = DemoSeeder::seed( $this->adminId() );
		$this->seeded = is_array( $summary );
		$this->assertIsArray( $summary );
		$this->assertSame( count( DemoSeeder::PRODUCTS ), $summary['products'] );
		$this->assertGreaterThan( 0, $summary['orders'] );
		$this->assertGreaterThan( 0, $summary['adjustments'] );
		$this->assertGreaterThan( 0, (int) $summary['count'] );

		$ids = DemoSeeder::productIds();
		$this->assertCount( count( DemoSeeder::PRODUCTS ), $ids );
		$lines = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Ledger::tableName() . ' WHERE product_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' ); // phpcs:ignore WordPress.DB -- Test-only query; ids are integers.
		$this->assertGreaterThan( 0, $lines, 'Seeding writes ledger lines.' );
		$this->assertLedgerAddsUp( $ids, 'After seeding the demo store:' );

		$again = DemoSeeder::seed( $this->adminId() );
		$this->assertWPError( $again );
		$this->assertSame( 'ext_sia_demo_exists', $again->get_error_code() );
		$this->assertCount( count( DemoSeeder::PRODUCTS ), DemoSeeder::productIds(), 'A refused second seed adds nothing.' );

		$removed = DemoSeeder::remove();
		$this->assertSame( count( DemoSeeder::PRODUCTS ), $removed['products'] );
		$this->assertSame( $summary['orders'], $removed['orders'] );
		$this->assertSame( 1, $removed['counts'] );
		$this->assertSame( $summary['adjustments'], $removed['adjustments'] );

		$like = $wpdb->esc_like( DemoSeeder::MARK ) . '%';
		$this->assertSame( array(), DemoSeeder::productIds() );
		$this->assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Ledger::tableName() . ' WHERE product_id IN (' . implode( ',', array_map( 'intval', $ids ) ) . ')' ) ); // phpcs:ignore WordPress.DB -- Test-only query; ids are integers.
		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Counts::tableName() . ' WHERE title LIKE %s', $like ) ) ); // phpcs:ignore WordPress.DB -- Test-only query.
		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Adjustments::tableName() . ' WHERE note LIKE %s', $like ) ) ); // phpcs:ignore WordPress.DB -- Test-only query.
		$this->assertFalse( (bool) term_exists( 'Stock Audit demo', 'product_cat' ) );
	}

	/**
	 * Asserts a WP_Error.
	 *
	 * @param mixed $value Value.
	 * @return void
	 */
	private function assertWPError( $value ) {
		$this->assertInstanceOf( \WP_Error::class, $value );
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

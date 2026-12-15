<?php
/**
 * Prefix change tests: data stored under the old "sia" prefix moves to "ext_sia".
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\PrefixMigration;
use EXT_SIA\Models\Exports;
use EXT_SIA\Models\Reasons;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * PrefixMigration tests. The site's own tables are copied under the old
 * names first, so the move puts the same rows back.
 */
class PrefixMigrationTest extends TestCase {

	/**
	 * Models whose tables the test copies under the old names.
	 */
	const MODELS = array( Exports::class, Reasons::class );

	/**
	 * Users, products, orders and roles the test made.
	 *
	 * @var array
	 */
	private $made = array(
		'users'    => array(),
		'products' => array(),
		'orders'   => array(),
	);

	/**
	 * Cycle plan option before the test (the test writes the old one).
	 *
	 * @var mixed
	 */
	private $savedPlan;

	/**
	 * Save the option the test overwrites.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		$this->savedPlan = get_option( 'ext_sia_cycle_plan', null );
	}

	/**
	 * Remove what the test made and restore the option.
	 *
	 * @return void
	 */
	protected function tear_down() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/user.php';
		foreach ( $this->made['users'] as $id ) {
			wp_delete_user( $id );
		}
		foreach ( $this->made['products'] as $id ) {
			wp_delete_post( $id, true );
		}
		foreach ( $this->made['orders'] as $id ) {
			$order = wc_get_order( $id );
			if ( $order ) {
				$order->delete( true );
			}
		}
		remove_role( 'ext_sia_test_role' );
		remove_role( PrefixMigration::OLD_ROLE );
		delete_option( PrefixMigration::OLD_VERSION_OPTION );
		delete_option( 'sia_cycle_plan' );
		if ( null === $this->savedPlan ) {
			delete_option( 'ext_sia_cycle_plan' );
		} else {
			update_option( 'ext_sia_cycle_plan', $this->savedPlan, false );
		}
		foreach ( self::MODELS as $model ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( PrefixMigration::oldTableName( $model ) ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- Test cleanup of a table copy it made.
		}
		$wpdb->delete( Exports::tableName(), array( 'report' => 'prefix_test' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test cleanup.
		parent::tear_down();
	}

	/**
	 * Copy a site table under its old name, with all its rows.
	 *
	 * @param string $model Model class.
	 * @return string Old table name.
	 */
	private function copyToOld( $model ) {
		global $wpdb;
		$old = PrefixMigration::oldTableName( $model );
		$new = $model::tableName();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- Test fixture: a copy of the plugin's own table under the old name.
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $old ) . '`' );
		$wpdb->query( 'CREATE TABLE `' . esc_sql( $old ) . '` LIKE `' . esc_sql( $new ) . '`' );
		$wpdb->query( 'INSERT INTO `' . esc_sql( $old ) . '` SELECT * FROM `' . esc_sql( $new ) . '`' );
		// phpcs:enable
		return $old;
	}

	/**
	 * Old tables, options, meta, capabilities and schedules all move, and the
	 * old table's rows win over the new one's.
	 *
	 * @return void
	 */
	public function test_old_prefix_data_moves() {
		global $wpdb;

		$reasons_before = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Reasons::tableName() ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Test count; table name from the model.
		$old_exports    = $this->copyToOld( Exports::class );
		$this->copyToOld( Reasons::class );
		// A row only the old table has: it must be there after the move.
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Test fixture.
			$old_exports,
			array(
				'report'     => 'prefix_test',
				'format'     => 'csv',
				'status'     => 'done',
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			)
		);

		update_option( PrefixMigration::OLD_VERSION_OPTION, '10', false );
		update_option( 'sia_cycle_plan', array( 'test' => 'plan' ), false );

		$product = new \WC_Product_Simple();
		$product->set_name( 'Prefix move product' );
		$product->save();
		$this->made['products'][] = $product->get_id();
		update_post_meta( $product->get_id(), '_sia_cost', '7.5' );

		$order = wc_create_order();
		$order->update_meta_data( '_sia_demo', 1 );
		$order->save();
		$this->made['orders'][] = $order->get_id();

		add_role( PrefixMigration::OLD_ROLE, 'Stock Counter', array( 'sia_count_stock' => true ) );
		add_role( 'ext_sia_test_role', 'Prefix test role', array( 'sia_view_ledger' => true ) );
		$counter               = self::factoryUser( PrefixMigration::OLD_ROLE );
		$single                = self::factoryUser( 'subscriber' );
		$this->made['users'][] = $counter;
		$this->made['users'][] = $single;
		( new \WP_User( $single ) )->add_cap( 'sia_approve' );
		update_user_meta( $single, 'sia_saved_views', array( array( 'name' => 'Mine' ) ) );

		as_schedule_single_action( time() + DAY_IN_SECONDS, 'ext_sia_prefix_test_hook', array(), PrefixMigration::OLD_GROUP );

		$this->assertTrue( PrefixMigration::run() );

		// Tables: old ones renamed, old rows kept, nothing left under the old names.
		foreach ( self::MODELS as $model ) {
			$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', PrefixMigration::oldTableName( $model ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Test check.
		}
		$this->assertSame( '1', $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Exports::tableName() . ' WHERE report = %s', 'prefix_test' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Test check; table name from the model.
		$this->assertSame( $reasons_before, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Reasons::tableName() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Test check; table name from the model.

		// Options.
		$this->assertSame( array( 'test' => 'plan' ), get_option( 'ext_sia_cycle_plan' ) );
		$this->assertFalse( get_option( 'sia_cycle_plan' ) );
		$this->assertFalse( get_option( PrefixMigration::OLD_VERSION_OPTION ) );

		// Product, order and user meta.
		$this->assertSame( '7.5', get_post_meta( $product->get_id(), '_ext_sia_cost', true ) );
		$this->assertSame( '', get_post_meta( $product->get_id(), '_sia_cost', true ) );
		$order = wc_get_order( $order->get_id() );
		$this->assertEquals( 1, $order->get_meta( '_ext_sia_demo' ) );
		$this->assertSame( '', $order->get_meta( '_sia_demo' ) );
		$this->assertSame( array( array( 'name' => 'Mine' ) ), get_user_meta( $single, 'ext_sia_saved_views', true ) );

		// Roles, users and capabilities.
		$this->assertNull( get_role( PrefixMigration::OLD_ROLE ) );
		$counter_user = new \WP_User( $counter );
		$this->assertContains( Capabilities::COUNTER_ROLE, $counter_user->roles );
		$this->assertTrue( $counter_user->has_cap( Capabilities::COUNT_STOCK ) );
		$role = get_role( 'ext_sia_test_role' );
		$this->assertTrue( $role->has_cap( Capabilities::VIEW_LEDGER ) );
		$this->assertFalse( $role->has_cap( 'sia_view_ledger' ) );
		$single_user = new \WP_User( $single );
		$this->assertTrue( $single_user->has_cap( Capabilities::APPROVE ) );
		$this->assertArrayNotHasKey( 'sia_approve', $single_user->caps );

		// Old group's actions are gone.
		$this->assertFalse( as_has_scheduled_action( 'ext_sia_prefix_test_hook' ) );

		// Second run does nothing.
		$this->assertFalse( PrefixMigration::run() );
	}

	/**
	 * Create a user with a role.
	 *
	 * @param string $role Role name.
	 * @return int
	 */
	private static function factoryUser( $role ) {
		return (int) wp_insert_user(
			array(
				'user_login' => 'prefix_' . wp_generate_password( 8, false ),
				'user_pass'  => wp_generate_password( 16 ),
				'user_email' => 'prefix_' . wp_generate_password( 8, false ) . '@example.com',
				'role'       => $role,
			)
		);
	}
}

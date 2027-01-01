<?php
/**
 * Roles settings section (BUILD-PLAN 5.26)
 *
 * @package EXT_SIA\Tests\Integration
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\Admin\RolesSettings;
use EXT_SIA\Controllers\CountScreenController;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\Woo\WooSettingsTab;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class RolesSettingsTest
 *
 * The settings tab lists every role with a checkbox per plugin capability
 * and saves the ticks on the roles. Works on a temporary role; the site's
 * own roles are posted as they are and checked to be unchanged.
 *
 * @package EXT_SIA\Tests\Integration
 */
class RolesSettingsTest extends TestCase {

	const ROLE = 'ext_sia_test_roles';

	/**
	 * User before the test.
	 *
	 * @var int
	 */
	private $user = 0;

	/**
	 * Whether the roles table had been saved on this site before.
	 *
	 * @var mixed
	 */
	private $edited;

	/**
	 * Runs as an administrator with a temporary role.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		$this->user   = get_current_user_id();
		$this->edited = get_option( RolesSettings::EDITED_OPTION );
		$ids          = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		wp_set_current_user( (int) $ids[0] );
		add_role( self::ROLE, 'Test roles', array( 'read' => true ) );
	}

	/**
	 * Removes the role and restores the option and user.
	 *
	 * @return void
	 */
	protected function tear_down() {
		remove_role( self::ROLE );
		if ( false === $this->edited ) {
			delete_option( RolesSettings::EDITED_OPTION );
		} else {
			update_option( RolesSettings::EDITED_OPTION, $this->edited, false );
		}
		$_GET  = array();
		$_POST = array();
		wp_set_current_user( $this->user );
		parent::tear_down();
	}

	/**
	 * What the form posts for the site's roles as they are now.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function currentPost() {
		$post = array();
		foreach ( RolesSettings::rows() as $row ) {
			foreach ( $row['caps'] as $cap => $on ) {
				if ( $on && ! RolesSettings::locked( $row['slug'], $cap ) ) {
					$post[ $row['slug'] ][ $cap ] = '1';
				}
			}
		}
		return $post;
	}

	/**
	 * Every role is listed with its permissions; the plugin's roles come
	 * first; administrators' boxes cannot be changed.
	 *
	 * @return void
	 */
	public function test_section_renders_every_role() {
		$_GET = array(
			'page'    => 'wc-settings',
			'tab'     => 'stock-audit',
			'section' => 'roles',
		);
		ob_start();
		WooSettingsTab::init( 'stock-audit', 'Stock Audit' )->settings_tab();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<h2>Roles</h2>', $html );
		$this->assertStringContainsString( 'name="ext_sia_settings_section" value="roles"', $html );
		foreach ( array( 'Stock Clerk', 'Stock Counter', 'Administrator', 'Test roles' ) as $name ) {
			$this->assertStringContainsString( '<strong>' . $name . '</strong>', $html );
		}
		$this->assertLessThan( strpos( $html, '<strong>Administrator</strong>' ), strpos( $html, '<strong>Stock Clerk</strong>' ), 'Plugin roles first.' );
		$this->assertMatchesRegularExpression( '/name="roles\[administrator\]\[ext_sia_approve\]"[^>]*checked=\'checked\'[^>]*disabled=\'disabled\'/', $html );
		$this->assertMatchesRegularExpression( '/name="roles\[ext_sia_stock_clerk\]\[ext_sia_adjust_stock\]"[^>]*checked=\'checked\'/', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="roles\[ext_sia_stock_clerk\]\[ext_sia_approve\]"[^>]*checked/', $html );
		$this->assertStringContainsString( 'woocommerce-help-tip', $html );
	}

	/**
	 * Ticks are saved on the role; other roles, administrators and the
	 * user's own "Settings and tools" stay as they are.
	 *
	 * @return void
	 */
	public function test_save_changes_only_what_was_ticked() {
		$before = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			$before[ $slug ] = array_intersect_key( $role['capabilities'], array_flip( Capabilities::all() ) );
		}

		$post               = $this->currentPost();
		$post[ self::ROLE ] = array(
			Capabilities::VIEW_LEDGER => '1',
			Capabilities::COUNT_STOCK => '1',
		);
		// Unticked boxes are not posted: these would take everything away.
		unset( $post['administrator'] );
		$this->assertSame( 2, RolesSettings::save( $post ) );

		$role = get_role( self::ROLE );
		$this->assertTrue( $role->has_cap( Capabilities::VIEW_LEDGER ) );
		$this->assertTrue( $role->has_cap( Capabilities::COUNT_STOCK ) );
		$this->assertFalse( $role->has_cap( Capabilities::APPROVE ) );
		$this->assertSame( '1', (string) get_option( RolesSettings::EDITED_OPTION ) );
		foreach ( wp_roles()->roles as $slug => $caps ) {
			if ( self::ROLE !== $slug ) {
				$this->assertEquals( $before[ $slug ], array_intersect_key( $caps['capabilities'], array_flip( Capabilities::all() ) ), "{$slug} changed." );
			}
		}

		// Untick one again.
		$post[ self::ROLE ] = array( Capabilities::COUNT_STOCK => '1' );
		$this->assertSame( 1, RolesSettings::save( $post ) );
		$this->assertFalse( get_role( self::ROLE )->has_cap( Capabilities::VIEW_LEDGER ) );

		// The own role keeps "Settings and tools" even when it is not posted.
		$post['administrator'] = array();
		RolesSettings::save( $post );
		$this->assertTrue( get_role( 'administrator' )->has_cap( Capabilities::MANAGE_SETTINGS ) );
		$this->assertTrue( RolesSettings::locked( 'administrator', Capabilities::VIEW_LEDGER ) );
	}

	/**
	 * A role given a permission here gets into wp-admin although WooCommerce
	 * would send it to My account; without one it is still sent there.
	 *
	 * @return void
	 */
	public function test_permission_lets_the_role_into_admin() {
		$user = wp_insert_user(
			array(
				'user_login' => 'ext_sia_roles_' . wp_generate_password( 6, false ),
				'user_pass'  => wp_generate_password(),
				'role'       => self::ROLE,
			)
		);
		$this->assertIsInt( $user );
		$admin = get_current_user_id();
		try {
			wp_set_current_user( $user );
			$this->assertTrue( CountScreenController::allowAdminAccess( true ), 'No permission: still sent to My account.' );
			get_role( self::ROLE )->add_cap( Capabilities::VIEW_LEDGER );
			wp_set_current_user( 0 );
			wp_set_current_user( $user );
			$this->assertFalse( CountScreenController::allowAdminAccess( true ) );
			$this->assertFalse( RolesSettings::canEdit() );
			$this->assertSame( 0, RolesSettings::save( array( self::ROLE => array( Capabilities::APPROVE => '1' ) ) ), 'Only an editor can save.' );
			$this->assertFalse( get_role( self::ROLE )->has_cap( Capabilities::APPROVE ) );
		} finally {
			wp_set_current_user( $admin );
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $user );
		}
	}

	/**
	 * After the table was saved, a plugin update does not give the default
	 * permissions back; a deleted plugin role is created again.
	 *
	 * @return void
	 */
	public function test_update_keeps_saved_choices() {
		update_option( RolesSettings::EDITED_OPTION, 1, false );
		$clerk = get_role( Capabilities::CLERK_ROLE );
		$clerk->remove_cap( Capabilities::COUNT_STOCK );
		try {
			Capabilities::add();
			$this->assertFalse( get_role( Capabilities::CLERK_ROLE )->has_cap( Capabilities::COUNT_STOCK ) );
		} finally {
			get_role( Capabilities::CLERK_ROLE )->add_cap( Capabilities::COUNT_STOCK );
		}
	}
}

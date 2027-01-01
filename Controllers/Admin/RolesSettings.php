<?php
/**
 * Roles section of WooCommerce → Settings → Stock Audit
 *
 * @package EXT_SIA\Controllers\Admin
 */

namespace EXT_SIA\Controllers\Admin;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A table of every user role and the plugin's five capabilities, with a
 * checkbox each (BUILD-PLAN 5.26). The choices are stored on the roles
 * themselves (WordPress's roles option), not in the plugin settings.
 *
 * Administrators always keep every capability, and nobody can take
 * "Settings and tools" away from a role they have, so the page cannot
 * lock its own user out. Once saved, plugin updates no longer give the
 * default capabilities back (Capabilities::add()).
 *
 * @since 1.0.0
 */
class RolesSettings {

	/**
	 * Settings section key.
	 */
	const SECTION = 'roles';

	/**
	 * Option set once the table has been saved.
	 */
	const EDITED_OPTION = 'ext_sia_roles_edited';

	/**
	 * Column labels and help, keyed by capability.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function columns() {
		return array(
			Capabilities::VIEW_LEDGER     => array(
				__( 'View ledger and reports', 'stock-audit-for-woocommerce' ),
				__( 'Open the Stock Ledger, Stock Reports and Stock Anomalies pages.', 'stock-audit-for-woocommerce' ),
			),
			Capabilities::ADJUST_STOCK    => array(
				__( 'Change stock', 'stock-audit-for-woocommerce' ),
				__( 'Make adjustments, receive goods, transfer between locations and manage locations. Adjustments over the approval limits wait for approval.', 'stock-audit-for-woocommerce' ),
			),
			Capabilities::COUNT_STOCK     => array(
				__( 'Count stock', 'stock-audit-for-woocommerce' ),
				__( 'Open the Stock count screen and count the counts they are given.', 'stock-audit-for-woocommerce' ),
			),
			Capabilities::APPROVE         => array(
				__( 'Approve', 'stock-audit-for-woocommerce' ),
				__( 'Create and review counts, approve or reject adjustments and counts, and undo them. Their own adjustments never wait for approval.', 'stock-audit-for-woocommerce' ),
			),
			Capabilities::MANAGE_SETTINGS => array(
				__( 'Settings and tools', 'stock-audit-for-woocommerce' ),
				__( 'Change these settings and use Stock Audit Tools. The settings tab also needs WooCommerce\'s own "Manage WooCommerce" capability.', 'stock-audit-for-woocommerce' ),
			),
		);
	}

	/**
	 * Whether the current user may change the table: the plugin's settings
	 * capability and WordPress's capability to change users' roles.
	 *
	 * @return bool
	 */
	public static function canEdit() {
		return current_user_can( Capabilities::MANAGE_SETTINGS ) && current_user_can( 'promote_users' );
	}

	/**
	 * Whether a checkbox is fixed: administrators keep everything, and the
	 * current user keeps "Settings and tools" on their own roles.
	 *
	 * @param string $role_name Role slug.
	 * @param string $cap       Capability.
	 * @return bool
	 */
	public static function locked( $role_name, $cap ) {
		if ( 'administrator' === $role_name ) {
			return true;
		}
		return Capabilities::MANAGE_SETTINGS === $cap && in_array( $role_name, (array) wp_get_current_user()->roles, true );
	}

	/**
	 * Rows for the table: every role, the plugin's own first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function rows() {
		$plugin = array_keys( Capabilities::roles() );
		$rows   = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			$caps = array();
			foreach ( array_keys( self::columns() ) as $cap ) {
				$caps[ $cap ] = ! empty( $role['capabilities'][ $cap ] );
			}
			$rows[] = array(
				'slug'   => (string) $slug,
				'name'   => translate_user_role( $role['name'] ),
				'plugin' => in_array( $slug, $plugin, true ),
				'users'  => 0,
				'caps'   => $caps,
			);
		}
		$counts = count_users();
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['users'] = (int) ( $counts['avail_roles'][ $row['slug'] ] ?? 0 );
		}
		usort(
			$rows,
			function ( $a, $b ) {
				return (int) $b['plugin'] <=> (int) $a['plugin'];
			}
		);
		return $rows;
	}

	/**
	 * Renders the section inside the WooCommerce settings form.
	 *
	 * @return void
	 */
	public static function render() {
		View::adminEcho(
			'admin.settings.roles',
			array(
				'section'  => self::SECTION,
				'columns'  => self::columns(),
				'rows'     => self::rows(),
				'can_edit' => self::canEdit(),
			)
		);
	}

	/**
	 * Saves the posted checkboxes on the roles. Called from
	 * WooSettingsTab::save_settings(), after WooCommerce checked its nonce.
	 *
	 * @param mixed $posted Posted value: role slug => capability => '1'.
	 * @return int Number of changes made.
	 */
	public static function save( $posted ) {
		if ( ! self::canEdit() ) {
			return 0;
		}
		$posted  = is_array( $posted ) ? $posted : array();
		$changes = 0;
		foreach ( array_keys( wp_roles()->roles ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			$wanted = isset( $posted[ $role_name ] ) && is_array( $posted[ $role_name ] ) ? $posted[ $role_name ] : array();
			foreach ( array_keys( self::columns() ) as $cap ) {
				if ( self::locked( $role_name, $cap ) ) {
					continue;
				}
				$on  = ! empty( $wanted[ $cap ] );
				$has = ! empty( $role->capabilities[ $cap ] );
				if ( $on && ! $has ) {
					$role->add_cap( $cap );
					++$changes;
				} elseif ( ! $on && $has ) {
					$role->remove_cap( $cap );
					++$changes;
				}
			}
		}
		update_option( self::EDITED_OPTION, 1, false );
		if ( $changes && class_exists( '\WC_Admin_Settings' ) ) {
			\WC_Admin_Settings::add_message(
				/* translators: %d: number of permissions changed */
				sprintf( _n( '%d role permission changed.', '%d role permissions changed.', $changes, 'stock-audit-for-woocommerce' ), $changes )
			);
		}
		return $changes;
	}
}

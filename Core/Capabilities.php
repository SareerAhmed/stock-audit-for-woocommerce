<?php
/**
 * Capabilities and the Stock Counter and Stock Clerk roles
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Capability names (SPEC 7.10) and helpers to grant and remove them.
 *
 * @since 1.0.0
 */
class Capabilities {

	const VIEW_LEDGER     = 'ext_sia_view_ledger';
	const ADJUST_STOCK    = 'ext_sia_adjust_stock';
	const COUNT_STOCK     = 'ext_sia_count_stock';
	const APPROVE         = 'ext_sia_approve';
	const MANAGE_SETTINGS = 'ext_sia_manage_settings';

	const COUNTER_ROLE = 'ext_sia_stock_counter';
	const CLERK_ROLE   = 'ext_sia_stock_clerk';

	/**
	 * Roles that get every capability on activation.
	 *
	 * @var string[]
	 */
	const FULL_ACCESS_ROLES = array( 'administrator', 'shop_manager' );

	/**
	 * All plugin capabilities.
	 *
	 * @return string[]
	 */
	public static function all() {
		return array(
			self::VIEW_LEDGER,
			self::ADJUST_STOCK,
			self::COUNT_STOCK,
			self::APPROVE,
			self::MANAGE_SETTINGS,
		);
	}

	/**
	 * Roles the plugin creates: slug => [ label, capabilities ].
	 *
	 * Stock Counter only counts (SPEC 7.10). Stock Clerk sees the ledger and
	 * reports, changes stock and counts, but cannot approve or change
	 * settings, so adjustments over the approval thresholds wait for a
	 * manager. `view_admin_dashboard` is WooCommerce's own capability that
	 * lets a user without `edit_posts` into wp-admin (WC_Admin::prevent_admin_access()).
	 * Labels are stored untranslated in the roles option, as WordPress does.
	 *
	 * @return array<string, array{0: string, 1: array<string, bool>}>
	 */
	public static function roles() {
		return array(
			self::COUNTER_ROLE => array(
				'Stock Counter',
				array(
					'read'            => true,
					self::COUNT_STOCK => true,
				),
			),
			self::CLERK_ROLE   => array(
				'Stock Clerk',
				array(
					'read'                 => true,
					'view_admin_dashboard' => true,
					self::VIEW_LEDGER      => true,
					self::ADJUST_STOCK     => true,
					self::COUNT_STOCK      => true,
				),
			),
		);
	}

	/**
	 * Grant all capabilities to administrators and shop managers, and create
	 * the Stock Counter and Stock Clerk roles. Safe to run more than once; a
	 * capability set to false on a plugin role stays false.
	 *
	 * @return void
	 */
	public static function add() {
		// After the Roles settings were saved, the owner's choices stand; only
		// a missing plugin role is created again.
		$edited = (bool) get_option( \EXT_SIA\Controllers\Admin\RolesSettings::EDITED_OPTION );
		foreach ( $edited ? array() : self::FULL_ACCESS_ROLES as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( self::all() as $cap ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
				}
			}
		}

		foreach ( self::roles() as $slug => $role_def ) {
			$role = get_role( $slug );
			if ( ! $role ) {
				add_role( $slug, $role_def[0], $role_def[1] );
				continue;
			}
			if ( $edited ) {
				continue;
			}
			foreach ( $role_def[1] as $cap => $grant ) {
				if ( ! array_key_exists( $cap, $role->capabilities ) ) {
					$role->add_cap( $cap, $grant );
				}
			}
		}
	}

	/**
	 * Remove every plugin capability from every role and delete the plugin's roles.
	 *
	 * @return void
	 */
	public static function remove() {
		$roles = wp_roles();
		foreach ( array_keys( $roles->roles ) as $role_name ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( self::all() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
		foreach ( array_keys( self::roles() ) as $slug ) {
			remove_role( $slug );
		}
	}
}

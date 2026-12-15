<?php
/**
 * Capabilities and the Stock Counter role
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
	 * Grant all capabilities to administrators and shop managers, and create
	 * the Stock Counter role. Safe to run more than once.
	 *
	 * @return void
	 */
	public static function add() {
		foreach ( self::FULL_ACCESS_ROLES as $role_name ) {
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

		$counter_caps = array(
			'read'            => true,
			self::COUNT_STOCK => true,
		);
		$counter      = get_role( self::COUNTER_ROLE );
		if ( ! $counter ) {
			// The label is stored untranslated in the roles option; WordPress translates role names on display.
			add_role( self::COUNTER_ROLE, 'Stock Counter', $counter_caps );
			return;
		}
		foreach ( $counter_caps as $cap => $grant ) {
			if ( ! $counter->has_cap( $cap ) ) {
				$counter->add_cap( $cap, $grant );
			}
		}
	}

	/**
	 * Remove every plugin capability from every role and delete the Stock Counter role.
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
		remove_role( self::COUNTER_ROLE );
	}
}

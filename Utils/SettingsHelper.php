<?php
/**
 * Settings helper
 *
 * @package EXT_SIA\Utils
 */

namespace EXT_SIA\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides option lists for settings fields.
 *
 * @package EXT_SIA
 * @subpackage Utils
 * @since 1.0.0
 */
class SettingsHelper {

	/**
	 * Roles as slug => translated name.
	 *
	 * @return array<string, mixed>
	 */
	public static function getRoles() {
		if ( ! function_exists( 'wp_roles' ) ) {
			return array();
		}
		$roles = array();
		foreach ( wp_roles()->get_names() as $slug => $name ) {
			$roles[ $slug ] = translate_user_role( $name );
		}
		return $roles;
	}

	/**
	 * Weekdays as ISO-8601 number (1 = Monday) => translated name.
	 *
	 * @return array<int, mixed>
	 */
	public static function getWeekdays() {
		global $wp_locale;
		$days = array();
		for ( $iso = 1; $iso <= 7; $iso++ ) {
			$index                 = $iso % 7; // WP_Locale uses 0 = Sunday.
			$days[ (string) $iso ] = $wp_locale ? $wp_locale->get_weekday( $index ) : (string) $iso;
		}
		return $days;
	}
}

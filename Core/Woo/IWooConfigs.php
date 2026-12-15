<?php
/**
 * Settings config contract
 *
 * @package EXT_SIA\Core\Woo
 */

namespace EXT_SIA\Core\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contract for a class that supplies the settings definitions.
 *
 * @since 1.0.0
 */
interface IWooConfigs {

	/**
	 * Every settings section and field definition.
	 *
	 * @return array<string, mixed>
	 */
	public static function getDefaults();
}

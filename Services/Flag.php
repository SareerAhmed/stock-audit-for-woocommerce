<?php
/**
 * Checkbox flag helper
 *
 * @package EXT_SIA\Services
 */

namespace EXT_SIA\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interprets checkbox values stored by the settings UI.
 *
 * The checkbox field posts "on"/"off" after a click and "1"/"0" when the
 * hidden input is left untouched. Callers must accept every saved form.
 */
class Flag {

	/**
	 * Whether a stored setting value means enabled.
	 *
	 * @param mixed $value Raw or wrapped setting value.
	 * @return bool
	 */
	public static function isOn( $value ) {
		if ( is_array( $value ) && array_key_exists( 'value', $value ) ) {
			return self::isOn( $value['value'] );
		}
		if ( true === $value || 1 === $value ) {
			return true;
		}
		if ( is_string( $value ) || is_numeric( $value ) ) {
			return in_array( strtolower( trim( (string) $value ) ), array( '1', 'true', 'on', 'yes' ), true );
		}
		return false;
	}
}

<?php
/**
 * Settings defaults helper
 *
 * @package EXT_SIA\Core\Woo
 */

namespace EXT_SIA\Core\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Converts between the settings definitions (Etc\Configs) and the stored values.
 *
 * Stored shape: array( section => array( field => array( 'value' => … ) ) ).
 *
 * @since 1.0.0
 */
class WooDefaults {

	/**
	 * Default settings definitions for this plugin.
	 *
	 * @since 1.0.0
	 * @return array<string, mixed>
	 */
	public static function getDefaults() {
		return \EXT_SIA\Etc\Configs::getDefaults();
	}

	/**
	 * The default values only, in the stored shape.
	 *
	 * @return array<string, mixed>
	 */
	public static function getDefaultsValues() {
		return static::extractValues( static::getDefaults() );
	}

	/**
	 * Merge stored values into the full definitions so they can be rendered.
	 *
	 * @param array<int|string, mixed> $values Stored values.
	 * @return array<string, mixed> Definitions with each field's 'value' replaced by the stored one.
	 */
	public static function getRenderableSettings( $values ) {
		$definitions = static::getDefaults();
		if ( ! is_array( $values ) ) {
			return $definitions;
		}
		foreach ( $definitions as $section_key => $fields ) {
			if ( ! is_array( $fields ) ) {
				continue;
			}
			foreach ( $fields as $field_key => $field ) {
				if ( isset( $values[ $section_key ][ $field_key ] ) && is_array( $values[ $section_key ][ $field_key ] ) && array_key_exists( 'value', $values[ $section_key ][ $field_key ] ) ) {
					$definitions[ $section_key ][ $field_key ]['value'] = $values[ $section_key ][ $field_key ]['value'];
				}
			}
		}
		return $definitions;
	}

	/**
	 * Extracts values from a definitions array.
	 *
	 * @param array<string, mixed> $settings The definitions array.
	 * @return array<string, mixed> Array containing only array( 'value' => … ) per field.
	 */
	public static function extractValues( $settings ) {
		$values = array();
		foreach ( $settings as $section_key => $fields ) {
			if ( ! is_array( $fields ) ) {
				continue;
			}
			$values[ $section_key ] = array();
			foreach ( $fields as $field_key => $field ) {
				if ( is_array( $field ) && array_key_exists( 'value', $field ) ) {
					$values[ $section_key ][ $field_key ] = array( 'value' => $field['value'] );
				}
			}
		}
		return $values;
	}
}

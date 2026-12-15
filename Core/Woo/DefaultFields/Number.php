<?php
/**
 * Number settings field
 *
 * @package EXT_SIA\Core\Woo\DefaultFields
 */

namespace EXT_SIA\Core\Woo\DefaultFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Number input with optional min, max and step.
 *
 * @since 1.0.0
 */
class Number extends \EXT_SIA\Core\Woo\IWooField {

	/**
	 * Render the input.
	 *
	 * @param string               $section_key Section key.
	 * @param string               $field_key   Field key.
	 * @param array<string, mixed> $field       Field definition.
	 * @return string
	 */
	public function renderField( $section_key, $field_key, $field ) {
		$attrs = '';
		foreach ( array( 'min', 'max', 'step' ) as $attr ) {
			if ( isset( $field[ $attr ] ) ) {
				$attrs .= ' ' . $attr . '="' . esc_attr( (string) $field[ $attr ] ) . '"';
			}
		}
		return '<input type="number" id="' . esc_attr( $section_key . '_' . $field_key ) . '" name="' . esc_attr( $section_key . '[' . $field_key . ']' ) . '" value="' . esc_attr( isset( $field['value'] ) ? (string) $field['value'] : '' ) . '" class="small-text"' . $attrs . ' />';
	}

	/**
	 * Keep a number inside min/max; fall back to the default.
	 *
	 * @param mixed                $raw   Raw posted value.
	 * @param array<string, mixed> $field Field definition.
	 * @return int|float
	 */
	public function sanitize( $raw, $field ) {
		$default = isset( $field['value'] ) ? $field['value'] : 0;
		if ( ! is_scalar( $raw ) || ! is_numeric( $raw ) ) {
			return $default;
		}
		$step  = isset( $field['step'] ) ? (string) $field['step'] : '1';
		$value = ( false === strpos( $step, '.' ) && 'any' !== $step ) ? (int) $raw : (float) $raw;
		if ( isset( $field['min'] ) && $value < $field['min'] ) {
			$value = $field['min'];
		}
		if ( isset( $field['max'] ) && $value > $field['max'] ) {
			$value = $field['max'];
		}
		return $value;
	}
}

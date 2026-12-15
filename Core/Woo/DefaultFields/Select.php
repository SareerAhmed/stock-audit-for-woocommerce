<?php
/**
 * Select settings field
 *
 * @package EXT_SIA\Core\Woo\DefaultFields
 */

namespace EXT_SIA\Core\Woo\DefaultFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Select box. Only values listed in the field's options are stored.
 *
 * @since 1.0.0
 */
class Select extends \EXT_SIA\Core\Woo\IWooField {

	/**
	 * Render the input.
	 *
	 * @param string               $section_key Section key.
	 * @param string               $field_key   Field key.
	 * @param array<string, mixed> $field       Field definition.
	 * @return string
	 */
	public function renderField( $section_key, $field_key, $field ) {
		$value = isset( $field['value'] ) ? (string) $field['value'] : '';
		$html  = '<select id="' . esc_attr( $section_key . '_' . $field_key ) . '" name="' . esc_attr( $section_key . '[' . $field_key . ']' ) . '">';
		foreach ( isset( $field['options'] ) ? (array) $field['options'] : array() as $key => $label ) {
			$html .= '<option value="' . esc_attr( (string) $key ) . '" ' . selected( $value, (string) $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select>';
		return $html;
	}

	/**
	 * Keep the value only when it is one of the options.
	 *
	 * @param mixed                $raw   Raw posted value.
	 * @param array<string, mixed> $field Field definition.
	 * @return string
	 */
	public function sanitize( $raw, $field ) {
		$options = isset( $field['options'] ) ? array_map( 'strval', array_keys( (array) $field['options'] ) ) : array();
		$raw     = is_scalar( $raw ) ? (string) $raw : '';
		return in_array( $raw, $options, true ) ? $raw : (string) ( isset( $field['value'] ) ? $field['value'] : '' );
	}
}

<?php
/**
 * Multi-select settings field
 *
 * @package EXT_SIA\Core\Woo\DefaultFields
 */

namespace EXT_SIA\Core\Woo\DefaultFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Multi-select (uses WooCommerce's wc-enhanced-select styling). Only listed options are stored.
 *
 * @since 1.0.0
 */
class MultiSelect extends \EXT_SIA\Core\Woo\IWooField {

	/**
	 * Render the input.
	 *
	 * @param string               $section_key Section key.
	 * @param string               $field_key   Field key.
	 * @param array<string, mixed> $field       Field definition.
	 * @return string
	 */
	public function renderField( $section_key, $field_key, $field ) {
		$values = isset( $field['value'] ) ? array_map( 'strval', (array) $field['value'] ) : array();
		$html   = '<select multiple="multiple" class="wc-enhanced-select" style="min-width:350px" id="' . esc_attr( $section_key . '_' . $field_key ) . '" name="' . esc_attr( $section_key . '[' . $field_key . '][]' ) . '">';
		foreach ( isset( $field['options'] ) ? (array) $field['options'] : array() as $key => $label ) {
			$html .= '<option value="' . esc_attr( (string) $key ) . '"' . ( in_array( (string) $key, $values, true ) ? ' selected="selected"' : '' ) . '>' . esc_html( $label ) . '</option>';
		}
		$html .= '</select>';
		return $html;
	}

	/**
	 * Keep only listed options. Nothing posted means nothing selected.
	 *
	 * @param mixed                $raw   Raw posted value.
	 * @param array<string, mixed> $field Field definition.
	 * @return string[]
	 */
	public function sanitize( $raw, $field ) {
		$options = isset( $field['options'] ) ? array_map( 'strval', array_keys( (array) $field['options'] ) ) : array();
		$raw     = is_array( $raw ) ? array_map( 'strval', array_filter( $raw, 'is_scalar' ) ) : array();
		return array_values( array_intersect( $raw, $options ) );
	}
}

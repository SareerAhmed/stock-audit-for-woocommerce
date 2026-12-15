<?php
/**
 * Text settings field
 *
 * @package EXT_SIA\Core\Woo\DefaultFields
 */

namespace EXT_SIA\Core\Woo\DefaultFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Single-line text input.
 *
 * @since 1.0.0
 */
class Text extends \EXT_SIA\Core\Woo\IWooField {

	/**
	 * Render the input.
	 *
	 * @param string               $section_key Section key.
	 * @param string               $field_key   Field key.
	 * @param array<string, mixed> $field       Field definition.
	 * @return string
	 */
	public function renderField( $section_key, $field_key, $field ) {
		return '<input type="' . esc_attr( $this->inputType() ) . '" id="' . esc_attr( $section_key . '_' . $field_key ) . '" name="' . esc_attr( $section_key . '[' . $field_key . ']' ) . '" value="' . esc_attr( isset( $field['value'] ) ? (string) $field['value'] : '' ) . '" class="regular-text' . ( isset( $field['classes'] ) ? ' ' . esc_attr( $field['classes'] ) : '' ) . '" />';
	}

	/**
	 * HTML input type.
	 *
	 * @return string
	 */
	protected function inputType() {
		return 'text';
	}
}

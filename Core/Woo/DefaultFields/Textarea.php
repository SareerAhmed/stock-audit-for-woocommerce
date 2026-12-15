<?php
/**
 * Textarea settings field
 *
 * @package EXT_SIA\Core\Woo\DefaultFields
 */

namespace EXT_SIA\Core\Woo\DefaultFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Textarea.
 *
 * @since 1.0.0
 */
class Textarea extends \EXT_SIA\Core\Woo\IWooField {

	/**
	 * Render the input.
	 *
	 * @param string               $section_key Section key.
	 * @param string               $field_key   Field key.
	 * @param array<string, mixed> $field       Field definition.
	 * @return string
	 */
	public function renderField( $section_key, $field_key, $field ) {
		return '<textarea rows="4" id="' . esc_attr( $section_key . '_' . $field_key ) . '" name="' . esc_attr( $section_key . '[' . $field_key . ']' ) . '" class="large-text">' . esc_textarea( isset( $field['value'] ) ? (string) $field['value'] : '' ) . '</textarea>';
	}

	/**
	 * Keep line breaks, strip tags.
	 *
	 * @param mixed                $raw   Raw posted value.
	 * @param array<string, mixed> $field Field definition.
	 * @return string
	 */
	public function sanitize( $raw, $field ) {
		return is_scalar( $raw ) ? sanitize_textarea_field( (string) $raw ) : '';
	}
}

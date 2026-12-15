<?php
/**
 * Checkbox settings field
 *
 * @package EXT_SIA\Core\Woo\DefaultFields
 */

namespace EXT_SIA\Core\Woo\DefaultFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checkbox. A hidden "0" input comes first so an unticked box still posts a value.
 *
 * @since 1.0.0
 */
class Checkbox extends \EXT_SIA\Core\Woo\IWooField {

	/**
	 * Render the input.
	 *
	 * @param string               $section_key Section key.
	 * @param string               $field_key   Field key.
	 * @param array<string, mixed> $field       Field definition.
	 * @return string
	 */
	public function renderField( $section_key, $field_key, $field ) {
		$name  = $section_key . '[' . $field_key . ']';
		$on    = \EXT_SIA\Services\Flag::isOn( isset( $field['value'] ) ? $field['value'] : false );
		$html  = '<input type="hidden" name="' . esc_attr( $name ) . '" value="0" />';
		$html .= '<input type="checkbox" id="' . esc_attr( $section_key . '_' . $field_key ) . '" name="' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . ' />';
		return $html;
	}

	/**
	 * Store a real boolean.
	 *
	 * @param mixed                $raw   Raw posted value.
	 * @param array<string, mixed> $field Field definition.
	 * @return bool
	 */
	public function sanitize( $raw, $field ) {
		return \EXT_SIA\Services\Flag::isOn( $raw );
	}
}

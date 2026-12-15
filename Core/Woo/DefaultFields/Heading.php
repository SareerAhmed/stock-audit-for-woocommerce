<?php
/**
 * Heading settings field
 *
 * @package EXT_SIA\Core\Woo\DefaultFields
 */

namespace EXT_SIA\Core\Woo\DefaultFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Heading with an optional intro paragraph. Has no value.
 *
 * @since 1.0.0
 */
class Heading extends \EXT_SIA\Core\Woo\IWooField {

	/**
	 * Render the heading.
	 *
	 * @param string               $section_key Section key.
	 * @param string               $field_key   Field key.
	 * @param array<string, mixed> $field       Field definition.
	 * @return string
	 */
	public function renderField( $section_key, $field_key, $field ) {
		$html = '<h2 class="ext-sia-settings-heading">' . esc_html( isset( $field['label'] ) ? $field['label'] : '' ) . '</h2>';
		if ( ! empty( $field['description'] ) ) {
			$html .= '<p>' . esc_html( $field['description'] ) . '</p>';
		}
		return $html;
	}
}

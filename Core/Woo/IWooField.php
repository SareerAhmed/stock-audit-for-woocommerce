<?php
/**
 * Settings field base
 *
 * @package EXT_SIA\Core\Woo
 */

namespace EXT_SIA\Core\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base class for a settings field type: renders the field and sanitises its posted value.
 *
 * @since 1.0.0
 */
abstract class IWooField {

	/**
	 * Renders a complete field row including label and field content.
	 *
	 * @param string               $section_key The section identifier where the field belongs.
	 * @param string               $field_key   The unique identifier for the field.
	 * @param array<string, mixed> $field       The field configuration array.
	 * @return string
	 */
	public function renderFieldRow( $section_key, $field_key, $field ) {
		$id    = $section_key . '_' . $field_key;
		$html  = '<tr valign="top" id="' . esc_attr( $id ) . '_row">';
		$html .= '<th scope="row" class="titledesc">';
		if ( isset( $field['label'] ) ) {
			$html .= '<label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
		}
		if ( ! empty( $field['tooltip'] ) ) {
			$html .= '<span class="woocommerce-help-tip" data-tip="' . esc_attr( $field['tooltip'] ) . '"></span>';
		}
		$html .= '</th>';
		$html .= '<td class="forminp forminp-' . esc_attr( $field['type'] ) . '">';
		$html .= '<div class="field-wrapper field-wrapper-' . esc_attr( $field['type'] ) . '">';
		$html .= $this->renderField( $section_key, $field_key, $field );
		if ( ! empty( $field['description'] ) ) {
			$html .= '<p class="description">' . esc_html( $field['description'] ) . '</p>';
		}
		$html .= '</div>';
		$html .= '</td></tr>';
		return $html;
	}

	/**
	 * Sanitises the posted value of this field. Default: a single line of text.
	 *
	 * @param mixed                $raw   Raw posted value, already unslashed.
	 * @param array<string, mixed> $field The field definition from Etc\Configs.
	 * @return mixed
	 */
	public function sanitize( $raw, $field ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Subclasses use $field.
		return is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
	}

	/**
	 * Renders only the field input element.
	 *
	 * @param string               $section_key The section identifier where the field belongs.
	 * @param string               $field_key   The unique identifier for the field.
	 * @param array<string, mixed> $field       The field configuration array.
	 * @return string
	 */
	abstract public function renderField( $section_key, $field_key, $field );
}

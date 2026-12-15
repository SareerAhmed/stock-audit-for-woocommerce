<?php
/**
 * Placeholder settings field
 *
 * @package EXT_SIA\Core\Woo\DefaultFields
 */

namespace EXT_SIA\Core\Woo\DefaultFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use EXT_SIA\Core\View;

/**
 * Renders an admin template from view/adminhtml/templates. Has no value.
 *
 * @since 1.0.0
 */
class Placeholder extends \EXT_SIA\Core\Woo\IWooField {

	/**
	 * Render the template named in the field's 'template' key.
	 *
	 * @param string               $section_key Section key.
	 * @param string               $field_key   Field key.
	 * @param array<string, mixed> $field       Field definition.
	 * @return string
	 */
	public function renderField( $section_key, $field_key, $field ) {
		return isset( $field['template'] ) ? View::admin( $field['template'], $field ) : '';
	}
}

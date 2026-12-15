<?php
/**
 * URL settings field
 *
 * @package EXT_SIA\Core\Woo\DefaultFields
 */

namespace EXT_SIA\Core\Woo\DefaultFields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * URL input. Only http and https URLs are kept.
 *
 * @since 1.0.0
 */
class Url extends Text {

	/**
	 * HTML input type.
	 *
	 * @return string
	 */
	protected function inputType() {
		return 'url';
	}

	/**
	 * Keep only http(s) URLs.
	 *
	 * @param mixed                $raw   Raw posted value.
	 * @param array<string, mixed> $field Field definition.
	 * @return string
	 */
	public function sanitize( $raw, $field ) {
		return is_string( $raw ) ? esc_url_raw( trim( $raw ), array( 'http', 'https' ) ) : '';
	}
}

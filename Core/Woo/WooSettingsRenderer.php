<?php
/**
 * Settings renderer
 *
 * @package EXT_SIA\Core\Woo
 */

namespace EXT_SIA\Core\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a settings section from its field definitions using registered field types.
 *
 * @since 1.0.0
 */
class WooSettingsRenderer {

	/**
	 * Registered field types, keyed by type name.
	 *
	 * @var IWooField[]
	 */
	private $fieldTypes = array();

	/**
	 * Field types that render in div containers instead of table rows.
	 *
	 * @var string[]
	 */
	private $containerFieldTypes = array(
		'heading',
	);

	/**
	 * Singleton instance of this class.
	 *
	 * @var WooSettingsRenderer|null
	 */
	private static $instance = null;

	/**
	 * Gets singleton instance.
	 *
	 * @return WooSettingsRenderer
	 */
	public static function getInstance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Renders a complete section of settings fields.
	 *
	 * @param string               $section_key    The key identifier for the section.
	 * @param array<string, mixed> $section_fields Fields to render.
	 * @return string HTML output of the rendered section.
	 */
	public function renderSection( $section_key, $section_fields ) {
		if ( ! is_array( $section_fields ) ) {
			return '';
		}

		$html       = '';
		$table_open = false;

		foreach ( $section_fields as $field_key => $field ) {
			if ( ! is_array( $field ) || ! isset( $field['type'] ) ) {
				continue;
			}

			$type = $field['type'];
			if ( ! isset( $this->fieldTypes[ $type ] ) ) {
				continue;
			}

			if ( $this->isContainerFieldType( $type ) ) {
				if ( $table_open ) {
					$html      .= '</table>';
					$table_open = false;
				}
				$html .= $this->fieldTypes[ $type ]->renderField( $section_key, $field_key, $field );
				continue;
			}

			if ( ! $table_open ) {
				$html      .= '<table class="form-table">';
				$table_open = true;
			}
			$html .= $this->fieldTypes[ $type ]->renderFieldRow( $section_key, $field_key, $field );
		}

		if ( $table_open ) {
			$html .= '</table>';
		}

		return $html;
	}

	/**
	 * Get a registered field type.
	 *
	 * @param string $type Field type name.
	 * @return IWooField|null
	 */
	public function getField( $type ) {
		return isset( $this->fieldTypes[ $type ] ) ? $this->fieldTypes[ $type ] : null;
	}

	/**
	 * Check if a field type should use container rendering.
	 *
	 * @param string $type The field type to check.
	 * @return bool
	 */
	private function isContainerFieldType( $type ) {
		return in_array( $type, $this->containerFieldTypes, true );
	}

	/**
	 * Add a field type to the container types list.
	 *
	 * @param string $type The field type to add.
	 * @return void
	 */
	public function addContainerFieldType( $type ) {
		if ( ! in_array( $type, $this->containerFieldTypes, true ) ) {
			$this->containerFieldTypes[] = $type;
		}
	}

	/**
	 * Register a field type.
	 *
	 * @param string    $type  Field type name.
	 * @param IWooField $field Field handler.
	 * @return void
	 */
	public function registerField( $type, IWooField $field ) {
		$this->fieldTypes[ $type ] = $field;
	}
}

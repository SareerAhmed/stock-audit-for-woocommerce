<?php
/**
 * WooCommerce settings tab
 *
 * @package EXT_SIA\Core\Woo
 */

namespace EXT_SIA\Core\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds the plugin's tab to WooCommerce → Settings, renders its sections and saves them.
 *
 * WooCommerce checks its own nonce and the manage_woocommerce capability before
 * the woocommerce_settings_save_{tab} action runs. Every posted value is passed
 * through its field type's sanitize() before it is stored.
 *
 * @since 1.0.0
 */
class WooSettingsTab {

	/**
	 * Settings renderer.
	 *
	 * @var WooSettingsRenderer
	 */
	private $settingsRenderer;

	/**
	 * Settings page slug.
	 *
	 * @var string
	 */
	private $slug;

	/**
	 * Settings page label.
	 *
	 * @var string
	 */
	private $label;

	/**
	 * Constructor.
	 *
	 * @param string $slug  Tab slug.
	 * @param string $label Tab label.
	 */
	public function __construct( $slug, $label ) {
		$this->slug             = $slug;
		$this->label            = $label;
		$this->settingsRenderer = WooSettingsRenderer::getInstance();

		$this->registerDefaultFields();

		add_filter( 'woocommerce_settings_tabs_array', array( $this, 'add_settings_tab' ), 50 );
		add_action( 'woocommerce_settings_tabs_' . $this->slug, array( $this, 'settings_tab' ) );
		add_action( 'woocommerce_settings_save_' . $this->slug, array( $this, 'save_settings' ) );
	}

	/**
	 * Initializes the singleton instance.
	 *
	 * @param string $slug  Tab slug.
	 * @param string $label Tab label.
	 * @return WooSettingsTab
	 */
	public static function init( $slug, $label ) {
		static $instance = null;
		if ( null === $instance ) {
			$instance = new self( $slug, $label );
		}
		return $instance;
	}

	/**
	 * Adds this plugin's tab to the WooCommerce settings tabs.
	 *
	 * @param array<string, mixed> $settings_tabs Existing tabs.
	 * @return array<string, mixed>
	 */
	public function add_settings_tab( $settings_tabs ) {
		if ( current_user_can( \EXT_SIA\Core\Capabilities::MANAGE_SETTINGS ) ) {
			$settings_tabs[ $this->slug ] = $this->label;
		}
		return $settings_tabs;
	}

	/**
	 * The section being shown.
	 *
	 * @param array<string, mixed> $sections Section labels keyed by section key.
	 * @return string
	 */
	private function currentSection( $sections ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation parameter.
		$current = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		if ( ! isset( $sections[ $current ] ) ) {
			$keys    = array_keys( $sections );
			$current = (string) reset( $keys );
		}
		return $current;
	}

	/**
	 * Renders section navigation and the current section's fields.
	 *
	 * @return void
	 */
	public function settings_tab() {
		$sections   = \EXT_SIA\Etc\Configs::getSectionLabels();
		$renderable = WooSettings::getRenderableSettings();
		$current    = $this->currentSection( $sections );
		$keys       = array_keys( $sections );
		$last       = end( $keys );

		echo '<ul class="subsubsub">';
		foreach ( $sections as $id => $label ) {
			$url = admin_url( 'admin.php?page=wc-settings&tab=' . $this->slug . '&section=' . $id );
			echo '<li><a href="' . esc_url( $url ) . '" class="' . ( $current === $id ? 'current' : '' ) . '">' . esc_html( $label ) . '</a>' . ( $last !== $id ? ' | ' : '' ) . '</li>';
		}
		echo '</ul><br class="clear" />';

		if ( isset( $renderable[ $current ] ) ) {
			echo '<input type="hidden" name="ext_sia_settings_section" value="' . esc_attr( $current ) . '" />';
			// Field classes escape every attribute and text node they output.
			echo $this->settingsRenderer->renderSection( $current, $renderable[ $current ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The field classes escape every attribute and text node they output.
		}
	}

	/**
	 * Saves the posted section.
	 *
	 * @return void
	 */
	public function save_settings() {
		if ( ! current_user_can( \EXT_SIA\Core\Capabilities::MANAGE_SETTINGS ) ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WC_Admin_Settings::save() verifies the woocommerce-settings nonce before this action.
		$section = isset( $_POST['ext_sia_settings_section'] ) ? sanitize_key( wp_unslash( $_POST['ext_sia_settings_section'] ) ) : '';
		$posted  = ( '' !== $section && isset( $_POST[ $section ] ) && is_array( $_POST[ $section ] ) ) ? wp_unslash( $_POST[ $section ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitised below by its field type.
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$definitions = \EXT_SIA\Etc\Configs::getDefaults();
		if ( '' === $section || ! isset( $definitions[ $section ] ) ) {
			return;
		}

		$values = array();
		foreach ( $definitions[ $section ] as $field_key => $field ) {
			if ( ! is_array( $field ) || ! array_key_exists( 'value', $field ) ) {
				continue;
			}
			$handler = $this->settingsRenderer->getField( $field['type'] );
			if ( null === $handler ) {
				continue;
			}
			$raw                  = isset( $posted[ $field_key ] ) ? $posted[ $field_key ] : null;
			$values[ $field_key ] = array( 'value' => $handler->sanitize( $raw, $field ) );
		}

		WooSettings::getInstance()->updateSection( $section, $values );
	}

	/**
	 * Register the field types this plugin uses.
	 *
	 * @return void
	 */
	private function registerDefaultFields() {
		$this->settingsRenderer->registerField( 'checkbox', new DefaultFields\Checkbox() );
		$this->settingsRenderer->registerField( 'select', new DefaultFields\Select() );
		$this->settingsRenderer->registerField( 'multi-select', new DefaultFields\MultiSelect() );
		$this->settingsRenderer->registerField( 'text', new DefaultFields\Text() );
		$this->settingsRenderer->registerField( 'url', new DefaultFields\Url() );
		$this->settingsRenderer->registerField( 'textarea', new DefaultFields\Textarea() );
		$this->settingsRenderer->registerField( 'number', new DefaultFields\Number() );
		$this->settingsRenderer->registerField( 'heading', new DefaultFields\Heading() );
		$this->settingsRenderer->registerField( 'placeholder', new DefaultFields\Placeholder() );
	}

	/**
	 * Register a custom field type.
	 *
	 * @param string    $type  Field type name.
	 * @param IWooField $field Field handler.
	 * @return void
	 */
	public static function RegisterCustomFieldType( $type, $field ) { // phpcs:ignore WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid -- Name kept from the reference framework.
		WooSettingsRenderer::getInstance()->registerField( $type, $field );
	}
}

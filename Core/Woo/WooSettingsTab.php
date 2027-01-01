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

		// Section heading and what it is for, as WooCommerce's own settings sections show them.
		$descriptions = \EXT_SIA\Etc\Configs::getSectionDescriptions();
		echo '<h2>' . esc_html( $sections[ $current ] ) . '</h2>';
		if ( ! empty( $descriptions[ $current ] ) ) {
			echo '<div id="' . esc_attr( 'ext-sia-' . $current . '-description' ) . '"><p>' . esc_html( $descriptions[ $current ] ) . '</p></div>';
		}

		if ( \EXT_SIA\Controllers\Admin\RolesSettings::SECTION === $current ) {
			\EXT_SIA\Controllers\Admin\RolesSettings::render();
			return;
		}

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

		if ( \EXT_SIA\Controllers\Admin\RolesSettings::SECTION === $section ) {
			\EXT_SIA\Controllers\Admin\RolesSettings::save( $posted );
			return;
		}

		$definitions = \EXT_SIA\Etc\Configs::getDefaults();
		if ( '' === $section || ! isset( $definitions[ $section ] ) ) {
			return;
		}

		$stored = WooSettings::getSettings();
		$values = array();
		foreach ( $definitions[ $section ] as $field_key => $field ) {
			if ( ! is_array( $field ) || ! array_key_exists( 'value', $field ) ) {
				continue;
			}
			$handler = $this->settingsRenderer->getField( $field['type'] );
			if ( null === $handler ) {
				continue;
			}
			$raw      = isset( $posted[ $field_key ] ) ? $posted[ $field_key ] : null;
			$previous = isset( $stored[ $section ][ $field_key ]['value'] ) ? $stored[ $section ][ $field_key ]['value'] : $field['value'];
			$value    = $this->validate( $field, $raw, $handler->sanitize( $raw, $field ), $previous );

			$values[ $field_key ] = array( 'value' => $value );
		}

		WooSettings::getInstance()->updateSection( $section, $values );
	}

	/**
	 * Checks a sanitised value. A value that cannot be used keeps the saved one;
	 * a value that was changed to fit is saved changed. Either way the reason is
	 * shown above the form with the WooCommerce settings notices.
	 *
	 * Rules: 'validate' => 'time' (HH:MM, 24-hour), 'validate' => 'emails' (one
	 * address per line), and min/max on number fields.
	 *
	 * @param array<string, mixed> $field     Field definition.
	 * @param mixed                $raw       Raw posted value.
	 * @param mixed                $sanitized Value from the field handler.
	 * @param mixed                $previous  Saved value.
	 * @return mixed Value to save.
	 */
	private function validate( array $field, $raw, $sanitized, $previous ) {
		$label = isset( $field['label'] ) ? (string) $field['label'] : '';
		$rule  = isset( $field['validate'] ) ? (string) $field['validate'] : '';

		if ( 'time' === $rule ) {
			if ( preg_match( '/^([01]?\d|2[0-3]):([0-5]\d)$/', trim( (string) $sanitized ), $parts ) ) {
				return sprintf( '%02d:%s', (int) $parts[1], $parts[2] );
			}
			self::addError(
				/* translators: 1: field label, 2: the value that was kept */
				sprintf( __( '%1$s: enter a time as HH:MM in 24-hour format, for example 09:00. The saved value %2$s was kept.', 'stock-audit-for-woocommerce' ), $label, (string) $previous )
			);
			return $previous;
		}

		if ( 'emails' === $rule ) {
			$good = array();
			$bad  = array();
			foreach ( preg_split( '/[\s,;]+/', (string) $sanitized, -1, PREG_SPLIT_NO_EMPTY ) as $address ) {
				if ( is_email( $address ) ) {
					$good[] = sanitize_email( $address );
				} else {
					$bad[] = $address;
				}
			}
			if ( $bad ) {
				self::addError(
					/* translators: 1: field label, 2: comma-separated invalid addresses */
					sprintf( __( '%1$s: these are not valid email addresses and were removed: %2$s', 'stock-audit-for-woocommerce' ), $label, implode( ', ', $bad ) )
				);
			}
			return implode( "\n", array_unique( $good ) );
		}

		if ( 'number' === ( isset( $field['type'] ) ? $field['type'] : '' ) && null !== $raw && '' !== $raw ) {
			if ( ! is_scalar( $raw ) || ! is_numeric( $raw ) ) {
				self::addError(
					/* translators: 1: field label, 2: the value that was kept */
					sprintf( __( '%1$s: enter a number. The saved value %2$s was kept.', 'stock-audit-for-woocommerce' ), $label, (string) $previous )
				);
				return $previous;
			}
			if ( isset( $field['min'] ) && (float) $raw < (float) $field['min'] ) {
				self::addError(
					/* translators: 1: field label, 2: lowest value allowed */
					sprintf( __( '%1$s: the lowest value allowed is %2$s, so %2$s was saved.', 'stock-audit-for-woocommerce' ), $label, (string) $field['min'] )
				);
			} elseif ( isset( $field['max'] ) && (float) $raw > (float) $field['max'] ) {
				self::addError(
					/* translators: 1: field label, 2: highest value allowed */
					sprintf( __( '%1$s: the highest value allowed is %2$s, so %2$s was saved.', 'stock-audit-for-woocommerce' ), $label, (string) $field['max'] )
				);
			}
		}

		return $sanitized;
	}

	/**
	 * Shows an error above the settings form.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	private static function addError( $message ) {
		if ( class_exists( 'WC_Admin_Settings' ) ) {
			\WC_Admin_Settings::add_error( $message );
		}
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

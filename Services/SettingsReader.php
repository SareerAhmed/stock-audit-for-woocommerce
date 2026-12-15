<?php
/**
 * Settings reader
 *
 * @package EXT_SIA\Services
 */

namespace EXT_SIA\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads plugin settings from the WooCommerce settings option.
 *
 * Values are stored as array( 'value' => ... ) and are sometimes nested
 * again when a field itself contains an array. This reader unwraps that
 * shape and never trusts a value posted by the browser.
 */
class SettingsReader {

	/**
	 * Full settings array, or defaults when nothing has been saved.
	 *
	 * @return array<string, mixed>
	 */
	public static function all() {
		if ( class_exists( '\EXT_SIA\Core\Woo\WooSettings' ) ) {
			$settings = \EXT_SIA\Core\Woo\WooSettings::getSettings();
			if ( is_array( $settings ) ) {
				return $settings;
			}
		}
		$settings = get_option( \EXT_SIA\Etc\Configs::EXT_SETTINGS_KEY, array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Unwrap a stored field down to its scalar or list value.
	 *
	 * @param mixed $raw Stored field.
	 * @return mixed
	 */
	public static function unwrap( $raw ) {
		$guard = 0;
		while ( is_array( $raw ) && array_key_exists( 'value', $raw ) && $guard < 6 ) {
			$raw = $raw['value'];
			++$guard;
		}
		return $raw;
	}

	/**
	 * Read one setting.
	 *
	 * @param string $section Section key.
	 * @param string $key     Field key.
	 * @param mixed  $default_value Value when the field has never been saved.
	 * @return mixed
	 */
	public static function value( $section, $key, $default_value = null ) {
		$settings = self::all();
		if ( ! isset( $settings[ $section ] ) || ! is_array( $settings[ $section ] ) || ! array_key_exists( $key, $settings[ $section ] ) ) {
			return $default_value;
		}
		$value = self::unwrap( $settings[ $section ][ $key ] );
		if ( null === $value || '' === $value ) {
			return $default_value;
		}
		return $value;
	}

	/**
	 * Decode a stored JSON list.
	 *
	 * Valid JSON is decoded as stored. Backslashes are removed only when the
	 * raw string is not valid JSON, so escaped quotes inside a value stay intact.
	 *
	 * @param mixed $raw Stored field, wrapped value, JSON string, or list.
	 * @return array<string, mixed>
	 */
	public static function jsonList( $raw ) {
		$raw = self::unwrap( $raw );
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		$decoded = json_decode( $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			$decoded = json_decode( wp_unslash( $raw ), true );
		}
		if ( is_string( $decoded ) ) {
			$again = json_decode( $decoded, true );
			if ( JSON_ERROR_NONE === json_last_error() ) {
				$decoded = $again;
			}
		}

		return is_array( $decoded ) ? $decoded : array();
	}
}

<?php
/**
 * Settings storage
 *
 * @package EXT_SIA\Core\Woo
 */

namespace EXT_SIA\Core\Woo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings class for managing plugin configuration.
 *
 * All sections are stored in one option (Etc\Configs::EXT_SETTINGS_KEY).
 * Missing sections or fields fall back to the defaults from Etc\Configs.
 *
 * @package EXT_SIA
 * @since 1.0.0
 */
class WooSettings {

	/**
	 * Option name used to store settings.
	 */
	const SETTINGS_KEY = \EXT_SIA\Etc\Configs::EXT_SETTINGS_KEY;

	/**
	 * Stores the plugin settings array.
	 *
	 * @var array<string, mixed>
	 */
	private $settings;

	/**
	 * Singleton instance of this class.
	 *
	 * @var WooSettings|null
	 */
	private static $instance = null;

	/**
	 * Loads settings from the option, merged over the defaults.
	 */
	private function __construct() {
		$this->settings = self::getSettings();
	}

	/**
	 * Gets singleton instance.
	 *
	 * @return WooSettings
	 */
	public static function getInstance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Stored settings merged over defaults, in the stored shape.
	 *
	 * @return array<string, mixed>
	 */
	public static function getSettings() {
		$defaults = WooDefaults::getDefaultsValues();
		$stored   = get_option( self::SETTINGS_KEY, array() );
		if ( ! is_array( $stored ) ) {
			return $defaults;
		}
		foreach ( $stored as $section => $fields ) {
			if ( isset( $defaults[ $section ] ) && is_array( $fields ) ) {
				$defaults[ $section ] = array_merge( $defaults[ $section ], $fields );
			}
		}
		return $defaults;
	}

	/**
	 * Definitions with stored values, ready for rendering.
	 *
	 * @return array<string, mixed>
	 */
	public static function getRenderableSettings() {
		return WooDefaults::getRenderableSettings( static::getSettings() );
	}

	/**
	 * Resets all plugin settings to defaults.
	 *
	 * @return void
	 */
	public static function restoreDefaultSettings() {
		update_option( self::SETTINGS_KEY, WooDefaults::getDefaultsValues() );
		if ( null !== self::$instance ) {
			self::$instance->settings = self::getSettings();
		}
	}

	/**
	 * Gets the default settings array.
	 *
	 * @return array<string, mixed>
	 */
	public function getDefaultSettings() {
		return WooDefaults::getDefaultsValues();
	}

	/**
	 * Gets complete settings array.
	 *
	 * @return array<string, mixed>
	 */
	public function getAllSettings() {
		return $this->settings;
	}

	/**
	 * Saves current settings.
	 *
	 * @return bool
	 */
	public function saveSettings() {
		return update_option( self::SETTINGS_KEY, $this->settings );
	}

	/**
	 * Replaces one section and saves. Values must already be sanitised.
	 *
	 * @param string               $section The settings section to update.
	 * @param array<string, mixed> $data    The section values in the stored shape.
	 * @return bool
	 */
	public function updateSection( $section, $data ) {
		$this->settings[ $section ] = $data;
		return $this->saveSettings();
	}
}

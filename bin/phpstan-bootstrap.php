<?php
/**
 * PHPStan bootstrap: the plugin's own constants, which the main plugin file
 * defines at run time. Development only; bin/ is not shipped.
 *
 * @package EXT_SIA
 */

define( 'EXT_SIA_VERSION', '1.0.0' );
define( 'EXT_SIA_FILE', __DIR__ . '/../stock-audit-for-woocommerce.php' );
define( 'EXT_SIA_PLUGIN_DIR', dirname( __DIR__ ) . '/' );
define( 'EXT_SIA_PLUGIN_URL', 'https://example.org/wp-content/plugins/stock-audit-for-woocommerce/' );
define( 'EXT_SIA_PLUGIN_BASENAME', 'stock-audit-for-woocommerce/stock-audit-for-woocommerce.php' );
define( 'EXT_SIA_ASSETS_DIR', EXT_SIA_PLUGIN_DIR . 'assets/' );
define( 'EXT_SIA_ASSETS_URL', EXT_SIA_PLUGIN_URL . 'assets/' );
define( 'EXT_SIA_TEXT_DOMAIN', 'stock-audit-for-woocommerce' );

// WordPress defines DB_NAME in wp-config.php, which the stubs do not cover.
if ( ! defined( 'DB_NAME' ) ) {
	define( 'DB_NAME', 'wordpress' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, defined here only so PHPStan knows it.
}

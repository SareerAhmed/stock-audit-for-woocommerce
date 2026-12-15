<?php
/**
 * Request registry
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-request "already being logged" registry (SPEC 11.3).
 *
 * When WooCommerce starts changing a product's stock, the "before" quantity
 * and the resolved context are kept here until the change finishes. While a
 * product is pending, other signals for it (a second before-hook, the _stock
 * meta hooks fired by WooCommerce's own save) are ignored, so one change
 * makes exactly one ledger line.
 *
 * @package EXT_SIA\Services\Ledger
 * @since 1.0.0
 */
class RequestRegistry {

	/**
	 * Pending changes keyed by product id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static $pending = array();

	/**
	 * Old setting values keyed by product id, then setting name.
	 *
	 * @var array<int, array<string, string>>
	 */
	private static $settings = array();

	/**
	 * Whether a stock change is pending for a product.
	 *
	 * @param int $product_id Product id.
	 * @return bool
	 */
	public static function isPending( $product_id ) {
		return isset( self::$pending[ (int) $product_id ] );
	}

	/**
	 * Starts a pending change.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $data       qty_before (float|null), context (array), detected (array).
	 * @return void
	 */
	public static function start( $product_id, array $data ) {
		self::$pending[ (int) $product_id ] = $data;
	}

	/**
	 * Ends a pending change and returns it.
	 *
	 * @param int $product_id Product id.
	 * @return array<string, mixed>|null
	 */
	public static function take( $product_id ) {
		$id = (int) $product_id;
		if ( ! isset( self::$pending[ $id ] ) ) {
			return null;
		}
		$data = self::$pending[ $id ];
		unset( self::$pending[ $id ] );
		return $data;
	}

	/**
	 * Remembers the old values of settings about to change.
	 *
	 * @param int                  $product_id Product id.
	 * @param array<string, mixed> $old        Setting name => old value.
	 * @return void
	 */
	public static function rememberSettings( $product_id, array $old ) {
		self::$settings[ (int) $product_id ] = $old;
	}

	/**
	 * Returns and forgets remembered setting values.
	 *
	 * @param int $product_id Product id.
	 * @return array<string, mixed>
	 */
	public static function takeSettings( $product_id ) {
		$id  = (int) $product_id;
		$old = isset( self::$settings[ $id ] ) ? self::$settings[ $id ] : array();
		unset( self::$settings[ $id ] );
		return $old;
	}

	/**
	 * Clears everything.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$pending  = array();
		self::$settings = array();
	}
}

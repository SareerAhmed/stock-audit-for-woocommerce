<?php
/**
 * Request context
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Carries "why" information (type, source, reason, note, order, reference)
 * from the place that knows it to the ledger writer, within one request.
 *
 * Two kinds of context:
 * - Frames: request-wide, stacked. The newest value of each key wins.
 *   Example: the product screen pushes type "manual", source "product_screen".
 * - Armed: one-shot, for one product. Consumed by that product's next stock
 *   change. Example: checkout arms "sale" for the product of each order line.
 *
 * Keys: type, source, reason_id, note, order_id, order_item_id, ref_type,
 * ref_id, corrects_id, location_id, attachment_id, expected_change (the
 * quantity change when the caller knows it, e.g. -2 for a sale of two).
 *
 * Static per request (see BUILD-PLAN N13). CLI and Action Scheduler batches
 * call reset() between items.
 *
 * @package EXT_SIA\Services\Ledger
 * @since 1.0.0
 */
class RequestContext {

	/**
	 * Request-wide frames, keyed by token.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private static $frames = array();

	/**
	 * One-shot contexts per product id, oldest first (two order lines can hold
	 * the same product).
	 *
	 * @var array<int, array<int, array<string, mixed>>>
	 */
	private static $armed = array();

	/**
	 * Last frame token.
	 *
	 * @var int
	 */
	private static $nextToken = 0;

	/**
	 * Adds a request-wide frame.
	 *
	 * @param array<string, mixed> $context Context keys.
	 * @return int Token for pop().
	 */
	public static function push( array $context ) {
		++self::$nextToken;
		self::$frames[ self::$nextToken ] = $context;
		return self::$nextToken;
	}

	/**
	 * Removes a frame added by push().
	 *
	 * @param int $token Token returned by push().
	 * @return void
	 */
	public static function pop( $token ) {
		unset( self::$frames[ (int) $token ] );
	}

	/**
	 * Runs a callback with a frame in place, then removes it.
	 *
	 * @param array<string, mixed> $context  Context keys.
	 * @param callable             $callback Callback.
	 * @return mixed The callback's return value.
	 */
	public static function with( array $context, callable $callback ) {
		$token = self::push( $context );
		try {
			return call_user_func( $callback );
		} finally {
			self::pop( $token );
		}
	}

	/**
	 * Arms a one-shot context for a product's next stock change.
	 *
	 * @param int                  $product_id Id of the product that holds the stock.
	 * @param array<string, mixed> $context    Context keys.
	 * @return void
	 */
	public static function arm( $product_id, array $context ) {
		self::$armed[ (int) $product_id ][] = $context;
	}

	/**
	 * Removes all armed contexts of a product that were not used.
	 *
	 * @param int $product_id Product id.
	 * @return void
	 */
	public static function disarm( $product_id ) {
		unset( self::$armed[ (int) $product_id ] );
	}

	/**
	 * Merged request-wide frames, without consuming anything.
	 *
	 * @return array<string, mixed>
	 */
	public static function current() {
		$merged = array();
		foreach ( self::$frames as $frame ) {
			$merged = array_merge( $merged, $frame );
		}
		return $merged;
	}

	/**
	 * Context for one product's stock change: frames, then its armed context
	 * (consumed).
	 *
	 * @param int $product_id Product id.
	 * @return array<string, mixed>
	 */
	public static function takeFor( $product_id ) {
		$context = self::current();
		$id      = (int) $product_id;
		if ( ! empty( self::$armed[ $id ] ) ) {
			$context = array_merge( $context, array_shift( self::$armed[ $id ] ) );
			if ( empty( self::$armed[ $id ] ) ) {
				unset( self::$armed[ $id ] );
			}
		}
		return $context;
	}

	/**
	 * Clears everything.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$frames = array();
		self::$armed  = array();
	}
}

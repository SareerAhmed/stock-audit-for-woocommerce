<?php
/**
 * Price and cost change capture
 *
 * @package EXT_SIA\Controllers
 */

namespace EXT_SIA\Controllers;

use EXT_SIA\Services\Cost\PriceHistoryRepository;
use EXT_SIA\Services\Ledger\RequestContext;
use EXT_SIA\Services\Ledger\SourceDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PriceCaptureController
 *
 * Records regular price, sale price, sale dates and cost changes on products
 * and variations (SPEC 7.7). WooCommerce writes each of these to its own post
 * meta (see VERIFY-NOTES M4), so listening to the meta hooks catches every
 * path: product screen, quick/bulk edit, REST, CLI, imports, scheduled sales,
 * other plugins and direct meta writes. Who and source come from the same
 * request context and detector as the stock ledger.
 *
 * @package EXT_SIA
 * @subpackage Controllers
 * @since 1.0.0
 */
class PriceCaptureController {

	/**
	 * Old values waiting for their "after" hook, keyed "post_id|meta_key".
	 *
	 * @var array<string, mixed>
	 */
	private static $pending = array();

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'update_post_meta', array( __CLASS__, 'beforeChange' ), 10, 3 );
		add_action( 'delete_post_meta', array( __CLASS__, 'beforeDelete' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'afterChange' ), 10, 4 );
		add_action( 'added_post_meta', array( __CLASS__, 'afterAdd' ), 10, 4 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'afterDelete' ), 10, 3 );
	}

	/**
	 * Before update_post_meta(): remembers the old value.
	 *
	 * @param int    $meta_id   Meta id.
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Meta key.
	 * @return void
	 */
	public static function beforeChange( $meta_id, $object_id, $meta_key ) {
		self::remember( $object_id, $meta_key );
	}

	/**
	 * Before delete_post_meta(): remembers the old value.
	 *
	 * @param string[] $meta_ids  Meta ids.
	 * @param int      $object_id Post id.
	 * @param string   $meta_key  Meta key.
	 * @return void
	 */
	public static function beforeDelete( $meta_ids, $object_id, $meta_key ) {
		self::remember( $object_id, $meta_key );
	}

	/**
	 * After update_post_meta().
	 *
	 * @param int    $meta_id    Meta id.
	 * @param int    $object_id  Post id.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value New value.
	 * @return void
	 */
	public static function afterChange( $meta_id, $object_id, $meta_key, $meta_value ) {
		$key = $object_id . '|' . $meta_key;
		if ( ! array_key_exists( $key, self::$pending ) ) {
			return;
		}
		$old = self::$pending[ $key ];
		unset( self::$pending[ $key ] );
		self::record( $object_id, $meta_key, $old, $meta_value );
	}

	/**
	 * After add_post_meta(): the field had no value before.
	 *
	 * @param int    $meta_id    Meta id.
	 * @param int    $object_id  Post id.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Value.
	 * @return void
	 */
	public static function afterAdd( $meta_id, $object_id, $meta_key, $meta_value ) {
		if ( '' === PriceHistoryRepository::fieldForMeta( $meta_key ) || ! self::isProductPost( $object_id ) ) {
			return;
		}
		self::record( $object_id, $meta_key, null, $meta_value );
	}

	/**
	 * After delete_post_meta(): the field is now empty.
	 *
	 * @param string[] $meta_ids  Meta ids.
	 * @param int      $object_id Post id.
	 * @param string   $meta_key  Meta key.
	 * @return void
	 */
	public static function afterDelete( $meta_ids, $object_id, $meta_key ) {
		$key = $object_id . '|' . $meta_key;
		if ( ! array_key_exists( $key, self::$pending ) ) {
			return;
		}
		$old = self::$pending[ $key ];
		unset( self::$pending[ $key ] );
		self::record( $object_id, $meta_key, $old, null );
	}

	/**
	 * Clears request state (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$pending = array();
	}

	/**
	 * Stores the current value of a tracked key before it changes.
	 *
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Meta key.
	 * @return void
	 */
	private static function remember( $object_id, $meta_key ) {
		if ( '' === PriceHistoryRepository::fieldForMeta( $meta_key ) || ! self::isProductPost( $object_id ) ) {
			return;
		}
		self::$pending[ $object_id . '|' . $meta_key ] = get_post_meta( (int) $object_id, $meta_key, true );
	}

	/**
	 * Writes the history row with who and source.
	 *
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Meta key.
	 * @param mixed  $old_value Old value.
	 * @param mixed  $new_value New value.
	 * @return void
	 */
	private static function record( $object_id, $meta_key, $old_value, $new_value ) {
		$field = PriceHistoryRepository::fieldForMeta( $meta_key );
		if ( '' === $field ) {
			return;
		}
		$detected = SourceDetector::detect( RequestContext::current() );
		PriceHistoryRepository::record(
			array(
				'product_id' => (int) $object_id,
				'field'      => $field,
				'old_value'  => $old_value,
				'new_value'  => $new_value,
				'source'     => $detected['source'],
			)
		);
	}

	/**
	 * Whether a post is a product or variation.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	private static function isProductPost( $post_id ) {
		return in_array( get_post_type( (int) $post_id ), array( 'product', 'product_variation' ), true );
	}
}

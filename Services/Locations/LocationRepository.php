<?php
/**
 * Own locations: add, rename, delete
 *
 * @package EXT_SIA\Services\Locations
 */

namespace EXT_SIA\Services\Locations;

use EXT_SIA\PostTypes\LocationPostType;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LocationRepository
 *
 * Writes the own locations (BUILD-PLAN 5.22). A location holding stock
 * cannot be deleted: its stock must first be moved (transfer) or counted
 * out, so no unit disappears from the location figures without a ledger
 * line.
 *
 * @package EXT_SIA
 * @subpackage Services\Locations
 * @since 1.0.0
 */
class LocationRepository {

	/**
	 * Adds a location.
	 *
	 * @param string $name Name.
	 * @return array<string, mixed>|\WP_Error id, name.
	 */
	public static function create( $name ) {
		$name = self::cleanName( $name );
		if ( is_wp_error( $name ) ) {
			return $name;
		}
		$id = wp_insert_post(
			array(
				'post_type'   => LocationPostType::SLUG(),
				'post_status' => 'publish',
				'post_title'  => $name,
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return self::error( 'ext_sia_location_failed', __( 'The location could not be saved.', 'stock-audit-for-woocommerce' ), 500 );
		}
		OwnLocations::forgetList();
		return array(
			'id'   => (int) $id,
			'name' => $name,
		);
	}

	/**
	 * Renames a location.
	 *
	 * @param int    $id   Location.
	 * @param string $name Name.
	 * @return array<string, mixed>|\WP_Error id, name.
	 */
	public static function rename( $id, $name ) {
		if ( ! OwnLocations::isOwn( (int) $id ) ) {
			return self::notFound();
		}
		$name = self::cleanName( $name, (int) $id );
		if ( is_wp_error( $name ) ) {
			return $name;
		}
		$ok = wp_update_post(
			array(
				'ID'         => (int) $id,
				'post_title' => $name,
			),
			true
		);
		if ( is_wp_error( $ok ) ) {
			return self::error( 'ext_sia_location_failed', __( 'The location could not be saved.', 'stock-audit-for-woocommerce' ), 500 );
		}
		OwnLocations::forgetList();
		return array(
			'id'   => (int) $id,
			'name' => $name,
		);
	}

	/**
	 * Deletes a location that holds no stock.
	 *
	 * @param int $id Location.
	 * @return array<string, mixed>|\WP_Error deleted, id.
	 */
	public static function delete( $id ) {
		$id = (int) $id;
		if ( ! OwnLocations::isOwn( $id ) ) {
			return self::notFound();
		}
		$products = OwnLocations::productsAt( $id );
		foreach ( $products as $product_id ) {
			if ( abs( OwnLocations::stockOf( $product_id, $id ) ) > 0.00001 ) {
				return self::error( 'ext_sia_location_has_stock', __( 'This location still holds stock. Move it to another location first (Stock Adjustments › Transfer).', 'stock-audit-for-woocommerce' ), 409 );
			}
		}
		foreach ( $products as $product_id ) {
			$stored = get_post_meta( $product_id, OwnLocations::META, true );
			if ( is_array( $stored ) ) {
				unset( $stored[ $id ] );
				if ( $stored ) {
					update_post_meta( $product_id, OwnLocations::META, $stored );
				} else {
					delete_post_meta( $product_id, OwnLocations::META );
				}
			}
		}
		wp_delete_post( $id, true );
		OwnLocations::forgetList();
		return array(
			'deleted' => true,
			'id'      => $id,
		);
	}

	/**
	 * A clean, unique name.
	 *
	 * @param string $name Name.
	 * @param int    $id   Location being renamed (0 = new).
	 * @return string|\WP_Error
	 */
	private static function cleanName( $name, $id = 0 ) {
		$name = trim( sanitize_text_field( (string) $name ) );
		if ( '' === $name ) {
			return self::error( 'ext_sia_location_name', __( 'Enter a name for the location.', 'stock-audit-for-woocommerce' ) );
		}
		$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 100 ) : substr( $name, 0, 100 );
		$same = strtolower( $name );
		if ( strtolower( OwnLocations::defaultName() ) === $same ) {
			return self::error( 'ext_sia_location_name', __( 'That name is used by the default location.', 'stock-audit-for-woocommerce' ) );
		}
		foreach ( OwnLocations::all() as $location ) {
			if ( (int) $location['id'] !== (int) $id && strtolower( (string) $location['name'] ) === $same ) {
				return self::error( 'ext_sia_location_name', __( 'A location with that name already exists.', 'stock-audit-for-woocommerce' ) );
			}
		}
		return $name;
	}

	/**
	 * Not found error.
	 *
	 * @return \WP_Error
	 */
	private static function notFound() {
		return self::error( 'ext_sia_location_not_found', __( 'Location not found.', 'stock-audit-for-woocommerce' ), 404 );
	}

	/**
	 * Error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return \WP_Error
	 */
	private static function error( $code, $message, $status = 400 ) {
		return new \WP_Error( $code, $message, array( 'status' => $status ) );
	}
}

<?php
/**
 * Saved ledger views
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SavedViews
 *
 * Named ledger filter sets, stored per user in user meta `ext_sia_saved_views`
 * (BUILD-PLAN Q2). Filters are cleaned by LedgerQuery::sanitize(), so a saved
 * view holds exactly what a linkable URL holds.
 *
 * @package EXT_SIA
 * @subpackage Services\Ledger
 * @since 1.0.0
 */
class SavedViews {

	/**
	 * User meta key.
	 */
	const META = 'ext_sia_saved_views';

	/**
	 * Most views per user.
	 */
	const MAX = 50;

	/**
	 * A user's views, oldest first.
	 *
	 * @param int $user_id User id.
	 * @return array<int, array<string, mixed>> id, name, filters.
	 */
	public static function all( $user_id ) {
		$views = get_user_meta( (int) $user_id, self::META, true );
		if ( ! is_array( $views ) ) {
			return array();
		}
		$out = array();
		foreach ( $views as $view ) {
			if ( is_array( $view ) && isset( $view['id'], $view['name'], $view['filters'] ) && is_array( $view['filters'] ) ) {
				$out[] = array(
					'id'      => (string) $view['id'],
					'name'    => (string) $view['name'],
					'filters' => LedgerQuery::sanitize( $view['filters'] ),
				);
			}
		}
		return $out;
	}

	/**
	 * Saves a view; a view with the same name is replaced.
	 *
	 * @param int                  $user_id User id.
	 * @param string               $name    Name.
	 * @param array<string, mixed> $filters Filters.
	 * @return array<string, mixed>|\WP_Error The saved view.
	 */
	public static function save( $user_id, $name, array $filters ) {
		$name = substr( sanitize_text_field( (string) $name ), 0, 100 );
		if ( '' === $name ) {
			return new \WP_Error( 'ext_sia_view_name', __( 'Give the view a name.', 'stock-audit-for-woocommerce' ), array( 'status' => 400 ) );
		}

		$views = self::all( $user_id );
		$view  = array(
			'id'      => substr( md5( $name . wp_rand() ), 0, 12 ),
			'name'    => $name,
			'filters' => LedgerQuery::sanitize( $filters ),
		);

		foreach ( $views as $i => $existing ) {
			if ( 0 === strcasecmp( $existing['name'], $name ) ) {
				$view['id']  = $existing['id'];
				$views[ $i ] = $view;
				update_user_meta( (int) $user_id, self::META, $views );
				return $view;
			}
		}

		if ( count( $views ) >= self::MAX ) {
			return new \WP_Error( 'ext_sia_view_limit', __( 'You have too many saved views. Delete one first.', 'stock-audit-for-woocommerce' ), array( 'status' => 400 ) );
		}
		$views[] = $view;
		update_user_meta( (int) $user_id, self::META, $views );
		return $view;
	}

	/**
	 * Deletes a view.
	 *
	 * @param int    $user_id User id.
	 * @param string $id      View id.
	 * @return bool Whether it existed.
	 */
	public static function delete( $user_id, $id ) {
		$views = self::all( $user_id );
		$left  = array_values(
			array_filter(
				$views,
				function ( $view ) use ( $id ) {
					return $view['id'] !== (string) $id;
				}
			)
		);
		if ( count( $left ) === count( $views ) ) {
			return false;
		}
		update_user_meta( (int) $user_id, self::META, $left );
		return true;
	}
}

<?php
/**
 * PHPStan stubs for the optional Multi Locations Inventory Management plugin
 * (Extendons, checked against 1.0.2): only the methods this plugin calls, with
 * the signatures of that version. The integration checks class_exists() first.
 * Development only; bin/ is not shipped.
 *
 * @package EXT_SIA
 */

// phpcs:disable -- Signatures copied from another plugin's code for static analysis only.

namespace EXT_MIM\Models {

	/**
	 * Per-location stock of products.
	 */
	class ProductInventoryModel {

		/**
		 * @param int $post_id Product or variation ID.
		 * @return bool
		 */
		public static function usesMultiInventory( $post_id ) {
			return false;
		}

		/**
		 * @param int $post_id Product or variation ID.
		 * @return array<int, array<string, mixed>>
		 */
		public static function getLocationSlices( $post_id ) {
			return array();
		}

		/**
		 * @param int $post_id Product or variation ID.
		 * @return int
		 */
		public static function getResolvedDefaultLocationId( $post_id ) {
			return 0;
		}

		/**
		 * @param int $location_id Location post ID.
		 * @return int[]
		 */
		public static function getAssignedProductIds( $location_id ) {
			return array();
		}
	}
}

namespace EXT_MIM\Services {

	/**
	 * Stock movements between locations.
	 */
	class StockMovementService {

		/**
		 * @param int                  $post_id       Product or variation ID.
		 * @param int                  $location_id   Location ID (0 = default inventory).
		 * @param int                  $qty_change    Signed quantity change.
		 * @param string               $movement_type Log type.
		 * @param array<string, mixed> $context       Optional order_id, note.
		 * @return bool
		 */
		public static function adjust( $post_id, $location_id, $qty_change, $movement_type, array $context = array() ) {
			return false;
		}
	}
}

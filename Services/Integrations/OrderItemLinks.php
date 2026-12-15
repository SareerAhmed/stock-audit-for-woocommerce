<?php
/**
 * Integration: Composite Products, Product Bundles, Subscriptions
 *
 * @package EXT_SIA\Services\Integrations
 */

namespace EXT_SIA\Services\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OrderItemLinks
 *
 * Links order stock lines to what they belong to (SPEC 7.1, 11.5;
 * VERIFY-NOTES M14). Each component of a composite or bundle is its own
 * order item, and WooCommerce reduces its stock like any item, so the line
 * already has the component's `order_item_id`; this adds a reference to the
 * parent order line:
 *
 * - Composite Products: `wc_cp_get_composited_order_item_container()` →
 *   ref_type "composite", ref_id = the container order item id.
 * - Product Bundles: `wc_pb_get_bundled_order_item_container()` → ref_type
 *   "bundle" (used only when that function exists).
 * - Subscriptions: lines of a parent, renewal, resubscribe or switch order
 *   → ref_type "subscription", ref_id = the subscription id.
 *
 * Each part does nothing when its plugin is absent (the functions are
 * checked first). A reference already set is kept.
 *
 * @package EXT_SIA
 * @subpackage Services\Integrations
 * @since 1.0.0
 */
class OrderItemLinks {

	/**
	 * Order line types.
	 */
	const TYPES = array( 'sale', 'cancel', 'refund', 'order_edit' );

	/**
	 * Registers the hook when any of the plugins is active.
	 *
	 * @return void
	 */
	public static function init() {
		if ( function_exists( 'wc_cp_get_composited_order_item_container' ) || function_exists( 'wc_pb_get_bundled_order_item_container' ) || function_exists( 'wcs_get_subscriptions_for_order' ) ) {
			add_filter( 'ext_sia_ledger_entry_data', array( __CLASS__, 'link' ), 20 );
		}
	}

	/**
	 * Adds the parent reference to an order line.
	 *
	 * @param array<string, mixed> $line Line before it is written.
	 * @return array<string, mixed>
	 */
	public static function link( $line ) {
		if ( ! is_array( $line ) || ! empty( $line['ref_type'] ) || empty( $line['order_id'] ) || ! in_array( isset( $line['type'] ) ? $line['type'] : '', self::TYPES, true ) ) {
			return $line;
		}
		$order = wc_get_order( (int) $line['order_id'] );
		if ( ! $order ) {
			return $line;
		}
		$item = ! empty( $line['order_item_id'] ) ? $order->get_item( (int) $line['order_item_id'] ) : null;

		if ( $item ) {
			foreach ( array(
				'composite' => 'wc_cp_get_composited_order_item_container',
				'bundle'    => 'wc_pb_get_bundled_order_item_container',
			) as $ref => $function ) {
				if ( function_exists( $function ) ) {
					$parent = call_user_func( $function, $item, $order, true );
					if ( $parent ) {
						$line['ref_type'] = $ref;
						$line['ref_id']   = (int) $parent;
						return $line;
					}
				}
			}
		}

		if ( function_exists( 'wcs_get_subscriptions_for_order' ) ) {
			$subscriptions = wcs_get_subscriptions_for_order( $order, array( 'order_type' => array( 'parent', 'renewal', 'resubscribe', 'switch' ) ) );
			if ( $subscriptions ) {
				$line['ref_type'] = 'subscription';
				$line['ref_id']   = (int) key( $subscriptions );
			}
		}
		return $line;
	}
}

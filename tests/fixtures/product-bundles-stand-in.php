<?php
/**
 * Test stand-in for Product Bundles' container lookup, used by
 * EdgeCasesTest when Product Bundles is not installed. Same name and
 * arguments as the real function; it reads the parent order item id from a
 * test meta key instead of Product Bundles' own item meta.
 *
 * @package EXT_SIA
 */

define( 'EXT_SIA_TEST_PB_STAND_IN', true );

/**
 * Order item id of the bundle that holds an item, or false.
 *
 * @param \WC_Order_Item $item      Order item.
 * @param \WC_Order|null $order     Order.
 * @param bool           $return_id Return the id instead of the item.
 * @return int|false
 */
function wc_pb_get_bundled_order_item_container( $item, $order = null, $return_id = false ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Stand-in for Product Bundles' own function, which keeps its real name.
	unset( $order, $return_id );
	$parent = (int) $item->get_meta( '_ext_sia_test_bundled_by' );
	return $parent ? $parent : false;
}

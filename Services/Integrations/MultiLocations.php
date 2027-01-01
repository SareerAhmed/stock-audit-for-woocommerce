<?php
/**
 * Integration: Extendons Multi Locations Inventory Management
 *
 * @package EXT_SIA\Services\Integrations
 */

namespace EXT_SIA\Services\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class MultiLocations
 *
 * Works with Extendons Multi Locations Inventory Management (SPEC 11.5,
 * VERIFY-NOTES M14). That plugin keeps each product's stock per location in
 * product meta (`_ext_mim_default_inventory`, `_ext_mim_location_inventories`),
 * writes the total to WooCommerce's `_stock` with `$product->save()`, and
 * fires no hooks of its own. So:
 *
 * - Location of a ledger line: the per-location meta is read before and
 *   after each save; the line written for the `_stock` change gets the
 *   location whose stock moved. When several moved in one save, the line is
 *   split into one line per location (same event). When the location
 *   changes do not add up to the `_stock` change (a slice outside its
 *   dates is not in the total), the line keeps no location.
 * - Its order movements (StockMovementService::adjust with order_placed,
 *   order_cancelled, order_refunded, or a location reassigned on an order)
 *   become sale, cancel, refund and order_edit lines with the order and
 *   order item.
 * - Stock Audit's own changes (adjustments, counts, undos, transfers) for a
 *   product that uses locations go through its StockMovementService, so its
 *   figures and `_stock` stay in step; at a location given, else its
 *   default location.
 * - Locations, location names, stock at a location and the products stocked
 *   at a location (for counts) come from its models.
 *
 * Inert unless that plugin is active.
 *
 * @package EXT_SIA
 * @subpackage Services\Integrations
 * @since 1.0.0
 */
class MultiLocations {

	/**
	 * Meta keys that hold the location stock.
	 */
	const META_KEYS = array( '_ext_mim_default_inventory', '_ext_mim_location_inventories' );

	/**
	 * Location stock before the current save: product id => location => qty.
	 *
	 * @var array<int, array<int, float>>
	 */
	private static $before = array();

	/**
	 * Location changes waiting for their ledger line: product id => location => change.
	 *
	 * @var array<int, array<int, float>>
	 */
	private static $pending = array();

	/**
	 * Lines to add after a split: list of [ line, changes ].
	 *
	 * @var array<string, mixed>
	 */
	private static $split = array();

	/**
	 * Whether Multi Locations is running.
	 *
	 * @return bool
	 */
	public static function active() {
		return class_exists( '\EXT_MIM\Services\StockMovementService' ) && class_exists( '\EXT_MIM\Models\ProductInventoryModel' );
	}

	/**
	 * Registers hooks when the plugin is active.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! self::active() ) {
			return;
		}
		add_filter( 'update_post_metadata', array( __CLASS__, 'beforeMeta' ), 10, 3 );
		add_filter( 'add_post_metadata', array( __CLASS__, 'beforeMeta' ), 10, 3 );
		add_action( 'updated_post_meta', array( __CLASS__, 'afterMeta' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'afterMeta' ), 10, 3 );
		add_filter( 'ext_sia_ledger_entry_data', array( __CLASS__, 'tagLine' ), 5 );
		add_action( 'ext_sia_ledger_entry_added', array( __CLASS__, 'writeSplit' ), 5, 2 );
		add_filter( 'ext_sia_stock_change', array( __CLASS__, 'changeStock' ), 10, 5 );
		add_filter( 'ext_sia_location_stock', array( __CLASS__, 'stockAt' ), 10, 3 );
		add_filter( 'ext_sia_locations', array( __CLASS__, 'locations' ) );
		add_filter( 'ext_sia_location_label', array( __CLASS__, 'label' ), 10, 2 );
		add_filter( 'ext_sia_count_scope_products', array( __CLASS__, 'countScope' ), 10, 3 );
		add_filter( 'ext_sia_product_locations', array( __CLASS__, 'productLocations' ), 10, 2 );
	}

	/**
	 * Location stock of a product: location id => quantity.
	 *
	 * @param int $product_id Product.
	 * @return array<int, float>
	 */
	public static function slices( $product_id ) {
		$out = array();
		if ( ! \EXT_MIM\Models\ProductInventoryModel::usesMultiInventory( $product_id ) ) {
			return $out;
		}
		foreach ( \EXT_MIM\Models\ProductInventoryModel::getLocationSlices( $product_id ) as $slice ) {
			$id = absint( isset( $slice['location_id'] ) ? $slice['location_id'] : 0 );
			if ( $id ) {
				$out[ $id ] = (float) ( isset( $slice['stock_quantity'] ) ? $slice['stock_quantity'] : 0 );
			}
		}
		return $out;
	}

	/**
	 * Before a location meta write: remember the location stock.
	 *
	 * @param mixed  $check     Short-circuit value (passed through).
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Key.
	 * @return mixed
	 */
	public static function beforeMeta( $check, $object_id, $meta_key ) {
		if ( in_array( $meta_key, self::META_KEYS, true ) && ! isset( self::$before[ (int) $object_id ] ) ) {
			self::$before[ (int) $object_id ] = self::slices( (int) $object_id );
		}
		return $check;
	}

	/**
	 * After a location meta write: what moved, per location.
	 *
	 * @param int    $meta_id   Meta id.
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Key.
	 * @return void
	 */
	public static function afterMeta( $meta_id, $object_id, $meta_key ) {
		$id = (int) $object_id;
		if ( ! in_array( $meta_key, self::META_KEYS, true ) || ! isset( self::$before[ $id ] ) ) {
			return;
		}
		$now     = self::slices( $id );
		$changes = isset( self::$pending[ $id ] ) ? self::$pending[ $id ] : array();
		foreach ( array_unique( array_merge( array_keys( self::$before[ $id ] ), array_keys( $now ) ) ) as $location ) {
			$diff = ( isset( $now[ $location ] ) ? $now[ $location ] : 0 ) - ( isset( self::$before[ $id ][ $location ] ) ? self::$before[ $id ][ $location ] : 0 );
			if ( abs( $diff ) > 0.00001 ) {
				$changes[ (int) $location ] = ( isset( $changes[ (int) $location ] ) ? $changes[ (int) $location ] : 0 ) + $diff;
			}
		}
		// One save writes the default slice, then the rows: changes add up,
		// and the next write compares with what is there now.
		self::$pending[ $id ] = array_filter(
			$changes,
			function ( $change ) {
				return abs( $change ) > 0.00001;
			}
		);
		self::$before[ $id ]  = $now;
	}

	/**
	 * Drops what is waiting for a product (a transfer writes its own lines).
	 *
	 * @param int $product_id Product.
	 * @return void
	 */
	public static function forget( $product_id ) {
		unset( self::$pending[ (int) $product_id ], self::$before[ (int) $product_id ] );
	}

	/**
	 * Gives a ledger line its location (and order details for the plugin's
	 * order movements); keeps the rest of a split for writeSplit().
	 *
	 * @param array<string, mixed> $line Line before it is written.
	 * @return array<string, mixed>
	 */
	public static function tagLine( $line ) {
		if ( ! is_array( $line ) || empty( $line['product_id'] ) ) {
			return $line;
		}
		$id    = (int) $line['product_id'];
		$frame = self::movementFrame( $id );
		if ( $frame ) {
			$line = self::orderDetails( $line, $frame );
		}
		if ( empty( self::$pending[ $id ] ) || ! empty( $line['location_id'] ) ) {
			return $line;
		}
		$changes = self::$pending[ $id ];
		unset( self::$pending[ $id ], self::$before[ $id ] );

		$change = isset( $line['qty_change'] ) ? (float) $line['qty_change'] : ( (float) $line['qty_after'] - (float) $line['qty_before'] );
		if ( abs( array_sum( $changes ) - $change ) > 0.0001 ) {
			return $line;
		}
		$first               = key( $changes );
		$line['location_id'] = $first;
		if ( count( $changes ) > 1 ) {
			$line['qty_change'] = $changes[ $first ];
			$line['qty_after']  = (float) $line['qty_before'] + $changes[ $first ];
			unset( $changes[ $first ] );
			self::$split[] = array( $line, $changes );
		}
		return $line;
	}

	/**
	 * Writes the other locations of a split line (same event, chained).
	 *
	 * @param int                  $id   Line just written.
	 * @param array<string, mixed> $line Line.
	 * @return void
	 */
	public static function writeSplit( $id, $line ) {
		if ( ! self::$split ) {
			return;
		}
		list( $first, $changes ) = array_shift( self::$split );
		if ( (int) $first['product_id'] !== (int) $line['product_id'] ) {
			return;
		}
		$before = (float) $line['qty_after'];
		foreach ( $changes as $location => $change ) {
			$next = array_merge(
				$line,
				array(
					'location_id' => (int) $location,
					'qty_before'  => $before,
					'qty_change'  => $change,
					'qty_after'   => $before + $change,
				)
			);
			unset( $next['id'] );
			\EXT_SIA\Services\Ledger\LedgerWriter::write( $next );
			$before += $change;
		}
	}

	/**
	 * Stock Audit's own stock changes for products that use locations.
	 *
	 * @param mixed       $result      Null or a result already.
	 * @param \WC_Product $product     Product.
	 * @param string      $operation   set, increase or decrease.
	 * @param float       $qty         Quantity.
	 * @param int|null    $location_id Location (null = its default).
	 * @return mixed
	 */
	public static function changeStock( $result, $product, $operation, $qty, $location_id ) {
		if ( null !== $result || ! $product instanceof \WC_Product || ! \EXT_MIM\Models\ProductInventoryModel::usesMultiInventory( $product->get_id() ) ) {
			return $result;
		}
		$id       = (int) $product->get_id();
		$location = $location_id ? (int) $location_id : (int) \EXT_MIM\Models\ProductInventoryModel::getResolvedDefaultLocationId( $id );
		$slices   = self::slices( $id );
		$current  = isset( $slices[ $location ] ) ? $slices[ $location ] : 0.0;
		$change   = 'set' === $operation ? $qty - $current : ( 'decrease' === $operation ? -$qty : $qty );
		if ( 0.0 !== (float) $change ) {
			\EXT_MIM\Services\StockMovementService::adjust( $id, $location, (int) round( $change ), 'manual_adjust', array( 'note' => 'Stock Audit' ) );
		}
		$fresh = wc_get_product( $id );
		return $fresh ? $fresh->get_stock_quantity() : false;
	}

	/**
	 * Stock of a product at a location.
	 *
	 * @param float|null $qty         Quantity so far.
	 * @param int        $product_id  Product.
	 * @param int|null   $location_id Location.
	 * @return float|null
	 */
	public static function stockAt( $qty, $product_id, $location_id ) {
		if ( null !== $qty || ! $location_id || ! \EXT_MIM\Models\ProductInventoryModel::usesMultiInventory( $product_id ) ) {
			return $qty;
		}
		$slices = self::slices( $product_id );
		return isset( $slices[ $location_id ] ) ? $slices[ $location_id ] : 0.0;
	}

	/**
	 * The plugin's locations.
	 *
	 * @param array<string, mixed> $locations Locations so far.
	 * @return array<int, array<string, mixed>>
	 */
	public static function locations( $locations ) {
		foreach ( get_posts(
			array(
				'post_type'   => 'ext_mim_location',
				'post_status' => 'publish',
				'numberposts' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- Stores have a handful of locations; one list for the pickers.
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		) as $post ) {
			$locations[] = array(
				'id'   => (int) $post->ID,
				'name' => get_the_title( $post ),
			);
		}
		return $locations;
	}

	/**
	 * Location name in reports.
	 *
	 * @param string   $label       Label so far.
	 * @param int|null $location_id Location.
	 * @return string
	 */
	public static function label( $label, $location_id ) {
		if ( ! $location_id ) {
			return $label;
		}
		$name = get_the_title( (int) $location_id );
		return '' !== $name ? $name : $label;
	}

	/**
	 * A count at a location covers the products stocked there.
	 *
	 * @param int[]                $ids   Product ids.
	 * @param string               $kind  Kind.
	 * @param array<string, mixed> $scope Scope.
	 * @return int[]
	 */
	public static function countScope( $ids, $kind, $scope ) {
		if ( empty( $scope['location'] ) || 'ext_mim_location' !== get_post_type( (int) $scope['location'] ) ) {
			return $ids;
		}
		$at = array_map( 'intval', \EXT_MIM\Models\ProductInventoryModel::getAssignedProductIds( (int) $scope['location'] ) );
		return array_values( array_intersect( array_map( 'intval', (array) $ids ), $at ) );
	}

	/**
	 * Locations a product managed by the plugin may use: its own slices.
	 *
	 * @param int[] $ids        Location ids so far.
	 * @param int   $product_id Product.
	 * @return int[]
	 */
	public static function productLocations( $ids, $product_id ) {
		if ( ! \EXT_MIM\Models\ProductInventoryModel::usesMultiInventory( (int) $product_id ) ) {
			return $ids;
		}
		return array_merge( (array) $ids, array_keys( self::slices( (int) $product_id ) ) );
	}

	/**
	 * The plugin's StockMovementService::adjust frame for this product, if
	 * the current write happens inside it.
	 *
	 * @param int $product_id Product.
	 * @return array<string, mixed>|null post_id, location_id, qty_change, movement_type, context.
	 */
	private static function movementFrame( $product_id ) {
		foreach ( debug_backtrace( 0, 40 ) as $frame ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- The plugin fires no hook; its call arguments say which order movement this is.
			if ( isset( $frame['class'], $frame['args'] ) && 'EXT_MIM\Services\StockMovementService' === ltrim( $frame['class'], '\\' ) && 'adjust' === $frame['function'] && (int) $frame['args'][0] === (int) $product_id ) {
				return array(
					'post_id'       => (int) $frame['args'][0],
					'location_id'   => (int) $frame['args'][1],
					'qty_change'    => (float) $frame['args'][2],
					'movement_type' => (string) $frame['args'][3],
					'context'       => isset( $frame['args'][4] ) && is_array( $frame['args'][4] ) ? $frame['args'][4] : array(),
				);
			}
		}
		return null;
	}

	/**
	 * Order movement details for a line written inside the plugin's
	 * StockMovementService::adjust.
	 *
	 * @param array<string, mixed> $line  Line.
	 * @param array<string, mixed> $frame Frame.
	 * @return array<string, mixed>
	 */
	private static function orderDetails( array $line, array $frame ) {
		$types    = array(
			'order_placed'    => 'sale',
			'order_cancelled' => 'cancel',
			'order_refunded'  => 'refund',
		);
		$order_id = isset( $frame['context']['order_id'] ) ? (int) $frame['context']['order_id'] : 0;
		if ( isset( $types[ $frame['movement_type'] ] ) ) {
			$line['type'] = $types[ $frame['movement_type'] ];
		} elseif ( $order_id && 'manual_adjust' === $frame['movement_type'] ) {
			$line['type'] = 'order_edit';
		} else {
			return $line;
		}
		$line['source']   = 'multi_locations';
		$line['order_id'] = $order_id ? $order_id : null;
		$order            = $order_id ? wc_get_order( $order_id ) : null;
		if ( $order ) {
			foreach ( $order->get_items() as $item ) {
				if ( ! $item instanceof \WC_Order_Item_Product ) {
					continue;
				}
				$pid = $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id();
				if ( (int) $pid === (int) $frame['post_id'] ) {
					$line['order_item_id'] = (int) $item->get_id();
					break;
				}
			}
		}
		$line['event_id'] = null;
		return $line;
	}
}

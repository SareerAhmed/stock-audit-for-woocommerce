<?php
/**
 * Stock Audit's own storage locations
 *
 * @package EXT_SIA\Services\Locations
 */

namespace EXT_SIA\Services\Locations;

use EXT_SIA\PostTypes\LocationPostType;
use EXT_SIA\Services\Cost\PriceSnapshot;
use EXT_SIA\Services\Integrations\MultiLocations;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Services\Ledger\RequestContext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OwnLocations
 *
 * Simple storage locations kept by Stock Audit (BUILD-PLAN 5.22), for every
 * product that Extendons Multi Locations does not manage.
 *
 * - WooCommerce's stock stays the product's total.
 * - Each product's default location is "no location" (`location_id` NULL):
 *   sales, refunds, the product screen, REST and other plugins land there
 *   as before. Its stock is the total minus the other locations.
 * - The other locations' stock is product meta `_ext_sia_location_stock`
 *   (location id => quantity).
 * - A change at a location changes WooCommerce's total by the same amount
 *   (one ledger line tagged with the location), then the meta.
 * - A transfer changes no total: it writes a transfer_out and a transfer_in
 *   line under one event, the same shape as Extendons transfers.
 *
 * Plugs into the same filters as the Extendons integration, after it.
 *
 * @package EXT_SIA
 * @subpackage Services\Locations
 * @since 1.0.0
 */
class OwnLocations {

	/**
	 * Product meta: location id => quantity.
	 */
	const META = '_ext_sia_location_stock';

	/**
	 * Locations read in this request.
	 *
	 * @var array<int, array<string, mixed>>|null
	 */
	private static $cache = null;

	/**
	 * Registers the post type and the filters.
	 *
	 * @return void
	 */
	public static function init() {
		LocationPostType::init();
		add_filter( 'ext_sia_stock_change', array( __CLASS__, 'changeStock' ), 20, 5 );
		add_filter( 'ext_sia_location_stock', array( __CLASS__, 'stockAt' ), 20, 3 );
		add_filter( 'ext_sia_locations', array( __CLASS__, 'locations' ), 20 );
		add_filter( 'ext_sia_location_label', array( __CLASS__, 'label' ), 20, 2 );
		add_filter( 'ext_sia_count_scope_products', array( __CLASS__, 'countScope' ), 20, 3 );
		add_filter( 'ext_sia_product_locations', array( __CLASS__, 'productLocations' ), 20, 2 );
		add_action( 'save_post_' . LocationPostType::SLUG(), array( __CLASS__, 'forgetList' ) );
		add_action( 'deleted_post', array( __CLASS__, 'forgetList' ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Locations.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Own locations, by name.
	 *
	 * @return array<int, array<string, mixed>> id, name.
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$out = array();
		foreach ( get_posts(
			array(
				'post_type'        => LocationPostType::SLUG(),
				'post_status'      => 'publish',
				'numberposts'      => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- Stores keep a handful of locations; one list for the pickers.
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => true,
			)
		) as $post ) {
			$out[] = array(
				'id'   => (int) $post->ID,
				'name' => get_the_title( $post ),
			);
		}
		self::$cache = $out;
		return $out;
	}

	/**
	 * Clears the list read in this request.
	 *
	 * @return void
	 */
	public static function forgetList() {
		self::$cache = null;
	}

	/**
	 * Whether any own location exists.
	 *
	 * @return bool
	 */
	public static function active() {
		return array() !== self::all();
	}

	/**
	 * Whether an id is an own location.
	 *
	 * @param int $location_id Location id.
	 * @return bool
	 */
	public static function isOwn( $location_id ) {
		$location_id = (int) $location_id;
		if ( $location_id <= 0 ) {
			return false;
		}
		foreach ( self::all() as $location ) {
			if ( (int) $location['id'] === $location_id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Name of the default location (each product's "no location" stock).
	 *
	 * @return string
	 */
	public static function defaultName() {
		return __( 'Default location', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Whether a product can use own locations: it tracks its own stock and
	 * Extendons Multi Locations does not manage it.
	 *
	 * @param int $product_id Product (stock owner).
	 * @return bool
	 */
	public static function handles( $product_id ) {
		$product = wc_get_product( (int) $product_id );
		if ( ! $product || ! $product->managing_stock() || (int) $product->get_stock_managed_by_id() !== (int) $product_id ) {
			return false;
		}
		return ! self::managedElsewhere( (int) $product_id );
	}

	/**
	 * Whether Extendons Multi Locations manages a product.
	 *
	 * @param int $product_id Product.
	 * @return bool
	 */
	public static function managedElsewhere( $product_id ) {
		return MultiLocations::active() && \EXT_MIM\Models\ProductInventoryModel::usesMultiInventory( (int) $product_id );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Stock per location.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * A product's stock at its own locations (not the default).
	 *
	 * @param int $product_id Product.
	 * @return array<int, float> location id => quantity.
	 */
	public static function slices( $product_id ) {
		$stored = get_post_meta( (int) $product_id, self::META, true );
		$out    = array();
		if ( ! is_array( $stored ) ) {
			return $out;
		}
		foreach ( $stored as $location => $qty ) {
			if ( self::isOwn( (int) $location ) ) {
				$out[ (int) $location ] = (float) $qty;
			}
		}
		return $out;
	}

	/**
	 * Stock at the default location: the total minus the other locations.
	 *
	 * @param int $product_id Product.
	 * @return float
	 */
	public static function defaultStock( $product_id ) {
		$product = wc_get_product( (int) $product_id );
		$total   = $product ? (float) $product->get_stock_quantity( 'edit' ) : 0.0;
		return $total - array_sum( self::slices( $product_id ) );
	}

	/**
	 * Stock at a location; 0 (or null) = the default location.
	 *
	 * @param int      $product_id  Product.
	 * @param int|null $location_id Location.
	 * @return float
	 */
	public static function stockOf( $product_id, $location_id ) {
		if ( ! $location_id ) {
			return self::defaultStock( $product_id );
		}
		$slices = self::slices( $product_id );
		return isset( $slices[ (int) $location_id ] ) ? $slices[ (int) $location_id ] : 0.0;
	}

	/**
	 * Saves a product's stock at one location (the key stays at 0).
	 *
	 * @param int   $product_id  Product.
	 * @param int   $location_id Location.
	 * @param float $qty         Quantity.
	 * @return void
	 */
	public static function setSlice( $product_id, $location_id, $qty ) {
		$stored = get_post_meta( (int) $product_id, self::META, true );
		$stored = is_array( $stored ) ? $stored : array();
		// Drop locations that were deleted.
		foreach ( array_keys( $stored ) as $key ) {
			if ( ! self::isOwn( (int) $key ) ) {
				unset( $stored[ $key ] );
			}
		}
		$stored[ (int) $location_id ] = (float) wc_stock_amount( $qty );
		update_post_meta( (int) $product_id, self::META, $stored );
	}

	/**
	 * Products kept at a location.
	 *
	 * @param int $location_id Location.
	 * @return int[]
	 */
	public static function productsAt( $location_id ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One read of a plugin meta key for a count scope.
		$ids  = array();
		foreach ( (array) $rows as $row ) {
			$stored = maybe_unserialize( $row->meta_value );
			if ( is_array( $stored ) && array_key_exists( (int) $location_id, $stored ) ) {
				$ids[] = (int) $row->post_id;
			}
		}
		return $ids;
	}

	/**
	 * Units and products at each location.
	 *
	 * @return array<int, array<string, float|int>> location id => units, products.
	 */
	public static function totals() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One read of a plugin meta key for the Locations page.
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$stored = maybe_unserialize( $row->meta_value );
			if ( ! is_array( $stored ) ) {
				continue;
			}
			foreach ( $stored as $location => $qty ) {
				$location = (int) $location;
				if ( ! isset( $out[ $location ] ) ) {
					$out[ $location ] = array(
						'units'    => 0.0,
						'products' => 0,
					);
				}
				$out[ $location ]['units'] += (float) $qty;
				++$out[ $location ]['products'];
			}
		}
		return $out;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Filters.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Stock Audit's own changes (adjustments, counts, undos) at an own
	 * location: WooCommerce's total changes by the same amount, tagged with
	 * the location, then the location's stock.
	 *
	 * @param mixed       $result      Null or a result already.
	 * @param \WC_Product $product     Product.
	 * @param string      $operation   set, increase or decrease.
	 * @param float       $qty         Quantity.
	 * @param int|null    $location_id Location.
	 * @return mixed
	 */
	public static function changeStock( $result, $product, $operation, $qty, $location_id ) {
		if ( null !== $result || ! $location_id || ! $product instanceof \WC_Product || ! self::isOwn( (int) $location_id ) || ! self::handles( $product->get_id() ) ) {
			return $result;
		}
		$id      = (int) $product->get_id();
		$current = self::stockOf( $id, (int) $location_id );
		$change  = 'set' === $operation ? (float) $qty - $current : ( 'decrease' === $operation ? - (float) $qty : (float) $qty );
		if ( abs( $change ) < 0.00001 ) {
			return (float) $product->get_stock_quantity( 'edit' );
		}
		$new = RequestContext::with(
			array( 'location_id' => (int) $location_id ),
			function () use ( $product, $change ) {
				return wc_update_product_stock( $product, abs( $change ), $change > 0 ? 'increase' : 'decrease' ); // @phpstan-ignore argument.type (WooCommerce documents int, but passes the value to wc_stock_amount(), which keeps decimal stock where the store allows it.)
			}
		);
		if ( false !== $new && null !== $new ) {
			// A location never goes below 0; the default location takes the rest.
			self::setSlice( $id, (int) $location_id, max( 0.0, $current + $change ) );
		}
		return $new;
	}

	/**
	 * Stock of a product at an own location.
	 *
	 * @param float|null $qty         Quantity so far.
	 * @param int        $product_id  Product.
	 * @param int|null   $location_id Location.
	 * @return float|null
	 */
	public static function stockAt( $qty, $product_id, $location_id ) {
		if ( null !== $qty || ! $location_id || ! self::isOwn( (int) $location_id ) || ! self::handles( (int) $product_id ) ) {
			return $qty;
		}
		return self::stockOf( (int) $product_id, (int) $location_id );
	}

	/**
	 * Adds the own locations to the pickers.
	 *
	 * @param array<int, array<string, mixed>> $locations Locations so far.
	 * @return array<int, array<string, mixed>>
	 */
	public static function locations( $locations ) {
		foreach ( self::all() as $location ) {
			$locations[] = $location;
		}
		return $locations;
	}

	/**
	 * Location name in reports and the ledger.
	 *
	 * @param string   $label       Label so far.
	 * @param int|null $location_id Location (null = none).
	 * @return string
	 */
	public static function label( $label, $location_id ) {
		if ( null === $location_id ) {
			return self::active() ? self::defaultName() : $label;
		}
		if ( self::isOwn( (int) $location_id ) ) {
			return get_the_title( (int) $location_id );
		}
		return $label;
	}

	/**
	 * A count at an own location covers the products kept there.
	 *
	 * @param int[]                $ids   Product ids.
	 * @param string               $kind  Kind.
	 * @param array<string, mixed> $scope Scope.
	 * @return int[]
	 */
	public static function countScope( $ids, $kind, $scope ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundInMiddle -- Filter signature.
		if ( empty( $scope['location'] ) || ! self::isOwn( (int) $scope['location'] ) ) {
			return $ids;
		}
		$at = self::productsAt( (int) $scope['location'] );
		return array_values( array_intersect( array_map( 'intval', (array) $ids ), $at ) );
	}

	/**
	 * Locations a product may use: every own location, unless Extendons
	 * manages the product.
	 *
	 * @param int[] $ids        Location ids so far.
	 * @param int   $product_id Product.
	 * @return int[]
	 */
	public static function productLocations( $ids, $product_id ) {
		if ( ! self::handles( (int) $product_id ) ) {
			return $ids;
		}
		foreach ( self::all() as $location ) {
			$ids[] = (int) $location['id'];
		}
		return $ids;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Transfers.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Moves stock between two of a product's locations (0 = default). The
	 * total does not change; the ledger gets a transfer_out line at the
	 * source and a transfer_in line at the destination, under one event.
	 *
	 * @param int    $product_id Product (stock owner).
	 * @param int    $from       Location, 0 = default.
	 * @param int    $to         Location, 0 = default.
	 * @param float  $qty        Quantity.
	 * @param string $note       Note.
	 * @param int    $user_id    User.
	 * @param string $source     Ledger source.
	 * @return array<string, int>|\WP_Error out, in (ledger line ids).
	 */
	public static function transfer( $product_id, $from, $to, $qty, $note, $user_id, $source = 'transfer' ) {
		$product_id = absint( $product_id );
		$from       = absint( $from );
		$to         = absint( $to );
		$qty        = (float) wc_stock_amount( $qty );
		if ( ! self::handles( $product_id ) ) {
			return self::error( 'ext_sia_transfer_product', __( 'This product does not track its own stock.', 'stock-audit-for-woocommerce' ) );
		}
		if ( $from === $to || ( $from && ! self::isOwn( $from ) ) || ( $to && ! self::isOwn( $to ) ) ) {
			return self::error( 'ext_sia_transfer_locations', __( 'Choose two different locations that both stock this product.', 'stock-audit-for-woocommerce' ) );
		}
		if ( $qty <= 0 ) {
			return self::error( 'ext_sia_transfer_qty', __( 'Enter a quantity above 0.', 'stock-audit-for-woocommerce' ) );
		}
		$available = self::stockOf( $product_id, $from );
		if ( $qty > $available + 0.00001 ) {
			/* translators: %s: stock at the source location */
			return self::error( 'ext_sia_transfer_short', sprintf( __( 'Only %s in stock at that location.', 'stock-audit-for-woocommerce' ), wc_format_decimal( max( 0, $available ), false, true ) ) );
		}

		$product = wc_get_product( $product_id );
		$total   = (float) $product->get_stock_quantity( 'edit' );
		$event   = EventGrouper::open( 'transfer', $source, (int) $user_id );
		$base    = array_merge(
			PriceSnapshot::forProduct( $product ),
			array(
				'product_id' => $product_id,
				'source'     => $source,
				'user_id'    => (int) $user_id,
				'note'       => '' !== (string) $note ? sanitize_textarea_field( (string) $note ) : null,
				'ref_type'   => 'transfer',
				'event_id'   => $event ? $event : null,
			)
		);
		$out     = LedgerWriter::write(
			array_merge(
				$base,
				array(
					'type'        => 'transfer_out',
					'location_id' => $from ? $from : null,
					'ref_id'      => $to,
					'qty_before'  => $total,
					'qty_change'  => -$qty,
					'qty_after'   => $total - $qty,
				)
			)
		);
		$in      = LedgerWriter::write(
			array_merge(
				$base,
				array(
					'type'        => 'transfer_in',
					'location_id' => $to ? $to : null,
					'ref_id'      => $from,
					'qty_before'  => $total - $qty,
					'qty_change'  => $qty,
					'qty_after'   => $total,
				)
			)
		);
		if ( ! $out || ! $in ) {
			return self::error( 'ext_sia_transfer_failed', __( 'The stock could not be moved.', 'stock-audit-for-woocommerce' ), 500 );
		}
		EventGrouper::bump( $event, 2 );
		if ( $from ) {
			self::setSlice( $product_id, $from, self::stockOf( $product_id, $from ) - $qty );
		}
		if ( $to ) {
			self::setSlice( $product_id, $to, self::stockOf( $product_id, $to ) + $qty );
		}
		return array(
			'out' => (int) $out,
			'in'  => (int) $in,
		);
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

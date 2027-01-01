<?php
/**
 * Stock capture controller
 *
 * @package EXT_SIA\Controllers
 */

namespace EXT_SIA\Controllers;

use EXT_SIA\Services\Cost\PriceSnapshot;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Services\Ledger\PluginResolver;
use EXT_SIA\Services\Ledger\RequestContext;
use EXT_SIA\Services\Ledger\RequestRegistry;
use EXT_SIA\Services\Ledger\SourceDetector;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Listens to every WooCommerce stock change and writes one ledger line per
 * change (SPEC 7.1, 11.3). Hook findings: docs/VERIFY-NOTES.md "M2".
 *
 * Flow for one change:
 * 1. The code that knows why sets context (order run, product screen,
 *    quick/bulk edit, import, scheduled action).
 * 2. "before set stock" hook: the change becomes pending, with the before
 *    quantity, its context and the detected source.
 * 3. "set stock" hook (or the end of the product save): the pending change is
 *    settled and written as one line.
 *
 * @package EXT_SIA\Controllers
 * @since 1.0.0
 */
class StockCaptureController {

	/**
	 * Settings recorded as 'setting' lines (SPEC 7.1).
	 */
	const SETTINGS = array( 'stock_status', 'manage_stock', 'backorders' );

	/**
	 * Smallest quantity change worth a line.
	 */
	const EPSILON = 0.00005;

	/**
	 * Frame token of the running order stock run.
	 *
	 * @var int
	 */
	private static $orderToken = 0;

	/**
	 * Order id whose stock is being reduced right now, or 0.
	 *
	 * @var int
	 */
	private static $reducingOrderId = 0;

	/**
	 * Products armed by the running order stock run.
	 *
	 * @var int[]
	 */
	private static $orderArmed = array();

	/**
	 * Refund being created (set before its stock is restocked).
	 *
	 * @var \WC_Order_Refund|null
	 */
	private static $refund = null;

	/**
	 * Frame tokens of scheduled actions, keyed by action id.
	 *
	 * @var array<int, int>
	 */
	private static $actionTokens = array();

	/**
	 * Request-wide frames already pushed, keyed by name.
	 *
	 * @var array<string, int>
	 */
	private static $requestFrames = array();

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public static function init() {
		// Quantity changes through WooCommerce.
		add_action( 'woocommerce_product_before_set_stock', array( __CLASS__, 'beforeStock' ) );
		add_action( 'woocommerce_variation_before_set_stock', array( __CLASS__, 'beforeStock' ) );
		add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'afterStock' ) );
		add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'afterStock' ) );
		add_action( 'woocommerce_after_product_object_save', array( __CLASS__, 'afterStock' ), 1 );

		// Stock status, manage stock, backorders.
		add_action( 'woocommerce_before_product_object_save', array( __CLASS__, 'rememberSettings' ), PHP_INT_MAX );
		add_action( 'woocommerce_product_object_updated_props', array( __CLASS__, 'recordSettings' ), 10, 2 );

		// Orders: sale, cancel / failed / pending, refund, admin item edit.
		add_filter( 'woocommerce_can_reduce_order_stock', array( __CLASS__, 'startReduce' ), PHP_INT_MAX, 2 );
		add_filter( 'woocommerce_order_item_quantity', array( __CLASS__, 'armSale' ), PHP_INT_MAX, 3 );
		add_action( 'woocommerce_reduce_order_stock', array( __CLASS__, 'endOrderRun' ) );
		add_filter( 'woocommerce_can_restore_order_stock', array( __CLASS__, 'startRestore' ), PHP_INT_MAX, 2 );
		add_action( 'woocommerce_restore_order_stock', array( __CLASS__, 'endOrderRun' ) );
		add_action( 'woocommerce_create_refund', array( __CLASS__, 'rememberRefund' ) );
		add_filter( 'woocommerce_can_restock_refunded_items', array( __CLASS__, 'startRefund' ), PHP_INT_MAX, 3 );
		add_action( 'woocommerce_refund_created', array( __CLASS__, 'endOrderRun' ) );
		add_filter( 'woocommerce_prevent_adjust_line_item_product_stock', array( __CLASS__, 'armOrderEdit' ), PHP_INT_MAX, 3 );

		// Screens and imports.
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'startProductScreen' ) );
		add_action( 'woocommerce_admin_process_variation_object', array( __CLASS__, 'startVariationScreen' ) );
		add_action( 'woocommerce_product_bulk_and_quick_edit', array( __CLASS__, 'startQuickOrBulkEdit' ), 1 );
		add_action( 'woocommerce_product_import_before_process_item', array( __CLASS__, 'startImport' ) );

		// Action Scheduler.
		add_action( 'action_scheduler_begin_execute', array( __CLASS__, 'startScheduledAction' ), 1 );
		add_action( 'action_scheduler_after_execute', array( __CLASS__, 'endScheduledAction' ), PHP_INT_MAX );
		add_action( 'action_scheduler_failed_execution', array( __CLASS__, 'endScheduledAction' ), PHP_INT_MAX );

		// _stock written without WooCommerce's functions.
		add_action( 'update_postmeta', array( __CLASS__, 'beforeMetaUpdate' ), 10, 3 );
		add_action( 'updated_postmeta', array( __CLASS__, 'afterMetaUpdate' ), 10, 4 );
		add_action( 'added_post_meta', array( __CLASS__, 'afterMetaAdd' ), 10, 4 );

		// Plugin name cache.
		add_action( 'activated_plugin', array( PluginResolver::class, 'flush' ) );
		add_action( 'deactivated_plugin', array( PluginResolver::class, 'flush' ) );
		add_action( 'upgrader_process_complete', array( PluginResolver::class, 'flush' ) );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Quantity changes.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * A product's stock is about to change.
	 *
	 * @param \WC_Product $product Product holding the stock.
	 * @return void
	 */
	public static function beforeStock( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$id = (int) $product->get_id();
		if ( ! $id || RequestRegistry::isPending( $id ) ) {
			return;
		}

		$context = RequestContext::takeFor( $id );
		// Inside an order's stock run, a change WooCommerce did not arm for an
		// order item came from someone else: name that plugin (keeping the order).
		if ( ! empty( $context['order_id'] ) && ! isset( $context['order_item_id'] ) ) {
			$caller = PluginResolver::callerSlug();
			if ( '' !== $caller ) {
				$context['type']   = 'plugin';
				$context['source'] = $caller;
			}
		}
		RequestRegistry::start(
			$id,
			array(
				'qty_before' => isset( $context['expected_change'] ) ? null : self::readStock( $id ),
				'context'    => $context,
				'detected'   => SourceDetector::detect( $context ),
			)
		);
	}

	/**
	 * A product's stock changed (or its save finished): settle the pending change.
	 *
	 * @param \WC_Product $product Product holding the stock.
	 * @return void
	 */
	public static function afterStock( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$id      = (int) $product->get_id();
		$pending = RequestRegistry::take( $id );
		if ( null === $pending || ! $product->managing_stock() ) {
			return;
		}

		$after = $product->get_stock_quantity( 'edit' );
		$after = null === $after ? self::readStock( $id ) : (float) $after;

		$context = $pending['context'];
		if ( isset( $context['expected_change'] ) ) {
			$change = (float) $context['expected_change'];
			$before = $after - $change;
		} else {
			$before = (float) $pending['qty_before'];
			$change = $after - $before;
		}
		if ( abs( $change ) < self::EPSILON ) {
			return;
		}

		self::writeLine( $product, $pending['detected'], $context, $before, $change, $after );
	}

	/*
	 * ---------------------------------------------------------------------
	 * Settings (stock status, manage stock, backorders).
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Remembers old setting values before a product save.
	 *
	 * @param \WC_Product $product Product.
	 * @return void
	 */
	public static function rememberSettings( $product ) {
		if ( ! $product instanceof \WC_Product || ! $product->get_id() ) {
			return;
		}
		$changes = $product->get_changes();
		$data    = $product->get_data();
		$old     = array();
		foreach ( self::SETTINGS as $prop ) {
			if ( array_key_exists( $prop, $changes ) && array_key_exists( $prop, $data ) ) {
				$old[ $prop ] = self::settingValue( $data[ $prop ] );
			}
		}
		if ( $old ) {
			RequestRegistry::rememberSettings( $product->get_id(), $old );
		}
	}

	/**
	 * Writes one 'setting' line per changed setting after a product save.
	 *
	 * @param \WC_Product $product       Product.
	 * @param string[]    $updated_props Props written to the database.
	 * @return void
	 */
	public static function recordSettings( $product, $updated_props ) {
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$old = RequestRegistry::takeSettings( $product->get_id() );
		if ( ! $old ) {
			return;
		}

		$context  = RequestContext::current();
		$detected = SourceDetector::detect( $context );
		// The reason belongs to the quantity change, not to the setting it caused.
		unset( $context['reason_id'], $context['note'], $context['attachment_id'] );
		$qty = $product->managing_stock() ? (float) $product->get_stock_quantity( 'edit' ) : 0.0;

		foreach ( $old as $prop => $old_value ) {
			if ( ! in_array( $prop, (array) $updated_props, true ) ) {
				continue;
			}
			$new_value = self::settingValue( $product->{"get_$prop"}( 'edit' ) );
			if ( $new_value === $old_value ) {
				continue;
			}
			self::writeLine(
				$product,
				array(
					'type'   => 'setting',
					'source' => $detected['source'],
				),
				array_merge(
					$context,
					array(
						'setting'   => $prop,
						'old_value' => $old_value,
						'new_value' => $new_value,
					)
				),
				$qty,
				0,
				$qty
			);
		}
	}

	/*
	 * ---------------------------------------------------------------------
	 * Orders.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Start of wc_reduce_stock_levels() for an order.
	 *
	 * @param bool      $can   Whether stock can be reduced.
	 * @param \WC_Order $order Order.
	 * @return bool Unchanged.
	 */
	public static function startReduce( $can, $order ) {
		if ( $can && $order instanceof \WC_Order ) {
			$source = $order->get_created_via() ? $order->get_created_via() : 'checkout';
			// Stock taken again for an order that already has sale lines: name the
			// plugin that asked for it (the lines stay sales, so the double
			// reduction check still finds them).
			$caller = PluginResolver::callerSlug();
			if ( '' !== $caller && self::hasSaleLines( (int) $order->get_id() ) ) {
				$source = $caller;
			}
			self::startOrderRun(
				array(
					'type'     => 'sale',
					'source'   => $source,
					'order_id' => $order->get_id(),
				)
			);
			self::$reducingOrderId = (int) $order->get_id();
		}
		return $can;
	}

	/**
	 * Whether an order already has sale lines in the ledger.
	 *
	 * @param int $order_id Order id.
	 * @return bool
	 */
	private static function hasSaleLines( $order_id ) {
		global $wpdb;
		$table = \EXT_SIA\Models\Ledger::tableName();
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE order_id = %d AND type = 'sale' LIMIT 1", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; read once per repeated stock run.
	}

	/**
	 * Arms the sale context for one order line, right before its stock is reduced.
	 *
	 * @param float                  $qty   Quantity (unchanged).
	 * @param \WC_Order              $order Order.
	 * @param \WC_Order_Item_Product $item  Order item.
	 * @return float
	 */
	public static function armSale( $qty, $order, $item ) {
		if ( ! self::$reducingOrderId || ! $order instanceof \WC_Order || (int) $order->get_id() !== self::$reducingOrderId ) {
			return $qty;
		}
		if ( ! $item instanceof \WC_Order_Item_Product || $item->get_meta( '_reduced_stock', true ) ) {
			return $qty;
		}
		self::armItem( $item, -1 * wc_stock_amount( $qty ) );
		return $qty;
	}

	/**
	 * Start of wc_increase_stock_levels(): cancelled, failed or back to pending.
	 *
	 * @param bool      $can   Whether stock can be restored.
	 * @param \WC_Order $order Order.
	 * @return bool Unchanged.
	 */
	public static function startRestore( $can, $order ) {
		if ( ! $can || ! $order instanceof \WC_Order ) {
			return $can;
		}
		self::startOrderRun(
			array(
				'type'     => 'cancel',
				'source'   => $order->get_status(),
				'order_id' => $order->get_id(),
			)
		);
		foreach ( $order->get_items() as $item ) {
			$reduced = $item instanceof \WC_Order_Item_Product ? $item->get_meta( '_reduced_stock', true ) : 0;
			if ( $reduced ) {
				self::armItem( $item, wc_stock_amount( $reduced ) );
			}
		}
		return $can;
	}

	/**
	 * Keeps the refund object so its id can be stored on restock lines.
	 *
	 * @param \WC_Order_Refund $refund Refund (not saved yet).
	 * @return void
	 */
	public static function rememberRefund( $refund ) {
		self::$refund = $refund instanceof \WC_Order_Refund ? $refund : null;
	}

	/**
	 * Start of wc_restock_refunded_items().
	 *
	 * @param bool                 $can        Whether items can be restocked.
	 * @param \WC_Order            $order      Order.
	 * @param array<string, mixed> $line_items Refunded lines: item id => array( 'qty' => … ).
	 * @return bool Unchanged.
	 */
	public static function startRefund( $can, $order, $line_items ) {
		if ( ! $can || ! $order instanceof \WC_Order ) {
			return $can;
		}
		$refund_id = self::$refund ? (int) self::$refund->get_id() : 0;
		self::startOrderRun(
			array(
				'type'     => 'refund',
				'source'   => 'refund',
				'order_id' => $order->get_id(),
				'ref_type' => $refund_id ? 'refund' : null,
				'ref_id'   => $refund_id ? $refund_id : null,
			)
		);
		$items = $order->get_items();
		foreach ( (array) $line_items as $item_id => $line ) {
			if ( empty( $line['qty'] ) || ! isset( $items[ $item_id ] ) ) {
				continue;
			}
			$item = $items[ $item_id ];
			if ( $item instanceof \WC_Order_Item_Product && $item->get_meta( '_reduced_stock', true ) ) {
				self::armItem( $item, wc_stock_amount( $line['qty'] ) );
			}
		}
		return $can;
	}

	/**
	 * Admin order item edit: arms the expected change, worked out the way
	 * wc_maybe_adjust_line_item_product_stock() does.
	 *
	 * @param bool                   $prevent       Whether WooCommerce skips the adjustment.
	 * @param \WC_Order_Item_Product $item          Order item.
	 * @param int|float              $item_quantity New quantity, or -1 for the item's own.
	 * @return bool Unchanged.
	 */
	public static function armOrderEdit( $prevent, $item, $item_quantity = -1 ) {
		if ( $prevent || ! $item instanceof \WC_Order_Item_Product ) {
			return $prevent;
		}
		$quantity = wc_stock_amount( $item_quantity >= 0 ? $item_quantity : $item->get_quantity() );
		$reduced  = wc_stock_amount( $item->get_meta( '_reduced_stock', true ) );
		$restock  = wc_stock_amount( $item->get_meta( '_restock_refunded_items', true ) );
		$diff     = 0 === $quantity ? -1 * $reduced : $quantity - $restock - $reduced;
		if ( 0 != $diff ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- int or float.
			self::armItem(
				$item,
				-1 * $diff,
				array(
					'type'     => 'order_edit',
					'source'   => 'order_screen',
					'order_id' => $item->get_order_id(),
				)
			);
		}
		return $prevent;
	}

	/**
	 * End of an order stock run: drops its frame and unused armed contexts.
	 *
	 * @return void
	 */
	public static function endOrderRun() {
		if ( self::$orderToken ) {
			RequestContext::pop( self::$orderToken );
			self::$orderToken = 0;
		}
		foreach ( self::$orderArmed as $product_id ) {
			RequestContext::disarm( $product_id );
		}
		self::$orderArmed      = array();
		self::$reducingOrderId = 0;
		self::$refund          = null;
	}

	/**
	 * Starts an order stock run.
	 *
	 * @param array<string, mixed> $context Frame.
	 * @return void
	 */
	private static function startOrderRun( array $context ) {
		self::endOrderRun();
		self::$orderToken = RequestContext::push( $context );
	}

	/**
	 * Arms one order item's product.
	 *
	 * @param \WC_Order_Item_Product $item   Item.
	 * @param float                  $change Expected stock change.
	 * @param array<string, mixed>   $extra  Extra context.
	 * @return void
	 */
	private static function armItem( $item, $change, array $extra = array() ) {
		$product = $item->get_product();
		if ( ! $product || ! $product->managing_stock() ) {
			return;
		}
		$stock_id = (int) $product->get_stock_managed_by_id();
		RequestContext::arm(
			$stock_id,
			array_merge(
				$extra,
				array(
					'order_item_id'   => $item->get_id(),
					'expected_change' => (float) $change,
				)
			)
		);
		self::$orderArmed[] = $stock_id;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Screens, imports, scheduled actions.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Product edit screen save.
	 *
	 * @return void
	 */
	public static function startProductScreen() {
		self::requestFrame(
			'product_screen',
			array(
				'type'   => 'manual',
				'source' => 'product_screen',
			)
		);
	}

	/**
	 * Variation save (product screen or "Save changes" in the variations panel).
	 *
	 * @return void
	 */
	public static function startVariationScreen() {
		self::requestFrame(
			'variation_screen',
			array(
				'type'   => 'manual',
				'source' => 'variation_screen',
			)
		);
	}

	/**
	 * Quick edit or bulk edit save.
	 *
	 * WooCommerce fires `woocommerce_product_bulk_and_quick_edit` on every
	 * product `save_post` (REST, variations, imports too), so the label is set
	 * only when the request carries WooCommerce's own quick/bulk edit nonce.
	 *
	 * @return void
	 */
	public static function startQuickOrBulkEdit() {
		if ( ! isset( $_REQUEST['woocommerce_quick_edit_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_REQUEST['woocommerce_quick_edit_nonce'] ) ), 'woocommerce_quick_edit_nonce' ) ) {
			return;
		}
		$quick = ! empty( $_REQUEST['woocommerce_quick_edit'] );
		self::requestFrame(
			'quick_bulk',
			array(
				'type'   => 'manual',
				'source' => $quick ? 'quick_edit' : 'bulk_edit',
			)
		);
	}

	/**
	 * CSV import row. The source is the uploaded file's base name.
	 *
	 * @return void
	 */
	public static function startImport() {
		$file = '';
		if ( wp_doing_ajax() && isset( $_POST['file'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified the import nonce; label only.
			$file = wp_basename( sanitize_text_field( wp_unslash( $_POST['file'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- As above.
		}
		self::requestFrame(
			'import',
			array(
				'type'     => 'import',
				'source'   => '' !== $file ? $file : 'csv',
				'ref_type' => 'import',
			)
		);
	}

	/**
	 * An Action Scheduler action starts: its lines get type "cron" and the
	 * action's hook as source, and their own event.
	 *
	 * @param int $action_id Action id.
	 * @return void
	 */
	public static function startScheduledAction( $action_id ) {
		$hook = 'action-scheduler';
		if ( class_exists( '\ActionScheduler' ) ) {
			$action = \ActionScheduler::store()->fetch_action( $action_id );
			if ( $action && method_exists( $action, 'get_hook' ) ) {
				$hook = (string) $action->get_hook();
			}
		}
		EventGrouper::flush();
		self::$actionTokens[ (int) $action_id ] = RequestContext::push(
			array(
				'type'   => 'cron',
				'source' => $hook,
			)
		);
	}

	/**
	 * An Action Scheduler action ended (or failed).
	 *
	 * @param int $action_id Action id.
	 * @return void
	 */
	public static function endScheduledAction( $action_id ) {
		$id = (int) $action_id;
		if ( isset( self::$actionTokens[ $id ] ) ) {
			RequestContext::pop( self::$actionTokens[ $id ] );
			unset( self::$actionTokens[ $id ] );
			EventGrouper::flush();
		}
	}

	/**
	 * Pushes a frame once per request.
	 *
	 * @param string               $name    Frame name.
	 * @param array<string, mixed> $context Frame.
	 * @return void
	 */
	private static function requestFrame( $name, array $context ) {
		if ( ! isset( self::$requestFrames[ $name ] ) ) {
			self::$requestFrames[ $name ] = RequestContext::push( $context );
		}
	}

	/*
	 * ---------------------------------------------------------------------
	 * Direct _stock meta writes.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Runs before update_post_meta() changes _stock.
	 *
	 * @param int    $meta_id   Meta id.
	 * @param int    $object_id Post id.
	 * @param string $meta_key  Meta key.
	 * @return void
	 */
	public static function beforeMetaUpdate( $meta_id, $object_id, $meta_key ) {
		if ( '_stock' !== $meta_key || ! self::isProductPost( $object_id ) || RequestRegistry::isPending( $object_id ) ) {
			return;
		}
		RequestRegistry::start(
			$object_id,
			array(
				'qty_before' => self::readStock( $object_id ),
				'context'    => RequestContext::current(),
				'detected'   => self::directMetaSource(),
				'meta'       => true,
			)
		);
	}

	/**
	 * Runs after update_post_meta() changed _stock.
	 *
	 * @param int    $meta_id    Meta id.
	 * @param int    $object_id  Post id.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value New value.
	 * @return void
	 */
	public static function afterMetaUpdate( $meta_id, $object_id, $meta_key, $meta_value ) {
		if ( '_stock' !== $meta_key ) {
			return;
		}
		$pending = RequestRegistry::isPending( $object_id ) ? RequestRegistry::take( $object_id ) : null;
		if ( null === $pending ) {
			return;
		}
		if ( empty( $pending['meta'] ) ) {
			// Not ours: a WooCommerce change is pending; put it back.
			RequestRegistry::start( $object_id, $pending );
			return;
		}
		self::writeDirectMeta( $object_id, (float) $pending['qty_before'], $meta_value, $pending );
	}

	/**
	 * Runs after add_post_meta() created _stock outside WooCommerce.
	 *
	 * @param int    $meta_id    Meta id.
	 * @param int    $object_id  Post id.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Value.
	 * @return void
	 */
	public static function afterMetaAdd( $meta_id, $object_id, $meta_key, $meta_value ) {
		if ( '_stock' !== $meta_key || ! self::isProductPost( $object_id ) || RequestRegistry::isPending( $object_id ) ) {
			return;
		}
		self::writeDirectMeta(
			$object_id,
			0.0,
			$meta_value,
			array(
				'context'  => RequestContext::current(),
				'detected' => self::directMetaSource(),
			)
		);
	}

	/**
	 * Writes a direct meta line.
	 *
	 * @param int                  $product_id Product id.
	 * @param float                $before     Quantity before.
	 * @param mixed                $raw_after  New meta value.
	 * @param array<string, mixed> $pending    context, detected.
	 * @return void
	 */
	private static function writeDirectMeta( $product_id, $before, $raw_after, array $pending ) {
		if ( ! is_numeric( $raw_after ) ) {
			return;
		}
		$after  = (float) $raw_after;
		$change = $after - $before;
		if ( abs( $change ) < self::EPSILON ) {
			return;
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return;
		}
		self::writeLine( $product, $pending['detected'], $pending['context'], $before, $change, $after );
	}

	/**
	 * Type and source of a direct meta write: the calling plugin, if any.
	 *
	 * @return array<string, mixed>
	 */
	private static function directMetaSource() {
		return array(
			'type'   => 'direct_meta',
			'source' => PluginResolver::callerSlug(),
		);
	}

	/*
	 * ---------------------------------------------------------------------
	 * Helpers.
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Builds and writes one ledger line.
	 *
	 * @param \WC_Product          $product  Product.
	 * @param array<string, mixed> $detected type, source, ref_type, ref_id.
	 * @param array<string, mixed> $context  Request context.
	 * @param float                $before   Quantity before.
	 * @param float                $change   Change.
	 * @param float                $after    Quantity after.
	 * @return int Line id.
	 */
	private static function writeLine( $product, array $detected, array $context, $before, $change, $after ) {
		$line = array(
			'product_id' => $product->get_id(),
			'parent_id'  => $product->is_type( 'variation' ) ? $product->get_parent_id() : 0,
			'type'       => $detected['type'],
			'source'     => $detected['source'],
			'qty_before' => $before,
			'qty_change' => $change,
			'qty_after'  => $after,
		);

		// Cost and price as they are now, so later changes never alter this line.
		$line = array_merge( $line, PriceSnapshot::forProduct( $product ) );

		foreach ( array( 'ref_type', 'ref_id' ) as $key ) {
			if ( ! empty( $detected[ $key ] ) ) {
				$line[ $key ] = $detected[ $key ];
			}
		}
		foreach ( array( 'reason_id', 'note', 'order_id', 'order_item_id', 'ref_type', 'ref_id', 'corrects_id', 'location_id', 'attachment_id', 'setting', 'old_value', 'new_value', 'event_id', 'user_id' ) as $key ) {
			if ( isset( $context[ $key ] ) && '' !== $context[ $key ] ) {
				$line[ $key ] = $context[ $key ];
			}
		}

		return LedgerWriter::write( $line );
	}

	/**
	 * _stock as stored in the database (no object cache), or 0.
	 *
	 * @param int $product_id Product id.
	 * @return float
	 */
	private static function readStock( $product_id ) {
		global $wpdb;
		$value = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Must read the stored value, not a cached one, to record the true before-quantity.
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = '_stock' LIMIT 1",
				$product_id
			)
		);
		return is_numeric( $value ) ? (float) $value : 0.0;
	}

	/**
	 * Whether a post id is a product or variation.
	 *
	 * @param int $post_id Post id.
	 * @return bool
	 */
	private static function isProductPost( $post_id ) {
		return in_array( get_post_type( $post_id ), array( 'product', 'product_variation' ), true );
	}

	/**
	 * Setting value as stored: booleans as yes/no.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function settingValue( $value ) {
		if ( is_bool( $value ) ) {
			return $value ? 'yes' : 'no';
		}
		return (string) $value;
	}

	/**
	 * Clears request state (tests and long-running CLI).
	 *
	 * @return void
	 */
	public static function reset() {
		self::endOrderRun();
		self::$actionTokens  = array();
		self::$requestFrames = array();
		RequestContext::reset();
		RequestRegistry::reset();
		SourceDetector::reset();
		EventGrouper::flush();
	}
}

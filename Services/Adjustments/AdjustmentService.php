<?php
/**
 * Adjustments and goods received
 *
 * @package EXT_SIA\Services\Adjustments
 */

namespace EXT_SIA\Services\Adjustments;

use EXT_SIA\Core\Scheduler;
use EXT_SIA\Models\AdjustmentLines;
use EXT_SIA\Models\Adjustments;
use EXT_SIA\Services\Cost\CostResolver;
use EXT_SIA\Services\Ledger\EventGrouper;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Services\Ledger\RequestContext;
use EXT_SIA\Services\Reasons\ReasonPolicy;
use EXT_SIA\Services\Reasons\ReasonRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AdjustmentService
 *
 * Adjustments for any number of products with one reason, goods received,
 * approval and undo (SPEC 7.2).
 *
 * - Stock is only changed through StockChanger (wc_update_product_stock(),
 *   or a location integration) inside a
 *   RequestContext, so the normal capture writes the ledger lines (type
 *   adjustment / receipt / adjustment_undo, ref adjustment #id) and other
 *   plugins see a normal WooCommerce stock change.
 * - Up to BATCH lines are applied in the request. Larger adjustments are
 *   applied in Action Scheduler batches of BATCH lines; all lines share one
 *   ledger event.
 * - Undo reverses each line's own applied change (qty_after - qty_before) as
 *   an increase or decrease, so sales and receipts made since stay counted.
 *
 * Statuses: pending → (approved →) applying → applied → undoing → undone;
 * pending → rejected.
 *
 * @package EXT_SIA\Services\Adjustments
 * @since 1.0.0
 */
class AdjustmentService {

	/**
	 * Kinds.
	 */
	const KINDS = array( 'adjustment', 'receipt' );

	/**
	 * Modes.
	 */
	const MODES = array( 'set', 'add', 'remove' );

	/**
	 * Lines per batch (and the most applied in the request itself).
	 */
	const BATCH = 100;

	/**
	 * Action Scheduler hooks.
	 */
	const HOOK_APPLY = 'ext_sia_adjustment_apply_batch';
	const HOOK_UNDO  = 'ext_sia_adjustment_undo_batch';

	/**
	 * Registers the background callbacks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK_APPLY, array( __CLASS__, 'backgroundApply' ) );
		add_action( self::HOOK_UNDO, array( __CLASS__, 'backgroundUndo' ) );
	}

	/*
	 * ------------------------------------------------------------------
	 * Planning.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Checks input and works out each line's change against current stock.
	 *
	 * @param array<string, mixed> $input   kind, mode, reason, note, supplier, reference, source,
	 *                       location (integrations), lines[ { product_id or code (SKU / GTIN), qty, mode? } ].
	 * @param int                  $user_id User.
	 * @return array<string, mixed>|\WP_Error Plan: kind, reason_id, note, supplier, reference, source, lines,
	 *                         errors (per line), qty_total, value_total, needs_approval.
	 */
	public static function plan( array $input, $user_id ) {
		$kind = isset( $input['kind'] ) && in_array( $input['kind'], self::KINDS, true ) ? $input['kind'] : 'adjustment';
		$mode = isset( $input['mode'] ) && in_array( $input['mode'], self::MODES, true ) ? $input['mode'] : 'add';
		$raw  = isset( $input['lines'] ) && is_array( $input['lines'] ) ? array_values( $input['lines'] ) : array();
		if ( ! $raw ) {
			return self::error( 'ext_sia_adjustment_empty', __( 'Add at least one product.', 'stock-audit-for-woocommerce' ) );
		}

		$reason_input = isset( $input['reason'] ) ? $input['reason'] : '';
		if ( 'receipt' === $kind && '' === $reason_input ) {
			$received     = ReasonRepository::findBySlug( 'received' );
			$reason_input = $received && 'active' === $received->status ? (int) $received->id : '';
		}
		if ( 'adjustment' === $kind && ( '' === $reason_input || 0 === $reason_input || '0' === $reason_input ) ) {
			return self::error( 'ext_sia_reason_required', __( 'Choose a reason for this adjustment.', 'stock-audit-for-woocommerce' ) );
		}
		$reason = ReasonPolicy::validate(
			array(
				'reason'      => $reason_input,
				'note'        => isset( $input['note'] ) ? $input['note'] : '',
				'change'      => null,
				'context'     => 'adjustment',
				'user_id'     => $user_id,
				'allow_photo' => false,
			)
		);
		if ( is_wp_error( $reason ) ) {
			return $reason;
		}
		$reason_row = $reason['reason_id'] ? ReasonRepository::find( $reason['reason_id'] ) : null;

		// One location for the whole adjustment (Multi Locations); 0 = default.
		$location    = isset( $input['location'] ) ? absint( $input['location'] ) : 0;
		$lines       = array();
		$errors      = array();
		$owners      = array();
		$qty_total   = 0.0;
		$value_total = null;
		foreach ( $raw as $index => $row ) {
			$row        = (array) $row;
			$product_id = isset( $row['product_id'] ) ? absint( $row['product_id'] ) : 0;
			if ( ! $product_id && isset( $row['code'] ) && '' !== trim( (string) $row['code'] ) ) {
				$product_id = self::findByCode( (string) $row['code'] );
			}
			$line_mode = 'receipt' === $kind ? 'add' : ( isset( $row['mode'] ) && in_array( $row['mode'], self::MODES, true ) ? $row['mode'] : $mode );
			$qty       = isset( $row['qty'] ) && is_numeric( $row['qty'] ) ? (float) wc_stock_amount( $row['qty'] ) : null;
			$product   = $product_id ? wc_get_product( $product_id ) : null;
			$fail      = function ( $message ) use ( &$errors, $index, $product_id ) {
				$errors[] = array(
					'index'      => $index,
					'product_id' => $product_id,
					'message'    => $message,
				);
			};

			if ( ! $product ) {
				$fail(
					isset( $row['code'] ) && ! $product_id
						/* translators: %s: SKU or barcode */
						? sprintf( __( 'No product has the code "%s".', 'stock-audit-for-woocommerce' ), sanitize_text_field( (string) $row['code'] ) )
						: __( 'Product not found.', 'stock-audit-for-woocommerce' )
				);
				continue;
			}
			$owner_id = (int) $product->get_stock_managed_by_id();
			$owner    = $owner_id === $product_id ? $product : wc_get_product( $owner_id );
			if ( ! $owner || ! $owner->managing_stock() ) {
				$fail( __( 'This product does not track stock.', 'stock-audit-for-woocommerce' ) );
				continue;
			}
			if ( isset( $owners[ $owner_id ] ) ) {
				$fail( __( 'This product is listed twice (a variation that uses its parent\'s stock counts as the parent).', 'stock-audit-for-woocommerce' ) );
				continue;
			}
			if ( null === $qty || ( 'set' !== $line_mode && $qty <= 0 ) ) {
				$fail( 'set' === $line_mode ? __( 'Enter the new stock.', 'stock-audit-for-woocommerce' ) : __( 'Enter a quantity above 0.', 'stock-audit-for-woocommerce' ) );
				continue;
			}

			if ( $location && ! in_array( $location, StockChanger::locationsFor( $owner_id ), true ) ) {
				$fail( __( 'This product cannot be kept at that location.', 'stock-audit-for-woocommerce' ) );
				continue;
			}
			$current = $location ? StockChanger::stockAt( $owner_id, $location ) : (float) $owner->get_stock_quantity( 'edit' );
			$change  = self::changeFor( $line_mode, $qty, $current );
			if ( $location && $current + $change < -0.00001 ) {
				/* translators: %s: stock at the location */
				$fail( sprintf( __( 'Only %s in stock at that location.', 'stock-audit-for-woocommerce' ), wc_format_decimal( max( 0, $current ), false, true ) ) );
				continue;
			}
			if ( $reason_row && 'in' === $reason_row->direction && $change < 0 ) {
				/* translators: %s: reason name */
				$fail( sprintf( __( '"%s" is for stock coming in, but this line lowers stock.', 'stock-audit-for-woocommerce' ), $reason_row->label ) );
				continue;
			}
			if ( $reason_row && 'out' === $reason_row->direction && $change > 0 ) {
				/* translators: %s: reason name */
				$fail( sprintf( __( '"%s" is for stock going out, but this line raises stock.', 'stock-audit-for-woocommerce' ), $reason_row->label ) );
				continue;
			}

			$owners[ $owner_id ] = true;
			$cost                = CostResolver::unitCost( $product );
			$qty_total          += abs( $change );
			if ( null !== $cost ) {
				$value_total = (float) $value_total + abs( $change ) * (float) $cost;
			}
			$lines[] = array(
				'index'      => $index,
				'product_id' => $owner_id,
				'mode'       => $line_mode,
				'qty'        => $qty,
				'current'    => $current,
				'change'     => $change,
				'after'      => $current + $change,
				'unit_cost'  => $cost,
				'location'   => $location ? $location : null,
			);
		}

		$kind_source = 'receipt' === $kind ? 'goods_received' : 'adjustment_screen';
		return array(
			'kind'           => $kind,
			'reason_id'      => $reason['reason_id'],
			'note'           => $reason['note'],
			'supplier'       => isset( $input['supplier'] ) ? substr( sanitize_text_field( (string) $input['supplier'] ), 0, 191 ) : '',
			'reference'      => isset( $input['reference'] ) ? substr( sanitize_text_field( (string) $input['reference'] ), 0, 191 ) : '',
			'source'         => isset( $input['source'] ) && '' !== $input['source'] ? substr( sanitize_text_field( (string) $input['source'] ), 0, 64 ) : $kind_source,
			'lines'          => $lines,
			'errors'         => $errors,
			'qty_total'      => $qty_total,
			'value_total'    => null === $value_total ? null : round( $value_total, 6 ),
			'needs_approval' => ApprovalPolicy::needsApproval( $kind, $qty_total, $value_total, $user_id ),
		);
	}

	/**
	 * Product id for a SKU or global unique id (GTIN, UPC, EAN, ISBN).
	 *
	 * @param string $code Code.
	 * @return int 0 when none.
	 */
	public static function findByCode( $code ) {
		$code = trim( sanitize_text_field( $code ) );
		if ( '' === $code ) {
			return 0;
		}
		$id = (int) wc_get_product_id_by_sku( $code );
		if ( ! $id && function_exists( 'wc_get_product_id_by_global_unique_id' ) ) {
			$id = (int) wc_get_product_id_by_global_unique_id( $code );
		}
		if ( ! $id ) {
			$id = \EXT_SIA\Services\Labels\LabelSheet::productFromLabelCode( $code );
		}

		/**
		 * Filters the product found for a scanned or typed code (for barcode
		 * plugins that keep codes elsewhere).
		 *
		 * @since 1.0.0
		 * @param int    $id   Product id, 0 when none.
		 * @param string $code Code.
		 */
		return (int) apply_filters( 'ext_sia_product_lookup', $id, $code );
	}

	/**
	 * Change for a mode.
	 *
	 * @param string $mode    set, add, remove.
	 * @param float  $qty     Quantity.
	 * @param float  $current Current stock.
	 * @return float
	 */
	public static function changeFor( $mode, $qty, $current ) {
		if ( 'set' === $mode ) {
			return (float) $qty - (float) $current;
		}
		return 'remove' === $mode ? -abs( (float) $qty ) : abs( (float) $qty );
	}

	/*
	 * ------------------------------------------------------------------
	 * Create, approve, reject.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Creates an adjustment. Applies it now (or starts the background batches)
	 * unless it must wait for approval.
	 *
	 * @param array<string, mixed> $input   See plan().
	 * @param int                  $user_id Creator.
	 * @param bool                 $sync    Apply every batch in this request (WP-CLI).
	 * @return object|\WP_Error Adjustment row.
	 */
	public static function create( array $input, $user_id, $sync = false ) {
		$plan = self::plan( $input, $user_id );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		if ( $plan['errors'] ) {
			return new \WP_Error(
				'ext_sia_adjustment_invalid',
				__( 'Some lines cannot be adjusted. Fix or remove them and try again.', 'stock-audit-for-woocommerce' ),
				array(
					'status' => 400,
					'errors' => $plan['errors'],
				)
			);
		}
		if ( ! $plan['lines'] ) {
			return self::error( 'ext_sia_adjustment_empty', __( 'Add at least one product.', 'stock-audit-for-woocommerce' ) );
		}

		global $wpdb;
		$held = $plan['needs_approval'];
		$ok   = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table; insert() prepares the values.
			Adjustments::tableName(),
			array(
				'kind'        => $plan['kind'],
				'status'      => $held ? 'pending' : 'approved',
				'reason_id'   => $plan['reason_id'],
				'note'        => $plan['note'],
				'supplier'    => $plan['supplier'],
				'reference'   => $plan['reference'],
				'created_by'  => (int) $user_id,
				'approved_by' => $held ? null : (int) $user_id,
				'line_count'  => count( $plan['lines'] ),
				'qty_total'   => $plan['qty_total'],
				'value_total' => $plan['value_total'],
				'source'      => $plan['source'],
				'created_at'  => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%f', '%f', '%s', '%s' )
		);
		if ( ! $ok ) {
			return self::error( 'ext_sia_adjustment_not_saved', __( 'The adjustment could not be saved.', 'stock-audit-for-woocommerce' ), 500 );
		}
		$id = (int) $wpdb->insert_id;

		foreach ( array_chunk( $plan['lines'], 500 ) as $chunk ) {
			$values = array();
			$args   = array();
			foreach ( $chunk as $line ) {
				$values[] = empty( $line['location'] ) ? '(%d, %d, %s, %f, %f, NULL)' : '(%d, %d, %s, %f, %f, %d)';
				array_push( $args, $id, $line['product_id'], $line['mode'], $line['qty'], $line['current'] );
				if ( ! empty( $line['location'] ) ) {
					$args[] = (int) $line['location'];
				}
			}
			$table = AdjustmentLines::tableName();
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$table} (adjustment_id, product_id, mode, qty, qty_before, location_id) VALUES " . implode( ',', $values ), $args ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin table; one placeholder group per line.
		}

		if ( ! $held ) {
			self::start( $id, $sync );
		}
		return self::find( $id );
	}

	/**
	 * Approves a pending adjustment and applies it.
	 *
	 * @param int  $id      Adjustment id.
	 * @param int  $user_id Approver.
	 * @param bool $sync    Apply every batch in this request.
	 * @return object|\WP_Error
	 */
	public static function approve( $id, $user_id, $sync = false ) {
		$row = self::find( $id );
		if ( ! $row ) {
			return self::notFound();
		}
		if ( ! self::transition( $id, 'pending', 'approved', array( 'approved_by' => (int) $user_id ) ) ) {
			return self::error( 'ext_sia_adjustment_state', __( 'Only a pending adjustment can be approved.', 'stock-audit-for-woocommerce' ), 409 );
		}
		self::start( $id, $sync );
		return self::find( $id );
	}

	/**
	 * Rejects a pending adjustment. No stock changes.
	 *
	 * @param int    $id      Adjustment id.
	 * @param int    $user_id Approver.
	 * @param string $note    Why (added to the note).
	 * @return object|\WP_Error
	 */
	public static function reject( $id, $user_id, $note = '' ) {
		$row = self::find( $id );
		if ( ! $row ) {
			return self::notFound();
		}
		$note   = sanitize_textarea_field( (string) $note );
		$fields = array( 'approved_by' => (int) $user_id );
		if ( '' !== $note ) {
			/* translators: %s: why the adjustment was rejected */
			$fields['note'] = trim( $row->note . "\n" . sprintf( __( 'Rejected: %s', 'stock-audit-for-woocommerce' ), $note ) );
		}
		if ( ! self::transition( $id, 'pending', 'rejected', $fields ) ) {
			return self::error( 'ext_sia_adjustment_state', __( 'Only a pending adjustment can be rejected.', 'stock-audit-for-woocommerce' ), 409 );
		}
		return self::find( $id );
	}

	/*
	 * ------------------------------------------------------------------
	 * Apply.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Starts applying an approved adjustment.
	 *
	 * @param int  $id   Adjustment id.
	 * @param bool $sync Apply every batch now.
	 * @return void
	 */
	private static function start( $id, $sync ) {
		if ( ! self::transition( $id, 'approved', 'applying' ) ) {
			return;
		}
		$row = self::find( $id );
		if ( $sync || (int) $row->line_count <= self::BATCH || ! Scheduler::available() ) {
			do {
				$done = self::applyBatch( $id );
			} while ( ! $done );
			return;
		}
		Scheduler::enqueue( self::HOOK_APPLY, array( (int) $id ) );
	}

	/**
	 * Action Scheduler callback: one batch, then queues the next.
	 *
	 * @param int $id Adjustment id.
	 * @return void
	 */
	public static function backgroundApply( $id ) {
		if ( ! self::applyBatch( (int) $id ) ) {
			self::requeue( self::HOOK_APPLY, (int) $id );
		}
	}

	/**
	 * Applies up to BATCH waiting lines.
	 *
	 * @param int $id Adjustment id.
	 * @return bool True when the adjustment is finished.
	 */
	public static function applyBatch( $id ) {
		global $wpdb;
		$row = self::find( $id );
		if ( ! $row || 'applying' !== $row->status ) {
			return true;
		}

		$event_id = (int) $row->event_id;
		if ( ! $event_id ) {
			$event_id = EventGrouper::open( self::ledgerType( $row ), self::source( $row ), (int) $row->created_by );
			self::update( $id, array( 'event_id' => $event_id ) );
		}

		$table   = AdjustmentLines::tableName();
		$lines   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE adjustment_id = %d AND result IS NULL ORDER BY id LIMIT %d", $id, self::BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		$written = 0;
		foreach ( $lines as $line ) {
			if ( ! self::claim( $line->id, null, 'working' ) ) {
				continue;
			}
			$context = array(
				'type'      => self::ledgerType( $row ),
				'source'    => self::source( $row ),
				'reason_id' => $row->reason_id ? (int) $row->reason_id : null,
				'note'      => (string) $row->note,
				'ref_type'  => 'adjustment',
				'ref_id'    => (int) $id,
				'event_id'  => $event_id ? $event_id : null,
				'user_id'   => (int) $row->created_by,
			);
			$result  = self::changeStock(
				(int) $line->product_id,
				$context,
				function ( $product ) use ( $line ) {
					if ( 'set' === $line->mode ) {
						StockChanger::change( $product, 'set', (float) $line->qty, $line->location_id );
					} else {
						StockChanger::change( $product, 'remove' === $line->mode ? 'decrease' : 'increase', abs( (float) $line->qty ), $line->location_id );
					}
				}
			);
			if ( $result['ledger_id'] ) {
				++$written;
			}
			self::updateLine(
				$line->id,
				array(
					'result'     => $result['result'],
					'qty_before' => $result['before'],
					'qty_after'  => $result['after'],
					'ledger_id'  => $result['ledger_id'],
				)
			);
		}
		EventGrouper::bump( $event_id, $written );

		if ( self::waiting( $id, null ) ) {
			return false;
		}
		self::transition( $id, 'applying', 'applied', array( 'applied_at' => gmdate( 'Y-m-d H:i:s' ) ) );

		/**
		 * Fires when an adjustment (or goods received) has been applied.
		 *
		 * @since 1.0.0
		 * @param int    $id  Adjustment id.
		 * @param object $row Adjustment row.
		 */
		do_action( 'ext_sia_adjustment_applied', (int) $id, self::find( $id ) );
		return true;
	}

	/*
	 * ------------------------------------------------------------------
	 * Undo.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Undoes an applied adjustment: each line's own change is reversed, so
	 * sales and receipts made since stay counted.
	 *
	 * @param int  $id      Adjustment id.
	 * @param int  $user_id User.
	 * @param bool $sync    Undo every batch in this request.
	 * @return object|\WP_Error
	 */
	public static function undo( $id, $user_id, $sync = false ) {
		$row = self::find( $id );
		if ( ! $row ) {
			return self::notFound();
		}
		if ( ! self::transition( $id, 'applied', 'undoing', array( 'undone_by' => (int) $user_id ) ) ) {
			return self::error( 'ext_sia_adjustment_state', __( 'Only an applied adjustment can be undone, and only once.', 'stock-audit-for-woocommerce' ), 409 );
		}
		if ( $sync || (int) $row->line_count <= self::BATCH || ! Scheduler::available() ) {
			do {
				$done = self::undoBatch( $id );
			} while ( ! $done );
		} else {
			Scheduler::enqueue( self::HOOK_UNDO, array( (int) $id ) );
		}
		return self::find( $id );
	}

	/**
	 * Action Scheduler callback for undo.
	 *
	 * @param int $id Adjustment id.
	 * @return void
	 */
	public static function backgroundUndo( $id ) {
		if ( ! self::undoBatch( (int) $id ) ) {
			self::requeue( self::HOOK_UNDO, (int) $id );
		}
	}

	/**
	 * Undoes up to BATCH applied lines.
	 *
	 * @param int $id Adjustment id.
	 * @return bool True when finished.
	 */
	public static function undoBatch( $id ) {
		global $wpdb;
		$row = self::find( $id );
		if ( ! $row || 'undoing' !== $row->status ) {
			return true;
		}
		$event_id = (int) $row->undo_event_id;
		if ( ! $event_id ) {
			$event_id = EventGrouper::open( 'adjustment_undo', self::source( $row ), (int) $row->undone_by );
			self::update( $id, array( 'undo_event_id' => $event_id ) );
		}

		$table   = AdjustmentLines::tableName();
		$lines   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE adjustment_id = %d AND result = 'applied' ORDER BY id LIMIT %d", $id, self::BATCH ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		$written = 0;
		foreach ( $lines as $line ) {
			if ( ! self::claim( $line->id, 'applied', 'undoing' ) ) {
				continue;
			}
			$delta   = (float) $line->qty_after - (float) $line->qty_before;
			$context = array(
				'type'      => 'adjustment_undo',
				'source'    => self::source( $row ),
				'reason_id' => $row->reason_id ? (int) $row->reason_id : null,
				/* translators: %d: adjustment id */
				'note'      => sprintf( __( 'Undo of adjustment #%d', 'stock-audit-for-woocommerce' ), $id ),
				'ref_type'  => 'adjustment',
				'ref_id'    => (int) $id,
				'event_id'  => $event_id ? $event_id : null,
				'user_id'   => (int) $row->undone_by,
			);
			if ( $line->ledger_id ) {
				$context['corrects_id'] = (int) $line->ledger_id;
			}
			$result = self::changeStock(
				(int) $line->product_id,
				$context,
				function ( $product ) use ( $delta, $line ) {
					StockChanger::change( $product, $delta > 0 ? 'decrease' : 'increase', abs( $delta ), $line->location_id );
				}
			);
			if ( $result['ledger_id'] ) {
				++$written;
			}
			self::updateLine(
				$line->id,
				array(
					'result'         => 'skipped' === $result['result'] ? 'undo_skipped' : 'undone',
					'undo_ledger_id' => $result['ledger_id'],
				)
			);
		}
		EventGrouper::bump( $event_id, $written );

		if ( self::waiting( $id, 'applied' ) ) {
			return false;
		}
		self::transition( $id, 'undoing', 'undone', array( 'undone_at' => gmdate( 'Y-m-d H:i:s' ) ) );

		/**
		 * Fires when an adjustment has been undone.
		 *
		 * @since 1.0.0
		 * @param int    $id  Adjustment id.
		 * @param object $row Adjustment row.
		 */
		do_action( 'ext_sia_adjustment_undone', (int) $id, self::find( $id ) );
		return true;
	}

	/*
	 * ------------------------------------------------------------------
	 * Reading.
	 * ------------------------------------------------------------------
	 */

	/**
	 * One adjustment.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Adjustments::tableName();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * An adjustment's lines.
	 *
	 * @param int $id Id.
	 * @return object[]
	 */
	public static function lines( $id ) {
		global $wpdb;
		$table = AdjustmentLines::tableName();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE adjustment_id = %d ORDER BY id", absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * Adjustments, newest first.
	 *
	 * @param array<string, mixed> $args status (string[]), kind (string), page, per_page.
	 * @return array<string, mixed> items (object[]), total (int).
	 */
	public static function query( array $args ) {
		global $wpdb;
		$table    = Adjustments::tableName();
		$where    = array( '1=1' );
		$params   = array();
		$statuses = array_values( array_intersect( (array) ( $args['status'] ?? array() ), array( 'pending', 'approved', 'applying', 'applied', 'rejected', 'undoing', 'undone' ) ) );
		if ( $statuses ) {
			$where[] = 'status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$params  = array_merge( $params, $statuses );
		}
		if ( ! empty( $args['kind'] ) && in_array( $args['kind'], self::KINDS, true ) ) {
			$where[]  = 'kind = %s';
			$params[] = $args['kind'];
		}
		$per_page = max( 1, min( 100, (int) ( $args['per_page'] ?? 20 ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$sql      = implode( ' AND ', $where );

		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$sql}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; placeholders built above.
		$items     = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$sql} ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $params, array( $per_page, ( $page - 1 ) * $per_page ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Plugin table; placeholders built above.
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Ledger source of an adjustment.
	 *
	 * @param object $row Adjustment.
	 * @return string
	 */
	public static function source( $row ) {
		return '' !== (string) $row->source ? (string) $row->source : ( 'receipt' === $row->kind ? 'goods_received' : 'adjustment_screen' );
	}

	/**
	 * Ledger type for an adjustment's lines.
	 *
	 * @param object $row Adjustment.
	 * @return string
	 */
	private static function ledgerType( $row ) {
		return 'receipt' === $row->kind ? 'receipt' : 'adjustment';
	}

	/*
	 * ------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Changes one product's stock inside a context and reports what happened.
	 *
	 * @param int                  $product_id Stock owner id.
	 * @param array<string, mixed> $context    RequestContext.
	 * @param callable             $change     Receives the product.
	 * @return array<string, mixed> result (applied|unchanged|skipped), before, after, ledger_id.
	 */
	public static function changeStock( $product_id, array $context, callable $change ) {
		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->managing_stock() ) {
			return array(
				'result'    => 'skipped',
				'before'    => null,
				'after'     => null,
				'ledger_id' => null,
			);
		}
		$last = LedgerWriter::lastId();
		RequestContext::with(
			$context,
			function () use ( $change, $product ) {
				call_user_func( $change, $product );
			}
		);
		$ledger_id = LedgerWriter::lastId() > $last ? LedgerWriter::lastId() : 0;
		if ( $ledger_id ) {
			global $wpdb;
			$table = \EXT_SIA\Models\Ledger::tableName();
			$line  = $wpdb->get_row( $wpdb->prepare( "SELECT qty_before, qty_after FROM {$table} WHERE id = %d", $ledger_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
			return array(
				'result'    => 'applied',
				'before'    => (float) $line->qty_before,
				'after'     => (float) $line->qty_after,
				'ledger_id' => $ledger_id,
			);
		}
		$now = (float) wc_get_product( $product_id )->get_stock_quantity( 'edit' );
		return array(
			'result'    => 'unchanged',
			'before'    => $now,
			'after'     => $now,
			'ledger_id' => null,
		);
	}

	/**
	 * Moves an adjustment from one status to another, atomically.
	 *
	 * @param int                  $id     Id.
	 * @param string               $from   Expected status.
	 * @param string               $to     New status.
	 * @param array<string, mixed> $fields Other columns.
	 * @return bool Whether this call made the move.
	 */
	private static function transition( $id, $from, $to, array $fields = array() ) {
		global $wpdb;
		$fields['status'] = $to;
		return (bool) $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
			Adjustments::tableName(),
			$fields,
			array(
				'id'     => (int) $id,
				'status' => $from,
			)
		);
	}

	/**
	 * Updates adjustment columns.
	 *
	 * @param int                  $id     Id.
	 * @param array<string, mixed> $fields Columns.
	 * @return void
	 */
	private static function update( $id, array $fields ) {
		global $wpdb;
		$wpdb->update( Adjustments::tableName(), $fields, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
	}

	/**
	 * Updates a line.
	 *
	 * @param int                  $line_id Line id.
	 * @param array<string, mixed> $fields  Columns.
	 * @return void
	 */
	private static function updateLine( $line_id, array $fields ) {
		global $wpdb;
		$wpdb->update( AdjustmentLines::tableName(), $fields, array( 'id' => (int) $line_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
	}

	/**
	 * Claims a line for this request, so two batches never apply it twice.
	 *
	 * @param int         $line_id Line id.
	 * @param string|null $from    Expected result (null = not started).
	 * @param string      $to      New result.
	 * @return bool
	 */
	private static function claim( $line_id, $from, $to ) {
		global $wpdb;
		$table = AdjustmentLines::tableName();
		if ( null === $from ) {
			return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET result = %s WHERE id = %d AND result IS NULL", $to, $line_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		}
		return (bool) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET result = %s WHERE id = %d AND result = %s", $to, $line_id, $from ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * Whether lines are still waiting.
	 *
	 * @param int         $id     Adjustment id.
	 * @param string|null $result Waiting result (null = not started).
	 * @return bool
	 */
	private static function waiting( $id, $result ) {
		global $wpdb;
		$table = AdjustmentLines::tableName();
		if ( null === $result ) {
			return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE adjustment_id = %d AND result IS NULL LIMIT 1", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
		}
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE adjustment_id = %d AND result = %s LIMIT 1", $id, $result ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
	}

	/**
	 * Queues again every bulk adjustment left half applied or half undone with no step
	 * waiting (deactivation removes this plugin's waiting steps). Each batch
	 * picks up only the lines not yet done, so nothing is applied twice.
	 *
	 * @return void
	 */
	public static function resumeStalled() {
		global $wpdb;
		$table = Adjustments::tableName();
		$rows  = $wpdb->get_results( "SELECT id, status FROM {$table} WHERE status IN ('applying','undoing')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant; read once after activation.
		foreach ( (array) $rows as $row ) {
			$hook = 'applying' === $row->status ? self::HOOK_APPLY : self::HOOK_UNDO;
			if ( ! Scheduler::has( $hook, array( (int) $row->id ) ) ) {
				Scheduler::enqueue( $hook, array( (int) $row->id ) );
			}
		}
	}

	/**
	 * Queues the next batch from inside a running action.
	 *
	 * @param string $hook Hook.
	 * @param int    $id   Adjustment id.
	 * @return void
	 */
	private static function requeue( $hook, $id ) {
		Scheduler::enqueue( $hook, array( (int) $id ), false );
	}

	/**
	 * 404 error.
	 *
	 * @return \WP_Error
	 */
	private static function notFound() {
		return self::error( 'ext_sia_adjustment_not_found', __( 'Adjustment not found.', 'stock-audit-for-woocommerce' ), 404 );
	}

	/**
	 * Error with a status.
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

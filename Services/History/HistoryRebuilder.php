<?php
/**
 * Rebuilt history
 *
 * @package EXT_SIA\Services\History
 */

namespace EXT_SIA\Services\History;

use EXT_SIA\Core\Scheduler;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Services\Cost\CostResolver;
use EXT_SIA\Services\Flag;
use EXT_SIA\Services\Ledger\LedgerWriter;
use EXT_SIA\Services\Reports\StockAsOf;
use EXT_SIA\Services\SettingsReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class HistoryRebuilder
 *
 * Rebuilds the order movements from before the plugin was installed (SPEC
 * 7.1 "Rebuilt history"), so the first report is not empty:
 *
 * 1. Orders created in the chosen months and before the ledger's first
 *    live line are read 25 at a time in the background (Action Scheduler).
 *    For each stock-managed item: the stock notes WooCommerce wrote
 *    (OrderNoteParser), else the item meta (`_reduced_stock`,
 *    `_restock_refunded_items`) at the order's dates. Only notes dated
 *    before the first live line are used, so nothing is counted twice.
 *    Lines: sale, cancel (stock put back), order_edit, refund; each
 *    `is_rebuilt = 1`, source "order_note" or "order_items".
 * 2. Balances are worked backwards from the stock at the first live line
 *    (or today's stock): qty_after of the newest rebuilt line = that stock.
 * 3. Each product gets a "Rebuilt opening balance" line (type "rebuilt",
 *    no change) at the start of the window.
 *
 * Re-running removes the previous rebuilt lines first. Progress is kept in
 * an option and shown on the Tools page.
 *
 * Stock that moved after the first live line while the plugin was off is
 * found by the direct database check, which writes the orders' missed
 * movements from their notes (missedLines(), source "order_gap",
 * `is_rebuilt = 1`). A rebuild keeps those lines and runs the check when it
 * ends.
 *
 * @package EXT_SIA
 * @subpackage Services\History
 * @since 1.0.0
 */
class HistoryRebuilder {

	/**
	 * Action Scheduler hooks.
	 */
	const HOOK_BATCH   = 'ext_sia_rebuild_history_batch';
	const HOOK_BALANCE = 'ext_sia_rebuild_history_balance';

	/**
	 * Source of lines recorded later from order notes, for stock that changed
	 * while the plugin was off (see missedLines()). They are rebuilt lines
	 * that sit between live lines, so a rebuild keeps them.
	 */
	const SOURCE_GAP = 'order_gap';

	/**
	 * Progress option.
	 */
	const OPTION = 'ext_sia_rebuild_progress';

	/**
	 * Orders per batch; products per balancing batch.
	 */
	const BATCH    = 25;
	const PRODUCTS = 200;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK_BATCH, array( __CLASS__, 'batch' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( self::HOOK_BALANCE, array( __CLASS__, 'balance' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( 'admin_init', array( __CLASS__, 'startQueued' ) );
	}

	/**
	 * On activation: queue the first rebuild (started on the next admin
	 * page, when Action Scheduler runs), unless turned off or done before.
	 *
	 * @return void
	 */
	public static function onActivate() {
		$saved = get_option( self::OPTION, false );
		if ( false !== $saved ) {
			// Deactivation removes the waiting steps; a rebuild cut short that way
			// starts again (on the next admin page) instead of staying "running".
			if ( self::isStalled() ) {
				update_option(
					self::OPTION,
					array(
						'status' => 'queued',
						'months' => isset( $saved['months'] ) ? (int) $saved['months'] : self::months(),
					),
					false
				);
			}
			return;
		}
		if ( ! Flag::isOn( SettingsReader::value( 'history_rebuild', 'rebuild_enabled', true ) ) ) {
			update_option( self::OPTION, array( 'status' => 'skipped' ), false );
			return;
		}
		update_option(
			self::OPTION,
			array(
				'status' => 'queued',
				'months' => self::months(),
			),
			false
		);
	}

	/**
	 * Starts a rebuild queued on activation.
	 *
	 * @return void
	 */
	public static function startQueued() {
		$progress = self::progress();
		if ( 'queued' === $progress['status'] && Scheduler::available() ) {
			self::start( (int) $progress['months'] );
		}
	}

	/**
	 * Months to rebuild from the settings (default 12).
	 *
	 * @return int
	 */
	public static function months() {
		return max( 1, min( 120, (int) SettingsReader::value( 'history_rebuild', 'rebuild_months', 12 ) ) );
	}

	/**
	 * Current progress.
	 *
	 * @return array<string, mixed> status (none, skipped, queued, running, balancing, done, failed), months, since, cutoff, total, done, lines, products, started_at, finished_at.
	 */
	public static function progress() {
		$saved = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'status'      => 'none',
				'months'      => self::months(),
				'since'       => null,
				'cutoff'      => null,
				'total'       => 0,
				'done'        => 0,
				'lines'       => 0,
				'products'    => 0,
				'started_at'  => null,
				'finished_at' => null,
			),
			is_array( $saved ) ? $saved : array()
		);
	}

	/**
	 * Whether the saved progress says "running" or "balancing" while no step of
	 * it waits in Action Scheduler (removed by deactivation, or by hand), so
	 * nothing will ever move it on.
	 *
	 * @return bool
	 */
	public static function isStalled() {
		if ( ! in_array( self::progress()['status'], array( 'running', 'balancing' ), true ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return false;
		}
		return ! Scheduler::has( self::HOOK_BATCH ) && ! Scheduler::has( self::HOOK_BALANCE );
	}

	/**
	 * Starts a rebuild: removes earlier rebuilt lines, works out the window
	 * and queues the first batch (or runs everything now).
	 *
	 * @param int  $months How far back.
	 * @param bool $now    Run in this request (WP-CLI, tests).
	 * @return array<string, mixed>|\WP_Error Progress.
	 */
	public static function start( $months, $now = false ) {
		$progress = self::progress();
		if ( in_array( $progress['status'], array( 'running', 'balancing' ), true ) && ! $now && ! self::isStalled() ) {
			return new \WP_Error( 'ext_sia_rebuild_running', __( 'A rebuild is already running.', 'stock-audit-for-woocommerce' ), array( 'status' => 409 ) );
		}
		if ( ! $now && ! Scheduler::available() ) {
			return new \WP_Error( 'ext_sia_rebuild_scheduler', __( 'The rebuild needs WooCommerce\'s Action Scheduler, which is not running.', 'stock-audit-for-woocommerce' ), array( 'status' => 500 ) );
		}
		global $wpdb;
		$table = Ledger::tableName();
		Scheduler::cancel( self::HOOK_BATCH );
		Scheduler::cancel( self::HOOK_BALANCE );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE is_rebuilt = 1 AND source <> %s", self::SOURCE_GAP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only the plugin's own rebuilt lines, replaced by this run.

		$months = max( 1, min( 120, (int) $months ) );
		$first  = $wpdb->get_var( "SELECT MIN( created_at ) FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
		$cutoff = $first ? (string) $first : current_time( 'mysql', true );
		$since  = gmdate( 'Y-m-d H:i:s', strtotime( $cutoff . ' UTC -' . $months . ' months' ) );

		$found = wc_get_orders( self::query( $since, $cutoff, 1, 1 ) );
		self::save(
			array(
				'status'      => 'running',
				'months'      => $months,
				'since'       => $since,
				'cutoff'      => $cutoff,
				'total'       => (int) $found->total,
				'done'        => 0,
				'lines'       => 0,
				'products'    => 0,
				'started_at'  => current_time( 'mysql', true ),
				'finished_at' => null,
			)
		);

		if ( $now ) {
			$page = 1;
			while ( self::batch( $page, true ) ) {
				++$page;
			}
			$offset = 0;
			while ( self::balance( $offset, true ) ) {
				$offset += self::PRODUCTS;
			}
		} else {
			Scheduler::enqueue( self::HOOK_BATCH, array( 1 ), false );
		}
		return self::progress();
	}

	/**
	 * One batch of orders.
	 *
	 * @param int  $page Page (1-based).
	 * @param bool $now  Running inline: do not queue the next batch.
	 * @return bool Whether more orders follow.
	 */
	public static function batch( $page, $now = false ) {
		$progress = self::progress();
		if ( 'running' !== $progress['status'] ) {
			return false;
		}
		$result = wc_get_orders( self::query( $progress['since'], $progress['cutoff'], self::BATCH, (int) $page ) );
		$lines  = 0;
		foreach ( $result->orders as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				$lines += self::rebuildOrder( $order, $progress['cutoff'] );
			}
		}
		$progress['done']  += count( $result->orders );
		$progress['lines'] += $lines;
		$more               = (int) $page < (int) $result->max_num_pages;
		if ( ! $more ) {
			$progress['status'] = 'balancing';
		}
		self::save( $progress );
		wp_cache_flush_runtime();

		if ( ! $now ) {
			Scheduler::enqueue( $more ? self::HOOK_BATCH : self::HOOK_BALANCE, array( $more ? (int) $page + 1 : 0 ), false );
		}
		return $more;
	}

	/**
	 * Works the balances backwards for a batch of products and adds their
	 * opening balance lines.
	 *
	 * @param int  $offset Products done.
	 * @param bool $now    Running inline.
	 * @return bool Whether more products follow.
	 */
	public static function balance( $offset, $now = false ) {
		global $wpdb;
		$progress = self::progress();
		if ( 'balancing' !== $progress['status'] ) {
			return false;
		}
		$table    = Ledger::tableName();
		$products = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT product_id FROM {$table} WHERE is_rebuilt = 1 AND type <> 'rebuilt' AND source <> %s ORDER BY product_id LIMIT %d OFFSET %d", self::SOURCE_GAP, self::PRODUCTS, (int) $offset ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
		$stock    = StockAsOf::currentStock( $products );

		foreach ( $products as $id ) {
			$live   = $wpdb->get_var( $wpdb->prepare( "SELECT qty_before FROM {$table} WHERE product_id = %d AND is_rebuilt = 0 AND type <> 'setting' ORDER BY created_at ASC, id ASC LIMIT 1", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; product index.
			$anchor = null !== $live ? (float) $live : ( isset( $stock[ $id ] ) ? (float) $stock[ $id ] : 0.0 );
			$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT id, qty_change FROM {$table} WHERE product_id = %d AND is_rebuilt = 1 AND source <> %s ORDER BY created_at DESC, id DESC", $id, self::SOURCE_GAP ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; product index.
			foreach ( $rows as $row ) {
				$before = $anchor - (float) $row->qty_change;
				$wpdb->update( $table, array( 'qty_after' => $anchor, 'qty_before' => $before ), array( 'id' => (int) $row->id ), array( '%f', '%f' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Rebuilt lines are filled in by the rebuild itself, never edited afterwards.
				$anchor = $before;
			}
			self::writeOpening( $id, $anchor, $progress['since'] );
		}
		$progress['products'] += count( $products );
		$more                  = count( $products ) === self::PRODUCTS;
		if ( ! $more ) {
			$progress['status']      = 'done';
			$progress['finished_at'] = current_time( 'mysql', true );
		}
		self::save( $progress );
		wp_cache_flush_runtime();
		if ( ! $more ) {
			// Orders whose stock moved while the plugin was off (after the
			// first live line) are not part of the window: the database check
			// writes them from their notes now, as rebuilt lines.
			\EXT_SIA\Services\Anomalies\DirectDbCheck::run();
		}

		if ( $more && ! $now ) {
			Scheduler::enqueue( self::HOOK_BALANCE, array( (int) $offset + self::PRODUCTS ), false );
		}
		return $more;
	}

	/**
	 * Rebuilt lines for one order.
	 *
	 * @param \WC_Order $order  Order.
	 * @param string    $cutoff UTC moment the live ledger starts.
	 * @return int Lines written.
	 */
	public static function rebuildOrder( $order, $cutoff ) {
		$owners = array();
		foreach ( $order->get_items() as $item ) {
			$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
			if ( ! $product || ! $product->managing_stock() ) {
				continue;
			}
			$owner = (int) $product->get_stock_managed_by_id();
			if ( ! isset( $owners[ $owner ] ) ) {
				$owners[ $owner ] = array(
					'names'      => array(),
					'items'      => array(),
					'product_id' => (int) $product->get_id(),
					'parent_id'  => (int) wc_get_product( $owner )->get_parent_id(),
				);
			}
			$owners[ $owner ]['names'][] = $product->get_name();
			$owners[ $owner ]['names'][] = $item->get_name();
			$owners[ $owner ]['items'][] = $item;
		}
		if ( ! $owners ) {
			return 0;
		}

		$notes  = wc_get_order_notes(
			array(
				'order_id' => $order->get_id(),
				'type'     => 'internal',
				'orderby'  => 'date_created_gmt',
				'order'    => 'ASC',
			)
		);
		$prefix = self::prefixes();
		$cut    = strtotime( $cutoff . ' UTC' );
		$lines  = 0;

		foreach ( $owners as $owner => $info ) {
			$moves = array();
			$seen  = false;
			foreach ( $notes as $note ) {
				$at = $note->date_created instanceof \WC_DateTime ? $note->date_created->getTimestamp() : 0;
				foreach ( self::noteMoves( $note->content, $info, $prefix ) as $move ) {
					$seen = true;
					if ( $at && $at < $cut ) {
						$moves[] = array_merge( $move, array( 'at' => $at ) );
					}
				}
			}
			if ( ! $seen ) {
				$moves = self::itemMoves( $order, $info['items'], $cut );
			}
			foreach ( $moves as $move ) {
				$lines += self::write( $order, $owner, $info, $move, $seen ? 'order_note' : 'order_items' ) ? 1 : 0;
			}
		}
		return $lines;
	}

	/**
	 * Movements one note holds for one stock owner.
	 *
	 * @param string               $content Note.
	 * @param array<string, mixed> $info    Owner info (names, product_id).
	 * @param array<string, mixed> $prefix  Note beginnings: type => list.
	 * @return array<int, array<string, mixed>> type, change.
	 */
	public static function noteMoves( $content, array $info, array $prefix ) {
		$text = wp_strip_all_tags( wp_specialchars_decode( (string) $content, ENT_QUOTES ) );
		$kind = '';
		foreach ( $prefix as $type => $starts ) {
			foreach ( $starts as $start ) {
				if ( '' !== $start && 0 === stripos( $text, $start ) ) {
					$kind = $type;
					break 2;
				}
			}
		}
		$out = array();
		if ( 'refund' === $kind || ( '' === $kind && false !== strpos( $text, '#' . $info['product_id'] ) ) ) {
			$change = OrderNoteParser::refundChange( $text, $info['product_id'] );
			if ( $change ) {
				$out[] = array(
					'type'   => 'refund',
					'change' => $change['to'] - $change['from'],
				);
			}
			return $out;
		}
		foreach ( OrderNoteParser::itemChanges( $text, $info['names'] ) as $change ) {
			$delta = $change['to'] - $change['from'];
			if ( 0.0 === (float) $delta ) {
				continue;
			}
			$type  = $kind ? $kind : ( $delta < 0 ? 'sale' : 'cancel' );
			$out[] = array(
				'type'   => 'order_edit' === $type ? 'order_edit' : ( $delta < 0 ? 'sale' : 'cancel' ),
				'change' => $delta,
			);
		}
		return $out;
	}

	/**
	 * Note beginnings in English and in the site's language.
	 *
	 * @return array<string, mixed> type => strings.
	 */
	public static function prefixes() {
		$out = array(
			'sale'       => array( 'Stock levels reduced:', __( 'Stock levels reduced:', 'woocommerce' ) ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- WooCommerce's own note text, matched in the site's language.
			'cancel'     => array( 'Stock levels increased:', __( 'Stock levels increased:', 'woocommerce' ) ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Same.
			'order_edit' => array( 'Adjusted stock:', trim( str_replace( '%s', '', __( 'Adjusted stock: %s', 'woocommerce' ) ) ) ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch, WordPress.WP.I18n.MissingTranslatorsComment -- Same.
			'refund'     => array( 'Item #', strtok( __( 'Item #%1$s stock increased from %2$s to %3$s.', 'woocommerce' ), '%' ) ), // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch, WordPress.WP.I18n.MissingTranslatorsComment -- Same.
		);
		foreach ( $out as $type => $list ) {
			$out[ $type ] = array_values( array_unique( array_filter( array_map( 'trim', $list ) ) ) );
		}
		return $out;
	}

	/**
	 * Fallback without notes: what the items still show as reduced and
	 * restocked, at the order's dates.
	 *
	 * @param \WC_Order        $order Order.
	 * @param \WC_Order_Item[] $items Items of one stock owner.
	 * @param int              $cut   Live ledger start (timestamp).
	 * @return array<int, array<string, mixed>> type, change, at.
	 */
	public static function itemMoves( $order, array $items, $cut ) {
		$reduced   = 0.0;
		$restocked = 0.0;
		foreach ( $items as $item ) {
			$reduced   += (float) $item->get_meta( '_reduced_stock', true );
			$restocked += (float) $item->get_meta( '_restock_refunded_items', true );
		}
		$paid = $order->get_date_paid() ? $order->get_date_paid() : $order->get_date_created();
		$at   = $paid ? $paid->getTimestamp() : 0;
		$out  = array();
		if ( $reduced + $restocked > 0 && $at && $at < $cut ) {
			$out[] = array(
				'type'   => 'sale',
				'change' => -( $reduced + $restocked ),
				'at'     => $at,
			);
		}
		if ( $restocked > 0 ) {
			$refunds = $order->get_refunds();
			$last    = $refunds ? reset( $refunds )->get_date_created() : null;
			$when    = $last ? $last->getTimestamp() : $at;
			if ( $when && $when < $cut ) {
				$out[] = array(
					'type'   => 'refund',
					'change' => $restocked,
					'at'     => max( $when, $at ),
				);
			}
		}
		return $out;
	}

	/**
	 * Order movements of one stock owner that the ledger has not recorded,
	 * from WooCommerce's order notes dated after a moment: stock that changed
	 * while the plugin was off (deactivated, or a request that did not load
	 * it). The direct database check uses them to explain a difference
	 * before it calls the rest unknown.
	 *
	 * Per movement type, the order's notes are compared with the order's
	 * ledger lines (live and rebuilt); the newest notes beyond what the
	 * ledger has are the missing ones.
	 *
	 * @param \WC_Order $order Order.
	 * @param int       $owner Stock owner (product or variation id).
	 * @param int       $after Only notes after this time (timestamp).
	 * @return array<int, array<string, mixed>> Ledger line fields without balances, plus "at" (timestamp), oldest first.
	 */
	public static function missedLines( $order, $owner, $after ) {
		global $wpdb;
		$info = null;
		foreach ( $order->get_items() as $item ) {
			$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
			if ( ! $product || ! $product->managing_stock() || (int) $product->get_stock_managed_by_id() !== (int) $owner ) {
				continue;
			}
			if ( null === $info ) {
				$info = array(
					'names'      => array(),
					'items'      => array(),
					'product_id' => (int) $product->get_id(),
					'parent_id'  => (int) $product->get_parent_id(),
				);
			}
			$info['names'][] = $product->get_name();
			$info['names'][] = $item->get_name();
			$info['items'][] = $item;
		}
		if ( null === $info ) {
			return array();
		}

		$notes  = wc_get_order_notes(
			array(
				'order_id' => $order->get_id(),
				'type'     => 'internal',
				'orderby'  => 'date_created_gmt',
				'order'    => 'ASC',
			)
		);
		$prefix = self::prefixes();
		$moves  = array();
		foreach ( $notes as $note ) {
			$at = $note->date_created instanceof \WC_DateTime ? $note->date_created->getTimestamp() : 0;
			foreach ( self::noteMoves( $note->content, $info, $prefix ) as $move ) {
				$moves[ $move['type'] ][] = array_merge( $move, array( 'at' => $at ) );
			}
		}
		if ( ! $moves ) {
			return array();
		}

		$table = Ledger::tableName();
		$have  = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT type, COUNT(*) AS n FROM {$table} WHERE order_id = %d AND product_id = %d GROUP BY type", $order->get_id(), (int) $owner ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; order index.
			$have[ $row->type ] = (int) $row->n;
		}

		$out = array();
		foreach ( $moves as $type => $list ) {
			$missing = count( $list ) - ( isset( $have[ $type ] ) ? $have[ $type ] : 0 );
			if ( $missing <= 0 ) {
				continue;
			}
			foreach ( array_slice( $list, -$missing ) as $move ) {
				if ( $move['at'] <= (int) $after || $move['at'] > time() ) {
					continue;
				}
				$item  = $info['items'][0];
				$qty   = (float) $item->get_quantity();
				$price = $qty ? (float) $item->get_subtotal() / $qty : null;
				$out[] = array(
					'product_id'    => (int) $owner,
					'parent_id'     => $info['parent_id'],
					'type'          => $move['type'],
					'source'        => self::SOURCE_GAP,
					'qty_change'    => (float) $move['change'],
					'unit_cost'     => CostResolver::unitCost( wc_get_product( $owner ) ),
					'unit_price'    => null === $price ? null : round( $price, 6 ),
					'user_id'       => 0,
					'order_id'      => $order->get_id(),
					'order_item_id' => $item->get_id(),
					'event_id'      => null,
					'is_rebuilt'    => 1,
					'note'          => __( 'Recorded later from the order notes: the stock changed while the plugin was not running.', 'stock-audit-for-woocommerce' ),
					'at'            => (int) $move['at'],
				);
			}
		}
		usort(
			$out,
			function ( $a, $b ) {
				return $a['at'] <=> $b['at'];
			}
		);
		return $out;
	}

	/**
	 * Writes one rebuilt line (balances are filled in later).
	 *
	 * @param \WC_Order            $order  Order.
	 * @param int                  $owner  Stock owner.
	 * @param array<string, mixed> $info   Owner info.
	 * @param array<string, mixed> $move   type, change, at.
	 * @param string               $source order_note or order_items.
	 * @return int Line id.
	 */
	private static function write( $order, $owner, array $info, array $move, $source ) {
		$item  = $info['items'][0];
		$qty   = (float) $item->get_quantity();
		$price = $qty ? (float) $item->get_subtotal() / $qty : null;
		$cost  = CostResolver::unitCost( wc_get_product( $owner ) );
		return LedgerWriter::write(
			array(
				'product_id'    => $owner,
				'parent_id'     => $info['parent_id'],
				'type'          => $move['type'],
				'source'        => $source,
				'qty_before'    => 0,
				'qty_change'    => $move['change'],
				'qty_after'     => 0,
				'unit_cost'     => $cost,
				'unit_price'    => null === $price ? null : round( $price, 6 ),
				'user_id'       => 0,
				'order_id'      => $order->get_id(),
				'order_item_id' => $item->get_id(),
				'event_id'      => null,
				'is_rebuilt'    => 1,
				'created_at'    => gmdate( 'Y-m-d H:i:s', (int) $move['at'] ),
			)
		);
	}

	/**
	 * The "Rebuilt opening balance" line of a product.
	 *
	 * @param int    $id    Product.
	 * @param float  $qty   Stock at the start of the window.
	 * @param string $since Window start (UTC).
	 * @return int Line id.
	 */
	private static function writeOpening( $id, $qty, $since ) {
		$product = wc_get_product( $id );
		$price   = $product ? $product->get_price( 'edit' ) : null;
		return LedgerWriter::write(
			array(
				'product_id' => $id,
				'parent_id'  => $product ? (int) $product->get_parent_id() : 0,
				'type'       => 'rebuilt',
				'source'     => 'rebuilt',
				'qty_before' => $qty,
				'qty_change' => 0,
				'qty_after'  => $qty,
				'unit_cost'  => $product ? CostResolver::unitCost( $product ) : null,
				'unit_price' => is_numeric( $price ) ? (float) $price : null,
				'user_id'    => 0,
				'event_id'   => null,
				'is_rebuilt' => 1,
				'note'       => __( 'Stock at the start of the rebuilt history, worked back from later stock.', 'stock-audit-for-woocommerce' ),
				'created_at' => $since,
			)
		);
	}

	/**
	 * Order query for the window.
	 *
	 * @param string $since  UTC start.
	 * @param string $cutoff UTC end.
	 * @param int    $limit  Per page.
	 * @param int    $page   Page.
	 * @return array<string, mixed>
	 */
	private static function query( $since, $cutoff, $limit, $page ) {
		return array(
			'type'         => 'shop_order',
			'status'       => array_keys( wc_get_order_statuses() ),
			'date_created' => strtotime( $since . ' UTC' ) . '...' . strtotime( $cutoff . ' UTC' ),
			'orderby'      => 'ID',
			'order'        => 'ASC',
			'limit'        => (int) $limit,
			'page'         => (int) $page,
			'paginate'     => true,
			'return'       => 'ids',
		);
	}

	/**
	 * Saves progress.
	 *
	 * @param array<string, mixed> $progress Progress.
	 * @return void
	 */
	private static function save( array $progress ) {
		update_option( self::OPTION, $progress, false );
	}
}

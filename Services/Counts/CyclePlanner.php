<?php
/**
 * ABC cycle count plan
 *
 * @package EXT_SIA\Services\Counts
 */

namespace EXT_SIA\Services\Counts;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\Scheduler;
use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\Counts;
use EXT_SIA\Models\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CyclePlanner
 *
 * SPEC 7.3 "Cycle count plans that split products into A, B and C groups by
 * sales value and count each group at its own frequency".
 *
 * - Sales value per stock owner over the look-back period comes from the
 *   ledger: units sold (sales minus restocked refunds) × the unit price
 *   captured on each line (current price when the line has none).
 * - Products are sorted by value. A = the products that make up the first
 *   `a_share` % of the total value, B = the next `b_share` %, C = the rest
 *   (and everything with no sales).
 * - A product is due when it was never counted in an applied count, or its
 *   last count is older than its group's frequency (days).
 * - Once a day (Action Scheduler, `ext_sia_cycle_plan_run`) the planner opens one
 *   cycle count with up to `max_lines` due products, A first, oldest count
 *   first, leaving out products already in an unfinished count. Assigned
 *   staff are emailed by CountScheduler.
 *
 * One plan per store, kept in the option `ext_sia_cycle_plan`.
 *
 * @package EXT_SIA\Services\Counts
 * @since 1.0.0
 */
class CyclePlanner {

	/**
	 * Option and hook.
	 */
	const OPTION = 'ext_sia_cycle_plan';
	const HOOK   = 'ext_sia_cycle_plan_run';

	/**
	 * Registers the daily run.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( 'admin_init', array( __CLASS__, 'maybeSchedule' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'maybeSchedule' ) );
	}

	/**
	 * Puts the daily run back when the plan is on but nothing is scheduled:
	 * deactivating the plugin removes every waiting action, and activating it
	 * again would otherwise leave the plan stopped until it is saved.
	 *
	 * @return void
	 */
	public static function maybeSchedule() {
		if ( ! Scheduler::available() ) {
			return;
		}
		$plan = self::get();
		if ( $plan['enabled'] && ! Scheduler::has( self::HOOK ) ) {
			Scheduler::recurring( self::nextRun( $plan['run_at'] ), DAY_IN_SECONDS, self::HOOK );
		}
	}

	/**
	 * Plan defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'enabled'       => false,
			'a_share'       => 80,
			'b_share'       => 15,
			'a_days'        => 30,
			'b_days'        => 90,
			'c_days'        => 180,
			'lookback_days' => 365,
			'max_lines'     => 50,
			'blind'         => true,
			'assign_to'     => 0,
			'run_at'        => '07:00',
		);
	}

	/**
	 * Saved plan.
	 *
	 * @return array<string, mixed>
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Cleans and saves a plan; schedules or removes the daily run.
	 *
	 * @param array<string, mixed> $input Plan.
	 * @return array<string, mixed>|\WP_Error Saved plan.
	 */
	public static function save( array $input ) {
		$plan = self::get();
		foreach ( array( 'a_share', 'b_share' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$plan[ $key ] = max( 1, min( 98, (int) $input[ $key ] ) );
			}
		}
		foreach ( array( 'a_days', 'b_days', 'c_days' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$plan[ $key ] = max( 1, min( 3650, (int) $input[ $key ] ) );
			}
		}
		if ( isset( $input['lookback_days'] ) ) {
			$plan['lookback_days'] = max( 7, min( 3650, (int) $input['lookback_days'] ) );
		}
		if ( isset( $input['max_lines'] ) ) {
			$plan['max_lines'] = max( 1, min( 5000, (int) $input['max_lines'] ) );
		}
		foreach ( array( 'enabled', 'blind' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$plan[ $key ] = (bool) rest_sanitize_boolean( is_bool( $input[ $key ] ) ? $input[ $key ] : (string) $input[ $key ] );
			}
		}
		if ( isset( $input['assign_to'] ) ) {
			$plan['assign_to'] = absint( $input['assign_to'] );
			if ( $plan['assign_to'] && ! user_can( $plan['assign_to'], Capabilities::COUNT_STOCK ) ) {
				return CountSession::error( 'ext_sia_count_assignee', __( 'This person cannot count stock.', 'stock-audit-for-woocommerce' ) );
			}
		}
		if ( isset( $input['run_at'] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $input['run_at'] ) ) {
			$plan['run_at'] = (string) $input['run_at'];
		}
		if ( $plan['a_share'] + $plan['b_share'] > 99 ) {
			return CountSession::error( 'ext_sia_cycle_shares', __( 'Groups A and B together must leave some value for group C (at most 99%).', 'stock-audit-for-woocommerce' ) );
		}
		if ( ! ( $plan['a_days'] <= $plan['b_days'] && $plan['b_days'] <= $plan['c_days'] ) ) {
			return CountSession::error( 'ext_sia_cycle_days', __( 'Group A should be counted at least as often as B, and B at least as often as C.', 'stock-audit-for-woocommerce' ) );
		}
		update_option( self::OPTION, $plan, false );

		Scheduler::cancel( self::HOOK );
		if ( $plan['enabled'] ) {
			Scheduler::recurring( self::nextRun( $plan['run_at'] ), DAY_IN_SECONDS, self::HOOK );
		}
		return $plan;
	}

	/**
	 * Next time of day in site time, as a UTC timestamp.
	 *
	 * @param string $time HH:MM.
	 * @return int
	 */
	public static function nextRun( $time ) {
		$now  = new \DateTimeImmutable( 'now', wp_timezone() );
		$next = new \DateTimeImmutable( $now->format( 'Y-m-d' ) . ' ' . $time, wp_timezone() );
		if ( $next <= $now ) {
			$next = $next->modify( '+1 day' );
		}
		return $next->getTimestamp();
	}

	/**
	 * Sales value per stock owner over the look-back period.
	 *
	 * @param int $days Days.
	 * @return array<int, float> product id => value.
	 */
	public static function salesValue( $days ) {
		global $wpdb;
		$table = Ledger::tableName();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregate over the plugin's own ledger.
			$wpdb->prepare(
				"SELECT product_id, SUM( -qty_change ) AS units, SUM( -qty_change * unit_price ) AS value, SUM( CASE WHEN unit_price IS NULL THEN -qty_change ELSE 0 END ) AS unpriced FROM {$table} WHERE type IN ( 'sale', 'refund' ) AND created_at >= %s GROUP BY product_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table name from a class constant.
				gmdate( 'Y-m-d H:i:s', time() - (int) $days * DAY_IN_SECONDS )
			)
		);
		$out   = array();
		foreach ( $rows as $row ) {
			$value = (float) $row->value;
			if ( (float) $row->unpriced ) {
				$product = wc_get_product( (int) $row->product_id );
				$value  += $product ? (float) $row->unpriced * (float) $product->get_price( 'edit' ) : 0.0;
			}
			$out[ (int) $row->product_id ] = max( 0.0, $value );
		}
		return $out;
	}

	/**
	 * A, B or C for every stock owner.
	 *
	 * @param array<string, mixed>|null $plan Plan (saved plan when null).
	 * @return array<int, array<string, float|string>> product id => array( class, value ).
	 */
	public static function classify( $plan = null ) {
		$plan   = $plan ? $plan : self::get();
		$owners = CountBuilder::owners();
		$sales  = self::salesValue( $plan['lookback_days'] );
		$values = array();
		foreach ( $owners as $id ) {
			$values[ $id ] = $sales[ $id ] ?? 0.0;
		}
		uksort(
			$values,
			function ( $a, $b ) use ( $values ) {
				return $values[ $b ] === $values[ $a ] ? $a <=> $b : $values[ $b ] <=> $values[ $a ];
			}
		);
		$total   = array_sum( $values );
		$running = 0.0;
		$out     = array();
		foreach ( $values as $id => $value ) {
			if ( $value <= 0 || $total <= 0 ) {
				$class = 'C';
			} else {
				// The share reached before this product: the product that
				// crosses the A line is still A.
				$before = $running / $total * 100;
				$class  = $before < $plan['a_share'] ? 'A' : ( $before < $plan['a_share'] + $plan['b_share'] ? 'B' : 'C' );
			}
			$running   += $value;
			$out[ $id ] = array(
				'class' => $class,
				'value' => $value,
			);
		}
		return $out;
	}

	/**
	 * Last time each product was counted in an applied count.
	 *
	 * @param array<int, int|string> $ids Product ids.
	 * @return array<int, string> product id => UTC datetime.
	 */
	public static function lastCounted( array $ids ) {
		if ( ! $ids ) {
			return array();
		}
		global $wpdb;
		$lines  = CountLines::tableName();
		$counts = Counts::tableName();
		$out    = array();
		foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
			$in   = implode( ',', array_map( 'intval', $chunk ) );
			$rows = $wpdb->get_results( "SELECT l.product_id, MAX( COALESCE( l.recount_at, l.counted_at ) ) AS last FROM {$lines} l INNER JOIN {$counts} c ON c.id = l.count_id WHERE c.status = 'applied' AND l.status = 'accepted' AND l.product_id IN ({$in}) GROUP BY l.product_id" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin tables; ids are integers.
			foreach ( $rows as $row ) {
				$out[ (int) $row->product_id ] = (string) $row->last;
			}
		}
		return $out;
	}

	/**
	 * Products in a count that is not finished yet.
	 *
	 * @return int[]
	 */
	private static function inOpenCounts() {
		global $wpdb;
		$lines  = CountLines::tableName();
		$counts = Counts::tableName();
		return array_map( 'intval', $wpdb->get_col( "SELECT DISTINCT l.product_id FROM {$lines} l INNER JOIN {$counts} c ON c.id = l.count_id WHERE c.status IN ('draft','open','counting','paused','in_review','awaiting_approval','approved','applying')" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table names from class constants.
	}

	/**
	 * Products due now, in counting order.
	 *
	 * @param array<string, mixed>|null $plan Plan.
	 * @return array<string, mixed> ids (int[]), summary (class => array( products, due )).
	 */
	public static function due( $plan = null ) {
		$plan    = $plan ? $plan : self::get();
		$classes = self::classify( $plan );
		$last    = self::lastCounted( array_keys( $classes ) );
		$busy    = array_flip( self::inOpenCounts() );
		$days    = array(
			'A' => $plan['a_days'],
			'B' => $plan['b_days'],
			'C' => $plan['c_days'],
		);
		$summary = array(
			'A' => array(
				'products' => 0,
				'due'      => 0,
			),
			'B' => array(
				'products' => 0,
				'due'      => 0,
			),
			'C' => array(
				'products' => 0,
				'due'      => 0,
			),
		);
		$due     = array();
		$now     = time();
		foreach ( $classes as $id => $info ) {
			$class = $info['class'];
			++$summary[ $class ]['products'];
			$when = isset( $last[ $id ] ) ? strtotime( $last[ $id ] . ' UTC' ) : 0;
			if ( $when && $now - $when < $days[ $class ] * DAY_IN_SECONDS ) {
				continue;
			}
			// A product already in an open count is being counted: not due again,
			// so the table and the "Create a count now" button agree.
			if ( isset( $busy[ $id ] ) ) {
				continue;
			}
			++$summary[ $class ]['due'];
			$due[] = array( $id, $class, $when );
		}
		usort(
			$due,
			function ( $a, $b ) {
				if ( $a[1] !== $b[1] ) {
					return strcmp( $a[1], $b[1] );
				}
				return $a[2] === $b[2] ? $a[0] <=> $b[0] : $a[2] <=> $b[2];
			}
		);
		return array(
			'ids'     => array_map(
				function ( $item ) {
					return $item[0];
				},
				$due
			),
			'classes' => wp_list_pluck( $due, 1 ),
			'summary' => $summary,
		);
	}

	/**
	 * Daily run: opens a cycle count of the products due (when the plan is on).
	 *
	 * @param bool $force Run even when the plan is off (the "Create now" button).
	 * @return object|null|\WP_Error Count, or null when nothing is due.
	 */
	public static function run( $force = false ) {
		$plan = self::get();
		if ( ! $plan['enabled'] && true !== $force ) {
			return null;
		}
		$due = self::due( $plan );
		if ( ! $due['ids'] ) {
			return null;
		}
		$ids     = array_slice( $due['ids'], 0, $plan['max_lines'] );
		$classes = array_slice( $due['classes'], 0, $plan['max_lines'] );
		$groups  = array_count_values( $classes );
		ksort( $groups );
		$parts = array();
		foreach ( $groups as $class => $n ) {
			$parts[] = $class . ': ' . $n;
		}
		$sections = array();
		foreach ( $ids as $i => $id ) {
			/* translators: %s: group letter A, B or C */
			$sections[ $id ] = sprintf( __( 'Group %s', 'stock-audit-for-woocommerce' ), $classes[ $i ] );
		}
		$creator = $plan['assign_to'] ? $plan['assign_to'] : self::planOwner();
		return CountSession::create(
			array(
				'kind'      => 'cycle',
				/* translators: 1: date, 2: groups and products, e.g. "A: 10, B: 5" */
				'title'     => sprintf( __( 'Cycle count %1$s (%2$s)', 'stock-audit-for-woocommerce' ), wp_date( get_option( 'date_format' ) ), implode( ', ', $parts ) ),
				'scope'     => array( 'product' => $ids ),
				'blind'     => $plan['blind'],
				'sections'  => $sections,
				'assign_to' => $plan['assign_to'],
				'note'      => __( 'Created by the ABC cycle count plan.', 'stock-audit-for-woocommerce' ),
				'open'      => true,
			),
			$creator
		);
	}

	/**
	 * User recorded as creator of planned counts when nobody is assigned:
	 * the person who last saved the plan, else the first administrator.
	 *
	 * @return int
	 */
	private static function planOwner() {
		$current = get_current_user_id();
		if ( $current ) {
			return $current;
		}
		$ids = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		return $ids ? (int) $ids[0] : 0;
	}
}

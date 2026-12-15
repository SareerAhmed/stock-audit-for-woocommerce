<?php
/**
 * Action Scheduler wrapper
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Scheduler
 *
 * All background work runs through Action Scheduler in group "ext_sia"
 * (BUILD-PLAN N6, VERIFY-NOTES M6). Callbacks are registered with add_action
 * in the bootstrap, like the reference plugin's cron callback.
 *
 * @package EXT_SIA
 * @subpackage Core
 * @since 1.0.0
 */
class Scheduler {

	/**
	 * Action Scheduler group.
	 */
	const GROUP = 'ext_sia';

	/**
	 * Whether Action Scheduler can take actions now.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'as_enqueue_async_action' ) && class_exists( 'ActionScheduler' ) && \ActionScheduler::is_initialized();
	}

	/**
	 * Queues an action to run as soon as possible. Unique by default: the same
	 * hook and arguments are not queued twice. A running action queuing its
	 * own next step passes $unique = false (it would see itself).
	 *
	 * @param string                   $hook   Hook.
	 * @param array<int|string, mixed> $args   Arguments.
	 * @param bool                     $unique Skip when already queued or running.
	 * @return int Action id, 0 when not queued.
	 */
	public static function enqueue( $hook, array $args = array(), $unique = true ) {
		if ( ! self::available() ) {
			return 0;
		}
		return (int) as_enqueue_async_action( $hook, $args, self::GROUP, (bool) $unique );
	}

	/**
	 * Whether an action is waiting or running.
	 *
	 * @param string                   $hook Hook.
	 * @param array<int|string, mixed> $args Arguments, null for any.
	 * @return bool
	 */
	public static function has( $hook, $args = null ) {
		return function_exists( 'as_has_scheduled_action' ) && as_has_scheduled_action( $hook, $args, self::GROUP );
	}

	/**
	 * Removes waiting actions for a hook.
	 *
	 * @param string                   $hook Hook.
	 * @param array<int|string, mixed> $args Arguments.
	 * @return void
	 */
	public static function cancel( $hook, array $args = array() ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( $hook, $args, self::GROUP );
		}
	}

	/**
	 * Schedules an action for a time. Any waiting copy (same hook and
	 * arguments) is replaced, so moving a date never leaves the old one.
	 *
	 * @param int                      $timestamp UTC timestamp.
	 * @param string                   $hook      Hook.
	 * @param array<int|string, mixed> $args      Arguments.
	 * @return int Action id, 0 when not scheduled.
	 */
	public static function at( $timestamp, $hook, array $args = array() ) {
		if ( ! self::available() ) {
			return 0;
		}
		if ( $args ) {
			self::cancel( $hook, $args );
		}
		return (int) as_schedule_single_action( (int) $timestamp, $hook, $args, self::GROUP );
	}

	/**
	 * Schedules a recurring action unless one is already waiting.
	 *
	 * @param int    $first    UTC timestamp of the first run.
	 * @param int    $interval Seconds between runs.
	 * @param string $hook     Hook.
	 * @return int Action id, 0 when already scheduled or not available.
	 */
	public static function recurring( $first, $interval, $hook ) {
		if ( ! self::available() || self::has( $hook ) ) {
			return 0;
		}
		return (int) as_schedule_recurring_action( (int) $first, (int) $interval, $hook, array(), self::GROUP );
	}

	/**
	 * Next run of a hook, or null.
	 *
	 * @param string                   $hook Hook.
	 * @param array<int|string, mixed> $args Arguments.
	 * @return int|null UTC timestamp.
	 */
	public static function next( $hook, array $args = array() ) {
		if ( ! function_exists( 'as_next_scheduled_action' ) ) {
			return null;
		}
		$next = as_next_scheduled_action( $hook, $args ? $args : null, self::GROUP );
		return is_int( $next ) ? $next : null;
	}
}

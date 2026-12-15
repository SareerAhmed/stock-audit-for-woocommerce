<?php
/**
 * Anomaly rules registry and runner
 *
 * @package EXT_SIA\Services\Anomalies
 */

namespace EXT_SIA\Services\Anomalies;

use EXT_SIA\Services\Anomalies\Rules\CountVariance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AnomalyEngine
 *
 * Runs every rule on each new ledger line (`ext_sia_ledger_entry_added`) and
 * the count variance rule when a count is applied (SPEC 7.8). Rules are
 * cheap: each makes at most one indexed query. Rebuilt history lines
 * (M12) are not checked: they describe the past.
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies
 * @since 1.0.0
 */
class AnomalyEngine {

	/**
	 * Lines being checked (a rule that writes must not loop).
	 *
	 * @var bool
	 */
	private static $running = false;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'ext_sia_ledger_entry_added', array( __CLASS__, 'onLine' ), 20, 2 ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( 'ext_sia_count_applied', array( CountVariance::class, 'onCount' ), 20 ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
	}

	/**
	 * Rules: id => class.
	 *
	 * @return array<string, mixed>
	 */
	public static function rules() {
		$rules = array(
			Rules\NegativeStock::ID      => Rules\NegativeStock::class,
			Rules\DoubleReduction::ID    => Rules\DoubleReduction::class,
			Rules\SyncOverwrite::ID      => Rules\SyncOverwrite::class,
			Rules\UnknownSource::ID      => Rules\UnknownSource::class,
			Rules\LargeAdjustment::ID    => Rules\LargeAdjustment::class,
			Rules\OutOfHours::ID         => Rules\OutOfHours::class,
			Rules\RepeatedAdjustment::ID => Rules\RepeatedAdjustment::class,
			Rules\CountVariance::ID      => Rules\CountVariance::class,
		);

		/**
		 * Filters the anomaly rules: id => class name extending
		 * EXT_SIA\Services\Anomalies\Rules\Rule.
		 *
		 * @since 1.0.0
		 * @param array $rules Rules.
		 */
		$rules = apply_filters( 'ext_sia_anomaly_rules', $rules );
		return array_filter(
			(array) $rules,
			function ( $rule_class ) {
				return is_string( $rule_class ) && is_subclass_of( $rule_class, Rules\Rule::class );
			}
		);
	}

	/**
	 * Label of a rule.
	 *
	 * @param string $rule Rule id.
	 * @return string
	 */
	public static function label( $rule ) {
		$rules = self::rules();
		return isset( $rules[ $rule ] ) ? $rules[ $rule ]::label() : (string) $rule;
	}

	/**
	 * Sentence for a flag.
	 *
	 * @param object $row Flag.
	 * @return string
	 */
	public static function describe( $row ) {
		$rules = self::rules();
		return isset( $rules[ $row->rule ] ) ? $rules[ $row->rule ]::describe( AnomalyRecorder::details( $row ) ) : '';
	}

	/**
	 * Checks a new ledger line.
	 *
	 * @param int                  $id   Line id.
	 * @param array<string, mixed> $line Line as written.
	 * @return int[] Flag ids.
	 */
	public static function onLine( $id, $line ) {
		if ( self::$running || ! is_array( $line ) || ! empty( $line['is_rebuilt'] ) ) {
			return array();
		}
		$line = array_merge(
			array(
				'type'          => '',
				'source'        => '',
				'qty_before'    => 0,
				'qty_change'    => 0,
				'qty_after'     => 0,
				'unit_cost'     => null,
				'unit_price'    => null,
				'user_id'       => 0,
				'order_id'      => 0,
				'order_item_id' => 0,
				'created_at'    => current_time( 'mysql', true ),
			),
			$line,
			array( 'id' => (int) $id )
		);

		self::$running = true;
		$flags         = array();
		try {
			foreach ( self::rules() as $rule => $class ) {
				$hit = $class::check( $line );
				if ( $hit ) {
					$flags[] = AnomalyRecorder::record( $rule, $hit['product_id'], $hit['ledger_ids'], $hit['severity'], $hit['details'] );
				}
			}
		} finally {
			self::$running = false;
		}
		return array_filter( $flags );
	}
}

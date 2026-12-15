<?php
/**
 * Approval thresholds
 *
 * @package EXT_SIA\Services\Adjustments
 */

namespace EXT_SIA\Services\Adjustments;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Services\SettingsReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ApprovalPolicy
 *
 * An adjustment is held as "Pending approval" when the units it moves, or
 * their value at cost, are above the thresholds in Settings → Reasons and
 * approvals (SPEC 7.2). 0 turns a threshold off.
 *
 * Someone who may approve (ext_sia_approve) does not wait for a second person:
 * the adjustment is recorded as approved by them. Goods received are not held
 * by default. Both can be changed with `ext_sia_adjustment_needs_approval`.
 *
 * @package EXT_SIA\Services\Adjustments
 * @since 1.0.0
 */
class ApprovalPolicy {

	/**
	 * Quantity threshold (0 = off).
	 *
	 * @return float
	 */
	public static function qtyThreshold() {
		return max( 0.0, (float) SettingsReader::value( 'reasons_and_approvals', 'approval_qty_threshold', 0 ) );
	}

	/**
	 * Value threshold at cost (0 = off).
	 *
	 * @return float
	 */
	public static function valueThreshold() {
		return max( 0.0, (float) SettingsReader::value( 'reasons_and_approvals', 'approval_value_threshold', 0 ) );
	}

	/**
	 * Whether totals are over a threshold.
	 *
	 * @param float      $qty_total   Units moved (sum of absolute changes).
	 * @param float|null $value_total Value at cost, null when no line has a cost.
	 * @return bool
	 */
	public static function overThreshold( $qty_total, $value_total ) {
		$qty   = self::qtyThreshold();
		$value = self::valueThreshold();
		if ( $qty > 0 && (float) $qty_total > $qty ) {
			return true;
		}
		return $value > 0 && null !== $value_total && (float) $value_total > $value;
	}

	/**
	 * Whether an adjustment must wait for approval.
	 *
	 * @param string     $kind        adjustment or receipt.
	 * @param float      $qty_total   Units moved.
	 * @param float|null $value_total Value at cost.
	 * @param int        $user_id     Creator.
	 * @return bool
	 */
	public static function needsApproval( $kind, $qty_total, $value_total, $user_id ) {
		$needs = 'adjustment' === $kind
			&& self::overThreshold( $qty_total, $value_total )
			&& ! user_can( (int) $user_id, Capabilities::APPROVE );

		/**
		 * Filters whether an adjustment waits for approval.
		 *
		 * @since 1.0.0
		 * @param bool       $needs       Whether it waits.
		 * @param string     $kind        adjustment or receipt.
		 * @param float      $qty_total   Units moved (sum of absolute changes).
		 * @param float|null $value_total Value at cost.
		 * @param int        $user_id     Creator.
		 */
		return (bool) apply_filters( 'ext_sia_adjustment_needs_approval', $needs, (string) $kind, (float) $qty_total, $value_total, (int) $user_id );
	}
}

<?php
/**
 * Anomaly rule base
 *
 * @package EXT_SIA\Services\Anomalies\Rules
 */

namespace EXT_SIA\Services\Anomalies\Rules;

use EXT_SIA\Services\SettingsReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Rule
 *
 * A rule looks at one new ledger line and says whether it is suspicious.
 * check() returns null, or the flag: product_id, ledger_ids (evidence),
 * severity and details (a "key" in details stops the same case being
 * flagged twice while its flag is open).
 *
 * Add rules with the `ext_sia_anomaly_rules` filter: id => class name of a
 * subclass.
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies\Rules
 * @since 1.0.0
 */
abstract class Rule {

	/**
	 * Rule id.
	 */
	const ID = '';

	/**
	 * Lines that come from customers' orders.
	 */
	const ORDER_TYPES = array( 'sale', 'cancel', 'refund', 'order_edit' );

	/**
	 * Name shown in the list and in alerts.
	 *
	 * @return string
	 */
	abstract public static function label();

	/**
	 * Looks at a new line.
	 *
	 * @param array<string, mixed> $line Ledger line as written, with its id.
	 * @return array<string, mixed>|null Flag (product_id, ledger_ids, severity, details) or null.
	 */
	abstract public static function check( array $line );

	/**
	 * One sentence about a flag, for lists and alerts.
	 *
	 * @param array<string, mixed> $details Details.
	 * @return string
	 */
	public static function describe( array $details ) {
		return isset( $details['text'] ) ? (string) $details['text'] : '';
	}

	/**
	 * An alerts setting.
	 *
	 * @param string $key           Key.
	 * @param mixed  $default_value Default.
	 * @return mixed
	 */
	protected static function setting( $key, $default_value = null ) {
		return SettingsReader::value( 'alerts', $key, $default_value );
	}
}

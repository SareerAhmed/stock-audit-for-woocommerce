<?php
/**
 * PeriodTotals model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PeriodTotals
 *
 * Monthly totals kept when retention trims old ledger lines (SPEC 7.11). location_id 0 means "no location".
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class PeriodTotals extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_period_totals';

	/**
	 * CREATE TABLE statement for dbDelta(). Dates are stored in UTC.
	 *
	 * @param string $table           Prefixed table name.
	 * @param string $charset_collate Charset and collation clause.
	 * @return string
	 */
	protected static function schema( $table, $charset_collate ) {
		return "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			period char(7) NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			location_id bigint(20) unsigned NOT NULL DEFAULT 0,
			opening decimal(18,4) NOT NULL DEFAULT 0,
			sales decimal(18,4) NOT NULL DEFAULT 0,
			cancellations decimal(18,4) NOT NULL DEFAULT 0,
			refunds decimal(18,4) NOT NULL DEFAULT 0,
			receipts decimal(18,4) NOT NULL DEFAULT 0,
			adjustments decimal(18,4) NOT NULL DEFAULT 0,
			counts decimal(18,4) NOT NULL DEFAULT 0,
			transfers decimal(18,4) NOT NULL DEFAULT 0,
			other decimal(18,4) NOT NULL DEFAULT 0,
			unexplained decimal(18,4) NOT NULL DEFAULT 0,
			closing decimal(18,4) NOT NULL DEFAULT 0,
			opening_value decimal(18,6) NOT NULL DEFAULT 0,
			sales_value decimal(18,6) NOT NULL DEFAULT 0,
			cancellations_value decimal(18,6) NOT NULL DEFAULT 0,
			refunds_value decimal(18,6) NOT NULL DEFAULT 0,
			receipts_value decimal(18,6) NOT NULL DEFAULT 0,
			adjustments_value decimal(18,6) NOT NULL DEFAULT 0,
			counts_value decimal(18,6) NOT NULL DEFAULT 0,
			transfers_value decimal(18,6) NOT NULL DEFAULT 0,
			other_value decimal(18,6) NOT NULL DEFAULT 0,
			unexplained_value decimal(18,6) NOT NULL DEFAULT 0,
			revaluation_value decimal(18,6) NOT NULL DEFAULT 0,
			closing_value decimal(18,6) NOT NULL DEFAULT 0,
			cost_gaps tinyint(1) NOT NULL DEFAULT 0,
			line_count int(10) unsigned NOT NULL DEFAULT 0,
			created_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY period_product_location (period,product_id,location_id),
			KEY product_period (product_id,period)
		) {$charset_collate};";
	}
}

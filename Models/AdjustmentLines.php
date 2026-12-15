<?php
/**
 * AdjustmentLines model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AdjustmentLines
 *
 * Lines of an adjustment batch.
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class AdjustmentLines extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_adjustment_lines';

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
			adjustment_id bigint(20) unsigned NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			location_id bigint(20) unsigned DEFAULT NULL,
			mode varchar(8) NOT NULL DEFAULT 'add',
			qty decimal(18,4) NOT NULL DEFAULT 0,
			qty_before decimal(18,4) DEFAULT NULL,
			qty_after decimal(18,4) DEFAULT NULL,
			result varchar(20) DEFAULT NULL,
			ledger_id bigint(20) unsigned DEFAULT NULL,
			undo_ledger_id bigint(20) unsigned DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY adjustment_result (adjustment_id,result),
			KEY product_id (product_id)
		) {$charset_collate};";
	}
}

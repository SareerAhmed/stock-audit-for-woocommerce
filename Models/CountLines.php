<?php
/**
 * CountLines model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountLines
 *
 * One line per product in a count. The unique (count_id, product_id) key stops a product being added twice.
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class CountLines extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_count_lines';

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
			count_id bigint(20) unsigned NOT NULL,
			product_id bigint(20) unsigned NOT NULL,
			section varchar(64) DEFAULT NULL,
			assigned_to bigint(20) unsigned DEFAULT NULL,
			counted_by bigint(20) unsigned DEFAULT NULL,
			expected_at_count decimal(18,4) DEFAULT NULL,
			counted_qty decimal(18,4) DEFAULT NULL,
			recount_qty decimal(18,4) DEFAULT NULL,
			recount_by bigint(20) unsigned DEFAULT NULL,
			recount_expected decimal(18,4) DEFAULT NULL,
			recount_at datetime DEFAULT NULL,
			applied_change decimal(18,4) DEFAULT NULL,
			unit_cost decimal(18,6) DEFAULT NULL,
			unit_price decimal(18,6) DEFAULT NULL,
			result varchar(20) DEFAULT NULL,
			ledger_id bigint(20) unsigned DEFAULT NULL,
			undo_ledger_id bigint(20) unsigned DEFAULT NULL,
			status varchar(32) NOT NULL DEFAULT 'pending',
			reason_id bigint(20) unsigned DEFAULT NULL,
			note text DEFAULT NULL,
			counted_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY count_product (count_id,product_id),
			KEY count_assigned (count_id,assigned_to),
			KEY count_status (count_id,status),
			KEY product_id (product_id)
		) {$charset_collate};";
	}
}

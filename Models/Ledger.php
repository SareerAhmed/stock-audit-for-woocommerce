<?php
/**
 * Ledger model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Ledger
 *
 * Append-only stock ledger: one row per stock change (SPEC 11.2). Rows are never updated or deleted; corrections are new rows pointing to the original through corrects_id.
 *
 * Stock status, manage stock and backorder changes are rows with type 'setting', no quantity change, and setting / old_value / new_value filled (DB version 2).
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class Ledger extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_ledger';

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
			product_id bigint(20) unsigned NOT NULL,
			parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			location_id bigint(20) unsigned DEFAULT NULL,
			event_id bigint(20) unsigned DEFAULT NULL,
			type varchar(32) NOT NULL,
			source varchar(64) NOT NULL DEFAULT '',
			reason_id bigint(20) unsigned DEFAULT NULL,
			qty_before decimal(18,4) NOT NULL DEFAULT 0,
			qty_change decimal(18,4) NOT NULL DEFAULT 0,
			qty_after decimal(18,4) NOT NULL DEFAULT 0,
			unit_cost decimal(18,6) DEFAULT NULL,
			unit_price decimal(18,6) DEFAULT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			order_id bigint(20) unsigned DEFAULT NULL,
			order_item_id bigint(20) unsigned DEFAULT NULL,
			ref_type varchar(32) DEFAULT NULL,
			ref_id bigint(20) unsigned DEFAULT NULL,
			corrects_id bigint(20) unsigned DEFAULT NULL,
			note text DEFAULT NULL,
			attachment_id bigint(20) unsigned DEFAULT NULL,
			is_rebuilt tinyint(1) NOT NULL DEFAULT 0,
			setting varchar(32) DEFAULT NULL,
			old_value varchar(32) DEFAULT NULL,
			new_value varchar(32) DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY product_created (product_id,created_at),
			KEY parent_created (parent_id,created_at),
			KEY created_at (created_at),
			KEY order_id (order_id),
			KEY reason_created (reason_id,created_at),
			KEY user_created (user_id,created_at),
			KEY location_created (location_id,created_at),
			KEY event_id (event_id),
			KEY type_created (type,created_at),
			KEY corrects_id (corrects_id)
		) {$charset_collate};";
	}
}

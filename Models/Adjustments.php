<?php
/**
 * Adjustments model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Adjustments
 *
 * Adjustment batches, goods received and transfers (SPEC 7.2).
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class Adjustments extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_adjustments';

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
			kind varchar(20) NOT NULL DEFAULT 'adjustment',
			status varchar(20) NOT NULL DEFAULT 'pending',
			reason_id bigint(20) unsigned DEFAULT NULL,
			note text DEFAULT NULL,
			supplier varchar(191) DEFAULT NULL,
			reference varchar(191) DEFAULT NULL,
			source varchar(64) NOT NULL DEFAULT '',
			event_id bigint(20) unsigned DEFAULT NULL,
			undo_event_id bigint(20) unsigned DEFAULT NULL,
			line_count int(10) unsigned NOT NULL DEFAULT 0,
			qty_total decimal(18,4) NOT NULL DEFAULT 0,
			value_total decimal(18,6) DEFAULT NULL,
			error text DEFAULT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			approved_by bigint(20) unsigned DEFAULT NULL,
			undone_by bigint(20) unsigned DEFAULT NULL,
			applied_at datetime DEFAULT NULL,
			undone_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_created (status,created_at)
		) {$charset_collate};";
	}
}

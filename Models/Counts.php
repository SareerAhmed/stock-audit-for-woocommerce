<?php
/**
 * Counts model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Counts
 *
 * Stock count sessions (SPEC 7.3).
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class Counts extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_counts';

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
			title varchar(191) NOT NULL DEFAULT '',
			kind varchar(16) NOT NULL DEFAULT 'full',
			scope longtext DEFAULT NULL,
			location_id bigint(20) unsigned DEFAULT NULL,
			blind tinyint(1) NOT NULL DEFAULT 0,
			status varchar(32) NOT NULL DEFAULT 'draft',
			scheduled_for datetime DEFAULT NULL,
			note text DEFAULT NULL,
			line_count int(10) unsigned NOT NULL DEFAULT 0,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			approved_by bigint(20) unsigned DEFAULT NULL,
			undone_by bigint(20) unsigned DEFAULT NULL,
			event_id bigint(20) unsigned DEFAULT NULL,
			undo_event_id bigint(20) unsigned DEFAULT NULL,
			opened_at datetime DEFAULT NULL,
			finished_at datetime DEFAULT NULL,
			applied_at datetime DEFAULT NULL,
			undone_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status (status),
			KEY scheduled_for (scheduled_for),
			KEY location_id (location_id)
		) {$charset_collate};";
	}
}

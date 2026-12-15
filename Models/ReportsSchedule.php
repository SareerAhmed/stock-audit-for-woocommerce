<?php
/**
 * ReportsSchedule model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ReportsSchedule
 *
 * Scheduled reports emailed to people or roles (SPEC 7.9).
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class ReportsSchedule extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_reports_schedule';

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
			report varchar(32) NOT NULL,
			filters longtext DEFAULT NULL,
			format varchar(8) NOT NULL DEFAULT 'csv',
			recipients longtext DEFAULT NULL,
			frequency varchar(16) NOT NULL DEFAULT 'monthly',
			next_run datetime DEFAULT NULL,
			last_run datetime DEFAULT NULL,
			last_status varchar(16) DEFAULT NULL,
			last_error text DEFAULT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY next_run (next_run)
		) {$charset_collate};";
	}
}

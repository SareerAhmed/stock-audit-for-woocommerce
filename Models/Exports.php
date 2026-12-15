<?php
/**
 * Exports model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Exports
 *
 * Background export jobs and their download files (SPEC 7.9; table approved as Q1).
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class Exports extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_exports';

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
			status varchar(16) NOT NULL DEFAULT 'queued',
			file_name varchar(191) DEFAULT NULL,
			row_count bigint(20) unsigned NOT NULL DEFAULT 0,
			error text DEFAULT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			completed_at datetime DEFAULT NULL,
			expires_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY created_by_status (created_by,status),
			KEY expires_at (expires_at)
		) {$charset_collate};";
	}
}

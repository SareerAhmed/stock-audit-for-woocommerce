<?php
/**
 * CountScans model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountScans
 *
 * Raw scan log for concurrency and audit. client_uuid (unique per count) makes a retried offline scan a no-op.
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class CountScans extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_count_scans';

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
			line_id bigint(20) unsigned DEFAULT NULL,
			code varchar(191) NOT NULL DEFAULT '',
			qty decimal(18,4) NOT NULL DEFAULT 1,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			device varchar(64) DEFAULT NULL,
			client_uuid varchar(64) DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY count_client (count_id,client_uuid),
			KEY line_id (line_id),
			KEY count_created (count_id,created_at)
		) {$charset_collate};";
	}
}

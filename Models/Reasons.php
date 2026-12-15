<?php
/**
 * Reasons model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Reasons
 *
 * Reason codes for manual stock changes (SPEC 7.2). Reasons in use are archived, never deleted.
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class Reasons extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_reasons';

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
			label varchar(191) NOT NULL,
			slug varchar(191) NOT NULL,
			direction varchar(8) NOT NULL DEFAULT 'either',
			is_shrinkage tinyint(1) NOT NULL DEFAULT 0,
			note_required tinyint(1) NOT NULL DEFAULT 0,
			photo_required tinyint(1) NOT NULL DEFAULT 0,
			sort int(11) NOT NULL DEFAULT 0,
			status varchar(20) NOT NULL DEFAULT 'active',
			PRIMARY KEY  (id),
			UNIQUE KEY slug (slug),
			KEY status_sort (status,sort)
		) {$charset_collate};";
	}
}

<?php
/**
 * Anomalies model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Anomalies
 *
 * Anomaly flags with the ledger lines that support them (SPEC 7.8).
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class Anomalies extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_anomalies';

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
			rule varchar(64) NOT NULL,
			product_id bigint(20) unsigned DEFAULT NULL,
			ledger_ids longtext DEFAULT NULL,
			details longtext DEFAULT NULL,
			severity varchar(16) NOT NULL DEFAULT 'warning',
			status varchar(16) NOT NULL DEFAULT 'open',
			reviewed_by bigint(20) unsigned DEFAULT NULL,
			review_note text DEFAULT NULL,
			reviewed_at datetime DEFAULT NULL,
			alerted_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_created (status,created_at),
			KEY rule_created (rule,created_at),
			KEY product_id (product_id),
			KEY alerted_at (alerted_at)
		) {$charset_collate};";
	}
}

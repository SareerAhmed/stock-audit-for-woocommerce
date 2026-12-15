<?php
/**
 * PriceHistory model
 *
 * @package EXT_SIA\Models
 */

namespace EXT_SIA\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PriceHistory
 *
 * Regular price, sale price, sale dates and cost changes (SPEC 7.7).
 *
 * @package EXT_SIA
 * @subpackage Models
 * @since 1.0.0
 */
class PriceHistory extends \EXT_SIA\Core\BaseModel {

	/**
	 * Table name suffix.
	 */
	const TABLE = 'ext_sia_price_history';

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
			field varchar(20) NOT NULL,
			old_value varchar(64) DEFAULT NULL,
			new_value varchar(64) DEFAULT NULL,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			source varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY product_created (product_id,created_at),
			KEY created_at (created_at)
		) {$charset_collate};";
	}
}

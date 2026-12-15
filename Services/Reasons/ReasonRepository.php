<?php
/**
 * Reason repository
 *
 * @package EXT_SIA\Services\Reasons
 */

namespace EXT_SIA\Services\Reasons;

use EXT_SIA\Models\Reasons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads and writes stock change reasons (SPEC 7.2).
 *
 * A reason has: label, slug, direction (in, out, either), is_shrinkage,
 * note_required, photo_required, sort, status (active, archived). Reasons
 * that are used by a ledger line, adjustment or count line can only be
 * archived, never deleted.
 *
 * @package EXT_SIA\Services\Reasons
 * @since 1.0.0
 */
class ReasonRepository {

	/**
	 * Allowed directions.
	 */
	const DIRECTIONS = array( 'in', 'out', 'either' );

	/**
	 * Allowed statuses.
	 */
	const STATUSES = array( 'active', 'archived' );

	/**
	 * Request cache of rows by id.
	 *
	 * @var array<int, object>|null
	 */
	private static $cache = null;

	/**
	 * The default reasons (SPEC 7.2). Labels are translated when seeded.
	 *
	 * @return array<int, array<int, int|string>>
	 */
	public static function defaults() {
		return array(
			array( 'damaged', __( 'Damaged', 'stock-audit-for-woocommerce' ), 'out', 1 ),
			array( 'lost', __( 'Lost', 'stock-audit-for-woocommerce' ), 'out', 1 ),
			array( 'theft', __( 'Theft', 'stock-audit-for-woocommerce' ), 'out', 1 ),
			array( 'count-correction', __( 'Count correction', 'stock-audit-for-woocommerce' ), 'either', 1 ),
			array( 'received', __( 'Received', 'stock-audit-for-woocommerce' ), 'in', 0 ),
			array( 'customer-return', __( 'Customer return', 'stock-audit-for-woocommerce' ), 'in', 0 ),
			array( 'supplier-return', __( 'Supplier return', 'stock-audit-for-woocommerce' ), 'out', 0 ),
			array( 'sample', __( 'Sample', 'stock-audit-for-woocommerce' ), 'out', 0 ),
			array( 'promotion-donation', __( 'Promotion or donation', 'stock-audit-for-woocommerce' ), 'out', 0 ),
			array( 'expired', __( 'Expired', 'stock-audit-for-woocommerce' ), 'out', 1 ),
			array( 'internal-use', __( 'Internal use', 'stock-audit-for-woocommerce' ), 'out', 0 ),
		);
	}

	/**
	 * Adds any default reason whose slug is missing. Safe to run again.
	 *
	 * @return int Number of reasons added.
	 */
	public static function seedDefaults() {
		$added = 0;
		foreach ( self::defaults() as $sort => $default ) {
			if ( self::findBySlug( $default[0] ) ) {
				continue;
			}
			$result = self::create(
				array(
					'slug'         => $default[0],
					'label'        => $default[1],
					'direction'    => $default[2],
					'is_shrinkage' => $default[3],
					'sort'         => ( $sort + 1 ) * 10,
				)
			);
			if ( ! is_wp_error( $result ) ) {
				++$added;
			}
		}
		return $added;
	}

	/**
	 * All reasons, ordered for display.
	 *
	 * @param string|null $status 'active', 'archived' or null for all.
	 * @return object[]
	 */
	public static function all( $status = 'active' ) {
		$rows = array_values( self::load() );
		if ( null !== $status ) {
			$rows = array_values(
				array_filter(
					$rows,
					function ( $row ) use ( $status ) {
						return $row->status === $status;
					}
				)
			);
		}
		return $rows;
	}

	/**
	 * One reason by id.
	 *
	 * @param int $id Reason id.
	 * @return object|null
	 */
	public static function find( $id ) {
		$rows = self::load();
		$id   = (int) $id;
		return isset( $rows[ $id ] ) ? $rows[ $id ] : null;
	}

	/**
	 * One reason by slug.
	 *
	 * @param string $slug Slug.
	 * @return object|null
	 */
	public static function findBySlug( $slug ) {
		$slug = sanitize_title( (string) $slug );
		foreach ( self::load() as $row ) {
			if ( $row->slug === $slug ) {
				return $row;
			}
		}
		return null;
	}

	/**
	 * A reason from an id or a slug (REST and CLI accept both).
	 *
	 * @param int|string $value Id or slug.
	 * @return object|null
	 */
	public static function resolve( $value ) {
		if ( is_numeric( $value ) ) {
			return self::find( (int) $value );
		}
		return is_string( $value ) && '' !== $value ? self::findBySlug( $value ) : null;
	}

	/**
	 * Creates a reason.
	 *
	 * @param array<string, mixed> $data label (required), slug, direction, is_shrinkage, note_required, photo_required, sort.
	 * @return int|\WP_Error New id.
	 */
	public static function create( array $data ) {
		global $wpdb;
		$row = self::clean( $data, null );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( self::findBySlug( $row['slug'] ) ) {
			return new \WP_Error( 'ext_sia_reason_exists', __( 'A reason with this name already exists.', 'stock-audit-for-woocommerce' ), array( 'status' => 409 ) );
		}
		$row['status'] = 'active';
		$ok            = $wpdb->insert( Reasons::tableName(), $row, array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table; insert() prepares the values.
		self::flush();
		if ( ! $ok ) {
			return new \WP_Error( 'ext_sia_reason_not_saved', __( 'The reason could not be saved.', 'stock-audit-for-woocommerce' ), array( 'status' => 500 ) );
		}
		$id = (int) $wpdb->insert_id;

		/**
		 * Fires after a reason is created.
		 *
		 * @since 1.0.0
		 * @param int $id Reason id.
		 */
		do_action( 'ext_sia_reason_created', $id );
		return $id;
	}

	/**
	 * Updates a reason. The slug never changes (lines and exports refer to it).
	 *
	 * @param int                  $id   Reason id.
	 * @param array<string, mixed> $data Any of: label, direction, is_shrinkage, note_required, photo_required, sort, status.
	 * @return true|\WP_Error
	 */
	public static function update( $id, array $data ) {
		global $wpdb;
		$current = self::find( $id );
		if ( ! $current ) {
			return self::notFound();
		}
		$row = self::clean( $data, $current );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		unset( $row['slug'] );
		if ( isset( $data['status'] ) ) {
			$status = sanitize_key( $data['status'] );
			if ( ! in_array( $status, self::STATUSES, true ) ) {
				return new \WP_Error( 'ext_sia_reason_invalid', __( 'Status must be active or archived.', 'stock-audit-for-woocommerce' ), array( 'status' => 400 ) );
			}
			$row['status'] = $status;
		}
		$formats = array();
		foreach ( array_keys( $row ) as $key ) {
			$formats[] = in_array( $key, array( 'is_shrinkage', 'note_required', 'photo_required', 'sort' ), true ) ? '%d' : '%s';
		}
		$wpdb->update( Reasons::tableName(), $row, array( 'id' => (int) $id ), $formats, array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
		self::flush();
		return true;
	}

	/**
	 * Archives a reason (hidden from pickers, kept on old lines).
	 *
	 * @param int $id Reason id.
	 * @return true|\WP_Error
	 */
	public static function archive( $id ) {
		return self::update( $id, array( 'status' => 'archived' ) );
	}

	/**
	 * Deletes a reason that has never been used. Used reasons must be archived.
	 *
	 * @param int $id Reason id.
	 * @return true|\WP_Error
	 */
	public static function delete( $id ) {
		global $wpdb;
		if ( ! self::find( $id ) ) {
			return self::notFound();
		}
		if ( self::isUsed( $id ) ) {
			return new \WP_Error( 'ext_sia_reason_in_use', __( 'This reason is used by stock history, so it can only be archived.', 'stock-audit-for-woocommerce' ), array( 'status' => 409 ) );
		}
		$wpdb->delete( Reasons::tableName(), array( 'id' => (int) $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; delete() prepares the values.
		self::flush();
		return true;
	}

	/**
	 * Whether any ledger line, adjustment or count line uses the reason.
	 *
	 * @param int $id Reason id.
	 * @return bool
	 */
	public static function isUsed( $id ) {
		global $wpdb;
		$tables = array( \EXT_SIA\Models\Ledger::tableName(), \EXT_SIA\Models\Adjustments::tableName(), \EXT_SIA\Models\CountLines::tableName() );
		foreach ( $tables as $table ) {
			$used = $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$table} WHERE reason_id = %d LIMIT 1", absint( $id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table names from class constants.
			if ( $used ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Row as plain array for REST, JS and CLI.
	 *
	 * @param object $row Reason row.
	 * @return array<string, mixed>
	 */
	public static function toArray( $row ) {
		return array(
			'id'             => (int) $row->id,
			'label'          => (string) $row->label,
			'slug'           => (string) $row->slug,
			'direction'      => (string) $row->direction,
			'is_shrinkage'   => (bool) $row->is_shrinkage,
			'note_required'  => (bool) $row->note_required,
			'photo_required' => (bool) $row->photo_required,
			'sort'           => (int) $row->sort,
			'status'         => (string) $row->status,
		);
	}

	/**
	 * Clears the request cache.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Loads every reason once per request.
	 *
	 * @return array<int, object>
	 */
	private static function load() {
		if ( null === self::$cache ) {
			global $wpdb;
			$table       = Reasons::tableName();
			$rows        = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY sort ASC, label ASC" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- No user input; plugin table name from a class constant. Cached per request.
			self::$cache = array();
			foreach ( (array) $rows as $row ) {
				self::$cache[ (int) $row->id ] = $row;
			}
		}
		return self::$cache;
	}

	/**
	 * Validates and normalises input.
	 *
	 * @param array<string, mixed> $data    Input.
	 * @param object|null          $current Existing row when updating.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function clean( array $data, $current ) {
		$row = array();

		if ( null === $current || array_key_exists( 'label', $data ) ) {
			$label = isset( $data['label'] ) ? trim( sanitize_text_field( (string) $data['label'] ) ) : '';
			if ( '' === $label ) {
				return new \WP_Error( 'ext_sia_reason_invalid', __( 'A reason needs a name.', 'stock-audit-for-woocommerce' ), array( 'status' => 400 ) );
			}
			$row['label'] = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 191 ) : substr( $label, 0, 191 );
		}
		if ( null === $current ) {
			$slug        = sanitize_title( ! empty( $data['slug'] ) ? (string) $data['slug'] : $row['label'] );
			$row['slug'] = substr( '' !== $slug ? $slug : 'reason-' . wp_generate_password( 6, false, false ), 0, 191 );
		}
		if ( null === $current || array_key_exists( 'direction', $data ) ) {
			$direction = isset( $data['direction'] ) ? sanitize_key( $data['direction'] ) : 'either';
			if ( ! in_array( $direction, self::DIRECTIONS, true ) ) {
				return new \WP_Error( 'ext_sia_reason_invalid', __( 'Direction must be in, out or either.', 'stock-audit-for-woocommerce' ), array( 'status' => 400 ) );
			}
			$row['direction'] = $direction;
		}
		foreach ( array( 'is_shrinkage', 'note_required', 'photo_required' ) as $flag ) {
			if ( null === $current || array_key_exists( $flag, $data ) ) {
				$row[ $flag ] = empty( $data[ $flag ] ) || 'no' === $data[ $flag ] || 'false' === $data[ $flag ] ? 0 : 1;
			}
		}
		if ( null === $current || array_key_exists( 'sort', $data ) ) {
			$row['sort'] = isset( $data['sort'] ) ? (int) $data['sort'] : 100;
		}
		return $row;
	}

	/**
	 * Not-found error.
	 *
	 * @return \WP_Error
	 */
	private static function notFound() {
		return new \WP_Error( 'ext_sia_reason_not_found', __( 'Reason not found.', 'stock-audit-for-woocommerce' ), array( 'status' => 404 ) );
	}
}

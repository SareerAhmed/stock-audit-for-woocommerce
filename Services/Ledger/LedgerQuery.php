<?php
/**
 * Ledger filters and pagination
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

use EXT_SIA\Models\Events;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\Reasons;
use EXT_SIA\Services\Reasons\ReasonRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LedgerQuery
 *
 * Reads the ledger with the SPEC 7.1 filters: product (a parent includes its
 * variations), SKU, category, source, type, reason, user, order, location,
 * event and dates. Pages use a keyset cursor on (created_at, id), so page 500
 * is as fast as page 1 on a large ledger and every filter can use one of the
 * table's (column, created_at) indexes (SPEC 13 load target).
 *
 * Filters use the same keys in the REST API, the admin page URL and saved
 * views, so a filtered view can be linked and saved as is.
 *
 * @package EXT_SIA
 * @subpackage Services\Ledger
 * @since 1.0.0
 */
class LedgerQuery {

	/**
	 * Default and largest page size.
	 */
	const PER_PAGE     = 50;
	const MAX_PER_PAGE = 200;

	/**
	 * Filter keys: key => kind. "ids" = list of positive integers, "keys" =
	 * list of short strings, "id" = one positive integer, "date" = Y-m-d in
	 * the site time zone, "text" = one string, "flag" = on when "1".
	 */
	const FILTERS = array(
		'line'        => 'ids',
		'product'     => 'ids',
		'sku'         => 'text',
		'category'    => 'ids',
		'source'      => 'keys',
		'type'        => 'keys',
		'reason'      => 'ids',
		'user'        => 'ids',
		'order'       => 'id',
		'location'    => 'ids',
		'event'       => 'id',
		'from'        => 'date',
		'to'          => 'date',
		'shrinkage'   => 'flag',
		'no_user'     => 'flag',
		'no_location' => 'flag',
		'staff'       => 'ids',
		'no_staff'    => 'flag',
	);

	/**
	 * Undo line types: they reverse an earlier line.
	 */
	const UNDO_TYPES = array( 'count_undo', 'adjustment_undo' );

	/**
	 * Cleans raw filters (from a URL, REST request or saved view). Unknown
	 * keys and empty values are dropped. Lists may be arrays or
	 * comma-separated strings.
	 *
	 * @param array<string, mixed> $raw Raw filters.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $raw ) {
		$clean = array();
		foreach ( self::FILTERS as $key => $kind ) {
			if ( ! isset( $raw[ $key ] ) || '' === $raw[ $key ] || array() === $raw[ $key ] ) {
				continue;
			}
			$value = $raw[ $key ];
			switch ( $kind ) {
				case 'ids':
					$list = is_array( $value ) ? $value : explode( ',', (string) $value );
					$list = array_values( array_unique( array_filter( array_map( 'absint', $list ) ) ) );
					if ( $list ) {
						$clean[ $key ] = array_slice( $list, 0, 'line' === $key ? 500 : 100 );
					}
					break;
				case 'keys':
					$list = is_array( $value ) ? $value : explode( ',', (string) $value );
					$list = array_values( array_unique( array_filter( array_map( array( __CLASS__, 'cleanKey' ), $list ) ) ) );
					if ( $list ) {
						$clean[ $key ] = array_slice( $list, 0, 50 );
					}
					break;
				case 'id':
					$id = absint( is_array( $value ) ? reset( $value ) : $value );
					if ( $id ) {
						$clean[ $key ] = $id;
					}
					break;
				case 'flag':
					if ( in_array( $value, array( 1, '1', true, 'true' ), true ) ) {
						$clean[ $key ] = 1;
					}
					break;
				case 'date':
					$date = sanitize_text_field( (string) $value );
					if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) && wp_checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ), $date ) ) {
						$clean[ $key ] = $date;
					}
					break;
				default:
					$text = substr( sanitize_text_field( (string) $value ), 0, 100 );
					if ( '' !== $text ) {
						$clean[ $key ] = $text;
					}
			}
		}
		return $clean;
	}

	/**
	 * One page of ledger lines, newest first.
	 *
	 * @param array<string, mixed> $filters  Filters (sanitised here).
	 * @param int                  $per_page Lines per page (1–200).
	 * @param string               $cursor   Cursor from the previous page's next_cursor, or ''.
	 * @return array<string, mixed> lines (object[]), next_cursor (string|null).
	 */
	public static function page( array $filters, $per_page = self::PER_PAGE, $cursor = '' ) {
		global $wpdb;

		$per_page = min( self::MAX_PER_PAGE, max( 1, (int) $per_page ) );
		$where    = self::where( self::sanitize( $filters ) );
		if ( null === $where ) {
			return array(
				'lines'       => array(),
				'next_cursor' => null,
			);
		}
		list( $sql_where, $params ) = $where;

		$after = self::decodeCursor( $cursor );
		if ( $after ) {
			$sql_where .= ' AND ( created_at < %s OR ( created_at = %s AND id < %d ) )';
			array_push( $params, $after[0], $after[0], $after[1] );
		}

		$table    = Ledger::tableName();
		$params[] = $per_page + 1;
		$sql      = "SELECT * FROM {$table} WHERE {$sql_where} ORDER BY created_at DESC, id DESC LIMIT %d";
		$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; the WHERE is built from placeholders only and prepared here.

		$next = null;
		if ( count( $rows ) > $per_page ) {
			array_pop( $rows );
			$last = end( $rows );
			$next = self::encodeCursor( $last->created_at, (int) $last->id );
		}

		return array(
			'lines'       => $rows,
			'next_cursor' => $next,
		);
	}

	/**
	 * Number of lines and the sum of quantity changes for the filters.
	 * Kept separate from page() so the list does not pay for it.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * Values: each line's change × its stored cost (price when it has no
	 * cost, counted in cost_gaps) and × its stored price, rounded per line
	 * to 4 decimals as the reports do, so a report figure and the ledger
	 * view behind it add up the same way.
	 *
	 * @return array<string, mixed> count (int), qty_change (float), value (float), retail (float), cost_gaps (int).
	 */
	public static function totals( array $filters ) {
		global $wpdb;

		$empty = array(
			'count'      => 0,
			'qty_change' => 0.0,
			'value'      => 0.0,
			'retail'     => 0.0,
			'cost_gaps'  => 0,
		);
		$where = self::where( self::sanitize( $filters ) );
		if ( null === $where ) {
			return $empty;
		}
		list( $sql_where, $params ) = $where;

		$table = Ledger::tableName();
		$sql   = "SELECT COUNT(*) AS c, COALESCE( SUM( qty_change ), 0 ) AS q, COALESCE( SUM( ROUND( qty_change * COALESCE( unit_cost, unit_price, 0 ), 4 ) ), 0 ) AS v, COALESCE( SUM( ROUND( qty_change * COALESCE( unit_price, 0 ), 4 ) ), 0 ) AS r, COALESCE( SUM( unit_cost IS NULL AND qty_change <> 0 ), 0 ) AS g FROM {$table} WHERE {$sql_where}";
		$row   = $params
			? $wpdb->get_row( $wpdb->prepare( $sql, $params ) ) // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; placeholders only.
			: $wpdb->get_row( $sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- No user values in the query.

		if ( ! $row ) {
			return $empty;
		}
		return array(
			'count'      => (int) $row->c,
			'qty_change' => (float) $row->q,
			'value'      => round( (float) $row->v, 4 ),
			'retail'     => round( (float) $row->r, 4 ),
			'cost_gaps'  => (int) $row->g,
		);
	}

	/**
	 * Lines as API arrays, with product, user, reason and order details
	 * loaded in a few batched queries.
	 *
	 * @param object[] $rows Ledger rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function present( array $rows ) {
		if ( ! $rows ) {
			return array();
		}

		$product_ids = array();
		$user_ids    = array();
		$event_ids   = array();
		foreach ( $rows as $row ) {
			$product_ids[] = (int) $row->product_id;
			if ( (int) $row->parent_id ) {
				$product_ids[] = (int) $row->parent_id;
			}
			if ( (int) $row->user_id ) {
				$user_ids[] = (int) $row->user_id;
			}
			if ( $row->event_id ) {
				$event_ids[] = (int) $row->event_id;
			}
		}
		$product_ids = array_values( array_unique( $product_ids ) );
		_prime_post_caches( $product_ids, false, true );

		$users = array();
		if ( $user_ids ) {
			foreach ( get_users(
				array(
					'include' => array_values( array_unique( $user_ids ) ),
					'fields'  => array( 'ID', 'display_name' ),
				)
			) as $user ) {
				$users[ (int) $user->ID ] = $user->display_name;
			}
		}

		$events = self::eventSizes( array_values( array_unique( $event_ids ) ) );

		$out = array();
		foreach ( $rows as $row ) {
			$out[] = self::presentRow( $row, $users, $events );
		}
		return $out;
	}

	/**
	 * Builds the WHERE clause. Returns null when a filter can match nothing
	 * (unknown SKU, empty category).
	 *
	 * @param array<string, mixed> $f Sanitised filters.
	 * @return array<int, array<int|string, mixed>|string>|null array( sql, params ).
	 */
	public static function where( array $f ) {
		$sql    = array( '1=1' );
		$params = array();

		$products = isset( $f['product'] ) ? $f['product'] : array();
		if ( isset( $f['sku'] ) ) {
			$id = wc_get_product_id_by_sku( $f['sku'] );
			if ( ! $id ) {
				return null;
			}
			$products = $products ? array_values( array_intersect( $products, array( (int) $id ) ) ) : array( (int) $id );
			if ( ! $products ) {
				return null;
			}
		}
		if ( $products ) {
			// A parent id also matches its variations' lines.
			$in     = self::placeholders( $products, '%d' );
			$sql[]  = "( product_id IN ({$in}) OR parent_id IN ({$in}) )";
			$params = array_merge( $params, $products, $products );
		}

		if ( isset( $f['category'] ) ) {
			$ids = self::productsInCategories( $f['category'] );
			if ( ! $ids ) {
				return null;
			}
			$in     = self::placeholders( $ids, '%d' );
			$sql[]  = "( product_id IN ({$in}) OR parent_id IN ({$in}) )";
			$params = array_merge( $params, $ids, $ids );
		}

		if ( isset( $f['line'] ) ) {
			$sql[]  = 'id IN (' . self::placeholders( $f['line'], '%d' ) . ')';
			$params = array_merge( $params, $f['line'] );
		}
		if ( isset( $f['reason'] ) ) {
			$sql[] = self::reasonInSql( $f['reason'] );
		}
		if ( isset( $f['shrinkage'] ) ) {
			$sql[] = self::shrinkageSql();
		}
		if ( isset( $f['no_user'] ) ) {
			$sql[] = 'user_id = 0';
		}
		if ( isset( $f['no_location'] ) ) {
			$sql[] = 'location_id IS NULL';
		}
		if ( isset( $f['staff'] ) ) {
			$sql[]  = self::staffSql() . ' IN (' . self::placeholders( $f['staff'], '%d' ) . ')';
			$params = array_merge( $params, $f['staff'] );
		}
		if ( isset( $f['no_staff'] ) ) {
			$sql[] = self::staffSql() . ' = 0';
		}

		foreach ( array(
			'source'   => array( 'source', '%s' ),
			'type'     => array( 'type', '%s' ),
			'user'     => array( 'user_id', '%d' ),
			'location' => array( 'location_id', '%d' ),
		) as $key => $column ) {
			if ( isset( $f[ $key ] ) ) {
				$sql[]  = $column[0] . ' IN (' . self::placeholders( $f[ $key ], $column[1] ) . ')';
				$params = array_merge( $params, $f[ $key ] );
			}
		}

		if ( isset( $f['order'] ) ) {
			$sql[]    = 'order_id = %d';
			$params[] = $f['order'];
		}
		if ( isset( $f['event'] ) ) {
			$sql[]    = 'event_id = %d';
			$params[] = $f['event'];
		}
		if ( isset( $f['from'] ) ) {
			$sql[]    = 'created_at >= %s';
			$params[] = get_gmt_from_date( $f['from'] . ' 00:00:00' );
		}
		if ( isset( $f['to'] ) ) {
			$sql[]    = 'created_at <= %s';
			$params[] = get_gmt_from_date( $f['to'] . ' 23:59:59' );
		}

		return array( implode( ' AND ', $sql ), $params );
	}

	/**
	 * A line's reason as it stands: the reason of its latest zero-quantity
	 * correction (a wrong reason put right, SPEC 7.1), else its own.
	 * Corrected lines are few, so they are read first (correctedReasons())
	 * and named in the expression; every other line reads its own column.
	 * Unqualified columns refer to the ledger table of the outer query.
	 *
	 * @return string SQL expression (integers only).
	 */
	public static function reasonSql() {
		$table     = Ledger::tableName();
		$corrected = self::correctedReasons();
		if ( ! $corrected ) {
			return "{$table}.reason_id";
		}
		$case = '';
		foreach ( $corrected as $line_id => $reason_id ) {
			$case .= ' WHEN ' . (int) $line_id . ' THEN ' . (int) $reason_id;
		}
		return "CASE WHEN {$table}.id IN (" . implode( ',', array_keys( $corrected ) ) . ") THEN CASE {$table}.id{$case} END ELSE {$table}.reason_id END";
	}

	/**
	 * Lines whose reason as it stands (see reasonSql()) is one of some
	 * reasons, as a condition that can use the ledger's reason index: the
	 * line's own reason, except on corrected lines, which go by their
	 * correction.
	 *
	 * @param int[] $reason_ids Reason ids.
	 * @return string SQL condition (integers only).
	 */
	public static function reasonInSql( array $reason_ids ) {
		$reason_ids = array_values( array_unique( array_map( 'intval', $reason_ids ) ) );
		$keep       = array();
		$drop       = array();
		foreach ( self::correctedReasons() as $line_id => $reason_id ) {
			if ( in_array( $reason_id, $reason_ids, true ) ) {
				$keep[] = $line_id;
			} else {
				$drop[] = $line_id;
			}
		}
		$own = $reason_ids ? 'reason_id IN (' . implode( ',', $reason_ids ) . ')' : '1=0';
		if ( $drop ) {
			$own .= ' AND id NOT IN (' . implode( ',', $drop ) . ')';
		}
		return $keep ? "( ( {$own} ) OR id IN (" . implode( ',', $keep ) . ') )' : "( {$own} )";
	}

	/**
	 * Corrected lines and the reason they now have: the latest zero-quantity
	 * correction with a reason (SPEC 7.1). Read on the `corrects_id` index.
	 *
	 * @return array<int, int> line id => reason id.
	 */
	public static function correctedReasons() {
		global $wpdb;
		$table = Ledger::tableName();
		$rows  = $wpdb->get_results( "SELECT corrects_id, reason_id FROM {$table} WHERE corrects_id IS NOT NULL AND qty_change = 0 AND reason_id IS NOT NULL ORDER BY id" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; no user values. Not cached: a correction must show at once.
		$out   = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->corrects_id ] = (int) $row->reason_id;
		}
		return $out;
	}

	/**
	 * The staff member a line counts for: its user, except on an undo line,
	 * which counts for the user of the line it reverses. So a staff member's
	 * shrinkage that was undone nets to 0 for them, and the person who undid
	 * it gets no negative figure.
	 *
	 * @return string SQL expression (no user values).
	 */
	public static function staffSql() {
		$table = Ledger::tableName();
		$undo  = "'" . implode( "','", self::UNDO_TYPES ) . "'";
		return "CASE WHEN {$table}.type IN ({$undo}) AND {$table}.corrects_id IS NOT NULL THEN COALESCE( ( SELECT o.user_id FROM {$table} o WHERE o.id = {$table}.corrects_id ), {$table}.user_id ) ELSE {$table}.user_id END";
	}

	/**
	 * Shrinkage lines (SPEC 7.5): lines whose reason (as it stands) counts
	 * as shrinkage and that took stock away, count corrections included,
	 * plus the undo lines that gave such stock back. An undo that takes
	 * stock away reverses a line that added stock, which was never counted,
	 * so it is left out too.
	 *
	 * @return string SQL condition.
	 */
	public static function shrinkageSql() {
		global $wpdb;
		$reasons = Reasons::tableName();
		$undo    = "'" . implode( "','", self::UNDO_TYPES ) . "'";
		$ids     = array_map( 'intval', $wpdb->get_col( "SELECT id FROM {$reasons} WHERE is_shrinkage = 1" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; no user values. Archived reasons included: past lines keep them.
		return self::reasonInSql( $ids ) . " AND ( ( type NOT IN ({$undo}) AND qty_change < 0 ) OR ( type IN ({$undo}) AND qty_change > 0 ) )";
	}

	/**
	 * Cursor for the line after which the next page starts.
	 *
	 * @param string $created_at UTC datetime.
	 * @param int    $id         Line id.
	 * @return string
	 */
	public static function encodeCursor( $created_at, $id ) {
		return rtrim( strtr( base64_encode( $created_at . '|' . (int) $id ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe page cursor, not obfuscation.
	}

	/**
	 * Decodes a cursor; null when missing or malformed.
	 *
	 * @param string $cursor Cursor.
	 * @return array<int, int|string>|null array( created_at, id ).
	 */
	public static function decodeCursor( $cursor ) {
		if ( ! is_string( $cursor ) || '' === $cursor ) {
			return null;
		}
		$raw = base64_decode( strtr( $cursor, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- URL-safe page cursor.
		if ( false === $raw || ! preg_match( '/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\|(\d+)$/', $raw, $m ) ) {
			return null;
		}
		return array( $m[1], (int) $m[2] );
	}

	/**
	 * Distinct values for the filter pickers (sources, types, users), cached
	 * for an hour once the ledger has lines.
	 *
	 * @return array<string, mixed> sources (string[]), types (string[]), users (array[] id, name).
	 */
	public static function filterOptions() {
		$cached = get_transient( 'ext_sia_ledger_filter_options' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		$table   = Ledger::tableName();
		$sources = $wpdb->get_col( "SELECT DISTINCT source FROM {$table} ORDER BY source LIMIT 500" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table, no user values; cached in a transient.
		$types   = $wpdb->get_col( "SELECT DISTINCT type FROM {$table} ORDER BY type" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same.
		$plugins = $wpdb->get_col( "SELECT DISTINCT source FROM {$table} WHERE type = 'plugin' LIMIT 500" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same.
		$uids    = $wpdb->get_col( "SELECT DISTINCT user_id FROM {$table} WHERE user_id > 0 LIMIT 500" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Same.

		$users = array();
		if ( $uids ) {
			foreach ( get_users(
				array(
					'include' => array_map( 'intval', $uids ),
					'fields'  => array( 'ID', 'display_name' ),
					'orderby' => 'display_name',
				)
			) as $user ) {
				$users[] = array(
					'id'   => (int) $user->ID,
					'name' => $user->display_name,
				);
			}
		}

		$options = array(
			'sources'       => array_values(
				array_filter(
					array_map( 'strval', $sources ),
					static function ( $source ) {
						return '' !== $source;
					}
				)
			),
			'types'         => array_values( array_map( 'strval', $types ) ),
			// Source => label, shown in the source filter: plugin names (SPEC 7.1)
			// and the labels of this plugin's source keys.
			'source_labels' => array(),
			'users'         => $users,
			'locations'     => \EXT_SIA\Services\Adjustments\StockChanger::locations(),
		);
		foreach ( $options['sources'] as $source ) {
			$options['source_labels'][ $source ] = Labels::source( $source );
		}
		foreach ( array_map( 'strval', $plugins ) as $plugin ) {
			$options['source_labels'][ $plugin ] = PluginResolver::sourceLabel( 'plugin', $plugin );
		}
		if ( $options['sources'] ) {
			set_transient( 'ext_sia_ledger_filter_options', $options, HOUR_IN_SECONDS );
		}
		return $options;
	}

	/**
	 * Clears the cached filter options.
	 *
	 * @return void
	 */
	public static function flushOptions() {
		delete_transient( 'ext_sia_ledger_filter_options' );
	}

	/**
	 * One line as an API array.
	 *
	 * @param object            $row    Row.
	 * @param array<int, mixed> $users  user id => display name.
	 * @param array<int, int>   $events event id => line count.
	 * @return array<string, mixed>
	 */
	private static function presentRow( $row, array $users, array $events ) {
		$product_id = (int) $row->product_id;
		$product    = wc_get_product( $product_id );
		$reason     = $row->reason_id ? ReasonRepository::find( (int) $row->reason_id ) : null;
		$order_url  = '';
		if ( $row->order_id ) {
			$order     = wc_get_order( (int) $row->order_id );
			$order_url = $order ? $order->get_edit_order_url() : '';
		}

		return array(
			'id'            => (int) $row->id,
			'product_id'    => $product_id,
			'parent_id'     => (int) $row->parent_id,
			'product_name'  => $product ? wp_strip_all_tags( $product->get_formatted_name() ) : sprintf( /* translators: %d: product id */ __( 'Deleted product #%d', 'stock-audit-for-woocommerce' ), $product_id ),
			'sku'           => $product ? (string) $product->get_sku( 'edit' ) : '',
			'edit_url'      => $product ? (string) get_edit_post_link( $product->get_parent_id() ? $product->get_parent_id() : $product_id, 'raw' ) : '',
			'type'          => (string) $row->type,
			'source'        => (string) $row->source,
			'source_label'  => PluginResolver::sourceLabel( (string) $row->type, (string) $row->source ),
			'reason_id'     => $row->reason_id ? (int) $row->reason_id : null,
			'reason'        => $reason ? (string) $reason->label : '',
			'qty_before'    => (float) $row->qty_before,
			'qty_change'    => (float) $row->qty_change,
			'qty_after'     => (float) $row->qty_after,
			'unit_cost'     => null === $row->unit_cost ? null : (float) $row->unit_cost,
			'unit_price'    => null === $row->unit_price ? null : (float) $row->unit_price,
			'user_id'       => (int) $row->user_id,
			'user'          => isset( $users[ (int) $row->user_id ] ) ? $users[ (int) $row->user_id ] : '',
			'order_id'      => $row->order_id ? (int) $row->order_id : null,
			'order_url'     => $order_url,
			'event_id'      => $row->event_id ? (int) $row->event_id : null,
			'event_lines'   => $row->event_id && isset( $events[ (int) $row->event_id ] ) ? (int) $events[ (int) $row->event_id ] : 0,
			'ref_type'      => null === $row->ref_type ? null : (string) $row->ref_type,
			'ref_id'        => $row->ref_id ? (int) $row->ref_id : null,
			'corrects_id'   => $row->corrects_id ? (int) $row->corrects_id : null,
			'location_id'   => $row->location_id ? (int) $row->location_id : null,
			'location'      => $row->location_id ? \EXT_SIA\Services\Reports\VarianceReport::locationLabel( (int) $row->location_id ) : '',
			'note'          => null === $row->note ? '' : (string) $row->note,
			'attachment_id' => $row->attachment_id ? (int) $row->attachment_id : null,
			'photo_url'     => $row->attachment_id ? (string) wp_get_attachment_image_url( (int) $row->attachment_id, 'thumbnail' ) : '',
			'is_rebuilt'    => (bool) $row->is_rebuilt,
			'setting'       => null === $row->setting ? null : (string) $row->setting,
			'old_value'     => null === $row->old_value ? null : (string) $row->old_value,
			'new_value'     => null === $row->new_value ? null : (string) $row->new_value,
			'created_at'    => mysql_to_rfc3339( $row->created_at ),
		);
	}

	/**
	 * Line counts of events.
	 *
	 * @param int[] $ids Event ids.
	 * @return array<int, int> id => line_count.
	 */
	private static function eventSizes( array $ids ) {
		global $wpdb;
		if ( ! $ids ) {
			return array();
		}
		$table = Events::tableName();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT id, line_count FROM {$table} WHERE id IN (" . self::placeholders( $ids, '%d' ) . ')', $ids ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin table; one %d placeholder built per id.
		$out   = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->id ] = (int) $row->line_count;
		}
		return $out;
	}

	/**
	 * Product ids (products only, not variations) in categories, children
	 * included. Variations are matched through parent_id.
	 *
	 * @param int[] $term_ids product_cat term ids.
	 * @return int[]
	 */
	private static function productsInCategories( array $term_ids ) {
		$all = array();
		foreach ( $term_ids as $term_id ) {
			$all[]    = (int) $term_id;
			$children = get_term_children( (int) $term_id, 'product_cat' );
			if ( is_array( $children ) ) {
				$all = array_merge( $all, array_map( 'intval', $children ) );
			}
		}
		$ids = get_objects_in_term( array_values( array_unique( $all ) ), 'product_cat' );
		return is_array( $ids ) ? array_values( array_unique( array_map( 'intval', $ids ) ) ) : array();
	}

	/**
	 * Comma-separated placeholders.
	 *
	 * @param array<int|string, mixed> $values Values.
	 * @param string                   $format %d or %s.
	 * @return string
	 */
	private static function placeholders( array $values, $format ) {
		return implode( ',', array_fill( 0, count( $values ), $format ) );
	}

	/**
	 * Cleans a source/type value (sources hold plugin names, API key names
	 * and file names, so only control characters and tags are removed).
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function cleanKey( $value ) {
		return substr( sanitize_text_field( (string) $value ), 0, 64 );
	}
}

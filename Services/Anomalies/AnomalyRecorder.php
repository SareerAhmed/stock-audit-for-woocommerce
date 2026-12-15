<?php
/**
 * Anomaly flags: storage and review
 *
 * @package EXT_SIA\Services\Anomalies
 */

namespace EXT_SIA\Services\Anomalies;

use EXT_SIA\Models\Anomalies;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AnomalyRecorder
 *
 * Writes, reads and reviews flags in `ext_sia_anomalies` (SPEC 7.8). A flag
 * names its rule, the product (when there is one), the ledger lines that
 * support it and a few details for the message; it stays open until
 * someone marks it reviewed with a note.
 *
 * @package EXT_SIA
 * @subpackage Services\Anomalies
 * @since 1.0.0
 */
class AnomalyRecorder {

	/**
	 * Statuses.
	 */
	const STATUSES = array( 'open', 'reviewed' );

	/**
	 * Records a flag.
	 *
	 * @param string               $rule       Rule id.
	 * @param int|null             $product_id Product.
	 * @param int[]                $ledger_ids Evidence lines.
	 * @param string               $severity   info, warning or critical.
	 * @param array<string, mixed> $details    Details for the message (key = dedupe key).
	 * @return int Flag id (0 when not written).
	 */
	public static function record( $rule, $product_id, array $ledger_ids, $severity = 'warning', array $details = array() ) {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $ledger_ids ) ) ) );
		$row = array(
			'rule'       => sanitize_key( $rule ),
			'product_id' => $product_id ? absint( $product_id ) : null,
			'ledger_ids' => implode( ',', array_slice( $ids, 0, 500 ) ),
			'details'    => wp_json_encode( $details ),
			'severity'   => in_array( $severity, array( 'info', 'warning', 'critical' ), true ) ? $severity : 'warning',
			'status'     => 'open',
			'created_at' => current_time( 'mysql', true ),
		);
		$ok  = $wpdb->insert( Anomalies::tableName(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table; insert() prepares the values.
		if ( ! $ok ) {
			return 0;
		}
		$id = (int) $wpdb->insert_id;

		/**
		 * Fires after an anomaly is flagged.
		 *
		 * @since 1.0.0
		 * @param int    $id  Flag id.
		 * @param object $row Flag.
		 */
		do_action( 'ext_sia_anomaly_flagged', $id, self::find( $id ) );
		return $id;
	}

	/**
	 * Whether an open flag for this rule and product (and dedupe key)
	 * exists, optionally since a moment.
	 *
	 * @param string      $rule       Rule.
	 * @param int|null    $product_id Product.
	 * @param string      $key        Dedupe key ('' = any).
	 * @param string|null $since      UTC moment.
	 * @return bool
	 */
	public static function exists( $rule, $product_id, $key = '', $since = null ) {
		global $wpdb;
		$table  = Anomalies::tableName();
		$sql    = "SELECT id FROM {$table} WHERE rule = %s AND status = 'open'";
		$params = array( $rule );
		if ( $product_id ) {
			$sql     .= ' AND product_id = %d';
			$params[] = (int) $product_id;
		}
		if ( '' !== $key ) {
			$sql     .= ' AND details LIKE %s';
			$params[] = '%' . $wpdb->esc_like( '"key":' . wp_json_encode( (string) $key ) ) . '%';
		}
		if ( $since ) {
			$sql     .= ' AND created_at >= %s';
			$params[] = $since;
		}
		return (bool) $wpdb->get_var( $wpdb->prepare( $sql . ' LIMIT 1', $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Plugin table; placeholders are in $sql.
	}

	/**
	 * One flag.
	 *
	 * @param int $id Flag id.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Anomalies::tableName();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
	}

	/**
	 * A page of flags, newest first.
	 *
	 * @param array<string, mixed> $filters  status ('open', 'reviewed', ''), rule, product.
	 * @param int                  $page     Page.
	 * @param int                  $per_page Per page.
	 * @return array<string, mixed> items (object[]), total.
	 */
	public static function page( array $filters, $page = 1, $per_page = 50 ) {
		global $wpdb;
		$table  = Anomalies::tableName();
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $filters['status'] ) && in_array( $filters['status'], self::STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$params[] = $filters['status'];
		}
		if ( ! empty( $filters['rule'] ) ) {
			$where[]  = 'rule = %s';
			$params[] = sanitize_key( $filters['rule'] );
		}
		if ( ! empty( $filters['product'] ) ) {
			$where[]  = 'product_id = %d';
			$params[] = absint( $filters['product'] );
		}
		$sql_where = implode( ' AND ', $where );
		$count_sql = "SELECT COUNT(*) FROM {$table} WHERE {$sql_where}";
		$total     = (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $count_sql, $params ) ) : $wpdb->get_var( $count_sql ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; placeholders only.
		$list_sql  = "SELECT * FROM {$table} WHERE {$sql_where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d";
		$items     = $wpdb->get_results( $wpdb->prepare( $list_sql, array_merge( $params, array( (int) $per_page, ( max( 1, (int) $page ) - 1 ) * (int) $per_page ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; placeholders only.
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Open flags per rule.
	 *
	 * @return array<string, mixed> rule => count.
	 */
	public static function openCounts() {
		global $wpdb;
		$table = Anomalies::tableName();
		$rows  = $wpdb->get_results( "SELECT rule, COUNT(*) AS n FROM {$table} WHERE status = 'open' GROUP BY rule" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table, no user values.
		$out   = array();
		foreach ( $rows as $row ) {
			$out[ $row->rule ] = (int) $row->n;
		}
		return $out;
	}

	/**
	 * Marks a flag reviewed.
	 *
	 * @param int    $id      Flag.
	 * @param int    $user_id Reviewer.
	 * @param string $note    Note.
	 * @return object|\WP_Error Updated flag.
	 */
	public static function review( $id, $user_id, $note ) {
		global $wpdb;
		$row = self::find( $id );
		if ( ! $row ) {
			return new \WP_Error( 'ext_sia_anomaly_not_found', __( 'Flag not found.', 'stock-audit-for-woocommerce' ), array( 'status' => 404 ) );
		}
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
			Anomalies::tableName(),
			array(
				'status'      => 'reviewed',
				'reviewed_by' => (int) $user_id,
				'review_note' => sanitize_textarea_field( (string) $note ),
				'reviewed_at' => current_time( 'mysql', true ),
			),
			array( 'id' => (int) $id )
		);
		return self::find( $id );
	}

	/**
	 * Flags not yet sent as an alert, oldest first.
	 *
	 * @param int $limit Most.
	 * @return object[]
	 */
	public static function unsent( $limit = 200 ) {
		global $wpdb;
		$table = Anomalies::tableName();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE alerted_at IS NULL ORDER BY id ASC LIMIT %d", $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
	}

	/**
	 * Marks flags as sent.
	 *
	 * @param int[] $ids Flag ids.
	 * @return void
	 */
	public static function markSent( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return;
		}
		$table = Anomalies::tableName();
		$in    = implode( ',', $ids );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET alerted_at = %s WHERE id IN ({$in})", current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; ids are integers.
	}

	/**
	 * Evidence line ids of a flag.
	 *
	 * @param object $row Flag.
	 * @return int[]
	 */
	public static function ledgerIds( $row ) {
		return array_values( array_filter( array_map( 'intval', explode( ',', (string) $row->ledger_ids ) ) ) );
	}

	/**
	 * Details of a flag.
	 *
	 * @param object $row Flag.
	 * @return array<string, mixed>
	 */
	public static function details( $row ) {
		$details = json_decode( (string) $row->details, true );
		return is_array( $details ) ? $details : array();
	}
}

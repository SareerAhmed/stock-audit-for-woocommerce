<?php
/**
 * Variance report
 *
 * @package EXT_SIA\Services\Reports
 */

namespace EXT_SIA\Services\Reports;

use EXT_SIA\Models\CountLines;
use EXT_SIA\Models\Counts;
use EXT_SIA\Services\Reasons\ReasonRepository;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VarianceReport
 *
 * Expected against counted stock for every accepted line of applied counts
 * (SPEC 7.4): differences in units, at cost and at retail; totals by
 * category, location, counter, reason and count; accuracy; products that
 * are often wrong; one product's count history.
 *
 * Every figure comes from the same SQL expressions, and money is rounded per
 * line (4 decimals) before it is summed, so the totals always equal the sum
 * of the exported lines.
 *
 * Values: the unit cost and selling price kept on the line when the count
 * was applied. A line without a cost is valued at its selling price and
 * counted in `cost_gaps` (SPEC 7.6).
 *
 * @package EXT_SIA
 * @subpackage Services\Reports
 * @since 1.0.0
 */
class VarianceReport {

	/**
	 * Expected quantity: the recount's when there was one.
	 */
	const EXPECTED = '( CASE WHEN l.recount_qty IS NOT NULL THEN l.recount_expected ELSE l.expected_at_count END )';

	/**
	 * Counted quantity.
	 */
	const COUNTED = 'COALESCE( l.recount_qty, l.counted_qty )';

	/**
	 * Difference (counted − expected).
	 */
	const DIFF = '( COALESCE( l.recount_qty, l.counted_qty ) - ( CASE WHEN l.recount_qty IS NOT NULL THEN l.recount_expected ELSE l.expected_at_count END ) )';

	/**
	 * The person whose count was used.
	 */
	const COUNTER = '( CASE WHEN l.recount_qty IS NOT NULL THEN l.recount_by ELSE l.counted_by END )';

	/**
	 * Value per unit: cost, else selling price.
	 */
	const VALUE = 'COALESCE( l.unit_cost, l.unit_price, 0 )';

	/**
	 * Product whose categories apply (a variation uses its parent's).
	 */
	const OWNER = "( CASE WHEN p.post_type = 'product_variation' THEN p.post_parent ELSE l.product_id END )";

	/**
	 * Groupings.
	 */
	const GROUPS = array( 'category', 'location', 'counter', 'reason', 'count' );

	/**
	 * Line orders.
	 */
	const ORDERS = array( 'value', 'units', 'date', 'product' );

	/**
	 * Clean filters from request input.
	 *
	 * @param array<string, mixed> $input after, before (UTC 'Y-m-d H:i:s'), count (int|int[]), category, location ('' | 'none' | id), counter, reason, product, differences (bool), statuses.
	 * @return array<string, mixed>
	 */
	public static function filters( array $input ) {
		$ids = isset( $input['count'] ) ? $input['count'] : array();
		$ids = is_array( $ids ) ? $ids : explode( ',', (string) $ids );

		$location = isset( $input['location'] ) ? (string) $input['location'] : '';
		if ( 'none' !== $location ) {
			$location = absint( $location ) ? (string) absint( $location ) : '';
		}

		$statuses = isset( $input['statuses'] ) ? array_values( array_intersect( (array) $input['statuses'], array( 'applied', 'undone' ) ) ) : array();

		return array(
			'after'       => self::date( isset( $input['after'] ) ? $input['after'] : '' ),
			'before'      => self::date( isset( $input['before'] ) ? $input['before'] : '' ),
			'count'       => array_values( array_filter( array_map( 'absint', $ids ) ) ),
			'category'    => isset( $input['category'] ) ? absint( $input['category'] ) : 0,
			'location'    => $location,
			'counter'     => isset( $input['counter'] ) ? absint( $input['counter'] ) : 0,
			'reason'      => isset( $input['reason'] ) ? absint( $input['reason'] ) : 0,
			'product'     => isset( $input['product'] ) ? absint( $input['product'] ) : 0,
			'differences' => ! empty( $input['differences'] ),
			'statuses'    => $statuses ? $statuses : array( 'applied' ),
		);
	}

	/**
	 * Totals of the filtered lines, with accuracy.
	 *
	 * @param array<string, mixed> $filters Filters from filters().
	 * @return array<string, mixed>
	 */
	public static function totals( array $filters ) {
		global $wpdb;
		list( $from, $where, $params ) = self::base( $filters );
		$sql                           = 'SELECT ' . self::aggregates() . " {$from} WHERE {$where}";
		$row                           = $wpdb->get_row( $params ? $wpdb->prepare( $sql, $params ) : $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin tables; every value is a placeholder.
		return self::figures( $row ? $row : array() );
	}

	/**
	 * Totals per category, location, counter, reason or count, largest
	 * value difference first. A product in two categories is in both rows.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @param string               $by      One of GROUPS.
	 * @param int                  $limit   Rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function groups( array $filters, $by, $limit = 200 ) {
		global $wpdb;
		if ( ! in_array( $by, self::GROUPS, true ) ) {
			return array();
		}
		list( $from, $where, $params ) = self::base( $filters );
		switch ( $by ) {
			case 'category':
				$key   = 'tt.term_id';
				$from .= " INNER JOIN {$wpdb->term_relationships} gtr ON gtr.object_id = " . self::OWNER . " INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = gtr.term_taxonomy_id AND tt.taxonomy = 'product_cat'";
				break;
			case 'location':
				$key = 'c.location_id';
				break;
			case 'counter':
				$key = self::COUNTER;
				break;
			case 'reason':
				$key = 'l.reason_id';
				break;
			default:
				$key = 'c.id';
		}
		$params[] = max( 1, min( 1000, (int) $limit ) );
		$sql      = "SELECT {$key} AS group_key, " . self::aggregates() . " {$from} WHERE {$where} GROUP BY {$key} ORDER BY cost_abs DESC, line_count DESC LIMIT %d";
		$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin tables; every value is a placeholder.
		$out      = array();
		foreach ( $rows as $row ) {
			$id    = null === $row['group_key'] ? null : (int) $row['group_key'];
			$out[] = array_merge(
				array(
					'key'   => $id,
					'label' => self::label( $by, $id ),
				),
				self::figures( $row )
			);
		}
		return $out;
	}

	/**
	 * Lines, one page.
	 *
	 * @param array<string, mixed> $filters  Filters.
	 * @param int                  $page     Page (from 1).
	 * @param int                  $per_page Lines per page (1–1000).
	 * @param string               $orderby  One of ORDERS.
	 * @return array<string, mixed> items (array[]), total (int).
	 */
	public static function lines( array $filters, $page = 1, $per_page = 50, $orderby = 'value' ) {
		global $wpdb;
		list( $from, $where, $params ) = self::base( $filters );

		$count_sql = "SELECT COUNT(*) {$from} WHERE {$where}";
		$total     = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, $params ) : $count_sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin tables; every value is a placeholder.

		switch ( $orderby ) {
			case 'units':
				$order = 'ABS( diff ) DESC, l.id DESC';
				break;
			case 'date':
				$order = 'c.applied_at DESC, l.id DESC';
				break;
			case 'product':
				$order = 'l.product_id ASC, c.applied_at DESC, l.id DESC';
				break;
			default:
				$order = 'ABS( diff_cost ) DESC, ABS( diff ) DESC, l.id DESC';
		}
		$per_page = max( 1, min( 1000, (int) $per_page ) );
		$params[] = $per_page;
		$params[] = ( max( 1, (int) $page ) - 1 ) * $per_page;

		$select = 'l.id, l.count_id, c.title AS count_title, c.status AS count_status, c.applied_at, c.location_id, l.product_id, l.section, l.unit_cost, l.unit_price, l.reason_id, l.recount_qty IS NOT NULL AS recounted, '
			. self::EXPECTED . ' AS expected, ' . self::COUNTED . ' AS counted, ' . self::DIFF . ' AS diff, '
			. 'ROUND( ' . self::DIFF . ' * ' . self::VALUE . ', 4 ) AS diff_cost, ROUND( ' . self::DIFF . ' * COALESCE( l.unit_price, 0 ), 4 ) AS diff_retail, '
			. self::COUNTER . ' AS counter';
		$sql    = "SELECT {$select} {$from} WHERE {$where} ORDER BY {$order} LIMIT %d OFFSET %d";
		$rows   = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin tables; every value is a placeholder.

		$ids = array_map( 'intval', wp_list_pluck( $rows, 'product_id' ) );
		if ( $ids ) {
			_prime_post_caches( $ids, false, true );
		}
		return array(
			'items' => array_map( array( __CLASS__, 'line' ), $rows ),
			'total' => $total,
		);
	}

	/**
	 * Calls $callback with every filtered line, in pages (exports).
	 *
	 * @param array<string, mixed> $filters  Filters.
	 * @param callable             $callback Gets one line array.
	 * @param string               $orderby  Order.
	 * @return int Lines.
	 */
	public static function each( array $filters, callable $callback, $orderby = 'value' ) {
		$page = 1;
		$done = 0;
		do {
			$batch = self::lines( $filters, $page, 500, $orderby );
			foreach ( $batch['items'] as $line ) {
				call_user_func( $callback, $line );
				++$done;
			}
			++$page;
			wp_cache_flush_runtime();
		} while ( $done < $batch['total'] && $batch['items'] );
		return $done;
	}

	/**
	 * Products whose count was wrong at least once, most often first.
	 *
	 * @param array<string, mixed> $filters  Filters.
	 * @param int                  $page     Page.
	 * @param int                  $per_page Rows (1–200).
	 * @return array<string, mixed> items, total.
	 */
	public static function products( array $filters, $page = 1, $per_page = 20 ) {
		global $wpdb;
		list( $from, $where, $params ) = self::base( $filters );

		$count_sql = "SELECT COUNT(*) FROM ( SELECT l.product_id {$from} WHERE {$where} GROUP BY l.product_id HAVING SUM( " . self::DIFF . ' <> 0 ) > 0 ) ranked';
		$total     = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, $params ) : $count_sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin tables; every value is a placeholder.

		$per_page = max( 1, min( 200, (int) $per_page ) );
		$params[] = $per_page;
		$params[] = ( max( 1, (int) $page ) - 1 ) * $per_page;
		$sql      = 'SELECT l.product_id, COUNT(*) AS times, SUM( ' . self::DIFF . ' <> 0 ) AS wrong, SUM( ' . self::DIFF . ' ) AS units, SUM( ROUND( ' . self::DIFF . ' * ' . self::VALUE . ', 4 ) ) AS cost, SUM( ROUND( ABS( ' . self::DIFF . ' ) * ' . self::VALUE . ", 4 ) ) AS cost_abs, MAX( c.applied_at ) AS last_counted {$from} WHERE {$where} GROUP BY l.product_id HAVING wrong > 0 ORDER BY wrong DESC, cost_abs DESC, l.product_id ASC LIMIT %d OFFSET %d";
		$rows     = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin tables; every value is a placeholder.

		$items = array();
		foreach ( $rows as $row ) {
			$times   = (int) $row['times'];
			$wrong   = (int) $row['wrong'];
			$items[] = array_merge(
				self::product( (int) $row['product_id'] ),
				array(
					'times'        => $times,
					'wrong'        => $wrong,
					'wrong_share'  => $times ? round( $wrong / $times * 100, 1 ) : 0.0,
					'units'        => (float) $row['units'],
					'cost'         => round( (float) $row['cost'], 4 ),
					'cost_abs'     => round( (float) $row['cost_abs'], 4 ),
					'last_counted' => $row['last_counted'] ? mysql_to_rfc3339( $row['last_counted'] ) : null,
				)
			);
		}
		return array(
			'items' => $items,
			'total' => $total,
		);
	}

	/**
	 * Every count of one product, newest first, undone counts included.
	 *
	 * @param int $product_id Product id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function history( $product_id ) {
		$filters = self::filters(
			array(
				'product'  => $product_id,
				'statuses' => array( 'applied', 'undone' ),
			)
		);
		return self::lines( $filters, 1, 200, 'date' )['items'];
	}

	/**
	 * Location name (locations come from the Multi Locations integration).
	 *
	 * @param int|null $location_id Location id, null = none.
	 * @return string
	 */
	public static function locationLabel( $location_id ) {
		$default = null === $location_id ? __( 'No location', 'stock-audit-for-woocommerce' ) : sprintf( /* translators: %d: location id */ __( 'Location #%d', 'stock-audit-for-woocommerce' ), (int) $location_id );
		/**
		 * Filters the name of a stock location in reports.
		 *
		 * @since 1.0.0
		 * @param string   $label       Name.
		 * @param int|null $location_id Location id (null = none).
		 */
		return (string) apply_filters( 'ext_sia_location_label', $default, $location_id );
	}

	/**
	 * FROM, WHERE and values of the filtered lines.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<int, mixed> from, where, params.
	 */
	private static function base( array $filters ) {
		global $wpdb;
		$lines  = CountLines::tableName();
		$counts = Counts::tableName();
		$from   = "FROM {$lines} l INNER JOIN {$counts} c ON c.id = l.count_id LEFT JOIN {$wpdb->posts} p ON p.ID = l.product_id";

		$statuses = $filters['statuses'];
		$where    = array(
			"l.status = 'accepted'",
			'c.status IN (' . implode( ',', array_fill( 0, count( $statuses ), '%s' ) ) . ')',
			'COALESCE( l.recount_qty, l.counted_qty ) IS NOT NULL',
		);
		$params   = $statuses;

		if ( $filters['after'] ) {
			$where[]  = 'c.applied_at >= %s';
			$params[] = $filters['after'];
		}
		if ( $filters['before'] ) {
			$where[]  = 'c.applied_at <= %s';
			$params[] = $filters['before'];
		}
		if ( $filters['count'] ) {
			$where[] = 'c.id IN (' . implode( ',', array_fill( 0, count( $filters['count'] ), '%d' ) ) . ')';
			$params  = array_merge( $params, $filters['count'] );
		}
		if ( 'none' === $filters['location'] ) {
			$where[] = 'c.location_id IS NULL';
		} elseif ( '' !== $filters['location'] ) {
			$where[]  = 'c.location_id = %d';
			$params[] = (int) $filters['location'];
		}
		if ( $filters['counter'] ) {
			$where[]  = self::COUNTER . ' = %d';
			$params[] = $filters['counter'];
		}
		if ( $filters['reason'] ) {
			$where[]  = 'l.reason_id = %d';
			$params[] = $filters['reason'];
		}
		if ( $filters['product'] ) {
			$where[]  = 'l.product_id = %d';
			$params[] = $filters['product'];
		}
		if ( $filters['differences'] ) {
			$where[] = self::DIFF . ' <> 0';
		}
		if ( $filters['category'] ) {
			$terms   = array_merge( array( $filters['category'] ), array_map( 'intval', (array) get_term_children( $filters['category'], 'product_cat' ) ) );
			$where[] = self::OWNER . " IN ( SELECT ftr.object_id FROM {$wpdb->term_relationships} ftr INNER JOIN {$wpdb->term_taxonomy} ftt ON ftt.term_taxonomy_id = ftr.term_taxonomy_id WHERE ftt.taxonomy = 'product_cat' AND ftt.term_id IN (" . implode( ',', array_fill( 0, count( $terms ), '%d' ) ) . ') )';
			$params  = array_merge( $params, $terms );
		}
		return array( $from, implode( ' AND ', $where ), $params );
	}

	/**
	 * Aggregate columns.
	 *
	 * @return string
	 */
	private static function aggregates() {
		$diff  = self::DIFF;
		$value = self::VALUE;
		return 'COUNT(*) AS line_count, COUNT( DISTINCT c.id ) AS counts, '
			. "SUM( {$diff} = 0 ) AS exact, SUM( {$diff} ) AS units, "
			. "SUM( GREATEST( -{$diff}, 0 ) ) AS missing_units, SUM( GREATEST( {$diff}, 0 ) ) AS extra_units, "
			. "SUM( ROUND( {$diff} * {$value}, 4 ) ) AS cost, "
			. "SUM( ROUND( {$diff} * COALESCE( l.unit_price, 0 ), 4 ) ) AS retail, "
			. "SUM( ROUND( ABS( {$diff} ) * {$value}, 4 ) ) AS cost_abs, "
			. 'SUM( ROUND( GREATEST( ' . self::EXPECTED . ", 0 ) * {$value}, 4 ) ) AS expected_cost, "
			. 'SUM( l.unit_cost IS NULL ) AS cost_gaps';
	}

	/**
	 * Aggregate row as numbers, with accuracy.
	 *
	 * Accuracy = lines with no difference ÷ lines counted. Value accuracy =
	 * 1 − (sum of absolute differences at cost ÷ expected stock at cost).
	 *
	 * @param array<string, mixed> $row Aggregate row.
	 * @return array<string, mixed>
	 */
	private static function figures( array $row ) {
		$lines    = isset( $row['line_count'] ) ? (int) $row['line_count'] : 0;
		$exact    = isset( $row['exact'] ) ? (int) $row['exact'] : 0;
		$cost_abs = isset( $row['cost_abs'] ) ? (float) $row['cost_abs'] : 0.0;
		$expected = isset( $row['expected_cost'] ) ? (float) $row['expected_cost'] : 0.0;
		return array(
			'lines'          => $lines,
			'counts'         => isset( $row['counts'] ) ? (int) $row['counts'] : 0,
			'exact'          => $exact,
			'wrong'          => $lines - $exact,
			'units'          => isset( $row['units'] ) ? (float) $row['units'] : 0.0,
			'missing_units'  => isset( $row['missing_units'] ) ? (float) $row['missing_units'] : 0.0,
			'extra_units'    => isset( $row['extra_units'] ) ? (float) $row['extra_units'] : 0.0,
			'cost'           => isset( $row['cost'] ) ? round( (float) $row['cost'], 4 ) : 0.0,
			'retail'         => isset( $row['retail'] ) ? round( (float) $row['retail'], 4 ) : 0.0,
			'cost_abs'       => round( $cost_abs, 4 ),
			'expected_cost'  => round( $expected, 4 ),
			'cost_gaps'      => isset( $row['cost_gaps'] ) ? (int) $row['cost_gaps'] : 0,
			'accuracy'       => $lines ? round( $exact / $lines * 100, 2 ) : null,
			'value_accuracy' => $expected > 0 ? round( max( 0.0, 1 - $cost_abs / $expected ) * 100, 2 ) : null,
		);
	}

	/**
	 * Line row as an API array.
	 *
	 * @param array<string, mixed> $row Row.
	 * @return array<string, mixed>
	 */
	private static function line( array $row ) {
		$counter = $row['counter'] ? (int) $row['counter'] : 0;
		$reason  = $row['reason_id'] ? ReasonRepository::find( (int) $row['reason_id'] ) : null;
		return array_merge(
			array(
				'id'           => (int) $row['id'],
				'count_id'     => (int) $row['count_id'],
				'count_title'  => (string) $row['count_title'],
				'count_status' => (string) $row['count_status'],
				'applied_at'   => $row['applied_at'] ? mysql_to_rfc3339( $row['applied_at'] ) : null,
				'location_id'  => null === $row['location_id'] ? null : (int) $row['location_id'],
				'location'     => self::locationLabel( null === $row['location_id'] ? null : (int) $row['location_id'] ),
				'section'      => (string) $row['section'],
			),
			self::product( (int) $row['product_id'] ),
			array(
				'expected'    => (float) $row['expected'],
				'counted'     => (float) $row['counted'],
				'difference'  => (float) $row['diff'],
				'unit_cost'   => null === $row['unit_cost'] ? null : (float) $row['unit_cost'],
				'unit_price'  => null === $row['unit_price'] ? null : (float) $row['unit_price'],
				'diff_cost'   => round( (float) $row['diff_cost'], 4 ),
				'diff_retail' => round( (float) $row['diff_retail'], 4 ),
				'cost_gap'    => null === $row['unit_cost'],
				'counter_id'  => $counter,
				'counter'     => self::userName( $counter ),
				'reason_id'   => $reason ? (int) $reason->id : null,
				'reason'      => $reason ? (string) $reason->label : '',
				'recounted'   => (bool) $row['recounted'],
			)
		);
	}

	/**
	 * Product name, SKU, categories and edit link (deleted products keep
	 * their id).
	 *
	 * @param int $product_id Product id.
	 * @return array<string, mixed>
	 */
	private static function product( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array(
				'product_id' => $product_id,
				/* translators: %d: product id */
				'name'       => sprintf( __( 'Deleted product #%d', 'stock-audit-for-woocommerce' ), $product_id ),
				'sku'        => '',
				'categories' => array(),
				'edit_url'   => '',
			);
		}
		$owner = $product->is_type( 'variation' ) ? $product->get_parent_id() : $product->get_id();
		$terms = get_the_terms( $owner, 'product_cat' );
		return array(
			'product_id' => $product_id,
			'name'       => wp_strip_all_tags( $product->get_name() ),
			'sku'        => (string) $product->get_sku(),
			'categories' => is_array( $terms ) ? array_values( wp_list_pluck( $terms, 'name' ) ) : array(),
			'edit_url'   => (string) get_edit_post_link( $owner, 'raw' ),
		);
	}

	/**
	 * Label of a group key.
	 *
	 * @param string   $by Grouping.
	 * @param int|null $id Key.
	 * @return string
	 */
	private static function label( $by, $id ) {
		switch ( $by ) {
			case 'category':
				$term = get_term( (int) $id, 'product_cat' );
				return $term && ! is_wp_error( $term ) ? $term->name : '#' . (int) $id;
			case 'location':
				return self::locationLabel( $id );
			case 'counter':
				return self::userName( (int) $id );
			case 'reason':
				$reason = $id ? ReasonRepository::find( $id ) : null;
				return $reason ? (string) $reason->label : __( 'No reason', 'stock-audit-for-woocommerce' );
			default:
				$count = \EXT_SIA\Services\Counts\CountSession::find( (int) $id );
				return $count ? sprintf( '%s (#%d)', $count->title, (int) $id ) : '#' . (int) $id;
		}
	}

	/**
	 * Display name of a user.
	 *
	 * @param int $user_id User id.
	 * @return string
	 */
	private static function userName( $user_id ) {
		if ( ! $user_id ) {
			return __( 'Unknown', 'stock-audit-for-woocommerce' );
		}
		$user = get_userdata( $user_id );
		/* translators: %d: user id */
		return $user ? $user->display_name : sprintf( __( 'Deleted user #%d', 'stock-audit-for-woocommerce' ), $user_id );
	}

	/**
	 * A UTC datetime string, or ''.
	 *
	 * @param string $value Date.
	 * @return string
	 */
	private static function date( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$time = strtotime( $value );
		return false === $time ? '' : gmdate( 'Y-m-d H:i:s', $time );
	}
}

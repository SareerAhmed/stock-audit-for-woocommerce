<?php
/**
 * Load-test data writer (development only)
 *
 * @package EXT_SIA\Cli\Dev
 */

namespace EXT_SIA\Cli\Dev;

use EXT_SIA\Models\Ledger;
use EXT_SIA\Models\Reasons;
use EXT_SIA\Services\Cost\CostResolver;
use EXT_SIA\Services\Ledger\LedgerQuery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions.rand_mt_rand -- Dev-only test data: mt_rand() can be seeded (--seed) so every run writes the same data; wp_rand() cannot.

/**
 * Writes products and ledger lines straight to the database for load tests
 * (BUILD-PLAN N16). The WooCommerce and plugin APIs are not used on purpose:
 * through them, 2 million lines would take hours. Every row is written the
 * way the APIs write it (post, meta, product lookup table, product type and
 * category terms, ledger columns), and every product's stock is its last
 * ledger line, so the integrity check passes on the result.
 *
 * Not shipped: the `Cli/Dev` folder is in `.distignore`.
 *
 * @package EXT_SIA
 * @subpackage Cli\Dev
 * @since 1.0.0
 */
class LoadSeeder {

	/**
	 * Rows per INSERT.
	 */
	const BATCH = 1000;

	/**
	 * Meta key marking seeded products.
	 */
	const MARK = '_ext_sia_seed';

	/**
	 * Order and order item ids of seeded sales start above this, far from
	 * real orders.
	 */
	const ORDER_BASE = 1000000000;

	/**
	 * Products to add.
	 *
	 * @var int
	 */
	private $products;

	/**
	 * Ledger lines to add.
	 *
	 * @var int
	 */
	private $lines;

	/**
	 * Months of history.
	 *
	 * @var int
	 */
	private $months;

	/**
	 * Next fake order id.
	 *
	 * @var int
	 */
	private $order = self::ORDER_BASE;

	/**
	 * Reason slug => id.
	 *
	 * @var array<string, int>
	 */
	private $reasons = array();

	/**
	 * Staff user ids.
	 *
	 * @var int[]
	 */
	private $staff = array();

	/**
	 * Pending VALUES rows of the ledger INSERT.
	 *
	 * @var string[]
	 */
	private $pending = array();

	/**
	 * Lines written.
	 *
	 * @var int
	 */
	private $written = 0;

	/**
	 * Constructor.
	 *
	 * @param int $products Products to add.
	 * @param int $lines    Ledger lines to add (at least 2 per product).
	 * @param int $months   Months of history.
	 * @param int $seed     Random seed.
	 */
	public function __construct( $products, $lines, $months, $seed ) {
		$this->products = max( 1, (int) $products );
		$this->lines    = max( 2 * $this->products, (int) $lines );
		$this->months   = max( 1, (int) $months );
		mt_srand( (int) $seed ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rand_seeding_mt_srand -- Dev-only: the same seed must give the same data.
	}

	/**
	 * Writes everything.
	 *
	 * @param callable $log Receives progress messages.
	 * @return array{products: int, lines: int}
	 */
	public function run( callable $log ) {
		global $wpdb;
		$this->reasons = $this->reasonIds();
		$this->staff   = $this->staffUsers();
		$categories    = $this->categories( 10 );
		$token         = strtolower( base_convert( (string) time(), 10, 36 ) );

		$log( 'Writing products…' );
		$ids    = $this->insertPosts( $token );
		$counts = $this->lineCounts();
		$facts  = array();

		$log( 'Writing ledger lines…' );
		$now   = time() - HOUR_IN_SECONDS;
		$start = $now - $this->months * MONTH_IN_SECONDS;
		$step  = max( 1, (int) floor( count( $ids ) / 20 ) );
		foreach ( $ids as $i => $id ) {
			$price        = round( mt_rand( 500, 20000 ) / 100, 2 );
			$cost         = round( $price * mt_rand( 40, 70 ) / 100, 2 );
			$times        = $this->times( $counts[ $i ], $start, $now );
			$facts[ $id ] = array(
				'price' => $price,
				'cost'  => $cost,
				'stock' => $this->history( $id, $times, $price, $cost ),
				'first' => $times[0],
			);
			if ( 0 === ( $i + 1 ) % $step ) {
				$log( sprintf( '  %d of %d products, %d lines', $i + 1, count( $ids ), $this->written ) );
			}
		}
		$this->flushLines();

		$log( 'Writing product details…' );
		$this->insertProductData( $token, $ids, $facts, $categories );

		wp_cache_flush();
		\WC_Cache_Helper::get_transient_version( 'product', true );
		LedgerQuery::flushOptions();
		$ledger = Ledger::tableName();
		$wpdb->query( "ANALYZE TABLE {$wpdb->posts}, {$wpdb->postmeta}, {$ledger}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dev-only; table names only, so the optimizer sees the new row counts.

		return array(
			'products' => count( $ids ),
			'lines'    => $this->written,
		);
	}

	/**
	 * Writes one product's history and returns its final stock.
	 *
	 * @param int   $id    Product.
	 * @param int[] $times Line times, oldest first.
	 * @param float $price Unit price.
	 * @param float $cost  Unit cost.
	 * @return float
	 */
	private function history( $id, array $times, $price, $cost ) {
		$admin = $this->staff[0];
		$stock = 0.0;
		foreach ( $times as $n => $time ) {
			$roll   = 0 === $n ? 0 : mt_rand( 1, 1000 );
			$type   = 'manual';
			$source = 'admin';
			$reason = null;
			$user   = $this->staff[ mt_rand( 0, count( $this->staff ) - 1 ) ];
			$order  = null;
			if ( $roll >= 1 && $roll <= 700 && $stock >= 1 ) {
				$type   = 'sale';
				$source = 0 === $roll % 2 ? 'checkout' : 'store-api';
				$change = - min( $stock, (float) mt_rand( 1, 3 ) );
				$user   = 0;
				$order  = ++$this->order;
			} elseif ( $roll > 700 && $roll <= 730 ) {
				$type   = 'refund';
				$change = 1.0;
				$order  = ++$this->order;
			} elseif ( $roll > 850 && $roll <= 920 && $stock >= 1 ) {
				$reason = $this->reasons[ array( 'damaged', 'lost', 'theft', 'expired' )[ mt_rand( 0, 3 ) ] ];
				$change = - min( $stock, (float) mt_rand( 1, 2 ) );
			} elseif ( $roll > 920 && $roll <= 950 && $stock >= 1 ) {
				$reason = $this->reasons[ array( 'sample', 'internal-use', 'supplier-return' )[ mt_rand( 0, 2 ) ] ];
				$change = -1.0;
			} elseif ( $roll > 950 && $roll <= 980 ) {
				$reason = $this->reasons['count-correction'];
				$change = $stock >= 1 && mt_rand( 0, 1 ) ? -1.0 : 1.0;
			} elseif ( $roll > 980 ) {
				$type   = 'api';
				$source = 'rest';
				$change = (float) mt_rand( 1, 5 );
			} else {
				// Goods received: the first line, a receipt roll, or a sale or loss with nothing left.
				$reason = $this->reasons['received'];
				$change = (float) ( 0 === $n ? mt_rand( 20, 200 ) : mt_rand( 10, 100 ) );
				$user   = $admin;
			}
			$after = $stock + $change;
			$this->line( $id, $type, $source, $reason, $stock, $change, $after, $cost, $price, $user, $order, $time );
			$stock = $after;
		}
		return $stock;
	}

	/**
	 * Queues one ledger line.
	 *
	 * @param int      $id     Product.
	 * @param string   $type   Line type.
	 * @param string   $source Source.
	 * @param int|null $reason Reason id.
	 * @param float    $before Stock before.
	 * @param float    $change Change.
	 * @param float    $after  Stock after.
	 * @param float    $cost   Unit cost.
	 * @param float    $price  Unit price.
	 * @param int      $user   User id.
	 * @param int|null $order  Fake order id (also used as the order item id).
	 * @param int      $time   Unix time.
	 * @return void
	 */
	private function line( $id, $type, $source, $reason, $before, $change, $after, $cost, $price, $user, $order, $time ) {
		global $wpdb;
		$this->pending[] = $wpdb->prepare( '(%d, 0, %s, %s, ', $id, $type, $source )
			. self::intOrNull( $reason )
			. $wpdb->prepare( ', %f, %f, %f, %f, %f, %d, ', $before, $change, $after, $cost, $price, $user )
			. self::intOrNull( $order ) . ', ' . self::intOrNull( $order )
			. $wpdb->prepare( ', %s)', gmdate( 'Y-m-d H:i:s', $time ) );
		if ( count( $this->pending ) >= self::BATCH ) {
			$this->flushLines();
		}
	}

	/**
	 * Writes the queued ledger lines.
	 *
	 * @return void
	 */
	private function flushLines() {
		global $wpdb;
		if ( ! $this->pending ) {
			return;
		}
		$table = Ledger::tableName();
		$wpdb->query( "INSERT INTO {$table} ( product_id, parent_id, type, source, reason_id, qty_before, qty_change, qty_after, unit_cost, unit_price, user_id, order_id, order_item_id, created_at ) VALUES " . implode( ',', $this->pending ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Dev-only bulk insert into the plugin table; every row was built with $wpdb->prepare() or intOrNull().
		$this->written += count( $this->pending );
		$this->pending  = array();
	}

	/**
	 * SQL literal for an optional integer.
	 *
	 * @param int|null $value Value.
	 * @return string
	 */
	private static function intOrNull( $value ) {
		return null === $value ? 'NULL' : (string) (int) $value;
	}

	/**
	 * Inserts the product posts and returns their ids in order.
	 *
	 * @param string $token Run token, part of each slug.
	 * @return int[]
	 */
	private function insertPosts( $token ) {
		global $wpdb;
		$author = $this->staff[0];
		$date   = current_time( 'mysql' );
		$gmt    = current_time( 'mysql', true );
		$rows   = array();
		for ( $n = 1; $n <= $this->products; $n++ ) {
			$rows[] = $wpdb->prepare( "(%d, %s, %s, '', %s, '', 'publish', 'closed', 'closed', %s, '', '', %s, %s, '', 0, '', 0, 'product')", $author, $date, $gmt, sprintf( 'Load test product %d', $n ), sprintf( 'ext-sia-seed-%s-%d', $token, $n ), $date, $gmt );
			if ( count( $rows ) >= self::BATCH || $n === $this->products ) {
				$wpdb->query( "INSERT INTO {$wpdb->posts} ( post_author, post_date, post_date_gmt, post_content, post_title, post_excerpt, post_status, comment_status, ping_status, post_name, to_ping, pinged, post_modified, post_modified_gmt, post_content_filtered, post_parent, guid, menu_order, post_type ) VALUES " . implode( ',', $rows ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Dev-only bulk insert; every row was built with $wpdb->prepare().
				$rows = array();
			}
		}
		$like = $wpdb->esc_like( 'ext-sia-seed-' . $token . '-' ) . '%';
		$ids  = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' AND post_name LIKE %s ORDER BY ID", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dev-only: the ids just inserted.
		return array_map( 'intval', $ids );
	}

	/**
	 * Writes meta, lookup rows and terms for the products.
	 *
	 * @param string                               $token      Run token.
	 * @param int[]                                $ids        Products.
	 * @param array<int, array<string, int|float>> $facts      Product => price, cost, stock, first.
	 * @param int[]                                $categories Category term_taxonomy ids.
	 * @return void
	 */
	private function insertProductData( $token, array $ids, array $facts, array $categories ) {
		global $wpdb;
		$simple   = (int) $wpdb->get_var( "SELECT tt.term_taxonomy_id FROM {$wpdb->term_taxonomy} tt JOIN {$wpdb->terms} t ON t.term_id = tt.term_id WHERE tt.taxonomy = 'product_type' AND t.slug = 'simple'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dev-only, no user values.
		$cost_key = CostResolver::activeMetaKey();
		$meta     = array();
		$lookup   = array();
		$terms    = array();
		foreach ( $ids as $n => $id ) {
			$f     = $facts[ $id ];
			$sku   = strtoupper( sprintf( 'SEED-%s-%06d', $token, $n + 1 ) );
			$stock = (float) $f['stock'];
			$state = $stock > 0 ? 'instock' : 'outofstock';
			foreach ( array(
				'_sku'               => $sku,
				'_regular_price'     => (string) $f['price'],
				'_price'             => (string) $f['price'],
				'_manage_stock'      => 'yes',
				'_stock'             => (string) $stock,
				'_stock_status'      => $state,
				'_backorders'        => 'no',
				'_sold_individually' => 'no',
				'_virtual'           => 'no',
				'_downloadable'      => 'no',
				'_tax_status'        => 'taxable',
				'_tax_class'         => '',
				$cost_key            => (string) $f['cost'],
				self::MARK           => '1',
			) as $key => $value ) {
				$meta[] = $wpdb->prepare( '(%d, %s, %s)', $id, $key, $value );
			}
			$lookup[] = $wpdb->prepare( "(%d, %s, 0, 0, %f, %f, 0, %f, %s, 0, 0, 0, 'taxable', '')", $id, $sku, $f['price'], $f['price'], $stock, $state );
			$terms[]  = $wpdb->prepare( '(%d, %d)', $id, $simple );
			$terms[]  = $wpdb->prepare( '(%d, %d)', $id, $categories[ $n % count( $categories ) ] );
			if ( count( $lookup ) >= self::BATCH || count( $ids ) - 1 === $n ) {
				$wpdb->query( "INSERT INTO {$wpdb->postmeta} ( post_id, meta_key, meta_value ) VALUES " . implode( ',', $meta ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Dev-only bulk insert; every row was built with $wpdb->prepare().
				$wpdb->query( "INSERT INTO {$wpdb->prefix}wc_product_meta_lookup ( product_id, sku, virtual, downloadable, min_price, max_price, onsale, stock_quantity, stock_status, rating_count, average_rating, total_sales, tax_status, tax_class ) VALUES " . implode( ',', $lookup ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Dev-only bulk insert; every row was built with $wpdb->prepare().
				$wpdb->query( "INSERT INTO {$wpdb->term_relationships} ( object_id, term_taxonomy_id ) VALUES " . implode( ',', $terms ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Dev-only bulk insert; every row was built with $wpdb->prepare().
				$meta   = array();
				$lookup = array();
				$terms  = array();
			}
		}
		wp_update_term_count_now( $categories, 'product_cat' );
		wp_update_term_count_now( array( $simple ), 'product_type' );
	}

	/**
	 * Lines per product: at least 2, the rest spread unevenly (log-normal
	 * weights), adding up to the requested total.
	 *
	 * @return int[]
	 */
	private function lineCounts() {
		$weights = array();
		for ( $i = 0; $i < $this->products; $i++ ) {
			$u1        = max( 1e-9, mt_rand() / mt_getrandmax() );
			$u2        = mt_rand() / mt_getrandmax();
			$weights[] = exp( sqrt( -2 * log( $u1 ) ) * cos( 2 * M_PI * $u2 ) );
		}
		$spare  = $this->lines - 2 * $this->products;
		$total  = array_sum( $weights );
		$counts = array();
		foreach ( $weights as $w ) {
			$counts[] = 2 + (int) floor( $spare * $w / $total );
		}
		$left = $this->lines - array_sum( $counts );
		for ( $i = 0; $left > 0; $i++, $left-- ) {
			++$counts[ $i % $this->products ];
		}
		return $counts;
	}

	/**
	 * Sorted random times.
	 *
	 * @param int $count Times.
	 * @param int $from  Earliest Unix time.
	 * @param int $to    Latest Unix time.
	 * @return int[]
	 */
	private function times( $count, $from, $to ) {
		$times = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$times[] = mt_rand( $from, $to );
		}
		sort( $times );
		return $times;
	}

	/**
	 * Reason slug => id.
	 *
	 * @return array<string, int>
	 */
	private function reasonIds() {
		global $wpdb;
		$table = Reasons::tableName();
		$rows  = $wpdb->get_results( "SELECT id, slug FROM {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Dev-only; plugin table, no user values.
		$ids   = array();
		foreach ( $rows as $row ) {
			$ids[ $row->slug ] = (int) $row->id;
		}
		foreach ( array( 'received', 'damaged', 'lost', 'theft', 'expired', 'sample', 'internal-use', 'supplier-return', 'count-correction' ) as $slug ) {
			if ( empty( $ids[ $slug ] ) ) {
				\WP_CLI::error( sprintf( 'The built-in reason "%s" is missing. Deactivate and activate the plugin to restore it.', $slug ) );
			}
		}
		return $ids;
	}

	/**
	 * Store staff who make the manual lines: existing managers, plus seed
	 * shop managers so there are at least three.
	 *
	 * @return int[]
	 */
	private function staffUsers() {
		$ids   = array_map(
			'intval',
			get_users(
				array(
					'role__in' => array( 'administrator', 'shop_manager' ),
					'fields'   => 'ID',
					'number'   => 5,
					'orderby'  => 'ID',
				)
			)
		);
		$n     = 0;
		$found = count( $ids );
		while ( $found < 3 ) {
			++$n;
			$login = 'ext-sia-seed-staff-' . $n;
			$user  = get_user_by( 'login', $login );
			$id    = $user ? $user->ID : wp_insert_user(
				array(
					'user_login' => $login,
					'user_pass'  => wp_generate_password( 24 ),
					'user_email' => $login . '@example.com',
					'role'       => 'shop_manager',
				)
			);
			if ( is_wp_error( $id ) ) {
				\WP_CLI::error( $id->get_error_message() );
			}
			$ids[] = (int) $id;
			++$found;
		}
		return $ids;
	}

	/**
	 * Load-test categories (term_taxonomy ids).
	 *
	 * @param int $count Categories.
	 * @return int[]
	 */
	private function categories( $count ) {
		$ids = array();
		for ( $n = 1; $n <= $count; $n++ ) {
			$name = sprintf( 'Load test %d', $n );
			$term = term_exists( $name, 'product_cat' );
			if ( ! $term ) {
				$term = wp_insert_term( $name, 'product_cat' );
			}
			if ( is_wp_error( $term ) ) {
				\WP_CLI::error( $term->get_error_message() );
			}
			$ids[] = (int) $term['term_taxonomy_id'];
		}
		return $ids;
	}
}

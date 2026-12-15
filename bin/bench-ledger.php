<?php
/**
 * Dev-only load check for the ledger (SPEC 13: filtered page < 2 s on 1M lines).
 *
 * Usage: wp eval-file bin/bench-ledger.php [rows]
 *
 * Inserts rows with source "ext-sia-bench" and product ids from 900000001 up (no
 * real products), times LedgerQuery pages, then deletes every row it added.
 * Not shipped (bin/ is in .distignore).
 *
 * @package EXT_SIA
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput -- Benchmark script run from the command line on a test site; not shipped.

use EXT_SIA\Models\Ledger;
use EXT_SIA\Services\Ledger\LedgerQuery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

global $wpdb;
$ext_sia_rows  = isset( $args[0] ) ? max( 1000, (int) $args[0] ) : 1000000;
$ext_sia_table = Ledger::tableName();
$ext_sia_base  = 900000000;
$ext_sia_types = array( 'sale', 'sale', 'sale', 'sale', 'refund', 'manual', 'import', 'api', 'cancel', 'setting' );
$ext_sia_start = strtotime( '2025-01-01 00:00:00 UTC' );
$ext_sia_span  = 2 * YEAR_IN_SECONDS;

$ext_sia_existing = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ext_sia_table} WHERE source = 'ext-sia-bench'" );
if ( $ext_sia_existing ) {
	echo "Removing {$ext_sia_existing} rows left from an earlier run…\n";
	$wpdb->query( "DELETE FROM {$ext_sia_table} WHERE source = 'ext-sia-bench'" );
}

echo "Inserting {$ext_sia_rows} rows…\n";
$ext_sia_t     = microtime( true );
$ext_sia_batch = 2000;
mt_srand( 42 );
for ( $ext_sia_done = 0; $ext_sia_done < $ext_sia_rows; $ext_sia_done += $ext_sia_batch ) {
	$ext_sia_values = array();
	$ext_sia_n      = min( $ext_sia_batch, $ext_sia_rows - $ext_sia_done );
	for ( $ext_sia_i = 0; $ext_sia_i < $ext_sia_n; $ext_sia_i++ ) {
		$ext_sia_seq      = $ext_sia_done + $ext_sia_i;
		$ext_sia_product  = $ext_sia_base + mt_rand( 1, 20000 );
		$ext_sia_type     = $ext_sia_types[ mt_rand( 0, 9 ) ];
		$ext_sia_change   = 'sale' === $ext_sia_type ? -mt_rand( 1, 3 ) : mt_rand( -5, 10 );
		$ext_sia_created  = gmdate( 'Y-m-d H:i:s', $ext_sia_start + (int) ( $ext_sia_seq / $ext_sia_rows * $ext_sia_span ) );
		$ext_sia_order    = 'sale' === $ext_sia_type ? $ext_sia_base + mt_rand( 1, 300000 ) : 'NULL';
		$ext_sia_reason   = 'manual' === $ext_sia_type ? mt_rand( 1, 11 ) : 'NULL';
		$ext_sia_user     = mt_rand( 0, 20 );
		$ext_sia_values[] = "({$ext_sia_product},0,'{$ext_sia_type}','ext-sia-bench',{$ext_sia_reason},10,{$ext_sia_change}," . ( 10 + $ext_sia_change ) . ",{$ext_sia_user},{$ext_sia_order},'{$ext_sia_created}')";
	}
	$wpdb->query( "INSERT INTO {$ext_sia_table} (product_id,parent_id,type,source,reason_id,qty_before,qty_change,qty_after,user_id,order_id,created_at) VALUES " . implode( ',', $ext_sia_values ) );
}
printf( "Inserted in %.1f s. Ledger now has %d rows.\n\n", microtime( true ) - $ext_sia_t, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ext_sia_table}" ) );

$ext_sia_cases = array(
	'no filter, page 1'            => array( array(), 1 ),
	'product'                      => array( array( 'product' => array( $ext_sia_base + 777 ) ), 1 ),
	'type = manual'                => array( array( 'type' => array( 'manual' ) ), 1 ),
	'reason'                       => array( array( 'reason' => array( 3 ) ), 1 ),
	'user'                         => array( array( 'user' => array( 7 ) ), 1 ),
	'order'                        => array( array( 'order' => $ext_sia_base + 1234 ), 1 ),
	'one month'                    => array(
		array(
			'from' => '2025-06-01',
			'to'   => '2025-06-30',
		),
		1,
	),
	'type + month'                 => array(
		array(
			'type' => array( 'refund' ),
			'from' => '2025-06-01',
			'to'   => '2025-06-30',
		),
		1,
	),
	'source (unindexed)'           => array( array( 'source' => array( 'ext-sia-bench' ) ), 1 ),
	'no filter, page 200 (cursor)' => array( array(), 200 ),
	'type = manual, page 50'       => array( array( 'type' => array( 'manual' ) ), 50 ),
);

$ext_sia_worst = 0;
foreach ( $ext_sia_cases as $ext_sia_name => $ext_sia_case ) {
	list( $ext_sia_filters, $ext_sia_pages ) = $ext_sia_case;
	$ext_sia_cursor                          = '';
	for ( $ext_sia_p = 1; $ext_sia_p < $ext_sia_pages; $ext_sia_p++ ) {
		$ext_sia_res    = LedgerQuery::page( $ext_sia_filters, 50, $ext_sia_cursor );
		$ext_sia_cursor = (string) $ext_sia_res['next_cursor'];
	}
	$ext_sia_t = microtime( true );
	$ext_sia_r = LedgerQuery::page( $ext_sia_filters, 50, $ext_sia_cursor );
	LedgerQuery::present( $ext_sia_r['lines'] );
	$ext_sia_ms    = ( microtime( true ) - $ext_sia_t ) * 1000;
	$ext_sia_t2    = microtime( true );
	$ext_sia_tt    = LedgerQuery::totals( $ext_sia_filters );
	$ext_sia_tm    = ( microtime( true ) - $ext_sia_t2 ) * 1000;
	$ext_sia_worst = max( $ext_sia_worst, $ext_sia_ms );
	printf( "%-30s page %7.1f ms (%2d lines)   totals %7.1f ms (%d lines)\n", $ext_sia_name, $ext_sia_ms, count( $ext_sia_r['lines'] ), $ext_sia_tm, $ext_sia_tt['count'] );
}
printf( "\nSlowest page: %.1f ms (target < 2000 ms).\n", $ext_sia_worst );

echo "Removing bench rows…\n";
$ext_sia_t = microtime( true );
do {
	$ext_sia_deleted = $wpdb->query( "DELETE FROM {$ext_sia_table} WHERE source = 'ext-sia-bench' LIMIT 50000" );
} while ( $ext_sia_deleted );
printf( "Removed in %.1f s. Ledger now has %d rows.\n", microtime( true ) - $ext_sia_t, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$ext_sia_table}" ) );

<?php
/**
 * Test helper: one counter scanning a count from its own PHP process, so
 * CountsTest can run two at once. Not part of the plugin.
 *
 * Usage: php count-scan-worker.php <wp-load.php> <count id> <user id> <code> <scans> <prefix>
 * Every scan is sent twice with the same client_uuid (an offline-queue retry).
 *
 * @package EXT_SIA
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI test helper.
if ( 'cli' !== PHP_SAPI || $argc < 7 ) {
	exit( 1 );
}
if ( empty( $_SERVER['HTTP_HOST'] ) ) {
	$_SERVER['HTTP_HOST'] = 'localhost'; // A multisite test run passes its own host.
}
define( 'WP_USE_THEMES', false );
require_once $argv[1];

wp_set_current_user( (int) $argv[3] );
$saved = 0;
for ( $i = 0; $i < (int) $argv[5]; $i++ ) {
	foreach ( array( 1, 2 ) as $attempt ) {
		$result = \EXT_SIA\Services\Counts\CountSession::scan(
			(int) $argv[2],
			(int) $argv[3],
			array(
				'code'        => $argv[4],
				'client_uuid' => $argv[6] . '-' . $i,
				'device'      => 'worker',
			)
		);
		if ( ! is_wp_error( $result ) && ! $result['duplicate'] ) {
			++$saved;
		}
		usleep( 2000 );
	}
}
echo $saved;

<?php
/**
 * PHPUnit bootstrap.
 *
 * Loads the local WordPress site (wp-load.php) with WooCommerce and this
 * plugin active. Set WP_LOAD_PATH to use another install. Tests only touch
 * this plugin's own tables, options and roles, and restore them afterwards.
 *
 * @package EXT_SIA
 */

$ext_sia_wp_load = getenv( 'WP_LOAD_PATH' ) ? getenv( 'WP_LOAD_PATH' ) : dirname( __DIR__, 4 ) . '/wp-load.php';

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
if ( ! file_exists( $ext_sia_wp_load ) ) {
	fwrite( STDERR, "wp-load.php not found at {$ext_sia_wp_load}. Set WP_LOAD_PATH.\n" );
	exit( 1 );
}

if ( ! isset( $_SERVER['HTTP_HOST'] ) ) {
	$_SERVER['HTTP_HOST'] = 'localhost';
}
define( 'WP_USE_THEMES', false );

// EXT_SIA_TEST_HPOS=off|on runs the suite with WooCommerce's order storage
// forced for this process only (the site's setting is not changed): the
// legacy posts tables or HPOS. Orders made by the tests go to that storage.
// off-sync|on-sync do the same with WooCommerce's compatibility mode on
// (every order is copied to the other storage too).
$ext_sia_hpos_mode = (string) getenv( 'EXT_SIA_TEST_HPOS' );
$ext_sia_hpos      = str_replace( '-sync', '', $ext_sia_hpos_mode );
if ( in_array( $ext_sia_hpos, array( 'on', 'off' ), true ) ) {
	$ext_sia_hpos_sync = $ext_sia_hpos !== $ext_sia_hpos_mode;
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test bootstrap: a filter before WordPress loads (WordPress reads pre-set hooks from this global).
	$GLOBALS['wp_filter']['pre_option_woocommerce_custom_orders_table_enabled'][10][] = array(
		'function'      => function () use ( $ext_sia_hpos ) {
			return 'on' === $ext_sia_hpos ? 'yes' : 'no';
		},
		'accepted_args' => 1,
	);
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Test bootstrap: a filter before WordPress loads (WordPress reads pre-set hooks from this global).
	$GLOBALS['wp_filter']['pre_option_woocommerce_custom_orders_table_data_sync_enabled'][10][] = array(
		'function'      => function () use ( $ext_sia_hpos_sync ) {
			return $ext_sia_hpos_sync ? 'yes' : 'no';
		},
		'accepted_args' => 1,
	);
}

require_once $ext_sia_wp_load;

if ( in_array( $ext_sia_hpos, array( 'on', 'off' ), true ) && ! getenv( 'EXT_SIA_TEST_HPOS_SHOWN' ) ) {
	// Once: tests run in a separate process inherit the marker (their output must stay empty).
	putenv( 'EXT_SIA_TEST_HPOS_SHOWN=1' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Test bootstrap: passed to child test processes.
	fwrite( STDERR, 'Order storage: ' . ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'HPOS' : 'posts (legacy)' ) . ( 'yes' === get_option( 'woocommerce_custom_orders_table_data_sync_enabled' ) ? ', compatibility mode (sync on)' : '' ) . "\n" );
}

if ( ! class_exists( 'WooCommerce', false ) ) {
	fwrite( STDERR, "WooCommerce must be active on the test site.\n" );
	exit( 1 );
}

if ( ! class_exists( '\EXT_SIA\Plugin', false ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	$ext_sia_result = activate_plugin( 'stock-audit-for-woocommerce/stock-audit-for-woocommerce.php' );
	if ( is_wp_error( $ext_sia_result ) ) {
		fwrite( STDERR, 'Could not activate the plugin: ' . $ext_sia_result->get_error_message() . "\n" );
		exit( 1 );
	}
	fwrite( STDERR, "Plugin was inactive; activated it. Run the tests again.\n" );
	exit( 1 );
}

/*
 * Every test that changes stock can raise anomaly flags (M11) and queue an
 * alert. Remove the flags this run made and the alerts it queued, so the
 * site is not left with flags for deleted test products or emailed about
 * them. (A flag the live site raises during the run is removed too: run
 * the tests on a development site.)
 */
$ext_sia_tests_started = gmdate( 'Y-m-d H:i:s', time() - 1 );

// No background request back to the site while tests run: it would load
// WordPress in parallel (and reinstall tables the uninstall test dropped).
add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );
register_shutdown_function(
	function () use ( $ext_sia_tests_started ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM ' . \EXT_SIA\Models\Anomalies::tableName() . ' WHERE created_at >= %s', $ext_sia_tests_started ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		\EXT_SIA\Core\Scheduler::cancel( \EXT_SIA\Services\Alerts\AlertDispatcher::HOOK_SEND );
	}
);

require_once __DIR__ . '/Support/VerifiesLedger.php';

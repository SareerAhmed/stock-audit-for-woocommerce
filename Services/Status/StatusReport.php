<?php
/**
 * WooCommerce status section and Site Health
 *
 * @package EXT_SIA\Services\Status
 */

namespace EXT_SIA\Services\Status;

use EXT_SIA\Core\Installer;
use EXT_SIA\Core\View;
use EXT_SIA\Models\Ledger;
use EXT_SIA\Services\Anomalies\DirectDbCheck;
use EXT_SIA\Services\Export\ExportBuilder;
use EXT_SIA\Services\History\HistoryRebuilder;
use EXT_SIA\Services\Integrations\MultiLocations;
use EXT_SIA\Services\Retention\RetentionService;
use EXT_SIA\Services\SettingsReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class StatusReport
 *
 * A "Stock Audit" section on WooCommerce → Status (and in its copied
 * report), the same facts under Tools → Site Health → Info, and three Site
 * Health tests: the database is up to date, background jobs are not stuck,
 * the export folder is closed to the web (SPEC 7.12, BUILD-PLAN N12).
 *
 * @package EXT_SIA
 * @subpackage Services\Status
 * @since 1.0.0
 */
class StatusReport {

	/**
	 * Background jobs late by more than this are reported.
	 */
	const LATE = 30 * MINUTE_IN_SECONDS;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'woocommerce_system_status_report', array( __CLASS__, 'wooSection' ) );
		add_filter( 'debug_information', array( __CLASS__, 'debugInfo' ) );
		add_filter( 'site_status_tests', array( __CLASS__, 'tests' ) );
	}

	/**
	 * Facts: key => [ label, value, export value, warning ].
	 *
	 * @return array<string, mixed>
	 */
	public static function facts() {
		global $wpdb;
		$ledger  = Ledger::tableName();
		$db      = (string) get_option( Installer::OPTION_VERSION, '' );
		$lines   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT TABLE_ROWS FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, $ledger ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An estimate, so a ledger of millions is not counted on every status page.
		$oldest  = $wpdb->get_var( "SELECT MIN( created_at ) FROM {$ledger}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; created_at index.
		$months  = RetentionService::months();
		$rebuild = HistoryRebuilder::progress();
		$check   = get_option( DirectDbCheck::LAST_RUN, array() );
		$late    = self::lateJobs();
		$failed  = self::failedJobs();
		$folder  = self::exportFolder();
		$plugins = array();
		if ( MultiLocations::active() ) {
			$plugins[] = 'Multi Locations';
		}
		if ( function_exists( 'wc_cp_get_composited_order_item_container' ) ) {
			$plugins[] = 'Composite Products';
		}
		if ( function_exists( 'wc_pb_get_bundled_order_item_container' ) ) {
			$plugins[] = 'Product Bundles';
		}
		if ( function_exists( 'wcs_get_subscriptions_for_order' ) ) {
			$plugins[] = 'Subscriptions';
		}
		$none = __( 'None', 'stock-audit-for-woocommerce' );
		return array(
			'version'      => array( __( 'Version', 'stock-audit-for-woocommerce' ), EXT_SIA_VERSION, EXT_SIA_VERSION, false ),
			'database'     => array( __( 'Database version', 'stock-audit-for-woocommerce' ), $db . ( Installer::DB_VERSION === $db ? '' : ' (' . Installer::DB_VERSION . ' ' . __( 'expected', 'stock-audit-for-woocommerce' ) . ')' ), $db, Installer::DB_VERSION !== $db ),
			'lines'        => array( __( 'Ledger lines (estimate)', 'stock-audit-for-woocommerce' ), number_format_i18n( $lines ), $lines, false ),
			'oldest'       => array( __( 'Oldest line', 'stock-audit-for-woocommerce' ), $oldest ? get_date_from_gmt( $oldest, 'Y-m-d' ) : $none, $oldest ? $oldest : '', false ),
			/* translators: %d: months */
			'retention'    => array( __( 'History kept', 'stock-audit-for-woocommerce' ), $months ? sprintf( __( '%d months of lines, older months as totals', 'stock-audit-for-woocommerce' ), $months ) : __( 'Forever', 'stock-audit-for-woocommerce' ), $months ? $months : 'forever', false ),
			'rebuild'      => array( __( 'Rebuilt history', 'stock-audit-for-woocommerce' ), $rebuild['status'] . ( 'done' === $rebuild['status'] ? ' (' . (int) $rebuild['lines'] . ')' : '' ), $rebuild['status'], 'failed' === $rebuild['status'] ),
			'db_check'     => array( __( 'Direct database check', 'stock-audit-for-woocommerce' ), (string) SettingsReader::value( 'background_checks', 'db_check_interval', 'daily' ) . ( ! empty( $check['at'] ) ? ' · ' . get_date_from_gmt( $check['at'], 'Y-m-d H:i' ) : '' ), ! empty( $check['at'] ) ? $check['at'] : '', false ),
			'late_jobs'    => array( __( 'Background jobs overdue', 'stock-audit-for-woocommerce' ), (string) $late, $late, $late > 0 ),
			'failed_jobs'  => array( __( 'Background jobs failed (7 days)', 'stock-audit-for-woocommerce' ), (string) $failed, $failed, $failed > 0 ),
			'export_dir'   => array( __( 'Export folder', 'stock-audit-for-woocommerce' ), $folder['text'], $folder['ok'] ? 'ok' : 'problem', ! $folder['ok'] ),
			'integrations' => array( __( 'Integrations active', 'stock-audit-for-woocommerce' ), $plugins ? implode( ', ', $plugins ) : $none, implode( ',', $plugins ), false ),
		);
	}

	/**
	 * The section on WooCommerce → Status.
	 *
	 * @return void
	 */
	public static function wooSection() {
		echo View::admin( 'status-report', array( 'facts' => self::facts() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The template escapes.
	}

	/**
	 * Site Health → Info.
	 *
	 * @param array<string, mixed> $info Sections.
	 * @return array<string, mixed>
	 */
	public static function debugInfo( $info ) {
		$fields = array();
		foreach ( self::facts() as $key => $fact ) {
			$fields[ $key ] = array(
				'label' => $fact[0],
				'value' => $fact[1],
				'debug' => $fact[2],
			);
		}
		$info['stock-audit-for-woocommerce'] = array(
			'label'  => __( 'Stock Audit for WooCommerce', 'stock-audit-for-woocommerce' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * Site Health tests.
	 *
	 * @param array<string, mixed> $tests Tests.
	 * @return array<string, mixed>
	 */
	public static function tests( $tests ) {
		$tests['direct']['ext_sia_database']     = array(
			'label' => __( 'Stock Audit database', 'stock-audit-for-woocommerce' ),
			'test'  => array( __CLASS__, 'testDatabase' ),
		);
		$tests['direct']['ext_sia_background']   = array(
			'label' => __( 'Stock Audit background jobs', 'stock-audit-for-woocommerce' ),
			'test'  => array( __CLASS__, 'testBackground' ),
		);
		$tests['direct']['ext_sia_export_files'] = array(
			'label' => __( 'Stock Audit export files', 'stock-audit-for-woocommerce' ),
			'test'  => array( __CLASS__, 'testExportFolder' ),
		);
		return $tests;
	}

	/**
	 * Test: tables are at the current version.
	 *
	 * @return array<string, mixed>
	 */
	public static function testDatabase() {
		$ok = Installer::DB_VERSION === (string) get_option( Installer::OPTION_VERSION, '' );
		return self::result(
			'ext_sia_database',
			$ok ? 'good' : 'critical',
			$ok ? __( 'Stock Audit\'s tables are up to date', 'stock-audit-for-woocommerce' ) : __( 'Stock Audit\'s tables need updating', 'stock-audit-for-woocommerce' ),
			$ok ? __( 'The stock ledger tables match this version of the plugin.', 'stock-audit-for-woocommerce' ) : __( 'The tables are updated on the next admin page load. If this stays, deactivate and activate Stock Audit for WooCommerce.', 'stock-audit-for-woocommerce' )
		);
	}

	/**
	 * Test: no background job is long overdue.
	 *
	 * @return array<string, mixed>
	 */
	public static function testBackground() {
		$late = self::lateJobs();
		return self::result(
			'ext_sia_background',
			$late ? 'recommended' : 'good',
			/* translators: %d: number of jobs */
			$late ? sprintf( _n( '%d Stock Audit background job is overdue', '%d Stock Audit background jobs are overdue', $late, 'stock-audit-for-woocommerce' ), $late ) : __( 'Stock Audit background jobs are running', 'stock-audit-for-woocommerce' ),
			$late ? __( 'Exports, alerts, the database check, history rebuild and retention run through WooCommerce\'s Action Scheduler, which needs WP-Cron or site traffic. Check WooCommerce → Status → Scheduled Actions (group "ext_sia").', 'stock-audit-for-woocommerce' ) : __( 'Nothing waits longer than it should.', 'stock-audit-for-woocommerce' )
		);
	}

	/**
	 * Test: the export folder exists and is closed to the web.
	 *
	 * @return array<string, mixed>
	 */
	public static function testExportFolder() {
		$folder = self::exportFolder();
		return self::result(
			'ext_sia_export_files',
			$folder['ok'] ? 'good' : 'recommended',
			$folder['ok'] ? __( 'Stock Audit export files are protected', 'stock-audit-for-woocommerce' ) : __( 'Stock Audit export files may be reachable', 'stock-audit-for-woocommerce' ),
			$folder['text']
		);
	}

	/**
	 * Overdue pending actions of the plugin's group.
	 *
	 * @return int
	 */
	public static function lateJobs() {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return 0;
		}
		return count(
			as_get_scheduled_actions(
				array(
					'group'        => 'ext_sia',
					'status'       => 'pending',
					'date'         => gmdate( 'Y-m-d H:i:s', time() - self::LATE ),
					'date_compare' => '<=',
					'per_page'     => 100,
				),
				'ids'
			)
		);
	}

	/**
	 * Failed actions of the plugin's group in the last 7 days.
	 *
	 * @return int
	 */
	public static function failedJobs() {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return 0;
		}
		return count(
			as_get_scheduled_actions(
				array(
					'group'        => 'ext_sia',
					'status'       => 'failed',
					'date'         => gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS ),
					'date_compare' => '>=',
					'per_page'     => 100,
				),
				'ids'
			)
		);
	}

	/**
	 * Export folder state.
	 *
	 * @return array<string, mixed> ok, text.
	 */
	public static function exportFolder() {
		$dir = ExportBuilder::dir();
		if ( ! is_dir( $dir ) || ! wp_is_writable( $dir ) ) {
			return array(
				'ok'   => false,
				'text' => __( 'The export folder in uploads cannot be written: exports and scheduled reports will fail.', 'stock-audit-for-woocommerce' ),
			);
		}
		if ( ! file_exists( $dir . '.htaccess' ) || ! file_exists( $dir . 'index.php' ) ) {
			return array(
				'ok'   => false,
				'text' => __( 'The export folder has no .htaccess or index.php. Files have random names and are deleted after 7 days, but the folder should also be closed to the web.', 'stock-audit-for-woocommerce' ),
			);
		}
		return array(
			'ok'   => true,
			'text' => __( 'Writable, closed to the web (.htaccess), files deleted after 7 days. On Nginx, also deny the folder uploads/ext-sia-exports in the server settings.', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * A Site Health result.
	 *
	 * @param string $test        Test id.
	 * @param string $status      good, recommended or critical.
	 * @param string $label       Label.
	 * @param string $description Description.
	 * @return array<string, mixed>
	 */
	private static function result( $test, $status, $label, $description ) {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'Stock Audit', 'stock-audit-for-woocommerce' ),
				'color' => 'good' === $status ? 'blue' : ( 'critical' === $status ? 'red' : 'orange' ),
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => '',
			'test'        => $test,
		);
	}
}

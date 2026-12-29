<?php
/**
 * Module 1 tests: tables, migrations, capabilities, compatibility, settings, uninstall.
 *
 * @package EXT_SIA
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\Installer;
use EXT_SIA\Core\Uninstaller;
use EXT_SIA\Core\Woo\WooSettings;
use EXT_SIA\Core\Woo\WooSettingsTab;
use EXT_SIA\Etc\Configs;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Installer, capabilities, settings and uninstall tests.
 */
class InstallerTest extends TestCase {

	/**
	 * Settings option before each test, restored afterwards.
	 *
	 * @var mixed
	 */
	private $savedSettings;

	/**
	 * Site data moved aside while a test runs the real uninstaller, or null.
	 *
	 * @var array|null
	 */
	private $siteBackup = null;

	/**
	 * Suffix of the tables kept aside during a destructive test.
	 */
	const BACKUP_SUFFIX = '_siabak';

	/**
	 * Back up the settings option.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		$this->savedSettings = get_option( Configs::EXT_SETTINGS_KEY, null );
	}

	/**
	 * Restore the settings option and make sure everything is installed.
	 *
	 * @return void
	 */
	protected function tear_down() {
		if ( null === $this->savedSettings ) {
			delete_option( Configs::EXT_SETTINGS_KEY );
		} else {
			update_option( Configs::EXT_SETTINGS_KEY, $this->savedSettings );
		}
		$_POST = array();
		wp_set_current_user( 0 );
		Installer::install();
		if ( null !== $this->siteBackup ) {
			$this->restoreSiteData();
		}
		parent::tear_down();
	}

	/**
	 * Moves the site's plugin data aside before a test runs the real
	 * uninstaller, so the dev site keeps its history (tables, ext_sia_ options,
	 * saved views, fallback costs, capabilities). Tables are renamed, not
	 * copied, so this is instant at any size; empty tables take their place.
	 *
	 * @return void
	 */
	private function protectSiteData() {
		global $wpdb;
		foreach ( Installer::models() as $model ) {
			$backup = $model::tableName() . self::BACKUP_SUFFIX;
			$found  = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $backup ) ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			if ( $found ) {
				$this->fail( "Backup table {$backup} is left from an interrupted run. Rename it back to " . $model::tableName() . ' (after dropping the empty one) before running this test.' );
			}
		}

		$backup = array(
			'tables'   => array(),
			'options'  => $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'ext_sia_' ) . '%' ), ARRAY_A ), // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			'usermeta' => $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->usermeta} WHERE meta_key = %s", 'ext_sia_saved_views' ), ARRAY_A ), // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			'postmeta' => $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->postmeta} WHERE meta_key = %s", '_ext_sia_cost' ), ARRAY_A ), // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			'roles'    => array(),
			'counter'  => null,
		);
		foreach ( wp_roles()->roles as $name => $role ) {
			$backup['roles'][ $name ] = array_intersect_key( (array) $role['capabilities'], array_flip( Capabilities::all() ) );
		}
		if ( isset( wp_roles()->roles[ Capabilities::COUNTER_ROLE ] ) ) {
			$backup['counter'] = wp_roles()->roles[ Capabilities::COUNTER_ROLE ];
		}

		foreach ( Installer::models() as $model ) {
			if ( $model::tableExists() ) {
				$table = $model::tableName();
				$wpdb->query( 'RENAME TABLE `' . esc_sql( $table ) . '` TO `' . esc_sql( $table . self::BACKUP_SUFFIX ) . '`' ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
				$backup['tables'][] = $table;
			}
		}
		$this->siteBackup = $backup;
		Installer::install();
	}

	/**
	 * Puts back what protectSiteData() moved aside.
	 *
	 * @return void
	 */
	private function restoreSiteData() {
		global $wpdb;
		$backup = $this->siteBackup;

		foreach ( $backup['tables'] as $table ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			$wpdb->query( 'RENAME TABLE `' . esc_sql( $table . self::BACKUP_SUFFIX ) . '` TO `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}

		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'ext_sia_' ) . '%' ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		foreach ( $backup['options'] as $row ) {
			$wpdb->insert( $wpdb->options, $row ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
		}
		foreach ( array(
			'usermeta' => 'ext_sia_saved_views',
			'postmeta' => '_ext_sia_cost',
		) as $key => $meta_key ) {
			$table = 'usermeta' === $key ? $wpdb->usermeta : $wpdb->postmeta;
			$wpdb->delete( $table, array( 'meta_key' => $meta_key ) ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			foreach ( $backup[ $key ] as $row ) {
				$wpdb->insert( $table, $row ); // phpcs:ignore WordPress.DB -- Test-only query on the test's own data.
			}
		}
		wp_cache_flush();

		if ( $backup['counter'] && ! get_role( Capabilities::COUNTER_ROLE ) ) {
			add_role( Capabilities::COUNTER_ROLE, $backup['counter']['name'], $backup['counter']['capabilities'] );
		}
		foreach ( $backup['roles'] as $name => $caps ) {
			$role = get_role( $name );
			if ( ! $role ) {
				continue;
			}
			foreach ( Capabilities::all() as $cap ) {
				if ( array_key_exists( $cap, $caps ) ) {
					$role->add_cap( $cap, (bool) $caps[ $cap ] );
				} else {
					$role->remove_cap( $cap );
				}
			}
		}
		$this->siteBackup = null;
	}

	/**
	 * Column names of a table.
	 *
	 * @param string $table Table name.
	 * @return string[]
	 */
	private function columns( $table ) {
		global $wpdb;
		return $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from the model; SHOW statements take no placeholders.
	}

	/**
	 * Index names of a table.
	 *
	 * @param string $table Table name.
	 * @return string[]
	 */
	private function indexes( $table ) {
		global $wpdb;
		return array_unique( $wpdb->get_col( "SHOW INDEX FROM `{$table}`", 2 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from the model; SHOW statements take no placeholders.
	}

	/**
	 * An administrator user ID.
	 *
	 * @return int
	 */
	private function adminId() {
		$ids = get_users(
			array(
				'role'   => 'administrator',
				'fields' => 'ID',
				'number' => 1,
			)
		);
		$this->assertNotEmpty( $ids, 'The test site needs an administrator.' );
		return (int) $ids[0];
	}

	/**
	 * Every model's table exists after install.
	 */
	public function test_all_tables_exist() {
		Installer::install();
		$this->assertCount( 13, Installer::models() );
		foreach ( Installer::models() as $model ) {
			$this->assertTrue( $model::tableExists(), $model::tableName() . ' is missing' );
		}
	}

	/**
	 * The ledger table has every SPEC 11.2 column and index, plus the M2
	 * setting columns (setting, old_value, new_value).
	 */
	public function test_ledger_matches_spec() {
		$table    = \EXT_SIA\Models\Ledger::tableName();
		$expected = array( 'id', 'product_id', 'parent_id', 'location_id', 'event_id', 'type', 'source', 'reason_id', 'qty_before', 'qty_change', 'qty_after', 'unit_cost', 'unit_price', 'user_id', 'order_id', 'order_item_id', 'ref_type', 'ref_id', 'corrects_id', 'note', 'attachment_id', 'is_rebuilt', 'setting', 'old_value', 'new_value', 'created_at' );
		$this->assertSame( $expected, $this->columns( $table ) );

		$indexes = $this->indexes( $table );
		foreach ( array( 'PRIMARY', 'product_created', 'created_at', 'order_id', 'reason_created', 'user_created', 'location_created', 'event_id', 'type_created' ) as $index ) {
			$this->assertContains( $index, $indexes );
		}
	}

	/**
	 * Other tables carry the SPEC 11.2 columns.
	 */
	public function test_other_tables_have_spec_columns() {
		$spec = array(
			\EXT_SIA\Models\Events::class          => array( 'id', 'kind', 'source', 'user_id', 'line_count', 'created_at' ),
			\EXT_SIA\Models\Reasons::class         => array( 'id', 'label', 'slug', 'direction', 'is_shrinkage', 'note_required', 'photo_required', 'sort', 'status' ),
			\EXT_SIA\Models\PriceHistory::class    => array( 'id', 'product_id', 'field', 'old_value', 'new_value', 'user_id', 'source', 'created_at' ),
			\EXT_SIA\Models\Counts::class          => array( 'id', 'title', 'kind', 'scope', 'location_id', 'blind', 'status', 'scheduled_for', 'created_by', 'approved_by', 'applied_at', 'undone_at', 'created_at' ),
			\EXT_SIA\Models\CountLines::class      => array( 'id', 'count_id', 'product_id', 'section', 'assigned_to', 'counted_by', 'expected_at_count', 'counted_qty', 'recount_qty', 'recount_by', 'status', 'reason_id', 'note', 'counted_at' ),
			\EXT_SIA\Models\CountScans::class      => array( 'id', 'count_id', 'line_id', 'code', 'qty', 'user_id', 'device', 'created_at' ),
			\EXT_SIA\Models\Adjustments::class     => array( 'id', 'status', 'reason_id', 'note', 'created_by', 'approved_by', 'applied_at', 'undone_at' ),
			\EXT_SIA\Models\AdjustmentLines::class => array( 'id', 'adjustment_id', 'product_id', 'location_id', 'mode', 'qty', 'qty_before', 'qty_after' ),
			\EXT_SIA\Models\Anomalies::class       => array( 'id', 'rule', 'product_id', 'ledger_ids', 'details', 'severity', 'status', 'reviewed_by', 'review_note', 'reviewed_at', 'alerted_at', 'created_at' ),
			\EXT_SIA\Models\PeriodTotals::class    => array( 'period', 'product_id', 'location_id', 'opening', 'sales', 'refunds', 'receipts', 'adjustments', 'transfers', 'closing' ),
			\EXT_SIA\Models\ReportsSchedule::class => array( 'id', 'report', 'filters', 'format', 'recipients', 'frequency', 'next_run' ),
		);
		foreach ( $spec as $model => $columns ) {
			$actual = $this->columns( $model::tableName() );
			foreach ( $columns as $column ) {
				$this->assertContains( $column, $actual, $model::tableName() . ".{$column} is missing" );
			}
		}
	}

	/**
	 * Running install again changes nothing and raises no database error.
	 */
	public function test_install_is_idempotent() {
		global $wpdb;
		Installer::install();
		$before           = $this->columns( \EXT_SIA\Models\Ledger::tableName() );
		$wpdb->last_error = '';
		Installer::install();
		$this->assertSame( '', $wpdb->last_error );
		$this->assertSame( $before, $this->columns( \EXT_SIA\Models\Ledger::tableName() ) );
		$this->assertSame( Installer::DB_VERSION, get_option( Installer::OPTION_VERSION ) );
	}

	/**
	 * A different stored schema version triggers an upgrade on the next maybeInstall().
	 */
	public function test_schema_version_change_upgrades() {
		update_option( Installer::OPTION_VERSION, '0', false );
		$fired = did_action( 'ext_sia_installed' );
		Installer::maybeInstall();
		$this->assertSame( Installer::DB_VERSION, get_option( Installer::OPTION_VERSION ) );
		$this->assertSame( $fired + 1, did_action( 'ext_sia_installed' ) );

		Installer::maybeInstall();
		$this->assertSame( $fired + 1, did_action( 'ext_sia_installed' ), 'Same version must not reinstall.' );
	}

	/**
	 * Administrators and shop managers get every capability.
	 */
	public function test_full_access_roles_have_all_caps() {
		foreach ( Capabilities::FULL_ACCESS_ROLES as $role_name ) {
			$role = get_role( $role_name );
			$this->assertNotNull( $role, "{$role_name} role missing" );
			foreach ( Capabilities::all() as $cap ) {
				$this->assertTrue( $role->has_cap( $cap ), "{$role_name} lacks {$cap}" );
			}
		}
	}

	/**
	 * The Stock Counter role can only read and count.
	 */
	public function test_stock_counter_role_is_count_only() {
		$role = get_role( Capabilities::COUNTER_ROLE );
		$this->assertNotNull( $role );
		$granted = array_keys( array_filter( $role->capabilities ) );
		sort( $granted );
		$expected = array( 'read', Capabilities::COUNT_STOCK );
		sort( $expected );
		$this->assertSame( $expected, $granted );
	}

	/**
	 * HPOS and cart/checkout blocks compatibility are declared.
	 */
	public function test_compatibility_declared() {
		$controller = wc_get_container()->get( \Automattic\WooCommerce\Internal\Features\FeaturesController::class );
		foreach ( array( 'custom_order_tables', 'cart_checkout_blocks' ) as $feature ) {
			$info = $controller->get_compatible_plugins_for_feature( $feature );
			$this->assertContains( EXT_SIA_PLUGIN_BASENAME, $info['compatible'], "{$feature} not declared" );
		}
	}

	/**
	 * Saving settings stores only sanitised values.
	 */
	public function test_settings_save_sanitises() {
		wp_set_current_user( $this->adminId() );
		WooSettingsTab::init( \EXT_SIA\Plugin::SETTINGS_TAB, 'Stock Audit' );

		$_POST = array(
			'ext_sia_settings_section' => 'alerts',
			'alerts'                   => array(
				'webhook_url'           => 'javascript:alert(1)',
				'slack_webhook_url'     => 'https://hooks.slack.com/services/T/B/X',
				'alert_frequency'       => 'bogus',
				'repeated_adjust_count' => 'abc',
				'repeated_adjust_hours' => '0',
				'business_days'         => array( '1', '9', '<b>' ),
				'alert_emails'          => "<script>x</script>a@example.com\nb@example.com",
			),
		);
		WooSettingsTab::init( \EXT_SIA\Plugin::SETTINGS_TAB, 'Stock Audit' )->save_settings();

		$alerts = WooSettings::getSettings()['alerts'];
		$this->assertSame( '', $alerts['webhook_url']['value'] );
		$this->assertSame( 'https://hooks.slack.com/services/T/B/X', $alerts['slack_webhook_url']['value'] );
		$this->assertSame( 'immediate', $alerts['alert_frequency']['value'] );
		$this->assertSame( 3, $alerts['repeated_adjust_count']['value'] );
		$this->assertSame( 1, $alerts['repeated_adjust_hours']['value'] );
		$this->assertSame( array( '1' ), $alerts['business_days']['value'] );
		$this->assertStringNotContainsString( '<script>', $alerts['alert_emails']['value'] );
		$this->assertStringContainsString( "a@example.com\nb@example.com", $alerts['alert_emails']['value'] );
	}

	/**
	 * B10: values that cannot be used are refused with a message: a bad time
	 * keeps the saved one, bad email addresses are dropped, and a number moved
	 * to its lowest or highest allowed value says so.
	 */
	public function test_settings_save_reports_bad_values() {
		if ( ! class_exists( 'WC_Admin_Settings' ) ) {
			include_once WC_ABSPATH . 'includes/admin/class-wc-admin-settings.php';
		}
		$errors = new \ReflectionProperty( 'WC_Admin_Settings', 'errors' );
		$errors->setAccessible( true );
		$errors->setValue( null, array() );
		wp_set_current_user( $this->adminId() );

		$_POST = array(
			'ext_sia_settings_section' => 'alerts',
			'alerts'                   => array(
				'business_hours_from'   => '25:99',
				'business_hours_to'     => '7:30',
				'alert_emails'          => "not-an-email\nok@example.com",
				'repeated_adjust_count' => '-5',
				'repeated_adjust_hours' => '24',
			),
		);
		WooSettingsTab::init( \EXT_SIA\Plugin::SETTINGS_TAB, 'Stock Audit' )->save_settings();

		$alerts = WooSettings::getSettings()['alerts'];
		$this->assertMatchesRegularExpression( '/^\d{2}:\d{2}$/', $alerts['business_hours_from']['value'], 'The saved time was kept.' );
		$this->assertNotSame( '25:99', $alerts['business_hours_from']['value'] );
		$this->assertSame( '07:30', $alerts['business_hours_to']['value'], 'H:MM is accepted as HH:MM.' );
		$this->assertSame( 'ok@example.com', $alerts['alert_emails']['value'] );
		$this->assertSame( 2, $alerts['repeated_adjust_count']['value'] );

		$messages = implode( "\n", (array) $errors->getValue() );
		$this->assertStringContainsString( 'Business hours from', $messages );
		$this->assertStringContainsString( 'not-an-email', $messages );
		$this->assertStringContainsString( 'the lowest value allowed is 2', $messages );
		$this->assertStringNotContainsString( 'Business hours to', $messages );

		// Empty hours are not saved either.
		$errors->setValue( null, array() );
		$_POST['alerts']['business_hours_to'] = '';
		WooSettingsTab::init( \EXT_SIA\Plugin::SETTINGS_TAB, 'Stock Audit' )->save_settings();
		$this->assertSame( '07:30', WooSettings::getSettings()['alerts']['business_hours_to']['value'] );
		$this->assertStringContainsString( 'Business hours to', implode( "\n", (array) $errors->getValue() ) );
		$errors->setValue( null, array() );
	}

	/**
	 * Users without ext_sia_manage_settings cannot save.
	 */
	public function test_settings_save_needs_capability() {
		wp_set_current_user( 0 );
		update_option( Configs::EXT_SETTINGS_KEY, array() );
		$_POST = array(
			'ext_sia_settings_section' => 'uninstall',
			'uninstall'                => array( 'remove_data' => '1' ),
		);
		WooSettingsTab::init( \EXT_SIA\Plugin::SETTINGS_TAB, 'Stock Audit' )->save_settings();
		$this->assertFalse( Uninstaller::shouldRemoveData() );
	}

	/**
	 * Defaults: history is kept on uninstall.
	 */
	public function test_uninstall_keeps_history_by_default() {
		delete_option( Configs::EXT_SETTINGS_KEY );
		$this->assertFalse( Uninstaller::shouldRemoveData() );
		Uninstaller::cleanupSite();
		foreach ( Installer::models() as $model ) {
			$this->assertTrue( $model::tableExists() );
		}
		$this->assertNotNull( get_role( Capabilities::COUNTER_ROLE ) );
	}

	/**
	 * Deactivation removes the waiting steps of a count or bulk adjustment
	 * that is being applied or undone. After reactivation the next admin page
	 * queues them again, so none stays "applying" or "undoing" for ever.
	 */
	public function test_jobs_cut_short_by_deactivation_resume_after_reactivation() {
		global $wpdb;
		$now = current_time( 'mysql', true );
		$wpdb->insert(
			\EXT_SIA\Models\Counts::tableName(),
			array(
				'status'     => 'applying',
				'created_at' => $now,
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test-only row, removed below.
		$count = (int) $wpdb->insert_id;
		$wpdb->insert(
			\EXT_SIA\Models\Adjustments::tableName(),
			array(
				'status'     => 'undoing',
				'created_at' => $now,
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test-only row, removed below.
		$adjustment = (int) $wpdb->insert_id;
		$hooks      = array(
			array( \EXT_SIA\Services\Counts\CountApplier::HOOK_APPLY, $count ),
			array( \EXT_SIA\Services\Adjustments\AdjustmentService::HOOK_UNDO, $adjustment ),
		);
		try {
			\EXT_SIA\ext_sia_deactivate();
			Installer::activate();
			Installer::resumeJobs();
			foreach ( $hooks as $hook ) {
				$this->assertTrue( \EXT_SIA\Core\Scheduler::has( $hook[0], array( $hook[1] ) ), $hook[0] . ' queued again.' );
			}
			$this->assertFalse( get_option( Installer::RESUME_OPTION, false ), 'Checked once after activation, not on every page.' );
		} finally {
			foreach ( $hooks as $hook ) {
				\EXT_SIA\Core\Scheduler::cancel( $hook[0], array( $hook[1] ) );
			}
			$wpdb->delete( \EXT_SIA\Models\Counts::tableName(), array( 'id' => $count ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test-only row.
			$wpdb->delete( \EXT_SIA\Models\Adjustments::tableName(), array( 'id' => $adjustment ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Test-only row.
		}
	}

	/**
	 * When chosen, uninstall removes tables, options, caps and the role.
	 * The site's real data is moved aside first and put back in tear_down().
	 */
	public function test_uninstall_removes_everything_when_chosen() {
		$this->protectSiteData();
		update_option(
			Configs::EXT_SETTINGS_KEY,
			array( 'uninstall' => array( 'remove_data' => array( 'value' => true ) ) )
		);
		$exports = \EXT_SIA\Services\Export\ExportBuilder::dir();
		// Any file name, a dot file and one starting with a comma or "!" included.
		foreach ( array( 'test-export.csv', '.test-hidden', ',test-comma.csv', '!test-bang.csv' ) as $name ) {
			file_put_contents( $exports . $name, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- Test reads or writes a temporary file.
		}
		Uninstaller::cleanupSite();
		$this->assertDirectoryDoesNotExist( $exports, 'Export files go too.' );

		foreach ( Installer::models() as $model ) {
			$this->assertFalse( $model::tableExists(), $model::tableName() . ' still exists' );
		}
		$this->assertFalse( get_option( Configs::EXT_SETTINGS_KEY ) );
		$this->assertFalse( get_option( Installer::OPTION_VERSION ) );
		$this->assertNull( get_role( Capabilities::COUNTER_ROLE ) );
		$this->assertFalse( get_role( 'administrator' )->has_cap( Capabilities::VIEW_LEDGER ) );
	}
}

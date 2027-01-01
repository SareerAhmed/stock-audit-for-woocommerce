<?php
/**
 * Server-rendered admin pages (BUILD-PLAN 5.21)
 *
 * @package EXT_SIA\Tests\Integration
 */

namespace EXT_SIA\Tests\Integration;

use EXT_SIA\Controllers\BackendController;
use Yoast\PHPUnitPolyfills\TestCases\TestCase;

/**
 * Class AdminPagesTest
 *
 * Every plugin admin page, and every tab of the tabbed ones, renders as a
 * plain WordPress admin page: a .wrap with its heading and content, no
 * React mount point and no PHP notices.
 *
 * @package EXT_SIA\Tests\Integration
 */
class AdminPagesTest extends TestCase {

	/**
	 * User before the test.
	 *
	 * @var int
	 */
	private $user = 0;

	/**
	 * Runs as an administrator.
	 *
	 * @return void
	 */
	protected function set_up() {
		parent::set_up();
		$this->user = get_current_user_id();
		$ids        = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		wp_set_current_user( (int) $ids[0] );
	}

	/**
	 * Restores the user and the query string.
	 *
	 * @return void
	 */
	protected function tear_down() {
		$_GET = array();
		wp_set_current_user( $this->user );
		parent::tear_down();
	}

	/**
	 * Every settings section shows its name and what it is for.
	 *
	 * @return void
	 */
	public function test_settings_sections_have_descriptions() {
		$labels       = \EXT_SIA\Etc\Configs::getSectionLabels();
		$descriptions = \EXT_SIA\Etc\Configs::getSectionDescriptions();
		$this->assertSame( array_keys( $labels ), array_keys( $descriptions ) );
		$_GET['section'] = 'retention';
		ob_start();
		\EXT_SIA\Core\Woo\WooSettingsTab::init( \EXT_SIA\Plugin::SETTINGS_TAB, 'Stock Audit' )->settings_tab();
		$html = (string) ob_get_clean();
		unset( $_GET['section'] );
		$this->assertStringContainsString( '<h2>' . esc_html( $labels['retention'] ) . '</h2>', $html );
		$this->assertStringContainsString( esc_html( $descriptions['retention'] ), $html );
	}

	/**
	 * Help tips: WooCommerce markup, escaped, keyboard reachable; settings
	 * fields show their help as a tip, not as a paragraph.
	 *
	 * @return void
	 */
	public function test_help_tips() {
		$html = \EXT_SIA\Controllers\Admin\AdminUi::tipHtml( 'Stock <b>"now"</b>' );
		$this->assertStringContainsString( 'class="woocommerce-help-tip"', $html );
		$this->assertStringContainsString( 'tabindex="0"', $html );
		$this->assertStringContainsString( 'data-tip="Stock &quot;now&quot;"', $html );
		$this->assertStringNotContainsString( '<b>', $html );
		$this->assertSame( '', \EXT_SIA\Controllers\Admin\AdminUi::tipHtml( '' ) );

		$renderer = \EXT_SIA\Core\Woo\WooSettingsRenderer::getInstance();
		$field    = \EXT_SIA\Etc\Configs::getDefaults()['retention']['retention_months'];
		$row      = $renderer->getField( $field['type'] )->renderFieldRow( 'retention', 'retention_months', $field );
		$this->assertStringContainsString( 'woocommerce-help-tip', $row );
		$this->assertStringNotContainsString( '<p class="description">', $row );
	}

	/**
	 * B13: the history rebuild status uses singular and plural forms and
	 * does not show "Reading orders: 0 of N" before the first batch.
	 *
	 * @return void
	 */
	public function test_rebuild_status_text() {
		$done = \EXT_SIA\Controllers\Admin\ToolsPage::statusText(
			array(
				'status'   => 'done',
				'done'     => 1,
				'lines'    => 2,
				'products' => 1,
			)
		);
		$this->assertStringContainsString( '1 order read', $done );
		$this->assertStringContainsString( '2 lines rebuilt for 1 product ', $done );
		$start = \EXT_SIA\Controllers\Admin\ToolsPage::statusText(
			array(
				'status' => 'running',
				'done'   => 0,
				'total'  => 12,
			)
		);
		$this->assertStringNotContainsString( '0 of 12', $start );
		$this->assertStringContainsString( '12 orders to read', $start );
	}

	/**
	 * Every registered page has a server-rendered page class.
	 *
	 * @return void
	 */
	public function test_every_page_has_a_page_class() {
		foreach ( BackendController::pages() as $slug => $page ) {
			$this->assertNotSame( '', BackendController::pageClass( $page['page'] ), $slug );
		}
	}

	/**
	 * Pages and tabs render their WordPress admin markup.
	 *
	 * @dataProvider pageProvider
	 *
	 * @param array<string, string> $query  Query string.
	 * @param string[]              $expect Text the page shows.
	 * @return void
	 */
	public function test_page_renders( array $query, array $expect ) {
		$html = $this->render( $query );
		$this->assertStringContainsString( 'class="wrap ext-sia-page', $html );
		$this->assertStringNotContainsString( 'ext-sia-admin-root', $html );
		$this->assertStringNotContainsString( 'Warning:', $html );
		$this->assertStringNotContainsString( 'Notice:', $html );
		// An element id becomes a global (window.exports); these names make
		// core's UMD scripts (hoverintent-js for the admin bar) fail.
		$this->assertDoesNotMatchRegularExpression( '/\\sid="(exports|module|define|require)"/', $html );
		foreach ( $expect as $text ) {
			$this->assertStringContainsString( $text, $html );
		}
	}

	/**
	 * Pages and tabs to render.
	 *
	 * @return array<string, array<int, mixed>>
	 */
	public static function pageProvider() {
		return array(
			'ledger'              => array( array( 'page' => 'ext-sia-ledger' ), array( 'Stock Ledger' ) ),
			'adjustments'         => array( array( 'page' => 'ext-sia-adjustments' ), array( 'Stock Adjustments', 'nav-tab-wrapper' ) ),
			'adjustments receive' => array(
				array(
					'page' => 'ext-sia-adjustments',
					'tab'  => 'receive',
				),
				array( 'Stock Adjustments' ),
			),
			'adjustments history' => array(
				array(
					'page' => 'ext-sia-adjustments',
					'tab'  => 'history',
				),
				array( 'Stock Adjustments' ),
			),
			'counts'              => array( array( 'page' => 'ext-sia-counts' ), array( 'Stock Counts' ) ),
			'reports variance'    => array( array( 'page' => 'ext-sia-reports' ), array( 'Stock Reports', 'nav-tab-wrapper' ) ),
			'reports period'      => array(
				array(
					'page' => 'ext-sia-reports',
					'tab'  => 'period',
				),
				array( 'Opening + movements = closing' ),
			),
			'reports valuation'   => array(
				array(
					'page' => 'ext-sia-reports',
					'tab'  => 'valuation',
				),
				array( 'Stock at the end of' ),
			),
			'reports shrinkage'   => array(
				array(
					'page' => 'ext-sia-reports',
					'tab'  => 'shrinkage',
				),
				array( 'ext-sia-tiles' ),
			),
			'anomalies'           => array( array( 'page' => 'ext-sia-anomalies' ), array( 'Stock Anomalies', 'subsubsub' ) ),
			'anomalies all'       => array(
				array(
					'page'   => 'ext-sia-anomalies',
					'status' => 'all',
				),
				array( 'Stock Anomalies' ),
			),
			// id="ext-sia-exports": a bare id="exports" became window.exports and broke core's hoverintent-js (admin bar menus).
			'tools'               => array( array( 'page' => 'ext-sia-tools' ), array( 'Rebuild past history', 'Scheduled reports', 'Your exports', 'id="ext-sia-exports"' ) ),
		);
	}

	/**
	 * Renders a page.
	 *
	 * @param array<string, string> $query Query string.
	 * @return string HTML.
	 */
	private function render( array $query ) {
		$_GET = $query;
		ob_start();
		BackendController::renderPage();
		return (string) ob_get_clean();
	}
}

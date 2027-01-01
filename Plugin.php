<?php
/**
 * Main plugin class
 *
 * @package EXT_SIA
 */

namespace EXT_SIA;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use EXT_SIA\Core\Installer;
use EXT_SIA\Core\Woo\WooSettingsTab;

/**
 * Main plugin class that handles core functionality and initialization.
 *
 * @package EXT_SIA
 * @since 1.0.0
 */
class Plugin extends \EXT_SIA\Core\BasePlugin {

	/**
	 * WooCommerce settings tab slug.
	 */
	const SETTINGS_TAB = 'stock-audit';

	/**
	 * Singleton instance of the plugin.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Constructor.
	 *
	 * @param string $pluginName The name of the plugin.
	 * @param string $version    The version number of the plugin.
	 * @since 1.0.0
	 */
	private function __construct( $pluginName, $version ) {
		parent::__construct( $pluginName, $version );
		add_action( 'init', array( $this, 'initializePlugin' ), 5 );
		add_action( 'init', array( $this, 'initializeSettings' ) );
	}

	/**
	 * Initializes and returns the singleton instance of the plugin.
	 *
	 * @since 1.0.0
	 * @return Plugin
	 */
	public static function boot() {
		if ( null === self::$instance ) {
			self::$instance = new self( 'Stock Audit for WooCommerce', EXT_SIA_VERSION );
		}
		return self::$instance;
	}

	/**
	 * Initializes plugin components (controllers). Runs on init priority 5.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function initializePlugin() {
		// Upgrade tables when the schema version changed since the last request.
		Installer::maybeInstall();
		// After activation: queue again any count or adjustment that deactivation cut short.
		add_action( 'admin_init', array( Installer::class, 'resumeJobs' ) );

		// Controllers are added here module by module (see docs/BUILD-PLAN.md).
		\EXT_SIA\Controllers\StockCaptureController::init();
		\EXT_SIA\Controllers\ProductController::init();
		\EXT_SIA\Controllers\ProductLocationsController::init();
		\EXT_SIA\Controllers\PriceCaptureController::init();
		\EXT_SIA\Controllers\OrderController::init();
		\EXT_SIA\Services\Adjustments\AdjustmentService::init();
		\EXT_SIA\Services\Counts\CountApplier::init();
		\EXT_SIA\Services\Counts\CountScheduler::init();
		\EXT_SIA\Services\Counts\CyclePlanner::init();
		\EXT_SIA\Services\Counts\CountSheetPdf::init();
		\EXT_SIA\Services\Labels\LabelSheet::init();
		\EXT_SIA\Services\Reports\VarianceExport::init();
		\EXT_SIA\Services\Reports\StockReportExport::init();
		\EXT_SIA\Controllers\CountScreenController::init();
		\EXT_SIA\Services\Anomalies\AnomalyEngine::init();
		\EXT_SIA\Services\Anomalies\DirectDbCheck::init();
		\EXT_SIA\Services\Alerts\AlertDispatcher::init();
		\EXT_SIA\Services\History\HistoryRebuilder::init();
		\EXT_SIA\Services\Export\ExportBuilder::init();
		\EXT_SIA\Services\Export\ScheduledReports::init();
		\EXT_SIA\Services\Retention\RetentionService::init();
		\EXT_SIA\Services\Privacy\PrivacyService::init();
		\EXT_SIA\Services\Status\StatusReport::init();
		// Integrations: each does nothing unless its plugin is active.
		\EXT_SIA\Services\Integrations\MultiLocations::init();
		\EXT_SIA\Services\Locations\OwnLocations::init();
		\EXT_SIA\Services\Integrations\OrderItemLinks::init();
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\EXT_SIA\Cli\AdjustCommand::register();
			\EXT_SIA\Cli\CountCommand::register();
			\EXT_SIA\Cli\RebuildHistoryCommand::register();
			\EXT_SIA\Cli\ExportCommand::register();
			\EXT_SIA\Cli\DemoCommand::register();
			\EXT_SIA\Cli\VerifyCommand::register();
			// Development only: Cli/Dev is not in the release zip (.distignore).
			if ( class_exists( \EXT_SIA\Cli\Dev\SeedCommand::class ) ) {
				\EXT_SIA\Cli\Dev\SeedCommand::register();
			}
		}
	}

	/**
	 * Sets up the WooCommerce settings tab.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function initializeSettings() {
		WooSettingsTab::init( self::SETTINGS_TAB, __( 'Stock Audit', 'stock-audit-for-woocommerce' ) );
	}

	/**
	 * Registers AJAX routes.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function onInit() {
		$ajaxRouter = new \EXT_SIA\Core\AjaxRouter();
		// Admin AJAX routes are registered here module by module.
		$ajaxRouter->init();
	}

	/**
	 * Adds the plugin's admin pages under WooCommerce.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function onAdminMenu() {
		\EXT_SIA\Controllers\BackendController::registerPages();
		\EXT_SIA\Controllers\CountScreenController::registerPage();
	}

	/**
	 * Registers the plugin's REST routes (namespace ext-sia/v1).
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function onRestApiInit() {
		\EXT_SIA\Controllers\Rest\ReasonsController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\PriceHistoryController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\LedgerController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\SavedViewsController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\ProductsController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\AdjustmentsController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\CountsController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\ReportsController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\AnomaliesController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\ToolsController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\ExportsController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\SchedulesController::init()->registerRoutes();
		\EXT_SIA\Controllers\Rest\LocationsController::init()->registerRoutes();
	}

	/**
	 * Enqueues admin assets on this plugin's screens only.
	 *
	 * @since 1.0.0
	 * @param string $hook_suffix The current admin page.
	 * @return void
	 */
	public function onAdminEnqueueScripts( $hook_suffix ) {
		$context = $this->adminAssetContext();
		if ( '' === $context ) {
			return;
		}

		$assetManager = new \EXT_SIA\Core\AssetManager();
		$assetManager->setLocalizedDataPrefix( 'EXT_SIA' );
		$assetManager->createAdminAsset( 'admin.css' );
		if ( 'product' === $context || 'product_list' === $context ) {
			if ( 'product' === $context ) {
				wp_enqueue_media();
			}
			$assetManager->createAdminAsset( 'product-reason.js', array( 'jquery' ), true );
			$assetManager->setLocalizedData(
				'productReason',
				array(
					'messages'    => array(
						'required' => __( 'Choose a reason for this stock change.', 'stock-audit-for-woocommerce' ),
						'note'     => __( 'This reason needs a note.', 'stock-audit-for-woocommerce' ),
						'photo'    => __( 'This reason needs a photo.', 'stock-audit-for-woocommerce' ),
					),
					'photoTitle'  => __( 'Photo for this stock change', 'stock-audit-for-woocommerce' ),
					'photoButton' => __( 'Use this photo', 'stock-audit-for-woocommerce' ),
				)
			);
		}
		$appHandle = '';
		if ( 'app' === $context ) {
			$page      = \EXT_SIA\Controllers\BackendController::currentPage();
			$appHandle = $assetManager->createScriptFromBuild( 'admin-app', 'admin' );
			$assetManager->setLocalizedData( 'admin', \EXT_SIA\Controllers\BackendController::bootData( $page['page'] ) );
			// WooCommerce's own enhanced selects (selectWoo) and admin styles, as on its screens (VERIFY-NOTES).
			wp_enqueue_script( 'selectWoo' );
			// WooCommerce's tipTip for the help tips (handle renamed in WooCommerce 10.x; the old one stays as an alias).
			wp_enqueue_script( wp_script_is( 'wc-jquery-tiptip', 'registered' ) ? 'wc-jquery-tiptip' : 'jquery-tiptip' );
			wp_enqueue_style( 'woocommerce_admin_styles' );
		}
		if ( 'count' === $context ) {
			$appHandle = $assetManager->createScriptFromBuild( 'count', 'count' );
			$assetManager->setLocalizedData( 'count', \EXT_SIA\Controllers\CountScreenController::bootData() );
		}
		$assetManager->registerAssets();
		if ( '' !== $appHandle ) {
			wp_set_script_translations( $appHandle, 'stock-audit-for-woocommerce', EXT_SIA_PLUGIN_DIR . 'languages' );
		}
		$assetManager->enqueueAdminAssets();
	}

	/**
	 * Which admin screen needs this plugin's assets.
	 *
	 * @return string "settings", "app", "count", "order", "product", "product_list" or empty.
	 */
	private function adminAssetContext() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( 'wc-settings' === $page && self::SETTINGS_TAB === $tab ) {
			return 'settings';
		}
		if ( null !== \EXT_SIA\Controllers\BackendController::currentPage() ) {
			return 'app';
		}
		if ( \EXT_SIA\Controllers\CountScreenController::isScreen() ) {
			return 'count';
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::get_order_admin_screen() === $screen->id ) {
			return 'order';
		}
		if ( $screen && 'product' === $screen->post_type ) {
			if ( 'post' === $screen->base ) {
				return 'product';
			}
			if ( 'edit' === $screen->base ) {
				return 'product_list';
			}
		}
		return '';
	}
}

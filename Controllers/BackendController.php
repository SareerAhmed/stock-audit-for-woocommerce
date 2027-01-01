<?php
/**
 * Admin pages
 *
 * @package EXT_SIA\Controllers
 */

namespace EXT_SIA\Controllers;

use EXT_SIA\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class BackendController
 *
 * Registers the plugin's screens as WooCommerce submenus (BUILD-PLAN N10)
 * and connects them to the WooCommerce admin header. Each screen is a React
 * page mounted in templates/app/root.php. Pages are added module by module.
 *
 * @package EXT_SIA
 * @subpackage Controllers
 * @since 1.0.0
 */
class BackendController {

	/**
	 * Admin page slug => array( title, menu title, capability, page key ).
	 *
	 * @return array<string, mixed>
	 */
	public static function pages() {
		return array(
			'ext-sia-ledger'      => array(
				'title'      => __( 'Stock Ledger', 'stock-audit-for-woocommerce' ),
				'menu'       => __( 'Stock Ledger', 'stock-audit-for-woocommerce' ),
				'capability' => Capabilities::VIEW_LEDGER,
				'page'       => 'ledger',
			),
			'ext-sia-adjustments' => array(
				'title'      => __( 'Stock Adjustments', 'stock-audit-for-woocommerce' ),
				'menu'       => __( 'Stock Adjustments', 'stock-audit-for-woocommerce' ),
				'capability' => Capabilities::ADJUST_STOCK,
				'page'       => 'adjustments',
			),
			'ext-sia-counts'      => array(
				'title'      => __( 'Stock Counts', 'stock-audit-for-woocommerce' ),
				'menu'       => __( 'Stock Counts', 'stock-audit-for-woocommerce' ),
				'capability' => Capabilities::APPROVE,
				'page'       => 'counts',
			),
			'ext-sia-reports'     => array(
				'title'      => __( 'Stock Reports', 'stock-audit-for-woocommerce' ),
				'menu'       => __( 'Stock Reports', 'stock-audit-for-woocommerce' ),
				'capability' => Capabilities::VIEW_LEDGER,
				'page'       => 'reports',
			),
			'ext-sia-locations'   => array(
				'title'      => __( 'Stock Locations', 'stock-audit-for-woocommerce' ),
				'menu'       => __( 'Stock Locations', 'stock-audit-for-woocommerce' ),
				'capability' => Capabilities::ADJUST_STOCK,
				'page'       => 'locations',
			),
			'ext-sia-anomalies'   => array(
				'title'      => __( 'Stock Anomalies', 'stock-audit-for-woocommerce' ),
				'menu'       => __( 'Stock Anomalies', 'stock-audit-for-woocommerce' ),
				'capability' => Capabilities::VIEW_LEDGER,
				'page'       => 'anomalies',
			),
			'ext-sia-tools'       => array(
				'title'      => __( 'Stock Audit Tools', 'stock-audit-for-woocommerce' ),
				'menu'       => __( 'Stock Audit Tools', 'stock-audit-for-woocommerce' ),
				'capability' => Capabilities::MANAGE_SETTINGS,
				'page'       => 'tools',
			),
		);
	}

	/**
	 * The capability WooCommerce gives its top-level menu (WC_Admin_Menus::admin_menu()).
	 */
	const WOO_MENU_CAP = 'edit_others_shop_orders';

	/**
	 * Adds the pages. Called from Plugin::onAdminMenu().
	 *
	 * They sit under WooCommerce. A user who cannot open the WooCommerce menu
	 * (the Stock Clerk role) gets them under a "Stock Audit" menu of their
	 * own instead: under WooCommerce, WordPress would make the first page the
	 * menu's parent and WooCommerce would then remove it from the list
	 * (WC_Admin_Menus::menu_order_count()), and WordPress 7.2 answered that
	 * page with a 404 (VERIFY-NOTES 5.24).
	 *
	 * @return void
	 */
	public static function registerPages() {
		$parent = self::menuParent();
		foreach ( self::pages() as $slug => $page ) {
			$hook = add_submenu_page(
				$parent,
				$page['title'],
				$page['menu'],
				$page['capability'],
				$slug,
				array( __CLASS__, 'renderPage' )
			);
			if ( $hook && 'woocommerce' === $parent && function_exists( 'wc_admin_connect_page' ) ) {
				wc_admin_connect_page(
					array(
						'id'        => $slug,
						'screen_id' => $hook,
						'title'     => $page['title'],
						'path'      => add_query_arg( 'page', $slug, 'admin.php' ),
					)
				);
			}
		}
	}

	/**
	 * Where the pages go for the current user: the WooCommerce menu, or the
	 * plugin's own top-level menu. That menu uses the slug of the first page
	 * the user may see, as WordPress expects, so the page keeps one hook.
	 *
	 * @return string Parent menu slug.
	 */
	private static function menuParent() {
		if ( current_user_can( self::WOO_MENU_CAP ) ) {
			return 'woocommerce';
		}
		foreach ( self::pages() as $slug => $page ) {
			if ( current_user_can( $page['capability'] ) ) {
				add_menu_page(
					__( 'Stock Audit', 'stock-audit-for-woocommerce' ),
					__( 'Stock Audit', 'stock-audit-for-woocommerce' ),
					$page['capability'],
					$slug,
					array( __CLASS__, 'renderPage' ),
					'dashicons-clipboard',
					55.7
				);
				return $slug;
			}
		}
		return 'woocommerce';
	}

	/**
	 * The current plugin page, or null.
	 *
	 * @return array<string, mixed>|null slug, title, capability, page.
	 */
	public static function currentPage() {
		$slug  = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing.
		$pages = self::pages();
		if ( ! isset( $pages[ $slug ] ) ) {
			return null;
		}
		return array_merge( $pages[ $slug ], array( 'slug' => $slug ) );
	}

	/**
	 * Renders the current plugin page.
	 *
	 * @return void
	 */
	public static function renderPage() {
		$page = self::currentPage();
		if ( ! $page || ! current_user_can( $page['capability'] ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'stock-audit-for-woocommerce' ) );
		}
		$class = self::pageClass( $page['page'] );
		if ( '' === $class ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'stock-audit-for-woocommerce' ) );
		}
		call_user_func( array( $class, 'render' ) );
	}

	/**
	 * Server-rendered page class of a page (BUILD-PLAN 5.21).
	 *
	 * @param string $page Page key.
	 * @return string Class name, or empty.
	 */
	public static function pageClass( $page ) {
		$classes = array(
			'ledger'      => Admin\LedgerPage::class,
			'adjustments' => Admin\AdjustmentsPage::class,
			'counts'      => Admin\CountsPage::class,
			'reports'     => Admin\ReportsPage::class,
			'locations'   => Admin\LocationsPage::class,
			'anomalies'   => Admin\AnomaliesPage::class,
			'tools'       => Admin\ToolsPage::class,
		);
		return isset( $classes[ $page ] ) ? $classes[ $page ] : '';
	}

	/**
	 * Store settings for the admin scripts' number, money and date
	 * formatting (`window.EXT_SIA_admin`).
	 *
	 * @param string $page Page key.
	 * @return array<string, mixed>
	 */
	public static function bootData( $page ) {
		return array(
			'page'     => $page,
			'currency' => array(
				'symbol'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'position'  => get_option( 'woocommerce_currency_pos', 'left' ),
				'decimals'  => wc_get_price_decimals(),
				'decimal'   => wc_get_price_decimal_separator(),
				'thousands' => wc_get_price_thousand_separator(),
			),
			'timezone' => wp_timezone_string(),
			'locale'   => str_replace( '_', '-', determine_locale() ),
		);
	}
}

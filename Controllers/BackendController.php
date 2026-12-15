<?php
/**
 * Admin pages
 *
 * @package EXT_SIA\Controllers
 */

namespace EXT_SIA\Controllers;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;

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
	 * Admin page slug => array( title, menu title, capability, React page ).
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
	 * Adds the submenus. Called from Plugin::onAdminMenu().
	 *
	 * @return void
	 */
	public static function registerPages() {
		foreach ( self::pages() as $slug => $page ) {
			$hook = add_submenu_page(
				'woocommerce',
				$page['title'],
				$page['menu'],
				$page['capability'],
				$slug,
				array( __CLASS__, 'renderPage' )
			);
			if ( $hook && function_exists( 'wc_admin_connect_page' ) ) {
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
	 * Renders a page's React mount point.
	 *
	 * @return void
	 */
	public static function renderPage() {
		$page = self::currentPage();
		if ( ! $page || ! current_user_can( $page['capability'] ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'stock-audit-for-woocommerce' ) );
		}
		View::adminEcho(
			'app.root',
			array(
				'page'  => $page['page'],
				'title' => $page['title'],
				'built' => file_exists( EXT_SIA_PLUGIN_DIR . 'view/adminhtml/web/build/admin-app.js' ),
			)
		);
	}

	/**
	 * Boot data for the React app (`window.EXT_SIA_admin`).
	 *
	 * @param string $page React page.
	 * @return array<string, mixed>
	 */
	public static function bootData( $page ) {
		$caps = array();
		foreach ( Capabilities::all() as $cap ) {
			$caps[ $cap ] = current_user_can( $cap );
		}
		return array(
			'page'     => $page,
			'adminUrl' => admin_url(),
			'caps'     => $caps,
			'currency' => array(
				'symbol'    => html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ),
				'position'  => get_option( 'woocommerce_currency_pos', 'left' ),
				'decimals'  => wc_get_price_decimals(),
				'decimal'   => wc_get_price_decimal_separator(),
				'thousands' => wc_get_price_thousand_separator(),
			),
			'timezone' => wp_timezone_string(),
			// Label sheet layouts (key => name) for the label print buttons.
			'labels'   => \EXT_SIA\Services\Labels\LabelSheet::layoutOptions(),
			'locale'   => str_replace( '_', '-', determine_locale() ),
			// Role names for scheduled report recipients (Tools page only).
			'roles'    => 'tools' === $page ? array_map( 'translate_user_role', wp_list_pluck( wp_roles()->roles, 'name' ) ) : array(),
		);
	}
}

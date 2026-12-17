<?php
/**
 * Full-screen count page for phones and tablets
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
 * Class CountScreenController
 *
 * SPEC 7.3: a count screen that works in a phone or tablet browser with no
 * app. A top-level admin page (`ext-sia-count`, capability ext_sia_count_stock) so
 * the Stock Counter role, which has no WooCommerce menu, can reach it; the
 * wp-admin menu and footer are hidden on it. Users who may only count are
 * sent here after logging in and from the dashboard (SPEC 7.10 "A Stock
 * Counter role that sees only the count screen").
 *
 * The React app is the `count` bundle (BUILD-PLAN N1), boot data in
 * `window.EXT_SIA_count`.
 *
 * @package EXT_SIA
 * @subpackage Controllers
 * @since 1.0.0
 */
class CountScreenController {

	/**
	 * Page slug.
	 */
	const SLUG = 'ext-sia-count';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'login_redirect', array( __CLASS__, 'loginRedirect' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'dashboardRedirect' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'bodyClass' ) );
	}

	/**
	 * Adds the menu page. Called from Plugin::onAdminMenu().
	 *
	 * @return void
	 */
	public static function registerPage() {
		add_menu_page(
			__( 'Stock count', 'stock-audit-for-woocommerce' ),
			__( 'Stock count', 'stock-audit-for-woocommerce' ),
			Capabilities::COUNT_STOCK,
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-clipboard',
			56
		);
	}

	/**
	 * Whether this request is the count screen.
	 *
	 * @return bool
	 */
	public static function isScreen() {
		return is_admin() && isset( $_GET['page'] ) && self::SLUG === sanitize_key( wp_unslash( $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing.
	}

	/**
	 * Whether a user may count but do nothing else in this plugin.
	 *
	 * @param \WP_User|int $user User.
	 * @return bool
	 */
	public static function countOnly( $user ) {
		$user = $user instanceof \WP_User ? $user : get_userdata( (int) $user );
		if ( ! $user || ! $user->has_cap( Capabilities::COUNT_STOCK ) ) {
			return false;
		}
		foreach ( array( Capabilities::VIEW_LEDGER, Capabilities::ADJUST_STOCK, Capabilities::APPROVE, Capabilities::MANAGE_SETTINGS, 'edit_posts', 'manage_woocommerce' ) as $cap ) {
			if ( $user->has_cap( $cap ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Sends count-only users to the count screen after login.
	 *
	 * @param string             $redirect  Destination.
	 * @param string             $requested Requested destination.
	 * @param \WP_User|\WP_Error $user     User.
	 * @return string
	 */
	public static function loginRedirect( $redirect, $requested, $user ) {
		if ( $user instanceof \WP_User && self::countOnly( $user ) && ( '' === $requested || ( false !== strpos( $requested, 'wp-admin' ) && false === strpos( $requested, self::SLUG ) ) ) ) {
			return admin_url( 'admin.php?page=' . self::SLUG );
		}
		return $redirect;
	}

	/**
	 * Sends count-only users from the dashboard to the count screen.
	 *
	 * @return void
	 */
	public static function dashboardRedirect() {
		global $pagenow;
		if ( wp_doing_ajax() || 'index.php' !== $pagenow || ! self::countOnly( wp_get_current_user() ) ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG ) );
		exit;
	}

	/**
	 * Body class that hides the wp-admin chrome on the count screen.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function bodyClass( $classes ) {
		return self::isScreen() ? $classes . ' ext-sia-count-screen' : $classes;
	}

	/**
	 * Renders the mount point.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( Capabilities::COUNT_STOCK ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'stock-audit-for-woocommerce' ) );
		}
		View::adminEcho(
			'count.screen',
			array(
				'built' => file_exists( EXT_SIA_PLUGIN_DIR . 'view/adminhtml/web/build/count.js' ),
			)
		);
	}

	/**
	 * Boot data (`window.EXT_SIA_count`).
	 *
	 * @return array<string, mixed>
	 */
	public static function bootData() {
		$user     = wp_get_current_user();
		$count_id = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which count to show; the REST API checks access.
		$data     = array(
			'userId'    => (int) $user->ID,
			'userName'  => (string) $user->display_name,
			'canManage' => current_user_can( Capabilities::APPROVE ),
			'adminUrl'  => admin_url(),
			'countsUrl' => admin_url( 'admin.php?page=ext-sia-counts' ),
			'logoutUrl' => wp_logout_url( admin_url( 'admin.php?page=' . self::SLUG ) ),
			'countOnly' => self::countOnly( $user ),
		);
		// Omit 0. wp_localize_script would turn it into the string "0",
		// which the count screen treats as a real id (see the screen bundle).
		if ( $count_id > 0 ) {
			$data['countId'] = $count_id;
		}
		return $data;
	}
}

<?php
/**
 * Stock count page (counting on a phone, tablet or desktop)
 *
 * @package EXT_SIA\Controllers
 */

namespace EXT_SIA\Controllers;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;
use EXT_SIA\Services\Counts\CountSession;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountScreenController
 *
 * SPEC 7.3: a count screen that works in a phone or tablet browser with no
 * app. A top-level admin page (`ext-sia-count`, capability ext_sia_count_stock) so
 * the Stock Counter role, which has no WooCommerce menu, can reach it. Users
 * who may only count are sent here after logging in and from the dashboard
 * (SPEC 7.10 "A Stock Counter role that sees only the count screen"; the
 * role's only menu item is this page).
 *
 * The page is rendered in PHP as a normal wp-admin screen (owner's choice,
 * 2026-12-17: no React and no full-screen mode here). Without `count` it
 * lists the counts this person may work on; with `count` it shows the scan
 * box and the lines. The `count` script (plain JavaScript, BUILD-PLAN 5.20)
 * adds scanning, the offline queue and live updates; boot data in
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
	 * Count states in which lines can be counted.
	 */
	const SCANNING = array( 'open', 'counting', 'in_review' );

	/**
	 * Count states listed on the page.
	 */
	const LISTED = array( 'open', 'counting', 'paused', 'in_review' );

	/**
	 * Lines read per query, and the most queries (as the REST API allows).
	 */
	const LINES_PER_PAGE  = 500;
	const LINES_MAX_PAGES = 40;

	/**
	 * The count shown on this request (null until read, false when none).
	 *
	 * @var object|false|null
	 */
	private static $count = null;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'login_redirect', array( __CLASS__, 'loginRedirect' ), 10, 3 );
		add_filter( 'woocommerce_login_redirect', array( __CLASS__, 'wooLoginRedirect' ), 10, 2 );
		add_filter( 'woocommerce_prevent_admin_access', array( __CLASS__, 'allowAdminAccess' ) );
		add_action( 'admin_init', array( __CLASS__, 'dashboardRedirect' ) );
	}

	/**
	 * Lets users with any Stock Audit capability into wp-admin. WooCommerce
	 * sends every user without `edit_posts`, `manage_woocommerce` or
	 * `view_admin_dashboard` to My account, which would keep the Stock Counter
	 * role, or a role given a permission on the Roles settings, away from
	 * the plugin's screens.
	 *
	 * @param bool $prevent Whether WooCommerce keeps the user out of wp-admin.
	 * @return bool
	 */
	public static function allowAdminAccess( $prevent ) {
		if ( ! $prevent ) {
			return $prevent;
		}
		foreach ( Capabilities::all() as $cap ) {
			if ( current_user_can( $cap ) ) {
				return false;
			}
		}
		return $prevent;
	}

	/**
	 * Sends count-only users to the count screen after logging in on the
	 * WooCommerce My account form.
	 *
	 * @param string             $redirect Destination.
	 * @param \WP_User|\WP_Error $user    User.
	 * @return string
	 */
	public static function wooLoginRedirect( $redirect, $user = null ) {
		if ( $user instanceof \WP_User && self::countOnly( $user ) ) {
			return admin_url( 'admin.php?page=' . self::SLUG );
		}
		if ( $user instanceof \WP_User && self::ledgerStart( $user ) ) {
			return admin_url( 'admin.php?page=ext-sia-ledger' );
		}
		return $redirect;
	}

	/**
	 * Whether a user should start on the Stock Ledger after logging in: a
	 * plugin role such as Stock Clerk, which may view the ledger but has no
	 * `edit_posts`, so WordPress would open the profile screen and WooCommerce
	 * My account.
	 *
	 * @param \WP_User $user User.
	 * @return bool
	 */
	public static function ledgerStart( $user ) {
		return $user->has_cap( Capabilities::VIEW_LEDGER ) && ! $user->has_cap( 'edit_posts' ) && ! $user->has_cap( 'manage_woocommerce' );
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
		// WordPress sends users without edit_posts to their profile.
		if ( $user instanceof \WP_User && self::ledgerStart( $user ) && ( '' === $requested || admin_url() === $requested || admin_url( 'profile.php' ) === $redirect ) ) {
			return admin_url( 'admin.php?page=ext-sia-ledger' );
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
	 * Address of the page, or of one count on it.
	 *
	 * @param int $count_id Count id, 0 for the list of counts.
	 * @return string
	 */
	public static function url( $count_id = 0 ) {
		$url = admin_url( 'admin.php?page=' . self::SLUG );
		return $count_id ? add_query_arg( 'count', (int) $count_id, $url ) : $url;
	}

	/**
	 * The count asked for in the address (`count`), when this user may see it.
	 *
	 * @return object|false
	 */
	public static function currentCount() {
		if ( null === self::$count ) {
			$id          = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which count to show; access is checked below.
			$row         = $id ? CountSession::visibleTo( $id, get_current_user_id() ) : false;
			self::$count = $row && ! is_wp_error( $row ) ? $row : false;
		}
		return self::$count;
	}

	/**
	 * Forgets the count read for this request (tests).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$count = null;
	}

	/**
	 * Count status label (same words as the admin screens).
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function statusLabel( $status ) {
		$labels = array(
			'draft'             => __( 'Draft', 'stock-audit-for-woocommerce' ),
			'open'              => __( 'Open', 'stock-audit-for-woocommerce' ),
			'counting'          => __( 'Counting', 'stock-audit-for-woocommerce' ),
			'paused'            => __( 'Paused', 'stock-audit-for-woocommerce' ),
			'finishing'         => __( 'Finishing…', 'stock-audit-for-woocommerce' ),
			'in_review'         => __( 'Recounts', 'stock-audit-for-woocommerce' ),
			'awaiting_approval' => __( 'Awaiting approval', 'stock-audit-for-woocommerce' ),
			'approved'          => __( 'Approved', 'stock-audit-for-woocommerce' ),
			'applying'          => __( 'Applying…', 'stock-audit-for-woocommerce' ),
			'applied'           => __( 'Applied', 'stock-audit-for-woocommerce' ),
			'undoing'           => __( 'Undoing…', 'stock-audit-for-woocommerce' ),
			'undone'            => __( 'Undone', 'stock-audit-for-woocommerce' ),
			'cancelled'         => __( 'Cancelled', 'stock-audit-for-woocommerce' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * Renders the page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( Capabilities::COUNT_STOCK ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'stock-audit-for-woocommerce' ) );
		}
		View::adminEcho( 'count.screen', self::pageData() );
	}

	/**
	 * Everything the page template shows.
	 *
	 * @return array<string, mixed>
	 */
	public static function pageData() {
		$asked = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Which count to show; access is checked in currentCount().
		$count = self::currentCount();
		$data  = array(
			'built'      => file_exists( EXT_SIA_PLUGIN_DIR . 'view/adminhtml/web/build/count.js' ),
			'can_manage' => current_user_can( Capabilities::APPROVE ),
			'counts_url' => admin_url( 'admin.php?page=ext-sia-counts' ),
			'list_url'   => self::url(),
			'not_found'  => $asked > 0 && ! $count,
			'count'      => null,
			'counts'     => array(),
		);
		if ( $count ) {
			$data['count'] = self::countData( $count );
		} else {
			$data['counts'] = self::countsData();
		}
		return $data;
	}

	/**
	 * The counts this person may work on.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function countsData() {
		$result = CountSession::query(
			array(
				'status'   => self::LISTED,
				'for_user' => current_user_can( Capabilities::APPROVE ) ? 0 : get_current_user_id(),
				'per_page' => 50,
			)
		);
		$out    = array();
		foreach ( $result['items'] as $row ) {
			$progress = CountSession::progress( (int) $row->id );
			$total    = (int) array_sum( $progress );
			$waiting  = (int) ( $progress['pending'] ?? 0 ) + (int) ( $progress['recount'] ?? 0 );
			$out[]    = array(
				'id'     => (int) $row->id,
				'title'  => (string) $row->title,
				'status' => (string) $row->status,
				'label'  => self::statusLabel( (string) $row->status ),
				'done'   => $total - $waiting,
				'total'  => $total,
				'url'    => self::url( (int) $row->id ),
			);
		}
		return $out;
	}

	/**
	 * One count with the lines this person may count, as the counter sees
	 * them (CountSession::counterLine(): no stock on a blind count, even for
	 * managers).
	 *
	 * @param object $row Count.
	 * @return array<string, mixed>
	 */
	private static function countData( $row ) {
		$lines = array();
		for ( $page = 1; $page <= self::LINES_MAX_PAGES; $page++ ) {
			$result = CountSession::lines(
				(int) $row->id,
				array(
					'mine'     => true,
					'user_id'  => get_current_user_id(),
					'page'     => $page,
					'per_page' => self::LINES_PER_PAGE,
				)
			);
			foreach ( $result['items'] as $line ) {
				$lines[] = CountSession::counterLine( $line, $row );
			}
			if ( count( $result['items'] ) < self::LINES_PER_PAGE ) {
				break;
			}
		}
		$status  = (string) $row->status;
		$recount = 'in_review' === $status;
		$todo    = 0;
		foreach ( $lines as $i => $line ) {
			$lines[ $i ]['todo'] = $recount ? 'recount' === $line['status'] : 'pending' === $line['status'];
			$todo               += $lines[ $i ]['todo'] ? 1 : 0;
		}
		return array(
			'id'       => (int) $row->id,
			'title'    => (string) $row->title,
			'status'   => $status,
			'label'    => self::statusLabel( $status ),
			'blind'    => (bool) (int) $row->blind,
			'can_scan' => in_array( $status, self::SCANNING, true ),
			'recount'  => $recount,
			'lines'    => $lines,
			'todo'     => $todo,
			'done'     => count( $lines ) - $todo,
		);
	}

	/**
	 * A number without trailing zeros, or a dash for none.
	 *
	 * @param float|int|string|null $value Value.
	 * @return string
	 */
	public static function qty( $value ) {
		if ( null === $value || '' === $value ) {
			return '—';
		}
		return (string) ( round( (float) $value, 4 ) + 0 );
	}

	/**
	 * Boot data (`window.EXT_SIA_count`).
	 *
	 * @return array<string, mixed>
	 */
	public static function bootData() {
		$user  = wp_get_current_user();
		$count = self::currentCount();
		return array(
			'userId'  => (int) $user->ID,
			'countId' => $count ? (int) $count->id : 0,
			'status'  => $count ? (string) $count->status : '',
			'blind'   => $count ? (bool) (int) $count->blind : true,
			'listUrl' => self::url(),
		);
	}
}

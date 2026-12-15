<?php
/**
 * Order screen
 *
 * @package EXT_SIA\Controllers
 */

namespace EXT_SIA\Controllers;

use Automattic\WooCommerce\Utilities\OrderUtil;
use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;
use EXT_SIA\Services\Ledger\Labels;
use EXT_SIA\Services\Ledger\LedgerQuery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class OrderController
 *
 * "Stock movements" box on the order edit screen (SPEC 7.1), on both the
 * HPOS and the legacy screen (see VERIFY-NOTES M5). Reads the ledger by
 * order_id only; never queries the posts table for orders.
 *
 * @package EXT_SIA
 * @subpackage Controllers
 * @since 1.0.0
 */
class OrderController {

	/**
	 * Lines shown in the box.
	 */
	const LIMIT = 50;

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'addBox' ), 40, 2 );
	}

	/**
	 * Adds the box on the order edit screen.
	 *
	 * @param string                  $screen_id Screen id.
	 * @param \WC_Order|\WP_Post|null $order_or_post    Order or post.
	 * @return void
	 */
	public static function addBox( $screen_id, $order_or_post = null ) {
		if ( ! current_user_can( Capabilities::VIEW_LEDGER ) || '' === $screen_id || self::screenId() !== $screen_id ) {
			return;
		}
		$order = self::order( $order_or_post );
		if ( ! $order ) {
			return;
		}
		add_meta_box( 'ext-sia-stock-movements', __( 'Stock movements', 'stock-audit-for-woocommerce' ), array( __CLASS__, 'renderBox' ), $screen_id, 'normal', 'low' );
	}

	/**
	 * Renders the box.
	 *
	 * @param \WC_Order|\WP_Post $order_or_post Order or post.
	 * @return void
	 */
	public static function renderBox( $order_or_post ) {
		$order = self::order( $order_or_post );
		if ( ! $order ) {
			return;
		}
		View::adminEcho( 'order.stock-movements', self::boxData( $order->get_id() ) );
	}

	/**
	 * Data for the box, oldest first so the story reads top to bottom.
	 *
	 * @param int $order_id Order id.
	 * @return array<string, mixed>
	 */
	public static function boxData( $order_id ) {
		$page = LedgerQuery::page( array( 'order' => (int) $order_id ), self::LIMIT );
		return array(
			'lines'      => array_reverse( LedgerQuery::present( $page['lines'] ) ),
			'ledger_url' => Labels::ledgerUrl( array( 'order' => (int) $order_id ) ),
		);
	}

	/**
	 * Order edit screen id (HPOS or legacy).
	 *
	 * @return string
	 */
	private static function screenId() {
		// WooCommerce throws outside wp-admin.
		if ( ! is_admin() ) {
			return '';
		}
		return class_exists( OrderUtil::class ) ? OrderUtil::get_order_admin_screen() : 'shop_order';
	}

	/**
	 * Order from a meta box object.
	 *
	 * @param mixed $order_or_post WC_Order or WP_Post.
	 * @return \WC_Order|null
	 */
	private static function order( $order_or_post ) {
		if ( $order_or_post instanceof \WC_Order ) {
			return $order_or_post;
		}
		if ( $order_or_post instanceof \WP_Post ) {
			$order = wc_get_order( $order_or_post->ID );
			return $order instanceof \WC_Order ? $order : null;
		}
		return null;
	}
}

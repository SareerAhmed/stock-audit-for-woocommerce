<?php
/**
 * Stock Adjustments page
 *
 * @package EXT_SIA\Controllers\Admin
 */

namespace EXT_SIA\Controllers\Admin;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AdjustmentsPage
 *
 * Stock Adjustments (SPEC 7.2): new adjustment, goods received, transfer,
 * and the list with approvals and undo. The tab is in the URL (?tab=).
 *
 * @package EXT_SIA
 * @subpackage Controllers\Admin
 * @since 1.0.0
 */
class AdjustmentsPage {

	const SLUG     = 'ext-sia-adjustments';
	const PER_PAGE = 20;

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		View::adminEcho( 'admin.adjustments.page', self::data() );
	}

	/**
	 * Tabs: key => label.
	 *
	 * @return array<string, string>
	 */
	public static function tabs() {
		return array(
			'adjust'   => __( 'New adjustment', 'stock-audit-for-woocommerce' ),
			'receive'  => __( 'Goods received', 'stock-audit-for-woocommerce' ),
			'transfer' => __( 'Transfer', 'stock-audit-for-woocommerce' ),
			'history'  => __( 'Adjustments and approvals', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * Everything the template shows.
	 *
	 * @return array<string, mixed>
	 */
	public static function data() {
		$tab = AdminUi::arg( 'tab', 'adjust' );
		if ( ! isset( self::tabs()[ $tab ] ) ) {
			$tab = 'adjust';
		}
		$data = array(
			'tab'       => $tab,
			'locations' => (array) AdminUi::get( '/locations' ),
		);
		if ( 'adjust' === $tab || 'receive' === $tab ) {
			$kind            = 'receive' === $tab ? 'receipt' : 'adjustment';
			$data['kind']    = $kind;
			$data['reasons'] = array_values(
				array_filter(
					(array) AdminUi::get( '/reasons' ),
					function ( $reason ) use ( $kind ) {
						return 'active' === ( $reason['status'] ?? '' ) && ( 'adjustment' === $kind || 'out' !== ( $reason['direction'] ?? '' ) );
					}
				)
			);
		}
		if ( 'history' === $tab ) {
			$status = AdminUi::arg( 'status' );
			$paged  = AdminUi::intArg( 'paged', 1 );
			$list   = AdminUi::rest(
				'GET',
				'/adjustments',
				array(
					'status'   => $status,
					'page'     => $paged,
					'per_page' => self::PER_PAGE,
				)
			);
			$open   = AdminUi::intArg( 'lines' );
			$data  += array(
				'status'      => $status,
				'paged'       => $paged,
				'items'       => $list['ok'] ? (array) $list['data'] : array(),
				'total'       => $list['total'],
				'pages'       => $list['pages'],
				'error'       => $list['error'],
				'open'        => $open ? AdminUi::get( '/adjustments/' . $open, array(), null ) : null,
				'can_approve' => current_user_can( Capabilities::APPROVE ),
				'can_undo'    => current_user_can( Capabilities::APPROVE ) && current_user_can( Capabilities::ADJUST_STOCK ),
			);
		}
		return $data;
	}

	/**
	 * Link to a tab.
	 *
	 * @param string               $tab  Tab.
	 * @param array<string, mixed> $args Other arguments.
	 * @return string
	 */
	public static function link( $tab, array $args = array() ) {
		return AdminUi::url( self::SLUG, array_merge( array( 'tab' => $tab ), $args ) );
	}

	/**
	 * Status label.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function statusLabel( $status ) {
		$labels = array(
			'pending'  => __( 'Pending approval', 'stock-audit-for-woocommerce' ),
			'approved' => __( 'Approved', 'stock-audit-for-woocommerce' ),
			'applying' => __( 'Applying…', 'stock-audit-for-woocommerce' ),
			'applied'  => __( 'Applied', 'stock-audit-for-woocommerce' ),
			'rejected' => __( 'Rejected', 'stock-audit-for-woocommerce' ),
			'undoing'  => __( 'Undoing…', 'stock-audit-for-woocommerce' ),
			'undone'   => __( 'Undone', 'stock-audit-for-woocommerce' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * Line result label.
	 *
	 * @param string $result Result.
	 * @return string
	 */
	public static function resultLabel( $result ) {
		$labels = array(
			'applied'      => __( 'Applied', 'stock-audit-for-woocommerce' ),
			'unchanged'    => __( 'No change needed', 'stock-audit-for-woocommerce' ),
			'skipped'      => __( 'Skipped: product gone or stock not tracked', 'stock-audit-for-woocommerce' ),
			'undone'       => __( 'Undone', 'stock-audit-for-woocommerce' ),
			'undo_skipped' => __( 'Not undone: product gone or stock not tracked', 'stock-audit-for-woocommerce' ),
		);
		return isset( $labels[ $result ] ) ? $labels[ $result ] : '';
	}

	/**
	 * Stock column of a line: before → after once applied, planned otherwise.
	 *
	 * @param array<string, mixed> $line Line.
	 * @return string
	 */
	public static function stockText( array $line ) {
		if ( null !== ( $line['qty_after'] ?? null ) && ! empty( $line['result'] ) && 'skipped' !== $line['result'] ) {
			return AdminUi::qty( $line['qty_before'] ) . ' → ' . AdminUi::qty( $line['qty_after'] );
		}
		if ( null !== ( $line['planned_change'] ?? null ) ) {
			return AdminUi::qty( $line['stock_quantity'] ) . ' → ' . AdminUi::qty( (float) $line['stock_quantity'] + (float) $line['planned_change'] );
		}
		return '—';
	}
}

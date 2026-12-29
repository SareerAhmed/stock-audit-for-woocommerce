<?php
/**
 * Stock Audit Tools page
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
 * Class ToolsPage
 *
 * Stock Audit Tools: rebuild past history from orders (SPEC 7.1 "Rebuilt
 * history") with its progress, the direct database check, scheduled
 * reports and the user's recent exports (SPEC 7.9).
 *
 * @package EXT_SIA
 * @subpackage Controllers\Admin
 * @since 1.0.0
 */
class ToolsPage {

	const SLUG = 'ext-sia-tools';

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		View::adminEcho( 'admin.tools.page', self::data() );
	}

	/**
	 * Everything the template shows.
	 *
	 * @return array<string, mixed>
	 */
	public static function data() {
		$manage   = current_user_can( Capabilities::MANAGE_SETTINGS );
		$progress = $manage ? AdminUi::rest( 'GET', '/tools/rebuild-history' ) : null;
		return array(
			'can_manage'  => $manage,
			'progress'    => $progress && $progress['ok'] ? (array) $progress['data'] : null,
			'error'       => $progress ? $progress['error'] : '',
			'schedules'   => $manage ? (array) AdminUi::get( '/schedules' ) : array(),
			'exports'     => (array) AdminUi::get( '/exports' ),
			'roles'       => array_map( 'translate_user_role', wp_list_pluck( wp_roles()->roles, 'name' ) ),
			'reports'     => self::reports(),
			'formats'     => array(
				'csv'  => 'CSV',
				'xlsx' => 'Excel',
				'pdf'  => 'PDF',
			),
			'frequencies' => array(
				'monthly' => __( 'Monthly (last month)', 'stock-audit-for-woocommerce' ),
				'weekly'  => __( 'Weekly (last week)', 'stock-audit-for-woocommerce' ),
				'daily'   => __( 'Daily (yesterday)', 'stock-audit-for-woocommerce' ),
			),
		);
	}

	/**
	 * Report names for scheduled reports.
	 *
	 * @return array<string, string>
	 */
	public static function reports() {
		return array(
			'period'        => __( 'Stock period report', 'stock-audit-for-woocommerce' ),
			'valuation'     => __( 'Stock valuation', 'stock-audit-for-woocommerce' ),
			'shrinkage'     => __( 'Shrinkage', 'stock-audit-for-woocommerce' ),
			'variance'      => __( 'Count variance', 'stock-audit-for-woocommerce' ),
			'ledger'        => __( 'Stock ledger', 'stock-audit-for-woocommerce' ),
			'price_history' => __( 'Price and cost history', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * Whether a history rebuild is still going.
	 *
	 * @param array<string, mixed>|null $progress Progress.
	 * @return bool
	 */
	public static function running( $progress ) {
		return $progress && in_array( $progress['status'] ?? '', array( 'queued', 'running', 'balancing' ), true );
	}

	/**
	 * Status text of the history rebuild.
	 *
	 * @param array<string, mixed> $p Progress.
	 * @return string
	 */
	public static function statusText( array $p ) {
		switch ( $p['status'] ?? '' ) {
			case 'queued':
				return __( 'Waiting to start in the background.', 'stock-audit-for-woocommerce' );
			case 'running':
				if ( 0 === (int) $p['done'] ) {
					return sprintf(
						/* translators: %d: orders to read */
						_n( 'Starting in the background: %d order to read.', 'Starting in the background: %d orders to read.', (int) $p['total'], 'stock-audit-for-woocommerce' ),
						(int) $p['total']
					);
				}
				/* translators: 1: orders read, 2: orders in all */
				return sprintf( __( 'Reading orders: %1$d of %2$d.', 'stock-audit-for-woocommerce' ), (int) $p['done'], (int) $p['total'] );
			case 'balancing':
				return __( 'Working out the stock balances…', 'stock-audit-for-woocommerce' );
			case 'done':
				return sprintf(
					/* translators: 1: number of orders read, 2: number of lines rebuilt, 3: number of products, 4: date */
					__( 'Done: %1$s read, %2$s rebuilt for %3$s (%4$s).', 'stock-audit-for-woocommerce' ),
					/* translators: %d: orders */
					sprintf( _n( '%d order', '%d orders', (int) $p['done'], 'stock-audit-for-woocommerce' ), (int) $p['done'] ),
					/* translators: %d: ledger lines */
					sprintf( _n( '%d line', '%d lines', (int) $p['lines'], 'stock-audit-for-woocommerce' ), (int) $p['lines'] ),
					/* translators: %d: products */
					sprintf( _n( '%d product', '%d products', (int) $p['products'], 'stock-audit-for-woocommerce' ), (int) $p['products'] ),
					! empty( $p['finished_at'] ) ? AdminUi::dateTime( $p['finished_at'] ) : ''
				);
			case 'skipped':
				return __( 'Turned off in the settings when the plugin was activated.', 'stock-audit-for-woocommerce' );
			default:
				return __( 'Not run yet.', 'stock-audit-for-woocommerce' );
		}
	}
}

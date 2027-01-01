<?php
/**
 * Stock Ledger page
 *
 * @package EXT_SIA\Controllers\Admin
 */

namespace EXT_SIA\Controllers\Admin;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;
use EXT_SIA\Services\Ledger\LedgerQuery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LedgerPage
 *
 * Stock Ledger (SPEC 7.1): filters in the address, saved views, older
 * lines by cursor, totals, exports and corrections.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Admin
 * @since 1.0.0
 */
class LedgerPage {

	const SLUG     = 'ext-sia-ledger';
	const PER_PAGE = 50;

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		View::adminEcho( 'admin.ledger.page', self::data() );
	}

	/**
	 * Everything the template shows.
	 *
	 * @return array<string, mixed>
	 */
	public static function data() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$filters = LedgerQuery::sanitize( wp_unslash( $_GET ) );
		$cursor  = AdminUi::arg( 'cursor' );
		$lines   = AdminUi::rest(
			'GET',
			'/ledger',
			array_merge(
				$filters,
				array(
					'cursor'   => $cursor,
					'per_page' => self::PER_PAGE,
				)
			)
		);
		$views   = AdminUi::get( '/saved-views' );
		$view_id = AdminUi::arg( 'view' );
		$view    = null;
		foreach ( (array) $views as $item ) {
			if ( (string) $item['id'] === $view_id ) {
				$view = $item;
			}
		}
		return array(
			'filters'     => $filters,
			'cursor'      => $cursor,
			'options'     => AdminUi::get( '/ledger/filter-options' ),
			'lines'       => $lines['ok'] ? (array) $lines['data']['lines'] : array(),
			'next_cursor' => $lines['ok'] ? (string) $lines['data']['next_cursor'] : '',
			'error'       => $lines['error'],
			'totals'      => AdminUi::get( '/ledger/totals', $filters, null ),
			'views'       => (array) $views,
			'view'        => $view,
			'can_correct' => current_user_can( Capabilities::ADJUST_STOCK ),
			'link'        => self::link( $filters ),
		);
	}

	/**
	 * Link to the ledger with these filters.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @param array<string, mixed> $extra   Other arguments.
	 * @return string
	 */
	public static function link( array $filters, array $extra = array() ) {
		return AdminUi::url( self::SLUG, array_merge( AdminUi::clean( $filters ), $extra ) );
	}

	/**
	 * Products picked in the filter, with names (for the search box).
	 *
	 * @param int[] $ids Product ids.
	 * @return array<int, string>
	 */
	public static function productNames( array $ids ) {
		$names = array();
		if ( ! $ids ) {
			return $names;
		}
		foreach ( (array) AdminUi::get( '/products/search', array( 'include' => $ids ) ) as $row ) {
			$names[ (int) $row['id'] ] = $row['name'] . ' (#' . $row['id'] . ')';
		}
		foreach ( $ids as $id ) {
			if ( ! isset( $names[ $id ] ) ) {
				$names[ $id ] = '#' . $id;
			}
		}
		return $names;
	}
}

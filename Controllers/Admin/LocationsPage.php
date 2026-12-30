<?php
/**
 * Stock Locations page
 *
 * @package EXT_SIA\Controllers\Admin
 */

namespace EXT_SIA\Controllers\Admin;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;
use EXT_SIA\Services\Integrations\MultiLocations;
use EXT_SIA\Services\Locations\OwnLocations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class LocationsPage
 *
 * Stock Locations (BUILD-PLAN 5.22): Stock Audit's own storage locations,
 * with the products and units at each; add, rename and delete for people
 * who manage settings.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Admin
 * @since 1.0.0
 */
class LocationsPage {

	const SLUG = 'ext-sia-locations';

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		View::adminEcho( 'admin.locations.page', self::data() );
	}

	/**
	 * Everything the template shows.
	 *
	 * @return array<string, mixed>
	 */
	public static function data() {
		$totals = OwnLocations::totals();
		$rows   = array();
		foreach ( OwnLocations::all() as $location ) {
			$id     = (int) $location['id'];
			$rows[] = array(
				'id'       => $id,
				'name'     => (string) $location['name'],
				'products' => isset( $totals[ $id ] ) ? (int) $totals[ $id ]['products'] : 0,
				'units'    => isset( $totals[ $id ] ) ? (float) $totals[ $id ]['units'] : 0.0,
			);
		}
		return array(
			'rows'         => $rows,
			'default'      => OwnLocations::defaultName(),
			'can_manage'   => current_user_can( Capabilities::MANAGE_SETTINGS ),
			'extendons'    => MultiLocations::active(),
			'transfer_url' => AdminUi::url( 'ext-sia-adjustments', array( 'tab' => 'transfer' ) ),
			'ledger_url'   => AdminUi::url( 'ext-sia-ledger' ),
		);
	}

	/**
	 * Link to the page.
	 *
	 * @return string
	 */
	public static function link() {
		return AdminUi::url( self::SLUG );
	}
}

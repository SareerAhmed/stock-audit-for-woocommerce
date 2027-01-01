<?php
/**
 * Stock Anomalies page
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
 * Class AnomaliesPage
 *
 * Stock Anomalies (SPEC 7.8): flags with the ledger lines behind them,
 * marked reviewed with a note; the direct database check on demand; the
 * webhook signing key for people who manage settings.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Admin
 * @since 1.0.0
 */
class AnomaliesPage {

	const SLUG     = 'ext-sia-anomalies';
	const PER_PAGE = 50;

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		View::adminEcho( 'admin.anomalies.page', self::data() );
	}

	/**
	 * Everything the template shows.
	 *
	 * @return array<string, mixed>
	 */
	public static function data() {
		$status = AdminUi::arg( 'status', 'open' );
		if ( ! in_array( $status, array( 'open', 'reviewed', 'all' ), true ) ) {
			$status = 'open';
		}
		$flag   = AdminUi::intArg( 'flag' );
		$rule   = AdminUi::arg( 'rule' );
		$paged  = AdminUi::intArg( 'paged', 1 );
		$answer = AdminUi::rest(
			'GET',
			'/anomalies',
			AdminUi::clean(
				array(
					'status'   => $status,
					'rule'     => $rule,
					'flag'     => $flag ? $flag : '',
					'page'     => $paged,
					'per_page' => self::PER_PAGE,
				)
			)
		);
		$list   = $answer['ok'] ? (array) $answer['data'] : array();
		return array(
			'status'      => $status,
			'flag'        => $flag,
			'rule'        => $rule,
			'paged'       => $paged,
			'items'       => (array) ( $list['items'] ?? array() ),
			'rules'       => (array) ( $list['rules'] ?? array() ),
			'open'        => (array) ( $list['open'] ?? array() ),
			'db_check'    => (array) ( $list['db_check'] ?? array() ),
			'secret'      => (string) ( $list['webhook_secret'] ?? '' ),
			'total'       => $answer['total'],
			'pages'       => $answer['pages'],
			'error'       => $answer['error'],
			'can_review'  => current_user_can( Capabilities::APPROVE ),
			'can_dbcheck' => current_user_can( Capabilities::MANAGE_SETTINGS ),
		);
	}

	/**
	 * Link to the page.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return string
	 */
	public static function link( array $args = array() ) {
		return AdminUi::url( self::SLUG, $args );
	}

	/**
	 * Severity labels.
	 *
	 * @return array<string, string>
	 */
	public static function severities() {
		return array(
			'critical' => __( 'Critical', 'stock-audit-for-woocommerce' ),
			'warning'  => __( 'Warning', 'stock-audit-for-woocommerce' ),
			'info'     => __( 'Info', 'stock-audit-for-woocommerce' ),
		);
	}
}

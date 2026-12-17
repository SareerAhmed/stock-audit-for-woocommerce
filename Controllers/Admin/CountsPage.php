<?php
/**
 * Stock Counts page
 *
 * @package EXT_SIA\Controllers\Admin
 */

namespace EXT_SIA\Controllers\Admin;

use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountsPage
 *
 * Stock Counts (SPEC 7.3): list, new count, one count (?count=id) and the
 * ABC cycle plan. The tab and the open count are in the URL.
 *
 * @package EXT_SIA
 * @subpackage Controllers\Admin
 * @since 1.0.0
 */
class CountsPage {

	const SLUG       = 'ext-sia-counts';
	const PER_PAGE   = 20;
	const LINES_PAGE = 100;

	/**
	 * Status groups of the list filter.
	 */
	const GROUPS = array(
		'active' => array( 'draft', 'open', 'counting', 'paused' ),
		'review' => array( 'in_review', 'awaiting_approval', 'approved' ),
		'done'   => array( 'applied', 'undone', 'cancelled' ),
	);

	/**
	 * Line statuses, in order.
	 */
	const LINE_STATUSES = array( 'pending', 'counted', 'recount', 'recounted', 'accepted', 'not_counted' );

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public static function render() {
		$id = AdminUi::intArg( 'count' );
		if ( $id ) {
			View::adminEcho( 'admin.counts.detail', self::detail( $id ) );
			return;
		}
		View::adminEcho( 'admin.counts.page', self::data() );
	}

	/**
	 * Tabs: key => label.
	 *
	 * @return array<string, string>
	 */
	public static function tabs() {
		return array(
			'counts' => __( 'Counts', 'stock-audit-for-woocommerce' ),
			'new'    => __( 'New count', 'stock-audit-for-woocommerce' ),
			'plan'   => __( 'Cycle count plan', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * Data of the list, form and plan tabs.
	 *
	 * @return array<string, mixed>
	 */
	public static function data() {
		$tab = AdminUi::arg( 'tab', 'counts' );
		if ( ! isset( self::tabs()[ $tab ] ) ) {
			$tab = 'counts';
		}
		$data = array(
			'tab'      => $tab,
			'counters' => (array) AdminUi::get( '/counts/counters' ),
		);
		if ( 'counts' === $tab ) {
			$group = AdminUi::arg( 'show' );
			$group = isset( self::GROUPS[ $group ] ) ? $group : '';
			$paged = AdminUi::intArg( 'paged', 1 );
			$list  = AdminUi::rest(
				'GET',
				'/counts',
				array(
					'status'   => $group ? self::GROUPS[ $group ] : array(),
					'page'     => $paged,
					'per_page' => self::PER_PAGE,
				)
			);
			$data += array(
				'show'  => $group,
				'paged' => $paged,
				'items' => $list['ok'] ? (array) $list['data'] : array(),
				'total' => $list['total'],
				'pages' => $list['pages'],
				'error' => $list['error'],
			);
		} elseif ( 'new' === $tab ) {
			$data += array(
				'locations'  => (array) AdminUi::get( '/locations' ),
				'categories' => AdminUi::terms( 'product_cat' ),
				'tags'       => AdminUi::terms( 'product_tag' ),
			);
		} else {
			$plan  = AdminUi::rest( 'GET', '/cycle-plan' );
			$data += array(
				'plan'  => $plan['ok'] ? (array) $plan['data'] : null,
				'error' => $plan['error'],
			);
		}
		return $data;
	}

	/**
	 * Data of one count.
	 *
	 * @param int $id Count id.
	 * @return array<string, mixed>
	 */
	public static function detail( $id ) {
		$count   = AdminUi::rest( 'GET', '/counts/' . $id );
		$filter  = AdminUi::arg( 'lines' );
		$filter  = in_array( $filter, self::LINE_STATUSES, true ) ? $filter : '';
		$paged   = AdminUi::intArg( 'paged', 1 );
		$lines   = $count['ok'] ? AdminUi::rest(
			'GET',
			'/counts/' . $id . '/lines',
			array(
				'status'   => $filter,
				'page'     => $paged,
				'per_page' => self::LINES_PAGE,
			)
		) : array(
			'ok'    => false,
			'data'  => array(),
			'total' => 0,
			'pages' => 0,
		);
		$reasons = array_values(
			array_filter(
				(array) AdminUi::get( '/reasons' ),
				function ( $reason ) {
					return 'active' === ( $reason['status'] ?? '' );
				}
			)
		);
		return array(
			'id'       => $id,
			'count'    => $count['ok'] ? (array) $count['data'] : null,
			'error'    => $count['error'],
			'filter'   => $filter,
			'paged'    => $paged,
			'lines'    => $lines['ok'] ? (array) $lines['data'] : array(),
			'total'    => (int) $lines['total'],
			'pages'    => (int) $lines['pages'],
			'entry'    => (bool) AdminUi::intArg( 'entry' ),
			'reasons'  => $reasons,
			'counters' => (array) AdminUi::get( '/counts/counters' ),
			'layouts'  => \EXT_SIA\Services\Labels\LabelSheet::layoutOptions(),
		);
	}

	/**
	 * Link to a tab or a count.
	 *
	 * @param array<string, mixed> $args Arguments (tab, count, ...).
	 * @return string
	 */
	public static function link( array $args = array() ) {
		return AdminUi::url( self::SLUG, $args );
	}

	/**
	 * Count status label.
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
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * Line status label.
	 *
	 * @param string $status Status.
	 * @return string
	 */
	public static function lineStatusLabel( $status ) {
		$labels = array(
			'pending'     => __( 'To count', 'stock-audit-for-woocommerce' ),
			'counted'     => __( 'Counted', 'stock-audit-for-woocommerce' ),
			'recount'     => __( 'Recount asked', 'stock-audit-for-woocommerce' ),
			'recounted'   => __( 'Recounted', 'stock-audit-for-woocommerce' ),
			'accepted'    => __( 'Accepted', 'stock-audit-for-woocommerce' ),
			'not_counted' => __( 'Not counted', 'stock-audit-for-woocommerce' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : (string) $status;
	}

	/**
	 * Kind label.
	 *
	 * @param string $kind Kind.
	 * @return string
	 */
	public static function kindLabel( $kind ) {
		$labels = array(
			'full'    => __( 'Full', 'stock-audit-for-woocommerce' ),
			'partial' => __( 'Partial', 'stock-audit-for-woocommerce' ),
			'cycle'   => __( 'Cycle', 'stock-audit-for-woocommerce' ),
		);
		return isset( $labels[ $kind ] ) ? $labels[ $kind ] : (string) $kind;
	}

	/**
	 * Lines counted so far, of all lines.
	 *
	 * @param array<string, mixed> $count Count from the API.
	 * @return array{done: int, total: int}
	 */
	public static function progress( array $count ) {
		$p       = (array) ( $count['progress'] ?? array() );
		$total   = (int) array_sum( $p );
		$waiting = (int) ( $p['pending'] ?? 0 ) + (int) ( $p['recount'] ?? 0 );
		return array(
			'done'  => $total - $waiting,
			'total' => $total,
		);
	}
}

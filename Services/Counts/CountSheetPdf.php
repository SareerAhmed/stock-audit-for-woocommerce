<?php
/**
 * Printable count sheets (PDF)
 *
 * @package EXT_SIA\Services\Counts
 */

namespace EXT_SIA\Services\Counts;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;
use EXT_SIA\Services\Export\PdfWriter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountSheetPdf
 *
 * Paper count sheets (SPEC 7.3): one row per line, grouped by section, with
 * an empty box for the counted quantity and the line number used to enter
 * the results afterwards. Blind counts never print the stock; open counts
 * print the stock at the moment of printing for users who may see it.
 *
 * Rendered with the bundled dompdf (BUILD-PLAN N4, prefixed EXT_SIA\Vendor\).
 * Served by admin-post.php?action=ext_sia_count_sheet with the
 * ext_sia_count_actions nonce.
 *
 * @package EXT_SIA\Services\Counts
 * @since 1.0.0
 */
class CountSheetPdf {

	/**
	 * The admin-post action and the nonce action.
	 */
	const ACTION = 'ext_sia_count_sheet';
	const NONCE  = 'ext_sia_count_actions';

	/**
	 * Registers the download handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'download' ) );
	}

	/**
	 * Link to a count's sheet.
	 *
	 * @param int                  $id   Count id.
	 * @param array<string, mixed> $args section, mine (1), all (1: every line, not only those still to count).
	 * @return string
	 */
	public static function url( $id, array $args = array() ) {
		// Not wp_nonce_url(): it HTML-escapes the URL, and this link goes into JSON.
		return add_query_arg(
			rawurlencode_deep(
				array_merge(
					array(
						'action' => self::ACTION,
						'count'  => (int) $id,
					),
					$args,
					array( '_wpnonce' => wp_create_nonce( self::NONCE ) )
				)
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Sends the PDF.
	 *
	 * @return void
	 */
	public static function download() {
		check_admin_referer( self::NONCE );
		if ( ! current_user_can( Capabilities::COUNT_STOCK ) && ! current_user_can( Capabilities::APPROVE ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'stock-audit-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$id    = isset( $_GET['count'] ) ? absint( $_GET['count'] ) : 0;
		$count = CountSession::find( $id );
		if ( ! $count || ! self::visible( $count ) ) {
			wp_die( esc_html__( 'Count not found.', 'stock-audit-for-woocommerce' ), '', array( 'response' => 404 ) );
		}
		$args = array(
			'section' => isset( $_GET['section'] ) ? sanitize_text_field( wp_unslash( $_GET['section'] ) ) : '',
			'mine'    => ! empty( $_GET['mine'] ),
			'all'     => ! empty( $_GET['all'] ),
		);
		$pdf  = self::render( $count, $args );
		if ( is_wp_error( $pdf ) ) {
			wp_die( esc_html( $pdf->get_error_message() ), '', array( 'response' => 500 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( 'count-sheet-' . $id . '.pdf' ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary PDF.
		exit;
	}

	/**
	 * The PDF of a count's sheet.
	 *
	 * @param object               $count Count.
	 * @param array<string, mixed> $args  section, mine, all.
	 * @return string|\WP_Error PDF bytes.
	 */
	public static function render( $count, array $args = array() ) {
		return PdfWriter::render( self::html( $count, $args ), 'portrait' );
	}

	/**
	 * The sheet as HTML (also used by tests).
	 *
	 * @param object               $count Count.
	 * @param array<string, mixed> $args  section, mine, all.
	 * @return string
	 */
	public static function html( $count, array $args = array() ) {
		$statuses   = empty( $args['all'] ) ? array( 'pending', 'recount' ) : array();
		$show_stock = ! (int) $count->blind;
		$rows       = array();
		$page       = 1;
		$fetched    = 0;
		do {
			$result   = CountSession::lines(
				(int) $count->id,
				array(
					'status'   => $statuses,
					'section'  => isset( $args['section'] ) ? (string) $args['section'] : '',
					'mine'     => ! empty( $args['mine'] ) || ! current_user_can( Capabilities::APPROVE ),
					'user_id'  => get_current_user_id(),
					'page'     => $page,
					'per_page' => 500,
				)
			);
			$fetched += count( $result['items'] );
			foreach ( $result['items'] as $line ) {
				$product = wc_get_product( (int) $line->product_id );
				$rows[]  = array(
					'line'    => (int) $line->id,
					'section' => (string) $line->section,
					'name'    => $product ? wp_strip_all_tags( $product->get_name() ) : '#' . (int) $line->product_id,
					'sku'     => $product ? (string) $product->get_sku( 'edit' ) : '',
					'stock'   => $show_stock && $product && $product->managing_stock() ? wc_stock_amount( $product->get_stock_quantity( 'edit' ) ) : null,
					'recount' => 'recount' === $line->status,
				);
			}
			++$page;
		} while ( $result['items'] && $fetched < $result['total'] && $page < 1000 );

		$sections = array();
		foreach ( $rows as $row ) {
			$sections[ $row['section'] ][] = $row;
		}
		ksort( $sections, SORT_NATURAL | SORT_FLAG_CASE );

		return View::admin(
			'pdf.count-sheet',
			array(
				'count'      => $count,
				'sections'   => $sections,
				'show_stock' => $show_stock,
				'store'      => get_bloginfo( 'name' ),
				'printed'    => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
				'section'    => isset( $args['section'] ) ? (string) $args['section'] : '',
				'total'      => count( $rows ),
			)
		);
	}

	/**
	 * Whether the current user may see this count.
	 *
	 * @param object $count Count.
	 * @return bool
	 */
	public static function visible( $count ) {
		if ( current_user_can( Capabilities::APPROVE ) ) {
			return true;
		}
		$found = CountSession::query(
			array(
				'id'       => (int) $count->id,
				'for_user' => get_current_user_id(),
			)
		);
		return $found['total'] > 0;
	}
}

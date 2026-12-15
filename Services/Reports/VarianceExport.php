<?php
/**
 * Variance report export
 *
 * @package EXT_SIA\Services\Reports
 */

namespace EXT_SIA\Services\Reports;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\View;
use EXT_SIA\Services\Export\CsvWriter;
use EXT_SIA\Services\Export\PdfWriter;
use EXT_SIA\Services\Export\XlsxWriter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class VarianceExport
 *
 * Downloads the variance report as CSV, Excel or PDF (SPEC 7.4) from
 * admin-post.php, with a nonce and the ledger capability. The file is built
 * from the same query as the screen, so its lines add up to the screen's
 * totals. Large background exports and scheduled reports come in M13.
 *
 * @package EXT_SIA
 * @subpackage Services\Reports
 * @since 1.0.0
 */
class VarianceExport {

	/**
	 * Admin-post action.
	 */
	const ACTION = 'ext_sia_export_variance';

	/**
	 * Nonce action.
	 */
	const NONCE = 'ext_sia_report_export';

	/**
	 * Formats.
	 */
	const FORMATS = array( 'csv', 'xlsx', 'pdf' );

	/**
	 * Filter keys passed through the link.
	 */
	const KEYS = array( 'after', 'before', 'count', 'category', 'location', 'counter', 'reason', 'differences', 'orderby' );

	/**
	 * Registers the download handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'download' ) );
	}

	/**
	 * Download links for the current filters.
	 *
	 * @param array<string, mixed> $input Filter input (as the REST route received it).
	 * @return array<string, mixed> format => URL.
	 */
	public static function urls( array $input ) {
		$args = array( 'action' => self::ACTION );
		foreach ( self::KEYS as $key ) {
			if ( isset( $input[ $key ] ) && '' !== $input[ $key ] && false !== $input[ $key ] && array() !== $input[ $key ] ) {
				$args[ $key ] = is_array( $input[ $key ] ) ? implode( ',', $input[ $key ] ) : ( true === $input[ $key ] ? 1 : $input[ $key ] );
			}
		}
		$out = array();
		foreach ( self::FORMATS as $format ) {
			// Not wp_nonce_url(): it HTML-escapes the URL, and these links go into JSON.
			$out[ $format ] = add_query_arg(
				rawurlencode_deep(
					array_merge(
						$args,
						array(
							'format'   => $format,
							'_wpnonce' => wp_create_nonce( self::NONCE ),
						)
					)
				),
				admin_url( 'admin-post.php' )
			);
		}
		return $out;
	}

	/**
	 * Sends the file.
	 *
	 * @return void
	 */
	public static function download() {
		check_admin_referer( self::NONCE );
		if ( ! current_user_can( Capabilities::VIEW_LEDGER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'stock-audit-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv';
		$format = in_array( $format, self::FORMATS, true ) ? $format : 'csv';
		$input  = array();
		foreach ( self::KEYS as $key ) {
			if ( isset( $_GET[ $key ] ) ) {
				$input[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
		foreach ( array( 'after', 'before' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$input[ $key ] = get_gmt_from_date( $input[ $key ] );
			}
		}
		$orderby = isset( $input['orderby'] ) && in_array( $input['orderby'], VarianceReport::ORDERS, true ) ? $input['orderby'] : 'value';
		$filters = VarianceReport::filters( $input );
		$name    = sanitize_file_name( 'stock-variance-' . wp_date( 'Y-m-d' ) . '.' . $format );

		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Large exports.
		}
		nocache_headers();
		if ( 'csv' === $format ) {
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $name . '"' );
			self::csv( $filters, 'php://output', $orderby );
			exit;
		}
		$bytes = 'xlsx' === $format ? self::xlsx( $filters, $orderby ) : self::pdf( $filters, $orderby );
		if ( is_wp_error( $bytes ) ) {
			wp_die( esc_html( $bytes->get_error_message() ), '', array( 'response' => 500 ) );
		}
		header( 'Content-Type: ' . ( 'xlsx' === $format ? 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' : 'application/pdf' ) );
		header( 'Content-Disposition: ' . ( 'pdf' === $format ? 'inline' : 'attachment' ) . '; filename="' . $name . '"' );
		header( 'Content-Length: ' . strlen( $bytes ) );
		echo $bytes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary file.
		exit;
	}

	/**
	 * Column headings.
	 *
	 * @return string[]
	 */
	public static function headings() {
		return array(
			__( 'Count', 'stock-audit-for-woocommerce' ),
			__( 'Count ID', 'stock-audit-for-woocommerce' ),
			__( 'Applied', 'stock-audit-for-woocommerce' ),
			__( 'Product', 'stock-audit-for-woocommerce' ),
			__( 'Product ID', 'stock-audit-for-woocommerce' ),
			__( 'SKU', 'stock-audit-for-woocommerce' ),
			__( 'Categories', 'stock-audit-for-woocommerce' ),
			__( 'Location', 'stock-audit-for-woocommerce' ),
			__( 'Section', 'stock-audit-for-woocommerce' ),
			__( 'Counted by', 'stock-audit-for-woocommerce' ),
			__( 'Reason', 'stock-audit-for-woocommerce' ),
			__( 'Expected', 'stock-audit-for-woocommerce' ),
			__( 'Counted', 'stock-audit-for-woocommerce' ),
			__( 'Difference', 'stock-audit-for-woocommerce' ),
			__( 'Unit cost', 'stock-audit-for-woocommerce' ),
			__( 'Unit price', 'stock-audit-for-woocommerce' ),
			__( 'Difference at cost', 'stock-audit-for-woocommerce' ),
			__( 'Difference at retail', 'stock-audit-for-woocommerce' ),
			__( 'No cost (valued at price)', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * One line as export cells.
	 *
	 * @param array<string, mixed> $line Line from VarianceReport.
	 * @return array<int, mixed>
	 */
	public static function cells( array $line ) {
		return array(
			$line['count_title'],
			$line['count_id'],
			$line['applied_at'] ? wp_date( 'Y-m-d H:i', strtotime( $line['applied_at'] ) ) : '',
			$line['name'],
			$line['product_id'],
			$line['sku'],
			implode( ', ', $line['categories'] ),
			$line['location'],
			$line['section'],
			$line['counter'],
			$line['reason'],
			$line['expected'],
			$line['counted'],
			$line['difference'],
			$line['unit_cost'],
			$line['unit_price'],
			$line['diff_cost'],
			$line['diff_retail'],
			$line['cost_gap'] ? __( 'Yes', 'stock-audit-for-woocommerce' ) : '',
		);
	}

	/**
	 * Writes the CSV (lines only, ready for other tools).
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @param string               $target  Stream or file.
	 * @param string               $orderby Order.
	 * @return int Lines.
	 */
	public static function csv( array $filters, $target, $orderby = 'value' ) {
		$csv = new CsvWriter( $target );
		$csv->row( self::headings() );
		$done = VarianceReport::each(
			$filters,
			function ( $line ) use ( $csv ) {
				$csv->row( self::cells( $line ) );
			},
			$orderby
		);
		$csv->close();
		return $done;
	}

	/**
	 * The Excel workbook: a summary sheet and a lines sheet with a totals row.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @param string               $orderby Order.
	 * @return string
	 */
	public static function xlsx( array $filters, $orderby = 'value' ) {
		$totals = VarianceReport::totals( $filters );
		$book   = new XlsxWriter();

		$book->sheet( __( 'Summary', 'stock-audit-for-woocommerce' ), array( 34, 14, 14, 14, 16, 16, 12, 14 ) );
		$book->row( array( __( 'Stock variance report', 'stock-audit-for-woocommerce' ), get_bloginfo( 'name' ), wp_date( get_option( 'date_format' ) ) ), XlsxWriter::BOLD );
		$book->row( array() );
		foreach ( self::summaryRows( $totals ) as $row ) {
			$book->row(
				array(
					$row[0],
					array(
						'v' => $row[1],
						's' => $row[2] ? XlsxWriter::MONEY : XlsxWriter::PLAIN,
					),
				)
			);
		}
		foreach ( self::groupTitles() as $by => $title ) {
			$book->row( array() );
			$book->row( array( $title, __( 'Lines', 'stock-audit-for-woocommerce' ), __( 'Accuracy %', 'stock-audit-for-woocommerce' ), __( 'Units', 'stock-audit-for-woocommerce' ), __( 'At cost', 'stock-audit-for-woocommerce' ), __( 'At retail', 'stock-audit-for-woocommerce' ), __( 'Counts', 'stock-audit-for-woocommerce' ) ), XlsxWriter::BOLD );
			foreach ( VarianceReport::groups( $filters, $by ) as $group ) {
				$book->row(
					array(
						$group['label'],
						$group['lines'],
						$group['accuracy'],
						$group['units'],
						array(
							'v' => $group['cost'],
							's' => XlsxWriter::MONEY,
						),
						array(
							'v' => $group['retail'],
							's' => XlsxWriter::MONEY,
						),
						$group['counts'],
					)
				);
			}
		}

		$book->sheet( __( 'Lines', 'stock-audit-for-woocommerce' ), array( 26, 9, 17, 30, 10, 16, 22, 14, 12, 16, 18, 10, 10, 11, 11, 11, 14, 14, 12 ) );
		$book->row( self::headings(), XlsxWriter::BOLD );
		VarianceReport::each(
			$filters,
			function ( $line ) use ( $book ) {
				$cells = self::cells( $line );
				foreach ( array( 14, 15, 16, 17 ) as $i ) {
					$cells[ $i ] = array(
						'v' => $cells[ $i ],
						's' => XlsxWriter::MONEY,
					);
				}
				$book->row( $cells );
			},
			$orderby
		);
		$book->row(
			array( __( 'Total', 'stock-audit-for-woocommerce' ), '', '', '', '', '', '', '', '', '', '', '', '', $totals['units'], '', '', $totals['cost'], $totals['retail'], $totals['cost_gaps'] ? $totals['cost_gaps'] : '' ),
			XlsxWriter::BOLD
		);
		return $book->bytes();
	}

	/**
	 * The PDF: summary, totals by group and the lines (landscape).
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @param string               $orderby Order.
	 * @return string|\WP_Error
	 */
	public static function pdf( array $filters, $orderby = 'value' ) {
		$lines = array();
		VarianceReport::each(
			$filters,
			function ( $line ) use ( &$lines ) {
				$lines[] = $line;
			},
			$orderby
		);
		$groups = array();
		foreach ( self::groupTitles() as $by => $title ) {
			$groups[ $title ] = VarianceReport::groups( $filters, $by );
		}
		$html = View::admin(
			'pdf.variance',
			array(
				'store'   => get_bloginfo( 'name' ),
				'printed' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
				'summary' => self::summaryRows( VarianceReport::totals( $filters ) ),
				'groups'  => $groups,
				'lines'   => $lines,
			)
		);
		return PdfWriter::render( $html, 'landscape' );
	}

	/**
	 * Summary rows: label, value, is money.
	 *
	 * @param array<string, mixed> $totals Totals.
	 * @return array<int, array<int, mixed>>
	 */
	public static function summaryRows( array $totals ) {
		return array(
			array( __( 'Counts', 'stock-audit-for-woocommerce' ), $totals['counts'], false ),
			array( __( 'Lines counted', 'stock-audit-for-woocommerce' ), $totals['lines'], false ),
			array( __( 'Lines with no difference', 'stock-audit-for-woocommerce' ), $totals['exact'], false ),
			array( __( 'Accuracy % (lines)', 'stock-audit-for-woocommerce' ), $totals['accuracy'], false ),
			array( __( 'Accuracy % (value)', 'stock-audit-for-woocommerce' ), $totals['value_accuracy'], false ),
			array( __( 'Net difference (units)', 'stock-audit-for-woocommerce' ), $totals['units'], false ),
			array( __( 'Units missing', 'stock-audit-for-woocommerce' ), $totals['missing_units'], false ),
			array( __( 'Units found extra', 'stock-audit-for-woocommerce' ), $totals['extra_units'], false ),
			array( __( 'Net difference at cost', 'stock-audit-for-woocommerce' ), $totals['cost'], true ),
			array( __( 'Net difference at retail', 'stock-audit-for-woocommerce' ), $totals['retail'], true ),
			array( __( 'Lines with no cost (valued at price)', 'stock-audit-for-woocommerce' ), $totals['cost_gaps'], false ),
		);
	}

	/**
	 * Group tables in exports.
	 *
	 * @return array<string, mixed> by => title.
	 */
	private static function groupTitles() {
		return array(
			'category' => __( 'By category', 'stock-audit-for-woocommerce' ),
			'location' => __( 'By location', 'stock-audit-for-woocommerce' ),
			'counter'  => __( 'By counter', 'stock-audit-for-woocommerce' ),
			'reason'   => __( 'By reason', 'stock-audit-for-woocommerce' ),
		);
	}
}

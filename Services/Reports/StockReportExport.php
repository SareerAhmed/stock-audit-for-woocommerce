<?php
/**
 * Period and valuation report export
 *
 * @package EXT_SIA\Services\Reports
 */

namespace EXT_SIA\Services\Reports;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Utils\DateRange;
use EXT_SIA\Core\View;
use EXT_SIA\Services\Export\CsvWriter;
use EXT_SIA\Services\Export\PdfWriter;
use EXT_SIA\Services\Export\XlsxWriter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class StockReportExport
 *
 * Downloads the period report, the stock valuation (stock as of a date)
 * and the shrinkage dashboard
 * as CSV, Excel or PDF from admin-post.php, with a nonce and the ledger
 * capability. Built from the same run() as the screen, so the rows add up
 * to the screen's totals. Background exports come in M13.
 *
 * @package EXT_SIA
 * @subpackage Services\Reports
 * @since 1.0.0
 */
class StockReportExport {

	/**
	 * Admin-post action.
	 */
	const ACTION = 'ext_sia_export_stock_report';

	/**
	 * Reports.
	 */
	const REPORTS = array( 'period', 'valuation', 'shrinkage' );

	/**
	 * Filter keys passed through the link.
	 */
	const KEYS = array( 'from', 'to', 'date', 'category', 'location', 'gaps', 'zero', 'all', 'orderby', 'user', 'reason' );

	/**
	 * Registers the download handler.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'download' ) );
	}

	/**
	 * Download links.
	 *
	 * @param string               $report period or valuation.
	 * @param array<string, mixed> $input  Filter input.
	 * @return array<string, mixed> format => URL.
	 */
	public static function urls( $report, array $input ) {
		$args = array(
			'action' => self::ACTION,
			'report' => $report,
		);
		foreach ( self::KEYS as $key ) {
			if ( isset( $input[ $key ] ) && '' !== $input[ $key ] && false !== $input[ $key ] ) {
				$args[ $key ] = true === $input[ $key ] ? 1 : $input[ $key ];
			}
		}
		$out = array();
		foreach ( VarianceExport::FORMATS as $format ) {
			// Not wp_nonce_url(): it HTML-escapes the URL, and these links go into JSON.
			$out[ $format ] = add_query_arg(
				rawurlencode_deep(
					array_merge(
						$args,
						array(
							'format'   => $format,
							'_wpnonce' => wp_create_nonce( VarianceExport::NONCE ),
						)
					)
				),
				admin_url( 'admin-post.php' )
			);
		}
		return $out;
	}

	/**
	 * Filters from input (REST or link).
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed>
	 */
	public static function filters( array $input ) {
		$location = isset( $input['location'] ) ? sanitize_key( (string) $input['location'] ) : '';
		return array(
			'category' => isset( $input['category'] ) ? absint( $input['category'] ) : 0,
			'location' => 'none' === $location || ctype_digit( $location ) ? $location : '',
			'gaps'     => ! empty( $input['gaps'] ),
			'zero'     => ! empty( $input['zero'] ),
		);
	}

	/**
	 * A period (from, to) from input; defaults to this month.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed> from, to.
	 */
	public static function period( array $input ) {
		$from = isset( $input['from'] ) ? (string) $input['from'] : '';
		$to   = isset( $input['to'] ) ? (string) $input['to'] : '';
		if ( ! DateRange::startUtc( $from ) || ! DateRange::startUtc( $to ) ) {
			return DateRange::preset( 'this_month' );
		}
		return $from <= $to ? array(
			'from' => $from,
			'to'   => $to,
		) : array(
			'from' => $to,
			'to'   => $from,
		);
	}

	/**
	 * Sends the file.
	 *
	 * @return void
	 */
	public static function download() {
		check_admin_referer( VarianceExport::NONCE );
		if ( ! current_user_can( Capabilities::VIEW_LEDGER ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'stock-audit-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$report = isset( $_GET['report'] ) ? sanitize_key( wp_unslash( $_GET['report'] ) ) : '';
		$format = isset( $_GET['format'] ) ? sanitize_key( wp_unslash( $_GET['format'] ) ) : 'csv';
		if ( ! in_array( $report, self::REPORTS, true ) ) {
			wp_die( esc_html__( 'Unknown report.', 'stock-audit-for-woocommerce' ), '', array( 'response' => 400 ) );
		}
		$format = in_array( $format, VarianceExport::FORMATS, true ) ? $format : 'csv';
		$input  = array();
		foreach ( self::KEYS as $key ) {
			if ( isset( $_GET[ $key ] ) ) {
				$input[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Large exports.
		}
		$table = 'period' === $report ? self::periodTable( $input ) : ( 'shrinkage' === $report ? self::shrinkageTable( $input ) : self::valuationTable( $input ) );
		$name  = sanitize_file_name( 'stock-' . $report . '-' . $table['stamp'] . '.' . $format );

		nocache_headers();
		if ( 'csv' === $format ) {
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . $name . '"' );
			self::csv( $table, 'php://output' );
			exit;
		}
		$bytes = 'xlsx' === $format ? self::xlsx( $table ) : self::pdf( $table );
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
	 * The period report as a table.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed> title, subtitle, stamp, columns (label, key, money), rows, totals, summary, groups.
	 */
	public static function periodTable( array $input ) {
		$range  = self::period( $input );
		$report = PeriodReport::run( $range['from'], $range['to'], self::filters( $input ) );
		// Every product, moved or not: the exported lines must add up to the
		// totals (opening and closing include products that did not move).
		$page   = PeriodReport::page( $report, 1, 0, isset( $input['orderby'] ) ? (string) $input['orderby'] : 'closing_value', false );
		$labels = PeriodReport::labels();

		$columns = array(
			array( __( 'Opening', 'stock-audit-for-woocommerce' ), 'opening', false ),
		);
		foreach ( $labels as $bucket => $label ) {
			$columns[] = array( $label, $bucket, false );
		}
		$columns[] = array( __( 'Not explained', 'stock-audit-for-woocommerce' ), 'unexplained', false );
		$columns[] = array( __( 'Closing', 'stock-audit-for-woocommerce' ), 'closing', false );
		$columns[] = array( __( 'Opening value', 'stock-audit-for-woocommerce' ), 'opening_value', true );
		foreach ( $labels as $bucket => $label ) {
			/* translators: %s: movement, e.g. Sales */
			$columns[] = array( sprintf( __( '%s at cost', 'stock-audit-for-woocommerce' ), $label ), $bucket . '_value', true );
		}
		$columns[] = array( __( 'Not explained at cost', 'stock-audit-for-woocommerce' ), 'unexplained_value', true );
		$columns[] = array( __( 'Cost changes', 'stock-audit-for-woocommerce' ), 'revaluation', true );
		$columns[] = array( __( 'Closing value', 'stock-audit-for-woocommerce' ), 'closing_value', true );

		$summary   = array();
		$t         = $report['totals'];
		$summary[] = array( __( 'Opening stock', 'stock-audit-for-woocommerce' ), $t['opening'], $t['opening_value'] );
		foreach ( $labels as $bucket => $label ) {
			if ( $t[ $bucket ] || $t[ $bucket . '_value' ] ) {
				$summary[] = array( $label, $t[ $bucket ], $t[ $bucket . '_value' ] );
			}
		}
		if ( $t['unexplained'] || $t['unexplained_value'] ) {
			$summary[] = array( __( 'Not explained', 'stock-audit-for-woocommerce' ), $t['unexplained'], $t['unexplained_value'] );
		}
		if ( $t['revaluation'] ) {
			$summary[] = array( __( 'Cost changes', 'stock-audit-for-woocommerce' ), null, $t['revaluation'] );
		}
		$summary[] = array( __( 'Closing stock', 'stock-audit-for-woocommerce' ), $t['closing'], $t['closing_value'] );

		$groups = array();
		foreach ( array(
			'category' => __( 'By category', 'stock-audit-for-woocommerce' ),
			'location' => __( 'By location', 'stock-audit-for-woocommerce' ),
		) as $by => $title ) {
			$groups[ $title ] = array_map(
				function ( $g ) {
					return array( $g['label'], $g['opening'], $g['closing'], $g['opening_value'], $g['closing_value'] );
				},
				$report['groups'][ $by ]
			);
		}

		return array(
			'title'    => __( 'Stock period report', 'stock-audit-for-woocommerce' ),
			'subtitle' => sprintf( '%s – %s', self::day( $range['from'] ), self::day( $range['to'] ) ),
			'stamp'    => $range['from'] . '-' . $range['to'],
			'columns'  => $columns,
			'rows'     => $page['items'],
			'totals'   => $report['totals'],
			'summary'  => array(
				'head' => array( '', __( 'Units', 'stock-audit-for-woocommerce' ), __( 'At cost', 'stock-audit-for-woocommerce' ) ),
				'rows' => $summary,
			),
			'groups'   => array(
				'head'  => array( '', __( 'Opening', 'stock-audit-for-woocommerce' ), __( 'Closing', 'stock-audit-for-woocommerce' ), __( 'Opening value', 'stock-audit-for-woocommerce' ), __( 'Closing value', 'stock-audit-for-woocommerce' ) ),
				'money' => array( 3, 4 ),
				'rows'  => $groups,
			),
			'note'     => $t['cost_gaps'] ? __( 'Products without a cost are valued at their selling price.', 'stock-audit-for-woocommerce' ) : '',
		);
	}

	/**
	 * The valuation as a table.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed> As periodTable().
	 */
	public static function valuationTable( array $input ) {
		$date   = isset( $input['date'] ) && DateRange::startUtc( (string) $input['date'] ) ? (string) $input['date'] : '';
		$report = ValuationReport::run( $date, self::filters( $input ) );
		$page   = ValuationReport::page( $report, 1, 0, isset( $input['orderby'] ) ? (string) $input['orderby'] : 'value' );
		$t      = $report['totals'];

		$groups = array();
		foreach ( array(
			'category' => __( 'By category', 'stock-audit-for-woocommerce' ),
			'location' => __( 'By location', 'stock-audit-for-woocommerce' ),
		) as $by => $title ) {
			$groups[ $title ] = array_map(
				function ( $g ) {
					return array( $g['label'], $g['products'], $g['qty'], $g['value'], $g['retail'] );
				},
				$report['groups'][ $by ]
			);
		}

		return array(
			'title'    => __( 'Stock valuation', 'stock-audit-for-woocommerce' ),
			/* translators: %s: date */
			'subtitle' => $report['live'] ? __( 'Stock now', 'stock-audit-for-woocommerce' ) : sprintf( __( 'Stock at the end of %s', 'stock-audit-for-woocommerce' ), self::day( $report['date'] ) ),
			'stamp'    => $report['date'],
			'columns'  => array(
				array( __( 'Stock', 'stock-audit-for-woocommerce' ), 'qty', false ),
				array( __( 'Unit cost', 'stock-audit-for-woocommerce' ), 'unit_cost', true ),
				array( __( 'Unit price', 'stock-audit-for-woocommerce' ), 'unit_price', true ),
				array( __( 'Value at cost', 'stock-audit-for-woocommerce' ), 'value', true ),
				array( __( 'Value at retail', 'stock-audit-for-woocommerce' ), 'retail', true ),
				array( __( 'No cost (valued at price)', 'stock-audit-for-woocommerce' ), 'cost_gaps', false ),
			),
			'rows'     => $page['items'],
			'totals'   => $t,
			'summary'  => array(
				'head' => array( '', '' ),
				'rows' => array(
					array( __( 'Products', 'stock-audit-for-woocommerce' ), $t['products'], null ),
					array( __( 'Units in stock', 'stock-audit-for-woocommerce' ), $t['qty'], null ),
					array( __( 'Value at cost', 'stock-audit-for-woocommerce' ), null, $t['value'] ),
					array( __( 'Value at retail', 'stock-audit-for-woocommerce' ), null, $t['retail'] ),
					array( __( 'Products without a cost', 'stock-audit-for-woocommerce' ), $t['cost_gaps'], null ),
					array( __( 'Of the value, valued at price', 'stock-audit-for-woocommerce' ), null, $t['gap_value'] ),
					array( __( 'Products with negative stock', 'stock-audit-for-woocommerce' ), $t['negative'], null ),
				),
			),
			'groups'   => array(
				'head'  => array( '', __( 'Products', 'stock-audit-for-woocommerce' ), __( 'Units', 'stock-audit-for-woocommerce' ), __( 'Value at cost', 'stock-audit-for-woocommerce' ), __( 'Value at retail', 'stock-audit-for-woocommerce' ) ),
				'money' => array( 3, 4 ),
				'rows'  => $groups,
			),
			'note'     => $t['cost_gaps'] ? __( 'Products without a cost are valued at their selling price.', 'stock-audit-for-woocommerce' ) : '',
		);
	}

	/**
	 * The shrinkage dashboard as a table: loss per product (all of them),
	 * summary with sales, rate and the previous period, and the groups.
	 *
	 * @param array<string, mixed> $input Input.
	 * @return array<string, mixed> As periodTable().
	 */
	public static function shrinkageTable( array $input ) {
		$report = ShrinkageReport::run( $input, 0 );
		$t      = $report['totals'];
		$p      = $report['previous'];
		$rows   = array();
		foreach ( $report['groups']['product'] as $row ) {
			$details = ProductInfo::details( $row['key'] );
			$rows[]  = array_merge( $details, $row, array( 'product_id' => $row['key'] ) );
		}
		$groups = array();
		foreach ( array(
			'reason'   => __( 'By reason', 'stock-audit-for-woocommerce' ),
			'category' => __( 'By category', 'stock-audit-for-woocommerce' ),
			'user'     => __( 'By staff member', 'stock-audit-for-woocommerce' ),
			'location' => __( 'By location', 'stock-audit-for-woocommerce' ),
		) as $by => $title ) {
			$groups[ $title ] = array_map(
				function ( $g ) {
					return array( $g['label'], $g['lines'], $g['units'], $g['cost'], $g['retail'] );
				},
				$report['groups'][ $by ]
			);
		}
		$rate = function ( $value ) {
			return null === $value ? '—' : wc_format_decimal( $value, 2 ) . '%';
		};
		return array(
			'title'    => __( 'Shrinkage', 'stock-audit-for-woocommerce' ),
			'subtitle' => sprintf( '%s – %s', self::day( $report['from'] ), self::day( $report['to'] ) ),
			'stamp'    => $report['from'] . '-' . $report['to'],
			'columns'  => array(
				array( __( 'Lines', 'stock-audit-for-woocommerce' ), 'lines', false ),
				array( __( 'Units lost', 'stock-audit-for-woocommerce' ), 'units', false ),
				array( __( 'Loss at cost', 'stock-audit-for-woocommerce' ), 'cost', true ),
				array( __( 'Loss at retail', 'stock-audit-for-woocommerce' ), 'retail', true ),
			),
			'rows'     => $rows,
			'totals'   => $t,
			'summary'  => array(
				'head' => array( '', '' ),
				'rows' => array(
					array( __( 'Units lost', 'stock-audit-for-woocommerce' ), $t['units'], null ),
					array( __( 'Loss at cost', 'stock-audit-for-woocommerce' ), null, $t['cost'] ),
					array( __( 'Loss at retail', 'stock-audit-for-woocommerce' ), null, $t['retail'] ),
					array( __( 'Net sales at retail', 'stock-audit-for-woocommerce' ), null, $report['sales']['retail'] ),
					array( __( 'Shrinkage rate (% of sales)', 'stock-audit-for-woocommerce' ), $rate( $report['rate'] ), null ),
					/* translators: 1: start date, 2: end date */
					array( sprintf( __( 'Previous period (%1$s – %2$s) loss at cost', 'stock-audit-for-woocommerce' ), self::day( $p['from'] ), self::day( $p['to'] ) ), null, $p['totals']['cost'] ),
					array( __( 'Previous period shrinkage rate', 'stock-audit-for-woocommerce' ), $rate( $p['rate'] ), null ),
					array( __( 'Lines without a cost (valued at price)', 'stock-audit-for-woocommerce' ), $t['cost_gaps'], null ),
				),
			),
			'groups'   => array(
				'head'  => array( '', __( 'Lines', 'stock-audit-for-woocommerce' ), __( 'Units lost', 'stock-audit-for-woocommerce' ), __( 'Loss at cost', 'stock-audit-for-woocommerce' ), __( 'Loss at retail', 'stock-audit-for-woocommerce' ) ),
				'money' => array( 3, 4 ),
				'rows'  => $groups,
			),
			'note'     => $t['cost_gaps'] ? __( 'Lines without a cost are valued at the selling price.', 'stock-audit-for-woocommerce' ) : '',
		);
	}

	/**
	 * Row headings: product columns then the report's.
	 *
	 * @param array<string, mixed> $table Table.
	 * @return string[]
	 */
	public static function headings( array $table ) {
		$out = array(
			__( 'Product', 'stock-audit-for-woocommerce' ),
			__( 'Product ID', 'stock-audit-for-woocommerce' ),
			__( 'SKU', 'stock-audit-for-woocommerce' ),
			__( 'Categories', 'stock-audit-for-woocommerce' ),
		);
		foreach ( $table['columns'] as $column ) {
			$out[] = $column[0];
		}
		return $out;
	}

	/**
	 * One row as cells.
	 *
	 * @param array<string, mixed> $table Table.
	 * @param array<string, mixed> $row   Row.
	 * @return array<int, mixed>
	 */
	public static function cells( array $table, array $row ) {
		$out = array( $row['name'], $row['product_id'], $row['sku'], implode( ', ', $row['categories'] ) );
		foreach ( $table['columns'] as $column ) {
			$value = isset( $row[ $column[1] ] ) ? $row[ $column[1] ] : null;
			if ( 'cost_gaps' === $column[1] ) {
				$value = $value ? __( 'Yes', 'stock-audit-for-woocommerce' ) : '';
			}
			$out[] = $value;
		}
		return $out;
	}

	/**
	 * The totals row.
	 *
	 * @param array<string, mixed> $table Table.
	 * @return array<int, mixed>
	 */
	public static function totalCells( array $table ) {
		$out = array( __( 'Total', 'stock-audit-for-woocommerce' ), '', '', '' );
		foreach ( $table['columns'] as $column ) {
			$out[] = in_array( $column[1], array( 'unit_cost', 'unit_price' ), true ) || ! isset( $table['totals'][ $column[1] ] ) ? '' : $table['totals'][ $column[1] ];
		}
		return $out;
	}

	/**
	 * Writes the CSV (rows only).
	 *
	 * @param array<string, mixed> $table  Table.
	 * @param string               $target Stream or file.
	 * @return int Rows.
	 */
	public static function csv( array $table, $target ) {
		$csv = new CsvWriter( $target );
		$csv->row( self::headings( $table ) );
		foreach ( $table['rows'] as $row ) {
			$csv->row( self::cells( $table, $row ) );
		}
		$csv->close();
		return count( $table['rows'] );
	}

	/**
	 * The Excel workbook: summary with groups, then the rows with a totals row.
	 *
	 * @param array<string, mixed> $table Table.
	 * @return string
	 */
	public static function xlsx( array $table ) {
		$book = new XlsxWriter();
		$book->sheet( __( 'Summary', 'stock-audit-for-woocommerce' ), array( 34, 14, 16, 16, 16 ) );
		$book->row( array( $table['title'], $table['subtitle'], get_bloginfo( 'name' ) ), XlsxWriter::BOLD );
		$book->row( array() );
		$book->row( $table['summary']['head'], XlsxWriter::BOLD );
		foreach ( $table['summary']['rows'] as $row ) {
			$book->row(
				array(
					$row[0],
					null === $row[1] ? '' : $row[1],
					null === $row[2] ? '' : array(
						'v' => $row[2],
						's' => XlsxWriter::MONEY,
					),
				)
			);
		}
		foreach ( $table['groups']['rows'] as $title => $rows ) {
			$book->row( array() );
			$head    = $table['groups']['head'];
			$head[0] = $title;
			$book->row( $head, XlsxWriter::BOLD );
			foreach ( $rows as $row ) {
				foreach ( $table['groups']['money'] as $i ) {
					$row[ $i ] = array(
						'v' => $row[ $i ],
						's' => XlsxWriter::MONEY,
					);
				}
				$book->row( $row );
			}
		}

		$widths = array( 30, 10, 16, 22 );
		foreach ( $table['columns'] as $column ) {
			$widths[] = $column[2] ? 14 : 11;
		}
		$book->sheet( __( 'Products', 'stock-audit-for-woocommerce' ), $widths );
		$book->row( self::headings( $table ), XlsxWriter::BOLD );
		$money = array();
		foreach ( $table['columns'] as $i => $column ) {
			if ( $column[2] ) {
				$money[] = $i + 4;
			}
		}
		foreach ( $table['rows'] as $row ) {
			$cells = self::cells( $table, $row );
			foreach ( $money as $i ) {
				$cells[ $i ] = null === $cells[ $i ] ? '' : array(
					'v' => $cells[ $i ],
					's' => XlsxWriter::MONEY,
				);
			}
			$book->row( $cells );
		}
		$book->row( self::totalCells( $table ), XlsxWriter::BOLD );
		return $book->bytes();
	}

	/**
	 * The PDF (landscape).
	 *
	 * @param array<string, mixed> $table Table.
	 * @return string|\WP_Error
	 */
	public static function pdf( array $table ) {
		$html = View::admin(
			'pdf.stock-report',
			array(
				'store'   => get_bloginfo( 'name' ),
				'printed' => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
				'table'   => $table,
			)
		);
		return PdfWriter::render( $html, 'landscape' );
	}

	/**
	 * A store date in the site's format.
	 *
	 * @param string $date 'Y-m-d'.
	 * @return string
	 */
	private static function day( $date ) {
		return wp_date( get_option( 'date_format' ), strtotime( DateRange::startUtc( $date ) . ' UTC' ) );
	}
}

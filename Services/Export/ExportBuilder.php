<?php
/**
 * Background exports
 *
 * @package EXT_SIA\Services\Export
 */

namespace EXT_SIA\Services\Export;

use EXT_SIA\Core\Capabilities;
use EXT_SIA\Core\Scheduler;
use EXT_SIA\Core\View;
use EXT_SIA\Models\Exports;
use EXT_SIA\Models\PriceHistory;
use EXT_SIA\Services\Ledger\Labels;
use EXT_SIA\Services\Ledger\LedgerQuery;
use EXT_SIA\Services\Reports\StockReportExport;
use EXT_SIA\Services\Reports\VarianceExport;
use EXT_SIA\Services\Reports\VarianceReport;
use EXT_SIA\Utils\DateRange;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ExportBuilder
 *
 * Builds report files in the background (SPEC 7.9): ledger, period,
 * variance, shrinkage, valuation and price history as CSV, Excel or PDF,
 * with no row limit. A request creates a `ext_sia_exports` row; an Action
 * Scheduler action (or the page waiting for it) builds the file into a
 * protected uploads folder and the owner downloads it through a nonce link.
 * Files are kept 7 days.
 *
 * The ledger as CSV is written 5,000 lines per step, appending to the file
 * and keeping the ledger cursor between steps,
 * so any size works. Excel puts more than a sheet's limit on further
 * sheets. PDF lists at most 5,000 lines (a page count nobody can use
 * beyond that) and says so; totals in it still cover everything.
 *
 * A step claims the row by moving it from "queued" to "running" in one
 * UPDATE, so the background action and the waiting page never build the
 * same step twice.
 *
 * @package EXT_SIA
 * @subpackage Services\Export
 * @since 1.0.0
 */
class ExportBuilder {

	/**
	 * Reports and formats.
	 */
	const REPORTS = array( 'ledger', 'period', 'variance', 'shrinkage', 'valuation', 'price_history' );
	const FORMATS = array( 'csv', 'xlsx', 'pdf' );

	/**
	 * Hooks.
	 */
	const HOOK         = 'ext_sia_export_build';
	const HOOK_CLEANUP = 'ext_sia_exports_cleanup';
	const ACTION       = 'ext_sia_export_download';

	/**
	 * Ledger lines per CSV step; lines in a PDF; rows per Excel sheet.
	 */
	const CHUNK      = 5000;
	const PDF_ROWS   = 5000;
	const SHEET_ROWS = 1000000;

	/**
	 * Days a file is kept.
	 */
	const KEEP_DAYS = 7;

	/**
	 * Ledger lines per CSV step (filter `ext_sia_export_chunk`).
	 *
	 * @return int
	 */
	public static function chunk() {
		/**
		 * Ledger lines written per background step of a CSV export.
		 *
		 * @since 1.0.0
		 * @param int $lines Lines.
		 */
		return max( 200, (int) apply_filters( 'ext_sia_export_chunk', self::CHUNK ) );
	}

	/**
	 * Most lines in a PDF (filter `ext_sia_export_pdf_rows`).
	 *
	 * @return int
	 */
	public static function pdfRows() {
		/**
		 * Most lines a ledger or price history PDF lists.
		 *
		 * @since 1.0.0
		 * @param int $rows Rows.
		 */
		return max( 1, (int) apply_filters( 'ext_sia_export_pdf_rows', self::PDF_ROWS ) );
	}

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'step' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( self::HOOK_CLEANUP, array( __CLASS__, 'cleanup' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'download' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybeScheduleCleanup' ) );
	}

	/**
	 * Daily removal of expired files.
	 *
	 * @return void
	 */
	public static function maybeScheduleCleanup() {
		if ( Scheduler::available() && ! Scheduler::has( self::HOOK_CLEANUP ) ) {
			Scheduler::recurring( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK_CLEANUP );
		}
	}

	/**
	 * Queues an export.
	 *
	 * @param string               $report  One of REPORTS.
	 * @param string               $format  One of FORMATS.
	 * @param array<string, mixed> $filters Report filters (as the report screen sends them).
	 * @param int                  $user_id Owner.
	 * @return object|\WP_Error Export row.
	 */
	public static function create( $report, $format, array $filters, $user_id ) {
		if ( ! in_array( $report, self::REPORTS, true ) || ! in_array( $format, self::FORMATS, true ) ) {
			return new \WP_Error( 'ext_sia_export_invalid', __( 'Unknown report or format.', 'stock-audit-for-woocommerce' ), array( 'status' => 400 ) );
		}
		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Plugin table; insert() prepares the values.
			Exports::tableName(),
			array(
				'report'     => $report,
				'filters'    => wp_json_encode( self::cleanFilters( $filters ) ),
				'format'     => $format,
				'status'     => 'queued',
				'created_by' => (int) $user_id,
				'created_at' => current_time( 'mysql', true ),
				'expires_at' => gmdate( 'Y-m-d H:i:s', time() + self::KEEP_DAYS * DAY_IN_SECONDS ),
			)
		);
		$id = (int) $wpdb->insert_id;
		Scheduler::enqueue( self::HOOK, array( $id ), false );
		return self::find( $id );
	}

	/**
	 * One step of an export (the whole file, or one ledger CSV chunk).
	 *
	 * @param int $id Export id.
	 * @return string Status after the step.
	 */
	public static function step( $id ) {
		global $wpdb;
		$table = Exports::tableName();
		$claim = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'running' WHERE id = %d AND status = 'queued'", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; atomic claim.
		$row   = self::find( $id );
		if ( ! $claim || ! $row ) {
			return $row ? (string) $row->status : 'missing';
		}
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Large exports.
		}
		try {
			$path    = self::path( $row );
			$filters = self::filters( $row );
			if ( 'ledger' === $row->report && 'csv' === $row->format ) {
				$offset = (int) $row->row_count;
				$chunk  = self::ledgerCsvChunk( $filters, $path, $offset );
				$more   = $chunk['more'];
				self::update(
					$id,
					array(
						'status'    => $more ? 'queued' : 'done',
						'row_count' => $offset + $chunk['written'],
						'file_name' => basename( $path ),
					) + ( $more ? array() : array( 'completed_at' => current_time( 'mysql', true ) ) )
				);
				if ( $more ) {
					Scheduler::enqueue( self::HOOK, array( (int) $id ), false );
				}
				return $more ? 'queued' : 'done';
			}
			$rows = self::buildFile( $row->report, $row->format, $filters, $path );
			self::update(
				$id,
				array(
					'status'       => 'done',
					'row_count'    => $rows,
					'file_name'    => basename( $path ),
					'completed_at' => current_time( 'mysql', true ),
				)
			);
			return 'done';
		} catch ( \Throwable $e ) {
			self::update(
				$id,
				array(
					'status' => 'failed',
					'error'  => substr( $e->getMessage(), 0, 500 ),
				)
			);
			return 'failed';
		}
	}

	/**
	 * Builds a whole file in this request (scheduled reports, WP-CLI).
	 *
	 * @param string               $report  Report.
	 * @param string               $format  Format.
	 * @param array<string, mixed> $filters Filters.
	 * @param string               $path    File to write.
	 * @return int Rows written.
	 */
	public static function buildFile( $report, $format, array $filters, $path ) {
		$filters = self::cleanFilters( $filters );
		switch ( $report ) {
			case 'ledger':
			case 'price_history':
				if ( 'csv' === $format ) {
					if ( 'ledger' === $report ) {
						$offset = 0;
						do {
							$chunk   = self::ledgerCsvChunk( $filters, $path, $offset );
							$offset += $chunk['written'];
						} while ( $chunk['more'] );
						return $offset;
					}
					$csv  = new CsvWriter( $path );
					$rows = 0;
					$csv->row( array_values( self::columns( $report ) ) );
					self::eachRow(
						$report,
						$filters,
						function ( $cells ) use ( $csv, &$rows ) {
							$csv->row( $cells );
							++$rows;
						}
					);
					$csv->close();
					return $rows;
				}
				return 'xlsx' === $format ? self::listXlsx( $report, $filters, $path ) : self::listPdf( $report, $filters, $path );

			case 'variance':
				$vfilters = VarianceReport::filters( self::varianceInput( $filters ) );
				$orderby  = isset( $filters['orderby'] ) && in_array( $filters['orderby'], VarianceReport::ORDERS, true ) ? $filters['orderby'] : 'value';
				if ( 'csv' === $format ) {
					return VarianceExport::csv( $vfilters, $path, $orderby );
				}
				self::put( $path, 'xlsx' === $format ? VarianceExport::xlsx( $vfilters, $orderby ) : VarianceExport::pdf( $vfilters, $orderby ) );
				return (int) VarianceReport::totals( $vfilters )['lines'];

			default:
				$method = $report . 'Table';
				$table  = StockReportExport::$method( $filters );
				if ( 'csv' === $format ) {
					return StockReportExport::csv( $table, $path );
				}
				self::put( $path, 'xlsx' === $format ? StockReportExport::xlsx( $table ) : StockReportExport::pdf( $table ) );
				return count( $table['rows'] );
		}
	}

	/**
	 * Report filters with relative dates resolved: "range" (a DateRange
	 * preset) sets from / to, and the valuation date to its end.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<string, mixed>
	 */
	public static function cleanFilters( array $filters ) {
		$out = array();
		foreach ( $filters as $key => $value ) {
			$key = sanitize_key( $key );
			if ( is_array( $value ) ) {
				$out[ $key ] = array_values( array_map( 'sanitize_text_field', array_map( 'strval', $value ) ) );
			} elseif ( is_bool( $value ) ) {
				$out[ $key ] = $value;
			} elseif ( null !== $value && '' !== $value ) {
				$out[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		if ( ! empty( $out['range'] ) ) {
			$range = DateRange::preset( $out['range'] );
			if ( $range ) {
				$out['from'] = $range['from'];
				$out['to']   = $range['to'];
				$out['date'] = $range['to'];
			}
			unset( $out['range'] );
		}
		return $out;
	}

	/**
	 * Columns of the line reports: key => heading (filter
	 * `ext_sia_export_columns` adds, removes or reorders; extra keys are filled
	 * by `ext_sia_export_cell`).
	 *
	 * @param string $report ledger or price_history.
	 * @return array<string, mixed>
	 */
	public static function columns( $report ) {
		if ( 'price_history' === $report ) {
			$columns = array(
				'created_at'   => __( 'Date', 'stock-audit-for-woocommerce' ),
				'id'           => __( 'Entry ID', 'stock-audit-for-woocommerce' ),
				'product_name' => __( 'Product', 'stock-audit-for-woocommerce' ),
				'product_id'   => __( 'Product ID', 'stock-audit-for-woocommerce' ),
				'sku'          => __( 'SKU', 'stock-audit-for-woocommerce' ),
				'field'        => __( 'Field', 'stock-audit-for-woocommerce' ),
				'old_value'    => __( 'Old value', 'stock-audit-for-woocommerce' ),
				'new_value'    => __( 'New value', 'stock-audit-for-woocommerce' ),
				'user'         => __( 'User', 'stock-audit-for-woocommerce' ),
				'source'       => __( 'Source', 'stock-audit-for-woocommerce' ),
			);
		} else {
			$columns = array(
				'created_at'   => __( 'Date', 'stock-audit-for-woocommerce' ),
				'id'           => __( 'Line ID', 'stock-audit-for-woocommerce' ),
				'product_name' => __( 'Product', 'stock-audit-for-woocommerce' ),
				'product_id'   => __( 'Product ID', 'stock-audit-for-woocommerce' ),
				'sku'          => __( 'SKU', 'stock-audit-for-woocommerce' ),
				'type'         => __( 'Type', 'stock-audit-for-woocommerce' ),
				'source'       => __( 'Source', 'stock-audit-for-woocommerce' ),
				'reason'       => __( 'Reason', 'stock-audit-for-woocommerce' ),
				'note'         => __( 'Note', 'stock-audit-for-woocommerce' ),
				'user'         => __( 'User', 'stock-audit-for-woocommerce' ),
				'qty_before'   => __( 'Before', 'stock-audit-for-woocommerce' ),
				'qty_change'   => __( 'Change', 'stock-audit-for-woocommerce' ),
				'qty_after'    => __( 'After', 'stock-audit-for-woocommerce' ),
				'unit_cost'    => __( 'Unit cost', 'stock-audit-for-woocommerce' ),
				'unit_price'   => __( 'Unit price', 'stock-audit-for-woocommerce' ),
				'value'        => __( 'Change at cost', 'stock-audit-for-woocommerce' ),
				'order_id'     => __( 'Order', 'stock-audit-for-woocommerce' ),
				'location_id'  => __( 'Location', 'stock-audit-for-woocommerce' ),
				'is_rebuilt'   => __( 'Rebuilt', 'stock-audit-for-woocommerce' ),
			);
		}

		/**
		 * Filters the columns of the ledger and price history exports.
		 *
		 * @since 1.0.0
		 * @param array  $columns key => heading.
		 * @param string $report  ledger or price_history.
		 */
		return (array) apply_filters( 'ext_sia_export_columns', $columns, $report );
	}

	/**
	 * Calls back with the cells of every row of a line report, newest
	 * first, 200 at a time.
	 *
	 * @param string               $report   ledger or price_history.
	 * @param array<string, mixed> $filters  Filters.
	 * @param callable             $callback Receives cells.
	 * @param int                  $limit    Most rows (0 = all).
	 * @return int Rows.
	 */
	public static function eachRow( $report, array $filters, callable $callback, $limit = 0 ) {
		$columns = array_keys( self::columns( $report ) );
		$rows    = 0;
		if ( 'price_history' === $report ) {
			$offset = 0;
			do {
				$batch = self::priceRows( $filters, 200, $offset );
				foreach ( $batch as $row ) {
					$callback( self::cells( $report, $columns, self::priceArray( $row ) ) );
					++$rows;
					if ( $limit && $rows >= $limit ) {
						return $rows;
					}
				}
				$offset += 200;
				$size    = count( $batch );
				wp_cache_flush_runtime();
			} while ( 200 === $size );
			return $rows;
		}
		$cursor = '';
		do {
			$page = LedgerQuery::page( self::ledgerFilters( $filters ), 200, $cursor );
			foreach ( LedgerQuery::present( $page['lines'] ) as $line ) {
				$callback( self::cells( $report, $columns, $line ) );
				++$rows;
				if ( $limit && $rows >= $limit ) {
					return $rows;
				}
			}
			$cursor = (string) $page['next_cursor'];
			wp_cache_flush_runtime();
		} while ( '' !== $cursor );
		return $rows;
	}

	/**
	 * Writes one chunk of the ledger CSV (header with the first), about
	 * chunk() lines (whole pages of 200), continuing from the cursor the last chunk saved.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @param string               $path    File.
	 * @param int                  $offset  Lines already written.
	 * @return array<string, mixed> written (int), more (bool).
	 */
	public static function ledgerCsvChunk( array $filters, $path, $offset ) {
		$key = 'ext_sia_export_cursor_' . md5( $path );
		$csv = new CsvWriter( $path, $offset > 0 );
		if ( 0 === (int) $offset ) {
			$csv->row( array_values( self::columns( 'ledger' ) ) );
		}
		$columns = array_keys( self::columns( 'ledger' ) );
		$cursor  = $offset ? (string) get_option( $key, '' ) : '';
		$written = 0;
		do {
			$page = LedgerQuery::page( self::ledgerFilters( $filters ), 200, $cursor );
			foreach ( LedgerQuery::present( $page['lines'] ) as $line ) {
				$csv->row( self::cells( 'ledger', $columns, $line ) );
				++$written;
			}
			$cursor = (string) $page['next_cursor'];
			wp_cache_flush_runtime();
		} while ( '' !== $cursor && $written < self::chunk() );
		$csv->close();
		if ( '' !== $cursor ) {
			update_option( $key, $cursor, false );
		} else {
			delete_option( $key );
		}
		return array(
			'written' => $written,
			'more'    => '' !== $cursor,
		);
	}

	/**
	 * Ledger or price history as Excel (more sheets past a sheet's limit).
	 *
	 * @param string               $report  Report.
	 * @param array<string, mixed> $filters Filters.
	 * @param string               $path    File.
	 * @return int Rows.
	 */
	private static function listXlsx( $report, array $filters, $path ) {
		$book     = new XlsxWriter();
		$headings = array_values( self::columns( $report ) );
		$title    = 'ledger' === $report ? __( 'Ledger', 'stock-audit-for-woocommerce' ) : __( 'Price history', 'stock-audit-for-woocommerce' );
		$sheet    = 1;
		$in_sheet = 0;
		$book->sheet( $title, array_fill( 0, count( $headings ), 14 ) );
		$book->row( $headings, XlsxWriter::BOLD );
		$rows = self::eachRow(
			$report,
			$filters,
			function ( $cells ) use ( $book, $headings, $title, &$sheet, &$in_sheet ) {
				if ( $in_sheet >= self::SHEET_ROWS ) {
					++$sheet;
					$in_sheet = 0;
					$book->sheet( $title . ' ' . $sheet, array_fill( 0, count( $headings ), 14 ) );
					$book->row( $headings, XlsxWriter::BOLD );
				}
				$book->row( $cells );
				++$in_sheet;
			}
		);
		self::put( $path, $book->bytes() );
		return $rows;
	}

	/**
	 * Ledger or price history as PDF (first PDF_ROWS rows, noted).
	 *
	 * @param string               $report  Report.
	 * @param array<string, mixed> $filters Filters.
	 * @param string               $path    File.
	 * @return int Rows in the PDF.
	 * @throws \RuntimeException When the PDF cannot be made (the export is marked failed).
	 */
	private static function listPdf( $report, array $filters, $path ) {
		$all     = self::columns( $report );
		$keep    = 'ledger' === $report
			? array( 'created_at', 'product_name', 'type', 'reason', 'user', 'qty_change', 'qty_after', 'value' )
			: array( 'created_at', 'product_name', 'field', 'old_value', 'new_value', 'user', 'source' );
		$keep    = array_values( array_intersect( $keep, array_keys( $all ) ) );
		$keys    = array_keys( $all );
		$rows    = array();
		$count   = self::eachRow(
			$report,
			$filters,
			function ( $cells ) use ( &$rows, $keys, $keep ) {
				$named  = array_combine( $keys, $cells );
				$rows[] = array_map(
					function ( $key ) use ( $named ) {
						return $named[ $key ];
					},
					$keep
				);
			},
			self::pdfRows() + 1
		);
		$more    = $count > self::pdfRows();
		$rows    = array_slice( $rows, 0, self::pdfRows() );
		$totals  = 'ledger' === $report ? LedgerQuery::totals( self::ledgerFilters( $filters ) ) : null;
		$heads   = array_map(
			function ( $key ) use ( $all ) {
				return $all[ $key ];
			},
			$keep
		);
		$summary = $totals ? sprintf(
			/* translators: 1: lines, 2: net change, 3: value at cost */
			__( '%1$s lines, net change %2$s, %3$s at cost.', 'stock-audit-for-woocommerce' ),
			number_format_i18n( $totals['count'] ),
			wc_format_decimal( $totals['qty_change'], false, true ),
			wp_strip_all_tags( html_entity_decode( wc_price( $totals['value'] ), ENT_QUOTES, 'UTF-8' ) )
		) : '';
		$html  = View::admin(
			'pdf.table',
			array(
				'title'    => 'ledger' === $report ? __( 'Stock ledger', 'stock-audit-for-woocommerce' ) : __( 'Price and cost history', 'stock-audit-for-woocommerce' ),
				'subtitle' => self::rangeText( $filters ),
				'store'    => get_bloginfo( 'name' ),
				'printed'  => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
				'headings' => $heads,
				'rows'     => $rows,
				'summary'  => $summary,
				/* translators: %s: number of lines */
				'note'     => $more ? sprintf( __( 'This PDF lists the first %s lines; the totals cover all of them. Export as CSV or Excel for every line.', 'stock-audit-for-woocommerce' ), number_format_i18n( self::pdfRows() ) ) : '',
			)
		);
		$bytes = PdfWriter::render( $html, 'landscape' );
		if ( is_wp_error( $bytes ) ) {
			throw new \RuntimeException( $bytes->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stored as the export's error, escaped where shown.
		}
		self::put( $path, $bytes );
		return count( $rows );
	}

	/**
	 * Cells of one row in column order.
	 *
	 * @param string               $report  Report.
	 * @param string[]             $columns Column keys.
	 * @param array<string, mixed> $row     Ledger API array or price history array.
	 * @return array<int, mixed>
	 */
	private static function cells( $report, array $columns, array $row ) {
		if ( 'ledger' === $report ) {
			$unit         = null !== $row['unit_cost'] ? $row['unit_cost'] : $row['unit_price'];
			$row['value'] = null === $unit ? null : round( $row['qty_change'] * $unit, 4 );
			$row['type']  = 'setting' === $row['type'] ? Labels::setting( $row ) : Labels::type( $row['type'] );
			// Another plugin's lines show the plugin's name, as on the ledger page (SPEC 7.1).
			$row['source'] = isset( $row['source_label'] ) ? $row['source_label'] : $row['source'];
		}
		$row['created_at'] = isset( $row['created_at'] ) ? wp_date( 'Y-m-d H:i:s', strtotime( $row['created_at'] ) ) : '';
		if ( isset( $row['is_rebuilt'] ) ) {
			$row['is_rebuilt'] = $row['is_rebuilt'] ? __( 'Yes', 'stock-audit-for-woocommerce' ) : '';
		}
		$out = array();
		foreach ( $columns as $key ) {
			if ( array_key_exists( $key, $row ) ) {
				$out[] = $row[ $key ];
				continue;
			}
			/**
			 * Value of a column added with `ext_sia_export_columns`.
			 *
			 * @since 1.0.0
			 * @param mixed  $value  Value.
			 * @param string $key    Column.
			 * @param array  $row    Row.
			 * @param string $report Report.
			 */
			$out[] = apply_filters( 'ext_sia_export_cell', '', $key, $row, $report );
		}
		return $out;
	}

	/**
	 * Price history rows for the filters (product, category, field, from, to).
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @param int                  $limit   Limit.
	 * @param int                  $offset  Offset.
	 * @return object[]
	 */
	private static function priceRows( array $filters, $limit, $offset ) {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		$ids    = array();
		if ( ! empty( $filters['product'] ) ) {
			$ids = array_map( 'absint', (array) $filters['product'] );
		}
		if ( ! empty( $filters['category'] ) ) {
			$cats = array();
			foreach ( (array) $filters['category'] as $term ) {
				$cats = array_merge( $cats, \EXT_SIA\Services\Reports\ProductInfo::withChildren( (int) $term ) );
			}
			$in_cat = get_objects_in_term( $cats, 'product_cat' );
			$in_cat = is_array( $in_cat ) ? array_map( 'intval', $in_cat ) : array();
			$ids    = $ids ? array_values( array_intersect( $ids, $in_cat ) ) : $in_cat;
			if ( ! $ids ) {
				return array();
			}
		}
		if ( $ids ) {
			$in      = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$where[] = "( product_id IN ({$in}) OR product_id IN ( SELECT ID FROM {$wpdb->posts} WHERE post_parent IN ({$in}) AND post_type = 'product_variation' ) )";
			$params  = array_merge( $params, $ids, $ids );
		}
		if ( ! empty( $filters['field'] ) ) {
			$fields = array_values( array_intersect( (array) $filters['field'], \EXT_SIA\Services\Cost\PriceHistoryRepository::FIELDS ) );
			if ( $fields ) {
				$where[] = 'field IN (' . implode( ',', array_fill( 0, count( $fields ), '%s' ) ) . ')';
				$params  = array_merge( $params, $fields );
			}
		}
		if ( ! empty( $filters['from'] ) && DateRange::startUtc( $filters['from'] ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = DateRange::startUtc( $filters['from'] );
		}
		if ( ! empty( $filters['to'] ) && DateRange::endUtc( $filters['to'] ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = DateRange::endUtc( $filters['to'] );
		}
		$params[] = (int) $limit;
		$params[] = (int) $offset;
		$table    = PriceHistory::tableName();
		$sql      = "SELECT * FROM {$table} WHERE " . implode( ' AND ', $where ) . ' ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d';
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin table; placeholders built above.
	}

	/**
	 * A price history row with product and user names.
	 *
	 * @param object $row Row.
	 * @return array<string, mixed>
	 */
	private static function priceArray( $row ) {
		$product = wc_get_product( (int) $row->product_id );
		$user    = $row->user_id ? get_userdata( (int) $row->user_id ) : null;
		return array(
			'id'           => (int) $row->id,
			'created_at'   => mysql_to_rfc3339( $row->created_at ),
			'product_name' => $product ? wp_strip_all_tags( $product->get_formatted_name() ) : '#' . (int) $row->product_id,
			'product_id'   => (int) $row->product_id,
			'sku'          => $product ? (string) $product->get_sku( 'edit' ) : '',
			'field'        => Labels::priceField( $row->field ),
			'old_value'    => self::priceCell( $row->field, $row->old_value ),
			'new_value'    => self::priceCell( $row->field, $row->new_value ),
			'user'         => $user ? $user->display_name : '',
			'source'       => Labels::source( (string) $row->source ),
		);
	}

	/**
	 * A price history value for a file: prices as numbers (so a spreadsheet can
	 * add them up), sale dates as Y-m-d in store time, '' when empty.
	 *
	 * @param string      $field Field.
	 * @param string|null $value Stored value.
	 * @return string|float
	 */
	private static function priceCell( $field, $value ) {
		if ( null === $value || '' === $value ) {
			return '';
		}
		if ( ! is_numeric( $value ) ) {
			return (string) $value;
		}
		if ( in_array( $field, array( 'sale_from', 'sale_to' ), true ) ) {
			return wp_date( 'Y-m-d', (int) $value );
		}
		return (float) $value;
	}

	/**
	 * Ledger filters from export filters (the ledger page's keys).
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<string, mixed>
	 */
	private static function ledgerFilters( array $filters ) {
		return LedgerQuery::sanitize( array_intersect_key( $filters, LedgerQuery::FILTERS ) );
	}

	/**
	 * Variance input: store dates (from / to) become the report's UTC
	 * after / before; after / before as sent by the report screen are
	 * turned to UTC as the REST route does.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return array<string, mixed>
	 */
	private static function varianceInput( array $filters ) {
		$input = $filters;
		if ( ! empty( $filters['from'] ) ) {
			$input['after'] = DateRange::startUtc( $filters['from'] );
		} elseif ( ! empty( $filters['after'] ) ) {
			$input['after'] = get_gmt_from_date( $filters['after'] );
		}
		if ( ! empty( $filters['to'] ) ) {
			$input['before'] = DateRange::endUtc( $filters['to'] );
		} elseif ( ! empty( $filters['before'] ) ) {
			$input['before'] = get_gmt_from_date( $filters['before'] );
		}
		if ( isset( $input['count'] ) && ! is_array( $input['count'] ) ) {
			$input['count'] = array_filter( array_map( 'absint', explode( ',', (string) $input['count'] ) ) );
		}
		return $input;
	}

	/**
	 * "from – to" for a PDF heading.
	 *
	 * @param array<string, mixed> $filters Filters.
	 * @return string
	 */
	private static function rangeText( array $filters ) {
		$from = ! empty( $filters['from'] ) ? (string) $filters['from'] : '';
		$to   = ! empty( $filters['to'] ) ? (string) $filters['to'] : '';
		return $from || $to ? trim( $from . ' – ' . $to, ' –' ) : __( 'All dates', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Sends a finished file to its owner (or anyone who manages settings).
	 *
	 * @return void
	 */
	public static function download() {
		$id = isset( $_GET['export'] ) ? absint( $_GET['export'] ) : 0;
		check_admin_referer( self::ACTION . '_' . $id );
		$row = self::find( $id );
		if ( ! $row || ! self::canSee( $row ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'stock-audit-for-woocommerce' ), '', array( 'response' => 403 ) );
		}
		$path = self::path( $row );
		if ( 'done' !== $row->status || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'This export is not ready or has expired.', 'stock-audit-for-woocommerce' ), '', array( 'response' => 404 ) );
		}
		$types = array(
			'csv'  => 'text/csv; charset=utf-8',
			'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			'pdf'  => 'application/pdf',
		);
		nocache_headers();
		header( 'Content-Type: ' . $types[ $row->format ] );
		header( 'Content-Disposition: attachment; filename="' . self::downloadName( $row ) . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		readfile( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams the file.
		exit;
	}

	/**
	 * Whether the current user may see an export.
	 *
	 * @param object $row Export.
	 * @return bool
	 */
	public static function canSee( $row ) {
		return current_user_can( Capabilities::VIEW_LEDGER ) && ( get_current_user_id() === (int) $row->created_by || current_user_can( Capabilities::MANAGE_SETTINGS ) );
	}

	/**
	 * Export for the API.
	 *
	 * @param object $row Export.
	 * @return array<string, mixed>
	 */
	public static function present( $row ) {
		$done = 'done' === $row->status && is_readable( self::path( $row ) );
		return array(
			'id'           => (int) $row->id,
			'report'       => (string) $row->report,
			'format'       => (string) $row->format,
			'status'       => (string) $row->status,
			'rows'         => (int) $row->row_count,
			'error'        => $row->error ? (string) $row->error : null,
			'file_name'    => self::downloadName( $row ),
			'download_url' => $done ? add_query_arg(
				array(
					'action'   => self::ACTION,
					'export'   => (int) $row->id,
					'_wpnonce' => wp_create_nonce( self::ACTION . '_' . (int) $row->id ),
				),
				admin_url( 'admin-post.php' )
			) : null,
			'created_at'   => mysql_to_rfc3339( $row->created_at ),
			'completed_at' => $row->completed_at ? mysql_to_rfc3339( $row->completed_at ) : null,
			'expires_at'   => $row->expires_at ? mysql_to_rfc3339( $row->expires_at ) : null,
		);
	}

	/**
	 * One export.
	 *
	 * @param int $id Id.
	 * @return object|null
	 */
	public static function find( $id ) {
		global $wpdb;
		$table = Exports::tableName();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table.
	}

	/**
	 * A user's recent exports.
	 *
	 * @param int $user_id User.
	 * @param int $limit   Most.
	 * @return object[]
	 */
	public static function recent( $user_id, $limit = 20 ) {
		global $wpdb;
		$table = Exports::tableName();
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE created_by = %d ORDER BY id DESC LIMIT %d", $user_id, $limit ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; created_by index.
	}

	/**
	 * Removes expired exports and their files.
	 *
	 * @return int Removed.
	 */
	public static function cleanup() {
		global $wpdb;
		$table = Exports::tableName();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE expires_at < %s LIMIT 500", current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table; expires_at index.
		foreach ( $rows as $row ) {
			$path = self::path( $row );
			if ( file_exists( $path ) ) {
				wp_delete_file( $path );
			}
			delete_option( 'ext_sia_export_cursor_' . md5( $path ) );
			$wpdb->delete( $table, array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table.
		}
		return count( $rows );
	}

	/**
	 * Folder for export files: uploads/ext-sia-exports, closed to the web
	 * (.htaccess, index.php; file names carry a random part too).
	 *
	 * @return string Path with trailing slash.
	 */
	public static function dir() {
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . 'ext-sia-exports/';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '.htaccess' ) ) {
			self::put( $dir . '.htaccess', "Require all denied\nDeny from all\n" );
			self::put( $dir . 'index.php', "<?php\n// Silence is golden.\n" );
		}
		return $dir;
	}

	/**
	 * File path of an export.
	 *
	 * @param object $row Export.
	 * @return string
	 */
	public static function path( $row ) {
		$name = $row->file_name ? basename( (string) $row->file_name ) : (int) $row->id . '-' . wp_hash( 'ext-sia-export-' . (int) $row->id . $row->created_at ) . '.' . $row->format;
		return self::dir() . $name;
	}

	/**
	 * File name the user sees.
	 *
	 * @param object $row Export.
	 * @return string
	 */
	private static function downloadName( $row ) {
		return sanitize_file_name( 'stock-' . str_replace( '_', '-', $row->report ) . '-' . wp_date( 'Y-m-d', strtotime( $row->created_at . ' UTC' ) ) . '-' . (int) $row->id . '.' . $row->format );
	}

	/**
	 * Filters of an export.
	 *
	 * @param object $row Export.
	 * @return array<string, mixed>
	 */
	private static function filters( $row ) {
		$filters = json_decode( (string) $row->filters, true );
		return is_array( $filters ) ? $filters : array();
	}

	/**
	 * Updates an export.
	 *
	 * @param int                  $id     Id.
	 * @param array<string, mixed> $fields Fields.
	 * @return void
	 */
	private static function update( $id, array $fields ) {
		global $wpdb;
		$wpdb->update( Exports::tableName(), $fields, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table; update() prepares the values.
	}

	/**
	 * Writes a file.
	 *
	 * @param string $path     Path.
	 * @param string $contents Contents.
	 * @return void
	 * @throws \RuntimeException When given an error instead of contents.
	 */
	private static function put( $path, $contents ) {
		if ( is_wp_error( $contents ) ) {
			throw new \RuntimeException( $contents->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Stored as the export's error, escaped where shown.
		}
		file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Export files in the plugin's own uploads folder.
	}
}

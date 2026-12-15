<?php
/**
 * WP-CLI: wp ext-sia export
 *
 * @package EXT_SIA\Cli
 */

namespace EXT_SIA\Cli;

use EXT_SIA\Core\BaseCommand;
use EXT_SIA\Services\Export\ExportBuilder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exports a report to a file.
 *
 * @package EXT_SIA
 * @subpackage Cli
 * @since 1.0.0
 */
class ExportCommand extends BaseCommand {

	/**
	 * Command name.
	 */
	const COMMAND = 'ext-sia export';

	/**
	 * Writes a report (ledger, period, variance, shrinkage, valuation or
	 * price_history) to a file, in this process, with no row limit.
	 *
	 * ## OPTIONS
	 *
	 * <report>
	 * : ledger, period, variance, shrinkage, valuation or price_history.
	 *
	 * --file=<path>
	 * : File to write.
	 *
	 * [--format=<format>]
	 * : csv, xlsx or pdf.
	 * ---
	 * default: csv
	 * ---
	 *
	 * [--from=<date>]
	 * : First day, store time (Y-m-d).
	 *
	 * [--to=<date>]
	 * : Last day, store time (Y-m-d).
	 *
	 * [--range=<preset>]
	 * : this_month, last_month, this_quarter, last_quarter, this_year, last_year …
	 *
	 * [--date=<date>]
	 * : Valuation: stock at the end of this day.
	 *
	 * [--product=<ids>]
	 * : Product ids (ledger, price_history).
	 *
	 * [--category=<id>]
	 * : Category id.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ext-sia export ledger --range=last_month --file=ledger.csv
	 *     wp ext-sia export valuation --date=2026-12-31 --format=xlsx --file=valuation.xlsx
	 *
	 * @param array<string, mixed> $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		$report = isset( $args[0] ) ? (string) $args[0] : '';
		$format = isset( $assoc_args['format'] ) ? (string) $assoc_args['format'] : 'csv';
		$file   = (string) $assoc_args['file'];
		if ( ! in_array( $report, ExportBuilder::REPORTS, true ) || ! in_array( $format, ExportBuilder::FORMATS, true ) ) {
			\WP_CLI::error( __( 'Unknown report or format.', 'stock-audit-for-woocommerce' ) );
		}
		$filters = array_diff_key( $assoc_args, array_flip( array( 'file', 'format' ) ) );
		foreach ( array( 'product', 'category' ) as $key ) {
			if ( isset( $filters[ $key ] ) ) {
				$filters[ $key ] = 'category' === $key && 'ledger' !== $report && 'price_history' !== $report ? (int) $filters[ $key ] : array_map( 'absint', explode( ',', (string) $filters[ $key ] ) );
			}
		}
		$rows = ExportBuilder::buildFile( $report, $format, $filters, $file );
		/* translators: 1: rows, 2: file */
		\WP_CLI::success( sprintf( __( 'Wrote %1$d rows to %2$s.', 'stock-audit-for-woocommerce' ), $rows, $file ) );
	}
}

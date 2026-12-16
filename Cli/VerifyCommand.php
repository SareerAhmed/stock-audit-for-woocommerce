<?php
/**
 * WP-CLI: wp ext-sia verify
 *
 * @package EXT_SIA\Cli
 */

namespace EXT_SIA\Cli;

use EXT_SIA\Core\BaseCommand;
use EXT_SIA\Services\Ledger\IntegrityCheck;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Checks that the stock ledger adds up.
 *
 * @package EXT_SIA
 * @subpackage Cli
 * @since 1.0.0
 */
class VerifyCommand extends BaseCommand {

	/**
	 * Command name.
	 */
	const COMMAND = 'ext-sia verify';

	/**
	 * Checks that the stock ledger adds up, and exits with code 1 if it does not.
	 * Changes nothing.
	 *
	 * Checks: (1) the last ledger line of every managed product and variation
	 * equals its live stock; (2) before + change = after on every line; (3) each
	 * line starts where the previous one ended; (4) no order item was reduced
	 * twice; (5) applied counts and adjustments match their ledger lines; (6)
	 * undone ones have matching reverse lines; (7) no orphan rows.
	 *
	 * ## OPTIONS
	 *
	 * [--product=<ids>]
	 * : Comma-separated product or variation ids. Limits checks 1 to 6 to them
	 * and the counts and adjustments that include them.
	 *
	 * [--format=<format>]
	 * : Output format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - csv
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ext-sia verify
	 *     wp ext-sia verify --product=12,34 --format=json
	 *
	 * @param array<string, mixed> $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		$options = array();
		if ( ! empty( $assoc_args['product'] ) ) {
			$options['products'] = wp_parse_id_list( (string) $assoc_args['product'] );
		}
		$format = isset( $assoc_args['format'] ) ? sanitize_key( $assoc_args['format'] ) : 'table';
		$result = IntegrityCheck::run( $options );
		$found  = $result['violations'];

		if ( 'count' === $format ) {
			\WP_CLI::line( (string) count( $found ) );
		} elseif ( $found ) {
			\WP_CLI\Utils\format_items( in_array( $format, array( 'json', 'csv' ), true ) ? $format : 'table', $found, array( 'check', 'code', 'product_id', 'ledger_id', 'ref', 'message' ) );
		}
		if ( 'table' === $format ) {
			foreach ( $result['notes'] as $note ) {
				\WP_CLI::log( $note );
			}
		}
		if ( $found ) {
			if ( 'table' === $format ) {
				/* translators: %d: number of problems */
				\WP_CLI::error( sprintf( _n( '%d problem found.', '%d problems found.', count( $found ), 'stock-audit-for-woocommerce' ), count( $found ) ), false );
			}
			\WP_CLI::halt( 1 );
		}
		if ( 'table' === $format ) {
			\WP_CLI::success(
				sprintf(
					/* translators: 1: products, 2: ledger lines, 3: order items, 4: counts and adjustments */
					__( 'The ledger adds up: %1$d products, %2$d lines, %3$d order items, %4$d counts and adjustments checked.', 'stock-audit-for-woocommerce' ),
					$result['checked']['products'],
					$result['checked']['lines'],
					$result['checked']['order_items'],
					$result['checked']['documents']
				)
			);
		}
	}
}

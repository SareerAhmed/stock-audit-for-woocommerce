<?php
/**
 * WP-CLI: wp ext-sia rebuild-history
 *
 * @package EXT_SIA\Cli
 */

namespace EXT_SIA\Cli;

use EXT_SIA\Core\BaseCommand;
use EXT_SIA\Services\History\HistoryRebuilder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rebuilds past sales and refunds from order notes.
 *
 * @package EXT_SIA
 * @subpackage Cli
 * @since 1.0.0
 */
class RebuildHistoryCommand extends BaseCommand {

	/**
	 * Command name.
	 */
	const COMMAND = 'ext-sia rebuild-history';

	/**
	 * Rebuilds past sales and refunds from order notes, in this process.
	 * Earlier rebuilt lines are replaced; live ledger lines are untouched.
	 *
	 * ## OPTIONS
	 *
	 * [--months=<n>]
	 * : How far back. Default: the setting (12).
	 *
	 * ## EXAMPLES
	 *
	 *     wp ext-sia rebuild-history --months=6
	 *
	 * @param array<string, mixed> $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		$months   = isset( $assoc_args['months'] ) ? absint( $assoc_args['months'] ) : HistoryRebuilder::months();
		$progress = HistoryRebuilder::start( max( 1, $months ), true );
		if ( is_wp_error( $progress ) ) {
			$this->fail( $progress );
			return;
		}
		\WP_CLI::success(
			sprintf(
				/* translators: 1: orders, 2: lines, 3: products */
				__( 'Read %1$d orders, wrote %2$d lines for %3$d products.', 'stock-audit-for-woocommerce' ),
				$progress['done'],
				$progress['lines'],
				$progress['products']
			)
		);
	}
}

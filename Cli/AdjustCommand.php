<?php
/**
 * WP-CLI: wp ext-sia adjust
 *
 * @package EXT_SIA\Cli
 */

namespace EXT_SIA\Cli;

use EXT_SIA\Core\BaseCommand;
use EXT_SIA\Services\Adjustments\AdjustmentService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adjusts stock with a reason, recorded in the stock ledger.
 *
 * @package EXT_SIA
 * @subpackage Cli
 * @since 1.0.0
 */
class AdjustCommand extends BaseCommand {

	/**
	 * Command name.
	 */
	const COMMAND = 'ext-sia adjust';

	/**
	 * Adjusts stock with a reason, recorded in the stock ledger.
	 *
	 * Runs as the user given with --user. Above the approval threshold the
	 * adjustment waits for approval unless that user may approve.
	 *
	 * ## OPTIONS
	 *
	 * --product=<ids>
	 * : Product or variation id. Several ids separated by commas get the same quantity.
	 *
	 * --qty=<n>
	 * : Quantity (new stock for --mode=set).
	 *
	 * [--mode=<mode>]
	 * : set, add or remove.
	 * ---
	 * default: add
	 * options:
	 *   - set
	 *   - add
	 *   - remove
	 * ---
	 *
	 * --reason=<slug>
	 * : Reason slug or id, e.g. damaged.
	 *
	 * [--note=<text>]
	 * : Note.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ext-sia adjust --product=123 --qty=2 --mode=remove --reason=damaged --note="Dropped" --user=admin
	 *
	 * @param array<string, mixed> $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		$ids   = array_filter( array_map( 'absint', explode( ',', (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'product', '' ) ) ) );
		$qty   = \WP_CLI\Utils\get_flag_value( $assoc_args, 'qty', null );
		$lines = array();
		foreach ( $ids as $id ) {
			$lines[] = array(
				'product_id' => $id,
				'qty'        => $qty,
			);
		}

		$row = AdjustmentService::create(
			array(
				'kind'   => 'adjustment',
				'mode'   => \WP_CLI\Utils\get_flag_value( $assoc_args, 'mode', 'add' ),
				'reason' => \WP_CLI\Utils\get_flag_value( $assoc_args, 'reason', '' ),
				'note'   => \WP_CLI\Utils\get_flag_value( $assoc_args, 'note', '' ),
				'source' => 'wp ext-sia adjust',
				'lines'  => $lines,
			),
			get_current_user_id(),
			true
		);
		if ( is_wp_error( $row ) ) {
			$this->fail( $row );
			return;
		}
		if ( 'pending' === $row->status ) {
			/* translators: %d: adjustment id */
			\WP_CLI::warning( sprintf( __( 'Adjustment #%d is above the approval threshold and waits for approval. No stock changed.', 'stock-audit-for-woocommerce' ), $row->id ) );
			return;
		}
		/* translators: 1: adjustment id, 2: number of products */
		\WP_CLI::success( sprintf( __( 'Adjustment #%1$d applied to %2$d product(s).', 'stock-audit-for-woocommerce' ), $row->id, $row->line_count ) );
	}
}

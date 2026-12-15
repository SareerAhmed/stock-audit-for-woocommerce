<?php
/**
 * WP-CLI: wp ext-sia count
 *
 * @package EXT_SIA\Cli
 */

namespace EXT_SIA\Cli;

use EXT_SIA\Core\BaseCommand;
use EXT_SIA\Services\Counts\CountApplier;
use EXT_SIA\Services\Counts\CountSession;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Creates, applies and undoes stock counts.
 *
 * @package EXT_SIA
 * @subpackage Cli
 * @since 1.0.0
 */
class CountCommand extends BaseCommand {

	/**
	 * Command name.
	 */
	const COMMAND = 'ext-sia count';

	/**
	 * Creates a draft stock count.
	 *
	 * ## OPTIONS
	 *
	 * [--kind=<kind>]
	 * : full, partial or cycle.
	 * ---
	 * default: full
	 * options:
	 *   - full
	 *   - partial
	 *   - cycle
	 * ---
	 *
	 * [--title=<title>]
	 * : Title.
	 *
	 * [--product=<ids>]
	 * : Product ids, separated by commas (partial or cycle).
	 *
	 * [--category=<ids>]
	 * : Category ids (partial).
	 *
	 * [--tag=<ids>]
	 * : Tag ids (partial).
	 *
	 * [--stock-status=<statuses>]
	 * : instock, outofstock, onbackorder (partial).
	 *
	 * [--random=<n>]
	 * : Random sample size (partial).
	 *
	 * [--blind]
	 * : Hide expected quantities from counters.
	 *
	 * [--open]
	 * : Open it for counting straight away.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ext-sia count create --kind=partial --category=15 --blind --open --user=admin
	 *
	 * @param array<string, mixed> $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function create( $args, $assoc_args ) {
		$scope = array();
		foreach ( array( 'product', 'category', 'tag', 'random' ) as $key ) {
			$value = \WP_CLI\Utils\get_flag_value( $assoc_args, $key, '' );
			if ( '' !== $value ) {
				$scope[ $key ] = $value;
			}
		}
		$status = \WP_CLI\Utils\get_flag_value( $assoc_args, 'stock-status', '' );
		if ( '' !== $status ) {
			$scope['stock_status'] = $status;
		}
		$row = CountSession::create(
			array(
				'kind'  => \WP_CLI\Utils\get_flag_value( $assoc_args, 'kind', 'full' ),
				'title' => \WP_CLI\Utils\get_flag_value( $assoc_args, 'title', '' ),
				'blind' => (bool) \WP_CLI\Utils\get_flag_value( $assoc_args, 'blind', false ),
				'scope' => $scope,
			),
			get_current_user_id()
		);
		if ( ! is_wp_error( $row ) && \WP_CLI\Utils\get_flag_value( $assoc_args, 'open', false ) ) {
			$row = CountSession::open( (int) $row->id );
		}
		if ( is_wp_error( $row ) ) {
			$this->fail( $row );
			return;
		}
		/* translators: 1: count id, 2: number of lines, 3: status */
		\WP_CLI::success( sprintf( __( 'Count #%1$d created with %2$d line(s), status %3$s.', 'stock-audit-for-woocommerce' ), $row->id, $row->line_count, $row->status ) );
	}

	/**
	 * Applies an approved count. With --approve, first finishes counting and
	 * accepts every counted line.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Count id.
	 *
	 * [--approve]
	 * : Finish counting and accept every counted line first.
	 *
	 * [--reason=<slug>]
	 * : Reason for the differences.
	 * ---
	 * default: count-correction
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp ext-sia count apply 12 --approve --user=admin
	 *
	 * @param array<string, mixed> $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function apply( $args, $assoc_args ) {
		$id = absint( $args[0] ?? 0 );
		if ( \WP_CLI\Utils\get_flag_value( $assoc_args, 'approve', false ) ) {
			$row = CountSession::find( $id );
			if ( $row && in_array( $row->status, array( 'open', 'counting', 'paused' ), true ) ) {
				$row = CountSession::finish( $id );
			}
			if ( ! is_wp_error( $row ) && $row && in_array( $row->status, array( 'in_review', 'awaiting_approval' ), true ) ) {
				$row = CountSession::approve(
					$id,
					get_current_user_id(),
					array(
						'accept' => 'all',
						'reason' => \WP_CLI\Utils\get_flag_value( $assoc_args, 'reason', 'count-correction' ),
					)
				);
			}
			if ( is_wp_error( $row ) ) {
				$this->fail( $row );
				return;
			}
			if ( $row && 'in_review' === $row->status ) {
				\WP_CLI::warning( __( 'Some lines still wait for a recount. Nothing was applied.', 'stock-audit-for-woocommerce' ) );
				return;
			}
		}
		$row = CountApplier::apply( $id, get_current_user_id(), true );
		if ( is_wp_error( $row ) ) {
			$this->fail( $row );
			return;
		}
		/* translators: %d: count id */
		\WP_CLI::success( sprintf( __( 'Count #%d applied.', 'stock-audit-for-woocommerce' ), $id ) );
	}

	/**
	 * Undoes an applied count: each line's own change is reversed, so sales
	 * and receipts made since stay counted.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Count id.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ext-sia count undo 12 --user=admin
	 *
	 * @param array<string, mixed> $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function undo( $args, $assoc_args ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- WP-CLI signature.
		$id  = absint( $args[0] ?? 0 );
		$row = CountApplier::undo( $id, get_current_user_id(), true );
		if ( is_wp_error( $row ) ) {
			$this->fail( $row );
			return;
		}
		foreach ( CountApplier::skippedOnUndo( $id ) as $line ) {
			/* translators: %d: product id */
			\WP_CLI::warning( sprintf( __( 'Product #%d was deleted or no longer tracks stock; its change cannot be restored.', 'stock-audit-for-woocommerce' ), $line['product_id'] ) );
		}
		/* translators: %d: count id */
		\WP_CLI::success( sprintf( __( 'Count #%d undone.', 'stock-audit-for-woocommerce' ), $id ) );
	}
}

<?php
/**
 * WP-CLI: wp ext-sia dev seed (development only)
 *
 * @package EXT_SIA\Cli\Dev
 */

namespace EXT_SIA\Cli\Dev;

use EXT_SIA\Core\BaseCommand;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fills a test site with load-test data (BUILD-PLAN N16).
 *
 * Development only: the `Cli/Dev` folder is left out of the release zip
 * (`.distignore`) and the command is only registered when the site's
 * environment type is `local` or `development`.
 *
 * @package EXT_SIA
 * @subpackage Cli\Dev
 * @since 1.0.0
 */
class SeedCommand extends BaseCommand {

	/**
	 * Command name.
	 */
	const COMMAND = 'ext-sia dev seed';

	/**
	 * Registers the command on development sites only.
	 *
	 * @return void
	 */
	public static function register() {
		if ( in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) ) {
			parent::register();
		}
	}

	/**
	 * Adds simple products that track stock and a ledger history for them,
	 * written straight to the database so millions of lines take minutes.
	 * The history covers the last months with sales, refunds, goods
	 * received, losses with reasons and stock corrections, and each
	 * product's stock equals its last line, so `wp ext-sia verify` passes.
	 * For load tests on a throwaway site: there is no undo, so export the
	 * database first.
	 *
	 * ## OPTIONS
	 *
	 * [--products=<number>]
	 * : Products to add.
	 * ---
	 * default: 1000
	 * ---
	 *
	 * [--lines=<number>]
	 * : Ledger lines to add, spread unevenly over the products (some
	 * products move far more than others).
	 * ---
	 * default: 40000
	 * ---
	 *
	 * [--months=<number>]
	 * : How far back the history goes.
	 * ---
	 * default: 24
	 * ---
	 *
	 * [--seed=<number>]
	 * : Random seed, for the same data on every run.
	 * ---
	 * default: 1
	 * ---
	 *
	 * [--yes]
	 * : Skip the confirmation.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ext-sia dev seed --products=50000 --lines=2000000 --yes
	 *
	 * @param array<string, mixed> $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		$products = max( 1, (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'products', 1000 ) );
		$lines    = max( $products * 2, (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'lines', 40000 ) );
		$months   = max( 1, min( 120, (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'months', 24 ) ) );
		$seed     = (int) \WP_CLI\Utils\get_flag_value( $assoc_args, 'seed', 1 );

		/* translators: 1: products, 2: ledger lines */
		\WP_CLI::confirm( sprintf( __( 'Add %1$d products and %2$d ledger lines to this site? There is no undo.', 'stock-audit-for-woocommerce' ), $products, $lines ), $assoc_args );

		$seeder = new LoadSeeder( $products, $lines, $months, $seed );
		$start  = microtime( true );
		$done   = $seeder->run(
			static function ( $message ) {
				\WP_CLI::log( $message );
			}
		);
		/* translators: 1: products, 2: ledger lines, 3: seconds */
		\WP_CLI::success( sprintf( __( 'Added %1$d products and %2$d ledger lines in %3$d seconds.', 'stock-audit-for-woocommerce' ), $done['products'], $done['lines'], (int) round( microtime( true ) - $start ) ) );
	}
}

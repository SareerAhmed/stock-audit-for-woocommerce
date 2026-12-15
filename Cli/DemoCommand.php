<?php
/**
 * WP-CLI: wp ext-sia demo
 *
 * @package EXT_SIA\Cli
 */

namespace EXT_SIA\Cli;

use EXT_SIA\Core\BaseCommand;
use EXT_SIA\Services\Demo\DemoSeeder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adds or removes the demo data.
 *
 * @package EXT_SIA
 * @subpackage Cli
 * @since 1.0.0
 */
class DemoCommand extends BaseCommand {

	/**
	 * Command name.
	 */
	const COMMAND = 'ext-sia demo';

	/**
	 * Adds sample stock history for trying the plugin out: eight products
	 * in a "Stock Audit demo" category, goods received, orders (one
	 * refunded), shrinkage adjustments (one undone) and an applied count
	 * with differences. Run it on a test site.
	 *
	 * ## OPTIONS
	 *
	 * [--remove]
	 * : Remove everything the demo added instead.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ext-sia demo --user=admin
	 *     wp ext-sia demo --remove
	 *
	 * @param array<string, mixed> $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Options.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		if ( ! empty( $assoc_args['remove'] ) ) {
			$done = DemoSeeder::remove();
			/* translators: 1: products, 2: orders, 3: counts, 4: adjustments */
			\WP_CLI::success( sprintf( __( 'Removed %1$d products, %2$d orders, %3$d counts and %4$d adjustments.', 'stock-audit-for-woocommerce' ), $done['products'], $done['orders'], $done['counts'], $done['adjustments'] ) );
			return;
		}
		$user = get_current_user_id();
		if ( ! $user ) {
			\WP_CLI::error( __( 'Run it as a user who manages the store, for example --user=admin.', 'stock-audit-for-woocommerce' ) );
		}
		$done = DemoSeeder::seed( $user );
		if ( is_wp_error( $done ) ) {
			$this->fail( $done );
			return;
		}
		/* translators: 1: products, 2: orders, 3: adjustments, 4: count id */
		\WP_CLI::success( sprintf( __( 'Added %1$d products, %2$d orders, %3$d adjustments and count #%4$d.', 'stock-audit-for-woocommerce' ), $done['products'], $done['orders'], $done['adjustments'], $done['count'] ) );
	}
}

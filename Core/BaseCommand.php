<?php
/**
 * Base WP-CLI command
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class BaseCommand
 *
 * Shared helpers for `wp ext-sia …` commands (BUILD-PLAN N3). Each command sets
 * COMMAND and implements __invoke().
 *
 * @package EXT_SIA
 * @subpackage Core
 * @since 1.0.0
 */
abstract class BaseCommand {

	/**
	 * Command name after `wp`, e.g. "ext-sia adjust".
	 */
	const COMMAND = '';

	/**
	 * Registers the command.
	 *
	 * @return void
	 */
	public static function register() {
		if ( class_exists( '\WP_CLI' ) && '' !== static::COMMAND ) {
			\WP_CLI::add_command( static::COMMAND, static::class );
		}
	}

	/**
	 * Stops with the message of a WP_Error (and its per-line errors).
	 *
	 * @param \WP_Error $error Error.
	 * @return void
	 */
	protected function fail( \WP_Error $error ) {
		$data = $error->get_error_data();
		if ( is_array( $data ) && ! empty( $data['errors'] ) ) {
			foreach ( $data['errors'] as $line ) {
				\WP_CLI::warning( sprintf( '#%d: %s', (int) $line['product_id'], $line['message'] ) );
			}
		}
		\WP_CLI::error( $error->get_error_message() );
	}
}

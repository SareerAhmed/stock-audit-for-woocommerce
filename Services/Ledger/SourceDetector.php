<?php
/**
 * Source detector
 *
 * @package EXT_SIA\Services\Ledger
 */

namespace EXT_SIA\Services\Ledger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides the ledger type and source of a stock change (SPEC 7.1 sources).
 *
 * Order of checks:
 * 1. Context set by the code that knows (order lines, product screen, quick
 *    and bulk edit, import, adjustments, counts, Action Scheduler).
 * 2. Another plugin or a theme in the call stack → type "plugin".
 * 3. WP-CLI → "cli". 4. REST → "api" (API key description or application
 *    password name). 5. WP-Cron → "cron".
 * 6. Anything else from a logged-in admin request → "manual"; else "plugin"
 *    with source "unknown".
 *
 * @package EXT_SIA\Services\Ledger
 * @since 1.0.0
 */
class SourceDetector {

	/**
	 * REST credential label cached for the request.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $restCredential = null;

	/**
	 * Detects type, source and reference for a stock change.
	 *
	 * @param array<string, mixed>                  $context Context from RequestContext.
	 * @param array<int, array<string, mixed>>|null $trace   Optional backtrace (tests).
	 * @return array<string, mixed> type, source, and optionally ref_type / ref_id.
	 */
	public static function detect( array $context, $trace = null ) {
		$detected = self::detectRaw( $context, $trace );

		/**
		 * Filters the detected type and source of a stock change.
		 *
		 * @since 1.0.0
		 * @param array $detected type, source, ref_type, ref_id.
		 * @param array $context  Request context.
		 */
		$detected = apply_filters( 'ext_sia_detect_source', $detected, $context );

		$detected['type']   = sanitize_key( isset( $detected['type'] ) ? $detected['type'] : 'plugin' );
		$detected['source'] = self::clip( isset( $detected['source'] ) ? $detected['source'] : '' );
		return $detected;
	}

	/**
	 * Detection without the filter.
	 *
	 * @param array<string, mixed>                  $context Context.
	 * @param array<int, array<string, mixed>>|null $trace   Backtrace.
	 * @return array<string, mixed>
	 */
	private static function detectRaw( array $context, $trace ) {
		if ( ! empty( $context['type'] ) ) {
			return array(
				'type'   => $context['type'],
				'source' => isset( $context['source'] ) ? $context['source'] : '',
			);
		}

		$caller = PluginResolver::callerSlug( $trace );
		if ( '' !== $caller ) {
			return array(
				'type'   => 'plugin',
				'source' => $caller,
			);
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return array(
				'type'   => 'cli',
				'source' => self::cliCommand(),
			);
		}

		if ( self::isRest() ) {
			return array_merge( array( 'type' => 'api' ), self::restCredential() );
		}

		if ( wp_doing_cron() ) {
			return array(
				'type'   => 'cron',
				'source' => 'wp-cron',
			);
		}

		if ( is_admin() && get_current_user_id() ) {
			return array(
				'type'   => 'manual',
				'source' => wp_doing_ajax() ? 'admin_ajax' : 'admin',
			);
		}

		return array(
			'type'   => 'plugin',
			'source' => 'unknown',
		);
	}

	/**
	 * Whether this is a REST request.
	 *
	 * @return bool
	 */
	public static function isRest() {
		if ( function_exists( 'wp_is_serving_rest_request' ) ) {
			return wp_is_serving_rest_request();
		}
		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}

	/**
	 * "wp {command words}" for the running WP-CLI command.
	 *
	 * @return string
	 */
	private static function cliCommand() {
		if ( class_exists( '\WP_CLI' ) ) {
			$runner = \WP_CLI::get_runner();
			// Runner exposes its properties through __get() only.
			$arguments = is_object( $runner ) ? $runner->arguments : null;
			if ( is_array( $arguments ) ) {
				$words = array();
				foreach ( $arguments as $word ) {
					if ( ! is_string( $word ) || ! preg_match( '/^[a-z0-9_-]+$/i', $word ) || count( $words ) >= 3 ) {
						break;
					}
					$words[] = $word;
				}
				if ( $words ) {
					return 'wp ' . implode( ' ', $words );
				}
			}
		}
		return 'wp-cli';
	}

	/**
	 * Names the REST credential: WooCommerce API key description or
	 * application password name. Looked up once per request.
	 *
	 * @return array<string, mixed> source, ref_type, ref_id.
	 */
	public static function restCredential() {
		if ( null !== self::$restCredential ) {
			return self::$restCredential;
		}

		$user_id = get_current_user_id();
		$result  = array( 'source' => 'rest' );

		// Application password (WordPress core).
		if ( $user_id && function_exists( 'rest_get_authenticated_app_password' ) ) {
			$uuid = rest_get_authenticated_app_password();
			if ( $uuid && class_exists( '\WP_Application_Passwords' ) ) {
				$item = \WP_Application_Passwords::get_user_application_password( $user_id, $uuid );
				if ( $item && ! empty( $item['name'] ) ) {
					$result = array(
						'source'   => $item['name'],
						'ref_type' => 'app_password',
					);
				}
			}
		}

		// WooCommerce REST API key. The key must belong to the authenticated user.
		$consumer_key = self::consumerKeyFromRequest();
		if ( 'rest' === $result['source'] && $user_id && '' !== $consumer_key && function_exists( 'wc_api_hash' ) ) {
			global $wpdb;
			$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WooCommerce's own key table; read once per request and cached in a static.
				$wpdb->prepare(
					"SELECT key_id, description FROM {$wpdb->prefix}woocommerce_api_keys WHERE consumer_key = %s AND user_id = %d",
					wc_api_hash( $consumer_key ),
					$user_id
				)
			);
			if ( $row ) {
				$result = array(
					'source'   => '' !== (string) $row->description ? (string) $row->description : 'API key #' . (int) $row->key_id,
					'ref_type' => 'api_key',
					'ref_id'   => (int) $row->key_id,
				);
			}
		}

		self::$restCredential = $result;
		return $result;
	}

	/**
	 * Consumer key sent with the request (basic auth, query string or OAuth 1.0a).
	 * Only read to label the ledger line; WooCommerce has already authenticated it.
	 *
	 * @return string
	 */
	private static function consumerKeyFromRequest() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- REST requests are authenticated by WooCommerce; this only reads the key name for the ledger.
		$candidates = array(
			isset( $_SERVER['PHP_AUTH_USER'] ) ? wp_unslash( $_SERVER['PHP_AUTH_USER'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised below.
			isset( $_GET['consumer_key'] ) ? wp_unslash( $_GET['consumer_key'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised below.
			isset( $_GET['oauth_consumer_key'] ) ? wp_unslash( $_GET['oauth_consumer_key'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised below.
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		foreach ( $candidates as $candidate ) {
			$candidate = is_string( $candidate ) ? sanitize_text_field( $candidate ) : '';
			if ( 0 === strpos( $candidate, 'ck_' ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * Clears the request cache (tests, CLI batches).
	 *
	 * @return void
	 */
	public static function reset() {
		self::$restCredential = null;
	}

	/**
	 * Limits a source label to the column size (64).
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function clip( $value ) {
		$value = sanitize_text_field( (string) $value );
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, 64 ) : substr( $value, 0, 64 );
	}
}

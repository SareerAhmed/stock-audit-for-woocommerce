<?php
/**
 * Base REST controller
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared base for the plugin's REST controllers (BUILD-PLAN N2).
 *
 * Every route is under `ext-sia/v1`, every permission callback checks one of the
 * plugin capabilities (SPEC 7.10), and every argument has a schema with
 * sanitise and validate callbacks from WordPress.
 *
 * Controllers keep the reference plugin's static `init()` entry:
 * `Rest\FooController::init()->registerRoutes()` from `Plugin::onRestApiInit()`.
 *
 * @package EXT_SIA\Core
 * @since 1.0.0
 * @phpstan-consistent-constructor
 */
abstract class BaseRestController extends \WP_REST_Controller {

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'ext-sia/v1';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = self::REST_NAMESPACE;
	}

	/**
	 * Creates the controller.
	 *
	 * @return static
	 */
	public static function init() {
		return new static();
	}

	/**
	 * Registers this controller's routes.
	 *
	 * @return void
	 */
	abstract public function registerRoutes();

	/**
	 * Permission callback that allows users with any of the capabilities.
	 *
	 * @param string[] $caps Capabilities.
	 * @return callable
	 */
	protected function allowAny( array $caps ) {
		return function () use ( $caps ) {
			foreach ( $caps as $cap ) {
				if ( current_user_can( $cap ) ) {
					return true;
				}
			}
			return new \WP_Error(
				'ext_sia_rest_forbidden',
				__( 'Sorry, you are not allowed to do that.', 'stock-audit-for-woocommerce' ),
				array( 'status' => rest_authorization_required_code() )
			);
		};
	}

	/**
	 * Turns a service result into a response: WP_Error stays an error (its
	 * data carries the status), anything else is returned with $status.
	 *
	 * @param mixed $result Result.
	 * @param int   $status HTTP status for success.
	 * @return \WP_REST_Response|\WP_Error
	 */
	protected function respond( $result, $status = 200 ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return new \WP_REST_Response( $result, $status );
	}

	/**
	 * Schema for a positive integer id path argument.
	 *
	 * @return array<string, mixed>
	 */
	protected function idArg() {
		return array(
			'description'       => __( 'Unique identifier.', 'stock-audit-for-woocommerce' ),
			'type'              => 'integer',
			'minimum'           => 1,
			'required'          => true,
			'sanitize_callback' => 'absint',
			'validate_callback' => 'rest_validate_request_arg',
		);
	}
}

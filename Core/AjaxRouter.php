<?php
/**
 * AjaxRouter Class
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Class AjaxRouter
 *
 * Handles routing of AJAX requests to appropriate callbacks.
 *
 * @since 1.0.0
 */
class AjaxRouter {
	/**
	 * Array of registered admin AJAX actions
	 *
	 * @var array<string, mixed>
	 */
	private $adminActions = array();

	/**
	 * Array of registered frontend AJAX actions
	 *
	 * @var array<string, mixed>
	 */
	private $frontActions = array();

	/**
	 * Register an admin AJAX route
	 *
	 * @param string $action The AJAX action name.
	 * @param string $class_name The class name to handle the request.
	 * @param string $method The method name to call.
	 * @return void
	 */
	public function registerAdminRoute( $action, $class_name, $method ) {
		$this->adminActions[ $action ] = array(
			'class'  => $class_name,
			'method' => $method,
		);
	}

	/**
	 * Register a frontend AJAX route
	 *
	 * @param string $action The AJAX action name.
	 * @param string $class_name The class name to handle the request.
	 * @param string $method The method name to call.
	 * @return void
	 */
	public function registerRoute( $action, $class_name, $method ) {
		$this->frontActions[ $action ] = array(
			'class'  => $class_name,
			'method' => $method,
		);
	}

	/**
	 * Initialize AJAX hooks
	 *
	 * @return void
	 */
	public function init() {
		foreach ( $this->adminActions as $action => $handler ) {
			add_action( 'wp_ajax_' . $action, array( $this, 'handleAdminAjaxRequest' ) );
		}

		foreach ( $this->frontActions as $action => $handler ) {
			add_action( 'wp_ajax_' . $action, array( $this, 'handleFrontAjaxRequest' ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( $this, 'handleFrontAjaxRequest' ) );
		}
	}

	/**
	 * Handle admin AJAX requests
	 *
	 * @return void
	 */
	public function handleAdminAjaxRequest() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Reads only the action name, sanitized, to pick a registered handler; each handler checks its own nonce (none are registered: the plugin uses REST).

		if ( isset( $this->adminActions[ $action ] ) ) {
			$class  = $this->adminActions[ $action ]['class'];
			$method = $this->adminActions[ $action ]['method'];

			if ( method_exists( $class, $method ) ) {
				// Check if the class has an init method (singleton pattern).
				if ( method_exists( $class, 'init' ) ) {
					$instance = $class::init();
				} else {
					$instance = new $class();
				}

				// Pass a sanitized version of the request. Note: Controllers typically access $_POST/$_GET directly.
				$sanitized_request = map_deep( wp_unslash( $_REQUEST ), 'sanitize_textarea_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Hands the sanitized request to a registered handler, which checks its own nonce (none are registered: the plugin uses REST).
				$instance->$method( $sanitized_request );
			}
		}
		wp_die();
	}

	/**
	 * Handle frontend AJAX requests
	 *
	 * @return void
	 */
	public function handleFrontAjaxRequest() {
		$action = isset( $_REQUEST['action'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Reads only the action name, sanitized, to pick a registered handler; each handler checks its own nonce (none are registered: the plugin uses REST).
		if ( isset( $this->frontActions[ $action ] ) ) {
			$class  = $this->frontActions[ $action ]['class'];
			$method = $this->frontActions[ $action ]['method'];
			if ( method_exists( $class, $method ) ) {
				// Check if the class has an init method (singleton pattern).
				if ( method_exists( $class, 'init' ) ) {
					$instance = $class::init();
				} else {
					$instance = new $class();
				}

				// Pass a sanitized version of the request. Note: Controllers typically access $_POST/$_GET directly.
				$sanitized_request = map_deep( wp_unslash( $_REQUEST ), 'sanitize_textarea_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Hands the sanitized request to a registered handler, which checks its own nonce (none are registered: the plugin uses REST).
				$instance->$method( $sanitized_request );
			}
		}
		wp_die();
	}
}

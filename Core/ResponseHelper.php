<?php
/**
 * ResponseHelper
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ResponseHelper
 *
 * Centralizes AJAX response patterns and error handling
 * Eliminates redundancy across different AJAX methods
 *
 * @package EXT_SIA
 * @subpackage Core
 * @since 1.0.0
 */
class ResponseHelper {

	/**
	 * Send standardized success response
	 *
	 * @param string               $message Success message.
	 * @param array<string, mixed> $data Additional data to include.
	 * @return void (calls wp_send_json_success and exits)
	 */
	public static function sendSuccess( $message, $data = array() ) {
		$response = array_merge( array( 'message' => $message ), $data );
		wp_send_json_success( $response );
	}

	/**
	 * Send standardized error response
	 *
	 * @param string               $message Error message.
	 * @param array<string, mixed> $data Additional data to include.
	 * @return void (calls wp_send_json_error and exits)
	 */
	public static function sendError( $message, $data = array() ) {
		$response = array_merge( array( 'message' => $message ), $data );
		wp_send_json_error( $response );
	}

	/**
	 * Check user capabilities with standardized error response
	 *
	 * @param string|array<string, mixed> $capability Capability to check.
	 * @param string                      $action_name Action name for error message.
	 * @return bool True if user has capability, sends error and exits if not
	 */
	public static function checkCapability( $capability, $action_name = 'perform this action' ) {
		if ( ! current_user_can( $capability ) ) {
			self::sendError(
				sprintf(
				/* translators: %s: action name */
					__( 'You do not have sufficient permissions to %s.', 'stock-audit-for-woocommerce' ),
					$action_name
				)
			);
		}
		return true;
	}

	/**
	 * Validate required parameter with standardized error response
	 *
	 * @param mixed  $value Parameter value.
	 * @param string $param_name Parameter name for error message.
	 * @return bool True if valid, sends error and exits if not
	 */
	public static function validateRequired( $value, $param_name ) {
		if ( empty( $value ) ) {
			self::sendError(
				sprintf(
				/* translators: %s: parameter name */
					__( 'Invalid %s.', 'stock-audit-for-woocommerce' ),
					$param_name
				)
			);
		}
		return true;
	}

	/**
	 * Validate nonce with standardized error response
	 *
	 * @param string $nonceKey Request key that holds the nonce.
	 * @param string $action   Nonce action.
	 * @return bool True if valid, sends error and exits if not
	 */
	public static function validateNonce( $nonceKey, $action ) {
		$nonce = isset( $_REQUEST[ $nonceKey ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $nonceKey ] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, $action ) ) { // nosemgrep -- path or nonce checked by this class.
			self::sendError( __( 'Security check failed. Please refresh the page and try again.', 'stock-audit-for-woocommerce' ) );
		}
		return true;
	}
}

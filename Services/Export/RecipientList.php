<?php
/**
 * Email recipients from addresses and roles
 *
 * @package EXT_SIA\Services\Export
 */

namespace EXT_SIA\Services\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class RecipientList
 *
 * Turns a list of email addresses and user roles into unique, valid
 * addresses (scheduled reports, SPEC 7.9 "emailed to chosen people or
 * roles"). Roles are read when the report is sent, so new staff in a role
 * get it without editing the schedule.
 *
 * @package EXT_SIA
 * @subpackage Services\Export
 * @since 1.0.0
 */
class RecipientList {

	/**
	 * Cleans stored recipients.
	 *
	 * @param mixed $input emails (list or text), roles (list).
	 * @return array<string, mixed> emails, roles.
	 */
	public static function clean( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$emails = isset( $input['emails'] ) ? $input['emails'] : array();
		if ( is_string( $emails ) ) {
			$emails = preg_split( '/[\s,;]+/', $emails );
		}
		$emails = array_values( array_unique( array_filter( array_map( 'sanitize_email', (array) $emails ), 'is_email' ) ) );
		$roles  = array_values( array_intersect( array_map( 'sanitize_key', isset( $input['roles'] ) ? (array) $input['roles'] : array() ), array_keys( wp_roles()->roles ) ) );
		return array(
			'emails' => $emails,
			'roles'  => $roles,
		);
	}

	/**
	 * Addresses to send to now.
	 *
	 * @param array<string, mixed> $recipients emails, roles.
	 * @return string[]
	 */
	public static function emails( array $recipients ) {
		$recipients = self::clean( $recipients );
		$out        = $recipients['emails'];
		if ( $recipients['roles'] ) {
			foreach ( get_users(
				array(
					'role__in' => $recipients['roles'],
					'fields'   => array( 'user_email' ),
					'number'   => 200,
				)
			) as $user ) {
				if ( is_email( $user->user_email ) ) {
					$out[] = $user->user_email;
				}
			}
		}
		return array_values( array_unique( array_map( 'strtolower', $out ) ) );
	}
}

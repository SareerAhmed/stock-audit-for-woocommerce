<?php
/**
 * Slack alerts
 *
 * @package EXT_SIA\Services\Alerts
 */

namespace EXT_SIA\Services\Alerts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SlackChannel
 *
 * Posts alerts to the Slack incoming-webhook URL the merchant entered,
 * with wp_safe_remote_post() (no other address is ever called).
 *
 * @package EXT_SIA
 * @subpackage Services\Alerts
 * @since 1.0.0
 */
class SlackChannel {

	/**
	 * Sends.
	 *
	 * @param string               $url    Merchant's Slack webhook URL.
	 * @param array<string, mixed> $alerts Alerts (AlertDispatcher::payload()).
	 * @param bool                 $digest Digest wording.
	 * @return bool
	 */
	public static function send( $url, array $alerts, $digest ) {
		$lines = array(
			'*' . ( $digest
				/* translators: 1: number of alerts, 2: site name */
				? sprintf( _n( '%1$d stock alert on %2$s', '%1$d stock alerts on %2$s', count( $alerts ), 'stock-audit-for-woocommerce' ), count( $alerts ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) )
				/* translators: %s: site name */
				: sprintf( __( 'Stock alert on %s', 'stock-audit-for-woocommerce' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) ) . '*',
		);
		foreach ( array_slice( $alerts, 0, 30 ) as $alert ) {
			$lines[] = '• *' . self::escape( $alert['title'] ) . '*' . ( $alert['product'] ? ' — ' . self::escape( $alert['product'] ) : '' ) . "\n" . self::escape( $alert['text'] ) . ' <' . $alert['review_url'] . '|' . __( 'Review', 'stock-audit-for-woocommerce' ) . '>';
		}
		if ( count( $alerts ) > 30 ) {
			/* translators: %d: number of alerts not listed */
			$lines[] = sprintf( __( '…and %d more.', 'stock-audit-for-woocommerce' ), count( $alerts ) - 30 );
		}
		$response = wp_safe_remote_post(
			esc_url_raw( $url ),
			array(
				'timeout' => 10,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'text' => implode( "\n", $lines ) ) ),
			)
		);
		return ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response );
	}

	/**
	 * Escapes Slack control characters.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function escape( $text ) {
		return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), (string) $text );
	}
}

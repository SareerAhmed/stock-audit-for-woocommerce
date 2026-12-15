<?php
/**
 * Webhook alerts
 *
 * @package EXT_SIA\Services\Alerts
 */

namespace EXT_SIA\Services\Alerts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class WebhookChannel
 *
 * Posts alerts as JSON to the URL the merchant entered, signed with
 * HMAC-SHA256 of the body in the `X-EXT-SIA-Signature: sha256=…` header. The
 * key is generated once per site and shown on the Anomalies page to
 * people who manage settings.
 *
 * @package EXT_SIA
 * @subpackage Services\Alerts
 * @since 1.0.0
 */
class WebhookChannel {

	/**
	 * Option holding the signing key.
	 */
	const SECRET = 'ext_sia_webhook_secret';

	/**
	 * Signing key (made on first use).
	 *
	 * @return string
	 */
	public static function secret() {
		$secret = (string) get_option( self::SECRET, '' );
		if ( '' === $secret ) {
			$secret = wp_generate_password( 40, false );
			update_option( self::SECRET, $secret, false );
		}
		return $secret;
	}

	/**
	 * Body to send.
	 *
	 * @param array<string, mixed> $alerts Alerts.
	 * @param bool                 $digest Digest.
	 * @return string JSON.
	 */
	public static function body( array $alerts, $digest ) {
		return (string) wp_json_encode(
			array(
				'event'  => $digest ? 'ext_sia.alerts.digest' : 'ext_sia.alerts',
				'site'   => home_url( '/' ),
				'sent'   => gmdate( 'c' ),
				'alerts' => array_values( $alerts ),
			)
		);
	}

	/**
	 * Sends.
	 *
	 * @param string               $url    Merchant's URL.
	 * @param array<string, mixed> $alerts Alerts.
	 * @param bool                 $digest Digest.
	 * @return bool
	 */
	public static function send( $url, array $alerts, $digest ) {
		$body     = self::body( $alerts, $digest );
		$response = wp_safe_remote_post(
			esc_url_raw( $url ),
			array(
				'timeout' => 10,
				'headers' => array(
					'Content-Type'        => 'application/json',
					'X-EXT-SIA-Signature' => 'sha256=' . hash_hmac( 'sha256', $body, self::secret() ),
				),
				'body'    => $body,
			)
		);
		$code     = (int) wp_remote_retrieve_response_code( $response );
		return ! is_wp_error( $response ) && $code >= 200 && $code < 300;
	}
}

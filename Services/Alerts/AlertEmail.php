<?php
/**
 * Email: stock alerts
 *
 * @package EXT_SIA\Services\Alerts
 */

namespace EXT_SIA\Services\Alerts;

use EXT_SIA\Services\SettingsReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AlertEmail
 *
 * Stock alerts by email (SPEC 7.8), at once or as a digest. A WooCommerce
 * email (BUILD-PLAN N8), so it can be turned off or edited under
 * WooCommerce → Settings → Emails. Recipients: "Alert email recipients" in
 * the Alerts settings, else the site admin email.
 *
 * @package EXT_SIA
 * @subpackage Services\Alerts
 * @since 1.0.0
 */
class AlertEmail extends \WC_Email {

	/**
	 * Alerts being sent.
	 *
	 * @var array<string, mixed>
	 */
	public $alerts = array();

	/**
	 * Digest wording.
	 *
	 * @var bool
	 */
	public $digest = false;

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = 'ext_sia_stock_alert';
		$this->title          = __( 'Stock alert', 'stock-audit-for-woocommerce' );
		$this->description    = __( 'Sent when stock changes look wrong: negative stock, double reductions, overwritten sales, unknown or direct database changes, large, repeated or out-of-hours adjustments, and count variances.', 'stock-audit-for-woocommerce' );
		$this->template_base  = EXT_SIA_PLUGIN_DIR . 'view/adminhtml/templates/';
		$this->template_html  = 'emails/alert.php';
		$this->template_plain = 'emails/plain/alert.php';
		$this->placeholders   = array( '{alert_count}' => '' );
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}] Stock alerts: {alert_count}', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'Stock changes to look at', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Recipients from the Alerts settings, else the admin email.
	 *
	 * @return string Comma-separated.
	 */
	public static function recipients() {
		$raw  = (string) SettingsReader::value( 'alerts', 'alert_emails', '' );
		$list = array_filter( array_map( 'sanitize_email', preg_split( '/[\s,;]+/', $raw ) ), 'is_email' );
		return $list ? implode( ',', array_unique( $list ) ) : (string) get_option( 'admin_email' );
	}

	/**
	 * Sends.
	 *
	 * @param array<string, mixed> $alerts Alerts (AlertDispatcher::payload()).
	 * @param bool                 $digest Digest.
	 * @return bool
	 */
	public function trigger( array $alerts, $digest = false ) {
		if ( ! $alerts || ! $this->is_enabled() ) {
			return false;
		}
		$this->setup_locale();
		$this->alerts                        = $alerts;
		$this->digest                        = (bool) $digest;
		$this->recipient                     = self::recipients();
		$this->placeholders['{alert_count}'] = (string) count( $alerts );
		$sent                                = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();
		return $sent;
	}

	/**
	 * HTML body.
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html( $this->template_html, $this->templateArgs( false ), '', $this->template_base );
	}

	/**
	 * Plain body.
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html( $this->template_plain, $this->templateArgs( true ), '', $this->template_base );
	}

	/**
	 * Template variables.
	 *
	 * @param bool $plain Plain text.
	 * @return array<string, mixed>
	 */
	private function templateArgs( $plain ) {
		return array(
			'email_heading'      => $this->get_heading(),
			'additional_content' => $this->get_additional_content(),
			'alerts'             => $this->alerts,
			'digest'             => $this->digest,
			'list_url'           => admin_url( 'admin.php?page=ext-sia-anomalies' ),
			'sent_to_admin'      => true,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}
}

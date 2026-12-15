<?php
/**
 * Email: a stock count is open for you
 *
 * @package EXT_SIA\Services\Counts
 */

namespace EXT_SIA\Services\Counts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CountOpenedEmail
 *
 * Sent to each assigned counter when a count opens (scheduled or by hand),
 * SPEC 7.3 "Scheduled counts that open on a set day and notify the
 * assigned staff". A WooCommerce email (BUILD-PLAN N8), so it can be
 * turned off or edited under WooCommerce → Settings → Emails.
 *
 * @package EXT_SIA\Services\Counts
 * @since 1.0.0
 */
class CountOpenedEmail extends \WC_Email {

	/**
	 * Count being sent.
	 *
	 * @var object|null
	 */
	public $count = null;

	/**
	 * Lines assigned to the recipient.
	 *
	 * @var int
	 */
	public $lines = 0;

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = 'ext_sia_count_opened';
		$this->customer_email = true;
		$this->title          = __( 'Stock count opened', 'stock-audit-for-woocommerce' );
		$this->description    = __( 'Sent to the staff assigned to a stock count when it opens.', 'stock-audit-for-woocommerce' );
		$this->template_base  = EXT_SIA_PLUGIN_DIR . 'view/adminhtml/templates/';
		$this->template_html  = 'emails/count-opened.php';
		$this->template_plain = 'emails/plain/count-opened.php';
		$this->placeholders   = array(
			'{count_title}' => '',
			'{count_id}'    => '',
		);
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}] Stock count open: {count_title}', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( 'A stock count is ready for you', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Sends the email to one counter.
	 *
	 * @param object $count   Count.
	 * @param int    $user_id Counter.
	 * @param int    $lines   Lines assigned to them (0 = whole count).
	 * @return bool
	 */
	public function trigger( $count, $user_id, $lines = 0 ) {
		$this->setup_locale();
		$user = get_userdata( (int) $user_id );
		$sent = false;
		if ( $user && $user->user_email && $this->is_enabled() ) {
			$this->count                         = $count;
			$this->lines                         = (int) $lines;
			$this->recipient                     = $user->user_email;
			$this->placeholders['{count_title}'] = $count->title;
			$this->placeholders['{count_id}']    = (string) $count->id;
			$sent                                = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}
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
			'count'              => $this->count,
			'lines'              => $this->lines,
			'screen_url'         => admin_url( 'admin.php?page=' . \EXT_SIA\Controllers\CountScreenController::SLUG . '&count=' . (int) $this->count->id ),
			'sent_to_admin'      => false,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}
}

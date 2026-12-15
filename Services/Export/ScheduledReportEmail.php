<?php
/**
 * Email: a scheduled report
 *
 * @package EXT_SIA\Services\Export
 */

namespace EXT_SIA\Services\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ScheduledReportEmail
 *
 * Sends a scheduled report as an attachment (or a link when the file is
 * too large). A WooCommerce email (BUILD-PLAN N8), so it can be turned off
 * or edited under WooCommerce → Settings → Emails.
 *
 * @package EXT_SIA
 * @subpackage Services\Export
 * @since 1.0.0
 */
class ScheduledReportEmail extends \WC_Email {

	/**
	 * Schedule being sent.
	 *
	 * @var object|null
	 */
	public $schedule = null;

	/**
	 * Period covered (from, to, date).
	 *
	 * @var array<string, mixed>
	 */
	public $range = array();

	/**
	 * File to attach.
	 *
	 * @var string
	 */
	public $file = '';

	/**
	 * Download link when not attached.
	 *
	 * @var string
	 */
	public $link = '';

	/**
	 * Rows in the file.
	 *
	 * @var int
	 */
	public $rows = 0;

	/**
	 * Sets up the email.
	 */
	public function __construct() {
		$this->id             = 'ext_sia_scheduled_report';
		$this->title          = __( 'Scheduled stock report', 'stock-audit-for-woocommerce' );
		$this->description    = __( 'Stock reports sent on a schedule set under Stock Audit Tools.', 'stock-audit-for-woocommerce' );
		$this->template_base  = EXT_SIA_PLUGIN_DIR . 'view/adminhtml/templates/';
		$this->template_html  = 'emails/scheduled-report.php';
		$this->template_plain = 'emails/plain/scheduled-report.php';
		$this->placeholders   = array(
			'{report}' => '',
			'{period}' => '',
		);
		parent::__construct();
	}

	/**
	 * Default subject.
	 *
	 * @return string
	 */
	public function get_default_subject() {
		return __( '[{site_title}] {report}: {period}', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Default heading.
	 *
	 * @return string
	 */
	public function get_default_heading() {
		return __( '{report}', 'stock-audit-for-woocommerce' );
	}

	/**
	 * Report names.
	 *
	 * @return array<string, mixed> report => name.
	 */
	public static function reportNames() {
		return array(
			'ledger'        => __( 'Stock ledger', 'stock-audit-for-woocommerce' ),
			'period'        => __( 'Stock period report', 'stock-audit-for-woocommerce' ),
			'variance'      => __( 'Count variance', 'stock-audit-for-woocommerce' ),
			'shrinkage'     => __( 'Shrinkage', 'stock-audit-for-woocommerce' ),
			'valuation'     => __( 'Stock valuation', 'stock-audit-for-woocommerce' ),
			'price_history' => __( 'Price and cost history', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * Sends.
	 *
	 * @param object               $schedule Schedule.
	 * @param string[]             $emails   Recipients.
	 * @param array<string, mixed> $range    from, to, date.
	 * @param string               $file     File to attach ('' = none).
	 * @param string               $link     Link when not attached.
	 * @param int                  $rows     Rows.
	 * @return bool
	 */
	public function trigger( $schedule, array $emails, array $range, $file, $link, $rows ) {
		if ( ! $emails || ! $this->is_enabled() ) {
			return false;
		}
		$this->setup_locale();
		$names                          = self::reportNames();
		$this->schedule                 = $schedule;
		$this->range                    = $range;
		$this->file                     = (string) $file;
		$this->link                     = (string) $link;
		$this->rows                     = (int) $rows;
		$this->recipient                = implode( ',', $emails );
		$this->placeholders['{report}'] = isset( $names[ $schedule->report ] ) ? $names[ $schedule->report ] : $schedule->report;
		$this->placeholders['{period}'] = 'valuation' === $schedule->report ? $range['date'] : ( $range['from'] === $range['to'] ? $range['from'] : $range['from'] . ' – ' . $range['to'] );
		$sent                           = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		$this->restore_locale();
		return $sent;
	}

	/**
	 * The report file.
	 *
	 * @return array<string, mixed>
	 */
	public function get_attachments() {
		$files = '' !== $this->file && file_exists( $this->file ) ? array( $this->file ) : array();
		return apply_filters( 'woocommerce_email_attachments', $files, $this->id, $this->schedule, $this ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.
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
			'report'             => $this->placeholders['{report}'],
			'period'             => $this->placeholders['{period}'],
			'rows'               => $this->rows,
			'link'               => $this->link,
			'format'             => $this->schedule ? strtoupper( $this->schedule->format ) : '',
			'sent_to_admin'      => true,
			'plain_text'         => $plain,
			'email'              => $this,
		);
	}
}

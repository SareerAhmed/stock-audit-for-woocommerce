<?php
/**
 * Alert sending
 *
 * @package EXT_SIA\Services\Alerts
 */

namespace EXT_SIA\Services\Alerts;

use EXT_SIA\Core\Scheduler;
use EXT_SIA\Services\Anomalies\AnomalyEngine;
use EXT_SIA\Services\Anomalies\AnomalyRecorder;
use EXT_SIA\Services\Ledger\Labels;
use EXT_SIA\Services\Reports\ProductInfo;
use EXT_SIA\Services\SettingsReader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class AlertDispatcher
 *
 * Sends new flags by email, Slack and webhook (SPEC 7.8): at once (in the
 * background, a few seconds after the flag, so a checkout never waits on
 * it) or as a daily or weekly digest, per "Send alerts" in the Alerts
 * settings. Each flag is sent once (`alerted_at`). Slack and webhook calls
 * go only to the URLs the merchant entered; nothing else is called.
 *
 * @package EXT_SIA
 * @subpackage Services\Alerts
 * @since 1.0.0
 */
class AlertDispatcher {

	/**
	 * Action Scheduler hooks.
	 */
	const HOOK_SEND   = 'ext_sia_alerts_send';
	const HOOK_DIGEST = 'ext_sia_alerts_digest';

	/**
	 * Option holding the frequency the digest was scheduled with.
	 */
	const OPTION = 'ext_sia_alert_frequency';

	/**
	 * Registers hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'ext_sia_anomaly_flagged', array( __CLASS__, 'onFlag' ) );
		add_action( self::HOOK_SEND, array( __CLASS__, 'send' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( self::HOOK_DIGEST, array( __CLASS__, 'digest' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		add_action( 'admin_init', array( __CLASS__, 'maybeSchedule' ) );
		add_action( 'action_scheduler_init', array( __CLASS__, 'maybeSchedule' ) );
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'emailClasses' ) );
	}

	/**
	 * Adds the alert email to WooCommerce.
	 *
	 * @param string[] $emails Email classes.
	 * @return array<string, mixed>
	 */
	public static function emailClasses( $emails ) {
		$emails['EXT_SIA_Stock_Alert'] = new AlertEmail();
		return $emails;
	}

	/**
	 * Current frequency.
	 *
	 * @return string immediate, daily or weekly.
	 */
	public static function frequency() {
		$value = (string) SettingsReader::value( 'alerts', 'alert_frequency', 'immediate' );
		return in_array( $value, array( 'immediate', 'daily', 'weekly' ), true ) ? $value : 'immediate';
	}

	/**
	 * A flag was recorded: send soon when alerts go out at once.
	 *
	 * @return void
	 */
	public static function onFlag() {
		if ( 'immediate' !== self::frequency() ) {
			return;
		}
		if ( Scheduler::available() ) {
			Scheduler::enqueue( self::HOOK_SEND );
		} else {
			add_action( 'shutdown', array( __CLASS__, 'send' ) ); // @phpstan-ignore return.void (The return value is for WP-CLI, REST and tests; WordPress ignores what an action callback returns.)
		}
	}

	/**
	 * Keeps the digest action in step with the setting: daily or weekly at
	 * 08:00 store time.
	 *
	 * @return void
	 */
	public static function maybeSchedule() {
		if ( ! Scheduler::available() ) {
			return;
		}
		$frequency = self::frequency();
		if ( get_option( self::OPTION ) === $frequency && ( 'immediate' === $frequency || Scheduler::has( self::HOOK_DIGEST ) ) ) {
			return;
		}
		Scheduler::cancel( self::HOOK_DIGEST );
		if ( 'immediate' !== $frequency ) {
			$next = new \DateTimeImmutable( 'today 08:00', wp_timezone() );
			if ( $next->getTimestamp() <= time() ) {
				$next = $next->modify( '+1 day' );
			}
			if ( 'weekly' === $frequency ) {
				$start = (int) get_option( 'start_of_week', 1 );
				while ( (int) $next->format( 'w' ) !== $start ) {
					$next = $next->modify( '+1 day' );
				}
			}
			Scheduler::recurring( $next->getTimestamp(), 'weekly' === $frequency ? WEEK_IN_SECONDS : DAY_IN_SECONDS, self::HOOK_DIGEST );
		}
		update_option( self::OPTION, $frequency, false );
	}

	/**
	 * Sends unsent flags at once.
	 *
	 * @return int Flags sent.
	 */
	public static function send() {
		return self::dispatch( false );
	}

	/**
	 * Sends the digest.
	 *
	 * @return int Flags sent.
	 */
	public static function digest() {
		return self::dispatch( true );
	}

	/**
	 * Sends unsent flags through every configured channel and marks them.
	 *
	 * @param bool $digest Digest wording.
	 * @return int Flags sent.
	 */
	public static function dispatch( $digest ) {
		$rows = AnomalyRecorder::unsent( 200 );
		if ( ! $rows ) {
			return 0;
		}
		$alerts = array_map( array( __CLASS__, 'payload' ), $rows );

		$email = function_exists( 'WC' ) && WC()->mailer() ? WC()->mailer()->get_emails() : array();
		if ( isset( $email['EXT_SIA_Stock_Alert'] ) && $email['EXT_SIA_Stock_Alert'] instanceof AlertEmail ) {
			$email['EXT_SIA_Stock_Alert']->trigger( $alerts, $digest );
		}
		$slack = (string) SettingsReader::value( 'alerts', 'slack_webhook_url', '' );
		if ( '' !== $slack ) {
			SlackChannel::send( $slack, $alerts, $digest );
		}
		$hook = (string) SettingsReader::value( 'alerts', 'webhook_url', '' );
		if ( '' !== $hook ) {
			WebhookChannel::send( $hook, $alerts, $digest );
		}

		AnomalyRecorder::markSent( wp_list_pluck( $rows, 'id' ) );
		return count( $rows );
	}

	/**
	 * A flag as data for the channels.
	 *
	 * @param object $row Flag.
	 * @return array<string, mixed>
	 */
	public static function payload( $row ) {
		$ids = AnomalyRecorder::ledgerIds( $row );
		return array(
			'id'         => (int) $row->id,
			'rule'       => (string) $row->rule,
			'title'      => AnomalyEngine::label( $row->rule ),
			'text'       => AnomalyEngine::describe( $row ),
			'severity'   => (string) $row->severity,
			'product_id' => $row->product_id ? (int) $row->product_id : null,
			'product'    => $row->product_id ? ProductInfo::details( (int) $row->product_id )['name'] : '',
			'ledger_ids' => $ids,
			'ledger_url' => Labels::ledgerUrl( array( 'line' => $ids ) ),
			'review_url' => admin_url( 'admin.php?page=ext-sia-anomalies&flag=' . (int) $row->id ),
			'created_at' => mysql_to_rfc3339( $row->created_at ),
		);
	}
}

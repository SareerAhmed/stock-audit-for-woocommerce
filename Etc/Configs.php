<?php
/**
 * Settings definitions
 *
 * @package EXT_SIA\Etc
 */

namespace EXT_SIA\Etc;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use EXT_SIA\Utils\SettingsHelper;

/**
 * Default configuration settings (SPEC 7.11).
 *
 * Each field: value (default), label, description, type, plus type options.
 * Reason codes live in their own table (ext_sia_reasons), not here.
 *
 * @package EXT_SIA
 * @since 1.0.0
 */
class Configs implements \EXT_SIA\Core\Woo\IWooConfigs {

	/**
	 * Option that stores every settings section.
	 */
	const EXT_SETTINGS_KEY = 'ext_sia_settings';

	/**
	 * Section labels, in display order.
	 *
	 * @return array<string, mixed>
	 */
	public static function getSectionLabels() {
		return array(
			'reasons_and_approvals' => __( 'Reasons and approvals', 'stock-audit-for-woocommerce' ),
			'counts'                => __( 'Counts', 'stock-audit-for-woocommerce' ),
			'alerts'                => __( 'Alerts', 'stock-audit-for-woocommerce' ),
			'background_checks'     => __( 'Background checks', 'stock-audit-for-woocommerce' ),
			'history_rebuild'       => __( 'Past history', 'stock-audit-for-woocommerce' ),
			'retention'             => __( 'Retention', 'stock-audit-for-woocommerce' ),
			'uninstall'             => __( 'Uninstall', 'stock-audit-for-woocommerce' ),
		);
	}

	/**
	 * Every settings section and field definition.
	 *
	 * @return array<string, mixed>
	 */
	public static function getDefaults() {
		return array(

			'reasons_and_approvals' => array(
				'reason_required_roles'    => array(
					'value'       => array( 'administrator', 'shop_manager' ),
					'label'       => __( 'Reason required for', 'stock-audit-for-woocommerce' ),
					'description' => __( 'Users with these roles must pick a reason when they change stock by hand. Other users may add one.', 'stock-audit-for-woocommerce' ),
					'type'        => 'multi-select',
					'options'     => SettingsHelper::getRoles(),
				),
				'approval_qty_threshold'   => array(
					'value'       => 0,
					'label'       => __( 'Approval above quantity', 'stock-audit-for-woocommerce' ),
					'description' => __( 'Adjustments that change more units than this wait for approval. Users who may approve (administrators and shop managers by default) apply their own adjustments at once. 0 turns this off.', 'stock-audit-for-woocommerce' ),
					'type'        => 'number',
					'min'         => 0,
					'step'        => 'any',
				),
				'approval_value_threshold' => array(
					'value'       => 0,
					'label'       => __( 'Approval above value', 'stock-audit-for-woocommerce' ),
					'description' => __( 'Adjustments worth more than this at cost wait for approval. Users who may approve (administrators and shop managers by default) apply their own adjustments at once. 0 turns this off.', 'stock-audit-for-woocommerce' ),
					'type'        => 'number',
					'min'         => 0,
					'step'        => 'any',
				),
			),

			'counts'                => array(
				'recount_enabled'        => array(
					'value'       => true,
					'label'       => __( 'Ask for recounts', 'stock-audit-for-woocommerce' ),
					'description' => __( 'Request a recount when a counted line differs from the expected quantity by more than the tolerance.', 'stock-audit-for-woocommerce' ),
					'type'        => 'checkbox',
				),
				'recount_tolerance'      => array(
					'value' => 0,
					'label' => __( 'Recount tolerance (units)', 'stock-audit-for-woocommerce' ),
					'type'  => 'number',
					'min'   => 0,
					'step'  => 'any',
				),
				'recount_second_counter' => array(
					'value'       => false,
					'label'       => __( 'Recount by a second counter', 'stock-audit-for-woocommerce' ),
					'description' => __( 'The recount must be done by a different staff member.', 'stock-audit-for-woocommerce' ),
					'type'        => 'checkbox',
				),
				'variance_alert_value'   => array(
					'value'       => 0,
					'label'       => __( 'Variance alert above value', 'stock-audit-for-woocommerce' ),
					'description' => __( 'Send an alert when a count differs by more than this value at cost. 0 turns this off.', 'stock-audit-for-woocommerce' ),
					'type'        => 'number',
					'min'         => 0,
					'step'        => 'any',
				),
			),

			'alerts'                => array(
				'large_adjustment_qty'   => array(
					'value'       => 0,
					'label'       => __( 'Flag adjustments above quantity', 'stock-audit-for-woocommerce' ),
					'description' => __( '0 turns this check off.', 'stock-audit-for-woocommerce' ),
					'type'        => 'number',
					'min'         => 0,
					'step'        => 'any',
				),
				'large_adjustment_value' => array(
					'value'       => 0,
					'label'       => __( 'Flag adjustments above value', 'stock-audit-for-woocommerce' ),
					'description' => __( '0 turns this check off.', 'stock-audit-for-woocommerce' ),
					'type'        => 'number',
					'min'         => 0,
					'step'        => 'any',
				),
				'business_days'          => array(
					'value'   => array( '1', '2', '3', '4', '5' ),
					'label'   => __( 'Business days', 'stock-audit-for-woocommerce' ),
					'type'    => 'multi-select',
					'options' => SettingsHelper::getWeekdays(),
				),
				'business_hours_from'    => array(
					'value'       => '09:00',
					'label'       => __( 'Business hours from', 'stock-audit-for-woocommerce' ),
					'description' => __( 'Store time, 24-hour format (HH:MM). Changes outside business hours are flagged.', 'stock-audit-for-woocommerce' ),
					'type'        => 'text',
					'validate'    => 'time',
				),
				'business_hours_to'      => array(
					'value'    => '18:00',
					'label'    => __( 'Business hours to', 'stock-audit-for-woocommerce' ),
					'type'     => 'text',
					'validate' => 'time',
				),
				'repeated_adjust_count'  => array(
					'value'       => 3,
					'label'       => __( 'Repeated adjustments: count', 'stock-audit-for-woocommerce' ),
					'description' => __( 'Flag when one user adjusts the same product this many times within the window.', 'stock-audit-for-woocommerce' ),
					'type'        => 'number',
					'min'         => 2,
				),
				'repeated_adjust_hours'  => array(
					'value' => 24,
					'label' => __( 'Repeated adjustments: window (hours)', 'stock-audit-for-woocommerce' ),
					'type'  => 'number',
					'min'   => 1,
				),
				'alert_frequency'        => array(
					'value'   => 'immediate',
					'label'   => __( 'Send alerts', 'stock-audit-for-woocommerce' ),
					'type'    => 'select',
					'options' => array(
						'immediate' => __( 'At once', 'stock-audit-for-woocommerce' ),
						'daily'     => __( 'Daily digest', 'stock-audit-for-woocommerce' ),
						'weekly'    => __( 'Weekly digest', 'stock-audit-for-woocommerce' ),
					),
				),
				'alert_emails'           => array(
					'value'       => '',
					'label'       => __( 'Alert email recipients', 'stock-audit-for-woocommerce' ),
					'description' => __( 'One address per line. Empty sends to the site admin email.', 'stock-audit-for-woocommerce' ),
					'type'        => 'textarea',
					'validate'    => 'emails',
				),
				'slack_webhook_url'      => array(
					'value'       => '',
					'label'       => __( 'Slack webhook URL', 'stock-audit-for-woocommerce' ),
					'description' => __( 'Optional. Alerts are posted only to the URL you enter.', 'stock-audit-for-woocommerce' ),
					'type'        => 'url',
				),
				'webhook_url'            => array(
					'value'       => '',
					'label'       => __( 'Webhook URL', 'stock-audit-for-woocommerce' ),
					'description' => __( 'Optional. Alerts are sent as JSON only to the URL you enter.', 'stock-audit-for-woocommerce' ),
					'type'        => 'url',
				),
			),

			'background_checks'     => array(
				'db_check_interval' => array(
					'value'       => 'daily',
					'label'       => __( 'Direct database check', 'stock-audit-for-woocommerce' ),
					'description' => __( 'How often to compare live stock with the ledger to find changes made directly in the database.', 'stock-audit-for-woocommerce' ),
					'type'        => 'select',
					'options'     => array(
						'off'        => __( 'Off', 'stock-audit-for-woocommerce' ),
						'hourly'     => __( 'Hourly', 'stock-audit-for-woocommerce' ),
						'twicedaily' => __( 'Twice a day', 'stock-audit-for-woocommerce' ),
						'daily'      => __( 'Daily', 'stock-audit-for-woocommerce' ),
					),
				),
			),

			'history_rebuild'       => array(
				'rebuild_enabled' => array(
					'value'       => true,
					'label'       => __( 'Rebuild past history', 'stock-audit-for-woocommerce' ),
					'description' => __( 'On activation, rebuild past sales and refunds from WooCommerce order notes in the background.', 'stock-audit-for-woocommerce' ),
					'type'        => 'checkbox',
				),
				'rebuild_months'  => array(
					'value' => 12,
					'label' => __( 'Months to rebuild', 'stock-audit-for-woocommerce' ),
					'type'  => 'number',
					'min'   => 1,
					'max'   => 120,
				),
			),

			'retention'             => array(
				'retention_mode'   => array(
					'value'   => 'forever',
					'label'   => __( 'Keep history', 'stock-audit-for-woocommerce' ),
					'type'    => 'select',
					'options' => array(
						'forever' => __( 'Forever', 'stock-audit-for-woocommerce' ),
						'limited' => __( 'For a set period', 'stock-audit-for-woocommerce' ),
					),
				),
				'retention_months' => array(
					'value'       => 24,
					'label'       => __( 'Keep detailed lines for (months)', 'stock-audit-for-woocommerce' ),
					'description' => __( 'Older lines are summarised into monthly totals so reports still work.', 'stock-audit-for-woocommerce' ),
					'type'        => 'number',
					'min'         => 12,
				),
			),

			'uninstall'             => array(
				'remove_data' => array(
					'value'       => false,
					'label'       => __( 'Remove all data on uninstall', 'stock-audit-for-woocommerce' ),
					'description' => __( 'When ticked, deleting the plugin also deletes the stock history, counts, settings and the Stock Counter role. Leave unticked to keep the history.', 'stock-audit-for-woocommerce' ),
					'type'        => 'checkbox',
				),
			),
		);
	}
}

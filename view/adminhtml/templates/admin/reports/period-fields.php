<?php
/**
 * Period preset and from / to dates of a report filter form.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data tab, filters, report.
 */

use EXT_SIA\Controllers\Admin\ReportsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_report  = (array) $data['report'];
$ext_sia_presets = (array) ( $ext_sia_report['presets'] ?? array() );
$ext_sia_from    = (string) ( $data['filters']['from'] ?? ( $ext_sia_report['from'] ?? '' ) );
$ext_sia_to      = (string) ( $data['filters']['to'] ?? ( $ext_sia_report['to'] ?? '' ) );
$ext_sia_current = 'custom';
foreach ( $ext_sia_presets as $ext_sia_key => $ext_sia_range ) {
	if ( ( $ext_sia_range['from'] ?? '' ) === ( $ext_sia_report['from'] ?? null ) && ( $ext_sia_range['to'] ?? '' ) === ( $ext_sia_report['to'] ?? null ) ) {
		$ext_sia_current = $ext_sia_key;
		break;
	}
}
?>
<p class="ext-sia-field">
	<label for="ext-sia-report-preset"><?php esc_html_e( 'Period', 'stock-audit-for-woocommerce' ); ?></label>
	<select id="ext-sia-report-preset" data-go>
		<?php foreach ( ReportsPage::presetLabels() as $ext_sia_key => $ext_sia_label ) : ?>
			<?php
			if ( empty( $ext_sia_presets[ $ext_sia_key ] ) ) {
				continue;
			}
			$ext_sia_url = ReportsPage::link(
				$data['tab'],
				array_merge(
					$data['filters'],
					array(
						'from' => $ext_sia_presets[ $ext_sia_key ]['from'],
						'to'   => $ext_sia_presets[ $ext_sia_key ]['to'],
					)
				)
			);
			?>
			<option value="<?php echo esc_url( $ext_sia_url ); ?>" <?php selected( $ext_sia_current, $ext_sia_key ); ?>><?php echo esc_html( $ext_sia_label ); ?></option>
		<?php endforeach; ?>
		<option value="" <?php selected( $ext_sia_current, 'custom' ); ?>><?php esc_html_e( 'Custom dates', 'stock-audit-for-woocommerce' ); ?></option>
	</select>
</p>
<p class="ext-sia-field">
	<label for="ext-sia-report-from"><?php esc_html_e( 'From', 'stock-audit-for-woocommerce' ); ?></label>
	<input type="date" id="ext-sia-report-from" name="from" value="<?php echo esc_attr( $ext_sia_from ); ?>">
</p>
<p class="ext-sia-field">
	<label for="ext-sia-report-to"><?php esc_html_e( 'to', 'stock-audit-for-woocommerce' ); ?></label>
	<input type="date" id="ext-sia-report-to" name="to" value="<?php echo esc_attr( $ext_sia_to ); ?>">
</p>

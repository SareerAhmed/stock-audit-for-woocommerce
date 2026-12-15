<?php
/**
 * Variance report for PDF (rendered by VarianceExport).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data store, printed, summary (rows: label, value, money), groups (title => rows), lines.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ext_sia_money = function ( $value ) {
	return null === $value ? '—' : wp_strip_all_tags( html_entity_decode( wc_price( $value ), ENT_QUOTES, 'UTF-8' ) );
};
$ext_sia_num   = function ( $value ) {
	return null === $value ? '—' : wc_format_decimal( $value, false, true );
};
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
	@page { margin: 14mm 12mm 16mm; }
	body { font-family: "DejaVu Sans", sans-serif; font-size: 8pt; color: #1e1e1e; }
	h1 { font-size: 14pt; margin: 0 0 1mm; }
	h2 { font-size: 10pt; margin: 5mm 0 1.5mm; }
	.meta { color: #50575e; margin-bottom: 4mm; }
	table { width: 100%; border-collapse: collapse; }
	th { text-align: left; color: #50575e; font-weight: normal; border-bottom: 0.3mm solid #8c8f94; padding: 1mm; }
	td { border-bottom: 0.2mm solid #dcdcde; padding: 1mm; }
	tr { page-break-inside: avoid; }
	.r { text-align: right; }
	.summary { width: 60%; }
	.summary td:first-child { width: 60%; }
	.down { color: #8a2424; }
	.total td { font-weight: bold; border-top: 0.3mm solid #1e1e1e; }
	.muted { color: #50575e; }
	.groups th:first-child, .groups td:first-child { width: 40%; }
</style>
</head>
<body>
	<h1><?php esc_html_e( 'Stock variance report', 'stock-audit-for-woocommerce' ); ?></h1>
	<div class="meta"><?php echo esc_html( $data['store'] . ' · ' . $data['printed'] ); ?></div>

	<table class="summary">
		<?php foreach ( $data['summary'] as $ext_sia_row ) : ?>
			<tr>
				<td><?php echo esc_html( $ext_sia_row[0] ); ?></td>
				<td class="r"><?php echo esc_html( $ext_sia_row[2] ? $ext_sia_money( $ext_sia_row[1] ) : $ext_sia_num( $ext_sia_row[1] ) ); ?></td>
			</tr>
		<?php endforeach; ?>
	</table>

	<?php foreach ( $data['groups'] as $ext_sia_title => $ext_sia_rows ) : ?>
		<?php
		if ( ! $ext_sia_rows ) {
			continue;
		}
		?>
		<h2><?php echo esc_html( $ext_sia_title ); ?></h2>
		<table class="groups">
			<tr>
				<th></th>
				<th class="r"><?php esc_html_e( 'Lines', 'stock-audit-for-woocommerce' ); ?></th>
				<th class="r"><?php esc_html_e( 'Accuracy %', 'stock-audit-for-woocommerce' ); ?></th>
				<th class="r"><?php esc_html_e( 'Units', 'stock-audit-for-woocommerce' ); ?></th>
				<th class="r"><?php esc_html_e( 'At cost', 'stock-audit-for-woocommerce' ); ?></th>
				<th class="r"><?php esc_html_e( 'At retail', 'stock-audit-for-woocommerce' ); ?></th>
			</tr>
			<?php foreach ( $ext_sia_rows as $ext_sia_group ) : ?>
				<tr>
					<td><?php echo esc_html( $ext_sia_group['label'] ); ?></td>
					<td class="r"><?php echo esc_html( $ext_sia_group['lines'] ); ?></td>
					<td class="r"><?php echo esc_html( $ext_sia_num( $ext_sia_group['accuracy'] ) ); ?></td>
					<td class="r"><?php echo esc_html( $ext_sia_num( $ext_sia_group['units'] ) ); ?></td>
					<td class="r"><?php echo esc_html( $ext_sia_money( $ext_sia_group['cost'] ) ); ?></td>
					<td class="r"><?php echo esc_html( $ext_sia_money( $ext_sia_group['retail'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
		</table>
	<?php endforeach; ?>

	<h2><?php esc_html_e( 'Lines', 'stock-audit-for-woocommerce' ); ?></h2>
	<table>
		<tr>
			<th><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
			<th><?php esc_html_e( 'Count', 'stock-audit-for-woocommerce' ); ?></th>
			<th><?php esc_html_e( 'Counted by', 'stock-audit-for-woocommerce' ); ?></th>
			<th><?php esc_html_e( 'Reason', 'stock-audit-for-woocommerce' ); ?></th>
			<th class="r"><?php esc_html_e( 'Expected', 'stock-audit-for-woocommerce' ); ?></th>
			<th class="r"><?php esc_html_e( 'Counted', 'stock-audit-for-woocommerce' ); ?></th>
			<th class="r"><?php esc_html_e( 'Difference', 'stock-audit-for-woocommerce' ); ?></th>
			<th class="r"><?php esc_html_e( 'At cost', 'stock-audit-for-woocommerce' ); ?></th>
			<th class="r"><?php esc_html_e( 'At retail', 'stock-audit-for-woocommerce' ); ?></th>
		</tr>
		<?php foreach ( $data['lines'] as $ext_sia_line ) : ?>
			<tr>
				<td><?php echo esc_html( $ext_sia_line['name'] ); ?>
				<?php
				if ( $ext_sia_line['sku'] ) :
					?>
					<span class="muted"><?php echo esc_html( $ext_sia_line['sku'] ); ?></span><?php endif; ?></td>
				<td><?php echo esc_html( $ext_sia_line['count_title'] ); ?> <span class="muted"><?php echo esc_html( $ext_sia_line['applied_at'] ? wp_date( get_option( 'date_format' ), strtotime( $ext_sia_line['applied_at'] ) ) : '' ); ?></span></td>
				<td><?php echo esc_html( $ext_sia_line['counter'] ); ?></td>
				<td><?php echo esc_html( $ext_sia_line['reason'] ); ?></td>
				<td class="r"><?php echo esc_html( $ext_sia_num( $ext_sia_line['expected'] ) ); ?></td>
				<td class="r"><?php echo esc_html( $ext_sia_num( $ext_sia_line['counted'] ) ); ?></td>
				<td class="r<?php echo $ext_sia_line['difference'] < 0 ? ' down' : ''; ?>"><?php echo esc_html( $ext_sia_num( $ext_sia_line['difference'] ) ); ?></td>
				<td class="r"><?php echo esc_html( $ext_sia_money( $ext_sia_line['diff_cost'] ) . ( $ext_sia_line['cost_gap'] ? ' *' : '' ) ); ?></td>
				<td class="r"><?php echo esc_html( $ext_sia_money( $ext_sia_line['diff_retail'] ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		<?php if ( ! $data['lines'] ) : ?>
			<tr><td colspan="9" class="muted"><?php esc_html_e( 'No counted lines match these filters.', 'stock-audit-for-woocommerce' ); ?></td></tr>
		<?php endif; ?>
	</table>
	<p class="muted"><?php esc_html_e( '* No cost on the product: valued at its selling price.', 'stock-audit-for-woocommerce' ); ?></p>
</body>
</html>

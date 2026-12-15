<?php
/**
 * A list as PDF: ledger or price history (rendered by ExportBuilder).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data title, subtitle, store, printed, headings, rows (cells), summary, note.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
	@page { margin: 14mm 12mm 16mm; }
	body { font-family: "DejaVu Sans", sans-serif; font-size: 7.5pt; color: #1e1e1e; }
	h1 { font-size: 14pt; margin: 0 0 1mm; }
	.meta { color: #50575e; margin-bottom: 4mm; }
	table { width: 100%; border-collapse: collapse; }
	th { text-align: left; color: #50575e; font-weight: normal; border-bottom: 0.3mm solid #8c8f94; padding: 1mm; }
	td { border-bottom: 0.2mm solid #dcdcde; padding: 1mm; vertical-align: top; }
	tr { page-break-inside: avoid; }
	.muted { color: #50575e; }
</style>
</head>
<body>
	<h1><?php echo esc_html( $data['title'] ); ?></h1>
	<div class="meta"><?php echo esc_html( $data['subtitle'] . ' · ' . $data['store'] . ' · ' . $data['printed'] ); ?></div>
	<?php if ( $data['summary'] ) : ?>
		<p><?php echo esc_html( $data['summary'] ); ?></p>
	<?php endif; ?>
	<table>
		<tr>
			<?php foreach ( $data['headings'] as $ext_sia_heading ) : ?>
				<th><?php echo esc_html( $ext_sia_heading ); ?></th>
			<?php endforeach; ?>
		</tr>
		<?php foreach ( $data['rows'] as $ext_sia_row ) : ?>
			<tr>
				<?php foreach ( $ext_sia_row as $ext_sia_cell ) : ?>
					<td><?php echo esc_html( is_float( $ext_sia_cell ) || is_int( $ext_sia_cell ) ? wc_format_decimal( $ext_sia_cell, false, true ) : (string) $ext_sia_cell ); ?></td>
				<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
		<?php if ( ! $data['rows'] ) : ?>
			<tr><td colspan="<?php echo esc_attr( count( $data['headings'] ) ); ?>" class="muted"><?php esc_html_e( 'Nothing matches these filters.', 'stock-audit-for-woocommerce' ); ?></td></tr>
		<?php endif; ?>
	</table>
	<?php if ( $data['note'] ) : ?>
		<p class="muted"><?php echo esc_html( $data['note'] ); ?></p>
	<?php endif; ?>
</body>
</html>

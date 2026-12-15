<?php
/**
 * Period report, stock valuation or shrinkage for PDF (rendered by StockReportExport).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data store, printed, table (see StockReportExport::periodTable()).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ext_sia_money = function ( $value ) {
	return null === $value || '' === $value ? '' : wp_strip_all_tags( html_entity_decode( wc_price( $value ), ENT_QUOTES, 'UTF-8' ) );
};
$ext_sia_num   = function ( $value ) {
	if ( null === $value || '' === $value ) {
		return '';
	}
	return is_numeric( $value ) ? wc_format_decimal( $value, false, true ) : (string) $value;
};
$ext_sia_table = $data['table'];

// A landscape page holds about 12 figures: leave out movement columns that are empty.
$ext_sia_columns = array();
foreach ( $ext_sia_table['columns'] as $ext_sia_column ) {
	$ext_sia_total = isset( $ext_sia_table['totals'][ $ext_sia_column[1] ] ) ? $ext_sia_table['totals'][ $ext_sia_column[1] ] : null;
	$ext_sia_keep  = in_array( $ext_sia_column[1], array( 'opening', 'closing', 'opening_value', 'closing_value', 'qty', 'value', 'retail', 'unit_cost', 'unit_price', 'lines', 'units', 'cost' ), true ) || ! empty( $ext_sia_total );
	if ( $ext_sia_keep && ! in_array( $ext_sia_column[1], array( 'cost_gaps' ), true ) ) {
		$ext_sia_columns[] = $ext_sia_column;
	}
}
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
	.summary td:first-child { width: 50%; }
	.total td { font-weight: bold; border-top: 0.3mm solid #1e1e1e; }
	.muted { color: #50575e; }
	.groups th:first-child, .groups td:first-child { width: 40%; }
</style>
</head>
<body>
	<h1><?php echo esc_html( $ext_sia_table['title'] ); ?></h1>
	<div class="meta"><?php echo esc_html( $ext_sia_table['subtitle'] . ' · ' . $data['store'] . ' · ' . $data['printed'] ); ?></div>

	<table class="summary">
		<tr>
			<?php foreach ( $ext_sia_table['summary']['head'] as $ext_sia_i => $ext_sia_head ) : ?>
				<th class="<?php echo $ext_sia_i ? 'r' : ''; ?>"><?php echo esc_html( $ext_sia_head ); ?></th>
			<?php endforeach; ?>
		</tr>
		<?php foreach ( $ext_sia_table['summary']['rows'] as $ext_sia_row ) : ?>
			<tr>
				<td><?php echo esc_html( $ext_sia_row[0] ); ?></td>
				<td class="r"><?php echo esc_html( null === $ext_sia_row[1] ? $ext_sia_money( $ext_sia_row[2] ) : $ext_sia_num( $ext_sia_row[1] ) ); ?></td>
				<?php if ( 3 === count( $ext_sia_table['summary']['head'] ) ) : ?>
					<td class="r"><?php echo esc_html( null === $ext_sia_row[1] ? '' : $ext_sia_money( $ext_sia_row[2] ) ); ?></td>
				<?php endif; ?>
			</tr>
		<?php endforeach; ?>
	</table>

	<?php foreach ( $ext_sia_table['groups']['rows'] as $ext_sia_title => $ext_sia_rows ) : ?>
		<?php
		if ( ! $ext_sia_rows ) {
			continue;
		}
		?>
		<h2><?php echo esc_html( $ext_sia_title ); ?></h2>
		<table class="groups">
			<tr>
				<?php foreach ( $ext_sia_table['groups']['head'] as $ext_sia_i => $ext_sia_head ) : ?>
					<th class="<?php echo $ext_sia_i ? 'r' : ''; ?>"><?php echo esc_html( $ext_sia_head ); ?></th>
				<?php endforeach; ?>
			</tr>
			<?php foreach ( $ext_sia_rows as $ext_sia_row ) : ?>
				<tr>
					<?php foreach ( $ext_sia_row as $ext_sia_i => $ext_sia_cell ) : ?>
						<td class="<?php echo $ext_sia_i ? 'r' : ''; ?>"><?php echo esc_html( 0 === $ext_sia_i ? $ext_sia_cell : ( in_array( $ext_sia_i, $ext_sia_table['groups']['money'], true ) ? $ext_sia_money( $ext_sia_cell ) : $ext_sia_num( $ext_sia_cell ) ) ); ?></td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</table>
	<?php endforeach; ?>

	<h2><?php esc_html_e( 'Products', 'stock-audit-for-woocommerce' ); ?></h2>
	<table>
		<tr>
			<th><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
			<?php foreach ( $ext_sia_columns as $ext_sia_column ) : ?>
				<th class="r"><?php echo esc_html( $ext_sia_column[0] ); ?></th>
			<?php endforeach; ?>
		</tr>
		<?php foreach ( $ext_sia_table['rows'] as $ext_sia_row ) : ?>
			<tr>
				<td><?php echo esc_html( $ext_sia_row['name'] ); ?>
				<?php if ( $ext_sia_row['sku'] ) : ?>
					<span class="muted"><?php echo esc_html( $ext_sia_row['sku'] ); ?></span>
				<?php endif; ?>
				<?php echo ! empty( $ext_sia_row['cost_gaps'] ) ? ' *' : ''; ?></td>
				<?php foreach ( $ext_sia_columns as $ext_sia_column ) : ?>
					<td class="r"><?php echo esc_html( $ext_sia_column[2] ? $ext_sia_money( $ext_sia_row[ $ext_sia_column[1] ] ) : $ext_sia_num( $ext_sia_row[ $ext_sia_column[1] ] ) ); ?></td>
				<?php endforeach; ?>
			</tr>
		<?php endforeach; ?>
		<?php if ( ! $ext_sia_table['rows'] ) : ?>
			<tr><td colspan="<?php echo esc_attr( count( $ext_sia_columns ) + 1 ); ?>" class="muted"><?php esc_html_e( 'No products match these filters.', 'stock-audit-for-woocommerce' ); ?></td></tr>
		<?php else : ?>
			<tr class="total">
				<td><?php esc_html_e( 'Total', 'stock-audit-for-woocommerce' ); ?></td>
				<?php foreach ( $ext_sia_columns as $ext_sia_column ) : ?>
					<?php $ext_sia_total = in_array( $ext_sia_column[1], array( 'unit_cost', 'unit_price' ), true ) || ! isset( $ext_sia_table['totals'][ $ext_sia_column[1] ] ) ? null : $ext_sia_table['totals'][ $ext_sia_column[1] ]; ?>
					<td class="r"><?php echo esc_html( $ext_sia_column[2] ? $ext_sia_money( $ext_sia_total ) : $ext_sia_num( $ext_sia_total ) ); ?></td>
				<?php endforeach; ?>
			</tr>
		<?php endif; ?>
	</table>
	<?php if ( $ext_sia_table['note'] ) : ?>
		<p class="muted">* <?php echo esc_html( $ext_sia_table['note'] ); ?></p>
	<?php endif; ?>
</body>
</html>

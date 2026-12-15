<?php
/**
 * Count sheet for printing (rendered to PDF by CountSheetPdf).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data count, sections (section => rows), show_stock, store, printed, section, total.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_count = $data['count'];
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
	@page { margin: 18mm 14mm 20mm; }
	body { font-family: "DejaVu Sans", sans-serif; font-size: 9.5pt; color: #1e1e1e; }
	h1 { font-size: 15pt; margin: 0 0 2mm; }
	.meta { color: #50575e; font-size: 8.5pt; margin-bottom: 4mm; }
	.meta span { margin-right: 6mm; }
	.who { width: 100%; margin-bottom: 5mm; border-collapse: collapse; }
	.who td { padding: 2mm 0; font-size: 9pt; }
	.who .fill { border-bottom: 0.3mm solid #8c8f94; width: 55mm; }
	h2 { font-size: 11pt; margin: 5mm 0 1.5mm; padding-bottom: 1mm; border-bottom: 0.4mm solid #1e1e1e; }
	table.lines { width: 100%; border-collapse: collapse; }
	table.lines th { text-align: left; font-size: 8pt; color: #50575e; font-weight: normal; padding: 1mm 1.5mm; border-bottom: 0.3mm solid #c3c4c7; }
	table.lines td { padding: 2.2mm 1.5mm; border-bottom: 0.2mm solid #dcdcde; vertical-align: middle; }
	table.lines tr { page-break-inside: avoid; }
	.num { width: 13mm; color: #50575e; font-size: 8pt; }
	.sku { width: 32mm; font-size: 8.5pt; }
	.stock { width: 18mm; text-align: right; }
	.box { width: 26mm; }
	.box div { border: 0.35mm solid #1e1e1e; height: 7mm; }
	.tag { font-size: 7.5pt; border: 0.2mm solid #8c8f94; padding: 0 1mm; margin-left: 1.5mm; }
	.empty { color: #50575e; margin-top: 6mm; }
	.note { color: #50575e; font-size: 8pt; margin-top: 6mm; }
</style>
</head>
<body>
	<h1><?php echo esc_html( $ext_sia_count->title ); ?></h1>
	<div class="meta">
		<span>
		<?php
		/* translators: %d: count id */
		echo esc_html( sprintf( __( 'Count #%d', 'stock-audit-for-woocommerce' ), (int) $ext_sia_count->id ) );
		?>
		</span>
		<span><?php echo esc_html( $data['store'] ); ?></span>
		<span>
		<?php
		/* translators: %s: date and time */
		echo esc_html( sprintf( __( 'Printed %s', 'stock-audit-for-woocommerce' ), $data['printed'] ) );
		?>
		</span>
		<?php if ( '' !== $data['section'] ) : ?>
			<span>
			<?php
			/* translators: %s: section name */
			echo esc_html( sprintf( __( 'Section: %s', 'stock-audit-for-woocommerce' ), $data['section'] ) );
			?>
			</span>
		<?php endif; ?>
		<span>
		<?php
		/* translators: %d: number of lines */
		echo esc_html( sprintf( _n( '%d line', '%d lines', (int) $data['total'], 'stock-audit-for-woocommerce' ), (int) $data['total'] ) );
		?>
		</span>
	</div>
	<table class="who">
		<tr>
			<td><?php esc_html_e( 'Counted by', 'stock-audit-for-woocommerce' ); ?></td>
			<td class="fill"></td>
			<td style="padding-left:8mm"><?php esc_html_e( 'Date', 'stock-audit-for-woocommerce' ); ?></td>
			<td class="fill"></td>
		</tr>
	</table>

	<?php if ( ! $data['total'] ) : ?>
		<p class="empty"><?php esc_html_e( 'Nothing left to count on this sheet.', 'stock-audit-for-woocommerce' ); ?></p>
	<?php endif; ?>

	<?php foreach ( $data['sections'] as $ext_sia_section => $ext_sia_rows ) : ?>
		<h2><?php echo esc_html( '' === (string) $ext_sia_section ? __( 'No section', 'stock-audit-for-woocommerce' ) : ( 'added' === $ext_sia_section ? __( 'Added during the count', 'stock-audit-for-woocommerce' ) : $ext_sia_section ) ); ?></h2>
		<table class="lines">
			<thead>
				<tr>
					<th class="num"><?php esc_html_e( 'Line', 'stock-audit-for-woocommerce' ); ?></th>
					<th><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
					<th class="sku"><?php esc_html_e( 'SKU', 'stock-audit-for-woocommerce' ); ?></th>
					<?php if ( $data['show_stock'] ) : ?>
						<th class="stock"><?php esc_html_e( 'In stock', 'stock-audit-for-woocommerce' ); ?></th>
					<?php endif; ?>
					<th class="box"><?php esc_html_e( 'Counted', 'stock-audit-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $ext_sia_rows as $ext_sia_row ) : ?>
					<tr>
						<td class="num"><?php echo esc_html( (string) $ext_sia_row['line'] ); ?></td>
						<td>
							<?php echo esc_html( $ext_sia_row['name'] ); ?>
							<?php if ( $ext_sia_row['recount'] ) : ?>
								<span class="tag"><?php esc_html_e( 'Recount', 'stock-audit-for-woocommerce' ); ?></span>
							<?php endif; ?>
						</td>
						<td class="sku"><?php echo esc_html( $ext_sia_row['sku'] ); ?></td>
						<?php if ( $data['show_stock'] ) : ?>
							<td class="stock"><?php echo esc_html( null === $ext_sia_row['stock'] ? '' : (string) $ext_sia_row['stock'] ); ?></td>
						<?php endif; ?>
						<td class="box"><div></div></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endforeach; ?>

	<p class="note">
		<?php esc_html_e( 'Write the quantity you find on the shelf. Enter the results under WooCommerce → Stock Counts → this count → Enter sheet results, using the line numbers.', 'stock-audit-for-woocommerce' ); ?>
	</p>
</body>
</html>

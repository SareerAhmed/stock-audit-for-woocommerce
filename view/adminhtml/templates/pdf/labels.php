<?php
/**
 * Barcode label sheet for printing (rendered to PDF by LabelSheet).
 *
 * Labels sit at fixed positions in mm so they line up with ready-cut label
 * paper; empty cells (labels skipped on a used sheet) stay blank.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data layout, pages (list of cells: label array or null), total.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_layout   = $data['layout'];
$ext_sia_w        = (float) $ext_sia_layout['width'];
$ext_sia_h        = (float) $ext_sia_layout['height'];
$ext_sia_cols     = max( 1, (int) $ext_sia_layout['cols'] );
$ext_sia_rows     = max( 1, (int) $ext_sia_layout['rows'] );
$ext_sia_page_h   = (float) $ext_sia_layout['top'] + $ext_sia_rows * ( $ext_sia_h + (float) $ext_sia_layout['gap_y'] ) - 1;
$ext_sia_name_top = \EXT_SIA\Services\Labels\LabelSheet::NAME_TOP;
$ext_sia_bar_top  = $ext_sia_name_top + \EXT_SIA\Services\Labels\LabelSheet::NAME_HEIGHT + \EXT_SIA\Services\Labels\LabelSheet::NAME_GAP;
$ext_sia_mm       = static function ( $value ) {
	return esc_attr( rtrim( rtrim( number_format( (float) $value, 3, '.', '' ), '0' ), '.' ) ) . 'mm';
};
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
	@page { margin: 0; }
	body { margin: 0; font-family: "DejaVu Sans", sans-serif; color: #000; }
	.page { position: relative; width: 100%; }
	.page + .page { page-break-before: always; }
	.label { position: absolute; overflow: hidden; }
	.ln { position: absolute; left: 2mm; height: 3.2mm; overflow: hidden; white-space: nowrap; text-align: center; font-size: 6.5pt; line-height: 3.2mm; }
	.bars { position: absolute; }
	.code { position: absolute; left: 1mm; height: 3mm; overflow: hidden; white-space: nowrap; text-align: center; font-size: 7pt; line-height: 3mm; font-family: "DejaVu Sans Mono", monospace; }
	.empty { font-size: 10pt; margin: 20mm; }
</style>
</head>
<body>
	<?php if ( ! $data['pages'] ) : ?>
		<p class="empty"><?php esc_html_e( 'No products to print labels for.', 'stock-audit-for-woocommerce' ); ?></p>
	<?php endif; ?>
	<?php foreach ( $data['pages'] as $ext_sia_cells ) : ?>
		<div class="page" style="height: <?php echo $ext_sia_mm( $ext_sia_page_h ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>">
			<?php foreach ( $ext_sia_cells as $ext_sia_i => $ext_sia_label ) : ?>
				<?php
				if ( null === $ext_sia_label ) {
					continue;
				}
				$ext_sia_col = $ext_sia_i % $ext_sia_cols;
				$ext_sia_row = intdiv( $ext_sia_i, $ext_sia_cols );
				$ext_sia_x   = (float) $ext_sia_layout['left'] + $ext_sia_col * ( $ext_sia_w + (float) $ext_sia_layout['gap_x'] );
				$ext_sia_y   = (float) $ext_sia_layout['top'] + $ext_sia_row * ( $ext_sia_h + (float) $ext_sia_layout['gap_y'] );
				?>
				<div class="label" style="left: <?php echo $ext_sia_mm( $ext_sia_x ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>; top: <?php echo $ext_sia_mm( $ext_sia_y ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>; width: <?php echo $ext_sia_mm( $ext_sia_w ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>; height: <?php echo $ext_sia_mm( $ext_sia_h ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>;">
					<?php foreach ( $ext_sia_label['name'] as $ext_sia_n => $ext_sia_line ) : ?>
						<div class="ln" style="top: <?php echo $ext_sia_mm( $ext_sia_name_top + 3.2 * $ext_sia_n ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>; width: <?php echo $ext_sia_mm( $ext_sia_w - 4 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>;"><?php echo esc_html( $ext_sia_line ); ?></div>
					<?php endforeach; ?>
					<img class="bars" src="<?php echo esc_attr( $ext_sia_label['svg'] ); ?>" alt="" style="left: <?php echo $ext_sia_mm( ( $ext_sia_w - $ext_sia_label['width'] ) / 2 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>; top: <?php echo $ext_sia_mm( $ext_sia_bar_top ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>; width: <?php echo $ext_sia_mm( $ext_sia_label['width'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>; height: <?php echo $ext_sia_mm( $ext_sia_label['height'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>;">
					<div class="code" style="top: <?php echo $ext_sia_mm( $ext_sia_bar_top + $ext_sia_label['height'] + 0.5 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>; width: <?php echo $ext_sia_mm( $ext_sia_w - 2 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in the closure. ?>;"><?php echo esc_html( $ext_sia_label['code'] ); ?></div>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endforeach; ?>
</body>
</html>

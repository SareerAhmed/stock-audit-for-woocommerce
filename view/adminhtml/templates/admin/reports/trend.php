<?php
/**
 * Monthly shrinkage at cost as columns, drawn on the server as SVG. Each
 * month is a link to its ledger lines; its figures are in the link's
 * title and label (and in the table below the chart).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data months.
 */

use EXT_SIA\Controllers\Admin\AdminUi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_months = array_values( (array) $data['months'] );
if ( ! $ext_sia_months ) {
	return;
}
$ext_sia_w    = 720;
$ext_sia_h    = 220;
$ext_sia_top  = 16;
$ext_sia_left = 64;
$ext_sia_plot = array( $ext_sia_w - $ext_sia_left - 8, $ext_sia_h - $ext_sia_top - 28 );
$ext_sia_max  = 0.0;
foreach ( $ext_sia_months as $ext_sia_month ) {
	$ext_sia_max = max( $ext_sia_max, (float) $ext_sia_month['cost'] );
}
// A round step above the largest value for the axis.
if ( $ext_sia_max <= 0 ) {
	$ext_sia_max = 1.0;
} else {
	$ext_sia_power = pow( 10, floor( log10( $ext_sia_max ) ) );
	foreach ( array( 1, 2, 2.5, 5, 10 ) as $ext_sia_step ) {
		if ( $ext_sia_step * $ext_sia_power >= $ext_sia_max ) {
			$ext_sia_max = $ext_sia_step * $ext_sia_power;
			break;
		}
	}
}
$ext_sia_band = $ext_sia_plot[0] / count( $ext_sia_months );
$ext_sia_y    = function ( $value ) use ( $ext_sia_top, $ext_sia_plot, $ext_sia_max ) {
	return $ext_sia_top + $ext_sia_plot[1] - ( max( 0, (float) $value ) / $ext_sia_max ) * $ext_sia_plot[1];
};
$ext_sia_num  = function ( $value ) {
	return (string) round( (float) $value, 2 );
};
?>
<div class="ext-sia-trend">
	<svg viewBox="0 0 <?php echo (int) $ext_sia_w; ?> <?php echo (int) $ext_sia_h; ?>" role="img" aria-label="<?php esc_attr_e( 'Shrinkage at cost by month', 'stock-audit-for-woocommerce' ); ?>">
		<?php foreach ( array( 0, $ext_sia_max / 2, $ext_sia_max ) as $ext_sia_tick ) : ?>
			<line x1="<?php echo (int) $ext_sia_left; ?>" x2="<?php echo (int) ( $ext_sia_w - 8 ); ?>" y1="<?php echo esc_attr( $ext_sia_num( $ext_sia_y( $ext_sia_tick ) ) ); ?>" y2="<?php echo esc_attr( $ext_sia_num( $ext_sia_y( $ext_sia_tick ) ) ); ?>" class="<?php echo 0 === $ext_sia_tick ? 'ext-sia-trend__base' : 'ext-sia-trend__grid'; ?>"></line>
			<text x="<?php echo (int) ( $ext_sia_left - 8 ); ?>" y="<?php echo esc_attr( $ext_sia_num( $ext_sia_y( $ext_sia_tick ) + 4 ) ); ?>" text-anchor="end" class="ext-sia-trend__axis"><?php echo esc_html( AdminUi::money( $ext_sia_tick ) ); ?></text>
		<?php endforeach; ?>
		<?php foreach ( $ext_sia_months as $ext_sia_i => $ext_sia_month ) : ?>
			<?php
			$ext_sia_x   = $ext_sia_left + $ext_sia_i * $ext_sia_band;
			$ext_sia_bw  = min( 24, $ext_sia_band - 8 );
			$ext_sia_bh  = max( 0, $ext_sia_y( 0 ) - $ext_sia_y( $ext_sia_month['cost'] ) );
			$ext_sia_tip = sprintf(
				/* translators: 1: month, 2: amount at cost */
				__( '%1$s: %2$s at cost. Open the ledger lines.', 'stock-audit-for-woocommerce' ),
				$ext_sia_month['label'],
				AdminUi::money( $ext_sia_month['cost'] )
			);
			$ext_sia_words = explode( ' ', (string) $ext_sia_month['label'] );
			?>
			<a href="<?php echo esc_url( $ext_sia_month['ledger_url'] ); ?>" aria-label="<?php echo esc_attr( $ext_sia_tip ); ?>">
				<title><?php echo esc_html( $ext_sia_tip ); ?></title>
				<rect x="<?php echo esc_attr( $ext_sia_num( $ext_sia_x ) ); ?>" y="<?php echo (int) $ext_sia_top; ?>" width="<?php echo esc_attr( $ext_sia_num( $ext_sia_band ) ); ?>" height="<?php echo (int) $ext_sia_plot[1]; ?>" class="ext-sia-trend__hit"></rect>
				<?php if ( $ext_sia_bh > 0 ) : ?>
					<rect x="<?php echo esc_attr( $ext_sia_num( $ext_sia_x + ( $ext_sia_band - $ext_sia_bw ) / 2 ) ); ?>" y="<?php echo esc_attr( $ext_sia_num( $ext_sia_y( $ext_sia_month['cost'] ) ) ); ?>" width="<?php echo esc_attr( $ext_sia_num( $ext_sia_bw ) ); ?>" height="<?php echo esc_attr( $ext_sia_num( $ext_sia_bh ) ); ?>" rx="3" class="ext-sia-trend__bar"></rect>
				<?php endif; ?>
			</a>
			<text x="<?php echo esc_attr( $ext_sia_num( $ext_sia_x + $ext_sia_band / 2 ) ); ?>" y="<?php echo (int) ( $ext_sia_h - 8 ); ?>" text-anchor="middle" class="ext-sia-trend__axis"><?php echo esc_html( $ext_sia_words[0] ); ?></text>
		<?php endforeach; ?>
	</svg>
</div>

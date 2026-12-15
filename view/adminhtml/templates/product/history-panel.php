<?php
/**
 * "Stock history" box on the product edit screen (SPEC 7.1, 7.7).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data lines, ledger_url, has_more, chart (array|null), price_rows (array[]), is_variable (bool).
 */

use EXT_SIA\Core\View;
use EXT_SIA\Services\Ledger\Labels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="ext-sia-panel">
	<h4 class="ext-sia-panel__title"><?php esc_html_e( 'Latest stock changes', 'stock-audit-for-woocommerce' ); ?></h4>
	<?php
	View::adminEcho(
		'product.ledger-rows',
		array(
			'lines'        => $data['lines'],
			'show_product' => $data['is_variable'],
			'empty'        => __( 'No stock changes recorded for this product yet.', 'stock-audit-for-woocommerce' ),
		)
	);
	?>
	<p>
		<a class="button" href="<?php echo esc_url( $data['ledger_url'] ); ?>"><?php esc_html_e( 'Open full history in Stock Ledger', 'stock-audit-for-woocommerce' ); ?></a>
	</p>

	<h4 class="ext-sia-panel__title"><?php esc_html_e( 'Price and cost changes', 'stock-audit-for-woocommerce' ); ?></h4>
	<?php if ( $data['chart'] ) : ?>
		<?php $ext_sia_chart = $data['chart']; ?>
		<figure class="ext-sia-chart">
			<ul class="ext-sia-chart__legend">
				<?php foreach ( $ext_sia_chart['series'] as $ext_sia_series ) : ?>
					<li><span class="ext-sia-chart__key" style="background:<?php echo esc_attr( $ext_sia_series['color'] ); ?>"></span><?php echo esc_html( $ext_sia_series['label'] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<svg viewBox="0 0 <?php echo (int) $ext_sia_chart['width']; ?> <?php echo (int) $ext_sia_chart['height']; ?>" role="img" aria-label="<?php esc_attr_e( 'Price over time. The same changes are listed in the table below.', 'stock-audit-for-woocommerce' ); ?>" class="ext-sia-chart__svg">
				<?php foreach ( $ext_sia_chart['yTicks'] as $ext_sia_tick ) : ?>
					<line x1="<?php echo esc_attr( $ext_sia_chart['plot']['left'] ); ?>" x2="<?php echo esc_attr( $ext_sia_chart['plot']['right'] ); ?>" y1="<?php echo esc_attr( $ext_sia_tick['y'] ); ?>" y2="<?php echo esc_attr( $ext_sia_tick['y'] ); ?>" stroke="#e7e7e7" stroke-width="1" />
					<text x="<?php echo esc_attr( $ext_sia_chart['plot']['left'] - 6 ); ?>" y="<?php echo esc_attr( $ext_sia_tick['y'] + 4 ); ?>" text-anchor="end" class="ext-sia-chart__tick"><?php echo esc_html( $ext_sia_tick['label'] ); ?></text>
				<?php endforeach; ?>
				<line x1="<?php echo esc_attr( $ext_sia_chart['plot']['left'] ); ?>" x2="<?php echo esc_attr( $ext_sia_chart['plot']['right'] ); ?>" y1="<?php echo esc_attr( $ext_sia_chart['plot']['bottom'] ); ?>" y2="<?php echo esc_attr( $ext_sia_chart['plot']['bottom'] ); ?>" stroke="#c2c2c2" stroke-width="1" />
				<?php foreach ( $ext_sia_chart['xTicks'] as $ext_sia_i => $ext_sia_tick ) : ?>
					<text x="<?php echo esc_attr( $ext_sia_tick['x'] ); ?>" y="<?php echo esc_attr( $ext_sia_chart['height'] - 8 ); ?>" text-anchor="<?php echo 0 === $ext_sia_i ? 'start' : 'end'; ?>" class="ext-sia-chart__tick"><?php echo esc_html( $ext_sia_tick['label'] ); ?></text>
				<?php endforeach; ?>
				<?php foreach ( $ext_sia_chart['series'] as $ext_sia_series ) : ?>
					<path d="<?php echo esc_attr( $ext_sia_series['path'] ); ?>" fill="none" stroke="<?php echo esc_attr( $ext_sia_series['color'] ); ?>" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
					<?php foreach ( $ext_sia_series['points'] as $ext_sia_point ) : ?>
						<circle cx="<?php echo esc_attr( $ext_sia_point['x'] ); ?>" cy="<?php echo esc_attr( $ext_sia_point['y'] ); ?>" r="4" fill="<?php echo esc_attr( $ext_sia_series['color'] ); ?>" stroke="#fff" stroke-width="2"><title><?php echo esc_html( $ext_sia_series['label'] . ', ' . $ext_sia_point['title'] ); ?></title></circle>
						<circle cx="<?php echo esc_attr( $ext_sia_point['x'] ); ?>" cy="<?php echo esc_attr( $ext_sia_point['y'] ); ?>" r="10" fill="transparent"><title><?php echo esc_html( $ext_sia_series['label'] . ', ' . $ext_sia_point['title'] ); ?></title></circle>
					<?php endforeach; ?>
				<?php endforeach; ?>
			</svg>
		</figure>
	<?php endif; ?>
	<?php if ( $data['price_rows'] ) : ?>
		<table class="widefat striped ext-sia-panel__table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Date', 'stock-audit-for-woocommerce' ); ?></th>
					<?php if ( $data['is_variable'] ) : ?>
						<th scope="col"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
					<?php endif; ?>
					<th scope="col"><?php esc_html_e( 'Field', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Change', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Source', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'User', 'stock-audit-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $data['price_rows'] as $ext_sia_row ) : ?>
					<tr>
						<td><?php echo esc_html( $ext_sia_row['date'] ); ?></td>
						<?php if ( $data['is_variable'] ) : ?>
							<td><?php echo esc_html( $ext_sia_row['product'] ); ?></td>
						<?php endif; ?>
						<td><?php echo esc_html( Labels::priceField( $ext_sia_row['field'] ) ); ?></td>
						<td><?php echo esc_html( $ext_sia_row['old'] . ' → ' . $ext_sia_row['new'] ); ?></td>
						<td><?php echo esc_html( $ext_sia_row['source'] ); ?></td>
						<td><?php echo esc_html( $ext_sia_row['user'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<p class="ext-sia-panel__empty"><?php esc_html_e( 'No price or cost changes recorded yet.', 'stock-audit-for-woocommerce' ); ?></p>
	<?php endif; ?>
</div>

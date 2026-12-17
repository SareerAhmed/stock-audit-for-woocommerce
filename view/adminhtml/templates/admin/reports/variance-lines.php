<?php
/**
 * Counted lines of the variance report: what was expected, what was
 * counted and the difference in units, at cost and at retail.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data lines, show_status, history_link (callable|null).
 */

use EXT_SIA\Controllers\Admin\AdminUi;
use EXT_SIA\Controllers\Admin\CountsPage;
use EXT_SIA\Controllers\Admin\ReportsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_link = $data['history_link'] ?? null;
?>
<table class="widefat striped ext-sia-variance-lines">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Count', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Counted by', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reason', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Expected', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Counted', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'Difference', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'At cost', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="num"><?php esc_html_e( 'At retail', 'stock-audit-for-woocommerce' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( (array) $data['lines'] as $ext_sia_line ) : ?>
			<?php $ext_sia_meta = array_filter( array( $ext_sia_line['sku'], implode( ', ', (array) $ext_sia_line['categories'] ) ) ); ?>
			<tr>
				<td>
					<?php if ( $ext_sia_link ) : ?>
						<a href="<?php echo esc_url( $ext_sia_link( $ext_sia_line['product_id'] ) ); ?>"><?php echo esc_html( $ext_sia_line['name'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $ext_sia_line['name'] ); ?>
					<?php endif; ?>
					<?php if ( $ext_sia_meta ) : ?>
						<div class="ext-sia-muted"><?php echo esc_html( implode( ' · ', $ext_sia_meta ) ); ?></div>
					<?php endif; ?>
				</td>
				<td>
					<a href="<?php echo esc_url( CountsPage::link( array( 'count' => (int) $ext_sia_line['count_id'] ) ) ); ?>"><?php echo esc_html( $ext_sia_line['count_title'] ); ?></a>
					<div class="ext-sia-muted">
						<?php
						echo esc_html( AdminUi::dateTime( $ext_sia_line['applied_at'] ) );
						if ( ! empty( $data['show_status'] ) && 'undone' === $ext_sia_line['count_status'] ) {
							echo ' · ' . esc_html__( 'Undone', 'stock-audit-for-woocommerce' );
						}
						?>
					</div>
				</td>
				<td>
					<?php echo esc_html( (string) $ext_sia_line['counter'] ); ?>
					<?php if ( ! empty( $ext_sia_line['recounted'] ) ) : ?>
						<div class="ext-sia-muted"><?php esc_html_e( 'Recount', 'stock-audit-for-woocommerce' ); ?></div>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( (string) $ext_sia_line['reason'] ); ?></td>
				<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_line['expected'] ) ); ?></td>
				<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_line['counted'] ) ); ?></td>
				<td class="num <?php echo esc_attr( ReportsPage::signClass( $ext_sia_line['difference'] ) ); ?>"><?php echo esc_html( AdminUi::qty( $ext_sia_line['difference'], true ) ); ?></td>
				<td class="num <?php echo esc_attr( ReportsPage::signClass( $ext_sia_line['diff_cost'] ) ); ?>">
					<?php echo esc_html( AdminUi::money( $ext_sia_line['diff_cost'] ) ); ?>
					<?php if ( ! empty( $ext_sia_line['cost_gap'] ) && 0.0 !== (float) $ext_sia_line['difference'] ) : ?>
						<span class="ext-sia-muted" title="<?php esc_attr_e( 'No cost: valued at the selling price', 'stock-audit-for-woocommerce' ); ?>">*</span>
					<?php endif; ?>
				</td>
				<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_line['diff_retail'] ) ); ?></td>
			</tr>
		<?php endforeach; ?>
		<?php if ( ! $data['lines'] ) : ?>
			<tr><td colspan="9" class="ext-sia-empty"><?php esc_html_e( 'No counted lines match these filters. Lines appear here once a count is applied.', 'stock-audit-for-woocommerce' ); ?></td></tr>
		<?php endif; ?>
	</tbody>
</table>

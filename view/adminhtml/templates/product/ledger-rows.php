<?php
/**
 * Compact ledger table (product panel, variation panel, order box).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data lines (LedgerQuery::present() arrays), show_product (bool), empty (string).
 */

use EXT_SIA\Services\Ledger\Labels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( empty( $data['lines'] ) ) :
	?>
	<p class="ext-sia-panel__empty"><?php echo esc_html( $data['empty'] ); ?></p>
	<?php
	return;
endif;
?>
<table class="widefat striped ext-sia-panel__table">
	<thead>
		<tr>
			<th scope="col"><?php esc_html_e( 'Date', 'stock-audit-for-woocommerce' ); ?></th>
			<?php if ( ! empty( $data['show_product'] ) ) : ?>
				<th scope="col"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
			<?php endif; ?>
			<th scope="col" class="ext-sia-num"><?php esc_html_e( 'Change', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="ext-sia-num"><?php esc_html_e( 'Stock', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Source', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Reason and note', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'User', 'stock-audit-for-woocommerce' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $data['lines'] as $ext_sia_line ) : ?>
			<tr>
				<td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $ext_sia_line['created_at'] ) ) ); ?></td>
				<?php if ( ! empty( $data['show_product'] ) ) : ?>
					<td><?php echo esc_html( $ext_sia_line['product_name'] ); ?></td>
				<?php endif; ?>
				<?php if ( $ext_sia_line['setting'] ) : ?>
					<td colspan="2"><em><?php echo esc_html( Labels::setting( $ext_sia_line ) ); ?></em></td>
				<?php else : ?>
					<td class="ext-sia-num <?php echo $ext_sia_line['qty_change'] < 0 ? 'ext-sia-out' : 'ext-sia-in'; ?>"><?php echo esc_html( ( $ext_sia_line['qty_change'] > 0 ? '+' : '' ) . wc_stock_amount( $ext_sia_line['qty_change'] ) ); ?></td>
					<td class="ext-sia-num"><?php echo esc_html( wc_stock_amount( $ext_sia_line['qty_before'] ) . ' → ' . wc_stock_amount( $ext_sia_line['qty_after'] ) ); ?></td>
				<?php endif; ?>
				<td>
					<?php echo esc_html( Labels::type( $ext_sia_line['type'] ) ); ?>
					<?php if ( '' !== $ext_sia_line['source'] && $ext_sia_line['source'] !== $ext_sia_line['type'] ) : ?>
						<br><span class="description"><?php echo esc_html( isset( $ext_sia_line['source_label'] ) ? $ext_sia_line['source_label'] : $ext_sia_line['source'] ); ?></span>
					<?php endif; ?>
				</td>
				<td>
					<?php echo esc_html( $ext_sia_line['reason'] ); ?>
					<?php if ( '' !== $ext_sia_line['note'] ) : ?>
						<br><span class="description"><?php echo esc_html( $ext_sia_line['note'] ); ?></span>
					<?php endif; ?>
				</td>
				<td><?php echo esc_html( '' !== $ext_sia_line['user'] ? $ext_sia_line['user'] : ( $ext_sia_line['user_id'] ? '#' . $ext_sia_line['user_id'] : __( 'System', 'stock-audit-for-woocommerce' ) ) ); ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

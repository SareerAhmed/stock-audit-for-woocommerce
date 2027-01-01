<?php
/**
 * Ledger lines table. Read-only: the only action is "Correct", which adds
 * a new linked line.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data lines, can_correct, filters.
 */

use EXT_SIA\Controllers\Admin\AdminUi;
use EXT_SIA\Controllers\Admin\LedgerPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_filters = (array) ( $data['filters'] ?? array() );
?>
<table class="wp-list-table widefat fixed striped ext-sia-ledger">
	<thead>
		<tr>
			<th scope="col" class="ext-sia-col-date"><?php esc_html_e( 'Date', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="ext-sia-col-product"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="ext-sia-col-num ext-sia-col-change"><?php esc_html_e( 'Change', 'stock-audit-for-woocommerce' ); ?><?php AdminUi::tip( __( 'Units added (+) or taken away (−) by this line.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col" class="ext-sia-col-num ext-sia-col-stock"><?php esc_html_e( 'Stock', 'stock-audit-for-woocommerce' ); ?><?php AdminUi::tip( __( 'The product\'s total stock before and after this line.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col" class="ext-sia-col-source"><?php esc_html_e( 'Source', 'stock-audit-for-woocommerce' ); ?><?php AdminUi::tip( __( 'Where the change came from and what kind of change it was.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col" class="ext-sia-col-reason"><?php esc_html_e( 'Reason and note', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="ext-sia-col-user"><?php esc_html_e( 'User', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="ext-sia-col-ref"><?php esc_html_e( 'Reference', 'stock-audit-for-woocommerce' ); ?><?php AdminUi::tip( __( 'The order, adjustment, count or transfer behind the line. "Group of N lines" opens every line of the same action.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col" class="ext-sia-col-num ext-sia-col-cost"><?php esc_html_e( 'Unit cost', 'stock-audit-for-woocommerce' ); ?><?php AdminUi::tip( __( 'The unit cost saved with the line when it was written, so later cost changes do not change past reports.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<?php if ( $data['can_correct'] ) : ?>
				<th scope="col" class="ext-sia-col-action"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'stock-audit-for-woocommerce' ); ?></span></th>
			<?php endif; ?>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( (array) $data['lines'] as $ext_sia_line ) : ?>
			<tr class="<?php echo ! empty( $ext_sia_line['is_rebuilt'] ) ? 'is-rebuilt' : ''; ?>">
				<td>
					<?php echo esc_html( AdminUi::dateTime( $ext_sia_line['created_at'] ) ); ?>
					<div class="ext-sia-muted">#<?php echo (int) $ext_sia_line['id']; ?></div>
				</td>
				<td>
					<?php if ( ! empty( $ext_sia_line['edit_url'] ) ) : ?>
						<a href="<?php echo esc_url( $ext_sia_line['edit_url'] ); ?>"><?php echo esc_html( $ext_sia_line['product_name'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( (string) $ext_sia_line['product_name'] ); ?>
					<?php endif; ?>
					<?php if ( ! empty( $ext_sia_line['sku'] ) ) : ?>
						<div class="ext-sia-muted"><?php echo esc_html( $ext_sia_line['sku'] ); ?></div>
					<?php endif; ?>
					<?php if ( ! empty( $ext_sia_line['location'] ) ) : ?>
						<div class="ext-sia-muted"><?php echo esc_html( $ext_sia_line['location'] ); ?></div>
					<?php endif; ?>
					<a class="ext-sia-cell-filter" href="<?php echo esc_url( LedgerPage::link( array_merge( $ext_sia_filters, array( 'product' => array( (int) $ext_sia_line['product_id'] ) ) ) ) ); ?>"><?php esc_html_e( 'Only this product', 'stock-audit-for-woocommerce' ); ?></a>
				</td>
				<?php if ( ! empty( $ext_sia_line['setting'] ) ) : ?>
					<td colspan="2" class="ext-sia-setting"><?php echo esc_html( AdminUi::settingText( $ext_sia_line ) ); ?></td>
				<?php else : ?>
					<td class="ext-sia-col-num <?php echo (float) $ext_sia_line['qty_change'] < 0 ? 'is-out' : 'is-in'; ?>"><?php echo esc_html( AdminUi::qty( $ext_sia_line['qty_change'], true ) ); ?></td>
					<td class="ext-sia-col-num"><?php echo esc_html( AdminUi::qty( $ext_sia_line['qty_before'] ) . ' → ' . AdminUi::qty( $ext_sia_line['qty_after'] ) ); ?></td>
				<?php endif; ?>
				<td>
					<strong><?php echo esc_html( AdminUi::typeLabel( (string) $ext_sia_line['type'] ) ); ?></strong>
					<?php if ( ! empty( $ext_sia_line['source'] ) && $ext_sia_line['source'] !== $ext_sia_line['type'] ) : ?>
						<div class="ext-sia-muted"><?php echo esc_html( $ext_sia_line['source_label'] ? $ext_sia_line['source_label'] : $ext_sia_line['source'] ); ?></div>
					<?php endif; ?>
					<?php if ( ! empty( $ext_sia_line['is_rebuilt'] ) ) : ?>
						<div class="ext-sia-badge"><?php esc_html_e( 'Rebuilt', 'stock-audit-for-woocommerce' ); ?></div>
					<?php endif; ?>
				</td>
				<td>
					<?php if ( ! empty( $ext_sia_line['reason'] ) ) : ?>
						<div><?php echo esc_html( $ext_sia_line['reason'] ); ?></div>
					<?php endif; ?>
					<?php if ( ! empty( $ext_sia_line['note'] ) ) : ?>
						<div class="ext-sia-note"><?php echo esc_html( $ext_sia_line['note'] ); ?></div>
					<?php endif; ?>
					<?php if ( ! empty( $ext_sia_line['photo_url'] ) ) : ?>
						<a href="<?php echo esc_url( $ext_sia_line['photo_url'] ); ?>" target="_blank" rel="noreferrer"><img src="<?php echo esc_url( $ext_sia_line['photo_url'] ); ?>" alt="<?php esc_attr_e( 'Photo', 'stock-audit-for-woocommerce' ); ?>" class="ext-sia-thumb"></a>
					<?php endif; ?>
				</td>
				<td>
					<?php
					if ( ! empty( $ext_sia_line['user'] ) ) {
						echo esc_html( $ext_sia_line['user'] );
					} elseif ( ! empty( $ext_sia_line['user_id'] ) ) {
						echo '#' . (int) $ext_sia_line['user_id'];
					} else {
						esc_html_e( 'System', 'stock-audit-for-woocommerce' );
					}
					?>
				</td>
				<td>
					<?php if ( ! empty( $ext_sia_line['order_id'] ) ) : ?>
						<?php /* translators: %d: order number */ $ext_sia_order = sprintf( __( 'Order #%d', 'stock-audit-for-woocommerce' ), (int) $ext_sia_line['order_id'] ); ?>
						<div>
							<?php if ( ! empty( $ext_sia_line['order_url'] ) ) : ?>
								<a href="<?php echo esc_url( $ext_sia_line['order_url'] ); ?>"><?php echo esc_html( $ext_sia_order ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $ext_sia_order ); ?>
							<?php endif; ?>
						</div>
					<?php endif; ?>
					<?php if ( ! empty( $ext_sia_line['event_id'] ) && (int) $ext_sia_line['event_lines'] > 1 ) : ?>
						<a href="<?php echo esc_url( LedgerPage::link( array_merge( $ext_sia_filters, array( 'event' => (int) $ext_sia_line['event_id'] ) ) ) ); ?>">
							<?php
							/* translators: %d: number of lines */
							echo esc_html( sprintf( __( 'Group of %d lines', 'stock-audit-for-woocommerce' ), (int) $ext_sia_line['event_lines'] ) );
							?>
						</a>
					<?php endif; ?>
					<?php if ( ! empty( $ext_sia_line['corrects_id'] ) ) : ?>
						<div>
							<?php
							/* translators: %d: ledger line id */
							echo esc_html( sprintf( __( 'Corrects #%d', 'stock-audit-for-woocommerce' ), (int) $ext_sia_line['corrects_id'] ) );
							?>
						</div>
					<?php endif; ?>
					<?php if ( 'api_key' === ( $ext_sia_line['ref_type'] ?? '' ) ) : ?>
						<div class="ext-sia-muted"><?php esc_html_e( 'API key', 'stock-audit-for-woocommerce' ); ?></div>
					<?php endif; ?>
				</td>
				<td class="ext-sia-col-num"><?php echo esc_html( AdminUi::money( $ext_sia_line['unit_cost'] ) ); ?></td>
				<?php if ( $data['can_correct'] ) : ?>
					<td class="ext-sia-col-action">
						<?php
						$ext_sia_summary = sprintf(
							/* translators: 1: product, 2: quantity change */
							__( '%1$s, change %2$s. The original line stays as it is; the correction is added as a new line that points to it.', 'stock-audit-for-woocommerce' ),
							$ext_sia_line['product_name'],
							AdminUi::qty( $ext_sia_line['qty_change'], true )
						);
						$ext_sia_text = AdminUi::json(
							array(
								/* translators: %d: ledger line id */
								'title'   => sprintf( __( 'Correct line #%d', 'stock-audit-for-woocommerce' ), (int) $ext_sia_line['id'] ),
								'summary' => $ext_sia_summary,
							)
						);
						?>
						<button type="button" class="button button-small" data-open="#ext-sia-correct" data-action="<?php echo esc_attr( 'POST /ext-sia/v1/ledger/' . (int) $ext_sia_line['id'] . '/corrections' ); ?>" data-text="<?php echo esc_attr( $ext_sia_text ); ?>"><?php esc_html_e( 'Correct', 'stock-audit-for-woocommerce' ); ?></button>
					</td>
				<?php endif; ?>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

<?php
/**
 * Lines of one count, with review checkboxes and sheet entry fields.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data lines, status, review, entry, reasons, counters.
 */

use EXT_SIA\Controllers\Admin\AdminUi;
use EXT_SIA\Controllers\Admin\CountsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<table class="widefat striped ext-sia-count-lines">
	<thead>
		<tr>
			<?php if ( $data['review'] ) : ?>
				<td class="manage-column check-column">
					<label class="screen-reader-text" for="ext-sia-select-all"><?php esc_html_e( 'Select all', 'stock-audit-for-woocommerce' ); ?></label>
					<input type="checkbox" id="ext-sia-select-all" data-ext-sia-select-all>
				</td>
			<?php endif; ?>
			<th scope="col"><?php esc_html_e( 'Line', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Section', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'A part of the store (aisle, shelf, room) given to the line so the count can be split between counters and printed by section.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col"><?php esc_html_e( 'Expected', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Stock the system expected when the line was counted: the live stock, or the stock at the count\'s location. Hidden from counters in a blind count.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col"><?php esc_html_e( 'Counted', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'What the counter found. A recount, when asked for, shows under it.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col"><?php esc_html_e( 'Difference', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Counted minus expected, in units and at cost. Applying the count changes stock by this amount.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'To count, counted, recount asked, recounted, accepted or not counted. A line that differs by more than the recount tolerance is sent for a recount.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<?php if ( $data['review'] ) : ?>
				<th scope="col"><?php esc_html_e( 'Reason', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Why the stock was different. Reasons marked as shrinkage count as loss in the shrinkage report.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<?php endif; ?>
		</tr>
	</thead>
	<tbody>
		<?php if ( ! $data['lines'] ) : ?>
			<tr><td colspan="9" class="ext-sia-empty"><?php esc_html_e( 'No lines.', 'stock-audit-for-woocommerce' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $data['lines'] as $ext_sia_line ) : ?>
			<?php
			$ext_sia_id         = (int) $ext_sia_line['id'];
			$ext_sia_recount    = null !== $ext_sia_line['recount_qty'];
			$ext_sia_selectable = $data['review'] && in_array( $ext_sia_line['status'], array( 'counted', 'recounted' ), true );
			$ext_sia_editable   = $data['entry'] && ( 'in_review' === $data['status'] ? 'recount' === $ext_sia_line['status'] : in_array( $ext_sia_line['status'], array( 'pending', 'counted' ), true ) );
			$ext_sia_diff       = $ext_sia_line['difference'];
			$ext_sia_diff_class = 'ext-sia-diff' . ( $ext_sia_diff ? ' ext-sia-diff--' . ( $ext_sia_diff < 0 ? 'down' : 'up' ) : '' );
			$ext_sia_assigned   = (int) ( $ext_sia_line['assigned_to'] ?? 0 );
			?>
			<tr>
				<?php if ( $data['review'] ) : ?>
					<th scope="row" class="check-column">
						<?php if ( $ext_sia_selectable ) : ?>
							<label class="screen-reader-text" for="ext-sia-line-<?php echo (int) $ext_sia_id; ?>"><?php echo esc_html( $ext_sia_line['name'] ); ?></label>
							<input type="checkbox" id="ext-sia-line-<?php echo (int) $ext_sia_id; ?>" value="<?php echo (int) $ext_sia_id; ?>" data-ext-sia-line>
						<?php endif; ?>
					</th>
				<?php endif; ?>
				<td><?php echo (int) $ext_sia_id; ?></td>
				<td>
					<?php echo esc_html( $ext_sia_line['name'] ); ?>
					<?php if ( ! empty( $ext_sia_line['sku'] ) ) : ?>
						<div class="ext-sia-muted"><?php echo esc_html( $ext_sia_line['sku'] ); ?></div>
					<?php endif; ?>
				</td>
				<td>
					<?php echo esc_html( (string) $ext_sia_line['section'] ); ?>
					<?php if ( $ext_sia_assigned && isset( $data['counters'][ $ext_sia_assigned ] ) ) : ?>
						<div class="ext-sia-muted"><?php echo esc_html( $data['counters'][ $ext_sia_assigned ] ); ?></div>
					<?php endif; ?>
				</td>
				<td>
					<?php
					if ( null === $ext_sia_line['expected_at_count'] ) {
						echo '—';
					} else {
						echo esc_html( AdminUi::qty( $ext_sia_recount ? $ext_sia_line['recount_expected'] : $ext_sia_line['expected_at_count'] ) );
					}
					?>
				</td>
				<td>
					<?php if ( $ext_sia_editable ) : ?>
						<?php /* translators: %s: product */ ?>
						<label class="screen-reader-text" for="ext-sia-entry-<?php echo (int) $ext_sia_id; ?>"><?php echo esc_html( sprintf( __( 'Counted quantity of %s', 'stock-audit-for-woocommerce' ), $ext_sia_line['name'] ) ); ?></label>
						<input type="number" min="0" step="any" class="small-text ext-sia-entry-input" id="ext-sia-entry-<?php echo (int) $ext_sia_id; ?>" form="ext-sia-entry" data-ext-sia-entry-line="<?php echo (int) $ext_sia_id; ?>" data-skip="1">
						<div class="ext-sia-field-error" data-ext-sia-entry-error="<?php echo (int) $ext_sia_id; ?>"></div>
					<?php else : ?>
						<?php echo null === $ext_sia_line['final_qty'] ? '—' : esc_html( AdminUi::qty( $ext_sia_line['final_qty'] ) ); ?>
						<?php if ( $ext_sia_recount ) : ?>
							<div class="ext-sia-muted">
								<?php
								/* translators: 1: first count, 2: person */
								echo esc_html( sprintf( __( 'First count %1$s; recount by %2$s', 'stock-audit-for-woocommerce' ), AdminUi::qty( $ext_sia_line['counted_qty'] ), (string) $ext_sia_line['recount_by'] ) );
								?>
							</div>
						<?php elseif ( ! empty( $ext_sia_line['counted_by'] ) ) : ?>
							<div class="ext-sia-muted"><?php echo esc_html( $ext_sia_line['counted_by'] ); ?></div>
						<?php endif; ?>
					<?php endif; ?>
				</td>
				<td class="<?php echo esc_attr( $ext_sia_diff_class ); ?>"><?php echo null === $ext_sia_diff ? '—' : esc_html( AdminUi::qty( $ext_sia_diff, true ) ); ?></td>
				<td>
					<?php echo esc_html( CountsPage::lineStatusLabel( $ext_sia_line['status'] ) ); ?>
					<?php if ( ! empty( $ext_sia_line['reason'] ) ) : ?>
						<div class="ext-sia-muted"><?php echo esc_html( $ext_sia_line['reason'] ); ?></div>
					<?php endif; ?>
				</td>
				<?php if ( $data['review'] ) : ?>
					<td>
						<?php if ( $ext_sia_selectable && 0.0 !== (float) $ext_sia_diff ) : ?>
							<label class="screen-reader-text" for="ext-sia-reason-<?php echo (int) $ext_sia_id; ?>"><?php esc_html_e( 'Reason', 'stock-audit-for-woocommerce' ); ?></label>
							<select id="ext-sia-reason-<?php echo (int) $ext_sia_id; ?>" data-ext-sia-line-reason="<?php echo (int) $ext_sia_id; ?>">
								<option value=""><?php esc_html_e( 'Same as above', 'stock-audit-for-woocommerce' ); ?></option>
								<?php foreach ( $data['reasons'] as $ext_sia_reason ) : ?>
									<option value="<?php echo esc_attr( $ext_sia_reason['slug'] ); ?>"><?php echo esc_html( $ext_sia_reason['label'] ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php endif; ?>
					</td>
				<?php endif; ?>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

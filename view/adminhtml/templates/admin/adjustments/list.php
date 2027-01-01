<?php
/**
 * Adjustments and goods received, newest first, with approve / reject /
 * undo. The page reloads while an adjustment is still running.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See AdjustmentsPage::data().
 */

use EXT_SIA\Controllers\Admin\AdjustmentsPage;
use EXT_SIA\Controllers\Admin\AdminUi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_filters = array(
	''                 => __( 'All', 'stock-audit-for-woocommerce' ),
	'pending'          => AdjustmentsPage::statusLabel( 'pending' ),
	'applying,applied' => AdjustmentsPage::statusLabel( 'applied' ),
	'undoing,undone'   => AdjustmentsPage::statusLabel( 'undone' ),
	'rejected'         => AdjustmentsPage::statusLabel( 'rejected' ),
);
$ext_sia_args    = array(
	'status' => $data['status'],
	'paged'  => $data['paged'] > 1 ? $data['paged'] : '',
);
$ext_sia_running = false;
foreach ( $data['items'] as $ext_sia_item ) {
	if ( in_array( $ext_sia_item['status'], array( 'applying', 'undoing' ), true ) ) {
		$ext_sia_running = true;
	}
}
?>
<?php if ( $data['error'] ) : ?>
	<div class="notice notice-error inline"><p><?php echo esc_html( $data['error'] ); ?></p></div>
<?php endif; ?>
<?php if ( $ext_sia_running ) : ?>
	<span data-refresh="5000" hidden></span>
<?php endif; ?>
<form method="get" class="ext-sia-toolbar">
	<h2 class="ext-sia-toolbar__title"><?php esc_html_e( 'Adjustments', 'stock-audit-for-woocommerce' ); ?></h2>
	<input type="hidden" name="page" value="<?php echo esc_attr( AdjustmentsPage::SLUG ); ?>">
	<input type="hidden" name="tab" value="history">
	<label for="ext-sia-adj-status"><?php esc_html_e( 'Show', 'stock-audit-for-woocommerce' ); ?></label>
	<select id="ext-sia-adj-status" name="status" data-submit>
		<?php foreach ( $ext_sia_filters as $ext_sia_value => $ext_sia_label ) : ?>
			<option value="<?php echo esc_attr( $ext_sia_value ); ?>" <?php selected( $data['status'], $ext_sia_value ); ?>><?php echo esc_html( $ext_sia_label ); ?></option>
		<?php endforeach; ?>
	</select>
	<noscript><button type="submit" class="button"><?php esc_html_e( 'Filter', 'stock-audit-for-woocommerce' ); ?></button></noscript>
</form>
<table class="wp-list-table widefat fixed striped ext-sia-adjustments">
	<thead>
		<tr>
			<th scope="col" class="ext-sia-col-id">#</th>
			<th scope="col"><?php esc_html_e( 'Date', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'What', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="ext-sia-num"><?php esc_html_e( 'Products', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col" class="ext-sia-num"><?php esc_html_e( 'Units', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Units moved by the adjustment, in and out added together.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col" class="ext-sia-num"><?php esc_html_e( 'Value at cost', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Units moved times the unit cost of each product.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col"><?php esc_html_e( 'By', 'stock-audit-for-woocommerce' ); ?></th>
			<th scope="col"><?php esc_html_e( 'Status', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Pending approval: waits for someone who may approve; no stock changed yet. Applied: stock changed. Undone: every product got its change back. Rejected: never applied.', 'stock-audit-for-woocommerce' ) ); ?></th>
			<th scope="col" class="ext-sia-col-actions"><?php esc_html_e( 'Actions', 'stock-audit-for-woocommerce' ); ?></th>
		</tr>
	</thead>
	<tbody>
		<?php if ( ! $data['items'] ) : ?>
			<tr><td colspan="9" class="ext-sia-empty"><?php esc_html_e( 'Nothing here yet.', 'stock-audit-for-woocommerce' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $data['items'] as $ext_sia_item ) : ?>
			<?php
			$ext_sia_id      = (int) $ext_sia_item['id'];
			$ext_sia_is_open = $data['open'] && (int) $data['open']['id'] === $ext_sia_id;
			$ext_sia_route   = '/ext-sia/v1/adjustments/' . $ext_sia_id . '/';
			?>
			<tr>
				<td class="ext-sia-col-id"><?php echo (int) $ext_sia_id; ?></td>
				<td><?php echo esc_html( AdminUi::dateTime( $ext_sia_item['created_at'] ) ); ?></td>
				<td>
					<strong><?php echo esc_html( 'receipt' === $ext_sia_item['kind'] ? __( 'Goods received', 'stock-audit-for-woocommerce' ) : __( 'Adjustment', 'stock-audit-for-woocommerce' ) ); ?></strong>
					<?php if ( ! empty( $ext_sia_item['reason'] ) ) : ?>
						· <?php echo esc_html( $ext_sia_item['reason'] ); ?>
					<?php endif; ?>
					<?php
					foreach ( array(
						'supplier'  => '',
						'reference' => 'ext-sia-muted',
						'note'      => 'ext-sia-muted',
					) as $ext_sia_key => $ext_sia_class ) :
						?>
						<?php if ( ! empty( $ext_sia_item[ $ext_sia_key ] ) ) : ?>
							<div class="<?php echo esc_attr( $ext_sia_class ); ?>"><?php echo esc_html( $ext_sia_item[ $ext_sia_key ] ); ?></div>
						<?php endif; ?>
					<?php endforeach; ?>
				</td>
				<td class="ext-sia-num"><?php echo esc_html( AdminUi::qty( $ext_sia_item['line_count'] ) ); ?></td>
				<td class="ext-sia-num"><?php echo esc_html( AdminUi::qty( $ext_sia_item['qty_total'] ) ); ?></td>
				<td class="ext-sia-num"><?php echo esc_html( AdminUi::money( $ext_sia_item['value_total'] ) ); ?></td>
				<td>
					<?php echo esc_html( (string) $ext_sia_item['created_by'] ); ?>
					<?php if ( ! empty( $ext_sia_item['approved_by'] ) && $ext_sia_item['approved_by'] !== $ext_sia_item['created_by'] ) : ?>
						<?php
						if ( 'rejected' === $ext_sia_item['status'] ) {
							/* translators: %s: user name */
							$ext_sia_reviewed = __( 'Rejected by %s', 'stock-audit-for-woocommerce' );
						} else {
							/* translators: %s: user name */
							$ext_sia_reviewed = __( 'Approved by %s', 'stock-audit-for-woocommerce' );
						}
						?>
						<div class="ext-sia-muted"><?php echo esc_html( sprintf( $ext_sia_reviewed, $ext_sia_item['approved_by'] ) ); ?></div>
					<?php endif; ?>
				</td>
				<td><span class="ext-sia-badge ext-sia-badge--<?php echo esc_attr( $ext_sia_item['status'] ); ?>"><?php echo esc_html( AdjustmentsPage::statusLabel( $ext_sia_item['status'] ) ); ?></span></td>
				<td class="ext-sia-col-actions">
					<a href="<?php echo esc_url( AdjustmentsPage::link( 'history', array_merge( $ext_sia_args, array( 'lines' => $ext_sia_is_open ? '' : $ext_sia_id ) ) ) ); ?>" aria-expanded="<?php echo $ext_sia_is_open ? 'true' : 'false'; ?>"><?php echo esc_html( $ext_sia_is_open ? __( 'Hide lines', 'stock-audit-for-woocommerce' ) : __( 'Lines', 'stock-audit-for-woocommerce' ) ); ?></a>
					<?php if ( ! empty( $ext_sia_item['ledger_url'] ) ) : ?>
						<a href="<?php echo esc_url( $ext_sia_item['ledger_url'] ); ?>"><?php esc_html_e( 'Ledger', 'stock-audit-for-woocommerce' ); ?></a>
					<?php endif; ?>
					<?php if ( ! empty( $ext_sia_item['labels_url'] ) ) : ?>
						<a href="<?php echo esc_url( $ext_sia_item['labels_url'] ); ?>" target="_blank" rel="noreferrer"><?php esc_html_e( 'Labels', 'stock-audit-for-woocommerce' ); ?></a>
					<?php endif; ?>
					<?php /* translators: 1: adjustment id, 2: new status */ $ext_sia_done = __( 'Adjustment #%1$d: %2$s.', 'stock-audit-for-woocommerce' ); ?>
					<?php if ( $data['can_approve'] && 'pending' === $ext_sia_item['status'] ) : ?>
						<button type="button" class="button button-small" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_route . 'approve' ); ?>" data-success="<?php echo esc_attr( sprintf( $ext_sia_done, $ext_sia_id, AdjustmentsPage::statusLabel( 'approved' ) ) ); ?>"><?php esc_html_e( 'Approve', 'stock-audit-for-woocommerce' ); ?></button>
						<button type="button" class="button button-small ext-sia-button-danger" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_route . 'reject' ); ?>" data-confirm="<?php esc_attr_e( 'Reject this adjustment? No stock will change.', 'stock-audit-for-woocommerce' ); ?>" data-success="<?php echo esc_attr( sprintf( $ext_sia_done, $ext_sia_id, AdjustmentsPage::statusLabel( 'rejected' ) ) ); ?>"><?php esc_html_e( 'Reject', 'stock-audit-for-woocommerce' ); ?></button>
					<?php endif; ?>
					<?php if ( $data['can_undo'] && 'applied' === $ext_sia_item['status'] ) : ?>
						<button type="button" class="button button-small" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_route . 'undo' ); ?>" data-confirm="<?php esc_attr_e( 'Undo this adjustment? Each product gets back the change this adjustment made; sales and receipts since then stay counted.', 'stock-audit-for-woocommerce' ); ?>" data-success="<?php echo esc_attr( sprintf( $ext_sia_done, $ext_sia_id, AdjustmentsPage::statusLabel( 'undone' ) ) ); ?>"><?php esc_html_e( 'Undo', 'stock-audit-for-woocommerce' ); ?></button>
					<?php endif; ?>
				</td>
			</tr>
			<?php if ( $ext_sia_is_open ) : ?>
				<tr class="ext-sia-adjustment-lines">
					<td colspan="9">
						<table class="widefat">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Asked', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'What the adjustment asked for: set to, add or remove.', 'stock-audit-for-woocommerce' ) ); ?></th>
									<th scope="col" class="ext-sia-num"><?php esc_html_e( 'Stock', 'stock-audit-for-woocommerce' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Result', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'What happened to this product when the adjustment was applied or undone.', 'stock-audit-for-woocommerce' ) ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( (array) $data['open']['lines'] as $ext_sia_line ) : ?>
									<?php
									$ext_sia_sign = array(
										'add'    => '+',
										'remove' => '−',
										'set'    => '= ',
									);
									?>
									<tr>
										<td><?php echo esc_html( (string) $ext_sia_line['name'] ); ?></td>
										<td><?php echo esc_html( ( $ext_sia_sign[ $ext_sia_line['mode'] ] ?? '' ) . AdminUi::qty( $ext_sia_line['qty'] ) ); ?></td>
										<td class="ext-sia-num"><?php echo esc_html( AdjustmentsPage::stockText( $ext_sia_line ) ); ?></td>
										<td><?php echo esc_html( AdjustmentsPage::resultLabel( (string) $ext_sia_line['result'] ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</td>
				</tr>
			<?php endif; ?>
		<?php endforeach; ?>
	</tbody>
</table>
<?php
if ( $data['pages'] > 1 ) {
	AdminUi::pager(
		$data['paged'],
		$data['pages'],
		$data['total'],
		AdjustmentsPage::SLUG,
		array(
			'tab'    => 'history',
			'status' => $data['status'],
		)
	);
}
?>

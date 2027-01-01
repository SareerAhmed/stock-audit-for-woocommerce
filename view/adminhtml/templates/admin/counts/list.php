<?php
/**
 * Counts, newest first, with a status filter.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See CountsPage::data().
 */

use EXT_SIA\Controllers\Admin\AdminUi;
use EXT_SIA\Controllers\Admin\CountsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_groups = array(
	''       => __( 'All counts', 'stock-audit-for-woocommerce' ),
	'active' => __( 'Being prepared or counted', 'stock-audit-for-woocommerce' ),
	'review' => __( 'Recounts and approval', 'stock-audit-for-woocommerce' ),
	'done'   => __( 'Applied, undone or cancelled', 'stock-audit-for-woocommerce' ),
);
?>
<div class="ext-sia-panel-box">
	<form method="get" class="ext-sia-toolbar">
		<input type="hidden" name="page" value="<?php echo esc_attr( CountsPage::SLUG ); ?>">
		<label for="ext-sia-counts-show"><?php esc_html_e( 'Show', 'stock-audit-for-woocommerce' ); ?></label>
		<select id="ext-sia-counts-show" name="show" data-submit>
			<?php foreach ( $ext_sia_groups as $ext_sia_value => $ext_sia_label ) : ?>
				<option value="<?php echo esc_attr( $ext_sia_value ); ?>" <?php selected( $data['show'], $ext_sia_value ); ?>><?php echo esc_html( $ext_sia_label ); ?></option>
			<?php endforeach; ?>
		</select>
		<noscript><button type="submit" class="button"><?php esc_html_e( 'Filter', 'stock-audit-for-woocommerce' ); ?></button></noscript>
	</form>
	<?php if ( $data['error'] ) : ?>
		<p class="ext-sia-field-error"><?php echo esc_html( $data['error'] ); ?></p>
	<?php endif; ?>
	<?php if ( ! $data['items'] ) : ?>
		<p class="ext-sia-empty"><?php esc_html_e( 'No counts yet.', 'stock-audit-for-woocommerce' ); ?></p>
	<?php else : ?>
		<table class="widefat striped ext-sia-adjustments ext-sia-counts">
			<thead>
				<tr>
					<th scope="col" class="ext-sia-col-id">#</th>
					<th scope="col"><?php esc_html_e( 'Count', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Draft, open, counting, paused, recounts, awaiting approval, approved, applied, undone or cancelled. Stock changes only when the count is applied, and an applied count can be undone.', 'stock-audit-for-woocommerce' ) ); ?></th>
					<th scope="col"><?php esc_html_e( 'Progress', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Lines counted out of all lines of the count.', 'stock-audit-for-woocommerce' ) ); ?></th>
					<th scope="col"><?php esc_html_e( 'Created', 'stock-audit-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $data['items'] as $ext_sia_count ) : ?>
					<?php
					$ext_sia_progress = CountsPage::progress( $ext_sia_count );
					$ext_sia_meta     = array( CountsPage::kindLabel( $ext_sia_count['kind'] ) );
					if ( ! empty( $ext_sia_count['blind'] ) ) {
						$ext_sia_meta[] = __( 'Blind', 'stock-audit-for-woocommerce' );
					}
					if ( ! empty( $ext_sia_count['scheduled_for'] ) && 'draft' === $ext_sia_count['status'] ) {
						/* translators: %s: date */
						$ext_sia_meta[] = sprintf( __( 'Opens %s', 'stock-audit-for-woocommerce' ), AdminUi::dateTime( $ext_sia_count['scheduled_for'] ) );
					}
					?>
					<tr>
						<td class="ext-sia-col-id"><?php echo (int) $ext_sia_count['id']; ?></td>
						<td>
							<a class="row-title" href="<?php echo esc_url( CountsPage::link( array( 'count' => (int) $ext_sia_count['id'] ) ) ); ?>"><?php echo esc_html( $ext_sia_count['title'] ); ?></a>
							<div class="ext-sia-muted"><?php echo esc_html( implode( ' · ', $ext_sia_meta ) ); ?></div>
						</td>
						<td><span class="ext-sia-badge ext-sia-badge--<?php echo esc_attr( $ext_sia_count['status'] ); ?>"><?php echo esc_html( CountsPage::statusLabel( $ext_sia_count['status'] ) ); ?></span></td>
						<td>
							<?php
							/* translators: 1: lines counted, 2: all lines */
							echo esc_html( sprintf( __( '%1$d of %2$d', 'stock-audit-for-woocommerce' ), $ext_sia_progress['done'], $ext_sia_progress['total'] ) );
							?>
						</td>
						<td>
							<?php echo esc_html( AdminUi::dateTime( $ext_sia_count['created_at'] ) ); ?>
							<div class="ext-sia-muted"><?php echo esc_html( (string) $ext_sia_count['created_by'] ); ?></div>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	<?php
	if ( $data['pages'] > 1 ) {
		AdminUi::pager( $data['paged'], $data['pages'], $data['total'], CountsPage::SLUG, array( 'show' => $data['show'] ) );
	}
	?>
</div>

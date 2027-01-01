<?php
/**
 * Count variance report (SPEC 7.4): accuracy, the net difference in units,
 * at cost and at retail, totals by category, counter, location, reason or
 * count, the products that are often wrong and every counted line.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See ReportsPage::data().
 */

use EXT_SIA\Controllers\Admin\AdminUi;
use EXT_SIA\Controllers\Admin\ReportsPage;
use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_report  = $data['report'];
$ext_sia_filters = $data['filters'];
$ext_sia_groups  = $ext_sia_report ? (array) $ext_sia_report['groups'] : array();
$ext_sia_link    = function ( array $changes ) use ( $ext_sia_filters ) {
	$args = array_merge( $ext_sia_filters, $changes );
	return ReportsPage::link( 'variance', $args );
};
$ext_sia_history = function ( $product_id ) use ( $ext_sia_link, $data ) {
	return $ext_sia_link(
		array(
			'history' => (int) $product_id,
			'paged'   => $data['paged'] > 1 ? $data['paged'] : '',
			'group'   => $data['group'],
		)
	);
};
?>
<div class="ext-sia-variance">
	<form method="get" class="ext-sia-filter-box ext-sia-filter-box--grid">
		<input type="hidden" name="page" value="<?php echo esc_attr( ReportsPage::SLUG ); ?>">
		<input type="hidden" name="tab" value="variance">
		<?php if ( ! empty( $ext_sia_filters['count'] ) ) : ?>
			<input type="hidden" name="count" value="<?php echo esc_attr( $ext_sia_filters['count'] ); ?>">
		<?php endif; ?>
		<?php if ( ! empty( $ext_sia_filters['orderby'] ) ) : ?>
			<input type="hidden" name="orderby" value="<?php echo esc_attr( $ext_sia_filters['orderby'] ); ?>">
		<?php endif; ?>
		<?php if ( $data['group'] ) : ?>
			<input type="hidden" name="group" value="<?php echo esc_attr( $data['group'] ); ?>">
		<?php endif; ?>
		<p class="ext-sia-field">
			<label for="ext-sia-report-after"><?php esc_html_e( 'Applied from', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Counts applied between these dates.', 'stock-audit-for-woocommerce' ) ); ?></label>
			<input type="date" id="ext-sia-report-after" name="after" value="<?php echo esc_attr( $ext_sia_filters['after'] ?? '' ); ?>">
		</p>
		<p class="ext-sia-field">
			<label for="ext-sia-report-before"><?php esc_html_e( 'To', 'stock-audit-for-woocommerce' ); ?></label>
			<input type="date" id="ext-sia-report-before" name="before" value="<?php echo esc_attr( $ext_sia_filters['before'] ?? '' ); ?>">
		</p>
		<?php View::adminEcho( 'admin.reports.category-field', $data ); ?>
		<p class="ext-sia-field">
			<label for="ext-sia-report-counter"><?php esc_html_e( 'Counted by', 'stock-audit-for-woocommerce' ); ?></label>
			<select id="ext-sia-report-counter" name="counter" data-submit>
				<option value=""><?php esc_html_e( 'Everyone', 'stock-audit-for-woocommerce' ); ?></option>
				<?php foreach ( (array) ( $ext_sia_groups['counter'] ?? array() ) as $ext_sia_group ) : ?>
					<?php
					if ( null === $ext_sia_group['key'] ) {
						continue;
					}
					?>
					<option value="<?php echo esc_attr( (string) $ext_sia_group['key'] ); ?>" <?php selected( (string) ( $ext_sia_filters['counter'] ?? '' ), (string) $ext_sia_group['key'] ); ?>><?php echo esc_html( $ext_sia_group['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
		View::adminEcho(
			'admin.reports.location-field',
			array(
				'groups'  => $ext_sia_groups['location'] ?? array(),
				'filters' => $ext_sia_filters,
			)
		);
		?>
		<p class="ext-sia-field">
			<label for="ext-sia-report-reason"><?php esc_html_e( 'Reason', 'stock-audit-for-woocommerce' ); ?></label>
			<select id="ext-sia-report-reason" name="reason" data-submit>
				<option value=""><?php esc_html_e( 'All reasons', 'stock-audit-for-woocommerce' ); ?></option>
				<?php foreach ( $data['reasons'] as $ext_sia_reason ) : ?>
					<option value="<?php echo (int) $ext_sia_reason['id']; ?>" <?php selected( (string) ( $ext_sia_filters['reason'] ?? '' ), (string) $ext_sia_reason['id'] ); ?>><?php echo esc_html( $ext_sia_reason['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="ext-sia-field ext-sia-field--check">
			<label><input type="checkbox" name="differences" value="1" data-submit <?php checked( ! empty( $ext_sia_filters['differences'] ) ); ?>> <?php esc_html_e( 'Only lines with a difference', 'stock-audit-for-woocommerce' ); ?></label>
		</p>
		<?php View::adminEcho( 'admin.reports.form-end', $data ); ?>
	</form>

	<?php if ( ! empty( $ext_sia_filters['count'] ) ) : ?>
		<?php
		$ext_sia_count_label = '#' . $ext_sia_filters['count'];
		foreach ( (array) ( $ext_sia_groups['count'] ?? array() ) as $ext_sia_group ) {
			if ( (string) $ext_sia_group['key'] === (string) $ext_sia_filters['count'] ) {
				$ext_sia_count_label = $ext_sia_group['label'];
			}
		}
		?>
		<ul class="ext-sia-chip-list">
			<li>
				<?php /* translators: %s: count */ ?>
				<?php echo esc_html( sprintf( __( 'Count: %s', 'stock-audit-for-woocommerce' ), $ext_sia_count_label ) ); ?>
				<a class="ext-sia-chip-remove" href="<?php echo esc_url( $ext_sia_link( array( 'count' => '' ) ) ); ?>" aria-label="<?php esc_attr_e( 'Show all counts', 'stock-audit-for-woocommerce' ); ?>" title="<?php esc_attr_e( 'Show all counts', 'stock-audit-for-woocommerce' ); ?>">&times;</a>
			</li>
		</ul>
	<?php endif; ?>

	<?php if ( $data['error'] ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $data['error'] ); ?></p></div>
	<?php endif; ?>

	<?php
	if ( ! $ext_sia_report ) {
		echo '</div>';
		return;
	}
	$ext_sia_totals = (array) $ext_sia_report['totals'];
	?>
	<div class="ext-sia-tiles" aria-busy="false">
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Accuracy (lines)', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Share of counted lines where the count matched the expected stock.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong><?php echo esc_html( AdminUi::percent( $ext_sia_totals['accuracy'] ) ); ?></strong>
			<?php /* translators: 1: exact lines, 2: lines */ ?>
			<small><?php echo esc_html( sprintf( __( '%1$d of %2$d lines had no difference', 'stock-audit-for-woocommerce' ), (int) $ext_sia_totals['exact'], (int) $ext_sia_totals['lines'] ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Accuracy (value)', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'One minus the value of all differences (found and missing) as a share of the expected stock value.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong><?php echo esc_html( AdminUi::percent( $ext_sia_totals['value_accuracy'] ) ); ?></strong>
			<?php /* translators: %s: amount */ ?>
			<small><?php echo esc_html( sprintf( __( '%s off, in either direction', 'stock-audit-for-woocommerce' ), AdminUi::money( $ext_sia_totals['cost_abs'] ) ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Net difference at cost', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Units found extra minus units missing, valued at cost. Negative means stock was missing.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong class="<?php echo esc_attr( ReportsPage::signClass( $ext_sia_totals['cost'] ) ); ?>"><?php echo esc_html( AdminUi::money( $ext_sia_totals['cost'] ) ); ?></strong>
			<?php /* translators: %s: amount */ ?>
			<small><?php echo esc_html( sprintf( __( 'At retail: %s', 'stock-audit-for-woocommerce' ), AdminUi::money( $ext_sia_totals['retail'] ) ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Units', 'stock-audit-for-woocommerce' ); ?></span>
			<strong class="<?php echo esc_attr( ReportsPage::signClass( $ext_sia_totals['units'] ) ); ?>"><?php echo esc_html( AdminUi::qty( $ext_sia_totals['units'], true ) ); ?></strong>
			<?php /* translators: 1: units missing, 2: units found */ ?>
			<small><?php echo esc_html( sprintf( __( '%1$s missing, %2$s found extra', 'stock-audit-for-woocommerce' ), AdminUi::qty( $ext_sia_totals['missing_units'] ), AdminUi::qty( $ext_sia_totals['extra_units'] ) ) ); ?></small>
		</div>
	</div>
	<?php if ( ! empty( $ext_sia_totals['cost_gaps'] ) ) : ?>
		<p class="ext-sia-muted">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: lines */
					_n( '%d line is for a product with no cost; it is valued at its selling price.', '%d lines are for products with no cost; they are valued at their selling price.', (int) $ext_sia_totals['cost_gaps'], 'stock-audit-for-woocommerce' ),
					(int) $ext_sia_totals['cost_gaps']
				)
			);
			?>
		</p>
	<?php endif; ?>
	<?php AdminUi::exportButtons( 'variance', $data['query'] ); ?>

	<div class="ext-sia-variance__cols">
		<section class="ext-sia-panel-box">
			<?php
			$ext_sia_group_by = isset( $ext_sia_groups[ $data['group'] ] ) ? $data['group'] : 'category';
			$ext_sia_choices  = array(
				'category' => __( 'By category', 'stock-audit-for-woocommerce' ),
				'counter'  => __( 'By counter', 'stock-audit-for-woocommerce' ),
				'location' => __( 'By location', 'stock-audit-for-woocommerce' ),
				'reason'   => __( 'By reason', 'stock-audit-for-woocommerce' ),
				'count'    => __( 'By count', 'stock-audit-for-woocommerce' ),
			);
			$ext_sia_options  = array();
			foreach ( $ext_sia_choices as $ext_sia_key => $ext_sia_label ) {
				$ext_sia_options[ $ext_sia_key ] = array(
					$ext_sia_link(
						array(
							'group'   => 'category' === $ext_sia_key ? '' : $ext_sia_key,
							'history' => '',
						)
					),
					$ext_sia_label,
				);
			}
			?>
			<div class="ext-sia-panel-head">
				<h3><?php esc_html_e( 'Totals', 'stock-audit-for-woocommerce' ); ?></h3>
				<?php
				View::adminEcho(
					'admin.reports.select-go',
					array(
						'id'         => 'ext-sia-variance-group',
						'label'      => __( 'Group by', 'stock-audit-for-woocommerce' ),
						'hide_label' => true,
						'value'      => $ext_sia_group_by,
						'options'    => $ext_sia_options,
					)
				);
				?>
			</div>
			<?php if ( 'category' === $ext_sia_group_by ) : ?>
				<p class="ext-sia-muted"><?php esc_html_e( 'A product in two categories is in both rows, so rows can add up to more than the total.', 'stock-audit-for-woocommerce' ); ?></p>
			<?php endif; ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<td></td>
						<th scope="col" class="num"><?php esc_html_e( 'Lines', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Accuracy', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Share of counted lines with no difference.', 'stock-audit-for-woocommerce' ) ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Units', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'At cost', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'At retail', 'stock-audit-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( (array) ( $ext_sia_groups[ $ext_sia_group_by ] ?? array() ) as $ext_sia_group ) : ?>
						<?php
						$ext_sia_value = $ext_sia_group['key'];
						if ( 'location' === $ext_sia_group_by && null === $ext_sia_value ) {
							$ext_sia_value = 'none';
						}
						?>
						<tr>
							<td>
								<?php if ( null !== $ext_sia_value ) : ?>
									<a href="<?php echo esc_url( $ext_sia_link( array( $ext_sia_group_by => (string) $ext_sia_value ) ) ); ?>"><?php echo esc_html( $ext_sia_group['label'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $ext_sia_group['label'] ); ?>
								<?php endif; ?>
							</td>
							<td class="num"><?php echo (int) $ext_sia_group['lines']; ?></td>
							<td class="num"><?php echo esc_html( AdminUi::percent( $ext_sia_group['accuracy'] ) ); ?></td>
							<td class="num <?php echo esc_attr( ReportsPage::signClass( $ext_sia_group['units'] ) ); ?>"><?php echo esc_html( AdminUi::qty( $ext_sia_group['units'], true ) ); ?></td>
							<td class="num <?php echo esc_attr( ReportsPage::signClass( $ext_sia_group['cost'] ) ); ?>"><?php echo esc_html( AdminUi::money( $ext_sia_group['cost'] ) ); ?></td>
							<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_group['retail'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					<?php if ( empty( $ext_sia_groups[ $ext_sia_group_by ] ) ) : ?>
						<tr><td colspan="6"><?php esc_html_e( 'Nothing to show.', 'stock-audit-for-woocommerce' ); ?></td></tr>
					<?php endif; ?>
				</tbody>
			</table>
		</section>

		<section class="ext-sia-panel-box">
			<h3><?php esc_html_e( 'Often wrong', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Products whose count differed most often. Click one for its count history.', 'stock-audit-for-woocommerce' ) ); ?></h3>
			<p class="ext-sia-muted"><?php esc_html_e( 'Products whose count differed most often. Click one for its count history.', 'stock-audit-for-woocommerce' ); ?></p>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Wrong', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Off by (cost)', 'stock-audit-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $data['problems'] as $ext_sia_problem ) : ?>
						<tr>
							<td>
								<a href="<?php echo esc_url( $ext_sia_history( $ext_sia_problem['product_id'] ) ); ?>"><?php echo esc_html( $ext_sia_problem['name'] ); ?></a>
								<?php if ( ! empty( $ext_sia_problem['sku'] ) ) : ?>
									<div class="ext-sia-muted"><?php echo esc_html( $ext_sia_problem['sku'] ); ?></div>
								<?php endif; ?>
							</td>
							<?php /* translators: 1: wrong counts, 2: counts */ ?>
							<td class="num"><?php echo esc_html( sprintf( __( '%1$d of %2$d', 'stock-audit-for-woocommerce' ), (int) $ext_sia_problem['wrong'], (int) $ext_sia_problem['times'] ) ); ?></td>
							<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_problem['cost_abs'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					<?php if ( ! $data['problems'] ) : ?>
						<tr><td colspan="3"><?php esc_html_e( 'Nothing to show.', 'stock-audit-for-woocommerce' ); ?></td></tr>
					<?php endif; ?>
				</tbody>
			</table>
		</section>
	</div>

	<?php if ( is_array( $data['history'] ) ) : ?>
		<?php
		$ext_sia_name = '';
		foreach ( $data['history'] as $ext_sia_line ) {
			$ext_sia_name = $ext_sia_line['name'];
			break;
		}
		?>
		<section class="ext-sia-panel-box ext-sia-history" id="ext-sia-history">
			<div class="ext-sia-panel-head">
				<?php /* translators: %s: product */ ?>
				<h3><?php echo esc_html( sprintf( __( 'Count history: %s', 'stock-audit-for-woocommerce' ), $ext_sia_name ) ); ?></h3>
				<a class="button" href="<?php echo esc_url( $ext_sia_history( 0 ) ); ?>"><?php esc_html_e( 'Close', 'stock-audit-for-woocommerce' ); ?></a>
			</div>
			<?php
			View::adminEcho(
				'admin.reports.variance-lines',
				array(
					'lines'       => $data['history'],
					'show_status' => true,
				)
			);
			?>
		</section>
	<?php endif; ?>

	<div class="ext-sia-toolbar">
		<?php /* translators: %d: lines */ ?>
		<h3 class="ext-sia-toolbar__title"><?php echo esc_html( sprintf( __( 'Lines (%d)', 'stock-audit-for-woocommerce' ), (int) $data['total'] ) ); ?></h3>
		<?php
		$ext_sia_sorts   = array(
			'value'   => __( 'Largest value difference', 'stock-audit-for-woocommerce' ),
			'units'   => __( 'Largest unit difference', 'stock-audit-for-woocommerce' ),
			'date'    => __( 'Newest count', 'stock-audit-for-woocommerce' ),
			'product' => __( 'Product', 'stock-audit-for-woocommerce' ),
		);
		$ext_sia_options = array();
		foreach ( $ext_sia_sorts as $ext_sia_key => $ext_sia_label ) {
			$ext_sia_options[ $ext_sia_key ] = array(
				$ext_sia_link(
					array(
						'orderby' => 'value' === $ext_sia_key ? '' : $ext_sia_key,
						'group'   => $data['group'],
					)
				),
				$ext_sia_label,
			);
		}
		View::adminEcho(
			'admin.reports.select-go',
			array(
				'id'      => 'ext-sia-variance-sort',
				'label'   => __( 'Sort', 'stock-audit-for-woocommerce' ),
				'value'   => $ext_sia_filters['orderby'] ?? 'value',
				'options' => $ext_sia_options,
			)
		);
		?>
	</div>
	<?php
	View::adminEcho(
		'admin.reports.variance-lines',
		array(
			'lines'        => (array) $ext_sia_report['lines'],
			'history_link' => $ext_sia_history,
		)
	);
	if ( $data['pages'] > 1 ) {
		AdminUi::pager( $data['paged'], $data['pages'], $data['total'], ReportsPage::SLUG, array_merge( array( 'tab' => 'variance' ), $ext_sia_filters, array( 'group' => $data['group'] ) ) );
	}
	?>
</div>

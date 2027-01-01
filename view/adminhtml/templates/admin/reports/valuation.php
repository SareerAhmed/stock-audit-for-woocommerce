<?php
/**
 * Stock valuation (SPEC 7.6): stock and its value at cost and at retail,
 * now or at the end of a past day, with totals by category or location.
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
$ext_sia_group   = 'location' === $data['group'] ? 'location' : 'category';
$ext_sia_link    = function ( array $changes ) use ( $ext_sia_filters, $ext_sia_group ) {
	$args = array_merge( $ext_sia_filters, array( 'group' => 'location' === $ext_sia_group ? 'location' : '' ), $changes );
	return ReportsPage::link( 'valuation', $args );
};
?>
<div class="ext-sia-variance ext-sia-valuation">
	<form method="get" class="ext-sia-filter-box ext-sia-filter-box--grid">
		<input type="hidden" name="page" value="<?php echo esc_attr( ReportsPage::SLUG ); ?>">
		<input type="hidden" name="tab" value="valuation">
		<?php if ( ! empty( $ext_sia_filters['orderby'] ) ) : ?>
			<input type="hidden" name="orderby" value="<?php echo esc_attr( $ext_sia_filters['orderby'] ); ?>">
		<?php endif; ?>
		<?php if ( 'location' === $ext_sia_group ) : ?>
			<input type="hidden" name="group" value="location">
		<?php endif; ?>
		<p class="ext-sia-field">
			<label for="ext-sia-report-date"><?php esc_html_e( 'Stock at the end of', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'The stock of each product at the end of this day, worked out from the ledger. Today shows stock now.', 'stock-audit-for-woocommerce' ) ); ?></label>
			<input type="date" id="ext-sia-report-date" name="date" value="<?php echo esc_attr( $ext_sia_filters['date'] ?? '' ); ?>" aria-describedby="ext-sia-report-date-help">
			<?php if ( empty( $ext_sia_filters['date'] ) ) : ?>
				<span class="description" id="ext-sia-report-date-help"><?php esc_html_e( 'Empty: now', 'stock-audit-for-woocommerce' ); ?></span>
			<?php else : ?>
				<a href="<?php echo esc_url( $ext_sia_link( array( 'date' => '' ) ) ); ?>" id="ext-sia-report-date-help"><?php esc_html_e( 'Show now', 'stock-audit-for-woocommerce' ); ?></a>
			<?php endif; ?>
		</p>
		<?php
		View::adminEcho( 'admin.reports.category-field', $data );
		View::adminEcho(
			'admin.reports.location-field',
			array(
				'groups'  => $ext_sia_groups['location'] ?? array(),
				'filters' => $ext_sia_filters,
			)
		);
		?>
		<p class="ext-sia-field ext-sia-field--check">
			<label><input type="checkbox" name="gaps" value="1" data-submit <?php checked( ! empty( $ext_sia_filters['gaps'] ) ); ?>> <?php esc_html_e( 'Only products without a cost', 'stock-audit-for-woocommerce' ); ?></label>
			<label><input type="checkbox" name="zero" value="1" data-submit <?php checked( ! empty( $ext_sia_filters['zero'] ) ); ?>> <?php esc_html_e( 'Include products with no stock', 'stock-audit-for-woocommerce' ); ?></label>
		</p>
		<?php View::adminEcho( 'admin.reports.form-end', $data ); ?>
	</form>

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
			<span><?php esc_html_e( 'Value at cost', 'stock-audit-for-woocommerce' ); ?></span>
			<strong><?php echo esc_html( AdminUi::money( $ext_sia_totals['value'] ) ); ?></strong>
			<?php /* translators: %s: date */ ?>
			<small><?php echo esc_html( ! empty( $ext_sia_report['live'] ) ? __( 'Stock now', 'stock-audit-for-woocommerce' ) : sprintf( __( 'At the end of %s', 'stock-audit-for-woocommerce' ), $ext_sia_report['date'] ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Value at retail', 'stock-audit-for-woocommerce' ); ?></span>
			<strong><?php echo esc_html( AdminUi::money( $ext_sia_totals['retail'] ) ); ?></strong>
			<?php /* translators: %s: amount */ ?>
			<small><?php echo esc_html( sprintf( __( 'Margin in stock: %s', 'stock-audit-for-woocommerce' ), AdminUi::money( (float) $ext_sia_totals['retail'] - (float) $ext_sia_totals['value'] ) ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Units in stock', 'stock-audit-for-woocommerce' ); ?></span>
			<strong><?php echo esc_html( AdminUi::qty( $ext_sia_totals['qty'] ) ); ?></strong>
			<?php /* translators: %d: products */ ?>
			<small><?php echo esc_html( sprintf( _n( '%d product', '%d products', (int) $ext_sia_totals['products'], 'stock-audit-for-woocommerce' ), (int) $ext_sia_totals['products'] ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Without a cost', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Products with no unit cost. They are valued at their selling price so the total is not too low.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong class="<?php echo ! empty( $ext_sia_totals['cost_gaps'] ) ? 'ext-sia-diff ext-sia-diff--down' : ''; ?>"><?php echo esc_html( AdminUi::qty( $ext_sia_totals['cost_gaps'] ) ); ?></strong>
			<?php /* translators: %s: amount */ ?>
			<small><?php echo esc_html( ! empty( $ext_sia_totals['cost_gaps'] ) ? sprintf( __( '%s of the value is at selling price', 'stock-audit-for-woocommerce' ), AdminUi::money( $ext_sia_totals['gap_value'] ) ) : __( 'Every product has a cost', 'stock-audit-for-woocommerce' ) ); ?></small>
		</div>
	</div>
	<?php if ( ! empty( $ext_sia_totals['negative'] ) ) : ?>
		<div class="notice notice-warning inline">
			<p>
				<?php
				echo esc_html(
					sprintf(
						/* translators: %d: products */
						_n( '%d product has negative stock; it lowers the totals.', '%d products have negative stock; they lower the totals.', (int) $ext_sia_totals['negative'], 'stock-audit-for-woocommerce' ),
						(int) $ext_sia_totals['negative']
					)
				);
				?>
			</p>
		</div>
	<?php endif; ?>
	<?php AdminUi::exportButtons( 'valuation', array_merge( $ext_sia_filters, array( 'date' => ! empty( $ext_sia_report['live'] ) ? '' : $ext_sia_report['date'] ) ) ); ?>

	<section class="ext-sia-panel-box">
		<?php
		View::adminEcho(
			'admin.reports.group-select',
			array(
				'tab'   => 'valuation',
				'group' => $ext_sia_group,
				'link'  => $ext_sia_link,
			)
		);
		?>
		<table class="widefat striped">
			<thead>
				<tr>
					<td></td>
					<th scope="col" class="num"><?php esc_html_e( 'Products', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Units', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Value at cost', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col" class="num"><?php esc_html_e( 'Value at retail', 'stock-audit-for-woocommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( (array) ( $ext_sia_groups[ $ext_sia_group ] ?? array() ) as $ext_sia_row ) : ?>
					<?php $ext_sia_value = null === $ext_sia_row['key'] ? 'none' : (string) $ext_sia_row['key']; ?>
					<tr>
						<td><a href="<?php echo esc_url( $ext_sia_link( array( $ext_sia_group => $ext_sia_value ) ) ); ?>"><?php echo esc_html( $ext_sia_row['label'] ); ?></a></td>
						<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_row['products'] ) ); ?></td>
						<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_row['qty'] ) ); ?></td>
						<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_row['value'] ) ); ?></td>
						<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_row['retail'] ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				<?php if ( empty( $ext_sia_groups[ $ext_sia_group ] ) ) : ?>
					<tr><td colspan="5"><?php esc_html_e( 'Nothing to show.', 'stock-audit-for-woocommerce' ); ?></td></tr>
				<?php endif; ?>
			</tbody>
		</table>
		<?php if ( 'category' === $ext_sia_group ) : ?>
			<p class="ext-sia-muted"><?php esc_html_e( 'A product in several categories is counted in each.', 'stock-audit-for-woocommerce' ); ?></p>
		<?php endif; ?>
	</section>

	<div class="ext-sia-toolbar">
		<?php /* translators: %d: products */ ?>
		<h3 class="ext-sia-toolbar__title"><?php echo esc_html( sprintf( __( 'Products (%d)', 'stock-audit-for-woocommerce' ), (int) $data['total'] ) ); ?></h3>
		<?php
		$ext_sia_options = array();
		foreach (
			array(
				'value'   => __( 'Value at cost', 'stock-audit-for-woocommerce' ),
				'retail'  => __( 'Value at retail', 'stock-audit-for-woocommerce' ),
				'qty'     => __( 'Stock', 'stock-audit-for-woocommerce' ),
				'product' => __( 'Product', 'stock-audit-for-woocommerce' ),
			) as $ext_sia_key => $ext_sia_label
		) {
			$ext_sia_options[ $ext_sia_key ] = array( $ext_sia_link( array( 'orderby' => 'value' === $ext_sia_key ? '' : $ext_sia_key ) ), $ext_sia_label );
		}
		View::adminEcho(
			'admin.reports.select-go',
			array(
				'id'      => 'ext-sia-valuation-sort',
				'label'   => __( 'Sort', 'stock-audit-for-woocommerce' ),
				'value'   => $ext_sia_filters['orderby'] ?? 'value',
				'options' => $ext_sia_options,
			)
		);
		?>
	</div>
	<table class="widefat striped ext-sia-variance-lines">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Stock', 'stock-audit-for-woocommerce' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Unit cost', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'The unit cost saved on the product\'s last ledger line up to that day.', 'stock-audit-for-woocommerce' ) ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Unit price', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'The selling price saved on the product\'s last ledger line up to that day.', 'stock-audit-for-woocommerce' ) ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Value at cost', 'stock-audit-for-woocommerce' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Value at retail', 'stock-audit-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( (array) $ext_sia_report['rows'] as $ext_sia_row ) : ?>
				<tr>
					<?php View::adminEcho( 'admin.reports.product-cell', $ext_sia_row ); ?>
					<td class="num<?php echo (float) $ext_sia_row['qty'] < 0 ? ' ext-sia-diff ext-sia-diff--down' : ''; ?>"><?php echo esc_html( AdminUi::qty( $ext_sia_row['qty'] ) ); ?></td>
					<td class="num">
						<?php if ( null === $ext_sia_row['unit_cost'] ) : ?>
							<span class="ext-sia-muted"><?php esc_html_e( 'No cost', 'stock-audit-for-woocommerce' ); ?></span>
						<?php else : ?>
							<?php echo esc_html( AdminUi::money( $ext_sia_row['unit_cost'] ) ); ?>
						<?php endif; ?>
					</td>
					<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_row['unit_price'] ) ); ?></td>
					<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_row['value'] ) ); ?><?php echo ! empty( $ext_sia_row['cost_gaps'] ) ? ' *' : ''; ?></td>
					<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_row['retail'] ) ); ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $ext_sia_report['rows'] ) : ?>
				<tr><td colspan="6" class="ext-sia-empty"><?php esc_html_e( 'No products match these filters.', 'stock-audit-for-woocommerce' ); ?></td></tr>
			<?php endif; ?>
		</tbody>
	</table>
	<?php if ( ! empty( $ext_sia_totals['cost_gaps'] ) ) : ?>
		<p class="ext-sia-muted"><?php esc_html_e( '* No cost: valued at the selling price.', 'stock-audit-for-woocommerce' ); ?></p>
	<?php endif; ?>
	<?php
	if ( $data['pages'] > 1 ) {
		AdminUi::pager( $data['paged'], $data['pages'], $data['total'], ReportsPage::SLUG, array_merge( array( 'tab' => 'valuation' ), $ext_sia_filters, array( 'group' => 'location' === $ext_sia_group ? 'location' : '' ) ) );
	}
	?>
</div>

<?php
/**
 * Period report (SPEC 7.1): opening stock, every movement and closing stock
 * for a period, in units and at cost, with what the ledger cannot explain.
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
$ext_sia_link    = function ( array $changes ) use ( $ext_sia_filters, $ext_sia_report, $ext_sia_group ) {
	$args = array_merge(
		$ext_sia_filters,
		array(
			'from'  => $ext_sia_filters['from'] ?? ( $ext_sia_report['from'] ?? '' ),
			'to'    => $ext_sia_filters['to'] ?? ( $ext_sia_report['to'] ?? '' ),
			'group' => 'location' === $ext_sia_group ? 'location' : '',
		),
		$changes
	);
	return ReportsPage::link( 'period', $args );
};
?>
<div class="ext-sia-variance ext-sia-period">
	<form method="get" class="ext-sia-filter-box ext-sia-filter-box--grid">
		<input type="hidden" name="page" value="<?php echo esc_attr( ReportsPage::SLUG ); ?>">
		<input type="hidden" name="tab" value="period">
		<?php foreach ( array( 'all', 'orderby' ) as $ext_sia_key ) : ?>
			<?php if ( ! empty( $ext_sia_filters[ $ext_sia_key ] ) ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $ext_sia_key ); ?>" value="<?php echo esc_attr( $ext_sia_filters[ $ext_sia_key ] ); ?>">
			<?php endif; ?>
		<?php endforeach; ?>
		<?php if ( 'location' === $ext_sia_group ) : ?>
			<input type="hidden" name="group" value="location">
		<?php endif; ?>
		<?php
		View::adminEcho( 'admin.reports.period-fields', $data );
		View::adminEcho( 'admin.reports.category-field', $data );
		View::adminEcho(
			'admin.reports.location-field',
			array(
				'groups'  => $ext_sia_groups['location'] ?? array(),
				'filters' => $ext_sia_filters,
			)
		);
		View::adminEcho( 'admin.reports.form-end', $data );
		?>
	</form>

	<?php if ( $data['error'] ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $data['error'] ); ?></p></div>
	<?php endif; ?>

	<?php
	if ( ! $ext_sia_report ) {
		echo '</div>';
		return;
	}
	$ext_sia_totals    = (array) $ext_sia_report['totals'];
	$ext_sia_movements = (array) $ext_sia_report['movements'];
	// Movement columns that have anything in this period.
	$ext_sia_shown = array();
	$ext_sia_in    = 0.0;
	$ext_sia_out   = 0.0;
	foreach ( $ext_sia_movements as $ext_sia_key => $ext_sia_label ) {
		if ( empty( $ext_sia_totals[ $ext_sia_key ] ) && empty( $ext_sia_totals[ $ext_sia_key . '_value' ] ) ) {
			continue;
		}
		$ext_sia_shown[ $ext_sia_key ] = $ext_sia_label;
		$ext_sia_amount                = (float) ( $ext_sia_totals[ $ext_sia_key ] ?? 0 );
		if ( $ext_sia_amount > 0 ) {
			$ext_sia_in += $ext_sia_amount;
		} else {
			$ext_sia_out += $ext_sia_amount;
		}
	}
	?>
	<div class="ext-sia-tiles" aria-busy="false">
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Opening stock', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Stock just before the first day of the period starts.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong><?php echo esc_html( AdminUi::qty( $ext_sia_totals['opening'] ) ); ?></strong>
			<small><?php echo esc_html( AdminUi::money( $ext_sia_totals['opening_value'] ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Movements', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Everything that changed stock in the period: sales, refunds, receipts, adjustments, counts and transfers.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong><?php echo esc_html( AdminUi::qty( $ext_sia_in + $ext_sia_out, true ) ); ?></strong>
			<?php /* translators: 1: units in, 2: units out */ ?>
			<small><?php echo esc_html( sprintf( __( '%1$s in, %2$s out', 'stock-audit-for-woocommerce' ), AdminUi::qty( $ext_sia_in ), AdminUi::qty( -$ext_sia_out ) ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Closing stock', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Stock at the end of the last day of the period.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong><?php echo esc_html( AdminUi::qty( $ext_sia_totals['closing'] ) ); ?></strong>
			<small><?php echo esc_html( AdminUi::money( $ext_sia_totals['closing_value'] ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Not explained by the ledger', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Closing stock that opening plus movements does not reach, for example a change the ledger did not see or a deleted product. It is shown so every row balances.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong class="<?php echo ! empty( $ext_sia_totals['unexplained'] ) ? 'ext-sia-diff ext-sia-diff--down' : ''; ?>"><?php echo esc_html( AdminUi::qty( $ext_sia_totals['unexplained'], true ) ); ?></strong>
			<small><?php echo ! empty( $ext_sia_totals['unexplained'] ) ? esc_html( AdminUi::money( $ext_sia_totals['unexplained_value'] ) ) : esc_html__( 'Every change is in the ledger', 'stock-audit-for-woocommerce' ); ?></small>
		</div>
	</div>
	<?php if ( ! empty( $ext_sia_totals['cost_gaps'] ) ) : ?>
		<p class="ext-sia-muted"><?php esc_html_e( 'Some products have no cost; they are valued at their selling price.', 'stock-audit-for-woocommerce' ); ?></p>
	<?php endif; ?>
	<?php
	AdminUi::exportButtons(
		'period',
		array_merge(
			$ext_sia_filters,
			array(
				'from' => $ext_sia_report['from'],
				'to'   => $ext_sia_report['to'],
			)
		)
	);
	?>

	<div class="ext-sia-variance__cols">
		<section class="ext-sia-panel-box">
			<h3><?php esc_html_e( 'Opening + movements = closing', 'stock-audit-for-woocommerce' ); ?></h3>
			<table class="widefat striped ext-sia-reconcile">
				<thead>
					<tr>
						<td></td>
						<th scope="col" class="num"><?php esc_html_e( 'Units', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'At cost', 'stock-audit-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Opening stock', 'stock-audit-for-woocommerce' ); ?></th>
						<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_totals['opening'] ) ); ?></td>
						<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_totals['opening_value'] ) ); ?></td>
					</tr>
					<?php foreach ( $ext_sia_shown as $ext_sia_key => $ext_sia_label ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $ext_sia_label ); ?></th>
							<td class="num <?php echo esc_attr( ReportsPage::signClass( $ext_sia_totals[ $ext_sia_key ] ?? 0 ) ); ?>"><?php echo esc_html( AdminUi::qty( $ext_sia_totals[ $ext_sia_key ] ?? 0, true ) ); ?></td>
							<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_totals[ $ext_sia_key . '_value' ] ?? 0 ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					<?php if ( ! empty( $ext_sia_totals['unexplained'] ) || ! empty( $ext_sia_totals['unexplained_value'] ) ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Not explained', 'stock-audit-for-woocommerce' ); ?></th>
							<td class="num <?php echo esc_attr( ReportsPage::signClass( $ext_sia_totals['unexplained'] ) ); ?>"><?php echo esc_html( AdminUi::qty( $ext_sia_totals['unexplained'], true ) ); ?></td>
							<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_totals['unexplained_value'] ) ); ?></td>
						</tr>
					<?php endif; ?>
					<?php if ( ! empty( $ext_sia_totals['revaluation'] ) ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Cost changes', 'stock-audit-for-woocommerce' ); ?></th>
							<td class="num">—</td>
							<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_totals['revaluation'] ) ); ?></td>
						</tr>
					<?php endif; ?>
					<tr class="ext-sia-total">
						<th scope="row"><?php esc_html_e( 'Closing stock', 'stock-audit-for-woocommerce' ); ?></th>
						<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_totals['closing'] ) ); ?></td>
						<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_totals['closing_value'] ) ); ?></td>
					</tr>
				</tbody>
			</table>
		</section>

		<section class="ext-sia-panel-box">
			<?php
			View::adminEcho(
				'admin.reports.group-select',
				array(
					'tab'   => 'period',
					'group' => $ext_sia_group,
					'link'  => $ext_sia_link,
				)
			);
			?>
			<table class="widefat striped">
				<thead>
					<tr>
						<td></td>
						<th scope="col" class="num"><?php esc_html_e( 'Opening', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Closing', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Closing value', 'stock-audit-for-woocommerce' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( (array) ( $ext_sia_groups[ $ext_sia_group ] ?? array() ) as $ext_sia_row ) : ?>
						<?php $ext_sia_value = null === $ext_sia_row['key'] ? 'none' : (string) $ext_sia_row['key']; ?>
						<tr>
							<td><a href="<?php echo esc_url( $ext_sia_link( array( $ext_sia_group => $ext_sia_value ) ) ); ?>"><?php echo esc_html( $ext_sia_row['label'] ); ?></a></td>
							<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_row['opening'] ) ); ?></td>
							<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_row['closing'] ) ); ?></td>
							<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_row['closing_value'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					<?php if ( empty( $ext_sia_groups[ $ext_sia_group ] ) ) : ?>
						<tr><td colspan="4"><?php esc_html_e( 'Nothing to show.', 'stock-audit-for-woocommerce' ); ?></td></tr>
					<?php endif; ?>
				</tbody>
			</table>
			<?php if ( 'category' === $ext_sia_group ) : ?>
				<p class="ext-sia-muted"><?php esc_html_e( 'A product in several categories is counted in each.', 'stock-audit-for-woocommerce' ); ?></p>
			<?php endif; ?>
		</section>
	</div>

	<form method="get" class="ext-sia-toolbar">
		<?php
		foreach ( array_merge(
			array(
				'page' => ReportsPage::SLUG,
				'tab'  => 'period',
			),
			AdminUi::clean( array_diff_key( $ext_sia_filters, array( 'all' => 1 ) ) ),
			array( 'group' => 'location' === $ext_sia_group ? 'location' : '' )
		) as $ext_sia_key => $ext_sia_value ) :
			?>
			<?php if ( '' !== $ext_sia_value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $ext_sia_key ); ?>" value="<?php echo esc_attr( $ext_sia_value ); ?>">
			<?php endif; ?>
		<?php endforeach; ?>
		<?php /* translators: %d: products */ ?>
		<h3 class="ext-sia-toolbar__title"><?php echo esc_html( sprintf( __( 'Products (%d)', 'stock-audit-for-woocommerce' ), (int) $data['total'] ) ); ?></h3>
		<label><input type="checkbox" name="all" value="1" data-submit <?php checked( ! empty( $ext_sia_filters['all'] ) ); ?>> <?php esc_html_e( 'Include products that did not move', 'stock-audit-for-woocommerce' ); ?></label>
		<?php
		$ext_sia_options = array();
		foreach (
			array(
				'closing_value' => __( 'Closing value', 'stock-audit-for-woocommerce' ),
				'movement'      => __( 'Most movement', 'stock-audit-for-woocommerce' ),
				'unexplained'   => __( 'Not explained', 'stock-audit-for-woocommerce' ),
				'opening_value' => __( 'Opening value', 'stock-audit-for-woocommerce' ),
			) as $ext_sia_key => $ext_sia_label
		) {
			$ext_sia_options[ $ext_sia_key ] = array( $ext_sia_link( array( 'orderby' => 'closing_value' === $ext_sia_key ? '' : $ext_sia_key ) ), $ext_sia_label );
		}
		View::adminEcho(
			'admin.reports.select-go',
			array(
				'id'      => 'ext-sia-period-sort',
				'label'   => __( 'Sort', 'stock-audit-for-woocommerce' ),
				'value'   => $ext_sia_filters['orderby'] ?? 'closing_value',
				'options' => $ext_sia_options,
			)
		);
		?>
	</form>
	<table class="widefat striped ext-sia-variance-lines">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Opening', 'stock-audit-for-woocommerce' ); ?></th>
				<?php foreach ( $ext_sia_shown as $ext_sia_label ) : ?>
					<th scope="col" class="num"><?php echo esc_html( $ext_sia_label ); ?></th>
				<?php endforeach; ?>
				<th scope="col" class="num"><?php esc_html_e( 'Not explained', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'The part of this product\'s closing stock that opening plus movements does not explain.', 'stock-audit-for-woocommerce' ) ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Closing', 'stock-audit-for-woocommerce' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Closing value', 'stock-audit-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( (array) $ext_sia_report['rows'] as $ext_sia_row ) : ?>
				<tr>
					<?php View::adminEcho( 'admin.reports.product-cell', $ext_sia_row ); ?>
					<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_row['opening'] ) ); ?></td>
					<?php foreach ( array_keys( $ext_sia_shown ) as $ext_sia_key ) : ?>
						<td class="num <?php echo esc_attr( ReportsPage::signClass( $ext_sia_row[ $ext_sia_key ] ?? 0 ) ); ?>"><?php echo ! empty( $ext_sia_row[ $ext_sia_key ] ) ? esc_html( AdminUi::qty( $ext_sia_row[ $ext_sia_key ], true ) ) : ''; ?></td>
					<?php endforeach; ?>
					<td class="num <?php echo esc_attr( ReportsPage::signClass( $ext_sia_row['unexplained'] ) ); ?>"><?php echo ! empty( $ext_sia_row['unexplained'] ) ? esc_html( AdminUi::qty( $ext_sia_row['unexplained'], true ) ) : ''; ?></td>
					<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_row['closing'] ) ); ?></td>
					<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_row['closing_value'] ) ); ?><?php echo ! empty( $ext_sia_row['cost_gaps'] ) ? ' *' : ''; ?></td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $ext_sia_report['rows'] ) : ?>
				<tr><td colspan="<?php echo (int) ( count( $ext_sia_shown ) + 5 ); ?>" class="ext-sia-empty"><?php esc_html_e( 'No product moved in this period.', 'stock-audit-for-woocommerce' ); ?></td></tr>
			<?php endif; ?>
		</tbody>
	</table>
	<?php
	if ( $data['pages'] > 1 ) {
		AdminUi::pager( $data['paged'], $data['pages'], $data['total'], ReportsPage::SLUG, array_merge( array( 'tab' => 'period' ), $ext_sia_filters, array( 'group' => 'location' === $ext_sia_group ? 'location' : '' ) ) );
	}
	?>
</div>

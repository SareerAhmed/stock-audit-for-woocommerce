<?php
/**
 * Shrinkage dashboard (SPEC 7.5): loss at cost and retail for a date range,
 * the rate against sales, the previous period, a monthly trend and the
 * loss by reason, product, category, staff member and location. Every
 * figure links to the ledger lines behind it.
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
$ext_sia_groups  = $ext_sia_report ? (array) $ext_sia_report['groups'] : array();
$ext_sia_filters = $data['filters'];
$ext_sia_drill   = __( 'Open these ledger lines', 'stock-audit-for-woocommerce' );
?>
<div class="ext-sia-variance ext-sia-shrinkage">
	<form method="get" class="ext-sia-filter-box ext-sia-filter-box--grid">
		<input type="hidden" name="page" value="<?php echo esc_attr( ReportsPage::SLUG ); ?>">
		<input type="hidden" name="tab" value="shrinkage">
		<?php
		View::adminEcho( 'admin.reports.period-fields', $data );
		View::adminEcho( 'admin.reports.category-field', $data );
		?>
		<p class="ext-sia-field">
			<label for="ext-sia-report-reason"><?php esc_html_e( 'Reason', 'stock-audit-for-woocommerce' ); ?></label>
			<select id="ext-sia-report-reason" name="reason" data-submit>
				<option value=""><?php esc_html_e( 'All shrinkage reasons', 'stock-audit-for-woocommerce' ); ?></option>
				<?php foreach ( $data['reasons'] as $ext_sia_reason ) : ?>
					<option value="<?php echo (int) $ext_sia_reason['id']; ?>" <?php selected( (string) ( $ext_sia_filters['reason'] ?? '' ), (string) $ext_sia_reason['id'] ); ?>><?php echo esc_html( $ext_sia_reason['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<p class="ext-sia-field">
			<label for="ext-sia-report-user"><?php esc_html_e( 'Staff member', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Whose changes caused the loss. An undo counts for the person whose change it reverses.', 'stock-audit-for-woocommerce' ) ); ?></label>
			<select id="ext-sia-report-user" name="user" data-submit>
				<option value=""><?php esc_html_e( 'Everyone', 'stock-audit-for-woocommerce' ); ?></option>
				<?php foreach ( (array) ( $ext_sia_groups['user'] ?? array() ) as $ext_sia_user ) : ?>
					<?php $ext_sia_key = $ext_sia_user['key'] ? (string) $ext_sia_user['key'] : 'none'; ?>
					<option value="<?php echo esc_attr( $ext_sia_key ); ?>" <?php selected( (string) ( $ext_sia_filters['user'] ?? '' ), $ext_sia_key ); ?>><?php echo esc_html( $ext_sia_user['label'] ); ?></option>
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
	$ext_sia_totals   = (array) $ext_sia_report['totals'];
	$ext_sia_previous = (array) $ext_sia_report['previous'];
	$ext_sia_nothing  = __( 'No shrinkage in this period.', 'stock-audit-for-woocommerce' );
	if ( null === $ext_sia_previous['change'] ) {
		/* translators: 1: start date, 2: end date */
		$ext_sia_previous_text = sprintf( __( '%1$s to %2$s', 'stock-audit-for-woocommerce' ), $ext_sia_previous['from'], $ext_sia_previous['to'] );
	} else {
		$ext_sia_previous_text = sprintf(
			/* translators: 1: change in percent, 2: rate */
			__( 'This period: %1$s · rate then %2$s', 'stock-audit-for-woocommerce' ),
			( $ext_sia_previous['change'] > 0 ? '+' : '' ) . AdminUi::percent( $ext_sia_previous['change'] ),
			AdminUi::percent( $ext_sia_previous['rate'] )
		);
	}
	?>
	<div class="ext-sia-tiles" aria-busy="false">
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Loss at cost', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Missing stock valued at its unit cost: every unit taken away with a reason marked as shrinkage, count corrections included, less anything undone.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong><a class="ext-sia-drill" href="<?php echo esc_url( $ext_sia_totals['ledger_url'] ); ?>" title="<?php echo esc_attr( $ext_sia_drill ); ?>"><?php echo esc_html( AdminUi::money( $ext_sia_totals['cost'] ) ); ?></a></strong>
			<?php /* translators: %s: units */ ?>
			<small><?php echo esc_html( sprintf( __( '%s units', 'stock-audit-for-woocommerce' ), AdminUi::qty( $ext_sia_totals['units'] ) ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Loss at retail', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'The same missing stock valued at its selling price.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong><a class="ext-sia-drill" href="<?php echo esc_url( $ext_sia_totals['ledger_url'] ); ?>" title="<?php echo esc_attr( $ext_sia_drill ); ?>"><?php echo esc_html( AdminUi::money( $ext_sia_totals['retail'] ) ); ?></a></strong>
			<?php /* translators: %d: ledger lines */ ?>
			<small><?php echo esc_html( sprintf( __( '%d ledger lines', 'stock-audit-for-woocommerce' ), (int) $ext_sia_totals['lines'] ) ); ?></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Shrinkage rate', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Loss at retail as a share of net sales (sales less cancellations and refunds) in the same dates.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong><?php echo esc_html( AdminUi::percent( $ext_sia_report['rate'] ) ); ?></strong>
			<small><?php esc_html_e( 'of net sales', 'stock-audit-for-woocommerce' ); ?> <a class="ext-sia-drill" href="<?php echo esc_url( $ext_sia_report['sales']['ledger_url'] ); ?>" title="<?php echo esc_attr( $ext_sia_drill ); ?>"><?php echo esc_html( AdminUi::money( $ext_sia_report['sales']['retail'] ) ); ?></a></small>
		</div>
		<div class="ext-sia-tile">
			<span><?php esc_html_e( 'Previous period', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Loss at cost in the period of the same length just before, to compare.', 'stock-audit-for-woocommerce' ) ); ?></span>
			<strong><a class="ext-sia-drill" href="<?php echo esc_url( $ext_sia_previous['totals']['ledger_url'] ); ?>" title="<?php echo esc_attr( $ext_sia_drill ); ?>"><?php echo esc_html( AdminUi::money( $ext_sia_previous['totals']['cost'] ) ); ?></a></strong>
			<small><?php echo esc_html( $ext_sia_previous_text ); ?></small>
		</div>
	</div>
	<?php if ( ! empty( $ext_sia_totals['cost_gaps'] ) ) : ?>
		<p class="ext-sia-muted"><?php esc_html_e( '* Some lines have no cost; they are valued at the selling price.', 'stock-audit-for-woocommerce' ); ?></p>
	<?php endif; ?>
	<p class="ext-sia-muted"><?php esc_html_e( 'Click any figure to see the ledger lines behind it. Shrinkage is stock taken away with a reason marked as shrinkage, count corrections included, less anything undone.', 'stock-audit-for-woocommerce' ); ?></p>
	<?php
	AdminUi::exportButtons(
		'shrinkage',
		array_merge(
			$ext_sia_filters,
			array(
				'from' => $ext_sia_report['from'],
				'to'   => $ext_sia_report['to'],
			)
		)
	);
	?>

	<section class="ext-sia-panel-box">
		<h3><?php esc_html_e( 'Loss at cost by month', 'stock-audit-for-woocommerce' ); ?></h3>
		<?php View::adminEcho( 'admin.reports.trend', array( 'months' => (array) $ext_sia_report['trend'] ) ); ?>
		<details class="ext-sia-trend__table">
			<summary><?php esc_html_e( 'Show as a table', 'stock-audit-for-woocommerce' ); ?></summary>
			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Month', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Units', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'At cost', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'At retail', 'stock-audit-for-woocommerce' ); ?></th>
						<th scope="col" class="num"><?php esc_html_e( 'Rate of sales', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Loss at retail as a share of that month\'s net sales.', 'stock-audit-for-woocommerce' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( (array) $ext_sia_report['trend'] as $ext_sia_month ) : ?>
						<tr>
							<td><?php echo esc_html( $ext_sia_month['label'] ); ?></td>
							<td class="num"><?php echo esc_html( AdminUi::qty( $ext_sia_month['units'] ) ); ?></td>
							<td class="num"><a class="ext-sia-drill" href="<?php echo esc_url( $ext_sia_month['ledger_url'] ); ?>" title="<?php echo esc_attr( $ext_sia_drill ); ?>"><?php echo esc_html( AdminUi::money( $ext_sia_month['cost'] ) ); ?></a></td>
							<td class="num"><?php echo esc_html( AdminUi::money( $ext_sia_month['retail'] ) ); ?></td>
							<td class="num"><?php echo esc_html( AdminUi::percent( $ext_sia_month['rate'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</details>
	</section>

	<div class="ext-sia-variance__cols ext-sia-shrinkage__grid">
		<?php
		$ext_sia_tables = array(
			'reason'   => __( 'By reason', 'stock-audit-for-woocommerce' ),
			'product'  => __( 'Top products', 'stock-audit-for-woocommerce' ),
			'category' => __( 'Top categories', 'stock-audit-for-woocommerce' ),
			'user'     => __( 'By staff member', 'stock-audit-for-woocommerce' ),
		);
		if ( count( (array) ( $ext_sia_groups['location'] ?? array() ) ) > 1 ) {
			$ext_sia_tables['location'] = __( 'By location', 'stock-audit-for-woocommerce' );
		}
		foreach ( $ext_sia_tables as $ext_sia_key => $ext_sia_title ) :
			?>
			<section class="ext-sia-panel-box">
				<h3><?php echo esc_html( $ext_sia_title ); ?></h3>
				<table class="widefat striped">
					<thead>
						<tr>
							<td></td>
							<th scope="col" class="num"><?php esc_html_e( 'Units', 'stock-audit-for-woocommerce' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'At cost', 'stock-audit-for-woocommerce' ); ?></th>
							<th scope="col" class="num"><?php esc_html_e( 'At retail', 'stock-audit-for-woocommerce' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( (array) ( $ext_sia_groups[ $ext_sia_key ] ?? array() ) as $ext_sia_row ) : ?>
							<tr>
								<td>
									<?php if ( ! empty( $ext_sia_row['edit_url'] ) ) : ?>
										<a href="<?php echo esc_url( $ext_sia_row['edit_url'] ); ?>"><?php echo esc_html( $ext_sia_row['label'] ); ?></a>
									<?php else : ?>
										<?php echo esc_html( $ext_sia_row['label'] ); ?>
									<?php endif; ?>
									<?php if ( ! empty( $ext_sia_row['sku'] ) ) : ?>
										<div class="ext-sia-muted"><?php echo esc_html( $ext_sia_row['sku'] ); ?></div>
									<?php endif; ?>
								</td>
								<td class="num"><a class="ext-sia-drill" href="<?php echo esc_url( $ext_sia_row['ledger_url'] ); ?>" title="<?php echo esc_attr( $ext_sia_drill ); ?>"><?php echo esc_html( AdminUi::qty( $ext_sia_row['units'] ) ); ?></a></td>
								<td class="num"><a class="ext-sia-drill" href="<?php echo esc_url( $ext_sia_row['ledger_url'] ); ?>" title="<?php echo esc_attr( $ext_sia_drill ); ?>"><?php echo esc_html( AdminUi::money( $ext_sia_row['cost'] ) ); ?></a><?php echo ! empty( $ext_sia_row['cost_gaps'] ) ? ' *' : ''; ?></td>
								<td class="num"><a class="ext-sia-drill" href="<?php echo esc_url( $ext_sia_row['ledger_url'] ); ?>" title="<?php echo esc_attr( $ext_sia_drill ); ?>"><?php echo esc_html( AdminUi::money( $ext_sia_row['retail'] ) ); ?></a></td>
							</tr>
						<?php endforeach; ?>
						<?php if ( empty( $ext_sia_groups[ $ext_sia_key ] ) ) : ?>
							<tr><td colspan="4" class="ext-sia-muted"><?php echo esc_html( $ext_sia_nothing ); ?></td></tr>
						<?php endif; ?>
					</tbody>
				</table>
			</section>
		<?php endforeach; ?>
	</div>
	<p class="ext-sia-muted"><?php esc_html_e( 'A category includes its sub-categories; a product in several categories is counted in each. Variations are shown under their product.', 'stock-audit-for-woocommerce' ); ?></p>
</div>

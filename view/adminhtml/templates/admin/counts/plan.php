<?php
/**
 * ABC cycle count plan (SPEC 7.3).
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
if ( ! $data['plan'] ) {
	echo '<div class="notice notice-error inline"><p>' . esc_html( $data['error'] ? $data['error'] : __( 'The cycle count plan could not be loaded.', 'stock-audit-for-woocommerce' ) ) . '</p></div>';
	return;
}
$ext_sia_plan    = (array) $data['plan']['plan'];
$ext_sia_summary = (array) ( $data['plan']['summary'] ?? array() );
$ext_sia_due     = (int) ( $data['plan']['due_now'] ?? 0 );
$ext_sia_next    = (string) ( $data['plan']['next_run'] ?? '' );
$ext_sia_c_share = max( 0, 100 - (int) $ext_sia_plan['a_share'] - (int) $ext_sia_plan['b_share'] );
?>
<div class="ext-sia-panel-box ext-sia-cycle-plan">
	<p class="ext-sia-intro"><?php esc_html_e( 'Products are split by sales value over the look-back period. Group A is the few products that make most of your sales, so they are counted most often. Each day the plan opens one cycle count with the products that are due.', 'stock-audit-for-woocommerce' ); ?></p>
	<form data-rest="POST /ext-sia/v1/cycle-plan" data-success="<?php esc_attr_e( 'Plan saved.', 'stock-audit-for-woocommerce' ); ?>" novalidate>
		<div class="ext-sia-form-error"></div>
		<table class="widefat ext-sia-abc">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Group', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'A: the few products that make most of your sales. B: the next ones. C: the rest and products with no sales.', 'stock-audit-for-woocommerce' ) ); ?></th>
					<th scope="col"><?php esc_html_e( 'Share of sales value', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'How much of the sales value over the look-back period a group covers, starting with the best sellers.', 'stock-audit-for-woocommerce' ) ); ?></th>
					<th scope="col"><?php esc_html_e( 'Count every … days', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Days between two counts of the same product in this group.', 'stock-audit-for-woocommerce' ) ); ?></th>
					<th scope="col"><?php esc_html_e( 'Products', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Due now', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Products in the group whose last count is older than its number of days. Products already in an open count are not due.', 'stock-audit-for-woocommerce' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( array( 'A', 'B', 'C' ) as $ext_sia_group ) : ?>
					<?php $ext_sia_key = strtolower( $ext_sia_group ); ?>
					<tr>
						<th scope="row"><?php echo esc_html( $ext_sia_group ); ?></th>
						<td>
							<?php if ( 'C' === $ext_sia_group ) : ?>
								<?php
								/* translators: %d: share of sales value left for group C */
								echo esc_html( sprintf( __( 'The rest (%d%%) and products with no sales', 'stock-audit-for-woocommerce' ), $ext_sia_c_share ) );
								?>
							<?php else : ?>
								<?php /* translators: %s: group letter */ ?>
								<label class="screen-reader-text" for="ext-sia-plan-<?php echo esc_attr( $ext_sia_key ); ?>-share"><?php echo esc_html( sprintf( __( 'Group %s share (%%)', 'stock-audit-for-woocommerce' ), $ext_sia_group ) ); ?></label>
								<input type="number" min="1" max="100" class="small-text" id="ext-sia-plan-<?php echo esc_attr( $ext_sia_key ); ?>-share" name="<?php echo esc_attr( $ext_sia_key . '_share' ); ?>" value="<?php echo absint( $ext_sia_plan[ $ext_sia_key . '_share' ] ); ?>" data-type="int"> %
							<?php endif; ?>
						</td>
						<td>
							<?php /* translators: %s: group letter */ ?>
							<label class="screen-reader-text" for="ext-sia-plan-<?php echo esc_attr( $ext_sia_key ); ?>-days"><?php echo esc_html( sprintf( __( 'Group %s: days between counts', 'stock-audit-for-woocommerce' ), $ext_sia_group ) ); ?></label>
							<input type="number" min="1" class="small-text" id="ext-sia-plan-<?php echo esc_attr( $ext_sia_key ); ?>-days" name="<?php echo esc_attr( $ext_sia_key . '_days' ); ?>" value="<?php echo absint( $ext_sia_plan[ $ext_sia_key . '_days' ] ); ?>" data-type="int">
						</td>
						<td><?php echo esc_html( AdminUi::qty( $ext_sia_summary[ $ext_sia_group ]['products'] ?? 0 ) ); ?></td>
						<td><?php echo esc_html( AdminUi::qty( $ext_sia_summary[ $ext_sia_group ]['due'] ?? 0 ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row"><label for="ext-sia-plan-lookback"><?php esc_html_e( 'Sales look-back (days)', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Sales from this many past days decide which group each product is in.', 'stock-audit-for-woocommerce' ) ); ?></label></th>
					<td><input type="number" min="1" class="small-text" id="ext-sia-plan-lookback" name="lookback_days" value="<?php echo (int) $ext_sia_plan['lookback_days']; ?>" data-type="int"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ext-sia-plan-max"><?php esc_html_e( 'Products per daily count', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'The most products the daily cycle count holds. Products due beyond this wait for the next day.', 'stock-audit-for-woocommerce' ) ); ?></label></th>
					<td>
						<input type="number" min="1" class="small-text" id="ext-sia-plan-max" name="max_lines" value="<?php echo (int) $ext_sia_plan['max_lines']; ?>" data-type="int" aria-describedby="ext-sia-plan-max-help">
						<p class="description" id="ext-sia-plan-max-help"><?php esc_html_e( 'Products due beyond this wait for the next day.', 'stock-audit-for-woocommerce' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="ext-sia-plan-run-at"><?php esc_html_e( 'Open the count at (store time)', 'stock-audit-for-woocommerce' ); ?></label></th>
					<td><input type="time" id="ext-sia-plan-run-at" name="run_at" value="<?php echo esc_attr( (string) $ext_sia_plan['run_at'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="ext-sia-plan-assign"><?php esc_html_e( 'Counted by', 'stock-audit-for-woocommerce' ); ?></label></th>
					<td>
						<select id="ext-sia-plan-assign" name="assign_to" data-type="int">
							<option value="0"><?php esc_html_e( 'Anyone who can count', 'stock-audit-for-woocommerce' ); ?></option>
							<?php foreach ( $data['counters'] as $ext_sia_counter ) : ?>
								<option value="<?php echo (int) $ext_sia_counter['id']; ?>" <?php selected( (int) $ext_sia_plan['assign_to'], (int) $ext_sia_counter['id'] ); ?>><?php echo esc_html( $ext_sia_counter['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Blind counts', 'stock-audit-for-woocommerce' ); ?></th>
					<td><label><input type="checkbox" name="blind" value="1" data-type="bool" <?php checked( ! empty( $ext_sia_plan['blind'] ) ); ?>> <?php esc_html_e( 'Blind counts', 'stock-audit-for-woocommerce' ); ?></label></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Run the plan every day', 'stock-audit-for-woocommerce' ); ?></th>
					<td>
						<label><input type="checkbox" name="enabled" value="1" data-type="bool" <?php checked( ! empty( $ext_sia_plan['enabled'] ) ); ?>> <?php esc_html_e( 'Run the plan every day', 'stock-audit-for-woocommerce' ); ?></label>
						<?php if ( $ext_sia_next ) : ?>
							<?php /* translators: %s: date and time */ ?>
							<p class="description"><?php echo esc_html( sprintf( __( 'Next run: %s', 'stock-audit-for-woocommerce' ), AdminUi::dateTime( $ext_sia_next ) ) ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
			</tbody>
		</table>
		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save plan', 'stock-audit-for-woocommerce' ); ?></button>
		</p>
	</form>
	<p>
		<?php /* translators: %d: products due */ ?>
		<button type="button" class="button" data-rest="POST /ext-sia/v1/cycle-plan/run" data-body="{}" data-then="<?php echo esc_attr( 'url:' . CountsPage::link( array( 'count' => '%id%' ) ) ); ?>" data-success="<?php /* translators: %id%: count number, kept as it is */ esc_attr_e( 'Count #%id% was created with the products that are due.', 'stock-audit-for-woocommerce' ); ?>" <?php disabled( ! $ext_sia_due ); ?>><?php echo esc_html( sprintf( __( 'Create a count now (%d due)', 'stock-audit-for-woocommerce' ), $ext_sia_due ) ); ?></button>
	</p>
</div>

<?php
/**
 * New count: kind, what to count, blind mode, who counts, when it opens.
 * Sent by behaviors.js; count-form.js adds the parts that need logic.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See CountsPage::data().
 */

use EXT_SIA\Controllers\Admin\CountsPage;
use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_kinds    = array(
	'full'    => __( 'Full: every product that tracks stock', 'stock-audit-for-woocommerce' ),
	'partial' => __( 'Partial: products matching filters', 'stock-audit-for-woocommerce' ),
	'cycle'   => __( 'Cycle: a list of products', 'stock-audit-for-woocommerce' ),
);
$ext_sia_statuses = array(
	'instock'     => __( 'In stock', 'stock-audit-for-woocommerce' ),
	'outofstock'  => __( 'Out of stock', 'stock-audit-for-woocommerce' ),
	'onbackorder' => __( 'On backorder', 'stock-audit-for-woocommerce' ),
);
$ext_sia_when     = array(
	'now'   => __( 'Now', 'stock-audit-for-woocommerce' ),
	'draft' => __( 'Later, by hand (keep as draft)', 'stock-audit-for-woocommerce' ),
	'later' => __( 'On a set date', 'stock-audit-for-woocommerce' ),
);
?>
<form class="ext-sia-panel-box ext-sia-count-form" data-rest="POST /ext-sia/v1/counts" data-ext-sia-count-form data-then="<?php echo esc_attr( 'url:' . CountsPage::link( array( 'count' => '%id%' ) ) ); ?>" novalidate>
	<div class="ext-sia-form-error"></div>
	<table class="form-table" role="presentation">
		<tbody>
			<tr>
				<th scope="row"><label for="ext-sia-count-title"><?php esc_html_e( 'Title', 'stock-audit-for-woocommerce' ); ?></label></th>
				<td>
					<input type="text" id="ext-sia-count-title" name="title" class="regular-text" aria-describedby="ext-sia-count-title-help">
					<p class="description" id="ext-sia-count-title-help"><?php esc_html_e( 'Leave empty for "Stock count" and today\'s date.', 'stock-audit-for-woocommerce' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'What to count', 'stock-audit-for-woocommerce' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'What to count', 'stock-audit-for-woocommerce' ); ?></legend>
						<?php foreach ( $ext_sia_kinds as $ext_sia_value => $ext_sia_label ) : ?>
							<label class="ext-sia-choice"><input type="radio" name="kind" value="<?php echo esc_attr( $ext_sia_value ); ?>" <?php checked( 'partial', $ext_sia_value ); ?>> <?php echo esc_html( $ext_sia_label ); ?></label><br>
						<?php endforeach; ?>
					</fieldset>
					<p class="description" data-show-if="kind=full">
						<?php
						echo esc_html(
							sprintf(
								/* translators: %s: example */
								__( 'Every product and variation that tracks stock gets a line. %s', 'stock-audit-for-woocommerce' ),
								__( "Variations that use the parent's stock are counted on the parent.", 'stock-audit-for-woocommerce' )
							)
						);
						?>
					</p>
				</td>
			</tr>
			<?php if ( ! empty( $data['locations'] ) ) : ?>
				<tr>
					<th scope="row"><label for="ext-sia-count-location"><?php esc_html_e( 'Location', 'stock-audit-for-woocommerce' ); ?></label></th>
					<td>
						<select id="ext-sia-count-location" name="scope[location]" data-type="int" aria-describedby="ext-sia-count-location-help">
							<option value=""><?php esc_html_e( 'All locations (store total)', 'stock-audit-for-woocommerce' ); ?></option>
							<?php foreach ( (array) $data['locations'] as $ext_sia_location ) : ?>
								<option value="<?php echo (int) $ext_sia_location['id']; ?>"><?php echo esc_html( $ext_sia_location['name'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<p class="description" id="ext-sia-count-location-help"><?php esc_html_e( 'Count one location: only products stocked there, compared with the stock there.', 'stock-audit-for-woocommerce' ); ?></p>
					</td>
				</tr>
			<?php endif; ?>
			<tr data-show-if="kind=partial">
				<th scope="row"><label for="ext-sia-count-category"><?php esc_html_e( 'Categories (with subcategories)', 'stock-audit-for-woocommerce' ); ?></label></th>
				<td>
					<select id="ext-sia-count-category" name="scope[category][]" class="ext-sia-select" multiple data-type="int" data-placeholder="<?php esc_attr_e( 'Any category', 'stock-audit-for-woocommerce' ); ?>">
						<?php foreach ( $data['categories'] as $ext_sia_id => $ext_sia_name ) : ?>
							<option value="<?php echo (int) $ext_sia_id; ?>"><?php echo esc_html( $ext_sia_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr data-show-if="kind=partial">
				<th scope="row"><label for="ext-sia-count-tag"><?php esc_html_e( 'Tags', 'stock-audit-for-woocommerce' ); ?></label></th>
				<td>
					<select id="ext-sia-count-tag" name="scope[tag][]" class="ext-sia-select" multiple data-type="int" data-placeholder="<?php esc_attr_e( 'Any tag', 'stock-audit-for-woocommerce' ); ?>">
						<?php foreach ( $data['tags'] as $ext_sia_id => $ext_sia_name ) : ?>
							<option value="<?php echo (int) $ext_sia_id; ?>"><?php echo esc_html( $ext_sia_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr data-show-if="kind=partial">
				<th scope="row"><?php esc_html_e( 'Stock status', 'stock-audit-for-woocommerce' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Stock status', 'stock-audit-for-woocommerce' ); ?></legend>
						<?php foreach ( $ext_sia_statuses as $ext_sia_value => $ext_sia_label ) : ?>
							<label class="ext-sia-choice"><input type="checkbox" name="scope[stock_status][]" value="<?php echo esc_attr( $ext_sia_value ); ?>"> <?php echo esc_html( $ext_sia_label ); ?></label><br>
						<?php endforeach; ?>
					</fieldset>
				</td>
			</tr>
			<tr data-show-if="kind=partial">
				<th scope="row"><label for="ext-sia-count-sales"><?php esc_html_e( 'By sales', 'stock-audit-for-woocommerce' ); ?></label></th>
				<td>
					<select id="ext-sia-count-sales" name="sales" data-skip="1">
						<option value=""><?php esc_html_e( 'Any', 'stock-audit-for-woocommerce' ); ?></option>
						<option value="best_sellers"><?php esc_html_e( 'Best sellers', 'stock-audit-for-woocommerce' ); ?></option>
						<option value="slow_movers"><?php esc_html_e( 'Slow movers', 'stock-audit-for-woocommerce' ); ?></option>
					</select>
					<span class="ext-sia-inline-fields" data-show-if="sales=best_sellers,slow_movers">
						<label for="ext-sia-count-sales-limit"><?php esc_html_e( 'Products', 'stock-audit-for-woocommerce' ); ?></label>
						<input type="number" min="1" id="ext-sia-count-sales-limit" name="sales_limit" value="50" class="small-text" data-skip="1">
						<label for="ext-sia-count-sales-days"><?php esc_html_e( 'Sales in the last … days', 'stock-audit-for-woocommerce' ); ?></label>
						<input type="number" min="1" id="ext-sia-count-sales-days" name="sales_days" value="90" class="small-text" data-skip="1">
					</span>
				</td>
			</tr>
			<tr data-show-if="kind=partial">
				<th scope="row"><label for="ext-sia-count-random"><?php esc_html_e( 'Random sample size', 'stock-audit-for-woocommerce' ); ?></label></th>
				<td>
					<input type="number" min="0" id="ext-sia-count-random" name="scope[random]" class="small-text" data-type="int" aria-describedby="ext-sia-count-random-help">
					<p class="description" id="ext-sia-count-random-help"><?php esc_html_e( 'Empty: every matching product.', 'stock-audit-for-woocommerce' ); ?></p>
				</td>
			</tr>
			<tr data-show-if="kind=partial,cycle">
				<th scope="row">
					<span data-show-if="kind=partial"><?php esc_html_e( 'Only these products (optional)', 'stock-audit-for-woocommerce' ); ?></span>
					<span data-show-if="kind=cycle"><?php esc_html_e( 'Products to count', 'stock-audit-for-woocommerce' ); ?></span>
				</th>
				<td class="ext-sia-form-adders">
					<?php
					View::adminEcho(
						'admin.parts.product-adder',
						array(
							'id'    => 'ext-sia-count-products',
							'label' => __( 'Add a product', 'stock-audit-for-woocommerce' ),
						)
					);
					?>
					<ul class="ext-sia-chip-list" data-ext-sia-chips></ul>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Blind count', 'stock-audit-for-woocommerce' ); ?></th>
				<td>
					<label><input type="checkbox" name="blind" value="1" data-type="bool" checked aria-describedby="ext-sia-count-blind-help"> <?php esc_html_e( 'Blind count', 'stock-audit-for-woocommerce' ); ?></label>
					<p class="description" id="ext-sia-count-blind-help"><?php esc_html_e( 'Counters do not see the expected quantity, on screen or on paper.', 'stock-audit-for-woocommerce' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="ext-sia-count-assign"><?php esc_html_e( 'Counted by', 'stock-audit-for-woocommerce' ); ?></label></th>
				<td>
					<select id="ext-sia-count-assign" name="assign_to" data-type="int" aria-describedby="ext-sia-count-assign-help">
						<option value="0"><?php esc_html_e( 'Anyone who can count', 'stock-audit-for-woocommerce' ); ?></option>
						<?php foreach ( $data['counters'] as $ext_sia_counter ) : ?>
							<option value="<?php echo (int) $ext_sia_counter['id']; ?>"><?php echo esc_html( $ext_sia_counter['name'] ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description" id="ext-sia-count-assign-help"><?php esc_html_e( 'Sections can be assigned to different people after the count is created.', 'stock-audit-for-woocommerce' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Open for counting', 'stock-audit-for-woocommerce' ); ?></th>
				<td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Open for counting', 'stock-audit-for-woocommerce' ); ?></legend>
						<?php foreach ( $ext_sia_when as $ext_sia_value => $ext_sia_label ) : ?>
							<label class="ext-sia-choice"><input type="radio" name="when" value="<?php echo esc_attr( $ext_sia_value ); ?>" data-skip="1" <?php checked( 'now', $ext_sia_value ); ?>> <?php echo esc_html( $ext_sia_label ); ?></label><br>
						<?php endforeach; ?>
					</fieldset>
					<p data-show-if="when=later">
						<label for="ext-sia-count-scheduled"><?php esc_html_e( 'Opens on (store time)', 'stock-audit-for-woocommerce' ); ?></label><br>
						<input type="datetime-local" id="ext-sia-count-scheduled" name="scheduled_for" aria-describedby="ext-sia-count-scheduled-help">
						<span class="description" id="ext-sia-count-scheduled-help"><?php esc_html_e( 'The assigned staff get an email when it opens.', 'stock-audit-for-woocommerce' ); ?></span>
					</p>
				</td>
			</tr>
		</tbody>
	</table>
	<p class="submit">
		<button type="submit" class="button button-primary" data-label-now="<?php esc_attr_e( 'Create and open', 'stock-audit-for-woocommerce' ); ?>" data-label-later="<?php esc_attr_e( 'Create', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Create and open', 'stock-audit-for-woocommerce' ); ?></button>
	</p>
</form>

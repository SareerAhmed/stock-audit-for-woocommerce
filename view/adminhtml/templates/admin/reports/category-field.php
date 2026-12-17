<?php
/**
 * Category select of a report filter form.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data categories, filters.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p class="ext-sia-field">
	<label for="ext-sia-report-category"><?php esc_html_e( 'Category', 'stock-audit-for-woocommerce' ); ?></label>
	<select id="ext-sia-report-category" name="category" data-submit>
		<option value=""><?php esc_html_e( 'All categories', 'stock-audit-for-woocommerce' ); ?></option>
		<?php foreach ( $data['categories'] as $ext_sia_id => $ext_sia_name ) : ?>
			<option value="<?php echo (int) $ext_sia_id; ?>" <?php selected( (string) ( $data['filters']['category'] ?? '' ), (string) $ext_sia_id ); ?>><?php echo esc_html( $ext_sia_name ); ?></option>
		<?php endforeach; ?>
	</select>
</p>

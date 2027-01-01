<?php
/**
 * Stock by location in a product's or variation's inventory section
 * (BUILD-PLAN 5.22). Changing a location moves stock between it and the
 * default location; the stock quantity above stays the total.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See ProductLocationsController::fieldData().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="options_group ext-sia-location-fields form-row form-row-full" id="<?php echo esc_attr( $data['id'] ); ?>">
	<p class="form-field">
		<strong><?php esc_html_e( 'Stock by location', 'stock-audit-for-woocommerce' ); ?></strong>
		<span class="description">
			<?php esc_html_e( 'Changing a location moves stock between it and the default location; the stock quantity stays the total. Save the product to apply.', 'stock-audit-for-woocommerce' ); ?>
			<a href="<?php echo esc_url( $data['locations'] ); ?>"><?php esc_html_e( 'Manage locations', 'stock-audit-for-woocommerce' ); ?></a>
		</span>
	</p>
	<p class="form-field">
		<label><?php echo esc_html( $data['default'] ); ?><?php echo \EXT_SIA\Controllers\Admin\AdminUi::tipHtml( __( 'Stock that is not at any other location. Sales, refunds and changes made outside Stock Audit go here.', 'stock-audit-for-woocommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- tipHtml() escapes. ?></label>
		<span class="ext-sia-location-default"><?php echo esc_html( wc_format_decimal( $data['default_qty'], false, true ) ); ?></span>
	</p>
	<?php foreach ( $data['rows'] as $ext_sia_row ) : ?>
		<?php
		$ext_sia_field = $data['name'] . '[' . (int) $ext_sia_row['id'] . ']';
		$ext_sia_input = $data['id'] . '-' . (int) $ext_sia_row['id'];
		$ext_sia_qty   = wc_format_decimal( $ext_sia_row['qty'], false, true );
		?>
		<p class="form-field">
			<label for="<?php echo esc_attr( $ext_sia_input ); ?>"><?php echo esc_html( $ext_sia_row['name'] ); ?></label>
			<input type="number" class="short" min="0" step="any" id="<?php echo esc_attr( $ext_sia_input ); ?>" name="<?php echo esc_attr( $ext_sia_field . '[qty]' ); ?>" value="<?php echo esc_attr( $ext_sia_qty ); ?>">
			<input type="hidden" name="<?php echo esc_attr( $ext_sia_field . '[was]' ); ?>" value="<?php echo esc_attr( $ext_sia_qty ); ?>">
		</p>
	<?php endforeach; ?>
</div>

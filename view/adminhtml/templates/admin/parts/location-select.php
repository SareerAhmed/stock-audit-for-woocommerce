<?php
/**
 * Location select for adjustments and counts. Only shown when an
 * integration (Multi Locations) provides locations.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data locations, id, name, value, empty, help.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( empty( $data['locations'] ) ) {
	return;
}
?>
<p class="ext-sia-field">
	<label for="<?php echo esc_attr( $data['id'] ); ?>"><?php esc_html_e( 'Location', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Where the change happens. Each product\'s default location is the stock that is not at any other location.', 'stock-audit-for-woocommerce' ) ); ?></label>
	<select id="<?php echo esc_attr( $data['id'] ); ?>" name="<?php echo esc_attr( $data['name'] ?? 'location' ); ?>" data-type="int">
		<option value=""><?php echo esc_html( ! empty( $data['empty'] ) ? $data['empty'] : __( "Each product's default location", 'stock-audit-for-woocommerce' ) ); ?></option>
		<?php foreach ( (array) $data['locations'] as $ext_sia_location ) : ?>
			<option value="<?php echo (int) $ext_sia_location['id']; ?>" <?php selected( (string) ( $data['value'] ?? '' ), (string) $ext_sia_location['id'] ); ?>><?php echo esc_html( $ext_sia_location['name'] ); ?></option>
		<?php endforeach; ?>
	</select>
	<?php if ( ! empty( $data['help'] ) ) : ?>
		<span class="description"><?php echo esc_html( $data['help'] ); ?></span>
	<?php endif; ?>
</p>

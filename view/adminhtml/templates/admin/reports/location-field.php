<?php
/**
 * Location select of a report filter form, shown only when there is more
 * than one location (or one is picked).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data groups (location groups of the report), filters.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_groups = (array) $data['groups'];
$ext_sia_value  = (string) ( $data['filters']['location'] ?? '' );
if ( count( $ext_sia_groups ) < 2 && '' === $ext_sia_value ) {
	return;
}
?>
<p class="ext-sia-field">
	<label for="ext-sia-report-location"><?php esc_html_e( 'Location', 'stock-audit-for-woocommerce' ); ?></label>
	<select id="ext-sia-report-location" name="location" data-submit>
		<option value=""><?php esc_html_e( 'All locations', 'stock-audit-for-woocommerce' ); ?></option>
		<?php foreach ( $ext_sia_groups as $ext_sia_group ) : ?>
			<?php $ext_sia_key = null === $ext_sia_group['key'] ? 'none' : (string) $ext_sia_group['key']; ?>
			<option value="<?php echo esc_attr( $ext_sia_key ); ?>" <?php selected( $ext_sia_value, $ext_sia_key ); ?>><?php echo esc_html( $ext_sia_group['label'] ); ?></option>
		<?php endforeach; ?>
	</select>
</p>

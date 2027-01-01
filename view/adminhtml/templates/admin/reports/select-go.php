<?php
/**
 * A select whose options are links (group by, sort).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data id, label, hide_label, value, options (value => [url, label]).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<span class="ext-sia-field ext-sia-field--inline">
	<label for="<?php echo esc_attr( $data['id'] ); ?>"<?php echo ! empty( $data['hide_label'] ) ? ' class="screen-reader-text"' : ''; ?>><?php echo esc_html( $data['label'] ); ?></label>
	<select id="<?php echo esc_attr( $data['id'] ); ?>" data-go>
		<?php foreach ( $data['options'] as $ext_sia_value => $ext_sia_option ) : ?>
			<option value="<?php echo esc_url( $ext_sia_option[0] ); ?>" <?php selected( (string) $data['value'], (string) $ext_sia_value ); ?>><?php echo esc_html( $ext_sia_option[1] ); ?></option>
		<?php endforeach; ?>
	</select>
</span>

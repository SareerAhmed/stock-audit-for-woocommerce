<?php
/**
 * Reason, note and photo fields under a stock quantity (product and variation).
 *
 * Hidden until the stock quantity changes (product-reason.js).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data context, names (reason, note, photo), reasons, required, allow_photo, loop.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ext_sia_is_variation = null !== $data['loop'];
$ext_sia_suffix       = $ext_sia_is_variation ? '-' . (int) $data['loop'] : '';
$ext_sia_wrapper      = $ext_sia_is_variation ? 'form-row form-row-full' : 'options_group';
?>
<div class="ext-sia-reason <?php echo esc_attr( $ext_sia_wrapper ); ?>" data-context="<?php echo esc_attr( $data['context'] ); ?>" data-required="<?php echo $data['required'] ? '1' : '0'; ?>"<?php echo $ext_sia_is_variation ? ' data-loop="' . esc_attr( (string) (int) $data['loop'] ) . '"' : ''; ?> hidden>
	<p class="form-field ext-sia-reason__field">
		<label for="ext-sia-reason<?php echo esc_attr( $ext_sia_suffix ); ?>">
			<?php esc_html_e( 'Reason for stock change', 'stock-audit-for-woocommerce' ); ?>
			<?php if ( $data['required'] ) : ?>
				<span class="ext-sia-reason__required" aria-hidden="true">*</span>
			<?php endif; ?>
		</label>
		<select id="ext-sia-reason<?php echo esc_attr( $ext_sia_suffix ); ?>" name="<?php echo esc_attr( $data['names']['reason'] ); ?>" class="ext-sia-reason__select"<?php echo $data['required'] ? ' aria-required="true"' : ''; ?>>
			<option value=""><?php esc_html_e( 'Choose a reason…', 'stock-audit-for-woocommerce' ); ?></option>
			<?php foreach ( $data['reasons'] as $ext_sia_reason ) : ?>
				<option value="<?php echo esc_attr( (string) $ext_sia_reason['id'] ); ?>" data-direction="<?php echo esc_attr( $ext_sia_reason['direction'] ); ?>" data-note="<?php echo $ext_sia_reason['note_required'] ? '1' : '0'; ?>" data-photo="<?php echo $ext_sia_reason['photo_required'] ? '1' : '0'; ?>"><?php echo esc_html( $ext_sia_reason['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p class="form-field ext-sia-reason__field">
		<label for="ext-sia-reason-note<?php echo esc_attr( $ext_sia_suffix ); ?>"><?php esc_html_e( 'Note', 'stock-audit-for-woocommerce' ); ?></label>
		<textarea id="ext-sia-reason-note<?php echo esc_attr( $ext_sia_suffix ); ?>" name="<?php echo esc_attr( $data['names']['note'] ); ?>" class="ext-sia-reason__note" rows="2" maxlength="1000"></textarea>
	</p>
	<?php if ( $data['allow_photo'] ) : ?>
		<p class="form-field ext-sia-reason__field ext-sia-reason__photo">
			<label><?php esc_html_e( 'Photo', 'stock-audit-for-woocommerce' ); ?></label>
			<input type="hidden" name="<?php echo esc_attr( $data['names']['photo'] ); ?>" class="ext-sia-reason__photo-id" value="" />
			<button type="button" class="button ext-sia-reason__photo-add"><?php esc_html_e( 'Add photo', 'stock-audit-for-woocommerce' ); ?></button>
			<span class="ext-sia-reason__photo-name"></span>
			<button type="button" class="button-link ext-sia-reason__photo-remove" hidden><?php esc_html_e( 'Remove', 'stock-audit-for-woocommerce' ); ?></button>
		</p>
	<?php endif; ?>
	<p class="ext-sia-reason__error" role="alert" hidden></p>
</div>

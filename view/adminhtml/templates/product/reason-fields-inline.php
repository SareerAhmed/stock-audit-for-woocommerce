<?php
/**
 * Reason and note fields in quick edit and bulk edit.
 *
 * Shown when the stock field changes (product-reason.js). Reasons that need a
 * photo are not offered here.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data context, names (reason, note), reasons, required.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="inline-edit-col ext-sia-reason ext-sia-reason--inline" data-context="<?php echo esc_attr( $data['context'] ); ?>" data-required="<?php echo $data['required'] ? '1' : '0'; ?>" hidden>
	<label>
		<span class="title"><?php esc_html_e( 'Reason', 'stock-audit-for-woocommerce' ); ?><?php echo $data['required'] ? ' <span class="ext-sia-reason__required" aria-hidden="true">*</span>' : ''; ?></span>
		<span class="input-text-wrap">
			<select name="<?php echo esc_attr( $data['names']['reason'] ); ?>" class="ext-sia-reason__select">
				<option value=""><?php esc_html_e( 'Choose a reason…', 'stock-audit-for-woocommerce' ); ?></option>
				<?php foreach ( $data['reasons'] as $ext_sia_reason ) : ?>
					<option value="<?php echo esc_attr( (string) $ext_sia_reason['id'] ); ?>" data-direction="<?php echo esc_attr( $ext_sia_reason['direction'] ); ?>" data-note="<?php echo $ext_sia_reason['note_required'] ? '1' : '0'; ?>" data-photo="0"><?php echo esc_html( $ext_sia_reason['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</span>
	</label>
	<label>
		<span class="title"><?php esc_html_e( 'Note', 'stock-audit-for-woocommerce' ); ?></span>
		<span class="input-text-wrap">
			<input type="text" name="<?php echo esc_attr( $data['names']['note'] ); ?>" class="ext-sia-reason__note" value="" maxlength="1000" />
		</span>
	</label>
	<p class="ext-sia-reason__error" role="alert" hidden></p>
</div>

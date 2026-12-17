<?php
/**
 * Export menu (SPEC 7.9): one "Export" button that opens a small list of
 * CSV / Excel / PDF buttons. A click queues a background export with these
 * filters, waits for it and starts the download.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data groups (each: report, filters, label), row.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php if ( ! empty( $data['row'] ) ) : ?>
<div class="ext-sia-export-row">
<?php endif; ?>
<div class="ext-sia-export">
	<details class="ext-sia-export__menu">
		<summary class="button"><?php esc_html_e( 'Export', 'stock-audit-for-woocommerce' ); ?><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></summary>
		<div class="ext-sia-export__panel">
			<?php foreach ( (array) $data['groups'] as $ext_sia_group ) : ?>
				<div class="ext-sia-export-links" data-filters="<?php echo esc_attr( (string) wp_json_encode( (object) $ext_sia_group['filters'] ) ); ?>">
					<span class="ext-sia-export__label"><?php echo esc_html( $ext_sia_group['label'] ); ?></span>
					<span class="ext-sia-export__buttons">
						<?php
						foreach ( array(
							'csv'  => 'CSV',
							'xlsx' => 'Excel',
							'pdf'  => 'PDF',
						) as $ext_sia_format => $ext_sia_name ) :
							?>
							<button type="button" class="button button-small" data-export="<?php echo esc_attr( $ext_sia_group['report'] . ':' . $ext_sia_format ); ?>"><?php echo esc_html( $ext_sia_name ); ?></button>
						<?php endforeach; ?>
					</span>
				</div>
			<?php endforeach; ?>
		</div>
	</details>
	<span class="ext-sia-muted ext-sia-export__status" data-export-status aria-live="polite"></span>
</div>
<?php if ( ! empty( $data['row'] ) ) : ?>
</div>
<?php endif; ?>

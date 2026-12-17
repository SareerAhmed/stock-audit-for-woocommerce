<?php
/**
 * CSV / Excel / PDF export buttons (SPEC 7.9). A click queues a background
 * export with these filters, waits for it and starts the download.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data report, filters, label.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="ext-sia-export-links" data-filters="<?php echo esc_attr( (string) wp_json_encode( (object) $data['filters'] ) ); ?>">
	<span><?php echo esc_html( $data['label'] ); ?></span>
	<?php
	foreach ( array(
		'csv'  => 'CSV',
		'xlsx' => 'Excel',
		'pdf'  => 'PDF',
	) as $ext_sia_format => $ext_sia_name ) :
		?>
		<button type="button" class="button" data-export="<?php echo esc_attr( $data['report'] . ':' . $ext_sia_format ); ?>"><?php echo esc_html( $ext_sia_name ); ?></button>
	<?php endforeach; ?>
	<span class="ext-sia-muted" data-export-status aria-live="polite"></span>
</div>

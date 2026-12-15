<?php
/**
 * Stock Audit section on WooCommerce → Status (rendered by StatusReport).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data facts (key => [ label, value, export value, warning ]).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<table class="wc_status_table widefat" cellspacing="0" id="status-stock-audit">
	<thead>
		<tr>
			<th colspan="3" data-export-label="Stock Audit for WooCommerce"><h2><?php esc_html_e( 'Stock Audit for WooCommerce', 'stock-audit-for-woocommerce' ); ?></h2></th>
		</tr>
	</thead>
	<tbody>
		<?php foreach ( $data['facts'] as $ext_sia_key => $ext_sia_fact ) : ?>
			<tr>
				<td data-export-label="<?php echo esc_attr( $ext_sia_fact[0] ); ?>"><?php echo esc_html( $ext_sia_fact[0] ); ?>:</td>
				<td class="help">&nbsp;</td>
				<td>
					<?php if ( $ext_sia_fact[3] ) : ?>
						<mark class="error"><span class="dashicons dashicons-warning"></span> <?php echo esc_html( $ext_sia_fact[1] ); ?></mark>
					<?php else : ?>
						<?php echo esc_html( $ext_sia_fact[1] ); ?>
					<?php endif; ?>
				</td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>

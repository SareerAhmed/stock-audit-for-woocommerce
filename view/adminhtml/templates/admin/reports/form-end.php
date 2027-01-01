<?php
/**
 * Buttons at the end of a report filter form.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data tab.
 */

use EXT_SIA\Controllers\Admin\ReportsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<p class="ext-sia-field ext-sia-field--buttons">
	<button type="submit" class="button"><?php esc_html_e( 'Apply filters', 'stock-audit-for-woocommerce' ); ?></button>
	<a class="button-link" href="<?php echo esc_url( ReportsPage::link( $data['tab'] ) ); ?>"><?php esc_html_e( 'Clear', 'stock-audit-for-woocommerce' ); ?></a>
</p>

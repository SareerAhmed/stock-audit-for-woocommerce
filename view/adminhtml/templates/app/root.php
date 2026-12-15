<?php
/**
 * Mount point for a React admin page (BUILD-PLAN N1, N10).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data page (string), title (string), built (bool).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ext-sia-app">
	<h1 class="wp-heading-inline"><?php echo esc_html( $data['title'] ); ?></h1>
	<hr class="wp-header-end">
	<?php if ( empty( $data['built'] ) ) : ?>
		<div class="notice notice-error inline">
			<p><?php esc_html_e( 'The Stock Audit screens are missing their script files. Reinstall the plugin, or run "npm run build" in a development copy.', 'stock-audit-for-woocommerce' ); ?></p>
		</div>
	<?php endif; ?>
	<div id="ext-sia-admin-root" data-page="<?php echo esc_attr( $data['page'] ); ?>">
		<p class="ext-sia-app__loading"><?php esc_html_e( 'Loading…', 'stock-audit-for-woocommerce' ); ?></p>
	</div>
	<noscript><p><?php esc_html_e( 'This screen needs JavaScript.', 'stock-audit-for-woocommerce' ); ?></p></noscript>
</div>

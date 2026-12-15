<?php
/**
 * Full-screen count shell (React `count` bundle).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data built (bool).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="ext-sia-count-shell">
	<?php if ( empty( $data['built'] ) ) : ?>
		<div class="notice notice-error inline">
			<p><?php esc_html_e( 'The count screen is missing its script files. Reinstall the plugin, or run "npm run build" in a development copy.', 'stock-audit-for-woocommerce' ); ?></p>
		</div>
	<?php endif; ?>
	<div id="ext-sia-count-root">
		<p class="ext-sia-count-loading"><?php esc_html_e( 'Loading…', 'stock-audit-for-woocommerce' ); ?></p>
	</div>
	<noscript><p><?php esc_html_e( 'The count screen needs JavaScript.', 'stock-audit-for-woocommerce' ); ?></p></noscript>
</div>

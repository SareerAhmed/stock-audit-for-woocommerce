<?php
/**
 * "Stock movements" box on the order screen (SPEC 7.1).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data lines, ledger_url.
 */

use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="ext-sia-panel">
	<?php
	View::adminEcho(
		'product.ledger-rows',
		array(
			'lines'        => $data['lines'],
			'show_product' => true,
			'empty'        => __( 'This order has not changed any stock yet.', 'stock-audit-for-woocommerce' ),
		)
	);
	?>
	<?php if ( $data['lines'] ) : ?>
		<p><a href="<?php echo esc_url( $data['ledger_url'] ); ?>"><?php esc_html_e( 'Open in Stock Ledger', 'stock-audit-for-woocommerce' ); ?></a></p>
	<?php endif; ?>
</div>

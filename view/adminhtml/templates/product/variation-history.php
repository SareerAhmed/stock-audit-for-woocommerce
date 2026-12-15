<?php
/**
 * Latest stock changes of one variation, inside its panel.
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
<div class="ext-sia-panel ext-sia-panel--variation form-row form-row-full">
	<details>
		<summary><?php esc_html_e( 'Stock history of this variation', 'stock-audit-for-woocommerce' ); ?></summary>
		<?php
		View::adminEcho(
			'product.ledger-rows',
			array(
				'lines'        => $data['lines'],
				'show_product' => false,
				'empty'        => __( 'No stock changes recorded for this variation yet.', 'stock-audit-for-woocommerce' ),
			)
		);
		?>
		<p><a href="<?php echo esc_url( $data['ledger_url'] ); ?>"><?php esc_html_e( 'Open full history in Stock Ledger', 'stock-audit-for-woocommerce' ); ?></a></p>
	</details>
</div>

<?php
/**
 * Stock Adjustments page (SPEC 7.2).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See AdjustmentsPage::data().
 */

use EXT_SIA\Controllers\Admin\AdjustmentsPage;
use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ext-sia-page ext-sia-adjustments-page">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Stock Adjustments', 'stock-audit-for-woocommerce' ); ?></h1>
	<hr class="wp-header-end">
	<p class="description"><?php esc_html_e( 'Change stock for any number of products with one reason, receive goods, approve held adjustments and undo applied ones. Every change is written to the stock ledger.', 'stock-audit-for-woocommerce' ); ?></p>
	<nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php esc_attr_e( 'Stock Adjustments', 'stock-audit-for-woocommerce' ); ?>">
		<?php foreach ( AdjustmentsPage::tabs() as $ext_sia_tab => $ext_sia_label ) : ?>
			<a href="<?php echo esc_url( AdjustmentsPage::link( $ext_sia_tab ) ); ?>" class="nav-tab<?php echo $ext_sia_tab === $data['tab'] ? ' nav-tab-active' : ''; ?>"<?php echo $ext_sia_tab === $data['tab'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $ext_sia_label ); ?></a>
		<?php endforeach; ?>
	</nav>
	<div class="ext-sia-tab-body">
		<?php
		if ( 'transfer' === $data['tab'] ) {
			View::adminEcho( 'admin.adjustments.transfer', $data );
		} elseif ( 'history' === $data['tab'] ) {
			View::adminEcho( 'admin.adjustments.list', $data );
		} else {
			View::adminEcho( 'admin.adjustments.form', $data );
		}
		?>
	</div>
</div>

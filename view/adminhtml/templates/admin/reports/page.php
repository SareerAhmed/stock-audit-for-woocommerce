<?php
/**
 * Stock Reports page: shrinkage, count variance, period report and stock
 * valuation tabs.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See ReportsPage::data().
 */

use EXT_SIA\Controllers\Admin\ReportsPage;
use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ext-sia-page ext-sia-reports-page">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Stock Reports', 'stock-audit-for-woocommerce' ); ?></h1>
	<hr class="wp-header-end">
	<nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php esc_attr_e( 'Stock Reports', 'stock-audit-for-woocommerce' ); ?>">
		<?php foreach ( ReportsPage::tabs() as $ext_sia_tab => $ext_sia_label ) : ?>
			<a href="<?php echo esc_url( ReportsPage::link( $ext_sia_tab ) ); ?>" class="nav-tab<?php echo $ext_sia_tab === $data['tab'] ? ' nav-tab-active' : ''; ?>"<?php echo $ext_sia_tab === $data['tab'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $ext_sia_label ); ?></a>
		<?php endforeach; ?>
	</nav>
	<div class="ext-sia-tab-body">
		<p class="ext-sia-intro"><?php echo esc_html( ReportsPage::intro( $data['tab'] ) ); ?></p>
		<?php View::adminEcho( 'admin.reports.' . $data['tab'], $data ); ?>
	</div>
</div>

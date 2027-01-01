<?php
/**
 * Stock Counts page (SPEC 7.3): list, new count and cycle plan tabs.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See CountsPage::data().
 */

use EXT_SIA\Controllers\Admin\CountsPage;
use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ext-sia-page ext-sia-counts-page">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Stock Counts', 'stock-audit-for-woocommerce' ); ?></h1>
	<hr class="wp-header-end">
	<p class="description"><?php esc_html_e( 'Build full, partial and cycle counts, assign them to staff, count on a phone or on paper, review recounts and apply the result. An applied count can be undone at any time.', 'stock-audit-for-woocommerce' ); ?></p>
	<nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php esc_attr_e( 'Stock Counts', 'stock-audit-for-woocommerce' ); ?>">
		<?php foreach ( CountsPage::tabs() as $ext_sia_tab => $ext_sia_label ) : ?>
			<a href="<?php echo esc_url( CountsPage::link( array( 'tab' => $ext_sia_tab ) ) ); ?>" class="nav-tab<?php echo $ext_sia_tab === $data['tab'] ? ' nav-tab-active' : ''; ?>"<?php echo $ext_sia_tab === $data['tab'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $ext_sia_label ); ?></a>
		<?php endforeach; ?>
	</nav>
	<div class="ext-sia-tab-body">
		<?php
		$ext_sia_views = array(
			'counts' => 'admin.counts.list',
			'new'    => 'admin.counts.form',
			'plan'   => 'admin.counts.plan',
		);
		View::adminEcho( $ext_sia_views[ $data['tab'] ], $data );
		?>
	</div>
</div>

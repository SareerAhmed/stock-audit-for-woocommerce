<?php
/**
 * "Totals" box head with a by category / by location choice, shared by the
 * period report and the stock valuation.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data tab, filters, group (current), link (callable).
 */

use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_link = $data['link'];
?>
<div class="ext-sia-panel-head">
	<h3><?php esc_html_e( 'Totals', 'stock-audit-for-woocommerce' ); ?></h3>
	<?php
	View::adminEcho(
		'admin.reports.select-go',
		array(
			'id'         => 'ext-sia-' . $data['tab'] . '-group',
			'label'      => __( 'Group by', 'stock-audit-for-woocommerce' ),
			'hide_label' => true,
			'value'      => $data['group'],
			'options'    => array(
				'category' => array( $ext_sia_link( array( 'group' => '' ) ), __( 'By category', 'stock-audit-for-woocommerce' ) ),
				'location' => array( $ext_sia_link( array( 'group' => 'location' ) ), __( 'By location', 'stock-audit-for-woocommerce' ) ),
			),
		)
	);
	?>
</div>

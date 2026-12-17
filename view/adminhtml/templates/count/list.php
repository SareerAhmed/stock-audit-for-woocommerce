<?php
/**
 * Stock count page: the counts this person may work on.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data counts (array[]), can_manage, counts_url, list_url, not_found (bool).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ext-sia-count" id="ext-sia-count-root">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Stock count', 'stock-audit-for-woocommerce' ); ?></h1>
	<?php if ( $data['can_manage'] ) : ?>
		<a href="<?php echo esc_url( $data['counts_url'] ); ?>" class="page-title-action"><?php esc_html_e( 'Manage counts', 'stock-audit-for-woocommerce' ); ?></a>
	<?php endif; ?>
	<a href="<?php echo esc_url( $data['list_url'] ); ?>" class="page-title-action"><?php esc_html_e( 'Refresh', 'stock-audit-for-woocommerce' ); ?></a>
	<hr class="wp-header-end">

	<?php if ( $data['not_found'] ) : ?>
		<div class="notice notice-error inline">
			<p><?php esc_html_e( 'This count was not found, or it is not open to you. Pick one of the counts below.', 'stock-audit-for-woocommerce' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( empty( $data['counts'] ) ) : ?>
		<div class="notice notice-info inline">
			<p><?php esc_html_e( 'No count is open for you right now.', 'stock-audit-for-woocommerce' ); ?></p>
		</div>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'Pick a count to start counting.', 'stock-audit-for-woocommerce' ); ?></p>
		<table class="widefat fixed striped ext-sia-count-list">
			<thead>
				<tr>
					<th scope="col" class="column-title"><?php esc_html_e( 'Count', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col" class="column-status"><?php esc_html_e( 'Status', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col" class="column-progress"><?php esc_html_e( 'Progress', 'stock-audit-for-woocommerce' ); ?></th>
					<th scope="col" class="column-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'stock-audit-for-woocommerce' ); ?></span></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $data['counts'] as $ext_sia_count ) : ?>
					<tr>
						<td class="column-title">
							<strong><a class="row-title" href="<?php echo esc_url( $ext_sia_count['url'] ); ?>"><?php echo esc_html( $ext_sia_count['title'] ); ?></a></strong>
						</td>
						<td class="column-status">
							<span class="ext-sia-count-status ext-sia-count-status--<?php echo esc_attr( $ext_sia_count['status'] ); ?>"><?php echo esc_html( $ext_sia_count['label'] ); ?></span>
						</td>
						<td class="column-progress">
							<progress max="<?php echo (int) max( 1, $ext_sia_count['total'] ); ?>" value="<?php echo (int) $ext_sia_count['done']; ?>" aria-hidden="true"></progress>
							<span>
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: counted, 2: all */
										__( '%1$d of %2$d counted', 'stock-audit-for-woocommerce' ),
										$ext_sia_count['done'],
										$ext_sia_count['total']
									)
								);
								?>
							</span>
						</td>
						<td class="column-actions">
							<a class="button button-primary" href="<?php echo esc_url( $ext_sia_count['url'] ); ?>">
								<?php esc_html_e( 'Start counting', 'stock-audit-for-woocommerce' ); ?>
								<span class="screen-reader-text"><?php echo esc_html( $ext_sia_count['title'] ); ?></span>
							</a>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</div>

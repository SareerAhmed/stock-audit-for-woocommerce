<?php
/**
 * Page numbers, like WordPress list tables.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data current, pages, total, url (callable page => URL).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_current = (int) $data['current'];
$ext_sia_pages   = (int) $data['pages'];
$ext_sia_url     = $data['url'];
?>
<div class="tablenav-pages<?php echo $ext_sia_pages <= 1 ? ' one-page' : ''; ?>">
	<span class="displaying-num">
		<?php
		/* translators: %s: number of items */
		echo esc_html( sprintf( _n( '%s item', '%s items', (int) $data['total'], 'stock-audit-for-woocommerce' ), number_format_i18n( (int) $data['total'] ) ) );
		?>
	</span>
	<?php if ( $ext_sia_pages > 1 ) : ?>
		<span class="pagination-links">
			<?php if ( $ext_sia_current > 1 ) : ?>
				<a class="prev-page button" href="<?php echo esc_url( $ext_sia_url( $ext_sia_current - 1 ) ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'Previous page', 'stock-audit-for-woocommerce' ); ?></span><span aria-hidden="true">&lsaquo;</span></a>
			<?php else : ?>
				<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&lsaquo;</span>
			<?php endif; ?>
			<span class="paging-input">
				<?php
				/* translators: 1: current page, 2: total pages */
				echo esc_html( sprintf( __( '%1$s of %2$s', 'stock-audit-for-woocommerce' ), number_format_i18n( $ext_sia_current ), number_format_i18n( $ext_sia_pages ) ) );
				?>
			</span>
			<?php if ( $ext_sia_current < $ext_sia_pages ) : ?>
				<a class="next-page button" href="<?php echo esc_url( $ext_sia_url( $ext_sia_current + 1 ) ); ?>"><span class="screen-reader-text"><?php esc_html_e( 'Next page', 'stock-audit-for-woocommerce' ); ?></span><span aria-hidden="true">&rsaquo;</span></a>
			<?php else : ?>
				<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&rsaquo;</span>
			<?php endif; ?>
		</span>
	<?php endif; ?>
</div>

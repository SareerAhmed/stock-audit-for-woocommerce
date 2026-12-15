<?php
/**
 * Email (HTML): a scheduled stock report.
 *
 * @package EXT_SIA
 *
 * @var string    $email_heading      Heading.
 * @var string    $additional_content Merchant's extra text.
 * @var string    $report             Report name.
 * @var string    $period             Period covered.
 * @var int       $rows               Rows.
 * @var string    $link               Download page when not attached.
 * @var string    $format             CSV, XLSX or PDF.
 * @var \WC_Email $email              Email.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
?>
<p>
<?php
/* translators: 1: report name, 2: period */
echo esc_html( sprintf( __( 'Your scheduled report "%1$s" for %2$s.', 'stock-audit-for-woocommerce' ), $report, $period ) );
?>
</p>
<?php if ( $link ) : ?>
	<p>
	<?php
	/* translators: %s: format */
	echo esc_html( sprintf( __( 'The %s file is too large to attach. Download it from the store (sign-in needed):', 'stock-audit-for-woocommerce' ), $format ) );
	?>
	<a href="<?php echo esc_url( $link ); ?>"><?php esc_html_e( 'Your exports', 'stock-audit-for-woocommerce' ); ?></a></p>
<?php else : ?>
	<p>
	<?php
	/* translators: 1: format, 2: rows */
	echo esc_html( sprintf( _n( 'The %1$s file is attached (%2$d row).', 'The %1$s file is attached (%2$d rows).', $rows, 'stock-audit-for-woocommerce' ), $format, $rows ) );
	?>
	</p>
<?php endif; ?>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.

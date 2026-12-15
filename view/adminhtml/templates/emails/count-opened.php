<?php
/**
 * Email (HTML): a stock count is open for you.
 *
 * @package EXT_SIA
 *
 * @var string    $email_heading      Heading.
 * @var string    $additional_content Merchant's extra text.
 * @var object    $count              Count.
 * @var int       $lines              Lines assigned to the recipient.
 * @var string    $screen_url         Count screen link.
 * @var \WC_Email $email              Email.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
?>
<p>
<?php
/* translators: %s: count title */
echo esc_html( sprintf( __( 'The stock count "%s" is open.', 'stock-audit-for-woocommerce' ), $count->title ) );
?>
</p>
<?php if ( $lines ) : ?>
	<p>
	<?php
	/* translators: %d: number of products */
	echo esc_html( sprintf( _n( '%d product is assigned to you.', '%d products are assigned to you.', $lines, 'stock-audit-for-woocommerce' ), $lines ) );
	?>
	</p>
<?php endif; ?>
<p><a href="<?php echo esc_url( $screen_url ); ?>"><?php esc_html_e( 'Start counting', 'stock-audit-for-woocommerce' ); ?></a></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.

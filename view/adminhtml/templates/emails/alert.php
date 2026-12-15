<?php
/**
 * Email (HTML): stock alerts.
 *
 * @package EXT_SIA
 *
 * @var string    $email_heading      Heading.
 * @var string    $additional_content Merchant's extra text.
 * @var array<int, array<string, mixed>>     $alerts             Alerts (title, text, product, severity, review_url, ledger_url).
 * @var bool      $digest             Digest.
 * @var string    $list_url           Anomalies page.
 * @var \WC_Email $email              Email.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.
?>
<p>
<?php
echo esc_html(
	$digest
		/* translators: %d: number of alerts */
		? sprintf( _n( '%d stock change was flagged since the last digest.', '%d stock changes were flagged since the last digest.', count( $alerts ), 'stock-audit-for-woocommerce' ), count( $alerts ) )
		/* translators: %d: number of alerts */
		: sprintf( _n( '%d stock change was flagged.', '%d stock changes were flagged.', count( $alerts ), 'stock-audit-for-woocommerce' ), count( $alerts ) )
);
?>
</p>
<table cellspacing="0" cellpadding="6" border="1" style="width:100%;border-collapse:collapse;">
	<?php foreach ( array_slice( $alerts, 0, 100 ) as $ext_sia_alert ) : ?>
		<tr>
			<td>
				<strong><?php echo esc_html( $ext_sia_alert['title'] ); ?></strong>
				<?php if ( $ext_sia_alert['product'] ) : ?>
					— <?php echo esc_html( $ext_sia_alert['product'] ); ?>
				<?php endif; ?>
				<br><?php echo esc_html( $ext_sia_alert['text'] ); ?>
				<br><a href="<?php echo esc_url( $ext_sia_alert['review_url'] ); ?>"><?php esc_html_e( 'Review', 'stock-audit-for-woocommerce' ); ?></a>
				· <a href="<?php echo esc_url( $ext_sia_alert['ledger_url'] ); ?>"><?php esc_html_e( 'Ledger lines', 'stock-audit-for-woocommerce' ); ?></a>
			</td>
		</tr>
	<?php endforeach; ?>
</table>
<p><a href="<?php echo esc_url( $list_url ); ?>"><?php esc_html_e( 'See all flags', 'stock-audit-for-woocommerce' ); ?></a></p>
<?php
if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email hook.

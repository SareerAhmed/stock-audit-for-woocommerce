<?php
/**
 * Email (plain): stock alerts.
 *
 * @package EXT_SIA
 *
 * @var string    $email_heading      Heading.
 * @var string    $additional_content Merchant's extra text.
 * @var array<int, array<string, mixed>>     $alerts             Alerts.
 * @var bool      $digest             Digest.
 * @var string    $list_url           Anomalies page.
 * @var \WC_Email $email              Email.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
foreach ( array_slice( $alerts, 0, 100 ) as $ext_sia_alert ) {
	echo '- ' . esc_html( $ext_sia_alert['title'] ) . ( $ext_sia_alert['product'] ? ' — ' . esc_html( $ext_sia_alert['product'] ) : '' ) . "\n";
	echo '  ' . esc_html( $ext_sia_alert['text'] ) . "\n";
	echo '  ' . esc_url_raw( $ext_sia_alert['review_url'] ) . "\n\n";
}
echo esc_url_raw( $list_url ) . "\n\n";
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}
echo esc_html( wp_strip_all_tags( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.

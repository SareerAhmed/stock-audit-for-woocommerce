<?php
/**
 * Email (plain text): a stock count is open for you.
 *
 * @package EXT_SIA
 *
 * @var string $email_heading      Heading.
 * @var string $additional_content Merchant's extra text.
 * @var object $count              Count.
 * @var int    $lines              Lines assigned to the recipient.
 * @var string $screen_url         Count screen link.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
/* translators: %s: count title */
echo esc_html( sprintf( __( 'The stock count "%s" is open.', 'stock-audit-for-woocommerce' ), $count->title ) ) . "\n";
if ( $lines ) {
	/* translators: %d: number of products */
	echo esc_html( sprintf( _n( '%d product is assigned to you.', '%d products are assigned to you.', $lines, 'stock-audit-for-woocommerce' ), $lines ) ) . "\n";
}
echo "\n" . esc_html__( 'Start counting:', 'stock-audit-for-woocommerce' ) . ' ' . esc_url_raw( $screen_url ) . "\n\n";
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}
echo esc_html( wp_strip_all_tags( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.

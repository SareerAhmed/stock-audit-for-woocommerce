<?php
/**
 * Email (plain): a scheduled stock report.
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

echo '= ' . esc_html( wp_strip_all_tags( $email_heading ) ) . " =\n\n";
/* translators: 1: report name, 2: period */
echo esc_html( sprintf( __( 'Your scheduled report "%1$s" for %2$s.', 'stock-audit-for-woocommerce' ), $report, $period ) ) . "\n\n";
if ( $link ) {
	/* translators: %s: format */
	echo esc_html( sprintf( __( 'The %s file is too large to attach. Download it from the store (sign-in needed):', 'stock-audit-for-woocommerce' ), $format ) ) . ' ' . esc_url_raw( $link ) . "\n\n";
} else {
	/* translators: 1: format, 2: rows */
	echo esc_html( sprintf( _n( 'The %1$s file is attached (%2$d row).', 'The %1$s file is attached (%2$d rows).', $rows, 'stock-audit-for-woocommerce' ), $format, $rows ) ) . "\n\n";
}
if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( wptexturize( $additional_content ) ) ) . "\n\n";
}
echo esc_html( wp_strip_all_tags( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ) ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own filter.

<?php
/**
 * One field to add products to a list: Enter looks the text up as a SKU
 * or barcode (a scanner types the code and presses Enter); typing shows
 * name and SKU matches to click. Driven by adder.js.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data id, label.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="ext-sia-adder" data-ext-sia-adder>
	<label for="<?php echo esc_attr( $data['id'] ); ?>"><?php echo esc_html( $data['label'] ); ?></label>
	<input type="text" id="<?php echo esc_attr( $data['id'] ); ?>" class="regular-text" autocomplete="off" data-skip="1" aria-describedby="<?php echo esc_attr( $data['id'] ); ?>-help">
	<p class="description" id="<?php echo esc_attr( $data['id'] ); ?>-help"><?php esc_html_e( 'Scan a barcode, or type a SKU and press Enter. Typing a name shows matches.', 'stock-audit-for-woocommerce' ); ?></p>
	<div class="ext-sia-adder__error" role="alert"></div>
	<ul class="ext-sia-adder__matches" hidden></ul>
</div>

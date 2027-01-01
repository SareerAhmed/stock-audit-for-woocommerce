<?php
/**
 * One line on the count page. With no line it is the empty row the script
 * copies for lines added while counting.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data line (array|null: CountSession::counterLine() plus todo), blind (bool), can_scan (bool), hidden (bool).
 */

use EXT_SIA\Controllers\CountScreenController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ext_sia_line = $data['line'];
$ext_sia_meta = array();
if ( $ext_sia_line ) {
	if ( '' !== $ext_sia_line['sku'] ) {
		$ext_sia_meta[] = $ext_sia_line['sku'];
	}
	if ( '' !== $ext_sia_line['section'] ) {
		$ext_sia_meta[] = $ext_sia_line['section'];
	}
	if ( ! empty( $ext_sia_line['recount'] ) ) {
		$ext_sia_meta[] = __( 'Recount', 'stock-audit-for-woocommerce' );
	}
}
?>
<tr class="ext-sia-line"
	<?php if ( $ext_sia_line ) : ?>
		data-line="<?php echo esc_attr( (string) wp_json_encode( $ext_sia_line ) ); ?>"
	<?php endif; ?>
	<?php echo ! empty( $data['hidden'] ) ? 'hidden' : ''; ?>>
	<td class="column-thumb">
		<?php if ( $ext_sia_line && '' !== $ext_sia_line['image'] ) : ?>
			<img src="<?php echo esc_url( $ext_sia_line['image'] ); ?>" alt="" width="40" height="40" loading="lazy" data-ext-sia="image">
		<?php else : ?>
			<img alt="" width="40" height="40" loading="lazy" data-ext-sia="image" hidden>
			<span class="ext-sia-line__noimg" data-ext-sia="noimg"></span>
		<?php endif; ?>
	</td>
	<td class="column-product">
		<button type="button" class="button-link ext-sia-line__name" data-ext-sia="enter" <?php disabled( empty( $data['can_scan'] ) ); ?>><?php echo esc_html( $ext_sia_line ? $ext_sia_line['name'] : '' ); ?></button>
		<span class="ext-sia-line__meta" data-ext-sia="meta"><?php echo esc_html( implode( ' · ', $ext_sia_meta ) ); ?></span>
	</td>
	<td class="column-counted">
		<strong data-ext-sia="counted"><?php echo esc_html( CountScreenController::qty( $ext_sia_line ? $ext_sia_line['counted_qty'] : null ) ); ?></strong>
		<small class="ext-sia-line__pending" data-ext-sia="pending"></small>
		<?php if ( empty( $data['blind'] ) ) : ?>
			<small class="ext-sia-line__stock" data-ext-sia="stock">
				<?php
				if ( $ext_sia_line && array_key_exists( 'stock_quantity', $ext_sia_line ) && null !== $ext_sia_line['stock_quantity'] ) {
					echo esc_html(
						sprintf(
							/* translators: %s: quantity in stock */
							__( 'of %s', 'stock-audit-for-woocommerce' ),
							CountScreenController::qty( $ext_sia_line['stock_quantity'] )
						)
					);
				}
				?>
			</small>
		<?php endif; ?>
	</td>
</tr>

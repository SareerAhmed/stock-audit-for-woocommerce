<?php
/**
 * Product cell of a report row: name (linked to the product) and SKU.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data Row with name, sku, edit_url.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<td>
	<?php if ( ! empty( $data['edit_url'] ) ) : ?>
		<a href="<?php echo esc_url( $data['edit_url'] ); ?>"><?php echo esc_html( $data['name'] ); ?></a>
	<?php else : ?>
		<?php echo esc_html( $data['name'] ); ?>
	<?php endif; ?>
	<?php if ( ! empty( $data['sku'] ) ) : ?>
		<div class="ext-sia-muted"><?php echo esc_html( $data['sku'] ); ?></div>
	<?php endif; ?>
</td>

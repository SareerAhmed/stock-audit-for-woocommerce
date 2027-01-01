<?php
/**
 * Transfer stock between two locations: Stock Audit's own locations (0 =
 * the default location) or Multi Locations' for the products it manages.
 * Recorded as a pair of ledger lines under one event. transfer.js shows the stock at
 * each location once a product is picked.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data locations.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php if ( empty( $data['locations'] ) ) : ?>
	<div class="notice notice-info inline"><p>
		<?php esc_html_e( 'Transfers need at least one stock location besides the default one.', 'stock-audit-for-woocommerce' ); ?>
		<a href="<?php echo esc_url( \EXT_SIA\Controllers\Admin\LocationsPage::link() ); ?>"><?php esc_html_e( 'Add a location', 'stock-audit-for-woocommerce' ); ?></a>
	</p></div>
	<?php
	return;
endif;
?>
<form class="ext-sia-panel-box ext-sia-transfer" data-rest="POST /ext-sia/v1/transfers" data-ext-sia-transfer data-then="event">
	<p class="description"><?php esc_html_e( "Move stock from one location to another. The store's total does not change; the ledger shows the stock going out of one location and into the other.", 'stock-audit-for-woocommerce' ); ?></p>
	<div class="ext-sia-form-error"></div>
	<p class="ext-sia-field">
		<label for="ext-sia-transfer-product"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></label>
		<select id="ext-sia-transfer-product" name="product_id" class="ext-sia-product-search" data-type="int" required></select>
	</p>
	<div class="ext-sia-form-grid">
		<?php
		foreach ( array(
			'from' => __( 'From', 'stock-audit-for-woocommerce' ),
			'to'   => __( 'To', 'stock-audit-for-woocommerce' ),
		) as $ext_sia_key => $ext_sia_label ) :
			?>
			<p class="ext-sia-field">
				<label for="ext-sia-transfer-<?php echo esc_attr( $ext_sia_key ); ?>"><?php echo esc_html( $ext_sia_label ); ?></label><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( 'from' === $ext_sia_key ? __( 'Where the stock is now. The number in brackets is the stock there.', 'stock-audit-for-woocommerce' ) : __( 'Where the stock goes. Default location is the stock that is not at any other location.', 'stock-audit-for-woocommerce' ) ); ?>
				<select id="ext-sia-transfer-<?php echo esc_attr( $ext_sia_key ); ?>" name="<?php echo esc_attr( $ext_sia_key ); ?>" data-type="int" required>
					<option value=""><?php esc_html_e( 'Choose…', 'stock-audit-for-woocommerce' ); ?></option>
					<?php if ( \EXT_SIA\Services\Locations\OwnLocations::active() ) : ?>
						<option value="0" data-name="<?php echo esc_attr( \EXT_SIA\Services\Locations\OwnLocations::defaultName() ); ?>"><?php echo esc_html( \EXT_SIA\Services\Locations\OwnLocations::defaultName() ); ?></option>
					<?php endif; ?>
					<?php foreach ( (array) $data['locations'] as $ext_sia_location ) : ?>
						<option value="<?php echo (int) $ext_sia_location['id']; ?>" data-name="<?php echo esc_attr( $ext_sia_location['name'] ); ?>"><?php echo esc_html( $ext_sia_location['name'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endforeach; ?>
		<p class="ext-sia-field">
			<label for="ext-sia-transfer-qty"><?php esc_html_e( 'Quantity', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Units to move. It cannot be more than the stock at the From location.', 'stock-audit-for-woocommerce' ) ); ?></label>
			<input type="number" min="1" step="any" id="ext-sia-transfer-qty" name="qty" data-type="number" required>
		</p>
	</div>
	<p class="ext-sia-field">
		<label for="ext-sia-transfer-note"><?php esc_html_e( 'Note', 'stock-audit-for-woocommerce' ); ?></label>
		<textarea id="ext-sia-transfer-note" name="note" rows="2" class="large-text"></textarea>
	</p>
	<p class="ext-sia-form-actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Transfer stock', 'stock-audit-for-woocommerce' ); ?></button></p>
</form>

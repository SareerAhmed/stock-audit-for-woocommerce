<?php
/**
 * Stock Locations page (BUILD-PLAN 5.22): own storage locations, the
 * products and units at each; add, rename, delete.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See LocationsPage::data().
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap ext-sia-page ext-sia-locations-page">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Stock Locations', 'stock-audit-for-woocommerce' ); ?></h1>
	<hr class="wp-header-end">
	<p class="description"><?php esc_html_e( "Places where your stock is kept, such as a shop floor, a store room or a warehouse. WooCommerce's stock stays the product's total. Sales, refunds and changes made outside Stock Audit go to the default location; move stock between locations with a transfer.", 'stock-audit-for-woocommerce' ); ?></p>

	<?php if ( $data['extendons'] ) : ?>
		<div class="notice notice-info inline"><p><?php esc_html_e( 'Multi Locations Inventory Management is active. Products that use its "Use Multi Inventory" option keep their locations there; every other product can use the locations below.', 'stock-audit-for-woocommerce' ); ?></p></div>
	<?php endif; ?>

	<?php if ( $data['can_manage'] ) : ?>
		<form class="ext-sia-panel-box ext-sia-location-add" data-rest="POST /ext-sia/v1/locations" data-success="<?php esc_attr_e( 'Location added.', 'stock-audit-for-woocommerce' ); ?>">
			<div class="ext-sia-form-error"></div>
			<div class="ext-sia-form-row">
				<p class="ext-sia-field">
					<label for="ext-sia-location-name"><?php esc_html_e( 'New location', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'A place where stock is kept, such as a warehouse or a store room. Names must be different from each other and from "Default location".', 'stock-audit-for-woocommerce' ) ); ?></label>
					<input type="text" id="ext-sia-location-name" name="name" class="regular-text" maxlength="100" required placeholder="<?php esc_attr_e( 'e.g. Warehouse', 'stock-audit-for-woocommerce' ); ?>">
				</p>
				<p class="ext-sia-form-actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Add location', 'stock-audit-for-woocommerce' ); ?></button></p>
			</div>
		</form>
	<?php endif; ?>

	<table class="widefat striped ext-sia-locations">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Location', 'stock-audit-for-woocommerce' ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Products', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Products that have stock at this location, or had it.', 'stock-audit-for-woocommerce' ) ); ?></th>
				<th scope="col" class="num"><?php esc_html_e( 'Units', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Units of all products at this location now.', 'stock-audit-for-woocommerce' ) ); ?></th>
				<th scope="col"><?php esc_html_e( 'Actions', 'stock-audit-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td><strong><?php echo esc_html( $data['default'] ); ?></strong><br><span class="description"><?php esc_html_e( "Each product's stock that is not at another location.", 'stock-audit-for-woocommerce' ); ?></span></td>
				<td class="num">&mdash;</td>
				<td class="num">&mdash;</td>
				<td><a href="<?php echo esc_url( add_query_arg( 'no_location', '1', $data['ledger_url'] ) ); ?>"><?php esc_html_e( 'Ledger', 'stock-audit-for-woocommerce' ); ?></a></td>
			</tr>
			<?php foreach ( $data['rows'] as $ext_sia_row ) : ?>
				<?php $ext_sia_route = '/ext-sia/v1/locations/' . (int) $ext_sia_row['id']; ?>
				<tr>
					<td>
						<?php if ( $data['can_manage'] ) : ?>
							<form class="ext-sia-location-rename" data-rest="<?php echo esc_attr( 'PUT ' . $ext_sia_route ); ?>" data-success="<?php esc_attr_e( 'Location renamed.', 'stock-audit-for-woocommerce' ); ?>">
								<div class="ext-sia-form-error"></div>
								<label class="screen-reader-text" for="ext-sia-location-<?php echo (int) $ext_sia_row['id']; ?>"><?php esc_html_e( 'Name', 'stock-audit-for-woocommerce' ); ?></label>
								<input type="text" id="ext-sia-location-<?php echo (int) $ext_sia_row['id']; ?>" name="name" value="<?php echo esc_attr( $ext_sia_row['name'] ); ?>" maxlength="100" required>
								<button type="submit" class="button button-small"><?php esc_html_e( 'Rename', 'stock-audit-for-woocommerce' ); ?></button>
							</form>
						<?php else : ?>
							<strong><?php echo esc_html( $ext_sia_row['name'] ); ?></strong>
						<?php endif; ?>
					</td>
					<td class="num"><?php echo esc_html( number_format_i18n( (int) $ext_sia_row['products'] ) ); ?></td>
					<td class="num"><?php echo esc_html( wc_format_decimal( $ext_sia_row['units'], false, true ) ); ?></td>
					<td>
						<a href="<?php echo esc_url( add_query_arg( 'location', (int) $ext_sia_row['id'], $data['ledger_url'] ) ); ?>"><?php esc_html_e( 'Ledger', 'stock-audit-for-woocommerce' ); ?></a>
						<?php if ( $data['can_manage'] ) : ?>
							|
							<button type="button" class="button-link button-link-delete" data-rest="<?php echo esc_attr( 'DELETE ' . $ext_sia_route ); ?>" data-confirm="<?php esc_attr_e( 'Delete this location? Only a location that holds no stock can be deleted.', 'stock-audit-for-woocommerce' ); ?>" data-success="<?php esc_attr_e( 'Location deleted.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Delete', 'stock-audit-for-woocommerce' ); ?></button>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			<?php if ( ! $data['rows'] ) : ?>
				<tr><td colspan="4"><?php esc_html_e( 'No locations yet. Add one above; until then all stock is at the default location.', 'stock-audit-for-woocommerce' ); ?></td></tr>
			<?php endif; ?>
		</tbody>
	</table>

	<?php if ( $data['rows'] ) : ?>
		<p><a class="button" href="<?php echo esc_url( $data['transfer_url'] ); ?>"><?php esc_html_e( 'Transfer stock', 'stock-audit-for-woocommerce' ); ?></a></p>
	<?php endif; ?>
</div>

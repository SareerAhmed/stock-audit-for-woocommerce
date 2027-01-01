<?php
/**
 * New adjustment or goods received (SPEC 7.2): any number of products, one
 * reason, a preview of every change before anything is saved. The rows,
 * preview and save are handled by adjust.js.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data kind, reasons, locations.
 */

use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_receipt = 'receipt' === $data['kind'];
$ext_sia_modes   = array(
	'add'    => __( 'Add to stock', 'stock-audit-for-woocommerce' ),
	'remove' => __( 'Remove from stock', 'stock-audit-for-woocommerce' ),
	'set'    => __( 'Set stock to', 'stock-audit-for-woocommerce' ),
);
?>
<form class="ext-sia-panel-box ext-sia-adjust-form" data-ext-sia-adjust="<?php echo esc_attr( $data['kind'] ); ?>" novalidate>
	<div class="ext-sia-form-grid">
		<?php if ( ! $ext_sia_receipt ) : ?>
			<p class="ext-sia-field">
				<label for="ext-sia-adjust-mode"><?php esc_html_e( 'Change', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Set: the new stock you counted. Add: units coming in. Remove: units going out. One choice for the whole adjustment; a line can still have its own.', 'stock-audit-for-woocommerce' ) ); ?></label>
				<select id="ext-sia-adjust-mode" name="mode">
					<?php foreach ( $ext_sia_modes as $ext_sia_value => $ext_sia_label ) : ?>
						<option value="<?php echo esc_attr( $ext_sia_value ); ?>"><?php echo esc_html( $ext_sia_label ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endif; ?>
		<p class="ext-sia-field">
			<label for="ext-sia-adjust-reason"><?php esc_html_e( 'Reason', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Why stock changes, from your reasons list. Reasons marked as shrinkage count as loss in the shrinkage report.', 'stock-audit-for-woocommerce' ) ); ?></label>
			<select id="ext-sia-adjust-reason" name="reason">
				<option value=""><?php echo esc_html( $ext_sia_receipt ? __( 'Received (default)', 'stock-audit-for-woocommerce' ) : __( 'Choose a reason', 'stock-audit-for-woocommerce' ) ); ?></option>
				<?php foreach ( (array) $data['reasons'] as $ext_sia_reason ) : ?>
					<option value="<?php echo (int) $ext_sia_reason['id']; ?>"><?php echo esc_html( $ext_sia_reason['label'] ); ?></option>
				<?php endforeach; ?>
			</select>
		</p>
		<?php
		View::adminEcho(
			'admin.parts.location-select',
			array(
				'locations' => $data['locations'],
				'id'        => 'ext-sia-adjust-location',
			)
		);
		?>
		<?php if ( $ext_sia_receipt ) : ?>
			<p class="ext-sia-field">
				<label for="ext-sia-adjust-supplier"><?php esc_html_e( 'Supplier', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Who sent the goods. Shown on the ledger lines and in exports.', 'stock-audit-for-woocommerce' ) ); ?></label>
				<input type="text" id="ext-sia-adjust-supplier" name="supplier">
			</p>
			<p class="ext-sia-field">
				<label for="ext-sia-adjust-reference"><?php esc_html_e( 'Reference (delivery note, PO)', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'The delivery note, invoice or purchase order number, so the receipt can be matched to paperwork.', 'stock-audit-for-woocommerce' ) ); ?></label>
				<input type="text" id="ext-sia-adjust-reference" name="reference">
			</p>
		<?php endif; ?>
	</div>
	<p class="ext-sia-field">
		<label for="ext-sia-adjust-note"><?php esc_html_e( 'Note', 'stock-audit-for-woocommerce' ); ?></label>
		<textarea id="ext-sia-adjust-note" name="note" rows="2" class="large-text"></textarea>
	</p>

	<div class="ext-sia-form-adders">
		<?php
		View::adminEcho(
			'admin.parts.product-adder',
			array(
				'id'    => 'ext-sia-adjust-add',
				'label' => $ext_sia_receipt ? __( 'Scan or add a product', 'stock-audit-for-woocommerce' ) : __( 'Add a product', 'stock-audit-for-woocommerce' ),
			)
		);
		?>
		<details class="ext-sia-paste">
			<summary><?php esc_html_e( 'Paste a list', 'stock-audit-for-woocommerce' ); ?></summary>
			<p>
				<label for="ext-sia-adjust-paste"><?php esc_html_e( 'One product per line: SKU or barcode, then the quantity', 'stock-audit-for-woocommerce' ); ?></label>
				<textarea id="ext-sia-adjust-paste" rows="6" class="large-text" data-skip="1" placeholder="<?php echo esc_attr( "ABC-123, 4\nDEF-456, 10" ); ?>"></textarea>
			</p>
			<button type="button" class="button" data-paste-add><?php esc_html_e( 'Add lines', 'stock-audit-for-woocommerce' ); ?></button>
		</details>
	</div>

	<table class="wp-list-table widefat fixed striped ext-sia-adjust-table" hidden>
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
				<th scope="col" class="ext-sia-num"><?php esc_html_e( 'Stock now', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Stock before this adjustment: the total, or the stock at the chosen location.', 'stock-audit-for-woocommerce' ) ); ?></th>
				<?php if ( ! $ext_sia_receipt ) : ?>
					<th scope="col"><?php esc_html_e( 'Change', 'stock-audit-for-woocommerce' ); ?></th>
				<?php endif; ?>
				<th scope="col"><?php esc_html_e( 'Quantity', 'stock-audit-for-woocommerce' ); ?></th>
				<th scope="col" class="ext-sia-num"><?php esc_html_e( 'After', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Stock once the adjustment is applied. Preview changes works it out before anything is saved.', 'stock-audit-for-woocommerce' ) ); ?></th>
				<th scope="col" class="ext-sia-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'stock-audit-for-woocommerce' ); ?></span></th>
			</tr>
		</thead>
		<tbody></tbody>
	</table>
	<template data-ext-sia-template="row">
		<tr>
			<td><span data-cell="name"></span><div class="ext-sia-field-error" data-cell="error"></div></td>
			<td class="ext-sia-num" data-cell="stock"></td>
			<?php if ( ! $ext_sia_receipt ) : ?>
				<td>
					<label class="screen-reader-text"><?php esc_html_e( 'Change for this product', 'stock-audit-for-woocommerce' ); ?></label>
					<select data-cell="mode">
						<option value=""><?php esc_html_e( 'As above', 'stock-audit-for-woocommerce' ); ?></option>
						<?php foreach ( $ext_sia_modes as $ext_sia_value => $ext_sia_label ) : ?>
							<option value="<?php echo esc_attr( $ext_sia_value ); ?>"><?php echo esc_html( $ext_sia_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</td>
			<?php endif; ?>
			<td><label class="screen-reader-text" data-cell="qty-label"></label><input type="number" min="0" step="any" class="small-text" data-cell="qty"></td>
			<td class="ext-sia-num" data-cell="after">—</td>
			<td class="ext-sia-col-actions"><button type="button" class="button-link button-link-delete" data-cell="remove"><?php esc_html_e( 'Remove', 'stock-audit-for-woocommerce' ); ?></button></td>
		</tr>
	</template>

	<div class="ext-sia-form-error"></div>
	<div class="ext-sia-preview-summary" aria-live="polite"></div>
	<p class="ext-sia-form-actions">
		<button type="button" class="button button-primary" data-preview disabled><?php esc_html_e( 'Preview changes', 'stock-audit-for-woocommerce' ); ?></button>
		<button type="button" class="button" data-save disabled
			data-label-approval="<?php esc_attr_e( 'Send for approval', 'stock-audit-for-woocommerce' ); ?>"
			data-label="<?php echo esc_attr( $ext_sia_receipt ? __( 'Receive goods', 'stock-audit-for-woocommerce' ) : __( 'Apply adjustment', 'stock-audit-for-woocommerce' ) ); ?>"><?php echo esc_html( $ext_sia_receipt ? __( 'Receive goods', 'stock-audit-for-woocommerce' ) : __( 'Apply adjustment', 'stock-audit-for-woocommerce' ) ); ?></button>
		<span class="spinner"></span>
	</p>
</form>

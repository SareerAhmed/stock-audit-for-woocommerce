<?php
/**
 * Stock Ledger page (SPEC 7.1).
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See LedgerPage::data().
 */

use EXT_SIA\Controllers\Admin\AdminUi;
use EXT_SIA\Controllers\Admin\LedgerPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_f       = $data['filters'];
$ext_sia_options = (array) $data['options'];
$ext_sia_list    = function ( $key ) use ( $ext_sia_f ) {
	return isset( $ext_sia_f[ $key ] ) ? (array) $ext_sia_f[ $key ] : array();
};
$ext_sia_chips   = array(
	'shrinkage'   => __( 'Shrinkage lines only', 'stock-audit-for-woocommerce' ),
	'no_user'     => __( 'No user (system)', 'stock-audit-for-woocommerce' ),
	'no_location' => __( 'No location', 'stock-audit-for-woocommerce' ),
	'no_staff'    => __( 'Staff member: no user (system)', 'stock-audit-for-woocommerce' ),
);
if ( $ext_sia_list( 'staff' ) ) {
	$ext_sia_names = array();
	foreach ( $ext_sia_list( 'staff' ) as $ext_sia_uid ) {
		$ext_sia_staff   = get_userdata( (int) $ext_sia_uid );
		$ext_sia_names[] = $ext_sia_staff ? $ext_sia_staff->display_name : '#' . (int) $ext_sia_uid;
	}
	/* translators: %s: staff member names */
	$ext_sia_chips['staff'] = sprintf( __( 'Staff member: %s (an undo counts for the person whose change it reverses)', 'stock-audit-for-woocommerce' ), implode( ', ', $ext_sia_names ) );
}
if ( $ext_sia_list( 'line' ) ) {
	/* translators: %d: number of ledger lines */
	$ext_sia_chips['line'] = sprintf( _n( '%d selected line', '%d selected lines', count( $ext_sia_list( 'line' ) ), 'stock-audit-for-woocommerce' ), count( $ext_sia_list( 'line' ) ) );
}
$ext_sia_multi = array(
	'category' => array( __( 'Categories', 'stock-audit-for-woocommerce' ), array_column( (array) ( $ext_sia_options['categories'] ?? array() ), 'name', 'id' ) ),
	'type'     => array( __( 'Types', 'stock-audit-for-woocommerce' ), array_intersect_key( AdminUi::typeLabels() + array_combine( (array) ( $ext_sia_options['types'] ?? array() ), (array) ( $ext_sia_options['types'] ?? array() ) ), array_flip( (array) ( $ext_sia_options['types'] ?? array() ) ) ) ),
	'source'   => array( __( 'Sources', 'stock-audit-for-woocommerce' ), array() ),
	'reason'   => array( __( 'Reasons', 'stock-audit-for-woocommerce' ), array_column( (array) ( $ext_sia_options['reasons'] ?? array() ), 'label', 'id' ) ),
	'user'     => array( __( 'Users', 'stock-audit-for-woocommerce' ), array_column( (array) ( $ext_sia_options['users'] ?? array() ), 'name', 'id' ) ),
	'location' => array( __( 'Locations', 'stock-audit-for-woocommerce' ), array_column( (array) ( $ext_sia_options['locations'] ?? array() ), 'name', 'id' ) ),
);
foreach ( (array) ( $ext_sia_options['sources'] ?? array() ) as $ext_sia_source ) {
	$ext_sia_multi['source'][1][ $ext_sia_source ] = $ext_sia_options['source_labels'][ $ext_sia_source ] ?? $ext_sia_source;
}
$ext_sia_tips     = array(
	'type'     => __( 'What kind of change it was: sale, refund, adjustment, count, transfer, correction and so on.', 'stock-audit-for-woocommerce' ),
	'source'   => __( 'Where the change came from: a screen, the checkout, the REST API, WP-CLI, another plugin or a direct database change.', 'stock-audit-for-woocommerce' ),
	'reason'   => __( 'The reason chosen for a manual change, from your reasons list.', 'stock-audit-for-woocommerce' ),
	'user'     => __( 'The person logged in when the change was made. Changes with no user were made by the system, the customer checkout or a background task.', 'stock-audit-for-woocommerce' ),
	'location' => __( 'The stock location of the line. Lines with no location are the default location.', 'stock-audit-for-woocommerce' ),
);
$ext_sia_filtered = (bool) AdminUi::clean( $ext_sia_f );
?>
<div class="wrap ext-sia-page ext-sia-ledger-page">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Stock Ledger', 'stock-audit-for-woocommerce' ); ?></h1>
	<hr class="wp-header-end">
	<p class="description"><?php esc_html_e( 'Every stock change, newest first. Lines cannot be edited or deleted; use Correct to add a linked correction.', 'stock-audit-for-woocommerce' ); ?></p>
	<?php if ( $data['error'] ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $data['error'] ); ?></p></div>
	<?php endif; ?>

	<form method="get" class="ext-sia-filter-box">
		<h2 class="ext-sia-filter-box__title"><?php esc_html_e( 'Filter lines', 'stock-audit-for-woocommerce' ); ?><?php AdminUi::tip( __( 'Every filter narrows the list; several values in one filter mean any of them. The filters stay in the address, so the link can be shared or bookmarked.', 'stock-audit-for-woocommerce' ) ); ?></h2>
		<input type="hidden" name="page" value="<?php echo esc_attr( LedgerPage::SLUG ); ?>">
		<?php foreach ( array( 'line', 'shrinkage', 'no_user', 'no_location', 'staff', 'no_staff' ) as $ext_sia_hidden ) : ?>
			<?php if ( ! empty( $ext_sia_f[ $ext_sia_hidden ] ) ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $ext_sia_hidden ); ?>" value="<?php echo esc_attr( is_array( $ext_sia_f[ $ext_sia_hidden ] ) ? implode( ',', $ext_sia_f[ $ext_sia_hidden ] ) : '1' ); ?>">
			<?php endif; ?>
		<?php endforeach; ?>
		<div class="ext-sia-filter-box__grid">
			<p class="ext-sia-field ext-sia-field--wide">
				<label for="ext-sia-f-product"><?php esc_html_e( 'Products', 'stock-audit-for-woocommerce' ); ?></label>
				<select id="ext-sia-f-product" name="product[]" multiple class="ext-sia-product-search">
					<?php foreach ( LedgerPage::productNames( $ext_sia_list( 'product' ) ) as $ext_sia_id => $ext_sia_name ) : ?>
						<option value="<?php echo (int) $ext_sia_id; ?>" selected><?php echo esc_html( $ext_sia_name ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="ext-sia-field">
				<label for="ext-sia-f-sku"><?php esc_html_e( 'SKU', 'stock-audit-for-woocommerce' ); ?></label>
				<input type="text" id="ext-sia-f-sku" name="sku" value="<?php echo esc_attr( $ext_sia_f['sku'] ?? '' ); ?>">
			</p>
			<?php foreach ( $ext_sia_multi as $ext_sia_key => $ext_sia_field ) : ?>
				<?php
				if ( 'location' === $ext_sia_key && ! $ext_sia_field[1] ) {
					continue;
				}
				?>
				<p class="ext-sia-field">
					<label for="ext-sia-f-<?php echo esc_attr( $ext_sia_key ); ?>"><?php echo esc_html( $ext_sia_field[0] ); ?></label><?php AdminUi::tip( $ext_sia_tips[ $ext_sia_key ] ?? '' ); ?>
					<select id="ext-sia-f-<?php echo esc_attr( $ext_sia_key ); ?>" name="<?php echo esc_attr( $ext_sia_key ); ?>[]" multiple class="ext-sia-select">
						<?php foreach ( $ext_sia_field[1] as $ext_sia_value => $ext_sia_label ) : ?>
							<option value="<?php echo esc_attr( (string) $ext_sia_value ); ?>" <?php selected( in_array( (string) $ext_sia_value, array_map( 'strval', $ext_sia_list( $ext_sia_key ) ), true ) ); ?>><?php echo esc_html( (string) $ext_sia_label ); ?></option>
						<?php endforeach; ?>
					</select>
				</p>
			<?php endforeach; ?>
			<p class="ext-sia-field">
				<label for="ext-sia-f-order"><?php esc_html_e( 'Order number', 'stock-audit-for-woocommerce' ); ?></label>
				<input type="number" min="1" id="ext-sia-f-order" name="order" value="<?php echo esc_attr( (string) ( $ext_sia_f['order'] ?? '' ) ); ?>">
			</p>
			<p class="ext-sia-field">
				<label for="ext-sia-f-event"><?php esc_html_e( 'Event', 'stock-audit-for-woocommerce' ); ?></label><?php AdminUi::tip( __( 'An event groups the lines made by one action, such as one adjustment, one count or one transfer. Enter its number to see all of its lines.', 'stock-audit-for-woocommerce' ) ); ?>
				<input type="number" min="1" id="ext-sia-f-event" name="event" value="<?php echo esc_attr( (string) ( $ext_sia_f['event'] ?? '' ) ); ?>">
			</p>
			<p class="ext-sia-field">
				<label for="ext-sia-f-from"><?php esc_html_e( 'From', 'stock-audit-for-woocommerce' ); ?></label>
				<input type="date" id="ext-sia-f-from" name="from" value="<?php echo esc_attr( $ext_sia_f['from'] ?? '' ); ?>">
			</p>
			<p class="ext-sia-field">
				<label for="ext-sia-f-to"><?php esc_html_e( 'To', 'stock-audit-for-woocommerce' ); ?></label>
				<input type="date" id="ext-sia-f-to" name="to" value="<?php echo esc_attr( $ext_sia_f['to'] ?? '' ); ?>">
			</p>
			<p class="ext-sia-field ext-sia-field--buttons">
				<button type="submit" class="button"><?php esc_html_e( 'Apply filters', 'stock-audit-for-woocommerce' ); ?></button>
				<?php if ( $ext_sia_filtered ) : ?>
					<a class="button-link" href="<?php echo esc_url( AdminUi::url( LedgerPage::SLUG ) ); ?>"><?php esc_html_e( 'Clear filters', 'stock-audit-for-woocommerce' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
	</form>

	<?php if ( array_intersect_key( $ext_sia_chips, AdminUi::clean( $ext_sia_f ) ) ) : ?>
		<ul class="ext-sia-chip-list">
			<?php foreach ( $ext_sia_chips as $ext_sia_key => $ext_sia_label ) : ?>
				<?php
				if ( empty( $ext_sia_f[ $ext_sia_key ] ) ) {
					continue;
				}
				$ext_sia_without = $ext_sia_f;
				unset( $ext_sia_without[ $ext_sia_key ] );
				?>
				<li><?php echo esc_html( $ext_sia_label ); ?> <a class="ext-sia-chip-remove" href="<?php echo esc_url( LedgerPage::link( $ext_sia_without ) ); ?>" aria-label="<?php esc_attr_e( 'Remove this filter', 'stock-audit-for-woocommerce' ); ?>">×</a></li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>

	<div class="ext-sia-tablenav">
		<div class="ext-sia-views">
			<label class="screen-reader-text" for="ext-sia-views"><?php esc_html_e( 'Saved views', 'stock-audit-for-woocommerce' ); ?></label>
			<select id="ext-sia-views" data-go>
				<option value=""><?php esc_html_e( 'Saved views…', 'stock-audit-for-woocommerce' ); ?></option>
				<?php foreach ( $data['views'] as $ext_sia_view ) : ?>
					<option value="<?php echo esc_url( LedgerPage::link( (array) $ext_sia_view['filters'], array( 'view' => $ext_sia_view['id'] ) ) ); ?>" <?php selected( $data['view'] && $data['view']['id'] === $ext_sia_view['id'] ); ?>><?php echo esc_html( $ext_sia_view['name'] ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="button" class="button" data-open="#ext-sia-save-view"><?php esc_html_e( 'Save view', 'stock-audit-for-woocommerce' ); ?></button>
			<?php if ( $data['view'] ) : ?>
				<button type="button" class="button-link button-link-delete" data-rest="DELETE /ext-sia/v1/saved-views/<?php echo esc_attr( rawurlencode( (string) $data['view']['id'] ) ); ?>" data-then="url:<?php echo esc_url( $data['link'] ); ?>"><?php esc_html_e( 'Delete view', 'stock-audit-for-woocommerce' ); ?></button>
			<?php endif; ?>
			<button type="button" class="button" data-copy="<?php echo esc_url( $data['link'] ); ?>"><?php esc_html_e( 'Copy link', 'stock-audit-for-woocommerce' ); ?></button>
		</div>
		<div class="ext-sia-tablenav__end">
			<?php if ( $data['totals'] ) : ?>
				<span class="ext-sia-totals">
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: number of lines, 2: net quantity change */
							_n( '%1$s line, net change %2$s', '%1$s lines, net change %2$s', (int) $data['totals']['count'], 'stock-audit-for-woocommerce' ),
							AdminUi::qty( $data['totals']['count'] ),
							AdminUi::qty( $data['totals']['qty_change'], true )
						)
					);
					if ( (int) $data['totals']['count'] ) {
						echo ' · ' . esc_html(
							sprintf(
								/* translators: 1: value at cost, 2: value at retail */
								__( '%1$s at cost, %2$s at retail', 'stock-audit-for-woocommerce' ),
								AdminUi::money( $data['totals']['value'] ?? null ),
								AdminUi::money( $data['totals']['retail'] ?? null )
							)
						);
					}
					?>
				</span>
			<?php endif; ?>
			<?php
			AdminUi::exportMenu(
				array(
					array(
						'report'  => 'ledger',
						'filters' => $ext_sia_f,
						'label'   => __( 'These lines', 'stock-audit-for-woocommerce' ),
					),
					array(
						'report'  => 'price_history',
						'filters' => array_intersect_key( $ext_sia_f, array_flip( array( 'product', 'category', 'from', 'to' ) ) ),
						'label'   => __( 'Price and cost history (same products and dates)', 'stock-audit-for-woocommerce' ),
					),
				)
			);
			?>
		</div>
	</div>

	<?php if ( ! $data['lines'] && ! $data['error'] ) : ?>
		<p class="ext-sia-empty">
			<?php
			if ( $ext_sia_filtered ) {
				esc_html_e( 'No stock changes match these filters.', 'stock-audit-for-woocommerce' );
			} else {
				esc_html_e( 'No stock changes recorded yet. They appear here as soon as stock changes.', 'stock-audit-for-woocommerce' );
			}
			?>
		</p>
	<?php else : ?>
		<?php
		\EXT_SIA\Core\View::adminEcho(
			'admin.ledger.table',
			array(
				'lines'       => $data['lines'],
				'can_correct' => $data['can_correct'],
				'filters'     => $ext_sia_f,
			)
		);
		?>
	<?php endif; ?>

	<div class="ext-sia-tablenav ext-sia-more">
		<?php if ( $data['cursor'] ) : ?>
			<a class="button" href="<?php echo esc_url( $data['link'] ); ?>"><?php esc_html_e( '« Newest lines', 'stock-audit-for-woocommerce' ); ?></a>
		<?php endif; ?>
		<?php if ( $data['next_cursor'] ) : ?>
			<a class="button" href="<?php echo esc_url( LedgerPage::link( $ext_sia_f, array( 'cursor' => $data['next_cursor'] ) ) ); ?>"><?php esc_html_e( 'Older lines ›', 'stock-audit-for-woocommerce' ); ?></a>
		<?php endif; ?>
	</div>

	<dialog id="ext-sia-save-view" class="ext-sia-dialog" aria-labelledby="ext-sia-save-view-title">
		<form data-rest="POST /ext-sia/v1/saved-views" data-then="url:<?php echo esc_url( LedgerPage::link( $ext_sia_f, array( 'view' => '%id%' ) ) ); ?>">
			<h2 id="ext-sia-save-view-title"><?php esc_html_e( 'Save this view', 'stock-audit-for-woocommerce' ); ?></h2>
			<div class="ext-sia-form-error"></div>
			<p>
				<label for="ext-sia-view-name"><?php esc_html_e( 'Name', 'stock-audit-for-woocommerce' ); ?></label>
				<input type="text" id="ext-sia-view-name" name="name" class="regular-text" required>
				<span class="description"><?php esc_html_e( 'A view with the same name is replaced.', 'stock-audit-for-woocommerce' ); ?></span>
			</p>
			<input type="hidden" name="filters" data-type="json" value="<?php echo esc_attr( (string) wp_json_encode( (object) AdminUi::clean( $ext_sia_f ) ) ); ?>">
			<p class="ext-sia-dialog__actions">
				<button type="button" class="button" data-close><?php esc_html_e( 'Cancel', 'stock-audit-for-woocommerce' ); ?></button>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'stock-audit-for-woocommerce' ); ?></button>
			</p>
		</form>
	</dialog>

	<?php if ( $data['can_correct'] ) : ?>
		<dialog id="ext-sia-correct" class="ext-sia-dialog" aria-labelledby="ext-sia-correct-title">
			<form data-rest="POST /ext-sia/v1/ledger/0/corrections" data-success="<?php /* translators: %d: ledger line id */ echo esc_attr( str_replace( '%d', '%id%', __( 'Correction added as line #%d.', 'stock-audit-for-woocommerce' ) ) ); ?>">
				<h2 id="ext-sia-correct-title" data-slot="title"></h2>
				<p data-slot="summary"></p>
				<div class="ext-sia-form-error"></div>
				<p>
					<label for="ext-sia-correct-qty"><?php esc_html_e( 'Quantity to add or remove', 'stock-audit-for-woocommerce' ); ?></label><?php AdminUi::tip( __( 'A correction never edits the original line. It adds a new line that points to it, so the history stays complete.', 'stock-audit-for-woocommerce' ) ); ?>
					<input type="number" step="any" id="ext-sia-correct-qty" name="qty_change" data-type="number">
					<span class="description"><?php esc_html_e( 'For example -2 removes two from stock now. Leave empty to correct only the reason or note.', 'stock-audit-for-woocommerce' ); ?></span>
				</p>
				<p>
					<label for="ext-sia-correct-reason"><?php esc_html_e( 'Reason', 'stock-audit-for-woocommerce' ); ?></label>
					<select id="ext-sia-correct-reason" name="reason" data-type="int">
						<option value=""><?php esc_html_e( 'No reason', 'stock-audit-for-woocommerce' ); ?></option>
						<?php foreach ( (array) ( $ext_sia_options['reasons'] ?? array() ) as $ext_sia_reason ) : ?>
							<?php if ( 'active' === ( $ext_sia_reason['status'] ?? '' ) ) : ?>
								<option value="<?php echo (int) $ext_sia_reason['id']; ?>"><?php echo esc_html( $ext_sia_reason['label'] ); ?></option>
							<?php endif; ?>
						<?php endforeach; ?>
					</select>
				</p>
				<p>
					<label for="ext-sia-correct-note"><?php esc_html_e( 'Note', 'stock-audit-for-woocommerce' ); ?></label>
					<textarea id="ext-sia-correct-note" name="note" rows="3" class="large-text"></textarea>
				</p>
				<p class="ext-sia-dialog__actions">
					<button type="button" class="button" data-close><?php esc_html_e( 'Cancel', 'stock-audit-for-woocommerce' ); ?></button>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Add correction', 'stock-audit-for-woocommerce' ); ?></button>
				</p>
			</form>
		</dialog>
	<?php endif; ?>
</div>

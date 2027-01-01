<?php
/**
 * One count: progress, lifecycle buttons, printing, assignment, entry of
 * paper results, and line-by-line review (accept with a reason, or send
 * back for recount), apply and undo. Driven by behaviors.js and
 * count-detail.js.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See CountsPage::detail().
 */

use EXT_SIA\Controllers\Admin\AdminUi;
use EXT_SIA\Controllers\Admin\CountsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_count = $data['count'];
$ext_sia_back  = CountsPage::link();
?>
<div class="wrap ext-sia-page ext-sia-counts-page">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Stock Counts', 'stock-audit-for-woocommerce' ); ?></h1>
	<hr class="wp-header-end">
	<p class="ext-sia-back"><a class="button" href="<?php echo esc_url( $ext_sia_back ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><?php esc_html_e( 'All counts', 'stock-audit-for-woocommerce' ); ?></a></p>
	<?php
	if ( ! $ext_sia_count ) {
		echo '<div class="notice notice-error inline"><p>' . esc_html( $data['error'] ? $data['error'] : __( 'Count not found.', 'stock-audit-for-woocommerce' ) ) . '</p></div></div>';
		return;
	}
	$ext_sia_id       = (int) $ext_sia_count['id'];
	$ext_sia_status   = (string) $ext_sia_count['status'];
	$ext_sia_path     = '/ext-sia/v1/counts/' . $ext_sia_id;
	$ext_sia_progress = CountsPage::progress( $ext_sia_count );
	$ext_sia_percent  = $ext_sia_progress['total'] ? (int) round( $ext_sia_progress['done'] / $ext_sia_progress['total'] * 100 ) : 0;
	$ext_sia_review   = in_array( $ext_sia_status, array( 'in_review', 'awaiting_approval' ), true );
	$ext_sia_counting = in_array( $ext_sia_status, array( 'open', 'counting', 'paused' ), true );
	$ext_sia_closed   = in_array( $ext_sia_status, array( 'applied', 'undone', 'cancelled' ), true );
	$ext_sia_running  = in_array( $ext_sia_status, array( 'applying', 'undoing', 'finishing' ), true );
	$ext_sia_can_edit = in_array( $ext_sia_status, array( 'open', 'counting', 'in_review' ), true );
	$ext_sia_entry    = $data['entry'] && $ext_sia_can_edit;
	$ext_sia_sections = (array) ( $ext_sia_count['sections'] ?? array() );
	$ext_sia_names    = array();
	foreach ( $data['counters'] as $ext_sia_counter ) {
		$ext_sia_names[ (int) $ext_sia_counter['id'] ] = $ext_sia_counter['name'];
	}
	$ext_sia_here = array(
		'count' => $ext_sia_id,
		'lines' => $data['filter'],
	);
	$ext_sia_meta = array( CountsPage::kindLabel( $ext_sia_count['kind'] ) );
	if ( ! empty( $ext_sia_count['blind'] ) ) {
		$ext_sia_meta[] = __( 'Blind', 'stock-audit-for-woocommerce' );
	}
	/* translators: 1: person, 2: date */
	$ext_sia_meta[] = sprintf( __( 'Created by %1$s, %2$s', 'stock-audit-for-woocommerce' ), $ext_sia_count['created_by'], AdminUi::dateTime( $ext_sia_count['created_at'] ) );
	if ( 'draft' === $ext_sia_status && ! empty( $ext_sia_count['scheduled_for'] ) ) {
		/* translators: %s: date */
		$ext_sia_meta[] = sprintf( __( 'Opens %s', 'stock-audit-for-woocommerce' ), AdminUi::dateTime( $ext_sia_count['scheduled_for'] ) );
	}
	if ( ! empty( $ext_sia_count['applied_at'] ) ) {
		/* translators: %s: date */
		$ext_sia_meta[] = sprintf( __( 'Applied %s', 'stock-audit-for-woocommerce' ), AdminUi::dateTime( $ext_sia_count['applied_at'] ) );
	}
	$ext_sia_progress_text = array(
		/* translators: 1: counted lines, 2: all lines */
		sprintf( __( '%1$d of %2$d lines counted', 'stock-audit-for-woocommerce' ), $ext_sia_progress['done'], $ext_sia_progress['total'] ),
	);
	foreach ( (array) $ext_sia_count['progress'] as $ext_sia_key => $ext_sia_number ) {
		$ext_sia_progress_text[] = CountsPage::lineStatusLabel( $ext_sia_key ) . ': ' . (int) $ext_sia_number;
	}
	?>
	<div class="ext-sia-count-detail" data-ext-sia-count="<?php echo (int) $ext_sia_id; ?>"<?php echo $ext_sia_running ? ' data-refresh="3000"' : ''; ?>>
		<div class="ext-sia-count-head">
			<h2><?php echo esc_html( $ext_sia_count['title'] ); ?> <span class="ext-sia-muted">#<?php echo (int) $ext_sia_id; ?></span></h2>
			<span class="ext-sia-badge ext-sia-badge--<?php echo esc_attr( $ext_sia_status ); ?>"><?php echo esc_html( CountsPage::statusLabel( $ext_sia_status ) ); ?></span>
		</div>
		<p class="ext-sia-muted"><?php echo esc_html( implode( ' · ', $ext_sia_meta ) ); ?></p>
		<?php if ( ! empty( $ext_sia_count['note'] ) ) : ?>
			<p class="ext-sia-count-note"><?php echo esc_html( $ext_sia_count['note'] ); ?></p>
		<?php endif; ?>
		<div class="ext-sia-progress" role="progressbar" aria-valuemin="0" aria-valuemax="<?php echo (int) $ext_sia_progress['total']; ?>" aria-valuenow="<?php echo (int) $ext_sia_progress['done']; ?>">
			<span style="width: <?php echo (int) $ext_sia_percent; ?>%"></span>
		</div>
		<p class="ext-sia-muted"><?php echo esc_html( implode( ' · ', $ext_sia_progress_text ) ); ?></p>

		<div class="ext-sia-count-actions">
			<?php if ( 'draft' === $ext_sia_status ) : ?>
				<button type="button" class="button button-primary" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/open' ); ?>" data-body="{}" data-success="<?php esc_attr_e( 'Open for counting. Assigned staff were emailed.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Open now', 'stock-audit-for-woocommerce' ); ?></button>
				<form class="ext-sia-inline-form" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/schedule' ); ?>" data-success="<?php esc_attr_e( 'Scheduled.', 'stock-audit-for-woocommerce' ); ?>">
					<label for="ext-sia-schedule-at"><?php esc_html_e( 'Open on (store time)', 'stock-audit-for-woocommerce' ); ?></label>
					<input type="datetime-local" id="ext-sia-schedule-at" name="scheduled_for" required>
					<button type="submit" class="button"><?php esc_html_e( 'Schedule', 'stock-audit-for-woocommerce' ); ?></button>
				</form>
			<?php endif; ?>
			<?php if ( 'open' === $ext_sia_status || 'counting' === $ext_sia_status ) : ?>
				<button type="button" class="button" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/pause' ); ?>" data-body="{}"><?php esc_html_e( 'Pause', 'stock-audit-for-woocommerce' ); ?></button>
			<?php endif; ?>
			<?php if ( 'paused' === $ext_sia_status ) : ?>
				<button type="button" class="button" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/resume' ); ?>" data-body="{}"><?php esc_html_e( 'Resume', 'stock-audit-for-woocommerce' ); ?></button>
			<?php endif; ?>
			<?php if ( $ext_sia_counting ) : ?>
				<button type="button" class="button button-primary" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/finish' ); ?>" data-body="{}" data-confirm="<?php esc_attr_e( 'Finish counting? Lines nobody counted are left out, and lines that differ too much are sent for recount.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Finish counting', 'stock-audit-for-woocommerce' ); ?></button>
			<?php endif; ?>
			<?php if ( 'approved' === $ext_sia_status ) : ?>
				<button type="button" class="button button-primary" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/apply' ); ?>" data-body="{}" data-success="<?php esc_attr_e( 'Applied.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Apply to stock', 'stock-audit-for-woocommerce' ); ?></button>
			<?php endif; ?>
			<?php if ( 'applied' === $ext_sia_status ) : ?>
				<button type="button" class="button ext-sia-button-danger" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/undo' ); ?>" data-body="{}" data-confirm="<?php esc_attr_e( 'Undo this count? Each product gets back the change this count made. Sales and receipts since then stay.', 'stock-audit-for-woocommerce' ); ?>" data-success="<?php esc_attr_e( 'Count undone.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Undo count', 'stock-audit-for-woocommerce' ); ?></button>
			<?php endif; ?>
			<?php if ( ! $ext_sia_closed && ! in_array( $ext_sia_status, array( 'applying', 'undoing' ), true ) ) : ?>
				<button type="button" class="button-link ext-sia-link-danger" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/cancel' ); ?>" data-body="{}" data-confirm="<?php esc_attr_e( 'Cancel this count? No stock changes.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Cancel count', 'stock-audit-for-woocommerce' ); ?></button>
			<?php endif; ?>
			<?php if ( 'applied' === $ext_sia_status || 'undone' === $ext_sia_status ) : ?>
				<?php
				$ext_sia_variance = AdminUi::url(
					'ext-sia-reports',
					array(
						'tab'   => 'variance',
						'count' => $ext_sia_id,
					)
				);
				?>
				<a class="button" href="<?php echo esc_url( $ext_sia_variance ); ?>"><?php esc_html_e( 'Variance report', 'stock-audit-for-woocommerce' ); ?></a>
			<?php endif; ?>
			<?php if ( ! empty( $ext_sia_count['ledger_url'] ) ) : ?>
				<a class="button" href="<?php echo esc_url( $ext_sia_count['ledger_url'] ); ?>"><?php esc_html_e( 'See in the stock ledger', 'stock-audit-for-woocommerce' ); ?></a>
			<?php endif; ?>
		</div>

		<?php if ( ! $ext_sia_closed ) : ?>
			<div class="ext-sia-count-tools">
				<div class="ext-sia-panel-box">
					<h3><?php esc_html_e( 'Count on a phone or on paper', 'stock-audit-for-woocommerce' ); ?></h3>
					<p><a class="button" href="<?php echo esc_url( $ext_sia_count['screen_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the count screen', 'stock-audit-for-woocommerce' ); ?></a></p>
					<div class="ext-sia-inline-fields" data-url-group>
						<label for="ext-sia-sheet-section"><?php esc_html_e( 'Section', 'stock-audit-for-woocommerce' ); ?></label>
						<select id="ext-sia-sheet-section" data-param="section">
							<option value=""><?php esc_html_e( 'All sections', 'stock-audit-for-woocommerce' ); ?></option>
							<?php foreach ( $ext_sia_sections as $ext_sia_section ) : ?>
								<option value="<?php echo esc_attr( $ext_sia_section ); ?>"><?php echo esc_html( $ext_sia_section ); ?></option>
							<?php endforeach; ?>
						</select>
						<label><input type="checkbox" value="1" data-param="all"> <?php esc_html_e( 'Include lines already counted', 'stock-audit-for-woocommerce' ); ?></label>
						<a class="button" href="<?php echo esc_url( $ext_sia_count['sheet_url'] ); ?>" data-url-base="<?php echo esc_url( $ext_sia_count['sheet_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print count sheet (PDF)', 'stock-audit-for-woocommerce' ); ?></a>
					</div>
					<?php if ( ! empty( $ext_sia_count['labels_url'] ) ) : ?>
						<div class="ext-sia-inline-fields" data-url-group>
							<?php if ( $ext_sia_sections ) : ?>
								<label for="ext-sia-labels-section"><?php esc_html_e( 'Section', 'stock-audit-for-woocommerce' ); ?></label>
								<select id="ext-sia-labels-section" data-param="section">
									<option value=""><?php esc_html_e( 'All sections', 'stock-audit-for-woocommerce' ); ?></option>
									<?php foreach ( $ext_sia_sections as $ext_sia_section ) : ?>
										<option value="<?php echo esc_attr( $ext_sia_section ); ?>"><?php echo esc_html( $ext_sia_section ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php endif; ?>
							<?php if ( $data['layouts'] ) : ?>
								<label for="ext-sia-labels-layout"><?php esc_html_e( 'Label sheet', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'The label paper you print on. Each label has the product name, SKU and a barcode that scans into the count.', 'stock-audit-for-woocommerce' ) ); ?></label>
								<select id="ext-sia-labels-layout" data-param="layout">
									<?php foreach ( $data['layouts'] as $ext_sia_value => $ext_sia_label ) : ?>
										<option value="<?php echo esc_attr( $ext_sia_value ); ?>"><?php echo esc_html( $ext_sia_label ); ?></option>
									<?php endforeach; ?>
								</select>
							<?php endif; ?>
							<label for="ext-sia-labels-skip"><?php esc_html_e( 'Labels already used on the sheet', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Labels to skip at the top of a part-used sheet.', 'stock-audit-for-woocommerce' ) ); ?></label>
							<input type="number" min="0" id="ext-sia-labels-skip" class="small-text" data-param="skip">
							<a class="button" href="<?php echo esc_url( $ext_sia_count['labels_url'] ); ?>" data-url-base="<?php echo esc_url( $ext_sia_count['labels_url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Print barcode labels (PDF)', 'stock-audit-for-woocommerce' ); ?></a>
						</div>
					<?php endif; ?>
					<?php if ( $ext_sia_can_edit ) : ?>
						<p>
							<a class="button" href="<?php echo esc_url( CountsPage::link( $ext_sia_here + array( 'entry' => $ext_sia_entry ? '' : 1 ) ) ); ?>">
								<?php echo $ext_sia_entry ? esc_html__( 'Stop entering results', 'stock-audit-for-woocommerce' ) : esc_html__( 'Enter sheet results', 'stock-audit-for-woocommerce' ); ?>
							</a>
						</p>
					<?php endif; ?>
				</div>
				<div class="ext-sia-panel-box">
					<h3><?php esc_html_e( 'Assign staff', 'stock-audit-for-woocommerce' ); ?></h3>
					<div class="ext-sia-inline-fields">
						<label for="ext-sia-assign-user"><?php esc_html_e( 'Counter', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'The staff member who counts these lines. Nobody means anyone who may count can do them.', 'stock-audit-for-woocommerce' ) ); ?></label>
						<select id="ext-sia-assign-user" data-ext-sia-assign-user>
							<option value="0"><?php esc_html_e( 'Nobody (anyone can count)', 'stock-audit-for-woocommerce' ); ?></option>
							<?php foreach ( $ext_sia_names as $ext_sia_user => $ext_sia_name ) : ?>
								<option value="<?php echo (int) $ext_sia_user; ?>"><?php echo esc_html( $ext_sia_name ); ?></option>
							<?php endforeach; ?>
						</select>
						<label for="ext-sia-assign-section"><?php esc_html_e( 'Lines', 'stock-audit-for-woocommerce' ); ?></label>
						<select id="ext-sia-assign-section" data-ext-sia-assign-section>
							<option value="" data-label-every="<?php esc_attr_e( 'Every line', 'stock-audit-for-woocommerce' ); ?>" data-label-selected="<?php esc_attr_e( 'Selected lines', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Every line', 'stock-audit-for-woocommerce' ); ?></option>
							<?php foreach ( $ext_sia_sections as $ext_sia_section ) : ?>
								<?php /* translators: %s: section */ ?>
								<option value="<?php echo esc_attr( $ext_sia_section ); ?>"><?php echo esc_html( sprintf( __( 'Section: %s', 'stock-audit-for-woocommerce' ), $ext_sia_section ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<button type="button" class="button" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/assign' ); ?>" data-ext-sia-assign data-success="<?php esc_attr_e( 'Assigned.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Assign', 'stock-audit-for-woocommerce' ); ?></button>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<?php if ( $ext_sia_review ) : ?>
			<div class="ext-sia-panel-box ext-sia-review-bar">
				<label for="ext-sia-review-reason"><?php esc_html_e( 'Reason for differences', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'The reason saved on every accepted line that has a difference and no reason of its own.', 'stock-audit-for-woocommerce' ) ); ?></label>
				<select id="ext-sia-review-reason" data-ext-sia-review-reason>
					<?php foreach ( $data['reasons'] as $ext_sia_reason ) : ?>
						<option value="<?php echo esc_attr( $ext_sia_reason['slug'] ); ?>" <?php selected( 'count-correction', $ext_sia_reason['slug'] ); ?>><?php echo esc_html( $ext_sia_reason['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php /* translators: %d: number of lines */ ?>
				<button type="button" class="button" disabled data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/approve' ); ?>" data-ext-sia-approve="selected" data-label="<?php esc_attr_e( 'Accept selected (%d)', 'stock-audit-for-woocommerce' ); ?>" data-success="<?php esc_attr_e( 'Lines approved.', 'stock-audit-for-woocommerce' ); ?>"><?php echo esc_html( sprintf( __( 'Accept selected (%d)', 'stock-audit-for-woocommerce' ), 0 ) ); ?></button>
				<button type="button" class="button" disabled data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/approve' ); ?>" data-ext-sia-approve="send_back" data-success="<?php esc_attr_e( 'Sent back for recount.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Send selected back for recount', 'stock-audit-for-woocommerce' ); ?></button>
				<button type="button" class="button button-primary" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/approve' ); ?>" data-ext-sia-approve="all" data-success="<?php esc_attr_e( 'Approved and applied. Stock now includes the counted differences.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Accept all and apply', 'stock-audit-for-woocommerce' ); ?></button>
			</div>
		<?php endif; ?>

		<form method="get" class="ext-sia-toolbar">
			<input type="hidden" name="page" value="<?php echo esc_attr( CountsPage::SLUG ); ?>">
			<input type="hidden" name="count" value="<?php echo (int) $ext_sia_id; ?>">
			<?php if ( $ext_sia_entry ) : ?>
				<input type="hidden" name="entry" value="1">
			<?php endif; ?>
			<label for="ext-sia-lines-filter"><?php esc_html_e( 'Lines', 'stock-audit-for-woocommerce' ); ?></label>
			<select id="ext-sia-lines-filter" name="lines" data-submit>
				<option value=""><?php esc_html_e( 'All lines', 'stock-audit-for-woocommerce' ); ?></option>
				<?php foreach ( CountsPage::LINE_STATUSES as $ext_sia_value ) : ?>
					<option value="<?php echo esc_attr( $ext_sia_value ); ?>" <?php selected( $data['filter'], $ext_sia_value ); ?>><?php echo esc_html( CountsPage::lineStatusLabel( $ext_sia_value ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<noscript><button type="submit" class="button"><?php esc_html_e( 'Filter', 'stock-audit-for-woocommerce' ); ?></button></noscript>
			<?php if ( $ext_sia_entry ) : ?>
				<button type="submit" form="ext-sia-entry" class="button button-primary"><?php esc_html_e( 'Save entered quantities', 'stock-audit-for-woocommerce' ); ?></button>
			<?php endif; ?>
		</form>

		<?php if ( $ext_sia_entry ) : ?>
			<form id="ext-sia-entry" data-rest="<?php echo esc_attr( 'POST ' . $ext_sia_path . '/scans' ); ?>" data-ext-sia-entry data-then="event"></form>
		<?php endif; ?>
		<?php
		\EXT_SIA\Core\View::adminEcho(
			'admin.counts.lines',
			array(
				'lines'    => $data['lines'],
				'status'   => $ext_sia_status,
				'review'   => $ext_sia_review,
				'entry'    => $ext_sia_entry,
				'reasons'  => $data['reasons'],
				'counters' => $ext_sia_names,
			)
		);
		if ( $data['pages'] > 1 ) {
			AdminUi::pager( $data['paged'], $data['pages'], $data['total'], CountsPage::SLUG, $ext_sia_here + array( 'entry' => $ext_sia_entry ? 1 : '' ) );
		}
		?>
	</div>
</div>

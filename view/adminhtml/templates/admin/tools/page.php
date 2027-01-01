<?php
/**
 * Stock Audit Tools page: rebuild past history, the database check,
 * scheduled reports and the user's recent exports.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See ToolsPage::data().
 */

use EXT_SIA\Controllers\Admin\AdminUi;
use EXT_SIA\Controllers\Admin\ToolsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_progress = $data['progress'];
$ext_sia_running  = ToolsPage::running( $ext_sia_progress );
?>
<div class="wrap ext-sia-page ext-sia-tools-page"<?php echo $ext_sia_running ? ' data-refresh="3000"' : ''; ?>>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Stock Audit Tools', 'stock-audit-for-woocommerce' ); ?></h1>
	<hr class="wp-header-end">
	<p class="description"><?php esc_html_e( 'Jobs that run in the background and files you take out of the plugin: rebuild past history from your orders, check the database for stock changed outside WordPress, email reports on a schedule, and download your exports.', 'stock-audit-for-woocommerce' ); ?></p>

	<?php if ( $data['error'] ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $data['error'] ); ?></p></div>
	<?php endif; ?>

	<?php if ( $data['can_manage'] ) : ?>
		<section class="ext-sia-panel-box" id="rebuild">
			<h2><?php esc_html_e( 'Rebuild past history', 'stock-audit-for-woocommerce' ); ?></h2>
			<p><?php esc_html_e( 'Adds the sales, cancellations, order edits and refunds from before the plugin was installed, read from your orders, so reports have history from day one. Each product starts with a "Rebuilt opening balance" worked back from later stock. Running it again replaces the rebuilt lines; lines recorded live are never touched.', 'stock-audit-for-woocommerce' ); ?></p>
			<?php if ( $ext_sia_progress ) : ?>
				<p class="ext-sia-muted" aria-live="polite"><?php echo esc_html( ToolsPage::statusText( $ext_sia_progress ) ); ?></p>
				<?php if ( $ext_sia_running && ! empty( $ext_sia_progress['total'] ) ) : ?>
					<?php $ext_sia_percent = (int) round( $ext_sia_progress['done'] / max( 1, $ext_sia_progress['total'] ) * 100 ); ?>
					<div class="ext-sia-progress" role="progressbar" aria-valuenow="<?php echo (int) $ext_sia_percent; ?>" aria-valuemin="0" aria-valuemax="100"><span style="width: <?php echo (int) $ext_sia_percent; ?>%"></span></div>
				<?php endif; ?>
				<?php if ( ! empty( $ext_sia_progress['since'] ) && 'done' === $ext_sia_progress['status'] ) : ?>
					<?php /* translators: 1: start date, 2: end date */ ?>
					<p class="ext-sia-muted"><?php echo esc_html( sprintf( __( 'Rebuilt from %1$s to %2$s (when the live ledger starts).', 'stock-audit-for-woocommerce' ), AdminUi::dateTime( $ext_sia_progress['since'] ), AdminUi::dateTime( $ext_sia_progress['cutoff'] ) ) ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<form class="ext-sia-form-row" data-rest="POST /ext-sia/v1/tools/rebuild-history">
				<p class="ext-sia-field">
					<label for="ext-sia-rebuild-months"><?php esc_html_e( 'Months back', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'How many months of past orders to read. More months take longer; it runs in the background.', 'stock-audit-for-woocommerce' ) ); ?></label>
					<input type="number" id="ext-sia-rebuild-months" name="months" min="1" max="120" class="small-text" data-type="int" value="<?php echo (int) ( $ext_sia_progress['months'] ?? 12 ); ?>">
				</p>
				<p class="ext-sia-field ext-sia-field--buttons">
					<button type="submit" class="button button-primary"<?php disabled( $ext_sia_running ); ?>><?php echo $ext_sia_progress && 'done' === $ext_sia_progress['status'] ? esc_html__( 'Rebuild again', 'stock-audit-for-woocommerce' ) : esc_html__( 'Rebuild history', 'stock-audit-for-woocommerce' ); ?></button>
				</p>
			</form>
		</section>

		<section class="ext-sia-panel-box" id="db-check">
			<h2><?php esc_html_e( 'Direct database check', 'stock-audit-for-woocommerce' ); ?></h2>
			<p><?php esc_html_e( "Compares every product's stock with the ledger to find changes made outside WordPress, such as a direct SQL update. It also runs in the background on the interval in the settings.", 'stock-audit-for-woocommerce' ); ?></p>
			<button type="button" class="button" data-rest="POST /ext-sia/v1/tools/check-db" data-body="{}" data-then="event" data-ext-sia-dbcheck="tools"><?php esc_html_e( 'Run the check now', 'stock-audit-for-woocommerce' ); ?></button>
		</section>

		<section class="ext-sia-panel-box" id="schedules">
			<h2><?php esc_html_e( 'Scheduled reports', 'stock-audit-for-woocommerce' ); ?></h2>
			<p><?php esc_html_e( 'Reports emailed as attachments at 07:00 store time, each covering the period that just ended (a valuation is the stock at its end). For example a monthly period report for your accountant.', 'stock-audit-for-woocommerce' ); ?></p>
			<?php if ( $data['schedules'] ) : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Report', 'stock-audit-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'To', 'stock-audit-for-woocommerce' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Next / last', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'When the report is sent next, and when it was last sent.', 'stock-audit-for-woocommerce' ) ); ?></th>
							<td></td>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $data['schedules'] as $ext_sia_row ) : ?>
							<?php
							$ext_sia_to = (array) $ext_sia_row['recipients']['emails'];
							foreach ( (array) $ext_sia_row['recipients']['roles'] as $ext_sia_role ) {
								$ext_sia_to[] = $data['roles'][ $ext_sia_role ] ?? $ext_sia_role;
							}
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( $data['reports'][ $ext_sia_row['report'] ] ?? $ext_sia_row['report'] ); ?></strong>
									<div class="ext-sia-muted"><?php echo esc_html( ( $data['formats'][ $ext_sia_row['format'] ] ?? $ext_sia_row['format'] ) . ' · ' . ( $data['frequencies'][ $ext_sia_row['frequency'] ] ?? $ext_sia_row['frequency'] ) ); ?></div>
								</td>
								<td><?php echo esc_html( implode( ', ', $ext_sia_to ) ); ?></td>
								<td>
									<?php if ( ! empty( $ext_sia_row['next_run'] ) ) : ?>
										<div><?php echo esc_html( AdminUi::dateTime( $ext_sia_row['next_run'] ) ); ?></div>
									<?php endif; ?>
									<?php if ( ! empty( $ext_sia_row['last_run'] ) ) : ?>
										<?php $ext_sia_failed = 'failed' === $ext_sia_row['last_status']; ?>
										<div class="<?php echo $ext_sia_failed ? 'ext-sia-diff ext-sia-diff--down' : 'ext-sia-muted'; ?>">
											<?php
											echo esc_html(
												sprintf(
													/* translators: 1: date, 2: sent or failed */
													__( 'Last: %1$s (%2$s)', 'stock-audit-for-woocommerce' ),
													AdminUi::dateTime( $ext_sia_row['last_run'] ),
													$ext_sia_failed ? ( $ext_sia_row['last_error'] ? $ext_sia_row['last_error'] : __( 'failed', 'stock-audit-for-woocommerce' ) ) : __( 'sent', 'stock-audit-for-woocommerce' )
												)
											);
											?>
										</div>
									<?php endif; ?>
								</td>
								<td class="ext-sia-row-actions">
									<button type="button" class="button button-small" data-rest="<?php echo esc_attr( 'POST /ext-sia/v1/schedules/' . (int) $ext_sia_row['id'] . '/send' ); ?>" data-body="{}" data-success="<?php esc_attr_e( 'Sent.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Send now', 'stock-audit-for-woocommerce' ); ?></button>
									<button type="button" class="button-link ext-sia-link-danger" data-rest="<?php echo esc_attr( 'DELETE /ext-sia/v1/schedules/' . (int) $ext_sia_row['id'] ); ?>" data-confirm="<?php esc_attr_e( 'Remove this scheduled report?', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Remove', 'stock-audit-for-woocommerce' ); ?></button>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>

			<h3><?php esc_html_e( 'Add a report', 'stock-audit-for-woocommerce' ); ?></h3>
			<form data-rest="POST /ext-sia/v1/schedules" data-success="<?php esc_attr_e( 'Scheduled report added.', 'stock-audit-for-woocommerce' ); ?>">
				<div class="ext-sia-form-error"></div>
				<div class="ext-sia-form-row">
					<?php
					$ext_sia_selects = array(
						'report'    => array( __( 'Report', 'stock-audit-for-woocommerce' ), $data['reports'], 'period' ),
						'format'    => array( __( 'Format', 'stock-audit-for-woocommerce' ), $data['formats'], 'xlsx' ),
						'frequency' => array( __( 'How often', 'stock-audit-for-woocommerce' ), $data['frequencies'], 'monthly' ),
					);
					foreach ( $ext_sia_selects as $ext_sia_name => $ext_sia_select ) :
						?>
						<p class="ext-sia-field">
							<label for="ext-sia-schedule-<?php echo esc_attr( $ext_sia_name ); ?>"><?php echo esc_html( $ext_sia_select[0] ); ?></label>
							<select id="ext-sia-schedule-<?php echo esc_attr( $ext_sia_name ); ?>" name="<?php echo esc_attr( $ext_sia_name ); ?>">
								<?php foreach ( $ext_sia_select[1] as $ext_sia_value => $ext_sia_label ) : ?>
									<option value="<?php echo esc_attr( $ext_sia_value ); ?>" <?php selected( $ext_sia_select[2], $ext_sia_value ); ?>><?php echo esc_html( $ext_sia_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</p>
					<?php endforeach; ?>
				</div>
				<p class="ext-sia-field">
					<label for="ext-sia-schedule-emails"><?php esc_html_e( 'Email addresses', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'One per line or separated by commas. The report file is attached to the email.', 'stock-audit-for-woocommerce' ) ); ?></label>
					<textarea id="ext-sia-schedule-emails" name="recipients[emails]" rows="2" class="large-text" aria-describedby="ext-sia-schedule-emails-help"></textarea>
					<span class="description" id="ext-sia-schedule-emails-help"><?php esc_html_e( 'One per line or separated by commas.', 'stock-audit-for-woocommerce' ); ?></span>
				</p>
				<fieldset class="ext-sia-roles">
					<legend><?php esc_html_e( 'And everyone with these roles', 'stock-audit-for-woocommerce' ); ?></legend>
					<?php foreach ( $data['roles'] as $ext_sia_role => $ext_sia_label ) : ?>
						<label class="ext-sia-choice"><input type="checkbox" name="recipients[roles][]" value="<?php echo esc_attr( $ext_sia_role ); ?>"> <?php echo esc_html( $ext_sia_label ); ?></label>
					<?php endforeach; ?>
				</fieldset>
				<p class="ext-sia-form-actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Add scheduled report', 'stock-audit-for-woocommerce' ); ?></button></p>
			</form>
		</section>
	<?php endif; ?>

	<section class="ext-sia-panel-box" id="ext-sia-exports">
		<h2><?php esc_html_e( 'Your exports', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Files you exported in the last 7 days. Older files are deleted on their own.', 'stock-audit-for-woocommerce' ) ); ?></h2>
		<p class="ext-sia-muted"><?php esc_html_e( 'Files from the Export menus on the ledger and report pages, kept for 7 days.', 'stock-audit-for-woocommerce' ); ?></p>
		<?php if ( ! $data['exports'] ) : ?>
			<p><?php esc_html_e( 'No exports yet.', 'stock-audit-for-woocommerce' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<tbody>
					<?php foreach ( $data['exports'] as $ext_sia_row ) : ?>
						<tr>
							<td>
								<?php if ( ! empty( $ext_sia_row['download_url'] ) ) : ?>
									<a href="<?php echo esc_url( $ext_sia_row['download_url'] ); ?>"><?php echo esc_html( $ext_sia_row['file_name'] ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $ext_sia_row['file_name'] ); ?>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( AdminUi::dateTime( $ext_sia_row['created_at'] ) ); ?></td>
							<?php /* translators: %s: rows */ ?>
							<td class="num"><?php echo esc_html( 'done' === $ext_sia_row['status'] ? sprintf( __( '%s rows', 'stock-audit-for-woocommerce' ), AdminUi::qty( $ext_sia_row['rows'] ) ) : ( $ext_sia_row['error'] ? $ext_sia_row['error'] : $ext_sia_row['status'] ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</section>
</div>

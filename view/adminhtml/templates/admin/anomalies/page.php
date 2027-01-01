<?php
/**
 * Stock Anomalies page (SPEC 7.8): open, reviewed and all flags, each with
 * the ledger lines behind it; a review dialog; the database check.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data See AnomaliesPage::data().
 */

use EXT_SIA\Controllers\Admin\AdminUi;
use EXT_SIA\Controllers\Admin\AnomaliesPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
$ext_sia_open_total = array_sum( array_map( 'intval', $data['open'] ) );
$ext_sia_labels     = AnomaliesPage::severities();
$ext_sia_views      = array(
	/* translators: %d: open flags */
	'open'     => $ext_sia_open_total ? sprintf( __( 'Open (%d)', 'stock-audit-for-woocommerce' ), $ext_sia_open_total ) : __( 'Open', 'stock-audit-for-woocommerce' ),
	'reviewed' => __( 'Reviewed', 'stock-audit-for-woocommerce' ),
	'all'      => __( 'All', 'stock-audit-for-woocommerce' ),
);
?>
<div class="wrap ext-sia-page ext-sia-anomalies-page">
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Stock Anomalies', 'stock-audit-for-woocommerce' ); ?></h1>
	<hr class="wp-header-end">
	<p class="description"><?php esc_html_e( 'Stock changes that look wrong. Each flag links to the ledger lines behind it; mark it reviewed with a note once you have looked.', 'stock-audit-for-woocommerce' ); ?></p>

	<?php if ( $data['error'] ) : ?>
		<div class="notice notice-error inline"><p><?php echo esc_html( $data['error'] ); ?></p></div>
	<?php endif; ?>

	<?php if ( $data['flag'] ) : ?>
		<p class="ext-sia-back"><a class="button" href="<?php echo esc_url( AnomaliesPage::link() ); ?>"><span class="dashicons dashicons-arrow-left-alt2" aria-hidden="true"></span><?php esc_html_e( 'All flags', 'stock-audit-for-woocommerce' ); ?></a></p>
	<?php else : ?>
		<ul class="subsubsub">
			<?php
			$ext_sia_links = array();
			foreach ( $ext_sia_views as $ext_sia_key => $ext_sia_label ) {
				$ext_sia_links[] = sprintf(
					'<li><a href="%1$s"%2$s>%3$s</a></li>',
					esc_url(
						AnomaliesPage::link(
							array(
								'status' => 'open' === $ext_sia_key ? '' : $ext_sia_key,
								'rule'   => $data['rule'],
							)
						)
					),
					$ext_sia_key === $data['status'] ? ' class="current" aria-current="page"' : '',
					esc_html( $ext_sia_label )
				);
			}
			echo implode( ' | ', $ext_sia_links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			?>
		</ul>
	<?php endif; ?>

	<div class="tablenav top">
		<form method="get" class="alignleft actions">
			<input type="hidden" name="page" value="<?php echo esc_attr( AnomaliesPage::SLUG ); ?>">
			<?php if ( 'open' !== $data['status'] ) : ?>
				<input type="hidden" name="status" value="<?php echo esc_attr( $data['status'] ); ?>">
			<?php endif; ?>
			<label for="ext-sia-anomaly-rule" class="screen-reader-text"><?php esc_html_e( 'Rule', 'stock-audit-for-woocommerce' ); ?></label>
			<select id="ext-sia-anomaly-rule" name="rule" data-submit>
				<option value=""><?php esc_html_e( 'All rules', 'stock-audit-for-woocommerce' ); ?></option>
				<?php foreach ( $data['rules'] as $ext_sia_rule ) : ?>
					<?php $ext_sia_count = (int) ( $data['open'][ $ext_sia_rule['id'] ] ?? 0 ); ?>
					<option value="<?php echo esc_attr( $ext_sia_rule['id'] ); ?>" <?php selected( $data['rule'], $ext_sia_rule['id'] ); ?>><?php echo esc_html( $ext_sia_rule['label'] . ( $ext_sia_count ? ' (' . $ext_sia_count . ')' : '' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'stock-audit-for-woocommerce' ); ?></button>
		</form>
		<?php if ( $data['can_dbcheck'] ) : ?>
			<div class="alignleft actions ext-sia-dbcheck">
				<button type="button" class="button" data-rest="POST /ext-sia/v1/tools/check-db" data-body="{}" data-then="event" data-ext-sia-dbcheck><?php esc_html_e( 'Run the database check now', 'stock-audit-for-woocommerce' ); ?></button>
				<?php if ( ! empty( $data['db_check']['last_run'] ) ) : ?>
					<?php /* translators: %s: date */ ?>
					<span class="ext-sia-muted"><?php echo esc_html( sprintf( __( 'Last run %s', 'stock-audit-for-woocommerce' ), AdminUi::dateTime( $data['db_check']['last_run'] ) ) ); ?></span>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<?php
		AdminUi::pager(
			$data['paged'],
			$data['pages'],
			$data['total'],
			AnomaliesPage::SLUG,
			array(
				'status' => 'open' === $data['status'] ? '' : $data['status'],
				'rule'   => $data['rule'],
			)
		);
		?>
		<br class="clear">
	</div>

	<div class="ext-sia-flags">
		<?php if ( ! $data['items'] && ! $data['error'] ) : ?>
			<p class="ext-sia-empty"><?php echo 'open' === $data['status'] && ! $data['flag'] ? esc_html__( 'No open flags. Nothing looks wrong.', 'stock-audit-for-woocommerce' ) : esc_html__( 'No flags here.', 'stock-audit-for-woocommerce' ); ?></p>
		<?php endif; ?>
		<?php foreach ( $data['items'] as $ext_sia_item ) : ?>
			<?php $ext_sia_severity = (string) $ext_sia_item['severity']; ?>
			<div class="ext-sia-flag ext-sia-flag--<?php echo esc_attr( $ext_sia_severity ); ?>">
				<div class="ext-sia-flag__head">
					<span class="ext-sia-badge ext-sia-badge--<?php echo esc_attr( $ext_sia_severity ); ?>"><?php echo esc_html( $ext_sia_labels[ $ext_sia_severity ] ?? $ext_sia_severity ); ?></span>
					<strong><?php echo esc_html( $ext_sia_item['title'] ); ?></strong>
					<?php if ( ! empty( $ext_sia_item['product'] ) ) : ?>
						<span>
							—
							<?php if ( ! empty( $ext_sia_item['product']['edit_url'] ) ) : ?>
								<a href="<?php echo esc_url( $ext_sia_item['product']['edit_url'] ); ?>"><?php echo esc_html( $ext_sia_item['product']['name'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $ext_sia_item['product']['name'] ); ?>
							<?php endif; ?>
						</span>
					<?php endif; ?>
					<span class="ext-sia-muted ext-sia-flag__date"><?php echo esc_html( AdminUi::dateTime( $ext_sia_item['created_at'] ) ); ?></span>
				</div>
				<p><?php echo esc_html( $ext_sia_item['text'] ); ?></p>
				<div class="ext-sia-flag__actions">
					<?php if ( ! empty( $ext_sia_item['ledger_url'] ) ) : ?>
						<?php $ext_sia_lines = count( (array) $ext_sia_item['ledger_ids'] ); ?>
						<?php /* translators: %d: ledger lines */ ?>
						<a href="<?php echo esc_url( $ext_sia_item['ledger_url'] ); ?>"><?php echo esc_html( sprintf( _n( 'See %d ledger line', 'See %d ledger lines', $ext_sia_lines, 'stock-audit-for-woocommerce' ), $ext_sia_lines ) ); ?></a>
					<?php endif; ?>
					<?php if ( 'open' === $ext_sia_item['status'] && $data['can_review'] ) : ?>
						<?php
						$ext_sia_what = (string) $ext_sia_item['title'] . ( ! empty( $ext_sia_item['product'] ) ? ' — ' . $ext_sia_item['product']['name'] : '' );
						$ext_sia_text = AdminUi::json(
							array(
								'what' => $ext_sia_what,
								'text' => (string) $ext_sia_item['text'],
							)
						);
						?>
						<button type="button" class="button button-small" data-open="#ext-sia-review" data-action="<?php echo esc_attr( 'POST /ext-sia/v1/anomalies/' . (int) $ext_sia_item['id'] . '/review' ); ?>" data-text="<?php echo esc_attr( $ext_sia_text ); ?>"><?php esc_html_e( 'Mark reviewed', 'stock-audit-for-woocommerce' ); ?></button>
					<?php endif; ?>
				</div>
				<?php if ( 'reviewed' === $ext_sia_item['status'] ) : ?>
					<p class="ext-sia-flag__review">
						<?php
						echo esc_html(
							sprintf(
								/* translators: 1: user, 2: date */
								__( 'Reviewed by %1$s on %2$s:', 'stock-audit-for-woocommerce' ),
								$ext_sia_item['reviewed_by'] ? $ext_sia_item['reviewed_by'] : '—',
								$ext_sia_item['reviewed_at'] ? AdminUi::dateTime( $ext_sia_item['reviewed_at'] ) : ''
							)
						);
						?>
						<em><?php echo esc_html( (string) $ext_sia_item['review_note'] ); ?></em>
					</p>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ( $data['pages'] > 1 ) : ?>
		<div class="tablenav bottom">
			<?php
			AdminUi::pager(
				$data['paged'],
				$data['pages'],
				$data['total'],
				AnomaliesPage::SLUG,
				array(
					'status' => 'open' === $data['status'] ? '' : $data['status'],
					'rule'   => $data['rule'],
				)
			);
			?>
		</div>
	<?php endif; ?>

	<?php if ( $data['secret'] ) : ?>
		<details class="ext-sia-webhook-secret">
			<summary><?php esc_html_e( 'Webhook signing key', 'stock-audit-for-woocommerce' ); ?></summary>
			<p class="ext-sia-muted"><?php esc_html_e( 'Webhook alerts carry an X-EXT-SIA-Signature header: sha256= followed by the HMAC-SHA256 of the request body with this key. Check it on your server to know the alert came from this store.', 'stock-audit-for-woocommerce' ); ?></p>
			<code><?php echo esc_html( $data['secret'] ); ?></code>
		</details>
	<?php endif; ?>

	<?php if ( $data['can_review'] ) : ?>
		<dialog id="ext-sia-review" class="ext-sia-dialog" aria-labelledby="ext-sia-review-title">
			<form data-rest="POST /ext-sia/v1/anomalies/0/review" data-success="<?php esc_attr_e( 'Marked as reviewed.', 'stock-audit-for-woocommerce' ); ?>">
				<h2 id="ext-sia-review-title"><?php esc_html_e( 'Mark as reviewed', 'stock-audit-for-woocommerce' ); ?></h2>
				<p><strong data-slot="what"></strong></p>
				<p data-slot="text"></p>
				<div class="ext-sia-form-error"></div>
				<p>
					<label for="ext-sia-review-note"><?php esc_html_e( 'What did you find?', 'stock-audit-for-woocommerce' ); ?><?php \EXT_SIA\Controllers\Admin\AdminUi::tip( __( 'Your note is kept with the flag, with your name and the time, so others can see it was checked.', 'stock-audit-for-woocommerce' ) ); ?></label>
					<textarea id="ext-sia-review-note" name="note" rows="4" class="large-text" required aria-describedby="ext-sia-review-note-help"></textarea>
					<span class="description" id="ext-sia-review-note-help"><?php esc_html_e( 'Required. Kept with the flag.', 'stock-audit-for-woocommerce' ); ?></span>
				</p>
				<p class="ext-sia-dialog__actions">
					<button type="button" class="button" data-close><?php esc_html_e( 'Cancel', 'stock-audit-for-woocommerce' ); ?></button>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Mark reviewed', 'stock-audit-for-woocommerce' ); ?></button>
				</p>
			</form>
		</dialog>
	<?php endif; ?>
</div>

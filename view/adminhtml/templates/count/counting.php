<?php
/**
 * Stock count page: counting one count. The script (`count` bundle) adds
 * scanning, the "How many?" dialog, the offline queue and live updates.
 *
 * @package EXT_SIA
 *
 * @var array<string, mixed> $data count (array: see CountScreenController::countData()), built, can_manage, counts_url, list_url.
 */

use EXT_SIA\Core\View;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$ext_sia_count  = $data['count'];
$ext_sia_status = $ext_sia_count['status'];
$ext_sia_shown  = 0;
?>
<div class="wrap ext-sia-count" id="ext-sia-count-root" data-count="<?php echo (int) $ext_sia_count['id']; ?>">
	<h1 class="wp-heading-inline"><?php echo esc_html( $ext_sia_count['title'] ); ?></h1>
	<a href="<?php echo esc_url( $data['list_url'] ); ?>" class="page-title-action"><?php esc_html_e( 'All counts', 'stock-audit-for-woocommerce' ); ?></a>
	<?php if ( $data['can_manage'] ) : ?>
		<a href="<?php echo esc_url( add_query_arg( 'count', (int) $ext_sia_count['id'], $data['counts_url'] ) ); ?>" class="page-title-action"><?php esc_html_e( 'Manage this count', 'stock-audit-for-woocommerce' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<p class="ext-sia-count__meta">
		<span class="ext-sia-count-status ext-sia-count-status--<?php echo esc_attr( $ext_sia_status ); ?>"><?php echo esc_html( $ext_sia_count['label'] ); ?></span>
		<span data-ext-sia="left">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: lines left, 2: all lines */
					__( '%1$d of %2$d left', 'stock-audit-for-woocommerce' ),
					$ext_sia_count['todo'],
					count( $ext_sia_count['lines'] )
				)
			);
			?>
		</span>
		<span class="ext-sia-sync" data-ext-sia="sync" role="status"><?php esc_html_e( 'Saved', 'stock-audit-for-woocommerce' ); ?></span>
	</p>

	<?php if ( empty( $data['built'] ) ) : ?>
		<div class="notice notice-error inline">
			<p><?php esc_html_e( 'The count page is missing its script file, so scans cannot be saved. Reinstall the plugin, or run "npm run build" in a development copy.', 'stock-audit-for-woocommerce' ); ?></p>
		</div>
	<?php endif; ?>
	<noscript>
		<div class="notice notice-error inline"><p><?php esc_html_e( 'Counting needs JavaScript. Turn it on in this browser to scan and save counts.', 'stock-audit-for-woocommerce' ); ?></p></div>
	</noscript>

	<div class="notice notice-warning inline" data-ext-sia="offline" hidden>
		<p><?php esc_html_e( 'No connection. Keep counting: scans are kept on this device and sent when the connection is back.', 'stock-audit-for-woocommerce' ); ?></p>
	</div>
	<div class="notice notice-error inline" data-ext-sia="blocked" hidden>
		<p data-ext-sia="blocked-text"></p>
		<p>
			<button type="button" class="button" data-ext-sia="retry"><?php esc_html_e( 'Try again', 'stock-audit-for-woocommerce' ); ?></button>
			<button type="button" class="button button-link-delete" data-ext-sia="discard"><?php esc_html_e( 'Discard', 'stock-audit-for-woocommerce' ); ?></button>
		</p>
	</div>
	<div class="notice notice-error inline" data-ext-sia="error" hidden><p></p></div>
	<?php if ( 'paused' === $ext_sia_status ) : ?>
		<div class="notice notice-warning inline">
			<p><?php esc_html_e( 'This count is paused. Scans wait on this device until it is resumed.', 'stock-audit-for-woocommerce' ); ?></p>
		</div>
	<?php elseif ( $ext_sia_count['recount'] ) : ?>
		<div class="notice notice-info inline">
			<p><?php esc_html_e( 'Recounts: count only the lines on the list below.', 'stock-audit-for-woocommerce' ); ?></p>
		</div>
	<?php elseif ( ! $ext_sia_count['can_scan'] ) : ?>
		<div class="notice notice-info inline">
			<p><?php esc_html_e( 'Counting has finished for this count.', 'stock-audit-for-woocommerce' ); ?></p>
		</div>
	<?php endif; ?>

	<?php if ( $ext_sia_count['can_scan'] || 'paused' === $ext_sia_status ) : ?>
		<div class="postbox ext-sia-scan">
			<div class="postbox-header"><h2><?php esc_html_e( 'Scan or type a code', 'stock-audit-for-woocommerce' ); ?></h2></div>
			<div class="inside">
				<fieldset class="ext-sia-scan__modes">
					<legend class="screen-reader-text"><?php esc_html_e( 'Counting mode', 'stock-audit-for-woocommerce' ); ?></legend>
					<label><input type="radio" name="ext_sia_mode" value="tally" checked> <?php esc_html_e( 'Tally: +1 per scan', 'stock-audit-for-woocommerce' ); ?></label>
					<label><input type="radio" name="ext_sia_mode" value="qty"> <?php esc_html_e( 'Quantity: type how many', 'stock-audit-for-woocommerce' ); ?></label>
				</fieldset>
				<form class="ext-sia-scan__form" data-ext-sia="scan-form" autocomplete="off">
					<label class="screen-reader-text" for="ext-sia-code"><?php esc_html_e( 'Barcode or SKU', 'stock-audit-for-woocommerce' ); ?></label>
					<input type="text" id="ext-sia-code" class="regular-text" placeholder="<?php esc_attr_e( 'Scan or type a code', 'stock-audit-for-woocommerce' ); ?>" autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false" enterkeyhint="go" autofocus>
					<button type="submit" class="button button-primary button-large"><?php esc_html_e( 'Add', 'stock-audit-for-woocommerce' ); ?></button>
					<button type="button" class="button button-large" data-ext-sia="camera" aria-expanded="false"><?php esc_html_e( 'Camera', 'stock-audit-for-woocommerce' ); ?></button>
				</form>
				<div class="ext-sia-scanner" data-ext-sia="scanner" hidden>
					<div class="ext-sia-scanner__view">
						<video muted playsinline></video>
						<span class="ext-sia-scanner__aim" aria-hidden="true"></span>
					</div>
					<div class="notice notice-warning inline" data-ext-sia="camera-error" hidden><p></p></div>
				</div>
				<div class="notice inline ext-sia-last" data-ext-sia="last" aria-live="polite" hidden>
					<p><strong data-ext-sia="last-name"></strong> <span data-ext-sia="last-text"></span></p>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<h2 class="screen-reader-text"><?php esc_html_e( 'Lines', 'stock-audit-for-woocommerce' ); ?></h2>
	<div class="ext-sia-lines-head">
		<ul class="subsubsub">
			<li><a href="#to-count" class="current" aria-current="page" data-ext-sia-tab="todo">
				<?php esc_html_e( 'To count', 'stock-audit-for-woocommerce' ); ?> <span class="count">(<span data-ext-sia="todo-count"><?php echo (int) $ext_sia_count['todo']; ?></span>)</span>
			</a> |</li>
			<li><a href="#counted" data-ext-sia-tab="done">
				<?php esc_html_e( 'Counted', 'stock-audit-for-woocommerce' ); ?> <span class="count">(<span data-ext-sia="done-count"><?php echo (int) $ext_sia_count['done']; ?></span>)</span>
			</a></li>
		</ul>
		<p class="search-box">
			<label class="screen-reader-text" for="ext-sia-find"><?php esc_html_e( 'Find a product', 'stock-audit-for-woocommerce' ); ?></label>
			<input type="search" id="ext-sia-find" placeholder="<?php esc_attr_e( 'Find a product', 'stock-audit-for-woocommerce' ); ?>">
		</p>
	</div>
	<table class="widefat fixed striped ext-sia-lines">
		<thead>
			<tr>
				<th scope="col" class="column-thumb"><span class="screen-reader-text"><?php esc_html_e( 'Image', 'stock-audit-for-woocommerce' ); ?></span></th>
				<th scope="col" class="column-product"><?php esc_html_e( 'Product', 'stock-audit-for-woocommerce' ); ?></th>
				<th scope="col" class="column-counted"><?php esc_html_e( 'Counted', 'stock-audit-for-woocommerce' ); ?></th>
			</tr>
		</thead>
		<tbody data-ext-sia="lines">
			<?php
			foreach ( $ext_sia_count['lines'] as $ext_sia_line ) {
				// Lines to count first; the script switches the list and searches.
				$ext_sia_hide   = ! $ext_sia_line['todo'] || $ext_sia_shown >= 300;
				$ext_sia_shown += $ext_sia_hide ? 0 : 1;
				View::adminEcho(
					'count.line-row',
					array(
						'line'     => $ext_sia_line,
						'blind'    => $ext_sia_count['blind'],
						'can_scan' => $ext_sia_count['can_scan'],
						'hidden'   => $ext_sia_hide,
					)
				);
			}
			?>
		</tbody>
	</table>
	<p class="description ext-sia-lines-note" data-ext-sia="empty" <?php echo $ext_sia_count['todo'] ? 'hidden' : ''; ?>><?php esc_html_e( 'No lines here.', 'stock-audit-for-woocommerce' ); ?></p>
	<p class="description ext-sia-lines-note" data-ext-sia="more" <?php echo $ext_sia_count['todo'] > 300 ? '' : 'hidden'; ?>><?php esc_html_e( 'Search to see more lines.', 'stock-audit-for-woocommerce' ); ?></p>
	<template id="ext-sia-line-template">
		<?php
		View::adminEcho(
			'count.line-row',
			array(
				'line'     => null,
				'blind'    => $ext_sia_count['blind'],
				'can_scan' => $ext_sia_count['can_scan'],
				'hidden'   => false,
			)
		);
		?>
	</template>

	<?php if ( in_array( $ext_sia_status, array( 'open', 'counting', 'paused' ), true ) ) : ?>
		<p class="ext-sia-count__actions">
			<?php if ( 'paused' === $ext_sia_status ) : ?>
				<button type="button" class="button button-large" data-ext-sia-action="resume"><?php esc_html_e( 'Resume', 'stock-audit-for-woocommerce' ); ?></button>
			<?php else : ?>
				<button type="button" class="button button-large" data-ext-sia-action="pause"><?php esc_html_e( 'Pause', 'stock-audit-for-woocommerce' ); ?></button>
			<?php endif; ?>
			<button type="button" class="button button-primary button-large" data-ext-sia-action="finish" data-confirm="<?php esc_attr_e( 'Finish counting for everyone? Lines nobody counted are left out.', 'stock-audit-for-woocommerce' ); ?>"><?php esc_html_e( 'Finish counting', 'stock-audit-for-woocommerce' ); ?></button>
		</p>
	<?php endif; ?>

	<dialog class="ext-sia-qty" data-ext-sia="qty" aria-label="<?php esc_attr_e( 'How many?', 'stock-audit-for-woocommerce' ); ?>">
		<form data-ext-sia="qty-form">
			<h2 class="ext-sia-qty__name" data-ext-sia="qty-name"></h2>
			<?php if ( ! $ext_sia_count['blind'] ) : ?>
				<p class="description" data-ext-sia="qty-stock"></p>
			<?php endif; ?>
			<p>
				<label for="ext-sia-amount"><?php esc_html_e( 'How many are on the shelf?', 'stock-audit-for-woocommerce' ); ?></label>
				<input type="number" id="ext-sia-amount" class="regular-text" inputmode="decimal" min="0" step="any">
			</p>
			<p class="ext-sia-qty__actions">
				<button type="submit" class="button button-primary button-large" data-ext-sia="qty-save" disabled><?php esc_html_e( 'Save', 'stock-audit-for-woocommerce' ); ?></button>
				<button type="button" class="button button-large" data-ext-sia="qty-cancel"><?php esc_html_e( 'Cancel', 'stock-audit-for-woocommerce' ); ?></button>
			</p>
		</form>
	</dialog>
</div>

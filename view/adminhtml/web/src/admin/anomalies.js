/**
 * Database check buttons (Stock Anomalies and Stock Audit Tools pages):
 * say what the check found, then reload the page.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import { flash } from './behaviors';

export default function anomalies() {
	document.addEventListener( 'ext-sia-done', ( event ) => {
		const button = event.target;
		if (
			! button.matches ||
			! button.matches( '[data-ext-sia-dbcheck]' )
		) {
			return;
		}
		const found = ( event.detail && event.detail.found ) || 0;
		if ( button.dataset.extSiaDbcheck === 'tools' ) {
			flash(
				sprintf(
					/* translators: %d: changes found */
					_n(
						'Database check done: %d change made outside WordPress found. See Stock Anomalies.',
						'Database check done: %d changes made outside WordPress found. See Stock Anomalies.',
						found,
						'stock-audit-for-woocommerce'
					),
					found
				)
			);
			window.location.reload();
			return;
		}
		flash(
			found
				? sprintf(
						/* translators: %d: changes found */
						_n(
							'The check found %d change made outside WordPress. It is now in the ledger and flagged below.',
							'The check found %d changes made outside WordPress. They are now in the ledger and flagged below.',
							found,
							'stock-audit-for-woocommerce'
						),
						found
				  )
				: __(
						'The check found no changes made outside WordPress.',
						'stock-audit-for-woocommerce'
				  )
		);
		window.location.reload();
	} );
}

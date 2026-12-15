/**
 * Labels for count states, line states and kinds.
 */
import { __ } from '@wordpress/i18n';

/**
 * Count status label.
 *
 * @param {string} status Status.
 * @return {string} Label.
 */
export function countStatusLabel( status ) {
	const labels = {
		draft: __( 'Draft', 'stock-audit-for-woocommerce' ),
		open: __( 'Open', 'stock-audit-for-woocommerce' ),
		counting: __( 'Counting', 'stock-audit-for-woocommerce' ),
		paused: __( 'Paused', 'stock-audit-for-woocommerce' ),
		finishing: __( 'Finishing…', 'stock-audit-for-woocommerce' ),
		in_review: __( 'Recounts', 'stock-audit-for-woocommerce' ),
		awaiting_approval: __(
			'Awaiting approval',
			'stock-audit-for-woocommerce'
		),
		approved: __( 'Approved', 'stock-audit-for-woocommerce' ),
		applying: __( 'Applying…', 'stock-audit-for-woocommerce' ),
		applied: __( 'Applied', 'stock-audit-for-woocommerce' ),
		undoing: __( 'Undoing…', 'stock-audit-for-woocommerce' ),
		undone: __( 'Undone', 'stock-audit-for-woocommerce' ),
		cancelled: __( 'Cancelled', 'stock-audit-for-woocommerce' ),
	};
	return labels[ status ] || status;
}

/**
 * Line status label.
 *
 * @param {string} status Status.
 * @return {string} Label.
 */
export function lineStatusLabel( status ) {
	const labels = {
		pending: __( 'To count', 'stock-audit-for-woocommerce' ),
		counted: __( 'Counted', 'stock-audit-for-woocommerce' ),
		recount: __( 'Recount asked', 'stock-audit-for-woocommerce' ),
		recounted: __( 'Recounted', 'stock-audit-for-woocommerce' ),
		accepted: __( 'Accepted', 'stock-audit-for-woocommerce' ),
		not_counted: __( 'Not counted', 'stock-audit-for-woocommerce' ),
	};
	return labels[ status ] || status;
}

/**
 * Kind label.
 *
 * @param {string} kind Kind.
 * @return {string} Label.
 */
export function kindLabel( kind ) {
	const labels = {
		full: __( 'Full', 'stock-audit-for-woocommerce' ),
		partial: __( 'Partial', 'stock-audit-for-woocommerce' ),
		cycle: __( 'Cycle', 'stock-audit-for-woocommerce' ),
	};
	return labels[ kind ] || kind;
}

/**
 * Lines counted so far, of all lines.
 *
 * @param {Object} count Count from the API.
 * @return {Object} done, total.
 */
export function progressOf( count ) {
	const p = count.progress || {};
	const total = Object.values( p ).reduce( ( a, b ) => a + b, 0 );
	const waiting = ( p.pending || 0 ) + ( p.recount || 0 );
	return { done: total - waiting, total };
}

/**
 * Asks the user to confirm.
 *
 * @param {string} text Question.
 * @return {boolean} Confirmed.
 */
export function ask( text ) {
	// eslint-disable-next-line no-alert -- Shared confirm for irreversible actions (apply, undo); a native dialog works with the keyboard and screen readers.
	return window.confirm( text );
}

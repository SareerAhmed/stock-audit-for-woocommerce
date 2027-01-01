/**
 * One count (templates/admin/counts/detail.php): line selection for
 * review and assignment, and typing in the results of a paper sheet.
 * The buttons are sent by behaviors.js; this fills in their bodies.
 */
import { __, sprintf } from '@wordpress/i18n';
import { flash, notice } from './behaviors';

/**
 * A random id for a sheet entry (stored once even if sent twice).
 *
 * @return {string} Id.
 */
function uuid() {
	if ( window.crypto && window.crypto.randomUUID ) {
		return window.crypto.randomUUID();
	}
	return (
		'e' +
		Date.now().toString( 36 ) +
		Math.random().toString( 36 ).slice( 2 )
	);
}

/**
 * Starts the count page, if this is one.
 */
export default function countDetail() {
	const root = document.querySelector( '[data-ext-sia-count]' );
	if ( ! root ) {
		return;
	}
	const boxes = () =>
		Array.from( root.querySelectorAll( 'input[data-ext-sia-line]' ) );
	const selected = () =>
		boxes()
			.filter( ( box ) => box.checked )
			.map( ( box ) => Number( box.value ) );
	const all = root.querySelector( '[data-ext-sia-select-all]' );
	const section = root.querySelector( '[data-ext-sia-assign-section]' );

	const update = () => {
		const ids = selected();
		root.querySelectorAll( '[data-ext-sia-approve]' ).forEach(
			( button ) => {
				if ( button.dataset.extSiaApprove === 'all' ) {
					return;
				}
				button.disabled = ! ids.length;
				if ( button.dataset.label ) {
					// The label is a translated "… (%d)" from the template.
					button.textContent = button.dataset.label.replace(
						'%d',
						String( ids.length )
					);
				}
			}
		);
		if ( section && section.options.length ) {
			const first = section.options[ 0 ];
			first.textContent = ids.length
				? first.dataset.labelSelected
				: first.dataset.labelEvery;
		}
		if ( all ) {
			const list = boxes();
			all.checked = list.length > 0 && list.every( ( b ) => b.checked );
		}
	};
	root.addEventListener( 'change', ( event ) => {
		if ( event.target === all ) {
			boxes().forEach( ( box ) => ( box.checked = all.checked ) );
		}
		update();
	} );
	update();

	// Reasons picked per line, for the lines being accepted.
	const lineReasons = ( ids ) => {
		const out = {};
		root.querySelectorAll( '[data-ext-sia-line-reason]' ).forEach(
			( select ) => {
				const line = Number( select.dataset.extSiaLineReason );
				if (
					select.value &&
					( ids === 'all' || ids.includes( line ) )
				) {
					out[ line ] = select.value;
				}
			}
		);
		return out;
	};

	document.addEventListener( 'ext-sia-body', ( event ) => {
		const el = event.target;
		if (
			! root.contains( el ) &&
			! el.matches( 'form[data-ext-sia-entry]' )
		) {
			return;
		}
		const reason = root.querySelector( '[data-ext-sia-review-reason]' );
		if ( el.dataset.extSiaApprove ) {
			const mode = el.dataset.extSiaApprove;
			const ids = selected();
			if ( mode === 'send_back' ) {
				event.detail.body = { accept: [], send_back: ids };
			} else if ( mode === 'all' ) {
				event.detail.body = {
					accept: 'all',
					reasons: lineReasons( 'all' ),
					reason: reason ? reason.value : '',
					apply: true,
				};
			} else {
				event.detail.body = {
					accept: ids,
					reasons: lineReasons( ids ),
					reason: reason ? reason.value : '',
					apply: false,
				};
			}
			return;
		}
		if ( el.matches( '[data-ext-sia-assign]' ) ) {
			const user = root.querySelector( '[data-ext-sia-assign-user]' );
			const part = section ? section.value : '';
			event.detail.body = {
				user_id: parseInt( user.value, 10 ) || 0,
				section: part,
				line_ids: part ? [] : selected(),
			};
			return;
		}
		if ( el.matches( 'form[data-ext-sia-entry]' ) ) {
			const scans = [];
			document
				.querySelectorAll( 'input[data-ext-sia-entry-line]' )
				.forEach( ( input ) => {
					if ( input.value.trim() === '' ) {
						return;
					}
					scans.push( {
						line_id: Number( input.dataset.extSiaEntryLine ),
						qty: Number( input.value ),
						mode: 'set',
						client_uuid: uuid(),
					} );
				} );
			if ( ! scans.length ) {
				event.detail.cancel = __(
					'Type at least one counted quantity.',
					'stock-audit-for-woocommerce'
				);
				return;
			}
			el.scans = scans;
			event.detail.body = { scans };
		}
	} );

	// Results of typed-in sheet quantities: problems stay in the list.
	document.addEventListener( 'ext-sia-done', ( event ) => {
		const form = event.target;
		if ( ! form.matches || ! form.matches( 'form[data-ext-sia-entry]' ) ) {
			return;
		}
		const scans = form.scans || [];
		const results = ( event.detail && event.detail.results ) || [];
		let problems = 0;
		results.forEach( ( result, index ) => {
			const scan = scans[ index ];
			if ( ! scan ) {
				return;
			}
			const input = document.querySelector(
				`input[data-ext-sia-entry-line="${ scan.line_id }"]`
			);
			const error = document.querySelector(
				`[data-ext-sia-entry-error="${ scan.line_id }"]`
			);
			if ( result.ok ) {
				if ( input ) {
					input.value = '';
				}
				if ( error ) {
					error.textContent = '';
				}
			} else {
				problems++;
				if ( error ) {
					error.textContent = result.message;
				}
			}
		} );
		const text = sprintf(
			/* translators: 1: saved lines, 2: lines with a problem */
			__(
				'%1$d saved, %2$d with a problem (shown in the list).',
				'stock-audit-for-woocommerce'
			),
			scans.length - problems,
			problems
		);
		if ( problems ) {
			notice( text, 'warning' );
		} else {
			flash( text );
			window.location.reload();
		}
	} );
}

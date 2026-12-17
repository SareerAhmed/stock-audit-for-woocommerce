/**
 * New adjustment or goods received (templates/admin/adjustments/form.php):
 * rows of products, a preview of every change, then save.
 */
import { __, _n, sprintf } from '@wordpress/i18n';
import adder from './adder';
import { flash, notice } from './behaviors';
import { message, request } from './rest';
import { money, qty } from './format';

/**
 * Status label after saving.
 *
 * @param {string} status Status.
 * @return {string} Label.
 */
function statusLabel( status ) {
	const labels = {
		approved: __( 'Approved', 'stock-audit-for-woocommerce' ),
		applied: __( 'Applied', 'stock-audit-for-woocommerce' ),
	};
	return labels[ status ] || status;
}

/**
 * Starts one form.
 *
 * @param {HTMLFormElement} form Form.
 */
function start( form ) {
	const kind = form.dataset.extSiaAdjust;
	const isReceipt = kind === 'receipt';
	const table = form.querySelector( '.ext-sia-adjust-table' );
	const tbody = table.querySelector( 'tbody' );
	const template = form.querySelector( '[data-ext-sia-template="row"]' );
	const summary = form.querySelector( '.ext-sia-preview-summary' );
	const errorBox = form.querySelector( '.ext-sia-form-error' );
	const previewButton = form.querySelector( '[data-preview]' );
	const saveButton = form.querySelector( '[data-save]' );
	const spinner = form.querySelector( '.spinner' );
	let rows = [];
	let nextKey = 1;
	let preview = null;

	const field = ( name ) => form.elements.namedItem( name );
	const value = ( name ) => ( field( name ) ? field( name ).value : '' );

	const setPreview = ( plan ) => {
		preview = plan;
		summary.innerHTML = '';
		rows.forEach( ( row, index ) => {
			const line =
				plan && plan.lines.find( ( item ) => item.index === index );
			const problem =
				plan && plan.errors.find( ( item ) => item.index === index );
			row.tr.classList.toggle( 'ext-sia-row-error', !! problem );
			row.tr.querySelector( '[data-cell="error"]' ).textContent = problem
				? problem.message
				: '';
			const after = row.tr.querySelector( '[data-cell="after"]' );
			after.innerHTML = '';
			if ( line ) {
				const change = document.createElement( 'span' );
				change.className =
					line.change < 0 ? 'ext-sia-out' : 'ext-sia-in';
				change.textContent = qty( line.change, true );
				after.append( change, ' → ' + qty( line.after ) );
			} else {
				after.textContent = '—';
			}
		} );
		if ( plan ) {
			const p = document.createElement( 'p' );
			p.textContent = sprintf(
				/* translators: 1: number of products, 2: units moved, 3: value at cost */
				_n(
					'%1$d product, %2$s units moved, %3$s at cost.',
					'%1$d products, %2$s units moved, %3$s at cost.',
					plan.lines.length,
					'stock-audit-for-woocommerce'
				),
				plan.lines.length,
				qty( plan.qty_total ),
				money( plan.value_total )
			);
			summary.appendChild( p );
			if ( plan.errors.length ) {
				notice(
					sprintf(
						/* translators: %d: number of lines with a problem */
						_n(
							'%d line has a problem. Fix or remove it to continue.',
							'%d lines have a problem. Fix or remove them to continue.',
							plan.errors.length,
							'stock-audit-for-woocommerce'
						),
						plan.errors.length
					),
					'error',
					summary.appendChild( document.createElement( 'div' ) )
				);
			}
			if ( plan.needs_approval ) {
				notice(
					__(
						'This is above the approval threshold. It will be saved as "Pending approval" and no stock changes until someone approves it.',
						'stock-audit-for-woocommerce'
					),
					'warning',
					summary.appendChild( document.createElement( 'div' ) )
				);
			}
		}
		const ready = plan && ! plan.errors.length && plan.lines.length;
		previewButton.disabled = ! rows.length;
		previewButton.classList.toggle( 'button-primary', ! ready );
		saveButton.classList.toggle( 'button-primary', !! ready );
		saveButton.disabled = ! ready;
		saveButton.textContent =
			plan && plan.needs_approval
				? saveButton.dataset.labelApproval
				: saveButton.dataset.label;
	};

	const changed = () => {
		table.hidden = ! rows.length;
		setPreview( null );
	};

	const addRow = ( row ) => {
		const tr = template.content.firstElementChild.cloneNode( true );
		row.key = nextKey++;
		row.tr = tr;
		tr.querySelector( '[data-cell="name"]' ).textContent = row.name;
		tr.querySelector( '[data-cell="stock"]' ).textContent =
			row.stock === null || row.stock === undefined
				? '—'
				: qty( row.stock );
		const input = tr.querySelector( '[data-cell="qty"]' );
		const label = tr.querySelector( '[data-cell="qty-label"]' );
		input.id = 'ext-sia-adjust-qty-' + row.key;
		label.htmlFor = input.id;
		label.textContent = sprintf(
			/* translators: %s: product name */
			__( 'Quantity for %s', 'stock-audit-for-woocommerce' ),
			row.name
		);
		input.value = row.qty;
		input.addEventListener( 'input', () => {
			row.qty = input.value;
			setPreview( null );
		} );
		const mode = tr.querySelector( '[data-cell="mode"]' );
		if ( mode ) {
			mode.addEventListener( 'change', () => {
				row.mode = mode.value;
				setPreview( null );
			} );
		}
		tr.querySelector( '[data-cell="remove"]' ).addEventListener(
			'click',
			() => {
				rows = rows.filter( ( item ) => item !== row );
				tr.remove();
				changed();
			}
		);
		tbody.appendChild( tr );
		rows.push( row );
	};

	const add = ( product ) => {
		const existing = rows.find( ( row ) => row.product_id === product.id );
		if ( existing ) {
			if ( isReceipt ) {
				existing.qty = String( ( Number( existing.qty ) || 0 ) + 1 );
				existing.tr.querySelector( '[data-cell="qty"]' ).value =
					existing.qty;
				changed();
			}
			return;
		}
		addRow( {
			product_id: product.id,
			name: product.name,
			stock: product.stock_quantity,
			qty: isReceipt ? '1' : '',
			mode: '',
		} );
		changed();
	};

	adder( form.querySelector( '[data-ext-sia-adder]' ), add );

	const paste = form.querySelector( '#ext-sia-adjust-paste' );
	form.querySelector( '[data-paste-add]' ).addEventListener( 'click', () => {
		paste.value.split( /\r?\n/ ).forEach( ( text ) => {
			const parts = text.split( /[,;\t]/ ).map( ( part ) => part.trim() );
			if ( parts[ 0 ] ) {
				addRow( {
					code: parts[ 0 ],
					name: parts[ 0 ],
					stock: null,
					qty: parts[ 1 ] || '',
					mode: '',
				} );
			}
		} );
		paste.value = '';
		paste.closest( 'details' ).open = false;
		changed();
	} );

	[ 'mode', 'reason', 'location', 'note', 'supplier', 'reference' ].forEach(
		( name ) => {
			const el = field( name );
			if ( el ) {
				el.addEventListener( 'change', () => setPreview( null ) );
			}
		}
	);
	form.addEventListener( 'submit', ( event ) => event.preventDefault() );

	const body = () => ( {
		kind,
		mode: isReceipt ? 'add' : value( 'mode' ),
		reason: value( 'reason' ) ? Number( value( 'reason' ) ) : '',
		note: value( 'note' ),
		supplier: value( 'supplier' ),
		reference: value( 'reference' ),
		location: value( 'location' ) ? Number( value( 'location' ) ) : 0,
		lines: rows.map( ( row ) => {
			const line = { qty: row.qty === '' ? null : Number( row.qty ) };
			if ( row.product_id ) {
				line.product_id = row.product_id;
			} else {
				line.code = row.code;
			}
			if ( row.mode && ! isReceipt ) {
				line.mode = row.mode;
			}
			return line;
		} ),
	} );

	const run = ( path, then ) => {
		errorBox.innerHTML = '';
		previewButton.disabled = true;
		saveButton.disabled = true;
		spinner.classList.add( 'is-active' );
		request( 'POST', path, body() )
			.then( then )
			.catch( ( e ) => {
				notice( message( e ), 'error', errorBox );
				setPreview( preview );
			} )
			.finally( () => spinner.classList.remove( 'is-active' ) );
	};

	previewButton.addEventListener( 'click', () =>
		run( '/ext-sia/v1/adjustments/preview', ( plan ) => {
			// Codes become products once the server has found them.
			plan.lines.forEach( ( line ) => {
				const row = rows[ line.index ];
				if ( row ) {
					row.product_id = line.product_id;
					row.name = line.name;
					row.stock = line.current;
					row.tr.querySelector( '[data-cell="name"]' ).textContent =
						line.name;
					row.tr.querySelector( '[data-cell="stock"]' ).textContent =
						qty( line.current );
				}
			} );
			setPreview( plan );
		} )
	);

	saveButton.addEventListener( 'click', () =>
		run( '/ext-sia/v1/adjustments', ( saved ) => {
			let text;
			if ( saved.status === 'pending' ) {
				text = __(
					'Saved as "Pending approval". No stock has changed yet.',
					'stock-audit-for-woocommerce'
				);
			} else if ( saved.status === 'applying' ) {
				text = __(
					'Saved. The products are being updated in the background; the list shows when it is done.',
					'stock-audit-for-woocommerce'
				);
			} else {
				text = sprintf(
					/* translators: 1: adjustment id, 2: status */
					__(
						'Adjustment #%1$d: %2$s.',
						'stock-audit-for-woocommerce'
					),
					saved.id,
					statusLabel( saved.status )
				);
			}
			flash( text, saved.ledger_url );
			window.location.reload();
		} )
	);
}

/**
 * Starts every adjustment form on the page.
 */
export default function adjustForms() {
	document.querySelectorAll( 'form[data-ext-sia-adjust]' ).forEach( start );
}

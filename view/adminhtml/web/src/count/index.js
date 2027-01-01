/**
 * Stock count page (SPEC 7.3). The page itself is rendered in PHP
 * (CountScreenController, templates count/*.php) as a normal wp-admin
 * screen. This plain script (no React) adds, on one count:
 * - scanning: USB / Bluetooth scanners type the code and press Enter in the
 *   scan box; the phone camera reads codes too (Scanner);
 * - tally mode (+1 per scan) and quantity mode (the "How many?" dialog);
 * - the offline queue (OfflineQueue): scans wait on this device until the
 *   server has them;
 * - live updates of the lines and of other counters' work every 20 seconds;
 * - Pause, Resume and Finish counting.
 */
import apiFetch from '@wordpress/api-fetch';
import { __, _n, sprintf } from '@wordpress/i18n';
import OfflineQueue from './OfflineQueue';
import Scanner from './Scanner';
import feedback from './feedback';
import './count.scss';

const boot = window.EXT_SIA_count || {};
const MAX_SHOWN = 300;
const POLL_MS = 20000;

/**
 * Number without trailing zeros, or a dash for none.
 *
 * @param {?number} value Value.
 * @return {string} Text.
 */
function num( value ) {
	return value === null || value === undefined
		? '—'
		: String( Math.round( Number( value ) * 10000 ) / 10000 );
}

/**
 * Sets up counting on one count.
 *
 * @param {HTMLElement} root    Page wrapper.
 * @param {number}      countId Count id.
 */
function countPage( root, countId ) {
	const part = ( name ) => root.querySelector( `[data-ext-sia="${ name }"]` );
	const status = boot.status || '';
	const blind = !! boot.blind;
	const recounting = status === 'in_review';
	const canScan = [ 'open', 'counting', 'in_review' ].includes( status );

	const body = part( 'lines' );
	const template = document.getElementById( 'ext-sia-line-template' );
	const input = root.querySelector( '#ext-sia-code' );
	const search = root.querySelector( '#ext-sia-find' );
	const dialog = part( 'qty' );
	const amount = root.querySelector( '#ext-sia-amount' );

	/** Line id => { line, row }. */
	const lines = new Map();
	let waiting = [];
	let tab = 'todo';
	let asking = null;
	let last = null;
	let scanner = null;

	const isTodo = ( line ) =>
		recounting ? line.status === 'recount' : line.status === 'pending';

	const bySku = ( code ) => {
		const wanted = String( code ).toLowerCase();
		for ( const { line } of lines.values() ) {
			if ( line.sku && line.sku.toLowerCase() === wanted ) {
				return line;
			}
		}
		return null;
	};

	const pendingFor = ( line ) =>
		waiting
			.filter(
				( item ) =>
					item.mode === 'add' &&
					( item.line_id === line.id ||
						( item.code &&
							line.sku &&
							item.code.toLowerCase() ===
								line.sku.toLowerCase() ) )
			)
			.reduce( ( sum, item ) => sum + Number( item.qty ), 0 );

	const focus = () => window.setTimeout( () => input && input.focus(), 50 );

	/**
	 * Writes a line's values into its row.
	 *
	 * @param {HTMLElement} row  Table row.
	 * @param {Object}      line Line (counter view).
	 */
	const paint = ( row, line ) => {
		const cell = ( name ) =>
			row.querySelector( `[data-ext-sia="${ name }"]` );
		row.dataset.line = JSON.stringify( line );
		cell( 'enter' ).textContent = line.name;
		cell( 'enter' ).disabled = ! canScan;
		const meta = [ line.sku, line.section ].filter( Boolean );
		if ( line.recount ) {
			meta.push( __( 'Recount', 'stock-audit-for-woocommerce' ) );
		}
		cell( 'meta' ).textContent = meta.join( ' · ' );
		cell( 'counted' ).textContent = num( line.counted_qty );
		const extra = pendingFor( line );
		cell( 'pending' ).textContent = extra > 0 ? '+' + num( extra ) : '';
		const stock = cell( 'stock' );
		if ( stock ) {
			stock.textContent =
				! blind &&
				line.stock_quantity !== undefined &&
				line.stock_quantity !== null
					? sprintf(
							/* translators: %s: quantity in stock */
							__( 'of %s', 'stock-audit-for-woocommerce' ),
							num( line.stock_quantity )
					  )
					: '';
		}
		const image = cell( 'image' );
		if (
			image &&
			line.image &&
			image.getAttribute( 'src' ) !== line.image
		) {
			image.src = line.image;
			image.hidden = false;
			const none = cell( 'noimg' );
			if ( none ) {
				none.remove();
			}
		}
	};

	/**
	 * Adds or updates a line.
	 *
	 * @param {Object} line Line (counter view).
	 */
	const merge = ( line ) => {
		let entry = lines.get( line.id );
		if ( ! entry ) {
			const row = template.content.firstElementChild.cloneNode( true );
			body.appendChild( row );
			entry = { line, row };
			lines.set( line.id, entry );
		}
		entry.line = line;
		paint( entry.row, line );
	};

	/**
	 * Shows the lines of the current tab that match the search, and the
	 * totals.
	 */
	const filter = () => {
		const words = search ? search.value.trim().toLowerCase() : '';
		let todo = 0;
		let shown = 0;
		let matching = 0;
		for ( const { line, row } of lines.values() ) {
			const lineTodo = isTodo( line );
			todo += lineTodo ? 1 : 0;
			const match =
				( tab === 'todo' ) === lineTodo &&
				( ! words ||
					( line.name + ' ' + line.sku )
						.toLowerCase()
						.includes( words ) );
			matching += match ? 1 : 0;
			const show = match && shown < MAX_SHOWN;
			shown += show ? 1 : 0;
			row.hidden = ! show;
		}
		part( 'todo-count' ).textContent = String( todo );
		part( 'done-count' ).textContent = String( lines.size - todo );
		part( 'left' ).textContent = sprintf(
			/* translators: 1: lines left, 2: all lines */
			__( '%1$d of %2$d left', 'stock-audit-for-woocommerce' ),
			todo,
			lines.size
		);
		part( 'empty' ).hidden = matching > 0;
		part( 'more' ).hidden = matching <= MAX_SHOWN;
	};

	/**
	 * Saved / waiting, and the Finish button (not while scans wait).
	 */
	const paintSync = () => {
		const sync = part( 'sync' );
		sync.textContent = waiting.length
			? sprintf(
					/* translators: %d: scans not yet saved */
					_n(
						'%d waiting',
						'%d waiting',
						waiting.length,
						'stock-audit-for-woocommerce'
					),
					waiting.length
			  )
			: __( 'Saved', 'stock-audit-for-woocommerce' );
		sync.classList.toggle( 'is-waiting', waiting.length > 0 );
		const finish = root.querySelector( '[data-ext-sia-action="finish"]' );
		if ( finish ) {
			finish.disabled = waiting.length > 0;
		}
		for ( const { line, row } of lines.values() ) {
			const extra = pendingFor( line );
			row.querySelector( '[data-ext-sia="pending"]' ).textContent =
				extra > 0 ? '+' + num( extra ) : '';
		}
	};

	/**
	 * The result of the latest scan, under the scan box.
	 */
	const paintLast = () => {
		const box = part( 'last' );
		if ( ! box || ! last ) {
			return;
		}
		box.hidden = false;
		box.classList.toggle( 'notice-success', last.ok );
		box.classList.toggle( 'notice-error', ! last.ok );
		let name = last.code;
		let text = last.message || '';
		if ( last.ok ) {
			const current =
				last.lineId && lines.has( last.lineId )
					? lines.get( last.lineId ).line
					: null;
			name = current ? current.name : last.code;
			text =
				! current && last.waiting
					? __(
							'Sent, waiting for the server…',
							'stock-audit-for-woocommerce'
					  )
					: sprintf(
							/* translators: %s: quantity */
							__( 'Counted: %s', 'stock-audit-for-woocommerce' ),
							num( current ? current.counted_qty : null )
					  );
		}
		part( 'last-name' ).textContent = name;
		part( 'last-text' ).textContent = text;
	};

	const showError = ( message ) => {
		const box = part( 'error' );
		box.querySelector( 'p' ).textContent = message;
		box.hidden = ! message;
	};

	// The lines the page was rendered with.
	body.querySelectorAll( 'tr[data-line]' ).forEach( ( row ) => {
		try {
			const line = JSON.parse( row.dataset.line );
			lines.set( line.id, { line, row } );
		} catch ( e ) {
			// A row that cannot be read stays as rendered.
		}
	} );

	const queue = new OfflineQueue( countId, boot.userId, ( event, data ) => {
		if ( event === 'queue' ) {
			waiting = [ ...data ];
			paintSync();
		} else if ( event === 'offline' ) {
			part( 'offline' ).hidden = ! data;
		} else if ( event === 'blocked' ) {
			const box = part( 'blocked' );
			box.hidden = false;
			part( 'blocked-text' ).textContent =
				data +
				' ' +
				sprintf(
					/* translators: %d: scans */
					_n(
						'%d scan is not saved.',
						'%d scans are not saved.',
						waiting.length,
						'stock-audit-for-woocommerce'
					),
					waiting.length
				);
		} else if ( event === 'saved' ) {
			merge( data.result.line );
			filter();
			last = { ok: true, lineId: data.result.line.id };
			paintLast();
		} else if ( event === 'failed' ) {
			feedback( false );
			last = {
				ok: false,
				message: data.result.message,
				code: data.item.code || '',
			};
			paintLast();
		}
	} );
	waiting = [ ...queue.items ];
	paintSync();
	filter();
	queue.flush();
	window.addEventListener( 'pagehide', () => queue.destroy() );

	part( 'retry' ).addEventListener( 'click', () => {
		part( 'blocked' ).hidden = true;
		queue.retry();
	} );
	part( 'discard' ).addEventListener( 'click', () => {
		if (
			// eslint-disable-next-line no-alert -- Throwing scans away cannot be undone; a native dialog works with the keyboard and screen readers.
			window.confirm(
				__(
					'Throw away the scans that are not saved?',
					'stock-audit-for-woocommerce'
				)
			)
		) {
			part( 'blocked' ).hidden = true;
			queue.clear();
		}
	} );

	/*
	 * Quantity dialog.
	 */
	const openDialog = ( line, code ) => {
		asking = { line, code };
		part( 'qty-name' ).textContent = line ? line.name : code;
		const stock = part( 'qty-stock' );
		if ( stock ) {
			stock.textContent =
				line &&
				line.stock_quantity !== undefined &&
				line.stock_quantity !== null
					? sprintf(
							/* translators: %s: quantity */
							__( 'In stock: %s', 'stock-audit-for-woocommerce' ),
							num( line.stock_quantity )
					  )
					: '';
		}
		amount.value =
			line && line.counted_qty !== null && line.counted_qty !== undefined
				? String( line.counted_qty )
				: '';
		part( 'qty-save' ).disabled = amount.value === '';
		if ( typeof dialog.showModal === 'function' ) {
			dialog.showModal();
		} else {
			dialog.setAttribute( 'open', '' );
		}
		amount.focus();
		amount.select();
	};

	const closeDialog = () => {
		asking = null;
		if ( typeof dialog.close === 'function' && dialog.open ) {
			dialog.close();
		} else {
			dialog.removeAttribute( 'open' );
		}
		focus();
	};

	amount.addEventListener( 'input', () => {
		part( 'qty-save' ).disabled = amount.value === '';
	} );
	part( 'qty-cancel' ).addEventListener( 'click', closeDialog );
	dialog.addEventListener( 'cancel', ( event ) => {
		event.preventDefault();
		closeDialog();
	} );
	part( 'qty-form' ).addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		const value = parseFloat( String( amount.value ).replace( ',', '.' ) );
		if ( ! asking || Number.isNaN( value ) || value < 0 ) {
			return;
		}
		const scan = asking.line
			? { line_id: asking.line.id, qty: value, mode: 'set' }
			: { code: asking.code, qty: value, mode: 'set' };
		feedback( true );
		last = {
			ok: true,
			waiting: true,
			lineId: asking.line ? asking.line.id : 0,
			code: asking.code,
		};
		queue.add( scan );
		paintLast();
		closeDialog();
	} );

	/*
	 * Scanning.
	 */
	const mode = () => {
		const checked = root.querySelector(
			'input[name="ext_sia_mode"]:checked'
		);
		return checked ? checked.value : 'tally';
	};

	const scanned = ( raw ) => {
		const value = String( raw ).trim();
		if ( ! value ) {
			return;
		}
		if ( input ) {
			input.value = '';
		}
		const line = bySku( value );
		if ( mode() === 'qty' ) {
			openDialog( line, value );
			return;
		}
		feedback( true );
		last = {
			ok: true,
			waiting: true,
			lineId: line ? line.id : 0,
			code: value,
		};
		queue.add( { code: value, qty: 1, mode: 'add' } );
		paintLast();
		focus();
	};

	const form = part( 'scan-form' );
	if ( form ) {
		form.addEventListener( 'submit', ( event ) => {
			event.preventDefault();
			scanned( input.value );
		} );
		root.querySelectorAll( 'input[name="ext_sia_mode"]' ).forEach(
			( radio ) => radio.addEventListener( 'change', focus )
		);
	}

	const cameraButton = part( 'camera' );
	const cameraBox = part( 'scanner' );
	const cameraError = part( 'camera-error' );
	const closeCamera = () => {
		if ( scanner ) {
			scanner.stop();
		}
		cameraBox.hidden = true;
		cameraButton.setAttribute( 'aria-expanded', 'false' );
		cameraButton.textContent = __(
			'Camera',
			'stock-audit-for-woocommerce'
		);
	};
	if ( cameraButton && cameraBox ) {
		cameraButton.addEventListener( 'click', () => {
			if ( ! cameraBox.hidden ) {
				closeCamera();
				return;
			}
			cameraError.hidden = true;
			cameraBox.querySelector( '.ext-sia-scanner__view' ).hidden = false;
			cameraBox.hidden = false;
			cameraButton.setAttribute( 'aria-expanded', 'true' );
			cameraButton.textContent = __(
				'Close camera',
				'stock-audit-for-woocommerce'
			);
			scanner =
				scanner ||
				new Scanner(
					cameraBox,
					( code ) => scanned( code ),
					( message ) => {
						cameraBox.querySelector(
							'.ext-sia-scanner__view'
						).hidden = true;
						cameraError.querySelector( 'p' ).textContent = message;
						cameraError.hidden = false;
					}
				);
			scanner.start();
		} );
		window.addEventListener( 'pagehide', closeCamera );
	}

	/*
	 * Lines: tabs, search, tap a line to type its quantity.
	 */
	root.querySelectorAll( '[data-ext-sia-tab]' ).forEach( ( link ) => {
		link.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			tab = link.dataset.extSiaTab;
			root.querySelectorAll( '[data-ext-sia-tab]' ).forEach(
				( other ) => {
					const on = other === link;
					other.classList.toggle( 'current', on );
					if ( on ) {
						other.setAttribute( 'aria-current', 'page' );
					} else {
						other.removeAttribute( 'aria-current' );
					}
				}
			);
			filter();
		} );
	} );
	if ( search ) {
		search.addEventListener( 'input', filter );
	}
	body.addEventListener( 'click', ( event ) => {
		const row = event.target.closest( 'tr.ext-sia-line' );
		if ( ! row || ! canScan || ! row.dataset.line ) {
			return;
		}
		const line = JSON.parse( row.dataset.line );
		openDialog( line, line.sku );
	} );

	/*
	 * Pause, resume, finish: the server changes the state, then the page is
	 * shown again with the new state.
	 */
	root.querySelectorAll( '[data-ext-sia-action]' ).forEach( ( button ) => {
		button.addEventListener( 'click', () => {
			const question = button.dataset.confirm;
			// eslint-disable-next-line no-alert -- Finishing ends counting for everyone; a native dialog works with the keyboard and screen readers.
			if ( question && ! window.confirm( question ) ) {
				return;
			}
			button.disabled = true;
			showError( '' );
			apiFetch( {
				path: `/ext-sia/v1/counts/${ countId }/${ button.dataset.extSiaAction }`,
				method: 'POST',
			} )
				.then( () => window.location.reload() )
				.catch( ( error ) => {
					button.disabled = false;
					showError( error.message );
				} );
		} );
	} );

	/*
	 * Other counters' progress and state changes.
	 */
	const refresh = async () => {
		const count = await apiFetch( {
			path: `/ext-sia/v1/counts/${ countId }`,
		} );
		if ( count.status !== status ) {
			window.location.reload();
			return;
		}
		for ( let page = 1; page <= 40; page++ ) {
			const rows = await apiFetch( {
				path: `/ext-sia/v1/counts/${ countId }/lines?mine=1&view=counter&per_page=500&page=${ page }`,
			} );
			rows.forEach( merge );
			if ( rows.length < 500 ) {
				break;
			}
		}
		filter();
		paintLast();
	};
	window.setInterval( () => {
		if ( ! document.hidden && ! queue.items.length && ! asking ) {
			refresh().catch( () => {} );
		}
	}, POLL_MS );
}

const root = document.getElementById( 'ext-sia-count-root' );
const countId = parseInt( boot.countId, 10 ) || 0;
if ( root && countId > 0 && root.dataset.count ) {
	countPage( root, countId );
}

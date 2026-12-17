/**
 * Shared behaviour of the server-rendered admin pages: forms and buttons
 * that call a REST route, dialogs, enhanced selects (selectWoo, as on
 * WooCommerce's own screens), export buttons and notices.
 */
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { message, request, serialize } from './rest';

const FLASH = 'ext-sia-flash';

/**
 * Shows a notice at the top of the page.
 *
 * @param {string}  text   Text.
 * @param {string}  status success, error, warning or info.
 * @param {Element} where  Element to put it in (default: after the heading).
 * @param {Object}  link   Optional link after the text: { url, text }.
 * @param {Array}   items  Optional list under the text.
 * @return {Element} The notice.
 */
export function notice(
	text,
	status = 'success',
	where = null,
	link = null,
	items = []
) {
	const box = document.createElement( 'div' );
	box.className = `notice notice-${ status } is-dismissible inline`;
	box.setAttribute( 'role', status === 'error' ? 'alert' : 'status' );
	const p = document.createElement( 'p' );
	p.textContent = text;
	if ( link && link.url ) {
		const a = document.createElement( 'a' );
		a.href = link.url;
		a.textContent = link.text;
		p.append( ' ', a );
	}
	box.appendChild( p );
	if ( items && items.length ) {
		const list = document.createElement( 'ul' );
		items.forEach( ( item ) => {
			const li = document.createElement( 'li' );
			li.textContent = item;
			list.appendChild( li );
		} );
		box.appendChild( list );
	}
	const close = document.createElement( 'button' );
	close.type = 'button';
	close.className = 'notice-dismiss';
	close.innerHTML =
		'<span class="screen-reader-text">' +
		__( 'Dismiss this notice.', 'stock-audit-for-woocommerce' ) +
		'</span>';
	close.addEventListener( 'click', () => box.remove() );
	box.appendChild( close );
	const anchor = where || document.querySelector( '.wrap .wp-header-end' );
	if ( where ) {
		where.innerHTML = '';
		where.appendChild( box );
	} else if ( anchor ) {
		anchor.after( box );
	}
	return box;
}

/**
 * Keeps a notice for the next page load (after a reload).
 *
 * @param {string} text  Text.
 * @param {string} url   Optional ledger link shown after the text.
 * @param {Array}  items Optional list under the text.
 */
export function flash( text, url = '', items = [] ) {
	try {
		window.sessionStorage.setItem(
			FLASH,
			JSON.stringify( { text, url, items } )
		);
	} catch ( e ) {}
}

/**
 * What happens after a form or button succeeded.
 *
 * @param {HTMLElement} el   Form or button.
 * @param {*}           data Response.
 */
function done( el, data ) {
	const text = el.dataset.success
		? el.dataset.success.replace( /%id%/g, data && data.id ? data.id : '' )
		: '';
	const then = el.dataset.then || 'reload';
	el.dispatchEvent(
		new CustomEvent( 'ext-sia-done', { bubbles: true, detail: data } )
	);
	if ( then === 'event' ) {
		return;
	}
	if ( then === 'none' ) {
		if ( text ) {
			notice( text );
		}
		return;
	}
	// Products an apply had to leave out (count apply).
	const skipped =
		data && Array.isArray( data.skipped )
			? data.skipped.map( ( s ) => '#' + s.product_id + ': ' + s.message )
			: [];
	if ( text || skipped.length ) {
		flash( text, '', skipped );
	}
	if ( then.startsWith( 'url:' ) ) {
		let url = then.slice( 4 );
		if ( data && data.id ) {
			// The page link may hold the placeholder URL-encoded.
			url = url.replace( /%(25)?id%(25)?/g, data.id );
		}
		window.location.href = url;
		return;
	}
	if ( then === 'reload' ) {
		window.location.reload();
	}
}

/**
 * Error box of a form or button: a ".ext-sia-form-error" inside the
 * form or dialog, else the page notice.
 *
 * @param {HTMLElement} el    Form or button.
 * @param {*}           error Error.
 */
function failed( el, error ) {
	const box =
		( el.closest( 'dialog' ) || el ).querySelector(
			'.ext-sia-form-error'
		) || null;
	notice( message( error ), 'error', box );
}

/**
 * Sets a form or button busy.
 *
 * @param {HTMLElement} el Element.
 * @param {boolean}     on Busy or not.
 */
function busy( el, on ) {
	const buttons =
		el.tagName === 'FORM'
			? el.querySelectorAll(
					'button[type="submit"], input[type="submit"]'
			  )
			: [ el ];
	buttons.forEach( ( b ) => {
		b.disabled = on;
		b.classList.toggle( 'is-busy', on );
	} );
	el.setAttribute( 'aria-busy', on ? 'true' : 'false' );
}

/**
 * Lets page scripts change a request body before it is sent: they listen
 * for "ext-sia-body" and edit event.detail.body, or set
 * event.detail.cancel to a message to stop the request.
 *
 * @param {HTMLElement} el   Form or button.
 * @param {Object}      body Body.
 * @return {Object} detail: body, cancel.
 */
function prepare( el, body ) {
	const detail = { body, cancel: '' };
	el.dispatchEvent(
		new CustomEvent( 'ext-sia-body', { bubbles: true, detail } )
	);
	return detail;
}

/**
 * Forms with data-rest="METHOD /path" send their fields as JSON.
 */
function restForms() {
	document.addEventListener( 'submit', ( event ) => {
		const form = event.target;
		if ( ! ( form instanceof HTMLFormElement ) || ! form.dataset.rest ) {
			return;
		}
		event.preventDefault();
		if (
			form.dataset.confirm &&
			// eslint-disable-next-line no-alert -- Confirm a change that is hard to undo.
			! window.confirm( form.dataset.confirm )
		) {
			return;
		}
		let body = serialize( form );
		if ( form.dataset.wrap ) {
			body = { [ form.dataset.wrap ]: body };
		}
		const box = ( form.closest( 'dialog' ) || form ).querySelector(
			'.ext-sia-form-error'
		);
		if ( box ) {
			box.innerHTML = '';
		}
		const ready = prepare( form, body );
		if ( ready.cancel ) {
			failed( form, { message: ready.cancel } );
			return;
		}
		const [ method, path ] = form.dataset.rest.split( ' ' );
		busy( form, true );
		request( method, path, ready.body )
			.then( ( data ) => done( form, data ) )
			.catch( ( error ) => failed( form, error ) )
			.finally( () => busy( form, false ) );
	} );
}

/**
 * Buttons with data-rest="METHOD /path" (and an optional data-body JSON).
 */
function restButtons() {
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( 'button[data-rest]' );
		if ( ! button || button.form?.dataset.rest ) {
			return;
		}
		event.preventDefault();
		if (
			button.dataset.confirm &&
			// eslint-disable-next-line no-alert -- Confirm a change that is hard to undo.
			! window.confirm( button.dataset.confirm )
		) {
			return;
		}
		let body;
		if ( button.dataset.body ) {
			body = JSON.parse( button.dataset.body );
		}
		const ready = prepare( button, body );
		if ( ready.cancel ) {
			failed( button, { message: ready.cancel } );
			return;
		}
		const [ method, path ] = button.dataset.rest.split( ' ' );
		busy( button, true );
		request( method, path, ready.body )
			.then( ( data ) => done( button, data ) )
			.catch( ( error ) => failed( button, error ) )
			.finally( () => busy( button, false ) );
	} );
}

/**
 * Dialogs: data-open="#id" opens one (data-fill JSON fills its fields by
 * name, data-text JSON fills [data-slot] elements, data-action replaces the
 * form's data-rest), [data-close] closes.
 */
function dialogs() {
	document.addEventListener( 'click', ( event ) => {
		const opener = event.target.closest( '[data-open]' );
		if ( opener ) {
			const dialog = document.querySelector( opener.dataset.open );
			if ( dialog && typeof dialog.showModal === 'function' ) {
				event.preventDefault();
				const form = dialog.querySelector( 'form' );
				if ( form ) {
					form.reset();
					const box = dialog.querySelector( '.ext-sia-form-error' );
					if ( box ) {
						box.innerHTML = '';
					}
				}
				const fill = opener.dataset.fill
					? JSON.parse( opener.dataset.fill )
					: {};
				Object.keys( fill ).forEach( ( name ) => {
					dialog
						.querySelectorAll( `[name="${ name }"]` )
						.forEach( ( field ) => {
							if ( field.type === 'checkbox' ) {
								field.checked = !! fill[ name ];
							} else {
								field.value = fill[ name ];
							}
						} );
				} );
				const text = opener.dataset.text
					? JSON.parse( opener.dataset.text )
					: {};
				Object.keys( text ).forEach( ( slot ) => {
					dialog
						.querySelectorAll( `[data-slot="${ slot }"]` )
						.forEach( ( el ) => {
							el.textContent = text[ slot ];
						} );
				} );
				if ( form && opener.dataset.action && form.dataset.rest ) {
					form.dataset.rest = opener.dataset.action;
				}
				dialog.showModal();
				dialog.dispatchEvent( new CustomEvent( 'ext-sia-open' ) );
			}
			return;
		}
		const closer = event.target.closest( '[data-close]' );
		if ( closer && closer.closest( 'dialog' ) ) {
			event.preventDefault();
			closer.closest( 'dialog' ).close();
		}
	} );
}

/**
 * Enhanced selects. select.ext-sia-select gets selectWoo; select
 * .ext-sia-product-search searches products by name or SKU.
 *
 * @param {Element} scope Where to look.
 */
export function selects( scope = document ) {
	const $ = window.jQuery;
	if ( ! $ || ! $.fn.selectWoo ) {
		return;
	}
	$( scope )
		.find( 'select.ext-sia-select' )
		.filter( ':not(.select2-hidden-accessible)' )
		.each( function () {
			$( this ).selectWoo( {
				width: '100%',
				allowClear: ! this.multiple && !! this.dataset.placeholder,
				placeholder: this.dataset.placeholder || '',
			} );
		} );
	$( scope )
		.find( 'select.ext-sia-product-search' )
		.filter( ':not(.select2-hidden-accessible)' )
		.each( function () {
			$( this ).selectWoo( {
				width: '100%',
				minimumInputLength: 2,
				allowClear: ! this.multiple,
				placeholder:
					this.dataset.placeholder ||
					__( 'Name or SKU', 'stock-audit-for-woocommerce' ),
				ajax: {
					delay: 300,
					transport( params, success, failure ) {
						const term = encodeURIComponent(
							params.data.term || ''
						);
						apiFetch( {
							path: `/ext-sia/v1/products/search?search=${ term }`,
						} ).then( success, failure );
					},
					processResults: ( rows ) => ( {
						results: rows.map( ( row ) => ( {
							id: row.id,
							text: row.name + ' (#' + row.id + ')',
							row,
						} ) ),
					} ),
				},
			} );
		} );
}

/**
 * Export buttons: data-export="report:format" with data-filters JSON.
 * Queues the export, waits for it and starts the download.
 */
function exportsButtons() {
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( 'button[data-export]' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		const group =
			button.closest( '.ext-sia-export-links' ) || button.parentNode;
		const box = button.closest( '.ext-sia-export' ) || group;
		const status = box.querySelector( '[data-export-status]' );
		const [ report, format ] = button.dataset.export.split( ':' );
		const filters = group.dataset.filters
			? JSON.parse( group.dataset.filters )
			: {};
		const all = box.querySelectorAll( 'button[data-export]' );
		const menu = button.closest( 'details' );
		if ( menu ) {
			menu.open = false;
		}
		const say = ( text, isError ) => {
			if ( status ) {
				status.textContent = text;
				status.classList.toggle( 'ext-sia-diff--down', !! isError );
			}
		};
		const stop = () => all.forEach( ( b ) => ( b.disabled = false ) );
		all.forEach( ( b ) => ( b.disabled = true ) );
		say( __( 'Preparing…', 'stock-audit-for-woocommerce' ) );
		const follow = ( id ) => {
			request( 'GET', '/ext-sia/v1/exports/' + id )
				.then( ( row ) => {
					if ( row.status === 'done' && row.download_url ) {
						stop();
						if ( status ) {
							status.innerHTML = '';
							const link = document.createElement( 'a' );
							link.href = row.download_url;
							link.textContent = row.file_name;
							status.appendChild( link );
						}
						window.location.href = row.download_url;
					} else if ( row.status === 'failed' ) {
						stop();
						say(
							row.error ||
								__(
									'The export failed.',
									'stock-audit-for-woocommerce'
								),
							true
						);
					} else {
						if ( row.rows ) {
							say(
								sprintf(
									/* translators: %s: rows written so far */
									__(
										'Preparing… %s rows',
										'stock-audit-for-woocommerce'
									),
									row.rows
								)
							);
						}
						window.setTimeout( () => follow( id ), 1500 );
					}
				} )
				.catch( ( error ) => {
					stop();
					say( message( error ), true );
				} );
		};
		request( 'POST', '/ext-sia/v1/exports', { report, format, filters } )
			.then( ( row ) => follow( row.id ) )
			.catch( ( error ) => {
				stop();
				say( message( error ), true );
			} );
	} );
}

/**
 * Closes open export menus on a click outside them or on Escape.
 */
function menus() {
	const close = ( except ) =>
		document
			.querySelectorAll( '.ext-sia-export__menu[open]' )
			.forEach( ( menu ) => {
				if ( menu !== except ) {
					menu.open = false;
				}
			} );
	document.addEventListener( 'click', ( event ) =>
		close( event.target.closest( '.ext-sia-export__menu' ) )
	);
	document.addEventListener( 'keydown', ( event ) => {
		if ( event.key === 'Escape' ) {
			close( null );
		}
	} );
}

/**
 * "Copy link" buttons (data-copy="text").
 */
function copyButtons() {
	document.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( 'button[data-copy]' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		const text = button.dataset.copy;
		if ( window.navigator.clipboard ) {
			window.navigator.clipboard
				.writeText( text )
				.then( () =>
					notice(
						__( 'Link copied.', 'stock-audit-for-woocommerce' )
					)
				)
				.catch( () => notice( text, 'info' ) );
		} else {
			notice( text, 'info' );
		}
	} );
}

/**
 * Selects with data-go navigate to their option's value (a URL).
 */
function goSelects() {
	document.addEventListener( 'change', ( event ) => {
		const select = event.target;
		if (
			select.matches &&
			select.matches( 'select[data-go]' ) &&
			select.value
		) {
			window.location.href = select.value;
		}
	} );
}

/**
 * Selects with data-submit send their form when changed; an element with
 * data-refresh="ms" reloads the page after that long (running jobs).
 */
function autoSubmit() {
	document.addEventListener( 'change', ( event ) => {
		const field = event.target;
		if ( field.matches && field.matches( '[data-submit]' ) && field.form ) {
			field.form.submit();
		}
	} );
	const refresh = document.querySelector( '[data-refresh]' );
	if ( refresh ) {
		window.setTimeout(
			() => window.location.reload(),
			Number( refresh.dataset.refresh ) || 5000
		);
	}
}

/**
 * Elements with data-show-if="field=value,value" show only while the named
 * field (radio, select or checkbox in the same form) has one of those
 * values. Fields inside a hidden element are disabled, so they are not sent.
 */
function showIf() {
	const valueOf = ( scope, name ) => {
		const fields = scope.querySelectorAll( `[name="${ name }"]` );
		for ( const field of fields ) {
			if ( field.type === 'radio' || field.type === 'checkbox' ) {
				if ( field.checked ) {
					return field.value;
				}
			} else {
				return field.value;
			}
		}
		return '';
	};
	const update = () => {
		document.querySelectorAll( '[data-show-if]' ).forEach( ( el ) => {
			const [ name, values ] = el.dataset.showIf.split( '=' );
			const scope = el.closest( 'form' ) || document;
			const on = values.split( ',' ).includes( valueOf( scope, name ) );
			el.hidden = ! on;
		} );
		document.querySelectorAll( '[data-show-if]' ).forEach( ( el ) => {
			const off = !! el.closest( '[hidden]' );
			el.querySelectorAll( 'input, select, textarea' ).forEach(
				( field ) => {
					field.disabled = off;
				}
			);
		} );
	};
	document.addEventListener( 'change', update );
	update();
}

/**
 * Links with data-url-base get query arguments from the fields marked
 * data-param="name" in the same [data-url-group] (print sheet options).
 */
function urlLinks() {
	const build = ( link ) => {
		const url = new URL( link.dataset.urlBase, window.location.href );
		const group = link.closest( '[data-url-group]' ) || document;
		group.querySelectorAll( '[data-param]' ).forEach( ( field ) => {
			let value = field.value;
			if ( field.type === 'checkbox' ) {
				value = field.checked ? field.value : '';
			}
			if ( value !== '' && value !== '0' ) {
				url.searchParams.set( field.dataset.param, value );
			} else {
				url.searchParams.delete( field.dataset.param );
			}
		} );
		link.href = url.toString();
	};
	document.addEventListener( 'change', ( event ) => {
		const group =
			event.target.closest && event.target.closest( '[data-url-group]' );
		if ( group ) {
			group.querySelectorAll( 'a[data-url-base]' ).forEach( build );
		}
	} );
	document.addEventListener( 'click', ( event ) => {
		const link =
			event.target.closest && event.target.closest( 'a[data-url-base]' );
		if ( link ) {
			build( link );
		}
	} );
}

/**
 * Starts the shared behaviour.
 */
export default function start() {
	restForms();
	restButtons();
	dialogs();
	exportsButtons();
	menus();
	copyButtons();
	goSelects();
	autoSubmit();
	showIf();
	urlLinks();
	// selectWoo may print after this script; wait for the page to load.
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', () => selects() );
	} else {
		selects();
	}
	try {
		const saved = JSON.parse(
			window.sessionStorage.getItem( FLASH ) || 'null'
		);
		window.sessionStorage.removeItem( FLASH );
		if ( saved && ( saved.text || ( saved.items || [] ).length ) ) {
			notice(
				saved.text,
				( saved.items || [] ).length ? 'warning' : 'success',
				null,
				saved.url
					? {
							url: saved.url,
							text: __(
								'See it in the ledger',
								'stock-audit-for-woocommerce'
							),
					  }
					: null,
				saved.items || []
			);
		}
	} catch ( e ) {}
}

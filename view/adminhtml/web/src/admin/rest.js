/**
 * REST helpers for the ext-sia/v1 namespace and form serialisation for the
 * server-rendered admin pages.
 */
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';

/**
 * Calls a REST route.
 *
 * @param {string} method HTTP method.
 * @param {string} path   Path, e.g. "/ext-sia/v1/ledger".
 * @param {Object} data   Body (not for GET).
 * @return {Promise<*>} Response data.
 */
export function request( method, path, data ) {
	const options = { path, method: method || 'GET' };
	if ( data !== undefined && options.method !== 'GET' ) {
		options.data = data;
	}
	return apiFetch( options );
}

/**
 * Message of a failed request.
 *
 * @param {*} error Error.
 * @return {string} Message.
 */
export function message( error ) {
	return (
		( error && error.message ) ||
		__( 'Something went wrong. Try again.', 'stock-audit-for-woocommerce' )
	);
}

/**
 * Typed value of a field.
 *
 * @param {HTMLElement} field Field.
 * @return {*} Value, or undefined to leave it out.
 */
function fieldValue( field ) {
	const type = field.dataset.type || '';
	if ( field.type === 'checkbox' ) {
		if ( type === 'bool' ) {
			return field.checked;
		}
		if ( ! field.checked ) {
			return undefined;
		}
	}
	if ( field.type === 'radio' && ! field.checked ) {
		return undefined;
	}
	if ( field.tagName === 'SELECT' && field.multiple ) {
		const values = Array.from( field.selectedOptions ).map( ( o ) =>
			type === 'int' ? parseInt( o.value, 10 ) : o.value
		);
		return values;
	}
	const raw = field.value;
	if ( raw === '' && ! field.hasAttribute( 'data-keep-empty' ) ) {
		return undefined;
	}
	if ( type === 'int' ) {
		return parseInt( raw, 10 );
	}
	if ( type === 'number' ) {
		return Number( raw );
	}
	if ( type === 'bool' ) {
		return raw === '1' || raw === 'true';
	}
	if ( type === 'json' ) {
		try {
			return JSON.parse( raw );
		} catch ( e ) {
			return undefined;
		}
	}
	return raw;
}

/**
 * Puts a value at a bracket path ("lines[0][qty]", "scope[product][]").
 *
 * @param {Object} target Object.
 * @param {string} name   Field name.
 * @param {*}      value  Value.
 */
function assign( target, name, value ) {
	const parts = name.replace( /\]/g, '' ).split( '[' );
	let node = target;
	parts.forEach( ( part, i ) => {
		const last = i === parts.length - 1;
		if ( last ) {
			if ( part === '' ) {
				return;
			}
			if ( Array.isArray( value ) && Array.isArray( node[ part ] ) ) {
				node[ part ] = node[ part ].concat( value );
			} else {
				node[ part ] = value;
			}
			return;
		}
		const next = parts[ i + 1 ];
		if ( next === '' ) {
			// "name[]": a list.
			if ( ! Array.isArray( node[ part ] ) ) {
				node[ part ] = [];
			}
			if ( Array.isArray( value ) ) {
				node[ part ] = node[ part ].concat( value );
			} else {
				node[ part ].push( value );
			}
			node = null;
			return;
		}
		if ( node === null ) {
			return;
		}
		if ( typeof node[ part ] !== 'object' || node[ part ] === null ) {
			node[ part ] = {};
		}
		node = node[ part ];
	} );
}

/**
 * A form's named fields as a JSON body. Fields marked data-type get typed
 * values; empty fields are left out (data-keep-empty keeps them); lists
 * of objects keyed by number ("lines[3][qty]") become arrays.
 *
 * @param {HTMLFormElement} form Form.
 * @return {Object} Body.
 */
export function serialize( form ) {
	const body = {};
	Array.from( form.elements ).forEach( ( field ) => {
		if ( ! field.name || field.disabled || field.dataset.skip ) {
			return;
		}
		if ( field.closest( '[data-ext-sia-template]' ) ) {
			return;
		}
		const value = fieldValue( field );
		if ( value === undefined ) {
			return;
		}
		assign( body, field.name, value );
	} );
	return arrays( body );
}

/**
 * Turns objects whose keys are all numbers into arrays (in key order).
 *
 * @param {*} value Value.
 * @return {*} Value.
 */
function arrays( value ) {
	if ( Array.isArray( value ) ) {
		return value.map( arrays );
	}
	if ( value && typeof value === 'object' ) {
		const keys = Object.keys( value );
		if ( keys.length && keys.every( ( k ) => /^\d+$/.test( k ) ) ) {
			return keys
				.sort( ( a, b ) => a - b )
				.map( ( k ) => arrays( value[ k ] ) );
		}
		const out = {};
		keys.forEach( ( k ) => {
			out[ k ] = arrays( value[ k ] );
		} );
		return out;
	}
	return value;
}

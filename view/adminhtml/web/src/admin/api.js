/**
 * REST helpers for the ext-sia/v1 namespace.
 */
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';

const BASE = '/ext-sia/v1';

/**
 * GET a ext-sia/v1 route.
 *
 * @param {string} route Route, e.g. "/ledger".
 * @param {Object} query Query arguments (arrays are sent comma-separated).
 * @return {Promise<*>} Response data.
 */
export function get( route, query = {} ) {
	return apiFetch( { path: addQueryArgs( BASE + route, flatten( query ) ) } );
}

/**
 * POST to a ext-sia/v1 route.
 *
 * @param {string} route Route.
 * @param {Object} data  Body.
 * @return {Promise<*>} Response data.
 */
export function post( route, data ) {
	return apiFetch( { path: BASE + route, method: 'POST', data } );
}

/**
 * DELETE a ext-sia/v1 route.
 *
 * @param {string} route Route.
 * @return {Promise<*>} Response data.
 */
export function del( route ) {
	return apiFetch( { path: BASE + route, method: 'DELETE' } );
}

/**
 * Turns array values into comma lists and drops empty values.
 *
 * @param {Object} query Query.
 * @return {Object} Flat query.
 */
export function flatten( query ) {
	const out = {};
	Object.keys( query ).forEach( ( key ) => {
		const value = query[ key ];
		if ( Array.isArray( value ) ) {
			if ( value.length ) {
				out[ key ] = value.join( ',' );
			}
		} else if (
			value !== '' &&
			value !== null &&
			value !== undefined &&
			value !== false
		) {
			out[ key ] = value;
		}
	} );
	return out;
}

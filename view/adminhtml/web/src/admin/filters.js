/**
 * Ledger filters: the same keys as EXT_SIA\Services\Ledger\LedgerQuery::FILTERS,
 * kept in the page URL so a filtered view can be linked and saved.
 */
import { flatten } from './api';

export const LIST_KEYS = [
	'line',
	'product',
	'category',
	'source',
	'type',
	'reason',
	'user',
	'location',
];
export const ID_LIST_KEYS = [
	'line',
	'product',
	'category',
	'reason',
	'user',
	'location',
];
export const SINGLE_KEYS = [
	'sku',
	'order',
	'event',
	'from',
	'to',
	'shrinkage',
	'no_user',
	'no_location',
];
export const ALL_KEYS = [ ...LIST_KEYS, ...SINGLE_KEYS ];

/**
 * Reads filters from a query string.
 *
 * @param {string} search location.search.
 * @return {Object} Filters.
 */
export function fromUrl( search ) {
	const params = new URLSearchParams( search );
	const filters = {};
	LIST_KEYS.forEach( ( key ) => {
		const raw = params.get( key );
		if ( raw ) {
			let list = raw
				.split( ',' )
				.map( ( v ) => v.trim() )
				.filter( Boolean );
			if ( ID_LIST_KEYS.includes( key ) ) {
				list = list
					.map( ( v ) => parseInt( v, 10 ) )
					.filter( ( v ) => v > 0 );
			}
			if ( list.length ) {
				filters[ key ] = list;
			}
		}
	} );
	SINGLE_KEYS.forEach( ( key ) => {
		const raw = params.get( key );
		if ( raw ) {
			filters[ key ] = raw;
		}
	} );
	return filters;
}

/**
 * Writes filters into the page URL (no reload, no history entry per keystroke).
 *
 * @param {Object} filters Filters.
 * @param {string} page    Admin page slug.
 */
export function toUrl( filters, page ) {
	const params = new URLSearchParams();
	params.set( 'page', page );
	const flat = flatten( filters );
	ALL_KEYS.forEach( ( key ) => {
		if ( flat[ key ] !== undefined ) {
			params.set( key, String( flat[ key ] ) );
		}
	} );
	const url = window.location.pathname + '?' + params.toString();
	window.history.replaceState( null, '', url );
	return window.location.origin + url;
}

/**
 * Whether any filter is set.
 *
 * @param {Object} filters Filters.
 * @return {boolean} True when filtered.
 */
export function isFiltered( filters ) {
	return Object.keys( flatten( filters ) ).length > 0;
}

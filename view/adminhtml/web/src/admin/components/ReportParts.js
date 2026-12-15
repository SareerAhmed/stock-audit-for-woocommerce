/**
 * Pieces shared by the stock reports (period, valuation, shrinkage):
 * loading with the paging headers, URL filters, category options, pager.
 */
import { Button, SelectControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { flatten } from '../api';

export const PER_PAGE = 50;

/**
 * Filters from the URL.
 *
 * @param {string[]} keys     Keys.
 * @param {Object}   defaults Defaults.
 * @return {Object} Filters.
 */
export function fromUrl( keys, defaults = {} ) {
	const params = new URLSearchParams( window.location.search );
	const out = { ...defaults };
	keys.forEach( ( key ) => {
		if ( params.get( key ) ) {
			out[ key ] = params.get( key );
		}
	} );
	return out;
}

/**
 * Filters to the URL.
 *
 * @param {string[]} keys    Keys.
 * @param {Object}   filters Filters.
 */
export function toUrl( keys, filters ) {
	const url = new URL( window.location.href );
	keys.forEach( ( key ) => {
		if ( filters[ key ] ) {
			url.searchParams.set( key, String( filters[ key ] ) );
		} else {
			url.searchParams.delete( key );
		}
	} );
	window.history.replaceState( null, '', url.toString() );
}

/**
 * Loads a report page and its row count.
 *
 * @param {string} path    Route.
 * @param {Object} filters Filters.
 * @param {number} page    Page.
 * @return {Object} data, total, loading, error.
 */
export function useReport( path, filters, page ) {
	const [ state, setState ] = useState( {
		data: null,
		total: 0,
		loading: true,
		error: '',
	} );
	useEffect( () => {
		let live = true;
		setState( ( s ) => ( { ...s, loading: true, error: '' } ) );
		apiFetch( {
			path: addQueryArgs( '/ext-sia/v1' + path, {
				...flatten( filters ),
				page,
				per_page: PER_PAGE,
			} ),
			parse: false,
		} )
			.then( ( response ) =>
				response.json().then( ( data ) => ( {
					data,
					total:
						parseInt( response.headers.get( 'X-WP-Total' ), 10 ) ||
						0,
				} ) )
			)
			.then( ( { data, total } ) => {
				if ( live ) {
					setState( { data, total, loading: false, error: '' } );
				}
			} )
			.catch( ( e ) => {
				if ( live ) {
					setState( ( s ) => ( {
						...s,
						loading: false,
						error:
							e && e.message
								? e.message
								: __(
										'The report could not be loaded.',
										'stock-audit-for-woocommerce'
								  ),
					} ) );
				}
			} );
		return () => {
			live = false;
		};
	}, [ path, JSON.stringify( filters ), page ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Filters are compared by value (a new object on every render would reload the report in a loop).
	return state;
}

/**
 * Category select.
 *
 * @param {Object}   props
 * @param {string}   props.value    Category id.
 * @param {Function} props.onChange Change.
 */
export function CategorySelect( { value, onChange } ) {
	const [ categories, setCategories ] = useState( [] );
	useEffect( () => {
		apiFetch( {
			path: '/wp/v2/product_cat?per_page=100&_fields=id,name,parent',
		} )
			.then( setCategories )
			.catch( () => setCategories( [] ) );
	}, [] );
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ __( 'Category', 'stock-audit-for-woocommerce' ) }
			value={ value || '' }
			options={ [
				{
					value: '',
					label: __(
						'All categories',
						'stock-audit-for-woocommerce'
					),
				},
				...categories.map( ( c ) => ( {
					value: String( c.id ),
					label: c.name,
				} ) ),
			] }
			onChange={ onChange }
		/>
	);
}

/**
 * Location select, shown only when there is more than one location.
 *
 * @param {Object}   props
 * @param {Array}    props.groups   Location groups from the report.
 * @param {string}   props.value    Location.
 * @param {Function} props.onChange Change.
 */
export function LocationSelect( { groups, value, onChange } ) {
	if ( ( groups || [] ).length < 2 && ! value ) {
		return null;
	}
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ __( 'Location', 'stock-audit-for-woocommerce' ) }
			value={ value || '' }
			options={ [
				{
					value: '',
					label: __( 'All locations', 'stock-audit-for-woocommerce' ),
				},
				...( groups || [] ).map( ( l ) => ( {
					value: l.key === null ? 'none' : String( l.key ),
					label: l.label,
				} ) ),
			] }
			onChange={ onChange }
		/>
	);
}

/**
 * Previous / next.
 *
 * @param {Object}   props
 * @param {number}   props.page   Page.
 * @param {number}   props.total  Rows.
 * @param {Function} props.onPage Change page.
 */
export function Pager( { page, total, onPage } ) {
	if ( total <= PER_PAGE ) {
		return null;
	}
	return (
		<div className="ext-sia-pager">
			<Button
				variant="secondary"
				disabled={ page <= 1 }
				onClick={ () => onPage( page - 1 ) }
			>
				{ __( 'Previous', 'stock-audit-for-woocommerce' ) }
			</Button>
			<span>
				{ sprintf(
					/* translators: 1: page, 2: pages */
					__( 'Page %1$d of %2$d', 'stock-audit-for-woocommerce' ),
					page,
					Math.ceil( total / PER_PAGE )
				) }
			</span>
			<Button
				variant="secondary"
				disabled={ page * PER_PAGE >= total }
				onClick={ () => onPage( page + 1 ) }
			>
				{ __( 'Next', 'stock-audit-for-woocommerce' ) }
			</Button>
		</div>
	);
}

/**
 * Product cell: name (linked), SKU.
 *
 * @param {Object} props
 * @param {Object} props.row Row with name, sku, edit_url.
 */
export function ProductCell( { row } ) {
	return (
		<td>
			{ row.edit_url ? (
				<a href={ row.edit_url }>{ row.name }</a>
			) : (
				row.name
			) }
			{ row.sku && <div className="ext-sia-muted">{ row.sku }</div> }
		</td>
	);
}

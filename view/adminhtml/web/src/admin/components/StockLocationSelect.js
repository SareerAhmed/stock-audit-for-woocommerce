/**
 * Location picker for adjustments and counts. Shows only when an
 * integration (Multi Locations) provides locations.
 */
import { SelectControl } from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { get } from '../api';

let cache = null;

/**
 * Locations, loaded once per page.
 *
 * @return {Promise<Array>} Locations.
 */
export function loadLocations() {
	if ( ! cache ) {
		cache = get( '/locations' ).catch( () => [] );
	}
	return cache;
}

/**
 * Location select.
 *
 * @param {Object}   props
 * @param {string}   props.value    Location id ('' = default).
 * @param {Function} props.onChange Change.
 * @param {string}   props.help     Help text.
 * @param {string}   props.empty    Text of the "no location" choice.
 */
export default function StockLocationSelect( {
	value,
	onChange,
	help,
	empty,
} ) {
	const [ locations, setLocations ] = useState( [] );
	useEffect( () => {
		loadLocations().then( setLocations );
	}, [] );
	if ( ! locations.length ) {
		return null;
	}
	return (
		<SelectControl
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ __( 'Location', 'stock-audit-for-woocommerce' ) }
			help={ help }
			value={ value || '' }
			options={ [
				{
					value: '',
					label:
						empty ||
						__(
							"Each product's default location",
							'stock-audit-for-woocommerce'
						),
				},
				...locations.map( ( l ) => ( {
					value: String( l.id ),
					label: l.name,
				} ) ),
			] }
			onChange={ onChange }
		/>
	);
}

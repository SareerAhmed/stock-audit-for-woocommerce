/**
 * Product search field: picks product ids by name or SKU.
 */
import { FormTokenField } from '@wordpress/components';
import { useEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { get } from '../api';

/**
 * @param {Object}   props
 * @param {number[]} props.value    Selected product ids.
 * @param {Function} props.onChange Called with the new ids.
 */
export default function ProductPicker( { value, onChange } ) {
	const [ labels, setLabels ] = useState( {} );
	const [ found, setFound ] = useState( [] );
	const timer = useRef();

	// Labels for ids that came from the URL or a saved view.
	useEffect( () => {
		const missing = value.filter( ( id ) => ! labels[ id ] );
		if ( ! missing.length ) {
			return;
		}
		get( '/products/search', { include: missing } ).then( ( rows ) => {
			setLabels( ( prev ) => {
				const next = { ...prev };
				rows.forEach( ( row ) => {
					next[ row.id ] = label( row );
				} );
				return next;
			} );
		} );
	}, [ value ] ); // eslint-disable-line react-hooks/exhaustive-deps -- Labels are fetched only when the chosen ids change; adding the label map would refetch after every fetch.

	const search = ( term ) => {
		window.clearTimeout( timer.current );
		if ( term.length < 2 ) {
			return;
		}
		timer.current = window.setTimeout( () => {
			get( '/products/search', { search: term } ).then( ( rows ) => {
				setFound( rows );
				setLabels( ( prev ) => {
					const next = { ...prev };
					rows.forEach( ( row ) => {
						next[ row.id ] = label( row );
					} );
					return next;
				} );
			} );
		}, 300 );
	};

	const byLabel = {};
	Object.keys( labels ).forEach( ( id ) => {
		byLabel[ labels[ id ] ] = parseInt( id, 10 );
	} );

	return (
		<FormTokenField
			__next40pxDefaultSize
			__nextHasNoMarginBottom
			label={ __( 'Products', 'stock-audit-for-woocommerce' ) }
			value={ value.map( ( id ) => labels[ id ] || '#' + id ) }
			suggestions={ found.map( label ) }
			onInputChange={ search }
			onChange={ ( tokens ) =>
				onChange(
					tokens
						.map( ( token ) => {
							const text =
								typeof token === 'string' ? token : token.value;
							if ( byLabel[ text ] ) {
								return byLabel[ text ];
							}
							const match = /^#(\d+)$/.exec( text );
							return match ? parseInt( match[ 1 ], 10 ) : null;
						} )
						.filter( Boolean )
				)
			}
			__experimentalShowHowTo={ false }
			placeholder={ __( 'Name or SKU', 'stock-audit-for-woocommerce' ) }
		/>
	);
}

/**
 * Token text for a product.
 *
 * @param {Object} row Product.
 * @return {string} Label.
 */
function label( row ) {
	return row.name + ' (#' + row.id + ')';
}

/**
 * One field to add products to a list: Enter looks the text up as a SKU or
 * barcode (a scanner types the code and presses Enter); typing shows name
 * and SKU matches to click.
 */
import { Button, Notice, TextControl } from '@wordpress/components';
import { useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { get } from '../api';
import { qty } from '../format';

/**
 * @param {Object}   props
 * @param {Function} props.onAdd Called with a product row from the API.
 * @param {string}   props.label Field label.
 */
export default function ProductAdder( { onAdd, label } ) {
	const [ text, setText ] = useState( '' );
	const [ found, setFound ] = useState( [] );
	const [ error, setError ] = useState( '' );
	const timer = useRef();

	const change = ( value ) => {
		setText( value );
		setError( '' );
		window.clearTimeout( timer.current );
		if ( value.trim().length < 2 ) {
			setFound( [] );
			return;
		}
		timer.current = window.setTimeout( () => {
			get( '/products/search', { search: value.trim() } )
				.then( setFound )
				.catch( () => setFound( [] ) );
		}, 300 );
	};

	const pick = ( row ) => {
		onAdd( row );
		setText( '' );
		setFound( [] );
	};

	const lookup = () => {
		const code = text.trim();
		if ( ! code ) {
			return;
		}
		window.clearTimeout( timer.current );
		get( '/products/lookup', { code } )
			.then( pick )
			.catch( ( e ) => setError( e.message ) );
	};

	return (
		<div className="ext-sia-adder">
			<TextControl
				__next40pxDefaultSize
				__nextHasNoMarginBottom
				label={ label }
				help={ __(
					'Scan a barcode, or type a SKU and press Enter. Typing a name shows matches.',
					'stock-audit-for-woocommerce'
				) }
				value={ text }
				onChange={ change }
				onKeyDown={ ( event ) => {
					if ( event.key === 'Enter' ) {
						event.preventDefault();
						lookup();
					}
				} }
				autoComplete="off"
			/>
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ found.length > 0 && (
				<ul className="ext-sia-adder__matches" role="listbox">
					{ found.map( ( row ) => (
						<li key={ row.id }>
							<Button
								variant="link"
								onClick={ () => pick( row ) }
								disabled={ ! row.manage_stock }
							>
								{ row.name }
							</Button>
							<span className="ext-sia-adder__stock">
								{ row.manage_stock
									? qty( row.stock_quantity )
									: __(
											'Stock not tracked',
											'stock-audit-for-woocommerce'
									  ) }
							</span>
						</li>
					) ) }
				</ul>
			) }
		</div>
	);
}

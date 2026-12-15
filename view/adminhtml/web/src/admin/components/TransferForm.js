/**
 * Transfer stock between two locations (Multi Locations). Recorded as a
 * pair of ledger lines under one event.
 */
import {
	Button,
	Notice,
	SelectControl,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get, post } from '../api';
import { qty } from '../format';
import ProductPicker from './ProductPicker';
import { loadLocations } from './StockLocationSelect';

export default function TransferForm() {
	const [ locations, setLocations ] = useState( null );
	const [ products, setProducts ] = useState( [] );
	const [ stock, setStock ] = useState( {} );
	const [ from, setFrom ] = useState( '' );
	const [ to, setTo ] = useState( '' );
	const [ amount, setAmount ] = useState( '' );
	const [ note, setNote ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );
	const [ done, setDone ] = useState( null );

	const product = products.length ? products[ products.length - 1 ] : 0;

	useEffect( () => {
		loadLocations().then( setLocations );
	}, [] );

	useEffect( () => {
		setStock( {} );
		if ( ! product ) {
			return;
		}
		get( '/locations', { product } )
			.then( ( list ) => {
				const map = {};
				list.forEach( ( l ) => ( map[ l.id ] = l.stock ) );
				setStock( map );
			} )
			.catch( () => setStock( {} ) );
	}, [ product, done ] );

	if ( locations === null ) {
		return null;
	}
	if ( ! locations.length ) {
		return (
			<Notice status="info" isDismissible={ false }>
				{ __(
					'Transfers need Multi Locations Inventory Management with at least one location.',
					'stock-audit-for-woocommerce'
				) }
			</Notice>
		);
	}

	const options = [
		{
			value: '',
			label: __( 'Choose…', 'stock-audit-for-woocommerce' ),
		},
		...locations.map( ( l ) => ( {
			value: String( l.id ),
			label:
				product && stock[ l.id ] !== undefined
					? sprintf(
							/* translators: 1: location, 2: stock there */
							__(
								'%1$s (%2$s in stock)',
								'stock-audit-for-woocommerce'
							),
							l.name,
							qty( stock[ l.id ] )
					  )
					: l.name,
		} ) ),
	];

	const send = () => {
		setBusy( true );
		setError( '' );
		setDone( null );
		post( '/transfers', {
			product_id: product,
			from: parseInt( from, 10 ),
			to: parseInt( to, 10 ),
			qty: parseFloat( amount ),
			note,
		} )
			.then( ( result ) => {
				setDone( result );
				setAmount( '' );
				setNote( '' );
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	return (
		<div className="ext-sia-transfer">
			<p className="ext-sia-intro">
				{ __(
					"Move stock from one location to another. The store's total does not change; the ledger shows the stock going out of one location and into the other.",
					'stock-audit-for-woocommerce'
				) }
			</p>
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			{ done && (
				<Notice status="success" onRemove={ () => setDone( null ) }>
					{ __( 'Transferred.', 'stock-audit-for-woocommerce' ) }{ ' ' }
					<a
						href={
							'admin.php?page=ext-sia-ledger&line=' +
							done.out +
							',' +
							done.in
						}
					>
						{ __(
							'See it in the ledger',
							'stock-audit-for-woocommerce'
						) }
					</a>
				</Notice>
			) }
			<div className="ext-sia-field">
				<ProductPicker
					value={ products }
					onChange={ ( ids ) => setProducts( ids.slice( -1 ) ) }
				/>
			</div>
			<div className="ext-sia-toolbar ext-sia-schedule-form">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'From', 'stock-audit-for-woocommerce' ) }
					value={ from }
					options={ options }
					onChange={ setFrom }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'To', 'stock-audit-for-woocommerce' ) }
					value={ to }
					options={ options }
					onChange={ setTo }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="number"
					min={ 1 }
					label={ __( 'Quantity', 'stock-audit-for-woocommerce' ) }
					value={ amount }
					onChange={ setAmount }
				/>
			</div>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Note', 'stock-audit-for-woocommerce' ) }
				value={ note }
				onChange={ setNote }
			/>
			<Button
				variant="primary"
				isBusy={ busy }
				disabled={
					busy ||
					! product ||
					! from ||
					! to ||
					from === to ||
					! ( parseFloat( amount ) > 0 )
				}
				onClick={ send }
			>
				{ __( 'Transfer stock', 'stock-audit-for-woocommerce' ) }
			</Button>
		</div>
	);
}

/**
 * New adjustment or goods received (SPEC 7.2): any number of products, one
 * reason, a preview of every change before anything is saved.
 */
import {
	Button,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
	TextareaControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import StockLocationSelect from './StockLocationSelect';
import { __, _n, sprintf } from '@wordpress/i18n';
import { post } from '../api';
import { money, qty } from '../format';
import ProductAdder from './ProductAdder';

let nextKey = 1;

/**
 * @param {Object}   props
 * @param {string}   props.kind    adjustment or receipt.
 * @param {Array}    props.reasons Active reasons.
 * @param {Function} props.onSaved Called with the saved adjustment.
 */
export default function AdjustmentForm( { kind, reasons, onSaved } ) {
	const isReceipt = kind === 'receipt';
	const [ rows, setRows ] = useState( [] );
	const [ mode, setMode ] = useState( 'add' );
	const [ reason, setReason ] = useState( '' );
	const [ note, setNote ] = useState( '' );
	const [ supplier, setSupplier ] = useState( '' );
	const [ reference, setReference ] = useState( '' );
	const [ location, setLocation ] = useState( '' );
	const [ paste, setPaste ] = useState( '' );
	const [ showPaste, setShowPaste ] = useState( false );
	const [ preview, setPreview ] = useState( null );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	const changed = ( next ) => {
		setRows( next );
		setPreview( null );
	};

	const add = ( product ) => {
		const existing = rows.find( ( row ) => row.product_id === product.id );
		if ( existing ) {
			if ( isReceipt ) {
				changed(
					rows.map( ( row ) =>
						row === existing
							? {
									...row,
									qty: String(
										( Number( row.qty ) || 0 ) + 1
									),
							  }
							: row
					)
				);
			}
			return;
		}
		changed( [
			...rows,
			{
				key: nextKey++,
				product_id: product.id,
				name: product.name,
				stock: product.stock_quantity,
				qty: isReceipt ? '1' : '',
				mode: '',
			},
		] );
	};

	const addPasted = () => {
		const added = [];
		paste.split( /\r?\n/ ).forEach( ( text ) => {
			const parts = text.split( /[,;\t]/ ).map( ( part ) => part.trim() );
			if ( parts[ 0 ] ) {
				added.push( {
					key: nextKey++,
					code: parts[ 0 ],
					name: parts[ 0 ],
					stock: null,
					qty: parts[ 1 ] || '',
					mode: '',
				} );
			}
		} );
		changed( [ ...rows, ...added ] );
		setPaste( '' );
		setShowPaste( false );
	};

	const update = ( key, field, value ) =>
		changed(
			rows.map( ( row ) =>
				row.key === key ? { ...row, [ field ]: value } : row
			)
		);

	const body = () => ( {
		kind,
		mode: isReceipt ? 'add' : mode,
		reason: reason ? Number( reason ) : '',
		note,
		supplier,
		reference,
		location: location ? Number( location ) : 0,
		lines: rows.map( ( row ) => {
			const line = { qty: row.qty === '' ? null : Number( row.qty ) };
			if ( row.product_id ) {
				line.product_id = row.product_id;
			} else {
				line.code = row.code;
			}
			if ( row.mode && ! isReceipt ) {
				line.mode = row.mode;
			}
			return line;
		} ),
	} );

	const run = ( route, then ) => {
		setBusy( true );
		setError( '' );
		post( route, body() )
			.then( then )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const doPreview = () =>
		run( '/adjustments/preview', ( plan ) => {
			// Codes become products once the server has found them.
			const byIndex = {};
			plan.lines.forEach( ( line ) => {
				byIndex[ line.index ] = line;
			} );
			setRows( ( prev ) =>
				prev.map( ( row, index ) =>
					byIndex[ index ]
						? {
								...row,
								product_id: byIndex[ index ].product_id,
								name: byIndex[ index ].name,
								stock: byIndex[ index ].current,
						  }
						: row
				)
			);
			setPreview( plan );
		} );

	const save = () =>
		run( '/adjustments', ( saved ) => {
			setRows( [] );
			setPreview( null );
			setNote( '' );
			setSupplier( '' );
			setReference( '' );
			onSaved( saved );
		} );

	const errorFor = ( index ) =>
		preview && preview.errors.find( ( item ) => item.index === index );
	const lineFor = ( index ) =>
		preview && preview.lines.find( ( line ) => line.index === index );
	const ready = preview && ! preview.errors.length && preview.lines.length;

	const modeOptions = [
		{
			value: 'add',
			label: __( 'Add to stock', 'stock-audit-for-woocommerce' ),
		},
		{
			value: 'remove',
			label: __( 'Remove from stock', 'stock-audit-for-woocommerce' ),
		},
		{
			value: 'set',
			label: __( 'Set stock to', 'stock-audit-for-woocommerce' ),
		},
	];

	return (
		<div className="ext-sia-panel-box">
			<div className="ext-sia-form-grid">
				{ ! isReceipt && (
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __( 'Change', 'stock-audit-for-woocommerce' ) }
						value={ mode }
						options={ modeOptions }
						onChange={ ( value ) => {
							setMode( value );
							setPreview( null );
						} }
					/>
				) }
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Reason', 'stock-audit-for-woocommerce' ) }
					value={ reason }
					options={ [
						{
							value: '',
							label: isReceipt
								? __(
										'Received (default)',
										'stock-audit-for-woocommerce'
								  )
								: __(
										'Choose a reason',
										'stock-audit-for-woocommerce'
								  ),
						},
						...reasons.map( ( item ) => ( {
							value: String( item.id ),
							label: item.label,
						} ) ),
					] }
					onChange={ ( value ) => {
						setReason( value );
						setPreview( null );
					} }
				/>
				<StockLocationSelect
					value={ location }
					onChange={ ( value ) => {
						setLocation( value );
						setPreview( null );
					} }
				/>
				{ isReceipt && (
					<>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Supplier',
								'stock-audit-for-woocommerce'
							) }
							value={ supplier }
							onChange={ setSupplier }
						/>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Reference (delivery note, PO)',
								'stock-audit-for-woocommerce'
							) }
							value={ reference }
							onChange={ setReference }
						/>
					</>
				) }
			</div>
			<TextareaControl
				__nextHasNoMarginBottom
				label={ __( 'Note', 'stock-audit-for-woocommerce' ) }
				value={ note }
				onChange={ ( value ) => {
					setNote( value );
					setPreview( null );
				} }
				rows={ 2 }
			/>

			<div className="ext-sia-form-adders">
				<ProductAdder
					label={
						isReceipt
							? __(
									'Scan or add a product',
									'stock-audit-for-woocommerce'
							  )
							: __(
									'Add a product',
									'stock-audit-for-woocommerce'
							  )
					}
					onAdd={ add }
				/>
				<Button
					variant="link"
					onClick={ () => setShowPaste( ! showPaste ) }
				>
					{ __( 'Paste a list', 'stock-audit-for-woocommerce' ) }
				</Button>
			</div>
			{ showPaste && (
				<div className="ext-sia-paste">
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __(
							'One product per line: SKU or barcode, then the quantity',
							'stock-audit-for-woocommerce'
						) }
						value={ paste }
						onChange={ setPaste }
						rows={ 6 }
						placeholder={ 'ABC-123, 4\nDEF-456, 10' }
					/>
					<Button variant="secondary" onClick={ addPasted }>
						{ __( 'Add lines', 'stock-audit-for-woocommerce' ) }
					</Button>
				</div>
			) }

			{ rows.length > 0 && (
				<table className="wp-list-table widefat fixed striped ext-sia-adjust-table">
					<thead>
						<tr>
							<th scope="col">
								{ __(
									'Product',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th scope="col" className="ext-sia-num">
								{ __(
									'Stock now',
									'stock-audit-for-woocommerce'
								) }
							</th>
							{ ! isReceipt && (
								<th scope="col">
									{ __(
										'Change',
										'stock-audit-for-woocommerce'
									) }
								</th>
							) }
							<th scope="col">
								{ __(
									'Quantity',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th scope="col" className="ext-sia-num">
								{ __( 'After', 'stock-audit-for-woocommerce' ) }
							</th>
							<th scope="col" className="ext-sia-col-actions">
								<span className="screen-reader-text">
									{ __(
										'Actions',
										'stock-audit-for-woocommerce'
									) }
								</span>
							</th>
						</tr>
					</thead>
					<tbody>
						{ rows.map( ( row, index ) => {
							const lineError = errorFor( index );
							const line = lineFor( index );
							return (
								<tr
									key={ row.key }
									className={
										lineError ? 'ext-sia-row-error' : ''
									}
								>
									<td>
										{ row.name }
										{ lineError && (
											<div className="ext-sia-field-error">
												{ lineError.message }
											</div>
										) }
									</td>
									<td className="ext-sia-num">
										{ row.stock === null
											? '—'
											: qty( row.stock ) }
									</td>
									{ ! isReceipt && (
										<td>
											<SelectControl
												__next40pxDefaultSize
												__nextHasNoMarginBottom
												hideLabelFromVision
												label={ __(
													'Change for this product',
													'stock-audit-for-woocommerce'
												) }
												value={ row.mode }
												options={ [
													{
														value: '',
														label: __(
															'As above',
															'stock-audit-for-woocommerce'
														),
													},
													...modeOptions,
												] }
												onChange={ ( value ) =>
													update(
														row.key,
														'mode',
														value
													)
												}
											/>
										</td>
									) }
									<td>
										<TextControl
											__next40pxDefaultSize
											__nextHasNoMarginBottom
											hideLabelFromVision
											label={ sprintf(
												/* translators: %s: product name */
												__(
													'Quantity for %s',
													'stock-audit-for-woocommerce'
												),
												row.name
											) }
											type="number"
											min="0"
											step="any"
											value={ row.qty }
											onChange={ ( value ) =>
												update( row.key, 'qty', value )
											}
										/>
									</td>
									<td className="ext-sia-num">
										{ line ? (
											<>
												<span
													className={
														line.change < 0
															? 'ext-sia-out'
															: 'ext-sia-in'
													}
												>
													{ qty( line.change, true ) }
												</span>{ ' ' }
												→ { qty( line.after ) }
											</>
										) : (
											'—'
										) }
									</td>
									<td className="ext-sia-col-actions">
										<Button
											variant="link"
											isDestructive
											onClick={ () =>
												changed(
													rows.filter(
														( item ) =>
															item.key !== row.key
													)
												)
											}
										>
											{ __(
												'Remove',
												'stock-audit-for-woocommerce'
											) }
										</Button>
									</td>
								</tr>
							);
						} ) }
					</tbody>
				</table>
			) }

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }

			{ preview && (
				<div className="ext-sia-preview-summary" aria-live="polite">
					<p>
						{ sprintf(
							/* translators: 1: number of products, 2: units moved, 3: value at cost */
							_n(
								'%1$d product, %2$s units moved, %3$s at cost.',
								'%1$d products, %2$s units moved, %3$s at cost.',
								preview.lines.length,
								'stock-audit-for-woocommerce'
							),
							preview.lines.length,
							qty( preview.qty_total ),
							money( preview.value_total )
						) }
					</p>
					{ preview.errors.length > 0 && (
						<Notice status="error" isDismissible={ false }>
							{ sprintf(
								/* translators: %d: number of lines with a problem */
								_n(
									'%d line has a problem. Fix or remove it to continue.',
									'%d lines have a problem. Fix or remove them to continue.',
									preview.errors.length,
									'stock-audit-for-woocommerce'
								),
								preview.errors.length
							) }
						</Notice>
					) }
					{ preview.needs_approval && (
						<Notice status="warning" isDismissible={ false }>
							{ __(
								'This is above the approval threshold. It will be saved as "Pending approval" and no stock changes until someone approves it.',
								'stock-audit-for-woocommerce'
							) }
						</Notice>
					) }
				</div>
			) }

			<div className="ext-sia-form-actions">
				<Button
					variant={ ready ? 'secondary' : 'primary' }
					onClick={ doPreview }
					disabled={ busy || ! rows.length }
				>
					{ __( 'Preview changes', 'stock-audit-for-woocommerce' ) }
				</Button>
				<Button
					variant="primary"
					onClick={ save }
					disabled={ busy || ! ready }
				>
					{ saveLabel( preview, isReceipt ) }
				</Button>
				{ busy && <Spinner /> }
			</div>
		</div>
	);
}

/**
 * Label of the save button.
 *
 * @param {Object|null} preview   Preview.
 * @param {boolean}     isReceipt Goods received.
 * @return {string} Label.
 */
function saveLabel( preview, isReceipt ) {
	if ( preview && preview.needs_approval ) {
		return __( 'Send for approval', 'stock-audit-for-woocommerce' );
	}
	if ( isReceipt ) {
		return __( 'Receive goods', 'stock-audit-for-woocommerce' );
	}
	return __( 'Apply adjustment', 'stock-audit-for-woocommerce' );
}

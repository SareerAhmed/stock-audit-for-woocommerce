/**
 * New count: kind, what to count, blind mode, who counts, when it opens.
 */
import {
	Button,
	CheckboxControl,
	Notice,
	RadioControl,
	SelectControl,
	TextControl,
	ToggleControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { get, post } from '../api';
import ProductAdder from './ProductAdder';
import TokenSelect from './TokenSelect';
import StockLocationSelect from './StockLocationSelect';

const STATUSES = [ 'instock', 'outofstock', 'onbackorder' ];

/**
 * Terms of a product taxonomy as options.
 *
 * @param {string} taxonomy product_cat or product_tag.
 * @return {Promise<Array>} Options.
 */
function terms( taxonomy ) {
	return apiFetch( {
		path: `/wp/v2/${ taxonomy }?per_page=100&_fields=id,name&orderby=name`,
	} ).then( ( rows ) =>
		rows.map( ( row ) => ( {
			value: row.id,
			label: row.name.replace( /&amp;/g, '&' ),
		} ) )
	);
}

/**
 * @param {Object}   props
 * @param {Function} props.onCreated Called with the new count.
 */
export default function CountForm( { onCreated } ) {
	const [ title, setTitle ] = useState( '' );
	const [ kind, setKind ] = useState( 'partial' );
	const [ categories, setCategories ] = useState( [] );
	const [ tags, setTags ] = useState( [] );
	const [ statuses, setStatuses ] = useState( [] );
	const [ sales, setSales ] = useState( '' );
	const [ salesLimit, setSalesLimit ] = useState( '50' );
	const [ salesDays, setSalesDays ] = useState( '90' );
	const [ random, setRandom ] = useState( '' );
	const [ products, setProducts ] = useState( [] );
	const [ blind, setBlind ] = useState( true );
	const [ location, setLocation ] = useState( '' );
	const [ assignTo, setAssignTo ] = useState( '0' );
	const [ when, setWhen ] = useState( 'now' );
	const [ scheduledFor, setScheduledFor ] = useState( '' );
	const [ options, setOptions ] = useState( {
		categories: [],
		tags: [],
		counters: [],
	} );
	const [ busy, setBusy ] = useState( false );
	const [ error, setError ] = useState( '' );

	useEffect( () => {
		Promise.all( [
			terms( 'product_cat' ).catch( () => [] ),
			terms( 'product_tag' ).catch( () => [] ),
			get( '/counts/counters' ).catch( () => [] ),
		] ).then( ( [ cats, tagList, counters ] ) =>
			setOptions( { categories: cats, tags: tagList, counters } )
		);
	}, [] );

	const scope = () => {
		const out = location ? { location: Number( location ) } : {};
		if ( kind === 'cycle' ) {
			out.product = products.map( ( p ) => p.id );
			return out;
		}
		if ( kind !== 'partial' ) {
			return out;
		}
		if ( products.length ) {
			out.product = products.map( ( p ) => p.id );
		}
		if ( categories.length ) {
			out.category = categories;
		}
		if ( tags.length ) {
			out.tag = tags;
		}
		if ( statuses.length ) {
			out.stock_status = statuses;
		}
		if ( sales ) {
			out[ sales ] = {
				limit: parseInt( salesLimit, 10 ) || 50,
				days: parseInt( salesDays, 10 ) || 90,
			};
		}
		if ( parseInt( random, 10 ) > 0 ) {
			out.random = parseInt( random, 10 );
		}
		return out;
	};

	const save = () => {
		setBusy( true );
		setError( '' );
		post( '/counts', {
			title,
			kind,
			scope: scope(),
			blind,
			assign_to: parseInt( assignTo, 10 ) || 0,
			open: when === 'now',
			scheduled_for: when === 'later' ? scheduledFor : '',
		} )
			.then( onCreated )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const addProduct = ( row ) => {
		if ( ! products.find( ( p ) => p.id === row.id ) ) {
			setProducts( [ ...products, row ] );
		}
	};

	return (
		<div className="ext-sia-panel-box ext-sia-count-form">
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			<div className="ext-sia-form-grid">
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Title', 'stock-audit-for-woocommerce' ) }
					help={ __(
						'Leave empty for "Stock count" and today\'s date.',
						'stock-audit-for-woocommerce'
					) }
					value={ title }
					onChange={ setTitle }
				/>
				<RadioControl
					label={ __(
						'What to count',
						'stock-audit-for-woocommerce'
					) }
					selected={ kind }
					options={ [
						{
							value: 'full',
							label: __(
								'Full: every product that tracks stock',
								'stock-audit-for-woocommerce'
							),
						},
						{
							value: 'partial',
							label: __(
								'Partial: products matching filters',
								'stock-audit-for-woocommerce'
							),
						},
						{
							value: 'cycle',
							label: __(
								'Cycle: a list of products',
								'stock-audit-for-woocommerce'
							),
						},
					] }
					onChange={ setKind }
				/>
			</div>
			<StockLocationSelect
				value={ location }
				onChange={ setLocation }
				empty={ __(
					'All locations (store total)',
					'stock-audit-for-woocommerce'
				) }
				help={ __(
					'Count one location: only products stocked there, compared with the stock there.',
					'stock-audit-for-woocommerce'
				) }
			/>

			{ kind === 'partial' && (
				<div className="ext-sia-form-grid">
					<TokenSelect
						label={ __(
							'Categories (with subcategories)',
							'stock-audit-for-woocommerce'
						) }
						options={ options.categories }
						value={ categories }
						onChange={ setCategories }
					/>
					<TokenSelect
						label={ __( 'Tags', 'stock-audit-for-woocommerce' ) }
						options={ options.tags }
						value={ tags }
						onChange={ setTags }
					/>
					<fieldset>
						<legend>
							{ __(
								'Stock status',
								'stock-audit-for-woocommerce'
							) }
						</legend>
						{ STATUSES.map( ( status ) => (
							<CheckboxControl
								__nextHasNoMarginBottom
								key={ status }
								label={
									{
										instock: __(
											'In stock',
											'stock-audit-for-woocommerce'
										),
										outofstock: __(
											'Out of stock',
											'stock-audit-for-woocommerce'
										),
										onbackorder: __(
											'On backorder',
											'stock-audit-for-woocommerce'
										),
									}[ status ]
								}
								checked={ statuses.includes( status ) }
								onChange={ ( on ) =>
									setStatuses(
										on
											? [ ...statuses, status ]
											: statuses.filter(
													( s ) => s !== status
											  )
									)
								}
							/>
						) ) }
					</fieldset>
					<div>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'By sales',
								'stock-audit-for-woocommerce'
							) }
							value={ sales }
							options={ [
								{
									value: '',
									label: __(
										'Any',
										'stock-audit-for-woocommerce'
									),
								},
								{
									value: 'best_sellers',
									label: __(
										'Best sellers',
										'stock-audit-for-woocommerce'
									),
								},
								{
									value: 'slow_movers',
									label: __(
										'Slow movers',
										'stock-audit-for-woocommerce'
									),
								},
							] }
							onChange={ setSales }
						/>
						{ sales && (
							<div className="ext-sia-inline-fields">
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									type="number"
									min="1"
									label={ __(
										'Products',
										'stock-audit-for-woocommerce'
									) }
									value={ salesLimit }
									onChange={ setSalesLimit }
								/>
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									type="number"
									min="1"
									label={ __(
										'Sales in the last … days',
										'stock-audit-for-woocommerce'
									) }
									value={ salesDays }
									onChange={ setSalesDays }
								/>
							</div>
						) }
					</div>
					<TextControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						type="number"
						min="0"
						label={ __(
							'Random sample size',
							'stock-audit-for-woocommerce'
						) }
						help={ __(
							'Empty: every matching product.',
							'stock-audit-for-woocommerce'
						) }
						value={ random }
						onChange={ setRandom }
					/>
				</div>
			) }

			{ kind !== 'full' && (
				<div className="ext-sia-form-adders">
					<ProductAdder
						label={
							kind === 'cycle'
								? __(
										'Products to count',
										'stock-audit-for-woocommerce'
								  )
								: __(
										'Only these products (optional)',
										'stock-audit-for-woocommerce'
								  )
						}
						onAdd={ addProduct }
					/>
					{ products.length > 0 && (
						<ul className="ext-sia-chip-list">
							{ products.map( ( p ) => (
								<li key={ p.id }>
									{ p.name }{ ' ' }
									<Button
										variant="link"
										isDestructive
										label={ __(
											'Remove',
											'stock-audit-for-woocommerce'
										) }
										onClick={ () =>
											setProducts(
												products.filter(
													( x ) => x.id !== p.id
												)
											)
										}
									>
										×
									</Button>
								</li>
							) ) }
						</ul>
					) }
				</div>
			) }

			<div className="ext-sia-form-grid">
				<ToggleControl
					__nextHasNoMarginBottom
					label={ __( 'Blind count', 'stock-audit-for-woocommerce' ) }
					help={ __(
						'Counters do not see the expected quantity, on screen or on paper.',
						'stock-audit-for-woocommerce'
					) }
					checked={ blind }
					onChange={ setBlind }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Counted by', 'stock-audit-for-woocommerce' ) }
					help={ __(
						'Sections can be assigned to different people after the count is created.',
						'stock-audit-for-woocommerce'
					) }
					value={ assignTo }
					options={ [
						{
							value: '0',
							label: __(
								'Anyone who can count',
								'stock-audit-for-woocommerce'
							),
						},
						...options.counters.map( ( c ) => ( {
							value: String( c.id ),
							label: c.name,
						} ) ),
					] }
					onChange={ setAssignTo }
				/>
				<div>
					<RadioControl
						label={ __(
							'Open for counting',
							'stock-audit-for-woocommerce'
						) }
						selected={ when }
						options={ [
							{
								value: 'now',
								label: __(
									'Now',
									'stock-audit-for-woocommerce'
								),
							},
							{
								value: 'draft',
								label: __(
									'Later, by hand (keep as draft)',
									'stock-audit-for-woocommerce'
								),
							},
							{
								value: 'later',
								label: __(
									'On a set date',
									'stock-audit-for-woocommerce'
								),
							},
						] }
						onChange={ setWhen }
					/>
					{ when === 'later' && (
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="datetime-local"
							label={ __(
								'Opens on (store time)',
								'stock-audit-for-woocommerce'
							) }
							help={ __(
								'The assigned staff get an email when it opens.',
								'stock-audit-for-woocommerce'
							) }
							value={ scheduledFor }
							onChange={ setScheduledFor }
						/>
					) }
				</div>
			</div>
			<div className="ext-sia-form-actions">
				<Button
					variant="primary"
					isBusy={ busy }
					disabled={
						busy ||
						( kind === 'cycle' && ! products.length ) ||
						( when === 'later' && ! scheduledFor )
					}
					onClick={ save }
				>
					{ when === 'now'
						? __( 'Create and open', 'stock-audit-for-woocommerce' )
						: __( 'Create', 'stock-audit-for-woocommerce' ) }
				</Button>
				{ kind === 'full' && (
					<span className="ext-sia-muted">
						{ sprintf(
							/* translators: %s: example */
							__(
								'Every product and variation that tracks stock gets a line. %s',
								'stock-audit-for-woocommerce'
							),
							__(
								"Variations that use the parent's stock are counted on the parent.",
								'stock-audit-for-woocommerce'
							)
						) }
					</span>
				) }
			</div>
		</div>
	);
}

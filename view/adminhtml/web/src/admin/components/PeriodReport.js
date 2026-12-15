/**
 * Period report (SPEC 7.1, 7.6): opening stock + sales, refunds, receipts,
 * adjustments, counts and transfers = closing stock, in units and at cost,
 * for the store, by category or location and per product. A gap the ledger
 * cannot explain is shown, never hidden. Filters are kept in the URL.
 */
import {
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { money, qty } from '../format';
import ExportButtons from './ExportButtons';
import {
	CategorySelect,
	LocationSelect,
	Pager,
	ProductCell,
	fromUrl,
	toUrl,
	useReport,
} from './ReportParts';

const KEYS = [ 'from', 'to', 'category', 'location', 'all', 'orderby' ];

/**
 * Preset labels.
 *
 * @return {Object} preset => label.
 */
function presetLabels() {
	return {
		this_month: __( 'This month', 'stock-audit-for-woocommerce' ),
		last_month: __( 'Last month', 'stock-audit-for-woocommerce' ),
		this_quarter: __( 'This quarter', 'stock-audit-for-woocommerce' ),
		last_quarter: __( 'Last quarter', 'stock-audit-for-woocommerce' ),
		this_year: __( 'This year', 'stock-audit-for-woocommerce' ),
		last_year: __( 'Last year', 'stock-audit-for-woocommerce' ),
		this_week: __( 'This week', 'stock-audit-for-woocommerce' ),
		last_week: __( 'Last week', 'stock-audit-for-woocommerce' ),
		today: __( 'Today', 'stock-audit-for-woocommerce' ),
	};
}

/**
 * Class for a signed figure.
 *
 * @param {number} value Value.
 * @return {string} Class.
 */
function signClass( value ) {
	if ( ! value ) {
		return 'num';
	}
	return 'num ext-sia-diff ext-sia-diff--' + ( value < 0 ? 'down' : 'up' );
}

export default function PeriodReport() {
	const [ filters, setFilters ] = useState( () =>
		fromUrl( KEYS, { orderby: 'closing_value' } )
	);
	const [ page, setPage ] = useState( 1 );
	const [ groupBy, setGroupBy ] = useState( 'category' );
	const { data, total, loading, error } = useReport(
		'/reports/period',
		filters,
		page
	);

	const set = ( changes ) => {
		const next = { ...filters, ...changes };
		toUrl( KEYS, next );
		setPage( 1 );
		setFilters( next );
	};

	const presets = data ? data.presets : {};
	const labels = presetLabels();
	const current =
		Object.keys( presets ).find(
			( key ) =>
				data &&
				presets[ key ].from === data.from &&
				presets[ key ].to === data.to
		) || 'custom';
	const totals = data ? data.totals : null;
	const movements = data ? data.movements : {};
	// Movement columns that have anything in this period.
	const shown = totals
		? Object.keys( movements ).filter(
				( key ) => totals[ key ] || totals[ key + '_value' ]
		  )
		: [];
	const inUnits = shown
		.filter( ( key ) => totals[ key ] > 0 )
		.reduce( ( sum, key ) => sum + totals[ key ], 0 );
	const outUnits = shown
		.filter( ( key ) => totals[ key ] < 0 )
		.reduce( ( sum, key ) => sum + totals[ key ], 0 );

	return (
		<div className="ext-sia-variance ext-sia-period">
			<div className="ext-sia-toolbar ext-sia-variance__filters">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Period', 'stock-audit-for-woocommerce' ) }
					value={ current }
					options={ [
						...Object.keys( labels )
							.filter( ( key ) => presets[ key ] )
							.map( ( key ) => ( {
								value: key,
								label: labels[ key ],
							} ) ),
						{
							value: 'custom',
							label: __(
								'Custom dates',
								'stock-audit-for-woocommerce'
							),
						},
					] }
					onChange={ ( v ) =>
						presets[ v ] &&
						set( { from: presets[ v ].from, to: presets[ v ].to } )
					}
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __( 'From', 'stock-audit-for-woocommerce' ) }
					value={ filters.from || ( data ? data.from : '' ) }
					onChange={ ( v ) =>
						set( { from: v, to: filters.to || data.to } )
					}
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __( 'to', 'stock-audit-for-woocommerce' ) }
					value={ filters.to || ( data ? data.to : '' ) }
					onChange={ ( v ) =>
						set( { to: v, from: filters.from || data.from } )
					}
				/>
				<CategorySelect
					value={ filters.category }
					onChange={ ( v ) => set( { category: v } ) }
				/>
				<LocationSelect
					groups={ data ? data.groups.location : [] }
					value={ filters.location }
					onChange={ ( v ) => set( { location: v } ) }
				/>
			</div>

			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			{ ! data && loading && <Spinner /> }

			{ totals && (
				<>
					<div className="ext-sia-tiles" aria-busy={ loading }>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Opening stock',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>{ qty( totals.opening ) }</strong>
							<small>{ money( totals.opening_value ) }</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Movements',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>{ qty( inUnits + outUnits, true ) }</strong>
							<small>
								{ sprintf(
									/* translators: 1: units in, 2: units out */
									__(
										'%1$s in, %2$s out',
										'stock-audit-for-woocommerce'
									),
									qty( inUnits ),
									qty( -outUnits )
								) }
							</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Closing stock',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>{ qty( totals.closing ) }</strong>
							<small>{ money( totals.closing_value ) }</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Not explained by the ledger',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong
								className={
									totals.unexplained
										? 'ext-sia-diff ext-sia-diff--down'
										: ''
								}
							>
								{ qty( totals.unexplained, true ) }
							</strong>
							<small>
								{ totals.unexplained
									? money( totals.unexplained_value )
									: __(
											'Every change is in the ledger',
											'stock-audit-for-woocommerce'
									  ) }
							</small>
						</div>
					</div>
					{ totals.cost_gaps > 0 && (
						<p className="ext-sia-muted">
							{ __(
								'Some products have no cost; they are valued at their selling price.',
								'stock-audit-for-woocommerce'
							) }
						</p>
					) }
					<ExportButtons
						report="period"
						filters={ { ...filters, from: data.from, to: data.to } }
					/>

					<div className="ext-sia-variance__cols">
						<section className="ext-sia-panel-box">
							<h3>
								{ __(
									'Opening + movements = closing',
									'stock-audit-for-woocommerce'
								) }
							</h3>
							<table className="widefat striped ext-sia-reconcile">
								<thead>
									<tr>
										<th></th>
										<th className="num">
											{ __(
												'Units',
												'stock-audit-for-woocommerce'
											) }
										</th>
										<th className="num">
											{ __(
												'At cost',
												'stock-audit-for-woocommerce'
											) }
										</th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<th scope="row">
											{ __(
												'Opening stock',
												'stock-audit-for-woocommerce'
											) }
										</th>
										<td className="num">
											{ qty( totals.opening ) }
										</td>
										<td className="num">
											{ money( totals.opening_value ) }
										</td>
									</tr>
									{ shown.map( ( key ) => (
										<tr key={ key }>
											<th scope="row">
												{ movements[ key ] }
											</th>
											<td
												className={ signClass(
													totals[ key ]
												) }
											>
												{ qty( totals[ key ], true ) }
											</td>
											<td className="num">
												{ money(
													totals[ key + '_value' ]
												) }
											</td>
										</tr>
									) ) }
									{ !! (
										totals.unexplained ||
										totals.unexplained_value
									) && (
										<tr>
											<th scope="row">
												{ __(
													'Not explained',
													'stock-audit-for-woocommerce'
												) }
											</th>
											<td
												className={ signClass(
													totals.unexplained
												) }
											>
												{ qty(
													totals.unexplained,
													true
												) }
											</td>
											<td className="num">
												{ money(
													totals.unexplained_value
												) }
											</td>
										</tr>
									) }
									{ !! totals.revaluation && (
										<tr>
											<th scope="row">
												{ __(
													'Cost changes',
													'stock-audit-for-woocommerce'
												) }
											</th>
											<td className="num">—</td>
											<td className="num">
												{ money( totals.revaluation ) }
											</td>
										</tr>
									) }
									<tr className="ext-sia-total">
										<th scope="row">
											{ __(
												'Closing stock',
												'stock-audit-for-woocommerce'
											) }
										</th>
										<td className="num">
											{ qty( totals.closing ) }
										</td>
										<td className="num">
											{ money( totals.closing_value ) }
										</td>
									</tr>
								</tbody>
							</table>
						</section>

						<section className="ext-sia-panel-box">
							<div className="ext-sia-panel-head">
								<h3>
									{ __(
										'Totals',
										'stock-audit-for-woocommerce'
									) }
								</h3>
								<SelectControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									label={ __(
										'Group by',
										'stock-audit-for-woocommerce'
									) }
									hideLabelFromVision
									value={ groupBy }
									options={ [
										{
											value: 'category',
											label: __(
												'By category',
												'stock-audit-for-woocommerce'
											),
										},
										{
											value: 'location',
											label: __(
												'By location',
												'stock-audit-for-woocommerce'
											),
										},
									] }
									onChange={ setGroupBy }
								/>
							</div>
							<GroupTable
								rows={ data.groups[ groupBy ] }
								onPick={ ( g ) =>
									groupBy === 'category'
										? set( { category: String( g.key ) } )
										: set( {
												location:
													g.key === null
														? 'none'
														: String( g.key ),
										  } )
								}
							/>
							{ groupBy === 'category' && (
								<p className="ext-sia-muted">
									{ __(
										'A product in several categories is counted in each.',
										'stock-audit-for-woocommerce'
									) }
								</p>
							) }
						</section>
					</div>

					<div className="ext-sia-toolbar">
						<h3 className="ext-sia-toolbar__title">
							{ sprintf(
								/* translators: %d: products */
								__(
									'Products (%d)',
									'stock-audit-for-woocommerce'
								),
								total
							) }
						</h3>
						<CheckboxControl
							__nextHasNoMarginBottom
							label={ __(
								'Include products that did not move',
								'stock-audit-for-woocommerce'
							) }
							checked={ !! filters.all }
							onChange={ ( v ) => set( { all: v ? '1' : '' } ) }
						/>
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Sort',
								'stock-audit-for-woocommerce'
							) }
							value={ filters.orderby || 'closing_value' }
							options={ [
								{
									value: 'closing_value',
									label: __(
										'Closing value',
										'stock-audit-for-woocommerce'
									),
								},
								{
									value: 'movement',
									label: __(
										'Most movement',
										'stock-audit-for-woocommerce'
									),
								},
								{
									value: 'unexplained',
									label: __(
										'Not explained',
										'stock-audit-for-woocommerce'
									),
								},
								{
									value: 'opening_value',
									label: __(
										'Opening value',
										'stock-audit-for-woocommerce'
									),
								},
							] }
							onChange={ ( v ) => set( { orderby: v } ) }
						/>
					</div>
					<table className="widefat striped ext-sia-variance-lines">
						<thead>
							<tr>
								<th>
									{ __(
										'Product',
										'stock-audit-for-woocommerce'
									) }
								</th>
								<th className="num">
									{ __(
										'Opening',
										'stock-audit-for-woocommerce'
									) }
								</th>
								{ shown.map( ( key ) => (
									<th className="num" key={ key }>
										{ movements[ key ] }
									</th>
								) ) }
								<th className="num">
									{ __(
										'Not explained',
										'stock-audit-for-woocommerce'
									) }
								</th>
								<th className="num">
									{ __(
										'Closing',
										'stock-audit-for-woocommerce'
									) }
								</th>
								<th className="num">
									{ __(
										'Closing value',
										'stock-audit-for-woocommerce'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ data.rows.map( ( row ) => (
								<tr key={ row.product_id }>
									<ProductCell row={ row } />
									<td className="num">
										{ qty( row.opening ) }
									</td>
									{ shown.map( ( key ) => (
										<td
											className={ signClass(
												row[ key ]
											) }
											key={ key }
										>
											{ row[ key ]
												? qty( row[ key ], true )
												: '' }
										</td>
									) ) }
									<td
										className={ signClass(
											row.unexplained
										) }
									>
										{ row.unexplained
											? qty( row.unexplained, true )
											: '' }
									</td>
									<td className="num">
										{ qty( row.closing ) }
									</td>
									<td className="num">
										{ money( row.closing_value ) }
										{ row.cost_gaps ? ' *' : '' }
									</td>
								</tr>
							) ) }
							{ ! data.rows.length && (
								<tr>
									<td colSpan={ shown.length + 5 }>
										{ __(
											'No product moved in this period.',
											'stock-audit-for-woocommerce'
										) }
									</td>
								</tr>
							) }
						</tbody>
					</table>
					<Pager page={ page } total={ total } onPage={ setPage } />
				</>
			) }
		</div>
	);
}

/**
 * Totals per category or location.
 *
 * @param {Object}   props
 * @param {Array}    props.rows   Groups.
 * @param {Function} props.onPick Filter by a group.
 */
function GroupTable( { rows, onPick } ) {
	return (
		<table className="widefat striped">
			<thead>
				<tr>
					<th></th>
					<th className="num">
						{ __( 'Opening', 'stock-audit-for-woocommerce' ) }
					</th>
					<th className="num">
						{ __( 'Closing', 'stock-audit-for-woocommerce' ) }
					</th>
					<th className="num">
						{ __( 'Closing value', 'stock-audit-for-woocommerce' ) }
					</th>
				</tr>
			</thead>
			<tbody>
				{ rows.map( ( g ) => (
					<tr key={ String( g.key ) }>
						<td>
							<button
								type="button"
								className="button-link"
								onClick={ () => onPick( g ) }
							>
								{ g.label }
							</button>
						</td>
						<td className="num">{ qty( g.opening ) }</td>
						<td className="num">{ qty( g.closing ) }</td>
						<td className="num">{ money( g.closing_value ) }</td>
					</tr>
				) ) }
				{ ! rows.length && (
					<tr>
						<td colSpan="4">
							{ __(
								'Nothing to show.',
								'stock-audit-for-woocommerce'
							) }
						</td>
					</tr>
				) }
			</tbody>
		</table>
	);
}

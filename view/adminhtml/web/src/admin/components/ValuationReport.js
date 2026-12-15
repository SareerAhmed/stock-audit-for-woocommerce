/**
 * Stock valuation (SPEC 7.6): stock and its value at cost and at retail,
 * now or at the end of any past day (replayed from the ledger), by
 * category, location and product. Products without a cost are valued at
 * their selling price and flagged. Filters are kept in the URL.
 */
import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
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

const KEYS = [ 'date', 'category', 'location', 'gaps', 'zero', 'orderby' ];

export default function ValuationReport() {
	const [ filters, setFilters ] = useState( () =>
		fromUrl( KEYS, { orderby: 'value' } )
	);
	const [ page, setPage ] = useState( 1 );
	const [ groupBy, setGroupBy ] = useState( 'category' );
	const { data, total, loading, error } = useReport(
		'/reports/valuation',
		filters,
		page
	);

	const set = ( changes ) => {
		const next = { ...filters, ...changes };
		toUrl( KEYS, next );
		setPage( 1 );
		setFilters( next );
	};
	const totals = data ? data.totals : null;

	return (
		<div className="ext-sia-variance ext-sia-valuation">
			<div className="ext-sia-toolbar ext-sia-variance__filters">
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __(
						'Stock at the end of',
						'stock-audit-for-woocommerce'
					) }
					help={
						filters.date
							? ''
							: __( 'Empty: now', 'stock-audit-for-woocommerce' )
					}
					value={ filters.date || '' }
					onChange={ ( v ) => set( { date: v } ) }
				/>
				{ filters.date && (
					<Button
						variant="link"
						onClick={ () => set( { date: '' } ) }
					>
						{ __( 'Show now', 'stock-audit-for-woocommerce' ) }
					</Button>
				) }
				<CategorySelect
					value={ filters.category }
					onChange={ ( v ) => set( { category: v } ) }
				/>
				<LocationSelect
					groups={ data ? data.groups.location : [] }
					value={ filters.location }
					onChange={ ( v ) => set( { location: v } ) }
				/>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Only products without a cost',
						'stock-audit-for-woocommerce'
					) }
					checked={ !! filters.gaps }
					onChange={ ( v ) => set( { gaps: v ? '1' : '' } ) }
				/>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Include products with no stock',
						'stock-audit-for-woocommerce'
					) }
					checked={ !! filters.zero }
					onChange={ ( v ) => set( { zero: v ? '1' : '' } ) }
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
									'Value at cost',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>{ money( totals.value ) }</strong>
							<small>
								{ data.live
									? __(
											'Stock now',
											'stock-audit-for-woocommerce'
									  )
									: sprintf(
											/* translators: %s: date */
											__(
												'At the end of %s',
												'stock-audit-for-woocommerce'
											),
											data.date
									  ) }
							</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Value at retail',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>{ money( totals.retail ) }</strong>
							<small>
								{ sprintf(
									/* translators: %s: amount */
									__(
										'Margin in stock: %s',
										'stock-audit-for-woocommerce'
									),
									money( totals.retail - totals.value )
								) }
							</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Units in stock',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>{ qty( totals.qty ) }</strong>
							<small>
								{ sprintf(
									/* translators: %d: products */
									_n(
										'%d product',
										'%d products',
										totals.products,
										'stock-audit-for-woocommerce'
									),
									totals.products
								) }
							</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Without a cost',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong
								className={
									totals.cost_gaps
										? 'ext-sia-diff ext-sia-diff--down'
										: ''
								}
							>
								{ qty( totals.cost_gaps ) }
							</strong>
							<small>
								{ totals.cost_gaps
									? sprintf(
											/* translators: %s: amount */
											__(
												'%s of the value is at selling price',
												'stock-audit-for-woocommerce'
											),
											money( totals.gap_value )
									  )
									: __(
											'Every product has a cost',
											'stock-audit-for-woocommerce'
									  ) }
							</small>
						</div>
					</div>
					{ totals.negative > 0 && (
						<Notice status="warning" isDismissible={ false }>
							{ sprintf(
								/* translators: %d: products */
								_n(
									'%d product has negative stock; it lowers the totals.',
									'%d products have negative stock; they lower the totals.',
									totals.negative,
									'stock-audit-for-woocommerce'
								),
								totals.negative
							) }
						</Notice>
					) }
					<ExportButtons
						report="valuation"
						filters={ {
							...filters,
							date: data.live ? '' : data.date,
						} }
					/>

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
						<table className="widefat striped">
							<thead>
								<tr>
									<th></th>
									<th className="num">
										{ __(
											'Products',
											'stock-audit-for-woocommerce'
										) }
									</th>
									<th className="num">
										{ __(
											'Units',
											'stock-audit-for-woocommerce'
										) }
									</th>
									<th className="num">
										{ __(
											'Value at cost',
											'stock-audit-for-woocommerce'
										) }
									</th>
									<th className="num">
										{ __(
											'Value at retail',
											'stock-audit-for-woocommerce'
										) }
									</th>
								</tr>
							</thead>
							<tbody>
								{ data.groups[ groupBy ].map( ( g ) => (
									<tr key={ String( g.key ) }>
										<td>
											<button
												type="button"
												className="button-link"
												onClick={ () =>
													groupBy === 'category'
														? set( {
																category:
																	String(
																		g.key
																	),
														  } )
														: set( {
																location:
																	g.key ===
																	null
																		? 'none'
																		: String(
																				g.key
																		  ),
														  } )
												}
											>
												{ g.label }
											</button>
										</td>
										<td className="num">
											{ qty( g.products ) }
										</td>
										<td className="num">
											{ qty( g.qty ) }
										</td>
										<td className="num">
											{ money( g.value ) }
										</td>
										<td className="num">
											{ money( g.retail ) }
										</td>
									</tr>
								) ) }
							</tbody>
						</table>
						{ groupBy === 'category' && (
							<p className="ext-sia-muted">
								{ __(
									'A product in several categories is counted in each.',
									'stock-audit-for-woocommerce'
								) }
							</p>
						) }
					</section>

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
						<SelectControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Sort',
								'stock-audit-for-woocommerce'
							) }
							value={ filters.orderby || 'value' }
							options={ [
								{
									value: 'value',
									label: __(
										'Value at cost',
										'stock-audit-for-woocommerce'
									),
								},
								{
									value: 'retail',
									label: __(
										'Value at retail',
										'stock-audit-for-woocommerce'
									),
								},
								{
									value: 'qty',
									label: __(
										'Stock',
										'stock-audit-for-woocommerce'
									),
								},
								{
									value: 'product',
									label: __(
										'Product',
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
										'Stock',
										'stock-audit-for-woocommerce'
									) }
								</th>
								<th className="num">
									{ __(
										'Unit cost',
										'stock-audit-for-woocommerce'
									) }
								</th>
								<th className="num">
									{ __(
										'Unit price',
										'stock-audit-for-woocommerce'
									) }
								</th>
								<th className="num">
									{ __(
										'Value at cost',
										'stock-audit-for-woocommerce'
									) }
								</th>
								<th className="num">
									{ __(
										'Value at retail',
										'stock-audit-for-woocommerce'
									) }
								</th>
							</tr>
						</thead>
						<tbody>
							{ data.rows.map( ( row ) => (
								<tr key={ row.product_id }>
									<ProductCell row={ row } />
									<td
										className={
											row.qty < 0
												? 'num ext-sia-diff ext-sia-diff--down'
												: 'num'
										}
									>
										{ qty( row.qty ) }
									</td>
									<td className="num">
										{ row.unit_cost === null ? (
											<span className="ext-sia-muted">
												{ __(
													'No cost',
													'stock-audit-for-woocommerce'
												) }
											</span>
										) : (
											money( row.unit_cost )
										) }
									</td>
									<td className="num">
										{ money( row.unit_price ) }
									</td>
									<td className="num">
										{ money( row.value ) }
										{ row.cost_gaps ? ' *' : '' }
									</td>
									<td className="num">
										{ money( row.retail ) }
									</td>
								</tr>
							) ) }
							{ ! data.rows.length && (
								<tr>
									<td colSpan="6">
										{ __(
											'No products match these filters.',
											'stock-audit-for-woocommerce'
										) }
									</td>
								</tr>
							) }
						</tbody>
					</table>
					{ totals.cost_gaps > 0 && (
						<p className="ext-sia-muted">
							{ __(
								'* No cost: valued at the selling price.',
								'stock-audit-for-woocommerce'
							) }
						</p>
					) }
					<Pager page={ page } total={ total } onPage={ setPage } />
				</>
			) }
		</div>
	);
}

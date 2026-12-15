/**
 * Shrinkage dashboard (SPEC 7.5): loss at cost and retail for a date range,
 * the rate against sales, the previous period, a monthly trend and the
 * loss by reason, product, category, staff member and location. Every
 * figure links to the ledger lines behind it; the ledger view's totals
 * equal the figure. Filters are kept in the URL.
 */
import {
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { get } from '../api';
import { money, qty } from '../format';
import {
	CategorySelect,
	LocationSelect,
	fromUrl,
	toUrl,
	useReport,
} from './ReportParts';
import ShrinkageTrend from './ShrinkageTrend';
import ExportButtons from './ExportButtons';

const KEYS = [ 'from', 'to', 'category', 'location', 'user', 'reason' ];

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
	};
}

/**
 * Percent text.
 *
 * @param {number|null} value Value.
 * @return {string} Text.
 */
function percent( value ) {
	return value === null || value === undefined ? '—' : qty( value ) + '%';
}

/**
 * A figure that opens the ledger lines behind it.
 *
 * @param {Object} props
 * @param {string} props.href     Ledger link.
 * @param {Object} props.children Text.
 */
function Drill( { href, children } ) {
	return (
		<a
			className="ext-sia-drill"
			href={ href }
			title={ __(
				'Open these ledger lines',
				'stock-audit-for-woocommerce'
			) }
		>
			{ children }
		</a>
	);
}

/**
 * One group table.
 *
 * @param {Object} props
 * @param {string} props.title Title.
 * @param {Array}  props.rows  Rows.
 * @param {string} props.empty Text when empty.
 */
function GroupTable( { title, rows, empty } ) {
	return (
		<section className="ext-sia-panel-box">
			<h3>{ title }</h3>
			<table className="widefat striped">
				<thead>
					<tr>
						<th></th>
						<th className="num">
							{ __( 'Units', 'stock-audit-for-woocommerce' ) }
						</th>
						<th className="num">
							{ __( 'At cost', 'stock-audit-for-woocommerce' ) }
						</th>
						<th className="num">
							{ __( 'At retail', 'stock-audit-for-woocommerce' ) }
						</th>
					</tr>
				</thead>
				<tbody>
					{ rows.map( ( row ) => (
						<tr key={ String( row.key ) }>
							<td>
								{ row.edit_url ? (
									<a href={ row.edit_url }>{ row.label }</a>
								) : (
									row.label
								) }
								{ row.sku && (
									<div className="ext-sia-muted">
										{ row.sku }
									</div>
								) }
							</td>
							<td className="num">
								<Drill href={ row.ledger_url }>
									{ qty( row.units ) }
								</Drill>
							</td>
							<td className="num">
								<Drill href={ row.ledger_url }>
									{ money( row.cost ) }
								</Drill>
								{ row.cost_gaps ? ' *' : '' }
							</td>
							<td className="num">
								<Drill href={ row.ledger_url }>
									{ money( row.retail ) }
								</Drill>
							</td>
						</tr>
					) ) }
					{ ! rows.length && (
						<tr>
							<td colSpan="4" className="ext-sia-muted">
								{ empty }
							</td>
						</tr>
					) }
				</tbody>
			</table>
		</section>
	);
}

export default function ShrinkageDashboard() {
	const [ filters, setFilters ] = useState( () => fromUrl( KEYS ) );
	const [ reasons, setReasons ] = useState( [] );
	const { data, loading, error } = useReport(
		'/reports/shrinkage',
		filters,
		1
	);

	useEffect( () => {
		get( '/reasons', { status: 'all' } )
			.then( ( list ) =>
				setReasons( list.filter( ( r ) => r.is_shrinkage ) )
			)
			.catch( () => setReasons( [] ) );
	}, [] );

	const set = ( changes ) => {
		const next = { ...filters, ...changes };
		toUrl( KEYS, next );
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
	const nothing = __(
		'No shrinkage in this period.',
		'stock-audit-for-woocommerce'
	);

	return (
		<div className="ext-sia-variance ext-sia-shrinkage">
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
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Reason', 'stock-audit-for-woocommerce' ) }
					value={ filters.reason || '' }
					options={ [
						{
							value: '',
							label: __(
								'All shrinkage reasons',
								'stock-audit-for-woocommerce'
							),
						},
						...reasons.map( ( r ) => ( {
							value: String( r.id ),
							label: r.label,
						} ) ),
					] }
					onChange={ ( v ) => set( { reason: v } ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __(
						'Staff member',
						'stock-audit-for-woocommerce'
					) }
					value={ filters.user || '' }
					options={ [
						{
							value: '',
							label: __(
								'Everyone',
								'stock-audit-for-woocommerce'
							),
						},
						...( data ? data.groups.user : [] ).map( ( u ) => ( {
							value: u.key ? String( u.key ) : 'none',
							label: u.label,
						} ) ),
					] }
					onChange={ ( v ) => set( { user: v } ) }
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
									'Loss at cost',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>
								<Drill href={ totals.ledger_url }>
									{ money( totals.cost ) }
								</Drill>
							</strong>
							<small>
								{ sprintf(
									/* translators: %s: units */
									__(
										'%s units',
										'stock-audit-for-woocommerce'
									),
									qty( totals.units )
								) }
							</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Loss at retail',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>
								<Drill href={ totals.ledger_url }>
									{ money( totals.retail ) }
								</Drill>
							</strong>
							<small>
								{ sprintf(
									/* translators: %d: ledger lines */
									__(
										'%d ledger lines',
										'stock-audit-for-woocommerce'
									),
									totals.lines
								) }
							</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Shrinkage rate',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>{ percent( data.rate ) }</strong>
							<small>
								{ __(
									'of net sales',
									'stock-audit-for-woocommerce'
								) }{ ' ' }
								<Drill href={ data.sales.ledger_url }>
									{ money( data.sales.retail ) }
								</Drill>
							</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Previous period',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>
								<Drill href={ data.previous.totals.ledger_url }>
									{ money( data.previous.totals.cost ) }
								</Drill>
							</strong>
							<small>
								{ data.previous.change === null
									? sprintf(
											/* translators: 1: start date, 2: end date */
											__(
												'%1$s to %2$s',
												'stock-audit-for-woocommerce'
											),
											data.previous.from,
											data.previous.to
									  )
									: sprintf(
											/* translators: 1: change in percent, 2: rate */
											__(
												'This period: %1$s · rate then %2$s',
												'stock-audit-for-woocommerce'
											),
											( data.previous.change > 0
												? '+'
												: '' ) +
												qty( data.previous.change ) +
												'%',
											percent( data.previous.rate )
									  ) }
							</small>
						</div>
					</div>
					{ totals.cost_gaps > 0 && (
						<p className="ext-sia-muted">
							{ __(
								'* Some lines have no cost; they are valued at the selling price.',
								'stock-audit-for-woocommerce'
							) }
						</p>
					) }
					<p className="ext-sia-muted">
						{ __(
							'Click any figure to see the ledger lines behind it. Shrinkage is stock taken away with a reason marked as shrinkage, count corrections included, less anything undone.',
							'stock-audit-for-woocommerce'
						) }
					</p>
					<ExportButtons
						report="shrinkage"
						filters={ { ...filters, from: data.from, to: data.to } }
					/>

					<section className="ext-sia-panel-box">
						<h3>
							{ __(
								'Loss at cost by month',
								'stock-audit-for-woocommerce'
							) }
						</h3>
						<ShrinkageTrend months={ data.trend } />
						<details className="ext-sia-trend__table">
							<summary>
								{ __(
									'Show as a table',
									'stock-audit-for-woocommerce'
								) }
							</summary>
							<table className="widefat striped">
								<thead>
									<tr>
										<th>
											{ __(
												'Month',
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
												'At cost',
												'stock-audit-for-woocommerce'
											) }
										</th>
										<th className="num">
											{ __(
												'At retail',
												'stock-audit-for-woocommerce'
											) }
										</th>
										<th className="num">
											{ __(
												'Rate of sales',
												'stock-audit-for-woocommerce'
											) }
										</th>
									</tr>
								</thead>
								<tbody>
									{ data.trend.map( ( m ) => (
										<tr key={ m.month }>
											<td>{ m.label }</td>
											<td className="num">
												{ qty( m.units ) }
											</td>
											<td className="num">
												<Drill href={ m.ledger_url }>
													{ money( m.cost ) }
												</Drill>
											</td>
											<td className="num">
												{ money( m.retail ) }
											</td>
											<td className="num">
												{ percent( m.rate ) }
											</td>
										</tr>
									) ) }
								</tbody>
							</table>
						</details>
					</section>

					<div className="ext-sia-variance__cols ext-sia-shrinkage__grid">
						<GroupTable
							title={ __(
								'By reason',
								'stock-audit-for-woocommerce'
							) }
							rows={ data.groups.reason }
							empty={ nothing }
						/>
						<GroupTable
							title={ __(
								'Top products',
								'stock-audit-for-woocommerce'
							) }
							rows={ data.groups.product }
							empty={ nothing }
						/>
						<GroupTable
							title={ __(
								'Top categories',
								'stock-audit-for-woocommerce'
							) }
							rows={ data.groups.category }
							empty={ nothing }
						/>
						<GroupTable
							title={ __(
								'By staff member',
								'stock-audit-for-woocommerce'
							) }
							rows={ data.groups.user }
							empty={ nothing }
						/>
						{ data.groups.location.length > 1 && (
							<GroupTable
								title={ __(
									'By location',
									'stock-audit-for-woocommerce'
								) }
								rows={ data.groups.location }
								empty={ nothing }
							/>
						) }
					</div>
					<p className="ext-sia-muted">
						{ __(
							'A category includes its sub-categories; a product in several categories is counted in each. Variations are shown under their product.',
							'stock-audit-for-woocommerce'
						) }
					</p>
				</>
			) }
		</div>
	);
}

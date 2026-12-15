/**
 * Variance report (SPEC 7.4): filters, accuracy and value tiles, totals by
 * group (click a row to filter), lines, products that are often wrong, a
 * product's count history and CSV / Excel / PDF downloads. Filters are kept
 * in the URL so a view can be shared.
 */
import {
	Button,
	CheckboxControl,
	Modal,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { flatten, get } from '../api';
import { dateTime, money, qty } from '../format';
import ExportButtons from './ExportButtons';

const PER_PAGE = 50;
const KEYS = [
	'after',
	'before',
	'count',
	'category',
	'location',
	'counter',
	'reason',
	'differences',
	'orderby',
];

/**
 * Filters from the URL.
 *
 * @return {Object} Filters.
 */
function fromUrl() {
	const params = new URLSearchParams( window.location.search );
	const out = { orderby: 'value' };
	KEYS.forEach( ( key ) => {
		if ( params.get( key ) ) {
			out[ key ] = params.get( key );
		}
	} );
	return out;
}

/**
 * Filters to the URL.
 *
 * @param {Object} filters Filters.
 */
function toUrl( filters ) {
	const url = new URL( window.location.href );
	KEYS.forEach( ( key ) => {
		if ( filters[ key ] ) {
			url.searchParams.set( key, String( filters[ key ] ) );
		} else {
			url.searchParams.delete( key );
		}
	} );
	window.history.replaceState( null, '', url.toString() );
}

/**
 * Percentage text.
 *
 * @param {number|null} value Value.
 * @return {string} Text.
 */
function percent( value ) {
	return value === null || value === undefined ? '—' : qty( value ) + '%';
}

/**
 * Class for a signed value.
 *
 * @param {number} value Value.
 * @return {string} Class.
 */
function signClass( value ) {
	if ( ! value ) {
		return 'ext-sia-diff';
	}
	return 'ext-sia-diff ext-sia-diff--' + ( value < 0 ? 'down' : 'up' );
}

/**
 * Query for the REST routes (dates as the start / end of the day).
 *
 * @param {Object} filters Filters.
 * @return {Object} Query.
 */
function query( filters ) {
	return flatten( {
		...filters,
		after: filters.after ? filters.after + 'T00:00:00' : '',
		before: filters.before ? filters.before + 'T23:59:59' : '',
		differences: filters.differences ? 1 : '',
	} );
}

export default function VarianceReport() {
	const [ filters, setFilters ] = useState( fromUrl );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ total, setTotal ] = useState( 0 );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ groupBy, setGroupBy ] = useState( 'category' );
	const [ categories, setCategories ] = useState( [] );
	const [ reasons, setReasons ] = useState( [] );
	const [ problems, setProblems ] = useState( null );
	const [ history, setHistory ] = useState( null );

	useEffect( () => {
		apiFetch( {
			path: '/wp/v2/product_cat?per_page=100&_fields=id,name,parent',
		} )
			.then( setCategories )
			.catch( () => setCategories( [] ) );
		get( '/reasons' )
			.then( setReasons )
			.catch( () => setReasons( [] ) );
	}, [] );

	useEffect( () => {
		toUrl( filters );
		setLoading( true );
		setError( '' );
		apiFetch( {
			path: addQueryArgs( '/ext-sia/v1/reports/variance', {
				...query( filters ),
				page,
				per_page: PER_PAGE,
			} ),
			parse: false,
		} )
			.then( ( response ) => {
				setTotal(
					parseInt( response.headers.get( 'X-WP-Total' ), 10 ) || 0
				);
				return response.json();
			} )
			.then( setData )
			.catch( ( e ) =>
				setError(
					e && e.message
						? e.message
						: __(
								'The report could not be loaded.',
								'stock-audit-for-woocommerce'
						  )
				)
			)
			.finally( () => setLoading( false ) );
		get( '/reports/variance/products', {
			...query( filters ),
			per_page: 10,
		} )
			.then( setProblems )
			.catch( () => setProblems( [] ) );
	}, [ filters, page ] );

	const set = ( key, value ) => {
		setPage( 1 );
		setFilters( { ...filters, [ key ]: value } );
	};

	const openHistory = ( line ) => {
		setHistory( { name: line.name, rows: null } );
		get( '/reports/variance/products/' + line.product_id )
			.then( ( rows ) => setHistory( { name: line.name, rows } ) )
			.catch( () => setHistory( { name: line.name, rows: [] } ) );
	};

	const pick = ( group ) => {
		const key = {
			category: 'category',
			location: 'location',
			counter: 'counter',
			reason: 'reason',
			count: 'count',
		}[ groupBy ];
		let value = group.key;
		if ( groupBy === 'location' && value === null ) {
			value = 'none';
		}
		if ( value === null ) {
			return;
		}
		set( key, String( value ) );
	};

	const groups = data ? data.groups : {};
	const totals = data ? data.totals : null;
	const counterOptions = ( groups.counter || [] ).filter(
		( g ) => g.key !== null
	);
	const locationOptions = groups.location || [];
	const countLabel =
		filters.count && groups.count && groups.count.length
			? groups.count[ 0 ].label
			: '#' + filters.count;

	return (
		<div className="ext-sia-variance">
			<div className="ext-sia-toolbar ext-sia-variance__filters">
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __(
						'Applied from',
						'stock-audit-for-woocommerce'
					) }
					value={ filters.after || '' }
					onChange={ ( v ) => set( 'after', v ) }
				/>
				<TextControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					type="date"
					label={ __( 'to', 'stock-audit-for-woocommerce' ) }
					value={ filters.before || '' }
					onChange={ ( v ) => set( 'before', v ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Category', 'stock-audit-for-woocommerce' ) }
					value={ filters.category || '' }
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
					onChange={ ( v ) => set( 'category', v ) }
				/>
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Counted by', 'stock-audit-for-woocommerce' ) }
					value={ filters.counter || '' }
					options={ [
						{
							value: '',
							label: __(
								'Everyone',
								'stock-audit-for-woocommerce'
							),
						},
						...counterOptions.map( ( c ) => ( {
							value: String( c.key ),
							label: c.label,
						} ) ),
					] }
					onChange={ ( v ) => set( 'counter', v ) }
				/>
				{ ( locationOptions.length > 1 || filters.location ) && (
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Location',
							'stock-audit-for-woocommerce'
						) }
						value={ filters.location || '' }
						options={ [
							{
								value: '',
								label: __(
									'All locations',
									'stock-audit-for-woocommerce'
								),
							},
							...locationOptions.map( ( l ) => ( {
								value:
									l.key === null ? 'none' : String( l.key ),
								label: l.label,
							} ) ),
						] }
						onChange={ ( v ) => set( 'location', v ) }
					/>
				) }
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Reason', 'stock-audit-for-woocommerce' ) }
					value={ filters.reason || '' }
					options={ [
						{
							value: '',
							label: __(
								'All reasons',
								'stock-audit-for-woocommerce'
							),
						},
						...reasons.map( ( r ) => ( {
							value: String( r.id ),
							label: r.label,
						} ) ),
					] }
					onChange={ ( v ) => set( 'reason', v ) }
				/>
				<CheckboxControl
					__nextHasNoMarginBottom
					label={ __(
						'Only lines with a difference',
						'stock-audit-for-woocommerce'
					) }
					checked={ !! filters.differences }
					onChange={ ( v ) => set( 'differences', v ? '1' : '' ) }
				/>
			</div>
			{ filters.count && (
				<ul className="ext-sia-chip-list">
					<li>
						{ sprintf(
							/* translators: %s: count title */
							__( 'Count: %s', 'stock-audit-for-woocommerce' ),
							countLabel
						) }
						<Button
							variant="link"
							label={ __(
								'Show all counts',
								'stock-audit-for-woocommerce'
							) }
							onClick={ () => set( 'count', '' ) }
						>
							×
						</Button>
					</li>
				</ul>
			) }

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
									'Accuracy (lines)',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>{ percent( totals.accuracy ) }</strong>
							<small>
								{ sprintf(
									/* translators: 1: exact lines, 2: lines counted */
									__(
										'%1$d of %2$d lines had no difference',
										'stock-audit-for-woocommerce'
									),
									totals.exact,
									totals.lines
								) }
							</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Accuracy (value)',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong>
								{ percent( totals.value_accuracy ) }
							</strong>
							<small>
								{ sprintf(
									/* translators: %s: amount */
									__(
										'%s off, in either direction',
										'stock-audit-for-woocommerce'
									),
									money( totals.cost_abs )
								) }
							</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __(
									'Net difference at cost',
									'stock-audit-for-woocommerce'
								) }
							</span>
							<strong className={ signClass( totals.cost ) }>
								{ money( totals.cost ) }
							</strong>
							<small>
								{ sprintf(
									/* translators: %s: amount */
									__(
										'At retail: %s',
										'stock-audit-for-woocommerce'
									),
									money( totals.retail )
								) }
							</small>
						</div>
						<div className="ext-sia-tile">
							<span>
								{ __( 'Units', 'stock-audit-for-woocommerce' ) }
							</span>
							<strong className={ signClass( totals.units ) }>
								{ qty( totals.units, true ) }
							</strong>
							<small>
								{ sprintf(
									/* translators: 1: units missing, 2: units found extra */
									__(
										'%1$s missing, %2$s found extra',
										'stock-audit-for-woocommerce'
									),
									qty( totals.missing_units ),
									qty( totals.extra_units )
								) }
							</small>
						</div>
					</div>
					{ totals.cost_gaps > 0 && (
						<p className="ext-sia-muted">
							{ sprintf(
								/* translators: %d: lines */
								_n(
									'%d line is for a product with no cost; it is valued at its selling price.',
									'%d lines are for products with no cost; they are valued at their selling price.',
									totals.cost_gaps,
									'stock-audit-for-woocommerce'
								),
								totals.cost_gaps
							) }
						</p>
					) }

					<ExportButtons
						report="variance"
						filters={ query( filters ) }
					/>

					<div className="ext-sia-variance__cols">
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
											value: 'counter',
											label: __(
												'By counter',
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
										{
											value: 'reason',
											label: __(
												'By reason',
												'stock-audit-for-woocommerce'
											),
										},
										{
											value: 'count',
											label: __(
												'By count',
												'stock-audit-for-woocommerce'
											),
										},
									] }
									onChange={ setGroupBy }
								/>
							</div>
							{ groupBy === 'category' && (
								<p className="ext-sia-muted">
									{ __(
										'A product in two categories is in both rows, so rows can add up to more than the total.',
										'stock-audit-for-woocommerce'
									) }
								</p>
							) }
							<table className="widefat striped">
								<thead>
									<tr>
										<th></th>
										<th className="num">
											{ __(
												'Lines',
												'stock-audit-for-woocommerce'
											) }
										</th>
										<th className="num">
											{ __(
												'Accuracy',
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
									</tr>
								</thead>
								<tbody>
									{ ( groups[ groupBy ] || [] ).length ===
										0 && (
										<tr>
											<td colSpan={ 6 }>
												{ __(
													'Nothing to show.',
													'stock-audit-for-woocommerce'
												) }
											</td>
										</tr>
									) }
									{ ( groups[ groupBy ] || [] ).map(
										( group ) => (
											<tr key={ String( group.key ) }>
												<td>
													<Button
														variant="link"
														onClick={ () =>
															pick( group )
														}
													>
														{ group.label }
													</Button>
												</td>
												<td className="num">
													{ group.lines }
												</td>
												<td className="num">
													{ percent(
														group.accuracy
													) }
												</td>
												<td
													className={
														'num ' +
														signClass( group.units )
													}
												>
													{ qty( group.units, true ) }
												</td>
												<td
													className={
														'num ' +
														signClass( group.cost )
													}
												>
													{ money( group.cost ) }
												</td>
												<td className="num">
													{ money( group.retail ) }
												</td>
											</tr>
										)
									) }
								</tbody>
							</table>
						</section>

						<section className="ext-sia-panel-box">
							<h3>
								{ __(
									'Often wrong',
									'stock-audit-for-woocommerce'
								) }
							</h3>
							<p className="ext-sia-muted">
								{ __(
									'Products whose count differed most often. Click one for its count history.',
									'stock-audit-for-woocommerce'
								) }
							</p>
							{ problems === null && <Spinner /> }
							{ problems && (
								<table className="widefat striped">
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
													'Wrong',
													'stock-audit-for-woocommerce'
												) }
											</th>
											<th className="num">
												{ __(
													'Off by (cost)',
													'stock-audit-for-woocommerce'
												) }
											</th>
										</tr>
									</thead>
									<tbody>
										{ problems.length === 0 && (
											<tr>
												<td colSpan={ 3 }>
													{ __(
														'Nothing to show.',
														'stock-audit-for-woocommerce'
													) }
												</td>
											</tr>
										) }
										{ problems.map( ( p ) => (
											<tr key={ p.product_id }>
												<td>
													<Button
														variant="link"
														onClick={ () =>
															openHistory( p )
														}
													>
														{ p.name }
													</Button>
													{ p.sku && (
														<div className="ext-sia-muted">
															{ p.sku }
														</div>
													) }
												</td>
												<td className="num">
													{ sprintf(
														/* translators: 1: wrong counts, 2: counts */
														__(
															'%1$d of %2$d',
															'stock-audit-for-woocommerce'
														),
														p.wrong,
														p.times
													) }
												</td>
												<td className="num">
													{ money( p.cost_abs ) }
												</td>
											</tr>
										) ) }
									</tbody>
								</table>
							) }
						</section>
					</div>

					<div className="ext-sia-toolbar">
						<h3 className="ext-sia-toolbar__title">
							{ sprintf(
								/* translators: %d: lines */
								__(
									'Lines (%d)',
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
										'Largest value difference',
										'stock-audit-for-woocommerce'
									),
								},
								{
									value: 'units',
									label: __(
										'Largest unit difference',
										'stock-audit-for-woocommerce'
									),
								},
								{
									value: 'date',
									label: __(
										'Newest count',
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
							onChange={ ( v ) => set( 'orderby', v ) }
						/>
					</div>
					<LinesTable
						lines={ data.lines }
						onProduct={ openHistory }
					/>
					{ total > PER_PAGE && (
						<div className="ext-sia-pager">
							<Button
								variant="secondary"
								disabled={ page <= 1 }
								onClick={ () => setPage( page - 1 ) }
							>
								{ __(
									'Previous',
									'stock-audit-for-woocommerce'
								) }
							</Button>
							<span>
								{ sprintf(
									/* translators: 1: page, 2: pages */
									__(
										'Page %1$d of %2$d',
										'stock-audit-for-woocommerce'
									),
									page,
									Math.ceil( total / PER_PAGE )
								) }
							</span>
							<Button
								variant="secondary"
								disabled={ page * PER_PAGE >= total }
								onClick={ () => setPage( page + 1 ) }
							>
								{ __( 'Next', 'stock-audit-for-woocommerce' ) }
							</Button>
						</div>
					) }
				</>
			) }

			{ history && (
				<Modal
					title={ sprintf(
						/* translators: %s: product */
						__(
							'Count history: %s',
							'stock-audit-for-woocommerce'
						),
						history.name
					) }
					size="large"
					onRequestClose={ () => setHistory( null ) }
				>
					{ history.rows === null ? (
						<Spinner />
					) : (
						<LinesTable lines={ history.rows } showStatus />
					) }
				</Modal>
			) }
		</div>
	);
}

/**
 * Lines table.
 *
 * @param {Object}   props
 * @param {Array}    props.lines      Lines.
 * @param {Function} props.onProduct  Open a product's history.
 * @param {boolean}  props.showStatus Show undone counts.
 */
function LinesTable( { lines, onProduct, showStatus = false } ) {
	return (
		<table className="widefat striped ext-sia-variance-lines">
			<thead>
				<tr>
					<th>{ __( 'Product', 'stock-audit-for-woocommerce' ) }</th>
					<th>{ __( 'Count', 'stock-audit-for-woocommerce' ) }</th>
					<th>
						{ __( 'Counted by', 'stock-audit-for-woocommerce' ) }
					</th>
					<th>{ __( 'Reason', 'stock-audit-for-woocommerce' ) }</th>
					<th className="num">
						{ __( 'Expected', 'stock-audit-for-woocommerce' ) }
					</th>
					<th className="num">
						{ __( 'Counted', 'stock-audit-for-woocommerce' ) }
					</th>
					<th className="num">
						{ __( 'Difference', 'stock-audit-for-woocommerce' ) }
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
				{ lines.length === 0 && (
					<tr>
						<td colSpan={ 9 } className="ext-sia-empty">
							{ __(
								'No counted lines match these filters. Lines appear here once a count is applied.',
								'stock-audit-for-woocommerce'
							) }
						</td>
					</tr>
				) }
				{ lines.map( ( line ) => (
					<tr key={ line.id }>
						<td>
							{ onProduct ? (
								<Button
									variant="link"
									onClick={ () => onProduct( line ) }
								>
									{ line.name }
								</Button>
							) : (
								line.name
							) }
							<div className="ext-sia-muted">
								{ [ line.sku, line.categories.join( ', ' ) ]
									.filter( Boolean )
									.join( ' · ' ) }
							</div>
						</td>
						<td>
							<a
								href={
									'admin.php?page=ext-sia-counts&count=' +
									line.count_id
								}
							>
								{ line.count_title }
							</a>
							<div className="ext-sia-muted">
								{ dateTime( line.applied_at ) }
								{ showStatus &&
									line.count_status === 'undone' &&
									' · ' +
										__(
											'Undone',
											'stock-audit-for-woocommerce'
										) }
							</div>
						</td>
						<td>
							{ line.counter }
							{ line.recounted && (
								<div className="ext-sia-muted">
									{ __(
										'Recount',
										'stock-audit-for-woocommerce'
									) }
								</div>
							) }
						</td>
						<td>{ line.reason }</td>
						<td className="num">{ qty( line.expected ) }</td>
						<td className="num">{ qty( line.counted ) }</td>
						<td className={ 'num ' + signClass( line.difference ) }>
							{ qty( line.difference, true ) }
						</td>
						<td className={ 'num ' + signClass( line.diff_cost ) }>
							{ money( line.diff_cost ) }
							{ line.cost_gap && line.difference !== 0 && (
								<span
									className="ext-sia-muted"
									title={ __(
										'No cost: valued at the selling price',
										'stock-audit-for-woocommerce'
									) }
								>
									{ ' *' }
								</span>
							) }
						</td>
						<td className="num">{ money( line.diff_retail ) }</td>
					</tr>
				) ) }
			</tbody>
		</table>
	);
}

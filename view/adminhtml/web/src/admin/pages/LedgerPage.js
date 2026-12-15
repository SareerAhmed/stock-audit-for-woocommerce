/**
 * Stock Ledger page (SPEC 7.1): filters in the URL, saved views, cursor
 * pages and corrections.
 */
import { Button, Notice, Spinner } from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { get } from '../api';
import { fromUrl, isFiltered, toUrl } from '../filters';
import { money, qty } from '../format';
import FilterBar from '../components/FilterBar';
import SavedViews from '../components/SavedViews';
import LedgerTable from '../components/LedgerTable';
import CorrectModal from '../components/CorrectModal';
import ExportButtons from '../components/ExportButtons';

const PAGE_SLUG = 'ext-sia-ledger';
const boot = window.EXT_SIA_admin || {};

export default function LedgerPage() {
	const [ filters, setFilters ] = useState( () =>
		fromUrl( window.location.search )
	);
	const [ draft, setDraft ] = useState( filters );
	const [ options, setOptions ] = useState( {} );
	const [ views, setViews ] = useState( [] );
	const [ lines, setLines ] = useState( [] );
	const [ cursor, setCursor ] = useState( null );
	const [ totals, setTotals ] = useState( null );
	const [ totalsKey, setTotalsKey ] = useState( 0 );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ notice, setNotice ] = useState( '' );
	const [ correcting, setCorrecting ] = useState( null );

	const canCorrect = !! ( boot.caps && boot.caps.ext_sia_adjust_stock );

	useEffect( () => {
		get( '/ledger/filter-options' )
			.then( setOptions )
			.catch( ( e ) => setError( e.message ) );
		get( '/saved-views' )
			.then( setViews )
			.catch( () => {} );
	}, [] );

	const load = useCallback(
		( next = '' ) => {
			setLoading( true );
			setError( '' );
			get( '/ledger', {
				...filters,
				cursor: next,
				per_page: 50,
			} )
				.then( ( data ) => {
					setLines( ( prev ) =>
						next ? [ ...prev, ...data.lines ] : data.lines
					);
					setCursor( data.next_cursor );
				} )
				.catch( ( e ) => setError( e.message ) )
				.finally( () => setLoading( false ) );
		},
		[ filters ]
	);

	useEffect( () => {
		toUrl( filters, PAGE_SLUG );
		load();
	}, [ filters, load ] );

	// Totals come separately so a wide filter never holds up the list.
	useEffect( () => {
		let current = true;
		setTotals( null );
		get( '/ledger/totals', filters )
			.then( ( data ) => current && setTotals( data ) )
			.catch( () => {} );
		return () => {
			current = false;
		};
	}, [ filters, totalsKey ] );

	const apply = ( next ) => {
		setDraft( next );
		setFilters( next );
	};

	const copyLink = () => {
		const url = toUrl( filters, PAGE_SLUG );
		if ( window.navigator.clipboard ) {
			window.navigator.clipboard
				.writeText( url )
				.then( () =>
					setNotice(
						__( 'Link copied.', 'stock-audit-for-woocommerce' )
					)
				);
		} else {
			setNotice( url );
		}
	};

	return (
		<div className="ext-sia-ledger-page">
			<p className="ext-sia-intro">
				{ __(
					'Every stock change, newest first. Lines cannot be edited or deleted; use Correct to add a linked correction.',
					'stock-audit-for-woocommerce'
				) }
			</p>
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( '' ) }>
					{ notice }
				</Notice>
			) }
			<FilterBar
				filters={ draft }
				options={ options }
				onChange={ setDraft }
				onApply={ () => setFilters( draft ) }
				onClear={ () => apply( {} ) }
			/>
			{ ( filters.shrinkage ||
				filters.no_user ||
				filters.no_location ||
				( filters.line && filters.line.length ) ) && (
				<ul className="ext-sia-chip-list">
					{ [
						[
							'shrinkage',
							__(
								'Shrinkage lines only',
								'stock-audit-for-woocommerce'
							),
						],
						[
							'no_user',
							__(
								'No user (system)',
								'stock-audit-for-woocommerce'
							),
						],
						[
							'no_location',
							__( 'No location', 'stock-audit-for-woocommerce' ),
						],
						[
							'line',
							sprintf(
								/* translators: %d: number of ledger lines */
								_n(
									'%d selected line',
									'%d selected lines',
									( filters.line || [] ).length,
									'stock-audit-for-woocommerce'
								),
								( filters.line || [] ).length
							),
						],
					]
						.filter( ( [ key ] ) => filters[ key ] )
						.map( ( [ key, label ] ) => (
							<li key={ key }>
								{ label }
								<Button
									variant="link"
									label={ __(
										'Remove this filter',
										'stock-audit-for-woocommerce'
									) }
									onClick={ () => {
										const next = { ...filters };
										delete next[ key ];
										apply( next );
									} }
								>
									×
								</Button>
							</li>
						) ) }
				</ul>
			) }
			<div className="ext-sia-toolbar">
				<SavedViews
					views={ views }
					filters={ filters }
					onApply={ apply }
					onChange={ setViews }
					onError={ setError }
					onCopy={ copyLink }
				/>
				{ totals && (
					<div className="ext-sia-totals">
						{ sprintf(
							/* translators: 1: number of lines, 2: net quantity change */
							_n(
								'%1$s line, net change %2$s',
								'%1$s lines, net change %2$s',
								totals.count,
								'stock-audit-for-woocommerce'
							),
							qty( totals.count ),
							qty( totals.qty_change, true )
						) }
						{ !! totals.count &&
							' · ' +
								sprintf(
									/* translators: 1: value at cost, 2: value at retail */
									__(
										'%1$s at cost, %2$s at retail',
										'stock-audit-for-woocommerce'
									),
									money( totals.value ),
									money( totals.retail )
								) }
					</div>
				) }
			</div>
			<ExportButtons
				report="ledger"
				filters={ filters }
				label={ __(
					'Export these lines:',
					'stock-audit-for-woocommerce'
				) }
			/>
			<ExportButtons
				report="price_history"
				filters={ {
					product: filters.product,
					category: filters.category,
					from: filters.from,
					to: filters.to,
				} }
				label={ __(
					'Price and cost history (same products and dates):',
					'stock-audit-for-woocommerce'
				) }
			/>
			{ ! loading && ! lines.length && ! error && (
				<p className="ext-sia-empty">
					{ isFiltered( filters )
						? __(
								'No stock changes match these filters.',
								'stock-audit-for-woocommerce'
						  )
						: __(
								'No stock changes recorded yet. They appear here as soon as stock changes.',
								'stock-audit-for-woocommerce'
						  ) }
				</p>
			) }
			{ lines.length > 0 && (
				<LedgerTable
					lines={ lines }
					canCorrect={ canCorrect }
					onCorrect={ setCorrecting }
					onFilter={ ( key, value ) =>
						apply( { ...filters, [ key ]: value } )
					}
				/>
			) }
			<div className="ext-sia-more">
				{ loading && <Spinner /> }
				{ ! loading && cursor && (
					<Button
						variant="secondary"
						onClick={ () => load( cursor ) }
					>
						{ __( 'Load more', 'stock-audit-for-woocommerce' ) }
					</Button>
				) }
			</div>
			{ correcting && (
				<CorrectModal
					line={ correcting }
					reasons={ options.reasons || [] }
					onClose={ () => setCorrecting( null ) }
					onDone={ ( line ) => {
						setCorrecting( null );
						setNotice(
							sprintf(
								/* translators: %d: new ledger line id */
								__(
									'Correction added as line #%d.',
									'stock-audit-for-woocommerce'
								),
								line.id
							)
						);
						load();
						setTotalsKey( ( key ) => key + 1 );
					} }
				/>
			) }
		</div>
	);
}

/**
 * One count: progress, lifecycle buttons, assignment, printing, entry of
 * paper results, and line-by-line review (accept with a reason, or send
 * back for recount), apply and undo.
 */
import {
	Button,
	CheckboxControl,
	Notice,
	SelectControl,
	Spinner,
	TextControl,
} from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { flatten, get, post } from '../api';
import { dateTime, qty } from '../format';
import {
	ask,
	countStatusLabel,
	kindLabel,
	lineStatusLabel,
	progressOf,
} from '../countLabels';

const boot = window.EXT_SIA_admin || {};

const COUNTING = [ 'open', 'counting', 'paused' ];
const REVIEW = [ 'in_review', 'awaiting_approval' ];
const RUNNING = [ 'applying', 'undoing', 'finishing' ];
const ENTRY = [ 'open', 'counting', 'in_review' ];
const PER_PAGE = 100;

/**
 * A short random id for a sheet entry (stored once even if sent twice).
 *
 * @return {string} Id.
 */
function uuid() {
	if ( window.crypto && window.crypto.randomUUID ) {
		return window.crypto.randomUUID();
	}
	return (
		'e' +
		Date.now().toString( 36 ) +
		Math.random().toString( 36 ).slice( 2 )
	);
}

/**
 * Text of a difference.
 *
 * @param {number|null} value Difference.
 * @return {string} Text.
 */
function difference( value ) {
	return value === null || value === undefined ? '—' : qty( value, true );
}

/**
 * @param {Object}   props
 * @param {number}   props.id     Count id.
 * @param {Function} props.onBack Back to the list.
 */
export default function CountDetail( { id, onBack } ) {
	const [ count, setCount ] = useState( null );
	const [ lines, setLines ] = useState( null );
	const [ total, setTotal ] = useState( 0 );
	const [ page, setPage ] = useState( 1 );
	const [ filter, setFilter ] = useState( '' );
	const [ selected, setSelected ] = useState( [] );
	const [ reasons, setReasons ] = useState( [] );
	const [ lineReasons, setLineReasons ] = useState( {} );
	const [ defaultReason, setDefaultReason ] = useState( 'count-correction' );
	const [ counters, setCounters ] = useState( [] );
	const [ assignTo, setAssignTo ] = useState( '0' );
	const [ assignSection, setAssignSection ] = useState( '' );
	const [ sheetSection, setSheetSection ] = useState( '' );
	const [ sheetAll, setSheetAll ] = useState( false );
	const [ labelLayout, setLabelLayout ] = useState( '' );
	const [ labelSkip, setLabelSkip ] = useState( '' );
	const [ scheduleAt, setScheduleAt ] = useState( '' );
	const [ entry, setEntry ] = useState( false );
	const [ entered, setEntered ] = useState( {} );
	const [ entryErrors, setEntryErrors ] = useState( {} );
	const [ busy, setBusy ] = useState( '' );
	const [ notice, setNotice ] = useState( null );
	const [ reload, setReload ] = useState( 0 );

	const refresh = () => setReload( ( n ) => n + 1 );

	useEffect( () => {
		get( '/reasons' )
			.then( ( rows ) =>
				setReasons( rows.filter( ( r ) => r.status === 'active' ) )
			)
			.catch( () => setReasons( [] ) );
		get( '/counts/counters' )
			.then( setCounters )
			.catch( () => setCounters( [] ) );
	}, [] );

	useEffect( () => {
		get( '/counts/' + id )
			.then( setCount )
			.catch( ( e ) =>
				setNotice( { status: 'error', text: e.message } )
			);
	}, [ id, reload ] );

	const loadLines = useCallback( () => {
		apiFetch( {
			path: addQueryArgs(
				'/ext-sia/v1/counts/' + id + '/lines',
				flatten( { status: filter, page, per_page: PER_PAGE } )
			),
			parse: false,
		} )
			.then( ( response ) => {
				setTotal(
					parseInt( response.headers.get( 'X-WP-Total' ), 10 ) || 0
				);
				return response.json();
			} )
			.then( setLines )
			.catch( () => setLines( [] ) );
	}, [ id, filter, page ] );

	useEffect( () => {
		loadLines();
	}, [ loadLines, reload ] );

	// Background apply/undo: check again until it is done.
	useEffect( () => {
		if ( ! count || ! RUNNING.includes( count.status ) ) {
			return undefined;
		}
		const timer = window.setTimeout( refresh, 3000 );
		return () => window.clearTimeout( timer );
	}, [ count ] );

	const act = ( action, data = {}, done = '' ) => {
		setBusy( action );
		setNotice( null );
		return post( '/counts/' + id + '/' + action, data )
			.then( ( result ) => {
				setSelected( [] );
				if ( done ) {
					setNotice( { status: 'success', text: done, result } );
				}
				refresh();
				return result;
			} )
			.catch( ( e ) => setNotice( { status: 'error', text: e.message } ) )
			.finally( () => setBusy( '' ) );
	};

	const approve = ( accept, apply = false ) => {
		const reasonsFor = {};
		Object.keys( lineReasons ).forEach( ( line ) => {
			if ( accept === 'all' || accept.includes( Number( line ) ) ) {
				reasonsFor[ line ] = lineReasons[ line ];
			}
		} );
		return act(
			'approve',
			{ accept, reasons: reasonsFor, reason: defaultReason, apply },
			apply
				? __(
						'Approved and applied. Stock now includes the counted differences.',
						'stock-audit-for-woocommerce'
				  )
				: __( 'Lines approved.', 'stock-audit-for-woocommerce' )
		);
	};

	const saveEntry = () => {
		const scans = Object.keys( entered )
			.filter( ( line ) => entered[ line ] !== '' )
			.map( ( line ) => ( {
				line_id: Number( line ),
				qty: Number( entered[ line ] ),
				mode: 'set',
				client_uuid: uuid(),
			} ) );
		if ( ! scans.length ) {
			return;
		}
		setBusy( 'entry' );
		post( '/counts/' + id + '/scans', { scans } )
			.then( ( answer ) => {
				const errors = {};
				const kept = {};
				answer.results.forEach( ( result, index ) => {
					if ( ! result.ok ) {
						errors[ scans[ index ].line_id ] = result.message;
						kept[ scans[ index ].line_id ] =
							entered[ scans[ index ].line_id ];
					}
				} );
				setEntryErrors( errors );
				setEntered( kept );
				setNotice( {
					status: Object.keys( errors ).length
						? 'warning'
						: 'success',
					text: sprintf(
						/* translators: 1: saved lines, 2: lines with a problem */
						__(
							'%1$d saved, %2$d with a problem (shown in the list).',
							'stock-audit-for-woocommerce'
						),
						scans.length - Object.keys( errors ).length,
						Object.keys( errors ).length
					),
				} );
				refresh();
			} )
			.catch( ( e ) => setNotice( { status: 'error', text: e.message } ) )
			.finally( () => setBusy( '' ) );
	};

	if ( ! count ) {
		return notice ? (
			<Notice status="error" isDismissible={ false }>
				{ notice.text }
			</Notice>
		) : (
			<Spinner />
		);
	}

	const progress = progressOf( count );
	const reviewing = REVIEW.includes( count.status );
	const selectable = ( line ) =>
		reviewing && [ 'counted', 'recounted' ].includes( line.status );
	const editable = ( line ) =>
		count.status === 'in_review'
			? line.status === 'recount'
			: [ 'pending', 'counted' ].includes( line.status );
	const counterName = ( userId ) => {
		const found = counters.find( ( c ) => c.id === userId );
		return found ? found.name : '';
	};
	const sheetUrl = addQueryArgs(
		count.sheet_url,
		flatten( { section: sheetSection, all: sheetAll ? 1 : '' } )
	);
	const labelsUrl = addQueryArgs(
		count.labels_url,
		flatten( {
			section: sheetSection,
			layout: labelLayout,
			skip:
				parseInt( labelSkip, 10 ) > 0 ? parseInt( labelSkip, 10 ) : '',
		} )
	);
	const labelLayouts = Object.entries( boot.labels || {} ).map(
		( [ value, label ] ) => ( { value, label } )
	);

	return (
		<div className="ext-sia-count-detail">
			<p>
				<Button variant="link" onClick={ onBack }>
					{ __( '← All counts', 'stock-audit-for-woocommerce' ) }
				</Button>
			</p>
			<div className="ext-sia-count-head">
				<h2>
					{ count.title }{ ' ' }
					<span className="ext-sia-muted">#{ count.id }</span>
				</h2>
				<span
					className={ 'ext-sia-badge ext-sia-badge--' + count.status }
				>
					{ countStatusLabel( count.status ) }
				</span>
			</div>
			<p className="ext-sia-muted">
				{ kindLabel( count.kind ) }
				{ count.blind &&
					' · ' + __( 'Blind', 'stock-audit-for-woocommerce' ) }
				{ ' · ' +
					sprintf(
						/* translators: 1: person, 2: date */
						__(
							'Created by %1$s, %2$s',
							'stock-audit-for-woocommerce'
						),
						count.created_by,
						dateTime( count.created_at )
					) }
				{ count.status === 'draft' &&
					count.scheduled_for &&
					' · ' +
						sprintf(
							/* translators: %s: date */
							__( 'Opens %s', 'stock-audit-for-woocommerce' ),
							dateTime( count.scheduled_for )
						) }
				{ count.applied_at &&
					' · ' +
						sprintf(
							/* translators: %s: date */
							__( 'Applied %s', 'stock-audit-for-woocommerce' ),
							dateTime( count.applied_at )
						) }
			</p>
			{ count.note && (
				<p className="ext-sia-count-note">{ count.note }</p>
			) }
			<div
				className="ext-sia-progress"
				role="progressbar"
				aria-valuemin={ 0 }
				aria-valuemax={ progress.total }
				aria-valuenow={ progress.done }
			>
				<span
					style={ {
						width:
							( progress.total
								? Math.round(
										( progress.done / progress.total ) * 100
								  )
								: 0 ) + '%',
					} }
				/>
			</div>
			<p className="ext-sia-muted">
				{ sprintf(
					/* translators: 1: counted lines, 2: all lines */
					__(
						'%1$d of %2$d lines counted',
						'stock-audit-for-woocommerce'
					),
					progress.done,
					progress.total
				) }
				{ Object.keys( count.progress ).map(
					( status ) =>
						' · ' +
						lineStatusLabel( status ) +
						': ' +
						count.progress[ status ]
				) }
			</p>

			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.text }
					{ notice.result &&
						notice.result.skipped &&
						notice.result.skipped.length > 0 && (
							<ul>
								{ notice.result.skipped.map( ( s ) => (
									<li key={ s.product_id }>
										#{ s.product_id }: { s.message }
									</li>
								) ) }
							</ul>
						) }
				</Notice>
			) }

			<div className="ext-sia-count-actions">
				{ count.status === 'draft' && (
					<>
						<Button
							variant="primary"
							isBusy={ busy === 'open' }
							onClick={ () =>
								act(
									'open',
									{},
									__(
										'Open for counting. Assigned staff were emailed.',
										'stock-audit-for-woocommerce'
									)
								)
							}
						>
							{ __( 'Open now', 'stock-audit-for-woocommerce' ) }
						</Button>
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							type="datetime-local"
							label={ __(
								'Open on (store time)',
								'stock-audit-for-woocommerce'
							) }
							value={ scheduleAt }
							onChange={ setScheduleAt }
						/>
						<Button
							variant="secondary"
							disabled={ ! scheduleAt }
							isBusy={ busy === 'schedule' }
							onClick={ () =>
								act(
									'schedule',
									{ scheduled_for: scheduleAt },
									__(
										'Scheduled.',
										'stock-audit-for-woocommerce'
									)
								)
							}
						>
							{ __( 'Schedule', 'stock-audit-for-woocommerce' ) }
						</Button>
					</>
				) }
				{ ( count.status === 'open' ||
					count.status === 'counting' ) && (
					<Button
						variant="secondary"
						isBusy={ busy === 'pause' }
						onClick={ () => act( 'pause' ) }
					>
						{ __( 'Pause', 'stock-audit-for-woocommerce' ) }
					</Button>
				) }
				{ count.status === 'paused' && (
					<Button
						variant="secondary"
						isBusy={ busy === 'resume' }
						onClick={ () => act( 'resume' ) }
					>
						{ __( 'Resume', 'stock-audit-for-woocommerce' ) }
					</Button>
				) }
				{ COUNTING.includes( count.status ) && (
					<Button
						variant="primary"
						isBusy={ busy === 'finish' }
						onClick={ () => {
							if (
								ask(
									__(
										'Finish counting? Lines nobody counted are left out, and lines that differ too much are sent for recount.',
										'stock-audit-for-woocommerce'
									)
								)
							) {
								act( 'finish' );
							}
						} }
					>
						{ __(
							'Finish counting',
							'stock-audit-for-woocommerce'
						) }
					</Button>
				) }
				{ count.status === 'approved' && (
					<Button
						variant="primary"
						isBusy={ busy === 'apply' }
						onClick={ () =>
							act(
								'apply',
								{},
								__( 'Applied.', 'stock-audit-for-woocommerce' )
							)
						}
					>
						{ __(
							'Apply to stock',
							'stock-audit-for-woocommerce'
						) }
					</Button>
				) }
				{ count.status === 'applied' && (
					<Button
						variant="secondary"
						isDestructive
						isBusy={ busy === 'undo' }
						onClick={ () => {
							if (
								ask(
									__(
										'Undo this count? Each product gets back the change this count made. Sales and receipts since then stay.',
										'stock-audit-for-woocommerce'
									)
								)
							) {
								act(
									'undo',
									{},
									__(
										'Count undone.',
										'stock-audit-for-woocommerce'
									)
								);
							}
						} }
					>
						{ __( 'Undo count', 'stock-audit-for-woocommerce' ) }
					</Button>
				) }
				{ ! [
					'applying',
					'applied',
					'undoing',
					'undone',
					'cancelled',
				].includes( count.status ) && (
					<Button
						variant="tertiary"
						isDestructive
						isBusy={ busy === 'cancel' }
						onClick={ () => {
							if (
								ask(
									__(
										'Cancel this count? No stock changes.',
										'stock-audit-for-woocommerce'
									)
								)
							) {
								act( 'cancel' );
							}
						} }
					>
						{ __( 'Cancel count', 'stock-audit-for-woocommerce' ) }
					</Button>
				) }
				{ [ 'applied', 'undone' ].includes( count.status ) && (
					<a
						href={
							'admin.php?page=ext-sia-reports&tab=variance&count=' +
							count.id
						}
					>
						{ __(
							'Variance report',
							'stock-audit-for-woocommerce'
						) }
					</a>
				) }
				{ count.ledger_url && (
					<a href={ count.ledger_url }>
						{ __(
							'See in the stock ledger',
							'stock-audit-for-woocommerce'
						) }
					</a>
				) }
			</div>

			{ ! [ 'applied', 'undone', 'cancelled' ].includes(
				count.status
			) && (
				<div className="ext-sia-count-tools">
					<div className="ext-sia-panel-box">
						<h3>
							{ __(
								'Count on a phone or on paper',
								'stock-audit-for-woocommerce'
							) }
						</h3>
						<p>
							<a
								className="button"
								href={ count.screen_url }
								target="_blank"
								rel="noreferrer"
							>
								{ __(
									'Open the count screen',
									'stock-audit-for-woocommerce'
								) }
							</a>
						</p>
						<div className="ext-sia-inline-fields">
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Section',
									'stock-audit-for-woocommerce'
								) }
								value={ sheetSection }
								options={ [
									{
										value: '',
										label: __(
											'All sections',
											'stock-audit-for-woocommerce'
										),
									},
									...count.sections.map( ( s ) => ( {
										value: s,
										label: s,
									} ) ),
								] }
								onChange={ setSheetSection }
							/>
							<CheckboxControl
								__nextHasNoMarginBottom
								label={ __(
									'Include lines already counted',
									'stock-audit-for-woocommerce'
								) }
								checked={ sheetAll }
								onChange={ setSheetAll }
							/>
							<a
								className="button"
								href={ sheetUrl }
								target="_blank"
								rel="noreferrer"
							>
								{ __(
									'Print count sheet (PDF)',
									'stock-audit-for-woocommerce'
								) }
							</a>
						</div>
						{ count.labels_url && (
							<div className="ext-sia-inline-fields">
								{ labelLayouts.length > 0 && (
									<SelectControl
										__next40pxDefaultSize
										__nextHasNoMarginBottom
										label={ __(
											'Label sheet',
											'stock-audit-for-woocommerce'
										) }
										value={
											labelLayout ||
											labelLayouts[ 0 ].value
										}
										options={ labelLayouts }
										onChange={ setLabelLayout }
									/>
								) }
								<TextControl
									__next40pxDefaultSize
									__nextHasNoMarginBottom
									type="number"
									min={ 0 }
									label={ __(
										'Labels already used on the sheet',
										'stock-audit-for-woocommerce'
									) }
									value={ labelSkip }
									onChange={ setLabelSkip }
								/>
								<a
									className="button"
									href={ labelsUrl }
									target="_blank"
									rel="noreferrer"
								>
									{ __(
										'Print barcode labels (PDF)',
										'stock-audit-for-woocommerce'
									) }
								</a>
							</div>
						) }
						{ ENTRY.includes( count.status ) && (
							<p>
								<Button
									variant="secondary"
									onClick={ () => setEntry( ! entry ) }
								>
									{ entry
										? __(
												'Stop entering results',
												'stock-audit-for-woocommerce'
										  )
										: __(
												'Enter sheet results',
												'stock-audit-for-woocommerce'
										  ) }
								</Button>
							</p>
						) }
					</div>
					<div className="ext-sia-panel-box">
						<h3>
							{ __(
								'Assign staff',
								'stock-audit-for-woocommerce'
							) }
						</h3>
						<div className="ext-sia-inline-fields">
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Counter',
									'stock-audit-for-woocommerce'
								) }
								value={ assignTo }
								options={ [
									{
										value: '0',
										label: __(
											'Nobody (anyone can count)',
											'stock-audit-for-woocommerce'
										),
									},
									...counters.map( ( c ) => ( {
										value: String( c.id ),
										label: c.name,
									} ) ),
								] }
								onChange={ setAssignTo }
							/>
							<SelectControl
								__next40pxDefaultSize
								__nextHasNoMarginBottom
								label={ __(
									'Lines',
									'stock-audit-for-woocommerce'
								) }
								value={ assignSection }
								options={ [
									{
										value: '',
										label: selected.length
											? __(
													'Selected lines',
													'stock-audit-for-woocommerce'
											  )
											: __(
													'Every line',
													'stock-audit-for-woocommerce'
											  ),
									},
									...count.sections.map( ( s ) => ( {
										value: s,
										label: sprintf(
											/* translators: %s: section */
											__(
												'Section: %s',
												'stock-audit-for-woocommerce'
											),
											s
										),
									} ) ),
								] }
								onChange={ setAssignSection }
							/>
							<Button
								variant="secondary"
								isBusy={ busy === 'assign' }
								onClick={ () =>
									act(
										'assign',
										{
											user_id:
												parseInt( assignTo, 10 ) || 0,
											section: assignSection,
											line_ids: assignSection
												? []
												: selected,
										},
										__(
											'Assigned.',
											'stock-audit-for-woocommerce'
										)
									)
								}
							>
								{ __(
									'Assign',
									'stock-audit-for-woocommerce'
								) }
							</Button>
						</div>
					</div>
				</div>
			) }

			{ reviewing && (
				<div className="ext-sia-panel-box ext-sia-review-bar">
					<SelectControl
						__next40pxDefaultSize
						__nextHasNoMarginBottom
						label={ __(
							'Reason for differences',
							'stock-audit-for-woocommerce'
						) }
						value={ defaultReason }
						options={ reasons.map( ( r ) => ( {
							value: r.slug,
							label: r.label,
						} ) ) }
						onChange={ setDefaultReason }
					/>
					<Button
						variant="secondary"
						disabled={ ! selected.length }
						isBusy={ busy === 'approve' }
						onClick={ () => approve( selected ) }
					>
						{ sprintf(
							/* translators: %d: number of lines */
							__(
								'Accept selected (%d)',
								'stock-audit-for-woocommerce'
							),
							selected.length
						) }
					</Button>
					<Button
						variant="secondary"
						disabled={ ! selected.length }
						onClick={ () =>
							act(
								'approve',
								{ accept: [], send_back: selected },
								__(
									'Sent back for recount.',
									'stock-audit-for-woocommerce'
								)
							)
						}
					>
						{ __(
							'Send selected back for recount',
							'stock-audit-for-woocommerce'
						) }
					</Button>
					<Button
						variant="primary"
						isBusy={ busy === 'approve' }
						onClick={ () => approve( 'all', true ) }
					>
						{ __(
							'Accept all and apply',
							'stock-audit-for-woocommerce'
						) }
					</Button>
				</div>
			) }

			<div className="ext-sia-toolbar">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Lines', 'stock-audit-for-woocommerce' ) }
					value={ filter }
					options={ [
						{
							value: '',
							label: __(
								'All lines',
								'stock-audit-for-woocommerce'
							),
						},
						...[
							'pending',
							'counted',
							'recount',
							'recounted',
							'accepted',
							'not_counted',
						].map( ( s ) => ( {
							value: s,
							label: lineStatusLabel( s ),
						} ) ),
					] }
					onChange={ ( value ) => {
						setFilter( value );
						setPage( 1 );
					} }
				/>
				{ entry && (
					<Button
						variant="primary"
						isBusy={ busy === 'entry' }
						onClick={ saveEntry }
					>
						{ __(
							'Save entered quantities',
							'stock-audit-for-woocommerce'
						) }
					</Button>
				) }
			</div>

			{ lines === null && <Spinner /> }
			{ lines && (
				<table className="widefat striped ext-sia-count-lines">
					<thead>
						<tr>
							{ reviewing && (
								<th className="check-column">
									<CheckboxControl
										__nextHasNoMarginBottom
										label={ __(
											'Select all',
											'stock-audit-for-woocommerce'
										) }
										hideLabelFromVision
										checked={
											lines.some( selectable ) &&
											lines
												.filter( selectable )
												.every( ( l ) =>
													selected.includes( l.id )
												)
										}
										onChange={ ( on ) =>
											setSelected(
												on
													? lines
															.filter(
																selectable
															)
															.map(
																( l ) => l.id
															)
													: []
											)
										}
									/>
								</th>
							) }
							<th>
								{ __( 'Line', 'stock-audit-for-woocommerce' ) }
							</th>
							<th>
								{ __(
									'Product',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th>
								{ __(
									'Section',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th>
								{ __(
									'Expected',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th>
								{ __(
									'Counted',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th>
								{ __(
									'Difference',
									'stock-audit-for-woocommerce'
								) }
							</th>
							<th>
								{ __(
									'Status',
									'stock-audit-for-woocommerce'
								) }
							</th>
							{ reviewing && (
								<th>
									{ __(
										'Reason',
										'stock-audit-for-woocommerce'
									) }
								</th>
							) }
						</tr>
					</thead>
					<tbody>
						{ lines.length === 0 && (
							<tr>
								<td colSpan={ 9 } className="ext-sia-empty">
									{ __(
										'No lines.',
										'stock-audit-for-woocommerce'
									) }
								</td>
							</tr>
						) }
						{ lines.map( ( line ) => {
							const recount = line.recount_qty !== null;
							return (
								<tr key={ line.id }>
									{ reviewing && (
										<td className="check-column">
											{ selectable( line ) && (
												<CheckboxControl
													__nextHasNoMarginBottom
													label={ line.name }
													hideLabelFromVision
													checked={ selected.includes(
														line.id
													) }
													onChange={ ( on ) =>
														setSelected(
															on
																? [
																		...selected,
																		line.id,
																  ]
																: selected.filter(
																		( x ) =>
																			x !==
																			line.id
																  )
														)
													}
												/>
											) }
										</td>
									) }
									<td>{ line.id }</td>
									<td>
										{ line.name }
										{ line.sku && (
											<div className="ext-sia-muted">
												{ line.sku }
											</div>
										) }
									</td>
									<td>
										{ line.section }
										{ line.assigned_to && (
											<div className="ext-sia-muted">
												{ counterName(
													line.assigned_to
												) }
											</div>
										) }
									</td>
									<td>
										{ line.expected_at_count === null
											? '—'
											: qty(
													recount
														? line.recount_expected
														: line.expected_at_count
											  ) }
									</td>
									<td>
										{ entry && editable( line ) ? (
											<>
												<TextControl
													__nextHasNoMarginBottom
													type="number"
													min="0"
													step="any"
													className="ext-sia-entry-input"
													label={ sprintf(
														/* translators: %s: product */
														__(
															'Counted quantity of %s',
															'stock-audit-for-woocommerce'
														),
														line.name
													) }
													hideLabelFromVision
													value={
														entered[ line.id ] ?? ''
													}
													onChange={ ( value ) =>
														setEntered( {
															...entered,
															[ line.id ]: value,
														} )
													}
												/>
												{ entryErrors[ line.id ] && (
													<div className="ext-sia-field-error">
														{
															entryErrors[
																line.id
															]
														}
													</div>
												) }
											</>
										) : (
											<>
												{ line.final_qty === null
													? '—'
													: qty( line.final_qty ) }
												{ recount && (
													<div className="ext-sia-muted">
														{ sprintf(
															/* translators: 1: first count, 2: person */
															__(
																'First count %1$s; recount by %2$s',
																'stock-audit-for-woocommerce'
															),
															qty(
																line.counted_qty
															),
															line.recount_by
														) }
													</div>
												) }
												{ ! recount &&
													line.counted_by && (
														<div className="ext-sia-muted">
															{ line.counted_by }
														</div>
													) }
											</>
										) }
									</td>
									<td
										className={
											line.difference
												? 'ext-sia-diff ext-sia-diff--' +
												  ( line.difference < 0
														? 'down'
														: 'up' )
												: 'ext-sia-diff'
										}
									>
										{ difference( line.difference ) }
									</td>
									<td>
										{ lineStatusLabel( line.status ) }
										{ line.reason && (
											<div className="ext-sia-muted">
												{ line.reason }
											</div>
										) }
									</td>
									{ reviewing && (
										<td>
											{ selectable( line ) &&
												line.difference !== 0 && (
													<SelectControl
														__next40pxDefaultSize
														__nextHasNoMarginBottom
														label={ __(
															'Reason',
															'stock-audit-for-woocommerce'
														) }
														hideLabelFromVision
														value={
															lineReasons[
																line.id
															] || ''
														}
														options={ [
															{
																value: '',
																label: __(
																	'Same as above',
																	'stock-audit-for-woocommerce'
																),
															},
															...reasons.map(
																( r ) => ( {
																	value: r.slug,
																	label: r.label,
																} )
															),
														] }
														onChange={ ( value ) =>
															setLineReasons( {
																...lineReasons,
																[ line.id ]:
																	value,
															} )
														}
													/>
												) }
										</td>
									) }
								</tr>
							);
						} ) }
					</tbody>
				</table>
			) }
			{ total > PER_PAGE && (
				<div className="ext-sia-pager">
					<Button
						variant="secondary"
						disabled={ page <= 1 }
						onClick={ () => setPage( page - 1 ) }
					>
						{ __( 'Previous', 'stock-audit-for-woocommerce' ) }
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
		</div>
	);
}

/**
 * Adjustments and goods received, newest first, with approve / reject /
 * undo. Running adjustments refresh until they finish.
 */
import { Button, Notice, SelectControl, Spinner } from '@wordpress/components';
import { useCallback, useEffect, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { get, post } from '../api';
import { dateTime, money, qty } from '../format';

const boot = window.EXT_SIA_admin || {};

/**
 * Status label.
 *
 * @param {string} status Status.
 * @return {string} Label.
 */
export function statusLabel( status ) {
	const labels = {
		pending: __( 'Pending approval', 'stock-audit-for-woocommerce' ),
		approved: __( 'Approved', 'stock-audit-for-woocommerce' ),
		applying: __( 'Applying…', 'stock-audit-for-woocommerce' ),
		applied: __( 'Applied', 'stock-audit-for-woocommerce' ),
		rejected: __( 'Rejected', 'stock-audit-for-woocommerce' ),
		undoing: __( 'Undoing…', 'stock-audit-for-woocommerce' ),
		undone: __( 'Undone', 'stock-audit-for-woocommerce' ),
	};
	return labels[ status ] || status;
}

/**
 * Line result label.
 *
 * @param {string} result Result.
 * @return {string} Label.
 */
function resultLabel( result ) {
	const labels = {
		applied: __( 'Applied', 'stock-audit-for-woocommerce' ),
		unchanged: __( 'No change needed', 'stock-audit-for-woocommerce' ),
		skipped: __(
			'Skipped: product gone or stock not tracked',
			'stock-audit-for-woocommerce'
		),
		undone: __( 'Undone', 'stock-audit-for-woocommerce' ),
		undo_skipped: __(
			'Not undone: product gone or stock not tracked',
			'stock-audit-for-woocommerce'
		),
	};
	return labels[ result ] || '';
}

/**
 * @param {Object} props
 * @param {string} props.initialStatus Status filter to start with.
 * @param {number} props.refreshKey    Changes when a new adjustment was saved.
 */
export default function AdjustmentList( { initialStatus, refreshKey } ) {
	const [ status, setStatus ] = useState( initialStatus || '' );
	const [ items, setItems ] = useState( [] );
	const [ total, setTotal ] = useState( 0 );
	const [ page, setPage ] = useState( 1 );
	const [ open, setOpen ] = useState( {} );
	const [ loading, setLoading ] = useState( true );
	const [ busy, setBusy ] = useState( 0 );
	const [ error, setError ] = useState( '' );
	const [ notice, setNotice ] = useState( '' );

	const caps = boot.caps || {};
	const canApprove = !! caps.ext_sia_approve;
	const canUndo = canApprove && !! caps.ext_sia_adjust_stock;

	const load = useCallback( () => {
		setLoading( true );
		apiFetch( {
			path: addQueryArgs( '/ext-sia/v1/adjustments', {
				status,
				page,
				per_page: 20,
			} ),
			parse: false,
		} )
			.then( ( response ) => {
				setTotal( Number( response.headers.get( 'X-WP-Total' ) ) || 0 );
				return response.json();
			} )
			.then( setItems )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setLoading( false ) );
	}, [ status, page ] );

	useEffect( load, [ load, refreshKey ] );

	// Background batches: refresh while something is still running.
	const running = items.some( ( item ) =>
		[ 'applying', 'undoing' ].includes( item.status )
	);
	useEffect( () => {
		if ( ! running ) {
			return;
		}
		const timer = window.setTimeout( load, 5000 );
		return () => window.clearTimeout( timer );
	}, [ running, items, load ] );

	const toggle = ( item ) => {
		if ( open[ item.id ] ) {
			setOpen( { ...open, [ item.id ]: null } );
			return;
		}
		get( '/adjustments/' + item.id )
			.then( ( full ) => setOpen( { ...open, [ item.id ]: full } ) )
			.catch( ( e ) => setError( e.message ) );
	};

	const act = ( item, action, confirmText, data = {} ) => {
		// eslint-disable-next-line no-alert -- Confirms irreversible actions (approve, undo) with a native dialog that works with the keyboard and screen readers.
		if ( confirmText && ! window.confirm( confirmText ) ) {
			return;
		}
		setBusy( item.id );
		setError( '' );
		post( '/adjustments/' + item.id + '/' + action, data )
			.then( ( updated ) => {
				setNotice(
					sprintf(
						/* translators: 1: adjustment id, 2: new status */
						__(
							'Adjustment #%1$d: %2$s.',
							'stock-audit-for-woocommerce'
						),
						updated.id,
						statusLabel( updated.status )
					)
				);
				if ( open[ item.id ] ) {
					setOpen( { ...open, [ item.id ]: updated } );
				}
				load();
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( 0 ) );
	};

	const pages = Math.max( 1, Math.ceil( total / 20 ) );

	return (
		<div>
			<div className="ext-sia-toolbar">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Show', 'stock-audit-for-woocommerce' ) }
					labelPosition="side"
					value={ status }
					options={ [
						{
							value: '',
							label: __( 'All', 'stock-audit-for-woocommerce' ),
						},
						{
							value: 'pending',
							label: statusLabel( 'pending' ),
						},
						{
							value: 'applying,applied',
							label: statusLabel( 'applied' ),
						},
						{
							value: 'undoing,undone',
							label: statusLabel( 'undone' ),
						},
						{
							value: 'rejected',
							label: statusLabel( 'rejected' ),
						},
					] }
					onChange={ ( value ) => {
						setStatus( value );
						setPage( 1 );
					} }
				/>
				{ loading && <Spinner /> }
			</div>
			{ notice && (
				<Notice status="success" onRemove={ () => setNotice( '' ) }>
					{ notice }
				</Notice>
			) }
			{ error && (
				<Notice status="error" onRemove={ () => setError( '' ) }>
					{ error }
				</Notice>
			) }
			<table className="wp-list-table widefat fixed striped ext-sia-adjustments">
				<thead>
					<tr>
						<th scope="col" className="ext-sia-col-id">
							#
						</th>
						<th scope="col">
							{ __( 'Date', 'stock-audit-for-woocommerce' ) }
						</th>
						<th scope="col">
							{ __( 'What', 'stock-audit-for-woocommerce' ) }
						</th>
						<th scope="col" className="ext-sia-num">
							{ __( 'Products', 'stock-audit-for-woocommerce' ) }
						</th>
						<th scope="col" className="ext-sia-num">
							{ __( 'Units', 'stock-audit-for-woocommerce' ) }
						</th>
						<th scope="col" className="ext-sia-num">
							{ __(
								'Value at cost',
								'stock-audit-for-woocommerce'
							) }
						</th>
						<th scope="col">
							{ __( 'By', 'stock-audit-for-woocommerce' ) }
						</th>
						<th scope="col">
							{ __( 'Status', 'stock-audit-for-woocommerce' ) }
						</th>
						<th scope="col" className="ext-sia-col-actions">
							{ __( 'Actions', 'stock-audit-for-woocommerce' ) }
						</th>
					</tr>
				</thead>
				<tbody>
					{ ! loading && ! items.length && (
						<tr>
							<td colSpan="9" className="ext-sia-empty">
								{ __(
									'Nothing here yet.',
									'stock-audit-for-woocommerce'
								) }
							</td>
						</tr>
					) }
					{ items.map( ( item ) => [
						<tr key={ item.id }>
							<td className="ext-sia-col-id">{ item.id }</td>
							<td>{ dateTime( item.created_at ) }</td>
							<td>
								<strong>
									{ item.kind === 'receipt'
										? __(
												'Goods received',
												'stock-audit-for-woocommerce'
										  )
										: __(
												'Adjustment',
												'stock-audit-for-woocommerce'
										  ) }
								</strong>
								{ item.reason && <> · { item.reason }</> }
								{ item.supplier && (
									<div>{ item.supplier }</div>
								) }
								{ item.reference && (
									<div className="ext-sia-muted">
										{ item.reference }
									</div>
								) }
								{ item.note && (
									<div className="ext-sia-muted">
										{ item.note }
									</div>
								) }
							</td>
							<td className="ext-sia-num">
								{ qty( item.line_count ) }
							</td>
							<td className="ext-sia-num">
								{ qty( item.qty_total ) }
							</td>
							<td className="ext-sia-num">
								{ money( item.value_total ) }
							</td>
							<td>
								{ item.created_by }
								{ item.approved_by &&
									item.approved_by !== item.created_by && (
										<div className="ext-sia-muted">
											{ sprintf(
												/* translators: %s: user name */
												__(
													'Approved by %s',
													'stock-audit-for-woocommerce'
												),
												item.approved_by
											) }
										</div>
									) }
							</td>
							<td>
								<span
									className={
										'ext-sia-badge ext-sia-badge--' +
										item.status
									}
								>
									{ statusLabel( item.status ) }
								</span>
							</td>
							<td className="ext-sia-col-actions">
								<Button
									variant="link"
									onClick={ () => toggle( item ) }
									aria-expanded={ !! open[ item.id ] }
								>
									{ open[ item.id ]
										? __(
												'Hide lines',
												'stock-audit-for-woocommerce'
										  )
										: __(
												'Lines',
												'stock-audit-for-woocommerce'
										  ) }
								</Button>
								{ item.ledger_url && (
									<Button
										variant="link"
										href={ item.ledger_url }
									>
										{ __(
											'Ledger',
											'stock-audit-for-woocommerce'
										) }
									</Button>
								) }
								{ item.labels_url && (
									<Button
										variant="link"
										href={ item.labels_url }
										target="_blank"
										rel="noreferrer"
									>
										{ __(
											'Labels',
											'stock-audit-for-woocommerce'
										) }
									</Button>
								) }
								{ canApprove && item.status === 'pending' && (
									<>
										<Button
											variant="primary"
											size="small"
											disabled={ busy === item.id }
											onClick={ () =>
												act( item, 'approve' )
											}
										>
											{ __(
												'Approve',
												'stock-audit-for-woocommerce'
											) }
										</Button>
										<Button
											variant="secondary"
											size="small"
											isDestructive
											disabled={ busy === item.id }
											onClick={ () =>
												act(
													item,
													'reject',
													__(
														'Reject this adjustment? No stock will change.',
														'stock-audit-for-woocommerce'
													)
												)
											}
										>
											{ __(
												'Reject',
												'stock-audit-for-woocommerce'
											) }
										</Button>
									</>
								) }
								{ canUndo && item.status === 'applied' && (
									<Button
										variant="secondary"
										size="small"
										disabled={ busy === item.id }
										onClick={ () =>
											act(
												item,
												'undo',
												__(
													'Undo this adjustment? Each product gets back the change this adjustment made; sales and receipts since then stay counted.',
													'stock-audit-for-woocommerce'
												)
											)
										}
									>
										{ __(
											'Undo',
											'stock-audit-for-woocommerce'
										) }
									</Button>
								) }
							</td>
						</tr>,
						open[ item.id ] && (
							<tr
								key={ item.id + '-lines' }
								className="ext-sia-adjustment-lines"
							>
								<td colSpan="9">
									<table className="widefat">
										<thead>
											<tr>
												<th scope="col">
													{ __(
														'Product',
														'stock-audit-for-woocommerce'
													) }
												</th>
												<th scope="col">
													{ __(
														'Asked',
														'stock-audit-for-woocommerce'
													) }
												</th>
												<th
													scope="col"
													className="ext-sia-num"
												>
													{ __(
														'Stock',
														'stock-audit-for-woocommerce'
													) }
												</th>
												<th scope="col">
													{ __(
														'Result',
														'stock-audit-for-woocommerce'
													) }
												</th>
											</tr>
										</thead>
										<tbody>
											{ open[ item.id ].lines.map(
												( line ) => (
													<tr key={ line.id }>
														<td>{ line.name }</td>
														<td>
															{ {
																add: '+',
																remove: '−',
																set: '= ',
															}[ line.mode ] +
																qty(
																	line.qty
																) }
														</td>
														<td className="ext-sia-num">
															{ stockText(
																line
															) }
														</td>
														<td>
															{ resultLabel(
																line.result
															) }
														</td>
													</tr>
												)
											) }
										</tbody>
									</table>
								</td>
							</tr>
						),
					] ) }
				</tbody>
			</table>
			{ pages > 1 && (
				<div className="ext-sia-pager">
					<Button
						variant="secondary"
						disabled={ page <= 1 }
						onClick={ () => setPage( page - 1 ) }
					>
						{ __( 'Newer', 'stock-audit-for-woocommerce' ) }
					</Button>
					<span>
						{ sprintf(
							/* translators: 1: page, 2: number of pages */
							__(
								'Page %1$d of %2$d',
								'stock-audit-for-woocommerce'
							),
							page,
							pages
						) }
					</span>
					<Button
						variant="secondary"
						disabled={ page >= pages }
						onClick={ () => setPage( page + 1 ) }
					>
						{ __( 'Older', 'stock-audit-for-woocommerce' ) }
					</Button>
				</div>
			) }
		</div>
	);
}

/**
 * Stock column of a line: before → after once applied, planned otherwise.
 *
 * @param {Object} line Line.
 * @return {string} Text.
 */
function stockText( line ) {
	if ( line.qty_after !== null && line.result && line.result !== 'skipped' ) {
		return qty( line.qty_before ) + ' → ' + qty( line.qty_after );
	}
	if ( line.planned_change !== null ) {
		return (
			qty( line.stock_quantity ) +
			' → ' +
			qty( line.stock_quantity + line.planned_change )
		);
	}
	return '—';
}

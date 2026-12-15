/**
 * Stock Anomalies page (SPEC 7.8): flags with the ledger lines behind
 * them, marked reviewed with a note; the direct database check on demand;
 * the webhook signing key for people who manage settings.
 */
import {
	Button,
	Modal,
	Notice,
	SelectControl,
	Spinner,
	TabPanel,
	TextareaControl,
} from '@wordpress/components';
import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import apiFetch from '@wordpress/api-fetch';
import { addQueryArgs } from '@wordpress/url';
import { post } from '../api';
import { dateTime } from '../format';
import { Pager, PER_PAGE } from '../components/ReportParts';

const boot = window.EXT_SIA_admin || {};

/**
 * Severity labels.
 *
 * @return {Object} severity => label.
 */
function severities() {
	return {
		critical: __( 'Critical', 'stock-audit-for-woocommerce' ),
		warning: __( 'Warning', 'stock-audit-for-woocommerce' ),
		info: __( 'Info', 'stock-audit-for-woocommerce' ),
	};
}

export default function AnomaliesPage() {
	const params = new URLSearchParams( window.location.search );
	const [ flag, setFlag ] = useState( params.get( 'flag' ) || '' );
	const [ status, setStatus ] = useState( 'open' );
	const [ rule, setRule ] = useState( '' );
	const [ page, setPage ] = useState( 1 );
	const [ data, setData ] = useState( null );
	const [ total, setTotal ] = useState( 0 );
	const [ loading, setLoading ] = useState( true );
	const [ error, setError ] = useState( '' );
	const [ notice, setNotice ] = useState( '' );
	const [ reviewing, setReviewing ] = useState( null );
	const [ note, setNote ] = useState( '' );
	const [ busy, setBusy ] = useState( false );
	const [ reload, setReload ] = useState( 0 );

	const caps = boot.caps || {};

	useEffect( () => {
		setLoading( true );
		setError( '' );
		apiFetch( {
			path: addQueryArgs( '/ext-sia/v1/anomalies', {
				status,
				page,
				per_page: PER_PAGE,
				// Empty values are left out: the API wants a number for flag.
				...( rule ? { rule } : {} ),
				...( flag ? { flag } : {} ),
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
								'The flags could not be loaded.',
								'stock-audit-for-woocommerce'
						  )
				)
			)
			.finally( () => setLoading( false ) );
	}, [ status, rule, flag, page, reload ] );

	const showAll = () => {
		const url = new URL( window.location.href );
		url.searchParams.delete( 'flag' );
		window.history.replaceState( null, '', url.toString() );
		setFlag( '' );
	};

	const saveReview = () => {
		setBusy( true );
		post( '/anomalies/' + reviewing.id + '/review', { note } )
			.then( () => {
				setReviewing( null );
				setNote( '' );
				setNotice(
					__( 'Marked as reviewed.', 'stock-audit-for-woocommerce' )
				);
				setReload( reload + 1 );
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const checkDb = () => {
		setBusy( true );
		post( '/tools/check-db' )
			.then( ( result ) => {
				setNotice(
					result.found
						? sprintf(
								/* translators: %d: changes found */
								_n(
									'The check found %d change made outside WordPress. It is now in the ledger and flagged below.',
									'The check found %d changes made outside WordPress. They are now in the ledger and flagged below.',
									result.found,
									'stock-audit-for-woocommerce'
								),
								result.found
						  )
						: __(
								'The check found no changes made outside WordPress.',
								'stock-audit-for-woocommerce'
						  )
				);
				setReload( reload + 1 );
			} )
			.catch( ( e ) => setError( e.message ) )
			.finally( () => setBusy( false ) );
	};

	const labels = severities();
	const open = data ? data.open : {};
	const openTotal = Object.values( open ).reduce( ( a, b ) => a + b, 0 );

	const list = () => (
		<>
			{ ! data && loading && <Spinner /> }
			{ data && (
				<div aria-busy={ loading } className="ext-sia-flags">
					{ ! data.items.length && (
						<p className="ext-sia-empty">
							{ status === 'open'
								? __(
										'No open flags. Nothing looks wrong.',
										'stock-audit-for-woocommerce'
								  )
								: __(
										'No flags here.',
										'stock-audit-for-woocommerce'
								  ) }
						</p>
					) }
					{ data.items.map( ( item ) => (
						<div
							key={ item.id }
							className={
								'ext-sia-flag ext-sia-flag--' + item.severity
							}
						>
							<div className="ext-sia-flag__head">
								<span
									className={
										'ext-sia-badge ext-sia-badge--' +
										item.severity
									}
								>
									{ labels[ item.severity ] || item.severity }
								</span>
								<strong>{ item.title }</strong>
								{ item.product && (
									<span>
										{ ' — ' }
										{ item.product.edit_url ? (
											<a href={ item.product.edit_url }>
												{ item.product.name }
											</a>
										) : (
											item.product.name
										) }
									</span>
								) }
								<span className="ext-sia-muted ext-sia-flag__date">
									{ dateTime( item.created_at ) }
								</span>
							</div>
							<p>{ item.text }</p>
							<div className="ext-sia-flag__actions">
								{ item.ledger_url && (
									<a href={ item.ledger_url }>
										{ sprintf(
											/* translators: %d: ledger lines */
											_n(
												'See %d ledger line',
												'See %d ledger lines',
												item.ledger_ids.length,
												'stock-audit-for-woocommerce'
											),
											item.ledger_ids.length
										) }
									</a>
								) }
								{ item.status === 'open' &&
									caps.ext_sia_approve && (
										<Button
											variant="secondary"
											size="compact"
											onClick={ () => {
												setNote( '' );
												setReviewing( item );
											} }
										>
											{ __(
												'Mark reviewed',
												'stock-audit-for-woocommerce'
											) }
										</Button>
									) }
							</div>
							{ item.status === 'reviewed' && (
								<p className="ext-sia-flag__review">
									{ sprintf(
										/* translators: 1: user, 2: date */
										__(
											'Reviewed by %1$s on %2$s:',
											'stock-audit-for-woocommerce'
										),
										item.reviewed_by || '—',
										item.reviewed_at
											? dateTime( item.reviewed_at )
											: ''
									) }{ ' ' }
									<em>{ item.review_note }</em>
								</p>
							) }
						</div>
					) ) }
					<Pager page={ page } total={ total } onPage={ setPage } />
				</div>
			) }
		</>
	);

	return (
		<div className="ext-sia-anomalies-page">
			<p className="ext-sia-intro">
				{ __(
					'Stock changes that look wrong. Each flag links to the ledger lines behind it; mark it reviewed with a note once you have looked.',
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

			<div className="ext-sia-toolbar">
				<SelectControl
					__next40pxDefaultSize
					__nextHasNoMarginBottom
					label={ __( 'Rule', 'stock-audit-for-woocommerce' ) }
					value={ rule }
					options={ [
						{
							value: '',
							label: __(
								'All rules',
								'stock-audit-for-woocommerce'
							),
						},
						...( data ? data.rules : [] ).map( ( r ) => ( {
							value: r.id,
							label: open[ r.id ]
								? r.label + ' (' + open[ r.id ] + ')'
								: r.label,
						} ) ),
					] }
					onChange={ ( v ) => {
						setPage( 1 );
						setRule( v );
					} }
				/>
				{ caps.ext_sia_manage_settings && (
					<div className="ext-sia-dbcheck">
						<Button
							variant="secondary"
							isBusy={ busy }
							disabled={ busy }
							onClick={ checkDb }
						>
							{ __(
								'Run the database check now',
								'stock-audit-for-woocommerce'
							) }
						</Button>
						{ data && data.db_check.last_run && (
							<span className="ext-sia-muted">
								{ sprintf(
									/* translators: %s: date */
									__(
										'Last run %s',
										'stock-audit-for-woocommerce'
									),
									dateTime( data.db_check.last_run )
								) }
							</span>
						) }
					</div>
				) }
			</div>

			{ flag ? (
				<>
					<p>
						<Button variant="link" onClick={ showAll }>
							{ __(
								'← All flags',
								'stock-audit-for-woocommerce'
							) }
						</Button>
					</p>
					{ list() }
				</>
			) : (
				<TabPanel
					className="ext-sia-tabs"
					initialTabName="open"
					onSelect={ ( name ) => {
						setPage( 1 );
						setStatus( name );
					} }
					tabs={ [
						{
							name: 'open',
							title: openTotal
								? sprintf(
										/* translators: %d: open flags */
										__(
											'Open (%d)',
											'stock-audit-for-woocommerce'
										),
										openTotal
								  )
								: __( 'Open', 'stock-audit-for-woocommerce' ),
						},
						{
							name: 'reviewed',
							title: __(
								'Reviewed',
								'stock-audit-for-woocommerce'
							),
						},
						{
							name: 'all',
							title: __( 'All', 'stock-audit-for-woocommerce' ),
						},
					] }
				>
					{ () => list() }
				</TabPanel>
			) }

			{ data && data.webhook_secret && (
				<details className="ext-sia-webhook-secret">
					<summary>
						{ __(
							'Webhook signing key',
							'stock-audit-for-woocommerce'
						) }
					</summary>
					<p className="ext-sia-muted">
						{ __(
							'Webhook alerts carry an X-EXT-SIA-Signature header: sha256= followed by the HMAC-SHA256 of the request body with this key. Check it on your server to know the alert came from this store.',
							'stock-audit-for-woocommerce'
						) }
					</p>
					<code>{ data.webhook_secret }</code>
				</details>
			) }

			{ reviewing && (
				<Modal
					title={ __(
						'Mark as reviewed',
						'stock-audit-for-woocommerce'
					) }
					onRequestClose={ () => setReviewing( null ) }
				>
					<p>
						<strong>{ reviewing.title }</strong>
						{ reviewing.product
							? ' — ' + reviewing.product.name
							: '' }
					</p>
					<p>{ reviewing.text }</p>
					<TextareaControl
						__nextHasNoMarginBottom
						label={ __(
							'What did you find?',
							'stock-audit-for-woocommerce'
						) }
						help={ __(
							'Required. Kept with the flag.',
							'stock-audit-for-woocommerce'
						) }
						value={ note }
						onChange={ setNote }
					/>
					<div className="ext-sia-modal__actions">
						<Button
							variant="tertiary"
							onClick={ () => setReviewing( null ) }
						>
							{ __( 'Cancel', 'stock-audit-for-woocommerce' ) }
						</Button>
						<Button
							variant="primary"
							isBusy={ busy }
							disabled={ busy || ! note.trim() }
							onClick={ saveReview }
						>
							{ __(
								'Mark reviewed',
								'stock-audit-for-woocommerce'
							) }
						</Button>
					</div>
				</Modal>
			) }
		</div>
	);
}
